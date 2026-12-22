"""Rodada 2, grupo B: janela de 96 h, fila de e-mails, limite de tentativas. IMAP falso, sem rede."""
import json
import re
import sys
from datetime import datetime, timedelta, timezone
from email import message_from_bytes
from email.message import EmailMessage
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).resolve().parent.parent / "execution"))

import gmail_fetch
import llm_call
import registro


def _cru(cabecalho_id: str | None, assunto="Show", extra=b"") -> bytes:
    linhas = [b"From: a@b.gov.br", b"Subject: " + assunto.encode(), b"Date: Fri, 18 Dec 2026 20:00:00 -0300"]
    if cabecalho_id is not None:
        linhas.append(cabecalho_id.encode("utf-8"))
    return b"\r\n".join(linhas) + b"\r\nContent-Type: text/plain\r\n\r\ncorpo\r\n" + extra


def _campo_id(raw: bytes) -> bytes:
    """O que o servidor devolve em HEADER.FIELDS (MESSAGE-ID): as linhas originais + linha em branco."""
    cabecalho = raw.split(b"\r\n\r\n")[0]
    m = re.search(rb"(?im)^message-id:[^\r\n]*(\r\n[ \t][^\r\n]*)*\r\n", cabecalho + b"\r\n")
    return (m.group(0) if m else b"") + b"\r\n"


class Caixa:
    def __init__(self, mensagens):  # [(data_interna, raw)], na ordem de chegada
        self.mensagens = mensagens
        self.pedidos = []
        self.quebradas = set()

    def login(self, *a):
        pass

    def select(self, *a):
        pass

    def logout(self):
        pass

    def search(self, _, criterio):
        self.criterio = criterio
        desde = datetime.strptime(criterio.split('"')[1], "%d-%b-%Y").date()
        return "OK", [b" ".join(str(i).encode() for i, (d, _) in enumerate(self.mensagens, 1) if d.date() >= desde)]

    def fetch(self, numero, item):
        self.pedidos.append(item)
        n = int(numero)
        if n in self.quebradas:
            raise ValueError("mensagem estragada")
        raw = self.mensagens[n - 1][1]
        dados = _campo_id(raw) if "HEADER" in item else raw
        return "OK", [(b"x", dados), b")"]


@pytest.fixture
def buscar(monkeypatch, tmp_path):
    monkeypatch.setenv("IMAP_USER", "u")
    monkeypatch.setenv("IMAP_PASSWORD", "p")
    processados = tmp_path / "processed_emails.json"
    monkeypatch.setattr(gmail_fetch, "PROCESSADOS_FILE", processados)
    processados.write_text("[]", encoding="utf-8")   # instalação já em uso: janela cheia

    def _buscar(caixa, maximo=10, agora=None):
        monkeypatch.setattr(gmail_fetch.imaplib, "IMAP4_SSL", lambda *a, **k: caixa)
        if agora:
            class Relogio(datetime):
                @classmethod
                def now(cls, tz=None):
                    return agora
            monkeypatch.setattr(gmail_fetch, "datetime", Relogio)
        return gmail_fetch.fetch_emails(maximo, tmp_path / "anexos")
    _buscar.processados = processados
    return _buscar


def _marcar(arquivo: Path, ids):
    antigos = json.loads(arquivo.read_text(encoding="utf-8")) if arquivo.exists() else []
    arquivo.write_text(json.dumps(antigos + ids, ensure_ascii=False), encoding="utf-8")


AGORA = datetime.now(timezone.utc)

CABECALHOS = {
    "simples": "Message-ID: <abc@x.com>",
    "dobrado_apos_o_nome": "Message-ID:\r\n <CAF-muito-longo@mail.gmail.com>",
    "dobrado_no_meio": "Message-ID: <parte-um\r\n parte-dois@x.com>",
    "tres_linhas_com_tab": "Message-Id:\r\n\t<um\r\n\tdois\r\n\ttres@x>",
    "espacos_nas_pontas": "message-id:   <esp@x>   ",
    "sem_message_id": None,
}


def _identificador_antigo(raw: bytes, numero: str) -> str:
    """Exatamente o que o código em produção grava hoje."""
    return message_from_bytes(raw).get("Message-ID", numero).strip()


@pytest.mark.parametrize("cabecalho", list(CABECALHOS.values()), ids=list(CABECALHOS))
def test_identificador_identico_ao_de_producao(buscar, cabecalho):
    raw = _cru(cabecalho)
    antigo = _identificador_antigo(raw, "1")
    caixa = Caixa([(AGORA, raw)])
    assert [e["id"] for e in buscar(caixa)] == [antigo]
    _marcar(buscar.processados, [antigo])
    caixa.pedidos.clear()
    assert buscar(caixa) == []
    assert not any(p == "(BODY.PEEK[])" for p in caixa.pedidos), "não deveria baixar o já processado"


