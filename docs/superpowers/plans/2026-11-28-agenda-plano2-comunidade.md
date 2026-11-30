# Agenda +blog — Plano 2: Comunidade (escopo reduzido) — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Organizadores entram por e-mail sem senha (plugin pronto, avaliado antes), enviam eventos por um formulário público com upload seguro, acompanham e cancelam em "Meus eventos" e pedem alteração por texto; curadores aprovam ou rejeitam na própria lista de eventos do painel; tudo registrado e avisado por e-mail.

**Architecture:** Plugin próprio `agenda-maisblog` (branch `feature/agenda-maisblog`). Login sem senha vem de um plugin gratuito mantido, escolhido por avaliação no wp-env (Task 5) e ligado por um adaptador fino (`Comunidade\Login`); se nenhum passar, uma versão mínima própria. Evento da comunidade = status nativo `pending` + `_agenda_origem = organizador`; aprovação só pelo bypass delimitado `Guarda::publicando_validado()`. **Depois de aprovado, o organizador não edita**: cancela (imediato) ou pede alteração (texto para os curadores). A fila é a lista nativa `edit.php?post_type=agenda_evento&post_status=pending` com ações de linha. Telas públicas sob `/agenda/` (rotas do plugin), miolo em `includes/Vista/*`, processamento em `includes/Comunidade/*`.

**Tech Stack:** PHP 8.2, WordPress 7.1 (mínimo 6.9), PHPUnit 9.6 + yoast/phpunit-polyfills 2.x, `@wordpress/env`. Um plugin de terceiros (login), fixado por versão no `.wp-env.json`. JS puro.

**Spec:** `docs/superpowers/specs/2026-11-28-agenda-comunidade-design.md` (autoridade, **com os cortes do dono de 29/11 abaixo**). Ledger com exigências herdadas: `.superpowers/sdd/2026-11-28-agenda-plano2-comunidade/progress.md`. **Confie no código da branch.**

## Concluídas (não refazer)

| Task | Entrega | Commits |
|---|---|---|
| 1 | `EventoDados` (normalizar/validar/gravar/estado/diferencas/tocar/versao), `Admin\Avisos`, log sem dados pessoais | `26fdbd5..23f1fe1` |
| 2 | Guarda de publicação em `wp_insert_post_data`, `Guarda::publicando_validado(callable)`, evento no ar nunca despublicado por edição recusada, origem `organizador` pegajosa | `23f1fe1..74a165f` |
| 3 | Exclusão só lógica, cron nunca apaga, auditoria `lixeira`/`restaurado`/`excluido` | `74a165f..de8d87a` |
| 4 | Restrição de patrocínio (`Patrocinio::restrito/pode_ver/e_dono/atualizar_restrito`, `_agenda_restrito` que falha fechado, filtro de consultas do painel com opt-out de código `agenda_incluir_restritos`, `post.php` igual a inexistente, menus, `reindexar()`); versão já em `0.2.0` | `de8d87a..3ecefd7` |

Estado: 302 testes / 1358 asserções. **Não aumentar `AGENDA_MAISBLOG_VERSAO` de novo**, salvo mudança de schema/papéis/rotas (as rotas novas da Task 6 contam: subir para `0.2.1`).

## Cortes do dono (29/11 — vinculantes)

1. Login: plugin gratuito mantido, escolhido por avaliação (Task 5); só versão mínima própria se nenhum passar. Instalar o plugin **em produção** exige autorização do Danillo (Plano 3).
2. Organizador **não edita evento aprovado**: só cancela (data ou série, imediato, com confirmação) e "Pedir alteração" (texto por e-mail aos curadores — ou só ao dono se restrito — e registrado). Antes da aprovação (`pending`/`agenda_rejeitado`) edita a própria submissão, que fica/volta `pending`. Sem máquina de edição pendente.
3. Sem consulta de CEP. Local novo = campos simples (nome, rua, número, complemento, bairro, uma das 4 cidades), entra `pending` com o evento. Busca de local existente fica (`Locais::buscar` endurecido, endpoint com limite).
4. Fila = lista nativa do painel (visão "Pendentes"), ações "Aprovar"/"Rejeitar" (motivo obrigatório numa tela mínima). Primeira decisão vale; "já decidido por X" só **depois** de `Patrocinio::pode_ver`.
5. Cron: só o lembrete diário de pendentes há mais de 2 dias.
6. Ficam: formulário público com upload seguro, e-mails (layout único), "Meus eventos", exportador/apagador LGPD, checkbox de pedido de patrocínio roteando ao dono.
7. Execução: no máximo **2 rodadas de correção** por task depois da revisão (Critical sempre corrigido). Tasks dimensionadas para 1 implementador + 1 revisão.

## Global Constraints

- Tudo em `wordpress/agenda-maisblog/` (caminhos relativos a essa pasta). Namespace `MaisBlog\Agenda`, text domain `agenda-maisblog`, meta `_agenda_*`, user meta `agenda_*`. Português em telas e e-mails.
- Testes: `T="npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit"` (dentro de `wordpress/agenda-maisblog/`, Docker aberto). Base `AgendaTestCase`. **Nenhum e-mail sai de teste** (`AgendaTestCase::capturar_emails()`, Task 6). Cookies de auth: `add_filter('send_auth_cookies','__return_false')`. Cabeçalhos HTTP não são observáveis no CLI: teste a ação do plugin que antecede a chamada. Redirect + `exit` via `SaiuException` no filtro `wp_redirect`.
- **Nada em produção.** Não tocar em Novamira, The Events Calendar, `wp-login.php`, Login Lockdown, Login Security Captcha.
- Nenhum dado pessoal no `agenda_log` (só IDs, nomes de campos, motivos de rejeição, contagens).
- Todo handler: nonce + capability/posse no servidor, entrada `wp_unslash` + sanitização, `wp_slash()` ao gravar título/conteúdo/arrays, saída escapada; cada proteção com teste que falha sem ela.
- Item inexistente, de outro tipo ou restrito para não dono ⇒ **uma única resposta** `WP_Error('agenda_nao_encontrado', 'Item não encontrado.')`, checada **antes** de status, decisão ou versão.
- Em caminhos de organizador, e-mail e log, ler o título com `get_post_field('post_title', $id)` — nunca `get_the_title()` (o filtro `Patrocinio::ocultar_titulo` atua sobre `the_title`).
- Evento criado pelo `Envio` passa `_agenda_origem` e `_agenda_pediu_patrocinio` em `meta_input` do `wp_insert_post` (a derivada `_agenda_restrito` nasce certa no `save_post`).
- Consultas internas do plugin que precisam ver restritos usam `agenda_incluir_restritos => true` e nunca combinam vários tipos com `post__in` (o núcleo ignora `post__not_in`).
- Páginas `/agenda/entrar/`, `/agenda/enviar/`, `/agenda/meus-eventos/`: `Paginas::sem_cache()` + `noindex`; nenhum dado pessoal em URL.
- Mudança pública de evento (aprovar, cancelar, reativar) dispara `do_action('agenda_maisblog_conteudo_mudou', $evento_id)` (o Plano 3 liga o WP Rocket aí).
- E-mails só por `wp_mail`, HTML pelo cabeçalho do próprio envio, layout único, um botão, um `wp_mail` por destinatário. Link de e-mail **abre** o painel, nunca aprova.
- Marcação BEM (`agenda-form__campo`…) e variáveis CSS existentes; **sem investimento visual** (etapa própria).
- Limites (constantes, filtráveis): envios 5 eventos novos/organizador/24 h (consumidos só em sucesso); 30 imagens/usuário/24 h; busca de locais 30/min/usuário; pedidos de alteração 3/evento/24 h; imagem ≤ 5 MB, JPG/PNG/WebP, capa ≥ 800×450, ≤ 6000 px/lado e ≤ 24 MP; galeria ≤ 4; título ≤ 120; descrição ≤ 5000; motivo de rejeição e pedido de alteração 1–1000 caracteres.

