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

	/** @var array<int,string> Último token de sessão emitido por usuário nesta requisição (para destruir o da sessão curta). */
	private static array $ultimo_token = [];

	public static function iniciar(): void {
		add_action( 'agenda_maisblog_acesso_entrou', [ self::class, 'apos_login' ] );
		add_action( 'agenda_maisblog_post_entrar', [ self::class, 'receber_post' ] );
		add_filter( 'agenda_maisblog_render_entrar', [ self::class, 'render' ] );

		// Política de autenticação do organizador: sessão longa, sem senha, sem "esqueci a senha".
		add_action( 'set_logged_in_cookie', [ self::class, 'guardar_token' ], 10, 6 );
		add_filter( 'auth_cookie_expiration', [ self::class, 'validade_do_cookie' ], 10, 3 );
		add_filter( 'authenticate', [ self::class, 'recusar_senha' ], 30, 3 );
		add_filter( 'check_password', [ self::class, 'recusar_senha_do_organizador' ], 10, 4 );
		add_filter( 'allow_password_reset', [ self::class, 'permitir_reset' ], 10, 2 );
		add_action( 'validate_password_reset', [ self::class, 'recusar_chave_de_reset' ], 10, 2 );
		add_action( 'password_reset', [ self::class, 'interromper_reset' ] );
	}

	// --- Política de autenticação do organizador ------------------------------

	/** Gancho `set_logged_in_cookie`: guarda o token mais recente de cada usuário (só em memória, só nesta requisição). */
	public static function guardar_token( $cookie, $expire, $expiration, $user_id, $scheme = '', $token = '' ): void {
		if ( is_string( $token ) && '' !== $token ) {
			self::$ultimo_token[ (int) $user_id ] = $token;
		}
	}

	/**
	 * Organizador (só ele) que pede "lembrar" fica 90 dias. Equipe, assinante comum e quem não lembra: inalterado.
	 *
	 * @param int  $segundos Validade padrão.
	 * @param int  $user_id  Usuário.
	 * @param bool $lembrar  Marcou "lembrar".
	 */
	public static function validade_do_cookie( $segundos, $user_id, $lembrar = false ): int {
		if ( $lembrar && Organizador::e_so_organizador( (int) $user_id ) ) {
			return 90 * DAY_IN_SECONDS;
		}
		return (int) $segundos;
	}

	/**
	 * Filtro `authenticate` (depois de senha, e-mail e senha de aplicativo, que são a prioridade 20):
	 * se a senha estava CERTA para uma conta sem senha, devolve exatamente o erro de "senha incorreta" do núcleo.
	 * Assim wp-login.php, wp_signon, XML-RPC e REST respondem igual a uma senha errada (nada revela que a conta
	 * é de organizador). O filtro `wp_authenticate_user` NÃO serve: roda antes da conferência da senha, e uma
	 * resposta própria ali denunciaria a conta a quem só adivinhou o login.
	 *
	 * @param \WP_User|\WP_Error|null $usuario Resultado até aqui.
	 * @param string                  $login   Login ou e-mail digitado.
	 * @param string                  $senha   Senha digitada.
	 */
	public static function recusar_senha( $usuario, $login = '', $senha = '' ) {
		// (Sessão por cookie não passa aqui com usuário: wp_authenticate_cookie corre antes e wp_signon([]) a devolve; ver teste.)
		if ( ! ( $usuario instanceof \WP_User ) || ! Organizador::sem_senha( (int) $usuario->ID ) ) {
			return $usuario;
		}
		// Devolve EXATAMENTE o que o núcleo devolveria para uma senha ERRADA com o que o visitante digitou: roda a mesma
		// cadeia (login, e-mail, senha de aplicativo), na mesma ordem, com uma senha aleatória. Copiar só uma das funções
		// deixaria a mensagem diferente quando o login é um e-mail (oráculo de "a senha está certa").
		$login  = (string) $login;
		$errada = wp_generate_password( 24 );
		$erro   = wp_authenticate_username_password( null, $login, $errada );
		$erro   = wp_authenticate_email_password( $erro, $login, $errada );
		$erro   = wp_authenticate_application_password( $erro, $login, $errada );
		return is_wp_error( $erro ) ? $erro : new \WP_Error( 'incorrect_password', __( '<strong>Error:</strong> The password you entered is incorrect.' ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
	}

	/**
	 * Filtro `check_password`: para conta sem senha (organizador, organizador bloqueado) a conferência SEMPRE falha,
	 * qualquer que seja a senha ou o caminho que chegou aqui (login, REST, XML-RPC, app). Só acrescenta às defesas
	 * de `recusar_senha`; equipe nunca é afetada.
	 *
	 * @param bool       $confere Resultado até aqui.
	 * @param string     $senha   Senha em texto.
	 * @param string     $hash    Hash guardado.
	 * @param string|int $user_id Usuário ('' quando o núcleo não o conhece).
	 */
	public static function recusar_senha_do_organizador( $confere, $senha = '', $hash = '', $user_id = 0 ) {
		unset( $senha, $hash );
		return $confere && ! ( (int) $user_id > 0 && Organizador::sem_senha( (int) $user_id ) );
	}

	/**
	 * Filtro `allow_password_reset` (get_password_reset_key, usado por "esqueci a senha" e pelo painel): devolve um
	 * WP_Error com a MESMA frase de "conta inexistente" do núcleo. Devolver só `false` faria o núcleo responder
	 * "Password reset is not allowed for this user", o que denunciaria a conta. retrieve_password() repassa o erro como está.
	 */
	public static function permitir_reset( $permitir, $user_id ) {
		if ( Organizador::sem_senha( (int) $user_id ) ) {
			return new \WP_Error( 'invalidcombo', __( '<strong>Error:</strong> There is no account with that username or email address.' ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
		}
		return $permitir;
	}

	/** Ação `validate_password_reset`: chave emitida antes de a conta virar organizador não conclui a troca de senha. */
	public static function recusar_chave_de_reset( $erros, $usuario ): void {
		if ( $erros instanceof \WP_Error && $usuario instanceof \WP_User && Organizador::sem_senha( (int) $usuario->ID ) ) {
			$erros->add( 'invalid_key', __( 'Invalid key.' ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
		}
	}

	/** Ação `password_reset` (último recurso, dentro de reset_password()): interrompe antes de gravar a senha. */
	public static function interromper_reset( $usuario ): void {
		if ( $usuario instanceof \WP_User && Organizador::sem_senha( (int) $usuario->ID ) ) {
			wp_die( esc_html__( 'Invalid key.' ), '', [ 'response' => 403 ] ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
		}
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
			$curto = self::$ultimo_token[ $user_id ] ?? ''; // token da sessão curta aberta por Acesso::entrar()
			wp_set_auth_cookie( $user_id, true, is_ssl() );
			if ( '' !== $curto && ( self::$ultimo_token[ $user_id ] ?? '' ) !== $curto ) {
				\WP_Session_Tokens::get_instance( $user_id )->destroy( $curto ); // só a sessão de 90 dias vale
			}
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
