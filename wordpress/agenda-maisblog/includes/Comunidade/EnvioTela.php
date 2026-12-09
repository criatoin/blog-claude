<?php
namespace MaisBlog\Agenda\Comunidade;

use MaisBlog\Agenda\EventoDados;
use MaisBlog\Agenda\Vista\EnvioVista;

defined( 'ABSPATH' ) || exit;

/**
 * Tela /agenda/enviar/ (e o "em breve" de /agenda/meus-eventos/): a fronteira pública do envio de eventos.
 *
 * POST (gancho `agenda_maisblog_post_enviar`, já com login e perfil completo garantidos por Paginas), nesta ordem:
 * acesso (organizador ou equipe, não bloqueado) → edição só da própria submissão → tamanho do corpo ANTES do nonce →
 * nonce → honeypot → Envio::validar → imagens (só depois da validação; cada arquivo gasta a cota diária) → Envio::enviar
 * → PRG para a confirmação. Nada é criado antes de o nonce valer; nenhuma imagem é processada antes de os campos valerem.
 *
 * Imagens: o que esta requisição criou e NÃO chegou a Envio::enviar (falha no 2º arquivo, recusa do enviar) é apagado só com
 * Envio::descartar_soltas (nunca Upload::descartar cru). Envio::enviar já limpa o que recebeu em falha anterior à gravação.
 */
final class EnvioTela {

	/** Imagens por usuário por dia (capa + galeria, contadas por arquivo). */
	public const MAX_IMAGENS_DIA = 30;

	/** Campos do formulário (dentro de `agenda[...]`) que seguem para o Envio. */
	private const CAMPOS = [ 'titulo', 'descricao', 'categoria', 'local_id', 'novo_local', 'gratuito', 'preco', 'link_ingresso', 'classificacao', 'instagram', 'site', 'pediu_patrocinio', 'regra' ];

	/** @var array Resultado do POST desta requisição: valores, erros, nao_encontrado, confirmado. Vazio = estado normal. */
	private static array $resultado = [];

	public static function iniciar(): void {
		add_action( 'agenda_maisblog_post_enviar', [ self::class, 'tratar_post' ] );
		add_filter( 'agenda_maisblog_render_enviar', [ self::class, 'render' ] );
		add_filter( 'agenda_maisblog_render_meus-eventos', [ self::class, 'render_meus_eventos' ] );
	}

	// --- Acesso ---------------------------------------------------------------------------

	/** '' = pode enviar; 'bloqueado' | 'sem_permissao' = recusado. Mesma regra do Envio (que a repete por dentro). */
	private static function acesso( int $user_id ): string {
		if ( $user_id <= 0 || ! ( Organizador::e_so_organizador( $user_id ) || Organizador::e_conta_da_equipe( $user_id ) ) ) {
			return 'sem_permissao';
		}
		if ( Organizador::bloqueado( $user_id ) ) {
			return 'bloqueado';
		}
		return Organizador::perfil_completo( $user_id ) ? '' : 'sem_permissao';
	}

