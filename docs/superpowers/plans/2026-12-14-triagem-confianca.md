# Plano — Triagem e confiança no pipeline de releases (2026-12-14)

Autor do plano: Opus. Executor: agente Sonnet. Projeto: `C:\Users\Lenovo\Desktop\Projetos\+blog claude`.

## Contexto (dados reais, 01/08–14/12/2026)
- 292 rascunhos parados no WP, 17 publicados (15 sem nenhuma edição), 3,8 rascunhos/dia útil, 72 pares de títulos quase iguais (mesmo assunto reenviado pelas prefeituras).
- O problema não é qualidade do texto; é volume sem triagem e falta de visibilidade (em dez/2026 saíram 19 rascunhos vazios por 10 dias sem ninguém notar — a trava contra vazio e o alerta de modelo já existem na main: `_alertar`, `modelos_indisponiveis`).

## Regras inegociáveis (ler antes de tudo)
- Trabalhe SÓ neste projeto. Nada fora dele.
- NÃO faça deploy/redeploy no Coolify, NÃO mexa em variáveis de ambiente, NÃO mexa no n8n. NÃO publique nem apague nada no WordPress (só leitura via GET é permitida para teste).
- NÃO faça merge na `main` nem push na `main`. Só push da branch nova.
- NÃO apague rascunhos. O script de limpeza (Tarefa 6) só LISTA (dry-run é o padrão e a única coisa que você roda).
- Não chame LLM pago em testes (mock). Jev/OpenRouter: mock.
- Não leia nem imprima `~/.toin/cofre.env`, `tokens.txt`, `acesso hostinger.txt`.
- Não toque nos arquivos untracked do diretório principal nem no `.gitignore` modificado.

## Setup
O Coolify constrói a branch `main` (não a `feature/agenda-maisblog`). Trabalhe num worktree a partir de `origin/main`:
```
cd "C:\Users\Lenovo\Desktop\Projetos\+blog claude"
git fetch origin
git worktree add ../blog-claude-triagem -b feature/triagem-confianca origin/main
```
Todo o trabalho em `C:\Users\Lenovo\Desktop\Projetos\blog-claude-triagem`. Copie este plano para `docs/superpowers/plans/2026-12-14-triagem-confianca.md` no worktree e commite junto.
Ambiente Python local pode não ter pytest/PIL/tzdata. Se `pytest` não existir, tente `python -m pip install --user pytest` ; se falhar, rode os testes com um runner simples (importar o módulo de teste e chamar as funções `test_*`). `run_releases.py` tem guard de horário no import — os testes existentes extraem funções por AST ou mockam; siga o padrão de `tests/test_pipeline_imagem.py`.
Leia antes: `execution/run_releases.py`, `execution/telegram_bot.py`, `execution/telegram_notify.py` (funções `_execute_action`, `send-release`, `send-alert`), `execution/fact_check.py` (`extrair_entidades`, `campos_do_post`, `CAMPOS_CORRIGIVEIS`), `execution/editorial.py` (`extrair_fatos`, `avaliar_relevancia`), `directives/release-to-post.md`, `crontab`, `start.sh`.

Atenção a caminhos: o cron roda com cwd diferente de /app — todo arquivo em `.tmp` tem de ser ancorado em `PROJECT_DIR` (Path(__file__).parent.parent).

## Tarefa 1 — Registro de decisões (`execution/registro.py`, novo)
Log append-only JSON Lines em `PROJECT_DIR/.tmp/decisoes.jsonl`.
- `registrar(evento: str, **dados)` grava `{"ts": ISO com fuso America/Sao_Paulo, "evento": ..., **dados}`; nunca levanta exceção (try/except, imprime aviso em stderr).
- `ler(desde: datetime | None = None) -> list[dict]` ignora linhas corrompidas.
- Eventos a gravar:
  - Em `run_releases.processar_email`: `email_descartado` (email_id, assunto, remetente, motivo, etapa: "relevancia" | "evento_passado" | "assunto_repetido" | "duplicado_wp"), `rascunho_criado` (email_id, post_id, titulo, remetente, cidade, checagem status, n_alertas, prioridade, faixa_verde, motivos_faixa, tem_capa), `erro_pipeline` (email_id, etapa, erro).
  - Em `main()` do run_releases: `ciclo_releases` no fim (total, relevantes, descartados, rascunhos, erros) — também quando não há e-mails (total 0). Isso é o "batimento" usado pela Tarefa 4.
  - No bot, em `telegram_notify._execute_action` (ponto único usado pelo bot): `decisao_humana` (acao: publish | publish_ig | discard, post_id, user). Para publish, calcule também `editado`: compare o conteúdo atual do post no WP com o que foi registrado no `rascunho_criado`? NÃO — mais simples e robusto: grave `revisoes` = número de revisões do post (GET `/wp/v2/posts/<id>/revisions`, campo count via header `X-WP-Total`); `revisoes > 1` = editado. Falha no GET → `revisoes: null`.

