# Agenda +blog — Plano 2: Comunidade — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Organizadores entram sem senha, enviam e editam eventos pelo site; curadores aprovam/rejeitam numa fila no painel com registro e e-mails; eventos com pedido de patrocínio ficam visíveis só ao dono; as pendências obrigatórias da revisão final do Plano 1 ficam resolvidas.

**Architecture:** Tudo continua no plugin `agenda-maisblog` (branch `feature/agenda-maisblog`). Evento enviado pela comunidade usa o status nativo `pending` e a meta `_agenda_origem = organizador`; a edição de um evento no ar fica numa meta à parte (`_agenda_edicao_pendente`) e só é aplicada na aprovação. As três telas públicas novas (`/agenda/entrar/`, `/agenda/enviar/`, `/agenda/meus-eventos/`) são rotas do próprio plugin (mesmo mecanismo de `Publico`), com o miolo em `includes/Vista/*` e o processamento em `includes/Comunidade/*`. A sessão do organizador é o cookie de autenticação do próprio WordPress (token guardado como hash em `session_tokens`) com validade de 90 dias.

**Tech Stack:** PHP 8.2, WordPress 7.1 (mínimo 6.9), PHPUnit 9.6 + yoast/phpunit-polyfills 2.x, `@wordpress/env`. Sem dependências novas. JS puro (sem build).

**Spec:** `docs/superpowers/specs/2026-11-28-agenda-comunidade-design.md` (autoridade). Contexto: Plano 1 (`2026-11-28-agenda-plano1-base-agenda-publica.md`) e registro de execução (`2026-11-28-agenda-plano1-registro-execucao.md`). **Confie no código da branch, não no texto do Plano 1** (vários detalhes mudaram nas correções).

## Global Constraints

- Tudo em `wordpress/agenda-maisblog/` (caminhos abaixo são relativos a essa pasta). Namespace `MaisBlog\Agenda`, text domain `agenda-maisblog`, meta privadas `_agenda_*`, user meta `agenda_*`. Textos de tela e e-mail em português.
- Testes: `T="npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit"` (rodar dentro de `wordpress/agenda-maisblog/`, Docker aberto). Toda classe de teste estende `AgendaTestCase`. **Nenhum e-mail sai de teste**: use `AgendaTestCase::capturar_emails()` (Task 5). Cookies em teste: `add_filter( 'send_auth_cookies', '__return_false' )`. Redirecionamento + `exit` testado lançando `SaiuException` no filtro `wp_redirect` (padrão já usado).
- **Nada vai para produção neste plano** (instalação é o Plano 3, com autorização do Danillo). Não tocar no Novamira, no The Events Calendar, no `wp-login.php`, no Login Lockdown nem no Login Security Captcha.
- `AGENDA_MAISBLOG_VERSAO` passa a `0.2.0` (Task 4; rotas e meta mudam).
- Toda ação de curador e todo envio do organizador grava em `agenda_log` (`Log::registrar`). **Nenhum dado pessoal no log** (nome, e-mail, WhatsApp, contato): só IDs de usuário, campos alterados e motivos.
- Todo handler novo: nonce + capability/posse conferidos no servidor; saída escapada; entrada `wp_unslash` + sanitização; cada proteção tem um teste que falha se ela for removida.
- As páginas `/agenda/entrar/`, `/agenda/enviar/`, `/agenda/meus-eventos/` chamam `nocache_headers()` e saem com `noindex` (WP Rocket exclui essas URLs no Plano 3).
- E-mails só por `wp_mail` (o WP Mail SMTP de produção cuida do envio), HTML via cabeçalho `Content-Type` do próprio envio (nunca filtro global), um botão de ação, layout único, um `wp_mail` por destinatário.
- Marcação semântica com classes BEM (`agenda-form__campo`, `agenda-fila__item`…) e variáveis CSS existentes. **Sem investimento visual**: o visual definitivo é uma etapa própria (briefing `docs/superpowers/design/briefing-visual-agenda.md`).
- Limites (constantes de classe, filtráveis): código 6 dígitos, 15 min, uso único, 5 tentativas por código; pedidos de código: 3 por e-mail/15 min, 10 por e-mail/24 h, 10 por IP/hora; verificações: 30 por IP/hora; envios: 5 eventos novos e 10 edições por organizador/24 h; busca de locais 30/min por usuário; CEP 20/10 min por usuário; imagem ≤ 5 MB (`5 * MB_IN_BYTES`), JPG/PNG/WebP, capa ≥ 800×450 px, qualquer imagem ≤ 6000 px por lado; galeria ≤ 4; título ≤ 120 caracteres; descrição ≤ 5000; motivo de rejeição obrigatório (1–1000).

### Decisões do dono (rulings — vinculantes)

1. Edição de evento **no ar** feita pelo curador que falha na validação **não** tira o evento do ar: os valores anteriores ficam e o erro aparece (spec decisão 10).
2. Ação **"Reativar evento"** só para curador, em evento cancelado, com confirmação e log.
3. `agenda_patrocinio` fica com um único usuário nomeado (o Danillo), concedida na instalação (Plano 3), nunca a um papel.
4. Dados pessoais de organizadores/remetentes só em user/post meta, nunca no log, e cobertos pelas ferramentas de exportar/apagar dados pessoais do WP. **Prazo de retenção: em aberto (decisão do Danillo).**
5. Se já existe página `/agenda/` no site real é verificado no Plano 3.

### Decisões do construtor (custo se estiver errada)

- **B1** Evento da comunidade usa o status nativo `pending` + `_agenda_origem = organizador` (meta registrada com `auth_callback` falso: só o código do plugin grava). Evento `organizador` só sai de `pending` pela Fila (`Guarda::publicando_validado`). Custo: baixo.
- **B2** Edição pendente = meta `_agenda_edicao_pendente` (array) no próprio evento; as datas da edição são guardadas como regra e geradas na revisão/aprovação, sem linhas na tabela de ocorrências até aprovar. Custo: baixo (trocar por post filho depois não muda as interfaces de `Edicoes`).
- **B3** Evento **pago** enviado pelo organizador **sem** pedido de patrocínio pode ser aprovado por qualquer curador (spec §8/§12.2 restringem só o que *pediu/tem* patrocínio e o cadastro *pelo curador* em nome de terceiros). Custo se o Danillo quiser todo pago só para ele: trocar uma condição em `Patrocinio::restrito()`. **Confirmar com o dono.**
- **B4** Pedido de patrocínio feito numa edição restringe o evento inteiro ao dono enquanto a edição está pendente. Ao aprovar um evento restrito, o dono pode marcar "Liberar para os curadores (sem patrocínio)", que limpa o pedido; níveis e destaques ficam para o Plano 3. Custo: baixo.
- **B5** "Editar antes de aprovar" vale para evento novo (abre o editor do painel; continua `pending`). Para edição pendente de evento no ar, o curador aprova ou rejeita; ajustes finos depois, direto no evento. Custo: médio-baixo (um ajuste fica alguns segundos no ar).
- **B6** Contas da equipe (quem tem `edit_posts`, `agenda_curar`, `manage_options` ou `agenda_patrocinio`) nunca recebem código: a tela responde igual a qualquer e-mail e o e-mail enviado diz "sua conta entra pelo login do painel" com link para `wp-login.php` (atende 14c sem revelar quais e-mails são da equipe). Custo: baixo.
- **B7** Pré-visualização do evento pendente pelo autor é em `/agenda/meus-eventos/?ver=<id>`, não na URL pública (o WP só mostra `pending` a quem tem `edit_post`; dar essa cap ao organizador abriria o painel). Custo: baixo.
- **B8** Upload nasce como anexo `private`, com nome aleatório, e só vira `inherit` (filho do evento) na aprovação; órfãos com mais de 48 h são apagados pela tarefa diária. Reencode **só com o editor GD** (descarta EXIF e bytes anexados); sem GD ⇒ recusa. Custo: se o GD de produção não tiver WebP, WebP é recusado (verificar no Plano 3).
- **B9** Sem JS, a busca de local não funciona: o organizador usa "Cadastrar novo local" e o curador mescla duplicatas. Custo: baixo.
- **B10** Cancelar a série com edição pendente descarta a edição (log). "Reativar" desfaz só as datas que o cancelamento da série cancelou. Custo: baixo.
- **B11** Destinatários "curadores" = todos com `agenda_curar` (inclui editores e administradores), filtro `agenda_maisblog_destinatarios_curadoria`. Custo: e-mail demais para editores do blog — o filtro resolve sem código novo.

## Review Focus

1. **Troca depois da revisão:** o organizador muda o evento (ou a edição) enquanto o curador está com a tela aberta; o curador aprova ⇒ deve ser recusado ("o evento mudou, revise de novo"). Testes nas Tasks 10 e 12 (`versao` desatualizada).
2. **Adulteração de ID:** organizador edita/cancela evento de outro, cancela ocorrência de outro evento ou anexa o ID de imagem de outra pessoa ⇒ recusado, nada muda. Testes nas Tasks 11 e 14.
3. **Arquivo malicioso:** PHP ou SVG renomeado `.jpg`, JPEG com PHP anexado no fim, GIF, imagem gigante em pixels ⇒ recusados ou regravados sem o conteúdo embutido, com nome aleatório e invisíveis ao público até a aprovação. Testes na Task 8.
4. **Código de acesso:** força bruta (5 erros), reuso após sucesso, código expirado, muitos e-mails do mesmo IP, e descobrir quais e-mails existem ou são da equipe pela diferença de resposta ⇒ tudo barrado, resposta idêntica. Testes nas Tasks 6 e 7.
5. **Patrocínio vazando:** curador sem `agenda_patrocinio` abre o evento restrito por URL direta do painel, pela Fila, pela busca do painel, pelo e-mail ou pelos botões de cancelar ⇒ mesma resposta de "não existe". Testes nas Tasks 3, 5 e 13.

