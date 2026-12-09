<?php
namespace MaisBlog\Agenda\Vista;

use MaisBlog\Agenda\Comunidade\Contato;
use MaisBlog\Agenda\Comunidade\Links;

defined( 'ABSPATH' ) || exit;

/**
 * Página pública estática "Como divulgar seu evento na agenda do +blog": valores e passos. Sem dados do visitante.
 */
final class DivulgarVista {

	public static function render(): string {
		$cartoes = [
			[ __( 'Evento gratuito', 'agenda-maisblog' ), __( 'Grátis', 'agenda-maisblog' ), __( 'A divulgação na agenda não custa nada.', 'agenda-maisblog' ) ],
			[ __( 'Evento pago', 'agenda-maisblog' ), __( '1 ingresso inteira', 'agenda-maisblog' ), __( 'O valor de 1 ingresso inteira do próprio evento.', 'agenda-maisblog' ) ],
			[ __( 'Patrocínio na cidade', 'agenda-maisblog' ), __( '2 ingressos inteira', 'agenda-maisblog' ), __( 'O valor de 2 ingressos inteira, com destaque no topo da agenda quando a pessoa vê aquela cidade.', 'agenda-maisblog' ) ],
			[ __( 'Patrocínio na região toda', 'agenda-maisblog' ), __( '3 ingressos inteira', 'agenda-maisblog' ), __( 'O valor de 3 ingressos inteira, com destaque no topo da agenda em todas as cidades.', 'agenda-maisblog' ) ],
		];
		$html = '<section class="agenda-divulgar"><h1 class="agenda-divulgar__titulo">' . esc_html__( 'Como divulgar seu evento na agenda do +blog', 'agenda-maisblog' ) . '</h1><ul class="agenda-divulgar__cartoes">';
		foreach ( $cartoes as $c ) {
			$html .= '<li class="agenda-divulgar__cartao"><h2 class="agenda-divulgar__nome">' . esc_html( $c[0] ) . '</h2><p class="agenda-divulgar__valor">' . esc_html( $c[1] ) . '</p><p class="agenda-divulgar__texto">' . esc_html( $c[2] ) . '</p></li>';
		}
		$html .= '</ul><h2 class="agenda-divulgar__subtitulo">' . esc_html__( 'Como funciona', 'agenda-maisblog' ) . '</h2><ol class="agenda-divulgar__passos">'
			. '<li>' . esc_html__( 'Envie o evento pelo formulário.', 'agenda-maisblog' ) . '</li>'
			. '<li>' . esc_html__( 'A equipe revisa.', 'agenda-maisblog' ) . '</li>'
			. '<li>' . esc_html__( 'Para evento pago ou patrocínio, se aprovado, enviamos por e-mail os dados para pagamento.', 'agenda-maisblog' ) . '</li>'
			. '<li>' . esc_html__( 'O valor é sempre o de ingressos inteira do próprio evento.', 'agenda-maisblog' ) . '</li></ol>'
			. '<p class="agenda-divulgar__acao"><a class="agenda-divulgar__botao" href="' . esc_url( Links::enviar() ) . '">' . esc_html__( 'Divulgar meu evento', 'agenda-maisblog' ) . '</a></p>'
			. Contato::linha_html() . '</section>';
		return $html;
	}
}
