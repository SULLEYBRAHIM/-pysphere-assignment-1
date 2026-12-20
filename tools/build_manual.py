"""Build the user manual as a PDF ebook and an EPUB from docs/manual/manual.md.

    python tools/build_manual.py

Writes docs/manual/AgriSoil_User_Manual.pdf and .epub. The Markdown subset it
understands: front matter, # chapter, ## section, ### subsection, paragraphs,
- bullets, 1. numbered lists, | tables |, ![caption](image), ``` code ```,
and > **Tip:** / > **Note:** callouts. Inline: **bold** and `code`.
"""

from __future__ import annotations

import html
import re
import sys
import uuid
import zipfile
from dataclasses import dataclass, field
from datetime import datetime, timezone
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT))

from fpdf import FPDF  # noqa: E402
from PIL import Image  # noqa: E402

from agri.report import DARK, GREEN, GREY, LIGHT, LINE, clean  # noqa: E402

MANUAL_DIR = ROOT / "docs" / "manual"
SOURCE = MANUAL_DIR / "manual.md"
PDF_OUT = MANUAL_DIR / "AgriSoil_User_Manual.pdf"
EPUB_OUT = MANUAL_DIR / "AgriSoil_User_Manual.epub"


# ------------------------------------------------------------------ parsing
@dataclass
class Block:
    kind: str                     # h1 h2 h3 p ul ol table img code note
    text: str = ""
    items: list = field(default_factory=list)
    extra: str = ""               # img path / note kind


def parse(md: str) -> tuple[dict, list[Block]]:
    meta: dict = {}
    lines = md.splitlines()
    i = 0
    if lines and lines[0].strip() == "---":
        i = 1
        while lines[i].strip() != "---":
            k, _, v = lines[i].partition(":")
            meta[k.strip()] = v.strip()
            i += 1
        i += 1

    blocks: list[Block] = []
    para: list[str] = []

    def flush():
        if para:
            blocks.append(Block("p", " ".join(s.strip() for s in para)))
            para.clear()

    while i < len(lines):
        line = lines[i]
        s = line.strip()
        if not s:
            flush()
            i += 1
            continue
        if s.startswith("```"):
            flush()
            code = []
            i += 1
            while not lines[i].strip().startswith("```"):
                code.append(lines[i])
                i += 1
            blocks.append(Block("code", "\n".join(code)))
            i += 1
            continue
        m = re.match(r"^(#{1,3})\s+(.*)", s)
        if m:
            flush()
            blocks.append(Block(f"h{len(m.group(1))}", m.group(2)))
            i += 1
            continue
        m = re.match(r"^!\[(.*?)\]\((.*?)\)$", s)
        if m:
            flush()
            blocks.append(Block("img", m.group(1), extra=m.group(2)))
            i += 1
            continue
        if s.startswith(">"):
            flush()
            text = []
            while i < len(lines) and lines[i].strip().startswith(">"):
                text.append(lines[i].strip()[1:].strip())
                i += 1
            t = " ".join(text)
            m = re.match(r"^\*\*(\w+):\*\*\s*(.*)", t)
            kind, body = (m.group(1), m.group(2)) if m else ("Note", t)
            blocks.append(Block("note", body, extra=kind))
            continue
        if s.startswith("|"):
            flush()
            rows = []
            while i < len(lines) and lines[i].strip().startswith("|"):
                cells = [c.strip() for c in lines[i].strip().strip("|").split("|")]
                if not all(re.fullmatch(r":?-{2,}:?", c) for c in cells):
                    rows.append(cells)
                i += 1
            blocks.append(Block("table", items=rows))
            continue
        if re.match(r"^- ", s):
            flush()
            items = []
            while i < len(lines) and re.match(r"^\s*- ", lines[i]):
                items.append(re.sub(r"^\s*- ", "", lines[i]).strip())
                i += 1
                while i < len(lines) and lines[i].startswith("  ") and lines[i].strip() and not re.match(r"^\s*- ", lines[i]):
                    items[-1] += " " + lines[i].strip()
                    i += 1
            blocks.append(Block("ul", items=items))
            continue
        if re.match(r"^\d+\. ", s):
            flush()
            items = []
            while i < len(lines) and (re.match(r"^\d+\. ", lines[i].strip()) or
                                      (lines[i].startswith("   ") and lines[i].strip())):
                ls = lines[i].strip()
                if re.match(r"^\d+\. ", ls):
                    items.append([re.sub(r"^\d+\. ", "", ls), []])
                elif ls.startswith("- "):
                    items[-1][1].append(ls[2:])
                else:
                    items[-1][0] += " " + ls
                i += 1
            blocks.append(Block("ol", items=items))
            continue
        para.append(s)
        i += 1
    flush()
    return meta, blocks


