<?php
namespace MaisBlog\Home\Tests;

use MaisBlog\Home\Home;
use WP_UnitTestCase;

final class TestHome extends WP_UnitTestCase {

	/** @var int[] */
	private array $posts = [];

	public function set_up(): void {
		parent::set_up();
		delete_transient( 'maisblog_home_mais_lidos' );
		foreach ( [ 'maisblog-home', 'maisblog-home-car' ] as $h ) {
			wp_dequeue_style( $h );
			wp_deregister_style( $h );
			wp_dequeue_script( $h );
			wp_deregister_script( $h );
		}
		global $wp_styles;
		if ( $wp_styles instanceof \WP_Styles ) {
			$wp_styles->done = array_diff( $wp_styles->done, [ 'maisblog-home' ] );
		}
		$cat = self::factory()->category->create( [ 'name' => 'Cultura', 'slug' => 'cultura' ] );
		for ( $i = 1; $i <= 12; $i++ ) {
			$this->posts[] = self::factory()->post->create(
				[
					'post_title'    => 1 === $i ? '10 lugares para conhecer' : "Post $i <b>negrito</b>",
					'post_content'  => str_repeat( 'palavra ', 450 ),
					'post_date'     => gmdate( 'Y-m-d H:i:s', time() - $i * 3600 ),
					'post_category' => [ $cat ],
				]
			);
		}
	}

	private function shortcodes(): string {
		return do_shortcode( '[maisblog_cabecalho][maisblog_home][maisblog_rodape]' );
	}

	private function links( string $html ): array {
		preg_match_all( '/<a\b[^>]*\bhref="([^"]*)"/', $html, $m );
		return $m[1];
	}

	public function test_os_tres_shortcodes_renderizam(): void {
		$this->assertStringContainsString( 'mbh-cab', do_shortcode( '[maisblog_cabecalho]' ) );
		$this->assertStringContainsString( 'mbh-home', do_shortcode( '[maisblog_home]' ) );
		$this->assertStringContainsString( 'mbh-rod', do_shortcode( '[maisblog_rodape]' ) );
	}

	public function test_logo_e_o_png_original_e_nao_ha_logo_em_texto(): void {
		$html = do_shortcode( '[maisblog_cabecalho]' ) . do_shortcode( '[maisblog_rodape]' );
		$this->assertSame( 2, substr_count( $html, 'Logo-blog-fundo-rosa-1-1' ) );
		$this->assertStringNotContainsString( '<span style="color: #dcdf00">+</span>', $html );
		$this->assertDoesNotMatchRegularExpression( '#>\s*\+?blog\.?\s*<#i', $html );
	}

	public function test_faixa_do_whatsapp_foi_removida(): void {
		$html = $this->shortcodes();
		$this->assertStringNotContainsString( 'type="tel"', $html );
		$this->assertDoesNotMatchRegularExpression( '/agenda do fim de semana no seu WhatsApp/i', $html );
		$this->assertStringNotContainsString( 'Quero receber', $html );
	}

	public function test_nao_inventa_recursos(): void {
		$html = $this->shortcodes();
		$this->assertStringNotContainsString( '+ Salvar', $html );
		$this->assertStringNotContainsString( 'Amanhã', $html );
		$this->assertStringNotContainsString( 'newsletter', strtolower( $html ) );
	}

	public function test_banner_so_entra_se_o_shortcode_existir(): void {
		$this->assertFalse( shortcode_exists( 'maisblog_banner' ) );
		$this->assertStringNotContainsString( 'mbh-banner', do_shortcode( '[maisblog_home]' ) );

		add_shortcode( 'maisblog_banner', static fn( $a ) => '<i class="fake-banner" data-slot="' . esc_attr( $a['slot'] ?? '' ) . '"></i>' );
		$html = do_shortcode( '[maisblog_home]' );
		remove_shortcode( 'maisblog_banner' );
		$this->assertStringContainsString( 'data-slot="home-meio"', $html );
		$this->assertStringContainsString( 'data-slot="home-lateral"', $html );
	}

	private function destaque_html( string $html ): string {
		$ini = (int) strpos( $html, 'class="mbh-dest"' );
		return substr( $html, $ini, (int) strpos( $html, 'mbh-corpo' ) - $ini );
	}

