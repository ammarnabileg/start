/* خريطة الوطن العربي الحيّة: حدود متوهجة، مدن بتلمع، نبضات ماشية على الخطوط، خيوط تتبع المؤشر، وقطاعات بتنور واحدة ورا التانية */
(function () {
  var cv = document.getElementById('amap'), D = window.ARABMAP; if (!cv || !cv.getContext || !D) return;
  var box = cv.parentNode, g = cv.getContext('2d'), W, H, dpr, k, ox, oy, bg, nodes = [], links = [], pulses = [], mouse = null, start = performance.now();
  var calm = matchMedia('(prefers-reduced-motion: reduce)').matches, visible = true;
  var BLUE = '95,168,224', LIME = '141,198,63';
  // القطاعات: [الاسم، مدينة الارتكاز (طول/عرض)، مكان الأيقونة (وحدات الخريطة)، أيقونة 24×24]
  var SECT = [
    ['تقنية', 46.7, 24.7, [700, 440], 'M7 7h10v10H7zM10 2v5M14 2v5M10 17v5M14 17v5M2 10h5M2 14h5M17 10h5M17 14h5'],
    ['إنشاءات', 55.3, 25.2, [930, 300], 'M3 21h18M5 21V9l7-5 7 5v12M9 21v-6h6v6'],
    ['طاقة', 47.98, 29.37, [860, 110], 'M13 2L4 14h7l-1 8 9-12h-7z'],
    ['صحة', 31.24, 30.04, [500, 90], 'M9 3h6v6h6v6h-6v6H9v-6H3V9h6z'],
    ['تجارة', -7.59, 33.57, [60, 120], 'M2 4h3l2.5 11h11l2-8H6.5M9 20h.01M18 20h.01'],
    ['زراعة', 32.53, 15.5, [420, 560], 'M12 21V10M12 10C12 6 9 4 5 4c0 4 3 6 7 6zM12 14c0-4 3-6 7-6 0 4-3 6-7 6z'],
    ['خدمات', 45.03, 12.8, [800, 640], 'M3 8h18v12H3zM9 8V5h6v3M3 13h18']
  ].map(function (s) { var p; try { p = new Path2D(s[4]); } catch (e) { p = null; }
    return { n: s[0], a: [Math.round((s[1] + 18) * D.w / 78), Math.round((38 - s[2]) * D.w / 78 * 1.08)], b: s[3], p: p }; });
  function P(q) { return [ox + q[0] * k, oy + q[1] * k]; }

  function layout() {
    var r = box.getBoundingClientRect(); if (r.width < 40 || r.height < 40) { bg = null; return; }
    dpr = Math.min(window.devicePixelRatio || 1, 2); W = r.width; H = r.height;
    cv.width = W * dpr; cv.height = H * dpr; g.setTransform(dpr, 0, 0, dpr, 0, 0);
    k = Math.min(W * 0.94 / D.w, H * 0.9 / D.h); ox = (W - D.w * k) / 2; oy = (H - D.h * k) / 2;
    // الخريطة نفسها مرسومة مرة واحدة على كانفاس مخفي
    bg = document.createElement('canvas'); bg.width = W * dpr; bg.height = H * dpr; var o = bg.getContext('2d'); o.setTransform(dpr, 0, 0, dpr, 0, 0); o.lineJoin = 'round';
    o.beginPath(); D.p.forEach(function (s) { for (var i = 0; i < s.length; i += 2) { var q = P([s[i], s[i + 1]]); i ? o.lineTo(q[0], q[1]) : o.moveTo(q[0], q[1]); } o.closePath(); });
    o.fillStyle = 'rgba(14,58,99,.38)'; o.fill();
    o.shadowColor = 'rgba(' + BLUE + ',.75)'; o.shadowBlur = 14; o.strokeStyle = 'rgba(' + BLUE + ',.6)'; o.lineWidth = 1.1; o.stroke();
    o.shadowBlur = 0; o.strokeStyle = 'rgba(' + BLUE + ',.2)'; o.lineWidth = .7; o.stroke();
    nodes = D.c.map(function (c, i) { var q = P(c); return { x: q[0], y: q[1], ph: i * 1.7, lime: i % 3 === 0 }; });
    SECT.forEach(function (s, i) { var a = P(s.a), b = P(s.b); s.ax = a[0]; s.ay = a[1];
      s.bx = Math.max(28, Math.min(W - 28, b[0])); s.by = Math.max(30, Math.min(H - 34, b[1])); s.next = SECT[(i + 1) % SECT.length];
      nodes.push({ x: s.ax, y: s.ay, ph: 0, lime: true }); });
    // كل مدينة بتتوصل بأقرب 3
    links = []; var seen = {};
    nodes.forEach(function (a, i) { nodes.map(function (b, j) { return { j: j, d: Math.hypot(a.x - b.x, a.y - b.y) }; }).filter(function (e) { return e.j !== i; })
      .sort(function (p, q) { return p.d - q.d; }).slice(0, 3).forEach(function (e) { var key = Math.min(i, e.j) + '-' + Math.max(i, e.j); if (!seen[key]) { seen[key] = 1; links.push([i, e.j]); } }); });
    pulses = []; for (var n = 0; n < Math.min(30, links.length); n++) pulses.push({ e: (n * 7) % links.length, t: (n * .37) % 1, v: .25 + (n % 5) * .07 });
    if (calm) draw(start + 1500);
  }

  function badge(s, on) {
    var small = W < 640, r = small ? 17 : 22; g.globalAlpha = small && !on ? .55 : 1;
    g.strokeStyle = 'rgba(' + LIME + ',' + (on ? .7 : .3) + ')'; g.lineWidth = 1; g.setLineDash([3, 4]); g.beginPath(); g.moveTo(s.ax, s.ay); g.lineTo(s.bx, s.by); g.stroke(); g.setLineDash([]);
    g.save(); g.translate(s.bx, s.by);
    g.shadowColor = 'rgba(' + LIME + ',' + (on ? .9 : .4) + ')'; g.shadowBlur = on ? 22 : 10;
    g.fillStyle = 'rgba(4,18,34,.92)'; g.beginPath(); g.arc(0, 0, r, 0, 7); g.fill();
    g.lineWidth = on ? 2 : 1.4; g.strokeStyle = 'rgba(' + LIME + ',' + (on ? 1 : .75) + ')'; g.stroke(); g.shadowBlur = 0;
    if (s.p) { var m = r / 17 * .62; g.save(); g.scale(m, m); g.translate(-12, -12); g.lineWidth = 1.8; g.lineCap = 'round'; g.lineJoin = 'round'; g.strokeStyle = on ? '#D8F2A8' : '#B8E36B'; g.stroke(s.p); g.restore(); }
    g.font = '600 ' + (small ? 11 : 12.5) + 'px "IBM Plex Sans Arabic","Noto Kufi Arabic",Tahoma,sans-serif'; g.textAlign = 'center';
    g.fillStyle = 'rgba(232,241,248,' + (on ? 1 : .8) + ')'; g.fillText(s.n, 0, r + 15); g.globalAlpha = 1; g.restore();
  }

  function draw(now) {
    if (!bg || (!visible && !calm)) { if (!calm) requestAnimationFrame(draw); return; }
    var t = Math.max(0, (now - start) / 1000); g.clearRect(0, 0, W, H);
    g.globalAlpha = .95; g.drawImage(bg, 0, 0, W, H);
    g.lineWidth = .8; links.forEach(function (l) { var a = nodes[l[0]], b = nodes[l[1]]; g.strokeStyle = 'rgba(' + (a.lime || b.lime ? LIME : BLUE) + ',.22)'; g.beginPath(); g.moveTo(a.x, a.y); g.lineTo(b.x, b.y); g.stroke(); });
    if (mouse) nodes.forEach(function (n) { var d = Math.hypot(n.x - mouse.x, n.y - mouse.y); if (d < 170) { g.strokeStyle = 'rgba(' + LIME + ',' + (.55 * (1 - d / 170)) + ')'; g.beginPath(); g.moveTo(mouse.x, mouse.y); g.lineTo(n.x, n.y); g.stroke(); } });
    pulses.forEach(function (p) { if (!calm) { p.t += p.v * .016; if (p.t > 1) { p.t = 0; p.e = (p.e + 11) % links.length; } }
      var a = nodes[links[p.e][0]], b = nodes[links[p.e][1]]; g.fillStyle = 'rgba(244,255,227,.9)'; g.shadowColor = 'rgba(' + LIME + ',1)'; g.shadowBlur = 8;
      g.beginPath(); g.arc(a.x + (b.x - a.x) * p.t, a.y + (b.y - a.y) * p.t, 1.6, 0, 7); g.fill(); });
    g.shadowBlur = 0;
    nodes.forEach(function (n) { var tw = calm ? .7 : .45 + .55 * Math.max(0, Math.sin(t * 1.6 + n.ph)), near = mouse ? Math.max(0, 1 - Math.hypot(n.x - mouse.x, n.y - mouse.y) / 150) : 0;
      g.fillStyle = (n.lime ? 'rgba(184,227,107,' : 'rgba(159,210,255,') + Math.min(1, tw + near) + ')'; g.shadowColor = n.lime ? '#8DC63F' : '#5FA8E0'; g.shadowBlur = 6 + tw * 8;
      g.beginPath(); g.arc(n.x, n.y, 1.8 + tw * 1.6 + near * 2.5, 0, 7); g.fill(); });
    g.shadowBlur = 0; g.globalAlpha = 1;
    var cur = Math.floor(t / 2.2) % SECT.length, ph = (t % 2.2) / 2.2, s = SECT[cur], nx = s.next;
    g.strokeStyle = 'rgba(' + LIME + ',' + (.5 * Math.sin(ph * Math.PI)) + ')'; g.lineWidth = 1.2; g.beginPath(); g.moveTo(s.bx, s.by);
    g.quadraticCurveTo((s.bx + nx.bx) / 2, Math.min(s.by, nx.by) - 60, nx.bx, nx.by); g.stroke();
    SECT.forEach(function (q, i) { badge(q, i === cur || (mouse && Math.hypot(q.bx - mouse.x, q.by - mouse.y) < 44)); });
    if (!calm) requestAnimationFrame(draw);
  }

  function at(e) { var r = cv.getBoundingClientRect(); mouse = { x: e.clientX - r.left, y: e.clientY - r.top }; }
  box.addEventListener('pointermove', at); box.addEventListener('pointerdown', at); box.addEventListener('pointerleave', function () { mouse = null; });
  if (window.IntersectionObserver) new IntersectionObserver(function (es) { visible = es[0].isIntersecting; }).observe(box); // مابيرسمش وهو برّه الشاشة
  layout(); addEventListener('resize', layout); if (window.ResizeObserver) new ResizeObserver(layout).observe(box);
  if (!calm) requestAnimationFrame(draw);
})();
