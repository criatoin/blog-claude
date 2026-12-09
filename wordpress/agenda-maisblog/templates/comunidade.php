<?php
/**
 * Template das páginas da comunidade (/agenda/entrar/, /agenda/enviar/, /agenda/meus-eventos/).
 * O miolo vem de Comunidade\Paginas::render() (filtro por página).
 */
defined( 'ABSPATH' ) || exit;

$pagina = \MaisBlog\Agenda\Comunidade\Paginas::atual();

get_header();
?>
<main id="agenda" class="agenda agenda--comunidade agenda--<?php echo esc_attr( $pagina ); ?>">
	<?php echo \MaisBlog\Agenda\Vista\EnvioVista::conta_atual(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado em EnvioVista ?>
	<?php echo \MaisBlog\Agenda\Comunidade\Paginas::render( $pagina ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML montado com escape em Vista\* ?>
</main>
<?php
get_footer();
