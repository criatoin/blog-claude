<?php
namespace MaisBlog\Agenda;

use MaisBlog\Agenda\Vista\EventoVista;
use MaisBlog\Agenda\Vista\Formato;
use MaisBlog\Agenda\Vista\ListaVista;
use MaisBlog\Agenda\Vista\LocalVista;

defined( 'ABSPATH' ) || exit;

/**
 * Telas públicas: rotas, guardas de visibilidade, templates e título.
 * A renderização fica em Vista\*; toda leitura de eventos passa por Consulta.
 * Também registra as três páginas da comunidade (/agenda/entrar|enviar|meus-eventos); o conteúdo e a
 * proteção delas ficam em Comunidade\Paginas.
 */
final class Publico {

	private const PERIODOS = [ 'proximos', 'hoje', 'fim-de-semana', 'semana', 'mes', 'intervalo' ];

	/** Regra da lista geral (chave de rewrite, como o WP a guarda e a reporta em $wp->matched_rule). */
	public const REGRA_LISTA = '^agenda/?$';

	/** Regra das páginas da comunidade (login, envio, meus eventos). */
	public const REGRA_COMUNIDADE = '^agenda/(entrar|enviar|meus-eventos)/?$';

	/** Regra do arquivo .ics do evento (/agenda/evento/<slug>/ics/). */
	public const REGRA_ICS = '^agenda/evento/([^/]+)/ics/?$';

	/** Página pública e estática "Como divulgar" (cacheável, indexável; não é página da comunidade). */
	public const REGRA_DIVULGAR = '^agenda/como-divulgar/?$';

	public const PAGINA_DIVULGAR = 'como-divulgar';

	public const PAGINAS_COMUNIDADE = [ 'entrar', 'enviar', 'meus-eventos' ];

	public static function iniciar(): void {
		add_action( 'init', [ self::class, 'registrar_rotas' ], 20 );
		add_filter( 'request', [ self::class, 'sanear_requisicao' ] );
		add_filter( 'query_vars', [ self::class, 'query_vars' ] );
		add_filter( 'posts_pre_query', [ self::class, 'pular_consulta_principal' ], 10, 2 );
		add_action( 'parse_query', [ self::class, 'ajustar_flags_da_lista' ] );
		add_filter( 'pre_handle_404', [ self::class, 'sem_404_na_lista' ], 10, 2 );
		add_filter( 'body_class', [ self::class, 'classes_do_corpo' ] );
		add_filter( 'wp_insert_post_data', [ self::class, 'zerar_senha' ] );
		add_filter( 'oembed_request_post_id', [ self::class, 'oembed_so_visivel' ] );
		add_action( 'template_redirect', [ self::class, 'bloquear_listagem_nativa' ], 1 );
		add_action( 'template_redirect', [ self::class, 'redirecionar_cidade' ], 1 );
		add_action( 'template_redirect', [ self::class, 'redirecionar_local_mesclado' ], 1 );
		add_action( 'template_redirect', [ self::class, 'bloquear_nao_publicado' ], 2 );
		add_action( 'template_redirect', [ self::class, 'entregar_ics' ], 3 );
		add_filter( 'template_include', [ self::class, 'template' ] );
		add_filter( 'pre_get_document_title', [ self::class, 'titulo' ] );
		add_action( 'wp_enqueue_scripts', [ self::class, 'enfileirar' ] );
		add_action( 'wp_head', [ self::class, 'meta_divulgar' ], 5 );
	}

	// --- Rotas -------------------------------------------------------------

	/** Regra da lista de uma cidade (as cidades são fixas). */
	public static function regra_cidade(): string {
		$cidades = implode( '|', array_map( 'preg_quote', array_keys( Tipos::CIDADES ) ) );
		return '^agenda/(' . $cidades . ')/?$';
	}

