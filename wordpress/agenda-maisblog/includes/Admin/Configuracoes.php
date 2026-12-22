<?php
namespace MaisBlog\Agenda\Admin;

use MaisBlog\Agenda\Log;
use MaisBlog\Agenda\Patrocinio;

defined( 'ABSPATH' ) || exit;

/**
 * Agenda › Configurações: só o dono (cap agenda_patrocinio no próprio usuário). Contato exibido aos organizadores
 * e o cabeçalho que traz o IP real do visitante (atrás de proxy/CDN o REMOTE_ADDR é o do proxy, e todos os
 * limites de uso virariam um balde só). As opções só valem quando preenchidas; vazias, valem os padrões do código.
 */
final class Configuracoes {

	public const OPCAO_EMAIL    = 'agenda_maisblog_contato_email';
	public const OPCAO_WHATSAPP = 'agenda_maisblog_contato_whatsapp';
	public const OPCAO_CABECALHO = 'agenda_maisblog_cabecalho_ip';
	/** ID do anexo (imagem) usado no compartilhamento (og:image) da lista e da página "Como divulgar". */
	public const OPCAO_IMAGEM   = 'agenda_maisblog_imagem_compartilhamento';
	public const CABECALHOS     = [ 'REMOTE_ADDR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR' ];
	public const TELA           = 'agenda-configuracoes';

	public static function iniciar(): void {
		add_action( 'admin_menu', [ self::class, 'registrar_menu' ] );
		add_action( 'admin_post_agenda_configuracoes', [ self::class, 'tratar_salvar' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'enfileirar_midia' ] );
		add_filter( 'agenda_maisblog_contato_email', [ self::class, 'filtrar_email' ], 5 );
		add_filter( 'agenda_maisblog_contato_whatsapp', [ self::class, 'filtrar_whatsapp' ], 5 );
		add_filter( 'agenda_maisblog_ip', [ self::class, 'filtrar_ip' ], 5 );
	}

	// --- Leitura (filtros) ---------------------------------------------------

	public static function filtrar_email( $padrao ) {
		$email = (string) get_option( self::OPCAO_EMAIL, '' );
		return '' !== $email && is_email( $email ) ? $email : $padrao;
	}

	public static function filtrar_whatsapp( $padrao ) {
		$numero = (string) get_option( self::OPCAO_WHATSAPP, '' );
		return preg_match( '/^\d{10,13}$/', $numero ) ? $numero : $padrao;
	}

