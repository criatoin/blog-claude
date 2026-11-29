<?php
namespace MaisBlog\Agenda\Admin;

use MaisBlog\Agenda\Locais;

defined( 'ABSPATH' ) || exit;

/**
 * Cadastro de locais no painel: metabox de endereço, salvamento validado e mesclagem.
 */
final class LocalMetabox {

	public const NONCE_ACAO  = 'agenda_salvar_local';
	public const NONCE_CAMPO = 'agenda_local_nonce';

	private const META_TEXTO = [
		'rua'         => '_agenda_rua',
		'numero'      => '_agenda_numero',
		'complemento' => '_agenda_complemento',
		'bairro'      => '_agenda_bairro',
	];

	public static function iniciar(): void {
		add_action( 'add_meta_boxes_agenda_local', [ self::class, 'registrar_metabox' ] );
		add_action( 'save_post_agenda_local', [ self::class, 'ao_salvar_post' ], 10, 2 );
		add_action( 'admin_notices', [ self::class, 'mostrar_aviso' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'enfileirar' ] );
		add_action( 'admin_post_agenda_mesclar_local', [ self::class, 'tratar_mesclar' ] );
		add_filter( 'use_block_editor_for_post_type', [ self::class, 'sem_editor_de_blocos' ], 10, 2 );
	}

	public static function sem_editor_de_blocos( $usar, $tipo ) {
		return 'agenda_local' === $tipo ? false : $usar;
	}

