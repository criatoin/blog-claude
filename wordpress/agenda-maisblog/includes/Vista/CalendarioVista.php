<?php
namespace MaisBlog\Agenda\Vista;

use MaisBlog\Agenda\Calendario;

defined( 'ABSPATH' ) || exit;

/** HTML das grades mensal e semanal (os dados vêm de Calendario). */
final class CalendarioVista {

	public static function mes( array $f ): string {
		$dados = Calendario::mes( (string) ( $f['mes'] ?? '' ), $f, self::agora( $f ) );
		return Formato::parte( 'calendario-mes', [ 'dados' => $dados, 'f' => $f, 'cidade' => self::cidade( $f ) ] );
	}

	public static function semana( array $f ): string {
		$dados = Calendario::semana( (string) ( $f['semana'] ?? '' ), $f, self::agora( $f ) );
		return Formato::parte( 'calendario-semana', [ 'dados' => $dados, 'f' => $f, 'cidade' => self::cidade( $f ) ] );
	}

	/** Filtros que as grades preservam nos links de navegação (nunca período, dia, página nem a própria grade). */
	public static function base( array $f ): array {
		return array_diff_key( $f, [ 'cidade' => 1, 'pagina' => 1, 'periodo' => 1, 'de' => 1, 'ate' => 1, 'visao' => 1, 'mes' => 1, 'semana' => 1 ] );
	}

	/** Link da lista de um dia (a lista é a visão padrão). */
	public static function link_do_dia( ?string $cidade, array $f, string $dia ): string {
		return Formato::url_lista( $cidade, self::base( $f ) + [ 'periodo' => 'intervalo', 'de' => $dia, 'ate' => $dia ] );
	}

	private static function agora( array $f ): \DateTimeImmutable {
		return ( $f['agora'] ?? null ) instanceof \DateTimeImmutable ? $f['agora'] : new \DateTimeImmutable( 'now', wp_timezone() );
	}

	private static function cidade( array $f ): ?string {
		return isset( $f['cidade'] ) && '' !== $f['cidade'] ? (string) $f['cidade'] : null;
	}
}
