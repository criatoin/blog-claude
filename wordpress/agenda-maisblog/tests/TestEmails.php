<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Emails;
use MaisBlog\Agenda\Log;

class TestEmails extends AgendaTestCase {

	private int $curador;
	private int $curador2;
	private int $dono;
	private string $admin_padrao;

	public function set_up(): void {
		parent::set_up();
		$this->capturar_emails();
		$this->admin_padrao = strtolower( get_userdata( 1 )->user_email ); // o administrador padrão do ambiente de teste também cura
		$this->curador  = self::factory()->user->create( [ 'role' => 'agenda_curador', 'user_email' => 'curador1@example.org' ] );
		$this->curador2 = self::factory()->user->create( [ 'role' => 'editor', 'user_email' => 'curador2@example.org' ] );
		$this->dono     = self::factory()->user->create( [ 'role' => 'administrator', 'user_email' => 'dono@example.org' ] );
		( new \WP_User( $this->dono ) )->add_cap( 'agenda_patrocinio' );
	}

	public function tear_down(): void {
		get_role( 'editor' )->remove_cap( 'agenda_patrocinio' );
		remove_all_filters( 'agenda_maisblog_destinatarios_curadoria' );
		parent::tear_down();
	}

	/** Evento pendente de um organizador, com data, cidade e título cheio de marcação. */
	private function evento( bool $restrito = false, string $titulo = 'Show <b>Grande</b> & "Cia"' ): array {
		$autor = Fabrica::organizador( [ 'first_name' => 'Ana <i>Silva</i>' ] );
		$id    = Fabrica::evento(
			[
				'titulo'   => $titulo,
				'status'   => 'pending',
				'cidade'   => 'americana',
				'regra'    => [ 'tipo' => 'unico', 'data' => '2026-12-20', 'hora_inicio' => '20:00', 'hora_fim' => '23:00' ],
				'gratuito' => true,
			]
		);
		wp_update_post( [ 'ID' => $id, 'post_author' => $autor ] );
		update_post_meta( $id, '_agenda_origem', 'organizador' );
		if ( $restrito ) {
			update_post_meta( $id, '_agenda_pediu_patrocinio', true );
		}
		return [ $id, $autor ];
	}

	private function destinos(): array {
		$todos = $this->emails();
		return $todos ? array_merge( ...array_column( $todos, 'to' ) ) : [];
	}

	public function test_layout_escapa_e_assunto_sem_quebra(): void {
		$ok = Emails::enviar(
			'alguem@example.org',
			"Olá\r\nBcc: espiao@example.org <script>alert(1)</script>",
			[
				'titulo'     => '<img src=x onerror=alert(1)>',
				'paragrafos' => [ '<script>alert(2)</script>', "linha1\nlinha2" ],
				'linhas'     => [ 'Quem <b>' => '<u>x</u>' ],
				'imagem'     => 'javascript:alert(3)',
				'botao'      => [ 'texto' => '<b>Ir</b>', 'url' => 'javascript:alert(4)' ],
			]
		);
		$this->assertTrue( $ok );
		$e = $this->emails()[0];
		$this->assertDoesNotMatchRegularExpression( '/[\r\n]/', $e['subject'] );
		$this->assertStringNotContainsString( '<script>', $e['subject'] );
		$this->assertStringNotContainsString( '<script', $e['message'] );
		$this->assertStringNotContainsString( '<img src=x', $e['message'] );
		$this->assertStringNotContainsString( '<u>x</u>', $e['message'] );
		$this->assertStringNotContainsString( 'javascript:', $e['message'] );
		$this->assertStringContainsString( '&lt;script&gt;alert(2)', $e['message'] );
	}

