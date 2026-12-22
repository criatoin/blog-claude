# Agenda automática a partir dos releases — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Cada release que chega vira, sozinho, card no Telegram com os eventos gratuitos dele prontos para a agenda; o Danillo aperta [Publicar na agenda] ou [Descartar].

**Architecture:** Plugin `agenda-maisblog` ganha término opcional e três rotas REST protegidas (importar, publicar, descartar). O pipeline Python ganha `execution/agenda_eventos.py` (IA extrai, código valida), chamado em `run_releases.py` logo após `extrair_fatos`; o card e os botões são um tipo novo no `telegram_notify.py`/`telegram_bot.py`.

**Tech Stack:** PHP 8 / WordPress (PHPUnit via wp-env), Python 3.11 (pytest 8, requests), OpenRouter via `llm_call.py`, Telegram Bot API.

**Spec:** `docs/superpowers/specs/2026-12-11-agenda-automatica-releases-design.md`

## Global Constraints
- Tudo na branch `feature/agenda-maisblog` (pipeline e plugin estão nela; a `main` está atrás). Commits locais por task; push só na Task 8.
- Cidades aceitas (slug): `americana`, `santa-barbara-doeste`, `nova-odessa`. Sumaré nunca.
- Categorias da agenda (slug): `cultura`, `curso-oficina`, `esporte`, `feira`, `festa`, `gastronomia`, `infantil`, `show`, `teatro`.
- Evento pago nunca entra. Preço não informado entra com alerta "preço não informado"; ao publicar fica gratuito.
- Sem cunho político: não entram agenda de prefeito/vereadores, atos, audiências, sessões da Câmara, posses; inauguração só se cultural/artística/diversão.
- Sem data, horário de início ou local → pulado (só log). Campanha sem evento → pulada.
- Término vazio: ocorrência termina às 00:00 do dia seguinte; o site mostra só o início.
- Passo da agenda nunca derruba o post do blog (try/except no chamador, só log).
- Chamadas de IA custam crédito: testes unitários sem rede; teste com IA real só na Task 8, uma vez, e perguntar ao Danillo antes de repetir se falhar.
- Coolify: o redeploy do `blog-telegram-bot` só com autorização explícita do Danillo na hora (CLAUDE.md do projeto). Nada do n8n nem de outros serviços.
- Textos para o usuário em português do Brasil, sem travessão como pontuação no texto do site/card.
- Baseline Python: `tests/test_fact_check.py::test_tudo_suportado_aprova` e `::test_risco_intermediario_vira_alerta` já falham antes deste plano; não são regressão.

## Review Focus
1. **Release com evento passado e futuro misturados** (Mostra de Artes: apresentações já ocorridas + exposição até 18/12): só o que ainda acontece entra; série semanal com `de` no passado começa hoje. Teste na Task 3 (`test_serie_com_inicio_passado_comeca_hoje`, `test_avulsas_descarta_datas_passadas`).
2. **Nome de local com aspas/acentos diferentes** ("Teatro Municipal Lulu Benencase" × "Teatro Municipal “Lulu Benencase”"): casa com o existente, não cria duplicado. Teste na Task 2 (`test_importar_casa_local_com_aspas_e_acentos`).
3. **Mesmo release processado duas vezes** (release que não virou post passa de novo toda hora): nenhum evento nem card novo. Testes nas Tasks 2 (`test_importar_mesma_chave_devolve_existente`) e 6 (`test_card_so_quando_novo`).
4. **IA devolve político ou pago marcado como ok**: o código barra pelas palavras de bloqueio e pelo campo `preco`. Teste na Task 3 (`test_palavra_de_bloqueio_barra_mesmo_com_ia_ok`).
5. **Botão apertado duas vezes / evento já publicado ou apagado no painel**: resposta clara, sem erro 500. Teste na Task 2 (`test_publicar_evento_que_nao_e_de_release_recusa`, `test_publicar_duas_vezes_e_idempotente`).

---

### Task 1: Término opcional no plugin

