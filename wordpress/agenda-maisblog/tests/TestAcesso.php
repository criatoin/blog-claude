<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Comunidade\Acesso;
use MaisBlog\Agenda\Comunidade\Limite;
use MaisBlog\Agenda\Comunidade\Organizador;
use MaisBlog\Agenda\Instalador;
use MaisBlog\Agenda\Trava;

/**
 * Login próprio por código de 6 dígitos (Task 8a). Cada proteção tem um teste que falha sem ela.
 */
class TestAcesso extends AgendaTestCase {

	private const IP = '198.51.100.1';

	/** @var array<int,array{valor:string,opcoes:array}> Cookies que o fluxo mandou emitir. */
	private array $cookies = [];

	/** @var array<int,array> Chamadas de set_logged_in_cookie. */
	private array $sessoes = [];

	private ?\mysqli $outra = null;

	public function set_up(): void {
		parent::set_up();
		$this->reiniciar_estatico();
		$this->cookies = [];
		$this->sessoes = [];
		unset( $_COOKIE[ Acesso::COOKIE ] );
		$this->capturar_emails();
		add_filter( 'send_auth_cookies', '__return_false' );
		add_action(
			'agenda_maisblog_acesso_cookie',
			function ( $valor, $opcoes ) {
				$this->cookies[] = [ 'valor' => (string) $valor, 'opcoes' => (array) $opcoes ];
			},
			10,
			2
		);
		add_action(
			'set_logged_in_cookie',
			function ( $cookie, $expire, $expiration, $user_id, $scheme, $token ) {
				$this->sessoes[] = compact( 'expire', 'expiration', 'user_id', 'token' );
			},
			10,
			6
		);
	}

	public function tear_down(): void {
		if ( $this->outra ) {
			$this->outra->close();
			$this->outra = null;
		}
		unset( $_COOKIE[ Acesso::COOKIE ], $_COOKIE[ LOGGED_IN_COOKIE ] );
		remove_all_filters( 'salt' );
		$this->reiniciar_estatico();
		parent::tear_down();
	}

	// --- Ajudantes ---------------------------------------------------------

	private function email_de( int $id ): string {
		return (string) get_userdata( $id )->user_email;
	}

	private function pedir( string $email, string $ip = self::IP ) {
		return Acesso::pedir_codigo( $email, $ip );
	}

	/** Código do último e-mail enviado ('' se o e-mail não tem código). */
	private function ultimo_codigo(): string {
		$todos = $this->emails();
		$ult   = end( $todos );
		return $ult && preg_match( '/acesso:\s*(\d{6})\b/u', $ult['message'], $m ) ? $m[1] : '';
	}

	private function ultimo_token(): string {
		for ( $i = count( $this->cookies ) - 1; $i >= 0; $i-- ) {
			if ( '' !== $this->cookies[ $i ]['valor'] ) {
				return $this->cookies[ $i ]['valor'];
			}
		}
		return '';
	}

	/** Pede o código e devolve [token do cookie, código do e-mail]. */
	private function fluxo( string $email, string $ip = self::IP ): array {
		$this->assertTrue( $this->pedir( $email, $ip ) );
		$codigo = $this->ultimo_codigo();
		$this->assertMatchesRegularExpression( '/^\d{6}$/', $codigo );
		return [ $this->ultimo_token(), $codigo ];
	}

	private function errado( string $codigo ): string {
		return '000000' === $codigo ? '111111' : '000000';
	}

	/** Nega só as travas com este prefixo (as demais, como a do Limite, seguem normais). */
	private function negar_trava( string $prefixo ): void {
		add_filter( 'agenda_maisblog_trava_obtida', static fn( $ok, $chave ) => 0 === strpos( (string) $chave, $prefixo ) ? false : $ok, 10, 2 );
	}

	private function usar_cookie( string $token ): void {
		$_COOKIE[ Acesso::COOKIE ] = $token;
	}

	private function registros(): array {
		global $wpdb;
		return (array) $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_agenda\\_ac\\_r\\_%'" );
	}

	private function outra_conexao(): \mysqli {
		if ( ! $this->outra ) {
			$host  = DB_HOST;
			$porta = 3306;
			if ( false !== strpos( $host, ':' ) ) {
				[ $host, $porta ] = explode( ':', $host, 2 );
			}
			$this->outra = new \mysqli( $host, DB_USER, DB_PASSWORD, DB_NAME, (int) $porta );
		}
		return $this->outra;
	}

	private function usuario( string $papel ): int {
		return (int) self::factory()->user->create( [ 'role' => $papel ] );
	}

	// --- Emissão do código -------------------------------------------------

	public function test_organizador_recebe_um_codigo_de_seis_digitos(): void {
		$org = Fabrica::organizador();
		$this->assertTrue( $this->pedir( $this->email_de( $org ) ) );
		$mails = $this->emails();
		$this->assertCount( 1, $mails );
		$this->assertSame( [ $this->email_de( $org ) ], $mails[0]['to'] );
		$this->assertMatchesRegularExpression( '/^\d{6}$/', $this->ultimo_codigo() );
		$this->assertStringContainsString( '15 minutos', $mails[0]['message'] );
	}

	public function test_codigo_sempre_tem_seis_digitos_mesmo_com_zeros_na_frente(): void {
		$vistos = [];
		for ( $i = 0; $i < 6; $i++ ) {
			$org = Fabrica::organizador();
			$this->pedir( $this->email_de( $org ), '198.51.100.' . ( 10 + $i ) );
			$vistos[] = $this->ultimo_codigo();
		}
		foreach ( $vistos as $c ) {
			$this->assertSame( 6, strlen( $c ) );
		}
		$this->assertGreaterThan( 1, count( array_unique( $vistos ) ), 'códigos não são fixos' );
	}

