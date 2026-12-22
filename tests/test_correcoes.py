"""Bugs corrigidos na refatoração de 22/12/2026. Sem rede."""
import json
import subprocess
import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).resolve().parent.parent / "execution"))

import config
import estado
import registro
import telegram_bot as tb
import telegram_acoes as ta
import telegram_cards as tc
import telegram_pendencias as tp

RAIZ = Path(__file__).resolve().parent.parent


class P:
    def __init__(self, rc=0, out="{}"):
        self.returncode, self.stdout, self.stderr = rc, out, ""


def _env(monkeypatch, tmp_path):
    monkeypatch.setenv("TELEGRAM_BOT_TOKEN", "t")
    monkeypatch.setenv("TELEGRAM_CHAT_ID", "100")
    monkeypatch.setattr(registro, "ARQUIVO", tmp_path / "decisoes.jsonl")
    calls = []
    monkeypatch.setattr(tb, "_api", lambda m, **k: calls.append((m, k)) or {"ok": True})
    textos = []
    monkeypatch.setattr(tc, "cmd_send_text", lambda m: textos.append(m) or {"ok": True})
    monkeypatch.setattr(ta, "_revisoes_do_post", lambda p: 1)
    return calls, textos


# ─── 1. Falso sucesso ────────────────────────────────────────────────────────

def _explode(*a, **k):
    raise OSError("sem python")


FALHAS = [lambda *a, **k: P(1, ""), lambda *a, **k: P(0, "isto nao e json"), _explode]


@pytest.mark.parametrize("acao, verbo", [("publish", "publicar"), ("discard", "descartar")])
@pytest.mark.parametrize("falha", FALHAS, ids=["saida", "json", "excecao"])
def test_falha_no_wp_nao_vira_sucesso(monkeypatch, tmp_path, acao, verbo, falha):
    _, textos = _env(monkeypatch, tmp_path)
    monkeypatch.setattr(subprocess, "run", falha)
    r = ta._execute_action(acao, 7, "0", "M")
    assert r["ok"] is False
    assert textos == [f"❌ Não consegui {verbo} o post #7. Tente de novo."]
    assert registro.ler() == []


@pytest.mark.parametrize("acao", ["publish", "discard"])
def test_falha_mantem_pendencia_e_botoes(monkeypatch, tmp_path, acao):
    calls, _ = _env(monkeypatch, tmp_path)
    arq = tmp_path / "pending_approvals.json"
    estado.salvar_json(arq, {"55": {"post_id": 7, "sheets_row_id": "0"}})
    monkeypatch.setattr(tb, "PENDING_FILE", arq)
    monkeypatch.setattr(subprocess, "run", lambda *a, **k: P(1, ""))
    tb._handle_approval(acao, 7, "0", "cb", "55", "M")
    assert "editMessageReplyMarkup" not in [c[0] for c in calls]
    assert estado.ler_json(arq, {}) == {"55": {"post_id": 7, "sheets_row_id": "0"}}


# ─── 2. Escrita concorrente ──────────────────────────────────────────────────

def test_card_gravado_durante_o_download_nao_se_perde(monkeypatch, tmp_path):
    _env(monkeypatch, tmp_path)
    arq = tmp_path / "pending_images.json"
    monkeypatch.setattr(tp, "PENDING_IMAGES_FILE", arq)
    monkeypatch.setattr(tb, "PROJECT_DIR", tmp_path)
    estado.salvar_json(arq, {"cards": {"5": {"post_id": 1, "slug": "s"}},
                             "awaiting": {"post_id": 1, "msg_id": "5"}})
    monkeypatch.setattr(tb, "_api", lambda m, **k: {"ok": True, "result": {"file_path": "f.jpg"}})
    monkeypatch.setattr(tb, "_completar_com_imagem", lambda *a: None)

    class R:
        content = b"x"

        def raise_for_status(self):
            pass

    def baixar(url, **k):  # o cron registra outro card enquanto a foto baixa
        estado.atualizar_json(arq, {}, lambda d: d["cards"].__setitem__("6", {"post_id": 2}))
        return R()
    monkeypatch.setattr(tb.requests, "get", baixar)
    tb._handle_photo_message({"photo": [{"file_id": "a"}]})
    assert estado.ler_json(arq, {}) == {"cards": {"6": {"post_id": 2}}, "awaiting": None}


# ─── 3. Origem ───────────────────────────────────────────────────────────────

