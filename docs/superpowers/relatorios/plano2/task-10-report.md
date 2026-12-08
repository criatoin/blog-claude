# Task 10 (MVP reduzida) - relatorio

## Entregue
- `Locais::buscar`: termo cortado em 60 caracteres (mb_substr), no maximo 5 palavras (antes 8), palavras com menos de 2 caracteres ignoradas (nenhuma sobra => `[]`). Continua so publicado e nao mesclado, devolve so `id, nome, cidade`, LIKE escapado.
- `Locais::aprovar_pendente(int $local_id, int $ator): true|WP_Error`:
  - `$ator > 0` exige `agenda_curar` (`agenda_sem_permissao`); `$ator === 0` = sistema/cron (decisao documentada no docblock). Cap checada primeiro, antes de revelar qualquer coisa sobre o local.
  - ja `publish` => `true`, sem log novo; so `pending` com exatamente 1 das 4 cidades fixas vira `publish` + log `local_aprovado` (entidade `local`, sem dados); qualquer outro caso => `agenda_sem_local` (mensagem em PT), nada escrito.
  - Guarda de publicacao (`LocalMetabox::guardar_transicao`): so age em contexto externo e so reverte local sem cidade unica valida. Como a regra da cidade e verificada ANTES de publicar, a guarda e satisfeita por construcao (sem bypass, nada a remover/restaurar). Depois do `wp_update_post` o status e conferido; se algum gancho reverter, devolve erro e nao loga sucesso.
- Nao criado (MVP): LocaisApi, rota REST, rate limit, JS.

## Arquivos
- wordpress/agenda-maisblog/includes/Locais.php
- wordpress/agenda-maisblog/tests/TestLocais.php

## TDD
RED: `... phpunit --filter TestLocais` => 7 Errors (`Call to undefined method Locais::aprovar_pendente()`) + 2 Failures (buscar 6 palavras / palavra curta). GREEN: 38/38 OK; com o teste extra de conferencia, 39 testes. Suite completa: OK (548 tests, 3181 assertions), saida limpa.

## Mutacoes (todas mortas, nenhuma commitada)
MAX_PALAVRAS=8, sem corte de 60, sem minimo de 2, sem cap do ator, sem exigir 1 cidade, sem validar cidade fixa, sem exigir `pending`, sem conferir resultado => cada uma derrubou pelo menos 1 teste.

## Testes
test_buscar_corta_termo_e_palavras, test_buscar_ignora_palavras_curtas (regressoes existentes ja cobertas: rascunho/mesclado/lixeira, curinga LIKE, sem endereco), test_aprovar_pendente_publica_e_loga, _passa_pela_guarda_em_contexto_externo, _exige_uma_cidade (0, 2, termo fora das 4), _ja_publicado_ok, _recusa_nao_local_e_lixeira (evento, lixeira, rascunho, inexistente, 0), _exige_cap_do_ator, _confere_o_resultado_da_publicacao, _nao_escreve_em_falha.

## Concerns / Minor
- Codigo extra `agenda_sem_permissao` (nao previsto no brief) para falta de cap; a Task 13 deve tratar ambos os codigos.
- Termo de cidade fora das 4 so e criavel nos testes removendo o filtro `pre_insert_term`.
- Nada a clicar (sem UI).