def chapters(blocks: list[Block]) -> list[tuple[str, list[Block]]]:
    out: list[tuple[str, list[Block]]] = []
    for b in blocks:
        if b.kind == "h1":
            out.append((b.text, []))
        elif out:
            out[-1][1].append(b)
    return out


INLINE = re.compile(r"(\*\*.+?\*\*|`.+?`)")


def segments(text: str) -> list[tuple[str, str]]:
    """Split inline markup into (style, text): style '', 'B' or 'code'."""
    out = []
    for part in INLINE.split(text):
        if not part:
            continue
        if part.startswith("**") and part.endswith("**"):
            out.append(("B", part[2:-2]))
        elif part.startswith("`") and part.endswith("`"):
            out.append(("code", part[1:-1]))
        else:
            out.append(("", part))
    return out


def plain(text: str) -> str:
    return "".join(t for _, t in segments(text))


# ------------------------------------------------------------------ images
def prepared_image(rel: str) -> Path:
    """JPEG copy of an image (smaller files); keeps PNG sources untouched."""
    src = MANUAL_DIR / rel
    if src.suffix.lower() in (".jpg", ".jpeg"):
        return src
    out = src.with_suffix(".jpg")
    if not out.exists() or out.stat().st_mtime < src.stat().st_mtime:
        Image.open(src).convert("RGB").save(out, quality=82, optimize=True)
    return out


