# Agenda +blog — Plano 2: Comunidade — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Organizadores entram sem senha, enviam e editam eventos pelo site; curadores aprovam/rejeitam numa fila no painel com registro e e-mails; eventos com pedido de patrocínio ficam visíveis só ao dono; as pendências obrigatórias da revisão final do Plano 1 ficam resolvidas.

**Architecture:** Tudo continua no plugin `agenda-maisblog` (branch `feature/agenda-maisblog`). Evento enviado pela comunidade usa o status nativo `pending` e a meta `_agenda_origem = organizador`; a edição de um evento no ar fica numa meta à parte (`_agenda_edicao_pendente`) e só é aplicada na aprovação. As três telas públicas novas (`/agenda/entrar/`, `/agenda/enviar/`, `/agenda/meus-eventos/`) são rotas do próprio plugin (mesmo mecanismo de `Publico`), com o miolo em `includes/Vista/*` e o processamento em `includes/Comunidade/*`. A sessão do organizador é o cookie de autenticação do próprio WordPress (token guardado como hash em `session_tokens`) com validade de 90 dias. Decisões concorrentes e escritas do organizador sobre o mesmo evento passam pela mesma trava (`GET_LOCK`).

**Tech Stack:** PHP 8.2, WordPress 7.1 (mínimo 6.9), PHPUnit 9.6 + yoast/phpunit-polyfills 2.x, `@wordpress/env`. Sem dependências novas. JS puro (sem build).

**Spec:** `docs/superpowers/specs/2026-11-28-agenda-comunidade-design.md` (autoridade). Contexto: Plano 1 (`2026-11-28-agenda-plano1-base-agenda-publica.md`), registro de execução (`2026-11-28-agenda-plano1-registro-execucao.md`) e pre-flight (`.superpowers/sdd/2026-11-28-agenda-plano2-comunidade/preflight.md`). **Confie no código da branch, não no texto do Plano 1.**

## Global Constraints

- Tudo em `wordpress/agenda-maisblog/` (caminhos abaixo são relativos a essa pasta). Namespace `MaisBlog\Agenda`, text domain `agenda-maisblog`, meta privadas `_agenda_*`, user meta `agenda_*`. Textos de tela e e-mail em português.
- Testes: `T="npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit"` (rodar dentro de `wordpress/agenda-maisblog/`, Docker aberto). Toda classe de teste estende `AgendaTestCase`. **Nenhum e-mail sai de teste**: use `AgendaTestCase::capturar_emails()` (Task 6). Cookies de autenticação em teste: `add_filter( 'send_auth_cookies', '__return_false' )`; cookie próprio só com `headers_sent()` falso (em teste, setar `$_COOKIE` à mão). Cabeçalhos HTTP não são observáveis no CLI (`nocache_headers()` sai cedo quando `headers_sent()`): teste a ação do plugin que antecede a chamada. Redirecionamento + `exit` testado lançando `SaiuException` no filtro `wp_redirect` (padrão já usado).
- **Nada vai para produção neste plano** (instalação é o Plano 3, com autorização do Danillo). Não tocar no Novamira, no The Events Calendar, no `wp-login.php`, no Login Lockdown nem no Login Security Captcha.
- `AGENDA_MAISBLOG_VERSAO` passa a `0.2.0` (Task 5; rotas e meta mudam).
- Toda ação de curador e todo envio do organizador grava em `agenda_log` (`Log::registrar`). **Nenhum dado pessoal no log** (nome, e-mail, WhatsApp, contato): só IDs de usuário, nomes de campos alterados e motivos.
- Todo handler novo: nonce + capability/posse conferidos no servidor; saída escapada; entrada `wp_unslash` + sanitização; ao gravar, `wp_slash()` em título, conteúdo e arrays de meta; cada proteção tem um teste que falha se ela for removida.
- Item inexistente, de outro tipo ou restrito ao dono ⇒ **uma única resposta**: `WP_Error('agenda_nao_encontrado', 'Item não encontrado.')` (painel e handlers) — checada **antes** de status, decisão ou versão.
- As páginas `/agenda/entrar/`, `/agenda/enviar/`, `/agenda/meus-eventos/` chamam `Paginas::sem_cache()` (→ `nocache_headers()`) e saem com `noindex`. Nenhum dado pessoal em URL (nem e-mail na query string).
- Toda mudança de conteúdo público de um evento (aprovar, aprovar edição, cancelar, reativar, lixeira) dispara `do_action( 'agenda_maisblog_conteudo_mudou', $evento_id )` (o Plano 3 liga a limpeza do WP Rocket aí).
- E-mails só por `wp_mail`, HTML via cabeçalho `Content-Type` do próprio envio (nunca filtro global), um botão de ação, layout único, um `wp_mail` por destinatário.
- Marcação semântica com classes BEM (`agenda-form__campo`, `agenda-fila__item`…) e variáveis CSS existentes. **Sem investimento visual**: o visual definitivo é etapa própria (`docs/superpowers/design/briefing-visual-agenda.md`).
- Limites (constantes de classe, filtráveis): código 6 dígitos, 15 min, uso único, 5 tentativas por código; pedidos de código: 3 por e-mail/15 min, 10 por e-mail/24 h, 10 por IP/hora; verificações: 30 por IP/hora; envios: 5 eventos novos e 10 edições por organizador/24 h (consumidos só em sucesso); 30 imagens por usuário/24 h; busca de locais 30/min por usuário; CEP 20/10 min por usuário; imagem ≤ 5 MB (`5 * MB_IN_BYTES`), JPG/PNG/WebP, capa ≥ 800×450 px, ≤ 6000 px por lado e ≤ 24 MP; galeria ≤ 4; título ≤ 120 caracteres; descrição ≤ 5000; motivo de rejeição 1–1000.

### ⚠ DECISÃO DO DONO EM ABERTO — não "corrigir" por conta própria

**B3:** evento **pago** enviado por organizador **sem** pedido de patrocínio pode ser aprovado por **qualquer** curador (spec §8/§12.2 restringem só o que *pediu/tem* patrocínio e o cadastro pago *pelo curador* em nome de terceiros). Se o Danillo decidir que todo pago é só dele, a mudança é **uma condição** em `Patrocinio::restrito()` (Task 4): acrescentar `|| ! _agenda_gratuito` para eventos de origem organizador. O executor implementa B3 como está e o teste `test_pago_da_comunidade_aprovado_por_curador` (Task 14) fixa esse comportamento.

### Decisões do dono (rulings — vinculantes)

1. Edição de evento **no ar** feita pelo curador que falha na validação **não** tira o evento do ar: os valores anteriores (inclusive a capa) ficam e o erro aparece (spec decisão 10).
2. Ação **"Reativar evento"** só para curador, em evento cancelado, com confirmação e log.
3. `agenda_patrocinio` fica com um único usuário nomeado (o Danillo), concedida **ao usuário** na instalação (Plano 3), nunca a um papel; cap herdada de papel **não** conta.
4. Dados pessoais de organizadores/remetentes só em user/post meta, nunca no log, e cobertos pelas ferramentas de exportar/apagar dados pessoais do WP. **Prazo de retenção: em aberto (decisão do Danillo).**
5. Se já existe página `/agenda/` no site real é verificado no Plano 3.

### Decisões do construtor (custo se estiver errada)

- **B1** Evento da comunidade usa o status nativo `pending` + `_agenda_origem = organizador` (meta com `auth_callback` falso). Evento `organizador` só sai de `pending` pela Fila (`Guarda::publicando_validado`) e nenhuma guarda o rebaixa para `draft`. Custo: baixo.
- **B2** Edição pendente = meta `_agenda_edicao_pendente` (array) no próprio evento; as datas da edição são guardadas como regra e geradas na revisão/aprovação. Custo: baixo.
- **B4** Pedido de patrocínio numa edição restringe o evento inteiro ao dono enquanto a edição está pendente (meta derivada `_agenda_restrito`). Ao aprovar evento restrito, o dono pode marcar "Liberar para os curadores (sem patrocínio)". Níveis/destaques: Plano 3. Custo: baixo.
- **B5** "Editar antes de aprovar" vale para evento novo (abre o editor do painel; continua `pending`; o local novo continua selecionado). Edição pendente de evento no ar: aprovar ou rejeitar. Custo: médio-baixo.
- **B6** Contas da equipe (`edit_posts`, `agenda_curar`, `manage_options` ou `agenda_patrocinio`) nunca recebem código: resposta idêntica e e-mail "sua conta entra pelo login do painel" com link para `wp-login.php`. Custo: baixo.
- **B7** Pré-visualização do evento pendente pelo autor em `/agenda/meus-eventos/?ver=<id>` (o WP só mostra `pending` a quem tem `edit_post`). Custo: baixo.
- **B8** Upload nasce como anexo `private`, nome aleatório, título neutro; vira `inherit` na aprovação; órfãos > 48 h apagados pela tarefa diária. Reencode **só com GD** (descarta EXIF e bytes anexados, após `maybe_exif_rotate()`); sem GD ⇒ recusa. Custo: WebP recusado se o GD de produção não tiver WebP (verificar no Plano 3).
- **B9** Sem JS, a busca de local não funciona: o organizador usa "Cadastrar novo local"; o curador mescla duplicatas. Custo: baixo.
- **B10** Cancelar a série com edição pendente descarta a edição (log). "Reativar" desfaz só as datas que cancelamentos de série cancelaram. Cancelar a última data ativa marca o evento como cancelado. Custo: baixo.
- **B11** Destinatários "curadores" = todos com `agenda_curar` (inclui editores e administradores), filtro `agenda_maisblog_destinatarios_curadoria`. Custo: e-mail demais para editores — o filtro resolve.
- **B12** `Acesso::entrar` dispara `wp_login` (plugins de auditoria/segurança veem o login). O passo do código fica preso a um token de 15 min guardado em transiente **e** num cookie HttpOnly do mesmo navegador (impede login CSRF e tira o e-mail da URL). O limite por e-mail permite a alguém bloquear o e-mail de outro por 24 h: aceito e documentado. Custo: baixo.

## Review Focus

1. **Troca depois da revisão:** o organizador muda o evento (ou a edição) enquanto o curador está com a tela aberta, ou no meio da aprovação; o curador aprova ⇒ recusado ("o evento mudou, revise de novo"). Testes nas Tasks 11 (`test_versao_velha_recusada_apos_nova_proposta`), 12 (`test_escrita_do_organizador_respeita_a_trava`) e 14 (`test_versao_desatualizada_recusada`).
2. **Adulteração de ID:** organizador edita/cancela evento de outro, cancela ocorrência de outro evento ou anexa imagem de outra pessoa ⇒ recusado, nada muda. Testes nas Tasks 12 e 17.
3. **Arquivo malicioso:** PHP ou SVG renomeado `.jpg`, JPEG com PHP anexado, GIF, imagem gigante em pixels ⇒ recusados ou regravados sem o conteúdo embutido, nome aleatório, invisíveis ao público até a aprovação. Testes na Task 9.
4. **Código de acesso:** força bruta (inclusive em paralelo), reuso, expirado, muitos e-mails do mesmo IP, descobrir e-mails cadastrados ou da equipe pela resposta ⇒ tudo barrado, resposta idêntica, e-mail fora da URL. Testes nas Tasks 7 e 8.
5. **Patrocínio vazando:** curador sem `agenda_patrocinio` chega ao evento restrito por `post.php`, Fila, busca do painel, e-mail, botões de cancelar ou postando o ID num handler ⇒ mesma resposta de "não existe". Testes nas Tasks 4, 6, 14 e 15.

---

## File Structure

