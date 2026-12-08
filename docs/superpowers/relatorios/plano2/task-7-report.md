# Task 7 report: Trava, Limite, Emails, titulo do autor, B3

## Built
- `includes/Trava.php`: `Trava::executar` (GET_LOCK 5 s, RELEASE_LOCK in `finally`, nome = prefixo da tabela + `agenda_` + sha256 curto, <= 64 chars; filtro `agenda_maisblog_trava_obtida` como costura; `WP_Error('agenda_ocupado')`). `Trava::nome()` public (tests).
- `includes/Comunidade/Limite.php`: `consumir` (contador em transiente `agenda_lim_<hash>` SO dentro da Trava; sem trava ou no maximo => false e nada gasto), `disponivel` (nao consome), `ip()` (REMOTE_ADDR, filtro `agenda_maisblog_ip`, valida com `FILTER_VALIDATE_IP`, invalido => `0.0.0.0`; X-Forwarded-For ignorado), `chave_ip()` (HMAC com `wp_salt('auth')`).
- `includes/Emails.php` + `templates/emails/layout.php`: layout unico, tudo escapado no template (`esc_html`, `esc_url`), `Content-Type` so no cabecalho do proprio `wp_mail`, assunto sem tags/controle, destino invalido (CR/LF, virgula, `<>`, espaco) recusado. `curadores(bool $so_donos)`, `destinatarios_curadoria` (restrito => so donos; o filtro `agenda_maisblog_destinatarios_curadoria` e re-cruzado com os donos, nao abre restrito), mensagens `evento_recebido`, `novo_evento_curadores` (int enviados), `aprovado`, `rejeitado`, `pedido_alteracao` (int), `lembrete(string $para, int[] $itens)`. Um `wp_mail` por destinatario; titulos por `get_post_field`; nada escreve no log.
- `Patrocinio`: `ocultar_titulo` (autor ve), `restrito()` com B3 (origem organizador e `_agenda_gratuito` != '1'; sem a meta conta como pago), `_agenda_gratuito`/`_agenda_origem` em `CHAVES_FONTE` (recalculo por added/updated/deleted_post_meta e `delete_post_meta_by_key` => `reindexar()`).
- `AgendaTestCase`: `capturar_emails()` / `emails()` via `pre_wp_mail` (+ limpeza de filtros no tear_down).
- Teste frágil da Task 4 corrigido (evento criado com `import_id` livre nas tabelas posts e terms; passa sozinho).

## TDD evidence
- Fragil, RED: `--filter test_get_post_item_com_object_type_de_taxonomia` => `Duplicate entry '4' for key 'PRIMARY'` + "Expected 'Termo Colisao' / Actual 'Nova Odessa'". GREEN apos o fix (OK 1 test).
- Patrocinio, RED (`--filter 'TestPatrocinio::test_(autor|pago|...)'`): 6 failures (titulo vazio para o autor; `restrito()` false; derivada '0'). GREEN: `--filter TestPatrocinio` OK (57 tests).
- TestTrava, RED: `Class "MaisBlog\Agenda\Comunidade\Limite" not found` (10 errors). GREEN: OK (10 tests, 46 assertions).
- TestEmails, RED: 16 tests failing (class `Emails` ausente). GREEN: OK (16 tests, 71 assertions) after fixing test expectations (admin padrao id 1 tambem cura; display name; captura duplicada).

## Efeito B3 em testes existentes (decisao do dono)
Dois testes de `TestGuarda` (`test_pendente_da_comunidade_salvo_com_erro_continua_pendente`, `test_rascunho_pago_da_comunidade_salvo_pelo_curador` renomeado `..._salvo_pelo_dono`) salvavam um evento PAGO da comunidade como curador comum; com B3 o curador nao edita mais esse evento. Agora rodam como dono (helper `como_dono()`); a asserção de que o curador nao ve/edita esta em `TestPatrocinio::test_pago_de_organizador_e_restrito_sem_pedido_de_patrocinio`.

## Mutation checks (cada um revertido; todos falharam o teste certo)
fonte sem gratuito/origem (3 falhas) · sem B3 (5 falhas Patrocinio, 1 Emails) · autor nao ve titulo · sem RELEASE_LOCK · Limite fora da Trava · IP por X-Forwarded-For · chave com IP cru · filtro fura restrito · cap de papel conta como dono · assunto sem strip · titulo por `get_the_title` (2 falhas) · paragrafo sem esc_html (3) · sem Content-Type.
Nota: remover a regex de CR/LF/virgula do destino NAO falha nenhum teste porque `is_email()` ja recusa esses enderecos (defesa em profundidade redundante; o teste de destino com quebra passa pelos dois).