# ------------------------------------------------------------------ PDF
class ManualPDF(FPDF):
    def __init__(self, meta: dict):
        super().__init__(format="A4")
        self.meta = meta
        self.chapter = ""
        self.chapter_no = 0
        self.section_no = 0
        self.cover = True
        self.opening = False
        self.set_margins(20, 20, 20)
        self.set_auto_page_break(True, margin=20)
        self.set_title(clean(meta.get("title", "Manual")))
        self.set_author("AgriSoil")
        self.set_creator("tools/build_manual.py")

    @property
    def body_w(self):
        return self.w - self.l_margin - self.r_margin

    def header(self):
        # No running header on the cover, contents or a chapter's first page.
        if self.cover or not self.chapter or self.opening:
            return
        self.set_font("Helvetica", "", 8)
        self.set_text_color(*GREY)
        self.set_y(9)
        self.cell(0, 5, clean(self.meta.get("title", "")))
        self.set_x(self.l_margin)
        self.cell(0, 5, clean(f"{self.chapter_no}. {self.chapter}"), align="R")
        self.set_draw_color(*LINE)
        self.line(self.l_margin, 15, self.w - self.r_margin, 15)
        self.set_y(22)
        self.set_text_color(*DARK)

    def footer(self):
        if self.cover:
            return
        self.set_y(-13)
        self.set_font("Helvetica", "", 8.5)
        self.set_text_color(*GREY)
        self.cell(0, 6, str(self.page_no()), align="C")
        self.set_text_color(*DARK)

    def need(self, h):
        if self.get_y() + h > self.h - self.b_margin:
            self.add_page()

    # inline text with bold and code
    def rich(self, text: str, size: float = 10.5, lh: float = 5.6, indent: float = 0.0):
        old = self.l_margin
        self.set_left_margin(old + indent)
        self.set_x(old + indent)
        right = self.w - self.r_margin
        for style, t in segments(text):
            if style == "code":
                self.set_font("Courier", "", size - 0.5)
                self.set_text_color(27, 94, 32)
            else:
                self.set_font("Helvetica", style, size)
                self.set_text_color(*DARK)
            t = clean(t)
            # write() splits a word that starts a segment if it doesn't fit;
            # move to the next line first so words stay whole.
            first = t.split(" ")[0] if not t.startswith(" ") else ""
            if first and self.get_x() + self.get_string_width(first) > right - 0.5 \
                    and self.get_x() > self.l_margin + 1:
                self.ln(lh)
            self.write(lh, t)
        self.set_left_margin(old)
        self.set_text_color(*DARK)
        self.ln(lh)

    def render(self, b: Block):
        if b.kind == "h2":
            self.section_no += 1
            self.need(30)
            self.ln(4)
            self.start_section(clean(b.text), level=1)
            self.set_font("Helvetica", "B", 14)
            self.set_text_color(*GREEN)
            self.multi_cell(0, 7, clean(f"{self.chapter_no}.{self.section_no}  {b.text}"),
                            new_x="LMARGIN", new_y="NEXT")
            self.set_text_color(*DARK)
            self.ln(2)
        elif b.kind == "h3":
            self.need(20)
            self.ln(2)
            self.set_font("Helvetica", "B", 11.5)
            self.multi_cell(0, 6, clean(b.text), new_x="LMARGIN", new_y="NEXT")
            self.ln(1)
        elif b.kind == "p":
            self.need(12)
            self.rich(b.text)
            self.ln(2.5)
        elif b.kind == "ul":
            for it in b.items:
                self.need(10)
                y = self.get_y()
                self.set_fill_color(*GREEN)
                self.rect(self.l_margin + 1.5, y + 2.1, 1.8, 1.8, "F")
                self.rich(it, indent=6)
                self.ln(1.2)
            self.ln(1.5)
        elif b.kind == "ol":
            for n, (it, subs) in enumerate(b.items, 1):
                self.need(10)
                y = self.get_y()
                self.set_fill_color(*GREEN)
                self.ellipse(self.l_margin, y + 0.2, 5.2, 5.2, "F")
                self.set_xy(self.l_margin, y + 0.2)
                self.set_font("Helvetica", "B", 8)
                self.set_text_color(255, 255, 255)
                self.cell(5.2, 5.2, str(n), align="C")
                self.set_xy(self.l_margin, y)
                self.rich(it, indent=8)
                for sub in subs:
                    y2 = self.get_y()
                    self.set_fill_color(*GREY)
                    self.rect(self.l_margin + 10, y2 + 2.1, 1.5, 1.5, "F")
                    self.rich(sub, indent=14)
                self.ln(1.5)
            self.ln(1.5)
        elif b.kind == "code":
            lines = b.text.splitlines()
            h = len(lines) * 5 + 6
            self.need(h + 2)
            y = self.get_y()
            self.set_fill_color(240, 243, 239)
            self.rect(self.l_margin, y, self.body_w, h, "F")
            self.set_font("Courier", "B", 10)
            self.set_text_color(27, 94, 32)
            self.set_xy(self.l_margin + 4, y + 3)
            for ln in lines:
                self.cell(0, 5, clean(ln), new_x="LMARGIN", new_y="NEXT")
                self.set_x(self.l_margin + 4)
            self.set_text_color(*DARK)
            self.set_y(y + h + 4)
        elif b.kind == "note":
            self.set_font("Helvetica", "", 10)
            lines = self.multi_cell(self.body_w - 14, 5.4, clean(plain(b.text)), dry_run=True, output="LINES")
            h = len(lines) * 5.4 + 12
            self.need(h + 3)
            y = self.get_y()
            tip = b.extra.lower() == "tip"
            self.set_fill_color(*(LIGHT if tip else (255, 246, 229)))
            self.rect(self.l_margin, y, self.body_w, h, "F")
            self.set_fill_color(*(GREEN if tip else (214, 137, 16)))
            self.rect(self.l_margin, y, 1.6, h, "F")
            self.set_xy(self.l_margin + 6, y + 3)
            self.set_font("Helvetica", "B", 9)
            self.set_text_color(*(GREEN if tip else (150, 90, 0)))
            self.cell(0, 4.5, b.extra.upper(), new_x="LMARGIN", new_y="NEXT")
            self.set_text_color(*DARK)
            self.set_y(y + 8)
            old_r = self.r_margin
            self.set_right_margin(old_r + 6)
            self.rich(b.text, size=10, lh=5.4, indent=6)
            self.set_right_margin(old_r)
            self.set_y(y + h + 4)
        elif b.kind == "img":
            path = prepared_image(b.extra)
            with Image.open(path) as im:
                iw, ih = im.size
            tall = ih > iw
            w = 62 if tall else self.body_w
            h = w * ih / iw
            max_h = self.h - self.t_margin - self.b_margin - 20
            if h > max_h:
                h = max_h
                w = h * iw / ih
            self.need(h + 14)
            x = self.l_margin + (self.body_w - w) / 2
            y = self.get_y() + 1
            self.image(str(path), x=x, y=y, w=w, h=h)
            self.set_draw_color(*LINE)
            self.rect(x, y, w, h)
            self.set_y(y + h + 2)
            self.set_font("Helvetica", "I", 8.5)
            self.set_text_color(*GREY)
            self.multi_cell(0, 4.5, clean(b.text), align="C", new_x="LMARGIN", new_y="NEXT")
            self.set_text_color(*DARK)
            self.ln(4)
        elif b.kind == "table":
            self.table_block(b.items)

    def table_block(self, rows: list[list[str]]):
        head, body = rows[0], rows[1:]
        ncol = len(head)
        self.set_font("Helvetica", "", 9.5)
        # Column widths from content length, with a floor.
        lens = [max(len(plain(r[c])) if c < len(r) else 0 for r in rows) for c in range(ncol)]
        lens = [max(6, min(l, 60)) for l in lens]
        # No column narrower than its longest word, so words never split.
        self.set_font("Helvetica", "B", 9.5)
        floors = [max(self.get_string_width(word) for r in rows if c < len(r)
                      for word in (clean(plain(r[c])).split() or [""])) + 3 + 2 * self.c_margin + 0.5 for c in range(ncol)]
        self.set_font("Helvetica", "", 9.5)
        widths = [self.body_w * l / sum(lens) for l in lens]
        for _ in range(ncol):
            short = [c for c in range(ncol) if widths[c] < floors[c]]
            if not short:
                break
            for c in short:
                widths[c] = floors[c]
            rest = [c for c in range(ncol) if c not in short and widths[c] > floors[c]]
            spare = self.body_w - sum(widths)
            total = sum(lens[c] for c in rest) or 1
            for c in rest:
                widths[c] += spare * lens[c] / total
        lh = 4.9

        def draw_row(cells, bold=False, fill=None):
            self.set_font("Helvetica", "B" if bold else "", 9.5)
            texts = [clean(plain(cells[c])) if c < len(cells) else "" for c in range(ncol)]
            heights = [len(self.multi_cell(w - 3, lh, t, dry_run=True, output="LINES")) for t, w in zip(texts, widths)]
            h = max(heights) * lh + 2.4
            if self.get_y() + h > self.h - self.b_margin:
                self.add_page()
                if not bold:
                    draw_row(head, bold=True, fill=LIGHT)
                    self.set_font("Helvetica", "", 9.5)  # the heading row left it bold
            y = self.get_y()
            if fill:
                self.set_fill_color(*fill)
                self.rect(self.l_margin, y, sum(widths), h, "F")
            x = self.l_margin
            for t, w in zip(texts, widths):
                self.set_xy(x + 1.5, y + 1.2)
                self.multi_cell(w - 3, lh, t, align="L")
                x += w
            self.set_draw_color(*LINE)
            self.line(self.l_margin, y + h, self.l_margin + sum(widths), y + h)
            self.set_xy(self.l_margin, y + h)

        self.need(25)
        draw_row(head, bold=True, fill=LIGHT)
        for r in body:
            draw_row(r)
        self.ln(4)


