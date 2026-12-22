# Carrossel semanal da agenda — plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Toda quinta às 9h, o bot gera um carrossel 1080×1350 (direção A) com os eventos da agenda de quinta a quarta e o entrega no Telegram, com a legenda e o botão [Gerar de novo].

**Architecture:** O plugin `agenda-maisblog` ganha uma rota autenticada `GET agenda/v1/semana`, que devolve os eventos públicos da janela agrupados por evento. O bot (Python) busca, organiza (regras puras e testáveis), desenha com Pillow, monta a legenda e envia ao Telegram. O cron do container dispara o envio na quinta, e um callback `agsem:regen` gera de novo.

**Tech Stack:** PHP 8 / WordPress REST / PHPUnit (wp-env); Python 3 / Pillow / requests / pytest.

**Spec:** [docs/superpowers/specs/2026-12-14-carrossel-agenda-semanal-design.md](../specs/2026-12-14-carrossel-agenda-semanal-design.md). Leia o spec inteiro antes da Task 1; ele traz os valores visuais e as regras.

## Global Constraints

- **Duas bases de código, duas branches:**
  - **Plugin (Task 1):** na branch `feature/agenda-maisblog`, no diretório principal do projeto.
  - **Bot (Tasks 2–5):** num worktree novo a partir de `origin/main` (`git worktree add ../blog-carrossel -b feature/carrossel-semanal origin/main`). O `origin/main` tem 17 commits do bot que a `feature/agenda-maisblog` não tem. **Não** desenvolver o bot na `feature/agenda-maisblog`.
- Rodar `git status` antes de cada commit e adicionar só os arquivos da task (há arquivos soltos de outras frentes, como `tokens.txt`, `.gitignore` e `docs/auditoria-*`).
- Versão do plugin: `0.3.17` → `0.3.18` (cabeçalho `Version:` e qualquer constante de versão em `agenda-maisblog.php`).
- **Visual:**
  - slides de 1080×1350;
  - degradê `#2a0a3a → #4b0f52 (55%) → #8a1470`;
  - verde-limão `#C8E600`, rosa de horário `#FF6FCB`;
  - fonte `assets/fonts/Poppins-Bold.ttf`;
  - logo `assets/logo/Logo +blog branco.png`;
  - mockup de referência: `.superpowers/brainstorm/1367-1797261418/content/carrossel-a-v3.html` (só existe no diretório principal; copie-o para consulta).
- **Cidades:** ordem e grafia fixas, `Americana`, `Santa Bárbara d'Oeste`, `Nova Odessa`. Hashtags `#americana #santabarbaradoeste #novaodessa`, só das cidades presentes, mais `#agendacultural #oquefazer`.
- **Capa:** sem número de eventos (decisão do Danillo).
- **Textos fixos:**
  - selo da capa: `AGENDA DA SEMANA`;
  - título da capa: `O que fazer na região`;
  - chamada final:
    - selo `SALVE ESTE POST`;
    - título `Endereço, horário e mais eventos no site`;
    - endereço `maisblog.com.br/agenda`;
    - linha para produtores `Vai ter evento na região?` + `Divulgue de graça na agenda.`
- Até 10 slides; 3 eventos por slide de lista. "Em cartaz" quando o evento tem ≥ 3 dias distintos na janela, OU tem 2 dias distintos na janela, já ocorria antes da janela (`primeira_data < de`) e a maior distância entre seus dias na janela é ≤ 3 dias (regra revista em 14/12: as exposições reais da semana têm só 2 dias na janela).
- Sem LLM nem API paga.
- O deploy do bot (merge em `main`, push e redeploy do `blog-telegram-bot` no Coolify) **só com autorização explícita do Danillo naquele momento**. Nunca tocar no n8n nem em outros serviços.
- Testes Python: `python -m pytest tests/<arquivo> -v`, na raiz do worktree do bot.
- Testes PHP: `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit` (a suíte inteira leva de 8 a 12 min; para iterar, use `--filter TestSemanaRest`).

## Review Focus

