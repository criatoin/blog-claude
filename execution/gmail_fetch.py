"""
gmail_fetch.py — Busca emails não lidos via IMAP (Hostinger).

Mesma interface do módulo anterior (Gmail OAuth) — run_releases.py não precisa mudar.

Variáveis de ambiente:
  IMAP_HOST      — servidor IMAP (padrão: imap.hostinger.com)
  IMAP_USER      — endereço de email
  IMAP_PASSWORD  — senha do email
  IMAP_PORT      — porta SSL (padrão: 993)

Uso:
    python execution/gmail_fetch.py [--max 10] [--output-dir .tmp]

Saída JSON:
    [{"id", "subject", "sender", "date", "body_text", "body_html", "attachments"}]
"""

import argparse
import imaplib
import json
import os
import re
import sys
import unicodedata
from datetime import datetime, timedelta, timezone
from email import message_from_bytes
from email.header import decode_header
from email.utils import parsedate_to_datetime
from pathlib import Path

import requests as _requests
from dotenv import load_dotenv

load_dotenv()

import config
import estado

# Janela de busca: cobre de sexta à noite até segunda (o cron só roda em horário comercial)
JANELA_HORAS = 96
JANELA_SEM_HISTORICO_HORAS = 3  # sem processed_emails.json não dá para saber o que já virou rascunho
# Mesmo arquivo que o run_releases grava: e-mail já processado nem é baixado
PROCESSADOS_FILE = config.TMP / "processed_emails.json"
NOME_MAXIMO = 120

IMAGE_EXTENSIONS = {".jpg", ".jpeg", ".png", ".gif", ".webp"}


def _decodificar(dados: bytes, charset: str | None) -> str:
    """Charset desconhecido (ou inválido) cai para UTF-8."""
    try:
        return dados.decode(charset or "utf-8", errors="replace")
    except (LookupError, ValueError):
        return dados.decode("utf-8", errors="replace")


def _decode_str(value: str) -> str:
    """Decodifica header encodado (=?UTF-8?Q?...?= etc.)."""
    try:
        parts = decode_header(value)
    except Exception:
        return str(value)
    return "".join(_decodificar(p, c) if isinstance(p, bytes) else p for p, c in parts)


def _identificador(msg, numero: str) -> str:
    """Identificador gravado em processed_emails.json: Message-ID ou, sem ele, o número da mensagem."""
    return str(msg.get("Message-ID", numero)).strip()


def _nome_seguro(nome: str) -> str:
    """Só o nome-base do anexo, sem caminho nem caracteres de controle, com no máximo 120 caracteres."""
    base = nome.replace("\\", "/").split("/")[-1]
    base = "".join(c for c in base if unicodedata.category(c)[0] != "C")
    while ".." in base:
        base = base.replace("..", ".")
    ext = Path(base).suffix
    if len(ext) > 20:
        ext = ""
    corpo = base[:len(base) - len(ext)][:NOME_MAXIMO - len(ext)]
    while len(corpo.encode("utf-8", "replace")) > 200:  # limite do sistema de arquivos é em bytes
        corpo = corpo[:-1]
    return (corpo + ext).strip()


def _extract_body(msg) -> tuple[str, str]:
    """Extrai body text/plain e text/html de um email."""
    text, html = "", ""

    if msg.is_multipart():
        for part in msg.walk():
            ct = part.get_content_type()
            cd = str(part.get("Content-Disposition", ""))
            if "attachment" in cd:
                continue
            charset = part.get_content_charset() or "utf-8"
            try:
                payload = part.get_payload(decode=True)
                if not payload:
                    continue
                content = _decodificar(payload, charset)
                if ct == "text/plain" and not text:
                    text = content
                elif ct == "text/html" and not html:
                    html = content
            except Exception:
                continue
    else:
        charset = msg.get_content_charset() or "utf-8"
        try:
            payload = msg.get_payload(decode=True)
            if payload:
                content = _decodificar(payload, charset)
                ct = msg.get_content_type()
                if ct == "text/plain":
                    text = content
                elif ct == "text/html":
                    html = content
        except Exception:
            pass

    return text, html


