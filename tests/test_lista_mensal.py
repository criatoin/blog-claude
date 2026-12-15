"""run_lista_mensal: coleta, deduplicação, HTML, mês seguinte, idempotência e N<5 (tudo com mocks)."""
import sys
from datetime import date
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

import run_lista_mensal as rl
import telegram_notify
import wp_publish

HOJE = date(2026, 12, 25)


def ev(i, titulo, dias, hora="20:00:00", cidade="Americana", local="Teatro Municipal", gratuito=True, preco=""):
    return {"evento_id": i, "titulo": titulo, "permalink": f"https://x/agenda/{i}/", "cidade": cidade,
            "local_nome": local, "gratuito": gratuito, "preco": preco,
            "ocorrencias": [{"inicio": f"{d} {hora}", "fim": f"{d} 22:00:00"} for d in dias]}


def post(i, titulo, servico, status="publish", data="2026-12-20T10:00:00"):
    return {"id": i, "title": titulo, "status": status, "date": data, "link": f"https://x/p{i}/",
            "edit_url": f"https://x/wp-admin/post.php?post={i}&action=edit",
            "content": f"<p>Texto.</p><h2>Serviço</h2><ul>{servico}</ul><p>Fim</p>"}


SERV = ("<li><strong>Data:</strong> 16 de janeiro</li><li><strong>Horário:</strong> 20h</li>"
        "<li><strong>Local:</strong> Teatro Municipal, Americana</li><li><strong>Entrada:</strong> gratuita</li>")


@pytest.fixture
def mundo(monkeypatch, tmp_path):
    """WP e Telegram falsos; devolve o registro do que foi chamado."""
    reg = {"criados": [], "seo": [], "textos": [], "alertas": [], "agenda": {}, "posts": []}

    def semana(de, ate):
        evs = [e for e in reg["agenda"].get("eventos", [])
               if any(de.isoformat() <= o["inicio"][:10] <= ate.isoformat() for o in e["ocorrencias"])]
        if reg["agenda"].get("erro"):
            return {"ok": False, "status": 500, "message": "boom"}
        return {"ok": True, "de": de.isoformat(), "ate": ate.isoformat(), "eventos": evs}

    monkeypatch.setattr(wp_publish, "agenda_semana", semana)
    monkeypatch.setattr(wp_publish, "posts_com_conteudo", lambda days=75: reg["posts"])

    def criar(titulo, corpo, image_path="", category_id=0, tag_names=None):
        reg["criados"].append({"titulo": titulo, "html": corpo, "cat": category_id})
        return {"post_id": 99, "status": "draft", "url": "https://x/p99", "edit_url": "https://x/wp-admin/post.php?post=99&action=edit"}

    monkeypatch.setattr(wp_publish, "create_post", criar)
    monkeypatch.setattr(wp_publish, "set_seo", lambda *a, **k: reg["seo"].append(a) or {"seo_gravado": True})
    monkeypatch.setattr(telegram_notify, "cmd_send_text", lambda t: reg["textos"].append(t) or {"ok": True})
    monkeypatch.setattr(telegram_notify, "cmd_send_alert", lambda c, m: reg["alertas"].append((c, m)) or {"enviado": True})
    return reg


# ── mês e janelas ──
def test_mes_seguinte_e_virada_de_ano():
    assert rl.mes_alvo(date(2026, 12, 25), None) == (2027, 1)
    assert rl.mes_alvo(date(2027, 1, 25), None) == (2027, 2)
    assert rl.mes_alvo(date(2026, 12, 25), "2027-03") == (2027, 3)


@pytest.mark.parametrize("ruim", ["2027-13", "27-01", "janeiro", "2027-1"])
def test_mes_invalido(ruim):
    with pytest.raises(ValueError):
        rl.mes_alvo(HOJE, ruim)


def test_janelas_cobrem_o_mes_sem_buraco():
    j = rl.janelas(2027, 1)
    assert j[0] == (date(2027, 1, 1), date(2027, 1, 7)) and j[-1] == (date(2027, 1, 29), date(2027, 1, 31))
    assert len(j) == 5 and rl.janelas(2027, 2)[-1][1] == date(2027, 2, 28)
    for (_, fim), (ini, _) in zip(j, j[1:]):
        assert (ini - fim).days == 1


# ── coleta ──
def test_agenda_une_janelas_e_filtra_o_mes(mundo):
    # evento em cartaz de 28/12 a 03/01: aparece em 2 janelas; só 01..03/01 contam em janeiro
    mundo["agenda"]["eventos"] = [ev(1, "Peça Natalina", ["2026-12-28", "2027-01-02", "2027-01-03"])]
    r = rl.coletar_agenda(2027, 1)
    assert r["ok"] and len(r["itens"]) == 1
    assert r["itens"][0].datas == [date(2027, 1, 2), date(2027, 1, 3)]


def test_agenda_erro_da_rota(mundo):
    mundo["agenda"]["erro"] = True
    r = rl.coletar_agenda(2027, 1)
    assert r["ok"] is False and "boom" in r["message"]


