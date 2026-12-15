"""run_relatorio_seo: janelas, cálculos com dados fixos, canais do GA4 e falha de token (sem rede)."""
import sys
from datetime import date
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

import run_relatorio_seo as rr
import telegram_notify

SEG = date(2026, 12, 14)


def linha(chave, clicks, imp, ctr=0.0, pos=0.0):
    return {"keys": [chave], "clicks": clicks, "impressions": imp, "ctr": ctr, "position": pos}


def test_janelas_terminam_3_dias_atras():
    atual, ant = rr.janelas(SEG)
    assert atual == (date(2026, 12, 5), date(2026, 12, 11))
    assert ant == (date(2026, 11, 28), date(2026, 12, 4))


def test_variacao():
    assert rr.variacao(15, 10) == 50
    assert rr.variacao(5, 10) == -50
    assert rr.variacao(5, 0) is None
    assert rr._var(None) == "sem base" and rr._var(12.4) == "+12%" and rr._var(-50) == "−50%"


def test_top_paginas_ordem_e_limite():
    pag = [linha(f"/p{i}/", i, 10) for i in range(1, 9)]
    top = rr.top_paginas(pag)
    assert [p for p, _ in top] == ["/p8/", "/p7/", "/p6/", "/p5/", "/p4/"] and top[0][1] == 8


def test_buscas_que_mais_cresceram():
    atual = [linha("a", 0, 100), linha("b", 0, 50), linha("c", 0, 10), linha("nova", 0, 30)]
    ant = [linha("a", 0, 90), linha("b", 0, 60), linha("c", 0, 10)]
    assert rr.buscas_que_cresceram(atual, ant) == [("nova", 30, 30), ("a", 100, 10)]


def test_paginas_que_mais_cairam_inclui_as_que_zeraram():
    atual = [linha("/x/", 1, 0), linha("/y/", 9, 0)]
    ant = [linha("/x/", 4, 0), linha("/y/", 5, 0), linha("/z/", 6, 0)]
    assert rr.paginas_que_cairam(atual, ant) == [("/z/", 0, -6), ("/x/", 1, -3)]


def test_texto_do_gsc_com_dados_fixos():
    a = {"clicks": 1200, "impressions": 34000, "ctr": 0.0353, "position": 8.4}
    b = {"clicks": 1000, "impressions": 40000, "ctr": 0.025, "position": 9.0}
    t = rr.montar_gsc(a, b, [("https://x.com/a/", 50)], [("q1", 100, 40)], [("/b/", 2, -7)])
    assert "Cliques: <b>1.200</b> (+20%)" in t and "Impressões: <b>34.000</b> (−15%)" in t
    assert "CTR: <b>3,5%</b> (+41%)" in t and "Posição média: <b>8,4</b> (−7%; menor é melhor)" in t
    assert "1. /a/ — 50" in t and "• q1 — 100 (+40)" in t and "• /b/ — 2 (−7)" in t


def test_texto_escapa_html():
    t = rr.montar_gsc({"clicks": 0, "impressions": 0, "ctr": 0, "position": 0}, {"clicks": 0, "impressions": 0, "ctr": 0, "position": 0},
                      [], [("<script>", 1, 1)], [])
    assert "&lt;script&gt;" in t and "<script>" not in t


def test_ga4_classifica_canais(monkeypatch):
    def rows(*itens):
        return {"rows": [{"dimensionValues": [{"value": c}, {"value": s}], "metricValues": [{"value": str(n)}]} for c, s, n in itens]}
    dados = rows(("Organic Search", "google", 10), ("Direct", "(direct)", 5), ("Organic Social", "instagram", 3),
                 ("Referral", "chatgpt.com", 2), ("Unassigned", "x", 1), ("AI Assistant", "foo", 4), ("Referral", "site.com", 6))
    monkeypatch.setattr(rr, "_post_google", lambda *a, **k: dados)
    assert rr.ga4_sessoes("t", "1", SEG, SEG) == {"busca": 10, "direto": 5, "social": 3, "ia": 6, "outros": 7}


