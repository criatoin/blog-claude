# Molinha rodada 4 (Opus): maos orientadas pelo braco (punho do lado do braco, dedos para fora),
# bracos em ambar um tom abaixo do corpo (separa braco de corpo quando cruza), c2 com joinha no lugar da mao no queixo.
import re, math, runpy, pathlib
_ns = runpy.run_path(str(pathlib.Path(__file__).with_name('art.py')))
MOL, K, megafone = _ns['MOL'], _ns['K'], _ns['megafone']
_n = [200]
def uid():
    _n[0] += 1; return f"q{_n[0]}"

ARM = "#F2AE12"; GLV = "#fff"

def _glove(shapes, lines, x, y, rot, sc=1.0, m=1):
    return (f'<g transform="translate({x:.1f} {y:.1f}) rotate({rot:.1f}) scale({sc} {sc*m})">'
            f'<g fill="{K}" stroke="{K}" stroke-width="8" stroke-linejoin="round">{shapes}</g>'
            f'<g fill="{GLV}">{shapes}</g>'
            f'<g fill="none" stroke="{K}" stroke-width="3" stroke-linecap="round">{lines}</g></g>')

# Todas as maos em coordenadas locais: +x = do punho para a ponta dos dedos; punho (cuff) em x negativo.
CUFF = '<rect x="-24" y="-12" width="10" height="24" rx="4"/>'
def fist(**k):  # punho fechado; dobras dos dedos na ponta (+x), polegar por cima (-y)
    sh = CUFF + '<rect x="-16" y="-13" width="31" height="27" rx="12"/><ellipse cx="2" cy="-12" rx="11" ry="6.5" transform="rotate(-8 2 -12)"/>'
    return _glove(sh, '<path d="M5 -3H14M5 4H14M5 10.5H13"/>', **k)

def open_hand(**k):  # mao aberta acenando; dedos em leque para +x, polegar para +y
    sh = (CUFF + '<ellipse cx="-2" cy="0" rx="14" ry="13"/>'
          + ''.join(f'<rect x="4" y="-4.5" width="27" height="9" rx="4.5" transform="rotate({a})"/>' for a in (-28, -9, 10))
          + '<rect x="0" y="-4.5" width="20" height="9" rx="4.5" transform="translate(-2 6) rotate(62)"/>')
    return _glove(sh, '', **k)

def point_hand(**k):  # indicador esticado para +x, polegar por cima (-y), outros dedos dobrados
    sh = (CUFF + '<rect x="-16" y="-11" width="28" height="25" rx="11"/>'
          '<rect x="2" y="-13" width="36" height="10" rx="5"/>'
          '<ellipse cx="-1" cy="-12" rx="10" ry="6" transform="rotate(-12 -1 -12)"/>')
    return _glove(sh, '<path d="M4 3H11M4 9H10"/>', **k)

def thumbs_up(x, y, sc=1.0):  # joinha em coordenadas de tela: punho de lado, polegar para cima, punho embaixo
    sh = ('<rect x="-12" y="14" width="24" height="10" rx="4"/>'
          '<rect x="-15" y="-12" width="30" height="28" rx="11"/>'
          '<rect x="-13" y="-36" width="11" height="28" rx="5.5"/>')
    return _glove(sh, '<path d="M-1 -4H13M-1 3H13M-1 10H12"/>', x, y, 0, sc)

def _arm(d, start, end_pt, ctrl2, hand, cls, held="", R=27):
    sx, sy = start
    grp = (f'<g class="{cls}" style="transform-origin:{sx}px {sy}px">'
           f'<path d="{d}" fill="none" stroke="{K}" stroke-width="27" stroke-linecap="round"/>'
           f'<path d="{d}" fill="none" stroke="{ARM}" stroke-width="19" stroke-linecap="round"/>'
           f'{held}{hand}</g>')
    cid = uid()
    clip = (f'<clipPath id="{cid}"><path clip-rule="evenodd" d="M-100 -100H500V500H-100Z M{sx+R} {sy}A{R} {R} 0 1 0 {sx-R} {sy}A{R} {R} 0 1 0 {sx+R} {sy}Z"/></clipPath>')
    if R == 0: return '', '', grp
    return clip, grp, f'<g clip-path="url(#{cid})">{grp}</g>'

def _ang(c2, p3):
    return math.degrees(math.atan2(p3[1]-c2[1], p3[0]-c2[0]))

def _tip(c2, p3, ext):
    a = math.atan2(p3[1]-c2[1], p3[0]-c2[0]); return p3[0]+math.cos(a)*ext, p3[1]+math.sin(a)*ext

