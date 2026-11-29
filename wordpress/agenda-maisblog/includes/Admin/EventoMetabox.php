<?php
namespace MaisBlog\Agenda\Admin;

use MaisBlog\Agenda\EventoDados;
use MaisBlog\Agenda\Log;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Recorrencia;
use MaisBlog\Agenda\Tipos;

defined( 'ABSPATH' ) || exit;

/**
 * Cadastro de eventos no painel pelo curador: metabox, salvamento validado,
 * cancelamento de datas/série e registro das ações.
 */
final class EventoMetabox {

	public const NONCE_ACAO  = 'agenda_salvar_evento';
	public const NONCE_CAMPO = 'agenda_nonce';

	private const SNAPSHOT = '_agenda_estado_log';

	/** Meta: o evento passou por salvar() desde a última alteração de conteúdo. */
	private const VALIDADO = '_agenda_validado';

	public static function iniciar(): void {
		add_action( 'add_meta_boxes_agenda_evento', [ self::class, 'registrar_metabox' ] );
		add_action( 'save_post_agenda_evento', [ self::class, 'ao_salvar_post' ], 10, 2 );
		add_action( 'admin_enqueue_scripts', [ self::class, 'enfileirar' ] );
		add_action( 'admin_post_agenda_cancelar_data', [ self::class, 'tratar_cancelar_data' ] );
		add_action( 'admin_post_agenda_cancelar_serie', [ self::class, 'tratar_cancelar_serie' ] );
		add_filter( 'use_block_editor_for_post_type', [ self::class, 'sem_editor_de_blocos' ], 10, 2 );
		add_filter( 'wp_editor_settings', [ self::class, 'editor_texto_puro' ], 10, 2 );
		add_action( 'transition_post_status', [ self::class, 'guardar_transicao' ], 10, 3 );
		add_filter( 'wp_insert_post_empty_content', [ self::class, 'recusar_escrita_xmlrpc' ], 10, 2 );
		add_filter( 'pre_delete_post', [ self::class, 'recusar_exclusao_xmlrpc' ], 10, 2 );
		add_filter( 'pre_trash_post', [ self::class, 'recusar_exclusao_xmlrpc' ], 10, 2 );
		add_filter( 'post_row_actions', [ self::class, 'sem_edicao_rapida' ], 10, 2 );
		add_filter( 'bulk_actions-edit-agenda_evento', [ self::class, 'sem_edicao_em_massa' ] );
	}

	/* ------------------------------------------------------------------ */
	/* Editor e assets                                                     */
	/* ------------------------------------------------------------------ */

	public static function sem_editor_de_blocos( $usar, $tipo ) {
		return 'agenda_evento' === $tipo ? false : $usar;
	}

	/** Descrição é texto puro: sem TinyMCE, quicktags nem mídia. */
	public static function editor_texto_puro( array $config, string $id ): array {
		$tela = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( 'content' === $id && $tela && 'agenda_evento' === $tela->post_type ) {
			$config['tinymce']       = false;
			$config['quicktags']     = false;
			$config['media_buttons'] = false;
		}
		return $config;
	}

