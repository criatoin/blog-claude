<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

final class Tipos {

	/** slug => nome */
	public const CIDADES = [
		'americana'            => 'Americana',
		'santa-barbara-doeste' => "Santa Bárbara d'Oeste",
		'nova-odessa'          => 'Nova Odessa',
	];

	public const CATEGORIAS = [ 'Show', 'Teatro', 'Festa', 'Infantil', 'Gastronomia', 'Esporte', 'Cultura', 'Curso/Oficina', 'Feira' ];

	/** true enquanto o Instalador semeia as cidades fixas. */
	public static bool $instalando = false;

	/** Filtro de xmlrpc_allow_post_type_writes: a Agenda não aceita escrita externa. */
	public static function bloquear_xmlrpc( $permitido, $tipo ) {
		// O núcleo passa o objeto WP_Post_Type; aceita também o slug.
		$nome = $tipo instanceof \WP_Post_Type ? $tipo->name : (string) $tipo;
		return self::e_tipo_da_agenda( $nome ) ? false : $permitido;
	}

	public static function e_tipo_da_agenda( string $tipo ): bool {
		return in_array( $tipo, [ 'agenda_evento', 'agenda_local' ], true );
	}

	/** Filtro de pre_insert_term: cidades são fixas, só o instalador pode criá-las. */
	public static function bloquear_cidade_nova( $termo, $taxonomia ) {
		if ( 'agenda_cidade' !== $taxonomia || self::$instalando ) {
			return $termo;
		}
		return new \WP_Error( 'agenda_cidade_fixa', 'As cidades da Agenda são fixas.' );
	}

	private static function caps_tipo(): array {
		return [
			'edit_post'              => 'edit_agenda_item',
			'read_post'              => 'read_agenda_item',
			'delete_post'            => 'delete_agenda_item',
			'edit_posts'             => 'edit_agenda_itens',
			'edit_others_posts'      => 'edit_others_agenda_itens',
			'publish_posts'          => 'publish_agenda_itens',
			'read_private_posts'     => 'read_private_agenda_itens',
			'delete_posts'           => 'delete_agenda_itens',
			'delete_private_posts'   => 'delete_private_agenda_itens',
			'delete_published_posts' => 'delete_published_agenda_itens',
			'delete_others_posts'    => 'delete_others_agenda_itens',
			'edit_private_posts'     => 'edit_private_agenda_itens',
			'edit_published_posts'   => 'edit_published_agenda_itens',
		];
	}

	/** Caps primitivas dos post types (concedidas a quem tem agenda_curar). */
	public static function caps_primitivas(): array {
		$caps = self::caps_tipo();
		unset( $caps['edit_post'], $caps['read_post'], $caps['delete_post'] );
		return array_values( $caps );
	}

	public static function registrar(): void {
		$objetos = [ 'agenda_evento', 'agenda_local' ];

		$base = [
			'public'              => true,
			'exclude_from_search' => true,
			'show_in_rest'        => false,
			'has_archive'         => false,
			'capability_type'     => [ 'agenda_item', 'agenda_itens' ],
			'capabilities'        => self::caps_tipo(),
			'map_meta_cap'        => true,
		];

		register_post_type(
			'agenda_evento',
			$base + [
				'label'     => 'Eventos',
				'supports'  => [ 'title', 'editor', 'thumbnail' ],
				'rewrite'   => [ 'slug' => 'agenda/evento', 'with_front' => false ],
				'menu_icon' => 'dashicons-calendar-alt',
				'show_in_nav_menus' => false, // eventos são dinâmicos: ninguém os linka a partir de menus
			]
		);
		register_post_type(
			'agenda_local',
			$base + [
				'label'     => 'Locais',
				'supports'  => [ 'title' ],
				'rewrite'   => [ 'slug' => 'agenda/local', 'with_front' => false ],
				'menu_icon' => 'dashicons-location',
			]
		);

		register_post_status(
			'agenda_rejeitado',
			[
				'label'                     => 'Rejeitado',
				'public'                    => false,
				'internal'                  => false,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				'label_count'               => _n_noop( 'Rejeitado <span class="count">(%s)</span>', 'Rejeitados <span class="count">(%s)</span>', 'agenda-maisblog' ),
			]
		);

		// Taxonomias privadas (sem rewrite/URL/sitemap): só Consulta e a rota /agenda/ listam.
		register_taxonomy(
			'agenda_cidade',
			$objetos,
			[
				'label'              => 'Cidades',
				'public'             => false, // sem URL própria: a lista pública é a rota /agenda/<cidade>/ (Publico)
				'publicly_queryable' => false,
				'show_ui'            => true,
				'show_in_nav_menus'  => false,
				'hierarchical'       => false,
				'show_in_rest'       => false,
				'show_admin_column'  => true,
				'meta_box_cb'        => false, // cidade só pelo campo próprio de cada metabox
				'show_in_quick_edit' => false,
				'query_var'          => false, // `agenda_cidade` é a query var da rota pública da lista (Publico)
				'rewrite'            => false,
				// Cidades são fixas: ninguém renomeia nem apaga (apagar tiraria a cidade de todos os itens).
				'capabilities'       => [ 'edit_terms' => 'do_not_allow', 'delete_terms' => 'do_not_allow' ] + self::caps_termos(),
			]
		);

		register_taxonomy(
			'agenda_categoria',
			$objetos,
			[
				'label'              => 'Categorias da Agenda',
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => true,
				'meta_box_cb'        => false, // categoria só pelo campo próprio do metabox do evento
				'show_in_quick_edit' => false,
				'show_in_nav_menus'  => false,
				'hierarchical'       => false,
				'show_in_rest'       => false,
				'show_admin_column'  => true,
				'query_var'          => false,
				'rewrite'            => false,
				'capabilities'       => self::caps_termos(),
			]
		);

		self::registrar_meta();
	}

