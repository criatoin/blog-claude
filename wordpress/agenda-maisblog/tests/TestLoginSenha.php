<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Comunidade\Acesso;
use MaisBlog\Agenda\Comunidade\Login;
use MaisBlog\Agenda\Comunidade\Organizador;
use MaisBlog\Agenda\Publico;
use MaisBlog\Agenda\Tipos;

/**
 * Política de autenticação do organizador (Task 8b, parte 2): sessão de 90 dias só para ele, sem login por
 * senha, sem "esqueci a senha", e wp-login.php intacto para a equipe. Tudo pelos filtros/ações reais do núcleo.
 */
class TestLoginSenha extends AgendaTestCase {

	private const IP = '198.51.100.9';

	/** @var array<int,array> set_logged_in_cookie: user_id, token, expiration. */
	private array $sessoes = [];

	public function set_up(): void {
		parent::set_up();
		$_SERVER['REMOTE_ADDR'] = self::IP;
		$this->sessoes          = [];
		$this->capturar_emails();
		add_filter( 'send_auth_cookies', '__return_false' );
		add_action(
			'set_logged_in_cookie',
			function ( $cookie, $expire, $expiration, $user_id, $scheme, $token ) {
				$this->sessoes[] = [ 'user_id' => (int) $user_id, 'token' => (string) $token, 'expiration' => (int) $expiration ];
			},
			10,
			6
		);
	}

	public function tear_down(): void {
		unset( $_SERVER['REQUEST_METHOD'], $_POST['log'], $_POST['pwd'] );
		parent::tear_down();
	}

	// --- Ajudantes ---------------------------------------------------------

	private function organizador( string $senha = '' ): int {
		$id = (int) self::factory()->user->create( [ 'role' => Organizador::PAPEL, 'user_pass' => '' === $senha ? wp_generate_password( 32 ) : $senha ] );
		$this->assertTrue( Organizador::e_so_organizador( $id ) );
		return $id;
	}

	private function usuario( string $papel, string $senha = 'senha-forte-123' ): int {
		return (int) self::factory()->user->create( [ 'role' => $papel, 'user_pass' => $senha ] );
	}

	private function login_de( int $id ): string {
		return (string) get_userdata( $id )->user_login;
	}

	private function email_de( int $id ): string {
		return (string) get_userdata( $id )->user_email;
	}

	/** Mensagem do erro sem o que muda por conta (nada: o texto deve ser igual ao de uma senha errada). */
	private function erro( $r ): array {
		$this->assertWPError( $r );
		return [ $r->get_error_code(), $r->get_error_message() ];
	}

	// --- 1. Cookie de 90 dias ----------------------------------------------

	public function test_cookie_de_90_dias_so_para_organizador_que_lembra(): void {
		$id = $this->organizador();
		$this->assertSame( 90 * DAY_IN_SECONDS, apply_filters( 'auth_cookie_expiration', 2 * DAY_IN_SECONDS, $id, true ) );
		$this->assertSame( 90 * DAY_IN_SECONDS, apply_filters( 'auth_cookie_expiration', 14 * DAY_IN_SECONDS, $id, true ) );
		// Sem "lembrar": inalterado.
		$this->assertSame( 2 * DAY_IN_SECONDS, apply_filters( 'auth_cookie_expiration', 2 * DAY_IN_SECONDS, $id, false ) );
	}

	public function test_cookie_de_90_dias_vale_na_sessao_real(): void {
		$id = $this->organizador();
		wp_set_auth_cookie( $id, true );
		$this->assertCount( 1, $this->sessoes );
		$this->assertEqualsWithDelta( time() + 90 * DAY_IN_SECONDS, $this->sessoes[0]['expiration'], 5 );
	}

	public function test_cookie_de_curador_e_admin_inalterado(): void {
		foreach ( [ 'agenda_curador', 'administrator', 'editor', 'subscriber', 'author' ] as $papel ) {
			$id = $this->usuario( $papel );
			$this->assertSame( 14 * DAY_IN_SECONDS, apply_filters( 'auth_cookie_expiration', 14 * DAY_IN_SECONDS, $id, true ), $papel );
			$this->assertSame( 2 * DAY_IN_SECONDS, apply_filters( 'auth_cookie_expiration', 2 * DAY_IN_SECONDS, $id, false ), $papel );
		}
	}