def arm_hand(start, c1, c2, end, kind, cls, held="", m=1, sc=1.0, R=27):
    d = f"M{start[0]} {start[1]}C{c1[0]} {c1[1]} {c2[0]} {c2[1]} {end[0]} {end[1]}"
    a = _ang(c2, end); hx, hy = _tip(c2, end, 18*sc)
    hand = {'fist': fist, 'open': open_hand, 'point': point_hand}[kind](x=hx, y=hy, rot=a, sc=sc, m=m)
    return _arm(d, start, end, c2, hand, cls, held, R)

def molinha_pose(pose):
    g = uid()
    face = {'c1': 'feliz', 'c2': 'feliz', 'c3': 'empolgada'}[pose]
    s = (MOL / f"molinha-{face}.svg").read_text(encoding="utf-8")
    rosto = re.search(r'<g id="rosto">(.*?)</g>\s*</g>\s*</svg>', s, re.S).group(1)
    rosto = re.sub(r"\s+", " ", rosto).strip(); rosto = re.sub(r'(\d+\.\d{2})\d+', r'\1', rosto)
    rosto = rosto.replace('<path d="M91 39', '<path transform="translate(0 17)" d="M91 39', 1)
    body = 'M78 111L259 87 119 169 255 224 87 285 255 350'
    LS, RS = (90, 174), (288, 226)
    wave = arm_hand(LS, (56, 182), (38, 160), (44, 128), 'open', 'g-wave', m=1, sc=.95)
    arms, extra = [], ""
    if pose == 'c1':
        arms.append(wave)
        mega = megafone().replace('<svg viewBox="0 0 210 140" focusable="false"', '<g').replace('</svg>', '</g>')
        held = f'<g transform="translate(184 152) rotate(-6) scale(.8) translate(-12 -70)">{mega}</g>'
        # braco curto saindo da ponta direita ate o cabo do megafone (mao segura o cabo por baixo)
        arms.append(arm_hand(RS, (338, 236), (306, 222), (266, 208), 'fist', 'g-vib', held=held, m=-1, sc=1.0, R=0))
    elif pose == 'c2':
        sheet = (f'<g transform="rotate(-8 40 262)"><rect x="10" y="236" width="54" height="46" rx="5" fill="#fff" stroke="{K}" stroke-width="4"/>'
                 f'<rect x="12" y="238" width="50" height="11" rx="3" fill="#1E9E57"/>'
                 f'<path d="M12 262H62M12 273H62M29 249V280M46 249V280" stroke="#8FCFA8" stroke-width="2.4" fill="none"/></g>')
        arms.append(arm_hand(LS, (52, 190), (34, 224), (42, 258), 'fist', 'g-still', held=sheet, m=-1, sc=1.05))
        # joinha do lado de fora, braco subindo pela direita
        d = "M288 226C326 232 344 214 340 190"
        hand = thumbs_up(338, 172, 1.05)
        arms.append(_arm(d, RS, None, None, hand, 'g-tap'))
        extra = (f'<g class="g-gl"><circle cx="124" cy="93" r="35" fill="#fff" fill-opacity=".16" stroke="#111" stroke-width="8"/><circle cx="190" cy="93" r="35" fill="#fff" fill-opacity=".16" stroke="#111" stroke-width="8"/>'
                 f'<path d="M160 86Q157 78 154 86" fill="none" stroke="#111" stroke-width="7" stroke-linecap="round"/>'
                 f'<path d="M86 84L66 72M228 84L248 72" fill="none" stroke="#111" stroke-width="6" stroke-linecap="round"/></g>')
    else:
        arms.append(wave)
        arms.append(arm_hand(RS, (318, 236), (330, 214), (344, 196), 'point', 'g-point', m=1, sc=1.0))
    defs = ''.join(a[0] for a in arms)
    behind = ''.join(a[1] for a in arms); front = ''.join(a[2] for a in arms)
    return (f'<svg viewBox="-8 8 388 380" focusable="false" style="overflow:visible"><defs><linearGradient id="{g}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFD33F"/><stop offset="1" stop-color="#FFC21A"/></linearGradient>{defs}</defs>'
            f'{behind}'
            f'<path d="{body}" fill="none" stroke="{K}" stroke-width="69" stroke-linecap="round" stroke-linejoin="round"/>'
            f'<path d="{body}" fill="none" stroke="url(#{g})" stroke-width="56" stroke-linecap="round" stroke-linejoin="round"/>'
            f'<g>{rosto}</g>{front}{extra}</svg>')
