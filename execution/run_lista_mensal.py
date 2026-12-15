"""
run_lista_mensal.py — Lista mensal "O que fazer em <mês> em Americana e região" (rascunho no WP + card no Telegram).

Tudo por código, sem LLM: os dados vêm só do próprio site (rota agenda/v1/semana e matérias do pipeline
com evento no mês). Nada é inventado: campo desconhecido fica de fora da linha do item.

Fluxo:
  1. busca posts recentes (GET) e confere se a lista do mês já existe (idempotência);
  2. coleta a agenda do mês em janelas de 7 dias;
  3. coleta matérias (publicadas e rascunhos) com data no mês no bloco "Serviço";
  4. deduplica (mesmo evento na agenda e numa matéria vira 1 item);
  5. monta o HTML, cria o RASCUNHO (categoria Eventos 12) com SEO e avisa no Telegram.

Uso:
    python execution/run_lista_mensal.py [--mes 2027-01] [--dry-run]
Sem --mes: mês seguinte (fuso America/Sao_Paulo). Cron: dia 25, 9h.
"""
from __future__ import annotations

import argparse
import calendar
import html
import re
import sys
from dataclasses import dataclass, field
from datetime import date, datetime, timedelta
from pathlib import Path
from zoneinfo import ZoneInfo

from dotenv import load_dotenv

SCRIPT_DIR = Path(__file__).resolve().parent
PROJECT_DIR = SCRIPT_DIR.parent
sys.path.insert(0, str(SCRIPT_DIR))

load_dotenv(PROJECT_DIR / ".env")

import fact_check  # noqa: E402
import telegram_notify  # noqa: E402
import triagem  # noqa: E402
import wp_publish  # noqa: E402
from carrossel_agenda import DIA_NOME, MES_NOME, _data, _hora  # noqa: E402

FUSO = ZoneInfo("America/Sao_Paulo")
CATEGORIA_EVENTOS = 12
JANELA_MATERIAS_DIAS = 75     # matérias dos últimos 75 dias
JANELA_POSTS_DIAS = 120       # busca de posts (também usada na checagem de idempotência)
MIN_ITENS = 5                 # abaixo disso a lista é "fraca"
LIMITE_CARD = 3900
LIMITE_DESCRICAO_SEO = 155
LIMITE_TITULO_SEO = 60

telegram_notify.ALERTAS_FILE = PROJECT_DIR / ".tmp" / "alertas_enviados.json"

NOME_CIDADE = {
    "americana": "Americana",
    "santa barbara d oeste": "Santa Bárbara d'Oeste",
    "nova odessa": "Nova Odessa",
    "sumare": "Sumaré",
}
ORDEM_CIDADE = ["Americana", "Santa Bárbara d'Oeste", "Nova Odessa", "Sumaré"]


def _log(msg: str) -> None:
    print(f"[lista_mensal] {msg}", file=sys.stderr)


@dataclass
class Item:
    origem: str                       # "agenda" | "materia"
    titulo: str
    link: str
    datas: list[date]                 # datas dentro do mês, ordenadas
    hora: str = ""
    cidade: str = ""
    local: str = ""
    gratuito: bool | None = None
    preco: str = ""
    materia_link: str = ""            # matéria publicada sobre o mesmo evento (item da agenda)
    materia_titulo: str = ""
    evento_id: int | None = None
    # só para rascunhos
    edit_url: str = ""
    status: str = ""
    extras: dict = field(default_factory=dict)


# ── mês e janelas ─────────────────────────────────────────────────────────────

def hoje_sp() -> date:
    return datetime.now(FUSO).date()


def mes_alvo(hoje: date, mes_arg: str | None) -> tuple[int, int]:
    """(ano, mês) pedido em --mes AAAA-MM; sem argumento, o mês seguinte a `hoje`."""
    if mes_arg:
        m = re.fullmatch(r"(\d{4})-(\d{2})", mes_arg.strip())
        if not m or not 1 <= int(m.group(2)) <= 12:
            raise ValueError(f"--mes inválido: {mes_arg!r} (use AAAA-MM)")
        return int(m.group(1)), int(m.group(2))
    return (hoje.year + 1, 1) if hoje.month == 12 else (hoje.year, hoje.month + 1)


