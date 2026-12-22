<?php
namespace MaisBlog\Agenda;

use MaisBlog\Agenda\Admin\Configuracoes;
use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Vista\DivulgarVista;
use MaisBlog\Agenda\Vista\Formato;

defined( 'ABSPATH' ) || exit;

/**
 * SEO, GEO e AEO das páginas virtuais da agenda (/agenda/, /agenda/{cidade}/, /agenda/como-divulgar/), onde o AIOSEO
 * só imprime o canonical: title (via Publico::titulo), description, Open Graph, Twitter, JSON-LD (ItemList e FAQPage)
 * e robots. Também tira do SASWP os schemas de "página de contato/sobre" que ele cola nas páginas sem post.
 * Tudo por filtros e ganchos deste plugin: nenhuma opção do AIOSEO ou do SASWP é alterada.
 */
final class SeoPaginas {

	/** Máximo de itens do ItemList da lista. */
	public const ITENS_MAXIMOS = 20;

	public static function iniciar(): void {
		add_action( 'wp_head', [ self::class, 'imprimir_robots' ], 2 );
		add_action( 'wp_head', [ self::class, 'imprimir' ], 6 );
		add_filter( 'wp_robots', [ self::class, 'filtrar_robots' ] );
		// SASWP: nas páginas sem post, get_the_ID() é falso e "" == false casa com a página de contato/sobre sem configuração.
		add_filter( 'saswp_modify_about_page_ids', [ self::class, 'sem_pagina_virtual' ] );
		add_filter( 'saswp_modify_contact_page_ids', [ self::class, 'sem_pagina_virtual' ] );
		add_filter( 'saswp_modify_breadcrumb_output', [ self::class, 'migalhas_da_agenda' ] );
	}

	// --- Textos ----------------------------------------------------------------

	/** Título da lista (sem o sufixo do site). */
	public static function titulo_lista( string $cidade ): string {
		return isset( Tipos::CIDADES[ $cidade ] )
			? sprintf( /* translators: %s: cidade */ __( 'Agenda de %s: shows, teatro e eventos', 'agenda-maisblog' ), Tipos::CIDADES[ $cidade ] )
			: sprintf( /* translators: %s: nomes das cidades */ __( 'Agenda cultural de %s', 'agenda-maisblog' ), self::cidades_por_extenso() );
	}

	/** "Americana, Santa Bárbara d'Oeste e Nova Odessa". */
	public static function cidades_por_extenso(): string {
		$nomes = array_values( Tipos::CIDADES );
		$ultima = array_pop( $nomes );
		return ( $nomes ? implode( ', ', $nomes ) . ' ' . __( 'e', 'agenda-maisblog' ) . ' ' : '' ) . $ultima;
	}

	/** Description da lista (até 155 caracteres); com cidade, acrescenta quantos eventos há nos próximos 30 dias. */
	public static function descricao_lista( string $cidade, \DateTimeImmutable $agora ): string {
		if ( ! isset( Tipos::CIDADES[ $cidade ] ) ) {
			return Seo::cortar(
				sprintf( /* translators: %s: nomes das cidades */ __( 'Shows, teatro, feiras e eventos culturais em %s. Datas, locais e preços atualizados pela equipe do +blog.', 'agenda-maisblog' ), self::cidades_por_extenso() ),
				155
			);
		}
		$nome = Tipos::CIDADES[ $cidade ];
		$n    = self::eventos_nos_proximos_dias( $cidade, 30, $agora );
		$base = sprintf( /* translators: %s: cidade */ __( 'Shows, teatro, feiras e eventos culturais em %s. Datas, locais e preços atualizados pela equipe do +blog.', 'agenda-maisblog' ), $nome );
		if ( $n > 0 ) {
			$com_n = sprintf( /* translators: 1: quantidade de eventos, 2: cidade */ _n( '%1$d evento nos próximos 30 dias em %2$s. Datas, locais e preços atualizados pela equipe do +blog.', '%1$d eventos nos próximos 30 dias em %2$s. Datas, locais e preços atualizados pela equipe do +blog.', $n, 'agenda-maisblog' ), $n, $nome );
			return Seo::cortar( $com_n, 155 );
		}
		return Seo::cortar( $base, 155 );
	}

	/** Eventos distintos com data de hoje até daqui a $dias dias na cidade. */
	private static function eventos_nos_proximos_dias( string $cidade, int $dias, \DateTimeImmutable $agora ): int {
		$agora = $agora->setTimezone( wp_timezone() );
		$r     = Consulta::no_intervalo(
			[ 'cidade' => $cidade, 'agora' => $agora ],
			$agora->format( 'Y-m-d H:i:s' ),
			$agora->modify( "+{$dias} days" )->format( 'Y-m-d 23:59:59' ),
			500
		);
		return count( array_unique( array_column( $r['itens'], 'evento_id' ) ) );
	}

