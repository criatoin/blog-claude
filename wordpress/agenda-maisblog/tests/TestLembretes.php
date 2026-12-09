<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Cron;
use MaisBlog\Agenda\Lembretes;

/**
 * Lembrete diário de pendentes (Task 16): um e-mail consolidado por curador, restrito só para o dono.
 */
final class TestLembretes extends AgendaTestCase {

	private int $curador;
	private int $dono;
	private string $admin_padrao;

	public function set_up(): void {
		parent::set_up();
		$this->capturar_emails();
		delete_option( Lembretes::OPCAO_DIA );
		$this->admin_padrao = strtolower( get_userdata( 1 )->user_email ); // o administrador padrão também cura
		$this->curador      = self::factory()->user->create( [ 'role' => 'agenda_curador', 'user_email' => 'curador-lembrete@example.org' ] );
		$this->dono         = self::factory()->user->create( [ 'role' => 'administrator', 'user_email' => 'dono-lembrete@example.org' ] );
		( new \WP_User( $this->dono ) )->add_cap( 'agenda_patrocinio' );
	}

	private function agora( string $quando = '2026-12-10 12:00:00' ): \DateTimeImmutable {
		return new \DateTimeImmutable( $quando, wp_timezone() );
	}

	/** Evento pendente; $enviado_em = valor de _agenda_enviado_em (null = sem a meta). */
	private function pendente( string $titulo, ?string $enviado_em, bool $restrito = false, string $status = 'pending' ): int {
		$id = Fabrica::evento( [ 'titulo' => $titulo, 'status' => $status ] );
		update_post_meta( $id, '_agenda_origem', 'organizador' );
		if ( null !== $enviado_em ) {
			update_post_meta( $id, '_agenda_enviado_em', $enviado_em );
		}
		if ( $restrito ) {
			update_post_meta( $id, '_agenda_pediu_patrocinio', true );
		}
		return $id;
	}

	private function destinos(): array {
		$todos = $this->emails();
		return $todos ? array_merge( ...array_column( $todos, 'to' ) ) : [];
	}

	public function test_sem_pendentes_nao_envia(): void {
		$this->assertSame( 0, Lembretes::enviar( $this->agora() ) );
		$this->assertCount( 0, $this->emails() );
	}

	public function test_pendente_ha_mais_de_2_dias_envia_consolidado(): void {
		$this->pendente( 'Show Antigo Um', '2026-12-07 10:00:00' );
		$this->pendente( 'Show Antigo Dois', '2026-12-06 10:00:00' );
		$this->assertSame( 3, Lembretes::enviar( $this->agora() ) ); // admin padrão, curador e dono: um e-mail cada
		$this->assertCount( 3, $this->emails() );
		$this->assertEqualsCanonicalizing( [ $this->admin_padrao, 'curador-lembrete@example.org', 'dono-lembrete@example.org' ], array_map( 'strtolower', $this->destinos() ) );
		foreach ( $this->emails() as $e ) {
			$this->assertSame( 'Eventos aguardando revisão', $e['subject'] );
			$this->assertStringContainsString( 'Show Antigo Um', $e['message'] );
			$this->assertStringContainsString( 'Show Antigo Dois', $e['message'] );
		}
	}

	public function test_reenviado_recente_nao_entra(): void {
		// criado há muito tempo, mas reenviado há 1 dia: vale o envio mais recente
		$id = $this->pendente( 'Reenviado Ontem', '2026-12-09 10:00:00' );
		wp_update_post( [ 'ID' => $id, 'post_date' => '2026-11-01 10:00:00', 'post_date_gmt' => '2026-11-01 10:00:00', 'edit_date' => true ] ); // edit_date: pendente tem data flutuante, sem ele o WP grava "agora"
		$this->assertSame( 0, Lembretes::enviar( $this->agora() ) );
		$this->assertCount( 0, $this->emails() );
	}

	public function test_sem_data_de_envio_usa_a_data_do_post(): void {
		$id = $this->pendente( 'Sem Meta Antigo', null );
		wp_update_post( [ 'ID' => $id, 'post_date' => '2026-12-01 10:00:00', 'post_date_gmt' => '2026-12-01 10:00:00', 'edit_date' => true ] ); // edit_date: idem (o teste dependia do relógio real)
		$this->assertGreaterThan( 0, Lembretes::enviar( $this->agora() ) );
		$this->assertStringContainsString( 'Sem Meta Antigo', $this->emails()[0]['message'] );
	}

	public function test_so_pendentes_entram(): void {
		$this->pendente( 'No Ar Antigo', '2026-12-01 10:00:00', false, 'publish' );
		$this->pendente( 'Rascunho Antigo', '2026-12-01 10:00:00', false, 'draft' );
		$this->pendente( 'Rejeitado Antigo', '2026-12-01 10:00:00', false, 'agenda_rejeitado' );
		$this->assertSame( 0, Lembretes::enviar( $this->agora() ) );
	}