def janelas(ano: int, mes: int) -> list[tuple[date, date]]:
    """Janelas de 7 dias cobrindo o mês (1-7, 8-14, 15-21, 22-28, 29-fim)."""
    ultimo = calendar.monthrange(ano, mes)[1]
    return [(date(ano, mes, d), date(ano, mes, min(d + 6, ultimo))) for d in range(1, ultimo + 1, 7)]


# ── coleta: agenda ────────────────────────────────────────────────────────────

def _preco_agenda(valor) -> str:
    """Preço como veio da agenda; só número ganha o "R$" (mesma regra do plugin)."""
    p = str(valor or "").strip()
    return f"R$ {p}" if re.fullmatch(r"\d+(?:[.,]\d{1,2})?", p) else p


def coletar_agenda(ano: int, mes: int) -> dict:
    """Eventos da agenda no mês. Retorna {"ok", "itens", "cortado", "message"}."""
    eventos: dict[int, dict] = {}
    cortado = False
    for de, ate in janelas(ano, mes):
        dados = wp_publish.agenda_semana(de, ate)
        if not dados.get("ok"):
            return {"ok": False, "itens": [], "cortado": False,
                    "message": f"agenda {de:%d/%m} a {ate:%d/%m}: {dados.get('status')} {dados.get('message')}"}
        cortado = cortado or bool(dados.get("cortado"))
        for ev in dados.get("eventos") or []:
            try:
                eid = int(ev["evento_id"])
            except (KeyError, TypeError, ValueError):
                continue
            atual = eventos.setdefault(eid, {**ev, "ocorrencias": []})
            vistos = {o["inicio"] for o in atual["ocorrencias"]}
            atual["ocorrencias"] += [o for o in ev.get("ocorrencias") or [] if o["inicio"] not in vistos]

    itens: list[Item] = []
    for eid, ev in eventos.items():
        por_dia: dict[date, dict] = {}
        for oc in sorted(ev["ocorrencias"], key=lambda o: o["inicio"]):
            d = _data(oc["inicio"])
            if (d.year, d.month) == (ano, mes) and d not in por_dia:
                por_dia[d] = oc
        if not por_dia:
            continue
        datas = sorted(por_dia)
        primeira = por_dia[datas[0]]
        preco = "" if ev.get("gratuito") else _preco_agenda(ev.get("preco"))
        itens.append(Item(
            origem="agenda", titulo=html.unescape(ev.get("titulo", "")).strip(),
            link=ev.get("permalink", ""), datas=datas,
            hora=_hora(primeira["inicio"], primeira.get("fim")),
            cidade=html.unescape(ev.get("cidade", "")).strip(),
            local=html.unescape(ev.get("local_nome", "")).strip(),
            gratuito=True if ev.get("gratuito") else None, preco=preco, evento_id=eid,
        ))
    return {"ok": True, "itens": itens, "cortado": cortado, "message": ""}


# ── coleta: matérias do pipeline ──────────────────────────────────────────────

_RE_SERVICO = re.compile(r"<h2[^>]*>\s*Servi[çc]o\s*</h2>(.*?)(?=<h2|\Z)", re.I | re.S)
_RE_LI = re.compile(r"<li[^>]*>(.*?)</li>", re.I | re.S)
_RE_LOCAL = re.compile(r"^\s*(?:local|onde|endere[çc]o)\s*:\s*(.+)$", re.I)
_RE_ANO = re.compile(r"\b(20\d{2})\b")
_RE_FAIXA_HORA = re.compile(r"\d{1,2}\s?h(?:\d{2})?\s*(?:às|as|a|-|–|até)\s*\d{1,2}\s?h(?:\d{2})?", re.I)


