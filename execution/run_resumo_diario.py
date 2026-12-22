"""
run_resumo_diario.py — Resumo diário do pipeline de releases + batimento (cron seg-sex 18h30).

Lê .tmp/decisoes.jsonl (registro.py) e manda UMA mensagem no Telegram (telegram_notify send-text, HTML):
  - batimento: dia útil com menos de 8 ciclos desde as 8h → aviso no topo;
  - e-mails analisados, rascunhos criados (prioridade), descartados por motivo, erros;
  - decisões humanas do dia (publicados/descartados/editados);
  - faixa verde nos últimos 30 dias: concordância = publicados sem edição ÷ (faixa verde decididos).
    É o critério para ligar a autopublicação (ver directives/release-to-post.md).

Uso:
    python execution/run_resumo_diario.py [--dry-run] [--data YYYY-MM-DD]
"""

import argparse
import html
import subprocess
import sys
from datetime import date, datetime, timedelta
from pathlib import Path

SCRIPT_DIR = Path(__file__).resolve().parent
PROJECT_DIR = SCRIPT_DIR.parent
sys.path.insert(0, str(SCRIPT_DIR))

import registro  # noqa: E402

MIN_CICLOS = 8          # ciclos esperados desde as 8h (cron roda 8h..17h = 10)
CICLOS_ESPERADOS = 10
LIMITE_TELEGRAM = 3900  # a API aceita 4096; folga para o cabeçalho
JANELA_FAIXA_DIAS = 30

_ROTULOS_ETAPA = (
    ("relevancia", "Não relevante"),
    ("evento_passado", "Evento já passou"),
    ("assunto_repetido", "Assunto repetido"),
    ("duplicado_wp", "Duplicado no WordPress"),
)
_PRIORIDADE_ROTULO = {"alta": "alta", "media": "média", "baixa": "baixa"}


def _e(valor) -> str:
    return html.escape(str(valor if valor is not None else ""))


def _data_do_evento(ev: dict) -> date | None:
    try:
        return datetime.fromisoformat(ev["ts"]).astimezone(registro.FUSO).date()
    except (KeyError, ValueError, TypeError):
        return None


def _hora_do_evento(ev: dict) -> int | None:
    try:
        return datetime.fromisoformat(ev["ts"]).astimezone(registro.FUSO).hour
    except (KeyError, ValueError, TypeError):
        return None


def eventos_do_dia(eventos: list[dict], dia: date) -> list[dict]:
    return [e for e in eventos if _data_do_evento(e) == dia]


def contar_ciclos(eventos_dia: list[dict]) -> int:
    """Ciclos de releases registrados desde as 8h."""
    return sum(1 for e in eventos_dia if e.get("evento") == "ciclo_releases" and (_hora_do_evento(e) or 0) >= 8)


def estatisticas_faixa_verde(historico: list[dict], dia: date, janela_dias: int = JANELA_FAIXA_DIAS) -> dict:
    """
    Dos rascunhos da faixa verde dos últimos `janela_dias` dias (até `dia`): quantos o humano publicou sem
    edição / publicou editando / descartou / ainda não decidiu. concordancia = sem_edicao ÷ decididos
    (decididos = sem_edicao + com_edicao + descartados; publicações sem contagem de revisões ficam de fora).
    """
    inicio = dia - timedelta(days=janela_dias - 1)
    verdes = {}
    for ev in historico:
        if ev.get("evento") == "rascunho_criado" and ev.get("faixa_verde") and ev.get("post_id") is not None:
            d = _data_do_evento(ev)
            if d and inicio <= d <= dia:
                verdes[str(ev["post_id"])] = ev
    ultima = {}   # post_id -> última decisão publish/discard
    for ev in historico:
        if ev.get("evento") == "decisao_humana" and ev.get("acao") in ("publish", "discard"):
            ultima[str(ev.get("post_id"))] = ev

    r = {"total": len(verdes), "sem_edicao": 0, "com_edicao": 0, "sem_aferir": 0, "descartados": 0, "sem_decisao": 0}
    for pid in verdes:
        dec = ultima.get(pid)
        if not dec:
            r["sem_decisao"] += 1
        elif dec["acao"] == "discard":
            r["descartados"] += 1
        elif dec.get("revisoes") is None:
            r["sem_aferir"] += 1
        elif dec["revisoes"] > 1:
            r["com_edicao"] += 1
        else:
            r["sem_edicao"] += 1
    decididos = r["sem_edicao"] + r["com_edicao"] + r["descartados"]
    r["decididos"] = decididos
    r["concordancia"] = (r["sem_edicao"] / decididos) if decididos else None
    return r


