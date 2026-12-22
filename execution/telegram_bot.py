"""
telegram_bot.py — Daemon persistente de long polling do Telegram.

Responsabilidades:
  - Long polling (30s) em getUpdates
  - Callbacks publish:id:row / discard:id:row  → executa _execute_action()
  - Callbacks produce:<pauta_id>               → spawna run_pauta_produce.py em background
  - Persistência: .tmp/pending_approvals.json + .tmp/pending_pautas.json
  - answerCallbackQuery antes de qualquer ação (janela de 60s)
  - Deduplicação via seen_update_ids

Uso:
    python execution/telegram_bot.py

Deve rodar continuamente (daemon). Configure no Task Scheduler ou Docker.
"""

import html
import json
import subprocess
import sys
import time
from pathlib import Path

import requests
from dotenv import load_dotenv

load_dotenv()

import estado
import processos
import telegram_acoes
import telegram_api
import telegram_cards
import telegram_pendencias

SCRIPT_DIR = Path(__file__).parent
PROJECT_DIR = SCRIPT_DIR.parent

PENDING_FILE = telegram_pendencias.PENDING_FILE
OFFSET_FILE = PROJECT_DIR / ".tmp" / "telegram_offset.json"

CARROSSEL_TRAVA = PROJECT_DIR / ".tmp" / "carrossel.lock"
CARROSSEL_TRAVA_VALIDADE = 600  # segundos (10 min)

POLL_TIMEOUT = 30  # segundos de long polling


# ─── Telegram API ─────────────────────────────────────────────────────────────

_token = telegram_api.token
_chat_id = telegram_api.chat_id


def _api(method: str, **kwargs) -> dict:
    return telegram_api.chamar_seguro(method, http_timeout=POLL_TIMEOUT + 15, **kwargs)


# ─── Persistência ─────────────────────────────────────────────────────────────

def _load_json(path: Path) -> dict:
    return estado.ler_json(path, {})


def _get_offset() -> int:
    return _load_json(OFFSET_FILE).get("offset", 0)


def _save_offset(offset: int) -> None:
    estado.salvar_json(OFFSET_FILE, {"offset": offset})


# ─── Ações ────────────────────────────────────────────────────────────────────

def _send_text(message: str) -> None:
    """Envia mensagem de texto simples para o chat configurado."""
    _api("sendMessage", json={
        "chat_id": _chat_id(),
        "text": message,
        "parse_mode": "HTML",
    })


def _execute_action(action: str, post_id: int, sheets_row_id: str, user: str,
                    ig_image_path: str = "", ig_caption: str = "") -> dict:
    """
    Executa Publicar (site), Publicar IG ou Descartar.
    Delega para telegram_acoes.
    """
    return telegram_acoes._execute_action(action, post_id, sheets_row_id, user,
                                          ig_image_path=ig_image_path, ig_caption=ig_caption)


def _data_regen(data_str: str) -> str | None:
    """Extrai YYYY-MM-DD de 'agsem:regen:YYYY-MM-DD'; inválido ou ausente -> None."""
    import re
    from datetime import date
    m = re.fullmatch(r"agsem:regen:(\d{4}-\d{2}-\d{2})", data_str)
    if not m:
        return None
    try:
        date.fromisoformat(m.group(1))
    except ValueError:
        return None
    return m.group(1)


def _handle_carrossel_regen(cb_id: str, de: str | None = None) -> None:
    """
    Callback agsem:regen — gera o carrossel semanal de novo (botão fica; pode repetir).
    Trava em .tmp/carrossel.lock (< 10 min) evita clique duplo e choque com o cron.
    """
    try:
        gerando = time.time() - CARROSSEL_TRAVA.stat().st_mtime < CARROSSEL_TRAVA_VALIDADE
    except OSError:
        gerando = False
    if gerando:
        _api("answerCallbackQuery", json={
            "callback_query_id": cb_id,
            "text": "Já estou gerando, aguarde.",
        })
        return

    _api("answerCallbackQuery", json={
        "callback_query_id": cb_id,
        "text": "🔄 Gerando o carrossel de novo…",
    })
    argv = [sys.executable, str(SCRIPT_DIR / "run_carrossel_semanal.py")]
    if de:
        argv += ["--de", de]
    # stdout/stderr herdados: os logs do filho aparecem no log do container
    subprocess.Popen(argv, cwd=str(PROJECT_DIR))