	public static function registrar_rotas(): void {
		add_rewrite_rule( self::REGRA_LISTA, 'index.php?agenda_pagina=lista', 'top' );
		add_rewrite_rule( self::regra_cidade(), 'index.php?agenda_pagina=lista&agenda_cidade=$matches[1]', 'top' );
		add_rewrite_rule( self::REGRA_COMUNIDADE, 'index.php?agenda_pagina=$matches[1]', 'top' );
		add_rewrite_rule( self::REGRA_DIVULGAR, 'index.php?agenda_pagina=como-divulgar', 'top' );
		add_rewrite_rule( self::REGRA_ICS, 'index.php?agenda_evento=$matches[1]&agenda_ics=1', 'top' );
	}

	/**
	 * `agenda_pagina`/`agenda_cidade` são variáveis internas das nossas rotas: vindas da query string
	 * (ou de qualquer outra URL) sequestrariam a página real. Só valem quando a regra casada é uma das nossas;
	 * a cidade é sempre a do caminho (a query string tem prioridade no núcleo, então é recalculada).
	 *
	 * @param array $vars Variáveis de consulta já resolvidas.
	 */
	public static function sanear_requisicao( $vars ) {
		if ( ! is_array( $vars ) || ( ! isset( $vars['agenda_pagina'] ) && ! isset( $vars['agenda_cidade'] ) && ! isset( $vars['agenda_ics'] ) ) ) {
			return $vars;
		}
		global $wp;
		$regra = isset( $wp->matched_rule ) ? (string) $wp->matched_rule : '';
		unset( $vars['agenda_pagina'], $vars['agenda_cidade'], $vars['agenda_ics'] );
		if ( self::REGRA_ICS === $regra ) {
			$vars['agenda_ics'] = '1'; // só a rota própria liga a entrega do .ics.
		}
		if ( self::REGRA_LISTA === $regra ) {
			$vars['agenda_pagina'] = 'lista';
		} elseif ( self::REGRA_DIVULGAR === $regra ) {
			$vars['agenda_pagina'] = self::PAGINA_DIVULGAR;
		} elseif ( self::REGRA_COMUNIDADE === $regra && preg_match( '#^agenda/(entrar|enviar|meus-eventos)/?$#', (string) ( $wp->request ?? '' ), $m ) ) {
			$vars['agenda_pagina'] = $m[1];
		} elseif ( self::regra_cidade() === $regra && preg_match( '#^agenda/([^/]+)/?$#', (string) ( $wp->request ?? '' ), $m ) && isset( Tipos::CIDADES[ $m[1] ] ) ) {
			$vars['agenda_pagina'] = 'lista';
			$vars['agenda_cidade'] = $m[1];
		}
		return $vars;
	}

	public static function query_vars( array $vars ): array {
		return array_merge( $vars, [ 'agenda_pagina', 'agenda_cidade', 'agenda_ics' ] );
	}

	/** As rotas da agenda (lista e comunidade) não são a home do blog: sem is_home/is_front_page, sem classes `home blog`. */
	public static function ajustar_flags_da_lista( $query ): void {
		if ( $query instanceof \WP_Query && $query->is_main_query() && self::e_pagina_agenda( $query ) ) {
			$query->is_home    = false;
			$query->is_archive = false;
			$query->is_page    = false;
		}
	}

	public static function sem_404_na_lista( $preempt, $wp_query ) {
		return ( $wp_query instanceof \WP_Query && self::e_pagina_agenda( $wp_query ) ) ? true : $preempt;
	}

	public static function classes_do_corpo( $classes ): array {
		$classes = (array) $classes;
		if ( self::e_lista() ) {
			$classes   = array_values( array_diff( $classes, [ 'home', 'blog' ] ) );
			$classes[] = 'agenda-lista';
			$cidade    = (string) get_query_var( 'agenda_cidade' );
			if ( isset( Tipos::CIDADES[ $cidade ] ) ) {
				$classes[] = 'agenda-cidade-' . $cidade;
			}
		}
		return $classes;
	}

	// --- Vazamento pelo núcleo do WP ---------------------------------------

