# Agenda 0.3.4: contato só por e-mail e aviso para quem entra no painel como organizador (09/12/2026)

Plano: Opus. Execução: Sonnet. Plugin: `wordpress/agenda-maisblog/`. Versão atual: 0.3.3 (commit `8b5c13c`).

## Problema 1: o contato mostra WhatsApp, e o Danillo quer só e-mail

**Hoje:** `includes/Comunidade/Contato.php` monta a frase "Precisa cancelar ou mudar algo? Fale com a gente:" e põe o WhatsApp no lugar do e-mail sempre que o WhatsApp está configurado. Em produção ele está configurado (11911440730). A frase aparece:
- na confirmação do envio;
- em "Meus eventos" e na tela de conta indisponível (`EnvioVista`);
- nos e-mails de recebido e de aprovado (`Emails.php` linhas 131 e 169).

**O que fazer:**
1. Em `Contato::linha()` e `Contato::linha_html()`, use **só o e-mail**. Não mostre o WhatsApp em nenhuma situação.
2. Nova frase: "Precisa mudar ou cancelar algo? Mande um e-mail para {email}."
   - Na versão HTML, o e-mail vira link `mailto:` com a classe `agenda-contato__link`.
   - Sem e-mail válido: "Precisa mudar ou cancelar algo? Responda ao e-mail que você recebeu da gente." (sem link).
3. Deixe o método `whatsapp()` e o campo de WhatsApp nas Configurações como estão, porque `TestConfiguracoes` usa esses dois. Atualize só o docblock da classe, dizendo que o WhatsApp não é exibido ao público.
4. Testes:
   - Atualize `tests/TestContato.php` e os outros testes que esperem a frase antiga ou o `wa.me`. Para achar, use `grep -rn "Fale com a gente\|wa.me\|WhatsApp" tests`.
   - O comportamento novo precisa ficar coberto: com WhatsApp **e** e-mail configurados, a saída tem o e-mail e não tem "WhatsApp" nem "wa.me".
   - Não enfraqueça os testes de escape.

## Problema 2: o link "Revisar evento" do e-mail caiu em "Meus eventos"

**Causa:** naquele navegador o Danillo estava logado como **organizador**, a conta criada pelo código de acesso quando ele testou o envio. `Organizador::bloquear_painel()` (`includes/Comunidade/Organizador.php`, por volta da linha 247) manda o organizador que abre o painel para "Meus eventos" sem explicar nada. Isso vai acontecer com curadores que testarem o envio no mesmo navegador.

**O que fazer:**
1. Em `bloquear_painel()`, monte o endereço de volta com o caminho pedido:
   - pegue `$_SERVER['REQUEST_URI']` com `wp_unslash`;
   - valide com `wp_validate_redirect( home_url( $uri ), admin_url() )`.
2. Redirecione para `Links::meus_eventos( [ 'painel' => '1', 'ir' => <caminho relativo validado> ] )`.
   - Se a validação falhar, use só `[ 'painel' => '1' ]`.
   - Para obter o caminho relativo, use `wp_parse_url` e aceite só caminhos dentro de `/wp-admin/`.
3. Em `EnvioVista::em_breve()`, acrescente um parâmetro opcional `bool $painel = false, string $ir = ''`.
   - Com `$painel` verdadeiro, mostre **antes** do texto "Em breve" um aviso (`<div class="agenda-form__aviso agenda-form__aviso--info" role="note">`):
     - "Você está conectado como organizador ({e-mail do usuário atual}). Para revisar eventos da equipe, saia e entre com sua conta do painel."
     - Logo depois, um botão `<a class="agenda-form__botao" href="...">Sair e entrar na conta da equipe</a>`.
   - O href é `wp_logout_url( wp_login_url( admin_url( $ir_validado ) ) )`. Com `$ir` vazio ou inválido, use `admin_url()`.
   - Revalide `$ir` aqui: precisa começar com `/wp-admin/` (ou com o caminho de admin do site), sem `//`, sem caracteres de controle e com no máximo 500 caracteres.
   - Tudo escapado: `esc_html` no e-mail e `esc_url` no link.
