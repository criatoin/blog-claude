# Registro do Plano 3 — revisão final (Opus, 09/12/2026)

Plano: `docs/superpowers/plans/2026-12-09-agenda-plano3-visual-lancamento.md`. Roteiro: `docs/REVISAO-FINAL-PLANO3.md`.
Execução das Tasks 1–8 pelo Sonnet (commits f9d669b…079c4a4). Esta revisão: suíte completa + conferência ao vivo no wp-env (localhost:8888).

## Mudança de premissa: o site não usa mais WP Rocket
O dono avisou que o WP Rocket saiu. Cabeçalhos de produção (09/12): `x-litespeed-cache: hit`, `x-turbo-charged-by: LiteSpeed`, `platform: hostinger`, `Server: cloudflare` com `cf-cache-status: DYNAMIC` (Cloudflare não guarda HTML). The Events Calendar segue ativo (`x-tec-api-*`).

Ruling R1 (corrigido, com teste): `Integracoes/Cache.php` reescrito para o **LiteSpeed Cache**, pela API de ações `litespeed_*` (sem o plugin ninguém escuta: nada acontece). Páginas pessoais (via `agenda_maisblog_sem_cache`), `.ics` e 404 de evento/local/.ics → `litespeed_control_set_nocache`. Lista, cidades, evento e local → tag `agenda` + `litespeed_control_set_ttl` até a meia-noite local (o padrão do LiteSpeed é 1 semana: a faixa "hoje"/semana ficaria com o dia errado). `agenda_maisblog_conteudo_mudou` → `litespeed_purge('agenda')` + `litespeed_purge_post(id)`; a tarefa diária (`agenda_maisblog_diario`, que encerra eventos só por meta) também limpa a tag. Código do WP Rocket removido (não há mais WP Rocket). DONOTCACHEPAGE mantido nas páginas da comunidade. `Publico` passou a disparar `agenda_maisblog_sem_cache` nos 404 e no .ics. Testes: `TestCache` (7 testes, escutando as ações; RED visto em 2 deles ao rodar: 404 nativo do WP e rota da lista sem links permanentes, ambos corrigidos).

Ruling R2 (corrigido): o novo `TestCache` usa `go_to()` com links permanentes e vazava `$_SERVER['REQUEST_URI']` para `TestListaPendentes` (5 falhas só na suíte completa). Restaura no `tear_down`, como o `TestIcs`.

Ruling R3 (corrigido, visual): `text-transform: capitalize` em `.agenda__dia`, `.agenda__mes-titulo` e `.agenda__col h3` gerava "Sábado, 19 De Dezembro" / "Dezembro De 2026". Trocado por `::first-letter { text-transform: uppercase }` → "Sábado, 19 de dezembro", "Dezembro de 2026".

## Review Focus
1. Vazamento: testes citados existem e passam (o do .ics chama-se `test_ics_de_nao_publicado_e_null_e_a_rota_da_404`). Ao vivo: pendentes (IDs 9, 16) fora da lista, do mês, da semana e do sitemap; `.ics` de pendente = 404.
2. Destaque fora do filtro: coberto por 11 testes em `TestDestaques`. **Não** refeito ao vivo nesta revisão.
3. Datas na borda: ao vivo, evento 22:00–02:00 em 19/12 com o site em America/Sao_Paulo → `.ics` `DTSTART:20261220T010000Z`/`DTEND:20261220T050000Z`, JSON-LD `2026-12-19T22:00:00-03:00`/`2026-12-20T02:00:00-03:00`; grade mostra só no dia 19.
4. Injeção: ao vivo, título `Show </script><script>alert(1)</script> "aspas", vírgula; ponto\nlinha` e descrição com `\r\nBEGIN:VEVENT` → um único bloco JSON-LD que parseia, sem `<script>` cru no HTML; `.ics` com `\,` `\;` `\n` e sem linha injetada.
5. Cache: ver R1.

## Visual (Playwright + Chrome, viewport real)
375 px e 1280 px em lista, mês, semana, evento e entrar, tema clássico (twentytwentyone; o twentytwentyfive do wp-env não tem header.php e solta avisos que alargam a página): sem rolagem horizontal (`scrollWidth = viewport`; a faixa da semana rola por dentro, como no protótipo), grade mensal com 7 colunas legíveis em 375 px, foco visível (`:focus-visible` roxo 3 px). Observações, sem correção: números dos dias na grade e títulos de dia na semana têm 19–20 px de altura (passam no WCAG 2.5.8 pelo espaçamento da célula); o tema pode sobrescrever o estilo do botão "Filtrar" (no twentytwentyone ficou grafite) — conferir com o tema real na instalação (checklist §2 Elementor).

## Não feito nesta revisão
- Destaques ao vivo com dono × curador (item 3 do roteiro) e as tentativas ao vivo da Task 7 (item 5): ficam cobertos pelos testes; refazer no teste de fumaça da instalação (checklist §8, itens 5 e 8).
- .ics importado num calendário real (item 4): checklist §8 item 6.

## Checklist de lançamento
Atualizado: §6 troca WP Rocket por LiteSpeed (como conferir por `curl -sI`), otimizações do LiteSpeed (CSS/JS/lazy load) e nota sobre Cloudflare. Executável por sessão nova.
