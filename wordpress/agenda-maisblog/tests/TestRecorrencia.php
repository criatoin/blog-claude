<?php
namespace MaisBlog\Agenda\Tests;

use InvalidArgumentException;
use MaisBlog\Agenda\Recorrencia;
use PHPUnit\Framework\TestCase;

class TestRecorrencia extends TestCase {

	private function tz(): \DateTimeZone {
		return new \DateTimeZone( 'America/Sao_Paulo' );
	}

	private function inicios( array $regra ): array {
		return array_column( Recorrencia::gerar( $regra, $this->tz() ), 'inicio' );
	}

	public function test_unico(): void {
		$r = Recorrencia::gerar( [ 'tipo' => 'unico', 'data' => '2026-12-05', 'hora_inicio' => '20:00', 'hora_fim' => '23:00' ], $this->tz() );
		$this->assertSame( [ [ 'inicio' => '2026-12-05 20:00:00', 'fim' => '2026-12-05 23:00:00' ] ], $r );
	}

	public function test_cruza_meia_noite(): void {
		$r = Recorrencia::gerar( [ 'tipo' => 'unico', 'data' => '2026-12-05', 'hora_inicio' => '22:00', 'hora_fim' => '02:00' ], $this->tz() );
		$this->assertSame( '2026-12-05 22:00:00', $r[0]['inicio'] );
		$this->assertSame( '2026-12-06 02:00:00', $r[0]['fim'] );
	}

	public function test_hora_fim_vazia_e_valida(): void {
		$this->assertNull( Recorrencia::validar( [ 'tipo' => 'unico', 'data' => '2026-12-20', 'hora_inicio' => '18:00', 'hora_fim' => '' ], $this->tz() ) );
	}

	public function test_hora_fim_vazia_termina_meia_noite(): void {
		$r = Recorrencia::gerar( [ 'tipo' => 'unico', 'data' => '2026-12-20', 'hora_inicio' => '18:00', 'hora_fim' => '' ], $this->tz() );
		$this->assertSame( [ [ 'inicio' => '2026-12-20 18:00:00', 'fim' => '2026-12-21 00:00:00' ] ], $r );
	}

	public function test_hora_inicio_vazia_continua_invalida(): void {
		$this->assertSame( 'Horário inválido.', Recorrencia::validar( [ 'tipo' => 'unico', 'data' => '2026-12-20', 'hora_inicio' => '', 'hora_fim' => '' ], $this->tz() ) );
	}

	public function test_avulsas_linha_sem_fim(): void {
		$regra = [ 'tipo' => 'avulsas', 'datas' => [
			[ 'data' => '2026-12-20', 'hora_inicio' => '18:00', 'hora_fim' => '' ],
			[ 'data' => '2026-12-22', 'hora_inicio' => '18:00', 'hora_fim' => '20:00' ],
		] ];
		$this->assertNull( Recorrencia::validar( $regra, $this->tz() ) );
		$r = Recorrencia::gerar( $regra, $this->tz() );
		$this->assertSame( [ 'inicio' => '2026-12-20 18:00:00', 'fim' => '2026-12-21 00:00:00' ], $r[0] );
		$this->assertSame( [ 'inicio' => '2026-12-22 18:00:00', 'fim' => '2026-12-22 20:00:00' ], $r[1] );
	}

	public function test_semanal_e_mensal_sem_fim(): void {
		$s = Recorrencia::gerar( [ 'tipo' => 'semanal', 'dias' => [ 4 ], 'hora_inicio' => '20:00', 'hora_fim' => '', 'de' => '2026-12-01', 'ate' => '2026-12-07' ], $this->tz() );
		$this->assertSame( [ [ 'inicio' => '2026-12-03 20:00:00', 'fim' => '2026-12-04 00:00:00' ] ], $s );
		$m = Recorrencia::gerar( [ 'tipo' => 'mensal', 'ordem' => 1, 'dia_semana' => 5, 'hora_inicio' => '21:00', 'hora_fim' => '', 'de' => '2026-12-01', 'ate' => '2026-12-31' ], $this->tz() );
		$this->assertSame( [ [ 'inicio' => '2026-12-04 21:00:00', 'fim' => '2026-12-05 00:00:00' ] ], $m );
	}

	public function test_semanal_quinta_e_sexta(): void {
		$this->assertSame(
			[ '2026-12-03 20:00:00', '2026-12-04 20:00:00', '2026-12-10 20:00:00', '2026-12-11 20:00:00' ],
			$this->inicios( [ 'tipo' => 'semanal', 'dias' => [ 4, 5 ], 'hora_inicio' => '20:00', 'hora_fim' => '23:00', 'de' => '2026-12-01', 'ate' => '2026-12-14' ] )
		);
	}

	public function test_mensal_primeira_sexta(): void {
		$this->assertSame(
			[ '2026-12-04 21:00:00', '2027-01-01 21:00:00', '2027-02-05 21:00:00' ],
			$this->inicios( [ 'tipo' => 'mensal', 'ordem' => 1, 'dia_semana' => 5, 'hora_inicio' => '21:00', 'hora_fim' => '02:00', 'de' => '2026-12-01', 'ate' => '2027-02-28' ] )
		);
	}

