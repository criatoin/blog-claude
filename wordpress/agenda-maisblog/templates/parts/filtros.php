<?php
/**
 * Abas de cidade, barra de ferramentas (visões + botão "Filtros"), chips dos filtros ativos e o painel de filtros
 * (formulário GET). O painel nunca vem aberto do servidor: no celular, com JS, vira uma folha que sobe de baixo;
 * sem JS (ou no computador) o formulário fica sempre visível.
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

/** Link da lista sem os parâmetros $chaves (os outros filtros ficam). */
$sem      = static fn( array $chaves ): string => Formato::url_lista( $cidade, array_diff_key( $mantidos, array_flip( $chaves ) ) );
/** "10 de dez" (sem zero à esquerda). */
$dia_mes  = static fn( string $d ): string => (int) Formato::dia_do_mes( $d ) . ' de ' . Formato::mes_curto( $d );

// Um chip por filtro ativo (a cidade não conta: já está nas abas). O selo do botão usa esta mesma lista.
$chips   = [];
$de      = (string) ( $f['de'] ?? '' );
$ate     = (string) ( $f['ate'] ?? '' );
$periodo = (string) ( $f['periodo'] ?? '' );
$intervalo = ! $em_grade && 'intervalo' === $periodo && ( '' !== $de || '' !== $ate );
if ( $intervalo ) {
	if ( '' !== $de && $de === $ate ) {
		$dsem  = Formato::dia_semana_curto( $de );
		$texto = mb_strtoupper( mb_substr( $dsem, 0, 1 ) ) . mb_substr( $dsem, 1 ) . ', ' . $dia_mes( $de );
	} elseif ( '' !== $de && '' !== $ate ) {
		$texto = substr( $de, 0, 7 ) === substr( $ate, 0, 7 )
			? (int) Formato::dia_do_mes( $de ) . ' a ' . $dia_mes( $ate )
			: $dia_mes( $de ) . ' a ' . $dia_mes( $ate );
	} elseif ( '' !== $de ) {
		/* translators: %s: data, ex.: 10 de dez */
		$texto = sprintf( __( 'A partir de %s', 'agenda-maisblog' ), $dia_mes( $de ) );
	} else {
		/* translators: %s: data, ex.: 10 de dez */
		$texto = sprintf( __( 'Até %s', 'agenda-maisblog' ), $dia_mes( $ate ) );
	}
	$chips[] = [ $texto, $sem( [ 'periodo', 'de', 'ate' ] ) ];
} elseif ( ! $em_grade && 'proximos' !== $periodo && isset( $periodos[ $periodo ] ) ) {
	$chips[] = [ $periodos[ $periodo ], $sem( [ 'periodo' ] ) ];
}
if ( '' !== (string) ( $f['categoria'] ?? '' ) ) {
	$nome_cat = (string) $f['categoria'];
	foreach ( $cats as $c ) {
		if ( $c->slug === $f['categoria'] ) {
			$nome_cat = $c->name;
		}
	}
	$chips[] = [ $nome_cat, $sem( [ 'categoria' ] ) ];
}
if ( '' !== (string) ( $f['preco'] ?? '' ) && isset( $precos[ $f['preco'] ] ) ) {
	$chips[] = [ $precos[ $f['preco'] ], $sem( [ 'preco' ] ) ];
}
if ( '' !== trim( (string) ( $f['q'] ?? '' ) ) ) {
	$chips[] = [ '“' . trim( (string) $f['q'] ) . '”', $sem( [ 'q' ] ) ];
}
$ativos = count( $chips );
$abas   = [ '' => __( 'Todas as cidades', 'agenda-maisblog' ) ] + Tipos::CIDADES;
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
<button type="button" class="agenda__filtros-botao" aria-controls="agenda-filtros" aria-expanded="false"><svg class="agenda__filtros-icone" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3 4h18l-7 8.5V20l-4-2v-5.5z"/></svg><?php esc_html_e( 'Filtros', 'agenda-maisblog' ); ?><?php if ( $ativos > 0 ) : ?><span class="agenda__filtros-selo"><?php echo esc_html( (string) $ativos ); ?><span class="agenda__so-leitor"> <?php echo esc_html( _n( 'ativo', 'ativos', $ativos, 'agenda-maisblog' ) ); ?></span></span><?php endif; ?></button>
</div>

