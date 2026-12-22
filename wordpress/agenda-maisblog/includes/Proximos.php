<?php
namespace MaisBlog\Agenda;

use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Vista\Formato;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode [agenda_proximos] para páginas do site (a home do blog): os próximos eventos da agenda em cards.
 * Atributos: quantidade (1 a 8, padrão 3; no carrossel 1 a 12, padrão 10), cidade (slug opcional), titulo, botao,
 * formato (`grade`, o padrão, ou `carrossel`: trilho de cards com setas, como os carrosséis da home; 0.3.20).
 * Ordem: destaques ativos primeiro (mesma regra do carrossel), depois os próximos por data. Reusa o card da lista.
 * O CSS só é carregado quando o shortcode roda; a página fica na tag `agenda` do cache e é limpa quando um evento muda.
 */
final class Proximos {

	public const TAG_SHORTCODE = 'agenda_proximos';
	public const MAXIMO        = 8;
	public const PADRAO        = 3;
	public const MAXIMO_CARROSSEL = 12;
	public const PADRAO_CARROSSEL = 10;

	public static function iniciar(): void {
		add_shortcode( self::TAG_SHORTCODE, [ self::class, 'shortcode' ] );
	}

	/** @param mixed $atts Atributos do shortcode. */
	public static function shortcode( $atts ): string {
		$a = shortcode_atts(
			[
				'quantidade' => '',
				'cidade'     => '',
				'titulo'     => __( 'Próximos eventos na agenda', 'agenda-maisblog' ),
				'botao'      => __( 'Ver agenda completa', 'agenda-maisblog' ),
				'formato'    => 'grade',
			],
			is_array( $atts ) ? $atts : [],
			self::TAG_SHORTCODE
		);
		$carrossel = 'carrossel' === strtolower( trim( (string) $a['formato'] ) );
		self::enfileirar( $carrossel );
		// A home com o shortcode é limpa junto com a tag da agenda e vale até a virada do dia.
		do_action( 'litespeed_tag_add', Integracoes\Cache::TAG );
		do_action( 'litespeed_control_set_ttl', Integracoes\Cache::segundos_ate_meia_noite( new \DateTimeImmutable( 'now', wp_timezone() ) ), 'agenda-maisblog: proximos na home' );
		$padrao     = $carrossel ? self::PADRAO_CARROSSEL : self::PADRAO;
		$quantidade = '' === trim( (string) $a['quantidade'] ) ? $padrao : (int) $a['quantidade'];
		return self::render( $quantidade, sanitize_title( (string) $a['cidade'] ), (string) $a['titulo'], (string) $a['botao'], $carrossel );
	}

	private static function enfileirar( bool $carrossel = false ): void {
		$arquivo = AGENDA_MAISBLOG_DIR . 'assets/agenda.css';
		wp_enqueue_style( 'agenda-maisblog', AGENDA_MAISBLOG_URL . 'assets/agenda.css', [], file_exists( $arquivo ) ? (string) filemtime( $arquivo ) : AGENDA_MAISBLOG_VERSAO );
		if ( $carrossel ) {
			$js = AGENDA_MAISBLOG_DIR . 'assets/proximos.js';
			wp_enqueue_script(
				'agenda-maisblog-proximos',
				AGENDA_MAISBLOG_URL . 'assets/proximos.js',
				[],
				file_exists( $js ) ? (string) filemtime( $js ) : AGENDA_MAISBLOG_VERSAO,
				[ 'in_footer' => true, 'strategy' => 'defer' ]
			);
		}
	}

	/**
	 * Itens a mostrar: destaques ativos, depois próximos por data, sem repetir evento.
	 *
	 * @return array Itens no formato de Consulta::item().
	 */
	public static function itens( int $quantidade, string $cidade = '', ?\DateTimeImmutable $agora = null, bool $carrossel = false ): array {
		$maximo     = $carrossel ? self::MAXIMO_CARROSSEL : self::MAXIMO;
		$quantidade = max( 1, min( $maximo, $quantidade ) );
		$agora      = $agora ?? new \DateTimeImmutable( 'now', wp_timezone() );
		$filtro     = isset( Tipos::CIDADES[ $cidade ] ) ? [ 'cidade' => $cidade ] : [];
		$itens      = array_slice( Destaques::para( $filtro, $agora ), 0, $quantidade );
		$vistos     = array_column( $itens, 'evento_id' );
		if ( count( $itens ) < $quantidade ) {
			// Pede a mais: um evento com várias datas ou já destacado ocupa linhas que serão descartadas.
			$r = Consulta::ocorrencias( $filtro + [ 'agora' => $agora, 'por_pagina' => $quantidade + $maximo ] );
			foreach ( $r['itens'] as $item ) {
				if ( count( $itens ) >= $quantidade ) {
					break;
				}
				if ( in_array( $item['evento_id'], $vistos, true ) ) {
					continue;
				}
				$vistos[] = $item['evento_id'];
				$itens[]  = $item;
			}
		}
		return $itens;
	}

