"""Dump text (paragraphs + tables) from a .docx into a plain text file."""
import sys
from docx import Document
from docx.table import Table
from docx.text.paragraph import Paragraph

src = sys.argv[1]
dst = sys.argv[2]

doc = Document(src)


def iter_block_items(parent):
    from docx.oxml.ns import qn

    body = parent.element.body
    for child in body.iterchildren():
        if child.tag == qn('w:p'):
            yield Paragraph(child, parent)
        elif child.tag == qn('w:tbl'):
            yield Table(child, parent)


out = []
for block in iter_block_items(doc):
    if isinstance(block, Paragraph):
        text = block.text.strip()
        if text:
            style = block.style.name if block.style is not None else ''
            prefix = ''
            if style.startswith('Heading') or style.startswith('Title'):
                prefix = '#' * (int(style.split()[-1]) if style.split()[-1].isdigit() else 1) + ' '
            out.append(prefix + text)
    else:
        out.append('[TABLE]')
        for row in block.rows:
            cells = [c.text.strip().replace('\n', ' / ') for c in row.cells]
            out.append(' | '.join(cells))
        out.append('[/TABLE]')

with open(dst, 'w', encoding='utf-8') as fh:
    fh.write('\n'.join(out))

print('lines:', len(out))
print('chars:', sum(len(x) for x in out))
