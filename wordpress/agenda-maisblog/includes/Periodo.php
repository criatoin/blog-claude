<?php
namespace MaisBlog\Agenda;

use DateTimeImmutable;

/**
 * Converte um período nomeado em um intervalo [início, fim] no fuso de `$agora`
 * (o do site). Classe pura (sem WordPress). Formato Y-m-d H:i:s.
 */
final class Periodo {

	private const FMT        = 'Y-m-d H:i:s';
	private const MAX_DIAS   = 366;
	private const DIAS_PROX  = 90;
	private const FIM_DO_DIA = '23:59:59';

	/**
	 * @param string      $periodo hoje|fim-de-semana|semana|mes|intervalo|proximos (outro valor ⇒ proximos).
	 * @param string|null $de      Y-m-d (só para `intervalo`).
	 * @param string|null $ate     Y-m-d (só para `intervalo`).
	 * @return array{0:string,1:string}
	 */
	public static function intervalo( string $periodo, DateTimeImmutable $agora, ?string $de = null, ?string $ate = null ): array {
		$hoje = $agora->format( 'Y-m-d' );
		$dow  = (int) $agora->format( 'N' ); // 1 = segunda … 7 = domingo.

		switch ( $periodo ) {
			case 'hoje':
				return [ $agora->format( self::FMT ), self::fim_do_dia( $agora ) ];

			case 'fim-de-semana':
				$inicio = $dow >= 5 ? $agora->format( self::FMT ) : $agora->modify( '+' . ( 5 - $dow ) . ' days' )->format( 'Y-m-d' ) . ' 00:00:00';
				return [ $inicio, self::fim_do_dia( $agora->modify( '+' . ( 7 - $dow ) . ' days' ) ) ];

			case 'semana':
				return [ $agora->format( self::FMT ), self::fim_do_dia( $agora->modify( '+' . ( 7 - $dow ) . ' days' ) ) ];

			case 'mes':
				return [ $agora->format( self::FMT ), self::fim_do_dia( $agora->modify( 'last day of this month' ) ) ];

			case 'intervalo':
				$d = self::data( $de, $agora );
				$a = self::data( $ate, $agora );
				if ( $d && $a && $a >= $d ) {
					$teto = $d->modify( '+' . self::MAX_DIAS . ' days' );
					$a    = $a > $teto ? $teto : $a;
					return [ $d->format( 'Y-m-d' ) . ' 00:00:00', self::fim_do_dia( $a ) ];
				}
				break;
		}

		return [ $agora->format( self::FMT ), self::fim_do_dia( $agora->modify( '+' . self::DIAS_PROX . ' days' ) ) ];
	}

	private static function fim_do_dia( DateTimeImmutable $d ): string {
		return $d->format( 'Y-m-d' ) . ' ' . self::FIM_DO_DIA;
	}

	/** Parse estrito de Y-m-d no fuso de $ref; null se inválido. */
	private static function data( ?string $v, DateTimeImmutable $ref ): ?DateTimeImmutable {
		if ( null === $v ) {
			return null;
		}
		$d = DateTimeImmutable::createFromFormat( '!Y-m-d', $v, $ref->getTimezone() );
		return ( false !== $d && $d->format( 'Y-m-d' ) === $v ) ? $d : null;
	}
}
