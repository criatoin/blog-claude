<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

/**
 * Evento com pedido ou nível de patrocínio: invisível e intocável para todo curador que
 * não seja o dono (usuário com agenda_patrocinio concedida AO USUÁRIO, nunca ao papel).
 *
 * Autoridade da permissão: restrito() (lê a fonte, nunca a derivada). A meta
 * _agenda_restrito é só uma derivada para filtrar listas por SQL.
 */
final class Patrocinio {

	public const META_RESTRITO = '_agenda_restrito';

	/** Metas que mudam a decisão de restrição. */
	private const CHAVES_FONTE = [ '_agenda_pediu_patrocinio', '_agenda_nivel_patrocinio', EventoDados::META_EDICAO, '_agenda_gratuito', '_agenda_origem' ];

	/** Caps de meta que a restrição bloqueia (meta-caps do núcleo e os nomes do tipo). */
	private const CAPS_BLOQUEADAS = [
		'edit_post',
		'read_post',
		'delete_post',
		'publish_post',
		'edit_agenda_item',
		'read_agenda_item',
		'delete_agenda_item',
	];

	public static function iniciar(): void {
		add_filter( 'map_meta_cap', [ self::class, 'mapear' ], 10, 4 );
		add_action( 'pre_get_posts', [ self::class, 'filtrar_lista_do_painel' ] );
		add_action( 'load-post.php', [ self::class, 'bloquear_edicao_direta' ] );
		add_filter( 'wp_count_posts', [ self::class, 'filtrar_contagem' ], 10, 2 );
		add_filter( 'the_title', [ self::class, 'ocultar_titulo' ], 1, 2 );
		add_filter( 'pre_months_dropdown_query', [ self::class, 'meses_sem_restritos' ], 10, 2 );
		add_filter( 'wp_setup_nav_menu_item', [ self::class, 'tratar_item_de_menu' ] );
		add_action( 'save_post_agenda_evento', [ self::class, 'ao_salvar_evento' ] );
		add_action( 'wp_ajax_menu-quick-search', [ self::class, 'menu_item_de_restrito' ], 1 );
		add_filter( 'wp_insert_post_data', [ self::class, 'proteger_item_salvo' ], 10, 2 );
		add_filter( 'update_post_metadata', [ self::class, 'proteger_meta_do_item' ], 10, 3 );
		foreach ( [ 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ] as $gancho ) {
			add_action( $gancho, [ self::class, 'meta_mudou' ], 10, 3 );
		}
	}

	/**
	 * O evento pediu ou tem patrocínio (inclusive em edição pendente)? Ou é PAGO e veio de um organizador
	 * (B3, decisão do dono: só ele aprova evento pago da comunidade; sem a meta de gratuito conta como pago).
	 * Ponto único da decisão: mudar a regra do que é restrito é mexer só aqui.
	 */
	public static function restrito( int $evento_id ): bool {
		if ( 'organizador' === get_post_meta( $evento_id, '_agenda_origem', true ) && '1' !== (string) get_post_meta( $evento_id, '_agenda_gratuito', true ) ) {
			return true;
		}
		if ( get_post_meta( $evento_id, '_agenda_pediu_patrocinio', true ) ) {
			return true;
		}
		$nivel = (string) get_post_meta( $evento_id, '_agenda_nivel_patrocinio', true );
		if ( '' !== $nivel && 'nenhum' !== $nivel ) {
			return true;
		}
		$edicao = get_post_meta( $evento_id, EventoDados::META_EDICAO, true );
		return is_array( $edicao ) && ! empty( $edicao['pediu_patrocinio'] );
	}

