<?php
namespace MaisBlog\Agenda\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Markup do metabox do local (somente saída; o salvamento fica em LocalMetabox).
 */
final class LocalMetaboxVista {

	public static function renderizar( \WP_Post $post ): void {
		$id      = (int) $post->ID;
		$meta    = static fn( string $k ) => (string) get_post_meta( $id, $k, true );
		$cidades = get_terms( [ 'taxonomy' => 'agenda_cidade', 'hide_empty' => false ] );
		$atual   = wp_get_object_terms( $id, 'agenda_cidade', [ 'fields' => 'slugs' ] );
		$atual   = is_array( $atual ) && $atual ? (string) $atual[0] : '';

		wp_nonce_field( LocalMetabox::NONCE_ACAO . '_' . $id, LocalMetabox::NONCE_CAMPO );
		?>
		<div class="agenda-metabox">
			<p><em><?php esc_html_e( 'O nome do local é o título da página. Endereço e CEP são visíveis só para curadores.', 'agenda-maisblog' ); ?></em></p>
			<p>
				<label for="agenda-local-cidade"><strong><?php esc_html_e( 'Cidade (obrigatória)', 'agenda-maisblog' ); ?></strong></label>
				<select id="agenda-local-cidade" name="agenda_local[cidade]">
					<option value=""><?php esc_html_e( 'Escolha…', 'agenda-maisblog' ); ?></option>
					<?php foreach ( is_array( $cidades ) ? $cidades : [] as $t ) : ?>
						<option value="<?php echo esc_attr( $t->slug ); ?>" <?php selected( $atual, $t->slug ); ?>><?php echo esc_html( $t->name ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p>
				<label for="agenda-local-cep"><?php esc_html_e( 'CEP', 'agenda-maisblog' ); ?></label>
				<input type="text" id="agenda-local-cep" name="agenda_local[cep]" inputmode="numeric" maxlength="9" value="<?php echo esc_attr( $meta( '_agenda_cep' ) ); ?>">
				<label for="agenda-local-rua"><?php esc_html_e( 'Rua', 'agenda-maisblog' ); ?></label>
				<input type="text" id="agenda-local-rua" name="agenda_local[rua]" value="<?php echo esc_attr( $meta( '_agenda_rua' ) ); ?>">
				<label for="agenda-local-numero"><?php esc_html_e( 'Número', 'agenda-maisblog' ); ?></label>
				<input type="text" id="agenda-local-numero" name="agenda_local[numero]" size="8" value="<?php echo esc_attr( $meta( '_agenda_numero' ) ); ?>">
			</p>
			<p>
				<label for="agenda-local-complemento"><?php esc_html_e( 'Complemento', 'agenda-maisblog' ); ?></label>
				<input type="text" id="agenda-local-complemento" name="agenda_local[complemento]" value="<?php echo esc_attr( $meta( '_agenda_complemento' ) ); ?>">
				<label for="agenda-local-bairro"><?php esc_html_e( 'Bairro', 'agenda-maisblog' ); ?></label>
				<input type="text" id="agenda-local-bairro" name="agenda_local[bairro]" value="<?php echo esc_attr( $meta( '_agenda_bairro' ) ); ?>">
			</p>
			<?php self::renderizar_mesclar( $post ); ?>
		</div>
		<?php
	}

	/** Ação "Mesclar com…": só para curadores e para locais já salvos. */
	private static function renderizar_mesclar( \WP_Post $post ): void {
		$id = (int) $post->ID;
		if ( 'auto-draft' === $post->post_status || ! current_user_can( 'agenda_curar' ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		$outros = get_posts(
			[
				'post_type'      => 'agenda_local',
				'post_status'    => 'publish',
				'numberposts'    => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'post__not_in'   => [ $id ],
				'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					[ 'key' => '_agenda_mesclado_em', 'compare' => 'NOT EXISTS' ],
					[ 'key' => '_agenda_mesclado_em', 'value' => [ '', '0' ], 'compare' => 'IN' ],
				],
			]
		);
		?>
		<fieldset class="agenda-mesclar-bloco">
			<legend><strong><?php esc_html_e( 'Mesclar com…', 'agenda-maisblog' ); ?></strong></legend>
			<p class="description"><?php esc_html_e( 'Use quando este local é duplicado de outro: os eventos vão para o local escolhido e este é desativado.', 'agenda-maisblog' ); ?></p>
			<label for="agenda-mesclar-destino" class="screen-reader-text"><?php esc_html_e( 'Local de destino', 'agenda-maisblog' ); ?></label>
			<select id="agenda-mesclar-destino">
				<option value=""><?php esc_html_e( 'Escolha o local de destino…', 'agenda-maisblog' ); ?></option>
				<?php foreach ( $outros as $l ) : ?>
					<option value="<?php echo esc_attr( (string) $l->ID ); ?>" data-nome="<?php echo esc_attr( $l->post_title ); ?>"><?php echo esc_html( $l->post_title ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="button" class="button agenda-mesclar"
				data-url="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
				data-nonce="<?php echo esc_attr( wp_create_nonce( 'agenda_mesclar_local_' . $id ) ); ?>"
				data-local="<?php echo esc_attr( (string) $id ); ?>"
				data-origem="<?php echo esc_attr( $post->post_title ); ?>"><?php esc_html_e( 'Mesclar', 'agenda-maisblog' ); ?></button>
		</fieldset>
		<?php
	}
}
