# -*- coding: utf-8 -*-
"""Render 分析报告-阶段一.md into a formatted .docx.

Handles the markdown subset used by the report: headings, paragraphs,
pipe tables, fenced code, bullet/numbered lists, quotes, images and
minimal inline **bold** / `code` spans.
"""
import os
import re
import sys

from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_BREAK
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor
from PIL import Image

BASE = r"D:\博客搭建"
SRC = sys.argv[1] if len(sys.argv) > 1 else os.path.join(BASE, "分析报告-阶段一.md")
DST = sys.argv[2] if len(sys.argv) > 2 else os.path.join(BASE, "分析报告-阶段一.docx")

CN_BODY = "宋体"
CN_HEAD = "微软雅黑"
EN_BODY = "Times New Roman"
EN_CODE = "Consolas"

INK = RGBColor(0x1A, 0x1A, 0x1A)
MUTED = RGBColor(0x5A, 0x5A, 0x5A)
ACCENT = RGBColor(0x1F, 0x3A, 0x5F)
HEADER_FILL = "1F3A5F"
ZEBRA_FILL = "F2F5F9"
CODE_FILL = "F5F5F5"


def set_run(run, cn=CN_BODY, en=EN_BODY, size=10.5, bold=False, italic=False,
            color=INK):
    run.font.name = en
    run.font.size = Pt(size)
    run.font.bold = bold
    run.font.italic = italic
    run.font.color.rgb = color
    rpr = run._element.get_or_add_rPr()
    fonts = rpr.find(qn("w:rFonts"))
    if fonts is None:
        fonts = OxmlElement("w:rFonts")
        rpr.append(fonts)
    fonts.set(qn("w:ascii"), en)
    fonts.set(qn("w:hAnsi"), en)
    fonts.set(qn("w:eastAsia"), cn)


def style_document(doc):
    normal = doc.styles["Normal"]
    normal.font.name = EN_BODY
    normal.font.size = Pt(10.5)
    normal.font.color.rgb = INK
    normal._element.rPr.rFonts.set(qn("w:eastAsia"), CN_BODY)
    normal.paragraph_format.line_spacing = 1.45
    normal.paragraph_format.space_after = Pt(6)

    for name, size in (("Heading 1", 15), ("Heading 2", 12.5), ("Heading 3", 11)):
        st = doc.styles[name]
        st.font.name = EN_BODY
        st.font.size = Pt(size)
        st.font.bold = True
        st.font.color.rgb = ACCENT
        rpr = st._element.get_or_add_rPr()
        fonts = rpr.find(qn("w:rFonts"))
        if fonts is None:
            fonts = OxmlElement("w:rFonts")
            rpr.append(fonts)
        fonts.set(qn("w:eastAsia"), CN_HEAD)
        st.paragraph_format.space_before = Pt(16 if name == "Heading 1" else 12)
        st.paragraph_format.space_after = Pt(6)
        st.paragraph_format.keep_with_next = True


def add_page_number_footer(section, title):
    p = section.footer.paragraphs[0]
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    run = p.add_run(title + "  ·  第 ")
    set_run(run, size=8.5, color=MUTED)
    _add_field(p, "PAGE")
    run = p.add_run(" 页")
    set_run(run, size=8.5, color=MUTED)


def _add_field(paragraph, field):
    run = paragraph.add_run()
    fld_begin = OxmlElement("w:fldChar")
    fld_begin.set(qn("w:fldCharType"), "begin")
    instr = OxmlElement("w:instrText")
    instr.set(qn("xml:space"), "preserve")
    instr.text = " %s " % field
    fld_end = OxmlElement("w:fldChar")
    fld_end.set(qn("w:fldCharType"), "end")
    run._r.append(fld_begin)
    run._r.append(instr)
    run._r.append(fld_end)


def shade(cell, hex_fill):
    tc_pr = cell._tc.get_or_add_tcPr()
    shd = OxmlElement("w:shd")
    shd.set(qn("w:val"), "clear")
    shd.set(qn("w:color"), "auto")
    shd.set(qn("w:fill"), hex_fill)
    tc_pr.append(shd)


def cell_margins(table, top=40, bottom=40, left=80, right=80):
    tbl_pr = table._tbl.tblPr
    mar = OxmlElement("w:tblCellMar")
    for name, val in (("top", top), ("left", left), ("bottom", bottom), ("right", right)):
        el = OxmlElement("w:" + name)
        el.set(qn("w:w"), str(val))
        el.set(qn("w:type"), "dxa")
        mar.append(el)
    tbl_pr.append(mar)


