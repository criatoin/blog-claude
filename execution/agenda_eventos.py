"""
Extração de eventos gratuitos de um release e regras determinísticas da agenda.

A IA só lê o release e devolve fatos estruturados (extrair_eventos). Quem decide
o que entra é o código (filtrar): preço, cidade, política, data, regra de repetição.
O formato de `regra` espelha wordpress/agenda-maisblog/includes/Recorrencia.php
(dias da semana 1=segunda ... 7=domingo, igual ao esquema da IA).
"""
import hashlib
import json
import re
import unicodedata
from datetime import date, datetime

from llm_call import llm_call_json

CIDADES = {
    "americana": "americana",
    "santa barbara d oeste": "santa-barbara-doeste",
    "santa barbara doeste": "santa-barbara-doeste",
    "nova odessa": "nova-odessa",
}

CATEGORIAS = (
    "show", "teatro", "festa", "infantil", "gastronomia",
    "esporte", "cultura", "curso-oficina", "feira",
)

PALAVRAS_BLOQUEIO: tuple[str, ...] = (
    "prefeito", "prefeita", "vereador", "vereadora", "câmara municipal",
    "audiência pública", "sessão solene", "sessão ordinária", "posse",
    "ato público", "inauguração de obra", "pré-candidat", "partido político",
    "filiação partidária",
    "deputado", "deputada", "candidato", "candidata", "comício",
)

MAX_AVULSAS = 20
_HORA = re.compile(r"^([01]\d|2[0-3]):[0-5]\d$")


def _norm(s) -> str:
    s = unicodedata.normalize("NFKD", str(s or ""))
    s = "".join(c for c in s if not unicodedata.combining(c)).lower()
    s = re.sub(r"[^a-z0-9]+", " ", s)
    return s.strip()


def _bloqueio_re() -> re.Pattern:
    partes = []
    for p in PALAVRAS_BLOQUEIO:
        n = re.escape(_norm(p)).replace(r"\ ", " ")
        if p.endswith("candidat"):
            partes.append(rf"(?<![a-z0-9]){n}")
        else:
            partes.append(rf"(?<![a-z0-9]){n}(?:s|es)?(?![a-z0-9])")
    return re.compile("|".join(partes))


_BLOQUEIO = _bloqueio_re()


def _data(s) -> date | None:
    try:
        return datetime.strptime(str(s), "%Y-%m-%d").date()
    except (ValueError, TypeError):
        return None


def _mais_12_meses(d: date) -> date:
    try:
        return d.replace(year=d.year + 1)
    except ValueError:  # 29/02
        return d.replace(year=d.year + 1, day=28)


def _int(x) -> bool:
    return isinstance(x, int) and not isinstance(x, bool)


def _cidade_slug(c) -> str | None:
    c = re.sub(r"\s*[-/,–]\s*(?:sp|s\.p\.|são paulo|sao paulo)\s*$", "", str(c or ""), flags=re.I)
    return CIDADES.get(_norm(c))


_PAGO_RE = re.compile(r"(?<![a-z0-9])(?:pago|paga|pagos|pagas|valor|valores|inteira|meia entrada)(?![a-z0-9])")
_GRATIS_RE = re.compile(r"(?<![a-z0-9])(?:gratuito|gratuita|gratuitos|gratuitas|gratis|livre|entrada franca|franca)(?![a-z0-9])")
_NAO_INFO = {"", "nao informado", "none", "null"}


def _classe_preco(p) -> str:
    """'pago' | 'gratuito' | 'nao_informado' | 'ambiguo' | 'invalido' (lado seguro: recusa)."""
    if p is not None and not isinstance(p, str):
        return "invalido"
    n = _norm(p)
    if "r$" in str(p or "").lower() or _PAGO_RE.search(n):
        return "pago"
    if _GRATIS_RE.search(n):
        return "gratuito"
    if n in _NAO_INFO:
        return "nao_informado"
    if "ingresso" in n or re.search(r"\d", n):
        return "ambiguo"
    return "invalido"