4. `includes/Comunidade/EnvioTela.php` (por volta da linha 306) chama `em_breve()`:
   - leia `$_GET['painel']`, que vale só para `'1'`;
   - leia `$_GET['ir']` com `sanitize_text_field( wp_unslash() )`;
   - repasse os dois.
5. CSS em `assets/agenda.css`:
   - `.agenda-form__aviso--info`: borda esquerda e texto na cor `var(--agenda-roxo)`, fundo `var(--agenda-fundo-suave)`;
   - o botão dentro do aviso ocupa a largura toda com `margin-top: 12px`.
6. Testes, em `tests/TestOrganizador.php` ou na classe de teste de meus-eventos que já existir:
   - organizador puro que abre `wp-admin/post.php?post=5&action=edit` é redirecionado para meus-eventos com `painel=1` e `ir=/wp-admin/post.php?post=5&action=edit` (codificado);
   - `em_breve(true, '/wp-admin/post.php?post=5&action=edit')` contém o aviso e um link de logout cujo `redirect_to` aponta para o wp-login com o `post.php`;
   - `em_breve(true, 'https://evil.example/x')` e `em_breve(true, '//evil.example')` caem em `admin_url()`;
   - `em_breve()` sem parâmetros continua igual ao de antes.
   - Para testar o redirect, veja como os testes existentes de `bloquear_painel` fazem; deve haver captura de `wp_redirect` ou uma exceção.

## Comum
1. Versão: troque 0.3.3 por 0.3.4 em `agenda-maisblog.php`, no cabeçalho e na constante.
2. Testes:
   - primeiro só as classes afetadas, com `--filter`;
   - depois a suíte completa: em `wordpress/agenda-maisblog/`, rode `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit`, em segundo plano (cerca de 11 minutos). O Docker já está no ar.
   - Tudo precisa passar, e a suíte completa precisa rodar **depois** da última mudança.
3. Deploy, como na 0.3.3:
   - copie `C:\Users\Lenovo\AppData\Local\Temp\claude\s\498341140521\scratchpad\deploy033.cjs` para `deploy034.cjs`;
   - os arquivos são os de `git diff --name-only 8b5c13c -- wordpress/agenda-maisblog`, sem `tests/`;
   - envie com `novamira --site maisblog.com.br run novamira/execute-php --input @deploy034.json --json --yes`;
   - os SHA-1 precisam bater;
   - limpe o cache com `purge.json`.
4. Conferência em produção por curl:
   - `/agenda/`, `/agenda/entrar/` e `/agenda/meus-eventos/` sem login respondem 200 ou o 302 esperado para entrar;
   - o HTML público não pode conter "wa.me".
   - Não envie e-mail real e não altere opções do site. A opção de WhatsApp fica gravada, só não é exibida.
5. Commit local só dos arquivos do plugin e deste plano. Sem push. Não inclua `tokens.txt`, `.gitignore`, `assets/instagram/` nem o .jpg da raiz.

## Relatório
Traga:
- o resultado da suíte completa (número);
- os SHA-1 conferidos;
- o resultado dos curl;
- o hash do commit;
- os desvios, com o motivo.

## Problema 3 (acrescentado durante a execução): o usuário não vê que está conectado

**Hoje:** o organizador não vê a barra do WordPress (`Organizador::sem_barra`), e nenhuma tela da comunidade mostra quem está conectado nem tem como sair.

**O que fazer:**
1. Crie `EnvioVista::conta_atual(): string`.
   - Só para usuário logado. Deslogado, retorna `''`.
   - O HTML é `<p class="agenda-conta">`, com:
     - "Conectado como <strong>{e-mail}</strong>" (use `esc_html` no `user_email`);
     - o link "Meus eventos" (`Links::meus_eventos()`);
     - o link "Sair" (`wp_logout_url( home_url( '/agenda/' ) )`, com `esc_url`).
     - Os links são separados por " · ".
