<?php
/**
 * Card de uma ocorrência. Variável: $item (item de Consulta::ocorrencias).
 */
defined( 'ABSPATH' ) || exit;

$local_cidade = array_filter( [ $item['local_nome'], $item['cidade'] ], static fn( $v ) => '' !== $v );
?>
<article class="agenda__card">
	<?php if ( '' !== $item['capa_url'] ) : ?>
		<a class="agenda__card-capa" href="<?php echo esc_url( $item['permalink'] ); ?>">
			<img src="<?php echo esc_url( $item['capa_url'] ); ?>" alt="<?php echo esc_attr( $item['titulo'] ); ?>" loading="lazy">
		</a>
	<?php endif; ?>
	<div class="agenda__card-corpo">
		<h3 class="agenda__card-titulo"><a href="<?php echo esc_url( $item['permalink'] ); ?>"><?php echo esc_html( $item['titulo'] ); ?></a></h3>
		<p class="agenda__hora"><?php echo esc_html( \MaisBlog\Agenda\Vista\Formato::horario( $item['inicio'], $item['fim'] ) ); ?></p>
		<?php if ( $local_cidade ) : ?>
			<p class="agenda__local"><?php echo esc_html( implode( ' · ', $local_cidade ) ); ?></p>
		<?php endif; ?>
		<?php if ( $item['gratuito'] ) : ?>
			<span class="agenda__selo agenda__selo--gratuito"><?php esc_html_e( 'Gratuito', 'agenda-maisblog' ); ?></span>
		<?php elseif ( '' !== $item['preco'] ) : ?>
			<span class="agenda__preco"><?php echo esc_html( $item['preco'] ); ?></span>
		<?php endif; ?>
	</div>
</article>