---

## File Structure

```
wordpress/agenda-maisblog/
├── includes/
│   ├── EventoDados.php           NOVO  normalizar/validar/gravar/estado/versão do evento (extraído do metabox)
│   ├── Guarda.php                NOVO  guarda de publicação (wp_insert_post_data), bypass delimitado, exclusão lógica
│   ├── Patrocinio.php            NOVO  "restrito ao dono": map_meta_cap, lista do painel
│   ├── Emails.php                NOVO  layout + mensagens + destinatários
│   ├── Trava.php                 NOVO  GET_LOCK para decisões concorrentes
│   ├── Edicoes.php               NOVO  edição pendente de evento no ar
│   ├── Curadoria.php             NOVO  aprovar/rejeitar evento e local, reativar, fila
│   ├── Lembretes.php             NOVO  lembrete diário de pendentes
│   ├── Privacidade.php           NOVO  exportador/apagador de dados pessoais
│   ├── Admin/Avisos.php          NOVO  avisos do painel (substitui as duas cópias)
│   ├── Admin/Fila.php · FilaVista.php · RevisaoVista.php   NOVOS  menu Fila, revisão, handlers
│   ├── Comunidade/Links.php · Paginas.php · Organizador.php · Limite.php · Acesso.php
│   │   · EntrarTela.php · Upload.php · Cep.php · LocaisApi.php · Envio.php · EnvioTela.php · MeusEventos.php   NOVOS
│   ├── Vista/EntrarVista.php · EnvioVista.php · MeusEventosVista.php   NOVOS
│   └── (modificados) Plugin.php · Tipos.php · Publico.php · Locais.php · Ocorrencias.php · Cron.php · Log.php
│       · Admin/EventoMetabox.php · Admin/EventoMetaboxVista.php · Admin/LocalMetabox.php
├── templates/comunidade.php · templates/emails/layout.php     NOVOS
├── assets/comunidade.js (NOVO) · assets/agenda.css (+ regras mínimas de formulário) · assets/admin.js (+ reativar)
└── tests/  SaiuException.php (movida) · Fabrica.php (+ organizador, imagem, capa) · Test*.php novos
```

---

### Task 1: `EventoDados` e `Avisos` (refatoração) + log sem dados pessoais

**Files:**
- Create: `includes/EventoDados.php`, `includes/Admin/Avisos.php`, `tests/SaiuException.php`, `tests/TestEventoDados.php`, `tests/TestAvisos.php`
- Modify: `includes/Admin/EventoMetabox.php` (delegar), `includes/Admin/LocalMetabox.php` (usar `Avisos`), `includes/Plugin.php`, `includes/Tipos.php` (meta novas), `tests/bootstrap.php` (require `SaiuException.php`), `tests/TestEventoMetabox.php`, `tests/TestLocais.php` (remover a classe local; chamar `Avisos::mostrar()`; ajustar o teste do log de cadastro)

**Interfaces:**
- Produces:
  - `EventoDados::META_TEXTO` (o array hoje privado no metabox), `EventoDados::META_EDICAO = '_agenda_edicao_pendente'`, `EventoDados::CAMPOS_PESSOAIS = ['enviado_por_nome','enviado_por_contato']`.
  - `EventoDados::normalizar(array $dados): array` — o `normalizar()` atual, público (regra via `EventoRegraCampos::normalizar`, gratuito limpa preço/link).
  - `EventoDados::validar(int $post_id, array $campos, int $ator, array $ctx = []): true|\WP_Error` — regras atuais de `EventoMetabox::validar`; `$ctx`: `origem` (`'curador'` padrão | `'organizador'`: regra do pago **não** se aplica), `capa_id` (int; ausente = `get_post_thumbnail_id($post_id)`), `local_pendente_de` (int user id: aceita local `pending` cujo `post_author` é esse usuário). Mensagens e códigos de erro atuais mantidos.
  - `EventoDados::gravar(int $post_id, array $campos): void` — o `gravar_campos()` atual; também grava `_agenda_galeria` quando `$campos['galeria']` existir; sempre chama `tocar()`.
  - `EventoDados::estado(int $post_id): array`, `EventoDados::diferencas(array $antes, array $depois): array{antes: array, depois: array}` — campos de `CAMPOS_PESSOAIS` aparecem como `['alterado' => true]`, nunca com valor.
  - `EventoDados::tocar(int $post_id): void` (incrementa `_agenda_revisao`), `EventoDados::versao(int $post_id): string` = `md5(status|revisao|token da edição pendente)`.
  - `Admin\Avisos::adicionar(int $user_id, int $post_id, string $msg, string $tipo = 'error'): void` (tipos `error|success|warning`; `post_id` 0 = aviso da tela), `Admin\Avisos::mostrar(): void` (em `admin_notices`; lê `post` ou `0`, mostra uma vez, escapa). Transiente `agenda_avisos_{user}_{post}`, 5 min.
  - Meta registradas em `Tipos::registrar_meta`: `_agenda_origem` (enum `curador|organizador`, padrão `curador`), `_agenda_revisao` (int), `_agenda_edicao_pendente` (array).
- `EventoMetabox::salvar()` mantém assinatura e comportamento, agora sobre `EventoDados`; o log `cadastrado_por_curador` passa a gravar `['enviado_por' => bool]` (sem nome nem contato) e o `editado` usa `diferencas()`.

- [ ] **Step 1: Testes que falham** (`TestEventoDados`, `TestAvisos`, ajustes):
  - `test_normalizar_converte_regra_para_int` (`'dias' => ['4']`, `'ordem' => '-1'` ⇒ ints).
  - `test_validar_pago_curador_sem_cap_erro` (código `agenda_pago_sem_permissao`) e `test_validar_pago_origem_organizador_ok`.
  - `test_validar_aceita_local_pendente_do_mesmo_autor` e `test_validar_recusa_local_pendente_de_outro`.
  - `test_validar_usa_capa_do_contexto` (post sem thumbnail, `capa_id` de anexo `image/jpeg` ⇒ true; anexo `application/pdf` ⇒ `agenda_sem_capa`).
  - `test_gravar_incrementa_revisao`; `test_versao_muda_com_status_revisao_e_edicao`.
  - `test_diferencas_nao_carrega_dado_pessoal` (`enviado_por_contato` mudou ⇒ `depois['enviado_por_contato'] === ['alterado' => true]`, nenhum valor no JSON do log).
  - `TestEventoMetabox::test_curador_cadastra_gratuito` passa a afirmar `$log[0]->dados === ['enviado_por' => true]` e que o JSON do log não contém `Maria` nem `99999`.
  - `TestAvisos::test_mostra_uma_vez_e_escapa` (`<b>` sai como `&lt;b&gt;`), `test_isolado_por_usuario_e_post`.
- [ ] **Step 2: Rodar** `$T --filter 'TestEventoDados|TestAvisos|TestEventoMetabox|TestLocais'` → FAIL.
- [ ] **Step 3: Implementar** (mover código, sem mudar regra; `LocalMetabox`/`EventoMetabox` deixam de ter `chave_aviso`/`mostrar_aviso`; `Plugin` liga `Avisos::mostrar` uma vez).
- [ ] **Step 4: Rodar** a suíte inteira `$T` → PASS (207+ testes).
- [ ] **Step 5: Commit** `refactor(agenda): EventoDados e Avisos compartilhados; log sem dados pessoais`

---

### Task 2: Guarda de publicação antes da gravação, bypass delimitado e exclusão lógica

**Files:**
- Create: `includes/Guarda.php`, `tests/TestGuarda.php`
- Modify: `includes/Admin/EventoMetabox.php` (remover `guardar_transicao`, consultar `Guarda`), `includes/Plugin.php`, `tests/TestOcorrencias.php` (o teste de apagar roda como administrador), `tests/TestEventoMetabox.php` (testes de guarda que mudarem de lugar)

**Interfaces:**
- Consumes: `EventoDados::normalizar/validar`, `EventoMetabox::contexto_externo()`, `EventoMetabox::NONCE_ACAO/NONCE_CAMPO`, `Avisos::adicionar`, `Log::registrar`.
- Produces:
  - `Guarda::publicando_validado(callable $fn): mixed` — contador estático de profundidade, `try/finally`; enquanto ativo, nenhuma guarda de publicação de evento atua. **É o único caminho para o código do plugin publicar um evento da comunidade.**
  - `Guarda::filtrar_dados(array $data, array $postarr, array $bruto, bool $update): array` em `wp_insert_post_data` (prioridade 20), só `agenda_evento`, status antigo lido do banco:
    1. dentro do bypass ⇒ devolve igual;
    2. destino `publish|future`, antigo fora disso, `_agenda_origem = organizador` ⇒ `post_status = 'pending'` + aviso `Eventos enviados pela comunidade são aprovados pela Fila.` (vale em qualquer contexto);
    3. destino ativo, antigo inativo, `contexto_externo()`, sem `_agenda_validado` e não é o formulário completo ⇒ `draft` + aviso atual ("…validado pelo formulário completo…");
    4. formulário completo (nonce do evento + `agenda_curar` + `edit_post`): pré-valida `$_POST['agenda']` com `EventoDados` (título de `$data`). Erro e evento **inativo** ⇒ `draft`. Erro e evento **no ar** (ruling 1) ⇒ restaura `post_title`, `post_content` e `post_status` gravados. Em ambos guarda o erro em `Guarda::erro_previo($id)`.
  - `Guarda::erro_previo(int $post_id): ?\WP_Error`; `Guarda::foi_revertido(int $post_id): bool`.
  - `EventoMetabox::ao_salvar_post`: com `erro_previo` ⇒ só mostra o aviso, não grava campo nenhum, não despublica. No ramo de rascunho, a recusa de pago **não** se aplica a `_agenda_origem = organizador`. `salvar()` em evento que já estava no ar não chama mais `voltar_para_rascunho` (validação antes de qualquer escrita).
  - `Guarda::guardar_transicao(...)` em `transition_post_status`: só rede de segurança para `wp_publish_post()` (que não passa por `wp_insert_post_data`), mesmas regras 2–3.
  - `Guarda::sem_mensagem_de_publicado(string $location, int $post_id): string` em `redirect_post_location`: se revertido ou com erro prévio ⇒ `remove_query_arg('message')`.
  - `Guarda::capa_removida($meta_ids, int $object_id, string $meta_key): void` em `deleted_post_meta`: `_thumbnail_id` de `agenda_evento` ⇒ apaga `_agenda_validado`.
  - `Guarda::recusar_exclusao($delete, \WP_Post $post, bool $force)` em `pre_delete_post` (prioridade 20): `agenda_evento|agenda_local` fora de `auto-draft` ⇒ `false`, salvo `current_user_can('manage_options')`, WP-CLI, ou filtro `agenda_maisblog_permitir_exclusao` (cobre o esvaziamento automático da lixeira no cron). O bloqueio do XML-RPC (prioridade 10) segue valendo até para administrador.
  - `Guarda::registrar_lixeira(int $post_id)` em `trashed_post` (log `lixeira`) e `untrashed_post` (log `restaurado`), só tipos da agenda.

