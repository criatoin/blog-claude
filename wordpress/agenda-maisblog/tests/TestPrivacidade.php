<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Comunidade\Envio;
use MaisBlog\Agenda\Curadoria;
use MaisBlog\Agenda\EventoDados;
use MaisBlog\Agenda\Instalador;
use MaisBlog\Agenda\Log;
use MaisBlog\Agenda\Privacidade;

/**
 * Dados pessoais (LGPD, Task 16): exportador e apagador do WordPress e a garantia de que o agenda_log
 * nunca guarda dado pessoal do organizador nem de terceiros.
 */
final class TestPrivacidade extends AgendaTestCase {

	private int $org;
	private string $email;
	private int $curador;
	private int $dono;

	public function set_up(): void {
		parent::set_up();
		$this->capturar_emails();
		$this->org = Fabrica::organizador(
			[
				'first_name'      => 'Marilda Quintino',
				'agenda_whatsapp' => '19987654321',
				'agenda_cidade'   => 'nova-odessa',
				'agenda_voce_e'   => 'artista',
				'agenda_optin'    => 1,
				'agenda_optin_em' => '2026-11-30 12:00:00',
			]
		);
		wp_update_user( [ 'ID' => $this->org, 'display_name' => 'Marilda Quintino' ] );
		$this->email   = strtolower( get_userdata( $this->org )->user_email );
		$this->curador = self::factory()->user->create( [ 'role' => 'agenda_curador', 'user_email' => 'curador-priv@example.org' ] );
		$this->dono    = self::factory()->user->create( [ 'role' => 'administrator', 'user_email' => 'dono-priv@example.org' ] );
		( new \WP_User( $this->dono ) )->add_cap( 'agenda_patrocinio' );
		wp_set_current_user( $this->curador );
	}

	/** Evento criado por um curador em nome de terceiro (nome/contato + cópia no snapshot). */
	private function de_terceiro( string $nome, string $contato, string $titulo = 'Show do Terceiro', bool $restrito = false ): int {
		$id = Fabrica::evento( [ 'titulo' => $titulo, 'status' => 'publish' ] );
		wp_update_post( [ 'ID' => $id, 'post_author' => $this->curador ] );
		update_post_meta( $id, '_agenda_enviado_por_nome', $nome );
		update_post_meta( $id, '_agenda_enviado_por_contato', $contato );
		update_post_meta( $id, '_agenda_estado_log', array_merge( EventoDados::estado( $id ), [ 'enviado_por_nome' => $nome, 'enviado_por_contato' => $contato ] ) );
		if ( $restrito ) {
			update_post_meta( $id, '_agenda_pediu_patrocinio', true );
		}
		return $id;
	}

	private function do_organizador( string $titulo, string $status = 'pending' ): int {
		$id = Fabrica::evento( [ 'titulo' => $titulo, 'status' => $status ] );
		wp_update_post( [ 'ID' => $id, 'post_author' => $this->org ] );
		return $id;
	}

	/** Todos os valores exportados, em texto corrido, para as buscas dos testes. */
	private function texto( array $saida ): string {
		$partes = [];
		foreach ( $saida['data'] as $item ) {
			foreach ( $item['data'] as $campo ) {
				$partes[] = $campo['name'] . ': ' . $campo['value'];
			}
		}
		return implode( "\n", $partes );
	}

	public function test_exportador_e_apagador_registrados(): void {
		$exp = apply_filters( 'wp_privacy_personal_data_exporters', [] );
		$apa = apply_filters( 'wp_privacy_personal_data_erasers', [] );
		$this->assertArrayHasKey( 'agenda-maisblog', $exp );
		$this->assertArrayHasKey( 'agenda-maisblog', $apa );
		$this->assertSame( [ Privacidade::class, 'exportar' ], $exp['agenda-maisblog']['callback'] );
		$this->assertSame( [ Privacidade::class, 'apagar' ], $apa['agenda-maisblog']['callback'] );
		$this->assertNotSame( '', $exp['agenda-maisblog']['exporter_friendly_name'] );
		$this->assertNotSame( '', $apa['agenda-maisblog']['eraser_friendly_name'] );
	}

