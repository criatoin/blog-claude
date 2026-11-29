<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Recorrencia;

class TestOcorrencias extends AgendaTestCase {

	private function semanal( string $hora ): array {
		return [ 'tipo' => 'semanal', 'dias' => [ 5 ], 'hora_inicio' => $hora, 'hora_fim' => '23:00', 'de' => '2026-12-01', 'ate' => '2026-12-31' ];
	}

	private function datas( array $regra ): array {
		return Recorrencia::gerar( $regra, wp_timezone() );
	}

	public function test_sincronizar_substitui(): void {
		$id = Fabrica::evento();
		Ocorrencias::sincronizar( $id, $this->datas( $this->semanal( '20:00' ) ) );
		$this->assertCount( 4, Ocorrencias::do_evento( $id ) );

		Ocorrencias::sincronizar( $id, [ [ 'inicio' => '2027-01-01 20:00:00', 'fim' => '2027-01-01 23:00:00' ] ] );
		$linhas = Ocorrencias::do_evento( $id );
		$this->assertCount( 1, $linhas );
		$this->assertSame( '2027-01-01 20:00:00', $linhas[0]->inicio );
		$this->assertSame( '2027-01-01 23:00:00', Ocorrencias::ultima_data( $id ) );
		$this->assertNull( Ocorrencias::ultima_data( Fabrica::evento() ) );
	}

	public function test_regerar_preserva_cancelada(): void {
		$id = Fabrica::evento( [ 'regra' => $this->semanal( '20:00' ) ] );
		$linhas = Ocorrencias::do_evento( $id );
		$this->assertSame( '2026-12-11 20:00:00', $linhas[1]->inicio ); // 04, 11, 18, 25.
		$alvo = null;
		foreach ( $linhas as $l ) {
			if ( '2026-12-11' === substr( $l->inicio, 0, 10 ) ) {
				$alvo = $l;
			}
		}
		Ocorrencias::cancelar( (int) $alvo->id );

		Ocorrencias::sincronizar( $id, $this->datas( $this->semanal( '21:00' ) ) );
		$novas = Ocorrencias::do_evento( $id );
		$this->assertCount( 4, $novas );
		foreach ( $novas as $n ) {
			$this->assertStringEndsWith( '21:00:00', $n->inicio );
			$esperado = '2026-12-11' === substr( $n->inicio, 0, 10 ) ? 1 : 0;
			$this->assertSame( $esperado, (int) $n->cancelada, $n->inicio );
		}
	}

	public function test_do_evento_so_futuras(): void {
		$id = Fabrica::evento();
		Ocorrencias::sincronizar(
			$id,
			[
				[ 'inicio' => '2000-01-01 10:00:00', 'fim' => '2000-01-01 11:00:00' ],
				[ 'inicio' => '2999-01-01 10:00:00', 'fim' => '2999-01-01 11:00:00' ],
			]
		);
		$this->assertCount( 2, Ocorrencias::do_evento( $id ) );
		$fut = Ocorrencias::do_evento( $id, true );
		$this->assertCount( 1, $fut );
		$this->assertSame( '2999-01-01 10:00:00', $fut[0]->inicio );
	}

	public function test_cancelar_serie_marca_todas_e_meta(): void {
		$id = Fabrica::evento( [ 'regra' => $this->semanal( '20:00' ) ] );
		$outro = Fabrica::evento( [ 'regra' => $this->semanal( '20:00' ) ] );
		Ocorrencias::cancelar_serie( $id );
		foreach ( Ocorrencias::do_evento( $id ) as $o ) {
			$this->assertSame( 1, (int) $o->cancelada );
		}
		$this->assertTrue( (bool) get_post_meta( $id, '_agenda_cancelado', true ) );
		foreach ( Ocorrencias::do_evento( $outro ) as $o ) {
			$this->assertSame( 0, (int) $o->cancelada );
		}
	}

	public function test_apagar_post_apaga_ocorrencias(): void {
		$id = Fabrica::evento( [ 'regra' => $this->semanal( '20:00' ) ] );
		$outro = Fabrica::evento( [ 'regra' => $this->semanal( '20:00' ) ] );
		$this->assertNotEmpty( Ocorrencias::do_evento( $id ) );
		// Exclusão definitiva da Agenda é só de administrador (Guarda::recusar_exclusao).
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		wp_delete_post( $id, true );
		$this->assertSame( [], Ocorrencias::do_evento( $id ) );
		$this->assertNotEmpty( Ocorrencias::do_evento( $outro ) );
	}

	public function test_sincronizar_data_invalida_nao_apaga_existentes(): void {
		$id    = Fabrica::evento( [ 'regra' => $this->semanal( '20:00' ) ] );
		$antes = Ocorrencias::do_evento( $id );
		try {
			Ocorrencias::sincronizar(
				$id,
				[
					[ 'inicio' => '2027-01-01 20:00:00', 'fim' => '2027-01-01 23:00:00' ],
					[ 'inicio' => '2026-13-45 20:00:00', 'fim' => '2026-13-45 23:00:00' ],
				]
			);
			$this->fail( 'Deveria lançar InvalidArgumentException.' );
		} catch ( \InvalidArgumentException $e ) {
			$this->assertNotEmpty( $e->getMessage() );
		}
		$this->assertEquals( $antes, Ocorrencias::do_evento( $id ) );
	}

	public function test_sincronizar_fim_antes_do_inicio_lanca(): void {
		$id    = Fabrica::evento( [ 'regra' => $this->semanal( '20:00' ) ] );
		$antes = Ocorrencias::do_evento( $id );
		$this->expectException( \InvalidArgumentException::class );
		try {
			Ocorrencias::sincronizar( $id, [ [ 'inicio' => '2027-01-01 20:00:00', 'fim' => '2027-01-01 19:00:00' ] ] );
		} finally {
			$this->assertEquals( $antes, Ocorrencias::do_evento( $id ) );
		}
	}

	/** Intencional: lista vazia significa "sem datas" e limpa a série. */
	public function test_sincronizar_vazio_limpa_a_serie(): void {
		$id = Fabrica::evento( [ 'regra' => $this->semanal( '20:00' ) ] );
		Ocorrencias::sincronizar( $id, [] );
		$this->assertSame( [], Ocorrencias::do_evento( $id ) );
	}
}
