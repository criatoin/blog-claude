<?php
/**
 * Grade mensal (tabela acessível). Variáveis: $dados (Calendario::mes), $f, $cidade.
 */
use MaisBlog\Agenda\Vista\CalendarioVista;
use MaisBlog\Agenda\Vista\Formato;

defined( 'ABSPATH' ) || exit;

$base    = CalendarioVista::base( $f );
$ym      = substr( $dados['inicio'], 0, 7 );
$nav     = static fn( string $mes ): string => Formato::url_lista( $cidade, $base + [ 'visao' => 'mes', 'mes' => $mes ] );
$cabeca  = $dados['semanas'][0] ?? [];
$maximo  = 3;
?>
<div class="agenda__mes-topo">
	<?php if ( '' !== $dados['anterior'] ) : ?>
		<a class="agenda__nav" rel="nofollow" href="<?php echo esc_url( $nav( $dados['anterior'] ) ); ?>" aria-label="<?php esc_attr_e( 'Mês anterior', 'agenda-maisblog' ); ?>">&lsaquo;</a>
	<?php else : ?>
		<span class="agenda__nav agenda__nav--off" aria-hidden="true">&lsaquo;</span>
	<?php endif; ?>
	<h2 class="agenda__mes-titulo"><?php echo esc_html( Formato::mes_extenso( $ym ) ); ?></h2>
	<?php if ( '' !== $dados['proximo'] ) : ?>
		<a class="agenda__nav" rel="nofollow" href="<?php echo esc_url( $nav( $dados['proximo'] ) ); ?>" aria-label="<?php esc_attr_e( 'Próximo mês', 'agenda-maisblog' ); ?>">&rsaquo;</a>
	<?php else : ?>
		<span class="agenda__nav agenda__nav--off" aria-hidden="true">&rsaquo;</span>
	<?php endif; ?>
</div>
<?php if ( $dados['cortado'] ) : ?>
	<p class="agenda__aviso-corte" role="status"><?php esc_html_e( 'Mostrando parte dos eventos; use os filtros para ver o resto.', 'agenda-maisblog' ); ?></p>
<?php endif; ?>
<table class="agenda__grade">
	<caption class="agenda__grade-legenda"><?php echo esc_html( Formato::mes_extenso( $ym ) ); ?></caption>
	<thead>
		<tr>
			<?php foreach ( $cabeca as $dia ) : ?>
				<th scope="col"><?php echo esc_html( Formato::dia_semana_curto( $dia['data'] ) ); ?></th>
			<?php endforeach; ?>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $dados['semanas'] as $semana ) : ?>
			<tr>
				<?php foreach ( $semana as $dia ) : ?>
					<?php
					$classe = 'agenda__grade-dia' . ( $dia['do_mes'] ? '' : ' agenda__grade-dia--fora' ) . ( $dia['hoje'] ? ' agenda__grade-dia--hoje' : '' );
					$mais   = count( $dia['itens'] ) - $maximo;
					?>
					<td class="<?php echo esc_attr( $classe ); ?>">
						<a class="agenda__grade-num" href="<?php echo esc_url( CalendarioVista::link_do_dia( $cidade, $f, $dia['data'] ) ); ?>"<?php echo $dia['hoje'] ? ' aria-current="date"' : ''; ?>><?php echo esc_html( ltrim( Formato::dia_do_mes( $dia['data'] ), '0' ) ); ?></a>
						<?php foreach ( array_slice( $dia['itens'], 0, $maximo ) as $item ) : ?>
							<?php echo Formato::parte( 'calendario-evento', [ 'item' => $item ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- parte escapa. ?>
						<?php endforeach; ?>
						<?php if ( $mais > 0 ) : ?>
							<a class="agenda__grade-mais" href="<?php echo esc_url( CalendarioVista::link_do_dia( $cidade, $f, $dia['data'] ) ); ?>"><?php echo esc_html( sprintf( /* translators: %d: eventos além dos 3 mostrados */ __( '+%d mais', 'agenda-maisblog' ), $mais ) ); ?></a>
						<?php endif; ?>
					</td>
				<?php endforeach; ?>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
