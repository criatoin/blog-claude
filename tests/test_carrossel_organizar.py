"""Testes da organização dos slides e da legenda do carrossel semanal (sem Pillow)."""
import json
from datetime import date
from pathlib import Path

from execution.carrossel_agenda import organizar, legenda

FIXTURE = Path(__file__).parent / "fixtures" / "semana_2026-12-17.json"


def _real():
    return json.loads(FIXTURE.read_text(encoding="utf-8"))


def _ev(i, titulo="Evento", dias=("2026-12-17",), hora="20:00:00", fim=None, prim=None,
        ult=None, cidade="Americana", gratuito=True, nivel="nenhum", capa="", cat="Show"):
    return {
        "evento_id": i, "titulo": titulo, "permalink": f"https://x/{i}",
        "cidade": cidade, "cidade_slug": "x", "local_nome": "Local", "gratuito": gratuito,
        "preco": "", "categoria_nome": cat, "nivel": nivel, "capa_url": capa,
        "primeira_data": prim or dias[0], "ultima_data": ult or dias[-1],
        "ocorrencias": [{"inicio": f"{d} {hora}", "fim": f"{d} {fim or hora}"} for d in dias],
    }


def _dados(eventos, de="2026-12-17", ate="2026-12-23"):
    return {"de": de, "ate": ate, "eventos": eventos}


def _dias(c):
    return [b.cabecalho for s in c.slides if s.tipo == "lista" for b in s.blocos]


def test_semana_real():
    c = organizar(_real())
    assert c.de == date(2026, 12, 17) and c.ate == date(2026, 12, 23)
    assert c.periodo == "17 a 23 de dezembro"
    assert c.cidades == ["Americana", "Santa Bárbara d'Oeste", "Nova Odessa"]
    assert [s.tipo for s in c.slides] == ["capa", "lista", "lista", "chamada"]
    l1, l2 = c.slides[1], c.slides[2]
    assert [b.cabecalho for b in l1.blocos] == ["QUI 17", "DOM 20"]
    assert [len(b.itens) for b in l1.blocos] == [2, 1]
    assert l1.blocos[0].subtitulo == "quinta-feira"
    assert [b.cabecalho for b in l2.blocos] == ["EM CARTAZ"]
    assert l2.blocos[0].tipo == "cartaz"
    assert len(l2.blocos[0].itens) == 2
    assert l2.blocos[0].subtitulo == "até sex"
    assert l2.blocos[0].itens[0].hora == "9h às 17h"  # "até sex" já está no subtítulo
    assert l1.titulo_secao == ""  # QUI 17 + DOM 20: não é só fim de semana
    assert l2.titulo_secao == ""  # subtítulo "até sex"
    assert c.restantes == 0
    horas = [i.hora for i in l1.blocos[0].itens]
    assert horas == ["18h30 às 22h", "22h às 19h"]
    assert l1.blocos[1].itens[0].hora == "17h às 23h"
    assert l1.blocos[1].itens[0].rotulo == "SHOW"
    assert l1.blocos[0].itens[0].rotulo == "GRÁTIS"


def test_titulo_secao_sem_fim_de_semana():
    c = organizar(_dados([_ev(1, dias=("2026-12-17",))]))
    assert c.slides[1].titulo_secao == ""


def test_rotulo_pago_sem_categoria():
    c = organizar(_dados([_ev(1, gratuito=False, cat="")]))
    assert c.slides[1].blocos[0].itens[0].rotulo == "PAGO"


def _blocos_cartaz(c):
    return [i.evento_id for s in c.slides for b in s.blocos if b.tipo == "cartaz" for i in b.itens]


def _ids_dia(c):
    return sorted(i.evento_id for s in c.slides for b in s.blocos if b.tipo == "dia" for i in b.itens)


def test_cartaz_limite():
    ev3 = _ev(1, dias=("2026-12-17", "2026-12-19", "2026-12-22"), prim="2026-12-17")
    ev2_novo = _ev(2, dias=("2026-12-17", "2026-12-18"), prim="2026-12-17")
    ev2_cartaz = _ev(3, dias=("2026-12-17", "2026-12-18"), prim="2026-12-10")
    ev2_semanal = _ev(4, dias=("2026-12-17", "2026-12-23"), prim="2026-12-10")
    c = organizar(_dados([ev3, ev2_novo, ev2_cartaz, ev2_semanal]))
    assert sorted(_blocos_cartaz(c)) == [1, 3]
    ids = [i.evento_id for s in c.slides for b in s.blocos if b.tipo == "dia" for i in b.itens]
    assert ids.count(2) == 2 and ids.count(4) == 2
    assert 1 not in ids and 3 not in ids


