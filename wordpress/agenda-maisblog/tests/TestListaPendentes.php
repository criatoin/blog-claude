<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Admin\Avisos;
use MaisBlog\Agenda\Admin\EventoMetabox;
use MaisBlog\Agenda\Admin\ListaPendentes;
use MaisBlog\Agenda\Admin\RejeitarVista;
use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\EventoDados;
use MaisBlog\Agenda\Log;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Recorrencia;

class TestListaPendentes extends AgendaTestCase {

	private int $curador;
	private int $dono;
	private int $org;
	private ?string $destino = null;

	public function set_up(): void {
		parent::set_up();
		$this->capturar_emails();
		$this->curador = self::factory()->user->create( [ 'role' => 'agenda_curador', 'display_name' => 'Curadora Ana' ] );
		$this->dono    = self::factory()->user->create( [ 'role' => 'administrator', 'display_name' => 'Dono Danillo' ] );
		( new \WP_User( $this->dono ) )->add_cap( 'agenda_patrocinio' );
		$this->org     = Fabrica::organizador( [ 'first_name' => 'Maria <i>Produtora</i>' ] );
		$this->destino = null;
		add_filter(
			'wp_redirect',
			function ( $destino ) {
				$this->destino = (string) $destino;
				throw new SaiuException( 'redirect' );
			}
		);
	}

	public function tear_down(): void {
		remove_all_filters( 'wp_redirect' );
		unset( $GLOBALS['submenu']['edit.php?post_type=agenda_evento'] );
		parent::tear_down();
	}

