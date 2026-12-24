<?php
namespace MaisBlog\Agenda;

use MaisBlog\Agenda\Vista\Formato;

defined( 'ABSPATH' ) || exit;

/** SEO da agenda: JSON-LD de evento (schema.org/Event), descrição da página e sitemap só com o que é público. */
final class Seo {

	private const FLAGS_JSON = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

	public static function iniciar(): void {
		add_action( 'wp_head', [ self::class, 'imprimir' ], 5 );
		add_filter( 'wp_sitemaps_posts_query_args', [ self::class, 'argumentos_do_sitemap' ], 10, 2 );
		// Com o AIOSEO ativo, título, description e OG/Twitter saem dele; aqui só entregamos os valores da agenda.
		// (O AIOSEO monta og:title/og:description a partir do mesmo título e da mesma description filtrados.)
		add_filter( 'aioseo_title', [ self::class, 'filtrar_titulo_aioseo' ] );
		add_filter( 'aioseo_description', [ self::class, 'filtrar_descricao_aioseo' ] );
	}

	/** O AIOSEO está ativo? (filtro permite simular nos testes.) */
	public static function aioseo_ativo(): bool {
		return (bool) apply_filters( 'agenda_maisblog_aioseo_ativo', defined( 'AIOSEO_VERSION' ) );
	}

