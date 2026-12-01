"""Draws the seven-headed Neak (naga) with its fanned, scaled hood - the Angkor balustrade naga -
as original SVG artwork in three colourings. Run: python tools/make-naga-hood.py

  img/naga-hood.svg        carved sandstone (hero, sign-in page)
  img/naga-hood-gold.svg   flat gold with maroon cut lines (small marks, print)
  img/naga-hood-faint.svg  very light gold (watermark behind the sidebar)
"""
import math, os

OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "public", "img")
CX = 200.0
f = lambda v: f"{v:.1f}"


def rot(x, y, a):
    c, s = math.cos(a), math.sin(a)
    return x * c - y * s, x * s + y * c


def poly(pts):
    return "M" + " L".join(f"{f(x)} {f(y)}" for x, y in pts) + "Z"


# ---- geometry ---------------------------------------------------------------------------------
BASE = (CX, 318.0)                         # where the seven necks meet the body
ANGLES = [-68, -45, -22.5, 0, 22.5, 45, 68]  # fan of heads, degrees from vertical


def head_place(i):
    a = ANGLES[i]
    k = abs(a) / 68
    dist = 162 - 30 * k * k                  # outer heads sit lower, like the photo
    size = 1.0 - 0.16 * k                    # and are a little smaller
    r = math.radians(a)
    return (BASE[0] + dist * math.sin(r), BASE[1] - dist * math.cos(r)), r, size


def hood_outline():
    """the fan behind the heads: a dome with a rounded, scalloped (carved) edge, closing at the neck"""
    cx, cy, rx, ry = CX, 250.0, 180.0, 198.0
    pt = lambda d, k=1.0: (cx + rx * k * math.sin(math.radians(d)), cy - ry * k * math.cos(math.radians(d)))
    step = 7
    degs = list(range(-119, 120, step))
    d = f"M{f(CX - 66)} 392 L{f(pt(degs[0])[0])} {f(pt(degs[0])[1])}"
    for a, b in zip(degs, degs[1:]):
        c = pt((a + b) / 2, 1.075)
        e = pt(b)
        d += f" Q{f(c[0])} {f(c[1])} {f(e[0])} {f(e[1])}"
    return d + f" L{f(CX + 66)} 392Z"


def hood_inner():
    cx, cy, rx, ry = CX, 252.0, 150.0, 166.0
    pts = [(cx + rx * math.sin(math.radians(d)), cy - ry * math.cos(math.radians(d))) for d in range(-112, 113, 4)]
    return [(CX + 58, 380)] + pts[::-1] + [(CX - 58, 380)]


def neck(i):
    (hx, hy), r, s = head_place(i)
    bx, by = BASE
    nx, ny = math.cos(r), math.sin(r)        # perpendicular to the neck direction
    wb, wh = 16, 21 * s
    # bulge the neck a little for a muscular look
    mx, my = (bx + hx) / 2, (by + hy) / 2
    wm = 21 * s
    return (f"M{f(bx - nx * wb)} {f(by - ny * wb)} Q{f(mx - nx * wm * 1.15)} {f(my - ny * wm * 1.15)} {f(hx - nx * wh)} {f(hy - ny * wh)}"
            f" L{f(hx + nx * wh)} {f(hy + ny * wh)} Q{f(mx + nx * wm * 1.15)} {f(my + ny * wm * 1.15)} {f(bx + nx * wb)} {f(by + ny * wb)}Z")