- [ ] **Step 1: Testes que falham** (`TestGuarda`):
  - `test_publicar_sem_validacao_no_painel_e_barrado_antes_de_gravar` — ouvinte em `transition_post_status` registra transições; `set_current_screen('edit-agenda_evento')` + `wp_update_post(publish)` ⇒ status `draft` **e nenhuma transição para `publish` registrada** (é o I8a).
  - `test_wp_publish_post_tambem_volta_para_rascunho`.
  - `test_publicando_validado_permite_e_restaura` — dentro publica; depois a guarda volta; exceção dentro do callable também restaura.
  - `test_evento_da_comunidade_nao_publica_pelo_painel` — `pending` + origem organizador + formulário completo válido ⇒ continua `pending`, aviso da Fila.
  - `test_edicao_invalida_de_evento_no_ar_mantem_no_ar` — evento no ar validado; POST do formulário com `cidade = ''` e título novo via `wp_update_post` ⇒ status `publish`, título e metas antigos, aviso com `Escolha exatamente uma cidade.`
  - `test_edicao_valida_de_evento_no_ar_grava`.
  - `test_redirect_sem_mensagem_apos_reversao` (`…&message=6` ⇒ sem `message`).
  - `test_remover_capa_limpa_validado` (`delete_post_thumbnail`).
  - `test_curador_nao_apaga_definitivamente`, `test_administrador_apaga`, `test_lixeira_do_cron_nao_apaga_agenda` (`wp_doing_cron` verdadeiro, usuário 0), `test_auto_draft_pode_ser_apagado`, `test_lixeira_e_restauracao_registram_log`.
  - `test_rascunho_pago_da_comunidade_salvo_pelo_curador`.
- [ ] **Step 2: Rodar** `$T --filter 'TestGuarda|TestEventoMetabox|TestOcorrencias'` → FAIL.
- [ ] **Step 3: Implementar** conforme as Interfaces.
- [ ] **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Commit** `fix(agenda): guarda antes da gravação, bypass delimitado, edição no ar não despublica, exclusão lógica`

---

### Task 3: Patrocínio — evento restrito ao dono

**Files:**
- Create: `includes/Patrocinio.php`, `tests/TestPatrocinio.php`
- Modify: `includes/Plugin.php`

**Interfaces:**
- Consumes: `EventoDados::META_EDICAO`.
- Produces:
  - `Patrocinio::restrito(int $evento_id): bool` — `_agenda_pediu_patrocinio` verdadeiro **ou** `_agenda_nivel_patrocinio` ≠ `nenhum`/vazio **ou** edição pendente com `pediu_patrocinio` verdadeiro.
  - `Patrocinio::e_dono(int $user_id): bool` — lê `get_userdata($id)->allcaps['agenda_patrocinio']` (sem recursão em `map_meta_cap`).
  - `Patrocinio::pode_ver(int $user_id, int $evento_id): bool` = `! restrito() || e_dono()`.
  - `Patrocinio::mapear(array $caps, string $cap, int $user_id, array $args): array` em `map_meta_cap`: para `edit_post|read_post|delete_post|publish_post` e os nomes do tipo (`edit_agenda_item`…) sobre `agenda_evento` restrito e usuário sem a cap ⇒ `['do_not_allow']`. (Cobre editor do painel, metabox, cancelamentos, pré-visualização.)
  - `Patrocinio::meta_query_nao_restrito(): array` (para `WP_Query`/`get_posts`; a parte da edição pendente fica a cargo de quem filtra listas pequenas, ver Task 12).
  - `Patrocinio::filtrar_lista_do_painel(\WP_Query $q): void` em `pre_get_posts`: **só** `is_admin()` + consulta principal + `agenda_evento` + usuário sem a cap ⇒ aplica `meta_query_nao_restrito()`. (Não afeta `get_posts` internos, como o de `Locais::mesclar`.)
- A página pública de um evento restrito já **publicado** segue a visibilidade normal (spec §9: "não sabem que existem até serem publicados").

- [ ] **Step 1: Testes que falham:**
  - `test_restrito_por_pedido_por_nivel_e_por_edicao`.
  - `test_curador_sem_cap_nao_edita_nem_le_restrito` (`current_user_can('edit_post'|'read_post'|'delete_post')` falsos; evento normal: verdadeiros).
  - `test_administrador_sem_cap_de_usuario_tambem_nao` e `test_dono_ve_e_edita` (admin + `add_cap('agenda_patrocinio')`).
  - `test_lista_do_painel_esconde_restrito` (tela `edit-agenda_evento`, `$GLOBALS['wp_query']` principal; busca `s=` pelo título também não acha).
  - `test_mesclar_local_move_tambem_evento_restrito` (curador mescla; o evento restrito aponta para o destino).
  - `test_cancelar_data_de_restrito_pelo_curador_da_403` (handler existente ⇒ `wp_die` 403, ocorrência intacta).
- [ ] **Step 2: Rodar** `$T --filter TestPatrocinio` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Commit** `feat(agenda): eventos com patrocínio restritos ao dono`

---

### Task 4: Rotas da comunidade, links e o papel do organizador

**Files:**
- Create: `includes/Comunidade/Links.php`, `includes/Comunidade/Paginas.php`, `includes/Comunidade/Organizador.php`, `templates/comunidade.php`, `tests/TestPaginasComunidade.php`, `tests/TestOrganizador.php`
- Modify: `includes/Publico.php` (rotas e flags), `agenda-maisblog.php` (versão `0.2.0`), `includes/Plugin.php`, `tests/Fabrica.php` (`organizador()`)

**Interfaces:**
- Produces:
  - `Publico::REGRA_COMUNIDADE = '^agenda/(entrar|enviar|meus-eventos)/?$'` → `index.php?agenda_pagina=$matches[1]`; `sanear_requisicao` aceita a página só quando essa regra casou (lendo do caminho, como a cidade). `Publico::e_pagina_agenda(): bool` (lista ou uma das três) substitui `e_lista()` em `ajustar_flags_da_lista`, `sem_404_na_lista`, `pular_consulta_principal`, `template`, `titulo`, `enfileirar`. Títulos: "Entrar — Agenda — +blog", "Enviar evento — Agenda — +blog", "Meus eventos — Agenda — +blog".
  - `Links::entrar(string $volta = ''): string`, `Links::enviar(int $editar = 0): string`, `Links::meus_eventos(array $args = []): string`, `Links::fila(string $aba = 'pendentes'): string`, `Links::revisao_evento(int $id): string`, `Links::revisao_local(int $id): string` (painel: `edit.php?post_type=agenda_evento&page=agenda-fila…`), `Links::volta_segura(string $volta): string` (só aceita caminhos `/agenda/enviar/` e `/agenda/meus-eventos/` do próprio site; senão meus-eventos).
  - `Paginas::despachar(): void` em `template_redirect` prioridade 5: nas três páginas ⇒ `nocache_headers()`; `enviar`/`meus-eventos` sem login ⇒ redireciona a `Links::entrar(<página atual>)`; organizador com perfil incompleto ⇒ `Links::entrar()` com `passo=perfil`; em POST chama `do_action( "agenda_maisblog_post_{$pagina}" )` (os handlers das Tasks 7, 11, 14 se ligam aí). `Paginas::render(string $pagina): string` chama o filtro `agenda_maisblog_render_{$pagina}` (padrão: string vazia). `Paginas::noindex(array $robots): array` em `wp_robots`.
  - `Organizador::PAPEL = 'agenda_organizador'`; `Organizador::e_conta_da_equipe(string $email): bool` (usuário existe e tem `edit_posts`, `agenda_curar`, `manage_options` ou `agenda_patrocinio`); `Organizador::obter_ou_criar(string $email): int|\WP_Error` (novo: `user_login`/`user_nicename` aleatórios `org_<12>`/`org-<12>` — nunca derivados do e-mail — papel organizador; existente sem ser equipe: `add_role` do organizador mantendo os demais; equipe ⇒ `WP_Error('agenda_conta_da_equipe')`); `Organizador::e_so_organizador(int $id): bool`; `Organizador::perfil_completo(int $id): bool` (curador conta como completo); `Organizador::salvar_perfil(int $id, array $dados): true|\WP_Error`; `Organizador::bloqueado(int $id): bool`; `Organizador::bloquear(int $alvo, int $ator, bool $bloquear): true|\WP_Error` (só alvo `e_so_organizador`; log `organizador_bloqueado`/`organizador_desbloqueado`, tipo `usuario`).
  - User meta: `first_name`/`display_name` (nome), `agenda_whatsapp` (só dígitos, 10–13), `agenda_cidade` (slug das 4 ou `outra`), `agenda_voce_e` (`produtor|casa_espaco|artista|escola|poder_publico|outro`), `agenda_privacidade_em` (datetime, obrigatório), `agenda_optin` (bool, padrão falso) + `agenda_optin_em` (datetime só quando marcado; desmarcar apaga), `agenda_bloqueado` (bool).
  - `Organizador::bloquear_painel(): void` em `admin_init`: `e_so_organizador` e fora de `wp_doing_ajax()` ⇒ `wp_safe_redirect( Links::meus_eventos() )`. `show_admin_bar` falso para eles.
  - `Fabrica::organizador(array $meta = [], bool $perfil = true): int`.

