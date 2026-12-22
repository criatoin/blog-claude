<?php
namespace MaisBlog\Agenda\Comunidade;

use MaisBlog\Agenda\Emails;
use MaisBlog\Agenda\Trava;

defined( 'ABSPATH' ) || exit;

/**
 * Login sem senha do organizador: código de 6 dígitos por e-mail (implementação própria, sem plugin).
 *
 * Fluxo: pedir_codigo() -> e-mail com o código + cookie HttpOnly com um token aleatório (o e-mail NUNCA
 * vai para URL) -> verificar() -> entrar(). O código nunca é gravado: só o HMAC (segredo do site) num
 * transiente de 15 min, uso único, 5 tentativas, tudo dentro de Trava. Conta da equipe e bloqueada
 * nunca recebem código; a resposta a quem pede é a mesma para equipe, organizador, bloqueado e e-mail
 * desconhecido (inclusive o trabalho feito: um registro, um cookie, um e-mail).
 *
 * Gancho para a Task 8b: depois de um código verificado, entrar() dispara a ação
 * `agenda_maisblog_acesso_entrou` ($user_id). É o ÚNICO ponto em que o papel de organizador pode ser dado
 * (prova de posse do e-mail antes de qualquer mudança). `wp_login` também dispara, com Acesso::entrando() = ID.
 */
final class Acesso {

	public const COOKIE      = 'agenda_maisblog_acesso';
	public const CAMPO_NONCE = 'agenda_acesso_nonce';

	private const VALIDADE_S      = 900; // 15 minutos
	private const MAX_TENTATIVAS  = 5;   // por código emitido
	private const PEDIDOS_EMAIL   = 3;   // por 15 min
	private const PEDIDOS_IP      = 10;  // por hora
	private const FALHAS_EMAIL    = 10;  // erros de código por e-mail por hora (somando todos os códigos)
	private const FALHAS_IP       = 20;  // erros de código por IP por hora
	private const FALHAS_EMAIL_DIA = 30; // erros por e-mail por 24 h (limita a força bruta de longo prazo)
	private const SEM_REGISTRO_IP  = 30; // verificações por hora de um IP contra tokens sem registro vivo
	private const SEM_REGISTRO     = -1;

	/** ID que está entrando AGORA por este fluxo (0 fora dele): distingue do login por senha no `wp_login`. */
	private static int $entrando = 0;

	/** @var array<int,true> Usuários cujo código foi verificado nesta requisição (entrar() só aceita estes, uma vez). */
	private static array $provados = [];

	// --- Entrada direta (sem código) ---------------------------------------

	private const ENTRADAS_IP = 20; // entradas diretas por IP por hora

	/**
	 * Entra só com o e-mail, sem código (decisão do Danillo em 11/12/2026: o código travava quem queria divulgar).
	 * Cria a conta se não existir. Conta da equipe e conta bloqueada NUNCA entram por aqui. Todo evento enviado
	 * continua nascendo `pending` e passa pela curadoria; o organizador só mexe no que ainda não foi aprovado.
	 *
	 * @return true|\WP_Error
	 */
	public static function entrar_direto( string $email, string $ip ) {
		$email = self::normalizar_email( $email );
		if ( '' === $email ) {
			return new \WP_Error( 'agenda_acesso_email', __( 'Informe um e-mail válido.', 'agenda-maisblog' ) );
		}
		if ( ! Limite::consumir( 'acesso_di:' . self::resumo( 'ip', self::ip_valido( $ip ) ), self::ENTRADAS_IP, HOUR_IN_SECONDS ) ) {
			return self::erro_limite();
		}
		$uid = Trava::executar(
			'acesso_conta:' . substr( self::resumo( 'email', $email ), 0, 32 ),
			static function () use ( $email ): int {
				if ( Organizador::e_conta_da_equipe( $email ) ) {
					return -1;
				}
				$usuario = get_user_by( 'email', $email );
				if ( ! $usuario ) {
					$criado = Organizador::criar_novo( $email );
					if ( is_wp_error( $criado ) && 'agenda_conta_existe' !== $criado->get_error_code() ) {
						return 0;
					}
					$usuario = get_user_by( 'email', $email );
				}
				if ( ! $usuario ) {
					return 0;
				}
				return self::pode_entrar( (int) $usuario->ID ) ? (int) $usuario->ID : -1;
			}
		);
		if ( -1 === $uid ) {
			return new \WP_Error( 'agenda_acesso_recusado', __( 'Este e-mail não pode entrar por aqui. Se for uma conta da equipe, use o login do painel; se não, fale com a equipe.', 'agenda-maisblog' ) );
		}
		if ( ! is_int( $uid ) || $uid <= 0 ) {
			return self::erro_limite();
		}
		self::$provados[ $uid ] = true;
		return self::entrar( $uid );
	}

