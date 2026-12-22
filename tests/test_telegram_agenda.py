"""Card da agenda no Telegram e callbacks agpub:/agdesc:. Sem rede."""
import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

import telegram_bot as tb
import telegram_cards as tc
import telegram_pendencias as tp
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
    monkeypatch.setattr(tp, "PENDING_AGENDA_FILE", tmp_path / "pending_agenda.json")


def test_texto_card_tem_alertas_e_links():
    t = tc.texto_card_agenda(DADOS)
    assert t.count("⚠️") == 2
    assert "Horário não confirmado" in t
    assert "Ver prévia" in t and "Editar no painel" in t
    assert "📅" in t and "📍" in t and "🏷️" in t and "✉️" in t
    assert "—" not in t


def test_texto_card_escapa_markdown():
    t = tc.texto_card_agenda(DADOS)
    assert "*Show \\(gratuito\\) \\- Praça\\.*" in t


def test_teclado_callbacks():
    kb = tc.teclado_agenda(7)
    assert kb == {"inline_keyboard": [[
        {"text": "✅ Publicar na agenda", "callback_data": "agpub:7"},
        {"text": "🗑️ Descartar", "callback_data": "agdesc:7"},
    ]]}


def test_send_agenda_grava_estado(monkeypatch, tmp_path):
    _env(monkeypatch, tmp_path)
    chamadas = []
    monkeypatch.setattr(tc, "_api", lambda m, poll_timeout=0, **k: (
        chamadas.append(m) or {"ok": True, "result": {"message_id": 55}}))
    r = tc.cmd_send_agenda(DADOS)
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
    tb._handle_agenda_callback("agpub", 7, "cb", "999", "Dan", chat_id="c")
    assert [c[0] for c in calls] == ["answerCallbackQuery"]


def test_callback_publicar_chama_rota_e_limpa_estado(monkeypatch, tmp_path):
    _env(monkeypatch, tmp_path)
    _estado(tmp_path)
    calls = _calls(monkeypatch)
    monkeypatch.setattr(wp_publish, "agenda_publicar",
                        lambda i: {"ok": True, "id": i, "status": "publish", "url": "https://x/e/7"})
    tb._handle_agenda_callback("agpub", 7, "cb", "55", "Dan", chat_id="c")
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
    tb._handle_agenda_callback("agdesc", 7, "cb", "55", "Dan", chat_id="c")
    assert any("Descartado" in json.dumps(c[1], ensure_ascii=False) for c in calls)
    assert json.loads((tmp_path / "pending_agenda.json").read_text(encoding="utf-8")) == {}


def test_callback_erro_mantem_botoes(monkeypatch, tmp_path):
    _env(monkeypatch, tmp_path)
    _estado(tmp_path)
    calls = _calls(monkeypatch)
    monkeypatch.setattr(wp_publish, "agenda_publicar",
                        lambda i: {"ok": False, "status": 409, "message": "Este evento já foi descartado."})
    tb._handle_agenda_callback("agpub", 7, "cb", "55", "Dan", chat_id="c")
    metodos = [c[0] for c in calls]
    assert "editMessageReplyMarkup" not in metodos
    assert "answerCallbackQuery" in metodos
    assert any("já foi descartado" in json.dumps(c[1], ensure_ascii=False) for c in calls)
    assert "55" in json.loads((tmp_path / "pending_agenda.json").read_text(encoding="utf-8"))


def _longo():
    d = dict(DADOS)
    d["alertas"] = ["Alerta muito longo número %d com texto extra para estourar o limite" % i
                    for i in range(30)]
    return d


def _foto(tmp_path):
    f = tmp_path / "f.jpg"
    f.write_bytes(b"x")
    return str(f)


def test_card_longo_foto_sem_truncar_e_teclado_na_mensagem(monkeypatch, tmp_path):
    _env(monkeypatch, tmp_path)
    chamadas = []

    def fake(m, poll_timeout=0, **k):
        chamadas.append((m, k))
        return {"ok": True, "result": {"message_id": 10 if m == "sendPhoto" else 11}}

    monkeypatch.setattr(tc, "_api", fake)
    d = _longo()
    texto = tc.texto_card_agenda(d)
    assert len(texto) > 1024
    r = tc.cmd_send_agenda(d, foto=_foto(tmp_path))
    assert [c[0] for c in chamadas] == ["sendPhoto", "sendMessage"]
    assert "reply_markup" not in chamadas[0][1]["data"]
    assert "…" not in chamadas[0][1]["data"]["caption"]
    assert chamadas[1][1]["json"]["text"] == texto
    assert chamadas[1][1]["json"]["reply_markup"] == tc.teclado_agenda(7)
    assert r["message_id"] == 11
    st = json.loads((tmp_path / "pending_agenda.json").read_text(encoding="utf-8"))
    assert list(st) == ["11"]