1. **Evento que atravessa a meia-noite ou tem várias ocorrências no mesmo dia:** conta como um dia só por data de início, e não pode aparecer duplicado no mesmo dia. Teste em Task 2: `test_duas_ocorrencias_mesmo_dia_aparece_uma_vez`.
2. **Foto que falha no download (404/timeout) ou é PNG com transparência:** o slide sai com o quadrado de degradê, sem derrubar a geração. Teste em Task 3: `test_foto_inacessivel_usa_placeholder`.
3. **Título enorme ou local enorme:** nunca invade o evento de baixo. Teste em Task 3: `test_titulo_longo_cabe_na_caixa`.
4. **Rota fora do ar (plugin ainda não publicado, 401/404/500):** o run manda uma mensagem clara no Telegram e sai com código ≠ 0, sem traceback. Teste em Task 4: `test_rota_indisponivel_avisa_telegram`.
5. **Virada de mês ou ano na janela** (ex.: 31/12 a 06/01): datas da capa e da legenda corretas. Teste em Task 2: `test_periodo_virada_de_ano`.

---

### Task 1: Rota `GET agenda/v1/semana` no plugin (0.3.18)

**Files:**
- Create: `wordpress/agenda-maisblog/includes/Rest/Semana.php`
- Modify: `wordpress/agenda-maisblog/includes/Plugin.php:36` (registrar `Rest\Semana::iniciar();` logo após `Rest\Importar::iniciar();`)
- Modify: `wordpress/agenda-maisblog/agenda-maisblog.php` (versão 0.3.18)
- Test: `wordpress/agenda-maisblog/tests/TestSemanaRest.php`

**Interfaces:**
- Produces:
  - `GET /wp-json/agenda/v1/semana?de=YYYY-MM-DD&ate=YYYY-MM-DD`;
  - permissão `current_user_can('agenda_curar')`: 401 para quem não está logado, 403 sem a permissão;
  - resposta 200 `{"de","ate","eventos":[{evento_id:int, titulo, permalink, cidade, cidade_slug, local_nome, gratuito:bool, preco, categoria_nome, nivel, capa_url, primeira_data:"Y-m-d"|null, ultima_data:"Y-m-d"|null, ocorrencias:[{inicio,fim}]}]}`;
  - `eventos` em ordem pela primeira ocorrência da janela; `ocorrencias` só da janela e em ordem;
  - erros 400 com código `agenda_semana_datas`.
- Consumes:
  - `Consulta::no_intervalo( array $f, string $ini, string $fim, int $limite = 500 )`, que já aplica público, não cancelado e não protegido por senha; janela `de 00:00:00` a `ate 23:59:59`;
  - `Consulta::item()` para os campos;
  - `Ocorrencias::ultima_data( int )`; `primeira_data` = data da primeira ocorrência não cancelada do evento em toda a sua vida (consulta simples na tabela de ocorrências, `MIN(inicio)` com `cancelada = 0`).

- [ ] **Step 1: Escrever `TestSemanaRest` (padrão de `TestImportarRest`: admin logado, `do_action('rest_api_init')`, `rest_do_request` com GET).** Use `Fabrica::evento([... 'regra' => [...]])` e `Fabrica::capa($id)`. Testes:
  - `test_sem_permissao`: deslogado → 401; assinante → 403.
  - `test_datas_invalidas`: sem `de` → 400; `de=2026-13-01` → 400; `de > ate` → 400; intervalo de 15 dias → 400; 14 dias → 200.
  - `test_agrupa_por_evento`: evento semanal com ocorrências em 17, 18 e 19/12 e janela 17–23 → 1 item com `count(ocorrencias) === 3`.
  - `test_exclui_nao_publicos`: um rascunho, um com `cancelado => true` e uma ocorrência cancelada via `Ocorrencias::cancelar` → nenhum aparece.
  - `test_campos`: `cidade === 'Americana'`, `cidade_slug === 'americana'`, `gratuito === true`, `ultima_data === '2026-12-31'` para regra até 31/12, `primeira_data === '2026-12-01'` para regra que começa em 01/12 (mesmo com janela 17–23), `capa_url` termina sem `-768x` (tamanho `large` ou original, nunca `medium_large`).
  - `test_janela_vazia`: → 200 com `eventos === []`.
