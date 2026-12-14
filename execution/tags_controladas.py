"""
tags_controladas.py — Vocabulário fechado de tags do +blog (2026-12-14).

O modelo inventava tags a cada matéria e o site chegou a 1.252, quase todas com 1 post (páginas
fracas, que diluem SEO). Agora só passam as tags desta lista: as 4 cidades e ~30 temas.

Os NOMES são os já existentes no WordPress (consulta GET em 2026-12-14, ordenada por uso), para
reaproveitar a tag em vez de criar duplicata ("música" 60 posts, não "musica" 5). Tema sem tag
prévia no site usa o nome da lista do plano.

Uso: filtrar_tags(tags_do_llm, cidade, fatos) -> até 5 nomes, cidade primeiro.
"""

import re
import unicodedata

MAX_TAGS = 5

CIDADES = ["Americana", "Santa Bárbara d'Oeste", "Nova Odessa", "Sumaré"]

# Nome canônico do tema -> apelidos (já normalizados: sem acento, minúsculas) que o modelo costuma usar.
_TEMAS: dict[str, tuple[str, ...]] = {
    "show": ("shows", "show ao vivo", "show musical", "apresentacao musical"),
    "teatro": ("peca", "espetaculo", "teatro municipal", "teatro infantil"),
    "Exposição": ("exposicoes", "mostra", "exposicao de arte"),
    "cinema": ("filme", "filmes", "cineclube", "cine biblioteca", "cinesolar"),
    "oficina": ("oficinas", "oficina gratuita", "workshop"),
    "curso gratuito": ("curso", "cursos", "aulas gratuitas", "aula gratuita", "cursos gratuitos"),
    "festival": ("festival gastronomico", "festival de musica"),
    "feira": ("feira criativa", "feira de artesanato", "feirinha"),
    "música": ("musica", "musica ao vivo", "banda", "rock", "jazz", "samba", "sertanejo", "mpb", "hiphop", "rap"),
    "dança": ("danca", "ballet", "balé", "zumba"),
    "literatura": ("livros", "livro", "leitura", "clube de leitura", "sarau", "poesia", "contacao de historias"),
    "crianças": ("infantil", "criancas", "kids", "crianca", "familia", "dia das criancas", "sbo kids"),
    "gastronomia": ("comida", "comida de rua", "food truck", "culinaria", "cerveja", "restaurantes"),
    "Natal": ("natal solidario", "natal luz", "cantata de natal"),
    "carnaval": ("folia", "bloco de carnaval"),
    "festa junina": ("festa caipira", "arraial", "quermesse"),
    "consciência negra": ("consciencia negra", "novembro negro", "cultura negra", "dia da consciencia negra"),
    "circo": ("palhaco", "palhacos", "circense"),
    "stand-up": ("stand up", "standup", "comedia"),
    "museu": ("museus", "museu da imigracao"),
    "Biblioteca": ("biblioteca municipal", "biblioteca americana", "bibliotecas"),
    "parque": ("parques", "parque ecologico", "parque dos ipes", "parque urbano"),
    "esporte": ("esportes", "esporte e lazer", "lazer", "capoeira", "corrida"),
    "terceira idade": ("idosos", "melhor idade", "idoso", "60 mais"),
    "inscrições abertas": ("inscricoes abertas", "inscricoes", "inscricao", "inscricao aberta", "vagas"),
    "gratuito": ("gratis", "evento gratuito", "eventos gratuitos", "entrada gratuita", "entrada franca",
                 "atividades gratuitas", "evento gratis"),
    "solidariedade": ("evento solidario", "solidario", "campanha do agasalho", "doacao", "doacoes", "show solidario"),
    "cultura afro-brasileira": ("cultura afro", "afro-brasileira", "afrobrasileira", "cultura afrobrasileira",
                                "ameriafro", "maracatu"),
    "artesanato": ("artesanal", "feira de artesanato", "arte manual"),
    "meio ambiente": ("sustentabilidade", "ecologia", "natureza", "ambiental"),
}


def _norm(txt: str) -> str:
    """Minúsculas, sem acento, só letras/números/espaço/hífen."""
    sem = unicodedata.normalize("NFKD", txt or "")
    sem = "".join(c for c in sem if not unicodedata.combining(c)).lower()
    sem = sem.replace("’", "'")
    return re.sub(r"\s+", " ", re.sub(r"[^a-z0-9' -]", " ", sem)).strip()


def _chave_cidade(txt: str) -> str:
    return _norm(txt).replace("'", "").replace("-", " ")


_CIDADE_POR_CHAVE: dict[str, str] = {}
for _c in CIDADES:
    _CIDADE_POR_CHAVE[_chave_cidade(_c)] = _c
for _apelido, _c in {"sbo": CIDADES[1], "santa barbara": CIDADES[1], "santa barbara d oeste": CIDADES[1],
                     "santa barbara doeste": CIDADES[1], "santa barbara de oeste": CIDADES[1],
                     "santa barbara do oeste": CIDADES[1], "santa barbara oeste": CIDADES[1]}.items():
    _CIDADE_POR_CHAVE[_apelido] = _c

_TEMA_POR_CHAVE: dict[str, str] = {}
for _nome, _apelidos in _TEMAS.items():
    _TEMA_POR_CHAVE[_norm(_nome)] = _nome
    for _a in _apelidos:
        _TEMA_POR_CHAVE.setdefault(_norm(_a), _nome)

TAGS_PERMITIDAS: list[str] = CIDADES + list(_TEMAS)


def cidade_canonica(cidade: str) -> str:
    """Nome da cidade como existe no site, ou '' se não for uma das 4 (ou 'Santa Bárbara' etc.)."""
    return _CIDADE_POR_CHAVE.get(_chave_cidade(cidade), "")


def filtrar_tags(tags_llm: list[str] | None, cidade: str = "", fatos: dict | None = None) -> list[str]:
    """
    Tags finais do post: a cidade primeiro, depois os temas que o modelo sugeriu e que estão na lista
    (por nome ou apelido, sem acento/maiúsculas); o resto é descartado. "gratuito" entra se os fatos
    dizem gratuito=true. Sem repetição, no máximo MAX_TAGS.
    """
    fatos = fatos or {}
    saida: list[str] = []

    def _add(nome: str) -> None:
        if nome and nome not in saida:
            saida.append(nome)

    c = cidade_canonica(cidade) or cidade_canonica(fatos.get("cidade", ""))
    _add(c)
    for t in tags_llm or []:
        if not isinstance(t, str):
            continue
        ch = _norm(t)
        _add(_CIDADE_POR_CHAVE.get(ch.replace("'", "").replace("-", " "), "") or _TEMA_POR_CHAVE.get(ch, ""))
    if fatos.get("gratuito") is True:
        _add("gratuito")
    return saida[:MAX_TAGS]
