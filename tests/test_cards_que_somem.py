"""Rodada 2, grupo C: nenhum card some em silêncio. Sem rede."""
import io
import json
import re
import sys
from pathlib import Path
from types import SimpleNamespace

import pytest

sys.path.insert(0, str(Path(__file__).resolve().parent.parent / "execution"))

import telegram_cards as tc
import telegram_notify
import telegram_pendencias as pend
import wp_publish

EDIT = "https://maisblog.com.br/wp-admin/post.php?post=77&action=edit"
LONGO = "Festa (junina) - R$ 10,00! " * 100


def _markdown_valido(t: str):
    """Sem escape partido, com negrito/itálico fechados e links inteiros."""
    sem_link = re.sub(r"\[(?:\\.|[^\]\\])*\]\((?:\\.|[^)\\])*\)", "", t)
    sem_escape = re.sub(r"\\.", "", sem_link, flags=re.S)
    assert "\\" not in sem_escape, "escape partido"
    assert not set(sem_escape) & set("[]()~`>#+-=|{}.!"), "caractere sem escape ou link partido"
    assert sem_escape.count("*") % 2 == 0 and sem_escape.count("_") % 2 == 0


@pytest.fixture
def api(monkeypatch, tmp_path):
    for nome in ("PENDING_FILE", "PENDING_IMAGES_FILE", "PENDING_AGENDA_FILE"):
        monkeypatch.setattr(pend, nome, tmp_path / f"{nome}.json")
    monkeypatch.setattr(tc, "_chat_id", lambda: "1")
    chamadas = []
    respostas = []

    def falsa(metodo, **kw):
        corpo = dict(kw.get("json") or kw.get("data"))
        arquivo = (kw.get("files") or {}).get("photo")
        chamadas.append({"metodo": metodo, **corpo, "bytes": arquivo.read() if arquivo else None})
        return respostas.pop(0) if respostas else {"ok": True, "result": {"message_id": len(chamadas)}}
    monkeypatch.setattr(tc, "_api", falsa)
    foto = tmp_path / "c.jpg"
    foto.write_bytes(b"jpg")
    return SimpleNamespace(chamadas=chamadas, respostas=respostas, foto=str(foto))


META = {"cidade": LONGO, "categoria": LONGO, "por_que_importa": LONGO, "acao_recomendada": LONGO,
        "checagem": LONGO, "faixa_verde": False, "faixa_motivos": [LONGO], "alertas": [LONGO, LONGO]}


@pytest.mark.parametrize("meta", [None, META], ids=["simples", "com_meta"])
@pytest.mark.parametrize("sobra", range(0, 4))
def test_legenda_longa_do_release_fica_valida(api, meta, sobra):
    tc.cmd_send_release(77, "." * sobra + LONGO, LONGO, EDIT, api.foto, "0",
                        ig_image_path=api.foto, ig_caption="." * sobra + "!" * 900, card_meta=meta)
    card, arte = api.chamadas
    for c in (card, arte):
        assert len(c["caption"]) <= 1024
        _markdown_valido(c["caption"])
    assert "Festa" in card["caption"] and f"[Editar rascunho]({EDIT})" in card["caption"]


def test_card_curto_nao_muda(api):
    tc.cmd_send_release(1, "Show.", "Resumo!", EDIT, "nao-existe.jpg", "0")
    assert api.chamadas[0]["text"] == f"📰 *Show\\.*\n\nResumo\\!\n\n[Editar rascunho]({EDIT})"


def test_imagem_pendente_longa(api):
    tc.cmd_send_image_pending({"post_id": 1, "titulo": LONGO, "edit_url": EDIT,
                               "suggestion_path": api.foto, "suggestion_credit": LONGO})
    legenda = api.chamadas[0]["caption"]
    assert len(legenda) <= 1024 and "Editar rascunho" in legenda
    _markdown_valido(legenda)


def test_agenda_longa(api):
    tc.cmd_send_agenda({"evento_id": 9, "titulo": LONGO * 3, "onde": LONGO * 3, "edit_url": EDIT,
                        "alertas": [LONGO]}, api.foto)
    foto, texto = api.chamadas
    assert len(foto["caption"]) <= 1024 and len(texto["text"]) <= 4096
    for t in (foto["caption"], texto["text"]):
        _markdown_valido(t)
    assert "Editar no painel" in texto["text"]


RECUSA = {"ok": False, "error_code": 400, "description": "Bad Request: can't parse entities"}

