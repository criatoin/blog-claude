# +blog

Automação do [maisblog.com.br](https://maisblog.com.br), portal de cultura e diversão de Americana,
Santa Bárbara d'Oeste, Nova Odessa e Sumaré. Os releases chegam por e-mail, viram rascunho no
WordPress e são aprovados por botões no Telegram.

## Mapa das pastas

| Pasta | O que tem |
|---|---|
| `execution/` | Scripts Python: bot, rotinas do cron (`run_*.py`) e módulos comuns |
| `directives/` | Instruções por tarefa (o que cada rotina faz e por quê) |
| `wordpress/` | Plugins `agenda-maisblog`, `maisblog-home` e `maisblog-banners` |
| `assets/` | Fonte e logos usados nas artes |
| `tests/` | Testes do bot (os dos plugins ficam dentro de cada plugin) |
| `ferramentas/` | Verificador de segredos |
| `docs/` | Planos, desenhos, `backups/` e `arquivo/` (material antigo) |

## Como roda

Um único container (`Dockerfile`): `start.sh` instala o `crontab`, sobe o cron e deixa
`execution/telegram_bot.py` em primeiro plano. Os horários estão no `crontab`. O estado fica em `.tmp/`.
As variáveis estão listadas em `.env.example`.

## Como testar

```bash
pip install -r requirements-dev.txt
python -m pytest -q tests
python ferramentas/checar_segredos.py
```

Para bloquear commit com chave: `git config core.hooksPath .githooks`.

Os plugins têm testes PHPUnit próprios (`composer install` e `vendor/bin/phpunit` na pasta do plugin).

## Como publicar

- **Bot:** o Coolify faz o deploy automático a cada push na `main`. Ver `directives/deploy-coolify.md`.
- **Plugins:** o push não publica plugin. Eles são enviados ao WordPress pelo Novamira, com backup antes,
  conferência de SHA-1 por arquivo e limpeza do cache do LiteSpeed (ver `docs/CHECKPOINT.md`).
