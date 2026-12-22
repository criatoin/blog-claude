"""
telegram_notify.py — Envia notificações para o Telegram com botões inline
([✅ Site] / [📸 Instagram] / [🗑 Descartar]); as respostas chegam ao telegram_bot.py.

Botão Instagram: apenas notifica o usuário — ele copia a arte/legenda enviadas
no card e posta manualmente (sem API do Instagram, sem Sheets).

Autenticação: TELEGRAM_BOT_TOKEN + TELEGRAM_CHAT_ID no .env

Uso:
    # Envia card de aprovação de release (com botão IG opcional)
    python execution/telegram_notify.py send-release \
        --post-id 123 \
        --title "Título do post" \
        --summary "Resumo em 2-3 linhas" \
        --edit-url "https://maisblog.com.br/wp-admin/..." \
        --cover ".tmp/slug_cover.webp" \
        [--ig-image ".tmp/slug_ig.webp"] \
        [--ig-caption "Legenda IG. #hashtag"]

    # Envia mensagem de texto simples
    python execution/telegram_notify.py send-text --message "Texto aqui"

    # Alerta de falha da automação (deduplicado por chave, 6 h)
    python execution/telegram_notify.py send-alert --chave K --mensagem "O que falhou"

Os callbacks dos botões são processados pelo telegram_bot.py.

Envios em telegram_cards.py, estado em telegram_pendencias.py e botões em telegram_acoes.py.
"""

import argparse
import json
import sys

from dotenv import load_dotenv

import telegram_cards

load_dotenv()


# ─── Main ──────────

def main() -> None:
    parser = argparse.ArgumentParser(description="Notificações Telegram com aprovação inline")
    subparsers = parser.add_subparsers(dest="command", required=True)

    p_sr = subparsers.add_parser("send-release", help="Envia card de aprovação de release")
    p_sr.add_argument("--post-id", type=int, required=True)
    p_sr.add_argument("--title", required=True)
    p_sr.add_argument("--summary", required=True)
    p_sr.add_argument("--edit-url", required=True)
    p_sr.add_argument("--cover", required=True)
    p_sr.add_argument("--sheets-row-id", default="0", help="Legado; vai no callback_data")
    p_sr.add_argument("--ig-image", default="", help="Caminho da imagem IG (opcional)")
    p_sr.add_argument("--ig-caption", default="", help="Legenda IG (opcional)")
    p_sr.add_argument("--card-meta", default="", help="JSON string com campos de resumo_telegram")

    p_spl = subparsers.add_parser("send-pauta-list", help="Envia lista de pautas com botões Produzir")
    p_spl.add_argument("--data", required=True,
                        help='JSON array: [{"pauta_id":"3","numero":1,"titulo":"..."}]')

    p_sip = subparsers.add_parser("send-image-pending", help="Card de rascunho sem imagem")
    p_sip.add_argument("--data", required=True, help="JSON com entry de imagem pendente")

    p_sa = subparsers.add_parser("send-agenda", help="Card de evento da agenda")
    p_sa.add_argument("--data", required=True, help="JSON com dados do card")
    p_sa.add_argument("--foto", default="", help="Caminho da foto (opcional)")

    p_st = subparsers.add_parser("send-text", help="Envia mensagem de texto")
    p_st.add_argument("--message", required=True)

    p_sa = subparsers.add_parser("send-alert", help="Alerta de falha (deduplicado por 6h)")
    p_sa.add_argument("--chave", required=True)
    p_sa.add_argument("--mensagem", required=True)

    args = parser.parse_args()

    if args.command == "send-pauta-list":
        result = telegram_cards.cmd_send_pauta_list(json.loads(args.data))
    elif args.command == "send-agenda":
        result = telegram_cards.cmd_send_agenda(json.loads(args.data), args.foto)
    elif args.command == "send-image-pending":
        result = telegram_cards.cmd_send_image_pending(json.loads(args.data))
    elif args.command == "send-release":
        card_meta_parsed = None
        if args.card_meta:
            try:
                card_meta_parsed = json.loads(args.card_meta)
            except json.JSONDecodeError as e:
                print(f"[telegram_notify] Aviso: --card-meta JSON inválido ({e}), enviando card simples.", file=sys.stderr)
        result = telegram_cards.cmd_send_release(
            args.post_id, args.title, args.summary,
            args.edit_url, args.cover, args.sheets_row_id,
            ig_image_path=args.ig_image,
            ig_caption=args.ig_caption,
            card_meta=card_meta_parsed,
        )
    elif args.command == "send-text":
        result = telegram_cards.cmd_send_text(args.message)
    elif args.command == "send-alert":
        result = telegram_cards.cmd_send_alert(args.chave, args.mensagem)

    sys.stdout.buffer.write(json.dumps(result, ensure_ascii=False, indent=2).encode("utf-8"))
    sys.stdout.buffer.write(b"\n")
    # quem chamou precisa saber que o card não saiu
    if args.command in ("send-release", "send-image-pending") and not result.get("ok"):
        sys.exit(1)


if __name__ == "__main__":
    main()
