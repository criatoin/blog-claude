# Deploy no Coolify — +blog autônomo

## Como o deploy acontece
O deploy automático está ligado: **todo push na `main` publica o bot**. Só faça push na `main` com
autorização explícita. Push em outras branches não publica nada. Os plugins WordPress não são
publicados por esse deploy (ver `README.md`).

## Antes do push
```bash
python -m pytest -q tests
python ferramentas/checar_segredos.py
```

## Configuração no Coolify
Um único serviço, construído pelo `Dockerfile` a partir da branch `main`.
As variáveis de ambiente são as de `.env.example`, configuradas no painel do Coolify.
Não alterar variáveis, reiniciar ou redeployar sem autorização.

## Depois do deploy
Os logs do serviço devem mostrar o `.env` gerado para o cron e
`[bot] Telegram bot daemon iniciado`.

## Estrutura do container
```
start.sh
├── Recria token.json se GMAIL_TOKEN_B64 existir
├── Exporta as variáveis para /app/.env (o cron não as herda)
├── Instala o crontab e sobe o cron (background)
└── Sobe telegram_bot.py (foreground — mantém o container vivo)
```
Os horários das rotinas estão no arquivo `crontab`.

## Redeploy manual
Pelo painel do Coolify, só com autorização. A chave da API nunca vai para documentos: use `<COOLIFY_API_KEY>`.
