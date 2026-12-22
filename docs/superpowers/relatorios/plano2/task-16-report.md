# Task 16 (MVP reduzido) - Relatorio

## O que foi construido
- `includes/Lembretes.php`: `Lembretes::enviar(\DateTimeImmutable $agora): int`. Pendentes cujo `_agenda_enviado_em` (ou `post_date`, se ausente) e anterior a `agora - 2 dias`; um e-mail consolidado por destinatario de `Emails::curadores()`. Os candidatos incluem restritos e `Emails::lembrete` descarta o que o destinatario nao pode ver (restrito so para o dono; nunca conta restrito para nao dono). Uma vez por dia (option `agenda_maisblog_lembrete_dia` = `Y-m-d`, gravada ANTES do envio para nunca duplicar).
- `includes/Cron.php`: `Cron::lote()` (filtro `agenda_maisblog_cron_lote`) nos 3 usos de `LOTE`; `rodar()` agora roda 4 rotinas isoladas, cada uma em `try/catch` proprio: `executar`, `Lembretes::enviar`, `limpar_contas_pre_criadas`, `limpar_uploads_orfaos`. Constante `LOTE_LIMPEZA = 50`, filtro `agenda_maisblog_limpeza_lote`.
  - Contas: so `agenda_pre_criado` sem `agenda_confirmado_em`, sem nenhum post, com mais de 7 dias e que sejam apenas organizador (`Organizador::e_so_organizador`); `wp_delete_user`; log `conta_pre_criada_apagada` (so ID).
  - Uploads: `_agenda_upload` sem evento (`post_parent` 0, ou pai inexistente) ha mais de 7 dias, ou com pai `agenda_evento` em `agenda_rejeitado`/`trash` com `post_modified` > 7 dias; `Upload::descartar`. Lotes de 50 com cursor por ID, idempotente.
- `includes/Privacidade.php` (registrada em `Plugin::iniciar`, chave `agenda-maisblog`): exportador paginado (50/pagina, filtro `agenda_maisblog_privacidade_por_pagina`) com dados da conta (nome, e-mail, `agenda_*`), eventos do autor e eventos cujo `_agenda_enviado_por_contato` e igual ao e-mail (nome/contato). Titulo de evento restrito so aparece para quem `Patrocinio::pode_ver`; senao "Evento #id". Apagador: limpa `agenda_whatsapp/cidade/voce_e/optin/optin_em`, mantem `agenda_privacidade_em` (`items_retained` + mensagem), apaga `_agenda_enviado_por_*` e a copia no snapshot `_agenda_estado_log` (em lotes; `done` so quando acaba). Eventos e conta permanecem.
- `Curadoria::rejeitar_travado`: o log de `rejeitado` guarda so `motivo_tamanho` (o texto fica na meta `_agenda_motivo_rejeicao`). TestCuradoria atualizado (2 asserts).
- Fora (adiado, como mandado): purga de contas inativas 24 meses e apagamento de terceiros 12 meses apos a ultima data. Nenhum codigo de `_agenda_pedidos_alteracao`.

## TDD
- RED: `--filter 'TestLembretes|TestPrivacidade'` antes da implementacao: 20 testes, 18 erros (classes inexistentes) + 2 falhas, entre elas `agenda_log (rejeitado) contem "<email do organizador>"` (o texto do motivo estava no log).
- GREEN: `--filter 'TestLembretes|TestPrivacidade|TestCron|TestCuradoria'` -> `OK (84 tests, 476 assertions)`; depois dos acrescimos de teste, suite completa: `OK (764 tests, 4448 assertions)` (736 anteriores + 28 novos).
- Testes novos: TestLembretes (10), TestPrivacidade (10), TestCron (+9: lote, limpezas, rodar). `test_processa_em_lotes` agora usa lote 5 com 12 eventos e espia as consultas SQL (nenhuma pode usar LIMIT 500).