def render_toc(pdf: ManualPDF, outline):
    pdf.set_xy(pdf.l_margin, pdf.t_margin + 5)
    pdf.set_font("Helvetica", "B", 22)
    pdf.set_text_color(*GREEN)
    pdf.cell(0, 12, "Contents", new_x="LMARGIN", new_y="NEXT")
    pdf.ln(4)
    for entry in outline:
        if entry.level > 1:
            continue
        top = entry.level == 0
        pdf.set_font("Helvetica", "B" if top else "", 10.5 if top else 9.5)
        pdf.set_text_color(*(DARK if top else GREY))
        if top:
            pdf.ln(1.5)
        indent = 0 if top else 8
        h = 5.6 if top else 5
        if pdf.get_y() + h + (8 if top else 0) > pdf.page_break_trigger:
            pdf.add_page()
            pdf.set_y(pdf.t_margin + 5)
        y = pdf.get_y()
        link = pdf.add_link(page=entry.page_number)
        pdf.set_x(pdf.l_margin + indent)
        name = entry.name
        pdf.cell(pdf.body_w - indent - 12, 5.6 if top else 5, name, link=link)
        pdf.set_xy(pdf.w - pdf.r_margin - 12, y)
        pdf.cell(12, 5.6 if top else 5, str(entry.page_number), align="R", link=link,
                 new_x="LMARGIN", new_y="NEXT")
    pdf.set_text_color(*DARK)


