<?php
namespace MaisBlog\Agenda\Vista;

use MaisBlog\Agenda\Comunidade\Contato;
use MaisBlog\Agenda\Comunidade\Links;

defined( 'ABSPATH' ) || exit;

/**
 * Página pública estática "Divulgue seu evento na agenda do +blog": os 4 planos com exemplo de valor e os passos.
 * Sem dados do visitante.
 */
final class DivulgarVista {

	public static function render(): string {
		$planos = [
			[
				'nome'    => __( 'Evento gratuito', 'agenda-maisblog' ),
				'valor'   => __( 'Grátis', 'agenda-maisblog' ),
				'unidade' => '',
				'exemplo' => __( 'Sem custo', 'agenda-maisblog' ),
				'inclui'  => [ __( 'Aparece na agenda', 'agenda-maisblog' ), __( 'Revisado pela equipe', 'agenda-maisblog' ) ],
				'destaque' => false,
			],
			[
				'nome'    => __( 'Evento pago', 'agenda-maisblog' ),
				'valor'   => __( '1 ingresso', 'agenda-maisblog' ),
				'unidade' => __( 'inteira', 'agenda-maisblog' ),
				'exemplo' => __( 'Ex.: ingresso de R$ 40 → R$ 40', 'agenda-maisblog' ),
				'inclui'  => [ __( 'Aparece na agenda', 'agenda-maisblog' ), __( 'Revisado pela equipe', 'agenda-maisblog' ) ],
				'destaque' => false,
			],
			[
				'nome'    => __( 'Destaque na cidade', 'agenda-maisblog' ),
				'valor'   => __( '2 ingressos', 'agenda-maisblog' ),
				'unidade' => __( 'inteira', 'agenda-maisblog' ),
				'exemplo' => __( 'Ex.: ingresso de R$ 40 → R$ 80', 'agenda-maisblog' ),
				'inclui'  => [ __( 'Destaque no topo da agenda da cidade', 'agenda-maisblog' ), __( 'Nos 30 dias antes do evento, até o dia', 'agenda-maisblog' ) ],
				'destaque' => false,
			],
			[
				'nome'    => __( 'Destaque na região', 'agenda-maisblog' ),
				'valor'   => __( '3 ingressos', 'agenda-maisblog' ),
				'unidade' => __( 'inteira', 'agenda-maisblog' ),
				'exemplo' => __( 'Ex.: ingresso de R$ 40 → R$ 120', 'agenda-maisblog' ),
				'inclui'  => [ __( 'Destaque no topo da agenda em todas as cidades', 'agenda-maisblog' ), __( 'Nos 30 dias antes do evento, até o dia', 'agenda-maisblog' ) ],
				'destaque' => true,
			],
		];
		$botao = '<a class="agenda-divulgar__botao" href="' . esc_url( Links::enviar() ) . '">' . esc_html__( 'Divulgar meu evento', 'agenda-maisblog' ) . '</a>';

		$html = '<section class="agenda-divulgar">'
			. '<header class="agenda-divulgar__hero"><h1 class="agenda-divulgar__titulo">' . esc_html__( 'Divulgue seu evento na agenda do +blog', 'agenda-maisblog' ) . '</h1>'
			. '<p class="agenda-divulgar__lead">' . esc_html__( 'Eventos em Americana, Santa Bárbara d\'Oeste, Nova Odessa e Sumaré. Evento gratuito não paga nada.', 'agenda-maisblog' ) . '</p>'
			. '<p class="agenda-divulgar__acao">' . $botao . '</p></header>'
			. '<ul class="agenda-divulgar__cartoes">';
		foreach ( $planos as $p ) {
			$html .= '<li class="agenda-divulgar__cartao' . ( $p['destaque'] ? ' agenda-divulgar__cartao--destaque' : '' ) . '">';
			if ( $p['destaque'] ) {
				$html .= '<span class="agenda-divulgar__selo">' . esc_html__( 'Mais visibilidade', 'agenda-maisblog' ) . '</span>';
			}
			$html .= '<h2 class="agenda-divulgar__nome">' . esc_html( $p['nome'] ) . '</h2>'
				. '<p class="agenda-divulgar__valor"><strong>' . esc_html( $p['valor'] ) . '</strong>' . ( '' !== $p['unidade'] ? ' <small>' . esc_html( $p['unidade'] ) . '</small>' : '' ) . '</p>'
				. '<p class="agenda-divulgar__exemplo">' . esc_html( $p['exemplo'] ) . '</p><ul class="agenda-divulgar__inclui">';
			foreach ( $p['inclui'] as $item ) {
				$html .= '<li>' . esc_html( $item ) . '</li>';
			}
			$html .= '</ul></li>';
		}
		$html .= '</ul>'
			. '<div class="agenda-divulgar__calculo"><h2 class="agenda-divulgar__subtitulo">' . esc_html__( 'Como calcular', 'agenda-maisblog' ) . '</h2>'
			. '<p>' . esc_html__( 'O valor é sempre o da entrada inteira do seu evento. Se o ingresso custa R$ 40: evento pago R$ 40, destaque na cidade R$ 80, destaque na região R$ 120.', 'agenda-maisblog' ) . '</p></div>'
			. '<h2 class="agenda-divulgar__subtitulo">' . esc_html__( 'Como funciona', 'agenda-maisblog' ) . '</h2><ol class="agenda-divulgar__passos">'
			. '<li>' . esc_html__( 'Envie o evento pelo formulário.', 'agenda-maisblog' ) . '</li>'
			. '<li>' . esc_html__( 'A equipe revisa.', 'agenda-maisblog' ) . '</li>'
			. '<li>' . esc_html__( 'Evento pago ou com destaque: se aprovado, enviamos por e-mail os dados para pagamento.', 'agenda-maisblog' ) . '</li>'
			. '<li>' . esc_html__( 'Seu evento entra na agenda.', 'agenda-maisblog' ) . '</li></ol>'
			. Contato::linha_html()
			. '<p class="agenda-divulgar__acao">' . $botao . '</p></section>';
		return $html;
	}
}
