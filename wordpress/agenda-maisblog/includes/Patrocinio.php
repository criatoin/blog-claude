<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

/**
 * Evento com pedido ou nível de patrocínio: invisível e intocável para todo curador que
 * não seja o dono (usuário com agenda_patrocinio concedida AO USUÁRIO, nunca ao papel).
 *
 * Autoridade da permissão: restrito() (lê a fonte, nunca a derivada). A meta
 * _agenda_restrito é só uma derivada para filtrar listas por SQL.
 */
final class Patrocinio {

	public const META_RESTRITO = '_agenda_restrito';

	/** Metas que mudam a decisão de restrição. */
	private const CHAVES_FONTE = [ '_agenda_pediu_patrocinio', '_agenda_nivel_patrocinio', EventoDados::META_EDICAO ];

	/** Caps de meta que a restrição bloqueia (meta-caps do núcleo e os nomes do tipo). */
	private const CAPS_BLOQUEADAS = [
		'edit_post',
		'read_post',
		'delete_post',
		'publish_post',
		'edit_agenda_item',
		'read_agenda_item',
		'delete_agenda_item',
	];

	public static function iniciar(): void {
		add_filter( 'map_meta_cap', [ self::class, 'mapear' ], 10, 4 );
		add_action( 'pre_get_posts', [ self::class, 'filtrar_lista_do_painel' ] );
		add_action( 'load-post.php', [ self::class, 'bloquear_edicao_direta' ] );
		add_filter( 'wp_count_posts', [ self::class, 'filtrar_contagem' ], 10, 2 );
		foreach ( [ 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ] as $gancho ) {
			add_action( $gancho, [ self::class, 'meta_mudou' ], 10, 3 );
		}
	}

	/**
	 * O evento pediu ou tem patrocínio (inclusive em edição pendente)?
	 * Ponto único da decisão B3: mudar a regra do que é restrito é mexer só aqui.
	 */
	public static function restrito( int $evento_id ): bool {
		if ( get_post_meta( $evento_id, '_agenda_pediu_patrocinio', true ) ) {
			return true;
		}
		$nivel = (string) get_post_meta( $evento_id, '_agenda_nivel_patrocinio', true );
		if ( '' !== $nivel && 'nenhum' !== $nivel ) {
			return true;
		}
		$edicao = get_post_meta( $evento_id, EventoDados::META_EDICAO, true );
		return is_array( $edicao ) && ! empty( $edicao['pediu_patrocinio'] );
	}

	/** Grava a derivada _agenda_restrito (1 ou vazio). */
	public static function atualizar_restrito( int $evento_id ): void {
		if ( 'agenda_evento' !== get_post_type( $evento_id ) ) {
			return;
		}
		update_post_meta( $evento_id, self::META_RESTRITO, self::restrito( $evento_id ) );
	}

	/** Ganchos de added/updated/deleted_post_meta: só as chaves-fonte; _agenda_restrito não reentra. */
	public static function meta_mudou( $a, $objeto_id, $chave ): void {
		if ( ! in_array( $chave, self::CHAVES_FONTE, true ) ) {
			return;
		}
		self::atualizar_restrito( (int) $objeto_id );
	}

	/** Só a cap do próprio usuário conta; cap herdada de papel não faz dono. */
	public static function e_dono( int $user_id ): bool {
		$usuario = $user_id > 0 ? get_userdata( $user_id ) : false;
		return $usuario && ! empty( $usuario->caps['agenda_patrocinio'] );
	}

	public static function pode_ver( int $user_id, int $evento_id ): bool {
		return ! self::restrito( $evento_id ) || self::e_dono( $user_id );
	}

