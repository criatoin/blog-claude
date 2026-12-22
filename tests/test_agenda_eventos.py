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
        "tipo": "unico", "data": "2026-12-17", "hora_inicio": "20:00", "hora_fim": "22:00",
    }
    base.update(kw)
    return base


def um(**kw):
    ok, rec = ae.filtrar([ev(**kw)], HOJE)
    return ok, rec


def test_gratuito_futuro_aceito():
    ok, rec = um()
    assert rec == [] and len(ok) == 1
    assert ok[0]["regra"] == {"tipo": "unico", "data": "2026-12-17", "hora_inicio": "20:00", "hora_fim": "22:00"}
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
    assert r["tipo"] == "mensal" and r["ordem"] == 1 and r["dia_semana"] == 6 and r["hora_fim"] == "22:00"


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


def test_extrair_eventos_ia_falha_devolve_none(monkeypatch):
    def falso(*a, **k):
        raise RuntimeError("falhou")

    monkeypatch.setattr(ae, "llm_call_json", falso)
    assert ae.extrair_eventos("x", {}) is None
    monkeypatch.setattr(ae, "llm_call_json", lambda *a, **k: "lixo")
    assert ae.extrair_eventos("x", {}) is None
    monkeypatch.setattr(ae, "llm_call_json", lambda *a, **k: {"eventos": []})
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


# ---------------------------------------------------------------- Task 6: processar_release
import ast
import json as _json


class Fakes:
    """Troca site, Telegram e IA por falsos que registram as chamadas."""

    def __init__(self, monkeypatch, tmp_path, eventos, importar=None, upload=None):
        self.importados, self.cards, self.textos, self.uploads, self.extracoes = [], [], [], [], []
        self.importar = importar or (lambda p: {
            "ok": True, "id": 7, "novo": True, "status": "draft", "local_id": 3,
            "local_novo": False, "edit_url": "http://x/edit", "preview_url": "http://x/prev"})

        def _imp(p):
            self.importados.append(p)
            return self.importar(p)

        def _up(path, title=""):
            self.uploads.append(path)
            if upload:
                return upload(path)
            return {"media_id": 99, "url": "u"}

        def _ext(texto, fatos):
            self.extracoes.append(texto)
            return eventos

        monkeypatch.setattr(ae, "extrair_eventos", _ext)
        monkeypatch.setattr(ae.wp_publish, "agenda_importar", _imp)
        monkeypatch.setattr(ae.wp_publish, "upload_image", _up)
        monkeypatch.setattr(ae.telegram_cards, "cmd_send_agenda",
                            lambda d, foto="": self.cards.append((d, foto)) or {"ok": True})
        monkeypatch.setattr(ae.telegram_cards, "cmd_send_text",
                            lambda m: self.textos.append(m) or {"ok": True})
        monkeypatch.setattr(ae, "PROCESSADOS_FILE", tmp_path / "agenda_processados.json")
        monkeypatch.setattr(ae, "TENTATIVAS_FILE", tmp_path / "agenda_tentativas.json")


EMAIL = {"id": "e1", "sender": "Prefeitura <a@b.com>", "subject": "Programação de dezembro"}


def rodar(f, capa=lambda: "capa.jpg", dry_run=False, email=EMAIL):
    return ae.processar_release(email, "texto", {}, HOJE, capa=capa, dry_run=dry_run)


def test_processar_cria_e_manda_card(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, [ev()])
    r = rodar(f)
    assert (r["aceitos"], r["cards"], r["erros"]) == (1, 1, [])
    p = f.importados[0]
    assert p["cidade"] == "americana" and p["capa_id"] == 99 and p["chave"]
    assert p["fonte"] == "Prefeitura <a@b.com> | Programação de dezembro"
    assert p["local"] == {"nome": "Teatro", "rua": "Rua A", "numero": "10", "bairro": "Centro"}
    dados, foto = f.cards[0]
    assert foto == "capa.jpg" and dados["evento_id"] == 7
    assert dados["quando"] == "qui 17/12, 20h às 22h"
    assert dados["onde"] == "Teatro, Rua A 10"
    assert dados["cidade_nome"] == "Americana" and dados["categoria_nome"] == "Show"
    assert dados["assunto_release"] == "Programação de dezembro"


