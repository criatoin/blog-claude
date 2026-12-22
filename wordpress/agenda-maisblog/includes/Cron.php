<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

/**
 * Tarefa diária: marca como encerrados os eventos cuja última data já passou
 * (e reabre os que ganharam data futura). Trabalha por datas, não por "o que
 * aconteceu ontem": idempotente e recuperável. Só mexe em post meta — nunca
 * no status do post.
 */
final class Cron {

	public const HOOK = 'agenda_maisblog_diario';

	/** Máximo de eventos processados por consulta. */
	public const LOTE = 500;

	/** Lote das rotinas de limpeza (contas e uploads). */
	public const LOTE_LIMPEZA = 50;

	/** Dias até uma conta pré-criada nunca confirmada ou um upload sem uso ser apagado. */
	private const DIAS_LIMPEZA = 7;

	/** Teto de segurança de iterações por execução. */
	private const MAX_VOLTAS = 20;

	/** Quantos eventos a última execução reabriu (para testes/diagnóstico). */
	public static int $ultimo_reabertos = 0;

	/** Hook do WP-Cron. Nunca propaga exceção: cada rotina roda isolada, uma falha não impede as seguintes. */
	public static function rodar(): void {
		$agora = new \DateTimeImmutable( 'now', wp_timezone() );
		foreach (
			[
				'tarefa diária'      => static fn() => self::executar( $agora ),
				'lembrete'           => static fn() => Lembretes::enviar( $agora ),
				'contas pré-criadas' => static fn() => self::limpar_contas_pre_criadas( $agora ),
				'uploads órfãos'     => static fn() => self::limpar_uploads_orfaos( $agora ),
			] as $nome => $rotina
		) {
			try {
				$rotina();
			} catch ( \Throwable $e ) {
				error_log( sprintf( 'agenda-maisblog: falha na rotina diária (%s): %s em %s:%d', $nome, get_class( $e ), $e->getFile(), $e->getLine() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- sem getMessage(): pode carregar dado pessoal
			}
		}
	}

	/** Máximo de eventos por consulta (filtrável: `agenda_maisblog_cron_lote`). */
	public static function lote(): int {
		return max( 1, (int) apply_filters( 'agenda_maisblog_cron_lote', self::LOTE ) );
	}

	/** Tamanho do lote das rotinas de limpeza (filtrável: `agenda_maisblog_limpeza_lote`). */
	public static function lote_limpeza(): int {
		return max( 1, (int) apply_filters( 'agenda_maisblog_limpeza_lote', self::LOTE_LIMPEZA ) );
	}

	/**
	 * Apaga contas PRÉ-CRIADAS (marca agenda_pre_criado) que nunca foram confirmadas (sem agenda_confirmado_em),
	 * sem nenhum post e com mais de 7 dias. Nada mais é apagado: assinante preexistente, equipe, conta que já
	 * entrou ou que já tem conteúdo ficam. Idempotente, em lotes.
	 *
	 * @return int Contas apagadas.
	 */
	public static function limpar_contas_pre_criadas( \DateTimeImmutable $agora ): int {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$limite  = gmdate( 'Y-m-d H:i:s', $agora->getTimestamp() - self::DIAS_LIMPEZA * DAY_IN_SECONDS );
		$apagadas = 0;
		$ultimo  = 0;
		for ( $volta = 0; $volta < self::MAX_VOLTAS; $volta++ ) {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT u.ID FROM {$wpdb->users} u
					INNER JOIN {$wpdb->usermeta} pc ON pc.user_id = u.ID AND pc.meta_key = 'agenda_pre_criado' AND pc.meta_value NOT IN ( '', '0' )
					WHERE u.ID > %d AND u.user_registered < %s
					AND NOT EXISTS ( SELECT 1 FROM {$wpdb->usermeta} c WHERE c.user_id = u.ID AND c.meta_key = 'agenda_confirmado_em' AND c.meta_value <> '' )
					AND NOT EXISTS ( SELECT 1 FROM {$wpdb->posts} p WHERE p.post_author = u.ID )
					ORDER BY u.ID ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$ultimo,
					$limite,
					self::lote_limpeza()
				)
			);
			if ( ! $ids ) {
				break;
			}
			foreach ( $ids as $id ) {
				$id     = (int) $id;
				$ultimo = $id;
				// Só quem é apenas organizador (a equipe nunca é apagada, mesmo com marca residual).
				if ( ! Comunidade\Organizador::e_so_organizador( $id ) ) {
					continue;
				}
				// Entre a consulta e o delete a pessoa pode ter confirmado o acesso ou criado conteúdo: reconfere agora.
				do_action( 'agenda_maisblog_limpeza_antes_de_apagar_conta', $id );
				if ( '' !== (string) get_user_meta( $id, 'agenda_confirmado_em', true ) || $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->posts} WHERE post_author = %d LIMIT 1", $id ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					continue;
				}
				if ( wp_delete_user( $id ) ) {
					Log::registrar( 0, 'conta_pre_criada_apagada', 'usuario', $id );
					++$apagadas;
				}
			}
			if ( count( $ids ) < self::lote_limpeza() ) {
				break;
			}
		}
		return $apagadas;
	}

	/**
	 * Apaga uploads da comunidade (meta _agenda_upload) que ninguém usa: sem evento há mais de 7 dias, ou ligados
	 * a evento rejeitado/na lixeira há mais de 7 dias (a imagem de rejeitado fica privada até lá, para o reenvio).
	 * Nunca toca mídia comum nem upload de evento pendente, publicado ou cancelado (cancelado segue no ar).
	 *
	 * @return int Anexos apagados.
	 */
	public static function limpar_uploads_orfaos( \DateTimeImmutable $agora ): int {
		global $wpdb;
		$limite   = $agora->setTimezone( wp_timezone() )->modify( '-' . self::DIAS_LIMPEZA . ' days' )->format( 'Y-m-d H:i:s' );
		$apagados = 0;
		$ultimo   = 0;
		for ( $volta = 0; $volta < self::MAX_VOLTAS; $volta++ ) {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT a.ID FROM {$wpdb->posts} a
					INNER JOIN {$wpdb->postmeta} m ON m.post_id = a.ID AND m.meta_key = %s
					LEFT JOIN {$wpdb->posts} e ON e.ID = a.post_parent
					WHERE a.post_type = 'attachment' AND a.post_status = 'private' AND a.ID > %d AND (
						( a.post_parent = 0 AND a.post_date < %s )
						OR ( a.post_parent > 0 AND e.ID IS NULL AND a.post_date < %s )
						OR ( e.post_type = 'agenda_evento' AND e.post_status IN ( 'agenda_rejeitado', 'trash' ) AND e.post_modified < %s )
					)
					ORDER BY a.ID ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					Comunidade\Upload::META,
					$ultimo,
					$limite,
					$limite,
					$limite,
					self::lote_limpeza()
				)
			);
			if ( ! $ids ) {
				break;
			}
			$ids    = array_map( 'intval', $ids );
			$ultimo = max( $ids );
			$apagar = [];
			$pais   = [];
			foreach ( $ids as $id ) {
				$pai = (int) get_post_field( 'post_parent', $id );
				// Imagem que outro post usa (destaque ou galeria) nunca é apagada.
				if ( ! Comunidade\Upload::em_uso( $id, $pai ) ) {
					$apagar[ $id ] = $pai;
				}
			}
			Comunidade\Upload::descartar( array_keys( $apagar ) );
			foreach ( $apagar as $id => $pai ) {
				if ( null !== get_post( $id ) ) {
					continue;
				}
				++$apagados;
				if ( $pai > 0 ) {
					$pais[ $pai ][] = $id;
				}
			}
			// O reenvio trata o que está na meta do evento como "já dele": tira os IDs apagados.
			foreach ( $pais as $pai => $removidos ) {
				$galeria = get_post_meta( $pai, '_agenda_galeria', true );
				if ( is_array( $galeria ) ) {
					update_post_meta( $pai, '_agenda_galeria', array_values( array_diff( array_map( 'intval', $galeria ), $removidos ) ) );
				}
				if ( in_array( (int) get_post_meta( $pai, '_thumbnail_id', true ), $removidos, true ) ) {
					delete_post_meta( $pai, '_thumbnail_id' );
				}
			}
			if ( count( $ids ) < self::lote_limpeza() ) {
				break;
			}
		}
		return $apagados;
	}

	/**
	 * Encerra eventos publicados cuja última ocorrência terminou antes de $agora
	 * e reabre os encerrados que ganharam data futura.
	 *
	 * @return int Quantos eventos foram encerrados (reabertos: self::$ultimo_reabertos).
	 */
	public static function executar( \DateTimeImmutable $agora ): int {
		do_action( 'agenda_maisblog_cron_executando' );

		$limite = $agora->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:s' );

		self::$ultimo_reabertos = 0;
		$encerrados             = 0;

		for ( $volta = 0; $volta < self::MAX_VOLTAS; $volta++ ) {
			$lote   = self::candidatos( true, $limite );
			$gravou = 0;
			foreach ( $lote as $linha ) {
				$id = (int) $linha->evento_id;
				// update_post_meta devolve false se a gravação falhou: só conta/loga se gravou.
				if ( ! update_post_meta( $id, '_agenda_encerrado', 1 ) ) {
					continue;
				}
				clean_post_cache( $id );
				Log::registrar( 0, 'encerrado', 'evento', $id, [ 'ultima_data' => $linha->ultima ] );
				++$encerrados;
				++$gravou;
			}
			// Lote inteiro sem gravar: os mesmos candidatos voltariam; repetir não adianta.
			if ( 0 === $gravou || count( $lote ) < self::lote() ) {
				break;
			}
		}

		for ( $volta = 0; $volta < self::MAX_VOLTAS; $volta++ ) {
			$lote   = self::candidatos( false, $limite );
			$gravou = 0;
			foreach ( $lote as $linha ) {
				$id = (int) $linha->evento_id;
				if ( ! delete_post_meta( $id, '_agenda_encerrado' ) ) {
					continue;
				}
				clean_post_cache( $id );
				Log::registrar( 0, 'reaberto', 'evento', $id, [ 'ultima_data' => $linha->ultima ] );
				++self::$ultimo_reabertos;
				++$gravou;
			}
			if ( 0 === $gravou || count( $lote ) < self::lote() ) {
				break;
			}
		}

		return $encerrados;
	}

	/**
	 * Eventos publicados a encerrar (ainda sem flag verdadeiro e última data < limite)
	 * ou a reabrir (flag verdadeiro e última data >= limite). Já saem do conjunto
	 * após processados, então o laço termina.
	 *
	 * @return object[] Objetos {evento_id, ultima}.
	 */
	private static function candidatos( bool $encerrar, string $limite ): array {
		global $wpdb;
		$oc = Instalador::tabela_ocorrencias();

		if ( $encerrar ) {
			$sql = "SELECT p.ID AS evento_id, o.ultima
				FROM {$wpdb->posts} p
				INNER JOIN ( SELECT evento_id, MAX(fim) AS ultima FROM {$oc} GROUP BY evento_id HAVING MAX(fim) < %s ) o ON o.evento_id = p.ID
				WHERE p.post_type = 'agenda_evento' AND p.post_status = 'publish'
				AND NOT EXISTS (
					SELECT 1 FROM {$wpdb->postmeta} m
					WHERE m.post_id = p.ID AND m.meta_key = '_agenda_encerrado' AND m.meta_value NOT IN ( '', '0' )
				)
				ORDER BY p.ID ASC LIMIT %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$sql = "SELECT p.ID AS evento_id, o.ultima
				FROM {$wpdb->posts} p
				INNER JOIN ( SELECT evento_id, MAX(fim) AS ultima FROM {$oc} GROUP BY evento_id HAVING MAX(fim) >= %s ) o ON o.evento_id = p.ID
				WHERE p.post_type = 'agenda_evento' AND p.post_status = 'publish'
				AND EXISTS (
					SELECT 1 FROM {$wpdb->postmeta} m
					WHERE m.post_id = p.ID AND m.meta_key = '_agenda_encerrado' AND m.meta_value NOT IN ( '', '0' )
				)
				ORDER BY p.ID ASC LIMIT %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $limite, self::lote() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** Agenda a tarefa diária às 03:00 (horário do site), se ainda não estiver agendada. */
	public static function agendar(): void {
		if ( wp_next_scheduled( self::HOOK ) ) {
			return;
		}
		$agora = new \DateTimeImmutable( 'now', wp_timezone() );
		$alvo  = $agora->setTime( 3, 0, 0 );
		if ( $alvo <= $agora ) {
			$alvo = $alvo->modify( '+1 day' )->setTime( 3, 0, 0 );
		}
		wp_schedule_event( $alvo->getTimestamp(), 'daily', self::HOOK );
	}

	public static function desagendar(): void {
		wp_unschedule_hook( self::HOOK );
	}

	/** Autorrecuperação: reagenda se faltar (ex.: arquivos atualizados sem reativar). */
	public static function garantir_agendamento(): void {
		if ( ! wp_doing_cron() && ! is_admin() ) {
			return;
		}
		self::agendar();
	}
}
