"""Testa find_post e set_featured com API mockada."""
import sys

import pytest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))


def _setup_env(monkeypatch):
    monkeypatch.setenv("WP_URL", "https://exemplo.com")
    monkeypatch.setenv("WP_USER", "u")
    monkeypatch.setenv("WP_APP_PASSWORD", "p")


class FakeResp:
    def __init__(self, payload):
        self._payload = payload
        self.ok = True
        self.status_code = 200

    def json(self):
        return self._payload


def test_find_post_por_slug_existente(monkeypatch):
    _setup_env(monkeypatch)
    import wp_publish

    def fake_get(url, params=None, auth=None, **kw):
        assert params["slug"] == "meu-post"
        return FakeResp([{"id": 42, "status": "draft"}])

    monkeypatch.setattr(wp_publish.requests, "get", fake_get)
    result = wp_publish.find_post(slug="meu-post")
    assert result == {"exists": True, "post_id": 42, "status": "draft"}


def test_find_post_inexistente(monkeypatch):
    _setup_env(monkeypatch)
    import wp_publish

    monkeypatch.setattr(wp_publish.requests, "get",
                        lambda url, params=None, auth=None, **kw: FakeResp([]))
    result = wp_publish.find_post(slug="nao-existe")
    assert result == {"exists": False, "post_id": None, "status": ""}


def test_set_featured(monkeypatch, tmp_path):
    _setup_env(monkeypatch)
    import wp_publish

    img = tmp_path / "a.jpg"
    img.write_bytes(b"fake")

    monkeypatch.setattr(wp_publish, "upload_image",
                        lambda p, title="": {"media_id": 7, "url": "https://exemplo.com/a.jpg"})

    captured = {}

    def fake_post(url, json=None, auth=None, headers=None, data=None, **kw):
        captured["url"] = url
        captured["json"] = json
        return FakeResp({"id": 42, "featured_media": 7})

    monkeypatch.setattr(wp_publish.requests, "post", fake_post)
    result = wp_publish.set_featured(42, str(img))
    assert captured["json"] == {"featured_media": 7}
    assert result == {"post_id": 42, "media_id": 7, "url": "https://exemplo.com/a.jpg"}


# ─── recent (triagem de assunto repetido) e contagem de revisões ──────────

class FakeRespH(FakeResp):
    def __init__(self, payload, headers=None, ok=True, status=200):
        super().__init__(payload)
        self.headers = headers or {}
        self.ok = ok
        self.status_code = status


def test_recent_posts_pagina_e_usa_titulo_raw(monkeypatch):
    _setup_env(monkeypatch)
    import wp_publish

    paginas = {
        1: [{"id": 1, "title": {"raw": "Um &amp; dois", "rendered": "Um &amp;amp; dois"}, "status": "draft",
             "date": "2026-12-01T10:00:00", "link": "l1"}],
        2: [{"id": 2, "title": {"rendered": "Dois"}, "status": "publish", "date": "2026-12-02T10:00:00", "link": "l2"}],
    }
    pedidos = []

    def fake_get(url, params=None, auth=None, **kw):
        pedidos.append(params)
        return FakeRespH(paginas[params["page"]], {"X-WP-TotalPages": "2"})

    monkeypatch.setattr(wp_publish.requests, "get", fake_get)
    posts = wp_publish.recent_posts(60)
    assert [p["id"] for p in posts] == [1, 2]
    assert posts[0]["title"] == "Um &amp; dois" and posts[1]["title"] == "Dois"
    assert pedidos[0]["status"] == "draft,publish,future" and pedidos[0]["context"] == "edit"
    assert pedidos[0]["per_page"] == 100 and "after" in pedidos[0]


def test_contar_revisoes(monkeypatch):
    _setup_env(monkeypatch)
    import wp_publish
    monkeypatch.setattr(wp_publish.requests, "get",
                        lambda url, params=None, auth=None, timeout=None: FakeRespH([], {"X-WP-Total": "3"}))
    assert wp_publish.contar_revisoes(9) == 3
    monkeypatch.setattr(wp_publish.requests, "get",
                        lambda url, params=None, auth=None, timeout=None: FakeRespH([], ok=False, status=403))
    assert wp_publish.contar_revisoes(9) is None

    def boom(*a, **k):
        raise RuntimeError("rede")
    monkeypatch.setattr(wp_publish.requests, "get", boom)
    assert wp_publish.contar_revisoes(9) is None


def test_posts_com_conteudo_so_get_e_monta_edit_url(monkeypatch):
    import wp_publish

    class R:
        status_code = 200
        ok = True
        headers = {"X-WP-TotalPages": "1"}
        def json(self):
            return [{"id": 5, "title": {"raw": "T"}, "status": "draft", "date": "2026-12-01T00:00:00",
                     "link": "https://x/5", "content": {"raw": "<p>c</p>"}}]

    chamadas = []
    monkeypatch.setattr(wp_publish, "get_config", lambda: ("https://x", ("u", "p")))
    monkeypatch.setattr(wp_publish.requests, "get", lambda *a, **k: chamadas.append(k) or R())
    monkeypatch.setattr(wp_publish.requests, "post", lambda *a, **k: pytest.fail("não pode escrever"))
    posts = wp_publish.posts_com_conteudo(30)
    assert posts == [{"id": 5, "title": "T", "status": "draft", "date": "2026-12-01T00:00:00", "link": "https://x/5",
                      "content": "<p>c</p>", "edit_url": "https://x/wp-admin/post.php?post=5&action=edit"}]
    assert "content" in chamadas[0]["params"]["_fields"]
