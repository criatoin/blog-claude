<?php
namespace MaisBlog\Agenda\Integracoes;

defined( 'ABSPATH' ) || exit;

/**
 * SG Security (já instalado no site): a verificação em duas etapas vale para administrador e editor. O curador
 * da agenda aprova o que vai ao ar com o nome do +blog, então entra também. O organizador não usa senha
 * (código por e-mail) e fica de fora. Sem o SG Security o filtro nunca é chamado.
 */
final class DoisFatores {

	public const PAPEL = 'agenda_curador';

	public static function iniciar(): void {
		add_filter( 'sg_security_2fa_roles', [ self::class, 'papeis' ] );
	}

	/**
	 * @param mixed $papeis Papéis que o SG Security obriga a usar 2FA.
	 */
	public static function papeis( $papeis ): array {
		$papeis = is_array( $papeis ) ? array_values( $papeis ) : [];
		if ( ! in_array( self::PAPEL, $papeis, true ) ) {
			$papeis[] = self::PAPEL;
		}
		return $papeis;
	}
}
