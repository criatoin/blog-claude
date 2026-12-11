"""
Extração de eventos gratuitos de um release e regras determinísticas da agenda.

A IA só lê o release e devolve fatos estruturados (extrair_eventos). Quem decide
o que entra é o código (filtrar): preço, cidade, política, data, regra de repetição.
O formato de `regra` espelha wordpress/agenda-maisblog/includes/Recorrencia.php
(dias da semana 1=segunda ... 7=domingo, igual ao esquema da IA).
"""
import calendar
import hashlib
import json
import os
import re
import unicodedata
from datetime import date, datetime
from html import escape as _html
from pathlib import Path

import telegram_notify
import wp_publish
from llm_call import llm_call_json

# Ancorados na raiz do projeto (o cron roda de outro diretorio que o bot).
PROCESSADOS_FILE = Path(__file__).resolve().parent.parent / ".tmp" / "agenda_processados.json"
TENTATIVAS_FILE = Path(__file__).resolve().parent.parent / ".tmp" / "agenda_tentativas.json"
MAX_TENTATIVAS = 3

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


_PAGO_RE = re.compile(r"(?<![a-z0-9])(?:pago|paga|pagos|pagas|inteira|meia entrada)(?![a-z0-9])")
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


def extrair_eventos(texto_release: str, fatos: dict) -> list[dict] | None:
    """Uma chamada de IA. Lista crua de eventos; [] se não há eventos; None se a IA falhou."""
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
        return None
    if isinstance(r, dict):
        r = r.get("eventos")
    if not isinstance(r, list):
        return None
    return [e for e in r if isinstance(e, dict)]


def _fim_plausivel(hi: str, hf: str) -> str:
    """Fim anterior ao início só é aceito se vira a noite (até 06:00); senão é erro provável da IA."""
    if hf == hi:  # fim igual ao início não é horário de término
        return ""
    return "" if hf and hf < hi and hf > "06:00" else hf