- [ ] **Step 1: Testes que falham:**
  - `test_rotas_das_tres_paginas` (`go_to('/agenda/entrar/')` ⇒ `agenda_pagina === 'entrar'`, idem enviar e meus-eventos) e `test_query_string_nao_sequestra` (`/?agenda_pagina=entrar` não vira a página).
  - `test_paginas_chamam_nocache_e_noindex` (filtro `nocache_headers` registra a chamada; `wp_robots` tem `noindex`).
  - `test_enviar_sem_login_vai_para_entrar_com_volta`; `test_perfil_incompleto_vai_para_perfil`; `test_volta_segura_recusa_externo` (`https://evil.example/` e `//evil` ⇒ meus-eventos).
  - `TestOrganizador`: `test_conta_da_equipe` (admin, editor, autor, curador: sim; assinante e desconhecido: não); `test_cria_organizador_sem_derivar_do_email`; `test_assinante_vira_organizador`; `test_equipe_recusada`; `test_salvar_perfil_valida` (sem aceite ⇒ erro; WhatsApp `abc` ⇒ erro); `test_optin_desmarcado_por_padrao_e_data_quando_marcado`; `test_bloquear_so_organizador_e_loga`; `test_organizador_redirecionado_do_painel` e `test_ajax_e_curador_nao_redirecionados`; `test_sem_barra_de_admin`.
- [ ] **Step 2: Rodar** `$T --filter 'TestPaginasComunidade|TestOrganizador|TestPublico'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Commit** `feat(agenda): rotas da comunidade e papel do organizador`

---

### Task 5: E-mails — layout único, mensagens e destinatários

**Files:**
- Create: `includes/Emails.php`, `templates/emails/layout.php`, `tests/TestEmails.php`
- Modify: `tests/AgendaTestCase.php` (`capturar_emails(): void` liga `pre_wp_mail` devolvendo `true` e guardando os `$atts`; `emails(): array`)

**Interfaces:**
- Consumes: `Patrocinio::restrito`, `Links::*`, `Ocorrencias::do_evento`.
- Produces:
  - `Emails::enviar(string $para, string $assunto, array $conteudo): bool` — `$conteudo`: `titulo`, `paragrafos` (string[]), `linhas` (rótulo ⇒ valor), `imagem` (URL|null), `botao` (`['texto','url']`|null). Tudo escapado no layout; assunto sem `\r`/`\n` e sem tags; cabeçalho `Content-Type: text/html; charset=UTF-8` passado no próprio `wp_mail`.
  - `Emails::destinatarios_curadoria(int $evento_id): string[]` — restrito ⇒ só usuários com `agenda_patrocinio`; senão todos com `agenda_curar`; e-mails válidos, sem repetição; filtro `agenda_maisblog_destinatarios_curadoria`.
  - Mensagens (cada uma envia e devolve `bool`): `codigo(string $email, string $codigo)` · `conta_da_equipe(string $email)` (botão para `wp_login_url()`) · `evento_recebido(int $evento_id)` · `novo_evento_curadores(int $evento_id)` (capa, título, primeira data, cidade, nome de quem enviou, botão **"Revisar evento"** ⇒ `Links::revisao_evento`) · `edicao_curadores(int $evento_id, string[] $campos_mudados)` · `aprovado(int $evento_id, bool $edicao)` (link do evento) · `rejeitado(int $evento_id, string $motivo, bool $edicao)` (botão "Editar e reenviar" ⇒ `Links::enviar($id)`) · `lembrete(string $para, array $itens)` (botão "Abrir a fila").
  - Organizador destinatário = e-mail do `post_author`.

- [ ] **Step 1: Testes que falham:**
  - `test_layout_escapa_e_assunto_sem_quebra` (título `<script>x</script>\r\nBcc: a@b.c` ⇒ corpo com `&lt;script&gt;`, assunto sem `\n`, nenhum cabeçalho `Bcc`).
  - `test_um_wp_mail_por_destinatario` (3 curadores ⇒ 3 envios, cada `to` com um endereço).
  - `test_destinatarios_curadoria` (curador, editor, admin sim; organizador não) e `test_destinatarios_restrito_so_dono`.
  - `test_revisar_evento_so_abre_o_painel` (URL contém `page=agenda-fila` e `evento=<id>`; não contém `aprovar`, `_wpnonce` nem `action=`).
  - `test_rejeitado_leva_o_motivo`; `test_codigo_no_corpo`.
  - `test_content_type_nao_vaza` (depois de enviar, `apply_filters('wp_mail_content_type','text/plain') === 'text/plain'`).
- [ ] **Step 2: Rodar** `$T --filter TestEmails` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): e-mails da agenda`

---

### Task 6: Código de acesso — emissão, verificação, limites e sessão de 90 dias

**Files:**
- Create: `includes/Comunidade/Limite.php`, `includes/Comunidade/Acesso.php`, `tests/TestLimite.php`, `tests/TestAcesso.php`
- Modify: `includes/Plugin.php`

**Interfaces:**
- Consumes: `Organizador::e_conta_da_equipe/obter_ou_criar/e_so_organizador`, `Emails::codigo/conta_da_equipe`.
- Produces:
  - `Limite::consumir(string $chave, int $maximo, int $janela_s): bool` (janela fixa em transiente `agenda_lim_<hash>`; `false` quando estourou); `Limite::ip(): string` (`REMOTE_ADDR`, filtro `agenda_maisblog_ip`); `Limite::chave_ip(string $prefixo): string` (HMAC do IP com `wp_salt()` — IP cru nunca gravado).
  - `Acesso::normalizar_email(string $email): string` (`''` se inválido).
  - `Acesso::pedir_codigo(string $email, string $ip, ?int $agora = null): void` — **sempre silencioso**: limites estourados ⇒ não envia; equipe ⇒ `Emails::conta_da_equipe`; demais ⇒ gera `str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT)`, grava transiente `agenda_cod_<hmac(email)>` = `['hash' => hash_hmac('sha256', $codigo, wp_salt('auth') . $email), 'expira' => $agora + 900, 'tentativas' => 0]` (substitui o anterior) e envia `Emails::codigo`.
  - `Acesso::verificar(string $email, string $codigo, string $ip, ?int $agora = null): int|\WP_Error` — limite de IP; uma única mensagem para inexistente/expirado/errado/esgotado: `Código incorreto ou expirado. Peça um novo código.` (código `agenda_codigo_invalido`); erro incrementa `tentativas` e no 5º apaga o registro; acerto (`hash_equals`) apaga o registro **antes** de `obter_ou_criar` e devolve o user id.
  - `Acesso::entrar(int $user_id): true|\WP_Error` — recusa equipe; `wp_set_current_user` + `wp_set_auth_cookie($id, true, is_ssl())`; `do_action('agenda_maisblog_organizador_entrou', $id, $email)`. **Ponto de extensão do "Entrar com Google"** (Plano futuro): quem autenticar por outro meio chama `Organizador::obter_ou_criar` + `Acesso::entrar`.
  - `Acesso::validade_do_cookie(int $segundos, int $user_id, bool $lembrar): int` em `auth_cookie_expiration` ⇒ `90 * DAY_IN_SECONDS` quando `$lembrar` e `e_so_organizador`; senão inalterado.

- [ ] **Step 1: Testes que falham** (`capturar_emails()` em todos):
  - `TestLimite::test_consome_ate_o_maximo_e_reabre_na_janela`, `test_chave_de_ip_nao_contem_o_ip`.
  - `test_codigo_de_seis_digitos_chega_por_email` e `test_codigo_guardado_so_como_hash` (o código não aparece no valor do transiente).
  - `test_expira_em_15_minutos` (`$agora + 901` ⇒ erro; `+899` ⇒ ok).
  - `test_uso_unico` (segunda verificação com o mesmo código ⇒ erro).
  - `test_cinco_erros_invalidam_mesmo_o_codigo_certo`.
  - `test_novo_pedido_invalida_o_anterior`.
  - `test_limite_por_email` (4º pedido em 15 min não envia) e `test_limite_por_ip` (11º e-mail diferente do mesmo IP não envia) e `test_limite_de_verificacao_por_ip`.
  - `test_equipe_recebe_aviso_e_nunca_codigo` (editor ⇒ 1 e-mail com `wp-login.php`, nenhum transiente de código).
  - `test_mensagem_de_erro_identica` (sem pedido, errado, expirado ⇒ mesma mensagem).
  - `test_entrar_dispara_acao_e_recusa_equipe`; `test_cookie_de_90_dias_so_para_organizador` (curador e admin inalterados; `lembrar=false` inalterado).
- [ ] **Step 2: Rodar** `$T --filter 'TestLimite|TestAcesso'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): código de acesso sem senha`

