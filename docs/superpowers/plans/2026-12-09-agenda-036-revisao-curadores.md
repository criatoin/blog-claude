# Agenda 0.3.6: tela de revisão para curadores e acabamento da página "Como divulgar" (09/12/2026)

Plano: Opus. Execução: Sonnet. Plugin: `wordpress/agenda-maisblog/`. A base é o commit da 0.3.5 (`d746fae`).
O executor pode carregar a skill `frontend-design:frontend-design`. A identidade é a do +blog:
- rosa `--agenda-rosa` #FF66C4;
- amarelo `--agenda-lima` #DCDF00, sempre com texto preto;
- roxo `--agenda-roxo` #5F1EB2.

No painel (wp-admin), use cores próprias no CSS de admin do plugin, porque as variáveis do `agenda.css` não carregam lá.

## Contexto (pedido do Danillo)
- Os curadores não conhecem o editor do WordPress. A tela de edição do evento é poluída: AIOSEO, LiteSpeed, Schema, o "Assistente de escrita" e o editor de texto, e não há um botão "Aprovar" claro.
- Ele quer uma tela simples que mostre o evento **como vai aparecer no site**, deixe claro o que conferir e tenha botões grandes de **Aprovar** e **Recusar**.
- O que já existe e deve ser **reaproveitado, não duplicado**:
  - `Curadoria::situacao()`, `Curadoria::aprovar()` e `Curadoria::rejeitar()`, com trava, versão e e-mails;
  - `ListaPendentes::url_aprovar( $id, $liberar )`, que é um GET com nonce para o admin-post;
  - `ListaPendentes::url_rejeitar( $id )`, que abre a tela de motivo `RejeitarVista`;
  - as ações de linha "Aprovar", "Aprovar e liberar" (só o dono) e "Rejeitar" na lista de pendentes.
- Regras que continuam valendo:
  - evento restrito (pago ou com pedido de patrocínio) só para o dono (`Patrocinio::pode_ver`); outro curador recebe "Item não encontrado";
  - curador nunca exclui evento.

## T1. Tela "Revisar evento" (nova página oculta do painel)
- Registre-a como submenu oculto, no padrão da `tela_rejeitar` em `ListaPendentes`:
  - `admin.php?page=agenda-revisar&evento=ID`;
  - capability `agenda_curar`;
  - checagem `Curadoria::situacao()`; se der erro, mostre a mensagem dele e o link "Voltar para a fila".
- Crie `Links::revisar( int $id )`. Nenhum outro lugar monta essa URL à mão.
- Conteúdo, num layout de duas colunas no desktop (uma no celular):
  1. **Coluna principal: a prévia como no site.**
     - A capa grande em 16:9.
     - O título.
     - O bloco de data com o horário e as datas: para série ou avulsas, liste as próximas 5 com "e mais N".
     - O local, com o endereço; se o local for novo, mostre o selo "Local novo — será aprovado junto".
     - A cidade, a categoria e a entrada (Gratuito, ou Pago com o preço).
     - Os links (ingresso, site, Instagram) clicáveis, abrindo em aba nova com `rel="noopener noreferrer"`.
     - A classificação e a descrição com quebras de linha.
     - A galeria em miniaturas.
     - Reaproveite o que der dos dados de `Consulta`/`EventoVista`, mas renderize dentro do admin: não inclua o template público inteiro.
  2. **Coluna lateral, fixa no desktop:**
     - "Enviado por": nome, e-mail, WhatsApp e cidade do organizador, para quem tem permissão de ver (veja o que `EventoMetaboxVista` já mostra e siga a mesma regra), mais a data do envio.
     - Se o evento for pago ou tiver pedido de patrocínio, um alerta amarelo: "Evento pago / pediu patrocínio: depois de aprovar, envie os dados para pagamento por e-mail." Esses eventos só aparecem para o dono.
     - **"O que conferir"**, com 5 itens só informativos, sem checkbox obrigatória:
       - a data e o horário fazem sentido;
       - o local existe e é na região;
       - a imagem não tem conteúdo impróprio;
       - a descrição não é propaganda enganosa nem tem dados pessoais de terceiros;
       - os links abrem o site certo.
     - Botões grandes:
       - **"Aprovar e publicar"**: verde #1E7F4F, texto branco, largura total, com o href de `ListaPendentes::url_aprovar($id)`;
       - para o dono, quando houver pedido de patrocínio, **"Aprovar e liberar"** (a mesma URL com `liberar`), no estilo secundário;
       - **"Recusar (com motivo)"**: contorno vermelho, com o href de `url_rejeitar`;
       - **"Editar dados antes de aprovar"**: link simples para `post.php?post=ID&action=edit`;
       - "Voltar para a fila".
     - Confirmação JS leve no "Aprovar": `confirm('Publicar este evento na agenda?')`. Sem JS, o link segue normal.
