/* المصمم (زي كانفا) مبني على Fabric.js: مقاسات، قوالب بألوان الشركة، نص/أشكال/صور، خصائص، طبقات، تراجع، حفظ تلقائي، تصدير وحفظ في المكتبة */
(function () {
  var C = window.DZ; if (!C || !window.fabric) return; var L = C.L;
  /* نافذة تأكيد بشكل المنصة بدل confirm() بتاعة المتصفح. بترجع Promise: true/false (أو النص لو فيها حقل) */
  window.dzAsk = function (msg, o) { o = o || {}; var es = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    return new Promise(function (res) { var d = document.createElement('dialog'), out = o.input != null ? null : false;
      d.className = 'w-[min(440px,92vw)] p-0 rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl';
      d.innerHTML = '<form method="dialog" class="p-6"><div class="flex items-start gap-4"><span class="shrink-0 w-11 h-11 rounded-2xl grid place-items-center text-lg font-black ' + (o.danger ? 'bg-red-50 text-red-600' : 'bg-brand-50 text-brand-600') + '">' + (o.icon || (o.danger ? '!' : '?')) + '</span><div class="flex-1 min-w-0">'
        + (o.title ? '<h3 class="text-base font-bold text-ink-900 mb-1">' + es(o.title) + '</h3>' : '') + '<p class="text-sm text-ink-600 leading-7">' + es(msg) + '</p>'
        + (o.input != null ? '<input data-v class="input w-full mt-3" maxlength="80" value="' + es(o.input) + '">' : '') + '</div></div>'
        + '<div class="flex flex-wrap justify-end gap-2 mt-6"><button type="button" class="btn-ghost" data-x>' + es(o.cancel || L.cancel || 'Cancel') + '</button><button type="submit" class="btn-primary' + (o.danger ? ' fx-dg' : '') + '" data-ok>' + es(o.ok || L.ok || 'OK') + '</button></div></form>';
      document.body.appendChild(d);
      d.querySelector('[data-x]').onclick = function () { d.close(); };
      d.querySelector('form').onsubmit = function (e) { e.preventDefault(); var v = d.querySelector('[data-v]'); out = v ? v.value.trim() : true; if (v && !out) { v.focus(); return; } d.close(); };
      if (o.escVal !== undefined) d.addEventListener('cancel', function () { out = o.escVal; });
      d.addEventListener('close', function () { d.remove(); res(out); });
      d.showModal(); var f = d.querySelector('[data-v]') || d.querySelector('[data-ok]'); setTimeout(function () { f.focus(); if (f.select) f.select(); }, 30); }); };

  var KEY = 'dz_draft_' + (location.host || '') + '_' + ((window.DZ && DZ.ws) || '') + '_' + ((window.DZ && DZ.uid) || ''), W = 1080, H = 1080, zoom = 1, hist = [], fut = [], lock = false, saveT = null, snapT = 0;
  var PROPS = ['name', 'lockMovementX', 'lockMovementY', 'selectable', 'evented', 'dzRole', 'dzCircle', 'dzRx', 'dzF', 'dzFill', 'dzCrop', 'globalCompositeOperation'];
  // حرف الاختصار مهما كانت لغة لوحة المفاتيح (في العربية e.key حرف عربي، فنأخذ موضع المفتاح)
  window.dzKey = function (e) { var k = String(e.key || '').toLowerCase(); return k.length === 1 && !/[a-z]/.test(k) && /^Key[A-Z]$/.test(e.code || '') ? e.code.slice(3).toLowerCase() : k; };
  // هل يكتب المستخدم، أو توجد نافذة مفتوحة؟ عندها لا تعمل اختصارات اللوحة
  window.dzTyping = function () { var ae = document.activeElement, o = cv.getActiveObject(); return !!((ae && /INPUT|TEXTAREA|SELECT/.test(ae.tagName) && ae.type !== 'range' && ae.type !== 'checkbox' && ae.type !== 'color' && ae !== cv.hiddenTextarea) || (o && o.isEditing) || document.querySelector('dialog[open]')); };
  var B = C.brand.concat(['#0f172a', '#ffffff']), P = B[0], S = B[1] || '#0f172a', A = B[2] || '#f59e0b';
  var cv = new fabric.Canvas('dz-c', { preserveObjectStacking: true, backgroundColor: '#ffffff', selectionColor: 'rgba(37,99,235,.08)', selectionBorderColor: '#2563eb' });
  fabric.Object.prototype.set({ transparentCorners: false, cornerColor: '#fff', cornerStrokeColor: '#2563eb', borderColor: '#2563eb', cornerSize: 11, cornerStyle: 'circle', padding: 4 });
  var $ = function (id) { return document.getElementById(id); }, stage = $('dz-stage');
  function isAr(t) { return /[؀-ۿ]/.test(t || ''); }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }

  /* ---------- المقاس والتكبير ---------- */
  function fit() { var r = stage.getBoundingClientRect(); zoom = Math.max(0.05, Math.min((r.width - 64) / W, (r.height - 64) / H, 2)); apply(); }
  function apply() { cv.setZoom(zoom); cv.setDimensions({ width: W * zoom, height: H * zoom }); $('dz-zoom').textContent = Math.round(zoom * 100) + '%'; }
  // مقاس غير موجود في القائمة (مشروع محفوظ بمقاس مخصص) يُضاف إليها بدل أن تظهر فارغة
  function sizeOpt(v) { var s = $('dz-size'); if (!s.querySelector('option[value="' + v + '"]')) { var o = document.createElement('option'); o.value = v; o.textContent = v.replace('x', ' × '); s.insertBefore(o, s.querySelector('option[value="custom"]')); } s.value = v; }
  // تحويل تصميم إلى مقاس آخر: الخلفيات تغطي المقاس الجديد، والباقي يُكبَّر أو يُصغَّر بنسبة واحدة حول المنتصف
  function refit(d, W2, H2) { var c = JSON.parse(JSON.stringify(d.c)), W0 = d.w, H0 = d.h, s = Math.min(W2 / W0, H2 / H0), fc = Math.max(W2 / W0, H2 / H0);
    (c.objects || []).forEach(function (o) { var sx = o.scaleX || 1, sy = o.scaleY || 1, ow = (o.width || 0) * sx, oh = (o.height || 0) * sy, bar = !o.angle && ow >= W0 * 0.95 && oh < H0 * 0.6, k = !bar && ow >= W0 * 0.95 && oh >= H0 * 0.6 ? fc : s;
      if (bar) { o.scaleX = sx * W2 / W0; o.scaleY = sy * s; o.left = o.left * W2 / W0; o.top = o.top * H2 / H0; return; }
      o.scaleX = sx * k; o.scaleY = sy * k; o.left = W2 / 2 + (o.left - W0 / 2) * k; o.top = H2 / 2 + (o.top - H0 / 2) * k; });
    ['background', 'overlay'].forEach(function (b) { var g = c[b]; if (g && g.coords && g.gradientUnits !== 'percentage') { ['x1', 'x2'].forEach(function (x) { if (g.coords[x] != null) g.coords[x] *= W2 / W0; }); ['y1', 'y2'].forEach(function (y) { if (g.coords[y] != null) g.coords[y] *= H2 / H0; }); } });
    return { w: W2, h: H2, name: d.name, c: c }; }
  function setSize(v, keep) { var p = v.split('x'), nw = +p[0], nh = +p[1]; if (!(nw > 0 && nh > 0) || (keep && lock)) { sizeOpt(W + 'x' + H); return; }
    if (keep && (nw !== W || nh !== H)) { flush(); var d = refit(JSON.parse(json()), nw, nh); if (window.dzRefitPages) window.dzRefitPages(function (x) { return JSON.stringify(refit(JSON.parse(x), nw, nh)); }); load(JSON.stringify(d), snap); return; }
    W = nw; H = nh; sizeOpt(v); fit(); cv.requestRenderAll(); }
  window.addEventListener('resize', fit);
  $('dz-size').addEventListener('change', function () { setSize(this.value, true); });

  /* ---------- التاريخ والحفظ التلقائي ---------- */
  function json() { return JSON.stringify({ w: W, h: H, name: $('dz-name').value, c: cv.toJSON(PROPS) }); }
  window.dzSeq = 0; // رقم آخر تعديل: لنعرف هل عدّل المستخدم أثناء انتظار الحفظ
  function mark() { window.dzSeq++; if (window.dzTouched) window.dzDirty = true; clearTimeout(saveT); saveT = setTimeout(persist, 600); }
  // المسودة المحلية تشمل كل الصفحات. فشلها (امتلاء مساحة المتصفح) لا يوقف الحفظ في المشاريع
  function persist() { var ok = true, cloud = window.dzCloudId && window.dzCloudId();
    if (window.dzTouched) { try { localStorage.setItem(KEY, window.dzDraft ? window.dzDraft() : json()); } catch (e) { ok = false; } if (cloud ? window.dzDirty : true) $('dz-saved').textContent = cloud ? L.unsaved : (ok ? L.draft : L.draftFail); }
    if (window.dzAuto) window.dzAuto(); }
  function clearDraft() { clearTimeout(saveT); try { localStorage.removeItem(KEY); } catch (e) {} }
  // خطوة التراجع {s, a}: الصور المضمّنة في a بمرجع مشترك مع الخطوة السابقة، فصورة 1 ميجابايت تُحفظ مرة لا 60 مرة
  function pack(j, old) { var a = [], s = j.replace(/"data:[^"\\]{200,}"/g, function (m) { var v = m.slice(1, -1), k; if (old) for (k = 0; k < old.a.length; k++) if (old.a[k].length === v.length && old.a[k] === v) { v = old.a[k]; break; }
      if (!old || k === old.a.length) { for (k = 0; k < a.length; k++) if (a[k] === v) break; v = k < a.length ? a[k] : JSON.parse(m); } a.push(v); return '"\uE000' + (a.length - 1) + '"'; }); return { s: s, a: a }; }
  function unpack(e) { return e.s.replace(/"\uE000(\d+)"/g, function (m, i) { return e.a[+i] == null ? m : '"' + e.a[+i] + '"'; }); }
  function same(x, y) { return x.s === y.s && x.a.length === y.a.length && x.a.every(function (v, i) { return v === y.a[i]; }); }
  function snap() { clearTimeout(snapT); snapT = 0; if (lock) return; var o = hist[hist.length - 1], j = pack(json(), o); if (o && same(o, j)) { layers(); return; } hist.push(j); if (hist.length > 60) hist.shift(); fut = []; layers(); mark(); }
  // إضافة أو حذف عدة عناصر معًا = خطوة تراجع واحدة
  function queueSnap() { if (lock) return; clearTimeout(snapT); snapT = setTimeout(snap, 0); }
  function flush() { if (snapT) snap(); }
  // لا تُعدّ الصفحة معدَّلة قبل أول تفاعل من المستخدم (تحميل القالب الافتتاحي لا يُحسب)
  ['pointerdown', 'keydown', 'drop'].forEach(function (ev) { document.addEventListener(ev, function () { window.dzTouched = true; }, true); });
  window.addEventListener('beforeunload', function (e) { if (window.dzDirty && (cv.getObjects().length || (window.dzCloudId && window.dzCloudId()) || (window.dzPro && window.dzPro.pages().length > 1))) { // تفريغ مشروع محفوظ تعديل أيضًا
    e.preventDefault(); e.returnValue = ''; } });
  function load(s, cb, withName) { var d = JSON.parse(s); lock = true; W = d.w; H = d.h; sizeOpt(W + 'x' + H); if (withName && d.name) $('dz-name').value = d.name;
    cv.loadFromJSON(d.c, function () { fit(); cv.requestRenderAll(); lock = false; layers(); if (cb) cb(); }); }
  function undo() { if (lock) return; flush(); if (hist.length < 2) return; fut.push(hist.pop()); load(unpack(hist[hist.length - 1]), mark); }
  function redo() { if (lock || !fut.length) return; var s = fut.pop(); hist.push(s); load(unpack(s), mark); }
  cv.on('object:modified', snap); cv.on('object:added', queueSnap); cv.on('object:removed', queueSnap);
  cv.on('text:changed', function () { clearTimeout(snapT); snapT = setTimeout(snap, 500); });

  /* ---------- إضافة عناصر ---------- */
  function center(o) { cv.add(o); if (o.left == null || o.dzCenter) { o.center(); } o.setCoords(); cv.setActiveObject(o); cv.requestRenderAll(); return o; }
  function text(t, o) { var ar = isAr(t); return new fabric.Textbox(t, Object.assign({ width: W * 0.8, fontFamily: ar ? 'Cairo' : 'Inter', fontSize: 64, fill: S, textAlign: ar ? 'right' : 'left', direction: ar ? 'rtl' : 'ltr', lineHeight: 1.2, splitByGrapheme: false }, o || {})); }
  var ADD = {
    h1: function () { return text((C.cpitem && C.title) || L.h1, { fontSize: Math.round(W * 0.09), fontWeight: 900, dzCenter: 1, textAlign: 'center' }); },
    h2: function () { return text(L.h2, { fontSize: Math.round(W * 0.055), fontWeight: 700, dzCenter: 1, textAlign: 'center' }); },
    p: function () { return text(L.p, { fontSize: Math.round(W * 0.035), dzCenter: 1, textAlign: 'center', width: W * 0.7 }); },
    badge: function () { return group([new fabric.Circle({ radius: W * 0.11, fill: '#dc2626', originX: 'center', originY: 'center' }), text('-30%', { fontSize: W * 0.07, fontWeight: 900, fill: '#fff', originX: 'center', originY: 'center', width: W * 0.2, textAlign: 'center', fontFamily: 'Inter' })]); },
    cta: function () { var t = text(L.cta, { fontSize: W * 0.04, fontWeight: 700, fill: '#fff', originX: 'center', originY: 'center', textAlign: 'center', width: W * 0.4 }); return group([new fabric.Rect({ width: W * 0.42, height: W * 0.1, rx: W * 0.025, ry: W * 0.025, fill: S, originX: 'center', originY: 'center' }), t]); },
    quote: function () { return group([text('“', { fontSize: W * 0.2, fill: P, fontFamily: 'Playfair Display', originX: 'center', top: -W * 0.12, textAlign: 'center', width: W * 0.2 }), text(L.quote, { fontSize: W * 0.045, fontWeight: 700, originX: 'center', textAlign: 'center', width: W * 0.75 }), text(L.quoteBy, { fontSize: W * 0.03, fill: '#64748b', originX: 'center', top: W * 0.13, textAlign: 'center', width: W * 0.6 })]); },
    brandname: function () { return text(C.company || L.company, { fontSize: W * 0.05, fontWeight: 900, fill: P, dzCenter: 1, textAlign: 'center' }); },
    tagline: function () { return text(C.tagline, { fontSize: W * 0.032, fill: S, dzCenter: 1, textAlign: 'center' }); },
    rect: function () { return new fabric.Rect({ width: W * 0.4, height: W * 0.25, fill: P, dzCenter: 1 }); },
    round: function () { return new fabric.Rect({ width: W * 0.4, height: W * 0.25, rx: W * 0.04, ry: W * 0.04, fill: P, dzCenter: 1 }); },
    circle: function () { return new fabric.Circle({ radius: W * 0.15, fill: A, dzCenter: 1 }); },
    tri: function () { return new fabric.Triangle({ width: W * 0.3, height: W * 0.26, fill: P, dzCenter: 1 }); },
    line: function () { return new fabric.Line([0, 0, W * 0.5, 0], { stroke: S, strokeWidth: 8, dzCenter: 1 }); },
    star: function () { var pts = []; for (var i = 0; i < 10; i++) { var r = i % 2 ? W * 0.06 : W * 0.14, a = Math.PI / 5 * i - Math.PI / 2; pts.push({ x: r * Math.cos(a), y: r * Math.sin(a) }); } return new fabric.Polygon(pts, { fill: A, dzCenter: 1 }); },
    arrow: function () { return new fabric.Path('M0 20 H120 M95 0 L125 20 L95 40', { stroke: S, strokeWidth: 10, fill: '', strokeLineCap: 'round', strokeLineJoin: 'round', scaleX: W / 700, scaleY: W / 700, dzCenter: 1 }); },
    blob: function () { return new fabric.Path('M60 70c30-40 100-30 120 10s10 90-40 100-110 0-110-50 10-30 30-60z', { fill: P, opacity: 0.9, scaleX: W / 400, scaleY: W / 400, dzCenter: 1 }); },
    frame: function () { return new fabric.Rect({ width: W * 0.9, height: H * 0.9, fill: '', stroke: P, strokeWidth: W * 0.012, rx: W * 0.02, ry: W * 0.02, dzCenter: 1 }); }
  };
  function group(objs) { var g = new fabric.Group(objs, { dzCenter: 1 }); return g; }
  document.querySelectorAll('[data-add]').forEach(function (b) { b.addEventListener('click', function () { var o = ADD[b.dataset.add](); center(o); }); });

  /* ---------- الصور ---------- */
  function addImg(url, n) { fabric.Image.fromURL(url, function (im) { if (!im || !im.width) return toast(L.err, 'error'); var k = Math.min(W * 0.8 / im.width, H * 0.8 / im.height, 1); im.set({ scaleX: k, scaleY: k }); center(im); if (n) { im.set({ left: im.left + n * 40, top: im.top + n * 40 }); im.setCoords(); cv.requestRenderAll(); } }, { crossOrigin: 'anonymous' }); }
  // صور الجهاز: الأنواع التي يعرضها المتصفح فقط، والكبيرة تُصغَّر حتى يبقى المشروع قابلًا للحفظ
  function addFile(f, n) { if (!/^image\/(png|jpe?g|webp|gif)$/i.test(f.type)) return toast(L.badImg, 'error');
    var o = cv.getActiveObject(), use = function (d) { if (!n && o && o.dzRole === 'ph' && cv.contains(o)) fillPh(o, d); else addImg(d, (n || 0) % 8); }, u = URL.createObjectURL(f), im = new Image();
    im.onerror = function () { URL.revokeObjectURL(u); toast(L.badImg, 'error'); };
    im.onload = function () { var k = Math.min(1, 2000 / Math.max(im.naturalWidth, im.naturalHeight));
      if (k === 1 && f.size <= 1572864) { var r = new FileReader(); r.onload = function () { URL.revokeObjectURL(u); use(r.result); }; r.onerror = im.onerror; r.readAsDataURL(f); return; }
      var c = document.createElement('canvas'); c.width = Math.max(1, Math.round(im.naturalWidth * k)); c.height = Math.max(1, Math.round(im.naturalHeight * k)); c.getContext('2d').drawImage(im, 0, 0, c.width, c.height); URL.revokeObjectURL(u); use(c.toDataURL(/jpe?g/i.test(f.type) ? 'image/jpeg' : 'image/webp', 0.9)); };
    im.src = u; }
  $('dz-up').addEventListener('change', function () { [].forEach.call(this.files, addFile); this.value = ''; });
  ['dragenter', 'dragover'].forEach(function (ev) { stage.addEventListener(ev, function (e) { e.preventDefault(); $('dz-drop').classList.remove('hidden'); }); });
  ['dragleave', 'drop'].forEach(function (ev) { stage.addEventListener(ev, function (e) { e.preventDefault(); $('dz-drop').classList.add('hidden'); if (ev === 'drop') [].forEach.call(e.dataTransfer.files || [], addFile); }); });
  document.addEventListener('paste', function (e) { if (window.dzTyping()) return; [].forEach.call((e.clipboardData || {}).files || [], addFile); });

  /* ---------- الخلفية والألوان ---------- */
  var SW = B.concat(['#ef4444', '#f97316', '#eab308', '#22c55e', '#06b6d4', '#8b5cf6', '#ec4899', '#f8fafc', '#e2e8f0', '#64748b', '#000000']).filter(function (v, i, a) { return a.indexOf(v) === i; }).slice(0, 18);
  var GR = [[P, A], ['#0f172a', '#334155'], ['#f97316', '#ec4899'], ['#06b6d4', '#2563eb'], ['#22c55e', '#0d9488'], ['#fde68a', '#f59e0b'], ['#e0e7ff', '#fce7f3'], ['#111827', P]];
  $('dz-bgc').innerHTML = SW.map(function (c) { return '<button type="button" class="dz-sw" data-bg="' + c + '" title="' + c + '" aria-label="' + c + '" style="background:' + c + '"></button>'; }).join('');
  $('dz-bgg').innerHTML = GR.map(function (g, i) { return '<button type="button" class="dz-sw !h-12" data-gr="' + i + '" title="' + g[0] + ' → ' + g[1] + '" aria-label="' + g[0] + ' → ' + g[1] + '" style="background:linear-gradient(135deg,' + g[0] + ',' + g[1] + ')"></button>'; }).join('');
  $('dz-brand').innerHTML = B.slice(0, -2).map(function (c) { return '<button type="button" class="dz-sw !w-10 !h-10" data-col="' + c + '" style="background:' + c + '" title="' + c + '"></button>'; }).join('');
  $('pp-sw').innerHTML = SW.slice(0, 10).map(function (c) { return '<button type="button" class="dz-sw !w-5 !h-5" data-col="' + c + '" title="' + c + '" aria-label="' + c + '" style="background:' + c + '"></button>'; }).join('');
  function grad(g) { return new fabric.Gradient({ type: 'linear', gradientUnits: 'pixels', coords: { x1: 0, y1: 0, x2: W, y2: H }, colorStops: [{ offset: 0, color: g[0] }, { offset: 1, color: g[1] }] }); }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-bg]'); if (b) { cv.setBackgroundColor(b.dataset.bg, function () { cv.requestRenderAll(); snap(); }); return; }
    b = e.target.closest('[data-gr]'); if (b) { cv.setBackgroundColor(grad(GR[+b.dataset.gr]), function () { cv.requestRenderAll(); snap(); }); return; }
    b = e.target.closest('[data-col]'); if (b) { var o = cv.getActiveObject(); if (!o) return; setFill(o, b.dataset.col); return; }
  });
  $('dz-bgx').addEventListener('input', function () { cv.setBackgroundColor(this.value, function () { cv.requestRenderAll(); }); }); $('dz-bgx').addEventListener('change', snap);
  function setFill(o, c, live) { if (o.type === 'group') o.getObjects().forEach(function (x) { if (x.type !== 'textbox') x.set('fill', c); }); else if (o.type === 'line' || (o.type === 'path' && !o.fill)) o.set('stroke', c); else o.set('fill', c); cv.requestRenderAll(); if (!live) { snap(); sync(); } }

  /* ---------- القوالب الاحترافية: كل قالب بيرجع {size, bg, objs} بألوان الشركة ونصوصها، والمعاينة بتترسم فعلًا ---------- */
  // نصوص قاعدة المعرفة طويلة (فقرات): للعناوين بناخد أول جملة قصيرة بس
  var SHORT = function (s, n) { s = String(s || '').replace(/\s+/g, ' ').trim(); if (!s) return ''; var m = s.split(/[.!?؟؛;\n]| - | - /)[0].trim(); var ci = m.indexOf(':'); if (ci > -1 && ci < 28 && m.length - ci > 8) m = m.slice(ci + 1).trim(); /* «عنوان: قيمة» → القيمة */ if (m.length < 6) m = s; if (m.length > n) { m = m.slice(0, n); var sp = m.lastIndexOf(' '); if (sp > n * 0.5) m = m.slice(0, sp); m += '…'; } return m; };
  var K0 = C.kb || {}, K = Object.assign({}, K0, { focus: SHORT(K0.focus, 42), tagline: SHORT(K0.tagline, 80), pod: SHORT(K0.pod, 110), rtb: SHORT(K0.rtb, 140), about: SHORT(K0.about, 140) }), SVS = (K.svcs || []).filter(function (s) { return s.name; }), SV = SVS[0] || {}, SV2 = SVS[1] || SV, CO = K.name || L.company, FAQ = K.faq || [];
  var LTR = function (x) { return x ? '\u2066' + x + '\u2069' : ''; }; // عزل اتجاه الأرقام واليوزر عشان @ وعلامة + يفضلوا في مكانهم
  var WA = LTR(K.whatsapp || K.phone || ''), HANDLE = K.handle ? LTR('@' + K.handle) : '', FOOT = [HANDLE, WA].filter(Boolean).join('   ·   ');
  var OFFER = K.focus || (SV.name ? SV.name + (SV.price ? ' - ' + SV.price : '') : L.off);
  function ph(x, y, w, h, o) { // مكان صورة: يتبدل بصورة حقيقية ويتقص على نفس الشكل
    var shape = (o && o.circle) ? new fabric.Circle({ radius: w / 2, originX: 'center', originY: 'center' }) : new fabric.Rect({ width: w, height: h, rx: (o && o.rx) || 0, ry: (o && o.rx) || 0, originX: 'center', originY: 'center' });
    shape.set({ fill: new fabric.Gradient({ type: 'linear', coords: { x1: -w / 2, y1: -h / 2, x2: w / 2, y2: h / 2 }, colorStops: [{ offset: 0, color: '#e2e8f0' }, { offset: 1, color: '#cbd5e1' }] }) });
    var t = new fabric.Textbox('📷  ' + L.ph, { fontSize: Math.max(18, w * 0.06), fill: '#64748b', fontFamily: 'Cairo', width: w * 0.8, textAlign: 'center', originX: 'center', originY: 'center' });
    return new fabric.Group([shape, t], { left: x, top: y, dzRole: 'ph', dzCircle: !!(o && o.circle), dzRx: (o && o.rx) || 0 });
  }
  // قياس الحروف يضبط الخط نفسه مرة لكل حرف، وهو أثقل ما في بناء القالب: يُضبط مرة واحدة ما دام لم يتغير
  (function () { fabric._measuringContext = document.createElement('canvas').getContext('2d'); /* لوحة قياس مستقلة لا يرسم عليها غيرها */ var TP = fabric.Text.prototype, set0 = TP._setTextStyles, last = ''; TP._setTextStyles = function (c, d, m) { if (c !== fabric._measuringContext || this.path) return set0.call(this, c, d, m); var k = this._getFontDeclaration(d, m); if (k === last) return; set0.call(this, c, d, m); last = k; };
    if (document.fonts && document.fonts.addEventListener) document.fonts.addEventListener('loadingdone', function () { last = ''; fabric.util.clearFabricFontCache(); }); })();
  function T(t, o) { var ar = isAr(t); var tb = new fabric.Textbox(t, Object.assign({ fontFamily: ar ? 'Cairo' : 'Inter', fontSize: W * 0.05, fill: S, width: W * 0.84, left: W * 0.08, textAlign: ar ? 'right' : 'left', direction: ar ? 'rtl' : 'ltr', lineHeight: 1.15 }, o || {})); tb.dzCap = o && o.maxLines; return fitT(tb, tb.dzCap); }
  // النص مايطلعش برا مكانه: نصغّر الخط لحد عدد سطور معقول، ولو لسه طويل نقصّه بـ «…»
  function fitT(tb, cap) { var fs0 = tb.fontSize; if (!cap) cap = fs0 >= W * 0.075 ? 2 : fs0 >= W * 0.055 ? 3 : fs0 >= W * 0.04 ? 4 : 6; var n = function () { tb.initDimensions(); return (tb.textLines || []).length; };
    while (n() > cap && tb.fontSize > fs0 * 0.6) tb.set('fontSize', tb.fontSize * 0.92);
    var guard = 0; while (n() > cap && tb.text.length > 4 && guard++ < 300) { var raw = tb.text.replace(/…$/, ''), w = raw.split(' '); if (w.length < 2) tb.set('text', raw.slice(0, -2) + '…'); else { w.pop(); tb.set('text', w.join(' ') + '…'); } }
    if (tb.width && tb.calcTextWidth && tb.calcTextWidth() > tb.width * 1.02 && tb.text.indexOf(' ') < 0) { while (tb.text.length > 4 && tb.calcTextWidth() > tb.width) { tb.set('text', tb.text.replace(/…$/, '').slice(0, -1) + '…'); tb.initDimensions(); } } // كلمة واحدة طويلة (رابط)
    return tb; }
  // بعد ما خطوط القالب (Cairo...) تحمّل: نعيد القياس، لأن القياس بالخط البديل كان بيطلّع العنوان مقصوص برا اللوحة
  document.addEventListener('dz:tpl', function () { if (!document.fonts) return; document.fonts.ready.then(function () { var ch = false;
    (function walk(list) { list.forEach(function (o) { if (o.type === 'textbox') { var fs = o.fontSize; o.initDimensions(); fitT(o, o.dzCap); if (o.width && o.calcTextWidth && o.calcTextWidth() > o.width * 1.01) { while (o.fontSize > fs * 0.5 && o.calcTextWidth() > o.width) { o.set('fontSize', o.fontSize * 0.94); o.initDimensions(); } } ch = true; } else if (o.type === 'group') walk(o.getObjects()); }); })(cv.getObjects());
    if (ch) { cv.requestRenderAll(); } }); });
  function TC(t, o) { return T(t, Object.assign({ textAlign: 'center' }, o || {})); }
  function pill(t, x, y, bg, fg, fs, mid) { var tt = new fabric.Textbox(t, { fontSize: fs, fontWeight: 800, fill: fg, fontFamily: isAr(t) ? 'Cairo' : 'Inter', textAlign: 'center', originX: 'center', originY: 'center', width: fs * Math.max(4, t.length * 0.62) }); var r = new fabric.Rect({ width: tt.width + fs * 1.6, height: fs * 2.1, rx: fs * 1.05, ry: fs * 1.05, fill: bg, originX: 'center', originY: 'center' }); return new fabric.Group([r, tt], { left: x, top: y, originX: mid ? 'center' : 'left' }); }
  function R(x, y, w, h, fill, o) { return new fabric.Rect(Object.assign({ left: x, top: y, width: w, height: h, fill: fill }, o || {})); }
  function circ(x, y, r, fill, o) { return new fabric.Circle(Object.assign({ left: x, top: y, radius: r, fill: fill, originX: 'center', originY: 'center' }, o || {})); }
  var light = 'rgba(255,255,255,.82)';
  var TPL = [
    { n: L.t1, cat: 'offer', size: '1080x1080', b: function () { return { bg: S, objs: [
      new fabric.Polygon([{ x: 0, y: 0 }, { x: W, y: 0 }, { x: W, y: H * 0.42 }, { x: 0, y: H * 0.62 }], { fill: P }),
      circ(W * 0.84, H * 0.22, W * 0.14, A), TC(SV.price || '%', { left: W * 0.7, width: W * 0.28, top: H * 0.18, fontSize: W * 0.06, fontWeight: 900, fill: S }),
      T(L.offer, { top: H * 0.12, fontSize: W * 0.045, fill: light, fontWeight: 700, width: W * 0.6 }),
      T(C.title || SV.name || K.focus || L.h1, { top: H * 0.2, fontSize: W * 0.085, fill: '#fff', fontWeight: 900, width: W * 0.6 }),
      T(K.tagline || L.limited, { top: H * 0.66, fontSize: W * 0.036, fill: light }), pill(WA ? L.orderWa : L.cta, W * 0.08, H * 0.78, A, S, W * 0.032),
      T(CO + (FOOT ? '   ·   ' + FOOT : ''), { top: H * 0.92, fontSize: W * 0.026, fill: light, fontWeight: 700 })] }; } },
    { n: L.t2, cat: 'product', size: '1080x1080', b: function () { return { bg: '#f8fafc', objs: [
      circ(W * 0.5, H * 0.42, W * 0.34, P, { opacity: 0.12 }), ph(W * 0.22, H * 0.14, W * 0.56, W * 0.56, { circle: true }),
      TC(SV.name || L.h1, { top: H * 0.72, fontSize: W * 0.07, fontWeight: 900 }), pill(SV.price || L.cta, W * 0.5, H * 0.84, P, '#fff', W * 0.036, true),
      T(CO, { top: H * 0.05, fontSize: W * 0.03, fontWeight: 700, fill: P })] }; } },
    { n: L.t3, cat: 'quote', size: '1080x1080', b: function () { return { bg: '#fffdf7', objs: [
      TC('“', { top: H * 0.06, fontSize: W * 0.32, fill: P, fontFamily: 'Playfair Display', lineHeight: 1 }),
      TC(C.text || K.tagline || L.quote, { top: H * 0.34, fontSize: W * 0.06, fontWeight: 700, fontFamily: 'Amiri', lineHeight: 1.35 }),
      R(W * 0.42, H * 0.7, W * 0.16, 4, A), TC(K.branch || L.quoteBy, { top: H * 0.74, fontSize: W * 0.032, fill: '#64748b' }), TC(CO, { top: H * 0.9, fontSize: W * 0.026, fill: P, fontWeight: 700 })] }; } },
    { n: L.t4, cat: 'quote', size: '1080x1350', b: function () { return { bg: P, objs: [
      R(W * 0.07, H * 0.12, W * 0.86, H * 0.68, '#fff', { rx: W * 0.04, ry: W * 0.04, shadow: new fabric.Shadow({ color: 'rgba(0,0,0,.25)', blur: 40, offsetY: 20 }) }),
      ph(W * 0.41, H * 0.06, W * 0.18, W * 0.18, { circle: true }), TC(L.why, { top: H * 0.24, fontSize: W * 0.045, fill: P, fontWeight: 700 }),
      TC(K.pod || K.tagline || L.quote, { top: H * 0.32, fontSize: W * 0.052, fontWeight: 700, left: W * 0.14, width: W * 0.72 }), TC(K.rtb || K.about || '', { top: H * 0.58, fontSize: W * 0.03, fill: '#64748b', left: W * 0.14, width: W * 0.72 }),
      TC(CO, { top: H * 0.88, fontSize: W * 0.035, fill: '#fff', fontWeight: 900 })] }; } },
    { n: L.t5, cat: 'edu', size: '1080x1350', b: function () { var o = [R(0, 0, W, H * 0.24, S), T(L.tip, { top: H * 0.05, fontSize: W * 0.04, fill: A, fontWeight: 700 }), T(C.title || L.faqT, { top: H * 0.1, fontSize: W * 0.065, fill: '#fff', fontWeight: 900 })], qs = FAQ.length ? FAQ.slice(0, 3) : [{ q: L.s1, a: L.sub }, { q: L.s2, a: L.sub }, { q: L.s3, a: L.sub }];
      for (var i = 0; i < qs.length; i++) { var y = H * (0.32 + i * 0.19); o.push(circ(W * 0.86, y + W * 0.05, W * 0.055, P), TC(String(i + 1), { left: W * 0.805, width: W * 0.11, top: y + W * 0.015, fontSize: W * 0.06, fill: '#fff', fontWeight: 900, fontFamily: 'Inter' }), T(SHORT(qs[i].q, 70), { top: y, width: W * 0.68, fontSize: W * 0.04, fontWeight: 700, maxLines: 1 }), T(SHORT(qs[i].a, 130), { top: y + W * 0.065, width: W * 0.68, fontSize: W * 0.03, fill: '#64748b', maxLines: 3 })); }
      o.push(T(CO + (FOOT ? '   ·   ' + FOOT : ''), { top: H * 0.93, fontSize: W * 0.026, fill: P, fontWeight: 700 })); return { bg: '#fff', objs: o }; } },
    { n: L.t6, cat: 'edu', size: '1080x1080', b: function () { return { bg: grad([S, '#1e293b']), objs: [
      TC('🕛', { top: H * 0.1, fontSize: W * 0.11, fontFamily: 'Inter' }), TC(L.hoursT, { top: H * 0.26, fontSize: W * 0.06, fill: A, fontWeight: 900 }),
      TC(SHORT(K.hours, 70) || L.date, { maxLines: 2, top: H * 0.38, fontSize: W * 0.055, fill: '#fff', fontWeight: 700, left: W * 0.1, width: W * 0.8 }), TC(K.branch ? '📍  ' + K.branch : '', { top: H * 0.56, fontSize: W * 0.035, fill: light, left: W * 0.1, width: W * 0.8 }),
      R(W * 0.45, H * 0.7, W * 0.1, 5, P), TC(WA ? '📞  ' + WA : CO, { top: H * 0.76, fontSize: W * 0.045, fill: '#fff', fontWeight: 700, fontFamily: 'Inter' }), TC(CO, { top: H * 0.9, fontSize: W * 0.028, fill: light })] }; } },
    { n: L.t7, cat: 'product', size: '1080x1080', b: function () { return { bg: '#fff', objs: [
      ph(0, 0, W / 2, H), ph(W / 2, 0, W / 2, H), R(W / 2 - 3, 0, 6, H, '#fff'),
      pill(L.before, W * 0.25, H * 0.88, 'rgba(15,23,42,.8)', '#fff', W * 0.03, true), pill(L.after, W * 0.75, H * 0.88, P, '#fff', W * 0.03, true),
      circ(W / 2, H / 2, W * 0.06, '#fff', { shadow: new fabric.Shadow({ color: 'rgba(0,0,0,.2)', blur: 20 }) }), TC('⇆', { left: W * 0.44, width: W * 0.12, top: H * 0.465, fontSize: W * 0.05, fill: S, fontFamily: 'Inter' })] }; } },
    { n: L.t8, cat: 'event', size: '1080x1350', b: function () { return { bg: '#0b1020', objs: [
      circ(W * 0.9, H * 0.08, W * 0.4, P, { opacity: 0.35 }), circ(W * 0.05, H * 0.95, W * 0.35, A, { opacity: 0.25 }),
      R(W * 0.08, H * 0.1, W * 0.22, W * 0.24, A, { rx: 18, ry: 18 }), TC('15', { left: W * 0.08, width: W * 0.22, top: H * 0.115, fontSize: W * 0.1, fill: S, fontWeight: 900, fontFamily: 'Inter' }), TC(L.month, { left: W * 0.08, width: W * 0.22, top: H * 0.205, fontSize: W * 0.032, fill: S, fontWeight: 700 }),
      T(L.event, { top: H * 0.36, fontSize: W * 0.042, fill: A, fontWeight: 700 }), T(C.title || L.evTitle, { top: H * 0.42, fontSize: W * 0.085, fill: '#fff', fontWeight: 900 }),
      T('🕗  ' + L.date + '     📍  ' + (K.branch || L.place), { top: H * 0.72, fontSize: W * 0.035, fill: light }), pill(L.register, W * 0.08, H * 0.82, '#fff', S, W * 0.034), T(CO, { top: H * 0.94, fontSize: W * 0.026, fill: 'rgba(255,255,255,.55)' })] }; } },
    { n: L.t9, cat: 'event', size: '1080x1080', b: function () { return { bg: '#fff', objs: [
      R(0, 0, W, H, '', { stroke: P, strokeWidth: W * 0.035 }), TC(L.hiring, { top: H * 0.14, fontSize: W * 0.13, fontWeight: 900, fill: P }),
      TC(C.title || L.role, { top: H * 0.38, fontSize: W * 0.06, fontWeight: 700 }), pill(L.full, W * 0.34, H * 0.56, '#eef2ff', P, W * 0.028, true), pill(K.city || L.city, W * 0.66, H * 0.56, '#eef2ff', P, W * 0.028, true),
      pill(L.apply, W * 0.5, H * 0.72, S, '#fff', W * 0.036, true), TC(CO, { top: H * 0.88, fontSize: W * 0.03, fill: '#64748b', fontWeight: 700 })] }; } },
    { n: L.t10, cat: 'product', size: '1080x1350', b: function () { return { bg: '#f1f5f9', objs: [
      ph(W * 0.08, H * 0.08, W * 0.84, H * 0.55, { rx: W * 0.05 }), pill(L.new, W * 0.13, H * 0.1, A, S, W * 0.032),
      T(SV2.name || L.h1, { top: H * 0.68, fontSize: W * 0.075, fontWeight: 900 }), T(SV2.price ? L.from + ' ' + SV2.price : (K.tagline || L.sub), { top: H * 0.79, fontSize: W * 0.042, fill: P, fontWeight: 700 }),
      T(CO + '  →', { top: H * 0.91, fontSize: W * 0.03, fill: '#64748b' })] }; } },
    { n: L.t11, cat: 'offer', size: '1080x1080', b: function () { return { bg: '#fff', objs: [
      R(0, 0, W, H * 0.13, P), T('📣  ' + L.news, { top: H * 0.035, fontSize: W * 0.04, fill: '#fff', fontWeight: 700 }),
      T(C.title || SV.name || K.focus || CO, { top: H * 0.22, fontSize: W * 0.08, fontWeight: 900 }), R(W * 0.8, H * 0.45, W * 0.12, 6, A),
      T(C.text || K.about || K.tagline || L.p, { top: H * 0.5, fontSize: W * 0.036, fill: '#475569', lineHeight: 1.45 }), T(CO, { top: H * 0.9, fontSize: W * 0.03, fill: P, fontWeight: 900 })] }; } },
    { n: L.t12, cat: 'story', size: '1080x1920', b: function () { return { bg: grad([P, '#0f172a']), objs: [
      ph(W * 0.1, H * 0.12, W * 0.8, W * 0.8, { rx: W * 0.06 }), pill(L.offer, W * 0.5, H * 0.58, A, S, W * 0.04, true),
      TC(SV.name || L.off, { top: H * 0.63, fontSize: W * 0.1, fill: '#fff', fontWeight: 900 }), TC(SV.price || L.limited, { top: H * 0.75, fontSize: W * 0.055, fill: light }),
      TC(WA ? '💬  ' + L.orderWa + '\n' + WA : '⌃\n' + L.swipe, { top: H * 0.86, fontSize: W * 0.04, fill: '#fff', fontWeight: 700 })] }; } },
    { n: L.t13, cat: 'story', size: '1080x1920', b: function () { return { bg: grad(['#fdf2f8', '#eef2ff']), objs: [
      TC(L.qday, { top: H * 0.16, fontSize: W * 0.05, fill: P, fontWeight: 700 }), TC(C.title || (SVS.length > 1 ? L.which : L.question), { top: H * 0.24, fontSize: W * 0.09, fontWeight: 900, left: W * 0.1, width: W * 0.8 }),
      R(W * 0.12, H * 0.5, W * 0.76, H * 0.075, '#fff', { rx: H * 0.0375, ry: H * 0.0375, stroke: '#e2e8f0', strokeWidth: 3 }), TC(SVS.length > 1 ? SV.name : '👍  ' + L.yes, { top: H * 0.515, fontSize: W * 0.05, fontWeight: 700, maxLines: 1, left: W * 0.15, width: W * 0.7 }),
      R(W * 0.12, H * 0.61, W * 0.76, H * 0.075, '#fff', { rx: H * 0.0375, ry: H * 0.0375, stroke: '#e2e8f0', strokeWidth: 3 }), TC(SVS.length > 1 ? SV2.name : '🤔  ' + L.no, { top: H * 0.625, fontSize: W * 0.05, fontWeight: 700 , maxLines: 1, left: W * 0.15, width: W * 0.7 }),
      TC(CO, { top: H * 0.9, fontSize: W * 0.035, fill: '#64748b', fontWeight: 700 })] }; } },
    { n: L.t14, cat: 'carousel', size: '1080x1350', b: function () { return { bg: A, objs: [
      T('01', { top: H * 0.08, fontSize: W * 0.06, fontWeight: 900, fill: S, fontFamily: 'Inter' }), T(C.title || (SV.name ? L.whySvc.replace('%s', SV.name) : L.hook), { top: H * 0.25, fontSize: W * 0.11, fontWeight: 900, fill: S, lineHeight: 1.05 }),
      R(W * 0.08, H * 0.66, W * 0.84, 6, S), T(L.swipeSide + '  ←', { top: H * 0.72, fontSize: W * 0.045, fill: S, fontWeight: 700 }), T(CO + (HANDLE ? '   ' + HANDLE : ''), { top: H * 0.92, fontSize: W * 0.03, fill: S })] }; } },
    { n: L.t15, cat: 'season', size: '1080x1080', b: function () { var o = [R(W * 0.06, H * 0.06, W * 0.88, H * 0.88, '', { stroke: A, strokeWidth: 3, rx: 30, ry: 30 }), R(W * 0.08, H * 0.08, W * 0.84, H * 0.84, '', { stroke: A, strokeWidth: 1, rx: 24, ry: 24, opacity: 0.6 })];
      for (var i = 0; i < 7; i++) o.push(TC('✦', { left: W * (0.12 + i * 0.12) - W * 0.4, top: H * 0.17, fontSize: W * 0.03, fill: A, fontFamily: 'Inter' }));
      o.push(TC(C.title || L.greet, { top: H * 0.33, fontSize: W * 0.11, fill: '#fff', fontFamily: 'Amiri', fontWeight: 700 }), TC(L.greetSub, { top: H * 0.56, fontSize: W * 0.04, fill: light }), TC(CO, { top: H * 0.78, fontSize: W * 0.04, fill: A, fontWeight: 700 }));
      return { bg: grad(['#0b1a3a', S]), objs: o }; } },
    { n: L.t16, cat: 'offer', size: '1080x1350', b: function () { var o = [TC(L.menu, { top: H * 0.07, fontSize: W * 0.08, fontWeight: 900, fill: P }), R(W * 0.42, H * 0.17, W * 0.16, 5, A)], sv = SVS.slice(0, 5);
      if (!sv.length) sv = [{ name: L.item + ' 1', price: '45' }, { name: L.item + ' 2', price: '60' }, { name: L.item + ' 3', price: '85' }];
      sv.forEach(function (s, i) { var y = H * (0.25 + i * 0.12); o.push(T(s.name, { top: y, fontSize: W * 0.045, fontWeight: 700, width: W * 0.6, left: W * 0.32, maxLines: 1 }), T(String(s.price || ''), { top: y, fontSize: W * 0.045, fontWeight: 900, fill: P, width: W * 0.24, left: W * 0.08, textAlign: 'left' }), R(W * 0.08, y + W * 0.075, W * 0.84, 2, '#e2e8f0')); });
      o.push(TC(CO, { top: H * 0.92, fontSize: W * 0.03, fill: '#64748b', fontWeight: 700 })); return { bg: '#fffaf3', objs: o }; } }
  ];
  function build(t) { var p = t.size.split('x'), ow = W, oh = H; W = +p[0]; H = +p[1]; try { return t.b(); } finally { W = ow; H = oh; } }
  function bgOf(v, w, h) { return Array.isArray(v) ? grad(v) : v; }
  function useTpl(i) {
    if (cv.getObjects().length && hist.length > 1) { window.dzAsk(L.replace, { title: L.tplT, ok: L.tplOk, icon: '▦' }).then(function (ok) { if (ok) useTplNow(i); }); return; }
    useTplNow(i);
  }
  function useTplNow(i) {
    var t = TPL[i]; lock = true; cv.clear(); setSize(t.size); var r = t.b();
    cv.setBackgroundColor(r.bg, function () {}); r.objs.forEach(function (o) { cv.add(o); });
    lock = false; cv.discardActiveObject(); cv.requestRenderAll(); document.dispatchEvent(new CustomEvent('dz:tpl')); snap();
  }
  // معاينات حقيقية للقوالب (بتترسم مرة واحدة بعد ما الخطوط تحمل)
  var CATS = [['all', L.cAll], ['offer', L.cOffer], ['product', L.cProduct], ['quote', L.cQuote], ['edu', L.cEdu], ['event', L.cEvent], ['story', L.cStory], ['carousel', L.cCarousel], ['season', L.cSeason]];
  // اللوحة أولًا، ثم معاينات القوالب
  var go1 = false;
  function thumbs() {
    if (!go1) return;
    $('dz-tcat').innerHTML = CATS.map(function (c, i) { return '<button type="button" data-cat="' + c[0] + '" class="dz-cat' + (i ? '' : ' on') + '">' + c[1] + '</button>'; }).join('');
    // نسخ القالب (ألوان، فاتح أو داكن، مقاس) تُضم في بطاقته وتُفتح بالضغط على عددها
    var kids = {}, ord = []; TPL.forEach(function (t, i) { var b = t.of ? TPL.indexOf(t.of) : -1; if (b >= 0) (kids[b] = kids[b] || []).push(i); else ord.push(i); }); ord = [].concat.apply([], ord.map(function (i) { return [i].concat(kids[i] || []); }));
    $('dz-tpls').innerHTML = ord.map(function (i) { var t = TPL[i], of = t.of ? TPL.indexOf(t.of) : -1, p = t.size.split('x'); return (kids[i] ? '<span class="dz-tw">' : '') + '<button type="button" class="dz-tpl" data-tpl="' + i + '" data-cat="' + t.cat + '"' + (of >= 0 ? ' data-of="' + of + '" hidden' : '') + ' style="aspect-ratio:' + p[0] + '/' + p[1] + '"><span>' + t.n + '</span>' + '</button>' + (kids[i] ? '<button type="button" class="dz-mr" data-more="' + i + '" aria-expanded="false" aria-label="' + L.tplVar.replace('%s', kids[i].length) + '" title="' + L.tplVar.replace('%s', kids[i].length) + '">+' + kids[i].length + '</button></span>' : ''); }).join('');
    var gen = thumbs.g = (thumbs.g || 0) + 1; // قائمة أحدث تلغي رسم القديمة
    // ترسم البطاقة حين تقترب من الظهور، وواحدة بعد أخرى وبحجمها الصغير، فلا تُحجز الصفحة عند الفتح
    var q = [], on = false, idle = window.requestIdleCallback ? function (f) { requestIdleCallback(f, { timeout: 400 }); } : function (f) { setTimeout(f, 30); };
    function draw(b) { var t = TPL[+b.dataset.tpl], ow = W, oh = H, sc; if (!t || b.classList.contains('ready')) return; try {
      var p = t.size.split('x'); W = +p[0]; H = +p[1]; var r = t.b(), k = 240 / W; sc = new fabric.StaticCanvas(null, { width: 240, height: Math.round(H * k), renderOnAddRemove: false, enableRetinaScaling: false }); sc.setZoom(k);
      sc.setBackgroundColor(r.bg, function () {}); r.objs.forEach(function (o) { sc.add(o); }); sc.renderAll(); b.style.backgroundImage = 'url(' + sc.toDataURL({ format: 'jpeg', quality: 0.85 }) + ')'; b.classList.add('ready');
    } catch (e) { /* قالب بلا معاينة يبقى باسمه */ } finally { W = ow; H = oh; if (sc) sc.dispose(); } }
    function pump() { if (gen !== thumbs.g) return; var b = q.shift(); if (!b) { on = false; return; } if (b.isConnected && !b.hidden) draw(b); idle(pump); }
    function want(b) { if (q.indexOf(b) < 0) q.push(b); if (!on) { on = true; idle(pump); } }
    if (thumbs.o) thumbs.o.disconnect(); thumbs.o = null; var all = document.querySelectorAll('#dz-tpls .dz-tpl'); if (!window.IntersectionObserver) return [].forEach.call(all, want);
    var ob = thumbs.o = new IntersectionObserver(function (l) { l.forEach(function (x) { if (x.isIntersecting) { ob.unobserve(x.target); want(x.target); } }); }, { rootMargin: '250px 0px' }); [].forEach.call(all, function (b) { ob.observe(b); });
  }
  $('dz-tpls').addEventListener('click', function (e) { var mr = e.target.closest('[data-more]'); if (mr) { mr.classList.toggle('on'); mr.setAttribute('aria-expanded', String(mr.classList.contains('on'))); document.querySelectorAll('.dz-tpl[data-of="' + mr.dataset.more + '"]').forEach(function (x) { x.hidden = !mr.classList.contains('on'); }); return; } var b = e.target.closest('[data-tpl]'); if (b) useTpl(+b.dataset.tpl); });
  $('dz-tcat').addEventListener('click', function (e) { var b = e.target.closest('[data-cat]'); if (!b) return; document.querySelectorAll('.dz-cat').forEach(function (x) { x.classList.toggle('on', x === b); }); document.querySelectorAll('.dz-mr.on').forEach(function (x) { x.classList.remove('on'); x.setAttribute('aria-expanded', 'false'); }); document.querySelectorAll('.dz-tpl').forEach(function (t) { t.hidden = !!t.dataset.of || b.dataset.cat !== 'all' && t.dataset.cat !== b.dataset.cat; if (t.parentNode.className === 'dz-tw') t.parentNode.hidden = t.hidden; }); });
  // تبديل مكان الصورة بصورة حقيقية مقصوصة على نفس الشكل
  function fillPh(g, url) { fabric.Image.fromURL(url, function (im) { if (!im || !im.width) return toast(L.err, 'error'); if (!cv.contains(g)) return addImg(url);
    var w = g.width * g.scaleX, h = g.height * g.scaleY, k = Math.max(w / im.width, h / im.height), ct = g.getCenterPoint();
    im.set({ scaleX: k, scaleY: k, originX: 'center', originY: 'center', left: ct.x, top: ct.y, angle: g.angle || 0 });
    im.clipPath = g.dzCircle ? new fabric.Circle({ radius: Math.min(w, h) / 2 / k, originX: 'center', originY: 'center' }) : new fabric.Rect({ width: w / k, height: h / k, rx: g.dzRx / k, ry: g.dzRx / k, originX: 'center', originY: 'center' });
    var idx = cv.getObjects().indexOf(g); lock = true; cv.remove(g); cv.insertAt(im, idx); lock = false; cv.setActiveObject(im); cv.requestRenderAll(); snap(); sync(); }, { crossOrigin: 'anonymous' }); }
  window.dzFillPh = fillPh;

  /* ---------- لوحة التابات ---------- */
  document.querySelectorAll('.dz-rail [data-tab]').forEach(function (b) { b.addEventListener('click', function () { document.querySelectorAll('.dz-rail [data-tab]').forEach(function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); document.querySelectorAll('.dz-panel [data-pane]').forEach(function (p) { p.hidden = p.dataset.pane !== b.dataset.tab; }); }); });

  /* ---------- الخصائص ---------- */
  function kindOf(o) { if (!o) return []; var k = ['any', 'fill']; if (o.type === 'textbox') k.push('text'); else if (o.type !== 'image') k.push('shape'); if (o.type === 'rect') k.push('round'); if (o.type === 'image') { k.splice(1, 1); k.push('image'); } return k; }
  function sync() {
    var o = cv.getActiveObject(); $('dz-none').hidden = !!o; $('dz-p').hidden = !o; if (!o) { layers(); return; }
    $('dz-phbox').hidden = o.dzRole !== 'ph'; var k = o.dzRole === 'ph' ? ['any'] : kindOf(o); document.querySelectorAll('#dz-p [data-for]').forEach(function (r) { r.hidden = k.indexOf(r.dataset.for) < 0; });
    if (o.type === 'textbox') { $('pp-font').value = o.fontFamily; $('pp-size').value = Math.round(o.fontSize); $('pp-size-v').textContent = Math.round(o.fontSize); $('pp-lh').value = o.lineHeight;
      document.querySelectorAll('[data-tg]').forEach(function (b) { var on = b.dataset.tg === 'bold' ? o.fontWeight >= 700 : b.dataset.tg === 'italic' ? o.fontStyle === 'italic' : !!o.underline; b.classList.toggle('on', on); });
      document.querySelectorAll('[data-al]').forEach(function (b) { b.classList.toggle('on', b.dataset.al === o.textAlign); }); }
    var f = o.type === 'group' ? (o.getObjects()[0] || {}).fill : (o.type === 'line' ? o.stroke : o.fill); if (typeof f === 'string' && /^#/.test(f)) $('pp-fill').value = f.length === 4 ? '#' + f[1] + f[1] + f[2] + f[2] + f[3] + f[3] : f.slice(0, 7);
    if (typeof o.stroke === 'string' && /^#/.test(o.stroke)) $('pp-stroke').value = o.stroke.slice(0, 7); $('pp-sw2').value = o.strokeWidth || 0; $('pp-rx').value = o.rx || 0; $('pp-op').value = o.opacity; $('pp-shadow').checked = !!o.shadow;
    layers();
  }
  cv.on('mouse:dblclick', function (e) { if (e.target && e.target.dzRole === 'ph') CMD.lib(); });
  // الجوال: خصائص العنصر المحدد لوحة أسفل الشاشة، واللوحة تُرفع فوقها بعد رفع الإصبع لا أثناء السحب
  var PH = window.matchMedia('(max-width:767px)');
  $('dz-shx').addEventListener('click', function () { cv.discardActiveObject(); cv.requestRenderAll(); $('dz-stage').focus({ preventScroll: true }); });
  cv.on('text:editing:entered', function () { document.body.classList.add('dz-typing'); }); cv.on('text:editing:exited', function () { document.body.classList.remove('dz-typing'); });
  function raise() { if (!PH.matches || !cv.getActiveObject()) return; var r = $('dz-stage').getBoundingClientRect(), s = $('dz-props').getBoundingClientRect(); if (r.top > 90 && r.bottom > s.top || r.top < 0) window.scrollBy({ top: r.top - 72, behavior: matchMedia('(prefers-reduced-motion:reduce)').matches ? 'auto' : 'smooth' }); }
  cv.on('mouse:up', function () { setTimeout(raise, 60); });
  cv.on('selection:created', sync); cv.on('selection:updated', sync); cv.on('selection:cleared', sync); cv.on('object:modified', sync);
  function prop(k, v, live) { var o = cv.getActiveObject(); if (!o) return; o.set(k, v); if (o.type === 'textbox') o.initDimensions && o.initDimensions(); cv.requestRenderAll(); if (!live) snap(); }
  $('pp-font').addEventListener('change', function () { var f = this.value, o = cv.getActiveObject(); (document.fonts ? document.fonts.load('700 40px "' + f + '"') : Promise.resolve()).then(function () { if (o) { o.set('fontFamily', f); fabric.util.clearFabricFontCache(f); o.initDimensions(); cv.requestRenderAll(); snap(); } }); });
  $('pp-size').addEventListener('input', function () { $('pp-size-v').textContent = this.value; prop('fontSize', +this.value, true); }); $('pp-size').addEventListener('change', snap);
  $('pp-lh').addEventListener('input', function () { prop('lineHeight', +this.value, true); }); $('pp-lh').addEventListener('change', snap);
  $('pp-fill').addEventListener('input', function () { var o = cv.getActiveObject(); if (o) setFill(o, this.value, true); }); $('pp-fill').addEventListener('change', snap);
  $('pp-stroke').addEventListener('input', function () { prop('stroke', this.value, true); if (!(cv.getActiveObject() || {}).strokeWidth) prop('strokeWidth', 6, true); }); $('pp-stroke').addEventListener('change', snap);
  $('pp-sw2').addEventListener('input', function () { prop('strokeWidth', +this.value, true); }); $('pp-sw2').addEventListener('change', snap);
  $('pp-rx').addEventListener('input', function () { prop('rx', +this.value, true); prop('ry', +this.value, true); }); $('pp-rx').addEventListener('change', snap);
  $('pp-op').addEventListener('input', function () { prop('opacity', +this.value, true); }); $('pp-op').addEventListener('change', snap);
  $('pp-shadow').addEventListener('change', function () { prop('shadow', this.checked ? new fabric.Shadow({ color: 'rgba(0,0,0,.35)', blur: 30, offsetX: 0, offsetY: 12 }) : null); });
  document.querySelectorAll('[data-tg]').forEach(function (b) { b.addEventListener('click', function () { var o = cv.getActiveObject(); if (!o || o.type !== 'textbox') return; var t = b.dataset.tg;
    if (t === 'bold') prop('fontWeight', o.fontWeight >= 700 ? 400 : 700); else if (t === 'italic') prop('fontStyle', o.fontStyle === 'italic' ? 'normal' : 'italic'); else prop('underline', !o.underline); sync(); }); });
  document.querySelectorAll('[data-al]').forEach(function (b) { b.addEventListener('click', function () { prop('textAlign', b.dataset.al); sync(); }); });

  /* ---------- الطبقات ---------- */
  function label(o) { return o.dzRole === 'ph' ? L.ph : o.type === 'textbox' ? '“' + (o.text || '').slice(0, 22) + '”' : o.type === 'image' ? L.lyImg : o.type === 'group' ? L.lyGroup : o.type === 'circle' ? L.lyCircle : o.type === 'rect' ? L.lyRect : o.type === 'line' ? L.lyLine : o.type === 'triangle' ? L.lyTri : L.lyPath; }
  function layers() { var a = cv.getActiveObject(), objs = cv.getObjects().slice().reverse();
    $('dz-layers').innerHTML = objs.map(function (o, i) { return '<li><button type="button" data-ly="' + (objs.length - 1 - i) + '" class="w-full text-start truncate rounded-lg px-2 py-1.5 ' + (o === a ? 'bg-brand-50 text-brand-800 font-medium' : 'hover:bg-ink-100 text-ink-700') + '" dir="auto">' + label(o).replace(/</g, '&lt;') + '</button></li>'; }).join(''); }
  $('dz-layers').addEventListener('click', function (e) { var b = e.target.closest('[data-ly]'); if (!b) return; var o = cv.getObjects()[+b.dataset.ly]; if (!o) return; if (o.selectable === false) return toast(L.lockedT, 'info'); cv.setActiveObject(o); cv.requestRenderAll(); sync(); });

  /* ---------- الأوامر ---------- */
  // التصدير بالمقاس الحقيقي بالظبط (من غير تقريب التكبير)
  function exportURL() { cv.discardActiveObject(); var z = zoom; cv.setZoom(1); cv.setDimensions({ width: W, height: H }); try { return cv.toDataURL({ format: 'png' }); } finally { zoom = z; apply(); cv.requestRenderAll(); } }
  var saving = false;
  // الحد 15 ميغابايت للصورة: الأكبر تُحفظ JPG تلقائيًا بدل رفضها
  function slim(b) { if (b.size <= 14.5 * 1048576) return b; return new Promise(function (res, rej) { var u = URL.createObjectURL(b), im = new Image(); im.onerror = rej; im.onload = function () { var c = document.createElement('canvas'); c.width = im.width; c.height = im.height; var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(im, 0, 0); URL.revokeObjectURL(u); c.toBlob(function (j) { if (j) { toast(L.asJpg, 'info'); res(j); } else rej(); }, 'image/jpeg', 0.92); }; im.src = u; }); }
  function upOne(u, nm) { return fetch(u).then(function (r) { return r.blob(); }).then(slim).then(function (b) { var jpg = b.type === 'image/jpeg'; var d = new FormData(); d.append('_csrf', C.csrf); d.append('action', 'save'); d.append('name', nm); d.append('fmt', jpg ? 'jpg' : 'png'); d.append('file', b, jpg ? 'design.jpg' : 'design.png'); return fetch(C.url, { method: 'POST', body: d, credentials: 'same-origin' }); }).then(function (r) { return r.json(); }); }
  // all: كل صفحات الكاروسيل (للنشر)، وإلا الصفحة الحالية
  function save(then, all) { if (saving) return; saving = true; var s = document.querySelector('[data-cmd="save"]'), pb = document.querySelector('[data-cmd="post"]'), nm = $('dz-name').value; s.disabled = true; if (pb) pb.disabled = true; $('dz-saved').textContent = L.saving;
    var done0 = function () { saving = false; s.disabled = false; if (pb) pb.disabled = false; }, fail = function (m) { done0(); $('dz-saved').textContent = ''; toast(typeof m === 'string' && m ? m : L.err, 'error'); };
    var send = function (urls) { var out = []; (function next(i) { if (i >= urls.length) { done0(); $('dz-saved').textContent = L.saved; toast(L.saved); if (then) then(out); return; }
      upOne(urls[i], nm + (urls.length > 1 ? ' ' + (i + 1) : '')).then(function (j) { if (!j.ok) return fail(j.error); out.push(j); next(i + 1); }).catch(function () { fail(); }); })(0); };
    try { if (all && window.dzPro && window.dzPro.pages().length > 1) window.dzPro.eachURL(send, fail); else send([exportURL()]); } catch (e) { fail(); } }
  function publish() { save(function (out) { var ids = out.map(function (j) { return j.id; }).slice(0, 10); window.dzDirty = false; location.href = out[0].compose.replace(/([?&]lib=)[^&]*/, '$1' + ids.join(',')); }, true); }
  // Ctrl+A: كل عناصر اللوحة الظاهرة غير المقفلة
  function selectAll() { cv.discardActiveObject(); var a = cv.getObjects().filter(function (o) { return o.selectable !== false && o.visible !== false; }); if (a.length) cv.setActiveObject(a.length === 1 ? a[0] : new fabric.ActiveSelection(a, { canvas: cv })); cv.requestRenderAll(); sync(); }
  // قبل أن يخرج التصميم من المصمم: مكان صورة فارغ يُسأل عنه (all = كل الصفحات)
  function phAsk(all) { return window.dzPro && window.dzPro.phAsk ? window.dzPro.phAsk(all) : Promise.resolve(true); }
  var CMD = {
    undo: undo, redo: redo, 'zoom+': function () { zoom = Math.min(3, zoom * 1.2); apply(); }, 'zoom-': function () { zoom = Math.max(0.05, zoom / 1.2); apply(); },
    save: function () { phAsk(false).then(function (ok) { if (ok) save(); }); },
    post: function () { phAsk(true).then(function (ok) { if (ok) CMD.postNow(); }); },
    postNow: function () { var n = window.dzPro ? window.dzPro.pages().length : 1; if (n > 10) return window.dzAsk(L.post10, { title: L.lPost, ok: L.go }).then(function (ok) { if (ok) publish(); }); publish(); },
    lib: function () { if (!window.mediaPick) return; var o = cv.getActiveObject(); window.mediaPick({ accept: 'image', multiple: false }).then(function (fs) { if (!fs || !fs[0]) return; if (o && o.dzRole === 'ph') fillPh(o, fs[0].url); else addImg(fs[0].url); }); },
    phlib: function () { CMD.lib(); },
    del: function () { cv.getActiveObjects().forEach(function (o) { cv.remove(o); }); cv.discardActiveObject(); cv.requestRenderAll(); sync(); },
    // النسخة تحتفظ بخصائص المصمم (مكان الصورة، الفلاتر، القص)، والتحديد المتعدد يُنسخ عناصر منفصلة
    dup: function () { var o = cv.getActiveObject(); if (!o) return; var lx = o.left + 30, tp = o.top + 30; o.clone(function (c) { cv.discardActiveObject(); c.set({ left: lx, top: tp, evented: true });
      if (c.type === 'activeSelection') { c.canvas = cv; c.forEachObject(function (x) { cv.add(x); }); c.setCoords(); } else cv.add(c);
      cv.setActiveObject(c); cv.requestRenderAll(); sync(); }, PROPS); },
    front: function () { var o = cv.getActiveObject(); if (o) { o.bringToFront(); snap(); } }, back: function () { var o = cv.getActiveObject(); if (o) { o.sendToBack(); snap(); } },
    center: function () { var o = cv.getActiveObject(); if (o) { cv.centerObject(o); o.setCoords(); cv.requestRenderAll(); snap(); } },
    lock: function () { var o = cv.getActiveObject(); if (o) { o.set({ selectable: false, evented: false }); cv.discardActiveObject(); cv.requestRenderAll(); snap(); sync(); } }
  };
  document.addEventListener('click', function (e) { var b = e.target.closest('[data-cmd]'); if (b && CMD[b.dataset.cmd]) CMD[b.dataset.cmd](); });
  document.addEventListener('keydown', function (e) {
    var o = cv.getActiveObject(); if (window.dzTyping()) return;
    var k = window.dzKey(e), mod = e.ctrlKey || e.metaKey;
    if (mod && k === 'z') { e.preventDefault(); e.shiftKey ? redo() : undo(); } else if (mod && k === 'y') { e.preventDefault(); redo(); } else if (mod && k === 'd') { e.preventDefault(); CMD.dup(); } else if (mod && k === 'a') { e.preventDefault(); selectAll(); }
    else if (mod && k === 's') { e.preventDefault(); save(); }
    else if ((k === 'delete' || k === 'backspace') && o) { e.preventDefault(); CMD.del(); }
    else if (o && /^arrow/.test(k) && !(document.activeElement && document.activeElement.type === 'range')) { // أسهم شريط التمرير تضبط قيمته هو
      e.preventDefault(); var st = e.shiftKey ? 20 : 2; o.set({ left: o.left + (k === 'arrowleft' ? -st : k === 'arrowright' ? st : 0), top: o.top + (k === 'arrowup' ? -st : k === 'arrowdown' ? st : 0) }); o.setCoords(); cv.requestRenderAll(); clearTimeout(snapT); snapT = setTimeout(snap, 400); }
  });
  $('dz-name').addEventListener('change', snap);

  /* ---------- البداية ---------- */
  // كل ملفات المصمم المؤجلة تعمل قبل هذا الحدث، فلا حاجة إلى انتظار بعده
  var dcl = document.readyState === 'complete' ? Promise.resolve() : new Promise(function (r) { document.addEventListener('DOMContentLoaded', r); window.addEventListener('load', r); });
  var draft = null; try { draft = localStorage.getItem(KEY); } catch (e) {}
  function start() {
    if (C.img) { setSize('1080x1350');
      if (C.cpitem) { // من خطة المحتوى: الصورة تملا الإطار كخلفية + العنوان فوق
        fabric.Image.fromURL(C.img, function (im) { if (!im || !im.width) return; var k = Math.max(W / im.width, H / im.height); im.set({ scaleX: k, scaleY: k, left: W / 2, top: H / 2, originX: 'center', originY: 'center' }); cv.add(im); cv.sendToBack(im); cv.requestRenderAll(); snap(); }, { crossOrigin: 'anonymous' });
      } else { addImg(C.img); }
    }
    else if (C.open && window.dzPro) { /* رابط مباشر لمشروع: المسودة المحلية تبقى محفوظة */ window.dzPro.openDesign(C.open, 'link'); return; }
    else if (C.title || C.text) { useTplNow(6); }
    else if (draft) { window.dzAsk(L.restore, { title: L.restoreT, ok: L.cont, cancel: L.fresh, icon: '✎', escVal: true }).then(function (ok) {
        if (!ok) { clearDraft(); return useTplNow(0); }
        try { var d = JSON.parse(draft); if (d.v === 2 && window.dzPro) window.dzPro.loadDraft(d); else load(draft, function () { hist = [pack(json())]; }, true); } catch (e) { clearDraft(); lock = false; useTplNow(0); } }); return; }
    else { useTplNow(0); }
    snap();
  }
  (document.fonts && document.fonts.load ? (window.dzFontCss || Promise.resolve()).then(function () { return Promise.all(['900 40px Cairo', '700 40px Cairo', '400 40px Cairo', '900 40px Inter', '700 40px Inter', '400 40px Inter', '400 40px "Playfair Display"'].map(function (f) { return document.fonts.load(f, 'أبجد Abc 1'); /* الحروف تحدد الملف المطلوب: عربي ولاتيني */ })); }).catch(function () {}) : Promise.resolve()).then(function () { return dcl; }).then(function () { fit(); start(); sync(); go1 = true; setTimeout(thumbs, 60); });
  window.dzCanvas = cv; // للاختبارات
  // واجهة للإضافات (designer-pro.js): الأدوات الاحترافية والصفحات وتصميماتي والذكاء الاصطناعي
  window.DZX = { cv: cv, CMD: CMD, snap: snap, sync: sync, load: load, json: json, mark: mark, flush: flush, refit: refit, clearDraft: clearDraft, PROPS: PROPS, addFile: addFile, setSize: setSize, fillPh: fillPh, useTpl: useTpl, useTplNow: useTplNow, exportURL: exportURL, addImg: addImg, layers: layers, fit: fit, apply: apply,
    T: T, TC: TC, pill: pill, R: R, circ: circ, ph: ph, grad: grad, TPL: TPL, thumbs: thumbs, isAr: isAr, toast: toast, P: P, S: S, A: A, K: K, SVS: SVS, CO: CO, WA: WA, HANDLE: HANDLE, FOOT: FOOT, L: L, C: C,
    get W() { return W; }, get H() { return H; }, get zoom() { return zoom; }, setZoom: function (z) { zoom = z; apply(); },
    setLock: function (v) { lock = v; }, resetHist: function () { clearTimeout(snapT); snapT = 0; hist = [pack(json())]; fut = []; layers(); }, get hist() { return { h: hist, f: fut }; }, set hist(v) { clearTimeout(snapT); snapT = 0; hist = v.h; fut = v.f; layers(); }, setBuilderSize: function (w, h) { W = w; H = h; } };
  document.dispatchEvent(new CustomEvent('dz:ready'));
})();