	// --- Imagem de compartilhamento ------------------------------------------------

	/**
	 * Cadeia: imagem escolhida nas configurações; capa do primeiro destaque ativo; capa do próximo evento com capa;
	 * logo da organização no AIOSEO (ou no filtro); ''.
	 */
	public static function imagem( string $cidade, \DateTimeImmutable $agora ): string {
		$anexo = (int) get_option( Configuracoes::OPCAO_IMAGEM, 0 );
		if ( $anexo > 0 ) {
			$url = (string) wp_get_attachment_image_url( $anexo, 'large' );
			if ( '' !== $url ) {
				return $url;
			}
		}
		$f = '' !== $cidade ? [ 'cidade' => $cidade ] : [];
		foreach ( Destaques::para( $f, $agora ) as $item ) {
			$capa = (string) get_the_post_thumbnail_url( (int) $item['evento_id'], 'large' );
			if ( '' !== $capa ) {
				return $capa;
			}
		}
		$r = Consulta::ocorrencias( $f + [ 'por_pagina' => 10, 'agora' => $agora ] );
		foreach ( $r['itens'] as $item ) {
			$capa = (string) get_the_post_thumbnail_url( (int) $item['evento_id'], 'large' );
			if ( '' !== $capa ) {
				return $capa;
			}
		}
		return (string) apply_filters( 'agenda_maisblog_logo_organizacao', self::logo_aioseo() );
	}

