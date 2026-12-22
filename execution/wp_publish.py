"""
wp_publish.py — Cria, publica, move para lixeira posts e faz upload de imagens no WordPress.

Uso:
    python execution/wp_publish.py create --title "Título" --html "<p>corpo</p>" [--image-path .tmp/img.webp] [--category-id 5]
    python execution/wp_publish.py publish --post-id 123
    python execution/wp_publish.py trash --post-id 123
    python execution/wp_publish.py upload-image --image-path .tmp/img.webp --title "Alt text"
    python execution/wp_publish.py find --slug meu-post | --search "termo"
    python execution/wp_publish.py recent --days 60
    python execution/wp_publish.py set-featured --post-id 123 --image-path .tmp/img.webp
    python execution/wp_publish.py agenda-importar --data '{"titulo": "..."}' | agenda-publicar --id N | agenda-descartar --id N

Saída: JSON para stdout
"""

import argparse
import json
import mimetypes
import os
import sys
from pathlib import Path

import requests
from dotenv import load_dotenv

load_dotenv()


TIMEOUT = 30        # segundos por chamada ao WordPress
TIMEOUT_ENVIO = 60  # upload de imagem e criação de post


def get_config() -> tuple[str, tuple[str, str]]:
    """Retorna (wp_url, auth) ou encerra com erro."""
    url = os.getenv("WP_URL", "").rstrip("/")
    user = os.getenv("WP_USER", "")
    password = os.getenv("WP_APP_PASSWORD", "")

    if not all([url, user, password]):
        print(
            "Erro: WP_URL, WP_USER e WP_APP_PASSWORD devem estar definidos no .env",
            file=sys.stderr,
        )
        sys.exit(1)

    return url, (user, password)


def _check_response(resp: requests.Response) -> dict:
    """Verifica resposta da API; encerra com erro se falhar."""
    if not resp.ok:
        try:
            detail = resp.json()
        except Exception:
            detail = resp.text
        print(f"Erro da API WordPress ({resp.status_code}): {detail}", file=sys.stderr)
        sys.exit(1)
    return resp.json()


def upload_image(image_path: str, title: str = "") -> dict:
    """Faz upload de uma imagem para a Media Library. Retorna dict com media_id."""
    wp_url, auth = get_config()
    path = Path(image_path)

    if not path.exists():
        print(f"Erro: arquivo não encontrado: {image_path}", file=sys.stderr)
        sys.exit(1)

    mime_type, _ = mimetypes.guess_type(str(path))
    if not mime_type:
        mime_type = "application/octet-stream"

    headers = {
        "Content-Disposition": f'attachment; filename="{path.name}"',
        "Content-Type": mime_type,
    }

    with path.open("rb") as f:
        resp = requests.post(
            f"{wp_url}/wp-json/wp/v2/media",
            headers=headers,
            data=f,
            auth=auth,
            timeout=TIMEOUT_ENVIO,
        )

    data = _check_response(resp)

    if title:
        # Atualiza alt_text e title após o upload
        requests.post(
            f"{wp_url}/wp-json/wp/v2/media/{data['id']}",
            json={"title": title, "alt_text": title},
            auth=auth,
            timeout=TIMEOUT_ENVIO,
        )

    return {"media_id": data["id"], "url": data.get("source_url", "")}


def _get_or_create_tags(tag_names: list[str], wp_url: str, auth: tuple) -> list[int]:
    """Busca ou cria tags por nome. Retorna lista de IDs."""
    tag_ids = []
    for name in tag_names:
        name = name.strip()
        if not name:
            continue
        # Busca tag existente
        resp = requests.get(
            f"{wp_url}/wp-json/wp/v2/tags",
            params={"search": name, "per_page": 5},
            auth=auth, timeout=TIMEOUT
        )
        if resp.ok:
            matches = [t for t in resp.json() if t.get("name", "").lower() == name.lower()]
            if matches:
                tag_ids.append(matches[0]["id"])
                continue
        # Cria nova tag
        resp = requests.post(
            f"{wp_url}/wp-json/wp/v2/tags",
            json={"name": name},
            auth=auth, timeout=TIMEOUT
        )
        if resp.ok:
            tag_ids.append(resp.json()["id"])
    return tag_ids


