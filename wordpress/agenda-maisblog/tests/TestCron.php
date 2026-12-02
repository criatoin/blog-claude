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
		add_filter( 'agenda_maisblog_cron_lote', static fn() => 5 );
		$this->assertSame( 5, Cron::lote() );
		$tabela = Instalador::tabela_ocorrencias();
		$ids    = [];
		for ( $i = 0; $i < 12; $i++ ) {
			$ids[] = Fabrica::evento();
		}
		$valores = [];
		foreach ( $ids as $id ) {
			$valores[] = $wpdb->prepare( '(%d, %s, %s, 0)', $id, '2026-12-05 20:00:00', '2026-12-05 22:00:00' );
		}
		$wpdb->query( "INSERT INTO {$tabela} (evento_id, inicio, fim, cancelada) VALUES " . implode( ',', $valores ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$limites = [];
		$espiao  = static function ( $sql ) use ( &$limites ) {
			if ( false !== strpos( $sql, '_agenda_encerrado' ) && preg_match( '/LIMIT (\d+)\s*$/', $sql, $m ) ) {
				$limites[] = (int) $m[1];
			}
			return $sql;
		};
		add_filter( 'query', $espiao );
		$this->assertSame( 12, Cron::executar( $this->agora() ) ); // 5 + 5 + 2: o lote filtrado vale nas consultas e nos laços
		remove_filter( 'query', $espiao );
		$this->assertNotEmpty( $limites );
		$this->assertSame( [ 5 ], array_values( array_unique( $limites ) ) ); // nenhuma consulta usa o lote padrão
		$this->assertSame( '1', get_post_meta( $ids[11], '_agenda_encerrado', true ) );
		$this->assertSame( '1', get_post_meta( $ids[0], '_agenda_encerrado', true ) );
		$this->assertSame( 0, Cron::executar( $this->agora() ) );

		// reabrir também respeita o lote: todos ganham data futura
		$wpdb->query( "UPDATE {$tabela} SET inicio = '2026-12-20 20:00:00', fim = '2026-12-20 22:00:00'" ); // phpcs:ignore WordPress.DB.PreparedSQL
		Cron::executar( $this->agora() );
		$this->assertSame( 12, Cron::$ultimo_reabertos );
		$this->assertSame( '', get_post_meta( $ids[11], '_agenda_encerrado', true ) );
		remove_all_filters( 'agenda_maisblog_cron_lote' );
	}

	public function test_lote_padrao_e_o_da_constante(): void {
		$this->assertSame( Cron::LOTE, Cron::lote() );
		$this->assertSame( 50, Cron::lote_limpeza() );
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
		$conteudo = (string) file_get_contents( $arquivo );
		$this->assertStringContainsString( 'RuntimeException', $conteudo );
		$this->assertStringNotContainsString( 'falha forcada', $conteudo ); // só classe e local: a mensagem pode carregar dado pessoal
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

	// --- Limpeza: contas pré-criadas e uploads órfãos ---------------------------------------------

	private function envelhecer_usuario( int $id, int $dias ): void {
		global $wpdb;
		$wpdb->update( $wpdb->users, [ 'user_registered' => gmdate( 'Y-m-d H:i:s', time() - $dias * DAY_IN_SECONDS ) ], [ 'ID' => $id ] );
		clean_user_cache( $id );
	}

	private function envelhecer_post( int $id, int $dias ): void {
		global $wpdb;
		$quando = wp_date( 'Y-m-d H:i:s', time() - $dias * DAY_IN_SECONDS );
		$wpdb->update(
			$wpdb->posts,
			[ 'post_date' => $quando, 'post_date_gmt' => get_gmt_from_date( $quando ), 'post_modified' => $quando, 'post_modified_gmt' => get_gmt_from_date( $quando ) ],
			[ 'ID' => $id ]
		);
		clean_post_cache( $id );
	}

	private function pre_criada( int $dias, array $meta = [] ): int {
		$id = Fabrica::organizador( [ 'agenda_pre_criado' => 1 ] + $meta, false );
		$this->envelhecer_usuario( $id, $dias );
		return $id;
	}

	private function agora_real(): \DateTimeImmutable {
		return new \DateTimeImmutable( 'now', wp_timezone() );
	}

	public function test_conta_pre_criada_nunca_confirmada_apagada_apos_7_dias(): void {
		$velha   = $this->pre_criada( 8 );
		$recente = $this->pre_criada( 3 );
		$confirm = $this->pre_criada( 30, [ 'agenda_confirmado_em' => '2026-11-01 10:00:00' ] );
		$this->assertSame( 1, Cron::limpar_contas_pre_criadas( $this->agora_real() ) );
		$this->assertFalse( get_userdata( $velha ) );
		$this->assertNotFalse( get_userdata( $recente ) );
		$this->assertNotFalse( get_userdata( $confirm ) );
		$this->assertSame( 0, Cron::limpar_contas_pre_criadas( $this->agora_real() ) );
	}

	public function test_assinante_preexistente_nunca_apagado(): void {
		$assinante = self::factory()->user->create( [ 'role' => 'subscriber' ] ); // sem agenda_pre_criado
		$this->envelhecer_usuario( $assinante, 400 );
		$equipe = self::factory()->user->create( [ 'role' => 'editor' ] );
		update_user_meta( $equipe, 'agenda_pre_criado', 1 ); // marca residual numa conta da equipe
		$this->envelhecer_usuario( $equipe, 400 );
		// conta de organizador antiga que NÃO foi pré-criada (sem a marca): nunca entra
		$sem_marca = Fabrica::organizador( [], false );
		$this->envelhecer_usuario( $sem_marca, 400 );
		$this->assertSame( 0, Cron::limpar_contas_pre_criadas( $this->agora_real() ) );
		$this->assertNotFalse( get_userdata( $assinante ) );
		$this->assertNotFalse( get_userdata( $equipe ) );
		$this->assertNotFalse( get_userdata( $sem_marca ) );
	}

	public function test_conta_com_post_nao_e_apagada(): void {
		$com_evento = $this->pre_criada( 20 );
		wp_update_post( [ 'ID' => Fabrica::evento( [ 'status' => 'pending' ] ), 'post_author' => $com_evento ] );
		$this->assertSame( 0, Cron::limpar_contas_pre_criadas( $this->agora_real() ) );
		$this->assertNotFalse( get_userdata( $com_evento ) );
	}

	public function test_upload_orfao_apagado_apos_7_dias_e_vinculado_nao(): void {
		$org       = Fabrica::organizador();
		$orfao_old = Fabrica::capa( 0, $org );
		$this->envelhecer_post( $orfao_old, 8 );
		$orfao_new = Fabrica::capa( 0, $org );
		$this->envelhecer_post( $orfao_new, 3 );
		$pendente = Fabrica::evento( [ 'status' => 'pending' ] );
		$no_pend  = Fabrica::capa( $pendente, $org );
		$this->envelhecer_post( $pendente, 30 );
		$this->envelhecer_post( $no_pend, 30 );
		$no_ar     = Fabrica::evento( [ 'status' => 'publish' ] );
		$publicado = Fabrica::capa( $no_ar, $org );
		$this->envelhecer_post( $no_ar, 30 );
		$this->envelhecer_post( $publicado, 30 );
		$this->assertSame( 1, Cron::limpar_uploads_orfaos( $this->agora_real() ) );
		$this->assertNull( get_post( $orfao_old ) );
		$this->assertNotNull( get_post( $orfao_new ) );
		$this->assertNotNull( get_post( $no_pend ) );
		$this->assertNotNull( get_post( $publicado ) );
	}

	public function test_upload_de_rejeitado_apagado_depois_de_7_dias(): void {
		$org      = Fabrica::organizador();
		$rej_old  = Fabrica::evento( [ 'status' => 'agenda_rejeitado' ] );
		$img_old  = Fabrica::capa( $rej_old, $org );
		$rej_new  = Fabrica::evento( [ 'status' => 'agenda_rejeitado' ] );
		$img_new  = Fabrica::capa( $rej_new, $org );
		$lixo     = Fabrica::evento( [ 'status' => 'trash' ] );
		$img_lixo = Fabrica::capa( $lixo, $org );
		$this->envelhecer_post( $rej_old, 8 );
		$this->envelhecer_post( $lixo, 8 );
		$this->envelhecer_post( $img_old, 8 );
		$this->envelhecer_post( $img_lixo, 8 );
		$this->assertSame( 2, Cron::limpar_uploads_orfaos( $this->agora_real() ) );
		$this->assertNull( get_post( $img_old ) );
		$this->assertNull( get_post( $img_lixo ) );
		$this->assertNotNull( get_post( $img_new ) ); // rejeitado há pouco: a imagem fica (privada) para o reenvio
		$this->assertNotNull( get_post( $rej_old ) ); // o evento nunca é tocado
	}

	/** Evento aprovado (anexos `inherit`), com capa e galeria, movido para a lixeira há 8 dias. */
	private function publicado_na_lixeira(): array {
		$org = Fabrica::organizador();
		$ev  = Fabrica::evento( [ 'status' => 'publish' ] );
		$cap = Fabrica::capa( $ev, $org );
		$gal = Fabrica::capa( $ev, $org );
		update_post_meta( $ev, '_thumbnail_id', $cap );
		update_post_meta( $ev, '_agenda_galeria', [ $gal ] );
		foreach ( [ $cap, $gal ] as $a ) {
			wp_update_post( [ 'ID' => $a, 'post_status' => 'inherit' ] );
			$this->envelhecer_post( $a, 8 );
		}
		wp_trash_post( $ev );
		$this->envelhecer_post( $ev, 8 );
		return [ $ev, $cap, $gal ];
	}

	public function test_upload_aprovado_de_evento_na_lixeira_sobrevive_e_restaurar_mantem_a_capa(): void {
		[ $ev, $cap, $gal ] = $this->publicado_na_lixeira();
		$this->assertSame( 0, Cron::limpar_uploads_orfaos( $this->agora_real() ) );
		$this->assertNotNull( get_post( $cap ) );
		$this->assertNotNull( get_post( $gal ) );
		wp_untrash_post( $ev );
		$this->assertSame( $cap, (int) get_post_meta( $ev, '_thumbnail_id', true ) );
		$this->assertSame( [ $gal ], array_map( 'intval', (array) get_post_meta( $ev, '_agenda_galeria', true ) ) );
	}

	public function test_upload_nunca_aprovado_de_rejeitado_e_apagado_e_a_galeria_do_evento_e_podada(): void {
		$org = Fabrica::organizador();
		$ev  = Fabrica::evento( [ 'status' => 'agenda_rejeitado' ] );
		$cap = Fabrica::capa( $ev, $org );
		$g1  = Fabrica::capa( $ev, $org );
		$g2  = Fabrica::capa( $ev, $org );
		update_post_meta( $ev, '_agenda_galeria', [ $g1, $g2 ] );
		foreach ( [ $cap, $g1, $g2 ] as $a ) {
			$this->envelhecer_post( $a, 8 );
		}
		$this->envelhecer_post( $ev, 8 );
		$this->assertSame( 3, Cron::limpar_uploads_orfaos( $this->agora_real() ) );
		$this->assertNull( get_post( $g1 ) );
		$this->assertSame( [], (array) get_post_meta( $ev, '_agenda_galeria', true ) ); // o reenvio não referencia anexo apagado
		$this->assertSame( '', (string) get_post_meta( $ev, '_thumbnail_id', true ) );
	}

	public function test_upload_usado_como_destaque_de_outro_post_sobrevive(): void {
		$org   = Fabrica::organizador();
		$ev    = Fabrica::evento( [ 'status' => 'agenda_rejeitado' ] );
		$img   = Fabrica::capa( $ev, $org );
		$outra = self::factory()->post->create( [ 'post_type' => 'post', 'post_status' => 'publish' ] );
		update_post_meta( $outra, '_thumbnail_id', $img );
		$orfa  = Fabrica::capa( 0, $org );
		$outra2 = self::factory()->post->create( [ 'post_type' => 'post', 'post_status' => 'publish' ] );
		update_post_meta( $outra2, '_agenda_galeria', [ $orfa ] );
		$this->envelhecer_post( $ev, 8 );
		$this->envelhecer_post( $img, 8 );
		$this->envelhecer_post( $orfa, 8 );
		$this->assertSame( 0, Cron::limpar_uploads_orfaos( $this->agora_real() ) );
		$this->assertNotNull( get_post( $img ) );
		$this->assertNotNull( get_post( $orfa ) );
	}

	public function test_conta_que_confirmou_entre_a_consulta_e_o_delete_nao_e_apagada(): void {
		$confirma = $this->pre_criada( 9 );
		$escreve  = $this->pre_criada( 9 );
		$espiao   = function ( $id ) use ( $confirma, $escreve ) {
			if ( (int) $id === $confirma ) {
				update_user_meta( $confirma, 'agenda_confirmado_em', '2026-12-01 10:00:00' );
			}
			if ( (int) $id === $escreve ) {
				wp_update_post( [ 'ID' => Fabrica::evento( [ 'status' => 'pending' ] ), 'post_author' => $escreve ] );
			}
		};
		add_action( 'agenda_maisblog_limpeza_antes_de_apagar_conta', $espiao );
		$this->assertSame( 0, Cron::limpar_contas_pre_criadas( $this->agora_real() ) );
		remove_action( 'agenda_maisblog_limpeza_antes_de_apagar_conta', $espiao );
		$this->assertNotFalse( get_userdata( $confirma ) );
		$this->assertNotFalse( get_userdata( $escreve ) );
	}

	public function test_limpeza_nao_toca_midia_comum(): void {
		$comum = wp_insert_attachment( [ 'post_mime_type' => 'image/jpeg', 'post_title' => 'Logo', 'post_status' => 'inherit' ] );
		update_post_meta( $comum, '_wp_attached_file', '2020/01/logo.jpg' ); // mídia comum tem outras metas, só não a da comunidade
		$this->envelhecer_post( $comum, 400 );
		$rej      =Fabrica::evento( [ 'status' => 'agenda_rejeitado' ] );
		$comum_ev = wp_insert_attachment( [ 'post_mime_type' => 'image/jpeg', 'post_title' => 'Foto da equipe', 'post_status' => 'inherit', 'post_parent' => $rej ] );
		update_post_meta( $comum_ev, '_wp_attached_file', '2020/01/equipe.jpg' );
		$this->envelhecer_post( $rej, 40 );
		$this->envelhecer_post( $comum_ev, 40 );
		$this->assertSame( 0, Cron::limpar_uploads_orfaos( $this->agora_real() ) );
		$this->assertNotNull( get_post( $comum ) );
		$this->assertNotNull( get_post( $comum_ev ) );
	}

	public function test_rotinas_idempotentes_e_em_lotes(): void {
		add_filter( 'agenda_maisblog_limpeza_lote', static fn() => 2 );
		$this->assertSame( 2, Cron::lote_limpeza() );
		$org     = Fabrica::organizador();
		$contas  = [];
		$uploads = [];
		for ( $i = 0; $i < 5; $i++ ) {
			$contas[] = $this->pre_criada( 9 );
			$up       = Fabrica::capa( 0, $org );
			$this->envelhecer_post( $up, 9 );
			$uploads[] = $up;
		}
		$this->assertSame( 5, Cron::limpar_contas_pre_criadas( $this->agora_real() ) );
		$this->assertSame( 5, Cron::limpar_uploads_orfaos( $this->agora_real() ) );
		$this->assertSame( 0, Cron::limpar_contas_pre_criadas( $this->agora_real() ) );
		$this->assertSame( 0, Cron::limpar_uploads_orfaos( $this->agora_real() ) );
		foreach ( $contas as $c ) {
			$this->assertFalse( get_userdata( $c ) );
		}
		foreach ( $uploads as $u ) {
			$this->assertNull( get_post( $u ) );
		}
		remove_all_filters( 'agenda_maisblog_limpeza_lote' );
	}

	public function test_rodar_executa_as_limpezas_e_uma_falha_nao_derruba_a_outra(): void {
		$conta  = $this->pre_criada( 9 );
		$org    = Fabrica::organizador();
		$upload = Fabrica::capa( 0, $org );
		$this->envelhecer_post( $upload, 9 );
		Cron::rodar();
		$this->assertFalse( get_userdata( $conta ) );
		$this->assertNull( get_post( $upload ) );

		// falha na limpeza de contas: os uploads ainda são limpos
		$this->pre_criada( 9 );
		$upload2 = Fabrica::capa( 0, $org );
		$this->envelhecer_post( $upload2, 9 );
		$arquivo = tempnam( sys_get_temp_dir(), 'cronlog' );
		$antigo  = ini_set( 'error_log', $arquivo );
		$falha   = static function () {
			throw new \RuntimeException( 'falha na conta' );
		};
		add_action( 'delete_user', $falha );
		try {
			Cron::rodar();
		} finally {
			remove_action( 'delete_user', $falha );
			ini_set( 'error_log', (string) $antigo );
			unlink( $arquivo );
		}
		$this->assertNull( get_post( $upload2 ) );
	}
}