	/**
	 * IP vindo do cabeçalho escolhido; cabeçalho ausente, fora da lista ou sem IP válido ⇒ o valor original
	 * (REMOTE_ADDR). X-Forwarded-For: o primeiro IP válido da lista.
	 */
	public static function filtrar_ip( $padrao ) {
		$cabecalho = (string) get_option( self::OPCAO_CABECALHO, 'REMOTE_ADDR' );
		if ( 'REMOTE_ADDR' === $cabecalho || ! in_array( $cabecalho, self::CABECALHOS, true ) || empty( $_SERVER[ $cabecalho ] ) ) {
			return $padrao;
		}
		$valor = is_string( $_SERVER[ $cabecalho ] ) ? wp_unslash( $_SERVER[ $cabecalho ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cada item passa por filter_var abaixo.
		foreach ( explode( ',', $valor ) as $candidato ) {
			$candidato = trim( $candidato );
			if ( false !== filter_var( $candidato, FILTER_VALIDATE_IP ) ) {
				return $candidato;
			}
			if ( 'HTTP_X_FORWARDED_FOR' !== $cabecalho ) {
				break; // os outros cabeçalhos trazem um IP só
			}
		}
		return $padrao;
	}

	// --- Gravação ------------------------------------------------------------

	/**
	 * Valida tudo e só então grava (um erro não grava nada). @param array $dados Campos sem slashes.
	 *
	 * @return true|\WP_Error
	 */
	public static function salvar( array $dados, int $ator ) {
		if ( ! Patrocinio::e_dono( $ator ) ) {
			return new \WP_Error( 'agenda_config_negado', __( 'Só o dono da agenda altera as configurações.', 'agenda-maisblog' ) );
		}
		$email = isset( $dados['agenda_contato_email'] ) && is_string( $dados['agenda_contato_email'] ) ? trim( $dados['agenda_contato_email'] ) : '';
		if ( '' !== $email && ( preg_match( '/[\x00-\x1F\x7F,;<>\s]/', $email ) || ! is_email( $email ) ) ) {
			return new \WP_Error( 'agenda_config_email', __( 'O e-mail de contato não é válido.', 'agenda-maisblog' ) );
		}
		$whatsapp = isset( $dados['agenda_contato_whatsapp'] ) && is_string( $dados['agenda_contato_whatsapp'] ) ? (string) preg_replace( '/\D+/', '', $dados['agenda_contato_whatsapp'] ) : '';
		if ( '' !== $whatsapp && ! preg_match( '/^\d{10,13}$/', $whatsapp ) ) {
			return new \WP_Error( 'agenda_config_whatsapp', __( 'O WhatsApp precisa ter de 10 a 13 dígitos (com DDD).', 'agenda-maisblog' ) );
		}
		$cabecalho = isset( $dados['agenda_cabecalho_ip'] ) && is_string( $dados['agenda_cabecalho_ip'] ) ? $dados['agenda_cabecalho_ip'] : 'REMOTE_ADDR';
		if ( ! in_array( $cabecalho, self::CABECALHOS, true ) ) {
			return new \WP_Error( 'agenda_config_cabecalho', __( 'Cabeçalho de IP desconhecido.', 'agenda-maisblog' ) );
		}
		$imagem = null; // ausente no formulário = não mexe; 0/vazio = limpa.
		if ( array_key_exists( 'agenda_imagem_compartilhamento', $dados ) ) {
			$imagem = is_scalar( $dados['agenda_imagem_compartilhamento'] ) ? (int) $dados['agenda_imagem_compartilhamento'] : 0;
			if ( $imagem < 0 || ( $imagem > 0 && ! wp_attachment_is_image( $imagem ) ) ) {
				return new \WP_Error( 'agenda_config_imagem', __( 'A imagem de compartilhamento precisa ser uma imagem da biblioteca de mídia.', 'agenda-maisblog' ) );
			}
		}
		update_option( self::OPCAO_EMAIL, $email, false );
		if ( null !== $imagem ) {
			update_option( self::OPCAO_IMAGEM, $imagem, false );
		}
		update_option( self::OPCAO_WHATSAPP, $whatsapp, false );
		update_option( self::OPCAO_CABECALHO, $cabecalho, false );
		Log::registrar( $ator, 'configuracoes', 'site', 0, [ 'cabecalho_ip' => $cabecalho ] ); // contato (dado pessoal) nunca vai para o log.
		return true;
	}

	public static function tratar_salvar(): void {
		check_admin_referer( 'agenda_configuracoes' );
		$r = self::salvar( wp_unslash( $_POST ), get_current_user_id() ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce acima; salvar() valida cada campo.
		$destino = add_query_arg(
			[ 'post_type' => 'agenda_evento', 'page' => self::TELA, 'agenda_resultado' => is_wp_error( $r ) ? $r->get_error_code() : 'ok' ],
			admin_url( 'edit.php' )
		);
		wp_safe_redirect( $destino );
		exit;
	}

	// --- Tela ----------------------------------------------------------------

	/** Biblioteca de mídia (só na tela de configurações) para escolher a imagem de compartilhamento. */
	public static function enfileirar_midia( $gancho ): void {
		if ( is_string( $gancho ) && str_ends_with( $gancho, '_page_' . self::TELA ) && Patrocinio::e_dono( get_current_user_id() ) ) {
			wp_enqueue_media();
		}
	}

	public static function registrar_menu(): void {
		if ( ! Patrocinio::e_dono( get_current_user_id() ) ) {
			return;
		}
		add_submenu_page( 'edit.php?post_type=agenda_evento', __( 'Configurações', 'agenda-maisblog' ), __( 'Configurações', 'agenda-maisblog' ), 'read', self::TELA, [ self::class, 'tela' ] );
	}

	public static function tela(): void {
		if ( ! Patrocinio::e_dono( get_current_user_id() ) ) {
			wp_die( esc_html__( 'Você não tem permissão para ver esta página.', 'agenda-maisblog' ), '', [ 'response' => 403 ] );
		}
		$resultado = isset( $_GET['agenda_resultado'] ) ? sanitize_key( wp_unslash( $_GET['agenda_resultado'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só escolhe o aviso.
		$cabecalho = (string) get_option( self::OPCAO_CABECALHO, 'REMOTE_ADDR' );
		$rotulos   = [
			'REMOTE_ADDR'           => 'REMOTE_ADDR (padrão: sem proxy)',
			'HTTP_CF_CONNECTING_IP' => 'CF-Connecting-IP (Cloudflare)',
			'HTTP_X_REAL_IP'        => 'X-Real-IP',
			'HTTP_X_FORWARDED_FOR'  => 'X-Forwarded-For (primeiro IP válido)',
		];
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Agenda — Configurações', 'agenda-maisblog' ); ?></h1>
			<?php if ( 'ok' === $resultado ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Configurações salvas.', 'agenda-maisblog' ); ?></p></div>
			<?php elseif ( '' !== $resultado ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'Nada foi salvo: confira os campos (e-mail válido, WhatsApp com 10 a 13 dígitos, imagem da biblioteca).', 'agenda-maisblog' ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="agenda_configuracoes">
				<?php wp_nonce_field( 'agenda_configuracoes' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="agenda-contato-email"><?php esc_html_e( 'E-mail de contato', 'agenda-maisblog' ); ?></label></th>
						<td><input type="email" id="agenda-contato-email" name="agenda_contato_email" class="regular-text" value="<?php echo esc_attr( (string) get_option( self::OPCAO_EMAIL, '' ) ); ?>">
							<p class="description"><?php esc_html_e( 'Aparece para quem precisa cancelar ou mudar um evento. Vazio = e-mail do administrador do site.', 'agenda-maisblog' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="agenda-contato-whatsapp"><?php esc_html_e( 'WhatsApp de contato', 'agenda-maisblog' ); ?></label></th>
						<td><input type="text" id="agenda-contato-whatsapp" name="agenda_contato_whatsapp" class="regular-text" inputmode="numeric" value="<?php echo esc_attr( (string) get_option( self::OPCAO_WHATSAPP, '' ) ); ?>">
							<p class="description"><?php esc_html_e( 'Só números, com DDD (ex.: 19999998888). Vazio = não mostra WhatsApp.', 'agenda-maisblog' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="agenda-cabecalho-ip"><?php esc_html_e( 'Cabeçalho do IP real', 'agenda-maisblog' ); ?></label></th>
						<td><select id="agenda-cabecalho-ip" name="agenda_cabecalho_ip">
							<?php foreach ( $rotulos as $valor => $rotulo ) : ?>
								<option value="<?php echo esc_attr( $valor ); ?>"<?php selected( $cabecalho, $valor ); ?>><?php echo esc_html( $rotulo ); ?></option>
							<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Use outro que não REMOTE_ADDR só se o servidor estiver atrás de proxy ou CDN que sobrescreve esse cabeçalho (senão qualquer visitante o forja e burla os limites de uso).', 'agenda-maisblog' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="agenda-imagem-compartilhamento"><?php esc_html_e( 'Imagem de compartilhamento da agenda', 'agenda-maisblog' ); ?></label></th>
						<td>
							<?php $imagem_id = (int) get_option( self::OPCAO_IMAGEM, 0 ); ?>
							<input type="hidden" id="agenda-imagem-compartilhamento" name="agenda_imagem_compartilhamento" value="<?php echo esc_attr( (string) $imagem_id ); ?>">
							<p id="agenda-imagem-previa"><?php echo $imagem_id > 0 ? wp_get_attachment_image( $imagem_id, [ 240, 126 ] ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML do núcleo. ?></p>
							<button type="button" class="button" id="agenda-imagem-escolher"><?php esc_html_e( 'Escolher imagem', 'agenda-maisblog' ); ?></button>
							<button type="button" class="button-link" id="agenda-imagem-remover"><?php esc_html_e( 'Remover', 'agenda-maisblog' ); ?></button>
							<p class="description"><?php esc_html_e( 'Aparece quando a lista da agenda e a página "Como divulgar" são compartilhadas (WhatsApp, Facebook). Sem imagem, usa a capa do primeiro destaque, a do próximo evento ou o logo do +blog. Tamanho ideal: 1200 × 630.', 'agenda-maisblog' ); ?></p>
							<script>
							(function(){
								var campo=document.getElementById('agenda-imagem-compartilhamento'),previa=document.getElementById('agenda-imagem-previa');
								document.getElementById('agenda-imagem-escolher').addEventListener('click',function(){
									if(!window.wp||!wp.media){return;}
									var q=wp.media({title:'<?php echo esc_js( __( 'Imagem de compartilhamento', 'agenda-maisblog' ) ); ?>',library:{type:'image'},multiple:false});
									q.on('select',function(){var a=q.state().get('selection').first().toJSON();campo.value=a.id;var u=(a.sizes&&a.sizes.medium?a.sizes.medium.url:a.url);previa.innerHTML='<img src="'+u+'" style="max-width:240px;height:auto" alt="">';});
									q.open();
								});
								document.getElementById('agenda-imagem-remover').addEventListener('click',function(){campo.value='';previa.innerHTML='';});
							}());
							</script>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Salvar', 'agenda-maisblog' ) ); ?>
			</form>
		</div>
		<?php
	}
}
