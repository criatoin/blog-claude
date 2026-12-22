<?php
namespace MaisBlog\Agenda\Tests;

use DateTimeImmutable;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Publico;
use MaisBlog\Agenda\Seo;
use MaisBlog\Agenda\Tipos;

/** JSON-LD de evento, sitemap e descrição (Plano 3, Task 6). "Agora" fixo: 2026-12-01 10:00 (UTC-3). */
final class TestSeo extends AgendaTestCase {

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

	private function evento( string $titulo = 'Show de Natal', array $args = [], string $inicio = '2026-12-20 20:00:00', string $fim = '2026-12-20 23:00:00' ): int {
		$id = Fabrica::evento( $args + [ 'titulo' => $titulo, 'cidade' => 'americana', 'regra' => [ 'tipo' => 'unico', 'data' => '2026-12-20', 'hora_inicio' => '20:00', 'hora_fim' => '23:00' ] ] );
		Ocorrencias::sincronizar( $id, [ [ 'inicio' => $inicio, 'fim' => $fim ] ] );
		return $id;
	}

	private function ld( int $id ): array {
		$d = Seo::json_ld( $id, $this->agora );
		$this->assertIsArray( $d );
		return $d;
	}

	public function test_json_ld_campos_basicos_e_fuso(): void {
		$id    = $this->evento( 'Show de Natal', [ 'local' => 'Teatro Municipal' ] );
		$local = (int) get_post_meta( $id, '_agenda_local_id', true );
		update_post_meta( $local, '_agenda_rua', 'Rua das Flores' );
		update_post_meta( $local, '_agenda_numero', '123' );
		update_post_meta( $local, '_agenda_cep', '13465-000' );
		wp_update_post( [ 'ID' => $id, 'post_content' => 'Uma <b>noite</b> especial.' ] );
		$d = $this->ld( $id );
		$this->assertSame( 'https://schema.org', $d['@context'] );
		$this->assertSame( 'Event', $d['@type'] );
		$this->assertSame( 'Show de Natal', $d['name'] );
		$this->assertSame( 'Uma noite especial.', $d['description'] );
		$this->assertSame( '2026-12-20T20:00:00-03:00', $d['startDate'] );
		$this->assertSame( '2026-12-20T23:00:00-03:00', $d['endDate'] );
		$this->assertSame( 'https://schema.org/EventScheduled', $d['eventStatus'] );
		$this->assertSame( 'https://schema.org/OfflineEventAttendanceMode', $d['eventAttendanceMode'] );
		$this->assertSame( get_permalink( $id ), $d['url'] );
		$this->assertSame( 'Place', $d['location']['@type'] );
		$this->assertSame( 'Teatro Municipal', $d['location']['name'] );
		$this->assertSame( 'Rua das Flores, 123', $d['location']['address']['streetAddress'] );
		$this->assertSame( 'Americana', $d['location']['address']['addressLocality'] );
		$this->assertSame( 'SP', $d['location']['address']['addressRegion'] );
		$this->assertSame( '13465-000', $d['location']['address']['postalCode'] );
		$this->assertSame( 'BR', $d['location']['address']['addressCountry'] );
	}

	public function test_seo_sem_end_date_quando_sem_fim(): void {
		$regra = [ 'tipo' => 'unico', 'data' => '2026-12-20', 'hora_inicio' => '18:00', 'hora_fim' => '' ];
		$sem   = Fabrica::evento( [ 'titulo' => 'Sem fim', 'cidade' => 'americana', 'regra' => $regra ] );
		$d     = $this->ld( $sem );
		$this->assertSame( '2026-12-20T18:00:00-03:00', $d['startDate'] );
		$this->assertArrayNotHasKey( 'endDate', $d );
		$com = Fabrica::evento( [ 'titulo' => 'Com fim', 'cidade' => 'americana', 'regra' => [ 'hora_fim' => '20:00' ] + $regra ] );
		$this->assertSame( '2026-12-20T20:00:00-03:00', $this->ld( $com )['endDate'] );
		$av = Fabrica::evento( [ 'titulo' => 'Avulsas', 'cidade' => 'americana', 'regra' => [ 'tipo' => 'avulsas', 'datas' => [
			[ 'data' => '2026-12-20', 'hora_inicio' => '18:00', 'hora_fim' => '' ],
			[ 'data' => '2026-12-22', 'hora_inicio' => '18:00', 'hora_fim' => '20:00' ],
		] ] ] );
		$this->assertArrayNotHasKey( 'endDate', $this->ld( $av ), 'primeira ocorrencia das avulsas nao tem fim' );
	}

