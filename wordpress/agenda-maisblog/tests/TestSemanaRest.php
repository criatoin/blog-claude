<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Ocorrencias;

class TestSemanaRest extends AgendaTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		do_action( 'rest_api_init' );
	}

	private function regra( array $extra = [] ): array {
		return $extra + [ 'tipo' => 'semanal', 'dias' => [ 4, 5, 6 ], 'hora_inicio' => '20:00', 'hora_fim' => '', 'de' => '2026-12-01', 'ate' => '2026-12-31' ];
	}

	private function chamar( array $q ): \WP_REST_Response {
		$req = new \WP_REST_Request( 'GET', '/agenda/v1/semana' );
		$req->set_query_params( $q );
		return rest_do_request( $req );
	}

	private function janela( string $de = '2026-12-17', string $ate = '2026-12-23' ): array {
		return [ 'de' => $de, 'ate' => $ate ];
	}

	public function test_sem_permissao(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->chamar( $this->janela() )->get_status() );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$this->assertSame( 403, $this->chamar( $this->janela() )->get_status() );
	}

	public function test_datas_invalidas(): void {
		$r = $this->chamar( [ 'ate' => '2026-12-23' ] );
		$this->assertSame( 400, $r->get_status() );
		$this->assertSame( 400, $this->chamar( [ 'de' => '2026-13-01', 'ate' => '2026-12-23' ] )->get_status() );
		$this->assertSame( 400, $this->chamar( [ 'de' => '2026-02-30', 'ate' => '2026-03-02' ] )->get_status() );
		$this->assertSame( 400, $this->chamar( $this->janela( '2026-12-23', '2026-12-17' ) )->get_status() );
		$r = $this->chamar( $this->janela( '2026-12-01', '2026-12-15' ) );
		$this->assertSame( 400, $r->get_status() );
		$this->assertSame( 'agenda_semana_datas', $r->as_error()->get_error_code() );
		$this->assertSame( 200, $this->chamar( $this->janela( '2026-12-01', '2026-12-14' ) )->get_status() );
	}

	public function test_agrupa_por_evento(): void {
		// 2026-12-17 qui, 18 sex, 19 sab.
		Fabrica::evento( [ 'titulo' => 'Feira semanal', 'regra' => $this->regra() ] );
		$d = $this->chamar( $this->janela() )->get_data();
		$this->assertSame( '2026-12-17', $d['de'] );
		$this->assertSame( '2026-12-23', $d['ate'] );
		$this->assertCount( 1, $d['eventos'] );
		$this->assertCount( 3, $d['eventos'][0]['ocorrencias'] );
		$this->assertSame( '2026-12-17 20:00:00', $d['eventos'][0]['ocorrencias'][0]['inicio'] );
		$this->assertArrayHasKey( 'fim', $d['eventos'][0]['ocorrencias'][0] );
	}

	public function test_ordem_pela_primeira_ocorrencia_da_janela(): void {
		$b = Fabrica::evento( [ 'titulo' => 'B depois', 'regra' => $this->regra( [ 'dias' => [ 6 ] ] ) ] );
		$a = Fabrica::evento( [ 'titulo' => 'A antes', 'regra' => $this->regra( [ 'dias' => [ 4 ] ] ) ] );
		$d = $this->chamar( $this->janela() )->get_data();
		$this->assertSame( [ $a, $b ], array_column( $d['eventos'], 'evento_id' ) );
	}

	public function test_exclui_nao_publicos(): void {
		Fabrica::evento( [ 'titulo' => 'Rascunho', 'status' => 'draft', 'regra' => $this->regra() ] );
		Fabrica::evento( [ 'titulo' => 'Cancelado', 'cancelado' => true, 'regra' => $this->regra() ] );
		$id = Fabrica::evento( [ 'titulo' => 'Ocorrencia cancelada', 'regra' => $this->regra( [ 'dias' => [ 4 ] ] ) ] );
		foreach ( Ocorrencias::do_evento( $id ) as $o ) {
			Ocorrencias::cancelar( (int) $o->id );
		}
		$this->assertSame( [], $this->chamar( $this->janela() )->get_data()['eventos'] );
	}

	public function test_campos(): void {
		$id = Fabrica::evento( [ 'titulo' => 'Show', 'cidade' => 'americana', 'categoria' => 'show', 'local' => 'Teatro X', 'gratuito' => true, 'regra' => $this->regra( [ 'dias' => [ 2, 4 ] ] ) ] );
		Fabrica::capa( $id );
		$e = $this->chamar( $this->janela() )->get_data()['eventos'][0];
		$this->assertSame( $id, $e['evento_id'] );
		$this->assertSame( 'Show', $e['titulo'] );
		$this->assertSame( 'Americana', $e['cidade'] );
		$this->assertSame( 'americana', $e['cidade_slug'] );
		$this->assertSame( 'Teatro X', $e['local_nome'] );
		$this->assertTrue( $e['gratuito'] );
		$this->assertSame( '2026-12-31', $e['ultima_data'] );
		$this->assertSame( '2026-12-01', $e['primeira_data'] );
		$this->assertNotEmpty( $e['permalink'] );
		$this->assertStringNotContainsString( '-768x', $e['capa_url'] );
		$this->assertArrayHasKey( 'preco', $e );
		$this->assertArrayHasKey( 'categoria_nome', $e );
		$this->assertArrayHasKey( 'nivel', $e );
	}

	public function test_janela_vazia(): void {
		$r = $this->chamar( $this->janela( '2030-01-01', '2030-01-07' ) );
		$this->assertSame( 200, $r->get_status() );
		$this->assertSame( [], $r->get_data()['eventos'] );
	}

	public function test_ocorrencia_de_ontem_sem_fim_nao_vaza(): void {
		// Quarta 20:00 sem hora de fim: fim = quinta 00:00; janela começando na quinta não deve trazê-la.
		Fabrica::evento( [ 'titulo' => 'So quarta', 'regra' => $this->regra( [ 'dias' => [ 3 ], 'de' => '2026-12-16', 'ate' => '2026-12-16' ] ) ] );
		$d = $this->chamar( $this->janela( '2026-12-17', '2026-12-23' ) )->get_data();
		$this->assertSame( [], $d['eventos'] );
		$this->assertFalse( $d['cortado'] );
	}

	public function test_ultima_data_ignora_canceladas(): void {
		$id = Fabrica::evento( [ 'titulo' => 'Serie', 'regra' => $this->regra( [ 'dias' => [ 4 ] ] ) ] );
		$o  = Ocorrencias::do_evento( $id );
		Ocorrencias::cancelar( (int) end( $o )->id );
		$e = $this->chamar( $this->janela() )->get_data()['eventos'][0];
		$this->assertSame( '2026-12-24', $e['ultima_data'] );
	}
}
