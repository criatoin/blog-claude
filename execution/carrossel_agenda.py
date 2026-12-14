"""
Carrossel semanal da agenda (Instagram) — organização dos slides e legenda.

Recebe o JSON da rota `agenda/v1/semana` do plugin, devolve a estrutura de
slides (dataclasses), a legenda e desenha os JPEGs (Pillow) a partir delas.

Regras: docs/superpowers/specs/2026-12-14-carrossel-agenda-semanal-design.md (§3 e §4).
"""
from __future__ import annotations

from dataclasses import dataclass, field
from datetime import date, datetime
from io import BytesIO
from pathlib import Path
from typing import Callable, Literal

import requests
from PIL import Image, ImageDraw

from execution.instagram_image import _balanced_wrap, _load_font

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
        if f > i:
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
        evento_id=int(ev["evento_id"]), titulo=ev.get("titulo", ""), hora=hora,
        cidade=ev.get("cidade", ""), local=ev.get("local_nome", ""),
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
        tipos = {b.tipo for b in blocos}
        fds = any(b.tipo == "dia" and b.cabecalho[:3] in ("SEX", "SÁB", "DOM") for b in blocos)
        titulo = "ESTE FIM DE SEMANA" if fds else ("A SEMANA TODA" if tipos == {"cartaz"} else "")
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
        quando = i.hora.split(" · ")[0].lower()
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


# ── desenho (Pillow) ──────────────────────────────────────────────────────────
# Medidas em px na escala 1080×1350, iguais ao mockup aprovado (direção A v3).

W, H = 1080, 1350
MARGEM = 72
LARGURA_UTIL = W - 2 * MARGEM
LOGO_BRANCO = Path(__file__).parent.parent / "assets" / "logo" / "Logo +blog branco.png"
LIMA = (200, 230, 0)
ROSA = (255, 111, 203)
ESCURO = (26, 0, 32)
ROXO = (75, 15, 82)
FUNDO_TILE = (106, 18, 100)
MAX_BYTES = 1_048_576
ESCALAS = (1.0, 0.92, 0.85, 0.78, 0.7)   # encolhe o conteúdo se um slide não couber

_scratch = ImageDraw.Draw(Image.new("RGB", (8, 8)))


def baixar_foto(url: str) -> Image.Image | None:
    """Baixa uma foto; None em qualquer falha (o desenho usa um placeholder)."""
    try:
        r = requests.get(url, timeout=20)
        r.raise_for_status()
        im = Image.open(BytesIO(r.content))
        im.load()
        return im
    except Exception:
        return None


def _achatar(im: Image.Image, fundo=FUNDO_TILE) -> Image.Image:
    """RGBA/P/LA -> RGB achatado sobre uma cor (PNG transparente não vira preto)."""
    if im.mode in ("RGBA", "LA", "P") or "transparency" in im.info:
        rgba = im.convert("RGBA")
        base = Image.new("RGBA", rgba.size, fundo + (255,))
        return Image.alpha_composite(base, rgba).convert("RGB")
    return im.convert("RGB")


def _cobrir(im: Image.Image, w: int, h: int) -> Image.Image:
    """Corte central que cobre w×h."""
    im = _achatar(im)
    f = max(w / im.width, h / im.height)
    im = im.resize((max(w, round(im.width * f)), max(h, round(im.height * f))), Image.LANCZOS)
    x, y = (im.width - w) // 2, (im.height - h) // 2
    return im.crop((x, y, x + w, y + h))


def _gradiente(w: int, h: int, paradas: list[tuple[float, tuple]]) -> Image.Image:
    """Degradê vertical RGBA; paradas = [(0..1, (r,g,b[,a])), ...]."""
    col = Image.new("RGBA", (1, h))
    px = col.load()
    for y in range(h):
        t = y / max(h - 1, 1)
        for (t0, c0), (t1, c1) in zip(paradas, paradas[1:]):
            if t0 <= t <= t1:
                k = (t - t0) / (t1 - t0) if t1 > t0 else 0
                a0 = c0 + (255,) * (4 - len(c0))
                a1 = c1 + (255,) * (4 - len(c1))
                px[0, y] = tuple(round(a0[i] + (a1[i] - a0[i]) * k) for i in range(4))
                break
    return col.resize((w, h))


