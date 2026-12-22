<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Comunidade\Limite;
use MaisBlog\Agenda\Comunidade\Upload;
use MaisBlog\Agenda\EventoDados;
use MaisBlog\Agenda\Lembretes;

/**
 * Endurecimentos registrados nos Planos 1-2 (Plano 3, Task 7): cada item nasceu de uma revisão e tem o seu teste.
 */
final class TestEndurecimento extends AgendaTestCase {

	public function tear_down(): void {
		foreach ( array_merge( glob( sys_get_temp_dir() . '/agtest-*' ) ?: [], glob( get_temp_dir() . 'agenda-*' ) ?: [] ) as $f ) {
			@unlink( $f );
		}
		$this->remove_added_uploads();
		remove_all_filters( 'query' );
		remove_all_filters( 'agenda_maisblog_cron_lote' );
		unset( $_SERVER['REQUEST_METHOD'] );
		parent::tear_down();
	}

	// --- 1. check_password -------------------------------------------------

	public function test_check_password_falso_para_organizador_e_verdadeiro_para_curador(): void {
		$org = Fabrica::organizador();
		wp_set_password( 'senha-conhecida-123', $org );
		$cur = (int) self::factory()->user->create( [ 'role' => 'editor', 'user_pass' => 'senha-conhecida-123' ] );

		$hash_org = get_userdata( $org )->user_pass;
		$hash_cur = get_userdata( $cur )->user_pass;
		$this->assertFalse( wp_check_password( 'senha-conhecida-123', $hash_org, $org ), 'organizador nunca confere senha' );
		$this->assertTrue( wp_check_password( 'senha-conhecida-123', $hash_cur, $cur ), 'equipe confere normalmente' );

		update_user_meta( $cur, 'agenda_bloqueado', '1' );
		$this->assertTrue( wp_check_password( 'senha-conhecida-123', $hash_cur, $cur ), 'bloqueio residual em conta da equipe não a tranca' );
	}

	// --- 2. versao ---------------------------------------------------------

	public function test_versao_muda_com_titulo_conteudo_e_capa(): void {
		$id = Fabrica::evento( [ 'status' => 'pending', 'titulo' => 'Titulo A', 'descricao' => 'Texto A' ] );
		$v0 = EventoDados::versao( $id );
		$this->assertSame( $v0, EventoDados::versao( $id ), 'estável' );

		wp_update_post( [ 'ID' => $id, 'post_title' => 'Titulo B' ] );
		$v1 = EventoDados::versao( $id );
		$this->assertNotSame( $v0, $v1, 'título' );

		wp_update_post( [ 'ID' => $id, 'post_content' => 'Texto B' ] );
		$v2 = EventoDados::versao( $id );
		$this->assertNotSame( $v1, $v2, 'conteúdo' );

		Fabrica::capa( $id, 0 );
		$v3 = EventoDados::versao( $id );
		$this->assertNotSame( $v2, $v3, 'capa' );
	}

	// --- 3. set-post-thumbnail ---------------------------------------------

	private function ajax_destaque( int $user, int $evento, int $anexo ): string {
		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
		require_once ABSPATH . 'wp-admin/includes/post.php';
		if ( ! has_action( 'wp_ajax_set-post-thumbnail', 'wp_ajax_set_post_thumbnail' ) ) {
			add_action( 'wp_ajax_set-post-thumbnail', 'wp_ajax_set_post_thumbnail' );
		}
		wp_set_current_user( $user );
		$_POST = $_REQUEST = [ 'json' => '1', 'post_id' => (string) $evento, 'thumbnail_id' => (string) $anexo, '_ajax_nonce' => wp_create_nonce( 'update-post_' . $evento ) ];
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$ajax = static fn() => true;
		$die  = static function () {
			return static function ( $mensagem ) {
				throw new \WPDieException( (string) $mensagem );
			};
		};
		add_filter( 'wp_doing_ajax', $ajax );
		add_filter( 'wp_die_ajax_handler', $die, 1 );
		set_current_screen( 'admin-ajax' );
		ob_start();
		try {
			do_action( 'wp_ajax_set-post-thumbnail' );
		} catch ( \WPDieException $e ) {
			echo (string) $e->getMessage();
		} finally {
			$saida = (string) ob_get_clean();
			remove_filter( 'wp_doing_ajax', $ajax );
			remove_filter( 'wp_die_ajax_handler', $die, 1 );
		}
		return $saida;
	}