**Files:**
- Modify: `wordpress/agenda-maisblog/includes/Recorrencia.php` (`validar_horas`, `ocorrencia`)
- Modify: `wordpress/agenda-maisblog/includes/Admin/EventoRegraCampos.php` (rótulos "Termina às (opcional)"; dica da meia-noite passa a: "Sem término, o evento aparece só com o horário de início. Se termina depois da meia-noite, é só colocar o horário (ex.: 02:00).")
- Modify: `wordpress/agenda-maisblog/includes/Seo.php:118` (sem `endDate` quando a regra do evento não tem término)
- Modify (se o teste mostrar): `wordpress/agenda-maisblog/includes/Calendario.php` (`dias_da_ocorrencia`)
- Test: `wordpress/agenda-maisblog/tests/TestRecorrencia.php`, `tests/TestSeoAgenda.php`, `tests/TestCalendario.php` (ou o arquivo de testes do calendário existente)

**Interfaces:**
- Produces: regra com `hora_fim === ''` é válida em `unico`, `semanal`, `mensal` e em cada linha de `avulsas`; `Recorrencia::gerar()` devolve `fim = (data + 1 dia) 00:00:00` nesses casos. `hora_inicio` continua obrigatória.

- [ ] **Step 1: Testes que falham**
  - `test_hora_fim_vazia_e_valida`: `Recorrencia::validar(['tipo'=>'unico','data'=>'2026-12-20','hora_inicio'=>'18:00','hora_fim'=>''], tz)` é `null`.
  - `test_hora_fim_vazia_termina_meia_noite`: `gerar()` da mesma regra → `[['inicio'=>'2026-12-20 18:00:00','fim'=>'2026-12-21 00:00:00']]`.
  - `test_hora_inicio_vazia_continua_invalida`: `hora_inicio=''` → `'Horário inválido.'`.
  - `test_avulsas_linha_sem_fim`: avulsas com uma linha sem `hora_fim` valida e gera fim 00:00 do dia seguinte.
  - `test_seo_sem_end_date_quando_sem_fim`: JSON-LD do evento com regra sem fim não contém `endDate`; com fim, contém.
  - `test_calendario_sem_fim_ocupa_so_o_dia`: ocorrência `2026-12-20 18:00` → `2026-12-21 00:00` aparece só no dia 20 da grade.
- [ ] **Step 2:** `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit --filter "hora_fim|sem_fim|sem_end_date"` → FAIL.
- [ ] **Step 3: Implementar.** `validar_horas`: `hora_fim` aceita `''` ou HH:MM. `ocorrencia`: `$hf === ''` → fim = data+1 dia 00:00. Seo: omitir `endDate` quando `get_post_meta($id,'_agenda_regra',true)['hora_fim'] === ''` (para avulsas, quando a linha da ocorrência não tem fim; se ficar complexo, omitir quando o fim é exatamente 00:00 do dia seguinte ao início). `Formato::horario` já esconde fim de outro dia: não mexer.
- [ ] **Step 4:** mesmo filtro → PASS; depois a suíte inteira (`vendor/bin/phpunit`, ~9 min) → OK.
- [ ] **Step 5: Commit** `feat(agenda): termino opcional (sem fim, aparece so o inicio)`.

### Task 2: Rotas REST de importação

**Files:**
- Create: `wordpress/agenda-maisblog/includes/Rest/Importar.php` (namespace `MaisBlog\Agenda\Rest`)
- Modify: `wordpress/agenda-maisblog/includes/Plugin.php` (adicionar `Rest\Importar::iniciar();`)
- Test: `wordpress/agenda-maisblog/tests/TestImportarRest.php`

**Interfaces:**
- Consumes: `Admin\EventoMetabox::salvar(int, array, int)`, `Locais::buscar(string, int)`, Task 1 (regra sem fim).
- Produces (todas `POST`, `permission_callback`: `current_user_can('agenda_curar')`):
  - `/wp-json/agenda/v1/importar` — corpo JSON `{titulo, descricao, cidade, categoria, local:{nome, rua, numero, bairro}, regra, capa_id, chave, fonte}` → 201 `{id, novo:true, local_id, local_novo, edit_url, preview_url}`; mesma `chave` já existente → 200 `{id, novo:false, ...}`; validação falhou → 422 `{code, message}` e nada fica gravado (evento e local novo apagados).
  - `/wp-json/agenda/v1/importar/(?P<id>\d+)/publicar` → 200 `{id, status:'publish', url}`.
  - `/wp-json/agenda/v1/importar/(?P<id>\d+)/descartar` → 200 `{id, status:'trash'}`; leva junto o local se ele foi criado por esta importação e nenhum outro evento o usa.
  - Metas: `_agenda_release_chave` (string), `_agenda_fonte` = `'release'`, `_agenda_fonte_texto` (fonte), no local criado: `_agenda_criado_por_release` = id do evento.