## Mutacoes (cada uma aplicada, vista falhar e revertida; nada commitado)
| Protecao | Mutacao | Resultado |
|---|---|---|
| lote na consulta / no laco | `self::LOTE` no lugar de `lote()` | falha (2x) |
| uma vez por dia | remove a checagem da option | falha |
| 2 dias | `DIAS = 0` | falha (`reenviado_recente`) |
| `_agenda_enviado_em` | ignora a meta | falha |
| so `pending` | status amplo | falha |
| `agenda_confirmado_em` | ignorado | falha |
| sem posts | removido | falha |
| marca `agenda_pre_criado` | ignorada | falha (organizador antigo sem marca, adicionado ao teste) |
| `e_so_organizador` | removido | falha |
| orfao so apos 7 dias | sem data | falha |
| rejeitado/lixeira | so lixeira | falha |
| rejeitado ha > 7 dias | sem data | falha |
| lote de limpeza | fixo 500 | falha |
| `rodar` sem uploads / sem lembrete | linha removida | falha (2x) |
| titulo de restrito | `pode_ver` -> true | falha |
| copia no snapshot | nao limpa | falha |
| prova do aceite | tambem apagada | falha |
| log do motivo | texto volta ao log | falha (`TestCuradoria` e fluxo completo) |
| `meta_key = _agenda_upload` na consulta de uploads | invertida | NAO falha: a segunda camada (`Upload::so_uploads`, usada por `descartar`) ainda protege a midia comum. Defesa em profundidade; anotado, sem teste extra. |
| filtro por e-mail na busca de terceiros (exportador) | quebrava o SQL (mutacao mal formada, sem saida do phpunit) | inconclusiva; a protecao e coberta por `test_exporta_organizador_e_terceiro` (nao exporta terceiro alheio). |

## Decisoes e concerns
1. **Evento "cancelado"**: o brief pede apagar uploads de eventos cancelados ha > 7 dias. No plugin "cancelado" e a meta `_agenda_cancelado` num evento que continua `publish` (e publico); apagar a capa dele quebraria a pagina. Implementei so rejeitado e lixeira, e deixei cancelado de fora de proposito. Se o dono quiser, e uma condicao a mais (por exemplo, cancelado E encerrado).
2. **Reenvio apos 7 dias**: se o organizador reenviar um evento rejeitado ha mais de 7 dias, a capa/galeria ja foram apagadas; o `Envio` precisa exigir nova capa (ja valida `agenda_sem_capa`), a tela deveria avisar. Nao verificado na UI.
3. **Nome do titular**: o apagador segue o brief (nao apaga `first_name`/`display_name` da conta, que o nucleo nao trata). A conta fica identificavel por nome+e-mail. Decisao do dono: se quiser, apagar tambem `first_name` e trocar `display_name`.
4. `Limpeza` ficou dentro de `Cron.php` (~270 linhas, abaixo do limite); nenhum arquivo novo alem dos do brief.
5. Hygiene: TestCron nao captura e-mail; `Cron::rodar()` ali nao tem pendentes antigos, entao nao ha `wp_mail` real.
6. Ambiente: nesta sessao o wp-env ficou muito lento (cada execucao de phpunit levava dezenas de minutos ate eu "cutucar" o container com `docker exec`); nao e problema de codigo.

## Lista de clique humano (wp-admin, wp-env em http://localhost:8888)
1. Ferramentas > Exportar dados pessoais: pedir para o e-mail de um organizador de teste; baixar o ZIP e conferir: nome, e-mail, WhatsApp, cidade, "voce e", aceite, eventos dele; nenhum dado de outra pessoa.
2. O mesmo para o e-mail de um terceiro cadastrado por curador (evento com "enviado por"): deve sair nome/contato e o evento (restrito aparece como "Evento #id" se voce nao for o dono).
3. Ferramentas > Apagar dados pessoais para os mesmos e-mails: mensagem "A data do aceite ... foi mantida"; conferir no perfil do usuario que WhatsApp/cidade sumiram, no evento que nome/contato do terceiro sumiram, e que os eventos e a conta continuam.
4. Rejeitar um evento com motivo livre contendo um e-mail; conferir em `agenda_log` (tabela) que so ha `{"motivo_tamanho": N}`; o e-mail ao organizador continua com o motivo completo.
5. Lembrete: com um pendente de mais de 2 dias, `npx wp-env run cli wp cron event run agenda_maisblog_diario` e ver o e-mail (use o mu-plugin local de log de `wp_mail`); rodar de novo no mesmo dia: nenhum e-mail novo.

