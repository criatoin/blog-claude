<?php
/**
 * Faixa dos próximos 7 dias (toque escolhe o dia). Variáveis: $f (filtros atuais), $cidade (slug|null), $hoje (Y-m-d).
 */
use MaisBlog\Agenda\Vista\Formato;

defined( 'ABSPATH' ) || exit;

$base   = array_diff_key( $f, [ 'cidade' => 1, 'pagina' => 1, 'periodo' => 1, 'de' => 1, 'ate' => 1 ] );
$inicio = \DateTimeImmutable::createFromFormat( '!Y-m-d', $hoje );
if ( ! $inicio ) {
	return;
}
$escolhido = ( 'intervalo' === ( $f['periodo'] ?? '' ) && isset( $f['de'], $f['ate'] ) && $f['de'] === $f['ate'] ) ? $f['de'] : '';
?>
<nav class="agenda__semana" aria-label="<?php esc_attr_e( 'Dias da semana', 'agenda-maisblog' ); ?>">
	<?php for ( $i = 0; $i < 7; $i++ ) : ?>
		<?php
		$dia  = $inicio->modify( '+' . $i . ' days' )->format( 'Y-m-d' );
		$link = Formato::url_lista( $cidade, $base + [ 'periodo' => 'intervalo', 'de' => $dia, 'ate' => $dia ] );
		?>
		<a class="agenda__semana-dia<?php echo 0 === $i ? ' agenda__semana-dia--hoje' : ''; ?>" href="<?php echo esc_url( $link ); ?>"<?php echo $dia === $escolhido ? ' aria-current="date"' : ''; ?>>
			<small><?php echo esc_html( 0 === $i ? __( 'hoje', 'agenda-maisblog' ) : Formato::dia_semana_curto( $dia ) ); ?></small>
			<strong><?php echo esc_html( Formato::dia_do_mes( $dia ) ); ?></strong>
		</a>
	<?php endfor; ?>
</nav>
