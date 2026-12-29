/* المصمم الاحترافي (إضافات على designer.js):
 * خطوط إرشادية ولزق، تكبير بعجلة الماوس وتحريك بالمسطرة، محاذاة وتوزيع وتجميع، تأثيرات النص، فلاتر وأشكال الصور،
 * صفحات متعددة (كاروسيل)، تصميماتي، تصدير PNG/JPG/PDF، مقاس مخصص، ذكاء اصطناعي جوه المصمم، وقوالب إضافية */
(function () {
  var X = window.DZX; if (!X) return; var cv = X.cv, L = X.L, C = X.C, $ = function (id) { return document.getElementById(id); };
  var stage = $('dz-stage'), designId = 0, pages = [null], cur = 0, busy = false;
  function post(d) { var f = new FormData(); f.append('_csrf', C.csrf); Object.keys(d).forEach(function (k) { f.append(k, d[k]); }); return fetch(C.url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

  /* ---------- 1) خطوط إرشادية ولزق على النص والحواف والعناصر التانية ---------- */
  var guides = [];
  function edges(o) { var b = o.getBoundingRect(true, true); return { l: b.left, c: b.left + b.width / 2, r: b.left + b.width, t: b.top, m: b.top + b.height / 2, b: b.top + b.height, w: b.width, h: b.height }; }
  cv.on('object:moving', function (e) {
    var o = e.target, th = 7 / X.zoom, me = edges(o), W = X.W, H = X.H; guides = [];
    var xs = [0, W / 2, W], ys = [0, H / 2, H];
    cv.getObjects().forEach(function (x) { if (x === o || !x.visible || x.selectable === false || (o.type === 'activeSelection' && o.contains(x))) return; var e2 = edges(x); xs.push(e2.l, e2.c, e2.r); ys.push(e2.t, e2.m, e2.b); });
    var bx = null, by = null;
    [['l', 0], ['c', me.w / 2], ['r', me.w]].forEach(function (k) { xs.forEach(function (v) { var d = Math.abs(me[k[0]] - v); if (d < th && (!bx || d < bx.d)) bx = { d: d, v: v, off: k[1] }; }); });
    [['t', 0], ['m', me.h / 2], ['b', me.h]].forEach(function (k) { ys.forEach(function (v) { var d = Math.abs(me[k[0]] - v); if (d < th && (!by || d < by.d)) by = { d: d, v: v, off: k[1] }; }); });
    if (bx) { o.set('left', o.left + (bx.v - bx.off) - me.l); guides.push({ x: bx.v }); }
    if (by) { o.set('top', o.top + (by.v - by.off) - me.t); guides.push({ y: by.v }); }
    o.setCoords();
  });
  cv.on('mouse:up', function () { if (guides.length) { guides = []; cv.requestRenderAll(); } });
  cv.on('after:render', function () { if (!guides.length) return; var ctx = cv.getSelectionContext ? cv.contextTop : null; ctx = cv.contextTop; if (!ctx) return; cv.clearContext(ctx); var z = X.zoom;
    ctx.save(); ctx.strokeStyle = '#0CD273'; ctx.lineWidth = 1; ctx.setLineDash([4, 3]);
    guides.forEach(function (g) { ctx.beginPath(); if (g.x != null) { ctx.moveTo(g.x * z + 0.5, 0); ctx.lineTo(g.x * z + 0.5, X.H * z); } else { ctx.moveTo(0, g.y * z + 0.5); ctx.lineTo(X.W * z, g.y * z + 0.5); } ctx.stroke(); });
    ctx.restore(); });

  /* ---------- 2) تكبير بعجلة الماوس (Ctrl) وتحريك اللوحة بالمسطرة ---------- */
  stage.addEventListener('wheel', function (e) { if (!(e.ctrlKey || e.metaKey)) return; e.preventDefault(); X.setZoom(Math.max(0.05, Math.min(4, X.zoom * (e.deltaY < 0 ? 1.1 : 0.9)))); }, { passive: false });
  var space = false, pan = null;
  // المسافة تحرّك اللوحة، إلا إذا كان التركيز على زر أو حقل أو رابط (وظيفتها هناك الضغط)
  document.addEventListener('keydown', function (e) { var ae = document.activeElement; if (e.code === 'Space' && !window.dzTyping() && !(ae && ae.closest && ae.closest('button,a,input,select,textarea,summary,label,[role="button"],[role="radio"],[role="tab"]'))) { if (!space) { space = true; stage.style.cursor = 'grab'; cv.defaultCursor = 'grab'; cv.selection = false; } e.preventDefault(); } });
  document.addEventListener('keyup', function (e) { if (e.code === 'Space') { space = false; stage.style.cursor = ''; cv.defaultCursor = 'default'; cv.selection = true; } });
  cv.on('mouse:down', function (e) { if (space) { pan = { x: e.e.clientX, y: e.e.clientY, sl: stage.scrollLeft, st: stage.scrollTop }; cv.discardActiveObject(); } });
  cv.on('mouse:move', function (e) { if (pan) { stage.scrollLeft = pan.sl - (e.e.clientX - pan.x); stage.scrollTop = pan.st - (e.e.clientY - pan.y); } });
  cv.on('mouse:up', function () { pan = null; });

  /* ---------- 3) المحاذاة والتوزيع والتجميع ---------- */
  function align(k) {
    var a = cv.getActiveObject(); if (!a) return; var W = X.W, H = X.H;
    if (a.type === 'activeSelection' && /^(left|hcenter|right|top|vcenter|bottom|dh|dv)$/.test(k)) {
      var objs = a.getObjects(), bb = a.getBoundingRect(true, true); cv.discardActiveObject();
      var es = objs.map(function (o) { return { o: o, e: edges(o) }; });
      if (k === 'dh' || k === 'dv') { var h = k === 'dh'; es.sort(function (p, q) { return h ? p.e.l - q.e.l : p.e.t - q.e.t; });
        var tot = es.reduce(function (s, p) { return s + (h ? p.e.w : p.e.h); }, 0), span = h ? bb.width : bb.height, gap = (span - tot) / Math.max(1, es.length - 1), pos = h ? bb.left : bb.top;
        es.forEach(function (p) { if (h) p.o.set('left', p.o.left + pos - p.e.l); else p.o.set('top', p.o.top + pos - p.e.t); pos += (h ? p.e.w : p.e.h) + gap; p.o.setCoords(); }); }
      else es.forEach(function (p) { var e = p.e, o = p.o;
        if (k === 'left') o.set('left', o.left + bb.left - e.l); if (k === 'right') o.set('left', o.left + bb.left + bb.width - e.r); if (k === 'hcenter') o.set('left', o.left + bb.left + bb.width / 2 - e.c);
        if (k === 'top') o.set('top', o.top + bb.top - e.t); if (k === 'bottom') o.set('top', o.top + bb.top + bb.height - e.b); if (k === 'vcenter') o.set('top', o.top + bb.top + bb.height / 2 - e.m); o.setCoords(); });
      cv.setActiveObject(new fabric.ActiveSelection(objs, { canvas: cv }));
    } else { var e = edges(a);
      if (k === 'left') a.set('left', a.left - e.l); if (k === 'right') a.set('left', a.left + W - e.r); if (k === 'hcenter') a.set('left', a.left + W / 2 - e.c);
      if (k === 'top') a.set('top', a.top - e.t); if (k === 'bottom') a.set('top', a.top + H - e.b); if (k === 'vcenter') a.set('top', a.top + H / 2 - e.m); a.setCoords(); }
    cv.requestRenderAll(); X.snap();
  }
  document.addEventListener('click', function (e) { var b = e.target.closest('[data-align]'); if (b) align(b.dataset.align); });
  function multi() { var a = cv.getActiveObject(), m = a && a.type === 'activeSelection'; $('dz-multi').hidden = !m; if (m) { $('dz-p').hidden = true; $('dz-none').hidden = true; $('dz-mn').textContent = a.getObjects().length; }
    $('dz-ungroup').classList.toggle('hidden', !(a && a.type === 'group' && a.dzRole !== 'ph'));
    var ls = $('dz-ls'); if (ls && a && a.type === 'textbox') { ls.hidden = X.isAr(a.text); $('pp-cs').value = a.charSpacing || 0; }
    if (a && a.type === 'image') { var f = a.dzF || {}; document.querySelectorAll('[data-flt]').forEach(function (r) { r.value = f[r.dataset.flt] || 0; }); } }
  ['selection:created', 'selection:updated', 'selection:cleared'].forEach(function (ev) { cv.on(ev, function () { setTimeout(multi, 0); }); });

  /* ---------- 4) تأثيرات النص ---------- */
  function fx(k) { var o = cv.getActiveObject(); if (!o || o.type !== 'textbox') return; var col = typeof o.fill === 'string' ? o.fill : X.S;
    o.set({ stroke: null, strokeWidth: 0, backgroundColor: '', padding: 4 }); if (o.dzFill) { o.set('fill', o.dzFill); delete o.dzFill; col = o.fill; }
    if (k === 'outline') o.set({ stroke: X.isAr(o.text) ? '#ffffff' : X.S, strokeWidth: Math.max(2, o.fontSize * 0.06), paintFirst: 'stroke', strokeLineJoin: 'round' });
    if (k === 'box') o.set({ backgroundColor: X.A, padding: o.fontSize * 0.35 });
    if (k === 'grad') { o.dzFill = col; o.set('fill', new fabric.Gradient({ type: 'linear', gradientUnits: 'percentage', coords: { x1: 0, y1: 0, x2: 1, y2: 1 }, colorStops: [{ offset: 0, color: X.P }, { offset: 1, color: X.A }] })); }
    cv.requestRenderAll(); X.snap(); }
  document.addEventListener('click', function (e) { var b = e.target.closest('[data-fx]'); if (b) fx(b.dataset.fx); });
  $('pp-cs').addEventListener('input', function () { var o = cv.getActiveObject(); if (o) { o.set('charSpacing', +this.value); cv.requestRenderAll(); } }); $('pp-cs').addEventListener('change', X.snap);

  /* ---------- 5) الصور: فلاتر، شكل، قلب، تبديل ---------- */
  var F = fabric.Image.filters;
  function filters(o) { var f = o.dzF || {}, list = [];
    if (f.br) list.push(new F.Brightness({ brightness: +f.br })); if (f.ct) list.push(new F.Contrast({ contrast: +f.ct })); if (f.sa) list.push(new F.Saturation({ saturation: +f.sa })); if (+f.bl) list.push(new F.Blur({ blur: +f.bl }));
    if (+f.vb) list.push(new F.Vibrance({ vibrance: +f.vb })); if (+f.hu) list.push(new F.HueRotation({ rotation: +f.hu })); if (+f.no) list.push(new F.Noise({ noise: +f.no })); if (+f.px > 1) list.push(new F.Pixelate({ blocksize: +f.px }));
    if (+f.sh) list.push(new F.Convolute({ matrix: [0, -f.sh, 0, -f.sh, 1 + 4 * f.sh, -f.sh, 0, -f.sh, 0] }));
    if (f.p && F[{ vintage: 'Vintage', polaroid: 'Polaroid', kodachrome: 'Kodachrome', technicolor: 'Technicolor', brownie: 'Brownie', invert: 'Invert', bw: 'BlackWhite' }[f.p]]) list.push(new F[{ vintage: 'Vintage', polaroid: 'Polaroid', kodachrome: 'Kodachrome', technicolor: 'Technicolor', brownie: 'Brownie', invert: 'Invert', bw: 'BlackWhite' }[f.p]]());
    if (f.p === 'gray') list.push(new F.Grayscale()); if (f.p === 'sepia') list.push(new F.Sepia());
    if (f.p === 'warm') list.push(new F.ColorMatrix({ matrix: [1.1, 0, 0, 0, 0.03, 0, 1, 0, 0, 0.01, 0, 0, 0.85, 0, 0, 0, 0, 0, 1, 0] }));
    if (f.p === 'cool') list.push(new F.ColorMatrix({ matrix: [0.9, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1.12, 0, 0.03, 0, 0, 0, 1, 0] }));
    if (f.p === 'vivid') list.push(new F.Saturation({ saturation: 0.35 }), new F.Contrast({ contrast: 0.12 }));
    o.filters = list; o.applyFilters(); cv.requestRenderAll(); }
  document.querySelectorAll('[data-flt]').forEach(function (r) { r.addEventListener('input', function () { var o = cv.getActiveObject(); if (!o || o.type !== 'image') return; o.dzF = Object.assign({}, o.dzF, { [r.dataset.flt]: +r.value }); filters(o); }); r.addEventListener('change', X.snap); });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-preset]'); var o = cv.getActiveObject();
    if (b && o && o.type === 'image') { o.dzF = b.dataset.preset === 'none' ? {} : Object.assign({}, o.dzF, { p: b.dataset.preset }); filters(o); X.snap(); multi(); return; }
    b = e.target.closest('[data-mask]'); if (b && o && o.type === 'image') { var w = o.width, h = o.height, m = b.dataset.mask;
      o.clipPath = m === 'none' ? null : m === 'circle' ? new fabric.Circle({ radius: Math.min(w, h) / 2, originX: 'center', originY: 'center' }) : new fabric.Rect({ width: w, height: h, rx: Math.min(w, h) * 0.12, ry: Math.min(w, h) * 0.12, originX: 'center', originY: 'center' });
      o.dirty = true; cv.requestRenderAll(); X.snap(); }
  });
  var MORE = {
    flipx: function () { var o = cv.getActiveObject(); if (o) { o.set('flipX', !o.flipX); cv.requestRenderAll(); X.snap(); } },
    flipy: function () { var o = cv.getActiveObject(); if (o) { o.set('flipY', !o.flipY); cv.requestRenderAll(); X.snap(); } },
    replaceimg: function () { var o = cv.getActiveObject(); if (!o || !window.mediaPick) return; window.mediaPick({ accept: 'image', multiple: false }).then(function (fs) { if (!fs || !fs[0]) return;
      // الصورة الجديدة تأخذ مساحة القديمة وشكلها ومكانها بالضبط (تغطية من المنتصف)
      var bw = o.getScaledWidth(), bh = o.getScaledHeight(), ct = o.getCenterPoint(), k0x = o.scaleX, k0y = o.scaleY;
      o.setSrc(fs[0].url, function (im, err) { var el = o._originalElement || o.getElement(); if (err || !el) return X.toast(L.err, 'error');
        var nw = el.naturalWidth || el.width, nh = el.naturalHeight || el.height, k = Math.max(bw / nw, bh / nh), w1 = bw / k, h1 = bh / k, cx = (nw - w1) / 2, cy = (nh - h1) / 2, c = o.clipPath;
        o.set({ width: w1, height: h1, cropX: cx, cropY: cy, scaleX: k, scaleY: k });
        o.dzCrop = { l: cx / nw * 100, r: cx / nw * 100, t: cy / nh * 100, b: cy / nh * 100 };
        if (c && !c.absolutePositioned) { var rx = k0x / k, ry = k0y / k; c.set({ left: (c.left || 0) * rx, top: (c.top || 0) * ry }); if (c.type === 'circle') c.set({ radius: c.radius * rx }); else c.set({ width: c.width * rx, height: c.height * ry, rx: (c.rx || 0) * rx, ry: (c.ry || 0) * ry }); }
        o.setPositionByOrigin(ct, 'center', 'center'); o.dirty = true; o.setCoords(); if (o.dzF) filters(o); cv.requestRenderAll(); X.snap(); }, { crossOrigin: 'anonymous' }); }); },
    group: function () { var a = cv.getActiveObject(); if (a && a.type === 'activeSelection') { a.toGroup(); cv.requestRenderAll(); X.snap(); multi(); X.sync(); } },
    ungroup: function () { var a = cv.getActiveObject(); if (a && a.type === 'group') { a.toActiveSelection(); cv.requestRenderAll(); X.snap(); multi(); } }
  };

  /* ---------- 6) الصفحات (كاروسيل) ---------- */
  var thumbing = false, uid = 0; // رسم المعاينة نفسه يطلق after:render، فنتجاهله حتى لا تدور الحلقة بلا نهاية
  function pageThumb() { thumbing = true; try { var z = X.zoom; return cv.toDataURL({ format: 'jpeg', quality: 0.6, multiplier: 120 / (X.W * z) }); } catch (e) { return ''; } finally { thumbing = false; } }
  function pg(j, t) { return { j: j, t: t || '', u: ++uid, h: null }; }
  function thumbCur() { var p = pages[cur] || (pages[cur] = pg(null)); p.t = pageThumb(); return p; }
  // كل صفحة تحتفظ بسجل التراجع الخاص بها
  function storeCur() { X.flush(); var p = thumbCur(); p.j = X.json(); p.h = X.hist; return p; }
  // معاينة صفحة غير معروضة، دون لمس اللوحة
  function thumbOf(j) { return new Promise(function (res) { try { var d = JSON.parse(j), sc = new fabric.StaticCanvas(null, { width: d.w, height: d.h, renderOnAddRemove: false }), end = function (v) { clearTimeout(t); try { sc.dispose(); } catch (e) {} res(v); }, t = setTimeout(function () { end(''); }, 15000);
    sc.loadFromJSON(d.c, function () { try { sc.renderAll(); end(sc.toDataURL({ format: 'jpeg', quality: 0.6, multiplier: 120 / d.w })); } catch (e) { end(''); } }); } catch (e) { res(''); } }); }
  function fillThumbs() { var g0 = gen, q = pages.filter(function (p, i) { return p && p.j && !p.t && i !== cur; }); (function next() { var p = q.shift(); if (!p || g0 !== gen) return; thumbOf(p.j).then(function (t) { p.t = t; if (t && g0 === gen) drawPages(); next(); }); })(); }
  function drawPages() { var box = $('dz-pages'), fi = box.contains(document.activeElement) && document.activeElement.closest('[data-pg]'), foc = fi ? 1 : 0;
    box.innerHTML = pages.map(function (p, i) { return '<div class="dz-pg' + (i === cur ? ' on' : '') + '" data-pg="' + i + '"><button type="button" class="dz-pg-n" aria-label="' + esc(L.pageN.replace('%s', i + 1)) + '"' + (i === cur ? ' aria-current="page"' : '') + '>' + (i + 1) + '</button>' + (p && p.t ? '<img src="' + p.t + '" alt="">' : '') +
      (pages.length > 1 ? '<button type="button" class="dz-pg-x" data-pgdel="' + i + '" title="' + esc(L.delPage) + '" aria-label="' + esc(L.delPage + ' ' + (i + 1)) + '">×</button>' : '') + '<button type="button" class="dz-pg-d" data-pgdup="' + i + '" title="' + esc(L.dupPage) + '" aria-label="' + esc(L.dupPage + ' ' + (i + 1)) + '">⧉</button></div>'; }).join('');
    if (foc) { var n = box.querySelector('.dz-pg.on .dz-pg-n'); if (n) n.focus({ preventScroll: true }); } }
  // عرض صفحة دون عدّ ذلك تعديلًا ودون مسح سجل التراجع
  function show(i, cb) { cur = i; var p = pages[i]; busy = true;
    var done = function () { busy = false; if (p && p.h) X.hist = p.h; else X.resetHist(); drawPages(); if (cb) cb(); };
    if (p && p.j) X.load(p.j, done); else { X.setLock(true); cv.clear(); cv.setBackgroundColor('#ffffff', function () {}); X.setLock(false); cv.requestRenderAll(); if (!p) pages[i] = pg(null); done(); } }
  function go(i, cb) { if (i === cur || busy || !(i in pages)) return; storeCur(); show(i, cb); }
  var undoPg = null;
  function delPage(i) { if (busy || pages.length < 2) return; storeCur(); var p = pages.splice(i, 1)[0], n = Math.min(cur > i || cur === pages.length ? Math.max(0, cur - 1) : cur, pages.length - 1), g0 = gen;
    var after = function () { X.mark(); if (undoPg) undoPg(); var bar = document.createElement('div'); bar.className = 'dz-undo'; bar.setAttribute('role', 'status'); bar.innerHTML = '<span>' + esc(L.pageGone) + '</span><button type="button">' + esc(L.undoDel) + '</button>'; $('dz-pages').parentNode.insertBefore(bar, $('dz-pages'));
      var end = function () { clearTimeout(t); bar.remove(); undoPg = null; }, t = setTimeout(end, 8000); undoPg = end;
      bar.querySelector('button').addEventListener('click', function () { if (busy) return; end(); if (g0 !== gen) return; storeCur(); var at = Math.min(i, pages.length); pages.splice(at, 0, p); show(at, X.mark); }); };
    if (cur === i) show(n, after); else { cur = n; drawPages(); after(); } }
  $('dz-pages').addEventListener('click', function (e) {
    var d = e.target.closest('[data-pgdel]'); if (d) { e.stopPropagation(); if (busy) return; var i = +d.dataset.pgdel; return window.dzAsk(L.delPageQ, { danger: true, title: L.delPageT, ok: L.del }).then(function (ok) { if (ok) delPage(i); }); }
    var u = e.target.closest('[data-pgdup]'); if (u) { e.stopPropagation(); if (busy || full()) return; storeCur(); var k = +u.dataset.pgdup, s = pages[k]; pages.splice(k + 1, 0, pg(s && s.j, s && s.t)); if (k < cur) cur++; if (k + 1 === cur) return show(cur, X.mark); go(k + 1, X.mark); return; } // الصفحة الحالية اتزحزحت
    var p = e.target.closest('[data-pg]'); if (p) go(+p.dataset.pg); });
  function full() { if (pages.length < 30) return false; X.toast(L.maxPages, 'error'); return true; } // حد الخادم 30 صفحة
  MORE.addpage = function () { if (busy || full()) return; storeCur(); pages.splice(cur + 1, 0, pg(null)); go(cur + 1, X.mark); };
  cv.on('after:render', function () { if (thumbing) return; clearTimeout(drawPages.t); drawPages.t = setTimeout(function () { if (busy) return; var p = thumbCur(), im = document.querySelector('.dz-pg[data-pg="' + cur + '"] img'); if (im) im.src = p.t; else drawPages(); }, 700); });
  window.dzRefitPages = function (fn) { pages.forEach(function (p, i) { if (i !== cur && p && p.j) { p.j = fn(p.j); p.t = ''; p.h = null; } }); setTimeout(fillThumbs, 0); };

  /* ---------- 7) تصميماتي ---------- */
  function allPages() { storeCur(); return pages.map(function (p) { return p && p.j ? p.j : null; }).filter(Boolean); }
  var saving = false, rev = '', openBy = '', canSave = true, okOther = false, autoT = 0;
  var gen = 0; // بيزيد مع فتح/إنشاء تصميم: رد حفظ قديم مايغيّرش التصميم المفتوح
  function fresh() { gen++; designId = 0; rev = ''; openBy = ''; canSave = true; okOther = false; clearTimeout(autoT); if (undoPg) undoPg(); }
  window.dzCloudId = function () { return designId; };
  // المسودة المحلية: كل الصفحات مع هوية المشروع، ليكمل الحفظ عليه لا على نسخة جديدة
  window.dzDraft = function () { return JSON.stringify({ v: 2, name: $('dz-name').value, cur: cur, id: designId, rev: rev, by: openBy, canSave: canSave, pages: pages.map(function (p, i) { return i === cur && !busy ? X.json() : p && p.j; }) }); };
  function loadDraft(d) { fresh(); designId = +d.id || 0; rev = d.rev || ''; openBy = d.by || ''; canSave = d.canSave !== false; pages = (d.pages || []).map(function (j) { return pg(j); }); if (!pages.length) pages = [null]; if (d.name) $('dz-name').value = d.name;
    show(Math.min(Math.max(0, +d.cur || 0), pages.length - 1), function () { window.dzTouched = true; window.dzDirty = true; $('dz-saved').textContent = designId ? L.unsaved : L.draft; fillThumbs(); window.dzAuto(); }); }
  function stamp() { var d = new Date(), h; try { h = d.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', timeZone: L.tz || undefined }); } catch (e) { h = d.toTimeString().slice(0, 5); } $('dz-saved').textContent = L.cloudAt.replace('%s', h); } // بتوقيت الشركة، كما في «مشاريعي»
  // حفظ تلقائي في مشاريعي بعد توقف التعديل (للمشاريع المحفوظة التي تملك تعديلها)
  window.dzAuto = function () { clearTimeout(autoT); if (!designId || !canSave || (openBy && !okOther)) return; autoT = setTimeout(function () { if (!window.dzDirty) return; if (saving || busy) return window.dzAuto(); saveDesign(true); }, 20000); };
  var rk = {}; // معرّف الحفظ الأول لكل مشروع جديد
  var renP = null; // إعادة تسمية جارية: الحفظ ينتظر رقم نسختها، وإلا ظنّ الخادم أن شخصًا آخر عدّل المشروع
  function saveDesign(silent, force) { if (saving) return; silent = silent === true; if (renP) { var gR = gen; renP.then(function () { if (gR === gen) saveDesign(silent, force); }); return; } if (busy) return silent ? null : X.toast(L.waitLoad, 'info');
    if (designId && openBy && canSave && !okOther && !silent) return window.dzAsk(L.otherQ.replace('%s', openBy), { title: L.otherT, ok: L.lSave }).then(function (ok) { if (ok) { okOther = true; saveDesign(false, force); } });
    saving = true; var g0 = gen, b = document.querySelector('[data-cmd="dsave"]'), end = function () { saving = false; b.disabled = false; }, ps = allPages(), q0 = window.dzSeq; b.disabled = true;
    // فشل الحفظ التلقائي يظهر في الشريط ويُعاد لاحقًا
    var fail = function (m) { if (silent) { if (g0 === gen) { $('dz-saved').textContent = L.autoFail; window.dzAuto(); } } else X.toast(m || L.err, 'error'); };
    post({ action: 'dsave', id: designId, name: $('dz-name').value, w: X.W, h: X.H, pages: ps.length, data: JSON.stringify({ v: 2, pages: ps }), thumb: (pages[0] && pages[0].t) || '', base: rev, rk: designId ? '' : (rk[g0] = rk[g0] || (Date.now().toString(36) + Math.random().toString(36).slice(2, 12) + 'zz')), force: force === true ? 1 : '' }).then(function (j) { end();
      if (j.conflict) { if (g0 !== gen) return; if (silent) { $('dz-saved').textContent = L.conflictT; return; } return window.dzAsk(L.conflictQ, { danger: true, title: L.conflictT, ok: L.overwrite }).then(function (ok) { if (ok) saveDesign(false, true); }); }
      if (j.gone) { if (g0 !== gen) return; if (silent) { $('dz-saved').textContent = L.goneT; return; } return window.dzAsk(L.goneQ, { title: L.goneT, ok: L.goneOk }).then(function (ok) { if (ok && g0 === gen) { fresh(); saveDesign(false); } }); }
      if (!j.ok) return fail(j.error);
      if (g0 === gen) { if (designId && j.id !== designId) { openBy = ''; canSave = true; } designId = j.id; rev = j.rev || ''; if (window.dzSeq === q0) { window.dzDirty = false; stamp(); X.clearDraft(); } else { $('dz-saved').textContent = L.unsaved; window.dzAuto(); } }
      if (!silent) X.toast(L.dsaved); mine(); }).catch(function () { end(); fail(); }); }
  var openSeq = 0;
  function openDesign(id, force, tpl) { if (id === designId && !tpl) return; if (busy) return X.toast(L.waitLoad, 'info'); if (!force && cv.getObjects().length) return window.dzAsk(L.openQ, { title: L.openT, ok: L.open, icon: '↗' }).then(function (ok) { if (ok) openDesign(id, true, tpl); }); var s0 = ++openSeq, blank = function (m) { X.toast(m || L.err, 'error'); if (!cv.getObjects().length) X.useTplNow(0); };
    post({ action: 'dget', id: id }).then(function (j) { if (s0 !== openSeq) return; if (!j.ok) return blank(j.error); var d = JSON.parse(j.data), ps = d.pages || [d];
      fresh(); if (!tpl) { designId = j.id; rev = j.rev || ''; openBy = j.by || ''; canSave = j.canSave !== false; } if (openBy && !canSave) X.toast(L.copyNote.replace('%s', openBy), 'info');
      pages = ps.map(function (s) { return pg(typeof s === 'string' ? s : JSON.stringify(s)); }); if (force !== 'link') X.clearDraft();
      show(0, function () { $('dz-name').value = j.name; window.dzDirty = !!tpl; $('dz-saved').textContent = tpl ? L.unsaved : L.cloud; mineDraw(); fillThumbs(); }); }).catch(function () { if (s0 === openSeq) { busy = false; blank(); } }); }
  /* قوالب الشركة: نسخة مستقلة من التصميم، وفتحها يبدأ مشروعًا جديدًا */
  var ctAll = [];
  function ctLoad() { var box = $('dz-ct'); if (!box) return; post({ action: 'dlist', tpl: 1 }).then(function (j) { if (!j.ok) return; ctAll = j.items;
    box.innerHTML = ctAll.length ? ctAll.map(function (d) { return '<div class="dz-pj"><div class="dz-pj-th" role="button" tabindex="0" data-ct="' + d.id + '" title="' + esc(L.ctUse) + '" aria-label="' + esc(L.ctUse + ': ' + d.name) + '" style="aspect-ratio:' + d.w + '/' + d.h + (d.thumb ? ';background-image:url(' + d.thumb + ')' : '') + '"></div><div class="dz-pj-b"><b title="' + esc(d.name) + '">' + esc(d.name) + '</b><small>' + d.w + '×' + d.h + '</small></div><div class="dz-pj-a"><button type="button" class="hover:!text-red-600" data-ctd="' + d.id + '" aria-label="' + esc(L.del + ': ' + d.name) + '">' + uic('trash', 'w-3.5 h-3.5') + '</button></div></div>'; }).join('') : '<p class="col-span-2 text-xs text-ink-500 leading-6">' + esc(L.ctNone) + '</p>'; }).catch(function () { box.innerHTML = '<p class="col-span-2 text-xs text-ink-500">' + esc(L.mineErr) + '</p>'; }); }
  if ($('dz-ct')) { ctLoad();
    $('dz-ct').addEventListener('click', function (e) { var d = e.target.closest('[data-ctd]'), u = e.target.closest('[data-ct]');
      if (d) { var it = ctAll.filter(function (x) { return x.id === +d.dataset.ctd; })[0] || {}; return void window.dzAsk(L.ctDelQ.replace('%s', it.name), { danger: true, title: L.delT, ok: L.del }).then(function (ok) { if (!ok) return; d.disabled = true; post({ action: 'ddel', id: d.dataset.ctd }).then(function (j) { if (!j.ok) X.toast(j.error || L.err, 'error'); ctLoad(); }).catch(function () { d.disabled = false; X.toast(L.err, 'error'); }); }); }
      if (u) openDesign(+u.dataset.ct, false, true); });
    $('dz-ct').addEventListener('keydown', function (e) { if ((e.key === 'Enter' || e.key === ' ') && e.target.dataset.ct) { e.preventDefault(); e.target.click(); } });
    $('dz-ct-add').addEventListener('click', function () { var b = this; if (busy) return X.toast(L.waitLoad, 'info'); if (!cv.getObjects().length) return X.toast(L.ctEmpty, 'info');
      window.dzAsk(L.ctQ, { title: L.ctOk, ok: L.ctOk, input: $('dz-name').value }).then(function (v) { if (!v) return; b.disabled = true; var ps = allPages();
        post({ action: 'dsave', tpl: 1, id: 0, name: v, w: X.W, h: X.H, pages: ps.length, data: JSON.stringify({ v: 2, pages: ps }), thumb: (pages[0] && pages[0].t) || '' }).then(function (j) { b.disabled = false; if (!j.ok) return X.toast(j.error || L.err, 'error'); X.toast(L.ctDone); ctLoad(); }).catch(function () { b.disabled = false; X.toast(L.err, 'error'); }); }); }); }
  var mineAll = [], mineQ = '', mineMore = false, mineTotal = 0, pend = null;
  function mineDraw() { var it = mineAll.filter(function (d) { return !pend || d.id !== pend.id; });
    $('dz-mine').innerHTML = it.length ? it.map(function (d) { var on = d.id === designId;
      return '<div class="dz-pj' + (on ? ' on' : '') + '" data-dopen="' + d.id + '"><div class="dz-pj-th" role="button" tabindex="0" aria-label="' + esc(L.open + ': ' + d.name) + '" style="aspect-ratio:' + d.w + '/' + d.h + (d.thumb ? ';background-image:url(' + d.thumb + ')' : '') + '">' + (on ? '<span class="dz-pj-now">' + esc(L.nowEditing) + '</span>' : '') + '</div>'
        + '<div class="dz-pj-b"><b title="' + esc(d.name) + '">' + esc(d.name) + '</b><small>' + esc(d.at) + ' · ' + d.w + '×' + d.h + (d.pages > 1 ? ' · ' + d.pages + ' ' + esc(L.pagesN) : '') + '</small>' + (d.by ? '<small class="dz-pj-by">' + esc(L.byU.replace('%s', d.by)) + '</small>' : '') + '</div>'
        + '<div class="dz-pj-a"><button type="button" data-dren="' + d.id + '" title="' + esc(L.rename) + '" aria-label="' + esc(L.rename) + '">' + '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h4L19 9l-4-4L4 16z"/></svg>' + '</button><button type="button" data-ddup="' + d.id + '" title="' + esc(L.dup) + '" aria-label="' + esc(L.dup) + '">' + '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/></svg>' + '</button><button type="button" class="hover:!text-red-600" data-ddel="' + d.id + '" title="' + esc(L.del) + '" aria-label="' + esc(L.del) + '">' + '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>' + '</button></div></div>'; }).join('') + (mineMore ? '<button type="button" class="btn-ghost col-span-2 !py-1.5 !text-xs" data-dmore>' + esc(L.moreP) + '</button>' : '')
      : '<div class="col-span-2 text-center py-10 px-3"><p class="text-xs text-ink-500 leading-6">' + esc(mineQ ? L.noMatch : L.noMine) + '</p></div>'; }
  var mineSeq = 0;
  function mine(more) { var s0 = ++mineSeq; post({ action: 'dlist', q: mineQ, offset: more === true ? mineAll.length : 0 }).then(function (j) { if (!j.ok || s0 !== mineSeq) return; mineAll = more === true ? mineAll.concat(j.items) : j.items; mineMore = !!j.more; mineTotal = j.total || mineAll.length; var c = $('dz-mine-n'); if (c) c.textContent = mineTotal; mineDraw(); }).catch(function () { if (s0 !== mineSeq) return; if (mineAll.length) X.toast(L.mineErr, 'error'); else $('dz-mine').innerHTML = '<div class="col-span-2 text-center py-10 px-3"><p class="text-xs text-ink-500 leading-6">' + esc(L.mineErr) + '</p><button type="button" class="btn-ghost !py-1.5 !text-xs" data-dretry>' + esc(L.retry) + '</button></div>'; }); }
  var mqT = 0; if ($('dz-mine-q')) $('dz-mine-q').addEventListener('input', function () { mineQ = this.value.trim(); clearTimeout(mqT); mqT = setTimeout(mine, 300); });
  // الحذف يُنفَّذ بعد مهلة قصيرة يمكن التراجع خلالها
  function delNow() { if (!pend) return; var p = pend; pend = null; clearTimeout(p.t); if (p.bar) p.bar.remove(); post({ action: 'ddel', id: p.id }).then(function (j) { if (!j.ok) { X.toast(j.error || L.err, 'error'); return mine(); } if (p.id === designId) { fresh(); window.dzDirty = true; $('dz-saved').textContent = L.unsaved; } mine(); }).catch(function () { X.toast(L.err, 'error'); mine(); }); }
  function delLater(id, nm) { delNow(); var bar = document.createElement('div'); bar.className = 'dz-undo'; bar.innerHTML = '<span>' + esc(L.deleting.replace('%s', nm)) + '</span><button type="button">' + esc(L.undoDel) + '</button>'; $('dz-mine').parentNode.insertBefore(bar, $('dz-mine'));
    pend = { id: id, bar: bar, t: setTimeout(delNow, 7000) }; bar.querySelector('button').addEventListener('click', function () { clearTimeout(pend.t); bar.remove(); pend = null; mineDraw(); }); mineDraw(); }
  window.addEventListener('pagehide', function () { if (!pend) return; var f = new FormData(); f.append('_csrf', C.csrf); f.append('action', 'ddel'); f.append('id', pend.id); try { navigator.sendBeacon(C.url, f); } catch (e) {} pend = null; });
  var duping = false; // نسخة واحدة لكل ضغطتين متتاليتين
  $('dz-mine').addEventListener('click', function (e) {
    if (e.target.closest('[data-dmore]')) return mine(true); if (e.target.closest('[data-dretry]')) return mine();
    var d = e.target.closest('[data-ddel]'); if (d) { e.stopPropagation(); var id = +d.dataset.ddel, nm = (mineAll.filter(function (x) { return x.id === id; })[0] || {}).name || '';
      window.dzAsk(L.delQ.replace('%s', nm), { danger: true, title: L.delT, ok: L.del }).then(function (ok) { if (ok) delLater(id, nm); }); return; }
    var r = e.target.closest('[data-dren]'); if (r) { e.stopPropagation(); var rid = +r.dataset.dren, cur0 = (mineAll.filter(function (x) { return x.id === rid; })[0] || {}).name || '';
      window.dzAsk(L.renameQ, { title: L.rename, ok: L.saveName, input: cur0, }).then(function (v) { if (!v || v === cur0) return; ren(rid, v, function () { if (rid === designId) $('dz-name').value = v; }); }); return; }
    var u = e.target.closest('[data-ddup]'); if (u) { e.stopPropagation(); if (duping) return; duping = u.disabled = true; var dEnd = function () { duping = u.disabled = false; }; post({ action: 'ddup', id: u.dataset.ddup }).then(function (j) { dEnd(); if (!j.ok) return X.toast(j.error || L.err, 'error'); X.toast(L.duped); mine(); }).catch(function () { dEnd(); X.toast(L.err, 'error'); }); return; }
    var o = e.target.closest('[data-dopen]'); if (o) openDesign(+o.dataset.dopen); });
  $('dz-mine').addEventListener('keydown', function (e) { if ((e.key === 'Enter' || e.key === ' ') && e.target.classList.contains('dz-pj-th')) { e.preventDefault(); openDesign(+e.target.closest('[data-dopen]').dataset.dopen); } });
  // إعادة التسمية لا تُخفي تعديل زميل: رقم النسخة يتحدث فقط إن كان المشروع كما فتحناه
  function ren(id, v, done) { var mineIt = id === designId, g0 = gen; if (mineIt && (saving || renP)) { setTimeout(function () { if (g0 === gen) ren(id, v, done); }, 120); return; }
    var rq = post({ action: 'drename', id: id, name: v, base: mineIt ? rev : '' }).then(function (j) { if (!j || !j.ok) return X.toast((j && j.error) || L.err, 'error'); if (mineIt && id === designId && j.rev && !j.stale) rev = j.rev; if (done) done(); mine(); }).catch(function () { X.toast(L.err, 'error'); }); if (mineIt) { renP = rq; rq.then(function () { if (renP === rq) renP = null; }); } }
  // تغيير الاسم من الشريط العلوي يتحفظ للمشروع المفتوح
  $('dz-name').addEventListener('change', function () { var v = this.value.trim(); if (!v) { v = this.value = L.untitled; } X.mark(); if (designId && canSave) ren(designId, v); });
  MORE.dsave = function () { saveDesign(); };
  MORE['new'] = function (force) { if (force !== true && cv.getObjects().length) return window.dzAsk(L.newQ, { title: L.newT, ok: L.newOk, icon: '+' }).then(function (ok) { if (ok) MORE['new'](true); }); if (busy) return X.toast(L.waitLoad, 'info'); fresh(); X.clearDraft(); window.dzDirty = false; $('dz-saved').textContent = ''; pages = [null]; cur = 0; mineDraw(); $('dz-name').value = L.untitled; X.setLock(true); cv.clear(); cv.setBackgroundColor('#ffffff', function () {}); X.setLock(false); cv.requestRenderAll(); X.resetHist(); drawPages(); };

  /* ---------- 8) التصدير: PNG / JPG / كل الصفحات / PDF ---------- */
  // التحميل عن طريق Blob: روابط data الكبيرة المتصفح بيتجاهل اسم الملف معاها
  function dl(url, name) { return fetch(url).then(function (r) { return r.blob(); }).then(function (bl) { var u = URL.createObjectURL(bl), a = document.createElement('a'); a.href = u; a.download = name; document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(u); }, 4000); }).catch(function () { X.toast(L.expErr, 'error'); }); }
  function exportJPG() { cv.discardActiveObject(); var z = X.zoom; cv.setZoom(1); cv.setDimensions({ width: X.W, height: X.H }); try { return cv.toDataURL({ format: 'jpeg', quality: 0.92 }); } finally { X.setZoom(z); } }
  // يمر على كل الصفحات ثم يعود إلى الصفحة المفتوحة، ولو فشلت صفحة
  function eachPage(fn, done, fail) { if (busy) return fail ? fail(L.waitLoad) : X.toast(L.waitLoad, 'info'); storeCur(); var keep = cur, i = 0, out = [], bad = false;
    var back = function () { show(keep, function () { if (bad) { if (fail) fail(L.expErr); else X.toast(L.expErr, 'error'); } else done(out); }); };
    (function next() { while (i < pages.length && !(pages[i] && pages[i].j)) i++; if (i >= pages.length) return back();
      busy = true; X.load(pages[i].j, function () { try { out.push(fn(i)); } catch (e) { bad = true; return back(); } i++; next(); }); })(); }
  function exportAs(k) { var nm = ($('dz-name').value || 'design').replace(/[\\/:*?"<>|]+/g, '') || 'design';
    if (k === 'png' || k === 'jpg') { try { dl(k === 'png' ? X.exportURL() : exportJPG(), nm + '.' + k); } catch (e) { X.toast(L.expErr, 'error'); } return; }
    if (k === 'all') return eachPage(function () { return X.exportURL(); }, function (urls) { urls.forEach(function (u, i) { setTimeout(function () { dl(u, nm + '-' + (i + 1) + '.png'); }, i * 350); }); });
    if (k === 'pdf') { if (!window.jspdf) { if (exportAs.pdf) return; exportAs.pdf = true; X.toast(L.pdfLoad, 'info'); var sc = document.createElement('script'); sc.src = 'assets/vendor/jspdf-4.2.1.umd.min.js?v=4.2.1'; sc.onload = function () { exportAs.pdf = false; if (window.jspdf) exportAs('pdf'); else X.toast(L.expErr, 'error'); }; sc.onerror = function () { exportAs.pdf = false; sc.remove(); X.toast(L.expErr, 'error'); }; document.head.appendChild(sc); return; } var W = X.W, H = X.H;
      eachPage(function () { return exportJPG(); }, function (urls) { try { var doc = null; // كل صفحة بمقاسها هي (مش مقاس الصفحة الحالية)
        urls.forEach(function (u, i) { var pr = new window.jspdf.jsPDF().getImageProperties(u), pw = pr.width || W, ph = pr.height || H, o = pw > ph ? 'l' : 'p'; if (!doc) doc = new window.jspdf.jsPDF({ orientation: o, unit: 'px', format: [pw, ph], hotfixes: ['px_scaling'] }); else doc.addPage([pw, ph], o); doc.addImage(u, 'JPEG', 0, 0, pw, ph); }); if (!doc) return; doc.save(nm + '.pdf'); } catch (e) { X.toast(L.expErr, 'error'); } }); } }
  /* مكان صورة فارغ في ما سيُصدَّر أو يُنشر: متابعة، أو العودة إليه محددًا */
  function hasPh(p) { try { return p && p.j && (JSON.parse(p.j).c.objects || []).some(function (o) { return o.dzRole === 'ph' && o.visible !== false; }); } catch (e) { return false; } }
  function phAsk(all) { if (busy) return Promise.resolve(true); storeCur(); var at = hasPh(pages[cur]) ? cur : -1; if (at < 0 && all) pages.some(function (p, i) { if (hasPh(p)) { at = i; return true; } }); if (at < 0) return Promise.resolve(true);
    return window.dzAsk((pages.length > 1 ? L.pageN.replace('%s', at + 1) + ': ' : '') + L.phQ, { title: L.phT, ok: L.go, cancel: L.phBack, icon: '▧' }).then(function (ok) { if (ok) return true; var pick = function () { var o = cv.getObjects().filter(function (x) { return x.dzRole === 'ph' && x.visible !== false; })[0]; if (o) { cv.setActiveObject(o); cv.requestRenderAll(); X.sync(); } }; if (at === cur) pick(); else go(at, pick); return false; }); }
  /* قالب بمقاس يخالف بقية الصفحات: المنصات تقص صور الكاروسيل المختلفة، فنعرض توحيد المقاس */
  document.addEventListener('dz:tpl', function () { if (busy || pages.length < 2) return; var o = pages.filter(function (p, i) { return i !== cur && p && p.j; })[0], d; if (!o) return; try { d = JSON.parse(o.j); } catch (e) { return; } if (d.w === X.W && d.h === X.H) return;
    var key = pageKey(), sz = d.w + '×' + d.h; window.dzAsk(L.sizeQ.replace('%1', X.W + '×' + X.H).replace('%2', sz), { title: L.sizeT, ok: L.sizeOk, cancel: L.sizeNo, icon: '▭' }).then(function (ok) { if (!ok || busy || key !== pageKey()) return; X.flush(); X.load(JSON.stringify(X.refit(JSON.parse(X.json()), d.w, d.h)), X.snap); }); });
  function expMenu(open) { $('dz-exp').classList.toggle('hidden', !open); $('dz-exp-b').setAttribute('aria-expanded', open ? 'true' : 'false'); if (open) { var f = $('dz-exp').querySelector('[data-exp]'); if (f) f.focus(); } }
  $('dz-exp-b').addEventListener('click', function (e) { e.stopPropagation(); expMenu($('dz-exp').classList.contains('hidden')); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !$('dz-exp').classList.contains('hidden')) { e.preventDefault(); expMenu(false); $('dz-exp-b').focus(); } });
  document.addEventListener('click', function (e) { var b = e.target.closest('[data-exp]'); if (b) { expMenu(false); var kx = b.dataset.exp; phAsk(kx === 'all' || kx === 'pdf').then(function (ok) { if (ok) exportAs(kx); }); } else if (!e.target.closest('#dz-exp') && !$('dz-exp').classList.contains('hidden')) expMenu(false); });

  /* ---------- 9) مقاس مخصص ---------- */
  var sizeSel = $('dz-size');
  function customBox(on) { $('dz-custom').classList.toggle('hidden', !on); $('dz-custom').classList.toggle('flex', on); }
  // «مقاس مخصص» يفتح الحقول فقط بمقاس اللوحة الحالي، ولا يغيّر شيئًا قبل «تطبيق»
  sizeSel.addEventListener('change', function (e) { var c = this.value === 'custom'; customBox(c); if (c) { e.stopImmediatePropagation(); this.value = X.W + 'x' + X.H; $('dz-cw').value = X.W; $('dz-ch').value = X.H; $('dz-cw').focus(); } }, true);
  MORE.custom = function () { if (busy) return; var n = function (id) { return Math.max(50, Math.min(5000, Math.round(+$(id).value) || 1080)); }; X.setSize(n('dz-cw') + 'x' + n('dz-ch'), true); customBox(false); };

  /* ---------- 10) الذكاء الاصطناعي جوه المصمم ---------- */
  function btnBusy(b, on) { b.disabled = on; b.classList.toggle('animate-pulse', on); }
  // الذكاء الاصطناعي لا يستبدل عملك دون سؤال
  function askAI(run) { if (!cv.getObjects().length || !window.dzDirty) return run(); window.dzAsk(L.aiQ, { title: L.tplT, ok: L.aiOk, icon: '✦' }).then(function (ok) { if (ok) run(); }); }
  // الصورة المولدة توضع في الصفحة التي طُلبت منها فقط؛ وإن انتقلت لغيرها يظهر زر لإضافتها حيث تريد
  function pageKey() { return gen + ':' + (pages[cur] || (pages[cur] = pg(null))).u; }
  function place(src, target, key, st) { if (key === pageKey() && !busy) { st.textContent = L.genDone; if (target && target.dzRole === 'ph') X.fillPh(target, src); else X.addImg(src); return; }
    st.textContent = L.genDone + ' '; var b = document.createElement('button'); b.type = 'button'; b.className = 'link'; b.textContent = L.genPut; b.addEventListener('click', function () { X.addImg(src); st.textContent = L.genDone; }); st.appendChild(b); }
  // متابعة توليد الصورة: محاولات محدودة، والفشل يظهر للمستخدم
  function genImage(prompt, aspect, st, done) { var call = function (d) { var f = new FormData(); Object.keys(d).forEach(function (k) { f.append(k, d[k]); }); return fetch('index.php?p=ai_task', { method: 'POST', body: f, headers: { 'X-CSRF-Token': C.csrf }, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }, bad = function (m) { st.textContent = m || L.genFail; done(null); };
    call({ task: 'image', text: prompt, aspect: aspect }).then(function (d) { if (d.error || !d.id) return bad(d.error);
      (function poll(n) { if (n > 80) return bad(); call({ task: 'image_status', id: d.id }).then(function (s) { if (s.error || s.status === 'failed') return bad(s.error);
        if (s.status === 'completed') { var im = (s.images || [])[0]; if (!im) return bad(); return done(im.src); } setTimeout(function () { poll(n + 1); }, 3000); }).catch(function () { setTimeout(function () { poll(n + 1); }, 5000); }); })(0); }).catch(function () { bad(); }); }
  function aspect() { return X.W === X.H ? '1:1' : X.H > X.W * 1.5 ? '9:16' : X.H > X.W ? '4:5' : '16:9'; }
  MORE.aidesign = function () { askAI(aiDesign); };
  function aiDesign() { var b = document.querySelector('[data-cmd="aidesign"]'); btnBusy(b, true);
    post({ action: 'ai', mode: 'design', topic: $('dz-ai-topic').value, lang: window.dzAiLang ? dzAiLang() : '' }).then(function (j) { btnBusy(b, false); if (!j.ok) return X.toast(j.error || L.err, 'error');
      var map = { offer: 0, product: 1, quote: 4, edu: 6, event: 8, story: 10 }, i = map[j.kind] != null ? map[j.kind] : 0; C.title = j.title; C.text = j.sub; C.cta = j.cta; // القوالب تقرأ العنوان والنص والزر من هنا
      try { X.useTplNow(i); } finally { C.title = ''; C.text = ''; C.cta = ''; }
      cv.requestRenderAll(); X.snap(); X.toast(L.aiDone); }).catch(function () { btnBusy(b, false); X.toast(L.err, 'error'); }); };
  MORE.aihead = function () { var o = cv.getActiveObject(), b = document.querySelector('[data-cmd="aihead"]'); if (!o || o.type !== 'textbox') return X.toast(L.pickText, 'error'); btnBusy(b, true);
    post({ action: 'ai', mode: 'headline', topic: $('dz-ai-topic').value, current: o.text, lang: window.dzAiLang ? dzAiLang() : '' }).then(function (j) { btnBusy(b, false); if (!j.ok) return X.toast(j.error || L.err, 'error');
      $('dz-heads').innerHTML = j.items.map(function (h) { return '<button type="button" class="dz-add !mb-0 text-sm" data-head="' + esc(h) + '" dir="auto">' + esc(h) + '</button>'; }).join(''); }).catch(function () { btnBusy(b, false); X.toast(L.err, 'error'); }); };
  $('dz-heads').addEventListener('click', function (e) { var b = e.target.closest('[data-head]'), o = cv.getActiveObject(); if (!b || !o || o.type !== 'textbox') return; o.set('text', b.dataset.head); o.initDimensions(); cv.requestRenderAll(); X.snap(); });
  MORE.aiimg = function () { var pr = $('dz-ai-img').value.trim(), b = document.querySelector('[data-cmd="aiimg"]'), st = $('dz-ai-st'); if (!pr) return $('dz-ai-img').focus();
    var target = cv.getActiveObject(), key = pageKey(); btnBusy(b, true); st.textContent = L.genBusy;
    genImage(pr, aspect(), st, function (src) { btnBusy(b, false); if (src) place(src, target, key, st); }); };

  /* ---------- 11) قوالب إضافية (لحد 30) من قاعدة المعرفة ---------- */
  var T = X.T, TC = X.TC, pill = X.pill, R = X.R, circ = X.circ, ph = X.ph, grad = X.grad, P = X.P, S = X.S, A = X.A, K = X.K, SV = X.SVS[0] || {}, SV2 = X.SVS[1] || SV, SV3 = X.SVS[2] || SV2, CO = X.CO, WA = X.WA, FOOT = X.FOOT;
  var lt = 'rgba(255,255,255,.82)', w = function () { return X.W; }, h = function () { return X.H; };
  var MORE_TPL = [
    { n: L.x1, cat: 'story', size: '1080x1920', b: function () { var W = w(), H = h(); return { bg: '#000', objs: [ph(0, 0, W, H), R(0, H * 0.55, W, H * 0.45, '', { fill: new fabric.Gradient({ type: 'linear', coords: { x1: 0, y1: 0, x2: 0, y2: H * 0.45 }, colorStops: [{ offset: 0, color: 'rgba(0,0,0,0)' }, { offset: 1, color: 'rgba(0,0,0,.85)' }] }) }),
      T(C.title || (SV.name ? SV.name : L.h1), { top: H * 0.7, fontSize: W * 0.1, fill: '#fff', fontWeight: 900 }), T(K.tagline || '', { top: H * 0.82, fontSize: W * 0.04, fill: lt }), pill('▶  ' + L.watch, W * 0.08, H * 0.9, A, S, W * 0.035)] }; } },
    { n: L.x2, cat: 'offer', size: '1200x628', b: function () { var W = w(), H = h(); return { bg: '#fff', objs: [ph(W * 0.5, 0, W * 0.5, H), R(0, 0, W * 0.55, H, P), new fabric.Triangle({ left: W * 0.55, top: 0, width: H * 0.25, height: H, fill: P, angle: 0, flipY: true }),
      T(L.offer, { top: H * 0.16, fontSize: H * 0.07, fill: A, fontWeight: 700, left: W * 0.05, width: W * 0.44 }), T(SV.name || L.h1, { top: H * 0.27, fontSize: H * 0.13, fill: '#fff', fontWeight: 900, left: W * 0.05, width: W * 0.44 }),
      T(SV.price || '', { top: H * 0.58, fontSize: H * 0.08, fill: lt, left: W * 0.05, width: W * 0.44 }), pill(WA ? L.orderWa : L.cta, W * 0.05, H * 0.75, A, S, H * 0.05)] }; } },
    { n: L.x3, cat: 'season', size: '1080x1080', b: function () { var W = w(), H = h(), o = [circ(W * 0.72, H * 0.2, W * 0.13, '#fcd34d'), circ(W * 0.77, H * 0.17, W * 0.12, '#0b1a3a')];
      for (var i = 0; i < 9; i++) o.push(TC('✦', { left: W * (0.08 + (i * 37 % 84) / 100) - W * 0.42, top: H * (0.08 + (i * 53 % 40) / 100), fontSize: W * 0.025, fill: '#fde68a', fontFamily: 'Inter' }));
      o.push(TC(L.ramadan, { top: H * 0.42, fontSize: W * 0.12, fill: '#fde68a', fontFamily: 'Amiri', fontWeight: 700 }), TC(L.ramadanSub, { top: H * 0.62, fontSize: W * 0.04, fill: lt }), TC(CO, { top: H * 0.82, fontSize: W * 0.04, fill: '#fde68a', fontWeight: 700 }));
      return { bg: grad(['#0b1a3a', '#1e1b4b']), objs: o }; } },
    { n: L.x4, cat: 'season', size: '1080x1080', b: function () { var W = w(), H = h(); return { bg: grad(['#fff7ed', '#fde68a']), objs: [circ(W * 0.5, H * 0.32, W * 0.22, A, { opacity: 0.25 }), TC('🌙', { top: H * 0.2, fontSize: W * 0.15, fontFamily: 'Inter' }),
      TC(L.eid, { top: H * 0.45, fontSize: W * 0.12, fill: S, fontFamily: 'Amiri', fontWeight: 700 }), TC(L.greetSub, { top: H * 0.64, fontSize: W * 0.04, fill: '#78350f' }), TC(CO, { top: H * 0.82, fontSize: W * 0.04, fill: P, fontWeight: 900 })] }; } },
    { n: L.x5, cat: 'season', size: '1080x1080', b: function () { var W = w(), H = h(); return { bg: '#065f46', objs: [R(0, H * 0.82, W, H * 0.18, '#047857'), circ(W * 0.5, H * 0.3, W * 0.16, '#fff', { opacity: 0.12 }),
      TC('🇸🇦', { top: H * 0.17, fontSize: W * 0.16, fontFamily: 'Twemoji Country Flags, Inter' }), TC(L.national, { top: H * 0.43, fontSize: W * 0.09, fill: '#fff', fontWeight: 900 }), TC(L.nationalSub, { top: H * 0.6, fontSize: W * 0.04, fill: lt }), TC(CO, { top: H * 0.86, fontSize: W * 0.04, fill: '#fff', fontWeight: 700 })] }; } },
    { n: L.x6, cat: 'offer', size: '1080x1080', b: function () { var W = w(), H = h(); return { bg: '#081510', objs: [R(W * 0.06, H * 0.06, W * 0.88, H * 0.88, '', { stroke: A, strokeWidth: 6, strokeDashArray: [24, 16], rx: 30, ry: 30 }),
      TC(L.weekend, { top: H * 0.16, fontSize: W * 0.06, fill: A, fontWeight: 700 }), TC(SV.name || L.off, { top: H * 0.27, fontSize: W * 0.1, fill: '#fff', fontWeight: 900 }), TC(SV.price || '', { top: H * 0.52, fontSize: W * 0.09, fill: A, fontWeight: 900 }),
      TC(L.fri, { top: H * 0.66, fontSize: W * 0.04, fill: lt }), TC(FOOT || CO, { top: H * 0.84, fontSize: W * 0.03, fill: lt })] }; } },
    { n: L.x7, cat: 'edu', size: '1080x1080', b: function () { var W = w(), H = h(); return { bg: '#ecfeff', objs: [TC('🛵', { top: H * 0.1, fontSize: W * 0.16, fontFamily: 'Inter' }), TC(L.delivery, { top: H * 0.32, fontSize: W * 0.08, fontWeight: 900, fill: S }),
      TC((FAQ0() || {}).a || K.tagline || '', { top: H * 0.46, fontSize: W * 0.045, fill: '#155e75', left: W * 0.1, width: W * 0.8 }), pill(WA ? L.orderWa : L.cta, W * 0.5, H * 0.72, P, '#fff', W * 0.035, true), TC(FOOT || CO, { top: H * 0.88, fontSize: W * 0.028, fill: '#5C6862' })] }; } },
    { n: L.x8, cat: 'product', size: '1080x1350', b: function () { var W = w(), H = h(), o = [TC(L.combo, { top: H * 0.06, fontSize: W * 0.07, fontWeight: 900, fill: P })];
      [SV, SV2, SV3].forEach(function (s, i) { var x = W * (0.06 + i * 0.31); o.push(ph(x, H * 0.18, W * 0.27, W * 0.27, { circle: true }), TC(s.name || L.item, { left: x - W * 0.02, width: W * 0.31, top: H * 0.43, fontSize: W * 0.032, fontWeight: 700 })); });
      o.push(TC('+', { top: H * 0.24, left: W * 0.24, width: W * 0.2, fontSize: W * 0.08, fill: A, fontWeight: 900, fontFamily: 'Inter' }), TC('+', { top: H * 0.24, left: W * 0.55, width: W * 0.2, fontSize: W * 0.08, fill: A, fontWeight: 900, fontFamily: 'Inter' }),
        R(W * 0.1, H * 0.58, W * 0.8, H * 0.2, S, { rx: 40, ry: 40 }), TC(L.together, { top: H * 0.61, fontSize: W * 0.04, fill: lt }), TC(L.special, { top: H * 0.67, fontSize: W * 0.075, fill: A, fontWeight: 900 }), TC(FOOT || CO, { top: H * 0.9, fontSize: W * 0.028, fill: '#5C6862' }));
      return { bg: '#fff', objs: o }; } },
    { n: L.x9, cat: 'quote', size: '1080x1080', b: function () { var W = w(), H = h(); return { bg: P, objs: [R(W * 0.08, H * 0.08, W * 0.84, H * 0.84, '#fff', { rx: 50, ry: 50 }), TC('⭐', { top: H * 0.16, fontSize: W * 0.12, fontFamily: 'Inter' }),
      TC(L.review, { top: H * 0.33, fontSize: W * 0.075, fontWeight: 900 }), TC(L.reviewSub, { top: H * 0.5, fontSize: W * 0.04, fill: '#424E48', left: W * 0.16, width: W * 0.68 }), pill(L.reviewCta, W * 0.5, H * 0.72, S, '#fff', W * 0.035, true), TC(CO, { top: H * 0.84, fontSize: W * 0.03, fill: P, fontWeight: 700 })] }; } },
    { n: L.x10, cat: 'edu', size: '1080x1350', b: function () { var W = w(), H = h(), rows = [['📍', K.branch], ['📞', K.phone || K.whatsapp], ['💬', K.whatsapp], ['📷', K.handle ? '@' + K.handle : ''], ['🕛', (K.hours || '').split('\n')[0]]].filter(function (r) { return r[1]; }), o = [R(0, 0, W, H * 0.3, P), TC(CO, { top: H * 0.1, fontSize: W * 0.08, fill: '#fff', fontWeight: 900 }), TC(K.tagline || '', { top: H * 0.2, fontSize: W * 0.032, fill: lt, left: W * 0.1, width: W * 0.8 })];
      rows.forEach(function (r, i) { var y = H * (0.38 + i * 0.11); o.push(circ(W * 0.86, y + W * 0.04, W * 0.05, '#eef2ff'), TC(r[0], { left: W * 0.81, width: W * 0.1, top: y + W * 0.012, fontSize: W * 0.04, fontFamily: 'Inter' }), T(r[1], { top: y + W * 0.015, width: W * 0.68, fontSize: W * 0.04, fontWeight: 700, left: W * 0.08 })); });
      return { bg: '#fff', objs: o }; } },
    { n: L.x11, cat: 'event', size: '1080x1080', b: function () { var W = w(), H = h(); return { bg: grad([A, '#f97316']), objs: [TC('🎉', { top: H * 0.12, fontSize: W * 0.14, fontFamily: 'Inter' }), TC(L.opening, { top: H * 0.32, fontSize: W * 0.11, fill: '#fff', fontWeight: 900 }),
      TC(K.branch || L.place, { top: H * 0.52, fontSize: W * 0.045, fill: '#fff', left: W * 0.1, width: W * 0.8 }), pill(L.date, W * 0.5, H * 0.68, '#fff', S, W * 0.04, true), TC(CO, { top: H * 0.85, fontSize: W * 0.04, fill: '#fff', fontWeight: 900 })] }; } },
    { n: L.x12, cat: 'offer', size: '1080x1080', b: function () { var W = w(), H = h(); return { bg: '#081510', objs: [TC(L.endsIn, { top: H * 0.14, fontSize: W * 0.05, fill: A, fontWeight: 700 }),
      R(W * 0.12, H * 0.27, W * 0.22, W * 0.22, '#1B2A24', { rx: 24, ry: 24 }), R(W * 0.39, H * 0.27, W * 0.22, W * 0.22, '#1B2A24', { rx: 24, ry: 24 }), R(W * 0.66, H * 0.27, W * 0.22, W * 0.22, '#1B2A24', { rx: 24, ry: 24 }),
      TC('02', { left: W * 0.66, width: W * 0.22, top: H * 0.3, fontSize: W * 0.1, fill: '#fff', fontWeight: 900, fontFamily: 'Inter' }), TC('14', { left: W * 0.39, width: W * 0.22, top: H * 0.3, fontSize: W * 0.1, fill: '#fff', fontWeight: 900, fontFamily: 'Inter' }), TC('37', { left: W * 0.12, width: W * 0.22, top: H * 0.3, fontSize: W * 0.1, fill: '#fff', fontWeight: 900, fontFamily: 'Inter' }),
      TC(L.days, { left: W * 0.66, width: W * 0.22, top: H * 0.43, fontSize: W * 0.03, fill: lt }), TC(L.hours, { left: W * 0.39, width: W * 0.22, top: H * 0.43, fontSize: W * 0.03, fill: lt }), TC(L.mins, { left: W * 0.12, width: W * 0.22, top: H * 0.43, fontSize: W * 0.03, fill: lt }),
      TC(SV.name ? SV.name + (SV.price ? ' - ' + SV.price : '') : L.off, { top: H * 0.6, fontSize: W * 0.06, fill: '#fff', fontWeight: 900 }), pill(WA ? L.orderWa : L.cta, W * 0.5, H * 0.76, A, S, W * 0.035, true), TC(FOOT || CO, { top: H * 0.9, fontSize: W * 0.026, fill: lt })] }; } },
    { n: L.x13, cat: 'offer', size: '1080x1080', b: function () { var W = w(), H = h(); return { bg: '#fef2f2', objs: [R(W * 0.1, H * 0.25, W * 0.8, H * 0.42, '#fff', { rx: 30, ry: 30, stroke: P, strokeWidth: 4, strokeDashArray: [18, 12] }),
      circ(W * 0.1, H * 0.46, W * 0.05, '#fef2f2'), circ(W * 0.9, H * 0.46, W * 0.05, '#fef2f2'), TC(L.coupon, { top: H * 0.31, fontSize: W * 0.045, fill: '#5C6862' }), TC('SAVE20', { top: H * 0.39, fontSize: W * 0.12, fill: P, fontWeight: 900, fontFamily: 'Inter' }),
      TC(L.couponSub, { top: H * 0.56, fontSize: W * 0.035, fill: S }), TC(L.offer, { top: H * 0.1, fontSize: W * 0.065, fontWeight: 900, fill: S }), TC(FOOT || CO, { top: H * 0.82, fontSize: W * 0.03, fill: '#5C6862' })] }; } },
    { n: L.x14, cat: 'quote', size: '1080x1080', b: function () { var W = w(), H = h(); return { bg: grad([P, '#078248']), objs: [TC('💛', { top: H * 0.16, fontSize: W * 0.14, fontFamily: 'Inter' }), TC(L.thanks, { top: H * 0.38, fontSize: W * 0.1, fill: '#fff', fontWeight: 900 }),
      TC(L.thanksSub, { top: H * 0.55, fontSize: W * 0.042, fill: lt, left: W * 0.12, width: W * 0.76 }), TC(CO + (FOOT ? '\n' + FOOT : ''), { top: H * 0.78, fontSize: W * 0.032, fill: '#fff', fontWeight: 700 })] }; } }
  ];
  function FAQ0() { return (K.faq || []).filter(function (q) { return /توصيل|delivery/i.test(q.q + q.a); })[0] || (K.faq || [])[0]; }
  MORE_TPL.forEach(function (t) { X.TPL.push(t); }); if (document.querySelector('.dz-tpl')) X.thumbs(); // لو المعاينات اترسمت قبل الإضافة

  /* ---------- الأوامر والبداية ---------- */
  document.addEventListener('click', function (e) { var b = e.target.closest('[data-cmd]'); if (b && MORE[b.dataset.cmd]) { e.stopImmediatePropagation(); MORE[b.dataset.cmd](); } }, true);
  document.addEventListener('keydown', function (e) { if (!(e.ctrlKey || e.metaKey) || document.querySelector('dialog[open]')) return; var k = window.dzKey(e);
    if (k === 's') { e.preventDefault(); e.stopImmediatePropagation(); return saveDesign(); } // يعمل حتى أثناء الكتابة في حقل
    if (k === 'g' && !window.dzTyping()) { e.preventDefault(); e.shiftKey ? MORE.ungroup() : MORE.group(); } }, true);
  document.querySelectorAll('.dz-rail [data-tab="mine"]').forEach(function (b) { b.addEventListener('click', mine); });
  drawPages(); mine();
  // أول رسم ممكن يخلص قبل ما الإضافة تشتغل: بناخد صورة الصفحة الأولى بعد شوية
  [600, 1800].forEach(function (ms) { setTimeout(function () { if (!busy && cv.getObjects().length) { thumbCur(); drawPages(); } }, ms); });
  function loadPages(list, name) { fresh(); pages = list.map(function (j) { return pg(j); }); if (name) $('dz-name').value = name;
    show(0, function () { window.dzTouched = true; X.mark(); fillThumbs(); mineDraw(); }); }
  window.dzPro = { phAsk: phAsk, loadPages: loadPages, loadDraft: loadDraft, thumbOf: thumbOf, askAI: askAI, genImage: genImage, place: place, pageKey: pageKey, aspect: aspect, isBusy: function () { return busy; }, eachURL: function (done, fail) { eachPage(function () { return X.exportURL(); }, done, fail); }, mine: mine, current: function () { storeCur(); return pages.map(function (p) { return p && p.j; }); }, pages: function () { return pages; }, go: go, saveDesign: saveDesign, openDesign: openDesign, exportAs: exportAs, align: align, id: function () { return designId; } };
})();
