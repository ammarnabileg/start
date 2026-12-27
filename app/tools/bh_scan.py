#!/usr/bin/env python3
"""يقرأ تقرير الترسيات البحريني الممسوح ضوئيًّا (صور 400 نقطة) بأداة tesseract دون ذكاء اصطناعي.
الاستعمال: python3 -I bh_scan.py report.pdf known.json out.json
known.json: {"clients": [...], "winners": [...]} أسماء معروفة تُصحَّح إليها أخطاء القراءة البسيطة.
out.json: {"rows": [...], "pages": n}. الحقل ok يعني أن مبالغ الجهة طابقت المجموع المطبوع في التقرير."""
import csv, difflib, glob, itertools, json, math, os, re, subprocess, sys, tempfile
from concurrent.futures import ThreadPoolExecutor
import numpy as np
from PIL import Image

AR = re.compile('[\u0600-\u06ff]')
MON = re.compile(r'^[\d,]*\d\.\d{2,3}\*?$')
BIDI = re.compile('[\u200e\u200f\u202a-\u202e]')
TOP, BOT = 380, 4230
os.environ['OMP_THREAD_LIMIT'] = '1'


def tess(png, base, lang, *opt):
    try:
        subprocess.run(['tesseract', png, base, '-l', lang, '--psm', '6', *opt], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=120)
    except subprocess.TimeoutExpired:
        pass


def bw(im, t=140): return im.point(lambda v: 255 if v > t else 0)


def words(d, b, k):
    p = f'{d}/{b}.{k}.tsv'
    if not os.path.exists(p): return []
    o = {}
    for r in csv.reader(open(p, encoding='utf8'), delimiter='\t', quoting=3):
        if len(r) < 12 or r[0] != '5' or not r[11].strip(): continue
        t = BIDI.sub('', r[11]).strip()
        o.setdefault((r[2], r[3], r[4]), []).append((int(r[6]), int(r[7]) + TOP, t))
    return [(min(w[1] for w in v), v) for v in o.values()]


def txt(p):
    return ' '.join(BIDI.sub('', open(p, encoding='utf8').read()).replace('|', ' ').split()) if os.path.exists(p) else ''


def num(x):
    x = re.sub(r'[^\d.,]', '', x); m = re.match(r'^(.*)[.,](\d{2,3})$', x)
    return round(float(re.sub(r'\D', '', m[1]) or 0) + float('0.' + m[2]), 3) if m else 0.0


def columns(arrs):
    """حدود أعمدة الرقم والنوع والموضوع تختلف من تقرير إلى آخر، فتُؤخذ من خطوط الجدول"""
    s = sum((a[TOP:BOT] < 246).mean(0) for a in arrs) / len(arrs)
    def peak(x0, x1): return x0 + int(np.argmax(s[x0:x1]))
    return peak(2370, 2520), peak(2230, 2335)


def bands(a):
    """أشرطة عناوين الجداول الرمادية: كل شريط بداية جدول جهة جديدة، ولو لم تُقرأ علامة # فيه"""
    m = np.convolve(a[:, 1500:2900].mean(1), np.ones(9) / 9, 'same'); r = []; n = 0
    for y, v in enumerate(m):
        if v < 228: n += 1
        else:
            if 50 <= n <= 130: r.append(y - n)
            n = 0
    return r