	public static function enfileirar( string $gancho ): void {
		if ( ! in_array( $gancho, [ 'post.php', 'post-new.php' ], true ) ) {
			return;
		}
		$tela = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $tela || 'agenda_local' !== $tela->post_type ) {
			return;
		}
		wp_enqueue_script( 'agenda-maisblog-admin', AGENDA_MAISBLOG_URL . 'assets/admin.js', [], AGENDA_MAISBLOG_VERSAO, true );
	}

	public static function registrar_metabox(): void {
		add_meta_box( 'agenda_local_dados', __( 'Endereço do local', 'agenda-maisblog' ), [ self::class, 'renderizar' ], 'agenda_local', 'normal', 'high' );
	}

	public static function renderizar( \WP_Post $post ): void {
		LocalMetaboxVista::renderizar( $post );
	}

	/* ------------------------------------------------------------------ */
	/* Salvamento                                                          */
	/* ------------------------------------------------------------------ */

	/** Gancho de save_post_agenda_local: só age com nonce válido e permissão de curador. */
	public static function ao_salvar_post( int $post_id, \WP_Post $post ): void {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$nonce = isset( $_POST[ self::NONCE_CAMPO ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_CAMPO ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACAO . '_' . $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'agenda_curar' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$dados = isset( $_POST['agenda_local'] ) && is_array( $_POST['agenda_local'] ) ? wp_unslash( $_POST['agenda_local'] ) : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$ator  = get_current_user_id();

		foreach ( self::META_TEXTO as $chave => $meta ) {
			$valor = isset( $dados[ $chave ] ) && is_scalar( $dados[ $chave ] ) ? sanitize_text_field( (string) $dados[ $chave ] ) : '';
			update_post_meta( $post_id, $meta, $valor );
		}

		$cep_bruto = isset( $dados['cep'] ) && is_scalar( $dados['cep'] ) ? (string) $dados['cep'] : '';
		$cep       = preg_replace( '/\D+/', '', $cep_bruto );
		if ( '' !== $cep_bruto && 8 !== strlen( (string) $cep ) ) {
			$cep = '';
			self::avisar( $ator, $post_id, __( 'CEP inválido: informe os 8 dígitos. O CEP não foi salvo.', 'agenda-maisblog' ) );
		}
		update_post_meta( $post_id, '_agenda_cep', (string) $cep );

		$slug = isset( $dados['cidade'] ) && is_string( $dados['cidade'] ) ? sanitize_title( $dados['cidade'] ) : '';
		if ( '' !== $slug && get_term_by( 'slug', $slug, 'agenda_cidade' ) ) {
			wp_set_object_terms( $post_id, [ $slug ], 'agenda_cidade' );
			return;
		}
		// Sem cidade válida o local não pode ficar ativo.
		if ( in_array( $post->post_status, [ 'publish', 'pending', 'future' ], true ) ) {
			remove_action( 'save_post_agenda_local', [ self::class, 'ao_salvar_post' ], 10 );
			wp_update_post( [ 'ID' => $post_id, 'post_status' => 'draft' ] );
			add_action( 'save_post_agenda_local', [ self::class, 'ao_salvar_post' ], 10, 2 );
		}
		self::avisar( $ator, $post_id, __( 'Escolha exatamente uma cidade. O local foi mantido como rascunho.', 'agenda-maisblog' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Avisos                                                              */
	/* ------------------------------------------------------------------ */

	private static function chave_aviso( int $user_id, int $post_id ): string {
		return 'agenda_local_aviso_' . $user_id . '_' . $post_id;
	}

	private static function avisar( int $user_id, int $post_id, string $msg, string $tipo = 'error' ): void {
		$chave   = self::chave_aviso( $user_id, $post_id );
		$avisos  = get_transient( $chave );
		$avisos  = is_array( $avisos ) ? $avisos : [];
		$avisos[] = [ $tipo, $msg ];
		set_transient( $chave, $avisos, 5 * MINUTE_IN_SECONDS );
	}

	public static function mostrar_aviso(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $post_id || 'agenda_local' !== get_post_type( $post_id ) ) {
			return;
		}
		$chave  = self::chave_aviso( get_current_user_id(), $post_id );
		$avisos = get_transient( $chave );
		if ( ! is_array( $avisos ) ) {
			return;
		}
		delete_transient( $chave );
		foreach ( $avisos as $aviso ) {
			printf( '<div class="notice notice-%s"><p>%s</p></div>', 'success' === $aviso[0] ? 'success' : 'error', esc_html( (string) $aviso[1] ) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Mesclagem (admin-post.php)                                          */
	/* ------------------------------------------------------------------ */

	public static function tratar_mesclar(): void {
		$de   = isset( $_REQUEST['de'] ) ? absint( $_REQUEST['de'] ) : 0;
		$para = isset( $_REQUEST['para'] ) ? absint( $_REQUEST['para'] ) : 0;
		if ( 'agenda_local' !== get_post_type( $de ) || ! current_user_can( 'agenda_curar' ) || ! current_user_can( 'edit_post', $de ) ) {
			wp_die( esc_html__( 'Você não tem permissão para fazer isso.', 'agenda-maisblog' ), '', [ 'response' => 403 ] );
		}
		$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'agenda_mesclar_local_' . $de ) ) {
			wp_die( esc_html__( 'O link expirou. Volte e tente de novo.', 'agenda-maisblog' ), '', [ 'response' => 403 ] );
		}
		$ator = get_current_user_id();
		if ( $para && ( 'agenda_local' !== get_post_type( $para ) || ! current_user_can( 'edit_post', $para ) ) ) {
			wp_die( esc_html__( 'Você não tem permissão para fazer isso.', 'agenda-maisblog' ), '', [ 'response' => 403 ] );
		}

		$resultado = Locais::mesclar( $de, $para, $ator );
		if ( is_wp_error( $resultado ) ) {
			self::avisar( $ator, $de, $resultado->get_error_message() );
			$volta = $de;
		} else {
			self::avisar( $ator, $para, sprintf( /* translators: %s: nome do local de origem */ __( 'O local "%s" foi mesclado neste e desativado.', 'agenda-maisblog' ), get_the_title( $de ) ), 'success' );
			$volta = $para;
		}
		wp_safe_redirect( (string) get_edit_post_link( $volta, 'raw' ) );
		exit;
	}
}
