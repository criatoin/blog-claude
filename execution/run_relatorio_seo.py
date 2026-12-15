"""
run_relatorio_seo.py — Relatório semanal de busca (Search Console + GA4) no Telegram. Segunda, 9h.

Só números das APIs do Google (sem LLM). Últimos 7 dias completos contra os 7 anteriores, com a janela
terminando 3 dias atrás (o Search Console demora ~2-3 dias para fechar os dados).

Variáveis: GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET, GOOGLE_REFRESH_TOKEN, GSC_SITE_URL, GA4_PROPERTY_ID.
Falha de token/escopo/API: mensagem curta no Telegram (deduplicada por 6 h), nunca traceback.

Uso:
    python execution/run_relatorio_seo.py [--dry-run]
"""
from __future__ import annotations

import argparse
import html
import os
import re
import sys
from datetime import date, timedelta
from pathlib import Path
from urllib.parse import quote, urlparse
from zoneinfo import ZoneInfo
from datetime import datetime

import requests
from dotenv import load_dotenv

SCRIPT_DIR = Path(__file__).resolve().parent
PROJECT_DIR = SCRIPT_DIR.parent
sys.path.insert(0, str(SCRIPT_DIR))

load_dotenv(PROJECT_DIR / ".env")

import telegram_notify  # noqa: E402

telegram_notify.ALERTAS_FILE = PROJECT_DIR / ".tmp" / "alertas_enviados.json"

FUSO = ZoneInfo("America/Sao_Paulo")
TOKEN_URL = "https://oauth2.googleapis.com/token"
GSC_URL = "https://www.googleapis.com/webmasters/v3/sites/{site}/searchAnalytics/query"
GA4_URL = "https://analyticsdata.googleapis.com/v1beta/properties/{prop}:runReport"
TIMEOUT = 30
ATRASO_DIAS = 3
LIMITE_LINHAS = 5000

_RE_IA = re.compile(r"chatgpt|openai|perplexity|gemini|copilot|claude|deepseek|you\.com|bard", re.I)
CANAIS = (("busca", "Busca"), ("direto", "Direto"), ("social", "Social"), ("ia", "IA"), ("outros", "Outros"))


class ErroRelatorio(Exception):
    """Falha esperada (token, escopo, API): vira alerta curto no Telegram, nunca traceback."""

    def __init__(self, mensagem: str, chave: str = "geral"):
        super().__init__(mensagem)
        self.chave = chave


def _log(msg: str) -> None:
    print(f"[relatorio_seo] {msg}", file=sys.stderr)


# ── Google ────────────────────────────────────────────────────────────────────

def _erro_http(resp: requests.Response) -> str:
    try:
        corpo = resp.json()
    except ValueError:
        return f"HTTP {resp.status_code}"
    err = corpo.get("error") if isinstance(corpo, dict) else None
    if isinstance(err, dict):
        return f"HTTP {resp.status_code}: {str(err.get('message') or err.get('status') or '')[:160]}"
    if err:
        return f"HTTP {resp.status_code}: {str(err)[:80]} {str(corpo.get('error_description') or '')[:100]}".strip()
    return f"HTTP {resp.status_code}"


def obter_token() -> str:
    faltam = [v for v in ("GOOGLE_CLIENT_ID", "GOOGLE_CLIENT_SECRET", "GOOGLE_REFRESH_TOKEN") if not os.getenv(v)]
    if faltam:
        raise ErroRelatorio(f"Relatório de busca: faltam variáveis ({', '.join(faltam)}).", "token")
    try:
        resp = requests.post(TOKEN_URL, data={
            "client_id": os.getenv("GOOGLE_CLIENT_ID"), "client_secret": os.getenv("GOOGLE_CLIENT_SECRET"),
            "refresh_token": os.getenv("GOOGLE_REFRESH_TOKEN"), "grant_type": "refresh_token",
        }, timeout=TIMEOUT)
    except requests.RequestException as e:
        raise ErroRelatorio(f"Relatório de busca: sem resposta do Google ao renovar o token ({type(e).__name__}).", "token")
    if not resp.ok:
        raise ErroRelatorio(f"Relatório de busca: o Google recusou renovar o token ({_erro_http(resp)}). "
                            "Pode ser preciso gerar um novo GOOGLE_REFRESH_TOKEN.", "token")
    token = (resp.json() or {}).get("access_token")
    if not token:
        raise ErroRelatorio("Relatório de busca: o Google não devolveu access_token.", "token")
    return token