	/**
	 * Nível de patrocínio em vigor: o gravado, ou 'nenhum' se a validade (_agenda_patrocinio_ate, Y-m-d) já passou.
	 * Validade vazia = vale enquanto houver ocorrência. A restrição (restrito()) NÃO depende da validade:
	 * o evento continua só do dono (decisão 14a).
	 */
	public static function nivel_efetivo( int $evento_id, \DateTimeImmutable $agora ): string {
		$nivel = (string) get_post_meta( $evento_id, '_agenda_nivel_patrocinio', true );
		if ( ! in_array( $nivel, [ 'patrocinado', 'destaque_cidade', 'destaque_regional' ], true ) ) {
			return 'nenhum';
		}
		$ate = (string) get_post_meta( $evento_id, '_agenda_patrocinio_ate', true );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ate ) && $ate < $agora->setTimezone( wp_timezone() )->format( 'Y-m-d' ) ) {
			return 'nenhum';
		}
		return $nivel;
	}

	/** save_post_agenda_evento: todo evento novo ou salvo ganha a derivada ('1' ou '0'). */
	public static function ao_salvar_evento( $post_id ): void {
		self::atualizar_restrito( (int) $post_id );
	}

	/**
	 * Recalcula a derivada de TODOS os eventos (carga de dados antigos, importações, SQL direto).
	 * Roda na atualização do plugin. Devolve quantos eventos reindexou.
	 */
	public static function reindexar(): int {
		global $wpdb;
		$lote  = max( 1, (int) apply_filters( 'agenda_maisblog_reindexar_lote', self::LOTE_REINDEXAR ) );
		$total = 0;
		$ultimo = 0;
		do {
			$ids = array_map(
				'intval',
				(array) $wpdb->get_col(
					$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'agenda_evento' AND ID > %d ORDER BY ID ASC LIMIT %d", $ultimo, $lote )
				)
			);
			if ( ! $ids ) {
				break;
			}
			_prime_post_caches( $ids, false, true );
			foreach ( $ids as $id ) {
				self::atualizar_restrito( $id );
			}
			$total += count( $ids );
			$ultimo = (int) end( $ids );
		} while ( count( $ids ) === $lote );
		return $total;
	}

	/** Eventos por rodada da reindexação (filtro agenda_maisblog_reindexar_lote). */
	private const LOTE_REINDEXAR = 200;

	/** Grava a derivada _agenda_restrito ('1' restrito, '0' livre; ausente = desconhecido = oculto). */
	public static function atualizar_restrito( int $evento_id ): void {
		if ( 'agenda_evento' !== get_post_type( $evento_id ) ) {
			return;
		}
		update_post_meta( $evento_id, self::META_RESTRITO, self::restrito( $evento_id ) ? '1' : '0' );
	}

	/** Ganchos de added/updated/deleted_post_meta: só as chaves-fonte; _agenda_restrito não reentra. */
	public static function meta_mudou( $a, $objeto_id, $chave ): void {
		if ( ! in_array( $chave, self::CHAVES_FONTE, true ) ) {
			return;
		}
		if ( 0 === (int) $objeto_id ) {
			// delete_post_meta_by_key(): os ganchos vêm com objeto 0; refaz tudo.
			self::reindexar();
			return;
		}
		self::atualizar_restrito( (int) $objeto_id );
	}

	/**
	 * Só a cap do próprio usuário conta: cap herdada de papel não faz dono e uma entrada de
	 * $user->caps que é o nome de um papel (papel chamado agenda_patrocinio) também não.
	 */
	public static function e_dono( int $user_id ): bool {
		$usuario = $user_id > 0 ? get_userdata( $user_id ) : false;
		if ( ! $usuario || empty( $usuario->caps['agenda_patrocinio'] ) ) {
			return false;
		}
		return ! wp_roles()->is_role( 'agenda_patrocinio' );
	}

	public static function pode_ver( int $user_id, int $evento_id ): bool {
		return ! self::restrito( $evento_id ) || self::e_dono( $user_id );
	}

	/** map_meta_cap: restrito + não dono => do_not_allow. */
	public static function mapear( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, self::CAPS_BLOQUEADAS, true ) || empty( $args[0] ) ) {
			return $caps;
		}
		$id = is_object( $args[0] ) ? (int) ( $args[0]->ID ?? 0 ) : (int) $args[0];
		if ( $id <= 0 || 'agenda_evento' !== get_post_type( $id ) || ! self::restrito( $id ) || self::e_dono( (int) $user_id ) ) {
			return $caps;
		}
		// Ler o que já está no ar segue a visibilidade normal (spec 9); só o que ninguém pode ver fica bloqueado.
		if ( in_array( $cap, [ 'read_post', 'read_agenda_item' ], true ) && 'publish' === get_post_status( $id ) ) {
			return $caps;
		}
		return [ 'do_not_allow' ];
	}

	/** Cláusula de meta_query que FALHA FECHADO: só passa a derivada que existe e vale '0'. */
	public static function meta_query_nao_restrito(): array {
		return [ 'key' => self::META_RESTRITO, 'value' => '0', 'compare' => '=' ];
	}

	/** IDs dos eventos que um não dono não pode ver: restritos E sem derivada (desconhecidos). */
	private static function ids_ocultos(): array {
		global $wpdb;
		return array_map(
			'intval',
			(array) $wpdb->get_col(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type = 'agenda_evento'
					AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = %s AND m.meta_value = '0' )",
					self::META_RESTRITO
				)
			)
		);
	}

	/** A consulta pode devolver agenda_evento? */
	private static function pode_trazer_evento( \WP_Query $q ): bool {
		$tipo = $q->get( 'post_type' );
		if ( is_array( $tipo ) ) {
			return in_array( 'agenda_evento', $tipo, true ) || in_array( 'any', $tipo, true );
		}
		if ( '' === $tipo || null === $tipo ) {
			return $q->is_tax() || $q->is_search();
		}
		return 'agenda_evento' === $tipo || 'any' === $tipo;
	}

	/**
	 * Nega por padrão: TODA consulta do painel (principal ou não, ajax incluído) que possa devolver
	 * evento esconde, para o não dono, o que é restrito ou sem derivada. Consultas internas do plugin
	 * saem da regra com o argumento de código `agenda_incluir_restritos => true` (booleano estrito;
	 * a consulta principal o ignora, e variáveis de requisição nunca o criam).
	 */
	public static function filtrar_lista_do_painel( \WP_Query $q ): void {
		$usuario = get_current_user_id();
		if ( ! is_admin() || $usuario <= 0 || self::e_dono( $usuario ) || ! self::pode_trazer_evento( $q ) ) {
			return;
		}
		if ( ! $q->is_main_query() && true === $q->get( 'agenda_incluir_restritos' ) ) {
			return;
		}
		$tipo  = $q->get( 'post_type' );
		$so_ev = 'agenda_evento' === $tipo || ( is_array( $tipo ) && 1 === count( $tipo ) && 'agenda_evento' === reset( $tipo ) );
		if ( $so_ev ) {
			$existente = $q->get( 'meta_query' );
			$nova      = [ 'relation' => 'AND', self::meta_query_nao_restrito() ];
			if ( is_array( $existente ) && $existente ) {
				$nova[] = $existente;
			}
			$q->set( 'meta_query', $nova );
			return;
		}
		// Consulta de vários tipos: só os eventos ocultos saem, os demais tipos seguem iguais.
		$fora = $q->get( 'post__not_in' );
		$q->set( 'post__not_in', array_values( array_unique( array_merge( is_array( $fora ) ? array_map( 'intval', $fora ) : [], self::ids_ocultos() ) ) ) );
	}

	/** Contagens do painel (Todos/Pendentes...) sem os restritos nem os sem derivada, para o não dono. */
	public static function filtrar_contagem( $contagem, $tipo ) {
		if ( 'agenda_evento' !== $tipo || ! is_admin() || self::e_dono( get_current_user_id() ) ) {
			return $contagem;
		}
		global $wpdb;
		$linhas = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.post_status, COUNT(*) AS n FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value = '0'
				WHERE p.post_type = 'agenda_evento'
				GROUP BY p.post_status",
				self::META_RESTRITO
			)
		);
		$novo = new \stdClass();
		foreach ( get_post_stati() as $status ) {
			$novo->$status = 0;
		}
		foreach ( $linhas as $l ) {
			$novo->{$l->post_status} = (int) $l->n;
		}
		return $novo;
	}

	/**
	 * Título de evento oculto some no painel (get_the_title em endpoints como o get-post-item do menu).
	 * O AUTOR do evento continua vendo o título do próprio envio.
	 */
	public static function ocultar_titulo( $titulo, $id = 0 ) {
		$usuario = get_current_user_id();
		if ( ! $id || $usuario <= 0 || 'agenda_evento' !== get_post_type( (int) $id ) || 'publish' === get_post_status( (int) $id ) || self::pode_ver( $usuario, (int) $id ) || (int) get_post_field( 'post_author', (int) $id ) === $usuario ) {
			return $titulo; // publicado: o título já é público (spec 9)
		}
		return '';
	}

	/** O item de menu aponta para um evento que o usuário atual não pode ver? */
	private static function item_aponta_para_oculto( int $item_id ): bool {
		// Sem usuário atual (WP-CLI sem --user, cron, importadores) é código confiável: nada é revertido.
		if ( $item_id <= 0 || get_current_user_id() <= 0 || 'nav_menu_item' !== get_post_type( $item_id ) ) {
			return false;
		}
		$evento = (int) get_post_meta( $item_id, '_menu_item_object_id', true );
		return 'agenda_evento' === get_post_meta( $item_id, '_menu_item_object', true )
			&& $evento > 0 && 'agenda_evento' === get_post_type( $evento ) && ! self::pode_ver( get_current_user_id(), $evento );
	}

	/**
	 * Salvar o menu (nav-menus.php) como não dono: o formulário posta os campos que escondemos em branco;
	 * o que já estava gravado (rótulo, dica, descrição) é mantido byte a byte.
	 */
	public static function proteger_item_salvo( $dados, $postarr ) {
		if ( ! is_array( $dados ) || 'nav_menu_item' !== ( $dados['post_type'] ?? '' ) || empty( $postarr['ID'] ) || ! self::item_aponta_para_oculto( (int) $postarr['ID'] ) ) {
			return $dados;
		}
		$atual = get_post( (int) $postarr['ID'] );
		if ( ! $atual ) {
			return $dados;
		}
		$dados['post_title']   = wp_slash( $atual->post_title );
		$dados['post_excerpt'] = wp_slash( $atual->post_excerpt );
		$dados['post_content'] = wp_slash( $atual->post_content );
		return $dados;
	}

	/**
	 * Idem para as metas do item que o formulário também devolve (classes, xfn, alvo, url) e para o próprio
	 * alvo (type/object/object_id): o núcleo grava essas metas ANTES de wp_update_post() e na ordem type,
	 * object_id, object, ..., então ao chegar aqui o alvo gravado ainda é o antigo; como a gravação do alvo é
	 * recusada, o item continua apontando para o evento oculto e as gravações seguintes também são recusadas.
	 */
	public static function proteger_meta_do_item( $verificacao, $objeto_id, $chave ) {
		$chaves = [ '_menu_item_classes', '_menu_item_xfn', '_menu_item_target', '_menu_item_url', '_menu_item_type', '_menu_item_object_id', '_menu_item_object' ];
		if ( null !== $verificacao || ! in_array( $chave, $chaves, true ) ) {
			return $verificacao;
		}
		return self::item_aponta_para_oculto( (int) $objeto_id ) ? true : $verificacao;
	}

	/**
	 * O tipo vem do post APONTADO (get_post_type), nunca de menu-item-object: o núcleo não confere esse rótulo.
	 * wp_setup_nav_menu_item, em TODO contexto (site, painel, REST, ajax): item de menu que aponta para
	 * evento que o usuário atual não pode ler (restrito não publicado para não dono, rascunho para o
	 * visitante...) fica com a aparência que o núcleo dá a um item cujo objeto não existe: inválido (o site
	 * o descarta; REST e painel o mostram como inválido), sem link, com o rótulo do tipo e título pela regra
	 * do núcleo (título gravado no item, senão "#ID (no title)"), nunca o título real do evento. Evento
	 * publicado segue visível para todos (spec 9); dono e quem pode ler (curador num rascunho livre) não mudam.
	 */
	public static function tratar_item_de_menu( $item ) {
		if (
			! is_object( $item ) || empty( $item->object_id )
			|| 'post_type' !== ( $item->type ?? '' )
		) {
			return $item;
		}
		$evento = (int) $item->object_id;
		if ( 'agenda_evento' !== get_post_type( $evento ) || 'publish' === get_post_status( $evento ) || user_can( get_current_user_id(), 'read_post', $evento ) ) {
			return $item;
		}
		$proprio           = (string) ( $item->post_title ?? '' );
		$tipo              = get_post_type_object( 'agenda_evento' );
		$item->title       = '' === $proprio ? sprintf( __( '#%d (no title)' ), $evento ) : $proprio; // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
		$item->url         = '';
		$item->type_label  = $tipo ? $tipo->labels->singular_name : 'agenda_evento';
		$item->_invalid    = true;
		return $item;
	}

	/**
	 * Ação ajax menu-quick-search / get-post-item: para evento restrito responde exatamente como o núcleo
	 * responde para um ID inexistente (roda o próprio código dele com um ID que não existe e devolve o
	 * ID pedido no lugar). Mantém a checagem de permissão do handler do núcleo.
	 */
	public static function menu_item_de_restrito(): void {
		$tipo = isset( $_POST['type'] ) && is_string( $_POST['type'] ) ? $_POST['type'] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( 'get-post-item' !== $tipo || ! isset( $_POST['ID'] ) || ! is_scalar( $_POST['ID'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		$id = (int) $_POST['ID']; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$tipo_objeto = isset( $_POST['object_type'] ) && is_string( $_POST['object_type'] ) ? $_POST['object_type'] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		// O núcleo só olha o ID neste ramo quando object_type é um post type; item de taxonomia fica com ele.
		if ( ! post_type_exists( $tipo_objeto ) || $id <= 0 || 'agenda_evento' !== get_post_type( $id ) || self::pode_ver( get_current_user_id(), $id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( -1 );
		}
		require_once ABSPATH . 'wp-admin/includes/nav-menu.php';
		$pedido       = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$pedido['ID'] = self::ID_FANTASMA;
		ob_start();
		_wp_ajax_menu_quick_search( $pedido );
		echo str_replace( self::ID_FANTASMA, (string) $id, (string) ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		wp_die();
	}

	/** Meses do filtro da lista de eventos sem os meses que só existem por causa de eventos ocultos. */
	public static function meses_sem_restritos( $meses, $tipo ) {
		if ( 'agenda_evento' !== $tipo || false !== $meses || ! is_admin() || self::e_dono( get_current_user_id() ) ) {
			return $meses;
		}
		global $wpdb;
		$lixeira = ( isset( $_GET['post_status'] ) && 'trash' === $_GET['post_status'] ) ? '' : " AND p.post_status != 'trash'"; // phpcs:ignore WordPress.Security.NonceVerification
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT YEAR( p.post_date ) AS year, MONTH( p.post_date ) AS month FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value = '0'
				WHERE p.post_type = 'agenda_evento' AND p.post_status != 'auto-draft'{$lixeira}
				ORDER BY p.post_date DESC",
				self::META_RESTRITO
			)
		);
	}

	/** Valor que o núcleo nunca encontra: o ID de um restrito é trocado por ele antes do post.php agir. */
	private const ID_FANTASMA = '9223372036854775807';

	/** Ações do post.php cujo nonce é por ID (update/trash/untrash/delete e a trava de edição). */
	private const PREFIXOS_NONCE = [ 'update-post_', 'trash-post_', 'untrash-post_', 'delete-post_', 'lock-post_' ];

	/**
	 * load-post.php: para o não dono, o ID de um evento restrito é trocado (em $_GET, $_POST e $_REQUEST)
	 * por um ID que não existe. Daí o próprio post.php do núcleo trata o pedido, em TODA ação, exatamente
	 * como trata um ID inexistente (mesmas mensagens, códigos e redirecionamentos). Não responde nada aqui.
	 */
	public static function bloquear_edicao_direta(): void {
		$usuario   = get_current_user_id();
		$originais = [];
		foreach ( [ [ '_GET', 'post' ], [ '_POST', 'post_ID' ], [ '_REQUEST', 'post' ], [ '_REQUEST', 'post_ID' ] ] as [ $global, $chave ] ) {
			if ( ! isset( $GLOBALS[ $global ][ $chave ] ) || ! is_scalar( $GLOBALS[ $global ][ $chave ] ) ) {
				continue;
			}
			$id = (int) $GLOBALS[ $global ][ $chave ];
			if ( $id > 0 && 'agenda_evento' === get_post_type( $id ) && ! self::pode_ver( $usuario, $id ) ) {
				$GLOBALS[ $global ][ $chave ] = self::ID_FANTASMA;
				$originais[]                  = $id;
			}
		}
		if ( ! $originais ) {
			return;
		}
		// Nonce que o curador tinha para o ID real (link guardado de antes da restrição): vira o nonce
		// válido do ID fantasma, para o núcleo seguir o mesmo caminho de um ID apagado COM nonce válido.
		// Nonce que não confere com o ID real fica como está (o núcleo dá o mesmo "link expirou").
		foreach ( [ '_GET', '_POST', '_REQUEST' ] as $global ) {
			if ( ! isset( $GLOBALS[ $global ]['_wpnonce'] ) || ! is_string( $GLOBALS[ $global ]['_wpnonce'] ) ) {
				continue;
			}
			foreach ( array_unique( $originais ) as $id ) {
				foreach ( self::PREFIXOS_NONCE as $prefixo ) {
					if ( wp_verify_nonce( $GLOBALS[ $global ]['_wpnonce'], $prefixo . $id ) ) {
						$GLOBALS[ $global ]['_wpnonce'] = wp_create_nonce( $prefixo . self::ID_FANTASMA );
						continue 3;
					}
				}
			}
		}
	}
}