def create_post(title: str, html: str, image_path: str = "", category_id: int = 0,
                tag_names: list[str] | None = None, slug: str = "") -> dict:
    """Cria um rascunho no WordPress. Retorna dict com post_id, status, url, edit_url."""
    wp_url, auth = get_config()

    media_id = None
    if image_path:
        result = upload_image(image_path)
        media_id = result["media_id"]

    payload: dict = {
        "title": title,
        "content": html,
        "status": "draft",
    }
    if slug:
        payload["slug"] = slug
    if media_id:
        payload["featured_media"] = media_id
    if category_id:
        payload["categories"] = [category_id]
    if tag_names:
        tag_ids = _get_or_create_tags(tag_names, wp_url, auth)
        if tag_ids:
            payload["tags"] = tag_ids

    resp = requests.post(f"{wp_url}/wp-json/wp/v2/posts", json=payload, auth=auth, timeout=TIMEOUT_ENVIO)
    data = _check_response(resp)

    return {
        "post_id": data["id"],
        "status": data["status"],
        "url": data.get("link", ""),
        "edit_url": f"{wp_url}/wp-admin/post.php?post={data['id']}&action=edit",
    }


def publish_post(post_id: int) -> dict:
    """Publica um post existente."""
    wp_url, auth = get_config()

    resp = requests.post(
        f"{wp_url}/wp-json/wp/v2/posts/{post_id}",
        json={"status": "publish"},
        auth=auth, timeout=TIMEOUT
    )
    data = _check_response(resp)

    return {
        "post_id": data["id"],
        "status": data["status"],
        "url": data.get("link", ""),
        "edit_url": f"{wp_url}/wp-admin/post.php?post={data['id']}&action=edit",
    }


def _ja_removido(resp: requests.Response) -> bool:
    """410 = já na lixeira. 404 só conta se for o post: rota ou URL errada também dão 404."""
    if resp.status_code == 410:
        return True
    if resp.status_code != 404:
        return False
    try:
        return resp.json().get("code") == "rest_post_invalid_id"
    except Exception:
        return False


def trash_post(post_id: int) -> dict:
    """Move um post para a lixeira."""
    wp_url, auth = get_config()

    resp = requests.delete(f"{wp_url}/wp-json/wp/v2/posts/{post_id}", auth=auth, timeout=TIMEOUT)
    if _ja_removido(resp):  # o resultado que se queria já está feito: o card não pode ficar preso
        return {"post_id": post_id, "status": "trash", "url": "",
                "edit_url": f"{wp_url}/wp-admin/post.php?post={post_id}&action=edit"}
    data = _check_response(resp)

    return {
        "post_id": data["id"],
        "status": data.get("status", "trash"),
        "url": data.get("link", ""),
        "edit_url": f"{wp_url}/wp-admin/post.php?post={data['id']}&action=edit",
    }


def find_post(slug: str = "", search: str = "") -> dict:
    """Verifica se já existe post (qualquer status) com este slug ou busca textual."""
    wp_url, auth = get_config()
    params: dict = {"status": "publish,draft,pending,future", "per_page": 5}
    if slug:
        params["slug"] = slug
    elif search:
        params["search"] = search
    else:
        print("Erro: informe --slug ou --search", file=sys.stderr)
        sys.exit(1)

    resp = requests.get(f"{wp_url}/wp-json/wp/v2/posts", params=params, auth=auth, timeout=TIMEOUT)
    if not resp.ok:
        # Em erro de API, assume que não existe (não bloqueia o pipeline)
        print(f"Aviso: find falhou ({resp.status_code}) — assumindo inexistente", file=sys.stderr)
        return {"exists": False, "post_id": None, "status": ""}

    posts = resp.json()
    if posts:
        return {"exists": True, "post_id": posts[0]["id"], "status": posts[0].get("status", "")}
    return {"exists": False, "post_id": None, "status": ""}


