# Agenda +blog — Plano 2: Comunidade (escopo reduzido) — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Organizadores entram por e-mail sem senha (plugin pronto, avaliado antes), enviam eventos por um formulário público com upload seguro, acompanham e cancelam em "Meus eventos" e pedem alteração por texto; curadores aprovam ou rejeitam na própria lista de eventos do painel; tudo registrado e avisado por e-mail.

**Architecture:** Plugin próprio `agenda-maisblog` (branch `feature/agenda-maisblog`). Login sem senha dos organizadores = **código de 6 dígitos por e-mail, implementação própria mínima** (`Comunidade\Acesso` + `Comunidade\Login`; decisão do dono 30/11/2026 — sem plugin de terceiros). Evento da comunidade = status nativo `pending` + `_agenda_origem = organizador`; aprovação só pelo bypass delimitado `Guarda::publicando_validado()`. **Depois de aprovado, o organizador não edita**: cancela (imediato) ou pede alteração (texto para os curadores). A fila é a lista nativa `edit.php?post_type=agenda_evento&post_status=pending` com ações de linha. Telas públicas sob `/agenda/` (rotas do plugin), miolo em `includes/Vista/*`, processamento em `includes/Comunidade/*`.

**Tech Stack:** PHP 8.2, WordPress 7.1 (mínimo 6.9), PHPUnit 9.6 + yoast/phpunit-polyfills 2.x, `@wordpress/env`. Um plugin de terceiros (login), fixado por versão no `.wp-env.json` e carregado no bootstrap dos testes. JS puro.

**Spec:** `docs/superpowers/specs/2026-11-28-agenda-comunidade-design.md` (autoridade, **com os cortes do dono de 29/11 abaixo**). Ledger: `.superpowers/sdd/2026-11-28-agenda-plano2-comunidade/progress.md`. Pre-flights: `preflight.md`, `preflight-v2.md` (mesma pasta). **Confie no código da branch.**

## Concluídas (não refazer)

| Task | Entrega | Commits |
|---|---|---|
| 1 | `EventoDados` (normalizar/validar/gravar/estado/diferencas/tocar/versao), `Admin\Avisos`, log sem dados pessoais | `26fdbd5..23f1fe1` |
| 2 | Guarda de publicação em `wp_insert_post_data`, `Guarda::publicando_validado(callable)`, evento no ar nunca despublicado por edição recusada, origem `organizador` pegajosa | `23f1fe1..74a165f` |
| 3 | Exclusão só lógica, cron nunca apaga, auditoria `lixeira`/`restaurado`/`excluido` | `74a165f..de8d87a` |
| 4 | Restrição de patrocínio (`Patrocinio::restrito/pode_ver/e_dono/atualizar_restrito`, `_agenda_restrito` que falha fechado, filtro de consultas do painel com opt-out de código `agenda_incluir_restritos`, `post.php` igual a inexistente, menus, `reindexar()`); versão já em `0.2.0` | `de8d87a..3ecefd7` |

Estado: 302 testes / 1358 asserções. A Task 6 sobe a versão para `0.2.1` (rotas novas); nenhuma outra task sobe de novo sem mudança de schema/papéis/rotas.

## Cortes do dono (29/11 — vinculantes)

1. Login dos organizadores: código de 6 dígitos por e-mail, **implementação própria mínima** (Task 8a/8b); nenhum plugin de terceiros (decisão do dono 30/11/2026). Equipe: senha + 2FA por app no Plano 3 (Wordfence Login Security, com autorização).
2. Organizador **não edita evento aprovado**: só cancela (data ou série, imediato, com confirmação) e "Pedir alteração" (texto por e-mail aos curadores — ou só ao dono se restrito — e registrado). Antes da aprovação (`pending`/`agenda_rejeitado`) edita a própria submissão, que fica/volta `pending`. Sem máquina de edição pendente.
3. Sem consulta de CEP. Local novo = campos simples (nome, rua, número, complemento, bairro, uma das 4 cidades), entra `pending` com o evento. Busca de local existente fica (`Locais::buscar` endurecido, endpoint com limite).
4. Fila = lista nativa do painel (visão "Pendentes"), ações "Aprovar"/"Rejeitar" (motivo obrigatório numa tela mínima). Primeira decisão vale; "já decidido por X" só **depois** de `Patrocinio::pode_ver`.
5. Cron: só o lembrete diário de pendentes há mais de 2 dias.
6. Ficam: formulário público com upload seguro, e-mails (layout único), "Meus eventos", exportador/apagador LGPD, checkbox de pedido de patrocínio roteando ao dono.
7. Execução: no máximo **2 rodadas de correção** por task depois da revisão (Critical sempre corrigido). Tasks dimensionadas para 1 implementador + 1 revisão.

## ESCOPO MVP (decisão do dono, 01/12/2026 — VINCULANTE; prevalece sobre o texto das tasks abaixo)

O plugin estava grande demais; o MVP entrega o ciclo completo **organizador envia → curador aprova/rejeita → evento aparece**, sem recursos de conforto:
- **Task 10 REDUZIDA:** manter `Locais::aprovar_pendente` e o endurecimento de `Locais::buscar` (limites de palavras/caracteres). **NÃO criar** `LocaisApi`/REST `agenda-maisblog/v1/locais` nem autocompletar em JS.
- **Notas de revisão da Task 10 (valem para a Task 13):** `Locais::aprovar_pendente` devolve `agenda_sem_local` **e** `agenda_sem_permissao` — tratar os dois; os handlers devem passar **sempre** o ID de um curador logado e verificado (nunca 0: `$ator = 0` significa "sistema" e dispensa a checagem de capability); aprovação concorrente pode registrar `local_aprovado` duas vezes (aceito; usar `Trava` se importar); local `pending` com `post_date` futuro vira `future` (improvável).
- **Contrato do `Envio` para a Task 12 (revisão da Task 11, vinculante):** (1) chamar `Envio::requisicao_cabe((int) $_SERVER['CONTENT_LENGTH'])` **antes** de verificar o nonce e de processar qualquer arquivo; (2) processar imagens (`Upload::da_requisicao`) **somente depois** de `Envio::validar` passar; (3) `Envio::enviar` é dono das imagens que recebeu em qualquer falha **antes** da gravação; a tela só limpa o que **nunca chegou** ao `enviar` (arquivo que falhou no processamento, recusa do `validar`) e **apenas com `Envio::descartar_soltas($user_id, $ids)`**, nunca `Upload::descartar` cru; (4) envolver `validar`/`enviar` em `try/catch \Throwable` na tela (podem lançar antes da gravação; a trava é liberada) e limpar com `descartar_soltas`; (5) omitir a chave `galeria_ids` para manter a galeria ou enviar `[]` para limpar (não enviar `''`); (6) o campo de patrocínio só vale na criação (na edição é ignorado — pré-preencher o checkbox como somente leitura); (7) cidade do evento × cidade do local novo não é cruzada pelo `Envio` — a tela deve alinhar (usar a cidade do local novo como cidade do evento ou validar na tela); (8) e-mails saem depois da trava; o retorno de `enviar` traz o que a confirmação precisa.
- **Task 11 (`Envio`):** o local do evento é **um local publicado escolhido por ID** ou **um local novo digitado** (nome, rua, número, complemento, bairro, cidade das 4) que entra `pending` junto com o evento; sem busca.
- **Task 12 (tela):** o local é um `<select>` renderizado no servidor com os locais publicados (`id`, nome, cidade — nunca CEP/rua) + opção "Outro local" que mostra os campos do local novo; **sem JavaScript obrigatório**. Também entra um helper `Contato::linha(): string` (WhatsApp/e-mail de contato do curador via filtros `agenda_maisblog_contato_whatsapp` e `agenda_maisblog_contato_email`, padrão = e-mail do admin) usado na **tela de confirmação** e nos e-mails `evento_recebido` e `aprovado`: "Precisa cancelar ou mudar algo? Fale com a gente: …". É o substituto de "Meus eventos".
- **Task 13 (aprovar/rejeitar na lista nativa de pendentes do painel): MANTIDA** — é o equivalente do fluxo da Abeeólica: o curador recebe e-mail ("novo evento"), abre a fila de pendentes no painel do WordPress, aprova ou rejeita (motivo obrigatório) e o organizador recebe e-mail com o resultado.
- **Tasks 14 e 15: REMOVIDAS do MVP** (reativar evento cancelado, vínculo por e-mail, "Meus eventos"). Não implementar; fica registrado para uma versão futura. Onde outras tasks citam `MeusEventos`, `pedido_alteracao` por esse caminho ou `Links::meus_eventos`, usar o contato de `Contato::linha()` no lugar; `/agenda/meus-eventos/` continua existindo (Task 6) mas só mostra "em breve + contato" — **não construir listagem**.
- **Task 16 REDUZIDA:** manter `Lembretes` (pendentes > 2 dias), `Privacidade::exportar/apagar` (LGPD), `Cron::lote()` configurável, remoção de contas pré-criadas nunca confirmadas (7 dias) e de uploads órfãos (7 dias). **ADIAR** (registrar como pendência com prazo): aviso e exclusão de contas inativas há 24 meses e apagamento de `enviado_por_*` 12 meses após a última data — **devem ser feitos antes de 12 meses do lançamento**.
- **Plano 3 NÃO encolhe nos pontos que o dono exige:** calendário em grade **mensal e semanal**, arquivo **.ics** (adicionar ao calendário) e **níveis de destaque** (patrocinado / destaque da cidade / destaque regional) continuam obrigatórios.

---

## Global Constraints

