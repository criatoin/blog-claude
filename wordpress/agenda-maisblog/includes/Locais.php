<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

/**
 * Locais: busca por nome (sem acento) e mesclagem de duplicados.
 */
final class Locais {

	/** Palavras máximas consideradas na busca. */
	private const MAX_PALAVRAS = 5;

	/** Caracteres máximos do termo de busca (o resto é descartado). */
	private const MAX_TERMO = 60;

	/** Palavras com menos caracteres que isto são ignoradas. */
	private const MIN_PALAVRA = 2;

	/** Status em que um post pode existir (tudo, exceto lixeira e auto-draft). */
	private static function status_vivos(): array {
		return array_values( array_diff( get_post_stati(), [ 'trash', 'auto-draft' ] ) );
	}

	private static function e_local( int $id ): ?\WP_Post {
		$post = $id > 0 ? get_post( $id ) : null;
		return ( $post && 'agenda_local' === $post->post_type ) ? $post : null;
	}

	private static function mesclado_em( int $id ): int {
		return (int) get_post_meta( $id, '_agenda_mesclado_em', true );
	}

	/**
	 * Mescla o local $de em $para: move os eventos, desativa $de e registra.
	 * Valida tudo antes de alterar qualquer coisa.
	 *
	 * @return true|\WP_Error
	 */
	public static function mesclar( int $de, int $para, int $ator ) {
		if ( $de === $para ) {
			return new \WP_Error( 'agenda_mesclar_mesmo_local', __( 'Escolha um local diferente para mesclar.', 'agenda-maisblog' ) );
		}
		$origem  = self::e_local( $de );
		$destino = self::e_local( $para );
		if ( ! $origem || ! $destino || 'trash' === $origem->post_status || 'trash' === $destino->post_status ) {
			return new \WP_Error( 'agenda_mesclar_invalido', __( 'Os dois itens precisam ser locais existentes e fora da lixeira.', 'agenda-maisblog' ) );
		}
		if ( self::mesclado_em( $de ) ) {
			return new \WP_Error( 'agenda_mesclar_origem_mesclada', __( 'Este local já foi mesclado em outro.', 'agenda-maisblog' ) );
		}
		if ( self::mesclado_em( $para ) ) {
			return new \WP_Error( 'agenda_mesclar_destino_mesclado', __( 'O local de destino já foi mesclado em outro. Escolha o destino atual.', 'agenda-maisblog' ) );
		}

		$eventos = get_posts(
			[
				'post_type'      => 'agenda_evento',
				'post_status'    => self::status_vivos(),
				'fields'         => 'ids',
				'nopaging'       => true,
				'no_found_rows'  => true,
				'agenda_incluir_restritos' => true, // a mesclagem move TODOS os eventos, restritos inclusive
				'meta_query'     => [ [ 'key' => '_agenda_local_id', 'value' => $de, 'type' => 'NUMERIC' ] ], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			]
		);
		foreach ( $eventos as $evento_id ) {
			update_post_meta( (int) $evento_id, '_agenda_local_id', $para );
		}

		// Nunca deixa cadeia: quem já apontava para $de passa a apontar para $para.
		$apontando = get_posts(
			[
				'post_type'     => 'agenda_local',
				'post_status'   => self::status_vivos(),
				'fields'        => 'ids',
				'nopaging'      => true,
				'no_found_rows' => true,
				'meta_query'    => [ [ 'key' => '_agenda_mesclado_em', 'value' => $de, 'type' => 'NUMERIC' ] ], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			]
		);
		foreach ( $apontando as $outro ) {
			update_post_meta( (int) $outro, '_agenda_mesclado_em', $para );
		}

		update_post_meta( $de, '_agenda_mesclado_em', $para );
		wp_update_post( [ 'ID' => $de, 'post_status' => 'draft' ] );

		Log::registrar( $ator, 'local_mesclado', 'local', $de, [ 'para' => $para, 'eventos_movidos' => count( $eventos ) ] );
		return true;
	}