### ⚠ DECISÃO DO DONO EM ABERTO — não "corrigir" por conta própria

**B3:** evento **pago** enviado por organizador **sem** pedido de patrocínio pode ser aprovado por **qualquer** curador. Se o Danillo decidir que todo pago é só dele, a mudança é **uma condição** em `Patrocinio::restrito()` (acrescentar "origem organizador e não gratuito"). O teste `test_pago_da_comunidade_aprovado_por_curador` (Task 11) fixa o comportamento atual.

### Decisões do dono (rulings)

1. Edição de evento no ar pelo curador que falha na validação não o tira do ar (já entregue, Task 2).
2. "Reativar evento" só para curador, com confirmação e log (Task 12).
3. `agenda_patrocinio` só no usuário do Danillo, nunca em papel (Task 4).
4. Dados pessoais só em user/post meta, cobertos pelo exportador/apagador do WP. **Prazo de retenção: em aberto.**
5. Página `/agenda/` existente no site real: Plano 3.

### Decisões do construtor (custo se estiver errada)

- **C1** Uploads são processados **depois** de validar os campos e, se o envio falhar, o próprio handler apaga os anexos que criou naquela requisição; sem limpeza por cron. Custo: o organizador reescolhe as imagens após um erro de validação.
- **C2** Anexos enviados pela comunidade (`_agenda_upload`) ficam fora da Biblioteca de Mídia para todos menos o dono. Custo: um editor que queira reaproveitar a foto pede ao dono.
- **C3** Aprovar é link de ação com nonce na linha da lista (como "Lixeira" do núcleo), com a `versao` do evento na URL; rejeitar abre tela mínima com motivo. Custo: baixo.
- **C4** Texto do "Pedir alteração" fica em post meta `_agenda_pedidos_alteracao` (últimos 20) e no e-mail; o log guarda só o tamanho. Coberto pelo apagador LGPD. Custo: baixo.
- **C5** Pedido de patrocínio só no envio (antes da aprovação); depois, pelo "Pedir alteração" em texto. `Patrocinio::restrito()` mantém o ramo de `META_EDICAO`, que não é mais gravado (inofensivo). Custo: baixo.
- **C6** Destinatários "curadores" = todos com `agenda_curar`, filtro `agenda_maisblog_destinatarios_curadoria`. Custo: e-mail demais para editores; o filtro resolve.
- **C7** Pré-visualização do próprio evento pendente em `/agenda/meus-eventos/?ver=<id>`. Custo: baixo.

## Review Focus

1. **Troca depois de abrir a lista:** o organizador edita a submissão pendente entre o curador carregar a lista e clicar "Aprovar" ⇒ recusado ("o evento mudou"). Teste na Task 11 (`test_versao_desatualizada_recusada`) e na Task 9 (`test_escrita_do_organizador_respeita_a_trava`).
2. **Adulteração de ID:** organizador edita submissão de outro, cancela evento/ocorrência de outro, pede alteração de evento alheio ou anexa imagem de outra pessoa ⇒ recusado sem efeito. Testes nas Tasks 9 e 12.
3. **Arquivo malicioso:** PHP/SVG renomeado `.jpg`, JPEG com PHP anexado, GIF, imagem gigante em pixels ⇒ recusado ou regravado sem o conteúdo embutido, nome aleatório, privado até aprovar. Testes na Task 8.
4. **Conta da equipe pelo login por e-mail:** curador/editor/admin pede código/link ⇒ não entra por esse caminho (decisão 14c) e a resposta é igual à de qualquer e-mail; o `wp-login.php` não ganha atalho. Testes nas Tasks 5 e 7.
5. **Patrocínio vazando:** curador sem `agenda_patrocinio` aprova/rejeita por ID, vê "já decidido por X", recebe e-mail ou vê a foto na Biblioteca de Mídia de evento restrito ⇒ mesma resposta de inexistente. Testes nas Tasks 6, 8 e 11.

---

## File Structure

```
wordpress/agenda-maisblog/
├── .wp-env.json                       + plugin de login escolhido (zip do wordpress.org com versão fixa)
├── includes/
│   ├── Trava.php · Emails.php · Curadoria.php · Lembretes.php · Privacidade.php     NOVOS
│   ├── Comunidade/Links.php · Paginas.php · Organizador.php · Limite.php · Login.php
│   │   · Upload.php · LocaisApi.php · Envio.php · EnvioTela.php · MeusEventos.php    NOVOS
│   ├── Admin/ListaPendentes.php · Admin/RejeitarVista.php                           NOVOS
│   ├── Vista/EntrarVista.php · EnvioVista.php · MeusEventosVista.php                NOVOS
│   └── (modificados) Plugin.php · Tipos.php · Publico.php · Locais.php · Ocorrencias.php · Cron.php
│       · Patrocinio.php (ocultar_titulo do autor) · Guarda.php (texto do aviso) · Admin/EventoMetaboxVista.php
├── templates/comunidade.php · templates/emails/layout.php       NOVOS
├── assets/comunidade.js (NOVO) · assets/agenda.css (+ formulário mínimo)
└── tests/  Fabrica.php (+ organizador, imagem, arquivo, capa) · Test*.php novos
Registro da avaliação: .superpowers/sdd/2026-11-28-agenda-plano2-comunidade/avaliacao-login.md
```

Dependências: 5 → 7; 6 → 7, 8, 9; 8 → 9; 9 → 10, 11, 12; 11 → 12, 13.

---

### Task 5: Avaliação do plugin de login sem senha (só wp-env)

**Files:**
- Create: `.superpowers/sdd/2026-11-28-agenda-plano2-comunidade/avaliacao-login.md` (na raiz do repo), `tests/TestProvedorLogin.php`
- Modify: `.wp-env.json` (plugin vencedor como zip com versão fixa, p. ex. `https://downloads.wordpress.org/plugin/<slug>.<versao>.zip`)

**Interfaces:**
- Produces: decisão registrada `provedor = <slug>@<versao>` ou `provedor = proprio`; lista dos ganchos do provedor que a Task 7 usa (nome exato do filtro/ação para: recusar usuário, depois do login, URL/shortcode do formulário, criação de conta). `TestProvedorLogin` = testes de contrato do provedor (rodam com ele ativo no `tests-cli`).

- [ ] **Step 1: Instalar candidatos só no ambiente de desenvolvimento** (`npx @wordpress/env run cli wp plugin install <slug>`; um por vez; desativar entre um e outro): no mínimo **OneCode Login**, **Magic Login** (HandyPlugins) e **Passwordless Login** (Cozmoslabs); outros bem mantidos podem entrar.
- [ ] **Step 2: Avaliar cada um e preencher a tabela** do `avaliacao-login.md` (sim/não + evidência: arquivo:linha do código do plugin ou print):
  1. Instalações ativas e data da última atualização (página do wordpress.org); compatível com WP 7.x (testar no wp-env, `WP_DEBUG` sem avisos).
  2. Código/token gerado com fonte criptográfica (`random_bytes`/`wp_generate_password`/`random_int`), **guardado como hash**, expira (≤ 15–30 min), **uso único**, limite de tentativas e de envios por e-mail/IP.
  3. Sem serviço externo, sem rastreamento/telemetria, e-mails por `wp_mail` (funciona com WP Mail SMTP).
  4. **Não altera o `wp-login.php`** (ou permite desligar a integração com ele) e não contorna Login Lockdown/Login Security Captcha.
  5. Permite **recusar** contas da equipe (gancho por usuário antes de enviar ou antes de autenticar) — decisão 14c.
  6. Resposta igual para e-mail cadastrado e não cadastrado; dispara `wp_login` (ou ação equivalente documentada).
  7. Cria a conta no primeiro acesso, ou deixa que nós criemos (anotar qual).
  8. Formulário embutível numa página/rota nossa (shortcode/bloco/função) e texto do e-mail traduzível/filtrável.
