# Diretiva — Release para Post +blog

## Objetivo
Transformar um release de assessoria de imprensa em post publicável no +blog,
mantendo 100% dos dados originais, no tom do portal e no formato HTML correto.
Pipeline implementado em `execution/run_releases.py` + `execution/editorial.py`.

---

## Roteamento de modelos (DeepSeek mecânico × modelo criativo)

O pipeline usa dois modelos diferentes, cada um para o que faz melhor:

- **`EDITORIAL_MODEL`** (`execution/editorial.py`, padrão `deepseek/deepseek-chat`,
  configurável por env var) — usado para as tarefas **mecânicas/analíticas**:
  `extrair_fatos`, `avaliar_relevancia`, `extract_editorial_hierarchy`,
  (`resumo_telegram` agora vive em `editorial_checagem.py`, sem LLM). Tarefas onde precisão e aderência a
  formato importam mais que criatividade.
- **`CREATIVE_MODEL`** (`execution/llm_call.py::creative_model()`, padrão
  `deepseek/deepseek-v4-pro`, raciocínio desligado, configurável por env var) — usado para as tarefas
  **de escrita/voz editorial**: `gerar_conteudo` (título, HTML, texto_arte),
  `gerar_legenda` (Instagram), `editorial_checagem.corrigir_texto` (reescrita após a checagem factual) e a
  curadoria de pautas semanais (desativada desde 2026-10-06).

Essa separação existe porque o modelo mecânico é mais barato e mais confiável
para extração/classificação estruturada, enquanto o modelo criativo escreve
com mais naturalidade e evita clichês de assessoria de imprensa.

---

## Falha do modelo de texto

- **Checagem no início do ciclo:** `run_releases.py main()` consulta o catálogo público do OpenRouter
  (`llm_call.modelos_indisponiveis`) para `OPENROUTER_MODEL`, `CREATIVE_MODEL` e `EDITORIAL_MODEL`. Se algum
  não existir, envia alerta ao Telegram, **não processa nenhum e-mail** e sai com código 0 e JSON
  `"erro": "modelo_indisponivel"`. Se a própria consulta falhar (rede), o ciclo segue normalmente.
- **Rascunho vazio nunca é criado:** se `gerar_conteudo` cair no fallback (`_fallback`, com a causa em `_erro`)
  ou o HTML tiver menos de 200 caracteres de texto, `processar_email` não cria rascunho, arte, legenda nem
  checagem; envia alerta e devolve `"erro": "conteudo_falhou"`.
- **Alerta sem spam:** `telegram_notify.py send-alert` deduplica por chave (`modelo_indisponivel:<id>`,
  `conteudo_falhou:<80 primeiros caracteres do erro>`) por 6 h em `.tmp/alertas_enviados.json`.
- **Nova tentativa:** nesses casos o e-mail **não** é marcado como processado; o ciclo da hora seguinte tenta de novo
  (até 5 vezes, ver abaixo).
- **Aprendizado (10/12/2026):** modelos do OpenRouter somem sem aviso (`google/gemini-2.5-flash` deu 404 e
  gerou 19 rascunhos vazios desde 01/12 sem ninguém saber). E `CREATIVE_MODEL` definido no Coolify
  sobrescreve o padrão do código: ao trocar de modelo, conferir lá também.
- `run_pauta_produce.py` não tem esse padrão: erro do modelo levanta exceção e encerra com código 1, sem criar rascunho.

---

## Busca de e-mails, tentativas e alertas (2026-12-22)

**Janela:** `gmail_fetch.py` lê as últimas **96 h** (`JANELA_HORAS`), o que cobre de sexta à noite até segunda.
Antes (só o dia corrente) o que chegava depois do ciclo das 17h e no fim de semana nunca era lido. O IMAP
filtra por dia (`SINCE`), então a janela real é um pouco maior.