<div class="agenda__filtros-caixa" id="agenda-filtros">
	<div class="agenda__filtros-topo">
		<h2 class="agenda__filtros-titulo" id="agenda-filtros-titulo"><?php esc_html_e( 'Filtros', 'agenda-maisblog' ); ?></h2>
		<button type="button" class="agenda__filtros-fechar" aria-label="<?php esc_attr_e( 'Fechar filtros', 'agenda-maisblog' ); ?>"><span aria-hidden="true">×</span></button>
	</div>
<form class="agenda__filtros" method="get" action="<?php echo esc_url( Formato::url_lista( $cidade ) ); ?>">
	<?php foreach ( [ 'visao', 'mes', 'semana' ] as $oculto ) : ?>
		<?php if ( ! empty( $f[ $oculto ] ) && ! ( 'visao' === $oculto && 'lista' === $f[ $oculto ] ) ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $oculto ); ?>" value="<?php echo esc_attr( (string) $f[ $oculto ] ); ?>">
		<?php endif; ?>
	<?php endforeach; ?>
	<?php if ( $intervalo ) : // mantém o dia/período escolhido na faixa ao aplicar os outros filtros. ?>
		<?php foreach ( [ 'de' => $de, 'ate' => $ate ] as $nome_campo => $valor_campo ) : ?>
			<?php if ( '' !== $valor_campo ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $nome_campo ); ?>" value="<?php echo esc_attr( $valor_campo ); ?>">
			<?php endif; ?>
		<?php endforeach; ?>
	<?php endif; ?>
	<?php if ( ! $em_grade ) : ?>
	<p>
		<label for="agenda-periodo"><?php esc_html_e( 'Quando', 'agenda-maisblog' ); ?></label>
		<select id="agenda-periodo" name="periodo">
			<?php foreach ( $periodos as $valor => $rotulo ) : ?>
				<option value="<?php echo esc_attr( $valor ); ?>" <?php selected( $intervalo ? '' : ( $f['periodo'] ?? 'proximos' ), $valor ); ?>><?php echo esc_html( $rotulo ); ?></option>
			<?php endforeach; ?>
			<?php if ( $intervalo ) : ?>
				<option value="intervalo" selected="selected"><?php echo esc_html( '' !== $de && $de === $ate ? __( 'Dia escolhido', 'agenda-maisblog' ) : __( 'Período escolhido', 'agenda-maisblog' ) ); ?></option>
			<?php endif; ?>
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
	<p class="agenda__filtros-acoes"><button type="submit" class="agenda__filtros-aplicar"><span class="agenda__rot-celular"><?php esc_html_e( 'Ver eventos', 'agenda-maisblog' ); ?></span><span class="agenda__rot-tela"><?php esc_html_e( 'Aplicar', 'agenda-maisblog' ); ?></span></button>
		<?php if ( $ativos > 0 ) : ?>
			<a class="agenda__filtros-limpar" href="<?php echo esc_url( Formato::url_lista( $cidade ) ); ?>"><?php esc_html_e( 'Limpar', 'agenda-maisblog' ); ?></a>
		<?php endif; ?>
	</p>
</form>
</div>

<?php if ( $ativos > 0 ) : ?>
<ul class="agenda__chips" aria-label="<?php esc_attr_e( 'Filtros ativos', 'agenda-maisblog' ); ?>">
	<?php foreach ( $chips as [ $texto_chip, $remover_chip ] ) : ?>
		<li class="agenda__chip"><span class="agenda__chip-texto"><?php echo esc_html( $texto_chip ); ?></span><a class="agenda__chip-x" href="<?php echo esc_url( $remover_chip ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: filtro */ __( 'Remover filtro: %s', 'agenda-maisblog' ), $texto_chip ) ); ?>"><span aria-hidden="true">×</span></a></li>
	<?php endforeach; ?>
	<li class="agenda__chips-fim"><a class="agenda__chips-limpar" href="<?php echo esc_url( Formato::url_lista( $cidade ) ); ?>"><?php esc_html_e( 'Limpar tudo', 'agenda-maisblog' ); ?></a></li>
</ul>
<?php endif; ?>