- [ ] **Step 1: Testes que falham** (via `rest_do_request`, usuário admin; e um curador sem login → 401/403)
  - `test_sem_permissao_recusa`
  - `test_importar_cria_rascunho_validado`: status `draft`, `_agenda_gratuito` true, cidade/categoria/capa gravadas, ocorrências criadas.
  - `test_importar_cria_local_novo_publicado`: local com cidade e rua; `local_novo:true`.
  - `test_importar_casa_local_com_aspas_e_acentos`: local existente `Teatro Municipal “Lulu Benencase”` (americana) + pedido `teatro municipal lulu benencase` → mesmo `local_id`, `local_novo:false`. Mesmo nome em outra cidade não casa.
  - `test_importar_mesma_chave_devolve_existente`: segunda chamada → 200, `novo:false`, mesmo id, total de eventos inalterado.
  - `test_importar_invalido_nao_deixa_lixo`: regra inválida → 422; nenhum `agenda_evento` nem local novo sobra.
  - `test_publicar_duas_vezes_e_idempotente`: segunda chamada → 200 com `status:'publish'`.
  - `test_publicar_evento_que_nao_e_de_release_recusa`: evento sem `_agenda_release_chave` → 404 `{code:'agenda_nao_e_de_release'}`.
  - `test_descartar_leva_local_criado_e_poupa_local_em_uso`.
- [ ] **Step 2:** `--filter TestImportarRest` → FAIL.
- [ ] **Step 3: Implementar.** Casamento de local: `remove_accents`, minúsculas, tirar aspas retas/curvas e pontuação, espaços colapsados; comparar com os resultados de `Locais::buscar($nome, 20)` filtrados pela cidade. Local novo: `wp_insert_post` draft → metas `_agenda_rua/_agenda_numero/_agenda_bairro` → termo `agenda_cidade` → `wp_update_post` publish. Evento: draft, `post_content` = descricao (texto puro), `set_post_thumbnail`, `EventoMetabox::salvar($id, ['cidade','categoria','local_id','gratuito'=>'1','regra'], get_current_user_id())`. Publicar: `wp_update_post(['ID'=>$id,'post_status'=>'publish'])` e conferir `get_post_status`. Busca por chave: `get_posts(['post_type'=>'agenda_evento','post_status'=>'any','meta_key'=>'_agenda_release_chave','meta_value'=>$chave,'fields'=>'ids'])`.
- [ ] **Step 4:** filtro → PASS; suíte inteira → OK.
- [ ] **Step 5:** bump para `0.3.13` em `agenda-maisblog.php` (cabeçalho e `AGENDA_MAISBLOG_VERSAO`). Commit `feat(agenda): rotas REST para importar evento de release (0.3.13)`.

### Task 3: Extração e regras em Python (`agenda_eventos.py`)

**Files:**
- Create: `execution/agenda_eventos.py`
- Test: `tests/test_agenda_eventos.py` (padrão de `tests/test_agenda_seo.py`: `sys.path` + stubs de `requests`/`dotenv`)

**Interfaces:**
- Consumes: `llm_call.llm_call_json(system, user, model=None, max_tokens=4096) -> dict | list`.
- Produces:
  - `extrair_eventos(texto_release: str, fatos: dict) -> list[dict]` — 1 chamada de IA; devolve a lista crua do campo `eventos`. Esquema de cada item (o prompt pede exatamente isto, só fatos do release, nunca inventar): `titulo, descricao (2–4 frases, só fatos), cidade, local_nome, local_rua, local_numero, local_bairro, preco ('gratuito'|'pago'|'nao_informado'), categoria (uma das 9), tema_ok (bool), politico (bool), motivo, tipo ('unico'|'semanal'|'mensal'|'avulsas'), data, hora_inicio, hora_fim ('' se ausente), dias ([1-7], 1=segunda), ordem (1-4 ou -1), dia_semana (1-7), de, ate, datas ([{data, hora_inicio, hora_fim}])`. Datas `YYYY-MM-DD`; o prompt recebe a data de hoje para resolver "nesta sexta (11)".
  - `filtrar(eventos: list[dict], hoje: date) -> tuple[list[dict], list[dict]]` — `(aceitos, recusados)`. Aceito ganha `regra` (formato do plugin), `cidade` (slug), `alertas: list[str]`. Recusado ganha `motivo_recusa`.
  - `chave(email_id: str, evento: dict) -> str` — `sha1(f"{email_id}|{titulo normalizado}|{primeira data}")[:16]`.
  - `PALAVRAS_BLOQUEIO: tuple[str, ...]` — inclui no mínimo: `prefeito`, `prefeita`, `vereador`, `vereadora`, `câmara municipal`, `audiência pública`, `sessão solene`, `sessão ordinária`, `posse`, `ato público`, `inauguração de obra`, `pré-candidat`, `partido`.