def test_so_usa_peek(buscar):
    caixa = Caixa([(AGORA, _cru("Message-ID: <a@x>"))])
    buscar(caixa)
    assert caixa.pedidos == ["(BODY.PEEK[HEADER.FIELDS (MESSAGE-ID)])", "(BODY.PEEK[])"]


def test_sexta_20h_aparece_na_segunda_8h(buscar):
    sp = timezone(timedelta(hours=-3))
    sexta = datetime(2026, 12, 18, 20, 0, tzinfo=sp)
    segunda = datetime(2026, 12, 21, 8, 0, tzinfo=sp).astimezone(timezone.utc)
    caixa = Caixa([(sexta, _cru("Message-ID: <sexta@x>"))])
    assert [e["id"] for e in buscar(caixa, agora=segunda)] == ["<sexta@x>"]
    assert gmail_fetch.JANELA_HORAS == 96


def test_mais_de_10_saem_em_ciclos_do_mais_antigo_ao_mais_novo(buscar):
    caixa = Caixa([(AGORA, _cru(f"Message-ID: <{i:02}@x>")) for i in range(25)])
    lotes = []
    for _ in range(4):
        ids = [e["id"] for e in buscar(caixa)]
        lotes.append(ids)
        _marcar(buscar.processados, ids)
    esperado = [f"<{i:02}@x>" for i in range(25)]
    assert lotes == [esperado[:10], esperado[10:20], esperado[20:], []]


def test_caixa_vazia_e_mensagem_estragada(buscar):
    assert buscar(Caixa([])) == []
    caixa = Caixa([(AGORA, _cru(f"Message-ID: <{i}@x>")) for i in range(3)])
    caixa.quebradas = {2}
    assert [e["id"] for e in buscar(caixa)] == ["<0@x>", "<2@x>"]


def test_queda_de_conexao_sem_nada_lido_e_falha(buscar):
    caixa = Caixa([(AGORA, _cru("Message-ID: <a@x>"))])

    def cai(*a):
        raise gmail_fetch.imaplib.IMAP4.abort("caiu")
    caixa.fetch = cai
    with pytest.raises(SystemExit) as e:
        buscar(caixa)
    assert e.value.code == 1


@pytest.mark.parametrize("nome, esperado", [
    ("../../etc/foto.jpg", "foto.jpg"),
    ("..\\..\\foto.jpg", "foto.jpg"),
    ("fo\x00to\r\n..final.jpg", "foto.final.jpg"),
    ("a" * 300 + ".jpg", "a" * 116 + ".jpg"),
])
def test_nome_de_anexo(nome, esperado):
    assert gmail_fetch._nome_seguro(nome) == esperado


def test_anexo_com_caminho_fica_dentro_da_pasta(buscar, tmp_path):
    msg = EmailMessage()
    msg["Message-ID"], msg["Subject"] = "<an@x>", "x"
    msg.set_content("corpo")
    msg.add_attachment(b"x" * 10, maintype="image", subtype="jpeg", filename="../../fora.jpg")
    emails = buscar(Caixa([(AGORA, msg.as_bytes())]))
    assert [Path(p) for p in emails[0]["attachments"]] == [tmp_path / "anexos" / "1_fora.jpg"]


def test_charset_desconhecido_cai_para_utf8(buscar):
    raw = (b"Message-ID: <c@x>\r\nSubject: =?x-inexistente?Q?Show_na_pra=C3=A7a?=\r\n"
           b"Content-Type: text/plain; charset=nao-existe\r\n\r\n" + "programa\u00e7\u00e3o\r\n".encode())
    e = buscar(Caixa([(AGORA, raw)]))[0]
    assert e["subject"] == "Show na pra\u00e7a" and e["body_text"].strip() == "programação"


# ─── Limite de tentativas ────────────────────────────────────────────────────

def _ciclo(monkeypatch, tmp_path, fila, processar, argv=()):
    """run_releases.main() com uma fila que respeita os processados, como o gmail_fetch."""
    import run_releases as rr
    alertas = []
    monkeypatch.setattr(rr, "PROCESSED_FILE", tmp_path / "processed_emails.json")
    monkeypatch.setattr(rr, "TRAVA_CICLO", tmp_path / "ciclo")
    monkeypatch.setattr(rr, "_guard_horario", lambda: None)
    monkeypatch.setattr(rr, "_alertar", lambda chave, msg: alertas.append((chave, msg)))
    monkeypatch.setattr(rr, "processar_email", processar)
    monkeypatch.setattr(llm_call, "modelos_indisponiveis", lambda m: [])

    def run_json(args):
        if args[0].endswith("gmail_fetch.py"):
            if fila is None:
                return None
            vistos = rr._load_processed()
            return [e for e in fila if e["id"] not in vistos][:int(args[args.index("--max") + 1])]
        return []
    monkeypatch.setattr(rr, "_run_json", run_json)
    monkeypatch.setattr(sys, "argv", ["run_releases.py", *argv])
    try:
        rr.main()
    except SystemExit:
        pass
    return rr, alertas