	/**
	 * Eventos e locais nunca têm senha: a proteção por senha do WP seria um caminho paralelo
	 * à visibilidade decidida por Consulta. Consulta/evento_visivel mantêm a checagem por segurança.
	 */
	public static function zerar_senha( $dados ) {
		if ( is_array( $dados ) && in_array( $dados['post_type'] ?? '', [ 'agenda_evento', 'agenda_local' ], true ) ) {
			$dados['post_password'] = '';
		}
		return $dados;
	}

	public static function local_visivel( int $id ): bool {
		$post = $id > 0 ? get_post( $id ) : null;
		return $post && 'agenda_local' === $post->post_type && 'publish' === $post->post_status && '' === (string) $post->post_password && ! get_post_meta( $id, '_agenda_mesclado_em', true );
	}

	/** oEmbed só resolve evento/local visível ao público (senão devolveria título e capa). */
	public static function oembed_so_visivel( $post_id ) {
		$post = is_numeric( $post_id ) && (int) $post_id > 0 ? get_post( (int) $post_id ) : null;
		if ( ! $post ) {
			return $post_id;
		}
		if ( 'agenda_evento' === $post->post_type ) {
			return Consulta::evento_visivel( $post->ID ) ? $post_id : 0;
		}
		if ( 'agenda_local' === $post->post_type ) {
			return self::local_visivel( $post->ID ) ? $post_id : 0;
		}
		return $post_id;
	}

