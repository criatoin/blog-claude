<?php
namespace MaisBlog\Home;

defined( 'ABSPATH' ) || exit;

/**
 * Cabeçalho, corpo da home e rodapé do +blog, renderizados no servidor.
 * CSS escopado em `.mbh` (impresso junto do primeiro shortcode) e JS mínimo com `defer` (só quando um shortcode roda).
 */
final class Home {

	public const LOGO_ID     = 25;
	public const LOGO_URL    = 'https://maisblog.com.br/wp-content/uploads/2023/03/Logo-blog-fundo-rosa-1-1.png';
	public const WHATSAPP    = 'https://api.whatsapp.com/send?phone=5511911440730';
	public const PRIVACIDADE = 'https://maisblog.com.br/wp-content/uploads/2023/03/Politica-de-Privacidade-blog.pdf';
	public const H1          = "+blog: cultura, lazer, gastronomia e eventos em Americana e Santa Bárbara d'Oeste";
	/** Páginas de prévia: ficam fora dos buscadores e do sitemap. */
	public const PREVIAS      = [ 'home-nova-previa' ];
	public const GUIAS_PADRAO = [ 1764, 2018, 2103, 2338 ];

	private const CIDADES = [
		'americana'            => 'Americana',
		'santa-barbara-doeste' => "Santa Bárbara d'Oeste",
		'nova-odessa'          => 'Nova Odessa',
	];

	public static function iniciar(): void {
		add_shortcode( 'maisblog_cabecalho', [ self::class, 'cabecalho' ] );
		add_shortcode( 'maisblog_home', [ self::class, 'home' ] );
		add_shortcode( 'maisblog_rodape', [ self::class, 'rodape' ] );
		add_filter( 'wp_robots', [ self::class, 'robots' ] );
		add_action( 'send_headers', [ self::class, 'cabecalho_http' ] );
		add_filter( 'wp_sitemaps_posts_query_args', [ self::class, 'fora_do_sitemap' ], 10, 2 );
		add_filter( 'aioseo_sitemap_exclude_posts', [ self::class, 'fora_do_sitemap_aioseo' ] );
		add_action( 'wp_head', [ self::class, 'meta_noindex' ], 1 );
	}

	public static function ativar(): void {
		if ( false === get_option( 'maisblog_home_guias', false ) ) {
			add_option( 'maisblog_home_guias', self::GUIAS_PADRAO, '', false );
		}
	}

	// --- Prévia fora dos buscadores ---------------------------------------

	private static function e_previa(): bool {
		return is_page() && in_array( get_post_field( 'post_name', get_queried_object_id() ), self::PREVIAS, true );
	}

	public static function robots( array $r ): array {
		if ( self::e_previa() ) {
			$r['noindex']  = true;
			$r['nofollow'] = true;
			unset( $r['index'], $r['follow'] );
		}
		return $r;
	}

	/** O AIOSEO ignora o filtro wp_robots; a tag própria garante o noindex no HTML (além do cabeçalho HTTP). */
	public static function meta_noindex(): void {
		if ( self::e_previa() ) {
			echo '<meta name="robots" content="noindex, nofollow" />' . "\n";
		}
	}

	/** @param mixed $ids */
	public static function fora_do_sitemap_aioseo( $ids ): array {
		$ids = is_array( $ids ) ? $ids : [];
		foreach ( self::PREVIAS as $slug ) {
			$p = get_page_by_path( $slug );
			if ( $p ) {
				$ids[] = (int) $p->ID;
			}
		}
		return $ids;
	}

	public static function cabecalho_http(): void {
		$pedido = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		foreach ( self::PREVIAS as $slug ) {
			if ( false !== strpos( $pedido, '/' . $slug . '/' ) && ! headers_sent() ) {
				header( 'X-Robots-Tag: noindex, nofollow' );
			}
		}
	}

	public static function fora_do_sitemap( array $args, string $tipo ): array {
		if ( 'page' === $tipo ) {
			$ids = [];
			foreach ( self::PREVIAS as $slug ) {
				$p = get_page_by_path( $slug );
				if ( $p ) {
					$ids[] = $p->ID;
				}
			}
			$args['post__not_in'] = array_merge( (array) ( $args['post__not_in'] ?? [] ), $ids );
		}
		return $args;
	}

	// --- Assets ------------------------------------------------------------

	/** Versão do arquivo = data de modificação (cache dos navegadores e da CDN renova a cada publicação). */
	private static function versao( string $rel ): string {
		$f = MAISBLOG_HOME_DIR . $rel;
		return MAISBLOG_HOME_VERSAO . ( file_exists( $f ) ? '.' . filemtime( $f ) : '' );
	}

