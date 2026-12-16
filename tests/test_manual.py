import sys
import zipfile
from pathlib import Path

from pypdf import PdfReader

ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "tools"))

import build_manual as bm  # noqa: E402


def test_parser_handles_each_block_type():
    md = """---
title: T
---

# Chapter one

Intro with **bold** and `code`.

## A section

- one
- two

1. first
   - sub
2. second

| A | B |
|---|---|
| 1 | 2 |

> **Tip:** keep it dry.

```
run me
```
"""
    meta, blocks = bm.parse(md)
    assert meta["title"] == "T"
    kinds = [b.kind for b in blocks]
    assert kinds == ["h1", "p", "h2", "ul", "ol", "table", "note", "code"]
    assert blocks[4].items[0] == ["first", ["sub"]]
    assert blocks[5].items == [["A", "B"], ["1", "2"]]
    assert blocks[6].extra == "Tip"
    assert bm.segments("a **b** `c`") == [("", "a "), ("B", "b"), ("", " "), ("code", "c")]


def test_every_image_in_the_manual_exists():
    _, blocks = bm.parse(bm.SOURCE.read_text(encoding="utf-8"))
    imgs = [b.extra for b in blocks if b.kind == "img"]
    assert len(imgs) >= 20
    for rel in imgs:
        assert (bm.MANUAL_DIR / rel).exists(), rel


def test_builds_pdf_and_epub(tmp_path):
    meta, blocks = bm.parse(bm.SOURCE.read_text(encoding="utf-8"))
    pdf = bm.build_pdf(meta, blocks, tmp_path / "m.pdf")
    reader = PdfReader(pdf)
    text = "\n".join(p.extract_text() for p in reader.pages)
    assert len(reader.pages) > 20
    for phrase in ["Contents", "Getting your soil tested", "Uploading a file of results",
                   "Walk in a zigzag", "Exchangeable K"]:
        assert phrase in text, phrase
    assert len(reader.outline) >= 16  # chapter bookmarks

    epub = bm.build_epub(meta, blocks, tmp_path / "m.epub")
    with zipfile.ZipFile(epub) as z:
        first = z.infolist()[0]
        assert first.filename == "mimetype" and first.compress_type == zipfile.ZIP_STORED
        names = z.namelist()
        assert "OEBPS/nav.xhtml" in names and "OEBPS/ch07.xhtml" in names
        assert b"Uploading a file of results" in z.read("OEBPS/ch07.xhtml")


def test_published_manual_files_exist():
    """The app's download buttons serve these committed files."""
    for out in (bm.PDF_OUT, bm.EPUB_OUT):
        assert out.exists(), f"{out.name} missing: run python tools/build_manual.py"