2. Mostre isso no topo de todas as páginas da comunidade (`/agenda/entrar/`, `/agenda/enviar/`, `/agenda/meus-eventos/`), antes do `<section>`.
   - O ponto único é `templates/comunidade.php` (antes do `Paginas::render`) ou `Paginas::render()`. Escolha o que for mais simples de testar.
   - Essas páginas já são `nocache`, então não há risco de cache servir a conta de uma pessoa para outra.
   - **Não** coloque na lista `/agenda/` nem na página do evento: elas ficam em cache público (LiteSpeed), e a conta de um usuário apareceria para outros.
3. CSS de `.agenda-conta`:
   - centralizado, com `max-width` igual ao do formulário da página;
   - fonte de .875rem, cor `var(--agenda-mudo)`;
   - links em `var(--agenda-roxo)` com peso 600;
   - `margin: var(--agenda-esp-4) auto 0`.
4. Testes:
   - deslogado: string vazia;
   - logado: contém o e-mail escapado e um link de logout com `redirect_to` para `/agenda/`;
   - o e-mail hostil `a"><script>@x.org` sai escapado.

## Problema 4 (acrescentado durante a execução): evento pago — campos só quando "Pago" e aviso da taxa

**Pedido do Danillo:** os campos de preço só aparecem quando a pessoa clica em "Pago". Evento pago precisa avisar que a divulgação custa o valor de um ingresso inteira do evento. Na confirmação e no e-mail de recebido: "se for aprovado, enviaremos os dados para pagamento". Por enquanto **só textos e interface**: o fluxo de aprovação e de publicação continua igual, e a cobrança é feita por fora.

**O que fazer:**
1. `EnvioVista::render()`, fieldset `--preco`:
   - Envolva o aviso e a `.agenda-form__linha` (preço + link) num `<div class="agenda-form__pago" data-agenda-pago>`.
   - Dentro dele, antes dos campos, ponha o aviso `<div class="agenda-form__aviso agenda-form__aviso--info" role="note">` com este texto: "Divulgar evento pago custa o valor de um ingresso inteira do próprio evento. Exemplo: se a entrada custa R$ 40, a divulgação custa R$ 40. Se o evento for aprovado, enviamos por e-mail os dados para pagamento."
   - A classe `--info` também é criada no Problema 2; reaproveite.
   - **Sem JavaScript**, tudo continua visível.
2. `assets/comunidade.js`, no mesmo padrão do bloco de local novo:
   - esconda `[data-agenda-pago]` (atributo `hidden`) quando o rádio `#agenda-gratuito-sim` estiver marcado;
   - mostre quando `#agenda-gratuito-nao` for marcado;
   - aplique ao carregar e no `change`.
   - Ao esconder, **não** apague os valores digitados. O servidor já trata preço de evento gratuito como hoje; confira em `Envio.php`/`EventoDados` e não mude essa regra.
3. A confirmação (`EnvioVista::confirmacao`) ganha um parâmetro `bool $pago = false`:
   - com `$pago` verdadeiro, mostre o aviso `--info`: "Como o evento é pago, se ele for aprovado enviaremos por e-mail os dados para pagamento (o valor de um ingresso inteira)."
   - Quem chama (`EnvioTela`, tela `?enviado=ID`) lê `_agenda_gratuito` do evento **só se o evento for do usuário atual**, a mesma condição que já decide mostrar o título, e repassa o resultado.
4. E-mail de recebido para o organizador (`Emails.php`, por volta da linha 131): se o evento não for gratuito, acrescente o parágrafo "Como o evento é pago, se ele for aprovado enviaremos os dados para pagamento (o valor de um ingresso inteira)." antes da linha de contato.
5. CSS: a regra `.agenda-form__pago[hidden] { display: none; }`.
6. Testes:
   - o formulário contém `data-agenda-pago` e o texto da taxa;
   - `confirmacao('X', true)` contém o aviso de pagamento e `confirmacao('X')` não contém;
   - o e-mail de recebido de evento pago contém "dados para pagamento" e o de evento gratuito não contém.

## Problema 5 (acrescentado durante a execução): página "Como divulgar" e explicação do patrocínio

