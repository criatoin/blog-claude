<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

/**
 * Lembrete diário aos curadores: um e-mail consolidado com os eventos pendentes há mais de 2 dias.
 * Quem pode ver cada evento é decidido por Emails::lembrete (restrito só para o dono); aqui só se
 * escolhem os candidatos e se garante "uma vez por dia".
 */
final class Lembretes {

	/** Option com o dia (Y-m-d, horário do site) do último lembrete. */
	public const OPCAO_DIA = 'agenda_maisblog_lembrete_dia';

	/** Dias de espera até um pendente entrar no lembrete. */
	private const DIAS = 2;

	/** Máximo de pendentes considerados por lembrete. */
	private const TETO = 2000;

	/**
	 * @return int Quantos e-mails saíram (0 se nada a lembrar ou se já rodou hoje).
	 */
	public static function enviar( \DateTimeImmutable $agora ): int {
		$agora = $agora->setTimezone( wp_timezone() );
		$dia   = $agora->format( 'Y-m-d' );
		// Reivindica o dia ANTES de enviar e de forma atômica: duas execuções sobrepostas enviam uma vez só,
		// e uma falha no meio nunca vira reenvio em dobro no mesmo dia.
		if ( ! self::reivindicar( $dia ) ) {
			return 0;
		}

		$candidatos = self::candidatos( $agora->modify( '-' . self::DIAS . ' days' )->format( 'Y-m-d H:i:s' ) );
		if ( ! $candidatos ) {
			return 0;
		}
		$enviados = 0;
		foreach ( Emails::curadores() as $email ) {
			// Os candidatos incluem restritos: Emails::lembrete tira o que o destinatário não pode ver.
			if ( Emails::lembrete( $email, $candidatos ) ) {
				++$enviados;
			}
		}
		return $enviados;
	}

	/**
	 * Reivindica o dia com um único UPDATE/INSERT no banco (não confia no cache de opções).
	 *
	 * @return bool true só para quem conseguiu gravar o dia.
	 */
	public static function reivindicar( string $dia ): bool {
		global $wpdb;
		$ganhou = false;
		$linhas = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value <> %s", $dia, self::OPCAO_DIA, $dia ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 1 === (int) $linhas ) {
			$ganhou = true;
		} elseif ( 0 === (int) $linhas ) {
			// Sem linha ainda: INSERT IGNORE (a chave única de option_name decide quem ganha).
			$ganhou = 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )", self::OPCAO_DIA, $dia ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		wp_cache_delete( self::OPCAO_DIA, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return $ganhou;
	}
	/**
	 * Pendentes cujo último envio (ou, sem ele, a data do post) é anterior ao limite.
	 *
	 * @return int[] IDs, mais antigos primeiro.
	 */
	private static function candidatos( string $limite ): array {
		global $wpdb;
		// Percorre em lotes até o fim (teto TETO): um corte fixo curto deixaria o restrito do dono, que vem depois
		// de muitos comuns, de fora do lembrete dele.
		$lote  = Cron::lote();
		$todos = [];
		for ( $deslocamento = 0; $deslocamento < self::TETO; $deslocamento += $lote ) {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p
					WHERE p.post_type = 'agenda_evento' AND p.post_status = 'pending'
					AND COALESCE( ( SELECT MAX( m.meta_value ) FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_agenda_enviado_em' AND m.meta_value <> '' ), p.post_date ) < %s
					ORDER BY p.post_date ASC, p.ID ASC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$limite,
					min( $lote, self::TETO - $deslocamento ),
					$deslocamento
				)
			);
			$todos = array_merge( $todos, array_map( 'intval', (array) $ids ) );
			if ( count( (array) $ids ) < $lote ) {
				break;
			}
		}
		return $todos;
	}
}
