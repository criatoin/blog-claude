"""Vocabulário fechado de tags (2026-12-14)."""
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))

import tags_controladas as tc


def test_lista_permitida_tem_cidades_e_temas():
    assert tc.TAGS_PERMITIDAS[:4] == ["Americana", "Santa Bárbara d'Oeste", "Nova Odessa", "Sumaré"]
    assert len(tc.TAGS_PERMITIDAS) == len(set(tc.TAGS_PERMITIDAS)) == 34
    assert "música" in tc.TAGS_PERMITIDAS and "musica" not in tc.TAGS_PERMITIDAS


def test_mapeia_sem_acento_e_descarta_o_resto():
    r = tc.filtrar_tags(["Musica", "SHOW", "banda do bairro", "americana", "praça comendador müller", "Teatro"],
                        "Americana", {})
    assert r == ["Americana", "música", "show", "teatro"]


def test_cidade_primeiro_e_apelidos_de_sbo():
    assert tc.filtrar_tags(["teatro"], "SBO", {})[0] == "Santa Bárbara d'Oeste"
    assert tc.filtrar_tags([], "Santa Barbara d'Oeste", {}) == ["Santa Bárbara d'Oeste"]
    assert tc.filtrar_tags([], "", {"cidade": "Nova Odessa"}) == ["Nova Odessa"]
    assert tc.filtrar_tags([], "Campinas", {}) == []


def test_maximo_5_sem_repeticao():
    tags = ["música", "musica", "show", "teatro", "cinema", "dança", "circo", "feira"]
    r = tc.filtrar_tags(tags, "Sumaré", {})
    assert len(r) == 5 and len(set(r)) == 5 and r[0] == "Sumaré"


def test_gratuito_pelos_fatos():
    assert tc.filtrar_tags(["show"], "Americana", {"gratuito": True}) == ["Americana", "show", "gratuito"]
    assert "gratuito" not in tc.filtrar_tags(["show"], "Americana", {"gratuito": False})
    assert tc.filtrar_tags(["evento gratuito"], "Americana", {}) == ["Americana", "gratuito"]


def test_entradas_invalidas():
    assert tc.filtrar_tags(None, "Americana", None) == ["Americana"]
    assert tc.filtrar_tags([None, 3, ""], "", {}) == []
