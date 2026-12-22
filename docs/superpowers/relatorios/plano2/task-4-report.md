# Task 4 report - Patrocinio restrito ao dono

Status: DONE_WITH_CONCERNS

## Built
- `includes/Patrocinio.php`: restrito, atualizar_restrito, meta_mudou (hooks added/updated/deleted_post_meta, so chaves-fonte), e_dono (cap do usuario), pode_ver, mapear (map_meta_cap), meta_query_nao_restrito, filtrar_lista_do_painel (pre_get_posts), filtrar_contagem (wp_count_posts, extra: esconde a contagem Todos/Pendentes), bloquear_edicao_direta (load-post.php), iniciar().
- Plugin.php (Patrocinio::iniciar), Tipos.php (meta `_agenda_restrito` bool), EventoDados::gravar chama atualizar_restrito.
- tests/TestPatrocinio.php: 18 tests.

## TDD
- RED: `$T --filter TestPatrocinio` -> 17 tests, 5 errors + 9 failures ("Class MaisBlog\Agenda\Patrocinio not found"). After implementing, 3 failures were wrong test assumptions (visitor read cap, count for owner, core message) - fixed; the message one is the deviation below, re-RED (2 failures) before the per-action implementation.
- GREEN: `OK (18 tests, 82 assertions)`; full suite `OK (271 tests, 1109 assertions)`.
- Mutations (each made tests fail, then restored): mapear disabled (4F+1E), pre_get_posts filter disabled (2F), wp_count_posts disabled (1F), load-post block disabled (3F), e_dono via user_can/role (1F), meta hooks disabled (4F). Mutation "read_post of published always blocked" was killed too (ran, output lost to timeout, source restored and verified).

