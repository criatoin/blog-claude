"""Isola o registro de decisões: nenhum teste grava no .tmp/decisoes.jsonl real do projeto."""
import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))


@pytest.fixture(autouse=True)
def _registro_isolado(tmp_path, monkeypatch):
    import registro
    monkeypatch.setattr(registro, "ARQUIVO", tmp_path / "_decisoes_teste" / "decisoes.jsonl")
