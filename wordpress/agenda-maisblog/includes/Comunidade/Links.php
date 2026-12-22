<?php
namespace MaisBlog\Agenda\Comunidade;

defined( 'ABSPATH' ) || exit;

/**
 * Única fonte das URLs da comunidade. Nenhum outro arquivo monta esses endereços à mão.
 */
final class Links {

	public static function entrar( string $volta = '' ): string {
		$url      = home_url( '/agenda/entrar/' );
		$relativa = self::normalizar_volta( $volta );
		return null === $relativa ? $url : add_query_arg( 'volta', rawurlencode( $relativa ), $url );
	}

	/** @param int $editar ID da submissão a editar; @param int $enviado ID do evento recém-enviado (tela de confirmação). */
	public static function enviar( int $editar = 0, int $enviado = 0 ): string {
		$url = home_url( '/agenda/enviar/' );
		if ( $enviado > 0 ) {
			return add_query_arg( 'enviado', $enviado, $url );
		}
		return $editar > 0 ? add_query_arg( 'editar', $editar, $url ) : $url;
	}

	/** Página pública "Como divulgar" (valores e como funciona). */
	public static function como_divulgar(): string {
		return home_url( '/agenda/como-divulgar/' );
	}

	/** @param array $args Parâmetros escalares (ex.: ver => 3). */
	public static function meus_eventos( array $args = [] ): string {
		$url   = home_url( '/agenda/meus-eventos/' );
		$certo = array_filter( $args, 'is_scalar' );
		return $certo ? add_query_arg( self::codificar( $certo ), $url ) : $url;
	}

	/** Fila de pendentes: a lista nativa do painel. */
	public static function pendentes(): string {
		return admin_url( 'edit.php?post_type=agenda_evento&post_status=pending' );
	}

	public static function editar_no_painel( int $id ): string {
		return admin_url( 'post.php?post=' . $id . '&action=edit' );
	}

	/** Tela "Revisar evento" do painel (prévia + Aprovar/Recusar). Nenhum outro lugar monta esta URL. */
	public static function revisar( int $id ): string {
		return admin_url( 'edit.php?post_type=agenda_evento&page=agenda-revisar&evento=' . $id );
	}

	/**
	 * Destino pós-login: só /agenda/enviar/ ou /agenda/meus-eventos/ deste site (com a query string);
	 * qualquer outra coisa (externo, protocolo relativo, traversal, quebra de linha) cai em "Enviar evento"
	 * (decisão R4 do dono, 09/12/2026: "Meus eventos" ainda é só "em breve").
	 */
	public static function volta_segura( string $volta ): string {
		$relativa = self::normalizar_volta( $volta );
		return null === $relativa ? self::enviar() : home_url( $relativa );
	}

	/** Chaves e valores escalares codificados (add_query_arg não codifica). */
	private static function codificar( array $args ): array {
		$saida = [];
		foreach ( $args as $chave => $valor ) {
			$saida[ rawurlencode( (string) $chave ) ] = rawurlencode( (string) $valor );
		}
		return $saida;
	}

	/** Caminho (relativo à home) + query de uma volta permitida, ou null. Fragmento é descartado. */
	private static function normalizar_volta( string $volta ): ?string {
		$volta = trim( $volta );
		if ( '' === $volta || strlen( $volta ) > 500 || preg_match( '/[\x00-\x1F\x7F\\\\]/', $volta ) ) {
			return null;
		}
		$partes = wp_parse_url( $volta );
		if ( ! is_array( $partes ) ) {
			return null;
		}
		$base      = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		$host_home = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( isset( $partes['host'] ) || isset( $partes['scheme'] ) ) {
			// URL absoluta só se for deste mesmo site (host e porta) e http(s).
			if ( ! isset( $partes['scheme'], $partes['host'] ) || ! in_array( $partes['scheme'], [ 'http', 'https' ], true )
				|| 0 !== strcasecmp( $partes['host'], $host_home ) || ( $partes['port'] ?? null ) !== wp_parse_url( home_url(), PHP_URL_PORT ) ) {
				return null;
			}
		} elseif ( 0 !== strpos( $volta, '/' ) || 0 === strpos( $volta, '//' ) ) {
			return null;
		}
		$caminho = (string) ( $partes['path'] ?? '' );
		if ( '' !== $base ) {
			if ( 0 !== strpos( $caminho, $base . '/' ) ) {
				return null;
			}
			$caminho = substr( $caminho, strlen( $base ) );
		}
		if ( ! preg_match( '#^/agenda/(enviar|meus-eventos)/?$#', $caminho, $m ) ) {
			return null; // inclui "/agenda/enviar/../x" e "%2e%2e": o caminho tem de ser exatamente uma das duas páginas
		}
		$relativa = '/agenda/' . $m[1] . '/';
		$query    = (string) ( $partes['query'] ?? '' );
		if ( '' !== $query ) {
			wp_parse_str( $query, $args );
			$certos = array_filter( $args, 'is_scalar' );
			if ( $certos ) {
				$relativa = add_query_arg( self::codificar( $certos ), $relativa );
			}
		}
		return $relativa;
	}
}