def _resolver_data(dia: int, mes: int, ref: date, anos: set[int]) -> date | None:
    """Ano da data: o único ano explícito no texto; senão a 1ª ocorrência a partir de (ref - 30 dias)."""
    try:
        if len(anos) == 1:
            return date(next(iter(anos)), mes, dia)
        quando = date(ref.year, mes, dia)
        if quando < ref - timedelta(days=30):
            quando = date(ref.year + 1, mes, dia)
        return quando
    except ValueError:
        return None


def _fmt_hm(minutos: int) -> str:
    h, m = divmod(minutos, 60)
    return f"{h}h" if m == 0 else f"{h}h{m:02d}"


def _fmt_preco(centavos: int) -> str:
    reais, cent = divmod(centavos, 100)
    return f"R$ {reais}" if cent == 0 else f"R$ {reais},{cent:02d}"


def _dados_da_materia(post: dict, ano: int, mes: int) -> Item | None:
    """Item da matéria se alguma data do bloco Serviço cair no mês; sem bloco Serviço ou sem data no mês, None."""
    conteudo = post.get("content") or ""
    m = _RE_SERVICO.search(conteudo)
    if not m:       # sem bloco Serviço (ex.: roteiros e agendas de vários eventos) não há como ter certeza
        return None
    bloco = m.group(1)
    texto = fact_check.texto_limpo(bloco)
    try:
        ref = datetime.fromisoformat((post.get("date") or "")[:10]).date()
    except ValueError:
        ref = hoje_sp()
    anos = {int(a) for a in _RE_ANO.findall(texto)}
    ent = fact_check.extrair_entidades(texto)

    datas = set()
    for dia, mes_d in ent["datas"]:
        if not mes_d:
            continue
        d = _resolver_data(dia, mes_d, ref, anos)
        if d and (d.year, d.month) == (ano, mes):
            datas.add(d)
    if not datas:
        return None

    hora = ""
    horarios = sorted(ent["horarios"])
    if len(horarios) == 1:
        hora = _fmt_hm(horarios[0])
    elif len(horarios) == 2 and _RE_FAIXA_HORA.search(texto):
        hora = f"{_fmt_hm(horarios[0])} às {_fmt_hm(horarios[1])}"

    local = ""
    for li in _RE_LI.findall(bloco):
        achou = _RE_LOCAL.match(fact_check.texto_limpo(li))
        if achou:
            local = achou.group(1).strip().rstrip(".")
            break

    cidades = triagem.cidades_no_texto(f"{post.get('title', '')} {texto}")
    cidade = NOME_CIDADE.get(next(iter(cidades)), "") if len(cidades) == 1 else ""

    gratuito, preco = None, ""
    valores = sorted(ent["valores"])
    if ent["gratuito"] and not valores:
        gratuito = True
    elif len(valores) == 1 and not ent["gratuito"]:
        preco = _fmt_preco(valores[0])

    return Item(origem="materia", titulo=html.unescape(post.get("title", "")).strip(),
                link=post.get("link", ""), datas=sorted(datas), hora=hora, cidade=cidade, local=local,
                gratuito=gratuito, preco=preco, edit_url=post.get("edit_url", ""), status=post.get("status", ""))


def _eh_lista_mensal(titulo: str) -> bool:
    return triagem._basico(titulo).startswith("o que fazer em ") and " em americana e regiao" in triagem._basico(titulo)


def coletar_materias(posts: list[dict], ano: int, mes: int, hoje: date) -> list[Item]:
    corte = hoje - timedelta(days=JANELA_MATERIAS_DIAS)
    itens: list[Item] = []
    for p in posts:
        if p.get("status") not in ("publish", "draft", "future") or _eh_lista_mensal(p.get("title", "")):
            continue
        try:
            if datetime.fromisoformat((p.get("date") or "")[:10]).date() < corte:
                continue
        except ValueError:
            pass
        item = _dados_da_materia(p, ano, mes)
        if item:
            itens.append(item)
    return itens