	/**
	 * POST do formulário "entrar com e-mail". Recebe o $_POST cru (com barras do WP).
	 *
	 * @return true|\WP_Error
	 */
	public static function receber_entrada( array $post ) {
		$post = wp_unslash( $post );
		if ( ! self::nonce_ok( $post, 'agenda_acesso_pedir' ) ) {
			return self::erro_nonce();
		}
		return self::entrar_direto( self::texto( $post, 'email' ), Limite::ip() );
	}

	// --- Pedido do código (fora de uso desde 11/12/2026; mantido para voltar, se preciso) ---

	/**
	 * Pede um código. A resposta de sucesso é sempre a mesma, exista ou não o e-mail e seja de quem for.
	 *
	 * @return true|\WP_Error 'agenda_acesso_email' (formato), 'agenda_acesso_limite' (limite ou indisponível: genérico).
	 */
	public static function pedir_codigo( string $email, string $ip ) {
		$email = self::normalizar_email( $email );
		if ( '' === $email ) {
			return new \WP_Error( 'agenda_acesso_email', __( 'Informe um e-mail válido.', 'agenda-maisblog' ) );
		}
		$ip = self::ip_valido( $ip );

		// Os limites valem para QUALQUER e-mail (existente ou não): não viram sinal de que a conta existe.
		if ( ! Limite::consumir( 'acesso_pi:' . self::resumo( 'ip', $ip ), self::PEDIDOS_IP, HOUR_IN_SECONDS )
			|| ! Limite::consumir( 'acesso_pe:' . self::resumo( 'email', $email ), self::PEDIDOS_EMAIL, self::VALIDADE_S ) ) {
			return self::erro_limite();
		}

		$token = bin2hex( random_bytes( 24 ) );
		// Check-then-insert da conta e troca do código vigente: uma requisição por e-mail de cada vez.
		$feito = Trava::executar(
			'acesso_conta:' . substr( self::resumo( 'email', $email ), 0, 32 ),
			static fn() => self::emitir( $email, $token )
		);
		if ( ! is_array( $feito ) ) {
			return self::erro_limite(); // trava ocupada ou conta impossível: mesma mensagem do limite
		}

		self::enviar_email( $email, $feito['tipo'], $feito['codigo'] );
		self::emitir_cookie( $token, time() + self::VALIDADE_S );
		return true;
	}

	/**
	 * Dentro da trava do e-mail: decide o tipo, cria a conta se NÃO existir nenhuma e grava o registro.
	 * Todo caminho grava um registro (o das contas sem código é "isca", com uid 0) e gasta um hash de senha
	 * quando não criou conta: o trabalho é o mesmo para quem observa de fora.
	 *
	 * @return array{tipo:string,codigo:string}|null
	 */
	private static function emitir( string $email, string $token ): ?array {
		$tipo = 'codigo';
		$uid  = 0;
		$novo = false;

		if ( Organizador::e_conta_da_equipe( $email ) ) {
			$tipo = 'equipe';
		} else {
			$usuario = get_user_by( 'email', $email );
			if ( ! $usuario ) {
				$criado = Organizador::criar_novo( $email ); // só para e-mail SEM conta; existente nunca é alterada aqui
				if ( is_wp_error( $criado ) && 'agenda_conta_existe' !== $criado->get_error_code() ) {
					return null;
				}
				$novo    = ! is_wp_error( $criado );
				$usuario = get_user_by( 'email', $email );
				if ( ! $usuario ) {
					return null;
				}
			}
			if ( Organizador::e_conta_da_equipe( (int) $usuario->ID ) ) {
				$tipo = 'equipe';
			} elseif ( Organizador::bloqueado( (int) $usuario->ID ) ) {
				$tipo = 'bloqueado';
			} else {
				$uid = (int) $usuario->ID;
			}
		}
		if ( ! $novo ) {
			wp_hash_password( bin2hex( random_bytes( 8 ) ) ); // equivale ao custo de criar a conta
		}

		$codigo   = sprintf( '%06d', random_int( 0, 999999 ) );
		$nome     = self::nome_do_registro( $token );
		$email_h  = self::resumo( 'email', $email );
		$ponteiro = self::nome_do_ponteiro( $email_h );

		$antigo = self::ler( $ponteiro ); // novo pedido invalida o anterior
		if ( is_string( $antigo ) && $antigo !== $nome ) {
			delete_transient( $antigo );
		}
		self::gravar(
			$nome,
			[
				'u'   => $uid, // 0 = isca (equipe, bloqueado): nenhum código enviado vale
				'e'   => $email_h,
				'c'   => self::resumo( 'codigo', hash( 'sha256', $token ) . ':' . $codigo ),
				't'   => 0,
				'ate' => time() + self::VALIDADE_S,
			]
		);
		set_transient( $ponteiro, $nome, self::VALIDADE_S );
		return [ 'tipo' => $tipo, 'codigo' => $codigo ];
	}