	public function test_exporta_organizador_e_terceiro(): void {
		$meu     = $this->do_organizador( 'Meu Evento Pendente' );
		$de_ter  = $this->de_terceiro( 'Joaquim da Silva', $this->email, 'Evento Em Meu Nome' );
		$outro   = Fabrica::organizador( [ 'first_name' => 'Outra Pessoa', 'agenda_whatsapp' => '11911112222' ] );
		wp_update_post( [ 'ID' => Fabrica::evento( [ 'titulo' => 'Evento Alheio', 'status' => 'pending' ] ), 'post_author' => $outro ] );
		$alheio = $this->de_terceiro( 'Fulano Alheio', 'alheio@example.org', 'Evento De Outro Terceiro' );
		wp_update_post( [ 'ID' => $alheio, 'post_status' => 'pending' ] );

		$saida = Privacidade::exportar( $this->email );
		$this->assertTrue( $saida['done'] );
		$texto = $this->texto( $saida );
		$this->assertStringContainsString( 'Marilda Quintino', $texto );
		$this->assertStringContainsString( $this->email, $texto );
		$this->assertStringContainsString( '19987654321', $texto );
		$this->assertStringContainsString( 'Meu Evento Pendente', $texto );
		$this->assertStringContainsString( 'Joaquim da Silva', $texto ); // nome informado por um curador em nome do titular
		$this->assertStringContainsString( 'Evento Em Meu Nome', $texto );
		$this->assertStringNotContainsString( 'Outra Pessoa', $texto );
		$this->assertStringNotContainsString( '11911112222', $texto );
		$this->assertStringNotContainsString( 'Evento Alheio', $texto );
		$this->assertStringNotContainsString( 'Fulano Alheio', $texto );
		$this->assertStringNotContainsString( 'Evento De Outro Terceiro', $texto );
		$this->assertStringNotContainsString( '"agenda-evento-' . $alheio . '"', wp_json_encode( $saida ) );
		$this->assertStringNotContainsString( '#' . $alheio, $texto );
		$this->assertStringNotContainsString( 'alheio@example.org', $texto );
		$this->assertStringNotContainsString( 'curador-priv@example.org', $texto ); // dado do curador (autor do cadastro)
		unset( $meu, $de_ter );
	}

	public function test_exporta_terceiro_sem_conta(): void {
		$this->de_terceiro( 'Joaquim da Silva', 'joaquim@example.org', 'Evento Do Joaquim' );
		$saida = Privacidade::exportar( 'Joaquim@Example.org' );
		$texto = $this->texto( $saida );
		$this->assertStringContainsString( 'Joaquim da Silva', $texto );
		$this->assertStringContainsString( 'joaquim@example.org', $texto );
		$this->assertStringContainsString( 'Evento Do Joaquim', $texto );
		$this->assertTrue( $saida['done'] );
		$this->assertSame( [], Privacidade::exportar( 'ninguem@example.org' )['data'] );
	}

	public function test_exportador_mostra_o_titulo_do_proprio_evento_do_titular_mesmo_restrito(): void {
		// B3: evento PAGO do organizador é restrito ao dono; o titular tem direito de ver o próprio evento no export
		$id = $this->do_organizador( 'Meu Show Pago Restrito' );
		update_post_meta( $id, '_agenda_origem', 'organizador' );
		update_post_meta( $id, '_agenda_gratuito', false );
		$this->assertTrue( \MaisBlog\Agenda\Patrocinio::restrito( $id ) );
		wp_set_current_user( $this->curador ); // não é dono
		$this->assertStringContainsString( 'Meu Show Pago Restrito', $this->texto( Privacidade::exportar( $this->email ) ) );
		$ter = $this->de_terceiro( 'Joaquim da Silva', 'joaquim@example.org', 'Patrocinado Do Joaquim', true );
		$this->assertStringContainsString( 'Patrocinado Do Joaquim', $this->texto( Privacidade::exportar( 'joaquim@example.org' ) ) );
		unset( $ter );
	}

	public function test_apagador_avisa_que_a_conta_permanece(): void {
		$r = Privacidade::apagar( $this->email );
		$this->assertStringContainsString( 'Usuários', implode( ' ', $r['messages'] ) );
		$this->assertStringContainsString( 'atribuindo os eventos', implode( ' ', $r['messages'] ) );
	}

