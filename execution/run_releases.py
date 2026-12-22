"""
run_releases.py — Pipeline autônomo de releases: Gmail → WP rascunho → Telegram.

Fluxo:
  1. gmail_fetch.py → lista de emails não lidos
  2. Para cada email: llm_call() avalia relevância → não relevante: pula
  3. llm_call() reescreve post → JSON {titulo, slug, html, wp_category_id, credito_imagem}
  4. Link repetido: wp_publish.py find --slug <slug> (já existe no WP? segue, com alerta no card)
  5. Pipeline imagem: image_select.py (anexos do email) → image_process.py (sempre foto do email)
  6. legenda via llm_call() + checagem factual; só então a arte (instagram_image.py)
  7. wp_publish.py create --category-id <id>
  8. telegram_notify.py send-release (SEM --listen — bot daemon cuida dos callbacks)
  9. Imprime resumo

Triagem (2026-12-14): antes de gastar LLM/criar rascunho descarta evento que já passou e assunto
repetido (ver triagem.py); toda decisão vai para .tmp/decisoes.jsonl (registro.py). Faixa verde
é só modo sombra (aparece no card, nunca publica sozinha).

Uso:
    python execution/run_releases.py [--max 10] [--dry-run]
"""

import argparse
import hashlib
import json
import os
import sys
from pathlib import Path

from dotenv import load_dotenv

load_dotenv()

from datetime import datetime

import config
import estado
import processos
import registro
import triagem
from config import CATEGORY_NAMES, VALID_CATEGORY_IDS
from slugs import slug_curto


def _guard_horario() -> None:
    """Roda apenas em dias úteis (seg-sex) entre 8h e 18h (horário de Brasília explícito)."""
    agora = datetime.now(config.FUSO)
    if agora.weekday() >= 5 or not (8 <= agora.hour < 18):
        print(f"[releases] Fora do horário operacional ({agora.strftime('%a %H:%M')}). Encerrando.")
        sys.exit(0)


SCRIPT_DIR = Path(__file__).parent
PROJECT_DIR = config.RAIZ
OUTPUT_DIR = str(config.TMP)
PROCESSED_FILE = config.TMP / "processed_emails.json"
TRAVA_CICLO = config.TMP / "run_releases"  # um ciclo por vez


PROCESSED_LIMITE = 3000
MAX_TENTATIVAS = 5  # ciclos com erro antes de desistir de um e-mail


def _load_processed_lista() -> list:
    """IDs já processados, em ordem de inserção (mais antigo primeiro), sem duplicatas."""
    try:
        dados = estado.ler_json(PROCESSED_FILE, [])
    except OSError:
        return []
    return list(dict.fromkeys(dados))


def _load_processed() -> set:
    return set(_load_processed_lista())


def _mark_processed(email_id: str) -> None:
    def _marcar(lista: list) -> None:
        nova = [i for i in dict.fromkeys(lista) if i != email_id]
        nova.append(email_id)  # reinsere no fim: o corte preserva sempre os mais recentes
        lista[:] = nova[-PROCESSED_LIMITE:]

    estado.atualizar_json(PROCESSED_FILE, [], _marcar, indent=None)


_run = processos.rodar


def _run_json(args: list[str]) -> dict | list | None:
    """Executa script e parseia stdout como JSON. Retorna None em caso de erro."""
    return processos.rodar_json(args, "run_releases", executor=_run)


def _alertar(chave: str, mensagem: str) -> None:
    """Alerta no Telegram (deduplicado por chave em 6 h pelo telegram_notify). Nunca levanta erro."""
    try:
        r = _run([str(SCRIPT_DIR / "telegram_notify.py"), "send-alert",
                  "--chave", chave, "--mensagem", mensagem])
        if r.returncode != 0:
            print(f"[run_releases] Aviso: alerta não enviado ({r.stderr[:200]})", file=sys.stderr)
    except Exception as e:
        print(f"[run_releases] Aviso: alerta não enviado ({e})", file=sys.stderr)


def _texto_puro(html: str) -> str:
    import html as _h
    import re as _re
    return _h.unescape(_re.sub(r"<[^>]+>", " ", html or "")).strip()


MIN_CHARS_MATERIA = 200
JANELA_RECENTES_DIAS = 60


def _hoje_sp():
    return datetime.now(config.FUSO).date()


def _reg(dry_run: bool, evento: str, **dados) -> None:
    """Grava no registro de decisões (não grava em --dry-run). Nunca levanta erro."""
    if not dry_run:
        registro.registrar(evento, **dados)


def _descartar(email: dict, etapa: str, motivo: str, dry_run: bool, marcar: bool = True, **extra) -> dict:
    """Descarte registrado de um e-mail (relevância, evento passado, assunto repetido)."""
    email_id = email.get("id", "?")
    if not dry_run and marcar:
        _mark_processed(email_id)
    _reg(dry_run, "email_descartado", email_id=email_id, assunto=email.get("subject", "")[:200],
         remetente=triagem.normalizar_remetente(email.get("sender", "")), motivo=motivo, etapa=etapa, **extra)
    return {"email_id": email_id, "relevante": False, "motivo": motivo, "etapa": etapa, **extra}