	private static function enviar_email( string $email, string $tipo, string $codigo ): void {
		if ( 'codigo' === $tipo ) {
			Emails::enviar(
				$email,
				__( 'Seu código de acesso', 'agenda-maisblog' ),
				[
					'titulo'     => __( 'Seu código de acesso', 'agenda-maisblog' ),
					'previa'     => sprintf( __( 'Seu código de acesso: %s', 'agenda-maisblog' ), $codigo ), // translators: %s = código de 6 dígitos
					'codigo'     => $codigo,
					'paragrafos' => [
						__( 'Use o código abaixo para entrar na agenda do +blog.', 'agenda-maisblog' ),
						__( 'Ele só pode ser usado uma vez. Se não foi você quem pediu, ignore este e-mail.', 'agenda-maisblog' ),
					],
				]
			);
		} elseif ( 'equipe' === $tipo ) {
			Emails::enviar(
				$email,
				__( 'Sua conta entra pelo login do painel', 'agenda-maisblog' ),
				[
					'titulo'     => __( 'Sua conta entra pelo login do painel', 'agenda-maisblog' ),
					'paragrafos' => [ __( 'Alguém pediu um código de acesso para este e-mail, mas contas da equipe entram pelo login do painel, com usuário e senha.', 'agenda-maisblog' ) ],
					'botao'      => [ 'texto' => __( 'Ir para o login do painel', 'agenda-maisblog' ), 'url' => wp_login_url() ],
				]
			);
		} else {
			Emails::enviar(
				$email,
				__( 'Não foi possível liberar o acesso', 'agenda-maisblog' ),
				[
					'titulo'     => __( 'Não foi possível liberar o acesso', 'agenda-maisblog' ),
					'paragrafos' => [ __( 'Não conseguimos enviar um código para este e-mail. Se você acha que isso é um engano, fale com a equipe.', 'agenda-maisblog' ) ],
				]
			);
		}
	}

	// --- Verificação -------------------------------------------------------

	/**
	 * Confere o código do navegador que pediu (token do cookie). Uma única resposta de erro para qualquer causa
	 * (sem cookie, vencido, errado, esgotado, equipe, bloqueado, trava ocupada).
	 *
	 * @return int|\WP_Error ID do usuário verificado.
	 */
	public static function verificar( string $email, string $codigo, string $ip ) {
		$email = self::normalizar_email( $email );
		$ip    = self::ip_valido( $ip );
		$token = self::token_do_cookie();
		if ( '' === $token ) {
			return self::erro_codigo();
		}
		// Vazio, curto, longo ou com letras: segue o MESMO caminho e gasta tentativa (não cai em nada diferente).
		$codigo = substr( (string) preg_replace( '/\s+/u', '', $codigo ), 0, 64 );

		$ip_h               = self::resumo( 'ip', $ip );
		$chave_sem_registro = 'acesso_nr:' . substr( $ip_h, 0, 32 );
		$chave_falhas_ip    = 'acesso_fi:' . substr( $ip_h, 0, 32 );
		if ( ! Limite::disponivel( $chave_sem_registro, self::SEM_REGISTRO_IP ) ) {
			return self::erro_codigo(); // IP que só erra cookie: recusado igual, sem tocar em nada
		}
		$previo = self::ler( self::nome_do_registro( $token ) );
		if ( ! is_array( $previo ) || ! isset( $previo['e'] ) || ! is_string( $previo['e'] ) ) {
			return self::sem_registro( $chave_sem_registro );
		}
		// Orçamentos de falha são do e-mail GUARDADO no registro (para o qual um código foi mesmo emitido), nunca do digitado.
		$chave_falhas_email = 'acesso_fe:' . substr( $previo['e'], 0, 32 );
		$chave_falhas_dia   = 'acesso_fd:' . substr( $previo['e'], 0, 32 );
		if ( ! Limite::disponivel( $chave_falhas_email, self::FALHAS_EMAIL )
			|| ! Limite::disponivel( $chave_falhas_dia, self::FALHAS_EMAIL_DIA )
			|| ! Limite::disponivel( $chave_falhas_ip, self::FALHAS_IP ) ) {
			return self::erro_codigo();
		}

		$uid = Trava::executar( self::chave_trava_verificacao( $token ), static fn() => self::conferir( $email, $codigo, $token ) );
		if ( is_int( $uid ) && $uid > 0 ) {
			return $uid;
		}
		if ( self::SEM_REGISTRO === $uid ) { // o registro morreu entre a leitura e a trava
			return self::sem_registro( $chave_sem_registro );
		}
		if ( 0 === $uid ) { // falha de verdade (não a trava ocupada): conta nos orçamentos do e-mail do registro e do IP
			Limite::consumir( $chave_falhas_email, self::FALHAS_EMAIL, HOUR_IN_SECONDS );
			Limite::consumir( $chave_falhas_dia, self::FALHAS_EMAIL_DIA, DAY_IN_SECONDS );
			Limite::consumir( $chave_falhas_ip, self::FALHAS_IP, HOUR_IN_SECONDS );
		}
		return self::erro_codigo();
	}

