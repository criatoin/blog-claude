# Task 11 report — Envio (regras de domínio do envio pelo organizador)

## O que foi construído
- `includes/Comunidade/Envio.php` (novo): `pode_editar`, `validar`, `enviar`, mais `e_robo`, `requisicao_cabe`, `chave_limite`, `maximo_por_dia`.
  Assinaturas seguem o brief (`validar(user, dados, evento_id=0)`, `enviar(user, dados, evento_id=0)` => `['evento_id','resultado'=>novo|atualizado|reenviado]`). Imagens chegam já processadas por `Upload` (`capa_id`, `galeria_ids`), como no brief; o `Envio` confere posse/uso/quantidade/tamanho da capa.
- `EventoDados::validar`: ctx `local_novo` (estrito, `true ===`) pula só a checagem do local.
- `Tipos`: meta `_agenda_enviado_em`.
- `tests/Fabrica::capa(int $post_id, int $autor = 0)`.
- Testes: `tests/TestEnvio.php` (65) + 1 teste em `TestEventoDados`.

## Decisões de segurança
- Portão: (`e_so_organizador` || `e_conta_da_equipe`) E NÃO bloqueado E `perfil_completo` (equipe conta como completa). Equipe pode usar o formulário (carry-forward da Task 6/8b); o evento dela nasce com origem `organizador`, e se for pago fica restrito ao dono: nem quem enviou aprova o próprio pago.
- `envio => true` só é passado em `Envio::enviar`, depois de `pode_editar`/evento novo. `pode_editar` exige: tipo `agenda_evento`, autor = usuário, status `pending|agenda_rejeitado|draft` (nunca publish/future/private/trash), `_agenda_origem = organizador` (rascunho de curador não entra), não bloqueado. Erro de posse/inexistente = o mesmo `agenda_nao_encontrado`/"Item não encontrado." (sem oráculo).
- Trava: novo = `envio_<user>`; existente = `evento_<id>` (mesma chave da curadoria, Review Focus 1). `validar` roda DE NOVO dentro da trava (cota e posse valem no momento da escrita). Cota (5/24 h) só é gasta no fim (`Limite::consumir`), depois que tudo foi gravado; se falhar, evento e local criados são apagados e nada fica.
- B3 / restrição desde a 1ª gravação: `meta_input` do `wp_insert_post` leva `_agenda_origem`, `_agenda_gratuito`, `_agenda_pediu_patrocinio`, `_agenda_enviado_em` (testado no `save_post_agenda_evento` de prioridade 1).
- Nada pessoal gravado: `CAMPOS_PESSOAIS` removidos do normalizado antes de `gravar`; campos forjados (`post_status`, `post_author`, `_agenda_origem`, `nivel_patrocinio`, `meta_input`) são ignorados.
- Imagens: cada ID precisa ser do próprio evento ou `Upload::pertence` + sem pai; mesma imagem em dois papéis recusada; capa nova < 800x450 recusada (uma imagem de galeria não vira capa pequena); mensagem única para "de outro/usada/inexistente". Trocar capa/galeria só apaga anexos do próprio usuário, ligados só a este evento e não usados em outro (`_thumbnail_id`/`_agenda_galeria`); um upload alheio posto como capa por curador nunca é apagado.
- Local novo: criado por último, só se tudo validou; em edição o local `pending` próprio é reaproveitado (campos atualizados); trocar para local publicado apaga o pendente órfão. Apagar usa filtro `agenda_maisblog_permitir_exclusao` restrito ao ID exato e só durante a chamada.
- Links: só http(s); `javascript:`, `data:`, `ftp:`, `mailto:`, credencial no endereço (`user:pw@host`), host sem ponto e espaços recusados; `instagram` aceita `@perfil`.
- Duplo envio: além da trava por usuário, mesmo autor + mesmo título + mesma 1ª data, `pending`, enviado há < 120 s => devolve o evento existente (resultado `novo`), sem e-mail nem cota, e descarta as imagens soltas desta requisição.
- Honeypot `agenda_url_extra` preenchido => `agenda_robo` (a tela decide mostrar sucesso falso).
- `Envio::requisicao_cabe($content_length, $post_max = null)`: 25 MB de imagens + 1 MB de campos e `post_max_size`. A TELA (Task 12) deve chamá-lo com `CONTENT_LENGTH` antes do nonce e processar as imagens só depois de `Envio::validar` ok; em erro após o upload, a tela chama `Upload::descartar` (C1). `Envio::enviar` em erro NÃO apaga as imagens recebidas (elas ficam do usuário, sem pai).
- Log só com IDs, nomes de campos e flags (`enviado`, `atualizado`, `reenviado`, `local_enviado`). A exclusão de rollback gera a linha `excluido` da Guarda com o título (comportamento já existente).

## TDD
RED: `--filter 'TestEnvio|TestEventoDados'` => 62 errors (`Class Envio not found`) + 1 failure (`local_novo`).
GREEN: foco 75 OK; suite completa final 614 tests / 3582 assertions OK.

## Mutation check (cada mutação revertida; nada commitado)
bloqueado, autor, status publish, origem, flag `envio`, honeypot, cota em `validar`, cota em `consumir`, `Upload::pertence`, chave da trava, `meta_input` do patrocínio, `meta_input` do gratuito (sobrevivia: teste novo `test_gratuito_sem_pedido_nasce_livre...`), CAMPOS_PESSOAIS, rollback, descarte de substituídas, duplicado: todos derrubam pelo menos 1 teste. A guarda de esquema no `link()` é redundante com a checagem de host/credencial (defesa em profundidade, mutação sobrevive por desenho).