	/** map_meta_cap: restrito + não dono => do_not_allow. */
	public static function mapear( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, self::CAPS_BLOQUEADAS, true ) || empty( $args[0] ) ) {
			return $caps;
		}
		$id = is_object( $args[0] ) ? (int) ( $args[0]->ID ?? 0 ) : (int) $args[0];
		if ( $id <= 0 || 'agenda_evento' !== get_post_type( $id ) || ! self::restrito( $id ) || self::e_dono( (int) $user_id ) ) {
			return $caps;
		}
		// Ler o que já está no ar segue a visibilidade normal (spec 9); só o que ninguém pode ver fica bloqueado.
		if ( in_array( $cap, [ 'read_post', 'read_agenda_item' ], true ) && 'publish' === get_post_status( $id ) ) {
			return $caps;
		}
		return [ 'do_not_allow' ];
	}

	/** Cláusula de meta_query: derivada ausente, vazia ou '0'. */
	public static function meta_query_nao_restrito(): array {
		return [
			'relation' => 'OR',
			[ 'key' => self::META_RESTRITO, 'compare' => 'NOT EXISTS' ],
			[ 'key' => self::META_RESTRITO, 'value' => [ '', '0' ], 'compare' => 'IN' ],
		];
	}

	/** Lista do painel (consulta principal, incluindo busca) esconde os restritos do não dono. */
	public static function filtrar_lista_do_painel( \WP_Query $q ): void {
		if ( ! is_admin() || ! $q->is_main_query() || self::e_dono( get_current_user_id() ) ) {
			return;
		}
		$tipo = $q->get( 'post_type' );
		if ( 'agenda_evento' !== $tipo && ! ( is_array( $tipo ) && in_array( 'agenda_evento', $tipo, true ) ) ) {
			return;
		}
		$existente = $q->get( 'meta_query' );
		$nova      = [ 'relation' => 'AND', self::meta_query_nao_restrito() ];
		if ( is_array( $existente ) && $existente ) {
			$nova[] = $existente;
		}
		$q->set( 'meta_query', $nova );
	}

	/** Contagens do painel (Todos/Pendentes...) sem os restritos, para o não dono. */
	public static function filtrar_contagem( $contagem, $tipo ) {
		if ( 'agenda_evento' !== $tipo || ! is_admin() || self::e_dono( get_current_user_id() ) ) {
			return $contagem;
		}
		global $wpdb;
		$linhas = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.post_status, COUNT(*) AS n FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				WHERE p.post_type = 'agenda_evento' AND ( m.meta_id IS NULL OR m.meta_value IN ( '', '0' ) )
				GROUP BY p.post_status",
				self::META_RESTRITO
			)
		);
		$novo = new \stdClass();
		foreach ( get_post_stati() as $status ) {
			$novo->$status = 0;
		}
		foreach ( $linhas as $l ) {
			$novo->{$l->post_status} = (int) $l->n;
		}
		return $novo;
	}

	/**
	 * post.php?post=ID (e o envio do formulário): restrito responde como item inexistente,
	 * com o texto e o código HTTP que o próprio post.php do núcleo (WP 7.1) dá a cada ação.
	 * Nas ações que têm nonce, sem nonce válido deixa o núcleo morrer com o aviso de link
	 * (que é o que ele faz para um ID inexistente).
	 */
	public static function bloquear_edicao_direta(): void {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : ( isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( $id <= 0 || 'agenda_evento' !== get_post_type( $id ) || self::pode_ver( get_current_user_id(), $id ) ) {
			return;
		}
		$acao = isset( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		// Mensagens do núcleo (domínio padrão, de propósito: têm de ser idênticas às dele).
		$com_nonce = [
			'trash'    => [ 'trash-post_', __( 'The item you are trying to move to the Trash no longer exists.' ), 410 ], // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
			'untrash'  => [ 'untrash-post_', __( 'The item you are trying to restore from the Trash no longer exists.' ), 410 ], // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
			'delete'   => [ 'delete-post_', __( 'This item has already been deleted.' ), 410 ], // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
			'editpost' => [ 'update-post_', __( 'You attempted to edit an item that does not exist. Perhaps it was deleted?' ), 404 ], // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
		];
		if ( isset( $com_nonce[ $acao ] ) ) {
			[ $prefixo, $mensagem, $codigo ] = $com_nonce[ $acao ];
			$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			if ( ! wp_verify_nonce( $nonce, $prefixo . $id ) ) {
				return;
			}
			wp_die( $mensagem, $codigo ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		wp_die( __( 'You attempted to edit an item that does not exist. Perhaps it was deleted?' ), 404 ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
	}
}
