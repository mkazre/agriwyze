"""Agriwyze drawing kit: people, animals, plants, notes and arrows as plain vector shapes in our own colours."""
import math
G, DG, INK, LIME, MINT, PALE = '#0b6b45', '#084c31', '#0e1a14', '#c8f169', '#e4f3ea', '#f5faf7'
SKY, SKY2, WATER, WATER2, DEEP = '#dff1f5', '#f3fafb', '#7cc4cf', '#4fa3b3', '#2f7f93'
SOIL, SOIL2, SOIL3, SAND, WOOD, WOOD2 = '#9a6a42', '#7c5233', '#5f3e27', '#e3c79b', '#b98352', '#94643c'
RED, ORANGE, GOLD, CREAM, GREY, WHITE = '#d9482f', '#f08a36', '#f6c445', '#fff6e0', '#8a978f', '#ffffff'
SKIN, SKIN2, GRASS, GRASS2, LEAF = '#7a4a2e', '#63391f', '#8cc152', '#6ba53a', '#3f9142'
FONT = "font-family=\"Manrope,'Segoe UI',Roboto,Arial,sans-serif\""

def esc(s): return s.replace('&', '&amp;').replace('<', '&lt;')
def p(d, fill='none', s=None, w=0, x=''): return f'<path d="{d}" fill="{fill}"' + (f' stroke="{s}" stroke-width="{w}" stroke-linecap="round" stroke-linejoin="round"' if s else '') + f' {x}/>'
def c(x, y, r, f, e=''): return f'<circle cx="{x}" cy="{y}" r="{r}" fill="{f}" {e}/>'
def el(x, y, a, b, f, e=''): return f'<ellipse cx="{x}" cy="{y}" rx="{a}" ry="{b}" fill="{f}" {e}/>'
def r(x, y, w, h, f, q=0, e=''): return f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="{q}" fill="{f}" {e}/>'
def g(body, x=0, y=0, k=1, flip=False, rot=0): return f'<g transform="translate({x} {y}) scale({-k if flip else k} {k})' + (f' rotate({rot})' if rot else '') + f'">{body}</g>'
def t(x, y, s, size=20, f=INK, b=600, a='start'): return f'<text x="{x}" y="{y}" font-size="{size}" font-weight="{b}" fill="{f}" text-anchor="{a}" {FONT}>{esc(s)}</text>'

def note(x, y, lines, n=None, w=None, fill=WHITE, a='start'):
    """A white note with a bold first line, and a numbered lime dot when it is a step."""
    w = w or max(len(l) * (10.6 if i == 0 else 8.9) for i, l in enumerate(lines)) + 34 + (34 if n else 0)
    h = 24 + 24 * len(lines)
    o = r(x, y, w, h, fill, 14, f'stroke="{G}" stroke-width="2.5"')
    tx = x + 17
    if n: o += c(x + 28, y + h / 2, 17, LIME, f'stroke="{INK}" stroke-width="2"') + t(x + 28, y + h / 2 + 7, str(n), 20, INK, 800, 'middle'); tx = x + 56
    return o + ''.join(t(tx, y + 30 + 24 * i, l, 19 if i == 0 else 17, INK if i == 0 else '#43544b', 800 if i == 0 else 500) for i, l in enumerate(lines))

def arrow(x1, y1, x2, y2, bend=0, col=INK, w=4):
    mx, my = (x1 + x2) / 2, (y1 + y2) / 2; dx, dy = x2 - x1, y2 - y1; L = math.hypot(dx, dy) or 1
    cx, cy = mx - dy / L * bend, my + dx / L * bend; an = math.atan2(y2 - cy, x2 - cx); h = 15
    pts = ' '.join(f'{x2 - h * math.cos(an + s):.1f} {y2 - h * math.sin(an + s):.1f}' for s in (.48, -.48)).split()
    return p(f'M{x1} {y1}Q{cx:.1f} {cy:.1f} {x2 - 7 * math.cos(an):.1f} {y2 - 7 * math.sin(an):.1f}', 'none', col, w) + p(f'M{x2} {y2}L{pts[0]} {pts[1]}L{pts[2]} {pts[3]}Z', col, col, 2)

def measure(x1, y1, x2, y2, s, dx=12, dy=6):
    o = p(f'M{x1} {y1}L{x2} {y2}', 'none', WHITE, 3)
    for x, y in ((x1, y1), (x2, y2)): o += p(f'M{x - 9} {y}L{x + 9} {y}' if x1 == x2 else f'M{x} {y - 9}L{x} {y + 9}', 'none', WHITE, 3)
    return o + t((x1 + x2) / 2 + dx, (y1 + y2) / 2 + dy, s, 18, WHITE, 800)