	public static function render( int $quantidade, string $cidade, string $titulo, string $botao, bool $carrossel = false ): string {
		$cidade = isset( Tipos::CIDADES[ $cidade ] ) ? $cidade : '';
		$itens  = self::itens( $quantidade, $cidade, null, $carrossel );
		if ( $carrossel ) {
			return self::render_carrossel( $itens, $cidade, $titulo, $botao );
		}
		$html   = '<section class="agenda agenda--proximos"><h2 class="agenda__titulo agenda__titulo--proximos">' . esc_html( $titulo ) . '</h2>';
		if ( ! $itens ) {
			return $html . '<div class="agenda__vazio"><p>' . esc_html__( 'Nenhum evento nos próximos dias. Divulgue o seu!', 'agenda-maisblog' ) . '</p>'
				. '<p><a href="' . esc_url( Links::como_divulgar() ) . '">' . esc_html__( 'Divulgue seu evento', 'agenda-maisblog' ) . '</a></p></div></section>';
		}
		$html .= '<div class="agenda__cards">';
		foreach ( $itens as $item ) {
			$html .= Formato::parte( 'card', [ 'item' => $item ] );
		}
		return $html . '</div><p class="agenda__proximos-acoes">'
			. '<a class="agenda__botao agenda__botao--amarelo" href="' . esc_url( Formato::url_lista( '' !== $cidade ? $cidade : null ) ) . '">' . esc_html( $botao ) . '</a>'
			. '<a class="agenda__chamada-link" href="' . esc_url( Links::como_divulgar() ) . '">' . esc_html__( 'Divulgue seu evento', 'agenda-maisblog' ) . ' <span aria-hidden="true">→</span></a></p></section>';
	}

	/** Formato carrossel (0.3.20): trilho com rolagem horizontal, setas (o JS as mostra) e o botão "Ver mais eventos". */
	private static function render_carrossel( array $itens, string $cidade, string $titulo, string $botao ): string {
		$html = '<section class="agenda agenda--proximos agenda--carrossel" aria-label="' . esc_attr__( 'Agenda: próximos eventos', 'agenda-maisblog' ) . '">';
		if ( '' !== trim( $titulo ) ) {
			$html .= '<h2 class="agenda__titulo agenda__titulo--proximos">' . esc_html( $titulo ) . '</h2>';
		}
		if ( ! $itens ) {
			return $html . '<div class="agenda__vazio"><p>' . esc_html__( 'Nenhum evento nos próximos dias. Divulgue o seu!', 'agenda-maisblog' ) . '</p>'
				. '<p><a href="' . esc_url( Links::como_divulgar() ) . '">' . esc_html__( 'Divulgue seu evento', 'agenda-maisblog' ) . '</a></p></div></section>';
		}
		$html .= '<div class="agenda__carrossel" data-agenda-carrossel>'
			. '<button type="button" class="agenda__seta agenda__seta--ant" aria-label="' . esc_attr__( 'Eventos anteriores', 'agenda-maisblog' ) . '" hidden>&#8249;</button>'
			. '<ul class="agenda__trilho" role="list">';
		foreach ( $itens as $item ) {
			$html .= '<li class="agenda__slide">' . Formato::parte( 'card-carrossel', [ 'item' => $item ] ) . '</li>';
		}
		return $html . '</ul>'
			. '<button type="button" class="agenda__seta agenda__seta--prox" aria-label="' . esc_attr__( 'Próximos eventos', 'agenda-maisblog' ) . '" hidden>&#8250;</button>'
			. '</div><p class="agenda__proximos-acoes">'
			. '<a class="agenda__botao agenda__botao--amarelo" href="' . esc_url( Formato::url_lista( '' !== $cidade ? $cidade : null ) ) . '">' . esc_html( $botao ) . '</a>'
			. '<a class="agenda__chamada-link" href="' . esc_url( Links::como_divulgar() ) . '">' . esc_html__( 'Divulgue seu evento', 'agenda-maisblog' ) . ' <span aria-hidden="true">→</span></a></p></section>';
	}
}
