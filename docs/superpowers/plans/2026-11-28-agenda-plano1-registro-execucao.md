# Plano 1 — Registro de execução e passagem para os Planos 2 e 3

Branch: `feature/agenda-maisblog` (não mesclada na `main`). Plugin: `wordpress/agenda-maisblog/`.
Estado ao fim do Plano 1: 207 testes / 821 asserções passando no wp-env; revisões por tarefa e revisão final (Opus) concluídas; correções da revisão final re-revisadas e aprovadas (head `06412d6`).
Nada foi instalado no site de produção.

## Pendências obrigatórias para o Plano 2 (vindas da revisão final)
- **I8a** Guarda de publicação: decidir em `wp_insert_post_data` (forçar `draft` antes da gravação) em vez de reverter depois de `transition_post_status` (WP Rocket, IndexNow etc. já viram `publish`).
- **I8b** Curadores têm `delete_published_agenda_itens`/`delete_others_agenda_itens`: podem excluir definitivamente qualquer evento, inclusive os do dono. Spec §7: exclusão sempre lógica. Bloquear `pre_delete_post` (exceto `manage_options`) e registrar a lixeira no log.
- Aprovação da fila pelo curador (admin-post/ajax) precisa de um bypass delimitado da guarda de publicação (ex.: `EventoMetabox::publicando_validado(callable)`) ou passar por `salvar()`.
- `Recorrencia` rejeita strings numéricas ("4", "-1"): o formulário deve reutilizar `EventoRegraCampos::normalizar` (cast para int).
- `Locais::buscar` vira endpoint público: limitar tamanho/quantidade de palavras e aplicar limite de requisições.
- LGPD: `enviado_por_contato` não deve ir para `agenda_log` indefinidamente; definir retenção e usar exportador/apagador de dados pessoais.
- Eventos patrocinados/que pediram patrocínio: invisíveis para os demais curadores (decisão do dono); edição deles só pelo dono.
- Limpar `_agenda_validado` ao remover a capa pelo editor de imagem destacada.
- Filtrar `redirect_post_location` para não mostrar "Post publicado" depois de publicação revertida.

## Pendências para o Plano 3 (antes de instalar)
- Toda versão que muda schema, papéis, termos ou rotas deve **aumentar `AGENDA_MAISBLOG_VERSAO`** (o caminho de atualização depende disso).
- Verificar no site real: versão do WordPress (`xmlrpc_allow_post_type_writes` só existe desde 7.1.1), colação de `post_title/post_content` (busca sem acento), conflito com uma página `/agenda/` existente, Elementor Theme Builder (prioridade de `template_include`), WP Rocket (cache de URLs filtradas e de preview), AIOSEO (sitemap/canonical).
- Sitemap próprio baseado em `Consulta`; JSON-LD de evento (status cancelado a partir das ocorrências, não só do meta); `uninstall.php`; README de desenvolvimento do plugin; N+1 dos cartões (priming de caches); `intervalo` com campos de/até; paginação da página do local; limite de datas na página do evento.
- A instalação em produção e a desativação do The Events Calendar só com autorização do dono.

## Perguntas de produto ao dono (Danillo)
1. Editar um evento no ar e errar um campo obrigatório tira o evento do ar até corrigir. Prefere isso, ou a versão antiga continua no ar?
2. Botão "reativar evento" depois de cancelado?
3. Quem recebe `agenda_patrocinio`? (Qualquer administrador do WordPress consegue se dar essa permissão.)
4. Por quanto tempo guardar nome/contato de quem enviou (LGPD)?
5. Já existe uma página/post com endereço `/agenda/` no site?

## Registro bruto da execução (ledger)
# SDD ledger — plan: docs/superpowers/plans/2026-11-28-agenda-plano1-base-agenda-publica.md

Branch: feature/agenda-maisblog (in place, no worktree — user did not ask for one). Spec: docs/superpowers/specs/2026-11-28-agenda-comunidade-design.md
Models: implementers sonnet; reviewers sonnet; final review opus.

