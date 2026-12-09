# Revisão final do Plano 3 (sessão nova, no Opus: `/model opus`)

Modelo: o mesmo da revisão do Plano 2 — execução direta pelo Sonnet e UMA revisão geral da etapa, no fim, em sessão nova.
Antes: abrir o Docker Desktop; em `wordpress/agenda-maisblog/` rodar `npx @wordpress/env start` (se aparecer `upgrade.php`, `wp core update-db` no container cli). Roteiro de teste ao vivo por HTTP: ver a seção "REVISÃO FINAL DO PLANO 2" no registro do Plano 2 e a memória do projeto (mu-plugin de log de `wp_mail`, `MSYS_NO_PATHCONV=1`, acentos em UTF-8).

## O que revisar
1. Os 5 itens de **Review Focus** de `docs/superpowers/plans/2026-12-09-agenda-plano3-visual-lancamento.md` (vazamento por superfície nova; destaque fora do filtro; datas na borda; injeção no JSON-LD/.ics; cache): conferir cada um **com os testes citados e ao vivo no wp-env** (visitante × organizador × curador sem `agenda_patrocinio` × dono).
2. Visual contra o protótipo aprovado (`docs/superpowers/design/direcao-visual-agenda.md` + `prototipo/`): 375 px e 1280 px, contraste, foco por teclado, alvos de toque, lista/mês/semana/página do evento.
3. Destaques ao vivo: dono marca regional, de cidade e patrocinado; conferir o topo em `/agenda/`, `/agenda/americana/`, `/agenda/sumare/`, com filtros "hoje" e categoria; validade vencida some do topo; curador comum não vê a caixa de patrocínio.
4. .ics importado num calendário real (horário certo) e JSON-LD de um evento cancelado e de um gratuito.
5. Task 7 (endurecimentos): cada item com o teste e uma tentativa ao vivo quando der (troca de capa por AJAX com link "Aprovar" antigo; `set-post-thumbnail` com anexo alheio).
6. Checklist de lançamento (`docs/superpowers/plans/2026-12-09-agenda-lancamento-checklist.md`): completo e executável por uma sessão que nunca viu o projeto.

## Saída
Corrigir o que achar (com teste), registrar decisões como `Ruling Rn` num registro do Plano 3 (`docs/superpowers/plans/2026-12-09-agenda-plano3-registro-execucao.md`), atualizar `docs/CHECKPOINT.md` (máx. 25 linhas) e commitar. Nada vai ao site sem autorização do dono; a instalação é uma sessão separada.
