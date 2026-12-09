<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Admin\PatrocinioMetabox;
use MaisBlog\Agenda\Log;
use MaisBlog\Agenda\Tipos;

/** Caixa de patrocínio: só o dono vê e grava (Plano 3, Task 4). */
final class TestPatrocinioMetabox extends AgendaTestCase {

	private int $dono;
	private int $curador;
	private int $evento;

	public function set_up(): void {
		parent::set_up();
		Tipos::registrar();
		$this->dono = self::factory()->user->create( [ 'role' => 'administrator' ] );
		( new \WP_User( $this->dono ) )->add_cap( 'agenda_patrocinio' );
		$this->curador = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$this->evento  = Fabrica::evento( [ 'titulo' => 'Evento', 'regra' => [ 'tipo' => 'unico', 'data' => '2026-12-20', 'hora_inicio' => '20:00', 'hora_fim' => '23:00' ] ] );
	}

	private function post( array $extra = [], ?string $nonce = null ): array {
		return $extra + [
			'agenda_patrocinio_nonce' => $nonce ?? wp_create_nonce( 'agenda_patrocinio_' . $this->evento ),
			'agenda_patrocinio_nivel' => 'destaque_regional',
			'agenda_patrocinio_de'    => '',
			'agenda_patrocinio_ate'   => '',
			'agenda_patrocinio_obs'   => 'Contrato de R$ 500',
		];
	}

	private function meta( string $k ): string {
		return (string) get_post_meta( $this->evento, $k, true );
	}

	private function caixa_registrada(): bool {
		global $wp_meta_boxes;
		$wp_meta_boxes = [];
		PatrocinioMetabox::registrar_metabox();
		return isset( $wp_meta_boxes['agenda_evento']['side']['default']['agenda_patrocinio'] );
	}

	public function test_so_o_dono_ve_a_caixa(): void {
		wp_set_current_user( $this->curador );
		$this->assertFalse( $this->caixa_registrada() );
		wp_set_current_user( $this->dono );
		$this->assertTrue( $this->caixa_registrada() );
	}

	public function test_dono_grava_nivel_validade_e_observacao(): void {
		$this->assertTrue( PatrocinioMetabox::salvar( $this->evento, $this->post( [ 'agenda_patrocinio_ate' => '2026-12-10' ] ), $this->dono ) );
		$this->assertSame( 'destaque_regional', $this->meta( '_agenda_nivel_patrocinio' ) );
		$this->assertSame( '2026-12-10', $this->meta( '_agenda_patrocinio_ate' ) );
		$this->assertSame( 'Contrato de R$ 500', $this->meta( '_agenda_patrocinio_obs' ) );
	}

	public function test_curador_e_admin_sem_cap_nao_gravam_por_post_forjado(): void {
		$this->assertFalse( PatrocinioMetabox::salvar( $this->evento, $this->post(), $this->curador ) );
		$this->assertSame( '', $this->meta( '_agenda_nivel_patrocinio' ) );
		$this->assertFalse( PatrocinioMetabox::salvar( $this->evento, $this->post(), 0 ) );
	}

	public function test_nonce_invalido_nao_grava(): void {
		$this->assertFalse( PatrocinioMetabox::salvar( $this->evento, $this->post( [], 'errado' ), $this->dono ) );
		$this->assertFalse( PatrocinioMetabox::salvar( $this->evento, array_diff_key( $this->post(), [ 'agenda_patrocinio_nonce' => 1 ] ), $this->dono ) );
		$this->assertSame( '', $this->meta( '_agenda_nivel_patrocinio' ) );
	}

	public function test_validade_reduzida_a_ultima_ocorrencia(): void {
		PatrocinioMetabox::salvar( $this->evento, $this->post( [ 'agenda_patrocinio_ate' => '2027-06-01' ] ), $this->dono );
		$this->assertSame( '2026-12-20', $this->meta( '_agenda_patrocinio_ate' ) );
		PatrocinioMetabox::salvar( $this->evento, $this->post( [ 'agenda_patrocinio_ate' => 'lixo' ] ), $this->dono );
		$this->assertSame( '', $this->meta( '_agenda_patrocinio_ate' ), 'vazio = até a última ocorrência' );
	}

