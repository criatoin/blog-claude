# Plano: trocar CREATIVE_MODEL e alertar no Telegram quando o LLM falhar (10/12/2026)

Autor: Opus (planeja). Executor: Sonnet. Projeto: `C:\Users\Lenovo\Desktop\Projetos\+blog claude` (só este projeto).
O Danillo autorizou: trocar a variável `CREATIVE_MODEL` do app `blog-telegram-bot` no Coolify e fazer o redeploy desse app.
Ele não quer refazer os 19 rascunhos vazios. Não toque neles.

## Contexto (diagnóstico já feito, não refaça)
- No Coolify (app uuid `ksko44gg48k0wsg04sosscsc`), `CREATIVE_MODEL=google/gemini-2.5-flash` existe em duas linhas: a normal e a de preview. Esse modelo saiu do OpenRouter, e cada chamada dá `404 Not Found`.
- `editorial.gerar_conteudo` captura a exceção e devolve `_FALLBACK`: `html` vazio, `titulo_site` vazio e a chave `_fallback`. `run_releases.processar_email` segue em frente mesmo assim e cria um rascunho vazio no WP.
- Resultado: desde 01/12, 19 rascunhos vazios, e ninguém foi avisado.
- `deepseek/deepseek-v4-pro` existe no OpenRouter e já é o padrão no código (`execution/llm_call.py`, `DEFAULT_CREATIVE_MODEL`).

## Regras invioláveis
- Leia `CLAUDE.md` do projeto e `C:\Users\Lenovo\.claude\CLAUDE.md`.
- No Coolify, mexa **só** no app `ksko44gg48k0wsg04sosscsc` e **só** na variável `CREATIVE_MODEL`.
- Nunca toque no n8n, no Postgres dele nem em outro serviço.
- Nunca imprima segredos. A chave do Coolify está em `.env` (`COOLIFY_API_KEY`, `COOLIFY_BASE_URL`). Leia com um script node que não a imprima.
- Não apague nem altere rascunhos no WordPress.
- Não rode o pipeline real à mão (`run_releases.py` sem `--dry-run`), porque gasta crédito. Os testes usam mocks.
- O deploy sai do branch `main` do GitHub (`criatoin/blog-claude`). O diretório de trabalho atual está no branch `feature/agenda-maisblog`, com 96 commits da agenda que **não podem** ir para a main. Faça o trabalho num **git worktree a partir de `origin/main`**. Não mexa no branch da agenda nem nos arquivos não rastreados (tokens.txt, assets/instagram/, .jpg, .gitignore modificado).
- `git push` local costuma falhar (sem credencial). Se falhar, envie pelo conector GitHub (`mcp__plugin_github_github__push_files`, branch `main`, owner `criatoin`, repo `blog-claude`) e confira o SHA de cada arquivo depois (`git fetch` + `git rev-parse origin/main:<arq>` contra `git hash-object <arq>` local).

## T1. Worktree
`git fetch origin && git worktree add "C:/Users/Lenovo/AppData/Local/Temp/claude/s/404063318370/scratchpad/wt-main" origin/main -b fix/alerta-modelo`.
Rode os testes atuais lá (`python -m pytest tests -q`) para ter a linha de base. Python: descubra qual comando funciona (`python`, `py`). Instale dependências de `requirements.txt` só se faltar alguma, num venv no scratchpad.

## T2. Checagem de modelos no início de cada ciclo (TDD)
Novo em `execution/llm_call.py`:
- `modelos_indisponiveis(modelos: list[str]) -> list[str]`: faz GET em `https://openrouter.ai/api/v1/models` (gratuito, sem chave), com timeout de 20 s, e devolve os ids pedidos que não estão na lista.
- Se a própria consulta falhar (rede ou HTTP), devolve `[]`. Não bloqueie o ciclo por falha dessa checagem; registre um aviso no stderr.
- `modelos_em_uso() -> list[str]`: devolve, sem duplicatas, `os.getenv("OPENROUTER_MODEL", DEFAULT_MODEL)`, `creative_model()` e `os.getenv("EDITORIAL_MODEL", "deepseek/deepseek-chat")`.

Em `execution/run_releases.py`, no `main()`, antes de buscar e-mails (e também com `--dry-run`, só que sem enviar ao Telegram):
- se houver modelo indisponível, envie um alerta ao Telegram (T4) e **encerre o ciclo** sem processar nenhum e-mail;
- o e-mail não é marcado como processado;
- saia com código 0 e um JSON de resumo com `"erro": "modelo_indisponivel"`, para o cron não fazer barulho.

Testes com `requests.get` mockado: modelo presente, modelo ausente, falha de rede (devolve `[]`).

## T3. Nunca criar rascunho vazio (TDD)
Em `run_releases.processar_email`, logo depois do passo 4/7 (`gerar_conteudo`): se `post.get("_fallback")` estiver presente **ou** `len(texto puro do post["html"]) < 200`:
- não cria o rascunho, não gera a arte nem a legenda, não chama a checagem;
- envia um alerta ao Telegram (T4) com o título do e-mail e o erro. Guarde a mensagem da exceção: mude `gerar_conteudo` para colocar em `_FALLBACK` a chave `"_erro": str(e)`, sem alterar o resto do comportamento dela;
- **não** marca o e-mail como processado, para que o próximo ciclo da hora tente de novo;
- devolve `{"email_id":…, "relevante": True, "erro": "conteudo_falhou", "detalhe": …}`. O resumo final conta isso em `"erros"`.

