<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Admin\EventoMetabox;
use MaisBlog\Agenda\EventoDados;
use MaisBlog\Agenda\Locais;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Patrocinio;
use MaisBlog\Agenda\Recorrencia;

class TestPatrocinio extends AgendaTestCase {

	/** Texto do núcleo (WP 7.1.5, wp-admin/post.php) para item inexistente, por ação. */
	private const MSG_EDITAR = 'You attempted to edit an item that does not exist. Perhaps it was deleted?';

	private int $curador;
	private int $dono;

	public function set_up(): void {
		parent::set_up();
		$this->curador = self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
		$this->dono    = self::factory()->user->create( [ 'role' => 'administrator' ] );
		( new \WP_User( $this->dono ) )->add_cap( 'agenda_patrocinio' );
	}

	public function tear_down(): void {
		get_role( 'editor' )->remove_cap( 'agenda_patrocinio' );
		remove_all_filters( 'wp_redirect' );
		parent::tear_down();
	}

	private function restrito( string $status = 'publish' ): int {
		$id = Fabrica::evento( [ 'titulo' => 'Festival Patrocinado', 'status' => $status ] );
		update_post_meta( $id, '_agenda_pediu_patrocinio', true );
		return $id;
	}

	private function normal( string $status = 'publish', string $titulo = 'Festival Comum' ): int {
		return Fabrica::evento( [ 'titulo' => $titulo, 'status' => $status ] );
	}

	/** Roda a consulta como PRINCIPAL da tela de eventos do painel (como o edit.php faz). */
	private function principal( array $args ): array {
		global $wp_the_query, $wp_query;
		set_current_screen( 'edit-agenda_evento' );
		$antigo_the   = $wp_the_query;
		$antigo_q     = $wp_query;
		$wp_the_query = new \WP_Query();
		$wp_query     = $wp_the_query;
		$wp_the_query->query( $args + [ 'post_type' => 'agenda_evento', 'post_status' => 'any', 'fields' => 'ids' ] );
		$ids          = array_map( 'intval', $wp_the_query->posts );
		$wp_the_query = $antigo_the;
		$wp_query     = $antigo_q;
		return $ids;
	}

	public function test_restrito_por_pedido_por_nivel_e_por_edicao(): void {
		$id = $this->normal();
		$this->assertFalse( Patrocinio::restrito( $id ) );

		update_post_meta( $id, '_agenda_pediu_patrocinio', true );
		$this->assertTrue( Patrocinio::restrito( $id ) );
		delete_post_meta( $id, '_agenda_pediu_patrocinio' );
		$this->assertFalse( Patrocinio::restrito( $id ) );

		update_post_meta( $id, '_agenda_nivel_patrocinio', 'nenhum' );
		$this->assertFalse( Patrocinio::restrito( $id ) );
		update_post_meta( $id, '_agenda_nivel_patrocinio', 'destaque_cidade' );
		$this->assertTrue( Patrocinio::restrito( $id ) );
		update_post_meta( $id, '_agenda_nivel_patrocinio', '' );
		$this->assertFalse( Patrocinio::restrito( $id ) );

		update_post_meta( $id, EventoDados::META_EDICAO, [ 'titulo' => 'x', 'pediu_patrocinio' => false ] );
		$this->assertFalse( Patrocinio::restrito( $id ) );
		update_post_meta( $id, EventoDados::META_EDICAO, [ 'titulo' => 'x', 'pediu_patrocinio' => true ] );
		$this->assertTrue( Patrocinio::restrito( $id ) );
	}

