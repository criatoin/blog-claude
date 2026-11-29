<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

/**
 * Repositório da tabela de ocorrências (datas materializadas de cada evento).
 * Datas em horário local do site, formato Y-m-d H:i:s.
 */
final class Ocorrencias {

	private const LOTE = 400;

	/**
	 * Substitui as ocorrências do evento por $datas, preservando cancelada=1
	 * para novas datas cujo dia (Y-m-d do início) coincide com o de uma
	 * ocorrência cancelada anterior (o horário pode ter mudado).
	 *
	 * Sem transação explícita (a suíte de testes do WP já envolve cada teste em
	 * uma): lê os dias cancelados, apaga as linhas e insere em lote.
	 *
	 * @param int   $evento_id ID do evento.
	 * @param array $datas     Itens ['inicio' => ..., 'fim' => ...].
	 */
	public static function sincronizar( int $evento_id, array $datas ): void {
		global $wpdb;
		$tabela = Instalador::tabela_ocorrencias();

		// Valida tudo antes de qualquer DELETE: dado inválido não toca nas linhas existentes.
		foreach ( $datas as $d ) {
			if ( ! is_array( $d ) || ! self::data_valida( $d['inicio'] ?? null ) || ! self::data_valida( $d['fim'] ?? null ) || $d['fim'] < $d['inicio'] ) {
				throw new \InvalidArgumentException( 'Data de ocorrência inválida.' );
			}
		}

		$cancelados = [];
		foreach ( self::do_evento( $evento_id ) as $o ) {
			if ( (int) $o->cancelada ) {
				$cancelados[ substr( $o->inicio, 0, 10 ) ] = true;
			}
		}

		if ( false === $wpdb->query( $wpdb->prepare( "DELETE FROM {$tabela} WHERE evento_id = %d", $evento_id ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			throw new \RuntimeException( $wpdb->last_error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		foreach ( array_chunk( array_values( $datas ), self::LOTE ) as $lote ) {
			$valores = [];
			foreach ( $lote as $d ) {
				$cancelada = isset( $cancelados[ substr( $d['inicio'], 0, 10 ) ] ) ? 1 : 0;
				$valores[] = $wpdb->prepare( '(%d, %s, %s, %d)', $evento_id, $d['inicio'], $d['fim'], $cancelada );
			}
			if ( false === $wpdb->query( "INSERT INTO {$tabela} (evento_id, inicio, fim, cancelada) VALUES " . implode( ',', $valores ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				throw new \RuntimeException( $wpdb->last_error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}
		}
	}

	/** Valida estritamente o formato Y-m-d H:i:s (round-trip). */
	private static function data_valida( $v ): bool {
		if ( ! is_string( $v ) ) {
			return false;
		}
		$dt = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $v );
		return false !== $dt && $dt->format( 'Y-m-d H:i:s' ) === $v;
	}

	/**
	 * Ocorrências do evento ordenadas por início.
	 *
	 * @param int  $evento_id  ID do evento.
	 * @param bool $so_futuras Só as que ainda não terminaram (fim >= agora, hora local).
	 * @return object[] Objetos {id, evento_id, inicio, fim, cancelada}.
	 */
	public static function do_evento( int $evento_id, bool $so_futuras = false ): array {
		global $wpdb;
		$tabela = Instalador::tabela_ocorrencias();
		$sql    = "SELECT id, evento_id, inicio, fim, cancelada FROM {$tabela} WHERE evento_id = %d";
		$args   = [ $evento_id ];
		if ( $so_futuras ) {
			$sql   .= ' AND fim >= %s';
			$args[] = current_time( 'mysql' );
		}
		$sql .= ' ORDER BY inicio ASC, id ASC';
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** Cancela uma única ocorrência. */
	public static function cancelar( int $ocorrencia_id ): void {
		global $wpdb;
		$wpdb->update( Instalador::tabela_ocorrencias(), [ 'cancelada' => 1 ], [ 'id' => $ocorrencia_id ], [ '%d' ], [ '%d' ] );
	}

	/** Cancela todas as ocorrências do evento e marca _agenda_cancelado. */
	public static function cancelar_serie( int $evento_id ): void {
		global $wpdb;
		$wpdb->update( Instalador::tabela_ocorrencias(), [ 'cancelada' => 1 ], [ 'evento_id' => $evento_id ], [ '%d' ], [ '%d' ] );
		update_post_meta( $evento_id, '_agenda_cancelado', true );
	}

	/**
	 * Maior `fim` entre TODAS as ocorrências do evento (canceladas inclusas),
	 * ou null se o evento não tem ocorrências.
	 */
	public static function ultima_data( int $evento_id ): ?string {
		global $wpdb;
		$tabela = Instalador::tabela_ocorrencias();
		$v      = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(fim) FROM {$tabela} WHERE evento_id = %d", $evento_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $v ? (string) $v : null;
	}

	/** Remove as ocorrências do evento (ligado a before_delete_post). */
	public static function apagar_do_evento( int $evento_id ): void {
		if ( 'agenda_evento' !== get_post_type( $evento_id ) ) {
			return;
		}
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Instalador::tabela_ocorrencias() . ' WHERE evento_id = %d', $evento_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
}