	/**
	 * Token sem registro vivo (inventado, vencido, apagado, substituído): nunca acerta, então NÃO gasta nada do
	 * e-mail digitado (senão um visitante travaria a vítima). Só um orçamento próprio do IP.
	 */
	private static function sem_registro( string $chave_ip ): \WP_Error {
		Limite::consumir( $chave_ip, self::SEM_REGISTRO_IP, HOUR_IN_SECONDS );
		return self::erro_codigo();
	}

	/** Chave da trava de verificação de um token (público para o teste de corrida). */
	public static function chave_trava_verificacao( string $token ): string {
		return 'acesso_ver:' . substr( hash( 'sha256', $token ), 0, 32 );
	}

	/**
	 * Dentro da trava do token: lê o registro FRESCO, confere, gasta a tentativa ou o código.
	 *
	 * @return int ID do usuário (código certo), 0 (falha com registro vivo) ou SEM_REGISTRO.
	 */
	private static function conferir( string $email, string $codigo, string $token ): int {
		$nome = self::nome_do_registro( $token );
		$reg  = self::ler( $nome );
		if ( ! is_array( $reg ) || ! isset( $reg['u'], $reg['e'], $reg['c'], $reg['t'], $reg['ate'] ) ) {
			return self::SEM_REGISTRO;
		}
		if ( (int) $reg['ate'] <= time() || (int) $reg['t'] >= self::MAX_TENTATIVAS ) {
			self::apagar( $nome, (string) $reg['e'] );
			return self::SEM_REGISTRO;
		}
		// Só vale o registro que o e-mail ainda aponta (novo pedido apaga o anterior): um registro velho que
		// reapareça numa corrida morre aqui, sem ser aceito nem regravado.
		if ( self::ler( self::nome_do_ponteiro( (string) $reg['e'] ) ) !== $nome ) {
			delete_transient( $nome );
			return self::SEM_REGISTRO;
		}

		// As duas conferências sempre rodam (sem curto-circuito), em tempo constante.
		$email_ok  = self::iguais( (string) $reg['e'], self::resumo( 'email', $email ) );
		$codigo_ok = self::iguais( (string) $reg['c'], self::resumo( 'codigo', hash( 'sha256', $token ) . ':' . $codigo ) );
		$uid       = (int) $reg['u'];

		if ( $email_ok && $codigo_ok && $uid > 0 && self::pode_entrar( $uid ) ) {
			self::apagar( $nome, (string) $reg['e'] ); // uso único
			self::$provados[ $uid ] = true;
			return $uid;
		}

		$reg['t'] = (int) $reg['t'] + 1;
		if ( $reg['t'] >= self::MAX_TENTATIVAS ) {
			self::apagar( $nome, (string) $reg['e'] ); // esgotado: o código morre, mesmo que depois chegue o certo
		} else {
			self::gravar( $nome, $reg );
		}
		return 0;
	}

