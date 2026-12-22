# Task 9 report: upload seguro de imagens

## What was built
- `includes/Comunidade/Upload.php` (new), hooked from `Plugin::iniciar()` (`Upload::iniciar()`), tests in `tests/TestUpload.php` (33 tests), `Fabrica::imagem()` / `Fabrica::arquivo()` helpers (real GD images).
- `processar`: realpath (kills `phar://`, `data://`, NUL), size 0/> 5 MB, `finfo` AND `wp_getimagesize` must agree on jpeg/png/webp, header dimensions (<= 6000 px/side, <= 24 MP) checked BEFORE any editor is requested, capa >= 800x450, `wp_raise_memory_limit('image')`, editor forced to GD only (filter at `PHP_INT_MAX - 1`, removed in `finally`; seam filter `agenda_maisblog_upload_editores`, empty => `agenda_upload_editor`), `maybe_exif_rotate()`, RE-ENCODE through GD into a temp file, `wp_handle_sideload` (core move into uploads, with its own mime re-check) under name `agenda-<20 random>.<jpg|png|webp>` (extension from detected mime; user filename is never read), `wp_insert_attachment` (private, parent 0, title `Imagem enviada`, author = uploader), meta `_agenda_upload = user_id`, sub-sizes via `wp_generate_attachment_metadata` (GD only). Temp files removed on every path; errors never contain paths (generic messages).
- `da_requisicao`: `UPLOAD_ERR_*` messages; gate `true === apply_filters('agenda_maisblog_e_upload', is_uploaded_file($tmp), $tmp)`; only a PHP filter can change it (tests prove `$_POST/$_GET/$_FILES` flags do not).
- `pertence/vincular/publicar/descartar`: all act only on attachments carrying `_agenda_upload` (an arbitrary ID can never alter/delete a normal attachment); `vincular/publicar` ignore parents that are not `agenda_evento`; `publicar` = `inherit` + parent; `descartar` = `wp_delete_attachment($id, true)` (removes sub-sizes). Task 3 `pre_delete_post` guard only covers agenda post types: attachments are allowed (test with a curator logged in).
- C2 hiding: `pre_get_posts` (admin/ajax, queries including `attachment`, non-owner via `Patrocinio::e_dono`, internal opt-out `agenda_incluir_uploads => true` on non-main queries, wraps any caller `meta_query` in `AND` so an `OR` cannot undo it), `ajax_query_attachments_args` (modal) and `rest_attachment_query` (REST `/wp/v2/media`, added beyond the brief because editors/curators can request `status=private` there).