## Self-review / concerns
- `get_users(['capability'=>...])` exige WP >= 5.9. Admin padrao e editores recebem aviso de nao restrito (C6, como no plano).
- `Limite` usa janela fixa a partir do primeiro consumo; teste de reabertura usa `sleep(2)`. `test_trava_ocupada_de_verdade` usa uma 2a conexao mysqli (espera 5 s? nao: GET_LOCK ja esta preso, a espera real de 5 s ocorre: ~5 s a mais no TestTrava).
- Producao: IP real atras do firewall da Hostinger precisa do filtro `agenda_maisblog_ip` (Plano 3).
- Imagem de capa no e-mail usa `get_the_post_thumbnail_url` (anexo privado ate aprovar pode nao carregar; Task 9/C2 define o anexo).

## Click-through
Nenhum (sem UI). Conferir visualmente um e-mail real no Plano 3.

---

# Fix round 1 (review Opus)

## Important 1: curador nao torna pago evento da comunidade (B3)
- `EventoDados::validar`: a regra do pago agora so e dispensada com `$ctx['envio'] === true` (estrito; documentado; so o futuro `Envio` da Task 11 passa). `origem` sozinha nao dispensa mais. `Guarda::contexto_validacao` e o ctx da regra 4 nao passam `envio`.
- `Admin/EventoMetabox` (ramo rascunho/pendente): removida a isencao por origem organizador; so o dono grava pago.
- Regra 4 da Guarda (evento no ar) ja chama `validar`: recusa com o erro do pago e restaura o evento (nada gravado).
- RED (`--filter TestGuarda`): 3 falhas (gratuito virou '' em publicado e pendente; `validar` devolveu true sem `envio`). GREEN: TestGuarda OK.
- Testes novos: `test_curador_nao_torna_pago_evento_publicado_da_comunidade`, `..._pendente_da_comunidade`, `test_dono_torna_pago_evento_publicado_da_comunidade`, `test_validar_so_dispensa_o_pago_com_o_contexto_envio` (aceita com `envio => true`; recusa sem, com 'true', 1 e so origem). Curador criando pago continua exigindo patrocinio (testes antigos).
- Comentario enganoso de TestGuarda (~203) reescrito.
- Mutacoes: validar isentando origem => 2 falhas; metabox isentando origem => 1 falha.
- `Fabrica::evento` agora grava `_agenda_gratuito` explicito (true por padrao). Testes ajustados de proposito: `TestEventoDados::test_validar_pago_origem_organizador_ok` => `test_validar_pago_com_contexto_envio_ok` (usa `envio => true` + afirma que origem sozinha e recusada); `TestEventoMetabox::test_rascunho_pago_sem_cap_nao_e_armazenado` (espera '1', o gratuito da Fabrica, em vez de meta ausente); `TestConsulta::test_filtro_cidade_categoria_preco` (evento `$c` agora `gratuito => false` explicito); `TestPublico::test_filtros_sobrevivem_a_paginacao_e_abas_de_cidade` (eventos `gratuito => false` explicito, o filtro e preco=pago). TestGuarda e TestPatrocinio nao precisaram de mais ajustes.

## Important 2: Limite le o contador fresco
- `Limite::ler` le a linha de opcao direto por `$wpdb` (ou `wp_cache_get(..., force)` com cache externo); `gravar` escreve por `$wpdb` (formato de transiente, limpeza de expirados do nucleo continua valendo) e apaga as copias de `options`, `notoptions` e `alloptions`. `disponivel` tambem le fresco. Semantica de TTL mantida (campo `ate`, linha `_transient_timeout_`).
- RED: 2 falhas (`consumir` true com cache velho; true apos "ausente" cacheado). GREEN: TestTrava OK (13 testes).
- Testes: `test_consumir_le_o_contador_fresco_mesmo_com_cache_velho`, `test_consumir_enxerga_contador_criado_por_outra_requisicao_apos_ausente_em_cache`; reabertura da janela e `disponivel` sem consumir continuam cobertos.
- Mutacao (ler via `get_option`) => 2 falhas.

## Important 3: lembrete nao vaza restrito
- `Emails::lembrete` resolve o usuario por e-mail; descarta IDs que ele nao pode ver (`Patrocinio::pode_ver`); sem usuario, so nao restritos; sem item visivel retorna false e nao envia.
- Teste antigo substituido por `test_lembrete_omite_restrito_para_nao_dono_e_lista_para_o_dono` + `test_lembrete_sem_itens_visiveis_nao_envia`. RED: falhas confirmadas antes do fix. Mutacoes: sem filtro de visibilidade => 2 falhas; vazio envia => 1 falha.

## Minors
- (a) `Trava`: o filtro so NEGA (`$no_banco && apply_filters(..., true)`); teste `test_filtro_so_nega_nunca_concede` (mutacao revertendo => falha). Docblock sobre aninhamento (MySQL 5.7+/MariaDB 10.0.2+; mesma chave e segura).
- (b) `Emails::botao()` normaliza (texto e url obrigatorios, senao descarta); teste `test_botao_incompleto_e_descartado_sem_aviso` (mutacao => erro de chave indefinida).

## Execucao
Classes focadas verdes (115 + 62 testes); suite completa verde (resultado no commit de fix).
Suite completa: OK (374 tests, 1856 assertions).