- [ ] **Step 3: Escolher** o primeiro que passa em 2, 3, 4 e 5 (eliminatórios); desempate por 1, 6, 7. Registrar no `.wp-env.json`.
- [ ] **Step 4: Testes de contrato** (`TestProvedorLogin`, `capturar_emails()` local à classe se a Task 6 ainda não existir): `test_envio_nao_guarda_o_segredo_em_claro` (depois de pedir, nenhuma linha de `wp_options`/`wp_usermeta` contém o código/token do e-mail capturado); `test_token_vence` (avançar o relógio pelo mecanismo do plugin ou ajustar o registro) ; `test_token_uso_unico`; `test_resposta_igual_cadastrado_e_nao_cadastrado`; `test_gancho_de_recusa_existe_e_e_respeitado` (filtro do provedor recusando um editor ⇒ nenhum e-mail com link/código e nenhuma sessão).
- [ ] **Step 5: Rodar** `$T --filter TestProvedorLogin` → PASS com o vencedor.
- [ ] **Fallback (nenhum passou):** registrar `provedor = proprio` e a Task 7 implementa a versão mínima: e-mail → código de 6 dígitos (`random_int`), hash HMAC em transiente, 15 min, uso único, 5 tentativas, limites por e-mail (3/15 min) e IP (10/h) com `Limite`, equipe recusada com resposta idêntica (e-mail apontando ao `wp-login.php`), sessão pelo cookie do WP com 90 dias para organizador. Nada além disso (sem link mágico, sem Google).
- [ ] **Step 6: Commit** `chore(agenda): avaliação do plugin de login sem senha` (+ `.wp-env.json`).

---

### Task 6: Fundação da comunidade — rotas, links, organizador, trava/limites, e-mails

**Files:**
- Create: `includes/Comunidade/Links.php`, `Comunidade/Paginas.php`, `Comunidade/Organizador.php`, `Comunidade/Limite.php`, `includes/Trava.php`, `includes/Emails.php`, `templates/comunidade.php`, `templates/emails/layout.php`, `tests/TestPaginasComunidade.php`, `tests/TestOrganizador.php`, `tests/TestTrava.php`, `tests/TestEmails.php`
- Modify: `includes/Publico.php`, `includes/Patrocinio.php` (`ocultar_titulo`), `includes/Plugin.php`, `agenda-maisblog.php` (versão `0.2.1`), `tests/AgendaTestCase.php` (`capturar_emails()`, `emails()`), `tests/Fabrica.php` (`organizador()`), `tests/TestPatrocinio.php` (teste frágil)

**Interfaces:**
- Consumes: `Patrocinio::restrito/pode_ver/e_dono`, `Log::registrar`, `Ocorrencias::do_evento`.
- Produces:
  - Rotas: `Publico::REGRA_COMUNIDADE = '^agenda/(entrar|enviar|meus-eventos)/?$'` → `index.php?agenda_pagina=$matches[1]`; `sanear_requisicao` aceita a página só quando essa regra casou; `Publico::e_pagina_agenda(?\WP_Query $q = null): bool` (com a consulta recebida em `ajustar_flags_da_lista`, `sem_404_na_lista`, `pular_consulta_principal`; global em `template`, `titulo`, `enfileirar`; `redirecionar_cidade`, `classes_do_corpo`, `filtros_atuais` seguem com `e_lista()`).
  - `Links::entrar(string $volta = ''): string`, `Links::enviar(int $editar = 0): string`, `Links::meus_eventos(array $args = []): string`, `Links::pendentes(): string` (`edit.php?post_type=agenda_evento&post_status=pending`), `Links::editar_no_painel(int $id): string`, `Links::volta_segura(string $volta): string` (só `/agenda/enviar/…` e `/agenda/meus-eventos/…`; senão meus-eventos).
  - `Paginas::despachar(): void` (`template_redirect` prioridade 5) nas três páginas: `Paginas::sem_cache()` (dispara `agenda_maisblog_sem_cache` e chama `nocache_headers()`); `enviar`/`meus-eventos` sem login ⇒ `Links::entrar(<atual>)`; logado com perfil incompleto ⇒ `Links::entrar(<atual>)` (a Task 7 mostra o perfil lá); `entrar` logado e completo ⇒ `volta_segura`; POST ⇒ `do_action("agenda_maisblog_post_{$pagina}")`. `Paginas::render(string $pagina): string` = filtro `agenda_maisblog_render_{$pagina}`. `Paginas::noindex(array $robots): array` em `wp_robots`.
  - `Organizador::PAPEL = 'agenda_organizador'`; `e_conta_da_equipe(int|string $usuario_ou_email): bool` (`edit_posts`, `agenda_curar`, `manage_options` ou `Patrocinio::e_dono`); `obter_ou_criar(string $email): int|\WP_Error` (novo: `user_login`/`user_nicename` aleatórios `org_<12>`/`org-<12>`, nunca do e-mail; existente sem ser equipe: `add_role`; equipe ⇒ `WP_Error('agenda_conta_da_equipe')`); `tornar_organizador(int $id): bool` (não equipe ⇒ `add_role`); `e_so_organizador(int $id): bool`; `perfil_completo(int $id): bool` (equipe conta como completo); `salvar_perfil(int $id, array $dados): true|\WP_Error`; `bloqueado(int $id): bool`; `bloquear(int $alvo, int $ator, bool $sim): true|\WP_Error` (log `organizador_bloqueado`/`_desbloqueado`, tipo `usuario`). User meta: `first_name`/`display_name`, `agenda_whatsapp` (dígitos 10–13), `agenda_cidade` (4 slugs ou `outra`), `agenda_voce_e` (`produtor|casa_espaco|artista|escola|poder_publico|outro`), `agenda_privacidade_em` (obrigatório), `agenda_optin` (padrão falso) + `agenda_optin_em`, `agenda_bloqueado`. `Organizador::bloquear_painel()` em `admin_init` (fora de ajax ⇒ `wp_safe_redirect(Links::meus_eventos())`); `show_admin_bar` falso para eles.
  - `Patrocinio::ocultar_titulo`: autor do evento (`post_author === usuário atual`) vê o título.
  - `Trava::executar(string $chave, callable $fn): mixed|\WP_Error` — `GET_LOCK(<prefixo>agenda_<hash curto>, 5)`/`RELEASE_LOCK` em `finally`; sem trava ⇒ `WP_Error('agenda_ocupado', 'Outra pessoa está mexendo neste item agora. Tente de novo.')`; filtro `agenda_maisblog_trava_obtida` (seam).
  - `Limite::consumir(string $chave, int $maximo, int $janela_s): bool` (dentro de `Trava`; transiente `agenda_lim_<hash>`); `Limite::disponivel(string $chave, int $maximo): bool`; `Limite::ip(): string` (`REMOTE_ADDR`, filtro `agenda_maisblog_ip`); `Limite::chave_ip(string $prefixo): string` (HMAC).
  - `Emails::enviar(string $para, string $assunto, array $conteudo): bool` (`titulo`, `paragrafos`, `linhas`, `imagem`, `botao`; tudo escapado; assunto sem `\r\n`/tags; `Content-Type` só no próprio envio). `Emails::curadores(bool $so_donos = false): string[]`; `Emails::destinatarios_curadoria(int $evento_id): string[]` = `curadores(Patrocinio::restrito($id))`. Mensagens: `evento_recebido(int $id)` · `novo_evento_curadores(int $id)` (capa, título, primeira data, cidade, nome de quem enviou; botão "Revisar evento" ⇒ `Links::editar_no_painel`) · `aprovado(int $id)` · `rejeitado(int $id, string $motivo)` (botão "Editar e reenviar" ⇒ `Links::enviar($id)`) · `pedido_alteracao(int $id, string $texto)` · `lembrete(string $para, array $itens)` (botão ⇒ `Links::pendentes`). Organizador = e-mail do `post_author`; títulos por `get_post_field`.

