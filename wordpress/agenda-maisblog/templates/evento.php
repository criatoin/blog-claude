<?php
/**
 * Template da página do evento (/agenda/evento/<slug>/).
 */
defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="agenda" class="agenda agenda--evento">
	<?php echo \MaisBlog\Agenda\Publico::render_evento( (int) get_queried_object_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML montado com escape em Vista\* ?>
	<?php
	// Rodapé TOIN discreto (plugin +blog Banners). Sem dependência dura: sem o plugin ativo nada aparece.
	if ( shortcode_exists( 'maisblog_banner' ) ) {
		$agenda_anuncio = do_shortcode( '[maisblog_banner slot="agenda" grupo="toin" formato="rodape"]' );
		if ( '' !== $agenda_anuncio ) {
			echo '<div class="agenda__anuncio">' . $agenda_anuncio . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML do plugin maisblog-banners
		}
	}
	?>
</main>
<?php
get_footer();
