"""Banners for courses, lessons and the guide, put together from the kit and the things."""
from things import *
ANIMALS = ['broilers', 'layers', 'roadrunners', 'turkeys', 'dairy', 'beef', 'goats', 'sheep', 'pigs', 'rabbits', 'fish', 'bees']
TREES = ['apples', 'avocado', 'citrus', 'mango', 'banana', 'macadamia', 'blueberry']
SOWN = ['maize', 'soybeans', 'wheat', 'groundnuts', 'sugar_beans', 'sorghum', 'cotton', 'potatoes', 'butternut', 'peas']  # straight into the field
BIG = dict(dairy=.84, beef=.84, fish=.9, butternut=.86, pigs=.95, bees=.9)
def sky(w, h, top=SKY, hill='#bfe0a0', ground=GRASS, line=.74, seed=0):
    y = h * line; o = r(0, 0, w, h, top)
    o += p(f'M0 {y - 46}Q{w * .2} {y - 100 - seed % 3 * 12} {w * .45} {y - 44}T{w * .85} {y - 58}T{w} {y - 40}V{y + 20}H0Z', hill)
    return o + p(f'M0 {y}Q{w * .5} {y - 14} {w} {y}V{h}H0Z', ground)
def water_scene(w, h):
    o = r(0, 0, w, h, SKY) + p(f'M0 {h * .36}Q{w * .3} {h * .22} {w * .6} {h * .34}T{w} {h * .3}V{h * .5}H0Z', '#bfe0a0') + r(0, h * .42, w, h * .58, WATER) + r(0, h * .62, w, h * .38, WATER2) + r(0, h * .82, w, h * .18, DEEP)
    return o + p(f'M0 {h * .42}' + 'q14-9 28 0' * (w // 28 + 1), 'none', WHITE, 4, 'opacity=".8"')
def subject(k): return ALL[k]()
# ---- props, standing on (0, 0)
def clipboard():
    return r(-52, -150, 104, 138, WOOD, 10) + r(-43, -136, 86, 118, WHITE, 4) + r(-20, -160, 40, 20, GREY, 6) + ''.join(c(-28, y, 6, LIME) + p(f'M-31 {y}l3 4 6-8', 'none', G, 3) + p(f'M-14 {y}H30', 'none', '#b9c7bf', 6) for y in (-112, -88, -64)) + c(18, -38, 15, GOLD) + t(18, -31, '$', 20, '#8a6414', 800, 'middle')
def calendar(): return r(-48, -112, 96, 92, WHITE, 8, f'stroke="{INK}" stroke-width="0"') + p('M-48-88V-104Q-48-112-40-112H40Q48-112 48-104V-88Z', RED) + ''.join(r(x, y, 13, 11, LIME if (x, y) == (-5, -58) else '#dfe8e2', 2) for x in (-37, -21, -5, 11, 27) for y in (-78, -58, -38)) + p('M-24-118V-104M24-118V-104', 'none', INK, 6)
def sack(col='#e3c79b', mark=None, d='#c9a76f'): return p('M-42-4Q-54-60-38-104H38Q54-60 42-4Q0 6-42-4Z', col) + p('M-38-104Q-46-120-30-124H30Q46-120 38-104Z', d) + p('M-36-104H36', 'none', WOOD2, 5) + (mark or p('M0-76V-30M0-64q-14-2-16-16q14 0 16 16M0-64q14-2 16-16q-14 0-16 16M0-46q-14-2-16-16q14 0 16 16M0-46q14-2 16-16q-14 0-16 16', G, G, 2))
def trough(full='#d9a94e'): return el(0, -38, 62, 13, full) + p('M-66-38H66L52-4H-52Z', GREY) + p('M-66-38H66', 'none', '#6f7d74', 7) + p('M-40-4V6M40-4V6', 'none', '#6f7d74', 9)
def bucket(f=WATER): return el(0, -56, 31, 9, f) + p('M-32-56H32L24 0H-24Z', GREY) + p('M-32-56Q0-106 32-56', 'none', INK, 4) + p('M-29-36H29', 'none', '#b9c5bd', 4)
def can(): return p('M-36-66H26V-4H-36Z', G) + p('M26-44L70-82', 'none', G, 12) + p('M62-94L84-74', 'none', DG, 9) + p('M-36-58Q-70-62-62-28Q-56-12-36-16', 'none', DG, 9) + p('M-24-66Q-6-96 14-66', 'none', DG, 8) + ''.join(p(f'M{x} {y}q-5 9 0 12q5-3 0-12z', WATER2) for x, y in [(80, -62), (92, -56), (88, -40), (100, -36), (76, -34)])
def shield(): return p('M0-126Q28-108 54-108Q58-40 0-4Q-58-40-54-108Q-28-108 0-126Z', G) + p('M0-112Q22-98 42-97Q44-44 0-18Z', DG) + p('M0-88V-40M-24-64H24', 'none', WHITE, 14)
def syringe(): return g(r(-44, -11, 74, 22, WHITE, 4, f'stroke="{INK}" stroke-width="3.5"') + r(-28, -7, 56, 14, LIME, 2) + p('M30 0H62', 'none', INK, 3.5) + p('M-44 0H-68M-70-14V14', 'none', INK, 6) + p('M-14-11V-4M2-11V-4M18-11V-4', 'none', INK, 2.5), 0, -60, 1, rot=-34)
def bug(): return p('M-16-2L-30-10M-18 6H-34M-14 14L-28 24M16-2L30-10M18 6H34M14 14L28 24', 'none', INK, 3.5) + el(0, 6, 17, 21, RED) + p('M0-14V26', 'none', INK, 3) + c(0, -16, 9, INK) + c(-7, 2, 3.4, INK) + c(7, 4, 3.4, INK) + c(-5, 15, 3, INK) + c(7, 15, 3, INK)
def lens(inner=''): return p('M34 34L74 76', 'none', WOOD2, 15) + c(0, 0, 50, '#f2fafc') + inner + c(0, 0, 48, 'none', f'stroke="{INK}" stroke-width="8"') + p('M-28-16Q-20-32-4-35', 'none', WHITE, 5)
def coins(): return ''.join(el(x, y, 21, 8, '#d9a52f') + el(x, y - 4, 21, 8, GOLD) for x, y in [(-24, -6), (-24, -16), (-24, -26), (22, -6), (22, -16), (22, -26), (22, -36), (22, -46)])
def crate(body): return body + p('M-66-48H66V0H-66Z', WOOD) + p('M-66-32H66M-66-14H66', 'none', WOOD2, 4) + p('M-66-48V0M66-48V0', 'none', WOOD2, 8)
def scale_(): return r(-46, -20, 92, 20, INK, 6) + r(-9, -52, 18, 34, GREY) + el(0, -54, 56, 9, '#b9c5bd') + c(0, -10, 0, WHITE) + r(-22, -16, 44, 12, LIME, 3)
def house(raised=False):
    u = 46 if raised else 0
    return (p('M-88-50V0M-30-50V0M30-50V0M88-50V0', 'none', WOOD2, 10) if raised else '') + r(-96, -132 - u, 192, 132 + (0 if not raised else 0), WOOD, 2) + (r(-96, -u, 192, u, 'none') if raised else '') + p(f'M-96 {-104 - u}H96M-96 {-78 - u}H96M-96 {-50 - u}H96M-96 {-24 - u}H96', 'none', WOOD2, 3) + r(-82, -112 - u, 74, 50, '#20352a', 3) + p(f'M-64 {-112 - u}V{-62 - u}M-46 {-112 - u}V{-62 - u}M-28 {-112 - u}V{-62 - u}', 'none', WOOD, 4) + r(22, -96 - u, 50, 96, DG, 3) + c(62, -46 - u, 4, GOLD) + p(f'M-118 {-126 - u}L0 {-196 - u}L118 {-126 - u}L104 {-112 - u}H-104Z', RED) + p(f'M-118 {-126 - u}L0 {-196 - u}L118 {-126 - u}', 'none', '#b23723', 9)
def raised_house():
    return p('M-88-52V0M-30-52V0M30-52V0M88-52V0', 'none', WOOD2, 10) + g(house(), 0, -48, .96) + r(-96, -54, 192, 9, WOOD2, 2) + p('M44-50L20 0M66-50L42 0M38-36H60M31-22H53M25-9H47', 'none', WOOD2, 6)
def beds():
    o = ''
    for i, y in enumerate((0, -24, -46)): w = 190 - i * 26; o += p(f'M{-w / 2} {y}Q0 {y - 26} {w / 2} {y}Q0 {y + 14} {-w / 2} {y}Z', [SOIL, '#8c5f3a', SOIL2][i]) 
    return p('M-118-58H118L150 12H-150Z', SOIL2) + ''.join(p(f'M{x0} -58L{x1} 12', 'none', SOIL, 15) for x0, x1 in [(-92, -118), (-46, -60), (0, 0), (46, 60), (92, 118)]) + ''.join(leaf(x, y, q, -120, LEAF, .5) + leaf(x, y, q, -60, GRASS2, .5) for x, y, q in [(-113, -4, 20), (-103, -30, 16), (-57, -4, 20), (-51, -32, 16), (0, -6, 20), (0, -34, 16), (57, -4, 20), (51, -32, 16), (113, -4, 20), (103, -30, 16)])
def rows():
    """Three open furrows with seed in them."""
    return p('M-100-70H100L136 10H-136Z', SOIL2) + ''.join(p(f'M{-104 - y * .42} {-y}H{104 + y * .42 - y * .9}', 'none', SOIL, 9) for y in ()) + ''.join(p(f'M{-w} {y}H{w}', 'none', SOIL, 15) + p(f'M{-w} {y + 11}H{w}', 'none', SOIL3, 7) + ''.join(el(x, y + 11, 5, 3.6, GOLD) for x in range(-w + 12, w, 24)) for y, w in [(-58, 94), (-36, 104), (-12, 114)])
def spade(): return p('M0-150V-44', 'none', WOOD, 9) + p('M-15-152H15', 'none', WOOD2, 9) + p('M-17-50H17V-16Q12 0 0 6Q-12 0-17-16Z', GREY)
def tray():
    return p('M-84-22H84L74 0H-74Z', INK) + r(-88, -30, 176, 11, '#2b3a32', 4) + ''.join(p(f'M{x}-28V-46', 'none', GRASS2, 4) + leaf(x, -44, 20, -150, LEAF, .5) + leaf(x, -44, 20, -30, GRASS2, .5) for x in (-66, -40, -14, 12, 38, 64))
def nest(): return p('M-66-20Q-60 6 0 6T66-20Q40-6 0-6T-66-20Z', WOOD) + el(0, -20, 64, 13, '#dca75a') + ''.join(el(x, -30, 15, 19, CREAM) for x in (-28, 0, 28)) + p('M-64-16Q0 12 64-16', 'none', WOOD2, 5)
def heart(): return p('M0 0Q-44-28-30-54Q-14-72 0-48Q14-72 30-54Q44-28 0 0Z', RED)
def drop(k=1): return g(p('M0-40Q-24-8-20 8Q-14 26 0 26Q14 26 20 8Q24-8 0-40Z', WATER2) + p('M-10 6Q-8 16 0 18', 'none', WHITE, 4), 0, 0, k)
def phone(body=''): return r(-46, -172, 92, 168, INK, 15) + r(-39, -160, 78, 140, PALE, 6) + c(0, -12, 4, GREY) + body
SMALL = dict(tomatoes=lambda: tomato_f(1), peppers=lambda: pepper_f(.95, RED), butternut=lambda: g(nut_f(.62), 0, -6), potatoes=tuber, apples=lambda: apple_f(0, 0, 1.5), citrus=lambda: orange_f(0, 0, 1.6), mango=lambda: mango_f(0, 0, 1.5), avocado=lambda: avo_f(0, 0, 1.4), strawberry=lambda: straw_f(.9), macadamia=lambda: mac_f(0, 0, 1.8), blueberry=lambda: berry_f(0, 0, 1.9), layers=lambda: el(0, 0, 14, 18, '#d99a62'), roadrunners=lambda: el(0, 0, 14, 18, CREAM))
def goods(k):
    """What goes to market, in a crate."""
    f = SMALL.get(k)
    if f: return crate(''.join(g(f(), x, y) for x, y in [(-42, -58), (-14, -62), (14, -60), (42, -58), (-28, -82), (2, -86), (30, -82)]))
    if k in ('maize', 'wheat', 'sorghum', 'soybeans', 'groundnuts', 'sugar_beans'): return g(sack(), -26, 0, .9) + g(sack('#efd9b4'), 34, 4, .8)
    if k == 'dairy': return ''.join(g(p('M-26-70H26Q34-50 30 0H-30Q-34-50-26-70Z', '#b9c5bd') + r(-18, -90, 36, 20, '#b9c5bd', 3) + el(0, -90, 24, 7, GREY) + p('M-30-40H30', 'none', GREY, 4), x, 0, .95) for x in (-32, 32))
    if k == 'bees': return ''.join(g(r(-24, -62, 48, 62, '#f0a52c', 9) + r(-24, -46, 48, 26, CREAM, 2) + r(-26, -76, 52, 16, WOOD2, 5) + c(0, -33, 7, GOLD), x, 0) for x in (-30, 32))
    if k == 'fish': return crate(''.join(g(fish(0, 0, .62), x, y) for x, y in [(-22, -56), (26, -58), (0, -74)]) + ''.join(r(x, y, 13, 11, '#e4f4f8', 3) for x, y in [(-58, -60), (46, -68), (-8, -52), (16, -78)]))
    if k in ('cabbage', 'leafy_greens', 'onions', 'peas', 'tobacco', 'cotton', 'banana'): return crate(g(subject(k), 0, -34, .46))
    return g(scale_(), 0, 0) + g(subject(k), 0, -58, .5)
def young(k):
    if k in ('broilers', 'layers', 'roadrunners', 'turkeys'): return ''.join(g(chick(), x, y, q) for x, y, q in [(-62, 0, 1.05), (-10, 6, 1.15), (44, 0, 1)])
    if k == 'fish': return ''.join(g(fish(0, 0, .42), x, y) for x, y in [(-50, -60), (-10, -84), (30, -56), (-20, -34), (44, -96)])
    if k == 'bees': return ''.join(g(bee(1.1), x, y) for x, y in [(-50, -60), (0, -100), (44, -50)])
    return g(subject(k), 0, 0, .5)
TINT = dict(plan='#fdf1cf', home='#dff1f5', start='#e9f6d9', feed='#fbe6cf', water='#d5edf3', care='#e4f3ea', health='#fbe2dc', sell='#f3ecd0')
def lesson(k, theme):
    w, h = 720, 320; an = k in ANIMALS; tree = k in TREES; n = list(ALL).index(k)
    o = water_scene(w, h) if k == 'fish' and theme != 'sell' else sky(w, h, TINT[theme], '#cfe6b4', GRASS, .78, n)
    gy = 284; s = BIG.get(k, 1.08) * (1.02 if an else 1.08); two = g(subject(k), 210, gy + (0 if k != 'fish' else -50), s)
    sunny = sun(640, 62, .62) if theme in ('water', 'care', 'home') else cloud(610, 70, .7)
    if theme == 'plan': o += sunny + g(subject(k), 176, gy, s * .96) + farmer(388, 296, .98, arms=((-34, 36, -50, 72), (38, 34, 62, 24)), woman=n % 2 == 0) + g(clipboard(), 548, gy + 8, 1.15)
    if theme == 'home':
        if k == 'fish': o += g(fish(0, 0, 1.3), 220, 190) + g(fish(0, 0, .9), 360, 250) + farmer(570, 152, .5, arms=((-34, 36, -50, 72), (34, 36, 50, 72))) + p('M470 150H720V320H520Z', SOIL) + p('M470 150H720V164H478Z', GRASS)
        elif k == 'bees': o += g(tree_(), 560, gy, 1.5) + g(hive(), 230, gy, 1.1) + g(hive(), 430, gy - 18, .7)
        elif an: o += sunny + g(raised_house() if k in ('goats', 'sheep', 'rabbits') else house(), 510, gy - 6, 1.1) + g(subject(k), 210, gy + 10, s)
        else: o += sunny + g(beds(), 470, gy + 4, 1.35) + two + g(spade(), 352, gy + 6, .9)
    if theme == 'start':
        o += cloud(600, 66, .7) + two
        if k == 'layers' or k == 'roadrunners': o += g(nest(), 400, gy, 1) + g(young(k), 570, gy, 1.1)
        elif an: o += g(heart(), 372, 150, .8) + g(young(k), 520, gy + (0 if k != 'fish' else 20), 1.5)
        elif tree: o += g(tree_sapling(), 440, gy, 1.2) + g(can(), 600, gy, 1.05)
        elif k in SOWN: o += g(rows(), 440, gy + 6, 1.1) + g(sack('#efd9b4'), 640, gy + 6, .9)
        else: o += g(tray(), 470, gy - 2, 1.35)
    if theme == 'feed':
        o += cloud(600, 66, .7) + two
        if k == 'bees': o += ''.join(g(flower(q), x, gy, z) for x, q, z in [(400, ORANGE, 1.1), (460, RED, 1.3), (530, GOLD, 1.2), (600, '#c86fa8', 1.4), (660, ORANGE, 1)]) + g(bee(1.5), 500, 110)
        elif k == 'fish': o += ''.join(c(x, y, 5, WOOD2) for x, y in [(440, 150), (462, 168), (486, 146), (508, 176), (530, 154), (470, 196), (500, 204)]) + g(fish(0, 0, 1), 420, 240) + farmer(640, 138, .46, arms=((-44, 20, -70, 40), (30, 38, 40, 74)), flip=False)
        elif an: o += g(trough(), 440, gy + 6, 1.15) + g(sack(), 600, gy + 4, 1.05)
        else: o += g(sack(WHITE, t(0, -48, 'N P K', 22, G, 800, 'middle'), '#dfe6e1'), 450, gy + 4, 1.15) + farmer(604, 296, .96, arms=((-46, 26, -78, 50), (34, 38, 46, 76)), woman=n % 2 == 1)
    if theme == 'water':
        o += sunny + (two if k != 'fish' else g(fish(0, 0, 1.4), 210, 200) + g(fish(0, 0, .9), 360, 250))
        o += ''.join(g(drop(q), x, y) for x, y, q in [(392, 90, .7), (452, 62, .9), (512, 96, .6)])
        o += (g(trough(WATER), 480, gy + 6, 1.25) + g(bucket(), 630, gy + 6, 1)) if an and k != 'fish' else (g(can(), 520, gy, 1.4) if not an else g(lens(g(drop(.8), 0, 4)), 560, 170, 1))
    if theme == 'care': o += sunny + two + farmer(430, 296, 1, arms=((-38, 32, -60, 60), (40, 30, 74, 30)), woman=n % 2 == 1) + g(clipboard(), 560, gy - 30, .8, rot=6) + g(calendar(), 654, gy + 4, .8)
    if theme == 'health': o += cloud(330, 64, .7) + two + g(lens(g(bug(), 0, 0, 1)), 420, 150, 1.05) + g(shield(), 590, gy - 20, 1.25) + (g(syringe(), 474, 300, .8) if an and k not in ('bees', 'fish') else '')
    if theme == 'sell': o += cloud(120, 60, .7) + p('M330 70H700L716 128H314Z', RED) + ''.join(p(f'M{330 + i * 53} 70H{356 + i * 53}L{350 + i * 53 + (i - 3) * 2} 128H{322 + i * 54 + (i - 3) * 2}Z', WHITE) for i in range(7)) + p('M334 128V284M696 128V284', 'none', WOOD2, 11) + g(subject(k), 176, gy, s * .9) + farmer(430, 300, .84, arms=((-34, 36, -50, 72), (38, 34, 62, 50)), woman=n % 2 == 0) + g(goods(k), 556, gy + 4, 1.02) + g(coins(), 654, gy + 4, .72)
    return svg(w, h, o, '')
def tree_(): return g(tree(0, 0, 1.2), 0, 0)
def tree_sapling(): return soil(120) + p('M14 2V-120', 'none', WOOD, 6) + p('M0 0V-104', 'none', WOOD2, 7) + ''.join(leaf(0, y, 38, a, LEAF if a < -90 else GRASS2, .45) for y, a in [(-56, -150), (-66, -30), (-84, -145), (-92, -38), (-104, -120), (-104, -62)])
def flower(col): return p('M0 0V-58', 'none', GRASS2, 5) + leaf(0, -16, 26, -150, LEAF, .45) + leaf(0, -24, 26, -30, GRASS2, .45) + ''.join(el(0, -76, 7, 13, col, f'transform="rotate({a} 0 -62)"') for a in range(0, 360, 60)) + c(0, -62, 8, GOLD)
def course(k):
    w, h = 960, 360; n = list(ALL).index(k); s = BIG.get(k, 1.1); gy = 322
    if k == 'fish': o = water_scene(w, h) + ''.join(g(fish(0, 0, q), x, y, 1, f) for x, y, q, f in [(470, 220, 1.7, False), (650, 290, 1.1, False), (790, 210, 1.3, True), (330, 300, .9, True), (880, 310, .8, False)]) + p('M0 150H170L240 360H0Z', SOIL) + p('M0 136H172L180 156H0Z', GRASS) + farmer(100, 140, .47, arms=((-34, 36, -50, 72), (44, 26, 76, 50)))
    else:
        o = sky(w, h, SKY, '#bfe0a0', GRASS, .8, n) + sun(890, 66, .8) + cloud(620, 70, .8) + cloud(300, 54, .6)
        if k in ANIMALS: o += g(raised_house() if k in ('goats', 'sheep', 'rabbits') else house() if k != 'bees' else tree_(), 800, gy - 34, 1)
        o += farmer(150, gy + 8, 1.1, arms=((-34, 36, -50, 72), (44, 22, 78, 2)), woman=n % 2 == 0, shirt=LIME if n % 3 else ORANGE)
        o += g(subject(k), 350, gy, s * 1.18) + g(subject(k), 550, gy + 12, s * .96) + (g(young(k), 690, gy + 14, 1.05) if k in ANIMALS else g(subject(k), 720, gy, s * 1.1) + g(subject(k), 860, gy + 12, s * .9))
    return svg(w, h, o, '')
