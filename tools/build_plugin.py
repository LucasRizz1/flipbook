#!/usr/bin/env python3
"""
build_plugin.py — monta o plugin do WordPress: dist/catalogo-digital-<versão>.zip

    python tools/build_plugin.py

Junta wordpress/catalogo-digital/ com o visualizador da raiz do projeto:
    css/flipbook.css, js/*.js       → viewer/css, viewer/js
    index.html (entre <!-- app:start --> e <!-- app:end -->) → viewer/app.html

Os imports entre os módulos ganham ?v=<versão>-<hash do conteúdo>: qualquer mudança no
visualizador troca os endereços, e o navegador nunca mistura arquivo novo com antigo.
Não precisa de nada além do Python.
"""
import hashlib
import os
import re
import shutil
import sys
import zipfile

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SRC = os.path.join(ROOT, "wordpress", "catalogo-digital")
DIST = os.path.join(ROOT, "dist")


def read(path):
    with open(path, encoding="utf-8") as f:
        return f.read()


def write(path, text):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, "w", encoding="utf-8", newline="\n") as f:
        f.write(text)


def main():
    main_php = read(os.path.join(SRC, "catalogo-digital.php"))
    m = re.search(r"^\s*\*\s*Version:\s*([\w.-]+)", main_php, re.M)
    d = re.search(r"define\(\s*'CDIG_VERSION',\s*'([\w.-]+)'\s*\)", main_php)
    if not m or not d:
        sys.exit("Versão não encontrada em catalogo-digital.php")
    version = m.group(1)
    if d.group(1) != version:
        sys.exit(f"Versões diferentes no cabeçalho ({version}) e em CDIG_VERSION ({d.group(1)})")

    # trecho de HTML do visualizador
    index = read(os.path.join(ROOT, "index.html"))
    a = re.search(r"<!-- app:start[^>]*-->\n", index)
    b = index.find("<!-- app:end -->")
    if not a or b < 0:
        sys.exit("Marcadores <!-- app:start --> / <!-- app:end --> não encontrados no index.html")
    app_html = index[a.end() : b].rstrip() + "\n"

    css = read(os.path.join(ROOT, "css", "flipbook.css"))
    js_dir = os.path.join(ROOT, "js")
    js = {n: read(os.path.join(js_dir, n)) for n in sorted(os.listdir(js_dir)) if n.endswith(".js")}

    h = hashlib.sha256()
    for part in [app_html, css, *[js[n] for n in js]]:
        h.update(part.encode("utf-8"))
    asset_ver = f"{version}-{h.hexdigest()[:8]}"

    build = os.path.join(DIST, "build", "catalogo-digital")
    if os.path.isdir(build):
        shutil.rmtree(build)
    shutil.copytree(SRC, build, ignore=shutil.ignore_patterns(".DS_Store", "Thumbs.db", "*.bak"))
    viewer = os.path.join(build, "viewer")
    write(os.path.join(viewer, "app.html"), app_html)
    write(os.path.join(viewer, "css", "flipbook.css"), css)
    for name, text in js.items():
        text = re.sub(r"""(\bfrom\s+['"]\./[\w-]+\.js)(['"])""", rf"\1?v={asset_ver}\2", text)
        write(os.path.join(viewer, "js", name), text)
    write(os.path.join(viewer, "version.txt"), asset_ver + "\n")

    os.makedirs(DIST, exist_ok=True)
    out = os.path.join(DIST, f"catalogo-digital-{version}.zip")
    tmp = out + ".tmp"
    with zipfile.ZipFile(tmp, "w", zipfile.ZIP_DEFLATED) as z:
        for base, dirs, files in os.walk(build):
            dirs.sort()
            for name in sorted(files):
                full = os.path.join(base, name)
                rel = os.path.relpath(full, os.path.dirname(build)).replace(os.sep, "/")
                z.write(full, rel)
    os.replace(tmp, out)
    print(f"Plugin {version} (visualizador {asset_ver}): {out} ({os.path.getsize(out) / 1024:.0f} KB)")


if __name__ == "__main__":
    main()
