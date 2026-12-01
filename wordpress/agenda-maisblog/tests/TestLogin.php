<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Comunidade\Acesso;
use MaisBlog\Agenda\Comunidade\Login;
use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Comunidade\Organizador;
use MaisBlog\Agenda\Comunidade\Paginas;
use MaisBlog\Agenda\Publico;
use MaisBlog\Agenda\Tipos;

/**
 * Tela /agenda/entrar/, primeiro acesso (perfil) e a ligação do código verificado com a sessão de organizador (Task 8b, parte 1).
 * Tudo passa pelos ganchos reais: template_redirect -> Paginas::despachar -> agenda_maisblog_post_entrar / render_entrar.
 */
class TestLogin extends AgendaTestCase {

	private const IP = '198.51.100.7';

	private ?string $destino = null;

	private string $uri_original = '';

	/** @var array<int,array> Chamadas de set_logged_in_cookie. */
	private array $sessoes = [];

	/** @var array<int,array> Disparos de agenda_maisblog_organizador_entrou. */
	private array $entradas = [];

	public function set_up(): void {
		parent::set_up();
		$this->uri_original = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		$this->destino      = null;
		$this->sessoes      = [];
		$this->entradas     = [];
		$this->reiniciar_estatico();
		unset( $_COOKIE[ Acesso::COOKIE ] );
		$_SERVER['REMOTE_ADDR'] = self::IP;
		$this->set_permalink_structure( '/%postname%/' );
		Tipos::registrar();
		Publico::registrar_rotas();
		flush_rewrite_rules();
		$this->capturar_emails();
		add_filter( 'send_auth_cookies', '__return_false' );
		add_filter(
			'wp_redirect',
			function ( $destino ) {
				$this->destino = (string) $destino;
				throw new SaiuException( 'redirect' );
			}
		);
		add_action(
			'set_logged_in_cookie',
			function ( $cookie, $expire, $expiration, $user_id ) {
				$this->sessoes[] = compact( 'expire', 'expiration', 'user_id' );
			},
			10,
			4
		);
		add_action(
			'agenda_maisblog_organizador_entrou',
			function ( $id, $email ) {
				$this->entradas[] = [ (int) $id, (string) $email ];
			},
			10,
			2
		);
	}

	public function tear_down(): void {
		unset( $_SERVER['REQUEST_METHOD'], $_COOKIE[ Acesso::COOKIE ], $_COOKIE[ LOGGED_IN_COOKIE ] );
		$_SERVER['REQUEST_URI'] = $this->uri_original;
		remove_all_filters( 'agenda_maisblog_login_opcoes' );
		remove_all_filters( 'agenda_maisblog_aviso_privacidade_url' );
		$this->reiniciar_estatico();
		parent::tear_down();
	}

	private function reiniciar_estatico(): void {
		foreach ( [ [ Acesso::class, 'provados', [] ], [ Acesso::class, 'entrando', 0 ], [ Login::class, 'resultado', [] ] ] as [ $classe, $nome, $valor ] ) {
			$p = new \ReflectionProperty( $classe, $nome );
			$p->setAccessible( true );
			$p->setValue( null, $valor );
		}
	}

	private function simular_entrando( int $id ): void {
		$p = new \ReflectionProperty( Acesso::class, 'entrando' );
		$p->setAccessible( true );
		$p->setValue( null, $id );
	}

	// --- Ajudantes ---------------------------------------------------------

	/** Abre a página (GET) com a volta opcional e roda o template_redirect real. Devolve o destino do redirect ou null. */
	private function abrir( string $volta = '' ): ?string {
		unset( $_SERVER['REQUEST_METHOD'] );
		return $this->rodar( $volta );
	}

	/** POST em /agenda/entrar/ pelos ganchos reais. Devolve o destino do redirect ou null. */
	private function enviar( array $dados, string $volta = '' ): ?string {
		$this->reiniciar_resultado();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		return $this->rodar( $volta, $dados );
	}

	private function reiniciar_resultado(): void {
		$p = new \ReflectionProperty( Login::class, 'resultado' );
		$p->setAccessible( true );
		$p->setValue( null, [] );
	}

