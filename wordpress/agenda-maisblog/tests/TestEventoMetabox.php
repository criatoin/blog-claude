<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Admin\EventoMetabox;
use MaisBlog\Agenda\Log;
use MaisBlog\Agenda\Ocorrencias;
use WP_UnitTestCase;

class SaiuException extends \Exception {}

class TestEventoMetabox extends WP_UnitTestCase {

	private int $curador;
	private int $local;

	public function set_up(): void {
		parent::set_up();
		// Outra classe de teste (TestConsulta) deixa as cidades fixas apagadas do banco; garante-as aqui.
		\MaisBlog\Agenda\Instalador::ativar();
		$this->curador = self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
		$this->local   = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => 'Teatro Municipal' ] );
	}

	public function tear_down(): void {
		$_POST    = [];
		$_REQUEST = [];
		parent::tear_down();
	}

	private function regra( array $extra = [] ): array {
		return $extra + [ 'tipo' => 'semanal', 'dias' => [ 5 ], 'hora_inicio' => '20:00', 'hora_fim' => '23:00', 'de' => '2026-12-01', 'ate' => '2026-12-31' ];
	}

	private function dados( array $extra = [] ): array {
		return $extra + [
			'cidade'              => 'americana',
			'local_id'            => (string) $this->local,
			'gratuito'            => '1',
			'classificacao'       => 'livre',
			'enviado_por_nome'    => 'Maria Produtora',
			'enviado_por_contato' => '19 99999-0000',
			'regra'               => $this->regra(),
		];
	}

	private function evento( bool $capa = true ): int {
		$id = Fabrica::evento( [ 'titulo' => 'Festival de Jazz' ] );
		if ( $capa ) {
			$anexo = self::factory()->attachment->create( [ 'post_mime_type' => 'image/jpeg', 'post_parent' => $id ] );
			update_post_meta( $id, '_thumbnail_id', $anexo );
		}
		return $id;
	}

	public function test_curador_cadastra_gratuito(): void {
		$id = $this->evento();
		$r  = EventoMetabox::salvar( $id, $this->dados(), $this->curador );
		$this->assertTrue( $r );
		$this->assertCount( 4, Ocorrencias::do_evento( $id ) );
		$this->assertSame( $this->curador, (int) get_post_meta( $id, '_agenda_aprovado_por', true ) );
		$this->assertNotEmpty( get_post_meta( $id, '_agenda_aprovado_em', true ) );
		$this->assertSame( 'americana', wp_get_object_terms( $id, 'agenda_cidade' )[0]->slug );
		$log = Log::da_entidade( 'evento', $id );
		$this->assertSame( 'cadastrado_por_curador', $log[0]->acao );
		$this->assertSame( $this->curador, (int) $log[0]->ator_user_id );
		$this->assertSame( 'Maria Produtora', $log[0]->dados['enviado_por_nome'] );
		$this->assertSame( '19 99999-0000', $log[0]->dados['enviado_por_contato'] );
	}

	public function test_curador_nao_cadastra_pago(): void {
		$id = $this->evento();
		$r  = EventoMetabox::salvar( $id, $this->dados( [ 'gratuito' => '0', 'preco' => 'R$ 20' ] ), $this->curador );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_pago_sem_permissao', $r->get_error_code() );
		$this->assertSame( 'Evento pago só pode ser cadastrado em nome de terceiros pelo Danillo.', $r->get_error_message() );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertCount( 0, Ocorrencias::do_evento( $id ) );
	}

	public function test_usuario_com_patrocinio_cadastra_pago(): void {
		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		( new \WP_User( $admin ) )->add_cap( 'agenda_patrocinio' );
		$id = $this->evento();
		$this->assertTrue( EventoMetabox::salvar( $id, $this->dados( [ 'gratuito' => '0', 'preco' => 'R$ 20' ] ), $admin ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( 'R$ 20', get_post_meta( $id, '_agenda_preco', true ) );
	}

	public function test_regra_invalida_retorna_erro(): void {
		$id = $this->evento();
		$r  = EventoMetabox::salvar( $id, $this->dados( [ 'regra' => $this->regra( [ 'ate' => '2028-01-31' ] ) ] ), $this->curador );
		$this->assertWPError( $r );
		$this->assertSame( 'A repetição pode durar no máximo 12 meses.', $r->get_error_message() );
		$this->assertSame( 'draft', get_post_status( $id ) );
	}

	public function test_regra_com_strings_numericas_e_aceita(): void {
		$id    = $this->evento();
		$regra = [ 'tipo' => 'mensal', 'ordem' => '4', 'dia_semana' => '5', 'hora_inicio' => '20:00', 'hora_fim' => '22:00', 'de' => '2026-12-01', 'ate' => '2027-02-28' ];
		$this->assertTrue( EventoMetabox::salvar( $id, $this->dados( [ 'regra' => $regra ] ), $this->curador ) );
		$this->assertCount( 3, Ocorrencias::do_evento( $id ) );
		$salva = get_post_meta( $id, '_agenda_regra', true );
		$this->assertSame( 4, $salva['ordem'] );
		$this->assertSame( 5, $salva['dia_semana'] );
	}

	public function test_falha_preserva_ocorrencias_anteriores(): void {
		$id = $this->evento();
		$this->assertTrue( EventoMetabox::salvar( $id, $this->dados(), $this->curador ) );
		$r = EventoMetabox::salvar( $id, $this->dados( [ 'regra' => $this->regra( [ 'dias' => [] ] ) ] ), $this->curador );
		$this->assertWPError( $r );
		$this->assertCount( 4, Ocorrencias::do_evento( $id ) );
	}

	public function test_sem_capa_retorna_erro(): void {
		$id = $this->evento( false );
		$r  = EventoMetabox::salvar( $id, $this->dados(), $this->curador );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_sem_capa', $r->get_error_code() );
		$this->assertSame( 'draft', get_post_status( $id ) );
	}

	public function test_cidade_obrigatoria(): void {
		$id = $this->evento();
		$r  = EventoMetabox::salvar( $id, $this->dados( [ 'cidade' => '' ] ), $this->curador );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_sem_cidade', $r->get_error_code() );
		$r = EventoMetabox::salvar( $id, $this->dados( [ 'cidade' => [ 'americana', 'sumare' ] ] ), $this->curador );
		$this->assertSame( 'agenda_sem_cidade', $r->get_error_code() );
	}

	public function test_local_obrigatorio(): void {
		$id = $this->evento();
		$r  = EventoMetabox::salvar( $id, $this->dados( [ 'local_id' => '999999' ] ), $this->curador );
		$this->assertSame( 'agenda_sem_local', $r->get_error_code() );
	}

	public function test_descricao_vira_texto_puro(): void {
		$id = $this->evento();
		wp_update_post( [ 'ID' => $id, 'post_content' => '<b>Show</b> <script>x()</script>legal' ] );
		$this->assertTrue( EventoMetabox::salvar( $id, $this->dados(), $this->curador ) );
		$this->assertStringNotContainsString( '<', get_post( $id )->post_content );
	}

	public function test_edicao_gera_log_com_diferencas(): void {
		$id = $this->evento();
		EventoMetabox::salvar( $id, $this->dados(), $this->curador );
		$nova = $this->regra( [ 'hora_inicio' => '21:00' ] );
		$this->assertTrue( EventoMetabox::salvar( $id, $this->dados( [ 'regra' => $nova ] ), $this->curador ) );
		$log = Log::da_entidade( 'evento', $id );
		$this->assertSame( 'editado', $log[0]->acao );
		$this->assertSame( '20:00', $log[0]->dados['antes']['regra']['hora_inicio'] );
		$this->assertSame( '21:00', $log[0]->dados['depois']['regra']['hora_inicio'] );
		$this->assertSame( [ 'regra' ], array_keys( $log[0]->dados['antes'] ) );

		// Sem mudança: sem novo log.
		EventoMetabox::salvar( $id, $this->dados( [ 'regra' => $nova ] ), $this->curador );
		$this->assertCount( 2, Log::da_entidade( 'evento', $id ) );
	}

	private function preparar_cancelar( int $user, array $post, string $nonce_acao ): void {
		wp_set_current_user( $user );
		$_POST = $_REQUEST = $post + [ '_wpnonce' => wp_create_nonce( $nonce_acao ) ];
		add_filter(
			'wp_redirect',
			static function () {
				throw new SaiuException( 'redirect' );
			}
		);
	}

	public function test_cancelar_data_exige_cap(): void {
		$id = $this->evento();
		EventoMetabox::salvar( $id, $this->dados(), $this->curador );
		$oc = Ocorrencias::do_evento( $id )[0];

		$org = self::factory()->user->create( [ 'role' => 'agenda_organizador' ] );
		$this->preparar_cancelar( $org, [ 'evento_id' => $id, 'ocorrencia_id' => $oc->id ], 'agenda_cancelar_data_' . $oc->id );
		try {
			EventoMetabox::tratar_cancelar_data();
			$this->fail( 'Deveria ter morrido.' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 0, (int) Ocorrencias::do_evento( $id )[0]->cancelada );
		}

		$this->preparar_cancelar( $this->curador, [ 'evento_id' => $id, 'ocorrencia_id' => $oc->id ], 'agenda_cancelar_data_' . $oc->id );
		try {
			EventoMetabox::tratar_cancelar_data();
			$this->fail( 'Deveria ter redirecionado.' );
		} catch ( SaiuException $e ) {
			$this->assertSame( 1, (int) Ocorrencias::do_evento( $id )[0]->cancelada );
			$log = Log::da_entidade( 'evento', $id );
			$this->assertSame( 'cancelado_data', $log[0]->acao );
			$this->assertSame( $oc->inicio, $log[0]->dados['ocorrencia_inicio'] );
		}
	}

	public function test_nonce_invalido_nao_cancela(): void {
		$id = $this->evento();
		EventoMetabox::salvar( $id, $this->dados(), $this->curador );
		$oc = Ocorrencias::do_evento( $id )[0];
		$this->preparar_cancelar( $this->curador, [ 'evento_id' => $id, 'ocorrencia_id' => $oc->id, '_wpnonce' => 'errado' ], 'x' );
		try {
			EventoMetabox::tratar_cancelar_data();
			$this->fail( 'Deveria ter morrido.' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 0, (int) Ocorrencias::do_evento( $id )[0]->cancelada );
		}
	}

	public function test_cancelar_serie(): void {
		$id = $this->evento();
		EventoMetabox::salvar( $id, $this->dados(), $this->curador );
		$this->preparar_cancelar( $this->curador, [ 'evento_id' => $id ], 'agenda_cancelar_serie_' . $id );
		try {
			EventoMetabox::tratar_cancelar_serie();
			$this->fail( 'Deveria ter redirecionado.' );
		} catch ( SaiuException $e ) {
			foreach ( Ocorrencias::do_evento( $id ) as $o ) {
				$this->assertSame( 1, (int) $o->cancelada );
			}
			$this->assertSame( 'cancelado_serie', Log::da_entidade( 'evento', $id )[0]->acao );
		}
	}

	private function preparar_save( int $id, int $user, array $agenda ): void {
		wp_set_current_user( $user );
		$_POST = [ 'agenda' => $agenda, EventoMetabox::NONCE_CAMPO => wp_create_nonce( EventoMetabox::NONCE_ACAO . '_' . $id ) ];
	}

	public function test_organizador_nao_salva(): void {
		$id  = $this->evento();
		$org = self::factory()->user->create( [ 'role' => 'agenda_organizador' ] );
		$this->preparar_save( $id, $org, $this->dados() );
		EventoMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertCount( 0, Ocorrencias::do_evento( $id ) );
		$this->assertSame( [], Log::da_entidade( 'evento', $id ) );
	}

	public function test_save_sem_nonce_nao_faz_nada(): void {
		$id = $this->evento();
		$this->preparar_save( $id, $this->curador, $this->dados() );
		unset( $_POST[ EventoMetabox::NONCE_CAMPO ] );
		EventoMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertCount( 0, Ocorrencias::do_evento( $id ) );
	}

	public function test_save_pelo_hook_erro_vira_aviso(): void {
		$id = $this->evento();
		$this->preparar_save( $id, $this->curador, $this->dados( [ 'gratuito' => '0' ] ) );
		EventoMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$_GET['post'] = (string) $id;
		ob_start();
		EventoMetabox::mostrar_aviso();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Evento pago só pode', $html );
		ob_start();
		EventoMetabox::mostrar_aviso();
		$this->assertSame( '', ob_get_clean() );
		unset( $_GET['post'] );
	}

	public function test_save_pelo_hook_sucesso(): void {
		$id = $this->evento();
		$this->preparar_save( $id, $this->curador, $this->dados() );
		EventoMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertCount( 4, Ocorrencias::do_evento( $id ) );
	}

	public function test_metabox_renderiza_sem_avisos(): void {
		$id = $this->evento();
		EventoMetabox::salvar( $id, $this->dados(), $this->curador );
		wp_set_current_user( $this->curador );
		ob_start();
		EventoMetabox::renderizar( get_post( $id ) );
		$html = ob_get_clean();
		foreach ( [ 'agenda[cidade]', 'agenda[local_id]', 'agenda[gratuito]', 'agenda[regra][tipo]', 'agenda[regra][dias][]', 'agenda[enviado_por_nome]', 'agenda[preco]', 'agenda[link_ingresso]', 'agenda[classificacao]', 'agenda[instagram]', 'agenda[site]' ] as $nome ) {
			$this->assertStringContainsString( 'name="' . $nome . '"', $html, $nome );
		}
		$this->assertStringContainsString( 'data-acao="agenda_cancelar_data"', $html );
		$this->assertStringContainsString( 'data-acao="agenda_cancelar_serie"', $html );
		$this->assertStringContainsString( 'data-titulo="Festival de Jazz"', $html );
		$this->assertStringContainsString( 'data-data="04/12/2026"', $html );
	}
}