# ── deduplicação ──────────────────────────────────────────────────────────────

_CIDADES_TOKENS = {t for forma in triagem._ALIAS_CIDADES for t in forma.split()}


def _tokens(titulo: str) -> set[str]:
    """Palavras que identificam o assunto: sem stopwords, cidades, meses e palavras curtas."""
    return {t for t in triagem._basico(titulo).split()
            if len(t) >= 4 and t not in triagem.STOPWORDS and t not in _CIDADES_TOKENS and t not in triagem._MESES}


def _mesmo_local(a: str, b: str) -> bool:
    x, y = triagem._basico(a), triagem._basico(b)
    return len(x) >= 8 and len(y) >= 8 and (x in y or y in x)


def _datas_cruzam(a: Item, b: Item) -> bool:
    """Data em comum. Matéria só traz as pontas de um período ("de 1º a 19"): vale o intervalo inteiro."""
    def cobre(x: Item, d: date) -> bool:
        return (min(x.datas) <= d <= max(x.datas)) if x.origem == "materia" else d in x.datas
    if a.origem == "materia" and b.origem == "materia":
        return min(a.datas) <= max(b.datas) and min(b.datas) <= max(a.datas)
    return any(cobre(a, d) for d in b.datas) or any(cobre(b, d) for d in a.datas)


def _mesmo_evento(a: Item, b: Item) -> bool:
    """
    Mesmo evento: data em comum E (assunto repetido pela triagem OU mesmo local com 2+ palavras de assunto
    em comum nos títulos). Na dúvida NÃO funde: item repetido a pessoa remove; "leia a matéria" errado engana.
    """
    if not _datas_cruzam(a, b):
        return False
    if triagem.assunto_repetido(a.titulo, {}, [{"title": b.titulo}]) is not None:
        return True
    return _mesmo_local(a.local, b.local) and len(_tokens(a.titulo) & _tokens(b.titulo)) >= 2


def deduplicar(agenda: list[Item], materias: list[Item]) -> dict:
    """
    Retorna {"itens": [...], "faltam": [rascunhos], "fundidas": n, "repetidas": n}.
    Matéria publicada igual a um evento da agenda vira citação no item da agenda; igual a outra matéria é descartada.
    Rascunho que repete algo já na lista não entra em "faltam".
    """
    itens = list(agenda)
    fundidas = repetidas = 0
    publicadas = [m for m in materias if m.status == "publish"]
    rascunhos = [m for m in materias if m.status != "publish"]

    novas: list[Item] = []
    for mat in publicadas:
        alvo = next((a for a in agenda if _mesmo_evento(mat, a)), None)
        if alvo is not None:
            fundidas += 1
            if not alvo.materia_link:
                alvo.materia_link, alvo.materia_titulo = mat.link, mat.titulo
            continue
        if any(_mesmo_evento(mat, n) for n in novas):
            repetidas += 1
            continue
        novas.append(mat)
    itens += novas

    faltam = [r for r in rascunhos if not any(_mesmo_evento(r, i) for i in itens)]
    unicos: list[Item] = []
    for r in faltam:
        if not any(_mesmo_evento(r, u) for u in unicos):
            unicos.append(r)
    return {"itens": itens, "faltam": unicos, "fundidas": fundidas, "repetidas": repetidas}


# ── HTML ──────────────────────────────────────────────────────────────────────

def _t(valor) -> str:
    """Escapa texto de nó HTML (apóstrofo e aspas ficam como estão)."""
    return html.escape(str(valor if valor is not None else ""), quote=False)


def _lista_pt(nomes: list[str]) -> str:
    return nomes[0] if len(nomes) == 1 else ", ".join(nomes[:-1]) + " e " + nomes[-1]


