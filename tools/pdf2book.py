#!/usr/bin/env python3
"""
pdf2book.py — transforma um PDF no conteúdo do flipbook.

    python tools/pdf2book.py catalogo.pdf --title "Meu Catálogo"

Gera, dentro de book/:
    book.json                    manifesto lido pelo flipbook
    pages/<largura>/<n>.webp     cada página em 3 tamanhos (miniatura, tela, zoom)
    pages/bg/<largura>/<n>.webp  a página sem o texto  ┐ usados juntos com o livro parado:
    pages/text/<n>.svg           só o texto, vetorial  ┘ o texto fica nítido em qualquer ampliação
    search.json                  as palavras de cada página e onde estão (busca com destaque)
    cover.jpg                    cartão com a capa para a prévia de compartilhamento
    <arquivo>.pdf                cópia do PDF para o botão "Baixar" (use --no-pdf para não copiar)

Links do PDF (sites, e-mails, links internos) viram áreas clicáveis; endereços de site e
e-mails escritos no texto também são detectados e ficam clicáveis.

Ao reconverter, o que já estava configurado no book.json é mantido (título, idioma, marca,
logo, limite de zoom) — só muda o que for passado na linha de comando.

Com --zip, o resultado também sai num .zip pronto para enviar pelo plugin do WordPress
(menu "Catálogo Digital" → "Enviar catálogo").

Requisitos (uma vez só):
    python -m pip install pymupdf pillow
"""
import argparse
import html as html_lib
import json
import os
import re
import shutil
import sys
import time
import unicodedata
import zipfile
from collections import Counter

TLDS = "com|net|org|gov|edu|ind|io|co|br|info|biz|app|dev|me|tv|us|uk|pt|es|ar|mx|cl|de|fr|it"
DOMAIN_RE = re.compile(rf"^(?:https?://)?(?:[a-z0-9-]+\.)+(?:{TLDS})(?:\.[a-z]{{2}})?(?:[/?#]\S*)?$", re.I)
EMAIL_RE = re.compile(r"^[\w.+-]+@(?:[\w-]+\.)+[a-z]{2,}$", re.I)
CHECK = 900  # largura (px) das renderizações usadas nas conferências


def ascii_name(name, fallback):
    """Nome simples para usar em URL: sem acentos, espaços ou símbolos."""
    s = unicodedata.normalize("NFKD", name).encode("ascii", "ignore").decode("ascii")
    s = re.sub(r"-{2,}", "-", re.sub(r"[^A-Za-z0-9._-]+", "-", s)).strip("-.")
    return s or fallback


def looks_generated(pages_dir):
    """A pasta pages/ só tem o que este projeto gera? (tamanhos, bg, text ou páginas .svg da demo)"""
    return all(e.isdigit() or e in ("bg", "text") or re.fullmatch(r"\d+\.svg", e) for e in os.listdir(pages_dir))


def slim_svg(svg):
    """Enxuga o SVG do texto sem mudar o desenho (uns 30% menor)."""
    svg = re.sub(r' data-text="[^"]*"', "", svg)
    # camadas do Illustrator/InDesign viram atributos inkscape:* — o navegador não usa
    svg = re.sub(r' inkscape:[\w-]+="[^"]*"', "", svg)
    svg = svg.replace(' xmlns:inkscape="http://www.inkscape.org/namespaces/inkscape"', "")
    # 4 casas decimais sobram: os glifos são medidos em "em" e as posições em pontos
    svg = re.sub(r"(\d*\.\d{4})\d+", r"\1", svg)
    # href simples (SVG 2) em vez de xlink:href — todos os navegadores atuais aceitam
    svg = svg.replace("xlink:href=", "href=")
    if "xlink:" not in svg:
        svg = svg.replace(' xmlns:xlink="http://www.w3.org/1999/xlink"', "")
    return svg


