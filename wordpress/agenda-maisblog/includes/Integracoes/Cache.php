<?php
namespace MaisBlog\Agenda\Integracoes;

use MaisBlog\Agenda\Cron;
use MaisBlog\Agenda\Publico;

defined( 'ABSPATH' ) || exit;

/**
 * Integração com o LiteSpeed Cache (o cache do site na Hostinger). O LiteSpeed expõe a API por ações
 * `litespeed_*`; sem o plugin ninguém as escuta e nada aqui faz nada.
 *
 * - Páginas pessoais (entrar/enviar/meus-eventos), o .ics e os 404 da agenda: nunca em cache.
 * - Lista, páginas de cidade, evento e local: ganham a tag `agenda` e valem só até a meia-noite (a lista
 *   mostra "hoje" e a semana; o padrão do LiteSpeed, uma semana, mostraria o dia errado).
 * - Evento mudou (aprovado, cancelado, lixeira, edição) ou rodou a tarefa diária: limpa a tag inteira.
 *   Publicar ou editar sem passar pela curadoria (painel, importação, botão do Telegram) também limpa.
 *
 * As páginas da comunidade também definem DONOTCACHEPAGE (Paginas::sem_cache) para outros plugins de cache.
 */
final class Cache {

	public const TAG = 'agenda';

	public static function iniciar(): void {
		add_action( 'agenda_maisblog_sem_cache', [ self::class, 'nao_guardar' ] );
		add_action( 'template_redirect', [ self::class, 'marcar' ], 20 );
		add_action( 'agenda_maisblog_conteudo_mudou', [ self::class, 'limpar' ] );
		add_action( 'transition_post_status', [ self::class, 'ao_mudar_status' ], 10, 3 );
		add_action( Cron::HOOK, [ self::class, 'limpar_tudo' ], 99 );
	}

	public static function nao_guardar(): void {
		do_action( 'litespeed_control_set_nocache', 'agenda-maisblog: pagina pessoal ou resposta privada' );
	}

	/** Tela pública da agenda: tag para a limpeza e validade até a virada do dia. */
	public static function marcar(): void {
		if ( is_404() ) {
			// 404 de evento/local não publicado ou de .ics: não guardar (depois da aprovação o endereço passa a existir).
			$tipos = array_intersect( (array) get_query_var( 'post_type' ), [ 'agenda_evento', 'agenda_local' ] );
			if ( $tipos || '1' === (string) get_query_var( 'agenda_ics' ) ) {
				self::nao_guardar();
			}
			return;
		}
		if ( '' !== Publico::pagina_comunidade() ) {
			return;
		}
		if ( ! Publico::e_pagina_agenda() && ! is_singular( [ 'agenda_evento', 'agenda_local' ] ) ) {
			return;
		}
		do_action( 'litespeed_tag_add', self::TAG );
		do_action( 'litespeed_control_set_ttl', self::segundos_ate_meia_noite( new \DateTimeImmutable( 'now', wp_timezone() ) ), 'agenda-maisblog: muda na virada do dia' );
	}

	public static function segundos_ate_meia_noite( \DateTimeImmutable $agora ): int {
		return $agora->modify( 'tomorrow' )->getTimestamp() - $agora->getTimestamp();
	}

	/** Evento ou local que entra no ar, sai do ar ou é salvo publicado. Rascunho não aparece no site: nada a limpar. */
	public static function ao_mudar_status( $novo, $antigo, $post ): void {
		if ( ( 'publish' === $novo || 'publish' === $antigo ) && in_array( $post->post_type ?? '', [ 'agenda_evento', 'agenda_local' ], true ) ) {
			self::limpar_tudo();
		}
	}

	/** Limpa toda página da agenda (lista, cidades, eventos, locais) e o que o LiteSpeed marcou com o post. */
	public static function limpar( int $evento_id ): void {
		self::limpar_tudo();
		do_action( 'litespeed_purge_post', $evento_id );
	}

	public static function limpar_tudo(): void {
		do_action( 'litespeed_purge', self::TAG );
		do_action( 'litespeed_purge_url', home_url( '/' ) ); // a home exibe [agenda_proximos]
	}
}