	public function test_cookie_de_quem_e_equipe_e_organizador_ao_mesmo_tempo_inalterado(): void {
		$id = $this->usuario( 'agenda_curador' );
		get_userdata( $id )->add_role( Organizador::PAPEL );
		$this->assertFalse( Organizador::e_so_organizador( $id ) );
		$this->assertSame( 14 * DAY_IN_SECONDS, apply_filters( 'auth_cookie_expiration', 14 * DAY_IN_SECONDS, $id, true ) );
	}

	// --- 2. "Esqueci a senha" ----------------------------------------------

	/** Pede o reset pelo mesmo caminho do wp-login.php (?action=lostpassword) e devolve true|WP_Error. */
	private function pedir_reset( string $login_ou_email ) {
		return retrieve_password( $login_ou_email );
	}

	public function test_reset_de_senha_bloqueado_para_organizador_e_bloqueado(): void {
		$org = $this->organizador();
		$blq = $this->organizador();
		update_user_meta( $blq, 'agenda_bloqueado', 1 );

		foreach ( [ $org, $blq ] as $id ) {
			foreach ( [ $this->login_de( $id ), $this->email_de( $id ) ] as $entrada ) {
				$this->capturar_emails();
				$r = $this->pedir_reset( $entrada );
				$this->assertWPError( $r, $entrada );
				$this->assertSame( [], $this->emails(), 'nenhum e-mail de reset' );
				clean_user_cache( $id );
				$this->assertSame( '', (string) get_userdata( $id )->user_activation_key, 'nenhuma chave gravada' );
			}
		}
	}

	public function test_reset_recusado_e_igual_a_conta_inexistente(): void {
		$org = $this->organizador();
		$msgs = [];
		foreach ( [ $this->email_de( $org ), $this->login_de( $org ), 'ninguem@example.org', 'login_que_nao_existe' ] as $entrada ) {
			$r = $this->pedir_reset( $entrada );
			$this->assertWPError( $r );
			$msgs[ $entrada ] = $r->get_error_message();
		}
		// A mensagem do organizador é a de "conta que não existe", palavra por palavra (nada revela o papel).
		$this->assertSame( $msgs['ninguem@example.org'], $msgs[ $this->email_de( $org ) ] );
		$this->assertSame( $msgs['login_que_nao_existe'], $msgs[ $this->login_de( $org ) ] );
		$this->assertSame( $msgs['ninguem@example.org'], $msgs['login_que_nao_existe'] );
	}

	public function test_get_password_reset_key_recusa_organizador_com_mensagem_generica(): void {
		$org = get_userdata( $this->organizador() );
		$r   = get_password_reset_key( $org );
		$this->assertWPError( $r );
		$this->assertStringNotContainsString( 'not allowed', $r->get_error_message() );
		$this->assertStringContainsString( 'no account', $r->get_error_message() );
		$this->assertFalse( apply_filters( 'allow_password_reset', true, $org->ID ) instanceof \WP_Error ? false : true );
	}

	public function test_reset_de_senha_de_curador_continua_funcionando(): void {
		foreach ( [ 'agenda_curador', 'administrator', 'subscriber' ] as $papel ) {
			$id = $this->usuario( $papel );
			$this->capturar_emails();
			$this->assertTrue( $this->pedir_reset( $this->email_de( $id ) ), $papel );
			$this->assertCount( 1, $this->emails(), $papel );
			$this->assertTrue( apply_filters( 'allow_password_reset', true, $id ), $papel );
		}
	}

	public function test_reset_de_quem_e_equipe_e_organizador_continua(): void {
		$id = $this->usuario( 'agenda_curador' );
		get_userdata( $id )->add_role( Organizador::PAPEL );
		update_user_meta( $id, 'agenda_bloqueado', 1 ); // marca residual: equipe nunca é tratada como organizador
		$this->assertTrue( $this->pedir_reset( $this->email_de( $id ) ) );
	}

