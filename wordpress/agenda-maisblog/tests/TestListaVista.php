<?php
namespace MaisBlog\Agenda\Tests;

use DateTimeImmutable;
use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Consulta;
use MaisBlog\Agenda\Publico;
use MaisBlog\Agenda\Tipos;
use MaisBlog\Agenda\Vista\EnvioVista;

/**
 * Visual da lista (Plano 3, Task 2): cartão, faixa da semana, alternador de visões, filtros novos
 * e as duas decisões do dono R4 (pós-perfil vai para "Enviar evento") e R5 (motivo da rejeição na edição).
 */
final class TestListaVista extends AgendaTestCase {

	private DateTimeImmutable $agora;

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'America/Sao_Paulo' );
		$this->set_permalink_structure( '/%postname%/' );
		Tipos::registrar();
		Publico::registrar_rotas();
		flush_rewrite_rules();
		$this->agora = new DateTimeImmutable( '2026-12-01 10:00:00', wp_timezone() );
	}

	private function regra( string $data, string $ini = '20:00', string $fim = '23:00' ): array {
		return [ 'tipo' => 'unico', 'data' => $data, 'hora_inicio' => $ini, 'hora_fim' => $fim ];
	}

	private function lista( array $f = [] ): string {
		return Publico::render_lista( $f + [ 'agora' => $this->agora ] );
	}

	// --- Chamada para o público enviar evento -----------------------------

	public function test_lista_tem_botao_para_divulgar_evento(): void {
		Fabrica::evento( [ 'titulo' => 'Show de Natal', 'regra' => $this->regra( '2026-12-20' ) ] );
		$html = $this->lista();
		$this->assertStringContainsString( 'class="agenda__chamada"', $html );
		$this->assertStringContainsString( 'href="' . esc_url( Links::enviar() ) . '"', $html );
	}

	public function test_lista_vazia_e_calendario_tambem_tem_o_botao(): void {
		$this->assertStringContainsString( esc_url( Links::enviar() ), $this->lista( [ 'cidade' => 'americana' ] ), 'lista sem eventos' );
		$this->assertStringContainsString( esc_url( Links::enviar() ), $this->lista( [ 'visao' => 'mes' ] ), 'visão do mês' );
	}

