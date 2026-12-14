"""
triagem.py — Funções puras de triagem do pipeline de releases (sem rede, sem LLM).

  evento_passado(release_text, fatos, hoje)        -> bool   (o evento já aconteceu?)
  assunto_repetido(titulo, fatos, recentes)        -> dict|None (post parecido já existente)
  prioridade(avaliacao)                            -> "alta" | "media" | "baixa"
  faixa_verde(...)                                 -> (bool, [motivos])  (modo sombra: "eu publicaria?")

Tudo é conservador: na dúvida, NÃO descarta (evento_passado False, assunto_repetido None).
"""

import html
import re
import unicodedata
from datetime import date, timedelta
from difflib import SequenceMatcher


# ─── Normalização ──────────

CIDADES_REGIAO = ("americana", "santa barbara d oeste", "nova odessa", "sumare")
# formas de escrever as cidades (já normalizadas) -> nome canônico
_ALIAS_CIDADES = {
    "americana": "americana",
    "santa barbara d oeste": "santa barbara d oeste",
    "santa barbara doeste": "santa barbara d oeste",
    "santa barbara": "santa barbara d oeste",
    "s barbara": "santa barbara d oeste",
    "sta barbara": "santa barbara d oeste",
    "sbo": "santa barbara d oeste",
    "nova odessa": "nova odessa",
    "sumare": "sumare",
}
_FORMAS_CIDADE = sorted(_ALIAS_CIDADES, key=len, reverse=True)  # mais longas primeiro

STOPWORDS = frozenset(
    "a o as os um uma uns umas de da do das dos em no na nos nas e ou para pra por com ao aos "
    "que se sua seu suas seus ate sobre entre mais mas ja sera serao tem vai vao".split()
)

LIMIAR_TITULO = 0.72
_MESES = frozenset("janeiro fevereiro marco abril maio junho julho agosto setembro outubro novembro dezembro".split())


def _meses_no_titulo(titulo: str) -> set[str]:
    return set(_basico(titulo).split()) & _MESES


def _sem_acento(texto: str) -> str:
    return "".join(c for c in unicodedata.normalize("NFKD", texto or "") if not unicodedata.combining(c))


def _basico(texto: str) -> str:
    """Minúsculas, sem acento, sem pontuação (apóstrofo vira espaço), espaços colapsados."""
    t = _sem_acento(html.unescape(texto or "")).lower()
    t = re.sub(r"[^a-z0-9]+", " ", t)
    return re.sub(r"\s+", " ", t).strip()


def normalizar_cidade(cidade: str) -> str:
    """Nome canônico da cidade (ex.: 'Santa Bárbara d'Oeste' -> 'santa barbara d oeste'), ou '' se desconhecida."""
    b = _basico(cidade)
    return _ALIAS_CIDADES.get(b, "")


def cidades_no_texto(texto: str) -> set[str]:
    """Cidades da região citadas no texto (nomes canônicos)."""
    b = f" {_basico(texto)} "
    achadas = set()
    for forma in _FORMAS_CIDADE:
        if f" {forma} " in b:
            achadas.add(_ALIAS_CIDADES[forma])
            b = b.replace(f" {forma} ", " ")  # evita 'santa barbara' dentro de 'santa barbara d oeste' contar 2x
    return achadas


def normalizar_titulo(titulo: str) -> str:
    """Normaliza para comparar assuntos: sem acento/pontuação/stopwords/nomes de cidade da região."""
    b = f" {_basico(titulo)} "
    for forma in _FORMAS_CIDADE:
        b = b.replace(f" {forma} ", " ")
    return " ".join(p for p in b.split() if p not in STOPWORDS)


# ─── 2a. Evento já passou ──────────

_CONTINUIDADE = ("ate", "a partir de", "inscricoes", "inscricao", "em cartaz", "temporada")


def _tem_continuidade(texto: str) -> bool:
    b = f" {_basico(texto)} "
    return any(f" {m} " in b for m in _CONTINUIDADE)


def evento_passado(release_text: str, fatos: dict, hoje: date, referencia: date | None = None) -> bool:
    """
    True só quando TODAS as datas (dia+mês) do evento são anteriores a `hoje` e nada indica
    continuidade (até, a partir de, inscrições, em cartaz, temporada). Sem data, em dúvida → False.
    Fonte das datas: fatos["data"] + fatos["periodo"]; se vazio, o texto do release.
    `referencia` (opcional): data em que o texto foi escrito (ex.: criação de um rascunho antigo). Com ela o ano
    de cada data é a primeira ocorrência a partir de (referencia - 30 dias); sem ela vale a regra da virada de ano.
    """
    import fact_check as _fc   # import tardio: módulo pesado e substituído por falsos em alguns testes

    fatos = fatos or {}
    base = f"{fatos.get('data') or ''} {fatos.get('periodo') or ''}".strip()
    texto = base or (release_text or "")
    if not texto.strip():
        return False
    if _tem_continuidade(texto):
        return False

    texto = _fc.texto_limpo(texto)
    # ano explícito maior que o atual: o evento é futuro
    anos = [int(a) for a in re.findall(r"\b(20\d{2})\b", texto)]
    if any(a > (referencia or hoje).year for a in anos):
        return False

    datas = [(d, m) for d, m in _fc.extrair_entidades(texto)["datas"] if m]
    if not datas:
        return False

    for dia, mes in datas:
        try:
            if referencia is not None:
                quando = date(referencia.year, mes, dia)
                if quando < referencia - timedelta(days=30):
                    quando = date(referencia.year + 1, mes, dia)
            else:
                ano = hoje.year
                if hoje.month - mes >= 10:   # virada dez→jan: mês muito "atrás" é do ano seguinte
                    ano += 1
                quando = date(ano, mes, dia)
        except ValueError:
            return False   # data impossível (31/02): não arrisca
        if quando >= hoje:
            return False
    return True