- [ ] **Step 1: Testes que falham:**
  - Rotas: `test_rotas_das_tres_paginas`, `test_query_string_nao_sequestra`, `test_paginas_sem_cache_e_noindex` (`did_action('agenda_maisblog_sem_cache')`), `test_enviar_sem_login_vai_para_entrar_com_volta`, `test_volta_segura_recusa_externo`; `TestPublico` inteiro continua verde.
  - Organizador: `test_conta_da_equipe`, `test_cria_sem_derivar_do_email`, `test_assinante_vira_organizador`, `test_equipe_recusada`, `test_salvar_perfil_valida`, `test_optin_desmarcado_por_padrao_e_data_quando_marcado`, `test_bloquear_so_organizador_e_loga`, `test_organizador_redirecionado_do_painel`, `test_ajax_e_curador_nao_redirecionados`, `test_sem_barra_de_admin`.
  - Patrocínio: `test_autor_ve_o_titulo_do_proprio_restrito_pendente` (outro curador continua vendo vazio). Corrigir `test_get_post_item_com_object_type_de_taxonomia_nao_e_interceptado` para escolher um ID livre nas duas tabelas (passa rodando sozinho com `--filter`).
  - Trava/Limite: `test_executa_e_libera_apos_excecao`, `test_trava_ocupada`, `test_consome_ate_o_maximo_e_reabre`, `test_disponivel_nao_consome`, `test_chave_de_ip_nao_contem_o_ip`.
  - E-mails: `test_layout_escapa_e_assunto_sem_quebra`, `test_um_wp_mail_por_destinatario`, `test_destinatarios_restrito_so_dono` (cap de papel não conta), `test_revisar_evento_so_abre_o_painel` (sem `_wpnonce`/`action=`), `test_rejeitado_leva_o_motivo`, `test_content_type_nao_vaza`, `test_titulo_vem_do_post_mesmo_restrito` (e-mail ao autor de evento restrito pendente traz o título).
- [ ] **Step 2: Rodar** `$T --filter 'TestPaginasComunidade|TestOrganizador|TestTrava|TestEmails|TestPatrocinio|TestPublico'` → FAIL.
- [ ] **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Commit** `feat(agenda): fundação da comunidade (rotas, organizador, trava, e-mails)`

---

### Task 7: Login integrado e primeiro acesso

**Files:**
- Create: `includes/Comunidade/Login.php`, `includes/Vista/EntrarVista.php`, `tests/TestLogin.php`
- Modify: `includes/Plugin.php`, `assets/agenda.css` (regras mínimas `.agenda-form*`)

**Interfaces:**
- Consumes: decisão e ganchos da Task 5; `Organizador::*`, `Limite`, `Links`, `Paginas` (filtro `agenda_maisblog_render_entrar`, ação `agenda_maisblog_post_entrar`).
- Produces:
  - `Login::provedor(): string` (`<slug>` ou `proprio`).
  - `Login::recusar_equipe(...)` ligado ao gancho de recusa do provedor: `Organizador::e_conta_da_equipe` ⇒ recusa **sem diferença visível na tela** (B6 do plano anterior: o provedor não envia; se o provedor permitir, envia em vez disso o aviso "sua conta entra pelo login do painel" com `wp_login_url()`).
  - `Login::apos_login(string $login, \WP_User $user): void` em `wp_login` (ou no gancho do provedor): não equipe ⇒ `Organizador::tornar_organizador`, grava `agenda_confirmado_em` na primeira vez, `do_action('agenda_maisblog_organizador_entrou', $id, $user->user_email)`.
  - `Login::validade_do_cookie(int $s, int $user_id, bool $lembrar): int` em `auth_cookie_expiration` ⇒ `90 * DAY_IN_SECONDS` para `e_so_organizador` com lembrar.
  - Se o provedor **não** cria conta: `Login::preparar_conta(string $email): void` antes de entregar ao provedor — `Limite` 10 contas/IP/hora; `Organizador::obter_ou_criar` (equipe ignorada); resposta idêntica.
  - Tela `/agenda/entrar/` (`EntrarVista::render(array $estado): string`): sem login ⇒ formulário do provedor (shortcode/função registrada na Task 5) + `do_action('agenda_maisblog_login_opcoes')` (lugar futuro do Google); logado e perfil incompleto ⇒ etapa **perfil** (nome, WhatsApp, cidade, "você é", aceite obrigatório com link para `get_privacy_policy_url()` filtrável por `agenda_maisblog_aviso_privacidade_url`, opt-in **desmarcado**); POST do perfil: nonce `agenda_perfil`, `salvar_perfil`, depois `Links::volta_segura`.
  - Garantir que o `wp-login.php` ficou intacto: desligar no provedor qualquer formulário/atalho no `wp-login.php` (configuração ou filtro, registrado na Task 5).
- Fallback `proprio`: esta task cria também `Comunidade/Acesso.php` com `pedir_codigo(string $email, string $ip): void`, `verificar(string $email, string $codigo, string $ip): int|\WP_Error`, `entrar(int $user_id): true|\WP_Error` no escopo mínimo da Task 5, com o e-mail fora da URL (token em transiente + cookie HttpOnly) e os testes de força bruta, reuso, expiração e resposta idêntica.

