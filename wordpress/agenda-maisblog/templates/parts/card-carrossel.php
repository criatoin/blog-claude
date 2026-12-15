<?php
/**
 * Card do carrossel de próximos eventos (home). Visual do card "Mais Recentes" do site. Variável: $item (item de Consulta::ocorrencias).
 */
use MaisBlog\Agenda\Vista\Formato;

defined( 'ABSPATH' ) || exit;

$detalhes = array_filter( [ $item['cidade'], Formato::horario( $item['inicio'], $item['fim'] ) ], static fn( $v ) => '' !== $v );
$classes  = 'agenda__cc' . ( '' !== $item['categoria'] ? ' agenda__cc--cat-' . sanitize_html_class( $item['categoria'] ) : '' ) . ( '' === $item['capa_url'] ? ' agenda__cc--sem-capa' : '' );
?>
<a class="<?php echo esc_attr( $classes ); ?>" href="<?php echo esc_url( $item['permalink'] ); ?>">
	<span class="agenda__cc-capa">
		<?php if ( '' !== $item['capa_url'] ) : ?>
			<img src="<?php echo esc_url( $item['capa_url'] ); ?>" alt="" loading="lazy" draggable="false">
		<?php endif; ?>
		<span class="agenda__card-data"><small><?php echo esc_html( Formato::mes_curto( $item['dia'] ) ); ?></small><strong><?php echo esc_html( Formato::dia_do_mes( $item['dia'] ) ); ?></strong></span>
	</span>
	<span class="agenda__cc-corpo">
		<span class="agenda__cc-titulo"><?php echo esc_html( $item['titulo'] ); ?></span>
		<?php if ( $detalhes ) : ?>
			<span class="agenda__cc-meta"><?php echo esc_html( implode( ' · ', $detalhes ) ); ?><?php if ( $item['gratuito'] ) : ?> · <strong><?php esc_html_e( 'Gratuito', 'agenda-maisblog' ); ?></strong><?php endif; ?></span>
		<?php elseif ( $item['gratuito'] ) : ?>
			<span class="agenda__cc-meta"><strong><?php esc_html_e( 'Gratuito', 'agenda-maisblog' ); ?></strong></span>
		<?php endif; ?>
	</span>
</a>
