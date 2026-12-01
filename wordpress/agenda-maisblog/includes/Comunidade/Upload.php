<?php
namespace MaisBlog\Agenda\Comunidade;

use MaisBlog\Agenda\Patrocinio;

defined( 'ABSPATH' ) || exit;

/**
 * Upload seguro de imagens enviadas por organizadores (a fronteira de arquivos da comunidade).
 *
 * Nada do que o usuário manda é confiável: nem o nome, nem a extensão, nem o MIME declarado. A imagem é
 * validada pelo conteúdo (finfo E cabeçalho concordam), tem as dimensões conferidas pelo cabeçalho antes
 * de qualquer decodificação, é REGRAVADA pelo editor GD (descarta bytes anexados, EXIF e comentários) e só
 * então vai para a pasta de uploads com nome aleatório e extensão derivada do tipo detectado. O arquivo
 * enviado nunca é executado nem incluído.
 *
 * Limitação conhecida: o original e os tamanhos gerados são arquivos estáticos em wp-content/uploads;
 * o servidor web os entrega por URL mesmo com o anexo `private` (o status só protege a página do anexo,
 * a REST e a Biblioteca). A defesa é o nome aleatório de 20 caracteres (não adivinhável); regra de servidor
 * opcional fica para o Plano 3 (precisa de aprovação do dono).
 */
final class Upload {

	public const META       = '_agenda_upload';
	public const TITULO     = 'Imagem enviada';
	public const MAX_BYTES  = 5 * MB_IN_BYTES;
	public const MAX_LADO   = 6000;
	public const MAX_PIXELS = 24000000;
	public const CAPA_MIN_W = 800;
	public const CAPA_MIN_H = 450;

	/** Tipos aceitos => extensão gravada. */
	private const TIPOS = [
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/webp' => 'webp',
	];

	public static function iniciar(): void {
		add_action( 'pre_get_posts', [ self::class, 'fora_da_biblioteca' ] );
		add_filter( 'ajax_query_attachments_args', [ self::class, 'fora_da_biblioteca_ajax' ] );
		add_filter( 'rest_attachment_query', [ self::class, 'fora_da_biblioteca_ajax' ] );
	}

	private static function erro( string $codigo, string $mensagem ): \WP_Error {
		return new \WP_Error( $codigo, $mensagem );
	}

	private static function erro_tipo(): \WP_Error {
		return self::erro( 'agenda_upload_tipo', 'Envie uma imagem JPG, PNG ou WebP.' );
	}

	private static function erro_generico(): \WP_Error {
		return self::erro( 'agenda_upload_erro', 'Não foi possível receber o arquivo. Tente de novo.' );
	}

	// --- Entrada da requisição --------------------------------------------

	/**
	 * Um item de $_FILES. O portão `is_uploaded_file()` só é contornável pelo filtro PHP
	 * `agenda_maisblog_e_upload` (usado pelos testes); nada vindo da requisição o altera.
	 *
	 * @param array  $arquivo Item de $_FILES.
	 * @param string $papel   capa|galeria.
	 * @return int|\WP_Error ID do anexo.
	 */
	public static function da_requisicao( array $arquivo, int $user_id, string $papel ) {
		$erro = $arquivo['error'] ?? null;
		$tmp  = $arquivo['tmp_name'] ?? null;
		if ( is_string( $erro ) && ctype_digit( $erro ) ) {
			$erro = (int) $erro;
		}
		if ( ! is_int( $erro ) ) {
			return self::erro_generico();
		}
		switch ( $erro ) {
			case UPLOAD_ERR_OK:
				break;
			case UPLOAD_ERR_INI_SIZE:
			case UPLOAD_ERR_FORM_SIZE:
				return self::erro( 'agenda_upload_tamanho', 'A imagem pode ter no máximo 5 MB.' );
			case UPLOAD_ERR_PARTIAL:
				return self::erro( 'agenda_upload_parcial', 'O envio foi interrompido. Tente de novo.' );
			case UPLOAD_ERR_NO_FILE:
				return self::erro( 'agenda_upload_vazio', 'Escolha uma imagem.' );
			default:
				return self::erro_generico();
		}
		if ( ! is_string( $tmp ) || '' === $tmp || false !== strpos( $tmp, "\0" ) ) {
			return self::erro_generico();
		}
		// Só aceita o que o próprio PHP recebeu por upload HTTP (nunca um caminho escolhido pelo usuário).
		if ( true !== apply_filters( 'agenda_maisblog_e_upload', is_uploaded_file( $tmp ), $tmp ) ) {
			return self::erro_generico();
		}
		$nome = isset( $arquivo['name'] ) && is_string( $arquivo['name'] ) ? $arquivo['name'] : '';
		return self::processar( $tmp, $nome, $user_id, $papel );
	}

	// --- Validação e regravação -------------------------------------------

