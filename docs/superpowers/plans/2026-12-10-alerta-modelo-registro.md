# Registro: alerta de modelo e fim dos rascunhos vazios (10/12/2026)

## Causa
`CREATIVE_MODEL=google/gemini-2.5-flash` no Coolify (app `blog-telegram-bot`) apontava para um modelo que saiu do
OpenRouter (404 em toda chamada). `gerar_conteudo` caía no `_FALLBACK` e o pipeline criava rascunho vazio no WP.
19 rascunhos vazios desde 01/12, sem aviso. Os rascunhos NAO foram tocados.

## O que mudou (commit `7c818f4` na main)
- `execution/llm_call.py`: `modelos_em_uso()`, `modelos_indisponiveis()` (GET publico do catalogo; falha de rede => `[]`).
- `execution/run_releases.py`: checagem de modelos no inicio do ciclo (alerta + encerra com `erro: modelo_indisponivel`,
  e-mail nao marcado); sem rascunho se `_fallback` ou texto < 200 caracteres (alerta, e-mail tentado de novo na hora seguinte,
  `erro: conteudo_falhou`); guard de horario virou `_guard_horario()` chamada no `main()`.
- `execution/editorial.py`: `_FALLBACK` carrega `_erro`.
- `execution/telegram_notify.py`: `cmd_send_alert` / `send-alert`, dedup por chave por 6 h em `.tmp/alertas_enviados.json`.
- `directives/release-to-post.md`: secao "Falha do modelo de texto".
- `run_pauta_produce.py` nao tem o padrao (erro levanta excecao, exit 1): nao alterado.

## Testes
Antes: 88 passando, 2 falhando (ja falhavam na origin/main: `test_fact_check`, desatualizados pela checagem de cobertura).
Depois: 101 passando, 0 falhando (11 novos; os 2 antigos agora isolam a cobertura com mock).

## Deploy
- `CREATIVE_MODEL` (normal e preview) trocada de `google/gemini-2.5-flash` para `deepseek/deepseek-v4-pro` (uuids
  `o47ing10lgo7b5wge274r0ko` e `y3zrv7wx0b6a4xfmwfq68wd3`), com a chave RW do cofre TOIN.
- Deploy `xarbpsh19vha6tpttskyifrx`: finished, commit `7c818f4b615035eb8b782cc19cfb0a18c5f889ac`, 15:11-15:13 BRT (fora do cron).
- Log: `.env gerado com 42 variaveis`, `deleteWebhook executado`, `Telegram bot daemon iniciado`.
- `modelos_indisponiveis(["deepseek/deepseek-v4-pro","deepseek/deepseek-chat"])` => `[]`; `["google/gemini-2.5-flash"]` => ausente.

## Como desfazer
- Codigo: `git revert 7c818f4` + push + redeploy.
- Variavel: PATCH `CREATIVE_MODEL` de volta (ou apagar as duas linhas: o padrao do codigo ja e `deepseek/deepseek-v4-pro`).