- [ ] **Step 1: Testes que falham** (todos sem rede; `hoje = date(2026,12,11)`)
  - `test_gratuito_futuro_aceito`: único 2026-12-17 22:00–19:00, americana → aceito, `regra == {'tipo':'unico','data':'2026-12-17','hora_inicio':'22:00','hora_fim':'19:00'}`, `alertas == []`.
  - `test_pago_recusado`; `test_preco_nao_informado_aceito_com_alerta` (`'preço não informado' in alertas`).
  - `test_sem_fim_alerta`: `hora_fim ''` → aceito, `'término não informado' in alertas`, `regra['hora_fim'] == ''`.
  - `test_sumare_recusado`; `test_cidade_com_acento_vira_slug` (`"Santa Bárbara d’Oeste"` → `santa-barbara-doeste`).
  - `test_politico_recusado`; `test_palavra_de_bloqueio_barra_mesmo_com_ia_ok` (título "Prefeito entrega praça", `politico=False`, `tema_ok=True` → recusado).
  - `test_tema_fora_recusado`; `test_sem_hora_inicio_recusado`; `test_sem_local_recusado`.
  - `test_passado_recusado`: único 2026-12-10 → recusado.
  - `test_serie_com_inicio_passado_comeca_hoje`: semanal de 2026-12-01 até 2026-12-18 → `regra['de'] == '2026-12-11'`.
  - `test_serie_acima_de_12_meses_recusada`.
  - `test_avulsas_descarta_datas_passadas`: [10/12, 12/12, 13/12] → regra só com 12 e 13; todas passadas → recusado.
  - `test_categoria_fora_da_lista_vira_cultura`.
  - `test_chave_estavel`: mesma entrada → mesma chave; título com acento/caixa diferente → mesma chave.
  - `test_extrair_eventos_usa_resposta_da_ia` (monkeypatch em `llm_call_json` devolvendo `{'eventos':[...]}`) e `test_extrair_eventos_ia_falha_devolve_vazio` (exceção → `[]`).
- [ ] **Step 2:** `python -m pytest tests/test_agenda_eventos.py -v` → FAIL (módulo não existe).
- [ ] **Step 3: Implementar** as quatro peças acima; normalização com `unicodedata`.
- [ ] **Step 4:** mesmo comando → PASS; `python -m pytest tests -q` → só as 2 falhas de baseline.
- [ ] **Step 5: Commit** `feat(pipeline): extracao e regras de eventos para a agenda`.

### Task 4: Comandos do WordPress no `wp_publish.py`

**Files:**
- Modify: `execution/wp_publish.py`
- Test: `tests/test_wp_publish_agenda.py`

**Interfaces:**
- Consumes: rotas da Task 2; `get_config()`, `_check_response()`, `upload_image()` já existentes.
- Produces: `agenda_importar(payload: dict) -> dict`, `agenda_publicar(evento_id: int) -> dict`, `agenda_descartar(evento_id: int) -> dict`. Erro HTTP → `{'ok': False, 'status': int, 'message': str}` (sem exceção); sucesso → corpo da rota + `'ok': True`. Subcomandos CLI `agenda-importar --data JSON`, `agenda-publicar --id N`, `agenda-descartar --id N`.

