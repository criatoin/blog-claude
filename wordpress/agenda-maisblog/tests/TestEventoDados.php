<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\EventoDados;

class TestEventoDados extends AgendaTestCase {

	private int $curador;
	private int $local;

	public function set_up(): void {
		parent::set_up();
		$this->curador = self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
		$this->local   = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => 'Teatro Municipal' ] );
	}

	private function dados( array $extra = [] ): array {
		return $extra + [
			'cidade'        => 'americana',
			'local_id'      => (string) $this->local,
			'gratuito'      => '1',
			'classificacao' => 'livre',
			'regra'         => [ 'tipo' => 'semanal', 'dias' => [ 5 ], 'hora_inicio' => '20:00', 'hora_fim' => '23:00', 'de' => '2026-12-01', 'ate' => '2026-12-31' ],
		];
	}

	private function evento_com_capa(): int {
		$id    = Fabrica::evento( [ 'titulo' => 'Festival' ] );
		$anexo = self::factory()->attachment->create( [ 'post_mime_type' => 'image/jpeg', 'post_parent' => $id ] );
		update_post_meta( $id, '_thumbnail_id', $anexo );
		return $id;
	}

	public function test_normalizar_converte_regra_para_int(): void {
		$sem = EventoDados::normalizar( $this->dados( [ 'regra' => [ 'tipo' => 'semanal', 'dias' => [ '4' ], 'hora_inicio' => '20:00', 'de' => '2026-12-01', 'ate' => '2026-12-31' ] ] ) );
		$this->assertSame( [ 4 ], $sem['regra']['dias'] );
		$men = EventoDados::normalizar( $this->dados( [ 'regra' => [ 'tipo' => 'mensal', 'ordem' => '-1', 'dia_semana' => '5', 'hora_inicio' => '20:00', 'de' => '2026-12-01', 'ate' => '2026-12-31' ] ] ) );
		$this->assertSame( -1, $men['regra']['ordem'] );
		$this->assertSame( 5, $men['regra']['dia_semana'] );
	}

	public function test_validar_pago_curador_sem_cap_erro(): void {
		$id = $this->evento_com_capa();
		$r  = EventoDados::validar( $id, EventoDados::normalizar( $this->dados( [ 'gratuito' => '0' ] ) ), $this->curador );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_pago_sem_permissao', $r->get_error_code() );
	}

	public function test_validar_pago_com_contexto_envio_ok(): void {
		$id = $this->evento_com_capa();
		$r  = EventoDados::validar( $id, EventoDados::normalizar( $this->dados( [ 'gratuito' => '0' ] ) ), $this->curador, [ 'origem' => 'organizador', 'envio' => true ] );
		$this->assertTrue( $r );
		$this->assertWPError( EventoDados::validar( $id, EventoDados::normalizar( $this->dados( [ 'gratuito' => '0' ] ) ), $this->curador, [ 'origem' => 'organizador' ] ), 'origem sozinha não dispensa o pago (B3)' );
	}

	public function test_validar_aceita_local_pendente_do_mesmo_autor(): void {
		$id    = $this->evento_com_capa();
		$autor = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		$local = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'pending', 'post_title' => 'Novo', 'post_author' => $autor ] );
		$c     = EventoDados::normalizar( $this->dados( [ 'local_id' => (string) $local ] ) );
		$this->assertTrue( EventoDados::validar( $id, $c, $this->curador, [ 'local_pendente_de' => $autor ] ) );
	}

	public function test_validar_recusa_local_pendente_de_outro(): void {
		$id    = $this->evento_com_capa();
		$autor = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		$outro = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		$local = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'pending', 'post_title' => 'Novo', 'post_author' => $autor ] );
		$c     = EventoDados::normalizar( $this->dados( [ 'local_id' => (string) $local ] ) );
		$r     = EventoDados::validar( $id, $c, $this->curador, [ 'local_pendente_de' => $outro ] );
		$this->assertSame( 'agenda_sem_local', $r->get_error_code() );
		$this->assertSame( 'agenda_sem_local', EventoDados::validar( $id, $c, $this->curador )->get_error_code() );
	}

	public function test_validar_usa_capa_do_contexto(): void {
		$id   = Fabrica::evento( [ 'titulo' => 'Sem capa' ] );
		$c    = EventoDados::normalizar( $this->dados() );
		$jpg  = self::factory()->attachment->create( [ 'post_mime_type' => 'image/jpeg' ] );
		$pdf  = self::factory()->attachment->create( [ 'post_mime_type' => 'application/pdf' ] );
		$this->assertTrue( EventoDados::validar( $id, $c, $this->curador, [ 'capa_id' => $jpg ] ) );
		$this->assertSame( 'agenda_sem_capa', EventoDados::validar( $id, $c, $this->curador, [ 'capa_id' => $pdf ] )->get_error_code() );
		$this->assertSame( 'agenda_sem_capa', EventoDados::validar( $id, $c, $this->curador, [ 'capa_id' => -1 ] )->get_error_code() );
		$this->assertSame( 'agenda_sem_capa', EventoDados::validar( $id, $c, $this->curador, [ 'capa_id' => 0 ] )->get_error_code() );
		// Capa do contexto vale mesmo com outra no post.
		$com = $this->evento_com_capa();
		$this->assertSame( 'agenda_sem_capa', EventoDados::validar( $com, $c, $this->curador, [ 'capa_id' => -1 ] )->get_error_code() );
	}

	public function test_gravar_incrementa_revisao(): void {
		$id = Fabrica::evento();
		$c  = EventoDados::normalizar( $this->dados() );
		EventoDados::gravar( $id, $c );
		$this->assertSame( 1, (int) get_post_meta( $id, '_agenda_revisao', true ) );
		EventoDados::gravar( $id, $c );
		$this->assertSame( 2, (int) get_post_meta( $id, '_agenda_revisao', true ) );
	}

	public function test_gravar_galeria_quando_presente(): void {
		$id = Fabrica::evento();
		EventoDados::gravar( $id, EventoDados::normalizar( $this->dados() ) + [ 'galeria' => [ 5, 6 ] ] );
		$this->assertSame( [ 5, 6 ], get_post_meta( $id, '_agenda_galeria', true ) );
		EventoDados::gravar( $id, EventoDados::normalizar( $this->dados() ) );
		$this->assertSame( [ 5, 6 ], get_post_meta( $id, '_agenda_galeria', true ) );
	}

	public function test_versao_muda_com_status_revisao_e_edicao(): void {
		$id = Fabrica::evento();
		$v0 = EventoDados::versao( $id );
		$this->assertSame( $v0, EventoDados::versao( $id ) );
		EventoDados::tocar( $id );
		$v1 = EventoDados::versao( $id );
		$this->assertNotSame( $v0, $v1 );
		update_post_meta( $id, EventoDados::META_EDICAO, [ 'token' => 'abc' ] );
		$v2 = EventoDados::versao( $id );
		$this->assertNotSame( $v1, $v2 );
		update_post_meta( $id, EventoDados::META_EDICAO, [ 'token' => 'def' ] );
		$v3 = EventoDados::versao( $id );
		$this->assertNotSame( $v2, $v3 );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'draft' ] );
		$this->assertNotSame( $v3, EventoDados::versao( $id ) );
	}

	public function test_gravar_sem_chaves_pessoais_preserva_enviado_por(): void {
		$id = Fabrica::evento();
		update_post_meta( $id, '_agenda_enviado_por_nome', 'Maria' );
		$c = EventoDados::normalizar( $this->dados() );
		unset( $c['enviado_por_nome'], $c['enviado_por_contato'] );
		EventoDados::gravar( $id, $c );
		$this->assertSame( 'Maria', get_post_meta( $id, '_agenda_enviado_por_nome', true ) );
	}

	public function test_diferencas_nao_carrega_dado_pessoal(): void {
		$antes  = [ 'titulo' => 'A', 'enviado_por_nome' => 'Maria', 'enviado_por_contato' => '19 99999-0000' ];
		$depois = [ 'titulo' => 'B', 'enviado_por_nome' => 'Joana', 'enviado_por_contato' => '19 99999-0000' ];
		$d      = EventoDados::diferencas( $antes, $depois );
		$this->assertSame( 'A', $d['antes']['titulo'] );
		$this->assertSame( 'B', $d['depois']['titulo'] );
		$this->assertSame( [ 'alterado' => true ], $d['antes']['enviado_por_nome'] );
		$this->assertSame( [ 'alterado' => true ], $d['depois']['enviado_por_nome'] );
		$this->assertArrayNotHasKey( 'enviado_por_contato', $d['depois'] );
		$json = wp_json_encode( $d );
		$this->assertStringNotContainsString( 'Maria', $json );
		$this->assertStringNotContainsString( 'Joana', $json );
		$this->assertStringNotContainsString( '99999', $json );
	}

	public function test_local_novo_pula_so_a_checagem_do_local(): void {
		$id    = $this->evento_com_capa();
		$campos = EventoDados::normalizar( $this->dados( [ 'local_id' => '0' ] ) );
		$this->assertSame( 'agenda_sem_local', EventoDados::validar( $id, $campos, $this->curador )->get_error_code() );
		$this->assertTrue( EventoDados::validar( $id, $campos, $this->curador, [ 'local_novo' => true ] ) );
		// o flag é estrito (string não vale) e não dispensa as outras regras
		$this->assertWPError( EventoDados::validar( $id, $campos, $this->curador, [ 'local_novo' => '1' ] ) );
		$sem_cidade = EventoDados::normalizar( $this->dados( [ 'local_id' => '0', 'cidade' => '' ] ) );
		$this->assertSame( 'agenda_sem_cidade', EventoDados::validar( $id, $sem_cidade, $this->curador, [ 'local_novo' => true ] )->get_error_code() );
	}
}