def _hora(s) -> str:
    s = str(s or "").strip()
    return s if _HORA.match(s) else ""


def extrair_eventos(texto_release: str, fatos: dict) -> list[dict]:
    """Uma chamada de IA. Devolve a lista crua de eventos; [] se a IA falhar."""
    hoje = date.today().isoformat()
    system = (
        "Você extrai eventos de um release de imprensa para uma agenda cultural. "
        "Use SOMENTE fatos escritos no release. Nunca invente nada; campo ausente fica vazio. "
        f"Hoje é {hoje}; resolva datas relativas (ex.: 'nesta sexta (11)') para YYYY-MM-DD. "
        "Responda JSON: {\"eventos\": [ ... ]}. Cada evento tem: titulo, descricao (2 a 4 frases, "
        "só fatos), cidade, local_nome, local_rua, local_numero, local_bairro, "
        "preco ('gratuito'|'pago'|'nao_informado'), "
        f"categoria (uma de: {', '.join(CATEGORIAS)}), tema_ok (bool: é cultura, arte, lazer ou esporte), "
        "politico (bool: evento político, de governo ou partidário), motivo (texto curto), "
        "tipo ('unico'|'semanal'|'mensal'|'avulsas'), data, hora_inicio (HH:MM), "
        "hora_fim (HH:MM ou '' se ausente), dias (lista 1-7, 1=segunda), ordem (1-4 ou -1 para último), "
        "dia_semana (1-7), de, ate, datas (lista de {data, hora_inicio, hora_fim}). "
        "Datas em YYYY-MM-DD. Se não houver evento, devolva {\"eventos\": []}."
    )
    user = (
        f"FATOS JÁ EXTRAÍDOS:\n{json.dumps(fatos or {}, ensure_ascii=False)}\n\n"
        f"RELEASE:\n{texto_release}"
    )
    try:
        r = llm_call_json(system, user, max_tokens=4096)
    except Exception as e:  # IA indisponível não pode derrubar o pipeline
        print(f"[agenda_eventos] extração falhou: {e}")
        return []
    if isinstance(r, dict):
        r = r.get("eventos", [])
    return [e for e in r if isinstance(e, dict)] if isinstance(r, list) else []


def _regra(e: dict, hoje: date) -> tuple[dict | None, str]:
    """Monta a regra no formato do plugin. Devolve (regra, motivo_recusa)."""
    tipo = e.get("tipo")
    hi = _hora(e.get("hora_inicio"))
    hf = _hora(e.get("hora_fim"))

    if tipo == "avulsas":
        linhas = []
        datas = e.get("datas")
        for d in datas if isinstance(datas, list) else []:
            if not isinstance(d, dict):
                continue
            dd, dhi = _data(d.get("data")), _hora(d.get("hora_inicio")) or hi
            if dd is None or not dhi or dd < hoje:
                continue
            linhas.append({"data": dd.isoformat(), "hora_inicio": dhi,
                           "hora_fim": _hora(d.get("hora_fim")) or ("" if d.get("hora_fim") else hf)})
        if not linhas:
            return None, "nenhuma data futura com horário"
        if len(linhas) > MAX_AVULSAS:
            return None, f"mais de {MAX_AVULSAS} datas avulsas"
        linhas.sort(key=lambda x: x["data"])
        if _data(linhas[-1]["data"]) > _mais_12_meses(_data(linhas[0]["data"])):
            return None, "datas se estendem por mais de 12 meses"
        return {"tipo": "avulsas", "datas": linhas}, ""

    if not hi:
        return None, "sem hora de início"

    if tipo == "unico":
        d = _data(e.get("data"))
        if d is None:
            return None, "data inválida"
        if d < hoje:
            return None, "evento já passou"
        return {"tipo": "unico", "data": d.isoformat(), "hora_inicio": hi, "hora_fim": hf}, ""

    if tipo in ("semanal", "mensal"):
        de, ate = _data(e.get("de")), _data(e.get("ate"))
        if de is None or ate is None:
            return None, "série sem início ou fim definidos"
        if ate < hoje:
            return None, "série já terminou"
        de = max(de, hoje)
        if ate < de:
            return None, "série com datas inconsistentes"
        if ate > _mais_12_meses(de):
            return None, "série passa de 12 meses"
        base = {"tipo": tipo, "de": de.isoformat(), "ate": ate.isoformat(),
                "hora_inicio": hi, "hora_fim": hf}
        if tipo == "semanal":
            dias_raw = e.get("dias")
            dias = sorted({d for d in (dias_raw if isinstance(dias_raw, list) else []) if _int(d) and 1 <= d <= 7})
            if not dias:
                return None, "série semanal sem dias da semana"
            return {"tipo": "semanal", "dias": dias, **{k: base[k] for k in ("de", "ate", "hora_inicio", "hora_fim")}}, ""
        ordem, ds = e.get("ordem"), e.get("dia_semana")
        if not _int(ordem) or ordem not in (1, 2, 3, 4, -1) or not _int(ds) or not 1 <= ds <= 7:
            return None, "série mensal sem posição ou dia da semana"
        base.update({"ordem": ordem, "dia_semana": ds})
        return base, ""

    return None, "tipo de repetição desconhecido"