def _buscar_recentes() -> list[dict] | None:
    """Posts dos últimos 60 dias (draft/publish/future) para a triagem de assunto repetido. None = falhou."""
    r = _run_json([str(SCRIPT_DIR / "wp_publish.py"), "recent", "--days", str(JANELA_RECENTES_DIAS)])
    if not isinstance(r, list):
        print("[run_releases] Aviso: não consegui listar posts recentes no WordPress.", file=sys.stderr)
        return None
    print(f"[run_releases] {len(r)} post(s) recente(s) carregado(s) para triagem de assunto.", file=sys.stderr)
    return r


def _resumo_post(p: dict) -> dict:
    return {"id": p.get("id"), "titulo": p.get("title", ""), "status": p.get("status", "")}


def _pipeline_imagem(email: dict, slug: str, titulo: str = "", fatos: dict | None = None) -> dict:
    """
    Seleciona a imagem de capa. Regra editorial (2026-11-11): SEMPRE as fotos do email.
    Sem banco de imagens (Unsplash/Pexels), sem IA e sem validação por visão — a foto
    de melhor pontuação (image_select) vira a capa. Logos/ícones já são descartados pelo
    image_select (arquivo < 20KB). Sem anexo aproveitável → cover_path vazio e o chamador
    gera o card de pendência (humano envia a foto).
    Retorna dict:
      cover_path        — capa ("" se o email não trouxe foto aproveitável)
      credit            — crédito da capa (sempre "" — foto de divulgação)
      suggestion_path / suggestion_credit — mantidos por compatibilidade, sempre vazios
    """
    vazio = {"cover_path": "", "credit": "", "suggestion_path": "", "suggestion_credit": ""}
    attachments = email.get("attachments", [])

    scored = []
    for att in attachments:
        r = _run_json([str(SCRIPT_DIR / "image_select.py"), "--images", att])
        if r and r.get("path") and r.get("score", -1) >= 0:
            scored.append(r)
    scored.sort(key=lambda x: x.get("score", 0), reverse=True)
    print(f"[run_releases] {len(scored)} foto(s) do email para avaliar.", file=sys.stderr)

    for candidate in scored:
        proc_result = _run_json([
            str(SCRIPT_DIR / "image_process.py"),
            "--input", candidate["path"], "--slug", slug, "--output-dir", OUTPUT_DIR,
        ])
        if proc_result and proc_result.get("path"):
            print(f"[run_releases] Usando foto do email: {Path(candidate['path']).name}", file=sys.stderr)
            return {**vazio, "cover_path": proc_result["path"]}

    print("[run_releases] Email sem foto aproveitável — card de pendência.", file=sys.stderr)
    return vazio


def _agenda_da_comunidade(email: dict, body_text: str, fatos: dict, dry_run: bool) -> None:
    """1b. Eventos gratuitos do release viram rascunhos + card. Nunca derruba o pipeline."""
    email_id = email.get("id", "?")
    try:
        import agenda_eventos
        from datetime import date as _date
        ag = agenda_eventos.processar_release(
            email, body_text, fatos, _date.today(),
            capa=lambda: _pipeline_imagem(email, f"agenda-{hashlib.sha1(str(email_id).encode()).hexdigest()[:12]}")["cover_path"],
            dry_run=dry_run,
        )
        if ag.get("pulado"):
            print("[run_releases]   Agenda: já processada, pulando.", file=sys.stderr)
        else:
            print(f"[run_releases]   Agenda: {ag['aceitos']} aceito(s), {ag['cards']} card(s), "
                  f"{len(ag['recusados'])} recusado(s)", file=sys.stderr)
            for r in ag["recusados"]:
                print(f"[run_releases]     recusado: {r['titulo']} ({r['motivo_recusa']})", file=sys.stderr)
            for er in ag["erros"]:
                print(f"[run_releases]     erro agenda: {er}", file=sys.stderr)
    except (Exception, SystemExit) as e:
        print(f"[run_releases]   Agenda falhou (seguindo): {e}", file=sys.stderr)


def _triagem_barata(email: dict, body_text: str, fatos: dict,
                    recentes: list[dict] | None, dry_run: bool) -> dict | None:
    """
    1c. Antes de gastar LLM: evento que já passou e assunto repetido. Devolve o descarte ou None.
    Qualquer falha aqui só desliga a triagem — nunca derruba o pipeline.
    """
    from agenda_release import eh_agenda
    try:
        modo_agenda = eh_agenda(body_text)
        if triagem.evento_passado(body_text, fatos, _hoje_sp()):
            print("[run_releases]   Evento já passou — descartado.", file=sys.stderr)
            return _descartar(email, "evento_passado", "Evento já passou", dry_run)
        if recentes and not modo_agenda:   # release de agenda tem título genérico recorrente: não compara
            parecido = triagem.assunto_repetido(email.get("subject", ""), fatos, recentes)
            if parecido:
                print(f"[run_releases]   Assunto repetido (#{parecido.get('id')} {parecido.get('title', '')[:50]}) — descartado.",
                      file=sys.stderr)
                return _descartar(email, "assunto_repetido", "Assunto já tem post recente", dry_run,
                                  parecido_com=_resumo_post(parecido))
    except Exception as e:  # noqa: BLE001
        print(f"[run_releases]   Triagem falhou (seguindo sem ela): {e}", file=sys.stderr)
    return None