**Sem `processed_emails.json`** (ausente ou corrompido: volume novo ou perdido) a busca usa a janela curta, de 3 h
(na prática, o dia de hoje), com aviso no log, para não duplicar rascunhos. O momento da perda fica em
`.tmp/gmail_marco_zero.json` e a busca não recua para antes dele nos 4 dias seguintes. Uma lista vazia (`[]`)
conta como arquivo existente: em instalação nova, criar o arquivo com `[]` libera as 96 h.

**Fila:** primeiro lê só o `Message-ID` de cada mensagem, tira as que estão em `.tmp/processed_emails.json` e baixa
os `--max` (10) **mais antigos**; o resto sai nos ciclos seguintes. Tudo com `BODY.PEEK` (nada é marcado como lido;
`RFC822` marcaria). O identificador é o `Message-ID` ou, sem ele, o número da mensagem na caixa: não mudar a forma
de calcular, senão e-mails antigos voltam como rascunhos duplicados.

**Limite de tentativas:** erro de conteúdo, do WordPress, exceção ou falha na avaliação de relevância soma 1 em
`.tmp/releases_tentativas.json`. No **5º** erro o e-mail é marcado como processado e o Telegram recebe o assunto
(publicar à mão se for importante). Sucesso ou descarte zera. Não conta em `--dry-run`, com modelo fora do
catálogo, com falha na busca de e-mails, com o WordPress fora nem quando o OpenRouter recusa a conta (HTTP 401/402/403 ou chave ausente).
Para reprocessar um e-mail, tirar o id dele de `processed_emails.json` (ele precisa estar na janela).
**WordPress fora:** se a listagem de posts recentes falhar (vir vazia é normal), o ciclo encerra antes de processar
qualquer e-mail (`erro="wordpress_fora"`), sem gastar IA nem contar tentativa. Em `--dry-run` segue sem a triagem.
Atenção: uma falha só na criação do post, ou uma queda do OpenRouter (5xx) que dure 5 ciclos faz desistir dos e-mails da fila, com um
alerta por assunto.

**Alertas no Telegram** (repetidos só depois de 6 h por chave):

| Chave | Quando |
|---|---|
| `gmail_falhou` | não conseguiu buscar os e-mails |
| `wordpress_fora` | o WordPress não respondeu no começo do ciclo |
| `llm_conta` | o OpenRouter recusou chave ou crédito |
| `email_desistido:<hash>` | 5 erros no mesmo e-mail |
| `card_falhou:<post_id>` | rascunho criado, mas o card não saiu (vai com título e link de edição) |

**Cards:** textos longos são encurtados **antes** do escape do MarkdownV2. Se o Telegram recusar a formatação
(400), o card é reenviado em texto simples, com os mesmos botões. No bot, se o card final depois da foto não sair,
o chat recebe título, número e link; se a foto não puder ser processada, a pendência volta (botões e espera de foto). `telegram_notify.py send-release` e
`send-image-pending` saem com código 1 quando o card não sai. Descartar um post que já está na lixeira (410) ou
não existe mais (404 `rest_post_invalid_id`) conta como sucesso.

---

## Checagem factual (código + Jev)

O LLM só escreve. Quem confere é `execution/fact_check.py`, sem LLM gerador:

1. **Código:** datas, horários, valores (R$), telefones, links, e-mails, @perfis e
   gratuidade citados na matéria precisam existir no release (formatos diferentes
   do mesmo dado são normalizados: 19h30 = 19:30, 04/05 = 4 de maio).
2. **Jev** (TypeSafe, via OpenRouter `/api/alpha/decisions`, mesma `OPENROUTER_API_KEY`):
   cada frase da matéria, título, subtítulo, resumo, arte e legenda é classificada
   contra o release — `supported`, `contradicted`, `mixed`, `insufficient_evidence`
   ou `opinion`. Risco (soma das 3 ruins) ≥ 0,6 bloqueia; 0,3–0,6 vira alerta.

Se houver problema em título/subtítulo/resumo/HTML, `editorial_checagem.checar_e_corrigir`
manda a lista exata ao `CREATIVE_MODEL` para corrigir só aqueles trechos e checa de
novo — até 2 vezes. Problemas na arte ou na legenda viram alerta no card.

