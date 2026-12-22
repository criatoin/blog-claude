<?php
namespace MaisBlog\Agenda\Admin;

use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Curadoria;
use MaisBlog\Agenda\Guarda;
use MaisBlog\Agenda\Ocorrencias;
use MaisBlog\Agenda\Patrocinio;
use MaisBlog\Agenda\Vista\Formato;

defined( 'ABSPATH' ) || exit;

/**
 * Tela "Revisar evento": mostra o evento pendente como vai aparecer no site, o que conferir e os botões de decisão.
 * Só saída: quem decide é Curadoria (os botões levam aos handlers de ListaPendentes, com nonce e versão).
 * Evento inexistente, de outro tipo ou restrito para quem não é o dono produzem EXATAMENTE a mesma resposta
 * ("Item não encontrado."), sem o ID nem o título. Tudo que vem do organizador sai escapado.
 */
final class RevisarVista {

	private const MAX_DATAS = 5;

	public static function render( int $id, int $user_id ): string {
		$erro = Curadoria::situacao( $id, $user_id );
		if ( $erro && in_array( $erro->get_error_code(), [ 'agenda_nao_encontrado', 'agenda_sem_permissao' ], true ) ) {
			return self::moldura( '<p>' . esc_html__( 'Item não encontrado.', 'agenda-maisblog' ) . '</p>' . self::voltar() );
		}
		if ( $erro ) { // já decidido (ou fora de pendente): o ator já passou por pode_ver
			return self::moldura( '<p class="agenda-revisar__decidido">' . esc_html( $erro->get_error_message() ) . '</p>' . self::voltar() );
		}
		$miolo = '<div class="agenda-revisar__previa">' . self::previa( $id ) . '</div>'
			. '<aside class="agenda-revisar__lateral">' . self::lateral( $id, $user_id ) . '</aside>';
		return self::moldura( '<div class="agenda-revisar__colunas">' . $miolo . '</div>' );
	}

	private static function moldura( string $miolo ): string {
		return '<div class="wrap agenda-revisar"><h1>' . esc_html__( 'Revisar evento', 'agenda-maisblog' ) . '</h1>' . $miolo . '</div>';
	}

	private static function voltar(): string {
		return '<p><a class="agenda-revisar__voltar" href="' . esc_url( Links::pendentes() ) . '">' . esc_html__( 'Voltar para a fila', 'agenda-maisblog' ) . '</a></p>';
	}

	/* ------------------------------------------------------------------ */
	/* Coluna principal: o evento como no site                             */
	/* ------------------------------------------------------------------ */

	private static function previa( int $id ): string {
		$ev   = get_post( $id );
		$meta = static fn( string $k ): string => trim( (string) get_post_meta( $id, $k, true ) );

		$html = self::capa( $id );
		$html .= '<h2 class="agenda-revisar__titulo">' . esc_html( (string) $ev->post_title ) . '</h2>';
		$html .= self::datas( $id );
		$html .= self::local( $id );
		$html .= self::ficha( $id, $meta );
		$html .= self::links( $meta );
		$descricao = trim( (string) $ev->post_content );
		$html     .= '<h3 class="agenda-revisar__subtitulo">' . esc_html__( 'Descrição', 'agenda-maisblog' ) . '</h3>';
		$html     .= '' !== $descricao
			? '<div class="agenda-revisar__descricao">' . wpautop( esc_html( $descricao ) ) . '</div>'
			: '<p class="agenda-revisar__vazio">' . esc_html__( 'Sem descrição.', 'agenda-maisblog' ) . '</p>';
		return $html . self::galeria( $id );
	}

	private static function capa( int $id ): string {
		$img = has_post_thumbnail( $id ) ? get_the_post_thumbnail( $id, 'large', [ 'alt' => '', 'loading' => 'lazy' ] ) : '';
		if ( '' === $img ) {
			return '<div class="agenda-revisar__capa agenda-revisar__capa--vazia">' . esc_html__( 'Sem imagem de capa', 'agenda-maisblog' ) . '</div>';
		}
		return '<div class="agenda-revisar__capa">' . $img . '</div>';
	}

