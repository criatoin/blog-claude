<?php
namespace MaisBlog\Agenda;

use MaisBlog\Agenda\Vista\Formato;

defined( 'ABSPATH' ) || exit;

/** Arquivo .ics (RFC 5545) de um evento: um VEVENT por ocorrência futura e não cancelada. */
final class Ics {

	private const MAX_OCORRENCIAS = 50;
	private const MAX_DESCRICAO   = 500;
	private const MAX_OCTETOS     = 75;

	public static function url( int $evento_id ): string {
		return trailingslashit( (string) get_permalink( $evento_id ) ) . 'ics/';
	}

	/** Cabeçalhos da resposta (o arquivo é baixado, nunca indexado). */
	public static function cabecalhos( int $evento_id ): array {
		$nome = sanitize_file_name( (string) get_post_field( 'post_name', $evento_id ) );
		return [
			'Content-Type'        => 'text/calendar; charset=utf-8',
			'Content-Disposition' => 'attachment; filename="' . ( '' !== $nome ? $nome : 'evento' ) . '.ics"',
			'X-Robots-Tag'        => 'noindex',
		];
	}

	/** null se o evento não é público, está cancelado ou não tem ocorrência futura não cancelada. */
	public static function evento( int $evento_id, \DateTimeImmutable $agora ): ?string {
		if ( ! Consulta::evento_visivel( $evento_id ) ) {
			return null;
		}
		$cancelado = trim( (string) get_post_meta( $evento_id, '_agenda_cancelado', true ) );
		if ( '' !== $cancelado && '0' !== $cancelado ) {
			return null;
		}
		$post  = get_post( $evento_id );
		$tz    = wp_timezone();
		$limite = $agora->setTimezone( $tz )->format( 'Y-m-d H:i:s' );
		$futuras = array_values(
			array_filter(
				Ocorrencias::do_evento( $evento_id ),
				static fn( $o ) => ! (int) $o->cancelada && $o->fim >= $limite
			)
		);
		if ( ! $futuras ) {
			return null;
		}

		$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$titulo  = self::texto( (string) $post->post_title );
		$url     = (string) get_permalink( $evento_id );
		$onde    = self::onde( $evento_id );
		$descr   = mb_substr( trim( preg_replace( '/[ \t]+/', ' ', self::texto( (string) $post->post_content ) ) ), 0, self::MAX_DESCRICAO );
		$estampa = $agora->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );

		$linhas = [ 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//maisblog//agenda//PT-BR', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH' ];
		foreach ( array_slice( $futuras, 0, self::MAX_OCORRENCIAS ) as $o ) {
			$linhas[] = 'BEGIN:VEVENT';
			$linhas[] = 'UID:agenda-' . (int) $o->id . '@' . $host;
			$linhas[] = 'DTSTAMP:' . $estampa;
			if ( Formato::sem_horario( $o->inicio, (string) $o->fim ) ) {
				$linhas[] = 'DTSTART;VALUE=DATE:' . str_replace( '-', '', substr( $o->inicio, 0, 10 ) ); // dia inteiro
				$linhas[] = 'DTEND;VALUE=DATE:' . str_replace( '-', '', substr( $o->fim, 0, 10 ) );
			} else {
				$linhas[] = 'DTSTART:' . self::utc( $o->inicio, $tz );
				$linhas[] = 'DTEND:' . self::utc( $o->fim, $tz );
			}
			$linhas[] = 'SUMMARY:' . self::escapar( $titulo );
			if ( '' !== $onde ) {
				$linhas[] = 'LOCATION:' . self::escapar( $onde );
			}
			$linhas[] = 'URL:' . $url;
			if ( '' !== $descr ) {
				$linhas[] = 'DESCRIPTION:' . self::escapar( $descr );
			}
			$linhas[] = 'END:VEVENT';
		}
		$linhas[] = 'END:VCALENDAR';

		return implode( '', array_map( static fn( string $l ): string => self::dobrar( $l ) . "\r\n", $linhas ) );
	}

	/** Texto puro: sem tags, entidades decodificadas, sem caracteres de controle (exceto quebra de linha). */
	private static function texto( string $v ): string {
		$v = html_entity_decode( wp_strip_all_tags( $v ), ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( '/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/', '', $v ) );
	}

	private static function utc( string $local, \DateTimeZone $tz ): string {
		return ( new \DateTimeImmutable( $local, $tz ) )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
	}

	/** Nome do local e endereço (o CEP nunca entra), só de local público. */
	private static function onde( int $evento_id ): string {
		$local = get_post( (int) get_post_meta( $evento_id, '_agenda_local_id', true ) );
		if ( ! $local || 'agenda_local' !== $local->post_type || 'publish' !== $local->post_status || '' !== (string) $local->post_password ) {
			return '';
		}
		$cidades = get_the_terms( $evento_id, 'agenda_cidade' );
		$cidade  = ( is_array( $cidades ) && $cidades ) ? reset( $cidades )->name : '';
		$end     = Formato::endereco( $local->ID, $cidade );
		return implode( ', ', array_filter( [ self::texto( (string) $local->post_title ), $end['linha'] ] ) );
	}

	/** \ ; , e quebras de linha (RFC 5545 §3.3.11). */
	private static function escapar( string $v ): string {
		$v = str_replace( [ '\\', ';', ',' ], [ '\\\\', '\;', '\\,' ], $v );
		return (string) preg_replace( '/\r\n|\r|\n/', '\\n', $v );
	}

	/** Dobra a linha em 75 octetos (continuação começa com um espaço), sem partir caractere UTF-8. */
	private static function dobrar( string $linha ): string {
		if ( strlen( $linha ) <= self::MAX_OCTETOS ) {
			return $linha;
		}
		$partes = [];
		$resto  = $linha;
		$tam    = self::MAX_OCTETOS;
		while ( strlen( $resto ) > $tam ) {
			$corte = $tam;
			while ( $corte > 0 && ( ord( $resto[ $corte ] ) & 0xC0 ) === 0x80 ) {
				--$corte; // não corta no meio de um caractere de vários bytes.
			}
			$partes[] = substr( $resto, 0, $corte );
			$resto    = substr( $resto, $corte );
			$tam      = self::MAX_OCTETOS - 1; // o espaço inicial da continuação conta.
		}
		$partes[] = $resto;
		return implode( "\r\n ", $partes );
	}
}
