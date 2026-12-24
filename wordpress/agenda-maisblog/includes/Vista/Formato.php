<?php
namespace MaisBlog\Agenda\Vista;

defined( 'ABSPATH' ) || exit;

/**
 * Helpers de apresentação das telas públicas: datas em pt-BR (independentes do idioma do site),
 * URLs da agenda, links externos e partials. Tudo que devolve HTML já sai escapado.
 */
final class Formato {

	private const DIAS  = [ 'domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado' ];
	private const MESES = [ 1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro' ];

	/** "sexta, 04 de dezembro" a partir de 'Y-m-d…' (horário local do site, como gravado). */
	public static function dia_extenso( string $data ): string {
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', substr( $data, 0, 10 ) );
		if ( ! $d ) {
			return '';
		}
		return self::DIAS[ (int) $d->format( 'w' ) ] . ', ' . $d->format( 'd' ) . ' de ' . self::MESES[ (int) $d->format( 'n' ) ];
	}

	/** Primeira palavra de locais que pedem "na" (artigo feminino). */
	public const LOCAL_FEMININO = [ 'rodoviaria', 'praca', 'igreja', 'casa', 'biblioteca', 'estacao', 'fabrica', 'arena', 'escola', 'camara', 'pinacoteca', 'usina', 'concha', 'feira', 'associacao', 'fundacao', 'sociedade', 'paroquia', 'capela', 'galeria', 'livraria', 'cervejaria', 'choperia', 'pizzaria', 'lanchonete', 'padaria', 'academia' ];

	/** Primeira palavra de locais que pedem "no" (artigo masculino). */
	public const LOCAL_MASCULINO = [ 'teatro', 'centro', 'parque', 'museu', 'espaco', 'clube', 'bar', 'ginasio', 'estadio', 'salao', 'auditorio', 'cine', 'cinema', 'shopping', 'restaurante', 'pub', 'patio', 'instituto', 'sesc', 'senac', 'senai', 'mercado', 'galpao', 'recanto', 'sitio', 'rancho', 'hotel', 'cafe' ];

	/**
	 * "na" / "no" / "em" para o nome de um local: olha só a primeira palavra, sem acento e sem caixa.
	 * Nome desconhecido (ex.: "Villa Bar") fica com "em".
	 */
	public static function preposicao_local( string $nome ): string {
		$nome = trim( $nome );
		if ( '' === $nome ) {
			return 'em';
		}
		$palavra = preg_split( '/[\s,;:\-–—]+/u', $nome, 2 )[0];
		$chave   = strtolower( remove_accents( mb_strtolower( $palavra ) ) );
		if ( in_array( $chave, self::LOCAL_FEMININO, true ) ) {
			return 'na';
		}
		if ( in_array( $chave, self::LOCAL_MASCULINO, true ) ) {
			return 'no';
		}
		return 'em';
	}

	/** "sex, 04/12/2026" resumido para a página do evento. */
	public static function dia_curto( string $data ): string {
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', substr( $data, 0, 10 ) );
		return $d ? mb_substr( self::DIAS[ (int) $d->format( 'w' ) ], 0, 3 ) . ', ' . $d->format( 'd/m/Y' ) : '';
	}

	/** "quarta-feira, 10 de dezembro de 2026" (dia da semana por extenso) a partir de 'Y-m-d…'. */
	public static function dia_completo( string $data ): string {
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', substr( $data, 0, 10 ) );
		if ( ! $d ) {
			return '';
		}
		$dia = self::DIAS[ (int) $d->format( 'w' ) ];
		$dia .= in_array( $dia, [ 'domingo', 'sábado' ], true ) ? '' : '-feira';
		return $dia . ', ' . $d->format( 'j' ) . ' de ' . self::MESES[ (int) $d->format( 'n' ) ] . ' de ' . $d->format( 'Y' );
	}

	/** "18h" ou "18h30" a partir de 'Y-m-d H:i…'; '' sem hora ou à meia-noite (evento sem horário definido). */
	public static function hora_curta( string $datahora ): string {
		$h = self::hora( $datahora );
		if ( ! preg_match( '/^(\d{2}):(\d{2})$/', $h, $m ) || '00:00' === $h ) {
			return '';
		}
		return (int) $m[1] . 'h' . ( '00' !== $m[2] ? $m[2] : '' );
	}

	/** "dezembro de 2026" a partir de 'Y-m' (ou 'Y-m-d…'). */
	public static function mes_extenso( string $data ): string {
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', substr( $data, 0, 7 ) . '-01' );
		return $d ? self::MESES[ (int) $d->format( 'n' ) ] . ' de ' . $d->format( 'Y' ) : '';
	}

	/** "dez" a partir de 'Y-m-d…'. */
	public static function mes_curto( string $data ): string {
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', substr( $data, 0, 10 ) );
		return $d ? mb_substr( self::MESES[ (int) $d->format( 'n' ) ], 0, 3 ) : '';
	}

	/** "20" (dia do mês, 2 dígitos) a partir de 'Y-m-d…'. */
	public static function dia_do_mes( string $data ): string {
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', substr( $data, 0, 10 ) );
		return $d ? $d->format( 'd' ) : '';
	}

	/** "seg" + "02" para os botões da faixa da semana. */
	public static function dia_semana_curto( string $data ): string {
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', substr( $data, 0, 10 ) );
		return $d ? mb_substr( self::DIAS[ (int) $d->format( 'w' ) ], 0, 3 ) : '';
	}

	public static function hora( string $datahora ): string {
		return substr( $datahora, 11, 5 );
	}

	/** Sem horário definido: início à meia-noite e sem término (que a Recorrencia grava como a meia-noite seguinte). */
	public static function sem_horario( string $inicio, string $fim ): bool {
		return '00:00' === self::hora( $inicio ) && ( '' === $fim || '00:00' === self::hora( $fim ) );
	}

	/** "20:00", "20:00 até 23:00" (o fim só aparece se for no mesmo dia) ou "Horário a confirmar". */
	public static function horario( string $inicio, string $fim ): string {
		if ( self::sem_horario( $inicio, $fim ) ) {
			return __( 'Horário a confirmar', 'agenda-maisblog' );
		}
		$txt = self::hora( $inicio );
		if ( '' !== $fim && substr( $inicio, 0, 10 ) === substr( $fim, 0, 10 ) && self::hora( $fim ) !== $txt ) {
			$txt .= ' ' . __( 'até', 'agenda-maisblog' ) . ' ' . self::hora( $fim );
		}
		return $txt;
	}

	/** URL pública da lista (opcionalmente por cidade), com os filtros em query string. */
	public static function url_lista( ?string $cidade, array $args = [] ): string {
		$caminho = '/agenda/' . ( $cidade ? $cidade . '/' : '' );
		unset( $args['cidade'] );
		if ( isset( $args['pagina'] ) && (int) $args['pagina'] <= 1 ) {
			unset( $args['pagina'] );
		}
		foreach ( [ 'agora', 'por_pagina' ] as $interno ) {
			unset( $args[ $interno ] ); // parâmetros internos, nunca vão para a URL.
		}
		if ( 'lista' === ( $args['visao'] ?? '' ) ) {
			unset( $args['visao'] ); // a lista é o padrão.
		}
		return self::url_com_filtros( home_url( $caminho ), $args );
	}

	/** Anexa filtros à URL codificando chave e valor (add_query_arg não codifica); vazios e não escalares caem. */
	public static function url_com_filtros( string $base, array $args ): string {
		$pares = [];
		foreach ( $args as $chave => $valor ) {
			if ( ! is_scalar( $valor ) || '' === (string) $valor ) {
				continue;
			}
			$pares[] = rawurlencode( (string) $chave ) . '=' . rawurlencode( (string) $valor );
		}
		return $pares ? $base . ( str_contains( $base, '?' ) ? '&' : '?' ) . implode( '&', $pares ) : $base;
	}

	/**
	 * Preço como o organizador digitou, mas com "R$" quando ele digitou só o número
	 * ("5" → "R$ 5", "20,00" → "R$ 20,00"). Texto livre ("R$ 30", "A partir de 20") fica como está.
	 */
	public static function preco( string $preco ): string {
		$preco = trim( $preco );
		return preg_match( '/^\d[\d.,]*$/', $preco ) ? 'R$ ' . $preco : $preco;
	}

	/** Só http/https; qualquer outro esquema (javascript:, data:…) vira ''. */
	public static function url_externa( $url ): string {
		$url = is_string( $url ) ? trim( $url ) : '';
		if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}
		return esc_url_raw( $url, [ 'http', 'https' ] );
	}

