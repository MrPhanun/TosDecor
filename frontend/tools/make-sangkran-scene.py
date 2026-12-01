"""Draws the Khmer New Year village scene (original flat cartoon artwork) as SVG:
villagers in traditional dress playing tug-of-war (Teanh Proat) in front of a wooden Khmer stilt house,
sugar palms, a fence and five-colour flags. Also the five-colour flag bunting divider.
Run: python tools/make-sangkran-scene.py

  img/sangkran-scene.svg        full colour scene (shop banner, sign-in page)
  img/sangkran-scene-faint.svg  one-colour, very light (watermark behind the staff sidebar)
  img/flag-divider.svg          five-colour flag bunting (section headings, footer, print)
"""
import math, os

OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "public", "img")
f = lambda v: f"{v:.1f}"

COLOUR = dict(
    ol="#3b2a20", skin="#f2c49b", skin2="#e3a978", hair="#2b1d16", blush="#f28b82",
    sky1="#ffe6bf", sky2="#fff8ea", sun="#ffd36b", sand="#f3d7a0", sand2="#ebc888", line="#fffaf0",
    wood="#c98a4f", wood2="#a86a36", roof="#b4462e", roof2="#8f3322", gable="#e8b85c", post="#7a4a28",
    fence="#e2b77c", leaf="#5c9e45", leaf2="#3f7d33", trunk="#8a6142",
    rope="#d8b06a", cloth="#d9473a",
    shirts=["#9b6bc9", "#8cc56a", "#e8843c", "#f08fa0", "#4fb3a9", "#f2c84b"],
    bottoms=["#3d4785", "#7b4a9e", "#2f6f8f", "#c0392b", "#2e8b57", "#8a3b5c"],
    sash=["#d9473a", "#4a7fc4", "#f2c84b"],
    flags=["#2c6db5", "#ffffff", "#f2c230", "#d33b2c", "#f08a24"],
    shadow="rgba(59,42,32,.16)",
)
GOLD, MAROON = "#d6a24a", "#3b150f"


def mono(p):
    """every fill becomes gold, every outline maroon: a quiet one-colour watermark"""
    m = {k: ([GOLD] * len(v) if isinstance(v, list) else GOLD) for k, v in p.items()}
    m.update(ol=MAROON, blush=GOLD, shadow="none", line=MAROON)
    return m


def limb(pts, w, col, P):
    d = "M" + " L".join(f"{f(x)} {f(y)}" for x, y in pts)
    cap = 'fill="none" stroke-linecap="round" stroke-linejoin="round"'
    return (f'<path d="{d}" {cap} stroke="{P["ol"]}" stroke-width="{f(w + 5)}"/>'
            f'<path d="{d}" {cap} stroke="{col}" stroke-width="{f(w)}"/>')


def shape(d, fill, P, sw=2.5, extra=""):
    return f'<path d="{d}" fill="{fill}" stroke="{P["ol"]}" stroke-width="{sw}" stroke-linejoin="round" {extra}/>'


