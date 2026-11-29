<?php
/**
 * Template da página do evento (/agenda/evento/<slug>/).
 */
defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="agenda" class="agenda agenda--evento">
	<?php echo \MaisBlog\Agenda\Publico::render_evento( (int) get_queried_object_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML montado com escape em Vista\* ?>
</main>
<?php
get_footer();