	public function test_dono_grava_comeca_em(): void {
		$this->assertTrue( PatrocinioMetabox::salvar( $this->evento, $this->post( [ 'agenda_patrocinio_de' => '2026-12-05' ] ), $this->dono ) );
		$this->assertSame( '2026-12-05', $this->meta( '_agenda_patrocinio_de' ) );
		PatrocinioMetabox::salvar( $this->evento, $this->post( [ 'agenda_patrocinio_de' => 'lixo' ] ), $this->dono );
		$this->assertSame( '', $this->meta( '_agenda_patrocinio_de' ) );
	}

	public function test_comeca_em_depois_do_vale_ate_grava_vazio(): void {
		PatrocinioMetabox::salvar( $this->evento, $this->post( [ 'agenda_patrocinio_de' => '2026-12-15', 'agenda_patrocinio_ate' => '2026-12-10' ] ), $this->dono );
		$this->assertSame( '', $this->meta( '_agenda_patrocinio_de' ) );
		$this->assertSame( '2026-12-10', $this->meta( '_agenda_patrocinio_ate' ) );
		PatrocinioMetabox::salvar( $this->evento, $this->post( [ 'agenda_patrocinio_de' => '2026-12-05', 'agenda_patrocinio_ate' => '2026-12-10' ] ), $this->dono );
		$this->assertSame( '2026-12-05', $this->meta( '_agenda_patrocinio_de' ) );
	}

	public function test_nao_dono_nao_grava_comeca_em(): void {
		$this->assertFalse( PatrocinioMetabox::salvar( $this->evento, $this->post( [ 'agenda_patrocinio_de' => '2026-12-05' ] ), $this->curador ) );
		$this->assertSame( '', $this->meta( '_agenda_patrocinio_de' ) );
	}

	public function test_nivel_invalido_vira_nenhum(): void {
		PatrocinioMetabox::salvar( $this->evento, $this->post( [ 'agenda_patrocinio_nivel' => 'super_vip' ] ), $this->dono );
		$this->assertSame( 'nenhum', $this->meta( '_agenda_nivel_patrocinio' ) );
	}

	public function test_log_sem_observacao(): void {
		PatrocinioMetabox::salvar( $this->evento, $this->post( [ 'agenda_patrocinio_ate' => '2026-12-10' ] ), $this->dono );
		$achado = null;
		foreach ( Log::da_entidade( 'evento', $this->evento ) as $linha ) {
			if ( 'patrocinio' === $linha->acao ) {
				$achado = $linha;
			}
		}
		$this->assertNotNull( $achado );
		$this->assertSame( $this->dono, (int) $achado->ator_user_id );
		$this->assertStringContainsString( 'destaque_regional', wp_json_encode( $achado->dados ) );
		$this->assertStringContainsString( '2026-12-10', wp_json_encode( $achado->dados ) );
		$this->assertStringNotContainsString( 'Contrato', wp_json_encode( $achado->dados ) );
	}

	public function test_salva_pelo_gancho_real_so_para_o_dono(): void {
		wp_set_current_user( $this->curador );
		$_POST = $this->post();
		wp_update_post( [ 'ID' => $this->evento, 'post_title' => 'Outro título' ] );
		$this->assertSame( '', $this->meta( '_agenda_nivel_patrocinio' ), 'curador sem a cap: nada' );
		wp_set_current_user( $this->dono );
		$_POST = $this->post(); // o nonce é por usuário
		wp_update_post( [ 'ID' => $this->evento, 'post_title' => 'Outro título 2' ] );
		$this->assertSame( 'destaque_regional', $this->meta( '_agenda_nivel_patrocinio' ) );
	}

	public function test_rest_nao_altera_nivel_para_nao_dono(): void {
		wp_set_current_user( $this->curador );
		$req = new \WP_REST_Request( 'POST', '/wp/v2/agenda_evento/' . $this->evento );
		$req->set_body_params( [ 'meta' => [ '_agenda_nivel_patrocinio' => 'destaque_regional' ] ] );
		rest_get_server()->dispatch( $req );
		$this->assertSame( '', $this->meta( '_agenda_nivel_patrocinio' ) );
		$registradas = get_registered_meta_keys( 'post', 'agenda_evento' );
		$this->assertFalse( (bool) ( $registradas['_agenda_nivel_patrocinio']['show_in_rest'] ?? false ), 'a meta não é gravável por REST' );
	}
}
