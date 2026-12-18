"""Video promocional REPAE: ¿por qué asociarse? 1920x1080, 30 fps."""
import math, subprocess, sys, os
import cairocffi as cairo

def adv(ctx, s):
    return ctx.text_extents(s)[4]

MODO = os.environ.get("MODO", "h")  # h: 1920x1080, v: 1080x1350 (móvil)
W, H = (1920, 1080) if MODO == "h" else (1080, 1350)
FPS = 30
V = MODO == "v"
NAVY = (0x2B/255, 0x3A/255, 0x67/255)
NAVY_D = (0x1F/255, 0x29/255, 0x4D/255)
RED = (0xE2/255, 0x40/255, 0x3A/255)
INK = (0x1F/255, 0x24/255, 0x33/255)
MUTED = (0x5B/255, 0x67/255, 0x85/255)
LIGHT = (0xF4/255, 0xF6/255, 0xFA/255)
WHITE = (1, 1, 1)
CARD = (1, 1, 1)
LINE = (0xD6/255, 0xDA/255, 0xE3/255)
FONT = "Poppins"

def clamp(x, a=0, b=1): return max(a, min(b, x))
def ease(x):  # easeOutCubic
    x = clamp(x); return 1 - (1 - x) ** 3
def ease_io(x):
    x = clamp(x); return 3*x*x - 2*x*x*x
def prog(t, start, dur=0.6): return ease((t - start) / dur)

def font(ctx, size, weight="bold"):
    fam = {"bold": "Poppins", "medium": "Poppins Medium", "regular": "Poppins", "light": "Poppins Light"}[weight]
    ctx.select_font_face(fam, cairo.FONT_SLANT_NORMAL, cairo.FONT_WEIGHT_BOLD if weight == "bold" else cairo.FONT_WEIGHT_NORMAL)
    ctx.set_font_size(size)

def text(ctx, s, x, y, size, color, weight="bold", align="left", alpha=1.0, dy=0.0):
    font(ctx, size, weight)
    xa = adv(ctx, s)
    if align == "center": x = x - xa / 2
    elif align == "right": x = x - xa
    ctx.set_source_rgba(*color, alpha)
    ctx.move_to(x, y + dy)
    ctx.show_text(s)
    return xa

def wrap(ctx, s, size, weight, maxw):
    font(ctx, size, weight)
    words, lines, cur = s.split(), [], ""
    for w in words:
        t = (cur + " " + w).strip()
        if adv(ctx, t) > maxw and cur:
            lines.append(cur); cur = w
        else:
            cur = t
    lines.append(cur)
    return lines

def para(ctx, s, x, y, size, color, maxw, weight="regular", lh=1.4, alpha=1.0, align="left"):
    for i, l in enumerate(wrap(ctx, s, size, weight, maxw)):
        text(ctx, l, x, y + i * size * lh, size, color, weight, align, alpha)

def rrect(ctx, x, y, w, h, r):
    ctx.new_sub_path()
    ctx.arc(x + w - r, y + r, r, -math.pi/2, 0)
    ctx.arc(x + w - r, y + h - r, r, 0, math.pi/2)
    ctx.arc(x + r, y + h - r, r, math.pi/2, math.pi)
    ctx.arc(x + r, y + r, r, math.pi, 3*math.pi/2)
    ctx.close_path()

def shadow_card(ctx, x, y, w, h, r=22, alpha=1.0, fill=CARD):
    for i, a in ((14, 0.035), (8, 0.05), (3, 0.06)):
        rrect(ctx, x - i/2, y + i/2 + 2, w + i, h + i/2, r + i/2)
        ctx.set_source_rgba(0.1, 0.12, 0.2, a * alpha); ctx.fill()
    rrect(ctx, x, y, w, h, r)
    ctx.set_source_rgba(*fill, alpha); ctx.fill()

