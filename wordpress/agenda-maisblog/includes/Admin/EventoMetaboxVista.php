<?php
namespace MaisBlog\Agenda\Admin;

use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Guarda;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Vista\Formato;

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
		$novo_aguardando = false;
		$ja_listado      = in_array( $atual_l, wp_list_pluck( $locais, 'ID' ), true );
		$local_novo      = $atual_l && ! $ja_listado ? get_post( $atual_l ) : null;
		if ( $local_novo && ( 'agenda_local' !== $local_novo->post_type || 'trash' === $local_novo->post_status ) ) {
			$local_novo = null;
		}
		$novo_aguardando = $local_novo && 'publish' !== $local_novo->post_status;
		$endereco        = $atual_l ? Formato::endereco( $atual_l, '' )['linha'] : '';
		?>
		<div class="agenda-admin agenda-metabox">
			<?php self::renderizar_cabecalho( $post, $curador ); ?>

			<section class="agenda-admin__secao" aria-labelledby="agenda-sec-onde">
				<h3 class="agenda-admin__titulo" id="agenda-sec-onde"><?php esc_html_e( 'O quê e onde', 'agenda-maisblog' ); ?></h3>
				<div class="agenda-admin__grade agenda-admin__grade--3">
					<p class="agenda-admin__campo">
						<label for="agenda-categoria"><?php esc_html_e( 'Categoria', 'agenda-maisblog' ); ?></label>
						<select id="agenda-categoria" name="agenda[categoria]">
							<option value=""><?php esc_html_e( 'Sem categoria', 'agenda-maisblog' ); ?></option>
							<?php foreach ( is_array( $cats ) ? $cats : [] as $t ) : ?>
								<option value="<?php echo esc_attr( $t->slug ); ?>" <?php selected( $atual_k, $t->slug ); ?>><?php echo esc_html( $t->name ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p class="agenda-admin__campo">
						<label for="agenda-cidade"><?php esc_html_e( 'Cidade', 'agenda-maisblog' ); ?></label>
						<select id="agenda-cidade" name="agenda[cidade]">
							<option value=""><?php esc_html_e( 'Escolha…', 'agenda-maisblog' ); ?></option>
							<?php foreach ( is_array( $cidades ) ? $cidades : [] as $t ) : ?>
								<option value="<?php echo esc_attr( $t->slug ); ?>" <?php selected( $atual_c, $t->slug ); ?>><?php echo esc_html( $t->name ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p class="agenda-admin__campo">
						<label for="agenda-local"><?php esc_html_e( 'Local', 'agenda-maisblog' ); ?></label>
						<select id="agenda-local" name="agenda[local_id]">
							<option value="0"><?php esc_html_e( 'Escolha…', 'agenda-maisblog' ); ?></option>
							<?php foreach ( $locais as $l ) : ?>
								<option value="<?php echo esc_attr( (string) $l->ID ); ?>" <?php selected( $atual_l, $l->ID ); ?>><?php echo esc_html( $l->post_title ); ?></option>
							<?php endforeach; ?>
							<?php if ( $local_novo ) : // O local atual do evento aparece sempre (um local novo ainda pendente não está na lista de publicados). ?>
								<?php
								/* translators: %s: nome do local */
								$rotulo = 'publish' === $local_novo->post_status ? $local_novo->post_title : sprintf( __( '%s (novo — aguardando aprovação)', 'agenda-maisblog' ), $local_novo->post_title );
								?>
								<option value="<?php echo esc_attr( (string) $local_novo->ID ); ?>" selected="selected"><?php echo esc_html( $rotulo ); ?></option>
							<?php endif; ?>
						</select>
						<?php if ( $novo_aguardando ) : ?>
							<span class="agenda-admin__selo agenda-admin__selo--novo"><?php esc_html_e( 'novo — aguardando aprovação', 'agenda-maisblog' ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $endereco ) : ?>
							<span class="agenda-admin__ajuda"><?php echo esc_html( $endereco ); ?></span>
						<?php endif; ?>
					</p>
				</div>
			</section>

			<section class="agenda-admin__secao" aria-labelledby="agenda-sec-quando">
				<h3 class="agenda-admin__titulo" id="agenda-sec-quando"><?php esc_html_e( 'Quando', 'agenda-maisblog' ); ?></h3>
				<?php EventoRegraCampos::renderizar( is_array( $regra ) ? $regra : [] ); ?>
				<?php self::renderizar_ocorrencias( $post ); ?>
			</section>

			<section class="agenda-admin__secao" aria-labelledby="agenda-sec-entrada">
				<h3 class="agenda-admin__titulo" id="agenda-sec-entrada"><?php esc_html_e( 'Entrada', 'agenda-maisblog' ); ?></h3>
				<div class="agenda-admin__segmento" role="radiogroup" aria-labelledby="agenda-sec-entrada">
					<label><input type="radio" name="agenda[gratuito]" value="1" <?php checked( $gratuito ); ?>><span><?php esc_html_e( 'Gratuito', 'agenda-maisblog' ); ?></span></label>
					<label><input type="radio" name="agenda[gratuito]" value="0" <?php checked( ! $gratuito ); ?>><span><?php esc_html_e( 'Pago', 'agenda-maisblog' ); ?></span></label>
				</div>
				<p class="agenda-admin__ajuda"><?php esc_html_e( 'Pago: só quem tem permissão de patrocínio pode publicar.', 'agenda-maisblog' ); ?></p>
				<div class="agenda-admin__grade agenda-admin__grade--2" data-agenda-pago>
					<p class="agenda-admin__campo">
						<label for="agenda-preco"><?php esc_html_e( 'Preço', 'agenda-maisblog' ); ?></label>
						<input type="text" id="agenda-preco" name="agenda[preco]" value="<?php echo esc_attr( (string) $meta( '_agenda_preco' ) ); ?>">
					</p>
					<p class="agenda-admin__campo">
						<label for="agenda-link-ingresso"><?php esc_html_e( 'Link do ingresso (http/https)', 'agenda-maisblog' ); ?></label>
						<input type="url" id="agenda-link-ingresso" name="agenda[link_ingresso]" value="<?php echo esc_attr( (string) $meta( '_agenda_link_ingresso' ) ); ?>">
					</p>
				</div>
			</section>

			<section class="agenda-admin__secao" aria-labelledby="agenda-sec-mais">
				<h3 class="agenda-admin__titulo" id="agenda-sec-mais"><?php esc_html_e( 'Mais informações', 'agenda-maisblog' ); ?></h3>
				<div class="agenda-admin__grade agenda-admin__grade--3">
					<p class="agenda-admin__campo">
						<label for="agenda-classificacao"><?php esc_html_e( 'Classificação', 'agenda-maisblog' ); ?></label>
						<select id="agenda-classificacao" name="agenda[classificacao]">
							<?php foreach ( [ 'livre' => 'Livre', '10' => '10 anos', '12' => '12 anos', '14' => '14 anos', '16' => '16 anos', '18' => '18 anos' ] as $valor => $rotulo ) : ?>
								<option value="<?php echo esc_attr( (string) $valor ); ?>" <?php selected( (string) ( $meta( '_agenda_classificacao' ) ?: 'livre' ), (string) $valor ); ?>><?php echo esc_html( $rotulo ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p class="agenda-admin__campo">
						<label for="agenda-instagram"><?php esc_html_e( 'Instagram (link)', 'agenda-maisblog' ); ?></label>
						<input type="url" id="agenda-instagram" name="agenda[instagram]" value="<?php echo esc_attr( (string) $meta( '_agenda_instagram' ) ); ?>">
					</p>
					<p class="agenda-admin__campo">
						<label for="agenda-site"><?php esc_html_e( 'Site (link)', 'agenda-maisblog' ); ?></label>
						<input type="url" id="agenda-site" name="agenda[site]" value="<?php echo esc_attr( (string) $meta( '_agenda_site' ) ); ?>">
					</p>
				</div>
			</section>

			<?php if ( $curador ) : ?>
				<section class="agenda-admin__secao" aria-labelledby="agenda-sec-quem">
					<h3 class="agenda-admin__titulo" id="agenda-sec-quem"><?php esc_html_e( 'Quem enviou', 'agenda-maisblog' ); ?></h3>
					<p class="agenda-admin__ajuda"><?php esc_html_e( 'Visível só para curadores.', 'agenda-maisblog' ); ?></p>
					<div class="agenda-admin__grade agenda-admin__grade--2">
						<p class="agenda-admin__campo">
							<label for="agenda-enviado-nome"><?php esc_html_e( 'Nome', 'agenda-maisblog' ); ?></label>
							<input type="text" id="agenda-enviado-nome" name="agenda[enviado_por_nome]" value="<?php echo esc_attr( (string) $meta( '_agenda_enviado_por_nome' ) ); ?>">
						</p>
						<p class="agenda-admin__campo">
							<label for="agenda-enviado-contato"><?php esc_html_e( 'Contato', 'agenda-maisblog' ); ?></label>
							<input type="text" id="agenda-enviado-contato" name="agenda[enviado_por_contato]" value="<?php echo esc_attr( (string) $meta( '_agenda_enviado_por_contato' ) ); ?>">
						</p>
					</div>
				</section>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Cabeçalho da caixa: origem (só curadores), status em pill e, se pendente, o atalho para a tela de revisão. */
	private static function renderizar_cabecalho( \WP_Post $post, bool $curador ): void {
		$id     = (int) $post->ID;
		$status = [
			'pending'          => [ __( 'Pendente', 'agenda-maisblog' ), 'pendente' ],
			'publish'          => [ __( 'Publicado', 'agenda-maisblog' ), 'publicado' ],
			'future'           => [ __( 'Agendado', 'agenda-maisblog' ), 'publicado' ],
			'agenda_rejeitado' => [ __( 'Recusado', 'agenda-maisblog' ), 'recusado' ],
			'draft'            => [ __( 'Rascunho', 'agenda-maisblog' ), 'neutro' ],
		][ $post->post_status ] ?? [ __( 'Novo', 'agenda-maisblog' ), 'neutro' ];
		?>
		<div class="agenda-admin__cabecalho">
			<div class="agenda-admin__cabecalho-info">
				<?php self::renderizar_origem( $id, $curador ); ?>
				<span class="agenda-admin__pill agenda-admin__pill--<?php echo esc_attr( $status[1] ); ?>"><?php echo esc_html( $status[0] ); ?></span>
			</div>
			<?php if ( $curador && 'pending' === $post->post_status ) : ?>
				<div class="agenda-admin__cabecalho-acao">
					<span class="agenda-admin__ajuda"><?php esc_html_e( 'Este evento está aguardando revisão', 'agenda-maisblog' ); ?></span>
					<a class="button button-primary" href="<?php echo esc_url( Links::revisar( $id ) ); ?>"><?php esc_html_e( 'Abrir tela de revisão', 'agenda-maisblog' ); ?></a>
				</div>
			<?php endif; ?>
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
		<span class="agenda-admin__selo agenda-admin__selo--comunidade"><?php esc_html_e( 'Enviado pela comunidade', 'agenda-maisblog' ); ?></span>
		<?php
		$partes = array_filter( [ '' !== $nome ? __( 'por', 'agenda-maisblog' ) . ' ' . $nome : '', $quando ? $quando->format( 'd/m/Y H:i' ) : '' ] );
		if ( $partes ) :
			?>
			<span class="agenda-admin__origem"><?php echo esc_html( implode( ' · ', $partes ) ); ?></span>
		<?php endif; ?>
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
		<h4 class="agenda-admin__subtitulo"><?php esc_html_e( 'Datas do evento', 'agenda-maisblog' ); ?></h4>
		<table class="widefat striped agenda-admin__datas">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Data', 'agenda-maisblog' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Hora', 'agenda-maisblog' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Ação', 'agenda-maisblog' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php
			foreach ( $itens as $o ) :
				$inicio = new \DateTimeImmutable( $o->inicio );
				?>
				<tr>
					<td><?php echo esc_html( $inicio->format( 'd/m/Y' ) ); ?></td>
					<td><?php echo esc_html( $inicio->format( 'H:i' ) ); ?></td>
					<td>
						<?php if ( (int) $o->cancelada ) : ?>
							<?php esc_html_e( 'Cancelada', 'agenda-maisblog' ); ?>
						<?php else : ?>
							<button type="button" class="button button-small agenda-cancelar agenda-admin__cancelar-data"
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
		<p class="agenda-admin__rodape-secao">
			<button type="button" class="button-link agenda-cancelar agenda-admin__perigo"
				data-acao="agenda_cancelar_serie"
				data-url="<?php echo esc_url( $url ); ?>"
				data-evento="<?php echo esc_attr( (string) $id ); ?>"
				data-titulo="<?php echo esc_attr( $post->post_title ); ?>"
				data-nonce="<?php echo esc_attr( wp_create_nonce( 'agenda_cancelar_serie_' . $id ) ); ?>"><?php esc_html_e( 'Cancelar evento inteiro', 'agenda-maisblog' ); ?></button>
		</p>
		<?php
	}
}
