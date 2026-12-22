<?php
namespace MaisBlog\Agenda\Admin;

defined( 'ABSPATH' ) || exit;

/** Avisos de painel guardados em transiente por usuário e post (mostrados uma vez). */
final class Avisos {

	private const TIPOS = [ 'error', 'success', 'warning' ];

	private static function chave( int $user_id, int $post_id ): string {
		return 'agenda_avisos_' . $user_id . '_' . $post_id;
	}

	/** post_id 0 = aviso da tela (sem post). */
	public static function adicionar( int $user_id, int $post_id, string $msg, string $tipo = 'error' ): void {
		$chave    = self::chave( $user_id, $post_id );
		$avisos   = get_transient( $chave );
		$avisos   = is_array( $avisos ) ? $avisos : [];
		$avisos[] = [ in_array( $tipo, self::TIPOS, true ) ? $tipo : 'error', $msg ];
		set_transient( $chave, $avisos, 5 * MINUTE_IN_SECONDS );
	}

	/** Gancho de admin_notices. */
	public static function mostrar(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$chave   = self::chave( get_current_user_id(), $post_id );
		$avisos  = get_transient( $chave );
		if ( ! is_array( $avisos ) ) {
			return;
		}
		delete_transient( $chave );
		foreach ( $avisos as $aviso ) {
			$tipo = in_array( $aviso[0], self::TIPOS, true ) ? $aviso[0] : 'error';
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $tipo ), esc_html( (string) $aviso[1] ) );
		}
	}
}
