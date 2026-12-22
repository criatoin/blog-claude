"""O repositório não pode ter chaves; o verificador detecta cada tipo sem mostrar o valor.

Os exemplos falsos são montados por concatenação para o próprio teste não ser acusado.
"""
import subprocess
import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "ferramentas"))

import checar_segredos as cs

FALSOS = {
    "chave do Coolify": "7|" + "a1B2" * 12,
    "token do GitHub": "gh" + "p_" + "a1B2" * 9,
    "chave do OpenRouter": "sk-" + "or-v1-" + "0f" * 32,
    "chave da OpenAI": "sk-" + "proj-" + "a1B2" * 12,
    "chave do Groq": "gs" + "k_" + "a1B2" * 13,
    "chave de API do Google": "AI" + "za" + "a" * 35,
    "client secret do Google": "GOC" + "SPX-" + "a1B2" * 7,
    "refresh token do Google": "1/" + "/0" + "a1B2" * 12,
    "token do Telegram": "123456789" + ":" + "a" * 35,
    "chave privada PEM": "-----BEGIN RSA " + "PRIVATE KEY-----",
}


def _repo(tmp_path, texto: str) -> Path:
    subprocess.run(["git", "init", "-q"], cwd=tmp_path, check=True)
    (tmp_path / "doc.md").write_text(texto, encoding="utf-8")
    subprocess.run(["git", "add", "doc.md"], cwd=tmp_path, check=True)
    return tmp_path


def test_repositorio_esta_limpo():
    assert cs.verificar() == []


def test_todos_os_padroes_tem_exemplo():
    assert set(FALSOS) == {tipo for tipo, _ in cs.PADROES}


@pytest.mark.parametrize("tipo", list(FALSOS))
def test_detecta_sem_mostrar_valor(tipo, tmp_path, capsys):
    raiz = _repo(tmp_path, f"linha um\nchave: {FALSOS[tipo]}\n")
    for argv in ([], ["--staged"]):
        assert cs.main(argv, raiz=raiz) == 1
        saida = capsys.readouterr().out
        assert f"doc.md:2: {tipo}" in saida
        assert FALSOS[tipo] not in saida


def test_binario_e_marcador_passam(tmp_path):
    assert cs.achar(b"\0" + FALSOS["token do GitHub"].encode()) == []
    raiz = _repo(tmp_path, "Authorization: Bearer <COOLIFY_API_KEY>\n")
    assert cs.main(["--staged"], raiz=raiz) == 0