	private function pendente( array $o = [] ): int {
		$local = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'pending', 'post_title' => 'Casa Nova', 'post_author' => $this->org ] );
		wp_set_object_terms( $local, [ 'americana' ], 'agenda_cidade' );
		$id = wp_insert_post(
			[
				'post_type'   => 'agenda_evento',
				'post_status' => 'pending',
				'post_author' => $this->org,
				'post_title'  => $o['titulo'] ?? 'Show da Praça',
				'meta_input'  => [
					'_agenda_origem'           => $o['origem'] ?? 'organizador',
					'_agenda_gratuito'         => true,
					'_agenda_pediu_patrocinio' => $o['pediu'] ?? false,
				] + ( isset( $o['enviado_em'] ) ? [ '_agenda_enviado_em' => $o['enviado_em'] ] : [] ),
			]
		);
		$regra  = [ 'tipo' => 'unico', 'data' => wp_date( 'Y-m-d', time() + 10 * DAY_IN_SECONDS ), 'hora_inicio' => '20:00', 'hora_fim' => '22:00' ];
		$campos = EventoDados::normalizar( [ 'cidade' => 'americana', 'local_id' => $local, 'gratuito' => true, 'regra' => $regra ] );
		EventoDados::gravar( $id, $campos );
		Ocorrencias::sincronizar( $id, Recorrencia::gerar( $campos['regra'], wp_timezone() ) );
		Fabrica::capa( $id, $this->org );
		if ( isset( $o['status'] ) && 'pending' !== $o['status'] ) {
			$this->forcar_status( $id, $o['status'] );
		}
		return $id;
	}

	/** Muda o status passando pela guarda (só a aprovação publica evento da comunidade). */
	private function forcar_status( int $id, string $status ): void {
		\MaisBlog\Agenda\Guarda::publicando_validado( static fn() => wp_update_post( [ 'ID' => $id, 'post_status' => $status ] ) );
	}

	private function acoes( int $user, int $id ): array {
		wp_set_current_user( $user );
		return apply_filters( 'post_row_actions', [ 'edit' => '<a>Editar</a>' ], get_post( $id ) );
	}

	/** Query de argumentos do primeiro href de uma ação de linha. */
	private function args_do_link( string $html ): array {
		$this->assertSame( 1, preg_match( '/href="([^"]+)"/', $html, $m ), $html );
		wp_parse_str( (string) wp_parse_url( html_entity_decode( $m[1] ), PHP_URL_QUERY ), $args );
		return $args;
	}

	/**
	 * Roda a consulta pelo caminho REAL do edit.php: wp_edit_posts_query() lê $_GET e põe orderby=modified
	 * (e order=ASC) na visão "pending" quando a URL não pede ordem, ANTES do pre_get_posts.
	 */
	private function principal( array $args ): array {
		global $wp_the_query, $wp_query;
		require_once ABSPATH . 'wp-admin/includes/post.php';
		set_current_screen( 'edit-agenda_evento' );
		$antigo_the = $wp_the_query;
		$antigo_q   = $wp_query;
		$_GET       = $args + [ 'post_type' => 'agenda_evento', 'post_status' => 'pending' ];
		wp_edit_posts_query();
		$ids          = array_map( 'intval', wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
		$wp_the_query = $antigo_the;
		$wp_query     = $antigo_q;
		$_GET         = [];
		return $ids;
	}

	private function morrer( callable $fn ): string {
		try {
			$fn();
		} catch ( \WPDieException $e ) {
			return $e->getMessage();
		}
		$this->fail( 'Deveria ter morrido.' );
	}

	private function redirecionar( callable $fn ): string {
		try {
			$fn();
		} catch ( SaiuException $e ) {
			return (string) $this->destino;
		}
		$this->fail( 'Deveria ter redirecionado.' );
	}

	private function avisos(): string {
		ob_start();
		Avisos::mostrar();
		return (string) ob_get_clean();
	}

	// --- Ações de linha ---------------------------------------------------

	public function test_acoes_so_em_pendente_e_para_curador(): void {
		$id = $this->pendente();
		$a  = $this->acoes( $this->curador, $id );
		$this->assertArrayHasKey( 'agenda_aprovar', $a );
		$this->assertArrayHasKey( 'agenda_rejeitar', $a );
		$this->assertArrayHasKey( 'edit', $a, 'as ações nativas continuam' );
		$this->assertArrayNotHasKey( 'agenda_liberar', $a );

		$this->assertSame( [ 'edit' ], array_keys( $this->acoes( $this->org, $id ) ), 'organizador não é equipe' );
		$this->assertSame( [ 'edit' ], array_keys( $this->acoes( 0, $id ) ) );

		foreach ( [ 'publish', 'draft', 'agenda_rejeitado', 'trash' ] as $status ) {
			$outro = $this->pendente( [ 'status' => $status ] );
			$this->assertSame( [ 'edit' ], array_keys( $this->acoes( $this->curador, $outro ) ), $status );
		}
	}

	public function test_acoes_de_restrito_so_para_o_dono_com_liberar(): void {
		$id = $this->pendente( [ 'pediu' => true ] );
		$this->assertSame( [ 'edit' ], array_keys( $this->acoes( $this->curador, $id ) ) );
		$a = $this->acoes( $this->dono, $id );
		$this->assertArrayHasKey( 'agenda_aprovar', $a );
		$this->assertArrayHasKey( 'agenda_liberar', $a );
		$this->assertArrayHasKey( 'agenda_rejeitar', $a );
		$this->assertSame( '1', $this->args_do_link( $a['agenda_liberar'] )['liberar'] );
		$this->assertArrayNotHasKey( 'liberar', $this->args_do_link( $a['agenda_aprovar'] ) );
	}

	public function test_link_de_aprovar_tem_nonce_e_versao(): void {
		$id   = $this->pendente();
		$a    = $this->acoes( $this->curador, $id );
		$args = $this->args_do_link( $a['agenda_aprovar'] );
		$this->assertSame( 'agenda_aprovar', $args['action'] );
		$this->assertSame( (string) $id, $args['evento'] );
		$this->assertSame( EventoDados::versao( $id ), $args['versao'] );
		$this->assertSame( 1, wp_verify_nonce( $args['_wpnonce'], 'agenda_aprovar_' . $id ) > 0 ? 1 : 0 );
		$this->assertFalse( wp_verify_nonce( $args['_wpnonce'], 'agenda_aprovar_' . ( $id + 1 ) ), 'nonce é por evento' );
		$this->assertStringContainsString( 'admin-post.php', $a['agenda_aprovar'] );
		$rej = $this->args_do_link( $a['agenda_rejeitar'] );
		$this->assertSame( 'agenda-rejeitar', $rej['page'] );
		$this->assertSame( 'agenda_evento', $rej['post_type'] );
		$this->assertSame( (string) $id, $rej['evento'] );
	}

	// --- Handler de aprovar ----------------------------------------------

	private function preparar_aprovar( int $user, int $id, ?string $nonce = null, array $extra = [] ): void {
		wp_set_current_user( $user );
		$_GET = $_REQUEST = $extra + [
			'action'   => 'agenda_aprovar',
			'evento'   => (string) $id,
			'versao'   => EventoDados::versao( $id ),
			'_wpnonce' => $nonce ?? wp_create_nonce( 'agenda_aprovar_' . $id ),
		];
	}

	public function test_handler_aprovar_ok_avisa_e_volta_para_a_lista(): void {
		$id = $this->pendente();
		$this->preparar_aprovar( $this->curador, $id );
		$destino = $this->redirecionar( [ ListaPendentes::class, 'tratar_aprovar' ] );
		$this->assertSame( Links::pendentes(), $destino );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertStringContainsString( 'notice-success', $this->avisos() );
		$this->assertSame( $this->curador, (int) Log::da_entidade( 'evento', $id )[0]->ator_user_id );
	}

	public function test_aviso_so_fala_de_email_quando_o_email_saiu(): void {
		$org = $this->pendente();
		$this->preparar_aprovar( $this->curador, $org );
		$this->redirecionar( [ ListaPendentes::class, 'tratar_aprovar' ] );
		$this->assertStringContainsString( 'avisado por e-mail', $this->avisos() );

		$curador_ev = $this->pendente( [ 'origem' => 'curador' ] );
		$this->preparar_aprovar( $this->curador, $curador_ev );
		$this->redirecionar( [ ListaPendentes::class, 'tratar_aprovar' ] );
		$html = $this->avisos();
		$this->assertStringContainsString( 'notice-success', $html );
		$this->assertStringNotContainsString( 'e-mail', $html );

		$falha = $this->pendente();
		remove_all_filters( 'pre_wp_mail' );
		add_filter( 'pre_wp_mail', '__return_false' ); // o SMTP recusou
		$this->preparar_aprovar( $this->curador, $falha );
		$this->redirecionar( [ ListaPendentes::class, 'tratar_aprovar' ] );
		$this->assertStringNotContainsString( 'e-mail', $this->avisos() );
		$this->assertSame( 'publish', get_post_status( $falha ) );

		$rej = $this->pendente();
		$this->preparar_rejeitar( $this->curador, $rej, 'motivo' );
		$this->redirecionar( [ ListaPendentes::class, 'tratar_rejeitar' ] );
		$this->assertStringNotContainsString( 'e-mail', $this->avisos() );
	}

	public function test_handler_aprovar_sem_nonce_nao_aprova(): void {
		$id = $this->pendente();
		$this->preparar_aprovar( $this->curador, $id );
		unset( $_GET['_wpnonce'], $_REQUEST['_wpnonce'] );
		$this->morrer( [ ListaPendentes::class, 'tratar_aprovar' ] );
		$this->assertSame( 'pending', get_post_status( $id ) );

		// Nonce de outro evento e nonce de outra ação também não servem.
		$outro = $this->pendente();
		$this->preparar_aprovar( $this->curador, $id, wp_create_nonce( 'agenda_aprovar_' . $outro ) );
		$this->morrer( [ ListaPendentes::class, 'tratar_aprovar' ] );
		$this->preparar_aprovar( $this->curador, $id, wp_create_nonce( 'agenda_rejeitar_' . $id ) );
		$this->morrer( [ ListaPendentes::class, 'tratar_aprovar' ] );
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertSame( 'pending', get_post_status( $outro ) );
		$this->assertSame( [], $this->emails() );
	}

	public function test_handler_aprovar_exige_ser_curador(): void {
		$id = $this->pendente();
		$this->preparar_aprovar( $this->org, $id );
		$this->morrer( [ ListaPendentes::class, 'tratar_aprovar' ] );
		$this->preparar_aprovar( 0, $id, wp_create_nonce( 'agenda_aprovar_' . $id ) );
		$this->morrer( [ ListaPendentes::class, 'tratar_aprovar' ] );
		$this->assertSame( 'pending', get_post_status( $id ) );
	}

	public function test_handler_aprovar_versao_velha_vira_aviso(): void {
		$id = $this->pendente();
		$this->preparar_aprovar( $this->curador, $id );
		EventoDados::tocar( $id );
		$destino = $this->redirecionar( [ ListaPendentes::class, 'tratar_aprovar' ] );
		$this->assertSame( Links::pendentes(), $destino );
		$this->assertSame( 'pending', get_post_status( $id ) );
		$html = $this->avisos();
		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringContainsString( 'O evento mudou desde que a lista foi aberta', $html );
	}

	public function test_handler_aprovar_restrito_responde_item_nao_encontrado(): void {
		$id = $this->pendente( [ 'pediu' => true ] );
		$this->preparar_aprovar( $this->curador, $id );
		$destino = $this->redirecionar( [ ListaPendentes::class, 'tratar_aprovar' ] );
		$this->assertSame( Links::pendentes(), $destino );
		$restrito = $this->avisos();
		$this->assertStringContainsString( 'Item não encontrado.', $restrito );
		$this->assertSame( 'pending', get_post_status( $id ) );
		// Igual a um evento que não existe.
		$_GET = $_REQUEST = [ 'action' => 'agenda_aprovar', 'evento' => '99999999', 'versao' => 'x', '_wpnonce' => wp_create_nonce( 'agenda_aprovar_99999999' ) ];
		$this->redirecionar( [ ListaPendentes::class, 'tratar_aprovar' ] );
		$this->assertSame( $restrito, $this->avisos() );
	}

	public function test_handler_aprovar_e_liberar_so_pelo_dono(): void {
		$id = $this->pendente( [ 'pediu' => true ] );
		$this->preparar_aprovar( $this->dono, $id, null, [ 'liberar' => '1' ] );
		$this->redirecionar( [ ListaPendentes::class, 'tratar_aprovar' ] );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( '', (string) get_post_meta( $id, '_agenda_pediu_patrocinio', true ) );
	}

	public function test_redirecionamento_nao_e_aberto(): void {
		$id = $this->pendente();
		$this->preparar_aprovar( $this->curador, $id, null, [ 'redirect_to' => 'https://evil.example/x', '_wp_http_referer' => 'https://evil.example/y' ] );
		$this->assertSame( Links::pendentes(), $this->redirecionar( [ ListaPendentes::class, 'tratar_aprovar' ] ) );
	}

	// --- Tela e handler de rejeitar --------------------------------------

	public function test_tela_rejeitar_de_restrito_igual_a_inexistente(): void {
		$id = $this->pendente( [ 'pediu' => true ] );
		wp_set_current_user( $this->curador );
		$restrito  = RejeitarVista::render( $id, $this->curador );
		$inexiste  = RejeitarVista::render( 99999999, $this->curador );
		$this->assertSame( $inexiste, $restrito );
		$this->assertStringContainsString( 'Item não encontrado.', $restrito );
		$this->assertStringNotContainsString( '<form', $restrito );
		$this->assertStringNotContainsString( 'Show da Praça', $restrito );
		// O dono vê o formulário.
		$this->assertStringContainsString( '<form', RejeitarVista::render( $id, $this->dono ) );
		// Quem não é equipe nunca vê.
		$this->assertStringNotContainsString( '<form', RejeitarVista::render( $this->pendente(), $this->org ) );
	}

	public function test_render_do_formulario_de_rejeitar(): void {
		$id = $this->pendente();
		wp_set_current_user( $this->curador );
		$html = RejeitarVista::render( $id, $this->curador );
		$this->assertStringContainsString( 'Show da Praça', $html );
		$this->assertMatchesRegularExpression( '/<textarea[^>]*name="motivo"[^>]*required/', $html );
		$this->assertStringContainsString( 'maxlength="1000"', $html );
		$this->assertStringContainsString( 'name="versao" value="' . EventoDados::versao( $id ) . '"', $html );
		$this->assertStringContainsString( 'name="evento" value="' . $id . '"', $html );
		$this->assertStringContainsString( 'admin-post.php', $html );
		$this->assertStringContainsString( 'value="agenda_rejeitar"', $html );
		$this->assertSame( 1, preg_match( '/name="_wpnonce" value="([^"]+)"/', $html, $m ) );
		wp_set_current_user( $this->curador );
		$this->assertNotFalse( wp_verify_nonce( $m[1], 'agenda_rejeitar_' . $id ) );
	}

	public function test_tela_rejeitar_de_evento_decidido_nao_oferece_formulario(): void {
		$id = $this->pendente( [ 'status' => 'publish' ] );
		update_post_meta( $id, '_agenda_decisao', [ 'decisao' => 'aprovado', 'por' => $this->curador, 'em' => '2026-12-01 10:00:00' ] );
		$html = RejeitarVista::render( $id, $this->curador );
		$this->assertStringNotContainsString( '<form', $html );
		$this->assertStringContainsString( 'Já aprovado por Curadora Ana em 01/12/2026 10:00.', $html );
	}

	public function test_render_escapa_titulo(): void {
		global $wpdb;
		$id = $this->pendente();
		$wpdb->update( $wpdb->posts, [ 'post_title' => '"><script>alert(1)</script>' ], [ 'ID' => $id ] );
		clean_post_cache( $id );
		$html = RejeitarVista::render( $id, $this->curador );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	private function preparar_rejeitar( int $user, int $id, string $motivo, ?string $nonce = null ): void {
		wp_set_current_user( $user );
		$_POST = $_REQUEST = [
			'action'   => 'agenda_rejeitar',
			'evento'   => (string) $id,
			'versao'   => EventoDados::versao( $id ),
			'motivo'   => wp_slash( $motivo ),
			'_wpnonce' => $nonce ?? wp_create_nonce( 'agenda_rejeitar_' . $id ),
		];
	}

	public function test_handler_rejeitar_rejeita_com_motivo_e_volta_para_a_lista(): void {
		$id = $this->pendente();
		$this->preparar_rejeitar( $this->curador, $id, 'Falta o horário "certo"' );
		$this->assertSame( Links::pendentes(), $this->redirecionar( [ ListaPendentes::class, 'tratar_rejeitar' ] ) );
		$this->assertSame( 'agenda_rejeitado', get_post_status( $id ) );
		$this->assertSame( 'Falta o horário "certo"', get_post_meta( $id, '_agenda_motivo_rejeicao', true ) );
		$this->assertStringContainsString( 'notice-success', $this->avisos() );
		$this->assertCount( 1, $this->emails() );
	}

	public function test_handler_rejeitar_sem_motivo_vira_aviso(): void {
		$id = $this->pendente();
		$this->preparar_rejeitar( $this->curador, $id, '   ' );
		$destino = $this->redirecionar( [ ListaPendentes::class, 'tratar_rejeitar' ] );
		$this->assertStringContainsString( 'page=agenda-rejeitar', $destino );
		$this->assertStringContainsString( 'evento=' . $id, $destino );
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertStringContainsString( 'Escreva o motivo da rejeição.', $this->avisos() );
		$this->assertSame( [], $this->emails() );
	}

	public function test_handler_rejeitar_sem_nonce_ou_sem_ser_curador_morre(): void {
		$id = $this->pendente();
		$this->preparar_rejeitar( $this->curador, $id, 'x', 'errado' );
		$this->morrer( [ ListaPendentes::class, 'tratar_rejeitar' ] );
		$this->preparar_rejeitar( $this->curador, $id, 'x', wp_create_nonce( 'agenda_aprovar_' . $id ) );
		$this->morrer( [ ListaPendentes::class, 'tratar_rejeitar' ] );
		$this->preparar_rejeitar( $this->org, $id, 'x' );
		$this->morrer( [ ListaPendentes::class, 'tratar_rejeitar' ] );
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertSame( [], $this->emails() );
	}

	public function test_handler_rejeitar_de_restrito_vira_item_nao_encontrado(): void {
		$id = $this->pendente( [ 'pediu' => true ] );
		$this->preparar_rejeitar( $this->curador, $id, 'quero rejeitar' );
		$this->assertSame( Links::pendentes(), $this->redirecionar( [ ListaPendentes::class, 'tratar_rejeitar' ] ) );
		$this->assertStringContainsString( 'Item não encontrado.', $this->avisos() );
		$this->assertSame( 'pending', get_post_status( $id ) );
	}

	// --- Lista -------------------------------------------------------------

	public function test_pendentes_ordenados_por_envio_e_sem_meta_aparece(): void {
		$tarde  = $this->pendente( [ 'titulo' => 'Tarde', 'enviado_em' => '2026-12-01 18:00:00' ] );
		$cedo   = $this->pendente( [ 'titulo' => 'Cedo', 'enviado_em' => '2026-11-29 08:00:00' ] );
		$meio   = $this->pendente( [ 'titulo' => 'Meio', 'enviado_em' => '2026-11-30 12:00:00' ] );
		$sem    = $this->pendente( [ 'titulo' => 'Sem meta', 'origem' => 'curador' ] );
		delete_post_meta( $sem, '_agenda_enviado_em' );
		// Um curador mexeu no mais antigo agora: a ordem por "modificado" do núcleo o jogaria para o fim.
		wp_update_post( [ 'ID' => $sem, 'edit_date' => true, 'post_date' => '2026-11-30 06:00:00', 'post_date_gmt' => '2026-11-30 06:00:00' ] );
		wp_update_post( [ 'ID' => $cedo, 'post_content' => 'editado agora' ] );
		wp_set_current_user( $this->curador );
		$ids = $this->principal( [] );
		$this->assertSame( [ $cedo, $sem, $meio, $tarde ], $ids, 'por envio (sem a meta vale o post_date), não por modificação' );
	}

	public function test_eventos_sem_a_meta_tem_ordem_deterministica(): void {
		$a = $this->pendente( [ 'origem' => 'curador' ] );
		$b = $this->pendente( [ 'origem' => 'curador' ] );
		foreach ( [ $a => '2026-11-30 09:00:00', $b => '2026-11-30 08:00:00' ] as $id => $data ) {
			delete_post_meta( $id, '_agenda_enviado_em' );
			wp_update_post( [ 'ID' => $id, 'edit_date' => true, 'post_date' => $data, 'post_date_gmt' => $data ] );
			update_post_meta( $id, '_zz_outra_meta', 'ZZZ' . $id ); // meta qualquer não pode ser usada para ordenar
		}
		wp_set_current_user( $this->curador );
		$this->assertSame( [ $b, $a ], array_values( array_intersect( $this->principal( [] ), [ $a, $b ] ) ) );
	}

	public function test_ordem_escolhida_pelo_curador_e_respeitada(): void {
		$a = $this->pendente( [ 'titulo' => 'A', 'enviado_em' => '2026-11-29 08:00:00' ] );
		$b = $this->pendente( [ 'titulo' => 'B', 'enviado_em' => '2026-12-01 08:00:00' ] );
		wp_set_current_user( $this->curador );
		$ids = $this->principal( [ 'orderby' => 'title', 'order' => 'DESC' ] );
		$this->assertSame( [ $b, $a ], array_values( array_intersect( $ids, [ $a, $b ] ) ) );
	}

	public function test_ordenacao_so_na_visao_pendente(): void {
		$a = $this->pendente( [ 'titulo' => 'A', 'enviado_em' => '2026-12-01 08:00:00', 'status' => 'draft' ] );
		$b = $this->pendente( [ 'titulo' => 'B', 'enviado_em' => '2026-11-29 08:00:00', 'status' => 'draft' ] );
		wp_set_current_user( $this->curador );
		$ids = $this->principal( [ 'post_status' => 'draft', 'orderby' => 'ID', 'order' => 'ASC' ] );
		$this->assertSame( [ $a, $b ], array_values( array_intersect( $ids, [ $a, $b ] ) ) );
	}

	public function test_restrito_nao_aparece_para_curador(): void {
		$visivel  = $this->pendente( [ 'titulo' => 'Aberto', 'enviado_em' => '2026-12-01 08:00:00' ] );
		$restrito = $this->pendente( [ 'titulo' => 'Patrocinado', 'enviado_em' => '2026-12-01 09:00:00', 'pediu' => true ] );
		wp_set_current_user( $this->curador );
		$ids = $this->principal( [] );
		$this->assertContains( $visivel, $ids );
		$this->assertNotContains( $restrito, $ids );
		wp_set_current_user( $this->dono );
		$ids = $this->principal( [] );
		$this->assertContains( $restrito, $ids );
		$this->assertContains( $visivel, $ids );
	}

	public function test_submenu_pendentes_conta_so_o_que_o_curador_ve(): void {
		global $submenu;
		$this->pendente();
		$this->pendente();
		$this->pendente( [ 'pediu' => true ] );
		wp_set_current_user( $this->curador );
		set_current_screen( 'edit-agenda_evento' );
		wp_cache_delete( _count_posts_cache_key( 'agenda_evento' ), 'counts' );
		ListaPendentes::registrar_menu();
		$itens = wp_list_pluck( (array) ( $submenu['edit.php?post_type=agenda_evento'] ?? [] ), 0 );
		$achou = array_values( array_filter( $itens, static fn( $t ) => str_contains( (string) $t, 'Pendentes' ) ) );
		$this->assertCount( 1, $achou );
		$this->assertMatchesRegularExpression( '#Pendentes <span class="awaiting-mod">2</span>#', $achou[0] );

		unset( $submenu['edit.php?post_type=agenda_evento'] );
		wp_set_current_user( $this->dono );
		ListaPendentes::registrar_menu();
		$achou = array_values( array_filter( wp_list_pluck( $submenu['edit.php?post_type=agenda_evento'], 0 ), static fn( $t ) => str_contains( (string) $t, 'Pendentes' ) ) );
		$this->assertMatchesRegularExpression( '#<span class="awaiting-mod">3</span>#', $achou[0] );
	}

	public function test_colunas_enviado_em_organizador_e_cidade(): void {
		$id   = $this->pendente( [ 'enviado_em' => '2026-12-01 18:30:00' ] );
		$cols = apply_filters( 'manage_agenda_evento_posts_columns', [ 'cb' => '', 'title' => 'Título', 'taxonomy-agenda_cidade' => 'Cidades', 'date' => 'Data' ] );
		$this->assertSame( 'Cidade', $cols['taxonomy-agenda_cidade'] );
		$this->assertSame( 'Organizador', $cols['agenda_organizador'] );
		$this->assertSame( 'Enviado em', $cols['agenda_enviado_em'] );
		wp_set_current_user( $this->curador );
		ob_start();
		do_action( 'manage_agenda_evento_posts_custom_column', 'agenda_enviado_em', $id );
		$this->assertSame( '01/12/2026 18:30', trim( ob_get_clean() ) );
		ob_start();
		do_action( 'manage_agenda_evento_posts_custom_column', 'agenda_organizador', $id );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Maria', $html );
		$this->assertStringNotContainsString( '<i>', $html );
		// Evento de curador (ou sem a meta) mostra um traço, sem erro.
		$curador_ev = $this->pendente( [ 'origem' => 'curador' ] );
		ob_start();
		do_action( 'manage_agenda_evento_posts_custom_column', 'agenda_enviado_em', $curador_ev );
		do_action( 'manage_agenda_evento_posts_custom_column', 'agenda_organizador', $curador_ev );
		$this->assertSame( '&mdash;&mdash;', trim( ob_get_clean() ) );
	}

	public function test_coluna_do_organizador_nao_aparece_para_quem_nao_pode_ver_o_evento(): void {
		$id = $this->pendente( [ 'pediu' => true ] );
		wp_set_current_user( $this->curador );
		ob_start();
		do_action( 'manage_agenda_evento_posts_custom_column', 'agenda_organizador', $id );
		do_action( 'manage_agenda_evento_posts_custom_column', 'agenda_enviado_em', $id );
		$this->assertStringNotContainsString( 'Maria', (string) ob_get_clean() );
	}

	// --- Metabox -----------------------------------------------------------

	private function metabox( int $id, int $user ): string {
		wp_set_current_user( $user );
		set_current_screen( 'agenda_evento' );
		ob_start();
		EventoMetabox::renderizar( get_post( $id ) );
		return (string) ob_get_clean();
	}

	public function test_metabox_mantem_local_pendente_do_evento(): void {
		$id    = $this->pendente();
		$local = (int) get_post_meta( $id, '_agenda_local_id', true );
		$html  = $this->metabox( $id, $this->curador );
		$this->assertMatchesRegularExpression(
			'#<option value="' . $local . '" selected=\'selected\'>Casa Nova \(novo — aguardando aprovação\)</option>#',
			str_replace( 'selected="selected"', "selected='selected'", $html )
		);

		// Salvar pelo ramo de rascunho/pendente mantém o local.
		wp_set_current_user( $this->curador );
		$_POST = [
			EventoMetabox::NONCE_CAMPO => wp_create_nonce( EventoMetabox::NONCE_ACAO . '_' . $id ),
			'agenda'                   => [
				'cidade'   => 'americana',
				'local_id' => (string) $local,
				'gratuito' => '1',
				'regra'    => get_post_meta( $id, '_agenda_regra', true ),
			],
		];
		EventoMetabox::ao_salvar_post( $id, get_post( $id ) );
		$this->assertSame( $local, (int) get_post_meta( $id, '_agenda_local_id', true ) );
		$this->assertSame( 'pending', get_post_status( $id ) );
	}

	public function test_metabox_mostra_origem_e_quem_enviou(): void {
		$id   = $this->pendente();
		$html = $this->metabox( $id, $this->curador );
		$this->assertStringContainsString( 'Enviado pela comunidade', $html );
		$this->assertStringContainsString( 'Maria', $html );
		$this->assertStringNotContainsString( '<i>Produtora</i>', $html );
		$cur = $this->pendente( [ 'origem' => 'curador' ] );
		$this->assertStringNotContainsString( 'Enviado pela comunidade', $this->metabox( $cur, $this->curador ) );
	}
}