- **Depois de aprovar ou recusar:** os handlers hoje voltam para `Links::pendentes()`, e isso fica como está. O aviso de sucesso já existe.
- CSS em um arquivo novo `assets/revisar.css`, carregado só nessa tela. Se precisar de JS, `assets/revisar.js` (só o `confirm`).

## T2. Caminhos que levam à revisão
- **Lista de pendentes:** o título do evento e uma nova ação de linha **"Revisar"**, posta primeiro, levam a `Links::revisar($id)`.
  - Mantenha "Aprovar" e "Rejeitar" na linha, para quem já está acostumado.
  - Para filtrar o título só para evento `pending`, use `get_edit_post_link` apenas nessa tela: filtro `get_edit_post_link` restrito a `agenda_evento` + `pending` + `current_user_can('agenda_curar')` + contexto da tela `edit-agenda_evento`.
  - **Não** mude o link de edição em outros contextos.
- **E-mail "Revisar evento"** para os curadores (`Emails.php`, os botões que hoje usam `Links::editar_no_painel`): para evento `pending`, aponte para `Links::revisar($id)`.
  - Atualize os testes de e-mail que conferem a URL.
- **No editor clássico do evento pendente:** no topo do metabox "Dados do evento", uma faixa "Este evento está aguardando revisão" com o botão **"Abrir tela de revisão"**.

## T3. Editor do evento mais limpo para curadores
- Só na tela de edição de `agenda_evento` e só para quem **não** é o dono (`! Patrocinio::e_dono()`), remova as metaboxes que não são do plugin nem essenciais.
  - Use uma lista **de permitidas**, porque é robusta a plugins novos: no `add_meta_boxes_agenda_evento` com prioridade `PHP_INT_MAX`, percorra `$wp_meta_boxes['agenda_evento']` e remova tudo que não estiver nela.
  - Permitidas: `submitdiv`, `postimagediv`, as metaboxes do próprio plugin (procure os IDs com `grep add_meta_box includes`) e as taxonomias do plugin se forem metaboxes.
  - A metabox do AIOSEO também é removida: o SEO do evento é automático (`Seo.php`).
  - Isso é código do plugin agindo só na tela do próprio tipo de post. Não altere nenhuma configuração dos outros plugins.
- Ainda para não-donos: esconda o editor de texto grande? **Não.** A descrição vive nele (`post_content`). Apenas aplique `post_type_supports` mínimo se já for o caso, sem mudar nada.
- Antes de remover, o AIOSEO e o "Schema & Structured Data" podem adicionar caixas por outros caminhos (`edit_form_after_title`, `admin_footer`). Confira o que sobrar.
- Teste: com um usuário curador, depois do `do_action('add_meta_boxes_agenda_evento', $post)`, `$wp_meta_boxes` só tem as permitidas. Simule uma metabox de terceiros `aioseo-settings` e confirme que ela some para o curador e continua para o dono.