```
wordpress/agenda-maisblog/
├── includes/
│   ├── EventoDados.php           NOVO  normalizar/validar/gravar/estado/versão do evento (extraído do metabox)
│   ├── Guarda.php                NOVO  guarda de publicação, bypass delimitado, exclusão lógica
│   ├── Patrocinio.php            NOVO  "restrito ao dono": map_meta_cap, lista do painel, _agenda_restrito
│   ├── Emails.php                NOVO  layout + mensagens + destinatários
│   ├── Trava.php                 NOVO  GET_LOCK (Task 7)
│   ├── Edicoes.php               NOVO  edição pendente de evento no ar
│   ├── Curadoria.php             NOVO  aprovar/rejeitar evento e local, reativar, fila
│   ├── Lembretes.php · Privacidade.php   NOVOS
│   ├── Admin/Avisos.php · Admin/Fila.php · Admin/FilaVista.php · Admin/RevisaoVista.php   NOVOS
│   ├── Comunidade/Links.php · Paginas.php · Organizador.php · Limite.php · Acesso.php · EntrarTela.php
│   │   · Upload.php · Cep.php · LocaisApi.php · Envio.php · EnvioTela.php · MeusEventos.php   NOVOS
│   ├── Vista/EntrarVista.php · EnvioVista.php · MeusEventosVista.php   NOVOS
│   └── (modificados) Plugin.php · Tipos.php · Publico.php · Locais.php · Ocorrencias.php · Cron.php · Log.php
│       · Admin/EventoMetabox.php · Admin/EventoMetaboxVista.php · Admin/LocalMetabox.php
├── templates/comunidade.php · templates/emails/layout.php     NOVOS
├── assets/comunidade.js (NOVO) · assets/agenda.css (+ formulário mínimo) · assets/admin.js (+ reativar)
└── tests/  SaiuException.php (movida) · Fabrica.php (+ organizador, imagem, arquivo, capa) · Test*.php novos
```

Ordem de dependência: 1 → 2 → 3 → 4 → 5 → 6 → 7 → 8; 9, 10 dependem de 7; 11 de 4, 6, 7, 9; 12 de 10, 11; 13 de 12; 14 de 11; 15 de 14; 16 de 15; 17 de 12, 11; 18 de 14, 9; 19 de todas.

---

### Task 1: `EventoDados` e `Avisos` (refatoração) + log sem dados pessoais

**Files:**
- Create: `includes/EventoDados.php`, `includes/Admin/Avisos.php`, `tests/SaiuException.php`, `tests/TestEventoDados.php`, `tests/TestAvisos.php`
- Modify: `includes/Admin/EventoMetabox.php` (delegar), `includes/Admin/LocalMetabox.php` (usar `Avisos`), `includes/Plugin.php`, `includes/Tipos.php` (meta novas), `tests/bootstrap.php` (require `SaiuException.php`), `tests/TestEventoMetabox.php` (tirar a classe `SaiuException` da linha 8; chamar `Avisos::mostrar()`; ajustar o teste do log de cadastro), `tests/TestLocais.php` (chamar `Avisos::mostrar()`)

**Interfaces:**
- Produces:
  - `EventoDados::META_TEXTO` (o array hoje privado no metabox), `EventoDados::META_EDICAO = '_agenda_edicao_pendente'`, `EventoDados::CAMPOS_PESSOAIS = ['enviado_por_nome','enviado_por_contato']`.
  - `EventoDados::normalizar(array $dados): array` — o `normalizar()` atual, público.
  - `EventoDados::validar(int $post_id, array $campos, int $ator, array $ctx = []): true|\WP_Error` — regras atuais de `EventoMetabox::validar`; `$ctx`: `origem` (`'curador'` padrão | `'organizador'`: regra do pago **não** se aplica), `capa_id` (int; ausente = `get_post_thumbnail_id($post_id)`; `-1` ou `0` = sem capa), `local_pendente_de` (int user id: aceita local `pending` cujo `post_author` é esse usuário). Mensagens e códigos de erro atuais mantidos.
  - `EventoDados::gravar(int $post_id, array $campos): void` — o `gravar_campos()` atual; grava uma chave de `CAMPOS_PESSOAIS` **só se ela existir em `$campos`**; grava `_agenda_galeria` quando `$campos['galeria']` existir; sempre chama `tocar()`.
  - `EventoDados::estado(int $post_id): array`, `EventoDados::diferencas(array $antes, array $depois): array{antes: array, depois: array}` — campos de `CAMPOS_PESSOAIS` aparecem como `['alterado' => true]`, nunca com valor.
  - `EventoDados::tocar(int $post_id): void` (incrementa `_agenda_revisao`), `EventoDados::versao(int $post_id): string` = `md5(status|revisao|token da edição pendente)`.
  - `Admin\Avisos::adicionar(int $user_id, int $post_id, string $msg, string $tipo = 'error'): void` (`error|success|warning`; `post_id` 0 = aviso da tela), `Admin\Avisos::mostrar(): void` (em `admin_notices`; lê `post` ou `0`, mostra uma vez, escapa). Transiente `agenda_avisos_{user}_{post}`, 5 min.
  - Meta registradas em `Tipos::registrar_meta`: `_agenda_origem` (enum `curador|organizador`, padrão `curador`), `_agenda_revisao` (int), `_agenda_edicao_pendente` (array).
- `EventoMetabox::salvar()` mantém assinatura e comportamento, agora sobre `EventoDados`; o log `cadastrado_por_curador` passa a gravar `['enviado_por' => bool]` e o `editado` usa `diferencas()`.

- [ ] **Step 1: Testes que falham:**
  - `test_normalizar_converte_regra_para_int` (`'dias' => ['4']`, `'ordem' => '-1'` ⇒ ints).
  - `test_validar_pago_curador_sem_cap_erro` (`agenda_pago_sem_permissao`) e `test_validar_pago_origem_organizador_ok`.
  - `test_validar_aceita_local_pendente_do_mesmo_autor` e `test_validar_recusa_local_pendente_de_outro`.
  - `test_validar_usa_capa_do_contexto` (sem thumbnail, `capa_id` de anexo `image/jpeg` ⇒ true; `application/pdf` ou `-1` ⇒ `agenda_sem_capa`).
  - `test_gravar_incrementa_revisao`; `test_versao_muda_com_status_revisao_e_edicao`.
  - `test_gravar_sem_chaves_pessoais_preserva_enviado_por` (grava `enviado_por_nome = 'Maria'`; `gravar` com `$campos` sem as chaves ⇒ continua `Maria`).
  - `test_diferencas_nao_carrega_dado_pessoal`.
  - `TestEventoMetabox::test_curador_cadastra_gratuito` passa a afirmar `$log[0]->dados === ['enviado_por' => true]` e que o JSON do log não contém `Maria` nem `99999`.
  - `TestAvisos::test_mostra_uma_vez_e_escapa`, `test_isolado_por_usuario_e_post`.
- [ ] **Step 2: Rodar** `$T --filter 'TestEventoDados|TestAvisos|TestEventoMetabox|TestLocais'` → FAIL.
- [ ] **Step 3: Implementar** (mover código sem mudar regra; `chave_aviso`/`mostrar_aviso` saem de `EventoMetabox`/`LocalMetabox`; `Plugin` liga `Avisos::mostrar` uma vez).
- [ ] **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Commit** `refactor(agenda): EventoDados e Avisos compartilhados; log sem dados pessoais`

---

### Task 2: Guarda de publicação antes da gravação e bypass delimitado

**Files:**
- Create: `includes/Guarda.php`, `tests/TestGuarda.php`
- Modify: `includes/Admin/EventoMetabox.php` (remover `guardar_transicao` e `e_formulario_do_evento`; consultar `Guarda`), `includes/Admin/EventoMetaboxVista.php` (local atual sempre no select), `includes/Plugin.php`, `tests/TestEventoMetabox.php` (linhas ~74, 92, 118, 250: ver Step 1)

**Interfaces:**
- Consumes: `EventoDados::normalizar/validar`, `EventoMetabox::contexto_externo()`, `EventoMetabox::NONCE_ACAO/NONCE_CAMPO`, `Avisos::adicionar`.
- Produces:
  - `Guarda::publicando_validado(callable $fn): mixed` — contador estático de profundidade, `try/finally`; enquanto ativo, nenhuma guarda de publicação de evento atua. **Único caminho do código do plugin para publicar um evento da comunidade.**
  - `Guarda::e_formulario_do_evento(int $post_id): bool` (público; a lógica que hoje é privada em `EventoMetabox`, que passa a chamá-la).
  - `Guarda::filtrar_dados(array $data, array $postarr, array $bruto, bool $update): array` em `wp_insert_post_data` (prioridade 20), só `agenda_evento`, status antigo lido do banco:
    1. dentro do bypass ⇒ devolve igual;
    2. destino `publish|future`, antigo fora disso, `_agenda_origem = organizador` ⇒ `post_status = 'pending'` + aviso `Eventos enviados pela comunidade são aprovados pela Fila.` (qualquer contexto);
    3. destino ativo, antigo inativo, `contexto_externo()`, sem `_agenda_validado` e não é o formulário completo ⇒ `draft` + aviso atual;
    4. **só com destino `publish|future`** e formulário completo: pré-valida `$_POST['agenda']` com `EventoDados` (título de `$data`; `capa_id` = `$postarr['_thumbnail_id']` quando presente, `-1` = sem capa). Erro e evento inativo ⇒ `draft`. Erro e evento **no ar** (ruling 1) ⇒ restaura `post_title`, `post_content` e `post_status` gravados. Nos dois casos registra `Guarda::erro_previo($id)` e guarda o `_thumbnail_id` anterior.
    - Regras 3–4 **nunca** mudam o status de evento com origem organizador (só a regra 2, que força `pending`).
  - `Guarda::erro_previo(int $post_id): ?\WP_Error`; `Guarda::foi_revertido(int $post_id): bool`; `Guarda::restaurar_capa(int $post_id): void` (devolve o `_thumbnail_id` anterior; chamado por `ao_salvar_post` quando há erro prévio em evento no ar, porque o núcleo aplica a capa do POST depois do filtro).
  - `EventoMetabox::ao_salvar_post`: com `erro_previo` ⇒ só aviso, nada gravado, não despublica (e chama `restaurar_capa` se estava no ar). No ramo de rascunho, a recusa de pago **não** se aplica a origem organizador. `salvar()` em evento que já estava no ar não chama `voltar_para_rascunho`; `voltar_para_rascunho` ignora eventos de origem organizador.
  - `Guarda::guardar_transicao(...)` em `transition_post_status`: rede de segurança para `wp_publish_post()` (não passa por `wp_insert_post_data`), regras 2–3.
  - `Guarda::sem_mensagem_de_publicado(string $location, int $post_id): string` em `redirect_post_location` (revertido ou erro prévio ⇒ `remove_query_arg('message')`).
  - `Guarda::capa_removida($meta_ids, int $object_id, string $meta_key): void` em `deleted_post_meta`: `_thumbnail_id` de `agenda_evento` ⇒ apaga `_agenda_validado`.
  - `EventoMetaboxVista`: o select de local inclui sempre o local atual do evento; se não publicado, rótulo `<nome> (novo — aguardando aprovação)`, selecionado.

