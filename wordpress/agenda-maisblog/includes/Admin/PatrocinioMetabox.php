<?php
namespace MaisBlog\Agenda\Admin;

use MaisBlog\Agenda\Log;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Patrocinio;

defined( 'ABSPATH' ) || exit;

/**
 * Caixa "Patrocínio e destaque" do evento: só o dono (cap agenda_patrocinio concedida ao usuário) a vê e grava.
 * Curador e administrador sem a cap nem veem a caixa; um POST forjado também não grava (salvar() confere de novo).
 */
final class PatrocinioMetabox {

	public const NIVEIS = [ 'nenhum', 'patrocinado', 'destaque_cidade', 'destaque_regional' ];

	public static function iniciar(): void {
		add_action( 'add_meta_boxes_agenda_evento', [ self::class, 'registrar_metabox' ] );
		add_action( 'save_post_agenda_evento', [ self::class, 'ao_salvar_post' ], 20, 2 );
	}

	public static function registrar_metabox(): void {
		if ( ! Patrocinio::e_dono( get_current_user_id() ) ) {
			return;
		}
		add_meta_box( 'agenda_patrocinio', __( 'Patrocínio e destaque', 'agenda-maisblog' ), [ self::class, 'renderizar' ], 'agenda_evento', 'side', 'default' );
	}

	public static function renderizar( \WP_Post $post ): void {
		$nivel = (string) get_post_meta( $post->ID, '_agenda_nivel_patrocinio', true );
		$nivel = in_array( $nivel, self::NIVEIS, true ) ? $nivel : 'nenhum';
		$de    = (string) get_post_meta( $post->ID, '_agenda_patrocinio_de', true );
		$ate   = (string) get_post_meta( $post->ID, '_agenda_patrocinio_ate', true );
		$obs   = (string) get_post_meta( $post->ID, '_agenda_patrocinio_obs', true );
		$rotulos = [
			'nenhum'            => __( 'Nenhum', 'agenda-maisblog' ),
			'patrocinado'       => __( 'Patrocinado (só o selo)', 'agenda-maisblog' ),
			'destaque_cidade'   => __( 'Destaque da cidade (topo)', 'agenda-maisblog' ),
			'destaque_regional' => __( 'Destaque regional (topo, todas as cidades)', 'agenda-maisblog' ),
		];
		wp_nonce_field( 'agenda_patrocinio_' . $post->ID, 'agenda_patrocinio_nonce' );
		?>
		<p><label for="agenda-patrocinio-nivel"><strong><?php esc_html_e( 'Nível', 'agenda-maisblog' ); ?></strong></label><br>
			<select id="agenda-patrocinio-nivel" name="agenda_patrocinio_nivel">
				<?php foreach ( $rotulos as $valor => $rotulo ) : ?>
					<option value="<?php echo esc_attr( $valor ); ?>"<?php selected( $nivel, $valor ); ?>><?php echo esc_html( $rotulo ); ?></option>
				<?php endforeach; ?>
			</select></p>
		<p><label for="agenda-patrocinio-de"><strong><?php esc_html_e( 'Começa em', 'agenda-maisblog' ); ?></strong></label><br>
			<input type="date" id="agenda-patrocinio-de" name="agenda_patrocinio_de" value="<?php echo esc_attr( $de ); ?>"><br>
			<span class="description"><?php esc_html_e( 'Vazio = 30 dias antes da próxima data do evento.', 'agenda-maisblog' ); ?></span></p>
		<p><label for="agenda-patrocinio-ate"><strong><?php esc_html_e( 'Vale até', 'agenda-maisblog' ); ?></strong></label><br>
			<input type="date" id="agenda-patrocinio-ate" name="agenda_patrocinio_ate" value="<?php echo esc_attr( $ate ); ?>"><br>
			<span class="description"><?php esc_html_e( 'Vazio = até a última data do evento.', 'agenda-maisblog' ); ?></span></p>
		<p><label for="agenda-patrocinio-obs"><strong><?php esc_html_e( 'Observação interna', 'agenda-maisblog' ); ?></strong></label><br>
			<textarea id="agenda-patrocinio-obs" name="agenda_patrocinio_obs" rows="3" class="widefat"><?php echo esc_textarea( $obs ); ?></textarea></p>
		<?php
	}

	/** Gancho de save_post_agenda_evento: repassa o POST a salvar() (que confere dono e nonce). */
	public static function ao_salvar_post( int $post_id, \WP_Post $post ): void {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['agenda_patrocinio_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- conferido em salvar().
			return;
		}
		self::salvar( $post_id, wp_unslash( $_POST ), get_current_user_id() ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- salvar() valida e sanitiza.
	}

	/**
	 * Grava nível, validade e observação. Só o dono, com o nonce da caixa.
	 *
	 * @param array $post Campos já sem slashes: agenda_patrocinio_nonce, _nivel, _de, _ate, _obs.
	 */
	public static function salvar( int $post_id, array $post, int $ator ): bool {
		if ( 'agenda_evento' !== get_post_type( $post_id ) || ! Patrocinio::e_dono( $ator ) ) {
			return false;
		}
		$nonce = isset( $post['agenda_patrocinio_nonce'] ) && is_string( $post['agenda_patrocinio_nonce'] ) ? $post['agenda_patrocinio_nonce'] : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'agenda_patrocinio_' . $post_id ) ) {
			return false;
		}
		$texto = static fn( string $k ): string => isset( $post[ $k ] ) && is_scalar( $post[ $k ] ) ? trim( (string) $post[ $k ] ) : '';

		$nivel = $texto( 'agenda_patrocinio_nivel' );
		$nivel = in_array( $nivel, self::NIVEIS, true ) ? $nivel : 'nenhum';

		$ate = $texto( 'agenda_patrocinio_ate' );
		$d   = \DateTimeImmutable::createFromFormat( '!Y-m-d', $ate );
		$ate = ( $d && $d->format( 'Y-m-d' ) === $ate ) ? $ate : '';
		$ultima = Ocorrencias::ultima_data( $post_id );
		if ( '' !== $ate && null !== $ultima && $ate > substr( $ultima, 0, 10 ) ) {
			$ate = substr( $ultima, 0, 10 ); // não vale além da última data do evento.
		}

		$de  = $texto( 'agenda_patrocinio_de' );
		$dd  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $de );
		$de  = ( $dd && $dd->format( 'Y-m-d' ) === $de ) ? $de : '';
		if ( '' !== $de && '' !== $ate && $de > $ate ) {
			$de = ''; // início depois do fim não faz sentido: volta ao padrão (30 dias antes).
		}

		update_post_meta( $post_id, '_agenda_nivel_patrocinio', $nivel );
		update_post_meta( $post_id, '_agenda_patrocinio_de', $de );
		update_post_meta( $post_id, '_agenda_patrocinio_ate', $ate );
		update_post_meta( $post_id, '_agenda_patrocinio_obs', sanitize_textarea_field( $texto( 'agenda_patrocinio_obs' ) ) );
		Log::registrar( $ator, 'patrocinio', 'evento', $post_id, [ 'nivel' => $nivel, 'de' => $de, 'ate' => $ate ] ); // a observação nunca vai para o log.
		return true;
	}
}