def test_foto_falha_cai_para_texto(monkeypatch, tmp_path):
    _env(monkeypatch, tmp_path)
    chamadas = []

    def fake(m, poll_timeout=0, **k):
        chamadas.append(m)
        if m == "sendPhoto":
            return {"ok": False}
        return {"ok": True, "result": {"message_id": 5}}

    monkeypatch.setattr(tc, "_api", fake)
    r = tc.cmd_send_agenda(DADOS, foto=_foto(tmp_path))
    assert chamadas == ["sendPhoto", "sendMessage"] and r["message_id"] == 5


def test_foto_inexistente_loga_e_envia_texto(monkeypatch, tmp_path, capsys):
    _env(monkeypatch, tmp_path)
    chamadas = []
    monkeypatch.setattr(tc, "_api", lambda m, poll_timeout=0, **k: (
        chamadas.append(m) or {"ok": True, "result": {"message_id": 5}}))
    tc.cmd_send_agenda(DADOS, foto=str(tmp_path / "nao.jpg"))
    assert chamadas == ["sendMessage"]
    assert "nao encontrada" in capsys.readouterr().err


def test_barra_invertida_e_url_com_parenteses():
    d = dict(DADOS)
    d["titulo"] = "A\\B"
    d["preview_url"] = "https://x.com/a-b_(1)/p.html"
    t = tc.texto_card_agenda(d)
    assert "*A\\\\B*" in t
    assert "(https://x.com/a-b_(1\\)/p.html)" in t


def test_callback_chat_nao_autorizado(monkeypatch, tmp_path):
    _env(monkeypatch, tmp_path)
    _estado(tmp_path)
    calls = _calls(monkeypatch)
    monkeypatch.setattr(wp_publish, "agenda_publicar",
                        lambda i: (_ for _ in ()).throw(AssertionError("não deveria chamar")))
    tb._handle_agenda_callback("agpub", 7, "cb", "55", "Dan", chat_id="outro")
    assert len(calls) == 1 and calls[0][1]["json"]["text"] == "Não autorizado"
    assert "55" in json.loads((tmp_path / "pending_agenda.json").read_text(encoding="utf-8"))


def test_callback_excecao_responde_e_mantem_estado(monkeypatch, tmp_path):
    _env(monkeypatch, tmp_path)
    _estado(tmp_path)
    calls = _calls(monkeypatch)

    def boom(i):
        raise RuntimeError("x")

    monkeypatch.setattr(wp_publish, "agenda_publicar", boom)
    tb._handle_agenda_callback("agpub", 7, "cb", "55", "Dan", chat_id="c")
    assert calls[-1][1]["json"]["text"] == "Erro, tente de novo"
    assert "55" in json.loads((tmp_path / "pending_agenda.json").read_text(encoding="utf-8"))


def test_estado_nao_depende_do_cwd(monkeypatch, tmp_path):
    raiz = Path(__file__).resolve().parent.parent
    # a constante real e absoluta e ancorada na raiz do projeto (nao no cwd do cron)
    assert tp.PENDING_AGENDA_FILE == raiz / ".tmp" / "pending_agenda.json"
    alvo = tmp_path / "projeto" / ".tmp" / "pending_agenda.json"
    monkeypatch.setenv("TELEGRAM_BOT_TOKEN", "t")
    monkeypatch.setenv("TELEGRAM_CHAT_ID", "c")
    monkeypatch.setattr(tp, "PENDING_AGENDA_FILE", alvo)
    cwd = tmp_path / "home_do_cron"
    cwd.mkdir()
    monkeypatch.chdir(cwd)
    monkeypatch.setattr(tc, "_api", lambda m, poll_timeout=0, **k: {"ok": True, "result": {"message_id": 9}})
    assert tc.cmd_send_agenda(DADOS)["ok"]
    assert alvo.exists() and not (cwd / ".tmp").exists()
    assert not list(alvo.parent.glob("*.tmp"))  # escrita atomica nao deixa resto


def test_callback_chat_id_com_espaco_e_aceito(monkeypatch, tmp_path):
    _env(monkeypatch, tmp_path)
    monkeypatch.setenv("TELEGRAM_CHAT_ID", " c ")
    respostas = []
    monkeypatch.setattr(tb, "_api", lambda m, **k: respostas.append(k["json"].get("text")) or {"ok": True})
    tb._handle_agenda_callback("agpub", 7, "cb", "55", "u", chat_id="c")
    assert "Não autorizado" not in respostas
