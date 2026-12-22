<?php
namespace MaisBlog\Agenda\Tests;

use DateTimeImmutable;
use MaisBlog\Agenda\Calendario;
use MaisBlog\Agenda\Consulta;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Publico;
use MaisBlog\Agenda\Tipos;
use MaisBlog\Agenda\Vista\CalendarioVista;

/** Calendário em grade mensal e semanal (Plano 3, Task 3). "Agora" fixo: 2026-12-01 (terça), 10:00. */
final class TestCalendario extends AgendaTestCase {

	private DateTimeImmutable $agora;

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'America/Sao_Paulo' );
		$this->set_permalink_structure( '/%postname%/' );
		Tipos::registrar();
		Publico::registrar_rotas();
		flush_rewrite_rules();
		$this->agora = new DateTimeImmutable( '2026-12-01 10:00:00', wp_timezone() );
	}

	private function regra( string $data, string $ini = '20:00', string $fim = '23:00' ): array {
		return [ 'tipo' => 'unico', 'data' => $data, 'hora_inicio' => $ini, 'hora_fim' => $fim ];
	}

	private function evento( string $data, array $args = [] ): int {
		return Fabrica::evento( $args + [ 'regra' => $this->regra( $data ) ] );
	}

	/** @return string[] títulos do dia $data na estrutura devolvida por Calendario::mes(). */
	private function titulos_do_dia( array $mes, string $data ): array {
		foreach ( $mes['semanas'] as $semana ) {
			foreach ( $semana as $dia ) {
				if ( $dia['data'] === $data ) {
					return array_column( $dia['itens'], 'titulo' );
				}
			}
		}
		$this->fail( "Dia $data não está na grade." );
	}

	public function test_mes_dezembro_2026_tem_semanas_completas(): void {
		$this->assertSame( 1, Calendario::PRIMEIRO_DIA, 'a semana começa na segunda (aprovado pelo dono)' );
		$m = Calendario::mes( '2026-12', [], $this->agora );
		$this->assertSame( '2026-12-01', $m['inicio'] );
		$this->assertCount( 5, $m['semanas'] );
		foreach ( $m['semanas'] as $semana ) {
			$this->assertCount( 7, $semana );
		}
		$this->assertSame( '2026-11-30', $m['semanas'][0][0]['data'], '2026-12-01 é terça: a grade começa na segunda anterior' );
		$this->assertSame( '2027-01-03', $m['semanas'][4][6]['data'] );
	}

	public function test_dias_fora_do_mes_marcados(): void {
		$m = Calendario::mes( '2026-12', [], $this->agora );
		$this->assertFalse( $m['semanas'][0][0]['do_mes'] );
		$this->assertTrue( $m['semanas'][0][1]['do_mes'] );
		$this->assertFalse( $m['semanas'][4][6]['do_mes'] );
		$this->assertTrue( $m['semanas'][0][1]['hoje'] );
		$this->assertFalse( $m['semanas'][0][2]['hoje'] );
	}

	public function test_calendario_sem_fim_ocupa_so_o_dia(): void {
		$this->evento( '2026-12-20', [ 'titulo' => 'Sem fim', 'regra' => $this->regra( '2026-12-20', '18:00', '' ) ] );
		$m = Calendario::mes( '2026-12', [], $this->agora );
		$this->assertSame( [ 'Sem fim' ], $this->titulos_do_dia( $m, '2026-12-20' ) );
		$this->assertSame( [], $this->titulos_do_dia( $m, '2026-12-21' ) );
		$this->assertSame( [ '2026-12-20' ], Calendario::dias_da_ocorrencia( '2026-12-20 18:00:00', '2026-12-21 00:00:00' ) );
	}

	public function test_evento_madrugada_so_no_dia_do_inicio(): void {
		$this->evento( '2026-12-10', [ 'titulo' => 'Balada', 'regra' => $this->regra( '2026-12-10', '22:00', '02:00' ) ] );
		$m = Calendario::mes( '2026-12', [], $this->agora );
		$this->assertSame( [ 'Balada' ], $this->titulos_do_dia( $m, '2026-12-10' ) );
		$this->assertSame( [], $this->titulos_do_dia( $m, '2026-12-11' ) );
		$this->assertSame( [ '2026-12-10' ], Calendario::dias_da_ocorrencia( '2026-12-10 22:00:00', '2026-12-11 02:00:00' ) );
		$this->assertSame( [ '2026-12-10', '2026-12-11' ], Calendario::dias_da_ocorrencia( '2026-12-10 22:00:00', '2026-12-11 06:00:00' ), 'fim às 06:00 já conta o dia seguinte' );
	}

	public function test_evento_de_tres_dias_aparece_nos_tres(): void {
		$id = $this->evento( '2026-12-10', [ 'titulo' => 'Festival' ] );
		Ocorrencias::sincronizar( $id, [ [ 'inicio' => '2026-12-10 18:00:00', 'fim' => '2026-12-12 22:00:00' ] ] );
		$m = Calendario::mes( '2026-12', [], $this->agora );
		foreach ( [ '2026-12-10', '2026-12-11', '2026-12-12' ] as $dia ) {
			$this->assertSame( [ 'Festival' ], $this->titulos_do_dia( $m, $dia ), $dia );
		}
		$this->assertSame( [], $this->titulos_do_dia( $m, '2026-12-13' ) );
	}

	public function test_navegacao_dezembro_para_janeiro_e_volta(): void {
		$dez = Calendario::mes( '2026-12', [], $this->agora );
		$this->assertSame( '2027-01', $dez['proximo'] );
		$this->assertSame( '2026-11', $dez['anterior'] );
		$jan = Calendario::mes( $dez['proximo'], [], $this->agora );
		$this->assertSame( '2027-01-01', $jan['inicio'] );
		$this->assertSame( '2026-12', $jan['anterior'] );
	}

	public function test_mes_alem_de_12_meses_vira_mes_atual(): void {
		foreach ( [ '2028-05', '2025-01', 'lixo', '' ] as $ym ) {
			$this->assertSame( '2026-12-01', Calendario::mes( $ym, [], $this->agora )['inicio'], $ym );
		}
		$this->assertSame( '2027-12-01', Calendario::mes( '2027-12', [], $this->agora )['inicio'], '12 meses à frente ainda vale' );
		$this->assertSame( '', Calendario::mes( '2027-12', [], $this->agora )['proximo'], 'sem link além do limite' );
		$this->assertSame( '', Calendario::mes( '2025-12', [], $this->agora )['anterior'], 'sem link além do limite' );
	}

	public function test_grade_so_mostra_publicado(): void {
		$this->evento( '2026-12-10', [ 'titulo' => 'No ar' ] );
		$this->evento( '2026-12-10', [ 'titulo' => 'Pendente', 'status' => 'pending' ] );
		$this->evento( '2026-12-10', [ 'titulo' => 'Privado', 'status' => 'private' ] );
		$this->evento( '2026-12-10', [ 'titulo' => 'Lixeira', 'status' => 'trash' ] );
		$senha = $this->evento( '2026-12-10', [ 'titulo' => 'Com senha' ] );
		Fabrica::forcar_senha( $senha, 'segredo' );
		$cancelado = $this->evento( '2026-12-10', [ 'titulo' => 'Cancelado', 'cancelado' => true ] );
		$dia_cancelado = $this->evento( '2026-12-10', [ 'titulo' => 'Dia cancelado' ] );
		foreach ( Ocorrencias::do_evento( $dia_cancelado ) as $o ) {
			Ocorrencias::cancelar( (int) $o->id );
		}
		$m = Calendario::mes( '2026-12', [], $this->agora );
		$this->assertSame( [ 'No ar' ], $this->titulos_do_dia( $m, '2026-12-10' ) );
		$this->assertNotSame( 0, $cancelado );
	}

	public function test_filtros_de_cidade_categoria_preco_e_busca_valem_na_grade(): void {
		$this->evento( '2026-12-10', [ 'titulo' => 'Show em Americana', 'cidade' => 'americana', 'categoria' => 'show', 'gratuito' => true ] );
		$this->evento( '2026-12-10', [ 'titulo' => 'Teatro em Nova Odessa', 'cidade' => 'nova-odessa', 'categoria' => 'teatro', 'gratuito' => false ] );
		$vai = fn( array $f ): array => $this->titulos_do_dia( Calendario::mes( '2026-12', $f, $this->agora ), '2026-12-10' );
		$this->assertSame( [ 'Show em Americana' ], $vai( [ 'cidade' => 'americana' ] ) );
		$this->assertSame( [ 'Teatro em Nova Odessa' ], $vai( [ 'categoria' => 'teatro' ] ) );
		$this->assertSame( [ 'Show em Americana' ], $vai( [ 'preco' => 'gratuito' ] ) );
		$this->assertSame( [ 'Teatro em Nova Odessa' ], $vai( [ 'q' => 'Odessa' ] ) );
		$this->assertSame( [], $vai( [ 'cidade' => 'americana', 'categoria' => 'teatro' ] ) );
		$this->assertSame( [], $vai( [ 'categoria' => 'nao-existe' ] ), 'slug desconhecido nunca ignora o filtro' );
	}

	public function test_celula_mostra_3_e_mais_n_com_link_do_dia(): void {
		for ( $i = 1; $i <= 5; $i++ ) {
			$this->evento( '2026-12-10', [ 'titulo' => "Evento $i", 'regra' => $this->regra( '2026-12-10', sprintf( '%02d:00', 10 + $i ), '23:00' ) ] );
		}
		$html = CalendarioVista::mes( [ 'visao' => 'mes', 'mes' => '2026-12', 'agora' => $this->agora ] );
		$this->assertSame( 3, preg_match_all( '/class="agenda__grade-evento/', $html ) );
		$this->assertStringContainsString( '+2 mais', $html );
		$this->assertStringContainsString( 'periodo=intervalo&#038;de=2026-12-10&#038;ate=2026-12-10', $html );
		$this->assertStringNotContainsString( 'Evento 4', $html );
	}

	public function test_semana_tem_7_dias_e_navega(): void {
		$s = Calendario::semana( '2026-12-09', [], $this->agora );
		$this->assertCount( 7, $s['dias'] );
		$this->assertSame( '2026-12-07', $s['dias'][0]['data'] );
		$this->assertSame( '2026-12-13', $s['dias'][6]['data'] );
		$this->assertSame( '2026-11-30', $s['anterior'] );
		$this->assertSame( '2026-12-14', $s['proximo'] );
		$this->assertTrue( $s['dias'][2]['hoje'] === false );
		$this->assertTrue( Calendario::semana( '2026-12-01', [], $this->agora )['dias'][1]['hoje'] );
		$this->assertSame( '2026-11-30', Calendario::semana( 'lixo', [], $this->agora )['dias'][0]['data'], 'inválida ⇒ semana de hoje' );
		$this->evento( '2026-12-09', [ 'titulo' => 'Quarta' ] );
		$this->assertSame( [ 'Quarta' ], array_column( Calendario::semana( '2026-12-09', [], $this->agora )['dias'][2]['itens'], 'titulo' ) );
	}

	public function test_limite_marca_cortado(): void {
		for ( $i = 1; $i <= 3; $i++ ) {
			$this->evento( '2026-12-10', [ 'titulo' => "E$i" ] );
		}
		$this->assertFalse( Calendario::mes( '2026-12', [], $this->agora )['cortado'] );
		add_filter( 'agenda_maisblog_calendario_limite', static fn() => 2 );
		$m = Calendario::mes( '2026-12', [], $this->agora );
		$this->assertTrue( $m['cortado'] );
		$this->assertCount( 2, $this->titulos_do_dia( $m, '2026-12-10' ) );
		$html = CalendarioVista::mes( [ 'visao' => 'mes', 'mes' => '2026-12', 'agora' => $this->agora ] );
		$this->assertStringContainsString( 'Mostrando parte dos eventos', $html );
	}

	public function test_no_intervalo_e_ocorrencias_dao_o_mesmo_where(): void {
		$this->evento( '2026-12-10', [ 'titulo' => 'A', 'cidade' => 'americana', 'categoria' => 'show' ] );
		$this->evento( '2026-12-11', [ 'titulo' => 'B', 'cidade' => 'nova-odessa', 'categoria' => 'show', 'gratuito' => false ] );
		$this->evento( '2026-12-12', [ 'titulo' => 'C', 'cidade' => 'americana', 'categoria' => 'teatro' ] );
		$ids = static fn( array $r ): array => array_map( static fn( $i ) => $i['ocorrencia_id'], $r['itens'] );
		foreach ( [ [], [ 'cidade' => 'americana' ], [ 'categoria' => 'show' ], [ 'preco' => 'pago' ], [ 'q' => 'B' ], [ 'categoria' => 'x' ] ] as $f ) {
			$a = Consulta::ocorrencias( $f + [ 'agora' => $this->agora, 'periodo' => 'intervalo', 'de' => '2026-12-01', 'ate' => '2026-12-31', 'por_pagina' => 100 ] );
			$b = Consulta::no_intervalo( $f, '2026-12-01 00:00:00', '2026-12-31 23:59:59' );
			$this->assertSame( $ids( $a ), $ids( $b ), wp_json_encode( $f ) );
			$this->assertSame( $a['total'], $b['total'] );
			$this->assertFalse( $b['cortado'] );
		}
	}

	public function test_vista_mes_tem_tabela_acessivel(): void {
		$html = CalendarioVista::mes( [ 'visao' => 'mes', 'mes' => '2026-12', 'agora' => $this->agora ] );
		$this->assertStringContainsString( '<table class="agenda__grade"', $html );
		$this->assertMatchesRegularExpression( '#<caption[^>]*>\s*dezembro de 2026\s*</caption>#iu', $html );
		$this->assertSame( 7, preg_match_all( '#<th scope="col"#', $html ) );
		$this->assertSame( 35, preg_match_all( '#<td class="agenda__grade-dia#', $html ) );
		$this->assertMatchesRegularExpression( '#rel="nofollow"#', $html );
		$this->assertStringContainsString( 'mes=2027-01', $html );
	}

	public function test_vista_semana_lista_os_dias(): void {
		$this->evento( '2026-12-09', [ 'titulo' => 'Quarta de show' ] );
		$html = CalendarioVista::semana( [ 'visao' => 'semana', 'semana' => '2026-12-09', 'agora' => $this->agora ] );
		$this->assertSame( 7, preg_match_all( '#<section class="agenda__col#', $html ) );
		$this->assertStringContainsString( 'Quarta de show', $html );
		$this->assertStringContainsString( 'semana=2026-12-14', $html );
	}

	public function test_lista_vista_desvia_para_calendario(): void {
		$this->evento( '2026-12-10', [ 'titulo' => 'Dia 10' ] );
		$mes = Publico::render_lista( [ 'visao' => 'mes', 'mes' => '2026-12', 'agora' => $this->agora ] );
		$this->assertStringContainsString( '<table class="agenda__grade"', $mes );
		$this->assertStringNotContainsString( 'agenda__semana"', $mes, 'sem a faixa de 7 dias na grade' );
		$sem = Publico::render_lista( [ 'visao' => 'semana', 'semana' => '2026-12-07', 'agora' => $this->agora ] );
		$this->assertStringContainsString( 'agenda__semana-colunas', $sem );
		$lista = Publico::render_lista( [ 'agora' => $this->agora ] );
		$this->assertStringNotContainsString( '<table', $lista );
	}
}
