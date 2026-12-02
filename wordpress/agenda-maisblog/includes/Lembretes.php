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

	/**
	 * @return int Quantos e-mails saíram (0 se nada a lembrar ou se já rodou hoje).
	 */
	public static function enviar( \DateTimeImmutable $agora ): int {
		$agora = $agora->setTimezone( wp_timezone() );
		$dia   = $agora->format( 'Y-m-d' );
		if ( get_option( self::OPCAO_DIA ) === $dia ) {
			return 0;
		}
		// Marca antes de enviar: uma falha no meio nunca vira reenvio em dobro no mesmo dia.
		update_option( self::OPCAO_DIA, $dia, false );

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
	 * Pendentes cujo último envio (ou, sem ele, a data do post) é anterior ao limite.
	 *
	 * @return int[] IDs, mais antigos primeiro.
	 */
	private static function candidatos( string $limite ): array {
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				WHERE p.post_type = 'agenda_evento' AND p.post_status = 'pending'
				AND COALESCE( ( SELECT MAX( m.meta_value ) FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_agenda_enviado_em' AND m.meta_value <> '' ), p.post_date ) < %s
				ORDER BY p.post_date ASC, p.ID ASC LIMIT 200", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$limite
			)
		);
		return array_map( 'intval', (array) $ids );
	}
}
