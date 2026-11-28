"""Merges languages/sar-zar.pot into a translated .po by msgctxt+msgid (keeps existing translations).

Usage: python bin/merge-po.py languages/sar-zar-fa_IR.po [extra.json]

extra.json maps msgid (or "ctx\u0004msgid") to a translation string, or a list for plural entries.
Entries without a translation are written with an empty msgstr and reported, so tests fail loudly.
"""
import io
import json
import os
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
POT = os.path.join(ROOT, 'languages', 'sar-zar.pot')


def blocks(path):
    text = io.open(path, encoding='utf-8').read().replace('\r\n', '\n')
    return [b.strip('\n').split('\n') for b in text.split('\n\n') if b.strip()]


def field(lines, name):
    """Raw (still escaped) value of a field, joining continuation lines."""
    out, on = [], False
    for line in lines:
        if line.startswith(name + ' '):
            on = True
            out.append(line[len(name) + 2:-1])
        elif on and line.startswith('"'):
            out.append(line[1:-1])
        elif on:
            on = False
    return ''.join(out) if out else None


def key(lines):
    return (field(lines, 'msgctxt') or '') + '\u0004' + (field(lines, 'msgid') or '')


def escape(text):
    return text.replace('\\', '\\\\').replace('"', '\\"').replace('\n', '\\n')


def main():
    po_path = os.path.join(ROOT, sys.argv[1]) if not os.path.isabs(sys.argv[1]) else sys.argv[1]
    extra = {}
    if len(sys.argv) > 2:
        extra = json.load(io.open(sys.argv[2], encoding='utf-8'))
    old = {}
    header = None
    for b in blocks(po_path):
        k = key(b)
        if k == '\u0004':
            header = b
            continue
        old[k] = [l for l in b if l.startswith('msgstr')  or (l.startswith('"') and any(x.startswith('msgstr') for x in b[:b.index(l)]))]
    out = ['\n'.join(header)]
    missing = []
    for b in blocks(POT)[1:]:
        k = key(b)
        body = []
        skip = False
        for line in b:
            if line.startswith('msgstr'):
                skip = True
                continue
            if skip and line.startswith('"'):
                continue
            skip = False
            if line.startswith('#,') and 'fuzzy' in line:
                continue
            body.append(line)
        plural = any(l.startswith('msgid_plural') for l in body)
        raw_id = k.split('\u0004', 1)
        lookup = [k, raw_id[1]]
        if k in old and all(l != 'msgstr ""' and not l.endswith('] ""') for l in old[k]):
            body += old[k]
        else:
            t = None
            for name in lookup:
                plain = name.replace('\\"', '"').replace('\\n', '\n').replace('\\\\', '\\')
                if plain in extra:
                    t = extra[plain]
                    break
            if t is None:
                missing.append(raw_id[1])
                t = ['', ''] if plural else ''
            if plural:
                t = t if isinstance(t, list) else [t, t]
                body += ['msgstr[0] "%s"' % escape(t[0]), 'msgstr[1] "%s"' % escape(t[1])]
            else:
                body.append('msgstr "%s"' % escape(t))
        out.append('\n'.join(body))
    io.open(po_path, 'w', encoding='utf-8', newline='\n').write('\n\n'.join(out) + '\n')
    print('entries:', len(out) - 1, 'missing:', len(missing))
    for m in missing:
        print('  MISSING:', m)
    sys.exit(1 if missing else 0)


if __name__ == '__main__':
    main()
