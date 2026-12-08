# Final fix report - agenda-maisblog Plan 1

Test command: `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit`
Final full suite: OK (207 tests, 821 assertions). Before: 181.

## I1 - activation registers routes
`Instalador::ativar_com_tipos()` now calls `Publico::registrar_rotas()` before `ativar()` (which flushes).
Test `test_ativar_com_tipos_grava_as_rotas_da_agenda` (clears `$wp_rewrite->extra_rules_top` + `rewrite_rules` option, activates, asserts both keys).
RED: "Failed asserting that an array has the key '^agenda/?$'". GREEN after fix.

## I2 - XML-RPC
Claim confirmed: the old test passed a string; with a `WP_Post_Type` the new assertion failed (RED, returned the post-type object-based `true`).
Changes: `Tipos::bloquear_xmlrpc` accepts object or string (`Tipos::e_tipo_da_agenda`). `EventoMetabox::contexto_xmlrpc()` (filter `agenda_maisblog_contexto_xmlrpc`),
`wp_insert_post_empty_content` -> true, `pre_delete_post` and `pre_trash_post` -> false for agenda types in XML-RPC context.
Tests rewritten/added: object-based filter test, contexto_xmlrpc, insert/update refusal (returns 0, title unchanged, other types unaffected),
delete/force-delete/trash refusal, normal behavior outside XML-RPC. RED: 3 failures + 1 error before the fix; GREEN after.

## I3 - test pollution (CLAIM WRONG)
Added `AgendaTestCase::tear_down()` (screen 'front', `$_GET/$_POST/$_REQUEST = []`, then parent) as asked, and `tests/TestIsolamento.php` (2 ordered tests).
But the isolation test PASSES even without the new tear_down: WP core's `WP_UnitTestCase::tear_down()` already unsets `current_screen`/`taxnow`/`typenow`
and calls `clean_up_global_scope()` (resets `$_GET/$_POST/$_REQUEST`). So no leak from TestCron (set_current_screen) or TestPublico ($_GET) existed in this WP test lib;
the fix is defensive only and TestIsolamento is a regression guard, not a RED test.
Guard tests checked: `test_publicar_via_transicao_sem_validacao_volta_para_rascunho` sets `set_current_screen('edit-agenda_evento')` explicitly; local guard tests use the
`agenda_maisblog_contexto_externo` filter explicitly. No test adjusted.

## I4 - deactivation
New `Instalador::desativar()` = `Cron::desagendar()` + `delete_option('rewrite_rules')` (chosen over flush because init already registered our rules in the same request, so a flush would re-store them; WP regenerates on next load without them).
Hook in `agenda-maisblog.php` now points to it. Test `test_desativar_remove_regras_e_cron`. RED: method did not exist (Error); GREEN.

## I5 - upgrade path
`Instalador::verificar_versao()` on `init` priority 30 (in `Plugin::iniciar`): only `is_admin()`/`wp_doing_cron()`/WP-CLI, once per request (`public static bool $ja_verificou`),
runs `ativar_com_tipos()` when stored version differs and fires `do_action('agenda_maisblog_atualizado')` (used as counter in tests).
Tests: admin updates (option, tables, caps, terms), equal version not re-run, front-end not run, once per request, hooked at 30. RED: undeclared property / has_action false; GREEN.

## I6 - taxonomies
Both taxonomies: `public=>false, publicly_queryable=>false, show_ui=>true, show_in_nav_menus=>false, show_in_rest=>false, rewrite=>false, query_var=>false`.
`agenda_cidade` capabilities: `edit_terms` and `delete_terms` = `do_not_allow` (manage/assign stay `agenda_curar`). Categories unchanged for curators.
No `get_term_link` usage anywhere (grep); `is_tax` guard in `Publico::bloquear_listagem_nativa` still valid; `/agenda/cidade/sumare/` now 404s from the missing rewrite (test).
Tests: flags, curator/admin cannot edit/delete city but can `assign_term`, categories manageable, core sitemap taxonomies provider excludes both, taxonomy URL 404.
RED: 4 failures; GREEN.

## I7 - agenda_pagina hijack
`Publico::sanear_requisicao` on `request`: drops `agenda_pagina`/`agenda_cidade` unless `$wp->matched_rule` is `Publico::REGRA_LISTA` or `Publico::regra_cidade()`
(same constants/method used by `registrar_rotas`); the city is recomputed from `$wp->request` (the core gives the query string precedence over the rule, so `/agenda/americana/?agenda_cidade=sumare` would otherwise switch city).
Tests: home, real post, nonexistent URL (stays 404), both agenda routes still set vars, query string cannot change the city. Note: `go_to` only fills `$_GET` for full URLs, so tests use `home_url()`.

## Cron (small)
Log/count `encerrado`/`reaberto` only when `update_post_meta`/`delete_post_meta` returned truthy; a batch with zero writes breaks the loop; `error_log` now has class, message, file:line.
Tests: forced `update_post_metadata` failure -> returns 0, no log rows, terminates; error log contains `RuntimeException` and `TestCron.php`. RED confirmed by stashing Cron.php (2 failures).

## Concerns
- I3 claim incorrect (above).
- `delete_option('rewrite_rules')` on deactivation means one regeneration on the next request (cheap).
- Existing sites that already have stored city/category taxonomy rules: version bump is not done (still 0.1.0), so `verificar_versao` will not fire for already-installed 0.1.0; nothing is installed on production, so fine.
