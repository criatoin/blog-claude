"""Execução dos scripts do projeto em subprocesso: mesmo interpretador, UTF-8 e cwd na raiz."""
import json
import subprocess
import sys
from pathlib import Path

from config import RAIZ

TEMPO_LIMITE = 600  # segundos


def rodar(args: list[str], capture: bool = True, timeout: float = TEMPO_LIMITE) -> subprocess.CompletedProcess:
    """
    Executa um script Python e retorna o CompletedProcess.
    Estourou o tempo limite: devolve returncode 124 e o motivo no stderr, sem levantar exceção.
    """
    comando = [sys.executable] + args
    try:
        return subprocess.run(
            comando,
            capture_output=capture,
            text=True,
            encoding="utf-8",
            errors="replace",
            cwd=str(RAIZ),
            timeout=timeout,
        )
    except subprocess.TimeoutExpired:
        motivo = f"Tempo limite de {timeout}s estourado em {Path(args[0]).name}"
        print(f"[processos] {motivo}", file=sys.stderr)
        return subprocess.CompletedProcess(comando, 124, "", motivo)


def rodar_json(args: list[str], rotulo: str, executor=None) -> dict | list | None:
    """Executa o script e lê o stdout como JSON. Devolve None em caso de erro."""
    result = (executor or rodar)(args)
    nome = Path(args[0]).name
    if result.returncode != 0:
        print(f"[{rotulo}] Erro em {nome}:\n{result.stderr}", file=sys.stderr)
        return None
    try:
        return json.loads(result.stdout)
    except json.JSONDecodeError as e:
        print(f"[{rotulo}] JSON inválido de {nome}: {e}\nSaída: {result.stdout[:500]}", file=sys.stderr)
        return None