	public function test_mensal_ultima_sexta(): void {
		$r = Recorrencia::gerar( [ 'tipo' => 'mensal', 'ordem' => -1, 'dia_semana' => 5, 'hora_inicio' => '21:00', 'hora_fim' => '23:00', 'de' => '2026-12-01', 'ate' => '2026-12-31' ], $this->tz() );
		$this->assertSame( [ '2026-12-25 21:00:00' ], array_column( $r, 'inicio' ) );
	}

	public function test_avulsas_ordenadas(): void {
		$r = $this->inicios( [ 'tipo' => 'avulsas', 'datas' => [
			[ 'data' => '2026-12-20', 'hora_inicio' => '20:00', 'hora_fim' => '22:00' ],
			[ 'data' => '2026-12-05', 'hora_inicio' => '20:00', 'hora_fim' => '22:00' ],
			[ 'data' => '2026-12-12', 'hora_inicio' => '20:00', 'hora_fim' => '22:00' ],
		] ] );
		$this->assertSame( [ '2026-12-05 20:00:00', '2026-12-12 20:00:00', '2026-12-20 20:00:00' ], $r );
	}

	private function semanal( string $ate ): array {
		return [ 'tipo' => 'semanal', 'dias' => [ 4, 5 ], 'hora_inicio' => '20:00', 'hora_fim' => '23:00', 'de' => '2026-12-01', 'ate' => $ate ];
	}

	public function test_limite_12_meses(): void {
		$this->assertNotEmpty( Recorrencia::gerar( $this->semanal( '2027-12-01' ), $this->tz() ) );
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'A repetição pode durar no máximo 12 meses.' );
		Recorrencia::gerar( $this->semanal( '2027-12-02' ), $this->tz() );
	}

	public function test_validar_retorna_mensagem(): void {
		$this->assertNull( Recorrencia::validar( $this->semanal( '2027-12-01' ), $this->tz() ) );
		$this->assertSame( 'A repetição pode durar no máximo 12 meses.', Recorrencia::validar( $this->semanal( '2027-12-02' ), $this->tz() ) );
	}

	public function test_sem_ate_falha(): void {
		$regra = $this->semanal( '2026-12-14' );
		unset( $regra['ate'] );
		$this->expectException( InvalidArgumentException::class );
		Recorrencia::gerar( $regra, $this->tz() );
	}

	public function test_mais_de_20_avulsas_falha(): void {
		$datas = [];
		for ( $i = 1; $i <= 21; $i++ ) {
			$datas[] = [ 'data' => sprintf( '2026-12-%02d', $i ), 'hora_inicio' => '20:00', 'hora_fim' => '22:00' ];
		}
		$this->expectException( InvalidArgumentException::class );
		Recorrencia::gerar( [ 'tipo' => 'avulsas', 'datas' => $datas ], $this->tz() );
	}

	public function test_nenhuma_data_gerada(): void {
		$regra = [ 'tipo' => 'semanal', 'dias' => [ 1 ], 'hora_inicio' => '20:00', 'hora_fim' => '22:00', 'de' => '2026-12-02', 'ate' => '2026-12-06' ];
		$this->assertSame( 'Nenhuma data gerada para essa repetição.', Recorrencia::validar( $regra, $this->tz() ) );
	}

	public function test_entradas_invalidas(): void {
		$tz = $this->tz();
		$this->assertNotNull( Recorrencia::validar( [ 'tipo' => 'xyz' ], $tz ) );
		$this->assertNotNull( Recorrencia::validar( [ 'tipo' => 'unico', 'data' => '2026-13-45', 'hora_inicio' => '20:00', 'hora_fim' => '22:00' ], $tz ) );
		$this->assertNotNull( Recorrencia::validar( [ 'tipo' => 'unico', 'data' => '2026-12-05', 'hora_inicio' => '25:00', 'hora_fim' => '22:00' ], $tz ) );
		$base = $this->semanal( '2026-12-14' );
		$this->assertNotNull( Recorrencia::validar( array_merge( $base, [ 'dias' => [] ] ), $tz ) );
		$this->assertNotNull( Recorrencia::validar( array_merge( $base, [ 'dias' => [ 8 ] ] ), $tz ) );
		$this->assertNotNull( Recorrencia::validar( array_merge( $base, [ 'ate' => '2026-11-30' ] ), $tz ) );
		$m = [ 'tipo' => 'mensal', 'ordem' => 5, 'dia_semana' => 5, 'hora_inicio' => '21:00', 'hora_fim' => '23:00', 'de' => '2026-12-01', 'ate' => '2026-12-31' ];
		$this->assertNotNull( Recorrencia::validar( $m, $tz ) );
		$this->assertNotNull( Recorrencia::validar( array_merge( $m, [ 'ordem' => 1, 'dia_semana' => 0 ] ), $tz ) );
	}
}