	public function test_destaque_e_recentes_nao_repetem_posts(): void {
		$html = do_shortcode( '[maisblog_home]' );
		$dest = $this->destaque_html( $html );
		$rec  = substr( $html, (int) strpos( $html, 'class="mbh-recentes"' ) );
		$rec  = substr( $rec, 0, (int) strpos( $rec, '</section>' ) );
		preg_match_all( '/mbh-cobre" href="([^"]+)"/', $dest, $a );
		preg_match_all( '/mbh-cobre" href="([^"]+)"/', $rec, $b );
		$this->assertCount( 3, $a[1] ); // 1 destaque + 2 cards da direita
		$this->assertCount( 6, $b[1] );
		$this->assertSame( [], array_intersect( $a[1], $b[1] ) );
		$this->assertCount( 6, array_unique( $b[1] ) );
	}

	public function test_sem_sticky_destaque_e_o_mais_novo_e_direita_os_2_seguintes(): void {
		$html = do_shortcode( '[maisblog_home]' );
		preg_match_all( '/mbh-cobre" href="([^"]+)"/', $this->destaque_html( $html ), $a );
		$esperado = [ get_permalink( $this->posts[0] ), get_permalink( $this->posts[1] ), get_permalink( $this->posts[2] ) ];
		$this->assertSame( $esperado, $a[1] );
	}

	public function test_post_fixo_vira_o_destaque_mesmo_sendo_mais_antigo(): void {
		stick_post( $this->posts[7] );
		$html = do_shortcode( '[maisblog_home]' );
		preg_match_all( '/mbh-cobre" href="([^"]+)"/', $this->destaque_html( $html ), $a );
		$this->assertSame( get_permalink( $this->posts[7] ), $a[1][0] );
		$this->assertSame( [ get_permalink( $this->posts[0] ), get_permalink( $this->posts[1] ) ], array_slice( $a[1], 1 ) );
	}

	public function test_com_dois_fixos_vence_o_mais_recente(): void {
		stick_post( $this->posts[9] );
		stick_post( $this->posts[5] );
		$html = do_shortcode( '[maisblog_home]' );
		preg_match_all( '/mbh-cobre" href="([^"]+)"/', $this->destaque_html( $html ), $a );
		$this->assertSame( get_permalink( $this->posts[5] ), $a[1][0] );
		$this->assertCount( 3, array_unique( $a[1] ) );
	}

	public function test_destaque_unico_sem_carrossel_e_com_2_cards_ao_lado(): void {
		$html = do_shortcode( '[maisblog_home]' );
		$this->assertSame( 1, preg_match_all( '/<article class="mbh-slide">/', $html ) );
		$this->assertSame( 1, substr_count( $html, 'mbh-car--unico' ) );
		$this->assertStringNotContainsString( 'mbh-car__ponto', $html );
		$this->assertStringNotContainsString( 'aria-roledescription', $html );
		$this->assertStringNotContainsString( 'mbh-car__seta', $html );
		$this->assertSame( 2, preg_match_all( '/<article class="mbh-dm">/', $html ), '2 cards na coluna da direita' );
		$this->assertSame( 2, preg_match_all( '/<h3 class="mbh-dm__titulo">/', $html ) );
	}

	public function test_js_do_carrossel_nao_e_enfileirado(): void {
		do_shortcode( '[maisblog_home]' );
		$this->assertFalse( wp_script_is( 'maisblog-home-car', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'maisblog-home-car', 'registered' ) );
	}

	public function test_um_unico_h1_com_o_texto_atual_da_home(): void {
		$html = $this->shortcodes();
		$this->assertSame( 1, preg_match_all( '/<h1\b/', $html ) );
		$this->assertStringContainsString( "Americana e Santa Bárbara d'Oeste", html_entity_decode( $html, ENT_QUOTES ) );
	}

	public function test_nenhum_link_href_vazio_ou_hash(): void {
		foreach ( $this->links( $this->shortcodes() ) as $href ) {
			$this->assertNotSame( '#', $href );
			$this->assertNotSame( '', $href );
		}
	}

	public function test_titulos_sao_escapados(): void {
		$html = do_shortcode( '[maisblog_home]' );
		$this->assertStringNotContainsString( '<b>negrito</b>', $html );
		$this->assertStringContainsString( '&lt;b&gt;negrito&lt;/b&gt;', $html );
	}

	public function test_lista_usa_numero_do_titulo_ou_estrela(): void {
		$tag = wp_insert_term( 'Listas', 'post_tag', [ 'slug' => 'listas' ] );
		wp_set_post_tags( $this->posts[0], [ 'listas' ] );
		wp_set_post_tags( $this->posts[1], [ 'listas' ] );
		$html = do_shortcode( '[maisblog_home]' );
		$this->assertStringContainsString( '<span class="mbh-num">10</span>', $html );
		$this->assertStringContainsString( '<span class="mbh-num" aria-hidden="true">★</span>', $html );
		$this->assertNotWPError( $tag );
	}

