"""triagem.py: evento passado, assunto repetido, prioridade e faixa verde."""
import sys
from datetime import date
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

import triagem as t

HOJE = date(2026, 12, 14)


# ─── evento_passado ──────────

def test_data_passada_descarta():
    assert t.evento_passado("", {"data": "dia 5 de novembro"}, HOJE) is True
    assert t.evento_passado("", {"data": "05/12 e 06/12"}, HOJE) is True


def test_data_futura_ou_hoje_mantem():
    assert t.evento_passado("", {"data": "20 de dezembro"}, HOJE) is False
    assert t.evento_passado("", {"data": "14 de dezembro"}, HOJE) is False   # hoje não é passado


def test_mistura_passada_e_futura_mantem():
    assert t.evento_passado("", {"data": "5 de dezembro e 18 de dezembro"}, HOJE) is False


def test_virada_de_ano():
    # em dezembro, "10 de janeiro" é do ano seguinte -> futuro
    assert t.evento_passado("", {"data": "10 de janeiro"}, HOJE) is False
    # já em janeiro, 10 de janeiro é passado
    assert t.evento_passado("", {"data": "10 de janeiro"}, date(2027, 1, 20)) is True
    # ano explícito maior que o atual: futuro
    assert t.evento_passado("", {"data": "5 de março de 2027"}, HOJE) is False


def test_marcador_de_continuidade_mantem():
    assert t.evento_passado("", {"data": "5 de novembro", "periodo": "até 20 de novembro"}, HOJE) is False
    assert t.evento_passado("", {"data": "5 de novembro", "periodo": "inscrições abertas"}, HOJE) is False
    assert t.evento_passado("", {"data": "a partir de 3 de novembro"}, HOJE) is False
    assert t.evento_passado("", {"data": "3 de novembro", "periodo": "em cartaz"}, HOJE) is False
    assert t.evento_passado("", {"data": "3 de novembro", "periodo": "temporada de outono"}, HOJE) is False


def test_sem_data_mantem():
    assert t.evento_passado("Show de jazz sem data definida", {}, HOJE) is False
    assert t.evento_passado("", {"data": "sábado", "periodo": ""}, HOJE) is False
    assert t.evento_passado("", {}, HOJE) is False


def test_cai_no_texto_do_release_quando_fatos_vazios():
    assert t.evento_passado("O evento aconteceu em 3 de novembro, na praça.", {}, HOJE) is True
    assert t.evento_passado("Será em 3 de novembro e segue até o fim do mês.", {}, HOJE) is False


def test_data_impossivel_mantem():
    assert t.evento_passado("", {"data": "31/02"}, HOJE) is False


# ─── assunto_repetido ──────────

def _rec(i, titulo, status="draft"):
    return {"id": i, "title": titulo, "status": status, "date": "2026-12-01T10:00:00", "link": ""}


PARQUE = "Parque Ecológico de Americana: entrada gratuita para moradores"


def test_titulo_igual_e_repetido():
    r = t.assunto_repetido(PARQUE, {}, [_rec(1, "Outro assunto totalmente diferente"), _rec(2, PARQUE)])
    assert r and r["id"] == 2


def test_titulo_parecido_e_repetido():
    r = t.assunto_repetido("Caravana de Natal Coca-Cola FEMSA 2026 ilumina Americana", {},
                           [_rec(5, "Caravana de Natal Coca-Cola FEMSA 2026 chega a Americana", "publish")])
    assert r and r["id"] == 5 and r["status"] == "publish"


def test_titulo_diferente_nao_e_repetido():
    assert t.assunto_repetido("Festival de jazz reúne artistas no Teatro Municipal", {},
                              [_rec(1, PARQUE), _rec(2, "Caravana de Natal chega a Americana")]) is None


def test_mesmo_projeto_mesma_cidade_e_repetido():
    fatos = {"projeto": "Caminhos do Sol", "cidade": "Americana"}
    r = t.assunto_repetido("Inscrições abertas para oficinas culturais gratuitas", fatos,
                           [_rec(9, "Caminhos do Sol: programação de janeiro em Americana")])
    assert r and r["id"] == 9


def test_mesmo_projeto_outra_cidade_nao_e_repetido():
    fatos = {"projeto": "Caminhos do Sol", "cidade": "Americana"}
    assert t.assunto_repetido("Inscrições abertas para oficinas culturais gratuitas", fatos,
                              [_rec(9, "Caminhos do Sol: programação de janeiro em Sumaré")]) is None


def test_projeto_vazio_ou_generico_nao_dispara():
    rec = [_rec(1, "Festival de rock em Americana")]
    assert t.assunto_repetido("Oficina de teatro", {"projeto": "", "cidade": "Americana"}, rec) is None
    assert t.assunto_repetido("Oficina de teatro", {"projeto": "rock", "cidade": "Americana"}, rec) is None


def test_normalizacao_ignora_cidade_e_stopwords():
    assert t.normalizar_titulo("Show em Santa Bárbara d'Oeste") == "show"
    assert t.normalizar_titulo("Show na Nova Odessa") == "show"
    assert t.cidades_no_texto("Festa em Santa Bárbara d'Oeste e Sumaré") == {"santa barbara d oeste", "sumare"}


# ─── prioridade ──────────

