<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

/**
 * Trava consultiva do banco (GET_LOCK do MySQL): duas requisições não mexem no mesmo item ao mesmo tempo.
 * O nome leva o prefixo das tabelas (dois sites no mesmo servidor MySQL não se bloqueiam) e a trava é
 * SEMPRE liberada em finally, também quando a função lança exceção.
 *
 * Reentrada com o MESMO nome é segura (o MySQL conta as aquisições). Chamar executar() aninhado com
 * nomes DIFERENTES exige MySQL 5.7+ / MariaDB 10.0.2+: em servidores mais antigos GET_LOCK libera a
 * trava anterior da mesma conexão.
 */
final class Trava {

	/** Segundos que se espera pela trava antes de desistir. */
	private const ESPERA_S = 5;

	/** Nome da trava no MySQL (máximo de 64 caracteres): prefixo + hash curto da chave. */
	public static function nome( string $chave ): string {
		global $wpdb;
		$nome = $wpdb->prefix . 'agenda_' . substr( hash( 'sha256', $chave ), 0, 16 );
		if ( strlen( $nome ) > 64 ) { // prefixo de tabela absurdamente longo: o hash passa a cobrir o prefixo
			$nome = 'agenda_' . substr( hash( 'sha256', $wpdb->prefix . '|' . $chave ), 0, 40 );
		}
		return $nome;
	}

	/**
	 * Roda $fn com a trava da chave.
	 *
	 * @return mixed|\WP_Error O retorno de $fn, ou WP_Error 'agenda_ocupado' se outra requisição segura a trava.
	 */
	public static function executar( string $chave, callable $fn ) {
		global $wpdb;
		$nome       = self::nome( $chave );
		$no_banco   = '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $nome, self::ESPERA_S ) );
		try {
			// Costura de teste: só consegue NEGAR a trava (simular ocupada); nunca concede uma que o banco não deu.
			if ( ! ( $no_banco && apply_filters( 'agenda_maisblog_trava_obtida', true, $chave ) ) ) {
				return new \WP_Error( 'agenda_ocupado', 'Outra pessoa está mexendo neste item agora. Tente de novo.' );
			}
			return $fn();
		} finally {
			if ( $no_banco ) {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $nome ) );
			}
		}
	}
}