- [ ] **Step 1: Testes que falham** (`TestGuarda`) e ajuste dos existentes:
  - Em `TestEventoMetabox` (testes que esperam `draft` após erro: ~74, 92, 118, 250): criar o evento com `'status' => 'draft'` onde a intenção é "evento novo inválido fica rascunho"; acrescentar `test_erro_em_evento_no_ar_mantem_publicado_e_metas` (Fabrica `publish` + `salvar` inválido ⇒ `publish`, metas antigas). Asserções de erro intactas.
  - `test_publicar_sem_validacao_no_painel_e_barrado_antes_de_gravar` — ouvinte em `transition_post_status`; tela `edit-agenda_evento` + `wp_update_post(publish)` ⇒ `draft` **e nenhuma transição para `publish` registrada**.
  - `test_wp_publish_post_tambem_volta_para_rascunho`.
  - `test_publicando_validado_permite_e_restaura` (também após exceção dentro do callable).
  - `test_evento_da_comunidade_nao_publica_pelo_painel` (formulário completo válido ⇒ continua `pending`, aviso da Fila).
  - `test_pendente_da_comunidade_salvo_com_erro_continua_pendente`.
  - `test_edicao_invalida_de_evento_no_ar_mantem_no_ar` (`cidade = ''` + título novo ⇒ `publish`, título e metas antigos, aviso `Escolha exatamente uma cidade.`) e `test_remover_capa_no_mesmo_post_de_evento_no_ar_e_recusado` (`_thumbnail_id = -1` ⇒ aviso `Defina a imagem de capa do evento.`, capa anterior restaurada, `publish`).
  - `test_edicao_valida_de_evento_no_ar_grava`.
  - `test_redirect_sem_mensagem_apos_reversao`; `test_remover_capa_limpa_validado`; `test_rascunho_pago_da_comunidade_salvo_pelo_curador`.
  - `test_metabox_mantem_local_pendente_do_evento` (render: opção do local `pending` presente e selecionada; salvar pelo ramo de rascunho mantém `_agenda_local_id`).
- [ ] **Step 2: Rodar** `$T --filter 'TestGuarda|TestEventoMetabox'` → FAIL.
- [ ] **Step 3: Implementar** conforme as Interfaces.
- [ ] **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Commit** `fix(agenda): guarda antes da gravação, bypass delimitado, edição no ar não despublica`

---

### Task 3: Exclusão lógica e registro da lixeira

**Files:**
- Modify: `includes/Guarda.php`, `includes/Plugin.php`, `tests/TestOcorrencias.php` (o teste de apagar, linha ~84, roda como administrador), `tests/TestGuarda.php`

**Interfaces:**
- Consumes: `Log::registrar`.
- Produces:
  - `Guarda::recusar_exclusao($delete, \WP_Post $post, bool $force)` em `pre_delete_post` (prioridade 20): se `$delete` já chegou `false`/não nulo, devolve como veio (não desfaz o bloqueio do XML-RPC da prioridade 10). `agenda_evento|agenda_local` fora de `auto-draft` ⇒ `false`, salvo `current_user_can('manage_options')`, WP-CLI, ou filtro `agenda_maisblog_permitir_exclusao` (padrão `false`). **O cron (usuário 0) é bloqueado:** itens da agenda ficam na lixeira; o `wp_scheduled_delete` tenta de novo a cada dia — aceito (spec §7, exclusão sempre lógica).
  - `Guarda::registrar_lixeira(int $post_id)` em `trashed_post` (log `lixeira` + ação `agenda_maisblog_conteudo_mudou`) e `untrashed_post` (log `restaurado`), só tipos da agenda.

- [ ] **Step 1: Testes que falham:** `test_curador_nao_apaga_definitivamente`, `test_administrador_apaga`, `test_lixeira_do_cron_nao_apaga_agenda` (`wp_doing_cron` verdadeiro, usuário 0), `test_auto_draft_pode_ser_apagado`, `test_xmlrpc_continua_bloqueado_para_admin`, `test_lixeira_e_restauracao_registram_log`.
- [ ] **Step 2: Rodar** `$T --filter 'TestGuarda|TestOcorrencias|TestEventoMetabox'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Commit** `fix(agenda): exclusão sempre lógica e lixeira registrada`

---

### Task 4: Patrocínio — evento restrito ao dono

**Files:**
- Create: `includes/Patrocinio.php`, `tests/TestPatrocinio.php`
- Modify: `includes/Plugin.php`, `includes/Tipos.php` (meta `_agenda_restrito` bool), `includes/EventoDados.php` (`gravar` chama `Patrocinio::atualizar_restrito`)

**Interfaces:**
- Consumes: `EventoDados::META_EDICAO`.
- Produces:
  - `Patrocinio::restrito(int $evento_id): bool` — `_agenda_pediu_patrocinio` verdadeiro **ou** `_agenda_nivel_patrocinio` ≠ `nenhum`/vazio **ou** edição pendente com `pediu_patrocinio`. (Autoridade para permissão. Ponto único da decisão B3.)
  - `Patrocinio::atualizar_restrito(int $evento_id): void` — grava `_agenda_restrito` = `restrito()`; ligado também a `added_post_meta`/`updated_post_meta`/`deleted_post_meta` das chaves `_agenda_pediu_patrocinio`, `_agenda_nivel_patrocinio` e `_agenda_edicao_pendente` (ignora as demais chaves; sem recursão).
  - `Patrocinio::e_dono(int $user_id): bool` = `! empty( get_userdata($id)->caps['agenda_patrocinio'] )` (só cap do **usuário**; papel não conta).
  - `Patrocinio::pode_ver(int $user_id, int $evento_id): bool` = `! restrito() || e_dono()`.
  - `Patrocinio::mapear(array $caps, string $cap, int $user_id, array $args): array` em `map_meta_cap`: `edit_post|read_post|delete_post|publish_post` e os nomes do tipo (`edit_agenda_item`…) sobre `agenda_evento` restrito e usuário não dono ⇒ `['do_not_allow']`.
  - `Patrocinio::meta_query_nao_restrito(): array` = `_agenda_restrito` NOT EXISTS ou `''`/`'0'`.
  - `Patrocinio::filtrar_lista_do_painel(\WP_Query $q): void` em `pre_get_posts`: só `is_admin()` + consulta principal + `agenda_evento` + não dono ⇒ aplica `meta_query_nao_restrito()` (não afeta `get_posts` internos, como o de `Locais::mesclar`).
  - `Patrocinio::bloquear_edicao_direta(): void` em `load-post.php`: `$_GET['post']` é `agenda_evento` e `! pode_ver` ⇒ `wp_die( __( 'You attempted to edit an item that doesn&#8217;t exist. Perhaps it was deleted?' ) )` — exatamente o que o núcleo responde para ID inexistente.
- A página pública de um evento restrito já publicado segue a visibilidade normal (spec §9).

- [ ] **Step 1: Testes que falham:**
  - `test_restrito_por_pedido_por_nivel_e_por_edicao` e `test_meta_restrito_acompanha_as_mudancas`.
  - `test_curador_sem_cap_nao_edita_nem_le_restrito` (evento normal: verdadeiros).
  - `test_administrador_sem_cap_de_usuario_tambem_nao`, `test_dono_ve_e_edita` (admin + `add_cap`), `test_cap_no_papel_nao_faz_dono` (`get_role('editor')->add_cap('agenda_patrocinio')` ⇒ editor não é dono; remover a cap do papel no fim).
  - `test_lista_do_painel_esconde_restrito` (consulta principal na tela `edit-agenda_evento`; busca `s=` também) e `test_lista_esconde_publicado_com_edicao_que_pediu_patrocinio` (B4).
  - `test_mesclar_local_move_tambem_evento_restrito`.
  - `test_cancelar_data_de_restrito_pelo_curador_da_403`.
  - `test_post_php_de_restrito_responde_como_inexistente` (mensagem de `WPDieException` igual para restrito e para ID inexistente).
- [ ] **Step 2: Rodar** `$T --filter TestPatrocinio` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Commit** `feat(agenda): eventos com patrocínio restritos ao dono`

---

### Task 5: Rotas da comunidade, links e o papel do organizador

**Files:**
- Create: `includes/Comunidade/Links.php`, `includes/Comunidade/Paginas.php`, `includes/Comunidade/Organizador.php`, `templates/comunidade.php`, `tests/TestPaginasComunidade.php`, `tests/TestOrganizador.php`
- Modify: `includes/Publico.php`, `agenda-maisblog.php` (versão `0.2.0`), `includes/Plugin.php`, `tests/Fabrica.php` (`organizador()`)

**Interfaces:**
- Produces:
  - `Publico::REGRA_COMUNIDADE = '^agenda/(entrar|enviar|meus-eventos)/?$'` → `index.php?agenda_pagina=$matches[1]`; `sanear_requisicao` aceita a página só quando essa regra casou (lendo do caminho). `Publico::e_pagina_agenda(?\WP_Query $q = null): bool` (lista ou uma das três; com `$q` lê `$q->get('agenda_pagina')`): com a consulta recebida em `ajustar_flags_da_lista`, `sem_404_na_lista`, `pular_consulta_principal`; global em `template`, `titulo`, `enfileirar`. `redirecionar_cidade`, `classes_do_corpo` e `filtros_atuais` continuam com `e_lista()`. Títulos: "Entrar — Agenda — +blog", "Enviar evento — Agenda — +blog", "Meus eventos — Agenda — +blog".
  - `Links::entrar(string $volta = '', array $args = []): string`, `Links::enviar(int $editar = 0): string`, `Links::meus_eventos(array $args = []): string`, `Links::fila(string $aba = 'pendentes'): string`, `Links::revisao_evento(int $id): string`, `Links::revisao_local(int $id): string` (painel `edit.php?post_type=agenda_evento&page=agenda-fila…`), `Links::volta_segura(string $volta): string` (só `/agenda/enviar/…` e `/agenda/meus-eventos/…` do próprio site; senão meus-eventos).
  - `Paginas::despachar(): void` em `template_redirect` prioridade 5, nas três páginas: `Paginas::sem_cache()` (dispara `do_action('agenda_maisblog_sem_cache', $pagina)` e chama `nocache_headers()`); **`entrar`**: logado com perfil completo ⇒ redireciona a `Links::volta_segura($_GET['volta'])`; logado incompleto ⇒ renderiza a etapa `perfil` **sem redirecionar**; **`enviar`/`meus-eventos`**: sem login ⇒ `Links::entrar(<página atual>)`; incompleto ⇒ `Links::entrar(<atual>, ['passo' => 'perfil'])`. Em POST: `do_action( "agenda_maisblog_post_{$pagina}" )`. `Paginas::render(string $pagina): string` = filtro `agenda_maisblog_render_{$pagina}`. `Paginas::noindex(array $robots): array` em `wp_robots`.
  - `Organizador::PAPEL = 'agenda_organizador'`; `e_conta_da_equipe(string $email): bool`; `obter_ou_criar(string $email): int|\WP_Error` (novo: `user_login`/`user_nicename` aleatórios `org_<12>`/`org-<12>`; existente sem ser equipe: `add_role` mantendo os demais; equipe ⇒ `WP_Error('agenda_conta_da_equipe')`); `e_so_organizador(int $id): bool`; `perfil_completo(int $id): bool` (curador conta como completo); `salvar_perfil(int $id, array $dados): true|\WP_Error`; `bloqueado(int $id): bool`; `bloquear(int $alvo, int $ator, bool $bloquear): true|\WP_Error` (só alvo `e_so_organizador`; log `organizador_bloqueado`/`organizador_desbloqueado`, tipo `usuario`).
  - User meta: `first_name`/`display_name`, `agenda_whatsapp` (dígitos, 10–13), `agenda_cidade` (slug das 4 ou `outra`), `agenda_voce_e` (`produtor|casa_espaco|artista|escola|poder_publico|outro`), `agenda_privacidade_em` (obrigatório), `agenda_optin` (padrão falso) + `agenda_optin_em` (só quando marcado; desmarcar apaga), `agenda_bloqueado`.
  - `Organizador::bloquear_painel(): void` em `admin_init` (`e_so_organizador` e fora de `wp_doing_ajax()` ⇒ `wp_safe_redirect( Links::meus_eventos() )`); `show_admin_bar` falso para eles.
  - `Fabrica::organizador(array $meta = [], bool $perfil = true): int`.

- [ ] **Step 1: Testes que falham:**
  - `test_rotas_das_tres_paginas`; `test_query_string_nao_sequestra`; `test_lista_continua_igual` (rodar `TestPublico`).
  - `test_paginas_sem_cache_e_noindex` (`did_action('agenda_maisblog_sem_cache')` = 1; `wp_robots` tem `noindex`).
  - `test_enviar_sem_login_vai_para_entrar_com_volta`; `test_perfil_incompleto_vai_para_perfil`; `test_entrar_logado_incompleto_nao_redireciona`; `test_entrar_logado_completo_vai_para_meus_eventos`; `test_volta_segura_recusa_externo` (`https://evil.example/`, `//evil`).
  - `TestOrganizador`: `test_conta_da_equipe`; `test_cria_organizador_sem_derivar_do_email`; `test_assinante_vira_organizador`; `test_equipe_recusada`; `test_salvar_perfil_valida`; `test_optin_desmarcado_por_padrao_e_data_quando_marcado`; `test_bloquear_so_organizador_e_loga`; `test_organizador_redirecionado_do_painel`; `test_ajax_e_curador_nao_redirecionados`; `test_sem_barra_de_admin`.