## T4. Página "Como divulgar": acabamento (`Vista/DivulgarVista.php`, `templates/divulgar.php`, `agenda.css`)
O Danillo achou o "Como funciona" solto e quer cards e "Como calcular" mais bem diagramados.
1. **Como funciona:**
   - 4 cartões iguais numa linha no desktop, 2 por linha no tablet e 1 no celular;
   - cada cartão com fundo `--agenda-fundo-suave`, cantos de 16 px e padding de 20 px;
   - o número num círculo rosa à esquerda e o texto ao lado, alinhado no topo;
   - um título curto em negrito com uma frase embaixo:
     - "Envie": "Preencha o formulário com os dados e a imagem do evento.";
     - "Revisão": "A equipe do +blog confere as informações.";
     - "Pagamento": "Só para evento pago ou com destaque: enviamos os dados por e-mail após a aprovação.";
     - "No ar": "Seu evento aparece na agenda.";
   - no desktop, uma linha fina conectando os círculos (pseudo-elemento), ou setas discretas entre os cartões.
2. **Como calcular:**
   - um bloco visual em vez de parágrafo: "Exemplo com ingresso de R$ 40";
   - 3 colunas: "Evento pago — R$ 40", "Destaque na cidade — R$ 80" e "Destaque na região — R$ 120", com o valor grande em roxo;
   - a frase "O valor é sempre o da entrada inteira do seu evento." embaixo, pequena;
   - fundo branco, borda sólida de 1 px `--agenda-linha` e cantos de 16 px. Saem as bordas tracejadas.
3. **Cards dos planos:**
   - alinhe as partes dos 4 cartões na mesma altura: nome, valor, caixa de exemplo e lista (CSS grid com `grid-template-rows: subgrid`, ou alturas mínimas por parte);
   - padding interno uniforme;
   - o selo "Mais visibilidade" fica dentro do cartão, sem cortar a borda.
4. Os testes atuais da página continuam passando. Acrescente asserções para os 4 títulos dos passos e para as 3 colunas do cálculo.

## T5. Testes
- Revisar:
  - curador vê a prévia (título, capa, local) e os botões com as URLs corretas, com o nonce de aprovar;
  - curador que não é dono, em evento restrito, recebe "Item não encontrado." e nenhum botão;
  - organizador e usuário sem `agenda_curar` não acessam (`wp_die` ou capability do submenu);
  - evento já decidido mostra "Já aprovado por …" sem botões;
  - todo dado do organizador sai escapado (título, descrição, links `javascript:` não viram href).
- Lista: a ação "Revisar" aparece primeiro em pendentes.
- E-mail: o botão dos curadores aponta para a revisão.
- Metaboxes: veja a T3.
- Rode a suíte completa **depois da última mudança**.

## T6. Conferência visual local
- No wp-env, crie um evento pendente de organizador, com capa, local novo e descrição.
- Faça capturas, com Playwright `channel:'chrome'`, de:
  - a tela de revisão em 1280 e 390 px;
  - a lista de pendentes;
  - o editor do evento como curador (deve estar limpo) e como dono;
  - a página `/agenda/como-divulgar/` em 375, 768 e 1280 px.
- Salve no scratchpad.

## T7. Versão, deploy e commit
1. Versão: troque 0.3.5 por 0.3.6.
2. Deploy por Novamira, com os arquivos de `git diff --name-only d746fae -- wordpress/agenda-maisblog`, sem `tests/`. Os SHA-1 precisam bater. Depois, a limpeza do LiteSpeed.
3. Em produção, confira:
   - `/agenda/` e `/agenda/como-divulgar/` respondem 200;
   - `admin.php?page=agenda-revisar` sem login redireciona para o login.
   - **Não** aprove nem recuse nada em produção. Há um evento real pendente, "Pocket Show Matuto S.A.", que é do Danillo.
4. Commit local sem push, só com os arquivos do plugin e este plano. Não inclua `tokens.txt`, `.gitignore`, `assets/instagram/` nem o .jpg da raiz.

## Regras
- Não mexer em configurações de outros plugins, opções, `wp-config.php`, n8n, Coolify nem em outros projetos. Remover metaboxes na tela do nosso tipo de post é permitido.
- Não imprimir segredos.
- Não enviar e-mail real.
- Se o site puder ficar quebrado, pare e relate. O rollback é regravar os arquivos do commit `d746fae`.

## Relatório
Traga:
- a suíte completa (número e resultado);
- os caminhos absolutos das capturas;
- os SHA-1;
- o resultado dos curl;
- o hash do commit;
- os desvios, com o motivo.