- [ ] **Step 1: Testes que falham** com `requests.post` monkeypatched: URL certa (`{WP_URL}/wp-json/agenda/v1/importar`, `.../importar/42/publicar`, `.../descartar`), auth da aplicação, JSON enviado; 422 vira `{'ok':False,'status':422,'message':...}`.
- [ ] **Step 2:** `python -m pytest tests/test_wp_publish_agenda.py -v` → FAIL.
- [ ] **Step 3: Implementar.**
- [ ] **Step 4:** PASS.
- [ ] **Step 5: Commit** `feat(pipeline): comandos da agenda no wp_publish`.

### Task 5: Card e botões no Telegram

**Files:**
- Modify: `execution/telegram_notify.py` (novo `cmd_send_agenda`, subcomando `send-agenda --data JSON`, estado `.tmp/pending_agenda.json`)
- Modify: `execution/telegram_bot.py` (ramo `agpub:`/`agdesc:` antes do `else` de aprovação)
- Test: `tests/test_telegram_agenda.py`

**Interfaces:**
- Consumes: Task 4.
- Produces:
  - `texto_card_agenda(dados: dict) -> str` (MarkdownV2 já escapado). `dados`: `evento_id, titulo, quando (texto), onde, cidade_nome, categoria_nome, edit_url, preview_url, assunto_release, alertas`. Linhas: título em negrito; "📅 quando"; "📍 onde · cidade"; "🏷️ categoria"; "✉️ Release: assunto"; cada alerta com "⚠️"; link "Ver prévia" e "Editar no painel".
  - `teclado_agenda(evento_id: int) -> dict` → `{'inline_keyboard':[[{'text':'✅ Publicar na agenda','callback_data':f'agpub:{id}'},{'text':'🗑️ Descartar','callback_data':f'agdesc:{id}'}]]}`.
  - `cmd_send_agenda(dados: dict, foto: str = '') -> dict` envia `sendPhoto` (ou `sendMessage` sem foto) e grava `pending_agenda[message_id] = {'evento_id', 'titulo'}`.
  - Bot: `_handle_agenda_callback(action: str, evento_id: int, cb_id: str, msg_id: str, user: str) -> None` → só age se `msg_id` está no estado; chama `agenda_publicar`/`agenda_descartar`; responde o callback; remove os botões (`editMessageReplyMarkup`) e envia "✅ Publicado na agenda: URL" ou "🗑️ Descartado"; erro → mensagem com o `message` da rota e mantém os botões.
- [ ] **Step 1: Testes que falham:** `test_texto_card_tem_alertas_e_links`, `test_texto_card_escapa_markdown` (título com `(`, `.`, `-`), `test_teclado_callbacks`, `test_callback_fora_do_estado_ignora`, `test_callback_publicar_chama_rota_e_limpa_estado` (monkeypatch de `agenda_publicar` e `_api`), `test_callback_erro_mantem_botoes`.
- [ ] **Step 2:** `python -m pytest tests/test_telegram_agenda.py -v` → FAIL.
- [ ] **Step 3: Implementar** (reusar `_escape`, `_api`, `_load_json/_save_json` do bot).
- [ ] **Step 4:** PASS.
- [ ] **Step 5: Commit** `feat(bot): card da agenda com Publicar e Descartar`.

### Task 6: Ligar no pipeline de releases

**Files:**
- Modify: `execution/agenda_eventos.py` (orquestrador `processar_release`)
- Modify: `execution/run_releases.py` (chamar depois do passo 1/7)
- Test: `tests/test_agenda_eventos.py` (casos novos)

**Interfaces:**
- Consumes: Tasks 3–5; `run_releases._pipeline_imagem(email, slug, titulo, fatos) -> {'cover_path', ...}`.
- Produces: `processar_release(email: dict, texto: str, fatos: dict, hoje: date, capa: Callable[[], str], dry_run: bool = False) -> dict` → `{'aceitos': int, 'cards': int, 'recusados': [{'titulo','motivo_recusa'}], 'erros': [str]}`. `capa` é chamada no máximo uma vez por release (só se houver aceito) e devolve o caminho da foto ou `''`.
  - Fluxo por aceito: foto → `upload_image` → `capa_id`; `agenda_importar(payload)`; card **só se** `novo` é true; `local_novo` vira alerta "local novo cadastrado"; `quando` em texto legível (ex.: "qui 17/12, 22h" / "seg a sex, 9h às 17h, até 18/12").
  - Sem foto: não importa; manda texto "📷 Evento para a agenda sem foto: TÍTULO (release: ASSUNTO). Para entrar, cadastre pelo painel." **(decisão do plano: o fluxo "vou enviar foto" do bot fica para depois; o spec deixava ao construtor e ele é bem maior que o resto)**.
  - `dry_run=True`: extrai e filtra, não chama site nem Telegram.
  - Em `run_releases.processar_email`: logo após `fatos = extrair_fatos(body_text)`, `try: agenda_eventos.processar_release(email, body_text, fatos, date.today(), capa=lambda: _pipeline_imagem(email, f"agenda-{email_id}")['cover_path'], dry_run=dry_run) except Exception as e: print(...)`; log de quantos aceitos/recusados.
