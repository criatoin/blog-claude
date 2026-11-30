<?php
/**
 * Layout único dos e-mails da agenda. Tudo que entra aqui é escapado AQUI (nunca confie no chamador).
 *
 * @var string                              $titulo
 * @var string[]                            $paragrafos
 * @var array<string,string>                $linhas   rótulo => valor
 * @var string                              $imagem   URL (opcional)
 * @var array{texto:string,url:string}|null $botao
 * @var string                              $site
 */

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:16px;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<div class="agenda-email" style="max-width:560px;margin:0 auto;background:#ffffff;padding:24px;border-radius:8px;">
	<?php if ( '' !== $imagem && '' !== esc_url( $imagem ) ) : ?>
		<img src="<?php echo esc_url( $imagem ); ?>" alt="" style="display:block;max-width:100%;height:auto;margin:0 0 16px;border-radius:6px;">
	<?php endif; ?>
	<h1 style="font-size:20px;line-height:1.3;margin:0 0 16px;"><?php echo esc_html( $titulo ); ?></h1>
	<?php foreach ( $paragrafos as $p ) : ?>
		<p style="font-size:15px;line-height:1.5;margin:0 0 12px;"><?php echo nl2br( esc_html( (string) $p ) ); ?></p>
	<?php endforeach; ?>
	<?php if ( $linhas ) : ?>
		<table role="presentation" style="border-collapse:collapse;margin:0 0 16px;font-size:14px;">
			<?php foreach ( $linhas as $rotulo => $valor ) : ?>
				<tr>
					<td style="padding:2px 12px 2px 0;color:#6b7280;vertical-align:top;"><?php echo esc_html( (string) $rotulo ); ?></td>
					<td style="padding:2px 0;"><?php echo esc_html( (string) $valor ); ?></td>
				</tr>
			<?php endforeach; ?>
		</table>
	<?php endif; ?>
	<?php if ( $botao && '' !== esc_url( (string) $botao['url'] ) ) : ?>
		<p style="margin:20px 0 8px;"><a href="<?php echo esc_url( (string) $botao['url'] ); ?>" style="display:inline-block;background:#111827;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;font-size:15px;"><?php echo esc_html( (string) $botao['texto'] ); ?></a></p>
	<?php endif; ?>
	<p style="font-size:12px;color:#6b7280;margin:24px 0 0;"><?php echo esc_html( $site ); ?></p>
</div>
</body>
</html>