	/** CSS impresso junto do primeiro shortcode (válido no <body>), JS no rodapé com defer. */
	private static function assets(): string {
		if ( ! wp_script_is( 'maisblog-home', 'registered' ) ) {
			wp_register_script( 'maisblog-home', MAISBLOG_HOME_URL . 'assets/home.js', [], self::versao( 'assets/home.js' ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
		}
		wp_enqueue_script( 'maisblog-home' );
		if ( wp_style_is( 'maisblog-home', 'done' ) ) {
			return '';
		}
		if ( ! wp_style_is( 'maisblog-home', 'registered' ) ) {
			wp_register_style( 'maisblog-home', MAISBLOG_HOME_URL . 'assets/home.css', [], self::versao( 'assets/home.css' ) );
		}
		wp_enqueue_style( 'maisblog-home' );
		ob_start();
		wp_print_styles( 'maisblog-home' );
		$pre = '';
		foreach ( [ 400, 600, 700 ] as $peso ) { // pré-carrega as fontes do primeiro quadro: evita salto de layout na troca da fonte.
			$pre .= '<link rel="preload" href="' . esc_url( MAISBLOG_HOME_URL . 'assets/fonts/mb-poppins-' . $peso . '.woff2' ) . '" as="font" type="font/woff2" crossorigin>';
		}
		return $pre . (string) ob_get_clean();
	}

	// --- Endereços -----------------------------------------------------------

	private static function cat_url( string $slug ): string {
		$t = get_term_by( 'slug', $slug, 'category' );
		$u = $t ? get_term_link( $t ) : '';
		return is_string( $u ) && '' !== $u ? $u : home_url( '/categorias/' . $slug . '/' );
	}

	private static function listas_url(): string {
		$t = get_term_by( 'slug', 'listas', 'post_tag' );
		$u = $t ? get_term_link( $t ) : '';
		return is_string( $u ) && '' !== $u ? $u : home_url( '/tags/listas/' );
	}

	private static function agenda_url( array $q = [] ): string {
		return add_query_arg( $q, home_url( '/agenda/' ) );
	}

	private static function divulgar_url(): string {
		return home_url( '/agenda/como-divulgar/' );
	}

	private static function blog_url(): string {
		$id = (int) get_option( 'page_for_posts' );
		return $id ? (string) get_permalink( $id ) : home_url( '/blog/' );
	}

	private static function contato_url(): string {
		return home_url( '/contato/' );
	}

	/** @return array<string,string> slug => nome */
	private static function cidades(): array {
		if ( class_exists( '\MaisBlog\Agenda\Tipos' ) && defined( '\MaisBlog\Agenda\Tipos::CIDADES' ) ) {
			return \MaisBlog\Agenda\Tipos::CIDADES;
		}
		return self::CIDADES;
	}

	private static function menu(): array {
		return [
			[ 'Agenda', home_url( '/agenda/' ) ],
			[ 'Cultura', self::cat_url( 'cultura' ) ],
			[ 'Diversão', self::cat_url( 'diversao' ) ],
			[ 'Eventos', self::cat_url( 'eventos' ) ],
			[ 'Vida e Bem-Estar', self::cat_url( 'vida-e-bem-estar' ) ],
			[ 'Listas', self::listas_url() ],
			[ 'Contato', self::contato_url() ],
		];
	}

	// --- Peças comuns --------------------------------------------------------

	private static function logo( string $classe = 'mbh-logo__img' ): string {
		$img = '';
		if ( wp_attachment_is_image( self::LOGO_ID ) ) {
			$img = wp_get_attachment_image( self::LOGO_ID, 'medium', false, [ 'class' => $classe, 'alt' => '+blog', 'sizes' => '(max-width: 767px) 120px, 150px', 'decoding' => 'async' ] );
		}
		if ( '' === $img ) {
			$img = '<img class="' . esc_attr( $classe ) . '" src="' . esc_url( self::LOGO_URL ) . '" alt="+blog" width="300" height="86" decoding="async">';
		}
		return $img;
	}

	private static function icone( string $nome ): string {
		$p = [
			'busca'     => '<circle cx="11" cy="11" r="7"></circle><path d="M20 20l-4-4"></path>',
			'menu'      => '<path d="M4 7h16M4 12h16M4 17h16"></path>',
			'fechar'    => '<path d="M6 6l12 12M18 6L6 18"></path>',
			'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"></rect><circle cx="12" cy="12" r="4"></circle><circle cx="17.5" cy="6.5" r=".8"></circle>',
			'facebook'  => '<path d="M15 3h-3a4 4 0 0 0-4 4v3H6v4h2v7h4v-7h3l1-4h-4V7a1 1 0 0 1 1-1h3z"></path>',
			'email'     => '<rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="M3 7l9 6 9-6"></path>',
			'whatsapp'  => '<path d="M4 20l1.5-4A8 8 0 1 1 8 18.5z"></path><path d="M9 9.5c.5 2.5 2.5 4.5 5.5 5.5l1-1.5-2-1-1 .8c-1-.5-1.8-1.3-2.3-2.3l.8-1-1-2z"></path>',
		];
		return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ( $p[ $nome ] ?? '' ) . '</svg>';
	}

	private static function titulo_secao( string $texto, string $id, string $extra = '' ): string {
		return '<div class="mbh-tit"><h2 id="' . esc_attr( $id ) . '">' . esc_html( $texto ) . '</h2><span class="mbh-tit__linha" aria-hidden="true"></span>' . $extra . '</div>';
	}

	// --- [maisblog_cabecalho] ----------------------------------------------

	public static function cabecalho( $atts = [] ): string {
		$css  = self::assets();
		$html = '<header class="mbh mbh-cab" id="mbh-cab"><div class="mbh-w"><div class="mbh-cab__pilula">';
		$html .= '<a class="mbh-logo" href="' . esc_url( home_url( '/' ) ) . '" aria-label="' . esc_attr__( '+blog, página inicial', 'maisblog-home' ) . '">' . self::logo() . '</a>';
		$html .= '<div class="mbh-cab__acoes">'
			. '<button type="button" class="mbh-btn mbh-btn--busca" aria-expanded="false" aria-controls="mbh-busca" aria-label="' . esc_attr__( 'Abrir a busca', 'maisblog-home' ) . '">' . self::icone( 'busca' ) . '</button>'
			. '<button type="button" class="mbh-btn mbh-btn--menu" aria-expanded="false" aria-controls="mbh-menu" aria-label="' . esc_attr__( 'Abrir o menu', 'maisblog-home' ) . '">' . self::icone( 'menu' ) . '</button></div>';
		$html .= '<nav class="mbh-menu" id="mbh-menu" aria-label="' . esc_attr__( 'Menu principal', 'maisblog-home' ) . '"><ul>';
		foreach ( self::menu() as $item ) {
			$html .= '<li><a href="' . esc_url( $item[1] ) . '">' . esc_html( $item[0] ) . '</a></li>';
		}
		$html .= '<li class="mbh-menu__cta"><a class="mbh-cta" href="' . esc_url( self::divulgar_url() ) . '">+ ' . esc_html__( 'Divulgue seu evento', 'maisblog-home' ) . '</a></li></ul></nav>';
		$html .= '<form class="mbh-busca" id="mbh-busca" role="search" method="get" action="' . esc_url( home_url( '/' ) ) . '">'
			. '<label for="mbh-s" class="mbh-sr">' . esc_html__( 'Buscar no +blog', 'maisblog-home' ) . '</label>' . self::icone( 'busca' )
			. '<input type="search" id="mbh-s" name="s" placeholder="' . esc_attr__( 'Buscar no site…', 'maisblog-home' ) . '" autocomplete="off"></form>';
		$html .= '<a class="mbh-cta mbh-cta--topo" href="' . esc_url( self::divulgar_url() ) . '">+ ' . esc_html__( 'Divulgue seu evento', 'maisblog-home' ) . '</a>';
		$html .= '</div></div><script>document.getElementById("mbh-cab").classList.add("mbh-js")</script></header>';
		return $css . $html;
	}

	// --- Consultas ------------------------------------------------------------

	/** @return int[] IDs: fixos (sticky) primeiro, depois os mais recentes. */
	private static function destaque_ids( int $n = 6 ): array {
		$ids    = [];
		$sticky = array_map( 'intval', (array) get_option( 'sticky_posts', [] ) );
		if ( $sticky ) {
			$ids = get_posts( [ 'post__in' => $sticky, 'post_type' => 'post', 'post_status' => 'publish', 'orderby' => 'date', 'order' => 'DESC', 'posts_per_page' => $n, 'fields' => 'ids', 'ignore_sticky_posts' => true, 'no_found_rows' => true ] );
		}
		if ( count( $ids ) < $n ) {
			$mais = get_posts( [ 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => $n - count( $ids ), 'post__not_in' => $ids, 'fields' => 'ids', 'ignore_sticky_posts' => true, 'no_found_rows' => true ] );
			$ids  = array_merge( $ids, $mais );
		}
		return array_map( 'intval', $ids );
	}

	/** @return int[] */
	private static function recentes_ids( array $excluir, int $n = 6 ): array {
		return array_map( 'intval', get_posts( [ 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => $n, 'post__not_in' => $excluir, 'fields' => 'ids', 'ignore_sticky_posts' => true, 'no_found_rows' => true ] ) );
	}

	/** @return int[] */
	private static function listas_ids( int $n = 3 ): array {
		return array_map( 'intval', get_posts( [ 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => $n, 'tax_query' => [ [ 'taxonomy' => 'post_tag', 'field' => 'slug', 'terms' => 'listas' ] ], 'fields' => 'ids', 'ignore_sticky_posts' => true, 'no_found_rows' => true ] ) );
	}

	/**
	 * Lateral: "Mais lidos" (contagem do WP-PostViews, meta `views`) quando existe; senão "Guias da região" (opção curada).
	 *
	 * @return array{0:string,1:int[],2:string} título, IDs, origem (views|guias)
	 */
	public static function lateral_ids(): array {
		$usar = (bool) apply_filters( 'maisblog_home_usar_views', function_exists( 'the_views' ) );
		if ( $usar ) {
			$ids = get_transient( 'maisblog_home_mais_lidos' );
			if ( ! is_array( $ids ) ) {
				$ids = array_map( 'intval', get_posts( [ 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 4, 'meta_key' => 'views', 'orderby' => 'meta_value_num', 'order' => 'DESC', 'fields' => 'ids', 'ignore_sticky_posts' => true, 'no_found_rows' => true ] ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
				set_transient( 'maisblog_home_mais_lidos', $ids, 6 * HOUR_IN_SECONDS );
			}
			if ( count( $ids ) >= 4 ) {
				return [ __( 'Mais lidos', 'maisblog-home' ), $ids, 'views' ];
			}
		}
		$guias = array_map( 'intval', (array) get_option( 'maisblog_home_guias', self::GUIAS_PADRAO ) );
		$ids   = $guias ? array_map( 'intval', get_posts( [ 'post_type' => 'post', 'post_status' => 'publish', 'post__in' => $guias, 'orderby' => 'post__in', 'posts_per_page' => 8, 'fields' => 'ids', 'ignore_sticky_posts' => true, 'no_found_rows' => true ] ) ) : [];
		return [ __( 'Guias da região', 'maisblog-home' ), $ids, 'guias' ];
	}

	// --- Peças de post ---------------------------------------------------------

	private static function categoria_principal( int $id ): string {
		foreach ( get_the_category( $id ) as $c ) {
			if ( 1 === (int) $c->term_id ) {
				continue;
			}
			$raiz = $c;
			while ( $raiz->parent ) {
				$pai = get_term( $raiz->parent, 'category' );
				if ( ! $pai || is_wp_error( $pai ) ) {
					break;
				}
				$raiz = $pai;
			}
			return $raiz->name;
		}
		return '';
	}

	private static function minutos( int $id ): int {
		$palavras = str_word_count( wp_strip_all_tags( strip_shortcodes( (string) get_post_field( 'post_content', $id ) ) ) );
		return max( 1, (int) ceil( $palavras / 200 ) );
	}

	private static function meta_linha( int $id ): string {
		$partes   = [];
		$partes[] = '<time datetime="' . esc_attr( get_the_date( 'c', $id ) ) . '">' . esc_html( wp_date( 'j M Y', (int) get_post_timestamp( $id ) ) ) . '</time>';
		/* translators: %d: minutos de leitura */
		$partes[] = esc_html( sprintf( __( '%d min de leitura', 'maisblog-home' ), self::minutos( $id ) ) );
		return '<span class="mbh-meta__d">' . implode( ' · ', $partes ) . '</span>';
	}

	private static function selo( int $id ): string {
		$cat = self::categoria_principal( $id );
		return '' !== $cat ? '<span class="mbh-selo">' . esc_html( $cat ) . '</span>' : '';
	}

	/** Proporção (largura/altura) do arquivo exibido; 0.0 se não houver metadados. */
	private static function proporcao( int $tid, string $tamanho ): float {
		$m = wp_get_attachment_metadata( $tid );
		if ( ! is_array( $m ) ) {
			return 0.0;
		}
		$t = isset( $m['sizes'][ $tamanho ] ) && is_array( $m['sizes'][ $tamanho ] ) ? $m['sizes'][ $tamanho ] : $m;
		$w = (int) ( $t['width'] ?? 0 );
		$h = (int) ( $t['height'] ?? 0 );
		return $w > 0 && $h > 0 ? $w / $h : 0.0;
	}

	/** `mbh-foto--cheia` (16:9 com ~6% de folga: cover) ou `mbh-foto--contain` (contain + fundo desfocado). */
	public static function classe_foto( float $p ): string {
		return $p >= 1.68 && $p <= 1.88 ? 'mbh-foto--cheia' : 'mbh-foto--contain';
	}

	private static function imagem( int $id, string $tamanho, string $sizes, bool $primeira = false ): string {
		$tid    = (int) get_post_thumbnail_id( $id );
		$classe = self::classe_foto( self::proporcao( $tid, $tamanho ) );
		$attr   = [ 'sizes' => $sizes, 'decoding' => 'async', 'alt' => get_the_title( $id ), 'class' => 'mbh-fg ' . $classe ];
		if ( $primeira ) {
			$attr['loading']       = 'eager';
			$attr['fetchpriority'] = 'high';
		} else {
			$attr['loading'] = 'lazy';
		}
		$img = has_post_thumbnail( $id ) ? get_the_post_thumbnail( $id, $tamanho, $attr ) : '';
		if ( '' === $img ) {
			return '<span class="mbh-sem-foto" aria-hidden="true"></span>';
		}
		if ( 'mbh-foto--cheia' === $classe ) {
			return $img; // foto ~16:9: cover, sem imagem de fundo.
		}
		// Fora de 16:9: foto inteira (contain) sobre a MESMA imagem ampliada e desfocada (decorativa, 300 px, preguiçosa).
		$mini  = wp_get_attachment_image_url( $tid, 'medium' );
		$fundo = $mini ? '<img class="mbh-bg" src="' . esc_url( $mini ) . '" alt="" aria-hidden="true" loading="lazy" decoding="async" width="300" height="169">' : '';
		return $fundo . $img;
	}

	private static function slide_destaque( int $id, int $pos, int $total ): string {
		$link = esc_url( (string) get_permalink( $id ) );
		return '<li class="mbh-slide" role="group" aria-roledescription="slide" aria-label="' . esc_attr( sprintf( /* translators: 1: posição, 2: total */ __( '%1$d de %2$d', 'maisblog-home' ), $pos, $total ) ) . '">'
			. '<div class="mbh-slide__foto">' . self::imagem( $id, 'large', '(min-width: 1280px) 811px, (min-width: 1024px) 64vw, 100vw', 1 === $pos ) . '</div>'
			. '<div class="mbh-slide__corpo"><p class="mbh-meta">' . self::selo( $id ) . self::meta_linha( $id ) . '</p>'
			. '<h3 class="mbh-slide__titulo"><a class="mbh-cobre" href="' . $link . '">' . esc_html( get_the_title( $id ) ) . '</a></h3>'
			. '<p class="mbh-slide__resumo">' . esc_html( wp_trim_words( wp_strip_all_tags( (string) get_the_excerpt( $id ) ), 28 ) ) . '</p>'
			. '<span class="mbh-slide__ler" aria-hidden="true">' . esc_html__( 'Ler notícia', 'maisblog-home' ) . ' →</span></div></li>';
	}

	private static function carrossel( array $ids ): string {
		$n = count( $ids );
		$h = '<section class="mbh-car" data-mbh-car aria-roledescription="' . esc_attr__( 'carrossel', 'maisblog-home' ) . '" aria-labelledby="mbh-t-dest"><h2 class="mbh-sr" id="mbh-t-dest">' . esc_html__( 'Destaques', 'maisblog-home' ) . '</h2>'
			. '<div class="mbh-car__vp"><ul class="mbh-car__trilho" role="presentation">';
		foreach ( $ids as $i => $id ) {
			$h .= self::slide_destaque( $id, $i + 1, $n );
		}
		$h .= '</ul>';
		if ( $n > 1 ) {
			$h .= '<button type="button" class="mbh-car__seta mbh-car__seta--ant" aria-label="' . esc_attr__( 'Destaque anterior', 'maisblog-home' ) . '" hidden>&#8249;</button>'
				. '<button type="button" class="mbh-car__seta mbh-car__seta--prox" aria-label="' . esc_attr__( 'Próximo destaque', 'maisblog-home' ) . '" hidden>&#8250;</button>'
				. '<div class="mbh-car__ctl" hidden><button type="button" class="mbh-car__pausa" aria-label="' . esc_attr__( 'Pausar a rotação dos destaques', 'maisblog-home' ) . '"><span aria-hidden="true">&#10074;&#10074;</span></button><div class="mbh-car__pontos">';
			for ( $k = 1; $k <= $n; $k++ ) {
				/* translators: %d: número do destaque */
				$h .= '<button type="button" class="mbh-car__ponto" aria-label="' . esc_attr( sprintf( __( 'Ir para o destaque %d', 'maisblog-home' ), $k ) ) . '"' . ( 1 === $k ? ' aria-current="true"' : '' ) . '></button>';
			}
			$h .= '</div></div></div>';
			if ( ! wp_script_is( 'maisblog-home-car', 'registered' ) ) {
				wp_register_script( 'maisblog-home-car', MAISBLOG_HOME_URL . 'assets/carrossel.js', [], self::versao( 'assets/carrossel.js' ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
			}
			wp_enqueue_script( 'maisblog-home-car' );
		} else {
			$h .= '</div>';
		}
		return $h . '</section>';
	}

	/** Card da coluna da direita do destaque: foto em cima, selo e título H3 embaixo. */
	private static function cartao_lateral( int $id ): string {
		return '<article class="mbh-dm"><div class="mbh-img mbh-img--16x9">' . self::imagem( $id, 'medium_large', '(min-width: 1024px) 28vw, (min-width: 560px) 50vw, 100vw' ) . '</div>'
			. '<div class="mbh-dm__corpo"><p class="mbh-meta">' . self::selo( $id ) . '</p>'
			. '<h3 class="mbh-dm__titulo"><a class="mbh-cobre" href="' . esc_url( (string) get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></h3></div></article>';
	}

	private static function cartao_recente( int $id ): string {
		return '<article class="mbh-rc"><div class="mbh-img mbh-img--4x3">' . self::imagem( $id, 'medium_large', '(min-width: 1024px) 28vw, (min-width: 560px) 50vw, 100vw' ) . '</div>'
			. '<p class="mbh-meta">' . self::selo( $id ) . self::meta_linha( $id ) . '</p>'
			. '<h3 class="mbh-rc__titulo"><a class="mbh-cobre" href="' . esc_url( (string) get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></h3></article>';
	}

	private static function item_lista( int $id ): string {
		$titulo = get_the_title( $id );
		$marca  = preg_match( '/^\s*(\d{1,3})(?!\d)/', $titulo, $m ) ? '<span class="mbh-num">' . esc_html( $m[1] ) . '</span>' : '<span class="mbh-num" aria-hidden="true">★</span>';
		return '<article class="mbh-li"><div class="mbh-li__foto"><div class="mbh-img mbh-img--li">' . self::imagem( $id, 'medium', '132px' ) . '</div>' . $marca . '</div>'
			. '<div class="mbh-li__txt"><h3 class="mbh-li__titulo"><a class="mbh-cobre" href="' . esc_url( (string) get_permalink( $id ) ) . '">' . esc_html( $titulo ) . '</a></h3>'
			. '<span class="mbh-li__mais" aria-hidden="true">' . esc_html__( 'Leia mais', 'maisblog-home' ) . ' ›</span></div></article>';
	}

	/** @return array<int,array{0:string,1:string,2:string}> rótulo, URL, ícone */
	private static function redes(): array {
		return [
			[ 'Instagram', 'https://www.instagram.com/maisblog019/', 'instagram' ],
			[ 'Facebook', 'https://www.facebook.com/maisblog019', 'facebook' ],
			[ 'E-mail', 'mailto:falamais@maisblog.com.br', 'email' ],
			[ 'WhatsApp', self::WHATSAPP, 'whatsapp' ],
		];
	}

	// --- [maisblog_home] -----------------------------------------------------

	public static function home( $atts = [] ): string {
		$css = self::assets();
		$cid = self::cidades();

		$destaque = self::destaque_ids( 6 );
		$recentes = self::recentes_ids( $destaque, 6 );
		$listas   = self::listas_ids( 3 );
		[ $lat_titulo, $lat_ids, $lat_origem ] = self::lateral_ids();

		$h  = '<div class="mbh mbh-home" id="mbh-home"><div class="mbh-w">';
		$h .= '<h1 class="mbh-sr">' . esc_html( self::H1 ) . '</h1>';

		// Explorar.
		$h    .= '<div class="mbh-explorar"><div class="mbh-explorar__chips"><span class="mbh-explorar__rot">' . esc_html__( 'Explorar:', 'maisblog-home' ) . '</span>';
		$chips = [
			[ __( 'Hoje', 'maisblog-home' ), self::agenda_url( [ 'periodo' => 'hoje' ] ) ],
			[ __( 'Este fim de semana', 'maisblog-home' ), self::agenda_url( [ 'periodo' => 'fim-de-semana' ] ) ],
			[ __( 'Gratuitos', 'maisblog-home' ), self::agenda_url( [ 'preco' => 'gratuito' ] ) ],
		];
		if ( ! taxonomy_exists( 'agenda_categoria' ) || get_term_by( 'slug', 'infantil', 'agenda_categoria' ) ) {
			$chips[] = [ __( 'Para crianças', 'maisblog-home' ), self::agenda_url( [ 'categoria' => 'infantil' ] ) ];
		}
		$chips[] = [ __( 'Onde comer', 'maisblog-home' ), self::cat_url( 'comida' ) ];
		foreach ( $chips as $i => $c ) {
			$h .= '<a class="mbh-chip' . ( 0 === $i ? ' mbh-chip--on' : '' ) . '" href="' . esc_url( $c[1] ) . '">' . esc_html( $c[0] ) . '</a>';
		}
		$h .= '</div><div class="mbh-cidade"><label for="mbh-cidade">' . esc_html__( 'Cidade', 'maisblog-home' ) . '</label><select id="mbh-cidade" data-mbh-cidade><option value="' . esc_url( home_url( '/agenda/' ) ) . '">' . esc_html__( 'Toda a região', 'maisblog-home' ) . '</option>';
		foreach ( $cid as $slug => $nome ) {
			$h .= '<option value="' . esc_url( home_url( '/agenda/' . $slug . '/' ) ) . '">' . esc_html( $nome ) . '</option>';
		}
		$h .= '</select><noscript><ul class="mbh-cidade__ns">';
		foreach ( $cid as $slug => $nome ) {
			$h .= '<li><a href="' . esc_url( home_url( '/agenda/' . $slug . '/' ) ) . '">' . esc_html( $nome ) . '</a></li>';
		}
		$h .= '</ul></noscript></div></div>';

		// Destaque (carrossel).
		if ( $destaque ) {
			$h .= '<div class="mbh-dest">' . self::carrossel( array_slice( $destaque, 0, 4 ) );
			$lado = array_slice( $destaque, 4, 2 );
			if ( $lado ) {
				$h .= '<div class="mbh-dp">';
				foreach ( $lado as $id ) {
					$h .= self::cartao_lateral( $id );
				}
				$h .= '</div>';
			}
			$h .= '</div>';
		}

		$h .= '<div class="mbh-corpo"><div class="mbh-principal">';

		// Agenda.
		$abas = [
			[ __( 'Hoje', 'maisblog-home' ), 'hoje' ],
			[ __( 'Fim de semana', 'maisblog-home' ), 'fim-de-semana' ],
			[ __( 'Esta semana', 'maisblog-home' ), 'semana' ],
			[ __( 'Este mês', 'maisblog-home' ), 'mes' ],
		];
		$h .= '<section class="mbh-sec mbh-agenda" aria-labelledby="mbh-t-agenda">' . self::titulo_secao( __( 'Agenda', 'maisblog-home' ), 'mbh-t-agenda' );
		$h .= '<nav class="mbh-abas" aria-label="' . esc_attr__( 'Ver a agenda por período', 'maisblog-home' ) . '">';
		foreach ( $abas as $a ) {
			$h .= '<a href="' . esc_url( self::agenda_url( [ 'periodo' => $a[1] ] ) ) . '">' . esc_html( $a[0] ) . '</a>';
		}
		$h .= '</nav>';
		if ( shortcode_exists( 'agenda_proximos' ) ) {
			$h .= do_shortcode( '[agenda_proximos formato="carrossel" quantidade="10" titulo="" botao="' . esc_attr__( 'Ver agenda completa', 'maisblog-home' ) . '"]' );
		} else {
			$h .= '<p class="mbh-acoes"><a class="mbh-botao" href="' . esc_url( home_url( '/agenda/' ) ) . '">' . esc_html__( 'Ver agenda completa', 'maisblog-home' ) . '</a>'
				. '<a class="mbh-link-forte" href="' . esc_url( self::divulgar_url() ) . '">' . esc_html__( 'Divulgue seu evento', 'maisblog-home' ) . ' →</a></p>';
		}
		$h .= '</section>';

		// Banner largo (no lugar da faixa roxa do protótipo).
		if ( shortcode_exists( 'maisblog_banner' ) ) {
			$h .= '<div class="mbh-banner">' . do_shortcode( '[maisblog_banner slot="home-meio" grupo="toin" formato="largo"]' ) . '</div>';
		}

		// Mais recentes.
		if ( $recentes ) {
			$h .= '<section class="mbh-sec" aria-labelledby="mbh-t-rec">'
				. self::titulo_secao( __( 'Mais Recentes', 'maisblog-home' ), 'mbh-t-rec', '<a class="mbh-link-forte mbh-tit__ver" href="' . esc_url( self::blog_url() ) . '">' . esc_html__( 'Ver tudo', 'maisblog-home' ) . ' →</a>' )
				. '<nav class="mbh-cats" aria-label="' . esc_attr__( 'Categorias', 'maisblog-home' ) . '"><a class="mbh-cats__todas" href="' . esc_url( self::blog_url() ) . '">' . esc_html__( 'Todas', 'maisblog-home' ) . '</a>'
				. '<a href="' . esc_url( self::cat_url( 'diversao' ) ) . '">' . esc_html__( 'Diversão', 'maisblog-home' ) . '</a>'
				. '<a href="' . esc_url( self::cat_url( 'cultura' ) ) . '">' . esc_html__( 'Cultura', 'maisblog-home' ) . '</a>'
				. '<a href="' . esc_url( self::cat_url( 'vida-e-bem-estar' ) ) . '">' . esc_html__( 'Vida e Bem-Estar', 'maisblog-home' ) . '</a></nav>'
				. '<div class="mbh-recentes">';
			foreach ( $recentes as $id ) {
				$h .= self::cartao_recente( $id );
			}
			$h .= '</div></section>';
		}

		// Listas.
		if ( $listas ) {
			$h .= '<section class="mbh-sec" aria-labelledby="mbh-t-listas">' . self::titulo_secao( __( 'Listas', 'maisblog-home' ), 'mbh-t-listas', '<a class="mbh-link-forte mbh-tit__ver" href="' . esc_url( self::listas_url() ) . '">' . esc_html__( 'Ver todas', 'maisblog-home' ) . ' →</a>' ) . '<div class="mbh-listas">';
			foreach ( $listas as $id ) {
				$h .= self::item_lista( $id );
			}
			$h .= '</div></section>';
		}
		$h .= '</div>'; // principal.

		// Lateral.
		$h .= '<aside class="mbh-lateral" aria-label="' . esc_attr__( 'Complementos', 'maisblog-home' ) . '">';
		if ( $lat_ids ) {
			$h .= '<section class="mbh-card" aria-labelledby="mbh-t-lat" data-origem="' . esc_attr( $lat_origem ) . '"><div class="mbh-tit mbh-tit--pq"><h2 id="mbh-t-lat">' . esc_html( $lat_titulo ) . '</h2><span class="mbh-tit__linha" aria-hidden="true"></span></div><ol class="mbh-rank">';
			foreach ( $lat_ids as $i => $id ) {
				$h .= '<li><a href="' . esc_url( (string) get_permalink( $id ) ) . '"><span class="mbh-rank__n" aria-hidden="true">' . ( $i + 1 ) . '</span><span class="mbh-rank__t">' . esc_html( get_the_title( $id ) ) . '</span></a></li>';
			}
			$h .= '</ol></section>';
		}
		if ( shortcode_exists( 'maisblog_banner' ) ) {
			$h .= '<div class="mbh-banner mbh-banner--lat">' . do_shortcode( '[maisblog_banner slot="home-lateral" grupo="blog" formato="lateral"]' ) . '</div>';
		}
		$h .= '<section class="mbh-card mbh-card--rosa" aria-labelledby="mbh-t-cid"><h2 class="mbh-card__t" id="mbh-t-cid">' . esc_html__( 'Por cidade', 'maisblog-home' ) . '</h2><div class="mbh-pilulas">';
		foreach ( $cid as $slug => $nome ) {
			$h .= '<a href="' . esc_url( home_url( '/agenda/' . $slug . '/' ) ) . '">' . esc_html( $nome ) . '</a>';
		}
		$h .= '</div></section>';
		$h .= '<section class="mbh-card" aria-labelledby="mbh-t-contato"><h2 class="mbh-card__t" id="mbh-t-contato">' . esc_html__( 'Nosso Contato', 'maisblog-home' ) . '</h2><ul class="mbh-redes">';
		foreach ( self::redes() as $r ) {
			$h .= '<li><a href="' . esc_url( $r[1] ) . '" aria-label="' . esc_attr( $r[0] ) . '"' . ( 0 === strpos( $r[1], 'http' ) ? ' target="_blank" rel="noopener"' : '' ) . '>' . self::icone( $r[2] ) . '</a></li>';
		}
		$h .= '</ul></section></aside></div></div></div>';
		return $css . $h;
	}

	// --- [maisblog_rodape] ---------------------------------------------------

	public static function rodape( $atts = [] ): string {
		$css = self::assets();
		$h   = '<footer class="mbh mbh-rod"><div class="mbh-w">';
		$h  .= '<section class="mbh-faixa" aria-labelledby="mbh-t-faixa"><div class="mbh-faixa__txt"><h2 id="mbh-t-faixa">' . esc_html__( 'Seu evento ou negócio para quem vive a região', 'maisblog-home' ) . '</h2>'
			. '<p>' . esc_html__( 'Banners, matérias e destaque na agenda do +blog.', 'maisblog-home' ) . '</p></div>'
			. '<a class="mbh-botao mbh-botao--preto" href="' . esc_url( self::WHATSAPP ) . '" target="_blank" rel="noopener">' . esc_html__( 'Anuncie no +blog', 'maisblog-home' ) . '</a>'
			. '<a class="mbh-botao mbh-botao--branco" href="' . esc_url( self::divulgar_url() ) . '">' . esc_html__( 'Divulgar evento grátis', 'maisblog-home' ) . '</a></section>';

		$h .= '<div class="mbh-preto"><div class="mbh-preto__cols"><div class="mbh-preto__marca">'
			. '<a class="mbh-logo" href="' . esc_url( home_url( '/' ) ) . '" aria-label="' . esc_attr__( '+blog, página inicial', 'maisblog-home' ) . '">' . self::logo( 'mbh-logo__img mbh-logo__img--rod' ) . '</a>'
			. '<p>' . esc_html__( "Cultura, lazer, gastronomia e eventos em Americana, Santa Bárbara d'Oeste e Nova Odessa.", 'maisblog-home' ) . '</p></div>';

		$col = static function ( string $titulo, array $links ): string {
			$o = '<nav class="mbh-preto__col" aria-label="' . esc_attr( $titulo ) . '"><h2>' . esc_html( $titulo ) . '</h2><ul>';
			foreach ( $links as $l ) {
				$o .= '<li><a href="' . esc_url( $l[1] ) . '"' . ( ! empty( $l[2] ) ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $l[0] ) . '</a></li>';
			}
			return $o . '</ul></nav>';
		};
		$cats    = [
			[ 'Agenda', home_url( '/agenda/' ) ],
			[ 'Cultura', self::cat_url( 'cultura' ) ],
			[ 'Diversão', self::cat_url( 'diversao' ) ],
			[ 'Vida e Bem-Estar', self::cat_url( 'vida-e-bem-estar' ) ],
			[ 'Listas', self::listas_url() ],
		];
		$cidades = [];
		foreach ( self::cidades() as $slug => $nome ) {
			$cidades[] = [ $nome, home_url( '/agenda/' . $slug . '/' ) ];
		}
		$h .= $col( __( 'Categorias', 'maisblog-home' ), $cats ) . $col( __( 'Cidades', 'maisblog-home' ), $cidades )
			. $col(
				__( 'O +blog', 'maisblog-home' ),
				[
					[ __( 'Anuncie', 'maisblog-home' ), self::WHATSAPP, true ],
					[ __( 'Divulgue seu evento', 'maisblog-home' ), self::divulgar_url() ],
					[ __( 'Contato', 'maisblog-home' ), self::contato_url() ],
				]
			);
		$h .= '</div><div class="mbh-preto__base"><p>' . esc_html( sprintf( 'Todos os direitos reservados · +blog © %s · ', wp_date( 'Y' ) ) )
			. esc_html__( 'Site desenvolvido por', 'maisblog-home' ) . ' <a href="https://toin.com.br/?utm_source=maisblog&amp;utm_medium=rodape" target="_blank" rel="noopener">TOIN</a></p>'
			. '<a href="' . esc_url( self::PRIVACIDADE ) . '" target="_blank" rel="noopener">' . esc_html__( 'Política de Privacidade', 'maisblog-home' ) . '</a></div></div>';
		$h .= '</div></footer>';
		return $css . $h;
	}
}