def logo_to_svg(fitz, path):
    """Logo em PDF (como sai do Illustrator/InDesign) → SVG recortado no desenho."""
    d = fitz.open(path)
    try:
        p = d[0]
        box = fitz.Rect()
        for dr in p.get_drawings():
            box |= dr["rect"]
        for b in p.get_text("blocks"):
            box |= fitz.Rect(b[:4])
        for info in p.get_image_info():
            box |= fitz.Rect(info["bbox"])
        if box.is_empty:
            box = p.rect
        m = max(box.width, box.height) * 0.02
        p.set_cropbox((box + (-m, -m, m, m)) & p.rect)
        return slim_svg(p.get_svg_image(matrix=fitz.Identity, text_as_path=True))
    finally:
        d.close()


def make_zip(folder, dest):
    """Compacta a pasta do livro (com book.json na raiz do .zip) para enviar ao WordPress."""
    tmp = dest + ".tmp"
    with zipfile.ZipFile(tmp, "w") as z:
        for base, dirs, files in os.walk(folder):
            dirs.sort()
            for name in sorted(files):
                full = os.path.join(base, name)
                rel = os.path.relpath(full, folder).replace(os.sep, "/")
                # imagens e PDF já são comprimidos: guardar direto é mais rápido e não aumenta o .zip
                packed = name.lower().endswith((".json", ".svg", ".txt", ".html"))
                z.write(full, rel, compress_type=zipfile.ZIP_DEFLATED if packed else zipfile.ZIP_STORED)
    os.replace(tmp, dest)
    return os.path.getsize(dest)


