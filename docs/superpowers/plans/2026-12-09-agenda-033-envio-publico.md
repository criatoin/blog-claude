# Agenda 0.3.3: envio público mais amigável (09/12/2026)

Plano: Opus. Execução: Sonnet. Plugin: `wordpress/agenda-maisblog/`.

Pedidos do Danillo:
1. Botões no amarelo do +blog com texto preto.
2. Layout melhor na página de envio (e nas de entrar/código).
3. E-mail do código com layout melhor.
4. A capa não pode barrar quem envia imagem pequena ou cartaz em pé: o sistema ajusta sozinho.

## Já feito pelo Opus (não refazer, só conferir)

- `tests/TestUpload.php` tem testes novos: capa minúscula recusada; capa fora do formato vira 16:9 com largura de pelo menos 1200; capa 16:9 grande fica igual; a galeria nunca é enquadrada.
- `tests/TestEndurecimento.php`:
  - o teste `test_capa_rotacionada_e_medida_ja_girada` substituiu o antigo;
  - 600x150 girada fica 150x600 e é recusada;
  - 800x450 girada é aceita e sai 16:9.
- `includes/Comunidade/Upload.php`:
  - saíram `CAPA_MIN_W` e `CAPA_MIN_H`; entraram `CAPA_MIN_LADO = 200`, `CAPA_W_MIN = 1200`, `CAPA_W_MAX = 1920` e `ERRO_PEQUENA`;
  - o novo `enquadrar_capa()` (GD) roda depois do `save` e antes do sideload, e só quando é capa;
  - o arquivo usa CRLF.
- `includes/Comunidade/Envio.php`: quando uma imagem da galeria é promovida a capa, a conferência usa `min(w,h) < CAPA_MIN_LADO` e `Upload::ERRO_PEQUENA`.
- `includes/Vista/EnvioVista.php`:
  - o formulário está agrupado em fieldsets `.agenda-form__grupo`: `--sobre` (título, descrição, categoria), `--preco` com `.agenda-form__opcoes` (Gratuito/Pago) e `.agenda-form__linha` (preço + link), `--mais` (classificação, site, Instagram) e `--imagens` (com um parágrafo de ajuda);
  - o rótulo da capa agora é "Imagem de capa".
- CSS novo escrito em `C:\Users\Lenovo\AppData\Local\Temp\claude\s\498341140521\scratchpad\css.cjs`, ainda **não aplicado**:
  - substitui o bloco "Formulários da comunidade" até `.agenda-contato__link` e o bloco "Convite para o público";
  - preserva CRLF;
  - rode com `node <caminho>`.

## Tarefas para o Sonnet

