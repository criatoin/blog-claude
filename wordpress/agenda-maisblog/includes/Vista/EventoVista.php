<?php
namespace MaisBlog\Agenda\Vista;

use MaisBlog\Agenda\Ics;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Patrocinio;

defined( 'ABSPATH' ) || exit;

/** Página do evento. A visibilidade é decidida antes (Publico::bloquear_nao_publicado). */
final class EventoVista {

	public static function render( int $id ): string {
		$ev = get_post( $id );
		if ( ! $ev || 'agenda_evento' !== $ev->post_type ) {
			return '';
		}
		$meta      = static fn( string $k ): string => trim( (string) get_post_meta( $id, $k, true ) );
		$cancelado = '' !== $meta( '_agenda_cancelado' ) && '0' !== $meta( '_agenda_cancelado' );
		$encerrado = '' !== $meta( '_agenda_encerrado' ) && '0' !== $meta( '_agenda_encerrado' );

		$cidades = get_the_terms( $id, 'agenda_cidade' );
		$cidade  = ( is_array( $cidades ) && $cidades ) ? reset( $cidades ) : null;

		$html = self::bloco_de_data( $id );
		$html .= '<h1 class="agenda__titulo">' . esc_html( get_the_title( $ev ) ) . '</h1>';
		if ( 'nenhum' !== Patrocinio::nivel_efetivo( $id, new \DateTimeImmutable( 'now', wp_timezone() ) ) ) {
			$html .= '<p><span class="agenda__selo agenda__selo--patrocinado">' . esc_html__( 'Patrocinado', 'agenda-maisblog' ) . '</span></p>';
		}
		if ( $cancelado ) {
			$html .= '<p><span class="agenda__selo agenda__selo--cancelado">' . esc_html__( 'Cancelado', 'agenda-maisblog' ) . '</span></p>';
		}
		if ( $encerrado ) {
			$html .= '<p><span class="agenda__selo agenda__selo--encerrado">' . esc_html__( 'Encerrado', 'agenda-maisblog' ) . '</span></p>';
		}

		$html .= self::imagens( $id, $ev );
		$html .= self::acoes( $id, $ev );
		$html .= '<div class="agenda__descricao">' . wpautop( esc_html( $ev->post_content ) ) . '</div>';
		$html .= self::datas( $id );
		$html .= self::local( $id, $cidade ? $cidade->name : '' );
		$html .= self::preco_e_links( $meta );

		$voltar = Formato::url_lista( $cidade ? $cidade->slug : null );
		return $html . '<p><a class="agenda__voltar" href="' . esc_url( $voltar ) . '">' . esc_html__( 'Voltar para a agenda', 'agenda-maisblog' ) . '</a></p>';
	}

	/** Bloco de data grande da próxima data (ou da última, se já passou). */
	private static function bloco_de_data( int $id ): string {
		$futuras = Ocorrencias::do_evento( $id, true );
		$lista   = $futuras ? array_values( array_filter( $futuras, static fn( $o ) => ! (int) $o->cancelada ) ) : [];
		$todas   = Ocorrencias::do_evento( $id );
		$o       = $lista ? $lista[0] : ( $todas ? end( $todas ) : null );
		if ( ! $o ) {
			return '';
		}
		return '<p class="agenda__bloco-data"><small>' . esc_html( Formato::mes_curto( $o->inicio ) ) . '</small><strong>' . esc_html( Formato::dia_do_mes( $o->inicio ) ) . '</strong></p>';
	}

	/** "Adicionar ao calendário" (só com data futura) e compartilhar (WhatsApp; copiar link só com JavaScript). */
	private static function acoes( int $id, \WP_Post $ev ): string {
		$permalink = (string) get_permalink( $id );
		$titulo    = html_entity_decode( wp_strip_all_tags( $ev->post_title ), ENT_QUOTES, 'UTF-8' );
		$zap       = 'https://wa.me/?text=' . rawurlencode( $titulo . ' ' . $permalink );
		$html      = '<p class="agenda__acoes">';
		if ( null !== Ics::evento( $id, new \DateTimeImmutable( 'now', wp_timezone() ) ) ) {
			$html .= '<a class="agenda__botao" href="' . esc_url( Ics::url( $id ) ) . '">' . esc_html__( 'Adicionar ao calendário', 'agenda-maisblog' ) . '</a> ';
		}
		$html .= '<a class="agenda__botao agenda__botao--claro" href="' . esc_url( $zap ) . '" rel="noopener" target="_blank">' . esc_html__( 'Compartilhar no WhatsApp', 'agenda-maisblog' ) . '</a> ';
		$html .= '<button type="button" class="agenda__botao agenda__botao--claro" hidden data-agenda-copiar="' . esc_attr( $permalink ) . '" data-agenda-copiado="' . esc_attr__( 'Link copiado!', 'agenda-maisblog' ) . '">' . esc_html__( 'Copiar link', 'agenda-maisblog' ) . '</button>';
		return $html . '</p>';
	}

