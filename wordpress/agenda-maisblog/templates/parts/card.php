<?php
/**
 * Card de uma ocorrência. Variável: $item (item de Consulta::ocorrencias).
 */
use MaisBlog\Agenda\Vista\Formato;

defined( 'ABSPATH' ) || exit;

$local_cidade = array_filter( [ $item['local_nome'], $item['cidade'] ], static fn( $v ) => '' !== $v );
$classes      = 'agenda__card' . ( '' !== $item['categoria'] ? ' agenda__card--cat-' . sanitize_html_class( $item['categoria'] ) : '' ) . ( '' === $item['capa_url'] ? ' agenda__card--sem-capa' : '' );
?>
<article class="<?php echo esc_attr( $classes ); ?>">
	<a class="agenda__card-capa" href="<?php echo esc_url( $item['permalink'] ); ?>"<?php echo '' === $item['capa_url'] ? ' tabindex="-1" aria-hidden="true"' : ''; ?>>
		<?php if ( '' !== $item['capa_url'] ) : ?>
			<img src="<?php echo esc_url( $item['capa_url'] ); ?>" alt="<?php echo esc_attr( $item['titulo'] ); ?>" loading="lazy">
		<?php endif; ?>
		<span class="agenda__card-data"><small><?php echo esc_html( Formato::mes_curto( $item['dia'] ) ); ?></small><strong><?php echo esc_html( Formato::dia_do_mes( $item['dia'] ) ); ?></strong></span>
	</a>
	<div class="agenda__card-corpo">
		<p class="agenda__card-selos">
			<?php if ( '' !== $item['categoria_nome'] ) : ?>
				<span class="agenda__selo agenda__selo--categoria"><?php echo esc_html( $item['categoria_nome'] ); ?></span>
			<?php endif; ?>
			<?php if ( $item['gratuito'] ) : ?>
				<span class="agenda__selo agenda__selo--gratuito"><?php esc_html_e( 'Gratuito', 'agenda-maisblog' ); ?></span>
			<?php endif; ?>
			<?php if ( ! empty( $item['patrocinado'] ) ) : ?>
				<span class="agenda__selo agenda__selo--patrocinado"><?php esc_html_e( 'Patrocinado', 'agenda-maisblog' ); ?></span>
			<?php endif; ?>
		</p>
		<h3 class="agenda__card-titulo"><a href="<?php echo esc_url( $item['permalink'] ); ?>"><?php echo esc_html( $item['titulo'] ); ?></a></h3>
		<p class="agenda__hora"><?php echo esc_html( Formato::horario( $item['inicio'], $item['fim'] ) ); ?></p>
		<?php if ( $local_cidade ) : ?>
			<p class="agenda__local"><?php echo esc_html( implode( ' · ', $local_cidade ) ); ?></p>
		<?php endif; ?>
		<?php if ( ! $item['gratuito'] && '' !== $item['preco'] ) : ?>
			<p class="agenda__preco"><?php echo esc_html( Formato::preco( $item['preco'] ) ); ?></p>
		<?php endif; ?>
	</div>
</article>
