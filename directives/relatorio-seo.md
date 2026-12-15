# Diretiva: Relatório semanal de busca (Search Console + GA4)

## Objetivo
Toda segunda, 9h, mandar no Telegram um resumo de busca do +blog. Só números das APIs do Google, sem LLM.

## Script
`execution/run_relatorio_seo.py [--dry-run]` (cron `0 9 * * 1`). Usa `requests` puro (sem SDK do Google).

## Variáveis
`GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REFRESH_TOKEN` (escopos `webmasters.readonly` e
`analytics.readonly`), `GSC_SITE_URL`, `GA4_PROPERTY_ID`.

## Conteúdo
- Janela: 7 dias completos terminando 3 dias atrás (atraso do Search Console) contra os 7 anteriores.
- Search Console: cliques, impressões, CTR, posição média (variação %; posição menor é melhor),
  top 5 páginas por cliques, 5 buscas que mais cresceram em impressões (ganho absoluto), 3 páginas que
  mais caíram em cliques (inclui as que zeraram).
- GA4: sessões por canal: Busca (Organic Search), Direto, Social, IA, Outros. IA = canal "AI Assistant" ou
  fonte com chatgpt/openai/perplexity/gemini/copilot/claude/deepseek.
- Variação "sem base" quando o período anterior é zero.

## Falhas
Token recusado, escopo faltando ou API fora do ar: alerta curto no Telegram (`cmd_send_alert`, deduplicado
por 6 h, chave `relatorio-seo-<token|gsc|ga4>`), nunca traceback. Se só uma fonte falha, o relatório sai
com a outra. Token recusado costuma pedir novo `GOOGLE_REFRESH_TOKEN` (`setup_google_auth.py`).
