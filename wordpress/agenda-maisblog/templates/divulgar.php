<?php
/**
 * Template da página pública "Como divulgar" (/agenda/como-divulgar/).
 */
defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="agenda" class="agenda agenda--divulgar">
	<?php echo \MaisBlog\Agenda\Vista\DivulgarVista::render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML montado com escape em DivulgarVista ?>
</main>
<?php
get_footer();
