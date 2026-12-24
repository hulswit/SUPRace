#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Ikony PWA (2.9.84) v designu aplikace: černá, bílá a modrá zvýraznění (#8ad8ff z tokens.css), ostré hrany, písmo Barlow Condensed.

  administrace – „SUP))“ jako logo v horní liště (bílé SUP, modré „))“)
  časomíra     – ploché stopky: bílý ciferník, modrá výseč
  Android aplikace foto finiš (2.9.85) – fotoaparát s modrou cílovou čárou; ikona i adaptivní (popředí + černé pozadí) do android/res

Spuštění:  python3 tools/ikony.py      (potřebuje fontTools a rsvg-convert; písmo z node_modules/@fontsource/barlow-condensed)
Zapíše web/static/icons/{admin,timing}-{32,192,512,apple-180,maskable-192,maskable-512}.png, zdrojová SVG
web/static/icons/{admin,timing}.svg a public/favicon.ico (16/32/48 z ikony administrace).
"""
import math
import os
import subprocess
import tempfile

from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.ttLib import TTFont

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.path.join(ROOT, 'web', 'static', 'icons')
FONT = os.path.join(ROOT, 'node_modules', '@fontsource', 'barlow-condensed', 'files', 'barlow-condensed-latin-800-normal.woff')
BG, BLUE, WHITE = '#000000', '#8ad8ff', '#ffffff'


def wordmark(parts, cx, cy, width):
    """Text jako křivky (nezávislé na písmech v systému); parts = [(text, barva, prostrkání v em)], vycentrováno, šířka v px."""
    f = TTFont(FONT)
    gs, cmap, upm = f.getGlyphSet(), f.getBestCmap(), f['head'].unitsPerEm
    runs, total, gap = [], 0.0, 0.04 * upm
    for text, color, track in parts:
        x, glyphs = 0.0, []
        for ch in text:
            g = cmap[ord(ch)]
            pen = SVGPathPen(gs)
            gs[g].draw(pen)
            glyphs.append((pen.getCommands(), x))
            x += gs[g].width + track * upm
        w = x - track * upm
        runs.append((glyphs, color, total))
        total += w + gap
    total -= gap
    s, cap = width / total, 0.7 * upm
    out = ''
    for glyphs, color, x0 in runs:
        for d, x in glyphs:
            out += '<path d="%s" fill="%s" transform="translate(%.2f %.2f) scale(%.5f %.5f)"/>' % (d, color, cx - width / 2 + (x0 + x) * s, cy + cap * s / 2, s, -s)
    return out


def admin_body(small=False):
    return wordmark([('SUP', WHITE, 0.0), ('))', BLUE, -0.12)], 256, 256, 400)


def timing_body(small=False):
    """Stopky 512×512 se středem ciferníku (256, 286); malá verze bez dílků."""
    c = (256, 286)
    s = ['<rect x="226" y="70" width="60" height="34" fill="%s"/>' % WHITE,
         '<rect x="246" y="96" width="20" height="30" fill="%s"/>' % WHITE,
         '<g transform="rotate(45 %d %d)"><rect x="244" y="96" width="24" height="34" fill="%s"/></g>' % (c[0], c[1], WHITE),
         '<circle cx="%d" cy="%d" r="148" fill="none" stroke="%s" stroke-width="%d"/>' % (c[0], c[1], WHITE, 48 if small else 40)]
    if not small:
        s += ['<g transform="rotate(%d %d %d)"><rect x="250" y="160" width="12" height="26" fill="%s"/></g>' % (a, c[0], c[1], WHITE) for a in range(0, 360, 30)]
    r = 124 if small else 116
    a = math.radians(60 - 90)
    s.append('<path d="M%d,%d L%d,%d A%d,%d 0 0 1 %.1f,%.1f Z" fill="%s"/>' % (c[0], c[1], c[0], c[1] - r, r, r, c[0] + r * math.cos(a), c[1] + r * math.sin(a), BLUE))
    s.append('<g transform="rotate(60 %d %d)"><rect x="%d" y="176" width="%d" height="118" fill="%s"/></g>' % (c[0], c[1], 248 - (4 if small else 0), 24 if small else 16, WHITE))
    s.append('<circle cx="%d" cy="%d" r="%d" fill="%s"/>' % (c[0], c[1], 24 if small else 18, WHITE))
    return ''.join(s)


def finish_body(small=False):
    """Fotoaparát (bílé tělo, černý objektiv s bílým kroužkem) a svislá modrá cílová čára přes celý motiv."""
    return ''.join([
        '<rect x="96" y="150" width="320" height="236" fill="%s"/>' % WHITE,          # tělo
        '<rect x="196" y="112" width="120" height="50" fill="%s"/>' % WHITE,          # hledáček
        '<rect x="122" y="174" width="44" height="22" fill="%s"/>' % BG,              # okénko blesku
        '<circle cx="256" cy="270" r="90" fill="%s"/>' % BG,                           # objektiv
        '<circle cx="256" cy="270" r="62" fill="none" stroke="%s" stroke-width="%d"/>' % (WHITE, 22 if small else 16),
        '<rect x="242" y="60" width="28" height="392" fill="%s"/>' % BLUE,            # cílová čára
    ])


def svg(body, scale, bg=True):
    """Celoplošný čtverec (ostré hrany jako aplikace), motiv zmenšený na scale (maskable: bezpečná zóna)."""
    return ('<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512">'
            '%s<g transform="translate(256 256) scale(%.3f) translate(-256 -256)">%s</g></svg>' % ('<rect width="512" height="512" fill="%s"/>' % BG if bg else '', scale, body))


def render(src, size, dst):
    with tempfile.NamedTemporaryFile('w', suffix='.svg', delete=False) as f:
        f.write(src)
    try:
        subprocess.run(['rsvg-convert', '-w', str(size), '-h', str(size), f.name, '-o', dst], check=True)
    finally:
        os.unlink(f.name)


def main():
    os.makedirs(OUT, exist_ok=True)
    for name, body in (('admin', admin_body), ('timing', timing_body)):
        open(os.path.join(OUT, name + '.svg'), 'w').write(svg(body(), 0.86))
        for suffix, size, scale, small in (('32', 32, 1.0, True), ('192', 192, 0.86, False), ('512', 512, 0.86, False), ('apple-180', 180, 0.8, False),
                                           ('maskable-192', 192, 0.66, False), ('maskable-512', 512, 0.66, False)):
            render(svg(body(small), scale), size, os.path.join(OUT, '%s-%s.png' % (name, suffix)))
    # Android aplikace: klasická ikona (celoplošná) a adaptivní – popředí 108 dp s motivem v bezpečné zóně, pozadí černá barva
    res = os.path.join(ROOT, 'android', 'res')
    open(os.path.join(OUT, 'fotofinis.svg'), 'w').write(svg(finish_body(), 0.86))
    for dpi, k in (('mdpi', 1), ('hdpi', 1.5), ('xhdpi', 2), ('xxhdpi', 3), ('xxxhdpi', 4)):
        d = os.path.join(res, 'mipmap-' + dpi)
        os.makedirs(d, exist_ok=True)
        render(svg(finish_body(k < 2), 0.86), int(48 * k), os.path.join(d, 'ic_launcher.png'))
        render(svg(finish_body(k < 2), 0.74, bg=False), int(108 * k), os.path.join(d, 'ic_launcher_foreground.png'))
    os.makedirs(os.path.join(res, 'mipmap-anydpi-v26'), exist_ok=True)
    open(os.path.join(res, 'mipmap-anydpi-v26', 'ic_launcher.xml'), 'w').write(
        '<?xml version="1.0" encoding="utf-8"?>\n<adaptive-icon xmlns:android="http://schemas.android.com/apk/res/android">\n'
        '    <background android:drawable="@color/ic_launcher_bg"/>\n    <foreground android:drawable="@mipmap/ic_launcher_foreground"/>\n</adaptive-icon>\n')
    os.makedirs(os.path.join(res, 'values'), exist_ok=True)
    open(os.path.join(res, 'values', 'ic_launcher.xml'), 'w').write(
        '<?xml version="1.0" encoding="utf-8"?>\n<resources>\n    <color name="ic_launcher_bg">%s</color>\n</resources>\n' % BG)

    # favicon.ico z ikony administrace (16, 32, 48)
    from PIL import Image
    tmp = os.path.join(tempfile.gettempdir(), 'sup-fav-48.png')
    render(svg(admin_body(True), 1.0), 48, tmp)
    Image.open(tmp).convert('RGBA').save(os.path.join(ROOT, 'public', 'favicon.ico'), sizes=[(16, 16), (32, 32), (48, 48)])
    os.unlink(tmp)
    print('Ikony zapsány do', OUT)


if __name__ == '__main__':
    main()
