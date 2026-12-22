<?php
namespace MaisBlog\Agenda\Admin;

use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Curadoria;
use MaisBlog\Agenda\EventoDados;

defined( 'ABSPATH' ) || exit;

/**
 * Tela mínima de rejeição (motivo obrigatório). Só saída: quem decide é Curadoria, que revalida tudo.
 * Evento inexistente, de outro tipo, restrito para quem não é o dono ou visto por quem não é equipe
 * produzem EXATAMENTE a mesma resposta ("Item não encontrado."), sem o ID nem o título.
 */
final class RejeitarVista {

	public static function render( int $id, int $user_id ): string {
		$erro = Curadoria::situacao( $id, $user_id );
		if ( $erro && in_array( $erro->get_error_code(), [ 'agenda_nao_encontrado', 'agenda_sem_permissao' ], true ) ) {
			return self::moldura( '<p>' . esc_html__( 'Item não encontrado.', 'agenda-maisblog' ) . '</p>' );
		}
		if ( $erro ) { // já decidido: o ator já passou por pode_ver, então pode saber quem decidiu
			return self::moldura( '<p>' . esc_html( $erro->get_error_message() ) . '</p><p><a href="' . esc_url( Links::pendentes() ) . '">' . esc_html__( 'Voltar para os pendentes', 'agenda-maisblog' ) . '</a></p>' );
		}
		$titulo = (string) get_post_field( 'post_title', $id );
		ob_start();
		?>
		<p>
			<?php
			printf(
				/* translators: %s: título do evento */
				esc_html__( 'Você vai rejeitar o evento %s. O organizador recebe o motivo por e-mail.', 'agenda-maisblog' ),
				'<strong>' . esc_html( $titulo ) . '</strong>'
			);
			?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="agenda-rejeitar__form">
			<input type="hidden" name="action" value="agenda_rejeitar">
			<input type="hidden" name="evento" value="<?php echo esc_attr( (string) $id ); ?>">
			<input type="hidden" name="versao" value="<?php echo esc_attr( EventoDados::versao( $id ) ); ?>">
			<?php echo wp_nonce_field( 'agenda_rejeitar_' . $id, '_wpnonce', false, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<p>
				<label for="agenda-motivo"><strong><?php esc_html_e( 'Motivo da rejeição (obrigatório)', 'agenda-maisblog' ); ?></strong></label><br>
				<textarea id="agenda-motivo" name="motivo" rows="6" cols="60" maxlength="1000" required class="large-text"></textarea>
			</p>
			<p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Rejeitar evento', 'agenda-maisblog' ); ?></button>
				<a class="button" href="<?php echo esc_url( Links::pendentes() ); ?>"><?php esc_html_e( 'Cancelar', 'agenda-maisblog' ); ?></a>
			</p>
		</form>
		<?php
		return self::moldura( (string) ob_get_clean() );
	}

	private static function moldura( string $miolo ): string {
		return '<div class="wrap agenda-rejeitar"><h1>' . esc_html__( 'Rejeitar evento', 'agenda-maisblog' ) . '</h1>' . $miolo . '</div>';
	}
}