	public function test_meta_restrito_acompanha_as_mudancas(): void {
		$id = $this->normal();
		$this->assertEmpty( get_post_meta( $id, '_agenda_restrito', true ) );

		update_post_meta( $id, '_agenda_pediu_patrocinio', true );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ) );
		delete_post_meta( $id, '_agenda_pediu_patrocinio' );
		$this->assertEmpty( get_post_meta( $id, '_agenda_restrito', true ) );

		update_post_meta( $id, '_agenda_nivel_patrocinio', 'patrocinado' );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ) );
		update_post_meta( $id, '_agenda_nivel_patrocinio', 'nenhum' );
		$this->assertEmpty( get_post_meta( $id, '_agenda_restrito', true ) );

		update_post_meta( $id, EventoDados::META_EDICAO, [ 'pediu_patrocinio' => true ] );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ) );
		delete_post_meta( $id, EventoDados::META_EDICAO );
		$this->assertEmpty( get_post_meta( $id, '_agenda_restrito', true ) );

		// Outras chaves não disparam a recomputação: derivada apagada à mão continua apagada.
		update_post_meta( $id, '_agenda_pediu_patrocinio', true );
		delete_post_meta( $id, '_agenda_restrito' );
		update_post_meta( $id, '_agenda_preco', '10' );
		$this->assertSame( [], get_post_meta( $id, '_agenda_restrito', false ) );
	}

	public function test_gravar_recalcula_o_restrito(): void {
		$id = $this->normal();
		update_post_meta( $id, '_agenda_pediu_patrocinio', true );
		delete_post_meta( $id, '_agenda_restrito' );
		$local = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => 'Teatro' ] );
		EventoDados::gravar( $id, [ 'cidade' => 'americana', 'local_id' => $local, 'gratuito' => true, 'regra' => [] ] );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ) );
	}

	public function test_meta_derivada_so_para_eventos(): void {
		$local = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => 'Teatro' ] );
		update_post_meta( $local, '_agenda_pediu_patrocinio', true );
		$this->assertSame( [], get_post_meta( $local, '_agenda_restrito', false ) );
	}

	public function test_curador_sem_cap_nao_edita_nem_le_restrito(): void {
		$r = $this->restrito( 'pending' );
		$n = $this->normal( 'pending' );
		wp_set_current_user( $this->curador );
		foreach ( [ 'edit_post', 'read_post', 'delete_post', 'publish_post', 'edit_agenda_item', 'read_agenda_item', 'delete_agenda_item' ] as $cap ) {
			$this->assertFalse( current_user_can( $cap, $r ), $cap . ' restrito' );
		}
		foreach ( [ 'edit_post', 'read_post', 'delete_post', 'publish_post' ] as $cap ) {
			$this->assertTrue( current_user_can( $cap, $n ), $cap . ' normal' );
		}
		// Restrito já publicado: a leitura pública segue normal (spec 9); editar, apagar e publicar não.
		$p = $this->restrito( 'publish' );
		$this->assertTrue( current_user_can( 'read_post', $p ) );
		$this->assertFalse( current_user_can( 'edit_post', $p ) );
		$this->assertFalse( current_user_can( 'delete_post', $p ) );
		// Visitante: a decisão do núcleo (cap 'read') fica intacta, nunca vira do_not_allow.
		$this->assertSame( [ 'read' ], map_meta_cap( 'read_post', 0, $p ) );
	}

	public function test_administrador_sem_cap_de_usuario_tambem_nao(): void {
		$r     = $this->restrito( 'pending' );
		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin );
		$this->assertFalse( current_user_can( 'edit_post', $r ) );
		$this->assertFalse( current_user_can( 'delete_post', $r ) );
	}

	public function test_dono_ve_e_edita(): void {
		$r = $this->restrito( 'pending' );
		wp_set_current_user( $this->dono );
		$this->assertTrue( Patrocinio::e_dono( $this->dono ) );
		$this->assertTrue( Patrocinio::pode_ver( $this->dono, $r ) );
		$this->assertTrue( current_user_can( 'edit_post', $r ) );
		$this->assertTrue( current_user_can( 'delete_post', $r ) );
		$this->assertTrue( current_user_can( 'read_post', $r ) );
		$this->assertContains( $r, $this->principal( [] ) );
	}

	public function test_cap_no_papel_nao_faz_dono(): void {
		get_role( 'editor' )->add_cap( 'agenda_patrocinio' );
		$editor = self::factory()->user->create( [ 'role' => 'editor' ] );
		$this->assertTrue( user_can( $editor, 'agenda_patrocinio' ) );
		$this->assertFalse( Patrocinio::e_dono( $editor ) );
		$r = $this->restrito( 'pending' );
		$this->assertFalse( user_can( $editor, 'edit_post', $r ) );
		$this->assertFalse( Patrocinio::e_dono( 0 ) );
		$this->assertFalse( Patrocinio::e_dono( 999999 ) );
	}

	public function test_lista_do_painel_esconde_restrito(): void {
		$r = $this->restrito( 'pending' );
		$n = $this->normal( 'pending' );
		wp_set_current_user( $this->curador );
		$ids = $this->principal( [] );
		$this->assertContains( $n, $ids );
		$this->assertNotContains( $r, $ids );

		$busca = $this->principal( [ 's' => 'Festival' ] );
		$this->assertContains( $n, $busca );
		$this->assertNotContains( $r, $busca );

		$this->assertSame( [], $this->principal( [ 'p' => $r ] ) );

		// Filtro de meta já existente é preservado (AND).
		update_post_meta( $n, '_agenda_preco', 'x' );
		$this->assertSame( [ $n ], $this->principal( [ 'meta_query' => [ [ 'key' => '_agenda_preco', 'value' => 'x' ] ] ] ) );

		wp_set_current_user( $this->dono );
		$this->assertContains( $r, $this->principal( [] ) );
	}

	public function test_lista_nao_afeta_consultas_internas_nem_o_site_publico(): void {
		$r = $this->restrito( 'publish' );
		wp_set_current_user( $this->curador );
		set_current_screen( 'edit-agenda_evento' );
		$this->assertContains( $r, get_posts( [ 'post_type' => 'agenda_evento', 'post_status' => 'any', 'fields' => 'ids', 'nopaging' => true ] ) );

		// Visitante no site: a consulta principal do front não é filtrada.
		set_current_screen( 'front' );
		wp_set_current_user( 0 );
		global $wp_the_query;
		$antigo       = $wp_the_query;
		$wp_the_query = new \WP_Query();
		$wp_the_query->query( [ 'post_type' => 'agenda_evento', 'fields' => 'ids' ] );
		$achou        = array_map( 'intval', $wp_the_query->posts );
		$wp_the_query = $antigo;
		$this->assertContains( $r, $achou );
	}

	public function test_lista_esconde_publicado_com_edicao_que_pediu_patrocinio(): void {
		$id = $this->normal( 'publish' );
		wp_set_current_user( $this->curador );
		$this->assertContains( $id, $this->principal( [] ) );
		update_post_meta( $id, EventoDados::META_EDICAO, [ 'titulo' => 'Novo', 'pediu_patrocinio' => true ] );
		$this->assertNotContains( $id, $this->principal( [] ) );
		$this->assertFalse( current_user_can( 'edit_post', $id ) );
		delete_post_meta( $id, EventoDados::META_EDICAO );
		$this->assertContains( $id, $this->principal( [] ) );
	}

	public function test_contagem_do_painel_nao_conta_restrito(): void {
		$this->restrito( 'pending' );
		$this->restrito( 'draft' );
		$this->normal( 'pending' );
		wp_cache_flush();
		wp_set_current_user( $this->curador );
		set_current_screen( 'edit-agenda_evento' );
		$c = wp_count_posts( 'agenda_evento' );
		$this->assertSame( 1, (int) $c->pending );
		$this->assertSame( 0, (int) $c->draft );

		wp_set_current_user( $this->dono );
		wp_cache_flush();
		$c = wp_count_posts( 'agenda_evento' );
		$this->assertSame( 2, (int) $c->pending );
		$this->assertSame( 1, (int) $c->draft );
	}

	public function test_mesclar_local_move_tambem_evento_restrito(): void {
		$de   = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => 'Teatro A' ] );
		$para = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => 'Teatro B' ] );
		$r    = $this->restrito( 'pending' );
		update_post_meta( $r, '_agenda_local_id', $de );
		wp_set_current_user( $this->curador );
		set_current_screen( 'edit-agenda_evento' );
		$this->assertTrue( Locais::mesclar( $de, $para, $this->curador ) );
		$this->assertSame( $para, (int) get_post_meta( $r, '_agenda_local_id', true ) );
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

	public function test_cancelar_data_de_restrito_pelo_curador_da_403(): void {
		$id    = $this->restrito( 'publish' );
		$regra = [ 'tipo' => 'semanal', 'dias' => [ 5 ], 'hora_inicio' => '20:00', 'hora_fim' => '23:00', 'de' => '2026-12-01', 'ate' => '2026-12-31' ];
		update_post_meta( $id, '_agenda_regra', $regra );
		Ocorrencias::sincronizar( $id, Recorrencia::gerar( $regra, wp_timezone() ) );
		$oc = Ocorrencias::do_evento( $id )[0];

		$this->preparar_cancelar( $this->curador, [ 'evento_id' => $id, 'ocorrencia_id' => $oc->id ], 'agenda_cancelar_data_' . $oc->id );
		try {
			EventoMetabox::tratar_cancelar_data();
			$this->fail( 'Deveria ter morrido.' );
		} catch ( \WPDieException $e ) {
			$this->assertStringContainsString( 'permissão', $e->getMessage() );
			$this->assertSame( 0, (int) Ocorrencias::do_evento( $id )[0]->cancelada );
		}

		$this->preparar_cancelar( $this->curador, [ 'evento_id' => $id ], 'agenda_cancelar_serie_' . $id );
		try {
			EventoMetabox::tratar_cancelar_serie();
			$this->fail( 'Deveria ter morrido.' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 0, (int) Ocorrencias::do_evento( $id )[0]->cancelada );
		}
	}

	/** Executa o gancho load-post.php e devolve [mensagem, resposta HTTP] do wp_die, ou null se deixou passar. */
	private function abrir_post_php( int $id, string $acao = '', string $nonce_acao = '', bool $nonce_ok = true ): ?array {
		$_GET['post'] = (string) $id;
		if ( '' !== $acao ) {
			$_GET['action'] = $_REQUEST['action'] = $acao;
		}
		if ( '' !== $nonce_acao ) {
			$_GET['_wpnonce'] = $_REQUEST['_wpnonce'] = $nonce_ok ? wp_create_nonce( $nonce_acao . $id ) : 'invalido';
		}
		$captura = [];
		add_filter(
			'wp_die_handler',
			static function () use ( &$captura ) {
				return static function ( $mensagem, $titulo, $args ) use ( &$captura ) {
					$captura = [ (string) $mensagem, (int) ( $args['response'] ?? 500 ) ];
					throw new \WPDieException( (string) $mensagem );
				};
			},
			99
		);
		try {
			Patrocinio::bloquear_edicao_direta();
			return null;
		} catch ( \WPDieException $e ) {
			return $captura;
		}
	}

	public function test_post_php_de_restrito_responde_como_inexistente(): void {
		$r = $this->restrito( 'pending' );
		$n = $this->normal( 'pending' );
		wp_set_current_user( $this->curador );

		// Mesmo texto e mesma resposta HTTP que o núcleo dá para ID inexistente (edição).
		$post_php = (string) file_get_contents( ABSPATH . 'wp-admin/post.php' );
		$this->assertStringContainsString( "wp_die( __( '" . self::MSG_EDITAR . "' ), 404 )", str_replace( "
", "
", $post_php ) );
		$this->assertSame( [ self::MSG_EDITAR, 404 ], $this->abrir_post_php( $r ) );
		$this->assertSame( [ self::MSG_EDITAR, 404 ], $this->abrir_post_php( $r, 'edit' ) );
		$this->assertNull( $this->abrir_post_php( $n ) );

		wp_set_current_user( $this->dono );
		$this->assertNull( $this->abrir_post_php( $r ) );
	}

	public function test_post_php_acoes_com_nonce_respondem_como_inexistente(): void {
		$r = $this->restrito( 'pending' );
		wp_set_current_user( $this->curador );
		$this->assertSame( [ 'The item you are trying to move to the Trash no longer exists.', 410 ], $this->abrir_post_php( $r, 'trash', 'trash-post_' ) );
		$this->assertSame( [ 'The item you are trying to restore from the Trash no longer exists.', 410 ], $this->abrir_post_php( $r, 'untrash', 'untrash-post_' ) );
		$this->assertSame( [ 'This item has already been deleted.', 410 ], $this->abrir_post_php( $r, 'delete', 'delete-post_' ) );
		// Nonce inválido: o gancho deixa o núcleo morrer com o aviso de link, igual a um ID inexistente.
		$this->assertNull( $this->abrir_post_php( $r, 'trash', 'trash-post_', false ) );
	}

	public function test_post_php_tambem_vale_para_envio_post_post_id(): void {
		$r = $this->restrito( 'pending' );
		wp_set_current_user( $this->curador );
		$_POST['post_ID'] = (string) $r;
		$this->expectException( \WPDieException::class );
		Patrocinio::bloquear_edicao_direta();
	}

	public function test_hooks_ligados_no_plugin(): void {
		$this->assertNotFalse( has_filter( 'map_meta_cap', [ Patrocinio::class, 'mapear' ] ) );
		$this->assertNotFalse( has_action( 'pre_get_posts', [ Patrocinio::class, 'filtrar_lista_do_painel' ] ) );
		$this->assertNotFalse( has_action( 'load-post.php', [ Patrocinio::class, 'bloquear_edicao_direta' ] ) );
		$this->assertNotFalse( has_filter( 'wp_count_posts', [ Patrocinio::class, 'filtrar_contagem' ] ) );
	}
}
