<?php
namespace MaisBlog\Agenda;

use MaisBlog\Agenda\Comunidade\Contato;
use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Vista\Formato;

defined( 'ABSPATH' ) || exit;

/**
 * E-mails da agenda: layout único, um botão, um wp_mail por destinatário (ninguém vê o endereço dos
 * outros). O botão só ABRE uma tela (nunca aprova nada por link). Nada daqui vai para o agenda_log.
 */
final class Emails {

	/**
	 * Envia um e-mail HTML.
	 *
	 * @param array $conteudo titulo, paragrafos (string[]), linhas (rótulo => valor), imagem (URL), botao {texto, url}, codigo (só dígitos), previa (texto curto).
	 */
	public static function enviar( string $para, string $assunto, array $conteudo ): bool {
		$para = trim( $para );
		// Um endereço só e sem caracteres de controle: nada de cabeçalho extra nem lista de destinatários.
		if ( '' === $para || preg_match( '/[\x00-\x1F\x7F,;<>\s]/', $para ) || ! is_email( $para ) ) {
			return false;
		}
		$assunto = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', wp_strip_all_tags( $assunto ) ) );
		$assunto = mb_substr( $assunto, 0, 200 );

		$vars = [
			'titulo'     => (string) ( $conteudo['titulo'] ?? '' ),
			'paragrafos' => array_values( array_map( 'strval', (array) ( $conteudo['paragrafos'] ?? [] ) ) ),
			'linhas'     => (array) ( $conteudo['linhas'] ?? [] ),
			'imagem'     => (string) ( $conteudo['imagem'] ?? '' ),
			'botao'      => self::botao( $conteudo['botao'] ?? null ),
			'codigo'     => substr( (string) preg_replace( '/\D/', '', (string) ( $conteudo['codigo'] ?? '' ) ), 0, 8 ),
			'previa'     => trim( wp_strip_all_tags( (string) ( $conteudo['previa'] ?? '' ) ) ),
			'site'       => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
		];
		$html = self::renderizar( $vars );
		// O Content-Type vai só neste envio (cabeçalho), nunca por filtro global.
		return (bool) wp_mail( $para, $assunto, $html, [ 'Content-Type: text/html; charset=UTF-8' ] );
	}

	/** Botão só com texto E url preenchidos; senão nenhum (evita chave indefinida no layout). */
	private static function botao( $botao ): ?array {
		if ( ! is_array( $botao ) || ! isset( $botao['texto'], $botao['url'] ) || '' === trim( (string) $botao['texto'] ) || '' === trim( (string) $botao['url'] ) ) {
			return null;
		}
		return [ 'texto' => (string) $botao['texto'], 'url' => (string) $botao['url'] ];
	}

	private static function renderizar( array $vars ): string {
		ob_start();
		( static function ( string $arquivo, array $vars ): void {
			extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			include $arquivo;
		} )( AGENDA_MAISBLOG_DIR . 'templates/emails/layout.php', $vars );
		return (string) ob_get_clean();
	}

	// --- Destinatários -----------------------------------------------------

	/**
	 * E-mails (únicos, minúsculos) de quem cura a agenda. $so_donos: só quem tem agenda_patrocinio
	 * concedida AO USUÁRIO (Patrocinio::e_dono; cap de papel nunca conta).
	 *
	 * @return string[]
	 */
	public static function curadores( bool $so_donos = false ): array {
		$usuarios = get_users( [ 'capability' => $so_donos ? 'agenda_patrocinio' : 'agenda_curar', 'fields' => [ 'ID', 'user_email' ] ] );
		$emails   = [];
		foreach ( $usuarios as $u ) {
			if ( $so_donos ? ! Patrocinio::e_dono( (int) $u->ID ) : ! user_can( (int) $u->ID, 'agenda_curar' ) ) {
				continue;
			}
			$email = strtolower( trim( (string) $u->user_email ) );
			if ( '' !== $email && is_email( $email ) ) {
				$emails[ $email ] = $email;
			}
		}
		return array_values( $emails );
	}