def head(i, P):
    """a cobra head facing the viewer, snout pointing outward; local origin = head centre, -y = outward"""
    (hx, hy), r, s = head_place(i)
    L, W = 74 * s, 52 * s
    if i == 3:
        L, W = 82, 58
    t = f'transform="translate({f(hx)} {f(hy)}) rotate({math.degrees(r):.1f})"'
    # spade-shaped cobra head: rounded snout outward (-y), wide jowls, rounded back
    skull = (f"M0 {f(-L*.52)} C{f(W*.2)} {f(-L*.53)} {f(W*.27)} {f(-L*.42)} {f(W*.3)} {f(-L*.28)}"
             f" C{f(W*.36)} {f(-L*.1)} {f(W*.52)} {f(L*.02)} {f(W*.5)} {f(L*.2)}"
             f" C{f(W*.48)} {f(L*.38)} {f(W*.26)} {f(L*.44)} 0 {f(L*.44)}"
             f" C{f(-W*.26)} {f(L*.44)} {f(-W*.48)} {f(L*.38)} {f(-W*.5)} {f(L*.2)}"
             f" C{f(-W*.52)} {f(L*.02)} {f(-W*.36)} {f(-L*.1)} {f(-W*.3)} {f(-L*.28)}"
             f" C{f(-W*.27)} {f(-L*.42)} {f(-W*.2)} {f(-L*.53)} 0 {f(-L*.52)}Z")
    # a flame crest (Khmer kbach) fanning out behind the head
    flames = []
    for k in range(-3, 4):
        a = math.radians(k * 24)
        bx, by = rot(0, L * .3, a)
        tx, ty = rot(0, L * .62, a)
        px, py = rot(W * .13, L * .3, a)
        qx, qy = rot(-W * .13, L * .3, a)
        flames.append(f"M{f(qx)} {f(qy)} Q{f((bx+tx)/2 - W*.08)} {f((by+ty)/2)} {f(tx)} {f(ty)} Q{f((bx+tx)/2 + W*.08)} {f((by+ty)/2)} {f(px)} {f(py)}Z")
    crest = " ".join(flames)
    brows = "".join(f'<path d="M{f(sx*W*.08)} {f(-L*.12)} Q{f(sx*W*.3)} {f(-L*.3)} {f(sx*W*.44)} {f(-L*.02)}" fill="none" stroke="{P["line"]}" stroke-width="{f(1.8*s)}" stroke-linecap="round"/>' for sx in (-1, 1))
    mouth = f"M{f(-W*.24)} {f(-L*.33)} Q0 {f(-L*.24)} {f(W*.24)} {f(-L*.33)}"
    cheeks = "".join(f'<path d="M{f(sx*W*.36)} {f(L*.06)} Q{f(sx*W*.3)} {f(L*.24)} {f(sx*W*.12)} {f(L*.3)}" fill="none" stroke="{P["line"]}" stroke-width="{f(1.3*s)}" stroke-linecap="round" opacity=".8"/>' for sx in (-1, 1))
    eyes = "".join(f'<circle cx="{f(sx*W*.22)}" cy="{f(-L*.08)}" r="{f(W*.1)}" fill="{P["medal"]}" stroke="{P["line"]}" stroke-width="1.2"/>'
                   f'<circle cx="{f(sx*W*.22)}" cy="{f(-L*.08)}" r="{f(W*.05)}" fill="{P["eye"]}"/>' for sx in (-1, 1))
    nost = "".join(f'<circle cx="{f(sx*W*.08)}" cy="{f(-L*.44)}" r="{f(W*.028)}" fill="{P["line"]}"/>' for sx in (-1, 1))
    ln = f'fill="none" stroke="{P["line"]}" stroke-width="{f(1.6*s)}" stroke-linecap="round"'
    return (f'<g {t}><path d="{crest}" fill="{P["crest"]}" stroke="{P["line"]}" stroke-width="1.1"/>'
            f'<path d="{skull}" fill="{P["head"]}" stroke="{P["line"]}" stroke-width="1.6"/>'
            f'{brows}<path d="{mouth}" {ln}/>{cheeks}{eyes}{nost}</g>')


def medallion(cx, cy, R, P):
    rays = "".join(
        f'<path d="M{f(cx)} {f(cy)} L{f(cx + R*.92*math.sin(math.radians(a-7)))} {f(cy - R*.92*math.cos(math.radians(a-7)))} '
        f'L{f(cx + R*.92*math.sin(math.radians(a+7)))} {f(cy - R*.92*math.cos(math.radians(a+7)))}Z" fill="{P["line"]}" opacity=".55"/>'
        for a in range(0, 360, 22))
    return (f'<circle cx="{f(cx)}" cy="{f(cy)}" r="{f(R)}" fill="{P["medal"]}" stroke="{P["line"]}" stroke-width="2"/>{rays}'
            f'<circle cx="{f(cx)}" cy="{f(cy)}" r="{f(R*.38)}" fill="{P["medal"]}" stroke="{P["line"]}" stroke-width="1.6"/>'
            f'<circle cx="{f(cx)}" cy="{f(cy)}" r="{f(R*.14)}" fill="{P["line"]}"/>')