def _tentativas(tmp_path):
    arq = tmp_path / "releases_tentativas.json"
    return json.loads(arq.read_text(encoding="utf-8")) if arq.exists() else {}


ERROS = [{"relevante": True, "erro": "conteudo_falhou"}, {"relevante": True, "error": "wp_publish falhou"},
         {"relevante": False, "falha_avaliacao": True}, "excecao"]


@pytest.mark.parametrize("erro", ERROS, ids=["conteudo", "wordpress", "avaliacao", "excecao"])
def test_quinto_erro_libera_a_fila(monkeypatch, tmp_path, erro):
    fila = [{"id": f"<ruim{i}>", "subject": f"Assunto ruim {i}"} for i in range(10)]
    fila.append({"id": "<bom>", "subject": "Bom"})
    vistos = []

    def processar(email, dry_run=False, recentes=None):
        vistos.append(email["id"])
        if email["id"] == "<bom>":
            return {"relevante": True, "post_id": 1}
        if erro == "excecao":
            raise RuntimeError("quebrou")
        return dict(erro)

    for _ in range(4):
        rr, alertas = _ciclo(monkeypatch, tmp_path, fila, processar)
        assert alertas == [] and rr._load_processed() == set()
    assert "<bom>" not in vistos and _tentativas(tmp_path)["<ruim0>"] == 4
    rr, alertas = _ciclo(monkeypatch, tmp_path, fila, processar)
    assert len(alertas) == 10 and len({c for c, _ in alertas}) == 10
    assert "Assunto ruim 3" in alertas[3][1]
    assert rr._load_processed() == {e["id"] for e in fila[:10]} and _tentativas(tmp_path) == {}
    _ciclo(monkeypatch, tmp_path, fila, processar)
    assert vistos[-1] == "<bom>"


@pytest.mark.parametrize("ok", [{"relevante": True, "post_id": 3}, {"relevante": False, "motivo": "x"}])
def test_sucesso_ou_descarte_limpa_o_contador(monkeypatch, tmp_path, ok):
    fila = [{"id": "<a>", "subject": "s"}]
    _ciclo(monkeypatch, tmp_path, fila, lambda e, **k: {"relevante": True, "erro": "x"})
    assert _tentativas(tmp_path) == {"<a>": 1}
    _ciclo(monkeypatch, tmp_path, fila, lambda e, **k: dict(ok))
    assert _tentativas(tmp_path) == {}


def test_dry_run_nao_conta(monkeypatch, tmp_path):
    _ciclo(monkeypatch, tmp_path, [{"id": "<a>"}], lambda e, **k: {"erro": "x"}, argv=["--dry-run"])
    assert _tentativas(tmp_path) == {}


def test_conta_recusada_no_llm_nao_conta(monkeypatch, tmp_path):
    def processar(email, **k):
        llm_call.falha_geral = "HTTP 402"
        return {"relevante": False, "falha_avaliacao": True}
    for _ in range(6):
        rr, alertas = _ciclo(monkeypatch, tmp_path, [{"id": "<a>"}], processar)
    assert _tentativas(tmp_path) == {} and rr._load_processed() == set()
    assert alertas[0][0] == "llm_conta" and "HTTP 402" in alertas[0][1]


def test_llm_marca_falha_geral(monkeypatch):
    import requests
    r = requests.Response()
    r.status_code, r._content, r.url = 402, b"{}", "https://x"
    monkeypatch.setenv("OPENROUTER_API_KEY", "k")
    monkeypatch.setattr(llm_call.requests, "post", lambda *a, **k: r)
    monkeypatch.setattr(llm_call, "falha_geral", None)
    with pytest.raises(RuntimeError):
        llm_call.llm_call("s", "u")
    assert llm_call.falha_geral == "HTTP 402"


@pytest.mark.parametrize("argv, esperado", [((), ["gmail_falhou"]), (("--dry-run",), [])])
def test_falha_na_busca_alerta_e_nao_conta(monkeypatch, tmp_path, argv, esperado):
    _, alertas = _ciclo(monkeypatch, tmp_path, None, lambda *a, **k: {}, argv=argv)
    assert [c for c, _ in alertas] == esperado and _tentativas(tmp_path) == {}


def test_avaliacao_com_erro_e_sinalizada(monkeypatch, tmp_path):
    import types
    import run_releases as rr
    ed = types.ModuleType("editorial")
    ed.extrair_fatos = lambda t: {}
    ed.avaliar_relevancia = lambda t, f: {"relevante": False, "_erro": True}
    ed.extract_editorial_hierarchy = None
    monkeypatch.setitem(sys.modules, "editorial", ed)
    monkeypatch.setattr(rr, "PROCESSED_FILE", tmp_path / "p.json")
    monkeypatch.setattr(rr, "_agenda_da_comunidade", lambda *a: None)
    monkeypatch.setattr(rr, "_triagem_barata", lambda *a: None)
    r = rr.processar_email({"id": "<a>", "subject": "s", "body_text": "t"})
    assert r["falha_avaliacao"] is True and rr._load_processed() == set()