## Notas de go-live (cron)
- O WP-Cron so dispara com visitas. Em producao, desativar `DISABLE_WP_CRON` no `wp-config` e agendar um cron do sistema (`wp cron event run --due-now` ou `curl` no `wp-cron.php`) ao menos de hora em hora, para o evento diario das 03:00 rodar mesmo sem trafego.
- A rotina diaria agora tambem envia e-mail (lembrete): conferir SMTP/entregabilidade e a lista de curadores (`agenda_curar`) antes de ligar; o lembrete sai no primeiro disparo do dia depois das 03:00.
- Limpezas apagam de verdade (contas pre-criadas ha 7 dias; uploads soltos/rejeitados ha 7 dias): conferir no primeiro dia o `agenda_log` (`conta_pre_criada_apagada`) e o `error_log` (linhas "falha na rotina diaria").
- Pendencias com prazo (antes de 12 meses do lancamento): aviso/exclusao de contas inativas ha 24 meses e apagamento de `enviado_por_*` 12 meses apos a ultima data do evento.
- Filtros uteis: `agenda_maisblog_cron_lote`, `agenda_maisblog_limpeza_lote`, `agenda_maisblog_privacidade_por_pagina`.

---

## Rodada de correcao 1 (revisao Opus)

### Important 1 - limpeza de uploads apagava imagem de evento aprovado na lixeira
- Causa: ramo 3 (`e.post_status IN ('agenda_rejeitado','trash')`) alcancava anexos `inherit` de um evento aprovado que o curador mandou para a lixeira; 7 dias depois capa e galeria sumiam e restaurar trazia evento quebrado.
- Correcao em `Cron::limpar_uploads_orfaos`: (a) `a.post_status = 'private'` em TODOS os ramos (so upload nunca aprovado; `Upload::publicar` os torna `inherit`); (b) pula anexo usado como `_thumbnail_id`/`_agenda_galeria` de qualquer outro post, via novo `Upload::em_uso( $id, $exceto )` (a consulta foi extraida de `Envio::substituidas`, que agora usa o helper); (c) poda os IDs apagados de `_agenda_galeria` (e `_thumbnail_id`) do evento pai, para o reenvio nao referenciar anexo apagado.
- Testes (RED visto antes da correcao): `test_upload_aprovado_de_evento_na_lixeira_sobrevive_e_restaurar_mantem_a_capa`, `test_upload_nunca_aprovado_de_rejeitado_e_apagado_e_a_galeria_do_evento_e_podada`, `test_upload_usado_como_destaque_de_outro_post_sobrevive`.

### Important 2 - exportador sem teste do filtro de terceiros
- `test_exporta_organizador_e_terceiro` agora cria o evento do outro terceiro como `pending` e afirma que titulo, `#id` e o item `agenda-evento-<id>` NAO saem. Defesa extra no laco: `if ( ! $autor && ! $contato ) continue;`.

### Minors feitos
1. Corrida na purga de contas: antes de `wp_delete_user` reconfere `agenda_confirmado_em` e `SELECT 1 FROM posts WHERE post_author LIMIT 1`; seam `do_action( 'agenda_maisblog_limpeza_antes_de_apagar_conta', $id )` usado no teste `test_conta_que_confirmou_entre_a_consulta_e_o_delete_nao_e_apagada` (cobre as duas condicoes).
2. "Uma vez por dia" atomico: `Lembretes::reivindicar( $dia )` com `UPDATE ... WHERE option_value <> dia` / `INSERT IGNORE` e checagem de linhas afetadas; teste com leitura obsoleta (`pre_option_` filter) e cache limpo: o segundo reivindicador perde.
4. `error_log` da rotina diaria so com classe e `arquivo:linha` (sem `getMessage()`); `test_rodar_nao_propaga_excecao` agora afirma que a mensagem NAO aparece.
5. O titulo do evento do proprio titular (autor ou contato) sai sempre, mesmo restrito (B3); teste `test_exportador_mostra_o_titulo_do_proprio_evento_do_titular_mesmo_restrito` (exportado por curador nao dono). Removido o `Patrocinio::pode_ver` do exportador (o evento de OUTRA pessoa nunca entra mais).
6. Mensagem do apagador: "A conta (nome e e-mail) permanece. Para eliminacao completa, exclua o usuario em Usuarios, atribuindo os eventos a outro usuario." (`test_apagador_avisa_que_a_conta_permanece`).
7. Poda de `_agenda_galeria`/`_thumbnail_id` (ver Important 1).

