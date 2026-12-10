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

	/** Envolve cada valor em reais (já escapado) num span que não quebra linha entre "R$" e o número. */
	private static function valores( string $html ): string {
		return (string) preg_replace( '/R\$\s?\d+(?:[.,]\d+)?/u', '<span class="agenda-divulgar__valor">$0</span>', $html );
	}

	/**
	 * Perguntas frequentes (texto puro): a página as mostra e o FAQPage em JSON-LD usa exatamente as mesmas.
	 *
	 * @return array<int,array{0:string,1:string}> Pares pergunta/resposta.
	 */
	public static function perguntas(): array {
		return [
			[
				__( 'Quanto custa divulgar um evento gratuito?', 'agenda-maisblog' ),
				__( 'Nada. Divulgar evento gratuito na agenda do +blog é grátis.', 'agenda-maisblog' ),
			],
			[
				__( 'Quanto custa divulgar um evento pago?', 'agenda-maisblog' ),
				__( 'O valor de 1 ingresso inteira do próprio evento. Exemplo: com ingresso de R$ 40, a divulgação custa R$ 40.', 'agenda-maisblog' ),
			],
			[
				__( 'Quanto custa o destaque no topo da agenda?', 'agenda-maisblog' ),
				__( 'Destaque na cidade custa 2 ingressos inteira e destaque na região custa 3. Com ingresso de R$ 40, ficam R$ 80 e R$ 120. O destaque aparece nos 30 dias antes do evento, até o dia dele.', 'agenda-maisblog' ),
			],
			[
				__( 'Como é feita a cobrança?', 'agenda-maisblog' ),
				__( 'Por e-mail: depois que você envia o evento pago, enviamos os dados para pagamento. O evento entra na agenda assim que o pagamento for confirmado.', 'agenda-maisblog' ),
			],
			[
				__( 'Como funciona a revisão do evento?', 'agenda-maisblog' ),
				__( 'A equipe do +blog confere as informações de cada evento antes de publicar e você recebe um e-mail assim que houver uma decisão.', 'agenda-maisblog' ),
			],
		];
	}

	/** Bloco visível de perguntas e respostas (as mesmas do JSON-LD). */
	private static function faq(): string {
		$html = '<section class="agenda-divulgar__faq"><h2 class="agenda-divulgar__subtitulo">' . esc_html__( 'Perguntas frequentes', 'agenda-maisblog' ) . '</h2><dl class="agenda-divulgar__perguntas">';
		foreach ( self::perguntas() as [ $pergunta, $resposta ] ) {
			$html .= '<dt>' . esc_html( $pergunta ) . '</dt><dd>' . esc_html( $resposta ) . '</dd>';
		}
		return $html . '</dl></section>';
	}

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
			. '<p class="agenda-divulgar__lead">' . esc_html__( 'Eventos em Americana, Santa Bárbara d\'Oeste e Nova Odessa. Evento gratuito não paga nada.', 'agenda-maisblog' ) . '</p>'
			. '<p class="agenda-divulgar__acao">' . $botao . '</p></header>'
			. '<ul class="agenda-divulgar__cartoes">';
		foreach ( $planos as $p ) {
			$html .= '<li class="agenda-divulgar__cartao' . ( $p['destaque'] ? ' agenda-divulgar__cartao--destaque' : '' ) . '">';
			$html .= '<div class="agenda-divulgar__cabeca"><h2 class="agenda-divulgar__nome">' . esc_html( $p['nome'] ) . '</h2>'
				. ( $p['destaque'] ? '<span class="agenda-divulgar__selo">' . esc_html__( 'Mais visibilidade', 'agenda-maisblog' ) . '</span>' : '' ) . '</div>'
				. '<p class="agenda-divulgar__valor"><strong>' . esc_html( $p['valor'] ) . '</strong>' . ( '' !== $p['unidade'] ? ' <small>' . esc_html( $p['unidade'] ) . '</small>' : '' ) . '</p>'
				. '<p class="agenda-divulgar__exemplo">' . self::valores( esc_html( $p['exemplo'] ) ) . '</p><ul class="agenda-divulgar__inclui">';
			foreach ( $p['inclui'] as $item ) {
				$html .= '<li>' . esc_html( $item ) . '</li>';
			}
			$html .= '</ul></li>';
		}
		$html .= '</ul>'
			. '<div class="agenda-divulgar__calculo"><h2 class="agenda-divulgar__subtitulo">' . esc_html__( 'Como calcular', 'agenda-maisblog' ) . '</h2>'
			. '<p class="agenda-divulgar__calculo-exemplo">' . self::valores( esc_html__( 'Exemplo com ingresso de R$ 40', 'agenda-maisblog' ) ) . '</p><ul class="agenda-divulgar__colunas">';
		foreach ( [
			[ __( 'Evento pago', 'agenda-maisblog' ), __( 'R$ 40', 'agenda-maisblog' ) ],
			[ __( 'Destaque na cidade', 'agenda-maisblog' ), __( 'R$ 80', 'agenda-maisblog' ) ],
			[ __( 'Destaque na região', 'agenda-maisblog' ), __( 'R$ 120', 'agenda-maisblog' ) ],
		] as $coluna ) {
			$html .= '<li class="agenda-divulgar__coluna"><span class="agenda-divulgar__coluna-nome">' . esc_html( $coluna[0] ) . '</span><strong class="agenda-divulgar__coluna-valor">' . self::valores( esc_html( $coluna[1] ) ) . '</strong></li>';
		}
		$html .= '</ul><p class="agenda-divulgar__calculo-nota">' . esc_html__( 'O valor é sempre o da entrada inteira do seu evento.', 'agenda-maisblog' ) . '</p></div>'
			. '<h2 class="agenda-divulgar__subtitulo">' . esc_html__( 'Como funciona', 'agenda-maisblog' ) . '</h2><ol class="agenda-divulgar__passos">';
		foreach ( [
			[ __( 'Envie', 'agenda-maisblog' ), __( 'Preencha o formulário com os dados e a imagem do evento.', 'agenda-maisblog' ) ],
			[ __( 'Revisão', 'agenda-maisblog' ), __( 'A equipe do +blog confere as informações.', 'agenda-maisblog' ) ],
			[ __( 'Pagamento', 'agenda-maisblog' ), __( 'Só para evento pago ou com destaque: enviamos os dados por e-mail e o evento entra na agenda depois da confirmação do pagamento.', 'agenda-maisblog' ) ],
			[ __( 'No ar', 'agenda-maisblog' ), __( 'Seu evento aparece na agenda.', 'agenda-maisblog' ) ],
		] as $passo ) {
			$html .= '<li class="agenda-divulgar__passo"><span class="agenda-divulgar__passo-texto"><strong>' . esc_html( $passo[0] ) . '</strong><span>' . esc_html( $passo[1] ) . '</span></span></li>';
		}
		$html .= '</ol>'
			. self::faq()
			. Contato::linha_html()
			. '<p class="agenda-divulgar__acao">' . $botao . '</p></section>';
		return $html;
	}
}