---

### Task 7: Telas de entrar e primeiro acesso

**Files:**
- Create: `includes/Comunidade/EntrarTela.php`, `includes/Vista/EntrarVista.php`, `tests/TestEntrar.php`
- Modify: `includes/Plugin.php`, `assets/agenda.css` (regras mínimas `.agenda-form*`)

**Interfaces:**
- Consumes: `Acesso::*`, `Organizador::perfil_completo/salvar_perfil`, `Links::volta_segura`, `Paginas` (filtro `agenda_maisblog_render_entrar`, ação `agenda_maisblog_post_entrar`).
- Produces:
  - `EntrarTela::tratar_post(): void` — campo `agenda_passo` = `email` | `codigo` | `perfil`; nonces `agenda_entrar_email`, `agenda_entrar_codigo`, `agenda_perfil`. `email`: e-mail malformado ⇒ erro de formato; válido ⇒ `Acesso::pedir_codigo` e **sempre** o mesmo redirecionamento para `?passo=codigo&email=<e-mail>` (+`volta`). `codigo`: sucesso ⇒ `Acesso::entrar`; perfil incompleto ⇒ `?passo=perfil`; senão `Links::volta_segura($volta)`. `perfil`: exige login, `salvar_perfil`, depois `volta`.
  - `EntrarVista::render(array $estado): string` — etapas `email` (texto "Se esse e-mail puder entrar, enviamos um código de 6 dígitos. Ele vale por 15 minutos."), `codigo` (campo `inputmode="numeric" autocomplete="one-time-code" maxlength="6"`), `perfil` (nome, WhatsApp, cidade, "você é", aceite obrigatório com link para `get_privacy_policy_url()` filtrável por `agenda_maisblog_aviso_privacidade_url`, opt-in **desmarcado**). Chama `do_action('agenda_maisblog_login_opcoes')` abaixo do formulário de e-mail (lugar do botão do Google). Logado e perfil completo ⇒ `Paginas::despachar` manda para meus-eventos.
- Texto final do aviso de privacidade: pendência do Danillo/jurídico (spec §15) — usar a política de privacidade do site até lá.

- [ ] **Step 1: Testes que falham:**
  - `test_resposta_igual_para_desconhecido_conhecido_e_equipe` (três POSTs ⇒ mesma URL de redirecionamento; cada um gerou exatamente 1 e-mail).
  - `test_nonce_invalido_nao_envia`.
  - `test_codigo_certo_entra_e_pede_perfil_no_primeiro_acesso`; `test_perfil_completo_vai_para_volta`; `test_volta_externa_vira_meus_eventos`.
  - `test_perfil_sem_aceite_mostra_erro_e_nao_salva`.
  - `test_render_escapa_email` (`a"><script>@x.com` não sai cru) e `test_render_tem_ponto_de_extensao` (ação disparada).
- [ ] **Step 2: Rodar** `$T --filter TestEntrar` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Verificação manual** (ver "Verificação humana", itens 1–2).
- [ ] **Step 6: Commit** `feat(agenda): telas de entrar e primeiro acesso`

---

### Task 8: Upload seguro de imagens

**Files:**
- Create: `includes/Comunidade/Upload.php`, `tests/TestUpload.php`
- Modify: `tests/Fabrica.php` (`imagem(string $mime, int $w, int $h): string` gera arquivo temporário com GD; `arquivo(string $conteudo, string $ext): string`)

**Interfaces:**
- Produces:
  - `Upload::processar(string $caminho, string $nome_original, int $user_id, string $papel): int|\WP_Error` (`$papel` `capa|galeria`) — ordem: tamanho ≤ 5 MB; `finfo` **e** `wp_getimagesize` concordam e estão em `image/jpeg|image/png|image/webp`; ≤ 6000 px por lado; capa ≥ 800×450; reencode com `wp_get_image_editor` **restrito ao GD** (filtro `wp_image_editors` só durante a chamada; sem GD ⇒ erro `agenda_upload_editor`) salvando com nome `agenda-<wp_generate_password(20, false)>.<ext do mime>` em `wp_upload_dir()`; `wp_insert_attachment` com `post_status = 'private'`, `post_parent = 0`, `post_author = $user_id`; metadados gerados; meta `_agenda_upload = $user_id`. Mensagens: `Envie uma imagem JPG, PNG ou WebP.` · `A imagem pode ter no máximo 5 MB.` · `A capa precisa ter pelo menos 800 × 450 pixels.` · `Imagem grande demais (máximo 6000 pixels de lado).`
  - `Upload::da_requisicao(array $arquivo, int $user_id, string $papel): int|\WP_Error` — confere `error === UPLOAD_ERR_OK` (mensagens para `INI_SIZE`/`FORM_SIZE`/`NO_FILE`) e `is_uploaded_file`, depois `processar`.
  - `Upload::pertence(int $anexo_id, int $user_id): bool` (anexo com `_agenda_upload === $user_id`).
  - `Upload::vincular(int $evento_id, array $ids): void` (`post_parent = evento`, continua `private`); `Upload::publicar(int $evento_id, array $ids): void` (`inherit`, parent evento — usado na aprovação).
  - `Upload::limpar_orfaos(\DateTimeImmutable $agora): int` — `private` + `_agenda_upload` + parent 0 + mais de 48 h + não referenciado como capa, galeria ou em edição pendente ⇒ `wp_delete_attachment($id, true)`.

- [ ] **Step 1: Testes que falham:**
  - `test_aceita_jpg_png_webp` (WebP com `markTestSkipped` se o GD local não tiver WebP).
  - `test_recusa_php_renomeado_jpg`, `test_recusa_svg_renomeado_jpg`, `test_recusa_gif`.
  - `test_jpeg_com_php_anexado_e_regravado_sem_o_payload` (JPEG válido + `<?php system($_GET["c"]); ?>` no fim ⇒ aceito; o arquivo gravado não contém `<?php` e tem hash diferente).
  - `test_recusa_mais_de_5mb`; `test_capa_pequena_recusada_galeria_aceita`; `test_recusa_7000px`.
  - `test_nome_aleatorio_e_privado` (nome do arquivo não contém o original; status `private`; `_agenda_upload` certo).
  - `test_rest_media_nao_lista_upload_privado` (visitante, `GET /wp/v2/media` não traz o anexo).
  - `test_pertence_e_publicar`; `test_limpar_orfaos_preserva_referenciados`.
