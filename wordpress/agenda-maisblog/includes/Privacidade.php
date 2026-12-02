<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

/**
 * Dados pessoais (LGPD) na tela nativa Ferramentas > Exportar/Apagar dados pessoais.
 *
 * O titular é identificado pelo e-mail: (1) a conta de organizador, com os campos `agenda_*` e os eventos
 * que ele enviou; (2) terceiros cujo nome/contato um curador registrou no evento (`_agenda_enviado_por_*`,
 * contato igual ao e-mail). Dados de OUTRAS pessoas nunca saem; o título de evento restrito só aparece para
 * quem pode vê-lo (Patrocinio::pode_ver). Apagar mantém o evento e a conta (o núcleo trata os dados dele);
 * guarda `agenda_privacidade_em` como prova do aceite do aviso.
 */
final class Privacidade {

	public const CHAVE         = 'agenda-maisblog';
	public const POR_PAGINA    = 50;
	private const SNAPSHOT     = '_agenda_estado_log';
	private const META_NOME    = '_agenda_enviado_por_nome';
	private const META_CONTATO = '_agenda_enviado_por_contato';

	/** Campos da conta apagados a pedido (a prova do aceite, `agenda_privacidade_em`, fica). */
	private const META_APAGAR = [ 'agenda_whatsapp', 'agenda_cidade', 'agenda_voce_e', 'agenda_optin', 'agenda_optin_em' ];

	public static function iniciar(): void {
		add_filter( 'wp_privacy_personal_data_exporters', [ self::class, 'registrar_exportador' ] );
		add_filter( 'wp_privacy_personal_data_erasers', [ self::class, 'registrar_apagador' ] );
	}

	public static function registrar_exportador( $exportadores ) {
		$exportadores              = is_array( $exportadores ) ? $exportadores : [];
		$exportadores[ self::CHAVE ] = [
			'exporter_friendly_name' => __( 'Agenda +Blog', 'agenda-maisblog' ),
			'callback'               => [ self::class, 'exportar' ],
		];
		return $exportadores;
	}

	public static function registrar_apagador( $apagadores ) {
		$apagadores              = is_array( $apagadores ) ? $apagadores : [];
		$apagadores[ self::CHAVE ] = [
			'eraser_friendly_name' => __( 'Agenda +Blog', 'agenda-maisblog' ),
			'callback'             => [ self::class, 'apagar' ],
		];
		return $apagadores;
	}

	private static function por_pagina(): int {
		return max( 1, (int) apply_filters( 'agenda_maisblog_privacidade_por_pagina', self::POR_PAGINA ) );
	}

	private static function normalizar( string $email ): string {
		return strtolower( trim( $email ) );
	}

	private static function usuario( string $email ) {
		return is_email( $email ) ? get_user_by( 'email', $email ) : false;
	}