def build_pdf(meta: dict, blocks: list[Block], out: Path = PDF_OUT) -> Path:
    """The contents list must fill an exact number of pages, so try 1 to 4."""
    from fpdf.errors import FPDFException

    for toc_pages in (1, 2, 3, 4):
        try:
            return _build_pdf(meta, blocks, out, toc_pages)
        except FPDFException as e:
            if "ToC" not in str(e):
                raise
    raise RuntimeError("Table of contents is longer than 4 pages")


def _build_pdf(meta: dict, blocks: list[Block], out: Path, toc_pages: int) -> Path:
    pdf = ManualPDF(meta)
    chs = chapters(blocks)

    # Cover
    pdf.add_page()
    pdf.set_fill_color(*GREEN)
    pdf.rect(0, 0, pdf.w, pdf.h, "F")
    pdf.set_fill_color(27, 94, 32)
    pdf.rect(0, pdf.h - 60, pdf.w, 60, "F")
    pdf.set_text_color(255, 255, 255)
    pdf.set_xy(20, 38)
    pdf.set_font("Helvetica", "B", 13)
    pdf.cell(0, 8, "AGRISOIL")
    pdf.set_xy(20, 50)
    pdf.set_font("Helvetica", "B", 34)
    pdf.multi_cell(pdf.body_w, 14, clean(meta.get("title", "User Manual")))
    pdf.set_x(20)
    pdf.set_font("Helvetica", "", 14)
    pdf.multi_cell(pdf.body_w, 7, clean(meta.get("subtitle", "")))
    hero = MANUAL_DIR / "images" / "03_dashboard.jpg"
    if hero.exists():
        p = hero
        with Image.open(p) as im:
            iw, ih = im.size
        w = pdf.w - 40
        h = w * ih / iw
        pdf.set_fill_color(255, 255, 255)
        pdf.rect(19, 109, w + 2, h + 2, "F")
        pdf.image(str(p), x=20, y=110, w=w, h=h)
    pdf.set_xy(20, pdf.h - 42)
    pdf.set_font("Helvetica", "", 10.5)
    pdf.multi_cell(pdf.body_w, 6, clean(
        f"Version {meta.get('version', '')}  |  {datetime.now():%B %Y}\n"
        "Soil sampling, fertility testing, file upload, crop and fertilizer planning, "
        "farm records and PDF reports."))
    pdf.set_text_color(*DARK)
    pdf.cover = False

    pdf.add_page()
    toc_start = pdf.page_no()
    pdf.insert_toc_placeholder(render_toc, pages=toc_pages)

    for n, (title, body) in enumerate(chs, 1):
        pdf.chapter = title
        pdf.chapter_no = n
        pdf.section_no = 0
        pdf.opening = True
        if n > 1 or pdf.page_no() == toc_start:
            pdf.add_page()
        pdf.set_y(pdf.t_margin + 2)
        pdf.start_section(clean(f"{n}. {title}"), level=0)
        pdf.set_font("Helvetica", "B", 11)
        pdf.set_text_color(*GREEN)
        pdf.cell(0, 6, f"CHAPTER {n}", new_x="LMARGIN", new_y="NEXT")
        pdf.set_font("Helvetica", "B", 24)
        pdf.set_text_color(*DARK)
        pdf.multi_cell(0, 11, clean(title), new_x="LMARGIN", new_y="NEXT")
        pdf.set_draw_color(*GREEN)
        pdf.set_line_width(0.8)
        pdf.line(pdf.l_margin, pdf.get_y() + 2, pdf.l_margin + 30, pdf.get_y() + 2)
        pdf.set_line_width(0.2)
        pdf.ln(8)
        pdf.opening = False
        for b in body:
            pdf.render(b)

    out.parent.mkdir(parents=True, exist_ok=True)
    pdf.output(str(out))
    return out


