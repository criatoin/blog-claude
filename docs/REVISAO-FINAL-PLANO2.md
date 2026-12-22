# Revisão final do Plano 2 (sessão nova, no Opus: `/model opus`)

Modelo: o mesmo da English for Canada — execução direta e UMA revisão geral da etapa, no fim, em sessão nova.
Antes: abrir o Docker Desktop; em `wordpress/agenda-maisblog/` rodar `npx @wordpress/env start`.

## O que revisar
1. Os 5 itens de **Review Focus** de `docs/superpowers/plans/2026-11-28-agenda-plano2-comunidade.md` (troca depois de abrir a lista; adulteração de ID; arquivo malicioso; conta da equipe pelo login por e-mail; patrocínio vazando): conferir cada um **com os testes citados e ao vivo no wp-env** (http://localhost:8888, curador sem `agenda_patrocinio` × dono × organizador × visitante).
2. **Task 16 (pendência):** a re-revisão da rodada de correção `678cb34` não rodou. Foco: a limpeza de uploads (nunca apagar foto de evento aprovado nem em uso), a recusa de apagar conta com post, `Lembretes` (restrito só para o dono), `Privacidade` (exportar/apagar só os dados do titular).
3. Fluxo completo à mão: organizador entra por código → envia evento com foto → curador aprova pela lista de Pendentes → evento aparece em `/agenda/`; rejeição com motivo; evento pago do organizador invisível para curador comum.
4. Itens adiados que podem virar defeito: `docs/superpowers/plans/2026-11-28-agenda-plano2-registro-execucao.md` (seções "minor (deferred)").

## Saída
Corrigir o que achar (com teste), registrar decisões como `Ruling Rn` no registro, atualizar `docs/CHECKPOINT.md` (máx. 25 linhas) e commitar. Nada vai ao site sem autorização do dono.
