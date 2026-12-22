<?php
namespace MaisBlog\Agenda\Tests;

use MaisBlog\Agenda\Comunidade\EnvioTela;
use MaisBlog\Agenda\Comunidade\Limite;
use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Comunidade\Organizador;
use MaisBlog\Agenda\Comunidade\Paginas;
use MaisBlog\Agenda\Publico;
use MaisBlog\Agenda\Tipos;
use MaisBlog\Agenda\Vista\EnvioVista;

/**
 * Tela pública /agenda/enviar/ (Task 12, MVP): formulário, POST, confirmação e "Meus eventos" em breve.
 * Tudo passa pelos ganchos reais: template_redirect -> Paginas::despachar -> agenda_maisblog_post_enviar / render_enviar.
 */
final class TestEnvioTela extends AgendaTestCase {

	private int $org;
	private int $local;
	private string $data;
	private ?string $destino = null;
	private string $uri_original = '';

	public function set_up(): void {
		parent::set_up();
		$this->uri_original = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		$this->destino      = null;
		$this->reiniciar_estatico();
		$this->set_permalink_structure( '/%postname%/' );
		Tipos::registrar();
		Publico::registrar_rotas();
		flush_rewrite_rules();
		$this->capturar_emails();
		add_filter( 'agenda_maisblog_e_upload', '__return_true' );
		add_filter(
			'wp_redirect',
			function ( $destino ) {
				$this->destino = (string) $destino;
				throw new SaiuException( 'redirect' );
			}
		);
		$this->org   = Fabrica::organizador();
		$this->local = $this->criar_local( 'Teatro Municipal', 'americana' );
		$this->data  = wp_date( 'Y-m-d', time() + 10 * DAY_IN_SECONDS );
		wp_set_current_user( $this->org );
	}

	public function tear_down(): void {
		unset( $_SERVER['REQUEST_METHOD'], $_SERVER['CONTENT_LENGTH'] );
		$_SERVER['REQUEST_URI'] = $this->uri_original;
		$_FILES                 = [];
		remove_all_filters( 'agenda_maisblog_e_upload' );
		remove_all_filters( 'agenda_maisblog_trava_obtida' );
		remove_all_filters( 'agenda_maisblog_contato_email' );
		remove_all_filters( 'agenda_maisblog_envio_max_locais' );
		remove_all_actions( 'agenda_maisblog_envio_antes_de_ocorrencias' );
		foreach ( glob( sys_get_temp_dir() . '/agtest-*' ) ?: [] as $f ) {
			@unlink( $f );
		}
		wp_dequeue_style( 'agenda-maisblog' );
		wp_deregister_style( 'agenda-maisblog' );
		wp_dequeue_script( 'agenda-maisblog-comunidade' );
		wp_deregister_script( 'agenda-maisblog-comunidade' );
		$this->remove_added_uploads(); // arquivos gravados em wp-content/uploads por estes testes
		$this->reiniciar_estatico();
		parent::tear_down();
	}

	private function reiniciar_estatico(): void {
		$p = new \ReflectionProperty( EnvioTela::class, 'resultado' );
		$p->setAccessible( true );
		$p->setValue( null, [] );
	}

	// --- Ajudantes ------------------------------------------------------------------

	private function criar_local( string $nome, string $cidade, string $status = 'publish', array $meta = [] ): int {
		$id = wp_insert_post( [ 'post_type' => 'agenda_local', 'post_status' => $status, 'post_title' => $nome ] );
		wp_set_object_terms( $id, $cidade, 'agenda_cidade' );
		foreach ( $meta as $k => $v ) {
			update_post_meta( $id, $k, $v );
		}
		return (int) $id;
	}

	private function agenda_valida( array $extra = [] ): array {
		return $extra + [
			'titulo'    => 'Show de Teste',
			'descricao' => 'Uma noite de música.',
			'categoria' => 'show',
			'local_id'  => (string) $this->local,
			'gratuito'  => '1',
			'regra'     => [ 'tipo' => 'unico', 'data' => $this->data, 'hora_inicio' => '20:00', 'hora_fim' => '22:00' ],
		];
	}

	private function arquivo( string $mime = 'image/jpeg', int $w = 1200, int $h = 675 ): array {
		$caminho = Fabrica::imagem( $mime, $w, $h );
		return [ 'name' => 'foto.jpg', 'type' => $mime, 'tmp_name' => $caminho, 'error' => 0, 'size' => (int) filesize( $caminho ) ];
	}

	/** Vários arquivos no formato transposto de $_FILES['x'][] do PHP. */
	private function arquivos( array $lista ): array {
		$saida = [ 'name' => [], 'type' => [], 'tmp_name' => [], 'error' => [], 'size' => [] ];
		foreach ( $lista as $a ) {
			foreach ( $saida as $k => $_ ) {
				$saida[ $k ][] = $a[ $k ];
			}
		}
		return $saida;
	}