def filtrar(eventos: list[dict], hoje: date) -> tuple[list[dict], list[dict]]:
    """Aplica as regras. Devolve (aceitos, recusados)."""
    aceitos, recusados = [], []
    for e in eventos:
        try:
            ok, item = _avaliar(e, hoje)
        except Exception:  # dado inesperado da IA nunca derruba o lote
            ok, item = False, {**(e if isinstance(e, dict) else {}), "motivo_recusa": "dados inválidos da IA"}
        (aceitos if ok else recusados).append(item)
    return aceitos, recusados


def _avaliar(e: dict, hoje: date) -> tuple[bool, dict]:
    motivo = ""
    alertas: list[str] = []
    slug = _cidade_slug(e.get("cidade"))
    texto = _norm(f"{e.get('titulo', '')} {e.get('descricao', '')}")
    preco = _classe_preco(e.get("preco"))

    if slug is None:
        motivo = "cidade fora da área de cobertura"
    elif preco == "pago":
        motivo = "evento pago"
    elif preco == "ambiguo":
        motivo = "preço ambíguo"
    elif preco == "invalido":
        motivo = "preço não reconhecido"
    elif e.get("politico") is not False or e.get("tema_ok") is not True:
        motivo = "tema fora da linha editorial ou político"
    elif _BLOQUEIO.search(texto):
        motivo = "palavra de bloqueio (política ou governo)"
    elif not (str(e.get("local_nome") or "").strip() or str(e.get("local_rua") or "").strip()):
        motivo = "sem local informado"
    else:
        regra, motivo = _regra(e, hoje)

    if motivo:
        return False, {**e, "motivo_recusa": motivo}

    if preco != "gratuito":
        alertas.append("preço não informado")
    fins = [d.get("hora_fim", "") for d in regra["datas"]] if "datas" in regra else [regra.get("hora_fim", "")]
    if any(f == "" for f in fins):
        alertas.append("término não informado")

    categoria = e.get("categoria") if e.get("categoria") in CATEGORIAS else "cultura"
    return True, {**e, "cidade": slug, "categoria": categoria,
                  "regra": regra, "alertas": alertas}


def chave(email_id: str, evento: dict) -> str:
    """Chave estável de deduplicação: email + título normalizado + primeira data."""
    primeira = str(evento.get("data") or evento.get("de") or "")
    if not primeira:
        ds = evento.get("datas")
        datas = [str(d.get("data", "")) for d in (ds if isinstance(ds, list) else []) if isinstance(d, dict)]
        primeira = min([d for d in datas if d], default="")
    base = f"{email_id}|{_norm(evento.get('titulo'))}|{primeira}"
    return hashlib.sha1(base.encode("utf-8")).hexdigest()[:16]