	public function test_codigo_so_digitos_e_previa_escapada(): void {
		$this->assertTrue( Emails::enviar( 'a@example.org', 'x', [ 'titulo' => 't', 'codigo' => '12<b>ab</b>34-56', 'previa' => 'Oi <script>alert(1)</script> & tchau' ] ) );
		$msg = $this->emails()[0]['message'];
		$this->assertStringContainsString( '>123456<', $msg );
		$this->assertStringNotContainsString( '<b>ab</b>', $msg );
		$this->assertStringNotContainsString( '<script', $msg );
		$this->assertStringContainsString( '&amp; tchau', $msg );
		$this->assertStringContainsString( 'Válido por 15 minutos', $msg );
	}

	public function test_destinatario_invalido_ou_com_quebra_nao_envia(): void {
		foreach ( [ "a@example.org\r\nBcc: b@example.org", 'a@example.org, b@example.org', 'nao-e-email', '' ] as $para ) {
			$this->assertFalse( Emails::enviar( $para, 'x', [ 'titulo' => 't' ] ), $para );
		}
		$this->assertSame( [], $this->emails() );
	}

	public function test_um_wp_mail_por_destinatario(): void {
		[ $id ] = $this->evento();
		$n      = Emails::novo_evento_curadores( $id );
		$this->assertSame( 4, $n, 'curador, editor, dono e o admin padrão (todos com agenda_curar)' );
		$this->assertCount( 4, $this->emails() );
		foreach ( $this->emails() as $e ) {
			$this->assertCount( 1, $e['to'], 'um destinatário por e-mail: ninguém vê o endereço dos outros' );
			$this->assertStringNotContainsString( 'curador2@example.org', $e['message'] );
		}
		$this->assertEqualsCanonicalizing( [ 'curador1@example.org', 'curador2@example.org', 'dono@example.org', $this->admin_padrao ], $this->destinos() );
	}

	public function test_destinatarios_restrito_so_dono(): void {
		[ $id ] = $this->evento( true );
		$this->assertSame( [ 'dono@example.org' ], Emails::destinatarios_curadoria( $id ) );
		$this->assertSame( 1, Emails::novo_evento_curadores( $id ) );
		$this->assertSame( [ 'dono@example.org' ], $this->destinos() );

		// Cap herdada de PAPEL não faz dono: o editor passa a ter a cap pelo papel e continua de fora.
		get_role( 'editor' )->add_cap( 'agenda_patrocinio' );
		clean_user_cache( $this->curador2 );
		$this->assertSame( [ 'dono@example.org' ], Emails::destinatarios_curadoria( $id ) );
		$this->assertSame( [ 'dono@example.org' ], Emails::curadores( true ) );
	}

	public function test_filtro_de_destinatarios_nao_fura_o_restrito(): void {
		[ $id ] = $this->evento( true );
		add_filter( 'agenda_maisblog_destinatarios_curadoria', static fn( $l ) => array_merge( $l, [ 'intruso@example.org', 'curador1@example.org' ] ) );
		$this->assertSame( [ 'dono@example.org' ], Emails::destinatarios_curadoria( $id ) );
	}

	public function test_pago_de_organizador_vai_so_ao_dono(): void {
		[ $id ] = $this->evento();
		update_post_meta( $id, '_agenda_gratuito', false ); // B3
		$this->assertSame( [ 'dono@example.org' ], Emails::destinatarios_curadoria( $id ) );
	}

	public function test_revisar_evento_abre_a_tela_de_revisao(): void {
		[ $id ] = $this->evento();
		Emails::novo_evento_curadores( $id );
		$msg = $this->emails()[0]['message'];
		$this->assertStringContainsString( 'Revisar evento', $msg );
		$this->assertStringContainsString( esc_url( Links::revisar( $id ) ), $msg );
		$this->assertStringNotContainsString( '_wpnonce', $msg );
		preg_match_all( '/href="([^"]+)"/', $msg, $m );
		$botoes = array_values( array_filter( $m[1], static fn( $u ) => html_entity_decode( $u ) !== home_url( '/agenda/' ) ) ); // o link do rodapé não conta
		$this->assertCount( 1, $botoes, 'um botão só' );
		$href = html_entity_decode( $botoes[0] );
		$this->assertSame( Links::revisar( $id ), $href );
		$this->assertStringNotContainsString( 'nonce', $href );
		$this->assertSame( 0, preg_match_all( '/action=/', $href ), 'só abre a tela de revisão, sem ação' );
		$this->assertStringContainsString( 'page=agenda-revisar', $href );
	}

