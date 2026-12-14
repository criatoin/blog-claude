"""Parágrafo 'Veja também' (2026-12-14)."""
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

import links_internos as li


def test_categoria_mais_agenda(monkeypatch):
    monkeypatch.setattr(li, "_consultar_wp", lambda cid: "https://maisblog.com.br/category/eventos/")
    p = li.paragrafo_veja_tambem(12, "Eventos")
    assert p == ('<p>Veja também: <a href="https://maisblog.com.br/category/eventos/">mais de Eventos</a> · '
                 '<a href="https://maisblog.com.br/agenda/">agenda cultural da região</a></p>')


def test_fallback_so_agenda_quando_consulta_falha():
    p = li.paragrafo_veja_tambem(12, "Eventos")   # conftest: _consultar_wp devolve ""
    assert p == '<p>Veja também: <a href="https://maisblog.com.br/agenda/">agenda cultural da região</a></p>'


def test_modo_agenda_so_link_da_agenda(monkeypatch):
    monkeypatch.setattr(li, "_consultar_wp", lambda cid: pytest_fail())
    assert "mais de" not in li.paragrafo_veja_tambem(12, "Eventos", modo_agenda=True)


def pytest_fail():
    raise AssertionError("modo agenda não deve consultar a categoria")


def test_cache_em_disco_evita_segunda_consulta(monkeypatch):
    chamadas = []
    monkeypatch.setattr(li, "_consultar_wp", lambda cid: chamadas.append(cid) or "https://x.com/c/musica/")
    assert li.link_categoria(23) == "https://x.com/c/musica/"
    assert li.link_categoria(23) == "https://x.com/c/musica/"
    assert chamadas == [23] and li.CACHE_FILE.exists()


def test_falha_nao_grava_cache():
    assert li.link_categoria(99) == ""
    assert not li.CACHE_FILE.exists()


def test_consultar_wp_sem_env_nao_explode(monkeypatch):
    import wp_publish
    monkeypatch.setattr(wp_publish, "get_config", lambda: (_ for _ in ()).throw(SystemExit(1)))
    assert li._consultar_wp_real(12) == ""


def test_consultar_wp_le_o_link_da_categoria(monkeypatch):
    import wp_publish
    monkeypatch.setattr(wp_publish, "get_config", lambda: ("https://wp.exemplo", ("u", "p")))

    class R:
        ok = True

        def json(self):
            return {"link": "https://wp.exemplo/categorias/eventos/"}
    visto = {}

    def fake_get(url, **kw):
        visto["url"] = url
        return R()
    monkeypatch.setattr(li.requests, "get", fake_get)
    assert li._consultar_wp_real(12) == "https://wp.exemplo/categorias/eventos/"
    assert visto["url"] == "https://wp.exemplo/wp-json/wp/v2/categories/12"