- Tudo em `wordpress/agenda-maisblog/` (caminhos relativos a essa pasta). Namespace `MaisBlog\Agenda`, text domain `agenda-maisblog`, meta `_agenda_*`, user meta `agenda_*`. Português em telas e e-mails.
- Testes: `T="npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit"` (dentro de `wordpress/agenda-maisblog/`, Docker aberto). Base `AgendaTestCase`. **Nenhum e-mail sai de teste** (`AgendaTestCase::capturar_emails()`, Task 7). Cookies de auth: `add_filter('send_auth_cookies','__return_false')`; para checar validade, observar a ação `set_logged_in_cookie`. Cabeçalhos HTTP não são observáveis no CLI: teste a ação do plugin que antecede a chamada. Redirect + `exit` via `SaiuException` no filtro `wp_redirect`. Upload em teste: filtro `agenda_maisblog_e_upload` → `true` (Task 9).
- **Nada em produção.** Não tocar em Novamira, The Events Calendar, `wp-login.php`, Login Lockdown, Login Security Captcha.
- Nenhum dado pessoal no `agenda_log` (só IDs, nomes de campos, motivos de rejeição, contagens).
- Todo handler: nonce + capability/posse no servidor, entrada `wp_unslash` + sanitização, `wp_slash()` ao gravar título/conteúdo/arrays, saída escapada; cada proteção com teste que falha sem ela.
- Item inexistente, de outro tipo ou restrito para não dono ⇒ **uma única resposta** `WP_Error('agenda_nao_encontrado', 'Item não encontrado.')`, checada **antes** de status, decisão ou versão.
- Em caminhos de organizador, e-mail e log, ler o título com `get_post_field('post_title', $id)` — nunca `get_the_title()`.
- Evento criado pelo `Envio` passa `_agenda_origem` e `_agenda_pediu_patrocinio` em `meta_input` do `wp_insert_post`. Termos de local/evento do organizador com `wp_set_object_terms` (nunca `tax_input`, que o núcleo descarta sem `assign_terms`).
- Consultas internas do plugin que precisam ver restritos usam `agenda_incluir_restritos => true` e nunca combinam vários tipos com `post__in`.
- Páginas `/agenda/entrar/`, `/agenda/enviar/`, `/agenda/meus-eventos/`: `Paginas::sem_cache()` + `noindex`; nenhum dado pessoal em URL.
- Toda mudança pública de evento (aprovar, cancelar data/série — organizador **e** curador —, reativar) dispara `do_action('agenda_maisblog_conteudo_mudou', $evento_id)`.
- E-mails só por `wp_mail`, HTML pelo cabeçalho do próprio envio, layout único, um botão, um `wp_mail` por destinatário. Link de e-mail **abre** o painel, nunca aprova.
- Marcação BEM e variáveis CSS existentes; **sem investimento visual**.
- Limites (constantes, filtráveis): envios 5 eventos novos/organizador/24 h (consumidos só em sucesso); 30 imagens/usuário/24 h; busca de locais 30/min/usuário; pedidos de alteração 3/evento/24 h; contas pré-criadas 10/IP/hora; imagem ≤ 5 MB, JPG/PNG/WebP, capa ≥ 800×450, ≤ 6000 px/lado e ≤ 24 MP; galeria ≤ 4; título ≤ 120; descrição ≤ 5000; motivo de rejeição e pedido de alteração 1–1000.

### ✅ Decisão do dono B3 (resolvida em 30/11/2026)

**B3 — DECIDIDO PELO DANILLO (30/11/2026): só o dono aprova eventos pagos.** Evento **pago** (`_agenda_gratuito` ≠ '1') de origem **organizador** é **restrito ao dono**, mesmo sem pedido de patrocínio: some para os outros curadores (fila, lista, e-mails, URL direta) exatamente como um patrocinado. Implementação: **uma condição** em `Patrocinio::restrito()` ("origem organizador e não gratuito"), feita na **Task 7**; `_agenda_gratuito` e `_agenda_origem` passam a ser chaves-fonte do `_agenda_restrito` derivado (recalculado quando mudam). Eventos cadastrados por curador continuam como antes (pago de terceiro já exige `agenda_patrocinio`). O teste da Task 13 passa a ser `test_pago_da_comunidade_restrito_ao_dono`.

### Decisões do dono (rulings)

1. Edição de evento no ar pelo curador que falha na validação não o tira do ar (já entregue, Task 2).
2. "Reativar evento" só para curador, com confirmação e log (Task 14).
3. `agenda_patrocinio` só no usuário do Danillo, nunca em papel (Task 4).
4. Dados pessoais só em user/post meta, cobertos pelo exportador/apagador do WP. **Prazos de retenção — DECIDIDOS pelo Danillo (30/11/2026):** conta de organizador sem login há **24 meses** ⇒ e-mail de aviso e, 30 dias depois sem login, exclusão (dados pessoais apagados; eventos ficam, sem autor identificável); aceite do aviso de privacidade guardado junto com a conta; opt-in de novidades até ele desmarcar; **nome/contato de terceiros** (`enviado_por_*`, cadastro pelo curador) apagados **12 meses após a última ocorrência** do evento; conta pré-criada nunca usada ⇒ **7 dias**; `agenda_log` guarda só IDs (sem nome/contato), sem prazo (auditoria). A rotina de retenção entra na Task 16 (cron diário, idempotente, com testes).
5. Página `/agenda/` existente no site real: Plano 3.

### Decisões do construtor (custo se estiver errada)

- **C1** Imagens só são processadas depois de validar os campos; se o envio falhar depois, o handler apaga os anexos que criou naquela requisição; ao trocar capa/galeria de submissão pendente, os anexos substituídos do próprio usuário são apagados. Sem cron de órfãos. Custo: reescolher imagens após erro.
- **C2** Anexos da comunidade (`_agenda_upload`) fora da Biblioteca de Mídia para todos menos o dono. Custo: editor pede a foto ao dono.
- **C3** Aprovar = link de ação com nonce e `versao` na linha da lista (como "Lixeira"); rejeitar abre tela mínima com motivo. Custo: baixo.
- **C4** Texto do "Pedir alteração" em post meta `_agenda_pedidos_alteracao` (últimos 20) e no e-mail; log só com o tamanho; coberto pelo apagador LGPD. Custo: baixo.
- **C5** Pedido de patrocínio só no envio; depois, pelo "Pedir alteração". O ramo de `META_EDICAO` em `Patrocinio::restrito()` fica (não é mais gravado; inofensivo). Custo: baixo.
- **C6** Destinatários "curadores" = todos com `agenda_curar`, filtro `agenda_maisblog_destinatarios_curadoria`. Custo: e-mail demais para editores.
- **C7** Pré-visualização do próprio pendente em `/agenda/meus-eventos/?ver=<id>`. Custo: baixo.
- **C8** O papel de organizador só é dado depois de um login **pelo provedor** (nunca a quem entra pelo `wp-login.php`), e contas só são pré-criadas para e-mails novos (marcadas `agenda_pre_criado`); a limpeza de 7 dias só apaga essas. Custo: baixo.

## Review Focus

1. **Troca depois de abrir a lista:** o organizador edita a submissão pendente entre o curador carregar a lista e clicar "Aprovar" ⇒ recusado ("o evento mudou"). Testes: Task 13 `test_versao_desatualizada_recusada`, Task 11 `test_escrita_do_organizador_respeita_a_trava`.
2. **Adulteração de ID:** organizador edita submissão de outro, cancela evento/ocorrência de outro, pede alteração de evento alheio ou anexa imagem de outra pessoa ⇒ recusado sem efeito. Testes: Tasks 11 e 15.
3. **Arquivo malicioso:** PHP/SVG renomeado `.jpg`, JPEG com PHP anexado, GIF, imagem gigante em pixels ⇒ recusado ou regravado sem o conteúdo embutido, nome aleatório, privado até aprovar. Testes: Task 9.
4. **Conta da equipe pelo login por e-mail / link queimado por scanner:** curador/editor/admin pede código/link ⇒ não entra por esse caminho (14c) e a resposta é igual; o `wp-login.php` não ganha atalho; GET de link não autentica. Testes: Tasks 5 e 8.
5. **Patrocínio vazando:** curador sem `agenda_patrocinio` aprova/rejeita por ID, vê "já decidido por X", recebe e-mail ou vê a foto na Biblioteca de Mídia de evento restrito ⇒ mesma resposta de inexistente. Testes: Tasks 7, 9 e 13.

---

## File Structure

```
wordpress/agenda-maisblog/
├── .wp-env.json                       + plugin de login escolhido (zip do wordpress.org, versão fixa)
├── includes/
│   ├── Trava.php · Emails.php · Curadoria.php · Lembretes.php · Privacidade.php     NOVOS
│   ├── Comunidade/Links.php · Paginas.php · Organizador.php · Limite.php · Login.php
│   │   · Upload.php · LocaisApi.php · Envio.php · EnvioTela.php · MeusEventos.php    NOVOS
│   │   · (só no fallback) Acesso.php
│   ├── Admin/ListaPendentes.php · Admin/RejeitarVista.php                           NOVOS
│   ├── Vista/EntrarVista.php · EnvioVista.php · MeusEventosVista.php                NOVOS
│   └── (modificados) Plugin.php · Tipos.php · Publico.php · Locais.php · Ocorrencias.php · Cron.php
│       · EventoDados.php (ctx local_novo) · Patrocinio.php (ocultar_titulo do autor) · Guarda.php (texto)
│       · Admin/EventoMetabox.php · Admin/EventoMetaboxVista.php
├── templates/comunidade.php · templates/emails/layout.php       NOVOS
├── assets/comunidade.js (NOVO) · assets/agenda.css (+ formulário mínimo) · assets/admin.js (+ reativar)
└── tests/  bootstrap.php (carrega o provedor) · Fabrica.php (+ organizador, imagem, arquivo, capa) · Test*.php novos
Registro da avaliação: .superpowers/sdd/2026-11-28-agenda-plano2-comunidade/avaliacao-login.md
```

