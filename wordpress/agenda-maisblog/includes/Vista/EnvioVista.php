<?php
namespace MaisBlog\Agenda\Vista;

use MaisBlog\Agenda\Admin\EventoRegraCampos;
use MaisBlog\Agenda\Comunidade\Contato;
use MaisBlog\Agenda\Comunidade\Links;
use MaisBlog\Agenda\Tipos;

defined( 'ABSPATH' ) || exit;

/**
 * HTML de /agenda/enviar/ e /agenda/meus-eventos/ (marcação semântica, classes BEM `agenda-form*`, sem desenho).
 * Todo valor sai escapado. Funciona sem JavaScript: todos os campos (inclusive os do local novo e todos os blocos
 * da regra) estão no HTML; o script opcional só esconde o que não se aplica.
 *
 * Erros: chave do campo => mensagem (`_geral` fica no topo): titulo, descricao, categoria, local, regra, preco, links, capa, galeria.
 */
final class EnvioVista {

	/** Máximo de locais publicados listados no <select> (a busca por texto é do Plano 3). */
	private const MAX_LOCAIS = 500;

	public const CAMPOS_LOCAL_NOVO = [
		'nome'        => 'Nome do local',
		'rua'         => 'Rua',
		'numero'      => 'Número',
		'complemento' => 'Complemento (opcional)',
		'bairro'      => 'Bairro',
	];

