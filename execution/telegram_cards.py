"""Monta e envia as mensagens e os cards do Telegram."""
import json
import re
import sys
import time
from pathlib import Path

from dotenv import load_dotenv

import estado
import telegram_api
import telegram_pendencias as pend

load_dotenv()

ALERTA_JANELA_SECS = 6 * 3600  # mesma chave não é reenviada antes disso

_chat_id = telegram_api.chat_id
_api = telegram_api.chamar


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


# ─── Texto que cabe no Telegram ───────────────────────────────────────────────

# Link [rótulo](url), caractere escapado ou marca de negrito/itálico do MarkdownV2
_MARCAS = re.compile(r"\[((?:\\.|[^\]\\])*)\]\(((?:\\.|[^)\\])*)\)|\\(.)|[*_]", re.S)


def _cortar(texto, n: int) -> str:
    """Corta texto PURO (antes de escapar) em até n caracteres."""
    texto = str(texto)
    if len(texto) <= n:
        return texto
    return texto[:n - 1].rstrip() + "…" if n > 0 else ""


def _ajustar(montar, limite: int = 1024) -> str:
    """
    montar(n) devolve a mensagem já escapada com os trechos limitados a n caracteres.
    Encolhe n até caber: cortar depois de escapar partiria um escape, o negrito ou o link.
    """
    n = limite
    mensagem = montar(n)
    while len(mensagem) > limite and n > 0:
        n = int(n * 0.85)
        mensagem = montar(n)
    return mensagem


def _texto_simples(texto: str) -> str:
    """Desfaz o MarkdownV2; o link vira "rótulo: url"."""
    def _trocar(m: re.Match) -> str:
        if m.group(2) is not None:
            url = re.sub(r"\\(.)", r"\1", m.group(2))
            return f"{_texto_simples(m.group(1))}: {url}"
        return m.group(3) or ""
    return _MARCAS.sub(_trocar, texto)


def _enviar_formatado(metodo: str, corpo: dict, foto=None) -> dict:
    """Envia em MarkdownV2; se o Telegram recusar (400), reenvia em texto simples com os mesmos botões."""
    def _enviar(c: dict) -> dict:
        if foto is None:
            return _api(metodo, json=c)
        foto.seek(0)
        return _api(metodo, data=c, files={"photo": foto})

    resultado = _enviar(corpo)
    if not resultado.get("ok") and resultado.get("error_code") == 400 and "parse_mode" in corpo:
        simples = {k: v for k, v in corpo.items() if k != "parse_mode"}
        chave = "caption" if "caption" in simples else "text"
        if chave in simples:
            simples[chave] = _texto_simples(simples[chave])
        print(f"[telegram_cards] {metodo} recusado; reenviando em texto simples.", file=sys.stderr)
        resultado = _enviar(simples)
    return resultado


# ─── Envios ──────────

_ROTULO_PRIORIDADE = {"alta": "alta", "media": "média", "baixa": "baixa"}


def _linhas_triagem(card_meta: dict, n: int = 1024) -> str:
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
            linhas.append(_escape("⚪ Fora da faixa verde" + (f": {_cortar(motivos, n)}" if motivos else "")))
    return "\n".join(linhas)


