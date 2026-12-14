"""Isola o registro de decisões: nenhum teste grava no .tmp/decisoes.jsonl real do projeto."""
import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))


@pytest.fixture(autouse=True)
def _registro_isolado(tmp_path, monkeypatch):
    import registro
    monkeypatch.setattr(registro, "ARQUIVO", tmp_path / "_decisoes_teste" / "decisoes.jsonl")


@pytest.fixture(autouse=True)
def _links_internos_sem_rede(tmp_path, monkeypatch):
    """Nenhum teste consulta o WordPress nem grava o cache real de links de categoria."""
    import links_internos
    monkeypatch.setattr(links_internos, "CACHE_FILE", tmp_path / "_cache_teste" / "categorias_links.json")
    monkeypatch.setattr(links_internos, "_consultar_wp_real", links_internos._consultar_wp, raising=False)
    monkeypatch.setattr(links_internos, "_consultar_wp", lambda cat_id: "")
