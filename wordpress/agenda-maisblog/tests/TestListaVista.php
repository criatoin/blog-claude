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