Dependências: 5 → 8; 6 → 7 → 8; 7 → 9, 10; 9, 10 → 11 → 12; 10, 11 → 13; 8 → 14; 11, 13, 14 → 15; 8, 13 → 16.

---

### Task 5: ~~Avaliação do plugin de login sem senha~~ — CANCELADA (decisão do dono, 30/11/2026)

Decisão do Danillo após pesquisa própria e a nossa: **nenhum plugin de terceiros** para o login dos organizadores. Motivos: o gênero (código/link por e-mail) tem histórico de falhas graves de burla de autenticação; OneCode Login é novo e sem histórico; Passwordless Login (Cozmoslabs) é só link por e-mail (scanners de e-mail queimam o link — critério 2b/spec decisão 7). **`provedor = proprio`**: a Task 8 é executada como **8a + 8b** (código de 6 dígitos próprio, mínimo, já especificado abaixo). Organizadores têm conta de baixo privilégio (só enviam eventos que ficam pendentes), então código por e-mail é proporcional (mesma força do "esqueci a senha"). **Equipe (curadores/editores/admins)** continua com senha e ganha **2FA por aplicativo** no Plano 3 (Wordfence Login Security, gratuito — instalar no site só com autorização). Passkeys: melhoria futura.
**O executor começa pela Task 6.** Nenhum arquivo desta task é criado.

---

### ✅ Task 6: Rotas da comunidade, links e o papel do organizador

**Files:**
- Create: `includes/Comunidade/Links.php`, `Comunidade/Paginas.php`, `Comunidade/Organizador.php`, `templates/comunidade.php`, `tests/TestPaginasComunidade.php`, `tests/TestOrganizador.php`
- Modify: `includes/Publico.php`, `includes/Plugin.php`, `agenda-maisblog.php` (versão `0.2.1`), `tests/Fabrica.php` (`organizador(array $meta = [], bool $perfil = true): int`)

**Interfaces:**
- Consumes: `Patrocinio::e_dono`, `Log::registrar`.
- Produces:
  - `Publico::REGRA_COMUNIDADE = '^agenda/(entrar|enviar|meus-eventos)/?$'` → `index.php?agenda_pagina=$matches[1]`; `sanear_requisicao` aceita a página só quando essa regra casou; `Publico::e_pagina_agenda(?\WP_Query $q = null): bool` (com a consulta recebida em `ajustar_flags_da_lista`, `sem_404_na_lista`, `pular_consulta_principal`; global em `template`, `titulo`, `enfileirar`; `redirecionar_cidade`, `classes_do_corpo`, `filtros_atuais` seguem com `e_lista()`).
  - `Links::entrar(string $volta = ''): string`, `Links::enviar(int $editar = 0): string`, `Links::meus_eventos(array $args = []): string`, `Links::pendentes(): string` (`edit.php?post_type=agenda_evento&post_status=pending`), `Links::editar_no_painel(int $id): string`, `Links::volta_segura(string $volta): string` (só `/agenda/enviar/…` e `/agenda/meus-eventos/…`; senão meus-eventos).
  - `Paginas::despachar(): void` (`template_redirect` prioridade 5) nas três páginas: `Paginas::sem_cache()` (dispara `agenda_maisblog_sem_cache` e chama `nocache_headers()`); `enviar`/`meus-eventos` sem login ou com perfil incompleto ⇒ `Links::entrar(<atual>)`; `entrar` logado e completo ⇒ `volta_segura`; `entrar` logado incompleto ⇒ sem redirecionar (a Task 8 mostra o perfil); POST ⇒ `do_action("agenda_maisblog_post_{$pagina}")`. `Paginas::render(string $pagina): string` = filtro `agenda_maisblog_render_{$pagina}`. `Paginas::noindex(array $robots): array` em `wp_robots`.
  - `Organizador::PAPEL = 'agenda_organizador'`; `e_conta_da_equipe(int|string $usuario_ou_email): bool` (`edit_posts`, `agenda_curar`, `manage_options` ou `Patrocinio::e_dono`); `criar_novo(string $email): int|\WP_Error` (só e-mail **sem conta**; `user_login`/`user_nicename` aleatórios `org_<12>`/`org-<12>`; papel organizador; meta `agenda_pre_criado = 1`; e-mail existente ⇒ `WP_Error('agenda_conta_existe')`); `tornar_organizador(int $id): bool` (não equipe ⇒ `add_role`, mantendo os demais); `e_so_organizador(int $id): bool`; `perfil_completo(int $id): bool` (equipe conta como completo); `salvar_perfil(int $id, array $dados): true|\WP_Error`; `bloqueado(int $id): bool`; `bloquear(int $alvo, int $ator, bool $sim): true|\WP_Error` (log `organizador_bloqueado`/`_desbloqueado`, tipo `usuario`). User meta: `first_name`/`display_name`, `agenda_whatsapp` (dígitos 10–13), `agenda_cidade` (4 slugs ou `outra`), `agenda_voce_e` (`produtor|casa_espaco|artista|escola|poder_publico|outro`), `agenda_privacidade_em` (obrigatório), `agenda_optin` (padrão falso) + `agenda_optin_em`, `agenda_bloqueado`, `agenda_confirmado_em`, `agenda_pre_criado`. `Organizador::bloquear_painel()` em `admin_init` (fora de ajax ⇒ `wp_safe_redirect(Links::meus_eventos())`); `show_admin_bar` falso para eles.

- [ ] **Step 1: Testes que falham:** `test_rotas_das_tres_paginas`; `test_query_string_nao_sequestra`; `test_paginas_sem_cache_e_noindex` (`did_action('agenda_maisblog_sem_cache')`); `test_enviar_sem_login_vai_para_entrar_com_volta`; `test_entrar_logado_completo_vai_para_volta` e `test_entrar_logado_incompleto_nao_redireciona`; `test_volta_segura_recusa_externo`; `TestOrganizador`: `test_conta_da_equipe`, `test_criar_novo_sem_derivar_do_email_e_marca_pre_criado`, `test_criar_novo_recusa_email_existente`, `test_tornar_organizador_mantem_assinante`, `test_equipe_nao_vira_organizador`, `test_salvar_perfil_valida`, `test_optin_desmarcado_por_padrao_e_data_quando_marcado`, `test_bloquear_so_organizador_e_loga`, `test_organizador_redirecionado_do_painel`, `test_ajax_e_curador_nao_redirecionados`, `test_sem_barra_de_admin`.
- [ ] **Step 2: Rodar** `$T --filter 'TestPaginasComunidade|TestOrganizador|TestPublico'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Commit** `feat(agenda): rotas da comunidade e papel do organizador`

---

### ✅ Task 7: Trava, limites, e-mails e título para o autor

**Files:**
- Create: `includes/Trava.php`, `includes/Comunidade/Limite.php`, `includes/Emails.php`, `templates/emails/layout.php`, `tests/TestTrava.php`, `tests/TestEmails.php`
- Modify: `includes/Patrocinio.php` (`ocultar_titulo`; `restrito()` com a condição B3; chaves-fonte `_agenda_gratuito`/`_agenda_origem`), `tests/AgendaTestCase.php` (`capturar_emails(): void`, `emails(): array` via `pre_wp_mail`), `tests/TestPatrocinio.php` (teste frágil)

**Interfaces:**
- Consumes: `Patrocinio::restrito/e_dono`, `Links::*`, `Ocorrencias::do_evento`.
- Produces:
  - `Patrocinio::ocultar_titulo`: o autor do evento (`post_author === usuário atual`) vê o título.
  - `Patrocinio::restrito()` (B3, decisão do dono): também verdadeiro quando `_agenda_origem === 'organizador'` **e** `_agenda_gratuito` ≠ '1'. `_agenda_gratuito` e `_agenda_origem` entram na lista de chaves-fonte do `_agenda_restrito` (recalcula em `added/updated/deleted_post_meta`; `delete_post_meta_by_key` ⇒ `reindexar()`).
  - `Trava::executar(string $chave, callable $fn): mixed|\WP_Error` — `GET_LOCK(<prefixo>agenda_<hash curto>, 5)`/`RELEASE_LOCK` em `finally`; sem trava ⇒ `WP_Error('agenda_ocupado', 'Outra pessoa está mexendo neste item agora. Tente de novo.')`; filtro `agenda_maisblog_trava_obtida` (seam).
  - `Limite::consumir(string $chave, int $maximo, int $janela_s): bool` (dentro de `Trava`; transiente `agenda_lim_<hash>`); `Limite::disponivel(string $chave, int $maximo): bool`; `Limite::ip(): string` (`REMOTE_ADDR`, filtro `agenda_maisblog_ip`); `Limite::chave_ip(string $prefixo): string` (HMAC).
  - `Emails::enviar(string $para, string $assunto, array $conteudo): bool` (`titulo`, `paragrafos`, `linhas`, `imagem`, `botao`; tudo escapado; assunto sem `\r\n`/tags; `Content-Type` só no próprio envio). `Emails::curadores(bool $so_donos = false): string[]` (`so_donos` ⇒ filtrado por `Patrocinio::e_dono`); `Emails::destinatarios_curadoria(int $evento_id): string[]` = `curadores(Patrocinio::restrito($id))`. Mensagens: `evento_recebido(int $id)` · `novo_evento_curadores(int $id)` (capa, título, primeira data, cidade, nome de quem enviou; botão "Revisar evento" ⇒ `Links::editar_no_painel`) · `aprovado(int $id)` · `rejeitado(int $id, string $motivo)` (botão ⇒ `Links::enviar($id)`) · `pedido_alteracao(int $id, string $texto)` · `lembrete(string $para, array $itens)` (botão ⇒ `Links::pendentes`). Organizador = e-mail do `post_author`; títulos por `get_post_field`.

- [ ] **Step 1: Testes que falham:** `test_autor_ve_o_titulo_do_proprio_restrito_pendente` (outro curador continua vendo vazio); B3: `test_pago_de_organizador_e_restrito_sem_pedido_de_patrocinio`, `test_gratuito_de_organizador_nao_e_restrito`, `test_pago_cadastrado_por_curador_nao_muda` (regra antiga intacta), `test_mudar_gratuito_recalcula_restrito` (pago→gratuito e volta, pela meta real); corrigir `test_get_post_item_com_object_type_de_taxonomia_nao_e_interceptado` para usar um ID livre nas duas tabelas (passa sozinho com `--filter`); `TestTrava`: `test_executa_e_libera_apos_excecao`, `test_trava_ocupada`, `test_consome_ate_o_maximo_e_reabre`, `test_disponivel_nao_consome`, `test_chave_de_ip_nao_contem_o_ip`; `TestEmails`: `test_layout_escapa_e_assunto_sem_quebra`, `test_um_wp_mail_por_destinatario`, `test_destinatarios_restrito_so_dono` (cap de papel não conta), `test_revisar_evento_so_abre_o_painel` (sem `_wpnonce`/`action=`), `test_rejeitado_leva_o_motivo`, `test_content_type_nao_vaza`, `test_titulo_vem_do_post_mesmo_restrito`.
- [ ] **Step 2: Rodar** `$T --filter 'TestTrava|TestEmails|TestPatrocinio'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Commit** `feat(agenda): trava, limites e e-mails da agenda`

