"""Every animal and crop on the platform. Each stands on (0, 0) and is about 200 high, unless it says otherwise."""
from kit import *
import math
DARK = '#2c2a26'
def eye(x, y, k=1): return c(x, y, 5 * k, WHITE) + c(x + 1.2 * k, y, 3 * k, INK)
def leaf(x, y, L, a, col=LEAF, w=.34, vein=None):
    """A leaf of length L from (x, y) at angle a in degrees."""
    return f'<g transform="translate({x} {y}) rotate({a})">' + p(f'M0 0Q{L * .4} {-L * w} {L} 0Q{L * .4} {L * w} 0 0Z', col) + p(f'M{L * .08} 0H{L * .85}', 'none', vein or GRASS, 2.5) + '</g>'
def soil(w=180, h=16): return el(0, 2, w / 2, h / 2, SOIL2) + el(0, 0, w / 2 - 6, h / 2 - 3, SOIL)

# ---- birds
def hen(col='#b5562b', d='#8f3f1d', comb=RED, cock=False):
    o = p('M-18-34V-6M10-34V-6M-26-4H-8M2-4H20', 'none', GOLD, 7)
    o += p('M-58-96Q-92-134-76-158Q-52-150-40-112Z', d) + (p('M-60-104Q-118-150-92-196Q-66-184-40-124ZM-66-98Q-128-118-126-166Q-96-160-50-112Z', '#2b4a3c') if cock else '')
    o += p('M-64-92Q-54-28 4-28Q62-30 58-98Q56-130 50-150Q40-172 20-160Q12-122-20-118Q-52-116-64-92Z', col) + p('M-44-84Q-34-48 4-54Q24-60 20-84Q-10-96-44-84Z', d) + p('M-30-74Q-20-62-6-66M-14-80Q-4-70 8-74', 'none', col, 4)
    o += c(36, -152, 20, col) + p('M52-154L72-146L52-140Z', GOLD) + p('M22-168Q20-190 32-178Q36-196 44-178Q56-188 52-166Z', comb) + el(50, -132, 6, 10, comb) + eye(42, -156)
    return o
def layer(): return hen('#c9692f', '#a44d1e')
def broiler(): return hen('#fbfaf5', '#dfe3da')
def rooster(): return hen('#c0452a', '#e09a35', RED, True)
def chick(): return p('M-7-16V-3M7-16V-3', 'none', ORANGE, 4) + el(0, -28, 22, 20, GOLD) + c(12, -48, 15, GOLD) + p('M25-50L36-46L25-42Z', ORANGE) + eye(16, -51, .7) + p('M-12-32Q-4-20 8-28', 'none', '#dda52c', 4)
def turkey():
    o = ''.join(f'<g transform="translate(-16 -84) rotate({a})">' + p('M0 0Q-17-60 0-100Q17-60 0 0Z', '#5a3a26' if i % 2 else '#74492d') + el(0, -88, 9, 9, CREAM) + '</g>' for i, a in enumerate(range(-96, 50, 18)))
    return o + p('M-10-34V-5M16-34V-5M-18-4H0M8-4H26', 'none', ORANGE, 7) + el(6, -74, 50, 46, '#3f2a1d') + p('M-22-74Q-6-44 26-56', 'none', '#74492d', 7) + p('M34-98Q40-132 46-150', 'none', '#d98f86', 17) + c(48, -156, 15, '#8fb4c4') + p('M61-157L78-150L61-145Z', GOLD) + p('M60-146Q72-128 62-116Q54-128 60-146Z', RED) + eye(51, -160, .9)