O card do Telegram mostra uma linha de status:
- `✅ Checagem: N frases conferidas com o release`
- `⛔ Checagem: N problema(s) não corrigido(s) — revise antes de publicar`
- `⚠️ Checagem incompleta: N frase(s) não conferida(s)` — Jev falhou; **nunca** vira aprovado.

Custo medido: ~US$ 0,00004 e ~2 s por frase (6 em paralelo) → ~US$ 0,001 e ~10 s por matéria.
Env opcionais: `JEV_MODEL` (padrão `~typesafe/jev-latest`), `JEV_WORKERS` (padrão 6).
Teste manual: `python execution/fact_check.py --release-file R.txt --post-file P.json`.

**Frases de lacuna (2026-10-15):** além do prompt, `execution/text_guard.py` remove em código as frases que
comentam a ausência de informação ("não foram divulgados", "será divulgado em breve", "não há detalhes"...)
do HTML, do resumo e da legenda, antes da checagem. O redator também não recebe mais `informacoes_ausentes`
nem `observacoes` do JSON de fatos (ele acabava escrevendo sobre isso). O mínimo fixo de 400 palavras foi
trocado por tamanho proporcional ao release: ele forçava enchimento em releases curtos. A checagem por código
também passou a exigir que o mês citado na matéria apareça no release quando o release traz só o dia
("domingo (19)").

**Cobertura inversa (2026-11-03):** o Jev e a checagem por código só viam o que foi *escrito*. Agora
`fact_check.checar_cobertura` também confere o contrário: datas (com mês), horários, valores, telefones, links
e e-mails que estão no release e **sumiram** da matéria viram alerta no card ("o release traz N horários que
não aparecem na matéria: ..."). É alerta (não bloqueia) porque omitir pode ser legítimo.

Aprendizados: o endpoint do Jev é `alpha` (pode mudar). A categoria `opinion` é necessária
na pergunta — sem ela, opinião editorial e informação inventada caem ambas em
`insufficient_evidence`. O `deepseek/deepseek-v4-pro` varia de 15 s a 95 s por texto longo:
por isso `TIMEOUT_SECS=120` e raciocínio desligado (`reasoning.enabled=false`) em
`llm_call.py` para modelos `deepseek/deepseek-v4*`.

---

## Agenda: publicada na íntegra, sem reescrita por IA (2026-11-03)

**Por quê:** release de agenda (programação do mês/fim de semana) já vem estruturado. A reescrita por IA
perdia itens (o release de novembro tinha 10.747 caracteres, o modelo lia só 6.000 e a matéria saiu sem metade
da programação) e deixava eventos sem data. Reescrever não agregava; só trazia risco.

**Como:** `execution/agenda_release.py` detecta o release de agenda (≥ 5 cabeçalhos de data: `04/11 (quarta-feira)`,
`07 e 08/11`, `De 10 a 13/11`, `Todas as terças-feiras...`) e monta o post **por código, sem LLM**:
- introdução do release (parágrafos copiados) + `<h2>Programação completa</h2>` + um `<h3>` por data com o texto
  do release como veio (só reflow das quebras de linha do e-mail; sites e e-mails viram link);
- cabeçalhos ficam **exatamente** como no release (não se infere mês: testado, gerava data que o release não tem);
- título, slug, tags, categoria (Rolês, 19) e resumo saem de regra: `Agenda cultural de <mês> em <cidade>`;
- rodapé: *"Informações enviadas por <instituição> e publicadas na íntegra pelo +blog."* + autoria do release
  (`Texto: ...`). Sem instituição identificada: *"Informações recebidas por release e publicadas na íntegra pelo +blog."*
- A IA continua só na legenda do Instagram e na arte. Nesse modo **não há laço de correção** (corrigir = reescrever);
  a checagem do Jev cobre só a legenda.

Release com poucos blocos de data, evento único, notícia e retrospectiva seguem o fluxo de reescrita.
Se o release não traz a data de um item (ex.: "Juca Jazz Festival" no release de novembro), a matéria não a tem
e **não se inventa**.

**Limite de leitura:** o modelo agora lê até `editorial.LIMITE_RELEASE` = 20.000 caracteres do release (antes
3.000–6.000 e cortava releases longos). Jev: `fact_check.LIMITE_RELEASE` = 20.000.

---

## SEO (All in One SEO) — preenchido automaticamente (2026-11-03)

Depois de criar o rascunho, `run_releases.py` chama `wp_publish.py set-seo` e preenche, por regra (sem LLM,
em `execution/seo_fields.py`, a partir do que a matéria já diz):
- **Título SEO:** título da matéria + ` • +blog` (sem o sufixo se passar de 60 caracteres);
- **Meta description:** primeiras frases da abertura que cabem em 155 caracteres; se a primeira já passa, corta
  na última palavra inteira com `…` (nunca no meio de palavra). Agenda usa texto fixo
  ("Veja a agenda cultural de <mês> em <cidade>, com datas, horários, locais e ingressos de cada evento.");
- **Palavra-chave de foco:** `agenda cultural <cidade>` ou 3 palavras relevantes do título + cidade;
- **Open Graph/Twitter:** mesmo título e descrição; **resumo (excerpt)** do WordPress = descrição.

Rota usada: `POST /wp-json/aioseo/v1/post` (nativa do AIOSEO, funciona com Application Password e em rascunho).
O endpoint `toin-seo/v1/pages/{id}/meta` responde "sucesso" mas **não altera** o SEO de rascunho de post e não
aceita palavra-chave: não usar para posts. O `set-seo` relê o post e confere; se não gravou, o card do Telegram
ganha o alerta "SEO não foi gravado no WordPress".

---

## Deduplicação (sem Google Sheets)

Não existe mais dedup via planilha. Quem evita repetição são os IDs de e-mails processados em
`.tmp/processed_emails.json` e a triagem de assunto repetido (ver "Triagem").

**Link repetido não descarta o release** (desde 2026-12-22; links curtos coincidem mais). Antes de criar o
rascunho o pipeline consulta `wp_publish.py find --slug <slug>`. Se outro post já usa o link, o rascunho é criado
assim mesmo e o card (inclusive o de imagem pendente) avisa: "Já existe um post com este mesmo link (#ID,
publicado/rascunho/agendado). Confira se não é repetido." Esse card fica fora da faixa verde, e os arquivos locais
(capa, arte, pendência) ganham um sufixo derivado do ID do e-mail, para não sobrescrever os do outro post.
Se a consulta falhar, o pipeline segue sem o aviso.