def test_card_so_quando_novo(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, [ev()],
              importar=lambda p: {"ok": True, "id": 7, "novo": False, "status": "draft"})
    monkeypatch.setattr(ae.telegram_pendencias, "_load_pending_agenda",
                        lambda: {"55": {"evento_id": 7, "titulo": "x"}})
    r = rodar(f)
    assert r["aceitos"] == 1 and r["cards"] == 0 and f.cards == []


def test_local_novo_vira_alerta(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, [ev()], importar=lambda p: {
        "ok": True, "id": 7, "novo": True, "local_novo": True, "edit_url": "", "preview_url": ""})
    rodar(f)
    assert "local novo cadastrado" in f.cards[0][0]["alertas"]


def test_capa_chamada_uma_vez_para_varios_eventos(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, [ev(titulo="A"), ev(titulo="B")])
    chamadas = []
    r = rodar(f, capa=lambda: chamadas.append(1) or "capa.jpg")
    assert len(chamadas) == 1 and r["cards"] == 2 and len(f.uploads) == 1


def test_capa_nao_chamada_sem_aceitos(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, [ev(preco="pago")])
    chamadas = []
    r = rodar(f, capa=lambda: chamadas.append(1) or "c.jpg")
    assert chamadas == [] and r["aceitos"] == 0
    assert r["recusados"][0]["motivo_recusa"] == "evento pago"


def test_sem_foto_avisa_e_nao_importa(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, [ev(titulo="Show <b>")])
    r = rodar(f, capa=lambda: "")
    assert f.importados == [] and r["cards"] == 0 and r["erros"] == []
    assert len(f.textos) == 1
    assert "sem foto" in f.textos[0] and "Show &lt;b&gt;" in f.textos[0]
    assert "Programação de dezembro" in f.textos[0] and "—" not in f.textos[0]
    # aviso enviado: o email conta como processado
    assert "e1" in _json.loads((tmp_path / "agenda_processados.json").read_text())


def test_erro_no_site_nao_levanta(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, [ev()],
              importar=lambda p: {"ok": False, "status": 500, "message": "boom"})
    r = rodar(f)
    assert r["cards"] == 0 and len(r["erros"]) == 1 and "boom" in r["erros"][0]


def test_upload_que_sai_do_processo_vira_erro(monkeypatch, tmp_path):
    def up(path):
        raise SystemExit(1)
    f = Fakes(monkeypatch, tmp_path, [ev()], upload=up)
    r = rodar(f)
    assert len(r["erros"]) == 1 and f.importados == []


def test_dry_run_nao_chama_site(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, [ev()])
    r = rodar(f, dry_run=True)
    assert r["aceitos"] == 1 and r["cards"] == 0
    assert f.importados == [] and f.cards == [] and f.textos == [] and f.uploads == []
    assert not (tmp_path / "agenda_processados.json").exists()


def test_email_ja_processado_nao_chama_ia(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, [ev()])
    (tmp_path / "agenda_processados.json").write_text('["e1"]')
    r = rodar(f)
    assert r == {"aceitos": 0, "cards": 0, "recusados": [], "erros": [], "pulado": True}
    assert f.extracoes == []
    rodar(f, dry_run=True)  # dry_run ignora o arquivo
    assert len(f.extracoes) == 1


def test_erro_nao_marca_email(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, [ev()],
              importar=lambda p: {"ok": False, "status": 500, "message": "x"})
    rodar(f)
    assert not (tmp_path / "agenda_processados.json").exists()
    f2 = Fakes(monkeypatch, tmp_path, [ev()])
    rodar(f2)
    assert "e1" in _json.loads((tmp_path / "agenda_processados.json").read_text())


def test_processados_limitado_a_500(monkeypatch, tmp_path):
    Fakes(monkeypatch, tmp_path, [])
    ae._marcar_processado("antigo")
    for i in range(505):
        ae._marcar_processado(f"id{i}")
    ids = _json.loads((tmp_path / "agenda_processados.json").read_text())
    assert len(ids) == 500 and ids[-1] == "id504" and "antigo" not in ids