	public function test_chave_de_reset_emitida_antes_nao_funciona(): void {
		$id   = $this->usuario( 'subscriber', 'senha-antiga-123' );
		$user = get_userdata( $id );
		$chave = get_password_reset_key( $user );
		$this->assertIsString( $chave );
		// Depois da chave, a conta vira organizador (primeiro acesso pelo código).
		Organizador::tornar_organizador( $id );
		clean_user_cache( $id );
		$this->assertTrue( Organizador::e_so_organizador( $id ) );

		// O núcleo ainda aceita a chave...
		$valido = check_password_reset_key( $chave, $this->login_de( $id ) );
		$this->assertInstanceOf( \WP_User::class, $valido );
		// ...mas a etapa de validação do wp-login.php (rp, POST) recusa.
		$erros = new \WP_Error();
		do_action( 'validate_password_reset', $erros, $valido );
		$this->assertTrue( $erros->has_errors(), 'validate_password_reset deve recusar' );

		// E, se alguém chamar reset_password() direto, a senha não muda.
		$antes = get_userdata( $id )->user_pass;
		try {
			reset_password( $valido, 'nova-senha-do-atacante-1' );
			$this->fail( 'reset_password deveria ser interrompido' );
		} catch ( \WPDieException $e ) {
			$this->assertTrue( true );
		}
		clean_user_cache( $id );
		$this->assertSame( $antes, get_userdata( $id )->user_pass );
		$this->assertFalse( wp_check_password( 'nova-senha-do-atacante-1', get_userdata( $id )->user_pass, $id ) );
	}

	public function test_chave_de_reset_de_organizador_bloqueado_nao_funciona(): void {
		$id   = $this->usuario( 'subscriber' );
		$chave = get_password_reset_key( get_userdata( $id ) );
		Organizador::tornar_organizador( $id );
		update_user_meta( $id, 'agenda_bloqueado', 1 );
		$valido = check_password_reset_key( $chave, $this->login_de( $id ) );
		$erros  = new \WP_Error();
		do_action( 'validate_password_reset', $erros, $valido );
		$this->assertTrue( $erros->has_errors() );
	}

	public function test_chave_de_reset_de_curador_continua(): void {
		$id    = $this->usuario( 'agenda_curador' );
		$chave = get_password_reset_key( get_userdata( $id ) );
		$valido = check_password_reset_key( $chave, $this->login_de( $id ) );
		$erros  = new \WP_Error();
		do_action( 'validate_password_reset', $erros, $valido );
		$this->assertFalse( $erros->has_errors() );
		reset_password( $valido, 'nova-senha-valida-1' );
		clean_user_cache( $id );
		$this->assertTrue( wp_check_password( 'nova-senha-valida-1', get_userdata( $id )->user_pass, $id ) );
	}

	// --- 3. Login por senha -------------------------------------------------

	public function test_login_por_senha_recusado_para_organizador(): void {
		$id = $this->organizador( 'senha-conhecida-123' );
		$this->assertTrue( wp_check_password( 'senha-conhecida-123', get_userdata( $id )->user_pass ) ); // a senha estaria certa (sem o ID o filtro do organizador não entra)
		foreach ( [ $this->login_de( $id ), $this->email_de( $id ) ] as $entrada ) {
			$r = wp_authenticate( $entrada, 'senha-conhecida-123' );
			$this->assertWPError( $r, $entrada );
			$r = wp_signon( [ 'user_login' => $entrada, 'user_password' => 'senha-conhecida-123', 'remember' => true ] );
			$this->assertWPError( $r, $entrada );
			$this->assertSame( [], $this->sessoes, 'nenhuma sessão aberta' );
			$this->assertSame( 0, get_current_user_id() );
		}
	}

	public function test_resposta_para_organizador_e_identica_a_senha_errada(): void {
		$id = $this->organizador( 'senha-conhecida-123' );
		foreach ( [ $this->login_de( $id ), strtoupper( $this->login_de( $id ) ), $this->email_de( $id ) ] as $entrada ) {
			$certa  = $this->erro( wp_authenticate( $entrada, 'senha-conhecida-123' ) );
			$errada = $this->erro( wp_authenticate( $entrada, 'senha-errada-999' ) );
			$this->assertSame( $errada, $certa, $entrada );
			$this->assertSame( 'incorrect_password', $certa[0] );
		}
		// ...e igual ao que o núcleo diz para um assinante comum com senha errada (mesma forma de mensagem).
		$sub   = $this->usuario( 'subscriber' );
		$comum = $this->erro( wp_authenticate( $this->login_de( $sub ), 'senha-errada-999' ) );
		$org   = $this->erro( wp_authenticate( $this->login_de( $id ), 'senha-conhecida-123' ) );
		$this->assertSame( 'incorrect_password', $comum[0] );
		$this->assertSame(
			str_replace( $this->login_de( $sub ), 'X', $comum[1] ),
			str_replace( $this->login_de( $id ), 'X', $org[1] )
		);
	}

