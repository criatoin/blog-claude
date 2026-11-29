<?php
namespace MaisBlog\Agenda;

defined( 'ABSPATH' ) || exit;

/**
 * Registro de ações dos curadores (tabela agenda_log).
 */
final class Log {

	/**
	 * Grava uma ação.
	 *
	 * @param int    $ator        ID do usuário que agiu.
	 * @param string $acao        Ex.: cadastrado_por_curador, editado, cancelado_data, cancelado_serie, local_mesclado, encerrado.
	 * @param string $tipo        Tipo da entidade (evento, local...).
	 * @param int    $entidade_id ID da entidade.
	 * @param array  $dados       Detalhes (serializados como JSON).
	 */
	public static function registrar( int $ator, string $acao, string $tipo, int $entidade_id, array $dados = [] ): void {
		global $wpdb;
		$wpdb->insert(
			Instalador::tabela_log(),
			[
				'ator_user_id' => $ator,
				'acao'         => $acao,
				'tipo_entidade' => $tipo,
				'entidade_id'  => $entidade_id,
				'dados'        => (string) wp_json_encode( $dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'created_at'   => current_time( 'mysql' ),
			],
			[ '%d', '%s', '%s', '%d', '%s', '%s' ]
		);
	}

	/**
	 * Entradas da entidade, mais recente primeiro (empate: maior id primeiro).
	 *
	 * @return object[] Objetos {id, ator_user_id, acao, tipo_entidade, entidade_id, dados (array), created_at}.
	 */
	public static function da_entidade( string $tipo, int $id ): array {
		global $wpdb;
		$tabela = Instalador::tabela_log();
		$linhas = (array) $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$tabela} WHERE tipo_entidade = %s AND entidade_id = %d ORDER BY created_at DESC, id DESC", $tipo, $id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		foreach ( $linhas as $l ) {
			$decodificado = json_decode( (string) $l->dados, true );
			$l->dados     = is_array( $decodificado ) ? $decodificado : [];
		}
		return $linhas;
	}
}
