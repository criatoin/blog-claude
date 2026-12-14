"""Triagem no pipeline: evento passado, assunto repetido, registro, faixa verde, arte depois da checagem."""
import json
import sys
from datetime import date
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

from tests.test_run_releases_alerta import HTML_LONGO, _rr  # noqa: E402

import registro  # noqa: E402

EMAIL = {"id": "e1", "subject": "Festival de Jazz chega ao Teatro", "sender": "Prefeitura <Imprensa@Americana.gov.br>",
         "body_text": "x" * 500}
POST = {"titulo_site": "Jazz em Americana", "slug": "jazz", "html": HTML_LONGO, "wp_category_id": 12}
APROVADO = {"status": "aprovado", "frases_checadas": 3, "custo_usd": 0, "alertas": [], "bloqueantes": []}


def _prepara(monkeypatch, tmp_path, post=POST, fatos=None, checagem=APROVADO, capa=""):
    rr, ch = _rr(monkeypatch, post, tmp_path)
    # fact_check real (o do _rr é um módulo vazio) para a triagem calcular datas
    monkeypatch.delitem(sys.modules, "fact_check", raising=False)
    import fact_check
    monkeypatch.setitem(sys.modules, "fact_check", fact_check)
    ed, ec = sys.modules["editorial"], sys.modules["editorial_checagem"]
    ed.extrair_fatos = lambda t: dict(fatos or {})
    chamadas = {"relevancia": 0, "arte": []}
    ed.avaliar_relevancia = lambda t, f: chamadas.__setitem__("relevancia", chamadas["relevancia"] + 1) or {
        "relevante": True, "cidade": "Americana", "relevancia_editorial": 9, "potencial_google": 8,
        "potencial_instagram": 8, "urgencia": 7}
    ec.checar_e_corrigir = lambda body, p, leg: (p, checagem)
    ec.resumo_telegram = lambda p, c, a: {"alertas": [], "cidade": a.get("cidade", "")}
    monkeypatch.setattr(rr, "_alertar", lambda *a: None)
    monkeypatch.setattr(rr, "_hoje_sp", lambda: date(2026, 12, 14))
    if capa:
        cover = tmp_path / "capa.jpg"
        cover.write_bytes(b"x")
        monkeypatch.setattr(rr, "_pipeline_imagem",
                            lambda *a, **k: {"cover_path": str(cover), "credit": "", "suggestion_path": "", "suggestion_credit": ""})
    return rr, ch, chamadas


def test_evento_passado_descarta_sem_chamar_llm(monkeypatch, tmp_path):
    rr, ch, chamadas = _prepara(monkeypatch, tmp_path, fatos={"data": "5 de novembro"})
    r = rr.processar_email(EMAIL, recentes=[])
    assert r["relevante"] is False and r["etapa"] == "evento_passado"
    assert chamadas["relevancia"] == 0 and ch["marcados"] == ["e1"]
    ev = registro.ler()
    assert ev[0]["evento"] == "email_descartado" and ev[0]["etapa"] == "evento_passado"
    assert ev[0]["remetente"] == "imprensa@americana.gov.br" and ev[0]["email_id"] == "e1"


def test_assunto_repetido_pelo_assunto_do_email(monkeypatch, tmp_path):
    rr, ch, chamadas = _prepara(monkeypatch, tmp_path)
    recentes = [{"id": 77, "title": "Festival de Jazz chega ao Teatro Municipal", "status": "draft", "date": "", "link": ""}]
    r = rr.processar_email(EMAIL, recentes=recentes)
    assert r["etapa"] == "assunto_repetido" and r["parecido_com"] == {"id": 77, "titulo": recentes[0]["title"], "status": "draft"}
    assert chamadas["relevancia"] == 0 and ch["marcados"] == ["e1"]
    assert not any("create" in a for a in ch["run_json"])
    assert registro.ler()[0]["parecido_com"]["id"] == 77


