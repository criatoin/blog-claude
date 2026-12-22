"""Configurações comuns: caminhos do projeto, fuso e categorias do WordPress."""
from pathlib import Path
from zoneinfo import ZoneInfo

RAIZ = Path(__file__).resolve().parent.parent
TMP = RAIZ / ".tmp"
FUSO = ZoneInfo("America/Sao_Paulo")

CATEGORY_NAMES = {
    23: "Música", 22: "Arte", 533: "Audiovisual", 540: "Literatura",
    384: "Educação", 11: "Diversão", 561: "Carnaval", 13: "Cultura",
    19: "Rolês", 10: "Comida", 12: "Eventos",
}
VALID_CATEGORY_IDS = set(CATEGORY_NAMES)
