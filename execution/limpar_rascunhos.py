"""
limpar_rascunhos.py — Classifica o backlog de rascunhos do pipeline e (opcionalmente) manda para a lixeira.

PADRÃO = SÓ LISTAR (GET). Gera .tmp/backlog_rascunhos.csv e imprime a contagem por classe.

Classes (uma por rascunho, nesta precedência):
  vazio           menos de 50 palavras de texto puro
  evento_passado  todas as datas do texto já passaram (triagem.evento_passado, ano resolvido pela data do rascunho)
  repetido        existe post PUBLICADO parecido, ou rascunho mais NOVO parecido (fica o mais recente/publicado)
  manter          o resto

Uso:
    python execution/limpar_rascunhos.py                      # lista
    python execution/limpar_rascunhos.py --executar --classes vazio,evento_passado --confirmo
        # move para a LIXEIRA (DELETE sem force; dá para restaurar no WP) só as classes pedidas.
        # Exige --classes E --confirmo. Nunca apaga a classe 'manter'.
"""

import argparse
import csv
import html
import re
import sys
from datetime import date, datetime
from pathlib import Path

import requests

SCRIPT_DIR = Path(__file__).resolve().parent
PROJECT_DIR = SCRIPT_DIR.parent
sys.path.insert(0, str(SCRIPT_DIR))

import triagem  # noqa: E402

CSV_PATH = PROJECT_DIR / ".tmp" / "backlog_rascunhos.csv"
MIN_PALAVRAS = 50
CLASSES = ("vazio", "evento_passado", "repetido", "manter")
CLASSES_EXECUTAVEIS = ("vazio", "evento_passado", "repetido")   # 'manter' nunca vai para a lixeira


# ─── Funções puras ──────────

def texto_puro(html_str: str) -> str:
    return re.sub(r"\s+", " ", html.unescape(re.sub(r"<[^>]+>", " ", html_str or ""))).strip()


def _data(p: dict) -> date | None:
    try:
        return datetime.fromisoformat(str(p.get("date", ""))[:19]).date()
    except ValueError:
        return None


def classificar(rascunhos: list[dict], publicados: list[dict], hoje: date) -> list[dict]:
    """
    rascunhos: [{id, date, title, content (HTML), link}]; publicados: [{id, title, date, status, link}].
    Devolve [{id, data, titulo, classe, motivo, link}] na ordem dos rascunhos.
    """
    info = {}
    for r in rascunhos:
        texto = texto_puro(r.get("content", ""))
        info[r["id"]] = {"texto": texto, "palavras": len(texto.split()), "data": _data(r)}

    # candidatos a "mais novo": só rascunhos com conteúdo de verdade
    cheios = [r for r in rascunhos if info[r["id"]]["palavras"] >= MIN_PALAVRAS]
    pub = [{"id": p["id"], "title": p.get("title", ""), "status": "publish"} for p in publicados]

    saida = []
    for r in rascunhos:
        i = info[r["id"]]
        classe, motivo = "manter", ""
        if i["palavras"] < MIN_PALAVRAS:
            classe, motivo = "vazio", f"{i['palavras']} palavras de texto"
        elif triagem.evento_passado(i["texto"], {}, hoje, referencia=i["data"]):
            classe, motivo = "evento_passado", "todas as datas do texto já passaram"
        else:
            parecido = triagem.assunto_repetido(r.get("title", ""), {}, pub)
            if parecido:
                classe, motivo = "repetido", f"já publicado: #{parecido['id']} {parecido['title'][:60]}"
            else:
                mais_novos = [{"id": o["id"], "title": o.get("title", ""), "status": "draft"} for o in cheios
                              if o["id"] != r["id"] and (info[o["id"]]["data"], o["id"]) > (i["data"], r["id"])]
                parecido = triagem.assunto_repetido(r.get("title", ""), {}, mais_novos)
                if parecido:
                    classe, motivo = "repetido", f"rascunho mais novo: #{parecido['id']} {parecido['title'][:60]}"
        saida.append({"id": r["id"], "data": str(i["data"] or ""), "titulo": html.unescape(r.get("title", "")),
                      "classe": classe, "motivo": motivo, "link": r.get("link", "")})
    return saida


def contar(linhas: list[dict]) -> dict[str, int]:
    return {c: sum(1 for x in linhas if x["classe"] == c) for c in CLASSES}


def gravar_csv(linhas: list[dict], caminho: Path | None = None) -> None:
    caminho = caminho or CSV_PATH
    caminho.parent.mkdir(parents=True, exist_ok=True)
    with caminho.open("w", encoding="utf-8-sig", newline="") as f:
        w = csv.writer(f)
        w.writerow(["id", "data", "titulo", "classe", "motivo", "link_edicao"])
        for x in linhas:
            w.writerow([x["id"], x["data"], x["titulo"], x["classe"], x["motivo"], x["link"]])