---

### ✅ Task 8: Login integrado e primeiro acesso — executar como **8a** (`Acesso`, código próprio) e **8b** (tela e perfil) [decisão: `provedor = proprio`]

**Files:**
- Create: `includes/Comunidade/Login.php`, `includes/Vista/EntrarVista.php`, `tests/TestLogin.php`
- Modify: `includes/Plugin.php`, `assets/agenda.css` (`.agenda-form*` mínimo)

**Interfaces:**
- Consumes: `Acesso` (8a, em vez de provedor externo — ignorar as menções a "provedor" abaixo, que passam a significar `Acesso`); `Organizador::*`, `Limite`, `Links`, `Paginas` (`agenda_maisblog_render_entrar`, `agenda_maisblog_post_entrar`).
- Produces:
  - `Login::provedor(): string`.
  - `Login::recusar_equipe(...)` no gancho de recusa do provedor: `Organizador::e_conta_da_equipe` ⇒ recusa sem diferença visível (se o provedor permitir, envia o aviso "sua conta entra pelo login do painel" com `wp_login_url()`). Se o provedor tiver validade de 30 min, ajustar para 15 pelo filtro registrado na Task 5.
  - `Login::apos_login(int $user_id): void` ligado **só** ao gancho pós-login do provedor (ou, se ele só disparar `wp_login`, a `wp_login` condicionado a uma flag de requisição marcada pelo fluxo de `/agenda/entrar/`): não equipe ⇒ `Organizador::tornar_organizador`, `agenda_confirmado_em` na primeira vez, apaga `agenda_pre_criado`; se o provedor não usa lembrar (critério 7b) e é `e_so_organizador` ⇒ `wp_set_auth_cookie($id, true, is_ssl())`; `do_action('agenda_maisblog_organizador_entrou', $id, $user->user_email)`.
  - `Login::validade_do_cookie(int $s, int $user_id, bool $lembrar): int` em `auth_cookie_expiration` ⇒ `90 * DAY_IN_SECONDS` para `e_so_organizador` com lembrar.
  - Se o provedor **não** cria conta: `Login::preparar_conta(string $email): void` antes de entregar ao provedor — `Limite` 10/IP/hora; `Organizador::criar_novo` **só** para e-mail sem conta (conta existente nunca é alterada aqui); resposta idêntica.
  - Tela `/agenda/entrar/` (`EntrarVista::render(array $estado): string`): sem login ⇒ formulário do provedor + `do_action('agenda_maisblog_login_opcoes')`; logado e perfil incompleto ⇒ etapa **perfil** (nome, WhatsApp, cidade, "você é", aceite obrigatório com link para `get_privacy_policy_url()` filtrável por `agenda_maisblog_aviso_privacidade_url`, opt-in **desmarcado**); POST do perfil: nonce `agenda_perfil`, `salvar_perfil`, depois `Links::volta_segura`.
  - `wp-login.php` intacto: desligar no provedor qualquer formulário/atalho ali (configuração ou filtro registrado na Task 5).
- **Fallback `proprio` (Task 5 sem vencedor):** esta task vira **8a** — `Comunidade/Acesso.php`: `pedir_codigo(string $email, string $ip): void`, `verificar(string $email, string $codigo, string $ip): int|\WP_Error`, `entrar(int $user_id): true|\WP_Error` (código de 6 dígitos com `random_int`, HMAC em transiente, 15 min, uso único, 5 tentativas dentro de `Trava`, limites por e-mail 3/15 min e IP 10/h, equipe recusada com resposta idêntica, e-mail fora da URL por token em transiente + cookie HttpOnly; testes de força bruta, reuso, expiração e resposta idêntica) — e **8b** — tudo o que está acima, ligado a `Acesso` em vez do provedor.

- [ ] **Step 1: Testes que falham:** `test_editor_nao_entra_por_email` e `test_resposta_igual_para_equipe_e_organizador` (Review Focus 4); `test_primeiro_login_pelo_provedor_vira_organizador_e_dispara_acao`; `test_assinante_que_entra_pelo_wp_login_nao_muda` (`wp_signon` comum: papéis iguais, sem redirect do painel); `test_cookie_de_90_dias_so_para_organizador` (expiração na ação `set_logged_in_cookie` ≈ agora + 90 dias; curador e admin inalterados); `test_perfil_incompleto_mostra_perfil_sem_redirecionar`; `test_perfil_sem_aceite_nao_salva`; `test_nonce_invalido_no_perfil_nao_salva`; `test_perfil_salvo_vai_para_volta_segura`; `test_render_tem_ponto_de_extensao`; `test_wp_login_php_sem_formulario_do_provedor` (render de `login_form` sem a marcação do provedor); se o provedor não cria conta: `test_preparar_conta_nao_toca_conta_existente` e `test_preparar_conta_limite_por_ip`.
- [ ] **Step 2: Rodar** `$T --filter 'TestLogin|TestProvedorLogin'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Verificação manual** (itens 1–2).
- [ ] **Step 6: Commit** `feat(agenda): login sem senha integrado e primeiro acesso`

---

> **Notas da revisão da Task 6 (30/11) para as Tasks 8a, 8b, 11 e 15:** (1) `Acesso::pedir_codigo/entrar` devem recusar `Organizador::bloqueado` e chamar `Organizador::criar_novo` **dentro de `Trava`** (corrida check-then-insert; o WP não tem índice único de e-mail); classificar a equipe com `Organizador::e_conta_da_equipe` (já normaliza espaços/caixa); ao bloquear, considerar `WP_Session_Tokens::destroy_all`. (2) `MeusEventos::cancelar`/`pedir_alteracao` devem recusar bloqueados. (3) Task 8b/11 decidem se `enviar`/`meus-eventos` exigem `e_so_organizador || e_conta_da_equipe` (hoje o portão é "logado + perfil completo": um assinante comum que complete o perfil entraria). (4) Organizador não edita a própria conta (cap `edit_user` negada + senhas de aplicação desligadas — Task 6, rodada 1). (5) **Task 8b:** bloquear o "esqueci a senha" e o login por senha para `e_so_organizador` (`allow_password_reset` ⇒ false; `wp_authenticate_user` recusa organizador-só e bloqueado) — senão o organizador contorna o código, os limites e o bloqueio por `wp-login.php`.

---

### ✅ Task 9: Upload seguro de imagens

**Files:**
- Create: `includes/Comunidade/Upload.php`, `tests/TestUpload.php`
- Modify: `includes/Plugin.php`, `tests/Fabrica.php` (`imagem(string $mime, int $w, int $h): string`, `arquivo(string $conteudo, string $ext): string`)

**Interfaces:**
- Consumes: `Patrocinio::e_dono`.
- Produces:
  - `Upload::processar(string $caminho, string $nome_original, int $user_id, string $papel): int|\WP_Error` (`capa|galeria`) — `require_once` de `wp-admin/includes/image.php` e `file.php`; ≤ 5 MB; `finfo` **e** `wp_getimagesize` concordam em `image/jpeg|png|webp`; pelo cabeçalho ≤ 6000 px/lado e ≤ 24 MP **antes** de decodificar; capa ≥ 800×450; `wp_raise_memory_limit('image')`; editor **só GD** (filtro `wp_image_editors` durante a chamada; sem GD ⇒ `agenda_upload_editor`); `maybe_exif_rotate()`; grava `agenda-<wp_generate_password(20,false)>.<ext do mime>`; `wp_insert_attachment` (`post_title = 'Imagem enviada'`, `private`, parent 0, autor); meta `_agenda_upload = $user_id`. Mensagens: `Envie uma imagem JPG, PNG ou WebP.` · `A imagem pode ter no máximo 5 MB.` · `A capa precisa ter pelo menos 800 × 450 pixels.` · `Imagem grande demais.`
  - `Upload::da_requisicao(array $arquivo, int $user_id, string $papel): int|\WP_Error` — `UPLOAD_ERR_*` com mensagens; `apply_filters('agenda_maisblog_e_upload', is_uploaded_file($tmp), $tmp)` (produção nunca filtra); depois `processar`.
  - `Upload::pertence(int $anexo_id, int $user_id): bool`; `Upload::vincular(int $evento_id, array $ids): void`; `Upload::publicar(int $evento_id, array $ids): void` (`inherit`); `Upload::descartar(array $ids): void` (`wp_delete_attachment(..., true)`).
  - `Upload::fora_da_biblioteca(\WP_Query $q): void` em `pre_get_posts` (painel, consultas de `attachment`) e `Upload::fora_da_biblioteca_ajax(array $args): array` em `ajax_query_attachments_args` (acrescenta `meta_query` `_agenda_upload NOT EXISTS`), ambos só para não dono (C2).

- [ ] **Step 1: Testes que falham** (fora do painel): `test_aceita_jpg_png_webp` (WebP `markTestSkipped` sem suporte); `test_recusa_php_renomeado_jpg`, `test_recusa_svg_renomeado_jpg`, `test_recusa_gif`; `test_jpeg_com_php_anexado_e_regravado_sem_o_payload`; `test_recusa_mais_de_5mb`; `test_capa_pequena_recusada_galeria_aceita`; `test_recusa_acima_de_24mp_sem_decodificar`; `test_nome_aleatorio_titulo_neutro_e_privado`; `test_rest_media_nao_lista_upload_privado`; `test_biblioteca_esconde_upload_da_comunidade_para_nao_dono` e `test_modal_de_midia_ajax_esconde_para_nao_dono` (dono vê nos dois); `test_da_requisicao_recusa_arquivo_que_nao_veio_de_upload` (sem o filtro) e `test_da_requisicao_com_seam_processa`; `test_pertence_publicar_e_descartar`.
- [ ] **Step 2: Rodar** `$T --filter TestUpload` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): upload seguro de imagens`

