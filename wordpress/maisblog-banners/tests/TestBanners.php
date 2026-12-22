<?php
namespace MaisBlog\Banners\Tests;

use MaisBlog\Banners\Banners;
use WP_UnitTestCase;

final class TestBanners extends WP_UnitTestCase {

	private string $uri_original = '';

	public function set_up(): void {
		parent::set_up();
		$this->uri_original = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		Banners::zerar();
		wp_dequeue_style( 'maisblog-banners' );
		wp_deregister_style( 'maisblog-banners' );
		wp_dequeue_script( 'maisblog-banners' );
		wp_deregister_script( 'maisblog-banners' );
		global $wp_styles;
		if ( $wp_styles instanceof \WP_Styles ) {
			$wp_styles->done = array_diff( $wp_styles->done, [ 'maisblog-banners' ] );
		}
	}

	public function tear_down(): void {
		$_SERVER['REQUEST_URI'] = $this->uri_original;
		remove_all_filters( 'maisblog_banners_caminho_atual' );
		parent::tear_down();
	}

	private function em( string $caminho ): void {
		$_SERVER['REQUEST_URI'] = $caminho;
	}

	/** Campanhas presentes na saída (vivas ou em template), na ordem em que aparecem. */
	private function campanhas( string $html ): array {
		preg_match_all( '/data-campanha="(c\d)"/', $html, $m );
		return array_values( array_unique( $m[1] ) );
	}

	public function test_grupo_toin_imprime_as_tres_campanhas_toin(): void {
		$this->em( '/' );
		$html = do_shortcode( '[maisblog_banner slot="t" grupo="toin" formato="largo"]' );
		$this->assertEqualsCanonicalizing( [ 'c1', 'c2', 'c3' ], $this->campanhas( $html ) );
	}

	public function test_grupo_blog_imprime_as_campanhas_blog_fora_da_pagina_atual(): void {
		$this->em( '/noticia-qualquer/' );
		$html = do_shortcode( '[maisblog_banner slot="b" grupo="blog" formato="largo"]' );
		$this->assertEqualsCanonicalizing( [ 'c4', 'c5', 'c6' ], $this->campanhas( $html ) );
	}

	public function test_exclui_c4_na_home(): void {
		$this->em( '/' );
		$html = do_shortcode( '[maisblog_banner slot="b" grupo="blog"]' );
		$this->assertEqualsCanonicalizing( [ 'c5', 'c6' ], $this->campanhas( $html ) );
	}

	public function test_c4_continua_fora_da_home(): void {
		$this->em( '/categorias/cultura/' );
		$html = do_shortcode( '[maisblog_banner slot="b" grupo="blog"]' );
		$this->assertContains( 'c4', $this->campanhas( $html ) );
	}

	public function test_exclui_c6_na_agenda_e_nas_paginas_da_agenda(): void {
		foreach ( [ '/agenda/', '/agenda/evento/show-x/', '/agenda/como-divulgar/?x=1' ] as $caminho ) {
			Banners::zerar();
			$this->em( $caminho );
			$html = do_shortcode( '[maisblog_banner slot="b" grupo="blog"]' );
			$this->assertNotContains( 'c6', $this->campanhas( $html ), $caminho );
			$this->assertEqualsCanonicalizing( [ 'c4', 'c5' ], $this->campanhas( $html ), $caminho );
		}
	}

	public function test_exclui_c5_em_categorias_comida(): void {
		foreach ( [ '/categorias/comida/', '/categorias/comida/page/2/' ] as $caminho ) {
			Banners::zerar();
			$this->em( $caminho );
			$html = do_shortcode( '[maisblog_banner slot="b" grupo="blog"]' );
			$this->assertNotContains( 'c5', $this->campanhas( $html ), $caminho );
		}
	}

	public function test_agenda_nao_confunde_com_outras_paginas_que_comecam_igual(): void {
		$this->em( '/agendamento-de-algo/' );
		$html = do_shortcode( '[maisblog_banner slot="b" grupo="blog"]' );
		$this->assertContains( 'c6', $this->campanhas( $html ) );
	}

	public function test_formato_invalido_cai_em_largo(): void {
		$this->em( '/x/' );
		$html = do_shortcode( '[maisblog_banner slot="t" grupo="toin" formato="gigante"]' );
		$this->assertStringContainsString( 'f-largo', $html );
		$this->assertStringContainsString( 'data-formato="largo"', $html );
		$this->assertStringNotContainsString( 'f-lateral', $html );
	}

	public function test_formatos_validos(): void {
		$this->em( '/x/' );
		foreach ( [ 'largo', 'lateral', 'rodape' ] as $f ) {
			Banners::zerar();
			$html = do_shortcode( '[maisblog_banner slot="t" grupo="toin" formato="' . $f . '"]' );
			$this->assertStringContainsString( 'f-' . $f, $html, $f );
		}
	}

	public function test_links_toin_tem_utm_sponsored_e_nova_aba(): void {
		$this->em( '/x/' );
		$html = do_shortcode( '[maisblog_banner slot="t" grupo="toin"]' );
		preg_match_all( '/<a class="in" href="([^"]+)"([^>]*)>/', $html, $m );
		$this->assertCount( 3, $m[1] );
		foreach ( $m[1] as $i => $href ) {
			$this->assertStringContainsString( 'https://criatoin.com.br/', $href );
			$this->assertStringContainsString( 'utm_source=maisblog', $href );
			$this->assertStringContainsString( 'utm_medium=banner', $href );
			$this->assertMatchesRegularExpression( '/utm_campaign=toin-(plantao|gambiarras|ideia)/', $href );
			$this->assertStringContainsString( 'rel="sponsored noopener"', $m[2][ $i ] );
			$this->assertStringContainsString( 'target="_blank"', $m[2][ $i ] );
		}
		$this->assertStringContainsString( 'Publicidade', $html );
	}

