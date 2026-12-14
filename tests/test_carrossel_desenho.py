"""Testes do desenho Pillow do carrossel semanal (sem rede: downloader falso)."""
import json
from pathlib import Path

from PIL import Image

from execution.carrossel_agenda import Item, desenhar, medir_item, organizar

FIXTURE = Path(__file__).parent / "fixtures" / "semana_2026-12-17.json"


def _car():
    return organizar(json.loads(FIXTURE.read_text(encoding="utf-8")))


def _falso(url):
    return Image.new("RGB", (1600, 900), (30, 120, 200))


def test_gera_um_arquivo_por_slide(tmp_path):
    c = _car()
    arquivos = desenhar(c, tmp_path, baixar=_falso)
    assert len(arquivos) == len(c.slides) == 4
    for i, p in enumerate(arquivos, 1):
        assert p.name == f"{i:02d}.jpg"
        im = Image.open(p)
        assert im.size == (1080, 1350) and im.mode == "RGB"
        assert p.stat().st_size <= 1_048_576


def test_foto_inacessivel_usa_placeholder(tmp_path):
    arquivos = desenhar(_car(), tmp_path, baixar=lambda u: None)
    assert len(arquivos) == 4


def test_titulo_longo_cabe_na_caixa():
    item = Item(1, "Festival " + "de música e cultura popular " * 6, "20h", "Americana",
                "Teatro Municipal", True, "GRÁTIS", "", False)
    assert len(item.titulo) >= 160
    altura = medir_item(item, 936)
    # 3 itens + cabeçalho de bloco (~160) dentro de 1350 menos margens
    assert 3 * altura + 160 <= 1170


def test_png_transparente(tmp_path):
    transp = lambda u: Image.new("RGBA", (800, 600), (255, 0, 0, 0))
    assert len(desenhar(_car(), tmp_path, baixar=transp)) == 4