## Pre-flight table
| Pair / task | Produces vs consumes | Finding |
|---|---|---|
| T1 -> T2 | T1 installer creates 4 cities + 9 categories via Tipos taxonomies | T2 forbids new agenda_cidade terms via pre_insert_term -> would block the installer. Ruling: block applies only when option `agenda_maisblog_versao` is set (i.e. after install) or when not inside Instalador::ativar(); installer uses a static flag to bypass. Cost if wrong: T1 test fails, fix in T2 |
| T1 -> T2 | caps primitivas agenda_itens | T2 says grant in Instalador; T1 test only checks agenda_curar. Ruling: T2 implementer extends Instalador::ativar() and re-runs TestInstalador. |
| T2 -> T3/T4 | `_agenda_regra` meta format | Format defined in T3; T2 only stores array. Consistent. |
| T3 -> T4 | Recorrencia::gerar output | T4 consumes list of {inicio,fim}. Consistent. |
| T4 -> T5 | Ocorrencias table + _agenda_cancelado | T5 excludes cancelled. Consistent. |
| T5 -> T8 | Consulta::ocorrencias / evento_visivel | Consistent signatures. |
| T4,T5,T6 -> Tests | tests/Fabrica.php created in T5 but T4/T6 tests may want it | Ruling: T4 creates minimal tests/Fabrica.php; T5 extends it. |
| T6 -> T2 | EventoMetabox::salvar requires _thumbnail_id | Tests must set a fake attachment thumbnail. |
| T7 -> T8 | mesclado_em 301 | T8 implements redirect reading T2 meta. Consistent. |
| T9 -> T4 | Cron uses Ocorrencias::ultima_data | Defined in T4. Consistent. |
| T1..T9 each | own text agrees with itself | T1 step 5 notes Tipos minimal; T4 interface fixed (preserve by Y-m-d). Others self-consistent. |
Other: wp-env needs Docker (running, 29.9.2). Nothing goes to production.

Task 1: complete (commits 3514663..d5981ec, review clean)
  Parked minors for later: (a) no schema upgrade on version change (do in Plan 3 / final), (b) install ignores existing roles' caps, (c) taxonomy rewrite slugs agenda/cidade, agenda/categoria chosen by implementer — T2 confirm.

Task 2: review 1 -> Needs fixes (2 Important: weak city-block test; untested installer bypass/caps). Fix round 1/5 dispatched (resumed implementer, commit b65ff2b was FIX_BASE).
Task 2: minor (deferred): curators can delete/rename fixed cities (caps_termos delete_terms on agenda_cidade)
Task 2: minor (deferred): galeria intval -> absint+array_filter (0/negatives pass)
Task 2: minor (deferred): text sanitizers (string)$v warn on array input (PHP 8)
Task 2: minor (deferred): no upgrade path for caps/tables on already-activated installs (version option never compared)
Task 2: minor (deferred): taxonomy rewrites lack with_front=false
Task 2: minor (deferred): Tipos::$instalando resets to false instead of restoring previous value
Task 2: fix round 1/5 (2 addressed, 0 open; commits b65ff2b..81af822)
Task 2: complete (commits d5981ec..81af822, review clean after 1 fix round)

## Instruções do Danillo (28/11 noite)
- Dormindo: seguir executando sem parar; revisões (task reviewers, re-reviews, final) com model opus daqui pra frente. Implementadores seguem sonnet.
- NADA vai para o site (maisblog.com.br) esta noite. Amanhã, se estiver tudo certo, ele autoriza a instalação via Novamira (Plano 3, tarefa de produção).
- UX/UI: o visual da agenda deve ser pensado de verdade (referência: The Events Calendar, mas "ainda mais pensado"). Escrever direção de UX/UI antes do Plano 3 (spec complementar), usando skills ux-designer / frontend-design.

Task 3: complete (commits 81af822..388b589, review clean, opus)
Task 3: Ruling (implementer, accepted): 12-month rule = series window `ate <= de + 12 months` for semanal/mensal + occurrence check for all types; needed to satisfy both brief examples.
Task 3: minor (deferred): +12 months on 2028-02-29 lands 2029-03-01 (1 extra day)
Task 3: minor (deferred, IMPORTANT FOR PLAN 2 FORM): Recorrencia rejects numeric strings ("4", "-1") for dias/ordem/dia_semana — the form handler MUST cast to int before calling validar/gerar
Task 3: minor (deferred): duplicate avulsas same inicio silently merge; some tests assert only exception type; window check ignores $tz

