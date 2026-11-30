<?php
namespace MaisBlog\Agenda\Comunidade;

use MaisBlog\Agenda\Trava;

defined( 'ABSPATH' ) || exit;

/**
 * Limites de uso (janela fixa a partir da primeira ação) em transiente. O contador só muda DENTRO da
 * Trava (duas requisições simultâneas não furam o limite) e, sem a trava, nada é consumido (falha fechado).
 */
final class Limite {

	private static function transiente( string $chave ): string {
		return 'agenda_lim_' . substr( hash( 'sha256', $chave ), 0, 32 );
	}

	/** @return array{n:int,ate:int} Contador vigente (zerado se a janela passou). */
	private static function ler( string $chave ): array {
		$v = get_transient( self::transiente( $chave ) );
		if ( is_array( $v ) && isset( $v['n'], $v['ate'] ) && (int) $v['ate'] > time() ) {
			return [ 'n' => (int) $v['n'], 'ate' => (int) $v['ate'] ];
		}
		return [ 'n' => 0, 'ate' => 0 ];
	}

	/** Gasta uma unidade. false = limite atingido (ou trava ocupada): nada é gasto. */
	public static function consumir( string $chave, int $maximo, int $janela_s ): bool {
		$r = Trava::executar(
			'lim_' . $chave,
			static function () use ( $chave, $maximo, $janela_s ): bool {
				$atual = self::ler( $chave );
				if ( $atual['n'] >= $maximo ) {
					return false;
				}
				$ate = $atual['ate'] > 0 ? $atual['ate'] : time() + max( 1, $janela_s );
				set_transient( self::transiente( $chave ), [ 'n' => $atual['n'] + 1, 'ate' => $ate ], max( 1, $ate - time() ) );
				return true;
			}
		);
		return true === $r;
	}

	/** Ainda há saldo? Só consulta, não gasta. */
	public static function disponivel( string $chave, int $maximo ): bool {
		return self::ler( $chave )['n'] < $maximo;
	}

	/**
	 * IP de quem chama: REMOTE_ADDR (nunca X-Forwarded-For, que o cliente forja). Atrás de proxy/firewall
	 * (Hostinger, Plano 3) o IP real entra pelo filtro agenda_maisblog_ip. Valor inválido ⇒ 0.0.0.0.
	 */
	public static function ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		$ip = apply_filters( 'agenda_maisblog_ip', $ip );
		return is_string( $ip ) && false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	/** Chave de limite por IP: o IP nunca aparece (HMAC com o sal do site). */
	public static function chave_ip( string $prefixo ): string {
		return $prefixo . ':' . substr( hash_hmac( 'sha256', self::ip(), wp_salt( 'auth' ) ), 0, 32 );
	}
}
