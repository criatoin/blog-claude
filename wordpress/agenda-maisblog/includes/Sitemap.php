<?php
namespace MaisBlog\Agenda;

use MaisBlog\Agenda\Vista\Formato;

defined( 'ABSPATH' ) || exit;

/**
 * Sitemap das páginas virtuais da agenda: /agenda/, uma página por cidade e /agenda/como-divulgar/.
 *
 * Com o AIOSEO: o filtro `aioseo_sitemap_additional_pages` só roda se "Páginas adicionais" estiver ligada nas opções
 * dele, então usamos `aioseo_sitemap_indexes` (roda sempre) para acrescentar ao índice um sub-sitemap nosso,
 * `/agenda-sitemap.xml`, servido por este plugin em `parse_request` (antes do AIOSEO, que trataria "*-sitemap.xml"
 * como tipo desconhecido). Sem o AIOSEO: provider simples no sitemap do núcleo. Nenhuma opção de outro plugin muda.
 */
final class Sitemap {

	public const ARQUIVO = 'agenda-sitemap.xml';

	/** Data da última mudança de conteúdo de /agenda/como-divulgar/ (atualizar quando o texto mudar). */
	public const DIVULGAR_LASTMOD = '2026-12-10';

	public static function iniciar(): void {
		add_filter( 'aioseo_sitemap_indexes', [ self::class, 'acrescentar_ao_indice' ] );
		add_action( 'parse_request', [ self::class, 'servir' ], 1 );
		add_action( 'wp_sitemaps_init', [ self::class, 'registrar_no_nucleo' ] );
	}

	public static function url(): string {
		return home_url( '/' . self::ARQUIVO );
	}

	/** Entradas: [ [ 'loc' => url, 'lastmod' => ISO 8601 ou '' ], … ]. Sem entrar/enviar/meus-eventos nem filtros. */
	public static function entradas(): array {
		$entradas   = [];
		$entradas[] = [ 'loc' => Formato::url_lista( null ), 'lastmod' => self::ultima_modificacao( '' ) ];
		foreach ( array_keys( Tipos::CIDADES ) as $slug ) {
			$entradas[] = [ 'loc' => Formato::url_lista( $slug ), 'lastmod' => self::ultima_modificacao( $slug ) ];
		}
		$entradas[] = [
			'loc'     => home_url( '/agenda/' . Publico::PAGINA_DIVULGAR . '/' ),
			'lastmod' => gmdate( 'c', (int) strtotime( self::DIVULGAR_LASTMOD . ' 00:00:00 UTC' ) ),
		];
		return $entradas;
	}

	/** Última modificação de evento publicado (e sem senha), geral ou da cidade; '' se não há. */
	public static function ultima_modificacao( string $cidade ): string {
		$args = [
			'post_type'              => 'agenda_evento',
			'post_status'            => 'publish',
			'has_password'           => false,
			'posts_per_page'         => 1,
			'orderby'                => 'post_modified_gmt',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
		];
		if ( '' !== $cidade ) {
			$args['tax_query'] = [ [ 'taxonomy' => 'agenda_cidade', 'field' => 'slug', 'terms' => $cidade ] ]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}
		$posts = get_posts( $args );
		if ( ! $posts || '0000-00-00 00:00:00' === $posts[0]->post_modified_gmt ) {
			return '';
		}
		return gmdate( 'c', (int) strtotime( $posts[0]->post_modified_gmt . ' UTC' ) );
	}

	/** XML <urlset> das entradas (loc e lastmod escapados). */
	public static function xml( array $entradas ): string {
		$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $entradas as $e ) {
			$xml .= "\t<url>\n\t\t<loc>" . esc_xml( (string) $e['loc'] ) . "</loc>\n";
			if ( '' !== (string) $e['lastmod'] ) {
				$xml .= "\t\t<lastmod>" . esc_xml( (string) $e['lastmod'] ) . "</lastmod>\n";
			}
			$xml .= "\t</url>\n";
		}
		return $xml . "</urlset>\n";
	}

	/** aioseo_sitemap_indexes: acrescenta o sub-sitemap da agenda ao índice. */
	public static function acrescentar_ao_indice( $indices ) {
		if ( ! is_array( $indices ) || ! Seo::aioseo_ativo() ) {
			return $indices;
		}
		$entradas = self::entradas();
		$datas     = array_filter( array_column( $entradas, 'lastmod' ) );
		$indices[] = [
			'loc'     => self::url(),
			'lastmod' => $datas ? max( $datas ) : '',
			'count'   => count( $entradas ),
		];
		return $indices;
	}

	/** O pedido é para /agenda-sitemap.xml? ($wp->request vem sem a barra inicial.) */
	public static function e_pedido( string $caminho ): bool {
		return self::ARQUIVO === trim( $caminho, '/' );
	}

	/** parse_request (prioridade 1): com o AIOSEO ativo, responde o sub-sitemap e encerra. */
	public static function servir( $wp ): void {
		if ( ! Seo::aioseo_ativo() || ! is_object( $wp ) || ! self::e_pedido( (string) ( $wp->request ?? '' ) ) ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow' );
		echo self::xml( self::entradas() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_xml em cada valor.
		exit;
	}

	/** Sem o AIOSEO (núcleo ativo): provider simples. */
	public static function registrar_no_nucleo( $servidor ): void {
		if ( Seo::aioseo_ativo() || ! is_object( $servidor ) || ! isset( $servidor->registry ) ) {
			return;
		}
		$servidor->registry->add_provider( 'agenda', new SitemapProvider() );
	}
}