def _gerar_conteudo(email: dict, body_text: str, fatos: dict, avaliacao: dict,
                    hierarchy: dict) -> tuple[dict, bool]:
    """4. Matéria (post, modo_agenda)."""
    from editorial import gerar_arte_com_validacao
    from agenda_release import eh_agenda, montar_post_agenda

    print(f"[run_releases]   4/7 Gerando conteúdo...", file=sys.stderr)
    sender = email.get("sender", "")
    # Release de AGENDA (vários blocos de data) é publicado na íntegra, montado por código:
    # reescrever com IA perdia itens e trocava dados (ver directives/release-to-post.md).
    modo_agenda = eh_agenda(body_text)   # reavalia fora do try: aqui a falha é real
    if modo_agenda:
        post = montar_post_agenda(body_text, fatos, sender=sender)
        print(f"[run_releases]   Modo agenda: {post['_blocos']} blocos publicados na íntegra (sem reescrita).",
              file=sys.stderr)
    else:
        post = gerar_arte_com_validacao(
            body_text, fatos, avaliacao, sender=sender,
            release_titulo=email.get("subject", ""), hierarchy=hierarchy,
        )
    return post, modo_agenda


def _conteudo_falhou(email: dict, post: dict, dry_run: bool) -> dict | None:
    """Nunca cria rascunho vazio: modelo fora do ar → alerta e tenta de novo na próxima hora."""
    if not (post.get("_fallback") or len(_texto_puro(post.get("html", ""))) < MIN_CHARS_MATERIA):
        return None
    email_id = email.get("id", "?")
    subject = email.get("subject", "")
    detalhe = post.get("_erro") or post.get("_fallback") or "matéria sem texto suficiente"
    print(f"[run_releases]   Conteúdo não gerado ({detalhe}). Sem rascunho; e-mail fica para a próxima hora.",
          file=sys.stderr)
    if not dry_run:
        _alertar(
            f"conteudo_falhou:{str(detalhe)[:80]}",
            f"Não consegui escrever a matéria do e-mail \"{subject[:80]}\" e NÃO criei rascunho. "
            f"Erro: {str(detalhe)[:200]}. O e-mail será tentado de novo no próximo ciclo. "
            f"Se o erro for de modelo inexistente, trocar CREATIVE_MODEL no Coolify.",
        )
    _reg(dry_run, "erro_pipeline", email_id=email_id, etapa="conteudo", erro=str(detalhe)[:300])
    return {"email_id": email_id, "relevante": True, "erro": "conteudo_falhou", "detalhe": str(detalhe)}


def _categoria_e_tags(post: dict, avaliacao: dict, fatos: dict) -> tuple[int, list]:
    wp_category_id = post.get("wp_category_id", 12)
    if wp_category_id not in VALID_CATEGORY_IDS:
        print(f"[run_releases]   Categoria inválida ({wp_category_id}), usando Eventos (12).", file=sys.stderr)
        wp_category_id = 12
    # Tags só do vocabulário controlado (cidade + temas); o resto que o modelo inventa é descartado
    from tags_controladas import filtrar_tags
    tags = filtrar_tags(post.get("tags", []), post.get("_cidade") or avaliacao.get("cidade", ""), fatos)
    return wp_category_id, tags


def _repetido_pelo_titulo(email: dict, titulo: str, fatos: dict,
                          recentes: list[dict], dry_run: bool) -> dict | None:
    """Assunto repetido, 2ª passada: agora com o título gerado (a 1ª foi com o assunto do e-mail)."""
    try:
        parecido = triagem.assunto_repetido(titulo, fatos, recentes)
    except Exception as e:  # noqa: BLE001
        print(f"[run_releases]   Triagem de assunto falhou (seguindo): {e}", file=sys.stderr)
        parecido = None
    if not parecido:
        return None
    print(f"[run_releases]   Assunto repetido (#{parecido.get('id')}) — sem rascunho.", file=sys.stderr)
    return _descartar(email, "assunto_repetido", "Assunto já tem post recente", dry_run,
                      parecido_com=_resumo_post(parecido), titulo_gerado=titulo)


def _gerar_legendas(post: dict, fatos: dict, hierarchy: dict) -> tuple[str, str]:
    """5. Legendas do Instagram (sem créditos — exclusivos do WP): (curta, longa)."""
    from editorial import gerar_legenda, validate_instagram_output_against_hierarchy
    from text_guard import limpar_texto

    print(f"[run_releases]   5/7 Gerando legenda IG...", file=sys.stderr)
    legendas = gerar_legenda(
        fatos, post.get("resumo_telegram", ""),
        arte_instagram=post.get("texto_arte"),
        hierarchy=hierarchy,
    )
    legenda_curta, _ = limpar_texto(legendas.get("legenda_curta", ""))
    legenda_longa, _ = limpar_texto(legendas.get("legenda_contexto", ""))

    # Valida saída de arte e legenda contra a hierarquia editorial
    erros_hierarquia = validate_instagram_output_against_hierarchy(
        post.get("texto_arte", {}), legendas, hierarchy, fatos
    )
    if erros_hierarquia:
        print(f"[run_releases]   Aviso hierarquia: {erros_hierarquia}", file=sys.stderr)
    return legenda_curta, legenda_longa