---

### ✅ Task 10: Locais — busca endurecida, endpoint e aprovação de local pendente

**Files:**
- Create: `includes/Comunidade/LocaisApi.php`, `tests/TestLocaisApi.php`
- Modify: `includes/Locais.php`, `includes/Plugin.php`, `tests/TestLocais.php` (se usar > 5 palavras)

**Interfaces:**
- Consumes: `Limite::consumir`.
- Produces:
  - `Locais::buscar(string $termo, int $limite = 10)` — 60 caracteres, ≤ 5 palavras, palavras < 2 caracteres ignoradas (nenhuma ⇒ `[]`).
  - `Locais::aprovar_pendente(int $local_id, int $ator): true|\WP_Error` — `pending` com exatamente uma das 4 cidades ⇒ `publish` (log `local_aprovado`); já publicado ⇒ `true`; outra coisa ⇒ `agenda_sem_local`.
  - REST `agenda-maisblog/v1` `GET /locais?q=` — logado; `Limite` 30/min por usuário ⇒ 429; devolve só `{id, nome, cidade}`.

- [ ] **Step 1: Testes que falham:** `test_buscar_corta_termo_e_palavras`; `test_buscar_ignora_palavras_curtas`; `test_rest_exige_login`; `test_rest_limite_429`; `test_rest_sem_endereco`; `test_aprovar_pendente_exige_uma_cidade`; `test_aprovar_pendente_ja_publicado_ok`.
- [ ] **Step 2: Rodar** `$T --filter 'TestLocaisApi|TestLocais'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): busca de locais endurecida e aprovação de local pendente`

---

### ✅ Task 11: Envio — regras de domínio (`Envio`)

**Files:**
- Create: `includes/Comunidade/Envio.php`, `tests/TestEnvio.php`
- Modify: `includes/EventoDados.php` (ctx `local_novo`), `includes/Tipos.php` (meta `_agenda_enviado_em`), `tests/Fabrica.php` (`capa(int $post_id, int $autor = 0): int`)

**Interfaces:**
- Consumes: `EventoDados::normalizar/validar/gravar/tocar/versao/CAMPOS_PESSOAIS`, `Upload::pertence/vincular/descartar`, `Organizador::bloqueado`, `Limite`, `Trava`, `Emails::evento_recebido/novo_evento_curadores`, `Recorrencia::gerar`, `Ocorrencias::sincronizar`, `Log::registrar`.
- Produces:
  - `EventoDados::validar` aceita ctx `local_novo => true` (pula a checagem de local; o `Envio` já validou os campos do local novo).
  - `Envio::pode_editar(int $user_id, int $evento_id): bool` — `agenda_evento`, autor, status `pending|agenda_rejeitado|draft` (**nunca `publish`**), não bloqueado.
  - `Envio::validar(int $user_id, array $dados, int $evento_id = 0): array|\WP_Error` — tudo menos as imagens novas: bloqueado ⇒ `Seu cadastro está bloqueado. Fale com a equipe do +blog.`; evento existente sem `pode_editar` ⇒ `agenda_nao_encontrado`; cota `Limite::disponivel` (só novo); título 1–120; descrição ≤ 5000 texto puro; categoria obrigatória; links http(s) (`instagram` aceita `@perfil` ⇒ `https://www.instagram.com/perfil/`); local: `local_id` publicado e não mesclado **ou** `pending` do próprio usuário, **ou** `novo_local` (`nome` ≥ 3, `rua`, `numero`, `complemento`, `bairro`, `cidade` das 4); `EventoDados::normalizar` **sem** `CAMPOS_PESSOAIS`; `Recorrencia::gerar` (exceção ⇒ `agenda_ocorrencias`); última data já passada ⇒ `As datas do evento já passaram.` Devolve os campos prontos.
  - `Envio::enviar(int $user_id, array $dados, int $evento_id = 0): array|\WP_Error` ⇒ `['evento_id' => int, 'resultado' => 'novo'|'atualizado'|'reenviado']`. `$dados` = os de `validar` + `capa_id`, `galeria_ids` (≤ 4; cada um `Upload::pertence` ou já é capa/galeria do próprio evento); `EventoDados::validar` (origem organizador, `capa_id`, `local_pendente_de` = usuário, `local_novo` quando houver). **O local novo só é criado depois de todas as validações**, dentro da mesma trava: `wp_insert_post` `pending`, autor, cidade por `wp_set_object_terms`.
    - novo ⇒ tudo dentro de `Trava::executar('envio_'.$user_id)`: `wp_insert_post` (`wp_slash`) `pending`, autor, `meta_input` com `_agenda_origem = organizador`, `_agenda_pediu_patrocinio`, `_agenda_enviado_em`; `gravar`; capa/galeria (`vincular`); ocorrências; log `enviado`; `Emails::evento_recebido` + `novo_evento_curadores`; `Limite::consumir`.
    - existente ⇒ dentro de `Trava::executar('evento_'.$id)`; o local `pending` próprio é **reaproveitado** (campos atualizados), nunca duplicado; capa/galeria substituídas do próprio usuário que nenhum outro evento usa ⇒ `Upload::descartar` (C1); `pending` ⇒ atualiza no lugar (log `atualizado`, sem e-mail, `tocar` muda a `versao`); `agenda_rejeitado`/`draft` ⇒ volta a `pending`, `_agenda_enviado_em` novo (log `reenviado`, e-mails de evento novo).