def logo_mark(ctx, cx, cy, s, alpha=1.0, tile=False):
    """Marca: cuadrado rojo y azul separados por una curva blanca."""
    x, y = cx - s/2, cy - s/2
    if tile:
        pad = s * 0.16
        rrect(ctx, x - pad, y - pad, s + 2*pad, s + 2*pad, s*0.14)
        ctx.set_source_rgba(1, 1, 1, alpha); ctx.fill()
    ctx.save()
    ctx.rectangle(x, y, s, s); ctx.clip()
    ctx.set_source_rgba(*RED, alpha); ctx.rectangle(x, y, s, s); ctx.fill()
    ctx.move_to(x, y + s)
    ctx.curve_to(x + s*0.35, y + s*0.55, x + s*0.62, y + s*0.38, x + s, y + s*0.30)
    ctx.line_to(x + s, y + s); ctx.close_path()
    ctx.set_source_rgba(*NAVY, alpha); ctx.fill()
    ctx.move_to(x + s*0.12, y + s*1.02)
    ctx.curve_to(x + s*0.40, y + s*0.60, x + s*0.65, y + s*0.44, x + s*1.02, y + s*0.36)
    ctx.set_line_width(s*0.06); ctx.set_source_rgba(1, 1, 1, alpha); ctx.stroke()
    ctx.restore()

def logo_text(ctx, x, y, size, alpha=1.0, color=NAVY, initial=RED):
    lines = [("R", "ed"), ("Pa", "raguaya de"), ("E", "valuación")]
    for i, (a, b) in enumerate(lines):
        yy = y + i * size * 1.08
        w = text(ctx, a, x, yy, size, initial, "bold", alpha=alpha)
        text(ctx, b, x + w, yy, size, color, "bold", alpha=alpha)

# ---------- iconos ----------
def icon(ctx, kind, cx, cy, r, alpha=1.0):
    ctx.arc(cx, cy, r, 0, 2*math.pi); ctx.set_source_rgba(*RED, 0.12*alpha); ctx.fill()
    ctx.set_source_rgba(*RED, alpha); ctx.set_line_width(r*0.11); ctx.set_line_cap(cairo.LINE_CAP_ROUND); ctx.set_line_join(cairo.LINE_JOIN_ROUND)
    s = r * 0.55
    if kind == "cap":  # birrete
        ctx.move_to(cx - s, cy - s*0.15); ctx.line_to(cx, cy - s*0.6); ctx.line_to(cx + s, cy - s*0.15); ctx.line_to(cx, cy + s*0.3); ctx.close_path(); ctx.stroke()
        ctx.move_to(cx - s*0.55, cy + s*0.1); ctx.line_to(cx - s*0.55, cy + s*0.55); ctx.curve_to(cx - s*0.3, cy + s*0.85, cx + s*0.3, cy + s*0.85, cx + s*0.55, cy + s*0.55); ctx.line_to(cx + s*0.55, cy + s*0.1); ctx.stroke()
    elif kind == "card":  # ficha
        rrect(ctx, cx - s, cy - s*0.7, 2*s, 1.4*s, s*0.18); ctx.stroke()
        ctx.arc(cx - s*0.45, cy - s*0.1, s*0.25, 0, 2*math.pi); ctx.stroke()
        ctx.move_to(cx - s*0.8, cy + s*0.45); ctx.curve_to(cx - s*0.7, cy + s*0.15, cx - s*0.2, cy + s*0.15, cx - s*0.1, cy + s*0.45); ctx.stroke()
        for k, ww in ((-0.25, 0.75), (0.05, 0.6), (0.35, 0.7)):
            ctx.move_to(cx + s*0.15, cy + s*k); ctx.line_to(cx + s*0.15 + s*ww*0.9, cy + s*k); ctx.stroke()
    elif kind == "globe":
        ctx.arc(cx, cy, s*0.85, 0, 2*math.pi); ctx.stroke()
        ctx.save(); ctx.translate(cx, cy); ctx.scale(0.4, 1); ctx.arc(0, 0, s*0.85, 0, 2*math.pi); ctx.restore(); ctx.stroke()
        ctx.move_to(cx - s*0.85, cy); ctx.line_to(cx + s*0.85, cy); ctx.stroke()
    elif kind == "vote":  # mano/voto: casilla con tilde
        rrect(ctx, cx - s*0.8, cy - s*0.8, s*1.6, s*1.6, s*0.25); ctx.stroke()
        ctx.move_to(cx - s*0.4, cy); ctx.line_to(cx - s*0.08, cy + s*0.35); ctx.line_to(cx + s*0.45, cy - s*0.35); ctx.stroke()

# ---------- escenas ----------
LOGO = cairo.ImageSurface.create_from_png("/home/claude/video/logo.png")
LB = (34, 31, 885, 341)  # caja útil del logo

