"""Link curto dos posts e link repetido como alerta (sem descartar o release)."""
import json
import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

from tests.test_run_releases_triagem import EMAIL, POST, _prepara  # noqa: E402

import registro  # noqa: E402
from slugs import slug_curto  # noqa: E402


# ─── slug_curto ──────────

def test_normaliza_acentos_maiusculas_e_pontuacao():
    assert slug_curto("  Patrocínio de Eventos -- Santa Bárbara!  ") == "patrocinio-eventos-santa-barbara"


def test_remove_stop_words():
    assert slug_curto("a festa do livro e da música em uma praça para os pais ao ar") == "festa-livro-musica-praca-pais-ar"


def test_maximo_de_6_palavras():
    assert slug_curto("um dois tres quatro cinco seis sete oito") == "dois-tres-quatro-cinco-seis-sete"


def test_maximo_de_60_caracteres_corta_em_fim_de_palavra():
    s = slug_curto("extraordinariamente internacionalizacao desenvolvimento profissionalizante gratuito")
    assert s == "extraordinariamente-internacionalizacao-desenvolvimento"
    assert len(s) <= 60


def test_palavra_unica_gigante_e_truncada():
    assert slug_curto("a" + "b" * 80) == "a" + "b" * 59


def test_santa_barbara_d_oeste_cabe_na_agenda():
    assert slug_curto("agenda-cultural-novembro-santa-barbara-d-oeste") == "agenda-cultural-novembro-santa-barbara-oeste"
    assert slug_curto("agenda-cultural-novembro-americana") == "agenda-cultural-novembro-americana"


@pytest.mark.parametrize("sugestao", ["", None, 123, ["x"], "2026", "12-12-2026", "...", "de-da-do",
                                      "slug-sem-acentos-com-hifens", "post-sem-slug", "Slug sem acentos com hífens"])
def test_sugestao_ruim_deriva_do_titulo(sugestao):
    assert slug_curto(sugestao, "Festival de Jazz em Americana") == "festival-jazz-americana"


@pytest.mark.parametrize("titulo", ["", None, 7, "2026", "...", "post-sem-slug"])
def test_sem_nada_aproveitavel_devolve_vazio(titulo):
    assert slug_curto(None, titulo) == ""


# ─── wp_publish ──────────

class _Resp:
    ok = True
    status_code = 201

    def json(self):
        return {"id": 1, "status": "draft", "link": ""}


def _wp(monkeypatch):
    import wp_publish
    monkeypatch.setenv("WP_URL", "https://exemplo.com")
    monkeypatch.setenv("WP_USER", "u")
    monkeypatch.setenv("WP_APP_PASSWORD", "p")
    enviados = []
    monkeypatch.setattr(wp_publish.requests, "post", lambda url, **kw: enviados.append(kw["json"]) or _Resp())
    return wp_publish, enviados


def test_payload_leva_slug_so_quando_nao_vazio(monkeypatch):
    wp, enviados = _wp(monkeypatch)
    wp.create_post("T", "<p>h</p>", slug="meu-link")
    wp.create_post("T", "<p>h</p>")
    assert enviados[0]["slug"] == "meu-link" and "slug" not in enviados[1]


@pytest.mark.parametrize("extra,esperado", [(["--slug", "meu-link"], "meu-link"), ([], None)])
def test_cli_create_aceita_slug(monkeypatch, capsys, extra, esperado):
    wp, enviados = _wp(monkeypatch)
    monkeypatch.setattr(sys, "argv", ["wp_publish.py", "create", "--title", "T", "--html", "h", *extra])
    wp.main()
    assert enviados[0].get("slug") == esperado


# ─── run_releases ──────────

def _arg(args, nome):
    return args[args.index(nome) + 1]


def _create(ch):
    return next(a for a in ch["run_json"] if "create" in a)


def _meta(ch):
    return json.loads(_arg(next(a for a in ch["run"] if "send-release" in a), "--card-meta"))


def _com_find(monkeypatch, tmp_path, resposta, **kw):
    rr, ch, _ = _prepara(monkeypatch, tmp_path, **kw)
    orig = rr._run_json

    def fake(a):
        if "find" in a:
            ch["run_json"].append(a)
            return resposta
        if "set-seo" in a:
            return {"seo_gravado": True}
        if a[0].endswith("instagram_image.py"):
            ch["run_json"].append(a)
            return {"path": "ig.webp"}
        return orig(a)
    monkeypatch.setattr(rr, "_run_json", fake)
    nomes = []
    imagem = rr._pipeline_imagem
    monkeypatch.setattr(rr, "_pipeline_imagem", lambda email, slug, *a, **k: nomes.append(slug) or imagem(email, slug, *a, **k))
    return rr, ch, nomes


def _historico():
    registro.registrar("rascunho_criado", post_id=1, remetente="imprensa@americana.gov.br")
    registro.registrar("decisao_humana", acao="publish", post_id=1, user="M", revisoes=1)


def test_releases_envia_slug_curto(monkeypatch, tmp_path):
    post = {**POST, "slug": "Festival de Jazz em Americana"}
    rr, ch, nomes = _com_find(monkeypatch, tmp_path, {"exists": False}, post=post, capa=True)
    rr.processar_email(EMAIL, recentes=[])
    assert _arg(_create(ch), "--slug") == "festival-jazz-americana" and nomes == ["festival-jazz-americana"]
    assert _arg(next(a for a in ch["run_json"] if "find" in a), "--slug") == "festival-jazz-americana"


def test_releases_nunca_envia_placeholder(monkeypatch, tmp_path):
    post = {**POST, "slug": "post-sem-slug", "titulo_site": "2026"}
    rr, ch, nomes = _com_find(monkeypatch, tmp_path, {"exists": False}, post=post)
    assert rr.processar_email(EMAIL, recentes=[])["post_id"] == 7
    assert "--slug" not in _create(ch) and not any("find" in a for a in ch["run_json"])
    assert nomes == ["post-sem-slug"]