	public function test_exportacao_paginada(): void {
		add_filter( 'agenda_maisblog_privacidade_por_pagina', static fn() => 2 );
		for ( $i = 1; $i <= 3; $i++ ) {
			$this->do_organizador( 'Evento Paginado ' . $i );
		}
		$p1 = Privacidade::exportar( $this->email, 1 );
		$p2 = Privacidade::exportar( $this->email, 2 );
		$this->assertFalse( $p1['done'] );
		$this->assertTrue( $p2['done'] );
		$t1 = $this->texto( $p1 );
		$t2 = $this->texto( $p2 );
		$this->assertStringContainsString( 'WhatsApp', $t1 ); // dados da conta só na página 1
		$this->assertStringNotContainsString( 'WhatsApp', $t2 );
		$todos = $t1 . $t2;
		foreach ( [ 1, 2, 3 ] as $i ) {
			$this->assertSame( 1, substr_count( $todos, 'Evento Paginado ' . $i ) );
		}
		remove_all_filters( 'agenda_maisblog_privacidade_por_pagina' );
	}

	public function test_apaga_dados_e_mantem_evento(): void {
		$meu   = $this->do_organizador( 'Meu Evento' );
		$ter   = $this->de_terceiro( 'Joaquim da Silva', $this->email, 'Evento Em Meu Nome' );
		$outro = $this->de_terceiro( 'Fulano Alheio', 'alheio@example.org', 'Evento De Outro' );

		$r = Privacidade::apagar( $this->email );
		$this->assertTrue( $r['items_removed'] );
		$this->assertTrue( $r['items_retained'] ); // a prova do aceite do aviso é mantida
		$this->assertNotEmpty( $r['messages'] );
		$this->assertTrue( $r['done'] );

		foreach ( [ 'agenda_whatsapp', 'agenda_cidade', 'agenda_voce_e', 'agenda_optin', 'agenda_optin_em' ] as $chave ) {
			$this->assertSame( '', (string) get_user_meta( $this->org, $chave, true ), $chave );
		}
		$this->assertNotSame( '', (string) get_user_meta( $this->org, 'agenda_privacidade_em', true ) );
		$this->assertNotFalse( get_userdata( $this->org ) ); // a conta permanece
		$this->assertSame( 'pending', get_post_status( $meu ) ); // eventos permanecem
		$this->assertSame( 'publish', get_post_status( $ter ) );
		$this->assertSame( '', (string) get_post_meta( $ter, '_agenda_enviado_por_nome', true ) );
		$this->assertSame( '', (string) get_post_meta( $ter, '_agenda_enviado_por_contato', true ) );
		$snap = get_post_meta( $ter, '_agenda_estado_log', true );
		$this->assertSame( '', $snap['enviado_por_nome'] );
		$this->assertSame( '', $snap['enviado_por_contato'] );
		$this->assertSame( 'Evento Em Meu Nome', $snap['titulo'] ); // o resto do snapshot fica
		// o de outra pessoa não é tocado
		$this->assertSame( 'Fulano Alheio', get_post_meta( $outro, '_agenda_enviado_por_nome', true ) );
		$this->assertSame( 'Fulano Alheio', get_post_meta( $outro, '_agenda_estado_log', true )['enviado_por_nome'] );

		$texto = $this->texto( Privacidade::exportar( $this->email ) );
		$this->assertStringNotContainsString( '19987654321', $texto );
		$this->assertStringNotContainsString( 'Joaquim da Silva', $texto );
	}

	public function test_apagar_e_idempotente_e_desconhecido_nao_falha(): void {
		$this->de_terceiro( 'Joaquim da Silva', $this->email );
		Privacidade::apagar( $this->email );
		$r = Privacidade::apagar( $this->email );
		$this->assertFalse( $r['items_removed'] );
		$this->assertTrue( $r['done'] );
		$r2 = Privacidade::apagar( 'ninguem@example.org' );
		$this->assertFalse( $r2['items_removed'] );
		$this->assertFalse( $r2['items_retained'] );
		$this->assertTrue( $r2['done'] );
	}