def _fetch_external_photos(body_text: str, msg_id: str, output_dir: Path) -> list[str]:
    """
    Baixa fotos de links externos no corpo do email (Flickr álbum).
    Retorna lista de caminhos salvos.
    """
    saved = []

    # Detecta links de álbum Flickr: flic.kr/s/... ou flickr.com/.../sets/...
    flickr_links = re.findall(
        r'https?://(?:flic\.kr/s/\S+|www\.flickr\.com/photos/[^\s]+/sets/[^\s]+)',
        body_text
    )
    if not flickr_links:
        return []

    album_url = flickr_links[0].strip().rstrip('/')
    print(f"[gmail_fetch] Álbum Flickr encontrado: {album_url}", file=sys.stderr)

    try:
        resp = _requests.get(
            album_url,
            headers={"User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36"},
            timeout=15,
            allow_redirects=True,
        )
        if resp.status_code != 200:
            return []

        html = resp.text
        # Extrai IDs de foto do álbum
        user_match = re.search(r'/photos/([^/]+)/sets/', resp.url)
        if not user_match:
            return []
        flickr_user = user_match.group(1)
        photo_ids = list(dict.fromkeys(re.findall(rf'/photos/{re.escape(flickr_user)}/(\d+)/', html)))

        if not photo_ids:
            return []

        print(f"[gmail_fetch] {len(photo_ids)} fotos no álbum Flickr, baixando até 5.", file=sys.stderr)

        for i, pid in enumerate(photo_ids[:5]):
            try:
                # Pega thumbnail via oembed e converte para versão _b (large ~1024px)
                oembed = _requests.get(
                    f"https://www.flickr.com/services/oembed/?url=https://www.flickr.com/photos/{flickr_user}/{pid}&format=json",
                    headers={"User-Agent": "Mozilla/5.0"},
                    timeout=10,
                )
                if oembed.status_code != 200:
                    continue
                thumb = oembed.json().get("url", "")
                if not thumb:
                    continue
                large = re.sub(r'_[a-z]\.jpg$', '_b.jpg', thumb)
                img_resp = _requests.get(large, headers={"User-Agent": "Mozilla/5.0"}, timeout=15)
                if img_resp.status_code != 200 or len(img_resp.content) < 20000:
                    continue
                dest = output_dir / f"{msg_id}_flickr_{pid}.jpg"
                dest.write_bytes(img_resp.content)
                saved.append(str(dest))
                print(f"[gmail_fetch] Foto Flickr salva: {dest.name} ({len(img_resp.content)//1024}KB)", file=sys.stderr)
            except Exception as e:
                print(f"[gmail_fetch] Falha ao baixar foto Flickr {pid}: {e}", file=sys.stderr)

    except Exception as e:
        print(f"[gmail_fetch] Falha ao acessar álbum Flickr: {e}", file=sys.stderr)

    return saved


def _save_attachments(msg, msg_id: str, output_dir: Path) -> list[str]:
    """Salva anexos de imagem em output_dir. Retorna lista de caminhos."""
    saved = []
    for part in msg.walk():
        try:
            filename = part.get_filename()
            if not filename:
                continue
            filename = _nome_seguro(_decode_str(filename))
            if Path(filename).suffix.lower() not in IMAGE_EXTENSIONS:
                continue
            payload = part.get_payload(decode=True)
            if not payload:
                continue
            dest = output_dir / f"{msg_id}_{filename}"
            dest.write_bytes(payload)
            saved.append(str(dest))
        except Exception as e:  # um anexo com defeito não derruba o e-mail
            print(f"[gmail_fetch] Anexo ignorado: {e}", file=sys.stderr)
    return saved


def _baixar(conn, numero: bytes, item: str):
    """FETCH com PEEK (não marca como lido). None se o servidor não devolver a mensagem."""
    status, dados = conn.fetch(numero, item)
    if status != "OK" or not dados or not isinstance(dados[0], tuple):
        return None
    return message_from_bytes(dados[0][1])


def _montar_email(msg, numero: str, output_dir: Path) -> dict:
    raw_date = str(msg.get("Date", ""))
    # Normaliza data para ISO 8601
    try:
        date_iso = parsedate_to_datetime(raw_date).astimezone(timezone.utc).isoformat()
    except Exception:
        date_iso = raw_date

    body_text, body_html = _extract_body(msg)
    attachments = _save_attachments(msg, numero, output_dir)

    # Se não há anexos de imagem, tenta baixar fotos de links externos (ex: Flickr)
    if not attachments and body_text:
        attachments = _fetch_external_photos(body_text, numero, output_dir)

    return {
        "id": _identificador(msg, numero),
        "subject": _decode_str(msg.get("Subject", "")),
        "sender": _decode_str(msg.get("From", "")),
        "date": date_iso,
        "body_text": body_text,
        "body_html": body_html,
        "attachments": attachments,
    }