def test_assunto_repetido_pelo_titulo_gerado(monkeypatch, tmp_path):
    rr, ch, chamadas = _prepara(monkeypatch, tmp_path)
    recentes = [{"id": 5, "title": "Jazz em Americana", "status": "publish", "date": "", "link": ""}]
    email = {**EMAIL, "subject": "Release 123 da secretaria"}
    r = rr.processar_email(email, recentes=recentes)
    assert r["etapa"] == "assunto_repetido" and chamadas["relevancia"] == 1
    assert not any("create" in a for a in ch["run_json"])
    assert registro.ler()[0]["titulo_gerado"] == "Jazz em Americana"


def test_sem_recentes_a_triagem_de_assunto_nao_roda(monkeypatch, tmp_path):
    rr, ch, _ = _prepara(monkeypatch, tmp_path)
    assert rr.processar_email(EMAIL, recentes=None).get("post_id") == 7


def test_rascunho_criado_registra_e_alimenta_recentes(monkeypatch, tmp_path):
    rr, ch, _ = _prepara(monkeypatch, tmp_path, capa=True)
    recentes = []
    r = rr.processar_email(EMAIL, recentes=recentes)
    assert r["post_id"] == 7 and recentes and recentes[0]["id"] == 7 and recentes[0]["title"] == "Jazz em Americana"
    ev = [e for e in registro.ler() if e["evento"] == "rascunho_criado"]
    assert len(ev) == 1
    e = ev[0]
    assert e["post_id"] == 7 and e["prioridade"] == "alta" and e["tem_capa"] is True
    assert e["remetente"] == "imprensa@americana.gov.br" and e["cidade"] == "Americana" and e["checagem"] == "aprovado"
    # sem histórico do remetente -> fora da faixa verde
    assert e["faixa_verde"] is False and any("remetente" in m for m in e["motivos_faixa"])


def test_faixa_verde_quando_remetente_tem_historico(monkeypatch, tmp_path):
    rr, ch, _ = _prepara(monkeypatch, tmp_path, capa=True)
    registro.registrar("rascunho_criado", post_id=1, remetente="imprensa@americana.gov.br")
    registro.registrar("decisao_humana", acao="publish", post_id=1, user="M", revisoes=1)
    # SEO gravado: fake_run_json devolve {} -> "seo_gravado" ausente; simula sucesso
    orig = rr._run_json
    monkeypatch.setattr(rr, "_run_json", lambda a: {"seo_gravado": True} if "set-seo" in a else orig(a))
    rr.processar_email(EMAIL, recentes=[])
    e = [x for x in registro.ler() if x["evento"] == "rascunho_criado"][-1]
    assert e["faixa_verde"] is True and e["motivos_faixa"] == []
    # e o card enviado ao Telegram leva prioridade e faixa
    envio = next(a for a in ch["run"] if "send-release" in a)
    meta = json.loads(envio[envio.index("--card-meta") + 1])
    assert meta["prioridade"] == "alta" and meta["faixa_verde"] is True


def test_erro_do_wp_registra_erro_pipeline(monkeypatch, tmp_path):
    rr, ch, _ = _prepara(monkeypatch, tmp_path)
    orig = rr._run_json
    monkeypatch.setattr(rr, "_run_json", lambda a: None if "create" in a else orig(a))
    r = rr.processar_email(EMAIL, recentes=[])
    assert r["error"] == "wp_publish falhou"
    assert [e["etapa"] for e in registro.ler() if e["evento"] == "erro_pipeline"] == ["wp_criar"]


def test_dry_run_nao_registra_nem_marca(monkeypatch, tmp_path):
    rr, ch, _ = _prepara(monkeypatch, tmp_path, fatos={"data": "5 de novembro"})
    rr.processar_email(EMAIL, dry_run=True, recentes=[])
    assert registro.ler() == [] and ch["marcados"] == []


# ─── Tarefa 5: arte depois da checagem ──────────

