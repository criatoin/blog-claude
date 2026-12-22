"""Estado dos cards do Telegram que aguardam resposta (.tmp/). Toda alteração passa pela trava."""
import estado
from config import TMP

PENDING_FILE = TMP / "pending_approvals.json"
PENDING_PAUTAS_FILE = TMP / "pending_pautas.json"
PENDING_IMAGES_FILE = TMP / "pending_images.json"
PENDING_AGENDA_FILE = TMP / "pending_agenda.json"
ALERTAS_FILE = TMP / "alertas_enviados.json"


def _load_pending() -> dict:
    return estado.ler_json(PENDING_FILE, {})


def _atualizar_pending(funcao) -> dict:
    return estado.atualizar_json(PENDING_FILE, {}, funcao)


def _load_pending_pautas() -> dict:
    return estado.ler_json(PENDING_PAUTAS_FILE, {})


def _atualizar_pending_pautas(funcao) -> dict:
    return estado.atualizar_json(PENDING_PAUTAS_FILE, {}, funcao)


def _completar_estado_imagens(data: dict) -> dict:
    data.setdefault("cards", {})
    data.setdefault("awaiting", None)
    return data


def _load_pending_images() -> dict:
    return _completar_estado_imagens(estado.ler_json(PENDING_IMAGES_FILE, {}))


def _atualizar_pending_images(funcao) -> dict:
    return estado.atualizar_json(PENDING_IMAGES_FILE, {},
                                 lambda d: funcao(_completar_estado_imagens(d)))


def _load_pending_agenda() -> dict:
    return estado.ler_json(PENDING_AGENDA_FILE, {})


def _atualizar_pending_agenda(funcao) -> dict:
    return estado.atualizar_json(PENDING_AGENDA_FILE, {}, funcao)