def _regra_quando(**r):
    return ae._quando(r)


def test_quando_formatos():
    q = ae._quando
    assert q({"tipo": "unico", "data": "2026-12-17", "hora_inicio": "22:00", "hora_fim": ""}) == "qui 17/12, 22h"
    assert q({"tipo": "unico", "data": "2026-12-17", "hora_inicio": "18:00", "hora_fim": "22:30"}) == "qui 17/12, 18h às 22h30"
    assert q({"tipo": "semanal", "dias": [1, 2, 3, 4, 5], "de": "2026-12-11", "ate": "2026-12-18",
              "hora_inicio": "09:00", "hora_fim": "17:00"}) == "seg a sex, 9h às 17h, até 18/12"
    assert q({"tipo": "semanal", "dias": [2, 4, 6], "de": "2026-12-11", "ate": "2026-12-18",
              "hora_inicio": "09:00", "hora_fim": ""}) == "ter, qui e sáb, 9h, até 18/12"
    assert q({"tipo": "mensal", "ordem": 1, "dia_semana": 5, "de": "2026-12-11", "ate": "2027-06-30",
              "hora_inicio": "19:00", "hora_fim": ""}) == "toda 1ª sexta, 19h, até 30/06"
    datas = [{"data": f"2026-12-{d}", "hora_inicio": "20:00", "hora_fim": ""} for d in (14, 15, 16, 17, 18)]
    assert q({"tipo": "avulsas", "datas": datas}) == "seg 14/12, 20h; ter 15/12, 20h; qua 16/12, 20h e mais 2 datas"


# --- run_releases: a agenda nunca derruba o pipeline
def test_run_releases_segue_se_agenda_explode(monkeypatch):
    src = Path(__file__).parent.parent / "execution" / "run_releases.py"
    tree = ast.parse(src.read_text(encoding="utf-8"))
    # processar_email e as etapas que ele chama
    fns = [n for n in tree.body if isinstance(n, ast.FunctionDef)]
    chamadas = []
    ed = types.ModuleType("editorial")
    ed.extrair_fatos = lambda t: {"k": 1}
    ed.avaliar_relevancia = lambda t, f: chamadas.append("relevancia") or {"relevante": False, "motivo_aprovacao_ou_descarte": "x"}
    for n in ("extract_editorial_hierarchy", "gerar_arte_com_validacao", "gerar_legenda",
              "validate_instagram_output_against_hierarchy"):
        setattr(ed, n, None)
    stubs = {"editorial": ed}
    for name, attrs in {"editorial_checagem": ("checar_e_corrigir", "resumo_telegram"),
                        "text_guard": ("limpar_texto",), "agenda_release": ("eh_agenda", "montar_post_agenda"),
                        "seo_fields": ("montar_seo",), "fact_check": ()}.items():
        m = types.ModuleType(name)
        for a in attrs:
            setattr(m, a, None)
        stubs[name] = m
    for k, v in stubs.items():
        monkeypatch.setitem(sys.modules, k, v)

    def explode(*a, **k):
        raise RuntimeError("agenda quebrou")
    monkeypatch.setattr(ae, "processar_release", explode)
    import triagem
    stubs_ns = {"sys": sys, "json": _json, "argparse": __import__("argparse"), "_load_processed": lambda: set(), "_pipeline_imagem": lambda *a, **k: {"cover_path": ""},
          # funções auxiliares do run_releases usadas por processar_email (triagem de 2026-12-14)
          "triagem": triagem, "_hoje_sp": lambda: __import__("datetime").date(2026, 12, 14),
          "_descartar": lambda email, etapa, motivo, dry_run, marcar=True, **ex: {
              "email_id": email.get("id"), "relevante": False, "motivo": motivo, "etapa": etapa}}
    ns = dict(stubs_ns)
    exec(compile(ast.Module(fns, []), str(src), "exec"), ns)
    ns.update(stubs_ns)  # os substitutos valem sobre as funções reais
    r = ns["processar_email"]({"id": "z", "subject": "s", "body_text": "t"}, dry_run=True)
    assert chamadas == ["relevancia"] and r["relevante"] is False


