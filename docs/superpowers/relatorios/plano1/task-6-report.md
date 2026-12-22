# Task 6 report - Log e metabox do evento

Status: DONE_WITH_CONCERNS

## Implementacao
- includes/Log.php: registrar / da_entidade (created_at DESC, id DESC; dados decodificado).
- includes/Admin/EventoMetabox.php (salvar, hooks, cancelamentos admin-post, aviso por transient), EventoMetaboxVista.php (markup, separado por passar de 400 linhas), EventoRegraCampos.php (editor da regra + normalizar com cast para int).
- assets/admin.js (alterna secoes da regra; confirm() e POST para admin-post.php), enfileirado so em post.php/post-new.php do agenda_evento.
- Plugin::iniciar chama Admin\EventoMetabox::iniciar(). Tipos nao precisou mudar (supports ja tem title/editor/thumbnail).
- Editor de blocos desligado para agenda_evento; editor classico sem TinyMCE/quicktags/midia; descricao passa por wp_strip_all_tags no salvar.
- Rascunho (draft/pending) via formulario: grava campos sem validar; so "publish" valida. Erro: volta a draft (sem recursao), transient + admin notice.
- sincronizar roda ANTES de gravar meta; excecoes viram WP_Error. Log "editado" compara com snapshot (_agenda_estado_log) para detectar titulo/descricao anteriores.

## TDD
RED: `phpunit --filter 'TestLog|TestEventoMetabox'` -> Tests: 20, Errors: 20 (Class MaisBlog\Agenda\Log / Admin\EventoMetabox not found).
GREEN: mesmo comando -> OK (20 tests, 82 assertions). Suite completa: OK (80 tests, 281 assertions).
Testes extras alem dos pedidos: local obrigatorio, descricao texto puro, cancelar serie, save sem nonce, save pelo hook (erro vira aviso / sucesso), falha preserva ocorrencias.

## Self-review
Nonce+cap em todo handler (save_post e os 2 admin-post); toda saida escapada; sem campos de patrocinio; sem excecao nao capturada no save; `agenda_patrocinio` so via user_can.

## Precisa de clique humano
Dialogo confirm() e POST real para admin-post.php; aparencia do metabox e do toggle de secoes; fluxo Publicar com erro (aviso + volta a rascunho) no navegador; capa pelo box padrao de imagem destacada.

## Concerns
- Isolamento de testes: apos TestConsulta as cidades fixas somem do banco de teste (causa nao investigada, fora da Task 6); meu TestEventoMetabox chama Instalador::ativar() no set_up para contornar.
- Em teste a capa e definida via update_post_meta (set_post_thumbnail exige arquivo real).
- `gratuito` ausente no payload = gratuito (o form sempre envia o radio).
- Datas avulsas: 10 linhas no formulario (motor aceita ate 20).

## Fix round 1 (review opus)
- Critical 1: salvar() ok grava `_agenda_validado`; erro apaga. Caminho de rascunho em ao_salvar_post apaga `_agenda_validado`, recusa pago sem `agenda_patrocinio` (nao armazena, aviso, continua draft) e `future` agora valida como `publish`. Rede: `transition_post_status` (EventoMetabox::guardar_transicao) - em is_admin()/cron, ida para publish/future sem `_agenda_validado` e sem ser o POST do formulario completo (nonce valido + curador, pois save_post valida em seguida) volta para draft + aviso. Quick Edit (`post_row_actions`) e edicao em massa removidos.
- Important 2: gratuito limpa preco e link_ingresso; `gratuito` ausente = pago (fail closed).
- Important 3: tests/AgendaTestCase.php (set_up semeia via Instalador::ativar(), idempotente, dentro da transacao); TestConsulta/Ocorrencias/Tipos/Log/EventoMetabox/Instalador estendem; workaround removido. Causa: tear_down_after_class -> _delete_all_data apaga os termos apos cada classe.
- Important 4: test_agenda_curar_isolado_no_save_e_nos_cancelamentos (usuario com edit_post e sem agenda_curar). Removendo temporariamente as checagens de agenda_curar o teste FALHOU (Tests: 1, Failures: 1); restaurado.
- Important 5: test_nao_cancela_ocorrencia_de_outro_evento.
- Novos testes: rascunho_pago_sem_cap, publicar_via_transicao (admin e cron), publicar_apos_salvar_validado, publicar_pelo_formulario_completo, agendado_future, quick_edit_removido, gratuito_limpa_preco_e_link, gratuito_ausente_conta_como_pago.
- Saidas: `--filter TestConsulta` OK (15 tests, 59 assertions); `--filter TestEventoMetabox` OK (30 tests, 114 assertions); suite completa OK (91 tests, 320 assertions).

## Fix round 2 (XML-RPC / canais externos)
- Hook real do core (grep em wp-includes/class-wp-xmlrpc-server.php:1500): `apply_filters( 'xmlrpc_allow_post_type_writes', $allowed, $post_type )`. Plugin::iniciar liga `Tipos::bloquear_xmlrpc` (false para agenda_evento e agenda_local; demais tipos intactos).
- Toda meta registrada em Tipos::registrar_meta agora tem `auth_callback => '__return_false'` (sanitize mantido); o plugin grava via update_post_meta em PHP, sem passar por auth_callback.
- `EventoMetabox::contexto_externo()` = is_admin || cron || XMLRPC_REQUEST || REST_REQUEST, filtravel por `agenda_maisblog_contexto_externo`; a guarda de transicao usa isso.
- Testes (RED antes: Tests: 3, Errors: 1, Failures: 2): test_meta_nao_e_gravavel_por_canais_externos (TestTipos; edit/add/delete_post_meta falsos para todas as `_agenda_*` de evento e local), test_guard_atua_em_contexto_xmlrpc, test_xmlrpc_writes_desativados.
- GREEN: `--filter TestEventoMetabox` OK (32 tests, 120 assertions); `--filter TestTipos` OK (13 tests, 127 assertions); suite completa OK (94 tests, 405 assertions).
- Observacao de teste: o WP_UnitTestCase desregistra as meta keys ao fim de cada teste, entao o teste de meta chama `Tipos::registrar()` no inicio (comentado). Nos demais testes a meta pode nao estar registrada (sanitizadores/auth) depois do primeiro teste de cada processo - vale uma base que re-registre no set_up (nao feito, fora do escopo).
- Registrado, nao implementado: (a) a guarda roda em transition_post_status, depois que outros listeners dessa acao podem ter rodado; considerar `wp_insert_post_data` num plano futuro. (b) Os handlers de aprovacao do Plano 2 vao precisar de um bypass escopado da guarda (ex.: flag estatica/filtro ligado so durante a aprovacao, ja passando por validacao).