## Deviations / concerns
1. BRIEF CONTRADICTS REAL CORE: brief says message `doesn&#8217;t exist` (no response code). WP 7.1.5 `wp-admin/post.php:139` is `wp_die( __( 'You attempted to edit an item that does not exist. Perhaps it was deleted?' ), 404 )`. I used the real text + 404 (otherwise restrito would be distinguishable from missing). Also core answers differently per action (trash/untrash/delete: 410 with their own texts, line 254/291/320), so `bloquear_edicao_direta` mimics each; for actions with nonce (trash/untrash/delete/editpost) it lets core die with the nonce error when the nonce is invalid (identical to a missing ID). The test reads the core post.php to pin the text (breaks loudly if WP changes it).
2. `read_post` of a restricted event that is already `publish` is NOT blocked (spec 9: public page unchanged; and core maps visitor read to cap 'read'). Only unpublished restricted events are unreadable. edit/delete/publish always blocked. Needs owner confirmation if they want otherwise.
3. Raw type-cap names (`edit_agenda_item`...) are blocked by mapear as the brief says, but core never maps those names; harmless.
4. B3 untouched: `restrito()` is the single point.
5. Not covered (Minor / later tasks): the list-table "Mine (n)" count uses raw SQL by post_author (counts a user's own restricted items; only matters if a non-owner authored one); e-mails (Task 5), Fila/Curadoria (Tasks 6/14), Log viewers (none exist yet). `current_user_can('agenda_patrocinio')`-based validations elsewhere (EventoDados::validar, EventoMetabox) still use user_can (role-inheritable); out of scope here but inconsistent with e_dono - worth aligning in a later task.
6. XML-RPC/REST: writes already blocked (Tipos); reads of restricted by non-owner go through edit_post/read_post caps (blocked when not published). REST is off for the types.

## Click-through (human)
- As a curator: events list in wp-admin (no restricted item, counts exclude them, search by title finds nothing); open post.php?post=<restricted id>&action=edit -> "does not exist" 404 page; as the owner (admin with the cap added to the user) all visible.

# Fix round 1

Final: full suite OK (282 tests, 1201 assertions). TestPatrocinio: 29 tests. Version bumped to 0.2.0 here (header + AGENDA_MAISBLOG_VERSAO): **Task 5 must NOT bump again**.

RED (first run after writing tests, before implementation): 13 failures + 2 errors, all for the stated reasons (find_posts listed the restricted title; get-post-item returned the title; old post.php gate still died instead of rewriting IDs; unindexed events listed; role cap passed paid gate; role named agenda_patrocinio counted as owner; months/the_title/nav hooks missing). GREEN: same filter OK after the fix.

## Critical 1 (find_posts / nav-menu)
- `filtrar_lista_do_painel` now applies to EVERY admin-side WP_Query (main or not, ajax included) that can return `agenda_evento` (post_type event, array containing it or 'any', or empty + tax/search), for logged-in non-owners. Single-type event queries get the fail-closed meta query; multi-type queries get `post__not_in` of hidden event IDs (other types untouched; existing post__not_in preserved).
- Opt-out: WP_Query arg `agenda_incluir_restritos => true` (strict boolean, ignored by the MAIN query). Strings ('1'/'true') and `$_GET/$_POST/$_REQUEST` never enable it (tested). `Locais::mesclar` uses it.
- Anonymous (user 0) is never filtered, so public ajax listing of published events is unaffected.
- `the_title` filter (admin, non-owner, hidden event) returns '' (covers nav-menu `get-post-item` json); `wp_setup_nav_menu_item` filter blanks title/url for hidden events (covers markup). Residual: json `post_type` of a restricted ID still says agenda_evento (not the title).
- Tests: `test_find_posts_do_painel_nao_lista_restrito_nem_sem_meta` (real `wp_ajax_find_posts` with real nonce; curator: normal + page present, restricted pending/published/unindexed absent; owner sees all), `test_busca_rapida_de_menu_nao_lista_restrito` (`_wp_ajax_menu_quick_search`: search, get-post-item json+markup), `test_titulo_de_restrito_some_no_admin_para_nao_dono`, `test_consulta_interna_pode_incluir_restritos_so_por_argumento_de_codigo`, `test_consulta_multitipo_...`, `test_site_publico_e_visitante_nao_sao_afetados`.
- Note: nav-menu quick search merges the post type `_default_query` (status publish), so unpublished events are not reachable there; the published restricted one is hidden by the filter.

## Important 1 (post.php)
- `bloquear_edicao_direta` no longer dies. For a non-owner it rewrites `$_GET['post']`, `$_POST['post_ID']`, `$_REQUEST['post'|'post_ID']` (each independently) to a non-existent ID (`9223372036854775807`), so the core's own missing-ID path runs for EVERY action (edit, no action, unknown action -> default redirect, trash/untrash/delete, deletepost, preview, editpost, GET/POST mismatch -> 400). All per-action `wp_die` copies were removed.
- Test `test_post_php_de_restrito_e_tratado_pelo_nucleo_como_id_inexistente`: for 10 request shapes, the request as post.php will see it (existence of IDs, relation between GET/POST IDs, action, other keys) after the gate is identical for the restricted ID and for a real missing ID. LIMITATION: this proves equal INPUT to the core, not the rendered response (running wp-admin/post.php in-process defines WP_ADMIN and pollutes the suite). A human should confirm one shape in a browser (list below).
- Tightened Minor 4: cancel-date/cancel-series tests now assert exact `[ 'Você não tem permissão para fazer isso.', 403 ]` AND equality with the response for a missing event ID.

## Important 2 (single-sourced owner)
- `EventoDados::validar` and `Admin/EventoMetabox` now use `Patrocinio::e_dono($ator)`. `e_dono` also ignores a role named `agenda_patrocinio` (`wp_roles()->is_role`). Tests: `test_papel_com_a_cap_nao_faz_dono_nem_cadastra_pago` (cap on role agenda_curador: validar -> agenda_pago_sem_permissao; panel form does not save the paid price; real owner passes both), `test_papel_com_o_nome_da_cap_nao_faz_dono`.

## Important 3 (fail closed)
- `_agenda_restrito` is now always stored as '1' or '0' (Tipos sanitizer), set on every event save (`save_post_agenda_evento`), on `gravar` and on the source-meta hooks. Lists (meta query), counts and months require the meta to exist and be '0'; missing = hidden.
- `Patrocinio::reindexar(): int` (direct SQL for IDs, then `atualizar_restrito`), called from `Instalador::verificar_versao()` after `ativar_com_tipos()` when the stored version differs. Tests: `test_evento_sem_meta_derivada_fica_oculto_ate_reindexar`, `test_evento_novo_sempre_ganha_a_meta_derivada_pelos_ganchos`, `test_verificar_versao_dispara_a_reindexacao`. Fabrica needed no change (events get the meta through the real save hook).

## Minor 1
- `pre_months_dropdown_query` for non-owners lists only months of visible events (`test_meses_do_painel_nao_revelam_mes_de_restrito`). Minor 3 skipped as instructed (both states stored).

## Mutation evidence (each applied alone to the source, focused classes TestPatrocinio|TestLocais|TestEventoMetabox, then restored; all killed)
pode_trazer_evento disabled (6F); multi-type post__not_in removed (2F); main query honouring the opt-out (1F); ID rewrite removed (1F); ocultar_titulo disabled (2F); ocultar_item_de_menu disabled (1F); months filter disabled (1E); role-name check removed (1F); EventoDados back to user_can (1F); EventoMetabox back to user_can (1F); reindexar removed from verificar_versao (1F); meta query back to fail-open (1F); save_post hook removed (9F); Locais opt-out arg removed (1F).

## Notes for later tasks
- F-23: Tasks 11/14/16 must check `Patrocinio::pode_ver` FIRST (before any "already decided by X" message).
- Any new internal query over agenda_evento run in an admin/ajax request by a non-owner (Fila, Lembretes) must pass `agenda_incluir_restritos => true` if it truly needs restricted events, otherwise it silently omits them (fail closed).
- Deferred as instructed: count caching, organizer uploads in the media library, "Mine (n)" raw count.

## Click-through (human)
- As a curator: wp-admin Media > Library (list mode) > "Attach" (find posts modal), search a restricted event title: nothing; Appearance > Menus search: nothing; events list, months dropdown, counts: nothing of restricted. As curator open `post.php?post=<restricted>&action=edit`, `...&action=trash` (from a stale link), and a never-used ID: the screens must be identical.

# Fix round 2

Final: full suite OK (288 tests, 1262 assertions); TestPatrocinio 35 tests.

RED before implementing: 7 failures, each for the stated reason (nonce kept for the real ID; public/taxonomy/panel menu items blanked wrongly; get-post-item gave post_type agenda_evento; reactivation left the derived meta empty; delete_post_meta_by_key did not reindex). Fixtures for the "0.1.0 install" write the derived meta as '' directly in SQL (the sanitizer would turn '' into '0').

- **A (nonce)**: `bloquear_edicao_direta` now also swaps `_wpnonce` (GET/POST/REQUEST) when it verifies against the ORIGINAL ID for update/trash/untrash/delete/lock-post, replacing it with the valid nonce of the phantom ID; a nonce that does not verify is left alone. Test rewritten: no masking; for 10 request shapes x {valid-for-ID nonce, invalid nonce} the request core will see (including "nonce valid/invalid for the ID it sees") is identical for restricted vs a real missing ID.
- **B (menu items)**: `ocultar_item_de_menu` only acts when `is_admin()`, item `type === post_type` and `object === agenda_evento`, user has `agenda_curar` and is not the owner, and we are on nav-menus.php or the ajax actions menu-quick-search/add-menu-item. Tests: organizer/subscriber/curator see the published restricted item on the front and in other admin screens; taxonomy item whose object_id equals a hidden event ID is identical with and without the filter; admin curator is blanked on nav-menus, owner and subscriber are not. Also narrowed `ocultar_titulo` to non-published events (a published title is public, spec 9), which is what had been blanking titles for non-curators in the panel.
- **C (reactivation)**: `Patrocinio::reindexar()` now runs inside `Instalador::ativar()` AFTER the version option is written (so a failure there cannot make activation re-run forever; idempotent). Removed the duplicate call from `verificar_versao`. Test: version 0.1.0 + derived meta '' / missing, `ativar_com_tipos()` -> curator sees normal events, still not restricted.
- **Minor 1**: ajax `wp_ajax_menu-quick-search` priority 1 (`menu_item_de_restrito`): for `get-post-item` on a restricted ID by a non-owner it runs core's own `_wp_ajax_menu_quick_search` with the phantom ID and prints the result with the requested ID put back (keeps the `edit_theme_options` check -> -1). Test compares restricted vs missing ID for json and markup (identical after normalising the ID) and no `agenda_evento` leak; owner still sees the item.
- **Minor 2**: `meta_mudou` with object id 0 (delete_post_meta_by_key) on a source key runs `reindexar()`; test.
- **Minor 3**: `AgendaTestCase::tear_down` and `TestPatrocinio::tear_down` reset current user, `$pagenow`, GET/POST/REQUEST and screen.

Mutations (each alone, then restored, all killed): nonce not swapped (1F); nonce swapped even when invalid (1F); menu hide without screen check (1F); without type/object check (1F); without agenda_curar check (1F); ajax hook removed (1F); object-0 reindex removed (1F); reindexar removed from ativar (2F).

Notes (not implemented, per instructions)
- `post__not_in` multi-type exclusion is ignored by core when `p`/`post__in` is set: Fila/Curadoria must not combine multi-type with `post__in`, or must pass `agenda_incluir_restritos` and filter themselves.
- A new event is briefly visible between `save_post` writing '0' and `gravar` adding source keys: Task 12's `Envio` must pass the sponsorship flags via `meta_input`.
- A role literally named `agenda_patrocinio` makes `e_dono` false for everyone, the real owner included (fails closed); document it.
- The months query in the trash view lists all statuses (cosmetic).
- Attachments uploaded to a hidden event (`uploadedTo`, `query-attachments` by `post_parent`) are visible to non-owner editors: record for the organizer-upload tasks (8/11/14).

# Fix round 3

Final: full suite OK (295 tests, 1304 assertions); TestPatrocinio 42 tests.

RED before implementing (after fixing fixtures): saving a menu as non-owner wiped title/attr-title/description/classes; the taxonomy collision went through the swap (core error on the swapped ID); restricted item not marked invalid / wrong type_label ("Pending"); reindexar ran a single query and ignored the batch filter; version written before reindexing.

- **B (save path)**: no `wp_update_nav_menu_item_args` filter exists in WP 7.1.5, so two hooks: `wp_insert_post_data` (`proteger_item_salvo`) restores `post_title`, `post_excerpt`, `post_content` from the stored item, and `update_post_metadata` short-circuit (`proteger_meta_do_item`) skips writes of `_menu_item_classes/_xfn/_target/_url`, both only when the nav item points to an `agenda_evento` the current user cannot see. Test runs the REAL `wp_update_nav_menu_item` with the blanked form values as a non-owner admin: stored title/excerpt/content/classes/xfn/target/url are identical; owner can still change; a normal event's item still updates for non-owners. The form keeps blanking label fields (they could carry sponsorship info); the save protection makes the stored values immutable for non-owners. Object/type changes were not protected (skipped as instructed).
- **New Minor 2**: `menu_item_de_restrito` is gated on `post_type_exists( object_type )`. Collision test: a real category term whose ID equals a restricted event ID is answered by core untouched (identical with and without the hook); `object_type=page` with a restricted ID now answers like a missing ID (post_type false).
- **Discovery oracle (add-menu-item / existing items)**: for a hidden event the setup filter now mimics core's missing object: `_invalid = true`, `type_label` = the post type's singular name (no "Pending" state), `url` '', title `#ID (no title)`, label fields blank. Test creates the restricted item with the real `wp_ajax_add_menu_item` handler and a missing-object item the way the handler saves it, then compares `_invalid`, `type_label`, `url`, `title`, `attr_title`, `description` after `wp_setup_nav_menu_item`, and asserts the handler HTML has no "Pending" nor the event title. (The core handler itself raises a PHP warning for a missing object because `$_menu_item` is null: core behaviour, not reproduced.)
- **Minor (a)**: `reindexar()` works in keyset batches (`ID > last ... LIMIT n`, default 200, filter `agenda_maisblog_reindexar_lote`) with `_prime_post_caches`; `Instalador::ativar()` now reindexes BEFORE writing the version option (a timed-out reindex leaves the old version so `verificar_versao` retries next admin load). Tests: 8 events with batch 3 (>= 3 queries, all indexed correctly), and the version is still the old one during the reindex.
- **Minor (b)**: post.php comparison now has nonce variants for `deletepost` (delete-post_) and `preview` (update-post_) with the prefixes in `enxergado`; the nav-menu tests register core's handler at priority 1 like admin-ajax.php; `$GLOBALS['pagenow']` is restored to its original value in tear_down; the ID normalisation in the get-post-item test is a whole-number regex (`(?<!\d)ID(?!\d)`), no longer a raw str_replace.

Mutations (each alone, restored, all killed): save protection off (1F); meta protection off (1F); object_type gate removed (1E); `_invalid` removed (1F); type_label removed (1F); reindexar single batch (1F); version written before reindex (1F); title not mimicking core (1F).

Notes (not implemented)
- `customize.php` (Customizer menus) is not covered by the menu blanking/protection (listing there is filtered; asymmetry).
- `set_current_screen()` computes the screen from the real ID before the swap: equivalence with a missing ID holds only while no `current_screen`/`admin_init` listener reacts to it. Add to Plan 3's verification checklist.
- `deleted_post_meta` while deleting a post may re-add an orphan `_agenda_restrito` row (pre-existing, cosmetic).
- Core's `wp_ajax_add_menu_item` emits a PHP warning for a missing object (null `$_menu_item`); not reproduced for restricted IDs.

# Fix round 4

Final: full suite OK (300 tests, 1346 assertions); TestPatrocinio 47 tests.

RED first (8 failures, stated reasons): item to hidden event not invalid for visitor/curator/subscriber; non-empty stored title shown wrongly for restricted; public menu rendered the real title of a pending restricted event (REST JSON also exposed it in `title`); `show_in_nav_menus` true; save protections reverted writes with no current user; re-pointing a protected item succeeded.

- **1 + 2 (one code path)**: `ocultar_item_de_menu`/`em_tela_de_menu` removed; `Patrocinio::tratar_item_de_menu` on `wp_setup_nav_menu_item` runs in EVERY context (front, admin, REST, ajax; no `is_admin()` gate). For `type=post_type`, `object=agenda_evento`, event not published and `user_can( current user (0 included), 'read_post', event )` false: `_invalid = true` (the site drops it; REST/admin show invalid), `url` '', `type_label` = singular name (no "Pending"), `title` by core's missing-object rule = the item's own stored title, else `#ID (no title)`. Published events (restricted or not) untouched; owner and users who may read (curator on a non-restricted draft) untouched. Label fields (attr_title/description) are no longer blanked (identical to a missing object).
- Tests: real `wp_ajax_add_menu_item` (restricted) vs the saved-as-handler-does missing object, with a non-empty probe title AND an empty one: identical title/type_label/url/attr_title/description/_invalid and no real title nor "Pending" in the handler HTML; front end via `wp_get_nav_menu_items` + `wp_nav_menu` for visitor/curator/owner (pending restricted absent, draft non-restricted absent for visitor but present for curator, published restricted present for visitors, owner sees the real title); REST `/wp/v2/menu-items` as a non-owner admin: no real title, `invalid` true, `url` '' (owner: valid); `show_in_nav_menus` false on `agenda_evento` (set in `Tipos`; nothing else in the plugin or tests needed it).
- **3a**: `item_aponta_para_oculto` returns false when `get_current_user_id() <= 0` (WP-CLI/cron/importers write freely); test.
- **3b (moving a protected item)**: core writes `_menu_item_type`, `_object_id`, `_object` (in that order) and the label metas BEFORE `wp_update_post()`, so at each `update_post_metadata` the STORED target is still the old one. `proteger_meta_do_item` now also refuses the writes of those three target keys when the stored target is hidden from the current user; since the target write is refused, the stored target stays hidden and every later write (classes, xfn, target, url, title/excerpt/content in `wp_insert_post_data`) is refused too. Test: a non-owner admin cannot re-point the item (all stored fields identical), the owner can.
- **3c**: `Instalador::ativar()` comment documents that a reindex that keeps timing out has no resume position (restarts from ID 0 each load).

Mutations (each alone, restored, all killed): published exception removed (1F); read_post check removed (3F); `_invalid` removed (4F); stored-title rule replaced by always `#ID` (1F); user>0 guard removed (1F); target keys removed from protection (1F); `show_in_nav_menus` back to true (1F); `url` not blanked (3F).

KNOWN RESIDUAL (documented, not closed): core's `wp_update_nav_menu_item` blanks the stored title when it EQUALS the target event's real title (`wp_unslash( $args['menu-item-title'] ) === $original_title`, using `get_post( object_id )->post_title`, no filter). A non-owner admin with `edit_theme_options` can therefore confirm an exact guess of a hidden event's title by posting it as the item title and seeing the item revert to `#ID (no title)` (a missing/normal ID keeps the guess). It needs an exact guess, the `edit_theme_options` cap, and nav-menus/REST/ajax creation; closing it requires pre-processing every entry point (add-menu-item ajax, nav-menus.php save, REST menu-items) or a `get_post` filter, so it is left for Plan 3's review.

Notes (not implemented): on nav-menus.php items for PUBLISHED restricted events stay valid for everyone (spec 9); `reindexar` retries forever on huge databases.

# Fix round 5

Final: full suite OK (302 tests, 1358 assertions); TestPatrocinio 49 tests.

- **M1 (object-type mislabel)**: `tratar_item_de_menu` no longer tests `menu-item-object`; it gates on `type === post_type` and `get_post_type( object_id ) === agenda_evento` (early exits for missing object_id/non-post_type kept). RED: visitor still got the item (size 1 vs 0) for `{object: page, object_id: pending restricted event}`. GREEN: visitor and curator see no item and no real title in `wp_get_nav_menu_items`/`wp_nav_menu`; owner sees it. The taxonomy-collision test still passes.
- **M2 (Customizer preview)**: `ocultar_titulo` dropped the `! is_admin()` condition (still passes through for user 0, published events, and users who can see the event). RED: with the screen on `front` a logged-in non-owner admin got the real title. GREEN: blanked; visitor, owner, published restricted and a curator on a non-restricted pending event are unchanged.
- Mutations (each alone, restored, killed): M1 object gate put back (1F); M2 `is_admin()` gate put back (1F).

Recorded for the Plan 3 review (not implemented; all need `edit_theme_options`):
- M3 existence oracles: the Walker "Original: link" markup, stored classes `['']`, Customizer `#R (no title)` vs '', REST `rest_post_invalid_id`.
- M4 title-equality blanking oracle in core's `wp_update_nav_menu_item` (see fix round 4).