@pytest.fixture
def ambiente(monkeypatch):
    for k, v in {"GOOGLE_CLIENT_ID": "i", "GOOGLE_CLIENT_SECRET": "s", "GOOGLE_REFRESH_TOKEN": "r",
                 "GSC_SITE_URL": "https://x.com/", "GA4_PROPERTY_ID": "123"}.items():
        monkeypatch.setenv(k, v)
    reg = {"textos": [], "alertas": []}
    monkeypatch.setattr(telegram_notify, "cmd_send_text", lambda t: reg["textos"].append(t) or {"ok": True})
    monkeypatch.setattr(telegram_notify, "cmd_send_alert", lambda c, m: reg["alertas"].append((c, m)) or {"enviado": True})
    return reg


class Resp:
    def __init__(self, status=200, corpo=None):
        self.status_code, self._c = status, corpo or {}

    ok = property(lambda s: s.status_code < 400)
    def json(self): return self._c


def test_erro_de_token_vira_alerta_curto_sem_traceback(ambiente, monkeypatch):
    monkeypatch.setattr(rr.requests, "post", lambda *a, **k: Resp(400, {"error": "invalid_grant", "error_description": "Token has been expired"}))
    assert rr.gerar(SEG) == 1
    assert ambiente["textos"] == [] and len(ambiente["alertas"]) == 1
    chave, msg = ambiente["alertas"][0]
    assert chave == "relatorio-seo-token" and "invalid_grant" in msg and "Traceback" not in msg and len(msg) < 400


def test_variavel_ausente_alerta(ambiente, monkeypatch):
    monkeypatch.delenv("GOOGLE_REFRESH_TOKEN")
    assert rr.gerar(SEG) == 1 and "GOOGLE_REFRESH_TOKEN" in ambiente["alertas"][0][1]


def test_sem_escopo_do_gsc_manda_so_ga4_e_alerta(ambiente, monkeypatch):
    monkeypatch.setattr(rr, "obter_token", lambda: "tok")
    def post(url, **k):
        if "searchAnalytics" in url:
            return Resp(403, {"error": {"message": "Insufficient permission", "status": "PERMISSION_DENIED"}})
        return Resp(200, {"rows": [{"dimensionValues": [{"value": "Direct"}, {"value": "(direct)"}], "metricValues": [{"value": "9"}]}]})
    monkeypatch.setattr(rr.requests, "post", post)
    assert rr.gerar(SEG) == 1
    assert "Direto: <b>9</b>" in ambiente["textos"][0] and "Search Console" not in ambiente["textos"][0]
    assert "Top 5" not in ambiente["textos"][0]
    assert ambiente["alertas"][0][0] == "relatorio-seo-gsc" and "escopo" in ambiente["alertas"][0][1]


def test_relatorio_completo_dry_run(ambiente, monkeypatch, capsys):
    monkeypatch.setattr(rr, "obter_token", lambda: "tok")
    def post(url, **k):
        if "searchAnalytics" in url:
            dims = k["json"].get("dimensions")
            if not dims:
                return Resp(200, {"rows": [{"clicks": 10, "impressions": 100, "ctr": 0.1, "position": 5.0}]})
            return Resp(200, {"rows": [linha("/p/", 4, 40)]})
        return Resp(200, {"rows": [{"dimensionValues": [{"value": "Organic Search"}, {"value": "google"}], "metricValues": [{"value": "7"}]}]})
    monkeypatch.setattr(rr.requests, "post", post)
    assert rr.main(["--dry-run"], hoje=SEG) == 0
    out = capsys.readouterr().out
    assert "semana de 05/12 a 11/12" in out and "Cliques: <b>10</b> (0%)" in out and "Busca: <b>7</b>" in out
    assert ambiente["textos"] == [] and ambiente["alertas"] == []