	public function test_json_ld_usa_a_proxima_data_ou_a_ultima_se_encerrado(): void {
		$id = $this->evento( 'Temporada' );
		Ocorrencias::sincronizar( $id, [
			[ 'inicio' => '2026-11-20 20:00:00', 'fim' => '2026-11-20 22:00:00' ],
			[ 'inicio' => '2026-12-10 20:00:00', 'fim' => '2026-12-10 22:00:00' ],
			[ 'inicio' => '2026-12-11 20:00:00', 'fim' => '2026-12-11 22:00:00' ],
		] );
		$this->assertSame( '2026-12-10T20:00:00-03:00', $this->ld( $id )['startDate'] );
		$passado = $this->evento( 'Passado', [], '2026-11-01 20:00:00', '2026-11-01 22:00:00' );
		$this->assertSame( '2026-11-01T20:00:00-03:00', $this->ld( $passado )['startDate'] );
	}

	public function test_json_ld_cancelado(): void {
		$id = $this->evento( 'Cancelado', [ 'cancelado' => true ] );
		$this->assertSame( 'https://schema.org/EventCancelled', $this->ld( $id )['eventStatus'] );
	}

	public function test_json_ld_gratuito_preco_zero(): void {
		$id = $this->evento( 'Grátis', [ 'gratuito' => true ] );
		$o  = $this->ld( $id )['offers'];
		$this->assertSame( 'Offer', $o['@type'] );
		$this->assertSame( 0, $o['price'] );
		$this->assertSame( 'BRL', $o['priceCurrency'] );
	}

	public function test_json_ld_preco_pago_e_link_do_ingresso(): void {
		$id = $this->evento( 'Pago', [ 'gratuito' => false ] );
		update_post_meta( $id, '_agenda_preco', 'R$ 1.250,50' );
		update_post_meta( $id, '_agenda_link_ingresso', 'https://ingressos.example.com/x' );
		$o = $this->ld( $id )['offers'];
		$this->assertEquals( 1250.5, $o['price'] );
		$this->assertSame( 'https://ingressos.example.com/x', $o['url'] );
		update_post_meta( $id, '_agenda_preco', '30' );
		$this->assertEquals( 30, $this->ld( $id )['offers']['price'] );
	}