def _historico() -> tuple[set, datetime]:
    """
    E-mails já processados e a data a partir da qual buscar. Se o processed_emails.json sumiu ou está
    corrompido (volume novo ou perdido), usa a janela curta e grava o marco em gmail_marco_zero.json:
    o arquivo volta a existir no primeiro rascunho, e a busca não pode recuar para antes da perda.
    """
    agora = datetime.now(timezone.utc)
    marco = PROCESSADOS_FILE.with_name("gmail_marco_zero.json")
    try:
        dados = estado.ler_json(PROCESSADOS_FILE, None)
    except OSError:
        dados = None

    if not isinstance(dados, list):
        inicio = agora - timedelta(hours=JANELA_SEM_HISTORICO_HORAS)
        print(f"[gmail_fetch] AVISO: {PROCESSADOS_FILE.name} ausente ou corrompido; buscando só as últimas "
              f"{JANELA_SEM_HISTORICO_HORAS} h para não duplicar rascunhos.", file=sys.stderr)
        try:
            estado.salvar_json(marco, {"desde": inicio.isoformat()})
        except OSError as e:
            print(f"[gmail_fetch] Não consegui gravar {marco.name}: {e}", file=sys.stderr)
        return set(), inicio

    desde = agora - timedelta(hours=JANELA_HORAS)
    try:
        desde = max(desde, datetime.fromisoformat(estado.ler_json(marco, {})["desde"]))
    except (OSError, KeyError, ValueError, TypeError):
        pass  # sem marco: janela cheia
    return set(dados), desde


def fetch_emails(max_results: int, output_dir: Path) -> list[dict]:
    host = os.getenv("IMAP_HOST", "imap.hostinger.com")
    user = os.getenv("IMAP_USER", "")
    password = os.getenv("IMAP_PASSWORD", "")
    port = int(os.getenv("IMAP_PORT", "993"))

    if not user or not password:
        print("Erro: IMAP_USER e IMAP_PASSWORD devem estar no .env", file=sys.stderr)
        sys.exit(1)

    output_dir.mkdir(parents=True, exist_ok=True)

    try:
        conn = imaplib.IMAP4_SSL(host, port, timeout=60)
        conn.login(user, password)
        conn.select("INBOX")
    except Exception as e:
        print(f"[gmail_fetch] Falha ao conectar IMAP: {e}", file=sys.stderr)
        sys.exit(1)

    # SINCE pega lidos e não lidos (clientes de e-mail podem marcar como lido antes do pipeline).
    # Nada é marcado aqui (BODY.PEEK): quem evita repetir é o processed_emails.json.
    processados, desde = _historico()
    cutoff = desde.strftime("%d-%b-%Y")
    try:
        status, data = conn.search(None, f'SINCE "{cutoff}"')
    except Exception as e:
        print(f"[gmail_fetch] Falha na busca IMAP: {e}", file=sys.stderr)
        sys.exit(1)
    if status != "OK":
        print(f"[gmail_fetch] Busca IMAP recusada: {status}", file=sys.stderr)
        sys.exit(1)

    caiu = False

    def _tentar(numero, funcao):
        nonlocal caiu
        try:
            return funcao()
        except (imaplib.IMAP4.abort, OSError) as e:
            caiu = True
            print(f"[gmail_fetch] Falha de conexão no email {numero}: {e}", file=sys.stderr)
        except Exception as e:  # uma mensagem com defeito não derruba as demais
            print(f"[gmail_fetch] Erro ao processar email {numero}: {e}", file=sys.stderr)
        return None

    # 1ª passada: só o Message-ID, para tirar os já processados antes de baixar qualquer coisa
    pendentes = []
    for numero in (data[0] or b"").split():
        cabecalho = _tentar(numero, lambda: _baixar(conn, numero, "(BODY.PEEK[HEADER.FIELDS (MESSAGE-ID)])"))
        if cabecalho is not None and _tentar(numero, lambda: _identificador(cabecalho, numero.decode())) not in processados:
            pendentes.append(numero)

    # 2ª passada: os mais antigos primeiro, até o limite do ciclo
    emails = []
    for numero in pendentes:
        if len(emails) >= max_results:
            break

        def _ler():
            msg = _baixar(conn, numero, "(BODY.PEEK[])")
            if msg is None or _identificador(msg, numero.decode()) in processados:
                return None
            return _montar_email(msg, numero.decode(), output_dir)

        email = _tentar(numero, _ler)
        if email:
            emails.append(email)

    try:
        conn.logout()
    except Exception:
        pass
    if caiu and not emails:
        sys.exit(1)
    return emails


def main() -> None:
    parser = argparse.ArgumentParser(description="Busca emails não lidos via IMAP")
    parser.add_argument("--max", type=int, default=10)
    parser.add_argument("--output-dir", default=".tmp")
    args = parser.parse_args()

    emails = fetch_emails(max_results=args.max, output_dir=Path(args.output_dir))
    sys.stdout.buffer.write(json.dumps(emails, ensure_ascii=False, indent=2).encode("utf-8"))
    sys.stdout.buffer.write(b"\n")


if __name__ == "__main__":
    main()