	public function test_links_blog_sao_internos_sem_sponsored(): void {
		$this->em( '/x/' );
		$html = do_shortcode( '[maisblog_banner slot="b" grupo="blog"]' );
		preg_match_all( '/<a class="in" href="([^"]+)"([^>]*)>/', $html, $m );
		$this->assertCount( 3, $m[1] );
		foreach ( $m[1] as $i => $href ) {
			$this->assertStringStartsWith( 'https://maisblog.com.br/', $href );
			$this->assertStringNotContainsString( 'sponsored', $m[2][ $i ] );
			$this->assertStringNotContainsString( '_blank', $m[2][ $i ] );
		}
		$this->assertStringNotContainsString( 'Publicidade', $html );
		$this->assertContains( 'https://maisblog.com.br/agenda/', $m[1] );
		$this->assertContains( 'https://maisblog.com.br/categorias/comida/', $m[1] );
		$this->assertContains( 'https://maisblog.com.br/', $m[1] );
	}

	public function test_link_tem_aria_label_com_a_mensagem(): void {
		$this->em( '/x/' );
		foreach ( [ 'toin', 'blog' ] as $g ) {
			Banners::zerar();
			$html = do_shortcode( '[maisblog_banner slot="a" grupo="' . $g . '"]' );
			preg_match_all( '/<a class="in"[^>]*aria-label="([^"]{20,})"/', $html, $m );
			$this->assertCount( 3, $m[1], $g );
		}
	}

	public function test_css_so_entra_quando_o_shortcode_roda(): void {
		$this->em( '/x/' );
		$this->assertFalse( wp_style_is( 'maisblog-banners', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'maisblog-banners', 'done' ) );
		$this->assertFalse( wp_script_is( 'maisblog-banners', 'enqueued' ) );
		$html = do_shortcode( '[maisblog_banner slot="t" grupo="toin"]' );
		$this->assertTrue( wp_style_is( 'maisblog-banners', 'done' ) || wp_style_is( 'maisblog-banners', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'maisblog-banners', 'enqueued' ) );
		$this->assertStringContainsString( 'assets/css/banners.css', $html, 'o <link> sai junto do primeiro banner' );
	}

	public function test_css_sai_uma_vez_so_com_varios_slots(): void {
		$this->em( '/x/' );
		$a = do_shortcode( '[maisblog_banner slot="a" grupo="toin"]' );
		$b = do_shortcode( '[maisblog_banner slot="b" grupo="blog"]' );
		$this->assertSame( 1, substr_count( $a . $b, 'assets/css/banners.css' ) );
	}

	public function test_script_e_defer(): void {
		$this->em( '/x/' );
		do_shortcode( '[maisblog_banner slot="t" grupo="toin"]' );
		$this->assertSame( 'defer', wp_scripts()->get_data( 'maisblog-banners', 'strategy' ) );
		ob_start();
		wp_print_scripts( 'maisblog-banners' );
		$tag = ob_get_clean();
		$this->assertStringContainsString( 'banners.js', $tag );
		$this->assertStringContainsString( 'data-no-optimize="1"', $tag );
		$this->assertLessThan( 2048, filesize( MAISBLOG_BANNERS_DIR . 'assets/banners.js' ) );
	}

	public function test_sem_js_a_primeira_candidata_esta_visivel_e_as_outras_em_template(): void {
		$this->em( '/x/' );
		$html = do_shortcode( '[maisblog_banner slot="t" grupo="toin"]' );
		$fora = preg_replace( '#<template.*?</template>#s', '', $html );
		$this->assertSame( 1, substr_count( $fora, '<aside ' ), 'uma peça visível' );
		$this->assertSame( 2, substr_count( $html, '<template ' ), 'duas em template' );
	}

	public function test_slots_na_mesma_pagina_comecam_por_campanhas_diferentes(): void {
		$this->em( '/x/' );
		$a = do_shortcode( '[maisblog_banner slot="a" grupo="toin"]' );
		$b = do_shortcode( '[maisblog_banner slot="b" grupo="toin" formato="lateral"]' );
		$vivo = static function ( string $h ): string {
			$fora = preg_replace( '#<template.*?</template>#s', '', $h );
			preg_match( '/data-campanha="(c\d)"/', $fora, $m );
			return $m[1];
		};
		$this->assertNotSame( $vivo( $a ), $vivo( $b ) );
	}

	public function test_as_dezoito_pecas_existem_sem_marcador_pendente(): void {
		$this->em( '/x/' );
		foreach ( [ 'largo', 'lateral', 'rodape' ] as $f ) {
			foreach ( [ 'toin', 'blog' ] as $g ) {
				Banners::zerar();
				$html = do_shortcode( '[maisblog_banner slot="s" grupo="' . $g . '" formato="' . $f . '"]' );
				$this->assertSame( 3, count( $this->campanhas( $html ) ), "$g $f" );
				$this->assertStringNotContainsString( '{{A}}', $html );
				$this->assertStringContainsString( 'plugins/', $html );
				$this->assertStringContainsString( 'loading="lazy"', $html );
			}
		}
	}

	public function test_nao_vaza_gif_antigo_nem_css_sem_escopo(): void {
		$css = (string) file_get_contents( MAISBLOG_BANNERS_DIR . 'assets/css/banners.css' );
		$this->assertDoesNotMatchRegularExpression( '/(^|\})\s*\.(in|p|m|h|tx|cta|pub)\s*[{,]/', $css );
		$this->assertStringContainsString( 'prefers-reduced-motion', $css );
		$this->assertStringNotContainsString( 'Banner-TOIN', $css );
	}
}