---

## Triagem, registro e faixa verde (2026-12-14)

**Problema que isto resolve:** de 01/08 a 14/12 ficaram 292 rascunhos parados no WP e só 17 publicados (15 sem nenhuma edição); 72 pares de títulos quase iguais (mesmo assunto reenviado pelas prefeituras). O texto não era o problema: faltava triagem e visibilidade. Código: `execution/triagem.py` (funções puras), `execution/registro.py`, `execution/run_resumo_diario.py`.

### 1. Registro de decisões
Log append-only em `.tmp/decisoes.jsonl` (JSON Lines, fuso America/Sao_Paulo; ancorado em `PROJECT_DIR`, não depende do cwd do cron). Nunca derruba o pipeline: falha ao gravar só imprime aviso. Não grava em `--dry-run`.
- `email_descartado` — `etapa`: `relevancia` | `evento_passado` | `assunto_repetido` (com `parecido_com`: id, título, status) | `duplicado_wp` (só em registros antigos; não é mais gravado).
- `rascunho_criado` — post_id, título, remetente (e-mail normalizado), cidade, status da checagem, `n_alertas`, `prioridade`, `faixa_verde`, `motivos_faixa`, `tem_capa`.
- `erro_pipeline` — `etapa`: `conteudo` | `wp_criar` | `excecao`.
- `ciclo_releases` — total/relevantes/descartados/rascunhos/erros, gravado a cada ciclo, inclusive com 0 e-mails (é o "batimento").
- `decisao_humana` — gravado por `telegram_acoes._execute_action` (ponto único do bot): `acao` = `publish` | `publish_ig` | `discard`, `user` e, no publish, `revisoes` (nº de revisões do post no WP lido ANTES de publicar; `revisoes > 1` = o humano editou; `null` se a consulta falhou). Linha de base verificada: rascunho intocado = 1 revisão.