- [ ] **Step 2: Rodar com `--filter TestSemanaRest` e confirmar que FALHA (rota inexistente → 404).**
- [ ] **Step 3: Implementar `final class Semana`** com `iniciar()`, `pode(): bool`, `rotas()` e `semana( \WP_REST_Request $r )`.
  - Validar as datas com `DateTimeImmutable::createFromFormat('!Y-m-d', …)` em `wp_timezone()`, exigindo formatação idêntica (sem estouro de mês).
  - Para a foto: `capa_url = get_the_post_thumbnail_url( $id, 'large' ) ?: ''` (sobrescreve o `capa_url` do `item()`).
  - Chamar com `$limite = 2000` e, se `cortado`, registrar em `Log` e seguir.
- [ ] **Step 4: Rodar `--filter TestSemanaRest` → PASS; depois rodar a suíte inteira → toda verde.**
- [ ] **Step 5: Subir a versão para 0.3.18 e commitar** (`feat(agenda): rota agenda/v1/semana para o carrossel do Instagram (0.3.18)`).
- [ ] **Step 6: Publicar o plugin em produção pelo Novamira, seguindo o processo do `docs/CHECKPOINT.md`** (SHA-1 conferido). Depois conferir:
  - `curl -u "$WP_USER:$WP_APP_PASSWORD" "https://maisblog.com.br/wp-json/agenda/v1/semana?de=2026-12-17&ate=2026-12-23"` → 200 com os 5 eventos da semana (as duas exposições com várias ocorrências cada);
  - o mesmo endereço sem credencial → 401.

---

### Task 2: Organização dos slides e legenda (Python puro)

**Files:**
- Create: `execution/carrossel_agenda.py` (só a parte de dados nesta task)
- Test: `tests/test_carrossel_organizar.py`, com uma fixture `tests/fixtures/semana_2026-12-17.json` no formato da resposta da Task 1, contendo os 5 eventos reais da semana de 17–23/12 (dados em `c:/Users/Lenovo/Desktop/Projetos/+blog claude/.tmp/ag_janela.json`; as duas exposições têm ocorrências 09:00–17:00 em 17 e 18/12, `primeira_data` 2026-12-14 e 2026-12-15, `ultima_data` 2026-12-18)

**Interfaces:**
- Consumes: o JSON da Task 1 (dict com `de`, `ate`, `eventos`).
- Produces (dataclasses em `carrossel_agenda.py`):
  - `Item(evento_id:int, titulo:str, hora:str, cidade:str, local:str, gratuito:bool, rotulo:str, foto_url:str, destaque:bool)`. O `hora` sai como `"18h30"`, `"22h"` ou `"17h às 23h"`. O `rotulo` é `"GRÁTIS"` quando grátis; senão, `categoria_nome` em maiúsculas, ou `"PAGO"` se vazio.
  - `Bloco(tipo:Literal["dia","cartaz"], cabecalho:str, subtitulo:str, itens:list[Item])`. Para dia: `cabecalho="QUI 17"`, `subtitulo="quinta-feira"`. Para cartaz: `cabecalho="EM CARTAZ"`, `subtitulo="até sex"` ou `"até 15/jan"`. Num bloco de cartaz, cada `Item.hora` sai como `"Até sex · 9h às 17h"`.
  - `Slide(tipo:Literal["capa","lista","chamada"], blocos:list[Bloco], titulo_secao:str)`. O `titulo_secao` é `"ESTE FIM DE SEMANA"` quando o slide tem sexta, sábado ou domingo; `"A SEMANA TODA"` quando só tem cartaz; senão `""`.
  - `Carrossel(de:date, ate:date, periodo:str, cidades:list[str], fotos_capa:list[str], slides:list[Slide], restantes:int)`.
  - `organizar(dados: dict) -> Carrossel` e `legenda(c: Carrossel) -> str`.

