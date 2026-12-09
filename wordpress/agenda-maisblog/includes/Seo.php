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
	}

	/** wp_head: só na página de um evento visível. */
	public static function imprimir(): void {
		if ( ! is_singular( 'agenda_evento' ) ) {
			return;
		}
		$id    = (int) get_queried_object_id();
		$agora = new \DateTimeImmutable( 'now', wp_timezone() );
		$dados = self::json_ld( $id, $agora );
		if ( null === $dados ) {
			return;
		}
		echo self::script( $dados ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON com JSON_HEX_*: nada escapa da tag.
		echo self::meta_descricao( $id, $agora ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado em meta_descricao().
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
			$dados['startDate'] = ( new \DateTimeImmutable( $o->inicio, $tz ) )->format( 'c' );
			$dados['endDate']   = ( new \DateTimeImmutable( $o->fim, $tz ) )->format( 'c' );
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
			$dados['offers'] = $oferta;
		}
		return $dados;
	}

	/** Até 155 caracteres: "sábado, 20 de dezembro · Local · Cidade — início da descrição". */
	public static function descricao( int $evento_id, \DateTimeImmutable $agora ): string {
		$post = get_post( $evento_id );
		if ( ! $post ) {
			return '';
		}
		$o       = self::ocorrencia( $evento_id, $agora );
		$cidades = get_the_terms( $evento_id, 'agenda_cidade' );
		$local   = get_post( (int) get_post_meta( $evento_id, '_agenda_local_id', true ) );
		$partes  = array_filter(
			[
				$o ? Formato::dia_extenso( $o->inicio ) : '',
				( $local && 'agenda_local' === $local->post_type && 'publish' === $local->post_status ) ? self::texto( (string) $local->post_title ) : '',
				( is_array( $cidades ) && $cidades ) ? reset( $cidades )->name : '',
			]
		);
		$txt   = implode( ' · ', $partes );
		$corpo = trim( (string) preg_replace( '/\s+/', ' ', self::texto( (string) $post->post_content ) ) );
		if ( '' !== $corpo ) {
			$txt .= ( '' !== $txt ? ' — ' : '' ) . $corpo;
		}
		return mb_strlen( $txt ) > 155 ? rtrim( mb_substr( $txt, 0, 154 ) ) . '…' : $txt;
	}

	/** <meta name="description"> só se o AIOSEO não está ativo (com ele, a dele vale; conferir no lançamento). */
	public static function meta_descricao( int $evento_id, \DateTimeImmutable $agora ): string {
		if ( apply_filters( 'agenda_maisblog_aioseo_ativo', defined( 'AIOSEO_VERSION' ) ) ) {
			return '';
		}
		$d = self::descricao( $evento_id, $agora );
		return '' === $d ? '' : '<meta name="description" content="' . esc_attr( $d ) . '">' . "\n";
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
		$cidades = get_the_terms( $evento_id, 'agenda_cidade' );
		$cidade  = ( is_array( $cidades ) && $cidades ) ? reset( $cidades )->name : '';
		$local   = get_post( (int) get_post_meta( $evento_id, '_agenda_local_id', true ) );
		$publico = $local && 'agenda_local' === $local->post_type && 'publish' === $local->post_status && '' === (string) $local->post_password;
		if ( ! $publico && '' === $cidade ) {
			return null;
		}
		$endereco = [ '@type' => 'PostalAddress' ];
		$nome     = $cidade;
		if ( $publico ) {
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
