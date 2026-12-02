<?php
namespace MaisBlog\Agenda;

use MaisBlog\Agenda\Admin\Avisos;
use MaisBlog\Agenda\Admin\EventoMetabox;

defined( 'ABSPATH' ) || exit;

/**
 * Guarda de publicação do evento. Atua ANTES da gravação (wp_insert_post_data), para que
 * nenhum evento chegue a "publish/future" sem validação e para que uma edição inválida de
 * um evento no ar não o derrube. A rede de segurança em transition_post_status cobre
 * wp_publish_post(), que não passa pelo filtro.
 *
 * Único caminho do plugin para publicar um evento da comunidade: publicando_validado().
 */
final class Guarda {

	private const ATIVOS   = [ 'publish', 'future' ];
	private const VALIDADO = '_agenda_validado';

	/** Profundidade do bypass (publicando_validado). */
	private static int $bypass = 0;

	/**
	 * Estado por post nesta requisição: no_ar (bool), erro (WP_Error), capa (int),
	 * validado (mixed), revertido (bool).
	 *
	 * @var array<int, array>
	 */
	private static array $estado = [];

	public static function iniciar(): void {
		add_filter( 'wp_insert_post_data', [ self::class, 'filtrar_dados' ], 20, 4 );
		add_action( 'transition_post_status', [ self::class, 'guardar_transicao' ], 10, 3 );
		add_filter( 'redirect_post_location', [ self::class, 'sem_mensagem_de_publicado' ], 10, 2 );
		add_action( 'deleted_post_meta', [ self::class, 'capa_removida' ], 10, 3 );
		add_action( 'delete_attachment', [ self::class, 'imagem_excluida' ], 10, 1 );
		// Prioridade 20: depois do bloqueio de XML-RPC (10, EventoMetabox::recusar_exclusao_xmlrpc), que não é desfeito.
		add_filter( 'pre_delete_post', [ self::class, 'recusar_exclusao' ], 20, 3 );
		add_action( 'before_delete_post', [ self::class, 'registrar_exclusao' ], 10, 1 );
		add_action( 'trashed_post', [ self::class, 'registrar_lixeira' ], 10, 1 );
		add_action( 'untrashed_post', [ self::class, 'registrar_restauracao' ], 10, 1 );
	}

	/** Executa $fn com as guardas de publicação desligadas (profundidade contada; sempre restaura). */
	public static function publicando_validado( callable $fn ) {
		++self::$bypass;
		try {
			return $fn();
		} finally {
			--self::$bypass;
		}
	}

	public static function em_bypass(): bool {
		return self::$bypass > 0;
	}