- [ ] **Step 1: Escrever os testes** (todos chamam `organizar(fixture ou dados sintéticos)`):
  - `test_semana_real`:
    - `c.periodo == "17 a 23 de dezembro"`;
    - `c.cidades == ["Americana", "Santa Bárbara d'Oeste", "Nova Odessa"]`;
    - `[s.tipo for s in c.slides] == ["capa","lista","lista","chamada"]`;
    - o 1º slide de lista tem blocos `["QUI 17","DOM 20"]` com 2 e 1 itens;
    - o 2º slide de lista tem um bloco `"EM CARTAZ"` com as 2 exposições.
  - `test_cartaz_limite`: 3 dias distintos → cartaz; 2 dias com `primeira_data == de` → aparece nos 2 blocos de dia; 2 dias consecutivos com `primeira_data` anterior a `de` → cartaz; 2 dias com 6 dias de distância (semanal) e `primeira_data` anterior → aparece nos 2 blocos de dia.
  - `test_duas_ocorrencias_mesmo_dia_aparece_uma_vez`: 2 ocorrências no mesmo dia → 1 item nesse dia, com a hora da primeira.
  - `test_ordem_no_dia`: `nivel != "nenhum"` vem primeiro; depois por hora; depois por título.
  - `test_paginacao`: 7 eventos num mesmo dia → slides de lista com 3, 3 e 1 itens, e o cabeçalho `"SÁB 19"` repetido em cada um.
  - `test_lotacao`: 40 eventos de 1 dia cada → `len(c.slides) == 10`, `c.restantes == 16`, e os cortados são os das últimas datas.
  - `test_semana_vazia`: `organizar({"de":…,"ate":…,"eventos":[]}).slides == []`.
  - `test_um_evento`: → `["capa","lista","chamada"]`.
  - `test_periodo_virada_de_ano`: de 31/12/2026 a 06/01/2027 → `"31 de dezembro a 6 de janeiro"`.
  - `test_fotos_capa`: no máximo 4, sem repetir, destaques primeiro, ignorando `capa_url` vazia.
  - `test_legenda_real`:
    - contém `"QUI 17\n• Especial Jazz de Natal 019 Discos — 18h30, Nova Odessa (grátis)"`;
    - contém `"maisblog.com.br/agenda (link na bio)"`;
    - termina com as hashtags das 3 cidades + `#agendacultural #oquefazer`.
  - `test_legenda_limite`: com 40 eventos, `len(legenda(c)) <= 2200` e contém `"…e mais"`.
- [ ] **Step 2: Rodar `python -m pytest tests/test_carrossel_organizar.py -v` → FAIL (módulo inexistente).**
- [ ] **Step 3: Implementar `organizar` e `legenda`.** Dias da semana e meses em português por tabela própria (não depender do locale do container). O dia de uma ocorrência é a data de `inicio`. Para a lotação: montar todas as páginas e, se passar de 8 slides de lista, manter as 8 primeiras e somar os itens descartados em `restantes`. "Em cartaz" vai sempre por último, com prioridade sobre o corte: reserve as páginas dele antes de cortar os dias.
- [ ] **Step 4: Rodar os testes → PASS.**
- [ ] **Step 5: Commit** (`feat(instagram): organização e legenda do carrossel semanal`).

---

### Task 3: Desenho dos slides (Pillow)

**Files:**
- Modify: `execution/carrossel_agenda.py` (acrescentar o desenho)
- Test: `tests/test_carrossel_desenho.py`

**Interfaces:**
- Consumes: `Carrossel`, `Slide`, `Bloco`, `Item` da Task 2.
- Produces: `desenhar(c: Carrossel, pasta: Path, baixar: Callable[[str], Image.Image | None] = baixar_foto) -> list[Path]`, que grava `01.jpg…NN.jpg` (RGB, 1080×1350, JPEG, ≤ 1 MB cada) e devolve os caminhos em ordem. Também `baixar_foto(url: str) -> Image.Image | None` (requests com timeout de 20 s; devolve `None` em qualquer falha).

- [ ] **Step 1: Escrever os testes** (com `baixar` falso devolvendo `Image.new("RGB",(1600,900),…)`, sem rede):
  - `test_gera_um_arquivo_por_slide`: fixture real → 4 arquivos, cada um `Image.open(p).size == (1080,1350)` e `p.stat().st_size <= 1_048_576`.
  - `test_foto_inacessivel_usa_placeholder`: com `baixar=lambda u: None`, gera sem exceção.
  - `test_titulo_longo_cabe_na_caixa`: título de 160 caracteres. Testar a função de layout `medir_item(item, largura) -> int`, que devolve a altura usada, e conferir que três itens com título longo somados ao cabeçalho cabem em 1350 − margens (≤ 1170).
  - `test_png_transparente`: `baixar` devolve RGBA com alpha 0 → gera sem exceção (achatado sobre o fundo).