Task 4: review 1 (opus) -> Needs fixes: Important = sincronizar() swallows DELETE/INSERT failures (data loss window). Fix round 1/5 dispatched (FIX_BASE 4fe569b).
Task 4: minor (deferred): Fabrica cancelado=>true sets meta but rows stay uncancelled when regra given (T5: call cancelar_serie or have Consulta read both); wp_insert_post result unchecked in Fabrica; do_evento returns string fields (cast in T5 callers); cancelar() doesn't set _agenda_cancelado when last active row cancelled (Consulta must not rely on meta alone — T5 must check both rows and meta).
Task 4: fix round 1/5 (1 addressed, 0 open; commits 4fe569b..07b8771)
Task 4: complete (commits 388b589..07b8771, review clean after 1 fix round, opus)
Carry to T6: Ocorrencias::sincronizar now throws InvalidArgumentException/RuntimeException — EventoMetabox::salvar MUST catch them and return WP_Error (an uncaught exception during save_post would be a fatal).

Task 5: complete (commits 07b8771..8ed31ed, review clean, opus)
Task 5: minor (deferred; triage in FINAL review): password-protected publish events appear in lists/search (add post_password='' or accept); array $_GET inputs warn (sanitize in T8 layer); agora not normalized with setTimezone(wp_timezone()); boundary inclusive untested; 366-day cap = 367 days; N+1 queries per item (prime caches); multi-city shows arbitrary city; production collation of post_title/content must be verified before relying on accent-insensitive search.

Task 6: review 1 (opus) -> Needs fixes: Critical = paid-rule/validation bypass via draft save + Quick Edit/cron publish; Important = free keeps price (missing gratuito must be paid), test isolation (cities wiped by _delete_all_data after each class → shared base test case), hook tests don't isolate agenda_curar, no cross-event cancel test. Fix round 1/5 dispatched (FIX_BASE cffc612).
Task 6: minor (deferred): failed publish still shows "Post published" msg (redirect_post_location); publish hooks fire before revert-to-draft (later tasks hooking publish must know); editing a LIVE event with an error unpublishes it (plan ruling 5) — ASK DANILLO; enviado_por_contato (LGPD) stored in agenda_log indefinitely; plain-text only enforced via salvar(); new DateTimeImmutable in Vista could fatal on bad DB value; one-off date rows 10 vs engine max 20.
Task 6: fix round 1/5 (5 addressed, 1 open residual — XML-RPC bypass of paid rule; commits cffc612..dbfc2b1). Fix round 2/5 dispatched (FIX_BASE dbfc2b1).
Task 6: minor/observations (deferred): featured-image Remove / crafted inline-save don't clear _agenda_validado on publish->publish edits; non-auto-draft event without _agenda_gratuito meta renders Pago preselected; refused draft save drops other typed fields; guard reverts AFTER transition listeners may fire (consider wp_insert_post_data); editing a sponsored LIVE event unpublishes it; `private` status not covered; seeding in AgendaTestCase runs flush_rewrite_rules each test (slow).
NOTE FOR PLAN 2: curator approval handlers in admin-post/admin-ajax that call wp_update_post(publish) are is_admin() and will be blocked by the guard unless _agenda_validado is set — need a scoped bypass (e.g. EventoMetabox::publicando_validado(callable)) or run through salvar().
Task 6: fix round 2/5 (1 addressed, 0 open; commits dbfc2b1..6ceac84)
Task 6: complete (commits 8ed31ed..6ceac84, review clean after 2 fix rounds, opus)
Task 6: observations (deferred): wp.deletePost via XML-RPC not blocked (consider xmlrpc_call check); mt.publishPost publishes briefly before guard reverts; XMLRPC_REQUEST constant branch tested only via filter. Test-suite worry about unregistered meta was verified NOT a problem (WP restores hooks).