def main(pdf, known, out):
    known = json.load(open(known, encoding='utf8')); d = tempfile.mkdtemp(prefix='bhscan')
    subprocess.run(['pdfimages', '-j', pdf, d + '/p'], check=True, timeout=120)
    pg = []
    for f in sorted(glob.glob(d + '/p-*')):
        im = Image.open(f).convert('L')
        if not (3200 < im.width < 3420 and 4550 < im.height < 4800): continue  # شعار أو صفحة بمقاس آخر
        pg.append((os.path.basename(f)[:-4], im))
    if not pg: raise SystemExit('no scanned pages')
    c1, c2 = columns([np.asarray(im) for _, im in pg])
    C = {'ser': (2895, 2975), 'no': (c1 + 4, 2900), 'typ': (c2 + 8, c1 - 5), 'tit': (1770 if c1 > 2440 else 1792, c2 + 3), 'idx': (1430, 1505), 'win': (885, 1425), 'amt': (395, 1115), 'cli': (1500, 2985)}
    W = {'ser': 'eng', 'idx': 'eng', 'amt': 'eng', 'no': 'eng', 'typ': 'ara', 'cli': 'ara'}
    ex = ThreadPoolExecutor(2)  # مسارَان فقط حتى لا يتأثر الموقع
    jobs = []
    for b, im in pg:
        for k, (x0, x1) in C.items():
            p = f'{d}/{b}.{k}.png'; bw(im.crop((x0, TOP, x1, BOT))).save(p, dpi=(400, 400))
            o = ['-c', 'tessedit_char_whitelist=0123456789#'] if k in ('ser', 'idx') else []
            jobs.append(ex.submit(tess, p, p[:-4], W.get(k, 'ara+eng'), *o, 'tsv'))
    [j.result() for j in jobs]
    # خلايا الفائزين والمبالغ: لكل صف خليتان بحدودهما من خطوط الجدول
    jobs = []
    for b, im in pg:
        a = np.asarray(im); ys = sorted(w[0][1] for _, w in words(d, b, 'idx') if re.fullmatch(r'\d{1,2}', w[0][2]))
        tt = [w[1] for _, v in words(d, b, 'win') for w in v if 'جموع' in w[2]]
        for y in ys:
            nx = min([v for v in ys + tt if v > y + 25] or [9999]); t = (a[y - 2:y + 58, 380:1435] < 246).mean(0); g = []
            for v in np.where(t > .86)[0]:
                if g and v - g[-1][1] <= 4: g[-1][1] = int(v)
                else: g.append([int(v), int(v)])
            g = [(p + 380, q + 380) for p, q in g if q - p < 14]; c = [u for u in g if 820 < u[0] < 1250]; L = c[-1] if c else (1078, 1080)
            col = a[:, max(0, L[0] - 1):L[1] + 2].min(1) < 246; z = y; miss = 0
            while z < BOT and miss < 9: z += 1; miss = 0 if col[z] else miss + 1
            z = max(min(z, y + 230, nx - 19) - 2, y + 38); p = [u for u in g if u[0] < L[0] - 150]
            n = f'{d}/{b}.{y}.n.png'; m = f'{d}/{b}.{y}.a.png'
            bw(im.crop((L[1] + 3, y - 22, 1418, z))).save(n, dpi=(400, 400)); bw(im.crop((p[-1][1] + 3 if p else 560, y - 15, L[0] - 2, z))).save(m, dpi=(400, 400))
            jobs += [ex.submit(tess, n, n[:-4] + '.e', 'eng'), ex.submit(tess, n, n[:-4] + '.r', 'ara+eng'), ex.submit(tess, m, m[:-4], 'eng')]
    [j.result() for j in jobs]
    items = []; client = ''; cur = None; tot = []
    for i, (b, im) in enumerate(pg):
        ev = [(y, 'h' if '#' in v[0][2] else 't', v[0][2]) for y, v in words(d, b, 'ser')]; bd = bands(np.asarray(im)); ev = [e for e in ev if e[1] == 't' and not any(-20 < e[0] - q < 90 for q in bd)] + [(q + 17, 'h', '#') for q in bd]; ix = [y for y, v in words(d, b, 'idx') if '#' not in v[0][2]]
        cl = words(d, b, 'cli'); ty = words(d, b, 'typ'); no = words(d, b, 'no'); ti = sorted(words(d, b, 'tit'), key=lambda x: x[0])
        am = [w for _, v in words(d, b, 'amt') for w in v if MON.match(w[2])]; ev.sort(); st = [y - (115 if k == 'h' else 22) for y, k, _ in ev] + [9999]
        def body(y0, y1):
            r = []
            for y, v in ti:
                if y0 <= y < y1 and 'الموضوع' not in v[0][2]: r += [w[2] for w in v if not re.fullmatch(r'[|\[\](){}]', w[2])]
            return ' '.join(r)
        if cur and body(TOP, st[0]): cur['title'] += ' ' + body(TOP, st[0])
        for j, (y, k, _) in enumerate(ev):
            if k == 'h':
                c = ' '.join(w[2] for q, v in cl if y - 150 < q < y - 35 and not any(w[2].startswith(('النوع', 'الموضوع', 'القطاع', 'المناقصة')) for w in v) for w in sorted(v, key=lambda w: -w[0]))
                client = c; continue  # عنوان لم يُقرأ يبقى فارغًا فيُحجز الجدول، ولا يُنسب إلى الجهة السابقة
            y0, y1 = y - 22, st[j + 1]
            cur = {'at': (i, y), 'client': client, 'no': ' '.join(w[2] for q, v in no if y0 <= q < min(y1, y + 75) for w in v), 'type': ' '.join(w[2] for q, v in ty if y0 <= q < min(y1, y + 100) for w in v), 'title': body(y0, y1), 'win': []}
            if cur['no'] or cur['title']: items.append(cur)
        for y in sorted(ix):
            r_ = txt(f'{d}/{b}.{y}.n.r.txt'); s = r_ if len(AR.findall(r_)) > 5 else txt(f'{d}/{b}.{y}.n.e.txt')
            ca = [x.replace(' ', '') for x in re.findall(r'\d[\d, ]*[.,]\s?\d{2,3}\b', txt(f'{d}/{b}.{y}.a.txt'))][::-1] + [w[2] for w in sorted([w for w in am if y - 20 <= w[1] < y + 75], key=lambda w: -w[0])]
            it = [x for x in items if x['at'] <= (i, y + 45)]
            if it: it[-1]['win'].append([s, [num(x) for x in dict.fromkeys(ca)] or [0.0]])
        for y, v in words(d, b, 'win'):
            if any('الترسيات' in w[2] or 'البحري' in w[2] for w in v) and any('جموع' in w[2] for w in v):
                a = [w for w in am if abs(w[1] - y) < 32]; v0 = num(a[0][2]) if a else 0
                if not v0:
                    q = f'{d}/t.png'; bw(im.crop((600, y - 22, 962, y + 52)), 150).save(q, dpi=(400, 400)); tess(q, d + '/t', 'eng'); m = re.findall(r'\d[\d, ]*[.,]\s?\d{2,3}', txt(d + '/t.txt')); v0 = num(m[0]) if m else 0
                tot.append(((i, y), v0))
    p = 0
    for at, v in tot:  # مبالغ كل جهة تُطابَق مع مجموعها المطبوع، فيُختار من قراءات كل مبلغ ما يوافقه
        g = [x for x in items[p:] if x['at'] < at]; p += len(g); w = [z for x in g for z in x['win']]; ok = None
        if v > 0 and math.prod(len(z[1]) for z in w) < 400000: ok = next((z for z in itertools.product(*[z[1] for z in w]) if abs(sum(z) - v) < .0015), None)
        for k, z in enumerate(w): z[1] = [ok[k] if ok else z[1][0]]; z.append(bool(ok))
    def near(x, l, c):
        m = difflib.get_close_matches(x, l, 1, c); return (m[0], True) if m else (x, False)
    rows = []
    for x in items:
        n = re.sub(r'\s*([/().-])\s*', r'\1', x['no'].replace('—', '-').replace('–', '-')); n = re.sub(r'^[17I]B/', 'TB/', re.sub(r'[^A-Za-z0-9/().\- ]', '', n)).strip(' .-')
        c, k = near(x['client'], known['clients'], .88); t = re.sub(r'\s+([.,،:])', r'\1', ' '.join(re.sub(r'[|{}«»<>\[\]]', ' ', x['title']).split())).strip(' -.,')
        if len(AR.findall(t)) > 8: t = re.sub(r'(?<!\S)[a-z]{1,4}(?!\S)\s*', '', t).replace('استنجار', 'استئجار').strip()  # بقايا قراءة خاطئة داخل عنوان عربي
        for z in x['win']:
            w = re.sub(r'\bW\.?L\.?L+\.?(L\.?)?(?=\s|$)', 'W.L.L', re.sub(r'\bco\b', 'CO', ' '.join(re.sub(r'[|{}«»<>\[\]¢;!?~=_]', ' ', z[0]).split()))).strip(' -,'); w = re.sub(r'^(?:ش?ر?كة) ', 'شركة ', w); w, kw = near(w, known['winners'], .9)
            rows.append({'client': c, 'client_known': k, 'no': n, 'type': x['type'], 'title': t, 'winner': w, 'winner_known': kw, 'bhd': z[1][0], 'ok': len(z) > 2 and z[2], 'odd': bool(AR.search(w) and re.search(r'(?<!\S)[a-z]{2,}', w))})
    json.dump({'rows': rows, 'pages': len(pg)}, open(out + '.tmp', 'w', encoding='utf8'), ensure_ascii=False); os.replace(out + '.tmp', out)
    subprocess.run(['rm', '-rf', d])


if __name__ == '__main__': main(*sys.argv[1:4])