def sun(x, y, k=1): return g(''.join(p(f'M{46 * math.cos(a):.1f} {46 * math.sin(a):.1f}L{60 * math.cos(a):.1f} {60 * math.sin(a):.1f}', 'none', GOLD, 7) for a in [i * math.pi / 5 for i in range(10)]) + c(0, 0, 34, GOLD) + c(-8, -8, 20, '#ffdb77'), x, y, k)
def cloud(x, y, k=1): return g(p('M-50 18a24 24 0 0 1 8-46 34 34 0 0 1 62-6 26 26 0 0 1 30 52z', WHITE), x, y, k)
def tuft(x, y, k=1, col=GRASS2): return g(p('M0 0Q-4-16-14-22M0 0Q0-20 1-30M0 0Q5-15 15-20', 'none', col, 5), x, y, k)
def fish(x, y, k=1, flip=False, col='#5b7f86'): return g(p('M-40 0Q-10-26 30-4Q36 0 30 4Q-10 26-40 0Z', col) + p('M-36 0L-62-17Q-54 0-62 17Z', col) + p('M-14-15Q0-28 14-13Z', '#48686f') + p('M-22 3Q0 15 22 6Q0 21-22 3', '#9fc0c5') + ''.join(p(f'M{i}-11Q{i + 4} 0 {i} 11', 'none', '#48686f', 2.5) for i in (-18, -8, 2)) + c(20, -4, 4.5, WHITE) + c(21, -4, 2.4, INK), x, y, k, flip)
def tree(x, y, k=1): return g(p('M-7 0Q-3-50-22-78M7 0Q6-45 24-76M0-36L2-84', 'none', WOOD2, 11) + el(0, -104, 78, 24, LEAF) + el(-34, -118, 40, 20, GRASS2) + el(26, -122, 48, 20, '#4fa24d'), x, y, k)

def farmer(x, y, k=1, flip=False, shirt=LIME, bib=G, hat=True, arms=((-30, 40, -44, 78), (30, 40, 44, 78)), smile=True, woman=False, legs=True, skin=SKIN):
    """Stands on (x, y), about 250 high. arms: for each side the elbow and the hand, measured from the shoulder line."""
    o = ''
    if legs:
        o += p('M-15-96L-17-22M15-96L17-22', 'none', bib, 27) + p('M-32-22h30V-4Q-2 0-8 0H-40Q-42-12-32-14ZM32-22H2V-4Q2 0 8 0H40Q42-12 32-14Z', INK)
    (e1x, e1y, h1x, h1y), (e2x, e2y, h2x, h2y) = arms; sy = -166
    def arm(s, ex, ey, hx, hy): return p(f'M{s} {sy}L{ex + s * .25:.1f} {sy + ey}', 'none', shirt, 19) + p(f'M{ex + s * .25:.1f} {sy + ey}L{hx} {sy + hy}', 'none', skin, 14) + c(hx, sy + hy, 10, skin)
    back = arm(-24, e1x, e1y, h1x, h1y)
    o += back + p('M-34-164Q-34-180-16-182H16Q34-180 34-164L30-92H-30Z', shirt)
    o += p('M-22-142H22L29-88H-29Z', bib) + p('M-18-142L-20-180M18-142L20-180', 'none', bib, 8) + r(-12, -130, 24, 18, DG, 4) + c(-18, -142, 4, GOLD) + c(18, -142, 4, GOLD)
    o += r(-9, -196, 18, 18, SKIN2, 4) + el(0, -214, 27, 29, skin) + c(-27, -212, 6, skin) + c(27, -212, 6, skin)
    o += el(-10, -215, 3.4, 4.4, INK) + el(10, -215, 3.4, 4.4, INK) + p('M-15-225Q-10-229-5-226M5-226Q10-229 15-225', 'none', INK, 2.6) + p('M-2-211Q-5-205 1-204', 'none', SKIN2, 2.6)
    o += (p('M-11-199Q0-187 11-199Z', WHITE) if smile else p('M-7-195Q0-199 7-195', 'none', INK, 2.8))
    if woman: o += p('M-29-216Q-34-252 0-252Q34-252 29-216Q20-234 0-234T-29-216Z', ORANGE) + p('M-26-232Q0-244 26-232', 'none', GOLD, 5) + el(20, -254, 15, 10, ORANGE) + c(-28, -203, 4, GOLD) + c(28, -203, 4, GOLD)
    elif hat: o += el(0, -232, 47, 9, '#d8a95a') + p('M-27-234Q-25-264 0-264T27-234Z', '#e7be76') + p('M-27-238Q0-230 27-238', 'none', G, 7)
    else: o += p('M-27-214Q-30-246 0-246T27-214Q22-232 0-232T-27-214Z', INK)
    return g(o + arm(24, e2x, e2y, h2x, h2y), x, y, k, flip)

def svg(w, h, body, title=''): return f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {w} {h}" role="img"><title>{esc(title)}</title>{body}</svg>'
