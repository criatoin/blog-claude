"""
Carrossel semanal da agenda (Instagram) — organização dos slides e legenda.

Recebe o JSON da rota `agenda/v1/semana` do plugin e devolve a estrutura de
slides (dataclasses) e a legenda. O desenho (Pillow) fica em carrossel_desenho.py.

Regras: docs/superpowers/specs/2026-12-14-carrossel-agenda-semanal-design.md (§3 e §4).
"""
from __future__ import annotations

import html
from dataclasses import dataclass, field
from datetime import date, datetime, timedelta
from typing import Literal

ITENS_POR_SLIDE = 3
MAX_SLIDES_LISTA = 8          # capa + 8 + chamada = 10 (limite do álbum do Telegram)
MAX_FOTOS_CAPA = 4
LIMITE_LEGENDA = 2200

CIDADES_ORDEM = ["Americana", "Santa Bárbara d'Oeste", "Nova Odessa"]
HASHTAG_CIDADE = {
    "Americana": "#americana",
    "Santa Bárbara d'Oeste": "#santabarbaradoeste",
    "Nova Odessa": "#novaodessa",
}

# Tabelas próprias: não depender do locale do container.
DIA_ABREV = ["SEG", "TER", "QUA", "QUI", "SEX", "SÁB", "DOM"]
DIA_NOME = ["segunda-feira", "terça-feira", "quarta-feira", "quinta-feira",
            "sexta-feira", "sábado", "domingo"]
MES_NOME = ["janeiro", "fevereiro", "março", "abril", "maio", "junho", "julho",
            "agosto", "setembro", "outubro", "novembro", "dezembro"]
MES_ABREV = ["jan", "fev", "mar", "abr", "mai", "jun", "jul", "ago", "set", "out", "nov", "dez"]


@dataclass
class Item:
    evento_id: int
    titulo: str
    hora: str
    cidade: str
    local: str
    gratuito: bool
    rotulo: str
    foto_url: str
    destaque: bool


@dataclass
class Bloco:
    tipo: Literal["dia", "cartaz"]
    cabecalho: str
    subtitulo: str
    itens: list[Item] = field(default_factory=list)


@dataclass
class Slide:
    tipo: Literal["capa", "lista", "chamada"]
    blocos: list[Bloco] = field(default_factory=list)
    titulo_secao: str = ""


@dataclass
class Carrossel:
    de: date
    ate: date
    periodo: str
    cidades: list[str]
    fotos_capa: list[str]
    slides: list[Slide]
    restantes: int


# ── formatação ────────────────────────────────────────────────────────────────

def _data(s: str) -> date:
    return datetime.strptime(s[:10], "%Y-%m-%d").date()


def _dt(s: str) -> datetime:
    return datetime.strptime(s[:19], "%Y-%m-%d %H:%M:%S")


def _hhmm(dt: datetime) -> str:
    return f"{dt.hour}h" if dt.minute == 0 else f"{dt.hour}h{dt.minute:02d}"


def _hora(inicio: str, fim: str | None) -> str:
    i = _dt(inicio)
    txt = _hhmm(i)
    if fim:
        try:
            f = _dt(fim)
        except ValueError:
            return txt
        # Fim só vale no mesmo dia, ou no dia seguinte até 06:00 (madrugada). O plugin usa
        # 00:00:00 do dia seguinte para "sem horário de fim", então esse caso não mostra fim.
        mesmo_dia = f.date() == i.date()
        madrugada = (f.date() == i.date() + timedelta(days=1)
                     and timedelta(0) < f - datetime.combine(f.date(), datetime.min.time()) <= timedelta(hours=6))
        if f > i and (mesmo_dia or madrugada):
            return f"{txt} às {_hhmm(f)}"
    return txt


def _periodo(de: date, ate: date) -> str:
    if de == ate:
        return f"{de.day} de {MES_NOME[de.month - 1]}"
    if (de.year, de.month) == (ate.year, ate.month):
        return f"{de.day} a {ate.day} de {MES_NOME[ate.month - 1]}"
    return f"{de.day} de {MES_NOME[de.month - 1]} a {ate.day} de {MES_NOME[ate.month - 1]}"


def _rotulo(ev: dict) -> str:
    if ev.get("gratuito"):
        return "GRÁTIS"
    return (ev.get("categoria_nome") or "").strip().upper() or "PAGO"


def _ate_texto(ev: dict, ultimo_na_janela: date, ate: date) -> str:
    ultima = _data(ev["ultima_data"]) if ev.get("ultima_data") else None
    if ultima and ultima > ate:
        return f"até {ultima.day}/{MES_ABREV[ultima.month - 1]}"
    return f"até {DIA_ABREV[ultimo_na_janela.weekday()].lower()}"


# ── organização ───────────────────────────────────────────────────────────────