- [ ] **Step 1: Testes que falham:** `test_editor_nao_entra_por_email` e `test_resposta_igual_para_equipe_e_organizador` (Review Focus 4); `test_primeiro_login_vira_organizador_e_dispara_acao`; `test_assinante_existente_vira_organizador`; `test_cookie_de_90_dias_so_para_organizador`; `test_perfil_incompleto_mostra_perfil_sem_redirecionar`; `test_perfil_sem_aceite_nao_salva`; `test_nonce_invalido_no_perfil_nao_salva`; `test_perfil_salvo_vai_para_volta_segura`; `test_render_tem_ponto_de_extensao`; `test_wp_login_php_sem_formulario_do_provedor` (renderizar `login_form` e não achar a marcação do provedor); se o provedor não cria conta: `test_preparar_conta_limite_por_ip`.
- [ ] **Step 2: Rodar** `$T --filter 'TestLogin|TestProvedorLogin'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Verificação manual** (itens 1–2).
- [ ] **Step 6: Commit** `feat(agenda): login sem senha integrado e primeiro acesso`

---

### Task 8: Upload seguro de imagens

**Files:**
- Create: `includes/Comunidade/Upload.php`, `tests/TestUpload.php`
- Modify: `includes/Plugin.php`, `tests/Fabrica.php` (`imagem(string $mime, int $w, int $h): string`, `arquivo(string $conteudo, string $ext): string`)

**Interfaces:**
- Consumes: `Patrocinio::e_dono`.
- Produces:
  - `Upload::processar(string $caminho, string $nome_original, int $user_id, string $papel): int|\WP_Error` (`capa|galeria`) — `require_once` de `wp-admin/includes/image.php` e `file.php`; tamanho ≤ 5 MB; `finfo` **e** `wp_getimagesize` concordam em `image/jpeg|png|webp`; pelo cabeçalho ≤ 6000 px/lado e ≤ 24 MP **antes** de decodificar; capa ≥ 800×450; `wp_raise_memory_limit('image')`; editor **só GD** (filtro `wp_image_editors` durante a chamada; sem GD ⇒ `agenda_upload_editor`); `maybe_exif_rotate()`; grava `agenda-<wp_generate_password(20,false)>.<ext do mime>`; `wp_insert_attachment` com `post_title = 'Imagem enviada'`, `post_status = 'private'`, `post_parent = 0`, autor; meta `_agenda_upload = $user_id`. Mensagens: `Envie uma imagem JPG, PNG ou WebP.` · `A imagem pode ter no máximo 5 MB.` · `A capa precisa ter pelo menos 800 × 450 pixels.` · `Imagem grande demais.`
  - `Upload::da_requisicao(array $arquivo, int $user_id, string $papel): int|\WP_Error` (`UPLOAD_ERR_*` com mensagens, `is_uploaded_file`, depois `processar`).
  - `Upload::pertence(int $anexo_id, int $user_id): bool`; `Upload::vincular(int $evento_id, array $ids): void` (parent, continua `private`); `Upload::publicar(int $evento_id, array $ids): void` (`inherit`); `Upload::descartar(array $ids): void` (`wp_delete_attachment(..., true)`, usado por C1).
  - `Upload::fora_da_biblioteca(\WP_Query $q): void` em `pre_get_posts` + `ajax_query_attachments_args`: consultas de `attachment` no painel excluem `_agenda_upload` para quem não é dono (C2).

- [ ] **Step 1: Testes que falham** (fora do painel): `test_aceita_jpg_png_webp` (WebP `markTestSkipped` sem suporte); `test_recusa_php_renomeado_jpg`, `test_recusa_svg_renomeado_jpg`, `test_recusa_gif`; `test_jpeg_com_php_anexado_e_regravado_sem_o_payload`; `test_recusa_mais_de_5mb`; `test_capa_pequena_recusada_galeria_aceita`; `test_recusa_acima_de_24mp_sem_decodificar`; `test_nome_aleatorio_titulo_neutro_e_privado`; `test_rest_media_nao_lista_upload_privado`; `test_biblioteca_do_painel_esconde_upload_da_comunidade_para_nao_dono` (curador não vê; dono vê); `test_pertence_publicar_e_descartar`.
- [ ] **Step 2: Rodar** `$T --filter TestUpload` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): upload seguro de imagens`

---

### Task 9: Envio — regras de domínio, local novo e busca de locais

**Files:**
- Create: `includes/Comunidade/Envio.php`, `includes/Comunidade/LocaisApi.php`, `tests/TestEnvio.php`, `tests/TestLocaisApi.php`
- Modify: `includes/Locais.php` (`buscar` endurecido; `aprovar_pendente`), `includes/Tipos.php` (meta `_agenda_enviado_em`), `includes/Plugin.php`, `tests/Fabrica.php` (`capa(int $post_id, int $autor = 0): int`), `tests/TestLocais.php` (se usar > 5 palavras)

**Interfaces:**
- Consumes: `EventoDados::normalizar/validar/gravar/tocar/versao/CAMPOS_PESSOAIS`, `Upload::pertence/vincular`, `Organizador::bloqueado`, `Limite`, `Trava`, `Emails::evento_recebido/novo_evento_curadores`, `Recorrencia::gerar`, `Ocorrencias::sincronizar`, `Log::registrar`.
- Produces:
  - `Locais::buscar(string $termo, int $limite = 10)` — 60 caracteres, ≤ 5 palavras, palavras < 2 caracteres ignoradas (nenhuma ⇒ `[]`). `Locais::aprovar_pendente(int $local_id, int $ator): true|\WP_Error` (`pending` com exatamente uma das 4 cidades ⇒ `publish`, log `local_aprovado`; já publicado ⇒ `true`).
  - REST `agenda-maisblog/v1` `GET /locais?q=` — logado; `Limite` 30/min por usuário ⇒ 429; devolve só `{id, nome, cidade}`.
  - `Envio::pode_editar(int $user_id, int $evento_id): bool` — `agenda_evento`, autor, status `pending|agenda_rejeitado|draft` (**nunca `publish`**), não bloqueado.
  - `Envio::validar(int $user_id, array $dados, int $evento_id = 0): array|\WP_Error` — tudo menos as imagens novas (para C1): bloqueado ⇒ `Seu cadastro está bloqueado. Fale com a equipe do +blog.`; evento existente sem `pode_editar` ⇒ `agenda_nao_encontrado`; cota `Limite::disponivel` (só envio novo); título 1–120; descrição ≤ 5000 texto puro; categoria obrigatória; links http(s) (`instagram` aceita `@perfil` ⇒ `https://www.instagram.com/perfil/`); `local_id` publicado e não mesclado **ou** `novo_local` (`nome` ≥ 3, `rua`, `numero`, `complemento`, `bairro`, `cidade` das 4); `EventoDados::normalizar` **sem** `CAMPOS_PESSOAIS`; `Recorrencia::gerar` (exceção ⇒ `agenda_ocorrencias`); última data já passada ⇒ `As datas do evento já passaram.` Devolve os campos prontos.
  - `Envio::enviar(int $user_id, array $dados, int $evento_id = 0): array|\WP_Error` ⇒ `['evento_id' => int, 'resultado' => 'novo'|'atualizado'|'reenviado']`. `$dados` = os de `validar` + `capa_id`, `galeria_ids` (≤ 4; cada um `Upload::pertence` ou já é capa/galeria do próprio evento); `EventoDados::validar` (origem organizador, `capa_id`, `local_pendente_de` = usuário).
    - novo ⇒ `wp_insert_post` (`wp_slash`) `pending`, autor, `meta_input` com `_agenda_origem = organizador`, `_agenda_pediu_patrocinio`, `_agenda_enviado_em`; `gravar`; capa/galeria (`vincular`); ocorrências; local novo `pending` com autor; log `enviado`; `Emails::evento_recebido` + `novo_evento_curadores`; `Limite::consumir`.
    - existente: releitura, checagens e escrita dentro de `Trava::executar('evento_'.$id)`; `pending` ⇒ atualiza no lugar (log `atualizado`, sem e-mail, `tocar` muda a `versao`); `agenda_rejeitado`/`draft` ⇒ volta a `pending`, `_agenda_enviado_em` novo (log `reenviado`, e-mails de evento novo).

- [ ] **Step 1: Testes que falham:**
  - `TestLocaisApi`: `test_buscar_corta_termo_e_palavras`, `test_buscar_ignora_palavras_curtas`, `test_rest_exige_login`, `test_rest_limite_429`, `test_rest_sem_endereco`; `test_aprovar_pendente_exige_cidade`.
  - `TestEnvio`: `test_envio_cria_pendente_com_origem_e_ocorrencias` (e `_agenda_restrito = '1'` quando pediu patrocínio, já no `save_post`); `test_pendente_nao_e_publico`; `test_local_novo_entra_pendente_junto`; `test_local_novo_fora_das_4_cidades`; `test_regra_com_strings_numericas`; `test_descricao_vira_texto_puro`; `test_link_javascript_recusado`; `test_instagram_arroba`; `test_datas_passadas_recusadas`; `test_capa_obrigatoria`; `test_capa_de_outro_usuario_recusada`, `test_galeria_de_outro_usuario_recusada` (Review Focus 2); `test_galeria_ate_4`; `test_limite_diario` e `test_envios_invalidos_nao_gastam_cota`; `test_bloqueado_nao_envia`; `test_editar_submissao_de_outro_recusado` (Review Focus 2); `test_evento_publicado_nao_e_editavel_pelo_organizador`; `test_editar_pendente_no_lugar_muda_a_versao`; `test_reenviar_rejeitado_volta_para_pendente`; `test_escrita_do_organizador_respeita_a_trava` (Review Focus 1); `test_emails_recebido_e_curadores`; `test_pediu_patrocinio_avisa_so_o_dono`; `test_log_sem_dados_pessoais`.