	/** Listagens nativas (arquivo do tipo, ?post_type=, busca, feed, taxonomias) dão 404: só Consulta lista. */
	public static function bloquear_listagem_nativa(): void {
		if ( self::e_lista() || is_singular( [ 'agenda_evento', 'agenda_local' ] ) || is_404() ) {
			return;
		}
		$tipos = array_intersect( (array) get_query_var( 'post_type' ), [ 'agenda_evento', 'agenda_local' ] );
		if ( ! $tipos && ! is_post_type_archive( [ 'agenda_evento', 'agenda_local' ] ) && ! is_tax( [ 'agenda_cidade', 'agenda_categoria' ] ) ) {
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		$wp_query->posts         = [];
		$wp_query->post          = null;
		$wp_query->post_count    = 0;
		$wp_query->found_posts   = 0;
		$wp_query->max_num_pages = 0;
		status_header( 404 );
		nocache_headers();
		do_action( 'agenda_maisblog_sem_cache' );
	}

	public static function e_divulgar(): bool {
		return self::PAGINA_DIVULGAR === get_query_var( 'agenda_pagina' );
	}

	/** Texto da meta description da página "Como divulgar". */
	public static function descricao_divulgar(): string {
		return __( 'Divulgar evento gratuito na agenda do +blog é grátis. Evento pago custa 1 ingresso inteira; destaque no topo da agenda, 2 ou 3. Ex.: ingresso de R$ 40 → R$ 40, R$ 80 ou R$ 120.', 'agenda-maisblog' );
	}

	/** Título da página "Como divulgar" (com o sufixo do site). */
	public static function titulo_divulgar(): string {
		return __( 'Como divulgar seu evento — Agenda — +blog', 'agenda-maisblog' );
	}

	/** Meta description da página "Como divulgar". */
	public static function meta_divulgar(): void {
		if ( self::e_divulgar() && ! is_404() ) {
			echo '<meta name="description" content="' . esc_attr( self::descricao_divulgar() ) . '">' . "\n";
		}
	}

	public static function e_lista(): bool {
		return 'lista' === get_query_var( 'agenda_pagina' );
	}

	/** Alguma rota própria da agenda (a lista ou uma página da comunidade)? Sem argumento, usa a consulta global. */
	public static function e_pagina_agenda( ?\WP_Query $q = null ): bool {
		$pagina = $q ? $q->get( 'agenda_pagina' ) : get_query_var( 'agenda_pagina' );
		return 'lista' === $pagina || self::PAGINA_DIVULGAR === $pagina || '' !== self::pagina_comunidade( $q );
	}

	/** Página da comunidade da consulta (entrar/enviar/meus-eventos) ou ''. Única checagem da lista branca. */
	public static function pagina_comunidade( ?\WP_Query $q = null ): string {
		$pagina = $q ? $q->get( 'agenda_pagina' ) : get_query_var( 'agenda_pagina' );
		return is_string( $pagina ) && in_array( $pagina, self::PAGINAS_COMUNIDADE, true ) ? $pagina : '';
	}

	/** As rotas da agenda não usam a consulta principal do WP (só Consulta): evita rodar um SQL inútil de posts. */
	public static function pular_consulta_principal( $posts, $query ) {
		if ( $query instanceof \WP_Query && $query->is_main_query() && self::e_pagina_agenda( $query ) ) {
			$query->found_posts   = 0;
			$query->max_num_pages = 0;
			return [];
		}
		return $posts;
	}

	/**
	 * /agenda/evento/<slug>/ics/: entrega o arquivo de calendário. Evento não público, cancelado ou sem data futura
	 * responde o mesmo 404 do tema que um evento inexistente.
	 */
	public static function entregar_ics(): void {
		if ( '1' !== (string) get_query_var( 'agenda_ics' ) || is_404() ) {
			return;
		}
		$id  = is_singular( 'agenda_evento' ) ? (int) get_queried_object_id() : 0;
		$ics = $id > 0 ? Ics::evento( $id, new \DateTimeImmutable( 'now', wp_timezone() ) ) : null;
		if ( null === $ics ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			do_action( 'agenda_maisblog_sem_cache' );
			return;
		}
		do_action( 'agenda_maisblog_sem_cache' ); // arquivo gerado na hora: nunca em cache de página
		foreach ( Ics::cabecalhos( $id ) as $nome => $valor ) {
			header( $nome . ': ' . $valor );
		}
		echo $ics; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- arquivo .ics montado e escapado em Ics (não é HTML).
		exit;
	}

	// --- Filtros da requisição ---------------------------------------------

	/**
	 * Reduz o GET a filtros seguros para Consulta. Não-escalares são ignorados.
	 *
	 * @param array       $get              Normalmente $_GET.
	 * @param string|null $cidade_do_caminho Slug vindo da rota (tem prioridade sobre ?cidade=).
	 */
	public static function filtros_da_requisicao( array $get, ?string $cidade_do_caminho ): array {
		$texto = static function ( string $chave ) use ( $get ): string {
			return isset( $get[ $chave ] ) && is_scalar( $get[ $chave ] ) ? trim( sanitize_text_field( wp_unslash( (string) $get[ $chave ] ) ) ) : ''; // $get chega cru ($_GET, com barras): unslash uma única vez.
		};

		$f = [];
		if ( in_array( $texto( 'periodo' ), self::PERIODOS, true ) ) {
			$f['periodo'] = $texto( 'periodo' );
		}
		foreach ( [ 'de', 'ate' ] as $k ) {
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $texto( $k ) ) ) {
				$f[ $k ] = $texto( $k );
			}
		}
		if ( in_array( $texto( 'preco' ), [ 'gratuito', 'pago' ], true ) ) {
			$f['preco'] = $texto( 'preco' );
		}
		$cat = sanitize_title( $texto( 'categoria' ) );
		if ( '' !== $cat && get_term_by( 'slug', $cat, 'agenda_categoria' ) ) {
			$f['categoria'] = $cat;
		}
		$q = trim( mb_substr( $texto( 'q' ), 0, 100 ) );
		if ( '' !== $q ) {
			$f['q'] = $q;
		}
		$cidade = $cidade_do_caminho ?? $texto( 'cidade' );
		if ( '' !== $cidade && isset( Tipos::CIDADES[ $cidade ] ) ) {
			$f['cidade'] = $cidade;
		}
		// Só dizem COMO mostrar (alternador e grades); nunca entram em Consulta.
		if ( in_array( $texto( 'visao' ), [ 'lista', 'mes', 'semana' ], true ) ) {
			$f['visao'] = $texto( 'visao' );
		}
		$mes = \DateTimeImmutable::createFromFormat( '!Y-m', $texto( 'mes' ) );
		if ( $mes && $mes->format( 'Y-m' ) === $texto( 'mes' ) ) {
			$f['mes'] = $texto( 'mes' );
		}
		$semana = \DateTimeImmutable::createFromFormat( '!Y-m-d', $texto( 'semana' ) );
		if ( $semana && $semana->format( 'Y-m-d' ) === $texto( 'semana' ) ) {
			$f['semana'] = $texto( 'semana' );
		}
		$f['pagina'] = min( 1000, max( 1, (int) $texto( 'pagina' ) ) );
		return $f;
	}

	// --- Render (testável) -------------------------------------------------

	public static function render_lista( array $f ): string {
		return ListaVista::render( $f );
	}

	public static function render_evento( int $id ): string {
		return EventoVista::render( $id );
	}

	public static function render_local( int $id ): string {
		return LocalVista::render( $id );
	}

	// --- Redirecionamentos e guardas ---------------------------------------

	/** ?cidade=<slug> na lista ⇒ 301 para /agenda/<slug>/ preservando os demais filtros. */
	public static function redirecionar_cidade(): void {
		if ( ! self::e_lista() || ! isset( $_GET['cidade'] ) || ! is_string( $_GET['cidade'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$slug = sanitize_title( wp_unslash( $_GET['cidade'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( Tipos::CIDADES[ $slug ] ) ) {
			return;
		}
		$f = self::filtros_da_requisicao( $_GET, $slug ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput
		wp_safe_redirect( Formato::url_lista( $slug, $f ), 301 );
		exit;
	}

	/** Local mesclado ⇒ 301 para o destino publicado (senão segue o 404 normal). */
	public static function redirecionar_local_mesclado(): void {
		$slug = get_query_var( 'agenda_local' );
		if ( ! is_string( $slug ) || '' === $slug ) {
			return;
		}
		$achados = get_posts( [ 'post_type' => 'agenda_local', 'name' => $slug, 'post_status' => array_values( array_diff( get_post_stati(), [ 'trash', 'auto-draft' ] ) ), 'numberposts' => 1 ] );
		$destino = $achados ? (int) get_post_meta( $achados[0]->ID, '_agenda_mesclado_em', true ) : 0;
		if ( $destino <= 0 ) {
			return;
		}
		$alvo = get_post( $destino );
		if ( $alvo && 'agenda_local' === $alvo->post_type && 'publish' === $alvo->post_status && '' === (string) $alvo->post_password && ! get_post_meta( $destino, '_agenda_mesclado_em', true ) ) {
			wp_safe_redirect( (string) get_permalink( $alvo ), 301 );
			exit;
		}
	}

	/** Visitante só vê evento/local publicado, sem senha e (local) não mesclado; quem edita pode pré-visualizar. */
	public static function bloquear_nao_publicado(): void {
		if ( is_singular( 'agenda_evento' ) ) {
			$id    = (int) get_queried_object_id();
			$pode  = Consulta::evento_visivel( $id );
		} elseif ( is_singular( 'agenda_local' ) ) {
			$id    = (int) get_queried_object_id();
			$pode  = self::local_visivel( $id );
		} else {
			return;
		}
		if ( $pode || current_user_can( 'edit_post', $id ) ) {
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		do_action( 'agenda_maisblog_sem_cache' );
	}

	// --- Template, título, CSS ---------------------------------------------

	private static function e_tela_publica(): bool {
		return ! is_404() && ( self::e_pagina_agenda() || is_singular( 'agenda_evento' ) || is_singular( 'agenda_local' ) );
	}

	public static function template( $original ) {
		if ( is_404() ) {
			return $original;
		}
		$arquivo = null;
		if ( self::e_lista() ) {
			$arquivo = 'agenda.php';
		} elseif ( self::e_divulgar() ) {
			$arquivo = 'divulgar.php';
		} elseif ( self::e_pagina_agenda() ) {
			$arquivo = 'comunidade.php';
		} elseif ( is_singular( 'agenda_evento' ) ) {
			$arquivo = 'evento.php';
		} elseif ( is_singular( 'agenda_local' ) ) {
			$arquivo = 'local.php';
		}
		return $arquivo ? AGENDA_MAISBLOG_DIR . 'templates/' . $arquivo : $original;
	}

	/** `pre_get_document_title` é impresso como veio (sem o esc_html do núcleo): escapa aqui. */
	public static function titulo( $titulo ) {
		if ( is_404() ) {
			return $titulo;
		}
		$limpo = static fn( string $t ): string => esc_html( wp_strip_all_tags( $t ) );
		if ( self::e_lista() ) {
			return $limpo( SeoPaginas::titulo_lista( (string) get_query_var( 'agenda_cidade' ) ) . ' — +blog' );
		}
		if ( self::e_divulgar() ) {
			return $limpo( self::titulo_divulgar() );
		}
		$pagina = self::pagina_comunidade();
		if ( '' !== $pagina ) {
			$nomes = [
				'entrar'       => __( 'Entrar', 'agenda-maisblog' ),
				'enviar'       => __( 'Enviar evento', 'agenda-maisblog' ),
				'meus-eventos' => __( 'Meus eventos', 'agenda-maisblog' ),
			];
			// translators: %s: nome da página (Entrar, Enviar evento, Meus eventos)
			return $limpo( sprintf( __( '%s — Agenda — +blog', 'agenda-maisblog' ), $nomes[ $pagina ] ) );
		}
		if ( is_singular( 'agenda_evento' ) ) {
			$id = (int) get_queried_object_id();
			// translators: %s: título SEO do evento (nome, cidade e dia)
			return $limpo( sprintf( __( '%s — Agenda — +blog', 'agenda-maisblog' ), Seo::titulo_evento( $id, new \DateTimeImmutable( 'now', wp_timezone() ) ) ) );
		}
		if ( is_singular( 'agenda_local' ) ) {
			// translators: %s: nome do local
			return $limpo( sprintf( __( '%s — Agenda — +blog', 'agenda-maisblog' ), wp_strip_all_tags( get_the_title( get_queried_object_id() ) ) ) );
		}
		return $titulo;
	}

	public static function enfileirar(): void {
		if ( ! self::e_tela_publica() ) {
			return;
		}
		$arquivo = AGENDA_MAISBLOG_DIR . 'assets/agenda.css';
		wp_enqueue_style( 'agenda-maisblog', AGENDA_MAISBLOG_URL . 'assets/agenda.css', [], file_exists( $arquivo ) ? (string) filemtime( $arquivo ) : AGENDA_MAISBLOG_VERSAO );
		if ( is_singular( 'agenda_evento' ) || self::e_lista() ) { // "Copiar link" (evento) e carrossel de destaques (lista): melhorias opcionais
			$agenda_js = AGENDA_MAISBLOG_DIR . 'assets/agenda.js';
			wp_enqueue_script( 'agenda-maisblog', AGENDA_MAISBLOG_URL . 'assets/agenda.js', [], file_exists( $agenda_js ) ? (string) filemtime( $agenda_js ) : AGENDA_MAISBLOG_VERSAO, true );
		}
		if ( 'enviar' === self::pagina_comunidade() ) { // melhoria opcional do formulário de envio: sem ela tudo funciona
			$js = AGENDA_MAISBLOG_DIR . 'assets/comunidade.js';
			wp_enqueue_script( 'agenda-maisblog-comunidade', AGENDA_MAISBLOG_URL . 'assets/comunidade.js', [], file_exists( $js ) ? (string) filemtime( $js ) : AGENDA_MAISBLOG_VERSAO, true );
		}
	}

	/** Filtros da requisição atual para os templates (cidade vem do caminho). */
	public static function filtros_atuais(): array {
		$cidade = (string) get_query_var( 'agenda_cidade' );
		return self::filtros_da_requisicao( $_GET, '' !== $cidade ? $cidade : null ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput
	}
}