# ------------------------------------------------------------------ EPUB
CSS = """
body { font-family: Georgia, serif; line-height: 1.5; color: #1d2b1b; margin: 0 4%; }
h1 { font-family: Helvetica, Arial, sans-serif; color: #1d2b1b; font-size: 1.7em; margin: 0.3em 0 0.8em;
     border-bottom: 3px solid #2e7d32; padding-bottom: 0.2em; }
h1 .num { display: block; font-size: 0.5em; color: #2e7d32; letter-spacing: 0.1em; }
h2 { font-family: Helvetica, Arial, sans-serif; color: #2e7d32; font-size: 1.25em; margin-top: 1.5em; }
h3 { font-family: Helvetica, Arial, sans-serif; font-size: 1.05em; }
code, pre { font-family: Menlo, Consolas, monospace; color: #1b5e20; }
pre { background: #f0f3ef; padding: 0.8em; white-space: pre-wrap; border-radius: 4px; }
table { border-collapse: collapse; width: 100%; margin: 1em 0; font-size: 0.9em; }
th { background: #e8f1e6; text-align: left; }
th, td { border-bottom: 1px solid #d7e3d4; padding: 0.35em 0.5em; vertical-align: top; }
figure { margin: 1.2em 0; text-align: center; }
figure img { max-width: 100%; border: 1px solid #d7e3d4; }
figure.tall img { max-width: 45%; }
figcaption { font-size: 0.85em; color: #5f6f5c; font-style: italic; margin-top: 0.3em; }
.note { background: #fff6e5; border-left: 4px solid #d68910; padding: 0.6em 0.9em; margin: 1em 0; }
.tip { background: #e8f1e6; border-left: 4px solid #2e7d32; padding: 0.6em 0.9em; margin: 1em 0; }
.note b.label, .tip b.label { display: block; font-family: Helvetica, Arial, sans-serif; font-size: 0.8em;
     letter-spacing: 0.08em; }
.cover { text-align: center; margin: 0; padding: 0; }
.cover img { max-width: 100%; max-height: 100%; }
"""


def inline_html(text: str) -> str:
    out = []
    for style, t in segments(text):
        t = html.escape(t)
        out.append(f"<b>{t}</b>" if style == "B" else f"<code>{t}</code>" if style == "code" else t)
    return "".join(out)


def slug(text: str) -> str:
    return re.sub(r"[^a-z0-9]+", "-", plain(text).lower()).strip("-")


def xhtml(title: str, body: str) -> str:
    return ('<?xml version="1.0" encoding="utf-8"?>\n<!DOCTYPE html>\n'
            '<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" lang="en" xml:lang="en">\n'
            f'<head><meta charset="utf-8"/><title>{html.escape(title)}</title>'
            '<link rel="stylesheet" type="text/css" href="style.css"/></head>\n'
            f'<body>\n{body}\n</body>\n</html>\n')


def block_html(b: Block, images: dict) -> str:
    if b.kind == "h2":
        return f'<h2 id="{slug(b.text)}">{inline_html(b.text)}</h2>'
    if b.kind == "h3":
        return f"<h3>{inline_html(b.text)}</h3>"
    if b.kind == "p":
        return f"<p>{inline_html(b.text)}</p>"
    if b.kind == "ul":
        return "<ul>" + "".join(f"<li>{inline_html(i)}</li>" for i in b.items) + "</ul>"
    if b.kind == "ol":
        parts = []
        for it, subs in b.items:
            sub = ("<ul>" + "".join(f"<li>{inline_html(s)}</li>" for s in subs) + "</ul>") if subs else ""
            parts.append(f"<li>{inline_html(it)}{sub}</li>")
        return "<ol>" + "".join(parts) + "</ol>"
    if b.kind == "code":
        return f"<pre>{html.escape(b.text)}</pre>"
    if b.kind == "note":
        cls = "tip" if b.extra.lower() == "tip" else "note"
        return f'<div class="{cls}"><b class="label">{html.escape(b.extra.upper())}</b>{inline_html(b.text)}</div>'
    if b.kind == "img":
        path = prepared_image(b.extra)
        name = "images/" + path.name
        images[name] = path
        with Image.open(path) as im:
            tall = im.height > im.width
        cls = ' class="tall"' if tall else ""
        return (f'<figure{cls}><img src="{name}" alt="{html.escape(b.text)}"/>'
                f"<figcaption>{html.escape(b.text)}</figcaption></figure>")
    if b.kind == "table":
        head, body = b.items[0], b.items[1:]
        th = "".join(f"<th>{inline_html(c)}</th>" for c in head)
        trs = "".join("<tr>" + "".join(f"<td>{inline_html(c)}</td>" for c in r) + "</tr>" for r in body)
        return f"<table><thead><tr>{th}</tr></thead><tbody>{trs}</tbody></table>"
    return ""


