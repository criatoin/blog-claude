<?php
namespace MaisBlog\Agenda\Vista;

use MaisBlog\Agenda\Comunidade\Acesso;
use MaisBlog\Agenda\Comunidade\Organizador;
use MaisBlog\Agenda\Tipos;

defined( 'ABSPATH' ) || exit;

/**
 * HTML de /agenda/entrar/ (marcação semântica, classes BEM `agenda-form*`, sem desenho). Todo valor sai escapado.
 *
 * Estado esperado (montado por Comunidade\Login::render): passo (email|codigo|perfil), email, erro, erros[campo],
 * valores[campo], url, nonce_pedir, nonce_verificar, nonce_perfil, privacidade_url.
 */
final class EntrarVista {

	public static function render( array $estado ): string {
		switch ( $estado['passo'] ?? 'email' ) {
			case 'codigo':
				return self::passo_codigo( $estado );
			case 'perfil':
				return self::passo_perfil( $estado );
			default:
				return self::passo_email( $estado );
		}
	}

	private static function passo_email( array $e ): string {
		ob_start();
		?>
		<section class="agenda-form agenda-form--entrar">
			<h1 class="agenda-form__titulo"><?php esc_html_e( 'Entrar', 'agenda-maisblog' ); ?></h1>
			<?php echo self::aviso( (string) ( $e['erro'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- aviso() escapa. ?>
			<p class="agenda-form__ajuda"><?php esc_html_e( 'Informe seu e-mail e enviaremos um código de 6 dígitos para você entrar, sem senha.', 'agenda-maisblog' ); ?></p>
			<form class="agenda-form__form" method="post" action="<?php echo esc_url( (string) $e['url'] ); ?>">
				<input type="hidden" name="agenda_passo" value="pedir">
				<input type="hidden" name="<?php echo esc_attr( Acesso::CAMPO_NONCE ); ?>" value="<?php echo esc_attr( (string) $e['nonce_pedir'] ); ?>">
				<div class="agenda-form__campo">
					<label class="agenda-form__rotulo" for="agenda-email"><?php esc_html_e( 'E-mail', 'agenda-maisblog' ); ?></label>
					<input class="agenda-form__entrada" type="email" id="agenda-email" name="email" value="<?php echo esc_attr( (string) ( $e['email'] ?? '' ) ); ?>" maxlength="100" autocomplete="email" required>
				</div>
				<div class="agenda-form__isca" aria-hidden="true">
					<label for="agenda-site"><?php esc_html_e( 'Não preencha este campo', 'agenda-maisblog' ); ?></label>
					<input type="text" id="agenda-site" name="agenda_site" value="" tabindex="-1" autocomplete="off">
				</div>
				<button class="agenda-form__botao" type="submit"><?php esc_html_e( 'Receber código', 'agenda-maisblog' ); ?></button>
			</form>
			<div class="agenda-form__opcoes">
				<?php do_action( 'agenda_maisblog_login_opcoes' ); ?>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	private static function passo_codigo( array $e ): string {
		ob_start();
		?>
		<section class="agenda-form agenda-form--codigo">
			<h1 class="agenda-form__titulo"><?php esc_html_e( 'Digite o código', 'agenda-maisblog' ); ?></h1>
			<?php echo self::aviso( (string) ( $e['erro'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- aviso() escapa. ?>
			<p class="agenda-form__ajuda"><?php esc_html_e( 'Se o e-mail existir, enviamos um código de 6 dígitos para ele. O código vale por 15 minutos.', 'agenda-maisblog' ); ?></p>
			<form class="agenda-form__form" method="post" action="<?php echo esc_url( (string) $e['url'] ); ?>">
				<input type="hidden" name="agenda_passo" value="verificar">
				<input type="hidden" name="<?php echo esc_attr( Acesso::CAMPO_NONCE ); ?>" value="<?php echo esc_attr( (string) $e['nonce_verificar'] ); ?>">
				<input type="hidden" name="email" value="<?php echo esc_attr( (string) ( $e['email'] ?? '' ) ); ?>">
				<div class="agenda-form__campo">
					<label class="agenda-form__rotulo" for="agenda-codigo"><?php esc_html_e( 'Código de 6 dígitos', 'agenda-maisblog' ); ?></label>
					<input class="agenda-form__entrada agenda-form__entrada--codigo" type="text" id="agenda-codigo" name="codigo" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
				</div>
				<button class="agenda-form__botao" type="submit"><?php esc_html_e( 'Entrar', 'agenda-maisblog' ); ?></button>
			</form>
			<p class="agenda-form__ajuda"><a class="agenda-form__link" href="<?php echo esc_url( (string) $e['url'] ); ?>"><?php esc_html_e( 'Pedir um novo código', 'agenda-maisblog' ); ?></a></p>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	private static function passo_perfil( array $e ): string {
		$v     = (array) ( $e['valores'] ?? [] );
		$erros = (array) ( $e['erros'] ?? [] );
		$valor = static fn( string $k ): string => isset( $v[ $k ] ) && is_scalar( $v[ $k ] ) ? (string) $v[ $k ] : '';
		$erro  = static fn( string $k ): string => isset( $erros[ $k ] ) && is_string( $erros[ $k ] )
			? '<p class="agenda-form__erro" id="agenda-erro-' . esc_attr( $k ) . '" role="alert">' . esc_html( $erros[ $k ] ) . '</p>'
			: '';
		$url_aviso = (string) ( $e['privacidade_url'] ?? '' );

		ob_start();
		?>
		<section class="agenda-form agenda-form--perfil">
			<h1 class="agenda-form__titulo"><?php esc_html_e( 'Complete seu perfil', 'agenda-maisblog' ); ?></h1>
			<?php echo self::aviso( (string) ( $e['erro'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- aviso() escapa. ?>
			<p class="agenda-form__ajuda"><?php esc_html_e( 'Só na primeira vez. Estes dados ajudam a equipe a falar com você sobre os eventos enviados.', 'agenda-maisblog' ); ?></p>
			<form class="agenda-form__form" method="post" action="<?php echo esc_url( (string) $e['url'] ); ?>">
				<input type="hidden" name="agenda_passo" value="perfil">
				<input type="hidden" name="agenda_perfil_nonce" value="<?php echo esc_attr( (string) $e['nonce_perfil'] ); ?>">
				<div class="agenda-form__campo">
					<label class="agenda-form__rotulo" for="agenda-nome"><?php esc_html_e( 'Seu nome', 'agenda-maisblog' ); ?></label>
					<input class="agenda-form__entrada" type="text" id="agenda-nome" name="nome" value="<?php echo esc_attr( $valor( 'nome' ) ); ?>" maxlength="80" autocomplete="name" required>
					<?php echo $erro( 'nome' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>
				</div>
				<div class="agenda-form__campo">
					<label class="agenda-form__rotulo" for="agenda-whatsapp"><?php esc_html_e( 'WhatsApp (com DDD)', 'agenda-maisblog' ); ?></label>
					<input class="agenda-form__entrada" type="tel" id="agenda-whatsapp" name="whatsapp" value="<?php echo esc_attr( $valor( 'whatsapp' ) ); ?>" maxlength="20" autocomplete="tel" required>
					<?php echo $erro( 'whatsapp' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>
				</div>
				<div class="agenda-form__campo">
					<label class="agenda-form__rotulo" for="agenda-cidade"><?php esc_html_e( 'Cidade', 'agenda-maisblog' ); ?></label>
					<select class="agenda-form__entrada" id="agenda-cidade" name="cidade" required>
						<option value=""><?php esc_html_e( 'Escolha…', 'agenda-maisblog' ); ?></option>
						<?php foreach ( Tipos::CIDADES as $slug => $nome ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>"<?php echo $valor( 'cidade' ) === $slug ? ' selected' : ''; ?>><?php echo esc_html( $nome ); ?></option>
						<?php endforeach; ?>
						<option value="outra"<?php echo 'outra' === $valor( 'cidade' ) ? ' selected' : ''; ?>><?php esc_html_e( 'Outra cidade', 'agenda-maisblog' ); ?></option>
					</select>
					<?php echo $erro( 'cidade' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>
				</div>
				<div class="agenda-form__campo">
					<label class="agenda-form__rotulo" for="agenda-voce-e"><?php esc_html_e( 'Você é', 'agenda-maisblog' ); ?></label>
					<select class="agenda-form__entrada" id="agenda-voce-e" name="voce_e" required>
						<option value=""><?php esc_html_e( 'Escolha…', 'agenda-maisblog' ); ?></option>
						<?php foreach ( Organizador::VOCE_E as $chave => $rotulo ) : ?>
							<option value="<?php echo esc_attr( $chave ); ?>"<?php echo $valor( 'voce_e' ) === $chave ? ' selected' : ''; ?>><?php echo esc_html( $rotulo ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php echo $erro( 'voce_e' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>
				</div>
				<div class="agenda-form__campo agenda-form__campo--caixa">
					<input type="checkbox" id="agenda-aceite" name="aceite_privacidade" value="1"<?php echo '' !== $valor( 'aceite_privacidade' ) ? ' checked' : ''; ?> required>
					<label for="agenda-aceite">
						<?php
						if ( '' !== $url_aviso ) {
							printf(
								/* translators: %s: link "aviso de privacidade" */
								esc_html__( 'Li e aceito o %s.', 'agenda-maisblog' ),
								'<a class="agenda-form__link" href="' . esc_url( $url_aviso ) . '" target="_blank" rel="noopener">' . esc_html__( 'aviso de privacidade', 'agenda-maisblog' ) . '</a>'
							);
						} else {
							esc_html_e( 'Li e aceito o aviso de privacidade.', 'agenda-maisblog' );
						}
						?>
					</label>
					<?php echo $erro( 'aceite_privacidade' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>
				</div>
				<div class="agenda-form__campo agenda-form__campo--caixa">
					<input type="checkbox" id="agenda-novidades" name="novidades" value="1"<?php echo '' !== $valor( 'novidades' ) ? ' checked' : ''; ?>>
					<label for="agenda-novidades"><?php esc_html_e( 'Quero receber novidades do +blog (opcional)', 'agenda-maisblog' ); ?></label>
				</div>
				<button class="agenda-form__botao" type="submit"><?php esc_html_e( 'Salvar e continuar', 'agenda-maisblog' ); ?></button>
			</form>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/** Aviso em linha (escapado). Vazio ⇒ nada. */
	private static function aviso( string $mensagem ): string {
		return '' === $mensagem ? '' : '<p class="agenda-form__aviso agenda-form__aviso--erro" role="alert">' . esc_html( $mensagem ) . '</p>';
	}
}