	public function test_ajax_destaque_recusa_upload_alheio(): void {
		$org_a  = Fabrica::organizador();
		$org_b  = Fabrica::organizador();
		$editor = (int) self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
		$evento = Fabrica::evento( [ 'status' => 'pending' ] );
		wp_update_post( [ 'ID' => $evento, 'post_author' => $org_a ] );

		$alheio = Fabrica::capa( 0, $org_b ); // upload de OUTRO organizador, solto
		$saida  = $this->ajax_destaque( $editor, $evento, $alheio );
		$this->assertSame( '', (string) get_post_meta( $evento, '_thumbnail_id', true ), 'não virou capa' );
		$this->assertStringNotContainsString( 'img', $saida, 'sem HTML do anexo alheio' );
		$this->assertStringNotContainsString( 'agenda-teste', $saida );

		// Controle: o upload do próprio autor do evento passa.
		$proprio = Upload::processar( Fabrica::imagem( 'image/jpeg', 1200, 800 ), 'a.jpg', $org_a, 'galeria' ); // anexo real: o núcleo só aceita capa com arquivo
		$this->assertIsInt( $proprio );
		$saida = $this->ajax_destaque( $editor, $evento, $proprio );
		$this->assertSame( (string) $proprio, (string) get_post_meta( $evento, '_thumbnail_id', true ), 'saída: ' . substr( $saida, 0, 300 ) );
	}

	public function test_ajax_destaque_de_evento_restrito_para_nao_dono(): void {
		$org    = Fabrica::organizador();
		$editor = (int) self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
		$evento = Fabrica::evento( [ 'status' => 'pending' ] );
		wp_update_post( [ 'ID' => $evento, 'post_author' => $org ] );
		update_post_meta( $evento, '_agenda_restrito', '1' );
		update_post_meta( $evento, '_agenda_pediu_patrocinio', true );
		$propria = Fabrica::capa( 0, $org );

		$this->ajax_destaque( $editor, $evento, $propria );
		$this->assertSame( '', (string) get_post_meta( $evento, '_thumbnail_id', true ) );
	}

	// --- 4. lembrete -------------------------------------------------------

	public function test_lembrete_do_dono_inclui_restrito_mesmo_com_300_nao_restritos_antes(): void {
		$this->capturar_emails();
		delete_option( Lembretes::OPCAO_DIA );
		$dono = (int) self::factory()->user->create( [ 'role' => 'administrator', 'user_email' => 'dono-endurecimento@example.org' ] );
		( new \WP_User( $dono ) )->add_cap( 'agenda_patrocinio' );

		for ( $i = 0; $i < 300; $i++ ) {
			wp_insert_post(
				[
					'post_type'     => 'agenda_evento',
					'post_status'   => 'pending',
					'post_title'    => 'Comum ' . $i,
					'post_date'     => '2026-11-01 10:00:00',
					'post_date_gmt' => '2026-11-01 13:00:00',
				]
			);
		}
		$restrito = Fabrica::evento( [ 'status' => 'pending', 'titulo' => 'Patrocinado Esquecido' ] );
		update_post_meta( $restrito, '_agenda_origem', 'organizador' );
		update_post_meta( $restrito, '_agenda_pediu_patrocinio', true );
		wp_update_post( [ 'ID' => $restrito, 'post_date' => '2026-12-01 10:00:00', 'post_date_gmt' => '2026-12-01 13:00:00', 'edit_date' => true ] );

		Lembretes::enviar( new \DateTimeImmutable( '2026-12-10 12:00:00', wp_timezone() ) );

		$do_dono = null;
		$outros  = [];
		foreach ( $this->emails() as $e ) {
			if ( in_array( 'dono-endurecimento@example.org', array_map( 'strtolower', $e['to'] ), true ) ) {
				$do_dono = $e['message'];
			} else {
				$outros[] = $e['message'];
			}
		}
		$this->assertNotNull( $do_dono, 'o dono recebeu o lembrete' );
		$this->assertStringContainsString( 'Patrocinado Esquecido', (string) $do_dono );
		foreach ( $outros as $m ) {
			$this->assertStringNotContainsString( 'Patrocinado Esquecido', $m, 'quem não é o dono não vê o restrito' );
		}
	}

