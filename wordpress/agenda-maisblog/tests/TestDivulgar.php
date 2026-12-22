<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Publico;
use MaisBlog\Agenda\Vista\DivulgarVista;
use MaisBlog\Agenda\Vista\EnvioVista;
use MaisBlog\Agenda\Tipos;
use MaisBlog\Agenda\Vista\ListaVista;

/**
 * Página pública "Como divulgar" (/agenda/como-divulgar/), links "Veja como funciona" e rotas antigas.
 */
final class TestDivulgar extends AgendaTestCase {

	private string $uri_original = '';

	public function set_up(): void {
		parent::set_up();
		$this->uri_original = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		$this->set_permalink_structure( '/%postname%/' );
		Tipos::registrar(); // set_permalink_structure() zera as permastructs dos tipos já registrados
		Publico::registrar_rotas();
		flush_rewrite_rules();
	}

	public function tear_down(): void {
		$_SERVER['REQUEST_URI'] = $this->uri_original;
		parent::tear_down();
	}

	public function test_valores_em_reais_nao_quebram_linha(): void {
		$html = DivulgarVista::render();
		foreach ( [ 'R$ 40', 'R$ 80', 'R$ 120' ] as $v ) {
			$this->assertStringContainsString( '<span class="agenda-divulgar__valor">' . $v . '</span>', $html, $v );
		}
		// 3 exemplos dos cartões (40→40, 40→80, 40→120) = 6 valores (o bloco "Como calcular" saiu na 0.3.12).
		$this->assertSame( 6, substr_count( $html, '<span class="agenda-divulgar__valor">' ) );
		$this->assertStringContainsString( '<p class="agenda-divulgar__exemplo">Ex.: ingresso de <span class="agenda-divulgar__valor">R$ 40</span> → <span class="agenda-divulgar__valor">R$ 120</span></p>', $html );
	}

	public function test_link_termina_em_como_divulgar(): void {
		$this->assertStringEndsWith( '/agenda/como-divulgar/', Links::como_divulgar() );
	}

	public function test_rota_resolve_e_renderiza_os_valores(): void {
		$this->go_to( '/agenda/como-divulgar/' );
		$this->assertSame( 'como-divulgar', get_query_var( 'agenda_pagina' ) );
		$this->assertFalse( is_404() );
		$this->assertTrue( Publico::e_pagina_agenda() );
		$this->assertSame( '', Publico::pagina_comunidade() );
		$this->assertSame( AGENDA_MAISBLOG_DIR . 'templates/divulgar.php', Publico::template( 'original.php' ) );
		$this->assertStringContainsString( 'Como divulgar', (string) Publico::titulo( 'x' ) );
		$html  = DivulgarVista::render();
		$texto = wp_strip_all_tags( $html ); // os valores em reais vêm dentro de spans (0.3.7)
		foreach ( [ 'Grátis', '1 ingresso', '2 ingressos', '3 ingressos', 'inteira', 'R$ 40', 'R$ 80', 'R$ 120', 'Ex.: ingresso de R$ 40 → R$ 80', 'Ex.: ingresso de R$ 40 → R$ 120', 'Como funciona', 'dados por e-mail', 'Mais visibilidade', 'Precisa mudar, cancelar algo ou tem dúvida?' ] as $t ) {
			$this->assertStringContainsString( $t, $texto, $t );
		}
		foreach ( [ 'Envie', 'Revisão', 'Pagamento', 'No ar', 'Evento pago', 'Destaque na cidade', 'Destaque na região' ] as $t ) {
			$this->assertStringContainsString( $t, $texto, $t );
		}
		// "Como calcular" confundia o valor com os cartões: removido (0.3.12).
		foreach ( [ 'Como calcular', 'Exemplo com ingresso de R$ 40', 'O valor é sempre o da entrada inteira do seu evento.' ] as $t ) {
			$this->assertStringNotContainsString( $t, $texto, $t );
		}
		$this->assertSame( 4, substr_count( $html, 'class="agenda-divulgar__passo"' ) );
		$this->assertSame( 0, substr_count( $html, 'class="agenda-divulgar__coluna"' ) );
		$this->assertStringContainsString( esc_url( Links::enviar() ), $html );
		$this->assertStringContainsString( 'agenda-contato', $html );
		$this->assertStringNotContainsString( 'wa.me', $html );
	}

	public function test_query_string_nao_sequestra_a_pagina(): void {
		$this->go_to( '/?agenda_pagina=como-divulgar' );
		$this->assertSame( '', get_query_var( 'agenda_pagina' ) );
	}

	public function test_rotas_antigas_continuam(): void {
		$this->go_to( '/agenda/' );
		$this->assertSame( 'lista', get_query_var( 'agenda_pagina' ) );
		$this->go_to( '/agenda/americana/' );
		$this->assertSame( 'lista', get_query_var( 'agenda_pagina' ) );
		$this->assertSame( 'americana', get_query_var( 'agenda_cidade' ) );
		$this->go_to( '/agenda/enviar/' );
		$this->assertSame( 'enviar', get_query_var( 'agenda_pagina' ) );
	}

	public function test_formulario_tem_bloco_do_patrocinio_com_link(): void {
		$html = EnvioVista::render( [], [], 0 );
		$this->assertStringContainsString( 'data-agenda-patrocinio', $html );
		$this->assertStringContainsString( esc_url( Links::como_divulgar() ), $html );
		$this->assertStringContainsString( 'Veja como funciona', $html );
		// Edição sem patrocínio marcado: sem o bloco.
		$this->assertStringNotContainsString( 'data-agenda-patrocinio', EnvioVista::render( [], [], 7 ) );
	}

	public function test_chamada_da_lista_tem_link_como_funciona(): void {
		$html = ListaVista::render( Publico::filtros_da_requisicao( [], null ) );
		$this->assertStringContainsString( 'Divulgue grátis na agenda', $html );
		$this->assertStringContainsString( 'Divulgar evento gratuito é grátis.', $html );
		$this->assertStringContainsString( 'href="' . esc_url( Links::como_divulgar() ) . '"', $html );
	}
}