### 2. Triagem antes de criar rascunho
Roda logo depois de `extrair_fatos` e da etapa de agenda, antes de `avaliar_relevancia` (poupa LLM). Qualquer falha da triagem só a desliga naquele e-mail.
- **Evento já passou** (`triagem.evento_passado`): descarta só se TODAS as datas dia+mês de `fatos.data`+`fatos.periodo` (ou, sem isso, do release) são anteriores a hoje (Brasília) e não há "até", "a partir de", "inscrições", "em cartaz", "temporada". Sem data, data impossível ou ano explícito futuro → mantém. Virada dez→jan: mês 10+ meses atrás conta como ano seguinte.
- **Assunto repetido** (`triagem.assunto_repetido`): compara com os posts dos últimos 60 dias (draft+publish+future, buscados 1x por ciclo via `wp_publish.py recent --days 60`; cada rascunho novo entra na lista). Título normalizado (sem acento, pontuação, stopwords e nomes de cidade da região); repetido se `SequenceMatcher >= 0,72` ou se `fatos.projeto` está contido no título recente na mesma cidade. NÃO é repetido quando as cidades citadas são diferentes ou quando os meses citados diferem ("agenda de outubro" x "agenda de novembro"). Testa primeiro com o assunto do e-mail (antes de gastar LLM) e de novo com o título gerado. Não se aplica a releases de agenda (títulos genéricos recorrentes). **Nada é apagado:** o e-mail é só marcado como processado e aparece no resumo diário com "parecido com #id título" — se era atualização de verdade, o editor cria o post à mão.
- **Prioridade** (`triagem.prioridade`): média ponderada de relevância editorial 0,35 / potencial Google 0,25 / potencial Instagram 0,20 / urgência 0,20; ≥ 7 alta, ≥ 4,5 média, senão baixa. Só informa (card e registro).

