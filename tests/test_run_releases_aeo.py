"""run_releases: tags controladas, 'Veja também', alerta de data relativa e arte IG fora da Biblioteca (2026-12-14)."""
import json
import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

from tests.test_run_releases_alerta import EMAIL, _rr  # noqa: E402

import links_internos  # noqa: E402
import text_guard  # noqa: E402

HTML = "<p>" + ("Show em Americana na sexta-feira, 11 de dezembro. " * 10) + "</p>"


def _rodar(monkeypatch, tmp_path, post, fatos=None, com_capa=True):
    rr, ch = _rr(monkeypatch, post, tmp_path)
    monkeypatch.setattr(sys.modules["editorial"], "extrair_fatos", lambda t: fatos or {})
    sys.modules["text_guard"].datas_relativas = text_guard.datas_relativas
    monkeypatch.setattr(rr, "_alertar", lambda *a: pytest.fail("não deveria alertar"))
    cover = tmp_path / "capa.jpg"
    cover.write_bytes(b"x")
    ig = tmp_path / "ig.jpg"
    ig.write_bytes(b"x")
    monkeypatch.setattr(rr, "_pipeline_imagem", lambda *a, **k: {
        "cover_path": str(cover) if com_capa else "", "credit": "", "suggestion_path": "", "suggestion_credit": ""})
    base = rr._run_json

    def run_json(args):
        if any("instagram_image" in str(a) for a in args):
            ch["run_json"].append(args)
            return {"path": str(ig)}
        return base(args)
    monkeypatch.setattr(rr, "_run_json", run_json)
    return rr, ch, rr.processar_email(EMAIL)


def _arg(args, flag):
    return args[args.index(flag) + 1]


def _create(ch):
    return next(a for a in ch["run_json"] if "create" in a)


def test_tags_so_do_vocabulario_controlado(monkeypatch, tmp_path):
    post = {"titulo_site": "Show em Americana", "slug": "s", "html": HTML, "wp_category_id": 23,
            "tags": ["Musica", "banda do bairro", "praça central", "show"], "_cidade": "Americana"}
    _, ch, r = _rodar(monkeypatch, tmp_path, post, {"gratuito": True})
    assert r.get("post_id") == 7
    assert _arg(_create(ch), "--tags") == "Americana,música,show,gratuito"


def test_veja_tambem_antes_dos_creditos_fallback_so_agenda(monkeypatch, tmp_path):
    post = {"titulo_site": "Show em Americana", "slug": "s", "html": HTML, "wp_category_id": 23}
    _, ch, _r = _rodar(monkeypatch, tmp_path, post)
    html = _arg(_create(ch), "--html")
    assert html.index(HTML) < html.index("Veja também:") < html.index("<em>Texto:")
    assert "https://maisblog.com.br/agenda/" in html and "mais de" not in html   # consulta falhou -> só agenda


def test_veja_tambem_com_link_da_categoria(monkeypatch, tmp_path):
    monkeypatch.setattr(links_internos, "_consultar_wp", lambda cid: f"https://maisblog.com.br/categorias/{cid}/")
    post = {"titulo_site": "Show em Americana", "slug": "s", "html": HTML, "wp_category_id": 23}
    _, ch, _r = _rodar(monkeypatch, tmp_path, post)
    html = _arg(_create(ch), "--html")
    assert '<a href="https://maisblog.com.br/categorias/23/">mais de Música</a>' in html


def test_checagem_nao_ve_o_veja_tambem(monkeypatch, tmp_path):
    """O parágrafo é acrescentado depois da checagem: o texto que ela recebe não o contém."""
    post = {"titulo_site": "Show em Americana", "slug": "s", "html": HTML, "wp_category_id": 23}
    rr, ch = _rr(monkeypatch, post, tmp_path)
    vistos = []

    def checar(body, p, leg):
        vistos.append(p["html"])
        return p, {"status": "aprovado", "frases_checadas": 1, "custo_usd": 0}
    sys.modules["editorial_checagem"].checar_e_corrigir = checar
    sys.modules["text_guard"].datas_relativas = text_guard.datas_relativas
    rr.processar_email(EMAIL)
    assert vistos and all("Veja também" not in v for v in vistos)


def test_alerta_de_data_relativa_no_card(monkeypatch, tmp_path):
    post = {"titulo_site": "Show", "slug": "s", "wp_category_id": 23,
            "html": "<p>" + "Nesta sexta (11), tem show na praça central com entrada gratuita. " * 6 + "</p>"}
    _, ch, _r = _rodar(monkeypatch, tmp_path, post)
    notify = next(a for a in ch["run"] if "send-release" in a)
    meta = json.loads(_arg(notify, "--card-meta"))
    assert any(a == "Data relativa no texto: Nesta sexta (11)" for a in meta["alertas"])
    assert "Nesta sexta" in _arg(_create(ch), "--html")   # não reescreve


def test_sem_alerta_com_data_completa(monkeypatch, tmp_path):
    post = {"titulo_site": "Show", "slug": "s", "html": HTML, "wp_category_id": 23}
    _, ch, _r = _rodar(monkeypatch, tmp_path, post)
    notify = next(a for a in ch["run"] if "send-release" in a)
    assert not any("Data relativa" in a for a in json.loads(_arg(notify, "--card-meta")).get("alertas", []))


def test_arte_ig_nao_sobe_para_a_biblioteca(monkeypatch, tmp_path):
    post = {"titulo_site": "Show em Americana", "slug": "s", "html": HTML, "wp_category_id": 23}
    _, ch, _r = _rodar(monkeypatch, tmp_path, post)
    assert not any("upload-image" in a for a in ch["run_json"])
    notify = next(a for a in ch["run"] if "send-release" in a)
    assert _arg(notify, "--ig-image").endswith("ig.jpg")   # o card ainda recebe a arte local