## TDD evidence
- RED: `$T --filter TestUpload` => `Error: Class "MaisBlog\Agenda\Comunidade\Upload" not found`, Tests: 33, Errors: 33.
- Then fixed real issues surfaced by tests (by-reference arg of `wp_handle_sideload`; `get_post_status()` of an `inherit` attachment resolves to the parent's status; ajax test needs `wp_die_ajax_handler` + ignoring "headers already sent").
- GREEN: `OK (33 tests, 185 assertions)`; WebP test ran (not skipped).
- Full suite: see final line in the status reply.

## Mutation checks (each applied temporarily and reverted; none committed)
| Mutation | Tests that failed |
|---|---|
| remove header-dimension check | `test_recusa_acima_de_24mp_sem_decodificar` |
| copy original instead of re-encoding | `..jpeg_com_php_anexado..`, `..png_com_texto_php..` |
| status `inherit` instead of `private` | 5 tests (name/private, REST, library, lifecycle) |
| `sem_uploads` no-op | REST, library, OR-meta_query, modal |
| `is_uploaded_file` gate removed | `da_requisicao_recusa...`, `..nao_e_burlavel...` |
| 5 MB check removed | `test_recusa_mais_de_5mb` |
| capa size check removed | `test_capa_pequena...` |
| `so_uploads` accepts any ID | `test_pertence_publicar_e_descartar` |
| GD-only filter removed | editor tests (2) |
| `rest_attachment_query` hook removed | `test_rest_media_nao_lista...` |
| `pre_get_posts` hook removed | library + OR tests |
| owner exemption removed | library + modal tests (owner sees) |
| fixed (non-random) name | name/two-uploads tests |
| **`ajax_query_attachments_args` hook removed** | NONE (survivor): `pre_get_posts` already covers the modal query (it is an admin-ajax WP_Query). Redundant defense kept as the brief requires; both removed together would fail the modal test. |
| **finfo/getimagesize mime equality removed** | NONE (survivor): I could not craft a file where both detect a different allowed type; the `is_array($info)` leg (finfo says jpeg, header invalid: `test_recusa_php_com_cabecalho_de_jpeg`) and the equality leg are redundant. Kept as defense in depth. |

## Findings / limitations
- **Static file exposure (important):** original and generated sub-sizes (`agenda-xxxx.jpg`, `agenda-xxxx-150x150.jpg`) are plain files in `wp-content/uploads/YYYY/MM/`; the web server serves them by URL even though the attachment is `private`. `private` protects the attachment page, REST and Library only. Mitigation today: unguessable 20-char random names. Plan 3 note added to the plan: consider `.htaccess`/rewrite (or nginx) rule in production; the owner must approve it.
- REST single item `GET /wp/v2/media/<id>` for a staff user with `read_private_posts` (editor/curator) still resolves (WordPress core permission); only listing/Library/modal are hidden (scope of C2). Minor.
- After `publicar`, the attachment stays hidden from the Library for non-owners (meta `_agenda_upload` persists): intended by C2 (editor asks the owner for the photo).
- Large originals up to 6000 px are kept (not downscaled); WP may add `-scaled` copy above 2560 px (also re-encoded).
- `$nome_original` is intentionally unused (kept for the signature).
- No orphan cleanup (out of plan, C1 handled by callers).

## Environment findings (wp-env tests-cli)
PHP 8.2.36, WP 7.1.5, GD "bundled 2.1.0" with JPEG, PNG, **WebP, AVIF, GIF** support, Imagick also present (the code forces GD). `upload_max_filesize` and `post_max_size` = 1G in the container (not representative).

## To check on Hostinger production PHP
GD enabled with WebP support (`gd_info()['WebP Support']`) and JPEG/PNG; `fileinfo` extension (finfo); `upload_max_filesize` >= 5M and `post_max_size` >= 26M (capa + 4 gallery images, per plan); `memory_limit` enough for a 24 MP decode (about 100 MB + overhead; `wp_raise_memory_limit('image')` raises to 256M); `uploads` dir writable; decide on the static-file rule above.

## Click-through (needs a human)
None for this task (no UI). Later tasks (EnvioTela) should show messages with `esc_html` and, if they ever echo a filename, pass it through `sanitize_file_name` first.

---

# Fix round 1 (review of Task 9)

## Important 1: memory / partial upload (fixed)
- Stored image is downscaled in the re-encode (`resize(2560, 2560, false)`, only if larger; `MAX_SALVA`), editor `unset` + `gc_collect_cycles()` before sideload/metadata, heavy work (decode, resize, re-encode) all happens BEFORE the attachment row exists. The cover minimum (800x450) still uses the ORIGINAL header dimensions (test: 3000x460 accepted and stored 2560x393; 3000x449 refused).
- Atomicity: row + `_agenda_upload` meta + metadata generation run in `try/catch \Throwable`; on failure `wp_delete_attachment($id, true)` and a glob removal of the random-named file and its `-NxM`/`-scaled` sizes (a PHP fatal still cannot be caught: the ordering above is what reduces that risk).
- RED: `test_imagem_gigante_nao_estoura_memoria...` => `image/png: pico 299 MB`; `test_falha_ao_gerar_metadados...` => uncaught `RuntimeException`. GREEN: PNG peak growth ~165 MB (bound 180 MB, documented in the test; with ~57 MB base it fits 256 MB), PNG/JPEG/WebP stored <= 2560 px including sub-sizes.
- Mutations: no resize => memory test fails (206 MB); atomic rollback removed => leftover test fails. SURVIVOR: removing `unset($editor)` is not caught (after the resize the live editor is only ~17 MB, so it no longer moves the peak); kept as cheap hygiene.

## Important 3: uploads of restricted events (fixed)
- `Upload::negado()` + `map_meta_cap` (`read_post`, `edit_post`, `delete_post`; the meta caps for post meta go through `edit_post`): for a `_agenda_upload` attachment, non-owner AND non-author is denied when it is not linked to an `agenda_evento` or its event is `Patrocinio::restrito`. Owner (`e_dono`) and the uploader keep access. `read_post` stays allowed once the photo is published (`get_post_status` = publish), so the public site is unaffected. Upload of a non-restricted event stays visible to curators.
- REST `/wp/v2/media/<id>[/...]` (any method): `rest_pre_dispatch` answers `WP_Error rest_post_invalid_id` 404 `Invalid post ID.` exactly like a nonexistent ID (test compares code, message and status; no `source_url`).
- `?attachment_id=` as curator: 404 with `wp_attachment_pages_enabled` both 0 and 1, and `redirect_canonical` does not point to the file. A `the_posts` hook I first wrote was a SURVIVING mutation (core already returns 404 once `read_post` is denied), so I removed it (no untested code); the test stays as the guard.
- RED (before): 7 failures (curator `read_post` true, REST 200, page not 404, ...). Mutations: cap hook removed, REST hook removed, restricted-parent rule removed, unlinked rule removed, author exemption removed => each fails 1-3 tests.

## Important 2 (ruling by the controller, not implemented)
Static-file exposure of unapproved uploads accepted for now: random 20-char names, organizer-only upload, 30/day cap. Compensating controls recorded for later tasks: delete uploads of rejected/abandoned submissions (Task 12) and the Task 16 cron removing unlinked `_agenda_upload` attachments older than 7 days; go-live checks (directory listing off, LiteSpeed `.htaccess` honoured); protected `uploads/agenda-privado/` + authenticated preview handler is a Plan 3 hardening item for the owner to approve.

## Minors
- (a) `tear_down` now calls `remove_added_uploads()` and deletes `agtest-*`/`agenda-*` temp files and test filters. (b) saved mime/extension come from `$salvo['mime-type']`, and `image_editor_output_format` is neutralised for the call (test: jpeg=>webp mapper still stores jpeg; RED: stored `.webp`). (c) temp cleanup is in `finally`. (d) `test_fora_da_biblioteca_ajax_direto` covers the body (mutation => fails).

## Production checks (not code)
`curl -I https://<site>/wp-content/uploads/2026/12/` must be 403 (no directory listing); `.htaccess` honoured; `max_execution_time` for 5 images of 24 MP (decode+re-encode+sub-sizes); GD with WebP + `fileinfo`; `WP_MAX_MEMORY_LIMIT` (>= 256M); `upload_max_filesize` >= 5M and `post_max_size` >= 26M.
