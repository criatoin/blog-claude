"""Gera as 18 peças dos banners (6 campanhas x 3 formatos) do plugin maisblog-banners.

Uso (a partir da pasta do plugin):  python tools/build.py
Saídas:
  templates/<campanha>-<formato>.html   fragmento HTML de cada peça ({{A}} = URL de assets/)
  assets/css/banners.css                CSS único, escopado em .mb-ban (+ zoom por faixa de largura)
Fontes: tools/src/*.css (base, toin, blog), tools/art.py + tools/molinha.py (SVGs inline), assets/img.
As fontes woff2 (assets/fonts) são geradas a partir dos TTF do Poppins com:  python tools/build.py --fontes <pasta-com-TTF>
Aprovado pelo Danillo em 15/12/2026 (protótipo storyboard rodada 2): visual e texto NÃO mudam.
"""
import importlib.util, pathlib, re, runpy as _rp, sys
ROOT = pathlib.Path(__file__).parent
PLUGIN = ROOT.parent
A = importlib.util.spec_from_file_location('art', str(ROOT / 'art.py'))
art = importlib.util.module_from_spec(A); A.loader.exec_module(art)
art.molinha_pose = _rp.run_path(str(ROOT / 'molinha.py'))['molinha_pose']
SRC = ROOT / "src"
CSS = {k: (SRC / f"{k}.css").read_text(encoding="utf-8") for k in ("base", "toin", "blog")}

def px(k, v):
    if isinstance(v, str): return v
    if k in ('r', 'tr'): return f'{v}deg'
    return f'{v}px'

def el(cls, inner, w, c=None, d=None, tag='span', lat=False, extra=''):
    """w: posição larga; c: dict compacto (None = oculto no compacto); lat: peça sem versão compacta."""
    st = [f'--{ {"fs": "wfs", "afs": "wafs"}.get(k, k) }:{px(k, v)}' for k, v in w.items()]
    klass = f'p {cls}'
    if not lat:
        if c is None: klass += ' hc'
        else: st += [f'--c{k}:{px(k, v)}' for k, v in c.items()]
    if d is not None: st.append(f'--d:{d}s')
    return f'<{tag} class="{klass}" style="{";".join(st)}"{extra}>{inner}</{tag}>'

HC = {}
ARIA = {
 'c1': 'Publicidade. TOIN: sistemas, automações e IA para tirar o trabalho desnecessário do caminho da sua operação. Conheça a TOIN.',
 'c2': 'Publicidade. TOIN: sistemas e automações sob medida que acabam com a gambiarra e com planilha demais. Vamos organizar isso?',
 'c3': 'Publicidade. TOIN: sites, sistemas, apps e IA sob medida para tirar sua ideia do papel. Bora conversar?',
 'c4': '+blog: tem muita coisa acontecendo por aqui. Descubra o que acontece na região. Explore o +blog.',
 'c5': '+blog: a cidade tem seus segredos. Tem lugar novo para descobrir. Descubra por aqui.',
 'c6': '+blog: seu próximo programa pode estar a poucos cliques. Veja a agenda.',
}
def wrap(brand, cid, fmt, url, under, top, hc, label, sponsored):
    H = {'largo': 250, 'lateral': 245, 'rodape': 104}[fmt]
    tgt = ' target="_blank" rel="sponsored noopener"' if sponsored else ''
    pub = '<span class="pub an-drop">Publicidade</span>' if sponsored else ''
    return (f'<aside class="mb-ban mb-{brand} f-{fmt} {cid}" aria-label="{label}" data-campanha="{cid}">'
            f'<a class="in" href="{url}"{tgt} aria-label="{ARIA[cid]}" style="--H:{H}px;--Hc:{hc}px"><span class="under">{under}</span>{top}{pub}</a></aside>')

def msgs(a, b):
    return f'<span class="m mA">{a}</span><span class="m mB">{b}</span>'
def tx(a, b, w, c=None, lat=False):
    return el('tx', msgs(a, b), w, c, lat=lat)
def H(inner): return f'<span class="h">{inner}</span>'
def AP(t): return f'<span class="ap">{t}</span>'

# ---------- peças TOIN ----------
def toin_url(i, path=''):
    return f"https://criatoin.com.br/{path}?utm_source=maisblog&amp;utm_medium=banner&amp;utm_campaign={i}"
LOGO = '<img src="{{A}}img/logo-toin.png" width="200" height="81" alt="TOIN" loading="lazy" decoding="async">'
def logo(w, c=None, lat=False): return el('logo an-fade', LOGO, w, c, d=.05, lat=lat)
def assin(w): return el('assin an-fade', 'Sistemas · Automações · IA', w, None, d=.05)
def blob(w, c=None, lat=False): return el('wrap-blob an-pop', '<span class="blob" style="position:absolute;inset:0"></span>', w, c, d=0, lat=lat)
def mol(pose, w, c=None, lat=False): return el('mol an-pop', art.molinha_pose(pose), w, c, d=.2, lat=lat, extra=' aria-hidden="true"')
def obj(svg, w, c=None, lat=False, d=.6, cls=''): return el(f'obj an-rise {cls}', svg, w, c, d=d, lat=lat, extra=' aria-hidden="true"')
def cta(txt, w, c=None, lat=False, d=.9): return el('ctaw an-rise', f'<span class="cta">{txt}</span>', w, c, d=d, lat=lat)
def tarja(txt, tr=-1.5, first=False, mt=False):
    s = ' style="margin-top:10px"' if mt else ''
    an = ' an-strip' if first else ''
    return f'<span class="tw"{s}><span class="tarja{an}" style="--d:.15s;--tr:{tr}deg">{txt}</span></span>'