	private function sem_arquivo(): array {
		return [ 'name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0 ];
	}

	/** Roda o template_redirect inteiro (ponto de entrada real); devolve o destino do redirecionamento, ou null. */
	private function despachar(): ?string {
		$this->destino = null;
		try {
			do_action( 'template_redirect' );
		} catch ( SaiuException $e ) {
			return $this->destino;
		}
		return null;
	}

	/** Faz um POST completo em /agenda/enviar/ (com o nonce certo, a menos que $extra o troque). */
	private function postar( array $agenda = [], array $extra = [], array $files = [], string $query = '' ): ?string {
		$this->ir_para( '/agenda/enviar/' . $query );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = wp_slash( $extra + [ 'agenda_enviar_nonce' => wp_create_nonce( 'agenda_enviar' ), 'agenda_url_extra' => '', 'agenda' => $agenda ] );
		$_FILES                    = $files;
		return $this->despachar();
	}

	/** go_to só preenche $_GET quando a URL é absoluta; aqui o caminho é relativo, então a query vai à mão. */
	private function ir_para( string $caminho ): void {
		$this->go_to( $caminho );
		$query = (string) wp_parse_url( $caminho, PHP_URL_QUERY );
		parse_str( $query, $_GET );
	}

	private function abrir( string $query = '' ): string {
		$this->ir_para( '/agenda/enviar/' . $query );
		unset( $_SERVER['REQUEST_METHOD'] );
		$this->despachar();
		return Paginas::render( 'enviar' );
	}

	private function tela(): string {
		return Paginas::render( 'enviar' );
	}

	private function eventos( ?int $autor = null ): int {
		global $wpdb;
		$sql = "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'agenda_evento' AND post_status NOT IN ( 'trash', 'auto-draft' )";
		return (int) $wpdb->get_var( null === $autor ? $sql : $wpdb->prepare( $sql . ' AND post_author = %d', $autor ) ); // phpcs:ignore WordPress.DB
	}

	private function uploads(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_agenda_upload'" ); // phpcs:ignore WordPress.DB
	}

	private function id_do_evento( string $destino ): int {
		parse_str( (string) wp_parse_url( $destino, PHP_URL_QUERY ), $q );
		return (int) ( $q['enviado'] ?? 0 );
	}

	// --- Ordem do tratamento do POST ----------------------------------------------------

	public function test_post_maior_que_o_limite_mostra_aviso_antes_do_nonce(): void {
		$_SERVER['CONTENT_LENGTH'] = (string) ( 40 * MB_IN_BYTES );
		// PHP descarta $_POST e $_FILES quando o corpo passa do post_max_size; nonce inexistente.
		$this->go_to( '/agenda/enviar/' );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [];
		$_FILES                    = [];
		$this->assertNull( $this->despachar() );
		$html = $this->tela();
		$this->assertStringContainsString( 'Os arquivos passaram do tamanho permitido. Envie imagens de até 5 MB.', $html );
		$this->assertStringNotContainsString( 'A página expirou', $html );
		$this->assertSame( 0, $this->eventos() );
	}

	public function test_post_grande_com_nonce_invalido_ainda_mostra_o_aviso_de_tamanho(): void {
		$_SERVER['CONTENT_LENGTH'] = (string) ( 40 * MB_IN_BYTES );
		$this->postar( $this->agenda_valida(), [ 'agenda_enviar_nonce' => 'invalido' ], [ 'agenda_capa' => $this->arquivo() ] );
		$html = $this->tela();
		$this->assertStringContainsString( 'passaram do tamanho permitido', $html );
		$this->assertSame( 0, $this->eventos() );
		$this->assertSame( 0, $this->uploads() );
	}

	public function test_nonce_invalido_nao_cria_e_nao_processa_upload(): void {
		$this->assertNull( $this->postar( $this->agenda_valida( [ 'titulo' => 'Meu show' ] ), [ 'agenda_enviar_nonce' => 'invalido' ], [ 'agenda_capa' => $this->arquivo() ] ) );
		$html = $this->tela();
		$this->assertStringContainsString( 'A página expirou', $html );
		$this->assertStringContainsString( 'value="Meu show"', $html ); // o que a pessoa digitou volta
		$this->assertSame( 0, $this->eventos() );
		$this->assertSame( 0, $this->uploads() );
		$this->assertTrue( Limite::disponivel( 'img:' . $this->org, 1 ) );
	}

	public function test_sem_nonce_nenhum_nao_cria(): void {
		$this->go_to( '/agenda/enviar/' );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = wp_slash( [ 'agenda' => $this->agenda_valida() ] );
		$_FILES                    = [ 'agenda_capa' => $this->arquivo() ];
		$this->assertNull( $this->despachar() );
		$this->assertSame( 0, $this->eventos() );
		$this->assertSame( 0, $this->uploads() );
	}

	public function test_honeypot_responde_sucesso_sem_criar(): void {
		$this->assertNull( $this->postar( $this->agenda_valida(), [ 'agenda_url_extra' => 'http://spam.example' ], [ 'agenda_capa' => $this->arquivo() ] ) );
		$html = $this->tela();
		$this->assertStringContainsString( 'Recebemos seu evento', $html ); // o robô vê o sucesso
		$this->assertSame( 0, $this->eventos() );
		$this->assertSame( 0, $this->uploads() );
		$this->assertTrue( Limite::disponivel( 'img:' . $this->org, 1 ) );
		$this->assertSame( [], $this->emails() );
	}

	public function test_campos_invalidos_nao_processam_upload(): void {
		$this->assertNull( $this->postar( $this->agenda_valida( [ 'titulo' => '' ] ), [], [ 'agenda_capa' => $this->arquivo() ] ) );
		$html = $this->tela();
		$this->assertStringContainsString( 'Escreva o nome do evento', $html );
		$this->assertSame( 0, $this->uploads() );
		$this->assertTrue( Limite::disponivel( 'img:' . $this->org, 1 ), 'a cota de imagens só gasta depois da validação' );
		$this->assertSame( 0, $this->eventos() );
	}

	public function test_capa_obrigatoria_em_evento_novo(): void {
		$this->assertNull( $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->sem_arquivo() ] ) );
		$this->assertStringContainsString( 'Escolha a imagem de capa', $this->tela() );
		$this->assertSame( 0, $this->eventos() );
	}

	public function test_galeria_com_mais_de_quatro_recusada_antes_de_processar(): void {
		$cinco = $this->arquivos( array_map( fn() => $this->arquivo(), range( 1, 5 ) ) );
		$this->assertNull( $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->arquivo(), 'agenda_galeria' => $cinco ] ) );
		$this->assertStringContainsString( 'até 4 imagens', $this->tela() );
		$this->assertSame( 0, $this->uploads() );
		$this->assertTrue( Limite::disponivel( 'img:' . $this->org, 1 ), 'nenhuma imagem chegou a ser processada' );
		$this->assertSame( 0, $this->eventos() );
	}

	// --- Sucesso e confirmação ----------------------------------------------------------

	public function test_envio_completo_de_ponta_a_ponta(): void {
		$curador = self::factory()->user->create( [ 'role' => 'agenda_curador', 'user_email' => 'curador-tela@example.org' ] );
		$destino = $this->postar(
			$this->agenda_valida( [ 'titulo' => 'Festival da Cidade' ] ),
			[],
			[
				'agenda_capa'    => $this->arquivo(),
				'agenda_galeria' => $this->arquivos( [ $this->arquivo( 'image/png', 900, 600 ), $this->sem_arquivo() ] ),
			]
		);
		$this->assertNotNull( $destino, 'sucesso redireciona (PRG)' );
		$id = $this->id_do_evento( $destino );
		$this->assertGreaterThan( 0, $id );
		$this->assertSame( Links::enviar( 0, $id ), $destino );
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertSame( $this->org, (int) get_post_field( 'post_author', $id ) );
		$this->assertSame( 'organizador', get_post_meta( $id, '_agenda_origem', true ) );
		$this->assertSame( [ 'americana' ], wp_get_object_terms( $id, 'agenda_cidade', [ 'fields' => 'slugs' ] ) );
		$capa = (int) get_post_thumbnail_id( $id );
		$this->assertGreaterThan( 0, $capa );
		$this->assertSame( $id, (int) get_post_field( 'post_parent', $capa ) );
		$galeria = (array) get_post_meta( $id, '_agenda_galeria', true );
		$this->assertCount( 1, $galeria );
		$this->assertSame( $id, (int) get_post_field( 'post_parent', (int) $galeria[0] ) );
		$this->assertSame( 2, $this->uploads() );
		// e-mails: recibo do organizador e aviso aos curadores
		$para = array_map( static fn( $m ) => strtolower( $m['to'][0] ), $this->emails() );
		$this->assertContains( strtolower( get_userdata( $this->org )->user_email ), $para );
		$this->assertContains( 'curador-tela@example.org', $para );

		// Depois do redirecionamento: a confirmação (GET).
		$html = $this->abrir( '?enviado=' . $id );
		$this->assertStringContainsString( 'Recebemos seu evento', $html );
		$this->assertStringContainsString( 'Festival da Cidade', $html );
		$this->assertStringNotContainsString( '<form', $html );
	}

	public function test_confirmacao_mostra_contato(): void {
		add_filter( 'agenda_maisblog_contato_email', static fn() => 'fale@example.org' );
		$id = $this->id_do_evento( (string) $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->arquivo() ] ) );
		$html = $this->abrir( '?enviado=' . $id );
		$this->assertStringContainsString( 'Precisa mudar, cancelar algo ou tem dúvida? Mande um e-mail para', $html );
		$this->assertStringContainsString( 'mailto:fale@example.org', $html );
	}

	public function test_confirmacao_so_para_o_proprio_evento(): void {
		$id    = $this->id_do_evento( (string) $this->postar( $this->agenda_valida( [ 'titulo' => 'Segredo do Org' ] ), [], [ 'agenda_capa' => $this->arquivo() ] ) );
		$outro = Fabrica::organizador();
		wp_set_current_user( $outro );
		$html = $this->abrir( '?enviado=' . $id );
		$this->assertStringNotContainsString( 'Segredo do Org', $html );
		$this->assertStringNotContainsString( 'Recebemos seu evento', $html );
		$html = $this->abrir( '?enviado=99999999' );
		$this->assertStringNotContainsString( 'Recebemos seu evento', $html );
	}

	public function test_confirmacao_nao_aceita_evento_de_origem_diferente(): void {
		$meu = Fabrica::evento( [ 'status' => 'publish', 'titulo' => 'Do curador' ] );
		wp_update_post( [ 'ID' => $meu, 'post_author' => $this->org ] );
		$this->assertStringNotContainsString( 'Recebemos seu evento', $this->abrir( '?enviado=' . $meu ) );
	}

	// --- Edição --------------------------------------------------------------------------

	public function test_editar_de_outro_responde_nao_encontrado(): void {
		$outro = Fabrica::organizador();
		$alheio = Fabrica::evento( [ 'status' => 'pending', 'titulo' => 'Evento Alheio' ] );
		wp_update_post( [ 'ID' => $alheio, 'post_author' => $outro ] );
		update_post_meta( $alheio, '_agenda_origem', 'organizador' );

		$do_outro  = $this->abrir( '?editar=' . $alheio );
		$inexiste  = $this->abrir( '?editar=99999999' );
		$this->assertStringContainsString( 'Evento não encontrado.', $do_outro );
		$this->assertStringNotContainsString( 'Evento Alheio', $do_outro );
		$this->assertStringNotContainsString( '<form', $do_outro );
		$this->assertSame( $inexiste, $do_outro, 'inexistente e de outro respondem exatamente igual' );
	}

	public function test_post_de_edicao_de_outro_nao_muda_nada(): void {
		$outro  = Fabrica::organizador();
		$alheio = Fabrica::evento( [ 'status' => 'pending', 'titulo' => 'Evento Alheio' ] );
		wp_update_post( [ 'ID' => $alheio, 'post_author' => $outro ] );
		update_post_meta( $alheio, '_agenda_origem', 'organizador' );
		$this->assertNull( $this->postar( $this->agenda_valida( [ 'titulo' => 'Sequestrado' ] ), [], [ 'agenda_capa' => $this->arquivo() ], '?editar=' . $alheio ) );
		$this->assertSame( 'Evento Alheio', get_post_field( 'post_title', $alheio ) );
		$this->assertStringContainsString( 'Evento não encontrado.', $this->tela() );
		$this->assertSame( 0, $this->uploads(), 'nada é processado para um evento que não é seu' );
	}

	public function test_edicao_preenche_o_formulario_e_o_post_atualiza_sem_trocar_a_capa(): void {
		$id   = $this->id_do_evento( (string) $this->postar( $this->agenda_valida( [ 'titulo' => 'Antes' ] ), [], [ 'agenda_capa' => $this->arquivo() ] ) );
		$capa = (int) get_post_thumbnail_id( $id );
		$html = $this->abrir( '?editar=' . $id );
		$this->assertStringContainsString( 'value="Antes"', $html );
		$this->assertStringContainsString( 'action="' . esc_url( Links::enviar( $id ) ) . '"', $html );
		$this->assertStringContainsString( ' selected', $html );

		$destino = $this->postar( $this->agenda_valida( [ 'titulo' => 'Depois' ] ), [], [ 'agenda_capa' => $this->sem_arquivo() ], '?editar=' . $id );
		$this->assertSame( Links::enviar( 0, $id ), $destino );
		$this->assertSame( 'Depois', get_post_field( 'post_title', $id ) );
		$this->assertSame( $capa, (int) get_post_thumbnail_id( $id ) );
		$this->assertSame( 1, $this->eventos() );
	}

	public function test_patrocinio_na_edicao_e_somente_leitura(): void {
		$dados = $this->agenda_valida() + [ 'pediu_patrocinio' => '1' ];
		$id    = $this->id_do_evento( (string) $this->postar( $dados, [], [ 'agenda_capa' => $this->arquivo() ] ) );
		$this->assertSame( '1', (string) get_post_meta( $id, '_agenda_pediu_patrocinio', true ) );
		$html = $this->abrir( '?editar=' . $id );
		$this->assertMatchesRegularExpression( '/<input[^>]*name="agenda\[pediu_patrocinio\]"[^>]*checked[^>]*disabled|<input[^>]*name="agenda\[pediu_patrocinio\]"[^>]*disabled[^>]*checked/', $html );
		// mesmo que alguém force o campo na edição, nada muda
		$this->postar( $this->agenda_valida() + [ 'pediu_patrocinio' => '' ], [], [], '?editar=' . $id );
		$this->assertSame( '1', (string) get_post_meta( $id, '_agenda_pediu_patrocinio', true ) );
	}

	// --- Local ---------------------------------------------------------------------------

	public function test_select_de_locais_so_tem_publicados_e_sem_endereco(): void {
		$this->criar_local( 'Casa Publicada', 'nova-odessa', 'publish', [ '_agenda_rua' => 'Rua Secreta', '_agenda_numero' => '777', '_agenda_cep' => '13400-000' ] );
		$this->criar_local( 'Casa Pendente', 'nova-odessa', 'pending' );
		$this->criar_local( 'Casa Rascunho', 'nova-odessa', 'draft' );
		$mesclado = $this->criar_local( 'Casa Mesclada', 'nova-odessa', 'publish', [ '_agenda_mesclado_em' => $this->local ] );
		$html = $this->abrir();
		$this->assertStringContainsString( 'Casa Publicada', $html );
		$this->assertStringContainsString( 'Nova Odessa', $html );
		$this->assertStringContainsString( 'Teatro Municipal', $html );
		$this->assertStringContainsString( 'value="' . $this->local . '"', $html );
		foreach ( [ 'Casa Pendente', 'Casa Rascunho', 'Casa Mesclada', 'Rua Secreta', '13400-000', '777' ] as $nao ) {
			$this->assertStringNotContainsString( $nao, $html, $nao );
		}
		$this->assertStringNotContainsString( 'value="' . $mesclado . '"', $html );
		$this->assertStringContainsString( 'Outro local', $html );
	}

	public function test_novo_local_funciona_sem_javascript(): void {
		$html = $this->abrir();
		foreach ( [ 'nome', 'rua', 'numero', 'complemento', 'bairro', 'cidade' ] as $campo ) {
			$this->assertStringContainsString( 'name="agenda[novo_local][' . $campo . ']"', $html, $campo );
		}
		$this->assertDoesNotMatchRegularExpression( '/name="agenda\[novo_local\][^>]*\shidden/', $html );
		$this->assertStringNotContainsString( 'display:none', $html );

		$destino = $this->postar(
			$this->agenda_valida( [ 'local_id' => 'novo', 'novo_local' => [ 'nome' => 'Espaço Novo', 'rua' => 'Rua das Flores', 'numero' => '120', 'complemento' => '', 'bairro' => 'Centro', 'cidade' => 'americana' ] ] ),
			[],
			[ 'agenda_capa' => $this->arquivo() ]
		);
		$id    = $this->id_do_evento( (string) $destino );
		$this->assertGreaterThan( 0, $id );
		$local = (int) get_post_meta( $id, '_agenda_local_id', true );
		$this->assertNotSame( $this->local, $local );
		$this->assertSame( 'pending', get_post_status( $local ) );
		$this->assertSame( 'Espaço Novo', get_post_field( 'post_title', $local ) );
	}

	public function test_cidade_do_evento_alinha_com_a_do_local_novo(): void {
		$destino = $this->postar(
			$this->agenda_valida( [ 'local_id' => 'novo', 'novo_local' => [ 'nome' => 'Praça Sumareense', 'rua' => 'Rua A', 'numero' => '1', 'bairro' => 'Centro', 'cidade' => 'nova-odessa' ] ] ),
			[],
			[ 'agenda_capa' => $this->arquivo() ]
		);
		$id = $this->id_do_evento( (string) $destino );
		$this->assertSame( [ 'nova-odessa' ], wp_get_object_terms( $id, 'agenda_cidade', [ 'fields' => 'slugs' ] ) );
	}

	public function test_cidade_do_evento_vem_do_local_publicado(): void {
		$odessa = $this->criar_local( 'Casa Nova Odessa', 'nova-odessa' );
		$id     = $this->id_do_evento( (string) $this->postar( $this->agenda_valida( [ 'local_id' => (string) $odessa ] ), [], [ 'agenda_capa' => $this->arquivo() ] ) );
		$this->assertSame( [ 'nova-odessa' ], wp_get_object_terms( $id, 'agenda_cidade', [ 'fields' => 'slugs' ] ) );
	}

	public function test_local_novo_incompleto_volta_com_erro_no_campo_do_local(): void {
		$this->assertNull( $this->postar( $this->agenda_valida( [ 'local_id' => 'novo', 'novo_local' => [ 'nome' => 'X' ] ] ), [], [ 'agenda_capa' => $this->arquivo() ] ) );
		$html = $this->tela();
		$this->assertStringContainsString( 'Para um local novo, informe nome, rua, número e bairro.', $html );
		$this->assertSame( 0, $this->uploads() );
	}

	// --- Quem pode enviar -----------------------------------------------------------------

	public function test_equipe_ou_organizador_e_nao_bloqueado_acessam(): void {
		$this->assertStringContainsString( '<form', $this->abrir() );
		$curador = self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
		wp_set_current_user( $curador );
		$this->assertStringContainsString( '<form', $this->abrir() );
		$this->assertNotNull( $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->arquivo() ] ) );
		$this->assertSame( 1, $this->eventos( $curador ) );
	}

	public function test_assinante_comum_nao_envia(): void {
		$assinante = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		foreach ( [ 'first_name' => 'Ana', 'agenda_whatsapp' => '19999998888', 'agenda_cidade' => 'americana', 'agenda_voce_e' => 'produtor', 'agenda_privacidade_em' => '2026-11-30 12:00:00' ] as $k => $v ) {
			update_user_meta( $assinante, $k, $v );
		}
		wp_set_current_user( $assinante );
		$this->assertTrue( Organizador::perfil_completo( $assinante ), 'o gate de perfil sozinho deixaria passar' );
		$html = $this->abrir();
		$this->assertStringNotContainsString( '<form', $html );
		$this->assertNull( $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->arquivo() ] ) );
		$this->assertSame( 0, $this->eventos() );
		$this->assertSame( 0, $this->uploads() );
	}

	public function test_bloqueado_recusado(): void {
		$curador = self::factory()->user->create( [ 'role' => 'agenda_curador' ] );
		$this->assertTrue( Organizador::bloquear( $this->org, $curador, true ) );
		$this->assertStringNotContainsString( '<form', $this->abrir() );
		$this->assertStringContainsString( 'bloqueado', $this->tela() );
		$this->assertNull( $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->arquivo() ] ) );
		$this->assertSame( 0, $this->eventos() );
		$this->assertSame( 0, $this->uploads() );
	}

	// --- Imagens: limite e limpeza ---------------------------------------------------------

	public function test_limite_de_imagens_por_dia(): void {
		for ( $i = 0; $i < 30; $i++ ) {
			$this->assertTrue( Limite::consumir( 'img:' . $this->org, 30, DAY_IN_SECONDS ) );
		}
		$this->assertNull( $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->arquivo() ] ) );
		$this->assertStringContainsString( 'limite de imagens', $this->tela() );
		$this->assertSame( 0, $this->uploads() );
		$this->assertSame( 0, $this->eventos() );
	}

	public function test_limite_estoura_no_segundo_arquivo_e_apaga_o_primeiro(): void {
		for ( $i = 0; $i < 29; $i++ ) {
			Limite::consumir( 'img:' . $this->org, 30, DAY_IN_SECONDS );
		}
		$this->assertNull( $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->arquivo(), 'agenda_galeria' => $this->arquivos( [ $this->arquivo() ] ) ] ) );
		$this->assertStringContainsString( 'limite de imagens', $this->tela() );
		$this->assertSame( 0, $this->uploads(), 'a capa já processada nesta requisição é apagada' );
		$this->assertSame( 0, $this->eventos() );
	}

	public function test_falha_depois_do_upload_apaga_os_anexos_da_requisicao(): void {
		// Imagens antigas e soltas (outro envio do mesmo usuário e de outra pessoa) NÃO são desta requisição.
		$antiga = Fabrica::capa( 0, $this->org );
		$outro  = Fabrica::organizador();
		$alheia = Fabrica::capa( 0, $outro );
		$ruim   = Fabrica::arquivo( 'isto não é uma imagem', 'jpg' );
		$falha  = [ 'name' => 'x.jpg', 'type' => 'image/jpeg', 'tmp_name' => $ruim, 'error' => 0, 'size' => 20 ];

		$this->assertNull( $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->arquivo(), 'agenda_galeria' => $this->arquivos( [ $this->arquivo(), $falha ] ) ] ) );
		$this->assertStringContainsString( 'Envie uma imagem JPG, PNG ou WebP.', $this->tela() );
		$this->assertSame( 2, $this->uploads(), 'só restam as duas imagens que já existiam antes da requisição' );
		$this->assertSame( 'attachment', get_post_type( $antiga ) );
		$this->assertSame( 'attachment', get_post_type( $alheia ) );
		$this->assertSame( 0, $this->eventos() );
	}

	public function test_falha_no_enviar_apaga_os_anexos_e_mostra_o_erro(): void {
		add_filter( 'agenda_maisblog_trava_obtida', static fn( $ok, $chave ) => 0 === strpos( (string) $chave, 'envio_' ) ? false : $ok, 10, 2 );
		$this->assertNull( $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->arquivo() ] ) );
		$this->assertStringContainsString( 'Outra pessoa está mexendo', $this->tela() );
		$this->assertSame( 0, $this->uploads() );
		$this->assertSame( 0, $this->eventos() );
	}

	public function test_excecao_no_enviar_nao_apaga_imagens_de_evento_gravado(): void {
		$id    = $this->id_do_evento( (string) $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->arquivo(), 'agenda_galeria' => $this->arquivos( [ $this->arquivo() ] ) ] ) );
		$capa  = (int) get_post_thumbnail_id( $id );
		$gal   = (array) get_post_meta( $id, '_agenda_galeria', true );
		$antes = $this->uploads();
		$this->assertSame( 2, $antes );

		// Edição: sobe uma capa nova e o enviar() lança. A nova (solta) some; as ligadas ao evento ficam.
		add_filter(
			'agenda_maisblog_trava_obtida',
			static function ( $ok, $chave ) {
				if ( 0 === strpos( (string) $chave, 'evento_' ) ) {
					throw new \RuntimeException( 'boom' );
				}
				return $ok;
			},
			10,
			2
		);
		$this->assertNull( $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->arquivo() ], '?editar=' . $id ) );
		$this->assertStringContainsString( 'Não foi possível enviar o evento agora', $this->tela() );
		$this->assertSame( 2, $this->uploads() );
		$this->assertSame( $capa, (int) get_post_thumbnail_id( $id ) );
		$this->assertSame( $id, (int) get_post_field( 'post_parent', $capa ) );
		$this->assertSame( array_map( 'intval', $gal ), array_map( 'intval', (array) get_post_meta( $id, '_agenda_galeria', true ) ) );
		$this->assertSame( 'attachment', get_post_type( (int) $gal[0] ) );
	}

	public function test_clique_duplo_nao_duplica_o_evento(): void {
		$a = $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->arquivo() ] );
		$b = $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->arquivo() ] );
		$this->assertSame( $this->id_do_evento( (string) $a ), $this->id_do_evento( (string) $b ) );
		$this->assertSame( 1, $this->eventos() );
		$this->assertSame( 1, $this->uploads(), 'a imagem do reenvio é solta' );
	}

	// --- Saída: escape, formulário acessível ------------------------------------------------

	public function test_render_escapa_valores(): void {
		$x       = '"><script>alert(1)</script>';
		$valores = [
			'titulo' => $x, 'descricao' => '</textarea>' . $x, 'preco' => $x, 'link_ingresso' => $x, 'classificacao' => $x, 'instagram' => $x, 'site' => $x,
			'categoria' => $x, 'local_id' => $x, 'gratuito' => $x,
			'novo_local' => [ 'nome' => $x, 'rua' => $x, 'numero' => $x, 'complemento' => $x, 'bairro' => $x, 'cidade' => $x ],
			'regra' => [ 'tipo' => $x, 'data' => $x, 'hora_inicio' => $x, 'hora_fim' => $x, 'de' => $x, 'ate' => $x, 'datas' => [ [ 'data' => $x, 'hora_inicio' => $x, 'hora_fim' => $x ] ] ],
		];
		$erros = [ '_geral' => $x, 'titulo' => $x, 'descricao' => $x, 'categoria' => $x, 'local' => $x, 'regra' => $x, 'capa' => $x, 'galeria' => $x, 'preco' => $x, 'links' => $x ];
		$html  = EnvioVista::render( $valores, $erros, 0 );
		$this->assertStringNotContainsString( '<script>alert(1)</script>', $html );
		$this->assertStringContainsString( '&quot;&gt;&lt;script&gt;', $html );
		$this->assertStringNotContainsString( '</textarea><"', $html );
		// em modo edição também
		$this->assertStringNotContainsString( '<script>alert(1)</script>', EnvioVista::render( $valores, $erros, 5 ) );
	}

	public function test_render_escapa_o_titulo_na_confirmacao(): void {
		$html = EnvioVista::confirmacao( 'Show <script>alert(2)</script> & "Cia"' );
		$this->assertStringNotContainsString( '<script>alert(2)</script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert(2)', $html );
	}

	public function test_valores_digitados_voltam_escapados_apos_erro(): void {
		$this->postar( $this->agenda_valida( [ 'titulo' => '"><b>x</b>', 'descricao' => 'Linha <i>1</i>', 'categoria' => '' ] ), [], [ 'agenda_capa' => $this->arquivo() ] );
		$html = $this->tela();
		$this->assertStringContainsString( 'value="&quot;&gt;&lt;b&gt;x&lt;/b&gt;"', $html );
		$this->assertStringNotContainsString( '<b>x</b>', $html );
		$this->assertStringContainsString( 'Escolha a categoria', $html );
		$this->assertStringContainsString( 'role="alert"', $html );
	}

	public function test_render_inclui_editor_da_regra(): void {
		$html = $this->abrir();
		$this->assertStringContainsString( 'name="agenda[regra][tipo]"', $html );
		$this->assertStringContainsString( 'class="agenda-regra"', $html );
	}

	public function test_formulario_multipart_com_honeypot_e_rotulos(): void {
		$html = $this->abrir();
		$this->assertStringContainsString( 'enctype="multipart/form-data"', $html );
		$this->assertStringContainsString( 'method="post"', $html );
		$this->assertMatchesRegularExpression( '/<input[^>]*name="agenda_url_extra"[^>]*tabindex="-1"[^>]*autocomplete="off"|<input[^>]*tabindex="-1"[^>]*name="agenda_url_extra"[^>]*autocomplete="off"/', $html );
		$this->assertMatchesRegularExpression( '/class="agenda-form__isca"[^>]*aria-hidden="true"/', $html );
		$this->assertStringContainsString( 'name="agenda_enviar_nonce"', $html );
		$this->assertStringContainsString( 'name="agenda_capa"', $html );
		$this->assertStringContainsString( 'name="agenda_galeria[]"', $html );
		// todo controle visível (fora o honeypot) tem rótulo
		preg_match_all( '/<(?:input|select|textarea)\b[^>]*\sid="([^"]+)"[^>]*>/', $html, $m );
		$this->assertNotEmpty( $m[1] );
		foreach ( $m[1] as $id ) {
			$this->assertStringContainsString( 'for="' . $id . '"', $html, 'sem rótulo: ' . $id );
		}
		$this->assertStringContainsString( 'name="agenda[titulo]"', $html );
	}

	public function test_erro_de_campo_e_acessivel(): void {
		$this->postar( $this->agenda_valida( [ 'titulo' => '' ] ), [], [ 'agenda_capa' => $this->arquivo() ] );
		$html = $this->tela();
		$this->assertMatchesRegularExpression( '/id="agenda-titulo"[^>]*aria-describedby="agenda-erro-titulo"|aria-describedby="agenda-erro-titulo"[^>]*id="agenda-titulo"/', $html );
		$this->assertMatchesRegularExpression( '/id="agenda-erro-titulo"[^>]*role="alert"|role="alert"[^>]*id="agenda-erro-titulo"/', $html );
	}

	// --- Páginas --------------------------------------------------------------------------

	public function test_pagina_sem_cache_e_noindex(): void {
		$this->go_to( '/agenda/enviar/' );
		$antes = did_action( 'agenda_maisblog_sem_cache' );
		$this->despachar();
		$this->assertSame( $antes + 1, did_action( 'agenda_maisblog_sem_cache' ) );
		$robots = apply_filters( 'wp_robots', [ 'max-image-preview' => 'large' ] );
		$this->assertTrue( $robots['noindex'] );
		$this->assertTrue( $robots['nofollow'] );
	}

	public function test_visitante_vai_para_entrar_sem_processar_nada(): void {
		wp_set_current_user( 0 );
		$destino = $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->arquivo() ] );
		$this->assertStringContainsString( '/agenda/entrar/', (string) $destino );
		$this->assertSame( 0, $this->eventos() );
		$this->assertSame( 0, $this->uploads() );
	}

	public function test_script_opcional_so_na_tela_de_envio(): void {
		$this->go_to( '/agenda/enviar/' );
		Publico::enfileirar();
		$this->assertTrue( wp_script_is( 'agenda-maisblog-comunidade', 'enqueued' ) );
		wp_dequeue_script( 'agenda-maisblog-comunidade' );
		$this->go_to( '/agenda/entrar/' );
		Publico::enfileirar();
		$this->assertFalse( wp_script_is( 'agenda-maisblog-comunidade', 'enqueued' ) );
	}

	public function test_falha_do_enviar_depois_de_gravar_nao_apaga_a_capa_nova_do_evento(): void {
		$id    = $this->id_do_evento( (string) $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->arquivo() ] ) );
		$velha = (int) get_post_thumbnail_id( $id );
		// Edição com capa nova; a falha acontece DEPOIS de a capa nova ser gravada e ligada ao evento.
		add_action(
			'agenda_maisblog_envio_antes_de_ocorrencias',
			static function () {
				throw new \RuntimeException( 'boom' );
			}
		);
		$this->assertNull( $this->postar( $this->agenda_valida(), [], [ 'agenda_capa' => $this->arquivo() ], '?editar=' . $id ) );
		$this->assertStringContainsString( 'Não foi possível enviar o evento agora', $this->tela() );
		clean_post_cache( $id );
		$capa = (int) get_post_thumbnail_id( $id );
		$this->assertNotSame( $velha, $capa, 'a capa nova já está gravada no evento' );
		$this->assertSame( 'attachment', get_post_type( $capa ), 'a capa em uso não pode ser apagada pela tela' );
		$this->assertSame( $id, (int) get_post_field( 'post_parent', $capa ) );
		$this->assertFileExists( (string) get_attached_file( $capa ) );
	}

	public function test_local_nao_escolhido_pede_para_escolher_nao_para_cadastrar(): void {
		$this->assertNull( $this->postar( $this->agenda_valida( [ 'local_id' => '', 'novo_local' => [ 'nome' => '', 'rua' => '', 'numero' => '', 'complemento' => '', 'bairro' => '', 'cidade' => '' ] ] ), [], [ 'agenda_capa' => $this->arquivo() ] ) );
		$html = $this->tela();
		$this->assertStringContainsString( 'Escolha um local da lista ou cadastre um novo.', $html );
		$this->assertStringNotContainsString( 'Para um local novo, informe', $html );
		$this->assertSame( 0, $this->uploads() );
	}

	public function test_locais_mesclados_nao_gastam_vagas_do_limite_e_o_selecionado_sempre_aparece(): void {
		add_filter( 'agenda_maisblog_envio_max_locais', static fn() => 2 );
		foreach ( [ 'Aaa Mesclado 1', 'Aaa Mesclado 2', 'Aaa Mesclado 3' ] as $nome ) {
			$this->criar_local( $nome, 'nova-odessa', 'publish', [ '_agenda_mesclado_em' => $this->local ] );
		}
		$this->criar_local( 'Zeta 1', 'nova-odessa' );
		$this->criar_local( 'Zeta 2', 'nova-odessa' );
		$ultimo = $this->criar_local( 'Zeta 3', 'nova-odessa' );
		$html   = EnvioVista::render( [], [], 0 );
		$this->assertStringContainsString( 'Teatro Municipal', $html, 'os mesclados não ocupam as 2 vagas' );
		$this->assertStringContainsString( 'Zeta 1', $html );
		$this->assertStringNotContainsString( 'Aaa Mesclado', $html );
		$this->assertStringNotContainsString( 'Zeta 3', $html, 'além do limite' );
		$html = EnvioVista::render( [ 'local_id' => (string) $ultimo ], [], 5 );
		$this->assertMatchesRegularExpression( '/<option value="' . $ultimo . '" selected>Zeta 3/', $html, 'o local da edição aparece mesmo fora do limite' );
	}

	public function test_meus_eventos_mostra_em_breve_sem_listar(): void {
		add_filter( 'agenda_maisblog_contato_email', static fn() => 'fale@example.org' );
		$id = Fabrica::evento( [ 'status' => 'pending', 'titulo' => 'Meu Evento Listável' ] );
		wp_update_post( [ 'ID' => $id, 'post_author' => $this->org ] );
		update_post_meta( $id, '_agenda_origem', 'organizador' );
		$this->go_to( '/agenda/meus-eventos/' );
		$this->despachar();
		$html = Paginas::render( 'meus-eventos' );
		$this->assertStringContainsString( 'em breve', strtolower( $html ) );
		$this->assertStringContainsString( 'Precisa mudar, cancelar algo ou tem dúvida? Mande um e-mail para', $html );
		$this->assertStringContainsString( 'mailto:fale@example.org', $html );
		$this->assertStringNotContainsString( 'Meu Evento Listável', $html );
		$this->assertStringContainsString( Links::enviar(), $html ); // o caminho para enviar outro evento
	}

	public function test_em_breve_com_painel_avisa_e_oferece_sair(): void {
		wp_set_current_user( $this->org );
		$email = (string) wp_get_current_user()->user_email;
		$html  = EnvioVista::em_breve( true, '/wp-admin/post.php?post=5&action=edit' );
		$this->assertStringContainsString( 'agenda-form__aviso--info', $html );
		$this->assertStringContainsString( 'Você está conectado como organizador (' . $email . ')', $html );
		$this->assertStringContainsString( 'Sair e entrar na conta da equipe', $html );
		$this->assertLessThan( strpos( $html, 'Em breve' ), strpos( $html, 'agenda-form__aviso--info' ) );
		$this->assertTrue( 1 === preg_match( '/href="([^"]*)"[^>]*>Sair e entrar/', $html, $m ) );
		$href = html_entity_decode( $m[1] );
		$this->assertStringContainsString( 'action=logout', $href );
		parse_str( (string) wp_parse_url( $href, PHP_URL_QUERY ), $q );
		$this->assertSame( wp_login_url( admin_url( 'post.php?post=5&action=edit' ) ), $q['redirect_to'] ?? '' );
	}

	public function test_em_breve_com_painel_rejeita_destinos_externos(): void {
		wp_set_current_user( $this->org );
		foreach ( [ 'https://evil.example/x', '//evil.example', '/wp-admin//x', "/wp-admin/a\nb", '/wp-admin/' . str_repeat( 'a', 600 ), '' ] as $ir ) {
			$html = EnvioVista::em_breve( true, $ir );
			$this->assertTrue( 1 === preg_match( '/href="([^"]*)"[^>]*>Sair e entrar/', $html, $m ) );
			parse_str( (string) wp_parse_url( html_entity_decode( $m[1] ), PHP_URL_QUERY ), $q );
			$this->assertSame( wp_login_url( admin_url() ), $q['redirect_to'] ?? '', $ir );
			$this->assertStringNotContainsString( 'evil.example', $html );
		}
	}

	public function test_em_breve_sem_parametros_nao_mostra_aviso(): void {
		$this->assertStringNotContainsString( 'agenda-form__aviso--info', EnvioVista::em_breve() );
		$this->assertStringNotContainsString( 'Sair e entrar', EnvioVista::em_breve() );
	}

	public function test_conta_atual_vazia_deslogado_e_com_logout_logado(): void {
		wp_set_current_user( 0 );
		$this->assertSame( '', EnvioVista::conta_atual() );
		wp_set_current_user( $this->org );
		$email = (string) wp_get_current_user()->user_email;
		$html  = EnvioVista::conta_atual();
		$this->assertStringContainsString( '<p class="agenda-conta">', $html );
		$this->assertStringContainsString( '<strong>' . esc_html( $email ) . '</strong>', $html );
		$this->assertStringContainsString( esc_url( Links::meus_eventos() ), $html );
		$this->assertTrue( 1 === preg_match( '/href="([^"]*)">Sair/', $html, $m ) );
		parse_str( (string) wp_parse_url( html_entity_decode( $m[1] ), PHP_URL_QUERY ), $q );
		$this->assertStringContainsString( 'action=logout', html_entity_decode( $m[1] ) );
		$this->assertSame( home_url( '/agenda/' ), $q['redirect_to'] ?? '' );
	}

	public function test_conta_atual_escapa_email_hostil(): void {
		$id = $this->factory()->user->create();
		global $wpdb;
		$wpdb->update( $wpdb->users, [ 'user_email' => 'a"><script>@x.org' ], [ 'ID' => $id ] );
		clean_user_cache( $id );
		wp_set_current_user( $id );
		$html = EnvioVista::conta_atual();
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	public function test_formulario_tem_bloco_pago_com_aviso_da_taxa(): void {
		$html = EnvioVista::render( [], [], 0 );
		$this->assertStringContainsString( 'data-agenda-pago', $html );
		$this->assertStringContainsString( 'custa o valor de um ingresso inteira', $html );
		$this->assertStringContainsString( 'dados para pagamento', $html );
	}

	public function test_confirmacao_avisa_pagamento_so_quando_pago(): void {
		$this->assertStringContainsString( 'enviaremos por e-mail os dados para pagamento', EnvioVista::confirmacao( 'X', true ) );
		$this->assertStringNotContainsString( 'dados para pagamento', EnvioVista::confirmacao( 'X' ) );
	}
}
