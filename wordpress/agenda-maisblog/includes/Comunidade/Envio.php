<?php
namespace MaisBlog\Agenda\Comunidade;

use MaisBlog\Agenda\Emails;
use MaisBlog\Agenda\EventoDados;
use MaisBlog\Agenda\Log;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Patrocinio;
use MaisBlog\Agenda\Recorrencia;
use MaisBlog\Agenda\Tipos;
use MaisBlog\Agenda\Trava;

defined( 'ABSPATH' ) || exit;

/**
 * Regras de domínio do envio de evento por um organizador (sem tela e sem tratar $_POST/$_FILES).
 *
 * Privilégio: este é o ÚNICO código que passa `envio => true` a EventoDados::validar (dispensa a regra do
 * pago). Só chega aí quem é organizador/equipe, não bloqueado, com perfil completo, e só para um evento NOVO ou
 * a própria submissão ainda `pending`/`agenda_rejeitado`/`draft` de origem organizador, nunca um evento no ar.
 * O evento nasce `pending` com origem `organizador`; o pago da comunidade fica restrito ao dono (B3) já na
 * primeira gravação (flags em meta_input) e a decisão de publicar é sempre da curadoria.
 *
 * Travas: evento novo = Trava `envio_<user>` (cota e criação andam juntas); evento existente = Trava
 * `evento_<id>` (a MESMA chave da curadoria, para a edição do organizador não atravessar uma aprovação).
 * Dentro de `envio_<user>` a cota roda a própria trava (`lim_...`): aninhar travas de nomes diferentes exige
 * MySQL 5.7+ / MariaDB 10.0.2+ (ver Trava).
 */
final class Envio {

	public const MAX_POR_DIA        = 5;
	public const MAX_GALERIA        = 4;
	public const JANELA_DUPLICADO_S = 120;
	/** Total aceito por requisição: capa + 4 da galeria de 5 MB cada, mais 1 MB para os campos do formulário. */
	public const MAX_REQUISICAO = 26 * MB_IN_BYTES;

	private const MAX_TITULO    = 120;
	private const MAX_DESCRICAO = 5000;
	private const MAX_PRECO     = 60;
	private const MAX_URL       = 300;
	private const STATUS_EDITAVEIS = [ 'pending', 'agenda_rejeitado', 'draft' ];

	// --- Pequenos contratos -----------------------------------------------------

	public static function maximo_por_dia(): int {
		return max( 1, (int) apply_filters( 'agenda_maisblog_envio_max_por_dia', self::MAX_POR_DIA ) );
	}

	public static function chave_limite( int $user_id ): string {
		return 'envio:' . $user_id;
	}

	/** Campo-armadilha (honeypot) preenchido ⇒ robô. A tela decide a resposta; aqui nada é criado. */
	public static function e_robo( array $dados ): bool {
		$v = $dados['agenda_url_extra'] ?? '';
		return is_array( $v ) ? ! empty( $v ) : '' !== trim( (string) $v );
	}

