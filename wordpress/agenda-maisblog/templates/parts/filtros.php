<?php
/**
 * Abas de cidade, alternador de visões e botão "Filtrar" (caixa recolhível com o formulário GET).
 * Variáveis: $f (filtros atuais), $cidade (slug|null).
 */
use MaisBlog\Agenda\Tipos;
use MaisBlog\Agenda\Vista\Formato;

defined( 'ABSPATH' ) || exit;

$periodos = [
	'proximos'      => __( 'Próximos', 'agenda-maisblog' ),
	'hoje'          => __( 'Hoje', 'agenda-maisblog' ),
	'fim-de-semana' => __( 'Fim de semana', 'agenda-maisblog' ),
	'semana'        => __( 'Esta semana', 'agenda-maisblog' ),
	'mes'           => __( 'Este mês', 'agenda-maisblog' ),
];
$precos   = [
	''         => __( 'Todos', 'agenda-maisblog' ),
	'gratuito' => __( 'Gratuitos', 'agenda-maisblog' ),
	'pago'     => __( 'Pagos', 'agenda-maisblog' ),
];
$cats     = get_terms( [ 'taxonomy' => 'agenda_categoria', 'hide_empty' => false, 'orderby' => 'name' ] );
$cats     = is_array( $cats ) ? $cats : [];

$em_grade = in_array( $f['visao'] ?? 'lista', [ 'mes', 'semana' ], true ); // o período não vale nas grades (a grade tem o seu).
$mantidos = array_diff_key( $f, [ 'cidade' => 1, 'pagina' => 1 ] );
$ativos   = 0; // cidade não conta: já está nas abas.
if ( ! $em_grade && '' !== (string) ( $f['periodo'] ?? '' ) && 'proximos' !== $f['periodo'] ) {
	$ativos++;
}
foreach ( [ 'categoria', 'preco' ] as $chave ) {
	if ( '' !== (string) ( $f[ $chave ] ?? '' ) ) {
		$ativos++;
	}
}
if ( '' !== trim( (string) ( $f['q'] ?? '' ) ) ) {
	$ativos++;
}
$abas     = [ '' => __( 'Todas as cidades', 'agenda-maisblog' ) ] + Tipos::CIDADES;
?>
<nav class="agenda__cidades" aria-label="<?php esc_attr_e( 'Cidades', 'agenda-maisblog' ); ?>">
	<ul>
		<?php foreach ( $abas as $slug => $nome ) : ?>
			<?php $atual = ( (string) $cidade === (string) $slug ); ?>
			<li><a href="<?php echo esc_url( Formato::url_lista( '' === $slug ? null : $slug, $mantidos ) ); ?>"<?php echo $atual ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $nome ); ?></a></li>
		<?php endforeach; ?>
	</ul>
</nav>

<div class="agenda__ferramentas">
<?php echo Formato::parte( 'visoes', [ 'f' => $f, 'cidade' => $cidade ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<details class="agenda__filtros-caixa"<?php echo $ativos > 0 ? ' open' : ''; ?>>
<summary class="agenda__filtros-botao"><svg class="agenda__filtros-icone" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3 4h18l-7 8.5V20l-4-2v-5.5z"/></svg><?php echo esc_html( $ativos > 0 ? sprintf( /* translators: %d: filtros ativos */ __( 'Filtrar (%d)', 'agenda-maisblog' ), $ativos ) : __( 'Filtrar', 'agenda-maisblog' ) ); ?></summary>
<form class="agenda__filtros" method="get" action="<?php echo esc_url( Formato::url_lista( $cidade ) ); ?>">
	<?php foreach ( [ 'visao', 'mes', 'semana' ] as $oculto ) : ?>
		<?php if ( ! empty( $f[ $oculto ] ) && ! ( 'visao' === $oculto && 'lista' === $f[ $oculto ] ) ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $oculto ); ?>" value="<?php echo esc_attr( (string) $f[ $oculto ] ); ?>">
		<?php endif; ?>
	<?php endforeach; ?>
	<?php if ( ! $em_grade ) : ?>
	<p>
		<label for="agenda-periodo"><?php esc_html_e( 'Quando', 'agenda-maisblog' ); ?></label>
		<select id="agenda-periodo" name="periodo">
			<?php foreach ( $periodos as $valor => $rotulo ) : ?>
				<option value="<?php echo esc_attr( $valor ); ?>" <?php selected( $f['periodo'] ?? 'proximos', $valor ); ?>><?php echo esc_html( $rotulo ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<?php endif; ?>
	<p>
		<label for="agenda-categoria"><?php esc_html_e( 'Categoria', 'agenda-maisblog' ); ?></label>
		<select id="agenda-categoria" name="categoria">
			<option value=""><?php esc_html_e( 'Todas', 'agenda-maisblog' ); ?></option>
			<?php foreach ( $cats as $c ) : ?>
				<option value="<?php echo esc_attr( $c->slug ); ?>" <?php selected( $f['categoria'] ?? '', $c->slug ); ?>><?php echo esc_html( $c->name ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<p>
		<label for="agenda-preco"><?php esc_html_e( 'Preço', 'agenda-maisblog' ); ?></label>
		<select id="agenda-preco" name="preco">
			<?php foreach ( $precos as $valor => $rotulo ) : ?>
				<option value="<?php echo esc_attr( $valor ); ?>" <?php selected( $f['preco'] ?? '', $valor ); ?>><?php echo esc_html( $rotulo ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<p>
		<label for="agenda-q"><?php esc_html_e( 'Buscar', 'agenda-maisblog' ); ?></label>
		<input id="agenda-q" type="search" name="q" maxlength="100" value="<?php echo esc_attr( $f['q'] ?? '' ); ?>">
	</p>
	<p class="agenda__filtros-acoes"><button type="submit"><?php esc_html_e( 'Filtrar', 'agenda-maisblog' ); ?></button>
		<?php if ( $ativos > 0 ) : ?>
			<a class="agenda__filtros-limpar" href="<?php echo esc_url( Formato::url_lista( $cidade ) ); ?>"><?php esc_html_e( 'Limpar', 'agenda-maisblog' ); ?></a>
		<?php endif; ?>
	</p>
</form>
</details>
</div>
