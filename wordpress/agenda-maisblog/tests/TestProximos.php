<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Proximos;
use MaisBlog\Agenda\Publico;
use MaisBlog\Agenda\Tipos;

/** Shortcode [agenda_proximos] (0.3.11): quantidade, ordem destaques -> data, cidade, vazio e escape. */
final class TestProximos extends AgendaTestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'America/Sao_Paulo' );
		$this->set_permalink_structure( '/%postname%/' );
		Tipos::registrar();
		Publico::registrar_rotas();
		flush_rewrite_rules();
	}

	/** Data futura (dias a partir de hoje) para os testes não dependerem do relógio. */
	private function dia( int $dias ): string {
		return ( new \DateTimeImmutable( "+{$dias} days", wp_timezone() ) )->format( 'Y-m-d' );
	}

	private function evento( string $titulo, int $dias, array $args = [] ): int {
		return Fabrica::evento( $args + [ 'titulo' => $titulo, 'regra' => [ 'tipo' => 'unico', 'data' => $this->dia( $dias ), 'hora_inicio' => '23:00', 'hora_fim' => '23:59' ] ] );
	}

	private function titulos( string $atts ): array {
		preg_match_all( '/agenda__card-titulo"><a [^>]*>([^<]*)</', do_shortcode( '[agenda_proximos ' . $atts . ']' ), $m );
		return array_map( 'html_entity_decode', $m[1] );
	}

	public function test_padrao_mostra_tres_por_data(): void {
		for ( $i = 5; $i >= 1; $i-- ) {
			$this->evento( 'E' . $i, $i );
		}
		$this->assertSame( [ 'E1', 'E2', 'E3' ], $this->titulos( '' ) );
	}

	public function test_quantidade_tem_teto_de_oito_e_minimo_de_um(): void {
		for ( $i = 1; $i <= 10; $i++ ) {
			$this->evento( 'E' . $i, $i );
		}
		$this->assertCount( 8, $this->titulos( 'quantidade="50"' ) );
		$this->assertCount( 1, $this->titulos( 'quantidade="0"' ) );
		$this->assertCount( 5, $this->titulos( 'quantidade="5"' ) );
	}

	public function test_destaques_vem_primeiro_depois_data_sem_repetir(): void {
		$this->evento( 'Comum 1', 1 );
		$this->evento( 'Comum 2', 2 );
		$id = $this->evento( 'Destaque', 5 );
		update_post_meta( $id, '_agenda_nivel_patrocinio', 'destaque_regional' );
		$this->assertSame( [ 'Destaque', 'Comum 1', 'Comum 2' ], $this->titulos( 'quantidade="3"' ) );
		$this->assertSame( [ 'Destaque', 'Comum 1' ], $this->titulos( 'quantidade="2"' ) );
	}

	public function test_cidade_filtra_e_cidade_desconhecida_e_ignorada(): void {
		$this->evento( 'Americana 1', 1, [ 'cidade' => 'americana' ] );
		$this->evento( 'Nova Odessa 1', 2, [ 'cidade' => 'nova-odessa' ] );
		$this->assertSame( [ 'Nova Odessa 1' ], $this->titulos( 'cidade="nova-odessa"' ) );
		$this->assertSame( [ 'Americana 1', 'Nova Odessa 1' ], $this->titulos( 'cidade="inexistente"' ) );
		$html = do_shortcode( '[agenda_proximos cidade="americana"]' );
		$this->assertStringContainsString( 'href="' . esc_url( home_url( '/agenda/americana/' ) ) . '"', $html );
	}

	public function test_vazio_mostra_mensagem_e_link(): void {
		$html = do_shortcode( '[agenda_proximos]' );
		$this->assertStringContainsString( 'Nenhum evento nos próximos dias. Divulgue o seu!', $html );
		$this->assertStringContainsString( esc_url( home_url( '/agenda/como-divulgar/' ) ), $html );
		$this->assertStringNotContainsString( 'agenda__cards', $html );
	}

	public function test_botoes_e_titulo_padrao(): void {
		$this->evento( 'Um', 1 );
		$html = do_shortcode( '[agenda_proximos]' );
		$this->assertStringContainsString( 'Próximos eventos na agenda', $html );
		$this->assertStringContainsString( 'Ver agenda completa', $html );
		$this->assertStringContainsString( 'href="' . esc_url( home_url( '/agenda/' ) ) . '"', $html );
		$this->assertStringContainsString( 'Divulgue seu evento', $html );
	}

	public function test_atributos_sao_escapados(): void {
		$this->evento( 'Um', 1 );
		$html = do_shortcode( '[agenda_proximos titulo="<script>alert(1)</script>" botao="<b>x</b>"]' );
		$this->assertStringNotContainsString( '<script>alert', $html );
		$this->assertStringNotContainsString( '<b>x</b>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	public function test_css_so_entra_quando_o_shortcode_roda(): void {
		wp_dequeue_style( 'agenda-maisblog' );
		$this->assertFalse( wp_style_is( 'agenda-maisblog', 'enqueued' ) );
		do_shortcode( '[agenda_proximos]' );
		$this->assertTrue( wp_style_is( 'agenda-maisblog', 'enqueued' ) );
	}

	public function test_pagina_com_shortcode_entra_na_tag_e_evento_limpa_a_home(): void {
		$tags = [];
		add_action( 'litespeed_tag_add', static function ( $t ) use ( &$tags ) { $tags[] = $t; } );
		do_shortcode( '[agenda_proximos]' );
		$this->assertContains( 'agenda', $tags );
		$urls = [];
		add_action( 'litespeed_purge_url', static function ( $u ) use ( &$urls ) { $urls[] = $u; } );
		\MaisBlog\Agenda\Integracoes\Cache::limpar_tudo();
		$this->assertContains( home_url( '/' ), $urls );
	}

	// 0.3.20: formato carrossel.

	private function titulos_carrossel( string $atts ): array {
		preg_match_all( '/agenda__cc-titulo">([^<]*)</', do_shortcode( '[agenda_proximos formato="carrossel" ' . $atts . ']' ), $m );
		return array_map( 'html_entity_decode', $m[1] );
	}

	public function test_formato_padrao_continua_grade(): void {
		$this->evento( 'Um', 1 );
		$padrao = do_shortcode( '[agenda_proximos]' );
		$this->assertSame( $padrao, do_shortcode( '[agenda_proximos formato="grade"]' ) );
		$this->assertSame( $padrao, do_shortcode( '[agenda_proximos formato="qualquer"]' ) );
		$this->assertStringContainsString( 'agenda__cards', $padrao );
		$this->assertStringNotContainsString( 'agenda--carrossel', $padrao );
		$this->assertStringContainsString( '<section class="agenda agenda--proximos"><h2', $padrao );
	}

	public function test_carrossel_imprime_trilho_slides_setas_e_botao(): void {
		$this->evento( 'Um', 1 );
		$this->evento( 'Dois', 2 );
		$html = do_shortcode( '[agenda_proximos formato="carrossel" titulo="" botao="Ver mais eventos"]' );
		$this->assertStringContainsString( 'agenda agenda--proximos agenda--carrossel', $html );
		$this->assertStringContainsString( 'data-agenda-carrossel', $html );
		$this->assertStringContainsString( 'class="agenda__trilho"', $html );
		$this->assertSame( 2, substr_count( $html, 'class="agenda__slide"' ) );
		$this->assertStringContainsString( 'agenda__seta--ant', $html );
		$this->assertStringContainsString( 'agenda__seta--prox', $html );
		$this->assertStringContainsString( 'aria-label="Eventos anteriores"', $html );
		$this->assertStringContainsString( 'aria-label="Próximos eventos"', $html );
		$this->assertStringContainsString( 'Ver mais eventos', $html );
		$this->assertStringContainsString( 'href="' . esc_url( home_url( '/agenda/' ) ) . '"', $html );
		$this->assertStringNotContainsString( 'agenda__cards', $html );
		$this->assertSame( [ 'Um', 'Dois' ], $this->titulos_carrossel( '' ) );
	}

	public function test_carrossel_card_tem_link_do_evento_e_data(): void {
		$id   = $this->evento( 'Show X', 3 );
		$html = do_shortcode( '[agenda_proximos formato="carrossel"]' );
		$this->assertStringContainsString( 'href="' . esc_url( get_permalink( $id ) ) . '"', $html );
		$this->assertStringContainsString( 'agenda__card-data', $html );
	}

	public function test_titulo_vazio_nao_imprime_h2_e_com_titulo_imprime(): void {
		$this->evento( 'Um', 1 );
		$this->assertStringNotContainsString( '<h2', do_shortcode( '[agenda_proximos formato="carrossel" titulo=""]' ) );
		$this->assertStringContainsString( '<h2 class="agenda__titulo agenda__titulo--proximos">Agenda</h2>', do_shortcode( '[agenda_proximos formato="carrossel" titulo="Agenda"]' ) );
	}

	public function test_quantidade_do_carrossel_vai_ate_doze_e_padrao_dez_e_a_grade_segue_em_oito(): void {
		for ( $i = 1; $i <= 14; $i++ ) {
			$this->evento( 'E' . $i, $i );
		}
		$this->assertCount( 12, $this->titulos_carrossel( 'quantidade="50"' ) );
		$this->assertCount( 10, $this->titulos_carrossel( '' ) );
		$this->assertCount( 1, $this->titulos_carrossel( 'quantidade="0"' ) );
		$this->assertCount( 5, $this->titulos_carrossel( 'quantidade="5"' ) );
		$this->assertCount( 8, $this->titulos( 'quantidade="50"' ) );
		$this->assertCount( 3, $this->titulos( '' ) );
	}

	public function test_carrossel_vazio_sem_trilho_nem_setas(): void {
		$html = do_shortcode( '[agenda_proximos formato="carrossel" titulo=""]' );
		$this->assertStringContainsString( 'Nenhum evento nos próximos dias. Divulgue o seu!', $html );
		$this->assertStringContainsString( esc_url( home_url( '/agenda/como-divulgar/' ) ), $html );
		$this->assertStringNotContainsString( 'agenda__trilho', $html );
		$this->assertStringNotContainsString( 'agenda__seta', $html );
	}

	public function test_carrossel_enfileira_js_so_nesse_formato_e_mantem_cache(): void {
		wp_dequeue_script( 'agenda-maisblog-proximos' );
		do_shortcode( '[agenda_proximos]' );
		$this->assertFalse( wp_script_is( 'agenda-maisblog-proximos', 'enqueued' ) );
		$tags = [];
		add_action( 'litespeed_tag_add', static function ( $t ) use ( &$tags ) { $tags[] = $t; } );
		do_shortcode( '[agenda_proximos formato="carrossel"]' );
		$this->assertTrue( wp_script_is( 'agenda-maisblog-proximos', 'enqueued' ) );
		$this->assertContains( 'agenda', $tags );
		$this->assertTrue( wp_style_is( 'agenda-maisblog', 'enqueued' ) );
	}

	public function test_carrossel_escapa_atributos(): void {
		$this->evento( 'Um', 1 );
		$html = do_shortcode( '[agenda_proximos formato="carrossel" titulo="<script>alert(1)</script>" botao="<b>x</b>"]' );
		$this->assertStringNotContainsString( '<script>alert', $html );
		$this->assertStringNotContainsString( '<b>x</b>', $html );
	}
}
