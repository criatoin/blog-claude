<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Admin\EventoMetabox;
use MaisBlog\Agenda\EventoDados;
use MaisBlog\Agenda\Locais;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Patrocinio;
use MaisBlog\Agenda\Recorrencia;

class TestPatrocinio extends AgendaTestCase {


	/** @var string|null */
	private $pagenow_original = null;

	private int $curador;
	private int $dono;

	public function set_up(): void {
		parent::set_up();
		$this->pagenow_original = $GLOBALS['pagenow'] ?? null;
		$this->curador = self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
		$this->dono    = self::factory()->user->create( [ 'role' => 'administrator' ] );
		( new \WP_User( $this->dono ) )->add_cap( 'agenda_patrocinio' );
	}

	public function tear_down(): void {
		get_role( 'editor' )->remove_cap( 'agenda_patrocinio' );
		remove_all_filters( 'wp_redirect' );
		if ( null === $this->pagenow_original ) {
			unset( $GLOBALS['pagenow'] );
		} else {
			$GLOBALS['pagenow'] = $this->pagenow_original;
		}
		wp_set_current_user( 0 );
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
		$GLOBALS['pagenow'] = 'nav-menus.php';
		ob_start();
		_wp_ajax_menu_quick_search( $pedido );
		$saida = (string) ob_get_clean();
		$this->assertStringContainsString( 'Festival Aberto', $saida );
		$this->assertStringNotContainsString( 'Festival Segredo', $saida );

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

	private function aplicar_forma( string $forma, int $id, int $outro, bool $nonce_ok = true ): void {
		$_GET = $_POST = $_REQUEST = [];
		$nonce = static fn( string $acao ) => $nonce_ok ? wp_create_nonce( $acao . $id ) : 'nonce-invalido';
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
				$_POST = [ 'post_ID' => (string) $id, 'action' => 'deletepost', '_wpnonce' => $nonce( 'delete-post_' ) ];
				break;
			case 'preview':
				$_GET = [ 'post' => (string) $id, 'action' => 'preview', 'wp-preview' => 'dopreview', '_wpnonce' => $nonce( 'update-post_' ) ];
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
	private function enxergado( string $forma = '' ): array {
		$prefixos = [ 'trash' => 'trash-post_', 'untrash' => 'untrash-post_', 'delete' => 'delete-post_', 'deletepost' => 'delete-post_', 'preview' => 'update-post_', 'editpost' => 'update-post_' ];
		$id_visto = (int) ( $_GET['post'] ?? $_POST['post_ID'] ?? 0 );
		$visto    = static function ( array $v ) use ( $prefixos, $forma, $id_visto ): array {
			foreach ( $v as $k => $valor ) {
				if ( in_array( $k, [ 'post', 'post_ID' ], true ) ) {
					$v[ $k ] = get_post( (int) $valor ) ? 'EXISTE' : 'NAO_EXISTE';
				} elseif ( '_wpnonce' === $k ) {
					// O que o núcleo concluirá do nonce para o ID que ele enxerga: não mascara.
					$v[ $k ] = isset( $prefixos[ $forma ] ) && wp_verify_nonce( (string) $valor, $prefixos[ $forma ] . $id_visto ) ? 'nonce-valido-para-o-id' : 'nonce-invalido-para-o-id';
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
		foreach ( [ true, false ] as $nonce_ok ) {
			foreach ( [ 'edit', 'sem_acao', 'acao_desconhecida', 'trash', 'untrash', 'delete', 'deletepost', 'preview', 'editpost', 'incompativel' ] as $forma ) {
				$rotulo = $forma . ( $nonce_ok ? ' (nonce valido)' : ' (nonce invalido)' );
				$this->aplicar_forma( $forma, $falta, $normal, $nonce_ok );
				Patrocinio::bloquear_edicao_direta();
				$esperado = $this->enxergado( $forma );

				$this->aplicar_forma( $forma, $r, $normal, $nonce_ok );
				$antes = [ $_GET, $_POST ];
				Patrocinio::bloquear_edicao_direta();
				$this->assertSame( $esperado, $this->enxergado( $forma ), $rotulo );
				if ( isset( $antes[0]['post'] ) ) {
					$this->assertNotSame( (string) $r, (string) $_GET['post'], $rotulo );
					$this->assertSame( (string) $_GET['post'], (string) $_REQUEST['post'], $rotulo );
				}
				if ( isset( $antes[1]['post_ID'] ) ) {
					$this->assertNotSame( (string) $r, (string) $_POST['post_ID'], $rotulo );
					$this->assertSame( (string) $_POST['post_ID'], (string) $_REQUEST['post_ID'], $rotulo );
				}
			}
		}
		// Sanidade do próprio teste: com nonce válido o núcleo veria nonce válido nas ações que o exigem.
		$this->aplicar_forma( 'trash', $r, $normal );
		Patrocinio::bloquear_edicao_direta();
		$this->assertSame( 'nonce-valido-para-o-id', $this->enxergado( 'trash' )['get']['_wpnonce'] );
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

	/* ------------------------------------------------------------------ */
	/* Rodada de correção 2                                                */
	/* ------------------------------------------------------------------ */

	/** Cria um item de menu e devolve o ID do post nav_menu_item (o que o núcleo passa a wp_setup_nav_menu_item). */
	private function item_de_menu( string $tipo, string $objeto, int $objeto_id, string $titulo = 'Item' ): int {
		$menu = wp_create_nav_menu( 'Menu ' . wp_generate_password( 6, false ) );
		return (int) wp_update_nav_menu_item(
			$menu,
			0,
			[
				'menu-item-title'     => $titulo,
				'menu-item-type'      => $tipo,
				'menu-item-object'    => $objeto,
				'menu-item-object-id' => $objeto_id,
				'menu-item-status'    => 'publish',
			]
		);
	}

	private function montar( int $item_id ): object {
		return wp_setup_nav_menu_item( get_post( $item_id ) );
	}

	public function test_menu_publico_de_organizador_ou_assinante_mantem_item_de_evento_publicado(): void {
		$r = $this->restrito( 'publish' );
		wp_update_post( [ 'ID' => $r, 'post_title' => 'Evento Patrocinado Publico' ] );
		$item = $this->item_de_menu( 'post_type', 'agenda_evento', $r, 'Evento Patrocinado Publico' );
		foreach ( [ 'subscriber', 'agenda_organizador', 'agenda_curador' ] as $papel ) {
			wp_set_current_user( self::factory()->user->create( [ 'role' => $papel ] ) );
			set_current_screen( 'front' );
			$visto = $this->montar( $item );
			$this->assertSame( 'Evento Patrocinado Publico', $visto->title, $papel );
			$this->assertNotSame( '', $visto->url, $papel );
			// Mesmo dentro do painel, fora das telas de menu nada é mexido.
			set_current_screen( 'edit-agenda_evento' );
			$visto = $this->montar( $item );
			$this->assertSame( 'Evento Patrocinado Publico', $visto->title, $papel . ' (painel)' );
		}
	}

	public function test_item_de_taxonomia_com_id_igual_ao_de_evento_oculto_nao_e_mexido(): void {
		$r      = $this->restrito( 'pending' );
		$termo  = wp_insert_term( 'Termo Qualquer', 'category' );
		$item   = $this->item_de_menu( 'taxonomy', 'category', (int) $termo['term_id'], 'Termo Qualquer' );
		update_post_meta( $item, '_menu_item_object_id', (string) $r ); // mesmo número do ID do evento oculto
		wp_set_current_user( $this->curador );
		set_current_screen( 'nav-menus' );
		$GLOBALS['pagenow'] = 'nav-menus.php';
		try {
			$visto = $this->montar( $item );
			$this->assertSame( (string) $r, (string) $visto->object_id );
			// Igual ao que o núcleo monta sem o filtro do plugin.
			remove_filter( 'wp_setup_nav_menu_item', [ Patrocinio::class, 'tratar_item_de_menu' ] );
			$sem_filtro = $this->montar( $item );
			add_filter( 'wp_setup_nav_menu_item', [ Patrocinio::class, 'tratar_item_de_menu' ] );
			$this->assertEquals( $sem_filtro, $visto );
		} finally {
			unset( $GLOBALS['pagenow'] );
		}
	}

	public function test_item_de_evento_nao_legivel_vira_invalido_para_todo_mundo_menos_quem_le(): void {
		$r = $this->restrito( 'pending' );
		wp_update_post( [ 'ID' => $r, 'post_title' => 'Evento Oculto Menu' ] );
		$item  = $this->item_de_menu( 'post_type', 'agenda_evento', $r, '' );
		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		foreach ( [ 0, $admin, $this->curador, self::factory()->user->create( [ 'role' => 'subscriber' ] ) ] as $user ) {
			wp_set_current_user( $user );
			$visto = $this->montar( $item );
			$this->assertTrue( ! empty( $visto->_invalid ), 'usuario ' . $user );
			$this->assertStringNotContainsString( 'Evento Oculto Menu', $visto->title );
			$this->assertSame( '', $visto->url );
		}
		wp_set_current_user( $this->dono );
		$visto = $this->montar( $item );
		$this->assertEmpty( $visto->_invalid ?? false );
		$this->assertSame( 'Evento Oculto Menu', $visto->title );
	}

	/** Chama o handler ajax real do menu (wp_ajax_menu-quick-search) como $user e devolve a saída. */
	private function menu_ajax( int $user, array $post ): string {
		wp_set_current_user( $user );
		$_POST = $_REQUEST = $post + [ 'action' => 'menu-quick-search' ];
		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
		// O admin-ajax.php real liga o handler do núcleo; os testes não carregam esse arquivo.
		add_action( 'wp_ajax_menu-quick-search', 'wp_ajax_menu_quick_search', 1 ); // prioridade real do admin-ajax.php
		try {
			[ $saida ] = $this->ajax_como( static fn() => do_action( 'wp_ajax_menu-quick-search' ) );
		} finally {
			remove_action( 'wp_ajax_menu-quick-search', 'wp_ajax_menu_quick_search', 1 );
		}
		return $saida;
	}

	public function test_get_post_item_de_restrito_responde_como_id_inexistente(): void {
		$r      = $this->restrito( 'pending' );
		$falta  = 987654321;
		$admin  = self::factory()->user->create( [ 'role' => 'administrator' ] );
		foreach ( [ 'json', 'markup' ] as $formato ) {
			$base = [ 'type' => 'get-post-item', 'object_type' => 'agenda_evento', 'response-format' => $formato ];
			$a    = $this->menu_ajax( $admin, $base + [ 'ID' => $r ] );
			$b    = $this->menu_ajax( $admin, $base + [ 'ID' => $falta ] );
			// Só o ID pedido muda entre as duas respostas; troca por palavra inteira.
			$norm = static fn( string $texto, int $id ) => (string) preg_replace( '/(?<!\d)' . $id . '(?!\d)/', '#', $texto );
			$this->assertSame( $norm( $b, $falta ), $norm( $a, $r ), $formato );
			$this->assertStringNotContainsString( 'agenda_evento', 'json' === $formato ? $a : '' );
		}
		// O dono continua vendo o item de verdade.
		$a = $this->menu_ajax( $this->dono, [ 'type' => 'get-post-item', 'object_type' => 'agenda_evento', 'response-format' => 'json', 'ID' => $r ] );
		$this->assertStringContainsString( 'agenda_evento', $a );
		// Sem a cap do menu, a resposta é a do núcleo (-1), igual para qualquer ID.
		$sem = $this->menu_ajax( $this->curador, [ 'type' => 'get-post-item', 'object_type' => 'agenda_evento', 'response-format' => 'json', 'ID' => $r ] );
		$this->assertSame( $this->menu_ajax( $this->curador, [ 'type' => 'get-post-item', 'object_type' => 'agenda_evento', 'response-format' => 'json', 'ID' => $falta ] ), $sem );
	}

	public function test_reativar_com_versao_antiga_reindexa_e_cura_a_lista(): void {
		$aberto = $this->normal( 'pending', 'Festival Aberto' );
		$preso  = $this->restrito( 'pending' );
		global $wpdb;
		// Estado real de quem veio da 0.1.0: derivada vazia (o false antigo) ou ausente.
		$wpdb->update( $wpdb->postmeta, [ 'meta_value' => '' ], [ 'post_id' => $aberto, 'meta_key' => '_agenda_restrito' ] );
		wp_cache_flush();
		delete_post_meta( $preso, '_agenda_restrito' );
		update_option( 'agenda_maisblog_versao', '0.1.0' );
		wp_set_current_user( $this->curador );
		$this->assertNotContains( $aberto, $this->principal( [] ) );

		\MaisBlog\Agenda\Instalador::ativar_com_tipos();

		$this->assertSame( AGENDA_MAISBLOG_VERSAO, get_option( 'agenda_maisblog_versao' ) );
		wp_set_current_user( $this->curador );
		$ids = $this->principal( [] );
		$this->assertContains( $aberto, $ids );
		$this->assertNotContains( $preso, $ids );
	}

	public function test_apagar_a_meta_por_chave_reindexa(): void {
		$id = $this->restrito( 'pending' );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ) );
		delete_post_meta_by_key( '_agenda_pediu_patrocinio' );
		$this->assertSame( '0', get_post_meta( $id, '_agenda_restrito', true ) );
		// Outra chave não reindexa.
		update_post_meta( $id, '_agenda_pediu_patrocinio', true );
		delete_post_meta( $id, '_agenda_restrito' );
		update_post_meta( $id, '_agenda_preco', 'x' );
		delete_post_meta_by_key( '_agenda_preco' );
		$this->assertSame( [], get_post_meta( $id, '_agenda_restrito', false ) );
	}

	/* ------------------------------------------------------------------ */
	/* Rodada de correção 3                                                */
	/* ------------------------------------------------------------------ */

	/** Cria o item de menu de um evento com todos os campos de rótulo preenchidos pelo "dono". */
	private function item_completo( int $evento_id ): array {
		$menu = wp_create_nav_menu( 'Menu ' . wp_generate_password( 6, false ) );
		$item = (int) wp_update_nav_menu_item(
			$menu,
			0,
			[
				'menu-item-title'       => 'Rotulo do Dono',
				'menu-item-attr-title'  => 'Dica do Dono',
				'menu-item-description' => 'Descricao do Dono',
				'menu-item-classes'     => 'classe-a classe-b',
				'menu-item-xfn'         => 'nofollow',
				'menu-item-target'      => '_blank',
				'menu-item-type'        => 'post_type',
				'menu-item-object'      => 'agenda_evento',
				'menu-item-object-id'   => $evento_id,
				'menu-item-status'      => 'publish',
			]
		);
		return [ $menu, $item ];
	}

	private function guardado( int $item ): array {
		clean_post_cache( $item );
		wp_cache_flush();
		$p = get_post( $item );
		return [
			'titulo'    => $p->post_title,
			'excerpt'   => $p->post_excerpt,
			'conteudo'  => $p->post_content,
			'classes'   => get_post_meta( $item, '_menu_item_classes', true ),
			'xfn'       => get_post_meta( $item, '_menu_item_xfn', true ),
			'target'    => get_post_meta( $item, '_menu_item_target', true ),
			'url'       => get_post_meta( $item, '_menu_item_url', true ),
			'objeto'    => get_post_meta( $item, '_menu_item_object_id', true ),
		];
	}

	/** Os valores que o formulário de nav-menus.php posta de volta depois do plugin ter blanqueado a tela. */
	private function postado_em_branco( int $evento_id ): array {
		return [
			'menu-item-title'       => '',
			'menu-item-attr-title'  => '',
			'menu-item-description' => '',
			'menu-item-classes'     => '',
			'menu-item-xfn'         => '',
			'menu-item-target'      => '',
			'menu-item-url'         => '',
			'menu-item-type'        => 'post_type',
			'menu-item-object'      => 'agenda_evento',
			'menu-item-object-id'   => $evento_id,
			'menu-item-status'      => 'publish',
		];
	}

	public function test_salvar_menu_por_nao_dono_nao_apaga_os_campos_do_item_restrito(): void {
		$r = $this->restrito( 'pending' );
		wp_set_current_user( $this->dono );
		[ $menu, $item ] = $this->item_completo( $r );
		$antes = $this->guardado( $item );
		$this->assertSame( 'Rotulo do Dono', $antes['titulo'] );
		$this->assertSame( 'Descricao do Dono', $antes['conteudo'] );
		$this->assertSame( 'Dica do Dono', $antes['excerpt'] );
		$this->assertSame( [ 'classe-a', 'classe-b' ], $antes['classes'] );

		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin );
		$this->assertNotFalse( user_can( $admin, 'edit_theme_options' ) );
		$resultado = wp_update_nav_menu_item( $menu, $item, $this->postado_em_branco( $r ) );
		$this->assertSame( $item, $resultado );
		$this->assertSame( $antes, $this->guardado( $item ) );

		// O dono continua podendo alterar.
		wp_set_current_user( $this->dono );
		wp_update_nav_menu_item( $menu, $item, [ 'menu-item-title' => 'Novo Rotulo', 'menu-item-classes' => 'nova' ] + $this->postado_em_branco( $r ) );
		$depois = $this->guardado( $item );
		$this->assertSame( 'Novo Rotulo', $depois['titulo'] );
		$this->assertSame( [ 'nova' ], $depois['classes'] );
	}

	public function test_salvar_menu_de_item_de_evento_livre_por_nao_dono_segue_normal(): void {
		$n = $this->normal( 'publish' );
		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin );
		[ $menu, $item ] = $this->item_completo( $n );
		wp_update_nav_menu_item( $menu, $item, [ 'menu-item-title' => 'Outro', 'menu-item-classes' => 'z' ] + $this->postado_em_branco( $n ) );
		$g = $this->guardado( $item );
		$this->assertSame( 'Outro', $g['titulo'] );
		$this->assertSame( [ 'z' ], $g['classes'] );
	}

	public function test_get_post_item_com_object_type_de_taxonomia_nao_e_interceptado(): void {
		global $wpdb;
		// ID livre nas DUAS tabelas (posts e terms): o teste passa sozinho ou na suíte inteira.
		$livre  = 1000 + max( (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ), (int) $wpdb->get_var( "SELECT MAX(term_id) FROM {$wpdb->terms}" ) );
		$r      = (int) wp_insert_post( [ 'import_id' => $livre, 'post_type' => 'agenda_evento', 'post_status' => 'pending', 'post_title' => 'Festival Patrocinado' ] );
		$this->assertSame( $livre, $r );
		update_post_meta( $r, '_agenda_pediu_patrocinio', true );
		$admin  = self::factory()->user->create( [ 'role' => 'administrator' ] );
		// Termo REAL com o mesmo número do ID do evento restrito (a colisão do achado).
		$wpdb->insert( $wpdb->terms, [ 'term_id' => $r, 'name' => 'Termo Colisao', 'slug' => 'termo-colisao-' . $r ] );
		$wpdb->insert( $wpdb->term_taxonomy, [ 'term_id' => $r, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0 ] );
		clean_term_cache( $r, 'category' );
		$this->assertSame( 'Termo Colisao', get_term( $r, 'category' )->name );
		$pedido = [ 'type' => 'get-post-item', 'object_type' => 'category', 'response-format' => 'json', 'ID' => $r ];
		$com    = $this->menu_ajax( $admin, $pedido );
		remove_action( 'wp_ajax_menu-quick-search', [ Patrocinio::class, 'menu_item_de_restrito' ], 1 );
		$sem = $this->menu_ajax( $admin, $pedido );
		add_action( 'wp_ajax_menu-quick-search', [ Patrocinio::class, 'menu_item_de_restrito' ], 1 );
		$this->assertSame( $sem, $com, 'taxonomia com ID igual ao do evento: caminho do núcleo intacto' );
		$this->assertStringContainsString( 'Termo Colisao', $com, 'o termo real continua sendo respondido' );
	}

	public function test_get_post_item_com_outro_tipo_de_post_e_restrito_responde_como_inexistente(): void {
		$r     = $this->restrito( 'pending' );
		$falta = 987654321;
		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$base  = [ 'type' => 'get-post-item', 'object_type' => 'page', 'response-format' => 'json' ];
		$a     = json_decode( $this->menu_ajax( $admin, $base + [ 'ID' => $r ] ), true );
		$b     = json_decode( $this->menu_ajax( $admin, $base + [ 'ID' => $falta ] ), true );
		unset( $a['ID'], $b['ID'] );
		$this->assertSame( $b, $a );
		$this->assertFalse( $a['post_type'] );
	}

	public function test_reindexar_processa_em_lotes_ate_o_fim(): void {
		$ids = [];
		for ( $i = 0; $i < 8; $i++ ) {
			$ids[] = 0 === $i % 2 ? $this->restrito( 'pending' ) : $this->normal( 'pending' );
		}
		foreach ( $ids as $id ) {
			delete_post_meta( $id, '_agenda_restrito' );
		}
		$lotes = [];
		$f     = static function () {
			return 3;
		};
		add_filter( 'agenda_maisblog_reindexar_lote', $f );
		add_filter(
			'query',
			static function ( $sql ) use ( &$lotes ) {
				if ( str_contains( $sql, "post_type = 'agenda_evento'" ) && str_contains( $sql, 'LIMIT' ) ) {
					$lotes[] = $sql;
				}
				return $sql;
			}
		);
		$this->assertGreaterThanOrEqual( 8, Patrocinio::reindexar() );
		remove_filter( 'agenda_maisblog_reindexar_lote', $f );
		$this->assertGreaterThanOrEqual( 3, count( $lotes ), 'mais de uma rodada de consulta' );
		foreach ( $ids as $i => $id ) {
			$this->assertSame( 0 === $i % 2 ? '1' : '0', get_post_meta( $id, '_agenda_restrito', true ), 'evento ' . $i );
		}
	}

	public function test_ativar_so_grava_a_versao_depois_de_reindexar(): void {
		update_option( 'agenda_maisblog_versao', '0.1.0' );
		$visto = null;
		add_filter(
			'agenda_maisblog_reindexar_lote',
			static function ( $n ) use ( &$visto ) {
				$visto = get_option( 'agenda_maisblog_versao' );
				return $n;
			}
		);
		$this->normal( 'pending' );
		\MaisBlog\Agenda\Instalador::ativar();
		$this->assertSame( '0.1.0', $visto, 'a versão ainda era a antiga durante a reindexação' );
		$this->assertSame( AGENDA_MAISBLOG_VERSAO, get_option( 'agenda_maisblog_versao' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Rodada de correção 4                                                */
	/* ------------------------------------------------------------------ */

	public function test_adicionar_item_de_menu_com_titulo_proprio_e_igual_ao_de_objeto_inexistente(): void {
		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
		$r     = $this->restrito( 'pending' );
		wp_update_post( [ 'ID' => $r, 'post_title' => 'Titulo Real Oculto' ] );
		$falta = 987654321;
		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$menu  = wp_create_nav_menu( 'Menu T ' . wp_generate_password( 4, false ) );
		foreach ( [ 'sonda-escolhida', '' ] as $titulo ) {
			wp_set_current_user( $admin );
			$_POST = $_REQUEST = [
				'action'                     => 'add-menu-item',
				'menu'                       => $menu,
				'menu-settings-column-nonce' => wp_create_nonce( 'add-menu_item' ),
				'menu-item'                  => [ -1 => [ 'menu-item-type' => 'post_type', 'menu-item-object' => 'agenda_evento', 'menu-item-object-id' => $r, 'menu-item-title' => $titulo ] ],
			];
			[ $saida ] = $this->ajax_como( 'wp_ajax_add_menu_item' );
			$itens     = get_posts( [ 'post_type' => 'nav_menu_item', 'post_status' => 'any', 'numberposts' => 1, 'orderby' => 'ID', 'order' => 'DESC' ] );
			$id_f      = (int) wp_update_nav_menu_item( 0, 0, [ 'menu-item-type' => 'post_type', 'menu-item-object' => 'agenda_evento', 'menu-item-object-id' => $falta, 'menu-item-title' => $titulo ] );
			$item_r    = $this->montar( (int) $itens[0]->ID );
			$item_f    = $this->montar( $id_f );
			$esperado_r = '' === $titulo ? sprintf( '#%d (no title)', $r ) : $titulo;
			$esperado_f = '' === $titulo ? sprintf( '#%d (no title)', $falta ) : $titulo;
			$this->assertSame( $esperado_f, $item_f->title, 'inexistente ' . $titulo );
			$this->assertSame( $esperado_r, $item_r->title, 'restrito ' . $titulo );
			$this->assertTrue( ! empty( $item_r->_invalid ) && ! empty( $item_f->_invalid ) );
			$this->assertSame( $item_f->type_label, $item_r->type_label );
			$this->assertSame( $item_f->url, $item_r->url );
			$this->assertSame( $item_f->attr_title, $item_r->attr_title );
			$this->assertSame( $item_f->description, $item_r->description );
			$this->assertStringNotContainsString( 'Titulo Real Oculto', $saida );
			$this->assertStringNotContainsString( 'Pending', $saida );
		}
	}

	/** Menu com um item de evento (título do item vazio) e o HTML que o site público renderiza para $user. */
	private function menu_renderizado( int $evento_id, int $user ): array {
		$menu = wp_create_nav_menu( 'Menu Pub ' . wp_generate_password( 4, false ) );
		wp_update_nav_menu_item(
			$menu,
			0,
			[
				'menu-item-title'     => '',
				'menu-item-type'      => 'post_type',
				'menu-item-object'    => 'agenda_evento',
				'menu-item-object-id' => $evento_id,
				'menu-item-status'    => 'publish',
			]
		);
		wp_set_current_user( $user );
		set_current_screen( 'front' );
		$itens = (array) wp_get_nav_menu_items( $menu );
		$html  = (string) wp_nav_menu( [ 'menu' => $menu, 'echo' => false, 'container' => false ] );
		return [ $itens, $html ];
	}

	public function test_site_publico_nao_mostra_item_de_evento_nao_publicado(): void {
		$r = $this->restrito( 'pending' );
		wp_update_post( [ 'ID' => $r, 'post_title' => 'Pendente Restrito Segredo' ] );
		$d = $this->normal( 'draft', 'Rascunho Comum Segredo' );
		$p = $this->restrito( 'publish' );
		wp_update_post( [ 'ID' => $p, 'post_title' => 'Publicado Patrocinado Visivel' ] );
		$this->assertTrue( user_can( $this->curador, 'read_post', $d ) );

		// (a) visitante: pendente restrito some, título nunca aparece
		[ $itens, $html ] = $this->menu_renderizado( $r, 0 );
		$this->assertCount( 0, $itens );
		$this->assertStringNotContainsString( 'Pendente Restrito Segredo', $html );
		// (b) visitante: rascunho não restrito também
		[ $itens, $html ] = $this->menu_renderizado( $d, 0 );
		$this->assertCount( 0, $itens );
		$this->assertStringNotContainsString( 'Rascunho Comum Segredo', $html );
		// (c) publicado restrito continua aparecendo para o visitante (spec 9)
		[ $itens, $html ] = $this->menu_renderizado( $p, 0 );
		$this->assertCount( 1, $itens );
		$this->assertStringContainsString( 'Publicado Patrocinado Visivel', $html );
		// curador não dono: restrito pendente some; rascunho não restrito aparece (ele pode ler)
		[ $itens, $html ] = $this->menu_renderizado( $r, $this->curador );
		$this->assertCount( 0, $itens );
		$this->assertStringNotContainsString( 'Pendente Restrito Segredo', $html );
		[ $itens, $html ] = $this->menu_renderizado( $d, $this->curador );
		$this->assertCount( 1, $itens );
		$this->assertStringContainsString( 'Rascunho Comum Segredo', $html );
		// (e) dono vê o título real
		[ $itens, $html ] = $this->menu_renderizado( $r, $this->dono );
		$this->assertCount( 1, $itens );
		$this->assertStringContainsString( 'Pendente Restrito Segredo', $html );
	}

	public function test_rest_de_itens_de_menu_nao_expoe_evento_oculto(): void {
		$r = $this->restrito( 'pending' );
		wp_update_post( [ 'ID' => $r, 'post_title' => 'Titulo REST Segredo' ] );
		wp_set_current_user( $this->dono );
		[ $menu, $item ] = $this->item_completo( $r );
		wp_update_post( [ 'ID' => $item, 'post_title' => '' ] );
		$buscar = function ( int $user ) use ( $menu ): string {
			wp_set_current_user( $user );
			$req = new \WP_REST_Request( 'GET', '/wp/v2/menu-items' );
			$req->set_param( 'menus', $menu );
			$req->set_param( 'context', 'edit' );
			$resp = rest_do_request( $req );
			return (string) wp_json_encode( $resp->get_data() );
		};
		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$json  = $buscar( $admin );
		$this->assertStringNotContainsString( 'Titulo REST Segredo', $json );
		$dados = json_decode( $json, true );
		$this->assertNotEmpty( $dados, 'o endpoint respondeu com itens' );
		$this->assertTrue( (bool) $dados[0]['invalid'] );
		$this->assertSame( '', $dados[0]['url'] );
		// (e) dono: item válido, com link
		$dados = json_decode( $buscar( $this->dono ), true );
		$this->assertFalse( (bool) $dados[0]['invalid'] );
	}

	public function test_agenda_evento_nao_aparece_nos_menus_do_painel(): void {
		$this->assertFalse( get_post_type_object( 'agenda_evento' )->show_in_nav_menus );
	}

	public function test_protecoes_do_menu_nao_valem_sem_usuario_atual(): void {
		$r = $this->restrito( 'pending' );
		wp_set_current_user( $this->dono );
		[ $menu, $item ] = $this->item_completo( $r );
		wp_set_current_user( 0 ); // WP-CLI sem --user, cron, importadores
		wp_update_nav_menu_item( $menu, $item, [ 'menu-item-title' => 'Via CLI', 'menu-item-classes' => 'cli' ] + $this->postado_em_branco( $r ) );
		$g = $this->guardado( $item );
		$this->assertSame( 'Via CLI', $g['titulo'] );
		$this->assertSame( [ 'cli' ], $g['classes'] );
	}

	public function test_nao_dono_nao_reaponta_item_protegido_para_outro_alvo(): void {
		$r = $this->restrito( 'pending' );
		$n = $this->normal( 'publish' );
		wp_set_current_user( $this->dono );
		[ $menu, $item ] = $this->item_completo( $r );
		$antes = $this->guardado( $item );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		wp_update_nav_menu_item( $menu, $item, [ 'menu-item-title' => 'Reapontado' ] + $this->postado_em_branco( $n ) );
		$depois = $this->guardado( $item );
		$this->assertSame( $antes, $depois );
		$this->assertSame( 'agenda_evento', get_post_meta( $item, '_menu_item_object', true ) );
		$this->assertSame( (string) $r, (string) get_post_meta( $item, '_menu_item_object_id', true ) );
		$this->assertSame( 'post_type', get_post_meta( $item, '_menu_item_type', true ) );
		// O dono pode reapontar.
		wp_set_current_user( $this->dono );
		wp_update_nav_menu_item( $menu, $item, $this->postado_em_branco( $n ) );
		$this->assertSame( (string) $n, (string) get_post_meta( $item, '_menu_item_object_id', true ) );
	}

	public function test_item_com_objeto_de_outro_tipo_apontando_para_evento_oculto_nao_vaza(): void {
		$r = $this->restrito( 'pending' );
		wp_update_post( [ 'ID' => $r, 'post_title' => 'Titulo Mascarado Segredo' ] );
		$menu = wp_create_nav_menu( 'Menu Mascara ' . wp_generate_password( 4, false ) );
		wp_update_nav_menu_item(
			$menu,
			0,
			[
				'menu-item-title'     => '',
				'menu-item-type'      => 'post_type',
				'menu-item-object'    => 'page', // rótulo de tipo errado: o núcleo não confere
				'menu-item-object-id' => $r,
				'menu-item-status'    => 'publish',
			]
		);
		foreach ( [ 0, $this->curador ] as $user ) {
			wp_set_current_user( $user );
			set_current_screen( 'front' );
			$this->assertCount( 0, (array) wp_get_nav_menu_items( $menu ), 'usuario ' . $user );
			$html = (string) wp_nav_menu( [ 'menu' => $menu, 'echo' => false, 'container' => false ] );
			$this->assertStringNotContainsString( 'Titulo Mascarado Segredo', $html, 'usuario ' . $user );
		}
		wp_set_current_user( $this->dono );
		$itens = (array) wp_get_nav_menu_items( $menu );
		$this->assertCount( 1, $itens );
		$this->assertStringContainsString( 'Titulo Mascarado Segredo', (string) wp_nav_menu( [ 'menu' => $menu, 'echo' => false, 'container' => false ] ) );
	}

	public function test_titulo_de_evento_oculto_some_em_qualquer_contexto_para_usuario_logado(): void {
		$r = $this->restrito( 'pending' );
		wp_update_post( [ 'ID' => $r, 'post_title' => 'Titulo Customizer Segredo' ] );
		$p = $this->restrito( 'publish' );
		wp_update_post( [ 'ID' => $p, 'post_title' => 'Titulo Publicado Visivel' ] );
		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		set_current_screen( 'front' );
		$this->assertFalse( is_admin() );
		wp_set_current_user( $admin );
		$this->assertSame( '', apply_filters( 'the_title', 'Titulo Customizer Segredo', $r ) );
		$this->assertSame( 'Titulo Publicado Visivel', apply_filters( 'the_title', 'Titulo Publicado Visivel', $p ) );
		wp_set_current_user( 0 );
		$this->assertSame( 'Titulo Customizer Segredo', apply_filters( 'the_title', 'Titulo Customizer Segredo', $r ) );
		wp_set_current_user( $this->dono );
		$this->assertSame( 'Titulo Customizer Segredo', apply_filters( 'the_title', 'Titulo Customizer Segredo', $r ) );
		// Curador num evento livre (pode ler): intacto.
		$n = $this->normal( 'pending', 'Titulo Livre Pendente' );
		wp_set_current_user( $this->curador );
		$this->assertSame( 'Titulo Livre Pendente', apply_filters( 'the_title', 'Titulo Livre Pendente', $n ) );
	}

	public function test_hooks_ligados_no_plugin(): void {
		$this->assertNotFalse( has_filter( 'map_meta_cap', [ Patrocinio::class, 'mapear' ] ) );
		$this->assertNotFalse( has_action( 'pre_get_posts', [ Patrocinio::class, 'filtrar_lista_do_painel' ] ) );
		$this->assertNotFalse( has_action( 'load-post.php', [ Patrocinio::class, 'bloquear_edicao_direta' ] ) );
		$this->assertNotFalse( has_filter( 'wp_count_posts', [ Patrocinio::class, 'filtrar_contagem' ] ) );
		$this->assertNotFalse( has_filter( 'the_title', [ Patrocinio::class, 'ocultar_titulo' ] ) );
		$this->assertNotFalse( has_filter( 'pre_months_dropdown_query', [ Patrocinio::class, 'meses_sem_restritos' ] ) );
		$this->assertNotFalse( has_filter( 'wp_setup_nav_menu_item', [ Patrocinio::class, 'tratar_item_de_menu' ] ) );
	}

	/* ------------------------------------------------------------------ */
	/* Task 7: autor vê o título; B3 (pago de organizador é só do dono)    */
	/* ------------------------------------------------------------------ */

	private function de_organizador( bool $gratuito, string $status = 'pending', ?int $autor = null ): int {
		$autor = $autor ?? self::factory()->user->create( [ 'role' => 'agenda_organizador' ] );
		$id    = wp_insert_post(
			[
				'post_type'   => 'agenda_evento',
				'post_status' => $status,
				'post_title'  => 'Show do Organizador',
				'post_author' => $autor,
				'meta_input'  => [ '_agenda_origem' => 'organizador', '_agenda_gratuito' => $gratuito ],
			]
		);
		return (int) $id;
	}

	public function test_autor_ve_o_titulo_do_proprio_restrito_pendente(): void {
		$autor = self::factory()->user->create( [ 'role' => 'agenda_organizador' ] );
		$id    = wp_insert_post( [ 'post_type' => 'agenda_evento', 'post_status' => 'pending', 'post_title' => 'Meu Patrocinado', 'post_author' => $autor ] );
		update_post_meta( $id, '_agenda_pediu_patrocinio', true );
		wp_set_current_user( $autor );
		$this->assertSame( 'Meu Patrocinado', get_the_title( $id ) );
		wp_set_current_user( $this->curador );
		$this->assertSame( '', get_the_title( $id ), 'outro curador continua vendo vazio' );
		$outro = self::factory()->user->create( [ 'role' => 'agenda_organizador' ] );
		wp_set_current_user( $outro );
		$this->assertSame( '', get_the_title( $id ), 'outro organizador também' );
	}

	public function test_pago_de_organizador_e_restrito_sem_pedido_de_patrocinio(): void {
		$id = $this->de_organizador( false );
		$this->assertTrue( Patrocinio::restrito( $id ) );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ) );
		$this->assertFalse( Patrocinio::pode_ver( $this->curador, $id ) );
		$this->assertTrue( Patrocinio::pode_ver( $this->dono, $id ) );
		wp_set_current_user( $this->curador );
		$this->assertFalse( current_user_can( 'edit_post', $id ) );
		$this->assertNotContains( $id, $this->principal( [] ) );
		wp_set_current_user( $this->dono );
		$this->assertContains( $id, $this->principal( [] ) );
	}

	public function test_gratuito_de_organizador_nao_e_restrito(): void {
		$id = $this->de_organizador( true );
		$this->assertFalse( Patrocinio::restrito( $id ) );
		$this->assertSame( '0', get_post_meta( $id, '_agenda_restrito', true ) );
		wp_set_current_user( $this->curador );
		$this->assertContains( $id, $this->principal( [] ) );
	}

	public function test_pago_cadastrado_por_curador_nao_muda(): void {
		$id = Fabrica::evento( [ 'titulo' => 'Pago do Curador', 'gratuito' => false ] );
		$this->assertFalse( Patrocinio::restrito( $id ), 'sem origem organizador a regra antiga vale' );
		update_post_meta( $id, '_agenda_origem', 'curador' );
		$this->assertFalse( Patrocinio::restrito( $id ) );
		$this->assertSame( '0', get_post_meta( $id, '_agenda_restrito', true ) );
	}

	public function test_mudar_gratuito_recalcula_restrito(): void {
		$id = $this->de_organizador( false );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ) );
		update_post_meta( $id, '_agenda_gratuito', true );
		$this->assertSame( '0', get_post_meta( $id, '_agenda_restrito', true ), 'pago -> gratuito' );
		update_post_meta( $id, '_agenda_gratuito', false );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ), 'gratuito -> pago' );
		delete_post_meta( $id, '_agenda_gratuito' );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ), 'sem a meta conta como pago' );
		add_post_meta( $id, '_agenda_gratuito', true );
		$this->assertSame( '0', get_post_meta( $id, '_agenda_restrito', true ), 'added_post_meta' );
	}

	public function test_mudar_a_origem_recalcula_restrito(): void {
		$id = Fabrica::evento( [ 'gratuito' => false ] );
		$this->assertSame( '0', get_post_meta( $id, '_agenda_restrito', true ) );
		update_post_meta( $id, '_agenda_origem', 'organizador' );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ) );
		delete_post_meta( $id, '_agenda_origem' );
		$this->assertSame( '0', get_post_meta( $id, '_agenda_restrito', true ) );
	}

	public function test_apagar_gratuito_ou_origem_por_chave_reindexa(): void {
		$id = $this->de_organizador( true );
		$this->assertSame( '0', get_post_meta( $id, '_agenda_restrito', true ) );
		delete_post_meta_by_key( '_agenda_gratuito' );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ) );
		delete_post_meta_by_key( '_agenda_origem' );
		$this->assertSame( '0', get_post_meta( $id, '_agenda_restrito', true ) );
	}

	public function test_reindexar_cobre_a_regra_b3(): void {
		global $wpdb;
		$id = $this->de_organizador( false );
		$wpdb->delete( $wpdb->postmeta, [ 'post_id' => $id, 'meta_key' => '_agenda_restrito' ] );
		wp_cache_flush();
		Patrocinio::reindexar();
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ) );
	}
}