def _handle_produce(pauta_id: str, cb_id: str, msg_id: str) -> None:
    """
    Captura callback produce:<pauta_id>.
    Responde imediatamente ao Telegram e lança run_pauta_produce.py em background.
    """
    # Responde ao Telegram dentro da janela de 60s
    _api("answerCallbackQuery", json={
        "callback_query_id": cb_id,
        "text": "⚙️ Produzindo pauta... aguarde o card de aprovação.",
    })

    print(f"[bot] Produzindo pauta #{pauta_id} em background...", file=sys.stderr)

    # Remove botões da mensagem de lista
    _api("editMessageReplyMarkup", json={
        "chat_id": _chat_id(),
        "message_id": int(msg_id),
        "reply_markup": json.dumps({"inline_keyboard": []}),
    })

    # Lança produção em background (não bloqueia o loop)
    subprocess.Popen(
        [sys.executable, str(SCRIPT_DIR / "run_pauta_produce.py"), "--pauta-id", pauta_id],
        cwd=str(PROJECT_DIR),
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
    )


def _handle_approval(action: str, post_id: int, sheets_row_id: str,
                     cb_id: str, msg_id: str, user: str) -> None:
    """
    Captura callbacks publish:id:row / publish_ig:id:row / discard:id:row.
    Só processa se msg_id estiver nos pendentes.
    Suporta ações parciais: botões clicados somem, restantes permanecem.
    """
    pending = _load_json(PENDING_FILE)
    if msg_id not in pending:
        print(f"[bot] Callback ignorado: msg_id={msg_id} não está nos pendentes.", file=sys.stderr)
        _api("answerCallbackQuery", json={"callback_query_id": cb_id, "text": "Este card já foi processado."})
        return

    entry = pending[msg_id]

    # Responde ao Telegram antes de executar
    feedback_map = {
        "publish": "✅ Publicando no site...",
        "publish_ig": "📸 Postando no Instagram...",
        "discard": "🗑 Descartando...",
    }
    feedback = feedback_map.get(action, "Processando...")
    _api("answerCallbackQuery", json={"callback_query_id": cb_id, "text": feedback})

    # Executa ação
    resultado = _execute_action(action, post_id, sheets_row_id, user,
                                ig_image_path=entry.get("ig_image_path", ""),
                                ig_caption=entry.get("ig_caption", ""))
    if not resultado.get("ok"):
        return  # falhou: pendência e botões continuam para tentar de novo

    if action == "discard":
        # Remove todos os botões e o pending
        _api("editMessageReplyMarkup", json={
            "chat_id": _chat_id(),
            "message_id": int(msg_id),
            "reply_markup": json.dumps({"inline_keyboard": []}),
        })
        estado.atualizar_json(PENDING_FILE, {}, lambda d: d.pop(msg_id, None))
    else:
        # Atualiza a flag dentro da trava; o teclado é refeito depois (rede fora da trava)
        atual: dict = {}

        def _marcar(dados: dict) -> None:
            if msg_id not in dados:
                return
            if action == "publish":
                dados[msg_id]["published_site"] = True
            elif action == "publish_ig":
                dados[msg_id]["published_ig"] = True
            atual["botoes"] = telegram_cards._build_remaining_buttons(dados[msg_id])
            if not atual["botoes"]:
                dados.pop(msg_id)

        estado.atualizar_json(PENDING_FILE, {}, _marcar)
        if "botoes" in atual:
            _api("editMessageReplyMarkup", json={
                "chat_id": _chat_id(),
                "message_id": int(msg_id),
                "reply_markup": json.dumps({"inline_keyboard": atual["botoes"]}),
            })


def _devolver_pendencia(entry: dict, msg_id: str) -> None:
    """A foto não serviu: a pendência volta, já aguardando outra, e o card recupera os botões."""
    post_id = entry["post_id"]

    def _voltar(dados: dict) -> None:
        dados["cards"][msg_id] = entry
        dados["awaiting"] = {"post_id": post_id, "msg_id": msg_id}

    telegram_pendencias._atualizar_pending_images(_voltar)
    botoes = []
    if entry.get("suggestion_path") and Path(entry["suggestion_path"]).exists():
        botoes.append({"text": "✔️ Usar sugestão", "callback_data": f"usethis:{post_id}"})
    botoes.append({"text": "📷 Vou enviar foto", "callback_data": f"sendphoto:{post_id}"})
    _api("editMessageReplyMarkup", json={
        "chat_id": _chat_id(), "message_id": int(msg_id),
        "reply_markup": json.dumps({"inline_keyboard": [botoes]})})


