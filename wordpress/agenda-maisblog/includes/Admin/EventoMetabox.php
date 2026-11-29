<?php
namespace MaisBlog\Agenda\Admin;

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

	private const META_TEXTO = [
		'preco'               => '_agenda_preco',
		'link_ingresso'       => '_agenda_link_ingresso',
		'classificacao'       => '_agenda_classificacao',
		'instagram'           => '_agenda_instagram',
		'site'                => '_agenda_site',
		'enviado_por_nome'    => '_agenda_enviado_por_nome',
		'enviado_por_contato' => '_agenda_enviado_por_contato',
	];

	public static function iniciar(): void {
		add_action( 'add_meta_boxes_agenda_evento', [ self::class, 'registrar_metabox' ] );
		add_action( 'save_post_agenda_evento', [ self::class, 'ao_salvar_post' ], 10, 2 );
		add_action( 'admin_notices', [ self::class, 'mostrar_aviso' ] );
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
			$campos = self::normalizar( $dados );
			if ( ! $campos['gratuito'] && ! user_can( $ator, 'agenda_patrocinio' ) ) {
				set_transient( self::chave_aviso( $ator, $post_id ), self::msg_pago(), 5 * MINUTE_IN_SECONDS );
				return;
			}
			self::gravar_campos( $post_id, $campos );
			return;
		}

		$resultado = self::salvar( $post_id, $dados, $ator );
		if ( is_wp_error( $resultado ) ) {
			self::voltar_para_rascunho( $post_id );
			set_transient( self::chave_aviso( $ator, $post_id ), $resultado->get_error_message(), 5 * MINUTE_IN_SECONDS );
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
		$campos = self::normalizar( $dados );

		$erro = self::validar( $post_id, $campos, $ator );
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
		$antes    = is_array( $snapshot ) ? $snapshot : self::estado( $post_id );

		// Descrição em texto puro.
		$limpo = wp_strip_all_tags( $post->post_content );
		if ( $limpo !== $post->post_content ) {
			self::atualizar_post( [ 'ID' => $post_id, 'post_content' => wp_slash( $limpo ) ] );
		}
		self::gravar_campos( $post_id, $campos );

		$primeira = ! get_post_meta( $post_id, '_agenda_aprovado_por', true );
		$depois   = self::estado( $post_id );
		if ( $primeira ) {
			update_post_meta( $post_id, '_agenda_aprovado_por', $ator );
			update_post_meta( $post_id, '_agenda_aprovado_em', current_time( 'mysql' ) );
			Log::registrar(
				$ator,
				'cadastrado_por_curador',
				'evento',
				$post_id,
				[
					'enviado_por_nome'    => $depois['enviado_por_nome'],
					'enviado_por_contato' => $depois['enviado_por_contato'],
				]
			);
		} else {
			$antes_dif  = [];
			$depois_dif = [];
			foreach ( $depois as $campo => $valor ) {
				if ( self::canonico( $antes[ $campo ] ?? null ) !== self::canonico( $valor ) ) {
					$antes_dif[ $campo ]  = $antes[ $campo ] ?? null;
					$depois_dif[ $campo ] = $valor;
				}
			}
			if ( $depois_dif ) {
				Log::registrar( $ator, 'editado', 'evento', $post_id, [ 'antes' => $antes_dif, 'depois' => $depois_dif ] );
			}
		}
		update_post_meta( $post_id, self::SNAPSHOT, $depois );
		update_post_meta( $post_id, self::VALIDADO, $ator );
		return true;
	}

	/** Converte o payload em valores tipados (regra com ints). */
	private static function normalizar( array $dados ): array {
		$campos = [
			'cidade'    => $dados['cidade'] ?? '',
			'categoria' => isset( $dados['categoria'] ) && is_string( $dados['categoria'] ) ? sanitize_title( $dados['categoria'] ) : '',
			'local_id'  => absint( $dados['local_id'] ?? 0 ),
			'gratuito'  => isset( $dados['gratuito'] ) && filter_var( $dados['gratuito'], FILTER_VALIDATE_BOOLEAN ),
			'regra'     => EventoRegraCampos::normalizar( is_array( $dados['regra'] ?? null ) ? $dados['regra'] : [] ),
		];
		foreach ( array_keys( self::META_TEXTO ) as $chave ) {
			$campos[ $chave ] = isset( $dados[ $chave ] ) && is_scalar( $dados[ $chave ] ) ? (string) $dados[ $chave ] : '';
		}
		if ( $campos['gratuito'] ) {
			$campos['preco']         = '';
			$campos['link_ingresso'] = '';
		}
		return $campos;
	}

	private static function msg_pago(): string {
		return __( 'Evento pago só pode ser cadastrado em nome de terceiros pelo Danillo.', 'agenda-maisblog' );
	}

	private static function validar( int $post_id, array $campos, int $ator ) {
		if ( ! $campos['gratuito'] && ! user_can( $ator, 'agenda_patrocinio' ) ) {
			return new \WP_Error( 'agenda_pago_sem_permissao', self::msg_pago() );
		}
		$cidade = $campos['cidade'];
		if ( ! is_string( $cidade ) || '' === $cidade || ! get_term_by( 'slug', $cidade, 'agenda_cidade' ) ) {
			return new \WP_Error( 'agenda_sem_cidade', __( 'Escolha exatamente uma cidade.', 'agenda-maisblog' ) );
		}
		$local = $campos['local_id'] ? get_post( $campos['local_id'] ) : null;
		if ( ! $local || 'agenda_local' !== $local->post_type || 'publish' !== $local->post_status ) {
			return new \WP_Error( 'agenda_sem_local', __( 'Escolha um local cadastrado.', 'agenda-maisblog' ) );
		}
		$capa = (int) get_post_thumbnail_id( $post_id );
		if ( ! $capa || ! str_starts_with( (string) get_post_mime_type( $capa ), 'image/' ) ) {
			return new \WP_Error( 'agenda_sem_capa', __( 'Defina a imagem de capa do evento.', 'agenda-maisblog' ) );
		}
		$msg = Recorrencia::validar( $campos['regra'], wp_timezone() );
		if ( null !== $msg ) {
			return new \WP_Error( 'agenda_regra_invalida', $msg );
		}
		return true;
	}

	/** Grava os campos (update_post_meta aplica os sanitizadores registrados). */
	private static function gravar_campos( int $post_id, array $campos ): void {
		update_post_meta( $post_id, '_agenda_local_id', $campos['local_id'] );
		update_post_meta( $post_id, '_agenda_gratuito', $campos['gratuito'] );
		update_post_meta( $post_id, '_agenda_regra', $campos['regra'] );
		foreach ( self::META_TEXTO as $chave => $meta ) {
			update_post_meta( $post_id, $meta, $campos[ $chave ] );
		}
		if ( is_string( $campos['cidade'] ) && get_term_by( 'slug', $campos['cidade'], 'agenda_cidade' ) ) {
			wp_set_object_terms( $post_id, [ $campos['cidade'] ], 'agenda_cidade' );
		}
		if ( '' !== $campos['categoria'] && get_term_by( 'slug', $campos['categoria'], 'agenda_categoria' ) ) {
			wp_set_object_terms( $post_id, [ $campos['categoria'] ], 'agenda_categoria' );
		}
	}

	/** Campos comparados no log de edição. */
	private static function estado( int $post_id ): array {
		$post = get_post( $post_id );
		$meta = static fn( string $k ) => get_post_meta( $post_id, $k, true );
		$slug = static function ( string $tax ) use ( $post_id ): string {
			$s = wp_get_object_terms( $post_id, $tax, [ 'fields' => 'slugs' ] );
			return is_array( $s ) && $s ? (string) $s[0] : '';
		};
		$regra = $meta( '_agenda_regra' );
		$estado = [
			'titulo'    => $post->post_title,
			'descricao' => $post->post_content,
			'cidade'    => $slug( 'agenda_cidade' ),
			'categoria' => $slug( 'agenda_categoria' ),
			'local_id'  => (int) $meta( '_agenda_local_id' ),
			'gratuito'  => (bool) $meta( '_agenda_gratuito' ),
			'regra'     => is_array( $regra ) ? $regra : [],
		];
		foreach ( self::META_TEXTO as $chave => $m ) {
			$estado[ $chave ] = (string) $meta( $m );
		}
		return $estado;
	}

	/** Forma comparável: arrays com chaves ordenadas, tudo em JSON. */
	private static function canonico( $v ): string {
		$ordenar = static function ( $x ) use ( &$ordenar ) {
			if ( is_array( $x ) ) {
				$x = array_map( $ordenar, $x );
				if ( array_keys( $x ) !== range( 0, count( $x ) - 1 ) ) {
					ksort( $x );
				}
			}
			return $x;
		};
		return (string) wp_json_encode( $ordenar( $v ) );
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
			set_transient( self::chave_aviso( $user, (int) $post->ID ), __( 'Este evento precisa ser salvo e validado pelo formulário completo antes de ser publicado.', 'agenda-maisblog' ), 5 * MINUTE_IN_SECONDS );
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
	/* Aviso de erro                                                       */
	/* ------------------------------------------------------------------ */

	private static function chave_aviso( int $user_id, int $post_id ): string {
		return 'agenda_erro_' . $user_id . '_' . $post_id;
	}

	public static function mostrar_aviso(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $post_id ) {
			return;
		}
		$chave = self::chave_aviso( get_current_user_id(), $post_id );
		$msg   = get_transient( $chave );
		if ( ! $msg ) {
			return;
		}
		delete_transient( $chave );
		printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( (string) $msg ) );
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
