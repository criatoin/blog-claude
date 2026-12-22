<?php
/**
 * Alternador Lista · Mês · Semana (links, sem JavaScript). Variáveis: $f (filtros atuais), $cidade (slug|null).
 */
use MaisBlog\Agenda\Vista\Formato;

defined( 'ABSPATH' ) || exit;

$visoes = [
	'lista'  => __( 'Lista', 'agenda-maisblog' ),
	'mes'    => __( 'Mês', 'agenda-maisblog' ),
	'semana' => __( 'Semana', 'agenda-maisblog' ),
];
$atual  = $f['visao'] ?? 'lista';
$base   = array_diff_key( $f, [ 'cidade' => 1, 'pagina' => 1, 'visao' => 1 ] );
?>
<nav class="agenda__visoes" aria-label="<?php esc_attr_e( 'Modo de exibição', 'agenda-maisblog' ); ?>">
	<?php foreach ( $visoes as $chave => $rotulo ) : ?>
		<a class="agenda__visao" href="<?php echo esc_url( Formato::url_lista( $cidade, $base + [ 'visao' => $chave ] ) ); ?>"<?php echo $atual === $chave ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $rotulo ); ?></a>
	<?php endforeach; ?>
</nav>