def _cidades_da_lista(itens: list[Item]) -> list[str]:
    presentes = {i.cidade for i in itens if i.cidade}
    return [c for c in ORDEM_CIDADE if c in presentes] + sorted(presentes - set(ORDEM_CIDADE))


def _quando(item: Item, mes: int) -> str:
    nome_mes = MES_NOME[mes - 1]
    d = item.datas
    if item.origem == "materia" and len(d) > 1:   # só as pontas do período são conhecidas
        txt = f"entre {d[0].day} e {d[-1].day} de {nome_mes}"
    elif len(d) == 1:
        txt = f"{DIA_NOME[d[0].weekday()]}, {d[0].day} de {nome_mes}"
    elif len(d) <= 3:
        txt = ", ".join(str(x.day) for x in d[:-1]) + f" e {d[-1].day} de {nome_mes}"
    else:
        txt = f"várias datas entre {d[0].day} e {d[-1].day} de {nome_mes}"
    return f"{txt}, {item.hora}" if item.hora else txt


def _linha_item(item: Item, mes: int) -> str:
    partes = [f"📅 {_t(_quando(item, mes))}"]
    onde = ", ".join(x for x in (item.local, item.cidade) if x)
    if onde:
        partes.append(f"📍 {_t(onde)}")
    if item.gratuito:
        partes.append("💲 grátis")
    elif item.preco:
        partes.append(f"💲 {_t(item.preco)}")
    if item.materia_link:
        partes.append(f'<a href="{html.escape(item.materia_link, quote=True)}">leia a matéria</a>')
    return " · ".join(partes)


def titulo_da_lista(mes: int, n: int) -> str:
    return f"O que fazer em {MES_NOME[mes - 1]} em Americana e região: {n} {'programação' if n == 1 else 'programações'}"


