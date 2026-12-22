# SVGs simples (objetos) e Molinha oficial (rosto da marca/TOIN_Molinha_SVG, copiado e inlined)
import re, pathlib
MOL = pathlib.Path(__file__).parent / "src" / "molinha"  # cópias de molinha-feliz/empolgada.svg (origem: TOIN Video Studio/marca, só leitura)
_n = [0]
def uid():
    _n[0] += 1; return f"u{_n[0]}"

def molinha(expr):
    s = (MOL / f"molinha-{expr}.svg").read_text(encoding="utf-8")
    rosto = re.search(r'<g id="rosto">(.*?)</g>\s*</g>\s*</svg>', s, re.S).group(1)
    rosto = re.sub(r"\s+", " ", rosto).strip()
    rosto = re.sub(r'(\d+\.\d{2})\d+', r'\1', rosto)
    body = 'M78 111L259 87 119 169 255 224 87 285 255 350'
    g = uid()
    vb = "0 8 310 380" if expr == "empolgada" else "40 8 258 380"
    return (f'<svg viewBox="{vb}" focusable="false"><defs><linearGradient id="{g}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFD33F"/><stop offset="1" stop-color="#FFC21A"/></linearGradient></defs>'
            f'<path d="{body}" fill="none" stroke="#171717" stroke-width="69" stroke-linecap="round" stroke-linejoin="round"/>'
            f'<path d="{body}" fill="none" stroke="url(#{g})" stroke-width="56" stroke-linecap="round" stroke-linejoin="round"/>'
            f'<g>{rosto}</g></svg>')

K = "#171717"
def megafone():
    return (f'<svg viewBox="0 0 210 140" focusable="false" stroke="{K}" stroke-width="5" stroke-linejoin="round" stroke-linecap="round">'
            f'<path d="M34 52L128 14Q140 12 140 26V112Q140 126 128 124L34 88Z" fill="#fff"/>'
            f'<path d="M88 31V107" stroke="#6010C6" stroke-width="12" fill="none"/>'
            f'<path d="M88 31V107" stroke="{K}" stroke-width="0"/>'
            f'<rect x="12" y="48" width="28" height="44" rx="9" fill="#FFC533"/>'
            f'<ellipse cx="136" cy="69" rx="12" ry="57" fill="#FFC533"/>'
            f'<path d="M52 92L66 128Q68 134 74 132L82 130Q88 128 86 122L74 90Z" fill="#6010C6"/>'
            f'<g fill="none" stroke="#FFC533" stroke-width="7"><path class="arc" style="--i:0" d="M160 38Q172 69 160 100"/><path class="arc" style="--i:1" d="M178 24Q196 69 178 114"/></g></svg>')

def planilhas():
    def sh(x, y, r, cls=""):
        return (f'<g class="shd" style="--d:{cls}s" transform="translate({x} {y}) rotate({r})">'
                f'<rect width="104" height="82" rx="6" fill="#fff" stroke="{K}" stroke-width="4.5"/>'
                f'<path d="M2 20V8Q2 2 8 2H96Q102 2 102 8V20Z" fill="#2E9A63"/>'
                f'<path d="M36 2V80M70 2V80" stroke="#b9c1cb" stroke-width="2"/><path d="M2 36H102M2 52H102M2 66H102" stroke="#b9c1cb" stroke-width="2"/>'
                f'<path d="M36 2V20M70 2V20" stroke="#fff" stroke-width="2"/>'
                f'<rect x="38" y="38" width="30" height="12" fill="#cdebd9"/><rect x="72" y="54" width="28" height="11" fill="#cdebd9"/><rect x="4" y="54" width="30" height="11" fill="#e3e6ea"/></g>')
    return (f'<svg viewBox="0 0 236 176" focusable="false">'
            + sh(8, 62, -11, ".45") + sh(122, 6, 8, ".6") + sh(60, 84, -3, ".75")
            + f'<g class="shd" style="--d:.95s" transform="translate(150 88) rotate(7)"><rect width="62" height="60" fill="#FFE27A" stroke="{K}" stroke-width="4"/><path d="M10 18Q20 8 28 18T46 18M10 32H50M10 44H38" fill="none" stroke="{K}" stroke-width="3.5" stroke-linecap="round"/></g>'
            + f'<g transform="translate(86 76) rotate(-4)"><rect width="46" height="15" fill="#FFC533" opacity=".92"/></g></svg>')