	/** Bloco de data (próxima) e a lista das 5 primeiras datas, com "e mais N". */
	private static function datas( int $id ): string {
		$todas  = array_values( array_filter( Ocorrencias::do_evento( $id ), static fn( $o ) => ! (int) $o->cancelada ) );
		$futuras = array_values( array_filter( Ocorrencias::do_evento( $id, true ), static fn( $o ) => ! (int) $o->cancelada ) );
		$lista  = $futuras ?: $todas;
		if ( ! $lista ) {
			return '<p class="agenda-revisar__vazio">' . esc_html__( 'Sem datas cadastradas.', 'agenda-maisblog' ) . '</p>';
		}
		$primeira = $lista[0];
		$html     = '<div class="agenda-revisar__data">'
			. '<p class="agenda-revisar__bloco-data"><small>' . esc_html( Formato::mes_curto( $primeira->inicio ) ) . '</small><strong>' . esc_html( Formato::dia_do_mes( $primeira->inicio ) ) . '</strong></p>'
			. '<div><p class="agenda-revisar__horario">' . esc_html( Formato::dia_extenso( $primeira->inicio ) . ' · ' . Formato::horario( $primeira->inicio, (string) $primeira->fim ) ) . '</p>';
		if ( count( $lista ) > 1 ) {
			$html .= '<ul class="agenda-revisar__datas">';
			foreach ( array_slice( $lista, 0, self::MAX_DATAS ) as $o ) {
				$html .= '<li>' . esc_html( Formato::dia_curto( $o->inicio ) . ' · ' . Formato::horario( $o->inicio, (string) $o->fim ) ) . '</li>';
			}
			$resto = count( $lista ) - self::MAX_DATAS;
			if ( $resto > 0 ) {
				/* translators: %d: quantidade de datas que não cabem na lista */
				$html .= '<li class="agenda-revisar__mais">' . esc_html( sprintf( __( 'e mais %d', 'agenda-maisblog' ), $resto ) ) . '</li>';
			}
			$html .= '</ul>';
		}
		return $html . '</div></div>';
	}

	private static function local( int $id ): string {
		$local = get_post( (int) get_post_meta( $id, '_agenda_local_id', true ) );
		if ( ! $local || 'agenda_local' !== $local->post_type || in_array( $local->post_status, [ 'trash', 'auto-draft' ], true ) ) {
			return '<h3 class="agenda-revisar__subtitulo">' . esc_html__( 'Local', 'agenda-maisblog' ) . '</h3><p class="agenda-revisar__vazio">' . esc_html__( 'Sem local.', 'agenda-maisblog' ) . '</p>';
		}
		$cidades_local = get_the_terms( $local->ID, 'agenda_cidade' );
		$cidades_ev    = get_the_terms( $id, 'agenda_cidade' );
		$cidade        = is_array( $cidades_local ) && $cidades_local ? reset( $cidades_local )->name : ( is_array( $cidades_ev ) && $cidades_ev ? reset( $cidades_ev )->name : '' );
		$end           = Formato::endereco( $local->ID, $cidade );

		$html = '<h3 class="agenda-revisar__subtitulo">' . esc_html__( 'Local', 'agenda-maisblog' ) . '</h3>'
			. '<p class="agenda-revisar__local"><strong>' . esc_html( (string) $local->post_title ) . '</strong>';
		if ( 'publish' !== $local->post_status ) {
			$html .= ' <span class="agenda-revisar__selo agenda-revisar__selo--novo">' . esc_html__( 'Local novo — será aprovado junto', 'agenda-maisblog' ) . '</span>';
		}
		$html .= '</p>';
		if ( '' !== $end['linha'] ) {
			$html .= '<p class="agenda-revisar__endereco">' . esc_html( $end['linha'] ) . '</p>';
		}
		return $html;
	}