	/** IDs dos eventos enviados pelo titular (autor) ou registrados em nome dele (contato igual ao e-mail). */
	private static function eventos( string $email, int $usuario_id ): array {
		global $wpdb;
		$ids = (array) $wpdb->get_col(
			$wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", self::META_CONTATO, $email ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		if ( $usuario_id > 0 ) {
			$ids = array_merge(
				$ids,
				(array) $wpdb->get_col(
					$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'agenda_evento' AND post_status <> 'auto-draft' AND post_author = %d", $usuario_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				)
			);
		}
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( $i ) => 'agenda_evento' === get_post_type( $i ) ) ) );
		sort( $ids );
		return $ids;
	}

	private static function campo( string $nome, $valor ): array {
		return [ 'name' => $nome, 'value' => is_scalar( $valor ) ? (string) $valor : '' ];
	}

	/**
	 * Exportador (filtro wp_privacy_personal_data_exporters).
	 *
	 * @return array{data: array, done: bool}
	 */
	public static function exportar( string $email, int $pagina = 1 ): array {
		$email   = self::normalizar( $email );
		$pagina  = max( 1, $pagina );
		$usuario = self::usuario( $email );
		$uid     = $usuario ? (int) $usuario->ID : 0;
		$dados   = [];

		if ( $usuario && 1 === $pagina ) {
			$campos = [
				self::campo( __( 'Nome', 'agenda-maisblog' ), $usuario->display_name ),
				self::campo( __( 'E-mail', 'agenda-maisblog' ), $usuario->user_email ),
				self::campo( __( 'WhatsApp', 'agenda-maisblog' ), get_user_meta( $uid, 'agenda_whatsapp', true ) ),
				self::campo( __( 'Cidade', 'agenda-maisblog' ), get_user_meta( $uid, 'agenda_cidade', true ) ),
				self::campo( __( 'Você é', 'agenda-maisblog' ), get_user_meta( $uid, 'agenda_voce_e', true ) ),
				self::campo( __( 'Aviso de privacidade aceito em', 'agenda-maisblog' ), get_user_meta( $uid, 'agenda_privacidade_em', true ) ),
				self::campo( __( 'Aceita receber novidades', 'agenda-maisblog' ), '1' === (string) get_user_meta( $uid, 'agenda_optin', true ) ? __( 'Sim', 'agenda-maisblog' ) : __( 'Não', 'agenda-maisblog' ) ),
				self::campo( __( 'Novidades aceitas em', 'agenda-maisblog' ), get_user_meta( $uid, 'agenda_optin_em', true ) ),
				self::campo( __( 'Conta bloqueada', 'agenda-maisblog' ), '1' === (string) get_user_meta( $uid, 'agenda_bloqueado', true ) ? __( 'Sim', 'agenda-maisblog' ) : __( 'Não', 'agenda-maisblog' ) ),
			];
			$dados[] = [
				'group_id'    => 'agenda-organizador',
				'group_label' => __( 'Agenda: conta de organizador', 'agenda-maisblog' ),
				'item_id'     => 'agenda-organizador-' . $uid,
				'data'        => $campos,
			];
		}

		$todos  = self::eventos( $email, $uid );
		$tam    = self::por_pagina();
		$fatia  = array_slice( $todos, ( $pagina - 1 ) * $tam, $tam );
		foreach ( $fatia as $id ) {
			$autor   = $uid > 0 && (int) get_post_field( 'post_author', $id ) === $uid;
			$contato = self::normalizar( (string) get_post_meta( $id, self::META_CONTATO, true ) ) === $email;
			// Só entra o que é do titular (autor ou contato): nada de evento de outra pessoa, restrito ou não.
			if ( ! $autor && ! $contato ) {
				continue;
			}
			// O título do evento do próprio titular sai sempre (é dado dele), mesmo restrito.
			$titulo = (string) get_post_field( 'post_title', $id );
			$campos = [
				self::campo( __( 'Evento', 'agenda-maisblog' ), $titulo ),
				self::campo( __( 'Situação', 'agenda-maisblog' ), get_post_status( $id ) ),
			];
			if ( $autor ) {
				$campos[] = self::campo( __( 'Enviado em', 'agenda-maisblog' ), get_post_meta( $id, '_agenda_enviado_em', true ) );
			}
			if ( $contato ) {
				$campos[] = self::campo( __( 'Nome informado ao cadastrar o evento', 'agenda-maisblog' ), get_post_meta( $id, self::META_NOME, true ) );
				$campos[] = self::campo( __( 'Contato informado ao cadastrar o evento', 'agenda-maisblog' ), get_post_meta( $id, self::META_CONTATO, true ) );
			}
			$dados[] = [
				'group_id'    => 'agenda-eventos',
				'group_label' => __( 'Agenda: eventos', 'agenda-maisblog' ),
				'item_id'     => 'agenda-evento-' . $id,
				'data'        => $campos,
			];
		}

		return [ 'data' => $dados, 'done' => count( $todos ) <= $pagina * $tam ];
	}

	/**
	 * Apagador (filtro wp_privacy_personal_data_erasers). Eventos e conta permanecem.
	 *
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function apagar( string $email, int $pagina = 1 ): array {
		$email     = self::normalizar( $email );
		$removido  = false;
		$retido    = false;
		$mensagens = [];
		$usuario   = self::usuario( $email );

		if ( $usuario && max( 1, $pagina ) === 1 ) {
			foreach ( self::META_APAGAR as $chave ) {
				if ( metadata_exists( 'user', (int) $usuario->ID, $chave ) ) {
					delete_user_meta( (int) $usuario->ID, $chave );
					$removido = true;
				}
			}
			if ( '' !== (string) get_user_meta( (int) $usuario->ID, 'agenda_privacidade_em', true ) ) {
				$retido      = true;
				$mensagens[] = __( 'A data do aceite do aviso de privacidade foi mantida como comprovante. Os eventos e a conta permanecem.', 'agenda-maisblog' );
			}
			$mensagens[] = __( 'A conta (nome e e-mail) permanece. Para eliminação completa, exclua o usuário em Usuários, atribuindo os eventos a outro usuário.', 'agenda-maisblog' );
		}

		// Nome/contato informados por curadores em nome do titular (e a cópia no snapshot). O que foi apagado
		// deixa de casar com o e-mail, então a próxima página recomeça do início.
		global $wpdb;
		$tam = self::por_pagina();
		$ids = array_map(
			'intval',
			(array) $wpdb->get_col(
				$wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s ORDER BY post_id ASC LIMIT %d", self::META_CONTATO, $email, $tam ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			)
		);
		foreach ( $ids as $id ) {
			if ( 'agenda_evento' !== get_post_type( $id ) ) {
				continue;
			}
			delete_post_meta( $id, self::META_NOME );
			delete_post_meta( $id, self::META_CONTATO );
			$snap = get_post_meta( $id, self::SNAPSHOT, true );
			if ( is_array( $snap ) ) {
				foreach ( [ 'enviado_por_nome', 'enviado_por_contato' ] as $campo ) {
					if ( isset( $snap[ $campo ] ) ) {
						$snap[ $campo ] = '';
					}
				}
				update_post_meta( $id, self::SNAPSHOT, $snap );
			}
			$removido = true;
		}

		return [
			'items_removed'  => $removido,
			'items_retained' => $retido,
			'messages'       => $mensagens,
			'done'           => count( $ids ) < $tam,
		];
	}
}