	private function rodar( string $volta, ?array $dados = null ): ?string {
		$this->destino = null;
		$this->go_to( '/agenda/entrar/' );
		if ( '' !== $volta ) {
			$_GET['volta'] = wp_slash( $volta ); // o go_to não preenche $_GET; no PHP real a query chega "com barras" (magic quotes do WP)
		}
		if ( null !== $dados ) {
			$_POST = wp_slash( $dados );
		}
		try {
			do_action( 'template_redirect' );
		} catch ( SaiuException $e ) {
			return $this->destino;
		}
		return null;
	}

	private function html(): string {
		return Paginas::render( 'entrar' );
	}

	private function pedir_pela_tela( string $email, array $extra = [] ): ?string {
		return $this->enviar(
			$extra + [
				'agenda_passo'          => 'pedir',
				'email'                 => $email,
				Acesso::CAMPO_NONCE     => Acesso::nonce_pedir(),
				'agenda_site'           => '',
			]
		);
	}

	private function verificar_pela_tela( string $email, string $codigo, string $volta = '' ): ?string {
		return $this->enviar(
			[
				'agenda_passo'      => 'verificar',
				'email'             => $email,
				'codigo'            => $codigo,
				Acesso::CAMPO_NONCE => Acesso::nonce_verificar(),
			],
			$volta
		);
	}

	private function ultimo_codigo(): string {
		$todos = $this->emails();
		$ult   = end( $todos );
		return $ult && preg_match( '/acesso:\s*(\d{6})\b/u', $ult['message'], $m ) ? $m[1] : '';
	}

	/** Pede e confirma o código pela tela (ganchos reais). Devolve o destino do redirect de sucesso. */
	private function entrar_pela_tela( string $email, string $volta = '' ): ?string {
		$this->assertNull( $this->pedir_pela_tela( $email ) );
		$codigo = $this->ultimo_codigo();
		$this->assertMatchesRegularExpression( '/^\d{6}$/', $codigo );
		return $this->verificar_pela_tela( $email, $codigo, $volta );
	}

	private function perfil_valido( array $extra = [] ): array {
		return $extra + [
			'agenda_passo'       => 'perfil',
			'agenda_perfil_nonce' => wp_create_nonce( 'agenda_perfil' ),
			'nome'               => 'Maria da Silva',
			'whatsapp'           => '(19) 99999-8888',
			'cidade'             => 'americana',
			'voce_e'             => 'produtor',
			'aceite_privacidade' => '1',
		];
	}

	private function papeis( int $id ): array {
		clean_user_cache( $id );
		return array_values( (array) get_userdata( $id )->roles );
	}

	private function assinante(): int {
		return (int) self::factory()->user->create( [ 'role' => 'subscriber' ] );
	}

	private function email_de( int $id ): string {
		return (string) get_userdata( $id )->user_email;
	}

	// --- wp-login.php nunca promove ----------------------------------------

	public function test_apos_login_so_pelo_fluxo_do_codigo(): void {
		$id = (int) self::factory()->user->create( [ 'role' => 'subscriber', 'user_pass' => 'senha-forte-123' ] );
		wp_signon(
			[ 'user_login' => get_userdata( $id )->user_login, 'user_password' => 'senha-forte-123', 'remember' => true ],
			false
		);
		$this->assertSame( [ 'subscriber' ], $this->papeis( $id ) );
		$this->assertSame( '', (string) get_user_meta( $id, 'agenda_confirmado_em', true ) );
		$this->assertSame( [], $this->entradas );

		// Nem a ação disparada fora do fluxo (sem Acesso::entrando) muda papel.
		do_action( 'agenda_maisblog_acesso_entrou', $id );
		$this->assertSame( [ 'subscriber' ], $this->papeis( $id ) );
		$this->assertSame( [], $this->entradas );
	}

	public function test_apos_login_organizador_e_confirmado_e_cookie_longo_reemitido(): void {
		$id    = $this->assinante();
		$email = $this->email_de( $id );
		$this->assertNotNull( $this->entrar_pela_tela( $email ), 'sucesso redireciona' );

		$this->assertContains( Organizador::PAPEL, $this->papeis( $id ) );
		$this->assertContains( 'subscriber', $this->papeis( $id ), 'os demais papéis ficam' );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2} /', (string) get_user_meta( $id, 'agenda_confirmado_em', true ) );
		$this->assertSame( [ [ $id, $email ] ], $this->entradas );

