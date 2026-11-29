<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Admin\Avisos;

class TestAvisos extends AgendaTestCase {

	public function tear_down(): void {
		$_GET = [];
		parent::tear_down();
	}

	private function mostrar( int $user, int $post ): string {
		wp_set_current_user( $user );
		$_GET = $post ? [ 'post' => (string) $post ] : [];
		ob_start();
		Avisos::mostrar();
		return (string) ob_get_clean();
	}

	public function test_mostra_uma_vez_e_escapa(): void {
		$u = self::factory()->user->create();
		Avisos::adicionar( $u, 7, '<script>alert(1)</script> falhou' );
		Avisos::adicionar( $u, 7, 'Deu certo', 'success' );
		Avisos::adicionar( $u, 7, 'Atenção', 'warning' );
		Avisos::adicionar( $u, 7, 'Tipo desconhecido', 'evil" onclick="x' );
		$html = $this->mostrar( $u, 7 );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringContainsString( 'notice-success', $html );
		$this->assertStringContainsString( 'notice-warning', $html );
		$this->assertStringNotContainsString( 'onclick', $html );
		$this->assertStringNotContainsString( 'notice-evil', $html );
		$this->assertSame( '', $this->mostrar( $u, 7 ) );
	}

	public function test_isolado_por_usuario_e_post(): void {
		$a = self::factory()->user->create();
		$b = self::factory()->user->create();
		Avisos::adicionar( $a, 7, 'Do A no post 7' );
		Avisos::adicionar( $a, 0, 'Do A na tela' );
		$this->assertSame( '', $this->mostrar( $b, 7 ) );
		$this->assertSame( '', $this->mostrar( $a, 8 ) );
		$this->assertStringContainsString( 'Do A na tela', $this->mostrar( $a, 0 ) );
		$this->assertSame( '', $this->mostrar( $a, 0 ) );
		$this->assertStringContainsString( 'Do A no post 7', $this->mostrar( $a, 7 ) );
	}
}
