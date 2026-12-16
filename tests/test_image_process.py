"""Capa 1920x1080: cover para ~16:9, contain com fundo desfocado nas demais (sem cortar)."""
import sys
from pathlib import Path

from PIL import Image

sys.path.insert(0, str(Path(__file__).parent.parent / "execution"))
from image_process import process_image  # noqa: E402


def _img(tmp_path, w, h, exif_orientation=None):
    p = tmp_path / f"i_{w}x{h}.jpg"
    im = Image.new("RGB", (w, h), (10, 120, 200))
    if exif_orientation:
        e = Image.Exif()
        e[0x0112] = exif_orientation
        im.save(p, exif=e)
    else:
        im.save(p)
    return str(p)


def test_16x9_usa_cover(tmp_path):
    r = process_image(_img(tmp_path, 1600, 900), "a", str(tmp_path))
    assert r["mode"] == "cover" and (r["width"], r["height"]) == (1920, 1080)


def test_retrato_quadrada_e_panoramica_usam_contain(tmp_path):
    for w, h in [(1200, 1600), (1500, 1500), (3000, 1000)]:
        assert process_image(_img(tmp_path, w, h), f"s{w}", str(tmp_path))["mode"] == "contain"


def test_exif_rotacionado_conta_como_retrato(tmp_path):
    # 1600x1200 com orientação 6 vira 1200x1600 (retrato)
    r = process_image(_img(tmp_path, 1600, 1200, 6), "e", str(tmp_path))
    assert r["mode"] == "contain"
    assert Image.open(r["path"]).size == (1920, 1080)