- [ ] **Step 2: Rodar → FAIL.**
- [ ] **Step 3: Implementar seguindo o mockup v3, posição por posição** (lá cada medida está em px na escala de 1080):
  - capa: mosaico 2×2 com gap de 8 e véu do degradê; com 1–3 fotos, a grade se adapta; com 0, só o degradê;
  - miniatura de 230×230 com raio de 24, em corte central;
  - título de 44px com até 3 linhas, reduzindo até 36px e depois reticências;
  - logo branco com 120px de altura, centrado a 60px da base, na capa e na chamada;
  - na chamada, a linha `+N eventos no site` quando `restantes > 0`.
  - Reaproveite `_load_font` / `_balanced_wrap` de `instagram_image.py` importando-os (não copie).
- [ ] **Step 4: Rodar → PASS.**
- [ ] **Step 5: Validação visual com dados reais:** gerar a partir da fixture com o downloader real (`python -c "…desenhar(organizar(json.load(…)), Path('.tmp/carrossel/teste'))"`), abrir os 4 JPEGs, comparar com o mockup v3 e **mostrar ao Danillo antes de seguir para a Task 4**. Ajustar o que ele pedir.
- [ ] **Step 6: Commit** (`feat(instagram): desenho Pillow do carrossel semanal`).

---

### Task 4: Busca, orquestração e entrega no Telegram

**Files:**
- Modify: `execution/wp_publish.py` (acrescentar `agenda_semana`, no estilo de `_agenda_post`, por volta da linha 262)
- Modify: `execution/telegram_notify.py` (acrescentar `cmd_send_carrossel`)
- Create: `execution/run_carrossel_semanal.py`
- Test: `tests/test_carrossel_run.py`

**Interfaces:**
- Consumes:
  - `organizar`, `legenda` e `desenhar` (Tasks 2–3);
  - `wp_publish.get_config()`;
  - `telegram_notify._api(method, **kwargs)` e `cmd_send_text(message)`.
- Produces:
  - `wp_publish.agenda_semana(de: date, ate: date) -> dict`: faz GET; em caso de erro devolve `{"ok": False, "status", "message"}` e nunca levanta; em caso de sucesso, o JSON com `"ok": True`.
  - `telegram_notify.cmd_send_carrossel(arquivos: list[Path], legenda: str, periodo: str) -> dict`:
    - manda um `sendMediaGroup` com `type: "document"` (os arquivos sobem via `files` com `attach://f0…`);
    - depois uma mensagem `"Carrossel da agenda — {periodo}"`, seguida da legenda num bloco `<pre>` (HTML escapado; se passar de 4.096 caracteres, divide em mais mensagens);
    - teclado `[[{"text":"🔄 Gerar de novo","callback_data":"agsem:regen"}]]`.
  - `run_carrossel_semanal.janela(hoje: date) -> tuple[date, date]`: devolve a quinta (hoje, se for quinta; senão, a próxima) e a quarta seguinte (+6 dias).
  - `run_carrossel_semanal.main(hoje: date | None = None) -> int`: devolve o código de saída.

- [ ] **Step 1: Escrever os testes:**
  - `test_janela`: qui 17/12/2026 → (17/12, 23/12); seg 14/12 → (17/12, 23/12); sex 18/12 → (24/12, 30/12).
  - `test_rota_indisponivel_avisa_telegram`: `agenda_semana` com monkeypatch devolvendo `{"ok":False,"status":404,"message":"x"}` → `main()` devolve 1 e `cmd_send_text` é chamado uma vez com um texto que contém `"404"`.
  - `test_semana_vazia_so_avisa`: eventos `[]` → `cmd_send_text` chamado com um texto que contém `"vazia"`, e `cmd_send_carrossel` não é chamado; retorno 0.
  - `test_fluxo_feliz`: a fixture da Task 2 + `desenhar` com monkeypatch → `cmd_send_carrossel` chamado com 4 arquivos e uma legenda que contém `"QUI 17"`.