def _completar_com_imagem(entry: dict, raw_image_path: str, msg_id: str) -> None:
    """
    Fecha uma pendência de imagem: processa a foto, define destacada no WP,
    gera arte IG e envia o card de aprovação completo.
    """
    slug = entry["slug"]
    post_id = entry["post_id"]
    output_dir = str(PROJECT_DIR / ".tmp")

    def _run_json_local(args: list[str]) -> dict | None:
        return processos.rodar_json(args, "bot")

    # 1. Processa para capa 1920x1080 WebP
    proc = _run_json_local([str(SCRIPT_DIR / "image_process.py"),
                            "--input", raw_image_path, "--slug", slug,
                            "--output-dir", output_dir])
    if not proc or not proc.get("path"):
        _devolver_pendencia(entry, msg_id)
        _send_text(f"❌ Falha ao processar a imagem do post #{post_id}. Tente outra foto.")
        return
    cover_path = proc["path"]

    # 2. Define imagem destacada no WP
    featured = _run_json_local([str(SCRIPT_DIR / "wp_publish.py"), "set-featured",
                     "--post-id", str(post_id), "--image-path", cover_path])
    if not featured:
        _send_text(f"⚠️ Não consegui definir a imagem destacada do post #{post_id}. Confira manualmente — o restante do fluxo continua.")

    # 3. Gera arte IG e sobe para o WP Media
    ig_path = ""
    ig_result = _run_json_local([
        str(SCRIPT_DIR / "instagram_image.py"),
        "--cover", cover_path, "--slug", slug,
        "--title", entry.get("titulo", ""),
        "--category", entry.get("category_name", "Eventos"),
        "--art-title", entry.get("art_title", ""),
        "--art-subtitle", entry.get("art_subtitle", ""),
        "--output-dir", output_dir,
    ])
    if ig_result:
        ig_path = ig_result.get("path", "")
        # (2026-12-14) sem upload da arte IG para a Biblioteca de Mídia: o card usa o arquivo local.

    # 4. Envia o card de aprovação completo
    notify_args = [str(SCRIPT_DIR / "telegram_notify.py"), "send-release",
                   "--post-id", str(post_id),
                   "--title", entry.get("titulo", ""),
                   "--summary", entry.get("summary", ""),
                   "--edit-url", entry.get("edit_url", ""),
                   "--cover", cover_path]
    if entry.get("card_meta"):
        notify_args += ["--card-meta", json.dumps(entry["card_meta"], ensure_ascii=False)]
    if ig_path:
        notify_args += ["--ig-image", ig_path, "--ig-caption", entry.get("legenda_curta", "")]
    if processos.rodar(notify_args, capture=False).returncode != 0:
        _send_text(f"⚠️ O card do post #{post_id} não saiu: {html.escape(str(entry.get('titulo', ''))[:200])}\n"
                   f"Revisar direto: {html.escape(str(entry.get('edit_url', '')))}")
        return
    print(f"[bot] Pendência de imagem do post #{post_id} resolvida.", file=sys.stderr)


def _handle_image_callback(action: str, post_id_str: str, cb_id: str, msg_id: str) -> None:
    """Callbacks usethis:<post_id> e sendphoto:<post_id>."""
    state = telegram_pendencias._load_pending_images()
    entry = state["cards"].get(msg_id)
    if not entry or str(entry.get("post_id")) != post_id_str:
        _api("answerCallbackQuery", json={"callback_query_id": cb_id,
                                          "text": "Este card já foi processado."})
        return

    if action == "usethis":
        _api("answerCallbackQuery", json={"callback_query_id": cb_id,
                                          "text": "✔️ Usando a sugestão..."})
        _api("editMessageReplyMarkup", json={
            "chat_id": _chat_id(), "message_id": int(msg_id),
            "reply_markup": json.dumps({"inline_keyboard": []})})
        telegram_pendencias._atualizar_pending_images(lambda d: d["cards"].pop(msg_id, None))
        _completar_com_imagem(entry, entry.get("suggestion_path", ""), msg_id)

    elif action == "sendphoto":
        _api("answerCallbackQuery", json={"callback_query_id": cb_id,
                                          "text": "📷 Manda a foto aqui no chat."})
        aguardando = {"post_id": entry["post_id"], "msg_id": msg_id}
        telegram_pendencias._atualizar_pending_images(lambda d: d.__setitem__("awaiting", aguardando))
        _send_text(f"📷 Aguardando foto para o post #{entry['post_id']} — envie como imagem aqui no chat.")


