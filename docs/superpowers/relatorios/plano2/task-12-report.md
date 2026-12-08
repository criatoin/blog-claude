# Task 12 report — Tela de envio (formulário público, MVP)

## O que foi construído
- `includes/Comunidade/EnvioTela.php`: `tratar_post()` (gancho `agenda_maisblog_post_enviar`), `render()` (`agenda_maisblog_render_enviar`) e `render_meus_eventos()` (só "em breve" + contato, sem lista).
  Ordem do POST: acesso (organizador/equipe, não bloqueado, perfil completo) → `?editar=` só via `Envio::pode_editar` → `Envio::requisicao_cabe` / corpo vazio ANTES do nonce → nonce `agenda_enviar` (`agenda_enviar_nonce`) → honeypot `agenda_url_extra` (tela de sucesso, nada criado, nenhuma cota gasta) → forma dos arquivos (capa obrigatória em evento novo, galeria ≤ 4) + `Envio::validar` (try/catch) → imagens só depois (cada arquivo gasta `Limite::consumir('img:'.$user, 30, DAY)` e passa por `Upload::da_requisicao`) → `Envio::enviar` (try/catch) → PRG para `Links::enviar(0, $id)` (`?enviado=<id>`).
  Limpeza: só `Envio::descartar_soltas` (nunca `Upload::descartar`), só do que a requisição criou e que não chegou ao `enviar`. `galeria_ids` omitido = mantém; `[]` (checkbox "Remover a galeria atual") = limpa; arquivos novos = substitui. Patrocínio ignorado na edição e mostrado `disabled`. Cidade do evento = cidade do local (existente: termo do local; novo: cidade digitada).
  Confirmação (`?enviado=`) só aparece para o próprio evento de origem organizador; senão cai no formulário. Edição inexistente e de outro: HTML idêntico "Evento não encontrado.".
- `includes/Vista/EnvioVista.php`: `render($valores,$erros,$evento_id)`, `confirmacao()`, `nao_encontrado()`, `indisponivel()`, `em_breve()`. `<select>` de locais publicados e não mesclados (id, nome, cidade; nunca rua/número/CEP; teto 500) + "Outro local" com todos os campos presentes no HTML (funciona sem JS). Editor da regra via `EventoRegraCampos::renderizar` (ob_start/impressão direta). Rótulos em todos os controles, `aria-describedby` + `role="alert"` nos erros, `multipart/form-data`, honeypot (`tabindex=-1`, `autocomplete=off`, `aria-hidden`, fora da tela por CSS).
- `includes/Comunidade/Contato.php`: `whatsapp()`, `email()`, `linha()` (texto), `linha_html()` (escapado; `wa.me` só com número válido, senão `mailto:`). Filtros `agenda_maisblog_contato_whatsapp` / `_email` (padrão: `admin_email`).
- `Emails::evento_recebido` e `Emails::aprovado` ganham `Contato::linha()`.
- `Links::enviar(int $editar = 0, int $enviado = 0)`; `Plugin::iniciar` liga `EnvioTela`; `Publico::enfileirar` carrega `assets/comunidade.js` só em `enviar` (melhoria opcional: alterna blocos da regra e esconde o local novo); CSS mínimo em `assets/agenda.css`.
- Honeypot: um único nome, `agenda_url_extra` (campo de topo do formulário). A tela o trata antes do `Envio`; o `Envio::e_robo` continua como defesa em profundidade.

## TDD / evidência
- Contato: RED rodado (`--filter TestContato`: 1 falha, o teste de e-mails) antes de alterar `Emails.php`; GREEN depois (22 testes com TestEmails). Ressalva honesta: `Contato.php` foi escrito antes do seu teste, então os 3 testes unitários dele nasceram verdes e foram validados por mutação.
- EnvioTela: os 40 testes foram escritos antes das classes (que não existiam); não rodei a classe isolada em RED antes de implementar. Prova substituta: 2 rodadas de mutação abaixo.
- GREEN: TestEnvioTela 40 OK; suíte completa 664 testes, 3888 asserções, OK (inclui ajuste em TestPaginasComunidade::test_render_tem_ponto_de_extensao, que presumia o miolo de enviar vazio, e limpeza de estilo enfileirado para não vazar a TestLoginSenha).

## Mutações (aplicadas e revertidas; nada commitado)
Mortas: tamanho antes do nonce, nonce, honeypot, acesso no render, cota de imagens, `pode_editar` no render, posse e origem da confirmação, validar-antes-das-imagens, limpeza após falha de upload e após exceção, cidade do local novo, capa obrigatória, limite de galeria (após reforçar o teste para checar que nenhuma cota foi gasta), escape em título/erro/aviso/descrição/campos do local novo/confirmação, locais pendentes e mesclados fora do `<select>`, patrocínio somente leitura, `tabindex` do honeypot, multipart, campo de nonce, `Contato` com WhatsApp inválido, linha de contato nos dois e-mails, enfileiramento do script só em `enviar`.
Sobreviventes (explicados):
- Acesso e `pode_editar` dentro de `tratar_post`: redundantes com `Envio::validar`/`permitido`, que recusam antes de qualquer imagem; a proteção continua (camadas), o teste do render e os asserts de "0 uploads/0 eventos" valem. Mantidos como cinto e suspensório.
- `descartar_soltas` trocado por `Upload::descartar` no ramo `WP_Error` do `enviar`: eu havia chamado de equivalente, o que estava ERRADO (corrigido na rodada 1, abaixo).
- `esc_url` no `mailto:` do `Contato`: e-mail já validado sem aspas/`<>`; equivalente.

