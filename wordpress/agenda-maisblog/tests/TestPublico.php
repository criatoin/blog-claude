<?php
namespace MaisBlog\Agenda\Tests;

use DateTimeImmutable;
use MaisBlog\Agenda\Locais;
use MaisBlog\Agenda\Publico;
use MaisBlog\Agenda\Tipos;

class RedirecionamentoCapturado extends \Exception {
	public function __construct( public string $destino, public int $status ) {
		parent::__construct( 'redirect' );
	}
}

class TestPublico extends AgendaTestCase {

	private DateTimeImmutable $agora;

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'America/Sao_Paulo' );
		$this->set_permalink_structure( '/%postname%/' );
		Tipos::registrar(); // set_permalink_structure() zera as permastructs dos tipos já registrados
		Publico::registrar_rotas();
		flush_rewrite_rules();
		$this->agora = new DateTimeImmutable( '2026-12-01 10:00:00', wp_timezone() );
		add_filter(
			'wp_redirect',
			static function ( $destino, $status ) {
				throw new RedirecionamentoCapturado( (string) $destino, (int) $status );
			},
			10,
			2
		);
	}

	private function regra( string $data, string $ini = '20:00', string $fim = '23:00' ): array {
		return [ 'tipo' => 'unico', 'data' => $data, 'hora_inicio' => $ini, 'hora_fim' => $fim ];
	}

	private function futuro( int $dias ): string {
		return wp_date( 'Y-m-d', time() + $dias * DAY_IN_SECONDS );
	}

	private function lista( array $f = [] ): string {
		return Publico::render_lista( $f + [ 'agora' => $this->agora ] );
	}

	/** Carrega o post como página singular, mesmo se não publicado (isola o guarda do filtro padrão do WP_Query). */
	private function abrir_forcado( int $id, string $tipo = 'agenda_evento' ): void {
		$this->go_to( '/' );
		$q                       = new \WP_Query();
		$q->is_single            = true;
		$q->is_singular          = true;
		$q->queried_object       = get_post( $id );
		$q->queried_object_id    = $id;
		$GLOBALS['wp_query']     = $q;
		$GLOBALS['wp_the_query'] = $q;
		$this->assertTrue( is_singular( $tipo ) );
	}

	// --- Rotas -------------------------------------------------------------

	public function test_rota_cidade(): void {
		$this->go_to( '/agenda/americana/' );
		$this->assertSame( 'lista', get_query_var( 'agenda_pagina' ) );
		$this->assertSame( 'americana', get_query_var( 'agenda_cidade' ) );
		$this->assertFalse( is_404() );
		$this->assertFalse( is_tax() ); // sem colisão com a taxonomia agenda_cidade

		$this->go_to( '/agenda/' );
		$this->assertSame( 'lista', get_query_var( 'agenda_pagina' ) );
		$this->assertSame( '', get_query_var( 'agenda_cidade' ) );
	}

	public function test_cidade_desconhecida_nao_casa_rota(): void {
		$this->go_to( '/agenda/campinas/' );
		$this->assertSame( '', get_query_var( 'agenda_pagina' ) );
		$this->assertTrue( is_404() );
	}

	public function test_cidade_query_redireciona_301_para_caminho(): void {
		$this->go_to( '/agenda/?cidade=nova-odessa&preco=gratuito' );
		$_GET = [ 'cidade' => 'nova-odessa', 'preco' => 'gratuito' ]; // o go_to não preenche $_GET
		try {
			Publico::redirecionar_cidade();
			$this->fail( 'Deveria redirecionar.' );
		} catch ( RedirecionamentoCapturado $r ) {
			$this->assertSame( 301, $r->status );
			$this->assertSame( home_url( '/agenda/nova-odessa/?preco=gratuito' ), $r->destino );
		}
	}

	public function test_cidade_query_invalida_nao_redireciona(): void {
		$this->go_to( '/agenda/?cidade=campinas' );
		Publico::redirecionar_cidade();
		$this->assertTrue( true ); // sem exceção, sem redirect.
	}

	// --- Filtros -----------------------------------------------------------

	public function test_filtros_ignora_arrays_e_lixo(): void {
		Fabrica::evento( [ 'categoria' => 'musica' ] );
		$f = Publico::filtros_da_requisicao(
			[
				'periodo'   => [ 'x' ],
				'de'        => [ '2026-01-01' ],
				'ate'       => new \stdClass(),
				'categoria' => [ 'musica' ],
				'preco'     => [ 'gratuito' ],
				'q'         => [ 'a', 'b' ],
				'pagina'    => [ '3' ],
				'cidade'    => [ 'americana' ],
			],
			null
		);
		$this->assertSame( [ 'pagina' => 1 ], $f );

		$f = Publico::filtros_da_requisicao(
			[
				'periodo'   => 'semana',
				'preco'     => 'pago',
				'categoria' => 'musica',
				'q'         => '  ' . str_repeat( 'é', 300 ) . '<script>',
				'pagina'    => '-5',
			],
			'americana'
		);
		$this->assertSame( 'semana', $f['periodo'] );
		$this->assertSame( 'pago', $f['preco'] );
		$this->assertSame( 'musica', $f['categoria'] );
		$this->assertSame( 'americana', $f['cidade'] );
		$this->assertSame( 1, $f['pagina'] );
		$this->assertLessThanOrEqual( 100, mb_strlen( $f['q'] ) );
		$this->assertStringNotContainsString( '<', $f['q'] );

		$f = Publico::filtros_da_requisicao( [ 'categoria' => 'nao-existe', 'preco' => 'caro', 'periodo' => 'xyz', 'pagina' => '7abc' ], null );
		$this->assertArrayNotHasKey( 'categoria', $f );
		$this->assertArrayNotHasKey( 'preco', $f );
		$this->assertArrayNotHasKey( 'periodo', $f );
		$this->assertSame( 7, $f['pagina'] );
	}

	public function test_filtros_pagina_limitada_e_unslash_uma_vez(): void {
		$f = Publico::filtros_da_requisicao( [ 'pagina' => '99999999' ], null );
		$this->assertSame( 1000, $f['pagina'] );
		// $_GET chega com barras (magic quotes do WP): "a\\b" cru vira "a\b" com UM unslash.
		$f = Publico::filtros_da_requisicao( [ 'q' => 'a\\\\b' ], null );
		$this->assertSame( 'a\\b', $f['q'] );
	}

	// --- Lista -------------------------------------------------------------

	public function test_render_lista_mostra_publicado_e_nao_pendente(): void {
		$regra = $this->regra( '2026-12-10' );
		Fabrica::evento( [ 'titulo' => 'Show Publicado', 'regra' => $regra, 'cidade' => 'americana' ] );
		Fabrica::evento( [ 'titulo' => 'Show Pendente', 'status' => 'pending', 'regra' => $regra ] );
		Fabrica::evento( [ 'titulo' => 'Show Cancelado', 'cancelado' => true, 'regra' => $regra ] );

		$html = $this->lista( [ 'cidade' => 'americana' ] );
		$this->assertStringContainsString( 'Show Publicado', $html );
		$this->assertStringNotContainsString( 'Show Pendente', $html );
		$this->assertStringNotContainsString( 'Show Cancelado', $html );
		$this->assertStringContainsString( 'aria-current="page"', $html );
	}

	public function test_render_lista_vazia_mensagem(): void {
		$html = $this->lista();
		$this->assertStringContainsString( 'Nenhum evento encontrado para esse filtro.', $html );
		$this->assertStringContainsString( 'Ver todos os eventos', $html );
		$this->assertStringContainsString( 'href="' . esc_url( home_url( '/agenda/' ) ) . '"', $html );
	}

	public function test_render_lista_escapa_titulo_xss(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) ); // unfiltered_html: guarda o título cru
		Fabrica::evento( [ 'titulo' => '<script>alert(1)</script> "Aspas"', 'regra' => $this->regra( '2026-12-10' ), 'local' => '<img src=x onerror=alert(2)>' ] );
		wp_set_current_user( 0 );
		$html = $this->lista( [ 'q' => '<b>x</b>' ] ) . $this->lista();
		$this->assertStringNotContainsString( '<script>alert(1)', $html );
		$this->assertStringNotContainsString( '<img src=x', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)', $html );
		$this->assertStringNotContainsString( '<b>x</b>', $html );
	}

	public function test_render_lista_agrupa_por_dia(): void {
		Fabrica::evento( [ 'titulo' => 'Evento A', 'regra' => $this->regra( '2026-12-04', '19:30', '22:00' ) ] );
		Fabrica::evento( [ 'titulo' => 'Evento B', 'regra' => $this->regra( '2026-12-04', '21:00', '23:00' ) ] );
		Fabrica::evento( [ 'titulo' => 'Evento C', 'regra' => $this->regra( '2026-12-05' ) ] );

		$html = $this->lista();
		$this->assertSame( 2, substr_count( $html, 'class="agenda__dia"' ) );
		$this->assertStringContainsString( 'sexta, 04 de dezembro', $html );
		$this->assertStringContainsString( 'sábado, 05 de dezembro', $html );
		$this->assertStringContainsString( '19:30', $html );
		$this->assertStringContainsString( 'até 22:00', $html );
		$this->assertStringContainsString( '2 eventos', $this->lista( [ 'periodo' => 'intervalo', 'de' => '2026-12-04', 'ate' => '2026-12-04' ] ) );
		$this->assertStringContainsString( '1 evento', $this->lista( [ 'periodo' => 'intervalo', 'de' => '2026-12-05', 'ate' => '2026-12-05' ] ) );
	}

	public function test_paginacao_preserva_filtros(): void {
		$regra = $this->regra( '2026-12-10' );
		for ( $i = 1; $i <= 3; $i++ ) {
			Fabrica::evento( [ 'titulo' => "Gratis $i", 'regra' => $regra, 'gratuito' => true ] );
		}
		$html = $this->lista( [ 'preco' => 'gratuito', 'por_pagina' => 2 ] );
		$this->assertStringContainsString( 'rel="next"', $html );
		$this->assertMatchesRegularExpression( '/rel="next"[^>]*href="[^"]*preco=gratuito[^"]*pagina=2|href="[^"]*preco=gratuito[^"]*pagina=2[^"]*"[^>]*rel="next"/', $html );

		$html2 = $this->lista( [ 'preco' => 'gratuito', 'por_pagina' => 2, 'pagina' => 2 ] );
		$this->assertStringContainsString( 'rel="prev"', $html2 );
		$this->assertStringNotContainsString( 'rel="next"', $html2 );
	}

	public function test_filtros_form_acessivel(): void {
		$html = $this->lista( [ 'cidade' => 'americana' ] );
		foreach ( [ 'name="periodo"', 'name="categoria"', 'name="preco"', 'name="q"', '<label' ] as $trecho ) {
			$this->assertStringContainsString( $trecho, $html );
		}
		$this->assertStringContainsString( 'Todas as cidades', $html );
		$this->assertStringContainsString( 'Nova Odessa', $html );
	}

	// --- Evento ------------------------------------------------------------

	private function evento_completo( array $extra = [] ): int {
		$id    = Fabrica::evento( [ 'titulo' => 'Festival', 'descricao' => "Linha 1 <b>x</b>\n\nLinha 2", 'cidade' => 'americana', 'regra' => $this->regra( $this->futuro( 5 ) ), 'local' => 'Casa Azul' ] + $extra );
		$local = (int) get_post_meta( $id, '_agenda_local_id', true );
		update_post_meta( $local, '_agenda_rua', 'Rua das Flores' );
		update_post_meta( $local, '_agenda_numero', '123' );
		update_post_meta( $local, '_agenda_bairro', 'Centro' );
		update_post_meta( $local, '_agenda_cep', '13465-000' );
		return $id;
	}

	public function test_link_externo_nofollow_ugc(): void {
		$id = $this->evento_completo();
		update_post_meta( $id, '_agenda_instagram', 'https://instagram.com/festival' );
		update_post_meta( $id, '_agenda_site', 'https://festival.example.com' );
		update_post_meta( $id, '_agenda_link_ingresso', 'https://ingressos.example.com/x' );
		$html = Publico::render_evento( $id );
		$this->assertSame( 4, substr_count( $html, 'rel="nofollow ugc noopener"' ) ); // ingresso, Instagram, site e mapa
		$this->assertSame( 5, substr_count( $html, 'target="_blank"' ) ); // os 4 externos + o link do WhatsApp (nosso, rel="noopener")
		$this->assertStringContainsString( 'target="_blank"', $html );
		$this->assertStringContainsString( 'https://ingressos.example.com/x', $html );
	}

	public function test_render_evento_sem_link_ingresso_invalido(): void {
		$id = $this->evento_completo();
		update_post_meta( $id, '_agenda_link_ingresso', 'javascript:alert(1)' );
		update_post_meta( $id, '_agenda_site', 'javascript:alert(2)' );
		$html = Publico::render_evento( $id );
		$this->assertStringNotContainsString( 'javascript:', $html );
		$this->assertStringNotContainsString( 'Comprar ingresso', $html );
	}

	public function test_render_evento_completo(): void {
		$id = $this->evento_completo();
		update_post_meta( $id, '_agenda_gratuito', true );
		update_post_meta( $id, '_agenda_classificacao', '14' );
		$html = Publico::render_evento( $id );
		$this->assertStringContainsString( 'Festival', $html );
		$this->assertStringContainsString( '<p>Linha 1 &lt;b&gt;x&lt;/b&gt;', $html );
		$this->assertStringContainsString( 'Casa Azul', $html );
		$this->assertStringContainsString( 'Rua das Flores', $html );
		$this->assertStringContainsString( 'https://www.google.com/maps/search/?api=1', $html );
		$this->assertStringContainsString( 'query=Rua%20das%20Flores%2C%20123%20-%20Centro%20-%20Americana', $html );
		$this->assertStringContainsString( 'Gratuito', $html );
		$this->assertStringContainsString( '14 anos', $html );
		$this->assertStringContainsString( home_url( '/agenda/americana/' ), $html );
	}

	public function test_render_evento_nao_expoe_cep(): void {
		$id   = $this->evento_completo();
		$html = Publico::render_evento( $id );
		$this->assertStringNotContainsString( '13465', $html );
		$local = (int) get_post_meta( $id, '_agenda_local_id', true );
		$this->assertStringNotContainsString( '13465', Publico::render_local( $local ) );
	}

	public function test_render_evento_cancelado_mostra_selo_e_data_riscada(): void {
		$id   = Fabrica::evento( [ 'titulo' => 'Cancelável', 'cancelado' => true, 'regra' => $this->regra( $this->futuro( 5 ) ) ] );
		$html = Publico::render_evento( $id );
		$this->assertStringContainsString( 'Cancelado', $html );
		$this->assertStringContainsString( 'Cancelada', $html );
		$this->assertMatchesRegularExpression( '/<(s|del)[ >]/', $html );
	}

	public function test_render_evento_encerrado_mostra_datas_passadas(): void {
		$id = Fabrica::evento( [ 'titulo' => 'Antigo', 'regra' => $this->regra( $this->futuro( -10 ) ) ] );
		update_post_meta( $id, '_agenda_encerrado', true );
		$html = Publico::render_evento( $id );
		$this->assertStringContainsString( 'Encerrado', $html );
		$this->assertStringContainsString( wp_date( 'd/m/Y', time() - 10 * DAY_IN_SECONDS ), $html );
	}

	// --- Local -------------------------------------------------------------

	public function test_render_local_lista_proximos_eventos_do_local(): void {
		$a = $this->evento_completo();
		Fabrica::evento( [ 'titulo' => 'Outro Lugar', 'regra' => $this->regra( $this->futuro( 3 ) ), 'local' => 'Outro Local' ] );
		$local = (int) get_post_meta( $a, '_agenda_local_id', true );
		$html  = Publico::render_local( $local );
		$this->assertStringContainsString( 'Casa Azul', $html );
		$this->assertStringContainsString( 'Festival', $html );
		$this->assertStringNotContainsString( 'Outro Lugar', $html );
		$this->assertStringContainsString( 'Rua das Flores', $html );
	}

	private function mesclar_locais(): array {
		$a    = Fabrica::evento( [ 'local' => 'Local Velho' ] );
		$b    = Fabrica::evento( [ 'local' => 'Local Novo' ] );
		$de   = (int) get_post_meta( $a, '_agenda_local_id', true );
		$para = (int) get_post_meta( $b, '_agenda_local_id', true );
		$slug = get_post_field( 'post_name', $de );
		$this->assertTrue( Locais::mesclar( $de, $para, self::factory()->user->create( [ 'role' => 'agenda_curador' ] ) ) );
		return [ $slug, $para ];
	}

	public function test_local_mesclado_redireciona(): void {
		[ $slug, $para ] = $this->mesclar_locais();
		$this->go_to( '/agenda/local/' . $slug . '/' );
		try {
			Publico::redirecionar_local_mesclado();
			$this->fail( 'Deveria redirecionar.' );
		} catch ( RedirecionamentoCapturado $r ) {
			$this->assertSame( 301, $r->status );
			$this->assertSame( get_permalink( $para ), $r->destino );
		}
	}

	public function test_local_mesclado_com_destino_nao_publicado_da_404(): void {
		[ $slug, $para ] = $this->mesclar_locais();
		wp_update_post( [ 'ID' => $para, 'post_status' => 'draft' ] );
		$this->go_to( '/agenda/local/' . $slug . '/' );
		Publico::redirecionar_local_mesclado();
		$this->assertTrue( is_404() );
	}

	public function test_local_rascunho_404_para_visitante_e_visivel_para_curador(): void {
		$local = self::factory()->post->create( [ 'post_type' => 'agenda_local', 'post_status' => 'draft', 'post_title' => 'Rascunho' ] );
		$this->abrir_forcado( $local, 'agenda_local' );
		Publico::bloquear_nao_publicado();
		$this->assertTrue( is_404() );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'agenda_curador' ] ) );
		$this->abrir_forcado( $local, 'agenda_local' );
		Publico::bloquear_nao_publicado();
		$this->assertFalse( is_404() );
	}

	// --- Visibilidade ------------------------------------------------------

	public function test_evento_pendente_404_para_visitante(): void {
		$id = Fabrica::evento( [ 'status' => 'pending' ] );
		$this->abrir_forcado( $id );
		Publico::bloquear_nao_publicado();
		$this->assertTrue( is_404() );
	}

	public function test_evento_rejeitado_404_para_visitante(): void {
		$id = Fabrica::evento( [ 'status' => 'agenda_rejeitado' ] );
		$this->abrir_forcado( $id );
		Publico::bloquear_nao_publicado();
		$this->assertTrue( is_404() );
	}

	public function test_evento_pendente_visivel_para_curador(): void {
		$id = Fabrica::evento( [ 'status' => 'pending' ] );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'agenda_curador' ] ) );
		$this->abrir_forcado( $id );
		Publico::bloquear_nao_publicado();
		$this->assertFalse( is_404() );
	}

	public function test_evento_com_senha_nao_aparece_na_lista_e_da_404(): void {
		$id = Fabrica::evento( [ 'titulo' => 'Secreto', 'regra' => $this->regra( '2026-12-10' ) ] );
		Fabrica::forcar_senha( $id, 'segredo' );
		$this->assertStringNotContainsString( 'Secreto', $this->lista() );
		$this->abrir_forcado( $id );
		Publico::bloquear_nao_publicado();
		$this->assertTrue( is_404() );
	}

	public function test_evento_publicado_visivel_para_visitante(): void {
		$id = Fabrica::evento();
		$this->go_to( get_permalink( $id ) );
		Publico::bloquear_nao_publicado();
		$this->assertTrue( is_singular( 'agenda_evento' ) );
		$this->assertFalse( is_404() );
	}

	// --- Título e template -------------------------------------------------

	public function test_titulo_do_documento(): void {
		$this->go_to( '/agenda/' );
		$this->assertSame( 'Agenda cultural de Americana, Santa Bárbara d&#039;Oeste e Nova Odessa — +blog', wp_get_document_title() );
		$this->go_to( '/agenda/americana/' );
		$this->assertSame( 'Agenda de Americana: shows, teatro e eventos — +blog', wp_get_document_title() );
		$id = Fabrica::evento( [ 'titulo' => 'Meu Show' ] );
		$this->go_to( get_permalink( $id ) );
		$this->assertSame( 'Meu Show — Agenda — +blog', wp_get_document_title() );
	}

	public function test_template_include_usa_templates_do_plugin(): void {
		$this->go_to( '/agenda/' );
		$this->assertStringEndsWith( 'templates/agenda.php', Publico::template( 'x.php' ) );
		$id = Fabrica::evento();
		$this->go_to( get_permalink( $id ) );
		$this->assertStringEndsWith( 'templates/evento.php', Publico::template( 'x.php' ) );
		$this->go_to( '/' );
		$this->assertSame( 'x.php', Publico::template( 'x.php' ) );
	}

	/** Renderiza o template do plugin (como o WordPress faria) e devolve o HTML da página. */
	private function pagina( string $template ): string {
		ob_start();
		include AGENDA_MAISBLOG_DIR . 'templates/' . $template;
		return (string) ob_get_clean();
	}

	public function test_rodape_toin_no_fim_da_lista_e_do_evento_com_o_plugin_de_banners(): void {
		add_shortcode(
			'maisblog_banner',
			static fn( $a ) => '<aside id="stub-banner" data-slot="' . esc_attr( $a['slot'] ?? '' ) . '" data-grupo="' . esc_attr( $a['grupo'] ?? '' ) . '" data-formato="' . esc_attr( $a['formato'] ?? '' ) . '"></aside>'
		);
		$this->go_to( '/agenda/' );
		$lista = $this->pagina( 'agenda.php' );
		$this->assertStringContainsString( '<div class="agenda__anuncio"><aside id="stub-banner" data-slot="agenda" data-grupo="toin" data-formato="rodape"></aside></div>', $lista );
		$this->assertLessThan( strpos( $lista, '</main>' ), strpos( $lista, 'agenda__anuncio' ), 'dentro do main, no fim' );
		$this->assertGreaterThan( strpos( $lista, 'agenda__titulo' ), strpos( $lista, 'agenda__anuncio' ), 'depois do conteúdo' );

		$id = Fabrica::evento();
		$this->go_to( get_permalink( $id ) );
		$evento = $this->pagina( 'evento.php' );
		$this->assertStringContainsString( 'agenda__anuncio', $evento );
		$this->assertLessThan( strpos( $evento, '</main>' ), strpos( $evento, 'agenda__anuncio' ) );
		remove_shortcode( 'maisblog_banner' );
	}

	public function test_sem_o_plugin_de_banners_a_agenda_nao_imprime_rodape_nem_quebra(): void {
		remove_shortcode( 'maisblog_banner' );
		$this->go_to( '/agenda/' );
		$this->assertStringNotContainsString( 'agenda__anuncio', $this->pagina( 'agenda.php' ) );
	}

	public function test_paginas_de_envio_e_divulgar_nao_tem_rodape_toin(): void {
		foreach ( [ 'comunidade.php', 'divulgar.php', 'local.php' ] as $t ) {
			$this->assertStringNotContainsString( 'maisblog_banner', (string) file_get_contents( AGENDA_MAISBLOG_DIR . 'templates/' . $t ), $t );
		}
	}

	// --- Rodada de correções 1 ---------------------------------------------

	private function como_admin( callable $fn ) {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$r = $fn();
		wp_set_current_user( 0 );
		return $r;
	}

	/** @return array<string,string> parâmetros da query string de um href (já decodificado do HTML). */
	private function params( string $href ): array {
		parse_str( (string) wp_parse_url( html_entity_decode( $href ), PHP_URL_QUERY ), $out );
		return $out;
	}

	public function test_titulo_do_documento_escapa_titulo_cru(): void {
		$id = $this->como_admin( fn() => Fabrica::evento( [ 'titulo' => '</title><script>alert(1)</script>Show & Cia' ] ) );
		$this->assertStringContainsString( '</title>', get_post_field( 'post_title', $id, 'raw' ) );
		$this->go_to( get_permalink( $id ) );
		$titulo = wp_get_document_title();
		$this->assertStringNotContainsString( '<script', $titulo );
		$this->assertStringNotContainsString( '</title>', $titulo );
		$this->assertMatchesRegularExpression( '/Show &(amp|#038); Cia/', $titulo );

		$local = $this->como_admin( fn() => (int) self::factory()->post->create( [ 'post_type' => 'agenda_local', 'post_title' => '<b onclick=x>Local</b></title>' ] ) );
		$this->go_to( get_permalink( $local ) );
		$this->assertStringNotContainsString( '<', wp_get_document_title() );
	}

	public function test_filtros_sobrevivem_a_paginacao_e_abas_de_cidade(): void {
		$q = 'rock & roll #1 x=y+z';
		$this->como_admin(
			function () use ( $q ) {
				for ( $i = 0; $i < 3; $i++ ) {
					Fabrica::evento( [ 'titulo' => $q . ' ' . $i, 'regra' => $this->regra( '2026-12-10' ), 'cidade' => 'americana', 'gratuito' => false ] );
				}
			}
		);
		$html = $this->lista( [ 'q' => $q, 'preco' => 'pago', 'cidade' => 'americana', 'por_pagina' => 2 ] );
		$this->assertStringContainsString( 'rel="next"', $html );

		preg_match_all( '/<a rel="next" href="([^"]+)"/', $html, $m );
		$p = $this->params( $m[1][0] );
		$this->assertSame( $q, $p['q'] );
		$this->assertEqualsCanonicalizing( [ 'q', 'preco', 'pagina' ], array_keys( $p ) );

		preg_match_all( '/<li><a href="([^"]+)"/', $html, $abas );
		$this->assertCount( 4, $abas[1] );
		foreach ( $abas[1] as $href ) {
			$p = $this->params( $href );
			$this->assertSame( $q, $p['q'] );
			$this->assertEqualsCanonicalizing( [ 'q', 'preco' ], array_keys( $p ) );
		}
	}

	public function test_redirecionamento_de_cidade_mantem_q_intacto(): void {
		$this->go_to( '/agenda/' );
		$_GET = [ 'cidade' => 'nova-odessa', 'q' => 'x&preco=pago #a' ];
		try {
			Publico::redirecionar_cidade();
			$this->fail( 'Deveria redirecionar.' );
		} catch ( RedirecionamentoCapturado $r ) {
			$p = $this->params( $r->destino );
			$this->assertSame( 'x&preco=pago #a', $p['q'] );
			$this->assertSame( [ 'q' ], array_keys( $p ) );
		}
	}

	public function test_lista_nao_e_home_do_blog(): void {
		$this->go_to( '/agenda/' );
		$this->assertSame( 'lista', get_query_var( 'agenda_pagina' ) );
		$this->assertFalse( is_home() );
		$this->assertFalse( is_front_page() );
		$this->assertFalse( is_404() );
		$classes = get_body_class();
		$this->assertContains( 'agenda-lista', $classes );
		$this->assertNotContains( 'home', $classes );
		$this->assertNotContains( 'blog', $classes );

		$this->go_to( '/agenda/nova-odessa/' );
		$this->assertContains( 'agenda-cidade-nova-odessa', get_body_class() );
		$this->assertFalse( is_404() );
	}

	public function test_senha_e_zerada_ao_salvar_evento_e_local(): void {
		foreach ( [ 'agenda_evento', 'agenda_local' ] as $tipo ) {
			$id = wp_insert_post( [ 'post_type' => $tipo, 'post_status' => 'publish', 'post_title' => 'X', 'post_password' => 'segredo' ] );
			$this->assertSame( '', get_post( $id )->post_password, $tipo );
			wp_update_post( [ 'ID' => $id, 'post_password' => 'outra' ] );
			$this->assertSame( '', get_post( $id )->post_password, $tipo );
		}
		$normal = self::factory()->post->create( [ 'post_password' => 'ok' ] );
		$this->assertSame( 'ok', get_post( $normal )->post_password ); // outros tipos não são afetados
	}

	public function test_listagem_do_tipo_de_post_via_query_string_da_404(): void {
		Fabrica::evento( [ 'titulo' => 'Listado?' ] );
		$this->go_to( '/?post_type=agenda_evento' );
		Publico::bloquear_listagem_nativa();
		$this->assertTrue( is_404() );
		$this->assertSame( 0, $GLOBALS['wp_query']->post_count );

		$this->go_to( '/agenda/evento/' );
		Publico::bloquear_listagem_nativa();
		$this->assertTrue( is_404() );

		$this->go_to( '/?post_type=agenda_local&feed=rss2' );
		Publico::bloquear_listagem_nativa();
		$this->assertTrue( is_404() );
		$this->assertSame( 0, $GLOBALS['wp_query']->post_count );

		$this->go_to( '/agenda/cidade/americana/' );
		Publico::bloquear_listagem_nativa();
		$this->assertTrue( is_404() );
	}

	public function test_busca_com_post_type_agenda_da_404(): void {
		Fabrica::evento( [ 'titulo' => 'Procurado' ] );
		$this->go_to( '/?s=Procurado&post_type=agenda_evento' );
		Publico::bloquear_listagem_nativa();
		$this->assertTrue( is_404() );
	}

	public function test_guarda_de_listagem_nao_afeta_lista_nem_evento_nem_blog(): void {
		$this->go_to( '/agenda/' );
		Publico::bloquear_listagem_nativa();
		$this->assertFalse( is_404() );
		$id = Fabrica::evento();
		$this->go_to( get_permalink( $id ) );
		Publico::bloquear_listagem_nativa();
		$this->assertFalse( is_404() );
		$this->go_to( '/' );
		Publico::bloquear_listagem_nativa();
		$this->assertFalse( is_404() );
	}

	/** Desde o Plano 3 o sitemap lista eventos e locais (só os públicos: ver TestSeo). */
	public function test_sitemap_lista_os_tipos_da_agenda_so_publicos(): void {
		$tipos = apply_filters( 'wp_sitemaps_post_types', get_post_types( [ 'public' => true ], 'objects' ) );
		$this->assertArrayHasKey( 'agenda_evento', $tipos );
		$this->assertArrayHasKey( 'agenda_local', $tipos );
		$this->assertArrayHasKey( 'post', $tipos );

		$args = apply_filters( 'wp_sitemaps_posts_query_args', [ 'post_status' => [ 'publish', 'private' ] ], 'agenda_evento' );
		$this->assertSame( 'publish', $args['post_status'] );
		$this->assertFalse( $args['has_password'] );
	}

	public function test_oembed_nao_resolve_evento_nao_visivel(): void {
		$pub       = Fabrica::evento();
		$pendente  = Fabrica::evento( [ 'status' => 'pending' ] );
		$com_senha = Fabrica::evento();
		Fabrica::forcar_senha( $com_senha, 'x' );
		$filtrar = static fn( int $id ) => apply_filters( 'oembed_request_post_id', $id, 'http://exemplo' );

		$this->assertSame( $pub, $filtrar( $pub ) );
		$this->assertSame( 0, $filtrar( $pendente ) );
		$this->assertSame( 0, $filtrar( $com_senha ) );
		$this->assertSame( 0, $filtrar( 0 ) );

		[ , $para ] = $this->mesclar_locais();
		$this->assertSame( $para, $filtrar( $para ) );
		$mesclado = (int) get_posts( [ 'post_type' => 'agenda_local', 'post_status' => 'draft', 'fields' => 'ids' ] )[0];
		$this->assertSame( 0, $filtrar( $mesclado ) );

		$post = self::factory()->post->create();
		$this->assertSame( $post, $filtrar( $post ) );
	}

	// --- I7: agenda_pagina só vale nas rotas registradas --------------------

	public function test_query_string_agenda_pagina_na_home_nao_sequestra(): void {
		$this->go_to( home_url( '/?agenda_pagina=lista&agenda_cidade=nova-odessa' ) );
		$this->assertSame( '', get_query_var( 'agenda_pagina' ) );
		$this->assertSame( '', get_query_var( 'agenda_cidade' ) );
		$this->assertTrue( is_home() );
	}

	public function test_query_string_agenda_pagina_em_post_real_nao_sequestra(): void {
		$post = self::factory()->post->create( [ 'post_name' => 'um-post-real', 'post_title' => 'Um post real' ] );
		$this->go_to( home_url( '/um-post-real/?agenda_pagina=lista' ) );
		$this->assertSame( '', get_query_var( 'agenda_pagina' ) );
		$this->assertTrue( is_single() );
		$this->assertSame( $post, get_queried_object_id() );
		$this->assertFalse( is_404() );
	}

	public function test_query_string_agenda_pagina_em_url_inexistente_continua_404(): void {
		$this->go_to( home_url( '/nao-existe-mesmo/?agenda_pagina=lista' ) );
		$this->assertSame( '', get_query_var( 'agenda_pagina' ) );
		$this->assertTrue( is_404() );
	}

	public function test_rotas_da_agenda_continuam_com_as_variaveis(): void {
		$this->go_to( home_url( '/agenda/' ) );
		$this->assertSame( 'lista', get_query_var( 'agenda_pagina' ) );
		$this->assertSame( '', get_query_var( 'agenda_cidade' ) );
		$this->go_to( home_url( '/agenda/americana/' ) );
		$this->assertSame( 'lista', get_query_var( 'agenda_pagina' ) );
		$this->assertSame( 'americana', get_query_var( 'agenda_cidade' ) );
	}

	public function test_query_string_nao_troca_a_cidade_da_rota(): void {
		$this->go_to( home_url( '/agenda/americana/?agenda_cidade=nova-odessa' ) );
		$this->assertSame( 'americana', get_query_var( 'agenda_cidade' ) );
		$this->go_to( home_url( '/agenda/?agenda_cidade=nova-odessa' ) );
		$this->assertSame( '', get_query_var( 'agenda_cidade' ) );
		$this->assertSame( 'lista', get_query_var( 'agenda_pagina' ) );
	}
}