def lampada():
    rays = "".join(f'<path d="M70 66L{70+round(60*__import__("math").cos(a),1)} {66+round(60*__import__("math").sin(a),1)}" />' for a in [(-1.5708+i*0.5236) for i in range(12) if i not in (4,5,6,7,8)][:0])
    import math
    ang = [-3.1416+0.35, -2.55, -2.0, -1.5708, -1.14, -0.59, -0.0, 0.0]
    rl = ""
    for a in [-170,-135,-100,-70,-40,-10,20, 160]:
        r1, r2 = 54, 70
        ca, sa = math.cos(math.radians(a)), math.sin(math.radians(a))
        rl += f'<path d="M{70+r1*ca:.0f} {66+r1*sa:.0f}L{70+r2*ca:.0f} {66+r2*sa:.0f}"/>'
    return (f'<svg viewBox="0 -8 140 160" focusable="false" stroke-linejoin="round" stroke-linecap="round">'
            f'<circle class="glow" cx="70" cy="66" r="52" fill="#FFC533" opacity=".28"/>'
            f'<g class="ray" style="--d:1.15s" fill="none" stroke="#FFC533" stroke-width="6">{rl}</g>'
            f'<path class="bulb" d="M70 26C45 26 30 44 30 64C30 80 40 88 46 100V108H94V100C100 88 110 80 110 64C110 44 95 26 70 26Z" fill="#FFE27A" stroke="{K}" stroke-width="5"/>'
            f'<path d="M57 100V74L63.5 62 70 76 76.5 62 83 74V100" fill="none" stroke="#6010C6" stroke-width="4.5"/>'
            f'<rect x="46" y="108" width="48" height="13" rx="3" fill="#b9b5c2" stroke="{K}" stroke-width="5"/>'
            f'<rect x="52" y="123" width="36" height="12" rx="3" fill="#9d98a9" stroke="{K}" stroke-width="5"/>'
            f'<rect x="60" y="137" width="20" height="9" rx="4.5" fill="{K}" stroke="{K}" stroke-width="3"/></svg>')

# ---- +blog ----
D = "#232323"
def pin():
    return (f'<svg viewBox="0 0 60 80" focusable="false"><path d="M30 4C16 4 6 14 6 28c0 18 24 46 24 46s24-28 24-46C54 14 44 4 30 4Z" fill="#DCDF00" stroke="{D}" stroke-width="5" stroke-linejoin="round"/><circle cx="30" cy="28" r="9" fill="#5F1EB2" stroke="{D}" stroke-width="4"/></svg>')
def calendario():
    cells = "".join(f'<rect x="{18+i*22}" y="{58+j*16}" width="12" height="9" rx="2" fill="#cfc4e3"/>' for j in range(2) for i in range(4) if not (j == 1 and i == 2))
    return (f'<svg viewBox="0 0 100 110" focusable="false" stroke-linejoin="round"><rect x="6" y="16" width="88" height="88" rx="10" fill="#fff" stroke="{D}" stroke-width="5"/>'
            f'<path d="M6 28Q6 16 16 16H84Q94 16 94 28V44H6Z" fill="#5F1EB2" stroke="{D}" stroke-width="5"/>'
            f'<rect x="26" y="5" width="9" height="22" rx="4.5" fill="#DCDF00" stroke="{D}" stroke-width="4"/><rect x="65" y="5" width="9" height="22" rx="4.5" fill="#DCDF00" stroke="{D}" stroke-width="4"/>'
            f'{cells}<circle cx="62" cy="82" r="11" fill="#DCDF00" stroke="{D}" stroke-width="4"/></svg>')
