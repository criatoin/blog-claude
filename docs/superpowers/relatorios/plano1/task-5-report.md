# Task 5 report: Periodo e Consulta publica unica

Commit: 8ed31ed `feat(agenda): período e consulta pública única`

## Implementation
- `includes/Periodo.php`: pure class, `intervalo()` per brief and rulings (ISO week; fim-de-semana starts at `agora` on Fri/Sat/Sun, else next Friday 00:00; `intervalo` strict Y-m-d parse, end capped at de+366 days; invalid/missing/ate<de -> proximos = agora -> +90 days 23:59:59).
- `includes/Consulta.php`: `ocorrencias()` and `evento_visivel()`. Every WHERE fragment is built once with `$wpdb->prepare` and shared by a separate COUNT query and the paged SELECT (`ORDER BY inicio, id`, `por_pagina` clamped 1..100, `pagina` >= 1).
  - Hard filters: `post_type='agenda_evento'`, `post_status='publish'`, `o.cancelada=0`, NOT EXISTS postmeta `_agenda_cancelado` with value not in ('','0') (both signals checked; NOT EXISTS used instead of LEFT JOIN to avoid duplicate rows).
  - Overlap: `fim >= ini AND inicio <= fim`.
  - Unknown cidade/categoria slug -> empty result. `preco`: gratuito = EXISTS meta '1'; pago = NOT EXISTS.
  - Items cast: ids int, cancelada bool, gratuito bool; cidade = first term name; local_nome only if the local is a published `agenda_local`; capa_url medium_large or ''.
  - `evento_visivel`: publish + agenda_evento only.
- `tests/Fabrica.php`: added `descricao`, `local`, and `cancelado` + `regra` now calls `Ocorrencias::cancelar_serie`. Signature unchanged.

## Collation finding
`SHOW FULL COLUMNS FROM wp_posts`: `post_title` and `post_content` are `utf8mb4_unicode_520_ci` (accent- and case-insensitive). So plain `LIKE` + `esc_like` is used. `remove_accents()` was NOT needed (`musica` finds `Música` and `MÚSICA`; `100%` is treated literally). No `COLLATE` clause added. Note: if production uses a different collation (e.g. `utf8mb4_bin`) this would need re-checking; common WP defaults are all accent-insensitive.

## TDD
- RED: `vendor/bin/phpunit --filter 'TestPeriodo|TestConsulta'` -> `Tests: 25, Assertions: 0, Errors: 25` (`Class "MaisBlog\Agenda\Periodo" not found`).
- GREEN: first full run 60 tests, 1 failure caused by my own test arithmetic (page 2 first date 12-22, not 12-21); fixed the test. Final full suite: `OK (60 tests, 199 assertions)` (35 prior + 10 Periodo + 15 Consulta).
- Command: `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit`

## Tests covered
Periodo: hoje 23:50/00:10, fim-de-semana (terca, sabado, domingo), semana (incl. domingo), mes (incl. fev bissexto), intervalo, >366 dias cortado, intervalo invalido, periodo invalido.
Consulta: brief tests plus `test_evento_cancelado_so_pela_meta_some`, `test_unknown_cidade_retorna_vazio`, `test_evento_visivel_false_para_trash_e_inexistente`, `test_sem_filtros_usa_proximos`, plus non-agenda post type excluded, item shape/local draft, `hoje` respects site timezone (agora in America/Sao_Paulo), midnight-crossing show, accent-free search including description and literal `%`.

## Self-review
- Only plugin paths staged and committed; nothing outside `wordpress/agenda-maisblog/`.
- All variable SQL goes through `prepare`; the only unprepared pieces are table names and constant strings.
- Nothing but publish `agenda_evento` reachable.
- Nested prepare (fragments containing LIKE `%`) works thanks to WP's placeholder escape; verified by the `q` tests.

## Concerns
- Cap semantic for `intervalo` is de + 366 days at 23:59:59 (brief says "max 366 dias"; ambiguous by one day).
- Term filter matches the exact term only (no child-term expansion); taxonomies are flat so fine.
- Per-item meta/term lookups (N+1 within cache priming); acceptable at <=100 items/page.
