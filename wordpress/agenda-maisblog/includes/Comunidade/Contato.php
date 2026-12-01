<?php
namespace MaisBlog\Agenda\Comunidade;

defined( 'ABSPATH' ) || exit;

/**
 * Contato da equipe de curadoria (substitui "Meus eventos" no MVP): quem precisa cancelar ou mudar algo
 * fala com a gente. WhatsApp e e-mail vêm de filtros (o e-mail padrão é o do administrador do site);
 * nada aqui lê dado do visitante, e tudo que vira HTML sai escapado.
 */
final class Contato {

	private const FRASE = 'Precisa cancelar ou mudar algo? Fale com a gente';

	/** WhatsApp só com dígitos (DDI 55 acrescentado a números de 10 ou 11 dígitos), ou '' se não for um número plausível. */
	public static function whatsapp(): string {
		$bruto   = apply_filters( 'agenda_maisblog_contato_whatsapp', '' );
		$digitos = is_scalar( $bruto ) ? (string) preg_replace( '/\D+/', '', (string) $bruto ) : '';
		if ( in_array( strlen( $digitos ), [ 10, 11 ], true ) ) {
			$digitos = '55' . $digitos;
		}
		return strlen( $digitos ) >= 12 && strlen( $digitos ) <= 15 ? $digitos : '';
	}

	/** E-mail de contato válido, ou ''. */
	public static function email(): string {
		$bruto = apply_filters( 'agenda_maisblog_contato_email', get_option( 'admin_email' ) );
		$email = is_scalar( $bruto ) ? trim( (string) $bruto ) : '';
		return '' !== $email && ! preg_match( '/[\x00-\x1F\x7F,;<>\s]/', $email ) && is_email( $email ) ? $email : '';
	}

	/** Texto puro (para e-mails; o layout escapa). */
	public static function linha(): string {
		$wa    = self::whatsapp();
		$email = self::email();
		if ( '' !== $wa ) {
			return self::FRASE . ': WhatsApp +' . $wa . '.';
		}
		return '' !== $email ? self::FRASE . ': ' . $email . '.' : self::FRASE . '.';
	}

	/** HTML escapado (para telas): link wa.me só com número válido, senão mailto:. */
	public static function linha_html(): string {
		$wa    = self::whatsapp();
		$email = self::email();
		if ( '' !== $wa ) {
			$alvo = '<a class="agenda-contato__link" href="' . esc_url( 'https://wa.me/' . $wa ) . '" rel="noopener">WhatsApp +' . esc_html( $wa ) . '</a>';
		} elseif ( '' !== $email ) {
			$alvo = '<a class="agenda-contato__link" href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>';
		} else {
			return '<p class="agenda-contato">' . esc_html( self::FRASE ) . '.</p>';
		}
		return '<p class="agenda-contato">' . esc_html( self::FRASE ) . ': ' . $alvo . '.</p>';
	}
}
