<?php
namespace MaisBlog\Agenda;

use MaisBlog\Agenda\Admin\EventoRegraCampos;

defined( 'ABSPATH' ) || exit;

/**
 * Normalização, validação e gravação dos dados de um evento, compartilhadas pelo painel
 * do curador e pelo envio do organizador.
 */
final class EventoDados {

	/** Meta da edição proposta pelo organizador para um evento no ar. */
	public const META_EDICAO = '_agenda_edicao_pendente';

	/** Meta do contador que muda a cada gravação de conteúdo. */
	private const META_REVISAO = '_agenda_revisao';

	/** Campo => meta de texto simples. */
	public const META_TEXTO = [
		'preco'               => '_agenda_preco',
		'link_ingresso'       => '_agenda_link_ingresso',
		'classificacao'       => '_agenda_classificacao',
		'instagram'           => '_agenda_instagram',
		'site'                => '_agenda_site',
		'enviado_por_nome'    => '_agenda_enviado_por_nome',
		'enviado_por_contato' => '_agenda_enviado_por_contato',
	];

	/** Campos pessoais: nunca vão para o log com valor. */
	public const CAMPOS_PESSOAIS = [ 'enviado_por_nome', 'enviado_por_contato' ];

	public static function msg_pago(): string {
		return __( 'Evento pago só pode ser cadastrado em nome de terceiros pelo Danillo.', 'agenda-maisblog' );
	}

	/** Converte o payload em valores tipados (regra com ints). */
	public static function normalizar( array $dados ): array {
		$campos = [
			'cidade'    => $dados['cidade'] ?? '',
			'categoria' => isset( $dados['categoria'] ) && is_string( $dados['categoria'] ) ? sanitize_title( $dados['categoria'] ) : '',
			'local_id'  => absint( $dados['local_id'] ?? 0 ),
			'gratuito'  => isset( $dados['gratuito'] ) && filter_var( $dados['gratuito'], FILTER_VALIDATE_BOOLEAN ),
			'regra'     => EventoRegraCampos::normalizar( is_array( $dados['regra'] ?? null ) ? $dados['regra'] : [] ),
		];
		foreach ( array_keys( self::META_TEXTO ) as $chave ) {
			$campos[ $chave ] = isset( $dados[ $chave ] ) && is_scalar( $dados[ $chave ] ) ? (string) $dados[ $chave ] : '';
		}
		if ( $campos['gratuito'] ) {
			$campos['preco']         = '';
			$campos['link_ingresso'] = '';
		}
		return $campos;
	}

	/**
	 * Valida os campos normalizados.
	 *
	 * $ctx: origem ('curador' padrão | 'organizador'), envio (true ESTRITO: só o código da própria
	 * submissão do organizador, Task 11, passa isso; dispensa a regra do pago. Nunca vem de requisição.
	 * Sem ele, curador sem agenda_patrocinio não torna pago nem evento da comunidade (B3)),
	 * capa_id (ausente = capa do post; -1 ou 0 = sem capa), local_novo (true estrito: dispensa só a checagem do local), local_pendente_de (user id:
	 * aceita local pendente cujo autor é esse usuário).
	 *
	 * @return true|\WP_Error
	 */
	public static function validar( int $post_id, array $campos, int $ator, array $ctx = [] ) {
		if ( true !== ( $ctx['envio'] ?? false ) && ! $campos['gratuito'] && ! Patrocinio::e_dono( $ator ) ) {
			return new \WP_Error( 'agenda_pago_sem_permissao', self::msg_pago() );
		}
		$cidade = $campos['cidade'];
		if ( ! is_string( $cidade ) || '' === $cidade || ! get_term_by( 'slug', $cidade, 'agenda_cidade' ) ) {
			return new \WP_Error( 'agenda_sem_cidade', __( 'Escolha exatamente uma cidade.', 'agenda-maisblog' ) );
		}
		// local_novo (true estrito): o Envio ainda vai criar o local e já validou os campos dele; o resto segue valendo.
		if ( true !== ( $ctx['local_novo'] ?? false ) ) {
			$local = $campos['local_id'] ? get_post( $campos['local_id'] ) : null;
			$ok    = $local && 'agenda_local' === $local->post_type && (
				'publish' === $local->post_status
				|| ( 'pending' === $local->post_status && ! empty( $ctx['local_pendente_de'] ) && (int) $local->post_author === (int) $ctx['local_pendente_de'] )
			);
			if ( ! $ok ) {
				return new \WP_Error( 'agenda_sem_local', __( 'Escolha um local cadastrado.', 'agenda-maisblog' ) );
			}
		}
		$capa = isset( $ctx['capa_id'] ) ? (int) $ctx['capa_id'] : (int) get_post_thumbnail_id( $post_id );
		if ( $capa <= 0 || ! str_starts_with( (string) get_post_mime_type( $capa ), 'image/' ) ) {
			return new \WP_Error( 'agenda_sem_capa', __( 'Defina a imagem de capa do evento.', 'agenda-maisblog' ) );
		}
		$msg = Recorrencia::validar( $campos['regra'], wp_timezone() );
		if ( null !== $msg ) {
			return new \WP_Error( 'agenda_regra_invalida', $msg );
		}
		return true;
	}