def _fundo() -> Image.Image:
    return _gradiente(W, H, [(0, (42, 10, 58)), (0.55, (75, 15, 82)), (1, (138, 20, 112))]).convert("RGB")


def _logo(img: Image.Image) -> None:
    """Logo branco, 120px de altura, centrado a 60px da base."""
    logo = Image.open(LOGO_BRANCO).convert("RGBA")
    w = round(logo.width * 120 / logo.height)
    logo = logo.resize((w, 120), Image.LANCZOS)
    img.paste(logo, ((W - w) // 2, H - 60 - 120), logo)


def _largura(txt: str, font, esp: float = 0) -> float:
    return _scratch.textlength(txt, font=font) + esp * len(txt)


def _txt(draw, x, topo, alt, txt, font, fill, esp: float = 0, ancora_x: str = "l") -> None:
    """Escreve `txt` centrado verticalmente numa linha de altura `alt` (como o CSS)."""
    base = topo + alt / 2 + font.size * 0.35
    if ancora_x == "r":
        x -= _largura(txt, font, esp)
    if not esp:
        draw.text((x, base), txt, font=font, fill=fill, anchor="ls")
        return
    for ch in txt:
        draw.text((x, base), ch, font=font, fill=fill, anchor="ls")
        x += draw.textlength(ch, font=font) + esp


def _caber(txt: str, tam: int, max_w: int, esp: float = 0, minimo: int = 18):
    """Maior fonte (<= tam) em que a linha única cabe em max_w."""
    while tam > minimo:
        f = _load_font(tam, "bold")
        if _largura(txt, f, esp) <= max_w:
            return f
        tam -= 2
    return _load_font(minimo, "bold")


def _titulo_linhas(titulo: str, max_w: int, esc: float = 1.0):
    """Até 3 linhas; 44px, reduz até 36px e só então corta com reticências."""
    for tam in range(44, 35, -2):
        f = _load_font(round(tam * esc), "bold")
        linhas = _balanced_wrap(titulo, f, max_w, _scratch, max_lines=3)
        if linhas:
            return f, linhas
    f = _load_font(round(36 * esc), "bold")
    palavras = titulo.split()
    while palavras:
        linhas = _balanced_wrap(" ".join(palavras) + "…", f, max_w, _scratch, max_lines=3)
        if linhas:
            return f, linhas
        palavras.pop()
    return f, ["…"]


def _onde(item: Item) -> str:
    cidade = "Santa Bárbara" if item.cidade.startswith("Santa Bárbara") else item.cidade
    local = item.local
    for nome in (item.cidade, cidade):   # "Rodoviária Nova Odessa" -> "Rodoviária"
        if nome and local.lower().endswith(" " + nome.lower()):
            local = local[: -len(nome) - 1].rstrip(" -–,")
            for conj in (" de", " em", " da", " do"):   # "Biblioteca Municipal de Americana"
                if local.lower().endswith(conj):
                    local = local[: -len(conj)]
    return " · ".join(p for p in (cidade, local) if p)


def _cortar(txt: str, font, max_w: int) -> str:
    if _largura(txt, font) <= max_w:
        return txt
    while txt and _largura(txt + "…", font) > max_w:
        txt = txt[:-1]
    return txt.rstrip() + "…"


def _dims(esc: float) -> dict:
    return {"foto": round(230 * esc), "gap": round(28 * esc), "mb": round(26 * esc),
            "hora": round(32 * esc), "onde": round(28 * esc), "selo": round(24 * esc)}


def _altura_texto(item: Item, largura: int, esc: float) -> tuple[int, tuple]:
    d = _dims(esc)
    f3, linhas = _titulo_linhas(item.titulo, largura - d["foto"] - d["gap"], esc)
    lh3 = round(f3.size * 1.08)
    alt = round(36 * esc) + len(linhas) * lh3 + round(10 * esc) + round(6 * esc) \
        + round(34 * esc) + round(10 * esc) + round(40 * esc)
    return alt, (f3, linhas, lh3)


def medir_item(item: Item, largura: int, escala: float = 1.0) -> int:
    """Altura usada por um item da lista (linha da foto ou do texto, a maior) + margem."""
    d = _dims(escala)
    alt, _ = _altura_texto(item, largura, escala)
    return max(d["foto"], alt) + d["mb"]


def _altura_cabecalho(esc: float) -> int:
    return round(34 * esc) + round(74 * esc) + round(10 * esc) + 3 + round(18 * esc)


def _altura_slide(slide: Slide, esc: float) -> int:
    h = 70 + (round(36 * esc) if slide.titulo_secao else 0)
    for b in slide.blocos:
        h += _altura_cabecalho(esc) + sum(medir_item(i, LARGURA_UTIL, esc) for i in b.itens)
    return h


def _selo(draw, x, y, txt: str, tam: int = 28) -> int:
    """Selo lima arredondado; devolve a altura."""
    f = _load_font(tam, "bold")
    esp = 1
    w = round(_largura(txt, f, esp)) + 36
    h = round(tam * 1.2) + 12
    draw.rounded_rectangle((x, y, x + w, y + h), radius=12, fill=LIMA)
    _txt(draw, x + 18, y + 6, round(tam * 1.2), txt, f, ESCURO, esp)
    return h


def _badge(draw, x, y, item: Item, esc: float) -> None:
    f = _load_font(round(24 * esc), "bold")
    h = round(40 * esc)
    w = round(_largura(item.rotulo, f)) + round(28 * esc)
    if item.gratuito:
        draw.rounded_rectangle((x, y, x + w, y + h), radius=10, fill=LIMA)
        cor = ESCURO
    else:
        draw.rounded_rectangle((x, y, x + w, y + h), radius=10, outline=(255, 255, 255, 153), width=3)
        cor = (255, 255, 255)
    _txt(draw, x + round(14 * esc), y, h, item.rotulo, f, cor)


def _miniatura(im: Image.Image | None, lado: int, logo_tile: Image.Image) -> Image.Image:
    if im is None:
        t = Image.new("RGB", (lado, lado), FUNDO_TILE)
        l = logo_tile.copy()
        l.thumbnail((round(lado * 0.6), round(lado * 0.6)))
        t.paste(l, ((lado - l.width) // 2, (lado - l.height) // 2), l)
        foto = t
    else:
        foto = _cobrir(im, lado, lado)
    k = 4  # máscara supersampled para borda suave
    m = Image.new("L", (lado * k, lado * k), 0)
    ImageDraw.Draw(m).rounded_rectangle((0, 0, lado * k - 1, lado * k - 1), radius=24 * k * lado // 230, fill=255)
    foto.putalpha(m.resize((lado, lado), Image.LANCZOS))
    return foto


def _logo_tile() -> Image.Image:
    l = Image.open(LOGO_BRANCO).convert("RGBA")
    l.putalpha(l.getchannel("A").point(lambda v: round(v * 0.45)))
    return l


def _desenhar_capa(c: Carrossel, fotos: list[Image.Image]) -> Image.Image:
    img = _fundo()
    g = 8
    n = len(fotos)
    if n:
        meia_l, meia_a = (W - g) // 2, (H - g) // 2
        if n == 1:
            celulas = [(0, 0, W, H)]
        elif n == 2:
            celulas = [(0, 0, meia_l, H), (meia_l + g, 0, W - meia_l - g, H)]
        elif n == 3:
            celulas = [(0, 0, meia_l, meia_a), (meia_l + g, 0, W - meia_l - g, meia_a), (0, meia_a + g, W, H - meia_a - g)]
        else:
            celulas = [(0, 0, meia_l, meia_a), (meia_l + g, 0, W - meia_l - g, meia_a),
                       (0, meia_a + g, meia_l, H - meia_a - g), (meia_l + g, meia_a + g, W - meia_l - g, H - meia_a - g)]
        for im, (x, y, w, h) in zip(fotos, celulas):
            img.paste(_cobrir(im, w, h), (x, y))
    veu = _gradiente(W, H, [(0, (42, 10, 58, 38)), (0.45, (75, 15, 82, 191)), (0.70, (90, 16, 96, 255)), (1, (138, 20, 112, 255))])
    img.paste(veu, (0, 0), veu)

    d = ImageDraw.Draw(img, "RGBA")
    f_h1 = _caber("O que fazer", 140, LARGURA_UTIL, esp=-3)
    f_datas = _caber(c.periodo, 52, LARGURA_UTIL)
    resumo = " · ".join(c.cidades)
    f_res = _caber(resumo, 34, LARGURA_UTIL)
    lh1 = round(f_h1.size * 0.95)
    total = 46 + 22 + 2 * lh1 + 18 + 62 + (14 + 44 if resumo else 0)
    y = H - 230 - total
    _selo(d, MARGEM, y, "AGENDA DA SEMANA")
    y += 46 + 22
    for linha in ("O que fazer", "na região"):
        _txt(d, MARGEM, y, lh1, linha, f_h1, (255, 255, 255), esp=-3)
        y += lh1
    y += 18
    _txt(d, MARGEM, y, 62, c.periodo, f_datas, LIMA)
    y += 62 + 14
    if resumo:
        _txt(d, MARGEM, y, 44, resumo, f_res, (255, 255, 255, 235))
    _logo(img)
    return img


def _desenhar_lista(slide: Slide, fotos: dict[str, Image.Image | None]) -> Image.Image:
    esc = next((e for e in ESCALAS if _altura_slide(slide, e) <= H - 40), ESCALAS[-1])
    img = _fundo()
    d = ImageDraw.Draw(img, "RGBA")
    dm = _dims(esc)
    tile = _logo_tile()
    y = 70
    if slide.titulo_secao:
        _txt(d, MARGEM, y, round(36 * esc), slide.titulo_secao, _load_font(round(30 * esc), "bold"),
             (255, 255, 255, 204), esp=3)
        y += round(36 * esc)
    for b in slide.blocos:
        y += round(34 * esc)
        alt_b = round(74 * esc)
        f_b = _caber(b.cabecalho, round(64 * esc), 520, esp=-1)
        _txt(d, MARGEM, y, alt_b, b.cabecalho, f_b, LIMA, esp=-1)
        x_sub = MARGEM + round(_largura(b.cabecalho, f_b, -1)) + 18
        f_sub = _caber(b.subtitulo, round(34 * esc), W - MARGEM - x_sub)
        _txt(d, x_sub, y, alt_b, b.subtitulo, f_sub, (255, 255, 255, 217))
        y += alt_b + round(10 * esc)
        d.rectangle((MARGEM, y, W - MARGEM - 1, y + 2), fill=LIMA + (128,))
        y += 3 + round(18 * esc)
        for item in b.itens:
            alt_t, (f3, linhas, lh3) = _altura_texto(item, LARGURA_UTIL, esc)
            linha = max(dm["foto"], alt_t)
            mini = _miniatura(fotos.get(item.foto_url) if item.foto_url else None, dm["foto"], tile)
            img.paste(mini, (MARGEM, y + (linha - dm["foto"]) // 2), mini)
            tx = MARGEM + dm["foto"] + dm["gap"]
            tw = W - MARGEM - tx
            ty = y + (linha - alt_t) // 2
            _txt(d, tx, ty, round(36 * esc), item.hora, _load_font(dm["hora"], "bold"), ROSA)
            ty += round(36 * esc)
            for ln in linhas:
                _txt(d, tx, ty, lh3, ln, f3, (255, 255, 255))
                ty += lh3
            ty += round(10 * esc) + round(6 * esc)
            f_on = _load_font(dm["onde"], "bold")
            _txt(d, tx, ty, round(34 * esc), _cortar(_onde(item), f_on, tw), f_on, (255, 255, 255, 230))
            ty += round(34 * esc) + round(10 * esc)
            _badge(d, tx, ty, item, esc)
            y += linha + dm["mb"]
    return img


def _desenhar_chamada(c: Carrossel) -> Image.Image:
    img = _fundo()
    d = ImageDraw.Draw(img, "RGBA")
    largura = W - 160
    f_h2 = _load_font(96, "bold")
    linhas = _balanced_wrap("Endereço, horário e mais eventos no site", f_h2, largura, _scratch, max_lines=4) \
        or ["Endereço, horário e", "mais eventos no site"]
    f_url = _load_font(46, "bold")
    url = "maisblog.com.br/agenda"
    f_res = _load_font(40, "bold")
    res = f"+{c.restantes} {'evento' if c.restantes == 1 else 'eventos'} no site" if c.restantes > 0 else ""
    total = 46 + 30 + len(linhas) * 96 + 30 + 87 + (28 + 48 if res else 0) + 80 + 3 + 40 + 100
    y = (H - 160 - total) // 2
    _selo(d, 80, y, "SALVE ESTE POST")
    y += 46 + 30
    for ln in linhas:
        _txt(d, 80, y, 96, ln, f_h2, (255, 255, 255), esp=-2)
        y += 96
    y += 30
    wu = round(_largura(url, f_url)) + 56
    d.rounded_rectangle((80, y, 80 + wu, y + 87), radius=18, fill=(255, 255, 255))
    _txt(d, 80 + 28, y, 87, url, f_url, ROXO)
    y += 87
    if res:
        y += 28
        _txt(d, 80, y, 48, res, f_res, LIMA)
        y += 48
    y += 80
    d.rectangle((80, y, W - 80 - 1, y + 2), fill=(255, 255, 255, 77))
    y += 3 + 40
    f_p = _load_font(40, "bold")
    _txt(d, 80, y, 50, "Vai ter evento na região?", f_p, (255, 255, 255))
    _txt(d, 80, y + 50, 50, "Divulgue de graça na agenda.", f_p, LIMA)
    _logo(img)
    return img


def _salvar(img: Image.Image, destino: Path) -> None:
    for q in (88, 82, 76, 70, 62, 55):
        img.save(destino, "JPEG", quality=q, optimize=True)
        if destino.stat().st_size <= MAX_BYTES:
            return


def desenhar(c: Carrossel, pasta: Path,
             baixar: Callable[[str], Image.Image | None] = baixar_foto) -> list[Path]:
    """Grava 01.jpg…NN.jpg (1080×1350) em `pasta` e devolve os caminhos em ordem."""
    pasta = Path(pasta)
    pasta.mkdir(parents=True, exist_ok=True)
    urls = list(dict.fromkeys(
        list(c.fotos_capa) + [i.foto_url for s in c.slides for b in s.blocos for i in b.itens if i.foto_url]))
    cache: dict[str, Image.Image | None] = {}
    for u in urls:
        try:
            cache[u] = baixar(u)
        except Exception:
            cache[u] = None
    arquivos: list[Path] = []
    for n, s in enumerate(c.slides, 1):
        if s.tipo == "capa":
            img = _desenhar_capa(c, [cache[u] for u in c.fotos_capa if cache.get(u) is not None])
        elif s.tipo == "lista":
            img = _desenhar_lista(s, cache)
        else:
            img = _desenhar_chamada(c)
        destino = pasta / f"{n:02d}.jpg"
        _salvar(img.convert("RGB"), destino)
        arquivos.append(destino)
    return arquivos