- [ ] **Step 2: Rodar** `$T --filter 'TestEnvio|TestLocaisApi|TestLocais'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Commit** `feat(agenda): regras de envio, local novo e busca de locais`

---

### Task 10: Tela de envio (formulário público)

**Files:**
- Create: `includes/Comunidade/EnvioTela.php`, `includes/Vista/EnvioVista.php`, `assets/comunidade.js`, `tests/TestEnvioTela.php`
- Modify: `includes/Plugin.php`, `includes/Publico.php` (enfileirar `comunidade.js` só em `enviar`, nonce REST em atributo `data-`), `assets/agenda.css`

**Interfaces:**
- Consumes: `Envio::validar/enviar/pode_editar`, `Upload::da_requisicao/descartar`, `Organizador::bloqueado`, `Limite`, `EventoRegraCampos::renderizar` (imprime: capturar com `ob_start()`), `Paginas` (`agenda_maisblog_post_enviar`, `agenda_maisblog_render_enviar`), `Links`.
- Produces:
  - `EnvioTela::tratar_post(): void`, nesta ordem: (1) `CONTENT_LENGTH > 0 && empty($_POST)` ⇒ `Os arquivos passaram do tamanho permitido. Envie imagens de até 5 MB.` (antes do nonce); (2) nonce `agenda_enviar`; (3) honeypot `agenda_url_extra` preenchido ⇒ tela de sucesso, nada criado; (4) `Envio::validar` (erro ⇒ formulário com os valores, nenhum upload processado); (5) cada arquivo (`agenda_capa`, `agenda_galeria[]`) consome `Limite::consumir('img:'.$user, 30, DAY_IN_SECONDS)` e passa por `Upload::da_requisicao`; (6) `Envio::enviar`; erro em (5) ou (6) ⇒ `Upload::descartar` dos anexos criados nesta requisição (C1); sucesso ⇒ PRG para `Links::meus_eventos(['enviado' => resultado])`. GET `?editar=<id>` sem `pode_editar` ⇒ `Evento não encontrado.`
  - `EnvioVista::render(array $valores, array $erros, int $evento_id): string` — `multipart/form-data`; campos de `Envio`; local por busca + "Cadastrar novo local" (campos simples); regra; "Quero divulgar com patrocínio"; honeypot `agenda__hp` (`tabindex="-1"`, `autocomplete="off"`, `aria-hidden="true"`).
  - `comunidade.js`: alterna campos da regra; busca de local (`/locais`, debounce 300 ms, mínimo 2 letras); mostra/esconde "novo local". Sem JS, o formulário funciona com "novo local".

- [ ] **Step 1: Testes que falham:** `test_post_maior_que_o_limite_mostra_aviso_antes_do_nonce`; `test_nonce_invalido_nao_cria`; `test_honeypot_responde_sucesso_sem_criar`; `test_campos_invalidos_nao_processam_upload` (nenhum anexo novo); `test_falha_depois_do_upload_apaga_os_anexos_da_requisicao`; `test_limite_de_imagens_por_dia`; `test_sucesso_redireciona_para_meus_eventos`; `test_editar_de_outro_responde_nao_encontrado`; `test_render_escapa_valores`; `test_render_inclui_editor_da_regra`.
- [ ] **Step 2: Rodar** `$T --filter TestEnvioTela` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Verificação manual** (item 3).
- [ ] **Step 6: Commit** `feat(agenda): formulário público de envio`

---

### Task 11: Curadoria na lista nativa — Aprovar e Rejeitar

**Files:**
- Create: `includes/Curadoria.php`, `includes/Admin/ListaPendentes.php`, `includes/Admin/RejeitarVista.php`, `tests/TestCuradoria.php`, `tests/TestListaPendentes.php`
- Modify: `includes/Tipos.php` (meta `_agenda_decisao` array), `includes/Guarda.php` (texto do aviso: `Eventos enviados pela comunidade são aprovados pela lista de Pendentes.`), `includes/Admin/EventoMetaboxVista.php` (mostra origem, quem enviou e os pedidos de alteração), `includes/Plugin.php`

**Interfaces:**
- Consumes: `Trava`, `EventoDados::validar/versao`, `Guarda::publicando_validado/origem`, `Patrocinio::pode_ver/e_dono/restrito`, `Locais::aprovar_pendente`, `Upload::publicar`, `Emails::aprovado/rejeitado`, `Avisos`, `Log::registrar`, `Links`.
- Produces:
  - Ordem comum (dentro de `Trava::executar('evento_'.$id)`): evento existe e é `agenda_evento` → `user_can($ator,'agenda_curar')` → `Patrocinio::pode_ver` (falha ⇒ `agenda_nao_encontrado`) → status (`pending`; senão `Já aprovado por <nome> em <d/m/Y H:i>.` / `Já rejeitado por…`, lendo `_agenda_decisao`) → `versao === EventoDados::versao($id)` (senão `O evento mudou desde que a lista foi aberta. Confira e tente de novo.`).
  - `Curadoria::aprovar(int $id, int $ator, string $versao, array $opcoes = []): true|\WP_Error` — local `pending` ⇒ `Locais::aprovar_pendente`; `EventoDados::validar` (contexto `Guarda::contexto_validacao`); publica dentro de `Guarda::publicando_validado`; `_agenda_aprovado_por/_em`, `_agenda_decisao` (`decisao`, `por`, `em`), `_agenda_validado`; apaga `_agenda_motivo_rejeicao`; `Upload::publicar` (capa + galeria); `$opcoes['liberar']` (só dono, restrito) ⇒ apaga `_agenda_pediu_patrocinio` (log `patrocinio_dispensado`); log `aprovado`; `agenda_maisblog_conteudo_mudou`; `Emails::aprovado`.
  - `Curadoria::rejeitar(int $id, int $ator, string $versao, string $motivo): true|\WP_Error` — motivo 1–1000 (`Escreva o motivo da rejeição.`); status `agenda_rejeitado`; `_agenda_motivo_rejeicao`; `_agenda_decisao`; log `rejeitado` (`motivo`); `Emails::rejeitado`.
  - `ListaPendentes`: colunas "Enviado em" (`_agenda_enviado_em`, ordenável e padrão na visão `pending`), "Organizador", "Cidade"; ações de linha só em `pending`, para `agenda_curar` + `pode_ver`: **Aprovar** ⇒ `admin-post.php?action=agenda_aprovar&evento=<id>&versao=<v>&_wpnonce=<agenda_aprovar_<id>>` (C3) e **Rejeitar** ⇒ tela oculta `edit.php?post_type=agenda_evento&page=agenda-rejeitar&evento=<id>` (`RejeitarVista::render(int $id, int $user_id): string`: título, motivo `required`, `versao` oculta, nonce `agenda_rejeitar_<id>`, POST para `admin-post.php?action=agenda_rejeitar`). Dono em restrito: link extra "Aprovar e liberar" (`liberar=1`). Submenu "Pendentes (n)" ⇒ `Links::pendentes()`. Handlers: nonce + `agenda_curar`; resultado em `Avisos`; volta à lista de pendentes. Tela de rejeitar e handlers respondem `Item não encontrado.` para restrito/inexistente.

- [ ] **Step 1: Testes que falham:**
  - `TestCuradoria`: `test_aprovar_publica_registra_e_avisa`; `test_aprovar_aprova_o_local_novo`; `test_aprovar_publica_os_anexos`; `test_segundo_curador_ve_ja_aprovado_por`; `test_versao_desatualizada_recusada` (Review Focus 1); `test_rejeitar_exige_motivo_e_avisa_com_motivo`; `test_curador_nao_aprova_restrito_e_nao_ve_quem_decidiu` (resposta igual a ID inexistente, inclusive para restrito já rejeitado — Review Focus 5); `test_dono_aprova_restrito_e_pode_liberar`; `test_pago_da_comunidade_aprovado_por_curador` (**B3 — decisão do dono em aberto**); `test_organizador_nao_aprova`; `test_trava_ocupada_nao_decide`; `test_log_sem_dados_pessoais`.
  - `TestListaPendentes`: `test_acoes_so_em_pendente_e_para_curador`; `test_link_de_aprovar_tem_nonce_e_versao`; `test_handler_aprovar_sem_nonce_nao_aprova`; `test_tela_rejeitar_de_restrito_igual_a_inexistente`; `test_handler_rejeitar_sem_motivo_vira_aviso`; `test_pendentes_ordenados_por_envio`; `test_restrito_nao_aparece_para_curador` (filtros da Task 4 na visão `pending`); `test_render_escapa_titulo`.
- [ ] **Step 2: Rodar** `$T --filter 'TestCuradoria|TestListaPendentes|TestGuarda'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Verificação manual** (itens 4–5).
- [ ] **Step 6: Commit** `feat(agenda): aprovar e rejeitar na lista de pendentes`