- [ ] **Step 2: Rodar** `$T --filter 'TestPaginasComunidade|TestOrganizador|TestPublico'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Commit** `feat(agenda): rotas da comunidade e papel do organizador`

---

### Task 6: E-mails — layout único, mensagens e destinatários

**Files:**
- Create: `includes/Emails.php`, `templates/emails/layout.php`, `tests/TestEmails.php`
- Modify: `tests/AgendaTestCase.php` (`capturar_emails(): void` liga `pre_wp_mail` devolvendo `true` e guardando os `$atts`; `emails(): array`)

**Interfaces:**
- Consumes: `Patrocinio::restrito/e_dono`, `Links::*`, `Ocorrencias::do_evento`.
- Produces:
  - `Emails::enviar(string $para, string $assunto, array $conteudo): bool` — `$conteudo`: `titulo`, `paragrafos` (string[]), `linhas` (rótulo ⇒ valor), `imagem` (URL|null), `botao` (`['texto','url']`|null). Tudo escapado; assunto sem `\r`/`\n` nem tags; `Content-Type: text/html; charset=UTF-8` no próprio `wp_mail`.
  - `Emails::curadores(bool $so_donos = false): string[]` — `so_donos` ⇒ usuários com `agenda_patrocinio` filtrados por `Patrocinio::e_dono`; senão todos com `agenda_curar`; e-mails válidos, sem repetição; filtro `agenda_maisblog_destinatarios_curadoria` (`$lista, $so_donos`).
  - `Emails::destinatarios_curadoria(int $evento_id): string[]` = `curadores( Patrocinio::restrito($evento_id) )`.
  - Mensagens (enviam, devolvem `bool`): `codigo(string $email, string $codigo)` · `conta_da_equipe(string $email)` (botão `wp_login_url()`) · `evento_recebido(int $evento_id)` · `novo_evento_curadores(int $evento_id)` (capa, título, primeira data, cidade, nome de quem enviou, botão **"Revisar evento"** ⇒ `Links::revisao_evento`) · `edicao_curadores(int $evento_id, string[] $campos_mudados)` · `aprovado(int $evento_id, bool $edicao)` · `rejeitado(int $evento_id, string $motivo, bool $edicao)` (botão "Editar e reenviar" ⇒ `Links::enviar($id)`) · `lembrete(string $para, array $itens)` (botão "Abrir a fila").
  - Organizador destinatário = e-mail do `post_author`.

- [ ] **Step 1: Testes que falham:**
  - `test_layout_escapa_e_assunto_sem_quebra` (título `<script>x</script>\r\nBcc: a@b.c` ⇒ `&lt;script&gt;`, assunto sem `\n`, nenhum cabeçalho `Bcc`).
  - `test_um_wp_mail_por_destinatario`.
  - `test_curadores` (curador, editor, admin sim; organizador não), `test_destinatarios_restrito_so_dono`, `test_dono_por_papel_nao_recebe`.
  - `test_revisar_evento_so_abre_o_painel` (URL com `page=agenda-fila` e `evento=<id>`; sem `aprovar`, `_wpnonce`, `action=`).
  - `test_rejeitado_leva_o_motivo`; `test_codigo_no_corpo`; `test_content_type_nao_vaza`.
- [ ] **Step 2: Rodar** `$T --filter TestEmails` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): e-mails da agenda`

---

### Task 7: Trava, limites e código de acesso (emissão, verificação, sessão de 90 dias)

**Files:**
- Create: `includes/Trava.php`, `includes/Comunidade/Limite.php`, `includes/Comunidade/Acesso.php`, `tests/TestTrava.php`, `tests/TestLimite.php`, `tests/TestAcesso.php`
- Modify: `includes/Plugin.php`

**Interfaces:**
- Consumes: `Organizador::e_conta_da_equipe/obter_ou_criar/e_so_organizador`, `Emails::codigo/conta_da_equipe`.
- Produces:
  - `Trava::executar(string $chave, callable $fn): mixed|\WP_Error` — `SELECT GET_LOCK(<prefixo>agenda_<chave>, 5)` / `RELEASE_LOCK` em `finally` (nome ≤ 64 caracteres: use hash curto da chave); sem trava ⇒ `WP_Error('agenda_ocupado', 'Outro curador está decidindo este item agora. Tente de novo.')`; filtro `agenda_maisblog_trava_obtida` (seam de teste).
  - `Limite::consumir(string $chave, int $maximo, int $janela_s): bool` (dentro de `Trava::executar('lim_'.$hash)`; janela fixa em transiente `agenda_lim_<hash>`; `false` quando estourou ou trava ocupada); `Limite::disponivel(string $chave, int $maximo): bool` (só lê); `Limite::ip(): string` (`REMOTE_ADDR`, filtro `agenda_maisblog_ip`); `Limite::chave_ip(string $prefixo): string` (HMAC do IP com `wp_salt()`).
  - `Acesso::normalizar_email(string $email): string` (`''` se inválido).
  - `Acesso::pedir_codigo(string $email, string $ip, ?int $agora = null): void` — **sempre silencioso**: limites estourados ⇒ não envia; equipe ⇒ `Emails::conta_da_equipe`; demais ⇒ `str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT)`, transiente `agenda_cod_<hmac(email)>` = `['hash' => hash_hmac('sha256', $codigo, wp_salt('auth') . $email), 'expira' => $agora + 900, 'tentativas' => 0]` (substitui o anterior), `Emails::codigo`.
  - `Acesso::verificar(string $email, string $codigo, string $ip, ?int $agora = null): int|\WP_Error` — inteira dentro de `Trava::executar('cod_'.hmac(email))` (trava ocupada ⇒ o mesmo erro, sem consumir tentativa); limite de IP; mensagem única para inexistente/expirado/errado/esgotado/ocupado: `Código incorreto ou expirado. Peça um novo código.` (`agenda_codigo_invalido`); erro incrementa `tentativas`, no 5º apaga; acerto (`hash_equals`) apaga **antes** de `obter_ou_criar` e devolve o user id.
  - `Acesso::entrar(int $user_id): true|\WP_Error` — recusa equipe; `wp_set_current_user` + `wp_set_auth_cookie($id, true, is_ssl())`; `do_action('wp_login', $user->user_login, $user)` (B12); `do_action('agenda_maisblog_organizador_entrou', $id, $user->user_email)`. **Ponto de extensão do "Entrar com Google"**: quem autenticar por outro meio chama `Organizador::obter_ou_criar` + `Acesso::entrar`.
  - `Acesso::validade_do_cookie(int $segundos, int $user_id, bool $lembrar): int` em `auth_cookie_expiration` ⇒ `90 * DAY_IN_SECONDS` quando `$lembrar` e `e_so_organizador`.

- [ ] **Step 1: Testes que falham** (`capturar_emails()` em todos):
  - `TestTrava`: `test_executa_e_devolve_o_valor`, `test_libera_apos_excecao`, `test_trava_ocupada_devolve_erro` (seam).
  - `TestLimite`: `test_consome_ate_o_maximo_e_reabre_na_janela`, `test_disponivel_nao_consome`, `test_chave_de_ip_nao_contem_o_ip`, `test_trava_ocupada_nao_consome`.
  - `test_codigo_de_seis_digitos_chega_por_email`; `test_codigo_guardado_so_como_hash`.
  - `test_expira_em_15_minutos` (`+901` erro; `+899` ok); `test_uso_unico`; `test_cinco_erros_invalidam_mesmo_o_codigo_certo`; `test_verificar_com_trava_ocupada_nao_conta_tentativa`; `test_novo_pedido_invalida_o_anterior`.
  - `test_limite_por_email`, `test_limite_por_ip`, `test_limite_de_verificacao_por_ip`.
  - `test_equipe_recebe_aviso_e_nunca_codigo`; `test_mensagem_de_erro_identica`.
  - `test_entrar_dispara_wp_login_e_acao_e_recusa_equipe`; `test_cookie_de_90_dias_so_para_organizador`.
- [ ] **Step 2: Rodar** `$T --filter 'TestTrava|TestLimite|TestAcesso'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): trava, limites e código de acesso sem senha`

---

### Task 8: Telas de entrar e primeiro acesso

**Files:**
- Create: `includes/Comunidade/EntrarTela.php`, `includes/Vista/EntrarVista.php`, `tests/TestEntrar.php`
- Modify: `includes/Plugin.php`, `assets/agenda.css` (regras mínimas `.agenda-form*`)

**Interfaces:**
- Consumes: `Acesso::*`, `Organizador::perfil_completo/salvar_perfil`, `Links::entrar/volta_segura`, `Paginas` (filtro `agenda_maisblog_render_entrar`, ação `agenda_maisblog_post_entrar`; o redirecionamento de quem já entrou é da Task 5).
- Produces:
  - `EntrarTela::tratar_post(): void` — `agenda_passo` = `email` | `codigo` | `perfil`; nonces `agenda_entrar_email`, `agenda_entrar_codigo`, `agenda_perfil`.
    - `email`: malformado ⇒ erro de formato; válido ⇒ `Acesso::pedir_codigo`, depois **sempre** cria um token `wp_generate_password(32, false)` em transiente `agenda_entrar_<hash(token)>` (15 min) com o e-mail normalizado, grava o cookie HttpOnly `agenda_entrar` (mesmo token, 15 min, `COOKIEPATH`, `is_ssl()`; só se `! headers_sent()`), e redireciona para `Links::entrar($volta, ['passo' => 'codigo', 't' => $token])`. **Nunca o e-mail na URL.** Os três casos (desconhecido, conhecido, equipe) criam exatamente um token.
    - `codigo`: token da URL precisa existir e casar com `$_COOKIE['agenda_entrar']` (senão volta à etapa do e-mail, sem consumir tentativa); `Acesso::verificar` com o e-mail do transiente; sucesso ⇒ apaga token/cookie, `Acesso::entrar`; perfil incompleto ⇒ etapa `perfil`; senão `Links::volta_segura($volta)`.
    - `perfil`: exige login; `salvar_perfil`; depois `volta`.
  - `EntrarVista::render(array $estado): string` — etapas `email` ("Se esse e-mail puder entrar, enviamos um código de 6 dígitos. Ele vale por 15 minutos."), `codigo` (`inputmode="numeric" autocomplete="one-time-code" maxlength="6"`, token em campo oculto), `perfil` (nome, WhatsApp, cidade, "você é", aceite obrigatório com link para `get_privacy_policy_url()` filtrável por `agenda_maisblog_aviso_privacidade_url`, opt-in **desmarcado**). `do_action('agenda_maisblog_login_opcoes')` abaixo do formulário de e-mail.
