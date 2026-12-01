<?php
namespace MaisBlog\Agenda\Comunidade;

use MaisBlog\Agenda\Vista\EntrarVista;

defined( 'ABSPATH' ) || exit;

/**
 * Tela /agenda/entrar/ (pedir código, digitar código, primeiro acesso) e a ligação do código verificado
 * com a sessão de organizador. O papel só é dado em apos_login(), ligado APENAS à ação que Acesso::entrar()
 * dispara depois de um código verificado: login por senha (wp-login.php) nunca passa por aqui.
 *
 * Os POSTs chegam por `agenda_maisblog_post_entrar` (template_redirect, antes de qualquer saída: o cookie
 * do fluxo e o de sessão são emitidos ali).
 */
final class Login {

	/** @var array Resultado do POST desta requisição (passo, erro, valores). Vazio = estado normal da tela. */
	private static array $resultado = [];

	public static function iniciar(): void {
		add_action( 'agenda_maisblog_acesso_entrou', [ self::class, 'apos_login' ] );
		add_action( 'agenda_maisblog_post_entrar', [ self::class, 'receber_post' ] );
		add_filter( 'agenda_maisblog_render_entrar', [ self::class, 'render' ] );
	}

	// --- Depois do código verificado ---------------------------------------

	/**
	 * Ligado SÓ a `agenda_maisblog_acesso_entrou`. Dá o papel de organizador (nunca à equipe nem a bloqueado),
	 * marca a primeira confirmação, apaga a marca de conta pré-criada e, se o papel acabou de ser dado,
	 * reemite o cookie de sessão longa (o assinante saiu de Acesso::entrar com sessão curta).
	 */
	public static function apos_login( int $user_id ): void {
		// Só vale dentro do fluxo do código (a ação disparada à mão, fora dele, não promove ninguém).
		if ( $user_id <= 0 || Acesso::entrando() !== $user_id ) {
			return;
		}
		$usuario = get_userdata( $user_id );
		if ( ! $usuario || Organizador::e_conta_da_equipe( $user_id ) || Organizador::bloqueado( $user_id ) ) {
			return;
		}
		$ja_era = Organizador::e_so_organizador( $user_id );
		if ( ! Organizador::tornar_organizador( $user_id ) ) {
			return;
		}
		if ( '' === (string) get_user_meta( $user_id, 'agenda_confirmado_em', true ) ) {
			update_user_meta( $user_id, 'agenda_confirmado_em', current_time( 'mysql', true ) );
		}
		delete_user_meta( $user_id, 'agenda_pre_criado' );
		if ( ! $ja_era ) {
			wp_set_auth_cookie( $user_id, true, is_ssl() );
		}
		do_action( 'agenda_maisblog_organizador_entrou', $user_id, $usuario->user_email );
	}

	// --- POST --------------------------------------------------------------

	/** Gancho `agenda_maisblog_post_entrar`: despacha pelo passo do formulário. */
	public static function receber_post(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- cada passo confere o seu nonce (Acesso::receber_* e agenda_perfil).
		$post  = wp_unslash( $_POST );
		$passo = isset( $post['agenda_passo'] ) && is_string( $post['agenda_passo'] ) ? $post['agenda_passo'] : '';
		switch ( $passo ) {
			case 'pedir':
				self::pedir( $_POST, $post );
				break;
			case 'verificar':
				self::verificar( $_POST, $post );
				break;
			case 'perfil':
				self::salvar_perfil( $post );
				break;
		}
		// phpcs:enable
	}

	private static function pedir( array $cru, array $post ): void {
		$email = self::texto( $post, 'email', 100 );
		// Isca: um robô que preenche tudo recebe a mesma tela de sucesso, sem e-mail, sem conta, sem limite gasto.
		if ( '' !== self::texto( $post, 'agenda_site', 200 ) ) {
			self::$resultado = [ 'passo' => 'codigo', 'email' => $email, 'fingir' => true ];
			return;
		}
		$r = Acesso::receber_pedido( $cru );
		self::$resultado = is_wp_error( $r )
			? [ 'passo' => 'email', 'email' => $email, 'erro' => $r->get_error_message() ]
			: [ 'passo' => 'codigo', 'email' => $email ];
	}

	private static function verificar( array $cru, array $post ): void {
		$email = self::texto( $post, 'email', 100 );
		$r     = Acesso::receber_verificacao( $cru );
		if ( is_wp_error( $r ) ) {
			self::$resultado = [ 'passo' => 'codigo', 'email' => $email, 'erro' => $r->get_error_message() ];
			return;
		}
		$id    = get_current_user_id();
		$volta = self::volta();
		self::redirecionar( $id > 0 && Organizador::perfil_completo( $id ) ? Links::volta_segura( $volta ) : Links::entrar( $volta ) );
	}

