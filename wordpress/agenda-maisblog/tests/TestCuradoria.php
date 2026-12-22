<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Curadoria;
use MaisBlog\Agenda\EventoDados;
use MaisBlog\Agenda\Log;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Patrocinio;

class TestCuradoria extends AgendaTestCase {

	private int $curador;
	private int $curador2;
	private int $dono;
	private int $org;
	private string $data;

	public function set_up(): void {
		parent::set_up();
		$this->capturar_emails();
		$this->curador  = self::factory()->user->create( [ 'role' => 'agenda_curador', 'display_name' => 'Curadora Ana' ] );
		$this->curador2 = self::factory()->user->create( [ 'role' => 'agenda_curador', 'display_name' => 'Curador Beto' ] );
		$this->dono     = self::factory()->user->create( [ 'role' => 'administrator', 'display_name' => 'Dono Danillo' ] );
		( new \WP_User( $this->dono ) )->add_cap( 'agenda_patrocinio' );
		$this->org  = Fabrica::organizador();
		$this->data = wp_date( 'Y-m-d', time() + 10 * DAY_IN_SECONDS );
	}

	public function tear_down(): void {
		remove_all_actions( 'agenda_maisblog_conteudo_mudou' );
		remove_all_filters( 'query' );
		parent::tear_down();
	}

	private function regra( ?string $data = null ): array {
		return [ 'tipo' => 'unico', 'data' => $data ?? $this->data, 'hora_inicio' => '20:00', 'hora_fim' => '22:00' ];
	}

