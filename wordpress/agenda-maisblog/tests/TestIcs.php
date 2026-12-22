<?php
namespace MaisBlog\Agenda\Tests;

use DateTimeImmutable;
use MaisBlog\Agenda\Ics;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Publico;
use MaisBlog\Agenda\Tipos;
use MaisBlog\Agenda\Vista\EventoVista;

/** Arquivo .ics, rota e botões da página do evento (Plano 3, Task 5). "Agora" fixo: 2026-12-01 10:00 (UTC-3). */
final class TestIcs extends AgendaTestCase {

	private DateTimeImmutable $agora;
	private string $uri_original = '';

	public function tear_down(): void {
		$_SERVER['REQUEST_URI'] = $this->uri_original; // go_to() muda a URL da requisição: não vaza para outros testes.
		parent::tear_down();
	}

	public function set_up(): void {
		parent::set_up();
		$this->uri_original = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		update_option( 'timezone_string', 'America/Sao_Paulo' );
		$this->set_permalink_structure( '/%postname%/' );
		Tipos::registrar();
		Publico::registrar_rotas();
		flush_rewrite_rules();
		$this->agora = new DateTimeImmutable( '2026-12-01 10:00:00', wp_timezone() );
	}

	private function evento( string $titulo = 'Show de Natal', array $datas = [ [ '2026-12-20 20:00:00', '2026-12-20 23:00:00' ] ], array $args = [] ): int {
		$id = Fabrica::evento( $args + [ 'titulo' => $titulo, 'regra' => [ 'tipo' => 'unico', 'data' => '2026-12-20', 'hora_inicio' => '20:00', 'hora_fim' => '23:00' ] ] );
		Ocorrencias::sincronizar( $id, array_map( static fn( $d ) => [ 'inicio' => $d[0], 'fim' => $d[1] ], $datas ) );
		return $id;
	}

	private function ics( int $id ): ?string {
		return Ics::evento( $id, $this->agora );
	}

	/** Linhas lógicas (desdobradas) do arquivo. */
	private function linhas( string $ics ): array {
		return explode( "\r\n", rtrim( preg_replace( "/\r\n[ \t]/", '', $ics ), "\r\n" ) );
	}

	public function test_ics_tem_um_vevent_por_ocorrencia_futura(): void {
		$id  = $this->evento( 'Temporada', [ [ '2026-12-10 20:00:00', '2026-12-10 22:00:00' ], [ '2026-12-11 20:00:00', '2026-12-11 22:00:00' ], [ '2026-12-12 20:00:00', '2026-12-12 22:00:00' ] ] );
		$ics = $this->ics( $id );
		$this->assertSame( 3, substr_count( $ics, 'BEGIN:VEVENT' ) );
		$this->assertSame( 3, substr_count( $ics, 'END:VEVENT' ) );
		$this->assertStringStartsWith( "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//maisblog//agenda//PT-BR\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\n", $ics );
		$this->assertStringEndsWith( "END:VCALENDAR\r\n", $ics );
		$this->assertStringContainsString( 'SUMMARY:Temporada', $ics );
		$this->assertStringContainsString( 'URL:' . get_permalink( $id ), $ics );
	}

	public function test_ics_horario_em_utc(): void {
		$ics = $this->ics( $this->evento() );
		$this->assertStringContainsString( 'DTSTART:20261220T230000Z', $ics, '20:00 em Brasília = 23:00Z' );
		$this->assertStringContainsString( 'DTEND:20261221T020000Z', $ics );
		$this->assertMatchesRegularExpression( '/DTSTAMP:\d{8}T\d{6}Z/', $ics );
	}

	public function test_ics_madrugada_termina_no_dia_seguinte(): void {
		$id  = $this->evento( 'Balada', [ [ '2026-12-10 22:00:00', '2026-12-11 02:00:00' ] ] );
		$ics = $this->ics( $id );
		$this->assertStringContainsString( 'DTSTART:20261211T010000Z', $ics );
		$this->assertStringContainsString( 'DTEND:20261211T050000Z', $ics );
	}