- [ ] **Step 2: Rodar** `$T --filter TestUpload` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): upload seguro de imagens`

---

### Task 9: Busca de locais e CEP (endpoints)

**Files:**
- Create: `includes/Comunidade/Cep.php`, `includes/Comunidade/LocaisApi.php`, `tests/TestLocaisApi.php`
- Modify: `includes/Locais.php` (endurecer `buscar`), `includes/Plugin.php`, `tests/TestLocais.php` (se algum teste usar mais de 5 palavras)

**Interfaces:**
- Consumes: `Limite::consumir`, `Locais::buscar`, `Tipos::CIDADES`.
- Produces:
  - `Locais::buscar(string $termo, int $limite = 10)` — termo cortado em 60 caracteres, no máximo 5 palavras, palavras com menos de 2 caracteres ignoradas (nenhuma sobrando ⇒ `[]`); resto igual.
  - `Cep::consultar(string $cep): array` — `['ok' => true, 'rua', 'bairro', 'cidade' (slug), 'cidade_nome']` ou `['ok' => false, 'motivo' => 'invalido'|'nao_encontrado'|'fora_da_regiao'|'indisponivel']`. `wp_remote_get('https://viacep.com.br/ws/<cep>/json/', ['timeout' => 3])`; cidade por comparação sem acento/caixa com `Tipos::CIDADES`; valores sanitizados; cache `agenda_cep_<cep>`: sucesso/não encontrado/fora da região 30 dias, indisponível 5 min.
  - Rotas REST `agenda-maisblog/v1`: `GET /locais?q=` e `GET /cep/(?P<cep>\d{8})`; `permission_callback` = usuário logado; limites 30/min e 20/10 min por usuário ⇒ `WP_Error` status 429; `/locais` devolve só `{id, nome, cidade}`.

- [ ] **Step 1: Testes que falham:**
  - `test_buscar_corta_termo_e_palavras`, `test_buscar_ignora_palavras_curtas`.
  - `test_rest_exige_login` (401), `test_rest_locais_limite_429`, `test_rest_locais_sem_endereco`.
  - `test_cep_americana` (resposta ViaCEP simulada com `pre_http_request`), `test_cep_fora_da_regiao` (Campinas), `test_cep_nao_encontrado` (`{"erro": true}`), `test_cep_servico_fora_do_ar` (`WP_Error` ⇒ `indisponivel`, cache curto), `test_cep_cache_evita_segunda_chamada`, `test_cep_com_letras_nao_casa_a_rota` (404).
- [ ] **Step 2: Rodar** `$T --filter 'TestLocaisApi|TestLocais'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): endpoints de busca de local e CEP`

---

### Task 10: Edição pendente de evento no ar

**Files:**
- Create: `includes/Trava.php`, `includes/Edicoes.php`, `tests/TestEdicoes.php`
- Modify: `includes/Tipos.php` (meta `_agenda_edicao_decidida` array, `_agenda_motivo_rejeicao_edicao` string), `tests/Fabrica.php` (`capa(int $post_id, int $autor = 0): int`)

**Interfaces:**
- Consumes: `EventoDados::*`, `Guarda::publicando_validado`, `Patrocinio::pode_ver`, `Upload::publicar`, `Emails::aprovado/rejeitado`, `Recorrencia::gerar`, `Ocorrencias::sincronizar`, `Log::registrar`.
- Produces:
  - `Trava::executar(string $chave, callable $fn): mixed|\WP_Error` — `SELECT GET_LOCK(<prefixo>agenda_<chave>, 5)` / `RELEASE_LOCK` em `finally`; sem trava ⇒ `WP_Error('agenda_ocupado', 'Outro curador está decidindo este item agora. Tente de novo.')`; filtro `agenda_maisblog_trava_obtida` (seam de teste).
  - `Edicoes::propor(int $evento_id, int $autor, array $proposta): true|\WP_Error` — `$proposta`: `titulo`, `descricao`, `campos` (saída de `EventoDados::normalizar`), `capa_id`, `galeria` (int[]), `pediu_patrocinio` (bool); grava `META_EDICAO` = proposta + `autor`, `enviado_em` (mysql), `token` (`wp_generate_uuid4()`); substitui proposta anterior; `EventoDados::tocar`; log `edicao_enviada` com os nomes dos campos mudados. **Não toca em post, meta pública, termos nem ocorrências do evento no ar.**
  - `Edicoes::pendente(int $evento_id): ?array`; `Edicoes::datas_propostas(int $evento_id): array` (`Recorrencia::gerar` da regra proposta, para a revisão).
  - `Edicoes::aprovar(int $evento_id, int $ator, string $versao): true|\WP_Error` — dentro de `Trava`: confere `versao === EventoDados::versao()` (senão, se `_agenda_edicao_decidida` existe ⇒ `Esta edição já foi <aprovada|rejeitada> por <nome> em <d/m/Y H:i>.`; senão `O evento mudou desde que você abriu. Revise de novo.`); `Patrocinio::pode_ver`; `EventoDados::validar` (origem organizador, `capa_id` da proposta); aplica título/descrição por `wp_update_post` dentro de `Guarda::publicando_validado`, `EventoDados::gravar`, capa, galeria, `Upload::publicar`; `Ocorrencias::sincronizar` com as datas propostas (preserva dias cancelados); apaga `META_EDICAO`; grava `_agenda_edicao_decidida`; log `edicao_aprovada` com `EventoDados::diferencas`; `Emails::aprovado($id, true)`.
  - `Edicoes::rejeitar(int $evento_id, int $ator, string $versao, string $motivo): true|\WP_Error` — mesmas checagens; motivo obrigatório (`Escreva o motivo da rejeição.`); apaga a proposta, grava `_agenda_motivo_rejeicao_edicao` e `_agenda_edicao_decidida`; log `edicao_rejeitada` (`motivo`); `Emails::rejeitado($id, $motivo, true)`.
  - `Edicoes::descartar(int $evento_id, int $ator, string $porque): void` (log `edicao_descartada`).

- [ ] **Step 1: Testes que falham:**
  - `test_propor_nao_mexe_na_versao_no_ar` (título, metas, ocorrências iguais; `Consulta::ocorrencias(['q' => <título novo>])` vazio; `Publico::render_evento` sem o título novo).
  - `test_aprovar_aplica_campos_capa_e_datas`.
  - `test_aprovar_mantem_dias_cancelados` (cancela 11/12; a edição muda o horário; depois de aprovar, 11/12 continua cancelada).
  - `test_cancelar_data_com_edicao_pendente_e_imediato`.
  - `test_rejeitar_exige_motivo_descarta_e_avisa` (e-mail com o motivo).
  - `test_segunda_decisao_ve_quem_decidiu` (mensagem com o `display_name` do primeiro).
  - `test_versao_velha_recusada_apos_nova_proposta` (Review Focus 1).
  - `test_curador_nao_aprova_edicao_restrita` e `test_pedido_de_patrocinio_na_edicao_restringe`.
  - `test_trava_ocupada` (filtro devolve falso ⇒ `agenda_ocupado`, nada muda).
  - `test_log_sem_dados_pessoais`.
- [ ] **Step 2: Rodar** `$T --filter TestEdicoes` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): edição pendente de evento publicado`

---

### Task 11: Formulário público de envio e edição

**Files:**
- Create: `includes/Comunidade/Envio.php`, `includes/Comunidade/EnvioTela.php`, `includes/Vista/EnvioVista.php`, `assets/comunidade.js`, `tests/TestEnvio.php`
- Modify: `includes/Plugin.php`, `includes/Publico.php` (enfileirar `comunidade.js` só em `enviar`, com nonce REST em atributo `data-`), `assets/agenda.css`

**Interfaces:**
- Consumes: `EventoDados::*`, `Edicoes::propor`, `Upload::da_requisicao/pertence/vincular`, `Cep::consultar`, `Organizador::bloqueado`, `Limite::consumir`, `Emails::evento_recebido/novo_evento_curadores/edicao_curadores`, `EventoRegraCampos::renderizar`, `Ocorrencias::sincronizar`.
- Produces:
  - `Envio::pode_editar(int $user_id, int $evento_id): bool` — `agenda_evento`, `post_author === $user_id`, status `pending|publish|agenda_rejeitado|draft`, não bloqueado.
  - `Envio::enviar(int $user_id, array $dados, int $evento_id = 0): array|\WP_Error` ⇒ `['evento_id' => int, 'resultado' => 'novo'|'atualizado'|'reenviado'|'edicao_pendente']`. `$dados` (sem barras): `titulo`, `descricao`, `categoria` (obrigatória), `cidade`, `local_id` **ou** `novo_local` (`nome`, `cep`, `rua`, `numero`, `complemento`, `bairro`, `cidade`), `gratuito`, `preco`, `link_ingresso`, `classificacao`, `instagram` (URL ou `@perfil` ⇒ `https://www.instagram.com/perfil/`), `site`, `regra`, `pediu_patrocinio`, `capa_id`, `galeria_ids` (≤ 4). Ordem: bloqueado ⇒ `Seu cadastro está bloqueado. Fale com a equipe do +blog.`; limite diário (novo ou edição); título 1–120; descrição ≤ 5000 em texto puro; links só http(s); anexos `Upload::pertence` (a capa atual do próprio evento também vale); local existente precisa estar publicado e não mesclado; local novo exige nome ≥ 3 e cidade das 4 (CEP preenche rua/bairro no servidor quando vierem vazios; `indisponivel` ⇒ segue com o digitado; `fora_da_regiao` ⇒ erro); `EventoDados::validar` (origem organizador, `capa_id`, `local_pendente_de`).
    - novo ⇒ `wp_insert_post` `pending`, autor; `_agenda_origem = organizador`; `gravar`; capa e galeria (`Upload::vincular`); `_agenda_pediu_patrocinio`; ocorrências; local novo `pending` com autor; log `enviado`; `Emails::evento_recebido` + `novo_evento_curadores`.
    - `pending` ⇒ atualiza no lugar (log `atualizado`, sem e-mail); `agenda_rejeitado`/`draft` ⇒ volta a `pending` (log `reenviado`, e-mails de evento novo);
    - `publish` ⇒ `Edicoes::propor` + `Emails::edicao_curadores` (log feito por `Edicoes`).
  - `EnvioTela::tratar_post(): void` (ação `agenda_maisblog_post_enviar`): nonce `agenda_enviar`; POST vazio com `CONTENT_LENGTH` > 0 ⇒ aviso `Os arquivos passaram do tamanho permitido. Envie imagens de até 5 MB.`; honeypot `agenda_url_extra` preenchido ⇒ mesma tela de sucesso, nada criado; uploads de `agenda_capa` / `agenda_galeria[]` via `Upload::da_requisicao` antes de `Envio::enviar`; erro ⇒ formulário de novo com valores e IDs já enviados (campos ocultos); sucesso ⇒ PRG para `Links::meus_eventos(['enviado' => resultado])`. GET `?editar=<id>` sem `pode_editar` ⇒ `Evento não encontrado.`
  - `EnvioVista::render(array $valores, array $erros, int $evento_id): string` — `multipart/form-data`; campos acima; regra via `EventoRegraCampos::renderizar`; checkbox "Quero divulgar com patrocínio"; honeypot com classe `agenda__hp`, `tabindex="-1"`, `autocomplete="off"`, `aria-hidden="true"`; editando evento no ar, aviso "A versão atual continua no ar até a edição ser aprovada."
  - `comunidade.js`: alternar campos da regra, busca de local (`/locais`, debounce 300 ms, mínimo 2 letras), CEP (`/cep/<8>`), "Cadastrar novo local". Sem JS o formulário continua enviável (B9).

- [ ] **Step 1: Testes que falham** (organizador logado, `capturar_emails()`, imagens via `Fabrica::capa`):
  - `test_envio_cria_pendente_com_origem_e_ocorrencias`; `test_pendente_nao_e_publico` (`Consulta` vazio, `evento_visivel` falso).
  - `test_local_novo_entra_pendente_junto`; `test_local_novo_fora_das_4_cidades`; `test_cep_completa_endereco_no_servidor`; `test_cep_fora_do_ar_aceita_o_digitado`.
  - `test_regra_com_strings_numericas`; `test_descricao_vira_texto_puro`; `test_link_javascript_recusado`; `test_instagram_arroba`.
  - `test_capa_obrigatoria`; `test_capa_de_outro_usuario_recusada` e `test_galeria_de_outro_usuario_recusada` (Review Focus 2); `test_galeria_ate_4`.
  - `test_limite_diario`; `test_bloqueado_nao_envia`; `test_honeypot_responde_sucesso_sem_criar`; `test_nonce_invalido`; `test_post_maior_que_o_limite_mostra_aviso`.
  - `test_editar_evento_de_outro_recusado` (Review Focus 2); `test_editar_pendente_no_lugar_muda_a_versao`; `test_reenviar_rejeitado_volta_para_fila_e_avisa`; `test_editar_publicado_vira_edicao_pendente`.
  - `test_emails_recebido_e_curadores`; `test_pediu_patrocinio_avisa_so_o_dono`.
  - `test_render_escapa_valores` (título com `"><script>` não sai cru).