	/** Comparação em tempo constante (nunca == / ===: strings numéricas "0e…" seriam iguais com ==). */
	private static function iguais( string $guardado, string $enviado ): bool {
		return hash_equals( $guardado, $enviado );
	}

	private static function pode_entrar( int $id ): bool {
		return $id > 0 && false !== get_userdata( $id ) && ! Organizador::e_conta_da_equipe( $id ) && ! Organizador::bloqueado( $id );
	}

	// --- Entrar ------------------------------------------------------------

	/**
	 * Abre a sessão de quem acabou de ter o código verificado NESTA requisição (verificar() devolveu o ID).
	 * Sem essa prova, recusa: a função não é um atalho de login para o resto do código.
	 *
	 * @return true|\WP_Error
	 */
	public static function entrar( int $user_id ) {
		$provado = ! empty( self::$provados[ $user_id ] );
		unset( self::$provados[ $user_id ] ); // uma prova, uma entrada
		$usuario = $user_id > 0 ? get_userdata( $user_id ) : false;
		if ( ! $provado || ! $usuario || ! self::pode_entrar( $user_id ) ) {
			return new \WP_Error( 'agenda_acesso_recusado', __( 'Não foi possível entrar. Peça um novo código.', 'agenda-maisblog' ) );
		}

		self::encerrar_sessao_do_navegador(); // sem fixação: a sessão que o navegador trazia morre

		wp_set_current_user( $user_id, $usuario->user_login );
		// "Lembrar" só para quem é apenas organizador; a duração (90 dias) é da Task 8b (auth_cookie_expiration).
		wp_set_auth_cookie( $user_id, Organizador::e_so_organizador( $user_id ), is_ssl() );

		self::$entrando = $user_id;
		try {
			do_action( 'wp_login', $usuario->user_login, $usuario );
			do_action( 'agenda_maisblog_acesso_entrou', $user_id );
		} finally {
			self::$entrando = 0;
		}
		self::emitir_cookie( '', time() - HOUR_IN_SECONDS ); // o cookie do fluxo cumpriu o papel
		return true;
	}

	/** ID que está entrando por este fluxo agora (0 = nenhum / login por senha). */
	public static function entrando(): int {
		return self::$entrando;
	}

	/** Destrói no servidor a sessão de login que o navegador apresentou (de qualquer conta). */
	private static function encerrar_sessao_do_navegador(): void {
		$cookie = wp_parse_auth_cookie( '', 'logged_in' );
		if ( is_array( $cookie ) && ! empty( $cookie['username'] ) && ! empty( $cookie['token'] ) ) {
			$dono = get_user_by( 'login', (string) $cookie['username'] );
			if ( $dono ) {
				\WP_Session_Tokens::get_instance( (int) $dono->ID )->destroy( (string) $cookie['token'] );
			}
		}
	}

	// --- Formulários (CSRF) ------------------------------------------------

	public static function nonce_pedir(): string {
		return wp_create_nonce( 'agenda_acesso_pedir' );
	}

	/** Nonce do passo 2, preso ao token do cookie deste navegador ('' sem cookie). */
	public static function nonce_verificar(): string {
		$token = self::token_do_cookie();
		return '' === $token ? '' : wp_create_nonce( self::acao_verificar( $token ) );
	}

	private static function acao_verificar( string $token ): string {
		return 'agenda_acesso_ver_' . substr( hash( 'sha256', $token ), 0, 16 );
	}

	/**
	 * POST do formulário "pedir código". Recebe o $_POST cru (com barras do WP).
	 *
	 * @return true|\WP_Error
	 */
	public static function receber_pedido( array $post ) {
		$post = wp_unslash( $post );
		if ( ! self::nonce_ok( $post, 'agenda_acesso_pedir' ) ) {
			return self::erro_nonce();
		}
		return self::pedir_codigo( self::texto( $post, 'email' ), Limite::ip() );
	}

	/**
	 * POST do formulário "digitar código": nonce preso ao cookie, confere e entra. Recebe o $_POST cru.
	 *
	 * @return true|\WP_Error
	 */
	public static function receber_verificacao( array $post ) {
		$post  = wp_unslash( $post );
		$token = self::token_do_cookie();
		if ( '' === $token || ! self::nonce_ok( $post, self::acao_verificar( $token ) ) ) {
			return self::erro_nonce();
		}
		$id = self::verificar( self::texto( $post, 'email' ), self::texto( $post, 'codigo' ), Limite::ip() );
		return is_wp_error( $id ) ? $id : self::entrar( $id );
	}