def make_cover(meta: dict, path: Path) -> Path:
    """Draw a 1600x2400 cover with Pillow."""
    from PIL import ImageDraw, ImageFont

    W, H = 1600, 2400
    im = Image.new("RGB", (W, H), GREEN)
    d = ImageDraw.Draw(im)
    d.rectangle([0, H - 520, W, H], fill=(27, 94, 32))

    def font(size, bold=True):
        for name in (["DejaVuSans-Bold.ttf", "Arial Bold.ttf", "arialbd.ttf"] if bold
                     else ["DejaVuSans.ttf", "Arial.ttf", "arial.ttf"]):
            for base in ["", "/usr/share/fonts/truetype/dejavu/", "/Library/Fonts/", "C:/Windows/Fonts/"]:
                try:
                    return ImageFont.truetype(base + name, size)
                except OSError:
                    continue
        return ImageFont.load_default(size=size)

    d.text((140, 260), "AGRISOIL", font=font(60), fill="white")
    y = 360
    for line in ["User", "Manual"]:
        d.text((140, y), line, font=font(190), fill="white")
        y += 210
    sub = meta.get("subtitle", "")
    words, line, lines = sub.split(), "", []
    f = font(52, bold=False)
    for w in words:
        test = (line + " " + w).strip()
        if d.textlength(test, font=f) > W - 280:
            lines.append(line)
            line = w
        else:
            line = test
    lines.append(line)
    y += 40
    for ln in lines:
        d.text((140, y), ln, font=f, fill="white")
        y += 70
    hero = MANUAL_DIR / "images" / "03_dashboard.jpg"
    if hero.exists():
        shot = Image.open(hero).convert("RGB")
        w = W - 280
        shot = shot.resize((w, int(shot.height * w / shot.width)))
        top = y + 60
        d.rectangle([132, top - 8, 148 + w, top + shot.height + 8], fill="white")
        im.paste(shot, (140, top))
    d.text((140, H - 330), f"Version {meta.get('version', '')}", font=font(48, bold=False), fill="white")
    d.text((140, H - 250), "Soil testing  ·  Fertilizer planning  ·  Farm records", font=font(44, bold=False), fill=(200, 230, 201))
    im.save(path, quality=88)
    return path