def _checar_fatos(body_text: str, post: dict, legenda_curta: str, modo_agenda: bool) -> tuple[dict, dict]:
    """6. Checagem factual (código + Jev) com até 2 correções automáticas: (post, checagem)."""
    from editorial_checagem import checar_e_corrigir
    import fact_check as _fc

    print(f"[run_releases]   6/7 Checando fatos (código + Jev)...", file=sys.stderr)
    if modo_agenda:
        # O corpo é cópia do release: nada a conferir nem a "corrigir" (corrigir = reescrever).
        # Confere só o que a IA escreveu: a legenda do Instagram.
        checagem = _fc.verificar_post(body_text, {"texto_arte": {}}, legenda_curta)
    else:
        post, checagem = checar_e_corrigir(body_text, post, legenda_curta)
    return post, checagem


def _arte_instagram(post: dict, titulo: str, slug: str, wp_category_id: int,
                    cover_path: str, arte_trocada: bool) -> str:
    """6b. Arte do Instagram; devolve o caminho ("" se não houver capa ou falhar)."""
    if not (cover_path and Path(cover_path).exists()):
        return ""
    category_name = CATEGORY_NAMES.get(wp_category_id, "Eventos")
    if arte_trocada:
        art_title, art_subtitle = titulo, ""
        print("[run_releases]   Checagem apontou a arte: usando o título checado no lugar do texto da arte.",
              file=sys.stderr)
    else:
        art_title = post.get("texto_arte", {}).get("titulo_principal", "") or titulo
        art_subtitle = post.get("texto_arte", {}).get("linha_apoio", "")
    ig_args = [
        str(SCRIPT_DIR / "instagram_image.py"),
        "--cover", cover_path,
        "--slug", slug,
        "--title", titulo,
        "--category", category_name,
        "--output-dir", OUTPUT_DIR,
    ]
    if art_title:
        ig_args += ["--art-title", art_title]
    if art_subtitle:
        ig_args += ["--art-subtitle", art_subtitle]
    ig_result = _run_json(ig_args)
    return ig_result.get("path", "") if ig_result else ""


def _montar_card(post: dict, checagem: dict, avaliacao: dict, html: str,
                 arte_trocada: bool, modo_agenda: bool) -> dict:
    """7. Resumo para o card do Telegram."""
    from editorial_checagem import resumo_telegram
    # Data relativa no texto ("nesta sexta (11)", "amanhã"): só avisa no card, não reescreve.
    # Modo agenda é cópia do release, fora do nosso controle.
    from text_guard import datas_relativas
    relativas = [] if modo_agenda else datas_relativas(html)

    print(f"[run_releases]   7/7 Montando resumo Telegram...", file=sys.stderr)
    card_meta = resumo_telegram(post, checagem, avaliacao)
    if arte_trocada:
        card_meta.setdefault("alertas", []).append("Texto da arte trocado pelo título checado")
    if relativas:
        card_meta.setdefault("alertas", []).append(f"Data relativa no texto: {', '.join(relativas)}")
    return card_meta


def _html_com_creditos(html: str, sender: str, creditos: dict, foto_credit: str,
                       wp_category_id: int, modo_agenda: bool) -> str:
    """HTML com "Veja também" e bloco de créditos ao final (exclusivo WordPress)."""
    sender_clean = sender.split("<")[0].strip() or sender.split("@")[0]
    credito_texto = creditos.get("texto", "").strip() or f"reescrito pela equipe do +blog com informações de {sender_clean}"
    if modo_agenda:
        creditos_html = f'<p><em>Fotos: {foto_credit}</em></p>'   # aviso e autoria já estão no corpo
    else:
        creditos_html = f'<p><em>Texto: {credito_texto}. Fotos: {foto_credit}</em></p>'
    # "Veja também" (links internos): junto DEPOIS da checagem factual; é navegação, não fato.
    from links_internos import paragrafo_veja_tambem
    veja_tambem = paragrafo_veja_tambem(wp_category_id, CATEGORY_NAMES.get(wp_category_id, "Eventos"), modo_agenda)
    return html + "\n" + veja_tambem + "\n" + creditos_html


def _alerta_link_repetido(slug: str) -> str:
    """Texto do alerta se outro post já usa este link; "" se não usa ou se a consulta falhou."""
    if not slug:
        return ""
    existente = _run_json([str(SCRIPT_DIR / "wp_publish.py"), "find", "--slug", slug])
    if not (existente and existente.get("exists")):
        return ""
    situacao = {"publish": "publicado", "future": "agendado"}.get(existente.get("status"), "rascunho")
    print(f"[run_releases]   Link já usado no WP (#{existente['post_id']}) — sigo com alerta.", file=sys.stderr)
    return (f"Já existe um post com este mesmo link (#{existente['post_id']}, {situacao}). "
            "Confira se não é repetido.")


def _criar_rascunho(titulo: str, html: str, wp_category_id: int, cover_path: str, tags: list,
                    slug: str = "") -> dict | None:
    wp_args = [
        str(SCRIPT_DIR / "wp_publish.py"), "create",
        "--title", titulo,
        "--html", html,
        "--category-id", str(wp_category_id),
    ]
    if cover_path:
        wp_args += ["--image-path", cover_path]
    if tags:
        wp_args += ["--tags", ",".join(tags)]
    if slug:
        wp_args += ["--slug", slug]
    return _run_json(wp_args)