def cmd_send_release(post_id: int, title: str, summary: str, edit_url: str,
                     cover: str, sheets_row_id: str,
                     ig_image_path: str = "", ig_caption: str = "",
                     card_meta: dict | None = None) -> dict:
    """Envia card de aprovação com imagem, resumo e botões Site/Instagram/Descartar."""
    link = f"[Editar rascunho]({edit_url})"

    def _simples(n: int) -> str:
        return f"📰 *{_escape(_cortar(title, max(n, 100)))}*\n\n{_escape(_cortar(summary, n))}\n\n{link}"

    def _completo(n: int) -> str:
        cidade = _cortar(card_meta.get("cidade", ""), n)
        categoria = _cortar(card_meta.get("categoria", ""), n)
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
        acao_line = f"💡 {_escape(_cortar(acao, n))}" if acao else ""
        checagem_line = _escape(_cortar(card_meta.get("checagem", ""), n))
        triagem_line = _linhas_triagem(card_meta, n)
        alerta_line = (
            f"⚠️ Revisar: {_escape(_cortar('; '.join(str(a) for a in alertas[:2]), n))}"
            if alertas else ""
        )

        partes = [
            f"📰 *{_escape(_cortar(title, max(n, 100)))}*",
            loc_cat,
            "",
            _escape(_cortar(por_que[:200], n)),
            "",
            scores,
            urg_line,
            acao_line,
            checagem_line,
            triagem_line,
            alerta_line,
            "",
            link,
        ]
        return re.sub(r"\n{3,}", "\n\n", "\n".join(p for p in partes if p is not None)).strip()

    # 1024 = limite do Telegram para legenda de foto
    caption = _ajustar(_completo if card_meta else _simples)

    # Monta botões: Site sempre presente; IG só se tiver imagem
    row = [{"text": "✅ Site", "callback_data": f"publish:{post_id}:{sheets_row_id}"}]
    if ig_image_path:
        row.append({"text": "📸 Instagram", "callback_data": f"publish_ig:{post_id}:{sheets_row_id}"})
    row.append({"text": "🗑 Descartar", "callback_data": f"discard:{post_id}:{sheets_row_id}"})
    keyboard = {"inline_keyboard": [row]}

    corpo = {"chat_id": _chat_id(), "parse_mode": "MarkdownV2"}
    cover_path = Path(cover)
    if cover_path.is_file():
        with cover_path.open("rb") as f:
            result = _enviar_formatado(
                "sendPhoto", {**corpo, "caption": caption, "reply_markup": json.dumps(keyboard)}, f)
    else:
        result = _enviar_formatado(
            "sendMessage",
            {**corpo, "text": caption, "reply_markup": keyboard, "disable_web_page_preview": False},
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
        pend._atualizar_pending(lambda d: d.__setitem__(str(msg_id), entrada))
        print(f"Card enviado. message_id={msg_id}", file=sys.stderr)

        # Envia a imagem IG como segunda mensagem para visualização
        ig_path = Path(ig_image_path)
        if ig_image_path and ig_path.exists():
            # Telegram limita caption de foto a 1024 chars — truncar antes de escapar
            caption_preview = (ig_caption[:500] + "…") if len(ig_caption) > 500 else ig_caption
            ig_caption_text = _ajustar(
                lambda n: f"📸 *Arte Instagram — Post \\#{post_id}*\n\n{_escape(_cortar(caption_preview, n))}")
            try:
                with ig_path.open("rb") as f:
                    result_ig = _enviar_formatado(
                        "sendPhoto",
                        {"chat_id": _chat_id(), "caption": ig_caption_text, "parse_mode": "MarkdownV2"},
                        f,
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
    enviados = estado.ler_json(pend.ALERTAS_FILE, {})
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

    estado.atualizar_json(pend.ALERTAS_FILE, {}, _registrar, indent=None)
    return {"enviado": True, "message_id": res.get("message_id")}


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
    aviso_link = (data.get("card_meta") or {}).get("aviso_link", "")

    def _texto(n: int, credito: str = "") -> str:
        texto = (
            f"⚠️ *Sem imagem adequada*\n\n"
            f"📰 {_escape(_cortar(titulo, max(n, 100)))}\n\n"
            f"O rascunho foi criado sem imagem destacada\\. "
            f"Escolha uma opção abaixo ou edite direto no WP\\.\n\n"
            f"[Editar rascunho]({_escape(edit_url)})"
        )
        if aviso_link:
            texto += f"\n\n⚠️ {_escape(_cortar(aviso_link, n))}"
        if credito:
            texto += f"\n\n_Sugestão: {_escape(_cortar(credito, n))}_"
        return texto

    row = []
    if suggestion_path and Path(suggestion_path).exists():
        row.append({"text": "✔️ Usar sugestão", "callback_data": f"usethis:{post_id}"})
    row.append({"text": "📷 Vou enviar foto", "callback_data": f"sendphoto:{post_id}"})
    keyboard = {"inline_keyboard": [row]}

    corpo = {"chat_id": _chat_id(), "parse_mode": "MarkdownV2"}
    if suggestion_path and Path(suggestion_path).exists():
        caption = _ajustar(lambda n: _texto(n, suggestion_credit))
        with Path(suggestion_path).open("rb") as f:
            result = _enviar_formatado(
                "sendPhoto", {**corpo, "caption": caption, "reply_markup": json.dumps(keyboard)}, f)
    else:
        result = _enviar_formatado(
            "sendMessage", {**corpo, "text": _ajustar(_texto, 4096), "reply_markup": keyboard})

    if result.get("ok"):
        msg_id = str(result["result"]["message_id"])
        pend._atualizar_pending_images(lambda d: d["cards"].__setitem__(msg_id, data))
        print(f"Card de imagem pendente enviado. message_id={msg_id}", file=sys.stderr)
        return {"ok": True, "message_id": int(msg_id)}
    return {"ok": False, "error": result}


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


def _cortar_dados(dados: dict, n: int) -> dict:
    """Mesmo card com os textos limitados a n caracteres (links intactos)."""
    curto = dict(dados)
    for chave in ("quando", "onde", "cidade_nome", "categoria_nome", "assunto_release"):
        if curto.get(chave):
            curto[chave] = _cortar(curto[chave], n)
    curto["titulo"] = _cortar(curto.get("titulo", ""), max(n, 100))
    curto["alertas"] = [_cortar(a, n) for a in curto.get("alertas") or []]
    return curto


def cmd_send_agenda(dados: dict, foto: str = "") -> dict:
    """Envia o card do evento da agenda e registra o estado por message_id."""
    texto = _ajustar(lambda n: texto_card_agenda(_cortar_dados(dados, n)), 4096)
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
            data["caption"] = f"*{_escape(_cortar(dados.get('titulo', ''), 400))}*"
            data["parse_mode"] = "MarkdownV2"
        else:
            data["caption"] = texto
            data["parse_mode"] = "MarkdownV2"
            data["reply_markup"] = json.dumps(keyboard)
        with Path(foto).open("rb") as f:
            foto_res = _enviar_formatado("sendPhoto", data, f)
        if foto_res.get("ok"):
            if longo:
                result = _enviar_formatado("sendMessage", msg_payload)
            else:
                result = foto_res
        else:
            print(f"[telegram_notify] sendPhoto falhou ({foto_res}); enviando so texto.",
                  file=sys.stderr)

    if result is None:
        result = _enviar_formatado("sendMessage", msg_payload)

    if result.get("ok"):
        msg_id = str(result["result"]["message_id"])
        entrada = {"evento_id": int(dados["evento_id"]), "titulo": dados.get("titulo", "")}
        pend._atualizar_pending_agenda(lambda d: d.__setitem__(msg_id, entrada))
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
        pend._atualizar_pending_pautas(lambda d: d.__setitem__(str(msg_id), lista))
        print(f"Lista de pautas enviada. message_id={msg_id}", file=sys.stderr)
        return {"ok": True, "message_id": msg_id}
    else:
        return {"ok": False, "error": result}
