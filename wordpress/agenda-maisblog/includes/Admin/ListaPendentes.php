<?php
namespace MaisBlog\Agenda\Admin;

use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Curadoria;
use MaisBlog\Agenda\EventoDados;
use MaisBlog\Agenda\Guarda;
use MaisBlog\Agenda\Patrocinio;

defined( 'ABSPATH' ) || exit;

/**
 * A fila de pendentes é a lista NATIVA de eventos do painel (visão "Pendentes"): colunas, ordem por envio,
 * ações de linha "Aprovar"/"Rejeitar" e os dois handlers de admin-post. Nada aqui decide sozinho: toda decisão
 * passa por Curadoria (trava, versão, restrição). O destino do redirecionamento é sempre fixo (nunca vem da requisição).
 */
final class ListaPendentes {

	private const PAI   = 'edit.php?post_type=agenda_evento';
	private const TELA  = 'agenda-rejeitar';
	private const CLAUS = 'agenda_enviado_em';

	public static function iniciar(): void {
		add_action( 'admin_menu', [ self::class, 'registrar_menu' ] );
		add_action( 'admin_head', [ self::class, 'esconder_tela_rejeitar' ] );
		add_filter( 'post_row_actions', [ self::class, 'acoes_da_linha' ], 20, 2 );
		add_filter( 'manage_agenda_evento_posts_columns', [ self::class, 'colunas' ] );
		add_action( 'manage_agenda_evento_posts_custom_column', [ self::class, 'coluna' ], 10, 2 );
		add_action( 'pre_get_posts', [ self::class, 'ordenar_pendentes' ], 20 );
		add_action( 'admin_post_agenda_aprovar', [ self::class, 'tratar_aprovar' ] );
		add_action( 'admin_post_agenda_rejeitar', [ self::class, 'tratar_rejeitar' ] );
	}

	/* ------------------------------------------------------------------ */
	/* Menu                                                                */
	/* ------------------------------------------------------------------ */

	/** "Pendentes (n)" (a contagem já exclui o que o usuário não pode ver) e a tela de rejeitar (fora do menu). */
	public static function registrar_menu(): void {
		$contagem = wp_count_posts( 'agenda_evento' );
		$n        = (int) ( $contagem->pending ?? 0 );
		$rotulo   = $n > 0 ? sprintf( 'Pendentes <span class="awaiting-mod">%d</span>', $n ) : 'Pendentes';
		add_submenu_page( self::PAI, __( 'Pendentes', 'agenda-maisblog' ), $rotulo, 'agenda_curar', self::PAI . '&post_status=pending' );
		add_submenu_page( self::PAI, __( 'Rejeitar evento', 'agenda-maisblog' ), __( 'Rejeitar evento', 'agenda-maisblog' ), 'agenda_curar', self::TELA, [ self::class, 'tela_rejeitar' ] );
	}

	/** Tira a tela de rejeitar do menu SÓ depois da checagem de acesso (que já passou): a URL continua valendo. */
	public static function esconder_tela_rejeitar(): void {
		remove_submenu_page( self::PAI, self::TELA );
	}