	public static function enfileirar( string $gancho ): void {
		if ( ! in_array( $gancho, [ 'post.php', 'post-new.php' ], true ) ) {
			return;
		}
		$tela = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $tela || 'agenda_evento' !== $tela->post_type ) {
			return;
		}
		wp_enqueue_script( 'agenda-maisblog-admin', AGENDA_MAISBLOG_URL . 'assets/admin.js', [], AGENDA_MAISBLOG_VERSAO, true );
	}

	/* ------------------------------------------------------------------ */
	/* Salvamento                                                          */
	/* ------------------------------------------------------------------ */

	/** Gancho de save_post_agenda_evento: só age com nonce válido e permissão de curador. */
	public static function ao_salvar_post( int $post_id, \WP_Post $post ): void {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( 'agenda_evento' !== $post->post_type || ! in_array( $post->post_status, [ 'draft', 'pending', 'publish', 'future' ], true ) ) {
			return;
		}
		$nonce = isset( $_POST[ self::NONCE_CAMPO ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_CAMPO ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACAO . '_' . $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'agenda_curar' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$dados = isset( $_POST['agenda'] ) && is_array( $_POST['agenda'] ) ? wp_unslash( $_POST['agenda'] ) : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$ator = get_current_user_id();
		if ( ! in_array( $post->post_status, [ 'publish', 'future' ], true ) ) {
			// Rascunho: guarda os campos sem validar tudo, mas nunca um evento pago sem permissão.
			delete_post_meta( $post_id, self::VALIDADO );
			$campos = EventoDados::normalizar( $dados );
			if ( ! $campos['gratuito'] && ! user_can( $ator, 'agenda_patrocinio' ) ) {
				Avisos::adicionar( $ator, $post_id, EventoDados::msg_pago() );
				return;
			}
			EventoDados::gravar( $post_id, $campos );
			return;
		}

		$resultado = self::salvar( $post_id, $dados, $ator );
		if ( is_wp_error( $resultado ) ) {
			self::voltar_para_rascunho( $post_id );
			Avisos::adicionar( $ator, $post_id, $resultado->get_error_message() );
		}
	}

	/**
	 * Valida e grava o evento (núcleo testável).
	 *
	 * Chaves de $dados (já sem slashes): cidade (slug), categoria (slug, opcional), local_id,
	 * gratuito ('1'/'0'; ausente = pago; gratuito limpa preco e link_ingresso), preco, link_ingresso, classificacao, instagram,
	 * site, enviado_por_nome, enviado_por_contato, regra (array do formulário). Título,
	 * descrição e capa vêm do próprio post.
	 *
	 * @return true|\WP_Error
	 */
	public static function salvar( int $post_id, array $dados, int $ator ) {
		$post = get_post( $post_id );
		if ( ! $post || 'agenda_evento' !== $post->post_type ) {
			return new \WP_Error( 'agenda_evento_invalido', __( 'Evento não encontrado.', 'agenda-maisblog' ) );
		}
		$campos = EventoDados::normalizar( $dados );

		$erro = EventoDados::validar( $post_id, $campos, $ator );
		if ( is_wp_error( $erro ) ) {
			delete_post_meta( $post_id, self::VALIDADO );
			self::voltar_para_rascunho( $post_id );
			return $erro;
		}

		try {
			$datas = Recorrencia::gerar( $campos['regra'], wp_timezone() );
			Ocorrencias::sincronizar( $post_id, $datas );
		} catch ( \InvalidArgumentException | \RuntimeException $e ) {
			delete_post_meta( $post_id, self::VALIDADO );
			self::voltar_para_rascunho( $post_id );
			return new \WP_Error( 'agenda_ocorrencias', $e->getMessage() );
		}

		$snapshot = get_post_meta( $post_id, self::SNAPSHOT, true );
		$antes    = is_array( $snapshot ) ? $snapshot : EventoDados::estado( $post_id );

		// Descrição em texto puro.
		$limpo = wp_strip_all_tags( $post->post_content );
		if ( $limpo !== $post->post_content ) {
			self::atualizar_post( [ 'ID' => $post_id, 'post_content' => wp_slash( $limpo ) ] );
		}
		EventoDados::gravar( $post_id, $campos );

		$primeira = ! get_post_meta( $post_id, '_agenda_aprovado_por', true );
		$depois   = EventoDados::estado( $post_id );
		if ( $primeira ) {
			update_post_meta( $post_id, '_agenda_aprovado_por', $ator );
			update_post_meta( $post_id, '_agenda_aprovado_em', current_time( 'mysql' ) );
			Log::registrar(
				$ator,
				'cadastrado_por_curador',
				'evento',
				$post_id,
				[ 'enviado_por' => '' !== $depois['enviado_por_nome'] || '' !== $depois['enviado_por_contato'] ]
			);
		} else {
			$dif = EventoDados::diferencas( $antes, $depois );
			if ( $dif['depois'] ) {
				Log::registrar( $ator, 'editado', 'evento', $post_id, $dif );
			}
		}
		update_post_meta( $post_id, self::SNAPSHOT, $depois );
		update_post_meta( $post_id, self::VALIDADO, $ator );
		return true;
	}

	/** Atualiza o post sem disparar de novo o nosso próprio gancho. */
	private static function atualizar_post( array $args ): void {
		remove_action( 'save_post_agenda_evento', [ self::class, 'ao_salvar_post' ], 10 );
		wp_update_post( $args );
		add_action( 'save_post_agenda_evento', [ self::class, 'ao_salvar_post' ], 10, 2 );
	}

	/** Painel, cron, XML-RPC ou REST: contextos em que a guarda de publicação vale. */
	/** Requisição XML-RPC (constante do núcleo; filtrável para teste). */
	public static function contexto_xmlrpc(): bool {
		return (bool) apply_filters( 'agenda_maisblog_contexto_xmlrpc', defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST );
	}

	/** Em XML-RPC nenhuma escrita da Agenda (wp/mw/blogger/mt .*Post): "conteúdo vazio" faz wp_insert_post devolver 0. */
	public static function recusar_escrita_xmlrpc( $vazio, $postarr ) {
		$tipo = is_array( $postarr ) ? (string) ( $postarr['post_type'] ?? '' ) : '';
		return ( self::contexto_xmlrpc() && Tipos::e_tipo_da_agenda( $tipo ) ) ? true : $vazio;
	}

	/** Em XML-RPC a Agenda também não se apaga nem vai à lixeira. */
	public static function recusar_exclusao_xmlrpc( $anterior, $post ) {
		return ( $post instanceof \WP_Post && self::contexto_xmlrpc() && Tipos::e_tipo_da_agenda( $post->post_type ) ) ? false : $anterior;
	}

	public static function contexto_externo(): bool {
		$externo = is_admin() || wp_doing_cron() || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		return (bool) apply_filters( 'agenda_maisblog_contexto_externo', $externo );
	}

	/** O POST atual é o formulário completo deste evento (nonce válido, curador)? Então save_post valida depois. */
	private static function e_formulario_do_evento( int $post_id ): bool {
		$nonce = isset( $_POST[ self::NONCE_CAMPO ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_CAMPO ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return '' !== $nonce && wp_verify_nonce( $nonce, self::NONCE_ACAO . '_' . $post_id ) && current_user_can( 'agenda_curar' ) && current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Rede de segurança: no painel ou no cron, nenhum evento chega a publish/future sem ter
	 * passado por salvar(). (Programático e WP-CLI ficam de fora de propósito.)
	 */
	public static function guardar_transicao( string $novo, string $antigo, \WP_Post $post ): void {
		$ativos = [ 'publish', 'future' ];
		if ( 'agenda_evento' !== $post->post_type || ! in_array( $novo, $ativos, true ) || in_array( $antigo, $ativos, true ) ) {
			return;
		}
		if ( ! self::contexto_externo() || get_post_meta( $post->ID, self::VALIDADO, true ) || self::e_formulario_do_evento( (int) $post->ID ) ) {
			return;
		}
		self::atualizar_post( [ 'ID' => $post->ID, 'post_status' => 'draft' ] );
		$user = get_current_user_id();
		if ( $user ) {
			Avisos::adicionar( $user, (int) $post->ID, __( 'Este evento precisa ser salvo e validado pelo formulário completo antes de ser publicado.', 'agenda-maisblog' ) );
		}
	}

	public static function sem_edicao_rapida( array $acoes, $post ): array {
		if ( $post instanceof \WP_Post && 'agenda_evento' === $post->post_type ) {
			unset( $acoes['inline hide-if-no-js'] );
		}
		return $acoes;
	}

	public static function sem_edicao_em_massa( array $acoes ): array {
		unset( $acoes['edit'] );
		return $acoes;
	}

	private static function voltar_para_rascunho( int $post_id ): void {
		if ( in_array( get_post_status( $post_id ), [ 'publish', 'future', 'pending' ], true ) ) {
			self::atualizar_post( [ 'ID' => $post_id, 'post_status' => 'draft' ] );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Cancelamento (admin-post.php)                                       */
	/* ------------------------------------------------------------------ */

	/** Confere permissão e nonce; morre se algo falhar. */
	private static function autorizar( string $acao, int $evento_id, int $chave ): void {
		if ( 'agenda_evento' !== get_post_type( $evento_id ) || ! current_user_can( 'agenda_curar' ) || ! current_user_can( 'edit_post', $evento_id ) ) {
			wp_die( esc_html__( 'Você não tem permissão para fazer isso.', 'agenda-maisblog' ), '', [ 'response' => 403 ] );
		}
		$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, $acao . '_' . $chave ) ) {
			wp_die( esc_html__( 'O link expirou. Volte e tente de novo.', 'agenda-maisblog' ), '', [ 'response' => 403 ] );
		}
	}

	private static function voltar_ao_evento( int $evento_id ): void {
		wp_safe_redirect( (string) get_edit_post_link( $evento_id, 'raw' ) );
		exit;
	}

	public static function tratar_cancelar_data(): void {
		$evento_id     = isset( $_REQUEST['evento_id'] ) ? absint( $_REQUEST['evento_id'] ) : 0;
		$ocorrencia_id = isset( $_REQUEST['ocorrencia_id'] ) ? absint( $_REQUEST['ocorrencia_id'] ) : 0;
		self::autorizar( 'agenda_cancelar_data', $evento_id, $ocorrencia_id );

		$alvo = null;
		foreach ( Ocorrencias::do_evento( $evento_id ) as $o ) {
			if ( (int) $o->id === $ocorrencia_id ) {
				$alvo = $o;
			}
		}
		if ( ! $alvo ) {
			wp_die( esc_html__( 'Data não encontrada.', 'agenda-maisblog' ), '', [ 'response' => 404 ] );
		}
		Ocorrencias::cancelar( $ocorrencia_id );
		Log::registrar( get_current_user_id(), 'cancelado_data', 'evento', $evento_id, [ 'ocorrencia_inicio' => $alvo->inicio ] );
		self::voltar_ao_evento( $evento_id );
	}

	public static function tratar_cancelar_serie(): void {
		$evento_id = isset( $_REQUEST['evento_id'] ) ? absint( $_REQUEST['evento_id'] ) : 0;
		self::autorizar( 'agenda_cancelar_serie', $evento_id, $evento_id );

		Ocorrencias::cancelar_serie( $evento_id );
		Log::registrar( get_current_user_id(), 'cancelado_serie', 'evento', $evento_id, [ 'titulo' => get_the_title( $evento_id ) ] );
		self::voltar_ao_evento( $evento_id );
	}

	/* ------------------------------------------------------------------ */
	/* Metabox                                                             */
	/* ------------------------------------------------------------------ */

	public static function registrar_metabox(): void {
		add_meta_box( 'agenda_evento_dados', __( 'Dados do evento', 'agenda-maisblog' ), [ self::class, 'renderizar' ], 'agenda_evento', 'normal', 'high' );
	}

	public static function renderizar( \WP_Post $post ): void {
		EventoMetaboxVista::renderizar( $post );
	}
}
