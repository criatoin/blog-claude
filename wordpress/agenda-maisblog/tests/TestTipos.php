<?php
namespace MaisBlog\Agenda\Tests;


class TestTipos extends AgendaTestCase {

	private function evento(): int {
		return self::factory()->post->create( [ 'post_type' => 'agenda_evento', 'post_status' => 'publish' ] );
	}

	public function test_post_types_registrados_com_rewrite_agenda(): void {
		$ev  = get_post_type_object( 'agenda_evento' );
		$loc = get_post_type_object( 'agenda_local' );
		$this->assertSame( 'agenda/evento', $ev->rewrite['slug'] );
		$this->assertSame( 'agenda/local', $loc->rewrite['slug'] );
		foreach ( [ $ev, $loc ] as $o ) {
			$this->assertTrue( $o->exclude_from_search );
			$this->assertFalse( $o->show_in_rest );
		}
	}

	public function test_status_rejeitado_nao_publico(): void {
		$s = get_post_status_object( 'agenda_rejeitado' );
		$this->assertNotNull( $s );
		$this->assertFalse( $s->public );
		$this->assertTrue( $s->exclude_from_search );
	}

	public function test_nao_cria_cidade_nova(): void {
		$this->assertTrue( taxonomy_exists( 'agenda_cidade' ) );
		$r = wp_insert_term( 'Campinas', 'agenda_cidade' );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_cidade_fixa', $r->get_error_code() );
		$this->assertEmpty( term_exists( 'campinas', 'agenda_cidade' ) );
	}

	public function test_instalador_semeia_quatro_cidades_e_libera_flag(): void {
		\MaisBlog\Agenda\Instalador::ativar();
		foreach ( \MaisBlog\Agenda\Tipos::CIDADES as $slug => $nome ) {
			$this->assertNotEmpty( term_exists( $slug, 'agenda_cidade' ), $slug );
			$this->assertSame( $nome, get_term_by( 'slug', $slug, 'agenda_cidade' )->name );
		}
		$this->assertFalse( \MaisBlog\Agenda\Tipos::$instalando );
	}

	public function test_bloqueio_de_cidade_nao_afeta_categoria(): void {
		$r = wp_insert_term( 'Teste', 'agenda_categoria' );
		$this->assertNotWPError( $r );
	}

	public function test_caps_primitivas_por_papel(): void {
		$caps = [ 'edit_agenda_itens', 'edit_others_agenda_itens', 'publish_agenda_itens' ];
		foreach ( $caps as $cap ) {
			$this->assertFalse( get_role( 'agenda_organizador' )->has_cap( $cap ), $cap );
			foreach ( [ 'agenda_curador', 'administrator', 'editor' ] as $papel ) {
				$this->assertTrue( get_role( $papel )->has_cap( $cap ), "$papel $cap" );
			}
		}
	}

	public function test_meta_sanitiza_url(): void {
		$id = $this->evento();
		update_post_meta( $id, '_agenda_link_ingresso', 'javascript:alert(1)' );
		$this->assertEmpty( get_post_meta( $id, '_agenda_link_ingresso', true ) );
		update_post_meta( $id, '_agenda_link_ingresso', 'https://sympla.com.br/x' );
		$this->assertSame( 'https://sympla.com.br/x', get_post_meta( $id, '_agenda_link_ingresso', true ) );
	}

	public function test_meta_galeria_max_4_ints(): void {
		$id = $this->evento();
		update_post_meta( $id, '_agenda_galeria', [ '1', 2, '3', 4, 5, 6 ] );
		$this->assertSame( [ 1, 2, 3, 4 ], get_post_meta( $id, '_agenda_galeria', true ) );
	}

	public function test_meta_classificacao_e_nivel_validos(): void {
		$id = $this->evento();
		update_post_meta( $id, '_agenda_classificacao', '12' );
		$this->assertSame( '12', get_post_meta( $id, '_agenda_classificacao', true ) );
		update_post_meta( $id, '_agenda_classificacao', '99' );
		$this->assertSame( 'livre', get_post_meta( $id, '_agenda_classificacao', true ) );
		update_post_meta( $id, '_agenda_nivel_patrocinio', 'xpto' );
		$this->assertSame( 'nenhum', get_post_meta( $id, '_agenda_nivel_patrocinio', true ) );
	}

	public function test_meta_regra_so_aceita_array(): void {
		$id = $this->evento();
		update_post_meta( $id, '_agenda_regra', 'texto' );
		$this->assertEmpty( get_post_meta( $id, '_agenda_regra', true ) );
		update_post_meta( $id, '_agenda_regra', [ 'tipo' => 'unica' ] );
		$this->assertSame( [ 'tipo' => 'unica' ], get_post_meta( $id, '_agenda_regra', true ) );
	}

