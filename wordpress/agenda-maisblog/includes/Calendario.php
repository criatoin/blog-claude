<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

/**
 * Dados das grades de calendário (mês e semana). Só devolve arrays: o HTML é de Vista\CalendarioVista.
 * Lê eventos exclusivamente por Consulta::no_intervalo (mesmos filtros e mesma regra de "público" da lista).
 */
final class Calendario {

	/** Primeiro dia da semana nas grades: 0 = domingo, 1 = segunda (aprovado pelo dono em 09/12/2026). */
	public const PRIMEIRO_DIA = 1;

	/** Navegação limitada a 12 meses para trás e para frente de "agora". */
	private const JANELA_MESES = 12;

	/** Evento que termina antes desta hora não conta o dia do fim (madrugada: 22:00–02:00 é "da noite anterior"). */
	private const VIRADA = '06:00:00';

	private const LIMITE_PADRAO = 500;

	/**
	 * @param string             $ym    'Y-m' (inválido ou fora da janela ⇒ mês atual).
	 * @param array              $f     Filtros de Consulta (cidade, categoria, preco, q, local).
	 * @param \DateTimeImmutable $agora Referência de "hoje".
	 * @return array{inicio:string, semanas:array, anterior:string, proximo:string, cortado:bool}
	 */
	public static function mes( string $ym, array $f, \DateTimeImmutable $agora ): array {
		$agora   = $agora->setTimezone( wp_timezone() );
		$atual   = $agora->modify( 'first day of this month' )->setTime( 0, 0 );
		$minimo  = $atual->modify( '-' . self::JANELA_MESES . ' months' );
		$maximo  = $atual->modify( '+' . self::JANELA_MESES . ' months' );
		$mes     = \DateTimeImmutable::createFromFormat( '!Y-m', $ym, wp_timezone() );
		if ( ! $mes || $mes->format( 'Y-m' ) !== $ym || $mes < $minimo || $mes > $maximo ) {
			$mes = $atual;
		}

		$primeiro = $mes;
		$ultimo   = $mes->modify( 'last day of this month' );
		$comeco   = $primeiro->modify( '-' . self::recuo( $primeiro ) . ' days' );
		$fim      = $ultimo->modify( '+' . ( 6 - self::recuo( $ultimo ) ) . ' days' );

		$dias = self::dias( $comeco, $fim, $agora, static fn( string $d ): bool => substr( $d, 0, 7 ) === $mes->format( 'Y-m' ) );
		$r    = self::preencher( $dias, $f, $comeco->format( 'Y-m-d' ) . ' 00:00:00', $fim->format( 'Y-m-d' ) . ' 23:59:59' );

		$anterior = $mes->modify( '-1 month' );
		$proximo  = $mes->modify( '+1 month' );
		return [
			'inicio'   => $mes->format( 'Y-m-d' ),
			'semanas'  => array_chunk( array_values( $r['dias'] ), 7 ),
			'anterior' => $anterior >= $minimo ? $anterior->format( 'Y-m' ) : '',
			'proximo'  => $proximo <= $maximo ? $proximo->format( 'Y-m' ) : '',
			'cortado'  => $r['cortado'],
		];
	}