def _ordem(monkeypatch, tmp_path, checagem):
    rr, ch, _ = _prepara(monkeypatch, tmp_path, checagem=checagem, capa=True)
    ordem = []
    ec = sys.modules["editorial_checagem"]
    orig_chk = ec.checar_e_corrigir
    ec.checar_e_corrigir = lambda *a: ordem.append("checagem") or orig_chk(*a)
    orig = rr._run_json
    monkeypatch.setattr(rr, "_run_json", lambda a: (ordem.append("arte") if a[0].endswith("instagram_image.py") else None) or orig(a))
    post = {**POST, "texto_arte": {"titulo_principal": "Arte com dado errado", "linha_apoio": "apoio errado"}}
    sys.modules["editorial"].gerar_arte_com_validacao = lambda *a, **k: dict(post)
    rr.processar_email(EMAIL, recentes=[])
    return rr, ch, ordem


def _args_arte(ch):
    return next(a for a in ch["run_json"] if a[0].endswith("instagram_image.py"))


def test_arte_renderizada_depois_da_checagem(monkeypatch, tmp_path):
    rr, ch, ordem = _ordem(monkeypatch, tmp_path, APROVADO)
    assert ordem == ["checagem", "arte"]
    args = _args_arte(ch)
    assert args[args.index("--art-title") + 1] == "Arte com dado errado"
    assert args[args.index("--art-subtitle") + 1] == "apoio errado"


def test_arte_com_problema_usa_titulo_checado(monkeypatch, tmp_path):
    chk = {**APROVADO, "status": "bloqueado",
           "bloqueantes": [{"campo": "arte", "trecho": "x", "motivo": "data diferente do release", "origem": "codigo"}]}
    rr, ch, ordem = _ordem(monkeypatch, tmp_path, chk)
    args = _args_arte(ch)
    assert args[args.index("--art-title") + 1] == "Jazz em Americana"
    assert "--art-subtitle" not in args
    envio = next(a for a in ch["run"] if "send-release" in a)
    meta = json.loads(envio[envio.index("--card-meta") + 1])
    assert "Texto da arte trocado pelo título checado" in meta["alertas"]


def test_alerta_so_da_legenda_nao_troca_a_arte(monkeypatch, tmp_path):
    chk = {**APROVADO, "alertas": [{"campo": "legenda", "trecho": "", "motivo": "m", "origem": "jev"}]}
    rr, ch, ordem = _ordem(monkeypatch, tmp_path, chk)
    args = _args_arte(ch)
    assert args[args.index("--art-title") + 1] == "Arte com dado errado"


# ─── main(): batimento e isolamento de erros ──────────

def _main(monkeypatch, tmp_path, emails, processar=None):
    rr, ch, _ = _prepara(monkeypatch, tmp_path)
    import llm_call
    monkeypatch.setattr(llm_call, "modelos_em_uso", lambda: [])
    monkeypatch.setattr(llm_call, "modelos_indisponiveis", lambda m: [])
    monkeypatch.setattr(rr, "_guard_horario", lambda: None)
    monkeypatch.setattr(sys, "argv", ["run_releases.py"])

    def fake_run_json(a):
        if a[0].endswith("gmail_fetch.py"):
            return emails
        if "recent" in a:
            return [{"id": 3, "title": "Outro", "status": "draft", "date": "", "link": ""}]
        return {}
    monkeypatch.setattr(rr, "_run_json", fake_run_json)
    if processar:
        monkeypatch.setattr(rr, "processar_email", processar)
    return rr


def test_ciclo_sem_emails_grava_batimento(monkeypatch, tmp_path):
    rr = _main(monkeypatch, tmp_path, [])
    with pytest.raises(SystemExit):
        rr.main()
    ev = registro.ler()
    assert [e["evento"] for e in ev] == ["ciclo_releases"] and ev[0]["total"] == 0


def test_ciclo_com_emails_conta_e_isola_excecao(monkeypatch, tmp_path):
    def processar(email, dry_run=False, recentes=None):
        assert recentes == [{"id": 3, "title": "Outro", "status": "draft", "date": "", "link": ""}]
        if email["id"] == "boom":
            raise RuntimeError("quebrou")
        if email["id"] == "ok":
            return {"email_id": "ok", "relevante": True, "post_id": 9}
        return {"email_id": "d", "relevante": False}
    rr = _main(monkeypatch, tmp_path, [{"id": "boom"}, {"id": "ok"}, {"id": "d"}], processar)
    rr.main()
    ev = registro.ler()
    assert [e["evento"] for e in ev] == ["erro_pipeline", "ciclo_releases"]
    assert ev[0]["etapa"] == "excecao"
    c = ev[1]
    assert (c["total"], c["relevantes"], c["descartados"], c["rascunhos"], c["erros"]) == (3, 2, 1, 1, 1)