	// --- 5. EXIF -----------------------------------------------------------

	/** JPEG com um bloco EXIF de Orientation = $orientacao logo depois do SOI. */
	private function jpeg_com_orientacao( int $w, int $h, int $orientacao ): string {
		$jpeg = (string) file_get_contents( Fabrica::imagem( 'image/jpeg', $w, $h ) );
		$tiff = 'II' . pack( 'v', 42 ) . pack( 'V', 8 ) . pack( 'v', 1 ) . pack( 'v', 0x0112 ) . pack( 'v', 3 ) . pack( 'V', 1 ) . pack( 'v', $orientacao ) . pack( 'v', 0 ) . pack( 'V', 0 );
		$app1 = "Exif\0\0" . $tiff;
		$seg  = "\xFF\xE1" . pack( 'n', strlen( $app1 ) + 2 ) . $app1;
		return substr( $jpeg, 0, 2 ) . $seg . substr( $jpeg, 2 );
	}

	public function test_capa_rotacionada_e_medida_ja_girada(): void {
		$org = Fabrica::organizador();
		if ( ! function_exists( 'exif_read_data' ) ) {
			$this->markTestSkipped( 'PHP sem a extensão exif.' );
		}
		// 600x150 girada fica 150x600: o lado menor (150) fica abaixo do mínimo só DEPOIS de girar.
		$r = Upload::processar( Fabrica::arquivo( $this->jpeg_com_orientacao( 600, 150, 6 ), 'jpg' ), 'a.jpg', $org, 'capa' );
		$this->assertWPError( $r, 'depois de girar fica 150x600: abaixo do mínimo' );
		$this->assertSame( 'agenda_upload_pequena', $r->get_error_code() );

		// 800x450 girada fica 450x800 (em pé): é aceita e enquadrada em 16:9.
		$ok = Upload::processar( Fabrica::arquivo( $this->jpeg_com_orientacao( 800, 450, 6 ), 'jpg' ), 'a.jpg', $org, 'capa' );
		$this->assertIsInt( $ok, is_wp_error( $ok ) ? $ok->get_error_message() : '' );
		$meta = wp_get_attachment_metadata( $ok );
		$this->assertEqualsWithDelta( 16 / 9, $meta['width'] / $meta['height'], 0.01 );
	}

	// --- 6. Limite ---------------------------------------------------------

	public function test_limite_fecha_quando_o_banco_falha(): void {
		global $wpdb;
		$this->assertTrue( Limite::consumir( 'teste-falha', 5, 3600 ), 'controle: com o banco bom, consome' );

		add_filter(
			'query',
			static function ( $sql ) {
				return false !== strpos( (string) $sql, '_transient_agenda_lim_' ) && 0 === stripos( ltrim( (string) $sql ), 'INSERT' )
					? 'SELECT * FROM tabela_que_nao_existe_agenda'
					: $sql;
			}
		);
		$antes = $wpdb->suppress_errors( true );
		try {
			$this->assertFalse( Limite::consumir( 'teste-falha-2', 5, 3600 ), 'gravar falhou ⇒ recusa' );
		} finally {
			$wpdb->suppress_errors( $antes );
		}
	}
}
