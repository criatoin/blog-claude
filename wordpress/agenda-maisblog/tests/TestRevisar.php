<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Admin\EventoMetabox;
use MaisBlog\Agenda\Admin\EventoMetaboxVista;
use MaisBlog\Agenda\Admin\ListaPendentes;
use MaisBlog\Agenda\Admin\RevisarVista;
use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\EventoDados;
use MaisBlog\Agenda\Guarda;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Recorrencia;

/** Tela "Revisar evento" (0.3.6): prévia, botões, acessos, caminhos que levam a ela e editor limpo para curador. */
final class TestRevisar extends AgendaTestCase {

	private int $curador;
	private int $dono;
	private int $org;

	public function set_up(): void {
		parent::set_up();
		$this->capturar_emails();
		$this->curador = self::factory()->user->create( [ 'role' => 'agenda_curador', 'display_name' => 'Curadora Ana' ] );
		$this->dono    = self::factory()->user->create( [ 'role' => 'administrator', 'display_name' => 'Dono Danillo' ] );
		( new \WP_User( $this->dono ) )->add_cap( 'agenda_patrocinio' );
		$this->org = Fabrica::organizador( [ 'first_name' => 'Maria <i>Produtora</i>', 'agenda_whatsapp' => '19999990000', 'agenda_cidade' => 'americana' ] );
	}

	public function tear_down(): void {
		unset( $GLOBALS['wp_meta_boxes']['agenda_evento'] );
		parent::tear_down();
	}