	private static function imagens( int $id, \WP_Post $ev ): string {
		$html = '';
		if ( has_post_thumbnail( $ev ) ) {
			$html .= '<div class="agenda__capa">' . get_the_post_thumbnail( $ev, 'large', [ 'alt' => get_the_title( $ev ), 'loading' => 'lazy' ] ) . '</div>';
		}
		$galeria = get_post_meta( $id, '_agenda_galeria', true );
		$ids     = is_array( $galeria ) ? array_slice( array_filter( array_map( 'intval', $galeria ) ), 0, 4 ) : [];
		$fotos   = '';
		foreach ( $ids as $anexo ) {
			$fotos .= wp_get_attachment_image( $anexo, 'medium_large', false, [ 'loading' => 'lazy' ] );
		}
		return $html . ( '' !== $fotos ? '<div class="agenda__galeria">' . $fotos . '</div>' : '' );
	}

	private static function datas( int $id ): string {
		$futuras = Ocorrencias::do_evento( $id, true );
		$passado = ! $futuras;
		$lista   = $passado ? Ocorrencias::do_evento( $id ) : $futuras;
		if ( ! $lista ) {
			return '';
		}
		$html = '<h2 class="agenda__subtitulo">' . esc_html__( 'Datas', 'agenda-maisblog' ) . '</h2><ul class="agenda__datas">';
		foreach ( $lista as $o ) {
			$txt = Formato::dia_curto( $o->inicio ) . ' · ' . Formato::horario( $o->inicio, $o->fim );
			if ( (int) $o->cancelada ) {
				$html .= '<li><s>' . esc_html( $txt ) . '</s> <span class="agenda__selo agenda__selo--cancelado">' . esc_html__( 'Cancelada', 'agenda-maisblog' ) . '</span></li>';
			} else {
				$html .= '<li>' . esc_html( $txt ) . ( $passado ? ' <span class="agenda__selo agenda__selo--encerrado">' . esc_html__( 'Encerrado', 'agenda-maisblog' ) . '</span>' : '' ) . '</li>';
			}
		}
		return $html . '</ul>';
	}

	private static function local( int $id, string $cidade_evento ): string {
		$local = get_post( (int) get_post_meta( $id, '_agenda_local_id', true ) );
		if ( ! $local || 'agenda_local' !== $local->post_type || 'publish' !== $local->post_status || '' !== (string) $local->post_password ) {
			return '';
		}
		$cidades = get_the_terms( $local->ID, 'agenda_cidade' );
		$cidade  = ( is_array( $cidades ) && $cidades ) ? reset( $cidades )->name : $cidade_evento;
		$end     = Formato::endereco( $local->ID, $cidade );

		$html = '<h2 class="agenda__subtitulo">' . esc_html__( 'Local', 'agenda-maisblog' ) . '</h2>'
			. '<p class="agenda__local"><a href="' . esc_url( (string) get_permalink( $local ) ) . '">' . esc_html( get_the_title( $local ) ) . '</a></p>';
		if ( '' !== $end['linha'] ) {
			$html .= '<p class="agenda__endereco">' . esc_html( $end['linha'] ) . ' '
				. Formato::link_externo( $end['mapa'], __( 'Ver no mapa', 'agenda-maisblog' ), 'agenda__mapa' ) . '</p>';
		}
		return $html;
	}

	private static function preco_e_links( callable $meta ): string {
		$html = '';
		if ( '1' === $meta( '_agenda_gratuito' ) ) {
			$html .= '<p class="agenda__preco"><span class="agenda__selo agenda__selo--gratuito">' . esc_html__( 'Gratuito', 'agenda-maisblog' ) . '</span></p>';
		} elseif ( '' !== $meta( '_agenda_preco' ) ) {
			$html .= '<p class="agenda__preco">' . esc_html( $meta( '_agenda_preco' ) ) . '</p>';
		}
		$html .= Formato::link_externo( $meta( '_agenda_link_ingresso' ), __( 'Comprar ingresso', 'agenda-maisblog' ), 'agenda__ingresso' );

		$class = $meta( '_agenda_classificacao' );
		if ( '' !== $class ) {
			$rotulo = 'livre' === $class ? __( 'Livre', 'agenda-maisblog' ) : sprintf( /* translators: %s: idade */ __( '%s anos', 'agenda-maisblog' ), $class );
			$html  .= '<p class="agenda__classificacao">' . esc_html__( 'Classificação:', 'agenda-maisblog' ) . ' ' . esc_html( $rotulo ) . '</p>';
		}
		$links = array_filter(
			[
				Formato::link_externo( $meta( '_agenda_instagram' ), __( 'Instagram', 'agenda-maisblog' ) ),
				Formato::link_externo( $meta( '_agenda_site' ), __( 'Site', 'agenda-maisblog' ) ),
			]
		);
		return $html . ( $links ? '<p class="agenda__links">' . implode( ' · ', $links ) . '</p>' : '' );
	}
}