---

### Task 12: "Meus eventos" — status, pré-visualização, cancelar, pedir alteração, reativar

**Files:**
- Create: `includes/Comunidade/MeusEventos.php`, `includes/Vista/MeusEventosVista.php`, `tests/TestMeusEventos.php`
- Modify: `includes/Ocorrencias.php` (`cancelar_serie` registra dias; `reativar_serie`), `includes/Tipos.php` (meta `_agenda_dias_cancelados_pela_serie` array, `_agenda_pedidos_alteracao` array), `includes/Admin/EventoMetabox.php` + `EventoMetaboxVista.php` (botão "Reativar evento"), `assets/admin.js` (confirmação `Tem certeza que quer reativar o evento "<título>"?`), `includes/Plugin.php`

**Interfaces:**
- Consumes: `Envio::pode_editar`, `Ocorrencias::*`, `Publico::render_evento`, `Organizador::bloqueado`, `Patrocinio::pode_ver`, `Emails::destinatarios_curadoria/pedido_alteracao`, `Limite`, `Trava`, `Links`, `Log::registrar`.
- Produces:
  - `Ocorrencias::cancelar_serie(int $evento_id): void` **une** (sem sobrescrever) os dias ativos que cancelou em `_agenda_dias_cancelados_pela_serie`; `Ocorrencias::reativar_serie(int $evento_id): int` descancela só esses dias, apaga a meta e `_agenda_cancelado`.
  - `MeusEventos::itens(int $user_id): array` — eventos do autor fora da lixeira; item `['id','titulo','status_rotulo','motivo','proxima_data','pode_editar','pode_cancelar','pode_pedir']`. Rótulos: `Em análise` · `Rascunho` · `Publicado` · `Rejeitado` (+ motivo) · `Cancelado` · `Encerrado`. Título por `get_post_field`.
  - `MeusEventos::cancelar(int $user_id, int $evento_id, int $ocorrencia_id = 0): true|\WP_Error` — autor + `publish` (senão `agenda_nao_encontrado`); ocorrência do próprio evento; data ⇒ `Ocorrencias::cancelar` (log `cancelado_data`), sem data ativa restante ⇒ `cancelar_serie`; série ⇒ `cancelar_serie` (log `cancelado_serie`); `agenda_maisblog_conteudo_mudou`.
  - `MeusEventos::pedir_alteracao(int $user_id, int $evento_id, string $texto): true|\WP_Error` — autor + `publish`; texto 1–1000 (`sanitize_textarea_field`); `Limite` 3/evento/24 h; anexa `{autor, em, texto}` a `_agenda_pedidos_alteracao` (últimos 20, `wp_slash`); `Emails::pedido_alteracao` para `destinatarios_curadoria` (só o dono se restrito); log `alteracao_pedida` (`caracteres`).
  - `MeusEventos::tratar_post(): void` (`agenda_maisblog_post_meus-eventos`): campo `agenda_acao` = `cancelar` | `pedir`; nonces `agenda_org_cancelar_<id>_<ocorrencia>` e `agenda_org_pedir_<id>`; PRG.
  - Tela: lista; `?cancelar=<id>[&data=<ocorrencia>]` (GET) mostra **só a confirmação** `Tem certeza que quer cancelar o evento "<título>"?` / `Tem certeza que quer cancelar a data de <dd/mm/aaaa> do evento "<título>"?`; `?pedir=<id>` mostra o formulário de texto; `?ver=<id>` mostra `Publico::render_evento` só para o autor (C7); links "Enviar evento", "Editar" (só `pode_editar`) e sair; bloqueado ⇒ aviso, sem editar.
  - `MeusEventos::vincular_por_email(int $user_id, string $email): int` em `agenda_maisblog_organizador_entrou` (decisão 14b): eventos com origem ≠ organizador e `_agenda_enviado_por_contato` igual ao e-mail ⇒ `post_author = $user_id`; log `vinculado_ao_organizador`.
  - Reativar (ruling 2): handler `admin_post_agenda_reativar` em `EventoMetabox` (nonce `agenda_reativar_<id>`, `agenda_curar`, `pode_ver` ⇒ senão `Item não encontrado.`; exige `_agenda_cancelado`; `reativar_serie`; log `reativado`; `agenda_maisblog_conteudo_mudou`); botão no metabox só quando cancelado.