def recent_posts(days: int = 60) -> list[dict]:
    """
    Posts recentes (draft, publish, future) dos últimos `days` dias, para a triagem de assunto repetido.
    Só leitura (GET). Devolve [{id, title, status, date, link}] — title em texto puro.
    """
    from datetime import datetime, timedelta
    wp_url, auth = get_config()
    desde = (datetime.now() - timedelta(days=days)).strftime("%Y-%m-%dT00:00:00")
    posts: list[dict] = []
    pagina = 1
    while True:
        resp = requests.get(
            f"{wp_url}/wp-json/wp/v2/posts",
            params={"status": "draft,publish,future", "after": desde, "per_page": 100, "page": pagina,
                    "context": "edit", "orderby": "date", "order": "desc",
                    "_fields": "id,title,status,date,link"},
            auth=auth, timeout=TIMEOUT
        )
        if resp.status_code == 400 and pagina > 1:   # página além do fim
            break
        lote = _check_response(resp)
        for p in lote:
            t = p.get("title") or {}
            titulo = t.get("raw") or t.get("rendered") or "" if isinstance(t, dict) else str(t)
            posts.append({"id": p["id"], "title": titulo, "status": p.get("status", ""),
                          "date": p.get("date", ""), "link": p.get("link", "")})
        total_paginas = int(resp.headers.get("X-WP-TotalPages", 1) or 1)
        if pagina >= total_paginas or not lote:
            break
        pagina += 1
    return posts


def posts_com_conteudo(days: int = 75) -> list[dict]:
    """
    Posts (draft, publish, future) dos últimos `days` dias COM o conteúdo bruto, para a lista mensal.
    Só leitura (GET). Devolve [{id, title, status, date, link, content, edit_url}] — title e content em texto bruto.
    """
    from datetime import datetime, timedelta
    wp_url, auth = get_config()
    desde = (datetime.now() - timedelta(days=days)).strftime("%Y-%m-%dT00:00:00")
    posts: list[dict] = []
    pagina = 1
    while True:
        resp = requests.get(
            f"{wp_url}/wp-json/wp/v2/posts",
            params={"status": "draft,publish,future", "after": desde, "per_page": 50, "page": pagina,
                    "context": "edit", "orderby": "date", "order": "desc",
                    "_fields": "id,title,status,date,link,content"},
            auth=auth, timeout=TIMEOUT_ENVIO,
        )
        if resp.status_code == 400 and pagina > 1:   # página além do fim
            break
        lote = _check_response(resp)
        for p in lote:
            t = p.get("title") or {}
            c = p.get("content") or {}
            titulo = (t.get("raw") or t.get("rendered") or "") if isinstance(t, dict) else str(t)
            corpo = (c.get("raw") or c.get("rendered") or "") if isinstance(c, dict) else str(c)
            posts.append({"id": p["id"], "title": titulo, "status": p.get("status", ""),
                          "date": p.get("date", ""), "link": p.get("link", ""), "content": corpo,
                          "edit_url": f"{wp_url}/wp-admin/post.php?post={p['id']}&action=edit"})
        total_paginas = int(resp.headers.get("X-WP-TotalPages", 1) or 1)
        if pagina >= total_paginas or not lote:
            break
        pagina += 1
    return posts


def contar_revisoes(post_id: int) -> int | None:
    """Número de revisões do post (header X-WP-Total). None se a consulta falhar. Só leitura."""
    try:
        wp_url, auth = get_config()
        resp = requests.get(f"{wp_url}/wp-json/wp/v2/posts/{post_id}/revisions",
                            params={"per_page": 1, "_fields": "id"}, auth=auth, timeout=20)
        if not resp.ok:
            return None
        return int(resp.headers["X-WP-Total"])
    except (Exception, SystemExit):
        return None


def set_featured(post_id: int, image_path: str) -> dict:
    """Sobe imagem e define como destacada de um post existente."""
    wp_url, auth = get_config()
    up = upload_image(image_path)
    resp = requests.post(
        f"{wp_url}/wp-json/wp/v2/posts/{post_id}",
        json={"featured_media": up["media_id"]},
        auth=auth, timeout=TIMEOUT
    )
    _check_response(resp)
    return {"post_id": post_id, "media_id": up["media_id"], "url": up.get("url", "")}


