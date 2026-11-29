<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Cron;
use MaisBlog\Agenda\Instalador;
use MaisBlog\Agenda\Log;
use MaisBlog\Agenda\Ocorrencias;

class TestCron extends AgendaTestCase {

	private function agora( string $quando = '2026-12-10 12:00:00' ): \DateTimeImmutable {
		return new \DateTimeImmutable( $quando, wp_timezone() );
	}

	private function evento_com_fim( string $fim, array $args = [] ): int {
		$id = Fabrica::evento( $args );
		Ocorrencias::sincronizar( $id, [ [ 'inicio' => substr( $fim, 0, 10 ) . ' 00:00:00', 'fim' => $fim ] ] );
		return $id;
	}

	private function logs( int $id, string $acao ): int {
		return count( array_filter( Log::da_entidade( 'evento', $id ), static fn( $l ) => $l->acao === $acao ) );
	}

	/** Quantos eventos agendados existem para o hook diário. */
	private function agendados(): int {
		$n = 0;
		foreach ( (array) _get_cron_array() as $hooks ) {
			if ( isset( $hooks['agenda_maisblog_diario'] ) ) {
				$n += count( $hooks['agenda_maisblog_diario'] );
			}
		}
		return $n;
	}

	public function test_encerra_passado_nao_futuro(): void {
		$passado = $this->evento_com_fim( '2026-12-05 22:00:00' );
		$futuro  = $this->evento_com_fim( '2026-12-20 22:00:00' );
		$this->assertSame( 1, Cron::executar( $this->agora() ) );
		$this->assertSame( '1', get_post_meta( $passado, '_agenda_encerrado', true ) );
		$this->assertSame( '', get_post_meta( $futuro, '_agenda_encerrado', true ) );
		$l = Log::da_entidade( 'evento', $passado );
		$this->assertSame( 'encerrado', $l[0]->acao );
		$this->assertSame( 0, (int) $l[0]->ator_user_id );
		$this->assertSame( '2026-12-05 22:00:00', $l[0]->dados['ultima_data'] );
	}

	public function test_idempotente(): void {
		$id = $this->evento_com_fim( '2026-12-05 22:00:00' );
		$this->assertSame( 1, Cron::executar( $this->agora() ) );
		$this->assertSame( 0, Cron::executar( $this->agora() ) );
		$this->assertSame( 1, $this->logs( $id, 'encerrado' ) );
	}

	public function test_nao_encerra_pendente_nem_rascunho(): void {
		$p = $this->evento_com_fim( '2026-12-05 22:00:00', [ 'status' => 'pending' ] );
		$d = $this->evento_com_fim( '2026-12-05 22:00:00', [ 'status' => 'draft' ] );
		$this->assertSame( 0, Cron::executar( $this->agora() ) );
		$this->assertSame( '', get_post_meta( $p, '_agenda_encerrado', true ) );
		$this->assertSame( '', get_post_meta( $d, '_agenda_encerrado', true ) );
	}

	public function test_evento_sem_ocorrencias_nao_e_encerrado(): void {
		$id = Fabrica::evento();
		$this->assertSame( 0, Cron::executar( $this->agora() ) );
		$this->assertSame( '', get_post_meta( $id, '_agenda_encerrado', true ) );
		$this->assertSame( 0, $this->logs( $id, 'encerrado' ) );
	}

	public function test_evento_que_termina_agora_mais_um_segundo(): void {
		$igual = $this->evento_com_fim( '2026-12-10 12:00:00' );
		$antes = $this->evento_com_fim( '2026-12-10 11:59:59' );
		$this->assertSame( 1, Cron::executar( $this->agora() ) );
		$this->assertSame( '', get_post_meta( $igual, '_agenda_encerrado', true ) );
		$this->assertSame( '1', get_post_meta( $antes, '_agenda_encerrado', true ) );
	}

	public function test_valor_zero_ou_vazio_conta_como_nao_encerrado(): void {
		$a = $this->evento_com_fim( '2026-12-05 22:00:00' );
		$b = $this->evento_com_fim( '2026-12-05 22:00:00' );
		update_post_meta( $a, '_agenda_encerrado', '0' );
		update_post_meta( $b, '_agenda_encerrado', '' );
		$this->assertSame( 2, Cron::executar( $this->agora() ) );
		$this->assertSame( '1', get_post_meta( $a, '_agenda_encerrado', true ) );
		$this->assertSame( '1', get_post_meta( $b, '_agenda_encerrado', true ) );
	}

	public function test_reabre_quando_ganha_data_futura(): void {
		$id = $this->evento_com_fim( '2026-12-05 22:00:00' );
		Cron::executar( $this->agora() );
		Ocorrencias::sincronizar( $id, [ [ 'inicio' => '2026-12-20 20:00:00', 'fim' => '2026-12-20 22:00:00' ] ] );
		$this->assertSame( 0, Cron::executar( $this->agora() ) );
		$this->assertSame( 1, Cron::$ultimo_reabertos );
		$this->assertSame( '', get_post_meta( $id, '_agenda_encerrado', true ) );
		$this->assertSame( 1, $this->logs( $id, 'reaberto' ) );
		$this->assertSame( 0, Cron::executar( $this->agora() ) );
		$this->assertSame( 0, Cron::$ultimo_reabertos );
		$this->assertSame( 1, $this->logs( $id, 'reaberto' ) );
	}