def _gravar_seo(post: dict, fatos: dict, avaliacao: dict, post_id: int, card_meta: dict) -> bool:
    """SEO (All in One SEO): título, meta description e palavra-chave, montados por regra a partir da matéria."""
    from seo_fields import montar_seo
    seo = montar_seo(post, fatos, cidade=post.get("_cidade") or avaliacao.get("cidade", ""))
    seo_res = _run_json([
        str(SCRIPT_DIR / "wp_publish.py"), "set-seo",
        "--post-id", str(post_id),
        "--title", seo["title"],
        "--description", seo["description"],
        "--keyphrase", seo["keyphrase"],
    ])
    if seo_res and seo_res.get("seo_gravado"):
        print(f"[run_releases]   SEO gravado: {seo['title']} | {seo['keyphrase']}", file=sys.stderr)
        return True
    print(f"[run_releases]   Aviso: SEO não confirmado no WP — preencher manualmente.", file=sys.stderr)
    card_meta.setdefault("alertas", []).append("SEO não foi gravado no WordPress — preencher no editor")
    return False


def _avaliar_faixa_verde(post: dict, checagem: dict, tem_capa: bool, cidade_post: str, body_text: str,
                         fatos: dict, modo_agenda: bool, sender: str, seo_ok: bool,
                         link_repetido: bool = False) -> tuple[bool, list]:
    """Faixa verde em modo sombra: só informa no card e no registro, nunca publica."""
    try:
        verde, motivos_faixa = triagem.faixa_verde(
            checagem, tem_capa, cidade_post,
            triagem.evento_passado(body_text, fatos, _hoje_sp()), modo_agenda, sender, registro.ler(),
        )
    except Exception as e:  # noqa: BLE001
        print(f"[run_releases]   Faixa verde falhou: {e}", file=sys.stderr)
        verde, motivos_faixa = False, ["triagem falhou"]
    if not seo_ok:
        verde = False
        motivos_faixa.append("SEO não gravado")
    if post.get("_fallback"):
        verde = False
        motivos_faixa.append("conteúdo de fallback")
    if link_repetido:
        verde = False
        motivos_faixa.insert(0, "link igual ao de outro post")   # o card mostra só os primeiros
    return verde, motivos_faixa


def _notificar_telegram(post: dict, post_id: int, titulo: str, slug: str, html: str, edit_url: str,
                        wp_category_id: int, img: dict, ig_path: str, legenda_curta: str,
                        legenda_longa: str, card_meta: dict) -> bool:
    """Card de aprovação completo ou, sem capa, card de imagem pendente. False (com alerta) se não saiu."""
    cover_path = img["cover_path"]
    if cover_path:
        # Fluxo normal: card completo de aprovação
        notify_args = [
            str(SCRIPT_DIR / "telegram_notify.py"), "send-release",
            "--post-id", str(post_id),
            "--title", titulo,
            "--summary", post.get("resumo_telegram", html[:300].replace("<", "").replace(">", "")[:200]),
            "--edit-url", edit_url,
            "--cover", cover_path,
            "--card-meta", json.dumps(card_meta, ensure_ascii=False),
        ]
        if ig_path:
            notify_args += ["--ig-image", ig_path, "--ig-caption", legenda_curta]
        notify_result = _run(notify_args)
    else:
        # Sem imagem aprovada: card de pendência — humano decide a imagem
        pending_entry = {
            "post_id": post_id,
            "slug": slug,
            "titulo": titulo,
            "category_name": CATEGORY_NAMES.get(wp_category_id, "Eventos"),
            "art_title": post.get("texto_arte", {}).get("titulo_principal", "") or titulo,
            "art_subtitle": post.get("texto_arte", {}).get("linha_apoio", ""),
            "legenda_curta": legenda_curta,
            "legenda_longa": legenda_longa,
            "edit_url": edit_url,
            "summary": post.get("resumo_telegram", ""),
            "card_meta": card_meta,
            "suggestion_path": img["suggestion_path"],
            "suggestion_credit": img["suggestion_credit"],
        }
        notify_result = _run([
            str(SCRIPT_DIR / "telegram_notify.py"), "send-image-pending",
            "--data", json.dumps(pending_entry, ensure_ascii=False),
        ])
    if notify_result.returncode != 0:
        print(f"[run_releases]   Aviso: telegram_notify falhou ({notify_result.returncode}):\n{notify_result.stderr[:300]}", file=sys.stderr)
        _alertar(f"card_falhou:{post_id}",
                 f"O card do rascunho #{post_id} não chegou ao Telegram: \"{titulo[:200]}\". Revisar direto: {edit_url}")
        return False
    return True


