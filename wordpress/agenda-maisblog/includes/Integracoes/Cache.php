<?php
namespace MaisBlog\Agenda\Integracoes;

use MaisBlog\Agenda\Tipos;

defined( 'ABSPATH' ) || exit;

/**
 * Integração com o WP Rocket (se estiver ativo): páginas pessoais e o .ics ficam fora do cache e, quando um
 * evento muda, só as páginas que o mostram são limpas. Sem o WP Rocket nada aqui faz nada. As páginas da
 * comunidade já mandam cabeçalhos sem cache e DONOTCACHEPAGE (Paginas::sem_cache); esta é a segunda camada.
 */
final class Cache {

	/** Padrões (regex, como o WP Rocket espera) que nunca entram no cache. */
	public const EXCLUIR = [
		'/agenda/(entrar|enviar|meus-eventos)/(.*)',
		'/agenda/evento/(.*)/ics/?',
	];

	public static function iniciar(): void {
		add_filter( 'rocket_cache_reject_uri', [ self::class, 'uris_fora_do_cache' ] );
		add_action( 'agenda_maisblog_conteudo_mudou', [ self::class, 'limpar' ] );
	}

	/**
	 * @param mixed $uris Lista atual do WP Rocket.
	 * @return array
	 */
	public static function uris_fora_do_cache( $uris ): array {
		$uris = is_array( $uris ) ? $uris : [];
		foreach ( self::EXCLUIR as $padrao ) {
			if ( ! in_array( $padrao, $uris, true ) ) {
				$uris[] = $padrao;
			}
		}
		return $uris;
	}

	/** Limpa o evento, o local dele, /agenda/ e a página de cada cidade. */
	public static function limpar( int $evento_id ): void {
		if ( ! function_exists( 'rocket_clean_post' ) ) {
			return;
		}
		rocket_clean_post( $evento_id );
		$local = (int) get_post_meta( $evento_id, '_agenda_local_id', true );
		if ( $local > 0 ) {
			rocket_clean_post( $local );
		}
		if ( function_exists( 'rocket_clean_files' ) ) {
			$urls = [ home_url( '/agenda/' ) ];
			foreach ( array_keys( Tipos::CIDADES ) as $slug ) {
				$urls[] = home_url( '/agenda/' . $slug . '/' );
			}
			rocket_clean_files( $urls );
		}
	}
}