def claquete():
    st = "".join(f'<path d="M{16+i*22} 16l10 -12h10l-10 12z" fill="#fff"/>' for i in range(4))
    return (f'<svg viewBox="0 0 110 100" focusable="false" stroke-linejoin="round"><rect x="8" y="38" width="94" height="56" rx="6" fill="{D}" stroke="{D}" stroke-width="5"/>'
            f'<path d="M20 56H90M20 70H70M20 82H56" stroke="#fff" stroke-width="4" stroke-linecap="round"/>'
            f'<g transform="rotate(-13 8 36)"><rect x="8" y="14" width="94" height="22" rx="4" fill="{D}" stroke="{D}" stroke-width="5"/><g transform="translate(0 14)">{st}</g></g></svg>')
def pipoca():
    pops = "".join(f'<circle cx="{x}" cy="{y}" r="{r}" fill="#FFF3C4" stroke="{D}" stroke-width="4"/>' for x, y, r in [(26,34,13),(46,22,15),(66,33,13),(36,45,12),(56,45,12)])
    return (f'<svg viewBox="0 0 92 112" focusable="false" stroke-linejoin="round">{pops}'
            f'<path d="M14 46H78L69 106H23Z" fill="#fff" stroke="{D}" stroke-width="5"/>'
            f'<path d="M30 48L33 104M46 48V104M62 48L59 104" stroke="#FF66C4" stroke-width="9" fill="none"/>'
            f'<path d="M14 46H78L69 106H23Z" fill="none" stroke="{D}" stroke-width="5"/></svg>')
def cursor():
    return (f'<svg viewBox="0 0 40 52" focusable="false"><path d="M6 4V40L15 31L21 46L28 43L22 29H35Z" fill="#fff" stroke="{D}" stroke-width="4" stroke-linejoin="round"/></svg>')
def estrela():
    pts = []
    import math
    for i in range(16):
        r = 46 if i % 2 == 0 else 34
        a = math.radians(i*22.5 - 90)
        pts.append(f"{50+r*math.cos(a):.1f},{50+r*math.sin(a):.1f}")
    return f'<svg viewBox="0 0 100 100" focusable="false"><polygon points="{" ".join(pts)}" fill="#DCDF00" stroke="{D}" stroke-width="4" stroke-linejoin="round"/></svg>'
def rabisco_sub():
    return f'<svg viewBox="0 0 110 18" focusable="false"><path d="M3 10Q16 1 29 10T55 10T81 10T107 9" fill="none" stroke="#DCDF00" stroke-width="5" stroke-linecap="round"/></svg>'
def seta():
    return (f'<svg viewBox="0 0 90 60" focusable="false" fill="none" stroke="{D}" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8C30 -2 70 8 76 44"/><path d="M60 36L76 47L84 29"/></svg>')
def mapa(w=980, h=250, wide=True):
    d = "M-10 205C90 150 170 235 290 160S470 80 560 140 760 215 990 120" if wide else "M-10 330C70 290 130 350 220 300S330 250 390 280"
    return (f'<svg viewBox="0 0 {w} {h}" preserveAspectRatio="xMidYMid slice" focusable="false"><path d="{d}" fill="none" stroke="#fff" stroke-opacity=".7" stroke-width="4" stroke-linecap="round" stroke-dasharray="1 11"/></svg>')

# ======================= RODADA 2: Molinha com bracinhos e acessórios =======================
# Corpo e rosto = arte oficial (não redesenhados). Braços/mãos/acessórios = SVG sobreposto (liberado só para banners).
YEL = "#FFC82A"; HAND = "#FFD33F"
def _arm(d, org, cls):
    ox, oy = org
    st = f'style="transform-origin:{ox}px {oy}px"'
    outline = f'<path class="{cls}" {st} d="{d}" fill="none" stroke="{K}" stroke-width="22" stroke-linecap="round"/>'
    fill = f'<path class="{cls}" {st} d="{d}" fill="none" stroke="{YEL}" stroke-width="12" stroke-linecap="round"/>'
    return outline, fill

