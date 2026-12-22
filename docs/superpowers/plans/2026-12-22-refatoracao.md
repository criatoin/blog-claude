# Plano — refatoração do +blog (22/12/2026)

Desenho: `docs/superpowers/specs/2026-12-22-refatoracao-design.md`.
Pasta de trabalho: SOMENTE `C:/Users/Lenovo/Desktop/Projetos/blog-claude-refatoracao`
(branch `refatoracao/organizacao-2026-12`, criada de `origin/main`).

## Regras para quem executa
- Não editar nenhuma outra pasta, inclusive `+blog claude` e as outras `blog-claude-*`.
- Sem push, sem deploy, sem chamada ao WordPress, Telegram, Coolify, Gmail ou LLM. Só testes locais.
- Nunca imprimir segredos. Nunca ler `.env`.
- Não mudar: linhas de comando do `crontab`, nomes `run_*.py`, `callback_data`, nomes e formatos de `.tmp/*`,
  prompts, textos editoriais, modelos, desenho das artes.
- Bug: teste que falha primeiro, depois a correção. Não enfraquecer nem apagar teste para passar; ajustar só o
  alvo de `monkeypatch`/import quando a função mudou de módulo, e listar esses casos no relatório.
- Linha de base: 414 testes passando na `main`. Rodar a suíte inteira após cada tarefa, dividida em dois ou três
  grupos de arquivos em paralelo (`python -m pytest -q -p no:cacheprovider <arquivos>`), numa mesma chamada.
- Um commit por tarefa, mensagem em português no padrão do repositório, terminando com o seu
  `Co-Authored-By`. Antes de cada commit, conferir `git status` e o diff.

## Tarefa 1 — Juntar bot e plugins
`git merge --no-ff feature/agenda-maisblog`. Há três conflitos: `execution/run_releases.py`,
`execution/wp_publish.py`, `tests/test_agenda_eventos.py`. Nos três, o lado certo é o HEAD (main), que contém a
triagem e `agenda_semana`. Depois do merge, `git diff origin/main -- execution tests crontab start.sh Dockerfile
requirements.txt directives` deve sair vazio; qualquer diferença precisa ser explicada, e na dúvida vale a main.
Os três diretórios de `wordpress/` devem ficar idênticos aos de `feature/agenda-maisblog`.

## Tarefa 2 — Segredos
1. Trocar o token do Coolify por `<COOLIFY_API_KEY>` em `docs/plans/2026-03-10-arte-ig-pillow.md` (linha ~659) e
   `docs/superpowers/plans/2026-05-11-editorial-upgrade.md` (linha ~1158).
2. `.gitignore`: `.env.*` com exceção `!.env.example`, `tokens.txt`, `keys.txt`, `*.pem`, `token*.json`,
   `.superpowers/`, `.pytest_cache/`.
3. `ferramentas/checar_segredos.py`: varre os arquivos versionados (`git ls-files`) ou, com `--staged`, o conteúdo
   em stage. Padrões: Coolify (`\d+\|` + 40 ou mais alfanuméricos), GitHub (`ghp_`, `github_pat_`), OpenRouter,
   OpenAI, Groq, Google (`AIza`, `GOCSPX-`, `1//0`), Telegram, chave privada PEM. Mostra arquivo, linha e tipo,
   NUNCA o valor. Sai com 1 se achar. Ignora binários.
4. `.githooks/pre-commit` chamando o verificador com `--staged`. Não ativar `core.hooksPath` (fica para a revisão).
5. `tests/test_sem_segredos.py`: o repositório está limpo; cada padrão é detectado; a saída não contém o valor.
   Montar os exemplos falsos por concatenação, para o próprio teste não disparar o verificador.

## Tarefa 3 — Módulos comuns
Em `execution/`:
- `config.py`: raiz do projeto, pasta `.tmp`, fuso `America/Sao_Paulo`, `VALID_CATEGORY_IDS`, `CATEGORY_NAMES`.
- `estado.py`: `ler_json(caminho, padrao)`; `salvar_json(caminho, dados)` atômico (arquivo temporário +
  `os.replace`); `trava(caminho, esperar)` entre processos, liberada pelo sistema se o processo morrer (`fcntl` no
  Linux, `msvcrt` no Windows); `atualizar_json(caminho, padrao, funcao)` que lê, altera e grava dentro da trava.
  JSON corrompido: copiar para `<nome>.corrompido`, avisar no stderr e devolver o padrão, nunca sobrescrever calado.
