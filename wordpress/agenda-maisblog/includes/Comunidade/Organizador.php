<?php
namespace MaisBlog\Agenda\Comunidade;

use MaisBlog\Agenda\Log;
use MaisBlog\Agenda\Patrocinio;
use MaisBlog\Agenda\Tipos;

defined( 'ABSPATH' ) || exit;

/**
 * Papel e perfil do organizador da comunidade. Conta de baixo privilégio: nunca chega ao painel
 * e nunca é dada a quem já é da equipe. Dados pessoais só em user meta (exportador/apagador do WP).
 */
final class Organizador {

	public const PAPEL = 'agenda_organizador';

	public const VOCE_E = [
		'produtor'      => 'Produtor(a) de eventos',
		'casa_espaco'   => 'Casa ou espaço cultural',
		'artista'       => 'Artista ou grupo',
		'escola'        => 'Escola ou instituição de ensino',
		'poder_publico' => 'Poder público',
		'outro'         => 'Outro',
	];

	public static function iniciar(): void {
		add_action( 'admin_init', [ self::class, 'bloquear_painel' ] );
		add_filter( 'show_admin_bar', [ self::class, 'sem_barra' ], 99 );
		add_filter( 'map_meta_cap', [ self::class, 'travar_propria_conta' ], 99, 4 );
		add_filter( 'wp_is_application_passwords_available_for_user', [ self::class, 'sem_senhas_de_aplicativo' ], 10, 2 );
	}

	// --- Quem é quem -------------------------------------------------------

	/**
	 * Conta da equipe (edita posts, cura a agenda, administra ou é o dono): nunca vira organizador
	 * nem entra pelo caminho dos organizadores. Aceita ID ou e-mail; desconhecido ⇒ false.
	 *
	 * @param int|string $usuario_ou_email ID do usuário ou e-mail.
	 */
	public static function e_conta_da_equipe( int|string $usuario_ou_email ): bool {
		if ( is_int( $usuario_ou_email ) ) {
			$usuario = $usuario_ou_email > 0 ? get_userdata( $usuario_ou_email ) : false;
		} else {
			// Normaliza aqui dentro (get_user_by e criar_novo também tiram espaços): falha FECHADO, isto é,
			// qualquer forma da string que ache uma conta da equipe conta como equipe, mesmo se não for um e-mail válido.
			$bruto   = strtolower( trim( (string) $usuario_ou_email ) );
			$usuario = '' !== $bruto ? get_user_by( 'email', $bruto ) : false;
			if ( ! $usuario ) {
				$limpo   = sanitize_email( $bruto );
				$usuario = '' !== $limpo ? get_user_by( 'email', $limpo ) : false;
			}
		}
		if ( ! $usuario ) {
			return false;
		}
		return user_can( $usuario, 'edit_posts' ) || user_can( $usuario, 'agenda_curar' ) || user_can( $usuario, 'manage_options' ) || Patrocinio::e_dono( (int) $usuario->ID );
	}

	/**
	 * Conta que não usa senha: organizador (só ele) ou organizador bloqueado. Equipe nunca entra aqui, mesmo
	 * com o papel de organizador ou uma marca de bloqueio residual. Regra única da política de senha/reset/app.
	 */
	public static function sem_senha( int $id ): bool {
		return self::e_so_organizador( $id ) || ( self::bloqueado( $id ) && ! self::e_conta_da_equipe( $id ) );
	}

	public static function e_so_organizador( int $id ): bool {
		$usuario = $id > 0 ? get_userdata( $id ) : false;
		return $usuario && in_array( self::PAPEL, (array) $usuario->roles, true ) && ! self::e_conta_da_equipe( $id );
	}