	public static function tela_rejeitar(): void {
		$id = isset( $_GET['evento'] ) ? absint( $_GET['evento'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo RejeitarVista::render( $id, get_current_user_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/* ------------------------------------------------------------------ */
	/* Colunas e ordem                                                     */
	/* ------------------------------------------------------------------ */

	public static function colunas( $colunas ): array {
		$colunas = is_array( $colunas ) ? $colunas : [];
		$novas   = [];
		foreach ( $colunas as $chave => $rotulo ) {
			$novas[ $chave ] = 'taxonomy-agenda_cidade' === $chave ? __( 'Cidade', 'agenda-maisblog' ) : $rotulo; // a coluna nativa da cidade já existe
			if ( 'title' === $chave ) {
				$novas['agenda_organizador'] = __( 'Organizador', 'agenda-maisblog' );
				$novas['agenda_enviado_em']  = __( 'Enviado em', 'agenda-maisblog' );
			}
		}
		return $novas;
	}

	public static function coluna( $coluna, $id ): void {
		$id = (int) $id;
		if ( ! in_array( $coluna, [ 'agenda_organizador', 'agenda_enviado_em' ], true ) ) {
			return;
		}
		$usuario = get_current_user_id();
		if ( ! current_user_can( 'agenda_curar' ) || ! Patrocinio::pode_ver( $usuario, $id ) ) {
			return;
		}
		$organizador = 'organizador' === Guarda::origem( $id );
		if ( 'agenda_organizador' === $coluna ) {
			$autor = $organizador ? get_userdata( (int) get_post_field( 'post_author', $id ) ) : false;
			$nome  = $autor ? ( trim( $autor->first_name . ' ' . $autor->last_name ) ?: (string) $autor->display_name ) : '';
			echo '' !== $nome ? esc_html( $nome ) : '&mdash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		$data = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', (string) get_post_meta( $id, '_agenda_enviado_em', true ), wp_timezone() );
		echo $data ? esc_html( $data->format( 'd/m/Y H:i' ) ) : '&mdash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Na visão "Pendentes" (sem ordem escolhida): mais antigo primeiro, pelo envio, desempate pela data do post.
	 * A cláusula é OR (existe / não existe): evento sem a meta (ex.: criado por curador) continua aparecendo.
	 */
	public static function ordenar_pendentes( \WP_Query $q ): void {
		if ( ! is_admin() || ! $q->is_main_query() || 'agenda_evento' !== $q->get( 'post_type' ) || 'pending' !== $q->get( 'post_status' ) ) {
			return;
		}
		if ( '' !== $q->get( 'orderby' ) && [] !== $q->get( 'orderby' ) ) {
			return; // o curador escolheu uma ordem
		}
		$existente = $q->get( 'meta_query' );
		$nova      = [ 'relation' => 'AND' ];
		if ( is_array( $existente ) && $existente ) {
			$nova[] = $existente;
		}
		$nova[] = [
			'relation'          => 'OR',
			self::CLAUS         => [ 'key' => '_agenda_enviado_em', 'compare' => 'EXISTS' ],
			self::CLAUS . '_sem' => [ 'key' => '_agenda_enviado_em', 'compare' => 'NOT EXISTS' ],
		];
		$q->set( 'meta_query', $nova ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$q->set( 'orderby', [ self::CLAUS => 'ASC', 'date' => 'ASC' ] );
	}

	/* ------------------------------------------------------------------ */
	/* Ações de linha                                                      */
	/* ------------------------------------------------------------------ */

	public static function url_aprovar( int $id, bool $liberar = false ): string {
		$args = [
			'action'   => 'agenda_aprovar',
			'evento'   => $id,
			'versao'   => EventoDados::versao( $id ),
			'_wpnonce' => wp_create_nonce( 'agenda_aprovar_' . $id ),
		];
		if ( $liberar ) {
			$args['liberar'] = 1;
		}
		return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}

	public static function url_rejeitar( int $id ): string {
		return admin_url( self::PAI . '&page=' . self::TELA . '&evento=' . $id );
	}

	/** Só em evento pendente, para curador que pode ver o evento (restrito some para quem não é o dono). */
	public static function acoes_da_linha( $acoes, $post ): array {
		$acoes = is_array( $acoes ) ? $acoes : [];
		if ( ! $post instanceof \WP_Post || 'agenda_evento' !== $post->post_type || 'pending' !== $post->post_status ) {
			return $acoes;
		}
		$id = (int) $post->ID;
		if ( ! current_user_can( 'agenda_curar' ) || ! Patrocinio::pode_ver( get_current_user_id(), $id ) ) {
			return $acoes;
		}
		$link = static function ( string $url, string $texto, string $classe ) use ( $post ): string {
			/* translators: 1: ação, 2: título do evento */
			$rotulo = sprintf( __( '%1$s "%2$s"', 'agenda-maisblog' ), $texto, $post->post_title );
			return sprintf( '<a href="%s" class="%s" aria-label="%s">%s</a>', esc_url( $url ), esc_attr( $classe ), esc_attr( $rotulo ), esc_html( $texto ) );
		};
		$acoes['agenda_aprovar'] = $link( self::url_aprovar( $id ), __( 'Aprovar', 'agenda-maisblog' ), 'agenda-aprovar' );
		if ( Patrocinio::e_dono( get_current_user_id() ) && get_post_meta( $id, '_agenda_pediu_patrocinio', true ) ) {
			$acoes['agenda_liberar'] = $link( self::url_aprovar( $id, true ), __( 'Aprovar e liberar', 'agenda-maisblog' ), 'agenda-aprovar' );
		}
		$acoes['agenda_rejeitar'] = $link( self::url_rejeitar( $id ), __( 'Rejeitar', 'agenda-maisblog' ), 'agenda-rejeitar' );
		return $acoes;
	}

	/* ------------------------------------------------------------------ */
	/* Handlers (admin-post.php)                                           */
	/* ------------------------------------------------------------------ */

	/** Nonce POR AÇÃO E POR EVENTO e capability, antes de qualquer mudança; morre se algo falhar. */
	private static function autorizar( string $acao, int $id, string $nonce ): void {
		if ( $id <= 0 || '' === $nonce || ! wp_verify_nonce( $nonce, $acao . '_' . $id ) ) {
			wp_die( esc_html__( 'O link expirou. Volte e tente de novo.', 'agenda-maisblog' ), '', [ 'response' => 403 ] );
		}
		if ( ! current_user_can( 'agenda_curar' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para fazer isso.', 'agenda-maisblog' ), '', [ 'response' => 403 ] );
		}
	}

	private static function voltar( string $url ): void {
		wp_safe_redirect( $url ); // destino montado aqui, nunca vindo da requisição
		exit;
	}

	public static function tratar_aprovar(): void {
		$id     = isset( $_GET['evento'] ) ? absint( $_GET['evento'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce  = isset( $_GET['_wpnonce'] ) && is_string( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		self::autorizar( 'agenda_aprovar', $id, $nonce );
		$versao  = isset( $_GET['versao'] ) && is_string( $_GET['versao'] ) ? sanitize_text_field( wp_unslash( $_GET['versao'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$liberar = isset( $_GET['liberar'] ) && '1' === $_GET['liberar']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ator    = get_current_user_id();

		$r = Curadoria::aprovar( $id, $ator, $versao, [ 'liberar' => $liberar ] );
		if ( is_wp_error( $r ) ) {
			Avisos::adicionar( $ator, 0, $r->get_error_message(), 'error' );
		} else {
			Avisos::adicionar( $ator, 0, __( 'Evento aprovado e publicado. O organizador foi avisado por e-mail.', 'agenda-maisblog' ), 'success' );
		}
		self::voltar( Links::pendentes() );
	}

	public static function tratar_rejeitar(): void {
		$id     = isset( $_POST['evento'] ) ? absint( $_POST['evento'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$nonce  = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::autorizar( 'agenda_rejeitar', $id, $nonce );
		$versao = isset( $_POST['versao'] ) && is_string( $_POST['versao'] ) ? sanitize_text_field( wp_unslash( $_POST['versao'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$motivo = isset( $_POST['motivo'] ) && is_string( $_POST['motivo'] ) ? wp_unslash( $_POST['motivo'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$ator   = get_current_user_id();

		$r = Curadoria::rejeitar( $id, $ator, $versao, $motivo );
		if ( is_wp_error( $r ) ) {
			Avisos::adicionar( $ator, 0, $r->get_error_message(), 'error' );
			// Sem motivo: volta para a própria tela (o evento já passou por pode_ver, nada vaza); o resto volta à lista.
			self::voltar( 'agenda_motivo' === $r->get_error_code() ? self::url_rejeitar( $id ) : Links::pendentes() );
		}
		Avisos::adicionar( $ator, 0, __( 'Evento rejeitado. O organizador recebeu o motivo por e-mail.', 'agenda-maisblog' ), 'success' );
		self::voltar( Links::pendentes() );
	}
}
