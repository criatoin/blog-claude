<?php
/**
 * Layout único dos e-mails da agenda (tabelas e estilos inline: Gmail e Outlook). Tudo que entra aqui
 * é escapado AQUI (nunca confie no chamador).
 *
 * @var string                              $titulo
 * @var string[]                            $paragrafos
 * @var array<string,string>                $linhas   rótulo => valor
 * @var string                              $imagem   URL (opcional)
 * @var array{texto:string,url:string}|null $botao
 * @var string                              $site
 * @var string                              $codigo   só dígitos (opcional)
 * @var string                              $previa   texto curto da pré-visualização (opcional)
 */

defined( 'ABSPATH' ) || exit;
$codigo = isset( $codigo ) ? (string) $codigo : '';
$previa = isset( $previa ) ? (string) $previa : '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?php echo esc_html( $titulo ); ?></title></head>
<body style="margin:0;padding:0;background:#F6F2FB;font-family:Arial,Helvetica,sans-serif;color:#232323;">
<?php if ( '' !== $previa ) : ?>
<div style="display:none;max-height:0;overflow:hidden;opacity:0;"><?php echo esc_html( $previa ); ?></div>
<?php endif; ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F6F2FB;">
<tr><td align="center" style="padding:16px;">
	<table role="presentation" class="agenda-email" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;">
		<tr><td align="center" style="background:#FF66C4;padding:22px 16px;border-radius:16px 16px 0 0;">
			<div style="font-family:Arial,Helvetica,sans-serif;font-size:28px;font-weight:bold;line-height:1.2;color:#ffffff;"><span style="color:#DCDF00;">+</span>blog</div>
			<div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#ffffff;margin-top:4px;">Agenda da região</div>
		</td></tr>
		<tr><td style="background:#ffffff;padding:28px;border-radius:0 0 16px 16px;">
			<?php if ( '' !== $imagem && '' !== esc_url( $imagem ) ) : ?>
				<img src="<?php echo esc_url( $imagem ); ?>" alt="" style="display:block;max-width:100%;height:auto;margin:0 0 16px;border-radius:12px;">
			<?php endif; ?>
			<h1 style="font-size:22px;line-height:1.3;margin:0 0 16px;color:#232323;"><?php echo esc_html( $titulo ); ?></h1>
			<?php foreach ( $paragrafos as $p ) : ?>
				<p style="font-size:15px;line-height:1.5;margin:0 0 12px;color:#232323;"><?php echo nl2br( esc_html( (string) $p ) ); ?></p>
			<?php endforeach; ?>
			<?php if ( '' !== $codigo ) : ?>
				<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:16px 0;">
					<tr><td align="center" style="border:2px dashed #5F1EB2;background:#F6F2FB;border-radius:12px;padding:18px 12px;">
						<div style="font-family:'Courier New',monospace;font-size:36px;font-weight:bold;letter-spacing:8px;color:#5F1EB2;"><?php echo esc_html( $codigo ); ?></div>
						<div style="font-size:13px;color:#6B6B6B;margin-top:8px;">Válido por 15 minutos</div>
					</td></tr>
				</table>
			<?php endif; ?>
			<?php if ( $linhas ) : ?>
				<table role="presentation" style="border-collapse:collapse;margin:0 0 16px;font-size:14px;">
					<?php foreach ( $linhas as $rotulo => $valor ) : ?>
						<tr>
							<td style="padding:2px 12px 2px 0;color:#6B6B6B;vertical-align:top;"><?php echo esc_html( (string) $rotulo ); ?></td>
							<td style="padding:2px 0;color:#232323;"><?php echo esc_html( (string) $valor ); ?></td>
						</tr>
					<?php endforeach; ?>
				</table>
			<?php endif; ?>
			<?php if ( $botao && '' !== esc_url( (string) $botao['url'] ) ) : ?>
				<p style="margin:20px 0 8px;"><a href="<?php echo esc_url( (string) $botao['url'] ); ?>" style="display:inline-block;background:#DCDF00;color:#1A1A1A;font-weight:bold;text-decoration:none;padding:14px 28px;border-radius:999px;font-size:15px;"><?php echo esc_html( (string) $botao['texto'] ); ?></a></p>
			<?php endif; ?>
		</td></tr>
		<tr><td align="center" style="padding:16px 8px;font-size:12px;line-height:1.5;color:#6B6B6B;">
			<a href="<?php echo esc_url( home_url( '/agenda/' ) ); ?>" style="color:#6B6B6B;text-decoration:underline;">+blog</a> &middot; Cultura e diversão em Americana, Santa Bárbara d'Oeste, Nova Odessa e Sumaré
		</td></tr>
	</table>
</td></tr>
</table>
</body>
</html>
