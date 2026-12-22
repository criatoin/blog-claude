"""Ajustes da revisão da rodada 2: WordPress fora, foto no bot e perda do processed_emails.json. Sem rede."""
import json
import sys
from datetime import datetime, timedelta, timezone
from pathlib import Path
from types import SimpleNamespace

import pytest

sys.path.insert(0, str(Path(__file__).resolve().parent.parent / "execution"))

import gmail_fetch
import llm_call
import telegram_bot as tb
import telegram_pendencias as pend


# ─── WordPress fora do ar ────────────────────────────────────────────────────

def _ciclo(monkeypatch, tmp_path, recentes, argv=()):
    import run_releases as rr
    reg = {"alertas": [], "registros": [], "processados": []}
    monkeypatch.setattr(rr, "PROCESSED_FILE", tmp_path / "processed_emails.json")
    monkeypatch.setattr(rr, "TRAVA_CICLO", tmp_path / "ciclo")
    monkeypatch.setattr(rr, "_guard_horario", lambda: None)
    monkeypatch.setattr(rr, "_alertar", lambda chave, msg: reg["alertas"].append(chave))
    monkeypatch.setattr(rr, "_reg", lambda dry, evento, **d: reg["registros"].append((evento, d)))
    monkeypatch.setattr(rr, "processar_email",
                        lambda e, **k: reg["processados"].append(k["recentes"]) or {"relevante": False})
    monkeypatch.setattr(llm_call, "modelos_indisponiveis", lambda m: [])
    monkeypatch.setattr(rr, "_run_json",
                        lambda args: [{"id": "<a>"}] if args[0].endswith("gmail_fetch.py") else recentes)
    monkeypatch.setattr(sys, "argv", ["run_releases.py", *argv])
    try:
        rr.main()
    except SystemExit:
        pass
    return reg


@pytest.mark.parametrize("falha", [None, {"erro": "x"}], ids=["sem_saida", "formato_errado"])
def test_wordpress_fora_encerra_o_ciclo(monkeypatch, tmp_path, falha):
    reg = _ciclo(monkeypatch, tmp_path, falha)
    assert reg["processados"] == [] and reg["alertas"] == ["wordpress_fora"]
    assert reg["registros"] == [("ciclo_releases", {"total": 0, "relevantes": 0, "descartados": 0,
                                                    "rascunhos": 0, "erros": 1, "erro": "wordpress_fora"})]
    assert not (tmp_path / "releases_tentativas.json").exists()


def test_lista_vazia_segue_normal(monkeypatch, tmp_path):
    reg = _ciclo(monkeypatch, tmp_path, [])
    assert reg["processados"] == [[]] and reg["alertas"] == []


def test_dry_run_segue_sem_alertar(monkeypatch, tmp_path):
    reg = _ciclo(monkeypatch, tmp_path, None, argv=["--dry-run"])
    assert reg["processados"] == [[]] and reg["alertas"] == []


# ─── Foto no bot ─────────────────────────────────────────────────────────────

ENTRADA = {"post_id": 77, "slug": "s", "titulo": "Jazz & <Blues>", "suggestion_path": "",
           "edit_url": "https://x/wp-admin/post.php?post=77&action=edit"}


@pytest.fixture
def bot(monkeypatch, tmp_path):
    monkeypatch.setattr(pend, "PENDING_IMAGES_FILE", tmp_path / "pending_images.json")
    estado_bot = SimpleNamespace(textos=[], api=[], foto_ok=True, card=0, travado=[])

    def api(metodo, **kw):
        estado_bot.api.append((metodo, kw.get("json")))
        import estado
        with estado.trava(pend.PENDING_IMAGES_FILE, esperar=False) as livre:
            estado_bot.travado.append(not livre)
        return {"ok": True}

    def rodar_json(args, rotulo, **k):
        nome = Path(args[0]).name
        if nome == "image_process.py":
            return {"path": str(tmp_path / "capa.webp")} if estado_bot.foto_ok else None
        return {"ok": True} if nome == "wp_publish.py" else None

    monkeypatch.setattr(tb, "_api", api)
    monkeypatch.setattr(tb, "_chat_id", lambda: "1")
    monkeypatch.setattr(tb, "_send_text", lambda t: estado_bot.textos.append(t))
    monkeypatch.setattr(tb.processos, "rodar_json", rodar_json)
    monkeypatch.setattr(tb.processos, "rodar", lambda *a, **k: SimpleNamespace(returncode=estado_bot.card))
    return estado_bot


def test_card_final_que_nao_sai_avisa_no_chat(bot):
    bot.card = 1
    tb._completar_com_imagem(ENTRADA, "foto.jpg", "10")
    aviso = bot.textos[-1]
    assert "#77" in aviso and "Jazz &amp; &lt;Blues&gt;" in aviso
    assert "https://x/wp-admin/post.php?post=77&amp;action=edit" in aviso