def montar_html(itens: list[Item], ano: int, mes: int, hoje: date) -> str:
    nome_mes = MES_NOME[mes - 1]
    ultimo = calendar.monthrange(ano, mes)[1]
    cidades = _cidades_da_lista(itens) or ["Americana e região"]
    n = len(itens)
    partes = [
        f"<p>Reunimos {n} {'programação' if n == 1 else 'programações'} de {nome_mes} em {_t(_lista_pt(cidades))}, "
        "com data, horário, local e se a entrada é grátis. A lista está em ordem de data, dividida por semana.</p>"
    ]
    por_semana: dict[int, list[Item]] = {}
    for it in itens:
        por_semana.setdefault((it.datas[0].day - 1) // 7, []).append(it)
    for sem in sorted(por_semana):
        ini, fim = sem * 7 + 1, min(sem * 7 + 7, ultimo)
        partes.append(f"<h2>De {ini} a {fim} de {nome_mes}</h2>")
        for it in sorted(por_semana[sem], key=lambda x: (x.datas[0], x.hora, x.titulo.casefold())):
            partes.append(f'<h3><a href="{html.escape(it.link, quote=True)}">{_t(it.titulo)}</a></h3>')
            partes.append(f"<p>{_linha_item(it, mes)}</p>")
    partes.append(
        f"<p><em>Programação conferida em {hoje.day} de {MES_NOME[hoje.month - 1]} de {hoje.year}. "
        "Sujeita a mudanças — confirme no link de cada evento.</em></p>"
    )
    return "\n".join(partes)


# ── SEO ───────────────────────────────────────────────────────────────────────

def dados_seo(mes: int, n: int) -> dict:
    nome = MES_NOME[mes - 1]
    titulo = f"O que fazer em {nome} em Americana • +blog"
    desc = (f"{n} {'programação' if n == 1 else 'programações'} para {nome} em Americana e região, "
            "com data, horário, local e se é grátis. Veja a lista e programe-se.")
    if len(desc) > LIMITE_DESCRICAO_SEO:
        desc = desc[:LIMITE_DESCRICAO_SEO - 1].rstrip() + "…"
    return {"title": titulo[:LIMITE_TITULO_SEO], "description": desc,
            "keyphrase": f"o que fazer em Americana em {nome}"}


# ── card do Telegram ──────────────────────────────────────────────────────────

def _e(v) -> str:
    return html.escape(str(v if v is not None else ""), quote=False)


def montar_card(mes: int, agenda_n: int, materias_n: int, fundidas: int, faltam: list[Item],
                edit_url: str, total: int, aviso_cortado: bool = False) -> str:
    nome = MES_NOME[mes - 1]
    linhas: list[str] = []
    if total < MIN_ITENS:
        linhas.append(f"⚠️ <b>Lista fraca: só {total} {'item' if total == 1 else 'itens'} (menos de {MIN_ITENS}).</b> "
                      "Complete com pesquisa antes de publicar.\n")
    linhas.append(f"📋 <b>Lista de {_e(nome)} pronta</b>: {total} {'item' if total == 1 else 'itens'} "
                  f"(agenda {agenda_n}, matérias {materias_n}).")
    if fundidas:
        linhas.append(f"{fundidas} {'matéria trata' if fundidas == 1 else 'matérias tratam'} de evento que já está na agenda "
                      "(contado uma vez, com link para a matéria).")
    if aviso_cortado:
        linhas.append("⚠️ A rota da agenda avisou que cortou a lista: pode haver eventos a mais no site.")
    if faltam:
        linhas.append(f"\n<b>Faltam publicar:</b> {len(faltam)} rascunho{'s' if len(faltam) != 1 else ''} com evento no mês:")
        rodape_extra = ""
        for k, r in enumerate(faltam):
            link = f' — <a href="{html.escape(r.edit_url, quote=True)}">editar</a>' if r.edit_url else ""
            linha = f"• {_e(r.titulo)}{link}"
            if sum(len(x) for x in linhas) + len(linha) > LIMITE_CARD - 400:
                rodape_extra = f"…e mais {len(faltam) - k}."
                break
            linhas.append(linha)
        if rodape_extra:
            linhas.append(rodape_extra)
    if edit_url:
        linhas.append(f'\nRevise e complete antes de publicar: <a href="{html.escape(edit_url, quote=True)}">abrir o rascunho</a>')
    return "\n".join(linhas)


# ── idempotência ──────────────────────────────────────────────────────────────

def lista_existente(posts: list[dict], mes: int) -> dict | None:
    """Rascunho/post que já é a lista deste mês (mesmo título-base, qualquer N)."""
    base = triagem._basico(f"O que fazer em {MES_NOME[mes - 1]} em Americana e região")
    for p in posts:
        if p.get("status") in ("publish", "draft", "future", "pending") and triagem._basico(p.get("title", "")).startswith(base):
            return p
    return None


# ── execução ──────────────────────────────────────────────────────────────────

def _alertar(chave: str, mensagem: str, dry_run: bool) -> None:
    if dry_run:
        print(f"[ALERTA] {mensagem}")
        return
    try:
        telegram_notify.cmd_send_alert(chave, mensagem)
    except Exception as e:  # noqa: BLE001
        _log(f"alerta não enviado: {e}")


def gerar(ano: int, mes: int, hoje: date, dry_run: bool = False) -> int:
    nome = MES_NOME[mes - 1]
    chave = f"lista-mensal-{ano}-{mes:02d}"
    try:
        posts = wp_publish.posts_com_conteudo(JANELA_POSTS_DIAS)
    except SystemExit:
        _alertar(chave, f"Lista de {nome}: não consegui consultar os posts do site.", dry_run)
        return 1
    except Exception as e:  # noqa: BLE001
        _alertar(chave, f"Lista de {nome}: falha ao consultar os posts ({str(e)[:200]}).", dry_run)
        return 1

    existente = lista_existente(posts, mes)
    if existente:
        link = existente.get("edit_url") or existente.get("link", "")
        texto = (f"ℹ️ A lista de {_e(nome)} já existe ({_e(existente.get('status'))}): "
                 f"{_e(existente.get('title'))}\n<a href=\"{html.escape(link, quote=True)}\">abrir</a>. Nada foi criado.")
        _log(f"já existe: {existente.get('title')} ({existente.get('status')})")
        if dry_run:
            print(texto)
        else:
            telegram_notify.cmd_send_text(texto)
        return 0

    ag = coletar_agenda(ano, mes)
    if not ag["ok"]:
        _alertar(chave, f"Lista de {nome} não gerada: {ag['message']}", dry_run)
        return 1

    materias = coletar_materias(posts, ano, mes, hoje)
    res = deduplicar(ag["itens"], materias)
    itens, faltam = res["itens"], res["faltam"]
    total = len(itens)
    agenda_n = len(ag["itens"])
    materias_n = total - agenda_n
    _log(f"{total} itens (agenda {agenda_n}, matérias {materias_n}, fundidas {res['fundidas']}, "
         f"repetidas {res['repetidas']}), rascunhos faltando {len(faltam)}")

    if total == 0:
        card = montar_card(mes, 0, 0, 0, faltam, "", 0, ag["cortado"]).replace("pronta", "NÃO criada (nada encontrado)")
        print(card) if dry_run else telegram_notify.cmd_send_text(card)
        return 0

    itens.sort(key=lambda x: (x.datas[0], x.hora, x.titulo.casefold()))
    titulo = titulo_da_lista(mes, total)
    corpo = montar_html(itens, ano, mes, hoje)

    if dry_run:
        card = montar_card(mes, agenda_n, materias_n, res["fundidas"], faltam, "(link de edição do rascunho)",
                           total, ag["cortado"])
        print(f"TÍTULO: {titulo}\nSEO: {dados_seo(mes, total)}\n\n{corpo}\n\n--- CARD ---\n{card}")
        print(f"\nCONTAGENS: total={total} agenda={agenda_n} materias={materias_n} fundidas={res['fundidas']} "
              f"repetidas={res['repetidas']} faltam_publicar={len(faltam)} cortado={ag['cortado']}")
        return 0

    try:
        criado = wp_publish.create_post(titulo, corpo, category_id=CATEGORIA_EVENTOS)
    except SystemExit:
        _alertar(chave, f"Lista de {nome}: o WordPress recusou a criação do rascunho.", dry_run)
        return 1
    seo = dados_seo(mes, total)
    try:
        wp_publish.set_seo(criado["post_id"], seo["title"], seo["description"], seo["keyphrase"])
    except (SystemExit, Exception) as e:  # noqa: BLE001 — o rascunho existe; SEO falho vira aviso no card
        _log(f"SEO não gravado: {e!r}")
        faltam_seo = "\n⚠️ O SEO não foi gravado: preencha título e descrição no editor."
    else:
        faltam_seo = ""
    card = montar_card(mes, agenda_n, materias_n, res["fundidas"], faltam, criado["edit_url"], total, ag["cortado"])
    telegram_notify.cmd_send_text(card + faltam_seo)
    return 0


def main(argv: list[str] | None = None, hoje: date | None = None) -> int:
    ap = argparse.ArgumentParser(description="Lista mensal de programações (rascunho + Telegram)")
    ap.add_argument("--mes", help="AAAA-MM (padrão: mês seguinte)")
    ap.add_argument("--dry-run", action="store_true", help="imprime em vez de criar o rascunho e avisar")
    args = ap.parse_args(argv)
    for fluxo in (sys.stdout, sys.stderr):   # Windows/cron: emojis e acentos sem UnicodeEncodeError
        if hasattr(fluxo, "reconfigure"):
            fluxo.reconfigure(encoding="utf-8")
    hoje = hoje or hoje_sp()
    try:
        ano, mes = mes_alvo(hoje, args.mes)
    except ValueError as e:
        print(f"Erro: {e}", file=sys.stderr)
        return 2
    return gerar(ano, mes, hoje, args.dry_run)


if __name__ == "__main__":
    sys.exit(main())