	public function test_oferta_traz_url_disponibilidade_e_valid_from(): void {
		$id = $this->evento( 'Grátis completo', [ 'gratuito' => true ] );
		$o  = $this->ld( $id )['offers'];
		$this->assertSame( get_permalink( $id ), $o['url'], 'sem link de ingresso, a própria página do evento' );
		$this->assertSame( 'https://schema.org/InStock', $o['availability'] );
		$post = get_post( $id );
		$this->assertSame( ( new DateTimeImmutable( $post->post_date, wp_timezone() ) )->format( 'c' ), $o['validFrom'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $o['validFrom'] );
	}

	public function test_oferta_mantem_o_link_do_ingresso_como_url(): void {
		$id = $this->evento( 'Com ingresso', [ 'gratuito' => false ] );
		update_post_meta( $id, '_agenda_preco', '40' );
		update_post_meta( $id, '_agenda_link_ingresso', 'https://ingressos.example.com/x' );
		$o = $this->ld( $id )['offers'];
		$this->assertSame( 'https://ingressos.example.com/x', $o['url'] );
		$this->assertSame( 'https://schema.org/InStock', $o['availability'] );
		$this->assertArrayHasKey( 'validFrom', $o );
	}

	public function test_sem_oferta_nao_ha_url_nem_disponibilidade_soltos(): void {
		$id = $this->evento( 'Sem preço', [ 'gratuito' => false ] );
		$d  = $this->ld( $id );
		$this->assertArrayNotHasKey( 'offers', $d );
		$this->assertArrayNotHasKey( 'organizer', $d, 'não há campo de realizador: nada inventado' );
		$this->assertArrayNotHasKey( 'performer', $d, 'não há campo de atrações: nada inventado' );
	}

	public function test_json_ld_preco_texto_sem_numero_sem_price(): void {
		$id = $this->evento( 'Pago sem número', [ 'gratuito' => false ] );
		foreach ( [ 'Consulte a organização', 'R$ 20 a R$ 40', '' ] as $texto ) {
			update_post_meta( $id, '_agenda_preco', $texto );
			$d = $this->ld( $id );
			$this->assertArrayNotHasKey( 'price', $d['offers'] ?? [], $texto );
		}
		$this->assertArrayNotHasKey( 'offers', $this->ld( $id ), 'sem preço nem link, sem offers' );
	}

	public function test_json_ld_nao_quebra_com_script_no_titulo(): void {
		kses_remove_filters();
		$titulo = '</script><script>alert(1)</script>';
		$id     = $this->evento( $titulo );
		kses_init_filters();
		$html = Seo::script( $this->ld( $id ) );
		$this->assertSame( 1, substr_count( $html, '<script' ) );
		$this->assertSame( 1, substr_count( $html, '</script>' ) );
		$this->assertStringStartsWith( '<script type="application/ld+json">', $html );
		$json = substr( $html, strlen( '<script type="application/ld+json">' ), -strlen( '</script>' ) );
		$this->assertSame( $titulo, json_decode( $json, true )['name'] );
	}

	public function test_json_ld_sem_dados_pessoais(): void {
		$id = $this->evento( 'Com envio' );
		update_post_meta( $id, '_agenda_enviado_por_nome', 'Fulana de Tal' );
		update_post_meta( $id, '_agenda_enviado_por_contato', '19999998888' );
		$json = wp_json_encode( $this->ld( $id ) );
		$this->assertStringNotContainsString( 'Fulana', $json );
		$this->assertStringNotContainsString( '19999998888', $json );
		$this->assertStringNotContainsString( 'enviado_por', $json );
	}

	public function test_json_ld_nao_sai_em_nao_publicado(): void {
		foreach ( [ 'pending', 'private', 'draft' ] as $status ) {
			$id = $this->evento( "Evento $status", [ 'status' => $status ] );
			$this->assertNull( Seo::json_ld( $id, $this->agora ), $status );
		}
		$senha = $this->evento( 'Com senha' );
		Fabrica::forcar_senha( $senha, 'x' );
		$this->assertNull( Seo::json_ld( $senha, $this->agora ) );
		$this->assertNull( Seo::json_ld( 999999, $this->agora ) );
	}

	public function test_sitemap_lista_evento_e_local_publicados(): void {
		$id    = $this->evento( 'No ar', [ 'local' => 'Casa Publicada' ] );
		$local = (int) get_post_meta( $id, '_agenda_local_id', true );
		$provedor = wp_sitemaps_get_server()->registry->get_provider( 'posts' );
		$this->assertContains( 'agenda_evento', array_keys( $provedor->get_object_subtypes() ) );
		$this->assertContains( 'agenda_local', array_keys( $provedor->get_object_subtypes() ) );
		$urls = array_column( $provedor->get_url_list( 1, 'agenda_evento' ), 'loc' );
		$this->assertContains( get_permalink( $id ), $urls );
		$this->assertContains( get_permalink( $local ), array_column( $provedor->get_url_list( 1, 'agenda_local' ), 'loc' ) );
	}

	public function test_sitemap_sem_pendente_privado_ou_com_senha(): void {
		$ok   = $this->evento( 'Público' );
		$pend = $this->evento( 'Pendente', [ 'status' => 'pending' ] );
		$priv = $this->evento( 'Privado', [ 'status' => 'private' ] );
		$sen  = $this->evento( 'Senha' );
		Fabrica::forcar_senha( $sen, 'x' );
		$urls = array_column( wp_sitemaps_get_server()->registry->get_provider( 'posts' )->get_url_list( 1, 'agenda_evento' ), 'loc' );
		$this->assertContains( get_permalink( $ok ), $urls );
		foreach ( [ $pend, $priv, $sen ] as $fora ) {
			$this->assertNotContains( get_permalink( $fora ), $urls );
		}
	}

	public function test_sitemap_sem_local_mesclado(): void {
		$a = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => 'Mesclado' ] );
		$b = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => 'Destino' ] );
		update_post_meta( $a, '_agenda_mesclado_em', $b );
		$urls = array_column( wp_sitemaps_get_server()->registry->get_provider( 'posts' )->get_url_list( 1, 'agenda_local' ), 'loc' );
		$this->assertContains( get_permalink( $b ), $urls );
		$this->assertNotContains( get_permalink( $a ), $urls );
	}

	public function test_descricao_tem_data_local_cidade_e_ate_155_caracteres(): void {
		$id = $this->evento( 'Show', [ 'local' => 'Teatro Municipal' ] );
		wp_update_post( [ 'ID' => $id, 'post_content' => str_repeat( 'Texto longo da descrição. ', 30 ) ] );
		$d = Seo::descricao( $id, $this->agora );
		$this->assertLessThanOrEqual( 155, mb_strlen( $d ) );
		$this->assertStringContainsString( '20 de dezembro', $d );
		$this->assertStringContainsString( 'Teatro Municipal', $d );
		$this->assertStringContainsString( 'Americana', $d );
		$this->assertStringContainsString( 'Texto longo', $d );
	}

	public function test_descricao_so_sem_aioseo(): void {
		$id = $this->evento( 'Show' );
		$this->assertStringContainsString( '<meta name="description"', Seo::meta_descricao( $id, $this->agora ) );
		add_filter( 'agenda_maisblog_aioseo_ativo', '__return_true' );
		$this->assertSame( '', Seo::meta_descricao( $id, $this->agora ), 'com o AIOSEO ativo ele gera a dele' );
	}
}
