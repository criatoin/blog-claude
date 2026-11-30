<?php
namespace MaisBlog\Agenda\Comunidade;

use MaisBlog\Agenda\Publico;

defined( 'ABSPATH' ) || exit;

/**
 * Páginas públicas da comunidade (/agenda/entrar|enviar|meus-eventos): proteção de acesso, cache, noindex
 * e ponto de extensão do miolo. O miolo de cada página é montado pelas tasks seguintes via filtro.
 */
final class Paginas {

	public static function iniciar(): void {
		add_action( 'template_redirect', [ self::class, 'despachar' ], 5 );
		add_filter( 'wp_robots', [ self::class, 'noindex' ] );
	}

	/** Página da comunidade da requisição atual, ou '' (outra tela). */
	public static function atual(): string {
		return Publico::pagina_comunidade();
	}

	public static function despachar(): void {
		$pagina = self::atual();
		if ( '' === $pagina ) {
			return;
		}
		self::sem_cache();

		$usuario = get_current_user_id();
		$completo = $usuario > 0 && Organizador::perfil_completo( $usuario );

		if ( 'entrar' === $pagina ) {
			if ( $completo ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só escolhe um destino do próprio site (volta_segura).
				$volta = isset( $_GET['volta'] ) && is_string( $_GET['volta'] ) ? wp_unslash( $_GET['volta'] ) : '';
				wp_safe_redirect( Links::volta_segura( $volta ) );
				exit;
			}
			// Logado com perfil incompleto: a tela de entrada mostra o perfil (Task 8), sem redirecionar.
		} elseif ( ! $completo ) {
			wp_safe_redirect( Links::entrar( self::endereco_atual() ) );
			exit;
		}

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			// O handler da ação confere nonce, posse e limites; aqui só sabemos que o acesso à página é permitido.
			do_action( "agenda_maisblog_post_{$pagina}" );
		}
	}

	/** Páginas pessoais nunca vão para cache de página nem de navegador. */
	public static function sem_cache(): void {
		do_action( 'agenda_maisblog_sem_cache' );
		nocache_headers();
		self::definir_nao_cachear();
	}

	/**
	 * Plugins de cache de página (WP Rocket e outros) respeitam a constante e não leem os cabeçalhos.
	 * O filtro é o ponto de teste: devolver false impede o define (uma constante vaza para o processo todo).
	 */
	public static function definir_nao_cachear(): void {
		if ( apply_filters( 'agenda_maisblog_definir_donotcache', true ) && ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
	}

	/** Miolo da página, fornecido por filtro (Tasks 8, 10, 14). */
	public static function render( string $pagina ): string {
		if ( ! in_array( $pagina, Publico::PAGINAS_COMUNIDADE, true ) ) {
			return '';
		}
		return (string) apply_filters( "agenda_maisblog_render_{$pagina}", '' );
	}

	public static function noindex( $robots ): array {
		$robots = (array) $robots;
		if ( '' !== self::atual() ) {
			unset( $robots['max-image-preview'], $robots['index'], $robots['follow'] );
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	/** Caminho + query da requisição atual (a volta só aceita as nossas páginas; o resto é descartado em Links). */
	private static function endereco_atual(): string {
		$uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		return $uri;
	}
}