def test_cartaz_ate_data_final():
    ev = _ev(1, dias=("2026-12-17", "2026-12-18", "2026-12-19"), prim="2026-12-01", ult="2027-01-15")
    c = organizar(_dados([ev]))
    b = [b for s in c.slides for b in s.blocos if b.tipo == "cartaz"][0]
    assert b.subtitulo == "até 15/jan"
    assert b.itens[0].hora == "20h"  # mesmo "até" do subtítulo: só o horário


def test_cartaz_com_fins_diferentes_mantem_ate_no_item():
    a = _ev(1, "A", dias=("2026-12-17", "2026-12-18", "2026-12-19"), prim="2026-12-01", ult="2027-01-15")
    b = _ev(2, "B", dias=("2026-12-17", "2026-12-18", "2026-12-19"), prim="2026-12-01", ult="2027-02-10")
    c = organizar(_dados([a, b]))
    bl = [b for s in c.slides for b in s.blocos if b.tipo == "cartaz"][0]
    assert bl.subtitulo == "a semana toda"
    assert sorted(i.hora for i in bl.itens) == ["Até 10/fev · 20h", "Até 15/jan · 20h"]


def test_legenda_cartaz_usa_subtitulo_quando_item_so_tem_horario():
    ev = _ev(1, "Expo", dias=("2026-12-17", "2026-12-18", "2026-12-19"), prim="2026-12-01", ult="2027-01-15")
    c = organizar(_dados([ev]))
    assert "• Expo — até 15/jan, Americana (grátis)" in legenda(c)


def test_duas_ocorrencias_mesmo_dia_aparece_uma_vez():
    ev = _ev(1)
    ev["ocorrencias"] = [{"inicio": "2026-12-17 21:00:00", "fim": "2026-12-17 21:00:00"},
                         {"inicio": "2026-12-17 15:30:00", "fim": "2026-12-17 15:30:00"}]
    c = organizar(_dados([ev]))
    itens = c.slides[1].blocos[0].itens
    assert len(itens) == 1 and itens[0].hora == "15h30"


def test_ordem_no_dia():
    evs = [
        _ev(1, "Zeta", hora="10:00:00"),
        _ev(2, "Beta", hora="19:00:00"),
        _ev(3, "Alfa", hora="19:00:00"),
        _ev(4, "Patrocinado", hora="22:00:00", nivel="destaque"),
    ]
    c = organizar(_dados(evs))
    ids = [i.evento_id for i in c.slides[1].blocos[0].itens]
    assert ids == [4, 1, 3]
    assert c.slides[1].blocos[0].itens[0].destaque is True
    assert c.slides[2].blocos[0].itens[0].evento_id == 2


def test_paginacao():
    evs = [_ev(i, f"E{i}", dias=("2026-12-19",), hora=f"{10 + i}:00:00") for i in range(7)]
    c = organizar(_dados(evs))
    listas = [s for s in c.slides if s.tipo == "lista"]
    assert [sum(len(b.itens) for b in s.blocos) for s in listas] == [3, 3, 1]
    assert all(s.blocos[0].cabecalho == "SÁB 19" for s in listas)
    assert all(s.titulo_secao == "ESTE FIM DE SEMANA" for s in listas)


def test_lotacao():
    dias = [f"2026-12-{17 + (i % 7)}" for i in range(40)]
    evs = [_ev(i, f"E{i:02d}", dias=(dias[i],), hora="10:00:00") for i in range(40)]
    c = organizar(_dados(evs))
    assert len(c.slides) == 10
    assert c.restantes == 16
    assert c.slides[0].tipo == "capa" and c.slides[-1].tipo == "chamada"
    mantidos = {i.evento_id for s in c.slides for b in s.blocos for i in b.itens}
    assert len(mantidos) == 24
    # os cortados são os das últimas datas
    cortados = set(range(40)) - mantidos
    assert max(dias[i] for i in mantidos) <= min(dias[i] for i in cortados)