- [ ] **Step 1: Testes que falham:** `test_envio_cria_pendente_com_origem_e_ocorrencias` (e `_agenda_restrito = '1'` já no `save_post` quando pediu patrocínio); `test_pendente_nao_e_publico`; `test_local_novo_entra_pendente_junto_com_cidade`; `test_local_novo_fora_das_4_cidades`; `test_envio_invalido_nao_cria_local`; `test_editar_pendente_mantem_o_proprio_local_pendente` (sem segundo local); `test_regra_com_strings_numericas`; `test_descricao_vira_texto_puro`; `test_link_javascript_recusado`; `test_instagram_arroba`; `test_datas_passadas_recusadas`; `test_capa_obrigatoria`; `test_capa_de_outro_usuario_recusada`, `test_galeria_de_outro_usuario_recusada` (Review Focus 2); `test_galeria_ate_4`; `test_trocar_capa_descarta_a_antiga`; `test_limite_diario`, `test_envios_invalidos_nao_gastam_cota` e `test_envio_novo_respeita_a_trava_do_usuario`; `test_bloqueado_nao_envia`; `test_editar_submissao_de_outro_recusado` (Review Focus 2); `test_evento_publicado_nao_e_editavel_pelo_organizador`; `test_editar_pendente_no_lugar_muda_a_versao`; `test_reenviar_rejeitado_volta_para_pendente`; `test_escrita_do_organizador_respeita_a_trava` (Review Focus 1); `test_emails_recebido_e_curadores`; `test_pediu_patrocinio_avisa_so_o_dono`; `test_log_sem_dados_pessoais`.
- [ ] **Step 2: Rodar** `$T --filter 'TestEnvio|TestEventoDados'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Commit** `feat(agenda): regras de envio pelo organizador`

---

### ✅ Task 12: Tela de envio (formulário público)

**Files:**
- Create: `includes/Comunidade/EnvioTela.php`, `includes/Vista/EnvioVista.php`, `assets/comunidade.js`, `tests/TestEnvioTela.php`
- Modify: `includes/Plugin.php`, `includes/Publico.php` (enfileirar `comunidade.js` só em `enviar`, nonce REST em atributo `data-`), `assets/agenda.css`

**Interfaces:**
- Consumes: `Envio::validar/enviar/pode_editar`, `Upload::da_requisicao/descartar`, `Limite`, `EventoRegraCampos::renderizar` (imprime: capturar com `ob_start()`), `Paginas` (`agenda_maisblog_post_enviar`, `agenda_maisblog_render_enviar`), `Links`.
- Produces:
  - `EnvioTela::tratar_post(): void`, nesta ordem: (1) `CONTENT_LENGTH > 0 && empty($_POST)` ⇒ `Os arquivos passaram do tamanho permitido. Envie imagens de até 5 MB.` (antes do nonce); (2) nonce `agenda_enviar`; (3) honeypot `agenda_url_extra` preenchido ⇒ tela de sucesso, nada criado; (4) `Envio::validar` (erro ⇒ formulário com os valores, nenhum upload processado); (5) cada arquivo (`agenda_capa`, `agenda_galeria[]`) consome `Limite::consumir('img:'.$user, 30, DAY_IN_SECONDS)` e passa por `Upload::da_requisicao`; (6) `Envio::enviar`; erro em (5)/(6) ⇒ `Upload::descartar` dos anexos desta requisição (C1); sucesso ⇒ PRG para `Links::meus_eventos(['enviado' => resultado])`. GET `?editar=<id>` sem `pode_editar` ⇒ `Evento não encontrado.`
  - `EnvioVista::render(array $valores, array $erros, int $evento_id): string` — `multipart/form-data`; campos do `Envio`; local por busca + "Cadastrar novo local" (campos simples); regra; "Quero divulgar com patrocínio"; honeypot `agenda__hp` (`tabindex="-1"`, `autocomplete="off"`, `aria-hidden="true"`).
  - `comunidade.js`: alterna campos da regra; busca de local (`/locais`, debounce 300 ms, mínimo 2 letras); mostra/esconde "novo local". Sem JS, funciona com "novo local".

- [ ] **Step 1: Testes que falham** (uploads com o filtro `agenda_maisblog_e_upload` → `true` e `$_FILES` montado com `Fabrica::imagem`): `test_post_maior_que_o_limite_mostra_aviso_antes_do_nonce`; `test_nonce_invalido_nao_cria`; `test_honeypot_responde_sucesso_sem_criar`; `test_campos_invalidos_nao_processam_upload`; `test_falha_depois_do_upload_apaga_os_anexos_da_requisicao`; `test_limite_de_imagens_por_dia`; `test_sucesso_redireciona_para_meus_eventos`; `test_editar_de_outro_responde_nao_encontrado`; `test_render_escapa_valores`; `test_render_inclui_editor_da_regra`.
- [ ] **Step 2: Rodar** `$T --filter TestEnvioTela` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Verificação manual** (item 3).
- [ ] **Step 6: Commit** `feat(agenda): formulário público de envio`

---

### ✅ Task 13: Curadoria na lista nativa — Aprovar e Rejeitar

**Files:**
- Create: `includes/Curadoria.php`, `includes/Admin/ListaPendentes.php`, `includes/Admin/RejeitarVista.php`, `tests/TestCuradoria.php`, `tests/TestListaPendentes.php`
- Modify: `includes/Tipos.php` (meta `_agenda_decisao` array), `includes/Guarda.php` (texto: `Eventos enviados pela comunidade são aprovados pela lista de Pendentes.`; ajustar `TestGuarda`), `includes/Admin/EventoMetaboxVista.php` (origem e quem enviou; **o local atual do evento sempre no select**, rotulado `<nome> (novo — aguardando aprovação)` quando não publicado), `includes/Plugin.php`

**Interfaces:**
- Consumes: `Trava`, `EventoDados::validar/versao`, `Guarda::publicando_validado/origem/contexto_validacao`, `Patrocinio::pode_ver/e_dono/restrito`, `Locais::aprovar_pendente`, `Upload::publicar`, `Recorrencia::gerar`, `Ocorrencias::sincronizar`, `Emails::aprovado/rejeitado`, `Avisos`, `Log::registrar`, `Links`.
- Produces:
  - Ordem comum (dentro de `Trava::executar('evento_'.$id)`): existe e é `agenda_evento` → `user_can($ator,'agenda_curar')` → `Patrocinio::pode_ver` (falha ⇒ `agenda_nao_encontrado`) → status `pending` (senão `Já aprovado por <nome> em <d/m/Y H:i>.` / `Já rejeitado por…`, de `_agenda_decisao`) → `versao === EventoDados::versao($id)` (senão `O evento mudou desde que a lista foi aberta. Confira e tente de novo.`).
  - `Curadoria::aprovar(int $id, int $ator, string $versao, array $opcoes = []): true|\WP_Error` — `EventoDados::validar($id, estado, $ator, contexto_validacao + ['local_pendente_de' => post_author])` → `Recorrencia::gerar` + `Ocorrencias::sincronizar` (exceção ⇒ `agenda_ocorrencias`, nada publicado) → local `pending` ⇒ `Locais::aprovar_pendente` → publica em `Guarda::publicando_validado`; `_agenda_aprovado_por/_em`, `_agenda_decisao` (`decisao`, `por`, `em`), `_agenda_validado`; apaga `_agenda_motivo_rejeicao`; `Upload::publicar` (capa + galeria); `$opcoes['liberar']` (só dono, restrito) ⇒ apaga `_agenda_pediu_patrocinio` (log `patrocinio_dispensado`); log `aprovado`; `agenda_maisblog_conteudo_mudou`; `Emails::aprovado`.
  - `Curadoria::rejeitar(int $id, int $ator, string $versao, string $motivo): true|\WP_Error` — motivo 1–1000 (`Escreva o motivo da rejeição.`); `agenda_rejeitado`; `_agenda_motivo_rejeicao`; `_agenda_decisao`; log `rejeitado` (`motivo`); `Emails::rejeitado`.
  - `ListaPendentes`: colunas "Enviado em", "Organizador", "Cidade"; na visão `pending` ordena por `_agenda_enviado_em` com cláusula de `meta_query` nomeada (`relation OR`: EXISTS / NOT EXISTS) e desempate por `post_date` — evento sem a meta **continua aparecendo**; ações de linha só em `pending`, para `agenda_curar` + `pode_ver`: **Aprovar** ⇒ `admin-post.php?action=agenda_aprovar&evento=<id>&versao=<v>&_wpnonce=<agenda_aprovar_<id>>`; **Rejeitar** ⇒ tela oculta `edit.php?post_type=agenda_evento&page=agenda-rejeitar&evento=<id>` (`RejeitarVista::render(int $id, int $user_id): string`: título, motivo `required`, `versao` oculta, nonce `agenda_rejeitar_<id>`, POST para `admin-post.php?action=agenda_rejeitar`); dono em restrito: "Aprovar e liberar" (`liberar=1`). Submenu "Pendentes (n)" com `wp_count_posts('agenda_evento')->pending` (já filtrado para não dono). Handlers: nonce + `agenda_curar`; resultado em `Avisos`; volta à lista. Tela de rejeitar e handlers respondem `Item não encontrado.` para restrito/inexistente.

- [ ] **Step 1: Testes que falham:**
  - `TestCuradoria`: `test_aprovar_publica_registra_e_avisa`; `test_aprovar_aprova_o_local_novo`; `test_validacao_falha_nao_publica_o_local` (local continua `pending`); `test_aprovar_regenera_as_datas` (regra do pendente mudada pelo metabox ⇒ ocorrências batem com a regra nova após aprovar); `test_aprovar_publica_os_anexos`; `test_segundo_curador_ve_ja_aprovado_por`; `test_versao_desatualizada_recusada` (Review Focus 1); `test_rejeitar_exige_motivo_e_avisa_com_motivo`; `test_curador_nao_aprova_restrito_e_nao_ve_quem_decidiu` (Review Focus 5); `test_dono_aprova_restrito_e_pode_liberar`; `test_pago_da_comunidade_restrito_ao_dono` (**B3 decidido**: curador não vê nem aprova; o dono aprova); `test_organizador_nao_aprova`; `test_trava_ocupada_nao_decide`; `test_log_sem_dados_pessoais`.
  - `TestListaPendentes`: `test_acoes_so_em_pendente_e_para_curador`; `test_link_de_aprovar_tem_nonce_e_versao`; `test_handler_aprovar_sem_nonce_nao_aprova`; `test_tela_rejeitar_de_restrito_igual_a_inexistente`; `test_handler_rejeitar_sem_motivo_vira_aviso`; `test_pendentes_ordenados_por_envio_e_sem_meta_aparece`; `test_restrito_nao_aparece_para_curador`; `test_render_escapa_titulo`; `test_metabox_mantem_local_pendente_do_evento` (opção presente e selecionada; salvar pelo ramo de rascunho mantém `_agenda_local_id`).
- [ ] **Step 2: Rodar** `$T --filter 'TestCuradoria|TestListaPendentes|TestGuarda|TestEventoMetabox'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Verificação manual** (itens 4–5).
- [ ] **Step 6: Commit** `feat(agenda): aprovar e rejeitar na lista de pendentes`

---

### ⛔ (REMOVIDA DO MVP) Task 14: Cancelamento de série registrado, "Reativar" e vínculo por e-mail

