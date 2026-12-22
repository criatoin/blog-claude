<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Comunidade\Envio;
use MaisBlog\Agenda\Comunidade\Limite;
use MaisBlog\Agenda\Comunidade\Organizador;
use MaisBlog\Agenda\Comunidade\Upload;
use MaisBlog\Agenda\EventoDados;
use MaisBlog\Agenda\Guarda;
use MaisBlog\Agenda\Log;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Patrocinio;

/**
 * Envio (Task 11): as regras de domínio do evento enviado por um organizador.
 */
final class TestEnvio extends AgendaTestCase {

	private int $org;
	private int $curador;
	private int $dono;
	private int $local;
	private string $data;

	public function set_up(): void {
		parent::set_up();
		$this->capturar_emails();
		$this->org     = Fabrica::organizador();
		$this->curador = self::factory()->user->create( [ 'role' => 'agenda_curador', 'user_email' => 'curador-envio@example.org' ] );
		$this->dono    = self::factory()->user->create( [ 'role' => 'administrator', 'user_email' => 'dono-envio@example.org' ] );
		( new \WP_User( $this->dono ) )->add_cap( 'agenda_patrocinio' );
		$this->local = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => 'Teatro Municipal' ] );
		wp_set_object_terms( $this->local, 'americana', 'agenda_cidade' );
		$this->data = wp_date( 'Y-m-d', time() + 10 * DAY_IN_SECONDS );
	}

	public function tear_down(): void {
		remove_all_filters( 'agenda_maisblog_destinatarios_curadoria' );
		remove_all_filters( 'save_post_agenda_evento' );
		parent::tear_down();
	}

	// --- Ajudantes -----------------------------------------------------------

	private function regra( array $extra = [] ): array {
		return $extra + [ 'tipo' => 'unico', 'data' => $this->data, 'hora_inicio' => '20:00', 'hora_fim' => '22:00' ];
	}

	private function dados( array $extra = [], ?int $user = null ): array {
		return $extra + [
			'titulo'    => 'Show de Teste',
			'descricao' => 'Uma noite de música.',
			'cidade'    => 'americana',
			'categoria' => 'show',
			'local_id'  => $this->local,
			'gratuito'  => '1',
			'regra'     => $this->regra(),
			'capa_id'   => Fabrica::capa( 0, $user ?? $this->org ),
		];
	}

	private function novo_local( array $extra = [] ): array {
		return $extra + [ 'nome' => 'Espaço Cultural Novo', 'rua' => 'Rua das Flores', 'numero' => '120', 'complemento' => 'Sala 2', 'bairro' => 'Centro', 'cidade' => 'americana' ];
	}

	/** Envia um evento novo válido e devolve o resultado (falha o teste se vier erro). */
	private function enviar_ok( array $extra = [] ): array {
		$r = Envio::enviar( $this->org, $this->dados( $extra ) );
		$this->assertNotWPError( $r );
		return $r;
	}

	private function contar( string $tipo ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> 'trash'", $tipo ) );
	}

	private function para( array $emails ): array {
		return array_map( static fn( $e ) => strtolower( $e['to'][0] ), $emails );
	}

	private function pendente( int $user = 0 ): int {
		$r = Envio::enviar( $user ?: $this->org, $this->dados( [], $user ?: $this->org ) );
		$this->assertNotWPError( $r );
		$this->capturar_emails(); // zera os e-mails do envio inicial
		return (int) $r['evento_id'];
	}

	// --- Criação ---------------------------------------------------------------

	public function test_envio_cria_pendente_com_origem_e_ocorrencias(): void {
		$capa = Fabrica::capa( 0, $this->org );
		$r    = $this->enviar_ok( [ 'capa_id' => $capa, 'pediu_patrocinio' => '1' ] );
		$id   = $r['evento_id'];
		$this->assertSame( 'novo', $r['resultado'] );
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertSame( $this->org, (int) get_post_field( 'post_author', $id ) );
		$this->assertSame( 'organizador', get_post_meta( $id, '_agenda_origem', true ) );
		$this->assertSame( '1', (string) get_post_meta( $id, '_agenda_pediu_patrocinio', true ) );
		$this->assertCount( 1, Ocorrencias::do_evento( $id ) );
		$this->assertNotSame( '', (string) get_post_meta( $id, '_agenda_enviado_em', true ) );
		$this->assertSame( $capa, (int) get_post_thumbnail_id( $id ) );
		$this->assertSame( $id, (int) get_post_field( 'post_parent', $capa ) );
		$this->assertSame( [ 'americana' ], wp_get_object_terms( $id, 'agenda_cidade', [ 'fields' => 'slugs' ] ) );
		$this->assertSame( [ 'show' ], wp_get_object_terms( $id, 'agenda_categoria', [ 'fields' => 'slugs' ] ) );
		$this->assertSame( $this->local, (int) get_post_meta( $id, '_agenda_local_id', true ) );
	}

	public function test_restrito_ja_no_primeiro_save_post_quando_pediu_patrocinio(): void {
		$vistos = [];
		// prioridade 1: ANTES de Patrocinio::ao_salvar_evento (10) recalcular a derivada
		add_action(
			'save_post_agenda_evento',
			static function ( $id ) use ( &$vistos ) {
				$vistos[] = [ get_post_meta( $id, '_agenda_pediu_patrocinio', true ), get_post_meta( $id, '_agenda_restrito', true ), get_post_meta( $id, '_agenda_origem', true ) ];
			},
			1
		);
		$this->enviar_ok( [ 'pediu_patrocinio' => '1' ] );
		$this->assertNotEmpty( $vistos );
		$this->assertSame( [ '1', '1', 'organizador' ], $vistos[0] );
	}

	public function test_pago_de_organizador_e_restrito_desde_a_primeira_gravacao(): void {
		$vistos = [];
		add_action(
			'save_post_agenda_evento',
			static function ( $id ) use ( &$vistos ) {
				$vistos[] = get_post_meta( $id, '_agenda_restrito', true );
			},
			1
		);
		$r = $this->enviar_ok( [ 'gratuito' => '0', 'preco' => 'R$ 20' ] );
		$this->assertSame( '1', $vistos[0] );
		$this->assertSame( '1', get_post_meta( $r['evento_id'], '_agenda_restrito', true ) );
		$this->assertTrue( Patrocinio::restrito( $r['evento_id'] ) );
	}

	public function test_gratuito_sem_pedido_nasce_livre_ja_na_primeira_gravacao(): void {
		$vistos = [];
		add_action(
			'save_post_agenda_evento',
			static function ( $id ) use ( &$vistos ) {
				$vistos[] = get_post_meta( $id, '_agenda_restrito', true );
			},
			1
		);
		$this->enviar_ok();
		$this->assertSame( '0', $vistos[0] ); // gratuito vai no meta_input: nem escondido sem necessidade, nem exposto
	}

	public function test_links_com_credencial_ou_esquema_estranho_recusados(): void {
		foreach ( [ 'mailto:a@b.com', 'https://usuario:senha@evil.com/', 'http://a@evil.com', 'tel:+5519999999999', 'sem espaco.com', 'localhost', 'https://x' ] as $url ) {
			$this->assertWPError( Envio::validar( $this->org, $this->dados( [ 'site' => $url ] ) ), $url );
		}
		$this->assertNotWPError( Envio::validar( $this->org, $this->dados( [ 'site' => 'www.exemplo.com.br/agenda' ] ) ) );
	}

	public function test_gratuito_sem_pedido_nao_e_restrito(): void {
		$r = $this->enviar_ok();
		$this->assertSame( '0', get_post_meta( $r['evento_id'], '_agenda_restrito', true ) );
	}

	public function test_pendente_nao_e_publico(): void {
		$r = $this->enviar_ok();
		wp_set_current_user( 0 );
		$this->assertFalse( is_post_publicly_viewable( $r['evento_id'] ) );
		$q = new \WP_Query( [ 'post_type' => 'agenda_evento', 'post_status' => 'publish', 'fields' => 'ids' ] );
		$this->assertNotContains( $r['evento_id'], $q->posts );
	}

	public function test_campos_forjados_sao_ignorados(): void {
		$r = $this->enviar_ok(
			[
				'post_status'       => 'publish',
				'status'            => 'publish',
				'post_author'       => 1,
				'_agenda_origem'    => 'curador',
				'nivel_patrocinio'  => 'patrocinado',
				'meta_input'        => [ '_agenda_aprovado_por' => 1 ],
				'enviado_por_nome'  => 'Fulana Forjada',
				'enviado_por_contato' => '19 99999-0000',
			]
		);
		$id = $r['evento_id'];
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertSame( $this->org, (int) get_post_field( 'post_author', $id ) );
		$this->assertSame( 'organizador', get_post_meta( $id, '_agenda_origem', true ) );
		$this->assertSame( '', (string) get_post_meta( $id, '_agenda_nivel_patrocinio', true ) );
		$this->assertSame( '', (string) get_post_meta( $id, '_agenda_aprovado_por', true ) );
		$this->assertSame( '', (string) get_post_meta( $id, '_agenda_enviado_por_nome', true ) );
		$this->assertSame( '', (string) get_post_meta( $id, '_agenda_enviado_por_contato', true ) );
	}

	// --- Local ------------------------------------------------------------------

	public function test_local_novo_entra_pendente_junto_com_cidade(): void {
		$antes = $this->contar( 'agenda_local' );
		$r     = $this->enviar_ok( [ 'local_id' => 0, 'novo_local' => $this->novo_local( [ 'cidade' => 'nova-odessa' ] ) ] );
		$this->assertSame( $antes + 1, $this->contar( 'agenda_local' ) );
		$lid = (int) get_post_meta( $r['evento_id'], '_agenda_local_id', true );
		$this->assertGreaterThan( 0, $lid );
		$this->assertNotSame( $this->local, $lid );
		$this->assertSame( 'pending', get_post_status( $lid ) );
		$this->assertSame( $this->org, (int) get_post_field( 'post_author', $lid ) );
		$this->assertSame( 'Espaço Cultural Novo', get_post_field( 'post_title', $lid ) );
		$this->assertSame( [ 'nova-odessa' ], wp_get_object_terms( $lid, 'agenda_cidade', [ 'fields' => 'slugs' ] ) );
		$this->assertSame( 'Rua das Flores', get_post_meta( $lid, '_agenda_rua', true ) );
		$this->assertSame( '120', get_post_meta( $lid, '_agenda_numero', true ) );
		$this->assertSame( 'Centro', get_post_meta( $lid, '_agenda_bairro', true ) );
	}

	public function test_local_novo_fora_das_4_cidades(): void {
		$antes = $this->contar( 'agenda_local' );
		$r     = Envio::enviar( $this->org, $this->dados( [ 'local_id' => 0, 'novo_local' => $this->novo_local( [ 'cidade' => 'campinas' ] ) ] ) );
		$this->assertWPError( $r );
		$this->assertSame( $antes, $this->contar( 'agenda_local' ) );
		$this->assertSame( 0, $this->contar( 'agenda_evento' ) );
	}

	public function test_local_nao_escolhido_com_campos_novos_vazios_pede_para_escolher(): void {
		$vazio = [ 'nome' => '', 'rua' => '', 'numero' => '', 'complemento' => '', 'bairro' => '', 'cidade' => '' ];
		$r     = Envio::validar( $this->org, $this->dados( [ 'local_id' => '', 'novo_local' => $vazio ] ) );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_sem_local', $r->get_error_code() );
		$r = Envio::validar( $this->org, $this->dados( [ 'local_id' => 'novo', 'novo_local' => [ 'nome' => 'X' ] ] ) );
		$this->assertSame( 'agenda_local_novo', $r->get_error_code(), 'campos parcialmente preenchidos seguem como tentativa de local novo' );
	}

	public function test_local_novo_exige_campos(): void {
		foreach ( [ 'nome' => 'ab', 'rua' => '', 'numero' => '', 'bairro' => '' ] as $campo => $valor ) {
			$r = Envio::validar( $this->org, $this->dados( [ 'local_id' => 0, 'novo_local' => $this->novo_local( [ $campo => $valor ] ) ] ) );
			$this->assertWPError( $r, $campo );
		}
		$r = Envio::validar( $this->org, $this->dados( [ 'local_id' => 0, 'novo_local' => $this->novo_local( [ 'nome' => str_repeat( 'a', 101 ) ] ) ] ) );
		$this->assertWPError( $r );
		$r = Envio::validar( $this->org, $this->dados( [ 'local_id' => 0 ] ) );
		$this->assertWPError( $r );
	}

	public function test_envio_invalido_nao_cria_local(): void {
		$antes = $this->contar( 'agenda_local' );
		$r     = Envio::enviar( $this->org, $this->dados( [ 'titulo' => '', 'local_id' => 0, 'novo_local' => $this->novo_local() ] ) );
		$this->assertWPError( $r );
		$r = Envio::enviar( $this->org, $this->dados( [ 'local_id' => 0, 'novo_local' => $this->novo_local(), 'regra' => [ 'tipo' => 'unico', 'data' => 'lixo' ] ] ) );
		$this->assertWPError( $r );
		$r = Envio::enviar( $this->org, [ 'local_id' => 0, 'novo_local' => $this->novo_local(), 'capa_id' => 0 ] + $this->dados( [ 'capa_id' => 0 ] ) );
		$this->assertWPError( $r ); // sem capa
		$this->assertSame( $antes, $this->contar( 'agenda_local' ) );
		$this->assertSame( 0, $this->contar( 'agenda_evento' ) );
	}

	public function test_local_de_outro_ou_inexistente_recusado(): void {
		$outro   = Fabrica::organizador();
		$pend    = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'pending', 'post_title' => 'Local alheio', 'post_author' => $outro ] );
		$mesclado = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => 'Local mesclado' ] );
		update_post_meta( $mesclado, '_agenda_mesclado_em', $this->local );
		$rascunho = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'draft', 'post_title' => 'Rascunho' ] );
		$evento   = Fabrica::evento();
		foreach ( [ $pend, $mesclado, $rascunho, $evento, 999999 ] as $lid ) {
			$this->assertWPError( Envio::validar( $this->org, $this->dados( [ 'local_id' => $lid ] ) ), (string) $lid );
		}
		// o próprio local pendente vale
		$meu = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'pending', 'post_title' => 'Meu local', 'post_author' => $this->org ] );
		$this->assertNotWPError( Envio::validar( $this->org, $this->dados( [ 'local_id' => $meu ] ) ) );
	}

	public function test_editar_pendente_mantem_o_proprio_local_pendente(): void {
		$r   = $this->enviar_ok( [ 'local_id' => 0, 'novo_local' => $this->novo_local() ] );
		$id  = $r['evento_id'];
		$lid = (int) get_post_meta( $id, '_agenda_local_id', true );
		$tot = $this->contar( 'agenda_local' );
		$r2  = Envio::enviar( $this->org, $this->dados( [ 'local_id' => 0, 'novo_local' => $this->novo_local( [ 'nome' => 'Espaço Renomeado', 'rua' => 'Rua Nova' ] ), 'capa_id' => 0 ] ), $id );
		$this->assertNotWPError( $r2 );
		$this->assertSame( $tot, $this->contar( 'agenda_local' ) );
		$this->assertSame( $lid, (int) get_post_meta( $id, '_agenda_local_id', true ) );
		$this->assertSame( 'Espaço Renomeado', get_post_field( 'post_title', $lid ) );
		$this->assertSame( 'Rua Nova', get_post_meta( $lid, '_agenda_rua', true ) );
		$this->assertSame( 'pending', get_post_status( $lid ) );
	}

	public function test_trocar_para_local_publicado_apaga_o_pendente_orfao(): void {
		$r   = $this->enviar_ok( [ 'local_id' => 0, 'novo_local' => $this->novo_local() ] );
		$lid = (int) get_post_meta( $r['evento_id'], '_agenda_local_id', true );
		$r2  = Envio::enviar( $this->org, $this->dados( [ 'capa_id' => 0 ] ), $r['evento_id'] );
		$this->assertNotWPError( $r2 );
		$this->assertSame( $this->local, (int) get_post_meta( $r['evento_id'], '_agenda_local_id', true ) );
		$this->assertNull( get_post( $lid ) );
	}

	// --- Campos ---------------------------------------------------------------------

	public function test_regra_com_strings_numericas(): void {
		$regra = [ 'tipo' => 'mensal', 'ordem' => '-1', 'dia_semana' => '5', 'hora_inicio' => '20:00', 'hora_fim' => '22:00', 'de' => $this->data, 'ate' => wp_date( 'Y-m-d', time() + 120 * DAY_IN_SECONDS ) ];
		$r     = $this->enviar_ok( [ 'regra' => $regra ] );
		$gravada = get_post_meta( $r['evento_id'], '_agenda_regra', true );
		$this->assertSame( -1, $gravada['ordem'] );
		$this->assertSame( 5, $gravada['dia_semana'] );
		$this->assertNotEmpty( Ocorrencias::do_evento( $r['evento_id'] ) );
		$sem = [ 'tipo' => 'semanal', 'dias' => [ '1', '3' ], 'hora_inicio' => '20:00', 'hora_fim' => '22:00', 'de' => $this->data, 'ate' => wp_date( 'Y-m-d', time() + 40 * DAY_IN_SECONDS ) ];
		$r2  = $this->enviar_ok( [ 'regra' => $sem, 'titulo' => 'Outro' ] );
		$this->assertSame( [ 1, 3 ], get_post_meta( $r2['evento_id'], '_agenda_regra', true )['dias'] );
	}

	public function test_descricao_vira_texto_puro(): void {
		$r = $this->enviar_ok( [ 'descricao' => "<script>alert(1)</script><b>Olá</b> <a href=\"http://x\">mundo</a>\nLinha 2" ] );
		$c = get_post_field( 'post_content', $r['evento_id'] );
		$this->assertStringNotContainsString( '<', $c );
		$this->assertStringNotContainsString( 'alert', $c );
		$this->assertStringContainsString( 'Olá mundo', $c );
		$this->assertStringContainsString( 'Linha 2', $c );
	}

	public function test_limites_de_tamanho_dos_campos(): void {
		$this->assertWPError( Envio::validar( $this->org, $this->dados( [ 'titulo' => '   ' ] ) ) );
		$this->assertWPError( Envio::validar( $this->org, $this->dados( [ 'titulo' => str_repeat( 'a', 121 ) ] ) ) );
		$this->assertNotWPError( Envio::validar( $this->org, $this->dados( [ 'titulo' => str_repeat( 'a', 120 ) ] ) ) );
		$this->assertWPError( Envio::validar( $this->org, $this->dados( [ 'descricao' => str_repeat( 'a', 5001 ) ] ) ) );
		$this->assertNotWPError( Envio::validar( $this->org, $this->dados( [ 'descricao' => str_repeat( 'a', 5000 ) ] ) ) );
		$this->assertWPError( Envio::validar( $this->org, $this->dados( [ 'gratuito' => '0', 'preco' => str_repeat( '9', 61 ) ] ) ) );
		$this->assertWPError( Envio::validar( $this->org, $this->dados( [ 'site' => 'https://exemplo.com/' . str_repeat( 'a', 300 ) ] ) ) );
	}

	public function test_campos_com_tipo_errado_sao_recusados_sem_erro_fatal(): void {
		$r = Envio::validar( $this->org, $this->dados( [ 'titulo' => [ 'x' ], 'cidade' => [ 'americana' ], 'categoria' => [ 'show' ], 'regra' => 'texto' ] ) );
		$this->assertWPError( $r );
		$r = Envio::validar( $this->org, $this->dados( [ 'site' => [ 'https://a.com' ], 'novo_local' => 'x', 'galeria_ids' => 'x' ] ) );
		$this->assertWPError( $r );
	}

	public function test_categoria_obrigatoria_e_existente(): void {
		$this->assertWPError( Envio::validar( $this->org, $this->dados( [ 'categoria' => '' ] ) ) );
		$this->assertWPError( Envio::validar( $this->org, $this->dados( [ 'categoria' => 'nao-existe' ] ) ) );
	}

	public function test_link_javascript_recusado(): void {
		foreach ( [ 'site', 'link_ingresso', 'instagram' ] as $campo ) {
			foreach ( [ 'javascript:alert(1)', 'data:text/html,x', 'ftp://x.com/a', 'JaVaScRiPt:alert(1)' ] as $url ) {
				$this->assertWPError( Envio::validar( $this->org, $this->dados( [ 'gratuito' => '0', $campo => $url ] ) ), $campo . ' ' . $url );
			}
		}
		$r = $this->enviar_ok( [ 'site' => 'https://exemplo.com/a?b=1', 'gratuito' => '0', 'preco' => 'R$ 10', 'link_ingresso' => 'http://ingressos.com/x' ] );
		$this->assertSame( 'https://exemplo.com/a?b=1', get_post_meta( $r['evento_id'], '_agenda_site', true ) );
		$this->assertSame( 'http://ingressos.com/x', get_post_meta( $r['evento_id'], '_agenda_link_ingresso', true ) );
	}

	public function test_instagram_arroba(): void {
		$r = $this->enviar_ok( [ 'instagram' => '@meu.perfil_1' ] );
		$this->assertSame( 'https://www.instagram.com/meu.perfil_1/', get_post_meta( $r['evento_id'], '_agenda_instagram', true ) );
		$this->assertWPError( Envio::validar( $this->org, $this->dados( [ 'instagram' => '@meu perfil<script>' ] ) ) );
		$r2 = $this->enviar_ok( [ 'instagram' => 'https://www.instagram.com/outro/', 'titulo' => 'Outro show' ] );
		$this->assertSame( 'https://www.instagram.com/outro/', get_post_meta( $r2['evento_id'], '_agenda_instagram', true ) );
	}

	public function test_datas_passadas_recusadas(): void {
		$passado = wp_date( 'Y-m-d', time() - 3 * DAY_IN_SECONDS );
		$r       = Envio::validar( $this->org, $this->dados( [ 'regra' => $this->regra( [ 'data' => $passado ] ) ] ) );
		$this->assertWPError( $r );
		$this->assertSame( 'As datas do evento já passaram.', $r->get_error_message() );
		$this->assertSame( 0, $this->contar( 'agenda_evento' ) );
	}

	public function test_regra_invalida_vira_erro_de_ocorrencias(): void {
		$r = Envio::validar( $this->org, $this->dados( [ 'regra' => [ 'tipo' => 'unico', 'data' => '2026-02-31', 'hora_inicio' => '20:00' ] ] ) );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_ocorrencias', $r->get_error_code() );
	}

	public function test_nunca_grava_campos_pessoais(): void {
		$r = Envio::validar( $this->org, $this->dados( [ 'enviado_por_nome' => 'Fulana', 'enviado_por_contato' => '1999' ] ) );
		$this->assertNotWPError( $r );
		$this->assertArrayNotHasKey( 'enviado_por_nome', $r['campos'] );
		$this->assertArrayNotHasKey( 'enviado_por_contato', $r['campos'] );
		foreach ( EventoDados::CAMPOS_PESSOAIS as $chave ) {
			$this->assertArrayNotHasKey( $chave, $r['campos'] );
		}
	}

	// --- Imagens ---------------------------------------------------------------------

	public function test_capa_obrigatoria(): void {
		$r = Envio::enviar( $this->org, $this->dados( [ 'capa_id' => 0 ] ) );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_sem_capa', $r->get_error_code() );
		$this->assertSame( 0, $this->contar( 'agenda_evento' ) );
	}

	public function test_capa_de_outro_usuario_recusada(): void {
		$outro = Fabrica::organizador();
		$capa  = Fabrica::capa( 0, $outro );
		$r     = Envio::enviar( $this->org, $this->dados( [ 'capa_id' => $capa ] ) );
		$this->assertWPError( $r );
		$this->assertSame( 0, $this->contar( 'agenda_evento' ) );
		$this->assertSame( 0, (int) get_post_field( 'post_parent', $capa ) ); // nada foi ligado
		// anexo que não é upload da comunidade (biblioteca) também não
		$bib = self::factory()->attachment->create( [ 'post_mime_type' => 'image/jpeg', 'post_author' => $this->org ] );
		$this->assertWPError( Envio::enviar( $this->org, $this->dados( [ 'capa_id' => $bib ] ) ) );
		// nem um ID que não é anexo
		$this->assertWPError( Envio::enviar( $this->org, $this->dados( [ 'capa_id' => $this->local ] ) ) );
	}

	public function test_galeria_de_outro_usuario_recusada(): void {
		$outro = Fabrica::organizador();
		$alheia = Fabrica::capa( 0, $outro );
		$minha  = Fabrica::capa( 0, $this->org );
		$r      = Envio::enviar( $this->org, $this->dados( [ 'galeria_ids' => [ $minha, $alheia ] ] ) );
		$this->assertWPError( $r );
		$this->assertSame( 0, $this->contar( 'agenda_evento' ) );
		$this->assertNull( get_post( $minha ) ); // a minha foi limpa; a alheia nunca
		$this->assertNotNull( get_post( $alheia ) );
	}

	public function test_imagem_ja_usada_por_outro_evento_recusada(): void {
		$outro_evento = Fabrica::evento( [ 'status' => 'pending' ] );
		$usada        = Fabrica::capa( $outro_evento, $this->org );
		$this->assertWPError( Envio::enviar( $this->org, $this->dados( [ 'capa_id' => $usada ] ) ) );
		$this->assertWPError( Envio::enviar( $this->org, $this->dados( [ 'galeria_ids' => [ $usada ] ] ) ) );
	}

	public function test_galeria_ate_4_sem_repetir_a_capa(): void {
		$g = [];
		for ( $i = 0; $i < 5; $i++ ) {
			$g[] = Fabrica::capa( 0, $this->org );
		}
		$this->assertWPError( Envio::enviar( $this->org, $this->dados( [ 'galeria_ids' => $g ] ) ) );
		$this->assertNull( get_post( $g[0] ) ); // recusado antes de gravar: as imagens recebidas foram limpas
		$g = [];
		for ( $i = 0; $i < 4; $i++ ) {
			$g[] = Fabrica::capa( 0, $this->org );
		}
		$capa = Fabrica::capa( 0, $this->org );
		$this->assertWPError( Envio::enviar( $this->org, $this->dados( [ 'capa_id' => $capa, 'galeria_ids' => [ $capa ] ] ) ) );
		$r = $this->enviar_ok( [ 'galeria_ids' => array_slice( $g, 0, 4 ) ] );
		$this->assertSame( array_slice( $g, 0, 4 ), get_post_meta( $r['evento_id'], '_agenda_galeria', true ) );
		foreach ( array_slice( $g, 0, 4 ) as $anexo ) {
			$this->assertSame( $r['evento_id'], (int) get_post_field( 'post_parent', $anexo ) );
		}
	}

	public function test_capa_pequena_recusada_mesmo_vinda_da_galeria(): void {
		$pequena = Fabrica::capa( 0, $this->org );
		update_post_meta( $pequena, '_wp_attachment_metadata', [ 'width' => 300, 'height' => 199 ] );
		$this->assertWPError( Envio::enviar( $this->org, $this->dados( [ 'capa_id' => $pequena ] ) ) );
		$this->assertSame( 0, $this->contar( 'agenda_evento' ) );
	}

	public function test_trocar_capa_descarta_a_antiga(): void {
		$r      = $this->enviar_ok();
		$id     = $r['evento_id'];
		$antiga = (int) get_post_thumbnail_id( $id );
		$g_old  = Fabrica::capa( 0, $this->org );
		Envio::enviar( $this->org, $this->dados( [ 'capa_id' => 0, 'galeria_ids' => [ $g_old ] ] ), $id );
		$nova = Fabrica::capa( 0, $this->org );
		$r2   = Envio::enviar( $this->org, $this->dados( [ 'capa_id' => $nova, 'galeria_ids' => [] ] ), $id );
		$this->assertNotWPError( $r2 );
		$this->assertSame( $nova, (int) get_post_thumbnail_id( $id ) );
		$this->assertNull( get_post( $antiga ) );
		$this->assertNull( get_post( $g_old ) ); // saiu da galeria
		$this->assertNotNull( get_post( $nova ) );
		$this->assertSame( $id, (int) get_post_field( 'post_parent', $nova ) );
	}

	public function test_manter_a_capa_atual_sem_reenviar(): void {
		$r    = $this->enviar_ok();
		$capa = (int) get_post_thumbnail_id( $r['evento_id'] );
		$r2   = Envio::enviar( $this->org, $this->dados( [ 'titulo' => 'Novo título', 'capa_id' => 0 ] ), $r['evento_id'] );
		$this->assertNotWPError( $r2 );
		$this->assertSame( $capa, (int) get_post_thumbnail_id( $r['evento_id'] ) );
		$this->assertNotNull( get_post( $capa ) );
		// repetir o ID da capa atual também vale
		$this->assertNotWPError( Envio::enviar( $this->org, $this->dados( [ 'capa_id' => $capa ] ), $r['evento_id'] ) );
		$this->assertNotNull( get_post( $capa ) );
	}

	public function test_trocar_capa_nao_apaga_imagem_usada_por_outro_evento_nem_de_outro_usuario(): void {
		$r       = $this->enviar_ok();
		$id      = $r['evento_id'];
		$antiga  = (int) get_post_thumbnail_id( $id );
		$outro_e = Fabrica::evento( [ 'status' => 'pending' ] );
		update_post_meta( $outro_e, '_thumbnail_id', $antiga ); // um curador a reutilizou em outro evento
		$r2 = Envio::enviar( $this->org, $this->dados( [ 'capa_id' => Fabrica::capa( 0, $this->org ) ] ), $id );
		$this->assertNotWPError( $r2 );
		$this->assertNotNull( get_post( $antiga ) );

		// um curador pôs, pelo painel, o upload de OUTRO organizador como capa: trocar não pode apagá-lo
		$outro_user = Fabrica::organizador();
		$alheia     = Fabrica::capa( 0, $outro_user );
		update_post_meta( $id, '_thumbnail_id', $alheia );
		$r3 = Envio::enviar( $this->org, $this->dados( [ 'capa_id' => Fabrica::capa( 0, $this->org ) ] ), $id );
		$this->assertNotWPError( $r3 );
		$this->assertNotNull( get_post( $alheia ) );
	}

	// --- Cota, trava e dupla submissão --------------------------------------------------

	public function test_limite_diario(): void {
		for ( $i = 1; $i <= 5; $i++ ) {
			$this->enviar_ok( [ 'titulo' => 'Evento ' . $i ] );
		}
		$r = Envio::enviar( $this->org, $this->dados( [ 'titulo' => 'Evento 6' ] ) );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_limite', $r->get_error_code() );
		$this->assertSame( 5, $this->contar( 'agenda_evento' ) );
		$this->assertWPError( Envio::validar( $this->org, $this->dados() ) );
		// o limite é por organizador
		$outro = Fabrica::organizador();
		$this->assertNotWPError( Envio::enviar( $outro, $this->dados( [ 'titulo' => 'Do outro' ], $outro ) ) );
	}

	public function test_envios_invalidos_nao_gastam_cota(): void {
		for ( $i = 0; $i < 8; $i++ ) {
			$this->assertWPError( Envio::enviar( $this->org, $this->dados( [ 'titulo' => '' ] ) ) );
			$this->assertWPError( Envio::enviar( $this->org, $this->dados( [ 'capa_id' => 0 ] ) ) );
		}
		$this->assertTrue( Limite::disponivel( Envio::chave_limite( $this->org ), Envio::maximo_por_dia() ) );
		for ( $i = 1; $i <= 5; $i++ ) {
			$this->enviar_ok( [ 'titulo' => 'Evento ' . $i ] );
		}
		$this->assertSame( 5, $this->contar( 'agenda_evento' ) );
	}

	public function test_editar_nao_gasta_cota(): void {
		$r = $this->enviar_ok();
		for ( $i = 0; $i < 7; $i++ ) {
			$this->assertNotWPError( Envio::enviar( $this->org, $this->dados( [ 'titulo' => 'Edição ' . $i, 'capa_id' => 0 ] ), $r['evento_id'] ) );
		}
		for ( $i = 2; $i <= 5; $i++ ) {
			$this->enviar_ok( [ 'titulo' => 'Evento ' . $i ] );
		}
		$this->assertSame( 5, $this->contar( 'agenda_evento' ) );
	}

	public function test_envio_novo_respeita_a_trava_do_usuario(): void {
		$vistas = [];
		add_filter(
			'agenda_maisblog_trava_obtida',
			static function ( $ok, $chave ) use ( &$vistas ) {
				$vistas[] = $chave;
				return 0 === strpos( $chave, 'envio_' ) ? false : $ok;
			},
			10,
			2
		);
		$dados = $this->dados();
		$r     = Envio::enviar( $this->org, $dados );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_ocupado', $r->get_error_code() );
		$this->assertContains( 'envio_' . $this->org, $vistas );
		$this->assertSame( 0, $this->contar( 'agenda_evento' ) );
		$this->assertTrue( Limite::disponivel( Envio::chave_limite( $this->org ), 1 ) ); // nada gasto
		$this->assertNull( get_post( $dados['capa_id'] ) ); // falha antes de gravar: o Envio limpa as imagens recebidas
		$this->assertSame( [], $this->emails() );
	}

	public function test_cota_e_conferida_de_novo_dentro_da_trava(): void {
		$dados = $this->dados();
		$this->assertNotWPError( Envio::validar( $this->org, $dados ) ); // passou na validação prévia
		for ( $i = 0; $i < 5; $i++ ) { // outra requisição gastou a cota antes de esta pegar a trava
			Limite::consumir( Envio::chave_limite( $this->org ), Envio::maximo_por_dia(), DAY_IN_SECONDS );
		}
		$r = Envio::enviar( $this->org, $dados );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_limite', $r->get_error_code() );
		$this->assertSame( 0, $this->contar( 'agenda_evento' ) );
	}

	public function test_falha_no_fim_desfaz_evento_local_e_cota(): void {
		// a cota só é gasta no fim: se ela falha, nada pode ter ficado para trás
		add_filter(
			'agenda_maisblog_trava_obtida',
			static fn( $ok, $chave ) => 0 === strpos( $chave, 'lim_' ) ? false : $ok,
			10,
			2
		);
		$dados = $this->dados( [ 'local_id' => 0, 'novo_local' => $this->novo_local() ] );
		$r     = Envio::enviar( $this->org, $dados );
		$this->assertWPError( $r );
		$this->assertSame( 0, $this->contar( 'agenda_evento' ) );
		$this->assertSame( 1, $this->contar( 'agenda_local' ) ); // só o local publicado do set_up
		$this->assertSame( [], $this->emails() );
		// as imagens continuam do usuário, soltas, para a tela descartá-las (C1)
		$this->assertNull( get_post( $dados['capa_id'] ) ); // falha antes de gravar: o Envio limpa as imagens recebidas
		remove_all_filters( 'agenda_maisblog_trava_obtida' );
		$this->assertTrue( Limite::disponivel( Envio::chave_limite( $this->org ), 1 ) );
	}

	public function test_falha_nas_ocorrencias_desfaz_tudo(): void {
		add_filter(
			'agenda_maisblog_envio_antes_de_ocorrencias',
			static function () {
				throw new \RuntimeException( 'banco caiu' );
			}
		);
		$dados = $this->dados( [ 'local_id' => 0, 'novo_local' => $this->novo_local() ] );
		$r     = Envio::enviar( $this->org, $dados );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_erro', $r->get_error_code() );
		$this->assertStringNotContainsString( 'banco', $r->get_error_message() ); // nada interno vaza
		$this->assertSame( 0, $this->contar( 'agenda_evento' ) );
		$this->assertSame( 1, $this->contar( 'agenda_local' ) );
		$this->assertNull( get_post( $dados['capa_id'] ) );
		$this->assertTrue( Limite::disponivel( Envio::chave_limite( $this->org ), 1 ) );
		$this->assertSame( [], $this->emails() );
		remove_all_filters( 'agenda_maisblog_envio_antes_de_ocorrencias' );
	}

	public function test_envio_duplicado_devolve_o_mesmo_evento_e_descarta_as_imagens_novas(): void {
		$primeiro = $this->enviar_ok();
		$this->capturar_emails();
		$extra = Fabrica::capa( 0, $this->org );
		$r2    = Envio::enviar( $this->org, $this->dados( [ 'capa_id' => $extra ] ) );
		$this->assertNotWPError( $r2 );
		$this->assertSame( $primeiro['evento_id'], $r2['evento_id'] );
		$this->assertSame( 1, $this->contar( 'agenda_evento' ) );
		$this->assertNull( get_post( $extra ) ); // imagem da segunda requisição apagada
		$this->assertSame( [], $this->emails() ); // sem e-mail repetido
		// outro dia, ou outro título, é outro evento
		$this->enviar_ok( [ 'titulo' => 'Show de Teste 2' ] );
		$this->enviar_ok( [ 'regra' => $this->regra( [ 'data' => wp_date( 'Y-m-d', time() + 11 * DAY_IN_SECONDS ) ] ) ] );
		$this->assertSame( 3, $this->contar( 'agenda_evento' ) );
	}

	public function test_duplicado_so_vale_dentro_da_janela_e_para_o_mesmo_autor(): void {
		$primeiro = $this->enviar_ok();
		update_post_meta( $primeiro['evento_id'], '_agenda_enviado_em', wp_date( 'Y-m-d H:i:s', time() - 3600 ) );
		$r = $this->enviar_ok();
		$this->assertNotSame( $primeiro['evento_id'], $r['evento_id'] );
		$outro = Fabrica::organizador();
		$r3    = Envio::enviar( $outro, $this->dados( [], $outro ) );
		$this->assertNotWPError( $r3 );
		$this->assertNotSame( $r['evento_id'], $r3['evento_id'] );
	}

	// --- Quem pode ------------------------------------------------------------------------

	public function test_bloqueado_nao_envia(): void {
		update_user_meta( $this->org, 'agenda_bloqueado', 1 );
		$r = Envio::enviar( $this->org, $this->dados() );
		$this->assertWPError( $r );
		$this->assertSame( 'Seu cadastro está bloqueado. Fale com a equipe do +blog.', $r->get_error_message() );
		$this->assertSame( 0, $this->contar( 'agenda_evento' ) );
		$this->assertWPError( Envio::validar( $this->org, $this->dados() ) );
	}

	public function test_bloqueado_nao_edita_nem_reenvia(): void {
		$id = $this->pendente();
		update_user_meta( $this->org, 'agenda_bloqueado', 1 );
		$this->assertFalse( Envio::pode_editar( $this->org, $id ) );
		$r = Envio::enviar( $this->org, $this->dados( [ 'titulo' => 'Mudou' ] ), $id );
		$this->assertWPError( $r );
		$this->assertSame( 'Show de Teste', get_post_field( 'post_title', $id ) );
	}

	public function test_quem_nao_e_organizador_nem_equipe_nao_envia(): void {
		$assinante = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		$this->assertWPError( Envio::enviar( $assinante, $this->dados( [], $assinante ) ) );
		$this->assertWPError( Envio::enviar( 0, $this->dados() ) );
		$this->assertWPError( Envio::enviar( 999999, $this->dados() ) );
		$this->assertSame( 0, $this->contar( 'agenda_evento' ) );
	}

	public function test_perfil_incompleto_nao_envia(): void {
		$sem = Fabrica::organizador( [], false );
		$r   = Envio::enviar( $sem, $this->dados( [], $sem ) );
		$this->assertWPError( $r );
		$this->assertSame( 0, $this->contar( 'agenda_evento' ) );
	}

	public function test_conta_da_equipe_envia_como_organizador_e_o_pago_fica_com_o_dono(): void {
		$r = Envio::enviar( $this->curador, $this->dados( [ 'gratuito' => '0', 'preco' => 'R$ 5' ], $this->curador ) );
		$this->assertNotWPError( $r );
		$id = $r['evento_id'];
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertSame( 'organizador', get_post_meta( $id, '_agenda_origem', true ) );
		$this->assertTrue( Patrocinio::restrito( $id ) );
		$this->assertFalse( Patrocinio::pode_ver( $this->curador, $id ) ); // nem quem enviou aprova o próprio pago
	}

	public function test_editar_submissao_de_outro_recusado(): void {
		$id    = $this->pendente();
		$outro = Fabrica::organizador();
		$r     = Envio::enviar( $outro, $this->dados( [ 'titulo' => 'Sequestrado' ], $outro ), $id );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_nao_encontrado', $r->get_error_code() );
		$this->assertSame( 'Show de Teste', get_post_field( 'post_title', $id ) );
		$this->assertSame( $this->org, (int) get_post_field( 'post_author', $id ) );
		$this->assertFalse( Envio::pode_editar( $outro, $id ) );
		// a resposta é igual à de um evento que não existe
		$inexistente = Envio::enviar( $outro, $this->dados( [], $outro ), 999999 );
		$this->assertSame( $inexistente->get_error_code(), $r->get_error_code() );
		$this->assertSame( $inexistente->get_error_message(), $r->get_error_message() );
		$this->assertWPError( Envio::validar( $outro, $this->dados( [], $outro ), $id ) );
	}

	public function test_evento_publicado_nao_e_editavel_pelo_organizador(): void {
		$id = $this->pendente();
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] ); // a Guarda mantém pendente; força pelo bypass
		Guarda::publicando_validado( static fn() => wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertFalse( Envio::pode_editar( $this->org, $id ) );
		$r = Envio::enviar( $this->org, $this->dados( [ 'titulo' => 'Mudou', 'gratuito' => '0', 'preco' => 'R$ 1' ] ), $id );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_nao_encontrado', $r->get_error_code() );
		$this->assertSame( 'Show de Teste', get_post_field( 'post_title', $id ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
		foreach ( [ 'future', 'private', 'trash' ] as $status ) {
			wp_update_post( [ 'ID' => $id, 'post_status' => $status ] );
			$this->assertFalse( Envio::pode_editar( $this->org, $id ), $status );
		}
	}

	public function test_evento_de_curador_nao_e_editavel_pelo_formulario(): void {
		$id = Fabrica::evento( [ 'status' => 'draft' ] );
		wp_update_post( [ 'ID' => $id, 'post_author' => $this->curador ] );
		$this->assertSame( 'curador', Guarda::origem( $id ) );
		$this->assertFalse( Envio::pode_editar( $this->curador, $id ) );
		$this->assertWPError( Envio::enviar( $this->curador, $this->dados( [ 'gratuito' => '0', 'preco' => 'R$ 1' ], $this->curador ), $id ) );
	}

	public function test_flag_envio_nao_vale_fora_do_envio(): void {
		$r  = $this->enviar_ok();
		$id = $r['evento_id'];
		Guarda::publicando_validado( static fn() => wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] ) );
		// edição de um curador comum sobre o evento no ar: o contexto da Guarda não carrega 'envio'
		$ctx = Guarda::contexto_validacao( $id );
		$this->assertArrayNotHasKey( 'envio', $ctx );
		$campos = EventoDados::normalizar( $this->dados( [ 'gratuito' => '0', 'preco' => 'R$ 9' ] ) );
		$e      = EventoDados::validar( $id, $campos, $this->curador, $ctx + [ 'capa_id' => (int) get_post_thumbnail_id( $id ) ] );
		$this->assertWPError( $e );
		$this->assertSame( 'agenda_pago_sem_permissao', $e->get_error_code() );
		// e o Envio nem chega a validar: publicado não passa por ele
		$this->assertWPError( Envio::enviar( $this->org, $this->dados( [ 'gratuito' => '0', 'preco' => 'R$ 9' ] ), $id ) );
		$this->assertTrue( (bool) get_post_meta( $id, '_agenda_gratuito', true ) );
	}

	public function test_honeypot_recusa_e_nao_cria(): void {
		$r = Envio::enviar( $this->org, $this->dados( [ 'agenda_url_extra' => 'http://spam.example' ] ) );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_robo', $r->get_error_code() );
		$this->assertTrue( Envio::e_robo( [ 'agenda_url_extra' => 'x' ] ) );
		$this->assertFalse( Envio::e_robo( [ 'agenda_url_extra' => '' ] ) );
		$this->assertFalse( Envio::e_robo( [] ) );
		$this->assertSame( 0, $this->contar( 'agenda_evento' ) );
		$this->assertTrue( Limite::disponivel( Envio::chave_limite( $this->org ), 1 ) );
	}

	// --- Edição ----------------------------------------------------------------------------------

	public function test_editar_pendente_no_lugar_muda_a_versao(): void {
		$id    = $this->pendente();
		$antes = EventoDados::versao( $id );
		$r     = Envio::enviar( $this->org, $this->dados( [ 'titulo' => 'Título novo', 'descricao' => 'Outra', 'capa_id' => 0 ] ), $id );
		$this->assertNotWPError( $r );
		$this->assertSame( [ 'evento_id' => $id, 'resultado' => 'atualizado' ], $r );
		$this->assertSame( 'Título novo', get_post_field( 'post_title', $id ) );
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertNotSame( $antes, EventoDados::versao( $id ) );
		$this->assertSame( [], $this->emails() ); // atualizar não avisa de novo
		$this->assertSame( 1, $this->contar( 'agenda_evento' ) );
		$this->assertSame( 'atualizado', Log::da_entidade( 'evento', $id )[0]->acao );
	}

	/** Revisão final do Plano 2: o "antes" era lido depois de gravar título/descrição, que nunca entravam no log. */
	public function test_log_da_edicao_lista_titulo_e_descricao_alterados(): void {
		$id = $this->pendente();
		$this->assertNotWPError( Envio::enviar( $this->org, $this->dados( [ 'titulo' => 'Título novo', 'descricao' => 'Outra', 'capa_id' => 0 ] ), $id ) );
		$dados = Log::da_entidade( 'evento', $id )[0]->dados;
		$this->assertContains( 'titulo', $dados['campos'] );
		$this->assertContains( 'descricao', $dados['campos'] );
	}

	public function test_pedido_de_patrocinio_so_vale_no_envio_e_a_edicao_o_ignora(): void {
		// pedido feito no envio: uma edição que não traz o campo (checkbox ausente) NÃO o apaga
		$r  = $this->enviar_ok( [ 'pediu_patrocinio' => '1' ] );
		$id = $r['evento_id'];
		$this->assertNotWPError( Envio::enviar( $this->org, $this->dados( [ 'capa_id' => 0, 'titulo' => 'Editado' ] ), $id ) );
		$this->assertSame( '1', (string) get_post_meta( $id, '_agenda_pediu_patrocinio', true ) );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ) );
		// e a edição não consegue ligar o pedido num evento que nasceu sem ele
		$id2 = $this->pendente();
		Envio::enviar( $this->org, $this->dados( [ 'pediu_patrocinio' => '1', 'capa_id' => 0, 'titulo' => 'Outro editado' ] ), $id2 );
		$this->assertSame( '', (string) get_post_meta( $id2, '_agenda_pediu_patrocinio', true ) );
		$this->assertSame( '0', get_post_meta( $id2, '_agenda_restrito', true ) );
	}

	public function test_promover_imagem_pequena_da_galeria_a_capa_e_recusado(): void {
		$pequena = Fabrica::capa( 0, $this->org );
		update_post_meta( $pequena, '_wp_attachment_metadata', [ 'width' => 300, 'height' => 199 ] );
		$r  = $this->enviar_ok( [ 'galeria_ids' => [ $pequena ] ] ); // na galeria qualquer tamanho vale
		$id = $r['evento_id'];
		$capa_antes = (int) get_post_thumbnail_id( $id );
		$e = Envio::enviar( $this->org, $this->dados( [ 'capa_id' => $pequena, 'galeria_ids' => [] ] ), $id );
		$this->assertWPError( $e );
		$this->assertSame( 'agenda_capa_pequena', $e->get_error_code() );
		$this->assertSame( $capa_antes, (int) get_post_thumbnail_id( $id ) );
		$this->assertNotNull( get_post( $pequena ) ); // é do evento: a falha não a apaga
	}

	public function test_limite_da_requisicao_e_filtravel(): void {
		$this->assertFalse( Envio::requisicao_cabe( 40 * MB_IN_BYTES, 0 ) );
		add_filter( 'agenda_maisblog_envio_max_requisicao', static fn() => 50 * MB_IN_BYTES );
		$this->assertTrue( Envio::requisicao_cabe( 40 * MB_IN_BYTES, 0 ) );
		remove_all_filters( 'agenda_maisblog_envio_max_requisicao' );
		$this->assertFalse( Envio::requisicao_cabe( 40 * MB_IN_BYTES, 0 ) );
	}

	// --- Contrato de limpeza das imagens (fix round 1) -------------------------------------------

	public function test_descartar_soltas_so_apaga_upload_proprio_e_sem_evento(): void {
		$outro  = Fabrica::organizador();
		$minha  = Fabrica::capa( 0, $this->org );
		$alheia = Fabrica::capa( 0, $outro );
		$evento = Fabrica::evento( [ 'status' => 'pending' ] );
		$presa  = Fabrica::capa( $evento, $this->org ); // minha, mas já ligada a um evento
		$bib    = self::factory()->attachment->create( [ 'post_mime_type' => 'image/jpeg', 'post_author' => $this->org ] );
		$n      = Envio::descartar_soltas( $this->org, [ $minha, $alheia, $presa, $bib, $this->local, 0, 999999, $minha ] );
		$this->assertSame( 1, $n );
		$this->assertNull( get_post( $minha ) );
		foreach ( [ $alheia, $presa, $bib, $this->local ] as $id ) {
			$this->assertNotNull( get_post( $id ), (string) $id );
		}
	}

	public function test_falha_antes_de_gravar_limpa_as_imagens_recebidas_mas_nao_as_do_evento(): void {
		$g1  = Fabrica::capa( 0, $this->org );
		$r   = $this->enviar_ok( [ 'galeria_ids' => [ $g1 ] ] );
		$id  = $r['evento_id'];
		$capa_atual = (int) get_post_thumbnail_id( $id );
		$nova_capa  = Fabrica::capa( 0, $this->org );
		$nova_gal   = Fabrica::capa( 0, $this->org );
		$e = Envio::enviar( $this->org, $this->dados( [ 'titulo' => '', 'capa_id' => $nova_capa, 'galeria_ids' => [ $g1, $nova_gal ] ] ), $id );
		$this->assertWPError( $e );
		$this->assertNull( get_post( $nova_capa ) );
		$this->assertNull( get_post( $nova_gal ) );
		$this->assertNotNull( get_post( $capa_atual ) ); // as do evento ficam
		$this->assertNotNull( get_post( $g1 ) );
		$this->assertSame( $capa_atual, (int) get_post_thumbnail_id( $id ) );
	}

	public function test_email_que_lanca_nao_vira_falha_depois_de_gravar(): void {
		$log_antigo = ini_get( 'error_log' );
		$log_teste  = sys_get_temp_dir() . '/agtest-errlog-' . wp_generate_password( 8, false ) . '.log';
		ini_set( 'error_log', $log_teste ); // o erro_log do passo guardado não polui a saída dos testes
		add_filter(
			'pre_wp_mail',
			static function () {
				throw new \RuntimeException( 'smtp caiu' );
			},
			5
		);
		$dados = $this->dados();
		$r     = Envio::enviar( $this->org, $dados );
		$this->assertNotWPError( $r );
		$id = $r['evento_id'];
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertSame( $dados['capa_id'], (int) get_post_thumbnail_id( $id ) );
		$this->assertNotNull( get_post( $dados['capa_id'] ) );
		$this->assertCount( 1, Ocorrencias::do_evento( $id ) );
		$this->assertSame( 'enviado', Log::da_entidade( 'evento', $id )[0]->acao );
		// a cota foi gasta (o envio existe) e o reenvio logo em seguida devolve o mesmo evento
		$r2 = Envio::enviar( $this->org, $this->dados() );
		$this->assertSame( $id, $r2['evento_id'] );
		// reenvio de rejeitado: mesma garantia
		wp_update_post( [ 'ID' => $id, 'post_status' => 'agenda_rejeitado' ] );
		$r3 = Envio::enviar( $this->org, $this->dados( [ 'capa_id' => 0 ] ), $id );
		$this->assertNotWPError( $r3 );
		$this->assertSame( 'reenviado', $r3['resultado'] );
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertStringContainsString( 'RuntimeException', (string) file_get_contents( $log_teste ) );
		$this->assertStringNotContainsString( 'smtp caiu', (string) file_get_contents( $log_teste ) ); // só a classe, nunca a mensagem
		ini_set( 'error_log', (string) $log_antigo );
		@unlink( $log_teste );
	}

	public function test_emails_saem_depois_de_soltar_a_trava(): void {
		global $wpdb;
		$livre = [];
		$nome  = \MaisBlog\Agenda\Trava::nome( 'envio_' . $this->org );
		add_filter(
			'pre_wp_mail',
			function ( $retorno ) use ( &$livre, $wpdb, $nome ) {
				$livre[] = null === $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK( %s )', $nome ) );
				return true;
			},
			5
		);
		$this->enviar_ok();
		$this->assertNotEmpty( $livre );
		$this->assertNotContains( false, $livre ); // nenhum e-mail foi enviado com a trava do usuário presa
		// e reenviar um rejeitado: trava do evento
		$id = $this->pendente();
		wp_update_post( [ 'ID' => $id, 'post_status' => 'agenda_rejeitado' ] );
		$livre = [];
		$nome  = \MaisBlog\Agenda\Trava::nome( 'evento_' . $id );
		add_filter(
			'pre_wp_mail',
			function () use ( &$livre, $wpdb, &$nome ) {
				$livre[] = null === $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK( %s )', $nome ) );
				return true;
			},
			5
		);
		Envio::enviar( $this->org, $this->dados( [ 'capa_id' => 0 ] ), $id );
		$this->assertNotEmpty( $livre );
		$this->assertNotContains( false, $livre );
	}


	public function test_edicao_pode_mudar_para_pago_e_vira_restrito(): void {
		$id = $this->pendente();
		$r  = Envio::enviar( $this->org, $this->dados( [ 'gratuito' => '0', 'preco' => 'R$ 30', 'capa_id' => 0 ] ), $id );
		$this->assertNotWPError( $r );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_restrito', true ) );
	}

	public function test_reenviar_rejeitado_volta_para_pendente(): void {
		$id = $this->pendente();
		wp_update_post( [ 'ID' => $id, 'post_status' => 'agenda_rejeitado' ] );
		update_post_meta( $id, '_agenda_motivo_rejeicao', 'Faltou a data.' );
		update_post_meta( $id, '_agenda_enviado_em', '2020-01-01 10:00:00' );
		$this->assertTrue( Envio::pode_editar( $this->org, $id ) );
		$r = Envio::enviar( $this->org, $this->dados( [ 'titulo' => 'Corrigido', 'capa_id' => 0 ] ), $id );
		$this->assertNotWPError( $r );
		$this->assertSame( [ 'evento_id' => $id, 'resultado' => 'reenviado' ], $r );
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertNotSame( '2020-01-01 10:00:00', get_post_meta( $id, '_agenda_enviado_em', true ) );
		$this->assertSame( '', (string) get_post_meta( $id, '_agenda_motivo_rejeicao', true ) );
		$this->assertSame( 'reenviado', Log::da_entidade( 'evento', $id )[0]->acao );
		$this->assertNotEmpty( $this->emails() ); // avisos de evento novo
		$this->assertContains( strtolower( get_userdata( $this->org )->user_email ), $this->para( $this->emails() ) );
	}

	public function test_reenviar_rascunho_do_organizador(): void {
		$id = $this->pendente();
		wp_update_post( [ 'ID' => $id, 'post_status' => 'draft' ] );
		$r = Envio::enviar( $this->org, $this->dados( [ 'capa_id' => 0 ] ), $id );
		$this->assertSame( 'reenviado', $r['resultado'] );
		$this->assertSame( 'pending', get_post_status( $id ) );
	}

	public function test_escrita_do_organizador_respeita_a_trava(): void {
		$id    = $this->pendente();
		$versao = EventoDados::versao( $id );
		$chaves = [];
		add_filter(
			'agenda_maisblog_trava_obtida',
			static function ( $ok, $chave ) use ( &$chaves, $id ) {
				$chaves[] = $chave;
				return 'evento_' . $id === $chave ? false : $ok;
			},
			10,
			2
		);
		$r = Envio::enviar( $this->org, $this->dados( [ 'titulo' => 'Mudou na hora errada' ] ), $id );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_ocupado', $r->get_error_code() );
		$this->assertContains( 'evento_' . $id, $chaves ); // a MESMA chave que a curadoria usa
		$this->assertSame( 'Show de Teste', get_post_field( 'post_title', $id ) );
		$this->assertSame( $versao, EventoDados::versao( $id ) );
	}

	// --- Avisos e log ----------------------------------------------------------------------------------

	public function test_emails_recebido_e_curadores(): void {
		$r = $this->enviar_ok();
		$this->assertSame( 1, count( array_keys( $this->para( $this->emails() ), strtolower( get_userdata( $this->org )->user_email ), true ) ) );
		$destinos = $this->para( $this->emails() );
		$this->assertContains( 'curador-envio@example.org', $destinos );
		$this->assertContains( 'dono-envio@example.org', $destinos );
		$assuntos = array_column( $this->emails(), 'subject' );
		$this->assertContains( 'Recebemos o seu evento', $assuntos );
		$this->assertNotEmpty( array_filter( $assuntos, static fn( $a ) => 0 === strpos( $a, 'Novo evento para revisar' ) ) );
		foreach ( $this->emails() as $e ) {
			$this->assertCount( 1, $e['to'] ); // um wp_mail por destinatário
		}
		$this->assertSame( 'pending', get_post_status( $r['evento_id'] ) );
	}

	public function test_pediu_patrocinio_avisa_so_o_dono(): void {
		$this->enviar_ok( [ 'pediu_patrocinio' => '1' ] );
		$destinos = $this->para( $this->emails() );
		$this->assertContains( 'dono-envio@example.org', $destinos );
		$this->assertContains( strtolower( get_userdata( $this->org )->user_email ), $destinos );
		$this->assertNotContains( 'curador-envio@example.org', $destinos );
		$this->assertCount( 2, $destinos ); // organizador + dono
	}

	public function test_pago_da_comunidade_avisa_so_o_dono_e_o_curador_nao_ve(): void {
		$r = $this->enviar_ok( [ 'gratuito' => '0', 'preco' => 'R$ 20' ] );
		$destinos = $this->para( $this->emails() );
		$this->assertNotContains( 'curador-envio@example.org', $destinos );
		$this->assertContains( 'dono-envio@example.org', $destinos );
		$this->assertFalse( Patrocinio::pode_ver( $this->curador, $r['evento_id'] ) );
		$this->assertTrue( Patrocinio::pode_ver( $this->dono, $r['evento_id'] ) );
	}

	public function test_log_sem_dados_pessoais(): void {
		$r  = $this->enviar_ok( [ 'local_id' => 0, 'novo_local' => $this->novo_local( [ 'nome' => 'Casa Sigilosa' ] ), 'titulo' => 'Título Secreto XYZ', 'instagram' => '@perfilxyz' ] );
		$id = $r['evento_id'];
		Envio::enviar( $this->org, $this->dados( [ 'titulo' => 'Título Secreto XYZ 2', 'capa_id' => 0 ] ), $id );
		$lid = (int) get_post_meta( $id, '_agenda_local_id', true );
		$org = get_userdata( $this->org );
		$json = wp_json_encode( array_merge( Log::da_entidade( 'evento', $id ), Log::da_entidade( 'local', $lid ) ) );
		$this->assertNotEmpty( Log::da_entidade( 'evento', $id ) );
		foreach ( [ 'Título Secreto', 'Casa Sigilosa', 'perfilxyz', $org->user_email, '19999998888', 'Organizadora Teste', 'Rua das Flores' ] as $proibido ) {
			$this->assertStringNotContainsString( $proibido, (string) $json, $proibido );
		}
		$acoes = array_column( Log::da_entidade( 'evento', $id ), 'acao' );
		$this->assertContains( 'enviado', $acoes );
		$this->assertContains( 'atualizado', $acoes );
		$this->assertSame( $this->org, (int) Log::da_entidade( 'evento', $id )[0]->ator_user_id );
	}

	// --- Tamanho da requisição (Task 9: total por requisição) -------------------------------------------

	public function test_tamanho_da_requisicao(): void {
		$this->assertTrue( Envio::requisicao_cabe( 0, 0 ) );
		$this->assertTrue( Envio::requisicao_cabe( 20 * MB_IN_BYTES, 0 ) );
		$this->assertTrue( Envio::requisicao_cabe( 25 * MB_IN_BYTES, 0 ) ); // 5 arquivos de 5 MB
		$this->assertFalse( Envio::requisicao_cabe( 27 * MB_IN_BYTES, 0 ) ); // acima de 25 MB + campos
		$this->assertTrue( Envio::requisicao_cabe( 8 * MB_IN_BYTES, 10 * MB_IN_BYTES ) );
		$this->assertFalse( Envio::requisicao_cabe( 12 * MB_IN_BYTES, 10 * MB_IN_BYTES ) ); // passa do post_max_size
		$this->assertFalse( Envio::requisicao_cabe( -1, 0 ) );
	}

	public function test_upload_usado_aqui_e_o_da_comunidade(): void {
		$capa = Fabrica::capa( 0, $this->org );
		$this->assertTrue( Upload::pertence( $capa, $this->org ) );
	}
}
