"""
estado.py — Arquivos JSON de estado (.tmp/): leitura tolerante, escrita atômica e trava entre processos.

O bot, o cron e os scripts filhos gravam nos mesmos arquivos. Toda alteração deve passar por
atualizar_json(), que lê, altera e grava dentro de uma trava. Não faça chamadas de rede dentro dela.
"""
import copy
import json
import os
import shutil
import sys
import tempfile
import time
from contextlib import contextmanager
from pathlib import Path

if os.name == "nt":
    import msvcrt
else:
    import fcntl

# No Windows, ler/substituir um arquivo aberto por outro processo falha por instantes.
_TENTATIVAS_WINDOWS = 100
_PAUSA = 0.01


def _insistir(funcao):
    for _ in range(_TENTATIVAS_WINDOWS - 1):
        try:
            return funcao()
        except PermissionError:
            time.sleep(_PAUSA)
    return funcao()


def ler_json(caminho, padrao):
    """
    Conteúdo do JSON em `caminho`, ou uma cópia de `padrao` se o arquivo não existir.
    Arquivo corrompido (ou de outro tipo que o padrão): copia para <nome>.corrompido,
    avisa no stderr e devolve o padrão.
    """
    caminho = Path(caminho)
    try:
        bruto = _insistir(caminho.read_bytes)
    except FileNotFoundError:
        return copy.deepcopy(padrao)
    try:
        dados = json.loads(bruto.decode("utf-8-sig"))
        if padrao is not None and not isinstance(dados, type(padrao)):
            raise ValueError(f"esperava {type(padrao).__name__}, veio {type(dados).__name__}")
        return dados
    except ValueError as e:  # inclui JSONDecodeError e UnicodeDecodeError
        copia = caminho.with_name(caminho.name + ".corrompido")
        shutil.copyfile(caminho, copia)
        print(f"[estado] AVISO: {caminho.name} corrompido ({e}). Cópia em {copia.name}; usando o padrão.",
              file=sys.stderr)
        return copy.deepcopy(padrao)


def salvar_json(caminho, dados, indent: int | None = 2) -> None:
    """Grava por arquivo temporário + os.replace: quem lê nunca vê o arquivo pela metade."""
    caminho = Path(caminho)
    caminho.parent.mkdir(parents=True, exist_ok=True)
    texto = json.dumps(dados, ensure_ascii=False, indent=indent)
    fd, temporario = tempfile.mkstemp(dir=caminho.parent, prefix=caminho.name + ".", suffix=".tmp")
    try:
        with os.fdopen(fd, "w", encoding="utf-8") as f:
            f.write(texto)
        os.chmod(temporario, 0o644)  # mkstemp cria 0600; mantém a permissão de antes
        _insistir(lambda: os.replace(temporario, caminho))
    finally:
        if os.path.exists(temporario):
            os.unlink(temporario)


def _tentar_travar(fd: int) -> bool:
    try:
        if os.name == "nt":
            os.lseek(fd, 0, os.SEEK_SET)
            msvcrt.locking(fd, msvcrt.LK_NBLCK, 1)
        else:
            fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except OSError:
        return False
    return True


def _destravar(fd: int) -> None:
    if os.name == "nt":
        os.lseek(fd, 0, os.SEEK_SET)
        msvcrt.locking(fd, msvcrt.LK_UNLCK, 1)
    else:
        fcntl.flock(fd, fcntl.LOCK_UN)


@contextmanager
def trava(caminho, esperar: bool = True):
    """
    Trava entre processos sobre <caminho>.lock. Entrega True se travou; com esperar=False,
    entrega False quando outro processo está com ela. O sistema libera se o processo morrer.
    Não é reentrante.
    """
    caminho = Path(caminho)
    caminho.parent.mkdir(parents=True, exist_ok=True)
    fd = os.open(caminho.with_name(caminho.name + ".lock"), os.O_RDWR | os.O_CREAT, 0o644)
    travou = False
    try:
        travou = _tentar_travar(fd)
        while not travou and esperar:
            time.sleep(_PAUSA)
            travou = _tentar_travar(fd)
        yield travou
    finally:
        if travou:
            _destravar(fd)
        os.close(fd)


def atualizar_json(caminho, padrao, funcao, indent: int | None = 2):
    """
    Lê, altera e grava dentro da trava. `funcao(dados)` altera `dados` no lugar
    (o retorno dela é ignorado). Devolve os dados gravados.
    """
    with trava(caminho):
        dados = ler_json(caminho, padrao)
        funcao(dados)
        salvar_json(caminho, dados, indent=indent)
    return dados
