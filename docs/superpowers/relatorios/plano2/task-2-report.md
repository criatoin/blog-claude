# Task 2 report: guarda antes da gravacao, bypass delimitado

Status: DONE_WITH_CONCERNS

## Built
- includes/Guarda.php (new): publicando_validado (profundidade, try/finally), em_bypass, e_formulario_do_evento, filtrar_dados (wp_insert_post_data, prio 20, regras 2-4, estado lido do banco), erro_previo, foi_revertido, restaurar_capa (restaura capa e _agenda_validado), guardar_transicao (rede para wp_publish_post, regras 2-3), sem_mensagem_de_publicado, capa_removida. Extras publicos: estava_no_ar, origem, contexto_validacao.
- EventoMetabox: removidos guardar_transicao e e_formulario_do_evento; ao_salvar_post trata erro_previo (so aviso, nao despublica, restaura capa); ramo de rascunho/pendente nao recusa pago de origem organizador; salvar() nao despublica evento que ja estava no ar; voltar_para_rascunho ignora organizador; atualizar_post agora publico (usado pela rede).
- EventoMetaboxVista: local atual sempre no select (rotulo "(novo - aguardando aprovacao)" se nao publicado).
- Plugin.php: Guarda::iniciar().

## TDD evidence
RED: impl written first by mistake, so RED was produced by disabling Guarda::iniciar(): `--filter 'TestGuarda|TestEventoMetabox'` => 14 failures (e.g. publish not reverted, message= kept, capa 0 vs 144).
GREEN: same filter => OK (53 tests, 205 assertions). Full suite => OK (237 tests, 946 assertions).
Mutations (each reverted): rule 2 off (caught by "no publish transition" assertion), rule 3 off, rule 4 live-restore off, net off (wp_publish_post tests), capa_removida off, restaurar_capa off, pago exemption for organizador off: all fail a test. Bypass never decremented made the suite hang (caught by hang, not an assertion); "always true" mutation not cleanly measured.

## Existing tests changed (deliberately)
TestEventoMetabox: helper evento() gained $status; test_curador_nao_cadastra_pago, test_regra_invalida_retorna_erro, test_sem_capa_retorna_erro, test_save_pelo_hook_erro_vira_aviso now create the event as draft; test_agendado_future_valida_e_sincroniza (id2, sem capa) also created as draft (not in brief list, same reason: future counts as live). Added test_erro_em_evento_no_ar_mantem_publicado_e_metas. All assertions intact.

## Concerns
- salvar() now validates with the stored origin (Guarda::contexto_validacao), so a curator can save edits of a paid community event; needed so pre-validation and salvar() agree.
- Rule 3 skips organizador origin (rule 2 owns it); new inserts via meta_input origin are honored.
- Guard state is static per request; reset at each filtrar_dados for that ID.
- An external editor flips line endings (CRLF) on some files; harmless to git.
- Orphan phpunit processes from timed-out mutation runs held DB locks for a while; killed.

## Click-through needed
Panel: publish a draft via the full form (valid/invalid), edit a live event with invalid city, remove cover on a live event, confirm notice text and no "Evento publicado" message; open a community pending event with a pending local.

## Fix round 1
Process: tests written first and run RED, then fixes. RED run (`--filter 'TestGuarda|TestEventoMetabox'`): refused-edit test failed on `post_name` (slug-novo kept), `test_excluir_imagem_da_capa_limpa_validado`, `test_outro_tipo_convertido_em_evento_nao_pula_a_guarda`, `test_origem_organizador_e_pegajosa_nos_dois_sentidos` failed. GREEN: same filter OK (58 tests, 232 assertions); full suite OK (242 tests, 972 assertions).

- Important 1: on a refused edit of a live event every wp_posts column present in $data is restored from the stored row (except post_modified*). Core applies tax_input AFTER the filter and from $postarr (the filter cannot strip it), so terms of every taxonomy of the type are recorded and restored by restaurar_capa(). agenda_categoria got meta_box_cb=false and show_in_quick_edit=false (the event metabox already writes the category through its own agenda[categoria] select; existing tests pass). Test extended: post_name, post_date, excerpt, menu_order, category terms unchanged, status publish.
- Minor 1: delete_attachment hook (Guarda::imagem_excluida, prepared query on postmeta) clears _agenda_validado of events using that image; test through real wp_delete_attachment, other event untouched, republish blocked.
- Minor 2: "already live" requires STORED post_type agenda_evento; test: published post converted to agenda_evento in admin ends draft.
- Minor 3: origem() sticky organizador (stored OR incoming); test both directions.
- Minor 5 (a)-(e) done: (a) assertFalse(estava_no_ar) for the draft-origin event, so the test depends on the filter-recorded state; the "cleared state" variant was not used because with cleared state the fallback (current status future) correctly says live and the expectation would flip; (b) publish attempt with invalid data on pending community event, no publish transition; (c) local id taken from the rendered select; (d) no publish transition recorded; (e) two new tests in TestEventoMetabox.
- Mutation evidence (each reverted): (a) removing the recorded no_ar state fails test_agendado_future...; (b) rule 2 + net off fails 4 tests incl. the pending test; (c) vista without pending local fails test_metabox_mantem_local_pendente...; (d) rule 4 draft assignment off fails 3 tests incl. test_novo_invalido...; (e1) organizador check off fails test_salvar_falho_nao_rebaixa_evento_da_comunidade; (e2) 'pending' removed from voltar_para_rascunho fails test_salvar_falho_de_evento_do_curador_...
- Deferred (not fixed): Minor 4 (net leaves other plugins a stale publish on wp_publish_post; cron demotion silent), Minor 8 (inner saves reset per-post state, e.g. foi_revertido after salvar()).
- Orphan phpunit processes: none left (checked).