- Texto final do aviso de privacidade: pendência do Danillo/jurídico (spec §15).

- [ ] **Step 1: Testes que falham:**
  - `test_resposta_igual_para_desconhecido_conhecido_e_equipe` (mesmo formato de URL, um token cada, 1 e-mail cada) e `test_url_nunca_tem_o_email` (sem `@` nem o e-mail na URL de redirecionamento).
  - `test_nonce_invalido_no_email_nao_envia`; `test_nonce_invalido_no_codigo_nao_entra` (sem login, transiente do código intacto, `tentativas` igual); `test_nonce_invalido_no_perfil_nao_salva`.
  - `test_codigo_sem_o_cookie_do_mesmo_navegador_nao_entra` (login CSRF).
  - `test_codigo_certo_entra_e_pede_perfil_no_primeiro_acesso`; `test_perfil_completo_vai_para_volta`; `test_volta_externa_vira_meus_eventos`.
  - `test_perfil_sem_aceite_mostra_erro_e_nao_salva`.
  - `test_render_escapa` e `test_render_tem_ponto_de_extensao`.
- [ ] **Step 2: Rodar** `$T --filter TestEntrar` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Verificação manual** (itens 1–2 de "Verificação humana").
- [ ] **Step 6: Commit** `feat(agenda): telas de entrar e primeiro acesso`

---

### Task 9: Upload seguro de imagens

**Files:**
- Create: `includes/Comunidade/Upload.php`, `tests/TestUpload.php`
- Modify: `tests/Fabrica.php` (`imagem(string $mime, int $w, int $h): string` gera arquivo temporário com GD; `arquivo(string $conteudo, string $ext): string`)

**Interfaces:**
- Produces:
  - `Upload::processar(string $caminho, string $nome_original, int $user_id, string $papel): int|\WP_Error` (`capa|galeria`) — `require_once` de `wp-admin/includes/image.php` e `file.php` (funciona fora do painel); ordem: tamanho ≤ 5 MB; `finfo` **e** `wp_getimagesize` concordam e estão em `image/jpeg|image/png|image/webp`; pelo cabeçalho, ≤ 6000 px por lado e ≤ 24 MP (`MAX_PIXELS`, filtrável) **antes** de decodificar; capa ≥ 800×450; `wp_raise_memory_limit('image')`; editor **só GD** (filtro `wp_image_editors` durante a chamada; sem GD ⇒ `agenda_upload_editor`); `maybe_exif_rotate()`; salva como `agenda-<wp_generate_password(20, false)>.<ext do mime>` em `wp_upload_dir()`; `wp_insert_attachment` com `post_title = 'Imagem enviada'`, `post_status = 'private'`, `post_parent = 0`, `post_author = $user_id`; metadados; meta `_agenda_upload = $user_id`. Mensagens: `Envie uma imagem JPG, PNG ou WebP.` · `A imagem pode ter no máximo 5 MB.` · `A capa precisa ter pelo menos 800 × 450 pixels.` · `Imagem grande demais (máximo 6000 pixels de lado).`
  - `Upload::da_requisicao(array $arquivo, int $user_id, string $papel): int|\WP_Error` — `error === UPLOAD_ERR_OK` (mensagens para `INI_SIZE`/`FORM_SIZE`/`NO_FILE`), `is_uploaded_file`, depois `processar`.
  - `Upload::pertence(int $anexo_id, int $user_id): bool`; `Upload::vincular(int $evento_id, array $ids): void` (parent evento, continua `private`); `Upload::publicar(int $evento_id, array $ids): void` (`inherit`).
  - `Upload::limpar_orfaos(\DateTimeImmutable $agora): int` — `private` + `_agenda_upload` + parent 0 + > 48 h + não referenciado (capa, galeria, edição pendente) ⇒ `wp_delete_attachment($id, true)`.

- [ ] **Step 1: Testes que falham** (com `set_current_screen('front')`, fora do painel):
  - `test_aceita_jpg_png_webp` (WebP com `markTestSkipped` se o GD local não tiver WebP).
  - `test_recusa_php_renomeado_jpg`, `test_recusa_svg_renomeado_jpg`, `test_recusa_gif`.
  - `test_jpeg_com_php_anexado_e_regravado_sem_o_payload`.
  - `test_recusa_mais_de_5mb`; `test_capa_pequena_recusada_galeria_aceita`; `test_recusa_7000px`; `test_recusa_acima_de_24mp_sem_decodificar` (5000×5000 PNG ⇒ erro de tamanho).
  - `test_nome_aleatorio_titulo_neutro_e_privado`.
  - `test_rest_media_nao_lista_upload_privado`.
  - `test_pertence_e_publicar`; `test_limpar_orfaos_preserva_referenciados`.
- [ ] **Step 2: Rodar** `$T --filter TestUpload` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): upload seguro de imagens`

---

### Task 10: Busca de locais e CEP (endpoints)

**Files:**
- Create: `includes/Comunidade/Cep.php`, `includes/Comunidade/LocaisApi.php`, `tests/TestLocaisApi.php`
- Modify: `includes/Locais.php`, `includes/Plugin.php`, `tests/TestLocais.php` (se algum teste usar mais de 5 palavras)

**Interfaces:**
- Consumes: `Limite::consumir`, `Locais::buscar`, `Tipos::CIDADES`.
- Produces:
  - `Locais::buscar(string $termo, int $limite = 10)` — termo cortado em 60 caracteres, no máximo 5 palavras, palavras com menos de 2 caracteres ignoradas (nenhuma ⇒ `[]`).
  - `Cep::consultar(string $cep): array` — `['ok' => true, 'rua', 'bairro', 'cidade' (slug), 'cidade_nome']` ou `['ok' => false, 'motivo' => 'invalido'|'nao_encontrado'|'fora_da_regiao'|'indisponivel']`; `wp_remote_get('https://viacep.com.br/ws/<cep>/json/', ['timeout' => 3])`; cidade por comparação sem acento/caixa; valores sanitizados; cache `agenda_cep_<cep>`: 30 dias (sucesso/não encontrado/fora), 5 min (indisponível).
  - REST `agenda-maisblog/v1`: `GET /locais?q=` e `GET /cep/(?P<cep>\d{8})`; `permission_callback` = logado; limites 30/min e 20/10 min por usuário ⇒ 429; `/locais` devolve só `{id, nome, cidade}`.

- [ ] **Step 1: Testes que falham:** `test_buscar_corta_termo_e_palavras`, `test_buscar_ignora_palavras_curtas`, `test_rest_exige_login` (401), `test_rest_locais_limite_429`, `test_rest_locais_sem_endereco`, `test_cep_americana` (`pre_http_request`), `test_cep_fora_da_regiao`, `test_cep_nao_encontrado`, `test_cep_servico_fora_do_ar`, `test_cep_cache_evita_segunda_chamada`, `test_cep_com_letras_nao_casa_a_rota`.
- [ ] **Step 2: Rodar** `$T --filter 'TestLocaisApi|TestLocais'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): endpoints de busca de local e CEP`

---

### Task 11: Edição pendente de evento no ar (+ aprovação de local pendente)

**Files:**
- Create: `includes/Edicoes.php`, `tests/TestEdicoes.php`
- Modify: `includes/Locais.php` (`aprovar_pendente`), `includes/Tipos.php` (meta `_agenda_edicao_decidida` array, `_agenda_motivo_rejeicao_edicao` string), `tests/Fabrica.php` (`capa(int $post_id, int $autor = 0): int`, com `_agenda_upload` quando `$autor`)

**Interfaces:**
- Consumes: `EventoDados::*`, `Guarda::publicando_validado`, `Patrocinio::pode_ver/atualizar_restrito`, `Trava::executar`, `Upload::publicar`, `Emails::aprovado/rejeitado`, `Recorrencia::gerar`, `Ocorrencias::sincronizar`, `Log::registrar`.
- Produces:
  - `Locais::aprovar_pendente(int $local_id, int $ator): true|\WP_Error` — local `pending` com exatamente uma das 4 cidades ⇒ `publish` (log `local_aprovado`); local já publicado ⇒ `true`.
  - `Edicoes::propor(int $evento_id, int $autor, array $proposta): true|\WP_Error` — dentro de `Trava::executar('evento_'.$id)`; `$proposta`: `titulo`, `descricao`, `campos` (`EventoDados::normalizar` **sem** as chaves de `CAMPOS_PESSOAIS`), `capa_id`, `galeria` (int[]), `pediu_patrocinio`, `local_novo_id` (int, opcional); grava `META_EDICAO` (com `wp_slash`) = proposta + `autor`, `enviado_em` (mysql), `token` (`wp_generate_uuid4()`); substitui a anterior; `tocar`; `atualizar_restrito`; log `edicao_enviada` (nomes dos campos mudados). **Não toca em post, meta pública, termos nem ocorrências do evento no ar.**
  - `Edicoes::pendente(int $evento_id): ?array`; `Edicoes::datas_propostas(int $evento_id): array`.
  - `Edicoes::aprovar(int $evento_id, int $ator, string $versao, string $token): true|\WP_Error` — dentro de `Trava::executar('evento_'.$id)`, nesta ordem: evento existe e é `agenda_evento`, `user_can($ator,'agenda_curar')`, `pode_ver` (qualquer falha ⇒ `agenda_nao_encontrado`); sem edição pendente ou `versao` ≠ atual ⇒ se `_agenda_edicao_decidida['token'] === $token`: `Esta edição já foi <aprovada|rejeitada> por <nome> em <d/m/Y H:i>.`, senão `O evento mudou desde que você abriu. Revise de novo.`; `EventoDados::validar` (origem organizador, `capa_id` da proposta, `local_pendente_de` = autor); `Recorrencia::gerar` **antes de qualquer escrita** (exceção ⇒ `WP_Error('agenda_ocorrencias')`, nada aplicado); local `pending` ⇒ `Locais::aprovar_pendente`; título/descrição (`wp_slash`) por `wp_update_post` dentro de `Guarda::publicando_validado`; `EventoDados::gravar` (sem chaves pessoais), capa, galeria, `Upload::publicar`; `Ocorrencias::sincronizar` (preserva dias cancelados; exceção ⇒ `agenda_ocorrencias`); apaga `META_EDICAO`; `_agenda_edicao_decidida` = `token`, `decisao`, `por`, `em`; `atualizar_restrito`; log `edicao_aprovada` (`EventoDados::diferencas`); `agenda_maisblog_conteudo_mudou`; `Emails::aprovado($id, true)`.
  - `Edicoes::rejeitar(int $evento_id, int $ator, string $versao, string $token, string $motivo): true|\WP_Error` — mesma ordem; motivo 1–1000 (`Escreva o motivo da rejeição.`); apaga a proposta; `_agenda_motivo_rejeicao_edicao`, `_agenda_edicao_decidida`; anexos novos da proposta voltam a parent 0; log `edicao_rejeitada` (`motivo`); `Emails::rejeitado($id, $motivo, true)`.
  - `Edicoes::descartar(int $evento_id, int $ator, string $porque): void` (log `edicao_descartada`; `atualizar_restrito`).

- [ ] **Step 1: Testes que falham:**
  - `test_propor_nao_mexe_na_versao_no_ar` (`Consulta` com o título novo vazio; `Publico::render_evento` sem o título novo).
  - `test_aprovar_aplica_campos_capa_e_datas`; `test_aprovar_edicao_aprova_o_local_novo`; `test_aprovar_mantem_dias_cancelados`; `test_cancelar_data_com_edicao_pendente_e_imediato`.
  - `test_edicao_do_organizador_preserva_enviado_por` (evento do curador com `enviado_por_nome`; propor + aprovar ⇒ mantém).
  - `test_barra_invertida_no_titulo_sobrevive` (`Show \o/` propor + aprovar).
  - `test_regra_que_explode_nao_aplica_nada` (seam: `Recorrencia` inválida na proposta ⇒ `agenda_ocorrencias`, título e metas do evento no ar intactos).
  - `test_rejeitar_exige_motivo_descarta_e_avisa`.
  - `test_segunda_decisao_ve_quem_decidiu` (mesmo token) e `test_token_de_edicao_anterior_ve_o_evento_mudou`.
  - `test_versao_velha_recusada_apos_nova_proposta` (Review Focus 1).
  - `test_restrito_para_nao_dono_responde_nao_encontrado` (mesma resposta de ID inexistente, antes de dizer quem decidiu) e `test_pedido_de_patrocinio_na_edicao_restringe`.
  - `test_trava_ocupada` (nada muda); `test_log_sem_dados_pessoais`.
- [ ] **Step 2: Rodar** `$T --filter 'TestEdicoes|TestLocais'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): edição pendente de evento publicado`

---

### Task 12: Envio de eventos — regras de domínio (`Envio`)

**Files:**
- Create: `includes/Comunidade/Envio.php`, `tests/TestEnvio.php`
- Modify: `includes/Tipos.php` (meta `_agenda_enviado_em` string datetime)

**Interfaces:**
- Consumes: `EventoDados::*`, `Edicoes::propor`, `Upload::pertence/vincular`, `Cep::consultar`, `Organizador::bloqueado`, `Limite::disponivel/consumir`, `Trava::executar`, `Patrocinio::atualizar_restrito`, `Emails::evento_recebido/novo_evento_curadores/edicao_curadores`, `Recorrencia::gerar`, `Ocorrencias::sincronizar`.
- Produces:
  - `Envio::pode_editar(int $user_id, int $evento_id): bool` — `agenda_evento`, `post_author === $user_id`, status `pending|publish|agenda_rejeitado|draft`, não bloqueado.
  - `Envio::enviar(int $user_id, array $dados, int $evento_id = 0): array|\WP_Error` ⇒ `['evento_id' => int, 'resultado' => 'novo'|'atualizado'|'reenviado'|'edicao_pendente']`. `$dados` (sem barras): `titulo`, `descricao`, `categoria` (obrigatória), `cidade`, `local_id` **ou** `novo_local` (`nome`, `cep`, `rua`, `numero`, `complemento`, `bairro`, `cidade`), `gratuito`, `preco`, `link_ingresso`, `classificacao`, `instagram` (URL ou `@perfil` ⇒ `https://www.instagram.com/perfil/`), `site`, `regra`, `pediu_patrocinio`, `capa_id`, `galeria_ids` (≤ 4).
    - Ordem: bloqueado ⇒ `Seu cadastro está bloqueado. Fale com a equipe do +blog.`; cota **só verificada** (`Limite::disponivel`); título 1–120; descrição ≤ 5000 em texto puro; links só http(s); anexos: `Upload::pertence` **ou** são a capa/galeria atuais do próprio evento; local existente publicado e não mesclado; local novo: nome ≥ 3 e uma das 4 cidades (CEP preenche rua/bairro vazios; `indisponivel` ⇒ segue com o digitado; `fora_da_regiao` ⇒ erro); `EventoDados::normalizar` sem `CAMPOS_PESSOAIS`; `EventoDados::validar` (origem organizador, `capa_id`, `local_pendente_de`); datas: `Recorrencia::gerar` antes de qualquer escrita (exceção ⇒ `agenda_ocorrencias`); última data já passada ⇒ `As datas do evento já passaram.`
    - novo ⇒ `wp_insert_post` (`wp_slash`) `pending`, autor; `_agenda_origem = organizador`; `_agenda_enviado_em = current_time('mysql')`; `gravar`; capa e galeria (`Upload::vincular`); `_agenda_pediu_patrocinio`; ocorrências; local novo `pending` com autor; log `enviado`; `Emails::evento_recebido` + `novo_evento_curadores`.
    - evento existente: tudo (releitura, checagens, escrita) dentro de `Trava::executar('evento_'.$id)` (ocupada ⇒ `agenda_ocupado`). `pending` ⇒ atualiza no lugar (log `atualizado`, sem e-mail, `_agenda_enviado_em` mantido); `agenda_rejeitado`/`draft` ⇒ volta a `pending`, `_agenda_enviado_em` novo (log `reenviado`, e-mails de evento novo); `publish` ⇒ `Edicoes::propor` (local novo criado `pending` com o autor e passado em `local_novo_id`) + `Emails::edicao_curadores`.
    - Sucesso ⇒ `Limite::consumir` da cota (novo ou edição).

