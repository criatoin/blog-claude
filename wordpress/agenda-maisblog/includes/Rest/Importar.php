<?php
namespace MaisBlog\Agenda\Rest;

use MaisBlog\Agenda\Admin\EventoMetabox;

defined( 'ABSPATH' ) || exit;

/**
 * Rotas REST para importar eventos de releases (pipeline externo + botões do Telegram).
 * Tudo exige o papel de curador (agenda_curar); o evento nasce rascunho, validado pelo mesmo caminho do painel.
 */
final class Importar {

	public const NS = 'agenda/v1';

	public static function iniciar(): void {
		add_action( 'rest_api_init', [ self::class, 'rotas' ] );
	}

	public static function pode(): bool {
		return current_user_can( 'agenda_curar' );
	}

	public static function rotas(): void {
		$base = [ 'methods' => 'POST', 'permission_callback' => [ self::class, 'pode' ] ];
		register_rest_route( self::NS, '/importar', $base + [ 'callback' => [ self::class, 'importar' ] ] );
		register_rest_route( self::NS, '/importar/(?P<id>\d+)/publicar', $base + [ 'callback' => [ self::class, 'publicar' ] ] );
		register_rest_route( self::NS, '/importar/(?P<id>\d+)/descartar', $base + [ 'callback' => [ self::class, 'descartar' ] ] );
	}

	/** Nome comparável: sem acento, minúsculas, sem aspas/pontuação, espaços colapsados. */
	public static function normalizar_nome( string $nome ): string {
		$nome = mb_strtolower( remove_accents( $nome ) );
		$nome = (string) preg_replace( '/[^\p{L}\p{N}\s]+/u', ' ', $nome );
		return trim( (string) preg_replace( '/\s+/u', ' ', $nome ) );
	}

	private static function erro( string $codigo, string $msg, int $status ): \WP_Error {
		return new \WP_Error( $codigo, $msg, [ 'status' => $status ] );
	}

	private static function evento_da_chave( string $chave ): int {
		$ids = get_posts(
			[
				'post_type'     => 'agenda_evento',
				'post_status'   => array_values( array_diff( get_post_stati(), [ 'auto-draft' ] ) ),
				'meta_key'      => '_agenda_release_chave', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'    => $chave, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'fields'        => 'ids',
				'numberposts'   => 1,
				'no_found_rows' => true,
				'agenda_incluir_restritos' => true,
			]
		);
		return $ids ? (int) $ids[0] : 0;
	}

	private static function resposta( int $id, bool $novo, int $local_id, bool $local_novo ): \WP_REST_Response {
		return new \WP_REST_Response(
			[
				'id'          => $id,
				'novo'        => $novo,
				'status'      => (string) get_post_status( $id ),
				'local_id'    => $local_id,
				'local_novo'  => $local_novo,
				'edit_url'    => (string) get_edit_post_link( $id, 'raw' ),
				'preview_url' => (string) get_preview_post_link( $id ),
			],
			$novo ? 201 : 200
		);
	}

	/** Local publicado da cidade cujo nome normalizado é igual ao pedido; 0 se não houver. */
	private static function casar_local( string $nome, string $cidade ): int {
		$alvo = self::normalizar_nome( $nome );
		if ( '' === $alvo ) {
			return 0;
		}
		$ids = get_posts(
			[
				'post_type'     => 'agenda_local',
				'post_status'   => 'publish',
				'fields'        => 'ids',
				'posts_per_page' => -1,
				'no_found_rows' => true,
				'tax_query'     => [ [ 'taxonomy' => 'agenda_cidade', 'field' => 'slug', 'terms' => [ $cidade ] ] ], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			]
		);
		foreach ( $ids as $id ) {
			if ( self::normalizar_nome( (string) get_the_title( (int) $id ) ) === $alvo && ! (int) get_post_meta( (int) $id, '_agenda_mesclado_em', true ) ) {
				return (int) $id;
			}
		}
		return 0;
	}

