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
        --sheets-row-id 1 \
        [--ig-image ".tmp/slug_ig.webp"] \
        [--ig-caption "Legenda IG. #hashtag"]

    # Envia mensagem de texto simples
    python execution/telegram_notify.py send-text --message "Texto aqui"

    # Alerta de falha da automação (deduplicado por chave, 6 h)
    python execution/telegram_notify.py send-alert --chave K --mensagem "O que falhou"

Os callbacks dos botões são processados pelo telegram_bot.py.

Aprovações pendentes ficam em .tmp/pending_approvals.json
"""

import argparse
import json
import os
import sys
import time
from pathlib import Path

from dotenv import load_dotenv

load_dotenv()

import estado
import processos
import telegram_api
from config import TMP

PENDING_FILE = TMP / "pending_approvals.json"
PENDING_PAUTAS_FILE = TMP / "pending_pautas.json"
ALERTAS_FILE = TMP / "alertas_enviados.json"
ALERTA_JANELA_SECS = 6 * 3600  # mesma chave não é reenviada antes disso


_token = telegram_api.token
_chat_id = telegram_api.chat_id
_api = telegram_api.chamar


# ─── Pending approvals (estado persistido em .tmp/) ──────────

def _load_pending() -> dict:
    return estado.ler_json(PENDING_FILE, {})


def _atualizar_pending(funcao) -> dict:
    return estado.atualizar_json(PENDING_FILE, {}, funcao)


# ─── Helper de botões restantes ──────────

def _build_remaining_buttons(entry: dict) -> list[list[dict]]:
    """
    Reconstrói a linha de botões com base nos flags published_site / published_ig.
    Regra: Descartar desaparece assim que Site ou IG forem publicados.
    Retorna lista de linhas (inline_keyboard) — pode ser vazia se não sobrar nada.
    """
    post_id = entry["post_id"]
    row_id = entry["sheets_row_id"]
    published_site = entry.get("published_site", False)
    published_ig = entry.get("published_ig", False)
    has_ig = bool(entry.get("ig_image_path", ""))

    row = []
    if not published_site:
        row.append({"text": "✅ Site", "callback_data": f"publish:{post_id}:{row_id}"})
    if has_ig and not published_ig:
        row.append({"text": "📸 Instagram", "callback_data": f"publish_ig:{post_id}:{row_id}"})

    # Descartar só aparece enquanto nenhuma publicação foi feita
    if not published_site and not published_ig:
        row.append({"text": "🗑 Descartar", "callback_data": f"discard:{post_id}:{row_id}"})

    return [row] if row else []


_escape = telegram_api.escapar


# ─── Comandos ──────────

_ROTULO_PRIORIDADE = {"alta": "alta", "media": "média", "baixa": "baixa"}


def _linhas_triagem(card_meta: dict) -> str:
    """Prioridade + faixa verde (modo sombra) já escapadas para MarkdownV2. Vazio se o card não traz os campos."""
    linhas = []
    prio = card_meta.get("prioridade")
    if prio:
        linhas.append(f"🎯 Prioridade: {_escape(_ROTULO_PRIORIDADE.get(prio, str(prio)))}")
    if "faixa_verde" in card_meta:
        if card_meta.get("faixa_verde"):
            linhas.append(_escape("🟢 Faixa verde: eu publicaria"))
        else:
            motivos = "; ".join(str(m) for m in (card_meta.get("faixa_motivos") or [])[:3])
            linhas.append(_escape("⚪ Fora da faixa verde" + (f": {motivos}" if motivos else "")))
    return "\n".join(linhas)


def cmd_send_release(post_id: int, title: str, summary: str, edit_url: str,
                     cover: str, sheets_row_id: str,
                     ig_image_path: str = "", ig_caption: str = "",
                     card_meta: dict | None = None) -> dict:
    """Envia card de aprovação com imagem, resumo e botões Site/Instagram/Descartar."""
    if card_meta:
        cidade = card_meta.get("cidade", "")
        categoria = card_meta.get("categoria", "")
        por_que = card_meta.get("por_que_importa", summary)
        site_score = card_meta.get("potencial_site", "")
        ig_score = card_meta.get("potencial_instagram", "")
        urgencia = card_meta.get("urgencia", "")
        acao = card_meta.get("acao_recomendada", "")
        alertas = card_meta.get("alertas", [])

        loc_cat = f"📍 {_escape(cidade)} · {_escape(categoria)}" if cidade or categoria else ""
        try:
            site_n = int(float(site_score)) if site_score else ""
            ig_n = int(float(ig_score)) if ig_score else ""
            scores = f"📊 Site {site_n}/10 · Instagram {ig_n}/10" if (site_score or ig_score) else ""
        except (ValueError, TypeError):
            scores = ""

        try:
            urg_n = int(float(urgencia)) if urgencia else ""
            urg_line = f"⏰ Urgência: {urg_n}/10" if urgencia else ""
        except (ValueError, TypeError):
            urg_line = ""
        acao_line = f"💡 {_escape(acao)}" if acao else ""
        checagem_line = _escape(card_meta.get("checagem", ""))
        triagem_line = _linhas_triagem(card_meta)
        alerta_line = (
            f"⚠️ Revisar: {_escape('; '.join(str(a) for a in alertas[:2]))}"
            if alertas else ""
        )

        partes = [
            f"📰 *{_escape(title)}*",
            loc_cat,
            "",
            _escape(por_que[:200]),
            "",
            scores,
            urg_line,
            acao_line,
            checagem_line,
            triagem_line,
            alerta_line,
            "",
            f"[Editar rascunho]({edit_url})",
        ]
        import re as _re
        caption = _re.sub(r"\n{3,}", "\n\n", "\n".join(p for p in partes if p is not None)).strip()
    else:
        caption = (
            f"📰 *{_escape(title)}*\n\n"
            f"{_escape(summary)}\n\n"
            f"[Editar rascunho]({edit_url})"
        )

    # Cap de 1024 caracteres (limite do Telegram para sendPhoto caption)
    if len(caption) > 1024:
        caption = caption[:1021] + "…"

    # Monta botões: Site sempre presente; IG só se tiver imagem
    row = [{"text": "✅ Site", "callback_data": f"publish:{post_id}:{sheets_row_id}"}]
    if ig_image_path:
        row.append({"text": "📸 Instagram", "callback_data": f"publish_ig:{post_id}:{sheets_row_id}"})
    row.append({"text": "🗑 Descartar", "callback_data": f"discard:{post_id}:{sheets_row_id}"})
    keyboard = {"inline_keyboard": [row]}

    cover_path = Path(cover)
    if cover_path.exists():
        with cover_path.open("rb") as f:
            result = _api(
                "sendPhoto",
                data={
                    "chat_id": _chat_id(),
                    "caption": caption,
                    "parse_mode": "MarkdownV2",
                    "reply_markup": json.dumps(keyboard),
                },
                files={"photo": f},
            )
    else:
        result = _api(
            "sendMessage",
            json={
                "chat_id": _chat_id(),
                "text": caption,
                "parse_mode": "MarkdownV2",
                "reply_markup": keyboard,
                "disable_web_page_preview": False,
            },
        )

    if result.get("ok"):
        msg_id = result["result"]["message_id"]
        # Registra aprovação pendente com schema estendido
        entrada = {
            "post_id": post_id,
            "sheets_row_id": sheets_row_id,
            "title": title,
            "ig_image_path": ig_image_path,
            "ig_caption": ig_caption,
            "published_site": False,
            "published_ig": False,
        }
        _atualizar_pending(lambda d: d.__setitem__(str(msg_id), entrada))
        print(f"Card enviado. message_id={msg_id}", file=sys.stderr)

        # Envia a imagem IG como segunda mensagem para visualização
        ig_path = Path(ig_image_path)
        if ig_image_path and ig_path.exists():
            # Telegram limita caption de foto a 1024 chars — truncar antes de escapar
            caption_preview = (ig_caption[:500] + "…") if len(ig_caption) > 500 else ig_caption
            ig_caption_text = f"📸 *Arte Instagram — Post \\#{post_id}*\n\n{_escape(caption_preview)}"
            if len(ig_caption_text) > 1024:
                ig_caption_text = ig_caption_text[:1021] + "…"
            try:
                with ig_path.open("rb") as f:
                    result_ig = _api(
                        "sendPhoto",
                        data={
                            "chat_id": _chat_id(),
                            "caption": ig_caption_text,
                            "parse_mode": "MarkdownV2",
                        },
                        files={"photo": f},
                    )
                if result_ig.get("ok"):
                    print(f"Imagem IG enviada ao Telegram.", file=sys.stderr)
                else:
                    print(f"Aviso: Telegram rejeitou imagem IG: {result_ig}", file=sys.stderr)
            except Exception as e:
                print(f"Aviso: falha ao enviar imagem IG ao Telegram: {e}", file=sys.stderr)
        elif ig_image_path and not ig_path.exists():
            print(f"Aviso: imagem IG não encontrada em disco: {ig_image_path}", file=sys.stderr)

        return {"ok": True, "message_id": msg_id}
    else:
        return {"ok": False, "error": result}


def cmd_send_text(message: str) -> dict:
    """Envia mensagem de texto simples."""
    result = _api(
        "sendMessage",
        json={
            "chat_id": _chat_id(),
            "text": message,
            "parse_mode": "HTML",
        },
    )
    return {"ok": result.get("ok"), "message_id": result.get("result", {}).get("message_id")}


def _partes_texto(texto: str, limite: int) -> list[str]:
    """Divide em pedaços de até `limite` caracteres, preferindo quebrar em fim de linha."""
    partes, atual = [], ""
    for linha in texto.split("\n"):
        while len(linha) > limite:
            if atual:
                partes.append(atual)
                atual = ""
            partes.append(linha[:limite])
            linha = linha[limite:]
        if len(atual) + len(linha) + (1 if atual else 0) > limite:
            partes.append(atual)
            atual = linha
        else:
            atual = f"{atual}\n{linha}" if atual else linha
    if atual:
        partes.append(atual)
    return partes


def cmd_send_carrossel(arquivos: list, legenda: str, periodo: str, de: "date | None" = None) -> dict:
    """Envia o carrossel semanal: álbum de documentos (JPEG até 1 MB, sem recompressão do Telegram) + legenda copiável + botão.

    `de` (início da janela): o botão regerar leva a data (agsem:regen:YYYY-MM-DD) para refazer a MESMA semana."""
    import html

    chat = _chat_id()
    arquivos = [Path(a) for a in arquivos]
    if not 1 <= len(arquivos) <= 10:
        raise ValueError(f"carrossel precisa de 1 a 10 arquivos, recebeu {len(arquivos)}")
    if len(arquivos) == 1:
        with open(arquivos[0], "rb") as f:
            album = _api("sendDocument", data={"chat_id": chat}, files={"document": (arquivos[0].name, f)})
    else:
        media = [{"type": "document", "media": f"attach://f{i}"} for i in range(len(arquivos))]
        handles = [open(a, "rb") for a in arquivos]
        try:
            album = _api(
                "sendMediaGroup",
                data={"chat_id": chat, "media": json.dumps(media)},
                files={f"f{i}": (a.name, h) for i, (a, h) in enumerate(zip(arquivos, handles))},
            )
        finally:
            for h in handles:
                h.close()
    if not album.get("ok"):
        return {"ok": False, "album": False}

    cb = f"agsem:regen:{de.isoformat()}" if de else "agsem:regen"
    teclado = {"inline_keyboard": [[{"text": "🔄 Gerar de novo", "callback_data": cb}]]}
    cabecalho = f"Carrossel da agenda — {html.escape(periodo)}"
    # <pre></pre> = 11 caracteres; o escape pode inflar o texto, então medimos já escapado
    blocos = _partes_texto(html.escape(legenda), 4096 - 11 - len(cabecalho) - 2)
    ok = True
    for i, bloco in enumerate(blocos):
        texto = f"{cabecalho}\n<pre>{bloco}</pre>" if i == 0 else f"<pre>{bloco}</pre>"
        payload = {"chat_id": chat, "text": texto, "parse_mode": "HTML"}
        if i == len(blocos) - 1:
            payload["reply_markup"] = teclado
        ok = bool(_api("sendMessage", json=payload).get("ok")) and ok
    return {"ok": ok, "album": True, "mensagens": len(blocos)}


def cmd_send_alert(chave: str, mensagem: str) -> dict:
    """
    Alerta de falha da automação. Deduplica por `chave` (6 h) em .tmp/alertas_enviados.json,
    para que o mesmo erro em vários e-mails/ciclos gere um aviso só.
    `mensagem` é texto simples (será escapado para HTML).
    """
    import html as _html
    enviados = estado.ler_json(ALERTAS_FILE, {})
    agora = time.time()
    ultimo = enviados.get(chave)
    if ultimo is not None and agora - float(ultimo) < ALERTA_JANELA_SECS:
        return {"enviado": False, "motivo": "repetido"}

    texto = f"⚠️ Automação +blog com problema\n\n{_html.escape(mensagem)}"
    res = cmd_send_text(texto)
    if not res.get("ok"):
        return {"enviado": False, "motivo": "telegram_falhou"}

    def _registrar(dados: dict) -> None:
        dados[chave] = agora
        # descarta chaves antigas para o arquivo não crescer
        for k in [k for k, v in dados.items() if agora - float(v) >= 7 * 24 * 3600]:
            del dados[k]

    estado.atualizar_json(ALERTAS_FILE, {}, _registrar, indent=None)
    return {"enviado": True, "message_id": res.get("message_id")}


def _load_pending_pautas() -> dict:
    return estado.ler_json(PENDING_PAUTAS_FILE, {})


def _atualizar_pending_pautas(funcao) -> dict:
    return estado.atualizar_json(PENDING_PAUTAS_FILE, {}, funcao)


PENDING_IMAGES_FILE = TMP / "pending_images.json"


def _completar_estado_imagens(data: dict) -> dict:
    data.setdefault("cards", {})
    data.setdefault("awaiting", None)
    return data


def _load_pending_images() -> dict:
    return _completar_estado_imagens(estado.ler_json(PENDING_IMAGES_FILE, {}))


def _atualizar_pending_images(funcao) -> dict:
    return estado.atualizar_json(PENDING_IMAGES_FILE, {},
                                 lambda d: funcao(_completar_estado_imagens(d)))


def cmd_send_image_pending(data: dict) -> dict:
    """
    Card de imagem pendente: rascunho criado sem imagem destacada.
    Botões: [Usar sugestão] (se houver) e [Vou enviar foto].
    """
    post_id = data["post_id"]
    titulo = data.get("titulo", "")
    edit_url = data.get("edit_url", "")
    suggestion_path = data.get("suggestion_path", "")
    suggestion_credit = data.get("suggestion_credit", "")

    texto = (
        f"⚠️ *Sem imagem adequada*\n\n"
        f"📰 {_escape(titulo)}\n\n"
        f"O rascunho foi criado sem imagem destacada\\. "
        f"Escolha uma opção abaixo ou edite direto no WP\\.\n\n"
        f"[Editar rascunho]({_escape(edit_url)})"
    )

    row = []
    if suggestion_path and Path(suggestion_path).exists():
        row.append({"text": "✔️ Usar sugestão", "callback_data": f"usethis:{post_id}"})
    row.append({"text": "📷 Vou enviar foto", "callback_data": f"sendphoto:{post_id}"})
    keyboard = {"inline_keyboard": [row]}

    if suggestion_path and Path(suggestion_path).exists():
        caption = texto
        if suggestion_credit:
            caption += f"\n\n_Sugestão: {_escape(suggestion_credit)}_"
        if len(caption) > 1024:
            caption = caption[:1021] + "…"
        with Path(suggestion_path).open("rb") as f:
            result = _api("sendPhoto", data={
                "chat_id": _chat_id(), "caption": caption,
                "parse_mode": "MarkdownV2",
                "reply_markup": json.dumps(keyboard),
            }, files={"photo": f})
    else:
        result = _api("sendMessage", json={
            "chat_id": _chat_id(), "text": texto,
            "parse_mode": "MarkdownV2", "reply_markup": keyboard,
        })

    if result.get("ok"):
        msg_id = str(result["result"]["message_id"])
        _atualizar_pending_images(lambda d: d["cards"].__setitem__(msg_id, data))
        print(f"Card de imagem pendente enviado. message_id={msg_id}", file=sys.stderr)
        return {"ok": True, "message_id": int(msg_id)}
    return {"ok": False, "error": result}


# Ancorado na raiz do projeto: o cron roda de outro diretorio e o bot em /app.
PENDING_AGENDA_FILE = TMP / "pending_agenda.json"


def _load_pending_agenda() -> dict:
    return estado.ler_json(PENDING_AGENDA_FILE, {})


def _atualizar_pending_agenda(funcao) -> dict:
    return estado.atualizar_json(PENDING_AGENDA_FILE, {}, funcao)


def texto_card_agenda(dados: dict) -> str:
    """Texto do card de aprovacao de evento da agenda (MarkdownV2 ja escapado)."""
    e = _escape
    linhas = [f"*{e(dados.get('titulo', ''))}*", ""]
    if dados.get("quando"):
        linhas.append(f"📅 {e(dados['quando'])}")
    local = " · ".join(x for x in (dados.get("onde", ""), dados.get("cidade_nome", "")) if x)
    if local:
        linhas.append(f"📍 {e(local)}")
    if dados.get("categoria_nome"):
        linhas.append(f"🏷️ {e(dados['categoria_nome'])}")
    if dados.get("assunto_release"):
        linhas.append(f"✉️ Release: {e(dados['assunto_release'])}")
    for alerta in dados.get("alertas") or []:
        linhas.append(f"⚠️ {e(alerta)}")
    links = []
    if dados.get("preview_url"):
        links.append(f"[Ver prévia]({_escape_url(dados['preview_url'])})")
    if dados.get("edit_url"):
        links.append(f"[Editar no painel]({_escape_url(dados['edit_url'])})")
    if links:
        linhas.append("")
        linhas.append(" · ".join(links))
    return "\n".join(linhas)


def _escape_url(url: str) -> str:
    """Dentro de (...) do MarkdownV2 so ) e \\ precisam de escape."""
    return url.replace("\\", "\\\\").replace(")", "\\)")


def teclado_agenda(evento_id: int) -> dict:
    return {"inline_keyboard": [[
        {"text": "✅ Publicar na agenda", "callback_data": f"agpub:{evento_id}"},
        {"text": "🗑️ Descartar", "callback_data": f"agdesc:{evento_id}"},
    ]]}


def cmd_send_agenda(dados: dict, foto: str = "") -> dict:
    """Envia o card do evento da agenda e registra o estado por message_id."""
    texto = texto_card_agenda(dados)
    keyboard = teclado_agenda(int(dados["evento_id"]))
    msg_payload = {
        "chat_id": _chat_id(), "text": texto,
        "parse_mode": "MarkdownV2", "reply_markup": keyboard,
    }

    result = None
    if foto and not Path(foto).exists():
        print(f"[telegram_notify] Foto da agenda nao encontrada: {foto}; enviando so texto.",
              file=sys.stderr)
    elif foto:
        longo = len(texto) > 1024
        data = {"chat_id": _chat_id()}
        if longo:
            # Legenda so com o titulo em negrito; card completo vai em sendMessage.
            data["caption"] = f"*{_escape(dados.get('titulo', ''))}*"[:1024]
            data["parse_mode"] = "MarkdownV2"
        else:
            data["caption"] = texto
            data["parse_mode"] = "MarkdownV2"
            data["reply_markup"] = json.dumps(keyboard)
        with Path(foto).open("rb") as f:
            foto_res = _api("sendPhoto", data=data, files={"photo": f})
        if foto_res.get("ok"):
            if longo:
                result = _api("sendMessage", json=msg_payload)
            else:
                result = foto_res
        else:
            print(f"[telegram_notify] sendPhoto falhou ({foto_res}); enviando so texto.",
                  file=sys.stderr)

    if result is None:
        result = _api("sendMessage", json=msg_payload)

    if result.get("ok"):
        msg_id = str(result["result"]["message_id"])
        entrada = {"evento_id": int(dados["evento_id"]), "titulo": dados.get("titulo", "")}
        _atualizar_pending_agenda(lambda d: d.__setitem__(msg_id, entrada))
        print(f"Card da agenda enviado. message_id={msg_id}", file=sys.stderr)
        return {"ok": True, "message_id": int(msg_id)}
    return {"ok": False, "error": result}


def cmd_send_pauta_list(pautas: list[dict]) -> dict:
    """
    Envia lista de sugestões de pauta com botões [Produzir N].

    pautas: lista de dicts com campos: pauta_id, numero, titulo
    Exemplo:
        [{"pauta_id": "3", "numero": 1, "titulo": "O que fazer em Americana..."}, ...]
    """
    # Monta texto da mensagem
    lines = ["📋 *Pautas da semana — escolha para produzir:*\n"]
    for p in pautas:
        num = p.get("numero", "?")
        titulo = p.get("titulo", "")
        lines.append(f"{num}\\. {_escape(titulo)}")
    text = "\n".join(lines)

    # Monta teclado inline em fileiras de 5 — só o número (título já está na mensagem)
    buttons = [
        {"text": str(p.get('numero', i+1)), "callback_data": f"produce:{p['pauta_id']}"}
        for i, p in enumerate(pautas)
    ]
    rows = [buttons[i:i+5] for i in range(0, len(buttons), 5)]
    keyboard = {"inline_keyboard": rows}

    result = _api(
        "sendMessage",
        json={
            "chat_id": _chat_id(),
            "text": text,
            "parse_mode": "MarkdownV2",
            "reply_markup": keyboard,
        },
    )

    if result.get("ok"):
        msg_id = result["result"]["message_id"]
        # Registra mapeamento msg_id → lista de pautas
        lista = [
            {"pauta_id": p["pauta_id"], "numero": p.get("numero", i+1), "titulo": p.get("titulo", "")}
            for i, p in enumerate(pautas)
        ]
        _atualizar_pending_pautas(lambda d: d.__setitem__(str(msg_id), lista))
        print(f"Lista de pautas enviada. message_id={msg_id}", file=sys.stderr)
        return {"ok": True, "message_id": msg_id}
    else:
        return {"ok": False, "error": result}


def _revisoes_do_post(post_id: int):
    """Número de revisões do post no WP (só GET). None se a consulta falhar."""
    try:
        import wp_publish
        return wp_publish.contar_revisoes(post_id)
    except (Exception, SystemExit):
        return None


def _registrar_decisao(acao: str, post_id: int, user: str, **extra) -> None:
    """Grava a decisão humana no log de decisões (nunca levanta erro)."""
    try:
        import registro
        registro.registrar("decisao_humana", acao=acao, post_id=post_id, user=user, **extra)
    except Exception as e:  # noqa: BLE001
        print(f"[telegram_notify] Aviso: decisão não registrada: {e}", file=sys.stderr)


def _wp(subcomando: str, post_id: int) -> dict | None:
    """Roda wp_publish publish/trash. None se falhar (saída, JSON inválido ou exceção)."""
    try:
        r = processos.rodar([str(Path(__file__).parent / "wp_publish.py"), subcomando,
                             "--post-id", str(post_id)])
        if r.returncode != 0:
            print(f"[telegram_notify] wp_publish {subcomando} falhou: {r.stderr[:300]}", file=sys.stderr)
            return None
        dados = json.loads(r.stdout)
        return dados if isinstance(dados, dict) else None
    except Exception as e:  # noqa: BLE001
        print(f"[telegram_notify] wp_publish {subcomando} falhou: {e}", file=sys.stderr)
        return None


def _execute_action(action: str, post_id: int, sheets_row_id: str, user: str,
                    ig_image_path: str = "", ig_caption: str = "") -> dict:
    """
    Executa Publicar (site), Aprovar IG ou Descartar. (sheets_row_id: legado, ignorado)
    "ok": False quando o WordPress não confirmou: nada é registrado.
    """
    falhou = {"ok": False, "post_id": post_id, "action": action, "status": "Falhou"}

    if action == "publish":
        # Conta as revisões ANTES de publicar: revisoes > 1 = o humano editou o rascunho (alimenta o resumo diário)
        revisoes = _revisoes_do_post(post_id)
        wp_data = _wp("publish", post_id)
        if wp_data is None:
            cmd_send_text(f"❌ Não consegui publicar o post #{post_id}. Tente de novo.")
            return falhou
        _registrar_decisao("publish", post_id, user, revisoes=revisoes)
        new_status = "Publicado"
        url = wp_data.get("url", "")
        cmd_send_text(f"✅ <b>Publicado!</b>\n{url}" if url else f"✅ Post #{post_id} publicado.")

    elif action == "publish_ig":
        new_status = "Aprovado"
        _registrar_decisao("publish_ig", post_id, user)
        cmd_send_text(
            f"📸 Post #{post_id} aprovado para Instagram.\n"
            f"A arte e a legenda estão na mensagem acima — copie e poste."
        )

    else:  # discard
        if _wp("trash", post_id) is None:
            cmd_send_text(f"❌ Não consegui descartar o post #{post_id}. Tente de novo.")
            return falhou
        _registrar_decisao("discard", post_id, user)
        new_status = "Descartado"
        cmd_send_text(f"🗑 Post #{post_id} descartado por {user}.")

    return {"ok": True, "post_id": post_id, "action": action, "status": new_status}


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
    p_sr.add_argument("--sheets-row-id", required=True)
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
        result = cmd_send_pauta_list(json.loads(args.data))
    elif args.command == "send-agenda":
        result = cmd_send_agenda(json.loads(args.data), args.foto)
    elif args.command == "send-image-pending":
        result = cmd_send_image_pending(json.loads(args.data))
    elif args.command == "send-release":
        card_meta_parsed = None
        if args.card_meta:
            try:
                card_meta_parsed = json.loads(args.card_meta)
            except json.JSONDecodeError as e:
                print(f"[telegram_notify] Aviso: --card-meta JSON inválido ({e}), enviando card simples.", file=sys.stderr)
        result = cmd_send_release(
            args.post_id, args.title, args.summary,
            args.edit_url, args.cover, args.sheets_row_id,
            ig_image_path=args.ig_image,
            ig_caption=args.ig_caption,
            card_meta=card_meta_parsed,
        )
    elif args.command == "send-text":
        result = cmd_send_text(args.message)
    elif args.command == "send-alert":
        result = cmd_send_alert(args.chave, args.mensagem)

    sys.stdout.buffer.write(json.dumps(result, ensure_ascii=False, indent=2).encode("utf-8"))
    sys.stdout.buffer.write(b"\n")


if __name__ == "__main__":
    main()