	public function test_o_codigo_e_o_email_nao_ficam_guardados_em_claro(): void {
		global $wpdb;
		$org   = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$linhas = (array) $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE '%agenda\\_ac\\_%'" );
		$this->assertNotEmpty( $linhas );
		foreach ( $linhas as $l ) {
			$conteudo = $l->option_name . ' ' . $l->option_value;
			$this->assertStringNotContainsString( $codigo, $conteudo, 'o código nunca é gravado' );
			$this->assertStringNotContainsString( $email, $conteudo, 'o e-mail não aparece nos registros' );
			$this->assertStringNotContainsString( $token, $conteudo, 'o token do cookie não é gravado' );
		}
	}

	public function test_registro_expira_em_quinze_minutos(): void {
		global $wpdb;
		$org = Fabrica::organizador();
		$this->fluxo( $this->email_de( $org ) );
		$ate = (int) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_timeout\\_agenda\\_ac\\_r\\_%'" );
		$this->assertEqualsWithDelta( time() + 900, $ate, 5 );
		$this->assertEqualsWithDelta( time() + 900, $this->cookies[0]['opcoes']['expires'], 5 );
	}

	public function test_cookie_do_fluxo_e_httponly_samesite_e_o_email_fica_fora_dele(): void {
		$org   = Fabrica::organizador();
		$email = $this->email_de( $org );
		$this->pedir( $email );
		$c = $this->cookies[0];
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{48}$/', $c['valor'] );
		$this->assertTrue( $c['opcoes']['httponly'] );
		$this->assertSame( 'Lax', $c['opcoes']['samesite'] );
		$this->assertSame( is_ssl(), $c['opcoes']['secure'] );
		$this->assertStringNotContainsString( $email, wp_json_encode( $c ) );
	}

	public function test_o_email_nao_aparece_em_nenhum_link_do_fluxo(): void {
		$org   = Fabrica::organizador();
		$email = $this->email_de( $org );
		$this->fluxo( $email );
		$staff = $this->usuario( 'editor' );
		$this->pedir( $this->email_de( $staff ), '198.51.100.2' );
		foreach ( $this->emails() as $m ) {
			preg_match_all( '/href="([^"]*)"/i', $m['message'], $hrefs );
			foreach ( $hrefs[1] as $url ) {
				$this->assertStringNotContainsString( $email, rawurldecode( $url ) );
				$this->assertStringNotContainsString( 'codigo=', $url );
				$this->assertStringNotContainsString( '@', rawurldecode( $url ) );
			}
		}
		// Os campos de formulário do passo 2 não carregam o e-mail em URL: só nonce + cookie.
		$this->assertStringNotContainsString( $email, Acesso::nonce_verificar() );
	}

	public function test_email_invalido(): void {
		$r = $this->pedir( 'isto nao e email' );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_acesso_email', $r->get_error_code() );
		$this->assertCount( 0, $this->emails() );
		$this->assertSame( [], $this->cookies );
	}

	// --- Verificação -------------------------------------------------------

	public function test_codigo_certo_devolve_o_usuario(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$this->usar_cookie( $token );
		$this->assertSame( $org, Acesso::verificar( $email, $codigo, self::IP ) );
	}

	public function test_email_com_caixa_e_espacos_e_o_mesmo(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( '  ' . strtoupper( $email ) . ' ' );
		$this->usar_cookie( $token );
		$this->assertSame( $org, Acesso::verificar( $email, ' ' . substr( $codigo, 0, 3 ) . ' ' . substr( $codigo, 3 ) . ' ', self::IP ) );
	}

	public function test_forca_bruta_sexta_tentativa_recusada_mesmo_com_o_codigo_certo(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$this->usar_cookie( $token );
		for ( $i = 1; $i <= 5; $i++ ) {
			$this->assertWPError( Acesso::verificar( $email, $this->errado( $codigo ), self::IP ), "tentativa $i" );
		}
		$this->assertWPError( Acesso::verificar( $email, $codigo, self::IP ), 'a 6ª, mesmo certa, é recusada' );
		$this->assertWPError( Acesso::verificar( $email, $codigo, self::IP ), 'o código morreu' );
		$this->assertSame( [], $this->registros(), 'o registro foi apagado depois do máximo de falhas' );
	}

	public function test_quarta_errada_e_quinta_certa_ainda_entra(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$this->usar_cookie( $token );
		for ( $i = 1; $i <= 4; $i++ ) {
			$this->assertWPError( Acesso::verificar( $email, $this->errado( $codigo ), self::IP ) );
		}
		$this->assertSame( $org, Acesso::verificar( $email, $codigo, self::IP ) );
	}

	public function test_codigo_de_uso_unico(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$this->usar_cookie( $token );
		$this->assertSame( $org, Acesso::verificar( $email, $codigo, self::IP ) );
		$this->assertWPError( Acesso::verificar( $email, $codigo, self::IP ), 'reuso do mesmo código' );
		$this->assertSame( [], $this->registros() );
	}

