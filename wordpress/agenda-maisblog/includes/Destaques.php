<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

/**
 * Vitrine do topo da lista e das grades: eventos com destaque regional (todas as cidades) ou de cidade
 * (só quando a cidade do evento é a do filtro). Respeita período, categoria, preço e busca como a lista;
 * só eventos públicos (as mesmas condições de Consulta). O destaque também continua na lista normal.
 */
final class Destaques {

	/** Máximo de destaques no topo (aprovado pelo dono em 09/12/2026); filtro agenda_maisblog_destaques_maximo. */
	public const MAXIMO = 3;

	private const LINHAS_MAX = 200;

	/**
	 * @param array              $f     Filtros da requisição (cidade, categoria, preco, q, periodo, de, ate).
	 * @param \DateTimeImmutable $agora Referência de "hoje" (a ordem do rodízio muda a cada dia).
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

		$dia     = $agora->format( 'Y-m-d' );
		$niveis  = [ 'destaque_regional' => [], 'destaque_cidade' => [] ];
		$vistos  = [];
		foreach ( $linhas as $l ) {
			$id = (int) $l->evento_id;
			if ( isset( $vistos[ $id ] ) ) {
				continue; // uma ocorrência por evento: a primeira (próxima) dentro do filtro.
			}
			$nivel = Patrocinio::nivel_efetivo( $id, $agora );
			if ( ! isset( $niveis[ $nivel ] ) ) {
				continue;
			}
			if ( 'destaque_cidade' === $nivel && ( '' === $cidade || ! has_term( $cidade, 'agenda_cidade', $id ) ) ) {
				continue;
			}
			$vistos[ $id ]      = true;
			$niveis[ $nivel ][] = [ md5( $dia . '|' . $id ), Consulta::item( $l, $agora ) ];
		}

		$saida = [];
		foreach ( $niveis as $lista ) {
			usort( $lista, static fn( array $a, array $b ): int => strcmp( $a[0], $b[0] ) ); // rodízio estável no dia.
			foreach ( $lista as $par ) {
				$saida[] = $par[1];
			}
		}
		$maximo = max( 0, (int) apply_filters( 'agenda_maisblog_destaques_maximo', self::MAXIMO ) );
		return array_slice( $saida, 0, $maximo );
	}
}