def test_rascunho_sem_card_reenvia_card(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, [ev()],
              importar=lambda p: {"ok": True, "id": 7, "novo": False, "status": "draft"})
    monkeypatch.setattr(ae.telegram_pendencias, "_load_pending_agenda", lambda: {})
    r = rodar(f)
    assert r["cards"] == 1 and f.cards[0][0]["evento_id"] == 7
    # publicado (nao rascunho) nunca ganha card
    f2 = Fakes(monkeypatch, tmp_path, [ev()],
               importar=lambda p: {"ok": True, "id": 7, "novo": False, "status": "publish"})
    assert rodar(f2)["cards"] == 0


def test_falha_da_ia_nao_marca_email(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, None)
    r = rodar(f)
    assert r["erros"] == ["extração de eventos falhou"] and r["aceitos"] == 0
    assert not (tmp_path / "agenda_processados.json").exists()
    f2 = Fakes(monkeypatch, tmp_path, [])  # sem eventos de verdade: marca
    assert rodar(f2)["erros"] == []
    assert (tmp_path / "agenda_processados.json").exists()


def test_systemexit_no_card_vira_erro(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, [ev()])

    def sai(d, foto=""):
        raise SystemExit(1)
    monkeypatch.setattr(ae.telegram_cards, "cmd_send_agenda", sai)
    r = rodar(f)
    assert len(r["erros"]) == 1 and r["cards"] == 0
    assert not (tmp_path / "agenda_processados.json").exists()


def test_fim_antes_do_inicio():
    ok, _ = um(hora_inicio="22:00", hora_fim="02:00")
    assert ok[0]["regra"]["hora_fim"] == "02:00" and "término não informado" not in ok[0]["alertas"]
    ok, _ = um(hora_inicio="22:00", hora_fim="19:00")
    assert ok[0]["regra"]["hora_fim"] == ""
    assert ok[0]["alertas"].count("término não informado") == 1
    ok, _ = um(tipo="avulsas", hora_inicio="20:00", hora_fim="",
               datas=[{"data": "2026-12-17", "hora_inicio": "22:00", "hora_fim": "19:00"},
                      {"data": "2026-12-18", "hora_inicio": "22:00", "hora_fim": "01:00"}])
    d = ok[0]["regra"]["datas"]
    assert d[0]["hora_fim"] == "" and d[1]["hora_fim"] == "01:00"


def test_fim_igual_ao_inicio_vira_vazio():
    ok, _ = um(hora_inicio="20:00", hora_fim="20:00")
    assert ok[0]["regra"]["hora_fim"] == "" and "término não informado" in ok[0]["alertas"]
    ok, _ = um(tipo="semanal", dias=[4], de="2026-12-11", ate="2026-12-31",
               hora_inicio="20:00", hora_fim="20:00")
    assert ok[0]["regra"]["hora_fim"] == "" and "término não informado" in ok[0]["alertas"]
    ok, _ = um(tipo="avulsas", hora_inicio="20:00", hora_fim="",
               datas=[{"data": "2026-12-17", "hora_inicio": "21:00", "hora_fim": "21:00"}])
    assert ok[0]["regra"]["datas"][0]["hora_fim"] == "" and "término não informado" in ok[0]["alertas"]


def test_serie_sem_nenhuma_data_recusada():
    # 12/12/2026 e sábado e 13/12 e domingo: nenhuma segunda no intervalo
    _, rec = um(tipo="semanal", dias=[1], de="2026-12-12", ate="2026-12-13")
    assert rec[0]["motivo_recusa"] == "série sem nenhuma data"
    ok, _ = um(tipo="semanal", dias=[1, 6], de="2026-12-12", ate="2026-12-13")
    assert len(ok) == 1
    # mensal: 1a segunda nao cai em 14 a 20/12
    _, rec = um(tipo="mensal", ordem=1, dia_semana=1, de="2026-12-14", ate="2026-12-20")
    assert rec[0]["motivo_recusa"] == "série sem nenhuma data"
    ok, _ = um(tipo="mensal", ordem=-1, dia_semana=4, de="2026-12-14", ate="2026-12-31")
    assert len(ok) == 1  # ultima quinta = 31/12