	public function test_ics_sem_datas_canceladas_nem_passadas(): void {
		$id = $this->evento( 'Mista', [ [ '2026-11-20 20:00:00', '2026-11-20 22:00:00' ], [ '2026-12-10 20:00:00', '2026-12-10 22:00:00' ], [ '2026-12-11 20:00:00', '2026-12-11 22:00:00' ] ] );
		foreach ( Ocorrencias::do_evento( $id ) as $o ) {
			if ( str_starts_with( $o->inicio, '2026-12-11' ) ) {
				Ocorrencias::cancelar( (int) $o->id );
			}
		}
		$ics = $this->ics( $id );
		$this->assertSame( 1, substr_count( $ics, 'BEGIN:VEVENT' ) );
		$this->assertStringContainsString( 'DTSTART:20261210T230000Z', $ics );
		$this->assertStringNotContainsString( '20261120', $ics );
		$this->assertStringNotContainsString( '20261211T230000Z', $ics, 'a data cancelada (dia 11, 20:00) não entra' );
	}

	public function test_ics_com_tudo_passado_ou_cancelado_e_null(): void {
		$passado = $this->evento( 'Passado', [ [ '2026-11-20 20:00:00', '2026-11-20 22:00:00' ] ] );
		$this->assertNull( $this->ics( $passado ) );
	}

	public function test_ics_de_evento_cancelado_e_null(): void {
		$id = $this->evento( 'Cancelado', [ [ '2026-12-20 20:00:00', '2026-12-20 22:00:00' ] ], [ 'cancelado' => true ] );
		$this->assertNull( $this->ics( $id ) );
	}

	public function test_ics_de_nao_publicado_e_null_e_a_rota_da_404(): void {
		$casos = [
			'pendente'  => $this->evento( 'Pendente', [ [ '2026-12-20 20:00:00', '2026-12-20 22:00:00' ] ], [ 'status' => 'pending' ] ),
			'privado'   => $this->evento( 'Privado', [ [ '2026-12-20 20:00:00', '2026-12-20 22:00:00' ] ], [ 'status' => 'private' ] ),
			'rascunho'  => $this->evento( 'Rascunho', [ [ '2026-12-20 20:00:00', '2026-12-20 22:00:00' ] ], [ 'status' => 'draft' ] ),
		];
		$senha = $this->evento( 'Senha', [ [ '2026-12-20 20:00:00', '2026-12-20 22:00:00' ] ] );
		Fabrica::forcar_senha( $senha, 'x' );
		$casos['senha'] = $senha;
		wp_update_post( [ 'ID' => $casos['pendente'], 'post_status' => 'agenda_rejeitado' ] );
		foreach ( $casos as $nome => $id ) {
			$this->assertNull( $this->ics( $id ), $nome );
		}
		$this->assertNull( $this->ics( 999999 ), 'inexistente' );
		foreach ( [ 'pendente', 'senha' ] as $nome ) {
			$slug = get_post_field( 'post_name', $casos[ $nome ] );
			$this->go_to( home_url( '/agenda/evento/' . $slug . '/ics/' ) );
			Publico::bloquear_nao_publicado();
			Publico::entregar_ics();
			$this->assertTrue( is_404(), $nome . ': mesma resposta de inexistente' );
		}
	}

	public function test_ics_escapa_e_dobra_linhas(): void {
		$id  = $this->evento( "Show; com, vírgula \\ e\nquebra " . str_repeat( 'ção ', 40 ) );
		wp_update_post( wp_slash( [ 'ID' => $id, 'post_title' => "Show; com, vírgula \\ e\nquebra " . str_repeat( 'ção ', 40 ), 'post_content' => "Linha 1;\nLinha 2, com vírgula \\ e " . str_repeat( 'á', 200 ) ] ) );
		$ics = $this->ics( $id );
		$this->assertStringContainsString( 'Show\; com\, vírgula \\\\ e\nquebra', implode( '', $this->linhas( $ics ) ) );
		foreach ( explode( "\r\n", $ics ) as $linha ) {
			$this->assertLessThanOrEqual( 75, strlen( $linha ), 'linha > 75 octetos: ' . $linha );
			$this->assertTrue( mb_check_encoding( $linha, 'UTF-8' ), 'a dobra partiu um caractere UTF-8' );
		}
		$sem_crlf = preg_replace( "/\r\n/", '', $ics );
		$this->assertStringNotContainsString( "\n", $sem_crlf );
		$this->assertStringNotContainsString( "\r", $sem_crlf );
		$descricao = implode( '', array_filter( $this->linhas( $ics ), static fn( $l ) => str_starts_with( $l, 'DESCRIPTION:' ) ) );
		$this->assertLessThanOrEqual( 500 + strlen( 'DESCRIPTION:' ) + 60, strlen( $descricao ), 'descrição limitada a ~500 caracteres' );
	}