def _post_google(url: str, token: str, corpo: dict, rotulo: str, chave: str) -> dict:
    try:
        resp = requests.post(url, json=corpo, headers={"Authorization": f"Bearer {token}"}, timeout=TIMEOUT)
    except requests.RequestException as e:
        raise ErroRelatorio(f"Relatório de busca: {rotulo} sem resposta ({type(e).__name__}).", chave)
    if not resp.ok:
        dica = " Confira o escopo do token." if resp.status_code in (401, 403) else ""
        raise ErroRelatorio(f"Relatório de busca: {rotulo} falhou ({_erro_http(resp)}).{dica}", chave)
    return resp.json() or {}


def gsc_consulta(token: str, site: str, ini: date, fim: date, dimensoes: list[str]) -> list[dict]:
    corpo = {"startDate": ini.isoformat(), "endDate": fim.isoformat(), "rowLimit": LIMITE_LINHAS}
    if dimensoes:
        corpo["dimensions"] = dimensoes
    dados = _post_google(GSC_URL.format(site=quote(site, safe="")), token, corpo, "Search Console", "gsc")
    return dados.get("rows") or []


def ga4_sessoes(token: str, propriedade: str, ini: date, fim: date) -> dict[str, int]:
    """Sessões por canal (busca, direto, social, ia, outros) no período."""
    corpo = {
        "dateRanges": [{"startDate": ini.isoformat(), "endDate": fim.isoformat()}],
        "dimensions": [{"name": "sessionDefaultChannelGroup"}, {"name": "sessionSource"}],
        "metrics": [{"name": "sessions"}],
        "limit": 1000,
    }
    dados = _post_google(GA4_URL.format(prop=propriedade), token, corpo, "Google Analytics", "ga4")
    total = {k: 0 for k, _ in CANAIS}
    for linha in dados.get("rows") or []:
        canal = (linha["dimensionValues"][0]["value"] or "").lower()
        fonte = linha["dimensionValues"][1]["value"] or ""
        n = int(float(linha["metricValues"][0]["value"] or 0))
        if "ai assistant" in canal or _RE_IA.search(fonte):
            total["ia"] += n
        elif canal == "organic search":
            total["busca"] += n
        elif canal == "direct":
            total["direto"] += n
        elif "social" in canal:
            total["social"] += n
        else:
            total["outros"] += n
    return total


# ── cálculo ───────────────────────────────────────────────────────────────────

def janelas(hoje: date) -> tuple[tuple[date, date], tuple[date, date]]:
    """((início, fim) atual, (início, fim) anterior): 7 dias cada; o atual termina `ATRASO_DIAS` atrás."""
    fim = hoje - timedelta(days=ATRASO_DIAS)
    atual = (fim - timedelta(days=6), fim)
    anterior = (atual[0] - timedelta(days=7), atual[0] - timedelta(days=1))
    return atual, anterior


def variacao(atual: float, anterior: float) -> float | None:
    """Variação % (None quando o período anterior é zero)."""
    return None if not anterior else (atual - anterior) / anterior * 100


def _totais(linhas: list[dict]) -> dict:
    if not linhas:
        return {"clicks": 0, "impressions": 0, "ctr": 0.0, "position": 0.0}
    r = linhas[0]
    return {"clicks": int(r.get("clicks", 0)), "impressions": int(r.get("impressions", 0)),
            "ctr": float(r.get("ctr", 0.0)), "position": float(r.get("position", 0.0))}