	/**
	 * Formulário de envio/edição.
	 *
	 * @param array $valores    Valores a mostrar (mesmas chaves do POST `agenda[...]`).
	 * @param array $erros      Mensagens por campo.
	 * @param int   $evento_id  0 = evento novo; >0 = edição da própria submissão.
	 */
	public static function render( array $valores, array $erros, int $evento_id ): string {
		$edicao = $evento_id > 0;
		$v      = static fn( string $k ): string => isset( $valores[ $k ] ) && is_scalar( $valores[ $k ] ) ? (string) $valores[ $k ] : '';
		$novo   = isset( $valores['novo_local'] ) && is_array( $valores['novo_local'] ) ? $valores['novo_local'] : [];
		$nv     = static fn( string $k ): string => isset( $novo[ $k ] ) && is_scalar( $novo[ $k ] ) ? (string) $novo[ $k ] : '';
		$regra  = isset( $valores['regra'] ) && is_array( $valores['regra'] ) ? $valores['regra'] : [ 'tipo' => 'unico' ];
		$erro   = static fn( string $k ): string => isset( $erros[ $k ] ) && is_scalar( $erros[ $k ] ) && '' !== (string) $erros[ $k ]
			? '<p class="agenda-form__erro" id="agenda-erro-' . esc_attr( $k ) . '" role="alert">' . esc_html( (string) $erros[ $k ] ) . '</p>'
			: '';
		// aria-describedby só quando há erro naquele campo (o id existe).
		$desc   = static fn( string $k ): string => isset( $erros[ $k ] ) && is_scalar( $erros[ $k ] ) && '' !== (string) $erros[ $k ] ? ' aria-describedby="agenda-erro-' . esc_attr( $k ) . '"' : '';
		$gratuito = '' === $v( 'gratuito' ) ? '1' : ( filter_var( $v( 'gratuito' ), FILTER_VALIDATE_BOOLEAN ) ? '1' : '0' );
		$local_sel = $v( 'local_id' );
		$cidade_nl = $nv( 'cidade' );
		$caixa    = '' !== $v( 'pediu_patrocinio' ) && filter_var( $v( 'pediu_patrocinio' ), FILTER_VALIDATE_BOOLEAN );
		$motivo   = $edicao ? self::motivo_da_rejeicao( $evento_id ) : '';

		ob_start();
		?>
		<section class="agenda-form agenda-form--enviar">
			<h1 class="agenda-form__titulo"><?php echo $edicao ? esc_html__( 'Editar evento', 'agenda-maisblog' ) : esc_html__( 'Enviar evento', 'agenda-maisblog' ); ?></h1>
			<?php echo self::aviso( isset( $erros['_geral'] ) && is_scalar( $erros['_geral'] ) ? (string) $erros['_geral'] : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- aviso() escapa. ?>
			<?php if ( '' !== $motivo ) : ?>
				<div class="agenda-form__aviso agenda-form__aviso--rejeicao" role="note">
					<p><strong><?php esc_html_e( 'A equipe não aprovou este envio. Motivo:', 'agenda-maisblog' ); ?></strong></p>
					<p><?php echo esc_html( $motivo ); ?></p>
				</div>
			<?php endif; ?>
			<p class="agenda-form__ajuda agenda-form__intro"><?php esc_html_e( 'Divulgar na agenda do +blog é grátis. Preencha os dados abaixo: a equipe revisa antes de publicar e avisa você por e-mail.', 'agenda-maisblog' ); ?></p>
			<form class="agenda-form__form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( Links::enviar( $evento_id ) ); ?>">
				<input type="hidden" name="agenda_enviar_nonce" value="<?php echo esc_attr( wp_create_nonce( 'agenda_enviar' ) ); ?>">

				<fieldset class="agenda-form__grupo agenda-form__grupo--sobre">
				<legend><?php esc_html_e( 'Sobre o evento', 'agenda-maisblog' ); ?></legend>
				<div class="agenda-form__campo">
					<label class="agenda-form__rotulo" for="agenda-titulo"><?php esc_html_e( 'Nome do evento', 'agenda-maisblog' ); ?></label>
					<input class="agenda-form__entrada" type="text" id="agenda-titulo" name="agenda[titulo]" value="<?php echo esc_attr( $v( 'titulo' ) ); ?>" maxlength="120" required<?php echo $desc( 'titulo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>>
					<?php echo $erro( 'titulo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>
				</div>

				<div class="agenda-form__campo">
					<label class="agenda-form__rotulo" for="agenda-descricao"><?php esc_html_e( 'Descrição', 'agenda-maisblog' ); ?></label>
					<textarea class="agenda-form__entrada" id="agenda-descricao" name="agenda[descricao]" rows="6" maxlength="5000"<?php echo $desc( 'descricao' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>><?php echo esc_textarea( $v( 'descricao' ) ); ?></textarea>
					<?php echo $erro( 'descricao' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>
				</div>

				<div class="agenda-form__campo">
					<label class="agenda-form__rotulo" for="agenda-categoria"><?php esc_html_e( 'Categoria', 'agenda-maisblog' ); ?></label>
					<select class="agenda-form__entrada" id="agenda-categoria" name="agenda[categoria]" required<?php echo $desc( 'categoria' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>>
						<option value=""><?php esc_html_e( 'Escolha…', 'agenda-maisblog' ); ?></option>
						<?php foreach ( self::categorias() as $slug => $nome ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>"<?php echo $v( 'categoria' ) === $slug ? ' selected' : ''; ?>><?php echo esc_html( $nome ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php echo $erro( 'categoria' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>
				</div>
				</fieldset>

				<?php EventoRegraCampos::renderizar( $regra ); // imprime já escapado ?>
				<?php echo $erro( 'regra' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>

				<fieldset class="agenda-form__grupo agenda-form__grupo--local">
					<legend><?php esc_html_e( 'Onde acontece', 'agenda-maisblog' ); ?></legend>
					<div class="agenda-form__campo">
						<label class="agenda-form__rotulo" for="agenda-local"><?php esc_html_e( 'Local', 'agenda-maisblog' ); ?></label>
						<select class="agenda-form__entrada" id="agenda-local" name="agenda[local_id]" data-agenda-local<?php echo $desc( 'local' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>>
							<option value=""><?php esc_html_e( 'Escolha…', 'agenda-maisblog' ); ?></option>
							<?php foreach ( self::locais( ctype_digit( $local_sel ) ? (int) $local_sel : 0 ) as $local ) : ?>
								<option value="<?php echo esc_attr( (string) $local['id'] ); ?>"<?php echo $local_sel === (string) $local['id'] ? ' selected' : ''; ?>><?php echo esc_html( $local['nome'] . ( '' !== $local['cidade'] ? ' — ' . $local['cidade'] : '' ) ); ?></option>
							<?php endforeach; ?>
							<option value="novo"<?php echo 'novo' === $local_sel ? ' selected' : ''; ?>><?php esc_html_e( 'Outro local (cadastrar um novo)', 'agenda-maisblog' ); ?></option>
						</select>
						<?php echo $erro( 'local' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>
					</div>
					<fieldset class="agenda-form__grupo agenda-form__grupo--novo-local" data-agenda-novo-local>
						<legend><?php esc_html_e( 'Se o local não está na lista, informe os dados dele', 'agenda-maisblog' ); ?></legend>
						<?php foreach ( self::CAMPOS_LOCAL_NOVO as $campo => $rotulo ) : ?>
							<div class="agenda-form__campo">
								<label class="agenda-form__rotulo" for="agenda-novo-local-<?php echo esc_attr( $campo ); ?>"><?php echo esc_html( $rotulo ); ?></label>
								<input class="agenda-form__entrada" type="text" id="agenda-novo-local-<?php echo esc_attr( $campo ); ?>" name="agenda[novo_local][<?php echo esc_attr( $campo ); ?>]" value="<?php echo esc_attr( $nv( $campo ) ); ?>" maxlength="120">
							</div>
						<?php endforeach; ?>
						<div class="agenda-form__campo">
							<label class="agenda-form__rotulo" for="agenda-novo-local-cidade"><?php esc_html_e( 'Cidade', 'agenda-maisblog' ); ?></label>
							<select class="agenda-form__entrada" id="agenda-novo-local-cidade" name="agenda[novo_local][cidade]">
								<option value=""><?php esc_html_e( 'Escolha…', 'agenda-maisblog' ); ?></option>
								<?php foreach ( Tipos::CIDADES as $slug => $nome ) : ?>
									<option value="<?php echo esc_attr( $slug ); ?>"<?php echo $cidade_nl === $slug ? ' selected' : ''; ?>><?php echo esc_html( $nome ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					</fieldset>
				</fieldset>

				<fieldset class="agenda-form__grupo agenda-form__grupo--preco">
					<legend><?php esc_html_e( 'Entrada', 'agenda-maisblog' ); ?></legend>
					<div class="agenda-form__campo agenda-form__campo--caixa agenda-form__opcoes">
						<input type="radio" id="agenda-gratuito-sim" name="agenda[gratuito]" value="1"<?php echo '1' === $gratuito ? ' checked' : ''; ?>>
						<label for="agenda-gratuito-sim"><?php esc_html_e( 'Gratuito', 'agenda-maisblog' ); ?></label>
						<input type="radio" id="agenda-gratuito-nao" name="agenda[gratuito]" value="0"<?php echo '0' === $gratuito ? ' checked' : ''; ?>>
						<label for="agenda-gratuito-nao"><?php esc_html_e( 'Pago', 'agenda-maisblog' ); ?></label>
					</div>
					<div class="agenda-form__pago" data-agenda-pago>
					<div class="agenda-form__aviso agenda-form__aviso--info" role="note"><?php esc_html_e( 'Divulgar evento pago custa o valor de um ingresso inteira do próprio evento. Ex.: se a entrada custa R$ 40, a divulgação custa R$ 40. Enviamos por e-mail os dados para pagamento e o evento entra na agenda depois da confirmação.', 'agenda-maisblog' ); ?> <a href="<?php echo esc_url( Links::como_divulgar() ); ?>"><?php esc_html_e( 'Veja como funciona', 'agenda-maisblog' ); ?></a></div>
					<div class="agenda-form__linha">
					<div class="agenda-form__campo">
						<label class="agenda-form__rotulo" for="agenda-preco"><?php esc_html_e( 'Preço (se for pago)', 'agenda-maisblog' ); ?></label>
						<input class="agenda-form__entrada" type="text" id="agenda-preco" name="agenda[preco]" value="<?php echo esc_attr( $v( 'preco' ) ); ?>" maxlength="60"<?php echo $desc( 'preco' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>>
						<?php echo $erro( 'preco' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>
					</div>
					<div class="agenda-form__campo">
						<label class="agenda-form__rotulo" for="agenda-link-ingresso"><?php esc_html_e( 'Link para comprar o ingresso (opcional)', 'agenda-maisblog' ); ?></label>
						<input class="agenda-form__entrada" type="text" id="agenda-link-ingresso" name="agenda[link_ingresso]" value="<?php echo esc_attr( $v( 'link_ingresso' ) ); ?>" maxlength="300" inputmode="url"<?php echo $desc( 'links' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>>
					</div>
					</div>
					</div>
				</fieldset>

				<fieldset class="agenda-form__grupo agenda-form__grupo--mais">
				<legend><?php esc_html_e( 'Mais informações (opcional)', 'agenda-maisblog' ); ?></legend>
				<div class="agenda-form__campo">
					<label class="agenda-form__rotulo" for="agenda-classificacao"><?php esc_html_e( 'Classificação indicativa (opcional)', 'agenda-maisblog' ); ?></label>
					<input class="agenda-form__entrada" type="text" id="agenda-classificacao" name="agenda[classificacao]" value="<?php echo esc_attr( $v( 'classificacao' ) ); ?>" maxlength="30">
				</div>
				<div class="agenda-form__campo">
					<label class="agenda-form__rotulo" for="agenda-site"><?php esc_html_e( 'Site (opcional)', 'agenda-maisblog' ); ?></label>
					<input class="agenda-form__entrada" type="text" id="agenda-site" name="agenda[site]" value="<?php echo esc_attr( $v( 'site' ) ); ?>" maxlength="300" inputmode="url"<?php echo $desc( 'links' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>>
				</div>
				<div class="agenda-form__campo">
					<label class="agenda-form__rotulo" for="agenda-instagram"><?php esc_html_e( 'Instagram (opcional)', 'agenda-maisblog' ); ?></label>
					<input class="agenda-form__entrada" type="text" id="agenda-instagram" name="agenda[instagram]" value="<?php echo esc_attr( $v( 'instagram' ) ); ?>" maxlength="300"<?php echo $desc( 'links' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>>
					<?php echo $erro( 'links' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>
				</div>
				</fieldset>

				<fieldset class="agenda-form__grupo agenda-form__grupo--imagens">
				<legend><?php esc_html_e( 'Imagens', 'agenda-maisblog' ); ?></legend>
				<p class="agenda-form__ajuda"><?php esc_html_e( 'Pode ser o cartaz do evento, em pé ou deitado: a gente ajusta o enquadramento da capa. JPG, PNG ou WebP, até 5 MB cada.', 'agenda-maisblog' ); ?></p>
				<div class="agenda-form__campo">
					<label class="agenda-form__rotulo" for="agenda-capa"><?php echo $edicao ? esc_html__( 'Nova imagem de capa (deixe em branco para manter a atual)', 'agenda-maisblog' ) : esc_html__( 'Imagem de capa', 'agenda-maisblog' ); ?></label>
					<input class="agenda-form__entrada" type="file" id="agenda-capa" name="agenda_capa" accept="image/jpeg,image/png,image/webp"<?php echo $edicao ? '' : ' required'; ?><?php echo $desc( 'capa' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>>
					<?php echo $erro( 'capa' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>
				</div>
				<div class="agenda-form__campo">
					<label class="agenda-form__rotulo" for="agenda-galeria"><?php echo $edicao ? esc_html__( 'Novas imagens da galeria (até 4; substituem as atuais)', 'agenda-maisblog' ) : esc_html__( 'Imagens da galeria (opcional, até 4)', 'agenda-maisblog' ); ?></label>
					<input class="agenda-form__entrada" type="file" id="agenda-galeria" name="agenda_galeria[]" accept="image/jpeg,image/png,image/webp" multiple<?php echo $desc( 'galeria' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>>
					<?php echo $erro( 'galeria' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na closure. ?>
				</div>
				<?php if ( $edicao ) : ?>
					<div class="agenda-form__campo agenda-form__campo--caixa">
						<input type="checkbox" id="agenda-remover-galeria" name="agenda_remover_galeria" value="1">
						<label for="agenda-remover-galeria"><?php esc_html_e( 'Remover a galeria atual', 'agenda-maisblog' ); ?></label>
					</div>
				<?php endif; ?>
				</fieldset>

				<div class="agenda-form__campo agenda-form__campo--caixa">
					<input type="checkbox" id="agenda-patrocinio" name="agenda[pediu_patrocinio]" value="1"<?php echo $caixa ? ' checked' : ''; ?><?php echo $edicao ? ' disabled' : ''; ?>>
					<label for="agenda-patrocinio"><?php esc_html_e( 'Quero divulgar com patrocínio', 'agenda-maisblog' ); ?></label>
					<?php if ( $edicao ) : ?>
						<p class="agenda-form__ajuda"><?php esc_html_e( 'O pedido de patrocínio só pode ser feito no primeiro envio. Para mudar, fale com a equipe.', 'agenda-maisblog' ); ?></p>
					<?php endif; ?>
				</div>
				<?php if ( ! $edicao || $caixa ) : ?>
					<div class="agenda-form__patrocinio" data-agenda-patrocinio>
						<div class="agenda-form__aviso agenda-form__aviso--info" role="note"><?php esc_html_e( 'Patrocínio coloca seu evento em destaque no topo da agenda nos 30 dias antes do evento, até o dia dele: na sua cidade, pelo valor de 2 ingressos inteira; em toda a região, pelo valor de 3 ingressos inteira. Ex.: ingresso de R$ 40 → destaque na cidade R$ 80, na região R$ 120. Enviamos por e-mail os dados para pagamento e o destaque entra depois da confirmação.', 'agenda-maisblog' ); ?> <a href="<?php echo esc_url( Links::como_divulgar() ); ?>"><?php esc_html_e( 'Veja como funciona', 'agenda-maisblog' ); ?></a></div>
					</div>
				<?php endif; ?>

				<div class="agenda-form__isca" aria-hidden="true">
					<label for="agenda-url-extra"><?php esc_html_e( 'Não preencha este campo', 'agenda-maisblog' ); ?></label>
					<input type="text" id="agenda-url-extra" name="agenda_url_extra" value="" tabindex="-1" autocomplete="off">
				</div>

				<button class="agenda-form__botao" type="submit"><?php echo $edicao ? esc_html__( 'Salvar e reenviar', 'agenda-maisblog' ) : esc_html__( 'Enviar evento', 'agenda-maisblog' ); ?></button>
			</form>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/** Tela de confirmação depois do envio (título só quando o evento é do próprio visitante). */
	public static function confirmacao( string $titulo = '', bool $pago = false ): string {
		ob_start();
		?>
		<section class="agenda-form agenda-form--confirmacao">
			<h1 class="agenda-form__titulo"><?php esc_html_e( 'Recebemos seu evento!', 'agenda-maisblog' ); ?></h1>
			<?php if ( '' !== $titulo ) : ?>
				<p class="agenda-form__ajuda"><strong><?php echo esc_html( $titulo ); ?></strong></p>
			<?php endif; ?>
			<p class="agenda-form__ajuda"><?php esc_html_e( 'Ele será analisado pela nossa equipe. Você recebe um e-mail assim que houver uma decisão.', 'agenda-maisblog' ); ?></p>
			<?php if ( $pago ) : ?>
				<div class="agenda-form__aviso agenda-form__aviso--info" role="note"><?php esc_html_e( 'Como o evento é pago, enviaremos por e-mail os dados para pagamento (o valor de um ingresso inteira). O evento entra na agenda depois da confirmação do pagamento.', 'agenda-maisblog' ); ?></div>
			<?php endif; ?>
			<?php echo Contato::linha_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- linha_html() escapa. ?>
			<p class="agenda-form__ajuda"><a class="agenda-form__link" href="<?php echo esc_url( Links::enviar() ); ?>"><?php esc_html_e( 'Enviar outro evento', 'agenda-maisblog' ); ?></a></p>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/** Evento inexistente OU de outra pessoa: sempre a mesma resposta. */
	public static function nao_encontrado(): string {
		return '<section class="agenda-form agenda-form--aviso"><p class="agenda-form__aviso agenda-form__aviso--erro" role="alert">' . esc_html__( 'Evento não encontrado.', 'agenda-maisblog' ) . '</p>'
			. '<p class="agenda-form__ajuda"><a class="agenda-form__link" href="' . esc_url( Links::enviar() ) . '">' . esc_html__( 'Enviar um evento', 'agenda-maisblog' ) . '</a></p></section>';
	}

	/** Motivo da rejeição (decisão R5): só do próprio autor, só enquanto o evento está rejeitado; '' caso contrário. */
	private static function motivo_da_rejeicao( int $evento_id ): string {
		$post = get_post( $evento_id );
		if ( ! $post || 'agenda_evento' !== $post->post_type || 'agenda_rejeitado' !== $post->post_status
			|| (int) $post->post_author !== get_current_user_id() || get_current_user_id() <= 0 ) {
			return '';
		}
		return trim( (string) get_post_meta( $evento_id, '_agenda_motivo_rejeicao', true ) );
	}

	/** Conta sem permissão de enviar ($motivo: bloqueado | sem_permissao). */
	public static function indisponivel( string $motivo ): string {
		$msg = 'bloqueado' === $motivo
			? __( 'Seu cadastro está bloqueado e não pode enviar eventos.', 'agenda-maisblog' )
			: __( 'Esta conta não pode enviar eventos por aqui.', 'agenda-maisblog' );
		return '<section class="agenda-form agenda-form--aviso"><p class="agenda-form__aviso agenda-form__aviso--erro" role="alert">' . esc_html( $msg ) . '</p>' . Contato::linha_html() . '</section>';
	}

	/** /agenda/meus-eventos/ no MVP: só "em breve" e o contato (nenhuma lista). */
	public static function em_breve( bool $painel = false, string $ir = '' ): string {
		return '<section class="agenda-form agenda-form--meus-eventos"><h1 class="agenda-form__titulo">' . esc_html__( 'Meus eventos', 'agenda-maisblog' ) . '</h1>'
			. ( $painel ? self::aviso_painel( $ir ) : '' )
			. '<p class="agenda-form__ajuda">' . esc_html__( 'Em breve você poderá acompanhar seus eventos por aqui.', 'agenda-maisblog' ) . '</p>'
			. Contato::linha_html()
			. '<p class="agenda-form__ajuda"><a class="agenda-form__link" href="' . esc_url( Links::enviar() ) . '">' . esc_html__( 'Enviar um evento', 'agenda-maisblog' ) . '</a></p></section>';
	}

	/** "Conectado como ... · Meus eventos · Sair" (só logado; páginas da comunidade são nocache). */
	public static function conta_atual(): string {
		$u = wp_get_current_user();
		if ( ! $u->exists() ) {
			return '';
		}
		return '<p class="agenda-conta">' . esc_html__( 'Conectado como', 'agenda-maisblog' ) . ' <strong>' . esc_html( (string) $u->user_email ) . '</strong>'
			. ' · <a href="' . esc_url( Links::meus_eventos() ) . '">' . esc_html__( 'Meus eventos', 'agenda-maisblog' ) . '</a>'
			. ' · <a href="' . esc_url( wp_logout_url( home_url( '/agenda/' ) ) ) . '">' . esc_html__( 'Sair', 'agenda-maisblog' ) . '</a></p>';
	}

	/** Aviso de quem entrou no painel com conta de organizador: sair e entrar com a conta da equipe. */
	private static function aviso_painel( string $ir ): string {
		$admin = admin_url();
		if ( '' !== $ir && strlen( $ir ) <= 500 && str_starts_with( $ir, '/wp-admin/' ) && ! str_contains( $ir, '//' ) && ! preg_match( '/[\x00-\x1F\x7F]/', $ir ) ) {
			$admin = admin_url( substr( $ir, strlen( '/wp-admin/' ) ) );
		}
		$href  = wp_logout_url( wp_login_url( $admin ) );
		$atual = wp_get_current_user();
		$email = $atual->exists() ? (string) $atual->user_email : '';
		/* translators: %s: e-mail do usuário atual */
		$texto = sprintf( __( 'Você está conectado como organizador (%s). Para revisar eventos da equipe, saia e entre com sua conta do painel.', 'agenda-maisblog' ), $email );
		return '<div class="agenda-form__aviso agenda-form__aviso--info" role="note">' . esc_html( $texto )
			. '<a class="agenda-form__botao" href="' . esc_url( $href ) . '">' . esc_html__( 'Sair e entrar na conta da equipe', 'agenda-maisblog' ) . '</a></div>';
	}

	/** Aviso em linha (escapado). Vazio ⇒ nada. */
	private static function aviso( string $mensagem ): string {
		return '' === $mensagem ? '' : '<p class="agenda-form__aviso agenda-form__aviso--erro" role="alert">' . esc_html( $mensagem ) . '</p>';
	}

	/** @return array<string,string> slug => nome */
	private static function categorias(): array {
		$termos = get_terms( [ 'taxonomy' => 'agenda_categoria', 'hide_empty' => false ] );
		$saida  = [];
		foreach ( is_array( $termos ) ? $termos : [] as $t ) {
			$saida[ $t->slug ] = $t->name;
		}
		return $saida;
	}

	/**
	 * Locais publicados e não mesclados: só ID, nome e cidade (nunca rua, número ou CEP). Os mesclados saem na
	 * própria consulta (antes do limite); o local já escolhido (edição) entra sempre, mesmo além do limite.
	 *
	 * @param int $incluir Local que precisa estar na lista (0 = nenhum).
	 * @return array<int,array{id:int,nome:string,cidade:string}>
	 */
	private static function locais( int $incluir = 0 ): array {
		$limite = max( 1, (int) apply_filters( 'agenda_maisblog_envio_max_locais', self::MAX_LOCAIS ) );
		$ids    = get_posts(
			[
				'post_type'        => 'agenda_local',
				'post_status'      => 'publish',
				'numberposts'      => $limite,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'meta_query'       => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					[ 'key' => '_agenda_mesclado_em', 'compare' => 'NOT EXISTS' ],
					[ 'key' => '_agenda_mesclado_em', 'value' => [ '', '0' ], 'compare' => 'IN' ],
				],
			]
		);
		$ids = array_map( 'intval', $ids );
		if ( $incluir > 0 && ! in_array( $incluir, $ids, true ) && self::local_publico( $incluir ) ) {
			$ids[] = $incluir;
		}
		if ( ! $ids ) {
			return [];
		}
		_prime_post_caches( $ids, true, false ); // nomes e cidades sem uma consulta por local
		update_object_term_cache( $ids, 'agenda_local' );
		$saida = [];
		foreach ( $ids as $id ) {
			$cidades = get_the_terms( $id, 'agenda_cidade' );
			$saida[] = [
				'id'     => $id,
				'nome'   => (string) get_post_field( 'post_title', $id ),
				'cidade' => is_array( $cidades ) && $cidades ? (string) reset( $cidades )->name : '',
			];
		}
		return $saida;
	}

	private static function local_publico( int $id ): bool {
		return 'agenda_local' === get_post_type( $id ) && 'publish' === get_post_status( $id ) && (int) get_post_meta( $id, '_agenda_mesclado_em', true ) <= 0;
	}
}