def main():
    ap = argparse.ArgumentParser(description="Converte um PDF para o formato do flipbook.")
    ap.add_argument("pdf", help="caminho do arquivo PDF")
    ap.add_argument("--title", help="título mostrado no flipbook (padrão: o anterior, ou o nome do arquivo)")
    ap.add_argument("--out", default=None, help="pasta de saída (padrão: book/ ao lado deste script)")
    ap.add_argument("--sizes", default="400,1200,2400", help="larguras em pixels, da menor para a maior")
    ap.add_argument("--quality", type=int, default=82, help="qualidade das imagens (1-100)")
    ap.add_argument("--format", choices=["webp", "jpg"], default="webp", help="formato das imagens")
    ap.add_argument("--lang", choices=["pt", "en", "es"], default=None, help="idioma da interface (padrão: o anterior, ou o do navegador)")
    ap.add_argument("--brand", default=None, help="texto pequeno no canto superior direito")
    ap.add_argument("--no-pdf", action="store_true", help="não copiar o PDF (esconde o botão Baixar)")
    ap.add_argument("--no-vector-text", action="store_true", help="não gerar a camada de texto vetorial do zoom")
    ap.add_argument("--no-auto-links", action="store_true", help="não transformar sites e e-mails do texto em links")
    ap.add_argument(
        "--site-url",
        default=None,
        help="endereço público do site (ex.: https://usuario.github.io/flipbook/): grava no index.html "
        "a prévia com título e capa que aparece ao compartilhar o link (WhatsApp, redes sociais). "
        "Depois da primeira vez não precisa repetir: o endereço já gravado é reaproveitado",
    )
    ap.add_argument("--description", default=None, help="frase curta para a prévia de compartilhamento")
    ap.add_argument("--logo", default=None, help="logotipo mostrado no canto superior (arquivo .svg, .png, .jpg ou .pdf)")
    ap.add_argument("--no-search", action="store_true", help="não gerar o índice da busca (search.json)")
    ap.add_argument(
        "--zip",
        nargs="?",
        const="",
        default=None,
        metavar="ARQUIVO.zip",
        help="também gera um .zip do livro, pronto para enviar pelo plugin do WordPress "
        "(sem nome: <pasta de saída>.zip, ao lado da pasta)",
    )
    args = ap.parse_args()

    try:
        import pymupdf as fitz  # PyMuPDF (nome novo do módulo)
    except ImportError:
        try:
            import fitz  # versões antigas do PyMuPDF
        except ImportError:
            sys.exit("Falta o PyMuPDF. Instale com:  python -m pip install pymupdf pillow")
    try:
        from PIL import Image, ImageChops, ImageFilter
    except ImportError:
        sys.exit("Falta o Pillow. Instale com:  python -m pip install pymupdf pillow")

    src = os.path.abspath(args.pdf)
    if not os.path.isfile(src):
        sys.exit(f"Arquivo não encontrado: {args.pdf}")

    root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    out = os.path.abspath(args.out or os.path.join(root, "book"))
    is_main_book = os.path.normcase(out) == os.path.normcase(os.path.join(root, "book"))
    try:
        sizes = sorted({int(s) for s in args.sizes.split(",") if s.strip()})
    except ValueError:
        sys.exit("--sizes deve ser uma lista de números, ex.: 400,1200,2400")
    if not sizes or sizes[0] < 50 or sizes[-1] > 6000:
        sys.exit("--sizes: use larguras entre 50 e 6000 pixels")
    if not 1 <= args.quality <= 100:
        sys.exit("--quality deve ficar entre 1 e 100")
    if args.site_url and not re.match(r"^https?://", args.site_url.strip(), re.I):
        sys.exit("--site-url deve começar com http:// ou https://")

    try:
        doc = fitz.open(src)
    except Exception as e:  # arquivo corrompido ou que não é PDF
        sys.exit(f"Não foi possível abrir o PDF: {e}")
    if doc.needs_pass:
        sys.exit("O PDF está protegido por senha.")
    if not doc.is_pdf:
        sys.exit("O arquivo não é um PDF.")
    n_pages = doc.page_count
    if n_pages == 0:
        sys.exit("O PDF não tem páginas.")

    fmt = args.format
    ext = "webp" if fmt == "webp" else "jpg"

    # formato de referência: o da maioria das páginas (a capa pode ser diferente do miolo)
    ratios = [round(p.rect.height / p.rect.width, 2) for p in doc]
    common = Counter(ratios).most_common(1)[0][0]
    ref_rect = doc[ratios.index(common)].rect
    pw, ph = ref_rect.width, ref_rect.height
    aspect = ph / pw

    # manifesto anterior (se houver): guarda o que o usuário configurou
    os.makedirs(out, exist_ok=True)
    old = {}
    try:
        with open(os.path.join(out, "book.json"), encoding="utf-8") as f:
            data = json.load(f)
        if isinstance(data, dict):
            old = data
    except (OSError, ValueError):
        pass
    title = args.title or old.get("title") or os.path.splitext(os.path.basename(src))[0]
    if not args.title and old.get("title"):
        print(f'Título mantido do book.json anterior: "{title}" (use --title para mudar)')

    def save(img, path):
        if fmt == "webp":
            img.save(path, "WEBP", quality=args.quality, method=5)
        else:
            img.save(path, "JPEG", quality=args.quality, optimize=True, progressive=True)

    def render(page, width, alpha=False):
        """Renderiza a página na largura pedida; devolve uma imagem PIL."""
        r = page.rect
        zoom = min(width / r.width, (width * aspect) / r.height)
        pix = page.get_pixmap(matrix=fitz.Matrix(zoom, zoom), alpha=alpha, colorspace=fitz.csRGB)
        if alpha:
            # o MuPDF entrega as cores já multiplicadas pela transparência ("RGBa")
            return Image.frombytes("RGBa", (pix.width, pix.height), pix.samples).convert("RGBA")
        return Image.frombytes("RGB", (pix.width, pix.height), pix.samples)

    def fit(img, width):
        """Garante o mesmo formato em todas as páginas (centraliza em branco as diferentes)."""
        box = (width, round(width * aspect))
        if abs(img.width - box[0]) <= 1 and abs(img.height - box[1]) <= 1:
            return img
        canvas = Image.new("RGB", box, "white")
        canvas.paste(img, ((box[0] - img.width) // 2, (box[1] - img.height) // 2))
        return canvas

    def split_copy(i, images, graphics, text):
        """Cópia da página i com parte do conteúdo removida (texto, ou imagens e desenhos)."""
        d = fitz.open()
        d.insert_pdf(doc, from_page=i, to_page=i)
        p = d[0]
        # a área da anotação é dada no espaço da página SEM rotação
        p.add_redact_annot(p.rect * p.derotation_matrix, fill=False)
        p.apply_redactions(images=images, graphics=graphics, text=text)
        return d, p

    # prepara a saída: apaga só o que este script (ou a demo) gerou antes
    pages_dir = os.path.join(out, "pages")
    if os.path.isdir(pages_dir):
        known = "sizes" in old and "pages" in old
        if not (known or looks_generated(pages_dir)):
            sys.exit(
                f"A pasta {out} já tem uma pasta pages/ que não parece ter sido criada por este script.\n"
                "Escolha outra pasta em --out ou apague-a manualmente."
            )
        shutil.rmtree(pages_dir)
    for s in sizes:
        os.makedirs(os.path.join(pages_dir, str(s)))
    use_vector = not args.no_vector_text
    # fundos sem texto: o da tela (para o livro parado, sem zoom) e o maior (para o zoom)
    bg_sizes = [s for s in sizes if s >= 1000] or [sizes[-1]]
    if use_vector:
        for s in bg_sizes:
            os.makedirs(os.path.join(pages_dir, "bg", str(s)))
        os.makedirs(os.path.join(pages_dir, "text"))

    links = {}
    words_by_page = {}
    vector_pages = []
    odd_pages = []
    total_bytes = 0
    t_start = time.time()
    for i in range(n_pages):
        page = doc[i]
        r = page.rect
        n = i + 1
        same_shape = abs(r.height / r.width - aspect) < 0.01
        if not same_shape:
            odd_pages.append(n)

        for s in sizes:
            path = os.path.join(pages_dir, str(s), f"{n}.{ext}")
            save(fit(render(page, s), s), path)
            total_bytes += os.path.getsize(path)

        # página sem o texto: serve à camada vetorial e a saber se um texto está mesmo visível
        has_text = bool(page.get_text("text").strip())
        ref = bg_small = no_text = pb = None
        if has_text and (use_vector or not args.no_auto_links):
            try:
                no_text, pb = split_copy(i, images=0, graphics=0, text=0)  # tira só o texto
                ref = render(page, CHECK)
                bg_small = render(pb, CHECK)
            except Exception as e:
                print(f"  aviso: página {n}: não foi possível separar o texto ({e})")
                no_text = pb = ref = bg_small = None

        # ---- camada de texto vetorial (para zoom fundo) ----
        if use_vector and same_shape and pb is not None:
            only_text = None
            try:
                only_text, pt = split_copy(i, images=1, graphics=2, text=1)  # fica só o texto
                # confere: fundo + texto tem de reproduzir a página original
                comp = bg_small.convert("RGBA")
                layer = render(pt, CHECK, alpha=True)
                why = "tamanhos diferentes"
                ok = False
                if layer.size == comp.size == ref.size:
                    comp.alpha_composite(layer)
                    hist = ImageChops.difference(ref, comp.convert("RGB")).convert("L").histogram()
                    bad_px = sum(hist[40:])
                    leftover = bool(pb.get_text("text").strip())
                    # tolerância mínima: texto escondido sob uma imagem reapareceria por cima dela
                    ok = bad_px <= 50 and not leftover
                    why = "sobrou texto no fundo" if leftover else f"{bad_px} pixels diferentes do original"
                if ok:
                    svg = slim_svg(pt.get_svg_image(matrix=fitz.Identity, text_as_path=True))
                    for s in bg_sizes:
                        bg_path = os.path.join(pages_dir, "bg", str(s), f"{n}.{ext}")
                        save(fit(render(pb, s), s), bg_path)
                        total_bytes += os.path.getsize(bg_path)
                    svg_path = os.path.join(pages_dir, "text", f"{n}.svg")
                    with open(svg_path, "w", encoding="utf-8") as f:
                        f.write(svg)
                    total_bytes += os.path.getsize(svg_path)
                    vector_pages.append(n)
                else:
                    print(f"  aviso: página {n} sem texto vetorial ({why}); fica com a imagem normal")
            except Exception as e:  # qualquer problema: a página fica só com a imagem normal
                print(f"  aviso: página {n} sem texto vetorial ({e})")
            finally:
                if only_text is not None:
                    only_text.close()

        # ---- links ----
        page_links = []
        # a página é encaixada (e centralizada, se tiver outro formato) numa caixa 1 x aspect
        k = min(1 / r.width, aspect / r.height)
        off_x = (1 - r.width * k) / 2
        off_y = (aspect - r.height * k) / 2

        def add_link(rect, **target):
            rect = rect & r  # só a parte dentro da página
            if rect.is_empty or rect.width < 1 or rect.height < 1:
                return
            page_links.append(
                {
                    "x": round(100 * (off_x + (rect.x0 - r.x0) * k), 3),
                    "y": round(100 * (off_y + (rect.y0 - r.y0) * k) / aspect, 3),
                    "w": round(100 * rect.width * k, 3),
                    "h": round(100 * rect.height * k / aspect, 3),
                    **target,
                }
            )

        def visible(rect):
            """O texto dessa área aparece de fato? (pode estar escondido sob uma imagem)"""
            if ref is None or bg_small is None or ref.size != bg_small.size:
                return True  # sem como conferir: assume que sim
            sx = ref.width / r.width
            box = (
                max(0, int((rect.x0 - r.x0) * sx)),
                max(0, int((rect.y0 - r.y0) * sx)),
                min(ref.width, int((rect.x1 - r.x0) * sx) + 1),
                min(ref.height, int((rect.y1 - r.y0) * sx) + 1),
            )
            if box[2] <= box[0] or box[3] <= box[1]:
                return False
            hist = ImageChops.difference(ref.crop(box), bg_small.crop(box)).convert("L").histogram()
            return sum(hist[30:]) >= 4

        annot_rects = []
        for lk in page.get_links():
            rect = lk.get("from")
            if rect is None:
                continue
            uri = lk.get("uri")
            if uri and re.match(r"^(https?:|mailto:|tel:)", uri, re.I):
                add_link(rect, url=uri)
                annot_rects.append(rect)
            elif lk.get("kind") in (fitz.LINK_GOTO, fitz.LINK_NAMED) and isinstance(lk.get("page"), int) and 0 <= lk["page"] < n_pages:
                add_link(rect, page=lk["page"] + 1)
                annot_rects.append(rect)

        if has_text and not args.no_auto_links:
            for x0, y0, x1, y1, word, *_ in page.get_text("words"):
                w = word.strip("()[]<>{}\"'“”‘’").rstrip(".,;:!?")
                if not w or len(w) < 5:
                    continue
                if EMAIL_RE.match(w):
                    url = "mailto:" + w.lower()
                elif DOMAIN_RE.match(w):
                    explicit = re.match(r"^(https?://|www\.)", w, re.I)
                    # "fim.It começa" (frase sem espaço) não é site: sem www/http, exige tudo
                    # minúsculo ou tudo maiúsculo
                    if not explicit and not (w.islower() or w.isupper()):
                        continue
                    m = re.match(r"^(https?://)?([^/?#]+)(.*)$", w, re.I)
                    url = (m.group(1) or "https://").lower() + m.group(2).lower() + m.group(3)
                else:
                    continue
                # as palavras vêm no espaço sem rotação; os links, no espaço da página como é vista
                rect = fitz.Rect(x0, y0, x1, y1) * page.rotation_matrix
                if not visible(rect):
                    continue
                rect = rect + (-1.5, -1.5, 1.5, 1.5)
                if any(rect.intersects(a) for a in annot_rects):
                    continue
                add_link(rect, url=url)
        if page_links:
            links[str(n)] = page_links

        # ---- busca: cada palavra visível e onde ela está (em % da página) ----
        if has_text and not args.no_search:
            found = []
            for x0, y0, x1, y1, word, block, *_ in page.get_text("words"):
                word = word.strip()
                if not word:
                    continue
                rect = (fitz.Rect(x0, y0, x1, y1) * page.rotation_matrix) & r
                if rect.is_empty or not visible(rect):
                    continue  # texto escondido sob uma imagem não deve aparecer na busca
                found.append(
                    [
                        word,
                        round(100 * (off_x + (rect.x0 - r.x0) * k), 2),
                        round(100 * (off_y + (rect.y0 - r.y0) * k) / aspect, 2),
                        round(100 * rect.width * k, 2),
                        round(100 * rect.height * k / aspect, 2),
                        block,
                    ]
                )
            if found:
                words_by_page[str(n)] = found
        if no_text is not None:
            no_text.close()

        if sys.stdout.isatty():
            print(f"  página {n}/{n_pages}", end="\r", flush=True)
        elif n % 5 == 0 or n == n_pages:
            print(f"  página {n}/{n_pages}", flush=True)

    if odd_pages:
        lista = ", ".join(map(str, odd_pages[:12])) + ("…" if len(odd_pages) > 12 else "")
        print(f"Aviso: páginas com formato diferente das demais ({lista}) foram centralizadas em branco, sem texto vetorial.")

    manifest = {
        "title": title,
        "version": time.strftime("%Y%m%d%H%M%S"),
        "pages": n_pages,
        "pageWidth": round(pw, 2),
        "pageHeight": round(ph, 2),
        "sizes": [{"width": s, "path": f"pages/{s}/{{n}}.{ext}"} for s in sizes],
        "links": links,
    }
    if vector_pages:
        manifest["vector"] = {
            "bg": [{"width": s, "path": f"pages/bg/{s}/{{n}}.{ext}"} for s in bg_sizes],
            "text": "pages/text/{n}.svg",
            "pages": vector_pages,
        }
    search_path = os.path.join(out, "search.json")
    if words_by_page:
        with open(search_path, "w", encoding="utf-8") as f:
            json.dump({"version": 1, "pages": words_by_page}, f, ensure_ascii=False, separators=(",", ":"))
        manifest["search"] = "search.json"
    elif os.path.isfile(search_path):
        os.remove(search_path)
    lang = args.lang or old.get("lang")
    if lang in ("pt", "en", "es"):
        manifest["lang"] = lang
    brand = args.brand or old.get("brand")
    if brand:
        manifest["brand"] = brand
    description = args.description if args.description is not None else old.get("description")
    if description:
        manifest["description"] = description
    for key in ("logo", "maxZoom"):  # ajustes feitos à mão no book.json sobrevivem
        if key in old:
            manifest[key] = old[key]

    # logotipo do canto superior
    if args.logo:
        src_logo = os.path.abspath(args.logo)
        if not os.path.isfile(src_logo):
            sys.exit(f"Logo não encontrado: {args.logo}")
        lext = os.path.splitext(src_logo)[1].lower()
        if lext not in (".svg", ".png", ".jpg", ".jpeg", ".webp", ".pdf"):
            sys.exit("--logo: use um arquivo .svg, .png, .jpg, .webp ou .pdf")
        for e in ("svg", "png", "jpg", "jpeg", "webp"):
            stale = os.path.join(out, "logo." + e)
            if os.path.isfile(stale) and not os.path.samefile(stale, src_logo):
                os.remove(stale)
        if lext == ".pdf":
            logo_name = "logo.svg"
            with open(os.path.join(out, logo_name), "w", encoding="utf-8") as f:
                f.write(logo_to_svg(fitz, src_logo))
        else:
            logo_name = "logo" + lext
            dest_logo = os.path.join(out, logo_name)
            if not (os.path.exists(dest_logo) and os.path.samefile(dest_logo, src_logo)):
                shutil.copyfile(src_logo, dest_logo)
        manifest["logo"] = logo_name

    # PDF para o botão "Baixar"
    old_pdf = old.get("pdf")
    if isinstance(old_pdf, str) and re.fullmatch(r"[A-Za-z0-9._-]+\.pdf", old_pdf, re.I):
        old_path = os.path.join(out, old_pdf)
        if os.path.isfile(old_path) and not os.path.samefile(old_path, src):
            os.remove(old_path)
    if not args.no_pdf:
        pdf_name = ascii_name(os.path.basename(src), "catalogo.pdf")
        if not pdf_name.lower().endswith(".pdf"):
            pdf_name += ".pdf"
        dest = os.path.join(out, pdf_name)
        if not (os.path.exists(dest) and os.path.samefile(dest, src)):
            shutil.copyfile(src, dest)
        manifest["pdf"] = pdf_name

    with open(os.path.join(out, "book.json"), "w", encoding="utf-8") as f:
        json.dump(manifest, f, ensure_ascii=False, indent=2)

    # ---- prévia de compartilhamento: cartão 1200x630 com a capa ----
    first = doc[0].rect
    card = Image.new("RGB", (1200, 630), (233, 233, 233))
    scale = min(566 / first.height, 1100 / first.width)
    cover = render(doc[0], max(50, round(first.width * scale)))
    cx, cy = (1200 - cover.width) // 2, (630 - cover.height) // 2
    shadow = Image.new("L", card.size, 0)
    shadow.paste(120, (cx - 2, cy + 6, cx + cover.width + 2, cy + cover.height + 10))
    card.paste((120, 120, 120), mask=shadow.filter(ImageFilter.GaussianBlur(12)))
    card.paste(cover, (cx, cy))
    card.save(os.path.join(out, "cover.jpg"), "JPEG", quality=86, optimize=True, progressive=True)

    # título, descrição e capa gravados no index.html (é o que WhatsApp e redes sociais leem)
    index_path = os.path.join(root, "index.html")
    start, end = "<!-- social:start -->", "<!-- social:end -->"
    if not is_main_book:
        if args.site_url:
            print("Aviso: --site-url só vale para o livro principal (pasta book/); index.html não foi alterado.")
    elif not os.path.isfile(index_path):
        if args.site_url:
            print("Aviso: index.html não encontrado; a prévia de compartilhamento não foi gravada.")
    else:
        with open(index_path, encoding="utf-8") as f:
            page_html = f.read()
        if start in page_html and end in page_html:
            block_old = page_html[page_html.index(start) : page_html.index(end)]
            m_url = re.search(r'<meta property="og:url" content="([^"]*)"', block_old)
            m_desc = re.search(r'<meta name="description" content="([^"]*)"', block_old)
            # sem --site-url / --description, reaproveita o que já estava gravado
            base = (args.site_url or (html_lib.unescape(m_url.group(1)) if m_url else "")).strip()
            desc = args.description if args.description is not None else (html_lib.unescape(m_desc.group(1)) if m_desc else "")
            if base:
                esc = lambda s: html_lib.escape(s, quote=True)
                base = base.rstrip("/") + "/"
                tags = []
                if desc:
                    tags.append(f'<meta name="description" content="{esc(desc)}">')
                tags += ['<meta property="og:type" content="website">', f'<meta property="og:title" content="{esc(title)}">']
                if desc:
                    tags.append(f'<meta property="og:description" content="{esc(desc)}">')
                tags += [
                    f'<meta property="og:url" content="{esc(base)}">',
                    f'<meta property="og:image" content="{esc(base)}book/cover.jpg?v={manifest["version"]}">',
                    '<meta property="og:image:width" content="1200">',
                    '<meta property="og:image:height" content="630">',
                    '<meta name="twitter:card" content="summary_large_image">',
                ]
                block = start + "\n  " + "\n  ".join(tags) + "\n  " + end
                page_html = page_html[: page_html.index(start)] + block + page_html[page_html.index(end) + len(end) :]
                page_html = re.sub(r"<title>.*?</title>", lambda m: f"<title>{esc(title)}</title>", page_html, count=1, flags=re.S)
                with open(index_path, "w", encoding="utf-8", newline="\n") as f:
                    f.write(page_html)
                print("Prévia de compartilhamento atualizada no index.html.")
        elif args.site_url:
            print("Aviso: marcadores social:start/social:end não encontrados no index.html.")

    n_links = sum(len(v) for v in links.values())
    n_words = sum(len(v) for v in words_by_page.values())
    print(
        f"Pronto em {time.time() - t_start:.0f}s: {n_pages} páginas, {total_bytes / 1e6:.1f} MB de imagens, "
        f"{len(vector_pages)} páginas com texto vetorial, {n_links} links, {n_words} palavras na busca."
    )
    print(f"Saída: {out}")
    if args.zip is not None:
        dest_zip = os.path.abspath(args.zip) if args.zip else out.rstrip("\\/") + ".zip"
        if os.path.normcase(os.path.dirname(dest_zip) + os.sep).startswith(os.path.normcase(out.rstrip("\\/") + os.sep)):
            sys.exit("--zip: grave o .zip fora da pasta do livro")
        size = make_zip(out, dest_zip)
        print(f"Zip para o WordPress: {dest_zip} ({size / 1e6:.1f} MB)")
    elif is_main_book:
        print('Para publicar:  git add -A && git commit -m "Atualiza o catálogo" && git push')


if __name__ == "__main__":
    main()