def stamp(txt, w, c=None, lat=False, small=False):
    st = ' style="font-size:11px;padding:6px 9px 5px"' if small else ''
    return el('wrap-stamp an-drop', f'<span class="stamp"{st}>{txt}</span>', w, c, d=0, lat=lat)

TOIN = {}
def toin_camp(cid, url):
    def deco(fn):
        def run(fmt):
            under, top, hc = fn(fmt)
            return wrap('toin', cid, fmt, url, under, top, hc, 'Publicidade: TOIN', True)
        TOIN[cid] = run; return fn
    return deco
FULL = 'calc(100% - 32px)'
NW = lambda t: f'<span style="white-space:nowrap">{t}</span>'

# mensagens por campanha: (largo A, largo B, lateral A, lateral B, rodapé A, rodapé B)
def stack(*ls):
    rs=[-1.2,.8,-1,.6]
    return f'<span class="h tws">' + ''.join(tarja(t, rs[i%4]) for i,t in enumerate(ls)) + '</span>'
def rod_line(a, b): return H(f'{tarja(a, -1.2)} {NW(b)}')
TXT = {
 'c1': dict(
    lA=H(f'{tarja("URGENTE:", first=True)} sua operação está trabalhando mais do que deveria.') + AP('Sistemas, automações e IA para tirar o trabalho desnecessário do caminho.'),
    lB=H(f'A TOIN cria {tarja("sistemas, automações e IA", -1.2)} para sua operação render mais.'),
    sA=f'<span class="h tws">{tarja("Sua operação", -1.2)}{tarja("está pedindo", .8)}{tarja("socorro?", -1)}</span>', sB=stack('Sistemas,','automações e IA','sob medida.'),
    rA=rod_line('Menos trabalho desnecessário.', 'Mais operação.'), rB=rod_line('Sistemas, automações e IA', 'sob medida.')),
 'c2': dict(
    lA=H('Quantas planilhas são necessárias para fazer uma empresa funcionar?') + AP(tarja('A resposta deveria ser: nenhuma a mais.', -1.2, mt=True)),
    lB=H(f'A TOIN cria {tarja("sistemas e automações", -1.2)} que acabam com a gambiarra.'),
    sA=stack('Sua empresa','funciona no meio','de planilhas?'), sB=stack('A TOIN cria','sistemas e','automações','sob medida.'),
    rA=rod_line('Menos planilha.', 'Mais organização.'), rB=rod_line('Sistemas e automações', 'sob medida.')),
 'c3': dict(
    lA=H('Sabe aquela ideia que facilitaria a vida de todo mundo aí na empresa?') + AP(tarja('A gente pode construir.', -1.2, mt=True)),
    lB=H(f'{tarja("Sua ideia merece", -1.2)} {NW("sair do papel.")}') + AP('A TOIN cria sites, sistemas, apps e IA sob medida.'),
    sA=stack('Tem uma ideia','para melhorar','sua operação?'), sB=stack('A TOIN cria sites,','sistemas, apps','e IA sob medida.'),
    rA=H('Sua ideia merece sair do papel.'), rB=rod_line('Sites, sistemas, apps e IA', 'sob medida.')),
}
CTAT = {'c1': 'Conheça a TOIN', 'c2': 'Vamos organizar isso?', 'c3': 'Bora conversar?'}

def janela(w, c=None, d0=.8):
    items = ['Sites', 'Sistemas', 'Apps', 'Integrações', 'IA']
    li = ''.join(f'<li style="--d:{d0 + i*.45:.2f}s">{t}</li>' for i, t in enumerate(items))
    return el('win an-rise', f'<span class="wb"><i></i><i></i><i></i></span><ul>{li}</ul>', w, c, d=.6, tag='div')

