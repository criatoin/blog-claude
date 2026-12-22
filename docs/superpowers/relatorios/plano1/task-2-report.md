# Task 2 report
Implemented in includes/Tipos.php (post types agenda_evento/agenda_local, status agenda_rejeitado, taxonomies, register_post_meta with sanitizers, Tipos::$instalando flag + bloquear_cidade_nova on pre_insert_term, caps_primitivas()), Plugin.php (adds the filter), Instalador.php (grants primitive caps to roles with agenda_curar; seeds terms with flag set in try/finally). Tests: tests/TestTipos.php (9 tests).
TDD: RED = `phpunit --filter TestTipos` -> 9 tests, 1 error 7 failures. GREEN = full suite OK (12 tests, 41 assertions).
Notes: taxonomy rewrite slugs kept (agenda/cidade, agenda/categoria; no collision with agenda/<cidade-slug>). Taxonomies show_in_rest set false; term caps mapped to agenda_curar. Test for city block asserts term 'campinas' absent (count-of-4 assertion failed due to test-DB isolation). Commit b65ff2b (amended once: first commit had a wrong assertion).

## Fix round 1
Strengthened test_nao_cria_cidade_nova (taxonomy_exists + error code agenda_cidade_fixa + no term). Added: test_instalador_semeia_quatro_cidades_e_libera_flag, test_bloqueio_de_cidade_nao_afeta_categoria, test_caps_primitivas_por_papel.
Mutation check: changing the error code and removing `$instalando = true` made 2 tests fail (nao_cria_cidade_nova, semeia_quatro_cidades); code restored, not committed.
Result: `--filter TestTipos` OK (12 tests, 48 assertions); full suite OK (15 tests, 65 assertions).
