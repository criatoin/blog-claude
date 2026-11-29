<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Admin\EventoMetabox;
use MaisBlog\Agenda\EventoDados;
use MaisBlog\Agenda\Locais;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Patrocinio;
use MaisBlog\Agenda\Recorrencia;

class TestPatrocinio extends AgendaTestCase {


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
		$this->assertSame( '0', get_post_meta( $id, '_agenda_restrito', true ) );

		update_post_meta( $id, '_agenda_pediu_patrocinio', true );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ) );
		delete_post_meta( $id, '_agenda_pediu_patrocinio' );
		$this->assertSame( '0', get_post_meta( $id, '_agenda_restrito', true ) );

		update_post_meta( $id, '_agenda_nivel_patrocinio', 'patrocinado' );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ) );
		update_post_meta( $id, '_agenda_nivel_patrocinio', 'nenhum' );
		$this->assertSame( '0', get_post_meta( $id, '_agenda_restrito', true ) );

		update_post_meta( $id, EventoDados::META_EDICAO, [ 'pediu_patrocinio' => true ] );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ) );
		delete_post_meta( $id, EventoDados::META_EDICAO );
		$this->assertSame( '0', get_post_meta( $id, '_agenda_restrito', true ) );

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

	public function test_site_publico_e_visitante_nao_sao_afetados(): void {
		$r = $this->restrito( 'publish' );
		wp_set_current_user( 0 );
		set_current_screen( 'front' );
		global $wp_the_query;
		$antigo       = $wp_the_query;
		$wp_the_query = new \WP_Query();
		$wp_the_query->query( [ 'post_type' => 'agenda_evento', 'fields' => 'ids' ] );
		$achou        = array_map( 'intval', $wp_the_query->posts );
		$wp_the_query = $antigo;
		$this->assertContains( $r, $achou );
		// Visitante sem usuário em contexto admin-ajax (rotas públicas): também não é filtrado.
		set_current_screen( 'admin-ajax' );
		$this->assertContains( $r, get_posts( [ 'post_type' => 'agenda_evento', 'fields' => 'ids', 'nopaging' => true ] ) );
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
		$oc    = Ocorrencias::do_evento( $id )[0];
		$falta = 987654321;

		$this->preparar_cancelar( $this->curador, [ 'evento_id' => $id, 'ocorrencia_id' => $oc->id ], 'agenda_cancelar_data_' . $oc->id );
		$restrito = $this->capturar_die( [ EventoMetabox::class, 'tratar_cancelar_data' ] );
		$this->preparar_cancelar( $this->curador, [ 'evento_id' => $falta, 'ocorrencia_id' => $oc->id ], 'agenda_cancelar_data_' . $oc->id );
		$ausente = $this->capturar_die( [ EventoMetabox::class, 'tratar_cancelar_data' ] );
		$this->assertSame( [ 'Você não tem permissão para fazer isso.', 403 ], $restrito );
		$this->assertSame( $ausente, $restrito );
		$this->assertSame( 0, (int) Ocorrencias::do_evento( $id )[0]->cancelada );

		$this->preparar_cancelar( $this->curador, [ 'evento_id' => $id ], 'agenda_cancelar_serie_' . $id );
		$restrito = $this->capturar_die( [ EventoMetabox::class, 'tratar_cancelar_serie' ] );
		$this->preparar_cancelar( $this->curador, [ 'evento_id' => $falta ], 'agenda_cancelar_serie_' . $falta );
		$ausente = $this->capturar_die( [ EventoMetabox::class, 'tratar_cancelar_serie' ] );
		$this->assertSame( [ 'Você não tem permissão para fazer isso.', 403 ], $restrito );
		$this->assertSame( $ausente, $restrito );
		$this->assertSame( 0, (int) Ocorrencias::do_evento( $id )[0]->cancelada );
	}

	/* ------------------------------------------------------------------ */
	/* Rodada de correção 1                                                */
	/* ------------------------------------------------------------------ */

	/** Roda $fn capturando o wp_die: [mensagem, resposta HTTP] ou null se não morreu. */
	private function capturar_die( callable $fn ): ?array {
		$captura = [];
		$filtro  = static function () use ( &$captura ) {
			return static function ( $mensagem, $titulo = '', $args = [] ) use ( &$captura ) {
				$captura = [ (string) $mensagem, (int) ( is_array( $args ) ? ( $args['response'] ?? 500 ) : 500 ) ];
				throw new \WPDieException( (string) $mensagem );
			};
		};
		add_filter( 'wp_die_handler', $filtro, 99 );
		try {
			$fn();
			return null;
		} catch ( \WPDieException $e ) {
			return $captura;
		} finally {
			remove_filter( 'wp_die_handler', $filtro, 99 );
		}
	}

	private function ajax_como( callable $fn ): array {
		$ajax = static fn() => true;
		$die  = static function () {
			return static function ( $mensagem ) {
				throw new \WPDieException( (string) $mensagem );
			};
		};
		add_filter( 'wp_doing_ajax', $ajax );
		add_filter( 'wp_die_ajax_handler', $die, 1 );
		set_current_screen( 'admin-ajax' );
		ob_start();
		try {
			$fn();
		} catch ( \WPDieException $e ) {
			unset( $e );
		} finally {
			$saida = (string) ob_get_clean();
			remove_filter( 'wp_doing_ajax', $ajax );
			remove_filter( 'wp_die_ajax_handler', $die, 1 );
		}
		$json = json_decode( $saida, true );
		return [ $saida, is_array( $json ) ? $json : [] ];
	}

	public function test_find_posts_do_painel_nao_lista_restrito_nem_sem_meta(): void {
		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
		$r = $this->restrito( 'pending' );
		$n = $this->normal( 'pending', 'Festival Aberto' );
		$s = $this->normal( 'draft', 'Festival Sem Indice' );
		delete_post_meta( $s, '_agenda_restrito' );
		wp_update_post( [ 'ID' => $r, 'post_title' => 'Segredo Patrocinado' ] );
		$publicado = $this->restrito( 'publish' );
		wp_update_post( [ 'ID' => $publicado, 'post_title' => 'Segredo Publicado' ] );
		$pagina = self::factory()->post->create( [ 'post_type' => 'page', 'post_title' => 'Pagina Comum', 'post_status' => 'draft' ] );

		$buscar = function () {
			$_POST = $_REQUEST = [ 'ps' => '', '_ajax_nonce' => wp_create_nonce( 'find-posts' ) ];
			return $this->ajax_como( 'wp_ajax_find_posts' )[0];
		};

		wp_set_current_user( $this->curador );
		$saida = $buscar();
		$this->assertStringContainsString( 'Festival Aberto', $saida );
		$this->assertStringContainsString( 'Pagina Comum', $saida, 'outros tipos continuam aparecendo' );
		$this->assertStringNotContainsString( 'Segredo Patrocinado', $saida );
		$this->assertStringNotContainsString( 'Segredo Publicado', $saida );
		$this->assertStringNotContainsString( 'Festival Sem Indice', $saida, 'sem derivada = oculto' );

		wp_set_current_user( $this->dono );
		$saida = $buscar();
		$this->assertStringContainsString( 'Segredo Patrocinado', $saida );
		$this->assertStringContainsString( 'Festival Aberto', $saida );
		$this->assertNotSame( 0, $pagina );
	}

	public function test_busca_rapida_de_menu_nao_lista_restrito(): void {
		require_once ABSPATH . 'wp-admin/includes/nav-menu.php';
		$r = $this->restrito( 'publish' );
		wp_update_post( [ 'ID' => $r, 'post_title' => 'Festival Segredo' ] );
		$n = $this->normal( 'publish', 'Festival Aberto' );
		$pedido = [ 'type' => 'quick-search-posttype-agenda_evento', 'q' => 'Festival', 'response-format' => 'json' ];

		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin );
		set_current_screen( 'admin-ajax' );
		ob_start();
		_wp_ajax_menu_quick_search( $pedido );
		$saida = (string) ob_get_clean();
		$this->assertStringContainsString( 'Festival Aberto', $saida );
		$this->assertStringNotContainsString( 'Festival Segredo', $saida );

		// get-post-item (json e markup) responde como item sem título.
		foreach ( [ 'json', 'markup' ] as $formato ) {
			ob_start();
			_wp_ajax_menu_quick_search( [ 'type' => 'get-post-item', 'object_type' => 'agenda_evento', 'ID' => $r, 'response-format' => $formato ] );
			$saida = (string) ob_get_clean();
			$this->assertStringNotContainsString( 'Festival Segredo', $saida, $formato );
		}
		ob_start();
		_wp_ajax_menu_quick_search( [ 'type' => 'get-post-item', 'object_type' => 'agenda_evento', 'ID' => $n, 'response-format' => 'json' ] );
		$this->assertStringContainsString( 'Festival Aberto', (string) ob_get_clean() );

		wp_set_current_user( $this->dono );
		ob_start();
		_wp_ajax_menu_quick_search( $pedido );
		$this->assertStringContainsString( 'Festival Segredo', (string) ob_get_clean() );
	}

	public function test_titulo_de_restrito_some_no_admin_para_nao_dono(): void {
		$r = $this->restrito( 'pending' );
		wp_update_post( [ 'ID' => $r, 'post_title' => 'Titulo Secreto' ] );
		wp_set_current_user( $this->curador );
		set_current_screen( 'edit-agenda_evento' );
		$this->assertSame( '', get_the_title( $r ) );
		wp_set_current_user( $this->dono );
		$this->assertSame( 'Titulo Secreto', get_the_title( $r ) );
		// Fora do painel (site público) o título do publicado não é mexido.
		$p = $this->restrito( 'publish' );
		wp_update_post( [ 'ID' => $p, 'post_title' => 'Titulo Publico' ] );
		wp_set_current_user( 0 );
		set_current_screen( 'front' );
		$this->assertSame( 'Titulo Publico', get_the_title( $p ) );
	}

	public function test_consulta_interna_pode_incluir_restritos_so_por_argumento_de_codigo(): void {
		$r = $this->restrito( 'pending' );
		wp_set_current_user( $this->curador );
		set_current_screen( 'edit-agenda_evento' );
		$base = [ 'post_type' => 'agenda_evento', 'post_status' => 'any', 'fields' => 'ids', 'nopaging' => true ];
		$this->assertNotContains( $r, get_posts( $base ) );
		$this->assertContains( $r, get_posts( $base + [ 'agenda_incluir_restritos' => true ] ) );
		// Texto vindo de requisição (qualquer coisa que não seja o booleano true) nunca vale.
		$this->assertNotContains( $r, get_posts( $base + [ 'agenda_incluir_restritos' => '1' ] ) );
		$this->assertNotContains( $r, get_posts( $base + [ 'agenda_incluir_restritos' => 'true' ] ) );
		// A consulta PRINCIPAL ignora o argumento, mesmo booleano, e variáveis da requisição não o criam.
		$_GET = $_POST = $_REQUEST = [ 'agenda_incluir_restritos' => '1' ];
		$this->assertNotContains( $r, $this->principal( [ 'agenda_incluir_restritos' => true ] ) );
		$this->assertNotContains( $r, $this->principal( [] ) );
	}

	public function test_consulta_multitipo_so_esconde_o_que_e_evento_restrito(): void {
		$r = $this->restrito( 'pending' );
		$n = $this->normal( 'pending' );
		$pagina = self::factory()->post->create( [ 'post_type' => 'page', 'post_status' => 'draft' ] );
		wp_set_current_user( $this->curador );
		set_current_screen( 'edit-agenda_evento' );
		$ids = get_posts( [ 'post_type' => [ 'page', 'agenda_evento' ], 'post_status' => 'any', 'fields' => 'ids', 'nopaging' => true, 'post__not_in' => [ 999999 ] ] );
		$this->assertContains( $pagina, $ids );
		$this->assertContains( $n, $ids );
		$this->assertNotContains( $r, $ids );
		// post__not_in já existente é preservado.
		$ids = get_posts( [ 'post_type' => [ 'page', 'agenda_evento' ], 'post_status' => 'any', 'fields' => 'ids', 'nopaging' => true, 'post__not_in' => [ $n ] ] );
		$this->assertNotContains( $n, $ids );
		$this->assertContains( $pagina, $ids );
	}

	public function test_evento_sem_meta_derivada_fica_oculto_ate_reindexar(): void {
		$aberto = $this->normal( 'pending', 'Festival Aberto' );
		$preso  = $this->restrito( 'pending' );
		foreach ( [ $aberto, $preso ] as $id ) {
			delete_post_meta( $id, '_agenda_restrito' );
		}
		wp_set_current_user( $this->curador );
		$this->assertNotContains( $aberto, $this->principal( [] ) );
		$this->assertNotContains( $preso, $this->principal( [] ) );
		wp_cache_flush();
		set_current_screen( 'edit-agenda_evento' );
		$this->assertSame( 0, (int) wp_count_posts( 'agenda_evento' )->pending );

		$this->assertSame( 2, Patrocinio::reindexar() );
		$this->assertSame( '0', get_post_meta( $aberto, '_agenda_restrito', true ) );
		$this->assertSame( '1', get_post_meta( $preso, '_agenda_restrito', true ) );
		$this->assertContains( $aberto, $this->principal( [] ) );
		$this->assertNotContains( $preso, $this->principal( [] ) );
	}

	public function test_evento_novo_sempre_ganha_a_meta_derivada_pelos_ganchos(): void {
		$id = $this->normal();
		$this->assertSame( '0', get_post_meta( $id, '_agenda_restrito', true ) );
		$id2 = $this->restrito();
		$this->assertSame( '1', get_post_meta( $id2, '_agenda_restrito', true ) );
	}

	public function test_verificar_versao_dispara_a_reindexacao(): void {
		$id = $this->normal( 'pending' );
		delete_post_meta( $id, '_agenda_restrito' );
		\MaisBlog\Agenda\Instalador::$ja_verificou = false;
		update_option( 'agenda_maisblog_versao', '0.0.1' );
		set_current_screen( 'dashboard' );
		\MaisBlog\Agenda\Instalador::verificar_versao();
		$this->assertSame( '0', get_post_meta( $id, '_agenda_restrito', true ) );
	}

	public function test_meses_do_painel_nao_revelam_mes_de_restrito(): void {
		$a = $this->restrito( 'pending' );
		$b = $this->normal( 'pending' );
		wp_update_post( [ 'ID' => $a, 'edit_date' => true, 'post_date' => '2025-03-10 10:00:00', 'post_date_gmt' => '2025-03-10 13:00:00' ] );
		wp_update_post( [ 'ID' => $b, 'edit_date' => true, 'post_date' => '2025-05-10 10:00:00', 'post_date_gmt' => '2025-05-10 13:00:00' ] );
		set_current_screen( 'edit-agenda_evento' );
		$meses = static fn() => array_map( static fn( $m ) => (int) $m->year . '-' . (int) $m->month, (array) apply_filters( 'pre_months_dropdown_query', false, 'agenda_evento' ) );
		wp_set_current_user( $this->curador );
		$this->assertContains( '2025-5', $meses() );
		$this->assertNotContains( '2025-3', $meses() );
		wp_set_current_user( $this->dono );
		$this->assertFalse( apply_filters( 'pre_months_dropdown_query', false, 'agenda_evento' ) );
		// Outros tipos não são tocados.
		wp_set_current_user( $this->curador );
		$this->assertFalse( apply_filters( 'pre_months_dropdown_query', false, 'agenda_local' ) );
	}

	public function test_papel_com_a_cap_nao_faz_dono_nem_cadastra_pago(): void {
		get_role( 'agenda_curador' )->add_cap( 'agenda_patrocinio' );
		try {
			$this->assertTrue( user_can( $this->curador, 'agenda_patrocinio' ) );
			$local = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => 'Teatro' ] );
			$campos = [ 'cidade' => '', 'local_id' => $local, 'gratuito' => false, 'regra' => [] ];
			$r = \MaisBlog\Agenda\EventoDados::validar( 0, $campos, $this->curador );
			$this->assertWPError( $r );
			$this->assertSame( 'agenda_pago_sem_permissao', $r->get_error_code() );
			// O dono de verdade (cap no usuário) passa pela regra do pago e cai na próxima validação.
			$r = \MaisBlog\Agenda\EventoDados::validar( 0, $campos, $this->dono );
			$this->assertSame( 'agenda_sem_cidade', $r->get_error_code() );

			// Rascunho salvo pelo formulário do painel (Admin/EventoMetabox).
			$id = Fabrica::evento( [ 'titulo' => 'Pago', 'status' => 'pending' ] );
			wp_set_current_user( $this->curador );
			$_POST = [
				'agenda'                               => [ 'cidade' => 'americana', 'local_id' => (string) $local, 'gratuito' => '0', 'preco' => 'R$ 50', 'classificacao' => 'livre', 'regra' => [] ],
				EventoMetabox::NONCE_CAMPO => wp_create_nonce( EventoMetabox::NONCE_ACAO . '_' . $id ),
			];
			wp_update_post( [ 'ID' => $id, 'post_title' => 'Pago 2' ] );
			$this->assertSame( '', (string) get_post_meta( $id, '_agenda_preco', true ), 'papel com a cap nao grava pago' );
		} finally {
			get_role( 'agenda_curador' )->remove_cap( 'agenda_patrocinio' );
		}
		$id = Fabrica::evento( [ 'titulo' => 'Pago dono', 'status' => 'pending' ] );
		wp_set_current_user( $this->dono );
		$_POST = [
			'agenda'                   => [ 'cidade' => 'americana', 'local_id' => (string) $local, 'gratuito' => '0', 'preco' => 'R$ 50', 'classificacao' => 'livre', 'regra' => [] ],
			EventoMetabox::NONCE_CAMPO => wp_create_nonce( EventoMetabox::NONCE_ACAO . '_' . $id ),
		];
		wp_update_post( [ 'ID' => $id, 'post_title' => 'Pago dono 2' ] );
		$this->assertSame( 'R$ 50', get_post_meta( $id, '_agenda_preco', true ) );
	}

	public function test_papel_com_o_nome_da_cap_nao_faz_dono(): void {
		add_role( 'agenda_patrocinio', 'Falso dono' );
		try {
			$u = self::factory()->user->create( [ 'role' => 'agenda_patrocinio' ] );
			$this->assertNotEmpty( get_userdata( $u )->caps['agenda_patrocinio'] );
			$this->assertFalse( Patrocinio::e_dono( $u ) );
		} finally {
			remove_role( 'agenda_patrocinio' );
		}
	}

	/* ---- post.php: o núcleo passa a tratar o restrito como ID que não existe ---- */

	private function aplicar_forma( string $forma, int $id, int $outro ): void {
		$_GET = $_POST = $_REQUEST = [];
		$nonce = static fn( string $acao ) => wp_create_nonce( $acao . $id );
		switch ( $forma ) {
			case 'edit':
				$_GET = [ 'post' => (string) $id, 'action' => 'edit' ];
				break;
			case 'sem_acao':
				$_GET = [ 'post' => (string) $id ];
				break;
			case 'acao_desconhecida':
				$_GET = [ 'post' => (string) $id, 'action' => 'xyz' ];
				break;
			case 'trash':
			case 'untrash':
			case 'delete':
				$_GET = [ 'post' => (string) $id, 'action' => $forma, '_wpnonce' => $nonce( $forma . '-post_' ) ];
				break;
			case 'deletepost':
				$_POST = [ 'post_ID' => (string) $id, 'action' => 'deletepost' ];
				break;
			case 'preview':
				$_GET = [ 'post' => (string) $id, 'action' => 'preview', 'wp-preview' => 'dopreview' ];
				break;
			case 'editpost':
				$_POST = [ 'post_ID' => (string) $id, 'action' => 'editpost', '_wpnonce' => $nonce( 'update-post_' ) ];
				$_GET  = [ 'post' => (string) $id ];
				break;
			case 'incompativel':
				$_GET  = [ 'post' => (string) $id, 'action' => 'edit' ];
				$_POST = [ 'post_ID' => (string) $outro ];
				break;
		}
		$_REQUEST = array_merge( $_GET, $_POST );
	}

	/** O que o post.php do núcleo enxergaria: existência do ID e a relação entre os campos. */
	private function enxergado(): array {
		$visto = static function ( array $v ): array {
			foreach ( $v as $k => $valor ) {
				if ( in_array( $k, [ 'post', 'post_ID' ], true ) ) {
					$v[ $k ] = get_post( (int) $valor ) ? 'EXISTE' : 'NAO_EXISTE';
				} elseif ( '_wpnonce' === $k ) {
					$v[ $k ] = 'nonce';
				}
			}
			return $v;
		};
		$g = $_GET;
		$p = $_POST;
		return [
			'get'     => $visto( $g ),
			'post'    => $visto( $p ),
			'request' => $visto( $_REQUEST ),
			'iguais'  => isset( $g['post'], $p['post_ID'] ) ? (int) $g['post'] === (int) $p['post_ID'] : null,
		];
	}

	public function test_post_php_de_restrito_e_tratado_pelo_nucleo_como_id_inexistente(): void {
		$r      = $this->restrito( 'pending' );
		$normal = $this->normal( 'pending' );
		$falta  = 987654321;
		$this->assertNull( get_post( $falta ) );
		wp_set_current_user( $this->curador );
		foreach ( [ 'edit', 'sem_acao', 'acao_desconhecida', 'trash', 'untrash', 'delete', 'deletepost', 'preview', 'editpost', 'incompativel' ] as $forma ) {
			$this->aplicar_forma( $forma, $falta, $normal );
			Patrocinio::bloquear_edicao_direta();
			$esperado = $this->enxergado();

			$this->aplicar_forma( $forma, $r, $normal );
			$antes = [ $_GET, $_POST ];
			Patrocinio::bloquear_edicao_direta();
			$this->assertSame( $esperado, $this->enxergado(), $forma );
			if ( isset( $antes[0]['post'] ) ) {
				$this->assertNotSame( (string) $r, (string) $_GET['post'], $forma );
				$this->assertSame( (string) $_GET['post'], (string) $_REQUEST['post'], $forma );
			}
			if ( isset( $antes[1]['post_ID'] ) ) {
				$this->assertNotSame( (string) $r, (string) $_POST['post_ID'], $forma );
				$this->assertSame( (string) $_POST['post_ID'], (string) $_REQUEST['post_ID'], $forma );
			}
		}
	}

	public function test_post_php_nao_mexe_em_evento_normal_nem_para_o_dono(): void {
		$r      = $this->restrito( 'pending' );
		$normal = $this->normal( 'pending' );
		foreach ( [ $this->curador => $normal, $this->dono => $r ] as $user => $id ) {
			wp_set_current_user( $user );
			foreach ( [ 'edit', 'trash', 'deletepost', 'incompativel' ] as $forma ) {
				$this->aplicar_forma( $forma, $id, $normal );
				$antes = [ $_GET, $_POST, $_REQUEST ];
				Patrocinio::bloquear_edicao_direta();
				$this->assertSame( $antes, [ $_GET, $_POST, $_REQUEST ], $forma );
			}
		}
		// Outros tipos de post nunca são tocados.
		$pagina = self::factory()->post->create( [ 'post_type' => 'page' ] );
		wp_set_current_user( $this->curador );
		$_GET = $_REQUEST = [ 'post' => (string) $pagina ];
		Patrocinio::bloquear_edicao_direta();
		$this->assertSame( (string) $pagina, $_GET['post'] );
	}

	public function test_gancho_nao_morre_mais_por_conta_propria(): void {
		$r = $this->restrito( 'pending' );
		wp_set_current_user( $this->curador );
		$this->aplicar_forma( 'edit', $r, 0 );
		$this->assertNull( $this->capturar_die( [ Patrocinio::class, 'bloquear_edicao_direta' ] ) );
	}

	public function test_hooks_ligados_no_plugin(): void {
		$this->assertNotFalse( has_filter( 'map_meta_cap', [ Patrocinio::class, 'mapear' ] ) );
		$this->assertNotFalse( has_action( 'pre_get_posts', [ Patrocinio::class, 'filtrar_lista_do_painel' ] ) );
		$this->assertNotFalse( has_action( 'load-post.php', [ Patrocinio::class, 'bloquear_edicao_direta' ] ) );
		$this->assertNotFalse( has_filter( 'wp_count_posts', [ Patrocinio::class, 'filtrar_contagem' ] ) );
		$this->assertNotFalse( has_filter( 'the_title', [ Patrocinio::class, 'ocultar_titulo' ] ) );
		$this->assertNotFalse( has_filter( 'pre_months_dropdown_query', [ Patrocinio::class, 'meses_sem_restritos' ] ) );
		$this->assertNotFalse( has_filter( 'wp_setup_nav_menu_item', [ Patrocinio::class, 'ocultar_item_de_menu' ] ) );
	}
}