# ---- livestock
def legs(xs, h, col, hoof=DARK, w=18): return ''.join(p(f'M{x}-{h}V-9', 'none', col, w) + r(x - w / 2 - 1, -12, w + 2, 12, hoof, 3) for x in xs)
def cow(body=WHITE, patch=DARK, horn=False, hump=False, udder=True):
    o = legs((-62, 40), 70, '#d9d9d2' if body == WHITE else patch) + p('M-92-128Q-112-100-104-62', 'none', body if body != WHITE else '#d9d9d2', 7) + el(-104, -56, 7, 12, patch)
    o += p('M-96-120Q-98-150-70-152H44Q70-152 72-120V-92Q70-62 40-62H-66Q-94-62-96-92Z', body) + (p('M8-150Q20-184 46-150Z', body) if hump else '')
    o += (p('M-84-146Q-44-158-36-130Q-44-102-74-108Q-94-116-84-146ZM-4-152H32Q38-124 14-116Q-10-124-4-152ZM-24-78Q-2-94 14-76Q10-62-14-62Q-30-62-24-78Z', patch) if body == WHITE else '')
    o += legs((-42, 58), 66, body) + (p('M-36-64Q-34-42-14-42Q4-44 4-64Z', '#f0a9a0') + p('M-24-44V-36M-8-44V-36', 'none', '#f0a9a0', 6) if udder else '')
    o += p('M58-146Q72-186 96-186Q126-184 124-154Q124-132 132-122Q134-104 112-104Q92-106 84-122Q66-126 58-146Z', body) + el(118, -113, 18, 12, '#f0b9ae') + c(113, -114, 2.6, DARK) + c(124, -114, 2.6, DARK)
    o += p('M76-176Q52-186 50-172Q56-158 78-162Z', patch if body == WHITE else body) + (p('M82-184Q76-210 92-218M108-184Q118-206 134-206', 'none', CREAM, 8) if horn else p('M84-184Q82-198 90-200M104-185Q110-198 116-196', 'none', CREAM, 7)) + eye(104, -158)
    return o
def bull(): return cow('#9c4f2c', '#7a3a1e', True, True, False)
def goat():
    o = legs((-44, 24), 58, '#d8cdbd') + p('M-64-106Q-82-128-74-134Q-60-128-54-114Z', '#8a5230') + p('M-66-92Q-66-118-44-118H26Q48-118 48-92Q48-56 22-54H-42Q-66-56-66-92Z', WHITE) + legs((-30, 38), 54, WHITE)
    return o + p('M26-112Q40-146 54-158Q84-166 92-140L100-128Q100-114 84-116L70-118Q56-98 40-92Z', '#8a5230') + p('M62-154Q40-152 36-128Q50-126 66-146Z', '#6d3e22') + p('M60-158Q48-188 28-184M72-160Q64-190 46-196', 'none', '#cbb38c', 8) + p('M88-116Q88-98 82-94Q78-102 80-116Z', '#6d3e22') + eye(78, -144)
def sheep():
    o = legs((-40, 22), 46, DARK, DARK, 13) + ''.join(c(x, y, q, '#f3efe4') for x, y, q in [(-50, -84, 28), (-24, -106, 30), (10, -108, 30), (36, -86, 28), (-40, -58, 24), (-6, -54, 27), (26, -58, 24), (-8, -82, 34)]) + legs((-26, 34), 42, DARK, DARK, 13)
    return o + p('M36-118Q50-136 72-130Q92-124 96-98Q96-84 82-84Q58-86 46-100Z', DARK) + p('M50-122Q30-122 26-106Q40-100 56-108Z', DARK) + c(50, -126, 15, '#f3efe4') + c(64, -132, 10, '#f3efe4') + eye(76, -110)
def pig(col='#f2a9a4', d='#dd857f'):
    return legs((-54, 26), 44, d, d, 20) + p('M-84-92Q-106-104-98-118Q-88-124-88-110', 'none', d, 6) + p('M-88-84Q-88-124-50-126H30Q66-124 66-84Q66-40 30-38H-54Q-88-40-88-84Z', col) + legs((-34, 42), 40, col, d, 20) + el(66, -94, 34, 34, col) + p('M44-118Q40-146 62-138Q70-128 66-118Z', d) + el(96, -88, 13, 17, d) + c(93, -90, 2.8, DARK) + c(100, -90, 2.8, DARK) + eye(76, -104) + p('M78-72Q86-66 92-70', 'none', d, 4)
