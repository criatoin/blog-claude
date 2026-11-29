<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Recorrencia;

/**
 * Fábrica de dados para testes.
 */
final class Fabrica {

	/**
	 * Cria um agenda_evento e devolve o ID.
	 *
	 * Args suportados: titulo (string), status (string, padrão publish),
	 * regra (array: grava _agenda_regra e sincroniza ocorrências),
	 * cidade (slug), categoria (slug), gratuito (bool), cancelado (bool; com regra
	 * também cancela a série, para linhas e meta concordarem), descricao
	 * (post_content), local (título de um agenda_local publicado, criado/reusado).
	 *
	 * @param array $args Argumentos.
	 */
	public static function evento( array $args = [] ): int {
		$id = wp_insert_post(
			[
				'post_type'   => 'agenda_evento',
				'post_status' => $args['status'] ?? 'publish',
				'post_title'  => $args['titulo'] ?? 'Evento de teste',
				'post_content' => $args['descricao'] ?? '',
			]
		);
		if ( ! empty( $args['cidade'] ) ) {
			wp_set_object_terms( $id, $args['cidade'], 'agenda_cidade' );
		}
		if ( ! empty( $args['categoria'] ) ) {
			wp_set_object_terms( $id, $args['categoria'], 'agenda_categoria' );
		}
		if ( isset( $args['gratuito'] ) ) {
			update_post_meta( $id, '_agenda_gratuito', (bool) $args['gratuito'] );
		}
		if ( isset( $args['cancelado'] ) ) {
			update_post_meta( $id, '_agenda_cancelado', (bool) $args['cancelado'] );
		}
		if ( ! empty( $args['local'] ) ) {
			$existente = get_posts( [ 'post_type' => 'agenda_local', 'title' => $args['local'], 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids' ] );
			$local_id  = $existente ? (int) $existente[0] : wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => $args['local'] ] );
			update_post_meta( $id, '_agenda_local_id', $local_id );
		}
		if ( ! empty( $args['regra'] ) ) {
			update_post_meta( $id, '_agenda_regra', $args['regra'] );
			Ocorrencias::sincronizar( $id, Recorrencia::gerar( $args['regra'], wp_timezone() ) );
			if ( ! empty( $args['cancelado'] ) ) {
				Ocorrencias::cancelar_serie( $id );
			}
		}
		return $id;
	}

	/** Grava post_password direto no banco (simula dado legado; o filtro do plugin impede pelo caminho normal). */
	public static function forcar_senha( int $id, string $senha ): void {
		global $wpdb;
		$wpdb->update( $wpdb->posts, [ 'post_password' => $senha ], [ 'ID' => $id ] );
		clean_post_cache( $id );
	}
}