### 3. Faixa verde — modo sombra (NADA é publicado sozinho)
`triagem.faixa_verde` responde "eu publicaria sem revisar?". Todos os critérios: checagem `aprovado` e zero alertas; tem capa; cidade ∈ {Americana, Santa Bárbara d'Oeste, Nova Odessa, Sumaré}; evento não passou; não é modo agenda; SEO gravado; remetente com pelo menos 1 publicação humana anterior no registro. O card do Telegram ganha as linhas `🎯 Prioridade: …` e `🟢 Faixa verde: eu publicaria` ou `⚪ Fora da faixa verde: <motivos>`.

### 4. Resumo diário (18h30, seg–sex) e batimento
`run_resumo_diario.py` (cron `30 18 * * 1-5`; aceita `--dry-run` e `--data YYYY-MM-DD`) manda UMA mensagem: e-mails analisados, rascunhos (por prioridade), descartados por motivo, erros, decisões humanas do dia (publicados / editados / descartados) e a faixa verde dos últimos 30 dias. **Batimento:** em dia útil com menos de 8 eventos `ciclo_releases` desde as 8h, o topo traz "⚠️ O ciclo de releases rodou só N vezes hoje (esperado ~10)" (o cron roda 8h–17h = 10 ciclos).

### 5. Critério para ligar a autopublicação (decisão do Danillo, ainda NÃO ligada)
Concordância = publicados sem edição ÷ (faixa verde decididos: sem edição + com edição + descartados) nos últimos 30 dias. Sugestão: **≥ 30 decisões na faixa verde com concordância ≥ 90%**. Antes disso, nenhuma publicação automática.

### 6. Arte do Instagram depois da checagem
Ordem em `processar_email`: legenda → checagem factual → só então a arte. Se a checagem apontou problema (bloqueante ou alerta) no campo `arte`, a arte usa o título já checado do site (`titulo_site`) e sem linha de apoio, e o card ganha o alerta "Texto da arte trocado pelo título checado". Problema só na legenda continua virando alerta no card.

### 7. Backlog antigo
`execution/limpar_rascunhos.py` classifica os rascunhos do autor do pipeline (`vazio` < 50 palavras, `evento_passado`, `repetido`, `manter`) e grava `.tmp/backlog_rascunhos.csv`. O padrão só LISTA. `--executar --classes <...> --confirmo` move para a lixeira (restaurável, sem `force`) apenas as classes pedidas; só rodar depois que o Danillo revisar o CSV.

### 8. Formato para SEO/AEO (2026-12-14)
Origem: `docs/revisao-site-seo-geo-aeo-2026-12-14.md` (B4, D1, D2, D5). Nada disso enfraquece a checagem factual nem o filtro de lacunas.
- **Lide com a resposta:** o 1º parágrafo diz o quê, quando (data completa), onde, quanto custa/se é grátis e para quem, em até 2 frases, só com o que o release traz. Sem abertura de efeito ("Uma oportunidade única...").
- **Datas absolutas:** sempre "sexta-feira, 11 de dezembro"; nunca só relativas. `text_guard.datas_relativas()` detecta ("nesta sexta (11)", "no próximo sábado", "amanhã", "hoje"; dia da semana relativo só conta se a frase não traz o mês) e o card ganha o alerta "Data relativa no texto: …". Não reescreve sozinho; não roda no modo agenda (cópia do release).
- **Meta description por fatos** (`seo_fields.descricao_por_fatos`): `<projeto ou título> em <cidade>: <data>, <horário>, <local>. <Grátis | valor>.`, só com campos preenchidos, ≤155 caracteres (descarta valor, depois local, depois corta em palavra inteira). Sem data E local, vale a descrição pela abertura da matéria. Modo agenda não muda.
- **Tags controladas** (`execution/tags_controladas.py`): só as 4 cidades e ~30 temas, com os nomes já existentes no site (reaproveita, não duplica). `filtrar_tags(tags_llm, cidade, fatos)` normaliza sem acento, descarta o resto, põe a cidade primeiro, acrescenta "gratuito" se `fatos.gratuito` for true, máx. 5. O prompt já lista as permitidas. Para acrescentar um tema, editar `_TEMAS` e conferir antes o nome no WP (GET `/wp-json/wp/v2/tags?orderby=count&order=desc`).
- **Links internos** (`execution/links_internos.py`): `<p>Veja também: mais de <Categoria> · agenda cultural da região</p>` ao final, antes dos créditos. Link da categoria por GET `/wp/v2/categories/<id>` com cache em `.tmp/categorias_links.json`; se a consulta falhar, só o link `/agenda/`. No modo agenda (release na íntegra, que já é listagem) vai só o link da agenda. É acrescentado DEPOIS da checagem factual, então não é tratado como fato.
- **Arte do Instagram não sobe mais para a Biblioteca de Mídia:** o `ig_url` nunca era usado (o card do Telegram recebe o arquivo local). Antes cada post gerava 2 anexos. Vale também para o fluxo de imagem pendente no `telegram_bot.py`.

---

## Identidade editorial do +blog

**O +blog é o portal de cultura e diversão de Americana, Santa Bárbara d'Oeste,
Nova Odessa e Sumaré.** O leitor é morador da região, informal, curioso, ocupado.

**Tom:**
- Natural e direto. Escreva como quem conta uma novidade para um amigo da cidade.
- Frases curtas. Parágrafos de 2–3 linhas.
- Sem juridiquês: proibido "no que tange", "haja vista", "consoante", "outrossim".
- Sem corporativês: proibido "robusto", "sinergia", "ecossistema", "stakeholders".
- Sem emoji.
- Nunca inventar dados. Se faltar informação (horário, endereço, valor, atrações), **omita**:
  o texto não fala do que não se sabe. Proibido "os detalhes não foram divulgados", "ainda não há
  informações", "será divulgado em breve", "a expectativa é de que...", "espera-se que...".
  Release curto vira matéria curta (a partir de ~150 palavras); nunca encher de texto genérico
  (elogios, estrutura do local, o que levar). O leitor quer saber o que vai acontecer, não o que faltou.

---

## Categorias e estrutura HTML

### [EVENTO FUTURO]
Evento com data definida no futuro (show, feira, festival, palestra, curso, exposição).

```html
<p><strong>LEAD:</strong> 1–2 frases respondendo: o quê, quando, onde, quem.</p>

<p>Parágrafo de contexto: por que este evento é relevante para o leitor? O que ele
vai encontrar lá? Citação do organizador se houver (com atribuição).</p>

<p>Mais detalhes: programação, atrações, destaques. Use os dados do release sem
sintetizar demais — cada atração merece ser mencionada.</p>

<h2>Serviço</h2>
<ul>
  <li><strong>O quê:</strong> [nome do evento]</li>
  <li><strong>Quando:</strong> [data e horário]</li>
  <li><strong>Onde:</strong> [endereço completo]</li>
  <li><strong>Entrada:</strong> [gratuita / valor / como obter ingresso]</li>
  <li><strong>Mais informações:</strong> [telefone / site / redes sociais]</li>
</ul>
```

---

### [NOTÍCIA/ANÚNCIO]
Novidade institucional, obra, serviço público, resultado, conquista.

```html
<p><strong>LEAD:</strong> O fato principal em 1–2 frases. Quem fez o quê.</p>

<p>Contexto: por que isso importa para o morador da cidade? Qual problema resolve
ou qual avanço representa?</p>

<p>Detalhes: números, prazos, etapas, declarações. Use os dados do release.</p>

<p>Se houver desdobramentos ou próximos passos, mencione no último parágrafo.</p>
```

---

### [RETROSPECTIVA]
Balanço, resultado, relatório de evento já realizado.

```html
<p><strong>LEAD:</strong> O resultado principal em 1–2 frases.</p>

<p>Como foi: dados, números, destaques, público presente.</p>

<p>Reações e declarações: citações de organizadores, participantes, autoridades.</p>

<p>Próxima edição ou desdobramentos, se houver.</p>
```

---

### [AGENDA MÚLTIPLA]
Várias atrações ou eventos num mesmo post (ex: programação semanal).

```html
<p>Introdução: o que está rolando na cidade neste período.</p>

<h2>[Nome do Evento 1]</h2>
<p>Descrição curta.</p>
<ul>
  <li><strong>Quando:</strong> ...</li>
  <li><strong>Onde:</strong> ...</li>
  <li><strong>Entrada:</strong> ...</li>
</ul>

<h2>[Nome do Evento 2]</h2>
<!-- repetir o bloco para cada evento -->
```

---

## Regras de SEO

- **Título:** máximo 65 caracteres. Deve conter o nome da cidade + tema principal.
  Exemplos: `"Festival de Jazz chega a Americana em abril"`,
  `"Prefeitura abre inscrições para curso gratuito de culinária em SBO"`
- **Slug:** curto, 3 a 6 palavras, com o nome do evento/assunto + cidade; lowercase, hífens, sem acentos nem
  stop words; sem data nem ano, salvo se forem necessários para diferenciar; nunca inventar informação.
  Exemplo: `patrocinio-eventos-santa-barbara`. O código (`execution/slugs.py`) garante no máximo 6 palavras e 60
  caracteres; se a sugestão não servir, deriva do título; se nada se aproveitar, o WordPress cria o link.
  O link não muda quando a checagem de fatos muda o título.
- **Primeira ocorrência do keyword:** deve estar no primeiro parágrafo.
- **Meta description:** primeira frase do lead (será extraída automaticamente pelo WP).

---

## Critérios de relevância

**Publicar se — TODOS os critérios devem ser atendidos:**
1. É das cidades: Americana, Santa Bárbara d'Oeste (SBO), Nova Odessa ou Sumaré
2. O tema é UM DESTES: cultura, arte, música, teatro, cinema, dança,
   cursos/aulas gratuitas, ou diversão

**Não publicar (registrar como "Não relevante" no log):**
- Obras, saúde pública, saneamento, meio ambiente, política, administração
  municipal — mesmo que sejam de Americana ou SBO
- Esporte profissional ou competitivo (exceto se for evento aberto ao público como diversão)
- Apenas outras cidades sem relação com a região do 019
- Produto comercial, propaganda ou press release sem conteúdo editorial
- Release duplicado (mesmo evento já registrado no Log Releases)

**Exemplos práticos:**
- ✅ Curso gratuito de teatro em Americana → cultura + gratuito + cidade correta
- ✅ Festival de música em Nova Odessa → arte + cidade correta
- ✅ Aula gratuita de culinária em SBO → curso gratuito + cidade correta
- ❌ Construção de hospital em SBO → obra pública, não é cultura/diversão
- ❌ Grupo de trabalho de exportação em Americana → administrativo
- ❌ Show pago em Campinas → cidade errada

---

## Categorias do WordPress

Escolha **uma categoria principal** com base no tema do post.
Use o `wp_category_id` correspondente ao chamar `wp_publish.py create --category-id`.

| Tema do post | Categoria | wp_category_id |
|---|---|---|
| Show, concerto, festival de música | Música | 23 |
| Teatro, dança, circo, performance | Arte | 22 |
| Cinema, série, documentário | Audiovisual | 533 |
| Livro, leitura, autor, cordel, literatura | Literatura | 540 |
| Curso gratuito, oficina, palestra, workshop | Educação | 384 |
| Festa, carnaval, bloco | Carnaval | 561 (se carnaval) / Diversão 11 |
| Exposição, museu, galeria | Cultura | 13 |
| Evento misto / o que fazer no fim de semana | Rolês | 19 |
| Gastronomia, restaurante, feira de comida | Comida | 10 |
| Evento geral sem categoria específica | Eventos | 12 |

**Regra:** prefira a categoria mais específica. "Círculo do Livro" → Literatura (540), não Eventos (12).

---

## Saída esperada do Claude

Retorne um objeto JSON com os campos:

```json
{
  "relevante": true,
  "motivo_descarte": "",
  "categoria": "EVENTO FUTURO",
  "titulo": "Festival de Jazz chega a Americana em abril",
  "slug": "festival-jazz-americana",
  "wp_category_id": 23,
  "html": "<p>...</p><h2>Serviço</h2><ul>...</ul>",
  "tags": ["americana", "jazz", "musica", "festival"],
  "dados_ausentes": [],
  "credito_imagem": ""
}
```

Se `relevante` for `false`, preencha `motivo_descarte` e retorne os demais campos vazios.

---

## Notas operacionais (aprendizados do sistema)

- **Deduplicação:** triagem de assunto repetido (link repetido só gera alerta, ver seção acima), mais o registro local de emails processados em `.tmp/processed_emails.json` (máx 3.000). Emails já processados são ignorados automaticamente em runs subsequentes.
- **Categoria inválida:** Se o LLM retornar um `wp_category_id` fora da lista acima, o sistema faz fallback automático para Eventos (12).
- **Tags:** O pipeline cria tags no WordPress automaticamente se não existirem.
- **Imagem IG:** Após o card de aprovação, a arte do Instagram é enviada como segunda foto no Telegram para visualização.
- **Fallback visível no card:** quando `gerar_conteudo`, `gerar_arte_com_validacao` ou `gerar_legenda` não conseguem produzir um resultado válido do LLM (erro de API, JSON malformado, validação crítica falhando mesmo após retry), o sistema aplica um fallback determinístico e **marca isso no card do Telegram** com uma linha `⚠️ Revisar: <motivo>` — nunca publica um fallback silenciosamente como se fosse conteúdo normal. O editor humano decide se aprova, edita ou descarta.
- **Sem imagem adequada:** se nenhuma imagem (anexo, Unsplash, Pexels, geração) for aprovada, o rascunho não fica travado nem usa placeholder — vai um card `⚠️ Sem imagem adequada` ao Telegram com botões `[Usar sugestão]` / `[Vou enviar foto]` (ver `directives/image-select-resize.md`).