def test_local_so_com_rua_usa_endereco_como_nome(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, [ev(local_nome="", local_rua="Rua A", local_numero="10")])
    rodar(f)
    assert f.importados[0]["local"]["nome"] == "Rua A, 10"
    f = Fakes(monkeypatch, tmp_path, [ev(local_nome="", local_rua="Rua B", local_numero="")])
    rodar(f, email={**EMAIL, "id": "e2"})
    assert f.importados[0]["local"]["nome"] == "Rua B"


def test_4xx_do_site_recusa_marca_e_avisa(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, [ev(titulo="Show <b>")],
              importar=lambda p: {"ok": False, "status": 422, "message": "agenda_sem_local"})
    r = rodar(f)
    assert r["erros"] == [] and r["cards"] == 0
    assert r["recusados"] == [{"titulo": "Show <b>", "motivo_recusa": "site recusou: agenda_sem_local"}]
    assert len(f.textos) == 1 and "não entrou na agenda" in f.textos[0]
    assert "Show &lt;b&gt;" in f.textos[0] and "agenda_sem_local" in f.textos[0] and "—" not in f.textos[0]
    assert "e1" in _json.loads((tmp_path / "agenda_processados.json").read_text())


def test_5xx_e_status_zero_nao_marcam(monkeypatch, tmp_path):
    for st in (500, 0, 429, 408, 401, 403):
        f = Fakes(monkeypatch, tmp_path, [ev()],
                  importar=lambda p, st=st: {"ok": False, "status": st, "message": "x"})
        r = rodar(f, email={**EMAIL, "id": f"e{st}"})
        assert len(r["erros"]) == 1 and f.textos == []
        assert not (tmp_path / "agenda_processados.json").exists()


def test_desiste_na_terceira_tentativa(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, [ev()],
              importar=lambda p: {"ok": False, "status": 500, "message": "boom"})
    for _ in range(2):
        r = rodar(f)
        assert not r.get("desistiu") and not (tmp_path / "agenda_processados.json").exists()
    assert _json.loads((tmp_path / "agenda_tentativas.json").read_text()) == {"e1": 2}
    r = rodar(f)
    assert r["desistiu"] is True
    assert "e1" in _json.loads((tmp_path / "agenda_processados.json").read_text())
    assert _json.loads((tmp_path / "agenda_tentativas.json").read_text()) == {}
    assert len(f.textos) == 1 and "desisti do release Programação de dezembro" in f.textos[0]
    assert "3 tentativas" in f.textos[0] and "boom" in f.textos[0] and "—" not in f.textos[0]
    # quarta rodada: ja processado, nao chama IA
    n = len(f.extracoes)
    assert rodar(f).get("pulado") and len(f.extracoes) == n


def test_falha_da_ia_tambem_conta_tentativas(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, None)
    for _ in range(3):
        rodar(f)
    assert "e1" in _json.loads((tmp_path / "agenda_processados.json").read_text())
    assert "extração de eventos falhou" in f.textos[0]


def test_sucesso_zera_tentativas(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, [ev()],
              importar=lambda p: {"ok": False, "status": 500, "message": "x"})
    rodar(f)
    f2 = Fakes(monkeypatch, tmp_path, [ev()])
    rodar(f2)
    assert _json.loads((tmp_path / "agenda_tentativas.json").read_text()) == {}


def test_caminhos_ancorados_na_raiz_do_projeto():
    raiz = Path(__file__).resolve().parent.parent
    assert ae.PROCESSADOS_FILE == raiz / ".tmp" / "agenda_processados.json"
    assert ae.TENTATIVAS_FILE == raiz / ".tmp" / "agenda_tentativas.json"


def test_dry_run_com_falha_da_ia_nao_grava_nem_avisa(monkeypatch, tmp_path):
    f = Fakes(monkeypatch, tmp_path, None)
    for _ in range(4):
        r = rodar(f, dry_run=True)
        assert r["erros"] == ["extração de eventos falhou"]
    assert not (tmp_path / "agenda_tentativas.json").exists()
    assert not (tmp_path / "agenda_processados.json").exists()
    assert f.textos == []
