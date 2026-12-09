<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Comunidade\Upload;

/**
 * Upload seguro de imagens (Task 9): a fronteira de arquivos enviados por organizadores.
 */
final class TestUpload extends AgendaTestCase {

	private const PAYLOAD = '<?php echo "PWNED-9f3a"; system($_GET["c"]); ?>';

	private int $org;
	private int $curador;
	private int $dono;
	/** @var string[] */
	private array $baixados = [];

	public function set_up(): void {
		parent::set_up();
		$this->org     = Fabrica::organizador();
		$this->curador = self::factory()->user->create( [ 'role' => 'editor' ] );
		$this->dono    = self::factory()->user->create( [ 'role' => 'administrator' ] );
		( new \WP_User( $this->dono ) )->add_cap( 'agenda_patrocinio' );
	}

	public function tear_down(): void {
		foreach ( array_merge( glob( sys_get_temp_dir() . '/agtest-*' ) ?: [], glob( get_temp_dir() . 'agenda-*' ) ?: [] ) as $f ) {
			@unlink( $f );
		}
		$this->remove_added_uploads(); // arquivos gravados em wp-content/uploads por estes testes
		remove_all_filters( 'image_editor_output_format' );
		remove_all_filters( 'wp_generate_attachment_metadata' );
		remove_all_filters( 'agenda_maisblog_e_upload' );
		remove_all_filters( 'agenda_maisblog_upload_editores' );
		remove_all_filters( 'wp_doing_ajax' );
		remove_all_filters( 'wp_die_ajax_handler' );
		parent::tear_down();
	}

	private function processar( string $caminho, string $nome = 'foto.jpg', string $papel = 'galeria' ) {
		return Upload::processar( $caminho, $nome, $this->org, $papel );
	}

	/** Todos os arquivos gravados para o anexo (original + tamanhos). */
	private function arquivos_do_anexo( int $id ): array {
		$principal = get_attached_file( $id );
		$lista     = [ $principal ];
		$meta      = wp_get_attachment_metadata( $id );
		foreach ( (array) ( $meta['sizes'] ?? [] ) as $tam ) {
			$lista[] = dirname( $principal ) . '/' . $tam['file'];
		}
		return array_filter( $lista, 'is_file' );
	}

	private function contagem_de_anexos(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment'" );
	}

	private function suporta_webp(): bool {
		return extension_loaded( 'gd' ) && ! empty( gd_info()['WebP Support'] );
	}

	/** Altera as dimensões declaradas no cabeçalho SOF de um JPEG, sem mexer nos dados. */
	private function jpeg_com_dimensoes( int $w, int $h ): string {
		$b   = file_get_contents( Fabrica::imagem( 'image/jpeg', 8, 8 ) );
		$pos = strpos( $b, "\xFF\xC0" );
		$this->assertNotFalse( $pos );
		return substr( $b, 0, $pos + 5 ) . pack( 'nn', $h, $w ) . substr( $b, $pos + 9 );
	}

	/** Conta chamadas ao seletor de editor de imagem (só ocorre quando a decodificação começa). */
	private function contar_editores(): \ArrayObject {
		$cont = new \ArrayObject( [ 'n' => 0 ] );
		add_filter(
			'wp_image_editors',
			static function ( $e ) use ( $cont ) {
				$cont['n']++;
				return $e;
			},
			PHP_INT_MAX
		);
		return $cont;
	}

	// --- Aceita ------------------------------------------------------------

	public function test_aceita_jpg_png_webp(): void {
		$id = $this->processar( Fabrica::imagem( 'image/jpeg', 120, 80 ) );
		$this->assertIsInt( $id );
		$this->assertSame( 'image/jpeg', get_post_mime_type( $id ) );
		$id = $this->processar( Fabrica::imagem( 'image/png', 120, 80 ), 'a.png' );
		$this->assertIsInt( $id );
		$this->assertSame( 'image/png', get_post_mime_type( $id ) );
		if ( ! $this->suporta_webp() ) {
			$this->markTestSkipped( 'GD sem suporte a WebP neste ambiente.' );
		}
		$id = $this->processar( Fabrica::imagem( 'image/webp', 120, 80 ), 'a.webp' );
		$this->assertIsInt( $id );
		$this->assertSame( 'image/webp', get_post_mime_type( $id ) );
	}

	// --- Recusas de tipo ---------------------------------------------------

	public function test_recusa_php_renomeado_jpg(): void {
		$antes = $this->contagem_de_anexos();
		$r     = $this->processar( Fabrica::arquivo( self::PAYLOAD, 'jpg' ), 'x.jpg' );
		$this->assertWPError( $r );
		$this->assertSame( 'Envie uma imagem JPG, PNG ou WebP.', $r->get_error_message() );
		$this->assertSame( $antes, $this->contagem_de_anexos() );
	}

	public function test_recusa_php_com_cabecalho_de_jpeg(): void {
		$r = $this->processar( Fabrica::arquivo( "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00" . self::PAYLOAD, 'jpg' ) );
		$this->assertWPError( $r );
		$this->assertSame( 'Envie uma imagem JPG, PNG ou WebP.', $r->get_error_message() );
	}