	public function test_sem_views_cai_em_guias_da_regiao(): void {
		update_option( 'maisblog_home_guias', [ $this->posts[2], $this->posts[3] ] );
		$html = do_shortcode( '[maisblog_home]' );
		$this->assertStringContainsString( 'Guias da região', $html );
		$this->assertStringContainsString( 'data-origem="guias"', $html );
		$this->assertStringNotContainsString( 'Mais lidos', $html );
		$this->assertStringContainsString( get_permalink( $this->posts[2] ), $html );
	}

	public function test_com_views_usa_mais_lidos(): void {
		add_filter( 'maisblog_home_usar_views', '__return_true' );
		foreach ( array_slice( $this->posts, 0, 5 ) as $i => $id ) {
			update_post_meta( $id, 'views', 100 - $i );
		}
		$html = do_shortcode( '[maisblog_home]' );
		remove_filter( 'maisblog_home_usar_views', '__return_true' );
		$this->assertStringContainsString( 'data-origem="views"', $html );
		$this->assertStringContainsString( 'Mais lidos', $html );
	}

	public function test_menu_do_celular_tem_aria(): void {
		$html = do_shortcode( '[maisblog_cabecalho]' );
		$this->assertMatchesRegularExpression( '/class="mbh-btn mbh-btn--menu" aria-expanded="false" aria-controls="mbh-menu"/', $html );
		$this->assertMatchesRegularExpression( '/class="mbh-btn mbh-btn--busca" aria-expanded="false" aria-controls="mbh-busca"/', $html );
		$this->assertStringContainsString( 'id="mbh-menu"', $html );
		$this->assertStringContainsString( 'id="mbh-busca"', $html );
		$this->assertStringContainsString( 'role="search"', $html );
		$this->assertStringContainsString( 'name="s"', $html );
	}

	public function test_menu_tem_os_sete_itens_com_urls_reais(): void {
		$html = do_shortcode( '[maisblog_cabecalho]' );
		foreach ( [ 'Agenda', 'Cultura', 'Diversão', 'Eventos', 'Vida e Bem-Estar', 'Listas', 'Contato' ] as $item ) {
			$this->assertStringContainsString( '>' . $item . '</a>', $html );
		}
		$this->assertStringContainsString( home_url( '/agenda/' ), $html );
		$this->assertStringContainsString( home_url( '/contato/' ), $html );
	}

	public function test_css_e_js_so_carregam_quando_o_shortcode_e_usado(): void {
		$this->assertFalse( wp_style_is( 'maisblog-home', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'maisblog-home', 'enqueued' ) );
		$html = do_shortcode( '[maisblog_rodape]' );
		$this->assertTrue( wp_script_is( 'maisblog-home', 'enqueued' ) );
		$this->assertStringContainsString( 'assets/home.css', $html );
		$this->assertSame( 1, substr_count( $html . do_shortcode( '[maisblog_home]' ), 'assets/home.css' ), 'CSS impresso uma vez só' );
	}