**Pedido do Danillo:** uma página que explique os valores e, no formulário, ao marcar "Quero divulgar com patrocínio", as informações que faltam. Regras dele, use exatamente estes valores:
- Evento gratuito: a divulgação é grátis.
- Evento pago: o valor de 1 ingresso inteira do próprio evento.
- Patrocínio na cidade: o valor de 2 ingressos inteira, com destaque no topo da agenda quando a pessoa vê aquela cidade.
- Patrocínio na região toda: o valor de 3 ingressos inteira, com destaque no topo da agenda em todas as cidades.

A interpretação de "destaque na página inicial" como topo da agenda vem da decisão 16 da especificação: o destaque fica só na agenda, e a home do +blog não muda. Não mexa na home.

**O que fazer:**
1. Página pública **`/agenda/como-divulgar/`**, criada pelo plugin, no mesmo padrão das rotas da agenda (`Publico::registrar_rotas`).
   - Antes de criar, confira que `como-divulgar` não colide com as cidades (`Tipos::CIDADES`) nem com as rotas de evento e de local. Se colidir, escolha outro nome e registre o desvio.
   - Ela usa o layout da agenda, com cabeçalho e rodapé do tema, e pode ficar em cache. É conteúdo estático, então marque com a tag `agenda`, como a lista.
   - Conteúdo, com marcação semântica e classes BEM `agenda-divulgar__*`:
     - título "Como divulgar seu evento na agenda do +blog";
     - os 4 itens acima em cartões, com destaque visual no valor;
     - um parágrafo "Como funciona", com estes passos:
       1. Envie o evento pelo formulário.
       2. A equipe revisa.
       3. Para evento pago ou patrocínio, se aprovado, enviamos por e-mail os dados para pagamento.
       4. O valor é sempre o de ingressos inteira do próprio evento.
     - o botão amarelo "Divulgar meu evento", que leva para `Links::enviar()`;
     - a linha de contato (`Contato::linha_html()`, que agora usa só o e-mail).
   - `<title>` e meta description adequados: veja como a lista faz no `Seo.php`, se houver um gancho; se não houver, só o `<title>` pelo filtro `document_title_parts`.
   - Crie `Links::como_divulgar()`. Nenhum outro lugar monta essa URL à mão.
2. Formulário (`EnvioVista::render`), na caixa "Quero divulgar com patrocínio":
   - logo depois da caixa, ponha `<div class="agenda-form__patrocinio" data-agenda-patrocinio>` com o aviso `--info`: "Patrocínio coloca seu evento em destaque no topo da agenda: na sua cidade, pelo valor de 2 ingressos inteira; em toda a região, pelo valor de 3 ingressos inteira. Se aprovado, enviamos por e-mail os dados para pagamento." e o link "Veja como funciona" para `Links::como_divulgar()`;
   - em `comunidade.js`: mostre quando a caixa estiver marcada e esconda quando não estiver; sem JavaScript, fica visível;
   - na edição, a caixa fica desabilitada: mostre o bloco só se ela já estiver marcada.
3. O aviso de evento pago do Problema 4 ganha ao final o link "Veja como funciona", para `Links::como_divulgar()`.
4. A faixa "Vai rolar um evento na região?" da lista (`ListaVista::chamada`) ganha um link discreto "Como funciona", para `Links::como_divulgar()`, ao lado do botão. Ele não substitui o botão.
5. Produção: a rota é nova, então depois do deploy rode no site, com novamira execute-php:
   - `flush_rewrite_rules( false )`, a mesma operação feita na instalação e restrita às regras de URL;
   - depois, a limpeza do cache LiteSpeed.
   - Confira `/agenda/como-divulgar/` (precisa responder 200) e que `/agenda/`, `/agenda/americana/` e um evento ou local existente continuam respondendo como antes.
6. Testes:
   - a rota resolve e renderiza os 4 valores e o link para enviar;
   - `Links::como_divulgar()` termina em `/agenda/como-divulgar/`;
   - o formulário tem `data-agenda-patrocinio` e o link;
   - a chamada da lista tem o link;
   - as rotas antigas não regrediram. Os testes existentes de rotas precisam continuar passando.
