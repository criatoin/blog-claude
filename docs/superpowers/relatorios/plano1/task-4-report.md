# Task 4 report
- Implemented includes/Ocorrencias.php (sincronizar, do_evento, cancelar, cancelar_serie, ultima_data, apagar_do_evento), hook before_delete_post in Plugin::iniciar, tests/Fabrica.php, tests/TestOcorrencias.php (5 tests), require of Fabrica in tests/bootstrap.php.
- sincronizar: no explicit transaction (WP test suite wraps each test in one); reads cancelled days, DELETE, bulk INSERT in chunks of 400, all values via $wpdb->prepare. Preservation by day.
- ultima_data: max fim over ALL rows; null if none. do_evento so_futuras: fim >= now (local), i.e. ongoing events count.
- RED: 5 errors (Fabrica/Ocorrencias missing). GREEN: full suite OK (32 tests, 118 assertions).
- Self-review: SQL prepared; cancelar_serie sets meta true; apagar only for agenda_evento.
- Concern: non-atomic sync (DELETE then INSERT) if insert fails midway.

## Fix round 1
- sincronizar: strict validation (Y-m-d H:i:s round-trip, fim >= inicio) before any DELETE -> InvalidArgumentException; RuntimeException(last_error) when DELETE or any INSERT chunk returns false.
- Tests added: data_invalida_nao_apaga_existentes, fim_antes_do_inicio_lanca, vazio_limpa_a_serie (intentional: empty list clears the series).
- RED (old impl): `--filter TestOcorrencias` -> Tests: 8, Failures: 2. GREEN: filter OK (8 tests, 35 assertions); full suite OK (35 tests, 123 assertions).
