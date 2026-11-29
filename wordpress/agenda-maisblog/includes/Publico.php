<?php
namespace MaisBlog\Agenda;

use MaisBlog\Agenda\Vista\EventoVista;
use MaisBlog\Agenda\Vista\Formato;
use MaisBlog\Agenda\Vista\ListaVista;
use MaisBlog\Agenda\Vista\LocalVista;

defined( 'ABSPATH' ) || exit;

/**
 * Telas públicas: rotas, guardas de visibilidade, templates e título.
 * A renderização fica em Vista\*; toda leitura de eventos passa por Consulta.
 * NÃO registra /agenda/entrar, /agenda/enviar, /agenda/meus-eventos (reservadas ao Plano 2).
 */
final class Publico {

	private const PERIODOS = [ 'proximos', 'hoje', 'fim-de-semana', 'semana', 'mes', 'intervalo' ];

	public static function iniciar(): void {
		add_action( 'init', [ self::class, 'registrar_rotas' ], 20 );
		add_filter( 'query_vars', [ self::class, 'query_vars' ] );
		add_filter( 'posts_pre_query', [ self::class, 'pular_consulta_principal' ], 10, 2 );
		add_action( 'template_redirect', [ self::class, 'redirecionar_cidade' ], 1 );
		add_action( 'template_redirect', [ self::class, 'redirecionar_local_mesclado' ], 1 );
		add_action( 'template_redirect', [ self::class, 'bloquear_nao_publicado' ], 2 );
		add_filter( 'template_include', [ self::class, 'template' ] );
		add_filter( 'pre_get_document_title', [ self::class, 'titulo' ] );
		add_action( 'wp_enqueue_scripts', [ self::class, 'enfileirar' ] );
	}

	// --- Rotas -------------------------------------------------------------

	public static function registrar_rotas(): void {
		add_rewrite_rule( '^agenda/?$', 'index.php?agenda_pagina=lista', 'top' );
		$cidades = implode( '|', array_map( 'preg_quote', array_keys( Tipos::CIDADES ) ) );
		add_rewrite_rule( '^agenda/(' . $cidades . ')/?$', 'index.php?agenda_pagina=lista&agenda_cidade=$matches[1]', 'top' );
	}

	public static function query_vars( array $vars ): array {
		return array_merge( $vars, [ 'agenda_pagina', 'agenda_cidade' ] );
	}

	private static function e_lista(): bool {
		return 'lista' === get_query_var( 'agenda_pagina' );
	}

	/** A lista não usa a consulta principal do WP (só Consulta): evita rodar um SQL inútil de posts. */
	public static function pular_consulta_principal( $posts, $query ) {
		if ( $query instanceof \WP_Query && $query->is_main_query() && 'lista' === $query->get( 'agenda_pagina' ) ) {
			$query->found_posts   = 0;
			$query->max_num_pages = 0;
			return [];
		}
		return $posts;
	}

	// --- Filtros da requisição ---------------------------------------------

