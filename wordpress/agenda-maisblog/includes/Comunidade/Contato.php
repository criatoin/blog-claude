<?php
namespace MaisBlog\Agenda\Comunidade;

defined( 'ABSPATH' ) || exit;

/**
 * Contato da equipe de curadoria (substitui "Meus eventos" no MVP): quem precisa mudar ou cancelar algo
 * escreve para o e-mail da curadoria (padrão: o do administrador do site, ajustável por filtro). O WhatsApp
 * continua configurável (método whatsapp()), mas NÃO é exibido ao público;
 * nada aqui lê dado do visitante, e tudo que vira HTML sai escapado.
 */
final class Contato {

	private const FRASE     = 'Precisa mudar, cancelar algo ou tem dúvida?';
	private const SEM_EMAIL = 'Precisa mudar, cancelar algo ou tem dúvida? Responda ao e-mail que você recebeu da gente.';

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

	/** Texto puro (para e-mails; o layout escapa). Só e-mail: o WhatsApp não é exibido ao público. */
	public static function linha(): string {
		$email = self::email();
		return '' !== $email ? self::FRASE . ' Mande um e-mail para ' . $email . '.' : self::SEM_EMAIL;
	}

	/** HTML escapado (para telas): e-mail como link mailto:. */
	public static function linha_html(): string {
		$email = self::email();
		if ( '' === $email ) {
			return '<p class="agenda-contato">' . esc_html( self::SEM_EMAIL ) . '</p>';
		}
		$alvo = '<a class="agenda-contato__link" href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>';
		return '<p class="agenda-contato">' . esc_html( self::FRASE ) . ' Mande um e-mail para ' . $alvo . '.</p>';
	}
}
