<?php
namespace MaisBlog\Agenda\Vista;

use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Consulta;
use MaisBlog\Agenda\Destaques;
use MaisBlog\Agenda\Tipos;

defined( 'ABSPATH' ) || exit;

/** Miolo da lista pública (filtros, grupos por dia, paginação). Lê só via Consulta. */
final class ListaVista {

	public const POR_PAGINA = 20;

	/**
	 * Script mínimo: marca o <main> com agenda--js antes de pintar, para o CSS esconder o painel de filtros no celular
	 * sem piscar. O conteúdo é estático (cache não importa); sem JS o formulário de filtros fica sempre visível.
	 */
	private static function marca_js(): string {
		return '<script>(function(){var s=document.currentScript,m=s&&s.closest?s.closest("main"):null;if(m){m.classList.add("agenda--js");}}());</script>';
	}

	public static function render( array $f ): string {
		return self::marca_js() . self::miolo( $f );
	}

	private static function miolo( array $f ): string {
		$cidade = isset( $f['cidade'] ) && isset( Tipos::CIDADES[ $f['cidade'] ] ) ? (string) $f['cidade'] : null;
		$pp     = max( 1, min( 100, (int) ( $f['por_pagina'] ?? self::POR_PAGINA ) ) );
		$pagina = max( 1, (int) ( $f['pagina'] ?? 1 ) );
		$visao  = (string) ( $f['visao'] ?? 'lista' );
		$calendario = in_array( $visao, [ 'mes', 'semana' ], true );
		if ( $calendario ) {
			$titulo = $cidade ? sprintf( /* translators: %s: cidade */ __( 'Agenda de %s', 'agenda-maisblog' ), Tipos::CIDADES[ $cidade ] ) : __( 'Agenda', 'agenda-maisblog' );
			return self::topo( $titulo )
				. Formato::parte( 'filtros', [ 'f' => $f, 'cidade' => $cidade ] )
				. self::destaques( $f )
				. ( 'mes' === $visao ? CalendarioVista::mes( $f ) : CalendarioVista::semana( $f ) )
				. self::chamada();
		}
		// visao, mes e semana só dizem como mostrar: nunca vão para Consulta.
		$r      = Consulta::ocorrencias( array_diff_key( $f, [ 'visao' => 1, 'mes' => 1, 'semana' => 1 ] ) + [ 'por_pagina' => $pp ] );

		$titulo = $cidade ? sprintf( /* translators: %s: cidade */ __( 'Agenda de %s', 'agenda-maisblog' ), Tipos::CIDADES[ $cidade ] ) : __( 'Agenda', 'agenda-maisblog' );
		$html   = self::topo( $titulo );
		$html  .= Formato::parte( 'filtros', [ 'f' => $f, 'cidade' => $cidade ] );
		$html  .= self::destaques( $f );
		$html  .= Formato::parte( 'semana', [ 'f' => $f, 'cidade' => $cidade, 'hoje' => self::hoje( $f ) ] );

		if ( 0 === $r['total'] ) {
			return $html . '<div class="agenda__vazio"><p>' . esc_html__( 'Nenhum evento encontrado para esse filtro.', 'agenda-maisblog' ) . '</p>'
				. '<p><a href="' . esc_url( Formato::url_lista( null ) ) . '">' . esc_html__( 'Ver todos os eventos', 'agenda-maisblog' ) . '</a></p></div>'
				. self::chamada();
		}

		$html .= '<p class="agenda__contagem">' . esc_html( sprintf( /* translators: %d: total */ _n( '%d evento encontrado', '%d eventos encontrados', $r['total'], 'agenda-maisblog' ), $r['total'] ) ) . '</p>';
		$html .= self::grupos( $r['itens'], self::chamada() ); // a faixa entra depois do 3º card (ou no fim, se houver menos).
		return $html . self::paginacao( $f, $cidade, $pagina, (int) ceil( $r['total'] / $pp ) );
	}