	/** Link externo escapado, com rel/target obrigatórios. '' se a URL for inválida. */
	public static function link_externo( $url, string $rotulo, string $classe = '' ): string {
		$url = self::url_externa( $url );
		if ( '' === $url ) {
			return '';
		}
		return sprintf(
			'<a%s href="%s" rel="nofollow ugc noopener" target="_blank">%s</a>',
			'' !== $classe ? ' class="' . esc_attr( $classe ) . '"' : '',
			esc_url( $url ),
			esc_html( $rotulo )
		);
	}

	/** Renderiza templates/parts/<nome>.php com $vars e devolve o HTML. */
	public static function parte( string $nome, array $vars ): string {
		$arquivo = AGENDA_MAISBLOG_DIR . 'templates/parts/' . $nome . '.php';
		if ( ! is_readable( $arquivo ) ) {
			return '';
		}
		ob_start();
		( static function ( string $arquivo, array $vars ): void {
			extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			include $arquivo;
		} )( $arquivo, $vars );
		return (string) ob_get_clean();
	}

	/** "Rua X, 123, Centro, Nova Odessa – SP" (sem CEP), para textos corridos. '' se não há nada. */
	public static function endereco_texto( int $local_id, string $cidade ): string {
		$meta  = static fn( string $k ): string => trim( (string) get_post_meta( $local_id, $k, true ) );
		$rua   = trim( $meta( '_agenda_rua' ) . ( '' !== $meta( '_agenda_numero' ) ? ', ' . $meta( '_agenda_numero' ) : '' ), ', ' );
		$parte = array_filter( [ $rua, $meta( '_agenda_bairro' ) ], static fn( $v ) => '' !== $v );
		if ( '' !== $cidade ) {
			$parte[] = $cidade . ' – SP';
		}
		return implode( ', ', $parte );
	}

	/**
	 * Endereço do local: linha de texto (rua, número, complemento, bairro, cidade) e link do mapa.
	 * Nunca inclui o CEP.
	 *
	 * @return array{linha:string, mapa:string}
	 */
	public static function endereco( int $local_id, string $cidade ): array {
		$meta  = static fn( string $k ): string => trim( (string) get_post_meta( $local_id, $k, true ) );
		$rua   = trim( $meta( '_agenda_rua' ) . ( '' !== $meta( '_agenda_numero' ) ? ', ' . $meta( '_agenda_numero' ) : '' ) );
		$parte = array_filter( [ $rua, $meta( '_agenda_complemento' ), $meta( '_agenda_bairro' ), $cidade ], static fn( $v ) => '' !== $v );
		$linha = implode( ' - ', $parte );
		$mapa  = '' !== $linha ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $linha ) : '';
		return [ 'linha' => $linha, 'mapa' => $mapa ];
	}
}
