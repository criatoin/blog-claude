<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

/**
 * Vitrine do topo da lista e das grades (carrossel): eventos com destaque regional (todas as cidades) ou de
 * cidade (só quando a cidade do evento é a do filtro). Respeita período, categoria, preço e busca como a lista;
 * só eventos públicos (as mesmas condições de Consulta). O destaque também continua na lista normal.
 *
 * Sem rodízio (decisão do dono, 09/12/2026): ordem por data, o evento mais próximo primeiro; no mesmo horário,
 * regional antes de cidade e, persistindo o empate, o menor ID. Janela: o destaque aparece a partir de
 * DIAS_ANTES dias antes da próxima data do evento (ou de "Começa em", se preenchido) e vai até a última data
 * ou até "Vale até" (esta parte vem de Patrocinio::nivel_efetivo).
 */
final class Destaques {

	/** Teto técnico de slides no carrossel; filtro agenda_maisblog_destaques_maximo. */
	public const MAXIMO = 10;

	/** Dias de antecedência da janela; filtro agenda_maisblog_destaque_dias_antes. */
	public const DIAS_ANTES = 30;

	private const LINHAS_MAX = 200;

	/**
	 * @param array              $f     Filtros da requisição (cidade, categoria, preco, q, periodo, de, ate).
	 * @param \DateTimeImmutable $agora Referência de "hoje" (janela e validade).
	 * @return array Itens no formato de Consulta::item(), uma ocorrência por evento (a próxima dentro do filtro).
	 */
	public static function para( array $f, \DateTimeImmutable $agora ): array {
		global $wpdb;
		$agora = $agora->setTimezone( wp_timezone() );
		[ $ini, $fim ] = Periodo::intervalo(
			(string) ( $f['periodo'] ?? 'proximos' ),
			$agora,
			isset( $f['de'] ) ? (string) $f['de'] : null,
			isset( $f['ate'] ) ? (string) $f['ate'] : null
		);
		$cidade = isset( $f['cidade'] ) && isset( Tipos::CIDADES[ $f['cidade'] ] ) ? (string) $f['cidade'] : '';

		// O destaque regional ignora a cidade do filtro; a de cidade é conferida abaixo.
		$where = Consulta::condicoes( array_diff_key( $f, [ 'cidade' => 1, 'local' => 1 ] ), $ini, $fim );
		if ( null === $where ) {
			return [];
		}
		$where[] = $wpdb->prepare( "EXISTS (SELECT 1 FROM {$wpdb->postmeta} mn WHERE mn.post_id = p.ID AND mn.meta_key = %s AND mn.meta_value IN ('destaque_regional', 'destaque_cidade'))", '_agenda_nivel_patrocinio' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$linhas = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT o.id, o.evento_id, o.inicio, o.fim, o.cancelada, p.post_title FROM ' . Instalador::tabela_ocorrencias() . " o INNER JOIN {$wpdb->posts} p ON p.ID = o.evento_id WHERE " . implode( ' AND ', $where ) . ' ORDER BY o.inicio ASC, o.id ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::LINHAS_MAX
			)
		);

		$achados = [];
		$vistos  = [];
		foreach ( $linhas as $l ) {
			$id = (int) $l->evento_id;
			if ( isset( $vistos[ $id ] ) ) {
				continue; // uma ocorrência por evento: a primeira (próxima) dentro do filtro.
			}
			$nivel = Patrocinio::nivel_efetivo( $id, $agora );
			if ( ! in_array( $nivel, [ 'destaque_regional', 'destaque_cidade' ], true ) ) {
				continue;
			}
			if ( 'destaque_cidade' === $nivel && ( '' === $cidade || ! has_term( $cidade, 'agenda_cidade', $id ) ) ) {
				continue;
			}
			if ( ! self::na_janela( $id, $agora ) ) {
				continue;
			}
			$vistos[ $id ] = true;
			$achados[]     = [ (string) $l->inicio, 'destaque_regional' === $nivel ? 0 : 1, $id, Consulta::item( $l, $agora ) ];
		}

		// Data da ocorrência, depois regional antes de cidade, depois o ID do evento.
		usort(
			$achados,
			static fn( array $a, array $b ): int => [ $a[0], $a[1], $a[2] ] <=> [ $b[0], $b[1], $b[2] ]
		);
		$saida  = array_column( $achados, 3 );
		$maximo = max( 0, (int) apply_filters( 'agenda_maisblog_destaques_maximo', self::MAXIMO ) );
		return array_slice( $saida, 0, $maximo );
	}

	/**
	 * O evento está na janela da vitrine? Começa em "Começa em" (_agenda_patrocinio_de, se válida) ou N dias
	 * antes da próxima ocorrência não cancelada que ainda não terminou. Sem ocorrência futura: false.
	 * O fim (Vale até, última data) é decidido por nivel_efetivo() e pela consulta.
	 */
	public static function na_janela( int $evento_id, \DateTimeImmutable $agora ): bool {
		global $wpdb;
		$agora = $agora->setTimezone( wp_timezone() );
		$proxima = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT MIN(inicio) FROM ' . Instalador::tabela_ocorrencias() . ' WHERE evento_id = %d AND cancelada = 0 AND fim >= %s', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$evento_id,
				$agora->format( 'Y-m-d H:i:s' )
			)
		);
		if ( ! $proxima ) {
			return false;
		}
		$hoje = $agora->format( 'Y-m-d' );
		$de   = (string) get_post_meta( $evento_id, '_agenda_patrocinio_de', true );
		$d    = \DateTimeImmutable::createFromFormat( '!Y-m-d', $de );
		if ( $d && $d->format( 'Y-m-d' ) === $de ) {
			return $hoje >= $de;
		}
		$dias = max( 0, (int) apply_filters( 'agenda_maisblog_destaque_dias_antes', self::DIAS_ANTES ) );
		$data = \DateTimeImmutable::createFromFormat( '!Y-m-d', substr( (string) $proxima, 0, 10 ) );
		return $data && $hoje >= $data->modify( "-{$dias} days" )->format( 'Y-m-d' );
	}
}
