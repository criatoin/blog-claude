<?php
/**
 * Template da lista pública da agenda (/agenda/ e /agenda/<cidade>/).
 */
defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="agenda" class="agenda agenda--lista">
	<?php echo \MaisBlog\Agenda\Publico::render_lista( \MaisBlog\Agenda\Publico::filtros_atuais() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML montado com escape em Vista\* ?>
</main>
<?php
get_footer();
