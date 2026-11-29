<?php
namespace MaisBlog\Agenda\Vista;

use MaisBlog\Agenda\Consulta;

defined( 'ABSPATH' ) || exit;

/** Página do local: nome, endereço (sem CEP), mapa e próximos eventos (via Consulta). */
final class LocalVista {

	public static function render( int $id ): string {
		$local = get_post( $id );
		if ( ! $local || 'agenda_local' !== $local->post_type ) {
			return '';
		}
		$cidades = get_the_terms( $id, 'agenda_cidade' );
		$cidade  = ( is_array( $cidades ) && $cidades ) ? reset( $cidades ) : null;
		$end     = Formato::endereco( $id, $cidade ? $cidade->name : '' );

		$html = '<h1 class="agenda__titulo">' . esc_html( get_the_title( $local ) ) . '</h1>';
		if ( '' !== $end['linha'] ) {
			$html .= '<p class="agenda__endereco">' . esc_html( $end['linha'] ) . ' '
				. Formato::link_externo( $end['mapa'], __( 'Ver no mapa', 'agenda-maisblog' ), 'agenda__mapa' ) . '</p>';
		}

		$r     = Consulta::ocorrencias( [ 'local' => $id, 'por_pagina' => 50 ] );
		$html .= '<h2 class="agenda__subtitulo">' . esc_html__( 'Próximos eventos', 'agenda-maisblog' ) . '</h2>';
		$html .= $r['itens']
			? ListaVista::grupos( $r['itens'] )
			: '<p class="agenda__vazio">' . esc_html__( 'Nenhum evento programado neste local.', 'agenda-maisblog' ) . '</p>';
		$voltar = Formato::url_lista( $cidade ? $cidade->slug : null );
		return $html . '<p><a class="agenda__voltar" href="' . esc_url( $voltar ) . '">' . esc_html__( 'Voltar para a agenda', 'agenda-maisblog' ) . '</a></p>';
	}
}
