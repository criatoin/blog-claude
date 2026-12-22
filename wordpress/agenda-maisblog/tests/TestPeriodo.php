<?php
namespace MaisBlog\Agenda\Tests;

use DateTimeImmutable;
use DateTimeZone;
use MaisBlog\Agenda\Periodo;
use WP_UnitTestCase;

class TestPeriodo extends WP_UnitTestCase {

	private function agora( string $s ): DateTimeImmutable {
		return new DateTimeImmutable( $s, new DateTimeZone( 'America/Sao_Paulo' ) );
	}

	public function test_hoje_as_2350_e_0010(): void {
		$this->assertSame(
			[ '2026-12-04 23:50:00', '2026-12-04 23:59:59' ],
			Periodo::intervalo( 'hoje', $this->agora( '2026-12-04 23:50:00' ) )
		);
		$this->assertSame(
			[ '2026-12-05 00:10:00', '2026-12-05 23:59:59' ],
			Periodo::intervalo( 'hoje', $this->agora( '2026-12-05 00:10:00' ) )
		);
	}

	public function test_fim_de_semana_numa_terca(): void {
		$this->assertSame(
			[ '2026-12-04 00:00:00', '2026-12-06 23:59:59' ],
			Periodo::intervalo( 'fim-de-semana', $this->agora( '2026-12-01 10:00:00' ) )
		);
	}

	public function test_fim_de_semana_no_sabado(): void {
		$this->assertSame(
			[ '2026-12-05 15:30:00', '2026-12-06 23:59:59' ],
			Periodo::intervalo( 'fim-de-semana', $this->agora( '2026-12-05 15:30:00' ) )
		);
	}

	public function test_fim_de_semana_no_domingo(): void {
		$this->assertSame(
			[ '2026-12-06 09:00:00', '2026-12-06 23:59:59' ],
			Periodo::intervalo( 'fim-de-semana', $this->agora( '2026-12-06 09:00:00' ) )
		);
	}

	public function test_semana(): void {
		$this->assertSame(
			[ '2026-12-02 10:00:00', '2026-12-06 23:59:59' ],
			Periodo::intervalo( 'semana', $this->agora( '2026-12-02 10:00:00' ) )
		);
		$this->assertSame(
			[ '2026-12-06 10:00:00', '2026-12-06 23:59:59' ],
			Periodo::intervalo( 'semana', $this->agora( '2026-12-06 10:00:00' ) )
		);
	}

	public function test_mes(): void {
		$this->assertSame(
			[ '2026-12-15 08:00:00', '2026-12-31 23:59:59' ],
			Periodo::intervalo( 'mes', $this->agora( '2026-12-15 08:00:00' ) )
		);
		$this->assertSame(
			[ '2028-02-10 08:00:00', '2028-02-29 23:59:59' ],
			Periodo::intervalo( 'mes', $this->agora( '2028-02-10 08:00:00' ) )
		);
	}

	public function test_intervalo(): void {
		$this->assertSame(
			[ '2026-12-10 00:00:00', '2026-12-20 23:59:59' ],
			Periodo::intervalo( 'intervalo', $this->agora( '2026-12-01 10:00:00' ), '2026-12-10', '2026-12-20' )
		);
	}

	public function test_intervalo_maior_que_366_dias_e_cortado(): void {
		$r = Periodo::intervalo( 'intervalo', $this->agora( '2026-12-01 10:00:00' ), '2026-01-01', '2030-01-01' );
		$this->assertSame( '2026-01-01 00:00:00', $r[0] );
		$this->assertSame( '2027-01-02 23:59:59', $r[1] ); // 366 dias após o início.
	}

	public function test_intervalo_invalido_vira_proximos(): void {
		$agora    = $this->agora( '2026-12-01 10:00:00' );
		$esperado = [ '2026-12-01 10:00:00', '2027-03-01 23:59:59' ];
		$this->assertSame( $esperado, Periodo::intervalo( 'intervalo', $agora ) );
		$this->assertSame( $esperado, Periodo::intervalo( 'intervalo', $agora, 'lixo', '2026-12-20' ) );
		$this->assertSame( $esperado, Periodo::intervalo( 'intervalo', $agora, '2026-12-20', '2026-12-10' ) );
	}

	public function test_periodo_invalido_vira_proximos(): void {
		$agora = $this->agora( '2026-12-01 10:00:00' );
		$this->assertSame( [ '2026-12-01 10:00:00', '2027-03-01 23:59:59' ], Periodo::intervalo( 'xpto', $agora ) );
		$this->assertSame( [ '2026-12-01 10:00:00', '2027-03-01 23:59:59' ], Periodo::intervalo( 'proximos', $agora ) );
	}
}
