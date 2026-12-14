"""Orquestração do carrossel semanal: janela, erros, semana vazia, fluxo feliz. Sem rede."""
import json
import sys
from datetime import date
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

import run_carrossel_semanal as run
import telegram_notify as tn
import wp_publish

FIXTURE = Path(__file__).parent / "fixtures" / "semana_2026-12-17.json"


def test_janela():
    assert run.janela(date(2026, 12, 17)) == (date(2026, 12, 17), date(2026, 12, 23))
    assert run.janela(date(2026, 12, 14)) == (date(2026, 12, 17), date(2026, 12, 23))
    assert run.janela(date(2026, 12, 18)) == (date(2026, 12, 24), date(2026, 12, 30))


@pytest.fixture
def envio(monkeypatch, tmp_path):
    monkeypatch.chdir(tmp_path)
    monkeypatch.setattr(run, "PASTA_BASE", tmp_path / "carrossel")
    monkeypatch.setattr(run, "TRAVA", tmp_path / "carrossel.lock")
    textos, carrosseis = [], []
    monkeypatch.setattr(tn, "cmd_send_text", lambda m: textos.append(m) or {"ok": True})
    monkeypatch.setattr(
        tn, "cmd_send_carrossel",
        lambda arquivos, legenda, periodo, de=None: carrosseis.append((arquivos, legenda, periodo)) or {"ok": True},
    )
    return textos, carrosseis


def test_rota_indisponivel_avisa_telegram(monkeypatch, envio):
    textos, carrosseis = envio
    monkeypatch.setattr(wp_publish, "agenda_semana",
                        lambda de, ate: {"ok": False, "status": 404, "message": "x"})
    assert run.main(date(2026, 12, 14)) == 1
    assert len(textos) == 1 and "404" in textos[0]
    assert carrosseis == []


def test_semana_vazia_so_avisa(monkeypatch, envio):
    textos, carrosseis = envio
    monkeypatch.setattr(wp_publish, "agenda_semana",
                        lambda de, ate: {"ok": True, "de": "2026-12-17", "ate": "2026-12-23", "eventos": []})
    assert run.main(date(2026, 12, 14)) == 0
    assert len(textos) == 1 and "vazia" in textos[0]
    assert carrosseis == []


def test_fluxo_feliz(monkeypatch, envio):
    textos, carrosseis = envio
    dados = json.loads(FIXTURE.read_text(encoding="utf-8"))
    dados["ok"] = True
    monkeypatch.setattr(wp_publish, "agenda_semana", lambda de, ate: dados)

    def falso(c, pasta, baixar=None):
        pasta.mkdir(parents=True, exist_ok=True)
        arqs = []
        for i in range(4):
            p = pasta / f"slide-{i + 1}.png"
            p.write_bytes(b"x")
            arqs.append(p)
        return arqs

    monkeypatch.setattr(run, "desenhar", falso)
    assert run.main(date(2026, 12, 14)) == 0
    assert len(carrosseis) == 1
    arquivos, legenda, periodo = carrosseis[0]
    assert len(arquivos) == 4
    assert "QUI 17" in legenda
    assert periodo


def test_cmd_send_carrossel_album_legenda_e_botao(monkeypatch, tmp_path):
    monkeypatch.setenv("TELEGRAM_BOT_TOKEN", "t")
    monkeypatch.setenv("TELEGRAM_CHAT_ID", "c")
    chamadas = []
    monkeypatch.setattr(tn, "_api", lambda m, poll_timeout=0, **kw: chamadas.append((m, kw)) or {"ok": True})
    arqs = []
    for i in range(4):
        p = tmp_path / f"s{i}.png"
        p.write_bytes(b"x")
        arqs.append(p)
    legenda = "a <b> & " + "linha\n" * 1500
    r = tn.cmd_send_carrossel(arqs, legenda, "17 a 23/12")
    assert r["ok"]
    m0, kw0 = chamadas[0]
    assert m0 == "sendMediaGroup" and len(kw0["files"]) == 4
    assert json.loads(kw0["data"]["media"])[3] == {"type": "document", "media": "attach://f3"}
    msgs = [kw["json"] for m, kw in chamadas[1:]]
    assert len(msgs) >= 2 and all(len(x["text"]) <= 4096 for x in msgs)
    assert "&lt;b&gt;" in msgs[0]["text"] and "17 a 23/12" in msgs[0]["text"]
    assert "reply_markup" not in msgs[0]
    assert msgs[-1]["reply_markup"]["inline_keyboard"][0][0]["callback_data"] == "agsem:regen"
    chamadas.clear()
    tn.cmd_send_carrossel(arqs, "x", "17 a 23/12", date(2026, 12, 17))
    assert chamadas[-1][1]["json"]["reply_markup"]["inline_keyboard"][0][0]["callback_data"] == "agsem:regen:2026-12-17"


def test_agenda_semana_get_e_erro(monkeypatch):
    monkeypatch.setattr(wp_publish, "get_config", lambda: ("https://x.com", ("u", "p")))
    visto = {}

    class R:
        ok = True
        status_code = 200
        text = ""
        def json(self): return {"de": "a", "eventos": []}

    monkeypatch.setattr(wp_publish.requests, "get", lambda url, **kw: visto.update(url=url, **kw) or R())
    r = wp_publish.agenda_semana(date(2026, 12, 17), date(2026, 12, 23))
    assert r["ok"] and visto["url"].endswith("/wp-json/agenda/v1/semana")
    assert visto["params"] == {"de": "2026-12-17", "ate": "2026-12-23"}

    def boom(*a, **k): raise wp_publish.requests.ConnectionError("fora")
    monkeypatch.setattr(wp_publish.requests, "get", boom)
    assert wp_publish.agenda_semana(date(2026, 12, 17), date(2026, 12, 23))["ok"] is False