def processar_email(email: dict, dry_run: bool = False, recentes: list[dict] | None = None) -> dict:
    """
    Processa um email pelo pipeline completo. Retorna dict com resultado.
    `recentes`: posts recentes do WP (lista compartilhada no ciclo) para a triagem de assunto repetido;
    None desliga essa triagem. O rascunho criado é acrescentado a ela.
    """
    from editorial import extrair_fatos, avaliar_relevancia, extract_editorial_hierarchy

    email_id = email.get("id", "?")
    subject = email.get("subject", "")
    sender = email.get("sender", "")
    body_text = email.get("body_text", "") or email.get("body_html", "")[:8000]

    # Deduplicação: arquivo local
    if not dry_run and email_id in _load_processed():
        print(f"\n[run_releases] → Já processado (arquivo), pulando: {subject[:60]}", file=sys.stderr)
        return {"email_id": email_id, "relevante": False, "motivo": "Já processado anteriormente"}

    print(f"\n[run_releases] → Processando: {subject[:60]}", file=sys.stderr)

    # 1. Extrai fatos
    print(f"[run_releases]   1/7 Extraindo fatos...", file=sys.stderr)
    fatos = extrair_fatos(body_text)

    _agenda_da_comunidade(email, body_text, fatos, dry_run)

    descarte = _triagem_barata(email, body_text, fatos, recentes, dry_run)
    if descarte:
        return descarte

    # 2. Avalia relevância
    print(f"[run_releases]   2/7 Avaliando relevância...", file=sys.stderr)
    avaliacao = avaliar_relevancia(body_text, fatos)

    if not avaliacao.get("relevante", False):
        motivo = avaliacao.get("motivo_aprovacao_ou_descarte", "Não relevante")
        print(f"[run_releases]   Não relevante: {motivo}", file=sys.stderr)
        # Avaliação real → marca como processado (senão o SINCE do Gmail reavalia a cada hora).
        # Falha da avaliação (_erro) → não marca: tenta de novo no próximo ciclo.
        resultado = _descartar(email, "relevancia", motivo, dry_run, marcar=not avaliacao.get("_erro"))
        if avaliacao.get("_erro"):
            resultado["falha_avaliacao"] = True
        return resultado

    # 3. Hierarquia editorial — define foco antes de gerar arte e legenda
    print(f"[run_releases]   3/7 Definindo hierarquia editorial...", file=sys.stderr)
    hierarchy = extract_editorial_hierarchy(body_text, fatos)
    print(f"[run_releases]   Foco: {hierarchy.get('foco_principal', '')[:80]}", file=sys.stderr)
    if hierarchy.get("atividades_passadas"):
        print(f"[run_releases]   Passadas (excluir do foco): {hierarchy['atividades_passadas']}", file=sys.stderr)

    # 4. Gera conteúdo editorial com validação e retentativa automática
    post, modo_agenda = _gerar_conteudo(email, body_text, fatos, avaliacao, hierarchy)
    falha = _conteudo_falhou(email, post, dry_run)
    if falha:
        return falha

    titulo = post.get("titulo_site") or subject[:65]
    slug = slug_curto(post.get("slug"), titulo)   # "" = o WordPress cria o link
    nome_arquivo = slug or "post-sem-slug"        # só para os arquivos locais
    html = post.get("html", "")
    wp_category_id, tags = _categoria_e_tags(post, avaliacao, fatos)
    creditos = post.get("creditos_wordpress", {})

    print(f"[run_releases]   Título: {titulo}", file=sys.stderr)

    if recentes and not modo_agenda:
        repetido = _repetido_pelo_titulo(email, titulo, fatos, recentes, dry_run)
        if repetido:
            return repetido

    if dry_run:
        return {"email_id": email_id, "relevante": True, "titulo": titulo, "slug": slug, "dry_run": True}

    # Link repetido não descarta: avisa no card e não sobrescreve as imagens do outro post
    alerta_link = _alerta_link_repetido(slug)
    if alerta_link:
        nome_arquivo += "-" + hashlib.sha1(str(email_id).encode()).hexdigest()[:6]

    # Pipeline de imagem (usa fatos para query — sem LLM extra)
    img = _pipeline_imagem(email, nome_arquivo, titulo, fatos=fatos)
    cover_path = img["cover_path"]

    # Crédito de foto: release > gerada > Divulgação
    foto_credit = creditos.get("fotos") or img["credit"] or "Divulgação"

    legenda_curta, legenda_longa = _gerar_legendas(post, fatos, hierarchy)

    post, checagem = _checar_fatos(body_text, post, legenda_curta, modo_agenda)
    titulo = post.get("titulo_site") or titulo
    html = post.get("html", "")
    print(f"[run_releases]   Checagem: {checagem['status']} · {checagem['frases_checadas']} frases · "
          f"US$ {checagem['custo_usd']}", file=sys.stderr)

    # 6b. Arte Instagram — renderizada DEPOIS da checagem (2026-12-14): se a checagem apontou erro
    # factual no texto da arte, usa o título já checado do site em vez do texto da arte.
    arte_trocada = any(p.get("campo") == "arte"
                       for p in (checagem.get("bloqueantes") or []) + (checagem.get("alertas") or []))
    ig_path = _arte_instagram(post, titulo, nome_arquivo, wp_category_id, cover_path, arte_trocada)

    # (2026-12-14) A arte IG NÃO sobe mais para a Biblioteca de Mídia do WP: o URL nunca foi usado
    # (o card do Telegram recebe o arquivo local) e cada post gerava um anexo a mais.

    card_meta = _montar_card(post, checagem, avaliacao, html, arte_trocada, modo_agenda)
    if alerta_link:
        card_meta["aviso_link"] = alerta_link                    # card de imagem pendente
        card_meta.setdefault("alertas", []).insert(0, alerta_link)  # card completo mostra os 2 primeiros

    # Publica rascunho no WordPress
    html_final = _html_com_creditos(html, sender, creditos, foto_credit, wp_category_id, modo_agenda)
    wp_result = _criar_rascunho(titulo, html_final, wp_category_id, cover_path, tags, slug)
    if not wp_result:
        print(f"[run_releases]   Erro ao criar rascunho no WP.", file=sys.stderr)
        _reg(dry_run, "erro_pipeline", email_id=email_id, etapa="wp_criar", erro="wp_publish create falhou")
        return {"email_id": email_id, "relevante": True, "titulo": titulo, "error": "wp_publish falhou"}

    _mark_processed(email_id)
    post_id = wp_result.get("post_id")
    edit_url = wp_result.get("edit_url", "")

    seo_ok = _gravar_seo(post, fatos, avaliacao, post_id, card_meta)

    # Triagem: prioridade + faixa verde
    cidade_post = avaliacao.get("cidade") or fatos.get("cidade", "")
    card_meta["prioridade"] = triagem.prioridade(avaliacao)
    verde, motivos_faixa = _avaliar_faixa_verde(post, checagem, bool(cover_path), cidade_post, body_text,
                                                fatos, modo_agenda, sender, seo_ok, bool(alerta_link))
    card_meta["faixa_verde"] = verde
    card_meta["faixa_motivos"] = motivos_faixa
    _reg(dry_run, "rascunho_criado", email_id=email_id, post_id=post_id, titulo=titulo,
         remetente=triagem.normalizar_remetente(sender), cidade=cidade_post, checagem=checagem["status"],
         n_alertas=len(card_meta.get("alertas") or []), prioridade=card_meta["prioridade"],
         faixa_verde=verde, motivos_faixa=motivos_faixa, tem_capa=bool(cover_path))
    if recentes is not None:   # o próximo e-mail do ciclo já enxerga este rascunho
        recentes.append({"id": post_id, "title": titulo, "status": "draft",
                         "date": datetime.now().isoformat(timespec="seconds"), "link": edit_url})

    enviado = _notificar_telegram(post, post_id, titulo, nome_arquivo, html, edit_url, wp_category_id, img, ig_path,
                        legenda_curta, legenda_longa, card_meta)

    print(f"[run_releases]   Rascunho #{post_id} criado. "
          f"{'Card enviado ao Telegram.' if enviado else 'O card NÃO foi enviado.'}", file=sys.stderr)

    return {
        "email_id": email_id,
        "relevante": True,
        "titulo": titulo,
        "post_id": post_id,
        "checagem": checagem["status"],
    }