	public function test_uid_estavel(): void {
		$id = $this->evento();
		$a  = $this->ics( $id );
		$b  = Ics::evento( $id, $this->agora->modify( '+3 hours' ) );
		preg_match( '/UID:(\S+)/', $a, $ma );
		preg_match( '/UID:(\S+)/', $b, $mb );
		$this->assertSame( $ma[1], $mb[1] );
		$this->assertMatchesRegularExpression( '/^agenda-\d+@[a-z0-9.\-:]+$/i', $ma[1] );
	}

	public function test_rota_ics_nao_e_sequestrada_por_query_string(): void {
		$id   = $this->evento();
		$slug = get_post_field( 'post_name', $id );
		$this->go_to( home_url( '/agenda/?agenda_ics=1' ) );
		$this->assertSame( '', (string) get_query_var( 'agenda_ics' ) );
		$this->go_to( home_url( '/agenda/evento/' . $slug . '/?agenda_ics=1' ) );
		$this->assertSame( '', (string) get_query_var( 'agenda_ics' ) );
		$this->go_to( home_url( '/agenda/evento/' . $slug . '/ics/' ) );
		$this->assertSame( '1', (string) get_query_var( 'agenda_ics' ), 'a rota certa vale' );
		$this->assertSame( Ics::url( $id ), home_url( '/agenda/evento/' . $slug . '/ics/' ) );
	}

	public function test_cabecalhos_do_ics(): void {
		$id = $this->evento();
		$h  = Ics::cabecalhos( $id );
		$this->assertSame( 'text/calendar; charset=utf-8', $h['Content-Type'] );
		$this->assertSame( 'attachment; filename="' . get_post_field( 'post_name', $id ) . '.ics"', $h['Content-Disposition'] );
		$this->assertSame( 'noindex', $h['X-Robots-Tag'] );
	}

	public function test_pagina_tem_link_do_ics_e_compartilhar_whatsapp_codificado(): void {
		$id   = $this->evento( 'Show & Cia' );
		$html = EventoVista::render( $id );
		$this->assertStringContainsString( 'href="' . esc_url( Ics::url( $id ) ) . '"', $html );
		$this->assertStringContainsString( 'Adicionar ao calendário', $html );
		$esperado = 'https://wa.me/?text=' . rawurlencode( 'Show & Cia ' . get_permalink( $id ) );
		$this->assertStringContainsString( esc_url( $esperado ), $html );
		$this->assertStringContainsString( 'data-agenda-copiar', $html );
		$this->assertStringContainsString( 'hidden', substr( $html, (int) strpos( $html, 'data-agenda-copiar' ) - 80, 120 ), 'sem JS o botão copiar fica escondido' );
	}

	public function test_sem_ics_sem_botao(): void {
		$id   = $this->evento( 'Cancelado', [ [ '2026-12-20 20:00:00', '2026-12-20 22:00:00' ] ], [ 'cancelado' => true ] );
		$html = EventoVista::render( $id );
		$this->assertStringNotContainsString( 'Adicionar ao calendário', $html );
		$this->assertStringContainsString( 'wa.me', $html );
	}

	public function test_selo_patrocinado_na_pagina(): void {
		$id = $this->evento();
		update_post_meta( $id, '_agenda_nivel_patrocinio', 'patrocinado' );
		$this->assertStringContainsString( 'agenda__selo--patrocinado', EventoVista::render( $id ) );
	}

	public function test_pagina_tem_bloco_de_data_e_hero(): void {
		$id = $this->evento( 'Com data', [ [ '2099-12-20 20:00:00', '2099-12-20 22:00:00' ] ] );
		$html = EventoVista::render( $id );
		$this->assertStringContainsString( 'agenda__bloco-data', $html );
		$this->assertMatchesRegularExpression( '#<small>dez</small>\s*<strong>20</strong>#', $html );
	}
}