def repeat_header(row):
    tr_pr = row._tr.get_or_add_trPr()
    el = OxmlElement("w:tblHeader")
    el.set(qn("w:val"), "true")
    tr_pr.append(el)


def no_split(row):
    tr_pr = row._tr.get_or_add_trPr()
    el = OxmlElement("w:cantSplit")
    el.set(qn("w:val"), "true")
    tr_pr.append(el)


INLINE = re.compile(r"(\*\*.+?\*\*|`[^`]+`)")


def add_inline(paragraph, text, size=10.5, color=INK, bold=False):
    for part in INLINE.split(text):
        if not part:
            continue
        if part.startswith("**") and part.endswith("**") and len(part) > 4:
            run = paragraph.add_run(part[2:-2].replace("`", ""))
            set_run(run, size=size, bold=True, color=color)
        elif part.startswith("`") and part.endswith("`") and len(part) > 2:
            run = paragraph.add_run(part[1:-1])
            set_run(run, en=EN_CODE, size=size - 1, color=RGBColor(0xA3, 0x2B, 0x2B))
        else:
            run = paragraph.add_run(part)
            set_run(run, size=size, bold=bold, color=color)


def add_table(doc, rows):
    header, body = rows[0], rows[1:]
    cols = len(header)
    table = doc.add_table(rows=1, cols=cols)
    table.style = "Table Grid"
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    table.autofit = True
    cell_margins(table)

    hdr = table.rows[0]
    repeat_header(hdr)
    no_split(hdr)
    for i, text in enumerate(header):
        cell = hdr.cells[i]
        cell.text = ""
        p = cell.paragraphs[0]
        p.paragraph_format.space_after = Pt(2)
        p.paragraph_format.line_spacing = 1.15
        add_inline(p, text, size=9, color=RGBColor(0xFF, 0xFF, 0xFF), bold=True)
        shade(cell, HEADER_FILL)

    for r_idx, row in enumerate(body):
        cells = table.add_row().cells
        no_split(table.rows[-1])
        for i in range(cols):
            text = row[i] if i < len(row) else ""
            cell = cells[i]
            cell.text = ""
            p = cell.paragraphs[0]
            p.paragraph_format.space_after = Pt(2)
            p.paragraph_format.line_spacing = 1.15
            add_inline(p, text, size=9)
            if r_idx % 2 == 1:
                shade(cell, ZEBRA_FILL)

    doc.add_paragraph().paragraph_format.space_after = Pt(2)
    return table


def add_code(doc, lines):
    p = doc.add_paragraph()
    p.paragraph_format.left_indent = Cm(0.3)
    p.paragraph_format.line_spacing = 1.0
    p.paragraph_format.space_before = Pt(4)
    p.paragraph_format.space_after = Pt(8)
    p_pr = p._p.get_or_add_pPr()
    shd = OxmlElement("w:shd")
    shd.set(qn("w:val"), "clear")
    shd.set(qn("w:color"), "auto")
    shd.set(qn("w:fill"), CODE_FILL)
    p_pr.append(shd)
    for i, line in enumerate(lines):
        run = p.add_run(line)
        set_run(run, en=EN_CODE, cn=CN_BODY, size=8, color=RGBColor(0x22, 0x22, 0x22))
        if i < len(lines) - 1:
            run.add_break()


def add_image(doc, path, caption):
    full = path if os.path.isabs(path) else os.path.join(BASE, path.replace("/", "\\"))
    if not os.path.exists(full):
        p = doc.add_paragraph()
        add_inline(p, "[缺少图片：%s]" % path, color=MUTED)
        return
    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p.paragraph_format.space_before = Pt(6)
    p.paragraph_format.space_after = Pt(2)
    # Wide figures get the full text width; phone screenshots stay column-sized.
    with Image.open(full) as probe:
        aspect = probe.width / float(probe.height)
    width = Cm(15.6) if aspect > 1.3 else Cm(8.6)
    p.add_run().add_picture(full, width=width)
    if caption:
        cap = doc.add_paragraph()
        cap.alignment = WD_ALIGN_PARAGRAPH.CENTER
        cap.paragraph_format.space_after = Pt(10)
        add_inline(cap, caption, size=9, color=MUTED)


def parse_table(lines):
    rows = []
    for line in lines:
        line = line.strip()
        if not line.startswith("|"):
            continue
        cells = [c.strip() for c in line.strip("|").split("|")]
        if all(re.fullmatch(r":?-{2,}:?", c) for c in cells if c):
            continue
        rows.append(cells)
    return rows


