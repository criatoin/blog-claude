<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Admin\Avisos;
use MaisBlog\Agenda\Admin\EventoMetabox;
use MaisBlog\Agenda\Log;
use MaisBlog\Agenda\Ocorrencias;

class TestEventoMetabox extends AgendaTestCase {

	private int $curador;
	private int $local;

	public function set_up(): void {
		parent::set_up();
		$this->curador = self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
		$this->local   = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => 'Teatro Municipal' ] );
	}

	public function tear_down(): void {
		$_POST    = [];
		$_REQUEST = [];
		set_current_screen( 'front' );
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

	private function evento( bool $capa = true, string $status = 'publish' ): int {
		$id = Fabrica::evento( [ 'titulo' => 'Festival de Jazz', 'status' => $status ] );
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
		$this->assertSame( [ 'enviado_por' => true ], $log[0]->dados );
		$json = wp_json_encode( $log[0]->dados );
		$this->assertStringNotContainsString( 'Maria', $json );
		$this->assertStringNotContainsString( '99999', $json );
		$this->assertSame( 'Maria Produtora', get_post_meta( $id, '_agenda_enviado_por_nome', true ) );
	}

	public function test_curador_nao_cadastra_pago(): void {
		$id = $this->evento( true, 'draft' );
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
		$id = $this->evento( true, 'draft' );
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
		$id = $this->evento( false, 'draft' );
		$r  = EventoMetabox::salvar( $id, $this->dados(), $this->curador );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_sem_capa', $r->get_error_code() );
		$this->assertSame( 'draft', get_post_status( $id ) );
	}

	public function test_erro_em_evento_no_ar_mantem_publicado_e_metas(): void {
		$id = $this->evento();
		$this->assertTrue( EventoMetabox::salvar( $id, $this->dados(), $this->curador ) );
		$r = EventoMetabox::salvar( $id, $this->dados( [ 'cidade' => '', 'classificacao' => '18' ] ), $this->curador );
		$this->assertWPError( $r );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( 'livre', get_post_meta( $id, '_agenda_classificacao', true ) );
		$this->assertCount( 4, Ocorrencias::do_evento( $id ) );
	}

	public function test_salvar_falho_nao_rebaixa_evento_da_comunidade(): void {
		$id = $this->evento( true, 'pending' );
		update_post_meta( $id, '_agenda_origem', 'organizador' );
		$r = EventoMetabox::salvar( $id, $this->dados( [ 'cidade' => '' ] ), $this->curador );
		$this->assertWPError( $r );
		$this->assertSame( 'pending', get_post_status( $id ) );
	}

	public function test_salvar_falho_de_evento_do_curador_fora_do_ar_volta_para_rascunho(): void {
		$id = $this->evento( true, 'pending' );
		$r  = EventoMetabox::salvar( $id, $this->dados( [ 'cidade' => '' ] ), $this->curador );
		$this->assertWPError( $r );
		$this->assertSame( 'draft', get_post_status( $id ) );
	}

	public function test_cidade_obrigatoria(): void {
		$id = $this->evento();
		$r  = EventoMetabox::salvar( $id, $this->dados( [ 'cidade' => '' ] ), $this->curador );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_sem_cidade', $r->get_error_code() );
		$r = EventoMetabox::salvar( $id, $this->dados( [ 'cidade' => [ 'americana', 'nova-odessa' ] ] ), $this->curador );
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
		$id = $this->evento( true, 'draft' );
		$this->preparar_save( $id, $this->curador, $this->dados( [ 'gratuito' => '0' ] ) );
		EventoMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$_GET['post'] = (string) $id;
		ob_start();
		Avisos::mostrar();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Evento pago só pode', $html );
		ob_start();
		Avisos::mostrar();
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

	// --- Refino de UX do painel (0.3.8) ---------------------------------------

	public function test_ordem_salva_com_dados_na_lateral_volta_para_a_coluna_principal(): void {
		$salvo = [ 'side' => 'submitdiv,agenda_evento_dados,postimagediv', 'normal' => 'slugdiv', 'advanced' => '' ];
		$r     = EventoMetabox::dados_na_coluna_principal( $salvo );
		$this->assertSame( 'submitdiv,postimagediv', $r['side'] );
		$this->assertSame( 'agenda_evento_dados,slugdiv', $r['normal'] );
		$this->assertSame( '', $r['advanced'], 'o resto fica como estava' );
		$sem = [ 'side' => 'submitdiv', 'normal' => 'agenda_evento_dados,slugdiv' ];
		$this->assertSame( $sem, EventoMetabox::dados_na_coluna_principal( $sem ) );
		$this->assertFalse( EventoMetabox::dados_na_coluna_principal( false ) );
		// pelo filtro real do WordPress
		$uid = $this->curador;
		update_user_option( $uid, 'meta-box-order_agenda_evento', $salvo, true );
		$lido = get_user_option( 'meta-box-order_agenda_evento', $uid );
		$this->assertSame( 'agenda_evento_dados,slugdiv', $lido['normal'] );
	}

	public function test_dica_da_descricao_so_no_editor_de_evento(): void {
		ob_start();
		EventoMetabox::dica_da_descricao( get_post( $this->evento() ) );
		$this->assertStringContainsString( 'A descrição do evento fica no campo de texto abaixo.', (string) ob_get_clean() );
		ob_start();
		EventoMetabox::dica_da_descricao( get_post( self::factory()->post->create() ) );
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_metabox_tem_as_secoes_e_mantem_nonce_e_campos(): void {
		$id = $this->evento();
		EventoMetabox::salvar( $id, $this->dados(), $this->curador );
		wp_set_current_user( $this->curador );
		ob_start();
		EventoMetabox::renderizar( get_post( $id ) );
		$html = ob_get_clean();
		foreach ( [ 'O quê e onde', 'Quando', 'Entrada', 'Mais informações', 'Quem enviou', 'agenda-admin__cabecalho', 'agenda-admin__segmento', 'data-agenda-pago', 'Cancelar esta data', 'Cancelar evento inteiro' ] as $trecho ) {
			$this->assertStringContainsString( $trecho, $html, $trecho );
		}
		$this->assertStringContainsString( 'name="' . EventoMetabox::NONCE_CAMPO . '"', $html );
		$this->assertStringContainsString( 'value="1"', substr( $html, (int) strpos( $html, 'name="agenda[gratuito]"' ) - 40, 120 ) );
		$this->assertStringNotContainsString( 'ficam nas caixas padrão', $html );
		$this->assertStringContainsString( '<th scope="col">Hora</th>', $html );
		$this->assertStringContainsString( 'agenda-admin__perigo', $html );
		$this->assertStringContainsString( 'Publicado', $html );
	}

	public function test_painel_do_dono_tambem_renderiza_e_pendente_mostra_pill(): void {
		$id = Fabrica::evento( [ 'titulo' => 'Pendente', 'status' => 'pending' ] );
		wp_set_current_user( $this->curador );
		ob_start();
		EventoMetabox::renderizar( get_post( $id ) );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'agenda-admin__pill--pendente">Pendente<', $html );
		$this->assertStringContainsString( 'Abrir tela de revisão', $html );
	}

	private function rascunho(): int {
		$id = Fabrica::evento( [ 'titulo' => 'Rascunho', 'status' => 'draft' ] );
		update_post_meta( $id, '_thumbnail_id', self::factory()->attachment->create( [ 'post_mime_type' => 'image/jpeg' ] ) );
		return $id;
	}

	public function test_rascunho_pago_sem_cap_nao_e_armazenado(): void {
		$id = $this->rascunho();
		update_post_meta( $id, '_agenda_validado', 1 );
		$this->preparar_save( $id, $this->curador, $this->dados( [ 'gratuito' => '0', 'preco' => 'R$ 50' ] ) );
		EventoMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_gratuito', true ), 'continua gratuito (valor da Fabrica): o pago não foi gravado' );
		$this->assertSame( '', get_post_meta( $id, '_agenda_preco', true ) );
		$this->assertSame( '', get_post_meta( $id, '_agenda_validado', true ) );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$_GET['post'] = (string) $id;
		ob_start();
		Avisos::mostrar();
		$this->assertStringContainsString( 'Evento pago só pode', ob_get_clean() );
		unset( $_GET['post'] );
	}

	public function test_publicar_via_transicao_sem_validacao_volta_para_rascunho(): void {
		$id = $this->rascunho();
		$this->preparar_save( $id, $this->curador, $this->dados() );
		EventoMetabox::ao_salvar_post( $id, get_post( $id ) ); // Caminho de rascunho: não valida.
		$_POST = [];
		set_current_screen( 'edit-agenda_evento' );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$_GET['post'] = (string) $id;
		ob_start();
		Avisos::mostrar();
		$this->assertStringContainsString( 'validado pelo formulário completo', ob_get_clean() );
		unset( $_GET['post'] );
	}

	public function test_transicao_no_cron_sem_validacao_volta_para_rascunho(): void {
		$id = $this->rascunho();
		add_filter( 'wp_doing_cron', '__return_true' );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		remove_filter( 'wp_doing_cron', '__return_true' );
		$this->assertSame( 'draft', get_post_status( $id ) );
	}

	public function test_publicar_apos_salvar_validado_funciona(): void {
		$id = $this->evento();
		$this->assertTrue( EventoMetabox::salvar( $id, $this->dados(), $this->curador ) );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'draft' ] );
		set_current_screen( 'edit-agenda_evento' );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	public function test_publicar_pelo_formulario_completo_funciona(): void {
		$id = $this->rascunho();
		set_current_screen( 'edit-agenda_evento' );
		$this->preparar_save( $id, $this->curador, $this->dados() );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertCount( 4, Ocorrencias::do_evento( $id ) );
	}

	public function test_agendado_future_valida_e_sincroniza(): void {
		$quando = gmdate( 'Y-m-d H:i:s', time() + YEAR_IN_SECONDS );
		$futuro = [ 'post_status' => 'future', 'post_date' => get_date_from_gmt( $quando ), 'post_date_gmt' => $quando ];

		$id = $this->evento();
		wp_update_post( [ 'ID' => $id ] + $futuro );
		$this->assertSame( 'future', get_post_status( $id ) );
		$this->preparar_save( $id, $this->curador, $this->dados() );
		EventoMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertCount( 4, Ocorrencias::do_evento( $id ) );
		$this->assertNotEmpty( get_post_meta( $id, '_agenda_validado', true ) );

		$id2 = $this->evento( false, 'draft' );
		wp_update_post( [ 'ID' => $id2 ] + $futuro );
		$this->assertFalse( \MaisBlog\Agenda\Guarda::estava_no_ar( $id2 ) ); // Veio de rascunho: registrado pelo filtro, não pelo status atual.
		$this->preparar_save( $id2, $this->curador, $this->dados() );
		EventoMetabox::ao_salvar_post( $id2, get_post( $id2 ) );
		$this->assertSame( 'draft', get_post_status( $id2 ) ); // Sem capa: invalida e volta a rascunho.
	}

	public function test_quick_edit_removido(): void {
		$id    = $this->evento();
		$acoes = apply_filters( 'post_row_actions', [ 'inline hide-if-no-js' => 'x', 'edit' => 'y' ], get_post( $id ) );
		$this->assertArrayNotHasKey( 'inline hide-if-no-js', $acoes );
		$this->assertArrayHasKey( 'edit', $acoes );
		$massa = apply_filters( 'bulk_actions-edit-agenda_evento', [ 'edit' => 'Editar', 'trash' => 'Lixeira' ] );
		$this->assertArrayNotHasKey( 'edit', $massa );
		$this->assertArrayHasKey( 'trash', $massa );
	}

	public function test_gratuito_limpa_preco_e_link(): void {
		$id = $this->evento();
		$this->assertTrue( EventoMetabox::salvar( $id, $this->dados( [ 'gratuito' => '1', 'preco' => 'R$ 20', 'link_ingresso' => 'https://x.com/i' ] ), $this->curador ) );
		$this->assertSame( '', get_post_meta( $id, '_agenda_preco', true ) );
		$this->assertSame( '', get_post_meta( $id, '_agenda_link_ingresso', true ) );
	}

	public function test_gratuito_ausente_conta_como_pago(): void {
		$id    = $this->evento();
		$dados = $this->dados();
		unset( $dados['gratuito'] );
		$r = EventoMetabox::salvar( $id, $dados, $this->curador );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_pago_sem_permissao', $r->get_error_code() );
	}

	/** Usuário que PODE editar o evento (caps do tipo) mas NÃO tem agenda_curar. */
	private function sem_curar_mas_edita( int $evento_id ): int {
		$u    = self::factory()->user->create( [ 'role' => 'agenda_organizador' ] );
		$user = new \WP_User( $u );
		foreach ( \MaisBlog\Agenda\Tipos::caps_primitivas() as $cap ) {
			$user->add_cap( $cap );
		}
		wp_set_current_user( $u );
		$this->assertTrue( current_user_can( 'edit_post', $evento_id ) );
		$this->assertFalse( current_user_can( 'agenda_curar' ) );
		return $u;
	}

	public function test_agenda_curar_isolado_no_save_e_nos_cancelamentos(): void {
		$id = $this->evento();
		EventoMetabox::salvar( $id, $this->dados(), $this->curador );
		$oc = Ocorrencias::do_evento( $id )[0];
		$u  = $this->sem_curar_mas_edita( $id );

		$this->preparar_save( $id, $u, $this->dados( [ 'enviado_por_nome' => 'Invasor' ] ) );
		EventoMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertSame( 'Maria Produtora', get_post_meta( $id, '_agenda_enviado_por_nome', true ) );

		$this->preparar_cancelar( $u, [ 'evento_id' => $id, 'ocorrencia_id' => $oc->id ], 'agenda_cancelar_data_' . $oc->id );
		try {
			EventoMetabox::tratar_cancelar_data();
			$this->fail( 'Deveria ter morrido.' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 0, (int) Ocorrencias::do_evento( $id )[0]->cancelada );
		}
		$this->preparar_cancelar( $u, [ 'evento_id' => $id ], 'agenda_cancelar_serie_' . $id );
		try {
			EventoMetabox::tratar_cancelar_serie();
			$this->fail( 'Deveria ter morrido.' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 0, (int) Ocorrencias::do_evento( $id )[0]->cancelada );
			$this->assertSame( '', get_post_meta( $id, '_agenda_cancelado', true ) );
		}
	}

	public function test_nao_cancela_ocorrencia_de_outro_evento(): void {
		$a = $this->evento();
		$b = $this->evento();
		EventoMetabox::salvar( $a, $this->dados(), $this->curador );
		EventoMetabox::salvar( $b, $this->dados(), $this->curador );
		$oc_b = Ocorrencias::do_evento( $b )[0];
		$this->preparar_cancelar( $this->curador, [ 'evento_id' => $a, 'ocorrencia_id' => $oc_b->id ], 'agenda_cancelar_data_' . $oc_b->id );
		try {
			EventoMetabox::tratar_cancelar_data();
			$this->fail( 'Deveria ter morrido.' );
		} catch ( \WPDieException $e ) {
			foreach ( array_merge( Ocorrencias::do_evento( $a ), Ocorrencias::do_evento( $b ) ) as $o ) {
				$this->assertSame( 0, (int) $o->cancelada );
			}
		}
	}

	public function test_guard_atua_em_contexto_xmlrpc(): void {
		$id = $this->rascunho();
		wp_set_current_user( $this->curador );
		add_filter( 'agenda_maisblog_contexto_externo', '__return_true' );
		$this->assertTrue( EventoMetabox::contexto_externo() );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		remove_filter( 'agenda_maisblog_contexto_externo', '__return_true' );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertFalse( EventoMetabox::contexto_externo() );
	}

	public function test_xmlrpc_writes_desativados(): void {
		// O núcleo passa o WP_Post_Type (não a string).
		$this->assertFalse( apply_filters( 'xmlrpc_allow_post_type_writes', true, get_post_type_object( 'agenda_evento' ) ) );
		$this->assertFalse( apply_filters( 'xmlrpc_allow_post_type_writes', true, get_post_type_object( 'agenda_local' ) ) );
		$this->assertTrue( apply_filters( 'xmlrpc_allow_post_type_writes', true, get_post_type_object( 'post' ) ) );
		// A forma em string continua aceita.
		$this->assertFalse( apply_filters( 'xmlrpc_allow_post_type_writes', true, 'agenda_evento' ) );
	}

	public function test_contexto_xmlrpc_segue_a_constante_e_o_filtro(): void {
		$this->assertFalse( EventoMetabox::contexto_xmlrpc() );
		add_filter( 'agenda_maisblog_contexto_xmlrpc', '__return_true' );
		$this->assertTrue( EventoMetabox::contexto_xmlrpc() );
	}

	public function test_xmlrpc_recusa_insercao_e_edicao_de_agenda(): void {
		$id    = $this->evento();
		$antes = get_post( $id )->post_title;
		add_filter( 'agenda_maisblog_contexto_xmlrpc', '__return_true' );
		$this->assertSame( 0, wp_insert_post( [ 'post_type' => 'agenda_evento', 'post_title' => 'Novo via xmlrpc', 'post_status' => 'draft' ] ) );
		$this->assertSame( 0, wp_insert_post( [ 'post_type' => 'agenda_local', 'post_title' => 'Local via xmlrpc', 'post_status' => 'draft' ] ) );
		$this->assertSame( 0, wp_update_post( [ 'ID' => $id, 'post_title' => 'Trocado' ] ) );
		$this->assertSame( $antes, get_post( $id )->post_title );
		// Outros tipos seguem normais.
		$this->assertGreaterThan( 0, wp_insert_post( [ 'post_type' => 'post', 'post_title' => 'Normal', 'post_status' => 'draft' ] ) );
	}

	public function test_xmlrpc_recusa_exclusao_e_lixeira_de_agenda(): void {
		$id    = $this->evento();
		$outro = self::factory()->post->create();
		add_filter( 'agenda_maisblog_contexto_xmlrpc', '__return_true' );
		$this->assertFalse( wp_delete_post( $id, true ) );
		$this->assertFalse( wp_delete_post( $id, false ) );
		$this->assertFalse( wp_trash_post( $id ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertNotFalse( wp_trash_post( $outro ) );
	}

	public function test_fora_do_xmlrpc_a_agenda_grava_normalmente(): void {
		$id = $this->evento();
		$this->assertSame( $id, wp_update_post( [ 'ID' => $id, 'post_title' => 'Ok' ] ) );
		$this->assertNotFalse( wp_trash_post( $id ) );
	}
}