# ─── 2b. Assunto repetido ──────────

def _projeto_valido(projeto_norm: str) -> bool:
    return len(projeto_norm.split()) >= 2 or len(projeto_norm) >= 8


def assunto_repetido(titulo: str, fatos: dict, recentes: list[dict]) -> dict | None:
    """
    Procura nos posts recentes (draft/publish/future) um assunto igual.
    Repetido se: similaridade (SequenceMatcher) dos títulos normalizados >= 0,72
    OU o `fatos["projeto"]` (não vazio) está contido no título recente E é a mesma cidade.
    Retorna o post parecido (o mais similar) ou None.
    """
    fatos = fatos or {}
    alvo = normalizar_titulo(titulo)
    projeto = normalizar_titulo(fatos.get("projeto", ""))
    cidade = normalizar_cidade(fatos.get("cidade", ""))
    cidades_alvo = cidades_no_texto(titulo) or ({cidade} if cidade else set())
    melhor, melhor_nota = None, 0.0

    for post in recentes or []:
        titulo_rec = post.get("title") or ""
        rec = normalizar_titulo(titulo_rec)
        if not rec:
            continue
        # mesmo texto em cidades diferentes (ex.: Caravana de Natal em SBO x Americana) são assuntos distintos
        cidades_rec = cidades_no_texto(titulo_rec)
        if cidades_alvo and cidades_rec and not (cidades_alvo & cidades_rec):
            continue
        # edições de meses diferentes (ex.: "agenda de outubro" x "agenda de novembro") não são repetição
        meses_alvo, meses_rec = _meses_no_titulo(titulo), _meses_no_titulo(titulo_rec)
        if meses_alvo and meses_rec and meses_alvo != meses_rec:
            continue
        nota = SequenceMatcher(None, alvo, rec).ratio() if alvo else 0.0
        bate = nota >= LIMIAR_TITULO
        if not bate and _projeto_valido(projeto) and projeto in rec and cidade:
            bate = cidade in cidades_no_texto(titulo_rec)
            nota = max(nota, LIMIAR_TITULO)
        if bate and nota > melhor_nota:
            melhor, melhor_nota = post, nota
    return melhor


# ─── 2c. Prioridade ──────────

_PESOS = (("relevancia_editorial", 0.35), ("potencial_google", 0.25),
          ("potencial_instagram", 0.20), ("urgencia", 0.20))


def _num(valor) -> float:
    try:
        return float(valor)
    except (TypeError, ValueError):
        return 0.0


def prioridade(avaliacao: dict) -> str:
    """'alta' (média ponderada >= 7), 'media' (>= 4,5) ou 'baixa'. Ausente/não numérico = 0."""
    avaliacao = avaliacao or {}
    nota = sum(_num(avaliacao.get(campo)) * peso for campo, peso in _PESOS)
    if nota >= 7:
        return "alta"
    if nota >= 4.5:
        return "media"
    return "baixa"


# ─── 3. Faixa verde (modo sombra) ──────────

_RE_EMAIL = re.compile(r"[\w.+\-']+@[\w\-]+(?:\.[\w\-]+)+")


def normalizar_remetente(remetente: str) -> str:
    """'Prefeitura <Imprensa@Exemplo.gov.br>' -> 'imprensa@exemplo.gov.br' (ou texto minúsculo se não houver e-mail)."""
    m = _RE_EMAIL.search(remetente or "")
    return (m.group(0) if m else (remetente or "")).strip().lower()


def remetentes_com_publicacao(historico: list[dict]) -> set[str]:
    """Remetentes com >= 1 decisao_humana 'publish' anterior (cruza post_id → remetente via rascunho_criado)."""
    por_post = {}
    for ev in historico or []:
        if ev.get("evento") == "rascunho_criado" and ev.get("post_id") is not None:
            por_post[str(ev["post_id"])] = normalizar_remetente(ev.get("remetente", ""))
    publicados = set()
    for ev in historico or []:
        if ev.get("evento") == "decisao_humana" and ev.get("acao") == "publish":
            rem = por_post.get(str(ev.get("post_id")))
            if rem:
                publicados.add(rem)
    return publicados


def faixa_verde(checagem: dict, tem_capa: bool, cidade: str, evento_passou: bool,
                modo_agenda: bool, remetente: str, historico: list[dict]) -> tuple[bool, list[str]]:
    """
    Modo sombra: "eu publicaria sem revisar?". Retorna (True/False, motivos que impediram).
    Critérios (todos): checagem aprovada e sem alertas; tem capa; cidade da região; evento não passou;
    não é modo agenda; remetente já teve ao menos um post publicado por humano.
    """
    checagem = checagem or {}
    motivos: list[str] = []
    if checagem.get("status") != "aprovado":
        motivos.append(f"checagem {checagem.get('status') or 'não rodou'}")
    elif checagem.get("alertas"):
        motivos.append(f"{len(checagem['alertas'])} alerta(s) na checagem")
    if not tem_capa:
        motivos.append("sem capa")
    if normalizar_cidade(cidade) not in CIDADES_REGIAO:
        motivos.append("cidade fora da região")
    if evento_passou:
        motivos.append("evento já passou")
    if modo_agenda:
        motivos.append("release de agenda")
    if normalizar_remetente(remetente) not in remetentes_com_publicacao(historico):
        motivos.append("remetente sem histórico de publicação")
    return (not motivos), motivos