def _hand(x, y, r=14.5, finger=None):
    f = ""
    if finger is not None:
        f = (f'<g transform="translate({x} {y}) rotate({finger})"><rect x="4" y="-6" width="30" height="12" rx="6" fill="{HAND}" stroke="{K}" stroke-width="4.5"/></g>')
    return f + f'<circle cx="{x}" cy="{y}" r="{r}" fill="{HAND}" stroke="{K}" stroke-width="5"/>'

def molinha_pose(pose):
    g = uid()
    face = {'c1': 'animada', 'c2': 'feliz', 'c3': 'empolgada'}[pose]
    s = (MOL / f"molinha-{face}.svg").read_text(encoding="utf-8")
    rosto = re.search(r'<g id="rosto">(.*?)</g>\s*</g>\s*</svg>', s, re.S).group(1)
    rosto = re.sub(r"\s+", " ", rosto).strip(); rosto = re.sub(r'(\d+\.\d{2})\d+', r'\1', rosto)
    body = 'M78 111L259 87 119 169 255 224 87 285 255 350'
    under = over = top = ""
    if pose == 'c1':
        lo, lf = _arm("M94 184Q54 176 42 136", (94, 184), "g-wave")
        ro, rf = _arm("M278 228Q262 224 236 208", (278, 228), "g-still")
        under = lo + ro; over = lf + rf
        mega = megafone().replace('<svg viewBox="0 0 210 140" focusable="false"', '<g').replace('</svg>', '</g>')
        top = (_hand(40, 130)
               + f'<g class="g-vib" style="transform-origin:182px 156px"><g transform="translate(182 156) rotate(-4) scale(.8) translate(-12 -70)">{mega}</g>'
               + _hand(232, 206) + '</g>')
    elif pose == 'c2':
        lo, lf = _arm("M92 184Q58 200 52 250", (92, 184), "g-still")
        ro, rf = _arm("M278 228Q300 196 236 190", (278, 228), "g-tap")
        under = lo + ro; over = lf + rf
        gl = (f'<g class="g-gl"><circle cx="124" cy="93" r="35" fill="#fff" fill-opacity=".16" stroke="#111" stroke-width="8"/><circle cx="190" cy="93" r="35" fill="#fff" fill-opacity=".16" stroke="#111" stroke-width="8"/>'
              f'<path d="M160 86Q157 78 154 86" fill="none" stroke="#111" stroke-width="7" stroke-linecap="round"/>'
              f'<path d="M86 84L66 72M228 84L248 72" fill="none" stroke="#111" stroke-width="6" stroke-linecap="round"/></g>')
        top = gl + _hand(40 + 0, -999) + f'<g class="g-tap">{_hand(212, 188)}</g>' + _hand(52, 254)
    else:
        lo, lf = _arm("M92 184Q42 172 34 122", (92, 184), "g-wave")
        ro, rf = _arm("M278 228Q312 222 326 192", (278, 228), "g-point")
        under = lo + ro; over = lf + rf
        top = f'<g class="g-wave" style="transform-origin:92px 184px">{_hand(32, 116)}</g><g class="g-point" style="transform-origin:278px 228px">{_hand(330, 186, finger=-38)}</g>'
    top = top.replace(_hand(40 + 0, -999), "")
    return (f'<svg viewBox="10 8 370 380" focusable="false"><defs><linearGradient id="{g}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFD33F"/><stop offset="1" stop-color="#FFC21A"/></linearGradient></defs>'
            f'{under}'
            f'<path d="{body}" fill="none" stroke="{K}" stroke-width="69" stroke-linecap="round" stroke-linejoin="round"/>'
            f'<path d="{body}" fill="none" stroke="url(#{g})" stroke-width="56" stroke-linecap="round" stroke-linejoin="round"/>'
            f'{over}<g>{rosto}</g>{top}</svg>')
