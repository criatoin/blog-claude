"""
links_internos.py — Parágrafo "Veja também" no fim da matéria (AEO/SEO, 2026-12-14).

Liga cada matéria à página da categoria e à agenda do site (links internos ajudam o Google e os
assistentes de IA a entender a estrutura). É um acréscimo de navegação, não um fato: o run_releases
o junta ao HTML DEPOIS da checagem factual e antes da linha de créditos.

Link da categoria: GET /wp-json/wp/v2/categories/<id> (só leitura), com cache em .tmp/categorias_links.json.
Se a consulta falhar, o parágrafo leva só o link da agenda.
"""

import html as _html
import json
import sys
from pathlib import Path

import requests

PROJECT_DIR = Path(__file__).parent.parent
CACHE_FILE = PROJECT_DIR / ".tmp" / "categorias_links.json"
URL_AGENDA = "https://maisblog.com.br/agenda/"
ROTULO_AGENDA = "agenda cultural da região"


def _ler_cache() -> dict:
    try:
        d = json.loads(CACHE_FILE.read_text(encoding="utf-8"))
        return d if isinstance(d, dict) else {}
    except Exception:  # noqa: BLE001
        return {}


def _consultar_wp(cat_id: int) -> str:
    """GET da categoria no WordPress; devolve o link ou '' em qualquer falha."""
    try:
        from wp_publish import get_config
        wp_url, auth = get_config()
        r = requests.get(f"{wp_url}/wp-json/wp/v2/categories/{int(cat_id)}",
                         params={"_fields": "link"}, auth=auth, timeout=15)
        if r.ok:
            link = (r.json() or {}).get("link", "")
            return link if isinstance(link, str) and link.startswith("http") else ""
    except (Exception, SystemExit) as e:  # get_config encerra com SystemExit se faltar .env
        print(f"[links_internos] categoria {cat_id}: consulta falhou ({e})", file=sys.stderr)
    return ""


def link_categoria(cat_id: int) -> str:
    """URL pública da categoria (cache em .tmp); '' se não der para obter."""
    cache = _ler_cache()
    chave = str(cat_id)
    if cache.get(chave):
        return cache[chave]
    link = _consultar_wp(cat_id)
    if link:
        cache[chave] = link
        try:
            CACHE_FILE.parent.mkdir(parents=True, exist_ok=True)
            CACHE_FILE.write_text(json.dumps(cache, ensure_ascii=False, indent=2), encoding="utf-8")
        except OSError as e:
            print(f"[links_internos] cache não gravado ({e})", file=sys.stderr)
    return link


def paragrafo_veja_tambem(cat_id: int, categoria_nome: str, modo_agenda: bool = False) -> str:
    """
    HTML do parágrafo. Matéria normal: categoria + agenda. Modo agenda (release publicado na íntegra,
    que já é uma listagem): só o link da agenda.
    """
    agenda = f'<a href="{URL_AGENDA}">{ROTULO_AGENDA}</a>'
    link = "" if modo_agenda else link_categoria(cat_id)
    if link and categoria_nome:
        cat = f'<a href="{_html.escape(link, quote=True)}">mais de {_html.escape(categoria_nome)}</a>'
        return f"<p>Veja também: {cat} · {agenda}</p>"
    return f"<p>Veja também: {agenda}</p>"