- [ ] **Step 2: Rodar** `$T --filter TestEnvio` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Verificação manual** (itens 3–4).
- [ ] **Step 6: Commit** `feat(agenda): formulário público de envio e edição`

---

### Task 12: Curadoria — aprovar, rejeitar, locais, reativar, fila

**Files:**
- Create: `includes/Curadoria.php`, `tests/TestCuradoria.php`
- Modify: `includes/Ocorrencias.php` (`cancelar_serie` grava os dias que ela cancelou; `reativar_serie`), `includes/Tipos.php` (meta `_agenda_decisao` array, `_agenda_dias_cancelados_pela_serie` array), `includes/Log.php` (docblock com as ações novas)

**Interfaces:**
- Consumes: `Trava::executar`, `EventoDados::*`, `Guarda::publicando_validado`, `Patrocinio::*`, `Upload::publicar`, `Edicoes::pendente`, `Emails::aprovado/rejeitado`, `Log::registrar`.
- Produces:
  - `Ocorrencias::cancelar_serie(int $evento_id): void` também grava em `_agenda_dias_cancelados_pela_serie` os dias (`Y-m-d`) que estavam ativos; `Ocorrencias::reativar_serie(int $evento_id): int` descancela só esses dias, apaga a meta e `_agenda_cancelado`.
  - `Curadoria::aprovar_evento(int $id, int $ator, string $versao, array $opcoes = []): true|\WP_Error` — exige `agenda_curar`; `Trava`; evento `pending` (senão `Já aprovado por <nome> em <d/m/Y H:i>.` / `Já rejeitado por…`, lendo `_agenda_decisao`); `versao` atual; `Patrocinio::pode_ver`; local `pending` ⇒ `aprovar_local` antes; `EventoDados::validar` (origem lida da meta); publica dentro de `Guarda::publicando_validado`; `_agenda_aprovado_por/_em`, `_agenda_decisao`, `_agenda_validado`; apaga `_agenda_motivo_rejeicao`; `Upload::publicar` (capa + galeria); `$opcoes['liberar']` (só dono, evento restrito) ⇒ limpa `_agenda_pediu_patrocinio`, log `patrocinio_dispensado`; log `aprovado`; `Emails::aprovado($id, false)`.
  - `Curadoria::rejeitar_evento(int $id, int $ator, string $versao, string $motivo): true|\WP_Error` — mesmas checagens; motivo 1–1000; status `agenda_rejeitado`; `_agenda_motivo_rejeicao`; log `rejeitado` (`motivo`); `Emails::rejeitado`.
  - `Curadoria::aprovar_local(int $local_id, int $ator): true|\WP_Error` (exige uma das 4 cidades; log `local_aprovado`); `Curadoria::descartar_local(int $local_id, int $ator): true|\WP_Error` (só se nenhum evento publicado usa; `draft`; log `local_descartado`).
  - `Curadoria::reativar_evento(int $id, int $ator): true|\WP_Error` (exige `_agenda_cancelado`, `pode_ver`; log `reativado`).
  - `Curadoria::fila(string $aba, int $user_id): array` — abas `pendentes` (eventos `pending`), `edicoes` (publicados com `META_EDICAO`), `patrocinio` (restritos; vazio para quem não é dono), `locais` (locais `pending`, menos os que só servem a eventos restritos, para não-donos); restritos só para o dono; mais antigo primeiro; item `['id', 'tipo' => 'evento'|'edicao'|'local', 'titulo', 'cidade', 'enviado_em', 'autor_id', 'restrito']`. `Curadoria::contagem(int $user_id): int` (para o número no menu).
  - `Curadoria::historico_organizador(int $user_id): array{publicados:int, rejeitados:int, pendentes:int, bloqueado:bool}`.

- [ ] **Step 1: Testes que falham:**
  - `test_aprovar_publica_registra_e_avisa`; `test_aprovar_aprova_o_local_novo`; `test_aprovar_publica_os_anexos` (status `inherit`).
  - `test_segundo_curador_ve_ja_aprovado_por` (nome do primeiro na mensagem; status e log sem segunda linha).
  - `test_versao_desatualizada_recusada` (organizador atualiza no lugar depois que o curador leu a versão — Review Focus 1).
  - `test_rejeitar_exige_motivo` e `test_rejeitar_avisa_com_motivo`.
  - `test_curador_nao_aprova_restrito` (WP_Error, `pending` mantido) e `test_dono_aprova_restrito_e_pode_liberar`.
  - `test_pago_da_comunidade_aprovado_por_curador` (B3).
  - `test_organizador_nao_aprova` (sem `agenda_curar` ⇒ erro).
  - `test_fila_por_aba_e_restritos_so_para_o_dono`.
  - `test_aprovar_local_exige_cidade`; `test_descartar_local_em_uso_recusado`.
  - `test_reativar_desfaz_so_o_cancelamento_da_serie` (data cancelada antes da série continua cancelada); `test_reativar_exige_cancelado`.
- [ ] **Step 2: Rodar** `$T --filter 'TestCuradoria|TestOcorrencias'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): curadoria — aprovação, rejeição, locais e reativação`

---

### Task 13: Fila e tela de revisão no painel

**Files:**
- Create: `includes/Admin/Fila.php`, `includes/Admin/FilaVista.php`, `includes/Admin/RevisaoVista.php`, `tests/TestFila.php`
- Modify: `includes/Plugin.php`, `includes/Admin/EventoMetaboxVista.php` (botão "Reativar evento" quando cancelado; aviso "Há uma edição pendente — revise pela Fila" com link; aviso de que eventos da comunidade se aprovam pela Fila), `includes/Admin/EventoMetabox.php` (handler `admin_post_agenda_reativar`), `assets/admin.js` (confirmação `Tem certeza que quer reativar o evento "<título>"?`)

**Interfaces:**
- Consumes: `Curadoria::*`, `Edicoes::*`, `Locais::buscar`, `Organizador::bloquear`, `Patrocinio::pode_ver`, `Avisos`, `Links`, `EventoDados::versao/estado`.
- Produces:
  - Submenu "Fila" em `edit.php?post_type=agenda_evento`, slug `agenda-fila`, capability `agenda_curar`, rótulo com contagem.
  - `Fila::renderizar(): void` — sem `evento`/`local` ⇒ `FilaVista::render(string $aba, int $user_id): string` (abas; "Pedem patrocínio" só para o dono); com `evento=<id>` ⇒ `RevisaoVista::render_evento(int $id, int $user_id): string`; com `local=<id>` ⇒ `RevisaoVista::render_local(int $id, int $user_id): string`. Evento inexistente, de outro tipo ou restrito para quem não é dono ⇒ **a mesma** mensagem `Item não encontrado.`
  - Revisão de evento: dados, capa e galeria, datas (para edição: lado a lado atual × proposta, com `Edicoes::datas_propostas`), local (novo: duplicatas `Locais::buscar(<nome>)` sem ele mesmo, cada uma com o formulário existente de `agenda_mesclar_local`), organizador (nome, e-mail, WhatsApp, cidade, "você é", `historico_organizador`, botão bloquear/desbloquear), registro (`Log::da_entidade`). Já decidido ⇒ "Já aprovado por X em Y" e nenhum botão. Pendente ⇒ formulários **Aprovar** e **Rejeitar** (textarea `required`) com `versao` oculta, nonce `agenda_decidir_<id>`; para evento novo, link "Editar antes de aprovar" (`get_edit_post_link`); para o dono em evento restrito, checkbox "Liberar para os curadores (sem patrocínio)".
  - Handlers `admin_post_`: `agenda_aprovar`, `agenda_rejeitar`, `agenda_aprovar_edicao`, `agenda_rejeitar_edicao`, `agenda_aprovar_local`, `agenda_descartar_local`, `agenda_bloquear_organizador`, `agenda_reativar` — cada um: nonce + `agenda_curar` + `pode_ver`; resultado em `Avisos`; volta à revisão (ou à fila depois de decidir).

- [ ] **Step 1: Testes que falham:**
  - `test_menu_so_para_curador`.
  - `test_restrito_tem_a_mesma_resposta_que_inexistente` (Review Focus 5).
  - `test_revisao_ja_decidida_sem_botoes`; `test_revisao_sugere_duplicatas`; `test_revisao_mostra_historico_do_organizador`; `test_revisao_escapa_conteudo_do_organizador`; `test_revisao_de_edicao_mostra_atual_e_proposta`.
  - `test_aprovar_sem_nonce_ou_sem_cap_nao_aprova` (cada um sozinho); `test_rejeitar_sem_motivo_vira_aviso`.
  - `test_reativar_pelo_metabox_confirma_e_loga` (botão presente só em cancelado; handler exige nonce e cap); `test_metabox_avisa_edicao_pendente`.
- [ ] **Step 2: Rodar** `$T --filter TestFila` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Verificação manual** (itens 5–6).
- [ ] **Step 6: Commit** `feat(agenda): fila de curadoria no painel`

---

### Task 14: "Meus eventos" — status, pré-visualização, cancelamento e vínculo por e-mail

**Files:**
- Create: `includes/Comunidade/MeusEventos.php`, `includes/Vista/MeusEventosVista.php`, `tests/TestMeusEventos.php`
- Modify: `includes/Plugin.php`