	public function test_codigo_expirado_e_recusado(): void {
		global $wpdb;
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$this->usar_cookie( $token );
		// O transiente ainda existe (a limpeza é do núcleo); o prazo gravado no registro é que vale.
		$linha = $this->registros()[0];
		$dados = maybe_unserialize( $linha->option_value );
		$dados['ate'] = time() - 1;
		$wpdb->update( $wpdb->options, [ 'option_value' => maybe_serialize( $dados ) ], [ 'option_name' => $linha->option_name ] );
		wp_cache_delete( $linha->option_name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$this->assertWPError( Acesso::verificar( $email, $codigo, self::IP ) );
	}

	public function test_novo_pedido_invalida_o_codigo_anterior(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token1, $codigo1 ] = $this->fluxo( $email );
		[ $token2, $codigo2 ] = $this->fluxo( $email );
		$this->assertNotSame( $token1, $token2 );
		$this->usar_cookie( $token1 );
		$this->assertWPError( Acesso::verificar( $email, $codigo1, self::IP ), 'código antigo morreu' );
		$this->usar_cookie( $token2 );
		$this->assertSame( $org, Acesso::verificar( $email, $codigo2, self::IP ) );
	}

	public function test_cookie_ausente_errado_ou_de_outro_navegador(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );

		unset( $_COOKIE[ Acesso::COOKIE ] );
		$this->assertWPError( Acesso::verificar( $email, $codigo, self::IP ), 'sem cookie' );
		$this->usar_cookie( str_repeat( 'a', 48 ) );
		$this->assertWPError( Acesso::verificar( $email, $codigo, self::IP ), 'cookie inventado' );
		$this->usar_cookie( 'lixo' );
		$this->assertWPError( Acesso::verificar( $email, $codigo, self::IP ), 'cookie malformado' );

		// Outro navegador (do atacante) pede código para o MESMO e-mail? Isso invalida o código antigo: coberto acima.
		// Aqui: o atacante pede para o próprio e-mail e tenta usar o cookie dele com o código da vítima.
		$atacante = Fabrica::organizador();
		[ $token_atacante ] = $this->fluxo( $this->email_de( $atacante ), '198.51.100.9' );
		$this->usar_cookie( $token_atacante );
		$this->assertWPError( Acesso::verificar( $email, $codigo, self::IP ), 'cookie de outro pedido' );