# ---- people ---------------------------------------------------------------------------------------
def person(x, gy, d, P, girl, shirt, bottom, sash, bob=0.0):
    """one tug-of-war player leaning back, rope held at local (30,-92); drawn facing right, mirrored when d = -1"""
    H, S = (0, -64 + bob), (-18, -112 + bob)
    head = (-24, -136 + bob)
    out = [f'<g transform="translate({f(x)} {f(gy)}) scale({d} 1)">']
    out.append(f'<ellipse cx="6" cy="0" rx="40" ry="6" fill="{P["shadow"]}"/>')
    # back arm (behind the body)
    out.append(limb([(-12, -104 + bob), (2, -99 + bob)], 10, shirt, P) + limb([(2, -99 + bob), (24, -94)], 8, P["skin2"], P))
    if girl:
        for fx in (-28, 38):
            out.append(f'<ellipse cx="{fx}" cy="-4" rx="10" ry="5" fill="{P["skin"]}" stroke="{P["ol"]}" stroke-width="2.2"/>')
        skirt = f"M-16 {f(-72+bob)} L14 {f(-66+bob)} Q26 -30 42 -9 Q6 -1 -34 -9 Q-26 -40 -16 {f(-72+bob)}Z"
        out.append(shape(skirt, bottom, P))
        out.append(f'<path d="M-30 -11 Q6 -4 40 -11" fill="none" stroke="{P["gable"]}" stroke-width="3"/>')
        out.append(f'<path d="M0 {f(-66+bob)} Q4 -36 2 -8" fill="none" stroke="{P["ol"]}" stroke-width="1.5" opacity=".5"/>')
    else:
        for hip, knee, foot in ((H, (-12, -34), (-24, -4)), (H, (20, -36), (34, -4))):
            out.append(limb([hip, knee], 15, bottom, P) + limb([knee, foot], 10, P["skin"], P))
            out.append(f'<ellipse cx="{foot[0] + 5}" cy="-3" rx="10" ry="5" fill="{P["skin"]}" stroke="{P["ol"]}" stroke-width="2.2"/>')
    # body
    out.append(limb([H, S], 27, shirt, P))
    if not girl:  # krama sash tied at the waist
        out.append(limb([(-15, -66 + bob), (13, -62 + bob)], 8, sash, P) + limb([(-14, -64 + bob), (-21, -54 + bob)], 6, sash, P))
    # head, hair, face
    hx, hy = head
    out.append(f'<circle cx="{hx}" cy="{f(hy)}" r="16" fill="{P["skin"]}" stroke="{P["ol"]}" stroke-width="2.5"/>')
    a0, a1, r = math.radians(200), math.radians(12), 17.5
    sx, sy = hx + r * math.cos(a0), hy - r * math.sin(a0)
    ex, ey = hx + r * math.cos(a1), hy - r * math.sin(a1)
    hair = f"M{f(sx)} {f(sy)} A{r} {r} 0 0 1 {f(ex)} {f(ey)} Q{f(hx + 2)} {f(hy - 4)} {f(hx - 6)} {f(hy - 2)} Q{f(hx - 12)} {f(hy + 4)} {f(sx)} {f(sy)}Z"
    if girl:
        out.append(f'<circle cx="{f(hx - 17)}" cy="{f(hy - 9)}" r="8" fill="{P["hair"]}" stroke="{P["ol"]}" stroke-width="2"/>')
    out.append(shape(hair, P["hair"], P, 2))
    if girl:
        out.append(f'<circle cx="{f(hx - 12)}" cy="{f(hy - 15)}" r="3.5" fill="{P["blush"]}" stroke="{P["ol"]}" stroke-width="1.2"/>')
    out.append(f'<circle cx="{f(hx + 9)}" cy="{f(hy - 1)}" r="2.1" fill="{P["ol"]}"/>')
    out.append(f'<circle cx="{f(hx + 8)}" cy="{f(hy + 6)}" r="3.2" fill="{P["blush"]}" opacity=".55"/>')
    out.append(f'<path d="M{f(hx + 6)} {f(hy + 9)} Q{f(hx + 11)} {f(hy + 12)} {f(hx + 14)} {f(hy + 7)}" fill="none" stroke="{P["ol"]}" stroke-width="1.8" stroke-linecap="round"/>')
    # front arm (over the body)
    out.append(limb([(-14, -106 + bob), (6, -97 + bob)], 10, shirt, P) + limb([(6, -97 + bob), (30, -92)], 8, P["skin"], P))
    out.append("</g>")
    return "".join(out)


# ---- village -------------------------------------------------------------------------------------
def sugar_palm(x, gy, top, P, scale=1.0):
    out = [shape(f"M{f(x-6*scale)} {gy} Q{f(x-2)} {f((gy+top)/2)} {f(x-3*scale)} {top} L{f(x+3*scale)} {top} Q{f(x+5)} {f((gy+top)/2)} {f(x+6*scale)} {gy}Z", P["trunk"], P, 2.2)]
    for k in range(-9, 10):
        a = math.radians(k * 17 - 90)
        L = (52 if abs(k) < 7 else 40) * scale
        tx, ty = x + L * math.cos(a), top + L * math.sin(a) * .85
        n = math.radians(k * 17)
        w = 7 * scale
        col = P["leaf"] if k % 2 else P["leaf2"]
        out.append(shape(f"M{f(x - w*math.cos(n))} {f(top - w*math.sin(n)*.3)} L{f(tx)} {f(ty)} L{f(x + w*math.cos(n))} {f(top + w*math.sin(n)*.3)}Z", col, P, 1.6))
    out.append(f'<circle cx="{x}" cy="{top}" r="{f(7*scale)}" fill="{P["leaf2"]}" stroke="{P["ol"]}" stroke-width="1.6"/>')
    return "".join(out)


