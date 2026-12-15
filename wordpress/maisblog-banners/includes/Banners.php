<?php
namespace MaisBlog\Banners;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode [maisblog_banner slot="..." grupo="toin|blog" formato="largo|lateral|rodape"].
 *
 * Cada slot imprime todas as campanhas candidatas do seu grupo (a primeira já visível, as outras em <template>)
 * e o assets/banners.js sorteia uma por visita no navegador: o LiteSpeed serve HTML em cache, então o sorteio
 * não pode ser no servidor. Sem JavaScript fica a primeira candidata.
 */
final class Banners {

	public const FORMATOS = [ 'largo', 'lateral', 'rodape' ];

	/**
	 * Campanhas. `destino`: caminho da página para a qual a campanha aponta (a campanha some dessa página);
	 * `prefixo`: vale também para as páginas abaixo dele.
	 */
	public const CAMPANHAS = [
		'c1' => [ 'grupo' => 'toin' ],
		'c2' => [ 'grupo' => 'toin' ],
		'c3' => [ 'grupo' => 'toin' ],
		'c4' => [ 'grupo' => 'blog', 'destino' => '/', 'prefixo' => false ],
		'c5' => [ 'grupo' => 'blog', 'destino' => '/categorias/comida/', 'prefixo' => true ],
		'c6' => [ 'grupo' => 'blog', 'destino' => '/agenda/', 'prefixo' => true ],
	];

	/** Campanhas já usadas como "primeira candidata" nesta requisição (slots diferentes começam por campanhas diferentes). */
	private static array $usadas = [];

	public static function iniciar(): void {
		add_shortcode( 'maisblog_banner', [ self::class, 'shortcode' ] );
		add_filter( 'script_loader_tag', [ self::class, 'marcar_script' ], 10, 2 );
	}

	/** Pede ao LiteSpeed para não adiar nem combinar o script (o sorteio precisa rodar logo). */
	public static function marcar_script( $tag, $handle ) {
		if ( 'maisblog-banners' === $handle && is_string( $tag ) && false === strpos( $tag, 'data-no-optimize' ) ) {
			$tag = str_replace( '<script ', '<script data-no-optimize="1" ', $tag );
		}
		return $tag;
	}

	/** Só para os testes. */
	public static function zerar(): void {
		self::$usadas = [];
	}

	/** Caminho da página atual, com barra no fim e sem a pasta do WordPress (ex.: /agenda/evento/x/). */
	public static function caminho_atual(): string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) {
			$path = substr( $path, strlen( $base ) );
		}
		$path = strtolower( rawurldecode( $path ) );
		$path = '/' . trim( $path, '/' );
		$path = '/' === $path ? '/' : $path . '/';
		return (string) apply_filters( 'maisblog_banners_caminho_atual', $path );
	}

	/** Campanhas do grupo, sem a que aponta para a página atual. */
	public static function candidatas( string $grupo, string $caminho ): array {
		$ids = [];
		foreach ( self::CAMPANHAS as $id => $c ) {
			if ( $c['grupo'] !== $grupo ) {
				continue;
			}
			if ( isset( $c['destino'] ) ) {
				$dest = $c['destino'];
				if ( $caminho === $dest || ( ! empty( $c['prefixo'] ) && 0 === strpos( $caminho, $dest ) ) ) {
					continue;
				}
			}
			$ids[] = $id;
		}
		return $ids;
	}

	public static function shortcode( $atts = [] ): string {
		$a = shortcode_atts(
			[
				'slot'    => 'slot',
				'grupo'   => 'blog',
				'formato' => 'largo',
			],
			is_array( $atts ) ? $atts : [],
			'maisblog_banner'
		);

		$grupo   = in_array( $a['grupo'], [ 'toin', 'blog' ], true ) ? $a['grupo'] : 'blog';
		$formato = in_array( $a['formato'], self::FORMATOS, true ) ? $a['formato'] : 'largo';
		$slot    = sanitize_key( $a['slot'] );

		$ids = self::candidatas( $grupo, self::caminho_atual() );
		if ( ! $ids ) {
			return '';
		}

		// Primeira candidata (a que aparece sem JavaScript): a primeira ainda não usada por outro slot desta página.
		$livre = array_values( array_diff( $ids, self::$usadas ) );
		$vista = $livre ? $livre[0] : $ids[0];
		self::$usadas[] = $vista;
		$ordem = array_merge( [ $vista ], array_values( array_diff( $ids, [ $vista ] ) ) );

		$assets = MAISBLOG_BANNERS_URL . 'assets/';
		$html   = '';
		foreach ( $ordem as $i => $id ) {
			$peca = self::peca( $id, $formato, $assets );
			if ( '' === $peca ) {
				continue;
			}
			$html .= 0 === $i ? $peca : '<template data-campanha="' . esc_attr( $id ) . '">' . $peca . '</template>';
		}
		if ( '' === $html ) {
			return '';
		}

		return self::estilos() . self::script()
			. '<div class="mb-slot" data-mb="1" data-slot="' . esc_attr( $slot ) . '" data-grupo="' . esc_attr( $grupo ) . '" data-formato="' . esc_attr( $formato ) . '">'
			. $html . '</div>';
	}

	/** Fragmento HTML de uma peça (com {{A}} trocado pela URL de assets/). */
	private static function peca( string $id, string $formato, string $assets ): string {
		$arquivo = MAISBLOG_BANNERS_DIR . 'templates/' . $id . '-' . $formato . '.html';
		if ( ! is_readable( $arquivo ) ) {
			return '';
		}
		return str_replace( '{{A}}', esc_url( $assets ), (string) file_get_contents( $arquivo ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * CSS só quando algum banner roda. O <link> sai junto do primeiro banner (válido no <body>) para que ele
	 * já nasça estilizado, sem piscar sem estilo.
	 */
	private static function estilos(): string {
		if ( wp_style_is( 'maisblog-banners', 'done' ) ) {
			return '';
		}
		if ( ! wp_style_is( 'maisblog-banners', 'registered' ) ) {
			wp_register_style( 'maisblog-banners', MAISBLOG_BANNERS_URL . 'assets/css/banners.css', [], MAISBLOG_BANNERS_VERSAO );
		}
		wp_enqueue_style( 'maisblog-banners' );
		ob_start();
		wp_print_styles( 'maisblog-banners' );
		return (string) ob_get_clean();
	}

	private static function script(): string {
		if ( ! wp_script_is( 'maisblog-banners', 'registered' ) ) {
			wp_register_script(
				'maisblog-banners',
				MAISBLOG_BANNERS_URL . 'assets/banners.js',
				[],
				MAISBLOG_BANNERS_VERSAO,
				[ 'in_footer' => true, 'strategy' => 'defer' ]
			);
		}
		wp_enqueue_script( 'maisblog-banners' );
		return '';
	}
}