		// As tentativas sem o cookie certo não queimaram o código da vítima.
		$this->usar_cookie( $token );
		$this->assertSame( $org, Acesso::verificar( $email, $codigo, self::IP ) );
	}

	public function test_email_diferente_do_pedido_e_recusado(): void {
		$org   = Fabrica::organizador();
		$outro = Fabrica::organizador();
		[ $token, $codigo ] = $this->fluxo( $this->email_de( $org ) );
		$this->usar_cookie( $token );
		$this->assertWPError( Acesso::verificar( $this->email_de( $outro ), $codigo, self::IP ) );
	}

	public function test_entrada_malformada_e_recusada_e_conta_como_tentativa(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$this->usar_cookie( $token );
		foreach ( [ '', 'abc', '12345', '1234567', '12 34', "123456\n0", str_repeat( '9', 5000 ) ] as $ruim ) {
			$r = Acesso::verificar( $email, $ruim, self::IP );
			$this->assertWPError( $r );
			$this->assertSame( 'agenda_acesso_codigo', $r->get_error_code() );
		}
		// 7 recusas malformadas ≥ 5 tentativas: o código certo já morreu (nenhum caminho "grátis").
		$this->assertWPError( Acesso::verificar( $email, $codigo, self::IP ) );
	}

	public function test_orcamento_de_falhas_por_email_na_hora(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		for ( $c = 1; $c <= 2; $c++ ) { // dois códigos × 5 falhas = 10 falhas no e-mail
			[ $token, $codigo ] = $this->fluxo( $email, '198.51.100.' . ( 20 + $c ) );
			$this->usar_cookie( $token );
			for ( $i = 0; $i < 5; $i++ ) {
				$this->assertWPError( Acesso::verificar( $email, $this->errado( $codigo ), self::IP ) );
			}
		}
		[ $token, $codigo ] = $this->fluxo( $email, '198.51.100.23' );
		$this->usar_cookie( $token );
		$this->assertWPError( Acesso::verificar( $email, $codigo, self::IP ), 'orçamento de falhas do e-mail esgotado' );
	}

	public function test_orcamento_de_falhas_por_ip_na_hora(): void {
		$alvos = [];
		for ( $i = 0; $i < 21; $i++ ) {
			$email  = "alvo{$i}@example.org";
			$ip_pedido = '198.51.101.' . ( $i + 1 );
			[ $token, $codigo ] = $this->fluxo( $email, $ip_pedido );
			$alvos[] = [ $email, $token, $codigo ];
		}
		for ( $i = 0; $i < 20; $i++ ) {
			$this->usar_cookie( $alvos[ $i ][1] );
			$this->assertWPError( Acesso::verificar( $alvos[ $i ][0], $this->errado( $alvos[ $i ][2] ), self::IP ) );
		}
		$this->usar_cookie( $alvos[20][1] );
		$this->assertWPError( Acesso::verificar( $alvos[20][0], $alvos[20][2], self::IP ), 'este IP já falhou 20 vezes na hora' );
		// Outro IP não é afetado.
		$this->assertIsInt( Acesso::verificar( $alvos[20][0], $alvos[20][2], '203.0.113.9' ) );
	}

	public function test_segredo_do_site_entra_na_validacao(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$this->usar_cookie( $token );
		add_filter( 'salt', static fn( $sal ) => $sal . 'trocado' );
		$this->assertWPError( Acesso::verificar( $email, $codigo, self::IP ), 'sem o mesmo segredo o código não confere' );
	}

	public function test_comparacao_nao_e_frouxa(): void {
		// Strings numéricas em notação científica são "iguais" com ==; hash_equals não cai nisso.
		$m = new \ReflectionMethod( Acesso::class, 'iguais' );
		$m->setAccessible( true );
		$this->assertFalse( $m->invoke( null, '0e1234', '0e5678' ) );
		$this->assertFalse( $m->invoke( null, '0', '00' ) );
		$this->assertFalse( $m->invoke( null, 'abc', 'abcd' ) );
		$this->assertTrue( $m->invoke( null, 'abc123', 'abc123' ) );
	}

	// --- Concorrência ------------------------------------------------------

	public function test_verificacao_exige_a_trava_e_nao_consome_sem_ela(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$this->usar_cookie( $token );

		$this->negar_trava( 'acesso_ver:' );
		$this->assertWPError( Acesso::verificar( $email, $codigo, self::IP ), 'sem a trava nada passa' );
		remove_all_filters( 'agenda_maisblog_trava_obtida' );
		$this->assertSame( $org, Acesso::verificar( $email, $codigo, self::IP ), 'e o código não foi gasto pela recusa' );
	}

	public function test_corrida_outra_requisicao_segura_a_trava_do_codigo(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$this->usar_cookie( $token );

		$c    = $this->outra_conexao();
		$nome = $c->real_escape_string( Trava::nome( Acesso::chave_trava_verificacao( $token ) ) );
		$c->query( "SELECT GET_LOCK('{$nome}', 0)" ); // a "outra requisição" está verificando este mesmo código
		$this->assertWPError( Acesso::verificar( $email, $codigo, self::IP ), 'duas verificações não passam juntas' );
		$c->query( "SELECT RELEASE_LOCK('{$nome}')" );
		$this->assertSame( $org, Acesso::verificar( $email, $codigo, self::IP ) );
	}

	public function test_leitura_fresca_dentro_da_trava_nao_usa_cache_velho(): void {
		global $wpdb;
		if ( wp_using_ext_object_cache() ) {
			$this->markTestSkipped( 'Cenário do cache de opções do próprio PHP.' );
		}
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$this->usar_cookie( $token );
		$linha = $this->registros()[0];
		get_option( $linha->option_name ); // esta requisição "viu" o registro (cache de opções cheio)
		// Outra requisição já consumiu o código: o registro sumiu do banco.
		$base = preg_replace( '/^_transient_/', '', $linha->option_name );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name IN (%s, %s)", '_transient_' . $base, '_transient_timeout_' . $base ) );
		$this->assertWPError( Acesso::verificar( $email, $codigo, self::IP ), 'não aceita o código já consumido por outra requisição' );
	}

	// --- Equipe, bloqueados, desconhecidos ----------------------------------

	public function test_equipe_nao_recebe_codigo_e_nao_entra(): void {
		foreach ( [ 'editor', 'administrator', 'agenda_curador', 'author' ] as $i => $papel ) {
			$id    = $this->usuario( $papel );
			$email = $this->email_de( $id );
			$ip    = '198.51.100.' . ( 30 + $i );
			$antes = count( $this->emails() );
			$this->assertTrue( $this->pedir( $email, $ip ), "$papel: mesma resposta" );
			$novos = array_slice( $this->emails(), $antes );
			foreach ( $novos as $m ) {
				$this->assertDoesNotMatchRegularExpression( '/\b\d{6}\b/', wp_strip_all_tags( $m['message'] ), "$papel não recebe código" );
				$this->assertStringContainsString( 'login do painel', $m['message'] );
			}
			$this->usar_cookie( $this->ultimo_token() );
			foreach ( [ '000000', '123456', '999999' ] as $palpite ) {
				$this->assertWPError( Acesso::verificar( $email, $palpite, $ip ) );
			}
		}
	}

	public function test_codigo_emitido_antes_nao_vale_se_a_conta_virou_equipe(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		( new \WP_User( $org ) )->set_role( 'editor' );
		$this->usar_cookie( $token );
		$this->assertWPError( Acesso::verificar( $email, $codigo, self::IP ) );
		$this->assertSame( 0, get_current_user_id() );
	}

	public function test_bloqueado_nao_recebe_codigo_nem_entra(): void {
		$org = Fabrica::organizador( [ 'agenda_bloqueado' => 1 ] );
		$email = $this->email_de( $org );
		$this->assertTrue( $this->pedir( $email ), 'mesma resposta' );
		$this->assertSame( '', $this->ultimo_codigo(), 'nenhum código' );

		$outro = Fabrica::organizador();
		$email2 = $this->email_de( $outro );
		[ $token, $codigo ] = $this->fluxo( $email2, '198.51.100.40' );
		update_user_meta( $outro, 'agenda_bloqueado', 1 ); // bloqueado depois de pedir
		$this->usar_cookie( $token );
		$this->assertWPError( Acesso::verificar( $email2, $codigo, self::IP ) );
	}

	public function test_resposta_igual_para_equipe_organizador_desconhecido_e_bloqueado(): void {
		$casos = [
			'organizador' => $this->email_de( Fabrica::organizador() ),
			'desconhecido' => 'ninguem-nunca-viu@example.org',
			'equipe'       => $this->email_de( $this->usuario( 'editor' ) ),
			'bloqueado'    => $this->email_de( Fabrica::organizador( [ 'agenda_bloqueado' => 1 ] ) ),
			'assinante'    => $this->email_de( $this->usuario( 'subscriber' ) ),
		];
		$resultados = [];
		$n = 0;
		foreach ( $casos as $nome => $email ) {
			$this->cookies = [];
			$mails_antes   = count( $this->emails() );
			$regs_antes    = count( $this->registros() );
			$r             = $this->pedir( $email, '198.51.100.' . ( 50 + $n ) );
			$cookie        = $this->cookies;
			$this->assertCount( 1, $cookie, "$nome: um cookie emitido" );
			$this->assertMatchesRegularExpression( '/^[0-9a-f]{48}$/', $cookie[0]['valor'] );
			$opc = $cookie[0]['opcoes'];
			$this->assertEqualsWithDelta( time() + 900, $opc['expires'], 5 );
			unset( $opc['expires'] );
			$this->assertSame( 1, count( $this->emails() ) - $mails_antes, "$nome: exatamente um e-mail (código ou aviso)" );
			$this->assertSame( 1, count( $this->registros() ) - $regs_antes, "$nome: o mesmo trabalho (um registro)" );

			$this->usar_cookie( $cookie[0]['valor'] );
			$g = Acesso::verificar( $email, '000000' === $this->ultimo_codigo() ? '111111' : '000000', '198.51.100.' . ( 50 + $n ) );
			$resultados[ $nome ] = [ 'pedir' => $r, 'cookie' => $opc, 'palpite' => [ $g->get_error_code(), $g->get_error_message(), $g->get_error_data() ] ];
			++$n;
		}
		$ref = reset( $resultados );
		foreach ( $resultados as $nome => $res ) {
			$this->assertSame( $ref, $res, "$nome: resposta idêntica à do organizador" );
		}
		$this->assertTrue( $ref['pedir'] );
	}

	public function test_limitado_responde_igual_para_qualquer_email(): void {
		$casos = [
			$this->email_de( Fabrica::organizador() ),
			'desconhecido-limite@example.org',
			$this->email_de( $this->usuario( 'editor' ) ),
		];
		$erros = [];
		foreach ( $casos as $i => $email ) {
			for ( $k = 0; $k < 3; $k++ ) {
				$this->assertTrue( $this->pedir( $email, '198.51.102.' . ( $i * 10 + $k + 1 ) ) );
			}
			$r = $this->pedir( $email, '198.51.102.' . ( $i * 10 + 9 ) );
			$this->assertWPError( $r );
			$erros[] = [ $r->get_error_code(), $r->get_error_message(), $r->get_error_data() ];
		}
		$this->assertSame( 'agenda_acesso_limite', $erros[0][0] );
		$this->assertSame( $erros[0], $erros[1] );
		$this->assertSame( $erros[0], $erros[2] );
	}

	public function test_limite_por_ip(): void {
		for ( $i = 1; $i <= 10; $i++ ) {
			$this->assertTrue( $this->pedir( "ip{$i}@example.org", '203.0.113.50' ) );
		}
		$r = $this->pedir( 'ip11@example.org', '203.0.113.50' );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_acesso_limite', $r->get_error_code() );
		$this->assertNull( get_user_by( 'email', 'ip11@example.org' ) ?: null, 'nada foi criado depois do limite' );
		$this->assertTrue( $this->pedir( 'ip12@example.org', '203.0.113.51' ), 'outro IP segue livre' );
	}

	// --- Contas ------------------------------------------------------------

	public function test_cria_conta_so_para_email_sem_conta_e_marca_pre_criada(): void {
		$this->pedir( 'novata@example.org' );
		$u = get_user_by( 'email', 'novata@example.org' );
		$this->assertNotFalse( $u );
		$this->assertContains( Organizador::PAPEL, $u->roles );
		$this->assertSame( '1', (string) get_user_meta( $u->ID, 'agenda_pre_criado', true ) );
		$this->assertMatchesRegularExpression( '/^\d{6}$/', $this->ultimo_codigo(), 'a conta nova também recebe o código' );
	}

	public function test_conta_existente_nunca_e_alterada(): void {
		$assinante = $this->usuario( 'subscriber' );
		$antes     = get_userdata( $assinante );
		$this->assertTrue( $this->pedir( $this->email_de( $assinante ) ) );
		[ $token, $codigo ] = [ $this->ultimo_token(), $this->ultimo_codigo() ];
		$this->assertNotSame( '', $codigo, 'assinante comum recebe código' );
		$this->usar_cookie( $token );
		$this->assertSame( $assinante, Acesso::verificar( $this->email_de( $assinante ), $codigo, self::IP ) );
		$depois = get_userdata( $assinante );
		$this->assertSame( $antes->roles, $depois->roles, 'nem o pedido nem a verificação mudam papéis' );
		$this->assertSame( '', (string) get_user_meta( $assinante, 'agenda_pre_criado', true ) );

		$org = Fabrica::organizador();
		$meta = get_user_meta( $org );
		$this->pedir( $this->email_de( $org ), '198.51.100.60' );
		$this->assertSame( $meta, get_user_meta( $org ), 'organizador existente intocado' );

		$editor = $this->usuario( 'editor' );
		$roles = get_userdata( $editor )->roles;
		$this->pedir( $this->email_de( $editor ), '198.51.100.61' );
		$this->assertSame( $roles, get_userdata( $editor )->roles );
		$this->assertSame( '', (string) get_user_meta( $editor, 'agenda_pre_criado', true ) );
	}

	public function test_criar_novo_roda_dentro_da_trava(): void {
		$this->negar_trava( 'acesso_conta:' );
		$r = $this->pedir( 'sem-trava@example.org' );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_acesso_limite', $r->get_error_code(), 'erro genérico, igual ao do limite' );
		remove_all_filters( 'agenda_maisblog_trava_obtida' );
		$this->assertFalse( get_user_by( 'email', 'sem-trava@example.org' ), 'sem a trava nenhuma conta é criada' );
		$this->assertCount( 0, $this->emails() );
	}

	public function test_corrida_de_criacao_nao_duplica_conta(): void {
		$this->pedir( 'dupla@example.org', '198.51.100.70' );
		$this->pedir( 'DUPLA@example.org', '198.51.100.71' );
		$this->assertCount( 1, get_users( [ 'search' => 'dupla@example.org', 'search_columns' => [ 'user_email' ] ] ) );
	}

	// --- Entrar ------------------------------------------------------------

	public function test_entrar_exige_codigo_verificado_na_requisicao(): void {
		$org = Fabrica::organizador();
		$r   = Acesso::entrar( $org );
		$this->assertWPError( $r );
		$this->assertSame( 0, get_current_user_id() );
		$this->assertSame( [], $this->sessoes );
	}

	public function test_entrar_loga_dispara_acao_propria_e_marca_o_wp_login(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$this->usar_cookie( $token );

		$visto_login = null;
		$acao        = [];
		add_action( 'wp_login', static function () use ( &$visto_login ) {
			$visto_login = Acesso::entrando();
		}, 10, 2 );
		add_action( 'agenda_maisblog_acesso_entrou', static function ( $id ) use ( &$acao ) {
			$acao[] = [ $id, Acesso::entrando() ];
		} );

		$id = Acesso::verificar( $email, $codigo, self::IP );
		$this->assertTrue( Acesso::entrar( $id ) );
		$this->assertSame( $org, get_current_user_id() );
		$this->assertSame( $org, $visto_login, 'dentro do wp_login deste fluxo a marca vale o ID' );
		$this->assertSame( [ [ $org, $org ] ], $acao );
		$this->assertSame( 0, Acesso::entrando(), 'a marca some depois' );
		$this->assertCount( 1, $this->sessoes );
		$this->assertSame( $org, $this->sessoes[0]['user_id'] );
		$ultimo = $this->cookies[ count( $this->cookies ) - 1 ];
		$this->assertSame( '', $ultimo['valor'], 'o cookie do fluxo é apagado' );
		$this->assertLessThan( time(), $ultimo['opcoes']['expires'] );
		$this->assertArrayNotHasKey( Acesso::COOKIE, $_COOKIE );

		// Verificado uma vez, entra uma vez só.
		wp_set_current_user( 0 );
		$this->assertWPError( Acesso::entrar( $id ) );
	}

	public function test_login_comum_nao_tem_a_marca(): void {
		$u = $this->usuario( 'subscriber' );
		wp_set_password( 'senha-forte-123', $u );
		$visto = null;
		add_action( 'wp_login', static function () use ( &$visto ) {
			$visto = Acesso::entrando();
		} );
		$r = wp_signon( [ 'user_login' => get_userdata( $u )->user_login, 'user_password' => 'senha-forte-123' ] );
		$this->assertNotWPError( $r );
		$this->assertSame( 0, $visto, 'login por senha não carrega a marca do fluxo' );
	}

	public function test_entrar_recusa_equipe_e_bloqueado_mesmo_com_prova(): void {
		// Prova forjada: simula verificação anterior para uma conta que virou equipe/bloqueada.
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$this->usar_cookie( $token );
		$id = Acesso::verificar( $email, $codigo, self::IP );
		( new \WP_User( $id ) )->set_role( 'editor' );
		$r = Acesso::entrar( $id );
		$this->assertWPError( $r );
		$this->assertSame( 0, get_current_user_id() );

		$org2 = Fabrica::organizador();
		$email2 = $this->email_de( $org2 );
		[ $token2, $codigo2 ] = $this->fluxo( $email2, '198.51.100.80' );
		$this->usar_cookie( $token2 );
		$id2 = Acesso::verificar( $email2, $codigo2, self::IP );
		update_user_meta( $id2, 'agenda_bloqueado', 1 );
		$this->assertWPError( Acesso::entrar( $id2 ) );
		$this->assertSame( 0, get_current_user_id() );
	}

	public function test_entrar_regenera_a_sessao(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		// O navegador já traz uma sessão válida (plantada/fixada) do mesmo usuário.
		$gerenciador = \WP_Session_Tokens::get_instance( $org );
		$velho       = $gerenciador->create( time() + 3600 );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $org, time() + 3600, 'logged_in', $velho );
		$this->assertTrue( $gerenciador->verify( $velho ) );

		[ $token, $codigo ] = $this->fluxo( $email );
		$this->usar_cookie( $token );
		$id = Acesso::verificar( $email, $codigo, self::IP );
		$this->assertTrue( Acesso::entrar( $id ) );

		$novo = $this->sessoes[0]['token'];
		$this->assertNotSame( $velho, $novo, 'token novo a cada entrada' );
		$this->assertFalse( \WP_Session_Tokens::get_instance( $org )->verify( $velho ), 'a sessão antiga do navegador morre' );
		$this->assertTrue( \WP_Session_Tokens::get_instance( $org )->verify( $novo ) );
	}

	public function test_sessao_de_outra_conta_no_mesmo_navegador_tambem_morre(): void {
		$outra = $this->usuario( 'subscriber' );
		$g     = \WP_Session_Tokens::get_instance( $outra );
		$t     = $g->create( time() + 3600 );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $outra, time() + 3600, 'logged_in', $t );
		wp_set_current_user( $outra );

		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$this->usar_cookie( $token );
		Acesso::entrar( Acesso::verificar( $email, $codigo, self::IP ) );
		$this->assertFalse( \WP_Session_Tokens::get_instance( $outra )->verify( $t ) );
		$this->assertSame( $org, get_current_user_id() );
	}

	public function test_lembrar_so_para_conta_de_organizador(): void {
		// Organizador puro: cookie "lembrar" (14 dias no núcleo; a Task 8b leva a 90).
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$this->usar_cookie( $token );
		Acesso::entrar( Acesso::verificar( $email, $codigo, self::IP ) );
		$this->assertGreaterThan( time() + 10 * DAY_IN_SECONDS, $this->sessoes[0]['expiration'] );

		// Assinante comum: sessão curta (o papel só muda depois, na Task 8b).
		$this->sessoes = [];
		wp_set_current_user( 0 );
		$sub = $this->usuario( 'subscriber' );
		$email2 = $this->email_de( $sub );
		[ $token2, $codigo2 ] = $this->fluxo( $email2, '198.51.100.90' );
		$this->usar_cookie( $token2 );
		Acesso::entrar( Acesso::verificar( $email2, $codigo2, self::IP ) );
		$this->assertLessThan( time() + 3 * DAY_IN_SECONDS, $this->sessoes[0]['expiration'] );
	}

	// --- CSRF e formulários -------------------------------------------------

	public function test_pedido_sem_nonce_valido_e_recusado(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		foreach ( [ [], [ Acesso::CAMPO_NONCE => 'x' ], [ Acesso::CAMPO_NONCE => wp_create_nonce( 'outra_acao' ) ] ] as $extra ) {
			$r = Acesso::receber_pedido( [ 'email' => $email ] + $extra );
			$this->assertWPError( $r );
			$this->assertSame( 'agenda_acesso_nonce', $r->get_error_code() );
		}
		$this->assertCount( 0, $this->emails(), 'nenhum e-mail sem nonce' );
		$this->assertTrue( Acesso::receber_pedido( [ 'email' => $email, Acesso::CAMPO_NONCE => Acesso::nonce_pedir() ] ) );
		$this->assertCount( 1, $this->emails() );
	}

	public function test_verificacao_exige_nonce_preso_ao_cookie_do_navegador(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		$this->assertTrue( Acesso::receber_pedido( [ 'email' => $email, Acesso::CAMPO_NONCE => Acesso::nonce_pedir() ] ) );
		$codigo = $this->ultimo_codigo();
		$token  = $this->ultimo_token();
		$nonce  = Acesso::nonce_verificar();
		$this->assertNotSame( '', $nonce );

		$post = [ 'email' => $email, 'codigo' => $codigo ];
		// Sem nonce, com nonce de outra ação e com o nonce de OUTRO navegador (outro token): todos recusados.
		$this->assertWPError( Acesso::receber_verificacao( $post ) );
		$this->assertWPError( Acesso::receber_verificacao( $post + [ Acesso::CAMPO_NONCE => Acesso::nonce_pedir() ] ) );
		$this->usar_cookie( str_repeat( 'b', 48 ) );
		$nonce_alheio = Acesso::nonce_verificar();
		$this->usar_cookie( $token );
		$r = Acesso::receber_verificacao( $post + [ Acesso::CAMPO_NONCE => $nonce_alheio ] );
		$this->assertWPError( $r );
		$this->assertSame( 'agenda_acesso_nonce', $r->get_error_code() );
		$this->assertSame( 0, get_current_user_id(), 'nenhum login por formulário forjado' );

		// A recusa por nonce não gastou tentativa nem o código.
		$this->assertTrue( Acesso::receber_verificacao( $post + [ Acesso::CAMPO_NONCE => $nonce ] ) );
		$this->assertSame( $org, get_current_user_id() );
	}

	public function test_nonce_de_verificacao_sem_cookie_e_vazio(): void {
		unset( $_COOKIE[ Acesso::COOKIE ] );
		$this->assertSame( '', Acesso::nonce_verificar() );
	}

	public function test_formularios_entram_sem_barras_magicas(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		$this->assertTrue( Acesso::receber_pedido( wp_slash( [ 'email' => $email, Acesso::CAMPO_NONCE => Acesso::nonce_pedir() ] ) ) );
		$this->assertCount( 1, $this->emails() );
	}

	// --- Privacidade -------------------------------------------------------

	public function test_nenhum_dado_pessoal_no_log_nem_nas_mensagens_de_erro(): void {
		global $wpdb;
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$this->usar_cookie( $token );
		$erro = Acesso::verificar( $email, $this->errado( $codigo ), self::IP );
		$this->assertStringNotContainsString( $email, wp_json_encode( [ $erro->get_error_message(), $erro->get_error_data() ] ) );
		Acesso::entrar( Acesso::verificar( $email, $codigo, self::IP ) );
		$limite = $this->pedir( 'a@example.org', self::IP );
		$tabela = Instalador::tabela_log();
		$linhas = (array) $wpdb->get_results( "SELECT * FROM {$tabela}" );
		$this->assertStringNotContainsString( $email, wp_json_encode( $linhas ) );
		$this->assertStringNotContainsString( $codigo, wp_json_encode( $linhas ) );
	}

	// --- Rodada de correção 1 ----------------------------------------------

	/** Chave de Limite como o Acesso monta (reflexão no HMAC privado): prefixo + 32 primeiros do resumo. */
	private function chave_limite( string $prefixo, string $finalidade, string $dado ): string {
		$m = new \ReflectionMethod( Acesso::class, 'resumo' );
		$m->setAccessible( true );
		return $prefixo . ':' . substr( $m->invoke( null, $finalidade, $dado ), 0, 32 );
	}

	private function reiniciar_estatico(): void {
		$p = new \ReflectionProperty( Acesso::class, 'provados' );
		$p->setAccessible( true );
		$p->setValue( null, [] );
		$p = new \ReflectionProperty( Acesso::class, 'entrando' );
		$p->setAccessible( true );
		$p->setValue( null, 0 );
	}

	public function test_cookies_inventados_nao_esgotam_o_orcamento_da_vitima(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$atacante = '203.0.113.200';

		$erros = [];
		for ( $i = 0; $i < 50; $i++ ) {
			$this->usar_cookie( bin2hex( random_bytes( 24 ) ) );
			$r = Acesso::verificar( $email, '000000', $atacante );
			$this->assertWPError( $r );
			$erros[ $r->get_error_code() . '|' . $r->get_error_message() ] = true;
		}
		$this->assertCount( 1, $erros, 'sempre a mesma resposta' );
		$this->assertTrue( Limite::disponivel( $this->chave_limite( 'acesso_fe', 'email', $email ), 10 ), 'orçamento da vítima intacto' );
		$this->assertTrue( Limite::disponivel( $this->chave_limite( 'acesso_fd', 'email', $email ), 30 ) );
		$this->assertFalse( Limite::disponivel( $this->chave_limite( 'acesso_nr', 'ip', $atacante ), 30 ), 'o IP que só erra cookie estoura o próprio orçamento' );
		$this->assertTrue( Limite::disponivel( $this->chave_limite( 'acesso_fi', 'ip', $atacante ), 20 ), 'e não gasta o de falhas reais' );

		// O IP que estourou o orçamento "sem registro" é recusado até com um código real.
		$outro = Fabrica::organizador();
		[ $t_outro, $c_outro ] = $this->fluxo( $this->email_de( $outro ), '198.51.100.99' );
		$this->usar_cookie( $t_outro );
		$this->assertWPError( Acesso::verificar( $this->email_de( $outro ), $c_outro, $atacante ), 'IP esgotado: recusado igual' );

		$this->usar_cookie( $token );
		$this->assertSame( $org, Acesso::verificar( $email, $codigo, self::IP ), 'o código legítimo da vítima segue valendo' );
	}

	public function test_falhas_reais_contam_no_email_do_registro_e_nao_no_digitado(): void {
		$vitima = $this->email_de( Fabrica::organizador() );
		$ator   = $this->email_de( Fabrica::organizador() );
		[ $token, $codigo ] = $this->fluxo( $ator, '198.51.100.71' );
		$this->usar_cookie( $token );
		for ( $i = 0; $i < 4; $i++ ) { // digita o e-mail da vítima com o registro do próprio atacante
			$this->assertWPError( Acesso::verificar( $vitima, $this->errado( $codigo ), self::IP ) );
		}
		$this->assertTrue( Limite::disponivel( $this->chave_limite( 'acesso_fe', 'email', $vitima ), 1 ), 'nada na conta da vítima' );
		$this->assertFalse( Limite::disponivel( $this->chave_limite( 'acesso_fe', 'email', $ator ), 4 ), 'as 4 falhas ficam no e-mail do registro' );
		$this->assertFalse( Limite::disponivel( $this->chave_limite( 'acesso_fi', 'ip', self::IP ), 4 ) );
	}

	public function test_teto_diario_de_falhas_por_email(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		[ $token, $codigo ] = $this->fluxo( $email );
		$chave = $this->chave_limite( 'acesso_fd', 'email', $email );
		for ( $i = 0; $i < 30; $i++ ) {
			$this->assertTrue( Limite::consumir( $chave, 30, DAY_IN_SECONDS ) );
		}
		$this->usar_cookie( $token );
		$this->assertWPError( Acesso::verificar( $email, $codigo, self::IP ), '30 falhas no dia: nem o código certo' );
	}

	public function test_registro_antigo_que_reaparece_nao_vale_nem_e_reescrito(): void {
		$org = Fabrica::organizador();
		$email = $this->email_de( $org );
		$nome = new \ReflectionMethod( Acesso::class, 'nome_do_registro' );
		$nome->setAccessible( true );

		[ $token1, $codigo1 ] = $this->fluxo( $email );
		$nome1 = $nome->invoke( null, $token1 );
		$reg1  = get_transient( $nome1 );
		[ $token2, $codigo2 ] = $this->fluxo( $email ); // apaga o registro 1
		$this->assertFalse( get_transient( $nome1 ) );

		// Corrida: o registro 1 volta ao banco depois do novo pedido (outra requisição o regravou).
		set_transient( $nome1, $reg1, 600 );
		$this->usar_cookie( $token1 );
		$this->assertWPError( Acesso::verificar( $email, $codigo1, self::IP ), 'o código certo do pedido antigo não vale' );
		$this->assertFalse( get_transient( $nome1 ), 'e o registro velho é apagado' );

		set_transient( $nome1, $reg1, 600 );
		$this->assertWPError( Acesso::verificar( $email, $this->errado( $codigo1 ), self::IP ) );
		$this->assertFalse( get_transient( $nome1 ), 'um palpite errado não o regrava' );

		$this->usar_cookie( $token2 );
		$this->assertSame( $org, Acesso::verificar( $email, $codigo2, self::IP ), 'o pedido vigente segue valendo' );
	}

	public function test_limites_de_pedido_valem_por_prefixo_ipv6(): void {
		for ( $i = 1; $i <= 10; $i++ ) {
			$this->assertTrue( $this->pedir( "v6{$i}@example.org", '2001:db8:aaaa:bbbb:' . dechex( $i ) . '::' . dechex( $i * 7 ) ) );
		}
		$r = $this->pedir( 'v6x@example.org', '2001:db8:aaaa:bbbb:ffff:1:2:3' );
		$this->assertWPError( $r, 'mesmo /64: mesmo balde' );
		$this->assertTrue( $this->pedir( 'v6y@example.org', '2001:db8:aaaa:cccc::1' ), 'outro /64 segue livre' );
	}
}