	private static function caps_termos(): array {
		return [
			'manage_terms' => 'agenda_curar',
			'edit_terms'   => 'agenda_curar',
			'delete_terms' => 'agenda_curar',
			'assign_terms' => 'agenda_curar',
		];
	}

	private static function registrar_meta(): void {
		$ev = 'agenda_evento';
		$lc = 'agenda_local';

		$def = static function ( string $tipo, string $chave, string $tipo_meta, callable $sanitize ): void {
			register_post_meta(
				$tipo,
				$chave,
				[
					'single'            => true,
					'type'              => $tipo_meta,
					'show_in_rest'      => false,
					'sanitize_callback' => $sanitize,
					'auth_callback'     => '__return_false', // Nenhum canal externo (XML-RPC, REST, campos personalizados) grava; o PHP do plugin usa update_post_meta().
				]
			);
		};

		$texto = static fn( $v ) => sanitize_text_field( (string) $v );
		$area  = static fn( $v ) => sanitize_textarea_field( (string) $v );
		$url   = static fn( $v ) => esc_url_raw( (string) $v, [ 'http', 'https' ] );
		$bool  = static fn( $v ) => (bool) filter_var( $v, FILTER_VALIDATE_BOOLEAN );
		$int   = static fn( $v ) => absint( $v );
		$data  = static fn( $v ) => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $v ) ? (string) $v : '';
		$dt    = static fn( $v ) => preg_match( '/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', (string) $v ) ? (string) $v : '';
		$enum  = static fn( array $ok, string $padrao ) => static fn( $v ) => in_array( (string) $v, $ok, true ) ? (string) $v : $padrao;

		$def( $ev, '_agenda_local_id', 'integer', $int );
		$def( $ev, '_agenda_gratuito', 'boolean', $bool );
		$def( $ev, '_agenda_preco', 'string', $texto );
		$def( $ev, '_agenda_link_ingresso', 'string', $url );
		$def( $ev, '_agenda_classificacao', 'string', $enum( [ 'livre', '10', '12', '14', '16', '18' ], 'livre' ) );
		$def( $ev, '_agenda_instagram', 'string', $url );
		$def( $ev, '_agenda_site', 'string', $url );
		$def(
			$ev,
			'_agenda_galeria',
			'array',
			static fn( $v ) => array_slice( array_map( 'intval', is_array( $v ) ? array_values( $v ) : [] ), 0, 4 )
		);
		// Estrutura validada na Task 3; aqui só garante que é array.
		$def( $ev, '_agenda_regra', 'array', static fn( $v ) => is_array( $v ) ? $v : [] );
		$def( $ev, '_agenda_cancelado', 'boolean', $bool );
		$def( $ev, '_agenda_encerrado', 'boolean', $bool );
		$def( $ev, '_agenda_enviado_por_nome', 'string', $texto );
		$def( $ev, '_agenda_enviado_por_contato', 'string', $texto );
		$def( $ev, '_agenda_pediu_patrocinio', 'boolean', $bool );
		$def( $ev, '_agenda_nivel_patrocinio', 'string', $enum( [ 'nenhum', 'patrocinado', 'destaque_cidade', 'destaque_regional' ], 'nenhum' ) );
		$def( $ev, '_agenda_restrito', 'string', static fn( $v ) => ( $v && '0' !== (string) $v ) ? '1' : '0' ); // derivada de Patrocinio::restrito(): '1' ou '0'
		$def( $ev, '_agenda_patrocinio_de', 'string', $data );
		$def( $ev, '_agenda_patrocinio_ate', 'string', $data );
		$def( $ev, '_agenda_patrocinio_obs', 'string', $area );
		$def( $ev, '_agenda_motivo_rejeicao', 'string', $area );
		$def( $ev, '_agenda_aprovado_por', 'integer', $int );
		$def( $ev, '_agenda_aprovado_em', 'string', $dt );
		$def(
			$ev,
			'_agenda_decisao',
			'array',
			static fn( $v ) => is_array( $v ) ? [
				'decisao' => in_array( $v['decisao'] ?? '', [ 'aprovado', 'rejeitado' ], true ) ? $v['decisao'] : '',
				'por'     => absint( $v['por'] ?? 0 ),
				'em'      => $dt( $v['em'] ?? '' ),
			] : []
		); // quem decidiu e quando (aprovado ou rejeitado)
		$def( $ev, '_agenda_origem', 'string', $enum( [ 'curador', 'organizador' ], 'curador' ) );
		$def( $ev, '_agenda_enviado_em', 'string', $dt ); // quando o organizador enviou (ou reenviou) o evento
		$def( $ev, '_agenda_revisao', 'integer', $int );
		$def( $ev, '_agenda_edicao_pendente', 'array', static fn( $v ) => is_array( $v ) ? $v : [] );

		foreach ( [ '_agenda_cep', '_agenda_rua', '_agenda_numero', '_agenda_complemento', '_agenda_bairro' ] as $chave ) {
			$def( $lc, $chave, 'string', $texto );
		}
		$def( $lc, '_agenda_mesclado_em', 'integer', $int );
	}
}