## Pendências / concerns
- `Envio.php` passou de ~350 linhas (~530 com comentários): o plano não prevê divisão; sugestão de extrair `EnvioImagens` se crescer.
- Edição (não criação): se uma escrita falhar no meio (muito improvável, DB), o evento fica parcialmente atualizado e pendente; só o local novo é desfeito.
- Sem token de idempotência explícito: a detecção é por título+data+janela de 120 s (descrito acima).
- Editar uma submissão não tem tela de entrada nesta MVP além do link do e-mail de rejeição (`Links::enviar($id)`); quem implementa a tela (Task 12) deve usar `pode_editar`.
- Pedido de patrocínio é regravado a cada edição (marcar/desmarcar enquanto pendente/rejeitado); o plano C5 diz "só no envio", mas edição de pendente é do brief.
- Clique-through humano: nada de UI nesta task.

## Fix round 1 (review Opus: 1 Important + 4 Minor)

### Contrato FINAL de limpeza de imagens (para a Task 12)
- `Envio::enviar` é dono das imagens que recebeu (`capa_id`, `galeria_ids` novas). Em QUALQUER erro anterior à gravação (validação, trava ocupada, cota, falha com rollback) ele as apaga sozinho com `Envio::descartar_soltas`. Com sucesso elas ficam ligadas ao evento. No clique duplo (`duplicado`) também limpa as imagens da 2a requisição.
- Falha de log, e-mail ou limpeza DEPOIS de gravar não é erro: `enviar` devolve sucesso (cada passo é isolado em `try/catch \Throwable` + `error_log` só com a classe da exceção). Evento, capa, ocorrências e cota permanecem.
- A tela só limpa o que nunca chegou a `enviar` (ex.: erro ao processar o 2o arquivo, `validar()` recusando antes dos uploads) e SÓ com `Envio::descartar_soltas(int $user_id, array $ids): int` (apaga apenas `Upload::pertence($id,$user)` com `post_parent === 0`). NUNCA `Upload::descartar` direto num erro.
- E-mails (`evento_recebido`, `novo_evento_curadores`) agora saem DEPOIS de soltar a trava (`envio_<user>` / `evento_<id>`).

### Itens
- Important 1: `descartar_soltas` + `ids_recebidos` + `seguro`; flag interna `gravou` (no `atualizar` vira true logo após o `wp_update_post`, então falha tardia nunca apaga imagem); e-mails fora da trava.
- Minor 2: a edição ignora `pediu_patrocinio` (só vale no envio; checkbox ausente não solta o evento). Teste novo nos dois sentidos; teste antigo que regravava o campo foi substituído.
- Minor 3: a imagem que acaba como capa (nova OU promovida da galeria) passa pelo mínimo 800x450 (`$capa !== $atual_capa`).
- Minor 10: filtro `agenda_maisblog_envio_max_requisicao` em `requisicao_cabe`.
- Minor 9: ver contrato; teste lê `IS_USED_LOCK` do nome da trava dentro do `pre_wp_mail` (locks do MySQL são reentrantes na mesma conexão, então `Trava::executar` não serviria).
- Extra: se uma edição falha depois de gravar, o local novo só é desfeito se o evento não aponta para ele.
- Testes antigos ajustados ao contrato novo (imagens recebidas agora somem em falha pré-gravação: `test_galeria_de_outro_usuario_recusada`, `..._trava_do_usuario`, `test_falha_no_fim...`, `test_falha_nas_ocorrencias...`, `test_galeria_ate_4...`).

### Evidência
RED: 10 failures + 1 error nos testes novos/ajustados (`--filter TestEnvio`, 71 testes) antes da implementação (`descartar_soltas` inexistente, e-mail que lança derrubava o envio, edição apagava o pedido, capa pequena promovida passava, filtro ausente, e-mail dentro da trava).
GREEN: `--filter 'TestEnvio|TestEventoDados'` = 83 tests / 474 assertions OK; suíte completa 620 tests / 3625 assertions OK.
Mutações (todas revertidas): limpeza no erro desligada (6 testes caem), `post_parent` fora de `descartar_soltas` (3), `pertence` fora (2), `catch` do `seguro` relançando (1), e-mail dentro da trava (1), pedido de patrocínio regravado na edição (1), checagem de capa só para novas (1), filtro removido (1).

### Registrado, não implementado
Edição parcial deixa evento pendente com dados mistos em falha de banco/gancho (documentado no docblock); duplicado engole 2o evento legítimo de mesmo título/1a data em 120 s (considerar `local_id` na chave); dois requests podem disputar o mesmo upload solto (autoprejuízo); log de edição não registra título/descrição e local criado na edição não é logado; local pendente reaproveitado pode ser compartilhado por dois eventos; `classificacao` inválida vira `livre`; `galeria_ids => ''` falha em `imagens` (Task 12 deve omitir a chave para manter a galeria ou mandar `[]` para limpar); cidade do evento x do local novo não cruzadas; seam `agenda_maisblog_envio_antes_de_ocorrencias` fica em produção (nome explícito); `test_pendente_nao_e_publico` passa de qualquer forma; `Envio.php` ~580 linhas (extração de `EnvioImagens` adiada: não é movimento puramente mecânico); mutação de `$estado['gravou']` no `atualizar` não é pega por teste (falha tardia de edição já deixa imagens ligadas).
