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

	/** Teto de segurança de iterações por execução. */
	private const MAX_VOLTAS = 20;

	/** Quantos eventos a última execução reabriu (para testes/diagnóstico). */
	public static int $ultimo_reabertos = 0;

	/** Hook do WP-Cron. Nunca propaga exceção. */
	public static function rodar(): void {
		try {
			self::executar( new \DateTimeImmutable( 'now', wp_timezone() ) );
		} catch ( \Throwable $e ) {
			error_log( sprintf( 'agenda-maisblog: falha na tarefa diária: %s: %s em %s:%d', get_class( $e ), $e->getMessage(), $e->getFile(), $e->getLine() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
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
			if ( 0 === $gravou || count( $lote ) < self::LOTE ) {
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
			if ( 0 === $gravou || count( $lote ) < self::LOTE ) {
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

		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $limite, self::LOTE ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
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