def _handle_agenda_callback(action: str, evento_id: int, cb_id: str,
                            msg_id: str, user: str, chat_id: str = "") -> None:
    """Callbacks agpub:<id> e agdesc:<id> do card da agenda."""
    if str(chat_id).strip() != str(_chat_id()).strip():
        _api("answerCallbackQuery", json={"callback_query_id": cb_id,
                                          "text": "Não autorizado"})
        return
    try:
        import wp_publish

        state = telegram_pendencias._load_pending_agenda()
        entry = state.get(msg_id)
        if not entry or entry.get("evento_id") != evento_id:
            _api("answerCallbackQuery", json={"callback_query_id": cb_id,
                                              "text": "Este card já foi processado."})
            return

        publicar = action == "agpub"
        _api("answerCallbackQuery", json={
            "callback_query_id": cb_id,
            "text": "⏳ Publicando..." if publicar else "⏳ Descartando..."})
        res = (wp_publish.agenda_publicar(evento_id) if publicar
               else wp_publish.agenda_descartar(evento_id))

        if not res.get("ok"):
            msg = res.get("message") or "erro desconhecido"
            _send_text(f"⚠️ Não foi possível {'publicar' if publicar else 'descartar'} "
                       f"o evento: {html.escape(str(msg))}")
            return

        _api("editMessageReplyMarkup", json={
            "chat_id": _chat_id(), "message_id": int(msg_id),
            "reply_markup": json.dumps({"inline_keyboard": []})})
        telegram_pendencias._atualizar_pending_agenda(lambda d: d.pop(msg_id, None))
        if publicar:
            _send_text(f"✅ Publicado na agenda: {html.escape(str(res.get('url', '')))}")
        else:
            _send_text("🗑️ Descartado")
    except Exception as e:
        print(f"[bot] Erro no callback da agenda: {e}", file=sys.stderr)
        _api("answerCallbackQuery", json={"callback_query_id": cb_id,
                                          "text": "Erro, tente de novo"})


def _handle_photo_message(message: dict) -> None:
    """Foto recebida no chat: se há pendência aguardando, resolve com ela."""
    state = telegram_pendencias._load_pending_images()
    awaiting = state.get("awaiting")
    if not awaiting:
        return  # foto sem pendência ativa — ignora

    photos = message.get("photo", [])
    if not photos:
        return
    file_id = photos[-1]["file_id"]  # maior resolução

    # Baixa o arquivo do Telegram
    info = _api("getFile", json={"file_id": file_id})
    file_path = info.get("result", {}).get("file_path", "")
    if not file_path:
        _send_text("❌ Não consegui baixar a foto. Tente novamente.")
        return
    url = f"https://api.telegram.org/file/bot{_token()}/{file_path}"
    try:
        resp = requests.get(url, timeout=60)
        resp.raise_for_status()
    except requests.RequestException as e:
        # só o tipo do erro: a mensagem traz a URL com o token
        print(f"[bot] Falha ao baixar a foto: {type(e).__name__}", file=sys.stderr)
        _send_text("❌ Não consegui baixar a foto. Tente novamente.")
        return

    msg_id = awaiting["msg_id"]
    entry = state["cards"].get(msg_id)
    if not entry:
        telegram_pendencias._atualizar_pending_images(lambda d: d.__setitem__("awaiting", None))
        return

    raw_path = PROJECT_DIR / ".tmp" / f"{entry['slug']}_telegram.jpg"
    raw_path.parent.mkdir(parents=True, exist_ok=True)
    raw_path.write_bytes(resp.content)

    # Limpa a pendência antes de completar (evita reuso duplo)
    def _limpar(dados: dict) -> None:
        dados["cards"].pop(msg_id, None)
        dados["awaiting"] = None

    telegram_pendencias._atualizar_pending_images(_limpar)
    _api("editMessageReplyMarkup", json={
        "chat_id": _chat_id(), "message_id": int(msg_id),
        "reply_markup": json.dumps({"inline_keyboard": []})})

    _send_text(f"✅ Foto recebida! Processando o post #{entry['post_id']}...")
    _completar_com_imagem(entry, str(raw_path), msg_id)


# ─── Roteamento ────────────────────────────────────────────────────────────────