	public function test_uma_vez_por_dia(): void {
		$this->pendente( 'Show Antigo', '2026-12-01 10:00:00' );
		$this->assertSame( 3, Lembretes::enviar( $this->agora() ) );
		$this->assertSame( 0, Lembretes::enviar( $this->agora( '2026-12-10 18:00:00' ) ) );
		$this->assertCount( 3, $this->emails() );
		$this->assertSame( 3, Lembretes::enviar( $this->agora( '2026-12-11 08:00:00' ) ) ); // outro dia
		$this->assertCount( 6, $this->emails() );
	}

	public function test_dia_e_reivindicado_atomicamente_mesmo_com_cache_velho(): void {
		$this->assertTrue( Lembretes::reivindicar( '2026-12-10' ) );
		// um segundo processo com o cache de opções desatualizado não pode reivindicar o mesmo dia
		wp_cache_delete( Lembretes::OPCAO_DIA, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$obsoleto = static fn() => '2026-12-09'; // leitura obsoleta: este processo ainda vê o dia anterior
		add_filter( 'pre_option_' . Lembretes::OPCAO_DIA, $obsoleto );
		$this->assertFalse( Lembretes::reivindicar( '2026-12-10' ) );
		remove_filter( 'pre_option_' . Lembretes::OPCAO_DIA, $obsoleto );
		$this->assertTrue( Lembretes::reivindicar( '2026-12-11' ) ); // outro dia
		$this->assertSame( '2026-12-11', get_option( Lembretes::OPCAO_DIA ) );
	}

	public function test_restrito_so_no_lembrete_do_dono(): void {
		$this->pendente( 'Patrocinado Secreto', '2026-12-01 10:00:00', true );
		$this->assertSame( 1, Lembretes::enviar( $this->agora() ) );
		$this->assertSame( [ 'dono-lembrete@example.org' ], array_map( 'strtolower', $this->destinos() ) );
		$this->assertStringContainsString( 'Patrocinado Secreto', $this->emails()[0]['message'] );
	}

	public function test_lembrete_nunca_conta_restrito_para_nao_dono(): void {
		$this->pendente( 'Aberto Comum', '2026-12-01 10:00:00' );
		$this->pendente( 'Patrocinado Secreto', '2026-12-01 10:00:00', true );
		$this->assertSame( 3, Lembretes::enviar( $this->agora() ) );
		foreach ( $this->emails() as $e ) {
			$para_dono = 'dono-lembrete@example.org' === strtolower( $e['to'][0] );
			$this->assertStringContainsString( 'Aberto Comum', $e['message'] );
			if ( $para_dono ) {
				$this->assertStringContainsString( 'Patrocinado Secreto', $e['message'] );
			} else {
				$this->assertStringNotContainsString( 'Patrocinado Secreto', $e['message'] );
				$this->assertSame( 1, substr_count( $e['message'], 'Aberto Comum' ) ); // só um item na lista
			}
		}
	}

	public function test_rodar_chama_lembrete_mesmo_se_executar_falhar(): void {
		$this->pendente( 'Show Antigo', wp_date( 'Y-m-d H:i:s', time() - 5 * DAY_IN_SECONDS ) );
		$arquivo = tempnam( sys_get_temp_dir(), 'cronlog' );
		$antigo  = ini_set( 'error_log', $arquivo );
		$falha   = static function () {
			throw new \RuntimeException( 'falha forcada' );
		};
		add_action( 'agenda_maisblog_cron_executando', $falha );
		try {
			Cron::rodar();
		} finally {
			remove_action( 'agenda_maisblog_cron_executando', $falha );
			ini_set( 'error_log', (string) $antigo );
			unlink( $arquivo );
		}
		$this->assertGreaterThan( 0, count( $this->emails() ) );
	}

	public function test_falha_no_lembrete_nao_impede_a_limpeza(): void {
		global $wpdb;
		$org = Fabrica::organizador();
		update_user_meta( $org, 'agenda_pre_criado', 1 );
		$wpdb->update( $wpdb->users, [ 'user_registered' => gmdate( 'Y-m-d H:i:s', time() - 9 * DAY_IN_SECONDS ) ], [ 'ID' => $org ] );
		clean_user_cache( $org );
		$this->pendente( 'Show Antigo', wp_date( 'Y-m-d H:i:s', time() - 5 * DAY_IN_SECONDS ) );
		$arquivo = tempnam( sys_get_temp_dir(), 'cronlog' );
		$antigo  = ini_set( 'error_log', $arquivo );
		$falha   = static function () {
			throw new \RuntimeException( 'falha no e-mail' );
		};
		add_filter( 'pre_wp_mail', $falha, 5 );
		try {
			Cron::rodar();
		} finally {
			remove_filter( 'pre_wp_mail', $falha, 5 );
			ini_set( 'error_log', (string) $antigo );
			unlink( $arquivo );
		}
		$this->assertFalse( get_userdata( $org ) );
	}
}