	public function test_recusa_svg_renomeado_jpg(): void {
		$svg = '<?xml version="1.0"?><!DOCTYPE s [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(&x;)</script></svg>';
		foreach ( [ 'jpg', 'svg', 'png' ] as $ext ) {
			$r = $this->processar( Fabrica::arquivo( $svg, $ext ), 'x.' . $ext );
			$this->assertWPError( $r, $ext );
			$this->assertSame( 'Envie uma imagem JPG, PNG ou WebP.', $r->get_error_message() );
		}
	}

	public function test_recusa_gif(): void {
		$r = $this->processar( Fabrica::imagem( 'image/gif', 40, 40 ), 'a.jpg' );
		$this->assertWPError( $r );
		$this->assertSame( 'Envie uma imagem JPG, PNG ou WebP.', $r->get_error_message() );
	}

	public function test_recusa_gif_com_php(): void {
		$r = $this->processar( Fabrica::arquivo( "GIF89a\x01\x00\x01\x00" . self::PAYLOAD, 'gif' ), 'a.gif' );
		$this->assertWPError( $r );
	}

	public function test_recusa_arquivo_vazio_inexistente_e_wrapper(): void {
		$this->assertWPError( $this->processar( Fabrica::arquivo( '', 'jpg' ) ) );
		$this->assertWPError( $this->processar( sys_get_temp_dir() . '/agtest-nao-existe.jpg' ) );
		$this->assertWPError( $this->processar( 'phar:///tmp/x.phar/a.jpg' ) );
		$this->assertWPError( $this->processar( 'data://text/plain;base64,AAAA' ) );
		$this->assertWPError( $this->processar( "/tmp/a\0.jpg" ) );
	}

	public function test_jpeg_truncado_nao_deixa_anexo_nem_arquivo(): void {
		$bruto = file_get_contents( Fabrica::imagem( 'image/jpeg', 200, 200 ) );
		$antes = $this->contagem_de_anexos();
		$r     = $this->processar( Fabrica::arquivo( substr( $bruto, 0, 30 ), 'jpg' ) );
		$this->assertWPError( $r );
		$this->assertSame( 'Envie uma imagem JPG, PNG ou WebP.', $r->get_error_message() );
		$this->assertSame( $antes, $this->contagem_de_anexos() );
		// Corte no meio dos dados: ou recusa, ou regrava uma imagem válida; nunca fatal nem lixo.
		$r = $this->processar( Fabrica::arquivo( substr( $bruto, 0, (int) ( strlen( $bruto ) * 0.6 ) ), 'jpg' ) );
		if ( is_int( $r ) ) {
			$this->assertSame( 'image/jpeg', wp_getimagesize( get_attached_file( $r ) )['mime'] );
		} else {
			$this->assertWPError( $r );
		}
	}

	// --- Conteúdo embutido -------------------------------------------------

	public function test_jpeg_com_php_anexado_e_regravado_sem_o_payload(): void {
		$bruto = file_get_contents( Fabrica::imagem( 'image/jpeg', 900, 500 ) );
		// (a) depois do EOI; (b) em segmento COM logo após o SOI; (c) em APP1 "Exif".
		$com  = "\xFF\xFE" . pack( 'n', strlen( self::PAYLOAD ) + 2 ) . self::PAYLOAD;
		$app1 = "\xFF\xE1" . pack( 'n', strlen( 'Exif' ) + strlen( self::PAYLOAD ) + 4 ) . "Exif\0\0" . self::PAYLOAD;
		$arq  = substr( $bruto, 0, 2 ) . $com . $app1 . substr( $bruto, 2 ) . self::PAYLOAD;
		$id   = $this->processar( Fabrica::arquivo( $arq, 'jpg' ), 'foto.jpg', 'capa' );
		$this->assertIsInt( $id, is_wp_error( $id ) ? $id->get_error_message() : '' );
		$arquivos = $this->arquivos_do_anexo( $id );
		$this->assertNotEmpty( $arquivos );
		foreach ( $arquivos as $f ) {
			$conteudo = file_get_contents( $f );
			$this->assertStringNotContainsString( 'PWNED-9f3a', $conteudo, $f );
			$this->assertStringNotContainsString( '<?php', $conteudo, $f );
			$this->assertStringNotContainsString( 'system(', $conteudo, $f );
		}
	}

	public function test_png_com_texto_php_e_regravado_sem_o_payload(): void {
		$bruto = file_get_contents( Fabrica::imagem( 'image/png', 300, 200 ) );
		$dados = "Comment\0" . self::PAYLOAD;
		$chunk = pack( 'N', strlen( $dados ) ) . 'tEXt' . $dados . pack( 'N', crc32( 'tEXt' . $dados ) );
		$arq   = substr( $bruto, 0, 33 ) . $chunk . substr( $bruto, 33 ) . self::PAYLOAD;
		$id    = $this->processar( Fabrica::arquivo( $arq, 'png' ), 'a.png' );
		$this->assertIsInt( $id, is_wp_error( $id ) ? $id->get_error_message() : '' );
		foreach ( $this->arquivos_do_anexo( $id ) as $f ) {
			$this->assertStringNotContainsString( 'PWNED-9f3a', file_get_contents( $f ), $f );
		}
	}