- [ ] **Step 1: Testes que falham** (tudo mockado): `test_processar_cria_e_manda_card`, `test_card_so_quando_novo` (importar devolve `novo:false` → 0 cards), `test_capa_chamada_uma_vez_para_varios_eventos`, `test_sem_foto_avisa_e_nao_importa`, `test_erro_no_site_nao_levanta` (importar `ok:False` → vai para `erros`, sem exceção), `test_dry_run_nao_chama_site`, `test_run_releases_segue_se_agenda_explode` (monkeypatch `processar_release` levantando; `processar_email` continua até o passo de relevância).
- [ ] **Step 2:** `python -m pytest tests/test_agenda_eventos.py -v` → FAIL nos novos.
- [ ] **Step 3: Implementar.**
- [ ] **Step 4:** PASS; `python -m pytest tests -q` → só as 2 falhas de baseline.
- [ ] **Step 5: Commit** `feat(pipeline): eventos dos releases entram na agenda via card`.

### Task 7: Diretiva

**Files:**
- Create: `directives/release-to-agenda.md` (autorizado pela aprovação do spec)

- [ ] **Step 1:** Escrever a SOP: objetivo, regras de entrada (copiar de Global Constraints), fluxo, arquivos, rotas, estado `.tmp/pending_agenda.json`, como testar sem gastar crédito, o que fazer com evento sem foto, aprendizados a registrar.
- [ ] **Step 2: Commit** `docs: diretiva release-to-agenda`.

### Task 8: Publicar e teste real

- [ ] **Step 1:** Suíte PHP inteira e `python -m pytest tests -q` verdes (salvo baseline).
- [ ] **Step 2: Plugin para produção** por Novamira, no padrão do deploy 043 (`C:/Users/Lenovo/AppData/Local/Temp/claude/s/459088072260/scratchpad/043/deploy043.cjs`): arquivos alterados nas Tasks 1–2 (inclui `includes/Rest/Importar.php` novo e `agenda-maisblog.php`), conferência do conteúdo em produção contra o HEAD anterior ignorando `\r`, backup, `sha_ok` em todos, purge. Conferir com curl: `POST /wp-json/agenda/v1/importar` sem auth → 401.
- [ ] **Step 3: Permissão do usuário de aplicação:** com Novamira (leitura), confirmar que o usuário de `WP_USER` tem `agenda_curar`. Se não tiver, parar e perguntar ao Danillo.
- [ ] **Step 4: Teste real, 1 vez (gasta crédito: avisar antes):** rodar `processar_release` local com o e-mail do "Show solidário" ou outro release recente com evento futuro gratuito, `dry_run=False`, apontando para produção. Esperado: rascunho criado, card no Telegram. Danillo aperta Descartar (ou Publicar, se o evento ainda for futuro). Conferir que a rota respondeu e o card perdeu os botões.
- [ ] **Step 5: Branch no Coolify (leitura):** pela API do Coolify, ler qual branch o serviço `blog-telegram-bot` (uuid `ksko44gg48k0wsg04sosscsc`) usa. `git push origin feature/agenda-maisblog`. Se o serviço usa outra branch, parar e perguntar.
- [ ] **Step 6: Redeploy:** pedir autorização explícita ao Danillo; com o ok, redeploy só desse serviço e acompanhar até `running`. Conferir nos logs a próxima execução do cron (`[run_releases]` + linha da agenda).
- [ ] **Step 7:** Registrar em `docs/CHECKPOINT.md` e na memória do projeto. Commit `docs(agenda): registro 044 (agenda automatica dos releases)`.
