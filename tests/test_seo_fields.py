"""Meta description montada dos fatos (2026-12-14): caso real do post 6650."""
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

import seo_fields as sf

FATOS_6650 = {
    "projeto": "Show solidário", "cidade": "Americana", "data": "11 de dezembro", "horario": "20h",
    "local": "Praça Comendador Müller", "valor": "doação de produtos de limpeza", "gratuito": None,
}
POST = {"titulo_site": "Show solidário na Praça Comendador Müller", "html": "<p>" + "Abertura genérica. " * 10 + "</p>"}


def test_descricao_por_fatos_caso_real_6650():
    seo = sf.montar_seo(POST, FATOS_6650, cidade="Americana")
    assert seo["description"] == ("Show solidário em Americana: 11 de dezembro, 20h, Praça Comendador Müller. "
                                  "Doação de produtos de limpeza.")
    assert len(seo["description"]) <= sf.LIMITE_DESCRICAO
    assert seo["excerpt"] == seo["description"]


def test_gratis_e_valor_com_numero():
    f = {**FATOS_6650, "gratuito": True, "valor": ""}
    assert sf.montar_seo(POST, f)["description"].endswith("Praça Comendador Müller. Grátis.")
    f = {**FATOS_6650, "valor": "R$ 20"}
    assert sf.montar_seo(POST, f)["description"].endswith("Valor: R$ 20.")


def test_so_campos_preenchidos():
    f = {"cidade": "Sumaré", "data": "12 de dezembro", "local": "", "horario": "", "valor": "", "gratuito": None}
    assert sf.montar_seo({"titulo_site": "Feira de artesanato", "html": ""}, f)["description"] == \
        "Feira de artesanato em Sumaré: 12 de dezembro."
    f = {"cidade": "Sumaré", "local": "Teatro Municipal"}
    assert sf.montar_seo({"titulo_site": "Peça infantil", "html": ""}, f)["description"] == \
        "Peça infantil em Sumaré: Teatro Municipal."


def test_sem_data_e_sem_local_mantem_comportamento_antigo():
    f = {"cidade": "Americana", "data": "", "local": "", "gratuito": True}
    post = {"titulo_site": "T", "html": "<p>Primeira frase da matéria com bastante texto para fechar o mínimo "
                                       "de caracteres da descrição. Segunda frase curta.</p>"}
    assert sf.montar_seo(post, f)["description"] == sf.descricao_da_materia(post["html"])
    assert sf.montar_seo(post, {})["description"] == sf.descricao_da_materia(post["html"])


def test_limite_155_sem_cortar_palavra_e_sem_perder_o_essencial():
    f = {**FATOS_6650, "projeto": "Festival Regional de Música Popular e Cultura Afro-Brasileira de Americana",
         "local": "Parque Ecológico Prefeito Hélio Bernardi Marques", "valor": "doação de 1kg de alimento não perecível"}
    d = sf.montar_seo(POST, f)["description"]
    assert len(d) <= sf.LIMITE_DESCRICAO
    assert "11 de dezembro" in d
    f2 = {**f, "projeto": "Festival " + "muito longo " * 20}
    d2 = sf.montar_seo(POST, f2)["description"]
    assert len(d2) <= sf.LIMITE_DESCRICAO and d2.endswith("…") and not d2[:-1].endswith(" ")


def test_agenda_nao_muda():
    post = {"titulo_site": "Agenda", "html": "", "_agenda_integra": True, "tags": ["dezembro"]}
    d = sf.montar_seo(post, FATOS_6650, "Americana")["description"]
    assert d.startswith("Veja a agenda cultural de dezembro em Americana")