def test_lotacao_cartaz_tem_prioridade():
    dias = [f"2026-12-{17 + (i % 7)}" for i in range(30)]
    evs = [_ev(i, f"E{i:02d}", dias=(dias[i],)) for i in range(30)]
    evs.append(_ev(100, "Expo", dias=("2026-12-17", "2026-12-18", "2026-12-19"), prim="2026-12-01"))
    c = organizar(_dados(evs))
    assert len(c.slides) == 10
    assert _blocos_cartaz(c) == [100]
    assert c.slides[-2].blocos[0].tipo == "cartaz"
    assert c.restantes == 30 - 21


def test_semana_vazia():
    c = organizar(_dados([]))
    assert c.slides == [] and c.restantes == 0 and c.cidades == []
    assert c.periodo == "17 a 23 de dezembro"


def test_um_evento():
    c = organizar(_dados([_ev(1)]))
    assert [s.tipo for s in c.slides] == ["capa", "lista", "chamada"]


def test_periodo_virada_de_ano():
    c = organizar(_dados([], de="2026-12-31", ate="2027-01-06"))
    assert c.periodo == "31 de dezembro a 6 de janeiro"


def test_fotos_capa():
    evs = [_ev(i, f"E{i}", hora=f"{10 + i}:00:00", capa=f"http://img/{i}.jpg") for i in range(6)]
    evs[1]["capa_url"] = ""
    evs[5]["nivel"] = "destaque"
    evs[3]["capa_url"] = "http://img/0.jpg"  # repetida
    # E5 destaque vai para a 2ª página; deve vir primeiro nas fotos
    c = organizar(_dados(evs))
    assert c.fotos_capa == ["http://img/5.jpg", "http://img/0.jpg", "http://img/2.jpg", "http://img/4.jpg"]


def test_legenda_real():
    c = organizar(_real())
    t = legenda(c)
    assert t.startswith("Agenda da semana na região: 17 a 23 de dezembro 🗓️\n\nQUI 17\n")
    assert "QUI 17\n• Especial Jazz de Natal 019 Discos — 18h30, Nova Odessa (grátis)" in t
    assert "• Trem Iluminado de Natal na Estação Cultura — 22h, Americana (grátis)" in t
    assert "DOM 20\n• Devaneio Fest — 17h, Santa Bárbara d'Oeste\n" in t
    assert "EM CARTAZ\n• " in t and "— até sex, Americana (grátis)" in t
    assert "maisblog.com.br/agenda (link na bio)" in t
    assert "Vai ter evento? Divulgue de graça na agenda." in t
    assert t.endswith("#americana #santabarbaradoeste #novaodessa #agendacultural #oquefazer")
    assert "…e mais" not in t


def test_legenda_hashtags_so_das_cidades_presentes():
    c = organizar(_dados([_ev(1, cidade="Nova Odessa")]))
    assert legenda(c).endswith("#novaodessa #agendacultural #oquefazer")


def test_legenda_limite():
    evs = [_ev(i, f"Evento com um título razoavelmente longo número {i:02d}", dias=(f"2026-12-{17 + i % 7}",))
           for i in range(40)]
    t = legenda(organizar(_dados(evs)))
    assert len(t) <= 2200
    assert "…e mais" in t
    assert t.endswith("#agendacultural #oquefazer")


def test_legenda_encurta_quando_passa_de_2200():
    evs = [_ev(i, "T" * 120, dias=(f"2026-12-{17 + i % 7}",)) for i in range(24)]
    c = organizar(_dados(evs))
    assert c.restantes == 0
    t = legenda(c)
    assert len(t) <= 2200
    assert "…e mais" in t


def test_restantes_conta_eventos_distintos():
    # 24 eventos às 10h do dia 17 + "Multi" (9h do dia 17 e do dia 23): 26 entradas, 24 cabem.
    evs = [_ev(i, f"E{i:02d}", dias=("2026-12-17",), hora="10:00:00") for i in range(24)]
    evs.append(_ev(99, "Multi", dias=("2026-12-17", "2026-12-23"), prim="2026-12-17", hora="09:00:00"))
    c = organizar(_dados(evs))
    mantidos = {i.evento_id for s in c.slides for b in s.blocos for i in b.itens}
    assert 99 in mantidos  # a data do dia 23 foi cortada, mas o dia 17 ficou
    assert c.restantes == 1  # só E23 (2 entradas cortadas, mas Multi segue visível)
    assert len(mantidos) == 24


def test_nivel_nulo_ou_vazio_e_nenhum():
    a = _ev(1, "A", hora="20:00:00", nivel=None)
    b = _ev(2, "B", hora="10:00:00", nivel="")
    c = organizar(_dados([a, b]))
    itens = c.slides[1].blocos[0].itens
    assert [i.evento_id for i in itens] == [2, 1]
    assert not any(i.destaque for i in itens)


