<?php
namespace MaisBlog\Agenda\Tests;

use DateTimeImmutable;
use MaisBlog\Agenda\Admin\Configuracoes;
use MaisBlog\Agenda\Emails;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Publico;
use MaisBlog\Agenda\Seo;
use MaisBlog\Agenda\Sitemap;
use MaisBlog\Agenda\SitemapProvider;
use MaisBlog\Agenda\SeoPaginas;
use MaisBlog\Agenda\Tipos;
use MaisBlog\Agenda\Vista\DivulgarVista;
use MaisBlog\Agenda\Vista\EventoVista;
use MaisBlog\Agenda\Vista\Formato;

/** SEO, GEO e AEO da agenda (0.3.9 e 0.3.10). "Agora" fixo: 2026-12-01 10:00 (UTC-3). */
final class TestSeoAgenda extends AgendaTestCase {

	private DateTimeImmutable $agora;

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'America/Sao_Paulo' );
		$this->set_permalink_structure( '/%postname%/' );
		Tipos::registrar();
		Publico::registrar_rotas();
		flush_rewrite_rules();
		$this->agora = new DateTimeImmutable( '2026-12-01 10:00:00', wp_timezone() );
		delete_option( Configuracoes::OPCAO_IMAGEM );
	}

	public function tear_down(): void {
		remove_all_filters( 'agenda_maisblog_aioseo_ativo' );
		remove_all_filters( 'agenda_maisblog_aioseo_manual' );
		remove_all_filters( 'agenda_maisblog_logo_organizacao' );
		parent::tear_down();
	}

	private function evento( string $titulo = 'Show de Natal', array $args = [], string $inicio = '2026-12-20 20:00:00', string $fim = '2026-12-20 23:00:00' ): int {
		$id = Fabrica::evento( $args + [ 'titulo' => $titulo, 'cidade' => 'americana', 'regra' => [ 'tipo' => 'unico', 'data' => substr( $inicio, 0, 10 ), 'hora_inicio' => substr( $inicio, 11, 5 ), 'hora_fim' => substr( $fim, 11, 5 ) ] ] );
		Ocorrencias::sincronizar( $id, [ [ 'inicio' => $inicio, 'fim' => $fim ] ] );
		return $id;
	}

	private function abrir( int $id ): void {
		$this->go_to( (string) get_permalink( $id ) );
	}

	// --- T1: título e description do evento ------------------------------------

	public function test_titulo_do_evento_com_cidade_e_dia(): void {
		$id = $this->evento( 'Pocket Show Matuto S.A.', [ 'cidade' => 'nova-odessa' ], '2026-12-10 18:00:00', '2026-12-10 22:00:00' );
		$this->assertSame( 'Pocket Show Matuto S.A. em Nova Odessa — 10/12', Seo::titulo_evento( $id, $this->agora ) );
	}

	public function test_titulo_do_evento_sem_cidade_nao_tem_o_trecho(): void {
		$id = $this->evento( 'Show', [ 'cidade' => '' ] );
		$this->assertSame( 'Show — 20/12', Seo::titulo_evento( $id, $this->agora ) );
	}

	public function test_titulo_do_evento_sem_data_nem_cidade_e_so_o_nome(): void {
		$id = Fabrica::evento( [ 'titulo' => 'Sem nada' ] );
		$this->assertSame( 'Sem nada', Seo::titulo_evento( $id, $this->agora ) );
	}

	public function test_titulo_do_evento_longo_fica_so_com_o_nome(): void {
		$nome = 'Festival Internacional de Musica e Artes Cenicas do Interior';
		$id   = $this->evento( $nome, [ 'cidade' => 'santa-barbara-doeste' ] );
		$this->assertGreaterThan( 60, mb_strlen( $nome . " em Santa Bárbara d'Oeste — 20/12" ) );
		$this->assertSame( $nome, Seo::titulo_evento( $id, $this->agora ) );
	}

	public function test_descricao_tem_gratis_e_hora_depois_do_dia(): void {
		$id = $this->evento( 'Show', [ 'local' => 'Teatro Municipal', 'gratuito' => true ] );
		$d  = Seo::descricao( $id, $this->agora );
		$this->assertStringStartsWith( 'Domingo, 20 de dezembro às 20h · Grátis · Teatro Municipal · Americana', $d );
	}

	public function test_descricao_de_evento_pago_nao_diz_gratis(): void {
		$id = $this->evento( 'Show', [ 'gratuito' => false ] );
		$this->assertStringNotContainsString( 'Grátis', Seo::descricao( $id, $this->agora ) );
	}

	public function test_descricao_de_evento_cancelado_ou_encerrado(): void {
		$cancelado = $this->evento( 'Show', [ 'cancelado' => true ] );
		$this->assertStringStartsWith( 'Evento cancelado.', Seo::descricao( $cancelado, $this->agora ) );
		$passado = $this->evento( 'Antigo', [], '2026-11-01 20:00:00', '2026-11-01 23:00:00' );
		$this->assertStringStartsWith( 'Evento encerrado.', Seo::descricao( $passado, $this->agora ) );
		$marcado = $this->evento( 'Marcado' );
		update_post_meta( $marcado, '_agenda_encerrado', '1' );
		$this->assertStringStartsWith( 'Evento encerrado.', Seo::descricao( $marcado, $this->agora ) );
		$this->assertLessThanOrEqual( 155, mb_strlen( Seo::descricao( $marcado, $this->agora ) ) );
	}

	// --- T1: filtros do AIOSEO ---------------------------------------------------

	public function test_filtros_do_aioseo_entregam_titulo_e_description_do_evento(): void {
		add_filter( 'agenda_maisblog_aioseo_ativo', '__return_true' );
		$id = $this->evento( 'Pocket Show', [ 'cidade' => 'nova-odessa', 'local' => 'Rodoviária' ] );
		$this->abrir( $id );
		$this->assertSame( 'Pocket Show em Nova Odessa — 20/12 • +blog', Seo::filtrar_titulo_aioseo( 'Pocket Show • +blog' ) );
		$this->assertStringStartsWith( 'Domingo, 20 de dezembro às 20h · Grátis · Rodoviária · Nova Odessa', Seo::filtrar_descricao_aioseo( 'qualquer coisa' ) );
	}

	public function test_filtros_do_aioseo_respeitam_valor_manual_do_editor(): void {
		$id = $this->evento( 'Pocket Show' );
		$this->abrir( $id );
		add_filter(
			'agenda_maisblog_aioseo_manual',
			static fn( $v, $post, $campo ) => in_array( $campo, [ 'title', 'description' ], true ) ? true : $v,
			10,
			3
		);
		$this->assertSame( 'Meu título • +blog', Seo::filtrar_titulo_aioseo( 'Meu título • +blog' ) );
		$this->assertSame( 'Minha descrição', Seo::filtrar_descricao_aioseo( 'Minha descrição' ) );
	}

	public function test_filtros_do_aioseo_ignoram_outras_paginas(): void {
		$id = $this->evento( 'Pocket Show' );
		$this->go_to( '/' );
		$this->assertSame( 'Pocket Show • +blog', Seo::filtrar_titulo_aioseo( 'Pocket Show • +blog' ) );
		$this->assertSame( 'x', Seo::filtrar_descricao_aioseo( 'x' ) );
		$pendente = Fabrica::evento( [ 'titulo' => 'Pendente', 'status' => 'pending' ] );
		unset( $id, $pendente );
	}

	public function test_sem_aioseo_o_evento_imprime_description_e_og(): void {
		$id = $this->evento( 'Pocket Show', [ 'cidade' => 'nova-odessa' ] );
		$capa = Fabrica::capa( $id );
		update_post_meta( $capa, '_wp_attached_file', '2026/12/capa.jpg' );
		$this->abrir( $id );
		ob_start();
		Seo::imprimir();
		$html = (string) ob_get_clean();
		$this->assertSame( 1, substr_count( $html, 'name="description"' ) );
		$this->assertSame( 1, substr_count( $html, 'property="og:title"' ) );
		$this->assertStringContainsString( 'content="Pocket Show em Nova Odessa — 20/12"', $html );
		$this->assertStringContainsString( 'property="og:image"', $html );
		$this->assertStringContainsString( 'application/ld+json', $html );
	}

	public function test_com_aioseo_o_evento_so_imprime_json_ld(): void {
		add_filter( 'agenda_maisblog_aioseo_ativo', '__return_true' );
		$id = $this->evento( 'Pocket Show' );
		$this->abrir( $id );
		ob_start();
		Seo::imprimir();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'application/ld+json', $html );
		$this->assertStringNotContainsString( 'og:title', $html );
		$this->assertStringNotContainsString( 'name="description"', $html );
	}

	// --- T2: resumo em texto -------------------------------------------------------

	private function texto( string $html ): string {
		return html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
	}

	public function test_resumo_de_evento_gratuito_com_local_e_endereco(): void {
		$id    = $this->evento( 'Pocket Show', [ 'cidade' => 'nova-odessa', 'local' => 'Rodoviária de Nova Odessa' ], '2026-12-16 18:00:00', '2026-12-16 21:00:00' );
		$local = (int) get_post_meta( $id, '_agenda_local_id', true );
		update_post_meta( $local, '_agenda_rua', 'Rua X' );
		update_post_meta( $local, '_agenda_numero', '123' );
		wp_set_object_terms( $local, 'nova-odessa', 'agenda_cidade' );
		$html = EventoVista::resumo( $id, $this->agora );
		$this->assertStringStartsWith( '<p class="agenda-evento__resumo">Pocket Show acontece', $html );
		$this->assertStringNotContainsString( '<strong>', $html, 'o nome já está no título; sem negrito no resumo' );
		$this->assertSame(
			'Pocket Show acontece na quarta-feira, 16 de dezembro de 2026, às 18h, na Rodoviária de Nova Odessa (Rua X, 123, Nova Odessa – SP). Entrada gratuita.',
			$this->texto( $html )
		);
	}

	public function test_resumo_de_evento_pago_com_ingresso(): void {
		$id = $this->evento( 'Peça', [ 'gratuito' => false ] );
		update_post_meta( $id, '_agenda_preco', 'R$ 40' );
		update_post_meta( $id, '_agenda_link_ingresso', 'https://ingressos.example.org/peca' );
		$html = EventoVista::resumo( $id, $this->agora );
		$this->assertStringContainsString( 'Ingresso: R$ 40.', $this->texto( $html ) );
		$this->assertStringContainsString( 'href="https://ingressos.example.org/peca"', $html );
		$this->assertStringNotContainsString( 'Entrada gratuita', $html );
	}

	public function test_resumo_recorrente_traz_proxima_e_outras_datas(): void {
		$id = $this->evento( 'Feira' );
		Ocorrencias::sincronizar(
			$id,
			[
				[ 'inicio' => '2026-12-05 09:00:00', 'fim' => '2026-12-05 12:00:00' ],
				[ 'inicio' => '2026-12-12 09:00:00', 'fim' => '2026-12-12 12:00:00' ],
				[ 'inicio' => '2026-12-19 09:00:00', 'fim' => '2026-12-19 12:00:00' ],
				[ 'inicio' => '2026-12-26 09:00:00', 'fim' => '2026-12-26 12:00:00' ],
				[ 'inicio' => '2027-01-02 09:00:00', 'fim' => '2027-01-02 12:00:00' ],
			]
		);
		$t = $this->texto( EventoVista::resumo( $id, $this->agora ) );
		$this->assertStringContainsString( 'Feira tem 5 datas na agenda. A próxima é no sábado, 5 de dezembro de 2026, às 9h', $t );
		$this->assertStringContainsString( 'Depois: sábado (12/12), sábado (19/12), sábado (26/12) e mais 1 data (veja a lista abaixo).', $t );
		$this->assertStringNotContainsString( '02/01', $t, 'no máximo 3 outras datas' );
	}

	public function test_resumo_recorrente_com_poucas_datas_e_aspas_do_titulo(): void {
		$id = $this->evento( 'Exposição "Carolina"' );
		Ocorrencias::sincronizar(
			$id,
			[
				[ 'inicio' => '2026-12-11 09:00:00', 'fim' => '2026-12-11 17:00:00' ],
				[ 'inicio' => '2026-12-14 09:00:00', 'fim' => '2026-12-14 17:00:00' ],
				[ 'inicio' => '2027-01-04 09:00:00', 'fim' => '2027-01-04 17:00:00' ],
			]
		);
		$t = $this->texto( EventoVista::resumo( $id, $this->agora ) );
		$this->assertStringStartsWith( 'Exposição “Carolina” tem 3 datas na agenda. A próxima é na sexta-feira, 11 de dezembro de 2026, às 9h', $t );
		$this->assertStringContainsString( 'Depois: segunda (14/12) e segunda (04/01/2027).', $t );
	}

	public function test_resumo_sem_local_usa_a_cidade_e_nao_tem_dados_pessoais(): void {
		$id = $this->evento( 'Roda de samba', [ 'cidade' => 'americana' ] );
		update_post_meta( $id, '_agenda_enviado_por_email', 'segredo@example.org' );
		update_post_meta( $id, '_agenda_organizador', 'Fulano Secreto' );
		$t = $this->texto( EventoVista::resumo( $id, $this->agora ) );
		$this->assertStringContainsString( 'em Americana – SP', $t );
		$this->assertStringNotContainsString( 'segredo', $t );
		$this->assertStringNotContainsString( 'Fulano', $t );
	}

	public function test_resumo_usa_o_artigo_certo_do_dia_da_semana(): void {
		$domingo = $this->evento( 'Roda' ); // 20/12/2026 é domingo.
		$this->assertStringContainsString( 'acontece no domingo, 20 de dezembro de 2026, às 20h', $this->texto( EventoVista::resumo( $domingo, $this->agora ) ) );
		$cancelado = $this->evento( 'Cancelado', [ 'cancelado' => true ], '2026-12-22 20:00:00', '2026-12-22 22:00:00' );
		$this->assertStringContainsString( 'Evento cancelado. Cancelado estava marcado para a terça-feira, 22 de dezembro', $this->texto( EventoVista::resumo( $cancelado, $this->agora ) ) );
		$passado = $this->evento( 'Antigo', [], '2026-11-07 20:00:00', '2026-11-07 22:00:00' );
		$this->assertStringContainsString( 'aconteceu no sábado, 7 de novembro de 2026', $this->texto( EventoVista::resumo( $passado, $this->agora ) ) );
	}

	public function test_resumo_aparece_na_pagina_do_evento_antes_das_imagens(): void {
		$id   = $this->evento( 'Pocket Show' );
		$html = Publico::render_evento( $id );
		$this->assertSame( 1, substr_count( $html, 'agenda-evento__resumo' ) );
		$this->assertLessThan( strpos( $html, 'agenda__acoes' ), strpos( $html, 'agenda-evento__resumo' ) );
	}

	// --- T3: local -------------------------------------------------------------------

	private function local_com_endereco(): int {
		$ev    = $this->evento( 'Show no teatro', [ 'local' => 'Teatro Municipal' ] );
		$local = (int) get_post_meta( $ev, '_agenda_local_id', true );
		update_post_meta( $local, '_agenda_rua', 'Rua das Flores' );
		update_post_meta( $local, '_agenda_numero', '123' );
		wp_set_object_terms( $local, 'americana', 'agenda_cidade' );
		return $local;
	}

	public function test_descricao_do_local_com_eventos(): void {
		$local = $this->local_com_endereco();
		$this->assertSame( 'Teatro Municipal, Rua das Flores, 123 em Americana. 1 evento próximo na agenda do +blog.', Seo::descricao_local( $local, $this->agora ) );
		$this->evento( 'Outro show', [ 'local' => 'Teatro Municipal' ], '2026-12-22 20:00:00', '2026-12-22 22:00:00' );
		$this->assertStringContainsString( '2 eventos próximos', Seo::descricao_local( $local, $this->agora ) );
	}

	public function test_descricao_do_local_sem_eventos(): void {
		$local = (int) self::factory()->post->create( [ 'post_type' => 'agenda_local', 'post_title' => 'Praça Central', 'post_status' => 'publish' ] );
		$this->assertSame( 'Praça Central. Veja os eventos na agenda do +blog.', Seo::descricao_local( $local, $this->agora ) );
	}

	public function test_json_ld_place_do_local(): void {
		$local = $this->local_com_endereco();
		$d     = Seo::json_ld_local( $local );
		$this->assertSame( 'https://schema.org', $d['@context'] );
		$this->assertSame( 'Place', $d['@type'] );
		$this->assertSame( 'Teatro Municipal', $d['name'] );
		$this->assertSame( 'Rua das Flores, 123', $d['address']['streetAddress'] );
		$this->assertSame( 'Americana', $d['address']['addressLocality'] );
		$this->assertSame( get_permalink( $local ), $d['url'] );
	}

	public function test_local_mesclado_ou_rascunho_nao_tem_place(): void {
		$local = $this->local_com_endereco();
		$outro = $this->local_com_endereco();
		update_post_meta( $local, '_agenda_mesclado_em', $outro );
		$this->assertNull( Seo::json_ld_local( $local ) );
		$rascunho = (int) self::factory()->post->create( [ 'post_type' => 'agenda_local', 'post_status' => 'draft' ] );
		$this->assertNull( Seo::json_ld_local( $rascunho ) );
	}

	public function test_local_entrega_description_pelo_filtro_do_aioseo(): void {
		add_filter( 'agenda_maisblog_aioseo_ativo', '__return_true' );
		$local = $this->local_com_endereco();
		$this->abrir( $local );
		$this->assertStringStartsWith( 'Teatro Municipal, Rua das Flores, 123 em Americana.', Seo::filtrar_descricao_aioseo( '' ) );
		ob_start();
		Seo::imprimir();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '"@type":"Place"', $html );
		$this->assertStringNotContainsString( 'og:title', $html );
	}

	// --- T4: lista -----------------------------------------------------------------------

	public function test_titulos_das_listas(): void {
		$this->assertSame( "Agenda cultural de Americana, Santa Bárbara d'Oeste e Nova Odessa", SeoPaginas::titulo_lista( '' ) );
		$this->assertSame( 'Agenda de Americana: shows, teatro e eventos', SeoPaginas::titulo_lista( 'americana' ) );
		$this->go_to( '/agenda/americana/' );
		$this->assertSame( 'Agenda de Americana: shows, teatro e eventos — +blog', wp_get_document_title() );
	}

	public function test_description_da_lista_tem_ate_155_caracteres(): void {
		$d = SeoPaginas::descricao_lista( '', $this->agora );
		$this->assertLessThanOrEqual( 155, mb_strlen( $d ) );
		$this->assertStringContainsString( "Americana, Santa Bárbara d'Oeste e Nova Odessa", $d );
		$this->assertStringContainsString( 'pela equipe do +blog', $d );
	}

	public function test_description_da_cidade_conta_eventos_dos_proximos_30_dias(): void {
		$this->evento( 'A', [ 'cidade' => 'americana' ], '2026-12-10 20:00:00', '2026-12-10 22:00:00' );
		$this->evento( 'B', [ 'cidade' => 'americana' ], '2026-12-20 20:00:00', '2026-12-20 22:00:00' );
		$this->evento( 'C', [ 'cidade' => 'americana' ], '2027-03-20 20:00:00', '2027-03-20 22:00:00' );
		$this->evento( 'D', [ 'cidade' => 'nova-odessa' ], '2026-12-12 20:00:00', '2026-12-12 22:00:00' );
		$d = SeoPaginas::descricao_lista( 'americana', $this->agora );
		$this->assertStringContainsString( '2 eventos nos próximos 30 dias em Americana', $d );
		$this->assertLessThanOrEqual( 155, mb_strlen( $d ) );
		$this->assertStringNotContainsString( 'nos próximos 30 dias', SeoPaginas::descricao_lista( 'santa-barbara-doeste', $this->agora ) );
	}

	public function test_cabecalho_da_lista_tem_og_completo_e_item_list(): void {
		$a = $this->evento( 'Evento A', [ 'cidade' => 'americana' ] );
		$this->evento( 'Evento B', [ 'cidade' => 'americana' ], '2026-12-21 20:00:00', '2026-12-21 22:00:00' );
		$html = SeoPaginas::cabecalho_lista( '', $this->agora, [ 'pagina' => 1 ] );
		foreach ( [ 'og:type" content="website"', 'og:title" content="Agenda cultural de', 'og:description', 'og:url" content="' . home_url( '/agenda/' ) . '"', 'twitter:card" content="summary"', 'twitter:title', 'name="description"', 'rel="canonical"' ] as $trecho ) {
			$this->assertStringContainsString( $trecho, $html, $trecho );
		}
		$this->assertSame( 1, substr_count( $html, 'og:title' ) );
		preg_match( '#<script type="application/ld\+json">(.*?)</script>#s', $html, $m );
		$json = json_decode( $m[1], true );
		$this->assertSame( 'ItemList', $json['@type'] );
		$this->assertSame( [ 1, 2 ], array_column( $json['itemListElement'], 'position' ) );
		$this->assertSame( get_permalink( $a ), $json['itemListElement'][0]['url'] );
		$this->assertSame( [ 'position', 'url' ], array_values( array_diff( array_keys( $json['itemListElement'][0] ), [ '@type' ] ) ) );
	}

	public function test_item_list_tem_no_maximo_20_itens(): void {
		for ( $i = 0; $i < 25; $i++ ) {
			$this->evento( "Evento $i", [ 'cidade' => 'americana' ], '2026-12-20 ' . sprintf( '%02d', 8 + ( $i % 12 ) ) . ':00:00', '2026-12-20 23:00:00' );
		}
		$lista = SeoPaginas::item_list( '', $this->agora );
		$this->assertCount( 20, $lista['itemListElement'] );
	}

	public function test_item_list_so_sem_filtro_e_na_primeira_pagina(): void {
		$this->evento( 'Evento A' );
		$this->assertStringContainsString( 'ItemList', SeoPaginas::cabecalho_lista( 'americana', $this->agora, [ 'cidade' => 'americana', 'pagina' => 1 ] ) );
		$this->assertStringNotContainsString( 'ItemList', SeoPaginas::cabecalho_lista( '', $this->agora, [ 'periodo' => 'hoje', 'pagina' => 1 ] ) );
		$this->assertStringNotContainsString( 'ItemList', SeoPaginas::cabecalho_lista( '', $this->agora, [ 'pagina' => 2 ] ) );
	}

	public function test_item_list_sem_eventos_nao_imprime(): void {
		$this->assertNull( SeoPaginas::item_list( '', $this->agora ) );
	}

	public function test_robots_noindex_follow_com_filtro_na_url(): void {
		$this->go_to( '/agenda/?periodo=hoje' );
		$_GET = [ 'periodo' => 'hoje' ]; // go_to não preenche $_GET.
		$this->assertSame( 'noindex, follow', SeoPaginas::robots_da_pagina() );
		$r = SeoPaginas::filtrar_robots( [ 'max-image-preview' => 'large' ] );
		$this->assertTrue( $r['noindex'] );
		$this->assertTrue( $r['follow'] );
	}

	public function test_robots_nao_mexe_nas_urls_limpas(): void {
		$this->go_to( '/agenda/' );
		$this->assertNull( SeoPaginas::robots_da_pagina() );
		$this->go_to( '/agenda/americana/' );
		$this->assertNull( SeoPaginas::robots_da_pagina() );
		$this->assertArrayNotHasKey( 'noindex', SeoPaginas::filtrar_robots( [] ) );
	}

	public function test_robots_com_aioseo_sai_direto_no_head_e_cobre_a_comunidade(): void {
		add_filter( 'agenda_maisblog_aioseo_ativo', '__return_true' );
		$this->go_to( '/agenda/?q=samba' );
		$_GET = [ 'q' => 'samba' ];
		ob_start();
		SeoPaginas::imprimir_robots();
		$this->assertSame( '<meta name="robots" content="noindex, follow">' . "\n", (string) ob_get_clean() );
		$this->assertArrayNotHasKey( 'noindex', SeoPaginas::filtrar_robots( [] ), 'com AIOSEO o wp_robots é apagado por ele; não duplicar' );

		$_GET = [];
		$this->go_to( '/agenda/entrar/' );
		ob_start();
		SeoPaginas::imprimir_robots();
		$this->assertSame( '<meta name="robots" content="noindex, nofollow">' . "\n", (string) ob_get_clean() );
		$this->go_to( '/agenda/' );
		ob_start();
		SeoPaginas::imprimir_robots();
		$this->assertSame( '', (string) ob_get_clean() );
	}

	// --- T4: imagem de compartilhamento -----------------------------------------------

	private function capa_url( int $evento ): void {
		$capa = Fabrica::capa( $evento );
		update_post_meta( $capa, '_wp_attached_file', '2026/12/capa-' . $evento . '.jpg' );
	}

	public function test_imagem_cadeia_configuracao_destaque_proximo_logo_nada(): void {
		$this->assertSame( '', SeoPaginas::imagem( '', $this->agora ), 'sem nada' );

		add_filter( 'agenda_maisblog_logo_organizacao', static fn() => 'https://exemplo.test/logo.png' );
		$this->assertSame( 'https://exemplo.test/logo.png', SeoPaginas::imagem( '', $this->agora ), 'logo' );

		$proximo = $this->evento( 'Proximo' );
		$this->capa_url( $proximo );
		$this->assertStringContainsString( 'capa-' . $proximo, SeoPaginas::imagem( '', $this->agora ), 'capa do próximo evento' );

		$dest = $this->evento( 'Destaque', [], '2026-12-25 20:00:00', '2026-12-25 22:00:00' );
		update_post_meta( $dest, '_agenda_nivel_patrocinio', 'destaque_regional' );
		$this->capa_url( $dest );
		$this->assertStringContainsString( 'capa-' . $dest, SeoPaginas::imagem( '', $this->agora ), 'capa do destaque' );

		$anexo = Fabrica::capa( 0 );
		update_post_meta( $anexo, '_wp_attached_file', '2026/12/escolhida.jpg' );
		update_option( Configuracoes::OPCAO_IMAGEM, $anexo );
		$this->assertStringContainsString( 'escolhida.jpg', SeoPaginas::imagem( '', $this->agora ), 'imagem das configurações' );
	}

	public function test_configuracoes_salvam_a_imagem_de_compartilhamento(): void {
		$dono = (int) self::factory()->user->create( [ 'role' => 'administrator' ] );
		( new \WP_User( $dono ) )->add_cap( 'agenda_patrocinio' );
		$dados = [ 'agenda_contato_email' => '', 'agenda_contato_whatsapp' => '', 'agenda_cabecalho_ip' => 'REMOTE_ADDR' ];
		$anexo = Fabrica::capa( 0 );
		update_post_meta( $anexo, '_wp_attached_file', '2026/12/imagem.jpg' );
		$this->assertTrue( Configuracoes::salvar( $dados + [ 'agenda_imagem_compartilhamento' => (string) $anexo ], $dono ) );
		$this->assertSame( $anexo, (int) get_option( Configuracoes::OPCAO_IMAGEM ) );
		$this->assertTrue( Configuracoes::salvar( $dados, $dono ), 'sem o campo, não mexe' );
		$this->assertSame( $anexo, (int) get_option( Configuracoes::OPCAO_IMAGEM ) );
		$post = (int) self::factory()->post->create();
		$this->assertWPError( Configuracoes::salvar( $dados + [ 'agenda_imagem_compartilhamento' => (string) $post ], $dono ) );
		$this->assertTrue( Configuracoes::salvar( $dados + [ 'agenda_imagem_compartilhamento' => '' ], $dono ) );
		$this->assertSame( 0, (int) get_option( Configuracoes::OPCAO_IMAGEM ) );
	}

	// --- T4: SASWP -----------------------------------------------------------------------

	public function test_saswp_nao_ve_pagina_de_contato_nas_paginas_virtuais(): void {
		$this->go_to( '/agenda/' );
		$this->assertSame( [], SeoPaginas::sem_pagina_virtual( [ false ] ) );
		$this->go_to( '/agenda/como-divulgar/' );
		$this->assertSame( [], SeoPaginas::sem_pagina_virtual( [ false ] ) );
		$id = $this->evento( 'Show' );
		$this->abrir( $id );
		$this->assertSame( [ 5 ], SeoPaginas::sem_pagina_virtual( [ 5 ] ), 'páginas reais não mudam' );
		$this->go_to( '/' );
		$this->assertSame( [ 7 ], SeoPaginas::sem_pagina_virtual( [ 7 ] ) );
	}

	public function test_migalhas_trocam_o_arquivo_inexistente_por_agenda(): void {
		$id = $this->evento( 'Show' );
		$this->abrir( $id );
		$lista = [
			'@type'           => 'BreadcrumbList',
			'itemListElement' => [
				[ '@type' => 'ListItem', 'position' => 1, 'item' => [ '@id' => 'https://maisblog.com.br', 'name' => '+blog' ] ],
				[ '@type' => 'ListItem', 'position' => 2, 'item' => [ '@id' => home_url( '/agenda_evento/' ), 'name' => 'Eventos' ] ],
				[ '@type' => 'ListItem', 'position' => 3, 'item' => [ '@id' => get_permalink( $id ), 'name' => 'Show' ] ],
			],
		];
		$r = SeoPaginas::migalhas_da_agenda( $lista );
		$this->assertSame( [ '@id' => home_url( '/agenda/' ), 'name' => 'Agenda' ], $r['itemListElement'][1]['item'] );
		$this->assertSame( $lista['itemListElement'][0], $r['itemListElement'][0] );
		$this->assertSame( $lista['itemListElement'][2], $r['itemListElement'][2] );
		$lista['itemListElement'][1]['item']['@id'] = home_url( '/agenda_local/' );
		$this->assertSame( 'Agenda', SeoPaginas::migalhas_da_agenda( $lista )['itemListElement'][1]['item']['name'], 'vale para o local também' );
	}

	public function test_migalhas_de_posts_e_paginas_ficam_como_estao(): void {
		$post  = self::factory()->post->create( [ 'post_title' => 'Notícia' ] );
		$lista = [
			'itemListElement' => [
				[ 'position' => 2, 'item' => [ '@id' => home_url( '/agenda_evento/' ), 'name' => 'Eventos' ] ],
			],
		];
		$this->go_to( get_permalink( $post ) );
		$this->assertSame( $lista, SeoPaginas::migalhas_da_agenda( $lista ) );
		$this->go_to( '/' );
		$this->assertSame( $lista, SeoPaginas::migalhas_da_agenda( $lista ) );
		$this->assertSame( 'x', SeoPaginas::migalhas_da_agenda( 'x' ) );
	}

	public function test_migalhas_so_trocam_itens_do_arquivo_do_tipo(): void {
		$id = $this->evento( 'Show' );
		$this->abrir( $id );
		$lista = [ 'itemListElement' => [ [ 'item' => [ '@id' => home_url( '/musica/' ), 'name' => 'Música' ] ] ] ];
		$this->assertSame( $lista, SeoPaginas::migalhas_da_agenda( $lista ) );
	}

	// --- Sitemap de termos: lastmod ------------------------------------------------------

	private function entrada_termo( string $lastmod ): array {
		return [ 'loc' => 'https://x.test/c/', 'lastmod' => $lastmod, 'priority' => 0.5 ];
	}

	public function test_lastmod_do_termo_sem_data_usa_o_post_publicado_mais_recente(): void {
		$cat   = self::factory()->category->create( [ 'name' => 'Folha' ] );
		$velho = self::factory()->post->create( [ 'post_category' => [ $cat ] ] );
		$novo  = self::factory()->post->create( [ 'post_category' => [ $cat ] ] );
		$rasc  = self::factory()->post->create( [ 'post_category' => [ $cat ], 'post_status' => 'draft' ] );
		global $wpdb;
		$wpdb->update( $wpdb->posts, [ 'post_modified_gmt' => '2026-11-01 10:00:00' ], [ 'ID' => $velho ] );
		$wpdb->update( $wpdb->posts, [ 'post_modified_gmt' => '2026-12-05 12:30:00' ], [ 'ID' => $novo ] );
		$wpdb->update( $wpdb->posts, [ 'post_modified_gmt' => '2026-12-09 12:30:00' ], [ 'ID' => $rasc ] );
		foreach ( [ '', '1970-01-01T00:00:00+00:00', '1999-12-31T23:59:59+00:00', 'lixo' ] as $ruim ) {
			$r = Sitemap::corrigir_lastmod_do_termo( $this->entrada_termo( $ruim ), $cat, 'category' );
			$this->assertSame( '2026-12-05T12:30:00+00:00', $r['lastmod'], "lastmod '$ruim'" );
			$this->assertSame( 0.5, $r['priority'], 'o resto da entrada não muda' );
		}
	}

	public function test_lastmod_do_termo_inclui_as_filhas(): void {
		$mae   = self::factory()->category->create( [ 'name' => 'Mãe' ] );
		$filha = self::factory()->category->create( [ 'name' => 'Filha', 'parent' => $mae ] );
		$post  = self::factory()->post->create( [ 'post_category' => [ $filha ] ] );
		global $wpdb;
		$wpdb->update( $wpdb->posts, [ 'post_modified_gmt' => '2026-12-07 08:00:00' ], [ 'ID' => $post ] );
		$r = Sitemap::corrigir_lastmod_do_termo( $this->entrada_termo( '1970-01-01T00:00:00+00:00' ), $mae, 'category' );
		$this->assertSame( '2026-12-07T08:00:00+00:00', $r['lastmod'] );
	}

	public function test_lastmod_valido_do_termo_nao_e_tocado(): void {
		$cat = self::factory()->category->create( [ 'name' => 'Com data' ] );
		self::factory()->post->create( [ 'post_category' => [ $cat ] ] );
		$e = $this->entrada_termo( '2026-12-01T10:00:00+00:00' );
		$this->assertSame( $e, Sitemap::corrigir_lastmod_do_termo( $e, $cat, 'category' ) );
	}

	public function test_termo_sem_post_publicado_fica_sem_lastmod_e_outras_taxonomias_nao_mudam(): void {
		$vazia = self::factory()->category->create( [ 'name' => 'Vazia' ] );
		$r     = Sitemap::corrigir_lastmod_do_termo( $this->entrada_termo( '1970-01-01T00:00:00+00:00' ), $vazia, 'category' );
		$this->assertSame( '', $r['lastmod'] );
		$e = $this->entrada_termo( '1970-01-01T00:00:00+00:00' );
		$this->assertSame( $e, Sitemap::corrigir_lastmod_do_termo( $e, $vazia, 'product_cat' ) );
		$this->assertSame( 'x', Sitemap::corrigir_lastmod_do_termo( 'x', 1, 'category' ) );
	}

	public function test_o_filtro_do_aioseo_esta_registrado(): void {
		Sitemap::iniciar();
		$this->assertNotFalse( has_filter( 'aioseo_sitemap_term', [ Sitemap::class, 'corrigir_lastmod_do_termo' ] ) );
		SeoPaginas::iniciar();
		$this->assertNotFalse( has_filter( 'saswp_modify_breadcrumb_output', [ SeoPaginas::class, 'migalhas_da_agenda' ] ) );
	}

	// --- T5: como divulgar -------------------------------------------------------------------

	public function test_faq_json_ld_igual_ao_texto_visivel(): void {
		$html = DivulgarVista::render();
		preg_match_all( '#<dt>(.*?)</dt><dd>(.*?)</dd>#s', $html, $m, PREG_SET_ORDER );
		$visivel = [];
		foreach ( $m as $par ) {
			$visivel[] = [ html_entity_decode( wp_strip_all_tags( $par[1] ), ENT_QUOTES, 'UTF-8' ), html_entity_decode( wp_strip_all_tags( $par[2] ), ENT_QUOTES, 'UTF-8' ) ];
		}
		$faq = SeoPaginas::faq();
		$this->assertSame( 'FAQPage', $faq['@type'] );
		$json = [];
		foreach ( $faq['mainEntity'] as $q ) {
			$json[] = [ $q['name'], $q['acceptedAnswer']['text'] ];
		}
		$this->assertSame( $visivel, $json );
		$this->assertGreaterThanOrEqual( 4, count( $json ) );
		$todas = implode( ' ', array_column( $json, 1 ) );
		foreach ( [ 'grátis', '1 ingresso inteira', '2 ingressos', '3', 'e-mail', 'pagamento', 'confirmado' ] as $trecho ) {
			$this->assertStringContainsString( $trecho, $todas, $trecho );
		}
	}

	public function test_cabecalho_da_divulgacao_tem_og_e_faq(): void {
		$html = SeoPaginas::cabecalho_divulgar( $this->agora );
		$this->assertStringContainsString( 'og:title', $html );
		$this->assertStringContainsString( 'og:url" content="' . home_url( '/agenda/como-divulgar/' ), $html );
		$this->assertStringContainsString( '"@type":"FAQPage"', $html );
		$this->assertSame( 1, substr_count( $html, 'og:description' ) );
	}

	// --- T6: texto do evento pago ----------------------------------------------------------------

	public function test_email_de_evento_pago_fala_em_pagamento_antes_de_entrar_na_agenda(): void {
		$this->capturar_emails();
		$org = Fabrica::organizador();
		$id  = Fabrica::evento( [ 'titulo' => 'Pago', 'status' => 'pending', 'gratuito' => false ] );
		wp_update_post( [ 'ID' => $id, 'post_author' => $org ] );
		update_post_meta( $id, '_agenda_enviado_por', $org );
		Emails::evento_recebido( $id );
		$msg = $this->emails() ? $this->emails()[0]['message'] : '';
		$this->assertStringContainsString( 'vamos te enviar por e-mail os dados para pagamento', $msg );
		$this->assertStringContainsString( 'assim que o pagamento for confirmado', $msg );
		$this->assertStringNotContainsString( 'se ele for aprovado', $msg );
	}

	public function test_textos_antigos_de_aprovacao_sumiram_da_divulgacao(): void {
		$html = DivulgarVista::render();
		$this->assertStringNotContainsString( 'após a aprovação', $html );
		$this->assertStringContainsString( 'depois da confirmação do pagamento', $html );
	}

	// --- 0.3.10: maiúscula, artigo do local e sitemap ----------------------------------

	public function test_descricao_comeca_com_maiuscula(): void {
		$id = $this->evento( 'Show' );
		$this->assertMatchesRegularExpression( '/^\p{Lu}/u', Seo::descricao( $id, $this->agora ) );
		// Dia da semana acentuado ("sábado"): multibyte não pode quebrar o início.
		$sab = $this->evento( 'Sab', [], '2026-12-19 20:00:00', '2026-12-19 23:00:00' );
		$this->assertStringStartsWith( 'Sábado, 19 de dezembro', Seo::descricao( $sab, $this->agora ) );
		$this->assertStringStartsWith( 'Evento cancelado.', Seo::descricao( $this->evento( 'C', [ 'cancelado' => true ] ), $this->agora ) );
	}

	public function test_preco_so_numero_ganha_reais(): void {
		$this->assertSame( 'R$ 5', Formato::preco( '5' ) );
		$this->assertSame( 'R$ 20,00', Formato::preco( ' 20,00 ' ) );
		$this->assertSame( 'R$ 30', Formato::preco( 'R$ 30' ) );
		$this->assertSame( 'A partir de 20', Formato::preco( 'A partir de 20' ) );
		$this->assertSame( '', Formato::preco( '' ) );
	}

	/** @dataProvider preposicoes */
	public function test_preposicao_do_local( string $nome, string $esperado ): void {
		$this->assertSame( $esperado, Formato::preposicao_local( $nome ) );
	}

	public static function preposicoes(): array {
		return [
			'feminino'               => [ 'Rodoviária Nova Odessa', 'na' ],
			'feminino sem acento'    => [ 'praca da matriz', 'na' ],
			'feminino com caixa alta' => [ 'ESTAÇÃO Cultura', 'na' ],
			'casa amarela'           => [ 'Casa Amarela', 'na' ],
			'masculino'              => [ 'Teatro Municipal', 'no' ],
			'masculino com acento'   => [ 'Pátio do Shopping', 'no' ],
			'sigla'                  => [ 'Sesc Americana', 'no' ],
			'desconhecido'           => [ 'Villa Bar', 'em' ],
			'so a primeira palavra'  => [ 'Villa Teatro', 'em' ],
			'vazio'                  => [ '', 'em' ],
		];
	}

	public function test_resumo_usa_na_no_ou_em_conforme_o_local(): void {
		$na = $this->evento( 'A', [ 'local' => 'Rodoviária Nova Odessa' ] );
		$this->assertStringContainsString( ', na Rodoviária Nova Odessa', $this->texto( EventoVista::resumo( $na, $this->agora ) ) );
		$no = $this->evento( 'B', [ 'local' => 'Teatro Municipal' ] );
		$this->assertStringContainsString( ', no Teatro Municipal', $this->texto( EventoVista::resumo( $no, $this->agora ) ) );
		$em = $this->evento( 'C', [ 'local' => 'Villa Bar' ] );
		$this->assertStringContainsString( ', em Villa Bar', $this->texto( EventoVista::resumo( $em, $this->agora ) ) );
		$sem = $this->evento( 'D' );
		$this->assertStringContainsString( ', em Americana – SP', $this->texto( EventoVista::resumo( $sem, $this->agora ) ) );
	}

	public function test_sitemap_tem_lista_cidades_e_como_divulgar_e_mais_nada(): void {
		$locs = array_column( Sitemap::entradas(), 'loc' );
		$this->assertSame(
			[
				home_url( '/agenda/' ),
				home_url( '/agenda/americana/' ),
				home_url( '/agenda/santa-barbara-doeste/' ),
				home_url( '/agenda/nova-odessa/' ),
				home_url( '/agenda/como-divulgar/' ),
			],
			$locs
		);
		foreach ( $locs as $l ) {
			$this->assertStringNotContainsString( '?', $l );
			$this->assertDoesNotMatchRegularExpression( '#/(entrar|enviar|meus-eventos)/#', $l );
			$this->assertStringNotContainsString( 'sumare', $l );
		}
	}

	public function test_sitemap_lastmod_geral_e_por_cidade(): void {
		$a = $this->evento( 'A', [ 'cidade' => 'americana' ] );
		$n = $this->evento( 'N', [ 'cidade' => 'nova-odessa' ] );
		global $wpdb;
		$wpdb->update( $wpdb->posts, [ 'post_modified_gmt' => '2026-12-05 10:00:00' ], [ 'ID' => $a ] );
		$wpdb->update( $wpdb->posts, [ 'post_modified_gmt' => '2026-12-08 12:30:00' ], [ 'ID' => $n ] );
		clean_post_cache( $a );
		clean_post_cache( $n );
		$por = array_column( Sitemap::entradas(), 'lastmod', 'loc' );
		$this->assertSame( '2026-12-08T12:30:00+00:00', $por[ home_url( '/agenda/' ) ] );
		$this->assertSame( '2026-12-05T10:00:00+00:00', $por[ home_url( '/agenda/americana/' ) ] );
		$this->assertSame( '2026-12-08T12:30:00+00:00', $por[ home_url( '/agenda/nova-odessa/' ) ] );
		$this->assertSame( '', $por[ home_url( '/agenda/santa-barbara-doeste/' ) ] );
		$this->assertSame( '2026-12-10T00:00:00+00:00', $por[ home_url( '/agenda/como-divulgar/' ) ] );
	}

	public function test_sitemap_lastmod_ignora_evento_nao_publicado(): void {
		$a = $this->evento( 'A', [ 'cidade' => 'americana' ] );
		wp_update_post( [ 'ID' => $a, 'post_status' => 'draft' ] );
		$por = array_column( Sitemap::entradas(), 'lastmod', 'loc' );
		$this->assertSame( '', $por[ home_url( '/agenda/americana/' ) ] );
		$this->assertSame( '', $por[ home_url( '/agenda/' ) ] );
	}

	public function test_sitemap_xml_valido_e_escapado(): void {
		$xml = Sitemap::xml( [ [ 'loc' => 'https://x.test/a?b=1&c=2', 'lastmod' => '2026-12-10T00:00:00+00:00' ], [ 'loc' => 'https://x.test/b/', 'lastmod' => '' ] ] );
		$d   = simplexml_load_string( $xml );
		$this->assertNotFalse( $d );
		$this->assertCount( 2, $d->url );
		$this->assertSame( 'https://x.test/a?b=1&c=2', (string) $d->url[0]->loc );
		$this->assertSame( 1, substr_count( $xml, '<lastmod>' ) );
	}

	public function test_aioseo_indice_ganha_o_sub_sitemap_da_agenda(): void {
		add_filter( 'agenda_maisblog_aioseo_ativo', '__return_true' );
		$ind = apply_filters( 'aioseo_sitemap_indexes', [ [ 'loc' => 'https://x.test/post-sitemap.xml', 'lastmod' => '2026-01-01T00:00:00+00:00' ] ] );
		$this->assertCount( 2, $ind );
		$this->assertSame( home_url( '/agenda-sitemap.xml' ), $ind[1]['loc'] );
		$this->assertSame( 5, $ind[1]['count'] );
		$this->assertSame( 'https://x.test/post-sitemap.xml', $ind[0]['loc'] );
	}

	public function test_sem_aioseo_o_indice_nao_muda_e_o_nucleo_lista_as_paginas(): void {
		$this->assertSame( [ 'a' ], Sitemap::acrescentar_ao_indice( [ 'a' ] ) );
		$this->assertTrue( Sitemap::e_pedido( 'agenda-sitemap.xml' ) );
		$this->assertFalse( Sitemap::e_pedido( 'agenda/americana' ) );
		$prov = new SitemapProvider();
		$urls = array_column( $prov->get_url_list( 1 ), 'loc' );
		$this->assertContains( home_url( '/agenda/como-divulgar/' ), $urls );
		$this->assertCount( 5, $urls );
		$this->assertSame( [], $prov->get_url_list( 2 ) );
		$this->assertSame( 1, $prov->get_max_num_pages() );
	}

	public function test_nucleo_registra_o_provider_da_agenda(): void {
		$servidor = new \WP_Sitemaps();
		Sitemap::registrar_no_nucleo( $servidor );
		$this->assertInstanceOf( SitemapProvider::class, $servidor->registry->get_provider( 'agenda' ) );
		add_filter( 'agenda_maisblog_aioseo_ativo', '__return_true' );
		$outro = new \WP_Sitemaps();
		Sitemap::registrar_no_nucleo( $outro );
		$this->assertNull( $outro->registry->get_provider( 'agenda' ) );
	}
}