def _mapa(linhas: list[dict], campo: str) -> dict[str, float]:
    return {r["keys"][0]: float(r.get(campo, 0)) for r in linhas}


def top_paginas(pag_atual: list[dict], n: int = 5) -> list[tuple[str, int]]:
    ordem = sorted(pag_atual, key=lambda r: (-r.get("clicks", 0), -r.get("impressions", 0)))
    return [(r["keys"][0], int(r.get("clicks", 0))) for r in ordem[:n]]


def buscas_que_cresceram(q_atual: list[dict], q_ant: list[dict], n: int = 5) -> list[tuple[str, int, int]]:
    """(busca, impressões atuais, ganho absoluto), maior ganho primeiro; só ganhos positivos."""
    atual, ant = _mapa(q_atual, "impressions"), _mapa(q_ant, "impressions")
    ganhos = [(q, int(v), int(v - ant.get(q, 0))) for q, v in atual.items() if v - ant.get(q, 0) > 0]
    ganhos.sort(key=lambda x: (-x[2], x[0]))
    return ganhos[:n]


def paginas_que_cairam(p_atual: list[dict], p_ant: list[dict], n: int = 3) -> list[tuple[str, int, int]]:
    """(página, cliques atuais, perda absoluta negativa), maior queda primeiro; inclui páginas que zeraram."""
    atual, ant = _mapa(p_atual, "clicks"), _mapa(p_ant, "clicks")
    quedas = [(p, int(atual.get(p, 0)), int(atual.get(p, 0) - v)) for p, v in ant.items() if atual.get(p, 0) < v]
    quedas.sort(key=lambda x: (x[2], x[0]))
    return quedas[:n]


# ── texto ─────────────────────────────────────────────────────────────────────

def _e(v) -> str:
    return html.escape(str(v if v is not None else ""), quote=False)


def _int(v: float) -> str:
    return f"{int(round(v)):,}".replace(",", ".")


def _dec(v: float, casas: int = 1) -> str:
    return f"{v:.{casas}f}".replace(".", ",")


def _var(v: float | None) -> str:
    if v is None:
        return "sem base"
    return f"{'+' if v > 0 else ''}{_dec(v, 0)}%".replace("-", "−")


def _caminho(url: str) -> str:
    p = urlparse(url)
    return (p.path or "/") if p.scheme else url


def _data_curta(d: date) -> str:
    return f"{d.day:02d}/{d.month:02d}"


def montar_gsc(atual: dict, ant: dict, top: list, cresceram: list, cairam: list) -> str:
    linhas = [
        f"• Cliques: <b>{_int(atual['clicks'])}</b> ({_var(variacao(atual['clicks'], ant['clicks']))})",
        f"• Impressões: <b>{_int(atual['impressions'])}</b> ({_var(variacao(atual['impressions'], ant['impressions']))})",
        f"• CTR: <b>{_dec(atual['ctr'] * 100)}%</b> ({_var(variacao(atual['ctr'], ant['ctr']))})",
        f"• Posição média: <b>{_dec(atual['position'])}</b> ({_var(variacao(atual['position'], ant['position']))}; menor é melhor)",
    ]
    if top:
        linhas += ["", "<b>Top 5 páginas por cliques</b>"]
        linhas += [f"{i}. {_e(_caminho(p))} — {_int(c)}" for i, (p, c) in enumerate(top, 1)]
    if cresceram:
        linhas += ["", "<b>Buscas que mais cresceram em impressões</b>"]
        linhas += [f"• {_e(q)} — {_int(v)} (+{_int(g)})" for q, v, g in cresceram]
    if cairam:
        linhas += ["", "<b>Páginas que mais caíram em cliques</b>"]
        linhas += [f"• {_e(_caminho(p))} — {_int(v)} (−{_int(abs(g))})" for p, v, g in cairam]
    return "\n".join(linhas)