## Arquivos
Novos: `includes/Comunidade/EnvioTela.php`, `includes/Comunidade/Contato.php`, `includes/Vista/EnvioVista.php`, `assets/comunidade.js`, `tests/TestEnvioTela.php`, `tests/TestContato.php`.
Alterados: `includes/Plugin.php`, `includes/Publico.php`, `includes/Comunidade/Links.php`, `includes/Emails.php`, `assets/agenda.css`.

## Precisa de clique em navegador real
1. Formulário no celular (rótulos, seletor de data/hora, tamanho dos campos, bloco "Outro local" aparecendo/escondendo com JS e visível sem JS).
2. Upload real de foto de celular (JPG grande, rotação EXIF, 4 fotos de galeria) e o limite de 5 MB / corpo > 26 MB (aviso de tamanho depende do `post_max_size` real do servidor).
3. Tela de confirmação após o envio e o recarregar (PRG não reenvia).
4. Os e-mails reais (recibo, novo evento ao curador, aprovado) com a linha de contato; configurar `agenda_maisblog_contato_whatsapp` se desejado.
5. Editar uma submissão rejeitada via link do e-mail (`?editar=`).

## Concerns / ideias fora de escopo
- O botão do e-mail `evento_recebido` ainda diz "Ver meus eventos" e leva à página "em breve" (existente da Task 6); sugerir trocar o rótulo/destino.
- `<select>` de locais limitado a 500; acima disso o Plano 3 precisa de busca.
- `Paginas::despachar` segue só checando login + perfil; o gate organizador/equipe/bloqueado está na `EnvioTela` (POST e GET), não no `Paginas`.
- Um robô pode medir a diferença de tempo entre honeypot e envio real; aceitável para MVP.

## Fix round 1

- **Important 1 (mutante que eu chamei de equivalente):** novo teste `test_falha_do_enviar_depois_de_gravar_nao_apaga_a_capa_nova_do_evento`: edição com capa nova, um ouvinte de `agenda_maisblog_envio_antes_de_ocorrencias` lança depois de a capa nova já estar em `_thumbnail_id` e ligada ao evento (`gravou=true`, `enviar` devolve `WP_Error`); afirma que a capa em uso continua anexo vivo, `post_parent` = evento e arquivo no disco. Código inalterado (estava correto). Mutação: trocar `Envio::descartar_soltas` por `Upload::descartar` no ramo `is_wp_error($r)` da tela => o teste FALHA (killed); restaurado, nada commitado. O mutante não é mais sobrevivente.
- **Minor 1:** `Emails::evento_recebido` agora tem o botão "Enviar outro evento" -> `Links::enviar()` (linha de contato mantida). RED: `TestContato::test_emails_recebido_e_aprovado_trazem_a_linha_de_contato` falhou antes; GREEN depois.
- **Minor 5:** `Envio::local` trata `novo_local` com todos os campos vazios como "nenhum local": mensagem "Escolha um local da lista ou cadastre um novo."; parcialmente preenchido segue como tentativa de local novo. RED/GREEN: `TestEnvio::test_local_nao_escolhido_com_campos_novos_vazios_pede_para_escolher` e `TestEnvioTela::test_local_nao_escolhido_pede_para_escolher_nao_para_cadastrar`. Sem `required` novo no HTML (não quebra o uso sem JS).
- **Minor 4:** o `<select>` exclui mesclados na própria consulta (`meta_query` NOT EXISTS ou vazio/0) antes do limite (agora filtrável: `agenda_maisblog_envio_max_locais`, padrão 500), ordena por título, prepara caches (`_prime_post_caches`, `update_object_term_cache`, `get_the_terms`) e inclui sempre o local selecionado da edição, mesmo além do limite. RED/GREEN: `test_locais_mesclados_nao_gastam_vagas_do_limite_e_o_selecionado_sempre_aparece`.
- **Minor 8:** `tear_down` chama `remove_added_uploads()` e faz o dequeue/deregister de estilo e script (removido de dentro do teste do script).
- RED (antes das correções): 4 falhas esperadas (Contato/e-mail, TestEnvio local vazio, as duas de tela) e o teste do Important 1 já verde (código correto), validado por mutação.
- GREEN focado: `TestEnvioTela|TestEnvio::|TestContato|TestEmails` = 137 testes OK. Suíte completa: ver abaixo.

Registrado, não implementado: resposta do honeypot difere do sucesso real (200 vs 302; falso positivo de autofill diz "Recebemos" sem gravar nada; considerar log só com o ID do usuário); e-mail do admin exibido por padrão a todo organizador via `Contato` (item de go-live: definir contato/WhatsApp dedicados pelos filtros); valores em array forjados geram "Array to string conversion" no re-render do `EventoRegraCampos` (ruído de log); checkbox de patrocínio aparece desmarcado após erro na edição (cosmético); pequena duplicação de `aviso()/redirecionar()/honeypot` com `Login`/`EntrarVista`.
- Suíte completa: 668 testes, 3909 asserções, OK (a mensagem de deadlock vista no run focado veio de duas execuções do phpunit sobrepostas por mim; não reaparece).