@toin_camp('c1', toin_url('toin-plantao'))
def c1(fmt):
    t = TXT['c1']
    if fmt == 'largo':
        u = (blob({'x': -50, 'y': 10, 'w': 330, 'h': 250, 'r': -3}, {'x': -60, 'y': -70, 'w': 300, 'h': 230, 'r': -3})
             + stamp('PLANTÃO DA OPERAÇÃO', {'x': 560, 'y': 208, 'r': -4, 'w': 'max-content'}, {'x': 150, 'y': 100, 'r': -4, 'w': 'max-content'})
             + logo({'x': 846, 'y': 178, 'w': 92}, {'x': 270, 'y': 36, 'w': 84}) + assin({'x': 790, 'y': 222})
             + tx(t['lA'], t['lB'], {'x': 332, 'y': 30, 'w': 616, 'fs': 33, 'afs': 15}, {'x': 16, 'y': 170, 'w': 343, 'fs': 23, 'afs': 16})
             + el('ctaw an-rise', f'<span class="cta">{CTAT["c1"]}</span>', {'x': 334, 'b': 22, 'w': 'auto', 'r': -1}, {'x': 16, 'b': 16, 'w': FULL}, d=.9))
        return u, mol('c1', {'x': 0, 'y': -40, 'w': 262}, {'x': -2, 'y': -34, 'w': 168}), 380
    if fmt == 'lateral':
        u = (blob({'x': -30, 'y': 104, 'w': 190, 'h': 160, 'r': 4}, lat=True)
             + stamp('PLANTÃO DA OPERAÇÃO', {'x': 14, 'y': 158, 'r': -4, 'w': 'max-content'}, lat=True, small=True)
             + logo({'x': 20, 'y': 190, 'w': 66}, lat=True)
             + tx(t['sA'], t['sB'], {'x': 156, 'y': 50, 'w': 206, 'fs': 20}, lat=True)
             + cta(CTAT['c1'], {'x': 146, 'b': 14, 'w': 'auto', 'r': -1}, lat=True))
        return u, mol('c1', {'x': -2, 'y': -40, 'w': 152}, lat=True), 245
    u = (blob({'x': -40, 'y': -30, 'w': 270, 'h': 160, 'r': 2}, {'x': -40, 'y': -50, 'w': 150, 'h': 150, 'r': 2})
         + logo({'x': 852, 'y': 40, 'w': 84}, {'x': 14, 'y': 106, 'w': 60})
         + tx(t['rA'], t['rB'], {'x': 232, 'y': 28, 'w': 410, 'fs': 22}, {'x': 124, 'y': 30, 'w': 240, 'fs': 17})
         + cta(CTAT['c1'], {'x': 650, 'y': 29, 'w': 'auto', 'r': -1}, {'x': 16, 'b': 12, 'w': FULL}))
    return u, mol('c1', {'x': 4, 'y': -38, 'w': 132}, {'x': 2, 'y': -30, 'w': 116}), 192

@toin_camp('c2', toin_url('toin-gambiarras', 'automacoes'))
def c2(fmt):
    t = TXT['c2']
    if fmt == 'largo':
        u = (blob({'x': -50, 'y': 10, 'w': 330, 'h': 250, 'r': -3}, {'x': -60, 'y': -70, 'w': 300, 'h': 230, 'r': -3})
             + obj(art.planilhas(), {'x': 232, 'y': 78, 'w': 160, 'r': 3}, {'x': 150, 'y': 62, 'w': 150, 'r': 3})
             + logo({'x': 846, 'y': 178, 'w': 92}, {'x': 270, 'y': 30, 'w': 84}) + assin({'x': 790, 'y': 222})
             + tx(t['lA'], t['lB'], {'x': 410, 'y': 30, 'w': 538, 'fs': 29, 'afs': 22}, {'x': 16, 'y': 170, 'w': 343, 'fs': 22, 'afs': 19})
             + cta(CTAT['c2'], {'x': 412, 'b': 22, 'w': 'auto', 'r': -1}, {'x': 16, 'b': 16, 'w': FULL}))
        return u, mol('c2', {'x': 0, 'y': -40, 'w': 262}, {'x': -2, 'y': -34, 'w': 168}), 410
    if fmt == 'lateral':
        u = (blob({'x': -30, 'y': 104, 'w': 190, 'h': 160, 'r': 4}, lat=True)
             + obj(art.planilhas(), {'x': 8, 'y': 128, 'w': 100, 'r': 4}, lat=True)
             + logo({'x': 20, 'y': 206, 'w': 58}, lat=True)
             + tx(t['sA'], t['sB'], {'x': 144, 'y': 38, 'w': 216, 'fs': 21}, lat=True)
             + cta(CTAT['c2'], {'x': 138, 'b': 14, 'w': 'auto', 'r': -1}, lat=True))
        return u, mol('c2', {'x': -2, 'y': -40, 'w': 152}, lat=True), 245
    u = (blob({'x': -40, 'y': -30, 'w': 270, 'h': 160, 'r': 2}, {'x': -40, 'y': -50, 'w': 150, 'h': 150, 'r': 2})
         + obj(art.planilhas(), {'x': 124, 'y': 26, 'w': 84, 'r': 3}, {'x': 118, 'y': 8, 'w': 70, 'r': 3})
         + logo({'x': 852, 'y': 40, 'w': 84}, {'x': 14, 'y': 106, 'w': 60})
         + tx(t['rA'], t['rB'], {'x': 232, 'y': 26, 'w': 350, 'fs': 24}, {'x': 190, 'y': 30, 'w': 174, 'fs': 17})
         + cta(CTAT['c2'], {'x': 596, 'y': 29, 'w': 'auto', 'r': -1}, {'x': 16, 'b': 12, 'w': FULL}))
    return u, mol('c2', {'x': 4, 'y': -38, 'w': 132}, {'x': 2, 'y': -30, 'w': 116}), 192

