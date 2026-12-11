"""Testa a extração e as regras de eventos da agenda (sem rede, sem IA real)."""
import sys
import types
from datetime import date
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))
for _m in ("requests", "dotenv"):
    if _m not in sys.modules:
        try:
            __import__(_m)
        except ImportError:
            _mod = types.ModuleType(_m)
            _mod.load_dotenv = lambda *a, **k: None
            sys.modules[_m] = _mod

import agenda_eventos as ae

HOJE = date(2026, 12, 11)


def ev(**kw):
    base = {
        "titulo": "Show de jazz", "descricao": "Apresentação gratuita.",
        "cidade": "Americana", "local_nome": "Teatro", "local_rua": "Rua A",
        "local_numero": "10", "local_bairro": "Centro", "preco": "gratuito",
        "categoria": "show", "tema_ok": True, "politico": False, "motivo": "",
        "tipo": "unico", "data": "2026-12-17", "hora_inicio": "22:00", "hora_fim": "19:00",
    }
    base.update(kw)
    return base


def um(**kw):
    ok, rec = ae.filtrar([ev(**kw)], HOJE)
    return ok, rec


def test_gratuito_futuro_aceito():
    ok, rec = um()
    assert rec == [] and len(ok) == 1
    assert ok[0]["regra"] == {"tipo": "unico", "data": "2026-12-17", "hora_inicio": "22:00", "hora_fim": "19:00"}
    assert ok[0]["alertas"] == [] and ok[0]["cidade"] == "americana"


def test_pago_recusado():
    ok, rec = um(preco="pago")
    assert ok == [] and rec[0]["motivo_recusa"]


def test_preco_nao_informado_aceito_com_alerta():
    ok, _ = um(preco="nao_informado")
    assert "preço não informado" in ok[0]["alertas"]


def test_sem_fim_alerta():
    ok, _ = um(hora_fim="")
    assert "término não informado" in ok[0]["alertas"]
    assert ok[0]["regra"]["hora_fim"] == ""


def test_sumare_recusado():
    ok, rec = um(cidade="Sumaré")
    assert ok == [] and len(rec) == 1


def test_cidade_com_acento_vira_slug():
    ok, _ = um(cidade="Santa Bárbara d’Oeste")
    assert ok[0]["cidade"] == "santa-barbara-doeste"
    ok, _ = um(cidade="Nova Odessa")
    assert ok[0]["cidade"] == "nova-odessa"


def test_politico_recusado():
    ok, rec = um(politico=True)
    assert ok == [] and len(rec) == 1


def test_palavra_de_bloqueio_barra_mesmo_com_ia_ok():
    ok, rec = um(titulo="Prefeito entrega praça", politico=False, tema_ok=True)
    assert ok == [] and len(rec) == 1


def test_tema_fora_recusado():
    ok, rec = um(tema_ok=False)
    assert ok == [] and len(rec) == 1


def test_sem_hora_inicio_recusado():
    ok, rec = um(hora_inicio="")
    assert ok == [] and len(rec) == 1


def test_sem_local_recusado():
    ok, rec = um(local_nome="", local_rua="")
    assert ok == [] and len(rec) == 1


def test_passado_recusado():
    ok, rec = um(data="2026-12-10")
    assert ok == [] and len(rec) == 1


def test_serie_com_inicio_passado_comeca_hoje():
    ok, _ = um(tipo="semanal", dias=[1, 3], de="2026-12-01", ate="2026-12-18")
    assert ok[0]["regra"]["de"] == "2026-12-11"
    assert ok[0]["regra"]["dias"] == [1, 3] and ok[0]["regra"]["ate"] == "2026-12-18"


def test_mensal_regra_formato_plugin():
    ok, _ = um(tipo="mensal", ordem=1, dia_semana=6, de="2026-12-12", ate="2027-03-01")
    r = ok[0]["regra"]
    assert r["tipo"] == "mensal" and r["ordem"] == 1 and r["dia_semana"] == 6 and r["hora_fim"] == "19:00"


def test_serie_acima_de_12_meses_recusada():
    ok, rec = um(tipo="semanal", dias=[1], de="2026-12-11", ate="2028-01-01")
    assert ok == [] and len(rec) == 1


def test_avulsas_descarta_datas_passadas():
    datas = [{"data": d, "hora_inicio": "10:00", "hora_fim": ""} for d in ("2026-12-10", "2026-12-12", "2026-12-13")]
    ok, _ = um(tipo="avulsas", datas=datas)
    assert [d["data"] for d in ok[0]["regra"]["datas"]] == ["2026-12-12", "2026-12-13"]
    assert ok[0]["regra"]["tipo"] == "avulsas"
    assert all("hora_fim" in d for d in ok[0]["regra"]["datas"])
    ok, rec = um(tipo="avulsas", datas=datas[:1])
    assert ok == [] and len(rec) == 1


def test_categoria_fora_da_lista_vira_cultura():
    ok, _ = um(categoria="inventada")
    assert ok[0]["categoria"] == "cultura"


