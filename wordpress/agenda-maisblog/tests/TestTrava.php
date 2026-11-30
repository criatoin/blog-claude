<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Comunidade\Limite;
use MaisBlog\Agenda\Trava;

class TestTrava extends AgendaTestCase {

	private ?\mysqli $outra = null;

	public function tear_down(): void {
		if ( $this->outra ) {
			$this->outra->close();
			$this->outra = null;
		}
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		parent::tear_down();
	}

	/** Segunda conexão ao banco: outra "requisição" disputando a mesma trava. */
	private function outra_conexao(): \mysqli {
		if ( ! $this->outra ) {
			$this->outra = new \mysqli( ...$this->parametros_de_conexao() );
		}
		return $this->outra;
	}

	private function parametros_de_conexao(): array {
		$host  = DB_HOST;
		$porta = 3306;
		if ( false !== strpos( $host, ':' ) ) {
			[ $host, $porta ] = explode( ':', $host, 2 );
		}
		return [ $host, DB_USER, DB_PASSWORD, DB_NAME, (int) $porta ];
	}

	private function trava_livre( string $chave ): bool {
		$r = $this->outra_conexao()->query( "SELECT GET_LOCK('" . $this->outra_conexao()->real_escape_string( Trava::nome( $chave ) ) . "', 0)" )->fetch_row();
		if ( '1' === (string) $r[0] ) {
			$this->outra_conexao()->query( "SELECT RELEASE_LOCK('" . $this->outra_conexao()->real_escape_string( Trava::nome( $chave ) ) . "')" );
			return true;
		}
		return false;
	}

	public function test_executa_e_libera_apos_excecao(): void {
		$this->assertSame( 'ok', Trava::executar( 'x', static fn() => 'ok' ) );
		$this->assertTrue( $this->trava_livre( 'x' ), 'liberada depois do sucesso' );

		try {
			Trava::executar( 'x', static function () {
				throw new \RuntimeException( 'falhou' );
			} );
			$this->fail( 'a exceção deve passar adiante' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'falhou', $e->getMessage() );
		}
		$this->assertTrue( $this->trava_livre( 'x' ), 'liberada mesmo depois de exceção' );
	}

	public function test_nome_leva_o_prefixo_da_tabela_e_cabe_no_limite_do_mysql(): void {
		global $wpdb;
		$nome = Trava::nome( 'qualquer coisa' );
		$this->assertStringStartsWith( $wpdb->prefix . 'agenda_', $nome );
		$this->assertLessThanOrEqual( 64, strlen( $nome ) );
		$this->assertNotSame( $nome, Trava::nome( 'outra' ) );
	}

	public function test_trava_ocupada(): void {
		$chamou = false;
		add_filter( 'agenda_maisblog_trava_obtida', '__return_false' );
		$r = Trava::executar( 'x', static function () use ( &$chamou ) {
			$chamou = true;
			return 'nao';
		} );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_ocupado', $r->get_error_code() );
		$this->assertSame( 'Outra pessoa está mexendo neste item agora. Tente de novo.', $r->get_error_message() );
		$this->assertFalse( $chamou, 'sem a trava a função não roda' );
	}

	public function test_filtro_so_nega_nunca_concede(): void {
		$c    = $this->outra_conexao();
		$nome = $c->real_escape_string( Trava::nome( 'z2' ) );
		$c->query( "SELECT GET_LOCK('{$nome}', 0)" );
		add_filter( 'agenda_maisblog_trava_obtida', '__return_true' );
		$chamou = false;
		$r      = Trava::executar( 'z2', static function () use ( &$chamou ) {
			$chamou = true;
		} );
		$this->assertWPError( $r );
		$this->assertFalse( $chamou, 'o filtro não concede a trava que o banco negou' );
		$c->query( "SELECT RELEASE_LOCK('{$nome}')" );
	}

	public function test_trava_ocupada_de_verdade_em_outra_conexao(): void {
		$c    = $this->outra_conexao();
		$nome = $c->real_escape_string( Trava::nome( 'y' ) );
		$c->query( "SELECT GET_LOCK('{$nome}', 0)" );
		$chamou = false;
		$r      = Trava::executar( 'y', static function () use ( &$chamou ) {
			$chamou = true;
		} );
		$this->assertWPError( $r );
		$this->assertFalse( $chamou );
		$c->query( "SELECT RELEASE_LOCK('{$nome}')" );
		$this->assertSame( 'livre', Trava::executar( 'y', static fn() => 'livre' ) );
	}

	public function test_consome_ate_o_maximo_e_reabre(): void {
		$this->assertTrue( Limite::consumir( 'k', 2, 1 ) );
		$this->assertTrue( Limite::consumir( 'k', 2, 1 ) );
		$this->assertFalse( Limite::consumir( 'k', 2, 1 ), 'terceira passa do máximo' );
		$this->assertFalse( Limite::disponivel( 'k', 2 ) );
		$this->assertTrue( Limite::consumir( 'outra', 2, 1 ), 'chaves são independentes' );
		sleep( 2 );
		$this->assertTrue( Limite::disponivel( 'k', 2 ), 'a janela passou' );
		$this->assertTrue( Limite::consumir( 'k', 2, 1 ) );
	}

	public function test_disponivel_nao_consome(): void {
		for ( $i = 0; $i < 10; $i++ ) {
			$this->assertTrue( Limite::disponivel( 'z', 1 ) );
		}
		$this->assertTrue( Limite::consumir( 'z', 1, 60 ) );
		$this->assertFalse( Limite::disponivel( 'z', 1 ) );
		$this->assertFalse( Limite::consumir( 'z', 1, 60 ) );
	}