- [ ] **Step 2: Rodar → FAIL.**
- [ ] **Step 3: Implementar.** A pasta de saída é `.tmp/carrossel/<de-isoformat>/`, limpa antes de gerar. Usar `if __name__ == "__main__": sys.exit(main())`. Fazer log em stderr com o prefixo `[carrossel]`.
- [ ] **Step 4: Rodar → PASS. Rodar também `python -m pytest tests -q` para garantir que nada antigo quebrou.**
- [ ] **Step 5: Teste manual no Telegram real** (sem custo; a rota da Task 1 já está no ar): `python execution/run_carrossel_semanal.py`. Conferir:
  - o álbum de 4 documentos;
  - a mensagem com a legenda e o botão;
  - os arquivos abrem no celular em 1080×1350.
- [ ] **Step 6: Commit** (`feat(instagram): entrega do carrossel semanal no Telegram`).

---

### Task 5: Botão [Gerar de novo], cron e diretiva

**Files:**
- Modify: `execution/telegram_bot.py` (novo ramo `agsem:` no despacho de callbacks, por volta da linha 482, e o handler `_handle_carrossel_regen(cb_id)`, no modelo de `_handle_produce`, linha ~123)
- Modify: `crontab`
- Create: `directives/carrossel_agenda.md`
- Test: `tests/test_carrossel_bot.py`

**Interfaces:**
- Consumes: `execution/run_carrossel_semanal.py` (Task 4).
- Produces:
  - callback `agsem:regen`: responde o `answerCallbackQuery` com `"🔄 Gerando o carrossel de novo…"` e dispara `subprocess.Popen([sys.executable, <run_carrossel_semanal.py>])`;
  - uma trava em `.tmp/carrossel.lock` (arquivo com o horário). Se existir e tiver menos de 10 min, responde `"Já estou gerando, aguarde."` e não dispara. O `run_carrossel_semanal.main` cria a trava no início e a remove no `finally`.

- [ ] **Step 1: Escrever os testes:**
  - `test_regen_dispara_popen`: com monkeypatch em `_api` e `subprocess.Popen`, chamar `_handle_carrossel_regen("cb1")` → Popen chamado 1 vez, com `run_carrossel_semanal.py` no argv.
  - `test_regen_com_trava_recente_nao_dispara`: com a trava criada agora, Popen não é chamado e a resposta contém `"aguarde"`.
  - `test_trava_velha_ignorada`: com a trava de 11 min atrás, Popen é chamado.
- [ ] **Step 2: Rodar → FAIL.**
- [ ] **Step 3: Implementar o handler, a trava (também em `run_carrossel_semanal.main`) e o ramo `elif data_str.startswith("agsem:")`.**
- [ ] **Step 4: Acrescentar ao `crontab`:**
  ```
  # Carrossel semanal da agenda (Instagram): quinta às 9h
  0 9 * * 4 python3 /app/execution/run_carrossel_semanal.py >> /proc/1/fd/1 2>&1
  ```
- [ ] **Step 5: Escrever `directives/carrossel_agenda.md`:**
  - objetivo;
  - entradas (rota `agenda/v1/semana`);
  - scripts;
  - saída (álbum no Telegram);
  - casos de borda: semana vazia, rota fora do ar, foto inacessível, lotação;
  - como rodar à mão;
  - onde ajustar o horário.
- [ ] **Step 6: Rodar `python -m pytest tests -q` → toda verde. Commit** (`feat(instagram): botão gerar de novo, cron de quinta e diretiva`).

---

### Task 6: Entrega em produção (com autorização)

- [ ] **Step 1: Revisão da branch inteira** (skill `superpowers:requesting-code-review`) e correção do que for real.
- [ ] **Step 2: Parar e pedir ao Danillo autorização explícita** para:
  - fazer o merge de `feature/carrossel-semanal` em `main`;
  - fazer o push;
  - fazer o redeploy **só** do serviço `blog-telegram-bot` (uuid `ksko44gg48k0wsg04sosscsc`).
  Sem um "sim", parar aqui e relatar.
- [ ] **Step 3: Depois do deploy, conferir nos logs do container:**
  - que o `crontab` instalado tem a linha de quinta (`crontab -l`, via logs/console do Coolify, só leitura);
  - que o bot respondeu a um clique de teste em [Gerar de novo].
- [ ] **Step 4: Atualizar a memória do projeto** (o que foi publicado, a versão do plugin e os commits) e o `docs/CHECKPOINT.md` do plugin, com o registro da 0.3.18.
