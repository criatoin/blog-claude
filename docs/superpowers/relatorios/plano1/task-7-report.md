# Task 7 report - Locais: metabox e mesclagem

## Implementation
- `includes/Locais.php`: `mesclar()` (validates all first; codes agenda_mesclar_mesmo_local / _invalido / _origem_mesclada / _destino_mesclado; moves events via get_posts(ids)+update_post_meta over all non-trash statuses incl. custom; repoints locals already merged into $de; sets _agenda_mesclado_em, draft, logs local_mesclado) and `buscar()` (words ANDed, each esc_like + prepared LIKE, published and non-merged only, limit clamped 1..50, ordered by title, returns only id/nome/cidade).
- `includes/Admin/LocalMetabox.php` (+ `LocalMetaboxVista.php` markup): fields, city select (4 terms), save handler (nonce per post, agenda_curar + edit_post, CEP digits-only/8 else empty + notice, city required else draft + notice via transient), admin-post handler `agenda_mesclar_local` (cap + edit_post on $de and $para, nonce `agenda_mesclar_local_{de}`), block editor off, admin.js enqueued only on agenda_local edit screen.
- `assets/admin.js`: confirm() with exact text from data attributes, POST via hidden form.
- `Tipos`: agenda_local supports title only (thumbnail removed). `Plugin`: LocalMetabox::iniciar().

## TDD
- RED: `phpunit --filter TestLocais` -> `Tests: 23, Assertions: 0, Errors: 23` (Class LocalMetabox/Locais not found).
- GREEN: after implementing, one failure was a test artifact ($_POST left over); fixed test. Full suite: `OK (117 tests, 498 assertions)` (run again after wiring Plugin hook).

## Files
Created: includes/Locais.php, includes/Admin/LocalMetabox.php, includes/Admin/LocalMetaboxVista.php, tests/TestLocais.php.
Modified: includes/Plugin.php, includes/Tipos.php, assets/admin.js.

## Self-review
Nonce+cap on handler and save; all output escaped; prepared SQL; buscar never returns address; EventoMetabox untouched.

## Needs human click-through
- Local edit screen: metabox renders, CEP/city notices appear, block editor absent, no content editor.
- "Mesclar" button: select destination, confirm() text exact, POST works, redirect + success notice on destination; no-destination alert.
- Verify the JS enqueue happens on the agenda_local screen only.

## Concerns
- Task 8 must read `_agenda_mesclado_em` (stored as int; chains are repointed).
- A merge destination that is draft (non-published) is allowed per ruling (UI lists only published).
- Success/failure notice is keyed by user+post transient.

## Fix round 1
- Important 1: `LocalMetabox::ao_salvar_post` now logs `editado` (entity `local`) with only changed fields (titulo, cep, rua, numero, complemento, bairro, cidade slug) in antes/depois; no row when nothing changed; failures (no/invalid city) are not logged. Title baseline is a snapshot meta `_agenda_titulo_log` (first save cannot detect a title change, as save_post has no previous title).
- Important 2: (a) `agenda_cidade` registered with `meta_box_cb => false` and `show_in_quick_edit => false`. Checked first: `EventoMetaboxVista` uses its own field `agenda[cidade]` and `EventoMetabox::gravar_campos` sets the term itself, so the event screen did not rely on the core box; no change needed there. (b) `LocalMetabox::guardar_transicao` (transition_post_status, agenda_local, to publish) reverts to draft + notice "Escolha a cidade do local antes de publicar." unless exactly one valid city, only when `EventoMetabox::contexto_externo()` and not the valid-nonce local form (that path is enforced by `ao_salvar_post`). (c) `wp_set_object_terms($id,[$slug],...)` replaces, so the select is the single source of truth.
- Tests (6 new): RED with the fix stashed: `--filter TestLocais` -> Tests 29, Errors 1, Failures 3 (log, guard no-city, guard two-cities, taxonomy UI); the guard tests therefore fail without the guard. GREEN: TestLocais OK (29/104), TestEventoMetabox OK (32/120), TestTipos OK (13/127), full suite OK (123 tests, 509 assertions).