def _autorizado(chat_id) -> bool:
    return str(chat_id).strip() == str(_chat_id()).strip()


def _tratar_update(update: dict) -> None:
    """Encaminha um update do getUpdates. Só o chat configurado é atendido."""
    msg = update.get("message")
    if msg and msg.get("photo"):
        if not _autorizado(msg.get("chat", {}).get("id", "")):
            print("[bot] Foto ignorada: chat não autorizado.", file=sys.stderr)
            return
        _handle_photo_message(msg)
        return

    cb = update.get("callback_query")
    if not cb:
        return

    data_str = cb.get("data", "")
    cb_id = cb["id"]
    msg_id = str(cb.get("message", {}).get("message_id", ""))
    user = cb.get("from", {}).get("first_name", "alguém")

    print(f"[bot] Callback: {data_str} (msg={msg_id}, user={user})", file=sys.stderr)

    if not _autorizado(cb.get("message", {}).get("chat", {}).get("id", "")):
        _api("answerCallbackQuery", json={"callback_query_id": cb_id, "text": "Não autorizado"})
        return

    if data_str.startswith("produce:"):
        # Callback de produção de pauta
        pauta_id = data_str.split(":", 1)[1]
        _handle_produce(pauta_id, cb_id, msg_id)

    elif data_str.startswith("agsem:"):
        if data_str == "agsem:regen" or data_str.startswith("agsem:regen:"):
            _handle_carrossel_regen(cb_id, _data_regen(data_str))
        else:
            _api("answerCallbackQuery", json={"callback_query_id": cb_id})

    elif data_str.startswith(("usethis:", "sendphoto:")):
        action, pid = data_str.split(":", 1)
        _handle_image_callback(action, pid, cb_id, msg_id)

    elif data_str.startswith(("agpub:", "agdesc:")):
        action, eid = data_str.split(":", 1)
        try:
            evento_id = int(eid)
        except ValueError:
            _api("answerCallbackQuery", json={"callback_query_id": cb_id})
            return
        chat_id = cb.get("message", {}).get("chat", {}).get("id", "")
        _handle_agenda_callback(action, evento_id, cb_id, msg_id, user,
                                chat_id=chat_id)

    else:
        # Callback de aprovação: publish:id:row ou discard:id:row
        parts = data_str.split(":")
        if len(parts) == 3:
            action, post_id_str, sheets_row_id = parts
            try:
                post_id = int(post_id_str)
            except ValueError:
                print(f"[bot] post_id inválido: {post_id_str}", file=sys.stderr)
                return
            _handle_approval(action, post_id, sheets_row_id,
                             cb_id, msg_id, user)
        else:
            print(f"[bot] callback_data desconhecido: {data_str}", file=sys.stderr)
            _api("answerCallbackQuery", json={"callback_query_id": cb_id})


# ─── Loop principal ────────────────────────────────────────────────────────────

def run_bot() -> None:
    print("[bot] Telegram bot daemon iniciado. Aguardando callbacks...", file=sys.stderr)

    offset = _get_offset()
    seen_update_ids: set[int] = set()

    while True:
        try:
            result = _api(
                "getUpdates",
                json={
                    "offset": offset,
                    "timeout": POLL_TIMEOUT,
                    "allowed_updates": ["callback_query", "message"],
                },
            )

            if not result.get("ok"):
                error_code = result.get("error_code", 0)
                if error_code == 409:
                    print("[bot] 409 Conflict — removendo webhook e aguardando 30s...", file=sys.stderr)
                    _api("deleteWebhook", json={"drop_pending_updates": False})
                    time.sleep(30)
                else:
                    time.sleep(5)
                continue

            updates = result.get("result", [])

            for update in updates:
                update_id = update["update_id"]
                offset = update_id + 1
                _save_offset(offset)

                # Deduplicação
                if update_id in seen_update_ids:
                    continue
                seen_update_ids.add(update_id)

                # Limpa set para não crescer indefinidamente
                if len(seen_update_ids) > 10000:
                    seen_update_ids.clear()
                    seen_update_ids.add(update_id)

                _tratar_update(update)

        except KeyboardInterrupt:
            print("\n[bot] Encerrando por interrupção do usuário.", file=sys.stderr)
            break
        except Exception as e:
            print(f"[bot] Erro no loop: {e}", file=sys.stderr)
            time.sleep(5)


if __name__ == "__main__":
    run_bot()