		$ids = array_values( array_filter( $this->sessoes, static fn( $s ) => (int) $s['user_id'] === $id ) );
		$this->assertCount( 2, $ids, 'Acesso::entrar (sessão curta) e depois a reemissão' );
		$this->assertSame( 0, $ids[0]['expire'], 'assinante ainda não era organizador: sessão curta' );
		$this->assertGreaterThan( 0, $ids[1]['expire'], 'reemitido com lembrar=true' );
		$this->assertGreaterThan( 10 * DAY_IN_SECONDS, $ids[1]['expiration'] - time(), 'cookie "lembrar" (o prazo de 90 dias é da parte 2)' );
	}

	public function test_primeira_confirmacao_nao_e_sobrescrita(): void {
		$id = $this->assinante();
		update_user_meta( $id, 'agenda_confirmado_em', '2020-01-01 00:00:00' );
		$this->entrar_pela_tela( $this->email_de( $id ) );
		$this->assertSame( '2020-01-01 00:00:00', get_user_meta( $id, 'agenda_confirmado_em', true ) );
	}

	public function test_conta_pre_criada_perde_a_marca_ao_entrar(): void {
		$email = 'novo' . wp_generate_password( 6, false, false ) . '@example.org';
		$this->assertNull( $this->pedir_pela_tela( $email ) );
		$id = (int) get_user_by( 'email', strtolower( $email ) )->ID;
		$this->assertSame( '1', (string) get_user_meta( $id, 'agenda_pre_criado', true ) );
		$this->verificar_pela_tela( $email, $this->ultimo_codigo() );
		$this->assertSame( '', (string) get_user_meta( $id, 'agenda_pre_criado', true ) );
		$this->assertNotSame( '', (string) get_user_meta( $id, 'agenda_confirmado_em', true ) );
	}

	public function test_assinante_vira_organizador_so_apos_codigo_verificado(): void {
		$id    = $this->assinante();
		$email = $this->email_de( $id );
		$this->assertNull( $this->pedir_pela_tela( $email ) );
		$this->assertSame( [ 'subscriber' ], $this->papeis( $id ), 'pedir o código não muda nada' );

		$certo  = $this->ultimo_codigo();
		$errado = '000000' === $certo ? '111111' : '000000';
		$this->assertNull( $this->verificar_pela_tela( $email, $errado ), 'código errado não redireciona' );
		$this->assertSame( [ 'subscriber' ], $this->papeis( $id ), 'código errado não muda nada' );
		$this->assertSame( 0, get_current_user_id() );

		$this->assertNotNull( $this->verificar_pela_tela( $email, $certo ) );
		$this->assertContains( Organizador::PAPEL, $this->papeis( $id ) );
		$this->assertSame( $id, get_current_user_id() );
	}

	public function test_equipe_nao_vira_organizador(): void {
		$editor = (int) self::factory()->user->create( [ 'role' => 'editor' ] );
		$this->simular_entrando( $editor ); // ignora a guarda do fluxo para testar só a guarda da equipe
		Login::apos_login( $editor );
		$this->assertSame( [ 'editor' ], $this->papeis( $editor ) );
		$this->assertSame( '', (string) get_user_meta( $editor, 'agenda_confirmado_em', true ) );
		$this->assertSame( [], $this->entradas );
		$this->assertSame( [], $this->sessoes );

		// Pelo fluxo real, a equipe nem chega lá e nada muda.
		$this->assertNull( $this->pedir_pela_tela( $this->email_de( $editor ) ) );
		$this->assertSame( '', $this->ultimo_codigo() );
		$this->assertSame( [ 'editor' ], $this->papeis( $editor ) );
	}

	public function test_bloqueado_nao_vira(): void {
		$id = $this->assinante();
		update_user_meta( $id, 'agenda_bloqueado', 1 );
		$this->simular_entrando( $id );
		Login::apos_login( $id );
		$this->assertSame( [ 'subscriber' ], $this->papeis( $id ) );
		$this->assertSame( '', (string) get_user_meta( $id, 'agenda_confirmado_em', true ) );
		$this->assertSame( [], $this->entradas );
		$this->assertSame( [], $this->sessoes );
	}

	public function test_organizador_que_ja_era_nao_reemite_cookie(): void {
		$id = Fabrica::organizador();
		$this->entrar_pela_tela( $this->email_de( $id ) );
		$ids = array_values( array_filter( $this->sessoes, static fn( $s ) => (int) $s['user_id'] === $id ) );
		$this->assertCount( 1, $ids, 'já saiu de Acesso::entrar com a sessão longa' );
		$this->assertGreaterThan( 0, $ids[0]['expire'] );
		$this->assertCount( 1, $this->entradas );
	}

	// --- Passo 1 / 2 -------------------------------------------------------

	public function test_render_passo_1_tem_nonce_honeypot_e_extensao(): void {
		add_action(
			'agenda_maisblog_login_opcoes',
			static function () {
				echo '<a class="ext-login" href="#">EXTENSAO-XYZ</a>';
			}
		);
		$this->abrir();
		$html = $this->html();
		$this->assertStringContainsString( 'method="post"', $html );
		$this->assertStringContainsString( 'name="' . Acesso::CAMPO_NONCE . '" value="' . Acesso::nonce_pedir() . '"', $html );
		$this->assertMatchesRegularExpression( '/<input[^>]*type="email"[^>]*name="email"|<input[^>]*name="email"[^>]*type="email"/', $html );
		$this->assertMatchesRegularExpression( '/<input[^>]*name="agenda_site"[^>]*tabindex="-1"/', $html, 'campo isca' );
		$this->assertStringContainsString( 'EXTENSAO-XYZ', $html );
		$this->assertStringContainsString( 'name="agenda_passo" value="pedir"', $html );
		$this->assertStringContainsString( 'agenda-form', $html );
	}

	public function test_honeypot_preenchido_nao_envia_nada(): void {
		$this->assertNull( $this->pedir_pela_tela( 'bot@example.org', [ 'agenda_site' => 'http://spam.example' ] ) );
		$this->assertSame( [], $this->emails() );
		$this->assertFalse( get_user_by( 'email', 'bot@example.org' ) );
		$this->assertStringContainsString( 'enviamos um código', $this->html(), 'resposta igual à de sucesso' );
	}

	public function test_render_passo_2_aceita_codigo_numerico(): void {
		$id = Fabrica::organizador();
		$this->assertNull( $this->pedir_pela_tela( $this->email_de( $id ) ) );
		$html = $this->html();
		$this->assertMatchesRegularExpression( '/<input[^>]*name="codigo"/', $html );
		$this->assertStringContainsString( 'autocomplete="one-time-code"', $html );
		$this->assertStringContainsString( 'inputmode="numeric"', $html );
		$this->assertStringContainsString( 'maxlength="6"', $html );
		$this->assertStringContainsString( 'name="' . Acesso::CAMPO_NONCE . '" value="' . Acesso::nonce_verificar() . '"', $html );
		$this->assertNotSame( '', Acesso::nonce_verificar() );
		$this->assertStringContainsString( 'name="agenda_passo" value="verificar"', $html );
	}

	/** Normaliza o que varia por pedido (nonce, e-mail digitado) para comparar telas. */
	private function normalizar( string $html, string $email ): string {
		$html = str_replace( [ $email, esc_attr( $email ) ], 'EMAIL', $html );
		return (string) preg_replace( '/name="' . Acesso::CAMPO_NONCE . '" value="[^"]*"/', 'name="nonce" value="N"', $html );
	}

	public function test_mensagem_generica_igual_para_todos(): void {
		$org    = Fabrica::organizador();
		$editor = (int) self::factory()->user->create( [ 'role' => 'editor' ] );
		$bloq   = Fabrica::organizador();
		update_user_meta( $bloq, 'agenda_bloqueado', 1 );
		$emails = [
			$this->email_de( $org ),
			$this->email_de( $editor ),
			$this->email_de( $bloq ),
			'desconhecido' . wp_generate_password( 5, false, false ) . '@example.org',
		];
		$telas = [];
		foreach ( $emails as $email ) {
			unset( $_COOKIE[ Acesso::COOKIE ] );
			$this->assertNull( $this->pedir_pela_tela( strtolower( $email ) ) );
			$telas[] = $this->normalizar( $this->html(), strtolower( $email ) );
		}
		$this->assertStringContainsString( 'Se o e-mail existir, enviamos um código', $telas[0] );
		$this->assertSame( $telas[0], $telas[1], 'equipe' );
		$this->assertSame( $telas[0], $telas[2], 'bloqueado' );
		$this->assertSame( $telas[0], $telas[3], 'desconhecido' );
	}

	public function test_erro_de_formato_volta_ao_passo_1(): void {
		$this->assertNull( $this->pedir_pela_tela( 'isso-nao-e-email' ) );
		$html = $this->html();
		$this->assertStringContainsString( 'role="alert"', $html );
		$this->assertStringContainsString( 'e-mail válido', $html );
		$this->assertStringContainsString( 'name="agenda_passo" value="pedir"', $html );
		$this->assertSame( [], $this->emails() );
	}

	public function test_pedido_sem_nonce_mostra_aviso_e_nao_envia(): void {
		$id = Fabrica::organizador();
		$this->assertNull( $this->enviar( [ 'agenda_passo' => 'pedir', 'email' => $this->email_de( $id ), 'agenda_site' => '' ] ) );
		$this->assertSame( [], $this->emails() );
		$this->assertStringContainsString( 'A página expirou', $this->html() );
	}

	public function test_codigo_errado_mostra_erro_e_continua_no_passo_2(): void {
		$id    = Fabrica::organizador();
		$email = $this->email_de( $id );
		$this->pedir_pela_tela( $email );
		$certo  = $this->ultimo_codigo();
		$errado = '000000' === $certo ? '111111' : '000000';
		$this->assertNull( $this->verificar_pela_tela( $email, $errado ) );
		$html = $this->html();
		$this->assertStringContainsString( 'Código inválido ou vencido', $html );
		$this->assertStringContainsString( 'name="agenda_passo" value="verificar"', $html );
		$this->assertSame( 0, get_current_user_id() );
	}

	public function test_email_nunca_na_url(): void {
		$id    = Fabrica::organizador( [], false );
		$email = $this->email_de( $id );
		$this->pedir_pela_tela( $email );
		$html = $this->html();
		preg_match_all( '/(?:action|href)="([^"]*)"/', $html, $m );
		foreach ( $m[1] as $url ) {
			$this->assertStringNotContainsString( 'example.org', rawurldecode( html_entity_decode( $url ) ), $url );
			$this->assertStringNotContainsString( '%40', $url, $url );
		}
		$destino = $this->verificar_pela_tela( $email, $this->ultimo_codigo() );
		$this->assertNotNull( $destino );
		$this->assertStringNotContainsString( 'example.org', rawurldecode( $destino ) );
		$this->assertStringNotContainsString( '%40', $destino );
	}

	// --- Perfil ------------------------------------------------------------

	public function test_perfil_incompleto_mostra_perfil_sem_redirecionar(): void {
		$id = Fabrica::organizador( [], false );
		wp_set_current_user( $id );
		$this->assertNull( $this->abrir(), 'Paginas não redireciona quem tem perfil incompleto' );
		$html = $this->html();
		$this->assertStringContainsString( 'name="agenda_passo" value="perfil"', $html );
		foreach ( [ 'nome', 'whatsapp', 'cidade', 'voce_e', 'aceite_privacidade', 'novidades' ] as $campo ) {
			$this->assertMatchesRegularExpression( '/name="' . $campo . '"/', $html, $campo );
		}
		$this->assertStringContainsString( 'name="agenda_perfil_nonce" value="' . wp_create_nonce( 'agenda_perfil' ) . '"', $html );
		foreach ( Tipos::CIDADES as $slug => $nome ) {
			$this->assertStringContainsString( 'value="' . $slug . '"', $html );
		}
		$this->assertStringContainsString( 'value="outra"', $html );
		foreach ( array_keys( Organizador::VOCE_E ) as $chave ) {
			$this->assertStringContainsString( 'value="' . $chave . '"', $html );
		}
		$this->assertMatchesRegularExpression( '/<input[^>]*name="aceite_privacidade"[^>]*required/', $html );
	}

	public function test_aviso_de_privacidade_vem_do_filtro(): void {
		$id = Fabrica::organizador( [], false );
		wp_set_current_user( $id );
		add_filter( 'agenda_maisblog_aviso_privacidade_url', static fn() => 'https://example.org/privacidade-da-agenda/' );
		$this->abrir();
		$this->assertStringContainsString( 'href="https://example.org/privacidade-da-agenda/"', $this->html() );
	}

	public function test_optin_desmarcado_por_padrao(): void {
		$id = Fabrica::organizador( [], false );
		wp_set_current_user( $id );
		$this->abrir();
		preg_match( '/<input[^>]*name="novidades"[^>]*>/', $this->html(), $m );
		$this->assertNotEmpty( $m );
		$this->assertStringNotContainsString( 'checked', $m[0] );
		$this->assertStringNotContainsString( 'required', $m[0] );

		$this->assertNotNull( $this->enviar( $this->perfil_valido() ) );
		$this->assertSame( '0', (string) get_user_meta( $id, 'agenda_optin', true ) );
	}

	public function test_perfil_salvo_pelo_gancho_real_e_completa(): void {
		$id = Fabrica::organizador( [], false );
		wp_set_current_user( $id );
		$destino = $this->enviar( $this->perfil_valido( [ 'novidades' => '1' ] ) );
		$this->assertSame( Links::meus_eventos(), $destino );
		$this->assertTrue( Organizador::perfil_completo( $id ) );
		$this->assertSame( 'Maria da Silva', get_user_meta( $id, 'first_name', true ) );
		$this->assertSame( '1', (string) get_user_meta( $id, 'agenda_optin', true ) );
	}

	public function test_perfil_sem_aceite_nao_salva(): void {
		$id = Fabrica::organizador( [], false );
		wp_set_current_user( $id );
		$dados = $this->perfil_valido();
		unset( $dados['aceite_privacidade'] );
		$this->assertNull( $this->enviar( $dados ) );
		$this->assertFalse( Organizador::perfil_completo( $id ) );
		$this->assertSame( '', (string) get_user_meta( $id, 'first_name', true ) );
		$html = $this->html();
		$this->assertStringContainsString( 'aviso de privacidade', $html );
		$this->assertStringContainsString( 'role="alert"', $html );
		$this->assertStringContainsString( 'value="Maria da Silva"', $html, 'o que foi digitado volta para o formulário' );
	}

	public function test_nonce_invalido_no_perfil_nao_salva(): void {
		$id = Fabrica::organizador( [], false );
		wp_set_current_user( $id );
		foreach ( [ 'nonce-falso', '' ] as $nonce ) {
			$this->assertNull( $this->enviar( $this->perfil_valido( [ 'agenda_perfil_nonce' => $nonce ] ) ) );
			$this->assertFalse( Organizador::perfil_completo( $id ) );
			$this->assertSame( '', (string) get_user_meta( $id, 'first_name', true ) );
		}
		$dados = $this->perfil_valido();
		unset( $dados['agenda_perfil_nonce'] );
		$this->assertNull( $this->enviar( $dados ) );
		$this->assertSame( '', (string) get_user_meta( $id, 'first_name', true ) );
		$this->assertStringContainsString( 'A página expirou', $this->html() );
	}

	public function test_nonce_de_outra_acao_ou_usuario_nao_serve(): void {
		$id    = Fabrica::organizador( [], false );
		$outro = Fabrica::organizador( [], false );
		wp_set_current_user( $outro );
		$nonce_do_outro = wp_create_nonce( 'agenda_perfil' );
		wp_set_current_user( $id );
		$this->assertNull( $this->enviar( $this->perfil_valido( [ 'agenda_perfil_nonce' => $nonce_do_outro ] ) ) );
		$this->assertSame( '', (string) get_user_meta( $id, 'first_name', true ) );
		$this->assertNull( $this->enviar( $this->perfil_valido( [ 'agenda_perfil_nonce' => Acesso::nonce_pedir() ] ) ) );
		$this->assertSame( '', (string) get_user_meta( $id, 'first_name', true ) );
	}

	public function test_perfil_so_para_logado(): void {
		$antes = count_users()['total_users'];
		wp_set_current_user( 0 );
		$this->assertNull( $this->enviar( $this->perfil_valido( [ 'user_id' => '1', 'ID' => '1' ] ) ) );
		$this->assertSame( $antes, count_users()['total_users'] );
		$this->assertSame( '', (string) get_user_meta( 1, 'agenda_whatsapp', true ) );
		$this->assertStringContainsString( 'name="agenda_passo" value="pedir"', $this->html(), 'visitante continua no passo 1' );

		// Assinante comum (sem o papel, que só vem pelo código) não completa perfil por aqui.
		$sub = $this->assinante();
		wp_set_current_user( $sub );
		$this->assertNull( $this->enviar( $this->perfil_valido() ) );
		$this->assertSame( '', (string) get_user_meta( $sub, 'agenda_whatsapp', true ) );
	}

	public function test_perfil_grava_so_a_propria_conta(): void {
		$id    = Fabrica::organizador( [], false );
		$outra = Fabrica::organizador( [], false );
		wp_set_current_user( $id );
		$this->enviar( $this->perfil_valido( [ 'user_id' => (string) $outra, 'ID' => (string) $outra ] ) );
		$this->assertSame( '', (string) get_user_meta( $outra, 'agenda_whatsapp', true ) );
		$this->assertTrue( Organizador::perfil_completo( $id ) );
	}

	public function test_perfil_salvo_vai_para_volta_segura(): void {
		$id = Fabrica::organizador( [], false );
		wp_set_current_user( $id );
		$this->assertSame( Links::meus_eventos(), $this->enviar( $this->perfil_valido(), '//evil.com' ), 'protocolo relativo' );

		$this->wipe_perfil( $id );
		$this->assertSame( Links::meus_eventos(), $this->enviar( $this->perfil_valido(), 'https://evil.com/agenda/enviar/' ), 'outro site' );

		$this->wipe_perfil( $id );
		$this->assertSame( Links::enviar(), $this->enviar( $this->perfil_valido(), '/agenda/enviar/' ), 'volta legítima' );
	}

	private function wipe_perfil( int $id ): void {
		foreach ( [ 'first_name', 'agenda_whatsapp', 'agenda_cidade', 'agenda_voce_e', 'agenda_privacidade_em' ] as $k ) {
			delete_user_meta( $id, $k );
		}
	}

	public function test_render_escapa_valores_reenviados(): void {
		$id = Fabrica::organizador( [], false );
		wp_set_current_user( $id );
		$perigo = '"><script>alert(1)</script><b onmouseover="x';
		$this->assertNull( $this->enviar( $this->perfil_valido( [ 'nome' => $perigo, 'whatsapp' => $perigo, 'cidade' => $perigo, 'voce_e' => $perigo ] ) ) );
		$html = $this->html();
		$this->assertStringNotContainsString( '<script>alert(1)</script>', $html );
		$this->assertStringNotContainsString( '"><script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt;', $html );
		$this->assertSame( 1, substr_count( $html, '<form' ) );

		// Passo 2: o e-mail reenviado no campo oculto também sai escapado.
		wp_set_current_user( 0 );
		$this->pedir_pela_tela( 'a"><script>x</script>@example.org' );
		$this->assertStringNotContainsString( '<script>x</script>', $this->html() );
	}

	public function test_login_de_perfil_completo_vai_para_volta_segura(): void {
		$id = Fabrica::organizador();
		$this->assertSame( Links::meus_eventos(), $this->entrar_pela_tela( $this->email_de( $id ), '//evil.com' ), 'protocolo relativo' );
		wp_set_current_user( 0 );
		unset( $_COOKIE[ Acesso::COOKIE ] );
		$this->assertSame( Links::meus_eventos(), $this->entrar_pela_tela( $this->email_de( $id ), 'https://evil.com/agenda/enviar/' ), 'outro site' );
		wp_set_current_user( 0 );
		unset( $_COOKIE[ Acesso::COOKIE ] );
		$this->assertSame( Links::enviar(), $this->entrar_pela_tela( $this->email_de( $id ), '/agenda/enviar/' ), 'volta legítima' );
	}

	public function test_cookie_do_fluxo_perdido_volta_ao_passo_1(): void {
		$id    = Fabrica::organizador();
		$email = $this->email_de( $id );
		$this->pedir_pela_tela( $email );
		$codigo = $this->ultimo_codigo();
		unset( $_COOKIE[ Acesso::COOKIE ] ); // o navegador perdeu o cookie do fluxo
		$this->assertNull( $this->enviar( [ 'agenda_passo' => 'verificar', 'email' => $email, 'codigo' => $codigo, Acesso::CAMPO_NONCE => 'x' ] ) );
		$html = $this->html();
		$this->assertStringContainsString( 'name="agenda_passo" value="pedir"', $html );
		$this->assertStringContainsString( 'A página expirou', $html );
		$this->assertSame( 0, get_current_user_id() );
	}

	public function test_email_invalido_reenviado_sai_escapado_no_passo_1(): void {
		$this->assertNull( $this->pedir_pela_tela( '"><script>x</script>' ) );
		$html = $this->html();
		$this->assertStringNotContainsString( '<script>x</script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;x&lt;/script&gt;', $html );
	}

	public function test_vista_escapa_o_email_do_campo_oculto_do_passo_2(): void {
		$html = \MaisBlog\Agenda\Vista\EntrarVista::render(
			[ 'passo' => 'codigo', 'email' => 'a"><i>&@example.org', 'url' => 'http://x/', 'nonce_verificar' => 'n' ]
		);
		$this->assertStringContainsString( 'name="email" value="a&quot;&gt;&lt;i&gt;&amp;@example.org"', $html );
		$this->assertStringNotContainsString( '<i>', $html );
	}

	public function test_vista_escapa_a_mensagem_de_erro(): void {
		foreach ( [ 'email', 'codigo', 'perfil' ] as $passo ) {
			$html = \MaisBlog\Agenda\Vista\EntrarVista::render(
				[ 'passo' => $passo, 'erro' => '<script>x</script>', 'url' => 'http://x/', 'nonce_pedir' => 'n', 'nonce_verificar' => 'n', 'nonce_perfil' => 'n' ]
			);
			$this->assertStringNotContainsString( '<script>x</script>', $html, $passo );
			$this->assertStringContainsString( '&lt;script&gt;x&lt;/script&gt;', $html, $passo );
		}
	}

	// --- Ponta a ponta -----------------------------------------------------

	public function test_fluxo_completo_pelos_ganchos_reais(): void {
		$email = 'novo' . strtolower( wp_generate_password( 6, false, false ) ) . '@example.org';

		// Visitante tentando /meus-eventos/ é mandado para entrar.
		$this->go_to( '/agenda/meus-eventos/' );
		try {
			do_action( 'template_redirect' );
			$this->fail( 'devia redirecionar' );
		} catch ( SaiuException $e ) {
			$this->assertStringContainsString( '/agenda/entrar/', (string) $this->destino );
		}

		// 1. Pede o código.
		$this->abrir( '/agenda/enviar/' );
		$this->assertNull( $this->pedir_pela_tela( $email ) );
		$this->assertCount( 1, $this->emails() );
		$this->assertSame( [ $email ], $this->emails()[0]['to'] );
		// 2. Digita o código (volta preservada).
		$destino = $this->verificar_pela_tela( $email, $this->ultimo_codigo(), '/agenda/enviar/' );
		$id      = get_current_user_id();
		$this->assertGreaterThan( 0, $id );
		$this->assertTrue( Organizador::e_so_organizador( $id ) );
		$this->assertFalse( Organizador::perfil_completo( $id ) );
		$this->assertSame( Links::entrar( '/agenda/enviar/' ), $destino, 'perfil incompleto: volta para a tela de entrada, com a volta' );

		// Sem perfil, as páginas internas ainda barram.
		$this->go_to( '/agenda/meus-eventos/' );
		try {
			do_action( 'template_redirect' );
			$this->fail( 'perfil incompleto não entra em meus-eventos' );
		} catch ( SaiuException $e ) {
			$this->assertStringContainsString( '/agenda/entrar/', (string) $this->destino );
		}

		// 3. Perfil.
		$this->assertNull( $this->abrir( '/agenda/enviar/' ) );
		$this->assertStringContainsString( 'name="agenda_passo" value="perfil"', $this->html() );
		$this->assertSame( Links::enviar(), $this->enviar( $this->perfil_valido(), '/agenda/enviar/' ) );
		$this->assertTrue( Organizador::perfil_completo( $id ) );

		// 4. Completo: entrar redireciona e meus-eventos e enviar são liberados.
		$this->assertNotNull( $this->abrir() );
		foreach ( [ '/agenda/meus-eventos/', '/agenda/enviar/' ] as $caminho ) {
			$this->destino = null;
			$this->go_to( $caminho );
			do_action( 'template_redirect' ); // sem SaiuException = sem redirect
			$this->assertNull( $this->destino, $caminho );
		}
	}
}