def main() -> None:
    parser = argparse.ArgumentParser(description="Pipeline autônomo de releases")
    parser.add_argument("--max", type=int, default=10, help="Máximo de emails a buscar (padrão: 10)")
    parser.add_argument("--dry-run", action="store_true", help="Avalia relevância mas não publica nada")
    args = parser.parse_args()

    _guard_horario()

    with estado.trava(TRAVA_CICLO, esperar=False) as livre:
        if not livre:
            print("[run_releases] Outro ciclo ainda está rodando. Encerrando.", file=sys.stderr)
            sys.exit(0)
        _ciclo(args)


def _contar_tentativa(email: dict, resultado: dict) -> None:
    """
    Conta os erros de cada e-mail em releases_tentativas.json. No MAX_TENTATIVAS marca como
    processado e avisa, para um e-mail com defeito não gastar IA a cada hora nem travar a fila.
    Sucesso ou descarte limpa o contador.
    """
    email_id = email.get("id")
    if email_id is None:
        return
    erro = resultado.get("erro") or resultado.get("error") or resultado.get("falha_avaliacao")
    arquivo = PROCESSED_FILE.with_name("releases_tentativas.json")
    total = 0

    def _mudar(tentativas: dict) -> None:
        nonlocal total
        if not erro:
            tentativas.pop(email_id, None)
            return
        total = tentativas[email_id] = tentativas.get(email_id, 0) + 1

    try:
        estado.atualizar_json(arquivo, {}, _mudar)
        if total < MAX_TENTATIVAS:
            return
        _mark_processed(email_id)
        estado.atualizar_json(arquivo, {}, lambda tentativas: tentativas.pop(email_id, None))
    except OSError as e:
        print(f"[run_releases] Não consegui gravar o contador de tentativas: {e}", file=sys.stderr)
        return
    assunto = str(email.get("subject", ""))[:200]
    _reg(False, "erro_pipeline", email_id=email_id, etapa="limite_tentativas", erro=str(erro)[:300])
    _alertar(
        f"email_desistido:{hashlib.sha1(email_id.encode('utf-8', 'replace')).hexdigest()[:16]}",
        f"Desisti do e-mail \"{assunto}\" depois de {MAX_TENTATIVAS} tentativas com erro. "
        f"Ele não será processado de novo: publicar à mão se for importante.",
    )