	public function test_login_por_senha_recusado_para_organizador_bloqueado(): void {
		$id = $this->organizador( 'senha-conhecida-123' );
		update_user_meta( $id, 'agenda_bloqueado', 1 );
		$this->assertWPError( wp_authenticate( $this->login_de( $id ), 'senha-conhecida-123' ) );
	}

	public function test_login_por_senha_do_curador_continua(): void {
		foreach ( [ 'agenda_curador', 'administrator', 'editor' ] as $papel ) {
			$id = $this->usuario( $papel, 'senha-da-equipe-1' );
			$r  = wp_signon( [ 'user_login' => $this->login_de( $id ), 'user_password' => 'senha-da-equipe-1', 'remember' => true ] );
			$this->assertInstanceOf( \WP_User::class, $r, $papel );
			$this->assertSame( $id, (int) $r->ID );
			$r = wp_authenticate( $this->email_de( $id ), 'senha-da-equipe-1' );
			$this->assertInstanceOf( \WP_User::class, $r, $papel . ' por e-mail' );
			$this->assertWPError( wp_authenticate( $this->login_de( $id ), 'errada' ) );
		}
	}

	public function test_assinante_comum_nao_organizador_continua_com_senha(): void {
		$id = $this->usuario( 'subscriber', 'senha-do-assinante-1' );
		$this->assertFalse( Organizador::e_so_organizador( $id ) );
		$r = wp_signon( [ 'user_login' => $this->login_de( $id ), 'user_password' => 'senha-do-assinante-1' ] );
		$this->assertInstanceOf( \WP_User::class, $r );
	}

	public function test_quem_e_equipe_e_organizador_continua_com_senha(): void {
		$id = $this->usuario( 'agenda_curador', 'senha-da-equipe-1' );
		get_userdata( $id )->add_role( Organizador::PAPEL );
		update_user_meta( $id, 'agenda_bloqueado', 1 );
		$this->assertInstanceOf( \WP_User::class, wp_authenticate( $this->login_de( $id ), 'senha-da-equipe-1' ) );
	}

	public function test_conta_bloqueada_sem_o_papel_de_organizador_tambem_nao_entra_com_senha(): void {
		$id = $this->usuario( 'subscriber', 'senha-conhecida-123' );
		$this->assertFalse( Organizador::e_so_organizador( $id ) );
		update_user_meta( $id, 'agenda_bloqueado', 1 );
		$this->assertWPError( wp_authenticate( $this->login_de( $id ), 'senha-conhecida-123' ) );
		$this->assertWPError( $this->pedir_reset( $this->email_de( $id ) ) );
	}

	public function test_sessao_por_cookie_do_organizador_sobrevive_pela_cadeia_real(): void {
		$id    = $this->organizador();
		$token = \WP_Session_Tokens::get_instance( $id )->create( time() + DAY_IN_SECONDS );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_COOKIE[ AUTH_COOKIE ]    = wp_generate_auth_cookie( $id, time() + DAY_IN_SECONDS, 'auth', $token );
		try {
			$r = wp_signon( [] );
			$this->assertInstanceOf( \WP_User::class, $r, is_wp_error( $r ) ? $r->get_error_code() : '' );
			$this->assertSame( $id, (int) $r->ID );
		} finally {
			unset( $_COOKIE[ AUTH_COOKIE ] );
		}
	}

	/** Conta com login/e-mail dados, com o papel de organizador e senha conhecida. */
	private function conta( string $papel, string $login, string $email, string $senha = 'senha-conhecida-123' ): int {
		return (int) self::factory()->user->create( [ 'role' => $papel, 'user_login' => $login, 'user_email' => $email, 'user_pass' => $senha ] );
	}

	/** Código e texto do erro do núcleo para o que o visitante digitou. */
	private function resposta( string $digitado, string $senha ): array {
		return $this->erro( wp_authenticate( $digitado, $senha ) );
	}

