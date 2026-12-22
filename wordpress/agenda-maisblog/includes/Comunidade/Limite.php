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

	/**
	 * Contador vigente (zerado se a janela passou), lido SEMPRE fresco: o cache de opções do PHP (e um
	 * cache de objetos persistente) pode estar velho e faria duas requisições paralelas gravarem n+1 cada.
	 *
	 * @return array{n:int,ate:int}
	 */
	private static function ler( string $chave ): array {
		global $wpdb;
		$nome = self::transiente( $chave );
		if ( wp_using_ext_object_cache() ) {
			$v = wp_cache_get( $nome, 'transient', true );
		} else {
			$bruto = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", '_transient_' . $nome ) );
			$v     = null === $bruto ? false : maybe_unserialize( $bruto );
		}
		if ( is_array( $v ) && isset( $v['n'], $v['ate'] ) && (int) $v['ate'] > time() ) {
			return [ 'n' => (int) $v['n'], 'ate' => (int) $v['ate'] ];
		}
		return [ 'n' => 0, 'ate' => 0 ];
	}

	/** Grava o contador (mesmo formato de um transiente do núcleo, para a limpeza de expirados) e limpa os caches de opções. */
	private static function gravar( string $chave, int $n, int $ate ): bool {
		global $wpdb;
		$nome  = self::transiente( $chave );
		$valor = [ 'n' => $n, 'ate' => $ate ];
		if ( wp_using_ext_object_cache() ) {
			return (bool) wp_cache_set( $nome, $valor, 'transient', max( 1, $ate - time() ) );
		}
		$linhas = [ '_transient_' . $nome => maybe_serialize( $valor ), '_transient_timeout_' . $nome => (string) $ate ];
		$ok = true;
		foreach ( $linhas as $opcao => $conteudo ) {
			// Falha ao gravar (banco cheio, somente leitura, desconexão) não pode liberar: o chamador recusa.
			if ( false === $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)", $opcao, $conteudo ) ) ) {
				$ok = false;
			}
			wp_cache_delete( $opcao, 'options' );
		}
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		return $ok;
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
				return self::gravar( $chave, $atual['n'] + 1, $ate );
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
		return is_string( $ip ) ? self::agrupar( $ip ) : '0.0.0.0';
	}

	/**
	 * Balde de limite de um IP: IPv6 vira o prefixo /64 (um host recebe um /64 inteiro e giraria o endereço
	 * para furar os limites); IPv4 mapeado em IPv6 (::ffff:a.b.c.d) vira o IPv4. Inválido ⇒ 0.0.0.0 (o site
	 * inteiro divide um balde: atrás de proxy/WAF o IP real precisa entrar pelo filtro agenda_maisblog_ip).
	 */
	public static function agrupar( string $ip ): string {
		$bin = false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		if ( false === $bin ) {
			return '0.0.0.0';
		}
		if ( 16 === strlen( $bin ) ) {
			if ( str_repeat( "\0", 10 ) . "\xff\xff" === substr( $bin, 0, 12 ) ) {
				return (string) inet_ntop( substr( $bin, 12 ) );
			}
			$bin = substr( $bin, 0, 8 ) . str_repeat( "\0", 8 );
		}
		return (string) inet_ntop( $bin );
	}

	/** Chave de limite por IP: o IP nunca aparece (HMAC com o sal do site). */
	public static function chave_ip( string $prefixo ): string {
		return $prefixo . ':' . substr( hash_hmac( 'sha256', self::ip(), wp_salt( 'auth' ) ), 0, 32 );
	}
}