def montar_texto(historico: list[dict], dia: date) -> str:
    """Texto do resumo (HTML do Telegram, tudo escapado). `historico` = todos os eventos do registro."""
    eventos = eventos_do_dia(historico, dia)
    linhas: list[str] = []

    # Batimento: só em dia útil
    if dia.weekday() < 5:
        n = contar_ciclos(eventos)
        if n < MIN_CICLOS:
            linhas.append(f"⚠️ <b>O ciclo de releases rodou só {n} vezes hoje (esperado ~{CICLOS_ESPERADOS})</b>")
            linhas.append("")

    linhas.append(f"📋 <b>Resumo do dia — {dia.strftime('%d/%m/%Y')}</b>")

    # E-mails: distintos por id (o Gmail devolve os mesmos e-mails em vários ciclos)
    rascunhos = {}
    for e in eventos:
        if e.get("evento") == "rascunho_criado":
            rascunhos[str(e.get("post_id"))] = e
    descartes: dict[str, dict[str, dict]] = {k: {} for k, _ in _ROTULOS_ETAPA}
    for e in eventos:
        if e.get("evento") == "email_descartado":
            descartes.setdefault(e.get("etapa", "?"), {})[str(e.get("email_id"))] = e
    erros = {(str(e.get("email_id")), e.get("etapa")): e for e in eventos if e.get("evento") == "erro_pipeline"}

    ids = {str(e.get("email_id")) for e in rascunhos.values()}
    for d in descartes.values():
        ids |= set(d)
    ids |= {k[0] for k in erros}
    n_desc = sum(len(d) for d in descartes.values())
    linhas.append("")
    linhas.append(f"📧 E-mails analisados: <b>{len(ids)}</b> · rascunhos: <b>{len(rascunhos)}</b> · "
                  f"descartados: <b>{n_desc}</b> · erros: <b>{len(erros)}</b>")

    if rascunhos:
        por_prio = {"alta": 0, "media": 0, "baixa": 0}
        for e in rascunhos.values():
            por_prio[e.get("prioridade") if e.get("prioridade") in por_prio else "baixa"] += 1
        linhas.append("")
        linhas.append(f"📝 <b>Rascunhos criados</b> (alta {por_prio['alta']} · média {por_prio['media']} · baixa {por_prio['baixa']})")
        ordem = {"alta": 0, "media": 1, "baixa": 2}
        for e in sorted(rascunhos.values(), key=lambda x: ordem.get(x.get("prioridade"), 3))[:15]:
            verde = " 🟢" if e.get("faixa_verde") else ""
            prio = _PRIORIDADE_ROTULO.get(e.get("prioridade"), "?")
            linhas.append(f"• #{_e(e.get('post_id'))} {_e(str(e.get('titulo', ''))[:70])} [{_e(prio)}]{verde}")

    if n_desc:
        linhas.append("")
        linhas.append("🗂 <b>Descartados</b>")
        for chave, rotulo in _ROTULOS_ETAPA:
            grupo = descartes.get(chave) or {}
            if not grupo:
                continue
            linhas.append(f"• {rotulo}: {len(grupo)}")
            if chave == "assunto_repetido":
                for e in list(grupo.values())[:10]:
                    p = e.get("parecido_com") or {}
                    linhas.append(f"   – “{_e(str(e.get('assunto', ''))[:60])}” → parecido com "
                                  f"#{_e(p.get('id'))} {_e(str(p.get('titulo', ''))[:60])} ({_e(p.get('status'))})")
                if len(grupo) > 10:
                    linhas.append(f"   – … e mais {len(grupo) - 10}")
        linhas.append("<i>Se algum “assunto repetido” era atualização de verdade, crie o post à mão.</i>")

    if erros:
        linhas.append("")
        linhas.append("❌ <b>Erros</b>")
        for (_, etapa), e in list(erros.items())[:8]:
            linhas.append(f"• {_e(etapa)}: {_e(str(e.get('erro', ''))[:120])}")

    # Decisões humanas do dia
    decisoes = [e for e in eventos if e.get("evento") == "decisao_humana"]
    pub = [e for e in decisoes if e.get("acao") == "publish"]
    editados = sum(1 for e in pub if (e.get("revisoes") or 0) > 1)
    descart = sum(1 for e in decisoes if e.get("acao") == "discard")
    ig = sum(1 for e in decisoes if e.get("acao") == "publish_ig")
    linhas.append("")
    linhas.append("👤 <b>Decisões de hoje</b>")
    linhas.append(f"• Publicados: {len(pub)} (editados: {editados}) · descartados: {descart} · aprovados p/ Instagram: {ig}")

    # Faixa verde (30 dias)
    f = estatisticas_faixa_verde(historico, dia)
    linhas.append("")
    linhas.append(f"🟢 <b>Faixa verde — últimos {JANELA_FAIXA_DIAS} dias</b> (modo sombra)")
    linhas.append(f"• “Eu publicaria”: {f['total']} · publicou sem edição: {f['sem_edicao']} · "
                  f"publicou editando: {f['com_edicao']} · descartou: {f['descartados']} · sem decisão: {f['sem_decisao']}"
                  + (f" · sem contagem de revisões: {f['sem_aferir']}" if f["sem_aferir"] else ""))
    if f["concordancia"] is None:
        linhas.append("• Concordância: sem decisões ainda")
    else:
        linhas.append(f"• Concordância: <b>{f['concordancia'] * 100:.0f}%</b> ({f['sem_edicao']}/{f['decididos']} decididos)")
    linhas.append("<i>Critério sugerido para autopublicar: ≥ 30 decisões na faixa verde e concordância ≥ 90%.</i>")

    texto = "\n".join(linhas)
    if len(texto) > LIMITE_TELEGRAM:
        texto = texto[:LIMITE_TELEGRAM].rsplit("\n", 1)[0] + "\n<i>… (resumo cortado)</i>"
    return texto


