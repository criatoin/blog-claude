"""
Desenho (Pillow) dos slides do carrossel semanal da agenda.

Consome as dataclasses de carrossel_agenda. Medidas em px na escala 1080x1350,
iguais ao mockup aprovado (direcao A v3).
"""
from __future__ import annotations

import sys
from io import BytesIO
from pathlib import Path
from typing import Callable

import requests
from PIL import Image, ImageDraw

from execution.carrossel_agenda import Carrossel, Item, Slide
from execution.instagram_image import _balanced_wrap, _load_font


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
MAX_DOWNLOAD = 15 * 1024 * 1024   # bytes de uma foto baixada
MAX_PIXELS = 40_000_000
# Slides de lista levam o logo pequeno (64px a 48px da base): o conteúdo termina 24px acima dele.
LOGO_LISTA_ALT, LOGO_LISTA_BASE = 64, 48
LIMITE_CONTEUDO = H - LOGO_LISTA_BASE - LOGO_LISTA_ALT - 24
ESCALAS = (1.0, 0.92, 0.85, 0.78, 0.7)   # encolhe o conteúdo se um slide não couber

_scratch = ImageDraw.Draw(Image.new("RGB", (8, 8)))


def baixar_foto(url: str) -> Image.Image | None:
    """Baixa uma foto; None em qualquer falha (o desenho usa um placeholder)."""
    try:
        r = requests.get(url, timeout=20, stream=True)
        try:
            r.raise_for_status()
            declarado = r.headers.get("Content-Length")
            if declarado and declarado.isdigit() and int(declarado) > MAX_DOWNLOAD:
                return None
            dados = bytearray()
            for pedaco in r.iter_content(65536):
                dados += pedaco
                if len(dados) > MAX_DOWNLOAD:
                    return None
        finally:
            r.close()
        im = Image.open(BytesIO(bytes(dados)))
        if im.width * im.height > MAX_PIXELS:   # antes de decodificar
            return None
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


def _logo(img: Image.Image, altura: int = 120, base: int = 60) -> None:
    """Logo branco centrado; padrão 120px de altura a 60px da base (capa e chamada)."""
    logo = Image.open(LOGO_BRANCO).convert("RGBA")
    w = round(logo.width * altura / logo.height)
    logo = logo.resize((w, altura), Image.LANCZOS)
    img.paste(logo, ((W - w) // 2, H - base - altura), logo)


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
        try:
            foto = _cobrir(im, lado, lado)
        except Exception:
            return _miniatura(None, lado, logo_tile)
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
            try:
                img.paste(_cobrir(im, w, h), (x, y))
            except Exception:   # foto estranha: célula lisa, o carrossel segue
                img.paste(Image.new("RGB", (w, h), FUNDO_TILE), (x, y))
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
    esc = next((e for e in ESCALAS if _altura_slide(slide, e) <= LIMITE_CONTEUDO), ESCALAS[-1])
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
    _logo(img, LOGO_LISTA_ALT, LOGO_LISTA_BASE)
    return img


def linhas_chamada(c: Carrossel) -> list[str]:
    """Textos da chamada final, em ordem (a linha de restantes só quando restantes > 0)."""
    out = ["SALVE ESTE POST", "Endereço, horário e mais eventos no site", "maisblog.com.br/agenda"]
    if c.restantes > 0:
        out.append(f"+{c.restantes} {'evento' if c.restantes == 1 else 'eventos'} no site")
    return out + ["Vai ter evento na região?", "Divulgue de graça na agenda."]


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
    res = linhas_chamada(c)[3] if c.restantes > 0 else ""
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
    print(f"AVISO: {destino.name} ficou acima de 1 MB mesmo com qualidade mínima", file=sys.stderr)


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