// --- Evento primeiro no celular (0.3.7) --------------------------------

	private function varios( int $n ): void {
		for ( $i = 1; $i <= $n; $i++ ) {
			Fabrica::evento( [ 'titulo' => 'Evento ' . $i, 'regra' => $this->regra( '2026-12-' . sprintf( '%02d', 9 + $i ) ) ] );
		}
	}

	/** Posição do n-ésimo (1-based) card na lista. */
	private function pos_card( string $html, int $n ): int {
		$p = -1;
		for ( $i = 0; $i < $n; $i++ ) {
			$p = strpos( $html, '<article class="agenda__card', $p + 1 );
			$this->assertNotFalse( $p, 'card ' . ( $i + 1 ) );
		}
		return (int) $p;
	}

	public function test_ordem_do_topo_titulo_cidades_filtros_e_primeiro_card(): void {
		$this->varios( 2 );
		$html = $this->lista();
		$ordem = [];
		foreach ( [ 'agenda__titulo"', 'agenda__cidades', 'agenda__visoes', 'agenda__filtros-caixa', 'agenda__card' ] as $marca ) {
			$p = strpos( $html, $marca );
			$this->assertNotFalse( $p, $marca );
			$ordem[ $marca ] = $p;
		}
		$vistos = array_values( $ordem );
		$ordenado = $vistos;
		sort( $ordenado );
		$this->assertSame( $ordenado, $vistos, 'título, cidades, visões, Filtrar e só então o primeiro card' );
		$this->assertLessThan( strpos( $html, 'agenda__card' ), strpos( $html, 'agenda__filtros-caixa' ) );
	}

	public function test_link_divulgar_no_topo_com_a_url_de_enviar(): void {
		$this->varios( 1 );
		foreach ( [ [], [ 'cidade' => 'americana' ], [ 'visao' => 'mes' ] ] as $f ) {
			$html = $this->lista( $f );
			$this->assertMatchesRegularExpression( '#<a class="agenda__titulo-acao" href="' . preg_quote( esc_url( Links::enviar() ), '#' ) . '"><span class="agenda__titulo-acao-mais" aria-hidden="true">\+</span> Divulgar<span class="agenda__titulo-acao-resto"> evento</span></a>#', $html );
			$this->assertLessThan( strpos( $html, 'agenda__cidades' ), strpos( $html, 'agenda__titulo-acao' ) );
		}
	}

	public function test_chamada_entra_depois_do_terceiro_card(): void {
		$this->varios( 5 );
		$html = $this->lista();
		$this->assertSame( 1, substr_count( $html, 'class="agenda__chamada"' ) );
		$chamada = strpos( $html, 'class="agenda__chamada"' );
		$this->assertGreaterThan( $this->pos_card( $html, 3 ), $chamada );
		$this->assertLessThan( $this->pos_card( $html, 4 ), $chamada );
		$this->assertGreaterThan( strpos( $html, 'agenda__filtros-caixa' ), $chamada, 'a faixa saiu do topo' );
	}

	public function test_chamada_com_poucos_eventos_vai_depois_do_ultimo_card(): void {
		$this->varios( 2 );
		$html = $this->lista();
		$this->assertSame( 1, substr_count( $html, 'class="agenda__chamada"' ) );
		$this->assertGreaterThan( $this->pos_card( $html, 2 ), strpos( $html, 'class="agenda__chamada"' ) );
	}

	public function test_chamada_no_meio_do_dia_fica_entre_grupos(): void {
		// 2 eventos no dia 10 e 2 no dia 11: o 3º card é o 1º do segundo grupo; a faixa vem depois do grupo inteiro.
		foreach ( [ '2026-12-10', '2026-12-10', '2026-12-11', '2026-12-11' ] as $i => $dia ) {
			Fabrica::evento( [ 'titulo' => 'Dia ' . $i, 'regra' => $this->regra( $dia, sprintf( '%02d:00', 18 + $i ) ) ] );
		}
		$html = $this->lista();
		$chamada = strpos( $html, 'class="agenda__chamada"' );
		$this->assertSame( 2, substr_count( substr( $html, 0, $chamada ), '<section class="agenda__grupo">' ), 'depois de 2 grupos inteiros' );
		$this->assertSame( 4, substr_count( $html, '<article class="agenda__card' ) );
		$this->assertSame( 0, substr_count( substr( $html, $chamada ), '<article class="agenda__card' ) );
	}

	public function test_chamada_na_lista_vazia_vem_depois_da_mensagem(): void {
		$html = $this->lista( [ 'cidade' => 'americana' ] );
		$this->assertSame( 1, substr_count( $html, 'class="agenda__chamada"' ) );
		$this->assertGreaterThan( strpos( $html, 'Nenhum evento encontrado' ), strpos( $html, 'class="agenda__chamada"' ) );
	}

	public function test_chamada_nas_grades_vem_depois_da_grade(): void {
		$this->varios( 1 );
		foreach ( [ 'mes' => 'agenda__grade', 'semana' => 'agenda__semana-colunas' ] as $visao => $marca ) {
			$html = $this->lista( [ 'visao' => $visao ] );
			$this->assertSame( 1, substr_count( $html, 'class="agenda__chamada"' ), $visao );
			$this->assertGreaterThan( strpos( $html, $marca ), strpos( $html, 'class="agenda__chamada"' ), $visao );
		}
	}

	/** Recorta o HTML do botão "Filtros" (barra de ferramentas). */
	private function botao_filtros( string $html ): string {
		$this->assertSame( 1, preg_match( '#<button type="button" class="agenda__filtros-botao".*?</button>#s', $html, $m ) );
		return $m[0];
	}

	private function chips( string $html ): array {
		preg_match_all( '#<li class="agenda__chip"><span class="agenda__chip-texto">(.*?)</span><a class="agenda__chip-x" href="([^"]*)"#', $html, $m, PREG_SET_ORDER );
		return array_map( static fn( $x ) => [ html_entity_decode( $x[1] ), html_entity_decode( $x[2] ) ], $m );
	}

	public function test_botao_filtros_tem_aria_e_nenhum_painel_vem_aberto(): void {
		$this->varios( 1 );
		foreach ( [ [], [ 'categoria' => 'show', 'preco' => 'gratuito' ], [ 'q' => 'show' ], [ 'periodo' => 'hoje' ] ] as $f ) {
			$html = $this->lista( $f );
			$botao = $this->botao_filtros( $html );
			$this->assertStringContainsString( 'aria-controls="agenda-filtros"', $botao );
			$this->assertStringContainsString( 'aria-expanded="false"', $botao );
			$this->assertStringContainsString( 'aria-hidden="true"', $botao, 'ícone decorativo' );
			$this->assertStringContainsString( '<div class="agenda__filtros-caixa" id="agenda-filtros">', $html, 'painel sem classe de aberto' );
			$this->assertStringNotContainsString( '<details', $html );
			$this->assertStringNotContainsString( 'filtros-caixa--aberta', $html );
		}
	}

	public function test_sem_filtro_nao_ha_selo_nem_chips_nem_limpar(): void {
		$this->varios( 1 );
		$html = $this->lista( [ 'cidade' => 'americana', 'periodo' => 'proximos' ] );
		$this->assertStringNotContainsString( 'agenda__filtros-selo', $html );
		$this->assertStringNotContainsString( 'agenda__chips', $html );
		$this->assertStringNotContainsString( 'agenda__filtros-limpar', $html );
		$this->assertStringContainsString( '</svg>Filtros</button>', $html );
	}

	public function test_dia_da_faixa_gera_o_chip_e_o_link_de_remover_nao_tem_periodo(): void {
		$this->varios( 1 );
		$html  = $this->lista( [ 'cidade' => 'americana', 'categoria' => 'show', 'periodo' => 'intervalo', 'de' => '2026-12-10', 'ate' => '2026-12-10' ] );
		$chips = $this->chips( $html );
		$this->assertSame( 'Qui, 10 de dez', $chips[0][0] );
		$this->assertStringStartsWith( home_url( '/agenda/americana/' ), $chips[0][1] );
		foreach ( [ 'periodo', 'de=', 'ate=' ] as $nao ) {
			$this->assertStringNotContainsString( $nao, $chips[0][1] );
		}
		$this->assertStringContainsString( 'categoria=show', $chips[0][1], 'os outros filtros ficam' );
		$this->assertStringContainsString( '<a class="agenda__chips-limpar" href="' . esc_url( \MaisBlog\Agenda\Vista\Formato::url_lista( 'americana' ) ) . '">Limpar tudo</a>', $html );
	}

	public function test_chip_de_intervalo_e_periodos_nomeados(): void {
		$this->varios( 1 );
		$this->assertSame( '10 a 15 de dez', $this->chips( $this->lista( [ 'periodo' => 'intervalo', 'de' => '2026-12-10', 'ate' => '2026-12-15' ] ) )[0][0] );
		$this->assertSame( '28 de nov a 3 de dez', $this->chips( $this->lista( [ 'periodo' => 'intervalo', 'de' => '2026-11-28', 'ate' => '2026-12-03' ] ) )[0][0] );
		foreach ( [ 'hoje' => 'Hoje', 'fim-de-semana' => 'Fim de semana', 'semana' => 'Esta semana', 'mes' => 'Este mês' ] as $valor => $texto ) {
			$this->assertSame( $texto, $this->chips( $this->lista( [ 'periodo' => $valor ] ) )[0][0], $valor );
		}
	}

	public function test_chips_de_categoria_preco_e_busca_escapada(): void {
		$this->varios( 1 );
		$html  = $this->lista( [ 'categoria' => 'show', 'preco' => 'pago', 'q' => '<b>rock</b> & roll' ] );
		$chips = $this->chips( $html );
		$this->assertSame( [ 'Show', 'Pagos', '“<b>rock</b> & roll”' ], array_column( $chips, 0 ) );
		$this->assertStringNotContainsString( '<b>rock</b>', substr( $html, (int) strpos( $html, 'agenda__chips' ) ), 'a busca sai escapada' );
		$this->assertStringContainsString( '&lt;b&gt;rock&lt;/b&gt;', $html );
		$this->assertStringNotContainsString( 'categoria=show', $chips[0][1] );
		$this->assertStringContainsString( 'preco=pago', $chips[0][1] );
		$this->assertStringNotContainsString( 'preco=', $chips[1][1] );
		$this->assertStringNotContainsString( 'q=', $chips[2][1] );
	}

	public function test_selo_do_botao_bate_com_o_numero_de_chips(): void {
		$this->varios( 1 );
		foreach ( [ [ 'categoria' => 'show', 'preco' => 'gratuito' ], [ 'q' => 'show' ], [ 'periodo' => 'intervalo', 'de' => '2026-12-10', 'ate' => '2026-12-10' ], [ 'periodo' => 'hoje', 'categoria' => 'show', 'preco' => 'pago', 'q' => 'x' ] ] as $f ) {
			$html = $this->lista( $f );
			$this->assertSame( 1, preg_match( '#<span class="agenda__filtros-selo">(\d+)<#', $this->botao_filtros( $html ), $m ) );
			$this->assertCount( (int) $m[1], $this->chips( $html ) );
			$this->assertSame( count( $f ) - ( isset( $f['de'] ) ? 2 : 0 ), (int) $m[1] );
		}
		$html = $this->lista( [ 'visao' => 'mes', 'periodo' => 'hoje' ] );
		$this->assertStringNotContainsString( 'agenda__filtros-selo', $html, 'o período não vale nas grades' );
	}

	public function test_select_quando_tem_opcao_de_intervalo_selecionada(): void {
		$this->varios( 1 );
		$html = $this->lista( [ 'periodo' => 'intervalo', 'de' => '2026-12-10', 'ate' => '2026-12-10' ] );
		$this->assertStringContainsString( '<option value="intervalo" selected="selected">Dia escolhido</option>', $html );
		$this->assertStringContainsString( '<input type="hidden" name="de" value="2026-12-10">', $html );
		$this->assertStringContainsString( '<input type="hidden" name="ate" value="2026-12-10">', $html );
		$this->assertStringNotContainsString( 'value="proximos" selected', $html );
		$html = $this->lista( [ 'periodo' => 'intervalo', 'de' => '2026-12-10', 'ate' => '2026-12-12' ] );
		$this->assertStringContainsString( '<option value="intervalo" selected="selected">Período escolhido</option>', $html );
		$html = $this->lista( [ 'periodo' => 'hoje' ] );
		$this->assertStringNotContainsString( 'value="intervalo"', $html );
		$this->assertStringNotContainsString( 'name="de"', $html );
	}

	public function test_script_inline_marca_o_main_com_agenda_js(): void {
		$this->assertStringStartsWith( '<script>', $this->lista() );
		$this->assertStringContainsString( 'agenda--js', $this->lista() );
	}

	public function test_limpar_so_com_filtro_ativo_e_leva_a_lista_da_cidade(): void {
		$this->varios( 1 );
		$this->assertStringNotContainsString( 'agenda__filtros-limpar', $this->lista( [ 'cidade' => 'americana' ] ) );
		$html = $this->lista( [ 'cidade' => 'americana', 'preco' => 'pago' ] );
		$this->assertStringContainsString( '<a class="agenda__filtros-limpar" href="' . esc_url( \MaisBlog\Agenda\Vista\Formato::url_lista( 'americana' ) ) . '">Limpar</a>', $html );
	}

	// --- Cartão ------------------------------------------------------------

	public function test_card_tem_bloco_de_data_dia_e_mes(): void {
		Fabrica::evento( [ 'titulo' => 'Show de Natal', 'regra' => $this->regra( '2026-12-20' ) ] );
		$html = $this->lista();
		$this->assertStringContainsString( '<span class="agenda__card-data">', $html );
		$this->assertMatchesRegularExpression( '#<small>dez</small>\s*<strong>20</strong>#', $html );
	}

	public function test_card_tem_classe_da_categoria(): void {
		Fabrica::evento( [ 'titulo' => 'Banda', 'categoria' => 'show', 'regra' => $this->regra( '2026-12-20' ) ] );
		$html = $this->lista();
		$this->assertStringContainsString( 'agenda__card--cat-show', $html );
		$this->assertMatchesRegularExpression( '#agenda__selo--categoria[^>]*>Show<#', $html, 'o nome da categoria aparece escrito (a cor nunca é a única pista)' );
	}

	public function test_card_sem_categoria_nao_quebra(): void {
		Fabrica::evento( [ 'titulo' => 'Sem categoria', 'regra' => $this->regra( '2026-12-20' ) ] );
		$html = $this->lista();
		$this->assertStringContainsString( 'Sem categoria', $html );
		$this->assertStringNotContainsString( 'agenda__card--cat-', $html );
		$this->assertStringNotContainsString( 'agenda__selo--categoria', $html );
	}

	public function test_selo_gratuito_e_preco(): void {
		$gratis = Fabrica::evento( [ 'titulo' => 'De graça', 'gratuito' => true, 'regra' => $this->regra( '2026-12-20' ) ] );
		$pago   = Fabrica::evento( [ 'titulo' => 'Com ingresso', 'gratuito' => false, 'regra' => $this->regra( '2026-12-21' ) ] );
		update_post_meta( $pago, '_agenda_preco', 'R$ 30' );
		$html = $this->lista();
		$this->assertSame( 1, substr_count( $html, 'agenda__selo--gratuito' ) );
		$this->assertStringContainsString( 'R$ 30', $html );
		$this->assertNotSame( 0, $gratis );
	}

	public function test_item_da_consulta_traz_categoria_e_dia(): void {
		Fabrica::evento( [ 'titulo' => 'Teatro X', 'categoria' => 'teatro', 'regra' => $this->regra( '2026-12-20', '19:30', '21:00' ) ] );
		$r = Consulta::ocorrencias( [ 'agora' => $this->agora ] );
		$this->assertSame( 'teatro', $r['itens'][0]['categoria'] );
		$this->assertSame( 'Teatro', $r['itens'][0]['categoria_nome'] );
		$this->assertSame( '2026-12-20', $r['itens'][0]['dia'] );
		$this->assertSame( '2026-12-20 19:30:00', $r['itens'][0]['inicio'], 'campos existentes não mudam' );

		Fabrica::evento( [ 'titulo' => 'Sem cat', 'regra' => $this->regra( '2026-12-22' ) ] );
		$sem = Consulta::ocorrencias( [ 'agora' => $this->agora ] )['itens'][1];
		$this->assertSame( '', $sem['categoria'] );
		$this->assertSame( '', $sem['categoria_nome'] );
	}

	// --- Faixa da semana ---------------------------------------------------

	public function test_faixa_da_semana_tem_7_dias_a_partir_de_hoje(): void {
		$html = $this->lista( [ 'cidade' => 'americana' ] );
		$this->assertStringContainsString( '<nav class="agenda__semana" aria-label="Dias da semana"', $html );
		$this->assertSame( 7, substr_count( $html, 'class="agenda__semana-dia' ) );
		foreach ( [ '2026-12-01', '2026-12-02', '2026-12-07' ] as $dia ) {
			$this->assertStringContainsString( '/agenda/americana/?periodo=intervalo&#038;de=' . $dia . '&#038;ate=' . $dia, $html, $dia );
		}
		$this->assertStringNotContainsString( 'de=2026-12-08', $html );
	}

	public function test_dia_escolhido_marcado_com_aria_current(): void {
		$html = $this->lista( [ 'periodo' => 'intervalo', 'de' => '2026-12-03', 'ate' => '2026-12-03' ] );
		$this->assertSame( 1, substr_count( $html, 'aria-current="date"' ) );
		$this->assertMatchesRegularExpression( '#href="[^"]*de=2026-12-03[^"]*"[^>]*aria-current="date"#', $html );
	}

	public function test_faixa_preserva_categoria_e_nao_a_pagina(): void {
		$html = $this->lista( [ 'categoria' => 'show', 'preco' => 'gratuito', 'pagina' => 3 ] );
		$this->assertStringContainsString( 'categoria=show', $html );
		$this->assertMatchesRegularExpression( '#class="agenda__semana-dia[^"]*" href="[^"]*preco=gratuito[^"]*"#', $html );
		$this->assertStringNotContainsString( 'pagina=3&amp;periodo=intervalo', $html );
	}

	// --- Alternador de visões ---------------------------------------------

	public function test_alternador_preserva_filtros_e_marca_visao_atual(): void {
		$html = $this->lista( [ 'cidade' => 'nova-odessa', 'categoria' => 'show', 'visao' => 'mes' ] );
		$this->assertStringContainsString( 'class="agenda__visoes"', $html );
		$this->assertMatchesRegularExpression( '~<a[^>]*href="[^"]*/agenda/nova-odessa/\?categoria=show&#038;visao=mes"[^>]*aria-current="page"~', $html );
		$this->assertMatchesRegularExpression( '~<a[^>]*href="[^"]*/agenda/nova-odessa/\?categoria=show&#038;visao=semana"~', $html );
		$this->assertSame( 1, preg_match_all( '#<nav class="agenda__visoes".*?</nav>#s', $html, $m ) );
		$this->assertSame( 1, substr_count( $m[0][0], 'aria-current="page"' ) );
	}

	public function test_alternador_na_lista_nao_poe_visao_lista_na_url(): void {
		$html = $this->lista( [ 'categoria' => 'show' ] );
		$this->assertStringNotContainsString( 'visao=lista', $html );
	}

	public function test_visao_invalida_vira_lista(): void {
		$f = Publico::filtros_da_requisicao( [ 'visao' => 'galaxia' ], null );
		$this->assertArrayNotHasKey( 'visao', $f );
		$f = Publico::filtros_da_requisicao( [ 'visao' => [ 'mes' ] ], null );
		$this->assertArrayNotHasKey( 'visao', $f );
		foreach ( [ 'lista', 'mes', 'semana' ] as $v ) {
			$this->assertSame( $v, Publico::filtros_da_requisicao( [ 'visao' => $v ], null )['visao'] );
		}
	}

	public function test_mes_e_semana_invalidos_sao_ignorados(): void {
		$f = Publico::filtros_da_requisicao( [ 'mes' => '2026-13', 'semana' => '2026-02-30' ], null );
		$this->assertArrayNotHasKey( 'mes', $f );
		$this->assertArrayNotHasKey( 'semana', $f );
		$f = Publico::filtros_da_requisicao( [ 'mes' => '2026-12', 'semana' => '2026-12-07' ], null );
		$this->assertSame( '2026-12', $f['mes'] );
		$this->assertSame( '2026-12-07', $f['semana'] );
		$f = Publico::filtros_da_requisicao( [ 'mes' => '2026-1', 'semana' => '2026-12-7' ], null );
		$this->assertArrayNotHasKey( 'mes', $f );
		$this->assertArrayNotHasKey( 'semana', $f );
	}

	public function test_visao_mes_e_semana_nao_vao_para_consulta(): void {
		Fabrica::evento( [ 'titulo' => 'Aparece', 'regra' => $this->regra( '2026-12-20' ) ] );
		$html = $this->lista( [ 'visao' => 'mes', 'mes' => '2026-12', 'semana' => '2026-12-07' ] );
		$this->assertStringContainsString( 'Aparece', $html );
	}

	public function test_url_lista_preserva_visao_mes_e_semana(): void {
		$url = \MaisBlog\Agenda\Vista\Formato::url_lista( 'americana', [ 'visao' => 'mes', 'mes' => '2026-12', 'semana' => '2026-12-07' ] );
		$this->assertStringContainsString( 'visao=mes', $url );
		$this->assertStringContainsString( 'mes=2026-12', $url );
		$this->assertStringContainsString( 'semana=2026-12-07', $url );
	}

	// --- R4 e R5 -----------------------------------------------------------

	public function test_depois_do_perfil_vai_para_enviar(): void {
		$this->assertSame( Links::enviar(), Links::volta_segura( '' ) );
		$this->assertSame( Links::enviar(), Links::volta_segura( 'https://evil.example/agenda/enviar/' ) );
		$this->assertSame( home_url( '/agenda/meus-eventos/' ), Links::volta_segura( '/agenda/meus-eventos' ), 'volta explícita continua valendo' );
	}

	public function test_edicao_de_rejeitado_mostra_o_motivo_escapado(): void {
		$org = Fabrica::organizador();
		$id = Fabrica::evento( [ 'titulo' => 'Rejeitado', 'status' => 'pending' ] );
		wp_update_post( [ 'ID' => $id, 'post_author' => $org, 'post_status' => 'agenda_rejeitado' ] );
		update_post_meta( $id, '_agenda_motivo_rejeicao', 'Falta o endereço & o "CEP" do local' );
		wp_set_current_user( $org );
		$html = EnvioVista::render( [], [], $id );
		$this->assertStringContainsString( 'Falta o endereço &amp; o &quot;CEP&quot; do local', $html, 'escapado na saída (a meta já vem sem tags)' );

		$pendente = Fabrica::evento( [ 'titulo' => 'Pendente', 'status' => 'pending' ] );
		wp_update_post( [ 'ID' => $pendente, 'post_author' => $org ] );
		update_post_meta( $pendente, '_agenda_motivo_rejeicao', 'Velho motivo' );
		$this->assertStringNotContainsString( 'Velho motivo', EnvioVista::render( [], [], $pendente ), 'só aparece no rejeitado' );

		$outro = Fabrica::organizador();
		wp_set_current_user( $outro );
		$this->assertStringNotContainsString( 'Falta o', EnvioVista::render( [], [], $id ), 'nunca para quem não é o autor' );
	}
}