def _chave_ordem(ev: dict, inicio: str):
    return (0 if (ev.get("nivel") or "nenhum") != "nenhum" else 1, inicio[11:19], (ev.get("titulo") or "").casefold())


def _item(ev: dict, hora: str) -> Item:
    return Item(
        evento_id=int(ev["evento_id"]), titulo=html.unescape(ev.get("titulo", "")), hora=hora,
        cidade=html.unescape(ev.get("cidade", "")), local=html.unescape(ev.get("local_nome", "")),
        gratuito=bool(ev.get("gratuito")), rotulo=_rotulo(ev),
        foto_url=ev.get("capa_url") or "",
        destaque=(ev.get("nivel") or "nenhum") != "nenhum",
    )


def _eh_cartaz(dias: list[date], ev: dict, de: date) -> bool:
    if len(dias) >= 3:
        return True
    if len(dias) == 2 and ev.get("primeira_data") and _data(ev["primeira_data"]) < de:
        return (dias[1] - dias[0]).days <= 3
    return False


def _paginar(entradas: list[tuple[Bloco, Item]]) -> list[Slide]:
    """Agrupa (bloco, item) em slides de até 3 itens; o cabeçalho se repete ao continuar."""
    slides: list[Slide] = []
    for k in range(0, len(entradas), ITENS_POR_SLIDE):
        blocos: list[Bloco] = []
        for modelo, item in entradas[k:k + ITENS_POR_SLIDE]:
            if blocos and blocos[-1].cabecalho == modelo.cabecalho and blocos[-1].tipo == modelo.tipo:
                blocos[-1].itens.append(item)
            else:
                blocos.append(Bloco(modelo.tipo, modelo.cabecalho, modelo.subtitulo, [item]))
        dias_b = [b for b in blocos if b.tipo == "dia"]
        if dias_b and len(dias_b) == len(blocos) and all(b.cabecalho[:3] in ("SEX", "SÁB", "DOM") for b in dias_b):
            titulo = "ESTE FIM DE SEMANA"
        elif blocos and all(b.tipo == "cartaz" and b.subtitulo == "a semana toda" for b in blocos):
            titulo = "A SEMANA TODA"
        else:
            titulo = ""
        slides.append(Slide("lista", blocos, titulo))
    return slides


