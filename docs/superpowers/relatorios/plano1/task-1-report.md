# Task 1 report

## Implemented
Plugin skeleton at wordpress/agenda-maisblog/: main file (constants, spl_autoload_register for MaisBlog\Agenda, activation hook -> Instalador::ativar_com_tipos), Plugin::iniciar (hooks Tipos::registrar on init), Tipos (CIDADES, CATEGORIAS, 2 taxonomies; post types come in Task 2), Instalador (dbDelta tables agenda_ocorrencias/agenda_log, roles agenda_curador/agenda_organizador, agenda_curar to curador+administrator+editor, idempotent terms, version option, flush_rewrite_rules). Dev tooling: composer.json, phpunit.xml.dist, .wp-env.json, .gitignore, tests/bootstrap.php, tests/TestInstalador.php.

## TDD
RED (with header-only main file): `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit --filter TestInstalador`
-> `Error in bootstrap script: Error: Class "MaisBlog\Agenda\Instalador" not found` (exit 1).
GREEN (full suite): `OK (3 tests, 17 assertions)`, no warnings/deprecations.

## Run commands (from wordpress/agenda-maisblog/)
- Start: `npx @wordpress/env start`
- Deps (once): `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog composer install`
- Tests: `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit`
Note: first `wp-env start` requires the main plugin file to exist (else "plugin could not be found" aborts start). First start is slow (~10+ min image pulls).

## Self-review
- agenda_patrocinio test iterates all roles; it exists in none.
- Bootstrap runs Instalador::ativar on init priority 999 (after Tipos::registrar at 10).
- Rewrite slugs for taxonomies (agenda/cidade, agenda/categoria) are my choice; Task 2 may adjust.
## Concerns
None blocking. vendor/ is gitignored.
