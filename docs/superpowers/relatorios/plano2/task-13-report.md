# Task 13 - Curadoria na lista nativa (Aprovar / Rejeitar)

## O que foi feito
- `includes/Curadoria.php`: `situacao()`, `aprovar()`, `rejeitar()`. Tudo dentro de `Trava::executar('evento_<id>')`. Ordem: existe e e evento -> `agenda_curar` (ator 0 nunca e "sistema") -> `Patrocinio::pode_ver` (falha = `agenda_nao_encontrado`) -> status `pending` ("Ja aprovado/rejeitado por X em d/m/Y H:i." so depois do pode_ver) -> versao (`hash_equals`). Aprovar: validar -> regenerar datas (excecao = `agenda_ocorrencias`, mensagem fixa) -> `Locais::aprovar_pendente` (trata `agenda_sem_local`/`agenda_sem_permissao`) -> publica em `Guarda::publicando_validado` -> metas/`_agenda_decisao` -> `Upload::publicar` -> `liberar` (so dono) -> log. Conteudo-mudou e e-mail saem depois da trava, em try/catch (so a classe da excecao vai ao error_log). E-mail so se a origem for organizador.
- `includes/Admin/ListaPendentes.php`: submenu "Pendentes (n)" + tela oculta `agenda-rejeitar` (removida do menu em `admin_head`), colunas, ordenacao por envio (meta_query OR EXISTS/NOT EXISTS + desempate por data), acoes de linha, handlers `admin_post_agenda_aprovar` (GET) e `admin_post_agenda_rejeitar` (POST). Nonce por acao e por evento, depois capability, antes de qualquer mudanca. Redirect sempre fixo (lista; ou a tela de rejeitar so quando falta o motivo).
- `includes/Admin/RejeitarVista.php`: formulario (motivo required, maxlength 1000, versao oculta, nonce); restrito/inexistente/nao-equipe = mesmo HTML "Item nao encontrado.".
- `Tipos.php` (`_agenda_decisao` array sanitizado), `Guarda.php` (texto "...aprovados pela lista de Pendentes."), `EventoMetaboxVista.php` ("Enviado pela comunidade por X em d/m/Y H:i", so curador; o local atual ja estava no select - agora com teste), `Plugin.php`.

## Decisoes / desvios
- Coluna "Cidade": a taxonomia ja cria a coluna nativa `taxonomy-agenda_cidade` (Cidades); renomeada para "Cidade" em vez de duplicar.
- "Aprovar e liberar" so aparece ao dono quando o evento tem `_agenda_pediu_patrocinio` (liberar so dispensa esse pedido; evento pago B3 continua restrito).
- Curador pode aprovar o proprio envio (brief nao proibe); evento de origem curador em `pending` nao manda e-mail.
- Rejeitar sem motivo volta para a tela de rejeitar (com aviso); demais erros voltam a lista.
- Defesa em profundidade sem teste que a derrube: `e_dono` no `liberar` e `$ator <= 0` (inalcancaveis, pois `pode_ver`/`user_can` barram antes).

## TDD
RED: `--filter 'TestCuradoria|TestListaPendentes|TestGuarda'` -> 46 errors (classes inexistentes) + 6 failures (texto da Guarda, acoes, ordem, colunas, metabox origem).
GREEN: mesmo filtro + TestEventoMetabox -> OK (129 tests, 588 assertions).
Mutacoes (todas revertidas, cada uma derrubou o teste esperado): pode_ver, versao, status pendente, curar, trava, motivo sem sanitizar, catch Throwable, nonce dos handlers, cap dos handlers, nonce sem id do evento, Upload::publicar, acoes sem pode_ver, sem NOT EXISTS, redirect aberto.
Suite completa: ver resposta final.

## Click-through necessario no wp-admin real
1. Lista Eventos > Pendentes: submenu "Pendentes (n)", colunas Organizador / Enviado em / Cidade, ordem mais antigo primeiro.
2. Aprovar (link na linha): aviso de sucesso, evento no ar, imagens visiveis, e-mail ao organizador, e-mail com botao que so abre.
3. Rejeitar: URL `edit.php?post_type=agenda_evento&page=agenda-rejeitar&evento=ID` abre (a tela some do menu mas a URL funciona), motivo obrigatorio, e-mail com o motivo.
4. Duas abas: aprovar em uma e em outra clicar Aprovar/Rejeitar ("Ja aprovado por ...").
5. Evento restrito (patrocinio ou pago da comunidade) invisivel para curador comum (lista, contagem, URL da tela de rejeitar, post.php); dono ve e usa "Aprovar e liberar".
6. Metabox do evento da comunidade: origem/quem enviou; local novo aparece no select como "(novo - aguardando aprovacao)".