def test_card_que_sai_nao_gera_aviso(bot):
    tb._completar_com_imagem(ENTRADA, "foto.jpg", "10")
    assert bot.textos == []


@pytest.mark.parametrize("sugestao", [False, True])
def test_falha_na_foto_devolve_a_pendencia(bot, tmp_path, sugestao):
    entrada = dict(ENTRADA)
    if sugestao:
        arq = tmp_path / "sug.jpg"
        arq.write_bytes(b"x")
        entrada["suggestion_path"] = str(arq)
    bot.foto_ok = False
    tb._completar_com_imagem(entrada, "foto.jpg", "10")
    estado_img = pend._load_pending_images()
    assert estado_img["cards"] == {"10": entrada}
    assert estado_img["awaiting"] == {"post_id": 77, "msg_id": "10"}
    metodo, corpo = bot.api[-1]
    botoes = [b["callback_data"] for b in json.loads(corpo["reply_markup"])["inline_keyboard"][0]]
    assert metodo == "editMessageReplyMarkup" and corpo["message_id"] == 10
    assert botoes == (["usethis:77", "sendphoto:77"] if sugestao else ["sendphoto:77"])
    assert not any(bot.travado) and "Tente outra foto" in bot.textos[-1]


def test_nova_foto_depois_da_falha_resolve(bot, monkeypatch, tmp_path):
    monkeypatch.setattr(tb, "PROJECT_DIR", tmp_path)
    monkeypatch.setattr(tb, "_token", lambda: "t")
    monkeypatch.setattr(tb, "_api", lambda m, **k: {"ok": True, "result": {"file_path": "f.jpg"}})
    monkeypatch.setattr(tb.requests, "get",
                        lambda *a, **k: SimpleNamespace(content=b"x", raise_for_status=lambda: None))
    pend._atualizar_pending_images(lambda d: (d["cards"].__setitem__("10", dict(ENTRADA)),
                                              d.__setitem__("awaiting", {"post_id": 77, "msg_id": "10"})))
    mensagem = {"photo": [{"file_id": "a"}]}
    bot.foto_ok = False
    tb._handle_photo_message(mensagem)
    assert "10" in pend._load_pending_images()["cards"]
    bot.foto_ok = True
    tb._handle_photo_message(mensagem)
    assert pend._load_pending_images()["cards"] == {} and not pend._load_pending_images()["awaiting"]


# ─── processed_emails.json perdido ───────────────────────────────────────────

AGORA = datetime(2026, 12, 21, 15, 0, tzinfo=timezone.utc)


def _buscar(monkeypatch, tmp_path, conteudo, agora=AGORA):
    """Devolve a data usada no SINCE."""
    arquivo = tmp_path / "processed_emails.json"
    if conteudo is not None:
        arquivo.write_text(conteudo, encoding="utf-8")
    criterios = []

    class Caixa:
        login = select = logout = lambda self, *a: None

        def search(self, _, criterio):
            criterios.append(criterio)
            return "OK", [b""]

    class Relogio(datetime):
        @classmethod
        def now(cls, tz=None):
            return agora

    monkeypatch.setenv("IMAP_USER", "u")
    monkeypatch.setenv("IMAP_PASSWORD", "p")
    monkeypatch.setattr(gmail_fetch, "PROCESSADOS_FILE", arquivo)
    monkeypatch.setattr(gmail_fetch.imaplib, "IMAP4_SSL", lambda *a, **k: Caixa())
    monkeypatch.setattr(gmail_fetch, "datetime", Relogio)
    gmail_fetch.fetch_emails(10, tmp_path / "anexos")
    return criterios[0].split('"')[1]


@pytest.mark.parametrize("conteudo", [None, "{ quebrado", '{"a": 1}'], ids=["ausente", "corrompido", "outro_tipo"])
def test_sem_processados_usa_a_janela_antiga(monkeypatch, tmp_path, capsys, conteudo):
    assert _buscar(monkeypatch, tmp_path, conteudo) == "21-Dec-2026"
    assert "AVISO" in capsys.readouterr().err


def test_lista_vazia_conta_como_existente(monkeypatch, tmp_path):
    assert _buscar(monkeypatch, tmp_path, "[]") == "17-Dec-2026"


def test_janela_nao_volta_para_antes_da_perda(monkeypatch, tmp_path):
    """Depois do primeiro rascunho o arquivo volta a existir; os e-mails de antes continuam fora."""
    assert _buscar(monkeypatch, tmp_path, None) == "21-Dec-2026"
    assert _buscar(monkeypatch, tmp_path, '["<x>"]', AGORA + timedelta(hours=1)) == "21-Dec-2026"
    assert _buscar(monkeypatch, tmp_path, '["<x>"]', AGORA + timedelta(days=10)) == "27-Dec-2026"