	private static function criar_local( array $local, string $cidade ): int {
		$id = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'draft', 'post_title' => sanitize_text_field( (string) $local['nome'] ) ], true );
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}
		foreach ( [ 'rua' => '_agenda_rua', 'numero' => '_agenda_numero', 'bairro' => '_agenda_bairro' ] as $campo => $meta ) {
			update_post_meta( $id, $meta, sanitize_text_field( (string) ( $local[ $campo ] ?? '' ) ) );
		}
		wp_set_object_terms( $id, [ $cidade ], 'agenda_cidade' );
		wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		if ( 'publish' !== get_post_status( $id ) ) {
			self::limpar( 0, (int) $id );
			return 0;
		}
		return (int) $id;
	}

	/** Apaga de vez o que esta importação criou (a guarda de exclusão libera só durante a limpeza). */
	private static function limpar( int $evento_id, int $local_novo_id ): void {
		add_filter( 'agenda_maisblog_permitir_exclusao', '__return_true' );
		try {
			if ( $evento_id ) {
				wp_delete_post( $evento_id, true );
			}
			if ( $local_novo_id ) {
				wp_delete_post( $local_novo_id, true );
			}
		} finally {
			remove_filter( 'agenda_maisblog_permitir_exclusao', '__return_true' );
		}
	}

	public static function importar( \WP_REST_Request $req ) {
		$p      = (array) $req->get_json_params();
		$chave  = isset( $p['chave'] ) && is_scalar( $p['chave'] ) ? trim( (string) $p['chave'] ) : '';
		$titulo = isset( $p['titulo'] ) && is_scalar( $p['titulo'] ) ? sanitize_text_field( (string) $p['titulo'] ) : '';
		if ( '' === $chave || '' === $titulo ) {
			return self::erro( 'agenda_dados_incompletos', __( 'Informe o título e a chave do release.', 'agenda-maisblog' ), 422 );
		}

		$existente = self::evento_da_chave( $chave );
		if ( $existente ) {
			return self::resposta( $existente, false, (int) get_post_meta( $existente, '_agenda_local_id', true ), false );
		}

		$cidade = isset( $p['cidade'] ) && is_string( $p['cidade'] ) ? sanitize_title( $p['cidade'] ) : '';
		if ( '' === $cidade || ! get_term_by( 'slug', $cidade, 'agenda_cidade' ) ) {
			return self::erro( 'agenda_sem_cidade', __( 'Escolha exatamente uma cidade.', 'agenda-maisblog' ), 422 );
		}
		$local = is_array( $p['local'] ?? null ) ? $p['local'] : [];
		if ( '' === trim( (string) ( $local['nome'] ?? '' ) ) ) {
			return self::erro( 'agenda_sem_local', __( 'Informe o nome do local.', 'agenda-maisblog' ), 422 );
		}

		$local_id   = self::casar_local( (string) $local['nome'], $cidade );
		$local_novo = 0;
		if ( ! $local_id ) {
			$local_novo = self::criar_local( $local, $cidade );
			if ( ! $local_novo ) {
				return self::erro( 'agenda_local_nao_criado', __( 'Não foi possível criar o local.', 'agenda-maisblog' ), 422 );
			}
			$local_id = $local_novo;
		}

		$evento_id = wp_insert_post(
			[
				'post_type'    => 'agenda_evento',
				'post_status'  => 'draft',
				'post_title'   => $titulo,
				'post_content' => wp_strip_all_tags( (string) ( $p['descricao'] ?? '' ) ),
			],
			true
		);
		if ( is_wp_error( $evento_id ) || ! $evento_id ) {
			self::limpar( 0, $local_novo );
			return self::erro( 'agenda_evento_nao_criado', __( 'Não foi possível criar o evento.', 'agenda-maisblog' ), 422 );
		}
		$evento_id = (int) $evento_id;
		if ( $local_novo ) {
			update_post_meta( $local_novo, '_agenda_criado_por_release', $evento_id );
		}
		update_post_meta( $evento_id, '_agenda_release_chave', $chave );
		update_post_meta( $evento_id, '_agenda_fonte', 'release' );
		update_post_meta( $evento_id, '_agenda_fonte_texto', sanitize_text_field( (string) ( $p['fonte'] ?? '' ) ) );
		$capa = absint( $p['capa_id'] ?? 0 );
		if ( $capa && str_starts_with( (string) get_post_mime_type( $capa ), 'image/' ) ) {
			update_post_meta( $evento_id, '_thumbnail_id', $capa ); // a validação do salvar() confere a imagem
		}

		$regra = is_array( $p['regra'] ?? null ) ? $p['regra'] : [];
		$regra += [ 'hora_fim' => '' ];
		$r     = EventoMetabox::salvar(
			$evento_id,
			[
				'cidade'    => $cidade,
				'categoria' => isset( $p['categoria'] ) && is_string( $p['categoria'] ) ? $p['categoria'] : '',
				'local_id'  => $local_id,
				'gratuito'  => '1',
				'regra'     => $regra,
			],
			get_current_user_id()
		);
		if ( is_wp_error( $r ) ) {
			self::limpar( $evento_id, $local_novo );
			return self::erro( $r->get_error_code(), $r->get_error_message(), 422 );
		}
		return self::resposta( $evento_id, true, $local_id, (bool) $local_novo );
	}

	/** Evento de release existente ou erro 404. */
	private static function evento_de_release( \WP_REST_Request $req ) {
		$id = (int) $req['id'];
		if ( 'agenda_evento' !== get_post_type( $id ) || '' === (string) get_post_meta( $id, '_agenda_release_chave', true ) ) {
			return self::erro( 'agenda_nao_e_de_release', __( 'Este evento não veio de um release.', 'agenda-maisblog' ), 404 );
		}
		return $id;
	}

	public static function publicar( \WP_REST_Request $req ) {
		$id = self::evento_de_release( $req );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( 'trash' === get_post_status( $id ) ) {
			return self::erro( 'agenda_descartado', __( 'Este evento já foi descartado.', 'agenda-maisblog' ), 409 );
		}
		if ( 'publish' !== get_post_status( $id ) ) {
			wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] );
		}
		if ( 'publish' !== get_post_status( $id ) ) {
			return self::erro( 'agenda_nao_publicou', __( 'O evento não pôde ser publicado. Abra-o no painel e confira os campos.', 'agenda-maisblog' ), 422 );
		}
		return new \WP_REST_Response( [ 'id' => $id, 'status' => 'publish', 'url' => (string) get_permalink( $id ) ], 200 );
	}

	public static function descartar( \WP_REST_Request $req ) {
		$id = self::evento_de_release( $req );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( 'trash' === get_post_status( $id ) ) {
			return new \WP_REST_Response( [ 'id' => $id, 'status' => 'trash' ], 200 );
		}
		$local_id = (int) get_post_meta( $id, '_agenda_local_id', true );
		wp_trash_post( $id );
		if ( $local_id && 'agenda_local' === get_post_type( $local_id ) && (int) get_post_meta( $local_id, '_agenda_criado_por_release', true ) === $id && ! self::local_em_uso( $local_id ) ) {
			wp_trash_post( $local_id );
		}
		return new \WP_REST_Response( [ 'id' => $id, 'status' => get_post_status( $id ) ], 200 );
	}

	private static function local_em_uso( int $local_id ): bool {
		$usos = get_posts(
			[
				'post_type'     => 'agenda_evento',
				'post_status'   => array_values( array_diff( get_post_stati(), [ 'trash', 'auto-draft' ] ) ),
				'fields'        => 'ids',
				'numberposts'   => 1,
				'no_found_rows' => true,
				'agenda_incluir_restritos' => true,
				'meta_query'    => [ [ 'key' => '_agenda_local_id', 'value' => $local_id, 'type' => 'NUMERIC' ] ], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			]
		);
		return (bool) $usos;
	}
}