**Files:**
- Create: `tests/TestReativar.php`
- Modify: `includes/Ocorrencias.php`, `includes/Tipos.php` (meta `_agenda_dias_cancelados_pela_serie` array), `includes/Admin/EventoMetabox.php` (handler de reativar; `conteudo_mudou` nos cancelamentos do curador), `includes/Admin/EventoMetaboxVista.php` (botão "Reativar evento" só quando cancelado), `assets/admin.js` (confirmação `Tem certeza que quer reativar o evento "<título>"?`), `includes/Comunidade/Organizador.php` (`vincular_por_email`), `includes/Plugin.php`

**Interfaces:**
- Consumes: `Patrocinio::pode_ver`, `Log::registrar`, ação `agenda_maisblog_organizador_entrou` (Task 8).
- Produces:
  - `Ocorrencias::cancelar_serie(int $evento_id): void` **une** (nunca sobrescreve) os dias ativos que cancelou em `_agenda_dias_cancelados_pela_serie`; `Ocorrencias::reativar_serie(int $evento_id): int` descancela só esses dias, apaga a meta e `_agenda_cancelado`.
  - `EventoMetabox::tratar_cancelar_data/serie` passam a disparar `agenda_maisblog_conteudo_mudou`.
  - Handler `admin_post_agenda_reativar` em `EventoMetabox`: nonce `agenda_reativar_<id>`, `agenda_curar`, `pode_ver` (senão `Item não encontrado.`), exige `_agenda_cancelado`; `reativar_serie`; log `reativado`; `agenda_maisblog_conteudo_mudou`.
  - `Organizador::vincular_por_email(int $user_id, string $email): int` em `agenda_maisblog_organizador_entrou` (decisão 14b): eventos com origem ≠ organizador e `_agenda_enviado_por_contato` igual ao e-mail ⇒ `post_author = $user_id`; log `vinculado_ao_organizador`.

- [ ] **Step 1: Testes que falham:** `test_reativar_desfaz_so_o_cancelamento_da_serie`; `test_cancelar_serie_duas_vezes_e_reativar_devolve_os_dias`; `test_reativar_exige_nonce_cap_e_cancelado`; `test_reativar_restrito_para_curador_igual_a_inexistente`; `test_cancelamentos_do_curador_disparam_conteudo_mudou` (`did_action`); `test_botao_reativar_so_em_cancelado`; `test_vincula_por_email_ao_entrar`; `test_nao_vincula_contato_diferente_nem_evento_da_comunidade`.
- [ ] **Step 2: Rodar** `$T --filter 'TestReativar|TestOcorrencias|TestEventoMetabox'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Commit** `feat(agenda): cancelamento de série registrado, reativar e vínculo por e-mail`

---

### ⛔ (REMOVIDA DO MVP) Task 15: "Meus eventos" — status, pré-visualização, cancelar e pedir alteração

**Files:**
- Create: `includes/Comunidade/MeusEventos.php`, `includes/Vista/MeusEventosVista.php`, `tests/TestMeusEventos.php`
- Modify: `includes/Tipos.php` (meta `_agenda_pedidos_alteracao` array), `includes/Admin/EventoMetaboxVista.php` (lista dos pedidos de alteração, escapada), `includes/Plugin.php`

**Interfaces:**
- Consumes: `Envio::pode_editar`, `Ocorrencias::cancelar/cancelar_serie/do_evento`, `Publico::render_evento`, `Organizador::bloqueado`, `Emails::destinatarios_curadoria/pedido_alteracao`, `Limite`, `Links`, `Log::registrar`.
- Produces:
  - `MeusEventos::itens(int $user_id): array` — eventos do autor fora da lixeira; item `['id','titulo','status_rotulo','motivo','proxima_data','pode_editar','pode_cancelar','pode_pedir']`. Rótulos: `Em análise` · `Rascunho` · `Publicado` · `Rejeitado` (+ motivo) · `Cancelado` · `Encerrado`. Título por `get_post_field`.
  - `MeusEventos::cancelar(int $user_id, int $evento_id, int $ocorrencia_id = 0): true|\WP_Error` — autor + `publish` (senão `agenda_nao_encontrado`); ocorrência do próprio evento; se ela é a **última ativa** ⇒ chama direto `cancelar_serie` (para o dia ficar registrado e voltar no "Reativar"); senão `Ocorrencias::cancelar` (log `cancelado_data`); série ⇒ `cancelar_serie` (log `cancelado_serie`); `agenda_maisblog_conteudo_mudou`.
  - `MeusEventos::pedir_alteracao(int $user_id, int $evento_id, string $texto): true|\WP_Error` — autor + `publish`; texto 1–1000 (`sanitize_textarea_field`); `Limite` 3/evento/24 h; anexa `{autor, em, texto}` a `_agenda_pedidos_alteracao` (últimos 20, `wp_slash`); `Emails::pedido_alteracao` a `destinatarios_curadoria` (só o dono se restrito); log `alteracao_pedida` (`caracteres`).
  - `MeusEventos::tratar_post(): void` (`agenda_maisblog_post_meus-eventos`): `agenda_acao` = `cancelar` | `pedir`; nonces `agenda_org_cancelar_<id>_<ocorrencia>` e `agenda_org_pedir_<id>`; PRG.
  - Tela: lista; `?cancelar=<id>[&data=<ocorrencia>]` (GET) mostra **só a confirmação** `Tem certeza que quer cancelar o evento "<título>"?` / `Tem certeza que quer cancelar a data de <dd/mm/aaaa> do evento "<título>"?`; `?pedir=<id>` mostra o formulário; `?ver=<id>` mostra `Publico::render_evento` só para o autor (C7); links "Enviar evento", "Editar" (só `pode_editar`) e sair; bloqueado ⇒ aviso, sem editar.

- [ ] **Step 1: Testes que falham:** `test_lista_so_os_meus`; `test_rotulos_de_status`; `test_titulo_aparece_para_o_autor_de_restrito`; `test_get_de_cancelar_so_confirma`; `test_cancelar_data_e_serie_pelo_post`; `test_cancelar_ultima_data_marca_cancelado_e_reativar_devolve` (via `Ocorrencias::reativar_serie`); `test_cancelar_sem_nonce_nao_cancela`; `test_cancelar_evento_de_outro_recusado` e `test_cancelar_ocorrencia_de_outro_evento_recusada` (Review Focus 2); `test_pedir_alteracao_envia_e_registra_sem_texto_no_log`; `test_pedir_alteracao_de_restrito_vai_so_ao_dono`; `test_pedir_alteracao_de_outro_recusado`; `test_pedir_alteracao_limite`; `test_metabox_mostra_pedidos_escapados`; `test_pre_visualizar_o_proprio_pendente` e `test_pre_visualizar_de_outro_nao`.
- [ ] **Step 2: Rodar** `$T --filter TestMeusEventos` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Verificação manual** (item 6).
- [ ] **Step 6: Commit** `feat(agenda): meus eventos, cancelamento e pedido de alteração`

---

### ✅ Task 16: Lembrete diário de pendentes, dados pessoais (LGPD) e fechamento

**Files:**
- Create: `includes/Lembretes.php`, `includes/Privacidade.php`, `tests/TestLembretes.php`, `tests/TestPrivacidade.php`
- Modify: `includes/Cron.php`, `includes/Plugin.php`, `tests/TestCron.php` (`test_processa_em_lotes` com lote 5 e 6 eventos)

**Interfaces:**
- Consumes: `Emails::curadores/lembrete`, `Patrocinio::e_dono/meta_query_nao_restrito`, `Organizador` (`agenda_pre_criado`, `agenda_confirmado_em`).
- Produces:
  - `Lembretes::enviar(\DateTimeImmutable $agora): int` — eventos `pending` com `_agenda_enviado_em` (ou `post_date` se ausente) < `$agora − 2 dias`; um e-mail consolidado por destinatário de `Emails::curadores()`: não dono recebe só não restritos (`meta_query_nao_restrito`), dono recebe todos (`agenda_incluir_restritos`); nenhum item ⇒ nenhum e-mail; uma vez por dia (option `agenda_maisblog_lembrete_dia` = `Y-m-d`).
  - `Cron::lote(): int` = `apply_filters('agenda_maisblog_cron_lote', self::LOTE)` nos três usos de `self::LOTE`. `Cron::rodar()` chama `Lembretes::enviar($agora)` depois de `executar()`, em `try/catch` próprio. Se a Task 8 pré-cria contas: `rodar()` apaga (lote de 50, `require_once ABSPATH . 'wp-admin/includes/user.php'`, `wp_delete_user`) só usuários com `agenda_pre_criado`, sem `agenda_confirmado_em`, sem posts, com mais de 7 dias.
  - `Privacidade::exportar(string $email, int $pagina = 1): array` e `Privacidade::apagar(string $email, int $pagina = 1): array` em `wp_privacy_personal_data_exporters/erasers` (chave `agenda-maisblog`): user meta `agenda_*` e nome; eventos com `_agenda_enviado_por_contato` igual ao e-mail (nome/contato, inclusive a cópia em `_agenda_estado_log`); textos do autor em `_agenda_pedidos_alteracao`. Apagar: limpa `agenda_whatsapp`, `agenda_cidade`, `agenda_voce_e`, `agenda_optin`, `agenda_optin_em` (mantém `agenda_privacidade_em` como prova: `items_retained`), `_agenda_enviado_por_*` e a cópia no snapshot, e o texto dos pedidos do autor (`[removido]`); eventos e conta permanecem.

  - **Rotinas de limpeza no cron diário (`Cron::rodar`, cada uma em `try/catch`, idempotente, em lotes, com testes — decisões do dono e da revisão da Task 9):** (1) **uploads órfãos:** apagar (`Upload::descartar`) anexos com `_agenda_upload` **sem evento vinculado** e com mais de **7 dias**, e os de eventos **rejeitados/cancelados/lixeira** há mais de 7 dias; (2) **retenção de dados pessoais (prazos aprovados em 30/11/2026):** conta de organizador sem login há **24 meses** ⇒ e-mail de aviso e, 30 dias depois sem login, exclusão (dados apagados; eventos ficam sem autor identificável); `_agenda_enviado_por_*` (e a cópia no snapshot) apagados **12 meses após a última ocorrência** do evento; conta pré-criada nunca confirmada ⇒ 7 dias (já acima). Testes: `test_upload_orfao_apagado_apos_7_dias_e_vinculado_nao`, `test_upload_de_rejeitado_apagado`, `test_conta_inativa_24_meses_avisada_e_depois_apagada`, `test_dados_de_terceiro_apagados_12_meses_apos_ultima_data`, `test_rotinas_idempotentes`.

- [ ] **Step 1: Testes que falham:** `test_sem_pendentes_nao_envia`; `test_pendente_ha_mais_de_2_dias_envia_consolidado`; `test_reenviado_recente_nao_entra`; `test_uma_vez_por_dia`; `test_restrito_so_no_lembrete_do_dono`; `test_rodar_chama_lembrete_mesmo_se_executar_falhar`; `TestCron::test_processa_em_lotes` (lote 5); (condicional) `test_conta_pre_criada_nunca_confirmada_apagada_apos_7_dias` e `test_assinante_preexistente_nunca_apagado`; `test_exportador_e_apagador_registrados`; `test_exporta_organizador_e_terceiro`; `test_apaga_dados_e_mantem_evento`; `test_fluxo_completo_nao_deixa_dado_pessoal_no_log` (envia, reenvia, aprova, rejeita, cancela, pede alteração ⇒ nenhuma linha de `agenda_log` com e-mail, WhatsApp, nome ou texto do pedido).
- [ ] **Step 2: Rodar** `$T --filter 'TestLembretes|TestPrivacidade|TestCron'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Suíte completa** `$T` → todos PASS, sem avisos/deprecations.
- [ ] **Step 6: Atualizar** "Pendências para o Plano 3" no registro de execução e fazer a verificação humana.
- [ ] **Step 7: Commit** `feat(agenda): lembrete de pendentes e dados pessoais`