- `telegram_api.py`: token, chat, chamada à API (com `poll_timeout` e tratamento de erro) e `escapar` MarkdownV2.
- `processos.py`: `rodar` e `rodar_json`, sempre com `sys.executable`, UTF-8 e `cwd` na raiz.
- `google_oauth.py`: credenciais repetidas em `ga_report.py` e `gsc_report.py`, preservando escopos e token.
Criar com testes próprios, inclusive concorrência real (dois processos gravando no mesmo arquivo sem perda).
Trocar as cópias por esses módulos só quando o comportamento for igual. Funções homônimas com lógica diferente
(`_data`, `_hora`, `_quando`, `_norm`) ficam onde estão.

## Tarefa 4 — Bugs
1. **Falso sucesso.** `telegram_notify._execute_action`: se publicar ou mandar para a lixeira falhar (código de
   saída, JSON inválido ou exceção), responder `❌ Não consegui publicar/descartar o post #N. Tente de novo.`,
   devolver `ok: False` e não registrar decisão. `telegram_bot._handle_approval`: com `ok: False`, manter pendência
   e botões.
2. **Escrita concorrente.** Todas as mudanças em `pending_approvals`, `pending_images`, `pending_agenda`,
   `pending_pautas`, `processed_emails` e `alertas_enviados` passam por `atualizar_json`. Não segurar a trava
   durante chamadas de rede.
3. **Origem.** No laço do bot, ignorar mensagem com foto e callback cujo `chat.id` não seja `TELEGRAM_CHAT_ID`
   (callback responde "Não autorizado").
4. **Foto.** `_handle_photo_message`: tratar falha de rede ou HTTP no download sem perder a pendência.
5. **Ciclos sobrepostos.** `run_releases.main`: trava não bloqueante; se outro ciclo estiver rodando, registrar no
   log e sair com 0.
6. **Caminhos.** Constantes `.tmp` de `telegram_notify.py` ancoradas na raiz; remover os remendos em
   `run_lista_mensal.py` e `run_relatorio_seo.py`.

## Tarefa 5 — Dividir e enxugar
- `telegram_notify.py`: separar pendências (`telegram_pendencias.py`), cards (`telegram_cards.py`) e ações
  (`telegram_acoes.py`), deixando nele a linha de comando com os mesmos subcomandos e argumentos.
- Remover `cmd_listen`/`--listen` se nada no código, cron ou diretivas ativas usar (disputa `getUpdates` com o bot).
- `run_releases.processar_email`: extrair as etapas em funções nomeadas, na mesma ordem e com os mesmos efeitos.
- `editorial.py`: dividir só se houver fronteira clara (prompts/constantes x lógica); não alterar nenhum prompt.
- `--sheets-row-id`: tornar opcional, padrão `0`, e parar de passar. O `callback_data` mantém os 3 campos.
- Mover constantes de categoria para `config.py`.

## Tarefa 6 — Arquivos e documentação
- `git mv` para `docs/arquivo/`: `agents/`, `masterplan.md`, `Release Automático +blog - Texto.json`.
- `git mv` dos `docs/backup-*` para `docs/backups/`, corrigindo as referências.
- `logos/` x `assets/logo/`: conferir o que o código usa; só unificar se todos os caminhos forem atualizados.
- `.env.example`: refletir as variáveis que o código lê; tirar Sheets, Supabase e Instagram se não houver uso.
- `requirements.txt`: limite superior por versão principal (`Pillow>=10,<14` etc.); `requirements-dev.txt` com pytest.
- `.dockerignore`: `docs`, `tests`, `wordpress`, `ferramentas`, `.githooks`, `.env.*`, `tokens.txt`. Conferir que
  nada em `execution/` lê essas pastas em produção.
- `README.md` curto: o que é, mapa das pastas, como roda, como testar, como publicar bot e plugins.
- `CLAUDE.md`: preservar o texto e acrescentar no fim "Mapa deste projeto" (módulos, regra de uma só `main`,
  deploy automático ligado, nunca escrever chaves em documentos).
- `directives/deploy-coolify.md`: tirar Sheets e registrar o deploy automático pela `main`.

## Entrega
Relatório com: commits, resultado final dos testes, diferenças de comportamento, testes ajustados e por quê,
tamanho dos arquivos antes e depois, e tudo que não foi feito ou ficou em dúvida.