def organizar(dados: dict) -> Carrossel:
    de, ate = _data(dados["de"]), _data(dados["ate"])
    eventos = dados.get("eventos") or []

    por_dia: dict[date, list[tuple[tuple, Item]]] = {}
    cartaz: list[tuple[tuple, Item]] = []
    cidades_presentes: set[str] = set()

    for ev in eventos:
        # primeira ocorrência de cada dia (dentro da janela)
        por_data: dict[date, str] = {}
        fim_do_dia: dict[date, str | None] = {}
        for oc in sorted(ev.get("ocorrencias") or [], key=lambda o: o["inicio"]):
            d = _data(oc["inicio"])
            if de <= d <= ate and d not in por_data:
                por_data[d] = oc["inicio"]
                fim_do_dia[d] = oc.get("fim")
        if not por_data:
            continue
        cidades_presentes.add(ev.get("cidade", ""))
        dias = sorted(por_data)
        if _eh_cartaz(dias, ev, de):
            primeiro = dias[0]
            hora = _hora(por_data[primeiro], fim_do_dia[primeiro])
            ate_txt = _ate_texto(ev, dias[-1], ate)
            item = _item(ev, f"{ate_txt.capitalize()} · {hora}")
            cartaz.append((_chave_ordem(ev, por_data[primeiro]) + (ate_txt,), item))
        else:
            for d in dias:
                item = _item(ev, _hora(por_data[d], fim_do_dia[d]))
                por_dia.setdefault(d, []).append((_chave_ordem(ev, por_data[d]), item))

    cidades = [c for c in CIDADES_ORDEM if c in cidades_presentes]
    cidades += sorted(c for c in cidades_presentes if c and c not in CIDADES_ORDEM)

    entradas_dia: list[tuple[Bloco, Item]] = []
    for d in sorted(por_dia):
        modelo = Bloco("dia", f"{DIA_ABREV[d.weekday()]} {d.day}", DIA_NOME[d.weekday()])
        for _, item in sorted(por_dia[d], key=lambda x: x[0]):
            entradas_dia.append((modelo, item))

    entradas_cartaz: list[tuple[Bloco, Item]] = []
    if cartaz:
        cartaz.sort(key=lambda x: x[0][:3])
        rotulos = {x[0][3] for x in cartaz}
        sub = rotulos.pop() if len(rotulos) == 1 else "a semana toda"
        if sub != "a semana toda":
            # o subtítulo já diz "até X": o item mostra só o horário
            for _, it in cartaz:
                it.hora = it.hora.split(" · ", 1)[-1]
        modelo = Bloco("cartaz", "EM CARTAZ", sub)
        entradas_cartaz = [(modelo, item) for _, item in cartaz]

    # Lotação: "Em cartaz" tem prioridade; o corte vem pelo fim dos dias.
    teto_itens = MAX_SLIDES_LISTA * ITENS_POR_SLIDE
    entradas_cartaz_ok = entradas_cartaz[:teto_itens]
    paginas_cartaz = -(-len(entradas_cartaz_ok) // ITENS_POR_SLIDE)
    teto_dias = (MAX_SLIDES_LISTA - paginas_cartaz) * ITENS_POR_SLIDE
    entradas_dia_ok = entradas_dia[:teto_dias]
    listas = _paginar(entradas_dia_ok) + _paginar(entradas_cartaz_ok)

    # Eventos distintos que não aparecem em nenhum slide mantido.
    mantidos = {i.evento_id for s in listas for b in s.blocos for i in b.itens}
    todos = {i.evento_id for _, i in entradas_dia + entradas_cartaz}
    restantes = len(todos - mantidos)

    slides: list[Slide] = []
    if listas:
        slides = [Slide("capa")] + listas + [Slide("chamada")]

    # Fotos da capa: destaques primeiro, depois a ordem dos slides; sem repetir nem vazias.
    itens_ordem = [i for s in listas for b in s.blocos for i in b.itens]
    fotos: list[str] = []
    for i in sorted(itens_ordem, key=lambda x: 0 if x.destaque else 1):  # sort estável
        if i.foto_url and i.foto_url not in fotos:
            fotos.append(i.foto_url)
        if len(fotos) == MAX_FOTOS_CAPA:
            break

    return Carrossel(de, ate, _periodo(de, ate), cidades, fotos, slides, restantes)


# ── legenda ───────────────────────────────────────────────────────────────────

def _linha_item(b: Bloco, i: Item) -> str:
    if b.tipo == "cartaz":
        quando = i.hora.split(" · ")[0].lower() if " · " in i.hora else b.subtitulo
    else:
        quando = i.hora.split(" às ")[0]
    sufixo = " (grátis)" if i.gratuito else ""
    return f"• {i.titulo} — {quando}, {i.cidade}{sufixo}"


def legenda(c: Carrossel) -> str:
    # Funde os blocos repetidos (dia que continuou em outro slide).
    grupos: list[tuple[Bloco, list[Item]]] = []
    for s in c.slides:
        for b in s.blocos:
            if grupos and grupos[-1][0].cabecalho == b.cabecalho and grupos[-1][0].tipo == b.tipo:
                grupos[-1][1].extend(b.itens)
            else:
                grupos.append((b, list(b.itens)))

    # (texto, evento_id ou None para cabeçalho); dias primeiro, "Em cartaz" por último.
    def _linhas(tipo: str) -> list[tuple[str, int | None]]:
        out: list[tuple[str, int | None]] = []
        for b, itens in grupos:
            if b.tipo != tipo:
                continue
            out.append((b.cabecalho, None))
            out.extend((_linha_item(b, i), i.evento_id) for i in itens)
        return out

    l_dias, l_cartaz = _linhas("dia"), _linhas("cartaz")

    cabeca = f"Agenda da semana na região: {c.periodo} 🗓️\n\n"
    rodape = ("Endereço, horário e mais eventos: maisblog.com.br/agenda (link na bio)\n"
              "Vai ter evento? Divulgue de graça na agenda.\n\n")
    tags = " ".join([HASHTAG_CIDADE[x] for x in c.cidades if x in HASHTAG_CIDADE]
                    + ["#agendacultural", "#oquefazer"])

    def montar(linhas, extra: int) -> str:
        corpo = "\n".join(t for t, _ in linhas)
        if extra:
            corpo += f"\n…e mais {extra} no site"
        return f"{cabeca}{corpo}\n\n{rodape}{tags}"

    def tirar_ultimo(ls):
        """Remove o último item (e o cabeçalho que ficar órfão)."""
        while ls and ls[-1][1] is None:
            ls.pop()
        if ls:
            ls.pop()
        while ls and ls[-1][1] is None:
            ls.pop()

    ids_todos = {i for _, i in l_dias + l_cartaz if i is not None}
    texto = montar(l_dias + l_cartaz, c.restantes)
    while len(texto) > LIMITE_LEGENDA and (l_dias or l_cartaz):
        # corta primeiro o fim dos dias; "Em cartaz" só quando os dias acabarem
        tirar_ultimo(l_dias if l_dias else l_cartaz)
        vivos = {i for _, i in l_dias + l_cartaz if i is not None}
        texto = montar(l_dias + l_cartaz, c.restantes + len(ids_todos - vivos))
    return texto