	/**
	 * Quem é avisado sobre o evento: evento restrito (patrocínio ou B3) ⇒ só o dono. O filtro
	 * agenda_maisblog_destinatarios_curadoria ajusta a lista, mas num restrito o resultado é
	 * sempre cruzado de novo com os donos (o filtro não consegue abrir o evento a ninguém).
	 *
	 * @return string[]
	 */
	public static function destinatarios_curadoria( int $evento_id ): array {
		$restrito = Patrocinio::restrito( $evento_id );
		$lista    = (array) apply_filters( 'agenda_maisblog_destinatarios_curadoria', self::curadores( $restrito ), $evento_id );
		$lista    = array_values( array_unique( array_filter( array_map( static fn( $e ) => strtolower( trim( (string) $e ) ), $lista ) ) ) );
		return $restrito ? array_values( array_intersect( $lista, self::curadores( true ) ) ) : $lista;
	}

	// --- Mensagens ---------------------------------------------------------

	/** Botão dos e-mails dos curadores: evento pendente abre a tela de revisão; os demais, o editor. */
	private static function url_revisao( int $id ): string {
		return 'pending' === get_post_status( $id ) ? Links::revisar( $id ) : Links::editar_no_painel( $id );
	}

	/** Título lido direto do post: o filtro the_title esconde o de restrito para quem não é dono. */
	private static function titulo( int $id ): string {
		return (string) get_post_field( 'post_title', $id );
	}

	/** E-mail do organizador (autor do evento) ou ''. */
	private static function email_do_autor( int $id ): string {
		$autor = get_userdata( (int) get_post_field( 'post_author', $id ) );
		return $autor ? (string) $autor->user_email : '';
	}

	/** "domingo, 20 de dezembro às 20:00" da primeira data, ou ''. */
	private static function primeira_data( int $id ): string {
		$o = Ocorrencias::do_evento( $id );
		if ( ! $o ) {
			return '';
		}
		$dia = Formato::dia_extenso( $o[0]->inicio );
		return Formato::sem_horario( $o[0]->inicio, (string) $o[0]->fim ) ? $dia . ' (horário a confirmar)' : $dia . ' às ' . Formato::hora( $o[0]->inicio );
	}

	private static function cidade( int $id ): string {
		$nomes = wp_get_object_terms( $id, 'agenda_cidade', [ 'fields' => 'names' ] );
		return is_array( $nomes ) && $nomes ? (string) $nomes[0] : '';
	}

	/** O organizador recebeu o envio. */
	public static function evento_recebido( int $id ): bool {
		$titulo     = self::titulo( $id );
		$paragrafos = [ 'Seu evento "' . $titulo . '" está na fila de revisão. Avisaremos por e-mail assim que houver uma decisão.' ];
		if ( '1' !== (string) get_post_meta( $id, '_agenda_gratuito', true ) ) {
			$paragrafos[] = 'Como o evento é pago, vamos te enviar por e-mail os dados para pagamento (o valor de um ingresso inteira). Ele entra na agenda assim que o pagamento for confirmado.';
		}
		$paragrafos[] = Contato::linha();
		return self::enviar(
			self::email_do_autor( $id ),
			'Recebemos o seu evento',
			[
				'titulo'     => 'Recebemos o seu evento',
				'paragrafos' => $paragrafos,
				'botao'      => [ 'texto' => 'Enviar outro evento', 'url' => Links::enviar() ],
			]
		);
	}

