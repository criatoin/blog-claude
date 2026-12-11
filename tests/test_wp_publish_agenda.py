"""Testa os comandos da agenda no wp_publish com requests.post mockado."""
import sys
from pathlib import Path

import pytest
import requests

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))


@pytest.fixture(autouse=True)
def _env(monkeypatch):
    monkeypatch.setenv("WP_URL", "https://exemplo.com/")
    monkeypatch.setenv("WP_USER", "u")
    monkeypatch.setenv("WP_APP_PASSWORD", "p")


class FakeResp:
    def __init__(self, status, payload=None, text=""):
        self.status_code = status
        self.ok = status < 400
        self._payload = payload
        self.text = text

    def json(self):
        if self._payload is None:
            raise ValueError("no json")
        return self._payload


def _capture(monkeypatch, resp):
    import wp_publish
    calls = []

    def fake_post(url, json=None, auth=None, **kw):
        calls.append({"url": url, "json": json, "auth": auth})
        return resp

    monkeypatch.setattr(wp_publish.requests, "post", fake_post)
    return wp_publish, calls


def test_importar_url_auth_json_e_ok(monkeypatch):
    wp, calls = _capture(monkeypatch, FakeResp(201, {"id": 7, "novo": True, "status": "draft"}))
    r = wp.agenda_importar({"titulo": "Show"})
    assert calls[0]["url"] == "https://exemplo.com/wp-json/agenda/v1/importar"
    assert calls[0]["auth"] == ("u", "p")
    assert calls[0]["json"] == {"titulo": "Show"}
    assert r == {"id": 7, "novo": True, "status": "draft", "ok": True}


def test_importar_422_vira_erro_sem_excecao(monkeypatch):
    wp, _ = _capture(monkeypatch, FakeResp(422, {"code": "x", "message": "data invalida"}))
    assert wp.agenda_importar({}) == {"ok": False, "status": 422, "message": "data invalida"}


def test_publicar_url_e_sucesso(monkeypatch):
    wp, calls = _capture(monkeypatch, FakeResp(200, {"id": 42, "status": "publish", "url": "u"}))
    r = wp.agenda_publicar(42)
    assert calls[0]["url"] == "https://exemplo.com/wp-json/agenda/v1/importar/42/publicar"
    assert calls[0]["auth"] == ("u", "p")
    assert r["ok"] is True and r["status"] == "publish"


def test_publicar_409_descartado(monkeypatch):
    wp, _ = _capture(monkeypatch, FakeResp(409, {"code": "agenda_descartado", "message": "descartado"}))
    assert wp.agenda_publicar(1) == {"ok": False, "status": 409, "message": "descartado"}


def test_descartar_url_e_sucesso(monkeypatch):
    wp, calls = _capture(monkeypatch, FakeResp(200, {"id": 42, "status": "trash"}))
    r = wp.agenda_descartar(42)
    assert calls[0]["url"] == "https://exemplo.com/wp-json/agenda/v1/importar/42/descartar"
    assert r == {"id": 42, "status": "trash", "ok": True}


def test_resposta_nao_json_usa_texto(monkeypatch):
    wp, _ = _capture(monkeypatch, FakeResp(502, None, text="Bad Gateway"))
    assert wp.agenda_descartar(1) == {"ok": False, "status": 502, "message": "Bad Gateway"}


def test_excecao_de_rede_vira_status_zero(monkeypatch):
    import wp_publish

    def boom(*a, **k):
        raise requests.ConnectionError("fora do ar")

    monkeypatch.setattr(wp_publish.requests, "post", boom)
    r = wp_publish.agenda_publicar(1)
    assert r["ok"] is False and r["status"] == 0 and "fora do ar" in r["message"]