def piglet(): return g(pig(), 0, 0, .45)
def rabbit():
    return c(-54, -34, 15, WHITE) + p('M-56-36Q-58-92-8-96Q34-96 36-50Q36-6 4-4H-38Q-56-10-56-36Z', '#b99a7a') + el(-26, -28, 27, 25, '#a5866a') + el(20, -6, 18, 7, '#a5866a') + el(-24, -5, 24, 7, '#a5866a') + p('M22-108Q4-160 20-178Q36-164 36-112Z', '#b99a7a') + p('M40-108Q40-160 58-172Q68-150 52-106Z', '#a5866a') + p('M26-116Q18-152 23-164Q32-150 32-116Z', '#f0c3b6') + el(40, -90, 27, 25, '#b99a7a') + eye(48, -96) + el(66, -86, 4, 3.4, '#d9776c') + p('M62-80L82-84M62-78L82-74', 'none', WHITE, 2)
def tilapia(): return g(fish(0, 0, 1.9), 0, -60)
def bee(k=1): return g(el(-4, -14, 12, 17, '#e4f4f8', 'opacity=".9" transform="rotate(-24 -4 -14)"') + el(10, -15, 11, 16, '#e4f4f8', 'opacity=".9" transform="rotate(20 10 -15)"') + el(0, 0, 21, 14, GOLD) + p('M-7-13V13M4-14V14', 'none', INK, 6) + c(21, -1, 9, INK) + c(24, -3, 2.2, WHITE), 0, 0, k)
def hive():
    return p('M-66-150L-84 0M66-150L84 0', 'none', WOOD2, 11) + p('M-82-128H82L66-56H-66Z', '#e2a94a') + p('M-78-108H78M-73-84H73', 'none', '#c98d32', 4) + p('M-94-146H94V-126H-94Z', GREY) + p('M-94-146L-80-158H80L94-146Z', '#a9b5ad') + r(-20, -70, 40, 10, INK, 5) + g(bee(.9), -36, -172) + g(bee(.75), 60, -186, 1, True) + g(bee(.7), 30, -30)
# ---- field crops
def maize():
    o = soil(90) + p('M0 0Q4-100 0-190', 'none', GRASS2, 11)
    for y, a, L in [(-40, -32, 84), (-52, 212, 84), (-92, -40, 90), (-104, 220, 90), (-142, -52, 74), (-150, 232, 74)]: o += leaf(0, y, L, a, LEAF if a > 0 else '#57a845', .16)
    return o + g(p('M0 0Q-15-26 0-62Q15-26 0 0Z', GOLD) + ''.join(p(f'M-7 {y}H7', 'none', '#dda52c', 2) for y in range(-44, -10, 8)) + p('M0 4Q-22-14-12-46Q-6-20 0 4Q10-16 13-38Q20-12 0 4Z', GRASS), 10, -78, 1, rot=18) + p('M0-188L-18-216M0-190V-224M0-188L18-216M0-196L-10-222M0-196L10-222', 'none', '#d9b04d', 4)
def soy():
    o = soil(110) + p('M0 0V-112M0-40L-34-74M0-52L36-88', 'none', GRASS2, 7)
    for x, y in [(-38, -80), (40, -96), (0, -122), (-20, -46), (24, -52)]: o += leaf(x, y, 40, -90, LEAF, .55) + leaf(x, y, 36, -20, '#57a845', .55) + leaf(x, y, 36, 200, GRASS2, .55)
    return o + ''.join(g(p('M0 0Q14-4 34 4Q22 14 0 8Z', '#b8c95a') + c(10, 4, 3, '#9fb043') + c(20, 5, 3, '#9fb043'), x, y, 1, f, 60) for x, y, f in [(4, -30, False), (-4, -38, True), (8, -66, False), (-8, -78, True)])