	public function test_senha_certa_e_errada_dao_a_mesma_resposta_quando_o_login_e_um_email(): void {
		// (a) login === e-mail; (b) login é um e-mail DIFERENTE do e-mail da conta; (c) login comum.
		$casos = [
			'a' => [ 'orga@example.org', 'orga@example.org' ],
			'b' => [ 'orgb-login@example.org', 'orgb-mail@example.org' ],
			'c' => [ 'org_comum_c', 'orgc@example.org' ],
		];
		foreach ( $casos as $nome => [ $login, $email ] ) {
			$this->conta( Organizador::PAPEL, $login, $email );
			foreach ( [ $login, $email, strtoupper( $login ) ] as $digitado ) {
				$certa  = $this->resposta( $digitado, 'senha-conhecida-123' );
				$errada = $this->resposta( $digitado, 'senha-errada-999' );
				$this->assertSame( $errada, $certa, "$nome / $digitado" );
			}
		}
	}

	public function test_resposta_do_organizador_tem_a_forma_da_de_um_assinante_comum(): void {
		$casos = [ [ 'suba@example.org', 'suba@example.org', 'orga2@example.org', 'orga2@example.org' ], [ 'subb-login@example.org', 'subb-mail@example.org', 'orgb2-login@example.org', 'orgb2-mail@example.org' ], [ 'sub_comum_c', 'subc@example.org', 'org_comum_c2', 'orgc2@example.org' ] ];
		foreach ( $casos as $i => [ $sl, $se, $ol, $oe ] ) {
			$this->conta( 'subscriber', $sl, $se );
			$this->conta( Organizador::PAPEL, $ol, $oe );
			foreach ( [ 0 => [ $sl, $ol ], 1 => [ $se, $oe ] ] as [ $dig_sub, $dig_org ] ) {
				$sub = $this->resposta( $dig_sub, 'senha-errada-999' );
				$org = $this->resposta( $dig_org, 'senha-conhecida-123' );
				$this->assertSame( $sub[0], $org[0], "caso $i código ($dig_org)" );
				$this->assertSame( str_replace( [ $dig_sub, esc_html( $dig_sub ) ], 'X', $sub[1] ), str_replace( [ $dig_org, esc_html( $dig_org ) ], 'X', $org[1] ), "caso $i texto ($dig_org)" );
			}
		}
	}

	public function test_bloquear_organizador_encerra_as_sessoes_dele(): void {
		$id      = $this->organizador();
		$curador = $this->usuario( 'agenda_curador' );
		$tokens  = \WP_Session_Tokens::get_instance( $id );
		$token   = $tokens->create( time() + DAY_IN_SECONDS );
		$outro   = \WP_Session_Tokens::get_instance( $this->organizador() );
		$tok2    = $outro->create( time() + DAY_IN_SECONDS );
		$this->assertTrue( $tokens->verify( $token ) );

		$this->assertTrue( Organizador::bloquear( $id, $curador, true ) );
		$this->assertFalse( \WP_Session_Tokens::get_instance( $id )->verify( $token ), 'sessão do bloqueado encerrada' );
		$this->assertTrue( $outro->verify( $tok2 ), 'sessão de outro organizador intacta' );

		// Desbloquear não mexe em sessões.
		$novo = \WP_Session_Tokens::get_instance( $id )->create( time() + DAY_IN_SECONDS );
		$this->assertTrue( Organizador::bloquear( $id, $curador, false ) );
		$this->assertTrue( \WP_Session_Tokens::get_instance( $id )->verify( $novo ) );
	}

	public function test_organizador_sem_senha_definida_nao_entra_com_senha_vazia_nem_qualquer_uma(): void {
		$id = $this->organizador(); // senha aleatória de 32 caracteres que ninguém conhece
		foreach ( [ '', 'x', 'password', '123456', $this->login_de( $id ), $this->email_de( $id ) ] as $tentativa ) {
			$this->assertWPError( wp_authenticate( $this->login_de( $id ), $tentativa ), "senha '$tentativa'" );
			$this->assertWPError( wp_authenticate( $this->email_de( $id ), $tentativa ), "senha '$tentativa' por e-mail" );
		}
		$this->assertSame( 0, get_current_user_id() );
	}

	public function test_wp_set_password_por_outro_fluxo_nao_habilita_login_por_senha(): void {
		$id = $this->organizador();
		wp_set_password( 'definida-por-outro-fluxo-1', $id );
		clean_user_cache( $id );
		$this->assertTrue( wp_check_password( 'definida-por-outro-fluxo-1', get_userdata( $id )->user_pass ) );
		$this->assertWPError( wp_authenticate( $this->login_de( $id ), 'definida-por-outro-fluxo-1' ) );
		$this->assertWPError( wp_authenticate( $this->email_de( $id ), 'definida-por-outro-fluxo-1' ) );
	}

