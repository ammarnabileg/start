/* خريطة الوطن العربي الحيّة:
   - دخول: الحدود بتترسم من المركز لبرّه والمدن بتظهر واحدة ورا التانية
   - ميل خفيف (parallax) مع الماوس، ونقط شبكة في الخلفية
   - الوقوف على دولة: بتنوّر + كارت فيه اسمها وعدد منافساتها المفتوحة فعلاً
   - كروت منافسات حقيقية بتطلع من الدول بموجات رادار كل 3.4 ثانية
   - قطاعات بتنور واحدة ورا التانية بقوس وشرارة ماشية عليه
   - عدّاد الأرقام في النص بيعد لما القسم يظهر
   - الألوان بتتبع الثيم (فاتح/غامق) */
(function () {
  var cv = document.getElementById('amap'), D = window.ARABMAP; if (!cv || !cv.getContext || !D) return;
  var box = cv.parentNode, g = cv.getContext('2d'), W, H, dpr, k, ox, oy, bg, nodes = [], links = [], pulses = [], mouse = null, sm = { x: 0, y: 0 };
  var calm = matchMedia('(prefers-reduced-motion: reduce)').matches, visible = false, born = 0, last = 0, dark = true;
  var BLUE, LIME = '141,198,63', FONT = '"IBM Plex Sans Arabic","Noto Kufi Arabic",Tahoma,sans-serif';
  function J(a, d) { try { return JSON.parse(cv.getAttribute(a) || '') || d; } catch (e) { return d; } }
  var CNT = J('data-co', {}), FEED = J('data-feed', []), UNIT = cv.getAttribute('data-u') || '', NEW = cv.getAttribute('data-new') || '';
  var NAMES = { SA: 'السعودية', AE: 'الإمارات', KW: 'الكويت', QA: 'قطر', BH: 'البحرين', OM: 'عُمان', YE: 'اليمن', IQ: 'العراق', SY: 'سوريا', JO: 'الأردن', LB: 'لبنان', PS: 'فلسطين', EG: 'مصر', SD: 'السودان', LY: 'ليبيا', TN: 'تونس', DZ: 'الجزائر', MA: 'المغرب', MR: 'موريتانيا', SO: 'الصومال', DJ: 'جيبوتي', KM: 'جزر القمر' };
  var NM = J('data-names', null); if (NM) NAMES = NM;
  var DIR = cv.getAttribute('data-dir') || 'rtl', SN = J('data-sect', null);
  function theme() { dark = document.documentElement.classList.contains('dark'); BLUE = dark ? '95,168,224' : '37,99,235'; }

  var CO = {};
  D.p.forEach(function (s, i) { var c = D.k[i]; (CO[c] = CO[c] || { c: c, polys: [], area: 0 }).polys.push(s);
    var a = 0, cx = 0, cy = 0; for (var j = 0; j < s.length; j += 2) { var x0 = s[j], y0 = s[j + 1], x1 = s[(j + 2) % s.length], y1 = s[(j + 3) % s.length], f = x0 * y1 - x1 * y0; a += f; cx += (x0 + x1) * f; cy += (y0 + y1) * f; }
    a /= 2; if (Math.abs(a) > CO[c].area) { CO[c].area = Math.abs(a); CO[c].m = a ? [cx / (6 * a), cy / (6 * a)] : [s[0], s[1]]; } });
  Object.keys(CO).forEach(function (c) { var o = CO[c], p = new Path2D(); o.polys.forEach(function (s) { for (var i = 0; i < s.length; i += 2) i ? p.lineTo(s[i], s[i + 1]) : p.moveTo(s[i], s[i + 1]); p.closePath(); }); o.path = p; });
  function inPoly(s, x, y) { var r = false; for (var i = 0, j = s.length - 2; i < s.length; j = i, i += 2) { var xi = s[i], yi = s[i + 1], xj = s[j], yj = s[j + 1]; if ((yi > y) !== (yj > y) && x < (xj - xi) * (y - yi) / (yj - yi) + xi) r = !r; } return r; }
  function countryAt(px, py) { var x = (px - ox) / k, y = (py - oy) / k, best = null;
    Object.keys(CO).some(function (c) { if (CO[c].polys.some(function (s) { return inPoly(s, x, y); })) { best = CO[c]; return true; } }); return best; }

  var SECT = [
    ['تقنية', 46.7, 24.7, [700, 440], 'M7 7h10v10H7zM10 2v5M14 2v5M10 17v5M14 17v5M2 10h5M2 14h5M17 10h5M17 14h5'],
    ['إنشاءات', 55.3, 25.2, [930, 300], 'M3 21h18M5 21V9l7-5 7 5v12M9 21v-6h6v6'],
    ['طاقة', 47.98, 29.37, [860, 110], 'M13 2L4 14h7l-1 8 9-12h-7z'],
    ['صحة', 31.24, 30.04, [500, 90], 'M9 3h6v6h6v6h-6v6H9v-6H3V9h6z'],
    ['تجارة', -7.59, 33.57, [60, 120], 'M2 4h3l2.5 11h11l2-8H6.5M9 20h.01M18 20h.01'],
    ['زراعة', 32.53, 15.5, [420, 560], 'M12 21V10M12 10C12 6 9 4 5 4c0 4 3 6 7 6zM12 14c0-4 3-6 7-6 0 4-3 6-7 6z'],
    ['خدمات', 45.03, 12.8, [800, 640], 'M3 8h18v12H3zM9 8V5h6v3M3 13h18']
  ].map(function (s, i) { if (SN && SN[i]) s[0] = SN[i]; var p; try { p = new Path2D(s[4]); } catch (e) { p = null; }
    return { n: s[0], a: [Math.round((s[1] + 18) * D.w / 78), Math.round((38 - s[2]) * D.w / 78 * 1.08)], b: s[3], p: p }; });
  function P(q) { return [ox + q[0] * k, oy + q[1] * k]; }

  function layout() {
    theme();
    var r = box.getBoundingClientRect(); if (r.width < 40 || r.height < 40) { bg = null; return; }
    dpr = Math.min(window.devicePixelRatio || 1, 2); W = r.width; H = r.height;
    cv.width = W * dpr; cv.height = H * dpr; g.setTransform(dpr, 0, 0, dpr, 0, 0);
    k = Math.min(W * 0.94 / D.w, (H - 80) / D.h); ox = (W - D.w * k) / 2; oy = 10; // تحت الخريطة مساحة لكارت المنافسة الجديدة
    bg = document.createElement('canvas'); bg.width = W * dpr; bg.height = H * dpr; var o = bg.getContext('2d'); o.setTransform(dpr, 0, 0, dpr, 0, 0); o.lineJoin = 'round';
    o.fillStyle = 'rgba(' + BLUE + ',' + (dark ? .07 : .1) + ')'; for (var gx = 12; gx < W; gx += 22) for (var gy = 12; gy < H; gy += 22) o.fillRect(gx, gy, 1, 1);
    o.save(); o.translate(ox, oy); o.scale(k, k); o.beginPath();
    D.p.forEach(function (s) { for (var i = 0; i < s.length; i += 2) i ? o.lineTo(s[i], s[i + 1]) : o.moveTo(s[i], s[i + 1]); o.closePath(); });
    o.restore();
    var gr = o.createLinearGradient(0, 0, W, H);
    if (dark) { gr.addColorStop(0, 'rgba(18,72,120,.45)'); gr.addColorStop(1, 'rgba(10,44,80,.32)'); } else { gr.addColorStop(0, 'rgba(219,234,254,.9)'); gr.addColorStop(1, 'rgba(191,219,254,.7)'); }
    o.fillStyle = gr; o.fill();
    o.shadowColor = 'rgba(' + BLUE + ',' + (dark ? .75 : .35) + ')'; o.shadowBlur = 14; o.strokeStyle = 'rgba(' + BLUE + ',.6)'; o.lineWidth = 1.1; o.stroke();
    o.shadowBlur = 0; o.strokeStyle = 'rgba(' + BLUE + ',.2)'; o.lineWidth = .7; o.stroke();
    nodes = D.c.map(function (c, i) { var q = P(c); return { x: q[0], y: q[1], ph: i * 1.7, lime: i % 3 === 0, d: 0 }; });
    SECT.forEach(function (s, i) { var a = P(s.a), b = P(s.b); s.ax = a[0]; s.ay = a[1];
      s.bx = Math.max(28, Math.min(W - 28, b[0])); s.by = Math.max(30, Math.min(H - 34, b[1])); s.next = SECT[(i + 1) % SECT.length];
      nodes.push({ x: s.ax, y: s.ay, ph: 0, lime: true, d: 0 }); });
    var cx = W / 2, cy = H / 2, md = Math.hypot(cx, cy); nodes.forEach(function (n) { n.d = Math.hypot(n.x - cx, n.y - cy) / md; });
    links = []; var seen = {};
    nodes.forEach(function (a, i) { nodes.map(function (b, j) { return { j: j, d: Math.hypot(a.x - b.x, a.y - b.y) }; }).filter(function (e) { return e.j !== i; })
      .sort(function (p, q) { return p.d - q.d; }).slice(0, 3).forEach(function (e) { var key = Math.min(i, e.j) + '-' + Math.max(i, e.j); if (!seen[key]) { seen[key] = 1; links.push([i, e.j]); } }); });
    pulses = []; for (var n = 0; n < Math.min(34, links.length); n++) pulses.push({ e: (n * 7) % links.length, t: (n * .37) % 1, v: .25 + (n % 5) * .07 });
    if (calm) draw(performance.now());
  }

  function rr(x, y, w, h, r) { g.beginPath(); g.moveTo(x + r, y); g.arcTo(x + w, y, x + w, y + h, r); g.arcTo(x + w, y + h, x, y + h, r); g.arcTo(x, y + h, x, y, r); g.arcTo(x, y, x + w, y, r); g.closePath(); }
  function fit(s, w) { if (g.measureText(s).width <= w) return s; while (s.length > 4 && g.measureText(s + '…').width > w) s = s.slice(0, -1); return s + '…'; }
  function card(x, y, l1, l2, a, tag, nostem) {
    var small = W < 640, w = small ? 190 : 250, h = l2 ? (small ? 48 : 54) : 32, pad = 10;
    var bx = Math.max(8, Math.min(W - w - 8, x - w / 2)), by = y - h - 18; if (by < 8) by = y + 18;
    g.save(); g.globalAlpha = a; g.direction = DIR; var R = DIR === 'rtl'; g.textAlign = R ? 'right' : 'left';
    g.shadowColor = dark ? 'rgba(0,0,0,.5)' : 'rgba(15,23,42,.18)'; g.shadowBlur = 18; g.fillStyle = dark ? 'rgba(6,22,40,.92)' : 'rgba(255,255,255,.97)'; rr(bx, by, w, h, 10); g.fill(); g.shadowBlur = 0;
    g.strokeStyle = 'rgba(' + LIME + ',.6)'; g.lineWidth = 1; g.stroke();
    if (!nostem) { g.strokeStyle = 'rgba(' + LIME + ',.5)'; g.beginPath(); g.moveTo(x, y); g.lineTo(x, by < y ? by + h : by); g.stroke(); }
    var tx = R ? bx + w - pad : bx + pad;
    if (tag) { g.font = '700 10px ' + FONT; var tw = g.measureText(tag).width + 12, tg = R ? bx + pad : bx + w - pad - tw; g.fillStyle = 'rgba(' + LIME + ',.95)'; rr(tg, by + 9, tw, 16, 8); g.fill(); g.fillStyle = '#06210A'; g.textAlign = 'center'; g.fillText(tag, tg + tw / 2, by + 21); g.textAlign = R ? 'right' : 'left'; }
    g.font = '700 ' + (small ? 11.5 : 12.5) + 'px ' + FONT; g.fillStyle = dark ? '#EAF6FF' : '#0F172A'; g.fillText(fit(l1, w - pad * 2 - (tag ? 50 : 0)), tx, by + 21);
    if (l2) { g.font = '500 ' + (small ? 10.5 : 11.5) + 'px ' + FONT; g.fillStyle = dark ? 'rgba(210,228,245,.78)' : '#475569'; g.fillText(fit(l2, w - pad * 2), tx, by + 40); }
    g.restore();
  }

  function badge(s, on, a) {
    var small = W < 640, r = small ? 17 : 22; g.globalAlpha = a * (small && !on ? .55 : 1);
    g.strokeStyle = 'rgba(' + LIME + ',' + (on ? .8 : .4) + ')'; g.lineWidth = 1; g.setLineDash([3, 4]); g.beginPath(); g.moveTo(s.ax, s.ay); g.lineTo(s.bx, s.by); g.stroke(); g.setLineDash([]);
    g.save(); g.translate(s.bx, s.by); var sc = on ? 1.08 : 1; g.scale(sc, sc);
    g.shadowColor = 'rgba(' + LIME + ',' + (on ? .9 : .4) + ')'; g.shadowBlur = on ? 22 : 10;
    g.fillStyle = dark ? 'rgba(4,18,34,.92)' : '#fff'; g.beginPath(); g.arc(0, 0, r, 0, 7); g.fill();
    g.lineWidth = on ? 2 : 1.4; g.strokeStyle = 'rgba(' + LIME + ',' + (on ? 1 : .75) + ')'; g.stroke(); g.shadowBlur = 0;
    if (s.p) { var m = r / 17 * .62; g.save(); g.scale(m, m); g.translate(-12, -12); g.lineWidth = 1.8; g.lineCap = 'round'; g.lineJoin = 'round'; g.strokeStyle = dark ? (on ? '#D8F2A8' : '#B8E36B') : '#4D7C0F'; g.stroke(s.p); g.restore(); }
    g.font = '600 ' + (small ? 11 : 12.5) + 'px ' + FONT; g.textAlign = 'center';
    var lw = g.measureText(s.n).width + 12; g.fillStyle = dark ? 'rgba(5,14,30,.85)' : 'rgba(255,255,255,.9)'; rr(-lw / 2, r + 3, lw, 17, 8); g.fill(); g.fillStyle = dark ? 'rgba(232,241,248,' + (on ? 1 : .8) + ')' : 'rgba(15,23,42,' + (on ? 1 : .75) + ')'; g.fillText(s.n, 0, r + 15); g.globalAlpha = 1; g.restore();
  }

  var feedI = 0, live = null;
  function nextFeed(t) { for (var n = 0; n < FEED.length; n++) { var f = FEED[feedI++ % FEED.length]; if (CO[f[0]]) { live = { c: CO[f[0]], title: f[1], t0: t }; return; } } }

  function draw(now) {
    if (!calm) requestAnimationFrame(draw);
    if (!bg || (!visible && !calm)) return;
    if (!born) born = now;
    var t = calm ? 99 : (now - born) / 1000, dt = Math.min(.05, last ? (now - last) / 1000 : .016); last = now;
    var intro = Math.min(1, t / 1.8), ease = 1 - Math.pow(1 - intro, 3);
    var tx = mouse ? (mouse.x - W / 2) / W * -14 : 0, ty = mouse ? (mouse.y - H / 2) / H * -10 : 0; sm.x += (tx - sm.x) * .06; sm.y += (ty - sm.y) * .06;
    g.setTransform(dpr, 0, 0, dpr, 0, 0); g.clearRect(0, 0, W, H); g.translate(sm.x, sm.y);
    g.save(); if (intro < 1) { g.beginPath(); g.arc(W / 2, H / 2, Math.hypot(W, H) / 2 * ease + 1, 0, 7); g.clip(); }
    g.globalAlpha = .95; g.drawImage(bg, 0, 0, W, H); g.restore(); g.globalAlpha = 1;
    if (intro < 1) { g.strokeStyle = 'rgba(' + LIME + ',' + (.5 * (1 - intro)) + ')'; g.lineWidth = 2; g.beginPath(); g.arc(W / 2, H / 2, Math.hypot(W, H) / 2 * ease, 0, 7); g.stroke(); }
    var hov = mouse ? countryAt(mouse.x - sm.x, mouse.y - sm.y) : null;
    [hov, live && live.c].forEach(function (c, i) { if (!c || (i && c === hov)) return;
      var a = i ? Math.max(0, Math.sin(Math.min(1, (t - live.t0) / 3.4) * Math.PI)) * .6 : 1;
      g.save(); g.translate(ox, oy); g.scale(k, k); g.globalAlpha = a; g.fillStyle = 'rgba(' + LIME + ',' + (i ? .16 : .24) + ')'; g.fill(c.path);
      g.shadowColor = 'rgba(' + LIME + ',.9)'; g.shadowBlur = 12; g.strokeStyle = 'rgba(' + LIME + ',.9)'; g.lineWidth = 1.3 / k; g.stroke(c.path); g.restore(); });
    g.lineWidth = .8; links.forEach(function (l) { var a = nodes[l[0]], b = nodes[l[1]], v = Math.max(0, Math.min(1, (ease - Math.max(a.d, b.d) * .8) * 4)); if (!v) return;
      g.strokeStyle = 'rgba(' + (a.lime || b.lime ? LIME : BLUE) + ',' + ((dark ? .22 : .3) * v) + ')'; g.beginPath(); g.moveTo(a.x, a.y); g.lineTo(a.x + (b.x - a.x) * v, a.y + (b.y - a.y) * v); g.stroke(); });
    if (mouse) nodes.forEach(function (n) { var d = Math.hypot(n.x - mouse.x + sm.x, n.y - mouse.y + sm.y); if (d < 170) { g.strokeStyle = 'rgba(' + LIME + ',' + (.6 * (1 - d / 170)) + ')'; g.beginPath(); g.moveTo(mouse.x - sm.x, mouse.y - sm.y); g.lineTo(n.x, n.y); g.stroke(); } });
    if (intro >= 1) pulses.forEach(function (p) { if (!calm) { p.t += p.v * dt; if (p.t > 1) { p.t = 0; p.e = (p.e + 11) % links.length; } }
      var a = nodes[links[p.e][0]], b = nodes[links[p.e][1]], x = a.x + (b.x - a.x) * p.t, y = a.y + (b.y - a.y) * p.t;
      g.strokeStyle = 'rgba(' + LIME + ',.4)'; g.lineWidth = 1.4; g.beginPath(); g.moveTo(x, y); g.lineTo(x - (b.x - a.x) * .12, y - (b.y - a.y) * .12); g.stroke();
      g.fillStyle = dark ? 'rgba(244,255,227,.95)' : '#65A30D'; g.shadowColor = 'rgba(' + LIME + ',1)'; g.shadowBlur = 8; g.beginPath(); g.arc(x, y, 1.7, 0, 7); g.fill(); g.shadowBlur = 0; });
    nodes.forEach(function (n) { var v = Math.max(0, Math.min(1, (ease - n.d * .8) * 5)); if (!v) return;
      var tw = calm ? .7 : .45 + .55 * Math.max(0, Math.sin(t * 1.6 + n.ph)), near = mouse ? Math.max(0, 1 - Math.hypot(n.x - mouse.x + sm.x, n.y - mouse.y + sm.y) / 150) : 0;
      g.fillStyle = (n.lime ? (dark ? 'rgba(184,227,107,' : 'rgba(101,163,13,') : (dark ? 'rgba(159,210,255,' : 'rgba(37,99,235,')) + Math.min(1, tw + near) * v + ')'; g.shadowColor = n.lime ? '#8DC63F' : '#5FA8E0'; g.shadowBlur = 6 + tw * 8;
      g.beginPath(); g.arc(n.x, n.y, (1.8 + tw * 1.6 + near * 2.5) * (v < 1 ? 1 + (1 - v) * 2 : 1), 0, 7); g.fill(); });
    g.shadowBlur = 0;
    if (intro >= 1) {
      var st = t - 1.8, cur = Math.floor(st / 2.2) % SECT.length, ph = (st % 2.2) / 2.2, s = SECT[cur], nx = s.next, ba = Math.min(1, st / .8);
      g.strokeStyle = 'rgba(' + LIME + ',' + (.55 * Math.sin(ph * Math.PI)) + ')'; g.lineWidth = 1.2; g.beginPath(); g.moveTo(s.bx, s.by);
      var cxp = (s.bx + nx.bx) / 2, cyp = Math.min(s.by, nx.by) - 60; g.quadraticCurveTo(cxp, cyp, nx.bx, nx.by); g.stroke();
      var u = ph, ix = (1 - u) * (1 - u) * s.bx + 2 * (1 - u) * u * cxp + u * u * nx.bx, iy = (1 - u) * (1 - u) * s.by + 2 * (1 - u) * u * cyp + u * u * nx.by;
      g.fillStyle = dark ? '#F4FFE3' : '#65A30D'; g.shadowColor = 'rgba(' + LIME + ',1)'; g.shadowBlur = 12; g.beginPath(); g.arc(ix, iy, 2.4, 0, 7); g.fill(); g.shadowBlur = 0;
      SECT.forEach(function (q, i) { badge(q, i === cur || (mouse && Math.hypot(q.bx - mouse.x + sm.x, q.by - mouse.y + sm.y) < 44), ba); });
    }
    if (intro >= 1 && !calm && FEED.length && (!live || t - live.t0 > 3.4)) nextFeed(t);
    if (live) { var lt = t - live.t0, m = P(live.c.m);
      for (var w = 0; w < 3; w++) { var q = ((lt * .9 + w / 3) % 1); g.strokeStyle = 'rgba(' + LIME + ',' + (.7 * (1 - q)) + ')'; g.lineWidth = 1.5; g.beginPath(); g.arc(m[0], m[1], 4 + q * 34, 0, 7); g.stroke(); }
      g.fillStyle = dark ? '#D8F2A8' : '#65A30D'; g.beginPath(); g.arc(m[0], m[1], 3.2, 0, 7); g.fill();
      if (!hov || hov !== live.c) { var ca = Math.max(0, Math.min(1, lt / .35, (3.4 - lt) / .4)); var fy = Math.min(H - 4, oy + D.h * k + 72) + (1 - Math.min(1, lt / .35)) * 8, fx = Math.max(130, Math.min(W - 130, m[0])); // الكارت ثابت تحت الخريطة عشان مايغطيش القطاعات
        g.save(); g.globalAlpha = ca * .6; g.strokeStyle = 'rgba(' + LIME + ',.7)'; g.setLineDash([2, 4]); g.beginPath(); g.moveTo(m[0], m[1]); g.lineTo(fx, fy - 58); g.stroke(); g.restore();
        card(fx, fy, live.title, NAMES[live.c.c] || live.c.c, ca, NEW, 1); } }
    if (hov) { var hm = P(hov.m), n = CNT[hov.c] || 0; card(hm[0], hm[1], NAMES[hov.c] || hov.c, n ? n.toLocaleString(DIR === 'rtl' ? 'ar-EG' : 'en-US') + ' ' + UNIT : '', 1, ''); }
  }

  function at(e) { var r = cv.getBoundingClientRect(); mouse = { x: e.clientX - r.left, y: e.clientY - r.top }; if (calm) draw(performance.now()); }
  box.addEventListener('pointermove', at); box.addEventListener('pointerdown', at); box.addEventListener('pointerleave', function () { mouse = null; if (calm) draw(performance.now()); });

  var counted = false;
  function countUp() { if (counted || calm) return; counted = true;
    [].forEach.call(document.querySelectorAll('[data-amc]'), function (el) { var to = +el.getAttribute('data-amc') || 0, sfx = el.getAttribute('data-sfx') || '', t0 = performance.now();
      (function step(n) { var p = Math.min(1, (n - t0) / 1600), v = Math.round(to * (1 - Math.pow(1 - p, 3))); el.textContent = v.toLocaleString('en-US') + (p === 1 ? sfx : ''); if (p < 1) requestAnimationFrame(step); })(t0); }); }

  if (window.IntersectionObserver) new IntersectionObserver(function (es) { visible = es[0].isIntersecting; if (visible) countUp(); }, { threshold: .2 }).observe(box);
  else visible = true;
  layout(); addEventListener('resize', layout); if (window.ResizeObserver) new ResizeObserver(layout).observe(box);
  new MutationObserver(layout).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] }); // تبديل الثيم
  if (!calm) requestAnimationFrame(draw);
})();
