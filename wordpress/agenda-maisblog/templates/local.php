<?php
/**
 * Template da página do local (/agenda/local/<slug>/).
 */
defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="agenda" class="agenda agenda--local">
	<?php echo \MaisBlog\Agenda\Publico::render_local( (int) get_queried_object_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML montado com escape em Vista\* ?>
</main>
<?php
get_footer();