def test_chave_estavel():
    a = ae.chave("e1", ev())
    assert a == ae.chave("e1", ev())
    assert a == ae.chave("e1", ev(titulo="SHOW DE JAZZ"))
    assert a == ae.chave("e1", ev(titulo="Shöw dé jazz"))
    assert a != ae.chave("e2", ev())
    assert len(a) == 16


def test_palavras_bloqueio_minimas():
    for p in ("prefeito", "vereadora", "câmara municipal", "pré-candidat", "partido político"):
        assert p in ae.PALAVRAS_BLOQUEIO


def test_extrair_eventos_usa_resposta_da_ia(monkeypatch):
    chamadas = []

    def falso(system, user, **k):
        chamadas.append(user)
        return {"eventos": [ev()]}

    monkeypatch.setattr(ae, "llm_call_json", falso)
    r = ae.extrair_eventos("texto do release", {"hoje": "2026-12-11"})
    assert len(r) == 1 and r[0]["titulo"] == "Show de jazz" and len(chamadas) == 1


def test_extrair_eventos_ia_falha_devolve_vazio(monkeypatch):
    def falso(*a, **k):
        raise RuntimeError("falhou")

    monkeypatch.setattr(ae, "llm_call_json", falso)
    assert ae.extrair_eventos("x", {}) == []


def test_dados_malformados_nao_derrubam_lote():
    for kw in (dict(tipo="semanal", dias=5, de="2026-12-11", ate="2026-12-18"),
               dict(tipo="avulsas", datas=7), dict(tipo="avulsas", datas={})):
        ok, rec = um(**kw)
        assert ok == [] and len(rec) == 1
    assert len(ae.chave("e", ev(tipo="avulsas", datas=7))) == 16
    ok, rec = ae.filtrar([ev(tipo="mensal", ordem=True, dia_semana=3, de="2026-12-11", ate="2027-01-11"), "lixo"], HOJE)
    assert ok == [] and len(rec) == 2 and rec[1]["motivo_recusa"] == "dados inválidos da IA"


def test_bool_nao_vale_como_dia():
    ok, _ = um(tipo="semanal", dias=[True], de="2026-12-11", ate="2026-12-18")
    assert ok == []


def test_preco_variacoes():
    for p in ("PAGO", "paga", "R$ 20", "ingresso solidário", "20 reais"):
        assert um(preco=p)[0] == [], p
    for p in ("Gratuito", "GRÁTIS", "entrada franca", "Livre"):
        ok, _ = um(preco=p)
        assert ok and ok[0]["alertas"] == [], p
    for p in (None, "", "não informado", "nao_informado"):
        ok, _ = um(preco=p)
        assert ok and "preço não informado" in ok[0]["alertas"], p
    assert um(preco="talvez")[0] == []


def test_partido_alto_nao_bloqueia():
    ok, _ = um(titulo="Roda de samba Partido Alto")
    assert ok
    assert um(titulo="Encontro do partido político X")[0] == []


def test_booleanos_estritos():
    assert um(tema_ok="false")[0] == []
    assert um(tema_ok="true")[0] == []
    assert um(politico="false")[0] == []
    assert um(politico=None)[0] == []


def test_cidade_com_sufixo_de_estado():
    for c in ("Americana - SP", "Americana/SP", "Americana, SP"):
        ok, _ = um(cidade=c)
        assert ok and ok[0]["cidade"] == "americana", c


def test_avulsas_sem_fim_so_alerta_quando_falta():
    d = [{"data": "2026-12-12", "hora_inicio": "10:00", "hora_fim": "12:00"}]
    ok, _ = um(tipo="avulsas", datas=d, hora_fim="")
    assert ok[0]["alertas"] == []


def test_preco_gratuito_com_condicoes_aceito():
    for p in ("gratuito (retirar 2 ingressos)", "entrada franca, 1kg de alimento", "Gratuito, sujeito a lotação"):
        ok, _ = um(preco=p)
        assert ok and ok[0]["alertas"] == [], p


def test_preco_misto_ou_ambiguo_recusado():
    ok, rec = um(preco="Gratuito para crianças, R$ 20 adultos")
    assert ok == [] and rec[0]["motivo_recusa"] == "evento pago"
    ok, rec = um(preco="Ingressos a 30")
    assert ok == [] and rec[0]["motivo_recusa"] == "preço ambíguo"
    ok, rec = um(preco="talvez")
    assert rec[0]["motivo_recusa"] == "preço não reconhecido"


def test_preco_com_rotulo_valor():
    ok, _ = um(preco="Valor: gratuito")
    assert ok and ok[0]["alertas"] == []
    ok, rec = um(preco="Valor: R$ 10")
    assert ok == [] and rec[0]["motivo_recusa"] == "evento pago"
    ok, rec = um(preco="Valor a definir")
    assert ok == [] and rec[0]["motivo_recusa"] == "preço não reconhecido"