- [ ] **Step 1: Testes que falham** (organizador logado, `capturar_emails()`, `Fabrica::capa`):
  - `test_envio_cria_pendente_com_origem_data_e_ocorrencias`; `test_pendente_nao_e_publico`.
  - `test_local_novo_entra_pendente_junto`; `test_local_novo_fora_das_4_cidades`; `test_cep_completa_endereco_no_servidor`; `test_cep_fora_do_ar_aceita_o_digitado`.
  - `test_regra_com_strings_numericas`; `test_descricao_vira_texto_puro`; `test_link_javascript_recusado`; `test_instagram_arroba`; `test_datas_passadas_recusadas`.
  - `test_capa_obrigatoria`; `test_capa_de_outro_usuario_recusada`, `test_galeria_de_outro_usuario_recusada` (Review Focus 2); `test_galeria_atual_do_evento_vinculado_aceita`; `test_galeria_ate_4`.
  - `test_limite_diario` e `test_envios_invalidos_nao_gastam_cota` (5 inválidos + 1 válido ⇒ aceito); `test_bloqueado_nao_envia`.
  - `test_editar_evento_de_outro_recusado` (Review Focus 2); `test_editar_pendente_no_lugar_muda_a_versao_e_mantem_data_de_envio`; `test_reenviar_rejeitado_volta_para_fila_com_data_nova`; `test_editar_publicado_vira_edicao_pendente`; `test_edicao_do_organizador_preserva_enviado_por`.
  - `test_escrita_do_organizador_respeita_a_trava` (seam ocupada ⇒ `agenda_ocupado`, nada muda — Review Focus 1).
  - `test_emails_recebido_e_curadores`; `test_pediu_patrocinio_avisa_so_o_dono`.
- [ ] **Step 2: Rodar** `$T --filter TestEnvio` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Commit** `feat(agenda): regras de envio e edição pelo organizador`

---

### Task 13: Tela de envio (`EnvioTela`, `EnvioVista`, JS)

**Files:**
- Create: `includes/Comunidade/EnvioTela.php`, `includes/Vista/EnvioVista.php`, `assets/comunidade.js`, `tests/TestEnvioTela.php`
- Modify: `includes/Plugin.php`, `includes/Publico.php` (enfileirar `comunidade.js` só em `enviar`, com o nonce REST em atributo `data-`), `assets/agenda.css`

**Interfaces:**
- Consumes: `Envio::enviar/pode_editar`, `Upload::da_requisicao`, `Organizador::bloqueado`, `Limite::consumir`, `EventoRegraCampos::renderizar` (imprime: capturar com `ob_start()`/`ob_get_clean()`), `Paginas` (ação `agenda_maisblog_post_enviar`, filtro `agenda_maisblog_render_enviar`), `Links`.
- Produces:
  - `EnvioTela::tratar_post(): void`, nesta ordem: (1) `CONTENT_LENGTH > 0 && empty($_POST)` ⇒ aviso `Os arquivos passaram do tamanho permitido. Envie imagens de até 5 MB.`, nada criado (antes do nonce); (2) nonce `agenda_enviar`; (3) honeypot `agenda_url_extra` preenchido ⇒ mesma tela de sucesso, nada criado; (4) `Organizador::bloqueado` ⇒ erro, nenhum upload processado; (5) cada arquivo (`agenda_capa`, `agenda_galeria[]`) consome `Limite::consumir('img:'.$user, 30, DAY_IN_SECONDS)` (estourou ⇒ `Você enviou muitas imagens hoje. Tente amanhã.`) e passa por `Upload::da_requisicao`; (6) `Envio::enviar`; erro ⇒ formulário com valores e IDs já enviados (campos ocultos); sucesso ⇒ PRG para `Links::meus_eventos(['enviado' => resultado])`. GET `?editar=<id>` sem `pode_editar` ⇒ `Evento não encontrado.`
  - `EnvioVista::render(array $valores, array $erros, int $evento_id): string` — `multipart/form-data`; campos de `Envio::enviar`; regra; checkbox "Quero divulgar com patrocínio"; honeypot `agenda__hp` (`tabindex="-1"`, `autocomplete="off"`, `aria-hidden="true"`); editando evento no ar: "A versão atual continua no ar até a edição ser aprovada."
  - `comunidade.js`: alterna campos da regra, busca de local (`/locais`, debounce 300 ms, mínimo 2 letras), CEP (`/cep/<8>`), "Cadastrar novo local". Sem JS o formulário funciona (B9).

- [ ] **Step 1: Testes que falham:** `test_post_maior_que_o_limite_mostra_aviso_antes_do_nonce`; `test_nonce_invalido_nao_cria`; `test_honeypot_responde_sucesso_sem_criar`; `test_bloqueado_nao_processa_upload` (nenhum anexo novo); `test_limite_de_imagens_por_dia`; `test_erro_preserva_valores_e_ids`; `test_sucesso_redireciona_para_meus_eventos`; `test_editar_de_outro_responde_nao_encontrado`; `test_render_escapa_valores` (título `"><script>` não sai cru); `test_render_inclui_editor_da_regra` (HTML contém `agenda[regra][tipo]`).
- [ ] **Step 2: Rodar** `$T --filter TestEnvioTela` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Verificação manual** (itens 3–4).
- [ ] **Step 6: Commit** `feat(agenda): formulário público de envio`

---

### Task 14: Curadoria — aprovar, rejeitar, locais, reativar, fila

**Files:**
- Create: `includes/Curadoria.php`, `tests/TestCuradoria.php`
- Modify: `includes/Ocorrencias.php`, `includes/Tipos.php` (meta `_agenda_decisao` array, `_agenda_dias_cancelados_pela_serie` array), `includes/Log.php` (docblock com as ações novas)