	/** Cidade, categoria, entrada e classificação. */
	private static function ficha( int $id, callable $meta ): string {
		$nome = static function ( string $tax ) use ( $id ): string {
			$t = get_the_terms( $id, $tax );
			return is_array( $t ) && $t ? (string) reset( $t )->name : '';
		};
		$entrada = '1' === $meta( '_agenda_gratuito' )
			? __( 'Gratuito', 'agenda-maisblog' )
			: ( '' !== $meta( '_agenda_preco' ) ? __( 'Pago', 'agenda-maisblog' ) . ' — ' . $meta( '_agenda_preco' ) : __( 'Pago', 'agenda-maisblog' ) );
		$class   = $meta( '_agenda_classificacao' );
		$linhas  = [
			__( 'Cidade', 'agenda-maisblog' )        => $nome( 'agenda_cidade' ),
			__( 'Categoria', 'agenda-maisblog' )     => $nome( 'agenda_categoria' ),
			__( 'Entrada', 'agenda-maisblog' )       => $entrada,
			__( 'Classificação', 'agenda-maisblog' ) => '' === $class ? '' : ( 'livre' === $class ? __( 'Livre', 'agenda-maisblog' ) : sprintf( /* translators: %s: idade */ __( '%s anos', 'agenda-maisblog' ), $class ) ),
		];
		$html = '<dl class="agenda-revisar__ficha">';
		foreach ( $linhas as $rotulo => $valor ) {
			if ( '' !== $valor ) {
				$html .= '<div><dt>' . esc_html( (string) $rotulo ) . '</dt><dd>' . esc_html( $valor ) . '</dd></div>';
			}
		}
		return $html . '</dl>';
	}

	/** Ingresso, site e Instagram: só http/https, em aba nova. */
	private static function links( callable $meta ): string {
		$itens = [
			__( 'Ingresso', 'agenda-maisblog' )  => $meta( '_agenda_link_ingresso' ),
			__( 'Site', 'agenda-maisblog' )      => $meta( '_agenda_site' ),
			__( 'Instagram', 'agenda-maisblog' ) => $meta( '_agenda_instagram' ),
		];
		$html = '';
		foreach ( $itens as $rotulo => $bruto ) {
			if ( '' === trim( $bruto ) ) {
				continue;
			}
			$url = Formato::url_externa( $bruto );
			if ( '' === $url ) {
				$html .= '<li><strong>' . esc_html( (string) $rotulo ) . ':</strong> <span class="agenda-revisar__invalido">' . esc_html__( 'link inválido (não será exibido)', 'agenda-maisblog' ) . '</span></li>';
				continue;
			}
			$html .= '<li><strong>' . esc_html( (string) $rotulo ) . ':</strong> <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $url ) . '</a></li>';
		}
		return '' === $html ? '' : '<h3 class="agenda-revisar__subtitulo">' . esc_html__( 'Links', 'agenda-maisblog' ) . '</h3><ul class="agenda-revisar__links">' . $html . '</ul>';
	}

	private static function galeria( int $id ): string {
		$galeria = get_post_meta( $id, '_agenda_galeria', true );
		$ids     = is_array( $galeria ) ? array_slice( array_filter( array_map( 'intval', $galeria ) ), 0, 4 ) : [];
		$fotos   = '';
		foreach ( $ids as $anexo ) {
			$fotos .= '<li>' . wp_get_attachment_image( $anexo, 'medium', false, [ 'loading' => 'lazy', 'alt' => '' ] ) . '</li>';
		}
		return '' === $fotos ? '' : '<h3 class="agenda-revisar__subtitulo">' . esc_html__( 'Galeria', 'agenda-maisblog' ) . '</h3><ul class="agenda-revisar__galeria">' . $fotos . '</ul>';
	}

	/* ------------------------------------------------------------------ */
	/* Coluna lateral: quem enviou, o que conferir, botões                 */
	/* ------------------------------------------------------------------ */