	public function test_primeira_imagem_do_destaque_tem_fetchpriority_e_sem_lazy(): void {
		$img = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $this->posts[0] );
		if ( $img ) {
			set_post_thumbnail( $this->posts[0], $img );
			set_post_thumbnail( $this->posts[1], $img );
		}
		$html = do_shortcode( '[maisblog_home]' );
		$this->assertMatchesRegularExpression( '/<img[^>]+loading="eager"[^>]+fetchpriority="high"|<img[^>]+fetchpriority="high"[^>]+loading="eager"/', $html );
		$this->assertSame( 1, substr_count( $html, 'fetchpriority="high"' ) );
		$this->assertStringContainsString( 'srcset=', $html );
		// Fundo desfocado: decorativo, sem alt, preguiçoso; a foto principal tem a classe de contain.
		$this->assertMatchesRegularExpression( '/<img class="mbh-bg" src="[^"]+" alt="" aria-hidden="true" loading="lazy"/', $html );
		$this->assertStringContainsString( 'class="mbh-fg ', $html );
		$this->assertDoesNotMatchRegularExpression( '/class="mbh-bg"[^>]*fetchpriority/', $html );
	}

	public function test_classe_da_foto_pela_proporcao(): void {
		$this->assertSame( 'mbh-foto--cheia', Home::classe_foto( 1920 / 1080 ) );
		$this->assertSame( 'mbh-foto--cheia', Home::classe_foto( 1.68 ) );
		$this->assertSame( 'mbh-foto--cheia', Home::classe_foto( 1.88 ) );
		$this->assertSame( 'mbh-foto--contain', Home::classe_foto( 1.67 ) );
		$this->assertSame( 'mbh-foto--contain', Home::classe_foto( 1.89 ) );
		$this->assertSame( 'mbh-foto--contain', Home::classe_foto( 4 / 3 ) );
		$this->assertSame( 'mbh-foto--contain', Home::classe_foto( 1080 / 1920 ) );
		$this->assertSame( 'mbh-foto--contain', Home::classe_foto( 0.0 ) );
	}

	private function foto_com_proporcao( int $post_id, int $w, int $h ): int {
		$img = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $post_id );
		$m   = wp_get_attachment_metadata( $img );
		$m['width']  = $w;
		$m['height'] = $h;
		$m['sizes']  = [];
		wp_update_attachment_metadata( $img, $m );
		set_post_thumbnail( $post_id, $img );
		return $img;
	}

	public function test_foto_16_9_usa_cover_sem_img_de_fundo_e_as_demais_contain_com_fundo(): void {
		$this->foto_com_proporcao( $this->posts[0], 1920, 1080 );
		$this->foto_com_proporcao( $this->posts[1], 1080, 1920 );
		$this->foto_com_proporcao( $this->posts[2], 1000, 1000 );
		$html = do_shortcode( '[maisblog_home]' );
		$this->assertSame( 1, substr_count( $html, 'mbh-foto--cheia' ) );
		$this->assertSame( 2, substr_count( $html, 'mbh-foto--contain' ) );
		$this->assertSame( 2, substr_count( $html, 'class="mbh-bg"' ), 'só as fotos contain têm a imagem de fundo' );
		// a foto cheia não vem precedida de imagem de fundo
		$this->assertDoesNotMatchRegularExpression( '/class="mbh-bg"[^>]*><img[^>]*mbh-foto--cheia/', $html );
	}

	public function test_rodape_tem_links_reais_e_credito_toin(): void {
		$html = do_shortcode( '[maisblog_rodape]' );
		$this->assertStringContainsString( 'toin.com.br/?utm_source=maisblog&amp;utm_medium=rodape', $html );
		$this->assertStringContainsString( 'api.whatsapp.com/send?phone=5511911440730', $html );
		$this->assertStringContainsString( 'Politica-de-Privacidade-blog.pdf', $html );
		$this->assertStringNotContainsString( '/sobre/', $html );
		foreach ( $this->links( $html ) as $href ) {
			$this->assertNotSame( '#', $href );
		}
	}

	public function test_redes_do_contato_sao_as_do_site_atual(): void {
		$html = do_shortcode( '[maisblog_home]' );
		$this->assertStringContainsString( 'https://www.instagram.com/maisblog019/', $html );
		$this->assertStringContainsString( 'https://www.facebook.com/maisblog019', $html );
		$this->assertStringContainsString( 'mailto:falamais@maisblog.com.br', $html );
	}

	public function test_select_de_cidade_tem_noscript_com_links(): void {
		$html = do_shortcode( '[maisblog_home]' );
		$this->assertStringContainsString( 'data-mbh-cidade', $html );
		$this->assertStringContainsString( '<noscript>', $html );
		$this->assertStringContainsString( home_url( '/agenda/americana/' ), $html );
	}

	public function test_previa_recebe_noindex(): void {
		$id = self::factory()->post->create( [ 'post_type' => 'page', 'post_name' => 'home-nova-previa', 'post_title' => 'Prévia' ] );
		$this->go_to( get_permalink( $id ) );
		$r = apply_filters( 'wp_robots', [ 'max-image-preview' => 'large' ] );
		$this->assertTrue( $r['noindex'] );
		$args = Home::fora_do_sitemap( [], 'page' );
		$this->assertContains( $id, $args['post__not_in'] );
		$this->assertContains( $id, Home::fora_do_sitemap_aioseo( [ 5 ] ) );
		ob_start();
		do_action( 'wp_head' );
		$this->assertStringContainsString( 'content="noindex, nofollow"', (string) ob_get_clean() );
	}

	public function test_pagina_comum_nao_recebe_noindex(): void {
		$id = self::factory()->post->create( [ 'post_type' => 'page', 'post_name' => 'contato', 'post_title' => 'Contato' ] );
		$this->go_to( get_permalink( $id ) );
		$r = apply_filters( 'wp_robots', [] );
		$this->assertArrayNotHasKey( 'noindex', $r );
	}
}
