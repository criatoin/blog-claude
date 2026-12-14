"""run_resumo_diario: texto a partir de eventos fixos, batimento e concordância da faixa verde."""
import sys
from datetime import date
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

import registro
import run_resumo_diario as rd

SEG = date(2026, 12, 14)   # segunda-feira
SAB = date(2026, 12, 12)


def ev(evento, dia="2026-12-14", hora="10:00:00", **dados):
    return {"ts": f"{dia}T{hora}-03:00", "evento": evento, **dados}


def ciclos(n, dia="2026-12-14"):
    return [ev("ciclo_releases", dia, f"{8 + i:02d}:00:05", total=1, relevantes=0, descartados=1, rascunhos=0, erros=0)
            for i in range(n)]


def test_batimento_alerta_com_poucos_ciclos():
    txt = rd.montar_texto(ciclos(5), SEG)
    assert txt.startswith("⚠️ <b>O ciclo de releases rodou só 5 vezes hoje (esperado ~10)</b>")


def test_batimento_ok_com_8_ou_mais_ciclos():
    assert "rodou só" not in rd.montar_texto(ciclos(8), SEG)
    assert "rodou só" not in rd.montar_texto(ciclos(10), SEG)


def test_ciclo_antes_das_8h_nao_conta():
    cedo = [ev("ciclo_releases", hora="07:00:00", total=0)] + ciclos(7)
    assert "rodou só 7 vezes" in rd.montar_texto(cedo, SEG)


def test_batimento_ignora_fim_de_semana_e_outros_dias():
    assert "rodou só" not in rd.montar_texto([], SAB)
    # ciclos de ontem não contam para hoje
    assert "rodou só 0 vezes" in rd.montar_texto(ciclos(10, dia="2026-12-11"), SEG)


EVENTOS = ciclos(10) + [
    # o mesmo e-mail reavaliado em vários ciclos conta uma vez
    ev("email_descartado", email_id="a", assunto="Promoção de loja", etapa="relevancia", motivo="comercial"),
    ev("email_descartado", email_id="a", assunto="Promoção de loja", etapa="relevancia", motivo="comercial"),
    ev("email_descartado", email_id="b", assunto="Show passou", etapa="evento_passado", motivo="Evento já passou"),
    ev("email_descartado", email_id="c", assunto="Parque <Ecológico> grátis", etapa="assunto_repetido",
       motivo="x", parecido_com={"id": 321, "titulo": "Parque Ecológico de Americana", "status": "draft"}),
    ev("email_descartado", email_id="d", assunto="Dup", etapa="duplicado_wp", motivo="dup"),
    ev("rascunho_criado", email_id="e", post_id=10, titulo="Jazz em Americana", prioridade="alta", faixa_verde=True),
    ev("rascunho_criado", email_id="f", post_id=11, titulo="Feira & Arte", prioridade="baixa", faixa_verde=False),
    ev("erro_pipeline", email_id="g", etapa="conteudo", erro="modelo 404 <x>"),
    ev("erro_pipeline", email_id="g", etapa="conteudo", erro="modelo 404 <x>"),
    ev("decisao_humana", acao="publish", post_id=10, user="M", revisoes=1),
    ev("decisao_humana", acao="publish", post_id=5, user="M", revisoes=4),
    ev("decisao_humana", acao="discard", post_id=11, user="M"),
    ev("decisao_humana", acao="publish_ig", post_id=10, user="M"),
]


def test_texto_do_dia():
    txt = rd.montar_texto(EVENTOS, SEG)
    assert "rodou só" not in txt
    assert "Resumo do dia — 14/12/2026" in txt
    # 7 e-mails distintos: a, b, c, d, e, f, g
    assert "E-mails analisados: <b>7</b> · rascunhos: <b>2</b> · descartados: <b>4</b> · erros: <b>1</b>" in txt
    assert "(alta 1 · média 0 · baixa 1)" in txt
    assert "• #10 Jazz em Americana [alta] 🟢" in txt and "• #11 Feira &amp; Arte [baixa]" in txt
    assert "• Não relevante: 1" in txt and "• Evento já passou: 1" in txt
    assert "• Assunto repetido: 1" in txt and "• Duplicado no WordPress: 1" in txt
    assert "“Parque &lt;Ecológico&gt; grátis” → parecido com #321 Parque Ecológico de Americana (draft)" in txt
    assert "• conteudo: modelo 404 &lt;x&gt;" in txt
    assert "Publicados: 2 (editados: 1) · descartados: 1 · aprovados p/ Instagram: 1" in txt
    assert "<x>" not in txt and "<Ecológico>" not in txt   # tudo escapado