## Tarefa 2 — Triagem antes de criar rascunho (em `run_releases.py` + módulo novo `execution/triagem.py`)
Funções puras e testáveis em `triagem.py`:

2a. **Evento já passou** — `evento_passado(release_text, fatos, hoje: date) -> bool`.
  Conservador: só retorna True quando TODAS as datas com dia+mês encontradas (use `fact_check.extrair_entidades` no texto `fatos["data"] + " " + fatos["periodo"]`; se vazio, no release) são anteriores a `hoje`, e não há marcadores de continuidade ("até", "a partir de", "inscrições", "em cartaz", "temporada") no `periodo`/`data`. Sem data → False. Ano: assuma o ano corrente; se o mês for ≥ 10 meses antes do mês atual, trate como ano seguinte (virada dez→jan). Em dúvida → False.
  No pipeline: logo após `extrair_fatos` e da etapa de agenda, antes de `avaliar_relevancia` (economiza LLM). Se True: `_mark_processed`, registrar `email_descartado` etapa `evento_passado`, retornar.

2b. **Assunto repetido** — `assunto_repetido(titulo, fatos, recentes: list[dict]) -> dict | None`.
  `recentes` = posts do WP (status draft+publish+future, últimos 60 dias) com id, título, status, data. Buscar uma vez por ciclo (cache em memória no `main`) via nova subcomando `wp_publish.py recent --days 60` que devolve JSON `[{id, title, status, date, link}]` (GET `/wp/v2/posts?status=draft,publish,future&after=...&per_page=100&context=edit&_fields=id,title,status,date,link`, paginando).
  Similaridade: normalize (minúsculas, sem acento, sem pontuação, sem stopwords pt comuns e sem nomes de cidade da região: americana, santa barbara d oeste, sbo, nova odessa, sumare). Repetido se `difflib.SequenceMatcher` ≥ 0,72 entre títulos normalizados OU (mesmo `fatos["projeto"]` não vazio contido no título recente normalizado E mesma cidade). Retorne o post parecido.
  No pipeline: depois de gerar o post (precisa do título), antes do dedup por slug. Se repetido: NÃO cria rascunho, `_mark_processed`, registra `email_descartado` etapa `assunto_repetido` com `parecido_com` (id, título, status). Ele aparece no resumo diário (Tarefa 4) para o humano decidir se era atualização. Obs.: para não pagar a geração do texto à toa, teste primeiro com o `subject` do e-mail e `fatos["projeto"]` logo após `extrair_fatos`; só se não bater, teste de novo com o título gerado.

2c. **Prioridade** — `prioridade(avaliacao) -> str` "alta" | "media" | "baixa" a partir de `relevancia_editorial`, `potencial_google`, `potencial_instagram`, `urgencia` (média ponderada 0,35/0,25/0,2/0,2; ≥7 alta, ≥4,5 média, senão baixa; valores ausentes/não numéricos = 0). Vai para `card_meta["prioridade"]` e para o registro. Não muda o fluxo.