**Interfaces:**
- Consumes: `Envio::pode_editar`, `Edicoes::pendente/descartar`, `Ocorrencias::*`, `Publico::render_evento`, `Organizador::bloqueado`, `Links`, `Log::registrar`.
- Produces:
  - `MeusEventos::itens(int $user_id): array` — eventos do autor (fora da lixeira), mais recente primeiro; cada item `['id','titulo','status_rotulo','motivo','proxima_data','pode_editar','pode_cancelar']`. Rótulos: `Em análise` · `Publicado` · `Publicado — edição em análise` · `Rejeitado` (+ motivo) · `Cancelado` · `Encerrado`.
  - `MeusEventos::cancelar(int $user_id, int $evento_id, int $ocorrencia_id = 0): true|\WP_Error` — autor + `publish`; ocorrência precisa ser do evento; data ⇒ `Ocorrencias::cancelar` (log `cancelado_data`); série ⇒ `cancelar_serie` + `Edicoes::descartar` se houver (log `cancelado_serie`). Imediato, sem curador.
  - `MeusEventos::tratar_post(): void` (ação `agenda_maisblog_post_meus-eventos`): nonce `agenda_org_cancelar_<id>_<ocorrencia>`, depois PRG.
  - Tela (`MeusEventosVista::render`): lista; `?cancelar=<id>[&data=<ocorrencia>]` (GET) mostra **só a confirmação** `Tem certeza que quer cancelar o evento "<título>"?` / `Tem certeza que quer cancelar a data de <dd/mm/aaaa> do evento "<título>"?` com botão que faz o POST; `?ver=<id>` mostra `Publico::render_evento` só se o usuário é o autor (B7), senão `Evento não encontrado.`; link "Enviar evento", link sair (`wp_logout_url(Links::entrar())`); bloqueado ⇒ aviso e sem links de editar.
  - `MeusEventos::vincular_por_email(int $user_id, string $email): int` em `agenda_maisblog_organizador_entrou` (decisão 14b) — eventos com `_agenda_origem` ≠ organizador e `_agenda_enviado_por_contato` igual ao e-mail (sem caixa/espaços) passam a ter `post_author = $user_id`; log `vinculado_ao_organizador` por evento; devolve quantos.

- [ ] **Step 1: Testes que falham:**
  - `test_lista_so_os_meus`; `test_rotulos_de_status` (inclui "edição em análise" e motivo da rejeição).
  - `test_get_de_cancelar_so_confirma` (HTML tem a frase com o título; nada cancelado).
  - `test_cancelar_data_e_serie_pelo_post`; `test_cancelar_sem_nonce_nao_cancela`.
  - `test_cancelar_evento_de_outro_recusado` e `test_cancelar_ocorrencia_de_outro_evento_recusada` (Review Focus 2).
  - `test_cancelar_serie_descarta_edicao_pendente`.
  - `test_pre_visualizar_o_proprio_pendente` e `test_pre_visualizar_de_outro_nao`.
  - `test_vincula_por_email_ao_entrar` e `test_nao_vincula_contato_diferente_nem_evento_da_comunidade`.
- [ ] **Step 2: Rodar** `$T --filter TestMeusEventos` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): meus eventos e cancelamento pelo organizador`

---

### Task 15: Lembrete diário de pendentes, limpeza de órfãos e lote do cron

**Files:**
- Create: `includes/Lembretes.php`, `tests/TestLembretes.php`
- Modify: `includes/Cron.php`, `tests/TestCron.php` (`test_processa_em_lotes` usa lote 5 com 6 eventos)

**Interfaces:**
- Consumes: `Curadoria::fila`, `Patrocinio::e_dono`, `Emails::lembrete`, `Upload::limpar_orfaos`.
- Produces:
  - `Lembretes::enviar(\DateTimeImmutable $agora): int` (e-mails enviados) — itens (eventos `pending` e edições) enviados há mais de 2 dias (`post_date`/`enviado_em` < `$agora - 2 dias`); um e-mail consolidado por destinatário com só o que ele pode ver (curadores: não restritos; dono: todos); nenhum item ⇒ nenhum e-mail; uma vez por dia (option `agenda_maisblog_lembrete_dia` = `Y-m-d`).
  - `Cron::lote(): int` = `apply_filters('agenda_maisblog_cron_lote', self::LOTE)` usado no lugar de `self::LOTE`.
  - `Cron::rodar()` passa a chamar, depois de `executar()` e cada um em seu `try/catch` com o mesmo `error_log`, `Lembretes::enviar($agora)` e `Upload::limpar_orfaos($agora)`.

- [ ] **Step 1: Testes que falham:**
  - `test_sem_pendentes_nao_envia`; `test_pendente_ha_mais_de_2_dias_envia_consolidado` (2 itens ⇒ 1 e-mail por curador com os 2 títulos); `test_menos_de_2_dias_nao_entra`; `test_uma_vez_por_dia`; `test_restrito_so_no_lembrete_do_dono`.
  - `test_rodar_chama_lembrete_e_limpeza` (e falha de um não impede o outro).
  - `TestCron::test_processa_em_lotes` com filtro de lote 5 e 6 eventos.
- [ ] **Step 2: Rodar** `$T --filter 'TestLembretes|TestCron'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): lembrete diário de pendentes e limpeza de uploads órfãos`

---

### Task 16: Dados pessoais (LGPD) e fechamento

**Files:**
- Create: `includes/Privacidade.php`, `tests/TestPrivacidade.php`
- Modify: `includes/Plugin.php`

**Interfaces:**
- Produces:
  - `Privacidade::registrar_exportador(array $exp): array` (`wp_privacy_personal_data_exporters`, chave `agenda-maisblog`) e `Privacidade::exportar(string $email, int $pagina = 1): array` — grupo "Agenda +blog": user meta `agenda_*` e nome do usuário com esse e-mail; eventos com `_agenda_enviado_por_contato` igual ao e-mail (título + nome/contato de quem enviou).
  - `Privacidade::registrar_apagador(array $ap): array` e `Privacidade::apagar(string $email, int $pagina = 1): array` — apaga `agenda_whatsapp`, `agenda_cidade`, `agenda_voce_e`, `agenda_optin`, `agenda_optin_em` (mantém `agenda_privacidade_em` como prova do aceite: `items_retained` com mensagem); limpa `_agenda_enviado_por_nome/_contato` dos eventos encontrados; eventos e conta permanecem.

- [ ] **Step 1: Testes que falham:** `test_exportador_e_apagador_registrados`; `test_exporta_organizador`; `test_exporta_evento_cadastrado_por_terceiro`; `test_apaga_dados_e_mantem_evento`; `test_fluxo_completo_nao_deixa_dado_pessoal_no_log` (envia, edita, aprova, rejeita edição, cancela; nenhuma linha de `agenda_log` contém o e-mail, o WhatsApp nem o nome do organizador).
- [ ] **Step 2: Rodar** `$T --filter TestPrivacidade` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Suíte completa:** `$T` → todos PASS, sem avisos/deprecations.
- [ ] **Step 6: Atualizar** a seção "Pendências para o Plano 3" do registro de execução (lista abaixo) e fazer a verificação humana.
- [ ] **Step 7: Commit** `feat(agenda): exportação e apagamento de dados pessoais`

---

## Verificação humana (navegador real, wp-env em http://localhost:8888)

Para ver os e-mails localmente, crie um `.wp-env.override.json` **só local** (não versionar) mapeando um mu-plugin que grava os `wp_mail` em `wp-content/debug-emails.log` no ambiente `development`.

1. Entrar: e-mail → código chega → perfil → "meus eventos"; cookie `wordpress_logged_in_*` com validade ~90 dias (DevTools); `/wp-admin/` como organizador redireciona; sem barra de administração.
2. E-mail de um editor em `/agenda/entrar/`: tela igual, e-mail recebido aponta para `wp-login.php`; o login normal (`wp-login.php`) continua igual.
3. Enviar evento no celular (DevTools 375 px): busca de local digitando, CEP preenchendo (e com a rede bloqueada para viacep.com.br), novo local, recorrência semanal, capa grande e pequena, galeria com 5 arquivos.
4. Editar evento publicado: versão antiga continua em `/agenda/evento/<slug>/`.
5. Fila com dois navegadores e dois curadores: aprovar no primeiro, tentar no segundo ⇒ "Já aprovado por…". Link "Revisar evento" do e-mail abre a revisão e não aprova.
6. Com um curador sem `agenda_patrocinio`: evento que pediu patrocínio não aparece na fila, na lista, na busca do painel, nem por `post.php?post=<id>&action=edit`.
7. Cancelar data e evento em "meus eventos": a confirmação nomeia o evento/data; a agenda pública reflete na hora. "Reativar evento" no painel.

## Fora do Plano 2

"Entrar com Google" (só o ponto de extensão existe) · níveis de patrocínio, validade, valor do acordo e destaques no topo · grade de mês/semana · `.ics` · JSON-LD · sitemap próprio · regras do WP Rocket e limpeza de cache · visual definitivo · telas "Organizadores" e "Registro" no painel · migração do evento do TEC · `uninstall.php` · instalação em produção.

## Pendências para o Plano 3 (anotar no registro de execução)

- WP Rocket: excluir `/agenda/entrar/`, `/agenda/enviar/`, `/agenda/meus-eventos/` do cache e não cachear para usuários logados nessas rotas; limpar cache da agenda ao aprovar/editar/cancelar/reativar.
- Produção: `gd_info()` com suporte a WebP; `upload_max_filesize` ≥ 5M e `post_max_size` ≥ 26M; IP real atrás do firewall da Hostinger (`agenda_maisblog_ip`); REST `agenda-maisblog/v1` não bloqueada por plugin de segurança; `wp_attachment_pages_enabled`; texto do aviso de privacidade; lista de curadores; conceder `agenda_patrocinio` ao usuário do Danillo; prazo de retenção de dados pessoais (decisão dele).
- Decisão B3 (evento pago da comunidade aprovado por curador) confirmada pelo Danillo antes de instalar.