def build_epub(meta: dict, blocks: list[Block], out: Path = EPUB_OUT) -> Path:
    title = meta.get("title", "Manual")
    book_id = "urn:uuid:" + str(uuid.uuid5(uuid.NAMESPACE_URL, "agrisoil-manual-" + meta.get("version", "")))
    images: dict[str, Path] = {}
    chs = chapters(blocks)

    files: list[tuple[str, str, str]] = []  # (href, title, xhtml)
    nav_items = []
    for n, (ctitle, body) in enumerate(chs, 1):
        href = f"ch{n:02d}.xhtml"
        inner = [f'<h1 id="top"><span class="num">CHAPTER {n}</span>{inline_html(ctitle)}</h1>']
        subs = []
        for b in body:
            inner.append(block_html(b, images))
            if b.kind == "h2":
                subs.append(f'<li><a href="{href}#{slug(b.text)}">{html.escape(plain(b.text))}</a></li>')
        files.append((href, ctitle, xhtml(ctitle, "\n".join(inner))))
        sub_ol = f"<ol>{''.join(subs)}</ol>" if subs else ""
        nav_items.append(f'<li><a href="{href}">{n}. {html.escape(plain(ctitle))}</a>{sub_ol}</li>')

    cover_path = make_cover(meta, MANUAL_DIR / "images" / "cover.jpg")
    cover_x = xhtml("Cover", '<div class="cover"><img src="images/cover.jpg" alt="Cover"/></div>')
    nav = xhtml("Contents", '<nav epub:type="toc" id="toc"><h1>Contents</h1><ol>'
                + "".join(nav_items) + "</ol></nav>")

    ncx_points = "".join(
        f'<navPoint id="np{n}" playOrder="{n}"><navLabel><text>{n}. {html.escape(plain(t))}</text></navLabel>'
        f'<content src="{h}"/></navPoint>' for n, (h, t, _) in enumerate(files, 1))
    ncx = ('<?xml version="1.0" encoding="utf-8"?>\n<ncx xmlns="http://www.daisy.org/z3986/2005/ncx/" version="2005-1">'
           f'<head><meta name="dtb:uid" content="{book_id}"/></head><docTitle><text>{html.escape(title)}</text></docTitle>'
           f"<navMap>{ncx_points}</navMap></ncx>")

    modified = datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
    manifest = [
        '<item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/>',
        '<item id="ncx" href="toc.ncx" media-type="application/x-dtbncx+xml"/>',
        '<item id="css" href="style.css" media-type="text/css"/>',
        '<item id="cover" href="cover.xhtml" media-type="application/xhtml+xml"/>',
        '<item id="cover-img" href="images/cover.jpg" media-type="image/jpeg" properties="cover-image"/>',
    ]
    spine = ['<itemref idref="cover" linear="yes"/>', '<itemref idref="nav"/>']
    for n, (href, _, _) in enumerate(files, 1):
        manifest.append(f'<item id="c{n}" href="{href}" media-type="application/xhtml+xml"/>')
        spine.append(f'<itemref idref="c{n}"/>')
    for k, name in enumerate(sorted(images)):
        manifest.append(f'<item id="img{k}" href="{name}" media-type="image/jpeg"/>')

    opf = ('<?xml version="1.0" encoding="utf-8"?>\n'
           '<package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="bookid">'
           '<metadata xmlns:dc="http://purl.org/dc/elements/1.1/">'
           f'<dc:identifier id="bookid">{book_id}</dc:identifier>'
           f"<dc:title>{html.escape(title)}</dc:title><dc:language>en</dc:language>"
           "<dc:creator>AgriSoil</dc:creator>"
           f"<dc:description>{html.escape(meta.get('subtitle', ''))}</dc:description>"
           f'<meta property="dcterms:modified">{modified}</meta>'
           '<meta name="cover" content="cover-img"/>'
           f'</metadata><manifest>{"".join(manifest)}</manifest>'
           f'<spine toc="ncx">{"".join(spine)}</spine></package>')

    container = ('<?xml version="1.0" encoding="utf-8"?>\n'
                 '<container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container">'
                 '<rootfiles><rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/>'
                 "</rootfiles></container>")

    out.parent.mkdir(parents=True, exist_ok=True)
    with zipfile.ZipFile(out, "w") as z:
        z.writestr(zipfile.ZipInfo("mimetype"), "application/epub+zip", compress_type=zipfile.ZIP_STORED)
        z.writestr("META-INF/container.xml", container, compress_type=zipfile.ZIP_DEFLATED)
        z.writestr("OEBPS/content.opf", opf, compress_type=zipfile.ZIP_DEFLATED)
        z.writestr("OEBPS/toc.ncx", ncx, compress_type=zipfile.ZIP_DEFLATED)
        z.writestr("OEBPS/nav.xhtml", nav, compress_type=zipfile.ZIP_DEFLATED)
        z.writestr("OEBPS/style.css", CSS, compress_type=zipfile.ZIP_DEFLATED)
        z.writestr("OEBPS/cover.xhtml", cover_x, compress_type=zipfile.ZIP_DEFLATED)
        z.write(cover_path, "OEBPS/images/cover.jpg", compress_type=zipfile.ZIP_STORED)
        for href, _, content in files:
            z.writestr(f"OEBPS/{href}", content, compress_type=zipfile.ZIP_DEFLATED)
        for name, path in images.items():
            z.write(path, f"OEBPS/{name}", compress_type=zipfile.ZIP_STORED)
    return out


def main() -> int:
    meta, blocks = parse(SOURCE.read_text(encoding="utf-8"))
    pdf = build_pdf(meta, blocks)
    epub = build_epub(meta, blocks)
    for p in (pdf, epub):
        print(f"Wrote {p.relative_to(ROOT)} ({p.stat().st_size / 1024:,.0f} KB)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
