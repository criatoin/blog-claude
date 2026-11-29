<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Log;
use WP_UnitTestCase;

class TestLog extends WP_UnitTestCase {

	public function test_registrar_e_ler(): void {
		$ator = self::factory()->user->create();
		Log::registrar( $ator, 'editado', 'evento', 77, [ 'antes' => [ 'a' => 'x' ], 'depois' => [ 'a' => 'ç' ] ] );
		Log::registrar( $ator, 'cancelado_data', 'evento', 77 );
		Log::registrar( $ator, 'editado', 'evento', 78 );

		$itens = Log::da_entidade( 'evento', 77 );
		$this->assertCount( 2, $itens );
		$this->assertSame( 'cancelado_data', $itens[0]->acao ); // Mais recente primeiro.
		$this->assertSame( [], $itens[0]->dados );
		$this->assertSame( 'editado', $itens[1]->acao );
		$this->assertSame( $ator, (int) $itens[1]->ator_user_id );
		$this->assertSame( [ 'antes' => [ 'a' => 'x' ], 'depois' => [ 'a' => 'ç' ] ], $itens[1]->dados );
		$this->assertSame( [], Log::da_entidade( 'local', 77 ) );
	}
}