---

## Verificação humana (navegador real, wp-env em http://localhost:8888)

Para ver os e-mails localmente: `.wp-env.override.json` **só local** com um mu-plugin que grava os `wp_mail` em `wp-content/debug-emails.log` no ambiente `development`.

1. Entrar pelo provedor: e-mail → código/link → perfil → "meus eventos"; nenhuma URL com o e-mail; cookie de ~90 dias; `/wp-admin/` redireciona; sem barra de administração.
2. E-mail de um editor em `/agenda/entrar/`: tela igual, não entra; o `wp-login.php` continua igual e protegido; um assinante que entra pelo `wp-login.php` continua igual.
3. Enviar evento no celular (375 px): busca de local, novo local, recorrência semanal, capa grande e pequena, foto de celular em pé, galeria com 5 arquivos; erro de validação mostra os valores de volta.
4. Lista de pendentes com dois curadores: aprovar no primeiro, tentar no segundo ⇒ "Já aprovado por…"; rejeitar exige motivo; "Revisar evento" do e-mail abre o evento e não aprova; "Editar" de um pendente com local novo mantém o local.
5. Curador sem `agenda_patrocinio`: evento que pediu patrocínio não aparece em Pendentes nem na busca; a foto dele não aparece na Biblioteca nem no modal de mídia.
6. "Meus eventos": cancelar data e evento (confirmação nomeia o que cancela; a agenda reflete na hora); pedir alteração chega por e-mail e aparece no metabox; "Reativar evento" no painel.

## Fora do Plano 2

Edição pelo organizador de evento aprovado e toda a máquina de edição pendente · consulta de CEP · telas próprias de fila/revisão · limpeza de uploads órfãos por cron · "Entrar com Google" (só o ponto de extensão) · níveis de patrocínio, validade, valor do acordo e destaques · mês/semana · `.ics` · JSON-LD · sitemap próprio · WP Rocket (só o gancho existe) · visual definitivo · telas "Organizadores"/"Registro" · migração do TEC · `uninstall.php` · instalação em produção.

## Pendências para o Plano 3 (anotar no registro de execução)

- **2FA da equipe:** instalar Wordfence Login Security (gratuito) e ativar 2FA por app para curadores/editores/admins — só com autorização do Danillo; conferir convivência com Login Lockdown/Login Security Captcha.
- WP Rocket: excluir `/agenda/entrar/`, `/agenda/enviar/`, `/agenda/meus-eventos/`; limpar a agenda em `agenda_maisblog_conteudo_mudou`.
- Produção: GD com WebP; `upload_max_filesize` ≥ 5M e `post_max_size` ≥ 26M; IP real atrás do firewall da Hostinger (`agenda_maisblog_ip`); REST `agenda-maisblog/v1` liberada; `wp_attachment_pages_enabled`; texto do aviso de privacidade; lista de curadores; `agenda_patrocinio` no usuário do Danillo; prazo de retenção.
- Herdados do ledger: Customizer, contagens, oráculos que exigem `edit_theme_options` (Task 4); `meta_input _agenda_origem=curador` pode sobrescrever a origem pegajosa (só por código; baixo — Task 2); "cancelar não chama `tocar()`" ficou sem efeito (organizador não edita publicado; aprovação só vale para `pending`).
- **Uploads da comunidade (Task 9):** o original e os tamanhos gerados são arquivos estáticos em `wp-content/uploads`: o servidor web os entrega por URL mesmo com o anexo `private` (o status protege só a página do anexo, a REST e a Biblioteca). Nomes aleatórios de 20 caracteres tornam a URL inadivinhável; avaliar regra de `.htaccess`/rewrite (ou nginx) para `agenda-*` em produção — precisa de aprovação do dono. Conferir no PHP da Hostinger: GD com WebP, `upload_max_filesize`, `post_max_size` (já listados acima).
- **Uploads (rodada 1 da Task 9):** pasta protegida `uploads/agenda-privado/` + handler autenticado de pré-visualização (endurecimento para o dono aprovar); no go-live: `curl -I .../wp-content/uploads/AAAA/MM/` = 403, `.htaccess` honrado pelo LiteSpeed, `max_execution_time` para 5 imagens de 24 MP, `WP_MAX_MEMORY_LIMIT` >= 256M.
- **Contato público (Task 12):** `Contato::linha()` usa por padrão o e-mail do administrador do site (`admin_email`) e aparece para todo organizador logado (tela de confirmação, "em breve", e-mails). **Antes do lançamento definir um e-mail de curadoria dedicado e o WhatsApp** pelos filtros `agenda_maisblog_contato_email` / `agenda_maisblog_contato_whatsapp` (ou uma tela de configuração).
- **Honeypot (Task 12):** a resposta do honeypot é "sucesso" sem criar nada; um preenchimento automático do navegador no campo oculto faria um organizador real acreditar que enviou. Considerar registrar o acerto (só ID do usuário) para os curadores diagnosticarem.
- **B3** decidido pelo Danillo em 30/11/2026: todo evento pago enviado por organizador é só dele (implementado na Task 7).
- Login de organizadores sem plugin de terceiros (decisão 30/11/2026); a autorização anterior para instalar um plugin de login fica sem efeito. Opt-in "novidades" mantido (o dono quer usar no futuro).

---

## Revisão pós pre-flight v2

Todos os achados aplicados; nenhum recusado. F-19 (opcional) aplicado em C1.

| Achado | Task |
|---|---|
| F-1 provedor carregado no bootstrap + suíte inteira com ele | 5 |
| F-2 aprovar regenera ocorrências | 13 |
| F-2b código digitado ou link com POST; sem e-mail na URL | 5 |
| F-3 ctx `local_novo`, local criado só após validar, local pendente próprio reaproveitado | 11 |
| F-4 critério 7b + reemissão do cookie com lembrar | 5, 8 |
| F-5 pré-criação só de e-mail novo (`agenda_pre_criado`); limpeza só deles | 6, 8, 16 |
| F-6 papel de organizador só em login pelo provedor (C8) | 8 |
| F-7 local atual sempre no select do metabox | 13 |
| F-8 validar → datas → aprovar local → publicar | 13 |
| F-9 `fora_da_biblioteca` + `fora_da_biblioteca_ajax` | 9 |
| F-10 ordenação que não esconde pendente sem meta | 13 |
| F-11 última data ativa ⇒ `cancelar_serie` direto | 15 |
| F-12 `conteudo_mudou` nos cancelamentos do curador | 14 |
| F-13 divisão: 6→6+7, 9→10+11, 12→14+15; fallback 8→8a+8b | todas renumeradas |
| F-14 pedidos de alteração no metabox | 15 |
| F-15 validade 15 min (ou filtro) | 5, 8 |
| F-16 seam `agenda_maisblog_e_upload` | 9, 12 |
| F-17 trava `envio_<user>` na cota | 11 |
| F-18 cidade do local por `wp_set_object_terms` | Global Constraints, 11 |
| F-19 capa/galeria substituídas descartadas | 11 (C1) |
| F-20 herdados do ledger anotados | Pendências para o Plano 3 |
| F-21 B3 mantido em aberto | Global Constraints, 13 |