	private static function nonce_ok( array $post, string $acao ): bool {
		$nonce = self::texto( $post, self::CAMPO_NONCE );
		return '' !== $nonce && false !== wp_verify_nonce( $nonce, $acao );
	}

	private static function texto( array $post, string $campo ): string {
		return isset( $post[ $campo ] ) && is_string( $post[ $campo ] ) ? $post[ $campo ] : '';
	}

	// --- Registros em transiente -------------------------------------------

	private static function nome_do_registro( string $token ): string {
		return 'agenda_ac_r_' . substr( hash( 'sha256', $token ), 0, 40 );
	}

	private static function nome_do_ponteiro( string $email_h ): string {
		return 'agenda_ac_p_' . substr( $email_h, 0, 32 );
	}

	/** Lê o transiente SEMPRE do banco (o cache de opções desta requisição pode estar velho). */
	private static function ler( string $nome ) {
		if ( ! wp_using_ext_object_cache() ) {
			wp_cache_delete( '_transient_' . $nome, 'options' );
			wp_cache_delete( '_transient_timeout_' . $nome, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
		}
		return get_transient( $nome );
	}

	private static function gravar( string $nome, array $registro ): void {
		set_transient( $nome, $registro, max( 1, (int) $registro['ate'] - time() ) );
	}

	/** Apaga o registro e o ponteiro do e-mail, se ainda apontar para ele. */
	private static function apagar( string $nome, string $email_h ): void {
		delete_transient( $nome );
		$ponteiro = self::nome_do_ponteiro( $email_h );
		if ( self::ler( $ponteiro ) === $nome ) {
			delete_transient( $ponteiro );
		}
	}

	// --- Utilidades --------------------------------------------------------

	/** HMAC com o segredo do site e um rótulo de finalidade (o mesmo dado em outra finalidade dá outro valor). */
	private static function resumo( string $finalidade, string $dado ): string {
		return hash_hmac( 'sha256', 'agenda_maisblog:acesso:' . $finalidade . ':' . $dado, wp_salt( 'auth' ) );
	}

	private static function normalizar_email( string $email ): string {
		$limpo = sanitize_email( strtolower( trim( $email ) ) );
		return ( '' !== $limpo && strlen( $limpo ) <= 100 && is_email( $limpo ) ) ? $limpo : '';
	}

	private static function ip_valido( string $ip ): string {
		return Limite::agrupar( $ip ); // IPv6 ⇒ /64, IPv4 mapeado ⇒ IPv4, inválido ⇒ 0.0.0.0
	}

	/** Token do cookie deste navegador, só no formato esperado ('' se ausente ou malformado). */
	private static function token_do_cookie(): string {
		$valor = isset( $_COOKIE[ self::COOKIE ] ) && is_string( $_COOKIE[ self::COOKIE ] ) ? wp_unslash( $_COOKIE[ self::COOKIE ] ) : '';
		return 1 === preg_match( '/^[0-9a-f]{48}$/', $valor ) ? $valor : '';
	}

	/** Emite (ou apaga, com valor '') o cookie do fluxo: HttpOnly, SameSite=Lax, Secure em HTTPS. */
	private static function emitir_cookie( string $valor, int $expira ): void {
		$opcoes = [
			'expires'  => $expira,
			'path'     => COOKIEPATH,
			'domain'   => COOKIE_DOMAIN ? (string) COOKIE_DOMAIN : '',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		];
		if ( '' === $valor ) {
			unset( $_COOKIE[ self::COOKIE ] );
		} else {
			$_COOKIE[ self::COOKIE ] = $valor;
		}
		do_action( 'agenda_maisblog_acesso_cookie', $valor, $opcoes ); // ponto de observação dos testes
		if ( ! headers_sent() ) {
			setcookie( self::COOKIE, $valor, $opcoes );
		}
	}

	private static function erro_limite(): \WP_Error {
		return new \WP_Error( 'agenda_acesso_limite', __( 'Não foi possível agora. Tente de novo mais tarde.', 'agenda-maisblog' ) );
	}

	private static function erro_codigo(): \WP_Error {
		return new \WP_Error( 'agenda_acesso_codigo', __( 'Código inválido ou vencido. Peça um novo código.', 'agenda-maisblog' ) );
	}

	private static function erro_nonce(): \WP_Error {
		return new \WP_Error( 'agenda_acesso_nonce', __( 'A página expirou. Recarregue e tente de novo.', 'agenda-maisblog' ) );
	}
}