@toin_camp('c3', toin_url('toin-ideia'))
def c3(fmt):
    t = TXT['c3']
    if fmt == 'largo':
        u = (blob({'x': -50, 'y': 10, 'w': 330, 'h': 250, 'r': -3}, {'x': -60, 'y': -70, 'w': 300, 'h': 230, 'r': -3})
             + obj(art.lampada(), {'x': 268, 'y': 20, 'w': 84}, {'x': 30, 'y': 152, 'w': 54}, cls='obj-lamp')
             + logo({'x': 360, 'y': 182, 'w': 84}, {'x': 100, 'y': 176, 'w': 70}) + assin({'x': 362, 'y': 222})
             + tx(t['lA'], t['lB'], {'x': 362, 'y': 24, 'w': 350, 'fs': 25, 'afs': 21}, {'x': 16, 'y': 224, 'w': 343, 'fs': 22, 'afs': 19})
             + janela({'x': 736, 'y': 14, 'w': 214}, {'x': 196, 'y': 34, 'w': 166})
             + cta('Bora conversar?', {'x': 738, 'b': 20, 'w': 'auto', 'r': -1}, {'x': 16, 'b': 16, 'w': FULL}))
        return u, mol('c3', {'x': 0, 'y': -40, 'w': 262}, {'x': -2, 'y': -34, 'w': 168}), 428
    if fmt == 'lateral':
        u = (blob({'x': -30, 'y': 104, 'w': 190, 'h': 160, 'r': 4}, lat=True)
             + obj(art.lampada(), {'x': 28, 'y': 122, 'w': 58}, lat=True, cls='obj-lamp')
             + logo({'x': 20, 'y': 204, 'w': 58}, lat=True)
             + tx(t['sA'], t['sB'], {'x': 144, 'y': 38, 'w': 216, 'fs': 21}, lat=True)
             + cta(CTAT['c3'], {'x': 150, 'b': 14, 'w': 'auto', 'r': -1}, lat=True))
        return u, mol('c3', {'x': -2, 'y': -40, 'w': 152}, lat=True), 245
    u = (blob({'x': -40, 'y': -30, 'w': 270, 'h': 160, 'r': 2}, {'x': -40, 'y': -50, 'w': 150, 'h': 150, 'r': 2})
         + obj(art.lampada(), {'x': 142, 'y': 16, 'w': 58}, {'x': 120, 'y': 10, 'w': 44}, cls='obj-lamp')
         + logo({'x': 852, 'y': 40, 'w': 84}, {'x': 14, 'y': 106, 'w': 60})
         + tx(t['rA'], t['rB'], {'x': 232, 'y': 26, 'w': 396, 'fs': 26}, {'x': 172, 'y': 30, 'w': 192, 'fs': 17})
         + cta(CTAT['c3'], {'x': 650, 'y': 29, 'w': 'auto', 'r': -1}, {'x': 16, 'b': 12, 'w': FULL}))
    return u, mol('c3', {'x': 4, 'y': -38, 'w': 132}, {'x': 2, 'y': -30, 'w': 116}), 192

# ---------- peças +blog ----------
BL = 'https://maisblog.com.br'
URL = {'c4': BL + '/', 'c5': BL + '/categorias/comida/', 'c6': BL + '/agenda/'}
SETS = {
 'c4': [[6649, 5039, 3815], [6503, 2301, 3697], [3300, 5097, 3722], [3905, 5433, 2339]],
 'c5': [[2636, 4110, 3948], [6070, 3822, 6078], [5309, 4035, 1621], [4147, 1848, 3751]],
 'c6': [[4679, 2554, 2320], [5298, 3385, 2745], [5919, 2438, 1471], [3308, 3345, 3348]],
}
def imgs(ids): return ''.join(f'<img src="{{{{A}}}}img/p{i}.webp" width="360" height="203" alt="" loading="lazy" decoding="async" style="--k:{k}">' for k, i in enumerate(ids))
def ph(ids, w, c=None, v='', tape='', lat=False, d=.3, o=0):
    t = f'<i class="fita {tape}" style="--tr:{-7 if w.get("r", 0) >= 0 else 6}deg"></i>'
    w = {**w, 'o': f'{o}s'}
    return el(f'ph an-pop {v}', f'<span class="rot">{imgs(ids)}</span>{t}', w, c, d=d, lat=lat, extra=' aria-hidden="true"')
def lchip(w, c=None, lat=False):
    return el('lchip an-fade', '<span class="lc"><img src="{{A}}img/logo-blog-branco.png" width="300" height="101" alt="+blog" loading="lazy" decoding="async"></span>', w, c, d=.05, lat=lat)
def bcta(txt, w, c=None, lat=False, d=.9): return el('ctaw an-rise', f'<span class="cta">{txt}</span>', w, c, d=d, lat=lat)
def bs(txt, tr, cls='', fs=None, mt=False, first=False):
    st = f';font-size:{fs}px' if fs else ''
    s = ' style="margin-top:10px"' if mt else ''
    an = ' an-strip' if first else ''
    return f'<span class="tw"{s}><span class="tarja{an} {cls}" style="--d:.1s;--tr:{tr}deg{st}">{txt}</span></span>'