# ─── WordPress (leitura; DELETE só com --executar) ──────────

def _config():
    import wp_publish
    return wp_publish.get_config()


def _paginar(wp_url, auth, params: dict) -> list[dict]:
    itens, pagina = [], 1
    while True:
        resp = requests.get(f"{wp_url}/wp-json/wp/v2/posts", params={**params, "per_page": 100, "page": pagina},
                            auth=auth, timeout=60)
        if resp.status_code == 400 and pagina > 1:
            break
        resp.raise_for_status()
        itens += resp.json()
        if pagina >= int(resp.headers.get("X-WP-TotalPages", 1) or 1):
            break
        pagina += 1
    return itens


def buscar_rascunhos() -> tuple[list[dict], list[dict], str]:
    """(rascunhos do autor autenticado, publicados desde o 1º rascunho, wp_url). Só GET."""
    wp_url, auth = _config()
    eu = requests.get(f"{wp_url}/wp-json/wp/v2/users/me", params={"_fields": "id,name"}, auth=auth, timeout=30)
    eu.raise_for_status()
    autor = eu.json()["id"]
    brutos = _paginar(wp_url, auth, {"status": "draft", "author": autor, "context": "edit",
                                     "_fields": "id,date,title,content,link"})
    rascunhos = []
    for p in brutos:
        t, c = p.get("title") or {}, p.get("content") or {}
        rascunhos.append({
            "id": p["id"], "date": p.get("date", ""),
            "title": t.get("raw") or t.get("rendered") or "" if isinstance(t, dict) else str(t),
            "content": c.get("raw") or c.get("rendered") or "" if isinstance(c, dict) else str(c),
            "link": f"{wp_url}/wp-admin/post.php?post={p['id']}&action=edit",
        })
    publicados = []
    if rascunhos:
        desde = min(r["date"] for r in rascunhos if r["date"])[:10] + "T00:00:00"
        for p in _paginar(wp_url, auth, {"status": "publish", "after": desde, "context": "edit",
                                         "_fields": "id,date,title"}):
            t = p.get("title") or {}
            publicados.append({"id": p["id"], "date": p.get("date", ""),
                               "title": t.get("raw") or t.get("rendered") or "" if isinstance(t, dict) else str(t)})
    return rascunhos, publicados, wp_url


def mover_para_lixeira(ids: list[int]) -> tuple[int, list[int]]:
    """DELETE sem force (vai para a lixeira, restaurável). Retorna (ok, falhas)."""
    wp_url, auth = _config()
    ok, falhas = 0, []
    for pid in ids:
        r = requests.delete(f"{wp_url}/wp-json/wp/v2/posts/{pid}", auth=auth, timeout=60)   # sem ?force=true
        if r.ok:
            ok += 1
        else:
            falhas.append(pid)
    return ok, falhas


def main() -> None:
    parser = argparse.ArgumentParser(description="Classifica o backlog de rascunhos (padrão: só lista)")
    parser.add_argument("--executar", action="store_true", help="Move para a lixeira as classes de --classes")
    parser.add_argument("--classes", default="", help="Ex.: vazio,evento_passado,repetido")
    parser.add_argument("--confirmo", action="store_true", help="Confirmação obrigatória junto de --executar")
    args = parser.parse_args()

    classes = [c.strip() for c in args.classes.split(",") if c.strip()]
    if args.executar:
        invalidas = [c for c in classes if c not in CLASSES_EXECUTAVEIS]
        if not classes or invalidas or not args.confirmo:
            print("Recusado: --executar exige --classes (vazio, evento_passado e/ou repetido) E --confirmo.",
                  file=sys.stderr)
            sys.exit(2)

    rascunhos, publicados, _ = buscar_rascunhos()
    linhas = classificar(rascunhos, publicados, datetime.now().date())
    gravar_csv(linhas)
    cont = contar(linhas)
    print(f"Rascunhos do autor do pipeline: {len(linhas)} (publicados comparados: {len(publicados)})")
    for c in CLASSES:
        print(f"  {c:15s} {cont[c]}")
    print(f"CSV: {CSV_PATH}")

    if args.executar:
        ids = [x["id"] for x in linhas if x["classe"] in classes]
        print(f"Movendo {len(ids)} rascunho(s) para a lixeira ({', '.join(classes)})...")
        ok, falhas = mover_para_lixeira(ids)
        print(f"Na lixeira: {ok} · falhas: {falhas}")


if __name__ == "__main__":
    main()
