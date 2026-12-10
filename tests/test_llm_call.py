"""Testa json_mode e creative_model de llm_call."""
import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))


def test_json_mode_envia_response_format(monkeypatch):
    import llm_call as lc

    captured = {}

    class FakeResp:
        def raise_for_status(self):
            pass

        def json(self):
            return {"choices": [{"message": {"content": '{"ok": true}'}}]}

    def fake_post(url, headers=None, json=None, timeout=None):
        captured["payload"] = json
        return FakeResp()

    monkeypatch.setattr(lc.requests, "post", fake_post)
    monkeypatch.setenv("OPENROUTER_API_KEY", "test-key")

    result = lc.llm_call_json(system="s", user="u")
    assert result == {"ok": True}
    assert captured["payload"]["response_format"] == {"type": "json_object"}


def test_sem_json_mode_nao_envia_response_format(monkeypatch):
    import llm_call as lc

    captured = {}

    class FakeResp:
        def raise_for_status(self):
            pass

        def json(self):
            return {"choices": [{"message": {"content": "texto"}}]}

    def fake_post(url, headers=None, json=None, timeout=None):
        captured["payload"] = json
        return FakeResp()

    monkeypatch.setattr(lc.requests, "post", fake_post)
    monkeypatch.setenv("OPENROUTER_API_KEY", "test-key")

    lc.llm_call(system="s", user="u")
    assert "response_format" not in captured["payload"]


def test_creative_model_padrao(monkeypatch):
    import llm_call as lc
    monkeypatch.delenv("CREATIVE_MODEL", raising=False)
    assert lc.creative_model() == "deepseek/deepseek-v4-pro"


def test_creative_model_env(monkeypatch):
    import llm_call as lc
    monkeypatch.setenv("CREATIVE_MODEL", "anthropic/claude-haiku-4.5")
    assert lc.creative_model() == "anthropic/claude-haiku-4.5"


def _captura_payload(monkeypatch):
    import llm_call as lc

    captured = {}

    class FakeResp:
        def raise_for_status(self):
            pass

        def json(self):
            return {"choices": [{"message": {"content": "texto"}}]}

    def fake_post(url, headers=None, json=None, timeout=None):
        captured["payload"] = json
        captured["timeout"] = timeout
        return FakeResp()

    monkeypatch.setattr(lc.requests, "post", fake_post)
    monkeypatch.setenv("OPENROUTER_API_KEY", "test-key")
    return captured


def test_deepseek_v4_desliga_raciocinio(monkeypatch):
    import llm_call as lc

    captured = _captura_payload(monkeypatch)
    lc.llm_call(system="s", user="u", model="deepseek/deepseek-v4-pro")
    assert captured["payload"]["reasoning"] == {"enabled": False}


def test_outros_modelos_nao_recebem_parametro_reasoning(monkeypatch):
    import llm_call as lc

    captured = _captura_payload(monkeypatch)
    lc.llm_call(system="s", user="u", model="deepseek/deepseek-chat")
    assert "reasoning" not in captured["payload"]


def test_timeout_comporta_escrita_longa(monkeypatch):
    import llm_call as lc

    captured = _captura_payload(monkeypatch)
    lc.llm_call(system="s", user="u")
    assert captured["timeout"] >= 120


# ─── Checagem de modelos no OpenRouter ──────────

def _fake_models_get(ids):
    class R:
        def raise_for_status(self):
            pass

        def json(self):
            return {"data": [{"id": i} for i in ids]}
    return lambda url, timeout=None, **kw: R()


def test_modelos_indisponiveis_modelo_presente(monkeypatch):
    import llm_call as lc
    monkeypatch.setattr(lc.requests, "get", _fake_models_get(["a/x", "b/y"]))
    assert lc.modelos_indisponiveis(["a/x", "b/y"]) == []


def test_modelos_indisponiveis_modelo_ausente(monkeypatch):
    import llm_call as lc
    monkeypatch.setattr(lc.requests, "get", _fake_models_get(["a/x"]))
    assert lc.modelos_indisponiveis(["a/x", "google/gemini-2.5-flash"]) == ["google/gemini-2.5-flash"]


def test_modelos_indisponiveis_falha_de_rede_devolve_vazio(monkeypatch):
    import llm_call as lc

    def boom(*a, **k):
        raise lc.requests.exceptions.ConnectionError("sem rede")
    monkeypatch.setattr(lc.requests, "get", boom)
    assert lc.modelos_indisponiveis(["a/x"]) == []


def test_modelos_em_uso_sem_duplicatas(monkeypatch):
    import llm_call as lc
    monkeypatch.setenv("OPENROUTER_MODEL", "deepseek/deepseek-chat")
    monkeypatch.setenv("CREATIVE_MODEL", "deepseek/deepseek-v4-pro")
    monkeypatch.delenv("EDITORIAL_MODEL", raising=False)
    assert lc.modelos_em_uso() == ["deepseek/deepseek-chat", "deepseek/deepseek-v4-pro"]
