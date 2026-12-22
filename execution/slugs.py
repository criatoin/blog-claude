"""Link (slug) curto para os posts novos."""
import re
import unicodedata

MAX_PALAVRAS = 6
MAX_CARACTERES = 60

_STOP = frozenset(
    "a o as os um uma uns umas de da do das dos d em no na nos nas para pra por pelo pela pelos pelas "
    "com e ou ao aos que se".split()
)
# Textos de exemplo/reserva que não podem virar link (comparados já normalizados)
_PLACEHOLDERS = frozenset({"slug-sem-acentos-com-hifens", "post-sem-slug"})


def _encurtar(texto) -> str:
    if not isinstance(texto, str):
        return ""
    sem_acento = unicodedata.normalize("NFKD", texto).encode("ascii", "ignore").decode().lower()
    palavras = re.findall(r"[a-z0-9]+", sem_acento)
    if "-".join(palavras) in _PLACEHOLDERS:
        return ""
    slug = ""
    for palavra in [p for p in palavras if p not in _STOP][:MAX_PALAVRAS]:
        novo = f"{slug}-{palavra}" if slug else palavra[:MAX_CARACTERES]
        if len(novo) > MAX_CARACTERES:
            break
        slug = novo
    return "" if slug.replace("-", "").isdigit() else slug


def slug_curto(sugestao, titulo="") -> str:
    """
    Link curto a partir da sugestão do modelo ou, se ela não servir, do título.
    Devolve "" quando nada se aproveita: aí o WordPress cria o link sozinho.
    """
    return _encurtar(sugestao) or _encurtar(titulo)
