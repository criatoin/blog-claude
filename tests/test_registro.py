"""registro.py: gravar/ler, linha corrompida, nunca levanta."""
import sys
from datetime import datetime, timedelta
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

import registro


def _usa(monkeypatch, tmp_path):
    arq = tmp_path / ".tmp" / "decisoes.jsonl"
    monkeypatch.setattr(registro, "ARQUIVO", arq)
    return arq


def test_grava_e_le(monkeypatch, tmp_path):
    _usa(monkeypatch, tmp_path)
    registro.registrar("email_descartado", email_id="a", motivo="não relevante é ação")
    registro.registrar("ciclo_releases", total=0)
    ev = registro.ler()
    assert [e["evento"] for e in ev] == ["email_descartado", "ciclo_releases"]
    assert ev[0]["motivo"] == "não relevante é ação"
    assert ev[0]["ts"].endswith("-03:00")


def test_linha_corrompida_e_ignorada(monkeypatch, tmp_path):
    arq = _usa(monkeypatch, tmp_path)
    registro.registrar("a")
    with arq.open("a", encoding="utf-8") as f:
        f.write("{isso nao e json\n\n[1,2]\n{\"sem_ts\": 1}\n")
    registro.registrar("b")
    assert [e["evento"] for e in registro.ler() if "evento" in e] == ["a", "b"]


def test_filtra_por_data(monkeypatch, tmp_path):
    _usa(monkeypatch, tmp_path)
    registro.registrar("agora")
    assert len(registro.ler(desde=datetime.now(registro.FUSO) - timedelta(hours=1))) == 1
    assert registro.ler(desde=datetime.now(registro.FUSO) + timedelta(hours=1)) == []
    # naive é tratado como horário de Brasília
    assert len(registro.ler(desde=datetime.now() - timedelta(days=1))) == 1


def test_nunca_levanta(monkeypatch, tmp_path, capsys):
    # o "diretório" do arquivo é na verdade um arquivo -> mkdir/open falham
    bloqueio = tmp_path / "x"
    bloqueio.write_text("oi")
    monkeypatch.setattr(registro, "ARQUIVO", bloqueio / "sub" / "d.jsonl")
    registro.registrar("evento", dado=object())
    assert "Aviso" in capsys.readouterr().err
    assert registro.ler() == []


def test_ler_sem_arquivo(monkeypatch, tmp_path):
    _usa(monkeypatch, tmp_path)
    assert registro.ler() == []