def deco(svg, w, c=None, lat=False, d=.8, cls=''): return el(f'doo an-pop {cls}', svg, w, c, d=d, lat=lat, extra=' aria-hidden="true"')
def ticket(txt, w, c=None, lat=False, d=.9):
    return el('tk an-rise', f'<span class="ticket"><i></i><b>{txt}</b></span>', w, c, d=d, lat=lat)

BLOG = {}
def blog_camp(cid):
    def dec(fn):
        def run(fmt):
            under, top, hc = fn(fmt)
            return wrap('blog', cid, fmt, URL[cid], under, top, hc, '+blog', False)
        BLOG[cid] = run; return fn
    return dec
RLC = {'x': 252, 'y': 100, 'w': 108}
RTC = {'x': 172, 'y': 14, 'w': 192, 'fs': 17}
RCTC = {'x': 16, 'b': 12, 'w': 'auto'}
def head3(a, b, c, fsl=26): return bs(a, -1.4, first=True) + bs(b, 1) + bs(c, -1.2, 'l', fsl, mt=True)

BT = {
 'c4': dict(lA=head3('Tem muita coisa', 'acontecendo por aqui.', 'Você está sabendo?', 25), lB=bs('Descubra o que acontece na região.', -1.2),
            sA=bs('Você está sabendo o que acontece por aqui?', -1.2), sB=bs('Descubra o que acontece na região.', -1.2),
            rA=bs('Descubra o que acontece na região.', -1.2), rB=bs('Você está sabendo o que acontece por aqui?', -1.2), cta='Explore o +blog'),
 'c5': dict(lA=head3('A cidade tem', 'seus segredos.', 'A gente gosta de descobrir.', 25), lB=bs('Tem lugar novo para descobrir.', -1.2),
            sA=bs('Você conhece esse cantinho da cidade?', -1.2), sB=bs('Tem lugar novo para descobrir.', -1.2),
            rA=bs('Tem lugar novo para descobrir.', -1.2), rB=bs('Você conhece esse cantinho da cidade?', -1.2), cta='Descubra por aqui'),
 'c6': dict(lA=bs('Seu próximo programa', -1.4, first=True) + bs('pode estar', 1) + bs('a poucos cliques.', -1), lB=bs('Tem programa esperando por você.', -1.2),
            sA=bs('Já sabe o que vai fazer neste fim de semana?', -1.2), sB=bs('Tem programa esperando por você.', -1.2),
            rA=bs('Tem programa esperando por você.', -1.2), rB=bs('Já sabe o que vai fazer neste fim de semana?', -1.2), cta='Veja a agenda'),
}

@blog_camp('c4')
def c4(fmt):
    t = BT['c4']; S = SETS['c4']
    if fmt == 'largo':
        u = (ph(S[0], {'x': 556, 'y': 16, 'w': 196, 'r': -5}, {'x': 8, 'y': 16, 'w': 138, 'r': -5}, d=.3, o=0)
             + ph(S[1], {'x': 744, 'y': 30, 'w': 204, 'r': 4}, {'x': 116, 'y': 30, 'w': 150, 'r': 4}, v='v2', tape='l', d=.4, o=.7)
             + ph(S[2], {'x': 596, 'y': 126, 'w': 180, 'r': 3}, {'x': 244, 'y': 10, 'w': 122, 'r': 3}, d=.5, o=1.4)
             + ph(S[3], {'x': 792, 'y': 136, 'w': 156, 'r': -4}, None, v='v2', d=.6, o=2.1)
             + deco(art.estrela(), {'x': 506, 'y': 108, 'w': 64, 'r': 12}, None, d=.8, cls='d-star')
             + lchip({'x': 244, 'y': 188, 'w': 150, 'r': -2}, {'x': 16, 'y': 252, 'w': 124, 'r': -2})
             + tx(t['lA'], t['lB'], {'x': 28, 'y': 20, 'w': 520, 'fs': 32}, {'x': 16, 'y': 134, 'w': 343, 'fs': 25})
             + bcta(t['cta'], {'x': 30, 'b': 16, 'w': 'auto', 'r': -1}, {'x': 16, 'b': 16, 'w': FULL}))
        return u, '', 372
    if fmt == 'lateral':
        u = (ph(S[0], {'x': 14, 'y': 14, 'w': 150, 'r': -5}, lat=True, d=.3, o=0)
             + ph(S[1], {'x': 134, 'y': 24, 'w': 160, 'r': 4}, v='v2', tape='l', lat=True, d=.4, o=.7)
             + ph(S[2], {'x': 262, 'y': 10, 'w': 100, 'r': 6}, lat=True, d=.5, o=1.4)
             + tx(t['sA'], t['sB'], {'x': 14, 'y': 112, 'w': 342, 'fs': 20}, lat=True)
             + bcta(t['cta'], {'x': 16, 'b': 14, 'w': 'auto', 'r': -1}, lat=True)
             + lchip({'x': 232, 'y': 186, 'w': 124, 'r': -2}, lat=True))
        return u, '', 245
    u = (ph(S[0], {'x': 26, 'y': 16, 'w': 126, 'r': -5}, {'x': 10, 'y': 16, 'w': 86, 'r': -5}, d=.3, o=0)
         + ph(S[1], {'x': 124, 'y': 26, 'w': 112, 'r': 4}, {'x': 72, 'y': 28, 'w': 86, 'r': 4}, v='v2', d=.4, o=.7)
         + lchip({'x': 856, 'y': 24, 'w': 104, 'r': -2}, RLC)
         + tx(t['rA'], t['rB'], {'x': 268, 'y': 24, 'w': 360, 'fs': 25}, RTC)
         + bcta(t['cta'], {'x': 650, 'y': 28, 'w': 'auto', 'r': -1}, RCTC))
    return u, '', 158

