"""Card da agenda no Telegram e callbacks agpub:/agdesc:. Sem rede."""
import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

import telegram_bot as tb
import telegram_notify as tn
import wp_publish

DADOS = {
    "evento_id": 7, "titulo": "Show (gratuito) - Praça.", "quando": "12/12/2026 às 19h",
    "onde": "Praça Central", "cidade_nome": "Americana", "categoria_nome": "Música",
    "edit_url": "https://x/edit", "preview_url": "https://x/prev",
    "assunto_release": "Release do show", "alertas": ["Horário não confirmado", "Preço ambíguo"],
}


def _env(monkeypatch, tmp_path):
    monkeypatch.setenv("TELEGRAM_BOT_TOKEN", "t")
    monkeypatch.setenv("TELEGRAM_CHAT_ID", "c")
    monkeypatch.setattr(tn, "PENDING_AGENDA_FILE", tmp_path / "pending_agenda.json")


def test_texto_card_tem_alertas_e_links():
    t = tn.texto_card_agenda(DADOS)
    assert t.count("⚠️") == 2
    assert "Horário não confirmado" in t
    assert "Ver prévia" in t and "Editar no painel" in t
    assert "📅" in t and "📍" in t and "🏷️" in t and "✉️" in t
    assert "—" not in t


def test_texto_card_escapa_markdown():
    t = tn.texto_card_agenda(DADOS)
    assert "*Show \\(gratuito\\) \\- Praça\\.*" in t


def test_teclado_callbacks():
    kb = tn.teclado_agenda(7)
    assert kb == {"inline_keyboard": [[
        {"text": "✅ Publicar na agenda", "callback_data": "agpub:7"},
        {"text": "🗑️ Descartar", "callback_data": "agdesc:7"},
    ]]}


def test_send_agenda_grava_estado(monkeypatch, tmp_path):
    _env(monkeypatch, tmp_path)
    chamadas = []
    monkeypatch.setattr(tn, "_api", lambda m, poll_timeout=0, **k: (
        chamadas.append(m) or {"ok": True, "result": {"message_id": 55}}))
    r = tn.cmd_send_agenda(DADOS)
    assert r["ok"] and chamadas == ["sendMessage"]
    st = json.loads((tmp_path / "pending_agenda.json").read_text(encoding="utf-8"))
    assert st["55"] == {"evento_id": 7, "titulo": DADOS["titulo"]}


def _estado(tmp_path):
    (tmp_path / "pending_agenda.json").write_text(
        json.dumps({"55": {"evento_id": 7, "titulo": "T"}}), encoding="utf-8")


def _calls(monkeypatch):
    calls = []
    monkeypatch.setattr(tb, "_api", lambda m, **k: calls.append((m, k)) or {"ok": True})
    return calls


def test_callback_fora_do_estado_ignora(monkeypatch, tmp_path):
    _env(monkeypatch, tmp_path)
    calls = _calls(monkeypatch)
    monkeypatch.setattr(wp_publish, "agenda_publicar",
                        lambda i: (_ for _ in ()).throw(AssertionError("não deveria chamar")))
    tb._handle_agenda_callback("agpub", 7, "cb", "999", "Dan")
    assert [c[0] for c in calls] == ["answerCallbackQuery"]


def test_callback_publicar_chama_rota_e_limpa_estado(monkeypatch, tmp_path):
    _env(monkeypatch, tmp_path)
    _estado(tmp_path)
    calls = _calls(monkeypatch)
    monkeypatch.setattr(wp_publish, "agenda_publicar",
                        lambda i: {"ok": True, "id": i, "status": "publish", "url": "https://x/e/7"})
    tb._handle_agenda_callback("agpub", 7, "cb", "55", "Dan")
    metodos = [c[0] for c in calls]
    assert "answerCallbackQuery" in metodos and "editMessageReplyMarkup" in metodos
    assert any("https://x/e/7" in json.dumps(c[1]) for c in calls if c[0] == "sendMessage")
    assert json.loads((tmp_path / "pending_agenda.json").read_text(encoding="utf-8")) == {}


def test_callback_descartar(monkeypatch, tmp_path):
    _env(monkeypatch, tmp_path)
    _estado(tmp_path)
    calls = _calls(monkeypatch)
    monkeypatch.setattr(wp_publish, "agenda_descartar",
                        lambda i: {"ok": True, "id": i, "status": "trash"})
    tb._handle_agenda_callback("agdesc", 7, "cb", "55", "Dan")
    assert any("Descartado" in json.dumps(c[1], ensure_ascii=False) for c in calls)
    assert json.loads((tmp_path / "pending_agenda.json").read_text(encoding="utf-8")) == {}


def test_callback_erro_mantem_botoes(monkeypatch, tmp_path):
    _env(monkeypatch, tmp_path)
    _estado(tmp_path)
    calls = _calls(monkeypatch)
    monkeypatch.setattr(wp_publish, "agenda_publicar",
                        lambda i: {"ok": False, "status": 409, "message": "Este evento já foi descartado."})
    tb._handle_agenda_callback("agpub", 7, "cb", "55", "Dan")
    metodos = [c[0] for c in calls]
    assert "editMessageReplyMarkup" not in metodos
    assert "answerCallbackQuery" in metodos
    assert any("já foi descartado" in json.dumps(c[1], ensure_ascii=False) for c in calls)
    assert "55" in json.loads((tmp_path / "pending_agenda.json").read_text(encoding="utf-8"))
