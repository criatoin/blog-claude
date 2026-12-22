<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Ocorrencias;

class TestImportarRest extends AgendaTestCase {

	private int $admin;

	public function set_up(): void {
		parent::set_up();
		$this->admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $this->admin );
		do_action( 'rest_api_init' );
	}

	private function regra( array $extra = [] ): array {
		return $extra + [ 'tipo' => 'semanal', 'dias' => [ 5 ], 'hora_inicio' => '20:00', 'hora_fim' => '', 'de' => '2026-12-01', 'ate' => '2026-12-31' ];
	}

	private function corpo( array $extra = [] ): array {
		return $extra + [
			'titulo'    => 'Noite de Jazz',
			'descricao' => '<p>Show <b>gratuito</b></p>',
			'cidade'    => 'americana',
			'categoria' => 'show',
			'local'     => [ 'nome' => 'Bar do Jazz', 'rua' => 'Rua das Flores', 'numero' => '100', 'bairro' => 'Centro' ],
			'regra'     => $this->regra(),
			'capa_id'   => Fabrica::capa( 0 ),
			'chave'     => 'release-123',
			'fonte'     => 'Release da prefeitura',
		];
	}

	private function chamar( string $rota, array $corpo = [] ): \WP_REST_Response {
		$req = new \WP_REST_Request( 'POST', '/agenda/v1' . $rota );
		$req->set_header( 'content-type', 'application/json' );
		$req->set_body( wp_json_encode( $corpo ) );
		return rest_do_request( $req );
	}

	private function total( string $tipo ): int {
		return count( get_posts( [ 'post_type' => $tipo, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'agenda_incluir_restritos' => true ] ) );
	}

	public function test_sem_permissao_recusa(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->chamar( '/importar', $this->corpo() )->get_status() );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$this->assertSame( 403, $this->chamar( '/importar', $this->corpo() )->get_status() );
		$this->assertSame( 0, $this->total( 'agenda_evento' ) );
	}

	public function test_importar_cria_rascunho_validado(): void {
		$r = $this->chamar( '/importar', $this->corpo() );
		$this->assertSame( 201, $r->get_status(), wp_json_encode( $r->get_data() ) );
		$d  = $r->get_data();
		$id = $d['id'];
		$this->assertTrue( $d['novo'] );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertTrue( (bool) get_post_meta( $id, '_agenda_gratuito', true ) );
		$this->assertSame( [ 'americana' ], wp_get_object_terms( $id, 'agenda_cidade', [ 'fields' => 'slugs' ] ) );
		$this->assertSame( [ 'show' ], wp_get_object_terms( $id, 'agenda_categoria', [ 'fields' => 'slugs' ] ) );
		$this->assertGreaterThan( 0, (int) get_post_thumbnail_id( $id ) );
		$this->assertSame( 'Show gratuito', get_post_field( 'post_content', $id ) );
		$this->assertCount( 4, Ocorrencias::do_evento( $id ) );
		$this->assertSame( 'release-123', get_post_meta( $id, '_agenda_release_chave', true ) );
		$this->assertSame( 'release', get_post_meta( $id, '_agenda_fonte', true ) );
		$this->assertSame( 'Release da prefeitura', get_post_meta( $id, '_agenda_fonte_texto', true ) );
		$this->assertNotEmpty( get_post_meta( $id, '_agenda_validado', true ) );
		$this->assertNotSame( '', $d['edit_url'] );
		$this->assertNotSame( '', $d['preview_url'] );
	}

	public function test_importar_cria_local_novo_publicado(): void {
		$d = $this->chamar( '/importar', $this->corpo() )->get_data();
		$this->assertTrue( $d['local_novo'] );
		$local = $d['local_id'];
		$this->assertSame( 'publish', get_post_status( $local ) );
		$this->assertSame( 'Rua das Flores', get_post_meta( $local, '_agenda_rua', true ) );
		$this->assertSame( [ 'americana' ], wp_get_object_terms( $local, 'agenda_cidade', [ 'fields' => 'slugs' ] ) );
		$this->assertSame( $d['id'], (int) get_post_meta( $local, '_agenda_criado_por_release', true ) );
		$this->assertSame( $local, (int) get_post_meta( $d['id'], '_agenda_local_id', true ) );
	}

	public function test_importar_casa_local_com_aspas_e_acentos(): void {
		$existente = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'draft', 'post_title' => 'Teatro Municipal “Lulu Benencase”' ] );
		wp_set_object_terms( $existente, [ 'americana' ], 'agenda_cidade' );
		wp_update_post( [ 'ID' => $existente, 'post_status' => 'publish' ] );

		$d = $this->chamar( '/importar', $this->corpo( [ 'local' => [ 'nome' => 'teatro municipal lulu benencase' ] ] ) )->get_data();
		$this->assertSame( $existente, $d['local_id'] );
		$this->assertFalse( $d['local_novo'] );

		$outra = $this->chamar( '/importar', $this->corpo( [ 'chave' => 'r2', 'cidade' => 'nova-odessa', 'local' => [ 'nome' => 'Teatro Municipal "Lulu Benencase"' ] ] ) )->get_data();
		$this->assertNotSame( $existente, $outra['local_id'] );
		$this->assertTrue( $outra['local_novo'] );
	}

	public function test_importar_mesma_chave_devolve_existente(): void {
		$a = $this->chamar( '/importar', $this->corpo() );
		$antes = $this->total( 'agenda_evento' );
		$b = $this->chamar( '/importar', $this->corpo() );
		$this->assertSame( 200, $b->get_status() );
		$this->assertFalse( $b->get_data()['novo'] );
		$this->assertSame( $a->get_data()['id'], $b->get_data()['id'] );
		$this->assertSame( $antes, $this->total( 'agenda_evento' ) );
	}

	public function test_importar_invalido_nao_deixa_lixo(): void {
		$r = $this->chamar( '/importar', $this->corpo( [ 'regra' => $this->regra( [ 'dias' => [] ] ) ] ) );
		$this->assertSame( 422, $r->get_status() );
		$this->assertNotEmpty( $r->get_data()['code'] );
		$this->assertNotEmpty( $r->get_data()['message'] );
		$this->assertSame( 0, $this->total( 'agenda_evento' ) );
		$this->assertSame( 0, $this->total( 'agenda_local' ) );
	}

	public function test_publicar_duas_vezes_e_idempotente(): void {
		$id = $this->chamar( '/importar', $this->corpo() )->get_data()['id'];
		$r  = $this->chamar( "/importar/{$id}/publicar" );
		$this->assertSame( 200, $r->get_status() );
		$this->assertSame( 'publish', $r->get_data()['status'] );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$r2 = $this->chamar( "/importar/{$id}/publicar" );
		$this->assertSame( 200, $r2->get_status() );
		$this->assertSame( 'publish', $r2->get_data()['status'] );
	}

	public function test_publicar_evento_que_nao_e_de_release_recusa(): void {
		$id = Fabrica::evento( [ 'status' => 'draft' ] );
		$r  = $this->chamar( "/importar/{$id}/publicar" );
		$this->assertSame( 404, $r->get_status() );
		$this->assertSame( 'agenda_nao_e_de_release', $r->get_data()['code'] );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertSame( 404, $this->chamar( "/importar/{$id}/descartar" )->get_status() );
	}

	public function test_descartar_leva_local_criado_e_poupa_local_em_uso(): void {
		$d  = $this->chamar( '/importar', $this->corpo() )->get_data();
		$r  = $this->chamar( "/importar/{$d['id']}/descartar" );
		$this->assertSame( 200, $r->get_status() );
		$this->assertSame( 'trash', $r->get_data()['status'] );
		$this->assertSame( 'trash', get_post_status( $d['local_id'] ) );

		$e = $this->chamar( '/importar', $this->corpo( [ 'chave' => 'r2' ] ) )->get_data();
		$f = $this->chamar( '/importar', $this->corpo( [ 'chave' => 'r3', 'local' => [ 'nome' => 'Bar do Jazz' ] ] ) )->get_data();
		$this->assertSame( $e['local_id'], $f['local_id'] );
		$this->chamar( "/importar/{$e['id']}/descartar" );
		$this->assertSame( 'trash', get_post_status( $e['id'] ) );
		$this->assertSame( 'publish', get_post_status( $e['local_id'] ) );
	}

	public function test_curador_sem_manage_options_invalido_nao_deixa_lixo(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'agenda_curador' ] ) );
		$this->assertFalse( current_user_can( 'manage_options' ) );
		$r = $this->chamar( '/importar', $this->corpo( [ 'regra' => $this->regra( [ 'dias' => [] ] ) ] ) );
		$this->assertSame( 422, $r->get_status() );
		$this->assertSame( 0, $this->total( 'agenda_evento' ) );
		$this->assertSame( 0, $this->total( 'agenda_local' ) );
		$this->assertSame( 201, $this->chamar( '/importar', $this->corpo() )->get_status() );
	}

	public function test_chave_de_evento_descartado_nao_reimporta(): void {
		$d = $this->chamar( '/importar', $this->corpo() )->get_data();
		$this->chamar( "/importar/{$d['id']}/descartar" );
		$antes = $this->total( 'agenda_evento' );
		$r     = $this->chamar( '/importar', $this->corpo() );
		$this->assertSame( 200, $r->get_status() );
		$this->assertFalse( $r->get_data()['novo'] );
		$this->assertSame( 'trash', $r->get_data()['status'] );
		$this->assertSame( $d['id'], $r->get_data()['id'] );
		$this->assertSame( $antes, $this->total( 'agenda_evento' ) );
	}

	public function test_publicar_descartado_devolve_409(): void {
		$d = $this->chamar( '/importar', $this->corpo() )->get_data();
		$this->chamar( "/importar/{$d['id']}/descartar" );
		$r = $this->chamar( "/importar/{$d['id']}/publicar" );
		$this->assertSame( 409, $r->get_status() );
		$this->assertSame( 'agenda_descartado', $r->get_data()['code'] );
		$this->assertSame( 'trash', get_post_status( $d['id'] ) );
	}

	public function test_descartar_duas_vezes_e_idempotente(): void {
		$d = $this->chamar( '/importar', $this->corpo() )->get_data();
		$this->chamar( "/importar/{$d['id']}/descartar" );
		$r = $this->chamar( "/importar/{$d['id']}/descartar" );
		$this->assertSame( 200, $r->get_status() );
		$this->assertSame( 'trash', $r->get_data()['status'] );
	}

	public function test_casa_local_exato_mesmo_com_mais_de_20_parecidos(): void {
		for ( $i = 1; $i <= 25; $i++ ) {
			$l = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'draft', 'post_title' => "Bar do Jazz Extra $i" ] );
			wp_set_object_terms( $l, [ 'americana' ], 'agenda_cidade' );
			wp_update_post( [ 'ID' => $l, 'post_status' => 'publish' ] );
		}
		$alvo = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'draft', 'post_title' => 'Bar do Jazz' ] );
		wp_set_object_terms( $alvo, [ 'americana' ], 'agenda_cidade' );
		wp_update_post( [ 'ID' => $alvo, 'post_status' => 'publish' ] );
		$d = $this->chamar( '/importar', $this->corpo() )->get_data();
		$this->assertSame( $alvo, $d['local_id'] );
		$this->assertFalse( $d['local_novo'] );
	}
}