- [ ] **Step 1: Testes que falham:** `test_lista_so_os_meus`; `test_rotulos_de_status`; `test_titulo_aparece_para_o_autor_de_restrito`; `test_get_de_cancelar_so_confirma`; `test_cancelar_data_e_serie_pelo_post`; `test_cancelar_ultima_data_marca_cancelado`; `test_cancelar_sem_nonce_nao_cancela`; `test_cancelar_evento_de_outro_recusado` e `test_cancelar_ocorrencia_de_outro_evento_recusada` (Review Focus 2); `test_pedir_alteracao_envia_e_registra_sem_texto_no_log`; `test_pedir_alteracao_de_restrito_vai_so_ao_dono`; `test_pedir_alteracao_de_outro_recusado`; `test_pedir_alteracao_limite`; `test_pre_visualizar_o_proprio_pendente` e `test_pre_visualizar_de_outro_nao`; `test_vincula_por_email_ao_entrar` e `test_nao_vincula_contato_diferente`; `test_reativar_desfaz_so_o_cancelamento_da_serie`; `test_cancelar_serie_duas_vezes_e_reativar_devolve_os_dias`; `test_reativar_exige_nonce_cap_e_cancelado`.
- [ ] **Step 2: Rodar** `$T --filter 'TestMeusEventos|TestOcorrencias|TestEventoMetabox'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Verificação manual** (item 6).
- [ ] **Step 6: Commit** `feat(agenda): meus eventos, cancelamento, pedido de alteração e reativação`

---

### Task 13: Lembrete diário de pendentes, dados pessoais (LGPD) e fechamento

**Files:**
- Create: `includes/Lembretes.php`, `includes/Privacidade.php`, `tests/TestLembretes.php`, `tests/TestPrivacidade.php`
- Modify: `includes/Cron.php`, `includes/Plugin.php`, `tests/TestCron.php` (`test_processa_em_lotes` com lote 5 e 6 eventos)

**Interfaces:**
- Consumes: `Emails::curadores/lembrete`, `Patrocinio::e_dono/meta_query_nao_restrito`, `Organizador`.
- Produces:
  - `Lembretes::enviar(\DateTimeImmutable $agora): int` — eventos `pending` com `_agenda_enviado_em` < `$agora − 2 dias`; um e-mail consolidado por destinatário de `Emails::curadores()`: não dono recebe só não restritos (`meta_query_nao_restrito`), dono recebe todos (`agenda_incluir_restritos`); nenhum item ⇒ nenhum e-mail; uma vez por dia (option `agenda_maisblog_lembrete_dia` = `Y-m-d`).
  - `Cron::lote(): int` = `apply_filters('agenda_maisblog_cron_lote', self::LOTE)` nos três usos de `self::LOTE`. `Cron::rodar()` chama `Lembretes::enviar($agora)` depois de `executar()`, em `try/catch` próprio com o mesmo `error_log`. Se a Task 7 criou contas antes do primeiro login (provedor que não cria conta), `rodar()` também apaga contas `e_so_organizador` sem `agenda_confirmado_em`, sem posts, com mais de 7 dias (`wp_delete_user`), em lote de 50.
  - `Privacidade::exportar(string $email, int $pagina = 1): array` e `Privacidade::apagar(string $email, int $pagina = 1): array` registrados em `wp_privacy_personal_data_exporters/erasers` (chave `agenda-maisblog`): user meta `agenda_*` e nome; eventos com `_agenda_enviado_por_contato` igual ao e-mail (nome/contato, inclusive a cópia em `_agenda_estado_log`); textos do autor em `_agenda_pedidos_alteracao`. Apagar: limpa `agenda_whatsapp`, `agenda_cidade`, `agenda_voce_e`, `agenda_optin`, `agenda_optin_em` (mantém `agenda_privacidade_em` como prova: `items_retained` com mensagem), `_agenda_enviado_por_*` e a cópia no snapshot, e o texto dos pedidos do autor (fica `[removido]`); eventos e conta permanecem.

- [ ] **Step 1: Testes que falham:** `test_sem_pendentes_nao_envia`; `test_pendente_ha_mais_de_2_dias_envia_consolidado`; `test_reenviado_recente_nao_entra`; `test_uma_vez_por_dia`; `test_restrito_so_no_lembrete_do_dono`; `test_rodar_chama_lembrete_mesmo_se_executar_falhar`; `TestCron::test_processa_em_lotes` (lote 5); (condicional) `test_conta_nunca_confirmada_apagada_apos_7_dias`; `test_exportador_e_apagador_registrados`; `test_exporta_organizador_e_terceiro`; `test_apaga_dados_e_mantem_evento` (meta, snapshot e pedidos sem o dado); `test_fluxo_completo_nao_deixa_dado_pessoal_no_log` (envia, reenvia, aprova, rejeita, cancela, pede alteração ⇒ nenhuma linha de `agenda_log` com e-mail, WhatsApp, nome ou texto do pedido).
- [ ] **Step 2: Rodar** `$T --filter 'TestLembretes|TestPrivacidade|TestCron'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Suíte completa** `$T` → todos PASS, sem avisos/deprecations.
- [ ] **Step 6: Atualizar** "Pendências para o Plano 3" no registro de execução (lista abaixo) e fazer a verificação humana.
- [ ] **Step 7: Commit** `feat(agenda): lembrete de pendentes e dados pessoais`

---

## Verificação humana (navegador real, wp-env em http://localhost:8888)

Para ver os e-mails localmente: `.wp-env.override.json` **só local** com um mu-plugin que grava os `wp_mail` em `wp-content/debug-emails.log` no ambiente `development`.

1. Entrar pelo provedor: e-mail → código/link → perfil → "meus eventos"; nenhuma URL com o e-mail; cookie de ~90 dias; `/wp-admin/` redireciona; sem barra de administração.
2. E-mail de um editor em `/agenda/entrar/`: tela igual, não entra; o `wp-login.php` continua igual (sem formulário do provedor) e protegido pelos plugins atuais.
3. Enviar evento no celular (375 px): busca de local, novo local, recorrência semanal, capa grande e pequena, foto de celular em pé, galeria com 5 arquivos; erro de validação mostra os valores de volta.
4. Lista de pendentes com dois curadores: aprovar no primeiro, tentar no segundo ⇒ "Já aprovado por…"; rejeitar exige motivo; "Revisar evento" do e-mail abre o evento e não aprova.
5. Curador sem `agenda_patrocinio`: evento que pediu patrocínio não aparece em Pendentes nem na busca; a foto dele não aparece na Biblioteca de Mídia.
6. "Meus eventos": cancelar data e evento (confirmação nomeia o que cancela; a agenda reflete na hora); pedir alteração chega por e-mail; "Reativar evento" no painel.

## Fora do Plano 2

Edição pelo organizador de evento aprovado e toda a máquina de edição pendente · consulta de CEP · telas próprias de fila/revisão · limpeza de uploads órfãos por cron · "Entrar com Google" (só o ponto de extensão) · níveis de patrocínio, validade, valor do acordo e destaques · mês/semana · `.ics` · JSON-LD · sitemap próprio · WP Rocket (só o gancho existe) · visual definitivo · telas "Organizadores"/"Registro" · migração do TEC · `uninstall.php` · instalação em produção.

## Pendências para o Plano 3 (anotar no registro de execução)

- **Instalar em produção o plugin de login escolhido na Task 5: só com autorização do Danillo.** Conferir que não mexe no `wp-login.php` nem nos plugins de proteção.
- WP Rocket: excluir `/agenda/entrar/`, `/agenda/enviar/`, `/agenda/meus-eventos/`; limpar a agenda em `agenda_maisblog_conteudo_mudou`.
- Produção: GD com WebP; `upload_max_filesize` ≥ 5M e `post_max_size` ≥ 26M; IP real atrás do firewall da Hostinger (`agenda_maisblog_ip`); REST `agenda-maisblog/v1` liberada; `wp_attachment_pages_enabled`; texto do aviso de privacidade; lista de curadores; `agenda_patrocinio` no usuário do Danillo; prazo de retenção.
- Herdados da Task 4 (ledger): Customizer, contagens, oráculos que exigem `edit_theme_options`.
- **B3** confirmado pelo Danillo antes de instalar.

---

## Mudanças em relação à versão anterior (19 tasks)

Removidos: edição pendente (`Edicoes`, `META_EDICAO` gravado, tokens de edição decidida, e-mail "edição recebida"); CEP (`Cep`, rota `/cep`); fila/revisão próprias (`Fila`, `FilaVista`, `RevisaoVista`, duplicatas, histórico do organizador na revisão, aba de locais); código de acesso próprio (`Acesso`, `EntrarTela` com token/cookie) — vira fallback; limpeza de órfãos por cron. Novos: avaliação do plugin de login (Task 5), "Pedir alteração" (Task 12), lista nativa de pendentes (Task 11). Mantidos e renumerados: fundação, upload, envio, tela de envio, meus eventos, lembrete, LGPD.