	private function pendente( array $o = [] ): int {
		$local = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'pending', 'post_title' => 'Casa Nova', 'post_author' => $this->org ] );
		update_post_meta( $local, '_agenda_rua', 'Rua das Flores' );
		update_post_meta( $local, '_agenda_numero', '100' );
		wp_set_object_terms( $local, [ 'americana' ], 'agenda_cidade' );
		$id = wp_insert_post(
			[
				'post_type'    => 'agenda_evento',
				'post_status'  => 'pending',
				'post_author'  => $this->org,
				'post_title'   => $o['titulo'] ?? 'Show da Praça',
				'post_content' => $o['descricao'] ?? "Primeira linha\nSegunda linha",
				'meta_input'   => [
					'_agenda_origem'           => 'organizador',
					'_agenda_gratuito'         => true,
					'_agenda_pediu_patrocinio' => $o['pediu'] ?? false,
					'_agenda_enviado_em'       => '2026-12-08 09:30:00',
				] + ( $o['meta'] ?? [] ),
			]
		);
		$regra  = $o['regra'] ?? [ 'tipo' => 'unico', 'data' => wp_date( 'Y-m-d', time() + 10 * DAY_IN_SECONDS ), 'hora_inicio' => '20:00', 'hora_fim' => '22:00' ];
		$campos = EventoDados::normalizar( [ 'cidade' => 'americana', 'local_id' => $local, 'gratuito' => true, 'regra' => $regra ] );
		EventoDados::gravar( $id, $campos );
		Ocorrencias::sincronizar( $id, Recorrencia::gerar( $campos['regra'], wp_timezone() ) );
		Fabrica::capa( $id, $this->org );
		return $id;
	}

	private function status( int $id, string $status ): void {
		Guarda::publicando_validado( static fn() => wp_update_post( [ 'ID' => $id, 'post_status' => $status ] ) );
	}

	public function test_url_da_revisao_e_unica_e_aponta_para_a_tela(): void {
		$url = Links::revisar( 42 );
		$this->assertStringContainsString( 'page=agenda-revisar', $url );
		$this->assertStringContainsString( 'evento=42', $url );
		$this->assertStringContainsString( 'post_type=agenda_evento', $url );
	}

	public function test_curador_ve_a_previa_e_os_botoes_com_nonce(): void {
		$id = $this->pendente();
		wp_set_current_user( $this->curador );
		$html = RevisarVista::render( $id, $this->curador );
		foreach ( [ 'Show da Praça', 'Casa Nova', 'Local novo — será aprovado junto', 'Rua das Flores, 100', 'Americana', 'Gratuito', 'Primeira linha', 'O que conferir', 'Aprovar e publicar', 'Recusar (com motivo)', 'Editar dados antes de aprovar', 'Voltar para a fila', 'Enviado por', '08/12/2026 09:30', 'agenda-revisar__capa' ] as $t ) {
			$this->assertStringContainsString( $t, $html, $t );
		}
		$this->assertStringContainsString( '<br />', $html, 'quebras de linha da descrição' );
		$this->assertStringContainsString( esc_url( ListaPendentes::url_aprovar( $id ) ), $html );
		$this->assertStringContainsString( esc_url( ListaPendentes::url_rejeitar( $id ) ), $html );
		$this->assertStringContainsString( esc_url( Links::editar_no_painel( $id ) ), $html );
		$this->assertStringContainsString( esc_url( Links::pendentes() ), $html );
		$this->assertStringContainsString( "Publicar este evento na agenda?", $html );
		$this->assertSame( 1, preg_match( '/_wpnonce=([a-z0-9]+)/', $html, $m ) );
		$this->assertNotFalse( wp_verify_nonce( $m[1], 'agenda_aprovar_' . $id ) );
		$this->assertStringNotContainsString( 'Aprovar e liberar', $html );
		$this->assertStringNotContainsString( 'Evento pago / pediu patrocínio', $html );
		// Organizador: nome escapado, e-mail e WhatsApp.
		$this->assertStringNotContainsString( '<i>Produtora</i>', $html );
		$this->assertStringContainsString( '19999990000', $html );
		$this->assertStringContainsString( 'mailto:orgteste', $html );
	}

	public function test_datas_listam_5_e_mais_n(): void {
		$datas = [];
		for ( $i = 1; $i <= 8; $i++ ) {
			$datas[] = [ 'data' => wp_date( 'Y-m-d', time() + ( 5 + $i ) * DAY_IN_SECONDS ), 'hora_inicio' => '19:00', 'hora_fim' => '21:00' ];
		}
		$id = $this->pendente( [ 'regra' => [ 'tipo' => 'avulsas', 'datas' => $datas ] ] );
		$this->assertCount( 8, Ocorrencias::do_evento( $id ) );
		$html = RevisarVista::render( $id, $this->curador );
		$this->assertStringContainsString( 'e mais 3', $html );
		$this->assertSame( 5, substr_count( $html, '19:00' ) - 1, 'cinco datas da lista (mais o horário do bloco de data)' );
	}

	public function test_restrito_so_para_o_dono_com_alerta_e_liberar(): void {
		$id = $this->pendente( [ 'pediu' => true ] );
		$c  = RevisarVista::render( $id, $this->curador );
		$this->assertStringContainsString( 'Item não encontrado.', $c );
		$this->assertStringNotContainsString( 'Show da Praça', $c );
		$this->assertStringNotContainsString( 'admin-post.php', $c );
		$this->assertStringNotContainsString( 'Aprovar', $c );
		$this->assertSame( RevisarVista::render( 99999999, $this->curador ), $c, 'igual a inexistente' );
		wp_set_current_user( $this->dono );
		$d = RevisarVista::render( $id, $this->dono );
		$this->assertStringContainsString( 'Evento pago / pediu patrocínio', $d );
		$this->assertStringContainsString( 'Aprovar e liberar', $d );
		$this->assertStringContainsString( 'liberar=1', $d );
	}

	public function test_sem_permissao_nao_ve_nada(): void {
		$id = $this->pendente();
		foreach ( [ $this->org, 0 ] as $quem ) {
			$html = RevisarVista::render( $id, $quem );
			$this->assertStringContainsString( 'Item não encontrado.', $html );
			$this->assertStringNotContainsString( 'Show da Praça', $html );
			$this->assertStringNotContainsString( 'admin-post.php', $html );
		}
		// A capability do submenu é agenda_curar: organizador não a tem.
		$this->assertFalse( user_can( $this->org, 'agenda_curar' ) );
		$this->assertTrue( user_can( $this->curador, 'agenda_curar' ) );
	}

	public function test_evento_decidido_mostra_quem_decidiu_sem_botoes(): void {
		$id = $this->pendente();
		$this->status( $id, 'publish' );
		update_post_meta( $id, '_agenda_decisao', [ 'decisao' => 'aprovado', 'por' => $this->curador, 'em' => '2026-12-01 10:00:00' ] );
		$html = RevisarVista::render( $id, $this->curador );
		$this->assertStringContainsString( 'Já aprovado por Curadora Ana em 01/12/2026 10:00.', $html );
		$this->assertStringContainsString( 'Voltar para a fila', $html );
		$this->assertStringNotContainsString( 'admin-post.php', $html );
		$this->assertStringNotContainsString( 'Recusar', $html );
	}

	public function test_dados_do_organizador_saem_escapados_e_links_perigosos_nao_viram_href(): void {
		global $wpdb;
		$id = $this->pendente();
		// Direto no banco: o sanitizador da meta já limparia o valor, mas a tela não pode confiar nisso.
		$wpdb->delete( $wpdb->postmeta, [ 'post_id' => $id, 'meta_key' => '_agenda_link_ingresso' ] );
		$wpdb->insert( $wpdb->postmeta, [ 'post_id' => $id, 'meta_key' => '_agenda_link_ingresso', 'meta_value' => 'javascript:alert(1)' ] );
		wp_cache_delete( $id, 'post_meta' );
		update_post_meta( $id, '_agenda_site', 'https://exemplo.org/a?x=1&y="2"' );
		update_post_meta( $id, '_agenda_instagram', 'data:text/html,<script>1</script>' );
		$wpdb->update( $wpdb->posts, [ 'post_title' => '"><script>alert(1)</script>', 'post_content' => '<img src=x onerror=alert(2)>' ], [ 'ID' => $id ] );
		clean_post_cache( $id );
		$html = RevisarVista::render( $id, $this->curador );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<img src=x', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
		$this->assertStringNotContainsString( 'href="javascript:', $html );
		$this->assertStringNotContainsString( 'href="data:', $html );
		$this->assertStringContainsString( 'link inválido', $html );
		$this->assertMatchesRegularExpression( '#<a href="https://exemplo\.org/a[^"]*" target="_blank" rel="noopener noreferrer">#', $html );
	}

	// --- Caminhos que levam à revisão ---------------------------------------

	public function test_lista_tem_revisar_como_primeira_acao(): void {
		$id = $this->pendente();
		wp_set_current_user( $this->curador );
		$a = apply_filters( 'post_row_actions', [ 'edit' => '<a href="' . esc_url( Links::revisar( $id ) ) . '">Editar</a>' ], get_post( $id ) );
		$this->assertSame( 'agenda_revisar', array_key_first( $a ) );
		$this->assertStringContainsString( esc_url( Links::revisar( $id ) ), $a['agenda_revisar'] );
		$this->assertArrayHasKey( 'agenda_aprovar', $a );
		$this->assertArrayHasKey( 'agenda_rejeitar', $a );
		$this->assertStringNotContainsString( 'agenda-revisar', $a['edit'], 'a ação nativa Editar volta ao editor' );
		$this->assertStringContainsString( 'action=edit', $a['edit'] );
	}

	public function test_titulo_na_lista_leva_a_revisao_so_nessa_tela_e_so_pendente(): void {
		$id   = $this->pendente();
		$pub  = $this->pendente();
		$this->status( $pub, 'publish' );
		wp_set_current_user( $this->curador );
		$editar = Links::editar_no_painel( $id );

		set_current_screen( 'dashboard' );
		$this->assertSame( $editar, get_edit_post_link( $id, 'raw' ), 'fora da lista fica como está' );

		set_current_screen( 'edit-agenda_evento' );
		$this->assertSame( Links::revisar( $id ), get_edit_post_link( $id, 'raw' ) );
		$this->assertSame( Links::editar_no_painel( $pub ), get_edit_post_link( $pub, 'raw' ), 'só pendente' );

		wp_set_current_user( $this->org );
		$this->assertStringNotContainsString( 'agenda-revisar', (string) get_edit_post_link( $id, 'raw' ) );
		set_current_screen( 'front' );
	}

	public function test_email_dos_curadores_aponta_para_a_revisao(): void {
		$id = $this->pendente();
		\MaisBlog\Agenda\Emails::novo_evento_curadores( $id );
		$this->assertStringContainsString( esc_url( Links::revisar( $id ) ), $this->emails()[0]['message'] );
	}

	public function test_faixa_no_editor_do_pendente(): void {
		$id = $this->pendente();
		wp_set_current_user( $this->curador );
		set_current_screen( 'agenda_evento' );
		ob_start();
		EventoMetaboxVista::renderizar( get_post( $id ) );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Este evento está aguardando revisão', $html );
		$this->assertStringContainsString( 'Abrir tela de revisão', $html );
		$this->assertStringContainsString( esc_url( Links::revisar( $id ) ), $html );

		$this->status( $id, 'publish' );
		ob_start();
		EventoMetaboxVista::renderizar( get_post( $id ) );
		$this->assertStringNotContainsString( 'aguardando revisão', (string) ob_get_clean() );
	}

	// --- Editor limpo para curador --------------------------------------------

	private function caixas_visiveis(): array {
		$ids = [];
		foreach ( (array) ( $GLOBALS['wp_meta_boxes']['agenda_evento'] ?? [] ) as $prioridades ) {
			foreach ( (array) $prioridades as $caixas ) {
				foreach ( (array) $caixas as $caixa => $def ) {
					if ( $def ) {
						$ids[] = $caixa;
					}
				}
			}
		}
		sort( $ids );
		return $ids;
	}

	private function abrir_editor( int $user ): void {
		unset( $GLOBALS['wp_meta_boxes']['agenda_evento'] );
		wp_set_current_user( $user );
		$post = get_post( $this->pendente() );
		add_meta_box( 'submitdiv', 'Publicar', '__return_empty_string', 'agenda_evento', 'side', 'core' );
		add_meta_box( 'postimagediv', 'Imagem', '__return_empty_string', 'agenda_evento', 'side', 'low' );
		add_meta_box( 'aioseo-settings', 'AIOSEO Settings', '__return_empty_string', 'agenda_evento', 'normal', 'high' );
		add_meta_box( 'slugdiv', 'Slug', '__return_empty_string', 'agenda_evento', 'normal', 'core' );
		do_action( 'add_meta_boxes_agenda_evento', $post );
	}

	public function test_curador_so_fica_com_caixas_permitidas(): void {
		$this->abrir_editor( $this->curador );
		$this->assertSame( [ 'agenda_evento_dados', 'postimagediv', 'submitdiv' ], $this->caixas_visiveis() );
	}

	public function test_dono_continua_com_todas_as_caixas(): void {
		$this->abrir_editor( $this->dono );
		$visiveis = $this->caixas_visiveis();
		$this->assertContains( 'aioseo-settings', $visiveis );
		$this->assertContains( 'slugdiv', $visiveis );
		$this->assertContains( 'agenda_patrocinio', $visiveis );
		$this->assertContains( 'agenda_evento_dados', $visiveis );
	}
}