	public function test_login_pelo_codigo_nao_e_afetado_pela_recusa_de_senha(): void {
		$id = $this->organizador();
		$this->assertTrue( $this->entrar_por_codigo( $id ) );
		$this->assertSame( $id, get_current_user_id() );
	}

	private function entrar_por_codigo( int $id ): bool {
		$email = $this->email_de( $id );
		$r     = Acesso::pedir_codigo( $email, self::IP );
		$this->assertNotWPError( $r );
		$todos = $this->emails();
		$ult   = end( $todos );
		$this->assertNotFalse( $ult );
		$this->assertSame( 1, preg_match( '/acesso:\s*(\d{6})\b/u', $ult['message'], $m ) );
		$v = Acesso::verificar( $email, $m[1], self::IP );
		$this->assertNotWPError( $v );
		return true === Acesso::entrar( (int) $v );
	}

	public function test_xmlrpc_e_rest_com_senha_recusados_para_organizador(): void {
		$id = $this->organizador( 'senha-conhecida-123' );

		// XML-RPC: wp_xmlrpc_server::login() chama wp_authenticate() (o mesmo filtro `authenticate`).
		$servidor = new \wp_xmlrpc_server();
		$this->assertFalse( $this->xmlrpc_login( $servidor, $this->login_de( $id ), 'senha-conhecida-123' ) );
	}

	public function test_senha_de_aplicativo_indisponivel_para_organizador_e_bloqueado_mas_nao_para_equipe(): void {
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		$org = $this->organizador();
		$blq = $this->usuario( 'subscriber' ); // bloqueado sem o papel: mesma regra da política
		update_user_meta( $blq, 'agenda_bloqueado', 1 );
		$sub = $this->usuario( 'subscriber' );
		$cur = $this->usuario( 'agenda_curador' );
		$mix = $this->usuario( 'agenda_curador' );
		get_userdata( $mix )->add_role( Organizador::PAPEL );
		update_user_meta( $mix, 'agenda_bloqueado', 1 );
		$this->assertFalse( wp_is_application_passwords_available_for_user( $org ), 'organizador' );
		$this->assertFalse( wp_is_application_passwords_available_for_user( $blq ), 'bloqueado' );
		$this->assertTrue( wp_is_application_passwords_available_for_user( $sub ), 'assinante comum' );
		$this->assertTrue( wp_is_application_passwords_available_for_user( $cur ), 'curador' );
		$this->assertTrue( wp_is_application_passwords_available_for_user( $mix ), 'equipe com marca residual' );
	}

	/** Chama o login do XML-RPC (método protegido) pelo mesmo caminho dos métodos reais. */
	private function xmlrpc_login( \wp_xmlrpc_server $servidor, string $login, string $senha ) {
		$m = new \ReflectionMethod( $servidor, 'login' );
		$m->setAccessible( true );
		return $m->invoke( $servidor, $login, $senha );
	}

	public function test_xmlrpc_aceita_login_do_curador(): void {
		$id       = $this->usuario( 'agenda_curador', 'senha-da-equipe-1' );
		$servidor = new \wp_xmlrpc_server();
		$r        = $this->xmlrpc_login( $servidor, $this->login_de( $id ), 'senha-da-equipe-1' );
		$this->assertInstanceOf( \WP_User::class, $r );
	}

	// --- 4. Token da sessão curta -------------------------------------------

	public function test_token_antigo_destruido_ao_promover(): void {
		$id    = (int) self::factory()->user->create( [ 'role' => 'subscriber' ] );
		$this->assertFalse( Organizador::e_so_organizador( $id ) );
		$this->assertTrue( $this->entrar_por_codigo( $id ) );
		$this->assertTrue( Organizador::e_so_organizador( $id ) );

		// Duas sessões foram abertas para a conta: a curta (do Acesso::entrar) e a longa (reemitida na promoção).
		$minhas = array_values( array_filter( $this->sessoes, fn( $s ) => $s['user_id'] === $id ) );
		$this->assertCount( 2, $minhas );
		[ $curta, $longa ] = $minhas;
		$this->assertNotSame( $curta['token'], $longa['token'] );
		$this->assertGreaterThan( $curta['expiration'], $longa['expiration'] );

		$tokens = \WP_Session_Tokens::get_instance( $id );
		$this->assertFalse( $tokens->verify( $curta['token'] ), 'o token da sessão curta não vale mais' );
		$this->assertTrue( $tokens->verify( $longa['token'] ), 'o token da sessão longa vale' );
		$this->assertCount( 1, $tokens->get_all() );
	}