def montar_ga4(atual: dict[str, int], ant: dict[str, int]) -> str:
    linhas = []
    for chave, rotulo in CANAIS:
        a, b = atual.get(chave, 0), ant.get(chave, 0)
        if a == 0 and b == 0 and chave in ("outros", "ia", "social"):
            continue
        linhas.append(f"• {rotulo}: <b>{_int(a)}</b> ({_var(variacao(a, b))})")
    return "\n".join(linhas)


def montar_relatorio(per_atual: tuple[date, date], per_ant: tuple[date, date], gsc: str | None, ga4: str | None) -> str:
    cab = (f"📊 <b>Busca do +blog — semana de {_data_curta(per_atual[0])} a {_data_curta(per_atual[1])}</b>\n"
           f"Comparado com {_data_curta(per_ant[0])} a {_data_curta(per_ant[1])}.")
    partes = [cab]
    if gsc:
        partes += ["", "<b>Google (Search Console)</b>", gsc]
    if ga4:
        partes += ["", "<b>Sessões por canal (Analytics)</b>", ga4]
    return "\n".join(partes)


# ── execução ──────────────────────────────────────────────────────────────────

def _alertar(erro: ErroRelatorio, dry_run: bool) -> None:
    if dry_run:
        print(f"[ALERTA] {erro}")
        return
    try:
        telegram_notify.cmd_send_alert(f"relatorio-seo-{erro.chave}", str(erro))
    except Exception as e:  # noqa: BLE001
        _log(f"alerta não enviado: {e}")


def gerar(hoje: date, dry_run: bool = False) -> int:
    atual, ant = janelas(hoje)
    site = os.getenv("GSC_SITE_URL", "").strip()
    prop = os.getenv("GA4_PROPERTY_ID", "").strip()
    try:
        token = obter_token()
    except ErroRelatorio as e:
        _alertar(e, dry_run)
        return 1

    erros: list[ErroRelatorio] = []
    texto_gsc = texto_ga4 = None
    if not site:
        erros.append(ErroRelatorio("Relatório de busca: falta GSC_SITE_URL.", "gsc"))
    else:
        try:
            tot_a = _totais(gsc_consulta(token, site, *atual, []))
            tot_b = _totais(gsc_consulta(token, site, *ant, []))
            pag_a = gsc_consulta(token, site, *atual, ["page"])
            pag_b = gsc_consulta(token, site, *ant, ["page"])
            q_a = gsc_consulta(token, site, *atual, ["query"])
            q_b = gsc_consulta(token, site, *ant, ["query"])
            texto_gsc = montar_gsc(tot_a, tot_b, top_paginas(pag_a), buscas_que_cresceram(q_a, q_b),
                                   paginas_que_cairam(pag_a, pag_b))
        except ErroRelatorio as e:
            erros.append(e)
    if not prop:
        erros.append(ErroRelatorio("Relatório de busca: falta GA4_PROPERTY_ID.", "ga4"))
    else:
        try:
            texto_ga4 = montar_ga4(ga4_sessoes(token, prop, *atual), ga4_sessoes(token, prop, *ant))
        except ErroRelatorio as e:
            erros.append(e)

    for e in erros:
        _alertar(e, dry_run)
    if not texto_gsc and not texto_ga4:
        return 1
    texto = montar_relatorio(atual, ant, texto_gsc, texto_ga4)
    if dry_run:
        print(texto)
    else:
        res = telegram_notify.cmd_send_text(texto)
        if not res.get("ok"):
            _log(f"envio ao Telegram falhou: {res}")
            return 1
    return 1 if erros else 0


def main(argv: list[str] | None = None, hoje: date | None = None) -> int:
    ap = argparse.ArgumentParser(description="Relatório semanal de busca (Search Console + GA4) no Telegram")
    ap.add_argument("--dry-run", action="store_true", help="imprime em vez de enviar")
    args = ap.parse_args(argv)
    for fluxo in (sys.stdout, sys.stderr):
        if hasattr(fluxo, "reconfigure"):
            fluxo.reconfigure(encoding="utf-8")
    return gerar(hoje or datetime.now(FUSO).date(), args.dry_run)


if __name__ == "__main__":
    sys.exit(main())
