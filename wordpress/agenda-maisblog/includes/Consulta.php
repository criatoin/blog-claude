<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

/**
 * ÚNICO caminho de leitura pública de eventos/ocorrências.
 * Só `post_status = publish` do tipo `agenda_evento` sai daqui.
 */
final class Consulta {

	private const POR_PAGINA_PADRAO = 20;
	private const POR_PAGINA_MAX    = 100;

	/**
	 * @param array $f Filtros: cidade, categoria (slugs), periodo, de, ate, preco (gratuito|pago),
	 *                 q, pagina, por_pagina, agora (\DateTimeImmutable; normalizado ao fuso do site),
	 *                 local (ID de agenda_local: só eventos desse local).
	 * @return array{itens: array, total: int}
	 */
	public static function ocorrencias( array $f ): array {
		global $wpdb;
		$vazio = [ 'itens' => [], 'total' => 0 ];

		$agora = ( $f['agora'] ?? null ) instanceof \DateTimeImmutable ? $f['agora']->setTimezone( wp_timezone() ) : new \DateTimeImmutable( 'now', wp_timezone() );
		[ $ini, $fim ] = Periodo::intervalo(
			(string) ( $f['periodo'] ?? 'proximos' ),
			$agora,
			isset( $f['de'] ) ? (string) $f['de'] : null,
			isset( $f['ate'] ) ? (string) $f['ate'] : null
		);

		$where = self::condicoes( $f, $ini, $fim );
		if ( null === $where ) {
			return $vazio; // Slug desconhecido ou local inválido ⇒ nada (nunca "ignorar o filtro").
		}
		$o = Instalador::tabela_ocorrencias();

		$from  = "FROM {$o} o INNER JOIN {$wpdb->posts} p ON p.ID = o.evento_id WHERE " . implode( ' AND ', $where );
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) {$from}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 0 === $total ) {
			return $vazio;
		}

		$por_pagina = max( 1, min( self::POR_PAGINA_MAX, (int) ( $f['por_pagina'] ?? self::POR_PAGINA_PADRAO ) ) );
		$pagina     = max( 1, (int) ( $f['pagina'] ?? 1 ) );
		$linhas     = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.id, o.evento_id, o.inicio, o.fim, o.cancelada, p.post_title {$from} ORDER BY o.inicio ASC, o.id ASC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$por_pagina,
				( $pagina - 1 ) * $por_pagina
			)
		);

		$itens = [];
		foreach ( (array) $linhas as $l ) {
			$itens[] = self::item( $l, $agora );
		}
		return [ 'itens' => $itens, 'total' => $total ];
	}

	/**
	 * Fragmentos de WHERE (já preparados) dos eventos públicos que tocam [$ini, $fim], com os filtros
	 * cidade, categoria, local, preco e q. null = filtro impossível ⇒ resultado vazio.
	 *
	 * @internal Só Consulta, Calendario e Destaques usam. Ignora periodo, de, ate e pagina.
	 *
	 * @param array  $f   Filtros.
	 * @param string $ini 'Y-m-d H:i:s'.
	 * @param string $fim 'Y-m-d H:i:s'.
	 * @return string[]|null
	 */
	public static function condicoes( array $f, string $ini, string $fim ): ?array {
		global $wpdb;
		// Cada fragmento de WHERE é construído e preparado uma única vez; COUNT e SELECT o reutilizam.
		$where = [
			$wpdb->prepare( 'p.post_type = %s', 'agenda_evento' ),
			$wpdb->prepare( 'p.post_status = %s', 'publish' ),
			"p.post_password = ''",
			'o.cancelada = 0',
			$wpdb->prepare( "NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} mc WHERE mc.post_id = p.ID AND mc.meta_key = %s AND mc.meta_value NOT IN ('', '0'))", '_agenda_cancelado' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( 'o.fim >= %s AND o.inicio <= %s', $ini, $fim ),
		];

		foreach ( [ 'cidade' => 'agenda_cidade', 'categoria' => 'agenda_categoria' ] as $chave => $taxonomia ) {
			if ( empty( $f[ $chave ] ) ) {
				continue;
			}
			$termo = get_term_by( 'slug', sanitize_title( (string) $f[ $chave ] ), $taxonomia );
			if ( ! $termo ) {
				return null; // Slug desconhecido ⇒ nada (nunca "ignorar o filtro").
			}
			$where[] = $wpdb->prepare( "EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr WHERE tr.object_id = p.ID AND tr.term_taxonomy_id = %d)", $termo->term_taxonomy_id ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		if ( isset( $f['local'] ) ) {
			$local_id = (int) $f['local'];
			if ( $local_id <= 0 ) {
				return null;
			}
			$where[] = $wpdb->prepare( "EXISTS (SELECT 1 FROM {$wpdb->postmeta} ml WHERE ml.post_id = p.ID AND ml.meta_key = %s AND ml.meta_value = %s)", '_agenda_local_id', (string) $local_id ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		if ( isset( $f['preco'] ) && in_array( $f['preco'], [ 'gratuito', 'pago' ], true ) ) {
			$gratis  = $wpdb->prepare( "EXISTS (SELECT 1 FROM {$wpdb->postmeta} mg WHERE mg.post_id = p.ID AND mg.meta_key = %s AND mg.meta_value = '1')", '_agenda_gratuito' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$where[] = 'gratuito' === $f['preco'] ? $gratis : "NOT {$gratis}";
		}

		$q = isset( $f['q'] ) ? trim( (string) $f['q'] ) : '';
		if ( '' !== $q ) {
			// Colunas em utf8mb4_unicode_520_ci (wp-env): já insensível a caixa e acento.
			$like    = '%' . $wpdb->esc_like( $q ) . '%';
			$where[] = $wpdb->prepare( '(p.post_title LIKE %s OR p.post_content LIKE %s)', $like, $like );
		}

		return $where;
	}

	/**
	 * Ocorrências públicas dentro de [$ini, $fim] (para as grades de calendário), sem paginação.
	 * Mesmos filtros de ocorrencias(); ignora periodo, de, ate e pagina.
	 *
	 * @return array{itens: array, total: int, cortado: bool}
	 */
	public static function no_intervalo( array $f, string $ini, string $fim, int $limite = 500 ): array {
		global $wpdb;
		$vazio = [ 'itens' => [], 'total' => 0, 'cortado' => false ];
		$where = self::condicoes( $f, $ini, $fim );
		if ( null === $where ) {
			return $vazio;
		}
		$limite = max( 1, $limite );
		$from   = 'FROM ' . Instalador::tabela_ocorrencias() . " o INNER JOIN {$wpdb->posts} p ON p.ID = o.evento_id WHERE " . implode( ' AND ', $where );
		$total  = (int) $wpdb->get_var( "SELECT COUNT(*) {$from}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 0 === $total ) {
			return $vazio;
		}
		$linhas = $wpdb->get_results( $wpdb->prepare( "SELECT o.id, o.evento_id, o.inicio, o.fim, o.cancelada, p.post_title {$from} ORDER BY o.inicio ASC, o.id ASC LIMIT %d", $limite ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$itens  = [];
		foreach ( (array) $linhas as $l ) {
			$itens[] = self::item( $l, ( $f['agora'] ?? null ) instanceof \DateTimeImmutable ? $f['agora'] : null );
		}
		return [ 'itens' => $itens, 'total' => $total, 'cortado' => $total > $limite ];
	}

	/** Página do evento acessível: publicado (cancelado e encerrado inclusos). */
	public static function evento_visivel( int $evento_id ): bool {
		$post = $evento_id > 0 ? get_post( $evento_id ) : null;
		return $post && 'agenda_evento' === $post->post_type && 'publish' === $post->post_status && '' === (string) $post->post_password;
	}

	/** @internal Monta o item público de uma linha (ocorrência + post). $agora define a validade do patrocínio. */
	public static function item( object $l, ?\DateTimeImmutable $agora = null ): array {
		$id     = (int) $l->evento_id;
		$cidade = get_the_terms( $id, 'agenda_cidade' );
		$local  = get_post( (int) get_post_meta( $id, '_agenda_local_id', true ) );
		$cats   = get_the_terms( $id, 'agenda_categoria' );
		$cat    = ( is_array( $cats ) && $cats ) ? reset( $cats ) : null;
		$nivel  = Patrocinio::nivel_efetivo( $id, $agora ?? new \DateTimeImmutable( 'now', wp_timezone() ) );

		return [
			'ocorrencia_id' => (int) $l->id,
			'evento_id'     => $id,
			'inicio'        => $l->inicio,
			'fim'           => $l->fim,
			'cancelada'     => (bool) (int) $l->cancelada,
			'titulo'        => $l->post_title,
			'permalink'     => get_permalink( $id ),
			'cidade'        => ( is_array( $cidade ) && $cidade ) ? reset( $cidade )->name : '',
			'local_nome'    => ( $local && 'agenda_local' === $local->post_type && 'publish' === $local->post_status ) ? $local->post_title : '',
			'gratuito'      => '1' === (string) get_post_meta( $id, '_agenda_gratuito', true ),
			'preco'         => (string) get_post_meta( $id, '_agenda_preco', true ),
			'capa_url'      => (string) get_the_post_thumbnail_url( $id, 'medium_large' ),
			'categoria'     => $cat ? $cat->slug : '',
			'categoria_nome' => $cat ? $cat->name : '',
			'dia'           => substr( (string) $l->inicio, 0, 10 ),
			'nivel'         => $nivel,
			'patrocinado'   => 'nenhum' !== $nivel,
		];
	}
}
