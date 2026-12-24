<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Ics;
use MaisBlog\Agenda\Seo;
use MaisBlog\Agenda\Vista\Formato;

/** Evento sem horário definido: gravado com início 00:00 e sem término; o site nunca mostra "00:00". */
final class TestSemHorario extends AgendaTestCase {

	private function evento( string $hi, string $hf = '' ): int {
		return Fabrica::evento(
			[
				'titulo' => 'Acústico Teste',
				'cidade' => 'americana',
				'regra'  => [ 'tipo' => 'unico', 'data' => '2030-12-30', 'hora_inicio' => $hi, 'hora_fim' => $hf ],
			]
		);
	}

	private function agora(): \DateTimeImmutable {
		return new \DateTimeImmutable( '2030-12-01 12:00:00', wp_timezone() );
	}

	public function test_formato(): void {
		$this->assertSame( 'Horário a confirmar', Formato::horario( '2030-12-30 00:00:00', '2030-12-31 00:00:00' ) );
		$this->assertSame( '00:00 até 04:00', Formato::horario( '2030-12-30 00:00:00', '2030-12-30 04:00:00' ), 'meia-noite de verdade tem término' );
		$this->assertSame( '19:00', Formato::horario( '2030-12-30 19:00:00', '2030-12-31 00:00:00' ) );
		$this->assertSame( '14:00 até 17:00', Formato::horario( '2030-12-30 14:00:00', '2030-12-30 17:00:00' ) );
	}

	public function test_grade_do_calendario_sem_hora(): void {
		$item = [ 'categoria' => '', 'permalink' => 'https://x.test/', 'titulo' => 'Acústico', 'inicio' => '2030-12-30 00:00:00', 'fim' => '2030-12-31 00:00:00' ];
		$html = Formato::parte( 'calendario-evento', [ 'item' => $item ] );
		$this->assertStringNotContainsString( '00:00', $html );
		$this->assertStringContainsString( 'Acústico', $html );
		$this->assertStringContainsString( '19:00', Formato::parte( 'calendario-evento', [ 'item' => [ 'inicio' => '2030-12-30 19:00:00' ] + $item ] ) );
	}

	public function test_dados_estruturados_so_com_a_data(): void {
		$dados = Seo::json_ld( $this->evento( '00:00' ), $this->agora() );
		$this->assertSame( '2030-12-30', $dados['startDate'] );
		$this->assertArrayNotHasKey( 'endDate', $dados );
		$dados = Seo::json_ld( $this->evento( '19:00' ), $this->agora() );
		$this->assertStringStartsWith( '2030-12-30T19:00:00', $dados['startDate'] );
	}

	public function test_ics_vira_dia_inteiro(): void {
		$ics = (string) Ics::evento( $this->evento( '00:00' ), $this->agora() );
		$this->assertStringContainsString( "DTSTART;VALUE=DATE:20301230\r\n", $ics );
		$this->assertStringContainsString( "DTEND;VALUE=DATE:20301231\r\n", $ics );
		$ics = (string) Ics::evento( $this->evento( '19:00' ), $this->agora() );
		$this->assertStringContainsString( 'DTSTART:2030', $ics );
	}
}
