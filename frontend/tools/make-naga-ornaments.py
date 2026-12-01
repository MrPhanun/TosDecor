"""Generates the Khmer temple-gable naga ornament and the naga balustrade divider (original artwork) as SVG."""
import math, os
OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "public", "img")  # run: python tools/make-naga-ornaments.py
GOLD = "#d6a24a"
f = lambda v: f"{v:.1f}"


def qpt(p0, p1, p2, t):
    a = (1 - t) ** 2; b = 2 * (1 - t) * t; c = t * t
    return (a * p0[0] + b * p1[0] + c * p2[0], a * p0[1] + b * p1[1] + c * p2[1])


def qtan(p0, p1, p2, t):
    dx = 2 * (1 - t) * (p1[0] - p0[0]) + 2 * t * (p2[0] - p1[0])
    dy = 2 * (1 - t) * (p1[1] - p0[1]) + 2 * t * (p2[1] - p1[1])
    n = math.hypot(dx, dy)
    return dx / n, dy / n


def mirror(path_d_points, cx):
    return [(2 * cx - x, y) for x, y in path_d_points]


def poly(pts):
    return "M" + " L".join(f"{f(x)} {f(y)}" for x, y in pts) + "Z"


def band_with_flames(p0, p1, p2, thick, flames, fl_h, fl_w, lean, outward_sign):
    """roof edge = naga body: a curved band, with bai-raka flame points along its outer side"""
    shapes = []
    N = 40
    outer = [qpt(p0, p1, p2, i / N) for i in range(N + 1)]
    inner = []
    for i in range(N + 1):
        t = i / N
        x, y = outer[i]
        tx, ty = qtan(p0, p1, p2, t)
        nx, ny = -ty * outward_sign, tx * outward_sign      # outward normal
        inner.append((x - nx * thick, y - ny * thick))
    shapes.append(poly(outer + inner[::-1]))
    for t in flames:
        x, y = qpt(p0, p1, p2, t)
        tx, ty = qtan(p0, p1, p2, t)
        ox, oy = -ty * outward_sign, tx * outward_sign
        # flames lean up the roof, toward the ridge (against the tangent, which runs ridge -> eave)
        a = (x - tx * fl_w / 2 - ox, y - ty * fl_w / 2 - oy)
        b = (x + tx * fl_w / 2 - ox, y + ty * fl_w / 2 - oy)
        tip = (x + ox * fl_h - tx * lean, y + oy * fl_h - ty * lean)
        c1 = (x + ox * fl_h * .45 + tx * fl_w * .25, y + oy * fl_h * .45 + ty * fl_w * .25)
        c2 = (x + ox * fl_h * .6 - tx * fl_w * .55, y + oy * fl_h * .6 - ty * fl_w * .55)
        shapes.append(f"M{f(b[0])} {f(b[1])} Q{f(c1[0])} {f(c1[1])} {f(tip[0])} {f(tip[1])} Q{f(c2[0])} {f(c2[1])} {f(a[0])} {f(a[1])}Z")
    return shapes


def naga_head(x, y, s, flip=False):
    """an upturned naga head at an eave end (hang hong): body curls down-out then rises into a head
    with an open jaw and three crest flames. Drawn for the LEFT side; flip mirrors it."""
    d = ("M0 0 C-6 5 -11 2 -15 -5"                                   # back of the neck
         " L-13 -19 L-20 -10 L-23 -27 L-28 -12 L-35 -26 L-36 -12"   # crest flames streaming back
         " C-42 -13 -48 -12 -54 -14 C-58 -15 -61 -20 -58 -24 C-57 -19 -53 -18 -50 -18"  # snout, curled upper lip
         " C-54 -16 -55 -12 -52 -9 L-41 -5"                           # upper jaw back to the mouth corner
         " L-55 1 C-53 6 -47 7 -42 5"                                 # open lower jaw
         " C-36 10 -36 18 -28 22 C-18 28 -4 26 4 18 C8 14 10 10 10 7Z")  # throat and belly curl into the roof band
    eye = "M-35 -15 a2.4 2.4 0 1 0 0.1 0Z M-31 -9 a1 1 0 1 0 .1 0Z"
    sx = -s if flip else s
    return f'<g transform="translate({f(x)} {f(y)}) scale({f(sx)} {f(s)})"><path d="{d} {eye}" fill-rule="evenodd"/></g>'


