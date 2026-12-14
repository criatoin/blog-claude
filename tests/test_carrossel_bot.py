"""Botão agsem:regen e trava do carrossel. Sem rede."""
import os
import sys
import time
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

import telegram_bot as tb


def _prep(monkeypatch, tmp_path):
    respostas, chamadas = [], []
    monkeypatch.setattr(tb, "CARROSSEL_TRAVA", tmp_path / "carrossel.lock")
    monkeypatch.setattr(tb, "_api", lambda m, **kw: respostas.append((m, kw)) or {"ok": True})
    monkeypatch.setattr(tb.subprocess, "Popen", lambda argv, **kw: chamadas.append(argv))
    return respostas, chamadas


def test_regen_dispara_popen(monkeypatch, tmp_path):
    respostas, chamadas = _prep(monkeypatch, tmp_path)
    tb._handle_carrossel_regen("cb1")
    assert len(chamadas) == 1
    assert any("run_carrossel_semanal.py" in a for a in chamadas[0])
    assert "de novo" in respostas[0][1]["json"]["text"]


def test_regen_com_trava_recente_nao_dispara(monkeypatch, tmp_path):
    respostas, chamadas = _prep(monkeypatch, tmp_path)
    (tmp_path / "carrossel.lock").write_text("x")
    tb._handle_carrossel_regen("cb1")
    assert chamadas == []
    assert "aguarde" in respostas[0][1]["json"]["text"]


def test_trava_velha_ignorada(monkeypatch, tmp_path):
    respostas, chamadas = _prep(monkeypatch, tmp_path)
    trava = tmp_path / "carrossel.lock"
    trava.write_text("x")
    velho = time.time() - 11 * 60
    os.utime(trava, (velho, velho))
    tb._handle_carrossel_regen("cb1")
    assert len(chamadas) == 1


def test_regen_com_data_passa_de(monkeypatch, tmp_path):
    respostas, chamadas = _prep(monkeypatch, tmp_path)
    tb._handle_carrossel_regen("cb1", tb._data_regen("agsem:regen:2026-12-17"))
    assert chamadas[0][-2:] == ["--de", "2026-12-17"]


def test_regen_data_invalida_sem_de(monkeypatch, tmp_path):
    respostas, chamadas = _prep(monkeypatch, tmp_path)
    for ruim in ("agsem:regen:2026-13-45", "agsem:regen:abc", "agsem:regen:2026-12-17x", "agsem:regen:"):
        assert tb._data_regen(ruim) is None
    tb._handle_carrossel_regen("cb1", tb._data_regen("agsem:regen:2026-99-99"))
    assert "--de" not in chamadas[0]


def test_popen_herda_stdout(monkeypatch, tmp_path):
    kws = []
    monkeypatch.setattr(tb, "CARROSSEL_TRAVA", tmp_path / "carrossel.lock")
    monkeypatch.setattr(tb, "_api", lambda m, **kw: {"ok": True})
    monkeypatch.setattr(tb.subprocess, "Popen", lambda argv, **kw: kws.append(kw))
    tb._handle_carrossel_regen("cb1")
    assert "stdout" not in kws[0] and "stderr" not in kws[0]