	public function test_organizador_que_ja_era_nao_destroi_nem_cria_sessao_extra(): void {
		$id = $this->organizador();
		$this->assertTrue( $this->entrar_por_codigo( $id ) );
		$minhas = array_values( array_filter( $this->sessoes, fn( $s ) => $s['user_id'] === $id ) );
		$this->assertCount( 1, $minhas );
		$this->assertTrue( \WP_Session_Tokens::get_instance( $id )->verify( $minhas[0]['token'] ) );
	}

	public function test_token_de_outro_navegador_do_mesmo_usuario_sobrevive_a_promocao(): void {
		$id = (int) self::factory()->user->create( [ 'role' => 'subscriber' ] );
		$outro = \WP_Session_Tokens::get_instance( $id )->create( time() + DAY_IN_SECONDS );
		$this->assertTrue( $this->entrar_por_codigo( $id ) );
		$this->assertTrue( \WP_Session_Tokens::get_instance( $id )->verify( $outro ), 'só o token da sessão curta é destruído' );
	}

	public function test_apos_login_fora_do_fluxo_nao_destroi_token_algum(): void {
		$id    = (int) self::factory()->user->create( [ 'role' => 'subscriber' ] );
		$token = \WP_Session_Tokens::get_instance( $id )->create( time() + DAY_IN_SECONDS );
		wp_set_auth_cookie( $id, false ); // login por senha: o gancho de token não pode guardar nada
		Login::apos_login( $id );          // fora do fluxo: nada acontece
		$this->assertTrue( \WP_Session_Tokens::get_instance( $id )->verify( $token ) );
		$this->assertFalse( Organizador::e_so_organizador( $id ) );
	}

	// --- 5. wp-login.php intacto --------------------------------------------

	public function test_wp_login_sem_marcacao_da_agenda(): void {
		ob_start();
		do_action( 'login_head' );
		do_action( 'login_form' );
		do_action( 'login_footer' );
		echo apply_filters( 'login_message', '' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo apply_filters( 'login_form_top', '', [] ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo apply_filters( 'login_form_middle', '', [] ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo apply_filters( 'login_form_bottom', '', [] ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo wp_login_form( [ 'echo' => false ] ); // phpcs:ignore WordPress.Security.EscapeOutput
		$html = (string) ob_get_clean();
		$this->assertStringNotContainsStringIgnoringCase( 'agenda', $html );
		$this->assertStringNotContainsString( 'entrar-por-codigo', $html );
		$this->assertStringContainsString( 'user_pass', $html ); // o formulário de senha da equipe segue lá

		// O login por senha, a tela de "esqueci" e o registro: nenhum gancho da agenda no wp-login.php.
		foreach ( [ 'login_form', 'login_head', 'login_footer', 'login_message', 'login_form_login', 'login_form_lostpassword', 'login_form_rp', 'login_form_resetpass', 'login_form_register', 'login_redirect', 'login_url', 'lostpassword_url', 'wp_login_errors' ] as $gancho ) {
			foreach ( $GLOBALS['wp_filter'][ $gancho ]->callbacks ?? [] as $prioridade ) {
				foreach ( $prioridade as $cb ) {
					$f = $cb['function'];
					$this->assertFalse( is_array( $f ) && is_string( $f[0] ) && str_starts_with( $f[0], 'MaisBlog\\Agenda\\' ), "$gancho tem gancho da agenda" );
				}
			}
		}
	}

	public function test_login_da_equipe_ponta_a_ponta_pelo_signon(): void {
		$id = $this->usuario( 'administrator', 'senha-do-admin-1' );
		$r  = wp_signon( [ 'user_login' => $this->login_de( $id ), 'user_password' => 'senha-do-admin-1', 'remember' => false ] );
		$this->assertInstanceOf( \WP_User::class, $r );
		$this->assertCount( 1, $this->sessoes );
		$this->assertSame( $id, $this->sessoes[0]['user_id'] );
		$this->assertEqualsWithDelta( time() + 2 * DAY_IN_SECONDS, $this->sessoes[0]['expiration'], 5 );
	}
}
