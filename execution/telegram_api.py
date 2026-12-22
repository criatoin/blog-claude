"""Acesso à Bot API do Telegram, comum ao bot e aos envios."""
import os
import sys

import requests


def _obrigatoria(nome: str) -> str:
    valor = os.getenv(nome, "")
    if not valor:
        print(f"Erro: {nome} não configurado", file=sys.stderr)
        sys.exit(1)
    return valor


def token() -> str:
    return _obrigatoria("TELEGRAM_BOT_TOKEN")


def chat_id() -> str:
    return _obrigatoria("TELEGRAM_CHAT_ID")


def chamar(method: str, poll_timeout: int = 0, http_timeout: int | None = None, **kwargs) -> dict:
    """
    Chama a Bot API. Erro de rede ou resposta sem JSON levanta exceção.
    poll_timeout: tempo de long polling do getUpdates (o timeout HTTP fica 10s acima).
    """
    url = f"https://api.telegram.org/bot{token()}/{method}"
    resp = requests.post(url, timeout=http_timeout or max(30, poll_timeout + 10), **kwargs)
    data = resp.json()
    if not data.get("ok"):
        print(f"Telegram API erro em {method}: {data}", file=sys.stderr)
    return data


def chamar_seguro(method: str, http_timeout: int | None = None, **kwargs) -> dict:
    """Como chamar(), mas devolve {"ok": False} em vez de levantar (usado pelo bot)."""
    try:
        return chamar(method, http_timeout=http_timeout, **kwargs)
    except requests.exceptions.Timeout:
        print(f"[telegram] Timeout em {method}", file=sys.stderr)
    except Exception as e:  # noqa: BLE001
        # a exceção do requests traz a URL, que contém o token
        print(f"[telegram] Erro em {method}: {str(e).replace(token(), '<token>')}", file=sys.stderr)
    return {"ok": False}


def escapar(texto: str) -> str:
    """Escapa caracteres especiais do MarkdownV2 do Telegram."""
    especiais = "\\_*[]()~`>#+-=|{}.!"
    return "".join(f"\\{c}" if c in especiais else c for c in texto)