	private static function lateral( int $id, int $user_id ): string {
		$html = self::enviado_por( $id );
		if ( Patrocinio::restrito( $id ) ) {
			$html .= '<div class="agenda-revisar__alerta" role="note"><strong>' . esc_html__( 'Evento pago / pediu patrocínio:', 'agenda-maisblog' ) . '</strong> '
				. esc_html__( 'envie os dados para pagamento por e-mail e só aprove depois de recebido.', 'agenda-maisblog' ) . '</div>';
		}
		$html .= '<div class="agenda-revisar__caixa"><h3>' . esc_html__( 'O que conferir', 'agenda-maisblog' ) . '</h3><ul class="agenda-revisar__conferir">';
		foreach ( [
			__( 'A data e o horário fazem sentido.', 'agenda-maisblog' ),
			__( 'O local existe e é na região.', 'agenda-maisblog' ),
			__( 'A imagem não tem conteúdo impróprio.', 'agenda-maisblog' ),
			__( 'A descrição não é propaganda enganosa nem tem dados pessoais de terceiros.', 'agenda-maisblog' ),
			__( 'Os links abrem o site certo.', 'agenda-maisblog' ),
		] as $item ) {
			$html .= '<li>' . esc_html( $item ) . '</li>';
		}
		$html .= '</ul></div>';

		$html .= '<div class="agenda-revisar__botoes">'
			. '<a class="agenda-revisar__botao agenda-revisar__botao--aprovar" data-agenda-confirmar="' . esc_attr__( 'Publicar este evento na agenda?', 'agenda-maisblog' ) . '" href="' . esc_url( ListaPendentes::url_aprovar( $id ) ) . '">' . esc_html__( 'Aprovar e publicar', 'agenda-maisblog' ) . '</a>';
		if ( Patrocinio::e_dono( $user_id ) && get_post_meta( $id, '_agenda_pediu_patrocinio', true ) ) {
			$html .= '<a class="agenda-revisar__botao agenda-revisar__botao--liberar" data-agenda-confirmar="' . esc_attr__( 'Publicar este evento na agenda sem cobrar o patrocínio?', 'agenda-maisblog' ) . '" href="' . esc_url( ListaPendentes::url_aprovar( $id, true ) ) . '">' . esc_html__( 'Aprovar e liberar', 'agenda-maisblog' ) . '</a>';
		}
		$html .= '<a class="agenda-revisar__botao agenda-revisar__botao--recusar" href="' . esc_url( ListaPendentes::url_rejeitar( $id ) ) . '">' . esc_html__( 'Recusar (com motivo)', 'agenda-maisblog' ) . '</a>'
			. '<a class="agenda-revisar__editar" href="' . esc_url( Links::editar_no_painel( $id ) ) . '">' . esc_html__( 'Editar dados antes de aprovar', 'agenda-maisblog' ) . '</a>'
			. '<a class="agenda-revisar__voltar" href="' . esc_url( Links::pendentes() ) . '">' . esc_html__( 'Voltar para a fila', 'agenda-maisblog' ) . '</a>'
			. '</div>';
		return $html;
	}

	/** Mesma regra do metabox do evento: dados do organizador só para curador, em evento da comunidade. */
	private static function enviado_por( int $id ): string {
		if ( ! current_user_can( 'agenda_curar' ) ) {
			return '';
		}
		$quando = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', (string) get_post_meta( $id, '_agenda_enviado_em', true ), wp_timezone() );
		$linhas = [];
		if ( 'organizador' === Guarda::origem( $id ) ) {
			$autor = get_userdata( (int) get_post_field( 'post_author', $id ) );
			if ( $autor ) {
				$nome = trim( $autor->first_name . ' ' . $autor->last_name ) ?: (string) $autor->display_name;
				$linhas[ __( 'Nome', 'agenda-maisblog' ) ]     = esc_html( $nome );
				$linhas[ __( 'E-mail', 'agenda-maisblog' ) ]   = '<a href="' . esc_url( 'mailto:' . $autor->user_email ) . '">' . esc_html( (string) $autor->user_email ) . '</a>';
				$linhas[ __( 'WhatsApp', 'agenda-maisblog' ) ] = esc_html( (string) get_user_meta( $autor->ID, 'agenda_whatsapp', true ) );
				$slug_cidade                                  = (string) get_user_meta( $autor->ID, 'agenda_cidade', true );
				$termo_cidade                                 = '' !== $slug_cidade ? get_term_by( 'slug', $slug_cidade, 'agenda_cidade' ) : false;
				$linhas[ __( 'Cidade', 'agenda-maisblog' ) ]   = esc_html( $termo_cidade ? (string) $termo_cidade->name : $slug_cidade );
			}
		} else {
			$linhas[ __( 'Origem', 'agenda-maisblog' ) ] = esc_html__( 'Cadastrado pela equipe', 'agenda-maisblog' );
		}
		if ( $quando ) {
			$linhas[ __( 'Enviado em', 'agenda-maisblog' ) ] = esc_html( $quando->format( 'd/m/Y H:i' ) );
		}
		$html = '<div class="agenda-revisar__caixa"><h3>' . esc_html__( 'Enviado por', 'agenda-maisblog' ) . '</h3><dl class="agenda-revisar__enviado">';
		foreach ( $linhas as $rotulo => $valor_html ) {
			if ( '' !== trim( wp_strip_all_tags( $valor_html ) ) ) {
				$html .= '<div><dt>' . esc_html( (string) $rotulo ) . '</dt><dd>' . $valor_html . '</dd></div>';
			}
		}
		return $html . '</dl></div>';
	}
}
