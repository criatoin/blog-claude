<?php
/**
 * Template da lista pública da agenda (/agenda/ e /agenda/<cidade>/).
 */
defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="agenda" class="agenda agenda--lista">
	<?php echo \MaisBlog\Agenda\Publico::render_lista( \MaisBlog\Agenda\Publico::filtros_atuais() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML montado com escape em Vista\* ?>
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
