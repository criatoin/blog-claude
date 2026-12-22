<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

final class Instalador {

	public static function tabela_ocorrencias(): string {
		global $wpdb;
		return $wpdb->prefix . 'agenda_ocorrencias';
	}

	public static function tabela_log(): string {
		global $wpdb;
		return $wpdb->prefix . 'agenda_log';
	}

	/** true depois que verificar_versao() já rodou nesta requisição. */
	public static bool $ja_verificou = false;

	/**
	 * Hook de ativação: registra os tipos e as rotas antes de criar os termos e
	 * regravar as regras (o `init`, que normalmente as registra, já passou).
	 */
	public static function ativar_com_tipos(): void {
		Tipos::registrar();
		Publico::registrar_rotas();
		self::ativar();
	}

	/** Hook de desativação: tira o cron e descarta as regras gravadas (o WP as regera sem as nossas). */
	public static function desativar(): void {
		Cron::desagendar();
		delete_option( 'rewrite_rules' );
	}

	/**
	 * Caminho de atualização: arquivos novos não disparam o hook de ativação.
	 * Só em admin/cron/WP-CLI, uma vez por requisição, para não pesar no front-end.
	 */
	public static function verificar_versao(): void {
		if ( self::$ja_verificou ) {
			return;
		}
		if ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		self::$ja_verificou = true;
		if ( AGENDA_MAISBLOG_VERSAO === get_option( 'agenda_maisblog_versao' ) ) {
			return;
		}
		self::ativar_com_tipos();
		do_action( 'agenda_maisblog_atualizado' );
	}

	/** Idempotente. Exige que Tipos::registrar() já tenha rodado. */
	public static function ativar(): void {
		self::criar_tabelas();
		self::criar_papeis();
		self::criar_termos_protegido();
		Cron::agendar();
		// A derivada _agenda_restrito de quem veio da 0.1.0 é refeita em toda ativação (inclusive
		// desativar/reativar, que não passa por verificar_versao). Idempotente, em lotes, e ANTES de gravar a
		// versão: se estourar o tempo, a versão continua antiga e verificar_versao tenta de novo no próximo painel.
		// Limite conhecido: não há posição de retomada; uma reindexação que estoura o tempo sempre recomeça do
		// ID 0 a cada carga do painel (cada rodada é idempotente, só repete trabalho).
		Patrocinio::reindexar();
		update_option( 'agenda_maisblog_versao', AGENDA_MAISBLOG_VERSAO );
		flush_rewrite_rules();
	}

	private static function criar_tabelas(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$oc      = self::tabela_ocorrencias();
		$log     = self::tabela_log();

		dbDelta(
			"CREATE TABLE {$oc} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  evento_id BIGINT UNSIGNED NOT NULL,
  inicio DATETIME NOT NULL,
  fim DATETIME NOT NULL,
  cancelada TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY evento_id (evento_id),
  KEY inicio (inicio)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$log} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ator_user_id BIGINT UNSIGNED NOT NULL,
  acao VARCHAR(40) NOT NULL,
  tipo_entidade VARCHAR(20) NOT NULL,
  entidade_id BIGINT UNSIGNED NOT NULL,
  dados LONGTEXT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY entidade (tipo_entidade,entidade_id),
  KEY ator_user_id (ator_user_id)
) {$charset};"
		);
	}

	private static function criar_papeis(): void {
		if ( ! get_role( 'agenda_curador' ) ) {
			add_role(
				'agenda_curador',
				'Curador da Agenda',
				[
					'read'         => true,
					'agenda_curar' => true,
					'upload_files' => true,
				]
			);
		}

		if ( ! get_role( 'agenda_organizador' ) ) {
			add_role( 'agenda_organizador', 'Organizador da Agenda', [ 'read' => true ] );
		}

		foreach ( [ 'agenda_curador', 'administrator', 'editor' ] as $slug ) {
			$papel = get_role( $slug );
			if ( $papel ) {
				$papel->add_cap( 'agenda_curar' );
				foreach ( Tipos::caps_primitivas() as $cap ) {
					$papel->add_cap( $cap );
				}
			}
		}
	}

	/** Semeia termos liberando o bloqueio de cidades só durante a instalação. */
	private static function criar_termos_protegido(): void {
		Tipos::$instalando = true;
		try {
			self::criar_termos();
		} finally {
			Tipos::$instalando = false;
		}
	}

	private static function criar_termos(): void {
		foreach ( Tipos::CIDADES as $slug => $nome ) {
			if ( ! term_exists( $slug, 'agenda_cidade' ) ) {
				wp_insert_term( $nome, 'agenda_cidade', [ 'slug' => $slug ] );
			}
		}
		foreach ( Tipos::CATEGORIAS as $nome ) {
			$slug = sanitize_title( $nome );
			if ( ! term_exists( $slug, 'agenda_categoria' ) ) {
				wp_insert_term( $nome, 'agenda_categoria', [ 'slug' => $slug ] );
			}
		}
	}
}