## Tarefa 3 — Modo sombra da faixa verde (sem publicar nada sozinho)
`triagem.faixa_verde(checagem, tem_capa, cidade, evento_passou, modo_agenda, remetente, historico) -> (bool, list[str])` — retorna se “eu publicaria” e a lista de motivos que impediram.
Critérios (todos): checagem `status == "aprovado"` e zero alertas; `tem_capa`; cidade normalizada ∈ {americana, santa barbara d'oeste, nova odessa, sumare}; evento não passou; não é modo agenda; remetente (e-mail normalizado, minúsculo) com ≥1 `decisao_humana` publish anterior no `decisoes.jsonl` (cruzar post_id → remetente via eventos `rascunho_criado`).
No card do Telegram (`telegram_notify` send-release, que recebe `card_meta`): acrescentar uma linha "🟢 Faixa verde: eu publicaria" ou "⚪ Fora da faixa verde: <motivos curtos>", e a prioridade ("Prioridade: alta/média/baixa"). Respeitar o parse_mode/escape já usado no card (veja como `checagem` é renderizada e siga igual). Gravar ambos no `rascunho_criado`.
NADA de autopublicação nesta fase.

## Tarefa 4 — Resumo diário + batimento (`execution/run_resumo_diario.py`, novo; cron seg–sex 18h30)
Lê `decisoes.jsonl` do dia (fuso SP) e manda uma mensagem no Telegram (use a função/subcomando de texto que já existe em telegram_notify — ex. send-alert ou similar — sem criar canal novo), em HTML escapado:
- e-mails analisados, rascunhos criados (com prioridade), descartados por motivo (relevância / evento passado / assunto repetido com "parecido com #id título" / duplicado), erros;
- decisões humanas do dia (publicados, descartados, quantos editados);
- acumulado dos últimos 30 dias da faixa verde: quantos "eu publicaria" você publicou sem edição / descartou / ignorou (concordância = publicados sem edição ÷ (faixa verde decididos)). Esse número é o critério para ligar a autopublicação depois.
- **Batimento**: se for dia útil e houver menos de 8 eventos `ciclo_releases` desde 8h, incluir no topo "⚠️ O ciclo de releases rodou só N vezes hoje (esperado ~10)".
Adicionar ao `crontab`: `30 18 * * 1-5 python3 /app/execution/run_resumo_diario.py >> /proc/1/fd/1 2>&1`. Aceitar `--dry-run` (imprime em vez de enviar) e `--data YYYY-MM-DD`.

## Tarefa 5 — Arte do Instagram depois da checagem
Hoje a arte é renderizada antes de `checar_e_corrigir`; erro factual na arte só vira alerta. Reordenar em `processar_email`: gerar legenda + checagem primeiro, depois renderizar a arte. Se a checagem final tiver bloqueante (ou alerta) cujo `campo` seja da arte (veja nomes em `fact_check.campos_do_post`, ex. `arte_titulo`/`arte_apoio` ou semelhantes — confira), troque `art_title` pelo `titulo_site` já checado e `art_subtitle` por "" e acrescente em `card_meta["alertas"]` "Texto da arte trocado pelo título checado". A legenda IG continua só alertando (já é assim). Não mudar `instagram_image.py`.

## Tarefa 6 — Listagem do backlog para limpeza (`execution/limpar_rascunhos.py`, novo, SÓ LISTA)
`python execution/limpar_rascunhos.py` (padrão = listar). Busca TODOS os rascunhos do autor do pipeline (usuário autenticado: GET `/wp/v2/users/me` → id) e classifica:
- `evento_passado` (aplica `triagem.evento_passado` sobre o texto puro do conteúdo do rascunho, com hoje),
- `repetido` (assunto repetido de outro post mais novo ou publicado — mantém o mais recente/publicado),
- `vazio` (< 50 palavras de texto puro),
- `manter`.
Gera `.tmp/backlog_rascunhos.csv` (id, data, título, classe, motivo, link de edição) e imprime contagem por classe.
Ter a flag `--executar` que move para a lixeira (DELETE sem `force`) apenas as classes passadas em `--classes`, exigindo também `--confirmo`. VOCÊ NÃO RODA `--executar`. Rode só a listagem real (GET) para validar e informe as contagens.

## Tarefa 7 — Diretiva e testes
- Testes novos em `tests/test_triagem.py` (evento_passado: datas passadas, futuras, virada de ano, "até", sem data; assunto_repetido: igual, parecido, diferente, mesmo projeto outra cidade; prioridade; faixa_verde com cada motivo) e `tests/test_registro.py` (gravar/ler, linha corrompida, nunca levanta) e `tests/test_resumo_diario.py` (montagem do texto a partir de eventos fixos, batimento). Use exemplos reais de títulos parecidos: "Parque Ecológico de Americana: entrada gratuita para moradores" (repetido 3x), "Caravana de Natal Coca-Cola FEMSA 2026 chega a Americana" vs "...ilumina Americana".
- Rode TODA a suíte existente; nada que passava pode quebrar (falhas antigas por falta de PIL locais podem ser ignoradas — liste quais).
- Atualize `directives/release-to-post.md` com uma seção "Triagem, registro e faixa verde (2026-12-14)" explicando as regras acima, o resumo das 18h30 e o critério para ligar autopublicação (sugestão: ≥ 30 decisões na faixa verde com concordância ≥ 90%). Não reescreva o resto da diretiva.

## Entrega
- Commits pequenos por tarefa, mensagens em pt-BR no estilo do repo (`feat(triagem): ...`), terminando com:
  `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`
- `git push -u origin feature/triagem-confianca` (se o push falhar por credencial, NÃO tente contornar; reporte).
- Relatório final: o que foi feito por tarefa, arquivos, resultado dos testes (números), contagens reais do backlog da Tarefa 6, qualquer desvio do plano e por quê, e qualquer coisa que exija decisão do Danillo.