	public function test_novo_evento_tem_titulo_cidade_data_e_quem_enviou_escapados(): void {
		[ $id ] = $this->evento();
		Emails::novo_evento_curadores( $id );
		$msg = $this->emails()[0]['message'];
		$this->assertStringContainsString( 'Show &lt;b&gt;Grande&lt;/b&gt; &amp; &quot;Cia&quot;', $msg );
		$this->assertStringNotContainsString( '<b>Grande</b>', $msg );
		$this->assertStringContainsString( 'Americana', $msg );
		$this->assertStringContainsString( '20 de dezembro', $msg );
		$this->assertStringContainsString( 'Ana &lt;i&gt;Silva&lt;/i&gt;', $msg );
	}

	public function test_titulo_vem_do_post_mesmo_restrito(): void {
		[ $id ] = $this->evento( true, 'Festival Patrocinado' );
		wp_set_current_user( $this->curador ); // quem dispara não vê o título restrito; o e-mail do dono mostra
		$this->assertSame( '', get_the_title( $id ) );
		Emails::novo_evento_curadores( $id );
		$this->assertStringContainsString( 'Festival Patrocinado', $this->emails()[0]['message'] );
		$this->assertStringContainsString( 'Festival Patrocinado', $this->emails()[0]['subject'] );
		Emails::evento_recebido( $id );
		$todos = $this->emails();
		$this->assertStringContainsString( 'Festival Patrocinado', end( $todos )['message'] );
	}

	public function test_evento_recebido_vai_para_o_autor(): void {
		[ $id, $autor ] = $this->evento();
		$this->assertTrue( Emails::evento_recebido( $id ) );
		$this->assertSame( [ get_userdata( $autor )->user_email ], $this->destinos() );
	}

	public function test_aprovado_vai_para_o_autor_com_link_publico(): void {
		[ $id, $autor ] = $this->evento();
		$this->assertTrue( Emails::aprovado( $id ) );
		$this->assertSame( [ get_userdata( $autor )->user_email ], $this->destinos() );
		$this->assertStringContainsString( esc_url( get_permalink( $id ) ), $this->emails()[0]['message'] );
	}

	public function test_rejeitado_leva_o_motivo(): void {
		[ $id, $autor ] = $this->evento();
		$this->assertTrue( Emails::rejeitado( $id, "Faltou o <b>endereço</b>.\nCorrija." ) );
		$e = $this->emails()[0];
		$this->assertSame( [ get_userdata( $autor )->user_email ], $e['to'] );
		$this->assertStringContainsString( 'Faltou o &lt;b&gt;endereço&lt;/b&gt;.', $e['message'] );
		$this->assertStringNotContainsString( '<b>endereço', $e['message'] );
		$this->assertStringContainsString( esc_url( Links::enviar( $id ) ), $e['message'] );
	}

	public function test_pedido_de_alteracao_vai_aos_curadores_com_o_texto(): void {
		[ $id ] = $this->evento();
		$this->assertSame( 4, Emails::pedido_alteracao( $id, 'Trocar o <i>horário</i>' ) );
		$this->assertStringContainsString( 'Trocar o &lt;i&gt;horário&lt;/i&gt;', $this->emails()[0]['message'] );
		$this->assertStringContainsString( esc_url( Links::revisar( $id ) ), $this->emails()[0]['message'], 'pendente abre a revisão' );
		$this->capturar_emails();
		$no_ar = Fabrica::evento( [ 'status' => 'publish' ] );
		Emails::pedido_alteracao( $no_ar, 'x' );
		$this->assertStringContainsString( esc_url( Links::editar_no_painel( $no_ar ) ), $this->emails()[0]['message'], 'evento no ar abre o editor' );
		$this->capturar_emails();
		[ $r ] = $this->evento( true );
		$this->assertSame( 1, Emails::pedido_alteracao( $r, 'x' ) );
		$this->assertSame( [ 'dono@example.org' ], $this->destinos() );
	}