def enviar(texto: str) -> bool:
    """Envia pelo canal já existente (telegram_notify send-text)."""
    try:
        r = subprocess.run(
            [sys.executable, str(SCRIPT_DIR / "telegram_notify.py"), "send-text", "--message", texto],
            capture_output=True, text=True, encoding="utf-8", errors="replace", cwd=str(PROJECT_DIR), timeout=600,
        )
    except subprocess.TimeoutExpired:
        print("[resumo_diario] Falha ao enviar: tempo limite de 600s estourado.", file=sys.stderr)
        return False
    if r.returncode != 0:
        print(f"[resumo_diario] Falha ao enviar: {r.stderr[:300]}", file=sys.stderr)
        return False
    return '"ok": true' in r.stdout.lower()


def main() -> None:
    parser = argparse.ArgumentParser(description="Resumo diário do pipeline de releases")
    parser.add_argument("--dry-run", action="store_true", help="Imprime em vez de enviar")
    parser.add_argument("--data", help="Dia a resumir (YYYY-MM-DD); padrão: hoje (Brasília)")
    args = parser.parse_args()

    dia = date.fromisoformat(args.data) if args.data else datetime.now(registro.FUSO).date()
    texto = montar_texto(registro.ler(), dia)

    if args.dry_run:
        sys.stdout.buffer.write((texto + "\n").encode("utf-8"))
        return
    ok = enviar(texto)
    print(f"[resumo_diario] {'Enviado' if ok else 'NÃO enviado'} ({dia.isoformat()}).", file=sys.stderr)
    if not ok:
        sys.exit(1)


if __name__ == "__main__":
    main()
