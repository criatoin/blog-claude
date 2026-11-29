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
	 * cidade (slug), categoria (slug), gratuito (bool), cancelado (bool).
	 *
	 * @param array $args Argumentos.
	 */
	public static function evento( array $args = [] ): int {
		$id = wp_insert_post(
			[
				'post_type'   => 'agenda_evento',
				'post_status' => $args['status'] ?? 'publish',
				'post_title'  => $args['titulo'] ?? 'Evento de teste',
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
		if ( ! empty( $args['regra'] ) ) {
			update_post_meta( $id, '_agenda_regra', $args['regra'] );
			Ocorrencias::sincronizar( $id, Recorrencia::gerar( $args['regra'], wp_timezone() ) );
		}
		return $id;
	}
}
