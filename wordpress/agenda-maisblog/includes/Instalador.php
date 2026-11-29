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

	/** Hook de ativação: registra os tipos antes de criar os termos. */
	public static function ativar_com_tipos(): void {
		Tipos::registrar();
		self::ativar();
	}

	/** Idempotente. Exige que Tipos::registrar() já tenha rodado. */
	public static function ativar(): void {
		self::criar_tabelas();
		self::criar_papeis();
		self::criar_termos_protegido();
		Cron::agendar();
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
