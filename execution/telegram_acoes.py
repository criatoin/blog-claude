"""Ações dos botões dos cards: publicar, aprovar para o Instagram e descartar."""
import json
import sys
from pathlib import Path

import processos
import telegram_cards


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
        print(f"[telegram_acoes] Aviso: decisão não registrada: {e}", file=sys.stderr)


def _wp(subcomando: str, post_id: int) -> dict | None:
    """Roda wp_publish publish/trash. None se falhar (saída, JSON inválido ou exceção)."""
    try:
        r = processos.rodar([str(Path(__file__).parent / "wp_publish.py"), subcomando,
                             "--post-id", str(post_id)])
        if r.returncode != 0:
            print(f"[telegram_acoes] wp_publish {subcomando} falhou: {r.stderr[:300]}", file=sys.stderr)
            return None
        dados = json.loads(r.stdout)
        return dados if isinstance(dados, dict) else None
    except Exception as e:  # noqa: BLE001
        print(f"[telegram_acoes] wp_publish {subcomando} falhou: {e}", file=sys.stderr)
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
            telegram_cards.cmd_send_text(f"❌ Não consegui publicar o post #{post_id}. Tente de novo.")
            return falhou
        _registrar_decisao("publish", post_id, user, revisoes=revisoes)
        new_status = "Publicado"
        url = wp_data.get("url", "")
        telegram_cards.cmd_send_text(f"✅ <b>Publicado!</b>\n{url}" if url else f"✅ Post #{post_id} publicado.")

    elif action == "publish_ig":
        new_status = "Aprovado"
        _registrar_decisao("publish_ig", post_id, user)
        telegram_cards.cmd_send_text(
            f"📸 Post #{post_id} aprovado para Instagram.\n"
            f"A arte e a legenda estão na mensagem acima — copie e poste."
        )

    else:  # discard
        if _wp("trash", post_id) is None:
            telegram_cards.cmd_send_text(f"❌ Não consegui descartar o post #{post_id}. Tente de novo.")
            return falhou
        _registrar_decisao("discard", post_id, user)
        new_status = "Descartado"
        telegram_cards.cmd_send_text(f"🗑 Post #{post_id} descartado por {user}.")

    return {"ok": True, "post_id": post_id, "action": action, "status": new_status}