### T1. Aplicar o CSS
1. Rode `node "C:/Users/Lenovo/AppData/Local/Temp/claude/s/498341140521/scratchpad/css.cjs"`.
2. Confira no arquivo:
   - `.agenda .agenda-form__botao` usa `var(--agenda-lima)` (#DCDF00) e `var(--agenda-sobre-lima)` (#1A1A1A);
   - o botão `.agenda__chamada .agenda__botao` também ficou amarelo.

### T2. E-mail com a cara do +blog (`templates/emails/layout.php` + `includes/Emails.php`)

**Emails.php:** em `enviar()`, aceite duas chaves opcionais novas no `$conteudo`:
- `codigo`: só dígitos; filtre com `preg_replace('/\D/','',...)` e limite a 8 caracteres.
- `previa`: texto curto, sem tags.

**Layout:** reescreva `layout.php` em tabelas, com estilos inline (compatível com Gmail e Outlook), escapando tudo no próprio template como hoje.
- Fundo #F6F2FB.
- Cabeçalho rosa #FF66C4 com o texto "+blog": o "+" em #DCDF00 e "blog" em branco, 28 px, negrito, Arial. Embaixo, "Agenda da região" em branco, 13 px.
- Cartão branco, cantos de 16 px, padding de 28 px.
- Título com 22 px, na cor #232323.
- Prévia (preheader): `<div style="display:none;max-height:0;overflow:hidden;opacity:0;">` com o texto da prévia, logo no início do `<body>`.
- Se houver `codigo`, mostre um bloco centralizado:
  - borda 2 px tracejada #5F1EB2, fundo #F6F2FB, cantos de 12 px;
  - dígitos com 36 px, negrito, `letter-spacing:8px`, cor #5F1EB2, fonte `'Courier New',monospace`;
  - legenda "Válido por 15 minutos" embaixo, 13 px, cor #6B6B6B.
- Botão: fundo #DCDF00, texto #1A1A1A, negrito, `border-radius:999px`, padding 14px 28px.
- Rodapé com 12 px, cor #6B6B6B: "+blog · Cultura e diversão em Americana, Santa Bárbara d'Oeste, Nova Odessa e Sumaré", com link para `home_url('/agenda/')`.

**`includes/Comunidade/Acesso.php`:** no e-mail do tipo `codigo`, use:
- `previa` = "Seu código de acesso: {codigo}". Os testes procuram `/acesso:\s*(\d{6})\b/` na mensagem, e a prévia é que garante isso. Não mude esse texto.
- `codigo` = o código;
- `paragrafos` = ["Use o código abaixo para entrar na agenda do +blog.", "Ele só pode ser usado uma vez. Se não foi você quem pediu, ignore este e-mail."]. Tire o parágrafo antigo que tinha o código.

**Testes:** confira se `tests/TestEmails.php` depende do HTML antigo e ajuste só o necessário. Acrescente um teste em TestEmails:
- `codigo` com letras e tags sai só com os dígitos;
- a prévia sai escapada.

### T3. Versão
`agenda-maisblog.php`: troque 0.3.2 por 0.3.3, no cabeçalho e na constante.

### T4. Testes
1. Em `wordpress/agenda-maisblog/`, rode `npx @wordpress/env start`.
2. Rode `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit`.
   - O Docker já está no ar. A suíte leva cerca de 11 minutos: rode em segundo plano e espere.
3. Tudo precisa passar. Se falhar, corrija a causa (systematic debugging) e não enfraqueça os testes do Opus.

### T5. Conferência visual local
1. Use Playwright com `channel:'chrome'`, em 375 px e em 1280 px.
2. Abra `/agenda/enviar/` logado no wp-env (localhost:8888, admin/password). O administrador cai no aviso "Esta conta não pode enviar eventos por aqui", então crie um usuário com o papel `agenda_organizador` e entre por cookie com `wp_set_auth_cookie` via wp-cli, ou outra forma equivalente.
3. Abra também `/agenda/entrar/` deslogado.
4. Salve as capturas no scratchpad.
5. Gere uma prévia do e-mail do código em HTML no scratchpad: renderize o layout com o wp-cli eval e capture com o Playwright.
6. Confira:
   - botão amarelo com texto preto;
   - cartões das seções;
   - Gratuito/Pago como botões de alternar;
   - nada estourando a largura em 375 px.

### T6. Publicar em produção (maisblog.com.br, via Novamira)
1. Gere o envio a partir de `C:\Users\Lenovo\AppData\Local\Temp\claude\s\498341140521\scratchpad\deploy032.cjs`: copie para `deploy033.cjs` e troque a lista de arquivos por todos os PHP, CSS e templates alterados desde o commit `27a6ad4`. Pegue a lista com `git diff --name-only 27a6ad4 -- wordpress/agenda-maisblog`, sem a pasta `tests/`.
2. Envie com `novamira --site maisblog.com.br run novamira/execute-php --input @deploy033.json --json --yes`.
3. Os SHA-1 devolvidos precisam bater com os locais.
4. Limpe o cache: `do_action('litespeed_purge_all')`, usando `purge.json` no scratchpad.
5. Confira por curl:
   - `/agenda/` responde 200 e o CSS novo carrega;
   - `/agenda/entrar/` responde 200;
   - `/agenda/enviar/` sem login responde 302 para `/entrar`.
6. Regras: não mexa em nenhum outro plugin, em configuração nem no `wp-config.php`. Não envie e-mail de verdade.

### T7. Commit local
Faça um commit só com os arquivos do plugin e este plano, terminando com `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Sem push.
- Não inclua `tokens.txt`, `.gitignore`, `assets/instagram/` nem a imagem .jpg da raiz.

## Relatório esperado
Traga:
- o resultado dos testes (número);
- os caminhos das capturas;
- os SHA-1 do deploy e as conferências por curl;
- o hash do commit;
- qualquer desvio do plano, com o motivo.
