<?php
namespace MaisBlog\Agenda\Tests;

use DateTimeImmutable;
use DateTimeZone;
use MaisBlog\Agenda\Consulta;
use MaisBlog\Agenda\Ocorrencias;

class TestConsulta extends AgendaTestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'America/Sao_Paulo' ); // o fuso do site em produção
	}

	private function agora( string $s = '2026-12-01 10:00:00' ): DateTimeImmutable {
		return new DateTimeImmutable( $s, new DateTimeZone( 'America/Sao_Paulo' ) );
	}

	private function unico( string $data, string $ini = '20:00', string $fim = '23:00' ): array {
		return [ 'tipo' => 'unico', 'data' => $data, 'hora_inicio' => $ini, 'hora_fim' => $fim ];
	}

	private function consulta( array $f = [] ): array {
		return Consulta::ocorrencias( $f + [ 'agora' => $this->agora() ] );
	}

	private function ids( array $r ): array {
		return array_map( 'intval', array_column( $r['itens'], 'evento_id' ) );
	}

	public function test_so_publicados(): void {
		$regra = $this->unico( '2026-12-10' );
		Fabrica::evento( [ 'status' => 'pending', 'regra' => $regra ] );
		Fabrica::evento( [ 'status' => 'draft', 'regra' => $regra ] );
		Fabrica::evento( [ 'status' => 'agenda_rejeitado', 'regra' => $regra ] );
		Fabrica::evento( [ 'status' => 'trash', 'regra' => $regra ] );
		$ok = Fabrica::evento( [ 'regra' => $regra ] );

		$r = $this->consulta();
		$this->assertSame( [ $ok ], $this->ids( $r ) );
		$this->assertSame( 1, $r['total'] );
	}

	public function test_so_post_type_agenda_evento(): void {
		$post = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		Ocorrencias::sincronizar( $post, [ [ 'inicio' => '2026-12-10 20:00:00', 'fim' => '2026-12-10 22:00:00' ] ] );
		$this->assertSame( 0, $this->consulta()['total'] );
		$this->assertFalse( Consulta::evento_visivel( $post ) );
	}

	public function test_filtro_cidade_categoria_preco(): void {
		$regra = $this->unico( '2026-12-10' );
		$a     = Fabrica::evento( [ 'regra' => $regra, 'cidade' => 'americana', 'categoria' => 'musica', 'gratuito' => true ] );
		$b     = Fabrica::evento( [ 'regra' => $regra, 'cidade' => 'nova-odessa', 'categoria' => 'teatro', 'gratuito' => false ] );
		$c     = Fabrica::evento( [ 'regra' => $regra, 'cidade' => 'americana', 'categoria' => 'teatro', 'gratuito' => false ] );

		$this->assertEqualsCanonicalizing( [ $a, $c ], $this->ids( $this->consulta( [ 'cidade' => 'americana' ] ) ) );
		$this->assertSame( [ $b ], $this->ids( $this->consulta( [ 'cidade' => 'nova-odessa' ] ) ) );
		$this->assertEqualsCanonicalizing( [ $b, $c ], $this->ids( $this->consulta( [ 'categoria' => 'teatro' ] ) ) );
		$this->assertSame( [ $a ], $this->ids( $this->consulta( [ 'preco' => 'gratuito' ] ) ) );
		$this->assertEqualsCanonicalizing( [ $b, $c ], $this->ids( $this->consulta( [ 'preco' => 'pago' ] ) ) );
		$this->assertSame( [ $c ], $this->ids( $this->consulta( [ 'cidade' => 'americana', 'categoria' => 'teatro', 'preco' => 'pago' ] ) ) );
	}

	public function test_unknown_cidade_retorna_vazio(): void {
		Fabrica::evento( [ 'regra' => $this->unico( '2026-12-10' ), 'cidade' => 'americana' ] );
		$r = $this->consulta( [ 'cidade' => 'inexistente' ] );
		$this->assertSame( [], $r['itens'] );
		$this->assertSame( 0, $r['total'] );
		$this->assertSame( 0, $this->consulta( [ 'categoria' => 'inexistente' ] )['total'] );
	}

	public function test_cancelado_some_da_lista_mas_pagina_visivel(): void {
		$id = Fabrica::evento( [ 'regra' => $this->unico( '2026-12-10' ), 'cancelado' => true ] );
		$r  = $this->consulta();
		$this->assertSame( [], $r['itens'] );
		$this->assertSame( 0, $r['total'] );
		$this->assertTrue( Consulta::evento_visivel( $id ) );
	}

	public function test_evento_cancelado_so_pela_meta_some(): void {
		$id = Fabrica::evento( [ 'regra' => $this->unico( '2026-12-10' ) ] );
		update_post_meta( $id, '_agenda_cancelado', true );
		$this->assertSame( 0, $this->consulta()['total'] );
		update_post_meta( $id, '_agenda_cancelado', false );
		$this->assertSame( 1, $this->consulta()['total'] );
	}

	public function test_ocorrencia_cancelada_some(): void {
		$regra = [ 'tipo' => 'semanal', 'dias' => [ 5 ], 'hora_inicio' => '20:00', 'hora_fim' => '23:00', 'de' => '2026-12-01', 'ate' => '2026-12-31' ];
		$id    = Fabrica::evento( [ 'regra' => $regra ] );
		foreach ( Ocorrencias::do_evento( $id ) as $o ) {
			if ( '2026-12-11' === substr( $o->inicio, 0, 10 ) ) {
				Ocorrencias::cancelar( (int) $o->id );
			}
		}
		$r = $this->consulta();
		$this->assertSame( 3, $r['total'] );
		$this->assertSame(
			[ '2026-12-04', '2026-12-18', '2026-12-25' ],
			array_map( fn( $i ) => substr( $i['inicio'], 0, 10 ), $r['itens'] )
		);
	}

	public function test_show_cruzando_meia_noite_aparece_em_hoje(): void {
		$id = Fabrica::evento( [ 'regra' => $this->unico( '2026-12-04', '22:00', '02:00' ) ] );
		$r  = $this->consulta( [ 'periodo' => 'hoje', 'agora' => $this->agora( '2026-12-04 23:30:00' ) ] );
		$this->assertSame( [ $id ], $this->ids( $r ) );
		$r = $this->consulta( [ 'periodo' => 'hoje', 'agora' => $this->agora( '2026-12-05 00:30:00' ) ] );
		$this->assertSame( [ $id ], $this->ids( $r ) );
		$r = $this->consulta( [ 'periodo' => 'hoje', 'agora' => $this->agora( '2026-12-05 02:30:00' ) ] );
		$this->assertSame( [], $this->ids( $r ) );
	}

	public function test_hoje_respeita_fuso_do_site(): void {
		Fabrica::evento( [ 'regra' => $this->unico( '2026-12-05', '09:00', '10:00' ) ] );
		// 23:50 de 04/12 em SP já é 02:50 de 05/12 em UTC; "hoje" ainda é 04/12.
		$this->assertSame( 0, $this->consulta( [ 'periodo' => 'hoje', 'agora' => $this->agora( '2026-12-04 23:50:00' ) ] )['total'] );
		$this->assertSame( 1, $this->consulta( [ 'periodo' => 'hoje', 'agora' => $this->agora( '2026-12-05 00:10:00' ) ] )['total'] );
	}

	public function test_busca_sem_acento(): void {
		$regra = $this->unico( '2026-12-10' );
		$id    = Fabrica::evento( [ 'regra' => $regra, 'titulo' => 'Música ao vivo no Moon' ] );
		Fabrica::evento( [ 'regra' => $regra, 'titulo' => 'Teatro infantil' ] );
		$com_desc = Fabrica::evento( [ 'regra' => $regra, 'titulo' => 'Sarau', 'descricao' => 'Noite de MÚSICA e poesia' ] );

		$this->assertEqualsCanonicalizing( [ $id, $com_desc ], $this->ids( $this->consulta( [ 'q' => 'musica' ] ) ) );
		$this->assertSame( [ $id ], $this->ids( $this->consulta( [ 'q' => 'MOON' ] ) ) );
		$this->assertSame( [ $id ], $this->ids( $this->consulta( [ 'q' => 'Música ao' ] ) ) );
		$this->assertSame( [], $this->ids( $this->consulta( [ 'q' => '100%' ] ) ) );
	}

	public function test_paginacao(): void {
		$id    = Fabrica::evento();
		$datas = [];
		for ( $d = 1; $d <= 25; $d++ ) {
			$dia     = sprintf( '2026-12-%02d', $d + 1 );
			$datas[] = [ 'inicio' => "$dia 20:00:00", 'fim' => "$dia 22:00:00" ];
		}
		Ocorrencias::sincronizar( $id, $datas );

		$p1 = $this->consulta( [ 'pagina' => 1 ] );
		$p2 = $this->consulta( [ 'pagina' => 2 ] );
		$this->assertCount( 20, $p1['itens'] );
		$this->assertCount( 5, $p2['itens'] );
		$this->assertSame( 25, $p1['total'] );
		$this->assertSame( 25, $p2['total'] );
		$this->assertSame( '2026-12-22 20:00:00', $p2['itens'][0]['inicio'] );
		$this->assertCount( 10, $this->consulta( [ 'por_pagina' => 10, 'pagina' => 1 ] )['itens'] );
		$this->assertCount( 5, $this->consulta( [ 'por_pagina' => 10, 'pagina' => 3 ] )['itens'] );
	}

	public function test_sem_filtros_usa_proximos(): void {
		$dentro = Fabrica::evento( [ 'regra' => $this->unico( '2027-02-28' ) ] );
		Fabrica::evento( [ 'regra' => $this->unico( '2027-04-10' ) ] );
		Fabrica::evento( [ 'regra' => $this->unico( '2026-11-20' ) ] );
		$this->assertSame( [ $dentro ], $this->ids( $this->consulta() ) );
	}

	public function test_formato_do_item(): void {
		$id = Fabrica::evento( [ 'regra' => $this->unico( '2026-12-10' ), 'titulo' => 'Show', 'cidade' => 'americana', 'gratuito' => true, 'local' => 'Moon Bar' ] );
		update_post_meta( $id, '_agenda_preco', 'R$ 20' );

		$item = $this->consulta()['itens'][0];
		$this->assertSame( $id, $item['evento_id'] );
		$this->assertIsInt( $item['ocorrencia_id'] );
		$this->assertFalse( $item['cancelada'] );
		$this->assertTrue( $item['gratuito'] );
		$this->assertSame( '2026-12-10 20:00:00', $item['inicio'] );
		$this->assertSame( '2026-12-10 23:00:00', $item['fim'] );
		$this->assertSame( 'Show', $item['titulo'] );
		$this->assertSame( get_permalink( $id ), $item['permalink'] );
		$this->assertSame( 'americana', strtolower( $item['cidade'] ) );
		$this->assertSame( 'Moon Bar', $item['local_nome'] );
		$this->assertSame( 'R$ 20', $item['preco'] );
		$this->assertSame( '', $item['capa_url'] );

		$local = (int) get_post_meta( $id, '_agenda_local_id', true );
		wp_update_post( [ 'ID' => $local, 'post_status' => 'draft' ] );
		$this->assertSame( '', $this->consulta()['itens'][0]['local_nome'] );
	}

	public function test_evento_visivel_status(): void {
		$this->assertTrue( Consulta::evento_visivel( Fabrica::evento() ) );
		$this->assertTrue( Consulta::evento_visivel( Fabrica::evento( [ 'cancelado' => true ] ) ) );
		$enc = Fabrica::evento();
		update_post_meta( $enc, '_agenda_encerrado', true );
		$this->assertTrue( Consulta::evento_visivel( $enc ) );
		foreach ( [ 'pending', 'draft', 'agenda_rejeitado' ] as $s ) {
			$this->assertFalse( Consulta::evento_visivel( Fabrica::evento( [ 'status' => $s ] ) ), $s );
		}
	}

	public function test_evento_visivel_false_para_trash_e_inexistente(): void {
		$this->assertFalse( Consulta::evento_visivel( Fabrica::evento( [ 'status' => 'trash' ] ) ) );
		$this->assertFalse( Consulta::evento_visivel( 999999 ) );
		$this->assertFalse( Consulta::evento_visivel( 0 ) );
	}

	public function test_evento_com_senha_nao_aparece_e_nao_e_visivel(): void {
		$id = Fabrica::evento( [ 'regra' => $this->unico( '2026-12-10' ) ] );
		Fabrica::forcar_senha( $id, 'segredo' );
		$this->assertSame( 0, $this->consulta()['total'] );
		$this->assertFalse( Consulta::evento_visivel( $id ) );
	}

	public function test_consulta_filtro_local_nao_vaza_outros(): void {
		$regra = $this->unico( '2026-12-10' );
		$a     = Fabrica::evento( [ 'regra' => $regra, 'local' => 'Local A' ] );
		$b     = Fabrica::evento( [ 'regra' => $regra, 'local' => 'Local B' ] );
		Fabrica::evento( [ 'regra' => $regra ] );
		$local_a = (int) get_post_meta( $a, '_agenda_local_id', true );
		$local_b = (int) get_post_meta( $b, '_agenda_local_id', true );

		$this->assertSame( [ $a ], $this->ids( $this->consulta( [ 'local' => $local_a ] ) ) );
		$this->assertSame( [ $b ], $this->ids( $this->consulta( [ 'local' => $local_b ] ) ) );
		$this->assertSame( 0, $this->consulta( [ 'local' => 0 ] )['total'] );
		$this->assertSame( 0, $this->consulta( [ 'local' => 999999 ] )['total'] );
	}

	public function test_consulta_agora_em_utc_e_normalizado(): void {
		Fabrica::evento( [ 'regra' => $this->unico( '2026-12-05', '09:00', '10:00' ) ] );
		// 02:50 UTC de 05/12 = 23:50 de 04/12 em São Paulo: "hoje" ainda é 04/12.
		$utc = new DateTimeImmutable( '2026-12-05 02:50:00', new DateTimeZone( 'UTC' ) );
		$this->assertSame( 0, Consulta::ocorrencias( [ 'periodo' => 'hoje', 'agora' => $utc ] )['total'] );
	}
}
