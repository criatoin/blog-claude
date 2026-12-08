# Task 3 report
Built: Guarda::recusar_exclusao (pre_delete_post, prio 20, null-check preserves the prio-10 XML-RPC block in EventoMetabox::recusar_exclusao_xmlrpc: reused, not duplicated), Guarda::registrar_lixeira / registrar_restauracao (trashed_post / untrashed_post; log lixeira/restaurado for 'evento' or 'local'; do_action agenda_maisblog_conteudo_mudou only for evento). Plugin.php needed no change: hooks registered in Guarda::iniciar().
Allowed: manage_options, WP_CLI constant, filter agenda_maisblog_permitir_exclusao (default = that computed value, receives $post). auto-draft always deletable. Cron/user 0 blocked.
TDD: RED (TestGuarda) 3 failures (curador, cron, log) before implementation; GREEN focused 74 tests OK; full suite 250 tests OK. Mutation: dropping the null check makes test_xmlrpc_continua_bloqueado_para_admin fail.
Earlier tests changed: TestOcorrencias::test_apagar_post_apaga_ocorrencias now runs as administrator. TestEventoMetabox xmlrpc delete test unchanged and green.
Extra tests: filtro libera, outros tipos apagaveis, local logs without conteudo_mudou.
Concerns: WP_CLI branch untested (constant cannot be undefined in the suite). wp_scheduled_delete retries daily for trashed agenda items (accepted per brief). Log tipo for locais is 'local'.

## Fix round 1
- I1: recusar_exclusao now refuses first when `wp_doing_cron()` or `doing_action('wp_scheduled_delete')`, before manage_options / WP-CLI / filter.
- I2: test_lixeira_do_cron replaced by test_cron_nao_apaga_agenda_mesmo_com_administrador_ou_wp_cli (admin + WP-CLI true + cron => refused; same without cron => allowed) and test_wp_scheduled_delete_nao_apaga_agenda (real do_action('wp_scheduled_delete') on an aged trashed event). RED before fix: 4 failures in TestGuarda. Revert evidence: with the cron line replaced by `if ( false )`, exactly those two tests fail; restored, all green.
- M1: Guarda::em_wp_cli() with filter agenda_maisblog_contexto_wp_cli; test_wp_cli_manual_sem_cron_apaga.
- M4: Guarda::registrar_exclusao on before_delete_post logs `excluido` (title only); test: curator refused => no row, admin => one row with actor.
- Docs: docblock on recusar_exclusao notes M2 (EMPTY_TRASH_DAYS=0 => curators cannot remove) and M3 (Delete Permanently/Empty Trash still visible to curators, end in core error). Plan note: registrar_lixeira and registrar_restauracao are two handlers.
- Results: focused 77 tests OK; full suite see commit message run (OK).