LENTE = lambda ids: f'<span class="cabo"></span><span class="ring">{imgs(ids)}</span>'
def lente(ids, w, c=None, lat=False, d=.25):
    return el('lente an-pop', LENTE(ids), w, c, d=d, lat=lat, extra=' aria-hidden="true"')

@blog_camp('c5')
def c5(fmt):
    t = BT['c5']; S = SETS['c5']
    if fmt == 'largo':
        u = (el('map an-fade', art.mapa(), {'x': 0, 'y': 0, 'w': 980, 'h': 250}, {'x': 0, 'y': 0, 'w': 375, 'h': 330}, extra=' aria-hidden="true"')
             + lente(S[0], {'x': 32, 'y': 26, 'w': 188, 'h': 188}, {'x': 14, 'y': 14, 'w': 138, 'h': 138})
             + deco(art.pin(), {'x': 178, 'y': 12, 'w': 54, 'r': 10}, {'x': 126, 'y': 6, 'w': 40, 'r': 10}, d=.7, cls='d-pin')
             + ph(S[1], {'x': 710, 'y': 18, 'w': 210, 'r': 4}, {'x': 168, 'y': 22, 'w': 120, 'r': 4}, v='v2', tape='l', d=.4, o=.7)
             + ph(S[2], {'x': 770, 'y': 128, 'w': 176, 'r': -3}, {'x': 252, 'y': 56, 'w': 110, 'r': -3}, d=.5, o=1.4)
             + ph(S[3], {'x': 640, 'y': 150, 'w': 120, 'r': 5}, None, v='v2', d=.6, o=2.1)
             + lchip({'x': 470, 'y': 186, 'w': 150, 'r': -2}, {'x': 16, 'y': 252, 'w': 124, 'r': -2})
             + tx(t['lA'], t['lB'], {'x': 252, 'y': 20, 'w': 420, 'fs': 33}, {'x': 16, 'y': 160, 'w': 343, 'fs': 25})
             + bcta(t['cta'], {'x': 254, 'b': 16, 'w': 'auto', 'r': -1}, {'x': 16, 'b': 16, 'w': FULL}))
        return u, '', 380
    if fmt == 'lateral':
        u = (el('map an-fade', art.mapa(370, 245), {'x': 0, 'y': 0, 'w': 370, 'h': 245}, lat=True, extra=' aria-hidden="true"')
             + lente(S[0], {'x': 14, 'y': 14, 'w': 112, 'h': 112}, lat=True)
             + deco(art.pin(), {'x': 106, 'y': 8, 'w': 36, 'r': 10}, lat=True, d=.7, cls='d-pin')
             + ph(S[1], {'x': 190, 'y': 16, 'w': 162, 'r': 4}, v='v2', tape='l', lat=True, d=.4, o=.7)
             + tx(t['sA'], t['sB'], {'x': 14, 'y': 128, 'w': 342, 'fs': 20}, lat=True)
             + bcta(t['cta'], {'x': 16, 'b': 14, 'w': 'auto', 'r': -1}, lat=True)
             + lchip({'x': 232, 'y': 188, 'w': 124, 'r': -2}, lat=True))
        return u, '', 245
    u = (lente(S[0], {'x': 30, 'y': 6, 'w': 98, 'h': 98}, {'x': 14, 'y': 10, 'w': 78, 'h': 78})
         + deco(art.pin(), {'x': 112, 'y': 14, 'w': 34, 'r': 10}, {'x': 86, 'y': 6, 'w': 30, 'r': 10}, d=.7, cls='d-pin')
         + lchip({'x': 856, 'y': 24, 'w': 104, 'r': -2}, RLC)
         + tx(t['rA'], t['rB'], {'x': 190, 'y': 24, 'w': 420, 'fs': 27}, RTC)
         + bcta(t['cta'], {'x': 636, 'y': 28, 'w': 'auto', 'r': -1}, RCTC))
    return u, '', 158