def set_seo(post_id: int, title: str, description: str, keyphrase: str = "") -> dict:
    """
    Preenche os campos de SEO do All in One SEO (título, meta description, palavra-chave de foco,
    Open Graph/Twitter) e o resumo (excerpt) do WordPress. Confere o resultado relendo o post.
    Rota nativa do AIOSEO: POST /wp-json/aioseo/v1/post (testada em rascunho com Application Password).
    """
    wp_url, auth = get_config()
    payload: dict = {
        "id": post_id,
        "title": title,
        "description": description,
        "og_title": title,
        "og_description": description,
        "twitter_use_og": True,
    }
    if keyphrase:
        payload["keyphrases"] = {"focus": {"keyphrase": keyphrase}}
    _check_response(requests.post(f"{wp_url}/wp-json/aioseo/v1/post", json=payload, auth=auth, timeout=TIMEOUT))
    _check_response(requests.post(f"{wp_url}/wp-json/wp/v2/posts/{post_id}", json={"excerpt": description}, auth=auth, timeout=TIMEOUT))

    lido = _check_response(requests.get(
        f"{wp_url}/wp-json/wp/v2/posts/{post_id}",
        params={"context": "edit", "_fields": "aioseo_meta_data"}, auth=auth, timeout=TIMEOUT
    )).get("aioseo_meta_data") or {}
    ok = lido.get("title") == title and lido.get("description") == description
    return {"post_id": post_id, "seo_gravado": ok, "title": title, "description": description, "keyphrase": keyphrase}


def _agenda_post(path: str, payload: dict | None = None) -> dict:
    """POST numa rota agenda/v1. Nunca levanta: erro vira {'ok': False, 'status', 'message'}."""
    try:
        wp_url, auth = get_config()
    except SystemExit:
        return {"ok": False, "status": 0, "message": "configuração do WordPress ausente"}
    try:
        resp = requests.post(
            f"{wp_url}/wp-json/agenda/v1/{path}", json=payload or {}, auth=auth, timeout=30
        )
    except requests.RequestException as e:
        return {"ok": False, "status": 0, "message": str(e)[:500]}
    try:
        body = resp.json()
    except Exception:
        body = None
    if not resp.ok:
        message = body.get("message") if isinstance(body, dict) and body.get("message") else resp.text
        return {"ok": False, "status": resp.status_code, "message": str(message)[:500]}
    if not isinstance(body, dict):
        return {"ok": False, "status": resp.status_code, "message": "resposta inesperada do site"}
    result = dict(body)
    result["ok"] = True
    return result


def agenda_semana(de, ate) -> dict:
    """GET agenda/v1/semana (eventos da janela). Nunca levanta: erro vira {'ok': False, 'status', 'message'}."""
    try:
        wp_url, auth = get_config()
    except SystemExit:
        return {"ok": False, "status": 0, "message": "configuração do WordPress ausente"}
    try:
        resp = requests.get(
            f"{wp_url}/wp-json/agenda/v1/semana",
            params={"de": de.isoformat(), "ate": ate.isoformat()}, auth=auth, timeout=30,
        )
    except requests.RequestException as e:
        return {"ok": False, "status": 0, "message": str(e)[:500]}
    try:
        body = resp.json()
    except Exception:
        body = None
    if not resp.ok:
        message = body.get("message") if isinstance(body, dict) and body.get("message") else resp.text
        return {"ok": False, "status": resp.status_code, "message": str(message)[:500]}
    if not isinstance(body, dict):
        return {"ok": False, "status": resp.status_code, "message": "resposta inesperada do site"}
    result = dict(body)
    result["ok"] = True
    return result


def agenda_importar(payload: dict) -> dict:
    """Cria (ou localiza) um evento da agenda vindo de release, em rascunho."""
    return _agenda_post("importar", payload)


def agenda_publicar(evento_id: int) -> dict:
    """Publica um evento da agenda importado de release."""
    try:
        evento_id = int(evento_id)
    except (TypeError, ValueError):
        return {"ok": False, "status": 0, "message": "id de evento invalido"}
    return _agenda_post(f"importar/{evento_id}/publicar")


def agenda_descartar(evento_id: int) -> dict:
    """Descarta (lixeira) um evento da agenda importado de release."""
    try:
        evento_id = int(evento_id)
    except (TypeError, ValueError):
        return {"ok": False, "status": 0, "message": "id de evento invalido"}
    return _agenda_post(f"importar/{evento_id}/descartar")


