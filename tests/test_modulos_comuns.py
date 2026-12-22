"""config, telegram_api, processos e google_oauth. Sem rede."""
import importlib.util
import sys
import types
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).resolve().parent.parent / "execution"))

import config
import processos
import telegram_api


def _importar_google_oauth():
    """Sem as bibliotecas do Google instaladas, importa com substitutos só durante o import."""
    try:
        tem_google = importlib.util.find_spec("google.oauth2") is not None
    except ModuleNotFoundError:
        tem_google = False
    if tem_google:
        import google_oauth
        return google_oauth
    falsos = {n: types.ModuleType(n) for n in (
        "google", "google.auth", "google.auth.transport", "google.auth.transport.requests",
        "google.oauth2", "google.oauth2.credentials")}
    falsos["google.auth.transport.requests"].Request = object
    falsos["google.oauth2.credentials"].Credentials = type("Credentials", (), {
        "from_authorized_user_file": staticmethod(lambda f: None)})
    with pytest.MonkeyPatch.context() as mp:
        for nome, mod in falsos.items():
            mp.setitem(sys.modules, nome, mod)
        sys.modules.pop("google_oauth", None)
        import google_oauth
        sys.modules.pop("google_oauth")
    return google_oauth


google_oauth = _importar_google_oauth()


def test_config():
    assert config.TMP == config.RAIZ / ".tmp" and (config.RAIZ / "execution").is_dir()
    assert config.VALID_CATEGORY_IDS == {10, 11, 12, 13, 19, 22, 23, 384, 533, 540, 561}
    assert str(config.FUSO) == "America/Sao_Paulo"


def test_escapar():
    assert telegram_api.escapar("a.b (c)\\") == "a\\.b \\(c\\)\\\\"


def test_token_ausente_sai(monkeypatch):
    monkeypatch.delenv("TELEGRAM_BOT_TOKEN", raising=False)
    with pytest.raises(SystemExit):
        telegram_api.token()


@pytest.mark.parametrize("kwargs, esperado", [({}, 30), ({"poll_timeout": 30}, 40), ({"http_timeout": 45}, 45)])
def test_timeouts(monkeypatch, kwargs, esperado):
    monkeypatch.setenv("TELEGRAM_BOT_TOKEN", "t")
    vistos = []

    class R:
        def json(self):
            return {"ok": True}
    monkeypatch.setattr(telegram_api.requests, "post", lambda url, timeout, **k: vistos.append(timeout) or R())
    assert telegram_api.chamar("getMe", **kwargs) == {"ok": True}
    assert vistos == [esperado]


def test_chamar_seguro_nao_levanta_nem_mostra_token(monkeypatch, capsys):
    monkeypatch.setenv("TELEGRAM_BOT_TOKEN", "segredo-abc")

    def falha(url, **k):
        raise telegram_api.requests.ConnectionError(f"falhou em {url}")
    monkeypatch.setattr(telegram_api.requests, "post", falha)
    assert telegram_api.chamar_seguro("getMe") == {"ok": False}
    assert "segredo-abc" not in capsys.readouterr().err


def test_rodar_usa_o_mesmo_python_na_raiz(tmp_path):
    script = tmp_path / "s.py"
    script.write_text("import json, os, sys; print(json.dumps([sys.executable, os.getcwd(), 'ção']))",
                      encoding="utf-8")
    script.write_text(script.read_text(encoding="utf-8").replace(
        "print(", "sys.stdout.reconfigure(encoding='utf-8'); print("), encoding="utf-8")
    exe, cwd, acento = processos.rodar_json([str(script)], "teste")
    assert Path(exe) == Path(sys.executable) and Path(cwd) == config.RAIZ and acento == "ção"


def test_rodar_json_erro_devolve_none(tmp_path, capsys):
    script = tmp_path / "s.py"
    script.write_text("print('nao-json')", encoding="utf-8")
    assert processos.rodar_json([str(script)], "teste") is None
    assert processos.rodar_json([str(tmp_path / "nao.py")], "teste") is None
    assert "[teste]" in capsys.readouterr().err


def test_credenciais_validas_do_arquivo(monkeypatch, tmp_path):
    arquivo = tmp_path / "token.json"
    arquivo.write_text("{}", encoding="utf-8")

    class C:
        valid = True
    monkeypatch.setattr(google_oauth.Credentials, "from_authorized_user_file", lambda f: C)
    assert google_oauth.obter_credenciais(["e"], str(arquivo), "S", "e") is C


def test_credenciais_sem_variaveis_sai(monkeypatch, tmp_path):
    for v in ("GOOGLE_CLIENT_ID", "GOOGLE_CLIENT_SECRET", "GOOGLE_REFRESH_TOKEN"):
        monkeypatch.delenv(v, raising=False)
    with pytest.raises(SystemExit):
        google_oauth.obter_credenciais(["e"], str(tmp_path / "nao.json"), "S", "e")


def test_linha_de_comando_do_telegram_nao_exige_sheets_row_id(monkeypatch, capsys):
    import telegram_cards
    import telegram_notify
    vistos = []
    monkeypatch.setattr(telegram_cards, "cmd_send_release", lambda *a, **k: vistos.append(a) or {"ok": True})
    monkeypatch.setattr(sys, "argv", ["telegram_notify.py", "send-release", "--post-id", "1", "--title", "t",
                                      "--summary", "s", "--edit-url", "u", "--cover", "c"])
    telegram_notify.main()
    assert vistos == [(1, "t", "s", "u", "c", "0")]