@blog_camp('c6')
def c6(fmt):
    t = BT['c6']; S = SETS['c6']
    if fmt == 'largo':
        u = (ph(S[0], {'x': 28, 'y': 22, 'w': 190, 'r': -5}, {'x': 12, 'y': 14, 'w': 124, 'r': -5}, d=.3, o=0)
             + ph(S[1], {'x': 168, 'y': 104, 'w': 190, 'r': 4}, {'x': 120, 'y': 30, 'w': 124, 'r': 4}, v='v2', tape='l', d=.4, o=.7)
             + ph(S[2], {'x': 214, 'y': 16, 'w': 150, 'r': -2}, {'x': 232, 'y': 12, 'w': 124, 'r': 3}, d=.5, o=1.4)
             + deco(art.claquete(), {'x': 12, 'y': 150, 'w': 92, 'r': -8}, None, d=.8)
             + deco(art.calendario(), {'x': 850, 'y': 14, 'w': 92, 'r': 7}, None, d=.7)
             + deco(art.pipoca(), {'x': 858, 'y': 112, 'w': 80, 'r': -6}, None, d=.9)
             + lchip({'x': 680, 'y': 188, 'w': 150, 'r': -2}, {'x': 16, 'y': 248, 'w': 124, 'r': -2})
             + tx(t['lA'], t['lB'], {'x': 392, 'y': 20, 'w': 440, 'fs': 30}, {'x': 16, 'y': 134, 'w': 343, 'fs': 23})
             + ticket(t['cta'], {'x': 394, 'b': 18, 'w': 'auto'}, {'x': 16, 'b': 16, 'w': FULL})
             + deco(art.cursor(), {'x': 598, 'y': 212, 'w': 30, 'r': -8}, None, d=1.2, cls='d-cur'))
        return u, '', 368
    if fmt == 'lateral':
        u = (ph(S[0], {'x': 14, 'y': 14, 'w': 150, 'r': -5}, lat=True, d=.3, o=0)
             + ph(S[1], {'x': 138, 'y': 22, 'w': 150, 'r': 4}, v='v2', tape='l', lat=True, d=.4, o=.7)
             + deco(art.calendario(), {'x': 288, 'y': 12, 'w': 66, 'r': 7}, lat=True, d=.7)
             + tx(t['sA'], t['sB'], {'x': 14, 'y': 112, 'w': 342, 'fs': 20}, lat=True)
             + ticket(t['cta'], {'x': 16, 'b': 14, 'w': 'auto'}, lat=True)
             + lchip({'x': 244, 'y': 188, 'w': 112, 'r': -2}, lat=True))
        return u, '', 245
    u = (ph(S[0], {'x': 28, 'y': 18, 'w': 110, 'r': -5}, {'x': 12, 'y': 16, 'w': 100, 'r': -5}, d=.3, o=0)
         + deco(art.claquete(), {'x': 126, 'y': 36, 'w': 58, 'r': 8}, {'x': 108, 'y': 30, 'w': 52, 'r': 8}, d=.8)
         + lchip({'x': 856, 'y': 24, 'w': 104, 'r': -2}, RLC)
         + tx(t['rA'], t['rB'], {'x': 204, 'y': 24, 'w': 390, 'fs': 24}, RTC)
         + ticket(t['cta'], {'x': 616, 'y': 26, 'w': 'auto'}, {'x': 16, 'b': 12, 'w': 'auto'}))
    return u, '', 158

# ---------- exportação das peças ----------
def exportar_pecas():
    out = PLUGIN / "templates"; out.mkdir(exist_ok=True)
    n = 0
    for cid, fn in {**TOIN, **BLOG}.items():
        for fmt in ('largo', 'lateral', 'rodape'):
            html = re.sub(r'\s*\n\s*', '', fn(fmt)).strip()
            (out / f"{cid}-{fmt}.html").write_text(html, encoding="utf-8", newline="\n")
            n += 1
    return n

# ---------- CSS: escopo .mb-ban, @font-face próprio e zoom por faixa de largura ----------
FONT_FACES = ''.join(
    f'@font-face{{font-family:"MB Poppins";font-weight:{w};font-style:normal;font-display:swap;src:url(../fonts/mb-poppins-{w}.woff2) format("woff2")}}'
    for w in (500, 600, 700, 800))

def _blocos(css):
    """Divide o CSS em (cabeçalho, corpo) de primeiro nível."""
    i, n, out = 0, len(css), []
    while i < n:
        j = css.find('{', i)
        if j < 0: break
        head = css[i:j].strip()
        d, k = 1, j + 1
        while d and k < n:
            c = css[k]
            if c == '"' or c == "'":                      # pula strings (data: URIs têm chaves/aspas)
                q = c; k += 1
                while k < n and css[k] != q: k += 1
            elif c == '(':                                 # pula url( ... ) sem aspas
                m = css.find(')', k)
                if 'url(' in css[max(0, k - 3):k + 1] and css[k + 1] not in '"\'': k = m
            elif c == '{': d += 1
            elif c == '}': d -= 1
            k += 1
        out.append((head, css[j + 1:k - 1]))
        i = k
    return out

def _sel(s):
    s = s.strip()
    if s.startswith('.sb-'): return '.mb-' + s[4:]
    if s == '.sb' or s.startswith(('.sb ', '.sb:', '.sb.')): return '.mb-ban' + s[3:]
    if s.startswith('.f-'): return '.mb-ban' + s
    return '.mb-ban ' + s

