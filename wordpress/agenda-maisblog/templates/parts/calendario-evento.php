<?php
/**
 * Evento dentro de uma célula da grade. Variável: $item (item de Consulta).
 */
use MaisBlog\Agenda\Vista\Formato;

defined( 'ABSPATH' ) || exit;

$classe = 'agenda__grade-evento' . ( '' !== $item['categoria'] ? ' agenda__grade-evento--cat-' . sanitize_html_class( $item['categoria'] ) : '' );
?>
<a class="<?php echo esc_attr( $classe ); ?>" href="<?php echo esc_url( $item['permalink'] ); ?>"><span class="agenda__grade-hora"><?php echo esc_html( Formato::hora( $item['inicio'] ) ); ?></span> <span class="agenda__grade-titulo"><?php echo esc_html( $item['titulo'] ); ?></span></a>
