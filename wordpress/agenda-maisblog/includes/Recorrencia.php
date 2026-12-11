<?php
namespace MaisBlog\Agenda;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Motor de recorrência: transforma uma regra em lista de ocorrências.
 * Classe pura (sem WordPress). Datas no fuso recebido, formato Y-m-d H:i:s.
 */
class Recorrencia {

	const MAX_AVULSAS = 20;
	const MSG_12_MESES = 'A repetição pode durar no máximo 12 meses.';
	const MSG_VAZIO    = 'Nenhuma data gerada para essa repetição.';

	/** @return array<int,array{inicio:string,fim:string}> */
	public static function gerar( array $regra, DateTimeZone $tz ): array {
		$erro = self::validar_regra( $regra );
		if ( null !== $erro ) {
			throw new InvalidArgumentException( $erro );
		}

		$ocorrencias = [];
		switch ( $regra['tipo'] ) {
			case 'unico':
				$ocorrencias[] = self::ocorrencia( $regra['data'], $regra['hora_inicio'], $regra['hora_fim'] ?? '', $tz );
				break;
			case 'avulsas':
				foreach ( $regra['datas'] as $d ) {
					$ocorrencias[] = self::ocorrencia( $d['data'], $d['hora_inicio'], $d['hora_fim'] ?? '', $tz );
				}
				break;
			case 'semanal':
				$ocorrencias = self::gerar_semanal( $regra, $tz );
				break;
			case 'mensal':
				$ocorrencias = self::gerar_mensal( $regra, $tz );
				break;
		}

		// Ordena e remove duplicatas por início.
		$por_inicio = [];
		foreach ( $ocorrencias as $o ) {
			$por_inicio[ $o['inicio'] ] = $o;
		}
		ksort( $por_inicio );
		$ocorrencias = array_values( $por_inicio );

		if ( ! $ocorrencias ) {
			throw new InvalidArgumentException( self::MSG_VAZIO );
		}

		// Última ocorrência <= primeira + 12 meses (comparando só datas, como na janela).
		$primeira = new DateTimeImmutable( substr( $ocorrencias[0]['inicio'], 0, 10 ), $tz );
		$ultima   = new DateTimeImmutable( substr( end( $ocorrencias )['inicio'], 0, 10 ), $tz );
		if ( $ultima > $primeira->modify( '+12 months' ) ) {
			throw new InvalidArgumentException( self::MSG_12_MESES );
		}

		return $ocorrencias;
	}

	public static function validar( array $regra, DateTimeZone $tz ): ?string {
		try {
			self::gerar( $regra, $tz );
			return null;
		} catch ( InvalidArgumentException $e ) {
			return $e->getMessage();
		}
	}

	/** Validação estrutural da regra (sem gerar ocorrências). */
	private static function validar_regra( array $r ): ?string {
		$tipo = $r['tipo'] ?? null;
		if ( ! in_array( $tipo, [ 'unico', 'semanal', 'mensal', 'avulsas' ], true ) ) {
			return 'Tipo de repetição inválido.';
		}

		if ( 'avulsas' === $tipo ) {
			$datas = $r['datas'] ?? null;
			if ( ! is_array( $datas ) || ! $datas ) {
				return 'Informe ao menos uma data.';
			}
			if ( count( $datas ) > self::MAX_AVULSAS ) {
				return 'Informe no máximo ' . self::MAX_AVULSAS . ' datas avulsas.';
			}
			foreach ( $datas as $d ) {
				$e = self::validar_data_hora( is_array( $d ) ? $d : [], 'data' );
				if ( $e ) {
					return $e;
				}
			}
			return null;
		}

		if ( 'unico' === $tipo ) {
			return self::validar_data_hora( $r, 'data' );
		}

		// semanal / mensal
		$e = self::validar_horas( $r );
		if ( $e ) {
			return $e;
		}
		if ( ! self::data_valida( $r['de'] ?? null ) ) {
			return 'Data inicial da repetição inválida.';
		}
		if ( empty( $r['ate'] ) ) {
			return 'Informe até quando a repetição vale.';
		}
		if ( ! self::data_valida( $r['ate'] ) ) {
			return 'Data final da repetição inválida.';
		}
		if ( $r['ate'] < $r['de'] ) {
			return 'A data final deve ser igual ou posterior à inicial.';
		}
		// Janela de repetição: até <= de + 12 meses.
		$de = new DateTimeImmutable( $r['de'] );
		if ( new DateTimeImmutable( $r['ate'] ) > $de->modify( '+12 months' ) ) {
			return self::MSG_12_MESES;
		}

		if ( 'semanal' === $tipo ) {
			$dias = $r['dias'] ?? null;
			if ( ! is_array( $dias ) || ! $dias ) {
				return 'Escolha ao menos um dia da semana.';
			}
			foreach ( $dias as $d ) {
				if ( ! is_int( $d ) || $d < 1 || $d > 7 ) {
					return 'Dia da semana inválido.';
				}
			}
		} else {
			if ( ! in_array( $r['ordem'] ?? null, [ 1, 2, 3, 4, -1 ], true ) ) {
				return 'Posição do dia no mês inválida.';
			}
			$ds = $r['dia_semana'] ?? null;
			if ( ! is_int( $ds ) || $ds < 1 || $ds > 7 ) {
				return 'Dia da semana inválido.';
			}
		}
		return null;
	}

