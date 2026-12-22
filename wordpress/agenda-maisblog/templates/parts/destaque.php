<?php
/**
 * Vitrine do topo: carrossel de destaques por data. Variável: $itens (itens de Destaques::para, já em ordem).
 * Sem JavaScript é uma faixa com rolagem lateral e scroll-snap; os controles são inseridos por assets/agenda.js.
 */
use MaisBlog\Agenda\Vista\Formato;

defined( 'ABSPATH' ) || exit;

if ( ! $itens ) {
	return;
}
$total = count( $itens );
?>
<section class="agenda__carrossel" data-agenda-carrossel aria-roledescription="carrossel" aria-label="<?php esc_attr_e( 'Eventos em destaque', 'agenda-maisblog' ); ?>">
	<div class="agenda__carrossel-trilho" data-agenda-trilho>
	<?php foreach ( array_values( $itens ) as $i => $item ) : ?>
		<?php $local_cidade = array_filter( [ $item['local_nome'], $item['cidade'] ], static fn( $v ) => '' !== $v ); ?>
		<article class="agenda__destaque<?php echo '' !== $item['categoria'] ? ' agenda__destaque--cat-' . esc_attr( sanitize_html_class( $item['categoria'] ) ) : ''; ?>" role="group" aria-roledescription="slide" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: posição, 2: total */ __( '%1$d de %2$d', 'agenda-maisblog' ), $i + 1, $total ) ); ?>">
			<?php if ( '' !== $item['capa_url'] ) : ?>
				<img class="agenda__destaque-foto" src="<?php echo esc_url( $item['capa_url'] ); ?>" alt="" loading="<?php echo 0 === $i ? 'eager' : 'lazy'; ?>"<?php echo 0 === $i ? ' fetchpriority="high"' : ''; ?>>
			<?php endif; ?>
			<span class="agenda__bloco-data"><small><?php echo esc_html( Formato::mes_curto( $item['dia'] ) ); ?></small><strong><?php echo esc_html( Formato::dia_do_mes( $item['dia'] ) ); ?></strong></span>
			<div class="agenda__destaque-texto">
				<p class="agenda__card-selos">
					<span class="agenda__selo agenda__selo--patrocinado"><?php esc_html_e( 'Patrocinado', 'agenda-maisblog' ); ?></span>
					<?php if ( '' !== $item['categoria_nome'] ) : ?>
						<span class="agenda__selo agenda__selo--categoria"><?php echo esc_html( $item['categoria_nome'] ); ?></span>
					<?php endif; ?>
					<?php if ( $item['gratuito'] ) : ?>
						<span class="agenda__selo agenda__selo--gratuito"><?php esc_html_e( 'Gratuito', 'agenda-maisblog' ); ?></span>
					<?php endif; ?>
				</p>
				<h2 class="agenda__destaque-titulo"><a class="agenda__destaque-link" href="<?php echo esc_url( $item['permalink'] ); ?>"><?php echo esc_html( $item['titulo'] ); ?></a></h2>
				<p class="agenda__destaque-info"><?php echo esc_html( implode( ' · ', array_filter( [ Formato::horario( $item['inicio'], $item['fim'] ), implode( ' · ', $local_cidade ) ] ) ) ); ?></p>
			</div>
		</article>
	<?php endforeach; ?>
	</div>
</section>