	/** `?editar=`: null se ausente; número (0 se lixo) se presente. */
	private static function editar_id(): ?int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só escolhe qual submissão mostrar; a posse é conferida por Envio::pode_editar.
		return isset( $_GET['editar'] ) && is_string( $_GET['editar'] ) ? absint( wp_unslash( $_GET['editar'] ) ) : null;
	}

	// --- POST -------------------------------------------------------------------------------

	public static function tratar_post(): void {
		self::$resultado = [];
		$user = get_current_user_id();
		if ( '' !== self::acesso( $user ) ) {
			return; // a tela mostra o motivo; nada é lido do POST
		}
		$editar = self::editar_id();
		if ( null !== $editar && ! Envio::pode_editar( $user, $editar ) ) {
			self::$resultado = [ 'nao_encontrado' => true ];
			return;
		}
		$editar = (int) $editar;

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- o nonce é conferido logo abaixo, depois do tamanho.
		$post   = wp_unslash( $_POST );
		$agenda = isset( $post['agenda'] ) && is_array( $post['agenda'] ) ? array_intersect_key( $post['agenda'], array_flip( self::CAMPOS ) ) : [];
		$tamanho = isset( $_SERVER['CONTENT_LENGTH'] ) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
		// phpcs:enable

		// 1. Corpo grande demais: o PHP já descartou $_POST e $_FILES, então não há nonce nem arquivo para ver.
		if ( ! Envio::requisicao_cabe( $tamanho ) || ( $tamanho > 0 && empty( $_POST ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			self::falhar( $agenda, [ '_geral' => 'Os arquivos passaram do tamanho permitido. Envie imagens de até 5 MB.' ] );
			return;
		}
		// 2. Nonce.
		$nonce = isset( $post['agenda_enviar_nonce'] ) && is_string( $post['agenda_enviar_nonce'] ) ? $post['agenda_enviar_nonce'] : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'agenda_enviar' ) ) {
			self::falhar( $agenda, [ '_geral' => 'A página expirou. Confira os dados e envie de novo.' ] );
			return;
		}
		// 3. Isca: o robô recebe a mesma tela de sucesso, sem evento, sem imagem e sem gastar cota.
		$isca = $post['agenda_url_extra'] ?? '';
		if ( Envio::e_robo( [ 'agenda_url_extra' => $isca ] ) ) {
			self::$resultado = [ 'confirmado' => true ];
			return;
		}

		$dados = self::dados( $agenda, $editar );
		$erros = [];
		// Forma dos arquivos (sem processar nada): capa obrigatória em evento novo; galeria até 4.
		$capa    = self::arquivo_enviado( $_FILES['agenda_capa'] ?? null ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
		$galeria = self::arquivos_enviados( $_FILES['agenda_galeria'] ?? null ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
		if ( 0 === $editar && null === $capa ) {
			$erros['capa'] = 'Escolha a imagem de capa do evento.';
		}
		if ( count( $galeria ) > Envio::MAX_GALERIA ) {
			$erros['galeria'] = 'A galeria aceita até 4 imagens.';
		}
		// 4. Validação dos campos. Nenhuma imagem foi processada ainda.
		try {
			$v = Envio::validar( $user, $dados, $editar );
		} catch ( \Throwable $e ) {
			$v = new \WP_Error( 'agenda_erro', 'Não foi possível enviar o evento agora. Tente de novo.' );
		}
		if ( is_wp_error( $v ) ) {
			$erros += self::erro_do_campo( $v ) + [];
		}
		if ( $erros ) {
			self::falhar( $agenda, $erros );
			return;
		}

		// 5. Imagens (cada arquivo gasta a cota diária e passa pelo Upload).
		$ids = [];
		try {
			$erro_img = null;
			$capa_id  = 0;
			if ( null !== $capa ) {
				$r = self::processar( $capa, $user, 'capa' );
				if ( is_wp_error( $r ) ) {
					$erro_img = [ 'capa' => $r->get_error_message() ];
				} else {
					$ids[]   = $r;
					$capa_id = $r;
				}
			}
			$galeria_ids = [];
			if ( ! $erro_img ) {
				foreach ( $galeria as $arq ) {
					$r = self::processar( $arq, $user, 'galeria' );
					if ( is_wp_error( $r ) ) {
						$erro_img = [ 'galeria' => $r->get_error_message() ];
						break;
					}
					$ids[]         = $r;
					$galeria_ids[] = $r;
				}
			}
			if ( $erro_img ) {
				Envio::descartar_soltas( $user, $ids );
				self::falhar( $agenda, $erro_img );
				return;
			}
		} catch ( \Throwable $e ) {
			Envio::descartar_soltas( $user, $ids );
			self::falhar( $agenda, [ '_geral' => 'Não foi possível receber as imagens agora. Tente de novo.' ] );
			return;
		}
		if ( $capa_id > 0 ) {
			$dados['capa_id'] = $capa_id;
		}
		if ( $galeria_ids ) {
			$dados['galeria_ids'] = $galeria_ids; // substitui a galeria
		} elseif ( $editar > 0 && ! empty( $post['agenda_remover_galeria'] ) ) {
			$dados['galeria_ids'] = []; // limpa
		} // senão a chave fica ausente: mantém a atual

		// 6. Envio. enviar() apaga as imagens que recebeu se falhar antes de gravar; a limpeza daqui é só para o que escapar (exceção).
		try {
			$r = Envio::enviar( $user, $dados, $editar );
		} catch ( \Throwable $e ) {
			Envio::descartar_soltas( $user, $ids );
			self::falhar( $agenda, [ '_geral' => 'Não foi possível enviar o evento agora. Tente de novo.' ] );
			return;
		}
		if ( is_wp_error( $r ) ) {
			Envio::descartar_soltas( $user, $ids );
			self::falhar( $agenda, self::erro_do_campo( $r ) );
			return;
		}
		self::redirecionar( Links::enviar( 0, (int) $r['evento_id'] ) ); // PRG: recarregar a confirmação não reenvia nada
	}

	/** Payload do Envio a partir do formulário. A cidade do evento é sempre a do local (existente ou novo). */
	private static function dados( array $agenda, int $editar ): array {
		$dados = $agenda;
		if ( $editar > 0 ) {
			unset( $dados['pediu_patrocinio'] ); // só vale na criação
		}
		$local_id = isset( $dados['local_id'] ) && is_scalar( $dados['local_id'] ) ? absint( $dados['local_id'] ) : 0;
		if ( $local_id > 0 ) {
			$slugs           = wp_get_object_terms( $local_id, 'agenda_cidade', [ 'fields' => 'slugs' ] );
			$dados['cidade'] = is_array( $slugs ) && $slugs ? (string) $slugs[0] : '';
			unset( $dados['novo_local'] );
		} else {
			$novo            = isset( $dados['novo_local'] ) && is_array( $dados['novo_local'] ) ? $dados['novo_local'] : [];
			$dados['cidade'] = isset( $novo['cidade'] ) && is_scalar( $novo['cidade'] ) ? sanitize_title( (string) $novo['cidade'] ) : '';
			unset( $dados['local_id'] );
		}
		$dados['agenda_url_extra'] = '';
		return $dados;
	}

	/** Gasta a cota de imagens e entrega o arquivo ao Upload. @return int|\WP_Error ID do anexo. */
	private static function processar( array $arquivo, int $user_id, string $papel ) {
		if ( ! Limite::consumir( 'img:' . $user_id, self::MAX_IMAGENS_DIA, DAY_IN_SECONDS ) ) {
			return new \WP_Error( 'agenda_limite_imagens', 'Você atingiu o limite de imagens por hoje. Tente de novo amanhã.' );
		}
		return Upload::da_requisicao( $arquivo, $user_id, $papel );
	}

	/** Um item de $_FILES com arquivo escolhido (UPLOAD_ERR_NO_FILE ⇒ null). Formato inesperado segue para o Upload recusar. */
	private static function arquivo_enviado( $arq ): ?array {
		if ( ! is_array( $arq ) || ! isset( $arq['error'] ) ) {
			return null;
		}
		if ( is_array( $arq['error'] ) ) {
			return [ 'error' => UPLOAD_ERR_PARTIAL ]; // formato inesperado (campo repetido): o Upload recusa com a mensagem de envio interrompido
		}
		return UPLOAD_ERR_NO_FILE === (int) $arq['error'] ? null : $arq;
	}

	/** `agenda_galeria[]` no formato transposto do PHP vira uma lista de itens (os vazios ficam de fora). */
	private static function arquivos_enviados( $arq ): array {
		if ( ! is_array( $arq ) || ! isset( $arq['error'] ) ) {
			return [];
		}
		if ( ! is_array( $arq['error'] ) ) {
			$um = self::arquivo_enviado( $arq );
			return $um ? [ $um ] : [];
		}
		$lista = [];
		foreach ( array_keys( $arq['error'] ) as $i ) {
			$item = [];
			foreach ( [ 'name', 'type', 'tmp_name', 'error', 'size' ] as $k ) {
				$item[ $k ] = is_array( $arq[ $k ] ?? null ) ? ( $arq[ $k ][ $i ] ?? null ) : null;
			}
			if ( is_array( $item['error'] ) ) {
				continue; // aninhamento inesperado: ignorado
			}
			if ( UPLOAD_ERR_NO_FILE !== (int) $item['error'] ) {
				$lista[] = $item;
			}
		}
		return $lista;
	}

	/** Erro do Envio/EventoDados ⇒ [campo => mensagem]. */
	private static function erro_do_campo( \WP_Error $e ): array {
		$mapa = [
			'agenda_titulo'          => 'titulo',
			'agenda_descricao'       => 'descricao',
			'agenda_sem_categoria'   => 'categoria',
			'agenda_preco'           => 'preco',
			'agenda_link'            => 'links',
			'agenda_sem_local'       => 'local',
			'agenda_local_novo'      => 'local',
			'agenda_sem_cidade'      => 'local',
			'agenda_ocorrencias'     => 'regra',
			'agenda_datas_passadas'  => 'regra',
			'agenda_regra_invalida'  => 'regra',
			'agenda_capa_pequena'    => 'capa',
			'agenda_sem_capa'        => 'capa',
			'agenda_imagem_invalida' => 'capa',
			'agenda_galeria'         => 'galeria',
		];
		return [ $mapa[ $e->get_error_code() ] ?? '_geral' => $e->get_error_message() ];
	}

	/** Guarda valores e erros para a tela (a pessoa não perde o que digitou). */
	private static function falhar( array $agenda, array $erros ): void {
		self::$resultado = [ 'valores' => $agenda, 'erros' => $erros ];
	}

	// --- Tela ------------------------------------------------------------------------------------

	/** Filtro `agenda_maisblog_render_enviar`. */
	public static function render( $html ): string {
		$user   = get_current_user_id();
		$motivo = self::acesso( $user );
		if ( '' !== $motivo ) {
			return EnvioVista::indisponivel( $motivo );
		}
		$r = self::$resultado;
		if ( ! empty( $r['nao_encontrado'] ) ) {
			return EnvioVista::nao_encontrado();
		}
		if ( ! empty( $r['confirmado'] ) ) {
			return EnvioVista::confirmacao();
		}
		$editar = self::editar_id();
		if ( null !== $editar && ! Envio::pode_editar( $user, $editar ) ) {
			return EnvioVista::nao_encontrado(); // inexistente e de outra pessoa: a mesma resposta
		}
		$editar = (int) $editar;
		if ( isset( $r['valores'] ) ) {
			return EnvioVista::render( (array) $r['valores'], (array) ( $r['erros'] ?? [] ), $editar );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só mostra a confirmação do PRÓPRIO evento (posse conferida abaixo).
		$enviado = isset( $_GET['enviado'] ) && is_string( $_GET['enviado'] ) ? absint( wp_unslash( $_GET['enviado'] ) ) : 0;
		if ( $enviado > 0 && self::e_envio_proprio( $user, $enviado ) ) {
			return EnvioVista::confirmacao( (string) get_post_field( 'post_title', $enviado ), '1' !== (string) get_post_meta( $enviado, '_agenda_gratuito', true ) );
		}
		return EnvioVista::render( $editar > 0 ? self::valores_do_evento( $editar ) : [], [], $editar );
	}

	/** Filtro `agenda_maisblog_render_meus-eventos`: no MVP só "em breve" e o contato. */
	public static function render_meus_eventos( $html ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só escolhe um aviso e um destino que o EnvioVista revalida.
		$painel = isset( $_GET['painel'] ) && '1' === $_GET['painel'];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ir = isset( $_GET['ir'] ) && is_string( $_GET['ir'] ) ? sanitize_text_field( wp_unslash( $_GET['ir'] ) ) : '';
		return EnvioVista::em_breve( $painel, $ir );
	}

	/** Evento da comunidade, deste usuário. */
	private static function e_envio_proprio( int $user_id, int $evento_id ): bool {
		$p = get_post( $evento_id );
		return $p instanceof \WP_Post && 'agenda_evento' === $p->post_type && (int) $p->post_author === $user_id
			&& 'organizador' === get_post_meta( $evento_id, '_agenda_origem', true );
	}

	/** Valores de uma submissão própria para pré-preencher a edição. */
	private static function valores_do_evento( int $id ): array {
		$meta   = static fn( string $k ) => get_post_meta( $id, $k, true );
		$cats   = wp_get_object_terms( $id, 'agenda_categoria', [ 'fields' => 'slugs' ] );
		$regra  = $meta( '_agenda_regra' );
		$v      = [
			'titulo'           => (string) get_post_field( 'post_title', $id ),
			'descricao'        => (string) get_post_field( 'post_content', $id ),
			'categoria'        => is_array( $cats ) && $cats ? (string) $cats[0] : '',
			'gratuito'         => filter_var( $meta( '_agenda_gratuito' ), FILTER_VALIDATE_BOOLEAN ) ? '1' : '0',
			'pediu_patrocinio' => filter_var( $meta( '_agenda_pediu_patrocinio' ), FILTER_VALIDATE_BOOLEAN ) ? '1' : '',
			'regra'            => is_array( $regra ) && $regra ? $regra : [ 'tipo' => 'unico' ],
		];
		foreach ( EventoDados::META_TEXTO as $campo => $chave ) {
			if ( ! in_array( $campo, EventoDados::CAMPOS_PESSOAIS, true ) ) {
				$v[ $campo ] = (string) $meta( $chave );
			}
		}
		$local_id = (int) $meta( '_agenda_local_id' );
		$local    = $local_id > 0 ? get_post( $local_id ) : null;
		if ( $local instanceof \WP_Post && 'agenda_local' === $local->post_type ) {
			if ( 'publish' === $local->post_status ) {
				$v['local_id'] = (string) $local_id;
			} elseif ( 'pending' === $local->post_status && (int) $local->post_author === (int) get_post_field( 'post_author', $id ) ) {
				$cidades       = wp_get_object_terms( $local_id, 'agenda_cidade', [ 'fields' => 'slugs' ] );
				$v['local_id'] = 'novo'; // o local novo ainda pendente volta como "outro local" já preenchido
				$v['novo_local'] = [
					'nome'        => (string) $local->post_title,
					'rua'         => (string) get_post_meta( $local_id, '_agenda_rua', true ),
					'numero'      => (string) get_post_meta( $local_id, '_agenda_numero', true ),
					'complemento' => (string) get_post_meta( $local_id, '_agenda_complemento', true ),
					'bairro'      => (string) get_post_meta( $local_id, '_agenda_bairro', true ),
					'cidade'      => is_array( $cidades ) && $cidades ? (string) $cidades[0] : '',
				];
			}
		}
		return $v;
	}

	/** Ponto único de saída (testável: o filtro `wp_redirect` dos testes lança no lugar do exit). */
	private static function redirecionar( string $url ): void {
		wp_safe_redirect( $url );
		exit;
	}
}
