<?php
namespace MaisBlog\Agenda\Tests;

/**
 * Garante que o estado global (tela, $_GET/$_POST) não vaza entre testes:
 * o primeiro teste suja, o segundo (roda depois, na mesma classe) confere.
 */
class TestIsolamento extends AgendaTestCase {

	public function test_a_suja_o_estado_global(): void {
		set_current_screen( 'dashboard' );
		$_GET     = [ 'post' => '99' ];
		$_POST    = [ 'x' => '1' ];
		$_REQUEST = [ 'x' => '1' ];
		$this->assertTrue( is_admin() );
	}

	public function test_b_estado_global_chega_limpo(): void {
		$this->assertFalse( is_admin() );
		$this->assertSame( [], $_GET );
		$this->assertSame( [], $_POST );
		$this->assertSame( [], $_REQUEST );
	}
}
