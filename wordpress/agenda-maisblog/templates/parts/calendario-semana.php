<?php
/**
 * Grade semanal (7 colunas no desktop; dias empilhados no celular). Variáveis: $dados (Calendario::semana), $f, $cidade.
 */
use MaisBlog\Agenda\Vista\CalendarioVista;
use MaisBlog\Agenda\Vista\Formato;

defined( 'ABSPATH' ) || exit;

$base   = CalendarioVista::base( $f );
$nav    = static fn( string $dia ): string => Formato::url_lista( $cidade, $base + [ 'visao' => 'semana', 'semana' => $dia ] );
$de     = $dados['dias'][0]['data'];
$ate    = $dados['dias'][6]['data'];
$titulo = sprintf( /* translators: 1: dia inicial (dd/mm), 2: dia final (dd/mm) */ __( 'Semana de %1$s a %2$s', 'agenda-maisblog' ), substr( Formato::dia_curto( $de ), 5, 5 ), substr( Formato::dia_curto( $ate ), 5, 5 ) );
?>
<div class="agenda__mes-topo">
	<?php if ( '' !== $dados['anterior'] ) : ?>
		<a class="agenda__nav" rel="nofollow" href="<?php echo esc_url( $nav( $dados['anterior'] ) ); ?>" aria-label="<?php esc_attr_e( 'Semana anterior', 'agenda-maisblog' ); ?>">&lsaquo;</a>
	<?php else : ?>
		<span class="agenda__nav agenda__nav--off" aria-hidden="true">&lsaquo;</span>
	<?php endif; ?>
	<h2 class="agenda__mes-titulo"><?php echo esc_html( $titulo ); ?></h2>
	<?php if ( '' !== $dados['proximo'] ) : ?>
		<a class="agenda__nav" rel="nofollow" href="<?php echo esc_url( $nav( $dados['proximo'] ) ); ?>" aria-label="<?php esc_attr_e( 'Próxima semana', 'agenda-maisblog' ); ?>">&rsaquo;</a>
	<?php else : ?>
		<span class="agenda__nav agenda__nav--off" aria-hidden="true">&rsaquo;</span>
	<?php endif; ?>
</div>
<?php if ( $dados['cortado'] ) : ?>
	<p class="agenda__aviso-corte" role="status"><?php esc_html_e( 'Mostrando parte dos eventos; use os filtros para ver o resto.', 'agenda-maisblog' ); ?></p>
<?php endif; ?>
<div class="agenda__semana-colunas">
	<?php foreach ( $dados['dias'] as $dia ) : ?>
		<section class="agenda__col<?php echo $dia['hoje'] ? ' agenda__col--hoje' : ''; ?>">
			<h3><a href="<?php echo esc_url( CalendarioVista::link_do_dia( $cidade, $f, $dia['data'] ) ); ?>"<?php echo $dia['hoje'] ? ' aria-current="date"' : ''; ?>><?php echo esc_html( Formato::dia_semana_curto( $dia['data'] ) . ', ' . Formato::dia_do_mes( $dia['data'] ) ); ?></a></h3>
			<?php if ( $dia['itens'] ) : ?>
				<?php foreach ( $dia['itens'] as $item ) : ?>
					<?php echo Formato::parte( 'calendario-evento', [ 'item' => $item ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- parte escapa. ?>
				<?php endforeach; ?>
			<?php else : ?>
				<p class="agenda__col-vazio"><?php esc_html_e( 'Sem eventos', 'agenda-maisblog' ); ?></p>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>
</div>