	public function test_organizador_nao_edita_evento(): void {
		$id   = $this->evento();
		$org  = self::factory()->user->create( [ 'role' => 'agenda_organizador' ] );
		$cur  = self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
		wp_set_current_user( $org );
		$this->assertFalse( current_user_can( 'edit_post', $id ) );
		wp_set_current_user( $cur );
		$this->assertTrue( current_user_can( 'edit_post', $id ) );
		$this->assertTrue( current_user_can( 'upload_files' ) );
	}

	public function test_patrocinio_nao_esta_em_papel(): void {
		foreach ( [ 'agenda_curador', 'agenda_organizador' ] as $r ) {
			$this->assertFalse( get_role( $r )->has_cap( 'agenda_patrocinio' ) );
		}
	}

	public function test_meta_nao_e_gravavel_por_canais_externos(): void {
		// O WP_UnitTestCase desregistra todas as meta keys ao fim de cada teste; registra de novo.
		\MaisBlog\Agenda\Tipos::registrar();
		$curador = self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
		wp_set_current_user( $curador );
		$id    = Fabrica::evento();
		$local = Fabrica::evento( [ 'local' => 'Bar X' ] );
		$local = (int) get_post_meta( $local, '_agenda_local_id', true );
		$chaves = 0;
		foreach ( [ 'agenda_evento' => $id, 'agenda_local' => $local ] as $tipo => $post_id ) {
			foreach ( array_keys( get_registered_meta_keys( 'post', $tipo ) ) as $chave ) {
				if ( 0 !== strpos( $chave, '_agenda_' ) ) {
					continue;
				}
				++$chaves;
				foreach ( [ 'edit_post_meta', 'add_post_meta', 'delete_post_meta' ] as $cap ) {
					$this->assertFalse( current_user_can( $cap, $post_id, $chave ), "$cap $chave" );
				}
			}
		}
		$this->assertGreaterThan( 20, $chaves );
	}

	// --- I6: taxonomias privadas; cidades fixas ------------------------------

	public function test_taxonomias_nao_publicas_mas_com_ui(): void {
		foreach ( [ 'agenda_cidade', 'agenda_categoria' ] as $nome ) {
			$t = get_taxonomy( $nome );
			$this->assertFalse( $t->public, $nome );
			$this->assertFalse( $t->publicly_queryable, $nome );
			$this->assertTrue( $t->show_ui, $nome );
			$this->assertFalse( $t->rewrite, $nome );
			$this->assertFalse( $t->query_var, $nome );
			$this->assertFalse( $t->show_in_nav_menus, $nome );
			$this->assertFalse( $t->show_in_rest, $nome );
		}
	}

	public function test_curador_nao_edita_nem_apaga_cidade_mas_atribui(): void {
		$curador = self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
		wp_set_current_user( $curador );
		$cidade = (int) get_term_by( 'slug', 'nova-odessa', 'agenda_cidade' )->term_id;
		$this->assertFalse( current_user_can( 'delete_term', $cidade ) );
		$this->assertFalse( current_user_can( 'edit_term', $cidade ) );
		$this->assertTrue( current_user_can( 'assign_term', $cidade ) );
		$this->assertTrue( current_user_can( get_taxonomy( 'agenda_cidade' )->cap->manage_terms ) );

		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin );
		$this->assertFalse( current_user_can( 'delete_term', $cidade ) );
		$this->assertFalse( current_user_can( 'edit_term', $cidade ) );
	}

	public function test_curador_atribui_cidade_pelo_salvamento_do_evento(): void {
		$curador = self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
		wp_set_current_user( $curador );
		$id = Fabrica::evento( [ 'cidade' => 'nova-odessa' ] );
		$this->assertSame( [ 'nova-odessa' ], wp_get_object_terms( $id, 'agenda_cidade', [ 'fields' => 'slugs' ] ) );
	}

	public function test_curador_gerencia_categorias(): void {
		$curador = self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
		wp_set_current_user( $curador );
		$cat = (int) get_term_by( 'slug', 'show', 'agenda_categoria' )->term_id;
		$this->assertTrue( current_user_can( 'edit_term', $cat ) );
		$this->assertTrue( current_user_can( 'delete_term', $cat ) );
	}

	public function test_sitemap_do_nucleo_nao_lista_taxonomias_da_agenda(): void {
		$provedor = wp_sitemaps_get_server()->registry->get_provider( 'taxonomies' );
		$subtipos = array_keys( $provedor->get_object_subtypes() );
		$this->assertNotContains( 'agenda_cidade', $subtipos );
		$this->assertNotContains( 'agenda_categoria', $subtipos );
	}

	public function test_url_de_taxonomia_da_agenda_nao_resolve(): void {
		$this->set_permalink_structure( '/%postname%/' );
		\MaisBlog\Agenda\Tipos::registrar();
		\MaisBlog\Agenda\Publico::registrar_rotas();
		flush_rewrite_rules();
		$this->go_to( '/agenda/cidade/nova-odessa/' );
		$this->assertTrue( is_404() );
		$this->assertFalse( is_tax() );
	}
}
