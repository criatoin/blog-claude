"""
run_carrossel_semanal.py — Carrossel semanal da agenda (Instagram) entregue no Telegram.

Fluxo: janela quinta→quarta → GET agenda/v1/semana → organizar → desenhar (Pillow)
→ álbum de documentos + legenda no Telegram. Sem custo de API paga.

Uso:
    python execution/run_carrossel_semanal.py
"""
from __future__ import annotations

import html
import shutil
import sys
from datetime import date, timedelta
from pathlib import Path

from dotenv import load_dotenv

RAIZ = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(RAIZ))
sys.path.insert(0, str(RAIZ / "execution"))

load_dotenv()

import telegram_notify  # noqa: E402
import wp_publish  # noqa: E402
from execution.carrossel_agenda import legenda, organizar  # noqa: E402
from execution.carrossel_desenho import desenhar  # noqa: E402

PASTA_BASE = RAIZ / ".tmp" / "carrossel"


def _log(msg: str) -> None:
    print(f"[carrossel] {msg}", file=sys.stderr)


def janela(hoje: date) -> tuple[date, date]:
    """A quinta (hoje, se for quinta; senão a próxima) e a quarta seguinte (+6 dias)."""
    de = hoje + timedelta(days=(3 - hoje.weekday()) % 7)
    return de, de + timedelta(days=6)


def _avisar(texto: str) -> None:
    """Aviso best-effort no Telegram: nunca levanta."""
    try:
        telegram_notify.cmd_send_text(texto)
    except Exception as e:  # noqa: BLE001
        _log(f"não foi possível avisar no Telegram: {e}")


def main(hoje: date | None = None) -> int:
    hoje = hoje or date.today()
    de, ate = janela(hoje)
    _log(f"janela {de.isoformat()} a {ate.isoformat()}")

    dados = wp_publish.agenda_semana(de, ate)
    if not dados.get("ok"):
        _log(f"rota indisponível: {dados}")
        _avisar(
            "⚠️ Carrossel da agenda não gerado: o site respondeu "
            f"{html.escape(str(dados.get('status')))} ({html.escape(str(dados.get('message')))})."
        )
        return 1

    try:
        c = organizar(dados)
        if not c.slides:
            _log("semana vazia")
            telegram_notify.cmd_send_text(
                f"Agenda de {de:%d/%m} a {ate:%d/%m} vazia: nenhum evento para o carrossel."
            )
            return 0

        pasta = PASTA_BASE / de.isoformat()
        if pasta.exists():
            shutil.rmtree(pasta)
        pasta.mkdir(parents=True)

        arquivos = desenhar(c, pasta)
        res = telegram_notify.cmd_send_carrossel(arquivos, legenda(c), c.periodo)
    except Exception as e:  # noqa: BLE001 — qualquer falha vira aviso, nunca traceback mudo
        _log(f"falha: {e!r}")
        _avisar(f"⚠️ Carrossel da agenda: falha ao gerar ou enviar ({html.escape(str(e)[:300])}).")
        return 1
    _log(f"{len(arquivos)} slides enviados: {res}")
    return 0 if res.get("ok") else 1


if __name__ == "__main__":
    sys.exit(main())
