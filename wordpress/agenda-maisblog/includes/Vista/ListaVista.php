<?php
namespace MaisBlog\Agenda\Vista;

use MaisBlog\Agenda\Consulta;
use MaisBlog\Agenda\Tipos;

defined( 'ABSPATH' ) || exit;

/** Miolo da lista pública (filtros, grupos por dia, paginação). Lê só via Consulta. */
final class ListaVista {

	public const POR_PAGINA = 20;

	public static function render( array $f ): string {
		$cidade = isset( $f['cidade'] ) && isset( Tipos::CIDADES[ $f['cidade'] ] ) ? (string) $f['cidade'] : null;
		$pp     = max( 1, min( 100, (int) ( $f['por_pagina'] ?? self::POR_PAGINA ) ) );
		$pagina = max( 1, (int) ( $f['pagina'] ?? 1 ) );
		$r      = Consulta::ocorrencias( $f + [ 'por_pagina' => $pp ] );

		$titulo = $cidade ? sprintf( /* translators: %s: cidade */ __( 'Agenda de %s', 'agenda-maisblog' ), Tipos::CIDADES[ $cidade ] ) : __( 'Agenda', 'agenda-maisblog' );
		$html   = '<h1 class="agenda__titulo">' . esc_html( $titulo ) . '</h1>';
		$html  .= Formato::parte( 'filtros', [ 'f' => $f, 'cidade' => $cidade ] );

		if ( 0 === $r['total'] ) {
			return $html . '<div class="agenda__vazio"><p>' . esc_html__( 'Nenhum evento encontrado para esse filtro.', 'agenda-maisblog' ) . '</p>'
				. '<p><a href="' . esc_url( Formato::url_lista( null ) ) . '">' . esc_html__( 'Ver todos os eventos', 'agenda-maisblog' ) . '</a></p></div>';
		}

		$html .= '<p class="agenda__contagem">' . esc_html( sprintf( /* translators: %d: total */ _n( '%d evento encontrado', '%d eventos encontrados', $r['total'], 'agenda-maisblog' ), $r['total'] ) ) . '</p>';
		$html .= self::grupos( $r['itens'] );
		return $html . self::paginacao( $f, $cidade, $pagina, (int) ceil( $r['total'] / $pp ) );
	}

	/** Cards agrupados por dia (itens já ordenados por início). */
	public static function grupos( array $itens ): string {
		$por_dia = [];
		foreach ( $itens as $item ) {
			$por_dia[ substr( $item['inicio'], 0, 10 ) ][] = $item;
		}
		$html = '';
		foreach ( $por_dia as $dia => $do_dia ) {
			$html .= '<section class="agenda__grupo"><h2 class="agenda__dia">' . esc_html( Formato::dia_extenso( (string) $dia ) ) . '</h2><div class="agenda__cards">';
			foreach ( $do_dia as $item ) {
				$html .= Formato::parte( 'card', [ 'item' => $item ] );
			}
			$html .= '</div></section>';
		}
		return $html;
	}

	private static function paginacao( array $f, ?string $cidade, int $pagina, int $paginas ): string {
		if ( $paginas <= 1 ) {
			return '';
		}
		$link = static fn( int $n ): string => esc_url( Formato::url_lista( $cidade, array_merge( $f, [ 'pagina' => $n ] ) ) );
		$html = '<nav class="agenda__paginacao" aria-label="' . esc_attr__( 'Paginação', 'agenda-maisblog' ) . '">';
		if ( $pagina > 1 ) {
			$html .= '<a rel="prev" href="' . $link( $pagina - 1 ) . '">' . esc_html__( 'Anterior', 'agenda-maisblog' ) . '</a> ';
		}
		$html .= '<span>' . esc_html( sprintf( /* translators: 1: página atual, 2: total */ __( 'Página %1$d de %2$d', 'agenda-maisblog' ), $pagina, $paginas ) ) . '</span>';
		if ( $pagina < $paginas ) {
			$html .= ' <a rel="next" href="' . $link( $pagina + 1 ) . '">' . esc_html__( 'Próxima', 'agenda-maisblog' ) . '</a>';
		}
		return $html . '</nav>';
	}
}