def test_preco_da_agenda_so_numero_ganha_rs(mundo):
    mundo["agenda"]["eventos"] = [ev(1, "Show", ["2027-01-10"], gratuito=False, preco="5"),
                                  ev(2, "Peça", ["2027-01-11"], gratuito=False, preco="R$ 30 inteira")]
    precos = {i.evento_id: i.preco for i in rl.coletar_agenda(2027, 1)["itens"]}
    assert precos == {1: "R$ 5", 2: "R$ 30 inteira"}


def test_materia_data_hora_local_e_ano():
    it = rl._dados_da_materia(post(7, "Show gratuito em Americana", SERV, data="2026-12-20T10:00:00"), 2027, 1)
    assert it.datas == [date(2027, 1, 16)]
    assert it.hora == "20h" and it.local == "Teatro Municipal, Americana"
    assert it.cidade == "Americana" and it.gratuito is True


def test_materia_fora_do_mes_ou_sem_servico_nao_entra():
    assert rl._dados_da_materia(post(7, "X", SERV), 2027, 2) is None
    sem = {"id": 8, "title": "Agenda", "status": "publish", "date": "2026-12-01T00:00:00", "link": "l",
           "content": "<p>Show dia 16 de janeiro às 20h</p>"}
    assert rl._dados_da_materia(sem, 2027, 1) is None


def test_materia_ano_explicito_vence_a_regra():
    s = "<li>Data: 16 de janeiro de 2026</li>"
    assert rl._dados_da_materia(post(7, "X", s), 2027, 1) is None


def test_materias_janela_75_dias_e_ignora_a_propria_lista():
    posts = [post(1, "Show A", SERV, data="2026-12-20T10:00:00"),
             post(2, "Show velho", SERV, data="2026-08-01T10:00:00"),
             post(3, "O que fazer em janeiro em Americana e região: 3 programações", SERV)]
    assert [m.titulo for m in rl.coletar_materias(posts, 2027, 1, HOJE)] == ["Show A"]


# ── deduplicação ──
def test_materia_publicada_igual_a_agenda_vira_um_item(mundo):
    mundo["agenda"]["eventos"] = [ev(1, "Show de Natal na Praça", ["2027-01-16"])]
    agenda = rl.coletar_agenda(2027, 1)["itens"]
    mats = [rl._dados_da_materia(post(7, "Show de Natal na Praça em Americana", SERV), 2027, 1)]
    res = rl.deduplicar(agenda, mats)
    assert len(res["itens"]) == 1 and res["fundidas"] == 1
    assert res["itens"][0].materia_link == "https://x/p7/"


def test_mesmo_titulo_em_data_diferente_nao_funde(mundo):
    mundo["agenda"]["eventos"] = [ev(1, "Show de Natal na Praça", ["2027-01-20"])]
    agenda = rl.coletar_agenda(2027, 1)["itens"]
    mats = [rl._dados_da_materia(post(7, "Show de Natal na Praça", SERV), 2027, 1)]
    assert len(rl.deduplicar(agenda, mats)["itens"]) == 2


def test_mesmo_local_e_palavras_de_assunto_funde(mundo):
    mundo["agenda"]["eventos"] = [ev(1, "Show Solidário de Natal da Fraternidade", ["2027-01-16"], local="Teatro Municipal")]
    agenda = rl.coletar_agenda(2027, 1)["itens"]
    mats = [rl._dados_da_materia(post(7, "Show solidário arrecada produtos de limpeza", SERV), 2027, 1)]
    assert rl.deduplicar(agenda, mats)["fundidas"] == 1


def test_rascunho_vai_so_para_faltam_e_nao_para_o_html(mundo):
    mundo["agenda"]["eventos"] = [ev(1, "Sarau Poético", ["2027-01-05"])]
    agenda = rl.coletar_agenda(2027, 1)["itens"]
    rasc = rl._dados_da_materia(post(7, "Festival de Jazz em Americana", SERV, status="draft"), 2027, 1)
    res = rl.deduplicar(agenda, [rasc])
    assert [r.titulo for r in res["faltam"]] == ["Festival de Jazz em Americana"]
    assert len(res["itens"]) == 1
    assert "Festival de Jazz" not in rl.montar_html(res["itens"], 2027, 1, HOJE)


def test_rascunho_que_repete_item_da_lista_nao_falta(mundo):
    mundo["agenda"]["eventos"] = [ev(1, "Festival de Jazz em Americana", ["2027-01-16"])]
    agenda = rl.coletar_agenda(2027, 1)["itens"]
    rasc = rl._dados_da_materia(post(7, "Festival de Jazz em Americana", SERV, status="draft"), 2027, 1)
    assert rl.deduplicar(agenda, [rasc])["faltam"] == []