def test_outro_dia_nao_mistura():
    txt = rd.montar_texto(EVENTOS, date(2026, 12, 13))
    assert "E-mails analisados: <b>0</b>" in txt and "Publicados: 0" in txt


def _verde(post_id, dia="2026-12-10"):
    return ev("rascunho_criado", dia, post_id=post_id, faixa_verde=True, titulo="t", email_id=str(post_id))


def test_concordancia_da_faixa_verde():
    h = [_verde(1), _verde(2), _verde(3), _verde(4), _verde(5), _verde(6),
         ev("rascunho_criado", post_id=99, faixa_verde=False, email_id="x"),          # fora da faixa: ignorado
         _verde(7, dia="2026-10-01"),                                                  # fora da janela de 30 dias
         ev("decisao_humana", acao="publish", post_id=1, revisoes=1),                  # sem edição
         ev("decisao_humana", acao="publish", post_id=2, revisoes=1),                  # sem edição
         ev("decisao_humana", acao="publish", post_id=3, revisoes=5),                  # editado
         ev("decisao_humana", acao="discard", post_id=4),                              # descartado
         ev("decisao_humana", acao="publish", post_id=5, revisoes=None),               # sem contagem
         ev("decisao_humana", acao="publish", post_id=99, revisoes=1),                 # fora da faixa: ignorado
         ev("decisao_humana", acao="publish", post_id=7, revisoes=1)]
    f = rd.estatisticas_faixa_verde(h, SEG)
    assert (f["total"], f["sem_edicao"], f["com_edicao"], f["descartados"], f["sem_aferir"], f["sem_decisao"]) == (6, 2, 1, 1, 1, 1)
    assert f["decididos"] == 4 and f["concordancia"] == 0.5
    txt = rd.montar_texto(h, SEG)
    assert "Concordância: <b>50%</b> (2/4 decididos)" in txt
    assert "sem contagem de revisões: 1" in txt


def test_ultima_decisao_vale():
    h = [_verde(1), ev("decisao_humana", acao="discard", post_id=1),
         ev("decisao_humana", acao="publish", post_id=1, revisoes=1)]
    f = rd.estatisticas_faixa_verde(h, SEG)
    assert f["sem_edicao"] == 1 and f["descartados"] == 0


def test_sem_decisoes_na_faixa_verde():
    txt = rd.montar_texto([_verde(1)], SEG)
    assert "Concordância: sem decisões ainda" in txt
    assert "≥ 30 decisões" in txt


def test_texto_cabe_no_telegram():
    muitos = [ev("email_descartado", email_id=str(i), assunto="Assunto muito repetido " * 5, etapa="assunto_repetido",
                 parecido_com={"id": i, "titulo": "T" * 100, "status": "draft"}) for i in range(80)]
    muitos += [ev("rascunho_criado", email_id=f"r{i}", post_id=i, titulo="T" * 100, prioridade="alta") for i in range(60)]
    assert len(rd.montar_texto(muitos, SEG)) <= 4000


def test_dry_run_imprime_e_nao_envia(monkeypatch, tmp_path, capsys):
    monkeypatch.setattr(registro, "ARQUIVO", tmp_path / "d.jsonl")
    registro.registrar("ciclo_releases", total=0)
    monkeypatch.setattr(rd, "enviar", lambda t: (_ for _ in ()).throw(AssertionError("não deveria enviar")))
    monkeypatch.setattr(sys, "argv", ["run_resumo_diario.py", "--dry-run", "--data", "2026-12-12"])
    rd.main()
    assert "Resumo do dia — 12/12/2026" in capsys.readouterr().out


def test_envio_usa_send_text(monkeypatch):
    chamadas = []

    class R:
        returncode = 0
        stdout = '{\n  "ok": true,\n  "message_id": 5\n}'
        stderr = ""
    monkeypatch.setattr(rd.subprocess, "run", lambda args, **k: chamadas.append(args) or R())
    assert rd.enviar("oi") is True
    assert chamadas[0][-3:] == ["send-text", "--message", "oi"]


def test_crontab_tem_o_resumo_as_18h30():
    cron = (Path(__file__).parent.parent / "crontab").read_text(encoding="utf-8")
    assert "30 18 * * 1-5 python3 /app/execution/run_resumo_diario.py >> /proc/1/fd/1 2>&1" in cron