def test_erro_da_rota_e_escapado(monkeypatch, envio):
    textos, _ = envio
    monkeypatch.setattr(wp_publish, "agenda_semana",
                        lambda de, ate: {"ok": False, "status": 500, "message": "<html><b>erro</b> & co</html>"})
    assert run.main(date(2026, 12, 14)) == 1
    assert "<html>" not in textos[0] and "&lt;html&gt;" in textos[0] and "500" in textos[0]


def test_organizar_levantando_avisa_e_retorna_1(monkeypatch, envio):
    textos, carrosseis = envio
    monkeypatch.setattr(wp_publish, "agenda_semana", lambda de, ate: {"ok": True, "eventos": [{}]})

    def quebra(d):
        raise KeyError("<de>")

    monkeypatch.setattr(run, "organizar", quebra)
    assert run.main(date(2026, 12, 14)) == 1
    assert len(textos) == 1 and "&lt;de&gt;" in textos[0]
    assert carrosseis == []


def test_aviso_que_falha_nao_levanta(monkeypatch, envio):
    monkeypatch.setattr(wp_publish, "agenda_semana",
                        lambda de, ate: {"ok": False, "status": 404, "message": "x"})

    def boom(m):
        raise RuntimeError("telegram fora")

    monkeypatch.setattr(tn, "cmd_send_text", boom)
    assert run.main(date(2026, 12, 14)) == 1


def test_cmd_send_carrossel_um_arquivo_usa_senddocument(monkeypatch, tmp_path):
    monkeypatch.setenv("TELEGRAM_BOT_TOKEN", "t")
    monkeypatch.setenv("TELEGRAM_CHAT_ID", "c")
    chamadas = []
    monkeypatch.setattr(tn, "_api", lambda m, poll_timeout=0, **kw: chamadas.append(m) or {"ok": True})
    p = tmp_path / "a.png"
    p.write_bytes(b"x")
    assert tn.cmd_send_carrossel([p], "leg", "p")["ok"]
    assert chamadas[0] == "sendDocument"


@pytest.mark.parametrize("n", [0, 11])
def test_cmd_send_carrossel_quantidade_invalida(monkeypatch, tmp_path, n):
    monkeypatch.setenv("TELEGRAM_BOT_TOKEN", "t")
    monkeypatch.setenv("TELEGRAM_CHAT_ID", "c")
    with pytest.raises(ValueError):
        tn.cmd_send_carrossel([tmp_path / f"{i}.png" for i in range(n)], "l", "p")


def test_trava_recente_nao_gera(monkeypatch, envio):
    textos, carrosseis = envio
    run.TRAVA.write_text("x")
    chamou = []
    monkeypatch.setattr(wp_publish, "agenda_semana", lambda de, ate: chamou.append(1) or {})
    assert run.main(date(2026, 12, 14)) == 0
    assert chamou == [] and run.TRAVA.exists()


def test_trava_removida_ao_fim(monkeypatch, envio):
    monkeypatch.setattr(wp_publish, "agenda_semana",
                        lambda de, ate: {"ok": False, "status": 500, "message": "x"})
    run.main(date(2026, 12, 14))
    assert not run.TRAVA.exists()


def _dados_fixture():
    dados = json.loads(FIXTURE.read_text(encoding="utf-8"))
    dados["ok"] = True
    return dados


def test_falha_no_envio_avisa_e_retorna_1(monkeypatch, envio, capsys):
    textos, _ = envio
    monkeypatch.setattr(wp_publish, "agenda_semana", lambda de, ate: _dados_fixture())
    monkeypatch.setattr(run, "desenhar", lambda c, pasta: [pasta / "a.jpg"])
    monkeypatch.setattr(tn, "cmd_send_carrossel", lambda *a, **k: {"ok": False})
    assert run.main(date(2026, 12, 14)) == 1
    assert any("envio ao Telegram falhou" in t for t in textos)
    err = capsys.readouterr().err
    assert "falha no envio" in err and "slides enviados" not in err


def test_de_explicito_ignora_ajuste_de_quinta(monkeypatch, envio):
    visto = {}
    def rota(de, ate):
        visto["j"] = (de, ate)
        return {"ok": True, "de": de.isoformat(), "ate": ate.isoformat(), "eventos": []}
    monkeypatch.setattr(wp_publish, "agenda_semana", rota)
    assert run.main(date(2026, 12, 18), de=date(2026, 12, 17)) == 0  # sexta
    assert visto["j"] == (date(2026, 12, 17), date(2026, 12, 23))


def test_cortado_vai_para_stderr(monkeypatch, envio, capsys):
    dados = {"ok": True, "de": "2026-12-17", "ate": "2026-12-23", "eventos": [], "cortado": True}
    monkeypatch.setattr(wp_publish, "agenda_semana", lambda de, ate: dados)
    run.main(date(2026, 12, 14))
    assert "cortado" in capsys.readouterr().err