# ── HTML ──
def test_html_estrutura_e_rodape(mundo):
    mundo["agenda"]["eventos"] = [ev(1, "Show & Cia", ["2027-01-16"]), ev(2, "Peça", ["2027-01-03"], gratuito=False, preco="30"),
                                  ev(3, "Sarau", ["2027-01-30"], cidade="Nova Odessa", local="Estação")]
    itens = rl.coletar_agenda(2027, 1)["itens"]
    h = rl.montar_html(itens, 2027, 1, HOJE)
    assert "<h2>De 1 a 7 de janeiro</h2>" in h and "<h2>De 15 a 21 de janeiro</h2>" in h
    assert "<h2>De 29 a 31 de janeiro</h2>" in h and "<h2>De 8 a 14" not in h
    assert h.index("Peça") < h.index("Show &amp; Cia") < h.index("Sarau")
    assert '<h3><a href="https://x/agenda/1/">Show &amp; Cia</a></h3>' in h
    assert "📅 sábado, 16 de janeiro, 20h às 22h · 📍 Teatro Municipal, Americana · 💲 grátis" in h
    assert "💲 R$ 30" in h
    assert "Americana e Nova Odessa" in h and "Reunimos 3 programações" in h
    assert "Programação conferida em 25 de dezembro de 2026. Sujeita a mudanças — confirme no link de cada evento." in h


def test_titulo_singular_e_plural():
    assert rl.titulo_da_lista(1, 12) == "O que fazer em janeiro em Americana e região: 12 programações"
    assert rl.titulo_da_lista(2, 1).endswith("1 programação")


def test_seo_dentro_dos_limites():
    for mes in range(1, 13):
        s = rl.dados_seo(mes, 99)
        assert len(s["title"]) <= 60 and len(s["description"]) <= 155
        assert s["keyphrase"].startswith("o que fazer em Americana em ")


# ── execução ──
def _agenda_com(mundo, n):
    mundo["agenda"]["eventos"] = [ev(i, f"Evento número {i} distinto{'x' * i}", [f"2027-01-{i + 1:02d}"]) for i in range(1, n + 1)]


def test_gerar_cria_rascunho_na_categoria_eventos_com_seo_e_card(mundo):
    _agenda_com(mundo, 6)
    mundo["posts"] = [post(7, "Festival de Jazz", SERV, status="draft")]
    assert rl.gerar(2027, 1, HOJE) == 0
    assert len(mundo["criados"]) == 1 and mundo["criados"][0]["cat"] == 12
    assert mundo["criados"][0]["titulo"] == "O que fazer em janeiro em Americana e região: 6 programações"
    assert len(mundo["seo"]) == 1 and mundo["seo"][0][0] == 99
    card = mundo["textos"][0]
    assert "6 itens (agenda 6, matérias 0)" in card and "Faltam publicar:</b> 1 rascunho" in card
    assert "Festival de Jazz" in card and "post=99" in card and "Lista fraca" not in card


def test_gerar_lista_fraca_avisa_no_topo(mundo):
    _agenda_com(mundo, 2)
    rl.gerar(2027, 1, HOJE)
    assert mundo["textos"][0].startswith("⚠️ <b>Lista fraca: só 2 itens")


def test_gerar_sem_nada_nao_cria_rascunho(mundo):
    assert rl.gerar(2027, 1, HOJE) == 0
    assert mundo["criados"] == [] and "NÃO criada" in mundo["textos"][0]


def test_idempotencia_nao_cria_segundo_rascunho(mundo):
    _agenda_com(mundo, 6)
    mundo["posts"] = [{"id": 50, "title": "O que fazer em janeiro em Americana e região: 4 programações",
                       "status": "draft", "date": "2026-12-25T09:00:00", "link": "l", "content": "",
                       "edit_url": "https://x/wp-admin/post.php?post=50&action=edit"}]
    assert rl.gerar(2027, 1, HOJE) == 0
    assert mundo["criados"] == [] and "já existe" in mundo["textos"][0] and "post=50" in mundo["textos"][0]
    # lista de outro mês não bloqueia
    assert rl.lista_existente(mundo["posts"], 2) is None


def test_agenda_fora_do_ar_alerta_e_nao_cria(mundo):
    mundo["agenda"]["erro"] = True
    assert rl.gerar(2027, 1, HOJE) == 1
    assert mundo["criados"] == [] and mundo["alertas"] and "boom" in mundo["alertas"][0][1]


def test_dry_run_nao_escreve_nada(mundo, capsys):
    _agenda_com(mundo, 6)
    assert rl.main(["--mes", "2027-01", "--dry-run"], hoje=HOJE) == 0
    out = capsys.readouterr().out
    assert mundo["criados"] == [] and mundo["textos"] == [] and "CONTAGENS: total=6" in out


def test_main_sem_mes_usa_o_seguinte(mundo, capsys):
    _agenda_com(mundo, 6)
    assert rl.main(["--dry-run"], hoje=date(2026, 12, 25)) == 0
    assert "janeiro" in capsys.readouterr().out


def test_card_corta_lista_de_rascunhos_longa():
    faltam = [rl.Item(origem="materia", titulo="T" * 80, link="l", datas=[date(2027, 1, 1)], edit_url="https://x/e") for _ in range(80)]
    card = rl.montar_card(1, 6, 0, 0, faltam, "https://x/e", 6)
    assert len(card) < 4096 and "…e mais" in card