def _executar(args: argparse.Namespace):
    if args.command == "agenda-importar":
        try:
            data = json.loads(args.data)
            if isinstance(data, dict):
                return agenda_importar(data)
            else:
                return {"ok": False, "status": 0, "message": "--data deve ser um objeto JSON"}
        except json.JSONDecodeError as e:
            return {"ok": False, "status": 0, "message": f"--data nao e JSON valido: {e}"}
    elif args.command == "agenda-publicar":
        return agenda_publicar(args.id)
    elif args.command == "agenda-descartar":
        return agenda_descartar(args.id)
    elif args.command == "set-seo":
        return set_seo(args.post_id, args.title, args.description, args.keyphrase)
    elif args.command == "create":
        tag_names = [t.strip() for t in args.tags.split(",") if t.strip()] if args.tags else []
        return create_post(args.title, args.html, args.image_path, args.category_id, tag_names, args.slug)
    elif args.command == "publish":
        return publish_post(args.post_id)
    elif args.command == "trash":
        return trash_post(args.post_id)
    elif args.command == "upload-image":
        return upload_image(args.image_path, args.title)
    elif args.command == "find":
        return find_post(slug=args.slug, search=args.search)
    elif args.command == "recent":
        return recent_posts(args.days)
    elif args.command == "set-featured":
        return set_featured(args.post_id, args.image_path)


def main() -> None:
    parser = argparse.ArgumentParser(description="Gerencia posts no WordPress via REST API")
    subparsers = parser.add_subparsers(dest="command", required=True)

    # create
    p_create = subparsers.add_parser("create", help="Cria um rascunho")
    p_create.add_argument("--title", required=True)
    p_create.add_argument("--html", required=True)
    p_create.add_argument("--image-path", default="")
    p_create.add_argument("--category-id", type=int, default=0)
    p_create.add_argument("--tags", default="", help="Tags separadas por vírgula")
    p_create.add_argument("--slug", default="", help="Link curto do post")

    # publish
    p_publish = subparsers.add_parser("publish", help="Publica um post")
    p_publish.add_argument("--post-id", type=int, required=True)

    # trash
    p_trash = subparsers.add_parser("trash", help="Move post para lixeira")
    p_trash.add_argument("--post-id", type=int, required=True)

    # upload-image
    p_upload = subparsers.add_parser("upload-image", help="Faz upload de imagem")
    p_upload.add_argument("--image-path", required=True)
    p_upload.add_argument("--title", default="")

    # find
    p_find = subparsers.add_parser("find", help="Verifica se post existe por slug ou busca")
    p_find.add_argument("--slug", default="")
    p_find.add_argument("--search", default="")

    # set-featured
    p_rc = subparsers.add_parser("recent", help="Lista posts recentes (draft/publish/future) — só leitura")
    p_rc.add_argument("--days", type=int, default=60)

    p_sf = subparsers.add_parser("set-featured", help="Define imagem destacada de post existente")
    p_sf.add_argument("--post-id", type=int, required=True)
    p_sf.add_argument("--image-path", required=True)

    # set-seo
    p_seo = subparsers.add_parser("set-seo", help="Preenche os campos de SEO (AIOSEO) de um post")
    p_seo.add_argument("--post-id", type=int, required=True)
    p_seo.add_argument("--title", required=True)
    p_seo.add_argument("--description", required=True)
    p_seo.add_argument("--keyphrase", default="")

    # agenda
    p_ai = subparsers.add_parser("agenda-importar", help="Importa evento da agenda (JSON)")
    p_ai.add_argument("--data", required=True, help="Payload JSON do evento")
    p_ap = subparsers.add_parser("agenda-publicar", help="Publica evento da agenda")
    p_ap.add_argument("--id", type=int, required=True)
    p_ad = subparsers.add_parser("agenda-descartar", help="Descarta evento da agenda")
    p_ad.add_argument("--id", type=int, required=True)

    args = parser.parse_args()

    try:
        result = _executar(args)
    except requests.RequestException as e:
        print(f"Erro de rede no WordPress em {args.command}: {type(e).__name__}", file=sys.stderr)
        sys.exit(1)

    print(json.dumps(result, ensure_ascii=False, indent=2))


if __name__ == "__main__":
    main()
