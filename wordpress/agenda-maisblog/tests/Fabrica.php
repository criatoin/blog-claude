<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Recorrencia;

/**
 * Fábrica de dados para testes.
 */
final class Fabrica {

	/**
	 * Cria um agenda_evento e devolve o ID.
	 *
	 * Args suportados: titulo (string), status (string, padrão publish),
	 * regra (array: grava _agenda_regra e sincroniza ocorrências),
	 * cidade (slug), categoria (slug), gratuito (bool), cancelado (bool; com regra
	 * também cancela a série, para linhas e meta concordarem), descricao
	 * (post_content), local (título de um agenda_local publicado, criado/reusado).
	 *
	 * @param array $args Argumentos.
	 */
	public static function evento( array $args = [] ): int {
		$id = wp_insert_post(
			[
				'post_type'   => 'agenda_evento',
				'post_status' => $args['status'] ?? 'publish',
				'post_title'  => $args['titulo'] ?? 'Evento de teste',
				'post_content' => $args['descricao'] ?? '',
			]
		);
		if ( ! empty( $args['cidade'] ) ) {
			wp_set_object_terms( $id, $args['cidade'], 'agenda_cidade' );
		}
		if ( ! empty( $args['categoria'] ) ) {
			wp_set_object_terms( $id, $args['categoria'], 'agenda_categoria' );
		}
		// Explícito (gratuito por padrão): a meta ausente conta como PAGO e os testes não dependem desse acidente.
		update_post_meta( $id, '_agenda_gratuito', (bool) ( $args['gratuito'] ?? true ) );
		if ( isset( $args['cancelado'] ) ) {
			update_post_meta( $id, '_agenda_cancelado', (bool) $args['cancelado'] );
		}
		if ( ! empty( $args['local'] ) ) {
			$existente = get_posts( [ 'post_type' => 'agenda_local', 'title' => $args['local'], 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids' ] );
			$local_id  = $existente ? (int) $existente[0] : wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'post_title' => $args['local'] ] );
			update_post_meta( $id, '_agenda_local_id', $local_id );
		}
		if ( ! empty( $args['regra'] ) ) {
			update_post_meta( $id, '_agenda_regra', $args['regra'] );
			Ocorrencias::sincronizar( $id, Recorrencia::gerar( $args['regra'], wp_timezone() ) );
			if ( ! empty( $args['cancelado'] ) ) {
				Ocorrencias::cancelar_serie( $id );
			}
		}
		return $id;
	}

	/**
	 * Cria um usuário só-organizador. Com $perfil=true já vem com o perfil completo (nome, WhatsApp, cidade,
	 * "você é", aceite do aviso); $meta sobrescreve/acrescenta user meta (valor null apaga a chave).
	 *
	 * @param array $meta   User meta extra.
	 * @param bool  $perfil Perfil completo?
	 */
	public static function organizador( array $meta = [], bool $perfil = true ): int {
		$sufixo = strtolower( wp_generate_password( 8, false, false ) );
		$id     = wp_insert_user(
			[
				'user_login' => 'orgteste' . $sufixo,
				'user_email' => 'orgteste' . $sufixo . '@example.org',
				'user_pass'  => wp_generate_password( 24 ),
				'role'       => 'agenda_organizador',
			]
		);
		if ( $perfil ) {
			$meta += [
				'first_name'            => 'Organizadora Teste',
				'agenda_whatsapp'       => '19999998888',
				'agenda_cidade'         => 'americana',
				'agenda_voce_e'         => 'produtor',
				'agenda_privacidade_em' => '2026-11-30 12:00:00',
			];
		}
		foreach ( $meta as $chave => $valor ) {
			if ( null === $valor ) {
				delete_user_meta( $id, $chave );
			} else {
				update_user_meta( $id, $chave, $valor );
			}
		}
		return (int) $id;
	}

	/** Grava post_password direto no banco (simula dado legado; o filtro do plugin impede pelo caminho normal). */
	public static function forcar_senha( int $id, string $senha ): void {
		global $wpdb;
		$wpdb->update( $wpdb->posts, [ 'post_password' => $senha ], [ 'ID' => $id ] );
		clean_post_cache( $id );
	}
	/**
	 * Imagem real gerada pelo GD (gradiente simples) e gravada num arquivo temporário; devolve o caminho.
	 *
	 * @param string $mime image/jpeg|image/png|image/webp|image/gif.
	 */
	public static function imagem( string $mime, int $w, int $h ): string {
		$im = imagecreatetruecolor( $w, $h );
		for ( $y = 0; $y < $h; $y += max( 1, intdiv( $h, 8 ) ) ) {
			imagefilledrectangle( $im, 0, $y, $w, $y + max( 1, intdiv( $h, 8 ) ), imagecolorallocate( $im, ( $y * 7 ) % 255, 120, 200 ) );
		}
		$ext     = [ 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif' ][ $mime ];
		$caminho = self::arquivo( '', $ext );
		switch ( $mime ) {
			case 'image/jpeg':
				imagejpeg( $im, $caminho, 80 );
				break;
			case 'image/png':
				imagepng( $im, $caminho );
				break;
			case 'image/webp':
				imagewebp( $im, $caminho, 80 );
				break;
			default:
				imagegif( $im, $caminho );
		}
		imagedestroy( $im );
		return $caminho;
	}

	/**
	 * Anexo de imagem 1200x675 (sem arquivo em disco), no formato dos uploads da comunidade quando $autor > 0:
	 * privado, autor e meta _agenda_upload. Com $post_id > 0 o anexo fica ligado ao post e vira a capa dele.
	 */
	public static function capa( int $post_id, int $autor = 0 ): int {
		$id = wp_insert_attachment(
			[
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Imagem enviada',
				'post_status'    => 'private',
				'post_author'    => $autor,
				'post_parent'    => $post_id,
			]
		);
		update_post_meta( $id, '_wp_attachment_metadata', [ 'width' => 1200, 'height' => 675, 'file' => 'agenda-teste.jpg' ] );
		if ( $autor > 0 ) {
			update_post_meta( $id, '_agenda_upload', $autor );
		}
		if ( $post_id > 0 ) {
			update_post_meta( $post_id, '_thumbnail_id', $id );
		}
		return (int) $id;
	}

	/** Grava $conteudo num arquivo temporário com a extensão dada e devolve o caminho. */
	public static function arquivo( string $conteudo, string $ext ): string {
		$caminho = sys_get_temp_dir() . '/agtest-' . wp_generate_password( 12, false ) . '.' . $ext;
		file_put_contents( $caminho, $conteudo );
		return $caminho;
	}
}
