<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Comunidade\Organizador;
use MaisBlog\Agenda\Log;

class TestOrganizador extends AgendaTestCase {

	private ?string $destino = null;

	public function set_up(): void {
		parent::set_up();
		$this->destino = null;
		add_filter(
			'wp_redirect',
			function ( $destino ) {
				$this->destino = (string) $destino;
				throw new SaiuException( 'redirect' );
			}
		);
	}

	private function usuario( string $papel ): int {
		return (int) self::factory()->user->create( [ 'role' => $papel ] );
	}

	private function dados( array $sobre = [] ): array {
		return $sobre + [
			'nome'              => 'Maria da Silva',
			'whatsapp'          => '(19) 99999-8888',
			'cidade'            => 'nova-odessa',
			'voce_e'            => 'artista',
			'aceite_privacidade' => '1',
		];
	}

	public function test_conta_da_equipe(): void {
		$this->assertTrue( Organizador::e_conta_da_equipe( $this->usuario( 'administrator' ) ) );
		$this->assertTrue( Organizador::e_conta_da_equipe( $this->usuario( 'editor' ) ) );
		$this->assertTrue( Organizador::e_conta_da_equipe( $this->usuario( 'agenda_curador' ) ) );
		$this->assertTrue( Organizador::e_conta_da_equipe( $this->usuario( 'contributor' ) ) );
		$this->assertFalse( Organizador::e_conta_da_equipe( $this->usuario( 'subscriber' ) ) );
		$this->assertFalse( Organizador::e_conta_da_equipe( Fabrica::organizador() ) );
		$this->assertFalse( Organizador::e_conta_da_equipe( 0 ) );
		$this->assertFalse( Organizador::e_conta_da_equipe( 99999999 ) );

		// Dono (cap própria, sem papel de equipe) e consulta por e-mail.
		$dono = $this->usuario( 'subscriber' );
		get_userdata( $dono )->add_cap( 'agenda_patrocinio' );
		$this->assertTrue( Organizador::e_conta_da_equipe( $dono ) );
		$curador = $this->usuario( 'agenda_curador' );
		$this->assertTrue( Organizador::e_conta_da_equipe( get_userdata( $curador )->user_email ) );
		$this->assertTrue( Organizador::e_conta_da_equipe( strtoupper( get_userdata( $curador )->user_email ) ) );
		$this->assertFalse( Organizador::e_conta_da_equipe( get_userdata( Fabrica::organizador() )->user_email ) );
		$this->assertFalse( Organizador::e_conta_da_equipe( 'ninguem@example.org' ) );

		// O e-mail é normalizado dentro do método: espaço, tab, quebra de linha e caixa não escondem a equipe.
		$email = get_userdata( $curador )->user_email;
		foreach ( [ ' ' . $email . ' ', "	" . $email . "
", "
" . $email, strtoupper( $email ), ucfirst( $email ) . ' ' ] as $variante ) {
			$this->assertTrue( Organizador::e_conta_da_equipe( $variante ), json_encode( $variante ) );
		}
		$this->assertFalse( Organizador::e_conta_da_equipe( ' ninguem@example.org ' ) );
		$this->assertFalse( Organizador::e_conta_da_equipe( "nao e email 	" ) );
		$comum = get_userdata( Fabrica::organizador() )->user_email;
		$this->assertFalse( Organizador::e_conta_da_equipe( '  ' . $comum . "
" ) );
		$this->assertFalse( Organizador::e_conta_da_equipe( '' ) );
	}

	public function test_criar_novo_sem_derivar_do_email_e_marca_pre_criado(): void {
		$id = Organizador::criar_novo( 'joao.silva@example.org' );
		$this->assertIsInt( $id );
		$u = get_userdata( $id );
		$this->assertSame( 'joao.silva@example.org', $u->user_email );
		$this->assertMatchesRegularExpression( '/^org_[a-z0-9]{12}$/', $u->user_login );
		$this->assertMatchesRegularExpression( '/^org-[a-z0-9]{12}$/', $u->user_nicename );
		$this->assertStringNotContainsString( 'joao', $u->user_login . $u->user_nicename . $u->display_name );
		$this->assertSame( [ Organizador::PAPEL ], array_values( $u->roles ) );
		$this->assertSame( '1', get_user_meta( $id, 'agenda_pre_criado', true ) );
		$this->assertFalse( Organizador::perfil_completo( $id ) );

		$outro = Organizador::criar_novo( 'outra@example.org' );
		$this->assertNotSame( $u->user_login, get_userdata( $outro )->user_login );
	}

	public function test_criar_novo_recusa_email_existente(): void {
		$existente = $this->usuario( 'subscriber' );
		$email     = get_userdata( $existente )->user_email;
		foreach ( [ $email, strtoupper( $email ) ] as $tentativa ) {
			$r = Organizador::criar_novo( $tentativa );
			$this->assertWPError( $r );
			$this->assertSame( 'agenda_conta_existe', $r->get_error_code() );
		}
		$this->assertSame( [ 'subscriber' ], get_userdata( $existente )->roles );
		$this->assertSame( '', (string) get_user_meta( $existente, 'agenda_pre_criado', true ) );

		$equipe = $this->usuario( 'agenda_curador' );
		$this->assertSame( 'agenda_conta_existe', Organizador::criar_novo( get_userdata( $equipe )->user_email )->get_error_code() );

		$this->assertWPError( Organizador::criar_novo( 'isto-nao-e-email' ) );
		$this->assertWPError( Organizador::criar_novo( '' ) );
	}

	public function test_tornar_organizador_mantem_assinante(): void {
		$id = $this->usuario( 'subscriber' );
		$this->assertTrue( Organizador::tornar_organizador( $id ) );
		$roles = get_userdata( $id )->roles;
		$this->assertContains( 'subscriber', $roles );
		$this->assertContains( Organizador::PAPEL, $roles );
		$this->assertTrue( Organizador::tornar_organizador( $id ) ); // idempotente
		$this->assertTrue( Organizador::e_so_organizador( $id ) );
		$this->assertFalse( Organizador::tornar_organizador( 0 ) );
	}

	public function test_equipe_nao_vira_organizador(): void {
		foreach ( [ 'administrator', 'editor', 'agenda_curador', 'author' ] as $papel ) {
			$id = $this->usuario( $papel );
			$this->assertFalse( Organizador::tornar_organizador( $id ), $papel );
			$this->assertNotContains( Organizador::PAPEL, get_userdata( $id )->roles, $papel );
			$this->assertFalse( Organizador::e_so_organizador( $id ), $papel );
			$this->assertTrue( Organizador::perfil_completo( $id ), $papel ); // equipe nunca é barrada por perfil
		}
		$dono = $this->usuario( 'subscriber' );
		get_userdata( $dono )->add_cap( 'agenda_patrocinio' );
		$this->assertFalse( Organizador::tornar_organizador( $dono ) );
		$this->assertFalse( Organizador::e_so_organizador( $dono ) );
	}

	public function test_so_organizador_exige_o_papel(): void {
		$this->assertFalse( Organizador::e_so_organizador( $this->usuario( 'subscriber' ) ) );
		$this->assertTrue( Organizador::e_so_organizador( Fabrica::organizador() ) );
		// Quem tem o papel e depois ganhou poder de equipe deixa de ser "só organizador".
		$id = Fabrica::organizador();
		get_userdata( $id )->add_role( 'editor' );
		$this->assertFalse( Organizador::e_so_organizador( $id ) );
	}

	public function test_salvar_perfil_valida(): void {
		$id = Fabrica::organizador( [], false );
		$this->assertFalse( Organizador::perfil_completo( $id ) );

		$this->assertTrue( Organizador::salvar_perfil( $id, $this->dados() ) );
		$this->assertSame( 'Maria da Silva', get_user_meta( $id, 'first_name', true ) );
		$this->assertSame( 'Maria da Silva', get_userdata( $id )->display_name );
		$this->assertSame( '19999998888', get_user_meta( $id, 'agenda_whatsapp', true ) );
		$this->assertSame( 'nova-odessa', get_user_meta( $id, 'agenda_cidade', true ) );
		$this->assertSame( 'artista', get_user_meta( $id, 'agenda_voce_e', true ) );
		$this->assertNotSame( '', (string) get_user_meta( $id, 'agenda_privacidade_em', true ) );
		$this->assertTrue( Organizador::perfil_completo( $id ) );

		// Cada campo inválido recusa e nada é gravado.
		$limpo = Fabrica::organizador( [], false );
		foreach ( [
			'nome vazio'           => [ 'nome' => '   ' ],
			'nome só tags'         => [ 'nome' => '<b></b>' ],
			'nome longo demais'    => [ 'nome' => str_repeat( 'a', 81 ) ],
			'whatsapp curto'       => [ 'whatsapp' => '123456789' ],
			'whatsapp longo'       => [ 'whatsapp' => '12345678901234' ],
			'whatsapp sem número'  => [ 'whatsapp' => 'abc' ],
			'cidade desconhecida'  => [ 'cidade' => 'campinas' ],
			'voce_e desconhecido'  => [ 'voce_e' => 'hacker' ],
			'sem aceite'           => [ 'aceite_privacidade' => '' ],
			'aceite ausente'       => [ 'aceite_privacidade' => null ],
			'campo como array'     => [ 'nome' => [ 'x' ] ],
		] as $rotulo => $ruim ) {
			$r = Organizador::salvar_perfil( $limpo, array_filter( $ruim + $this->dados(), static fn( $v ) => null !== $v ) );
			$this->assertWPError( $r, $rotulo );
			$this->assertSame( 'agenda_perfil_invalido', $r->get_error_code(), $rotulo );
			$this->assertFalse( Organizador::perfil_completo( $limpo ), $rotulo );
			$this->assertSame( '', (string) get_user_meta( $limpo, 'first_name', true ), $rotulo );
			$this->assertSame( '', (string) get_user_meta( $limpo, 'agenda_whatsapp', true ), $rotulo );
		}
		$this->assertWPError( Organizador::salvar_perfil( 0, $this->dados() ) );

		// "outra" é cidade válida; WhatsApp com +55 e 13 dígitos também.
		$this->assertTrue( Organizador::salvar_perfil( $limpo, $this->dados( [ 'cidade' => 'outra', 'whatsapp' => '+55 19 99999-8888' ] ) ) );
		$this->assertSame( '5519999998888', get_user_meta( $limpo, 'agenda_whatsapp', true ) );
		$this->assertSame( 'outra', get_user_meta( $limpo, 'agenda_cidade', true ) );
	}

	public function test_salvar_perfil_preserva_texto_e_data_do_aceite(): void {
		$id = Fabrica::organizador( [], false );
		$this->assertTrue( Organizador::salvar_perfil( $id, $this->dados( [ 'nome' => "D'Ávila \\ <i>Silva</i>" ] ) ) );
		$this->assertSame( "D'Ávila \\ Silva", get_user_meta( $id, 'first_name', true ) );
		$this->assertSame( "D'Ávila \\ Silva", get_userdata( $id )->display_name );

		// Reenviar o perfil não renova a data do aceite original; e sem marcar de novo o aceite já dado vale.
		update_user_meta( $id, 'agenda_privacidade_em', '2026-01-02 03:04:05' );
		$this->assertTrue( Organizador::salvar_perfil( $id, $this->dados( [ 'aceite_privacidade' => '' ] ) ) );
		$this->assertSame( '2026-01-02 03:04:05', get_user_meta( $id, 'agenda_privacidade_em', true ) );
	}

	public function test_perfil_completo_exige_todos_os_campos(): void {
		$this->assertTrue( Organizador::perfil_completo( Fabrica::organizador() ) );
		foreach ( [ 'first_name', 'agenda_whatsapp', 'agenda_cidade', 'agenda_voce_e', 'agenda_privacidade_em' ] as $chave ) {
			$this->assertFalse( Organizador::perfil_completo( Fabrica::organizador( [ $chave => null ] ) ), $chave );
		}
		$this->assertFalse( Organizador::perfil_completo( Fabrica::organizador( [ 'agenda_whatsapp' => '123' ] ) ) );
		$this->assertFalse( Organizador::perfil_completo( Fabrica::organizador( [ 'agenda_cidade' => 'campinas' ] ) ) );
		$this->assertFalse( Organizador::perfil_completo( 0 ) );
	}

	public function test_optin_desmarcado_por_padrao_e_data_quando_marcado(): void {
		$id = Fabrica::organizador( [], false );
		$this->assertTrue( Organizador::salvar_perfil( $id, $this->dados() ) ); // sem a chave "novidades"
		$this->assertNotSame( '1', (string) get_user_meta( $id, 'agenda_optin', true ) );
		$this->assertSame( '', (string) get_user_meta( $id, 'agenda_optin_em', true ) );

		$this->assertTrue( Organizador::salvar_perfil( $id, $this->dados( [ 'novidades' => '1' ] ) ) );
		$this->assertSame( '1', get_user_meta( $id, 'agenda_optin', true ) );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) get_user_meta( $id, 'agenda_optin_em', true ) );

		// Desmarcar (checkbox não enviado) desfaz o opt-in e apaga a data.
		$this->assertTrue( Organizador::salvar_perfil( $id, $this->dados() ) );
		$this->assertNotSame( '1', (string) get_user_meta( $id, 'agenda_optin', true ) );
		$this->assertSame( '', (string) get_user_meta( $id, 'agenda_optin_em', true ) );

		// Marcado de novo mantém a data original enquanto continuar marcado.
		Organizador::salvar_perfil( $id, $this->dados( [ 'novidades' => '1' ] ) );
		update_user_meta( $id, 'agenda_optin_em', '2026-02-02 02:02:02' );
		Organizador::salvar_perfil( $id, $this->dados( [ 'novidades' => '1' ] ) );
		$this->assertSame( '2026-02-02 02:02:02', get_user_meta( $id, 'agenda_optin_em', true ) );
	}

	public function test_bloquear_so_organizador_e_loga(): void {
		$curador = $this->usuario( 'agenda_curador' );
		$org     = Fabrica::organizador();
		$this->assertFalse( Organizador::bloqueado( $org ) );

		$this->assertTrue( Organizador::bloquear( $org, $curador, true ) );
		$this->assertTrue( Organizador::bloqueado( $org ) );
		$log = Log::da_entidade( 'usuario', $org );
		$this->assertSame( 'organizador_bloqueado', $log[0]->acao );
		$this->assertSame( $curador, (int) $log[0]->ator_user_id );
		$this->assertSame( [], $log[0]->dados ); // nenhum dado pessoal no log

		$this->assertTrue( Organizador::bloquear( $org, $curador, false ) );
		$this->assertFalse( Organizador::bloqueado( $org ) );
		$this->assertSame( 'organizador_desbloqueado', Log::da_entidade( 'usuario', $org )[0]->acao );

		// Equipe, assinante e inexistente: mesma resposta, nada gravado, nada logado.
		foreach ( [ $this->usuario( 'editor' ), $this->usuario( 'administrator' ), $this->usuario( 'subscriber' ), 99999999 ] as $alvo ) {
			$r = Organizador::bloquear( $alvo, $curador, true );
			$this->assertWPError( $r );
			$this->assertSame( 'agenda_nao_encontrado', $r->get_error_code() );
			$this->assertFalse( Organizador::bloqueado( $alvo ) );
			$this->assertSame( [], Log::da_entidade( 'usuario', $alvo ) );
		}
	}

	public function test_bloquear_exige_ator_com_permissao(): void {
		$org = Fabrica::organizador();
		foreach ( [ $this->usuario( 'subscriber' ), Fabrica::organizador(), 0 ] as $ator ) {
			$r = Organizador::bloquear( $org, $ator, true );
			$this->assertWPError( $r );
			$this->assertFalse( Organizador::bloqueado( $org ) );
		}
		$this->assertSame( [], Log::da_entidade( 'usuario', $org ) );
	}

	public function test_organizador_redirecionado_do_painel(): void {
		$this->assertSame( 10, has_action( 'admin_init', [ Organizador::class, 'bloquear_painel' ] ) );
		wp_set_current_user( Fabrica::organizador() );
		set_current_screen( 'dashboard' );
		try {
			do_action( 'admin_init' );
			$this->fail( 'Deveria ter redirecionado.' );
		} catch ( SaiuException $e ) {
			$this->assertSame( Links::meus_eventos( [ 'painel' => '1' ] ), $this->destino );
		}

		// Organizador que também é assinante continua sem painel.
		$id = $this->usuario( 'subscriber' );
		Organizador::tornar_organizador( $id );
		wp_set_current_user( $id );
		$this->destino = null;
		try {
			Organizador::bloquear_painel();
			$this->fail( 'Deveria ter redirecionado.' );
		} catch ( SaiuException $e ) {
			$this->assertSame( Links::meus_eventos( [ 'painel' => '1' ] ), $this->destino );
		}
	}

	public function test_organizador_no_painel_volta_com_o_caminho_pedido(): void {
		wp_set_current_user( Fabrica::organizador() );
		set_current_screen( 'dashboard' );
		$antes = $_SERVER['REQUEST_URI'] ?? null;
		$_SERVER['REQUEST_URI'] = '/wp-admin/post.php?post=5&action=edit';
		try {
			Organizador::bloquear_painel();
			$this->fail( 'Deveria ter redirecionado.' );
		} catch ( SaiuException $e ) {
			$this->assertSame( Links::meus_eventos( [ 'painel' => '1', 'ir' => '/wp-admin/post.php?post=5&action=edit' ] ), $this->destino );
			$this->assertStringContainsString( 'ir=' . rawurlencode( '/wp-admin/post.php?post=5&action=edit' ), (string) $this->destino );
		}
		// Caminho fora do painel ou protocolo-relativo: só o aviso, sem destino.
		foreach ( [ '/outra-pagina/', '//evil.example/wp-admin/x' ] as $uri ) {
			$this->destino          = null;
			$_SERVER['REQUEST_URI'] = $uri;
			try {
				Organizador::bloquear_painel();
				$this->fail( 'Deveria ter redirecionado.' );
			} catch ( SaiuException $e ) {
				$this->assertSame( Links::meus_eventos( [ 'painel' => '1' ] ), $this->destino, $uri );
			}
		}
		if ( null === $antes ) {
			unset( $_SERVER['REQUEST_URI'] );
		} else {
			$_SERVER['REQUEST_URI'] = $antes;
		}
	}

	public function test_ajax_e_curador_nao_redirecionados(): void {
		set_current_screen( 'dashboard' );
		// Admin-ajax de um organizador: segue (as ações decidem por conta própria).
		wp_set_current_user( Fabrica::organizador() );
		add_filter( 'wp_doing_ajax', '__return_true' );
		Organizador::bloquear_painel();
		$this->assertNull( $this->destino );
		remove_filter( 'wp_doing_ajax', '__return_true' );

		// Equipe e visitante nunca são redirecionados.
		foreach ( [ $this->usuario( 'agenda_curador' ), $this->usuario( 'administrator' ), $this->usuario( 'editor' ), $this->usuario( 'subscriber' ), 0 ] as $quem ) {
			wp_set_current_user( $quem );
			Organizador::bloquear_painel();
			$this->assertNull( $this->destino );
		}
	}

	public function test_sem_barra_de_admin(): void {
		$this->assertNotFalse( has_filter( 'show_admin_bar', [ Organizador::class, 'sem_barra' ] ) );
		wp_set_current_user( Fabrica::organizador() );
		$this->assertFalse( apply_filters( 'show_admin_bar', true ) );
		wp_set_current_user( $this->usuario( 'agenda_curador' ) );
		$this->assertTrue( apply_filters( 'show_admin_bar', true ) );
		wp_set_current_user( $this->usuario( 'administrator' ) );
		$this->assertTrue( apply_filters( 'show_admin_bar', true ) );
	}

	// --- Organizador não mexe na própria conta (REST, perfil, senhas de aplicativo) ---------------

	private function rest( string $metodo, string $rota, array $params = [] ): \WP_REST_Response {
		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init' );
		$req = new \WP_REST_Request( $metodo, $rota );
		$req->set_body_params( $params );
		return rest_do_request( $req );
	}

	public function test_organizador_nao_edita_a_propria_conta_pelo_rest(): void {
		$id = Fabrica::organizador();
		wp_set_current_user( $id );
		$antes = get_userdata( $id );
		$r     = $this->rest( 'POST', '/wp/v2/users/me', [ 'email' => 'terceiro@example.org', 'password' => 'Nova-senha-123!' ] );
		$this->assertSame( 403, $r->get_status() );
		clean_user_cache( $id );
		$depois = get_userdata( $id );
		$this->assertSame( $antes->user_email, $depois->user_email );
		$this->assertSame( $antes->user_pass, $depois->user_pass );

		foreach ( [ 'edit_user', 'delete_user', 'promote_user', 'remove_user' ] as $cap ) {
			$this->assertFalse( user_can( $id, $cap, $id ), $cap );
		}
		$this->assertFalse( wp_is_application_passwords_available_for_user( $id ) );

		// Outro usuário (curador) continua podendo editar o organizador: a trava é só sobre a própria conta.
		$this->assertTrue( user_can( $this->usuario( 'administrator' ), 'edit_user', $id ) );
		// O perfil do plugin segue funcionando (grava por PHP, sem passar por caps).
		$this->assertTrue( Organizador::salvar_perfil( $id, $this->dados() ) );
	}

	public function test_assinante_e_curador_mantem_edicao_da_propria_conta(): void {
		foreach ( [ 'subscriber', 'agenda_curador' ] as $papel ) {
			$id = $this->usuario( $papel );
			wp_set_current_user( $id );
			$this->assertTrue( user_can( $id, 'edit_user', $id ), $papel );
			$r = $this->rest( 'POST', '/wp/v2/users/me', [ 'description' => 'minha bio' ] );
			$this->assertSame( 200, $r->get_status(), $papel );
			$this->assertTrue( wp_is_application_passwords_available_for_user( $id ), $papel );
		}
		// Assinante que também recebeu o papel de organizador passa a valer como organizador.
		$id = $this->usuario( 'subscriber' );
		Organizador::tornar_organizador( $id );
		$this->assertFalse( user_can( $id, 'edit_user', $id ) );
	}
}