	/** O POST atual é o formulário completo deste evento (nonce válido, curador)? Então save_post valida depois. */
	public static function e_formulario_do_evento( int $post_id ): bool {
		$nonce = isset( $_POST[ EventoMetabox::NONCE_CAMPO ] ) ? sanitize_text_field( wp_unslash( $_POST[ EventoMetabox::NONCE_CAMPO ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return '' !== $nonce && wp_verify_nonce( $nonce, EventoMetabox::NONCE_ACAO . '_' . $post_id ) && current_user_can( 'agenda_curar' ) && current_user_can( 'edit_post', $post_id );
	}

	public static function erro_previo( int $post_id ): ?\WP_Error {
		$erro = self::$estado[ $post_id ]['erro'] ?? null;
		return $erro instanceof \WP_Error ? $erro : null;
	}

	/** A guarda mudou o status (ou restaurou o conteúdo) nesta requisição? */
	public static function foi_revertido( int $post_id ): bool {
		return ! empty( self::$estado[ $post_id ]['revertido'] );
	}

	/** O evento já estava no ar antes da gravação em curso? Sem registro da guarda, vale o status atual. */
	public static function estava_no_ar( int $post_id ): bool {
		if ( isset( self::$estado[ $post_id ]['no_ar'] ) ) {
			return (bool) self::$estado[ $post_id ]['no_ar'];
		}
		return in_array( get_post_status( $post_id ), self::ATIVOS, true );
	}

	/** Contexto de validação conforme a origem gravada (sem 'envio': a regra do pago vale para o curador). */
	public static function contexto_validacao( int $post_id ): array {
		return [ 'origem' => self::origem( $post_id ) ];
	}

	/** Origem "organizador" é pegajosa: vale se o valor gravado OU o que está chegando disser organizador. */
	public static function origem( int $post_id, array $postarr = [] ): string {
		$meta = $postarr['meta_input'] ?? null;
		if ( is_array( $meta ) && isset( $meta['_agenda_origem'] ) && 'organizador' === $meta['_agenda_origem'] ) {
			return 'organizador';
		}
		return $post_id && 'organizador' === get_post_meta( $post_id, '_agenda_origem', true ) ? 'organizador' : 'curador';
	}

	private static function aviso( int $post_id, string $msg ): void {
		$user = get_current_user_id();
		if ( $user ) {
			Avisos::adicionar( $user, $post_id, $msg );
		}
	}

	private static function msg_formulario(): string {
		return __( 'Este evento precisa ser salvo e validado pelo formulário completo antes de ser publicado.', 'agenda-maisblog' );
	}

	private static function msg_fila(): string {
		return __( 'Eventos enviados pela comunidade são aprovados pela lista de Pendentes.', 'agenda-maisblog' );
	}

	/**
	 * wp_insert_post_data (prioridade 20): decide o status ANTES de gravar.
	 * $data chega com barras (slashed), como no núcleo.
	 */
	public static function filtrar_dados( $data, $postarr, $bruto = [], $update = false ) {
		if ( ! is_array( $data ) || ! is_array( $postarr ) || 'agenda_evento' !== ( $data['post_type'] ?? '' ) ) {
			return $data;
		}
		$id = (int) ( $postarr['ID'] ?? 0 );
		unset( self::$estado[ $id ] );
		if ( self::em_bypass() ) {
			return $data;
		}
		// Só conta como "já no ar" um post que JÁ era agenda_evento (outro tipo convertido é evento novo).
		$antigo = $id && 'agenda_evento' === get_post_field( 'post_type', $id ) ? (string) get_post_field( 'post_status', $id ) : '';
		$no_ar  = in_array( $antigo, self::ATIVOS, true );
		$dest   = (string) ( $data['post_status'] ?? '' );
		if ( $id ) {
			self::$estado[ $id ] = [ 'no_ar' => $no_ar ];
		}
		if ( ! in_array( $dest, self::ATIVOS, true ) ) {
			return $data;
		}
		$origem = self::origem( $id, $postarr );

		// Regra 2: a comunidade só publica pela Fila.
		if ( ! $no_ar && 'organizador' === $origem ) {
			$data['post_status'] = 'pending';
			if ( $id ) {
				self::$estado[ $id ]['revertido'] = true;
			}
			self::aviso( $id, self::msg_fila() );
			return $data;
		}

		$formulario = $id && self::e_formulario_do_evento( $id );

		// Regra 3: painel/cron/REST sem validação.
		if ( ! $no_ar && 'organizador' !== $origem && EventoMetabox::contexto_externo() && ! ( $id && get_post_meta( $id, self::VALIDADO, true ) ) && ! $formulario ) {
			$data['post_status'] = 'draft';
			if ( $id ) {
				self::$estado[ $id ]['revertido'] = true;
			}
			self::aviso( $id, self::msg_formulario() );
			return $data;
		}

		// Regra 4: formulário completo, pré-valida antes de gravar.
		if ( ! $formulario ) {
			return $data;
		}
		$dados = isset( $_POST['agenda'] ) && is_array( $_POST['agenda'] ) ? wp_unslash( $_POST['agenda'] ) : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$ctx   = [ 'origem' => $origem ];
		if ( isset( $postarr['_thumbnail_id'] ) && is_numeric( $postarr['_thumbnail_id'] ) ) {
			$ctx['capa_id'] = (int) $postarr['_thumbnail_id'];
		}
		$erro = EventoDados::validar( $id, EventoDados::normalizar( $dados ), get_current_user_id(), $ctx );
		if ( ! is_wp_error( $erro ) ) {
			return $data;
		}
		self::$estado[ $id ]['erro']      = $erro;
		self::$estado[ $id ]['revertido'] = true;
		self::$estado[ $id ]['capa']      = (int) get_post_meta( $id, '_thumbnail_id', true );
		self::$estado[ $id ]['validado']  = get_post_meta( $id, self::VALIDADO, true );
		self::$estado[ $id ]['termos']    = self::termos_do_evento( $id );
		if ( $no_ar ) {
			// Ruling 1: edição inválida de evento no ar não o derruba nem troca o conteúdo.
			// Todas as colunas de wp_posts que uma edição pode mudar voltam ao valor gravado.
			$atual = get_post( $id, ARRAY_A );
			foreach ( $atual as $coluna => $valor ) {
				if ( array_key_exists( $coluna, $data ) && ! in_array( $coluna, [ 'post_modified', 'post_modified_gmt' ], true ) ) {
					$data[ $coluna ] = is_string( $valor ) ? wp_slash( $valor ) : $valor;
				}
			}
		} elseif ( 'organizador' !== $origem ) {
			$data['post_status'] = 'draft';
		}
		return $data;
	}

	/** IDs de termos do evento por taxonomia. */
	private static function termos_do_evento( int $post_id ): array {
		$termos = [];
		foreach ( get_object_taxonomies( 'agenda_evento' ) as $tax ) {
			$ids = wp_get_object_terms( $post_id, $tax, [ 'fields' => 'ids' ] );
			if ( is_array( $ids ) ) {
				$termos[ $tax ] = array_map( 'intval', $ids );
			}
		}
		return $termos;
	}

	/** Devolve a capa e o carimbo de validação anteriores (o núcleo aplica a capa do POST depois do filtro). */
	public static function restaurar_capa( int $post_id ): void {
		$est = self::$estado[ $post_id ] ?? null;
		if ( ! $est || ! array_key_exists( 'capa', $est ) ) {
			return;
		}
		// O núcleo grava tax_input (caixa de categoria etc.) depois do filtro: devolve os termos anteriores.
		foreach ( $est['termos'] ?? [] as $tax => $ids ) {
			wp_set_object_terms( $post_id, $ids, $tax );
		}
		if ( $est['capa'] > 0 ) {
			update_post_meta( $post_id, '_thumbnail_id', $est['capa'] );
		} else {
			delete_post_meta( $post_id, '_thumbnail_id' );
		}
		if ( '' !== $est['validado'] && null !== $est['validado'] && false !== $est['validado'] ) {
			update_post_meta( $post_id, self::VALIDADO, $est['validado'] );
		}
	}

	/**
	 * Rede de segurança para wp_publish_post() e transições que não passam por
	 * wp_insert_post_data. Mesmas regras 2 e 3.
	 */
	public static function guardar_transicao( string $novo, string $antigo, \WP_Post $post ): void {
		if ( 'agenda_evento' !== $post->post_type || ! in_array( $novo, self::ATIVOS, true ) || in_array( $antigo, self::ATIVOS, true ) || self::em_bypass() ) {
			return;
		}
		$id = (int) $post->ID;
		if ( 'organizador' === self::origem( $id ) ) {
			EventoMetabox::atualizar_post( [ 'ID' => $id, 'post_status' => 'pending' ] );
			self::$estado[ $id ]['revertido'] = true;
			self::aviso( $id, self::msg_fila() );
			return;
		}
		if ( ! EventoMetabox::contexto_externo() || get_post_meta( $id, self::VALIDADO, true ) || self::e_formulario_do_evento( $id ) ) {
			return;
		}
		EventoMetabox::atualizar_post( [ 'ID' => $id, 'post_status' => 'draft' ] );
		self::$estado[ $id ]['revertido'] = true;
		self::aviso( $id, self::msg_formulario() );
	}

	/** Sem "Evento publicado" quando a guarda reverteu ou recusou a gravação. */
	public static function sem_mensagem_de_publicado( $location, $post_id ) {
		$post_id = (int) $post_id;
		if ( is_string( $location ) && ( self::foi_revertido( $post_id ) || self::erro_previo( $post_id ) ) ) {
			return remove_query_arg( 'message', $location );
		}
		return $location;
	}

	/** Sem capa não há "validado": o evento precisa passar de novo pelo formulário. */
	public static function capa_removida( $meta_ids, $object_id, $meta_key ): void {
		if ( '_thumbnail_id' === $meta_key && 'agenda_evento' === get_post_type( (int) $object_id ) ) {
			delete_post_meta( (int) $object_id, self::VALIDADO );
		}
	}

	/**
	 * Excluir a imagem na Biblioteca de Mídia apaga o _thumbnail_id de todos os posts em massa
	 * (deleted_post_meta chega com object_id 0): limpa o carimbo dos eventos que usavam a imagem.
	 */
	public static function imagem_excluida( $attachment_id ): void {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %d", (int) $attachment_id ) );
		foreach ( $ids as $evento ) {
			if ( 'agenda_evento' === get_post_type( (int) $evento ) ) {
				delete_post_meta( (int) $evento, self::VALIDADO );
			}
		}
	}

	/**
	 * pre_delete_post (prioridade 20): a Agenda só se apaga em definitivo por administrador, WP-CLI
	 * manual ou filtro. Curadores e o cron (inclusive o wp_scheduled_delete rodando via WP-CLI) deixam
	 * o item na lixeira: a checagem do cron vem ANTES de qualquer exceção. Quem já decidiu (ex.: bloqueio
	 * do XML-RPC, prioridade 10) não é desfeito.
	 *
	 * Limitações aceitas: com EMPTY_TRASH_DAYS = 0 o curador não remove itens (a própria lixeira é
	 * recusada); "Excluir permanentemente" e "Esvaziar lixeira" continuam visíveis ao curador e
	 * terminam no erro do núcleo (uma regra em map_meta_cap poderia escondê-los depois).
	 */
	public static function recusar_exclusao( $apagar, $post, $forcar = false ) {
		if ( null !== $apagar || ! $post instanceof \WP_Post || ! Tipos::e_tipo_da_agenda( $post->post_type ) || 'auto-draft' === $post->post_status ) {
			return $apagar;
		}
		if ( wp_doing_cron() || doing_action( 'wp_scheduled_delete' ) ) {
			return false;
		}
		$liberado = current_user_can( 'manage_options' ) || self::em_wp_cli();
		return apply_filters( 'agenda_maisblog_permitir_exclusao', $liberado, $post ) ? $apagar : false;
	}

	/** Estamos em WP-CLI? (filtrável para teste, como EventoMetabox::contexto_xmlrpc) */
	public static function em_wp_cli(): bool {
		return (bool) apply_filters( 'agenda_maisblog_contexto_wp_cli', defined( 'WP_CLI' ) && WP_CLI );
	}

	/** before_delete_post só dispara quando a exclusão vai acontecer: deixa a trilha (só o título, sem dados pessoais). */
	public static function registrar_exclusao( $post_id ): void {
		$tipo = self::tipo_log( (int) $post_id );
		if ( '' !== $tipo ) {
			Log::registrar( get_current_user_id(), 'excluido', $tipo, (int) $post_id, [ 'titulo' => get_the_title( (int) $post_id ) ] );
		}
	}

	/** Lixeira do evento ou local: log e, no evento, aviso de que o conteúdo público mudou. */
	public static function registrar_lixeira( $post_id ): void {
		$tipo = self::tipo_log( (int) $post_id );
		if ( '' === $tipo ) {
			return;
		}
		Log::registrar( get_current_user_id(), 'lixeira', $tipo, (int) $post_id, [ 'titulo' => get_the_title( (int) $post_id ) ] );
		if ( 'evento' === $tipo ) {
			do_action( 'agenda_maisblog_conteudo_mudou', (int) $post_id );
		}
	}

	public static function registrar_restauracao( $post_id ): void {
		$tipo = self::tipo_log( (int) $post_id );
		if ( '' !== $tipo ) {
			Log::registrar( get_current_user_id(), 'restaurado', $tipo, (int) $post_id, [ 'titulo' => get_the_title( (int) $post_id ) ] );
		}
	}

	/** 'evento' | 'local' para os tipos da agenda; '' para qualquer outro. */
	private static function tipo_log( int $post_id ): string {
		$tipo = get_post_type( $post_id );
		return 'agenda_evento' === $tipo ? 'evento' : ( 'agenda_local' === $tipo ? 'local' : '' );
	}
}