	/**
	 * Valida, regrava e registra a imagem como anexo privado.
	 *
	 * @param string $caminho       Arquivo recebido (temporário).
	 * @param string $nome_original Nome enviado pelo usuário: NÃO é usado para nada (nome e extensão
	 *                              finais vêm do tipo detectado); só existe para a assinatura estável.
	 * @param string $papel         capa|galeria.
	 * @return int|\WP_Error ID do anexo.
	 */
	public static function processar( string $caminho, string $nome_original, int $user_id, string $papel ) {
		unset( $nome_original );
		if ( $user_id <= 0 || false !== strpos( $caminho, "\0" ) || false !== strpos( $caminho, '://' ) ) {
			return self::erro_tipo();
		}
		$real = realpath( $caminho ); // false para wrappers (phar://, data://) e para o que não existe
		if ( false === $real || ! is_file( $real ) || ! is_readable( $real ) ) {
			return self::erro_tipo();
		}
		$bytes = filesize( $real );
		if ( false === $bytes || $bytes <= 0 ) {
			return self::erro_tipo();
		}
		if ( $bytes > self::MAX_BYTES ) {
			return self::erro( 'agenda_upload_tamanho', 'A imagem pode ter no máximo 5 MB.' );
		}

		// Tipo: o conteúdo (finfo) e o cabeçalho da imagem precisam concordar e ser um tipo aceito.
		if ( ! class_exists( '\finfo' ) ) {
			return self::erro_tipo();
		}
		$finfo = new \finfo( FILEINFO_MIME_TYPE );
		$mime  = $finfo->file( $real );
		$info  = wp_getimagesize( $real ); // lê só o cabeçalho
		if ( ! is_string( $mime ) || ! isset( self::TIPOS[ $mime ] ) || ! is_array( $info ) || ( $info['mime'] ?? '' ) !== $mime ) {
			return self::erro_tipo();
		}
		$largura = (int) ( $info[0] ?? 0 );
		$altura  = (int) ( $info[1] ?? 0 );
		if ( $largura < 1 || $altura < 1 ) {
			return self::erro_tipo();
		}
		// Bomba de descompressão: dimensões declaradas no cabeçalho, ANTES de decodificar.
		if ( $largura > self::MAX_LADO || $altura > self::MAX_LADO || $largura * $altura > self::MAX_PIXELS ) {
			return self::erro( 'agenda_upload_grande', 'Imagem grande demais.' );
		}
		if ( 'capa' === $papel && ( $largura < self::CAPA_MIN_W || $altura < self::CAPA_MIN_H ) ) {
			return self::erro( 'agenda_upload_pequena', 'A capa precisa ter pelo menos 800 × 450 pixels.' );
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		wp_raise_memory_limit( 'image' );

		// Só o editor GD (Imagick lê formatos e metadados que não queremos tocar), e só durante esta chamada.
		$editores = apply_filters( 'agenda_maisblog_upload_editores', [ 'WP_Image_Editor_GD' ] );
		$apenas   = static function () use ( $editores ) {
			return $editores;
		};
		add_filter( 'wp_image_editors', $apenas, PHP_INT_MAX - 1 );
		try {
			return self::gravar( $real, $mime, $user_id );
		} finally {
			remove_filter( 'wp_image_editors', $apenas, PHP_INT_MAX - 1 );
		}
	}

	/** @return int|\WP_Error */
	private static function gravar( string $real, string $mime, int $user_id ) {
		$ext    = self::TIPOS[ $mime ];
		$editor = wp_get_image_editor( $real, [ 'mime_type' => $mime ] );
		if ( is_wp_error( $editor ) ) {
			return 'image_no_editor' === $editor->get_error_code()
				? self::erro( 'agenda_upload_editor', 'Este servidor não consegue processar imagens agora. Fale com a equipe.' )
				: self::erro_tipo();
		}
		$editor->maybe_exif_rotate(); // aplica a orientação antes de o EXIF ser descartado na regravação

		$nome  = 'agenda-' . wp_generate_password( 20, false ) . '.' . $ext;
		$temp  = trailingslashit( get_temp_dir() ) . 'agenda-' . wp_generate_password( 20, false ) . '.' . $ext;
		$salvo = $editor->save( $temp, $mime );
		if ( is_wp_error( $salvo ) || empty( $salvo['path'] ) || ! is_file( $salvo['path'] ) ) {
			if ( is_file( $temp ) ) {
				wp_delete_file( $temp );
			}
			return self::erro_tipo();
		}
		$temp = $salvo['path'];

		$arquivo = [
			'name'     => $nome,
			'tmp_name' => $temp,
			'error'    => 0,
			'size'     => filesize( $temp ),
		];
		$res     = wp_handle_sideload(
			$arquivo,
			[
				'test_form' => false,
				'mimes'     => [
					'jpg|jpeg' => 'image/jpeg',
					'png'      => 'image/png',
					'webp'     => 'image/webp',
				],
			]
		);
		if ( is_file( $temp ) ) {
			wp_delete_file( $temp );
		}
		if ( ! is_array( $res ) || ! empty( $res['error'] ) || empty( $res['file'] ) ) {
			return self::erro( 'agenda_upload_gravar', 'Não foi possível salvar a imagem. Tente de novo.' ); // sem detalhes do servidor
		}

		$id = wp_insert_attachment(
			[
				'post_mime_type' => $mime,
				'post_title'     => self::TITULO,
				'post_content'   => '',
				'post_status'    => 'private',
				'post_parent'    => 0,
				'post_author'    => $user_id,
				'guid'           => $res['url'],
			],
			$res['file'],
			0,
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			wp_delete_file( $res['file'] );
			return self::erro( 'agenda_upload_gravar', 'Não foi possível salvar a imagem. Tente de novo.' );
		}
		update_post_meta( $id, self::META, $user_id );
		$meta = wp_generate_attachment_metadata( $id, $res['file'] );
		if ( is_array( $meta ) && $meta ) {
			wp_update_attachment_metadata( $id, $meta );
		}
		return (int) $id;
	}

	// --- Ciclo de vida -----------------------------------------------------

	/** O anexo existe, é upload da comunidade e foi enviado por este usuário? */
	public static function pertence( int $anexo_id, int $user_id ): bool {
		if ( $anexo_id <= 0 || $user_id <= 0 || 'attachment' !== get_post_type( $anexo_id ) ) {
			return false;
		}
		$dono = get_post_meta( $anexo_id, self::META, true );
		return '' !== $dono && (int) $dono === $user_id && (int) get_post_field( 'post_author', $anexo_id ) === $user_id;
	}

	/** Só uploads da comunidade entram: um ID qualquer nunca altera ou apaga anexo alheio. */
	private static function so_uploads( array $ids ): array {
		$ids = array_unique( array_filter( array_map( 'intval', $ids ), static fn( $i ) => $i > 0 ) );
		return array_values(
			array_filter(
				$ids,
				static fn( $i ) => 'attachment' === get_post_type( $i ) && '' !== (string) get_post_meta( $i, self::META, true )
			)
		);
	}

	private static function e_evento( int $evento_id ): bool {
		return $evento_id > 0 && 'agenda_evento' === get_post_type( $evento_id );
	}

	/** Liga os anexos ao evento (continuam privados até a aprovação). */
	public static function vincular( int $evento_id, array $ids ): void {
		if ( ! self::e_evento( $evento_id ) ) {
			return;
		}
		foreach ( self::so_uploads( $ids ) as $id ) {
			wp_update_post( [ 'ID' => $id, 'post_parent' => $evento_id ] );
		}
	}

	/** Aprovação: os anexos seguem a visibilidade do evento (`inherit`). */
	public static function publicar( int $evento_id, array $ids ): void {
		if ( ! self::e_evento( $evento_id ) ) {
			return;
		}
		foreach ( self::so_uploads( $ids ) as $id ) {
			wp_update_post( [ 'ID' => $id, 'post_parent' => $evento_id, 'post_status' => 'inherit' ] );
		}
	}

	/** Apaga em definitivo (arquivo e tamanhos). Anexos são livres da regra "curador não exclui agenda". */
	public static function descartar( array $ids ): void {
		foreach ( self::so_uploads( $ids ) as $id ) {
			wp_delete_attachment( $id, true );
		}
	}

	// --- Fora da Biblioteca de Mídia (C2) ---------------------------------

	private static function pede_anexos( $tipo ): bool {
		return 'attachment' === $tipo || ( is_array( $tipo ) && in_array( 'attachment', $tipo, true ) );
	}

	/** Acrescenta `_agenda_upload NOT EXISTS` sem desfazer um `meta_query` do chamador (mesmo com OR). */
	private static function sem_uploads( $meta_query ): array {
		$clausula = [ 'key' => self::META, 'compare' => 'NOT EXISTS' ];
		return is_array( $meta_query ) && $meta_query ? [ 'relation' => 'AND', $meta_query, $clausula ] : [ $clausula ];
	}

	/** pre_get_posts: no painel e no ajax, consultas de anexos escondem os uploads da comunidade de quem não é o dono. */
	public static function fora_da_biblioteca( \WP_Query $q ): void {
		if ( ! ( is_admin() || wp_doing_ajax() ) || ! self::pede_anexos( $q->get( 'post_type' ) ) ) {
			return;
		}
		if ( ! $q->is_main_query() && true === $q->get( 'agenda_incluir_uploads' ) ) {
			return; // consulta interna do plugin
		}
		if ( Patrocinio::e_dono( get_current_user_id() ) ) {
			return;
		}
		$q->set( 'meta_query', self::sem_uploads( $q->get( 'meta_query' ) ) );
	}

	/** ajax_query_attachments_args (modal de mídia) e rest_attachment_query (REST /wp/v2/media). */
	public static function fora_da_biblioteca_ajax( $args ) {
		if ( ! is_array( $args ) || Patrocinio::e_dono( get_current_user_id() ) ) {
			return $args;
		}
		$args['meta_query'] = self::sem_uploads( $args['meta_query'] ?? [] );
		return $args;
	}
}