	public function test_apagar_em_lotes_termina_so_quando_acaba(): void {
		add_filter( 'agenda_maisblog_privacidade_por_pagina', static fn() => 2 );
		$ids = [];
		for ( $i = 0; $i < 3; $i++ ) {
			$ids[] = $this->de_terceiro( 'Joaquim da Silva', $this->email, 'Evento ' . $i );
		}
		$r1 = Privacidade::apagar( $this->email, 1 );
		$this->assertFalse( $r1['done'] );
		$r2 = Privacidade::apagar( $this->email, 2 );
		$this->assertTrue( $r2['done'] );
		foreach ( $ids as $id ) {
			$this->assertSame( '', (string) get_post_meta( $id, '_agenda_enviado_por_contato', true ) );
		}
		remove_all_filters( 'agenda_maisblog_privacidade_por_pagina' );
	}

	public function test_fluxo_completo_nao_deixa_dado_pessoal_no_log(): void {
		global $wpdb;
		$local = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => 'Teatro Municipal' ] );
		wp_set_object_terms( $local, 'americana', 'agenda_cidade' );
		$data  = wp_date( 'Y-m-d', time() + 10 * DAY_IN_SECONDS );
		$dados = static fn( int $capa ): array => [
			'titulo'    => 'Show Do Fluxo',
			'descricao' => 'Uma noite de música.',
			'cidade'    => 'americana',
			'categoria' => 'show',
			'local_id'  => $local,
			'gratuito'  => '1',
			'regra'     => [ 'tipo' => 'unico', 'data' => $data, 'hora_inicio' => '20:00', 'hora_fim' => '22:00' ],
			'capa_id'   => $capa,
		];

		$r = Envio::enviar( $this->org, $dados( Fabrica::capa( 0, $this->org ) ) );
		$this->assertNotWPError( $r );
		$id = $r['evento_id'];

		$motivo = 'Ligue para Marilda Quintino no 19987654321 ou escreva para ' . $this->email . ' e corrija a data';
		$this->assertTrue( Curadoria::rejeitar( $id, $this->curador, EventoDados::versao( $id ), $motivo ) );

		$r2 = Envio::enviar( $this->org, $dados( Fabrica::capa( 0, $this->org ) ), $id );
		$this->assertNotWPError( $r2 );
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertTrue( Curadoria::aprovar( $id, $this->curador, EventoDados::versao( $id ) ) );

		// curador cadastra em nome de terceiro: os campos pessoais só aparecem como "alterado"
		update_post_meta( $id, '_agenda_enviado_por_nome', 'Joaquim da Silva' );
		update_post_meta( $id, '_agenda_enviado_por_contato', 'joaquim@example.org' );
		$antes  = [ 'enviado_por_nome' => '', 'enviado_por_contato' => '' ];
		$depois = [ 'enviado_por_nome' => 'Joaquim da Silva', 'enviado_por_contato' => 'joaquim@example.org' ];
		Log::registrar( $this->curador, 'editado', 'evento', $id, EventoDados::diferencas( $antes, $depois ) );

		$linhas = (array) $wpdb->get_results( 'SELECT acao, dados FROM ' . Instalador::tabela_log() ); // phpcs:ignore WordPress.DB.PreparedSQL
		$this->assertNotEmpty( $linhas );
		$acoes = array_column( $linhas, 'acao' );
		$this->assertContains( 'enviado', $acoes );
		$this->assertContains( 'rejeitado', $acoes );
		$this->assertContains( 'aprovado', $acoes );
		$sensiveis = [ $this->email, '19987654321', 'Marilda', 'Quintino', 'Joaquim', 'joaquim@example.org', 'Ligue para', 'corrija a data' ];
		foreach ( $linhas as $linha ) {
			foreach ( $sensiveis as $s ) {
				$this->assertStringNotContainsStringIgnoringCase( $s, $linha->acao . ' ' . $linha->dados, 'agenda_log (' . $linha->acao . ') contém "' . $s . '"' );
			}
		}
		$rejeitado = array_values( array_filter( $linhas, static fn( $l ) => 'rejeitado' === $l->acao ) )[0];
		$this->assertSame( [ 'motivo_tamanho' => mb_strlen( $motivo ) ], json_decode( $rejeitado->dados, true ) );
	}
}