def main():
    with open(SRC, encoding="utf-8") as fh:
        lines = fh.read().split("\n")

    doc = Document()
    style_document(doc)
    section = doc.sections[0]
    section.page_width = Cm(21.0)
    section.page_height = Cm(29.7)
    section.left_margin = Cm(2.2)
    section.right_margin = Cm(2.2)
    section.top_margin = Cm(2.2)
    section.bottom_margin = Cm(2.0)
    add_page_number_footer(section, os.path.splitext(os.path.basename(DST))[0].replace("设计文档-", "设计文档 ").replace("分析报告-", "分析报告 "))

    i = 0
    n = len(lines)
    first_heading = True
    while i < n:
        line = lines[i]
        stripped = line.strip()

        if not stripped:
            i += 1
            continue

        if stripped.startswith("```"):
            block = []
            i += 1
            while i < n and not lines[i].strip().startswith("```"):
                block.append(lines[i].rstrip())
                i += 1
            i += 1
            add_code(doc, block)
            continue

        if stripped.startswith("|"):
            block = []
            while i < n and lines[i].strip().startswith("|"):
                block.append(lines[i])
                i += 1
            rows = parse_table(block)
            if rows:
                add_table(doc, rows)
            continue

        if stripped == "---":
            p = doc.add_paragraph()
            p.paragraph_format.space_after = Pt(4)
            p_pr = p._p.get_or_add_pPr()
            borders = OxmlElement("w:pBdr")
            bottom = OxmlElement("w:bottom")
            bottom.set(qn("w:val"), "single")
            bottom.set(qn("w:sz"), "4")
            bottom.set(qn("w:space"), "1")
            bottom.set(qn("w:color"), "D0D6DE")
            borders.append(bottom)
            p_pr.append(borders)
            i += 1
            continue

        m = re.match(r"^(#{1,3})\s+(.*)$", stripped)
        if m:
            level = len(m.group(1))
            text = m.group(2)
            if level == 1 and first_heading:
                p = doc.add_paragraph()
                p.paragraph_format.space_before = Pt(0)
                p.paragraph_format.space_after = Pt(4)
                add_inline(p, text, size=20, color=ACCENT, bold=True)
                first_heading = False
            else:
                # Markdown "##" is a document section, so it maps to Heading 1.
                h = doc.add_heading(level=max(1, min(level - 1, 3)))
                h.text = ""
                add_inline(h, text, size={2: 15, 3: 12.5}.get(level, 11),
                           color=ACCENT, bold=True)
            i += 1
            continue

        img = re.match(r"^!\[(.*?)\]\((.+?)\)$", stripped)
        if img:
            add_image(doc, img.group(2), img.group(1))
            i += 1
            continue

        if stripped.startswith(">"):
            text = stripped.lstrip("> ").strip()
            p = doc.add_paragraph()
            p.paragraph_format.left_indent = Cm(0.6)
            add_inline(p, text, size=10, color=MUTED)
            i += 1
            continue

        if re.match(r"^[-*]\s+", stripped):
            text = re.sub(r"^[-*]\s+", "", stripped)
            p = doc.add_paragraph(style="List Bullet")
            p.paragraph_format.space_after = Pt(3)
            add_inline(p, text)
            i += 1
            continue

        if re.match(r"^\d+\.\s+", stripped):
            # Keep the literal markdown number: Word's List Number style shares one
            # global sequence, which continues across unrelated sections.
            num = re.match(r"^(\d+)\.\s+", stripped).group(1)
            text = re.sub(r"^\d+\.\s+", "", stripped)
            p = doc.add_paragraph()
            p.paragraph_format.left_indent = Cm(0.85)
            p.paragraph_format.first_line_indent = Cm(-0.85)
            p.paragraph_format.space_after = Pt(3)
            run = p.add_run(num + ".  ")
            set_run(run, size=10.5, bold=True)
            add_inline(p, text)
            i += 1
            continue

        if stripped.startswith("*") and stripped.endswith("*") and len(stripped) > 2:
            p = doc.add_paragraph()
            add_inline(p, stripped.strip("*"), size=9.5, color=MUTED)
            i += 1
            continue

        p = doc.add_paragraph()
        p.paragraph_format.first_line_indent = Cm(0)
        add_inline(p, stripped)
        i += 1

    doc.save(DST)
    print("saved", DST, os.path.getsize(DST), "bytes")


if __name__ == "__main__":
    main()
