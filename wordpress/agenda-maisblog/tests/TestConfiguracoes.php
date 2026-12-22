<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Admin\Configuracoes;
use MaisBlog\Agenda\Comunidade\Contato;
use MaisBlog\Agenda\Comunidade\Limite;

/** Agenda › Configurações (Plano 3, Task 8): só o dono, valida antes de gravar e os filtros leem as opções. */
final class TestConfiguracoes extends AgendaTestCase {

	private int $dono;
	private int $admin;

	public function set_up(): void {
		parent::set_up();
		$this->dono  = (int) self::factory()->user->create( [ 'role' => 'administrator' ] );
		( new \WP_User( $this->dono ) )->add_cap( 'agenda_patrocinio' );
		$this->admin = (int) self::factory()->user->create( [ 'role' => 'administrator' ] );
		foreach ( [ Configuracoes::OPCAO_EMAIL, Configuracoes::OPCAO_WHATSAPP, Configuracoes::OPCAO_CABECALHO ] as $o ) {
			delete_option( $o );
		}
	}

	public function tear_down(): void {
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CF_CONNECTING_IP'] );
		parent::tear_down();
	}

	private function dados( array $extra = [] ): array {
		return $extra + [ 'agenda_contato_email' => '', 'agenda_contato_whatsapp' => '', 'agenda_cabecalho_ip' => 'REMOTE_ADDR' ];
	}

	public function test_so_o_dono_ve_e_salva(): void {
		$this->assertWPError( Configuracoes::salvar( $this->dados( [ 'agenda_contato_email' => 'a@example.org' ] ), $this->admin ) );
		$this->assertSame( '', (string) get_option( Configuracoes::OPCAO_EMAIL, '' ) );

		wp_set_current_user( $this->dono );
		ob_start();
		Configuracoes::tela();
		$this->assertStringContainsString( 'name="agenda_contato_email"', (string) ob_get_clean() );
		$this->assertTrue( Configuracoes::salvar( $this->dados( [ 'agenda_contato_email' => 'a@example.org' ] ), $this->dono ) );
		$this->assertSame( 'a@example.org', get_option( Configuracoes::OPCAO_EMAIL ) );

		wp_set_current_user( $this->admin );
		$this->expectException( \WPDieException::class );
		Configuracoes::tela();
	}

	public function test_email_invalido_nao_salva(): void {
		update_option( Configuracoes::OPCAO_EMAIL, 'antigo@example.org' );
		foreach ( [ 'sem-arroba', 'a@b.c, d@e.org', "x@example.org\nBcc: y@z.org" ] as $ruim ) {
			$this->assertWPError( Configuracoes::salvar( $this->dados( [ 'agenda_contato_email' => $ruim, 'agenda_contato_whatsapp' => '19999998888' ] ), $this->dono ), $ruim );
		}
		$this->assertSame( 'antigo@example.org', get_option( Configuracoes::OPCAO_EMAIL ) );
		$this->assertSame( '', (string) get_option( Configuracoes::OPCAO_WHATSAPP, '' ), 'um erro não grava nenhum campo' );
	}

	public function test_whatsapp_normalizado(): void {
		$this->assertTrue( Configuracoes::salvar( $this->dados( [ 'agenda_contato_whatsapp' => '(19) 99999-8888' ] ), $this->dono ) );
		$this->assertSame( '19999998888', get_option( Configuracoes::OPCAO_WHATSAPP ) );
		$this->assertWPError( Configuracoes::salvar( $this->dados( [ 'agenda_contato_whatsapp' => '12345' ] ), $this->dono ) );
		$this->assertSame( '19999998888', get_option( Configuracoes::OPCAO_WHATSAPP ) );
	}

	public function test_contato_usa_a_opcao(): void {
		$this->assertSame( strtolower( (string) get_option( 'admin_email' ) ), strtolower( Contato::email() ), 'sem opção: e-mail do administrador' );
		$this->assertSame( '', Contato::whatsapp() );
		Configuracoes::salvar( $this->dados( [ 'agenda_contato_email' => 'contato@example.org', 'agenda_contato_whatsapp' => '19999998888' ] ), $this->dono );
		$this->assertSame( 'contato@example.org', Contato::email() );
		$this->assertSame( '5519999998888', Contato::whatsapp() );
	}

	public function test_ip_pelo_cabecalho_escolhido(): void {
		$_SERVER['REMOTE_ADDR']          = '198.51.100.7';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = 'lixo, 203.0.113.9, 10.0.0.1';
		$this->assertSame( '198.51.100.7', Limite::ip(), 'padrão: REMOTE_ADDR' );
		$this->assertTrue( Configuracoes::salvar( $this->dados( [ 'agenda_cabecalho_ip' => 'HTTP_X_FORWARDED_FOR' ] ), $this->dono ) );
		$this->assertSame( '203.0.113.9', Limite::ip() );

		$_SERVER['HTTP_X_FORWARDED_FOR'] = 'só lixo';
		$this->assertSame( '198.51.100.7', Limite::ip(), 'sem IP válido: cai no REMOTE_ADDR' );

		$_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.50';
		Configuracoes::salvar( $this->dados( [ 'agenda_cabecalho_ip' => 'HTTP_CF_CONNECTING_IP' ] ), $this->dono );
		$this->assertSame( '203.0.113.50', Limite::ip() );
	}

	public function test_cabecalho_fora_da_lista_ignorado(): void {
		$_SERVER['REMOTE_ADDR'] = '198.51.100.7';
		$_SERVER['HTTP_FOO']    = '203.0.113.99';
		update_option( Configuracoes::OPCAO_CABECALHO, 'HTTP_FOO' ); // valor forjado direto no banco
		$this->assertSame( '198.51.100.7', Limite::ip() );
		$this->assertWPError( Configuracoes::salvar( $this->dados( [ 'agenda_cabecalho_ip' => 'HTTP_FOO' ] ), $this->dono ) );
		unset( $_SERVER['HTTP_FOO'] );
	}
}