def stilt_house(P):
    o = []
    for px in (238, 300, 362, 438, 500, 562):                                       # stilts
        o.append(shape(f"M{px-5} 250 H{px+5} V318 H{px-5}Z", P["post"], P, 2))
    o.append(shape("M300 250 L282 318 M300 250", P["post"], P, 4))                   # ladder rail
    o.append(shape("M296 254 L318 318", "none", P, 4))
    for k in range(5):
        y = 262 + k * 12
        o.append(shape(f"M{f(296 - (y-254)*0.27)} {y} L{f(298 + (y-254)*0.34)} {y}", "none", P, 3))
    o.append(shape("M220 240 H580 V254 H220Z", P["wood2"], P))                       # floor
    o.append(shape("M236 168 H564 V240 H236Z", P["wood"], P))                         # walls
    o.append("".join(f'<path d="M{x} 170 V238" stroke="{P["ol"]}" stroke-width="1.2" opacity=".35"/>' for x in range(252, 564, 16)))
    for wx in (262, 330, 446, 514):                                                   # shuttered windows
        o.append(shape(f"M{wx} 186 H{wx+28} V222 H{wx}Z", P["wood2"], P, 2))
        o.append(shape(f"M{wx+14} 186 V222", "none", P, 1.6))
    o.append(shape("M386 180 H414 V240 H386Z", P["post"], P, 2))                     # door
    # roof with upturned ends, and the carved front gable
    o.append(shape("M196 176 Q206 172 214 160 L262 92 H538 L586 160 Q594 172 604 176 Q588 182 572 174 L228 174 Q212 182 196 176Z", P["roof"], P))
    o.append("".join(f'<path d="M{f(262 - (y-92)*0.72)} {y} H{f(538 + (y-92)*0.72)}" stroke="{P["roof2"]}" stroke-width="2" opacity=".7"/>' for y in (110, 128, 146, 162)))
    o.append(shape("M330 174 L400 64 L470 174Z", P["gable"], P))
    o.append(shape("M350 166 L400 88 L450 166Z", P["roof"], P, 2))
    o.append(f'<circle cx="400" cy="136" r="13" fill="{P["gable"]}" stroke="{P["ol"]}" stroke-width="2"/>')
    o.append("".join(f'<path d="M400 136 L{f(400+11*math.cos(math.radians(a)))} {f(136+11*math.sin(math.radians(a)))}" stroke="{P["ol"]}" stroke-width="1.4"/>' for a in range(0, 360, 45)))
    o.append(shape("M400 64 Q396 50 404 40 Q402 52 410 56 Q404 58 400 64Z", P["gable"], P, 2))        # finial flame
    o.append(shape("M330 174 Q318 174 314 164 Q324 168 332 166Z", P["gable"], P, 2))                  # gable end curls
    o.append(shape("M470 174 Q482 174 486 164 Q476 168 468 166Z", P["gable"], P, 2))
    return "".join(o)


def bunting(x0, y0, x1, y1, sag, n, size, P, offset=0):
    """a string of five-colour triangle flags hanging between two points"""
    mx, my = (x0 + x1) / 2, (y0 + y1) / 2 + sag * 2
    out = [f'<path d="M{f(x0)} {f(y0)} Q{f(mx)} {f(my)} {f(x1)} {f(y1)}" fill="none" stroke="{P["ol"]}" stroke-width="2"/>']
    for i in range(n):
        t = (i + .5) / n
        x = (1-t)**2*x0 + 2*(1-t)*t*mx + t*t*x1
        y = (1-t)**2*y0 + 2*(1-t)*t*my + t*t*y1
        col = P["flags"][(i + offset) % len(P["flags"])]
        out.append(shape(f"M{f(x-size*.55)} {f(y)} H{f(x+size*.55)} L{f(x)} {f(y+size*1.25)}Z", col, P, 1.8))
    return "".join(out)


