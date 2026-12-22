"""Decisão humana registrada em _execute_action e linhas de triagem no card do Telegram."""
import json
import subprocess
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

import registro
import telegram_acoes as ta
import telegram_cards as tc
import telegram_pendencias as tp


class P:
    def __init__(self, rc=0, out="{}"):
        self.returncode, self.stdout, self.stderr = rc, out, ""


def _prepara(monkeypatch, tmp_path, rc=0, revisoes=3):
    monkeypatch.setattr(registro, "ARQUIVO", tmp_path / "decisoes.jsonl")
    monkeypatch.setattr(tc, "cmd_send_text", lambda m: {"ok": True})
    monkeypatch.setattr(ta, "_revisoes_do_post", lambda pid: revisoes)
    chamadas = []

    def fake_run(args, **kw):
        chamadas.append(args)
        return P(rc, json.dumps({"url": "https://x/p"}))
    monkeypatch.setattr(subprocess, "run", fake_run)
    return chamadas


def test_publish_registra_com_revisoes(monkeypatch, tmp_path):
    _prepara(monkeypatch, tmp_path, revisoes=3)
    ta._execute_action("publish", 7, "0", "Marina")
    ev = registro.ler()
    assert len(ev) == 1
    assert ev[0]["evento"] == "decisao_humana" and ev[0]["acao"] == "publish"
    assert ev[0]["post_id"] == 7 and ev[0]["user"] == "Marina" and ev[0]["revisoes"] == 3


def test_publish_com_falha_na_consulta_de_revisoes_grava_null(monkeypatch, tmp_path):
    _prepara(monkeypatch, tmp_path, revisoes=None)
    ta._execute_action("publish", 7, "0", "M")
    assert registro.ler()[0]["revisoes"] is None


def test_publish_que_falhou_nao_registra(monkeypatch, tmp_path):
    _prepara(monkeypatch, tmp_path, rc=1)
    ta._execute_action("publish", 7, "0", "M")
    assert registro.ler() == []


def test_discard_e_publish_ig(monkeypatch, tmp_path):
    _prepara(monkeypatch, tmp_path)
    ta._execute_action("discard", 8, "0", "M")
    ta._execute_action("publish_ig", 9, "0", "M")
    assert [(e["acao"], e["post_id"]) for e in registro.ler()] == [("discard", 8), ("publish_ig", 9)]


def test_registro_com_erro_nao_derruba_a_acao(monkeypatch, tmp_path):
    _prepara(monkeypatch, tmp_path)
    monkeypatch.setattr(registro, "ARQUIVO", tmp_path / "arquivo" / "x" / "y.jsonl")
    (tmp_path / "arquivo").write_text("bloqueia")
    r = ta._execute_action("discard", 8, "0", "M")
    assert r["status"] == "Descartado"


def test_linhas_triagem_no_card():
    assert tc._linhas_triagem({}) == ""
    txt = tc._linhas_triagem({"prioridade": "media", "faixa_verde": True})
    assert "Prioridade: média" in txt and "🟢 Faixa verde: eu publicaria" in txt
    txt = tc._linhas_triagem({"prioridade": "alta", "faixa_verde": False,
                              "faixa_motivos": ["sem capa", "release de agenda", "a", "b"]})
    limpo = txt.replace("\\", "")
    assert "⚪ Fora da faixa verde: sem capa; release de agenda; a" in limpo and "; b" not in limpo


def test_card_inclui_linhas(monkeypatch, tmp_path):
    monkeypatch.setenv("TELEGRAM_BOT_TOKEN", "t")
    monkeypatch.setenv("TELEGRAM_CHAT_ID", "c")
    monkeypatch.setattr(tp, "PENDING_FILE", tmp_path / "p.json")
    enviados = []
    monkeypatch.setattr(tc, "_api", lambda m, poll_timeout=0, **kw: enviados.append(kw) or {"ok": True, "result": {"message_id": 1}})
    tc.cmd_send_release(5, "Título", "res", "https://x/e", str(tmp_path / "nao.jpg"), "0",
                        card_meta={"cidade": "Americana", "prioridade": "alta", "faixa_verde": False,
                                   "faixa_motivos": ["sem capa"]})
    texto = enviados[0]["json"]["text"]
    assert "Prioridade: alta" in texto and "Fora da faixa verde: sem capa" in texto