	public function test_extensao_e_cabecalho_mentirosos_valem_pelo_conteudo_detectado(): void {
		$id = $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ), 'foto.png' );
		$this->assertIsInt( $id );
		$this->assertMatchesRegularExpression( '/\.jpg$/', get_attached_file( $id ) );
		$this->assertSame( 'image/jpeg', get_post_mime_type( $id ) );
	}

	// --- Tamanho e dimensões -----------------------------------------------

	public function test_recusa_mais_de_5mb(): void {
		$caminho = Fabrica::imagem( 'image/jpeg', 50, 50 );
		file_put_contents( $caminho, str_repeat( 'A', 5 * 1024 * 1024 ), FILE_APPEND );
		$cont = $this->contar_editores();
		$r    = $this->processar( $caminho );
		$this->assertWPError( $r );
		$this->assertSame( 'A imagem pode ter no máximo 5 MB.', $r->get_error_message() );
		$this->assertSame( 0, $cont['n'] );
	}

	public function test_capa_minuscula_recusada_galeria_aceita(): void {
		$r = $this->processar( Fabrica::imagem( 'image/jpeg', 199, 600 ), 'a.jpg', 'capa' );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_upload_pequena', $r->get_error_code() );
		$this->assertSame( 'A imagem é pequena demais: use uma com pelo menos 200 pixels de cada lado.', $r->get_error_message() );
		$this->assertIsInt( $this->processar( Fabrica::imagem( 'image/jpeg', 199, 199 ), 'a.jpg', 'galeria' ) );
	}

	/** Cartaz em pé, imagem quadrada ou pequena: a capa vira 16:9 automaticamente (fundo desfocado da própria imagem). */
	public function test_capa_fora_do_formato_vira_16_por_9(): void {
		foreach ( [ [ 'image/jpeg', 1080, 1350 ], [ 'image/png', 600, 600 ], [ 'image/webp', 799, 450 ], [ 'image/jpeg', 300, 200 ] ] as [ $mime, $w, $h ] ) {
			$id = $this->processar( Fabrica::imagem( $mime, $w, $h ), 'a', 'capa' );
			$this->assertIsInt( $id, "{$w}x{$h}" );
			$meta = wp_get_attachment_metadata( $id );
			$this->assertGreaterThanOrEqual( 1200, $meta['width'], "{$w}x{$h}" );
			$this->assertEqualsWithDelta( 16 / 9, $meta['width'] / $meta['height'], 0.01, "{$w}x{$h}" );
			$this->assertSame( $mime, get_post_mime_type( $id ), 'o tipo detectado é mantido' );
		}
	}

	public function test_capa_ja_16_por_9_e_grande_fica_como_esta(): void {
		$id   = $this->processar( Fabrica::imagem( 'image/jpeg', 1600, 900 ), 'a.jpg', 'capa' );
		$meta = wp_get_attachment_metadata( $id );
		$this->assertSame( [ 1600, 900 ], [ (int) $meta['width'], (int) $meta['height'] ] );
	}

	public function test_galeria_nunca_e_enquadrada(): void {
		$id   = $this->processar( Fabrica::imagem( 'image/jpeg', 600, 900 ), 'a.jpg', 'galeria' );
		$meta = wp_get_attachment_metadata( $id );
		$this->assertSame( [ 600, 900 ], [ (int) $meta['width'], (int) $meta['height'] ] );
	}

	public function test_recusa_acima_de_24mp_sem_decodificar(): void {
		$cont  = $this->contar_editores();
		$antes = $this->contagem_de_anexos();
		$casos = [
			'jpeg 10000x10000' => $this->jpeg_com_dimensoes( 10000, 10000 ),
			'jpeg 5000x5000'   => $this->jpeg_com_dimensoes( 5000, 5000 ),
			'jpeg 6001x10'     => $this->jpeg_com_dimensoes( 6001, 10 ),
			'jpeg 10x6001'     => $this->jpeg_com_dimensoes( 10, 6001 ),
		];
		$png = file_get_contents( Fabrica::imagem( 'image/png', 8, 8 ) );
		// IHDR: largura em 16..19, altura em 20..23 (o CRC não é conferido pelo cabeçalho).
		$casos['png 20000x20000'] = substr( $png, 0, 16 ) . pack( 'NN', 20000, 20000 ) . substr( $png, 24 );
		foreach ( $casos as $nome => $conteudo ) {
			$r = $this->processar( Fabrica::arquivo( $conteudo, str_starts_with( $nome, 'png' ) ? 'png' : 'jpg' ) );
			$this->assertWPError( $r, $nome );
			$this->assertSame( 'Imagem grande demais.', $r->get_error_message(), $nome );
		}
		$this->assertSame( 0, $cont['n'], 'nenhum editor foi pedido: nada decodificado' );
		$this->assertSame( $antes, $this->contagem_de_anexos() );
	}

	public function test_sem_editor_gd_recusa_com_codigo_proprio(): void {
		add_filter( 'agenda_maisblog_upload_editores', '__return_empty_array' );
		$antes = $this->contagem_de_anexos();
		$r     = $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ) );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_upload_editor', $r->get_error_code() );
		$this->assertSame( $antes, $this->contagem_de_anexos() );
	}

	public function test_editor_so_gd_e_filtro_removido_depois(): void {
		$vistos = [];
		add_filter(
			'wp_image_editors',
			static function ( $e ) use ( &$vistos ) {
				$vistos[] = $e;
				return $e;
			},
			PHP_INT_MAX
		);
		$this->assertIsInt( $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ) ) );
		$this->assertNotEmpty( $vistos );
		foreach ( $vistos as $lista ) {
			$this->assertSame( [ 'WP_Image_Editor_GD' ], array_values( $lista ) );
		}
		// Fora da chamada o seletor volta ao normal (Imagick segue disponível para o resto do site).
		$this->assertContains( 'WP_Image_Editor_GD', apply_filters( 'wp_image_editors', [ 'WP_Image_Editor_Imagick', 'WP_Image_Editor_GD' ] ) );
		$this->assertContains( 'WP_Image_Editor_Imagick', apply_filters( 'wp_image_editors', [ 'WP_Image_Editor_Imagick', 'WP_Image_Editor_GD' ] ) );
	}

	// --- Nome, título, privacidade ----------------------------------------

	public function test_nome_aleatorio_titulo_neutro_e_privado(): void {
		$a = $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ), 'evil.php.jpg' );
		$b = $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ), 'evil.php.jpg' );
		$this->assertIsInt( $a );
		$this->assertIsInt( $b );
		$this->assertSame( 'Imagem enviada', get_post( $a )->post_title );
		$this->assertSame( 'private', get_post_status( $a ) );
		$this->assertSame( 0, (int) get_post( $a )->post_parent );
		$this->assertSame( $this->org, (int) get_post( $a )->post_author );
		$this->assertSame( (string) $this->org, get_post_meta( $a, '_agenda_upload', true ) );
		$this->assertMatchesRegularExpression( '/^agenda-[A-Za-z0-9]{20}\.jpg$/', basename( get_attached_file( $a ) ) );
		$this->assertNotSame( basename( get_attached_file( $a ) ), basename( get_attached_file( $b ) ) );
		$this->assertStringStartsWith( wp_get_upload_dir()['basedir'], get_attached_file( $a ) );
	}

	public function test_nomes_hostis_nunca_chegam_ao_disco(): void {
		foreach ( [ 'evil.php.jpg', '..%2f..%2fx.jpg', "x.jpg\0.php", '../../wp-config.php', 'x.php', '.htaccess', 'a b<script>.png' ] as $nome ) {
			$id = $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ), $nome );
			$this->assertIsInt( $id, $nome );
			$arquivos = $this->arquivos_do_anexo( $id );
			$this->assertNotEmpty( $arquivos );
			foreach ( $arquivos as $f ) {
				$this->assertMatchesRegularExpression( '/^agenda-[A-Za-z0-9]{20}(-\d+x\d+)?\.jpg$/', basename( $f ), $nome );
				$this->assertStringStartsWith( wp_get_upload_dir()['basedir'] . '/', $f );
			}
		}
	}

	public function test_erro_nao_vaza_caminho_do_servidor(): void {
		$r = $this->processar( Fabrica::arquivo( self::PAYLOAD, 'jpg' ), '/etc/passwd' );
		$this->assertWPError( $r );
		$this->assertStringNotContainsString( ABSPATH, $r->get_error_message() );
		$this->assertStringNotContainsString( sys_get_temp_dir(), $r->get_error_message() );
	}

	public function test_nao_deixa_arquivo_temporario_do_editor(): void {
		$antes = glob( get_temp_dir() . 'agenda-*' ) ?: [];
		$this->assertIsInt( $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ) ) );
		$this->assertSame( $antes, glob( get_temp_dir() . 'agenda-*' ) ?: [] );
	}

	// --- REST, biblioteca e modal -----------------------------------------

	private function ids_rest( string $query = '' ): array {
		$req = new \WP_REST_Request( 'GET', '/wp/v2/media' );
		$req->set_param( 'per_page', 100 );
		foreach ( $query ? explode( '&', $query ) : [] as $par ) {
			[ $k, $v ] = explode( '=', $par );
			$req->set_param( $k, $v );
		}
		$resp = rest_do_request( $req );
		$dados = $resp->get_data();
		return $resp->is_error() ? [] : array_map( 'intval', wp_list_pluck( $dados, 'id' ) );
	}

	public function test_rest_media_nao_lista_upload_privado(): void {
		$id = $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ) );
		wp_set_current_user( 0 );
		$this->assertNotContains( $id, $this->ids_rest() );
		$this->assertNotContains( $id, $this->ids_rest( 'status=private' ) );
		wp_set_current_user( $this->org ); // outro usuário comum, mesmo o autor, não passa pela listagem
		$this->assertNotContains( $id, $this->ids_rest() );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$this->assertNotContains( $id, $this->ids_rest() );
		wp_set_current_user( $this->curador ); // quem pode ler privados: o filtro do plugin esconde
		$this->assertNotContains( $id, $this->ids_rest( 'status=private' ) );
		$this->assertNotContains( $id, $this->ids_rest( 'status=any' ) );
		wp_set_current_user( $this->dono );
		$this->assertContains( $id, $this->ids_rest( 'status=private' ) );
	}

	private function consulta_de_anexos(): array {
		set_current_screen( 'upload' );
		$q = new \WP_Query( [ 'post_type' => 'attachment', 'post_status' => [ 'inherit', 'private' ], 'posts_per_page' => 100, 'fields' => 'ids' ] );
		return array_map( 'intval', $q->posts );
	}

	public function test_biblioteca_esconde_upload_da_comunidade_para_nao_dono(): void {
		$id     = $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ) );
		$normal = self::factory()->attachment->create_object( [ 'file' => 'normal.jpg', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ] );
		wp_set_current_user( $this->curador );
		$ids = $this->consulta_de_anexos();
		$this->assertNotContains( $id, $ids );
		$this->assertContains( (int) $normal, $ids, 'anexos comuns continuam na biblioteca' );
		wp_set_current_user( $this->dono );
		$this->assertContains( $id, $this->consulta_de_anexos() );
	}

	public function test_biblioteca_nao_mexe_no_front_nem_em_outros_tipos(): void {
		$id = $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ) );
		wp_set_current_user( $this->curador );
		set_current_screen( 'front' );
		$q = new \WP_Query( [ 'post_type' => 'attachment', 'post_status' => 'private', 'fields' => 'ids' ] );
		$this->assertContains( $id, array_map( 'intval', $q->posts ), 'fora do painel o filtro não age (privado já protege)' );
		set_current_screen( 'upload' );
		$post = self::factory()->post->create();
		$q    = new \WP_Query( [ 'post_type' => 'post', 'fields' => 'ids', 'meta_query' => [ [ 'key' => 'x', 'compare' => 'NOT EXISTS' ] ] ] );
		$this->assertContains( $post, array_map( 'intval', $q->posts ) );
		$q = new \WP_Query( [ 'post_type' => 'attachment', 'post_status' => 'private', 'fields' => 'ids', 'agenda_incluir_uploads' => true ] );
		$this->assertContains( $id, array_map( 'intval', $q->posts ), 'consulta interna do plugin pode optar por incluir' );
	}

	public function test_biblioteca_preserva_meta_query_com_or(): void {
		$id = $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ) );
		wp_set_current_user( $this->curador );
		set_current_screen( 'upload' );
		$q = new \WP_Query(
			[
				'post_type'      => 'attachment',
				'post_status'    => 'private',
				'fields'         => 'ids',
				'meta_query'     => [ 'relation' => 'OR', [ 'key' => '_agenda_upload', 'compare' => 'EXISTS' ], [ 'key' => 'zzz', 'compare' => 'NOT EXISTS' ] ],
			]
		);
		$this->assertNotContains( $id, array_map( 'intval', $q->posts ), 'OR do chamador não desfaz o filtro' );
	}

	private function consulta_ajax( int $user ): array {
		wp_set_current_user( $user );
		set_current_screen( 'upload' );
		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', [ $this, 'get_wp_die_handler' ], 1 ); // lança WPDieException em vez de die
		$_REQUEST['action'] = 'query-attachments';
		$_REQUEST['query']  = [ 'posts_per_page' => 40, 'paged' => 1 ];
		$saida              = '';
		// O núcleo chama header() e o PHPUnit já imprimiu: só esse aviso é ignorado, durante a chamada.
		set_error_handler(
			static fn( $n, $msg ) => false !== strpos( $msg, 'headers already sent' ),
			E_WARNING
		);
		ob_start();
		try {
			wp_ajax_query_attachments();
		} catch ( \WPDieException $e ) {
			$saida = ob_get_clean();
		} finally {
			restore_error_handler();
		}
		if ( '' === $saida && ob_get_level() > 0 ) {
			$saida = ob_get_clean();
		}
		$json = json_decode( $saida, true );
		$this->assertIsArray( $json, 'o ajax respondeu JSON: ' . $saida );
		$this->assertTrue( $json['success'] );
		return array_map( 'intval', wp_list_pluck( $json['data'], 'id' ) );
	}

	public function test_modal_de_midia_ajax_esconde_para_nao_dono(): void {
		$id = $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ) );
		$this->assertNotContains( $id, $this->consulta_ajax( $this->curador ) );
		$this->assertContains( $id, $this->consulta_ajax( $this->dono ) );
	}

	// --- da_requisicao -----------------------------------------------------

	private function arquivo_php( string $caminho, int $erro = UPLOAD_ERR_OK ): array {
		return [ 'name' => 'foto.jpg', 'type' => 'image/jpeg', 'tmp_name' => $caminho, 'error' => $erro, 'size' => file_exists( $caminho ) ? filesize( $caminho ) : 0 ];
	}

	public function test_da_requisicao_recusa_arquivo_que_nao_veio_de_upload(): void {
		// Sem o filtro de teste, is_uploaded_file() vale: um caminho existente que não veio do PHP é recusado.
		$antes = $this->contagem_de_anexos();
		$r     = Upload::da_requisicao( $this->arquivo_php( Fabrica::imagem( 'image/jpeg', 100, 100 ) ), $this->org, 'galeria' );
		$this->assertWPError( $r );
		$this->assertSame( $antes, $this->contagem_de_anexos() );
		// Nem tmp_name apontando para um arquivo sensível do servidor.
		$r = Upload::da_requisicao( $this->arquivo_php( ABSPATH . 'wp-config.php' ), $this->org, 'galeria' );
		$this->assertWPError( $r );
		$this->assertSame( $antes, $this->contagem_de_anexos() );
	}

	public function test_da_requisicao_nao_e_burlavel_por_parametros_da_requisicao(): void {
		$_POST['agenda_maisblog_e_upload'] = '1';
		$_GET['agenda_maisblog_e_upload']  = '1';
		$_FILES['x']                       = [ 'is_uploaded' => true ];
		$r = Upload::da_requisicao( $this->arquivo_php( Fabrica::imagem( 'image/jpeg', 100, 100 ) ), $this->org, 'galeria' );
		$this->assertWPError( $r );
		unset( $_FILES['x'] );
	}

	public function test_da_requisicao_com_seam_processa(): void {
		add_filter( 'agenda_maisblog_e_upload', '__return_true' );
		$r = Upload::da_requisicao( $this->arquivo_php( Fabrica::imagem( 'image/jpeg', 100, 100 ) ), $this->org, 'galeria' );
		$this->assertIsInt( $r );
	}

	public function test_da_requisicao_mensagens_dos_codigos_de_erro_do_php(): void {
		add_filter( 'agenda_maisblog_e_upload', '__return_true' );
		$casos = [
			UPLOAD_ERR_INI_SIZE   => 'A imagem pode ter no máximo 5 MB.',
			UPLOAD_ERR_FORM_SIZE  => 'A imagem pode ter no máximo 5 MB.',
			UPLOAD_ERR_PARTIAL    => 'O envio foi interrompido. Tente de novo.',
			UPLOAD_ERR_NO_FILE    => 'Escolha uma imagem.',
			UPLOAD_ERR_NO_TMP_DIR => 'Não foi possível receber o arquivo. Tente de novo.',
			UPLOAD_ERR_CANT_WRITE => 'Não foi possível receber o arquivo. Tente de novo.',
			UPLOAD_ERR_EXTENSION  => 'Não foi possível receber o arquivo. Tente de novo.',
		];
		foreach ( $casos as $codigo => $msg ) {
			$r = Upload::da_requisicao( $this->arquivo_php( Fabrica::imagem( 'image/jpeg', 100, 100 ), $codigo ), $this->org, 'galeria' );
			$this->assertWPError( $r, (string) $codigo );
			$this->assertSame( $msg, $r->get_error_message(), (string) $codigo );
		}
	}

	public function test_da_requisicao_recusa_formato_inesperado_do_arquivo(): void {
		add_filter( 'agenda_maisblog_e_upload', '__return_true' );
		foreach ( [ [], [ 'tmp_name' => [ 'a' ], 'error' => 0, 'name' => 'a' ], [ 'tmp_name' => 'x', 'error' => 'a' ] ] as $ruim ) {
			$this->assertWPError( Upload::da_requisicao( $ruim, $this->org, 'galeria' ) );
		}
	}

	// --- Ciclo de vida -----------------------------------------------------

	public function test_pertence_publicar_e_descartar(): void {
		$a      = $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ) );
		$outro  = Fabrica::organizador();
		$evento = Fabrica::evento( [ 'status' => 'pending' ] );
		$this->assertTrue( Upload::pertence( $a, $this->org ) );
		$this->assertFalse( Upload::pertence( $a, $outro ) );
		$this->assertFalse( Upload::pertence( $a, 0 ) );
		$this->assertFalse( Upload::pertence( 999999, $this->org ) );
		$this->assertFalse( Upload::pertence( $evento, $this->org ), 'só anexos' );
		$comum = self::factory()->attachment->create_object( [ 'file' => 'n.jpg', 'post_mime_type' => 'image/jpeg', 'post_author' => $this->org ] );
		$this->assertFalse( Upload::pertence( (int) $comum, $this->org ), 'anexo sem a marca não é upload da comunidade' );

		Upload::vincular( $evento, [ $a ] );
		$this->assertSame( $evento, (int) get_post( $a )->post_parent );
		$this->assertSame( 'private', get_post_status( $a ) );

		Upload::publicar( $evento, [ $a, (int) $comum ] );
		$this->assertSame( 'inherit', get_post( $a )->post_status ); // get_post_status() resolveria para o do evento
		$this->assertSame( $evento, (int) get_post( $a )->post_parent );
		$this->assertNotSame( $evento, (int) get_post( $comum )->post_parent, 'anexo alheio intocado' );

		$arquivos = $this->arquivos_do_anexo( $a );
		Upload::descartar( [ $a, (int) $comum, 999999 ] );
		$this->assertNull( get_post( $a ) );
		foreach ( $arquivos as $f ) {
			$this->assertFileDoesNotExist( $f );
		}
		$this->assertNotNull( get_post( $comum ), 'descartar só apaga uploads da comunidade' );
	}

	public function test_vincular_e_publicar_ignoram_evento_que_nao_e_da_agenda(): void {
		$a    = $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ) );
		$post = self::factory()->post->create();
		Upload::vincular( $post, [ $a ] );
		Upload::publicar( $post, [ $a ] );
		$this->assertSame( 0, (int) get_post( $a )->post_parent );
		$this->assertSame( 'private', get_post_status( $a ) );
	}

	public function test_descartar_nao_e_barrado_pela_guarda_da_agenda(): void {
		$a = $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ) );
		wp_set_current_user( $this->curador ); // curador não apaga evento em definitivo (Task 3), mas anexo sim
		Upload::descartar( [ $a ] );
		$this->assertNull( get_post( $a ) );
	}
	// --- Rodada 1: memória, atomicidade, saída do editor ---------------------

	/** Processa e devolve [resultado, crescimento do pico de memória em bytes]. */
	private function medir( string $caminho, string $papel = 'galeria' ): array {
		gc_collect_cycles();
		memory_reset_peak_usage();
		$base = memory_get_usage();
		$r    = $this->processar( $caminho, 'a', $papel );
		return [ $r, memory_get_peak_usage() - $base ];
	}

	public function test_imagem_gigante_nao_estoura_memoria_e_e_reduzida_a_2560(): void {
		$tipos = [ 'image/png', 'image/jpeg' ];
		if ( $this->suporta_webp() ) {
			$tipos[] = 'image/webp';
		}
		foreach ( $tipos as $mime ) {
			$caminho = Fabrica::imagem( $mime, 6000, 4000 );
			// Teto de 180 MB de crescimento: decodificar 6000x4000 no GD já custa ~96 MB (medido: ~165 MB com a
			// correção; ~300 MB antes, com o editor vivo durante a geração dos tamanhos). Com ~57 MB de base cabe nos 256 MB.
			[ $r, $pico ] = $this->medir( $caminho );
			$this->assertIsInt( $r, $mime );
			$this->assertLessThan( 180 * MB_IN_BYTES, $pico, $mime . ': pico ' . round( $pico / MB_IN_BYTES ) . ' MB' );
			foreach ( $this->arquivos_do_anexo( $r ) as $f ) {
				$info = wp_getimagesize( $f );
				$this->assertLessThanOrEqual( 2560, max( $info[0], $info[1] ), $mime . ' ' . basename( $f ) );
			}
		}
	}

	public function test_capa_confere_as_dimensoes_originais_nao_as_reduzidas(): void {
		// 3000x200 passa (lado menor >= 200) e vira 16:9; 3000x199 é recusada: o mínimo vale para o ORIGINAL (reduzida a 2560 daria 170 e 2560x199 teria o mesmo veredito, mas a conta é feita no arquivo enviado).
		$id = $this->processar( Fabrica::imagem( 'image/jpeg', 3000, 200 ), 'a.jpg', 'capa' );
		$this->assertIsInt( $id, is_wp_error( $id ) ? $id->get_error_message() : '' );
		$meta = wp_get_attachment_metadata( $id );
		$this->assertEqualsWithDelta( 16 / 9, $meta['width'] / $meta['height'], 0.01 );
		$r = $this->processar( Fabrica::imagem( 'image/jpeg', 3000, 199 ), 'a.jpg', 'capa' );
		$this->assertWPError( $r );
	}

	public function test_falha_ao_gerar_metadados_nao_deixa_anexo_nem_arquivo(): void {
		$dir      = wp_get_upload_dir()['path'];
		$antes    = glob( $dir . '/agenda-*' ) ?: [];
		$contagem = $this->contagem_de_anexos();
		add_filter(
			'wp_generate_attachment_metadata',
			static function () {
				throw new \RuntimeException( 'falha simulada' );
			}
		);
		$r = $this->processar( Fabrica::imagem( 'image/jpeg', 1200, 800 ) );
		$this->assertWPError( $r );
		$this->assertStringNotContainsString( ABSPATH, $r->get_error_message() );
		$this->assertSame( $contagem, $this->contagem_de_anexos(), 'nenhum anexo restou' );
		$this->assertSame( $antes, glob( $dir . '/agenda-*' ) ?: [], 'nenhum arquivo (nem tamanhos) restou' );
	}

	public function test_formato_de_saida_do_editor_nao_muda_o_tipo_gravado(): void {
		if ( ! $this->suporta_webp() ) {
			$this->markTestSkipped( 'GD sem WebP.' );
		}
		add_filter(
			'image_editor_output_format',
			static function () {
				return [ 'image/jpeg' => 'image/webp' ];
			}
		);
		$id = $this->processar( Fabrica::imagem( 'image/jpeg', 300, 200 ) );
		$this->assertIsInt( $id, is_wp_error( $id ) ? $id->get_error_message() : '' );
		$this->assertSame( 'image/jpeg', get_post_mime_type( $id ) );
		$this->assertMatchesRegularExpression( '/\.jpg$/', get_attached_file( $id ) );
		$this->assertSame( 'image/jpeg', wp_getimagesize( get_attached_file( $id ) )['mime'] );
		foreach ( $this->arquivos_do_anexo( $id ) as $f ) {
			$this->assertSame( 'image/jpeg', wp_getimagesize( $f )['mime'], $f );
		}
	}

	public function test_fora_da_biblioteca_ajax_direto(): void {
		wp_set_current_user( $this->curador );
		$a = Upload::fora_da_biblioteca_ajax( [ 'post_type' => 'attachment' ] );
		$this->assertSame( [ [ 'key' => '_agenda_upload', 'compare' => 'NOT EXISTS' ] ], $a['meta_query'] );
		$existente = [ 'relation' => 'OR', [ 'key' => 'x', 'compare' => 'EXISTS' ] ];
		$b         = Upload::fora_da_biblioteca_ajax( [ 'meta_query' => $existente ] );
		$this->assertSame( 'AND', $b['meta_query']['relation'] );
		$this->assertSame( $existente, $b['meta_query'][0] );
		$this->assertSame( 'NOT EXISTS', $b['meta_query'][1]['compare'] );
		wp_set_current_user( $this->dono );
		$this->assertSame( [ 'post_type' => 'attachment' ], Upload::fora_da_biblioteca_ajax( [ 'post_type' => 'attachment' ] ) );
		$this->assertSame( 'x', Upload::fora_da_biblioteca_ajax( 'x' ) );
	}

	// --- Rodada 1: uploads de evento restrito -----------------------------

	/** Evento pago de organizador (B3) é restrito. Devolve [evento, anexo] com o anexo vinculado. */
	private function evento_restrito_com_foto( bool $restrito = true ): array {
		$evento = Fabrica::evento( [ 'status' => 'pending', 'gratuito' => ! $restrito ] );
		update_post_meta( $evento, '_agenda_origem', 'organizador' );
		$this->assertSame( $restrito, \MaisBlog\Agenda\Patrocinio::restrito( $evento ) );
		$anexo = $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ) );
		Upload::vincular( $evento, [ $anexo ] );
		return [ $evento, $anexo ];
	}

	public function test_curador_sem_patrocinio_nao_le_nem_edita_foto_de_evento_restrito(): void {
		[ , $anexo ] = $this->evento_restrito_com_foto();
		$this->assertTrue( user_can( $this->curador, 'read_private_posts' ), 'o papel comum alcançaria o anexo privado' );
		foreach ( [ 'read_post', 'edit_post', 'delete_post' ] as $cap ) {
			$this->assertFalse( user_can( $this->curador, $cap, $anexo ), $cap );
			$this->assertTrue( user_can( $this->dono, $cap, $anexo ), 'dono: ' . $cap );
		}
		$this->assertTrue( user_can( $this->org, 'read_post', $anexo ), 'o autor lê o próprio envio' );
	}

	public function test_upload_de_evento_nao_restrito_segue_visivel_ao_curador(): void {
		[ , $anexo ] = $this->evento_restrito_com_foto( false );
		$this->assertTrue( user_can( $this->curador, 'read_post', $anexo ) );
		$this->assertTrue( user_can( $this->curador, 'edit_post', $anexo ) );
	}

	public function test_upload_sem_evento_so_o_autor_e_o_dono_leem(): void {
		$anexo = $this->processar( Fabrica::imagem( 'image/jpeg', 100, 100 ) );
		$this->assertTrue( user_can( $this->org, 'read_post', $anexo ) );
		$this->assertFalse( user_can( $this->curador, 'read_post', $anexo ) );
		$this->assertTrue( user_can( $this->dono, 'read_post', $anexo ) );
		$this->assertFalse( user_can( Fabrica::organizador(), 'read_post', $anexo ) );
	}

	public function test_foto_publicada_de_evento_restrito_continua_legivel_no_site(): void {
		[ $evento, $anexo ] = $this->evento_restrito_com_foto();
		\MaisBlog\Agenda\Guarda::publicando_validado( static fn() => wp_update_post( [ 'ID' => $evento, 'post_status' => 'publish' ] ) );
		Upload::publicar( $evento, [ $anexo ] );
		$this->assertSame( 'publish', get_post_status( $anexo ) );
		$this->assertTrue( user_can( self::factory()->user->create( [ 'role' => 'subscriber' ] ), 'read_post', $anexo ) );
	}

	private function rest_item( int $id ): array {
		$resp = rest_do_request( new \WP_REST_Request( 'GET', '/wp/v2/media/' . $id ) );
		return [ $resp->get_status(), $resp->get_data() ];
	}

	public function test_rest_item_de_restrito_responde_como_inexistente(): void {
		[ , $anexo ] = $this->evento_restrito_com_foto();
		wp_set_current_user( $this->curador );
		[ $st_inex, $d_inex ] = $this->rest_item( 99999999 );
		[ $st, $d ]           = $this->rest_item( $anexo );
		$this->assertSame( 404, $st_inex );
		$this->assertSame( $st_inex, $st );
		$this->assertSame( $d_inex['code'], $d['code'] );
		$this->assertSame( 'rest_post_invalid_id', $d['code'] );
		$this->assertSame( $d_inex['message'], $d['message'] );
		$this->assertArrayNotHasKey( 'source_url', $d );
		foreach ( [ 'PUT', 'DELETE' ] as $metodo ) {
			$resp = rest_do_request( new \WP_REST_Request( $metodo, '/wp/v2/media/' . $anexo ) );
			$this->assertSame( 404, $resp->get_status(), $metodo );
		}
		wp_set_current_user( $this->dono );
		[ $st ] = $this->rest_item( $anexo );
		$this->assertSame( 200, $st );
	}

	public function test_pagina_do_anexo_de_restrito_e_404_e_nao_redireciona_ao_arquivo(): void {
		[ , $anexo ] = $this->evento_restrito_com_foto();
		foreach ( [ '0', '1' ] as $paginas ) {
			update_option( 'wp_attachment_pages_enabled', $paginas );
			wp_set_current_user( $this->curador );
			$this->go_to( home_url( '/?attachment_id=' . $anexo ) );
			$this->assertTrue( is_404(), 'curador, paginas=' . $paginas );
			$destino = redirect_canonical( home_url( '/?attachment_id=' . $anexo ), false );
			$this->assertStringNotContainsString( basename( get_attached_file( $anexo ) ), (string) $destino );
			wp_set_current_user( $this->dono );
			$this->go_to( home_url( '/?attachment_id=' . $anexo ) );
			$this->assertFalse( is_404(), 'dono vê, paginas=' . $paginas );
		}
	}
}