def test_cartaz_gap_de_3_dias_e_4_dias():
    tres = _ev(1, dias=("2026-12-17", "2026-12-20"), prim="2026-12-10")
    quatro = _ev(2, dias=("2026-12-17", "2026-12-21"), prim="2026-12-10")
    c = organizar(_dados([tres, quatro]))
    assert _blocos_cartaz(c) == [1]
    assert _ids_dia(c) == [2, 2]


def test_primeira_data_nula_nao_e_cartaz_com_2_dias():
    ev = _ev(1, dias=("2026-12-17", "2026-12-18"))
    ev["primeira_data"] = None
    c = organizar(_dados([ev]))
    assert _blocos_cartaz(c) == []
    assert _ids_dia(c) == [1, 1]


def test_legenda_corta_dias_antes_do_cartaz():
    evs = [_ev(i, "T" * 100 + str(i), dias=(f"2026-12-{17 + i % 7}",)) for i in range(21)]
    evs.append(_ev(100, "Expo permanente", dias=("2026-12-17", "2026-12-18", "2026-12-19"), prim="2026-12-01"))
    c = organizar(_dados(evs))
    t = legenda(c)
    assert len(t) <= 2200
    assert "…e mais" in t
    assert "EM CARTAZ\n• Expo permanente" in t


def _hora_de(inicio, fim):
    ev = _ev(1)
    ev["ocorrencias"] = [{"inicio": inicio, "fim": fim}]
    return organizar(_dados([ev])).slides[1].blocos[0].itens[0].hora


def test_hora_fim_no_dia_seguinte():
    assert _hora_de("2026-12-17 22:00:00", "2026-12-18 19:00:00") == "22h às 19h"
    assert _hora_de("2026-12-17 22:00:00", "2026-12-18 02:00:00") == "22h às 2h"
    assert _hora_de("2026-12-17 22:00:00", "2026-12-18 06:00:00") == "22h às 6h"
    assert _hora_de("2026-12-17 22:00:00", "2026-12-18 06:30:00") == "22h às 6h30"
    assert _hora_de("2026-12-17 22:00:00", "2026-12-18 00:00:00") == "22h"
    assert _hora_de("2026-12-17 22:00:00", "2026-12-19 01:00:00") == "22h"


def test_hora_fim_mesmo_dia_inalterado():
    assert _hora_de("2026-12-17 18:30:00", "2026-12-17 22:00:00") == "18h30 às 22h"
    assert _hora_de("2026-12-17 18:30:00", "2026-12-17 18:30:00") == "18h30"
    assert _hora_de("2026-12-17 18:30:00", "") == "18h30"


def test_hora_cartaz_fim_dia_seguinte():
    ev = _ev(1, dias=("2026-12-17", "2026-12-18", "2026-12-19"), prim="2026-12-01")
    ev["ocorrencias"] = [{"inicio": f"2026-12-{d} 22:00:00", "fim": f"2026-12-{d + 1} 19:00:00"} for d in (17, 18, 19)]
    c = organizar(_dados([ev]))
    assert c.slides[1].blocos[0].itens[0].hora == "22h às 19h"


def test_titulo_fim_de_semana_so_com_sex_sab_dom():
    c = organizar(_dados([_ev(1, dias=("2026-12-18",)), _ev(2, "B", dias=("2026-12-19",))]))
    assert c.slides[1].titulo_secao == "ESTE FIM DE SEMANA"


def test_titulo_semana_toda_so_com_subtitulo_semana_toda():
    evs = [
        _ev(1, "A", dias=("2026-12-17", "2026-12-18", "2026-12-19")),
        _ev(2, "B", dias=("2026-12-17", "2026-12-18", "2026-12-19", "2026-12-20")),
    ]
    c = organizar(_dados(evs))
    cart = [s for s in c.slides if s.blocos and s.blocos[0].tipo == "cartaz"][0]
    if cart.blocos[0].subtitulo == "a semana toda":
        assert cart.titulo_secao == "A SEMANA TODA"
    else:
        assert cart.titulo_secao == ""


def test_html_entities_desescapadas():
    c = organizar(_dados([_ev(1, "Rock &amp; Roll &#8211; Noite")]))
    assert c.slides[1].blocos[0].itens[0].titulo == "Rock & Roll – Noite"
