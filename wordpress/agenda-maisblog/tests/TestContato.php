<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Comunidade\Contato;
use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Emails;

/**
 * Contato da curadoria (MVP): a linha "Precisa cancelar ou mudar algo?" da confirmação e dos e-mails.
 */
final class TestContato extends AgendaTestCase {

	public function tear_down(): void {
		remove_all_filters( 'agenda_maisblog_contato_whatsapp' );
		remove_all_filters( 'agenda_maisblog_contato_email' );
		parent::tear_down();
	}

	public function test_padrao_e_o_email_do_admin_sem_whatsapp(): void {
		$admin = (string) get_option( 'admin_email' );
		$this->assertSame( '', Contato::whatsapp() );
		$this->assertSame( $admin, Contato::email() );
		$this->assertSame( 'Precisa cancelar ou mudar algo? Fale com a gente: ' . $admin . '.', Contato::linha() );
		$this->assertStringContainsString( 'href="mailto:' . $admin . '"', Contato::linha_html() );
		$this->assertStringNotContainsString( 'wa.me', Contato::linha_html() );
	}

	public function test_whatsapp_valido_vira_link_wa_me_e_vence_o_email(): void {
		add_filter( 'agenda_maisblog_contato_whatsapp', static fn() => '(19) 99999-8888' );
		$this->assertSame( '5519999998888', Contato::whatsapp() );
		$this->assertStringContainsString( 'href="https://wa.me/5519999998888"', Contato::linha_html() );
		$this->assertStringNotContainsString( 'mailto:', Contato::linha_html() );
		$this->assertStringContainsString( 'WhatsApp +5519999998888', Contato::linha() );
	}

	public function test_valores_invalidos_sao_descartados_e_html_escapa(): void {
		add_filter( 'agenda_maisblog_contato_whatsapp', static fn() => '123' );
		add_filter( 'agenda_maisblog_contato_email', static fn() => 'x"><script>alert(1)</script>@a.com' );
		$this->assertSame( '', Contato::whatsapp() );
		$this->assertSame( '', Contato::email() );
		$html = Contato::linha_html();
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( 'href=', $html );
		$this->assertSame( 'Precisa cancelar ou mudar algo? Fale com a gente.', Contato::linha() );
	}

	public function test_emails_recebido_e_aprovado_trazem_a_linha_de_contato(): void {
		$this->capturar_emails();
		add_filter( 'agenda_maisblog_contato_email', static fn() => 'curadoria@example.org' );
		$autor = Fabrica::organizador();
		$id    = Fabrica::evento( [ 'status' => 'pending', 'regra' => [ 'tipo' => 'unico', 'data' => '2026-12-20', 'hora_inicio' => '20:00', 'hora_fim' => '23:00' ] ] );
		wp_update_post( [ 'ID' => $id, 'post_author' => $autor ] );

		$this->assertTrue( Emails::evento_recebido( $id ) );
		$this->assertTrue( Emails::aprovado( $id ) );
		$mails = $this->emails();
		$this->assertCount( 2, $mails );
		$this->assertStringContainsString( 'Enviar outro evento', $mails[0]['message'] );
		$this->assertStringNotContainsString( 'Ver meus eventos', $mails[0]['message'] );
		$this->assertStringContainsString( esc_url( Links::enviar() ), $mails[0]['message'] );
		foreach ( $mails as $m ) {
			$this->assertStringContainsString( 'Precisa cancelar ou mudar algo? Fale com a gente: curadoria@example.org.', $m['message'] );
		}
	}
}