	/**
	 * Reduz o GET a filtros seguros para Consulta. Não-escalares são ignorados.
	 *
	 * @param array       $get              Normalmente $_GET.
	 * @param string|null $cidade_do_caminho Slug vindo da rota (tem prioridade sobre ?cidade=).
	 */
	public static function filtros_da_requisicao( array $get, ?string $cidade_do_caminho ): array {
		$texto = static function ( string $chave ) use ( $get ): string {
			return isset( $get[ $chave ] ) && is_scalar( $get[ $chave ] ) ? trim( sanitize_text_field( wp_unslash( (string) $get[ $chave ] ) ) ) : '';
		};

		$f = [];
		if ( in_array( $texto( 'periodo' ), self::PERIODOS, true ) ) {
			$f['periodo'] = $texto( 'periodo' );
		}
		foreach ( [ 'de', 'ate' ] as $k ) {
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $texto( $k ) ) ) {
				$f[ $k ] = $texto( $k );
			}
		}
		if ( in_array( $texto( 'preco' ), [ 'gratuito', 'pago' ], true ) ) {
			$f['preco'] = $texto( 'preco' );
		}
		$cat = sanitize_title( $texto( 'categoria' ) );
		if ( '' !== $cat && get_term_by( 'slug', $cat, 'agenda_categoria' ) ) {
			$f['categoria'] = $cat;
		}
		$q = trim( mb_substr( $texto( 'q' ), 0, 100 ) );
		if ( '' !== $q ) {
			$f['q'] = $q;
		}
		$cidade = $cidade_do_caminho ?? $texto( 'cidade' );
		if ( '' !== $cidade && isset( Tipos::CIDADES[ $cidade ] ) ) {
			$f['cidade'] = $cidade;
		}
		$f['pagina'] = max( 1, (int) $texto( 'pagina' ) );
		return $f;
	}

	// --- Render (testável) -------------------------------------------------

	public static function render_lista( array $f ): string {
		return ListaVista::render( $f );
	}

	public static function render_evento( int $id ): string {
		return EventoVista::render( $id );
	}

	public static function render_local( int $id ): string {
		return LocalVista::render( $id );
	}

	// --- Redirecionamentos e guardas ---------------------------------------

	/** ?cidade=<slug> na lista ⇒ 301 para /agenda/<slug>/ preservando os demais filtros. */
	public static function redirecionar_cidade(): void {
		if ( ! self::e_lista() || ! isset( $_GET['cidade'] ) || ! is_string( $_GET['cidade'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$slug = sanitize_title( wp_unslash( $_GET['cidade'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( Tipos::CIDADES[ $slug ] ) ) {
			return;
		}
		$f = self::filtros_da_requisicao( wp_unslash( $_GET ), $slug ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput
		wp_safe_redirect( Formato::url_lista( $slug, $f ), 301 );
		exit;
	}

	/** Local mesclado ⇒ 301 para o destino publicado (senão segue o 404 normal). */
	public static function redirecionar_local_mesclado(): void {
		$slug = get_query_var( 'agenda_local' );
		if ( ! is_string( $slug ) || '' === $slug ) {
			return;
		}
		$achados = get_posts( [ 'post_type' => 'agenda_local', 'name' => $slug, 'post_status' => array_values( array_diff( get_post_stati(), [ 'trash', 'auto-draft' ] ) ), 'numberposts' => 1 ] );
		$destino = $achados ? (int) get_post_meta( $achados[0]->ID, '_agenda_mesclado_em', true ) : 0;
		if ( $destino <= 0 ) {
			return;
		}
		$alvo = get_post( $destino );
		if ( $alvo && 'agenda_local' === $alvo->post_type && 'publish' === $alvo->post_status && '' === (string) $alvo->post_password && ! get_post_meta( $destino, '_agenda_mesclado_em', true ) ) {
			wp_safe_redirect( (string) get_permalink( $alvo ), 301 );
			exit;
		}
	}

	/** Visitante só vê evento/local publicado, sem senha e (local) não mesclado; quem edita pode pré-visualizar. */
	public static function bloquear_nao_publicado(): void {
		if ( is_singular( 'agenda_evento' ) ) {
			$id    = (int) get_queried_object_id();
			$pode  = Consulta::evento_visivel( $id );
		} elseif ( is_singular( 'agenda_local' ) ) {
			$id    = (int) get_queried_object_id();
			$post  = get_post( $id );
			$pode  = $post && 'publish' === $post->post_status && '' === (string) $post->post_password && ! get_post_meta( $id, '_agenda_mesclado_em', true );
		} else {
			return;
		}
		if ( $pode || current_user_can( 'edit_post', $id ) ) {
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	// --- Template, título, CSS ---------------------------------------------

	private static function e_tela_publica(): bool {
		return ! is_404() && ( self::e_lista() || is_singular( 'agenda_evento' ) || is_singular( 'agenda_local' ) );
	}

	public static function template( $original ) {
		if ( is_404() ) {
			return $original;
		}
		$arquivo = null;
		if ( self::e_lista() ) {
			$arquivo = 'agenda.php';
		} elseif ( is_singular( 'agenda_evento' ) ) {
			$arquivo = 'evento.php';
		} elseif ( is_singular( 'agenda_local' ) ) {
			$arquivo = 'local.php';
		}
		return $arquivo ? AGENDA_MAISBLOG_DIR . 'templates/' . $arquivo : $original;
	}

	public static function titulo( $titulo ) {
		if ( is_404() ) {
			return $titulo;
		}
		if ( self::e_lista() ) {
			$cidade = (string) get_query_var( 'agenda_cidade' );
			return isset( Tipos::CIDADES[ $cidade ] )
				? sprintf( /* translators: %s: cidade */ __( 'Agenda de %s — +blog', 'agenda-maisblog' ), Tipos::CIDADES[ $cidade ] )
				: __( 'Agenda — +blog', 'agenda-maisblog' );
		}
		if ( is_singular( 'agenda_evento' ) ) {
			return sprintf( /* translators: %s: título do evento */ __( '%s — Agenda — +blog', 'agenda-maisblog' ), get_the_title( get_queried_object_id() ) );
		}
		if ( is_singular( 'agenda_local' ) ) {
			return sprintf( /* translators: %s: nome do local */ __( '%s — Agenda — +blog', 'agenda-maisblog' ), get_the_title( get_queried_object_id() ) );
		}
		return $titulo;
	}

	public static function enfileirar(): void {
		if ( ! self::e_tela_publica() ) {
			return;
		}
		$arquivo = AGENDA_MAISBLOG_DIR . 'assets/agenda.css';
		wp_enqueue_style( 'agenda-maisblog', AGENDA_MAISBLOG_URL . 'assets/agenda.css', [], file_exists( $arquivo ) ? (string) filemtime( $arquivo ) : AGENDA_MAISBLOG_VERSAO );
	}

	/** Filtros da requisição atual para os templates (cidade vem do caminho). */
	public static function filtros_atuais(): array {
		$cidade = (string) get_query_var( 'agenda_cidade' );
		return self::filtros_da_requisicao( wp_unslash( $_GET ), '' !== $cidade ? $cidade : null ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput
	}
}