def logo_card(ctx, cx, cy, w, alpha=1.0):
    """Logo oficial sobre tarjeta blanca."""
    lw, lh = LB[2] - LB[0], LB[3] - LB[1]
    sc = w / lw; h = lh * sc; pad = w * 0.09
    rrect(ctx, cx - w/2 - pad, cy - h/2 - pad, w + 2*pad, h + 2*pad, pad*0.8)
    ctx.set_source_rgba(1, 1, 1, alpha); ctx.fill()
    ctx.save(); ctx.translate(cx - w/2, cy - h/2); ctx.scale(sc, sc); ctx.translate(-LB[0], -LB[1])
    ctx.set_source_surface(LOGO, 0, 0); ctx.get_source().set_filter(cairo.FILTER_BEST); ctx.paint_with_alpha(alpha); ctx.restore()

def bg(ctx, color):
    ctx.set_source_rgb(*color); ctx.paint()

def dots(ctx, t, color, alpha):
    """Patrón sutil de puntos que se desplaza."""
    ctx.set_source_rgba(*color, alpha)
    off = (t * 12) % 60
    for i in range(-1, W // 60 + 2):
        for j in range(-1, H // 60 + 2):
            ctx.arc(i*60 + off, j*60 + off*0.5, 2.2, 0, 2*math.pi); ctx.fill()

def s_intro(ctx, t, D):
    bg(ctx, NAVY); dots(ctx, t, WHITE, 0.05)
    p = prog(t, 0.2, 0.9)
    cy = H/2 - (60 if not V else 110)
    ctx.save(); ctx.translate(0, 30*(1-p))
    logo_card(ctx, W/2, cy, (760 if not V else 820) * (0.94 + 0.06*p), p)
    ctx.restore()
    b = prog(t, 1.6, 0.8)
    if not V:
        text(ctx, "Evaluamos para mejorar las políticas públicas", W/2, H/2 + 270, 46, WHITE, "medium", "center", b, dy=20*(1-b))
    else:
        text(ctx, "Evaluamos para mejorar", W/2, cy + 340, 54, WHITE, "medium", "center", b, dy=20*(1-b))
        text(ctx, "las políticas públicas", W/2, cy + 410, 54, WHITE, "medium", "center", b, dy=20*(1-b))

def flow(ctx, parts, cx, y, size, maxw, t, t0, lh=1.35):
    """Palabras que aparecen una a una, centradas y con salto de línea."""
    font(ctx, size, "medium")
    lines, cur, w = [], [], 0
    for ptxt, col in parts:
        pw = adv(ctx, ptxt)
        if cur and w + pw > maxw:
            lines.append((cur, w)); cur, w = [], 0
            ptxt = ptxt.lstrip(); pw = adv(ctx, ptxt)
        cur.append((ptxt, col, pw)); w += pw
    lines.append((cur, w))
    k = 0
    for li, (items, lw) in enumerate(lines):
        x = cx - lw/2
        for ptxt, col, pw in items:
            b = prog(t, t0 + k*0.28, 0.45); k += 1
            text(ctx, ptxt, x, y + li*size*lh, size, col, "medium", "left", b, dy=14*(1-b)); x += pw
    return y + (len(lines) - 1)*size*lh

def s_hook(ctx, t, D):
    bg(ctx, LIGHT)
    a = prog(t, 0.2, 0.7)
    verbs = ["Realizás", "gestionás", "usás", "enseñás", "estudiás"]
    parts = [(v + (", " if i < len(verbs) - 2 else (" o " if i == len(verbs) - 2 else "")), RED) for i, v in enumerate(verbs)] + [(" evaluaciones", MUTED)]
    c = prog(t, 3.4, 0.7)
    if not V:
        text(ctx, "¿Trabajás con evaluación?", W/2, 430, 96, NAVY, "bold", "center", a, dy=30*(1-a))
        flow(ctx, parts, W/2, 560, 48, 1700, t, 1.2)
        py = 650
    else:
        text(ctx, "¿Trabajás con", W/2, 440, 100, NAVY, "bold", "center", a, dy=30*(1-a))
        text(ctx, "evaluación?", W/2, 560, 100, NAVY, "bold", "center", a, dy=30*(1-a))
        yl = flow(ctx, parts, W/2, 720, 56, 900, t, 1.2)
        py = yl + 110
    rrect(ctx, W/2 - 330, py, 660, 96, 48); ctx.set_source_rgba(*NAVY, c); ctx.fill()
    text(ctx, "Esta red es para vos", W/2, py + 65, 48, WHITE, "bold", "center", c)

BEN = [
    ("cap", "Formación", "Talleres, webinarios y eventos para actualizarte."),
    ("card", "Directorio de Profesionales", "Tu perfil visible para quienes buscan evaluadores."),
    ("globe", "Red regional", "Intercambio con redes de América Latina y el Caribe a través de la ReLAC."),
    ("vote", "Voz y voto", "Participás en la asamblea y en los grupos de trabajo."),
]

def s_ventajas(ctx, t, D):
    bg(ctx, LIGHT)
    a = prog(t, 0.1, 0.6)
    if not V:
        tx, ty = 140, 200
        cw, ch, gap = 380, 540, 40
        pos = [((W - (4*cw + 3*gap))/2 + i*(cw + gap), 350) for i in range(4)]
        ts, ds, ir = 38, 31, 52
    else:
        tx, ty = 75, 170
        cw, ch, gap = 445, 500, 40
        x0 = (W - (2*cw + gap))/2
        pos = [(x0 + (i % 2)*(cw + gap), 270 + (i // 2)*(ch + gap)) for i in range(4)]
        ts, ds, ir = 40, 32, 52
    text(ctx, "Por qué sumarte", tx, ty, 78, NAVY, "bold", "left", a, dy=20*(1-a))
    rrect(ctx, tx, ty + 32, 120*a, 10, 5); ctx.set_source_rgba(*RED, a); ctx.fill()
    for i, (ic, tit, desc) in enumerate(BEN):
        p = prog(t, 0.9 + i*0.9, 0.7)
        x, y = pos[i]; y += 50*(1-p)
        shadow_card(ctx, x, y, cw, ch, 26, p)
        icon(ctx, ic, x + 90, y + 105, ir, p)
        lines = wrap(ctx, tit, ts, "bold", cw - 70)
        for k, l in enumerate(lines):
            text(ctx, l, x + 38, y + 225 + k*(ts + 10), ts, NAVY, "bold", "left", p)
        para(ctx, desc, x + 38, y + 225 + len(lines)*(ts + 10) + 34, ds, MUTED, cw - 76, "regular", 1.42, p)

def s_directorio(ctx, t, D):
    bg(ctx, LIGHT)
    a = prog(t, 0.1, 0.7); b = prog(t, 0.8, 0.7); c = prog(t, 1.6, 0.7)
    desc = "Tu ficha con foto, especialidades y experiencia, a la vista de organizaciones e instituciones que buscan evaluadores."
    if not V:
        text(ctx, "Directorio de", 140, 330, 70, NAVY, "bold", "left", a, dy=20*(1-a))
        text(ctx, "Profesionales", 140, 415, 70, RED, "bold", "left", a, dy=20*(1-a))
        para(ctx, desc, 140, 520, 36, INK, 640, "regular", 1.45, b)
        para(ctx, "Exclusivo para socias y socios activos.", 140, 760, 34, MUTED, 640, "medium", 1.4, c)
        cw, ch, gx, gy, gp, k = 300, 330, 900, 170, 30, 1.0
    else:
        text(ctx, "Directorio de", 75, 170, 76, NAVY, "bold", "left", a, dy=20*(1-a))
        text(ctx, "Profesionales", 75, 260, 76, RED, "bold", "left", a, dy=20*(1-a))
        para(ctx, desc, 75, 360, 36, INK, 930, "regular", 1.42, b)
        para(ctx, "Exclusivo para socias y socios activos.", 75, 1290, 36, MUTED, 930, "medium", 1.4, c)
        cw, ch, gp, k = 290, 300, 30, 0.9
        gx, gy = (W - (3*cw + 2*gp))/2, 560
    areas = ["Evaluación de impacto", "Género y desarrollo", "Políticas sociales", "Monitoreo", "Salud", "Educación"]
    for i in range(6):
        col, row = i % 3, i // 3
        p = prog(t, 0.6 + i*0.25, 0.6)
        x = gx + col*(cw + gp); y = gy + row*(ch + 40) + 40*(1-p)
        me = (i == 4)
        hl = prog(t, 3.3, 0.8) if me else 0
        shadow_card(ctx, x, y, cw, ch, 22, p)
        if me and hl > 0:
            rrect(ctx, x - 4, y - 4, cw + 8, ch + 8, 26); ctx.set_source_rgba(*RED, hl); ctx.set_line_width(6); ctx.stroke()
        ay = y + 95*k
        ctx.arc(x + cw/2, ay, 58*k, 0, 2*math.pi); ctx.set_source_rgba(*(RED if me and hl > 0.5 else LINE), p); ctx.fill()
        ctx.arc(x + cw/2, ay - 15*k, 22*k, 0, 2*math.pi); ctx.set_source_rgba(1, 1, 1, p*0.95); ctx.fill()
        ctx.save(); ctx.arc(x + cw/2, ay, 58*k, 0, 2*math.pi); ctx.clip()
        ctx.arc(x + cw/2, ay + 55*k, 42*k, 0, 2*math.pi); ctx.set_source_rgba(1, 1, 1, p*0.95); ctx.fill(); ctx.restore()
        if me and hl > 0:
            text(ctx, "Tu perfil", x + cw/2, y + 205*k, 34, RED, "bold", "center", p)
        else:
            rrect(ctx, x + 60, y + 182*k, cw - 120, 22, 11); ctx.set_source_rgba(*LINE, p); ctx.fill()
        para(ctx, areas[i], x + cw/2, y + 262*k, 26 if V else 24, MUTED, cw - 40, "regular", 1.3, p, "center")

PASOS = [
    ("Completá la solicitud", "repae.org.py/asociarte"),
    ("La Comisión Directiva", "la trata en su sesión mensual"),
    ("Pagá tu cuota", "y subí el comprobante"),
    ("Completá tu perfil", "y aparecé en el Directorio"),
]

def s_pasos(ctx, t, D):
    bg(ctx, LIGHT)
    a = prog(t, 0.1, 0.6)
    n = len(PASOS)
    lp = ease_io((t - 0.8) / (0.9 * n))
    ctx.set_line_width(8); ctx.set_line_cap(cairo.LINE_CAP_ROUND)
    if not V:
        text(ctx, "Cómo asociarte", W/2, 250, 78, NAVY, "bold", "center", a, dy=20*(1-a))
        x0, x1, y = 270, W - 270, 520
        pts = [(x0 + i*(x1 - x0)/(n - 1), y) for i in range(n)]
        ctx.move_to(x0, y); ctx.line_to(x1, y); ctx.set_source_rgb(*LINE); ctx.stroke()
        if lp > 0:
            ctx.move_to(x0, y); ctx.line_to(x0 + (x1 - x0)*lp, y); ctx.set_source_rgb(*RED); ctx.stroke()
        fy = 900
    else:
        text(ctx, "Cómo asociarte", W/2, 190, 82, NAVY, "bold", "center", a, dy=20*(1-a))
        xc, y0, y1 = 170, 360, 1080
        pts = [(xc, y0 + i*(y1 - y0)/(n - 1)) for i in range(n)]
        ctx.move_to(xc, y0); ctx.line_to(xc, y1); ctx.set_source_rgb(*LINE); ctx.stroke()
        if lp > 0:
            ctx.move_to(xc, y0); ctx.line_to(xc, y0 + (y1 - y0)*lp); ctx.set_source_rgb(*RED); ctx.stroke()
        fy = 1240
    for i, (t1, t2) in enumerate(PASOS):
        x, y = pts[i]
        p = prog(t, 0.8 + i*0.9, 0.5)
        r = 62 * (0.6 + 0.4*p)
        ctx.arc(x, y, r + 10, 0, 2*math.pi); ctx.set_source_rgba(*LIGHT, 1); ctx.fill()
        ctx.arc(x, y, r, 0, 2*math.pi); ctx.set_source_rgb(*LINE); ctx.fill()
        ctx.arc(x, y, r, 0, 2*math.pi); ctx.set_source_rgba(*RED, p if p > 0.05 else 0); ctx.fill()
        text(ctx, str(i + 1), x, y + 20, 56, WHITE, "bold", "center", max(p, 0.001))
        if not V:
            text(ctx, t1, x, y + 150, 36, NAVY, "bold", "center", p, dy=16*(1-p))
            para(ctx, t2, x, y + 205, 29, MUTED, 420, "regular", 1.35, p, "center")
        else:
            ctx.save(); ctx.translate(20*(1-p), 0)
            text(ctx, t1, x + 110, y - 8, 48, NAVY, "bold", "left", p)
            text(ctx, t2, x + 110, y + 50, 36, MUTED, "regular", "left", p)
            ctx.restore()
    c = prog(t, 0.8 + n*0.9 + 0.3, 0.7)
    text(ctx, "Sin trámites en papel: todo en línea.", W/2, fy, 40 if V else 36, NAVY, "medium", "center", c)

def s_cta(ctx, t, D):
    bg(ctx, NAVY); dots(ctx, t + 40, WHITE, 0.05)
    p = prog(t, 0.2, 0.8)
    if not V:
        ly, ty, py, fy, ts = 250, 540, 610, 860, 104
    else:
        ly, ty, py, fy, ts = 330, 720, 800, 1080, 96
    ctx.save(); ctx.translate(0, 24*(1-p)); logo_card(ctx, W/2, ly, 560 if not V else 700, p); ctx.restore()
    a = prog(t, 0.7, 0.7)
    text(ctx, "Sumate a la REPAE", W/2, ty, ts, WHITE, "bold", "center", a, dy=24*(1-a))
    b = prog(t, 1.4, 0.7)
    font(ctx, 54, "bold"); wpill = adv(ctx, "repae.org.py/asociarte") + 120
    rrect(ctx, W/2 - wpill/2, py + 14*(1-b), wpill, 110, 55); ctx.set_source_rgba(*RED, b); ctx.fill()
    text(ctx, "repae.org.py/asociarte", W/2, py + 74 + 14*(1-b), 54, WHITE, "bold", "center", b)
    c = prog(t, 2.2, 0.7)
    if not V:
        text(ctx, "Red Paraguaya de Evaluación · comision.directiva@repae.org.py", W/2, fy, 32, (0.80, 0.84, 0.95), "regular", "center", c)
    else:
        text(ctx, "comision.directiva@repae.org.py", W/2, fy, 38, (0.80, 0.84, 0.95), "regular", "center", c)

ESCENAS = [  # (nombre, función, duración, color de fondo para transiciones)
    ("01-intro", s_intro, 6.0, NAVY),
    ("02-gancho", s_hook, 6.5, LIGHT),
    ("03-ventajas", s_ventajas, 10.0, LIGHT),
    ("04-directorio", s_directorio, 8.5, LIGHT),
    ("05-pasos", s_pasos, 9.5, LIGHT),
    ("06-cierre", s_cta, 7.0, NAVY),
]
FADE = 0.4

def draw(ctx, idx, t):
    name, fn, D, col = ESCENAS[idx]
    fn(ctx, t, D)
    # transiciones: entrada desde el fondo de la escena anterior y salida hacia el de la siguiente
    if t < FADE:
        prev = ESCENAS[idx - 1][3] if idx > 0 else NAVY_D
        ctx.set_source_rgba(*prev, 1 - ease_io(t / FADE)); ctx.paint()
    if t > D - FADE:
        nxt = ESCENAS[idx + 1][3] if idx + 1 < len(ESCENAS) else NAVY_D
        ctx.set_source_rgba(*nxt, ease_io((t - (D - FADE)) / FADE)); ctx.paint()

def render(idx, out):
    name, fn, D, col = ESCENAS[idx]
    surf = cairo.ImageSurface(cairo.FORMAT_ARGB32, W, H)
    ctx = cairo.Context(surf)
    ctx.set_antialias(cairo.ANTIALIAS_BEST)
    tmp = out + ".tmp.mp4"
    cmd = ["ffmpeg", "-y", "-loglevel", "error", "-f", "rawvideo", "-pix_fmt", "bgra", "-s", f"{W}x{H}", "-r", str(FPS), "-i", "-",
           "-c:v", "libx264", "-preset", "veryfast", "-crf", "18", "-pix_fmt", "yuv420p", "-r", str(FPS), tmp]
    pr = subprocess.Popen(cmd, stdin=subprocess.PIPE)
    for f in range(int(round(D * FPS))):
        ctx.save(); draw(ctx, idx, f / FPS); ctx.restore()
        surf.flush()
        pr.stdin.write(bytes(surf.get_data()))
    pr.stdin.close()
    if pr.wait() == 0:
        os.replace(tmp, out)

def still(idx, t, out):
    surf = cairo.ImageSurface(cairo.FORMAT_ARGB32, W, H)
    ctx = cairo.Context(surf); draw(ctx, idx, t); surf.write_to_png(out)

if __name__ == "__main__":
    if sys.argv[1] == "still":
        for spec in sys.argv[2:]:
            i, t = spec.split("@"); still(int(i), float(t), f"/home/claude/video/still-{MODO}-{i}-{t}.png")
    else:
        for i in map(int, sys.argv[2:]):
            render(i, f"/home/claude/video/{MODO}-{ESCENAS[i][0]}.mp4")
