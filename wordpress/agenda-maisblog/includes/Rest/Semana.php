<?php
namespace MaisBlog\Agenda\Rest;

use MaisBlog\Agenda\Consulta;
use MaisBlog\Agenda\Instalador;
use MaisBlog\Agenda\Log;
use MaisBlog\Agenda\Ocorrencias;

defined( 'ABSPATH' ) || exit;

/**
 * Rota de leitura que alimenta o carrossel semanal do Instagram (bot externo).
 * Exige o papel de curador (agenda_curar); devolve os eventos públicos da janela, uma linha por evento.
 */
final class Semana {

	public const NS = 'agenda/v1';

	/** Janela máxima, em dias corridos (14 dias contando `de` e `ate`). */
	private const MAX_DIAS = 14;

	public static function iniciar(): void {
		add_action( 'rest_api_init', [ self::class, 'rotas' ] );
	}

	public static function pode(): bool {
		return current_user_can( 'agenda_curar' );
	}

	public static function rotas(): void {
		register_rest_route(
			self::NS,
			'/semana',
			[
				'methods'             => 'GET',
				'permission_callback' => [ self::class, 'pode' ],
				'callback'            => [ self::class, 'semana' ],
			]
		);
	}

	private static function data( $v ): ?\DateTimeImmutable {
		if ( ! is_string( $v ) ) {
			return null;
		}
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', $v, wp_timezone() );
		return ( $d && $d->format( 'Y-m-d' ) === $v ) ? $d : null;
	}

	/** Primeira ocorrência não cancelada do evento, em toda a vida dele (Y-m-d). */
	private static function primeira_data( int $evento_id ): ?string {
		global $wpdb;
		$v = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(inicio) FROM ' . Instalador::tabela_ocorrencias() . ' WHERE evento_id = %d AND cancelada = 0', $evento_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $v ? substr( (string) $v, 0, 10 ) : null;
	}

	/** Dia da última ocorrência não cancelada (Y-m-d). Fim à meia-noite exata (evento sem hora de término) conta como o dia anterior. */
	private static function ultima_data( int $evento_id ): ?string {
		global $wpdb;
		$fim = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(fim) FROM ' . Instalador::tabela_ocorrencias() . ' WHERE evento_id = %d AND cancelada = 0', $evento_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! $fim ) {
			return null;
		}
		$fim = (string) $fim;
		$dt  = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $fim, wp_timezone() );
		if ( ! $dt ) {
			return substr( $fim, 0, 10 );
		}
		return ( '00:00:00' === $dt->format( 'H:i:s' ) ? $dt->modify( '-1 second' ) : $dt )->format( 'Y-m-d' );
	}

	public static function semana( \WP_REST_Request $r ) {
		$de  = self::data( $r->get_param( 'de' ) );
		$ate = self::data( $r->get_param( 'ate' ) );
		if ( ! $de || ! $ate ) {
			return new \WP_Error( 'agenda_semana_datas', 'Informe de e ate no formato AAAA-MM-DD.', [ 'status' => 400 ] );
		}
		if ( $de > $ate ) {
			return new \WP_Error( 'agenda_semana_datas', 'A data inicial deve ser anterior ou igual à final.', [ 'status' => 400 ] );
		}
		if ( (int) $de->diff( $ate )->days > self::MAX_DIAS - 1 ) {
			return new \WP_Error( 'agenda_semana_datas', 'A janela máxima é de 14 dias.', [ 'status' => 400 ] );
		}

		$res = Consulta::no_intervalo( [], $de->format( 'Y-m-d' ) . ' 00:00:00', $ate->format( 'Y-m-d' ) . ' 23:59:59', 2000 );
		if ( $res['cortado'] ) {
			Log::registrar( get_current_user_id(), 'semana_cortada', 'evento', 0, [ 'de' => $de->format( 'Y-m-d' ), 'ate' => $ate->format( 'Y-m-d' ), 'total' => $res['total'] ] );
		}

		// O carrossel lista só ocorrências que COMEÇAM na janela (o filtro da consulta usa o fim, então traz as de ontem que acabam à meia-noite).
		$ini_janela = $de->format( 'Y-m-d' ) . ' 00:00:00';
		$eventos    = [];
		foreach ( $res['itens'] as $it ) {
			if ( (string) $it['inicio'] < $ini_janela ) {
				continue;
			}
			$id = (int) $it['evento_id'];
			if ( ! isset( $eventos[ $id ] ) ) {
				$termos = get_the_terms( $id, 'agenda_cidade' );
				$termo  = ( is_array( $termos ) && $termos ) ? reset( $termos ) : null;
				$eventos[ $id ] = [
					'evento_id'      => $id,
					'titulo'         => $it['titulo'],
					'permalink'      => $it['permalink'],
					'cidade'         => $it['cidade'],
					'cidade_slug'    => $termo ? $termo->slug : '',
					'local_nome'     => $it['local_nome'],
					'gratuito'       => $it['gratuito'],
					'preco'          => $it['preco'],
					'categoria_nome' => $it['categoria_nome'],
					'nivel'          => $it['nivel'],
					'capa_url'       => (string) ( get_the_post_thumbnail_url( $id, 'large' ) ?: '' ),
					'primeira_data'  => self::primeira_data( $id ),
					'ultima_data'    => self::ultima_data( $id ),
					'ocorrencias'    => [],
				];
			}
			$eventos[ $id ]['ocorrencias'][] = [ 'inicio' => $it['inicio'], 'fim' => $it['fim'] ];
		}

		return new \WP_REST_Response(
			[
				'de'      => $de->format( 'Y-m-d' ),
				'ate'     => $ate->format( 'Y-m-d' ),
				'cortado' => (bool) $res['cortado'],
				'eventos' => array_values( $eventos ),
			],
			200
		);
	}
}