	/** Avisa os curadores (só o dono, se restrito) de um evento novo. @return int E-mails enviados. */
	public static function novo_evento_curadores( int $id ): int {
		$titulo = self::titulo( $id );
		$autor  = get_userdata( (int) get_post_field( 'post_author', $id ) );
		$capa   = get_the_post_thumbnail_url( $id, 'medium' );
		$linhas = array_filter(
			[
				'Evento'      => $titulo,
				'Data'        => self::primeira_data( $id ),
				'Cidade'      => self::cidade( $id ),
				'Enviado por' => $autor ? ( trim( $autor->first_name . ' ' . $autor->last_name ) ?: (string) $autor->display_name ) : '',
			],
			static fn( $v ) => '' !== $v
		);
		return self::para_curadores(
			$id,
			'Novo evento para revisar: ' . $titulo,
			[
				'titulo' => 'Novo evento para revisar',
				'linhas' => $linhas,
				'imagem' => $capa ? (string) $capa : '',
				'botao'  => [ 'texto' => 'Revisar evento', 'url' => self::url_revisao( $id ) ],
			]
		);
	}

	public static function aprovado( int $id ): bool {
		return self::enviar(
			self::email_do_autor( $id ),
			'Seu evento foi publicado',
			[
				'titulo'     => 'Seu evento foi publicado',
				'paragrafos' => [ 'O evento "' . self::titulo( $id ) . '" já está na agenda.', Contato::linha() ],
				'botao'      => [ 'texto' => 'Ver o evento', 'url' => (string) get_permalink( $id ) ],
			]
		);
	}

	public static function rejeitado( int $id, string $motivo ): bool {
		return self::enviar(
			self::email_do_autor( $id ),
			'Seu evento precisa de ajustes',
			[
				'titulo'     => 'Seu evento precisa de ajustes',
				'paragrafos' => [ 'Não foi possível publicar "' . self::titulo( $id ) . '" por enquanto.', 'Motivo: ' . $motivo ],
				'botao'      => [ 'texto' => 'Corrigir e reenviar', 'url' => Links::enviar( $id ) ],
			]
		);
	}

	/** Pedido de alteração de um evento no ar. @return int E-mails enviados. */
	public static function pedido_alteracao( int $id, string $texto ): int {
		$titulo = self::titulo( $id );
		return self::para_curadores(
			$id,
			'Pedido de alteração: ' . $titulo,
			[
				'titulo'     => 'Pedido de alteração',
				'paragrafos' => [ 'O organizador pediu uma alteração em "' . $titulo . '":', $texto ],
				'botao'      => [ 'texto' => 'Revisar evento', 'url' => self::url_revisao( $id ) ],
			]
		);
	}

	/**
	 * Lembrete consolidado de pendentes.
	 *
	 * Só entram os eventos que o destinatário pode ver (restrito só para o dono; destinatário que não é
	 * usuário recebe apenas os não restritos). Sem nenhum item visível, nada é enviado.
	 *
	 * @param int[] $itens IDs dos eventos pendentes (o título vem do post).
	 */
	public static function lembrete( string $para, array $itens ): bool {
		$usuario = get_user_by( 'email', strtolower( trim( $para ) ) );
		$linhas  = [];
		foreach ( $itens as $id ) {
			$id = (int) $id;
			if ( 'agenda_evento' !== get_post_type( $id ) || ( $usuario ? ! Patrocinio::pode_ver( (int) $usuario->ID, $id ) : Patrocinio::restrito( $id ) ) ) {
				continue;
			}
			$linhas[ (string) ( count( $linhas ) + 1 ) ] = self::titulo( $id );
		}
		if ( ! $linhas ) {
			return false;
		}
		return self::enviar(
			$para,
			'Eventos aguardando revisão',
			[
				'titulo'     => 'Eventos aguardando revisão',
				'paragrafos' => [ 'Estes eventos esperam há mais de 2 dias:' ],
				'linhas'     => $linhas,
				'botao'      => [ 'texto' => 'Abrir a fila', 'url' => Links::pendentes() ],
			]
		);
	}

	/** Um wp_mail por destinatário da curadoria do evento. @return int Quantos saíram. */
	private static function para_curadores( int $id, string $assunto, array $conteudo ): int {
		$enviados = 0;
		foreach ( self::destinatarios_curadoria( $id ) as $email ) {
			if ( self::enviar( $email, $assunto, $conteudo ) ) {
				++$enviados;
			}
		}
		return $enviados;
	}
}