**Interfaces:**
- Consumes: `Trava::executar`, `EventoDados::*`, `Guarda::publicando_validado`, `Patrocinio::*`, `Locais::aprovar_pendente`, `Upload::publicar`, `Edicoes::pendente`, `Emails::aprovado/rejeitado`, `Log::registrar`.
- Produces:
  - `Ocorrencias::cancelar_serie(int $evento_id): void` **une** (sem sobrescrever) os dias (`Y-m-d`) ativos que cancelou a `_agenda_dias_cancelados_pela_serie`; `Ocorrencias::reativar_serie(int $evento_id): int` descancela só esses dias, apaga a meta e `_agenda_cancelado`.
  - Ordem comum das decisões (dentro de `Trava::executar('evento_'.$id)`): item existe e é do tipo certo → `user_can($ator,'agenda_curar')` → `pode_ver` (falha ⇒ `agenda_nao_encontrado`) → status/decisão (`Já aprovado por <nome> em <d/m/Y H:i>.` / `Já rejeitado por…`, de `_agenda_decisao`) → `versao`.
  - `Curadoria::aprovar_evento(int $id, int $ator, string $versao, array $opcoes = []): true|\WP_Error` — local `pending` ⇒ `Locais::aprovar_pendente`; `EventoDados::validar` (origem da meta); publica em `Guarda::publicando_validado`; `_agenda_aprovado_por/_em`, `_agenda_decisao`, `_agenda_validado`; apaga `_agenda_motivo_rejeicao`; `Upload::publicar`; `$opcoes['liberar']` (só dono, restrito) ⇒ limpa `_agenda_pediu_patrocinio`, `atualizar_restrito`, log `patrocinio_dispensado`; log `aprovado`; `agenda_maisblog_conteudo_mudou`; `Emails::aprovado($id, false)`.
  - `Curadoria::rejeitar_evento(int $id, int $ator, string $versao, string $motivo): true|\WP_Error` — motivo 1–1000; `agenda_rejeitado`; `_agenda_motivo_rejeicao`; log `rejeitado`; `Emails::rejeitado`.
  - `Curadoria::aprovar_local(int $local_id, int $ator): true|\WP_Error` (delegando a `Locais::aprovar_pendente`, com checagem de `agenda_curar`); `Curadoria::descartar_local(int $local_id, int $ator): true|\WP_Error` (nenhum evento publicado usa; `draft`; log `local_descartado`).
  - `Curadoria::reativar_evento(int $id, int $ator): true|\WP_Error` (exige `_agenda_cancelado`; log `reativado`; `agenda_maisblog_conteudo_mudou`).
  - `Curadoria::fila(string $aba, int $user_id): array` — `pendentes` (`pending`), `edicoes` (publicados com `META_EDICAO`), `patrocinio` (`_agenda_restrito`; vazio para não dono), `locais` (`pending`, menos os usados só por eventos restritos, para não dono); não dono usa `meta_query_nao_restrito()`; ordenado por `_agenda_enviado_em` (eventos) / `META_EDICAO['enviado_em']` (edições) / `post_date` (locais), mais antigo primeiro; item `['id', 'tipo' => 'evento'|'edicao'|'local', 'titulo', 'cidade', 'enviado_em', 'autor_id', 'restrito']`. `Curadoria::contagem(int $user_id): int`.
  - `Curadoria::historico_organizador(int $user_id): array{publicados:int, rejeitados:int, pendentes:int, bloqueado:bool}`.

- [ ] **Step 1: Testes que falham:**
  - `test_aprovar_publica_registra_e_avisa`; `test_aprovar_aprova_o_local_novo`; `test_aprovar_publica_os_anexos`.
  - `test_segundo_curador_ve_ja_aprovado_por`; `test_versao_desatualizada_recusada` (Review Focus 1).
  - `test_rejeitar_exige_motivo`; `test_rejeitar_avisa_com_motivo`.
  - `test_curador_nao_aprova_restrito` (resposta `agenda_nao_encontrado`, igual a ID inexistente, mesmo para restrito já rejeitado; `pending` mantido) e `test_dono_aprova_restrito_e_pode_liberar`.
  - `test_pago_da_comunidade_aprovado_por_curador` (**B3 — decisão do dono em aberto; não mudar sem ele**).
  - `test_organizador_nao_aprova`.
  - `test_fila_por_aba_e_restritos_so_para_o_dono`; `test_fila_ordena_por_data_de_envio` (reenviado entra no fim).
  - `test_aprovar_local_exige_cidade`; `test_descartar_local_em_uso_recusado`.
  - `test_reativar_desfaz_so_o_cancelamento_da_serie`; `test_cancelar_serie_duas_vezes_e_reativar_devolve_os_dias`; `test_reativar_exige_cancelado`.
- [ ] **Step 2: Rodar** `$T --filter 'TestCuradoria|TestOcorrencias'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): curadoria — aprovação, rejeição, locais e reativação`

---

### Task 15: Fila e tela de revisão no painel (telas)

**Files:**
- Create: `includes/Admin/Fila.php` (menu + roteamento da tela), `includes/Admin/FilaVista.php`, `includes/Admin/RevisaoVista.php`, `tests/TestFilaVista.php`
- Modify: `includes/Plugin.php`

**Interfaces:**
- Consumes: `Curadoria::fila/contagem/historico_organizador`, `Edicoes::pendente/datas_propostas`, `Locais::buscar`, `Patrocinio::pode_ver/e_dono`, `EventoDados::versao/estado`, `Log::da_entidade`, `Links`.
- Produces:
  - Submenu "Fila" em `edit.php?post_type=agenda_evento`, slug `agenda-fila`, capability `agenda_curar`, rótulo com `contagem()`.
  - `Fila::renderizar(): void` — sem `evento`/`local` ⇒ `FilaVista::render(string $aba, int $user_id): string`; `evento=<id>` ⇒ `RevisaoVista::render_evento(int $id, int $user_id): string`; `local=<id>` ⇒ `RevisaoVista::render_local(int $id, int $user_id): string`. Inexistente, outro tipo ou restrito para não dono ⇒ **a mesma** saída `Item não encontrado.`
  - `RevisaoVista::duplicatas(int $local_id): array` — `Locais::buscar` com as 2 palavras mais longas do nome (uma busca por palavra), resultados unidos, sem o próprio local.
  - Revisão de evento: dados, capa e galeria, datas (edição: atual × proposta com `datas_propostas`), local (novo: `duplicatas()` com o formulário existente de `agenda_mesclar_local`), organizador (nome, e-mail, WhatsApp, cidade, "você é", histórico, formulário bloquear/desbloquear), registro. Já decidido ⇒ "Já aprovado por X em Y", sem botões. Pendente ⇒ formulários **Aprovar** e **Rejeitar** (textarea `required`) com `versao` e `token` (edições) ocultos, nonce `agenda_decidir_<id>`, `action` = `agenda_aprovar|agenda_rejeitar|agenda_aprovar_edicao|agenda_rejeitar_edicao`; evento novo: link "Editar antes de aprovar"; dono em restrito: checkbox `liberar`.

- [ ] **Step 1: Testes que falham:** `test_menu_so_para_curador`; `test_restrito_tem_a_mesma_saida_que_inexistente` (Review Focus 5); `test_revisao_ja_decidida_sem_botoes`; `test_duplicatas_por_palavras_longas` ("Teatro Municipal de Americana Centro" acha "Teatro Municipal"); `test_revisao_mostra_historico_do_organizador`; `test_revisao_escapa_conteudo_do_organizador`; `test_revisao_de_edicao_mostra_atual_e_proposta_com_token`; `test_aba_patrocinio_so_para_o_dono`.
- [ ] **Step 2: Rodar** `$T --filter TestFilaVista` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): fila de curadoria — telas`

---

### Task 16: Fila — ações (handlers) e metabox

**Files:**
- Modify: `includes/Admin/Fila.php` (handlers), `includes/Admin/EventoMetaboxVista.php` (botão "Reativar evento" quando cancelado; aviso "Há uma edição pendente — revise pela Fila" com link; aviso de que eventos da comunidade se aprovam pela Fila), `assets/admin.js` (confirmação `Tem certeza que quer reativar o evento "<título>"?`)
- Create: `tests/TestFilaAcoes.php`

**Interfaces:**
- Consumes: `Curadoria::*`, `Edicoes::aprovar/rejeitar`, `Organizador::bloquear`, `Patrocinio::pode_ver`, `Avisos`, `Links`.
- Produces: handlers `admin_post_` registrados **só em `Admin\Fila`**: `agenda_aprovar`, `agenda_rejeitar`, `agenda_aprovar_edicao`, `agenda_rejeitar_edicao`, `agenda_aprovar_local`, `agenda_descartar_local`, `agenda_bloquear_organizador`, `agenda_reativar` — cada um: nonce + `agenda_curar` (os domínios repetem `pode_ver`); resultado em `Avisos`; volta à revisão (ou à fila após decidir; reativar volta ao editor do evento). O metabox só renderiza o botão/formulário de reativar.

- [ ] **Step 1: Testes que falham:** `test_aprovar_sem_nonce_nao_aprova`; `test_aprovar_sem_cap_nao_aprova`; `test_aprovar_com_tudo_aprova_e_avisa`; `test_rejeitar_sem_motivo_vira_aviso`; `test_aprovar_edicao_passa_versao_e_token`; `test_bloquear_organizador_pelo_handler`; `test_reativar_so_um_handler_registrado` (`has_action('admin_post_agenda_reativar')` com um callback); `test_reativar_pelo_metabox_confirma_e_loga` (botão só em cancelado); `test_metabox_avisa_edicao_pendente`.
- [ ] **Step 2: Rodar** `$T --filter TestFilaAcoes` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Verificação manual** (itens 5–6).
- [ ] **Step 6: Commit** `feat(agenda): fila de curadoria — ações`

---

### Task 17: "Meus eventos" — status, pré-visualização, cancelamento e vínculo por e-mail

**Files:**
- Create: `includes/Comunidade/MeusEventos.php`, `includes/Vista/MeusEventosVista.php`, `tests/TestMeusEventos.php`
- Modify: `includes/Plugin.php`

**Interfaces:**
- Consumes: `Envio::pode_editar`, `Edicoes::pendente/descartar`, `Ocorrencias::*`, `Publico::render_evento`, `Organizador::bloqueado`, `Links`, `Log::registrar`.
- Produces:
  - `MeusEventos::itens(int $user_id): array` — eventos do autor (fora da lixeira), mais recente primeiro; item `['id','titulo','status_rotulo','motivo','proxima_data','pode_editar','pode_cancelar']`. Rótulos: `Em análise` (`pending`) · `Rascunho` (`draft`) · `Publicado` · `Publicado — edição em análise` · `Rejeitado` (+ motivo) · `Cancelado` · `Encerrado`.
  - `MeusEventos::cancelar(int $user_id, int $evento_id, int $ocorrencia_id = 0): true|\WP_Error` — autor + `publish`; ocorrência do próprio evento; data ⇒ `Ocorrencias::cancelar` (log `cancelado_data`), e se não sobrou data ativa ⇒ `cancelar_serie` (B10); série ⇒ `cancelar_serie` + `Edicoes::descartar` se houver (log `cancelado_serie`); `agenda_maisblog_conteudo_mudou`. Imediato.
  - `MeusEventos::tratar_post(): void` (ação `agenda_maisblog_post_meus-eventos`): nonce `agenda_org_cancelar_<id>_<ocorrencia>`, PRG.
  - Tela: lista; `?cancelar=<id>[&data=<ocorrencia>]` (GET) mostra **só a confirmação** `Tem certeza que quer cancelar o evento "<título>"?` / `Tem certeza que quer cancelar a data de <dd/mm/aaaa> do evento "<título>"?` com botão que faz o POST; `?ver=<id>` mostra `Publico::render_evento` só para o autor (B7), senão `Evento não encontrado.`; links "Enviar evento" e sair (`wp_logout_url(Links::entrar())`); bloqueado ⇒ aviso e sem links de editar.
  - `MeusEventos::vincular_por_email(int $user_id, string $email): int` em `agenda_maisblog_organizador_entrou` (decisão 14b) — eventos com origem ≠ organizador e `_agenda_enviado_por_contato` igual ao e-mail (sem caixa/espaços) ⇒ `post_author = $user_id`; log `vinculado_ao_organizador`.

- [ ] **Step 1: Testes que falham:** `test_lista_so_os_meus`; `test_rotulos_de_status` (inclui rascunho, edição em análise e motivo); `test_get_de_cancelar_so_confirma`; `test_cancelar_data_e_serie_pelo_post`; `test_cancelar_ultima_data_marca_cancelado`; `test_cancelar_sem_nonce_nao_cancela`; `test_cancelar_evento_de_outro_recusado` e `test_cancelar_ocorrencia_de_outro_evento_recusada` (Review Focus 2); `test_cancelar_serie_descarta_edicao_pendente`; `test_pre_visualizar_o_proprio_pendente` e `test_pre_visualizar_de_outro_nao`; `test_vincula_por_email_ao_entrar` e `test_nao_vincula_contato_diferente_nem_evento_da_comunidade`.
- [ ] **Step 2: Rodar** `$T --filter TestMeusEventos` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): meus eventos e cancelamento pelo organizador`