	public function test_agora_em_utc_e_normalizado_para_fuso_do_site(): void {
		update_option( 'timezone_string', 'America/Sao_Paulo' ); // UTC-3.
		$id  = $this->evento_com_fim( '2026-12-10 10:00:00' ); // 10:00 local = 13:00 UTC.
		$utc = new \DateTimeZone( 'UTC' );
		$this->assertSame( 0, Cron::executar( new \DateTimeImmutable( '2026-12-10 12:00:00', $utc ) ) ); // 09:00 local.
		$this->assertSame( 1, Cron::executar( new \DateTimeImmutable( '2026-12-10 14:00:00', $utc ) ) ); // 11:00 local.
		$this->assertSame( '1', get_post_meta( $id, '_agenda_encerrado', true ) );
	}

	public function test_status_do_post_nao_muda(): void {
		$id = $this->evento_com_fim( '2026-12-05 22:00:00' );
		update_post_meta( $id, '_agenda_validado', 1 );
		$disparos = 0;
		add_action( 'save_post', static function () use ( &$disparos ) { ++$disparos; } );
		add_action( 'transition_post_status', static function () use ( &$disparos ) { ++$disparos; } );
		Cron::executar( $this->agora() );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( '1', get_post_meta( $id, '_agenda_validado', true ) );
		$this->assertSame( 0, $disparos );
	}

	public function test_processa_em_lotes(): void {
		global $wpdb;
		$tabela = Instalador::tabela_ocorrencias();
		$ids    = [];
		for ( $i = 0; $i < Cron::LOTE + 1; $i++ ) {
			$ids[] = Fabrica::evento();
		}
		$valores = [];
		foreach ( $ids as $id ) {
			$valores[] = $wpdb->prepare( '(%d, %s, %s, 0)', $id, '2026-12-05 20:00:00', '2026-12-05 22:00:00' );
		}
		$wpdb->query( "INSERT INTO {$tabela} (evento_id, inicio, fim, cancelada) VALUES " . implode( ',', $valores ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$this->assertSame( Cron::LOTE + 1, Cron::executar( $this->agora() ) );
		$this->assertSame( '1', get_post_meta( $ids[ Cron::LOTE ], '_agenda_encerrado', true ) );
		$this->assertSame( '1', get_post_meta( $ids[0], '_agenda_encerrado', true ) );
		$this->assertSame( 0, Cron::executar( $this->agora() ) );
	}

	public function test_agendamento_idempotente_e_horario_0300(): void {
		Cron::desagendar();
		Instalador::ativar();
		Instalador::ativar();
		Cron::agendar();
		$ts = wp_next_scheduled( 'agenda_maisblog_diario' );
		$this->assertNotFalse( $ts );
		$this->assertSame( '03:00:00', wp_date( 'H:i:s', $ts, wp_timezone() ) );
		$this->assertGreaterThan( time(), $ts );
		$this->assertLessThanOrEqual( time() + DAY_IN_SECONDS, $ts );
		$this->assertSame( 'daily', wp_get_schedule( 'agenda_maisblog_diario' ) );
		$this->assertSame( 1, $this->agendados() );
	}

	public function test_desagendar_remove(): void {
		Cron::agendar();
		Cron::desagendar();
		$this->assertFalse( wp_next_scheduled( 'agenda_maisblog_diario' ) );
	}

	public function test_garantir_agendamento_recria_se_ausente(): void {
		Cron::desagendar();
		Cron::garantir_agendamento(); // front-end: não agenda.
		$this->assertFalse( wp_next_scheduled( "agenda_maisblog_diario" ) );
		set_current_screen( "dashboard" ); // is_admin() = true.
		Cron::garantir_agendamento();
		$ts = wp_next_scheduled( 'agenda_maisblog_diario' );
		$this->assertNotFalse( $ts );
		Cron::garantir_agendamento();
		$this->assertSame( $ts, wp_next_scheduled( 'agenda_maisblog_diario' ) );
		$this->assertSame( 1, $this->agendados() );
	}

	public function test_hooks_ligados(): void {
		$this->assertNotFalse( has_action( 'agenda_maisblog_diario', [ Cron::class, 'rodar' ] ) );
		$this->assertNotFalse( has_action( 'init', [ Cron::class, 'garantir_agendamento' ] ) );
	}

	public function test_rodar_nao_propaga_excecao(): void {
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
		}
		$this->assertStringContainsString( 'falha forcada', (string) file_get_contents( $arquivo ) );
		unlink( $arquivo );
	}

	public function test_falha_na_gravacao_da_meta_nao_registra_log_e_termina(): void {
		$id = $this->evento_com_fim( '2026-12-05 22:00:00' );
		$falhar = static fn( $nulo, $obj, $chave ) => '_agenda_encerrado' === $chave ? false : $nulo;
		add_filter( 'update_post_metadata', $falhar, 10, 3 );
		$arquivo = tempnam( sys_get_temp_dir(), 'cronlog' );
		$antigo  = ini_set( 'error_log', $arquivo );
		try {
			$this->assertSame( 0, Cron::executar( $this->agora() ) );
		} finally {
			remove_filter( 'update_post_metadata', $falhar, 10 );
			ini_set( 'error_log', (string) $antigo );
			unlink( $arquivo );
		}
		$this->assertSame( 0, $this->logs( $id, 'encerrado' ) );
		$this->assertSame( '', get_post_meta( $id, '_agenda_encerrado', true ) );
	}

	public function test_erro_do_cron_loga_classe_arquivo_e_linha(): void {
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
		}
		$log = (string) file_get_contents( $arquivo );
		unlink( $arquivo );
		$this->assertStringContainsString( 'RuntimeException', $log );
		$this->assertStringContainsString( 'TestCron.php', $log );
	}
}