---

## Rodada de correcao 1 (revisao Opus)

### Important 1 - fila nunca ordenada por envio no wp-admin real
Causa: `wp_edit_posts_query()` poe `orderby=modified`/`order=ASC` na visao pending antes do `pre_get_posts`; o hook saia cedo. Correcao: a decisao "o curador escolheu uma ordem" agora vem de `$_GET['orderby']`; sem ela, `posts_orderby` (so para a consulta marcada) ordena por `COALESCE(MIN(_agenda_enviado_em), post_date) ASC, post_date ASC, ID ASC` (subconsulta correlacionada: sem meta_query, evento sem a meta continua aparecendo e a ordem nunca depende de outra meta - Minor 6). Os testes passam a chamar o `wp_edit_posts_query()` real (inclusive com um curador editando o mais antigo antes) e ha teste de `?orderby=title` respeitado.
RED: `test_pendentes_ordenados_por_envio_e_sem_meta_aparece` e `test_eventos_sem_a_meta_tem_ordem_deterministica` falharam (ordem por modificacao). GREEN: TestListaPendentes OK (29).
Mutacoes: voltar a olhar `$q->get('orderby')` derruba os 2 testes; ignorar o `$_GET['orderby']` derruba `test_ordem_escolhida_pelo_curador_e_respeitada`.

### Important 2 - aprovacao publicava/re-pai de qualquer upload referenciado
Correcao: `Upload::estranhos($evento, $ids)` (upload da comunidade cujo pai nao e o evento e que nao e solto do mesmo autor do evento) e `Upload::publicar` so toca nos que nao sao estranhos (protege todo chamador). `Curadoria::aprovar` recusa com `agenda_imagem_alheia` ("A imagem do evento nao pertence a este envio.") depois de validar e ANTES de datas/local/publicacao: nada muda. O dono nao tem excecao.
RED: capa alheia aprovada (true em vez de WP_Error), `Upload::publicar` publicava o anexo alheio. Testes: capa alheia, galeria mista (capa propria continua privada), dono tambem recusado, anexo solto do proprio autor publicado, `Upload::publicar` direto.
Mutacoes: sem `estranhos` na aprovacao (3 testes caem); `publicar` sem o `array_diff` (1 teste cai).

### Minors
1. Motivo gravado com `wp_slash` (barra invertida e aspas voltam iguais; log e e-mail intactos). Mutacao sem wp_slash: teste cai.
2. Fase pos-publicacao guardada passo a passo (metas, `Upload::publicar`, liberar, log `aprovado`); `conteudo_mudou` e e-mail ja eram guardados. A publicacao e o local formam um bloco: excecao/gancho na publicacao e `Throwable` capturado; se o evento nao for ao ar, o local aprovado so para esta publicacao volta a `pending` (rollback) e o erro `agenda_publicar` e devolvido (log local_aprovado ja gravado permanece; documentado). Mutacoes: sem guarda no `Upload::publicar` (teste de excecao no anexo, com contador provando que o gancho disparou) e sem rollback do local: ambos caem.
3. `Curadoria::organizador_avisado()` (flag da ultima chamada, zerada a cada decisao): os avisos so dizem "avisado por e-mail" quando `wp_mail` devolveu true. Mutacao "sempre true": cai.
4. Motivo > 1000 caracteres: "O motivo pode ter no maximo 1000 caracteres." (mesmo codigo `agenda_motivo`). `maxlength=1000` do HTML mantido: o navegador conta em unidades UTF-16 e o servidor em caracteres, entao o navegador e sempre igual ou mais restrito (nunca aceita o que o servidor recusaria por tamanho).
8. `error_log` restaurado em `try/finally` (helper `com_log_de_erro`) nos dois testes de gancho.

### Registrado para o Plano 3 (nao implementado)
- `wp_ajax_set_post_thumbnail` do nucleo checa `edit_post` so no EVENTO e devolve o HTML do anexo a um curador sem capacidade sobre o anexo (vaza miniatura/dados do anexo alheio): entrar na lista de endurecimento do Plano 3. (A aprovacao ja nao publica o anexo alheio.)
- Minor 5: `EventoDados::versao` nao muda com Quick Edit nem com troca so de capa (o AJAX nao incrementa `_agenda_revisao`): um link de lista velho ainda aprova essas mudancas. Incluir hash de `_thumbnail_id`/titulo/conteudo na versao.
- Checagens de `liberar` (`e_dono`) e `ator <= 0` continuam inalcancaveis (defesa em profundidade).