	/**
	 * Busca locais publicados (e não mesclados) pelo nome, sem acento nem caixa.
	 * Cada palavra do termo precisa aparecer no título. Nunca devolve endereço.
	 *
	 * @return array<int, array{id:int, nome:string, cidade:string}>
	 */
	public static function buscar( string $termo, int $limite = 10 ): array {
		global $wpdb;
		$termo    = mb_substr( trim( $termo ), 0, self::MAX_TERMO );
		$palavras = preg_split( '/\s+/u', $termo, -1, PREG_SPLIT_NO_EMPTY );
		$palavras = array_filter( (array) $palavras, static fn( $p ) => mb_strlen( $p ) >= self::MIN_PALAVRA );
		if ( ! $palavras ) {
			return [];
		}
		$palavras = array_slice( array_values( $palavras ), 0, self::MAX_PALAVRAS );
		$limite   = max( 1, min( 50, $limite ) );

		$filtros = '';
		$args    = [];
		foreach ( $palavras as $palavra ) {
			$filtros .= ' AND p.post_title LIKE %s';
			$args[]   = '%' . $wpdb->esc_like( $palavra ) . '%';
		}
		$args[] = $limite;

		// $filtros só contém marcadores %s fixos; os valores vão por prepare().
		$sql = "SELECT p.ID, p.post_title FROM {$wpdb->posts} p
			WHERE p.post_type = 'agenda_local' AND p.post_status = 'publish'
			AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_agenda_mesclado_em' AND m.meta_value NOT IN ( '', '0' ) )
			{$filtros}
			ORDER BY p.post_title ASC, p.ID ASC LIMIT %d";
		$linhas = $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$saida = [];
		foreach ( (array) $linhas as $linha ) {
			$cidades = wp_get_object_terms( (int) $linha->ID, 'agenda_cidade', [ 'fields' => 'names' ] );
			$saida[] = [
				'id'     => (int) $linha->ID,
				'nome'   => (string) $linha->post_title,
				'cidade' => is_array( $cidades ) && $cidades ? (string) $cidades[0] : '',
			];
		}
		return $saida;
	}

	/**
	 * Aprova um local pendente (fluxo de curadoria). Chamado por código que já
	 * verificou nonce/capacidade da requisição; aqui só se confere o ator.
	 *
	 * - `$ator > 0` precisa de `agenda_curar`; `$ator === 0` é sistema/cron.
	 * - Só publica `pending` com EXATAMENTE uma das 4 cidades fixas.
	 * - Já publicado => `true` (idempotente, sem novo log).
	 * - Qualquer outro caso => WP_Error `agenda_sem_local`, sem escrever nada.
	 *
	 * Guarda de publicação do local (LocalMetabox::guardar_transicao): em contexto
	 * externo ela devolve a rascunho quem não tem uma cidade válida. Aqui a regra da
	 * cidade é verificada ANTES de publicar, então a guarda é satisfeita por
	 * construção (sem bypass); o resultado é conferido depois por segurança.
	 *
	 * @return true|\WP_Error
	 */
	public static function aprovar_pendente( int $local_id, int $ator ) {
		if ( $ator > 0 && ! user_can( $ator, 'agenda_curar' ) ) {
			return new \WP_Error( 'agenda_sem_permissao', __( 'Você não tem permissão para aprovar locais.', 'agenda-maisblog' ) );
		}
		$erro  = new \WP_Error( 'agenda_sem_local', __( 'Este local não pode ser aprovado: ele precisa estar pendente e ter uma única cidade válida.', 'agenda-maisblog' ) );
		$local = self::e_local( $local_id );
		if ( ! $local ) {
			return $erro;
		}
		if ( 'publish' === $local->post_status ) {
			return true;
		}
		if ( 'pending' !== $local->post_status ) {
			return $erro;
		}
		$slugs = wp_get_object_terms( $local_id, 'agenda_cidade', [ 'fields' => 'slugs' ] );
		if ( ! is_array( $slugs ) || 1 !== count( $slugs ) || ! isset( Tipos::CIDADES[ $slugs[0] ] ) ) {
			return $erro;
		}

		wp_update_post( [ 'ID' => $local_id, 'post_status' => 'publish' ] );
		if ( 'publish' !== get_post_status( $local_id ) ) {
			// Algum gancho reverteu a publicação: nada de log de sucesso.
			return $erro;
		}
		Log::registrar( $ator, 'local_aprovado', 'local', $local_id );
		return true;
	}
}
