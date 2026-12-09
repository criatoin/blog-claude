<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Admin\Avisos;
use MaisBlog\Agenda\Admin\LocalMetabox;
use MaisBlog\Agenda\Locais;
use MaisBlog\Agenda\Log;
use MaisBlog\Agenda\Tipos;

class TestLocais extends AgendaTestCase {

	private int $curador;

	public function set_up(): void {
		parent::set_up();
		$this->curador = self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
	}

	public function tear_down(): void {
		$_POST    = [];
		$_REQUEST = [];
		$_GET     = [];
		parent::tear_down();
	}

	private function local( string $titulo, string $status = 'publish' ): int {
		return (int) wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => $status, 'post_title' => $titulo ] );
	}

	private function local_do_evento( int $evento ): int {
		return (int) get_post_meta( $evento, '_agenda_local_id', true );
	}

	/* ---------------------------- mesclar ---------------------------- */

	public function test_mesclar_move_eventos(): void {
		$de   = $this->local( 'Teatro Velho' );
		$para = $this->local( 'Teatro Novo' );
		$e1   = Fabrica::evento( [ 'titulo' => 'A' ] );
		$e2   = Fabrica::evento( [ 'titulo' => 'B', 'status' => 'draft' ] );
		update_post_meta( $e1, '_agenda_local_id', $de );
		update_post_meta( $e2, '_agenda_local_id', $de );

		$this->assertTrue( Locais::mesclar( $de, $para, $this->curador ) );
		$this->assertSame( $para, $this->local_do_evento( $e1 ) );
		$this->assertSame( $para, $this->local_do_evento( $e2 ) );
	}

	public function test_mesclar_mesmo_local_erro(): void {
		$id = $this->local( 'Praça' );
		$r  = Locais::mesclar( $id, $id, $this->curador );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_mesclar_mesmo_local', $r->get_error_code() );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	public function test_mesclar_exige_agenda_local(): void {
		$local  = $this->local( 'Praça' );
		$evento = Fabrica::evento();
		$this->assertSame( 'agenda_mesclar_invalido', Locais::mesclar( $local, $evento, $this->curador )->get_error_code() );
		$this->assertSame( 'agenda_mesclar_invalido', Locais::mesclar( $evento, $local, $this->curador )->get_error_code() );
		$this->assertSame( 'agenda_mesclar_invalido', Locais::mesclar( $local, 999999, $this->curador )->get_error_code() );
	}

	public function test_mesclar_nao_toca_eventos_de_outros_locais(): void {
		$de    = $this->local( 'Um' );
		$para  = $this->local( 'Dois' );
		$outro = $this->local( 'Três' );
		$e     = Fabrica::evento();
		$eo    = Fabrica::evento();
		update_post_meta( $e, '_agenda_local_id', $de );
		update_post_meta( $eo, '_agenda_local_id', $outro );
		Locais::mesclar( $de, $para, $this->curador );
		$this->assertSame( $outro, $this->local_do_evento( $eo ) );
		$this->assertSame( $para, $this->local_do_evento( $e ) );
	}

	public function test_mesclar_para_local_ja_mesclado_erro(): void {
		$a = $this->local( 'A' );
		$b = $this->local( 'B' );
		$c = $this->local( 'C' );
		Locais::mesclar( $a, $b, $this->curador );
		$r = Locais::mesclar( $c, $a, $this->curador );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_mesclar_destino_mesclado', $r->get_error_code() );
		$this->assertSame( 'publish', get_post_status( $c ) );
		$r = Locais::mesclar( $a, $c, $this->curador );
		$this->assertSame( 'agenda_mesclar_origem_mesclada', $r->get_error_code() );
		$this->assertSame( $b, (int) get_post_meta( $a, '_agenda_mesclado_em', true ) );
	}

	public function test_mesclar_para_local_na_lixeira_erro(): void {
		$a = $this->local( 'A' );
		$b = $this->local( 'B', 'trash' );
		$this->assertSame( 'agenda_mesclar_invalido', Locais::mesclar( $a, $b, $this->curador )->get_error_code() );
	}

	public function test_mesclar_reaponta_cadeia(): void {
		$x = $this->local( 'X' );
		$a = $this->local( 'A' );
		$b = $this->local( 'B' );
		Locais::mesclar( $x, $a, $this->curador );
		Locais::mesclar( $a, $b, $this->curador );
		$this->assertSame( $b, (int) get_post_meta( $x, '_agenda_mesclado_em', true ) );
		$this->assertSame( $b, (int) get_post_meta( $a, '_agenda_mesclado_em', true ) );
	}

	public function test_mesclar_loga_e_arquiva_origem(): void {
		$de   = $this->local( 'Velho' );
		$para = $this->local( 'Novo' );
		$e    = Fabrica::evento();
		update_post_meta( $e, '_agenda_local_id', $de );
		Locais::mesclar( $de, $para, $this->curador );
		$this->assertSame( 'draft', get_post_status( $de ) );
		$this->assertSame( $para, (int) get_post_meta( $de, '_agenda_mesclado_em', true ) );
		$log = Log::da_entidade( 'local', $de );
		$this->assertCount( 1, $log );
		$this->assertSame( 'local_mesclado', $log[0]->acao );
		$this->assertSame( $this->curador, (int) $log[0]->ator_user_id );
		$this->assertSame( $para, $log[0]->dados['para'] );
		$this->assertSame( 1, $log[0]->dados['eventos_movidos'] );
	}

	/* ----------------------------- buscar ---------------------------- */

	public function test_buscar_sem_acento(): void {
		$id = $this->local( 'Teatro de Arena' );
		$this->local( 'Praça Central' );
		$r = Locais::buscar( 'teatro arena' );
		$this->assertCount( 1, $r );
		$this->assertSame( $id, $r[0]['id'] );
		$this->assertCount( 1, Locais::buscar( 'ARENA teatro' ) );
		$this->local( 'Café Açúcar' );
		$this->assertCount( 1, Locais::buscar( 'cafe acucar' ) );
		$this->assertCount( 1, Locais::buscar( 'AÇÚ' ) );
	}

	public function test_buscar_ignora_rascunho_e_mesclado(): void {
		$this->local( 'Arena Rascunho', 'draft' );
		$de   = $this->local( 'Arena Velha' );
		$para = $this->local( 'Arena Nova' );
		Locais::mesclar( $de, $para, $this->curador );
		$this->local( 'Arena Lixo', 'trash' );
		$r = Locais::buscar( 'arena' );
		$this->assertCount( 1, $r );
		$this->assertSame( $para, $r[0]['id'] );
	}

	public function test_buscar_nao_expoe_endereco(): void {
		$id = $this->local( 'Casa de Shows' );
		update_post_meta( $id, '_agenda_cep', '13465000' );
		update_post_meta( $id, '_agenda_rua', 'Rua Secreta' );
		update_post_meta( $id, '_agenda_numero', '77' );
		wp_set_object_terms( $id, 'nova-odessa', 'agenda_cidade' );
		$r = Locais::buscar( 'casa' );
		$this->assertSame( [ 'id', 'nome', 'cidade' ], array_keys( $r[0] ) );
		$this->assertSame( 'Casa de Shows', $r[0]['nome'] );
		$this->assertSame( 'Nova Odessa', $r[0]['cidade'] );
		$this->assertStringNotContainsString( 'Secreta', (string) wp_json_encode( $r ) );
	}

	public function test_buscar_termo_vazio(): void {
		$this->local( 'Qualquer' );
		$this->assertSame( [], Locais::buscar( '' ) );
		$this->assertSame( [], Locais::buscar( "  \t " ) );
	}

	public function test_buscar_curinga_like_e_escapado(): void {
		$this->local( 'Praça' );
		$this->local( 'Ginásio' );
		$this->assertSame( [], Locais::buscar( '%' ) );
		$this->assertSame( [], Locais::buscar( '_' ) );
		$this->assertSame( [], Locais::buscar( 'P_aça' ) );
	}

	public function test_buscar_limite_e_ordem(): void {
		foreach ( [ 'Sala C', 'Sala A', 'Sala B' ] as $t ) {
			$this->local( $t );
		}
		$r = Locais::buscar( 'sala', 2 );
		$this->assertSame( [ 'Sala A', 'Sala B' ], array_column( $r, 'nome' ) );
		$this->assertCount( 1, Locais::buscar( 'sala', 0 ) );
		$this->assertCount( 3, Locais::buscar( 'sala', 1000 ) );
	}

	public function test_buscar_corta_termo_e_palavras(): void {
		$this->local( 'aa bb cc dd ee' );
		$this->local( 'aa bb cc dd ee ff' );
		// 6 palavras: só as 5 primeiras contam, então "zz" (6ª) não elimina o local.
		$r = Locais::buscar( 'aa bb cc dd ee zz' );
		$this->assertSame( [ 'aa bb cc dd ee', 'aa bb cc dd ee ff' ], array_column( $r, 'nome' ) );

		// Termo cortado em 60 caracteres: o sufixo além do 60º não participa.
		$longo = 'Teatro ' . str_repeat( 'x', 53 ); // 60 caracteres
		$this->local( $longo );
		$this->assertCount( 1, Locais::buscar( $longo . 'ABCDEFG' ) );
		$this->assertCount( 0, Locais::buscar( 'Teatro ' . str_repeat( 'x', 52 ) . 'y' ) );
	}

	public function test_buscar_ignora_palavras_curtas(): void {
		$id = $this->local( 'Teatro Municipal' );
		$this->assertSame( [], Locais::buscar( 'a' ) );
		$this->assertSame( [], Locais::buscar( 'a e o' ) );
		$r = Locais::buscar( 'a teatro' );
		$this->assertCount( 1, $r );
		$this->assertSame( $id, $r[0]['id'] );
		// Palavra curta não elimina resultados nem passa a ser filtro.
		$this->assertCount( 1, Locais::buscar( 'z teatro' ) );
	}

	/* --------------------------- aprovar_pendente --------------------- */

	private function pendente( string $titulo = 'Local Novo', array $cidades = [ 'nova-odessa' ], string $status = 'pending' ): int {
		$id = $this->local( $titulo, $status );
		if ( $cidades ) {
			wp_set_object_terms( $id, $cidades, 'agenda_cidade' );
		}
		return $id;
	}

	public function test_aprovar_pendente_publica_e_loga(): void {
		$id = $this->pendente();
		$this->assertTrue( Locais::aprovar_pendente( $id, $this->curador ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$log = Log::da_entidade( 'local', $id );
		$this->assertCount( 1, $log );
		$this->assertSame( 'local_aprovado', $log[0]->acao );
		$this->assertSame( $this->curador, (int) $log[0]->ator_user_id );
		$this->assertSame( [], (array) $log[0]->dados );
		$this->assertCount( 1, Locais::buscar( 'Local Novo' ) );
	}

	public function test_aprovar_pendente_passa_pela_guarda_em_contexto_externo(): void {
		// Em painel/REST/cron a guarda de publicação está ativa: a cidade única a satisfaz.
		add_filter( 'agenda_maisblog_contexto_externo', '__return_true' );
		wp_set_current_user( $this->curador );
		$id = $this->pendente();
		$this->assertTrue( Locais::aprovar_pendente( $id, $this->curador ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	public function test_aprovar_pendente_exige_uma_cidade(): void {
		foreach ( [ [], [ 'nova-odessa', 'americana' ] ] as $cidades ) {
			$id = $this->pendente( 'X' . count( $cidades ), $cidades );
			$r  = Locais::aprovar_pendente( $id, $this->curador );
			$this->assertWPError( $r );
			$this->assertSame( 'agenda_sem_local', $r->get_error_code() );
			$this->assertSame( 'pending', get_post_status( $id ) );
		}
		// Termo fora das 4 cidades.
		remove_filter( 'pre_insert_term', [ Tipos::class, 'bloquear_cidade_nova' ], 10 );
		$fora = wp_insert_term( 'Gotham', 'agenda_cidade', [ 'slug' => 'gotham' ] );
		add_filter( 'pre_insert_term', [ Tipos::class, 'bloquear_cidade_nova' ], 10, 2 );
		$this->assertNotWPError( $fora );
		$id = $this->pendente( 'Fora', [ 'gotham' ] );
		$this->assertSame( 'agenda_sem_local', Locais::aprovar_pendente( $id, $this->curador )->get_error_code() );
		$this->assertSame( 'pending', get_post_status( $id ) );
	}

	public function test_aprovar_pendente_ja_publicado_ok(): void {
		$id = $this->pendente( 'Ja No Ar', [ 'americana' ], 'publish' );
		$this->assertTrue( Locais::aprovar_pendente( $id, $this->curador ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( [], Log::da_entidade( 'local', $id ) );
		// Idempotente também após aprovar de verdade.
		$p = $this->pendente( 'Duas Vezes' );
		Locais::aprovar_pendente( $p, $this->curador );
		$this->assertTrue( Locais::aprovar_pendente( $p, $this->curador ) );
		$this->assertCount( 1, Log::da_entidade( 'local', $p ) );
	}

	public function test_aprovar_pendente_recusa_nao_local_e_lixeira(): void {
		$evento = Fabrica::evento( [ 'status' => 'pending' ] );
		$casos  = [
			'evento'    => $evento,
			'lixeira'   => $this->pendente( 'Lixo', [ 'nova-odessa' ], 'trash' ),
			'rascunho'  => $this->pendente( 'Rasc', [ 'nova-odessa' ], 'draft' ),
			'inexiste'  => 999999,
			'zero'      => 0,
		];
		foreach ( $casos as $nome => $id ) {
			$r = Locais::aprovar_pendente( $id, $this->curador );
			$this->assertWPError( $r, $nome );
			$this->assertSame( 'agenda_sem_local', $r->get_error_code(), $nome );
			$this->assertNotSame( '', $r->get_error_message(), $nome );
		}
		$this->assertSame( 'pending', get_post_status( $evento ) );
		$this->assertSame( 'trash', get_post_status( $casos['lixeira'] ) );
		$this->assertSame( 'draft', get_post_status( $casos['rascunho'] ) );
	}

	public function test_aprovar_pendente_exige_cap_do_ator(): void {
		$id  = $this->pendente();
		$org = self::factory()->user->create( [ 'role' => 'agenda_organizador' ] );
		$r   = Locais::aprovar_pendente( $id, $org );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_sem_permissao', $r->get_error_code() );
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertSame( [], Log::da_entidade( 'local', $id ) );
		// Usuário inexistente também é recusado.
		$this->assertSame( 'agenda_sem_permissao', Locais::aprovar_pendente( $id, 999999 )->get_error_code() );
		$this->assertSame( 'pending', get_post_status( $id ) );
		// Sistema (0) é aceito.
		$this->assertTrue( Locais::aprovar_pendente( $id, 0 ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	public function test_aprovar_pendente_confere_o_resultado_da_publicacao(): void {
		$id = $this->pendente();
		// Um gancho externo devolve o local a rascunho: não pode haver log de sucesso.
		add_action(
			'transition_post_status',
			static function ( $novo, $antigo, $post ) {
				if ( 'agenda_local' === $post->post_type && 'publish' === $novo ) {
					global $wpdb;
					$wpdb->update( $wpdb->posts, [ 'post_status' => 'draft' ], [ 'ID' => $post->ID ] );
					clean_post_cache( $post->ID );
				}
			},
			20,
			3
		);
		$r = Locais::aprovar_pendente( $id, $this->curador );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_sem_local', $r->get_error_code() );
		$this->assertSame( [], Log::da_entidade( 'local', $id ) );
	}

	public function test_aprovar_pendente_nao_escreve_em_falha(): void {
		$id = $this->pendente( 'Sem Cidade', [] );
		$antes = get_post( $id )->post_modified_gmt;
		Locais::aprovar_pendente( $id, $this->curador );
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertSame( $antes, get_post( $id )->post_modified_gmt );
		$this->assertSame( [], Log::da_entidade( 'local', $id ) );
	}

	/* ------------------------- handler de mesclar -------------------- */

	private function preparar( int $user, array $post, string $nonce_acao ): void {
		wp_set_current_user( $user );
		$_POST = $_REQUEST = $post + [ '_wpnonce' => wp_create_nonce( $nonce_acao ) ];
		add_filter(
			'wp_redirect',
			static function () {
				throw new SaiuException( 'redirect' );
			}
		);
	}

	public function test_curador_mescla_pelo_handler(): void {
		$de   = $this->local( 'Velho' );
		$para = $this->local( 'Novo' );
		$this->preparar( $this->curador, [ 'de' => $de, 'para' => $para ], 'agenda_mesclar_local_' . $de );
		try {
			LocalMetabox::tratar_mesclar();
			$this->fail( 'Deveria ter redirecionado.' );
		} catch ( SaiuException $e ) {
			$this->assertSame( 'draft', get_post_status( $de ) );
			$this->assertSame( $para, (int) get_post_meta( $de, '_agenda_mesclado_em', true ) );
		}
	}

	public function test_organizador_nao_mescla(): void {
		$de   = $this->local( 'Velho' );
		$para = $this->local( 'Novo' );
		$org  = self::factory()->user->create( [ 'role' => 'agenda_organizador' ] );
		$this->preparar( $org, [ 'de' => $de, 'para' => $para ], 'agenda_mesclar_local_' . $de );
		try {
			LocalMetabox::tratar_mesclar();
			$this->fail( 'Deveria ter morrido.' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 'publish', get_post_status( $de ) );
		}

		// Tem edit_post sobre o local, mas não tem agenda_curar.
		$quase = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		$u     = new \WP_User( $quase );
		foreach ( Tipos::caps_primitivas() as $cap ) {
			$u->add_cap( $cap );
		}
		$this->assertTrue( user_can( $quase, 'edit_post', $de ) );
		$this->assertFalse( user_can( $quase, 'agenda_curar' ) );
		$this->preparar( $quase, [ 'de' => $de, 'para' => $para ], 'agenda_mesclar_local_' . $de );
		try {
			LocalMetabox::tratar_mesclar();
			$this->fail( 'Deveria ter morrido.' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 'publish', get_post_status( $de ) );
			$this->assertSame( [], Log::da_entidade( 'local', $de ) );
		}
	}

	public function test_nonce_invalido_nao_mescla(): void {
		$de   = $this->local( 'Velho' );
		$para = $this->local( 'Novo' );
		$this->preparar( $this->curador, [ 'de' => $de, 'para' => $para, '_wpnonce' => 'errado' ], 'x' );
		try {
			LocalMetabox::tratar_mesclar();
			$this->fail( 'Deveria ter morrido.' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 'publish', get_post_status( $de ) );
		}
		// Nonce de outro local não vale.
		$outro = $this->local( 'Outro' );
		$this->preparar( $this->curador, [ 'de' => $de, 'para' => $para ], 'agenda_mesclar_local_' . $outro );
		try {
			LocalMetabox::tratar_mesclar();
			$this->fail( 'Deveria ter morrido.' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 'publish', get_post_status( $de ) );
		}
	}

	public function test_mesclar_erro_vira_aviso(): void {
		$de = $this->local( 'Velho' );
		$this->preparar( $this->curador, [ 'de' => $de, 'para' => $de ], 'agenda_mesclar_local_' . $de );
		try {
			LocalMetabox::tratar_mesclar();
			$this->fail( 'Deveria ter redirecionado.' );
		} catch ( SaiuException $e ) {
			$_GET['post'] = (string) $de;
			ob_start();
			Avisos::mostrar();
			$this->assertStringContainsString( 'notice-error', ob_get_clean() );
		}
	}

	/* ----------------------------- salvar ---------------------------- */

	private function preparar_save( int $id, int $user, array $dados ): void {
		wp_set_current_user( $user );
		$_POST = [ 'agenda_local' => $dados, LocalMetabox::NONCE_CAMPO => wp_create_nonce( LocalMetabox::NONCE_ACAO . '_' . $id ) ];
	}

	private function avisos( int $id ): string {
		$_GET['post'] = (string) $id;
		ob_start();
		Avisos::mostrar();
		return ob_get_clean();
	}

	public function test_salvar_local_exige_cidade(): void {
		$id = $this->local( 'Sem Cidade' );
		$this->preparar_save( $id, $this->curador, [ 'cidade' => '', 'rua' => 'Rua A' ] );
		LocalMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertStringContainsString( 'cidade', $this->avisos( $id ) );

		$this->preparar_save( $id, $this->curador, [ 'cidade' => 'gotham' ] );
		LocalMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertSame( 'draft', get_post_status( $id ) );

		$_POST = [];
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		$this->preparar_save( $id, $this->curador, [ 'cidade' => 'nova-odessa', 'rua' => 'Rua A', 'bairro' => 'Centro' ] );
		LocalMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( 'nova-odessa', wp_get_object_terms( $id, 'agenda_cidade' )[0]->slug );
		$this->assertSame( 'Rua A', get_post_meta( $id, '_agenda_rua', true ) );
		$this->assertSame( 'Centro', get_post_meta( $id, '_agenda_bairro', true ) );
	}

	public function test_cep_so_digitos(): void {
		$id = $this->local( 'Com CEP' );
		$this->preparar_save( $id, $this->curador, [ 'cidade' => 'americana', 'cep' => '13465-000' ] );
		LocalMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertSame( '13465000', get_post_meta( $id, '_agenda_cep', true ) );
		$this->assertSame( 'publish', get_post_status( $id ) );

		$this->preparar_save( $id, $this->curador, [ 'cidade' => 'americana', 'cep' => '123' ] );
		LocalMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertSame( '', get_post_meta( $id, '_agenda_cep', true ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertStringContainsString( 'CEP inválido', $this->avisos( $id ) );
	}

	public function test_salvar_sem_nonce_ou_sem_cap_nao_faz_nada(): void {
		$id = $this->local( 'Intocado' );
		$this->preparar_save( $id, $this->curador, [ 'cidade' => 'nova-odessa', 'rua' => 'X' ] );
		unset( $_POST[ LocalMetabox::NONCE_CAMPO ] );
		LocalMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertSame( '', get_post_meta( $id, '_agenda_rua', true ) );

		$org = self::factory()->user->create( [ 'role' => 'agenda_organizador' ] );
		$this->preparar_save( $id, $org, [ 'cidade' => 'nova-odessa', 'rua' => 'X' ] );
		LocalMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertSame( '', get_post_meta( $id, '_agenda_rua', true ) );
	}

	/* --------------------- log, guarda e taxonomia -------------------- */

	public function test_salvar_local_loga_editado_apenas_campos_alterados(): void {
		$id = $this->local( 'Log Local' );
		$this->preparar_save( $id, $this->curador, [ 'cidade' => 'americana', 'rua' => 'Rua A', 'bairro' => 'Centro' ] );
		LocalMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->preparar_save( $id, $this->curador, [ 'cidade' => 'americana', 'rua' => 'Rua B', 'bairro' => 'Centro' ] );
		LocalMetabox::ao_salvar_post( $id, get_post( $id ) );
		$log = Log::da_entidade( 'local', $id );
		$this->assertSame( 'editado', $log[0]->acao );
		$this->assertSame( [ 'rua' => 'Rua A' ], $log[0]->dados['antes'] );
		$this->assertSame( [ 'rua' => 'Rua B' ], $log[0]->dados['depois'] );
		$this->assertSame( $this->curador, (int) $log[0]->ator_user_id );
	}

	public function test_salvar_local_sem_mudanca_nao_loga(): void {
		$id = $this->local( 'Sem Mudanca' );
		$this->preparar_save( $id, $this->curador, [ 'cidade' => 'americana', 'rua' => 'Rua A' ] );
		LocalMetabox::ao_salvar_post( $id, get_post( $id ) );
		$antes = count( Log::da_entidade( 'local', $id ) );
		$this->preparar_save( $id, $this->curador, [ 'cidade' => 'americana', 'rua' => 'Rua A' ] );
		LocalMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertCount( $antes, Log::da_entidade( 'local', $id ) );
	}

	private function contexto_externo(): void {
		add_filter( 'agenda_maisblog_contexto_externo', '__return_true' );
		wp_set_current_user( $this->curador );
	}

	public function test_guarda_publicacao_local_sem_cidade_volta_para_rascunho(): void {
		$this->contexto_externo();
		$id = $this->local( 'Sem Cidade Guarda', 'draft' );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertStringContainsString( 'cidade', $this->avisos( $id ) );
	}

	public function test_guarda_publicacao_local_com_cidade_permite(): void {
		$this->contexto_externo();
		$id = $this->local( 'Com Cidade Guarda', 'draft' );
		wp_set_object_terms( $id, 'nova-odessa', 'agenda_cidade' );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	public function test_guarda_local_com_duas_cidades_volta_para_rascunho(): void {
		$this->contexto_externo();
		$id = $this->local( 'Duas Cidades', 'draft' );
		wp_set_object_terms( $id, [ 'nova-odessa', 'americana' ], 'agenda_cidade' );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		$this->assertSame( 'draft', get_post_status( $id ) );
	}

	public function test_taxonomia_cidade_sem_ui_do_core(): void {
		$tax = get_taxonomy( 'agenda_cidade' );
		$this->assertFalse( $tax->meta_box_cb );
		$this->assertFalse( $tax->show_in_quick_edit );
	}

	/* ----------------------------- metabox --------------------------- */

	public function test_metabox_local_renderiza_sem_avisos(): void {
		$id    = $this->local( 'Teatro "Aspas" & Cia' );
		$outro = $this->local( 'Praça <b>Central</b>' );
		$this->local( 'Rascunho Fora', 'draft' );
		wp_set_current_user( $this->curador );
		ob_start();
		LocalMetabox::renderizar( get_post( $id ) );
		$html = ob_get_clean();
		foreach ( [ 'cep', 'rua', 'numero', 'complemento', 'bairro', 'cidade' ] as $nome ) {
			$this->assertStringContainsString( 'name="agenda_local[' . $nome . ']"', $html, $nome );
		}
		foreach ( Tipos::CIDADES as $slug => $nome ) {
			$this->assertStringContainsString( 'value="' . $slug . '"', $html );
		}
		$this->assertStringContainsString( 'agenda-mesclar-destino', $html );
		$this->assertStringContainsString( 'class="button agenda-mesclar"', $html );
		$this->assertStringContainsString( 'data-nonce="' . wp_create_nonce( 'agenda_mesclar_local_' . $id ) . '"', $html );
		$this->assertStringContainsString( 'data-nome="' . esc_attr( 'Praça <b>Central</b>' ) . '"', $html );
		$this->assertStringContainsString( 'data-origem="' . esc_attr( 'Teatro "Aspas" & Cia' ) . '"', $html );
		$this->assertStringNotContainsString( '<b>Central</b>', $html );
		$this->assertStringNotContainsString( 'Rascunho Fora', $html );
		$this->assertStringContainsString( 'value="' . $outro . '"', $html );
		$this->assertStringNotContainsString( 'value="' . $id . '" data-nome', $html );
	}

	public function test_local_sem_editor_de_blocos_e_so_titulo(): void {
		$this->assertFalse( LocalMetabox::sem_editor_de_blocos( true, 'agenda_local' ) );
		$this->assertTrue( LocalMetabox::sem_editor_de_blocos( true, 'post' ) );
		$this->assertTrue( post_type_supports( 'agenda_local', 'title' ) );
		$this->assertFalse( post_type_supports( 'agenda_local', 'editor' ) );
		$this->assertFalse( post_type_supports( 'agenda_local', 'thumbnail' ) );
	}
}