	/**
	 * Evento da comunidade pendente, no formato do Envio: autor organizador, local novo pendente do mesmo autor,
	 * capa e uma imagem de galeria privadas e ligadas ao evento.
	 *
	 * @param array $o gratuito (bool, padrão true), pediu (bool), sem_capa (bool).
	 * @return array{id:int, local:int, capa:int, galeria:int}
	 */
	private function comunidade( array $o = [] ): array {
		$local = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'pending', 'post_title' => 'Casa Nova', 'post_author' => $this->org ] );
		wp_set_object_terms( $local, [ 'americana' ], 'agenda_cidade' );
		$id = wp_insert_post(
			[
				'post_type'   => 'agenda_evento',
				'post_status' => 'pending',
				'post_author' => $this->org,
				'post_title'  => 'Show da Praça',
				'meta_input'  => [
					'_agenda_origem'           => 'organizador',
					'_agenda_gratuito'         => $o['gratuito'] ?? true,
					'_agenda_pediu_patrocinio' => $o['pediu'] ?? false,
					'_agenda_enviado_em'       => current_time( 'mysql' ),
				],
			]
		);
		$campos = EventoDados::normalizar(
			[
				'cidade'   => 'americana',
				'local_id' => $local,
				'gratuito' => $o['gratuito'] ?? true,
				'regra'    => $this->regra(),
			]
		);
		EventoDados::gravar( $id, $campos );
		Ocorrencias::sincronizar( $id, \MaisBlog\Agenda\Recorrencia::gerar( $campos['regra'], wp_timezone() ) );
		$capa    = empty( $o['sem_capa'] ) ? Fabrica::capa( $id, $this->org ) : 0;
		$galeria = Fabrica::capa( 0, $this->org );
		wp_update_post( [ 'ID' => $galeria, 'post_parent' => $id ] );
		update_post_meta( $id, '_agenda_galeria', [ $galeria ] );
		return [ 'id' => $id, 'local' => $local, 'capa' => $capa, 'galeria' => $galeria ];
	}

	private function v( int $id ): string {
		return EventoDados::versao( $id );
	}

	public function test_aprovar_publica_registra_e_avisa(): void {
		$e = $this->comunidade();
		update_post_meta( $e['id'], '_agenda_motivo_rejeicao', 'motivo antigo' );
		$mudou = [];
		add_action( 'agenda_maisblog_conteudo_mudou', static function ( $id ) use ( &$mudou ) {
			$mudou[] = $id;
		} );

		$r = Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) );

		$this->assertTrue( $r );
		$this->assertSame( 'publish', get_post_status( $e['id'] ) );
		$this->assertSame( $this->curador, (int) get_post_meta( $e['id'], '_agenda_aprovado_por', true ) );
		$this->assertNotSame( '', (string) get_post_meta( $e['id'], '_agenda_aprovado_em', true ) );
		$decisao = get_post_meta( $e['id'], '_agenda_decisao', true );
		$this->assertSame( 'aprovado', $decisao['decisao'] );
		$this->assertSame( $this->curador, (int) $decisao['por'] );
		$this->assertNotSame( '', (string) $decisao['em'] );
		$this->assertNotEmpty( get_post_meta( $e['id'], '_agenda_validado', true ) );
		$this->assertSame( '', (string) get_post_meta( $e['id'], '_agenda_motivo_rejeicao', true ) );
		$this->assertCount( 1, Ocorrencias::do_evento( $e['id'] ) );
		$this->assertSame( [ $e['id'] ], $mudou );
		$log = Log::da_entidade( 'evento', $e['id'] );
		$this->assertSame( 'aprovado', $log[0]->acao );
		$this->assertSame( $this->curador, (int) $log[0]->ator_user_id );
		$emails = $this->emails();
		$this->assertCount( 1, $emails );
		$this->assertSame( [ get_userdata( $this->org )->user_email ], $emails[0]['to'] );
		$this->assertSame( 'Seu evento foi publicado', $emails[0]['subject'] );
	}

	public function test_aprovar_aprova_o_local_novo(): void {
		$e = $this->comunidade();
		$this->assertSame( 'pending', get_post_status( $e['local'] ) );
		$this->assertTrue( Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) ) );
		$this->assertSame( 'publish', get_post_status( $e['local'] ) );
		$this->assertSame( 'local_aprovado', Log::da_entidade( 'local', $e['local'] )[0]->acao );
	}

	public function test_validacao_falha_nao_publica_o_local(): void {
		$e = $this->comunidade( [ 'sem_capa' => true ] );
		$r = Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_sem_capa', $r->get_error_code() );
		$this->assertSame( 'pending', get_post_status( $e['id'] ) );
		$this->assertSame( 'pending', get_post_status( $e['local'] ), 'validar vem antes de aprovar o local' );
		$this->assertSame( [], $this->emails() );
		$this->assertSame( [], Log::da_entidade( 'evento', $e['id'] ) );
	}

	public function test_local_de_outra_pessoa_nao_e_aprovado_por_tabela(): void {
		$e     = $this->comunidade();
		$outro = Fabrica::organizador();
		wp_update_post( [ 'ID' => $e['local'], 'post_author' => $outro ] );
		$r = Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_sem_local', $r->get_error_code() );
		$this->assertSame( 'pending', get_post_status( $e['local'] ) );
		$this->assertSame( 'pending', get_post_status( $e['id'] ) );
	}

	public function test_aprovar_regenera_as_datas(): void {
		$e = $this->comunidade();
		$this->assertCount( 1, Ocorrencias::do_evento( $e['id'] ) );
		// O curador mudou a regra pelo metabox (ramo de rascunho/pendente): grava a regra, não as ocorrências.
		$nova = [ 'tipo' => 'semanal', 'dias' => [ 5 ], 'hora_inicio' => '19:00', 'hora_fim' => '21:00', 'de' => '2026-12-01', 'ate' => '2026-12-31' ];
		EventoDados::gravar( $e['id'], EventoDados::normalizar( [ 'regra' => $nova ] + EventoDados::estado( $e['id'] ) ) );
		$this->assertCount( 1, Ocorrencias::do_evento( $e['id'] ) ); // ainda as datas antigas

		$this->assertTrue( Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) ) );
		$datas = Ocorrencias::do_evento( $e['id'] );
		$this->assertCount( 4, $datas );
		$this->assertSame( '2026-12-04 19:00:00', $datas[0]->inicio );
	}

	public function test_falha_ao_gerar_ocorrencias_nao_publica(): void {
		global $wpdb;
		$e = $this->comunidade();
		add_filter(
			'query',
			static fn( $sql ) => ( str_contains( $sql, 'DELETE FROM' ) && str_contains( $sql, 'ocorrencias' ) ) ? 'DELETE FROM tabela_que_nao_existe_zzz' : $sql
		);
		$suprimir = $wpdb->suppress_errors( true );
		$r        = Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) );
		$wpdb->suppress_errors( $suprimir );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_ocorrencias', $r->get_error_code() );
		$this->assertSame( 'pending', get_post_status( $e['id'] ) );
		$this->assertSame( 'pending', get_post_status( $e['local'] ) );
		$this->assertSame( [], $this->emails() );
	}

	public function test_aprovar_publica_os_anexos(): void {
		$e = $this->comunidade();
		$this->assertSame( 'private', get_post( $e['capa'] )->post_status );
		$this->assertTrue( Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) ) );
		$this->assertSame( 'inherit', get_post( $e['capa'] )->post_status ); // get_post_status() devolve o do pai
		$this->assertSame( 'inherit', get_post( $e['galeria'] )->post_status );
		$this->assertSame( $e['id'], (int) get_post_field( 'post_parent', $e['capa'] ) );
	}

	public function test_segundo_curador_ve_ja_aprovado_por(): void {
		$e  = $this->comunidade();
		$v  = $this->v( $e['id'] );
		$this->assertTrue( Curadoria::aprovar( $e['id'], $this->curador, $v ) );
		$r2 = Curadoria::aprovar( $e['id'], $this->curador2, $v );
		$this->assertWPError( $r2 );
		$this->assertSame( 'agenda_ja_decidido', $r2->get_error_code() );
		$this->assertMatchesRegularExpression( '#^Já aprovado por Curadora Ana em \d{2}/\d{2}/\d{4} \d{2}:\d{2}\.$#', $r2->get_error_message() );
		$r3 = Curadoria::rejeitar( $e['id'], $this->curador2, $v, 'tarde demais' );
		$this->assertSame( 'agenda_ja_decidido', $r3->get_error_code() );
		$this->assertCount( 1, $this->emails(), 'uma aprovação, um e-mail' );
		$this->assertSame( 'publish', get_post_status( $e['id'] ) );
	}

	public function test_ja_rejeitado_por(): void {
		$e = $this->comunidade();
		$v = $this->v( $e['id'] );
		$this->assertTrue( Curadoria::rejeitar( $e['id'], $this->curador, $v, 'Faltou o endereço' ) );
		$r = Curadoria::aprovar( $e['id'], $this->curador2, $this->v( $e['id'] ) );
		$this->assertMatchesRegularExpression( '#^Já rejeitado por Curadora Ana em \d{2}/\d{2}/\d{4} \d{2}:\d{2}\.$#', $r->get_error_message() );
	}

	public function test_versao_desatualizada_recusada(): void {
		$e = $this->comunidade();
		$v = $this->v( $e['id'] );
		EventoDados::tocar( $e['id'] ); // o organizador reenviou/editou depois que a lista foi aberta
		$r = Curadoria::aprovar( $e['id'], $this->curador, $v );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_versao', $r->get_error_code() );
		$this->assertSame( 'O evento mudou desde que a lista foi aberta. Confira e tente de novo.', $r->get_error_message() );
		$this->assertSame( 'pending', get_post_status( $e['id'] ) );
		$this->assertSame( 'pending', get_post_status( $e['local'] ) );
		$r2 = Curadoria::rejeitar( $e['id'], $this->curador, $v, 'motivo' );
		$this->assertSame( 'agenda_versao', $r2->get_error_code() );
		$this->assertSame( [], $this->emails() );
		$this->assertTrue( Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) ) );
	}

	public function test_rejeitar_exige_motivo_e_avisa_com_motivo(): void {
		$e = $this->comunidade();
		$v = $this->v( $e['id'] );
		foreach ( [ '', '   ', '<b></b>' ] as $vazio ) {
			$r = Curadoria::rejeitar( $e['id'], $this->curador, $v, $vazio );
			$this->assertSame( 'agenda_motivo', $r->get_error_code() );
			$this->assertSame( 'Escreva o motivo da rejeição.', $r->get_error_message() );
		}
		$longo = Curadoria::rejeitar( $e['id'], $this->curador, $v, str_repeat( 'a', 1001 ) );
		$this->assertSame( 'agenda_motivo', $longo->get_error_code() );
		$this->assertSame( 'pending', get_post_status( $e['id'] ) );
		$this->assertSame( [], $this->emails() );

		$this->assertTrue( Curadoria::rejeitar( $e['id'], $this->curador, $v, "Sem endereço <b>completo</b> & sem hora\nCorrija" ) );
		$this->assertSame( 'agenda_rejeitado', get_post_status( $e['id'] ) );
		$this->assertSame( "Sem endereço completo & sem hora\nCorrija", get_post_meta( $e['id'], '_agenda_motivo_rejeicao', true ) );
		$decisao = get_post_meta( $e['id'], '_agenda_decisao', true );
		$this->assertSame( 'rejeitado', $decisao['decisao'] );
		$this->assertSame( $this->curador, (int) $decisao['por'] );
		$log = Log::da_entidade( 'evento', $e['id'] );
		$this->assertSame( 'rejeitado', $log[0]->acao );
		$this->assertSame( mb_strlen( "Sem endereço completo & sem hora\nCorrija" ), $log[0]->dados['motivo_tamanho'] );
		$this->assertArrayNotHasKey( 'motivo', $log[0]->dados ); // texto livre pode ter dado pessoal: o log guarda só o tamanho
		$emails = $this->emails();
		$this->assertCount( 1, $emails );
		$this->assertSame( 'Seu evento precisa de ajustes', $emails[0]['subject'] );
		$this->assertStringContainsString( 'sem hora', $emails[0]['message'] );
		$this->assertStringContainsString( 'Sem endereço completo &amp; sem hora', $emails[0]['message'] );
		$this->assertStringNotContainsString( '<b>', $emails[0]['message'] );
		$this->assertSame( 'private', get_post( $e['capa'] )->post_status, 'imagem de rejeitado continua privada' );
		$this->assertSame( 'pending', get_post_status( $e['local'] ), 'local novo não é aprovado na rejeição' );
	}

	public function test_motivo_com_html_nunca_vai_cru_ao_email(): void {
		$e = $this->comunidade();
		$this->assertTrue( Curadoria::rejeitar( $e['id'], $this->curador, $this->v( $e['id'] ), 'Veja "tabela" & <script>alert(1)</script>ok' ) );
		$html = $this->emails()[0]['message'];
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringContainsString( '&amp;', $html );
	}

	public function test_curador_nao_aprova_restrito_e_nao_ve_quem_decidiu(): void {
		$e = $this->comunidade( [ 'pediu' => true ] );
		$this->assertTrue( Patrocinio::restrito( $e['id'] ) );
		$v         = $this->v( $e['id'] );
		$inexiste  = Curadoria::aprovar( 99999999, $this->curador, $v );
		$a         = Curadoria::aprovar( $e['id'], $this->curador, $v );
		$r         = Curadoria::rejeitar( $e['id'], $this->curador, $v, 'x' );
		foreach ( [ $a, $r ] as $erro ) {
			$this->assertWPError( $erro );
			$this->assertSame( $inexiste->get_error_code(), $erro->get_error_code() );
			$this->assertSame( 'agenda_nao_encontrado', $erro->get_error_code() );
			$this->assertSame( 'Item não encontrado.', $erro->get_error_message() );
		}
		$this->assertSame( 'pending', get_post_status( $e['id'] ) );
		$this->assertSame( 'pending', get_post_status( $e['local'] ) );

		// Depois que o dono decide, o curador continua sem saber quem decidiu.
		$this->assertTrue( Curadoria::aprovar( $e['id'], $this->dono, $v ) );
		$depois = Curadoria::aprovar( $e['id'], $this->curador, $v );
		$this->assertSame( 'agenda_nao_encontrado', $depois->get_error_code() );
		$this->assertStringNotContainsString( 'Dono', $depois->get_error_message() );
		$this->assertSame( 'agenda_nao_encontrado', Curadoria::rejeitar( $e['id'], $this->curador, $v, 'x' )->get_error_code() );
	}

	public function test_nao_e_evento_ou_nao_existe_igual(): void {
		$pagina = self::factory()->post->create( [ 'post_status' => 'pending' ] );
		$local  = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'pending', 'post_title' => 'L' ] );
		foreach ( [ 0, -3, 99999999, $pagina, $local ] as $id ) {
			$r = Curadoria::aprovar( $id, $this->curador, 'x' );
			$this->assertSame( 'agenda_nao_encontrado', $r->get_error_code(), "id $id" );
		}
		$this->assertSame( 'pending', get_post_status( $pagina ) );
	}

	public function test_dono_aprova_restrito_e_pode_liberar(): void {
		$e = $this->comunidade( [ 'pediu' => true ] );
		$v = $this->v( $e['id'] );
		$this->assertTrue( Curadoria::aprovar( $e['id'], $this->dono, $v, [ 'liberar' => true ] ) );
		$this->assertSame( 'publish', get_post_status( $e['id'] ) );
		$this->assertSame( '', (string) get_post_meta( $e['id'], '_agenda_pediu_patrocinio', true ) );
		$this->assertFalse( Patrocinio::restrito( $e['id'] ) );
		$acoes = wp_list_pluck( Log::da_entidade( 'evento', $e['id'] ), 'acao' );
		$this->assertContains( 'patrocinio_dispensado', $acoes );
		$this->assertContains( 'aprovado', $acoes );
	}

	public function test_dono_aprova_restrito_sem_liberar_mantem_o_pedido(): void {
		$e = $this->comunidade( [ 'pediu' => true ] );
		$this->assertTrue( Curadoria::aprovar( $e['id'], $this->dono, $this->v( $e['id'] ) ) );
		$this->assertNotEmpty( get_post_meta( $e['id'], '_agenda_pediu_patrocinio', true ) );
		$this->assertNotContains( 'patrocinio_dispensado', wp_list_pluck( Log::da_entidade( 'evento', $e['id'] ), 'acao' ) );
	}

	public function test_liberar_so_vale_para_o_dono(): void {
		$e = $this->comunidade();
		update_post_meta( $e['id'], '_agenda_pediu_patrocinio', true );
		$outro_dono = self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
		$this->assertSame( 'agenda_nao_encontrado', Curadoria::aprovar( $e['id'], $outro_dono, $this->v( $e['id'] ), [ 'liberar' => true ] )->get_error_code() );
		$this->assertNotEmpty( get_post_meta( $e['id'], '_agenda_pediu_patrocinio', true ) );
	}

	public function test_pago_da_comunidade_restrito_ao_dono(): void {
		$e = $this->comunidade( [ 'gratuito' => false ] );
		$this->assertTrue( Patrocinio::restrito( $e['id'] ) );
		$v = $this->v( $e['id'] );
		$this->assertSame( 'agenda_nao_encontrado', Curadoria::aprovar( $e['id'], $this->curador, $v )->get_error_code() );
		$this->assertSame( 'agenda_nao_encontrado', Curadoria::rejeitar( $e['id'], $this->curador, $v, 'x' )->get_error_code() );
		$this->assertSame( 'pending', get_post_status( $e['id'] ) );
		$this->assertTrue( Curadoria::aprovar( $e['id'], $this->dono, $v ) );
		$this->assertSame( 'publish', get_post_status( $e['id'] ) );
		$this->assertCount( 1, $this->emails() );
	}

	public function test_organizador_nao_aprova_nem_rejeita(): void {
		$e = $this->comunidade();
		$v = $this->v( $e['id'] );
		$a = Curadoria::aprovar( $e['id'], $this->org, $v );
		$r = Curadoria::rejeitar( $e['id'], $this->org, $v, 'quero rejeitar' );
		$this->assertSame( 'agenda_sem_permissao', $a->get_error_code() );
		$this->assertSame( 'agenda_sem_permissao', $r->get_error_code() );
		// "ator 0" não é sistema aqui: não tem permissão nenhuma.
		$this->assertSame( 'agenda_sem_permissao', Curadoria::aprovar( $e['id'], 0, $v )->get_error_code() );
		$this->assertSame( 'agenda_sem_permissao', Curadoria::rejeitar( $e['id'], 0, $v, 'x' )->get_error_code() );
		$this->assertSame( 'pending', get_post_status( $e['id'] ) );
		$this->assertSame( 'pending', get_post_status( $e['local'] ) );
		$this->assertSame( [], $this->emails() );
	}

	public function test_curador_pode_aprovar_o_proprio_envio(): void {
		$e = $this->comunidade();
		wp_update_post( [ 'ID' => $e['id'], 'post_author' => $this->curador ] );
		wp_update_post( [ 'ID' => $e['local'], 'post_author' => $this->curador ] );
		$this->assertTrue( Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) ) );
	}

	public function test_trava_ocupada_nao_decide(): void {
		$e = $this->comunidade();
		$v = $this->v( $e['id'] );
		add_filter( 'agenda_maisblog_trava_obtida', '__return_false' );
		$a = Curadoria::aprovar( $e['id'], $this->curador, $v );
		$r = Curadoria::rejeitar( $e['id'], $this->curador, $v, 'x' );
		$this->assertSame( 'agenda_ocupado', $a->get_error_code() );
		$this->assertSame( 'agenda_ocupado', $r->get_error_code() );
		$this->assertSame( 'pending', get_post_status( $e['id'] ) );
		$this->assertSame( 'pending', get_post_status( $e['local'] ) );
		$this->assertSame( [], $this->emails() );
	}

	public function test_as_checagens_rodam_depois_de_pegar_a_trava(): void {
		$e = $this->comunidade();
		$v = $this->v( $e['id'] );
		// Entre a leitura da lista e a trava, outra requisição aprovou: o gancho da trava roda DEPOIS de GET_LOCK.
		add_filter(
			'agenda_maisblog_trava_obtida',
			function ( $obtida ) use ( $e ) {
				if ( 'pending' === get_post_status( $e['id'] ) ) {
					update_post_meta( $e['id'], '_agenda_decisao', [ 'decisao' => 'aprovado', 'por' => $this->curador2, 'em' => current_time( 'mysql' ) ] );
					\MaisBlog\Agenda\Guarda::publicando_validado( static fn() => wp_update_post( [ 'ID' => $e['id'], 'post_status' => 'publish' ] ) );
				}
				return $obtida;
			}
		);
		$r = Curadoria::aprovar( $e['id'], $this->curador, $v );
		$this->assertSame( 'agenda_ja_decidido', $r->get_error_code() );
		$this->assertStringContainsString( 'Curador Beto', $r->get_error_message() );
		$this->assertSame( [], $this->emails() );
		$this->assertSame( [], wp_list_pluck( Log::da_entidade( 'evento', $e['id'] ), 'acao' ) );
	}

	public function test_aprovar_duas_vezes_gera_uma_aprovacao_e_um_email(): void {
		$e = $this->comunidade();
		$v = $this->v( $e['id'] );
		$a = Curadoria::aprovar( $e['id'], $this->curador, $v );
		$b = Curadoria::aprovar( $e['id'], $this->curador2, $v );
		$this->assertTrue( $a );
		$this->assertWPError( $b );
		$this->assertCount( 1, $this->emails() );
		$this->assertSame( [ 'aprovado' ], wp_list_pluck( Log::da_entidade( 'evento', $e['id'] ), 'acao' ) );
		$this->assertSame( $this->curador, (int) get_post_meta( $e['id'], '_agenda_aprovado_por', true ) );
	}

	public function test_evento_que_nao_esta_pendente_nao_e_decidido(): void {
		$e = $this->comunidade();
		wp_update_post( [ 'ID' => $e['id'], 'post_status' => 'draft' ] );
		$r = Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) );
		$this->assertSame( 'agenda_nao_pendente', $r->get_error_code() );
		$this->assertSame( 'draft', get_post_status( $e['id'] ) );
	}

	/** Roda $fn com o error_log do PHP num arquivo temporário (restaurado SEMPRE) e devolve o conteúdo. */
	private function com_log_de_erro( callable $fn ): string {
		$antigo = ini_get( 'error_log' );
		$arq    = sys_get_temp_dir() . '/agtest-errlog-' . wp_generate_password( 8, false ) . '.log';
		ini_set( 'error_log', $arq );
		try {
			$fn();
			return (string) @file_get_contents( $arq );
		} finally {
			ini_set( 'error_log', (string) $antigo );
			@unlink( $arq );
		}
	}

	public function test_email_que_lanca_nao_desfaz_a_decisao(): void {
		add_filter(
			'pre_wp_mail',
			static function () {
				throw new \RuntimeException( 'smtp caiu' );
			},
			5
		);
		$mudou = 0;
		add_action( 'agenda_maisblog_conteudo_mudou', static function () use ( &$mudou ) {
			++$mudou;
		} );
		$log = $this->com_log_de_erro(
			function () use ( &$mudou ) {
				$e = $this->comunidade();
				$this->assertTrue( Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) ) );
				$this->assertSame( 'publish', get_post_status( $e['id'] ) );
				$this->assertSame( 'aprovado', Log::da_entidade( 'evento', $e['id'] )[0]->acao );
				$this->assertSame( 1, $mudou );
				$e2 = $this->comunidade();
				$this->assertTrue( Curadoria::rejeitar( $e2['id'], $this->curador, $this->v( $e2['id'] ), 'motivo' ) );
				$this->assertSame( 'agenda_rejeitado', get_post_status( $e2['id'] ) );
			}
		);
		$this->assertStringContainsString( 'RuntimeException', $log );
		$this->assertStringNotContainsString( 'smtp caiu', $log );
	}

	public function test_gancho_de_conteudo_que_lanca_nao_desfaz_a_aprovacao(): void {
		add_action( 'agenda_maisblog_conteudo_mudou', static function () {
			throw new \RuntimeException( 'cache caiu' );
		} );
		$this->com_log_de_erro(
			function () {
				$e = $this->comunidade();
				$this->assertTrue( Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) ) );
				$this->assertSame( 'publish', get_post_status( $e['id'] ) );
				$this->assertCount( 1, $this->emails(), 'o e-mail sai mesmo assim' );
			}
		);
	}

	// --- Rodada de correção 1 --------------------------------------------

	/** Evento pendente do CURADOR (autor = ele) com a capa trocada para o anexo de OUTRO envio. */
	private function evento_do_curador_com_capa( int $capa ): array {
		$e = $this->comunidade();
		wp_update_post( [ 'ID' => $e['id'], 'post_author' => $this->curador ] );
		wp_update_post( [ 'ID' => $e['local'], 'post_author' => $this->curador ] );
		update_post_meta( $e['id'], '_thumbnail_id', $capa );
		return $e;
	}

	public function test_capa_de_outro_envio_recusa_a_aprovacao(): void {
		$alheio = $this->comunidade( [ 'pediu' => true ] ); // evento restrito de outra pessoa, imagem privada
		$e      = $this->evento_do_curador_com_capa( $alheio['capa'] );
		$r      = Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_imagem_alheia', $r->get_error_code() );
		$this->assertSame( 'A imagem do evento não pertence a este envio.', $r->get_error_message() );
		$this->assertSame( 'private', get_post( $alheio['capa'] )->post_status );
		$this->assertSame( $alheio['id'], (int) get_post_field( 'post_parent', $alheio['capa'] ) );
		$this->assertSame( 'pending', get_post_status( $e['id'] ) );
		$this->assertSame( 'pending', get_post_status( $e['local'] ), 'nada é aprovado' );
		$this->assertSame( [], $this->emails() );
		$this->assertSame( [], Log::da_entidade( 'evento', $e['id'] ) );
	}

	public function test_galeria_com_anexo_alheio_recusa_e_nao_publica_a_capa_propria(): void {
		$alheio = $this->comunidade( [ 'pediu' => true ] );
		$e      = $this->comunidade();
		update_post_meta( $e['id'], '_agenda_galeria', [ $e['galeria'], $alheio['galeria'] ] );
		$r = Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) );
		$this->assertSame( 'agenda_imagem_alheia', $r->get_error_code() );
		$this->assertSame( 'private', get_post( $e['capa'] )->post_status, 'a capa legítima também fica como estava' );
		$this->assertSame( 'private', get_post( $alheio['galeria'] )->post_status );
		$this->assertSame( $alheio['id'], (int) get_post_field( 'post_parent', $alheio['galeria'] ) );
	}

	public function test_o_dono_tambem_nao_publica_imagem_alheia(): void {
		$alheio = $this->comunidade( [ 'pediu' => true ] );
		$e      = $this->evento_do_curador_com_capa( $alheio['capa'] );
		$r      = Curadoria::aprovar( $e['id'], $this->dono, $this->v( $e['id'] ) );
		$this->assertSame( 'agenda_imagem_alheia', $r->get_error_code() );
		$this->assertSame( 'private', get_post( $alheio['capa'] )->post_status );
	}

	public function test_anexo_solto_do_proprio_autor_e_publicado(): void {
		$e     = $this->comunidade();
		$solto = Fabrica::capa( 0, $this->org ); // enviado e ainda sem pai
		update_post_meta( $e['id'], '_agenda_galeria', [ $e['galeria'], $solto ] );
		$this->assertTrue( Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) ) );
		$this->assertSame( 'inherit', get_post( $solto )->post_status );
		$this->assertSame( $e['id'], (int) get_post_field( 'post_parent', $solto ) );
	}

	public function test_upload_publicar_ignora_anexo_alheio(): void {
		$alheio = $this->comunidade( [ 'pediu' => true ] );
		$e      = $this->comunidade();
		\MaisBlog\Agenda\Comunidade\Upload::publicar( $e['id'], [ $alheio['capa'], $e['capa'] ] );
		$this->assertSame( 'private', get_post( $alheio['capa'] )->post_status );
		$this->assertSame( $alheio['id'], (int) get_post_field( 'post_parent', $alheio['capa'] ) );
		$this->assertSame( 'inherit', get_post( $e['capa'] )->post_status );
	}

	public function test_motivo_com_barra_e_aspas_volta_igual(): void {
		$e      = $this->comunidade();
		$motivo = "Use C:\\pasta e d'água \\n";
		$this->assertTrue( Curadoria::rejeitar( $e['id'], $this->curador, $this->v( $e['id'] ), $motivo ) );
		$this->assertSame( $motivo, get_post_meta( $e['id'], '_agenda_motivo_rejeicao', true ) );
		$this->assertSame( mb_strlen( $motivo ), Log::da_entidade( 'evento', $e['id'] )[0]->dados['motivo_tamanho'] );
		$this->assertStringContainsString( 'C:\\pasta', $this->emails()[0]['message'] );
	}

	public function test_motivo_longo_tem_mensagem_propria(): void {
		$e = $this->comunidade();
		$r = Curadoria::rejeitar( $e['id'], $this->curador, $this->v( $e['id'] ), str_repeat( 'á', 1001 ) );
		$this->assertSame( 'agenda_motivo', $r->get_error_code() );
		$this->assertSame( 'O motivo pode ter no máximo 1000 caracteres.', $r->get_error_message() );
		$this->assertTrue( Curadoria::rejeitar( $e['id'], $this->curador, $this->v( $e['id'] ), str_repeat( 'á', 1000 ) ) );
	}

	public function test_falha_depois_de_publicar_nao_vira_erro(): void {
		// Upload::publicar lança (gancho de terceiro) com o evento JÁ no ar: a aprovação segue de pé.
		$mudou = 0;
		add_action( 'agenda_maisblog_conteudo_mudou', static function () use ( &$mudou ) {
			++$mudou;
		} );
		$e     = $this->comunidade();
		$tocou = 0;
		add_filter(
			'wp_insert_attachment_data',
			static function ( $dados ) use ( &$tocou ) {
				if ( 'attachment' === ( $dados['post_type'] ?? '' ) ) {
					++$tocou;
					throw new \RuntimeException( 'gancho caiu' );
				}
				return $dados;
			}
		);
		$this->com_log_de_erro(
			function () use ( $e ) {
				$this->assertTrue( Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) ) );
			}
		);
		$this->assertGreaterThan( 0, $tocou, 'o gancho do anexo realmente foi acionado' );
		$this->assertSame( 'publish', get_post_status( $e['id'] ) );
		$this->assertContains( 'aprovado', wp_list_pluck( Log::da_entidade( 'evento', $e['id'] ), 'acao' ) );
		$this->assertSame( 1, $mudou );
		$this->assertCount( 1, $this->emails() );
		$this->assertTrue( Curadoria::organizador_avisado() );
	}


	public function test_falha_ao_publicar_devolve_o_local_para_pendente(): void {
		add_filter(
			'wp_insert_post_data',
			static function ( $dados ) {
				if ( 'agenda_evento' === ( $dados['post_type'] ?? '' ) && 'publish' === ( $dados['post_status'] ?? '' ) ) {
					throw new \RuntimeException( 'gancho caiu' );
				}
				return $dados;
			}
		);
		$e = $this->comunidade();
		$r = null;
		$this->com_log_de_erro(
			function () use ( $e, &$r ) {
				$r = Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) );
			}
		);
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_publicar', $r->get_error_code() );
		$this->assertSame( 'pending', get_post_status( $e['id'] ) );
		$this->assertSame( 'pending', get_post_status( $e['local'] ), 'o local aprovado só para esta publicação volta a pendente' );
		$this->assertSame( [], $this->emails() );
		$this->assertSame( [], wp_list_pluck( Log::da_entidade( 'evento', $e['id'] ), 'acao' ) );
	}

	public function test_organizador_avisado_so_quando_o_email_saiu(): void {
		$e = $this->comunidade();
		Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) );
		$this->assertTrue( Curadoria::organizador_avisado() );

		$e2 = $this->comunidade();
		remove_all_filters( 'pre_wp_mail' );
		add_filter( 'pre_wp_mail', '__return_false' );
		Curadoria::aprovar( $e2['id'], $this->curador, $this->v( $e2['id'] ) );
		$this->assertFalse( Curadoria::organizador_avisado() );

		$this->capturar_emails();
		$e3 = $this->comunidade();
		Curadoria::rejeitar( $e3['id'], $this->curador, $this->v( $e3['id'] ), 'x' );
		$this->assertTrue( Curadoria::organizador_avisado() );
		Curadoria::aprovar( 99999999, $this->curador, 'x' );
		$this->assertFalse( Curadoria::organizador_avisado(), 'chamada que falha zera o aviso' );
	}


	public function test_emails_saem_depois_de_soltar_a_trava(): void {
		global $wpdb;
		$e     = $this->comunidade();
		$livre = null;
		$nome  = \MaisBlog\Agenda\Trava::nome( 'evento_' . $e['id'] );
		add_filter(
			'pre_wp_mail',
			static function ( $r ) use ( &$livre, $nome ) {
				$c      = new \mysqli( DB_HOST, DB_USER, DB_PASSWORD, DB_NAME );
				$linha  = $c->query( "SELECT GET_LOCK('" . $c->real_escape_string( $nome ) . "', 0)" )->fetch_row();
				$livre  = '1' === (string) $linha[0];
				$c->close();
				return $r;
			},
			5
		);
		$this->assertTrue( Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) ) );
		$this->assertTrue( $livre, 'a trava já estava solta quando o e-mail saiu' );
	}

	public function test_log_sem_dados_pessoais(): void {
		$e  = $this->comunidade();
		$e2 = $this->comunidade();
		Curadoria::aprovar( $e['id'], $this->curador, $this->v( $e['id'] ) );
		Curadoria::rejeitar( $e2['id'], $this->curador, $this->v( $e2['id'] ), 'Faltou a descrição' );
		$org = get_userdata( $this->org );
		$tudo = wp_json_encode( array_merge( Log::da_entidade( 'evento', $e['id'] ), Log::da_entidade( 'evento', $e2['id'] ), Log::da_entidade( 'local', $e['local'] ) ) );
		foreach ( [ $org->user_email, $org->user_login, 'Organizadora Teste', '19999998888', 'Show da Praça' ] as $pessoal ) {
			$this->assertStringNotContainsString( $pessoal, $tudo );
		}
	}

	public function test_evento_de_curador_pendente_nao_manda_email_ao_curador(): void {
		$id = wp_insert_post( [ 'post_type' => 'agenda_evento', 'post_status' => 'pending', 'post_author' => $this->curador, 'post_title' => 'Meu rascunho' ] );
		$local = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => 'Teatro' ] );
		$campos = EventoDados::normalizar( [ 'cidade' => 'americana', 'local_id' => $local, 'gratuito' => true, 'regra' => $this->regra() ] );
		EventoDados::gravar( $id, $campos );
		Fabrica::capa( $id, 0 );
		$this->assertTrue( Curadoria::aprovar( $id, $this->curador2, $this->v( $id ) ) );
		$this->assertSame( [], $this->emails() );
	}
}