### Limites LGPD (registrados)
- Os apagadores do nucleo cobrem so comentarios: `user_email`, `first_name` e `display_name` da conta permanecem apos o pedido.
- Texto livre nao e coberto: `_agenda_motivo_rejeicao` e as descricoes dos eventos podem conter dado pessoal.
- Terceiros identificados so por telefone/WhatsApp nao sao alcancaveis pelas ferramentas do nucleo, que buscam por e-mail.
- Pendente com prazo: purga de contas inativas (24 meses) e apagamento de `enviado_por_*` (12 meses apos a ultima data).

### Registrado, nao implementado
- `Lembretes::candidatos` usa `LIMIT 200` antes do filtro por destinatario (e a ordem por `post_date`): com fila enorme de restritos o dono poderia ver so parte; revisar se a fila passar de centenas.
- `test_limpeza_nao_toca_midia_comum` nao distingue qual camada (consulta ou `Upload::so_uploads`) protegeu a midia; um spy nos IDs passados a `descartar` mataria a mutacao sobrevivente.
- O teste de privacidade do log monta a entrada de edicao do curador a mao (nao passa pelo salvamento real do metabox) e nao cobre cancelar/lixeira.
- Nota de go-live: `define( 'DISABLE_WP_CRON', true )` E um cron de sistema chamando `wp cron event run --due-now` (ou `wp-cron.php`).
- A constante `_agenda_estado_log` aparece duplicada (`EventoMetabox::SNAPSHOT` e `Privacidade::SNAPSHOT`): expor uma so.
- O export mostra o slug cru do status (`pending`, `publish`...).

### Evidencia da rodada 1
- RED (antes das correcoes): `--filter 'TestCron|TestLembretes|TestPrivacidade'` -> `Tests: 51, Errors: 1 (Lembretes::reivindicar inexistente), Failures: 7` (rodar_nao_propaga_excecao, 4 de TestCron, 2 de TestPrivacidade).
- GREEN focado: `OK (51 tests, 286 assertions)`. Suite completa: `OK (770 tests, 4472 assertions)`.
- Mutacoes (todas falham o teste visado; nada commitado): sem `post_status='private'` -> `test_upload_aprovado_de_evento_na_lixeira...`; sem `em_uso` -> `test_upload_usado_como_destaque...`; exportador sem filtro `meta_value` E sem a guarda `! $autor && ! $contato` -> `test_exporta_organizador_e_terceiro` e `test_exporta_terceiro_sem_conta` (a mutacao agora e SQL valido: `( meta_value = %s OR 1 = 1 )`); reivindicar nao atomico (get_option/update_option) -> `test_dia_e_reivindicado_atomicamente...` (o teste foi corrigido: `pre_option_` retornando `false` nao simula leitura obsoleta, o WP ignora; agora devolve o dia anterior); sem rechecagem de confirmacao e sem rechecagem de posts -> `test_conta_que_confirmou_entre...` (2 mutacoes); sem poda da galeria -> `test_upload_nunca_aprovado...`; `getMessage()` de volta no log -> `test_rodar_nao_propaga_excecao`.
- Observacao: as duas protecoes do exportador (filtro SQL e guarda no laco) se cobrem mutuamente; so a mutacao dupla derruba o teste (defesa em profundidade).
