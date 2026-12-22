"""Procura chaves e tokens no que está versionado (ou em stage).

Uso:
    python ferramentas/checar_segredos.py            # arquivos versionados (git ls-files)
    python ferramentas/checar_segredos.py --staged   # conteúdo em stage (pre-commit)

Mostra arquivo, linha e tipo. NUNCA mostra o valor. Sai com 1 se achar algo.
"""
import argparse
import re
import subprocess
import sys
from pathlib import Path

RAIZ = Path(__file__).resolve().parent.parent

PADROES = [
    ("chave do Coolify", r"(?<![A-Za-z0-9])\d+\|[A-Za-z0-9]{40,}"),
    ("token do GitHub", r"ghp_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{40,}"),
    ("chave do OpenRouter", r"(?<![A-Za-z0-9_-])sk-or-[A-Za-z0-9_-]{32,}"),
    ("chave da OpenAI", r"(?<![A-Za-z0-9_-])sk-(?!or-)[A-Za-z0-9_-]{32,}"),
    ("chave do Groq", r"(?<![A-Za-z0-9])gsk_[A-Za-z0-9]{40,}"),
    ("chave de API do Google", r"AIza[A-Za-z0-9_-]{35}"),
    ("client secret do Google", r"GOCSPX-[A-Za-z0-9_-]{20,}"),
    ("refresh token do Google", r"(?<![A-Za-z0-9])1//0[A-Za-z0-9_-]{30,}"),
    ("token do Telegram", r"(?<!\d)\d{8,10}:[A-Za-z0-9_-]{35}"),
    ("chave privada PEM", r"-----BEGIN (?:[A-Z0-9]+ )*PRIVATE KEY-----"),
]
_COMPILADOS = [(tipo, re.compile(padrao)) for tipo, padrao in PADROES]


def achar(conteudo: bytes) -> list[tuple[int, str]]:
    """Lista (linha, tipo) dos segredos no conteúdo. Binário é ignorado."""
    if b"\0" in conteudo:
        return []
    achados = []
    texto = conteudo.decode("utf-8", errors="replace")
    for numero, linha in enumerate(texto.split("\n"), 1):
        achados += [(numero, tipo) for tipo, padrao in _COMPILADOS if padrao.search(linha)]
    return achados


def _git(raiz: Path, *args: str) -> bytes:
    return subprocess.run(["git", *args], cwd=raiz, capture_output=True, check=True).stdout


def verificar(raiz: Path = RAIZ, staged: bool = False) -> list[tuple[str, int, str]]:
    """Lista (arquivo, linha, tipo) do repositório em `raiz`."""
    if staged:
        lista = _git(raiz, "diff", "--cached", "--name-only", "--diff-filter=ACMRT", "-z")
    else:
        lista = _git(raiz, "ls-files", "-z")
    achados = []
    for nome in filter(None, lista.decode("utf-8", errors="surrogateescape").split("\0")):
        if staged:
            conteudo = _git(raiz, "show", f":{nome}")
        else:
            arquivo = raiz / nome
            if not arquivo.is_file():
                continue
            conteudo = arquivo.read_bytes()
        achados += [(nome, linha, tipo) for linha, tipo in achar(conteudo)]
    return achados


def main(argv: list[str] | None = None, raiz: Path = RAIZ) -> int:
    parser = argparse.ArgumentParser(description="Procura segredos no repositório.")
    parser.add_argument("--staged", action="store_true", help="verifica só o conteúdo em stage")
    args = parser.parse_args(argv)

    achados = verificar(raiz, args.staged)
    for nome, linha, tipo in achados:
        print(f"{nome}:{linha}: {tipo}")
    if achados:
        print(f"{len(achados)} possível(is) segredo(s). Troque por um marcador antes de versionar.")
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
