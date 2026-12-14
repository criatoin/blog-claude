"""
registro.py — Log append-only (JSON Lines) das decisões do pipeline de releases.

Arquivo: PROJECT_DIR/.tmp/decisoes.jsonl (ancorado no projeto: o cron roda com cwd diferente de /app).
Cada linha: {"ts": ISO America/Sao_Paulo, "evento": "...", ...dados}

Eventos usados: email_descartado, rascunho_criado, erro_pipeline, ciclo_releases, decisao_humana.
registrar() NUNCA levanta exceção: registro é observabilidade, não pode derrubar o pipeline.
"""

import json
import sys
from datetime import datetime
from pathlib import Path
from zoneinfo import ZoneInfo

PROJECT_DIR = Path(__file__).resolve().parent.parent
ARQUIVO = PROJECT_DIR / ".tmp" / "decisoes.jsonl"
FUSO = ZoneInfo("America/Sao_Paulo")


def registrar(evento: str, **dados) -> None:
    """Acrescenta um evento ao log. Nunca levanta exceção."""
    try:
        linha = {"ts": datetime.now(FUSO).isoformat(timespec="seconds"), "evento": evento, **dados}
        ARQUIVO.parent.mkdir(parents=True, exist_ok=True)
        with ARQUIVO.open("a", encoding="utf-8") as f:
            f.write(json.dumps(linha, ensure_ascii=False, default=str) + "\n")
    except Exception as e:  # noqa: BLE001 — por contrato, nunca propaga
        print(f"[registro] Aviso: não consegui gravar '{evento}': {e}", file=sys.stderr)


def ler(desde: datetime | None = None) -> list[dict]:
    """Lê os eventos (opcionalmente só os com ts >= desde). Ignora linhas corrompidas."""
    if not ARQUIVO.exists():
        return []
    if desde is not None and desde.tzinfo is None:
        desde = desde.replace(tzinfo=FUSO)
    eventos: list[dict] = []
    try:
        linhas = ARQUIVO.read_text(encoding="utf-8").splitlines()
    except OSError:
        return []
    for linha in linhas:
        linha = linha.strip()
        if not linha:
            continue
        try:
            ev = json.loads(linha)
            if not isinstance(ev, dict):
                continue
            if desde is not None:
                ts = datetime.fromisoformat(ev["ts"])
                if ts.tzinfo is None:
                    ts = ts.replace(tzinfo=FUSO)
                if ts < desde:
                    continue
        except (json.JSONDecodeError, KeyError, ValueError, TypeError):
            continue
        eventos.append(ev)
    return eventos