def _escopo(css):
    out = []
    for head, body in _blocos(css):
        if head.startswith('@font-face') or head.startswith('@keyframes'):
            out.append(f'{head}{{{body}}}')
        elif head.startswith('@'):                         # @media / @container / @supports
            out.append(f'{head}{{{_escopo(body)}}}')
        else:
            sels = []
            for x in re.split(r',(?![^(]*\))', head):      # vírgulas fora de parênteses
                sels.append(_sel(x))
            out.append(f'{",".join(sels)}{{{body}}}')
    return ''.join(out)

def _frames(css):
    nomes = re.findall(r'@keyframes\s+([\w-]+)', css)
    def troca(m):
        v = m.group(0)
        for nm in nomes: v = re.sub(r'(?<![\w-])' + re.escape(nm) + r'(?![\w-])', 'mbk-' + nm, v)
        return v
    css = re.sub(r'@keyframes\s+[\w-]+', lambda m: '@keyframes mbk-' + m.group(0).split()[1], css)
    css = re.sub(r'animation(-name)?\s*:[^;}]+', troca, css)
    return css

def _zoom():
    """Faixas de largura entre os dois layouts aprovados (980 e 375): a peça é reduzida/ampliada com zoom.
    >= 960: layout largo sem zoom; 700-959: largo com zoom (largura/980); < 700: compacto com zoom (largura/375, entre .85 e 1,2)."""
    r = []
    sel = '.mb-ban.f-largo .in,.mb-ban.f-rodape .in'
    for lo in range(700, 960, 20):
        z = (lo + 10) / 980
        r.append(f'@container (min-width:{lo}px) and (max-width:{lo + 19}px){{{sel}{{zoom:{z:.3f}}}}}')
    for lo in range(320, 450, 10):
        z = min(max((lo + 5) / 375, .85), 1.2)
        hi = lo + 9 if lo < 440 else 699
        r.append(f'@container (min-width:{lo}px) and (max-width:{hi}px){{{sel}{{zoom:{z:.3f}}}}}')
    r.append(f'@container (max-width:319px){{{sel}{{zoom:.85}}}}')
    # lateral (370 px): em coluna mais estreita (tablet) a peça encolhe com o contêiner
    lat = '.mb-ban.f-lateral .in'
    for lo in range(190, 370, 10):
        r.append(f'@container (min-width:{lo}px) and (max-width:{lo + 9}px){{{lat}{{zoom:{(lo + 5) / 370:.3f}}}}}')
    r.append(f'@container (max-width:189px){{{lat}{{zoom:.5}}}}')
    r.append(f'@container (min-width:450px) and (max-width:699px){{{sel}{{zoom:1.2}}}}')
    return ''.join(r)

def compilar_css():
    base = CSS['base']
    base = re.sub(r'@font-face\{[^}]*\}\s*', '', base)                  # as @font-face do protótipo (TTF) saem
    base = base.replace('@container (max-width:959px)', '@container (max-width:699px)')   # compacto só abaixo de 700 px
    bruto = re.sub(r'/\*.*?\*/', '', base + CSS['toin'] + CSS['blog'], flags=re.S)   # tira comentários
    bruto = bruto.replace('font-family:Poppins,', 'font-family:"MB Poppins",Poppins,')
    css = _frames(_escopo(bruto))
    # Sem zoom o elemento .in tem largura de 100% do contêiner, então o zoom escala só o conteúdo.
    extra = ('.mb-slot{display:block;max-width:980px;margin-left:auto;margin-right:auto}'
             '.mb-slot[data-formato="lateral"]{max-width:370px}'
             '.mb-slot>template{display:none}')
    final = FONT_FACES + css + _zoom() + extra
    (PLUGIN / "assets" / "css").mkdir(parents=True, exist_ok=True)
    (PLUGIN / "assets" / "css" / "banners.css").write_text(final, encoding="utf-8", newline="\n")
    return len(final)

def fontes(pasta):
    from fontTools import subset
    nomes = {500: 'Medium', 600: 'SemiBold', 700: 'Bold', 800: 'ExtraBold'}
    for w, nm in nomes.items():
        opt = subset.Options(); opt.flavor = 'woff2'; opt.layout_features = ['kern', 'liga', 'calt']; opt.desubroutinize = True
        f = subset.load_font(str(pathlib.Path(pasta) / f'Poppins-{nm}.ttf'), opt)
        sub = subset.Subsetter(opt)
        sub.populate(unicodes=list(range(0x20, 0x7F)) + list(range(0xA0, 0x100)) + [0x2013, 0x2014, 0x2018, 0x2019, 0x201C, 0x201D, 0x2022, 0x2026, 0x20AC, 0x2122])
        sub.subset(f)
        subset.save_font(f, str(PLUGIN / 'assets' / 'fonts' / f'mb-poppins-{w}.woff2'), opt)

if __name__ == '__main__':
    if len(sys.argv) > 2 and sys.argv[1] == '--fontes':
        fontes(sys.argv[2]); print('fontes ok')
    else:
        print('pecas', exportar_pecas(), 'css', compilar_css())