def gable():
    W, H, cx = 400, 300, 200
    parts = []
    p0, p1, p2 = (cx, 48), (128, 118), (58, 220)
    left = band_with_flames(p0, p1, p2, 12, [0.10 + i * 0.075 for i in range(11)], 17, 11, 7, 1)
    parts += left
    # mirror right side
    rp0, rp1, rp2 = (cx, 48), (2 * cx - 128, 118), (2 * cx - 58, 220)
    parts += band_with_flames(rp0, rp1, rp2, 12, [0.10 + i * 0.075 for i in range(11)], 17, 11, 7, -1)
    body = "".join(f'<path d="{d}"/>' for d in parts)
    # chovea: the tall hooked horn at the ridge
    horn = f'<path d="M{cx-9} 54 C{cx-12} 34 {cx-6} 16 {cx+6} 0 C{cx+3} 14 {cx+6} 24 {cx+11} 30 L{cx+4} 30 C{cx+6} 38 {cx+9} 46 {cx+9} 54Z"/>'
    heads = naga_head(58, 220, 1.0) + naga_head(2 * cx - 58, 220, 1.0, flip=True)
    # tympanum: inner gable line, lotus-bud kbach, beams and the lower eaves
    inner = (f'<path d="M{cx} 82 Q138 140 86 214 L96 214 Q146 146 {cx} 94 Q{2*cx-146} 146 {2*cx-96} 214 L{2*cx-86} 214 Q{2*cx-138} 140 {cx} 82Z"/>')
    lotus = (f'<path d="M{cx} 104 C{cx+18} 124 {cx+22} 150 {cx} 176 C{cx-22} 150 {cx-18} 124 {cx} 104Z'
             f' M{cx} 120 C{cx+9} 134 {cx+10} 150 {cx} 164 C{cx-10} 150 {cx-9} 134 {cx} 120Z" fill-rule="evenodd"/>'
             f'<path d="M{cx-34} 186 C{cx-20} 168 {cx-10} 176 {cx} 190 C{cx+10} 176 {cx+20} 168 {cx+34} 186 C{cx+18} 182 {cx+8} 190 {cx} 198 C{cx-8} 190 {cx-18} 182 {cx-34} 186Z"/>')
    kbach = ''.join(f'<circle cx="{cx + dx}" cy="200" r="3.2"/>' for dx in (-56, -44, 44, 56))
    beam = f'<rect x="70" y="226" width="{W-140}" height="9" rx="2"/><rect x="58" y="240" width="{W-116}" height="4" rx="2"/>'
    teeth = ''.join(f'<path d="M{x} 244 l5 9 l5 -9Z"/>' for x in range(64, W - 64, 14))
    # lower eaves (second roof tier) with small naga heads
    lp0, lp1, lp2 = (70, 254), (40, 266), (16, 288)
    eaves = band_with_flames(lp0, lp1, lp2, 8, [0.2, 0.45, 0.7], 11, 8, 4, 1)
    eaves += band_with_flames((W - 70, 254), (W - 40, 266), (W - 16, 288), 8, [0.2, 0.45, 0.7], 11, 8, 4, -1)
    eaves_svg = "".join(f'<path d="{d}"/>' for d in eaves) + naga_head(16, 288, .6) + naga_head(W - 16, 288, .6, flip=True)
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="-30 -4 460 310" fill="{GOLD}">'
            f'<!-- Tos Decor: Khmer temple gable with naga (dragon) roof edges, chovea horn and lotus kbach. Original artwork. -->'
            f'{body}{horn}{heads}{inner}{lotus}{kbach}{beam}{teeth}{eaves_svg}</svg>')


