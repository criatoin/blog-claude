"""Estado em JSON: escrita atômica, arquivo corrompido e concorrência entre processos."""
import json
import os
import subprocess
import sys
import time
from pathlib import Path

EXECUTION = Path(__file__).resolve().parent.parent / "execution"
sys.path.insert(0, str(EXECUTION))

import estado


def test_ler_inexistente_devolve_copia_do_padrao(tmp_path):
    padrao = {"cards": {}}
    d = estado.ler_json(tmp_path / "x.json", padrao)
    d["cards"]["1"] = 1
    assert padrao == {"cards": {}}


def test_salvar_e_ler_sem_sobras(tmp_path):
    alvo = tmp_path / "sub" / "x.json"
    estado.salvar_json(alvo, {"a": "ç"})
    assert alvo.read_text(encoding="utf-8") == '{\n  "a": "ç"\n}'
    assert [p.name for p in alvo.parent.iterdir()] == ["x.json"]


def test_escrita_que_falha_preserva_o_anterior(tmp_path, monkeypatch):
    alvo = tmp_path / "x.json"
    estado.salvar_json(alvo, {"a": 1})

    def quebra(*a):
        raise OSError("disco cheio")
    monkeypatch.setattr(estado.os, "replace", quebra)
    try:
        estado.salvar_json(alvo, {"a": 2})
    except OSError:
        pass
    assert json.loads(alvo.read_text(encoding="utf-8")) == {"a": 1}
    assert [p.name for p in tmp_path.iterdir()] == ["x.json"]


def test_corrompido_vira_copia_e_avisa(tmp_path, capsys):
    alvo = tmp_path / "x.json"
    alvo.write_text("{quebrado", encoding="utf-8")
    assert estado.ler_json(alvo, {}) == {}
    assert (tmp_path / "x.json.corrompido").read_text(encoding="utf-8") == "{quebrado"
    assert "corrompido" in capsys.readouterr().err


def test_tipo_errado_conta_como_corrompido(tmp_path):
    alvo = tmp_path / "x.json"
    alvo.write_text("[1]", encoding="utf-8")
    estado.atualizar_json(alvo, {}, lambda d: d.update(a=1))
    assert (tmp_path / "x.json.corrompido").read_text(encoding="utf-8") == "[1]"


def test_trava_nao_bloqueante(tmp_path):
    with estado.trava(tmp_path / "ciclo") as primeira:
        with estado.trava(tmp_path / "ciclo", esperar=False) as segunda:
            assert primeira and not segunda
    with estado.trava(tmp_path / "ciclo", esperar=False) as depois:
        assert depois


def test_trava_liberada_quando_o_processo_morre(tmp_path):
    codigo = (
        "import sys, time; sys.path.insert(0, sys.argv[1]); import estado\n"
        "with estado.trava(sys.argv[2]):\n"
        "    print('ok', flush=True); time.sleep(60)\n"
    )
    filho = subprocess.Popen([sys.executable, "-c", codigo, str(EXECUTION), str(tmp_path / "ciclo")],
                             stdout=subprocess.PIPE, text=True)
    try:
        assert filho.stdout.readline().strip() == "ok"
        with estado.trava(tmp_path / "ciclo", esperar=False) as minha:
            assert not minha
    finally:
        filho.kill()
        filho.wait()
    for _ in range(200):
        with estado.trava(tmp_path / "ciclo", esperar=False) as minha:
            if minha:
                return
        time.sleep(0.01)
    raise AssertionError("trava não foi liberada")


def test_dois_processos_no_mesmo_arquivo_sem_perda(tmp_path):
    codigo = (
        "import sys; sys.path.insert(0, sys.argv[1]); import estado\n"
        "for i in range(60):\n"
        "    estado.atualizar_json(sys.argv[2], {}, lambda d: d.__setitem__(f'{sys.argv[3]}-{i}', i))\n"
    )
    alvo = tmp_path / "pending.json"
    procs = [subprocess.Popen([sys.executable, "-c", codigo, str(EXECUTION), str(alvo), n]) for n in "ab"]
    assert [p.wait(timeout=60) for p in procs] == [0, 0]
    assert len(json.loads(alvo.read_text(encoding="utf-8"))) == 120