---

### Task 18: Lembrete diário de pendentes, limpeza de órfãos e lote do cron

**Files:**
- Create: `includes/Lembretes.php`, `tests/TestLembretes.php`
- Modify: `includes/Cron.php`, `tests/TestCron.php` (`test_processa_em_lotes` com lote 5 e 6 eventos)

**Interfaces:**
- Consumes: `Curadoria::fila`, `Emails::curadores/lembrete`, `Upload::limpar_orfaos`.
- Produces:
  - `Lembretes::enviar(\DateTimeImmutable $agora): int` — itens com `enviado_em` (de `Curadoria::fila`) anterior a `$agora - 2 dias`; um e-mail consolidado por destinatário de `Emails::curadores()`, com `Curadoria::fila(..., $user_id)` do próprio destinatário (curadores: não restritos; dono: todos); nenhum item ⇒ nenhum e-mail; uma vez por dia (option `agenda_maisblog_lembrete_dia` = `Y-m-d`).
  - `Cron::lote(): int` = `apply_filters('agenda_maisblog_cron_lote', self::LOTE)` nos três usos de `self::LOTE` (consulta e as duas saídas de laço).
  - `Cron::rodar()` chama, depois de `executar()` e cada um no seu `try/catch` com o mesmo `error_log`, `Lembretes::enviar($agora)` e `Upload::limpar_orfaos($agora)`.

- [ ] **Step 1: Testes que falham:** `test_sem_pendentes_nao_envia`; `test_pendente_ha_mais_de_2_dias_envia_consolidado`; `test_reenviado_recente_nao_entra`; `test_menos_de_2_dias_nao_entra`; `test_uma_vez_por_dia`; `test_restrito_so_no_lembrete_do_dono`; `test_rodar_chama_lembrete_e_limpeza` (falha de um não impede o outro); `TestCron::test_processa_em_lotes` (lote 5, 6 eventos).
- [ ] **Step 2: Rodar** `$T --filter 'TestLembretes|TestCron'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): lembrete diário de pendentes e limpeza de uploads órfãos`

---

### Task 19: Dados pessoais (LGPD) e fechamento

**Files:**
- Create: `includes/Privacidade.php`, `tests/TestPrivacidade.php`
- Modify: `includes/Plugin.php`

**Interfaces:**
- Produces:
  - `Privacidade::registrar_exportador(array $exp): array` (chave `agenda-maisblog`) e `Privacidade::exportar(string $email, int $pagina = 1): array` — user meta `agenda_*` e nome do usuário com esse e-mail; eventos com `_agenda_enviado_por_contato` igual ao e-mail (título + nome/contato, incluindo a cópia em `_agenda_estado_log`).
  - `Privacidade::registrar_apagador(array $ap): array` e `Privacidade::apagar(string $email, int $pagina = 1): array` — apaga `agenda_whatsapp`, `agenda_cidade`, `agenda_voce_e`, `agenda_optin`, `agenda_optin_em` (mantém `agenda_privacidade_em` como prova do aceite: `items_retained` com mensagem); limpa `_agenda_enviado_por_nome/_contato` dos eventos encontrados **e** as mesmas chaves dentro de `_agenda_estado_log`; eventos e conta permanecem.

- [ ] **Step 1: Testes que falham:** `test_exportador_e_apagador_registrados`; `test_exporta_organizador`; `test_exporta_evento_cadastrado_por_terceiro`; `test_apaga_dados_e_mantem_evento` (meta e `_agenda_estado_log` sem o contato); `test_fluxo_completo_nao_deixa_dado_pessoal_no_log` (envia, edita, aprova, rejeita edição, cancela ⇒ nenhuma linha de `agenda_log` com o e-mail, o WhatsApp ou o nome).
- [ ] **Step 2: Rodar** `$T --filter TestPrivacidade` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Suíte completa:** `$T` → todos PASS, sem avisos/deprecations.
- [ ] **Step 6: Atualizar** "Pendências para o Plano 3" no registro de execução (lista abaixo) e fazer a verificação humana.
- [ ] **Step 7: Commit** `feat(agenda): exportação e apagamento de dados pessoais`

---

## Verificação humana (navegador real, wp-env em http://localhost:8888)

Para ver os e-mails localmente, crie um `.wp-env.override.json` **só local** (não versionar) mapeando um mu-plugin que grava os `wp_mail` em `wp-content/debug-emails.log` no ambiente `development`.

1. Entrar: e-mail → código chega → perfil → "meus eventos"; nenhuma URL com o e-mail; cookie `wordpress_logged_in_*` com validade ~90 dias; `/wp-admin/` como organizador redireciona; sem barra de administração.
2. E-mail de um editor em `/agenda/entrar/`: tela igual, e-mail recebido aponta para `wp-login.php`; o `wp-login.php` continua igual.
3. Enviar evento no celular (DevTools 375 px): busca de local, CEP (e com viacep.com.br bloqueado), novo local, recorrência semanal, capa grande e pequena, foto de celular em pé (sai na orientação certa), galeria com 5 arquivos.
4. Editar evento publicado: versão antiga continua em `/agenda/evento/<slug>/`.
5. Fila com dois navegadores e dois curadores: aprovar no primeiro, tentar no segundo ⇒ "Já aprovado por…". "Revisar evento" do e-mail abre a revisão e não aprova. "Editar antes de aprovar" mantém o local novo.
6. Curador sem `agenda_patrocinio`: evento que pediu patrocínio não aparece na fila, na lista, na busca do painel, nem por `post.php?post=<id>&action=edit` (mensagem igual à de ID inexistente).
7. Cancelar data e evento em "meus eventos": a confirmação nomeia o evento/data; a agenda reflete na hora. "Reativar evento" no painel.

## Fora do Plano 2

"Entrar com Google" (só o ponto de extensão existe) · níveis de patrocínio, validade, valor do acordo e destaques no topo · grade de mês/semana · `.ics` · JSON-LD · sitemap próprio · regras do WP Rocket e limpeza de cache (só o gancho `agenda_maisblog_conteudo_mudou` existe) · visual definitivo · telas "Organizadores" e "Registro" no painel · migração do evento do TEC · `uninstall.php` · instalação em produção.

## Pendências para o Plano 3 (anotar no registro de execução)

- WP Rocket: excluir `/agenda/entrar/`, `/agenda/enviar/`, `/agenda/meus-eventos/` do cache; ligar a limpeza da agenda em `agenda_maisblog_conteudo_mudou`.
- Produção: `gd_info()` com WebP; `upload_max_filesize` ≥ 5M e `post_max_size` ≥ 26M; IP real atrás do firewall/CDN da Hostinger (`agenda_maisblog_ip` — senão os limites por IP viram um balde único e o login pode ser travado para todos); REST `agenda-maisblog/v1` não bloqueada; nenhum plugin que reaja mal ao `wp_login` disparado por `Acesso::entrar`; `wp_attachment_pages_enabled`; texto do aviso de privacidade; lista de curadores; conceder `agenda_patrocinio` ao usuário do Danillo; prazo de retenção de dados pessoais.
- Conhecido e aceito: contagens de status em `edit.php` (`wp_count_posts`) incluem eventos restritos; o limite por e-mail permite bloquear o e-mail de outra pessoa por 24 h; itens da agenda na lixeira não são esvaziados pelo cron.
- **B3** (pago da comunidade aprovado por curador) confirmado pelo Danillo antes de instalar.

---

## Revisão pós pre-flight

Todos os achados foram aplicados. Nenhum foi recusado. F-33 seguiu as duas opções de forma combinada (`wp_login` disparado + código preso ao cookie do token). Tasks antigas 2, 11 e 13 foram divididas; a numeração abaixo é a nova.

| Achado | Task(s) nova(s) |
|---|---|
| F-1 nocache testável (`sem_cache` + ação) | 5 |
| F-2 e-mail fora da URL (token + cookie) | 8 |
| F-3 local pendente na edição (`Locais::aprovar_pendente`) | 11, 12, 14 |
| F-4 testes existentes que esperam `draft` | 2 |
| F-5 redirecionamento em `/entrar/` sem laço | 5, 8 |
| F-6 trava no código e nos limites (`Trava` movida) | 7 (11, 12, 14 consomem) |
| F-7 pendente da comunidade nunca vira `draft` | 2 |
| F-8 local pendente no select do metabox | 2 |
| F-9 `post.php` de restrito igual a inexistente | 4 |
| F-10 escritas do organizador na mesma trava | 11, 12 |
| F-11 / F-11b "enviado por" preservado; galeria atual aceita | 1, 11, 12 |
| F-12 meta derivada `_agenda_restrito` | 4 (11, 14 chamam) |
| F-13 apagador limpa `_agenda_estado_log` | 19 |
| F-14 `cancelar_serie` idempotente (união) | 14 |
| F-15 `_agenda_enviado_em` | 12, 14, 18 |
| F-16 um só handler de reativar | 16 |
| F-17 `Guarda::e_formulario_do_evento` público | 2 |
| F-18 nonces do código e do perfil testados | 8 |
| F-19 dono só por cap do usuário | 4, 6 |
| F-20 cron bloqueado, filtro padrão falso | 3 |
| F-21 capa do POST na pré-validação e restauração | 2 |
| F-22 EXIF, includes, 24 MP, gate de upload, título neutro | 9, 13 |
| F-23 ordem das checagens (não vazar restrito) | 11, 14 |
| F-24 `e_pagina_agenda(?WP_Query)` | 5 |
| F-25 `wp_slash` | Global Constraints, 11, 12 |
| F-26 datas geradas antes de escrever | 11, 12 |
| F-27 `Emails::curadores()` | 6, 18 |
| F-28 divisão das tasks | 2→2+3, 11→12+13, 13→15+16 |
| F-29 cota consumida só em sucesso (`Limite::disponivel`) | 7, 12 |
| F-30 duplicatas pelas 2 palavras mais longas | 15 |
| F-31 origem do `SaiuException` | 1 |
| F-32 `token` da edição decidida | 11, 15, 16 |
| F-33 `wp_login` + login CSRF | 7, 8 (B12) |
| F-34 tamanho antes do nonce | 13 |
| F-35 rótulo de rascunho | 17 |
| F-36 última data cancelada ⇒ evento cancelado | 17 (B10) |
| F-37 `ob_start` no editor da regra | 13 |
| F-38 datas já passadas recusadas | 12 |
| F-39 gancho `agenda_maisblog_conteudo_mudou` + notas do Plano 3 | Global Constraints, 3, 11, 14, 17, Pendências |
| F-40 cobertura do handoff | sem mudança |