# --- descarte por relevância: marcar só quando a avaliação foi real ---

def _nao_relevante(ed, extra=None):
    ed.avaliar_relevancia = lambda t, f: {"relevante": False, "motivo_aprovacao_ou_descarte": "Fora da região", **(extra or {})}


def test_nao_relevante_real_marca_processado(monkeypatch, tmp_path):
    rr, ch, _ = _prepara(monkeypatch, tmp_path)
    _nao_relevante(sys.modules["editorial"])
    r = rr.processar_email(EMAIL, recentes=[])
    assert r["etapa"] == "relevancia" and ch["marcados"] == ["e1"]
    ev = [e for e in registro.ler() if e["evento"] == "email_descartado"]
    assert len(ev) == 1 and ev[0]["etapa"] == "relevancia"


def test_fallback_de_erro_nao_marca_processado(monkeypatch, tmp_path):
    rr, ch, _ = _prepara(monkeypatch, tmp_path)
    _nao_relevante(sys.modules["editorial"], {"motivo_aprovacao_ou_descarte": "Erro na avaliação", "_erro": True})
    r = rr.processar_email(EMAIL, recentes=[])
    assert r["etapa"] == "relevancia" and ch["marcados"] == []


def test_dry_run_nao_marca_nem_registra_relevancia(monkeypatch, tmp_path):
    rr, ch, _ = _prepara(monkeypatch, tmp_path)
    _nao_relevante(sys.modules["editorial"])
    rr.processar_email(EMAIL, dry_run=True, recentes=[])
    assert ch["marcados"] == [] and registro.ler() == []


def test_avaliar_relevancia_fallback_traz_marca_de_erro(monkeypatch):
    monkeypatch.delitem(sys.modules, "editorial", raising=False)
    import editorial
    def _falha(*a, **k):
        raise RuntimeError("x")
    monkeypatch.setattr(editorial._llm, "llm_call_json", _falha)
    r = editorial.avaliar_relevancia("texto", {})
    assert r["relevante"] is False and r["_erro"] is True


# --- _mark_processed: lista ordenada, sem duplicatas, corte pelos mais recentes ---

def _processed_real(monkeypatch, tmp_path):
    rr, _ = _prepara(monkeypatch, tmp_path)[:2]
    monkeypatch.setattr(rr, "PROCESSED_FILE", tmp_path / "processed_real.json")
    monkeypatch.delattr(rr, "_mark_processed")  # remove o mock do fixture
    sys.modules.pop("run_releases", None)
    import run_releases
    monkeypatch.setattr(run_releases, "PROCESSED_FILE", tmp_path / "processed_real.json")
    return run_releases


def test_processed_corte_preserva_mais_recentes(monkeypatch, tmp_path):
    rr = _processed_real(monkeypatch, tmp_path)
    arq = rr.PROCESSED_FILE
    arq.write_text(json.dumps([f"id{i}" for i in range(rr.PROCESSED_LIMITE)]), encoding="utf-8")  # arquivo legado (lista)
    rr._mark_processed("novo")
    lista = json.loads(arq.read_text(encoding="utf-8"))
    assert len(lista) == rr.PROCESSED_LIMITE
    assert lista[-1] == "novo" and lista[0] == "id1" and "id0" not in lista and "id2999" in lista
    assert "novo" in rr._load_processed()


def test_processed_sem_duplicatas_e_reinsere_no_fim(monkeypatch, tmp_path):
    rr = _processed_real(monkeypatch, tmp_path)
    for i in ["a", "b", "a", "c"]:
        rr._mark_processed(i)
    assert json.loads(rr.PROCESSED_FILE.read_text(encoding="utf-8")) == ["b", "a", "c"]
