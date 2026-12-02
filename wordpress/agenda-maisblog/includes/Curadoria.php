<?php
namespace MaisBlog\Agenda;

use MaisBlog\Agenda\Comunidade\Upload;

defined( 'ABSPATH' ) || exit;

/**
 * Decisão dos curadores sobre eventos pendentes: aprovar ou rejeitar. Código de domínio (sem nonce nem
 * redirecionamento: quem chama, ListaPendentes, já verificou a requisição; aqui se verifica o ATOR).
 *
 * Ordem comum, sempre dentro de Trava::executar('evento_<id>') (a mesma trava do Envio): existe e é evento →
 * ator é curador → ator pode ver o evento (restrito ⇒ "Item não encontrado.") → status pendente → versão.
 * "Já decidido por X" só aparece DEPOIS de Patrocinio::pode_ver. E-mail e aviso de conteúdo saem DEPOIS de
 * soltar a trava e dentro de try/catch: um gancho ou SMTP que lança nunca desfaz a decisão já gravada.
 */
final class Curadoria {

	private const MOTIVO_MAX = 1000;

	private static function nao_encontrado(): \WP_Error {
		return new \WP_Error( 'agenda_nao_encontrado', __( 'Item não encontrado.', 'agenda-maisblog' ) );
	}

	/**
	 * Checagens comuns SEM a versão (a tela de rejeitar também usa). Chamar dentro da trava ao decidir.
	 *
	 * @return \WP_Error|null Erro, ou null se o ator pode decidir este evento agora.
	 */
	public static function situacao( int $id, int $ator ): ?\WP_Error {
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || 'agenda_evento' !== $post->post_type ) {
			return self::nao_encontrado();
		}
		if ( $ator <= 0 || ! user_can( $ator, 'agenda_curar' ) ) { // ator 0 nunca é "sistema" aqui
			return new \WP_Error( 'agenda_sem_permissao', __( 'Você não tem permissão para decidir eventos.', 'agenda-maisblog' ) );
		}
		if ( ! Patrocinio::pode_ver( $ator, $id ) ) {
			return self::nao_encontrado();
		}
		return 'pending' === $post->post_status ? null : self::ja_decidido( $id, $post->post_status );
	}

	private static function ja_decidido( int $id, string $status ): \WP_Error {
		$decisao = get_post_meta( $id, '_agenda_decisao', true );
		$decisao = is_array( $decisao ) ? $decisao : [];
		$feito   = [ 'publish' => 'aprovado', 'future' => 'aprovado', 'agenda_rejeitado' => 'rejeitado' ][ $status ] ?? '';
		if ( '' === $feito ) {
			return new \WP_Error( 'agenda_nao_pendente', __( 'Este evento não está pendente.', 'agenda-maisblog' ) );
		}
		$verbo = 'aprovado' === $feito ? 'Já aprovado' : 'Já rejeitado';
		$autor = ( $decisao['decisao'] ?? '' ) === $feito ? get_userdata( (int) ( $decisao['por'] ?? 0 ) ) : false;
		if ( ! $autor ) {
			return new \WP_Error( 'agenda_ja_decidido', $verbo . '.' );
		}
		$quando = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', (string) ( $decisao['em'] ?? '' ), wp_timezone() );
		return new \WP_Error( 'agenda_ja_decidido', $verbo . ' por ' . $autor->display_name . ( $quando ? ' em ' . $quando->format( 'd/m/Y H:i' ) : '' ) . '.' );
	}

	private static function checar( int $id, int $ator, string $versao ): ?\WP_Error {
		clean_post_cache( $id ); // dentro da trava o que vale é o banco, não um cache de antes de esperar
		$erro = self::situacao( $id, $ator );
		if ( $erro ) {
			return $erro;
		}
		if ( ! hash_equals( EventoDados::versao( $id ), $versao ) ) {
			return new \WP_Error( 'agenda_versao', __( 'O evento mudou desde que a lista foi aberta. Confira e tente de novo.', 'agenda-maisblog' ) );
		}
		return null;
	}

	/**
	 * Aprova um evento pendente: valida, regenera as datas, aprova o local novo (nessa ordem: se a validação
	 * falha, o local continua pendente), publica pelo bypass delimitado e publica os anexos da comunidade.
	 *
	 * @param array $opcoes liberar (bool): só o dono, em evento restrito: dispensa o pedido de patrocínio.
	 * @return true|\WP_Error
	 */
	public static function aprovar( int $id, int $ator, string $versao, array $opcoes = [] ) {
		$depois = [ 'avisar' => false ];
		$r      = Trava::executar(
			'evento_' . $id,
			static function () use ( $id, $ator, $versao, $opcoes, &$depois ) {
				return self::aprovar_travado( $id, $ator, $versao, $opcoes, $depois );
			}
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		self::seguro( static fn() => do_action( 'agenda_maisblog_conteudo_mudou', $id ) );
		if ( $depois['avisar'] ) {
			self::seguro( static fn() => Emails::aprovado( $id ) );
		}
		return true;
	}

	private static function aprovar_travado( int $id, int $ator, string $versao, array $opcoes, array &$depois ) {
		$erro = self::checar( $id, $ator, $versao );
		if ( $erro ) {
			return $erro;
		}
		$post   = get_post( $id );
		$campos = EventoDados::normalizar( EventoDados::estado( $id ) );
		$ok     = EventoDados::validar( $id, $campos, $ator, Guarda::contexto_validacao( $id ) + [ 'local_pendente_de' => (int) $post->post_author ] );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		try { // a regra pode ter mudado pelo metabox enquanto o evento esperava: as datas valem a regra de agora
			Ocorrencias::sincronizar( $id, Recorrencia::gerar( $campos['regra'], wp_timezone() ) );
		} catch ( \InvalidArgumentException | \RuntimeException $e ) {
			return new \WP_Error( 'agenda_ocorrencias', __( 'Não foi possível gerar as datas do evento.', 'agenda-maisblog' ) );
		}
		$local          = (int) $campos['local_id'];
		$local_aprovado = false;
		if ( 'pending' === get_post_status( $local ) ) {
			$r = Locais::aprovar_pendente( $local, $ator ); // agenda_sem_local ou agenda_sem_permissao: nada é publicado
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$local_aprovado = true;
		}

		Guarda::publicando_validado( static fn() => wp_update_post( [ 'ID' => $id, 'post_status' => 'publish' ] ) );
		if ( 'publish' !== get_post_status( $id ) ) {
			return new \WP_Error( 'agenda_publicar', __( 'Não foi possível publicar o evento.', 'agenda-maisblog' ) );
		}

		$agora = current_time( 'mysql' );
		update_post_meta( $id, '_agenda_aprovado_por', $ator );
		update_post_meta( $id, '_agenda_aprovado_em', $agora );
		update_post_meta( $id, '_agenda_decisao', [ 'decisao' => 'aprovado', 'por' => $ator, 'em' => $agora ] );
		update_post_meta( $id, '_agenda_validado', $ator );
		delete_post_meta( $id, '_agenda_motivo_rejeicao' );

		$galeria = get_post_meta( $id, '_agenda_galeria', true );
		Upload::publicar( $id, array_merge( [ (int) get_post_thumbnail_id( $id ) ], is_array( $galeria ) ? array_map( 'intval', $galeria ) : [] ) );

		// "Aprovar e liberar": só o dono, e só o pedido de patrocínio (nunca o que torna o evento pago).
		if ( ! empty( $opcoes['liberar'] ) && Patrocinio::e_dono( $ator ) && get_post_meta( $id, '_agenda_pediu_patrocinio', true ) ) {
			delete_post_meta( $id, '_agenda_pediu_patrocinio' );
			Log::registrar( $ator, 'patrocinio_dispensado', 'evento', $id );
		}
		Log::registrar( $ator, 'aprovado', 'evento', $id, [ 'local_aprovado' => $local_aprovado ] );
		$depois['avisar'] = 'organizador' === Guarda::origem( $id );
		return true;
	}

	/**
	 * Rejeita um evento pendente com motivo obrigatório (1 a 1000 caracteres, texto puro). Imagens e local novo
	 * continuam privados/pendentes (a limpeza é do cron).
	 *
	 * @return true|\WP_Error
	 */
	public static function rejeitar( int $id, int $ator, string $versao, string $motivo ) {
		$depois = [ 'avisar' => false, 'motivo' => '' ];
		$r      = Trava::executar(
			'evento_' . $id,
			static function () use ( $id, $ator, $versao, $motivo, &$depois ) {
				return self::rejeitar_travado( $id, $ator, $versao, $motivo, $depois );
			}
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( $depois['avisar'] ) {
			self::seguro( static fn() => Emails::rejeitado( $id, $depois['motivo'] ) );
		}
		return true;
	}

	private static function rejeitar_travado( int $id, int $ator, string $versao, string $motivo, array &$depois ) {
		$erro = self::checar( $id, $ator, $versao );
		if ( $erro ) {
			return $erro;
		}
		$motivo = trim( sanitize_textarea_field( str_replace( "\r\n", "\n", $motivo ) ) );
		$tam    = mb_strlen( $motivo );
		if ( $tam < 1 || $tam > self::MOTIVO_MAX ) {
			return new \WP_Error( 'agenda_motivo', __( 'Escreva o motivo da rejeição.', 'agenda-maisblog' ) );
		}
		wp_update_post( [ 'ID' => $id, 'post_status' => 'agenda_rejeitado' ] );
		if ( 'agenda_rejeitado' !== get_post_status( $id ) ) {
			return new \WP_Error( 'agenda_rejeitar', __( 'Não foi possível rejeitar o evento.', 'agenda-maisblog' ) );
		}
		update_post_meta( $id, '_agenda_motivo_rejeicao', $motivo );
		update_post_meta( $id, '_agenda_decisao', [ 'decisao' => 'rejeitado', 'por' => $ator, 'em' => current_time( 'mysql' ) ] );
		Log::registrar( $ator, 'rejeitado', 'evento', $id, [ 'motivo' => $motivo ] );
		$depois['avisar'] = 'organizador' === Guarda::origem( $id );
		$depois['motivo'] = $motivo;
		return true;
	}

	/** Passo pós-decisão: qualquer exceção vira uma linha de erro_log (só a classe, sem mensagem) e a decisão segue de pé. */
	private static function seguro( callable $fn ): void {
		try {
			$fn();
		} catch ( \Throwable $e ) {
			error_log( 'agenda-maisblog: passo pos-decisao falhou (' . get_class( $e ) . ')' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}
