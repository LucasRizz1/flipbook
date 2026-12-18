#!/usr/bin/env python3
"""
converter_dheytecnica.py — converte um catálogo da DheyTécnica (PT, EN ou ES) com os
títulos, descrições e o logotipo certos, e gera o .zip para enviar no WordPress.

    python tools/converter_dheytecnica.py "Catálogo DheyTécnica - V9.pdf" pt

Sem o idioma, ele é deduzido do nome do arquivo (EN/ING → en, ES/ESP → es) ou perguntado.
Resultado:  dist/livros/<idioma>/  e  dist/catalogo-dheytecnica-<idioma>.zip
(No Windows, dá para só arrastar o PDF para "Converter catalogo.cmd".)
"""
import os
import re
import subprocess
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))

PRESETS = {
    "pt": {
        "title": "Catálogo DheyTécnica",
        "description": "Linhas completas para rendering e tratamento de água e efluentes",
    },
    "en": {
        "title": "DheyTécnica Catalog",
        "description": "Complete lines for rendering and water & effluent treatment",
    },
    "es": {
        "title": "Catálogo DheyTécnica",
        "description": "Líneas completas para rendering y tratamiento de agua y efluentes",
    },
}


def guess_lang(name):
    n = os.path.basename(name).upper()
    if re.search(r"(^|[^A-Z])(EN|ING|INGLES|INGLÊS|ENGLISH)([^A-Z]|$)", n):
        return "en"
    if re.search(r"(^|[^A-Z])(ES|ESP|ESPANHOL|ESPAÑOL|SPANISH)([^A-Z]|$)", n):
        return "es"
    if re.search(r"(^|[^A-Z])(PT|POR|PORTUGUES|PORTUGUÊS)([^A-Z]|$)", n):
        return "pt"
    return ""


def main():
    if len(sys.argv) < 2:
        sys.exit(__doc__)
    pdf = os.path.abspath(sys.argv[1])
    if not os.path.isfile(pdf):
        sys.exit(f"Arquivo não encontrado: {pdf}")
    lang = (sys.argv[2] if len(sys.argv) > 2 else guess_lang(pdf)).lower()
    while lang not in PRESETS:
        lang = input("Idioma do catálogo (pt, en ou es): ").strip().lower()
    p = PRESETS[lang]
    out = os.path.join(ROOT, "dist", "livros", lang)
    dest_zip = os.path.join(ROOT, "dist", f"catalogo-dheytecnica-{lang}.zip")
    print(f"Convertendo ({lang}): {pdf}", flush=True)
    cmd = [
        sys.executable,
        os.path.join(ROOT, "tools", "pdf2book.py"),
        pdf,
        "--out", out,
        "--lang", lang,
        "--title", p["title"],
        "--description", p["description"],
        "--brand", "DheyTécnica",
        "--logo", os.path.join(ROOT, "assets", "logo-dheytecnica.svg"),
        "--zip", dest_zip,
    ]
    code = subprocess.call(cmd)
    if code == 0:
        print()
        print("Pronto. Envie este arquivo no WordPress (menu Catálogo Digital > Enviar catálogo),")
        print(f"com o identificador \"{lang}\":")
        print(f"  {dest_zip}")
    sys.exit(code)


if __name__ == "__main__":
    main()