def naga_fan(bx, by, s, heads=7, flip=False):
    """multi-headed naga fan (balustrade end) with a flame halo"""
    out = []
    spread = 64
    for i in range(heads):
        a = math.radians(-spread + i * (2 * spread / (heads - 1)))
        r = 15
        hx, hy = math.sin(a) * r, -math.cos(a) * r
        deg = math.degrees(a)
        out.append(f'<path transform="translate({f(hx)} {f(hy)}) rotate({f(deg)})" d="M-2.4 5 C-7 0 -6.5 -8 0 -14 C6.5 -8 7 0 2.4 5Z M-1.1 -7 a1.2 1.2 0 1 0 0.1 0Z" fill-rule="evenodd"/>')
        out.append(f'<path d="M0 6 L{f(hx - math.cos(a) * 2)} {f(hy - math.sin(a) * 2 + 4)} L{f(hx + math.cos(a) * 2)} {f(hy + math.sin(a) * 2 + 4)}Z"/>')
    # halo: arc band with small flames
    halo = []
    R1, R2 = 27, 30
    a0, a1 = math.radians(-78), math.radians(78)
    N = 24
    outer = [(math.sin(a0 + (a1 - a0) * k / N) * R2, -math.cos(a0 + (a1 - a0) * k / N) * R2) for k in range(N + 1)]
    inner = [(math.sin(a0 + (a1 - a0) * k / N) * R1, -math.cos(a0 + (a1 - a0) * k / N) * R1) for k in range(N + 1)]
    halo.append(poly(outer + inner[::-1]))
    for k in range(1, 8):
        a = a0 + (a1 - a0) * k / 8
        bx1, by1 = math.sin(a - .06) * R2, -math.cos(a - .06) * R2
        bx2, by2 = math.sin(a + .06) * R2, -math.cos(a + .06) * R2
        tx, ty = math.sin(a - .05) * (R2 + 7), -math.cos(a - .05) * (R2 + 7)
        halo.append(f"M{f(bx1)} {f(by1)} Q{f(tx * .97)} {f(ty * .97)} {f(tx)} {f(ty)} L{f(bx2)} {f(by2)}Z")
    out += [f'<path d="{d}"/>' for d in halo]
    out.append('<ellipse cx="0" cy="8" rx="9" ry="5"/>')
    sx = -s if flip else s
    return f'<g transform="translate({f(bx)} {f(by)}) scale({f(sx)} {f(s)})">{"".join(out)}</g>'


def divider():
    W, H, cx = 360, 60, 180
    parts = []
    # naga bodies: wavy tubes from each fan to the central lotus
    for side in (1, -1):
        x0, x1 = (52, 150) if side == 1 else (W - 52, W - 150)
        N = 40
        top, bot = [], []
        for i in range(N + 1):
            t = i / N
            x = x0 + (x1 - x0) * t
            y = 44 - math.sin(t * math.pi * 2) * 4 * (1 - t * .5)
            w = 5.2 - t * 2.6
            top.append((x, y - w)); bot.append((x, y + w))
        parts.append(f'<path d="{poly(top + bot[::-1])}"/>')
        # scale bands
        for i in range(2, N - 4, 5):
            t = i / N
            x = x0 + (x1 - x0) * t
            y = 44 - math.sin(t * math.pi * 2) * 4 * (1 - t * .5)
            parts.append(f'<rect x="{f(x - .8)}" y="{f(y - 5)}" width="1.6" height="10" rx=".8" fill="#3b150f" opacity=".35"/>')
    lotus = (f'<path d="M{cx} 26 C{cx+9} 34 {cx+10} 44 {cx} 52 C{cx-10} 44 {cx-9} 34 {cx} 26Z"/>'
             f'<path d="M{cx-22} 46 C{cx-14} 36 {cx-6} 40 {cx} 50 C{cx+6} 40 {cx+14} 36 {cx+22} 46 C{cx+12} 44 {cx+5} 50 {cx} 56 C{cx-5} 50 {cx-12} 44 {cx-22} 46Z"/>'
             f'<circle cx="{cx-30}" cy="46" r="2.4"/><circle cx="{cx+30}" cy="46" r="2.4"/>')
    fans = naga_fan(40, 40, .82, heads=5) + naga_fan(W - 40, 40, .82, heads=5, flip=True)
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}" fill="{GOLD}">'
            f'<!-- Tos Decor: naga balustrade divider — two seven-headed nagas meeting at a lotus. Original artwork. -->'
            f'{"".join(parts)}{lotus}{fans}</svg>')


def fan_icon():
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="-40 -42 80 60" fill="{GOLD}">'
            f'<!-- Tos Decor: seven-headed naga fan. Original artwork. -->{naga_fan(0, 6, 1)}</svg>')


open(os.path.join(OUT, 'naga-gable.svg'), 'w', encoding='utf-8').write(gable())
open(os.path.join(OUT, 'naga-divider.svg'), 'w', encoding='utf-8').write(divider())
open(os.path.join(OUT, 'naga-fan.svg'), 'w', encoding='utf-8').write(fan_icon())
print('written')

# faint copy for backgrounds behind text (sidebar)
open(os.path.join(OUT, 'naga-gable-faint.svg'), 'w', encoding='utf-8').write(gable().replace(f'fill="{GOLD}">', f'fill="{GOLD}" fill-opacity=".16">', 1))
print('faint written')