Task 7: review 1 (opus) -> Needs fixes: Important = local saves not logged; city rule (exactly 1 of 4) bypassable via Quick/Bulk Edit & core tags box. Fix round 1/5 dispatched (FIX_BASE f8ab6a6).
Task 7: minor (deferred): mesclar accepts draft/pending destination (UI only lists publish); wp_update_post result unchecked in mesclar; merge not atomic (race A→B & B→A); buscar N+1 terms (≤50 rows), no per-word length cap; merge select loads all published locals (numberposts -1); JS strings not translatable; unsaved metabox edits lost on merge click; notice/transient helper duplicated between LocalMetabox & EventoMetabox (diverging formats) → shared Avisos helper; whitespace-only CEP triggers notice; accent-insensitive search depends on DB collation (verify in prod).
Task 7: fix round 1/5 (2 addressed, 0 open; commits f8ab6a6..2dba5a9)
Task 7: complete (commits 6ceac84..2dba5a9, review clean after 1 fix round, opus)
Task 7: minor (deferred): rejected local save writes fields before city validation (edits not logged); first save logs every field ''→value; title change via Quick Edit logged late; crafted tax_input on published local can change city (needs agenda_curar).

Task 8: review 1 (opus) -> Needs fixes: Important = unescaped <title> override; filter values not URL-encoded (pagination/tabs/301); /agenda/ route looks like blog home (is_home); password-protected events reachable via core (?post_type=, feed, search, core sitemap, oEmbed). Fix round 1/5 dispatched (FIX_BASE efc8824) incl. clamp pagina + double unslash.
Task 8: minor (deferred): periodo=intervalo has no de/ate inputs; event page lists ALL future dates (cap ~10); local page no pagination (50 cap); multi-day events grouped under start day; redirect test test_cidade_query_invalida_nao_redireciona sets no $_GET (vacuous); no <time datetime>; gallery alt may be empty; empty indexable taxonomy archives /agenda/cidade/x (consider publicly_queryable=false); /?agenda_pagina=lista spoofable (duplicate content); `wp rewrite flush` needed on dev site; real-HTTP behaviour of posts_pre_query/redirect_canonical unverified (do on Novamira/prod staging step).
Task 8: fix round 1/5 (4 addressed, 0 open; commits efc8824..5901a9b)
Task 8: complete (commits 2dba5a9..5901a9b, review clean after 1 fix round, opus)
Task 8: minor (deferred, FINAL review triage): core sitemap taxonomy provider still lists /agenda/cidade/x & /agenda/categoria/x which now 404 (add wp_sitemaps_taxonomies filter or publicly_queryable=false); `?agenda_pagina=lista` on any URL serves agenda with 200 (soft-404/duplicate content; also check $wp->matched_rule); two guard tests may pass vacuously (/agenda/evento/, /agenda/cidade/americana/ already 404); guard calls tested directly, hook registration not tested.

Task 9: complete (commits 5901a9b..d54e1cc, review clean, opus)
Task 9: minor (deferred, FINAL triage): logs written even if update_post_meta fails (up to 20 dup log rows/run) → log only on truthy write & break when whole batch fails; rodar() error_log lacks class/file/line; TestCron leaks set_current_screen('dashboard') (reset in tear_down); batch test 80s (make LOTE overridable); agenda_maisblog_cron_executando is mostly a test seam; temp-file cleanup in exception test.
ALL 9 TASKS COMPLETE — proceed to final whole-branch review (opus).

FINAL REVIEW (opus, head d54e1cc): no Critical. Important: I1 fresh activation never registers /agenda/ routes (Instalador::ativar_com_tipos must call Publico::registrar_rotas) ; I2 XML-RPC block ineffective (2nd arg is WP_Post_Type object in WP 7.1; other methods uncovered; test vacuous); I3 TestCron leaks set_current_screen + TestPublico $_GET → AgendaTestCase::tear_down; I4 deactivation leaves rewrite rules; I5 no upgrade path (version compare on init); I6 taxonomies public (sitemap lists 404 URLs; curators can delete fixed cities); I7 ?agenda_pagina=lista on any URL; I8 (PLAN 2): guard timing (wp_insert_post_data) + curators can permanently delete events (spec: logical delete only).
Fix wave (ONE fixer): I1-I7 + T9 minor (log only after truthy write). I8 deferred to Plan 2 (must).
Owner decisions (ask Danillo): live-event edit error unpublishes it; curators editing sponsored events; "reativar evento cancelado" button; who gets agenda_patrocinio (any administrator can self-grant); existing /agenda/ page on live site?; log retention for enviado_por_* (LGPD).
