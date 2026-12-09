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

## Instalação 09/12 (produção, maisblog.com.br)
Autorizado pelo dono: itens 1–5 do checklist. Feito por sessão com a CLI novamira (perfil `maisblog.com.br`).
- **Backup (item 1):** `/home/u670065603/backups-agenda/20261209-1735.sql.gz` (fora do `public_html`; 6,9 MB; 79 tabelas, 105.411 linhas, dump SQL por `$wpdb` porque `exec` está desativado). Verificado: `gzopen` lê a 1ª linha, 79 `CREATE TABLE` = `SHOW TABLES`, termina em `-- END OF DUMP`, contagem de linhas = soma dos `COUNT(*)`. Não é backup de arquivos (a instalação só cria a pasta do plugin e linhas/opções novas). Plano de volta: desativar e apagar `wp-content/plugins/agenda-maisblog/`; se preciso, restaurar o SQL.
- **Instalado e ativado (itens 2–3):** 72 arquivos (513.587 bytes; `agenda-maisblog.php`, `includes/`, `templates/`, `assets/`) enviados por `execute-php` com conferência de SHA-1 por arquivo; versão 0.3.0 no cabeçalho e em `AGENDA_MAISBLOG_VERSAO`. `activate_plugin()` sem erro; `flush_rewrite_rules()`; `litespeed_purge_all`. Home 200, `/wp-admin/` 302; `/agenda/`, `/agenda/americana/`, `/agenda/santa-barbara-doeste/`, `/agenda/nova-odessa/` = 200, sem aviso do PHP, com cabeçalho/rodapé do tema e `agenda.css` carregado (link próprio, sem combinar).
- **Capacidade `agenda_patrocinio`:** só no usuário 4 (`maisblog`); `Patrocinio::e_dono` = true para o 4, false para 1 e 9; `administrator` e `agenda_curador` não a têm; nenhum papel a tem.
- **Configurações (item 4), gravadas por `Configuracoes::salvar()` e lidas de volta:** e-mail `falamais@maisblog.com.br`; WhatsApp `11911440730`; cabeçalho do IP `REMOTE_ADDR`.
- **Cabeçalho do IP:** com este servidor (Cloudflare + LiteSpeed) `REMOTE_ADDR` já é o IP real do visitante (igual ao IP público da máquina de teste). `HTTP_CF_CONNECTING_IP` também veio igual; `X-Forwarded-For` é forjável (um valor enviado pelo cliente chegou na frente da lista). `CF-Connecting-IP` forjado foi barrado pela Cloudflare (erro 1000), então não deu para provar sobrescrita no servidor. Decisão: manter `REMOTE_ADDR` (já correto, sem risco de forja). Arquivo de prova temporário criado e apagado (404 confirmado).
- **Cache (item 5):** `/agenda/` sai com `x-litespeed-cache-control: public` e tag `agenda` (`bf9_agenda`), `max-age` decrescente entre chamadas (≈ até a meia-noite); `/agenda/entrar/` sai `no-cache`/`no-store`/`private`. Este site não envia o cabeçalho `x-litespeed-cache: hit` (nem na home), então o "hit" foi inferido pelo `max-age` decrescente. `.ics` não testado (não há evento).
- **Cron:** `DISABLE_WP_CRON` NÃO definido; `agenda_maisblog_diario` agendado para 2026-12-10 03:00 (America/Sao_Paulo).
- **E-mail:** `wp_mail()` para o Gmail do dono retornou `true`; o log do WP Mail SMTP não registrou erro novo (últimos erros: 30/11 e 28/11, "Sender address rejected: not owned by user falamais@maisblog.com.br", e 06/04 "Could not authenticate"). O dono confere se chegou e se caiu no spam; se o erro 553 voltar, o remetente do SMTP precisa ser conferido.
- **Achados dos conflitos:** (a) `/agenda/` NÃO dava 404 antes: respondia 301 para um post "agenda-cultural-2026-…" (adivinhação de URL do WordPress); depois de ativar passa a responder 200 pela regra do plugin; nenhuma regra do Redirection usa `/agenda` (1 regra no total). (b) Colação do título: `utf8mb4_unicode_520_ci` (ignora acento; banco `utf8mb4_unicode_ci`). (c) Sitemap: o AIOSEO responde `/sitemap.xml` e o índice NÃO lista `agenda_evento` (lista post, page, tribe_events, categorias, tags…): eventos ficam fora do sitemap até habilitar o tipo no AIOSEO (decisão do dono). (d) `/agenda/`: 1 `<title>` ("Agenda — +blog"), mas NENHUMA meta description nem og:title (AIOSEO não conhece a página virtual e o plugin sai de cena). Americana: 1 bloco JSON-LD. (e) Página de evento (título/descrição únicos, JSON-LD duplicado com o plugin Schema & Structured Data) NÃO verificada: não há evento publicado e não foi criado evento de teste; fica para o teste de fumaça.
- **Pendências / decisões do dono:** habilitar `agenda_evento` no sitemap do AIOSEO; description/OG para `/agenda/`; conferir o e-mail de teste; curadores, 2FA, teste de fumaça (§8), migração do The Events Calendar e Search Console continuam fora deste escopo. Backup fica no servidor (não foi baixado).