	/**
	 * @param string             $ymd   'Y-m-d' de qualquer dia da semana (inválido ou fora da janela ⇒ semana de hoje).
	 * @return array{dias:array, anterior:string, proximo:string, cortado:bool}
	 */
	public static function semana( string $ymd, array $f, \DateTimeImmutable $agora ): array {
		$agora  = $agora->setTimezone( wp_timezone() );
		$hoje   = $agora->setTime( 0, 0 );
		$minimo = $hoje->modify( '-' . self::JANELA_MESES . ' months' );
		$maximo = $hoje->modify( '+' . self::JANELA_MESES . ' months' );
		$dia    = \DateTimeImmutable::createFromFormat( '!Y-m-d', $ymd, wp_timezone() );
		if ( ! $dia || $dia->format( 'Y-m-d' ) !== $ymd || $dia < $minimo || $dia > $maximo ) {
			$dia = $hoje;
		}

		$comeco = $dia->modify( '-' . self::recuo( $dia ) . ' days' );
		$fim    = $comeco->modify( '+6 days' );
		$dias   = self::dias( $comeco, $fim, $agora, static fn(): bool => true );
		$r      = self::preencher( $dias, $f, $comeco->format( 'Y-m-d' ) . ' 00:00:00', $fim->format( 'Y-m-d' ) . ' 23:59:59' );

		$anterior = $comeco->modify( '-7 days' );
		$proximo  = $comeco->modify( '+7 days' );
		return [
			'dias'     => array_values( $r['dias'] ),
			'anterior' => $anterior->modify( '+6 days' ) >= $minimo ? $anterior->format( 'Y-m-d' ) : '',
			'proximo'  => $proximo <= $maximo ? $proximo->format( 'Y-m-d' ) : '',
			'cortado'  => $r['cortado'],
		];
	}

	/**
	 * Datas 'Y-m-d' em que a ocorrência aparece: do dia do início ao do fim, menos o dia do fim se ele termina
	 * antes das 06:00 (e é outro dia). Fim inválido ou antes do início ⇒ só o dia do início.
	 *
	 * @return string[]
	 */
	public static function dias_da_ocorrencia( string $inicio, string $fim ): array {
		$ini = \DateTimeImmutable::createFromFormat( '!Y-m-d', substr( $inicio, 0, 10 ) );
		$fin = \DateTimeImmutable::createFromFormat( '!Y-m-d', substr( $fim, 0, 10 ) );
		if ( ! $ini ) {
			return [];
		}
		if ( ! $fin || $fin <= $ini ) {
			return [ $ini->format( 'Y-m-d' ) ];
		}
		if ( substr( $fim, 11, 8 ) < self::VIRADA ) {
			$fin = $fin->modify( '-1 day' );
		}
		$dias = [];
		for ( $d = $ini; $d <= $fin && count( $dias ) < 62; $d = $d->modify( '+1 day' ) ) {
			$dias[] = $d->format( 'Y-m-d' );
		}
		return $dias;
	}

	/** Quantos dias voltar da data até o primeiro dia da semana. */
	private static function recuo( \DateTimeImmutable $d ): int {
		return ( (int) $d->format( 'w' ) - self::PRIMEIRO_DIA + 7 ) % 7;
	}

	/** @return array<string,array{data:string,do_mes:bool,hoje:bool,itens:array}> */
	private static function dias( \DateTimeImmutable $de, \DateTimeImmutable $ate, \DateTimeImmutable $agora, callable $do_mes ): array {
		$hoje = $agora->format( 'Y-m-d' );
		$out  = [];
		for ( $d = $de; $d <= $ate; $d = $d->modify( '+1 day' ) ) {
			$data         = $d->format( 'Y-m-d' );
			$out[ $data ] = [ 'data' => $data, 'do_mes' => (bool) $do_mes( $data ), 'hoje' => $data === $hoje, 'itens' => [] ];
		}
		return $out;
	}

	/** @return array{dias:array, cortado:bool} */
	private static function preencher( array $dias, array $f, string $ini, string $fim ): array {
		$limite = max( 1, (int) apply_filters( 'agenda_maisblog_calendario_limite', self::LIMITE_PADRAO ) );
		$r      = Consulta::no_intervalo( $f, $ini, $fim, $limite );
		foreach ( $r['itens'] as $item ) {
			foreach ( self::dias_da_ocorrencia( $item['inicio'], $item['fim'] ) as $data ) {
				if ( isset( $dias[ $data ] ) ) {
					$dias[ $data ]['itens'][] = $item;
				}
			}
		}
		return [ 'dias' => $dias, 'cortado' => $r['cortado'] ];
	}
}