	public function test_lembrete_omite_restrito_para_nao_dono_e_lista_para_o_dono(): void {
		[ $a ] = $this->evento( true, 'Pendente Restrito' );
		[ $b ] = $this->evento( false, 'Pendente <b>Comum</b>' );
		$this->assertTrue( Emails::lembrete( 'curador1@example.org', [ $a, $b ] ) );
		$msg = $this->emails()[0]['message'];
		$this->assertStringNotContainsString( 'Pendente Restrito', $msg );
		$this->assertStringContainsString( 'Pendente &lt;b&gt;Comum&lt;/b&gt;', $msg );
		$this->assertStringContainsString( esc_url( Links::pendentes() ), $msg );

		$this->capturar_emails();
		$this->assertTrue( Emails::lembrete( 'dono@example.org', [ $a, $b ] ) );
		$this->assertStringContainsString( 'Pendente Restrito', $this->emails()[0]['message'] );
		$this->assertStringContainsString( 'Pendente &lt;b&gt;Comum&lt;/b&gt;', $this->emails()[0]['message'] );

		$this->capturar_emails();
		$this->assertTrue( Emails::lembrete( 'desconhecido@example.org', [ $a, $b ] ) );
		$this->assertStringNotContainsString( 'Pendente Restrito', $this->emails()[0]['message'], 'sem usuário: só os não restritos' );
	}

	public function test_lembrete_sem_itens_visiveis_nao_envia(): void {
		[ $a ] = $this->evento( true, 'Pendente Restrito' );
		$this->assertFalse( Emails::lembrete( 'curador1@example.org', [ $a ] ) );
		$this->assertFalse( Emails::lembrete( 'dono@example.org', [] ) );
		$this->assertSame( [], $this->emails() );
	}

	public function test_botao_incompleto_e_descartado_sem_aviso(): void {
		$this->assertTrue( Emails::enviar( 'a@example.org', 'x', [ 'titulo' => 't', 'botao' => [ 'texto' => 'Sem url' ] ] ) );
		$this->assertTrue( Emails::enviar( 'a@example.org', 'x', [ 'titulo' => 't', 'botao' => [ 'url' => 'https://example.org/' ] ] ) );
		foreach ( $this->emails() as $e ) {
			preg_match_all( '/href="([^"]+)"/', $e['message'], $m );
			$this->assertSame( [ home_url( '/agenda/' ) ], array_values( array_unique( array_map( 'html_entity_decode', $m[1] ) ) ), 'só o link do rodapé: nenhum botão' );
		}
	}

	public function test_content_type_nao_vaza(): void {
		[ $id ] = $this->evento();
		Emails::evento_recebido( $id );
		$this->assertFalse( has_filter( 'wp_mail_content_type' ), 'nenhum filtro global de Content-Type' );
		$this->assertStringContainsString( 'text/html', implode( "\n", (array) $this->emails()[0]['headers'] ) );
		// Um e-mail de outro código depois do nosso continua sendo texto simples.
		wp_mail( 'x@example.org', 'outro', 'texto' );
		$todos = $this->emails();
		$this->assertSame( '', implode( '', (array) end( $todos )['headers'] ) );
	}

	public function test_emails_nao_escrevem_no_log(): void {
		[ $id ] = $this->evento();
		Emails::novo_evento_curadores( $id );
		Emails::evento_recebido( $id );
		Emails::rejeitado( $id, 'motivo secreto' );
		$this->assertSame( [], Log::da_entidade( 'evento', $id ) );
	}
}