	/**
	 * Cria a conta de um e-mail que ainda não tem nenhuma. Login e slug aleatórios (nada derivado do e-mail,
	 * que apareceria em URLs de autor); a conta fica marcada para a limpeza de contas nunca usadas.
	 *
	 * @return int|\WP_Error ID do usuário.
	 */
	public static function criar_novo( string $email ) {
		$email = sanitize_email( $email );
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'agenda_email_invalido', __( 'E-mail inválido.', 'agenda-maisblog' ) );
		}
		if ( email_exists( $email ) ) {
			return new \WP_Error( 'agenda_conta_existe', __( 'Já existe uma conta com este e-mail.', 'agenda-maisblog' ) );
		}
		$sufixo = substr( bin2hex( random_bytes( 6 ) ), 0, 12 );
		$id     = wp_insert_user(
			[
				'user_login'    => 'org_' . $sufixo,
				'user_nicename' => 'org-' . $sufixo,
				'user_email'    => $email,
				'user_pass'     => wp_generate_password( 32 ),
				'role'          => self::PAPEL,
			]
		);
		if ( is_wp_error( $id ) ) {
			return 'existing_user_email' === $id->get_error_code()
				? new \WP_Error( 'agenda_conta_existe', __( 'Já existe uma conta com este e-mail.', 'agenda-maisblog' ) )
				: $id;
		}
		update_user_meta( $id, 'agenda_pre_criado', 1 );
		return (int) $id;
	}

	/** Dá o papel de organizador mantendo os demais (assinante etc.). A equipe nunca recebe. */
	public static function tornar_organizador( int $id ): bool {
		$usuario = $id > 0 ? get_userdata( $id ) : false;
		if ( ! $usuario || self::e_conta_da_equipe( $id ) ) {
			return false;
		}
		if ( ! in_array( self::PAPEL, (array) $usuario->roles, true ) ) {
			$usuario->add_role( self::PAPEL );
		}
		return true;
	}

	// --- Perfil ------------------------------------------------------------

	/** Perfil preenchido e válido? A equipe conta como completa (nunca é barrada por perfil). */
	public static function perfil_completo( int $id ): bool {
		$usuario = $id > 0 ? get_userdata( $id ) : false;
		if ( ! $usuario ) {
			return false;
		}
		if ( self::e_conta_da_equipe( $id ) ) {
			return true;
		}
		$nome = trim( (string) get_user_meta( $id, 'first_name', true ) );
		return '' !== $nome
			&& self::whatsapp_valido( (string) get_user_meta( $id, 'agenda_whatsapp', true ) )
			&& self::cidade_valida( (string) get_user_meta( $id, 'agenda_cidade', true ) )
			&& isset( self::VOCE_E[ (string) get_user_meta( $id, 'agenda_voce_e', true ) ] )
			&& '' !== (string) get_user_meta( $id, 'agenda_privacidade_em', true );
	}

	/**
	 * Valida e grava o perfil. Recebe dados JÁ com wp_unslash. Chaves: nome, whatsapp, cidade, voce_e,
	 * aceite_privacidade (obrigatório na primeira vez), novidades (opt-in, só vale quando enviado).
	 * Nada é gravado se algum campo for inválido.
	 *
	 * @param array $dados Dados do formulário.
	 * @return true|\WP_Error 'agenda_perfil_invalido' com a lista de campos em data['campos'].
	 */
	public static function salvar_perfil( int $id, array $dados ) {
		if ( $id <= 0 || ! get_userdata( $id ) ) {
			return new \WP_Error( 'agenda_nao_encontrado', __( 'Item não encontrado.', 'agenda-maisblog' ) );
		}
		$texto = static fn( string $k ): string => isset( $dados[ $k ] ) && is_scalar( $dados[ $k ] ) ? trim( sanitize_text_field( (string) $dados[ $k ] ) ) : '';

		$nome      = $texto( 'nome' );
		$whatsapp  = preg_replace( '/\D+/', '', $texto( 'whatsapp' ) );
		$cidade    = $texto( 'cidade' );
		$voce_e    = $texto( 'voce_e' );
		$ja_aceitou = '' !== (string) get_user_meta( $id, 'agenda_privacidade_em', true );
		$aceitou   = ! empty( $dados['aceite_privacidade'] ) && is_scalar( $dados['aceite_privacidade'] );

		$erros = [];
		if ( '' === $nome || mb_strlen( $nome ) > 80 ) {
			$erros['nome'] = __( 'Informe seu nome (até 80 caracteres).', 'agenda-maisblog' );
		}
		if ( ! self::whatsapp_valido( $whatsapp ) ) {
			$erros['whatsapp'] = __( 'Informe um WhatsApp com DDD (10 a 13 dígitos).', 'agenda-maisblog' );
		}
		if ( ! self::cidade_valida( $cidade ) ) {
			$erros['cidade'] = __( 'Escolha uma cidade.', 'agenda-maisblog' );
		}
		if ( ! isset( self::VOCE_E[ $voce_e ] ) ) {
			$erros['voce_e'] = __( 'Diga quem você é.', 'agenda-maisblog' );
		}
		if ( ! $aceitou && ! $ja_aceitou ) {
			$erros['aceite_privacidade'] = __( 'É preciso aceitar o aviso de privacidade.', 'agenda-maisblog' );
		}
		if ( $erros ) {
			return new \WP_Error( 'agenda_perfil_invalido', __( 'Revise os campos do perfil.', 'agenda-maisblog' ), [ 'campos' => $erros ] );
		}

		// As funções de meta/usuário esperam dados "com barras" (fazem wp_unslash): sem isto, "\" some do nome.
		$atualizacao = wp_update_user( [ 'ID' => $id, 'display_name' => wp_slash( $nome ) ] );
		if ( is_wp_error( $atualizacao ) ) {
			return $atualizacao;
		}
		update_user_meta( $id, 'first_name', wp_slash( $nome ) );
		update_user_meta( $id, 'agenda_whatsapp', $whatsapp );
		update_user_meta( $id, 'agenda_cidade', $cidade );
		update_user_meta( $id, 'agenda_voce_e', $voce_e );
		if ( ! $ja_aceitou ) {
			update_user_meta( $id, 'agenda_privacidade_em', current_time( 'mysql', true ) );
		}
		// Opt-in de novidades: opcional, desmarcado por padrão; a data só existe enquanto estiver marcado.
		if ( ! empty( $dados['novidades'] ) && is_scalar( $dados['novidades'] ) ) {
			if ( '1' !== (string) get_user_meta( $id, 'agenda_optin', true ) || '' === (string) get_user_meta( $id, 'agenda_optin_em', true ) ) {
				update_user_meta( $id, 'agenda_optin_em', current_time( 'mysql', true ) );
			}
			update_user_meta( $id, 'agenda_optin', 1 );
		} else {
			update_user_meta( $id, 'agenda_optin', 0 );
			delete_user_meta( $id, 'agenda_optin_em' );
		}
		return true;
	}

	private static function whatsapp_valido( string $digitos ): bool {
		return (bool) preg_match( '/^\d{10,13}$/', $digitos );
	}

	private static function cidade_valida( string $slug ): bool {
		return 'outra' === $slug || isset( Tipos::CIDADES[ $slug ] );
	}

	// --- Bloqueio ----------------------------------------------------------

	public static function bloqueado( int $id ): bool {
		return $id > 0 && '1' === (string) get_user_meta( $id, 'agenda_bloqueado', true );
	}

	/**
	 * Bloqueia/desbloqueia um organizador (só "só organizador"; equipe e desconhecido ⇒ a mesma resposta).
	 * Quem age precisa poder curar a agenda. Registra só IDs no log.
	 *
	 * @return true|\WP_Error
	 */
	public static function bloquear( int $alvo, int $ator, bool $sim ) {
		if ( $ator <= 0 || ! user_can( $ator, 'agenda_curar' ) ) {
			return new \WP_Error( 'agenda_sem_permissao', __( 'Sem permissão.', 'agenda-maisblog' ) );
		}
		if ( ! self::e_so_organizador( $alvo ) ) {
			return new \WP_Error( 'agenda_nao_encontrado', __( 'Item não encontrado.', 'agenda-maisblog' ) );
		}
		if ( self::bloqueado( $alvo ) === $sim ) {
			return true; // nada mudou: sem log duplicado
		}
		if ( $sim ) {
			update_user_meta( $alvo, 'agenda_bloqueado', 1 );
			\WP_Session_Tokens::get_instance( $alvo )->destroy_all(); // o bloqueio vale já: nenhuma sessão aberta sobrevive
		} else {
			delete_user_meta( $alvo, 'agenda_bloqueado' );
		}
		Log::registrar( $ator, $sim ? 'organizador_bloqueado' : 'organizador_desbloqueado', 'usuario', $alvo );
		return true;
	}

	// --- Organizador nunca vê o painel -------------------------------------

	/** `admin_init`: organizador puro que abre qualquer tela do painel volta para "Meus eventos". Ajax segue. */
	public static function bloquear_painel(): void {
		if ( wp_doing_ajax() ) {
			return;
		}
		$id = get_current_user_id();
		if ( $id > 0 && self::e_so_organizador( $id ) ) {
			$args = [ 'painel' => '1' ];
			$ir   = self::caminho_do_painel();
			if ( '' !== $ir ) {
				$args['ir'] = $ir;
			}
			wp_safe_redirect( Links::meus_eventos( $args ) );
			exit;
		}
	}

	/** Caminho relativo (/wp-admin/...) que o organizador tentou abrir, ou '' se não for validável. */
	private static function caminho_do_painel(): string {
		$uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		if ( '' === $uri || '/' !== $uri[0] || str_starts_with( $uri, '//' ) ) {
			return '';
		}
		$valido = wp_validate_redirect( home_url( $uri ), admin_url() );
		if ( '' === $valido ) {
			return '';
		}
		$p = wp_parse_url( $valido );
		if ( ! is_array( $p ) || empty( $p['path'] ) || ! str_starts_with( $p['path'], '/wp-admin/' ) ) {
			return '';
		}
		return $p['path'] . ( isset( $p['query'] ) ? '?' . $p['query'] : '' );
	}

	/**
	 * Organizador não edita, apaga nem altera papéis da PRÓPRIA conta (REST /users/me, profile.php):
	 * trocar e-mail/senha por aí furaria a regra de que o acesso é só pelo código por e-mail e permitiria
	 * assumir eventos ligados a outro e-mail. O perfil do plugin grava por PHP (salvar_perfil), sem caps.
	 *
	 * @param string[] $caps    Caps primitivas.
	 * @param string   $cap     Cap pedida.
	 * @param int      $user_id Usuário que pede.
	 * @param array    $args    Argumentos (o primeiro é o ID do alvo).
	 */
	public static function travar_propria_conta( $caps, $cap, $user_id, $args ) {
		if ( in_array( $cap, [ 'edit_user', 'delete_user', 'promote_user', 'remove_user' ], true )
			&& isset( $args[0] ) && is_numeric( $args[0] ) && (int) $args[0] === (int) $user_id
			&& self::e_so_organizador( (int) $user_id ) ) {
			return [ 'do_not_allow' ];
		}
		return $caps;
	}

	public static function sem_senhas_de_aplicativo( $disponivel, $usuario ) {
		return ( $usuario instanceof \WP_User && self::sem_senha( (int) $usuario->ID ) ) ? false : $disponivel;
	}

	public static function sem_barra( $mostrar ) {
		$id = get_current_user_id();
		return ( $id > 0 && self::e_so_organizador( $id ) ) ? false : $mostrar;
	}
}