def body(P):
    trunk = "M134 372 C140 330 160 312 200 310 C240 312 260 330 266 372 L272 448 L128 448Z"
    bands = "".join(f'<path d="M{f(140 + k)} {f(y)} Q200 {f(y + 10)} {f(260 - k)} {f(y)}" fill="none" stroke="{P["line"]}" stroke-width="1.4" opacity=".7"/>'
                    for k, y in ((2, 390), (0, 408), (-2, 426)))
    plinth = ('<path d="M112 448 H288 L296 462 H104Z" fill="{b}" stroke="{l}" stroke-width="1.4"/>'
              '<path d="M98 462 H302 V478 H98Z" fill="{c}" stroke="{l}" stroke-width="1.4"/>'
              '<path d="M106 470 H294" stroke="{l}" stroke-width="1.2" stroke-dasharray="6 4"/>').format(b=P["body"], c=P["crest"], l=P["line"])
    return (f'<path d="{trunk}" fill="{P["body"]}" stroke="{P["line"]}" stroke-width="1.6"/>{bands}'
            + plinth)


def svg(P, note):
    hood = hood_outline()
    inner = poly(hood_inner())
    order = [0, 6, 1, 5, 2, 4, 3]            # outer heads first, the centre head on top
    defs = (f'<defs><pattern id="sc" width="14" height="12" patternUnits="userSpaceOnUse">'
            f'<path d="M0 12 A7 7 0 0 1 14 12 M-7 6 A7 7 0 0 1 7 6 M7 6 A7 7 0 0 1 21 6" fill="none" stroke="{P["line"]}" stroke-width="1.1" opacity="{P["scale_op"]}"/></pattern>'
            + (f'<linearGradient id="sg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{P["hood"]}"/><stop offset="1" stop-color="{P["hood2"]}"/></linearGradient>' if P.get("hood2") else "")
            + '</defs>')
    hood_fill = "url(#sg)" if P.get("hood2") else P["hood"]
    parts = [
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 484" opacity="{P.get("opacity", 1)}">',
        f'<!-- Tos Decor: seven-headed Neak (naga) with fanned hood, {note}. Original artwork, drawn by tools/make-naga-hood.py -->',
        defs,
        f'<path d="{hood}" fill="{hood_fill}" stroke="{P["line"]}" stroke-width="2"/>',
        f'<path d="{hood}" fill="url(#sc)"/>',
        f'<path d="{inner}" fill="none" stroke="{P["line"]}" stroke-width="1.6" opacity=".8"/>',
        body(P),
        "".join(f'<path d="{neck(i)}" fill="{P["neck"]}" stroke="{P["line"]}" stroke-width="1.5"/>' for i in order),
        "".join(head(i, P) for i in order),
        medallion(CX, 346, 25, P),
        "</svg>",
    ]
    return "".join(parts)


PALETTES = {
    "naga-hood.svg": (dict(hood="#d8a56b", hood2="#a7683b", neck="#c98d55", head="#dcae75", crest="#b77a45", body="#c48650",
                           medal="#d9a96f", line="#5a2e17", eye="#3a1b0c", scale_op=".55"), "carved sandstone"),
    "naga-hood-gold.svg": (dict(hood="#d6a24a", neck="#d6a24a", head="#e2b55e", crest="#c48f37", body="#d6a24a",
                                medal="#e2b55e", line="#3b150f", eye="#3b150f", scale_op=".5"), "gold"),
    "naga-hood-faint.svg": (dict(hood="#d6a24a", neck="#d6a24a", head="#d6a24a", crest="#d6a24a", body="#d6a24a",
                                 medal="#d6a24a", line="#3b150f", eye="#3b150f", scale_op=".6", opacity=".16"), "faint watermark"),
}

if __name__ == "__main__":
    for name, (P, note) in PALETTES.items():
        with open(os.path.join(OUT, name), "w", encoding="utf-8") as fh:
            fh.write(svg(P, note))
        print("wrote", name)
