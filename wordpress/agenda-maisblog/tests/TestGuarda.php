<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Admin\Avisos;
use MaisBlog\Agenda\Admin\EventoMetabox;
use MaisBlog\Agenda\EventoDados;
use MaisBlog\Agenda\Guarda;
use MaisBlog\Agenda\Log;
use MaisBlog\Agenda\Ocorrencias;

class TestGuarda extends AgendaTestCase {

	private int $curador;
	private int $local;

	public function set_up(): void {
		parent::set_up();
		add_theme_support( 'post-thumbnails' );
		$this->curador = self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
		$this->local   = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => 'Teatro Municipal' ] );
		wp_set_current_user( $this->curador );
	}

	public function tear_down(): void {
		remove_theme_support( 'post-thumbnails' );
		parent::tear_down();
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

	private function evento( string $status = 'draft', bool $capa = true ): int {
		$id = Fabrica::evento( [ 'titulo' => 'Festival de Jazz', 'status' => $status ] );
		if ( $capa ) {
			update_post_meta( $id, '_thumbnail_id', self::factory()->attachment->create( [ 'post_mime_type' => 'image/jpeg' ] ) );
		}
		return $id;
	}

	/** Evento no ar, já validado pelo formulário (metas e capa gravadas). */
	private function evento_no_ar(): int {
		$id = $this->evento( 'draft' );
		$this->assertTrue( EventoMetabox::salvar( $id, $this->dados(), $this->curador ) );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		$this->assertSame( 'publish', get_post_status( $id ) );
		return $id;
	}

	private function preparar_form( int $id, array $agenda ): void {
		$_POST = [ 'agenda' => $agenda, EventoMetabox::NONCE_CAMPO => wp_create_nonce( EventoMetabox::NONCE_ACAO . '_' . $id ) ];
	}

	private function painel(): void {
		set_current_screen( 'edit-agenda_evento' );
	}

	private function avisos( int $id ): string {
		$_GET['post'] = (string) $id;
		ob_start();
		Avisos::mostrar();
		$html = ob_get_clean();
		unset( $_GET['post'] );
		return $html;
	}

	/** Registra os status para os quais o post $id transiciona (prova que nada chegou a publish). */
	private function espiar_transicoes( int $id ): \ArrayObject {
		$vistos = new \ArrayObject();
		add_action(
			'transition_post_status',
			static function ( $novo, $antigo, $post ) use ( $vistos, $id ) {
				if ( $post->ID === $id ) {
					$vistos[] = $novo;
				}
			},
			5,
			3
		);
		return $vistos;
	}

	/** B3: evento pago da comunidade é só do dono; quem o edita nesses testes é o dono (curador comum não pode). */
	private function como_dono(): void {
		$dono = self::factory()->user->create( [ 'role' => 'administrator' ] );
		( new \WP_User( $dono ) )->add_cap( 'agenda_patrocinio' );
		wp_set_current_user( $dono );
	}

	private function da_comunidade( string $status = 'pending' ): int {
		$id = $this->evento( $status );
		update_post_meta( $id, '_agenda_origem', 'organizador' );
		return $id;
	}

	public function test_publicar_sem_validacao_no_painel_e_barrado_antes_de_gravar(): void {
		$id     = $this->evento();
		$vistos = [];
		add_action(
			'transition_post_status',
			static function ( $novo, $antigo, $post ) use ( &$vistos, $id ) {
				if ( $post->ID === $id ) {
					$vistos[] = $novo;
				}
			},
			5,
			3
		);
		$this->painel();
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertNotContains( 'publish', $vistos );
		$this->assertStringContainsString( 'validado pelo formulário completo', $this->avisos( $id ) );
	}

	public function test_wp_publish_post_tambem_volta_para_rascunho(): void {
		$id = $this->evento();
		$this->painel();
		wp_publish_post( $id );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertStringContainsString( 'validado pelo formulário completo', $this->avisos( $id ) );
	}

	public function test_wp_publish_post_de_evento_da_comunidade_vai_para_pendente(): void {
		$id = $this->da_comunidade( 'draft' );
		wp_publish_post( $id );
		$this->assertSame( 'pending', get_post_status( $id ) );
	}

	public function test_publicando_validado_permite_e_restaura(): void {
		$id = $this->evento();
		$this->painel();
		$r = Guarda::publicando_validado(
			function () use ( $id ) {
				$this->assertTrue( Guarda::em_bypass() );
				wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
				return 'ok';
			}
		);
		$this->assertSame( 'ok', $r );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertFalse( Guarda::em_bypass() );

		// Depois do bypass a guarda volta a valer, mesmo após uma exceção dentro do callable.
		$outro = $this->evento();
		try {
			Guarda::publicando_validado(
				static function () {
					Guarda::publicando_validado( static function () {} );
					throw new \RuntimeException( 'falhou' );
				}
			);
			$this->fail( 'Deveria propagar a exceção.' );
		} catch ( \RuntimeException $e ) {
			$this->assertFalse( Guarda::em_bypass() );
		}
		wp_update_post( [ 'ID' => $outro, 'post_status' => 'publish' ] );
		$this->assertSame( 'draft', get_post_status( $outro ) );
	}

	public function test_bypass_publica_evento_da_comunidade(): void {
		$id = $this->da_comunidade();
		Guarda::publicando_validado( static fn() => wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	public function test_evento_da_comunidade_nao_publica_pelo_painel(): void {
		$id     = $this->da_comunidade();
		$vistos = [];
		add_action(
			'transition_post_status',
			static function ( $novo, $antigo, $post ) use ( &$vistos, $id ) {
				if ( $post->ID === $id ) {
					$vistos[] = $novo;
				}
			},
			5,
			3
		);
		$this->painel();
		$this->preparar_form( $id, $this->dados() );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertNotContains( 'publish', $vistos ); // Barrado antes de gravar, não desfeito depois.
		$this->assertStringContainsString( 'Eventos enviados pela comunidade são aprovados pela lista de Pendentes.', $this->avisos( $id ) );
		$this->assertTrue( Guarda::foi_revertido( $id ) );

		// Também fora do painel (qualquer contexto).
		$_POST = [];
		set_current_screen( 'front' );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		$this->assertSame( 'pending', get_post_status( $id ) );
	}

	public function test_pendente_da_comunidade_salvo_com_erro_continua_pendente(): void {
		$id = $this->da_comunidade();
		$this->como_dono();
		$this->painel();
		$this->preparar_form( $id, $this->dados( [ 'cidade' => '', 'gratuito' => '0', 'preco' => 'R$ 10' ] ) );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'pending' ] );
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertSame( 'R$ 10', get_post_meta( $id, '_agenda_preco', true ) ); // Dono salvando evento pago da comunidade (B3): aceito; curador comum não consegue (testes abaixo).
		$this->assertStringNotContainsString( 'Evento pago só pode', $this->avisos( $id ) );

		// Tentar publicar com dados inválidos pelo caminho do curador: continua pendente e nada chega a publish.
		$vistos = $this->espiar_transicoes( $id );
		$this->preparar_form( $id, $this->dados( [ 'cidade' => '' ] ) );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertNotContains( 'publish', $vistos->getArrayCopy() );
	}

	public function test_edicao_invalida_de_evento_no_ar_mantem_no_ar(): void {
		$id   = $this->evento_no_ar();
		$cat  = wp_insert_term( 'Cat Alfa', 'agenda_categoria' );
		$nova = wp_insert_term( 'Cat Beta', 'agenda_categoria' );
		wp_update_post(
			[
				'ID'            => $id,
				'post_content'  => 'Texto antigo',
				'post_name'     => 'slug-antigo',
				'post_date'     => '2020-01-01 10:00:00',
				'post_date_gmt' => get_gmt_from_date( '2020-01-01 10:00:00' ),
				'post_excerpt'  => 'Resumo antigo',
				'menu_order'    => 3,
			]
		);
		wp_set_object_terms( $id, [ (int) $cat['term_id'] ], 'agenda_categoria' );
		$this->painel();
		$this->preparar_form( $id, $this->dados( [ 'cidade' => '', 'classificacao' => '18' ] ) );
		wp_update_post(
			[
				'ID'            => $id,
				'post_title'    => 'Título novo',
				'post_content'  => 'Texto novo',
				'post_status'   => 'publish',
				'post_name'     => 'slug-novo',
				'post_date'     => '2021-05-05 12:00:00',
				'post_date_gmt' => get_gmt_from_date( '2021-05-05 12:00:00' ),
				'post_excerpt'  => 'Resumo novo',
				'menu_order'    => 9,
				'tax_input'     => [ 'agenda_categoria' => [ (int) $nova['term_id'] ] ],
			]
		);
		$post = get_post( $id );
		$this->assertSame( 'slug-antigo', $post->post_name );
		$this->assertSame( '2020-01-01 10:00:00', $post->post_date );
		$this->assertSame( 'Resumo antigo', $post->post_excerpt );
		$this->assertSame( 3, (int) $post->menu_order );
		$this->assertSame( [ (int) $cat['term_id'] ], wp_get_object_terms( $id, 'agenda_categoria', [ 'fields' => 'ids' ] ) );
		$this->assertSame( 'publish', $post->post_status );
		$this->assertSame( 'Festival de Jazz', $post->post_title );
		$this->assertSame( 'Texto antigo', $post->post_content );
		$this->assertSame( 'livre', get_post_meta( $id, '_agenda_classificacao', true ) );
		$this->assertSame( 'americana', wp_get_object_terms( $id, 'agenda_cidade' )[0]->slug );
		$this->assertCount( 4, Ocorrencias::do_evento( $id ) );
		$this->assertInstanceOf( \WP_Error::class, Guarda::erro_previo( $id ) );
		$this->assertStringContainsString( 'Escolha exatamente uma cidade.', $this->avisos( $id ) );
	}

	public function test_remover_capa_no_mesmo_post_de_evento_no_ar_e_recusado(): void {
		$id   = $this->evento_no_ar();
		$capa = (int) get_post_meta( $id, '_thumbnail_id', true );
		$this->assertGreaterThan( 0, $capa );
		$this->painel();
		$this->preparar_form( $id, $this->dados() );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish', '_thumbnail_id' => -1 ] );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( $capa, (int) get_post_meta( $id, '_thumbnail_id', true ) );
		$this->assertNotEmpty( get_post_meta( $id, '_agenda_validado', true ) );
		$this->assertStringContainsString( 'Defina a imagem de capa do evento.', $this->avisos( $id ) );
	}

	public function test_edicao_valida_de_evento_no_ar_grava(): void {
		$id = $this->evento_no_ar();
		$this->painel();
		$this->preparar_form( $id, $this->dados( [ 'classificacao' => '18' ] ) );
		wp_update_post( [ 'ID' => $id, 'post_title' => 'Título novo', 'post_status' => 'publish' ] );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( 'Título novo', get_post( $id )->post_title );
		$this->assertSame( '18', get_post_meta( $id, '_agenda_classificacao', true ) );
		$this->assertNull( Guarda::erro_previo( $id ) );
		$this->assertSame( '', $this->avisos( $id ) );
	}

	public function test_novo_invalido_pelo_formulario_vira_rascunho_e_nada_e_gravado(): void {
		$id     = $this->evento( 'draft', false );
		$vistos = $this->espiar_transicoes( $id );
		$this->painel();
		$this->preparar_form( $id, $this->dados() );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertNotContains( 'publish', $vistos->getArrayCopy() );
		$this->assertStringContainsString( 'Defina a imagem de capa do evento.', $this->avisos( $id ) );
		$this->assertCount( 0, Ocorrencias::do_evento( $id ) );
	}

	public function test_redirect_sem_mensagem_apos_reversao(): void {
		$id = $this->evento();
		$this->painel();
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		$url = add_query_arg( [ 'post' => $id, 'message' => 6 ], 'post.php' );
		$this->assertStringNotContainsString( 'message=', apply_filters( 'redirect_post_location', $url, $id ) );

		$outro = $this->evento_no_ar();
		$this->assertStringContainsString( 'message=6', apply_filters( 'redirect_post_location', add_query_arg( [ 'post' => $outro, 'message' => 6 ], 'post.php' ), $outro ) );

		// Erro prévio em evento no ar também some com a mensagem.
		$this->preparar_form( $outro, $this->dados( [ 'cidade' => '' ] ) );
		wp_update_post( [ 'ID' => $outro, 'post_status' => 'publish' ] );
		$this->assertStringNotContainsString( 'message=', apply_filters( 'redirect_post_location', add_query_arg( [ 'post' => $outro, 'message' => 1 ], 'post.php' ), $outro ) );
	}

	public function test_remover_capa_limpa_validado(): void {
		$id = $this->evento_no_ar();
		$this->assertNotEmpty( get_post_meta( $id, '_agenda_validado', true ) );
		delete_post_thumbnail( $id );
		$this->assertSame( '', get_post_meta( $id, '_agenda_validado', true ) );

		// Só eventos da agenda.
		$post = self::factory()->post->create();
		update_post_meta( $post, '_agenda_validado', 1 );
		update_post_meta( $post, '_thumbnail_id', 5 );
		delete_post_meta( $post, '_thumbnail_id' );
		$this->assertSame( '1', get_post_meta( $post, '_agenda_validado', true ) );
	}

	public function test_excluir_imagem_da_capa_limpa_validado(): void {
		$id    = $this->evento_no_ar();
		$capa  = (int) get_post_meta( $id, '_thumbnail_id', true );
		$outro = $this->evento_no_ar();
		wp_update_post( [ 'ID' => $id, 'post_status' => 'draft' ] ); // Fora do ar, mas ainda validado.
		$this->assertNotEmpty( get_post_meta( $id, '_agenda_validado', true ) );
		wp_delete_attachment( $capa, true );
		$this->assertSame( '', get_post_meta( $id, '_agenda_validado', true ) );
		$this->assertNotEmpty( get_post_meta( $outro, '_agenda_validado', true ) ); // Outro evento, outra capa.
		$this->painel();
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		$this->assertSame( 'draft', get_post_status( $id ) );
	}

	public function test_outro_tipo_convertido_em_evento_nao_pula_a_guarda(): void {
		$post = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		$this->painel();
		wp_update_post( [ 'ID' => $post, 'post_type' => 'agenda_evento' ] );
		$this->assertSame( 'agenda_evento', get_post_type( $post ) );
		$this->assertSame( 'draft', get_post_status( $post ) );
	}

	public function test_origem_organizador_e_pegajosa_nos_dois_sentidos(): void {
		// Gravada como organizador, dados novos dizem curador: continua organizador.
		$id = $this->da_comunidade( 'draft' );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish', 'meta_input' => [ '_agenda_origem' => 'curador' ] ] );
		$this->assertSame( 'pending', get_post_status( $id ) );

		// Gravada como curador, dados novos dizem organizador: vira organizador.
		$outro = $this->evento( 'draft' );
		wp_update_post( [ 'ID' => $outro, 'post_status' => 'publish', 'meta_input' => [ '_agenda_origem' => 'organizador' ] ] );
		$this->assertSame( 'pending', get_post_status( $outro ) );
	}

	public function test_rascunho_pago_da_comunidade_salvo_pelo_dono(): void {
		$id = $this->da_comunidade( 'draft' );
		$this->como_dono();
		$this->painel();
		$this->preparar_form( $id, $this->dados( [ 'gratuito' => '0', 'preco' => 'R$ 30' ] ) );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'draft' ] );
		$this->assertSame( 'R$ 30', get_post_meta( $id, '_agenda_preco', true ) );
		$this->assertSame( '', $this->avisos( $id ) );
		$this->assertSame( 'draft', get_post_status( $id ) );
	}

	public function test_metabox_mantem_local_pendente_do_evento(): void {
		$pendente = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'pending', 'post_title' => 'Casa do Jazz' ] );
		$id       = $this->da_comunidade();
		update_post_meta( $id, '_agenda_local_id', $pendente );
		ob_start();
		EventoMetabox::renderizar( get_post( $id ) );
		$html = ob_get_clean();
		$this->assertMatchesRegularExpression( '/<option value="' . $pendente . '" selected="selected">Casa do Jazz \(novo — aguardando aprovação\)<\/option>/u', $html );

		// O que o curador envia vem do select renderizado (não do ID conhecido pelo teste).
		$this->assertSame( 1, preg_match( '/<option value="(\d+)" selected="selected">Casa do Jazz/', $html, $m ) );
		$this->painel();
		$this->preparar_form( $id, $this->dados( [ 'local_id' => $m[1] ] ) );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'pending' ] );
		$this->assertSame( $pendente, (int) get_post_meta( $id, '_agenda_local_id', true ) );
	}

	public function test_publicacao_programatica_fora_do_painel_continua_livre(): void {
		$id = $this->evento();
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	/* ---------- Exclusão lógica (Tarefa 3) ---------- */

	public function test_curador_nao_apaga_definitivamente(): void {
		$id    = $this->evento_no_ar();
		$local = $this->local;
		$this->assertFalse( wp_delete_post( $id, true ) );
		$this->assertFalse( wp_delete_post( $local, true ) );
		$this->assertNotNull( get_post( $id ) );
		$this->assertNotNull( get_post( $local ) );
		// A lixeira continua disponível e o item lixeirado também não some por "apagar".
		$this->assertNotFalse( wp_trash_post( $id ) );
		$this->assertFalse( wp_delete_post( $id, true ) );
		$this->assertSame( 'trash', get_post_status( $id ) );
	}

	public function test_administrador_apaga(): void {
		$id = $this->evento_no_ar();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertInstanceOf( \WP_Post::class, wp_delete_post( $id, true ) );
		$this->assertNull( get_post( $id ) );
	}

	public function test_filtro_permitir_exclusao_libera(): void {
		$id = $this->evento_no_ar();
		add_filter( 'agenda_maisblog_permitir_exclusao', '__return_true' );
		$this->assertInstanceOf( \WP_Post::class, wp_delete_post( $id, true ) );
	}

	public function test_cron_nao_apaga_agenda_mesmo_com_administrador_ou_wp_cli(): void {
		$id = $this->evento_no_ar();
		wp_trash_post( $id );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		add_filter( 'agenda_maisblog_contexto_wp_cli', '__return_true' );
		add_filter( 'wp_doing_cron', '__return_true' );
		$this->assertFalse( wp_delete_post( $id, true ) );
		$this->assertSame( 'trash', get_post_status( $id ) );
		// O mesmo usuário e o mesmo contexto WP-CLI, fora do cron, apagam.
		remove_filter( 'wp_doing_cron', '__return_true' );
		$this->assertInstanceOf( \WP_Post::class, wp_delete_post( $id, true ) );
	}

	public function test_wp_scheduled_delete_nao_apaga_agenda(): void {
		$id = $this->evento_no_ar();
		wp_trash_post( $id );
		update_post_meta( $id, '_wp_trash_meta_time', time() - 90 * DAY_IN_SECONDS );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		add_filter( 'agenda_maisblog_contexto_wp_cli', '__return_true' );
		do_action( 'wp_scheduled_delete' );
		$this->assertSame( 'trash', get_post_status( $id ) );
	}

	public function test_wp_cli_manual_sem_cron_apaga(): void {
		$id = $this->evento_no_ar();
		wp_set_current_user( 0 );
		$this->assertFalse( wp_delete_post( $id, true ) );
		add_filter( 'agenda_maisblog_contexto_wp_cli', '__return_true' );
		$this->assertInstanceOf( \WP_Post::class, wp_delete_post( $id, true ) );
	}

	public function test_exclusao_definitiva_pelo_administrador_deixa_registro(): void {
		$id = $this->evento_no_ar();
		$adm = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $this->curador );
		wp_delete_post( $id, true );
		$this->assertSame( [], array_filter( Log::da_entidade( 'evento', $id ), static fn( $l ) => 'excluido' === $l->acao ) );
		wp_set_current_user( $adm );
		wp_delete_post( $id, true );
		$linhas = array_values( array_filter( Log::da_entidade( 'evento', $id ), static fn( $l ) => 'excluido' === $l->acao ) );
		$this->assertCount( 1, $linhas );
		$this->assertSame( $adm, (int) $linhas[0]->ator_user_id );
		$this->assertSame( [ 'titulo' ], array_keys( $linhas[0]->dados ) );
	}

	public function test_auto_draft_pode_ser_apagado(): void {
		$id = wp_insert_post( [ 'post_type' => 'agenda_evento', 'post_status' => 'auto-draft', 'post_title' => 'Rascunho automatico' ] );
		$this->assertGreaterThan( 0, $id );
		$this->assertInstanceOf( \WP_Post::class, wp_delete_post( $id, true ) );
		$this->assertNull( get_post( $id ) );
	}

	public function test_outros_tipos_continuam_apagaveis(): void {
		$outro = self::factory()->post->create();
		$this->assertInstanceOf( \WP_Post::class, wp_delete_post( $outro, true ) );
	}

	public function test_xmlrpc_continua_bloqueado_para_admin(): void {
		$id = $this->evento_no_ar();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		add_filter( 'agenda_maisblog_contexto_xmlrpc', '__return_true' );
		$this->assertFalse( wp_delete_post( $id, true ) );
		$this->assertFalse( wp_trash_post( $id ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	public function test_lixeira_e_restauracao_registram_log(): void {
		$id    = $this->evento_no_ar();
		$vezes = new \ArrayObject();
		add_action(
			'agenda_maisblog_conteudo_mudou',
			static function ( $evento_id ) use ( $vezes ) {
				$vezes[] = (int) $evento_id;
			}
		);
		wp_trash_post( $id );
		$log = Log::da_entidade( 'evento', $id );
		$this->assertSame( 'lixeira', $log[0]->acao );
		$this->assertSame( $this->curador, (int) $log[0]->ator_user_id );
		$this->assertSame( [ $id ], $vezes->getArrayCopy() );
		wp_untrash_post( $id );
		$this->assertSame( 'restaurado', Log::da_entidade( 'evento', $id )[0]->acao );
		// Local também registra, sem a ação de conteúdo do evento.
		wp_trash_post( $this->local );
		$this->assertSame( 'lixeira', Log::da_entidade( 'local', $this->local )[0]->acao );
		$this->assertSame( [ $id ], $vezes->getArrayCopy() );
		// Outro tipo não registra nada.
		$outro = self::factory()->post->create();
		wp_trash_post( $outro );
		$this->assertSame( [], Log::da_entidade( 'evento', $outro ) );
	}

	/* ---------- B3: curador não torna pago um evento da comunidade ---------- */

	private function tentar_pagar_como_curador( int $id, string $status ): void {
		$this->painel();
		$this->preparar_form( $id, $this->dados( [ 'gratuito' => '0', 'preco' => 'R$ 50' ] ) );
		wp_update_post( [ 'ID' => $id, 'post_status' => $status ] );
	}

	public function test_curador_nao_torna_pago_evento_publicado_da_comunidade(): void {
		$id = $this->evento_no_ar();
		update_post_meta( $id, '_agenda_origem', 'organizador' );
		$this->tentar_pagar_como_curador( $id, 'publish' );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_gratuito', true ) );
		$this->assertSame( '', get_post_meta( $id, '_agenda_preco', true ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( '0', get_post_meta( $id, '_agenda_restrito', true ) );
		$this->assertStringContainsString( 'Evento pago só pode', $this->avisos( $id ) );
	}

	public function test_curador_nao_torna_pago_evento_pendente_da_comunidade(): void {
		$id = $this->da_comunidade( 'pending' );
		$this->tentar_pagar_como_curador( $id, 'pending' );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_gratuito', true ) );
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertStringContainsString( 'Evento pago só pode', $this->avisos( $id ) );
	}

	public function test_dono_torna_pago_evento_publicado_da_comunidade(): void {
		$id = $this->evento_no_ar();
		update_post_meta( $id, '_agenda_origem', 'organizador' );
		$this->como_dono();
		$this->tentar_pagar_como_curador( $id, 'publish' );
		$this->assertSame( '', get_post_meta( $id, '_agenda_gratuito', true ) );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ) );
	}

	public function test_validar_so_dispensa_o_pago_com_o_contexto_envio(): void {
		$id    = $this->da_comunidade( 'pending' );
		$campos = EventoDados::normalizar( $this->dados( [ 'gratuito' => '0', 'preco' => 'R$ 50' ] ) );
		$this->assertTrue( EventoDados::validar( $id, $campos, $this->curador, [ 'origem' => 'organizador', 'envio' => true ] ) );
		foreach ( [ [ 'origem' => 'organizador' ], [ 'origem' => 'organizador', 'envio' => 'true' ], [ 'origem' => 'organizador', 'envio' => 1 ], [] ] as $ctx ) {
			$r = EventoDados::validar( $id, $campos, $this->curador, $ctx );
			$this->assertWPError( $r );
			$this->assertSame( 'agenda_pago_sem_permissao', $r->get_error_code() );
		}
	}
}