	/** Linha do título: "Agenda" à esquerda e o link pequeno de divulgar à direita (quebra para baixo se não couber). */
	private static function topo( string $titulo ): string {
		return '<div class="agenda__titulo-linha"><h1 class="agenda__titulo">' . esc_html( $titulo ) . '</h1>'
			. '<a class="agenda__titulo-acao" href="' . esc_url( Links::enviar() ) . '"><span class="agenda__titulo-acao-mais" aria-hidden="true">+</span> ' . esc_html__( 'Divulgar', 'agenda-maisblog' ) . '<span class="agenda__titulo-acao-resto"> ' . esc_html__( 'evento', 'agenda-maisblog' ) . '</span></a></div>';
	}

	/** Convite aberto: qualquer pessoa envia um evento (entra com código por e-mail) e a curadoria aprova. */
	private static function chamada(): string {
		return '<div class="agenda__chamada"><p class="agenda__chamada-texto"><strong>' . esc_html__( 'Vai rolar um evento na região?', 'agenda-maisblog' ) . '</strong>'
			. '<span>' . esc_html__( 'Divulgar evento gratuito é grátis.', 'agenda-maisblog' ) . '</span></p>'
			. '<p class="agenda__chamada-acoes"><a class="agenda__botao" href="' . esc_url( Links::enviar() ) . '">' . esc_html__( 'Divulgue grátis na agenda', 'agenda-maisblog' ) . '</a>'
			. '<a class="agenda__chamada-link" href="' . esc_url( Links::como_divulgar() ) . '">' . esc_html__( 'Como funciona', 'agenda-maisblog' ) . ' <span aria-hidden="true">→</span></a></p></div>';
	}

	/** Vitrine do topo (destaque regional e de cidade); some quando nenhum casa com os filtros. */
	private static function destaques( array $f ): string {
		$agora = ( $f['agora'] ?? null ) instanceof \DateTimeImmutable ? $f['agora'] : new \DateTimeImmutable( 'now', wp_timezone() );
		return Formato::parte( 'destaque', [ 'itens' => Destaques::para( array_diff_key( $f, [ 'visao' => 1, 'mes' => 1, 'semana' => 1, 'pagina' => 1 ] ), $agora ) ] );
	}

	/** Hoje (Y-m-d) no fuso do site; `agora` dos filtros existe para os testes. */
	private static function hoje( array $f ): string {
		$agora = ( $f['agora'] ?? null ) instanceof \DateTimeImmutable ? $f['agora']->setTimezone( wp_timezone() ) : new \DateTimeImmutable( 'now', wp_timezone() );
		return $agora->format( 'Y-m-d' );
	}

	/**
	 * Cards agrupados por dia (itens já ordenados por início). $apos_terceiro (HTML pronto) entra entre os grupos,
	 * depois do grupo que contém o 3º card; com 3 cards ou menos, entra no fim. Vazio = não insere nada.
	 */
	public static function grupos( array $itens, string $apos_terceiro = '' ): string {
		$por_dia = [];
		foreach ( $itens as $item ) {
			$por_dia[ substr( $item['inicio'], 0, 10 ) ][] = $item;
		}
		$html     = '';
		$contados = 0;
		$inserido = '' === $apos_terceiro;
		foreach ( $por_dia as $dia => $do_dia ) {
			$html .= '<section class="agenda__grupo"><h2 class="agenda__dia">' . esc_html( Formato::dia_extenso( (string) $dia ) ) . '</h2><div class="agenda__cards">';
			foreach ( $do_dia as $item ) {
				$html .= Formato::parte( 'card', [ 'item' => $item ] );
			}
			$html .= '</div></section>';
			$contados += count( $do_dia );
			if ( ! $inserido && $contados >= 3 ) {
				$html    .= $apos_terceiro;
				$inserido = true;
			}
		}
		return $inserido ? $html : $html . $apos_terceiro;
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
