"""limpar_rascunhos: classificação pura, CSV e travas do --executar (sem rede)."""
import csv
import sys
from datetime import date
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

import limpar_rascunhos as lr

HOJE = date(2026, 12, 14)
LONGO = "<p>" + "texto da matéria sobre o evento cultural da cidade " * 10 + "</p>"


def rasc(i, titulo, content=LONGO, data="2026-11-20T10:00:00"):
    return {"id": i, "date": data, "title": titulo, "content": content, "link": f"https://x/edit/{i}"}


def classes(rascunhos, publicados=()):
    return {x["id"]: x["classe"] for x in lr.classificar(rascunhos, list(publicados), HOJE)}


def test_vazio():
    r = lr.classificar([rasc(1, "Algo", content="<p>Texto: reescrito pela equipe. Fotos: Divulgação</p>")], [], HOJE)
    assert r[0]["classe"] == "vazio" and "palavras" in r[0]["motivo"]


def test_evento_passado_usa_data_do_rascunho():
    passado = LONGO + "<p>O evento será no dia 5 de setembro.</p>"
    futuro = LONGO + "<p>O evento será no dia 5 de março.</p>"
    c = classes([rasc(1, "Passado", passado, "2026-08-20T10:00:00"), rasc(2, "Futuro", futuro, "2026-08-20T10:00:00")])
    assert c == {1: "evento_passado", 2: "manter"}


def test_repetido_fica_o_mais_novo():
    t = "Parque Ecológico de Americana: entrada gratuita para moradores"
    c = classes([rasc(1, t, data="2026-11-01T10:00:00"), rasc(2, t, data="2026-11-10T10:00:00"),
                 rasc(3, t, data="2026-11-20T10:00:00"), rasc(4, "Festival de jazz no teatro", data="2026-11-15T10:00:00")])
    assert c == {1: "repetido", 2: "repetido", 3: "manter", 4: "manter"}


def test_repetido_de_publicado():
    pub = [{"id": 900, "title": "Caravana de Natal Coca-Cola FEMSA 2026 chega a Americana", "date": ""}]
    r = lr.classificar([rasc(1, "Caravana de Natal Coca-Cola FEMSA 2026 ilumina Americana")], pub, HOJE)
    assert r[0]["classe"] == "repetido" and "#900" in r[0]["motivo"]


def test_rascunho_vazio_mais_novo_nao_derruba_o_bom():
    t = "Oficina de teatro para jovens"
    c = classes([rasc(1, t, data="2026-11-01T10:00:00"), rasc(2, t, content="<p>curto</p>", data="2026-11-20T10:00:00")])
    assert c == {1: "manter", 2: "vazio"}


def test_csv_e_contagem(tmp_path):
    linhas = lr.classificar([rasc(1, "A, com vírgula"), rasc(2, "B", content="<p>x</p>")], [], HOJE)
    assert lr.contar(linhas) == {"vazio": 1, "evento_passado": 0, "repetido": 0, "manter": 1}
    destino = tmp_path / "b.csv"
    lr.gravar_csv(linhas, destino)
    rows = list(csv.reader(destino.open(encoding="utf-8-sig")))
    assert rows[0] == ["id", "data", "titulo", "classe", "motivo", "link_edicao"]
    assert rows[1][2] == "A, com vírgula" and rows[2][3] == "vazio" and rows[1][5] == "https://x/edit/1"


@pytest.mark.parametrize("argv", [
    ["--executar"],
    ["--executar", "--classes", "vazio"],
    ["--executar", "--confirmo"],
    ["--executar", "--classes", "manter", "--confirmo"],
    ["--executar", "--classes", "vazio,manter", "--confirmo"],
])
def test_executar_exige_classes_validas_e_confirmo(monkeypatch, argv):
    monkeypatch.setattr(lr, "buscar_rascunhos", lambda: pytest.fail("não deveria nem buscar"))
    monkeypatch.setattr(lr, "mover_para_lixeira", lambda ids: pytest.fail("não deveria apagar"))
    monkeypatch.setattr(sys, "argv", ["limpar_rascunhos.py"] + argv)
    with pytest.raises(SystemExit) as e:
        lr.main()
    assert e.value.code == 2


def test_listagem_padrao_nao_apaga(monkeypatch, tmp_path, capsys):
    monkeypatch.setattr(lr, "CSV_PATH", tmp_path / "b.csv")
    monkeypatch.setattr(lr, "buscar_rascunhos", lambda: ([rasc(1, "A", content="<p>x</p>")], [], "https://x"))
    monkeypatch.setattr(lr, "mover_para_lixeira", lambda ids: pytest.fail("não deveria apagar"))
    monkeypatch.setattr(sys, "argv", ["limpar_rascunhos.py"])
    lr.main()
    assert "vazio" in capsys.readouterr().out and (tmp_path / "b.csv").exists()


def test_executar_so_move_as_classes_pedidas(monkeypatch, tmp_path):
    monkeypatch.setattr(lr, "CSV_PATH", tmp_path / "b.csv")
    monkeypatch.setattr(lr, "buscar_rascunhos",
                        lambda: ([rasc(1, "A", content="<p>x</p>"), rasc(2, "Festival de jazz no teatro")], [], "https://x"))
    movidos = []
    monkeypatch.setattr(lr, "mover_para_lixeira", lambda ids: movidos.append(ids) or (len(ids), []))
    monkeypatch.setattr(sys, "argv", ["limpar_rascunhos.py", "--executar", "--classes", "vazio", "--confirmo"])
    lr.main()
    assert movidos == [[1]]


def test_delete_sem_force(monkeypatch):
    chamadas = []

    class R:
        ok = True
    monkeypatch.setattr(lr, "_config", lambda: ("https://x", ("u", "p")))
    monkeypatch.setattr(lr.requests, "delete", lambda url, **k: chamadas.append((url, k)) or R())
    assert lr.mover_para_lixeira([5, 6]) == (2, [])
    assert all("force" not in u and "force" not in str(k.get("params", "")) for u, k in chamadas)
