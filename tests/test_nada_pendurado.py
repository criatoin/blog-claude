"""Rodada 2, grupo A: nenhuma chamada externa pode ficar pendurada. Sem rede."""
import subprocess
import sys
from pathlib import Path

import pytest
import requests

sys.path.insert(0, str(Path(__file__).resolve().parent.parent / "execution"))

import gmail_fetch
import llm_call
import processos
import run_resumo_diario as rd
import wp_publish

RAIZ = Path(__file__).resolve().parent.parent


def test_google_genai_nao_rebaixa_a_producao():
    assert "google-genai>=1.0.0,<4" in (RAIZ / "requirements.txt").read_text(encoding="utf-8")


# ─── WordPress ───────────────────────────────────────────────────────────────

class _Resp:
    ok, status_code, headers = True, 200, {}

    def __init__(self, payload):
        self._p = payload

    def json(self):
        return self._p


def _env_wp(monkeypatch):
    monkeypatch.setenv("WP_URL", "https://exemplo.com")
    monkeypatch.setenv("WP_USER", "usuario-x")
    monkeypatch.setenv("WP_APP_PASSWORD", "senha-secreta")


def test_toda_chamada_ao_wp_tem_timeout(monkeypatch, tmp_path):
    _env_wp(monkeypatch)
    vistos = []

    def fake(metodo):
        def chamar(url, **kw):
            vistos.append((metodo, url.split("/wp-json/")[1], kw.get("timeout")))
            if url.endswith("/tags") and metodo == "get":
                return _Resp([])
            if metodo == "get" and url.endswith("/posts"):
                return _Resp([])
            return _Resp({"id": 1, "status": "draft", "aioseo_meta_data": {}})
        return chamar
    for m in ("get", "post", "delete"):
        monkeypatch.setattr(wp_publish.requests, m, fake(m))
    img = tmp_path / "a.jpg"
    img.write_bytes(b"x")
    wp_publish.create_post("t", "h", image_path=str(img), tag_names=["x"])
    wp_publish.publish_post(1)
    wp_publish.trash_post(1)
    wp_publish.find_post(slug="s")
    wp_publish.recent_posts(1)
    wp_publish.set_featured(1, str(img))
    wp_publish.set_seo(1, "t", "d")
    assert vistos and all(t for _, _, t in vistos), vistos
    por_rota = {(m, r): t for m, r, t in vistos}
    assert por_rota[("post", "wp/v2/media")] == 60 and por_rota[("post", "wp/v2/posts")] == 60
    assert por_rota[("post", "wp/v2/posts/1")] == 30


@pytest.mark.parametrize("comando", [["publish", "--post-id", "1"], ["trash", "--post-id", "1"],
                                     ["find", "--slug", "s"]])
def test_erro_de_rede_no_wp_sai_1_sem_traceback_nem_credencial(monkeypatch, capsys, comando):
    _env_wp(monkeypatch)

    def cai(url, **kw):
        raise requests.ConnectTimeout(f"timeout em {url} auth={kw.get('auth')}")
    for m in ("get", "post", "delete"):
        monkeypatch.setattr(wp_publish.requests, m, cai)
    monkeypatch.setattr(sys, "argv", ["wp_publish.py", *comando])
    with pytest.raises(SystemExit) as saida:
        wp_publish.main()
    err = capsys.readouterr().err
    assert saida.value.code == 1
    assert "ConnectTimeout" in err and "senha-secreta" not in err and "Traceback" not in err


# ─── IMAP ────────────────────────────────────────────────────────────────────

def test_imap_tem_timeout(monkeypatch, tmp_path):
    monkeypatch.setenv("IMAP_USER", "u")
    monkeypatch.setenv("IMAP_PASSWORD", "p")
    vistos = []

    def fake(host, port, **kw):
        vistos.append(kw.get("timeout"))
        raise OSError("sem rede")
    monkeypatch.setattr(gmail_fetch.imaplib, "IMAP4_SSL", fake)
    with pytest.raises(SystemExit):
        gmail_fetch.fetch_emails(10, tmp_path)
    assert vistos == [60]


# ─── Subprocessos ────────────────────────────────────────────────────────────

def test_rodar_estourado_devolve_124_sem_excecao(tmp_path, capsys):
    script = tmp_path / "dorme.py"
    script.write_text("import time; time.sleep(30)", encoding="utf-8")
    r = processos.rodar([str(script)], timeout=0.5)
    assert r.returncode == 124 and "dorme.py" in r.stderr and "0.5" in r.stderr
    assert processos.rodar_json([str(script)], "t", executor=lambda a: processos.rodar(a, timeout=0.5)) is None
    assert "Tempo limite" in capsys.readouterr().err


def test_tempo_limite_padrao_e_600(monkeypatch):
    vistos = []
    monkeypatch.setattr(subprocess, "run", lambda args, **kw: vistos.append(kw["timeout"]) or
                        subprocess.CompletedProcess(args, 0, "{}", ""))
    processos.rodar(["x.py"])
    rd.enviar("oi")
    assert vistos == [600, 600]


def test_resumo_diario_estourado_devolve_falso(monkeypatch):
    def estoura(args, **kw):
        raise subprocess.TimeoutExpired(args, kw["timeout"])
    monkeypatch.setattr(rd.subprocess, "run", estoura)
    assert rd.enviar("oi") is False


# ─── LLM ─────────────────────────────────────────────────────────────────────

def _resposta(status, corpo=b'{"error": "x"}'):
    r = requests.Response()
    r.status_code, r._content, r.url = status, corpo, "https://openrouter.ai/api/v1/chat/completions"
    return r


def _llm(monkeypatch, *respostas):
    monkeypatch.setenv("OPENROUTER_API_KEY", "k")
    fila, esperas, chamadas = list(respostas), [], []
    monkeypatch.setattr(llm_call.requests, "post",
                        lambda *a, **k: chamadas.append(1) or (fila.pop(0) if len(fila) > 1 else fila[0]))
    monkeypatch.setattr(llm_call.time, "sleep", esperas.append)
    return chamadas, esperas


def test_429_espera_30s_e_tenta_de_novo(monkeypatch):
    ok = _resposta(200, b'{"choices": [{"message": {"content": "oi"}}]}')
    chamadas, esperas = _llm(monkeypatch, _resposta(429), ok)
    assert llm_call.llm_call("s", "u") == "oi"
    assert esperas == [30] and len(chamadas) == 2


def test_429_na_ultima_tentativa_nao_espera(monkeypatch):
    chamadas, esperas = _llm(monkeypatch, _resposta(429))
    with pytest.raises(RuntimeError):
        llm_call.llm_call("s", "u")
    assert len(chamadas) == 3 and esperas == [30, 30]


@pytest.mark.parametrize("status", [400, 401, 402, 403, 404])
def test_erro_definitivo_falha_na_hora(monkeypatch, status):
    chamadas, esperas = _llm(monkeypatch, _resposta(status))
    with pytest.raises(RuntimeError, match=f"HTTP {status}"):
        llm_call.llm_call("s", "u")
    assert len(chamadas) == 1 and esperas == []


def test_500_continua_tentando(monkeypatch):
    chamadas, esperas = _llm(monkeypatch, _resposta(500))
    with pytest.raises(RuntimeError):
        llm_call.llm_call("s", "u")
    assert len(chamadas) == 3 and esperas == [2, 4]
