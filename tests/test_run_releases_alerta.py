"""Rascunho vazio nunca é criado; modelo indisponível encerra o ciclo com alerta."""
import json
import sys
import types
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

HTML_LONGO = "<p>" + ("texto da matéria " * 30) + "</p>"


def _rr(monkeypatch, post, tmp_path):
    """Importa run_releases com dependências falsas e devolve (módulo, chamadas)."""
    chamadas = {"run_json": [], "run": [], "marcados": []}

    ed = types.ModuleType("editorial")
    ed.extrair_fatos = lambda t: {}
    ed.avaliar_relevancia = lambda t, f: {"relevante": True}
    ed.extract_editorial_hierarchy = lambda t, f: {}
    ed.gerar_arte_com_validacao = lambda *a, **k: post
    ed.gerar_legenda = lambda *a, **k: {"legenda_curta": "c", "legenda_contexto": "l"}
    ed.validate_instagram_output_against_hierarchy = lambda *a, **k: []
    ec = types.ModuleType("editorial_checagem")
    ec.checar_e_corrigir = lambda body, p, leg: (p, {"status": "aprovado", "frases_checadas": 1, "custo_usd": 0})
    ec.resumo_telegram = lambda p, c, a: {}
    tg = types.ModuleType("text_guard")
    tg.limpar_texto = lambda t: (t, [])
    tg.datas_relativas = lambda t: []
    ag = types.ModuleType("agenda_release")
    ag.eh_agenda = lambda t: False
    ag.montar_post_agenda = lambda *a, **k: {}
    sf = types.ModuleType("seo_fields")
    sf.montar_seo = lambda *a, **k: {"title": "t", "description": "d", "keyphrase": "k"}
    fc = types.ModuleType("fact_check")
    for nome, mod in [("editorial", ed), ("editorial_checagem", ec), ("text_guard", tg),
                      ("agenda_release", ag), ("seo_fields", sf), ("fact_check", fc)]:
        monkeypatch.setitem(sys.modules, nome, mod)

    sys.modules.pop("run_releases", None)
    import run_releases as rr

    monkeypatch.setattr(rr, "PROCESSED_FILE", tmp_path / "processed.json")
    monkeypatch.setattr(rr, "_mark_processed", lambda e: chamadas["marcados"].append(e))
    monkeypatch.setattr(rr, "_pipeline_imagem",
                        lambda *a, **k: {"cover_path": "", "credit": "", "suggestion_path": "", "suggestion_credit": ""})

    def fake_run_json(args):
        chamadas["run_json"].append(args)
        if "find" in args:
            return {"exists": False}
        if "create" in args:
            return {"post_id": 7, "edit_url": "u"}
        return {}
    monkeypatch.setattr(rr, "_run_json", fake_run_json)

    class P:
        returncode = 0
        stderr = ""
        stdout = ""

    def fake_run(args, capture=True):
        chamadas["run"].append(args)
        return P()
    monkeypatch.setattr(rr, "_run", fake_run)
    return rr, chamadas


EMAIL = {"id": "e1", "subject": "Festival de Jazz", "sender": "a@b.c", "body_text": "x" * 500}


def test_fallback_nao_cria_rascunho_e_alerta(monkeypatch, tmp_path):
    post = {"titulo_site": "", "html": "", "_fallback": "conteúdo gerado por fallback",
            "_erro": "404 Not Found: modelo inexistente"}
    rr, ch = _rr(monkeypatch, post, tmp_path)
    alertas = []
    monkeypatch.setattr(rr, "_alertar", lambda chave, msg: alertas.append((chave, msg)))

    r = rr.processar_email(EMAIL)

    assert r["erro"] == "conteudo_falhou" and r["relevante"] is True
    assert "404" in r["detalhe"]
    assert not any("create" in a for a in ch["run_json"])
    assert ch["marcados"] == []
    assert len(alertas) == 1
    assert alertas[0][0].startswith("conteudo_falhou:")
    assert "Festival de Jazz" in alertas[0][1]


def test_html_curto_tambem_bloqueia(monkeypatch, tmp_path):
    post = {"titulo_site": "T", "html": "<p>curto demais</p>"}
    rr, ch = _rr(monkeypatch, post, tmp_path)
    alertas = []
    monkeypatch.setattr(rr, "_alertar", lambda chave, msg: alertas.append(chave))
    r = rr.processar_email(EMAIL)
    assert r["erro"] == "conteudo_falhou"
    assert not any("create" in a for a in ch["run_json"]) and ch["marcados"] == [] and len(alertas) == 1


def test_caminho_feliz_cria_rascunho(monkeypatch, tmp_path):
    post = {"titulo_site": "Jazz em Americana", "slug": "jazz", "html": HTML_LONGO, "wp_category_id": 12}
    rr, ch = _rr(monkeypatch, post, tmp_path)
    monkeypatch.setattr(rr, "_alertar", lambda *a: pytest.fail("não deveria alertar"))
    r = rr.processar_email(EMAIL)
    assert r.get("post_id") == 7
    assert any("create" in a for a in ch["run_json"]) and ch["marcados"] == ["e1"]


def test_ciclo_encerra_com_modelo_indisponivel(monkeypatch, tmp_path, capsys):
    rr, ch = _rr(monkeypatch, {}, tmp_path)
    import llm_call
    monkeypatch.setattr(llm_call, "modelos_em_uso", lambda: ["a/x", "google/gemini-2.5-flash"])
    monkeypatch.setattr(llm_call, "modelos_indisponiveis", lambda m: ["google/gemini-2.5-flash"])
    alertas = []
    monkeypatch.setattr(rr, "_alertar", lambda chave, msg: alertas.append((chave, msg)))
    monkeypatch.setattr(rr, "_guard_horario", lambda: None)
    monkeypatch.setattr(sys, "argv", ["run_releases.py"])

    with pytest.raises(SystemExit) as e:
        rr.main()
    assert e.value.code == 0
    assert alertas[0][0] == "modelo_indisponivel:google/gemini-2.5-flash"
    assert "CREATIVE_MODEL" in alertas[0][1]
    saida = json.loads(capsys.readouterr().out)
    assert saida["erro"] == "modelo_indisponivel"
    assert ch["run_json"] == []  # nem buscou e-mails


def test_dry_run_checa_modelos_mas_nao_alerta(monkeypatch, tmp_path, capsys):
    rr, ch = _rr(monkeypatch, {}, tmp_path)
    import llm_call
    monkeypatch.setattr(llm_call, "modelos_em_uso", lambda: ["m/z"])
    monkeypatch.setattr(llm_call, "modelos_indisponiveis", lambda m: ["m/z"])
    monkeypatch.setattr(rr, "_alertar", lambda *a: pytest.fail("dry-run não alerta"))
    monkeypatch.setattr(rr, "_guard_horario", lambda: None)
    monkeypatch.setattr(sys, "argv", ["run_releases.py", "--dry-run"])
    with pytest.raises(SystemExit) as e:
        rr.main()
    assert e.value.code == 0
    assert json.loads(capsys.readouterr().out)["erro"] == "modelo_indisponivel"
