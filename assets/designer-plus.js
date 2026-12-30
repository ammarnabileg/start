/* المصمم: تجربة زي كانفا (شريط عائم، قائمة بالزرار اليمين، نسخ/لصق، خطوط بمعاينة حية، طبقات بالسحب)،
 * عناصر (ملصقات، إطارات، فواصل، نقوش، أيقونات، أنماط نصوص)، وذكاء أعمق (تصميم من جملة، كاروسيل من موضوع، كل المقاسات) */
(function () {
  var X = window.DZX, PRO = window.dzPro; if (!X || !PRO) return; var cv = X.cv, L = X.L, C = X.C, $ = function (id) { return document.getElementById(id); };
  var P = X.P, S = X.S, A = X.A, K = X.K, clip = null;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function post(d) { var f = new FormData(); f.append('_csrf', C.csrf); Object.keys(d).forEach(function (k) { f.append(k, d[k]); }); return fetch(C.url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function add(o) { if (o.left == null || o.dzC) { cv.add(o); o.center(); } else cv.add(o); o.setCoords(); cv.setActiveObject(o); cv.requestRenderAll(); X.sync(); return o; }

  /* ---------- 1) الشريط العائم فوق العنصر المحدد ---------- */
  var fl = document.createElement('div'); fl.id = 'dz-float'; fl.className = 'dz-float hidden'; document.body.appendChild(fl);
  var fontBox = document.createElement('div'); fontBox.className = 'dz-fonts hidden'; document.body.appendChild(fontBox);
  function ib(cmd, html, title) { return '<button type="button" class="dz-fb" data-fl="' + cmd + '" title="' + esc(title || '') + '" aria-label="' + esc(title || '') + '">' + html + '</button>'; }
  function floatHTML(o) {
    var t = o.type === 'textbox', h = '';
    if (t) h += '<button type="button" class="dz-fb !w-auto px-2 text-xs max-w-[120px] truncate" data-fl="font" style="font-family:\'' + esc(o.fontFamily) + '\'">' + esc(o.fontFamily) + ' ▾</button>' + ib('sz-', '−', L.fsDown) + '<span class="text-xs tabular-nums w-8 text-center">' + Math.round(o.fontSize) + '</span>' + ib('sz+', '+', L.fsUp) + '<span class="dz-fsep"></span>' + ib('bold', '<b>B</b>', L.bold) + ib('al', o.textAlign === 'center' ? '≡' : o.textAlign === 'left' ? '⇤' : '⇥', L.alignT);
    if (o.type !== 'image') h += '<label class="dz-fb relative" title="' + esc(L.addColor) + '"><span class="w-4 h-4 rounded-full border border-black/10" style="background:' + esc(typeof o.fill === 'string' ? o.fill : P) + '"></span><input type="color" class="absolute inset-0 opacity-0 cursor-pointer" aria-label="' + esc(L.addColor) + '" data-flc></label>';
    return h + '<span class="dz-fsep"></span>' + ib('dup', '⧉', L.dup) + ib('lock', '🔒', L.lock) + ib('del', '🗑', L.del2) + ib('menu', '⋯', L.more);
  }
  function placeFloat() {
    var o = cv.getActiveObject(); if (!o || o.isEditing || o.type === 'activeSelection' && false) { fl.classList.add('hidden'); return; }
    var r = cv.upperCanvasEl.getBoundingClientRect(), b = o.getBoundingRect(), z = 1; // getBoundingRect بعد التكبير بالفعل
    var top = r.top + b.top - 50, left = r.left + b.left + b.width / 2;
    if (top < 70) top = r.top + b.top + b.height + 10;
    var sh = $('dz-props'), lim = getComputedStyle(sh).position === 'fixed' ? sh.getBoundingClientRect().top - 48 : window.innerHeight - 48; // فوق لوحة الخصائص على الجوال
    fl.style.top = Math.max(70, Math.min(lim, top)) + 'px'; fl.classList.remove('hidden'); var hw = fl.offsetWidth / 2 + 4; fl.style.left = Math.max(hw, Math.min(window.innerWidth - hw, left)) + 'px'; // كاملًا داخل الشاشة
  }
  function showFloat() { var o = cv.getActiveObject(); if (!o || o.type === 'activeSelection') { fl.classList.add('hidden'); return; } fl.innerHTML = floatHTML(o); placeFloat(); }
  ['selection:created', 'selection:updated'].forEach(function (ev) { cv.on(ev, function () { setTimeout(showFloat, 0); }); });
  cv.on('selection:cleared', function () { fl.classList.add('hidden'); fontBox.classList.add('hidden'); });
  ['object:moving', 'object:scaling', 'object:rotating'].forEach(function (ev) { cv.on(ev, function () { fl.classList.add('hidden'); }); });
  cv.on('object:modified', function () { setTimeout(showFloat, 0); }); cv.on('text:editing:entered', function () { fl.classList.add('hidden'); }); cv.on('text:editing:exited', showFloat);
  $('dz-stage').addEventListener('scroll', function () { if (!fl.classList.contains('hidden')) placeFloat(); }); window.addEventListener('resize', placeFloat); window.addEventListener('scroll', function () { if (!fl.classList.contains('hidden')) placeFloat(); }, { passive: true });
  var zr = new MutationObserver(function () { if (cv.getActiveObject()) setTimeout(placeFloat, 30); }); zr.observe($('dz-zoom'), { childList: true });
  fl.addEventListener('input', function (e) { if (e.target.matches('[data-flc]')) { var o = cv.getActiveObject(); if (!o) return; if (o.type === 'group') o.getObjects().forEach(function (x) { if (x.type !== 'textbox') x.set('fill', e.target.value); }); else o.set(o.type === 'line' ? 'stroke' : 'fill', e.target.value); cv.requestRenderAll(); } });
  fl.addEventListener('change', function (e) { if (e.target.matches('[data-flc]')) { X.snap(); showFloat(); } });
  fl.addEventListener('click', function (e) { var b = e.target.closest('[data-fl]'); if (!b) return; var o = cv.getActiveObject(); if (!o) return; var k = b.dataset.fl;
    if (k === 'font') return openFonts(b);
    if (k === 'sz-' || k === 'sz+') { o.set('fontSize', Math.max(8, Math.round(o.fontSize * (k === 'sz+' ? 1.1 : 0.9)))); o.initDimensions(); }
    if (k === 'bold') o.set('fontWeight', o.fontWeight >= 700 ? 400 : 800);
    if (k === 'al') o.set('textAlign', o.textAlign === 'right' ? 'center' : o.textAlign === 'center' ? 'left' : 'right');
    if (k === 'dup') return X.CMD.dup(); if (k === 'del') { X.CMD.del(); fl.classList.add('hidden'); return; } if (k === 'lock') { X.CMD.lock(); fl.classList.add('hidden'); return; }
    if (k === 'menu') { var r = b.getBoundingClientRect(); return openMenu(r.left, r.bottom + 4, o); }
    cv.requestRenderAll(); X.snap(); X.sync(); showFloat(); });

  /* ---------- 2) اختيار الخط بمعاينة حية ---------- */
  var orig = null;
  function openFonts(btn) { var o = cv.getActiveObject(); orig = o.fontFamily; var r = btn.getBoundingClientRect();
    fontBox.innerHTML = C.fonts.map(function (f) { return '<button type="button" data-font="' + esc(f) + '" style="font-family:\'' + esc(f) + '\'" class="' + (f === o.fontFamily ? 'on' : '') + '">' + esc(X.isAr(o.text) ? 'أبجد هوز ' + f : 'Aa ' + f) + '</button>'; }).join('');
    fontBox.style.top = (r.bottom + 6) + 'px'; fontBox.style.left = Math.max(10, r.left) + 'px'; fontBox.classList.remove('hidden'); }
  function setFont(f, commit) { var o = cv.getActiveObject(); if (!o || o.type !== 'textbox') return; (document.fonts ? document.fonts.load('700 30px "' + f + '"') : Promise.resolve()).then(function () { o.set('fontFamily', f); fabric.util.clearFabricFontCache(f); o.initDimensions(); cv.requestRenderAll(); if (commit) { X.snap(); X.sync(); showFloat(); } }); }
  fontBox.addEventListener('mouseover', function (e) { var b = e.target.closest('[data-font]'); if (b) setFont(b.dataset.font, false); });
  fontBox.addEventListener('mouseleave', function () { if (orig) setFont(orig, false); });
  fontBox.addEventListener('click', function (e) { var b = e.target.closest('[data-font]'); if (!b) return; orig = null; setFont(b.dataset.font, true); fontBox.classList.add('hidden'); });
  document.addEventListener('mousedown', function (e) { if (!fontBox.contains(e.target) && !e.target.closest('[data-fl="font"]') && !fontBox.classList.contains('hidden')) { if (orig) setFont(orig, false); orig = null; fontBox.classList.add('hidden'); } });

  /* ---------- 3) قائمة الزرار اليمين + نسخ ولصق ---------- */
  var menu = document.createElement('div'); menu.className = 'dz-menu hidden'; document.body.appendChild(menu);
  // علامة في حافظة الجهاز: لنعرف عند اللصق هل آخر ما نُسخ عنصر من المصمم أم صورة من الخارج
  var MARK = 'dz-element';
  function copy(sys) { var o = cv.getActiveObject(); if (!o) return false; o.clone(function (c) { clip = c; }, X.PROPS); if (sys !== false && navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(MARK).catch(function () {}); return true; }
  document.addEventListener('copy', function (e) { if (window.dzTyping() || String(window.getSelection() || '') || !e.clipboardData || !copy(false)) return; e.clipboardData.setData('text/plain', MARK); e.preventDefault(); });
  document.addEventListener('paste', function (e) { if (window.dzTyping() || !clip || !e.clipboardData) return; if ([].some.call(e.clipboardData.items || [], function (i) { return i.kind === 'file'; })) return; if (e.clipboardData.getData('text/plain') === MARK) { e.preventDefault(); paste(); } });
  function paste() { if (!clip) return; clip.clone(function (c) { cv.discardActiveObject(); c.set({ left: c.left + 24, top: c.top + 24, evented: true });
      if (c.type === 'activeSelection') { c.canvas = cv; c.forEachObject(function (x) { cv.add(x); }); c.setCoords(); } else cv.add(c);
      clip.left += 24; clip.top += 24; cv.setActiveObject(c); cv.requestRenderAll(); X.snap(); }, X.PROPS); }
  function openMenu(x, y, o) {
    var items = o ? [['copy', L.copy, 'Ctrl+C'], ['paste', L.paste, 'Ctrl+V'], ['dup', L.dup, 'Ctrl+D'], ['-'], ['front', L.front], ['back', L.back], ['center', L.center], ['-'],
      o.type === 'activeSelection' ? ['group', L.group, 'Ctrl+G'] : o.type === 'group' && o.dzRole !== 'ph' ? ['ungroup', L.ungroup] : null, ['lock', L.lock], ['-'], ['del', L.del2, 'Del']] : [['paste', L.paste, 'Ctrl+V']];
    menu.innerHTML = items.filter(Boolean).map(function (i) { return i[0] === '-' ? '<hr>' : '<button type="button" data-mn="' + i[0] + '"><span>' + esc(i[1]) + '</span>' + (i[2] ? '<kbd>' + i[2] + '</kbd>' : '') + '</button>'; }).join('');
    menu.style.left = Math.min(window.innerWidth - 220, x) + 'px'; menu.style.top = Math.min(window.innerHeight - 320, y) + 'px'; menu.classList.remove('hidden'); fl.classList.add('hidden'); }
  cv.upperCanvasEl.addEventListener('contextmenu', function (e) { e.preventDefault(); var t = cv.findTarget(e, false); var a = cv.getActiveObject();
    if (t && (!a || (a !== t && !(a.type === 'activeSelection' && a.contains(t))))) { cv.setActiveObject(t); cv.requestRenderAll(); X.sync(); }
    openMenu(e.clientX, e.clientY, cv.getActiveObject()); });
  document.addEventListener('mousedown', function (e) { if (!menu.contains(e.target)) menu.classList.add('hidden'); });
  menu.addEventListener('click', function (e) { var b = e.target.closest('[data-mn]'); if (!b) return; var k = b.dataset.mn; menu.classList.add('hidden');
    if (k === 'copy') return copy(); if (k === 'paste') return paste();
    var map = { dup: 'dup', front: 'front', back: 'back', center: 'center', lock: 'lock', del: 'del' }; if (map[k]) return X.CMD[map[k]]();
    var g = document.querySelector('[data-cmd="' + k + '"]'); if (g) g.click(); });
  document.addEventListener('keydown', function (e) { if (window.dzTyping()) return; if (e.key === 'Escape') { menu.classList.add('hidden'); cv.discardActiveObject(); cv.requestRenderAll(); } });

  /* ---------- 4) الطبقات: سحب لإعادة الترتيب + إظهار/إخفاء + قفل ---------- */
  var ly = $('dz-layers'), drawing = false;
  var TYN = { rect: L.lyRect, circle: L.lyCircle, ellipse: L.lyCircle, line: L.lyLine, triangle: L.lyTri, image: L.lyImg, group: L.lyGroup };
  function name(o) { return o.dzRole === 'ph' ? L.ph : o.type === 'textbox' ? '“' + (o.text || '').slice(0, 20) + '”' : (TYN[o.type] || L.lyPath); }
  var ta0 = $('dz-ai-img'); if (ta0 && ta0.dataset.pre && !ta0.value) ta0.value = ta0.dataset.pre;
  var lyd = $('dz-lyd'); if (lyd) { try { if (localStorage.getItem('dz_ly') === '0') lyd.open = false; } catch (e) {} lyd.addEventListener('toggle', function () { try { localStorage.setItem('dz_ly', lyd.open ? '1' : '0'); } catch (e) {} }); }
  var runOpen = {};
  function drawLayers() { if (drawing) return; drawing = true; var a = cv.getActiveObject(), objs = cv.getObjects(), n = objs.length, tot = {}, seq = {}, nm = [];
    // الأسماء المتكررة تُرقَّم: مستطيل 1، مستطيل 2
    objs.forEach(function (o) { var k = name(o); tot[k] = (tot[k] || 0) + 1; }); objs.forEach(function (o, i) { var k = name(o); seq[k] = (seq[k] || 0) + 1; nm[i] = tot[k] > 1 ? k + ' ' + seq[k] : k; });
    // العناصر الزخرفية المتتالية من النوع نفسه تُطوى في سطر واحد
    var rv = objs.slice().reverse(), fold = {}, i0 = 0; while (i0 < rv.length) { var j0 = i0; while (j0 + 1 < rv.length && rv[j0 + 1].type === rv[i0].type && rv[i0].type !== 'textbox' && rv[i0].type !== 'image' && rv[i0].type !== 'group' && !rv[i0].dzRole && !rv[j0 + 1].dzRole) j0++; if (j0 - i0 >= 3) { for (var q0 = i0; q0 <= j0; q0++) fold[q0] = { first: i0, len: j0 - i0 + 1 }; } i0 = j0 + 1; }
    ly.innerHTML = rv.map(function (o, i) { var idx = n - 1 - i, on = o === a || (a && a.type === 'activeSelection' && a.contains(o)); var fd = fold[i], head = '';
      if (fd) { var key = n - 1 - fd.first; if (i === fd.first) head = '<li class="dz-ly dz-ly-run"><button type="button" class="flex-1 text-start truncate" data-run="' + key + '" aria-expanded="' + (runOpen[key] ? 'true' : 'false') + '">' + (runOpen[key] ? '▾ ' : '◂ ') + esc(L.lyDots.replace('%s', fd.len)) + '</button></li>'; if (!runOpen[key] && !on) return head; }
      return head + '<li draggable="true" data-li="' + idx + '" class="dz-ly' + (on ? ' on' : '') + (o.visible === false ? ' off' : '') + '"><span class="cursor-grab text-ink-300">⋮⋮</span><button type="button" class="flex-1 text-start truncate" data-ly="' + idx + '" dir="auto">' + esc(nm[idx]) + '</button>' +
        '<button type="button" data-vis="' + idx + '" title="' + esc(o.visible === false ? L.show : L.hide) + '">' + (o.visible === false ? '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3l18 18M10.6 5.1A10.4 10.4 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4M6.2 6.3C3.6 8.1 2 12 2 12s3.6 7 10 7c1.7 0 3.2-.5 4.5-1.2"/></svg>' : '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>') + '</button><button type="button" data-lk="' + idx + '" title="' + esc(o.selectable === false ? L.unlock : L.lock) + '">' + (o.selectable === false ? '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>' : '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 7.5-2"/></svg>') + '</button></li>'; }).join('');
    drawing = false; }
  new MutationObserver(function () { if (!drawing && !ly.querySelector('[data-li],[data-run]')) drawLayers(); }).observe(ly, { childList: true });
  ['object:added', 'object:removed', 'selection:created', 'selection:updated', 'selection:cleared', 'object:modified'].forEach(function (ev) { cv.on(ev, function () { setTimeout(drawLayers, 0); }); });
  ly.addEventListener('click', function (e) { var rn = e.target.closest('[data-run]'); if (rn) { e.stopPropagation(); runOpen[rn.dataset.run] = !runOpen[rn.dataset.run]; return drawLayers(); } var b = e.target.closest('[data-vis],[data-lk]'); if (!b) return; e.stopPropagation(); var o = cv.getObjects()[+(b.dataset.vis || b.dataset.lk)];
    if (b.dataset.vis) { o.set('visible', o.visible === false); if (!o.visible) cv.discardActiveObject(); } else { var lk = o.selectable !== false; o.set({ selectable: !lk, evented: !lk }); if (lk) cv.discardActiveObject(); }
    cv.requestRenderAll(); X.snap(); drawLayers(); }, true);
  var dragI = -1;
  ly.addEventListener('dragstart', function (e) { var li = e.target.closest('[data-li]'); if (li) { dragI = +li.dataset.li; e.dataTransfer.effectAllowed = 'move'; li.classList.add('opacity-50'); } });
  ly.addEventListener('dragover', function (e) { if (dragI > -1) { e.preventDefault(); var li = e.target.closest('[data-li]'); ly.querySelectorAll('.drop').forEach(function (x) { x.classList.remove('drop'); }); if (li) li.classList.add('drop'); } });
  ly.addEventListener('drop', function (e) { e.preventDefault(); var li = e.target.closest('[data-li]'); if (dragI < 0 || !li) return; var o = cv.getObjects()[dragI]; o.moveTo(+li.dataset.li); dragI = -1; cv.requestRenderAll(); X.snap(); drawLayers(); });
  ly.addEventListener('dragend', function () { dragI = -1; drawLayers(); });

  /* ---------- 5) العناصر ---------- */
  // الملصق على اللوحة = نفس شكل المعاينة بالظبط (نص سطر واحد مقاس فعلي، والخلفية على قده)
  function badge(t, kind) { var fs = X.W * 0.04, ar = X.isAr(t);
    var tx = new fabric.Text(t, { fontSize: fs, fontWeight: 800, fill: kind === 2 ? S : '#fff', fontFamily: ar ? 'Cairo' : 'Inter', originX: 'center', originY: 'center', direction: ar ? 'rtl' : 'ltr' });
    var w = tx.width + fs * 1.9, h = fs * 2.05, bg;
    if (kind === 0) bg = new fabric.Rect({ width: w, height: h, rx: h / 2, ry: h / 2, fill: '#dc2626', originX: 'center', originY: 'center' });
    else if (kind === 1) bg = new fabric.Rect({ width: w, height: h, rx: h / 2, ry: h / 2, fill: P, originX: 'center', originY: 'center' });
    else if (kind === 2) bg = new fabric.Rect({ width: w, height: h, rx: fs * 0.15, ry: fs * 0.15, fill: A, originX: 'center', originY: 'center' });
    else { w = tx.width + fs * 2.6; bg = new fabric.Polygon([{ x: 0, y: 0 }, { x: w, y: 0 }, { x: w * 0.9, y: h / 2 }, { x: w, y: h }, { x: 0, y: h }, { x: w * 0.08, y: h / 2 }], { fill: S, originX: 'center', originY: 'center' }); }
    var g = new fabric.Group([bg, tx], { dzC: 1 }); if (kind === 2) g.set('angle', -4); return g; }
  var STK = L.stk.map(function (t, i) { return { t: t, k: i % 4 }; });
  $('dz-stk').innerHTML = STK.map(function (s, i) { var st = ['background:#dc2626;color:#fff;border-radius:999px', 'background:' + P + ';color:#fff;border-radius:999px', 'background:' + A + ';color:' + S + ';transform:rotate(-4deg)', 'background:' + S + ';color:#fff;clip-path:polygon(0 0,100% 0,90% 50%,100% 100%,0 100%,8% 50%)'][s.k];
    return '<button type="button" class="dz-el" data-stk="' + i + '" data-q="' + esc(s.t) + '"><span style="' + st + ';padding:.35rem 1.1rem;white-space:nowrap;font-weight:800;font-size:12px;display:inline-block">' + esc(s.t) + '</span></button>'; }).join('');
  var FRM = [['polaroid', '▯'], ['circle', '◯'], ['round', '▢'], ['arch', '⌒'], ['stack', '❏'], ['ring', '◎']];
  $('dz-frm').innerHTML = FRM.map(function (f) { return '<button type="button" class="dz-el !h-16 text-2xl" data-frm="' + f[0] + '" title="' + esc(L.frm[f[0]]) + '" aria-label="' + esc(L.frm[f[0]]) + '" data-q="frame ' + f[0] + ' إطار ' + esc(L.frm[f[0]]) + '">' + f[1] + '</button>'; }).join('');
  function frame(k) { var W = X.W, s = W * 0.45, g;
    if (k === 'polaroid') { var r = new fabric.Rect({ width: s + 40, height: s + 120, fill: '#fff', shadow: new fabric.Shadow({ color: 'rgba(0,0,0,.25)', blur: 30, offsetY: 12 }) }); var p = X.ph(20, 20, s, s); return [r, p].map(function (o, i) { o.set({ left: W * 0.27 + (i ? 20 : 0), top: X.H * 0.2 + (i ? 20 : 0), angle: -3 }); return o; }); }
    if (k === 'circle') return [X.ph(W * 0.275, X.H * 0.2, s, s, { circle: true })];
    if (k === 'ring') return [new fabric.Circle({ radius: s / 2 + 18, fill: '', stroke: P, strokeWidth: 10, left: W * 0.275 - 18, top: X.H * 0.2 - 18 }), X.ph(W * 0.275, X.H * 0.2, s, s, { circle: true })];
    if (k === 'round') return [X.ph(W * 0.275, X.H * 0.2, s, s * 1.2, { rx: W * 0.05 })];
    if (k === 'arch') return [X.ph(W * 0.275, X.H * 0.2, s, s * 1.3, { rx: s / 2 })];
    return [new fabric.Rect({ left: W * 0.3, top: X.H * 0.22, width: s, height: s, fill: P, opacity: 0.25, angle: 6, rx: 20, ry: 20 }), X.ph(W * 0.275, X.H * 0.2, s, s, { rx: 20 })]; }
  var LNS = [['M0 0 H300', 'line'], ['M0 0 H120 M180 0 H300', 'dash'], ['M0 0 Q75 -30 150 0 T300 0', 'wave'], ['M0 0 H280 M255 -18 L280 0 L255 18', 'arrow'], ['M0 20 C80 -20 220 -20 300 20', 'curve'], ['M0 0 H300 M0 12 H300', 'double']];
  $('dz-lns').innerHTML = LNS.map(function (l, i) { return '<button type="button" class="dz-el !h-12" data-ln="' + i + '" title="' + esc(L.lns[l[1]]) + '" aria-label="' + esc(L.lns[l[1]]) + '" data-q="line ' + l[1] + ' خط فاصل ' + esc(L.lns[l[1]]) + '"><svg viewBox="-10 -30 320 60" class="w-full h-6" fill="none" stroke="currentColor" stroke-width="10" stroke-linecap="round"><path d="' + l[0] + '"/></svg></button>'; }).join('');
  function pattern(k, col, bg) { var c = document.createElement('canvas'), n = 40; c.width = c.height = n; var x = c.getContext('2d'); x.fillStyle = bg; x.fillRect(0, 0, n, n); x.fillStyle = col; x.strokeStyle = col; x.lineWidth = 3;
    if (k === 0) { x.beginPath(); x.arc(n / 2, n / 2, 4, 0, 7); x.fill(); } else if (k === 1) { x.beginPath(); x.moveTo(0, n); x.lineTo(n, 0); x.stroke(); } else if (k === 2) { x.strokeRect(0, 0, n, n); } else { x.beginPath(); x.moveTo(0, n * 0.6); x.quadraticCurveTo(n / 4, n * 0.4, n / 2, n * 0.6); x.quadraticCurveTo(n * 0.75, n * 0.8, n, n * 0.6); x.stroke(); } return c; }
  var PAT = []; [[P, '#ffffff'], [A, S], ['#ffffff', P], [S, '#F6F8F6']].forEach(function (cc) { for (var k = 0; k < 4; k++) PAT.push([k, cc[0], cc[1]]); });
  $('dz-pat').innerHTML = PAT.slice(0, 12).map(function (p, i) { return '<button type="button" class="dz-el !h-12 !p-0 overflow-hidden" data-pat="' + i + '" title="' + esc(L.patT + ' ' + (i + 1)) + '" aria-label="' + esc(L.patT + ' ' + (i + 1)) + '" data-q="pattern نقش خلفية ' + esc(L.patT) + '"><img src="' + pattern(p[0], p[1] + '55', p[2]).toDataURL() + '" class="w-full h-full object-cover"></button>'; }).join('');
  var ICONS = Object.keys(C.icons || {});
  // مرادفات عربية للبحث في الأيقونات (أسماؤها في الشفرة إنجليزية)
  var ICA = { fire: 'نار حريق', snow: 'ثلج', trophy: 'كأس جائزة فوز', play: 'تشغيل فيديو', gear: 'إعدادات ترس', plus: 'زائد إضافة', user: 'شخص مستخدم عميل', users: 'فريق أشخاص عملاء', inbox: 'وارد رسائل', mail: 'بريد إيميل', star: 'نجمة تقييم', file: 'ملف مستند', list: 'قائمة', grid: 'شبكة', kanban: 'لوحة مهام', filter: 'تصفية فلتر', sort: 'ترتيب', refresh: 'تحديث', link: 'رابط', mic: 'ميكروفون صوت', download: 'تنزيل تحميل', upload: 'رفع', magnet: 'مغناطيس جذب', pin: 'موقع مكان دبوس', route: 'طريق مسار', eye: 'عين مشاهدة', click: 'ضغط نقر', heart: 'قلب حب', hash: 'هاشتاق وسم', flask: 'تجربة مختبر', layers: 'طبقات', chevron: 'سهم', dots: 'نقاط', wallet: 'محفظة مال', new: 'جديد', folder: 'مجلد', image: 'صورة', camera: 'كاميرا تصوير', key: 'مفتاح', sun: 'شمس', scissors: 'مقص', percent: 'نسبة خصم', coins: 'عملات مال نقود', globe: 'عالم موقع كرة', undo: 'تراجع', redo: 'إعادة', shapes: 'أشكال', pointer: 'مؤشر', up: 'أعلى سهم', down: 'أسفل سهم', lock: 'قفل أمان حماية', shield: 'درع حماية أمان', palette: 'ألوان تصميم', sliders: 'ضبط', id: 'بطاقة هوية', pencil: 'قلم كتابة', trash: 'سلة حذف', copy: 'نسخ', pause: 'إيقاف', ban: 'منع', share: 'مشاركة', chart: 'رسم بياني إحصاء', timer: 'مؤقت', clock: 'ساعة وقت', phone: 'هاتف اتصال جوال', chat: 'محادثة رسالة', calendar: 'تقويم موعد', bell: 'جرس تنبيه', building: 'شركة مبنى', check: 'صح تم', x: 'خطأ إغلاق', send: 'إرسال', megaphone: 'إعلان مكبر', zap: 'برق سرعة طاقة', spark: 'ذكاء لمعة', target: 'هدف', flag: 'علم راية', search: 'بحث', home: 'منزل بيت', plug: 'تكامل توصيل' };
  $('dz-ico').innerHTML = ICONS.map(function (k) { return '<button type="button" class="dz-el !h-11" data-ico="' + esc(k) + '" data-q="' + esc(k + ' ' + (ICA[k] || ICA[k.split('_')[0]] || '')) + '" title="' + esc(document.documentElement.lang === 'en' ? k.replace(/_/g, ' ') : (ICA[k] || ICA[k.split('_')[0]] || k).split(' ')[0]) + '"><svg viewBox="0 0 24 24" class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="' + esc(C.icons[k]) + '"/></svg></button>'; }).join('');
  $('dz-tsty').innerHTML = L.tsty.map(function (t, i) { var f = [['Amiri', 'Cairo'], ['Cairo', 'Tajawal'], ['Lalezar', 'Cairo'], ['Playfair Display', 'Inter']][i]; return '<button type="button" class="dz-add !mb-0" data-ts="' + i + '"><b style="font-family:\'' + f[0] + '\';font-size:20px;display:block">' + esc(t[0]) + '</b><span style="font-family:\'' + f[1] + '\';font-size:12px;color:#5C6862">' + esc(t[1]) + '</span></button>'; }).join('');
  document.addEventListener('click', function (e) { var b, W = X.W;
    if ((b = e.target.closest('[data-stk]'))) { var s = STK[+b.dataset.stk]; add(badge(s.t, s.k)); }
    else if ((b = e.target.closest('[data-frm]'))) { var objs = frame(b.dataset.frm); objs.forEach(function (o) { cv.add(o); }); cv.setActiveObject(objs[objs.length - 1]); cv.requestRenderAll(); X.snap(); X.sync(); }
    else if ((b = e.target.closest('[data-ln]'))) { var l = LNS[+b.dataset.ln]; add(new fabric.Path(l[0], { fill: '', stroke: S, strokeWidth: 8, strokeLineCap: 'round', scaleX: W / 700, scaleY: W / 700, dzC: 1 })); }
    else if ((b = e.target.closest('[data-pat]'))) { var p = PAT[+b.dataset.pat]; cv.setBackgroundColor(new fabric.Pattern({ source: pattern(p[0], p[1] + '55', p[2]), repeat: 'repeat' }), function () { cv.requestRenderAll(); X.snap(); }); }
    else if ((b = e.target.closest('[data-ico]'))) { add(new fabric.Path(C.icons[b.dataset.ico], { fill: '', stroke: P, strokeWidth: 1.6, strokeLineCap: 'round', strokeLineJoin: 'round', scaleX: W / 160, scaleY: W / 160, dzC: 1 })); }
    else if ((b = e.target.closest('[data-ts]'))) { var i = +b.dataset.ts, t = L.tsty[i], f = [['Amiri', 'Cairo'], ['Cairo', 'Tajawal'], ['Lalezar', 'Cairo'], ['Playfair Display', 'Inter']][i];
      var h1 = X.TC(t[0], { fontFamily: f[0], fontSize: W * 0.09, fontWeight: 700, top: 0, left: 0, width: W * 0.8 }), h2 = X.TC(t[1], { fontFamily: f[1], fontSize: W * 0.035, fill: '#5C6862', top: W * 0.13, left: 0, width: W * 0.8 });
      add(new fabric.Group([h1, h2], { dzC: 1 })); }
  });
  function norm(v) { return String(v).toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/[\u064B-\u0652\u0640]/g, ''); }
  var elNo = document.createElement('p'); elNo.className = 'text-xs text-ink-500 text-center py-4'; elNo.setAttribute('role', 'status'); elNo.hidden = true; elNo.textContent = L.nothing; $('dz-el-q').insertAdjacentElement('afterend', elNo);
  $('dz-el-q').addEventListener('input', function () { var v = norm(this.value.trim()), n = 0; document.querySelectorAll('[data-pane="el"] [data-q]').forEach(function (b) { var ok = !v || norm(b.dataset.q).indexOf(v) > -1; b.hidden = !ok; if (ok) n++; }); elNo.hidden = n > 0; });

  /* ---------- 6) تصميم من جملة: الذكاء الاصطناعي بيختار التخطيط والمود والنصوص والصورة ---------- */
  var MOODS = { bold: { bg: P, fg: '#fff', ac: A, sub: 'rgba(255,255,255,.85)', tf: 'Cairo' }, elegant: { bg: '#faf7f2', fg: '#1c1917', ac: '#b08d57', sub: '#57534e', tf: 'Amiri' }, fresh: { bg: '#ecfdf5', fg: '#064e3b', ac: '#0CD273', sub: '#047857', tf: 'Tajawal' },
    warm: { bg: '#fff7ed', fg: '#431407', ac: '#ea580c', sub: '#9a3412', tf: 'Changa' }, dark: { bg: '#081510', fg: '#fff', ac: A, sub: 'rgba(255,255,255,.75)', tf: 'Cairo' } };
  function layout(d) { var W = X.W, H = X.H, m = MOODS[d.mood] || MOODS.bold, T = X.T, TC = X.TC, o = [], title = d.title || X.CO, sub = d.sub || K.tagline || '', cta = d.cta || L.cta, foot = X.FOOT ? X.CO + '   ·   ' + X.FOOT : X.CO;
    var tt = { fontFamily: m.tf, fontWeight: m.tf === 'Amiri' ? 700 : 900, fill: m.fg };
    if (d.layout === 'hero') { o.push(X.ph(0, 0, W, H), X.R(0, H * 0.45, W, H * 0.55, '', { fill: new fabric.Gradient({ type: 'linear', coords: { x1: 0, y1: 0, x2: 0, y2: H * 0.55 }, colorStops: [{ offset: 0, color: 'rgba(0,0,0,0)' }, { offset: 1, color: 'rgba(0,0,0,.85)' }] }) }),
      T(title, Object.assign({}, tt, { fill: '#fff', top: H * 0.62, fontSize: W * 0.085 })), T(sub, { top: H * 0.78, fontSize: W * 0.036, fill: 'rgba(255,255,255,.85)' }), X.pill(cta, W * 0.08, H * 0.88, m.ac, m.bg === '#081510' ? '#081510' : '#fff', W * 0.03)); return { bg: '#000', objs: o }; }
    if (d.layout === 'split') { o.push(X.ph(W / 2, 0, W / 2, H), T(title, Object.assign({}, tt, { top: H * 0.22, fontSize: W * 0.075, left: W * 0.05, width: W * 0.42 })), T(sub, { top: H * 0.5, fontSize: W * 0.032, fill: m.sub, left: W * 0.05, width: W * 0.42 }), X.pill(cta, W * 0.05, H * 0.72, m.ac, '#fff', W * 0.03), T(X.CO, { top: H * 0.9, fontSize: W * 0.024, fill: m.sub, left: W * 0.05, width: W * 0.42 })); return { bg: m.bg, objs: o }; }
    if (d.layout === 'card') { o.push(X.circ(W * 0.85, H * 0.12, W * 0.25, m.ac, { opacity: 0.25 }), X.R(W * 0.08, H * 0.08, W * 0.84, H * 0.56, '#fff', { rx: W * 0.04, ry: W * 0.04, shadow: new fabric.Shadow({ color: 'rgba(0,0,0,.18)', blur: 40, offsetY: 18 }) }), X.ph(W * 0.11, H * 0.11, W * 0.78, H * 0.5, { rx: W * 0.03 }),
      X.TC(title, Object.assign({}, tt, { top: H * 0.68, fontSize: W * 0.07 })), X.TC(sub, { top: H * 0.8, fontSize: W * 0.032, fill: m.sub }), X.TC(foot, { top: H * 0.92, fontSize: W * 0.024, fill: m.sub })); return { bg: m.bg, objs: o }; }
    if (d.layout === 'badge') { o.push(X.circ(W * 0.5, H * 0.38, W * 0.3, m.ac, { opacity: 0.18 }), X.ph(W * 0.25, H * 0.13, W * 0.5, W * 0.5, { circle: true }), badge(d.badge || L.off, 0),
      X.TC(title, Object.assign({}, tt, { top: H * 0.66, fontSize: W * 0.075 })), X.TC(sub, { top: H * 0.78, fontSize: W * 0.032, fill: m.sub }), X.pill(cta, W * 0.5, H * 0.87, m.ac, '#fff', W * 0.03, true)); o[2].set({ left: W * 0.66, top: H * 0.1, dzC: 0 }); return { bg: m.bg, objs: o }; }
    if (d.layout === 'minimal') { o.push(X.R(W * 0.46, H * 0.3, W * 0.08, 4, m.ac), X.TC(title, Object.assign({}, tt, { top: H * 0.36, fontSize: W * 0.08 })), X.TC(sub, { top: H * 0.55, fontSize: W * 0.032, fill: m.sub, left: W * 0.15, width: W * 0.7 }), X.TC(X.CO, { top: H * 0.86, fontSize: W * 0.026, fill: m.sub, fontWeight: 700 })); return { bg: m.bg, objs: o }; }
    o.push(X.circ(W * 0.1, H * 0.1, W * 0.2, m.ac, { opacity: 0.3 }), X.circ(W * 0.92, H * 0.9, W * 0.26, m.ac, { opacity: 0.2 }), X.TC(title, Object.assign({}, tt, { top: H * 0.3, fontSize: W * 0.1, left: W * 0.08, width: W * 0.84 })), X.TC(sub, { top: H * 0.55, fontSize: W * 0.036, fill: m.sub, left: W * 0.1, width: W * 0.8 }), X.pill(cta, W * 0.5, H * 0.7, m.ac, m.bg === '#081510' ? '#081510' : '#fff', W * 0.034, true), X.TC(foot, { top: H * 0.9, fontSize: W * 0.024, fill: m.sub }));
    return { bg: m.bg, objs: o }; }
  function paint(r, noKit) { X.setLock(true); cv.clear(); cv.setBackgroundColor(r.bg, function () {}); r.objs.forEach(function (o) { cv.add(o); }); X.setLock(false); cv.discardActiveObject(); cv.requestRenderAll(); if (!noKit) document.dispatchEvent(new CustomEvent('dz:tpl')); }
  function busy(b, on, txt) { b.disabled = on; var sp = b.querySelector('span'); if (sp) { if (on) { sp.dataset.o = sp.textContent; sp.textContent = txt; } else if (sp.dataset.o) sp.textContent = sp.dataset.o; } b.classList.toggle('animate-pulse', on); }
  // الصورة تذهب إلى المكان الذي حُجز لها في هذا التصميم وحده
  function genInto(prompt) { var st = $('dz-ai-st'), key = PRO.pageKey(), ph = cv.getObjects().filter(function (o) { return o.dzRole === 'ph'; })[0]; st.textContent = L.imgWait;
    PRO.genImage(prompt, PRO.aspect(), st, function (src) { if (src) PRO.place(src, ph, key, st); }); }
  var MORE = {
    ailayout: function () { PRO.askAI(MORE.ailayoutNow); },
    ailayoutNow: function () { var b = document.querySelector('[data-cmd="ailayout"]'); busy(b, true, L.aiBusy);
      post({ action: 'ai', mode: 'layout', topic: $('dz-ai-brief').value, lang: window.dzAiLang ? dzAiLang() : '' }).then(function (d) { busy(b, false); if (!d.ok) return X.toast(d.error || L.err, 'error');
        paint(layout(d)); X.snap(); X.toast(L.aiDone);
        if (d.image_prompt && C.hf && $('dz-ai-withimg').checked && cv.getObjects().some(function (o) { return o.dzRole === 'ph'; })) genInto(d.image_prompt);
      }).catch(function () { busy(b, false); X.toast(L.err, 'error'); }); },
    aicarousel: function (ok) { if (ok !== true && X.cv.getObjects().length) return window.dzAsk(L.carQ || L.newQ, { title: L.newT, ok: L.newOk, icon: '▦' }).then(function (y) { if (y) MORE.aicarousel(true); }); var b = document.querySelector('[data-cmd="aicarousel"]'); busy(b, true, L.carBusy);
      post({ action: 'ai', mode: 'carousel', topic: $('dz-ai-car').value, lang: window.dzAiLang ? dzAiLang() : '' }).then(function (d) { busy(b, false); if (!d.ok) return X.toast(d.error || L.err, 'error');
        if (PRO.isBusy()) return X.toast(L.waitLoad, 'info');
        (window.dzKit ? window.dzKit.prep() : Promise.resolve(function () {})).then(function (brandIt) { X.setSize('1080x1350'); var W = X.W, H = X.H, n = d.slides.length, out = [];
        d.slides.forEach(function (s, i) { var first = i === 0, last = i === n - 1, objs = [];
          if (first) objs.push(X.circ(W * 0.9, H * 0.08, W * 0.4, A, { opacity: 0.35 }), X.T(s.title, { top: H * 0.28, fontSize: W * 0.1, fill: '#fff', fontWeight: 900, lineHeight: 1.1 }), X.T(s.body, { top: H * 0.62, fontSize: W * 0.04, fill: 'rgba(255,255,255,.85)' }), X.T(L.swipeSide + '  ←', { top: H * 0.85, fontSize: W * 0.04, fill: A, fontWeight: 700 }));
          else if (last) objs.push(X.TC(s.title, { top: H * 0.3, fontSize: W * 0.085, fontWeight: 900, fill: S }), X.TC(s.body, { top: H * 0.48, fontSize: W * 0.04, fill: '#424E48', left: W * 0.12, width: W * 0.76 }), X.pill(X.WA ? L.orderWa : L.cta, W * 0.5, H * 0.7, P, '#fff', W * 0.036, true), X.TC(X.CO + (X.FOOT ? '\n' + X.FOOT : ''), { top: H * 0.84, fontSize: W * 0.03, fill: '#5C6862' }));
          else objs.push(X.T(String(i).padStart(2, '0'), { top: H * 0.1, fontSize: W * 0.16, fontWeight: 900, fill: A, fontFamily: 'Inter' }), X.R(W * 0.08, H * 0.3, W * 0.12, 6, P), X.T(s.title, { top: H * 0.34, fontSize: W * 0.075, fontWeight: 900, fill: S }), X.T(s.body, { top: H * 0.55, fontSize: W * 0.042, fill: '#2C3A33', lineHeight: 1.45 }));
          objs.push(X.T((i + 1) + ' / ' + n, { top: H * 0.94, fontSize: W * 0.026, fill: first ? 'rgba(255,255,255,.6)' : '#8C9992', fontFamily: 'Inter', textAlign: 'left', direction: 'ltr' }));
          paint({ bg: first ? X.grad([P, S]) : last ? '#F6F8F6' : '#ffffff', objs: objs }, true); brandIt(); out.push(X.json()); });
        PRO.loadPages(out, $('dz-ai-car').value || L.t14); X.toast(L.carDone.replace('%s', n)); });
      }).catch(function () { busy(b, false); X.toast(L.err, 'error'); }); },
    resizeall: function () { var b = document.querySelector('[data-cmd="resizeall"]'); busy(b, true, L.aiBusy);
      if (PRO.isBusy()) { busy(b, false); return X.toast(L.waitLoad, 'info'); }
      // كل صفحات المشروع، ولكل نسخة معاينة، والحفظ واحدًا بعد الآخر
      var src = PRO.current().filter(Boolean).map(function (j) { return JSON.parse(j); }), base = $('dz-name').value, now = X.W + 'x' + X.H, good = 0, err = '';
      var sizes = Object.keys(L.sizes).filter(function (k) { return k !== now; });
      (function next(i) { if (i >= sizes.length) { busy(b, false); X.toast(good === sizes.length ? L.resizeDone.replace('%s', good) : (good + ' / ' + sizes.length + (err ? ' · ' + err : '')), good === sizes.length ? undefined : 'error'); PRO.mine(); return; }
        var sz = sizes[i], p = sz.split('x'), W = +p[0], H = +p[1], nm = base + ' - ' + L.sizes[sz];
        var pgs = src.map(function (d) { var f = X.refit(d, W, H); if (window.dzSmart) { var o = JSON.parse(window.dzSmart({ w: d.w, h: d.h, name: nm, c: d.c }, W, H)); if (f.c.background !== undefined) o.c.background = f.c.background; if (f.c.overlay !== undefined) o.c.overlay = f.c.overlay; return JSON.stringify(o); } f.name = nm; return JSON.stringify(f); });
        PRO.thumbOf(pgs[0]).then(function (th) { return post({ action: 'dsave', id: 0, name: nm, w: W, h: H, pages: pgs.length, data: JSON.stringify({ v: 2, pages: pgs }), thumb: th }); }).then(function (r) { if (r && r.ok) good++; else err = (r && r.error) || ''; }).catch(function () {}).then(function () { next(i + 1); }); })(0);
    }
  };
  document.addEventListener('click', function (e) { var b = e.target.closest('[data-cmd]'); if (b && MORE[b.dataset.cmd]) { e.stopImmediatePropagation(); MORE[b.dataset.cmd](); } }, true);
  window.dzPlus = { layout: layout, paint: paint, copy: copy, paste: paste, showFloat: showFloat };
  drawLayers();
})();