ENVIOS = {
    "release": lambda f: tc.cmd_send_release(77, "Show_1 *hoje*", "R$ 10,00 (meia)", EDIT, f, "0"),
    "release_texto": lambda f: tc.cmd_send_release(77, "Show_1 *hoje*", "R$ 10,00 (meia)", EDIT, "", "0"),
    "pendente": lambda f: tc.cmd_send_image_pending(
        {"post_id": 77, "titulo": "Show_1 *hoje*", "edit_url": EDIT, "suggestion_path": f}),
    "agenda": lambda f: tc.cmd_send_agenda(
        {"evento_id": 77, "titulo": "Show_1 *hoje*", "edit_url": EDIT}, f),
}


@pytest.mark.parametrize("envio", list(ENVIOS.values()), ids=list(ENVIOS))
def test_recusa_400_reenvia_em_texto_simples(api, envio):
    api.respostas.append(RECUSA)
    assert envio(api.foto)["ok"]
    a, b = api.chamadas
    assert b["metodo"] == a["metodo"] and "parse_mode" not in b
    assert b["reply_markup"] == a["reply_markup"] and b["bytes"] == a["bytes"]
    texto = b.get("caption") or b["text"]
    assert "Show_1 *hoje*" in texto and f": {EDIT}" in texto and "\\" not in texto


def test_arte_do_instagram_tambem_reenvia(api):
    api.respostas.extend([{"ok": True, "result": {"message_id": 1}}, RECUSA])
    tc.cmd_send_release(77, "t", "s", EDIT, api.foto, "0", ig_image_path=api.foto, ig_caption="oi!")
    assert "oi!" in api.chamadas[2]["caption"] and "parse_mode" not in api.chamadas[2]


@pytest.mark.parametrize("argv", [
    ["send-release", "--post-id", "1", "--title", "t", "--summary", "s", "--edit-url", EDIT, "--cover", "x"],
    ["send-image-pending", "--data", json.dumps({"post_id": 1})],
])
def test_cli_sai_com_erro_quando_o_card_nao_sai(api, monkeypatch, argv):
    api.respostas.extend([{"ok": False, "error_code": 500}])
    saida = io.TextIOWrapper(io.BytesIO(), encoding="utf-8")
    monkeypatch.setattr(sys, "stdout", saida)
    monkeypatch.setattr(sys, "argv", ["telegram_notify.py", *argv])
    with pytest.raises(SystemExit) as e:
        telegram_notify.main()
    assert e.value.code == 1 and b'"ok": false' in saida.buffer.getvalue()


@pytest.mark.parametrize("capa", ["c.jpg", ""], ids=["release", "imagem_pendente"])
def test_run_releases_alerta_quando_o_card_nao_sai(monkeypatch, capa):
    import run_releases as rr
    alertas = []
    monkeypatch.setattr(rr, "_run", lambda args: SimpleNamespace(returncode=1, stderr="x", stdout=""))
    monkeypatch.setattr(rr, "_alertar", lambda chave, msg: alertas.append((chave, msg)))
    img = {"cover_path": capa, "suggestion_path": "", "suggestion_credit": ""}
    rr._notificar_telegram({}, 77, "Festival de Jazz", "s", "<p>x</p>", EDIT, 1, img, "", "", "", {})
    assert alertas[0][0] == "card_falhou:77"
    assert "Festival de Jazz" in alertas[0][1] and EDIT in alertas[0][1]


def _resposta(status, codigo):
    return SimpleNamespace(status_code=status, ok=status < 400, text="", json=lambda: {"code": codigo})


@pytest.mark.parametrize("status, codigo", [(410, "rest_already_trashed"), (404, "rest_post_invalid_id")])
def test_lixeira_ou_inexistente_conta_como_descartado(monkeypatch, status, codigo):
    monkeypatch.setattr(wp_publish, "get_config", lambda: ("https://x", ("u", "p")))
    monkeypatch.setattr(wp_publish.requests, "delete", lambda *a, **k: _resposta(status, codigo))
    assert wp_publish.trash_post(5) == {"post_id": 5, "status": "trash", "url": "",
                                        "edit_url": "https://x/wp-admin/post.php?post=5&action=edit"}


@pytest.mark.parametrize("status, codigo", [(404, "rest_no_route"), (403, "rest_forbidden"), (500, "x")])
def test_outros_erros_da_lixeira_continuam_falhando(monkeypatch, status, codigo):
    monkeypatch.setattr(wp_publish, "get_config", lambda: ("https://x", ("u", "p")))
    monkeypatch.setattr(wp_publish.requests, "delete", lambda *a, **k: _resposta(status, codigo))
    with pytest.raises(SystemExit):
        wp_publish.trash_post(5)