	/** A requisição cabe no limite de 25 MB de imagens e no post_max_size do PHP? (Content-Length antes do nonce.) */
	public static function requisicao_cabe( int $content_length, ?int $post_max = null ): bool {
		$post_max = $post_max ?? (int) wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );
		if ( $content_length < 0 || $content_length > max( 0, (int) apply_filters( 'agenda_maisblog_envio_max_requisicao', self::MAX_REQUISICAO ) ) ) {
			return false;
		}
		return $post_max <= 0 || $content_length <= $post_max;
	}

	private static function nao_encontrado(): \WP_Error {
		return new \WP_Error( 'agenda_nao_encontrado', 'Item não encontrado.' );
	}

	private static function erro_generico(): \WP_Error {
		return new \WP_Error( 'agenda_erro', 'Não foi possível enviar o evento agora. Tente de novo.' );
	}

	/** Organizador (ou equipe), não bloqueado, perfil completo. @return true|\WP_Error */
	private static function permitido( int $user_id ) {
		if ( $user_id <= 0 || ! get_userdata( $user_id ) || ! ( Organizador::e_so_organizador( $user_id ) || Organizador::e_conta_da_equipe( $user_id ) ) ) {
			return new \WP_Error( 'agenda_sem_permissao', 'Entre como organizador para enviar eventos.' );
		}
		if ( Organizador::bloqueado( $user_id ) ) {
			return new \WP_Error( 'agenda_bloqueado', 'Seu cadastro está bloqueado. Fale com a equipe do +blog.' );
		}
		if ( ! Organizador::perfil_completo( $user_id ) ) {
			return new \WP_Error( 'agenda_perfil_incompleto', 'Complete o seu perfil antes de enviar eventos.' );
		}
		return true;
	}

	/** Submissão própria, de origem organizador, ainda não aprovada, de quem não está bloqueado. Nunca `publish`. */
	public static function pode_editar( int $user_id, int $evento_id ): bool {
		$p = $evento_id > 0 && $user_id > 0 ? get_post( $evento_id ) : null;
		return $p instanceof \WP_Post
			&& 'agenda_evento' === $p->post_type
			&& (int) $p->post_author === $user_id
			&& in_array( $p->post_status, self::STATUS_EDITAVEIS, true )
			&& 'organizador' === get_post_meta( $evento_id, '_agenda_origem', true )
			&& ! Organizador::bloqueado( $user_id );
	}

	// --- Validação (tudo menos as imagens novas) --------------------------------------

	/**
	 * @return array|\WP_Error Campos prontos: titulo, descricao, campos (normalizados, sem pessoais), local_id,
	 *                         novo_local (array|null), pediu_patrocinio, ocorrencias.
	 */
	public static function validar( int $user_id, array $dados, int $evento_id = 0 ) {
		$ok = self::permitido( $user_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( self::e_robo( $dados ) ) {
			return new \WP_Error( 'agenda_robo', 'Não foi possível enviar o evento.' );
		}
		if ( 0 !== $evento_id && ! self::pode_editar( $user_id, $evento_id ) ) {
			return self::nao_encontrado();
		}
		if ( 0 === $evento_id && ! Limite::disponivel( self::chave_limite( $user_id ), self::maximo_por_dia() ) ) {
			return new \WP_Error( 'agenda_limite', 'Você já enviou o máximo de eventos por hoje. Tente de novo amanhã.' );
		}
		$erro = self::formato( $dados );
		if ( $erro ) {
			return $erro;
		}

		$titulo = trim( sanitize_text_field( (string) ( $dados['titulo'] ?? '' ) ) );
		if ( '' === $titulo || mb_strlen( $titulo ) > self::MAX_TITULO ) {
			return new \WP_Error( 'agenda_titulo', 'Escreva o nome do evento (até 120 caracteres).' );
		}
		$descricao = trim( sanitize_textarea_field( wp_strip_all_tags( (string) ( $dados['descricao'] ?? '' ) ) ) );
		if ( mb_strlen( $descricao ) > self::MAX_DESCRICAO ) {
			return new \WP_Error( 'agenda_descricao', 'A descrição pode ter até 5000 caracteres.' );
		}

		$campos = EventoDados::normalizar( $dados );
		foreach ( EventoDados::CAMPOS_PESSOAIS as $pessoal ) { // o autor já identifica o organizador: nada pessoal é gravado
			unset( $campos[ $pessoal ] );
		}
		if ( '' === $campos['categoria'] || ! get_term_by( 'slug', $campos['categoria'], 'agenda_categoria' ) ) {
			return new \WP_Error( 'agenda_sem_categoria', 'Escolha a categoria do evento.' );
		}
		if ( mb_strlen( $campos['preco'] ) > self::MAX_PRECO ) {
			return new \WP_Error( 'agenda_preco', 'O preço pode ter até 60 caracteres.' );
		}
		foreach ( [ 'link_ingresso', 'site', 'instagram' ] as $campo ) {
			$url = self::link( $campos[ $campo ], 'instagram' === $campo );
			if ( null === $url ) {
				return new \WP_Error( 'agenda_link', 'Confira os links: use endereços que comecem com http:// ou https://.' );
			}
			$campos[ $campo ] = $url;
		}

		$local = self::local( $user_id, $dados );
		if ( is_wp_error( $local ) ) {
			return $local;
		}
		$campos['local_id'] = $local['local_id'];

		try {
			$ocorrencias = Recorrencia::gerar( $campos['regra'], wp_timezone() );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'agenda_ocorrencias', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Confira as datas do evento.' );
		}
		if ( end( $ocorrencias )['fim'] < current_time( 'mysql' ) ) {
			return new \WP_Error( 'agenda_datas_passadas', 'As datas do evento já passaram.' );
		}

		return [
			'titulo'           => $titulo,
			'descricao'        => $descricao,
			'campos'           => $campos,
			'local_id'         => $local['local_id'],
			'novo_local'       => $local['novo_local'],
			'pediu_patrocinio' => isset( $dados['pediu_patrocinio'] ) && filter_var( $dados['pediu_patrocinio'], FILTER_VALIDATE_BOOLEAN ),
			'ocorrencias'      => $ocorrencias,
		];
	}

	/** Tipos de entrada: escalares onde se espera texto, arrays onde se espera lista. */
	private static function formato( array $dados ): ?\WP_Error {
		$ruim = false;
		foreach ( [ 'titulo', 'descricao', 'cidade', 'categoria', 'local_id', 'gratuito', 'preco', 'link_ingresso', 'classificacao', 'instagram', 'site', 'pediu_patrocinio', 'capa_id' ] as $k ) {
			$ruim = $ruim || ( isset( $dados[ $k ] ) && ! is_scalar( $dados[ $k ] ) );
		}
		foreach ( [ 'regra', 'novo_local', 'galeria_ids' ] as $k ) {
			$ruim = $ruim || ( isset( $dados[ $k ] ) && '' !== $dados[ $k ] && ! is_array( $dados[ $k ] ) );
		}
		return $ruim ? new \WP_Error( 'agenda_dados_invalidos', 'Não foi possível ler o formulário. Confira os campos.' ) : null;
	}

	/** URL http(s) válida, '' (vazio) ou null (recusada). Instagram também aceita @perfil. */
	private static function link( string $v, bool $instagram ): ?string {
		$v = trim( $v );
		if ( '' === $v ) {
			return '';
		}
		if ( $instagram && preg_match( '/^@?([A-Za-z0-9._]{1,30})$/', $v, $m ) ) {
			return 'https://www.instagram.com/' . $m[1] . '/';
		}
		if ( mb_strlen( $v ) > self::MAX_URL || preg_match( '/\s|[\x00-\x1f]/u', $v ) ) {
			return null;
		}
		if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $v ) && ! preg_match( '#^https?://#i', $v ) ) {
			return null; // javascript:, data:, ftp:... nada além de http(s)
		}
		$url  = esc_url_raw( preg_match( '#^https?://#i', $v ) ? $v : 'https://' . $v, [ 'http', 'https' ] );
		$partes = '' !== $url ? wp_parse_url( $url ) : false;
		$host   = is_array( $partes ) ? ( $partes['host'] ?? null ) : null;
		if ( ! is_string( $host ) || ! preg_match( '/^(?:[a-z0-9-]+\.)+[a-z]{2,}$/i', $host ) || isset( $partes['user'] ) || isset( $partes['pass'] ) ) {
			return null; // sem credencial no endereço (https://banco.com@golpe.com): o link engana quem lê
		}
		return $url;
	}

	/** @return array{local_id:int, novo_local:?array}|\WP_Error */
	private static function local( int $user_id, array $dados ) {
		$erro = new \WP_Error( 'agenda_sem_local', 'Escolha um local da lista ou cadastre um novo.' );
		$id   = absint( $dados['local_id'] ?? 0 );
		if ( $id > 0 ) {
			$l = get_post( $id );
			if ( ! $l || 'agenda_local' !== $l->post_type ) {
				return $erro;
			}
			$publicado = 'publish' === $l->post_status && (int) get_post_meta( $id, '_agenda_mesclado_em', true ) <= 0;
			$proprio   = 'pending' === $l->post_status && (int) $l->post_author === $user_id;
			return $publicado || $proprio ? [ 'local_id' => $id, 'novo_local' => null ] : $erro;
		}
		$bruto = is_array( $dados['novo_local'] ?? null ) ? $dados['novo_local'] : [];
		// O formulário sempre manda os campos do local novo: todos vazios = ninguém tentou cadastrar um local.
		if ( ! array_filter( $bruto, static fn( $v ) => ! is_scalar( $v ) || '' !== trim( (string) $v ) ) ) {
			return $erro;
		}
		$txt   = static fn( string $k ): string => isset( $bruto[ $k ] ) && is_scalar( $bruto[ $k ] ) ? trim( sanitize_text_field( (string) $bruto[ $k ] ) ) : '';
		$novo  = [ 'nome' => $txt( 'nome' ), 'rua' => $txt( 'rua' ), 'numero' => $txt( 'numero' ), 'complemento' => $txt( 'complemento' ), 'bairro' => $txt( 'bairro' ), 'cidade' => sanitize_title( $txt( 'cidade' ) ) ];
		$tam   = static fn( string $v ): int => mb_strlen( $v );
		if ( ! $bruto || $tam( $novo['nome'] ) < 3 || $tam( $novo['nome'] ) > 100 || '' === $novo['rua'] || $tam( $novo['rua'] ) > 120
			|| '' === $novo['numero'] || $tam( $novo['numero'] ) > 20 || $tam( $novo['complemento'] ) > 60 || '' === $novo['bairro'] || $tam( $novo['bairro'] ) > 80 ) {
			return new \WP_Error( 'agenda_local_novo', 'Para um local novo, informe nome, rua, número e bairro.' );
		}
		if ( ! isset( Tipos::CIDADES[ $novo['cidade'] ] ) ) {
			return new \WP_Error( 'agenda_local_novo', 'O local precisa ficar em Americana, Santa Bárbara d\'Oeste, Nova Odessa ou Sumaré.' );
		}
		return [ 'local_id' => 0, 'novo_local' => $novo ];
	}

	// --- Imagens (já processadas por Upload; aqui só posse, quantidade e uso) ------------

	/** @return array{capa:int, galeria:int[], novas:int[], atuais:int[]}|\WP_Error */
	private static function imagens( int $user_id, array $dados, int $evento_id ) {
		$erro        = new \WP_Error( 'agenda_imagem_invalida', 'Não foi possível usar uma das imagens. Envie de novo.' );
		$atual_capa  = $evento_id ? (int) get_post_thumbnail_id( $evento_id ) : 0;
		$atual_gal   = $evento_id ? array_map( 'intval', (array) get_post_meta( $evento_id, '_agenda_galeria', true ) ) : [];
		$atuais      = array_values( array_filter( array_unique( array_merge( [ $atual_capa ], $atual_gal ) ) ) );
		$capa        = absint( $dados['capa_id'] ?? 0 );
		$capa        = 0 === $capa ? $atual_capa : $capa;
		$galeria     = array_key_exists( 'galeria_ids', $dados ) ? array_map( 'absint', (array) $dados['galeria_ids'] ) : $atual_gal;
		if ( count( $galeria ) > self::MAX_GALERIA ) {
			return new \WP_Error( 'agenda_galeria', 'A galeria aceita até 4 imagens.' );
		}
		$todas = array_filter( array_merge( [ $capa ], $galeria ) );
		if ( count( $todas ) !== count( array_unique( $todas ) ) || in_array( 0, $galeria, true ) ) {
			return $erro;
		}
		$novas = [];
		foreach ( $todas as $id ) {
			if ( in_array( $id, $atuais, true ) ) {
				continue; // já é do próprio evento
			}
			if ( ! Upload::pertence( $id, $user_id ) || 0 !== (int) get_post_field( 'post_parent', $id ) ) {
				return $erro; // de outro usuário, de outro evento ou nem upload da comunidade
			}
			$novas[] = $id;
		}
		if ( $capa > 0 && $capa !== $atual_capa ) { // capa nova OU imagem da galeria promovida a capa
			$meta = wp_get_attachment_metadata( $capa );
			if ( ! is_array( $meta ) || (int) ( $meta['width'] ?? 0 ) < Upload::CAPA_MIN_W || (int) ( $meta['height'] ?? 0 ) < Upload::CAPA_MIN_H ) {
				return new \WP_Error( 'agenda_capa_pequena', 'A capa precisa ter pelo menos 800 × 450 pixels.' );
			}
		}
		return [ 'capa' => $capa, 'galeria' => array_values( $galeria ), 'novas' => $novas, 'atuais' => $atuais ];
	}

	/** Anexos do próprio usuário, ligados só a este evento, que saíram dele: podem ser apagados (C1). */
	private static function substituidas( int $user_id, int $evento_id, array $atuais, array $mantidas ): array {
		global $wpdb;
		$saem = [];
		foreach ( array_diff( $atuais, $mantidas ) as $id ) {
			$usada = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT post_id FROM {$wpdb->postmeta} WHERE post_id <> %d AND ( ( meta_key = '_thumbnail_id' AND meta_value = %s ) OR ( meta_key = '_agenda_galeria' AND meta_value LIKE %s ) ) LIMIT 1",
					$evento_id,
					(string) $id,
					'%' . $wpdb->esc_like( 'i:' . $id . ';' ) . '%'
				)
			);
			if ( null === $usada && Upload::pertence( (int) $id, $user_id ) && (int) get_post_field( 'post_parent', (int) $id ) === $evento_id ) {
				$saem[] = (int) $id;
			}
		}
		return $saem;
	}

	// --- Envio -----------------------------------------------------------------------------------

	/**
	 * Cria o evento (novo) ou atualiza/reenvia a própria submissão.
	 * CONTRATO DE LIMPEZA DE IMAGENS (Task 12): `enviar` é dono das imagens que recebeu (capa_id, galeria_ids novas).
	 * Em QUALQUER erro anterior à gravação (validação, trava, cota, falha com rollback) ele mesmo as apaga com
	 * descartar_soltas; com sucesso elas ficam ligadas ao evento. Falha de log, e-mail ou limpeza depois de gravar
	 * NÃO é erro: o retorno é sucesso. A tela só limpa o que nunca chegou a `enviar` (erro ao processar o 2o arquivo,
	 * validar() recusando...) e SÓ com Envio::descartar_soltas(), nunca Upload::descartar (que apaga até anexo ligado).
	 * Evento novo: em erro nada fica (evento e local desfeitos, cota intacta). Edição: se uma escrita falhar no meio
	 * (banco/gancho de terceiro), o evento segue pendente com dados parcialmente atualizados (aceito, documentado).
	 * E-mails de evento novo/reenviado saem DEPOIS de soltar a trava.
	 *
	 * @return array{evento_id:int, resultado:string}|\WP_Error
	 */
	public static function enviar( int $user_id, array $dados, int $evento_id = 0 ) {
		$chave = $evento_id > 0 ? 'evento_' . $evento_id : 'envio_' . $user_id;
		$estado = [ 'gravou' => false, 'avisar' => 0 ];
		$r      = Trava::executar( $chave, function () use ( $user_id, $dados, $evento_id, &$estado ) {
			return self::enviar_travado( $user_id, $dados, $evento_id, $estado );
		} );
		if ( is_wp_error( $r ) ) {
			if ( ! $estado['gravou'] ) { // nada foi gravado: as imagens recebidas são desta requisição e ninguém mais as usa
				self::descartar_soltas( $user_id, self::ids_recebidos( $dados ) );
			}
			return $r;
		}
		if ( $estado['avisar'] ) { // fora da trava: SMTP lento não segura a curadoria; e-mail nunca desfaz um envio gravado
			self::avisar( $estado['avisar'] );
		}
		return $r;
	}

	private static function enviar_travado( int $user_id, array $dados, int $evento_id, array &$estado ) {
		$v = self::validar( $user_id, $dados, $evento_id ); // de novo, já dentro da trava: cota e posse valem agora
		if ( is_wp_error( $v ) ) {
			return $v;
		}
		if ( 0 === $evento_id ) {
			$igual = self::duplicado( $user_id, $v );
			if ( $igual ) { // clique duplo / reenvio: devolve o evento que já existe e solta as imagens desta requisição
				self::descartar_soltas( $user_id, self::ids_recebidos( $dados ) );
				return [ 'evento_id' => $igual, 'resultado' => 'novo' ];
			}
		}
		$img = self::imagens( $user_id, $dados, $evento_id );
		if ( is_wp_error( $img ) ) {
			return $img;
		}

		$campos = $v['campos'];
		$ctx    = [ 'origem' => 'organizador', 'envio' => true, 'capa_id' => $img['capa'], 'local_pendente_de' => $user_id ];
		$local_atual = $evento_id ? (int) get_post_meta( $evento_id, '_agenda_local_id', true ) : 0;
		$reaproveita = $v['novo_local'] && $local_atual > 0 && self::e_local_pendente_de( $local_atual, $user_id ) ? $local_atual : 0;
		if ( $v['novo_local'] ) {
			$campos['local_id'] = $reaproveita;
			$ctx['local_novo']  = 0 === $reaproveita;
		}
		$ok = EventoDados::validar( $evento_id, $campos, $user_id, $ctx );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		try {
			return $evento_id ? self::atualizar( $user_id, $evento_id, $v, $campos, $img, $reaproveita, $estado ) : self::criar( $user_id, $v, $campos, $img, $estado );
		} catch ( \Throwable $e ) {
			return self::erro_generico();
		}
	}

	private static function e_local_pendente_de( int $id, int $user_id ): bool {
		$l = get_post( $id );
		return $l instanceof \WP_Post && 'agenda_local' === $l->post_type && 'pending' === $l->post_status && (int) $l->post_author === $user_id;
	}

	/** Mesmo autor, mesmo título, mesma primeira data, pendente e enviado há pouco ⇒ é o mesmo envio. */
	private static function duplicado( int $user_id, array $v ): int {
		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'agenda_evento' AND post_status = 'pending' AND post_author = %d ORDER BY ID DESC LIMIT 10", $user_id )
		);
		foreach ( $ids as $id ) {
			$em = (string) get_post_meta( (int) $id, '_agenda_enviado_em', true );
			if ( '' === $em || time() - ( new \DateTimeImmutable( $em, wp_timezone() ) )->getTimestamp() > self::JANELA_DUPLICADO_S ) {
				continue;
			}
			$o = Ocorrencias::do_evento( (int) $id );
			if ( wp_specialchars_decode( (string) get_post_field( 'post_title', (int) $id ) ) === wp_specialchars_decode( $v['titulo'] ) && $o && $o[0]->inicio === $v['ocorrencias'][0]['inicio'] ) {
				return (int) $id;
			}
		}
		return 0;
	}

	private static function criar( int $user_id, array $v, array $campos, array $img, array &$estado ) {
		$local_criado = 0;
		$evento       = 0;
		try {
			if ( $v['novo_local'] ) {
				$local_criado       = self::criar_local( $user_id, $v['novo_local'] );
				$campos['local_id'] = $local_criado;
			}
			$evento = wp_insert_post(
				wp_slash(
					[
						'post_type'      => 'agenda_evento',
						'post_status'    => 'pending',
						'post_author'    => $user_id,
						'post_title'     => $v['titulo'],
						'post_content'   => $v['descricao'],
						'comment_status' => 'closed',
						'ping_status'    => 'closed',
						// Tudo que decide a restrição já na primeira gravação (nunca um instante visível para todos os curadores).
						'meta_input'     => [
							'_agenda_origem'          => 'organizador',
							'_agenda_gratuito'        => $campos['gratuito'],
							'_agenda_pediu_patrocinio' => $v['pediu_patrocinio'],
							'_agenda_enviado_em'      => current_time( 'mysql' ),
						],
					]
				),
				true
			);
			if ( is_wp_error( $evento ) || ! $evento ) {
				throw new \RuntimeException( 'evento' );
			}
			$evento = (int) $evento;
			self::gravar_corpo( $evento, $campos, $img, $v );
			if ( ! Limite::consumir( self::chave_limite( $user_id ), self::maximo_por_dia(), DAY_IN_SECONDS ) ) {
				self::desfazer( $evento, $local_criado, $img );
				return Limite::disponivel( self::chave_limite( $user_id ), self::maximo_por_dia() )
					? new \WP_Error( 'agenda_ocupado', 'Outra pessoa está mexendo neste item agora. Tente de novo.' )
					: new \WP_Error( 'agenda_limite', 'Você já enviou o máximo de eventos por hoje. Tente de novo amanhã.' );
			}
		} catch ( \Throwable $e ) {
			self::desfazer( $evento, $local_criado, $img );
			return self::erro_generico();
		}
		$estado['gravou'] = true; $estado['avisar'] = $evento;
		self::seguro( static function () use ( $user_id, $evento, $v, $local_criado ) {
			self::registrar( $user_id, $evento, 'enviado', [ 'origem' => 'organizador', 'restrito' => Patrocinio::restrito( $evento ), 'pediu_patrocinio' => $v['pediu_patrocinio'], 'local_novo' => $local_criado > 0 ] );
			if ( $local_criado ) {
				Log::registrar( $user_id, 'local_enviado', 'local', $local_criado );
			}
		} );
		return [ 'evento_id' => $evento, 'resultado' => 'novo' ];
	}

	/** Campos, capa, galeria, ligação dos anexos e ocorrências de um evento que já existe como post. */
	private static function gravar_corpo( int $evento, array $campos, array $img, array $v ): void {
		EventoDados::gravar( $evento, $campos + [ 'galeria' => $img['galeria'] ] );
		update_post_meta( $evento, '_thumbnail_id', $img['capa'] );
		Upload::vincular( $evento, array_merge( [ $img['capa'] ], $img['galeria'] ) );
		do_action( 'agenda_maisblog_envio_antes_de_ocorrencias', $evento );
		Ocorrencias::sincronizar( $evento, $v['ocorrencias'] );
	}

	private static function atualizar( int $user_id, int $evento, array $v, array $campos, array $img, int $reaproveita, array &$estado ) {
		$status_antes = (string) get_post_status( $evento );
		$local_antes  = (int) get_post_meta( $evento, '_agenda_local_id', true );
		$local_criado = 0;
		if ( $v['novo_local'] ) {
			if ( $reaproveita ) {
				wp_update_post( wp_slash( [ 'ID' => $reaproveita, 'post_title' => $v['novo_local']['nome'] ] ) );
				self::gravar_local( $reaproveita, $v['novo_local'] );
			} else {
				$local_criado = self::criar_local( $user_id, $v['novo_local'] );
			}
			$campos['local_id'] = $reaproveita ?: $local_criado;
		}
		$r = wp_update_post( wp_slash( [ 'ID' => $evento, 'post_title' => $v['titulo'], 'post_content' => $v['descricao'], 'post_status' => 'pending' ] ), true );
		if ( is_wp_error( $r ) || ! $r ) {
			self::desfazer( 0, $local_criado );
			return self::erro_generico();
		}
		$estado['gravou'] = true; // a linha do evento já mudou: daqui em diante nunca se limpam imagens pela falha
		// Pedido de patrocínio só no envio (C5): a edição não o liga nem o desliga (checkbox ausente não pode soltar o evento).
		try {
			$reenvio = 'pending' !== $status_antes;
			if ( $reenvio ) {
				update_post_meta( $evento, '_agenda_enviado_em', current_time( 'mysql' ) );
				delete_post_meta( $evento, '_agenda_motivo_rejeicao' );
			}
			$antes = EventoDados::estado( $evento );
			self::gravar_corpo( $evento, $campos, $img, $v );
		} catch ( \Throwable $e ) {
			if ( $local_criado && (int) get_post_meta( $evento, '_agenda_local_id', true ) !== $local_criado ) {
				self::desfazer( 0, $local_criado ); // o evento segue pendente com o que já foi gravado (ver docblock)
			}
			return self::erro_generico();
		}
		// Já gravado: o que vem agora é limpeza e registro, e nada disso pode transformar o envio em falha.
		self::seguro( static function () use ( $user_id, $evento, $img, $campos, $local_antes, $antes, $reenvio ) {
			Upload::descartar( self::substituidas( $user_id, $evento, $img['atuais'], array_merge( [ $img['capa'] ], $img['galeria'] ) ) );
			if ( $local_antes > 0 && $local_antes !== (int) $campos['local_id'] && self::e_local_pendente_de( $local_antes, $user_id ) && ! self::local_em_uso( $local_antes, $evento ) ) {
				self::apagar( $local_antes );
			}
			$mudados = array_keys( EventoDados::diferencas( $antes, EventoDados::estado( $evento ) )['depois'] );
			self::registrar( $user_id, $evento, $reenvio ? 'reenviado' : 'atualizado', [ 'campos' => $mudados, 'restrito' => Patrocinio::restrito( $evento ) ] );
		} );
		if ( $reenvio ) {
			$estado['avisar'] = $evento;
		}
		return [ 'evento_id' => $evento, 'resultado' => $reenvio ? 'reenviado' : 'atualizado' ];
	}

	// --- Local, avisos e limpeza ---------------------------------------------------------------------

	private static function criar_local( int $user_id, array $l ): int {
		$id = wp_insert_post( wp_slash( [ 'post_type' => 'agenda_local', 'post_status' => 'pending', 'post_author' => $user_id, 'post_title' => $l['nome'] ] ), true );
		if ( is_wp_error( $id ) || ! $id ) {
			throw new \RuntimeException( 'local' );
		}
		self::gravar_local( (int) $id, $l );
		return (int) $id;
	}

	private static function gravar_local( int $id, array $l ): void {
		foreach ( [ 'rua', 'numero', 'complemento', 'bairro' ] as $k ) {
			update_post_meta( $id, '_agenda_' . $k, $l[ $k ] );
		}
		wp_set_object_terms( $id, [ $l['cidade'] ], 'agenda_cidade' ); // nunca tax_input: o núcleo o descarta sem assign_terms
	}

	private static function local_em_uso( int $local, int $exceto ): bool {
		global $wpdb;
		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_agenda_local_id' AND meta_value = %s AND post_id <> %d LIMIT 1", (string) $local, $exceto ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Os dois avisos de evento novo: o recibo do organizador e o aviso aos curadores (só o dono, se restrito). Cada um isolado: falha de e-mail nunca desfaz nem esconde o envio. */
	private static function avisar( int $evento ): void {
		self::seguro( static fn() => Emails::evento_recebido( $evento ) );
		self::seguro( static fn() => Emails::novo_evento_curadores( $evento ) );
	}

	/** Roda um passo pós-gravação: qualquer exceção vira linha de erro_log (sem dado pessoal) e o envio segue de pé. */
	private static function seguro( callable $fn ): void {
		try {
			$fn();
		} catch ( \Throwable $e ) {
			error_log( 'agenda-maisblog: passo pos-gravacao do envio falhou (' . get_class( $e ) . ')' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	/** IDs de imagem que a requisição trouxe (capa e galeria), sem validar nada. */
	private static function ids_recebidos( array $dados ): array {
		return array_map( 'absint', array_merge( [ $dados['capa_id'] ?? 0 ], is_array( $dados['galeria_ids'] ?? null ) ? $dados['galeria_ids'] : [] ) );
	}

	/**
	 * ÚNICO jeito de a tela limpar imagens: apaga só uploads do próprio usuário que NÃO estão ligados a nenhum
	 * evento (pai 0). Nunca use Upload::descartar direto num erro: ele apaga qualquer upload, ligado ou não.
	 *
	 * @return int Quantas imagens foram apagadas.
	 */
	public static function descartar_soltas( int $user_id, array $ids ): int {
		$soltas = [];
		foreach ( array_unique( array_filter( array_map( 'absint', $ids ) ) ) as $id ) {
			clean_post_cache( $id );
			if ( Upload::pertence( $id, $user_id ) && 0 === (int) get_post_field( 'post_parent', $id ) ) {
				$soltas[] = $id;
			}
		}
		Upload::descartar( $soltas );
		return count( $soltas );
	}

	private static function registrar( int $user_id, int $evento, string $acao, array $dados ): void {
		Log::registrar( $user_id, $acao, 'evento', $evento, $dados ); // só IDs, nomes de campos e flags: nada pessoal
	}

	/** Desfaz o que ESTA chamada criou. A exclusão definitiva da Guarda só abre para o ID exato, só durante a chamada. */
	private static function desfazer( int $evento, int $local, array $img = [] ): void {
		foreach ( [ $evento, $local ] as $id ) {
			if ( $id > 0 ) {
				self::apagar( $id );
			}
		}
		// O núcleo solta o pai dos anexos no banco, mas não limpa o cache deles: quem ler a seguir precisa ver "sem pai".
		foreach ( array_merge( [ (int) ( $img['capa'] ?? 0 ) ], (array) ( $img['galeria'] ?? [] ) ) as $anexo ) {
			if ( $anexo > 0 ) {
				clean_post_cache( (int) $anexo );
			}
		}
	}

	private static function apagar( int $id ): void {
		$liberar = static fn( $liberado, $post ) => $post instanceof \WP_Post && (int) $post->ID === $id ? true : $liberado;
		add_filter( 'agenda_maisblog_permitir_exclusao', $liberar, 10, 2 );
		try {
			wp_delete_post( $id, true );
		} finally {
			remove_filter( 'agenda_maisblog_permitir_exclusao', $liberar, 10 );
		}
	}
}