def test_prioridade():
    assert t.prioridade({"relevancia_editorial": 9, "potencial_google": 8, "potencial_instagram": 7, "urgencia": 6}) == "alta"
    assert t.prioridade({"relevancia_editorial": 6, "potencial_google": 5, "potencial_instagram": 4, "urgencia": 4}) == "media"
    assert t.prioridade({"relevancia_editorial": 3, "potencial_google": 3, "potencial_instagram": 2, "urgencia": 1}) == "baixa"
    assert t.prioridade({}) == "baixa"
    assert t.prioridade({"relevancia_editorial": "x", "potencial_google": None}) == "baixa"
    assert t.prioridade({"relevancia_editorial": "10", "potencial_google": "10", "potencial_instagram": 10, "urgencia": 10}) == "alta"
    # limites: 7,0 exatos = alta; 4,5 exatos = media
    assert t.prioridade({k: 7 for k in ("relevancia_editorial", "potencial_google", "potencial_instagram", "urgencia")}) == "alta"
    assert t.prioridade({k: 4.5 for k in ("relevancia_editorial", "potencial_google", "potencial_instagram", "urgencia")}) == "media"


# ─── faixa_verde ──────────

HIST = [
    {"evento": "rascunho_criado", "post_id": 10, "remetente": "imprensa@americana.sp.gov.br"},
    {"evento": "decisao_humana", "acao": "publish", "post_id": 10},
    {"evento": "rascunho_criado", "post_id": 11, "remetente": "novato@x.com"},
    {"evento": "decisao_humana", "acao": "discard", "post_id": 11},
]
OK = {"status": "aprovado", "alertas": [], "bloqueantes": []}


def _fv(**kw):
    args = dict(checagem=OK, tem_capa=True, cidade="Americana", evento_passou=False, modo_agenda=False,
                remetente="Prefeitura <Imprensa@Americana.sp.gov.br>", historico=HIST)
    args.update(kw)
    return t.faixa_verde(**args)


def test_faixa_verde_tudo_certo():
    assert _fv() == (True, [])


def test_faixa_verde_cada_motivo():
    cases = [
        (dict(checagem={"status": "incompleto", "alertas": []}), "checagem incompleto"),
        (dict(checagem={"status": "bloqueado", "alertas": []}), "checagem bloqueado"),
        (dict(checagem={"status": "aprovado", "alertas": [{"motivo": "x"}]}), "alerta"),
        (dict(tem_capa=False), "sem capa"),
        (dict(cidade="Campinas"), "cidade fora"),
        (dict(cidade=""), "cidade fora"),
        (dict(evento_passou=True), "evento já passou"),
        (dict(modo_agenda=True), "agenda"),
        (dict(remetente="novato@x.com"), "sem histórico"),     # só descartou
        (dict(remetente="ninguem@y.com"), "sem histórico"),
    ]
    for kw, trecho in cases:
        ok, motivos = _fv(**kw)
        assert ok is False and any(trecho in m for m in motivos), (kw, motivos)


def test_faixa_verde_cidades_da_regiao():
    for c in ("Santa Bárbara d'Oeste", "Nova Odessa", "Sumaré", "americana"):
        assert _fv(cidade=c)[0] is True, c


def test_faixa_verde_acumula_motivos():
    ok, motivos = _fv(tem_capa=False, cidade="Hortolândia", modo_agenda=True)
    assert ok is False and len(motivos) == 3


def test_remetente_normalizado():
    assert t.normalizar_remetente("Fulano <A@B.com>") == "a@b.com"
    assert t.normalizar_remetente("a@b.com") == "a@b.com"


def test_referencia_resolve_o_ano_pela_data_do_texto():
    # rascunho de agosto sobre "5 de março": é março do ano seguinte, ainda futuro em dezembro
    assert t.evento_passado("", {"data": "5 de março"}, HOJE) is True                          # regra da virada: 9 meses atrás
    assert t.evento_passado("", {"data": "5 de março"}, HOJE, referencia=date(2026, 8, 20)) is False
    # rascunho de agosto sobre "25 de agosto": passou
    assert t.evento_passado("", {"data": "25 de agosto"}, HOJE, referencia=date(2026, 8, 20)) is True
    # evento poucos dias antes da criação do rascunho continua no mesmo ano (passado)
    assert t.evento_passado("", {"data": "18 de agosto"}, HOJE, referencia=date(2026, 8, 20)) is True


def test_mesmo_texto_em_cidades_diferentes_nao_e_repetido():
    rec = [_rec(1, "Caravana de Natal da Coca-Cola chega a Santa Bárbara d'Oeste")]
    assert t.assunto_repetido("Caravana de Natal da Coca-Cola chega a Americana", {}, rec) is None
    assert t.assunto_repetido("Caravana de Natal da Coca-Cola chega a S. Bárbara", {}, rec)["id"] == 1
    # cidade só no fato (título sem cidade) também vale
    assert t.assunto_repetido("Caravana de Natal da Coca-Cola chega", {"cidade": "Americana"}, rec) is None
    # sem cidade em um dos lados: compara só o texto
    assert t.assunto_repetido("Caravana de Natal da Coca-Cola chega", {}, rec)["id"] == 1


def test_meses_diferentes_nao_e_repetido():
    rec = [_rec(1, "Feira do Produtor em Santa Bárbara d'Oeste: agenda de outubro")]
    assert t.assunto_repetido("Feira do Produtor em Santa Bárbara d'Oeste: agenda de novembro", {}, rec) is None
    assert t.assunto_repetido("Feira do Produtor em Santa Bárbara d'Oeste: agenda de outubro", {}, rec)["id"] == 1
    # só um dos lados cita mês: compara o texto
    assert t.assunto_repetido("Feira do Produtor em Santa Bárbara d'Oeste: agenda", {}, rec)["id"] == 1
