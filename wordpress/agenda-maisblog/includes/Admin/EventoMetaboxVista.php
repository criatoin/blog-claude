<?php
namespace MaisBlog\Agenda\Admin;

use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Guarda;
use MaisBlog\Agenda\Ocorrencias;

defined( 'ABSPATH' ) || exit;

/**
 * Markup do metabox do evento (somente saída; o salvamento fica em EventoMetabox).
 */
final class EventoMetaboxVista {

	public static function renderizar( \WP_Post $post ): void {
		$id    = (int) $post->ID;
		$meta  = static fn( string $k ) => get_post_meta( $id, $k, true );
		$curador = current_user_can( 'agenda_curar' );
		$cidades = get_terms( [ 'taxonomy' => 'agenda_cidade', 'hide_empty' => false ] );
		$cats    = get_terms( [ 'taxonomy' => 'agenda_categoria', 'hide_empty' => false ] );
		$atual_c = wp_get_object_terms( $id, 'agenda_cidade', [ 'fields' => 'slugs' ] );
		$atual_k = wp_get_object_terms( $id, 'agenda_categoria', [ 'fields' => 'slugs' ] );
		$atual_c = is_array( $atual_c ) && $atual_c ? (string) $atual_c[0] : '';
		$atual_k = is_array( $atual_k ) && $atual_k ? (string) $atual_k[0] : '';
		$locais  = get_posts( [ 'post_type' => 'agenda_local', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ] );
		$atual_l = (int) $meta( '_agenda_local_id' );
		$gratuito = '' === (string) get_post_meta( $id, '_agenda_gratuito', true ) && 'auto-draft' === $post->post_status ? true : (bool) $meta( '_agenda_gratuito' );
		$regra   = $meta( '_agenda_regra' );

		wp_nonce_field( EventoMetabox::NONCE_ACAO . '_' . $id, EventoMetabox::NONCE_CAMPO );
		?>
		<div class="agenda-metabox">
			<?php self::renderizar_faixa_revisao( $post, $curador ); ?>
			<?php self::renderizar_origem( $id, $curador ); ?>
			<p><em><?php esc_html_e( 'O título, a descrição (texto puro) e a imagem de capa ficam nas caixas padrão do WordPress.', 'agenda-maisblog' ); ?></em></p>

			<p>
				<label for="agenda-cidade"><strong><?php esc_html_e( 'Cidade', 'agenda-maisblog' ); ?></strong></label>
				<select id="agenda-cidade" name="agenda[cidade]">
					<option value=""><?php esc_html_e( 'Escolha…', 'agenda-maisblog' ); ?></option>
					<?php foreach ( is_array( $cidades ) ? $cidades : [] as $t ) : ?>
						<option value="<?php echo esc_attr( $t->slug ); ?>" <?php selected( $atual_c, $t->slug ); ?>><?php echo esc_html( $t->name ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="agenda-categoria"><strong><?php esc_html_e( 'Categoria', 'agenda-maisblog' ); ?></strong></label>
				<select id="agenda-categoria" name="agenda[categoria]">
					<option value=""><?php esc_html_e( 'Sem categoria', 'agenda-maisblog' ); ?></option>
					<?php foreach ( is_array( $cats ) ? $cats : [] as $t ) : ?>
						<option value="<?php echo esc_attr( $t->slug ); ?>" <?php selected( $atual_k, $t->slug ); ?>><?php echo esc_html( $t->name ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>

			<p>
				<label for="agenda-local"><strong><?php esc_html_e( 'Local', 'agenda-maisblog' ); ?></strong></label>
				<select id="agenda-local" name="agenda[local_id]">
					<option value="0"><?php esc_html_e( 'Escolha…', 'agenda-maisblog' ); ?></option>
					<?php foreach ( $locais as $l ) : ?>
						<option value="<?php echo esc_attr( (string) $l->ID ); ?>" <?php selected( $atual_l, $l->ID ); ?>><?php echo esc_html( $l->post_title ); ?></option>
					<?php endforeach; ?>
					<?php
					// O local atual do evento aparece sempre (um local novo ainda pendente não está na lista de publicados).
					$ja_listado = in_array( $atual_l, wp_list_pluck( $locais, 'ID' ), true );
					$local_novo = $atual_l && ! $ja_listado ? get_post( $atual_l ) : null;
					if ( $local_novo && 'agenda_local' === $local_novo->post_type && 'trash' !== $local_novo->post_status ) :
						?>
						<?php
						/* translators: %s: nome do local */
						$rotulo = 'publish' === $local_novo->post_status ? $local_novo->post_title : sprintf( __( '%s (novo — aguardando aprovação)', 'agenda-maisblog' ), $local_novo->post_title );
						?>
						<option value="<?php echo esc_attr( (string) $local_novo->ID ); ?>" selected="selected"><?php echo esc_html( $rotulo ); ?></option>
					<?php endif; ?>
				</select>
			</p>

			<fieldset>
				<legend><strong><?php esc_html_e( 'Entrada', 'agenda-maisblog' ); ?></strong></legend>
				<label><input type="radio" name="agenda[gratuito]" value="1" <?php checked( $gratuito ); ?>> <?php esc_html_e( 'Gratuito', 'agenda-maisblog' ); ?></label>
				<label><input type="radio" name="agenda[gratuito]" value="0" <?php checked( ! $gratuito ); ?>> <?php esc_html_e( 'Pago (só quem tem permissão de patrocínio pode publicar)', 'agenda-maisblog' ); ?></label>
				<p>
					<label for="agenda-preco"><?php esc_html_e( 'Preço', 'agenda-maisblog' ); ?></label>
					<input type="text" id="agenda-preco" name="agenda[preco]" value="<?php echo esc_attr( (string) $meta( '_agenda_preco' ) ); ?>">
					<label for="agenda-link-ingresso"><?php esc_html_e( 'Link do ingresso (http/https)', 'agenda-maisblog' ); ?></label>
					<input type="url" id="agenda-link-ingresso" name="agenda[link_ingresso]" value="<?php echo esc_attr( (string) $meta( '_agenda_link_ingresso' ) ); ?>">
				</p>
			</fieldset>

			<p>
				<label for="agenda-classificacao"><?php esc_html_e( 'Classificação', 'agenda-maisblog' ); ?></label>
				<select id="agenda-classificacao" name="agenda[classificacao]">
					<?php foreach ( [ 'livre' => 'Livre', '10' => '10 anos', '12' => '12 anos', '14' => '14 anos', '16' => '16 anos', '18' => '18 anos' ] as $valor => $rotulo ) : ?>
						<option value="<?php echo esc_attr( (string) $valor ); ?>" <?php selected( (string) ( $meta( '_agenda_classificacao' ) ?: 'livre' ), (string) $valor ); ?>><?php echo esc_html( $rotulo ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="agenda-instagram"><?php esc_html_e( 'Instagram (link)', 'agenda-maisblog' ); ?></label>
				<input type="url" id="agenda-instagram" name="agenda[instagram]" value="<?php echo esc_attr( (string) $meta( '_agenda_instagram' ) ); ?>">
				<label for="agenda-site"><?php esc_html_e( 'Site (link)', 'agenda-maisblog' ); ?></label>
				<input type="url" id="agenda-site" name="agenda[site]" value="<?php echo esc_attr( (string) $meta( '_agenda_site' ) ); ?>">
			</p>

			<?php if ( $curador ) : ?>
				<fieldset>
					<legend><strong><?php esc_html_e( 'Enviado por (visível só para curadores)', 'agenda-maisblog' ); ?></strong></legend>
					<label for="agenda-enviado-nome"><?php esc_html_e( 'Nome', 'agenda-maisblog' ); ?></label>
					<input type="text" id="agenda-enviado-nome" name="agenda[enviado_por_nome]" value="<?php echo esc_attr( (string) $meta( '_agenda_enviado_por_nome' ) ); ?>">
					<label for="agenda-enviado-contato"><?php esc_html_e( 'Contato', 'agenda-maisblog' ); ?></label>
					<input type="text" id="agenda-enviado-contato" name="agenda[enviado_por_contato]" value="<?php echo esc_attr( (string) $meta( '_agenda_enviado_por_contato' ) ); ?>">
				</fieldset>
			<?php endif; ?>

			<?php EventoRegraCampos::renderizar( is_array( $regra ) ? $regra : [] ); ?>

			<?php self::renderizar_ocorrencias( $post ); ?>
		</div>
		<?php
	}

	/** Evento pendente: avisa o curador que existe uma tela de revisão mais simples (o editor continua aqui). */
	private static function renderizar_faixa_revisao( \WP_Post $post, bool $curador ): void {
		if ( ! $curador || 'pending' !== $post->post_status ) {
			return;
		}
		?>
		<div class="agenda-metabox__revisao" style="margin:0 0 12px;padding:12px 14px;background:#F6F2FB;border-left:4px solid #5F1EB2;display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between">
			<strong><?php esc_html_e( 'Este evento está aguardando revisão', 'agenda-maisblog' ); ?></strong>
			<a class="button button-primary" href="<?php echo esc_url( Links::revisar( (int) $post->ID ) ); ?>"><?php esc_html_e( 'Abrir tela de revisão', 'agenda-maisblog' ); ?></a>
		</div>
		<?php
	}

	/** Evento enviado pela comunidade: quem enviou e quando (só para curadores). */
	private static function renderizar_origem( int $id, bool $curador ): void {
		if ( ! $curador || ! $id || 'organizador' !== Guarda::origem( $id ) ) {
			return;
		}
		$autor  = get_userdata( (int) get_post_field( 'post_author', $id ) );
		$nome   = $autor ? ( trim( $autor->first_name . ' ' . $autor->last_name ) ?: (string) $autor->display_name ) : '';
		$quando = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', (string) get_post_meta( $id, '_agenda_enviado_em', true ), wp_timezone() );
		?>
		<p class="agenda-metabox__origem">
			<strong><?php esc_html_e( 'Enviado pela comunidade', 'agenda-maisblog' ); ?></strong>
			<?php
			echo esc_html( ( '' !== $nome ? ' ' . __( 'por', 'agenda-maisblog' ) . ' ' . $nome : '' ) . ( $quando ? ' ' . __( 'em', 'agenda-maisblog' ) . ' ' . $quando->format( 'd/m/Y H:i' ) : '' ) );
			?>
		</p>
		<?php
	}

	private static function renderizar_ocorrencias( \WP_Post $post ): void {
		$id    = (int) $post->ID;
		$itens = $id ? Ocorrencias::do_evento( $id ) : [];
		if ( ! $itens ) {
			return;
		}
		$url = admin_url( 'admin-post.php' );
		?>
		<h4><?php esc_html_e( 'Datas do evento', 'agenda-maisblog' ); ?></h4>
		<table class="widefat striped">
			<tbody>
			<?php
			foreach ( $itens as $o ) :
				$inicio = new \DateTimeImmutable( $o->inicio );
				?>
				<tr>
					<td><?php echo esc_html( $inicio->format( 'd/m/Y H:i' ) ); ?></td>
					<td>
						<?php if ( (int) $o->cancelada ) : ?>
							<?php esc_html_e( 'Cancelada', 'agenda-maisblog' ); ?>
						<?php else : ?>
							<button type="button" class="button agenda-cancelar"
								data-acao="agenda_cancelar_data"
								data-url="<?php echo esc_url( $url ); ?>"
								data-evento="<?php echo esc_attr( (string) $id ); ?>"
								data-ocorrencia="<?php echo esc_attr( (string) $o->id ); ?>"
								data-data="<?php echo esc_attr( $inicio->format( 'd/m/Y' ) ); ?>"
								data-nonce="<?php echo esc_attr( wp_create_nonce( 'agenda_cancelar_data_' . $o->id ) ); ?>"><?php esc_html_e( 'Cancelar esta data', 'agenda-maisblog' ); ?></button>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p>
			<button type="button" class="button agenda-cancelar"
				data-acao="agenda_cancelar_serie"
				data-url="<?php echo esc_url( $url ); ?>"
				data-evento="<?php echo esc_attr( (string) $id ); ?>"
				data-titulo="<?php echo esc_attr( $post->post_title ); ?>"
				data-nonce="<?php echo esc_attr( wp_create_nonce( 'agenda_cancelar_serie_' . $id ) ); ?>"><?php esc_html_e( 'Cancelar evento inteiro', 'agenda-maisblog' ); ?></button>
		</p>
		<?php
	}
}