def test_slug_permanece_quando_a_checagem_muda_o_titulo(monkeypatch, tmp_path):
    rr, ch, _ = _com_find(monkeypatch, tmp_path, {"exists": False}, post={**POST, "slug": ""})
    sys.modules["editorial_checagem"].checar_e_corrigir = lambda body, p, leg: (
        {**p, "titulo_site": "Outro nome"}, {"status": "aprovado", "frases_checadas": 1, "custo_usd": 0})
    rr.processar_email(EMAIL, recentes=[])
    assert _arg(_create(ch), "--title") == "Outro nome" and _arg(_create(ch), "--slug") == "jazz-americana"


@pytest.mark.parametrize("status,texto", [("publish", "publicado"), ("draft", "rascunho")])
def test_link_repetido_vira_alerta_sem_descarte(monkeypatch, tmp_path, status, texto):
    rr, ch, nomes = _com_find(monkeypatch, tmp_path, {"exists": True, "post_id": 55, "status": status}, capa=True)
    _historico()
    r = rr.processar_email(EMAIL, recentes=[])
    assert r["post_id"] == 7 and ch["marcados"] == ["e1"]
    meta = _meta(ch)
    assert meta["alertas"][0] == (f"Já existe um post com este mesmo link (#55, {texto}). "
                                  "Confira se não é repetido.")
    assert meta["faixa_verde"] is False and meta["faixa_motivos"] == ["link igual ao de outro post"]
    assert not any(e["evento"] == "email_descartado" for e in registro.ler())
    nome = nomes[0]
    assert nome.startswith("jazz-") and len(nome) == len("jazz-") + 6
    arte = next(a for a in ch["run_json"] if a[0].endswith("instagram_image.py"))
    assert _arg(arte, "--slug") == nome
    assert _arg(_create(ch), "--slug") == "jazz"   # no WordPress segue o link curto


def test_link_repetido_na_pendencia_de_imagem(monkeypatch, tmp_path):
    rr, ch, _ = _com_find(monkeypatch, tmp_path, {"exists": True, "post_id": 55, "status": "draft"})
    rr.processar_email(EMAIL, recentes=[])
    entry = json.loads(_arg(next(a for a in ch["run"] if "send-image-pending" in a), "--data"))
    assert entry["slug"].startswith("jazz-") and "#55" in entry["card_meta"]["aviso_link"]


def test_card_de_imagem_pendente_mostra_o_alerta_escapado(monkeypatch):
    import telegram_cards as tc
    corpos = []
    monkeypatch.setattr(tc, "_chat_id", lambda: "1")
    monkeypatch.setattr(tc, "_api", lambda m, **kw: corpos.append(kw["json"]) or {"ok": True, "result": {"message_id": 1}})
    monkeypatch.setattr(tc.pend, "_atualizar_pending_images", lambda f: None)
    tc.cmd_send_image_pending({"post_id": 7, "titulo": "T", "edit_url": "u",
                               "card_meta": {"aviso_link": "Já existe (#55, rascunho)."}})
    assert "⚠️ Já existe \\(\\#55, rascunho\\)\\." in corpos[0]["text"]


def test_find_falhando_nao_bloqueia(monkeypatch, tmp_path):
    rr, ch, nomes = _com_find(monkeypatch, tmp_path, None, capa=True)
    assert rr.processar_email(EMAIL, recentes=[])["post_id"] == 7
    assert nomes == ["jazz"] and not any("mesmo link" in a for a in _meta(ch)["alertas"])


# ─── run_pauta_produce ──────────

@pytest.mark.parametrize("post,slug,arquivo", [
    ({"titulo": "Feira do Livro em Sumaré", "slug": "..."}, "feira-livro-sumare", "feira-livro-sumare"),
    ({"titulo": "2026", "slug": ""}, None, "post-sem-slug"),
])
def test_pauta_envia_slug_curto(monkeypatch, tmp_path, post, slug, arquivo):
    import run_pauta_produce as rpp
    (tmp_path / "pautas_semana.json").write_text(
        json.dumps({"1": {"titulo": "2026", "fontes": [{"url": "u"}]}}), encoding="utf-8")
    monkeypatch.setattr(rpp, "TMP", tmp_path)
    monkeypatch.setattr(rpp, "_llm_escrever_post", lambda *a: {**post, "html": "<p>h</p>"})
    monkeypatch.setattr(rpp, "_gerar_query_imagem", lambda *a: "q")
    monkeypatch.setattr(rpp, "_llm_legenda_ig", lambda *a: "l")
    chamadas = []
    monkeypatch.setattr(rpp, "_run_json", lambda a: chamadas.append(a) or ({"post_id": 1} if "create" in a else {}))

    class P:
        returncode, stderr, stdout = 0, "", ""
    monkeypatch.setattr(rpp.processos, "rodar", lambda *a, **k: P())
    monkeypatch.setattr(sys, "argv", ["run_pauta_produce.py", "--pauta-id", "1"])
    rpp.main()
    create = next(a for a in chamadas if "create" in a)
    assert (_arg(create, "--slug") if "--slug" in create else None) == slug
    assert _arg(next(a for a in chamadas if a[0].endswith("image_generate.py")), "--slug") == arquivo


# ─── prompts ──────────

def test_prompts_pedem_link_curto():
    for nome in ("editorial.py", "run_pauta_produce.py"):
        fonte = (Path(__file__).parent.parent / "execution" / nome).read_text(encoding="utf-8")
        assert "patrocinio-eventos-santa-barbara" in fonte and "3 a 6 palavras" in fonte