	/** wp_head: JSON-LD e meta tags do evento visível ou do local visível. */
	public static function imprimir(): void {
		$agora = new \DateTimeImmutable( 'now', wp_timezone() );
		if ( is_singular( 'agenda_local' ) ) {
			self::imprimir_local( (int) get_queried_object_id(), $agora );
			return;
		}
		if ( ! is_singular( 'agenda_evento' ) ) {
			return;
		}
		$id    = (int) get_queried_object_id();
		$dados = self::json_ld( $id, $agora );
		if ( null === $dados ) {
			return;
		}
		echo self::script( $dados ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON com JSON_HEX_*: nada escapa da tag.
		echo self::meta_descricao( $id, $agora ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado em meta_descricao().
		echo self::meta_social_evento( $id, $agora ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado em tags_sociais().
	}

	/** Página do local: JSON-LD Place e (sem AIOSEO) description e OG. */
	private static function imprimir_local( int $id, \DateTimeImmutable $agora ): void {
		$dados = self::json_ld_local( $id );
		if ( null === $dados ) {
			return;
		}
		echo self::script( $dados ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON com JSON_HEX_*.
		if ( self::aioseo_ativo() ) {
			return;
		}
		$d = self::descricao_local( $id, $agora );
		if ( '' !== $d ) {
			echo '<meta name="description" content="' . esc_attr( $d ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr.
		}
		echo self::tags_sociais( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado em tags_sociais().
			[
				'titulo'    => self::texto( (string) get_the_title( $id ) ),
				'descricao' => $d,
				'url'       => (string) get_permalink( $id ),
				'imagem'    => (string) get_the_post_thumbnail_url( $id, 'large' ),
			]
		);
	}

	/** Sitemap do núcleo: eventos e locais só publicados e sem senha; local mesclado fica de fora. */
	public static function argumentos_do_sitemap( $args, $tipo ) {
		if ( ! is_array( $args ) || ! in_array( $tipo, [ 'agenda_evento', 'agenda_local' ], true ) ) {
			return $args;
		}
		$args['post_status']  = 'publish';
		$args['has_password'] = false;
		if ( 'agenda_local' === $tipo ) {
			$args['meta_query'] = [
				'relation' => 'OR',
				[ 'key' => '_agenda_mesclado_em', 'compare' => 'NOT EXISTS' ],
				[ 'key' => '_agenda_mesclado_em', 'value' => [ '', '0' ], 'compare' => 'IN' ],
			];
		}
		return $args;
	}

	/** Tag <script type="application/ld+json"> segura (HEX_TAG impede fechar o script de dentro). */
	public static function script( array $dados ): string {
		return '<script type="application/ld+json">' . wp_json_encode( $dados, self::FLAGS_JSON ) . '</script>';
	}

	/** null se o evento não é público. Nada de dados pessoais (enviado_por_*, organizador). */
	public static function json_ld( int $evento_id, \DateTimeImmutable $agora ): ?array {
		if ( ! Consulta::evento_visivel( $evento_id ) ) {
			return null;
		}
		$post = get_post( $evento_id );
		$tz   = wp_timezone();
		$meta = static fn( string $k ): string => trim( (string) get_post_meta( $evento_id, $k, true ) );

		$cancelado = '' !== $meta( '_agenda_cancelado' ) && '0' !== $meta( '_agenda_cancelado' );
		$dados     = [
			'@context'            => 'https://schema.org',
			'@type'               => 'Event',
			'name'                => html_entity_decode( (string) $post->post_title, ENT_QUOTES, 'UTF-8' ),
			'eventStatus'         => $cancelado ? 'https://schema.org/EventCancelled' : 'https://schema.org/EventScheduled',
			'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
			'url'                 => (string) get_permalink( $evento_id ),
		];
		$descricao = self::texto( (string) $post->post_content );
		if ( '' !== $descricao ) {
			$dados['description'] = $descricao;
		}
		$o = self::ocorrencia( $evento_id, $agora );
		if ( $o ) {
			// Sem horário definido: só a data (o schema.org aceita), para o Google não anunciar meia-noite.
			$dados['startDate'] = ( new \DateTimeImmutable( $o->inicio, $tz ) )->format( Formato::sem_horario( $o->inicio, (string) $o->fim ) ? 'Y-m-d' : 'c' );
			if ( ! self::sem_fim( $evento_id, $o->inicio ) ) {
				$dados['endDate'] = ( new \DateTimeImmutable( $o->fim, $tz ) )->format( 'c' );
			}
		}
		$lugar = self::lugar( $evento_id );
		if ( $lugar ) {
			$dados['location'] = $lugar;
		}
		$capa = (string) get_the_post_thumbnail_url( $evento_id, 'large' );
		if ( '' !== $capa ) {
			$dados['image'] = $capa;
		}
		$oferta = self::oferta( $meta );
		if ( $oferta ) {
			// Campos que o Google recomenda: url (ingresso ou a própria página), disponibilidade e início da venda.
			$oferta += [
				'url'          => (string) get_permalink( $evento_id ),
				'availability' => 'https://schema.org/InStock',
			];
			$publicado = '0000-00-00 00:00:00' === $post->post_date ? false : date_create_immutable( $post->post_date, $tz );
			if ( $publicado ) {
				$oferta['validFrom'] = $publicado->format( 'c' );
			}
			$dados['offers'] = $oferta;
		}
		return $dados;
	}

	/** A regra do evento não tem término para a ocorrência que começa em $inicio? (então não há endDate) */
	private static function sem_fim( int $evento_id, string $inicio ): bool {
		$regra = get_post_meta( $evento_id, '_agenda_regra', true );
		if ( ! is_array( $regra ) ) {
			return false;
		}
		if ( 'avulsas' !== ( $regra['tipo'] ?? '' ) ) {
			return '' === trim( (string) ( $regra['hora_fim'] ?? 'x' ) );
		}
		foreach ( (array) ( $regra['datas'] ?? [] ) as $linha ) {
			if ( is_array( $linha ) && ( $linha['data'] ?? '' ) === substr( $inicio, 0, 10 ) && ( $linha['hora_inicio'] ?? '' ) === substr( $inicio, 11, 5 ) ) {
				return '' === trim( (string) ( $linha['hora_fim'] ?? 'x' ) );
			}
		}
		return false;
	}

	/** Evento marcado como cancelado? */
	private static function cancelado( int $evento_id ): bool {
		$v = trim( (string) get_post_meta( $evento_id, '_agenda_cancelado', true ) );
		return '' !== $v && '0' !== $v;
	}

	/** Evento encerrado: marcado como tal ou sem nenhuma data pela frente. */
	private static function encerrado( int $evento_id, ?object $o, \DateTimeImmutable $agora ): bool {
		$v = trim( (string) get_post_meta( $evento_id, '_agenda_encerrado', true ) );
		if ( '' !== $v && '0' !== $v ) {
			return true;
		}
		return $o && $o->fim < $agora->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:s' );
	}

	private static function nome_da_cidade( int $post_id ): string {
		$cidades = get_the_terms( $post_id, 'agenda_cidade' );
		return ( is_array( $cidades ) && $cidades ) ? (string) reset( $cidades )->name : '';
	}

	/**
	 * Título SEO do evento: "{Nome} em {Cidade} — 10/12" (sem cidade, sem o trecho; sem data, sem o dia).
	 * Passou de 60 caracteres (o sufixo do site vem depois): só o nome.
	 */
	public static function titulo_evento( int $evento_id, \DateTimeImmutable $agora ): string {
		$post = get_post( $evento_id );
		if ( ! $post ) {
			return '';
		}
		$nome   = self::texto( (string) $post->post_title );
		$cidade = self::nome_da_cidade( $evento_id );
		$o      = self::ocorrencia( $evento_id, $agora );
		$data   = $o ? \DateTimeImmutable::createFromFormat( '!Y-m-d', substr( $o->inicio, 0, 10 ) ) : false;
		$titulo = $nome . ( '' !== $cidade ? ' em ' . $cidade : '' ) . ( $data ? ' — ' . $data->format( 'd/m' ) : '' );
		return ( '' === $nome || mb_strlen( $titulo ) > 60 ) ? $nome : $titulo;
	}

	/**
	 * Até 155 caracteres: "Sábado, 20 de dezembro às 20h · Grátis · Local · Cidade — início da descrição".
	 * Cancelado ou encerrado: começa com "Evento cancelado." / "Evento encerrado.".
	 */
	public static function descricao( int $evento_id, \DateTimeImmutable $agora ): string {
		$post = get_post( $evento_id );
		if ( ! $post ) {
			return '';
		}
		$o     = self::ocorrencia( $evento_id, $agora );
		$local = get_post( (int) get_post_meta( $evento_id, '_agenda_local_id', true ) );
		$dia   = '';
		if ( $o ) {
			$hora = Formato::hora_curta( $o->inicio );
			$dia  = Formato::dia_extenso( $o->inicio ) . ( '' !== $hora ? ' às ' . $hora : '' );
		}
		$partes = array_filter(
			[
				$dia,
				'1' === trim( (string) get_post_meta( $evento_id, '_agenda_gratuito', true ) ) ? __( 'Grátis', 'agenda-maisblog' ) : '',
				( $local && 'agenda_local' === $local->post_type && 'publish' === $local->post_status ) ? self::texto( (string) $local->post_title ) : '',
				self::nome_da_cidade( $evento_id ),
			]
		);
		$txt = implode( ' · ', $partes );
		if ( self::cancelado( $evento_id ) ) {
			$txt = __( 'Evento cancelado.', 'agenda-maisblog' ) . ' ' . $txt;
		} elseif ( self::encerrado( $evento_id, $o, $agora ) ) {
			$txt = __( 'Evento encerrado.', 'agenda-maisblog' ) . ' ' . $txt;
		}
		$txt   = trim( $txt );
		// Primeira letra maiúscula ("Quinta, 10 de dezembro…"): multibyte, para não quebrar acentos.
		$txt   = mb_strtoupper( mb_substr( $txt, 0, 1 ) ) . mb_substr( $txt, 1 );
		$corpo = trim( (string) preg_replace( '/\s+/', ' ', self::texto( (string) $post->post_content ) ) );
		if ( '' !== $corpo ) {
			$txt .= ( '' !== $txt ? ' — ' : '' ) . $corpo;
		}
		return self::cortar( $txt, 155 );
	}

	/** Corta em $max caracteres com reticências. */
	public static function cortar( string $txt, int $max ): string {
		return mb_strlen( $txt ) > $max ? rtrim( mb_substr( $txt, 0, $max - 1 ) ) . '…' : $txt;
	}

	/** <meta name="description"> só se o AIOSEO não está ativo (com ele, os valores saem pelo filtro aioseo_description). */
	public static function meta_descricao( int $evento_id, \DateTimeImmutable $agora ): string {
		if ( self::aioseo_ativo() ) {
			return '';
		}
		$d = self::descricao( $evento_id, $agora );
		return '' === $d ? '' : '<meta name="description" content="' . esc_attr( $d ) . '">' . "\n";
	}

	/** og:* e twitter:* do evento, só sem AIOSEO (com ele, saem dele a partir do título e da description filtrados). */
	public static function meta_social_evento( int $evento_id, \DateTimeImmutable $agora ): string {
		if ( self::aioseo_ativo() ) {
			return '';
		}
		return self::tags_sociais(
			[
				'titulo'    => self::titulo_evento( $evento_id, $agora ),
				'descricao' => self::descricao( $evento_id, $agora ),
				'url'       => (string) get_permalink( $evento_id ),
				'imagem'    => (string) get_the_post_thumbnail_url( $evento_id, 'large' ),
			]
		);
	}

	/**
	 * Meta tags Open Graph e Twitter, já escapadas. Chaves: titulo, descricao, url, imagem, tipo (padrão website).
	 */
	public static function tags_sociais( array $d ): string {
		$imagem = (string) ( $d['imagem'] ?? '' );
		$m      = [
			[ 'property', 'og:locale', 'pt_BR' ],
			[ 'property', 'og:site_name', (string) get_bloginfo( 'name' ) ],
			[ 'property', 'og:type', (string) ( $d['tipo'] ?? 'website' ) ],
			[ 'property', 'og:title', (string) ( $d['titulo'] ?? '' ) ],
			[ 'property', 'og:description', (string) ( $d['descricao'] ?? '' ) ],
			[ 'property', 'og:url', (string) ( $d['url'] ?? '' ) ],
			[ 'property', 'og:image', $imagem ],
			[ 'name', 'twitter:card', '' !== $imagem ? 'summary_large_image' : 'summary' ],
			[ 'name', 'twitter:title', (string) ( $d['titulo'] ?? '' ) ],
			[ 'name', 'twitter:description', (string) ( $d['descricao'] ?? '' ) ],
			[ 'name', 'twitter:image', $imagem ],
		];
		$html = '';
		foreach ( $m as [ $atributo, $nome, $valor ] ) {
			if ( '' !== $valor ) {
				$html .= '<meta ' . $atributo . '="' . esc_attr( $nome ) . '" content="' . esc_attr( $valor ) . '">' . "\n";
			}
		}
		return $html;
	}

	// --- Filtros do AIOSEO -----------------------------------------------------

	/** ID do evento da página atual se for um evento visível; senão 0. */
	private static function evento_da_pagina(): int {
		if ( ! is_singular( 'agenda_evento' ) ) {
			return 0;
		}
		$id = (int) get_queried_object_id();
		return Consulta::evento_visivel( $id ) ? $id : 0;
	}

	private static function local_da_pagina(): int {
		if ( ! is_singular( 'agenda_local' ) ) {
			return 0;
		}
		$id = (int) get_queried_object_id();
		return Publico::local_visivel( $id ) ? $id : 0;
	}

	/**
	 * O editor preencheu esse campo do AIOSEO à mão (título/description/OG)? Modelos só com etiquetas
	 * ("#post_title #separator_sa #site_title") não contam como manual.
	 */
	private static function aioseo_manual( int $id, string $campo ): bool {
		$forcado = apply_filters( 'agenda_maisblog_aioseo_manual', null, $id, $campo );
		if ( null !== $forcado ) {
			return (bool) $forcado;
		}
		if ( ! function_exists( 'aioseo' ) ) {
			return false;
		}
		try {
			$meta  = aioseo()->meta->metaData->getMetaData( get_post( $id ) );
			$valor = ( is_object( $meta ) && isset( $meta->$campo ) ) ? (string) $meta->$campo : '';
		} catch ( \Throwable $e ) {
			return false;
		}
		return '' !== trim( (string) preg_replace( '/#[a-z_]+/i', '', $valor ) );
	}

	/**
	 * aioseo_title: troca o nome do evento pelo título SEO dentro do valor que o AIOSEO já montou
	 * (o sufixo "• +blog" dele continua). Título manual do editor, no SEO ou no OG, fica como está.
	 */
	public static function filtrar_titulo_aioseo( $valor ) {
		$id = self::evento_da_pagina();
		if ( ! $id || ! is_string( $valor ) || self::aioseo_manual( $id, 'title' ) || self::aioseo_manual( $id, 'og_title' ) ) {
			return $valor;
		}
		$novo = self::titulo_evento( $id, new \DateTimeImmutable( 'now', wp_timezone() ) );
		$post = get_post( $id );
		foreach ( array_unique( [ self::texto( (string) $post->post_title ), (string) $post->post_title, esc_html( self::texto( (string) $post->post_title ) ) ] ) as $nome ) {
			$pos = '' !== $nome ? strpos( $valor, $nome ) : false;
			if ( false !== $pos ) {
				return '' !== $novo ? substr_replace( $valor, $novo, $pos, strlen( $nome ) ) : $valor;
			}
		}
		return $valor;
	}

	/** aioseo_description: description do evento ou do local; manual do editor (SEO ou OG) fica como está. */
	public static function filtrar_descricao_aioseo( $valor ) {
		$agora = new \DateTimeImmutable( 'now', wp_timezone() );
		$id    = self::evento_da_pagina();
		$nova  = '';
		if ( $id ) {
			$nova = self::descricao( $id, $agora );
		} else {
			$id = self::local_da_pagina();
			if ( $id ) {
				$nova = self::descricao_local( $id, $agora );
			}
		}
		if ( ! $id || '' === $nova || self::aioseo_manual( $id, 'description' ) || self::aioseo_manual( $id, 'og_description' ) ) {
			return $valor;
		}
		return $nova;
	}

	// --- Local -----------------------------------------------------------------

	/** Quantos eventos distintos com datas pela frente o local tem. */
	private static function eventos_proximos_do_local( int $local_id, \DateTimeImmutable $agora ): int {
		$r = Consulta::ocorrencias( [ 'local' => $local_id, 'por_pagina' => 100, 'agora' => $agora ] );
		return count( array_unique( array_column( $r['itens'], 'evento_id' ) ) );
	}

	/** "{Local}, {rua, número} em {Cidade}. {N} eventos próximos na agenda do +blog." */
	public static function descricao_local( int $local_id, \DateTimeImmutable $agora ): string {
		$local = get_post( $local_id );
		if ( ! $local || 'agenda_local' !== $local->post_type ) {
			return '';
		}
		$m      = static fn( string $k ): string => trim( (string) get_post_meta( $local_id, $k, true ) );
		$rua    = trim( $m( '_agenda_rua' ) . ( '' !== $m( '_agenda_numero' ) ? ', ' . $m( '_agenda_numero' ) : '' ), ', ' );
		$cidade = self::nome_da_cidade( $local_id );
		$txt    = self::texto( (string) $local->post_title ) . ( '' !== $rua ? ', ' . $rua : '' ) . ( '' !== $cidade ? ' em ' . $cidade : '' ) . '.';
		$n      = self::eventos_proximos_do_local( $local_id, $agora );
		$txt   .= ' ' . ( $n > 0
			? sprintf( /* translators: %d: quantidade de eventos */ _n( '%d evento próximo na agenda do +blog.', '%d eventos próximos na agenda do +blog.', $n, 'agenda-maisblog' ), $n )
			: __( 'Veja os eventos na agenda do +blog.', 'agenda-maisblog' ) );
		return self::cortar( $txt, 155 );
	}

	/** JSON-LD Place do local público; null se não é público (inclui mesclado). */
	public static function json_ld_local( int $local_id ): ?array {
		if ( ! Publico::local_visivel( $local_id ) ) {
			return null;
		}
		$local = get_post( $local_id );
		$place = self::place( $local, self::nome_da_cidade( $local_id ) );
		if ( ! $place ) {
			return null;
		}
		return [ '@context' => 'https://schema.org' ] + $place + [ 'url' => (string) get_permalink( $local_id ) ];
	}

	private static function texto( string $v ): string {
		return trim( html_entity_decode( wp_strip_all_tags( $v ), ENT_QUOTES, 'UTF-8' ) );
	}

	/** Próxima ocorrência não cancelada; se já passou tudo, a última. */
	private static function ocorrencia( int $evento_id, \DateTimeImmutable $agora ): ?object {
		$todas  = Ocorrencias::do_evento( $evento_id );
		$limite = $agora->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:s' );
		foreach ( $todas as $o ) {
			if ( ! (int) $o->cancelada && $o->fim >= $limite ) {
				return $o;
			}
		}
		return $todas ? end( $todas ) : null;
	}

	private static function lugar( int $evento_id ): ?array {
		$local   = get_post( (int) get_post_meta( $evento_id, '_agenda_local_id', true ) );
		$publico = $local && 'agenda_local' === $local->post_type && 'publish' === $local->post_status && '' === (string) $local->post_password;
		return self::place( $publico ? $local : null, self::nome_da_cidade( $evento_id ) );
	}

	/** schema.org/Place: nome e endereço do local (se houver) e a cidade; null sem nenhum dos dois. */
	private static function place( ?\WP_Post $local, string $cidade ): ?array {
		if ( ! $local && '' === $cidade ) {
			return null;
		}
		$endereco = [ '@type' => 'PostalAddress' ];
		$nome     = $cidade;
		if ( $local ) {
			$m    = static fn( string $k ): string => trim( (string) get_post_meta( $local->ID, $k, true ) );
			$rua  = trim( $m( '_agenda_rua' ) . ( '' !== $m( '_agenda_numero' ) ? ', ' . $m( '_agenda_numero' ) : '' ) );
			$nome = self::texto( (string) $local->post_title );
			if ( '' !== $rua ) {
				$endereco['streetAddress'] = $rua;
			}
			if ( '' !== $m( '_agenda_cep' ) ) {
				$endereco['postalCode'] = $m( '_agenda_cep' );
			}
		}
		if ( '' !== $cidade ) {
			$endereco['addressLocality'] = $cidade;
		}
		$endereco['addressRegion']  = 'SP';
		$endereco['addressCountry'] = 'BR';
		return [ '@type' => 'Place', 'name' => $nome, 'address' => $endereco ];
	}

	/** Gratuito ⇒ preço 0. Pago ⇒ só com um número claro (um único valor); sem preço nem link ⇒ sem offers. */
	private static function oferta( callable $meta ): ?array {
		$oferta = [ '@type' => 'Offer', 'priceCurrency' => 'BRL' ];
		if ( '1' === $meta( '_agenda_gratuito' ) ) {
			$oferta['price'] = 0;
		} else {
			$preco = self::preco( $meta( '_agenda_preco' ) );
			if ( null !== $preco ) {
				$oferta['price'] = $preco;
			}
		}
		$link = Formato::url_externa( $meta( '_agenda_link_ingresso' ) );
		if ( '' !== $link ) {
			$oferta['url'] = $link;
		}
		return ( isset( $oferta['price'] ) || isset( $oferta['url'] ) ) ? $oferta : null;
	}

	/** Número de "R$ 1.250,50", "30,00", "30": só se há exatamente um valor no texto. */
	private static function preco( string $texto ): ?float {
		if ( ! preg_match_all( '/\d+(?:\.\d{3})*(?:,\d{1,2})?|\d+(?:\.\d{1,2})?/', $texto, $m ) || 1 !== count( $m[0] ) ) {
			return null;
		}
		$n = str_replace( ',', '.', str_replace( '.', '', $m[0][0] ) );
		if ( str_contains( $m[0][0], '.' ) && ! str_contains( $m[0][0], ',' ) && preg_match( '/^\d+\.\d{1,2}$/', $m[0][0] ) ) {
			$n = $m[0][0]; // "30.50" (ponto decimal).
		}
		return is_numeric( $n ) ? (float) $n : null;
	}
}