	private static function logo_aioseo(): string {
		if ( ! function_exists( 'aioseo' ) ) {
			return '';
		}
		try {
			return (string) aioseo()->options->searchAppearance->global->schema->organizationLogo;
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	// --- Robots ---------------------------------------------------------------------

	/** Há filtro de verdade na URL (período, categoria, busca, visão...)? Cidade e página não contam. */
	public static function tem_filtro( array $f ): bool {
		return (bool) array_diff_key( $f, [ 'cidade' => 1, 'pagina' => 1 ] );
	}

	/** Valor do robots desta página ou null (não mexer). */
	public static function robots_da_pagina(): ?string {
		if ( is_404() ) {
			return null;
		}
		if ( '' !== Publico::pagina_comunidade() ) {
			return 'noindex, nofollow';
		}
		if ( Publico::e_lista() && self::tem_filtro( Publico::filtros_atuais() ) ) {
			return 'noindex, follow';
		}
		return null;
	}

	/** Sem AIOSEO: a lista filtrada recebe noindex,follow pelo wp_robots do núcleo (as páginas da comunidade têm o delas). */
	public static function filtrar_robots( $robots ): array {
		$robots = (array) $robots;
		if ( ! Seo::aioseo_ativo() && Publico::e_lista() && ! is_404() && self::tem_filtro( Publico::filtros_atuais() ) ) {
			unset( $robots['index'], $robots['nofollow'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}

	/**
	 * Com o AIOSEO ativo ele apaga todos os filtros de wp_robots (wp_head, prioridade -1) e não imprime robots nas
	 * páginas sem post; por isso a tag sai direto daqui. Sem ele, vale o filtro acima e o das páginas da comunidade.
	 */
	public static function imprimir_robots(): void {
		$valor = self::robots_da_pagina();
		if ( null !== $valor && Seo::aioseo_ativo() ) {
			echo '<meta name="robots" content="' . esc_attr( $valor ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr.
		}
	}

	// --- SASWP ------------------------------------------------------------------------

	/** Nas páginas virtuais da agenda não há "página de contato/sobre": lista vazia. */
	public static function sem_pagina_virtual( $ids ) {
		return ( Publico::e_pagina_agenda() && ! is_singular() ) ? [] : $ids;
	}

	/**
	 * BreadcrumbList do SASWP nas páginas de evento e de local: ele põe como 2º item o "arquivo" do tipo de post
	 * (/agenda_evento/ ou /agenda_local/, que dá 404). Troca por "Agenda" (/agenda/). Posts e páginas ficam como estão.
	 */
	public static function migalhas_da_agenda( $lista ) {
		if ( ! is_array( $lista ) || ! is_array( $lista['itemListElement'] ?? null ) || ! is_singular( [ 'agenda_evento', 'agenda_local' ] ) ) {
			return $lista;
		}
		foreach ( $lista['itemListElement'] as $i => $elemento ) {
			$id = is_array( $elemento ) && is_array( $elemento['item'] ?? null ) ? (string) ( $elemento['item']['@id'] ?? '' ) : '';
			if ( in_array( trim( (string) wp_parse_url( $id, PHP_URL_PATH ), '/' ), [ 'agenda_evento', 'agenda_local' ], true ) ) {
				$lista['itemListElement'][ $i ]['item'] = [ '@id' => home_url( '/agenda/' ), 'name' => __( 'Agenda', 'agenda-maisblog' ) ];
			}
		}
		return $lista;
	}

	// --- JSON-LD ----------------------------------------------------------------------

	/** ItemList com as URLs dos próximos eventos (só URL: o Event completo fica na página do evento). */
	public static function item_list( string $cidade, \DateTimeImmutable $agora ): ?array {
		$f = '' !== $cidade ? [ 'cidade' => $cidade ] : [];
		$r = Consulta::ocorrencias( $f + [ 'por_pagina' => 100, 'agora' => $agora ] );
		$itens = [];
		$vistos = [];
		foreach ( $r['itens'] as $item ) {
			if ( isset( $vistos[ $item['evento_id'] ] ) ) {
				continue;
			}
			$vistos[ $item['evento_id'] ] = true;
			$itens[]                      = [ '@type' => 'ListItem', 'position' => count( $itens ) + 1, 'url' => (string) $item['permalink'] ];
			if ( count( $itens ) >= self::ITENS_MAXIMOS ) {
				break;
			}
		}
		if ( ! $itens ) {
			return null;
		}
		return [ '@context' => 'https://schema.org', '@type' => 'ItemList', 'itemListElement' => $itens ];
	}

	/** FAQPage com exatamente as perguntas e respostas visíveis na página. */
	public static function faq(): array {
		$perguntas = [];
		foreach ( DivulgarVista::perguntas() as [ $pergunta, $resposta ] ) {
			$perguntas[] = [
				'@type'          => 'Question',
				'name'           => $pergunta,
				'acceptedAnswer' => [ '@type' => 'Answer', 'text' => $resposta ],
			];
		}
		return [ '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $perguntas ];
	}

	// --- wp_head ----------------------------------------------------------------------

	public static function imprimir(): void {
		if ( is_404() ) {
			return;
		}
		$agora = new \DateTimeImmutable( 'now', wp_timezone() );
		if ( Publico::e_lista() ) {
			echo self::cabecalho_lista( (string) get_query_var( 'agenda_cidade' ), $agora, Publico::filtros_atuais() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado em tags_sociais() e script().
		} elseif ( Publico::e_divulgar() ) {
			echo self::cabecalho_divulgar( $agora ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- idem.
		}
	}

	/** Meta tags e JSON-LD da lista (HTML pronto). */
	public static function cabecalho_lista( string $cidade, \DateTimeImmutable $agora, array $filtros ): string {
		$cidade = isset( Tipos::CIDADES[ $cidade ] ) ? $cidade : '';
		$url    = Formato::url_lista( '' !== $cidade ? $cidade : null );
		$d      = self::descricao_lista( $cidade, $agora );
		$html   = '<meta name="description" content="' . esc_attr( $d ) . '">' . "\n";
		if ( ! Seo::aioseo_ativo() ) {
			$html .= '<link rel="canonical" href="' . esc_url( $url ) . '">' . "\n";
		}
		$html .= Seo::tags_sociais(
			[
				'titulo'    => self::titulo_lista( $cidade ) . ' — +blog',
				'descricao' => $d,
				'url'       => $url,
				'imagem'    => self::imagem( $cidade, $agora ),
			]
		);
		if ( ! self::tem_filtro( $filtros ) && (int) ( $filtros['pagina'] ?? 1 ) <= 1 ) {
			$lista = self::item_list( $cidade, $agora );
			if ( $lista ) {
				$html .= Seo::script( $lista ) . "\n";
			}
		}
		return $html;
	}

	/** Meta tags (OG/Twitter) e FAQPage da página "Como divulgar" (a description vem de Publico::meta_divulgar). */
	public static function cabecalho_divulgar( \DateTimeImmutable $agora ): string {
		$url = Links::como_divulgar();
		if ( ! Seo::aioseo_ativo() ) {
			$html = '<link rel="canonical" href="' . esc_url( $url ) . '">' . "\n";
		} else {
			$html = '';
		}
		$html .= Seo::tags_sociais(
			[
				'titulo'    => Publico::titulo_divulgar(),
				'descricao' => Publico::descricao_divulgar(),
				'url'       => $url,
				'imagem'    => self::imagem( '', $agora ),
			]
		);
		return $html . Seo::script( self::faq() ) . "\n";
	}
}
