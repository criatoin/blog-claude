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
	/** Menor lado aceito na capa: abaixo disso nem o enquadramento salva (ícone, miniatura). */
	public const CAPA_MIN_LADO = 200;
	/** Capa final: 16:9, largura entre CAPA_W_MIN e CAPA_W_MAX. */
	public const CAPA_W_MIN = 1200;
	public const CAPA_W_MAX = 1920;
	public const ERRO_PEQUENA = 'A imagem é pequena demais: use uma com pelo menos 200 pixels de cada lado.';
	/** Maior lado gravado (igual ao big_image_size_threshold do núcleo): limita a memória dos tamanhos gerados. */
	public const MAX_SALVA  = 2560;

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
		add_filter( 'map_meta_cap', [ self::class, 'proteger_anexo' ], 10, 4 );
		add_filter( 'rest_pre_dispatch', [ self::class, 'rest_como_inexistente' ], 10, 3 );
		add_action( 'wp_ajax_set-post-thumbnail', [ self::class, 'guardar_destaque_ajax' ], 0 );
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
		if ( 'capa' === $papel && min( $largura, $altura ) < self::CAPA_MIN_LADO ) {
			return self::erro( 'agenda_upload_pequena', self::ERRO_PEQUENA );
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		wp_raise_memory_limit( 'image' );

		// Só o editor GD (Imagick lê formatos e metadados que não queremos tocar), e só durante esta chamada.
		$editores = apply_filters( 'agenda_maisblog_upload_editores', [ 'WP_Image_Editor_GD' ] );
		$apenas   = static function () use ( $editores ) {
			return $editores;
		};
		// Nenhum mapeamento de formato de saída (ex.: jpeg => webp): o tipo gravado é o detectado.
		$sem_mapa = static function () {
			return [];
		};
		add_filter( 'wp_image_editors', $apenas, PHP_INT_MAX - 1 );
		add_filter( 'image_editor_output_format', $sem_mapa, PHP_INT_MAX - 1 );
		try {
			return self::gravar( $real, $mime, $user_id, 'capa' === $papel );
		} finally {
			remove_filter( 'wp_image_editors', $apenas, PHP_INT_MAX - 1 );
			remove_filter( 'image_editor_output_format', $sem_mapa, PHP_INT_MAX - 1 );
		}
	}

	/**
	 * Memória: o que pesa (decodificar, reduzir, regravar) acontece ANTES de existir o anexo; o editor é
	 * liberado antes da geração dos tamanhos, que decodifica a imagem já reduzida (<= 2560 px).
	 *
	 * @return int|\WP_Error
	 */
	private static function gravar( string $real, string $mime, int $user_id, bool $capa = false ) {
		$editor = wp_get_image_editor( $real, [ 'mime_type' => $mime ] );
		if ( is_wp_error( $editor ) ) {
			return 'image_no_editor' === $editor->get_error_code()
				? self::erro( 'agenda_upload_editor', 'Este servidor não consegue processar imagens agora. Fale com a equipe.' )
				: self::erro_tipo();
		}
		$editor->maybe_exif_rotate(); // aplica a orientação antes de o EXIF ser descartado na regravação
		$tam = $editor->get_size();
		// A rotação EXIF troca largura e altura: o mínimo da capa vale para a imagem JÁ girada (a que será exibida).
		if ( $capa && is_array( $tam ) && min( (int) $tam['width'], (int) $tam['height'] ) < self::CAPA_MIN_LADO ) {
			return self::erro( 'agenda_upload_pequena', self::ERRO_PEQUENA );
		}
		if ( is_array( $tam ) && max( (int) $tam['width'], (int) $tam['height'] ) > self::MAX_SALVA ) {
			if ( is_wp_error( $editor->resize( self::MAX_SALVA, self::MAX_SALVA, false ) ) ) {
				return self::erro_tipo();
			}
		}

		$temp  = trailingslashit( get_temp_dir() ) . 'agenda-' . wp_generate_password( 20, false ) . '.' . self::TIPOS[ $mime ];
		$salvo = null;
		try {
			$salvo = $editor->save( $temp, $mime );
			unset( $editor ); // libera a imagem decodificada antes de gerar os tamanhos
			gc_collect_cycles();
			// Tipo e extensão vêm do que foi realmente gravado.
			if ( is_wp_error( $salvo ) || empty( $salvo['path'] ) || ! is_file( $salvo['path'] ) || ! isset( self::TIPOS[ $salvo['mime-type'] ?? '' ] ) ) {
				return self::erro_tipo();
			}
			if ( $capa && ! self::enquadrar_capa( $salvo['path'], $salvo['mime-type'] ) ) {
				return self::erro_tipo();
			}
			$tipo    = $salvo['mime-type'];
			$arquivo = [
				'name'     => 'agenda-' . wp_generate_password( 20, false ) . '.' . self::TIPOS[ $tipo ],
				'tmp_name' => $salvo['path'],
				'error'    => 0,
				'size'     => filesize( $salvo['path'] ),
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
		} finally {
			foreach ( [ $temp, is_array( $salvo ) ? ( $salvo['path'] ?? '' ) : '' ] as $f ) {
				if ( is_string( $f ) && '' !== $f && is_file( $f ) ) {
					wp_delete_file( $f );
				}
			}
		}
		if ( ! is_array( $res ) || ! empty( $res['error'] ) || empty( $res['file'] ) ) {
			return self::erro( 'agenda_upload_gravar', 'Não foi possível salvar a imagem. Tente de novo.' ); // sem detalhes do servidor
		}

		$id = wp_insert_attachment(
			[
				'post_mime_type' => $tipo,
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
			self::apagar_arquivos( $res['file'] );
			return self::erro( 'agenda_upload_gravar', 'Não foi possível salvar a imagem. Tente de novo.' );
		}
		// Tudo ou nada: se algo falhar daqui em diante, nem o anexo nem os arquivos ficam.
		try {
			update_post_meta( $id, self::META, $user_id );
			$meta = wp_generate_attachment_metadata( $id, $res['file'] );
			if ( is_array( $meta ) && $meta ) {
				wp_update_attachment_metadata( $id, $meta );
			}
		} catch ( \Throwable $e ) {
			wp_delete_attachment( (int) $id, true );
			self::apagar_arquivos( $res['file'] );
			return self::erro( 'agenda_upload_gravar', 'Não foi possível salvar a imagem. Tente de novo.' );
		}
		return (int) $id;
	}

	/**
	 * Capa fora do formato (cartaz em pé, quadrada, pequena): vira 16:9 sem cortar nada. A imagem inteira fica
	 * no centro e as sobras são preenchidas com ela mesma ampliada, desfocada e escurecida. Capa já 16:9 e com
	 * pelo menos CAPA_W_MIN de largura fica como está. Trabalha sobre o arquivo JÁ regravado (sem EXIF, <= 2560 px).
	 */
	private static function enquadrar_capa( string $arquivo, string $mime ): bool {
		$info = wp_getimagesize( $arquivo );
		$w    = (int) ( $info[0] ?? 0 );
		$h    = (int) ( $info[1] ?? 0 );
		if ( $w < 1 || $h < 1 ) {
			return false;
		}
		if ( $w >= self::CAPA_W_MIN && abs( $w / $h - 16 / 9 ) <= 0.02 ) {
			return true;
		}
		$abrir = [ 'image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp' ][ $mime ] ?? null;
		if ( null === $abrir || ! function_exists( $abrir ) ) {
			return false;
		}
		$orig = @$abrir( $arquivo ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- arquivo já validado; falha vira erro genérico
		if ( ! $orig ) {
			return false;
		}
		$cw   = (int) min( self::CAPA_W_MAX, max( self::CAPA_W_MIN, $w, (int) ceil( $h * 16 / 9 ) ) );
		$ch   = (int) round( $cw * 9 / 16 );
		$tela = imagecreatetruecolor( $cw, $ch );

		// Fundo: a própria imagem cobrindo a tela, reduzida a ~1/24 e ampliada de volta (desfoque barato), escurecida.
		$cobre = max( $cw / $w, $ch / $h );
		$sw    = $cw / $cobre;
		$sh    = $ch / $cobre;
		$pw    = max( 1, (int) round( $cw / 24 ) );
		$ph    = max( 1, (int) round( $ch / 24 ) );
		$peq   = imagecreatetruecolor( $pw, $ph );
		imagecopyresampled( $peq, $orig, 0, 0, (int) round( ( $w - $sw ) / 2 ), (int) round( ( $h - $sh ) / 2 ), $pw, $ph, max( 1, (int) round( $sw ) ), max( 1, (int) round( $sh ) ) );
		imagefilter( $peq, IMG_FILTER_GAUSSIAN_BLUR );
		imagecopyresampled( $tela, $peq, 0, 0, 0, 0, $cw, $ch, $pw, $ph );
		imagedestroy( $peq );
		imagealphablending( $tela, true );
		imagefilledrectangle( $tela, 0, 0, $cw, $ch, imagecolorallocatealpha( $tela, 0, 0, 0, 80 ) );

		// Frente: a imagem inteira, sem cortes, ampliada no máximo 2x (mais que isso só borra).
		$cabe = min( $cw / $w, $ch / $h, 2.0 );
		$fw   = max( 1, (int) round( $w * $cabe ) );
		$fh   = max( 1, (int) round( $h * $cabe ) );
		imagecopyresampled( $tela, $orig, (int) ( ( $cw - $fw ) / 2 ), (int) ( ( $ch - $fh ) / 2 ), 0, 0, $fw, $fh, $w, $h );
		imagedestroy( $orig );

		switch ( $mime ) {
			case 'image/png':
				$ok = imagepng( $tela, $arquivo, 6 );
				break;
			case 'image/webp':
				$ok = imagewebp( $tela, $arquivo, 85 );
				break;
			default:
				$ok = imagejpeg( $tela, $arquivo, 85 );
		}
		imagedestroy( $tela );
		clearstatcache( true, $arquivo );
		return (bool) $ok;
	}

	/** Apaga o arquivo e os tamanhos gerados (agenda-xxxx-NxM.ext, agenda-xxxx-scaled.ext): o nome é aleatório e único. */
	private static function apagar_arquivos( string $arquivo ): void {
		$info = pathinfo( $arquivo );
		foreach ( array_merge( [ $arquivo ], (array) glob( $info['dirname'] . '/' . $info['filename'] . '-*.' . $info['extension'] ) ) as $f ) {
			if ( is_string( $f ) && is_file( $f ) ) {
				wp_delete_file( $f );
			}
		}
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

	/**
	 * Upload da comunidade que NÃO pertence a este envio: já está ligado a outro post, ou está solto mas foi
	 * enviado por alguém que não é o autor do evento. Anexo que não é upload da comunidade nunca conta.
	 *
	 * @return int[] IDs estranhos entre os informados.
	 */
	public static function estranhos( int $evento_id, array $ids ): array {
		$autor = (int) get_post_field( 'post_author', $evento_id );
		return array_values(
			array_filter(
				self::so_uploads( $ids ),
				static function ( $id ) use ( $evento_id, $autor ) {
					$pai = (int) get_post_field( 'post_parent', $id );
					return ! ( $pai === $evento_id || ( 0 === $pai && $autor > 0 && (int) get_post_field( 'post_author', $id ) === $autor ) );
				}
			)
		);
	}

	/** Aprovação: os anexos DESTE envio seguem a visibilidade do evento (`inherit`); anexo de outro envio nunca é tocado. */
	public static function publicar( int $evento_id, array $ids ): void {
		if ( ! self::e_evento( $evento_id ) ) {
			return;
		}
		foreach ( array_diff( self::so_uploads( $ids ), self::estranhos( $evento_id, $ids ) ) as $id ) {
			wp_update_post( [ 'ID' => $id, 'post_parent' => $evento_id, 'post_status' => 'inherit' ] );
		}
	}

	/**
	 * O anexo é destaque (`_thumbnail_id`) ou item de galeria (`_agenda_galeria`) de algum post que não seja $exceto?
	 * Protege o reaproveitamento (ex.: o dono usou a imagem num artigo) contra apagamentos automáticos.
	 */
	public static function em_uso( int $id, int $exceto = 0 ): bool {
		global $wpdb;
		$usada = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE post_id <> %d AND ( ( meta_key = '_thumbnail_id' AND meta_value = %s ) OR ( meta_key = '_agenda_galeria' AND meta_value LIKE %s ) ) LIMIT 1",
				$exceto,
				(string) $id,
				'%' . $wpdb->esc_like( 'i:' . $id . ';' ) . '%'
			)
		);
		return null !== $usada;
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

	// --- Uploads de evento restrito (patrocínio) -----------------------------

	/**
	 * O usuário NÃO pode ver/editar este upload? Vale só para anexos da comunidade e para quem não é o dono
	 * do patrocínio nem o autor do envio: upload sem evento ou ligado a evento restrito fica só com o dono e o autor.
	 */
	public static function negado( int $anexo_id, int $user_id ): bool {
		if ( $anexo_id <= 0 || 'attachment' !== get_post_type( $anexo_id ) || '' === (string) get_post_meta( $anexo_id, self::META, true ) ) {
			return false;
		}
		if ( Patrocinio::e_dono( $user_id ) || ( $user_id > 0 && (int) get_post_field( 'post_author', $anexo_id ) === $user_id ) ) {
			return false;
		}
		$pai = (int) get_post_field( 'post_parent', $anexo_id );
		return ! self::e_evento( $pai ) || Patrocinio::restrito( $pai );
	}

	/**
	 * `set-post-thumbnail` (admin-ajax) devolve o HTML da miniatura do anexo escolhido: recusa, como o núcleo recusa
	 * sem permissão (-1), upload da comunidade que não é deste evento e evento que o usuário não pode ver.
	 */
	public static function guardar_destaque_ajax(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- só recusa; quem aceita (núcleo) confere o nonce.
		$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
		$anexo   = isset( $_POST['thumbnail_id'] ) ? (int) $_POST['thumbnail_id'] : 0;
		// phpcs:enable
		if ( $post_id <= 0 ) {
			return;
		}
		if ( self::e_evento( $post_id ) && ! Patrocinio::pode_ver( get_current_user_id(), $post_id ) ) {
			wp_die( -1 );
		}
		if ( $anexo > 0 && self::estranhos( $post_id, [ $anexo ] ) ) {
			wp_die( -1 );
		}
	}

	/** map_meta_cap: leitura, edição e exclusão do anexo seguem a regra de negado(); foto já publicada segue pública. */
	public static function proteger_anexo( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, [ 'read_post', 'edit_post', 'delete_post' ], true ) || empty( $args[0] ) ) {
			return $caps;
		}
		$id = is_object( $args[0] ) ? (int) ( $args[0]->ID ?? 0 ) : (int) $args[0];
		if ( ! self::negado( $id, (int) $user_id ) ) {
			return $caps;
		}
		if ( 'read_post' === $cap && 'publish' === get_post_status( $id ) ) {
			return $caps;
		}
		return [ 'do_not_allow' ];
	}

	/** REST: item de upload negado responde exatamente como um ID inexistente (sem enumerar eventos restritos). */
	public static function rest_como_inexistente( $resultado, $servidor, $request ) {
		if ( null !== $resultado || ! $request instanceof \WP_REST_Request || ! preg_match( '#^/wp/v2/media/(\d+)(/|$)#', $request->get_route(), $m ) ) {
			return $resultado;
		}
		if ( ! self::negado( (int) $m[1], get_current_user_id() ) || 'publish' === get_post_status( (int) $m[1] ) ) {
			return $resultado;
		}
		return new \WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.' ), [ 'status' => 404 ] );
	}
}