	/**
	 * Grava os campos (update_post_meta aplica os sanitizadores registrados).
	 * Chave pessoal só é gravada se existir em $campos; galeria só se vier em $campos.
	 */
	public static function gravar( int $post_id, array $campos ): void {
		update_post_meta( $post_id, '_agenda_local_id', $campos['local_id'] );
		update_post_meta( $post_id, '_agenda_gratuito', $campos['gratuito'] );
		update_post_meta( $post_id, '_agenda_regra', $campos['regra'] );
		foreach ( self::META_TEXTO as $chave => $meta ) {
			if ( in_array( $chave, self::CAMPOS_PESSOAIS, true ) && ! array_key_exists( $chave, $campos ) ) {
				continue;
			}
			update_post_meta( $post_id, $meta, $campos[ $chave ] ?? '' );
		}
		if ( array_key_exists( 'galeria', $campos ) ) {
			update_post_meta( $post_id, '_agenda_galeria', is_array( $campos['galeria'] ) ? $campos['galeria'] : [] );
		}
		if ( is_string( $campos['cidade'] ) && get_term_by( 'slug', $campos['cidade'], 'agenda_cidade' ) ) {
			wp_set_object_terms( $post_id, [ $campos['cidade'] ], 'agenda_cidade' );
		}
		if ( '' !== ( $campos['categoria'] ?? '' ) && get_term_by( 'slug', $campos['categoria'], 'agenda_categoria' ) ) {
			wp_set_object_terms( $post_id, [ $campos['categoria'] ], 'agenda_categoria' );
		}
		self::tocar( $post_id );
		Patrocinio::atualizar_restrito( $post_id );
	}

	/** Campos comparados no log de edição. */
	public static function estado( int $post_id ): array {
		$post = get_post( $post_id );
		$meta = static fn( string $k ) => get_post_meta( $post_id, $k, true );
		$slug = static function ( string $tax ) use ( $post_id ): string {
			$s = wp_get_object_terms( $post_id, $tax, [ 'fields' => 'slugs' ] );
			return is_array( $s ) && $s ? (string) $s[0] : '';
		};
		$regra  = $meta( '_agenda_regra' );
		$estado = [
			'titulo'    => $post->post_title,
			'descricao' => $post->post_content,
			'cidade'    => $slug( 'agenda_cidade' ),
			'categoria' => $slug( 'agenda_categoria' ),
			'local_id'  => (int) $meta( '_agenda_local_id' ),
			'gratuito'  => (bool) $meta( '_agenda_gratuito' ),
			'regra'     => is_array( $regra ) ? $regra : [],
		];
		foreach ( self::META_TEXTO as $chave => $m ) {
			$estado[ $chave ] = (string) $meta( $m );
		}
		return $estado;
	}

	/**
	 * Diferenças entre dois estados, para o log. Campos pessoais aparecem só como
	 * ['alterado' => true], nunca com valor.
	 *
	 * @return array{antes: array, depois: array}
	 */
	public static function diferencas( array $antes, array $depois ): array {
		$dif_antes  = [];
		$dif_depois = [];
		foreach ( $depois as $campo => $valor ) {
			if ( self::canonico( $antes[ $campo ] ?? null ) === self::canonico( $valor ) ) {
				continue;
			}
			if ( in_array( $campo, self::CAMPOS_PESSOAIS, true ) ) {
				$dif_antes[ $campo ]  = [ 'alterado' => true ];
				$dif_depois[ $campo ] = [ 'alterado' => true ];
				continue;
			}
			$dif_antes[ $campo ]  = $antes[ $campo ] ?? null;
			$dif_depois[ $campo ] = $valor;
		}
		return [ 'antes' => $dif_antes, 'depois' => $dif_depois ];
	}

	/** Marca que o conteúdo mudou (incrementa _agenda_revisao). */
	public static function tocar( int $post_id ): void {
		update_post_meta( $post_id, self::META_REVISAO, (int) get_post_meta( $post_id, self::META_REVISAO, true ) + 1 );
	}

	/** Versão do evento: muda com status, revisão e edição pendente. */
	public static function versao( int $post_id ): string {
		$edicao = get_post_meta( $post_id, self::META_EDICAO, true );
		$token  = '';
		if ( is_array( $edicao ) && $edicao ) {
			$token = isset( $edicao['token'] ) && is_scalar( $edicao['token'] ) ? (string) $edicao['token'] : self::canonico( $edicao );
		}
		// Título, conteúdo e capa entram: Quick Edit e troca de capa por AJAX não mexem na revisão, mas invalidam o link "Aprovar" antigo.
		$conteudo = md5( get_post_field( 'post_title', $post_id ) . '|' . get_post_field( 'post_content', $post_id ) . '|' . (int) get_post_meta( $post_id, '_thumbnail_id', true ) );
		return md5( get_post_status( $post_id ) . '|' . (int) get_post_meta( $post_id, self::META_REVISAO, true ) . '|' . $token . '|' . $conteudo );
	}

	/** Forma comparável: arrays com chaves ordenadas, tudo em JSON. */
	private static function canonico( $v ): string {
		$ordenar = static function ( $x ) use ( &$ordenar ) {
			if ( is_array( $x ) ) {
				$x = array_map( $ordenar, $x );
				if ( $x && array_keys( $x ) !== range( 0, count( $x ) - 1 ) ) {
					ksort( $x );
				}
			}
			return $x;
		};
		return (string) wp_json_encode( $ordenar( $v ) );
	}
}