	public function test_contador_so_muda_dentro_da_trava(): void {
		add_filter( 'agenda_maisblog_trava_obtida', '__return_false' );
		$this->assertFalse( Limite::consumir( 'w', 5, 60 ), 'sem a trava não consome (falha fechado)' );
		remove_all_filters( 'agenda_maisblog_trava_obtida' );
		$this->assertTrue( Limite::disponivel( 'w', 1 ), 'nada foi contado' );
		$this->assertTrue( Limite::consumir( 'w', 1, 60 ) );
	}

	/** Simula OUTRA requisição: grava o contador direto no banco, sem passar pelo cache de opções desta. */
	private function outra_requisicao_grava( string $chave, int $n, int $janela_s ): void {
		global $wpdb;
		$nome = 'agenda_lim_' . substr( hash( 'sha256', $chave ), 0, 32 );
		$ate  = time() + $janela_s;
		foreach ( [ '_transient_' . $nome => maybe_serialize( [ 'n' => $n, 'ate' => $ate ] ), '_transient_timeout_' . $nome => (string) $ate ] as $opcao => $valor ) {
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)", $opcao, $valor ) );
		}
	}

	public function test_consumir_le_o_contador_fresco_mesmo_com_cache_velho(): void {
		if ( wp_using_ext_object_cache() ) {
			$this->markTestSkipped( 'Cenário do cache de opções do próprio PHP.' );
		}
		$this->assertTrue( Limite::consumir( 'fresco', 4, 60 ) );
		$this->assertTrue( Limite::consumir( 'fresco', 4, 60 ) );
		$this->assertTrue( Limite::consumir( 'fresco', 4, 60 ) ); // n = 3, e o cache desta requisição sabe disso
		$this->assertTrue( Limite::disponivel( 'fresco', 4 ) );    // "verifica antes": enche o cache
		$this->outra_requisicao_grava( 'fresco', 4, 60 );          // outra requisição chegou ao máximo
		$this->assertFalse( Limite::consumir( 'fresco', 4, 60 ), 'lê o valor do banco dentro da trava, não o cache velho' );
		$this->assertFalse( Limite::disponivel( 'fresco', 4 ) );
	}

	public function test_consumir_enxerga_contador_criado_por_outra_requisicao_apos_ausente_em_cache(): void {
		if ( wp_using_ext_object_cache() ) {
			$this->markTestSkipped( 'Cenário do cache de opções do próprio PHP.' );
		}
		$this->assertTrue( Limite::disponivel( 'novo', 1 ) ); // cacheia "ausente" (notoptions)
		$this->outra_requisicao_grava( 'novo', 1, 60 );
		$this->assertFalse( Limite::consumir( 'novo', 1, 60 ) );
	}

	public function test_chave_de_ip_nao_contem_o_ip(): void {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.77';
		$chave                  = Limite::chave_ip( 'pre' );
		$this->assertStringStartsWith( 'pre:', $chave );
		$this->assertStringNotContainsString( '203.0.113.77', $chave );
		$this->assertSame( $chave, Limite::chave_ip( 'pre' ), 'estável para o mesmo IP' );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.78';
		$this->assertNotSame( $chave, Limite::chave_ip( 'pre' ) );
	}

	public function test_ip_vem_do_remote_addr_e_nao_de_cabecalho_do_cliente(): void {
		$_SERVER['REMOTE_ADDR']          = '203.0.113.5';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.9';
		$this->assertSame( '203.0.113.5', Limite::ip() );
	}

	public function test_ip_filtro_e_valor_invalido(): void {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.5';
		add_filter( 'agenda_maisblog_ip', static fn() => '198.51.100.1' );
		$this->assertSame( '198.51.100.1', Limite::ip() );
		remove_all_filters( 'agenda_maisblog_ip' );
		add_filter( 'agenda_maisblog_ip', static fn() => "x\r\nBcc: a@b.c" );
		$this->assertSame( '0.0.0.0', Limite::ip(), 'lixo do filtro cai no valor neutro' );
		remove_all_filters( 'agenda_maisblog_ip' );
		$_SERVER['REMOTE_ADDR'] = 'nao-e-ip';
		$this->assertSame( '0.0.0.0', Limite::ip() );
	}

	public function test_ipv6_vira_o_prefixo_64_e_ipv4_mapeado_vira_ipv4(): void {
		$chave = static function ( string $ip ): string {
			$_SERVER['REMOTE_ADDR'] = $ip;
			return Limite::chave_ip( 'p' );
		};
		$this->assertSame( $chave( '2001:db8:1:2::1' ), $chave( '2001:db8:1:2:ffff:ffff:ffff:ffff' ), 'mesmo /64 = mesmo balde' );
		$this->assertNotSame( $chave( '2001:db8:1:2::1' ), $chave( '2001:db8:1:3::1' ), '/64 diferente = balde diferente' );
		$this->assertSame( $chave( '203.0.113.5' ), $chave( '::ffff:203.0.113.5' ), 'IPv4 mapeado cai no balde IPv4' );
		$this->assertNotSame( $chave( '203.0.113.5' ), $chave( '203.0.113.6' ), 'IPv4 segue exato' );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.5';
		$this->assertSame( '203.0.113.5', Limite::ip() );
		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:3:4:5:6';
		$this->assertStringNotContainsString( '2001', Limite::chave_ip( 'p' ), 'o IP cru nunca aparece na chave' );
		$this->assertSame( '2001:db8:1:2::', Limite::ip() );
	}
}