@pytest.mark.parametrize("data", ["publish:7:0", "discard:7:0", "produce:1", "usethis:7", "agsem:regen"])
def test_callback_de_outro_chat_e_recusado(monkeypatch, tmp_path, data):
    calls, _ = _env(monkeypatch, tmp_path)
    nao = lambda *a, **k: pytest.fail("não deveria executar")
    for nome in ("_handle_approval", "_handle_produce", "_handle_image_callback", "_handle_carrossel_regen"):
        monkeypatch.setattr(tb, nome, nao)
    tb._tratar_update({"callback_query": {"id": "cb", "data": data,
                                          "message": {"message_id": 1, "chat": {"id": 999}}}})
    assert calls == [("answerCallbackQuery", {"json": {"callback_query_id": "cb", "text": "Não autorizado"}})]


def test_foto_de_outro_chat_e_ignorada(monkeypatch, tmp_path):
    _env(monkeypatch, tmp_path)
    vistas = []
    monkeypatch.setattr(tb, "_handle_photo_message", vistas.append)
    tb._tratar_update({"message": {"photo": [1], "chat": {"id": 999}}})
    assert vistas == []
    tb._tratar_update({"message": {"photo": [1], "chat": {"id": 100}}})
    assert len(vistas) == 1


def test_callback_do_chat_certo_passa(monkeypatch, tmp_path):
    _env(monkeypatch, tmp_path)
    vistos = []
    monkeypatch.setattr(tb, "_handle_approval", lambda *a: vistos.append(a))
    tb._tratar_update({"callback_query": {"id": "cb", "data": "publish:7:0", "from": {"first_name": "M"},
                                          "message": {"message_id": 1, "chat": {"id": 100}}}})
    assert vistos == [("publish", 7, "0", "cb", "1", "M")]


# ─── 4. Foto ─────────────────────────────────────────────────────────────────

class _Http404:
    content = b"Not Found"

    def raise_for_status(self):
        raise tb.requests.HTTPError("404 para https://api.telegram.org/file/bot-segredo/x")


def _sem_rede(*a, **k):
    raise tb.requests.ConnectionError("caiu")


@pytest.mark.parametrize("get", [_sem_rede, lambda *a, **k: _Http404()], ids=["rede", "http"])
def test_download_com_falha_mantem_pendencia(monkeypatch, tmp_path, capsys, get):
    _env(monkeypatch, tmp_path)
    arq = tmp_path / "pending_images.json"
    monkeypatch.setattr(tp, "PENDING_IMAGES_FILE", arq)
    monkeypatch.setattr(tb, "PROJECT_DIR", tmp_path)
    antes = {"cards": {"5": {"post_id": 1, "slug": "s"}}, "awaiting": {"post_id": 1, "msg_id": "5"}}
    estado.salvar_json(arq, antes)
    textos = []
    monkeypatch.setattr(tb, "_send_text", textos.append)
    monkeypatch.setattr(tb, "_api", lambda m, **k: {"ok": True, "result": {"file_path": "f.jpg"}})
    monkeypatch.setattr(tb, "_completar_com_imagem", lambda *a: pytest.fail("não deveria processar"))
    monkeypatch.setattr(tb.requests, "get", get)
    tb._handle_photo_message({"photo": [{"file_id": "a"}]})
    assert estado.ler_json(arq, {}) == antes
    assert textos == ["❌ Não consegui baixar a foto. Tente novamente."]
    assert "segredo" not in capsys.readouterr().err


# ─── 5. Ciclos sobrepostos ───────────────────────────────────────────────────

def test_ciclo_em_andamento_faz_o_segundo_sair(monkeypatch, tmp_path, capsys):
    import run_releases as rr
    monkeypatch.setattr(rr, "TRAVA_CICLO", tmp_path / "run_releases")
    monkeypatch.setattr(rr, "_guard_horario", lambda: None)
    monkeypatch.setattr(rr, "_run_json", lambda a: pytest.fail("não deveria buscar e-mails"))
    monkeypatch.setattr(sys, "argv", ["run_releases.py"])
    with estado.trava(tmp_path / "run_releases"):
        with pytest.raises(SystemExit) as saida:
            rr.main()
    assert saida.value.code == 0
    assert "Outro ciclo" in capsys.readouterr().err


# ─── 6. Caminhos ─────────────────────────────────────────────────────────────

def test_estado_do_telegram_ancorado_na_raiz():
    for nome, arquivo in [("PENDING_FILE", "pending_approvals.json"), ("ALERTAS_FILE", "alertas_enviados.json"),
                          ("PENDING_PAUTAS_FILE", "pending_pautas.json"),
                          ("PENDING_IMAGES_FILE", "pending_images.json")]:
        assert getattr(tp, nome) == config.TMP / arquivo