	private static function salvar_perfil( array $post ): void {
		$id = get_current_user_id();
		// Só a conta de organizador logada, só a própria. Visitante e assinante comum: nada acontece.
		if ( $id <= 0 || ! Organizador::e_so_organizador( $id ) ) {
			return;
		}
		$nonce = self::texto( $post, 'agenda_perfil_nonce', 64 );
		$valores = [];
		foreach ( [ 'nome', 'whatsapp', 'cidade', 'voce_e' ] as $campo ) {
			$valores[ $campo ] = self::texto( $post, $campo, 200 );
		}
		$valores['aceite_privacidade'] = ! empty( $post['aceite_privacidade'] ) ? '1' : '';
		$valores['novidades']          = ! empty( $post['novidades'] ) ? '1' : '';

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'agenda_perfil' ) ) {
			self::$resultado = [ 'passo' => 'perfil', 'valores' => $valores, 'erro' => __( 'A página expirou. Recarregue e tente de novo.', 'agenda-maisblog' ) ];
			return;
		}
		$r = Organizador::salvar_perfil( $id, $valores );
		if ( is_wp_error( $r ) ) {
			$campos          = (array) ( $r->get_error_data()['campos'] ?? [] );
			self::$resultado = [ 'passo' => 'perfil', 'valores' => $valores, 'erros' => $campos, 'erro' => $r->get_error_message() ];
			return;
		}
		self::redirecionar( Links::volta_segura( self::volta() ) );
	}

	// --- Tela --------------------------------------------------------------

	/** Filtro `agenda_maisblog_render_entrar`: monta o estado e entrega à Vista. */
	public static function render( $html ): string {
		$id     = get_current_user_id();
		$estado = self::$resultado;
		$volta  = self::volta();

		$perfil_pendente = $id > 0 && Organizador::e_so_organizador( $id ) && ! Organizador::perfil_completo( $id );
		if ( empty( $estado['passo'] ) ) {
			$estado['passo'] = $perfil_pendente ? 'perfil' : 'email';
		}
		if ( 'perfil' === $estado['passo'] && ! $perfil_pendente ) {
			$estado['passo'] = 'email'; // só a conta de organizador com perfil pendente vê o perfil
		}
		$nonce_verificar = Acesso::nonce_verificar();
		if ( 'codigo' === $estado['passo'] && '' === $nonce_verificar && empty( $estado['fingir'] ) ) {
			$estado['passo'] = 'email'; // cookie do fluxo perdido: o código já não vale, recomeça
		}

		$estado += [
			'email'           => '',
			'erro'            => '',
			'erros'           => [],
			'valores'         => $perfil_pendente ? self::valores_salvos( $id ) : [],
			'url'             => Links::entrar( $volta ),
			'nonce_pedir'     => Acesso::nonce_pedir(),
			'nonce_verificar' => $nonce_verificar,
			'nonce_perfil'    => wp_create_nonce( 'agenda_perfil' ),
			'privacidade_url' => (string) apply_filters( 'agenda_maisblog_aviso_privacidade_url', get_privacy_policy_url() ),
		];
		return EntrarVista::render( $estado );
	}

	/** Valores já gravados para pré-preencher o perfil (conta que começou e parou). */
	private static function valores_salvos( int $id ): array {
		return [
			'nome'               => (string) get_user_meta( $id, 'first_name', true ),
			'whatsapp'           => (string) get_user_meta( $id, 'agenda_whatsapp', true ),
			'cidade'             => (string) get_user_meta( $id, 'agenda_cidade', true ),
			'voce_e'             => (string) get_user_meta( $id, 'agenda_voce_e', true ),
			'aceite_privacidade' => '' !== (string) get_user_meta( $id, 'agenda_privacidade_em', true ) ? '1' : '',
			'novidades'          => '1' === (string) get_user_meta( $id, 'agenda_optin', true ) ? '1' : '',
		];
	}

	// --- Utilidades --------------------------------------------------------

	/** Volta pedida na URL (só serve de entrada para Links::volta_segura / Links::entrar, que a validam). */
	private static function volta(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só escolhe um destino do próprio site.
		return isset( $_GET['volta'] ) && is_string( $_GET['volta'] ) ? wp_unslash( $_GET['volta'] ) : '';
	}

	private static function texto( array $post, string $campo, int $max ): string {
		$v = isset( $post[ $campo ] ) && is_string( $post[ $campo ] ) ? trim( $post[ $campo ] ) : '';
		return mb_substr( $v, 0, $max );
	}

	/** Ponto único de saída (testável: o filtro `wp_redirect` dos testes lança no lugar do exit). */
	private static function redirecionar( string $url ): void {
		wp_safe_redirect( $url );
		exit;
	}
}