O mesmo vale para `run_pauta_produce.py` se ele tiver o mesmo padrão de fallback silencioso. Confira e aplique só se for o mesmo caso; se for diferente, anote no registro e não mexa.

Testes: mock de `gerar_conteudo` devolvendo `_FALLBACK` faz `wp_publish create` **não** ser chamado, o alerta ser chamado e `_mark_processed` **não** ser chamado. O caminho feliz continua criando o rascunho.

## T4. Alerta sem spam
Em `execution/telegram_notify.py`, crie `cmd_send_alert(chave: str, mensagem: str) -> dict`:
- usa a mesma API de `cmd_send_text`;
- deduplica por `chave` em `.tmp/alertas_enviados.json` (`{chave: timestamp}`). Se a mesma chave tiver sido enviada há menos de 6 h, não reenvia e devolve `{"enviado": False, "motivo": "repetido"}`;
- texto começa com `⚠️ Automação +blog com problema`, diz o que falhou em português simples e o que fazer. Exemplo: "o modelo X não existe mais no OpenRouter: trocar CREATIVE_MODEL no Coolify". Escape HTML como as outras mensagens;
- subcomando de linha de comando `send-alert --chave K --mensagem M`, seguindo o padrão dos outros.

Chaves: `modelo_indisponivel:<id>` e `conteudo_falhou:<primeiros 80 caracteres do erro>`. Erros iguais em vários e-mails geram 1 alerta, não 10.
Testes: a deduplicação funciona (2ª chamada dentro de 6 h não chama a API; depois de 6 h chama).

## T5. Diretiva e registro
- Em `directives/release-to-post.md`, acrescente uma seção curta "Falha do modelo de texto". Ela diz que o ciclo checa os modelos no início, que um rascunho vazio nunca é criado, que vai um alerta ao Telegram (deduplicado por 6 h) e que o e-mail é tentado de novo na hora seguinte. Inclua o aprendizado: modelos do OpenRouter somem sem aviso, e `CREATIVE_MODEL` no Coolify sobrescreve o padrão do código.
- Crie o registro `docs/superpowers/plans/2026-12-10-alerta-modelo-registro.md` com o que foi feito, os testes, o SHA do commit, o deploy e como desfazer. Copie este plano para `docs/superpowers/plans/2026-12-10-alerta-modelo.md`.
- Rode a suíte inteira. Tudo verde antes do commit.
- Faça um commit na `fix/alerta-modelo` terminando com `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Leve-o para a main do GitHub, por fast-forward sobre `origin/main`: `git push origin fix/alerta-modelo:main`, ou pelo conector (T1, regras).

## T6. Coolify: variável e redeploy
1. **Horário:** o cron roda na hora cheia, de seg a sex, das 8h às 18h (Brasília). Baixe o log (`GET /api/v1/applications/<uuid>/logs?lines=300`) e só faça o deploy se o ciclo atual tiver terminado: o fim do log mostra o JSON de `"resumo"` ou mensagens do bot. Evite os minutos :55 a :10.
2. **Variável:** `GET /api/v1/applications/<uuid>/envs` e localize as linhas com `key == "CREATIVE_MODEL"`, a normal e a de preview. Atualize as duas para `deepseek/deepseek-v4-pro` com `PATCH /api/v1/applications/<uuid>/envs`, corpo `{"key":"CREATIVE_MODEL","value":"deepseek/deepseek-v4-pro","is_preview":false}` e depois `is_preview:true`. Releia e confirme as duas. Imprima só a key e o value **dessa** variável.
3. **Deploy:** `GET /api/v1/deploy?uuid=<uuid>&force=true`. Se der 405, use POST. Acompanhe por `GET /api/v1/deployments/<deployment_uuid>` até `finished`, em segundo plano se demorar.
4. **Confira:**
   - `GET /api/v1/applications/<uuid>` mostra `running`;
   - o log novo tem o bot iniciado e o commit do deploy, que deve ser o SHA novo da main;
   - rode `python -c` dentro do worktree com `modelos_indisponiveis(["deepseek/deepseek-v4-pro","deepseek/deepseek-chat"])` e confira que devolve `[]`.
5. **Se o deploy falhar:** volte a variável para o valor antigo **só** se o app não subir, e reporte. Não tente uma 4ª correção sem falar com o Opus.

## T7. Verificação no próximo ciclo real (sem disparar nada à mão)
Depois da próxima hora cheia (se ainda for antes das 18h; se não, pule e diga isso), baixe o log e confirme:
- nenhum `404 Client Error`;
- se houve release relevante: `Rascunho #N criado` e `SEO gravado`. Confira por GET (leitura) que o `content.raw` do rascunho N tem mais de 800 caracteres;
- se não houve release relevante, diga isso.

## T8. Relatório final ao Opus
Em português: o que mudou (arquivos), testes (contagem antes e depois), SHA na main, valor final de `CREATIVE_MODEL` (normal e preview), id e status do deploy, resultado do T7 e como desfazer. Inclua qualquer coisa fora do plano que você tenha feito ou deixado de fazer. Remova o worktree no fim (`git worktree remove`) só depois de tudo empurrado e conferido.