def wheat(col=GOLD, n=7):
    o = soil(120)
    for i in range(n):
        x = (i - n // 2) * 15; b = (i - n // 2) * 5; o += p(f'M{x * .5} 0Q{x}-80 {x + b}-130', 'none', '#cda63d', 4)
        o += g(''.join(el(s * 6, -y, 5, 9, col, f'transform="rotate({s * 26} {s * 6} {-y})"') for y in range(0, 50, 10) for s in (-1, 1)) + el(0, -54, 5, 9, col) + p('M0-60V-82M-6-50L-15-76M6-50L15-76', 'none', '#cda63d', 2), x + b, -128, 1, rot=b * 1.4)
    return o
def groundnut():
    o = r(-86, 0, 172, 62, SOIL, 10) + p('M0 2V-36M0-10L-40-40M0-10L42-42', 'none', GRASS2, 7)
    for x, y in [(-44, -44), (46, -46), (0, -44), (-20, -26), (22, -28)]: o += ''.join(leaf(x, y, 30, a, LEAF if a % 2 else '#57a845', .5) for a in (-120, -61, -160, -20))
    nut = p('M-14-8Q-4-15 2-8Q10-16 18-8Q26 2 18 9Q8 15 2 8Q-6 15-14 8Q-22 0-14-8Z', '#e0b67a') + p('M-10-3Q-4-6 0-3M6-3Q12-6 16-2M-8 4H0M8 5H15', 'none', '#b98852', 2)
    return o + p('M-26-4L-40 24M-8-2L-12 34M12-2L16 30M30-4L46 22', 'none', GRASS2, 3) + ''.join(g(nut, x, y, 1, rot=a) for x, y, a in [(-42, 30, 60), (-13, 44, 90), (18, 40, 80), (48, 28, 120)])
def bean(pod='#7fb24a'):
    o = soil(90) + p('M0 0Q-8-70 4-140M0-50L-32-70M2-84L34-106', 'none', GRASS2, 6)
    for x, y in [(-36, -74), (38, -112), (4, -146), (18, -50)]: o += leaf(x, y, 42, -90, LEAF, .5) + leaf(x, y, 38, -22, '#57a845', .5) + leaf(x, y, 38, 202, GRASS2, .5)
    return o + ''.join(p(f'M{x} {y}Q{x + b} {y + 30} {x + b * .4} {y + 58}', 'none', pod, 9) for x, y, b in [(-14, -58, -14), (14, -72, 16), (4, -104, -12), (26, -98, 12)])
def pea():
    o = soil(130) + p('M-56 0V-190M56 0V-190M-56-170H56M-56-118H56M-56-66H56', 'none', WOOD, 6) + p('M0 0Q-34-50 0-90T0-176', 'none', GRASS2, 6) + p('M-22 0Q-50-60-24-110M24 0Q50-60 24-120', 'none', GRASS2, 5)
    for x, y in [(-24, -40), (20, -62), (-14, -92), (22, -126), (-4, -164), (-38, -86), (40, -84)]: o += leaf(x, y, 28, -40, LEAF, .55) + leaf(x, y, 28, 220, '#57a845', .55)
    pod = p('M-26 0Q0-17 26-2Q0 16-26 0Z', '#8cc152') + ''.join(c(x, 0, 5.4, '#b7dd7a') for x in (-11, 0, 11))
    return o + ''.join(g(pod, x, y, .9, rot=a) for x, y, a in [(-28, -60, 70), (26, -94, 110), (0, -118, 80), (-30, -126, 100)]) + ''.join(c(x, y, 6, WHITE) + c(x + 5, y + 3, 4.5, '#f1d9ef') for x, y in [(14, -150), (-16, -146), (34, -52)])
def sorghum():
    o = soil(110)
    for x, h, q in [(-26, 150, -4), (0, 172, 0), (28, 144, 5)]:
        o += p(f'M{x * .6} 0Q{x}-{h * .6} {x}-{h}', 'none', GRASS2, 8) + leaf(x * .8, -h * .35, 64, -34, LEAF, .15) + leaf(x * .8, -h * .5, 64, 214, '#57a845', .15)
        o += g(p('M0 8Q-24-14-12-52Q0-72 12-52Q24-14 0 8Z', '#a5442b') + ''.join(c(a, b, 4, '#c9633f') for a, b in [(-7, -8), (5, -4), (0, -20), (-9, -28), (8, -26), (-3, -40), (6, -44), (0, -54)]), x, -h, 1, rot=q)
    return o
def tobacco():
    o = soil(100) + p('M0 0V-176', 'none', GRASS2, 10)
    for y, L in [(-22, 92), (-54, 92), (-88, 80), (-120, 62), (-146, 44)]: o += leaf(0, y, L, -20, '#6bab43', .3, '#a9d37f') + leaf(0, y - 8, L, 200, '#5b9c3a', .3, '#a9d37f')
    return o + ''.join(p(f'M0-174L{x}-{y}', 'none', GRASS2, 3) + c(x, -y, 7, '#f3b6c6') for x, y in [(-16, 198), (0, 206), (16, 198)])
def cotton():
    o = soil(110) + p('M0 0V-150M0-46L-44-84M0-60L46-96M0-96L-30-132M0-106L32-142', 'none', '#7c5a33', 7)
    for x, y, a in [(-20, -62, 190), (22, -76, -10), (-12, -110, 200), (14, -122, -20), (0, -34, 20), (0, -30, 160)]: o += leaf(x, y, 38, a, LEAF, .5)
    boll = p('M-15 4Q-7 14 0 8Q7 14 15 4L8-4H-8Z', '#8a6237') + c(-9, -6, 11, WHITE) + c(9, -6, 11, WHITE) + c(0, -15, 11, WHITE) + c(0, -3, 9, '#f0f1ee')
    return o + ''.join(g(boll, x, y) for x, y in [(-48, -90), (50, -102), (-32, -140), (34, -150), (0, -162)])
# ---- vegetables
def tomato_f(k=1, col=RED): return g(c(0, 0, 19, col) + c(-6, -6, 6, '#f08a73' if col == RED else '#cfe08a') + p('M0-15L-10-21M0-15L10-21M0-15V-25M0-15L-13-14M0-15L13-14', 'none', LEAF, 4), 0, 0, k)
def tomato():
    o = soil(100) + p('M30 4V-196', 'none', WOOD, 8) + p('M0 0Q-6-90 10-180', 'none', GRASS2, 8) + p('M2-60H30M6-120H30', 'none', CREAM, 3)
    for x, y, a in [(0, -40, 205), (0, -52, -28), (2, -84, 200), (4, -100, -24), (4, -132, 205), (8, -146, -34), (10, -178, -110), (10, -178, -60)]: o += leaf(x, y, 54, a, LEAF if a > 0 else '#57a845', .42)
    return o + ''.join(g(tomato_f(.9, q), x, y) for x, y, q in [(-26, -66, RED), (-8, -50, RED), (34, -84, RED), (-24, -114, '#f08a36'), (38, -130, '#9cc25a')])
def onion():
    o = r(-80, 0, 160, 44, SOIL, 10)
    for x, q in [(-44, '#b8567b'), (8, '#d9a04a'), (54, '#b8567b')]: o += p(f'M{x}-34Q{x - 18}-90 {x - 28}-120M{x}-34Q{x}-96 {x + 2}-136M{x}-34Q{x + 18}-88 {x + 26}-116', 'none', '#57a845', 8) + p(f'M{x}-46Q{x - 30}-26 {x - 22} 2Q{x} 20 {x + 22} 2Q{x + 30}-26 {x}-46Z', q) + p(f'M{x - 9}-30Q{x - 16}-8 {x - 8} 6M{x + 9}-30Q{x + 16}-8 {x + 8} 6', 'none', WHITE, 2, 'opacity=".5"') + p(f'M{x - 6} 12L{x - 9} 24M{x} 13V27M{x + 6} 12L{x + 9} 24', 'none', CREAM, 2)
    return o
def cabbage():
    return soil(150) + ''.join(f'<g transform="translate(0 -46) rotate({a})">' + p('M0 0Q-46-38-24-86Q0-104 24-86Q46-38 0 0Z', '#5fae5a' if i % 2 else '#7cc06b') + p('M0-4V-82M0-36L-20-62M0-36L20-62', 'none', '#c5e5b0', 3) + '</g>' for i, a in enumerate((-96, 96, -62, 62, -30, 30))) + c(0, -62, 42, '#a8d98a') + p('M-34-80Q0-112 34-80M-40-56Q-6-88 18-22M36-52Q12-76-10-22', 'none', '#7cc06b', 4)
def greens():
    o = soil(120)
    for a, L in [(-168, 74), (-12, 74), (-146, 96), (-34, 96), (-118, 112), (-62, 112), (-90, 124)]: o += f'<g transform="translate(0 -6) rotate({a})">' + p(f'M0 0H{L * .4}', 'none', '#cfe8b5', 7) + p(f'M{L * .25} 0Q{L * .4}-30 {L * .6}-26Q{L * .8}-34 {L} 0Q{L * .8} 34 {L * .6} 26Q{L * .4} 30 {L * .25} 0Z', '#3f9142' if a % 4 else '#4fa24d') + p(f'M{L * .3} 0H{L * .9}M{L * .5} 0L{L * .64}-16M{L * .5} 0L{L * .64} 16', 'none', '#cfe8b5', 3) + '</g>'
    return o
def tuber(k=1): return g(p('M-22-4Q-20-20 2-18Q26-16 24 2Q20 18-2 16Q-24 14-22-4Z', '#d9ae6c') + c(-8, -6, 2, '#a97f45') + c(8, 2, 2, '#a97f45') + c(-2, 8, 2, '#a97f45'), 0, 0, k)
def potato():
    o = p('M-100 60V14Q-60 12-30-18H30Q60 12 100 14V60Z', SOIL) + p('M0-14V-84M0-34L-38-62M0-40L38-70', 'none', GRASS2, 8)
    for x, y in [(-42, -66), (42, -74), (0, -90)]: o += ''.join(leaf(x, y, 36, a, LEAF if a % 40 else '#57a845', .5) for a in (-90, -30, 210, 10, 170))
    return o + ''.join(c(x, y, 5, WHITE) + c(x, y, 2, GOLD) for x, y in [(-10, -124), (8, -128), (0, -116)]) + p('M0-12Q-20 8-40 26M0-12Q20 8 42 28M0-12V34', 'none', CREAM, 3) + g(tuber(), -44, 30) + g(tuber(.9), 44, 34) + g(tuber(1.05), 0, 38)
def pepper_f(k=1, col=LEAF): return g(p('M-15-12Q-24 12-10 30Q0 36 8 30Q24 14 16-12Q0-22-15-12Z', col) + p('M-4-10Q-8 10-3 28M7-11Q10 10 5 27', 'none', INK, 2, 'opacity=".18"') + p('M0-15Q0-26 8-28', 'none', GRASS2, 5), 0, 0, k)
def pepper():
    o = soil(100) + p('M0 0V-70M0-62L-34-112M0-62L36-116M0-66V-130', 'none', GRASS2, 8)
    for x, y, a in [(-34, -112, 200), (-34, -112, -100), (36, -116, -20), (36, -116, -80), (0, -130, -120), (0, -130, -50), (-14, -84, 195), (16, -88, -15), (0, -60, 20), (0, -56, 160)]: o += leaf(x, y, 46, a, LEAF if a > 0 else '#57a845', .36)
    return o + ''.join(g(pepper_f(.9, q), x, y) for x, y, q in [(-34, -76, RED), (38, -82, GOLD), (2, -98, '#4fa24d')])
def nut_f(k=1, col='#e3b878'): return g(p('M-16-34Q-20-4-34 12Q-42 48 0 52Q42 48 34 12Q20-4 16-34Q0-44-16-34Z', col) + p('M-8-32Q-12 0-20 20M8-32Q12 0 20 20', 'none', '#c99a58', 3) + p('M0-38Q-2-52 6-56', 'none', WOOD2, 8), 0, 0, k)
def butternut():
    o = soil(220, 20) + p('M-100-8Q-50-60 0-20T100-34', 'none', GRASS2, 7)
    for x, y in [(-84, -30), (-34, -52), (30, -36), (82, -52)]: o += p(f'M{x} {y}V{y - 26}', 'none', GRASS2, 5) + p(f'M{x} {y - 22}Q{x - 40} {y - 26} {x - 30} {y - 56}Q{x - 10} {y - 52} {x} {y - 68}Q{x + 10} {y - 52} {x + 30} {y - 56}Q{x + 40} {y - 26} {x} {y - 22}Z', LEAF) + p(f'M{x} {y - 24}V{y - 54}M{x} {y - 30}L{x - 18} {y - 46}M{x} {y - 30}L{x + 18} {y - 46}', 'none', GRASS, 2.5)
    return o + g(nut_f(.86), -56, -36, 1, rot=-20) + g(nut_f(.95), 46, -42, 1, rot=14) + g(p('M0 0L-16-18L-6-16L0-28L6-16L16-18Z', GOLD) + c(0, -12, 4, ORANGE), 4, -52)
# ---- fruit
def round_tree(fruit, n=12, leafc=LEAF, k=1, r0=10):
    o = soil(110) + p('M-9 0Q-4-50-8-90M9 0Q4-50 8-90M0-60L-34-104M0-60L36-108', 'none', WOOD2, 13) + c(-38, -126, 42, leafc) + c(38, -128, 42, leafc) + c(0, -160, 48, leafc) + c(0, -116, 46, leafc) + c(-26, -152, 26, GRASS2, 'opacity=".6"') + c(28, -168, 22, GRASS2, 'opacity=".6"')
    spots = [(-58, -118), (-36, -98), (-44, -146), (-14, -128), (12, -102), (34, -130), (60, -116), (44, -158), (14, -160), (-12, -184), (22, -188), (-20, -160)][:n]
    return g(o + ''.join(fruit(x, y) for x, y in spots), 0, 0, k)
def apple_f(x, y, k=1): return g(p('M0-9Q-15-15-14 2Q-12 15 0 13Q12 15 14 2Q15-15 0-9Z', RED) + p('M0-9Q0-17 5-19', 'none', WOOD2, 3) + leaf(1, -14, 12, -20, GRASS2, .4) + c(-6, -2, 3, '#f3a290'), x, y, k)
def apple(): return round_tree(apple_f)
def orange_f(x, y, k=1): return g(c(0, 0, 12, ORANGE) + c(-4, -4, 3, '#ffc385') + c(0, -10, 2.4, LEAF), x, y, k)
def citrus(): return round_tree(orange_f, 12, '#2f8445')
def mango_f(x, y, k=1): return g(p('M0-12Q-15-8-12 8Q-4 20 8 12Q18-2 0-12Z', '#f2a23a') + p('M-12 4Q-8 16 4 14Q-6 6-4-9Q-14-6-12 4Z', RED, None, 0, 'opacity=".7"') + p('M0-12V-20', 'none', GRASS2, 3), x, y, k)
def mango(): return round_tree(mango_f, 10, '#3a8a3f')
def avo_f(x, y, k=1): return g(p('M0-15Q-9-10-13 5Q-13 19 0 19Q13 19 13 5Q9-10 0-15Z', '#3d5a2b') + c(-5, 6, 3, '#6f8f4f') + p('M0-15V-22', 'none', WOOD2, 3), x, y, k)
def avocado(): return round_tree(avo_f, 9, '#4f9a48')
def mac_f(x, y, k=1): return g(c(0, 0, 10, '#7fae4a') + c(-3, -3, 3, '#b2d581'), x, y, k)
def macadamia(): return round_tree(lambda x, y: mac_f(x - 7, y) + mac_f(x + 7, y + 3) + mac_f(x, y + 13), 8, '#2c7a42')
def banana(bunch=True):
    o = soil(110) + p('M-15 0Q-10-70-9-120H9Q10-70 15 0Z', '#8fb061') + p('M-9-20Q0-60-4-116M6-10Q8-60 4-116', 'none', '#6f9147', 3)
    for a, L in [(-172, 92), (-8, 92), (-150, 110), (-30, 110), (-120, 104), (-58, 104), (-92, 96)]: o += leaf(0, -116, L, a, LEAF if a % 4 else '#57a845', .2, '#a9d37f')
    if not bunch: return o
    f = ''.join(p(f'M{s * 4} {y}Q{s * 24} {y - 2} {s * 23} {y - 19}', 'none', GOLD if y < 30 else '#d9c33f', 9) for y in (10, 24, 38, 52) for s in (-1, 1))
    return o + g(p('M0-6Q16 0 14 20V66', 'none', GRASS2, 7) + g(f, 14, 4) + p('M14 66Q2 80 14 98Q26 80 14 66Z', '#8e3b5e'), 8, -110)
def berry_f(x, y, k=1): return g(c(0, 0, 9, '#4a63ac') + c(-3, -3, 3, '#8fa4dd') + p('M-3 3L0 0L3 3', 'none', '#2b3d7a', 2), x, y, k)
def blueberry():
    o = soil(120) + p('M-10 0Q-34-50-44-100M0 0Q0-60-4-126M10 0Q34-50 46-104', 'none', '#8a5a3b', 6)
    for x, y in [(-46, -104), (-34, -70), (-4, -130), (-2, -88), (46, -108), (32, -66), (-22, -116), (24, -118)]: o += ''.join(leaf(x, y, 28, a, LEAF if a % 3 else '#57a845', .42) for a in (-130, -50, -90, 180, 0))
    return o + ''.join(berry_f(x + a, y + b) for x, y in [(-42, -84), (0, -104), (40, -84), (-14, -60), (18, -54)] for a, b in [(-7, 0), (7, 1), (0, 12)])
def straw_f(k=1): return g(p('M0 24Q-22 4-16-12Q0-22 16-12Q22 4 0 24Z', RED) + ''.join(el(x, y, 1.6, 2.4, '#ffd7a0') for x, y in [(-8, -6), (0, -10), (8, -6), (-4, 2), (5, 3), (0, 12), (-10, 2)]) + p('M0-12L-14-17M0-12L14-17M0-12L-7-22M0-12L7-22', 'none', LEAF, 5), 0, 0, k)
def strawberry():
    o = soil(160)
    for x, h, a in [(-48, 70, -14), (0, 92, 0), (48, 70, 14), (-26, 56, -30), (28, 54, 30)]: o += p(f'M0-4Q{x * .5}-{h * .7} {x}-{h}', 'none', GRASS2, 5) + g(''.join(leaf(0, 0, 36, q, LEAF if q == -90 else '#57a845', .52) for q in (-90, -25, 205)), x, -h, 1, rot=a)
    return o + p('M0-4Q-40-44-62-26M0-4Q40-44 64-24M0-4Q14-40 20-30', 'none', GRASS2, 3) + g(straw_f(), -64, -16) + g(straw_f(1.05), 66, -14) + g(straw_f(.95), 20, -18) + g(''.join(c(7 * math.cos(i * 1.257), 7 * math.sin(i * 1.257), 5.4, WHITE) for i in range(5)) + c(0, 0, 4, GOLD), -24, -46)

ALL = dict(broilers=broiler, layers=layer, roadrunners=rooster, turkeys=turkey, dairy=cow, beef=bull, goats=goat, sheep=sheep, pigs=pig, rabbits=rabbit, fish=tilapia, bees=hive, maize=maize, soybeans=soy, wheat=wheat, groundnuts=groundnut, sugar_beans=bean, sorghum=sorghum,
    tobacco=tobacco, cotton=cotton, tomatoes=tomato, onions=onion, cabbage=cabbage, leafy_greens=greens, potatoes=potato, peppers=pepper, butternut=butternut, peas=pea, apples=apple, avocado=avocado, citrus=citrus, mango=mango, banana=banana, blueberry=blueberry, macadamia=macadamia, strawberry=strawberry)