def _ciclo(args: argparse.Namespace) -> None:
    """Um ciclo completo (chamado com a trava de ciclo)."""
    # Checa se os modelos do OpenRouter ainda existem ANTES de tocar nos e-mails
    from llm_call import modelos_em_uso, modelos_indisponiveis
    faltando = modelos_indisponiveis(modelos_em_uso())
    if faltando:
        print(f"[run_releases] Modelo(s) indisponível(is) no OpenRouter: {faltando}. Ciclo encerrado.", file=sys.stderr)
        if not args.dry_run:
            for m in faltando:
                _alertar(
                    f"modelo_indisponivel:{m}",
                    f"O modelo {m} não existe mais no OpenRouter. Nenhum e-mail foi processado. "
                    f"Trocar CREATIVE_MODEL (ou OPENROUTER_MODEL/EDITORIAL_MODEL) no Coolify por um modelo válido.",
                )
        _reg(args.dry_run, "ciclo_releases", total=0, relevantes=0, descartados=0, rascunhos=0, erros=1,
             erro="modelo_indisponivel")
        print(json.dumps({"resultados": [], "resumo": {"total": 0, "erros": 1}, "erro": "modelo_indisponivel",
                          "modelos": faltando}, ensure_ascii=False, indent=2))
        sys.exit(0)

    print(f"[run_releases] Buscando até {args.max} emails não lidos...", file=sys.stderr)

    emails_result = _run_json([
        str(SCRIPT_DIR / "gmail_fetch.py"),
        "--max", str(args.max),
        "--output-dir", OUTPUT_DIR,
    ])

    if emails_result is None:
        print("[run_releases] Falha ao buscar emails. Encerrando.", file=sys.stderr)
        _reg(args.dry_run, "ciclo_releases", total=0, relevantes=0, descartados=0, rascunhos=0, erros=1,
             erro="gmail_falhou")
        if not args.dry_run:
            _alertar("gmail_falhou", "Não consegui buscar os e-mails de release. Nenhum foi processado; "
                                     "conferir o acesso IMAP e o log do container.")
        sys.exit(1)

    emails = emails_result if isinstance(emails_result, list) else []
    print(f"[run_releases] {len(emails)} email(s) encontrado(s).", file=sys.stderr)

    if not emails:
        print("[run_releases] Nenhum email novo. Encerrando.", file=sys.stderr)
        _reg(args.dry_run, "ciclo_releases", total=0, relevantes=0, descartados=0, rascunhos=0, erros=0)
        sys.exit(0)

    recentes = _buscar_recentes()   # uma vez por ciclo; cada rascunho novo é acrescentado à lista
    if recentes is None:
        # WordPress fora: não dá para criar rascunho, então não gasta IA nem conta tentativa
        if not args.dry_run:
            _reg(args.dry_run, "ciclo_releases", total=0, relevantes=0, descartados=0, rascunhos=0, erros=1,
                 erro="wordpress_fora")
            _alertar("wordpress_fora", "O WordPress não respondeu. Nenhum e-mail foi processado; "
                                       "eles serão tentados no próximo ciclo.")
            print(json.dumps({"resultados": [], "resumo": {"total": 0, "erros": 1}, "erro": "wordpress_fora"},
                             ensure_ascii=False, indent=2))
            sys.exit(1)
        recentes = []   # dry-run segue sem a triagem de assunto repetido
    import llm_call
    resultados = []
    for email in emails:
        llm_call.falha_geral = None
        try:
            resultado = processar_email(email, dry_run=args.dry_run, recentes=recentes)
        except Exception as e:  # noqa: BLE001 — um e-mail com defeito não pode travar os demais
            print(f"[run_releases] ERRO inesperado em '{email.get('subject', '')[:60]}': {e}", file=sys.stderr)
            _reg(args.dry_run, "erro_pipeline", email_id=email.get("id", "?"), etapa="excecao", erro=str(e)[:300])
            resultado = {"email_id": email.get("id", "?"), "relevante": True, "erro": "excecao", "detalhe": str(e)[:200]}
        resultados.append(resultado)
        falhou = resultado.get("erro") or resultado.get("error") or resultado.get("falha_avaliacao")
        if args.dry_run:
            continue
        if falhou and llm_call.falha_geral:  # conta/chave recusada: não é culpa do e-mail, não conta
            _alertar("llm_conta", f"O OpenRouter recusou a chamada ({llm_call.falha_geral}). "
                                  f"Conferir chave e créditos; os e-mails serão tentados de novo.")
            continue
        _contar_tentativa(email, resultado)

    # Resumo
    relevantes = [r for r in resultados if r.get("relevante")]
    descartados = [r for r in resultados if not r.get("relevante")]
    erros = [r for r in relevantes if r.get("error") or r.get("erro")]
    publicados = [r for r in relevantes if r.get("post_id")]

    print(f"\n[run_releases] === Resumo ===", file=sys.stderr)
    print(f"  Total processados: {len(resultados)}", file=sys.stderr)
    print(f"  Relevantes: {len(relevantes)}", file=sys.stderr)
    print(f"  Descartados: {len(descartados)}", file=sys.stderr)
    print(f"  Rascunhos criados: {len(publicados)}", file=sys.stderr)
    if erros:
        print(f"  Erros: {len(erros)}", file=sys.stderr)

    _reg(args.dry_run, "ciclo_releases", total=len(resultados), relevantes=len(relevantes),
         descartados=len(descartados), rascunhos=len(publicados), erros=len(erros))

    print(json.dumps({"resultados": resultados, "resumo": {
        "total": len(resultados),
        "relevantes": len(relevantes),
        "descartados": len(descartados),
        "rascunhos_criados": len(publicados),
        "erros": len(erros),
    }}, ensure_ascii=False, indent=2))


if __name__ == "__main__":
    main()