def _tem_ocorrencia(de: date, ate: date, dias=None, ordem=None, dia_semana=None) -> bool:
    """A série tem ao menos uma ocorrência entre de e ate (mesma lógica do Recorrencia.php)?"""
    d = de
    while d <= ate:
        wd = d.isoweekday()
        if dias is not None:
            if wd in dias:
                return True
        elif wd == dia_semana:
            ultimo = d.day + 7 > calendar.monthrange(d.year, d.month)[1]
            if (ordem == -1 and ultimo) or (ordem != -1 and (d.day - 1) // 7 + 1 == ordem):
                return True
        d = date.fromordinal(d.toordinal() + 1)
    return False


def _regra(e: dict, hoje: date) -> tuple[dict | None, str]:
    """Monta a regra no formato do plugin. Devolve (regra, motivo_recusa)."""
    tipo = e.get("tipo")
    hi = _hora(e.get("hora_inicio"))
    hf = _fim_plausivel(hi, _hora(e.get("hora_fim")))

    if tipo == "avulsas":
        linhas = []
        datas = e.get("datas")
        for d in datas if isinstance(datas, list) else []:
            if not isinstance(d, dict):
                continue
            dd, dhi = _data(d.get("data")), _hora(d.get("hora_inicio")) or hi
            if dd is None or not dhi or dd < hoje:
                continue
            dhf = _hora(d.get("hora_fim")) or ("" if d.get("hora_fim") else _hora(e.get("hora_fim")))
            linhas.append({"data": dd.isoformat(), "hora_inicio": dhi,
                           "hora_fim": _fim_plausivel(dhi, dhf)})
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
            if not _tem_ocorrencia(de, ate, dias=dias):
                return None, "série sem nenhuma data"
            return {"tipo": "semanal", "dias": dias, **{k: base[k] for k in ("de", "ate", "hora_inicio", "hora_fim")}}, ""
        ordem, ds = e.get("ordem"), e.get("dia_semana")
        if not _int(ordem) or ordem not in (1, 2, 3, 4, -1) or not _int(ds) or not 1 <= ds <= 7:
            return None, "série mensal sem posição ou dia da semana"
        if not _tem_ocorrencia(de, ate, ordem=ordem, dia_semana=ds):
            return None, "série sem nenhuma data"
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


# ---------------------------------------------------------------- orquestração

CIDADE_NOME = {
    "americana": "Americana",
    "santa-barbara-doeste": "Santa Bárbara d'Oeste",
    "nova-odessa": "Nova Odessa",
}
_DIA_CURTO = ["seg", "ter", "qua", "qui", "sex", "sáb", "dom"]
_DIA_LONGO = ["segunda", "terça", "quarta", "quinta", "sexta", "sábado", "domingo"]


def _categoria_nome(slug: str) -> str:
    return "Curso e oficina" if slug == "curso-oficina" else str(slug).capitalize()


def _h(s: str) -> str:
    """'22:00' -> '22h'; '09:30' -> '9h30'."""
    hh, mm = str(s).split(":")
    return f"{int(hh)}h" if mm == "00" else f"{int(hh)}h{mm}"


def _horas(inicio: str, fim: str) -> str:
    return f"{_h(inicio)} às {_h(fim)}" if fim else _h(inicio)


def _dm(iso: str) -> str:
    d = _data(iso)
    return d.strftime("%d/%m") if d else str(iso)


def _dia_data(iso: str) -> str:
    d = _data(iso)
    return f"{_DIA_CURTO[d.weekday()]} {d.strftime('%d/%m')}" if d else str(iso)


def _lista_dias(dias: list[int]) -> str:
    nomes = [_DIA_CURTO[d - 1] for d in dias]
    if len(dias) >= 3 and dias == list(range(dias[0], dias[-1] + 1)):
        return f"{nomes[0]} a {nomes[-1]}"
    if len(nomes) == 1:
        return nomes[0]
    return ", ".join(nomes[:-1]) + " e " + nomes[-1]


def _quando(regra: dict) -> str:
    """Texto legível em pt-BR montado por código (nunca pela IA)."""
    tipo = regra.get("tipo")
    if tipo == "unico":
        return f"{_dia_data(regra['data'])}, {_horas(regra['hora_inicio'], regra.get('hora_fim', ''))}"
    if tipo == "semanal":
        return (f"{_lista_dias(regra['dias'])}, "
                f"{_horas(regra['hora_inicio'], regra.get('hora_fim', ''))}, até {_dm(regra['ate'])}")
    if tipo == "mensal":
        ds, ordem = regra["dia_semana"], regra["ordem"]
        masc = ds >= 6
        pos = "último" if ordem == -1 and masc else "última" if ordem == -1 else f"{ordem}{'º' if masc else 'ª'}"
        return (f"{'todo' if masc else 'toda'} {pos} {_DIA_LONGO[ds - 1]}, "
                f"{_horas(regra['hora_inicio'], regra.get('hora_fim', ''))}, até {_dm(regra['ate'])}")
    if tipo == "avulsas":
        datas = regra["datas"]
        txt = "; ".join(f"{_dia_data(d['data'])}, {_horas(d['hora_inicio'], d.get('hora_fim', ''))}"
                        for d in datas[:3])
        resto = len(datas) - 3
        if resto > 0:
            txt += f" e mais {resto} {'data' if resto == 1 else 'datas'}"
        return txt
    return ""


def _onde(e: dict) -> str:
    nome = str(e.get("local_nome") or "").strip()
    rua = str(e.get("local_rua") or "").strip()
    num = str(e.get("local_numero") or "").strip()
    end = f"{rua} {num}".strip()
    return ", ".join(x for x in (nome, end) if x)


def _nome_local(e: dict) -> str:
    """O site exige local.nome; sem nome, usa o endereço (rua e número)."""
    nome = str(e.get("local_nome") or "").strip()
    if nome:
        return nome
    rua = str(e.get("local_rua") or "").strip()
    num = str(e.get("local_numero") or "").strip()
    return f"{rua}, {num}" if rua and num else rua


def _card_pendente(r: dict) -> bool:
    """Importação repetida de rascunho que nunca ganhou card (card falhou na rodada anterior)."""
    if r.get("status") != "draft" or r.get("id") is None:
        return False
    try:
        pend = telegram_notify._load_pending_agenda()
        return not any(isinstance(v, dict) and v.get("evento_id") == int(r["id"]) for v in pend.values())
    except (Exception, SystemExit):
        return False


def _ler_processados() -> list[str]:
    try:
        ids = json.loads(PROCESSADOS_FILE.read_text(encoding="utf-8"))
        return [str(i) for i in ids] if isinstance(ids, list) else []
    except (OSError, ValueError):
        return []


def _marcar_processado(email_id: str) -> None:
    ids = [i for i in _ler_processados() if i != email_id] + [email_id]
    PROCESSADOS_FILE.parent.mkdir(parents=True, exist_ok=True)
    tmp = PROCESSADOS_FILE.with_name(PROCESSADOS_FILE.name + ".tmp")
    tmp.write_text(json.dumps(ids[-500:], ensure_ascii=False), encoding="utf-8")
    os.replace(tmp, PROCESSADOS_FILE)


def _ler_tentativas() -> dict[str, int]:
    try:
        d = json.loads(TENTATIVAS_FILE.read_text(encoding="utf-8"))
        return ({str(k): int(v) for k, v in d.items() if _int(v)} if isinstance(d, dict) else {})
    except (OSError, ValueError):
        return {}


def _gravar_tentativas(d: dict[str, int]) -> None:
    TENTATIVAS_FILE.parent.mkdir(parents=True, exist_ok=True)
    tmp = TENTATIVAS_FILE.with_name(TENTATIVAS_FILE.name + ".tmp")
    tmp.write_text(json.dumps(dict(list(d.items())[-500:]), ensure_ascii=False), encoding="utf-8")
    os.replace(tmp, TENTATIVAS_FILE)


def _finalizar(email_id: str, assunto: str, out: dict) -> dict:
    """Sem erros: marca o email. Com erros: conta a tentativa; na 3a desiste e avisa."""
    tent = _ler_tentativas()
    if not out["erros"]:
        _marcar_processado(email_id)
        if tent.pop(email_id, None) is not None:
            _gravar_tentativas(tent)
        return out
    n = tent.get(email_id, 0) + 1
    if n < MAX_TENTATIVAS:
        tent[email_id] = n
        _gravar_tentativas(tent)
        return out
    tent.pop(email_id, None)
    _gravar_tentativas(tent)
    _marcar_processado(email_id)
    motivo = "; ".join(out["erros"])[:300]
    try:
        telegram_notify.cmd_send_text(
            f"⚠️ Agenda: desisti do release {_html(assunto)} depois de "
            f"{MAX_TENTATIVAS} tentativas ({_html(motivo)})")
    except (Exception, SystemExit) as e:
        print(f"[agenda_eventos] aviso de desistência falhou: {e}")
    out["desistiu"] = True
    return out


def _recusado_pelo_site(r: dict) -> bool:
    """4xx do site nunca vai dar certo numa nova tentativa, exceto 401/403 (credencial,
    problema de configuração) e 408/429, que são retentáveis."""
    s = r.get("status")
    return _int(s) and 400 <= s < 500 and s not in (401, 403, 408, 429)


def processar_release(email: dict, texto: str, fatos: dict, hoje: date,
                      capa, dry_run: bool = False) -> dict:
    """Release -> eventos gratuitos -> rascunhos na agenda + card de aprovação no Telegram.

    `capa` é chamada no máximo uma vez (só se houver aceito) e devolve o caminho da foto ou ''.
    Nunca levanta por falha de site/Telegram: problemas vão para `erros`.
    """
    email_id = str(email.get("id", "?"))
    assunto = email.get("subject", "")
    out = {"aceitos": 0, "cards": 0, "recusados": [], "erros": []}

    if not dry_run and email_id in _ler_processados():
        return {**out, "pulado": True}

    eventos = extrair_eventos(texto, fatos)
    if eventos is None:
        out = {**out, "erros": ["extração de eventos falhou"]}
        return out if dry_run else _finalizar(email_id, assunto, out)
    aceitos, recusados = filtrar(eventos, hoje)
    out["aceitos"] = len(aceitos)
    out["recusados"] = [{"titulo": r.get("titulo", ""), "motivo_recusa": r.get("motivo_recusa", "")}
                        for r in recusados]
    if dry_run:
        return out

    if aceitos:
        try:
            foto = capa() or ""
        except Exception as e:
            print(f"[agenda_eventos] capa falhou: {e}")
            foto = ""
        capa_id = None
        if foto:
            try:
                capa_id = wp_publish.upload_image(foto, title=aceitos[0].get("titulo", "")).get("media_id")
            except (Exception, SystemExit) as e:  # upload_image pode dar sys.exit
                out["erros"].append(f"upload da capa falhou: {e}")
            if capa_id is None and not out["erros"]:
                out["erros"].append("upload da capa sem media_id")

        for ev_ in aceitos:
            titulo = ev_.get("titulo", "")
            if not foto:
                try:
                    telegram_notify.cmd_send_text(
                        f"📷 Evento para a agenda sem foto: {_html(titulo)} "
                        f"(release: {_html(assunto)}). Para entrar, cadastre pelo painel.")
                except (Exception, SystemExit) as e:
                    out["erros"].append(f"aviso sem foto falhou ({titulo}): {e}")
                continue
            if capa_id is None:
                continue
            payload = {
                "titulo": titulo, "descricao": ev_.get("descricao", ""),
                "cidade": ev_["cidade"], "categoria": ev_["categoria"],
                "local": {"nome": _nome_local(ev_), "rua": ev_.get("local_rua", ""),
                          "numero": ev_.get("local_numero", ""), "bairro": ev_.get("local_bairro", "")},
                "regra": ev_["regra"], "capa_id": capa_id, "chave": chave(email_id, ev_),
                "fonte": f"{email.get('sender', '')} | {assunto}",
            }
            r = wp_publish.agenda_importar(payload)
            if not r.get("ok") and _recusado_pelo_site(r):
                motivo = f"site recusou: {r.get('message') or r.get('status')}"
                out["recusados"].append({"titulo": titulo, "motivo_recusa": motivo})
                out["aceitos"] -= 1
                try:
                    telegram_notify.cmd_send_text(
                        f"⚠️ Evento do release não entrou na agenda: {_html(titulo)} ({_html(motivo)})")
                except (Exception, SystemExit) as e:
                    out["erros"].append(f"aviso de recusa falhou ({titulo}): {e}")
                continue
            if not r.get("ok"):
                out["erros"].append(f"importar '{titulo}' falhou: {r.get('message', r.get('status'))}")
                continue
            if not r.get("novo") and not _card_pendente(r):
                continue
            alertas = list(ev_.get("alertas", []))
            if r.get("local_novo"):
                alertas.append("local novo cadastrado")
            try:
                c = telegram_notify.cmd_send_agenda({
                    "evento_id": r["id"], "titulo": titulo, "quando": _quando(ev_["regra"]),
                    "onde": _onde(ev_), "cidade_nome": CIDADE_NOME.get(ev_["cidade"], ev_["cidade"]),
                    "categoria_nome": _categoria_nome(ev_["categoria"]),
                    "edit_url": r.get("edit_url", ""), "preview_url": r.get("preview_url", ""),
                    "assunto_release": assunto, "alertas": alertas,
                }, foto=foto)
                if c.get("ok"):
                    out["cards"] += 1
                else:
                    out["erros"].append(f"card '{titulo}' falhou")
            except (Exception, SystemExit) as e:
                out["erros"].append(f"card '{titulo}' falhou: {e}")

    return _finalizar(email_id, assunto, out)
