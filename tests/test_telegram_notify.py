"""Testa card de imagem pendente e estado pending_images."""
import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))


def test_send_image_pending_registra_estado(monkeypatch, tmp_path):
    import telegram_cards as tc
    import telegram_pendencias as tp

    monkeypatch.setenv("TELEGRAM_BOT_TOKEN", "t")
    monkeypatch.setenv("TELEGRAM_CHAT_ID", "c")
    monkeypatch.setattr(tp, "PENDING_IMAGES_FILE", tmp_path / "pending_images.json")

    captured = {}

    def fake_api(method, poll_timeout=0, **kwargs):
        captured["method"] = method
        captured["kwargs"] = kwargs
        return {"ok": True, "result": {"message_id": 99}}

    monkeypatch.setattr(tc, "_api", fake_api)

    data = {
        "post_id": 42, "slug": "meu-post", "titulo": "Título",
        "category_name": "Cultura", "art_title": "Título arte",
        "art_subtitle": "apoio", "legenda_curta": "leg", "legenda_longa": "leg2",
        "edit_url": "https://x/edit", "summary": "resumo", "card_meta": {},
        "suggestion_path": "", "suggestion_credit": "",
    }
    result = tc.cmd_send_image_pending(data)
    assert result["ok"] is True

    state = json.loads((tmp_path / "pending_images.json").read_text(encoding="utf-8"))
    assert state["cards"]["99"]["post_id"] == 42
    assert state["awaiting"] is None

    # botões corretos no teclado
    kb = captured["kwargs"]["json"]["reply_markup"]["inline_keyboard"]
    datas = [b["callback_data"] for row in kb for b in row]
    assert "sendphoto:42" in datas
    assert "usethis:42" not in datas  # sem sugestão, botão "usar" não aparece


# ─── Alerta com deduplicação ──────────

def test_send_alert_deduplica_por_6h(monkeypatch, tmp_path):
    import telegram_cards as tc
    import telegram_pendencias as tp

    monkeypatch.setattr(tp, "ALERTAS_FILE", tmp_path / "alertas.json")
    chamadas = []
    monkeypatch.setattr(tc, "cmd_send_text", lambda m: chamadas.append(m) or {"ok": True})
    agora = [1000.0]
    monkeypatch.setattr(tc.time, "time", lambda: agora[0])

    r1 = tc.cmd_send_alert("k1", "o modelo <X> sumiu")
    assert r1["enviado"] is True and len(chamadas) == 1
    assert chamadas[0].startswith("⚠️ Automação +blog com problema")
    assert "&lt;X&gt;" in chamadas[0]

    agora[0] += 3600
    r2 = tc.cmd_send_alert("k1", "o modelo <X> sumiu")
    assert r2 == {"enviado": False, "motivo": "repetido"} and len(chamadas) == 1

    # outra chave não é bloqueada
    assert tc.cmd_send_alert("k2", "outro")["enviado"] is True

    agora[0] += 6 * 3600 + 1
    assert tc.cmd_send_alert("k1", "o modelo <X> sumiu")["enviado"] is True
    assert len(chamadas) == 3


def test_send_alert_nao_grava_chave_se_envio_falhar(monkeypatch, tmp_path):
    import telegram_cards as tc
    import telegram_pendencias as tp

    monkeypatch.setattr(tp, "ALERTAS_FILE", tmp_path / "alertas.json")
    monkeypatch.setattr(tc, "cmd_send_text", lambda m: {"ok": False})
    assert tc.cmd_send_alert("k", "m")["enviado"] is False
    monkeypatch.setattr(tc, "cmd_send_text", lambda m: {"ok": True})
    assert tc.cmd_send_alert("k", "m")["enviado"] is True