def scene(P, faint=False):
    W, H, GY = 800, 420, 384
    o = [f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}"' + (' opacity=".16"' if faint else "") + ">",
         "<!-- Tos Decor: Khmer New Year village, tug-of-war (Teanh Proat). Original artwork, drawn by tools/make-sangkran-scene.py -->"]
    if not faint:
        o.append(f'<defs><linearGradient id="sky" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{P["sky1"]}"/><stop offset="1" stop-color="{P["sky2"]}"/></linearGradient></defs>')
        o.append(f'<rect width="{W}" height="{H}" fill="url(#sky)"/>')
        o.append(f'<circle cx="668" cy="78" r="34" fill="{P["sun"]}" opacity=".85"/>')
        o.append(f'<path d="M0 300 Q200 286 400 296 T800 292 V{H} H0Z" fill="{P["sand2"]}"/>')
        o.append(f'<rect y="318" width="{W}" height="{H-318}" fill="{P["sand"]}"/>')
    o.append(sugar_palm(96, 318, 96, P, 1.1))
    o.append(sugar_palm(40, 318, 150, P, .8))
    o.append(sugar_palm(724, 318, 104, P, 1.05))
    o.append(sugar_palm(774, 318, 170, P, .75))
    o.append(stilt_house(P))
    for x in range(14, W, 44):                                                             # fence
        o.append(shape(f"M{x-4} 284 L{x} 278 L{x+4} 284 V330 H{x-4}Z", P["fence"], P, 1.8))
    o.append(shape(f"M0 292 H{W} V298 H0Z", P["fence"], P, 1.8))
    o.append(shape(f"M0 312 H{W} V318 H0Z", P["fence"], P, 1.8))
    o.append(bunting(-10, 24, 810, 24, 22, 22, 15, P))
    if not faint:
        o.append(f'<path d="M400 340 V{H}" stroke="{P["line"]}" stroke-width="4" stroke-dasharray="10 8"/>')
        o.append("".join(f'<ellipse cx="{x}" cy="{y}" rx="{rx}" ry="2.5" fill="{P["sand2"]}"/>' for x, y in ((90, 352), (180, 404), (560, 362), (700, 400), (300, 410)) for rx in (14,)))
    # two teams of three; girls on one side, boys on the other, like the village game
    team_l = [(176, False, 0, 0), (238, False, 1, 1), (300, False, 2, 0)]
    team_r = [(624, True, 3, 3), (562, True, 4, 4), (500, True, 5, 5)]
    for x, girl, c, b in team_l:
        o.append(person(x, GY, 1, P, girl, P["shirts"][c], P["bottoms"][b], P["sash"][c % 3], bob=(x % 3) - 1))
    for x, girl, c, b in team_r:
        o.append(person(x, GY, -1, P, girl, P["shirts"][c], P["bottoms"][b], P["sash"][c % 3], bob=(x % 3) - 1))
    ry = GY - 92
    o.append(limb([(132, ry - 2), (400, ry + 5), (668, ry - 2)], 5, P["rope"], P))
    o.append(shape(f"M400 {ry+5} L386 {ry-5} L388 {ry+15}Z", P["cloth"], P, 2))        # red cloth tied at the middle
    o.append(shape(f"M400 {ry+5} L414 {ry-5} L412 {ry+15}Z", P["cloth"], P, 2))
    o.append(shape(f"M398 {ry+5} L392 {ry+30} L400 {ry+26} L406 {ry+30} L402 {ry+5}Z", P["cloth"], P, 2))
    o.append("</svg>")
    return "".join(o)


def flag_divider(P):
    """five-colour flag bunting with a gold Rumdul flower in the middle (300 x 48)"""
    o = ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 48">',
         "<!-- Tos Decor: five-colour flag bunting divider. Original artwork, drawn by tools/make-sangkran-scene.py -->"]
    # two swags of flags that hang from the flower's sides, with knots where they tie on
    o.append(bunting(6, 12, 136, 15, 6, 6, 10, P))
    o.append(bunting(164, 15, 294, 12, 6, 6, 10, P, offset=1))
    for kx, ky in ((6, 12), (294, 12)):
        o.append(f'<circle cx="{kx}" cy="{ky}" r="2.6" fill="{P["gable"]}" stroke="{P["ol"]}" stroke-width="1.2"/>')
    # gold Rumdul flower (img/rumdul.webp), embedded so the SVG still works as a CSS background
    import base64
    with open(os.path.join(OUT, "rumdul.webp"), "rb") as fh:
        data = base64.b64encode(fh.read()).decode()
    o.append(f'<image href="data:image/webp;base64,{data}" x="133" y="1" width="34" height="32"/>')
    o.append("</svg>")
    return "".join(o)


def garland_tile(P):
    """one 120 x 26 swag of five-colour flags; repeats sideways under the shop header"""
    return ('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 26">'
            "<!-- Tos Decor: five-colour flag garland tile. Original artwork, drawn by tools/make-sangkran-scene.py -->"
            + bunting(0, 2, 120, 2, 5, 5, 11, P) + "</svg>")


if __name__ == "__main__":
    for name, svg in (("sangkran-scene.svg", scene(COLOUR)),
                      ("sangkran-scene-faint.svg", scene(mono(COLOUR), faint=True)),
                      ("flag-divider.svg", flag_divider(COLOUR)),
                      ("flag-garland.svg", garland_tile(COLOUR))):
        with open(os.path.join(OUT, name), "w", encoding="utf-8") as fh:
            fh.write(svg)
        print("wrote", name)