	private static function validar_data_hora( array $r, string $campo ): ?string {
		if ( ! self::data_valida( $r[ $campo ] ?? null ) ) {
			return 'Data inválida.';
		}
		return self::validar_horas( $r );
	}

	private static function validar_horas( array $r ): ?string {
		// hora_inicio é obrigatória; hora_fim pode ficar vazia (evento sem término conhecido).
		foreach ( [ 'hora_inicio', 'hora_fim' ] as $c ) {
			$h = $r[ $c ] ?? ( 'hora_fim' === $c ? '' : null );
			if ( 'hora_fim' === $c && '' === $h ) {
				continue;
			}
			if ( ! is_string( $h ) || ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $h ) ) {
				return 'Horário inválido.';
			}
		}
		return null;
	}

	private static function data_valida( $d ): bool {
		if ( ! is_string( $d ) ) {
			return false;
		}
		$o = DateTimeImmutable::createFromFormat( '!Y-m-d', $d );
		return $o && $o->format( 'Y-m-d' ) === $d;
	}

	/** Monta uma ocorrência; fim no dia seguinte se hora_fim <= hora_inicio, ou à meia-noite se hora_fim é vazia. */
	private static function ocorrencia( string $data, string $hi, string $hf, DateTimeZone $tz ): array {
		$inicio = new DateTimeImmutable( "$data $hi:00", $tz );
		if ( '' === $hf ) {
			$fim = new DateTimeImmutable( "$data 00:00:00", $tz );
			return [
				'inicio' => $inicio->format( 'Y-m-d H:i:s' ),
				'fim'    => $fim->modify( '+1 day' )->format( 'Y-m-d H:i:s' ),
			];
		}
		$fim = new DateTimeImmutable( "$data $hf:00", $tz );
		if ( $hf <= $hi ) {
			$fim = $fim->modify( '+1 day' );
		}
		return [
			'inicio' => $inicio->format( 'Y-m-d H:i:s' ),
			'fim'    => $fim->format( 'Y-m-d H:i:s' ),
		];
	}

	private static function gerar_semanal( array $r, DateTimeZone $tz ): array {
		$out = [];
		$dia = new DateTimeImmutable( $r['de'], $tz );
		$ate = new DateTimeImmutable( $r['ate'], $tz );
		while ( $dia <= $ate ) {
			if ( in_array( (int) $dia->format( 'N' ), $r['dias'], true ) ) {
				$out[] = self::ocorrencia( $dia->format( 'Y-m-d' ), $r['hora_inicio'], $r['hora_fim'] ?? '', $tz );
			}
			$dia = $dia->modify( '+1 day' );
		}
		return $out;
	}

	private static function gerar_mensal( array $r, DateTimeZone $tz ): array {
		$out   = [];
		$de    = new DateTimeImmutable( $r['de'], $tz );
		$ate   = new DateTimeImmutable( $r['ate'], $tz );
		$mes   = $de->modify( 'first day of this month' );
		$nomes = [ 1 => 'monday', 2 => 'tuesday', 3 => 'wednesday', 4 => 'thursday', 5 => 'friday', 6 => 'saturday', 7 => 'sunday' ];
		$nome  = $nomes[ $r['dia_semana'] ];
		$ord   = [ 1 => 'first', 2 => 'second', 3 => 'third', 4 => 'fourth', -1 => 'last' ][ $r['ordem'] ];
		while ( $mes <= $ate ) {
			$alvo = $mes->modify( "$ord $nome of this month" );
			if ( $alvo >= $de && $alvo <= $ate ) {
				$out[] = self::ocorrencia( $alvo->format( 'Y-m-d' ), $r['hora_inicio'], $r['hora_fim'] ?? '', $tz );
			}
			$mes = $mes->modify( 'first day of next month' );
		}
		return $out;
	}
}
