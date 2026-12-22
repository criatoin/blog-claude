<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Instalador;
use WP_UnitTestCase;

/**
 * Base dos testes que dependem do WordPress.
 *
 * O WP_UnitTestCase apaga todos os termos ao fim de cada CLASSE de teste
 * (tear_down_after_class -> _delete_all_data); o bootstrap semeia as cidades só uma vez.
 * Por isso cada teste semeia (idempotente) dentro da sua transação, que é desfeita no fim.
 */
abstract class AgendaTestCase extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Instalador::ativar();
	}

	/** @var array<int,array{to:array,subject:string,message:string,headers:mixed}> */
	private array $emails_capturados = [];

	/** Intercepta wp_mail (nada sai de teste) e guarda cada chamada; a chamada devolve true. */
	protected function capturar_emails(): void {
		$this->emails_capturados = [];
		remove_all_filters( 'pre_wp_mail' ); // chamar duas vezes não duplica a captura
		add_filter(
			'pre_wp_mail',
			function ( $retorno, $atts ) {
				$this->emails_capturados[] = [
					'to'      => (array) ( $atts['to'] ?? [] ),
					'subject' => (string) ( $atts['subject'] ?? '' ),
					'message' => (string) ( $atts['message'] ?? '' ),
					'headers' => $atts['headers'] ?? '',
				];
				return true;
			},
			10,
			2
		);
	}

	/** E-mails capturados desde capturar_emails(). */
	protected function emails(): array {
		return $this->emails_capturados;
	}

	/** Evita vazamento de estado global (tela do admin, superglobais) entre testes e classes. */
	public function tear_down(): void {
		remove_all_filters( 'pre_wp_mail' );
		remove_all_filters( 'agenda_maisblog_trava_obtida' );
		remove_all_filters( 'agenda_maisblog_ip' );
		set_current_screen( 'front' );
		wp_set_current_user( 0 );
		$_GET     = [];
		$_POST    = [];
		$_REQUEST = [];
		parent::tear_down();
	}
}
