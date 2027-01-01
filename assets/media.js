/* مكتبة الوسائط - مدير ملفات بشكل الكمبيوتر: شريط أدوات (رجوع/تقدم/لفوق)، مسار، وصول سريع وشجرة فولدرات،
 * 3 طرق عرض، تحديد بالسحب، كليك يمين، تسمية جوه الاسم (F2)، اختصارات كيبورد، شريط حالة، لوحة معاينة.
 *   Media.page(el)              صفحة كاملة
 *   mediaPick({accept: 'image'|'video'|'image,video'|'any', multiple, public}) → Promise([{id,name,kind,mime,url,thumb,public,w,h}] | null) */
(function () {
  var M = window.MEDIA; if (!M || window.Media) return; var S = M.s;
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  var fmt = function (s) { var a = [].slice.call(arguments, 1); return String(s || '').replace(/%s/g, function () { return a.length ? a.shift() : ''; }); };
  var size = function (b) { return b >= 1073741824 ? (b / 1073741824).toFixed(1) + ' GB' : b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : b >= 1024 ? Math.round(b / 1024) + ' KB' : b > 0 ? b + ' B' : '0'; };
  // العدد مع معدوده: ملف واحد، ملفين، 3 ملفات، 11 ملفًا
  var cnt = function (n, k) { var f = String(S[k] || '%s').split('|'), m = n % 100, i = n === 1 ? 0 : n === 2 ? 1 : m >= 3 && m <= 10 ? 2 : m >= 11 ? 3 : 4; return (f[i] || f[f.length - 1]).replace('%s', n); };
  var both = function (a, b) { return a && b ? S.and.replace('%1$s', a).replace('%2$s', b) : a || b; };
  var cntKeys = function (l) { var d = l.filter(function (k) { return k[0] === 'd'; }).length, f = l.length - d; return both(f ? cnt(f, 'nF') : '', d ? cnt(d, 'nD') : '') || cnt(0, 'nF'); };
  var bdi = function (s) { return '<bdi>' + esc(s) + '</bdi>'; };
  // داخل نافذة مفتوحة تظهر الرسالة فيها، وإلا اختفت خلفها
  var toast = function (m, k) { var ds = document.querySelectorAll('dialog[open]'), dl = ds[ds.length - 1]; if (!dl) return (window.aiToast || function () {})(m, k);
    var t = document.createElement('div'); t.className = 'mx-toast fixed bottom-5 start-1/2 -translate-x-1/2 rtl:translate-x-1/2 z-[110] max-w-md rounded-xl ' + (k === 'ok' ? 'bg-ink-900 text-ink-50' : 'bg-red-600 text-[#fff]') + ' text-sm px-4 py-2.5 shadow-xl'; t.setAttribute('role', k === 'ok' ? 'status' : 'alert'); t.textContent = m;
    [].forEach.call(dl.querySelectorAll('.mx-toast'), function (p) { p.remove(); }); dl.appendChild(t); setTimeout(function () { t.remove(); }, k === 'ok' ? 4000 : 7000); };
  var store = { get: function (k, d) { try { var v = localStorage.getItem('md_' + (M.wid || 0) + '_' + k); return v == null ? d : JSON.parse(v); } catch (e) { return d; } }, set: function (k, v) { try { localStorage.setItem('md_' + (M.wid || 0) + '_' + k, JSON.stringify(v)); } catch (e) {} } };
  var rtl = function () { return document.documentElement.dir === 'rtl'; };
  var IC = {
    folder: '<svg viewBox="0 0 48 40" class="w-full h-full"><path d="M4 6a3 3 0 013-3h11l4 5h19a3 3 0 013 3v23a3 3 0 01-3 3H7a3 3 0 01-3-3z" fill="#F5B83D"/><path d="M4 13h40v21a3 3 0 01-3 3H7a3 3 0 01-3-3z" fill="#FFCD5C"/></svg>',
    doc: '<svg viewBox="0 0 40 48" class="w-full h-full"><path d="M6 2h20l10 10v32a2 2 0 01-2 2H6a2 2 0 01-2-2V4a2 2 0 012-2z" fill="#fff" stroke="#C3DFD1" stroke-width="2"/><path d="M26 2v10h10" fill="#EDF8F2" stroke="#C3DFD1" stroke-width="2"/></svg>',
    back: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M15 6l-6 6 6 6"/></svg>', up: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 19V5M6 11l6-6 6 6"/></svg>',
    grid: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z"/></svg>', gridS: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 4h4v4H4zM10 4h4v4h-4zM16 4h4v4h-4zM4 10h4v4H4zM10 10h4v4h-4zM16 10h4v4h-4zM4 16h4v4H4zM10 16h4v4h-4zM16 16h4v4h-4z"/></svg>',
    list: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01"/></svg>', pane: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 4h18v16H3zM15 4v16"/></svg>',
    upl: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 16V4M6 10l6-6 6 6M4 20h16"/></svg>', newf: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 7a2 2 0 012-2h5l2 2h7a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2zM12 11v5M9.5 13.5h5"/></svg>',
    ref: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M20 12a8 8 0 11-2.3-5.7M20 4v5h-5"/></svg>'
  };
  var RATIOS = [['1:1', 1], ['4:5', 0.8], ['9:16', 0.5625], ['16:9', 1.7778], ['1.91:1', 1.91], ['2:3', 0.6667], ['3:2', 1.5], ['4:3', 1.3333], ['3:4', 0.75]];
  function ratioOf(f) { if (!f.w || !f.h) return null; var r = f.w / f.h, best = null; RATIOS.forEach(function (x) { var d = Math.abs(Math.log(r / x[1])); if (d < 0.03 && (!best || d < best[1])) best = [x[0], d]; }); return best ? best[0] : null; }
  var small = function (f) { return f.kind === 'image' && f.w && Math.min(f.w, f.h) < 600 && !/logo|icon|favicon|شعار|لوجو|أيقونة|ايقونة/i.test(f.name + ' ' + (f.tags || '')); };
  var ext = function (n) { var m = /\.([a-z0-9]{1,5})$/i.exec(n); return m ? m[1].toUpperCase() : ''; };
  var typeName = function (f) { return f.kind === 'image' ? S.tImage + ' ' + ext(f.name) : f.kind === 'video' ? S.tVideo + ' ' + ext(f.name) : f.kind === 'audio' ? S.tAudio : ext(f.name) + ' ' + S.tFile; };
  // الوقت يصل ثوانيَ منذ 1970 ويُعرض بمنطقة الشركة، لا بمنطقة المتصفح
  var when = function (ts, day) { if (!ts) return ''; var d = new Date(ts * 1000), tz = M.tz || undefined, lc = M.lang === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB'; try { d.toLocaleDateString(lc, { timeZone: tz }); } catch (e) { tz = undefined; }
    return d.toLocaleDateString(lc, { day: 'numeric', month: 'short', year: 'numeric', timeZone: tz }) + (day ? '' : ' ' + d.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: tz })); };
  var dayF = null, dayNo = function (ms) { if (!dayF) { var o = { year: 'numeric', month: '2-digit', day: '2-digit' }; try { dayF = new Intl.DateTimeFormat('en-CA', Object.assign({ timeZone: M.tz || undefined }, o)); } catch (e) { dayF = new Intl.DateTimeFormat('en-CA', o); } } return Date.parse(dayF.format(new Date(ms))) / 864e5; };
  // خطأ الشبكة أو انتهاء الجلسة له رسالته، ورسالة الخادم تظهر من هنا مرة واحدة
  function post(f) { var fd = new FormData(); fd.append('_csrf', M.csrf); Object.keys(f).forEach(function (k) { [].concat(f[k]).forEach(function (v) { fd.append(k, v); }); }); return fetch(M.post, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j || j.ok === false) toast((j && j.error) || S.err, 'err'); else if (j.warn) setTimeout(function () { toast(j.warn, 'err'); }, 900); return j || { ok: false }; }, function () { toast(S.err, 'err'); return { ok: false, net: true }; }); }
  // دفعات من 200 ملف: لا يُقص التحديد الكبير بصمت، والنتيجة بالعدد الفعلي
  function postIds(act, ids, extra) { var n = 0, i = 0, was = {}; return (function next() { if (i >= ids.length) return Promise.resolve({ ok: true, n: n, was: was }); var part = ids.slice(i, i + 200); i += 200; return post(Object.assign({ action: act, 'ids[]': part }, extra || {})).then(function (j) { if (!j.ok) return { ok: false, n: n, urls: j.urls, was: was }; Object.assign(was, j.was || {}); n += j.n || part.length; return next(); }); })(); }
  // حرف الاختصار مهما كانت لغة لوحة المفاتيح
  var keyOf = function (e) { var k = String(e.key || '').toLowerCase(); return k.length === 1 && !/[a-z]/.test(k) && /^Key[A-Z]$/.test(e.code || '') ? e.code.slice(3).toLowerCase() : k; };
  // أنواع الملفات في نافذة الاختيار من الجهاز
  var ACC = { image: 'image/jpeg,image/png,image/gif,image/webp,image/heic,image/heif,image/bmp,.heic', video: 'video/mp4,video/quicktime,video/webm,.mov', audio: 'audio/mpeg,.mp3', doc: '.pdf,.txt,.csv,.docx,.xlsx,.pptx,.zip' };

  // ---- OneDrive: يُعرض كفولدر في المكتبة وفي مرفقات البريد. o = {add: نص الزر, max, maxT, one(ملف, رابط) → Promise, done(النتائج)}
  function drive(M1, o) { // o.shell: يعرض المستكشف الكامل بدل قائمة الاختيار
    var O = M.od, path = [], pick = {}, skip = '', q = '', s = 0, tm = null, busyD = false, chn = null, dead = false, hid = 0, sub = null;
    M1.addEventListener('keydown', function (ev) { if (ev.key !== 'Escape') ev.stopPropagation(); });
    function api(a, ro) { var d = new FormData(); d.append('action', a); if (ro) d.append('ro', '1'); d.append('_csrf', M.csrf); return fetch(O.u, { method: 'POST', body: d, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-WS-ID': M.wid } }).then(function (x) { return x.json(); }).catch(function () { return { error: S.err }; }); }
    function u(p) { var x = new URL(O.u, location.href); for (var k in p) if (p[k]) x.searchParams.set(k, p[k]); return x; }
    // نافذة موافقة Microsoft. ro: للعرض فقط
    var okF = null, noF = null;
    function conn(ro, ok, bad, wait) {
      okF = ok; noF = bad; var w = window.open('about:blank', '_blank', 'width=560,height=720'); if (!chn && window.BroadcastChannel) { chn = new BroadcastChannel('ms_drive'); chn.onmessage = function (ev) { if (dead || !okF) return; var y = okF, n = noF; okF = null; if (ev.data === 1) y(); else { okF = y; n(typeof ev.data === 'string' && ev.data ? ev.data : O.bad); } }; }
      api('on', ro).then(function (j) { if (dead || !j.ok || !j.url) { if (w) w.close(); if (dead) return; if (!j.ok) return bad(j.error || S.err); okF = null; return ok(); } if (!w) return bad(O.pop); w.location.href = j.url; wait(O.wait); });
    }
    function intro(m) {
      if (sub) { sub(); } O.on = false; s++; M1.innerHTML = '<div class="od-in"><p>' + esc(O.ask) + '</p><p class="mi-er" role="alert"' + (m ? '' : ' hidden') + '>' + esc(m || '') + '</p><p class="mi-mu" role="status"></p><button type="button" class="btn-primary">' + esc(O.go) + '</button>' + (O.x ? ' <button type="button" class="btn-ghost" data-ro>' + esc(O.x.roGo) + '</button>' : '') + '</div>'; var b = M1.querySelector('button'), b2 = M1.querySelector('[data-ro]'), er = M1.querySelector('.mi-er'), sx = M1.querySelector('[role=status]');
      function bad(t) { er.textContent = t; er.hidden = false; sx.textContent = ''; b.disabled = false; }
      var start = function (ro) { b.disabled = true; er.hidden = true; conn(ro, shell, bad, function (t) { sx.textContent = t; b.disabled = false; }); }; b.onclick = function () { start(false); }; if (b2) b2.onclick = function () { start(true); };
    }
    function shell() {
      O.on = true; if (o.shell) { sub = o.shell(intro, conn); return; } M1.innerHTML = '<div class="od-t"><input class="input" type="search" maxlength="80" dir="auto" placeholder="' + esc(O.find) + '" aria-label="' + esc(O.find) + '"><nav class="od-p" aria-label="OneDrive"></nav></div><div class="od-l" aria-live="polite"></div><p class="mi-er" role="alert" hidden></p><footer><button type="button" class="btn-primary" data-add></button><button type="button" class="btn-ghost" data-un>' + esc(O.off) + '</button><bdi class="mi-mu" dir="ltr"></bdi></footer>';
      var F1 = M1.querySelector('input'); F1.oninput = function () { clearTimeout(tm); tm = setTimeout(function () { q = F1.value.trim(); load(); }, 400); }; F1.onkeydown = function (ev) { if (ev.key === 'Enter') ev.preventDefault(); };
      M1.querySelector('[data-un]').onclick = function () { fxAsk(O.offq, { ok: O.off, danger: true }).then(function (y) { if (y) api('off').then(function (j) { if (dead) return; if (j.ok) { pick = {}; path = []; q = ''; intro(); } else toast(j.error || S.err, 'err'); }); }); }; M1.querySelector('[data-add]').onclick = take; count(); load();
    }
    function count() { var n = Object.keys(pick).length, b = M1.querySelector('[data-add]'); if (!b) return; b.textContent = fmt(o.add, n); b.disabled = !n; }
    function load(more) {
      var my = ++s, L1 = M1.querySelector('.od-l'), P1 = M1.querySelector('.od-p'); if (!more) { skip = ''; L1.innerHTML = '<div class="mi-sk"></div><div class="mi-sk"></div><div class="mi-sk"></div>'; }
      P1.hidden = !!q; P1.innerHTML = [{ n: 'OneDrive' }].concat(path).map(function (x, i) { return '<button type="button" data-i="' + i + '"' + (i === path.length ? ' aria-current="page"' : '') + ' dir="auto">' + esc(x.n) + '</button>'; }).join('<i aria-hidden="true">/</i>'); [].forEach.call(P1.querySelectorAll('button'), function (b) { b.onclick = function () { path = path.slice(0, +b.dataset.i); load(); }; });
      fetch(u({ ajax: 'list', id: q ? '' : (path[path.length - 1] || {}).i, q: q, skip: more ? skip : '' }), { headers: { Accept: 'application/json' }, cache: 'no-store' }).then(function (x) { return x.json(); }).catch(function () { return { error: S.err }; }).then(function (j) {
        if (my !== s || dead) return; if (j.off) return intro(j.error);
        if (!j.ok) { if (more) { var ob = L1.querySelector('[data-more]'); if (ob) ob.disabled = false; return toast(j.error || S.err, 'err'); } L1.innerHTML = '<div class="ds-state"><div class="ds-state-text">' + esc(j.error || S.err) + '</div><button type="button" class="btn-ghost">' + esc(S.retry) + '</button></div>'; L1.querySelector('button').onclick = function () { load(); }; return; }
        M1.querySelector('footer bdi').textContent = j.em || ''; skip = j.skip; hid = (more ? hid : 0) + (j.hid || 0); if (!more) L1.innerHTML = ''; var oh = L1.querySelector('.od-h'); if (oh) oh.remove(); var om = L1.querySelector('[data-more]'); if (om) om.remove();
        j.items.forEach(function (x) {
          var b = document.createElement('button'), no = x.d ? '' : x.s > O.mx ? O.big : o.ok && !o.ok(x) ? O.typ : ''; b.type = 'button'; b.className = 'od-i' + (x.d ? ' dir' : ''); b.disabled = !!no; if (!x.d) b.setAttribute('aria-pressed', !!pick[x.i]);
          b.innerHTML = '<i aria-hidden="true"></i><b dir="auto">' + esc(x.n) + '</b><small>' + (x.d || no ? esc(no || fmt(O.items, x.c)) : '<bdi dir="ltr">' + size(x.s) + '</bdi>') + (x.t ? ' · <bdi>' + esc(x.t) + '</bdi>' : '') + '</small>';
          b.onclick = function () { if (busyD) return; if (x.d) { q = ''; M1.querySelector('input').value = ''; path.push({ i: x.i, n: x.n }); return load(); } if (pick[x.i]) delete pick[x.i]; else { if (Object.keys(pick).length >= o.max) return toast(o.maxT, 'err'); pick[x.i] = x; } b.setAttribute('aria-pressed', !!pick[x.i]); count(); }; L1.insertBefore(b, x.d ? L1.querySelector('.od-i:not(.dir)') : null); // المجلدات أولًا ولو وصلت في دفعة لاحقة
        });
        if (hid) { var hp = document.createElement('p'); hp.className = 'od-h text-xs text-ink-500 p-2'; hp.textContent = fmt(O.hid, hid); L1.appendChild(hp); }
        if (skip) { var mb = document.createElement('button'); mb.type = 'button'; mb.className = 'btn-ghost'; mb.dataset.more = '1'; mb.textContent = S.stkMore; mb.onclick = function () { mb.disabled = true; load(true); }; L1.appendChild(mb); }
        if (!L1.querySelector('.od-i')) L1.insertAdjacentHTML('afterbegin', '<div class="ds-state"><div class="ds-state-text">' + esc(q ? O.nof : O.none) + '</div></div>');
      });
    }
    function take() {
      var l = Object.keys(pick).map(function (k) { return pick[k]; }), got = [], b = M1.querySelector('[data-add]'), er = M1.querySelector('.mi-er'), was; if (!l.length || busyD) return; busyD = true; er.hidden = true; was = [].filter.call(M1.querySelectorAll('button,input'), function (x) { return !x.disabled; }); was.forEach(function (x) { x.disabled = true; });
      l.reduce(function (p, x, i) { return p.then(function () { b.textContent = O.dl.replace('%1$s', i + 1).replace('%2$s', l.length); return o.one(x, u).then(function (z) { got.push(z); if (!o.keep) return; delete pick[x.i]; }, function (er1) { throw new Error(x.n + ': ' + (er1 instanceof TypeError || !er1.message ? S.err : er1.message)); }); }); }, Promise.resolve())
        .then(function () { busyD = false; o.done(got); }, function (x) { busyD = false; if (dead) return; was.forEach(function (y) { y.disabled = false; }); count(); er.textContent = x.message; er.hidden = false; if (o.keep) load(); });
    }
    if (O.on) shell(); else intro();
    return { busy: function () { return busyD; }, end: function () { dead = true; s++; clearTimeout(tm); if (chn) chn.close(); } };
  }

  var Media_n = 1, UPS = []; // رفع جارٍ في أي نافذة: المغادرة تلغيه، فيسأل المتصفح أولًا
  addEventListener('beforeunload', function (e) { if (UPS.some(function (f) { return f(); })) { e.preventDefault(); e.returnValue = ''; } });
  function Explorer(host, opt) {
    opt = opt || {};
    var accept = (opt.accept || 'any').split(','), anyOk = accept.indexOf('any') >= 0;
    var okKind = function (k) { return anyOk || accept.indexOf(k) >= 0; };
    var st = { loc: opt.picker ? { t: 'all', f: '' } : store.get('loc', { t: 'all', f: '' }), hist: [], fwd: [], view: store.get('view', 'icons'), sort: store.get('sort', ['date', -1]), pane: store.get('pane', !opt.picker), q: '', all: [], folders: {}, usage: 0, sel: [], focus: null, clip: null, zoom: store.get('zoom', 1) };
    if (opt.picker && !anyOk && accept.length === 1) st.loc = { t: accept[0], f: '' };
    // المكان والبحث في رابط الصفحة: زر الرجوع يعود إلى المجلد السابق، والرابط يُرسل لزميل
    var LOCS = ['all', 'every', 'folder', 'recent', 'star', 'dup', 'image', 'video', 'audio', 'doc', 'trash', 'od'], urlOn = !opt.picker, ix = 0;
    function fromUrl() { var p = new URL(location.href).searchParams, t = p.get('loc'); return LOCS.indexOf(t) >= 0 ? { L: { t: t, f: t === 'folder' ? p.get('f') || '' : '' }, q: p.get('q') || '', by: +p.get('by') || 0, x: (function () { try { var o = JSON.parse(p.get('x') || '{}'); return o && typeof o === 'object' ? o : {}; } catch (e) { return {}; } })() } : null; }
    function toUrl(push) { if (!urlOn || !win.isConnected) return; var u = new URL(location.href), p = u.searchParams; p.set('loc', st.loc.t); if (st.loc.t === 'folder') p.set('f', st.loc.f); else p.delete('f'); if (st.q) p.set('q', st.q); else p.delete('q'); if (st.by) p.set('by', st.by); else p.delete('by'); if (st.x && Object.keys(st.x).length) p.set('x', JSON.stringify(st.x)); else p.delete('x');
      if (push) history.pushState({ mx: ++ix }, '', u); else if (u.href !== location.href || !history.state || history.state.mx == null) history.replaceState({ mx: ix }, '', u); }
    if (urlOn) { var u0 = fromUrl(); if (u0) { st.loc = u0.L; st.q = u0.q; st.by = u0.by; st.x = u0.x; } ix = (history.state && history.state.mx) || 0; }
    host.innerHTML = '<div class="mx-win flex flex-col rounded-2xl border border-ink-200 bg-white shadow-sm overflow-hidden select-none text-[13px] outline-none" style="height:' + (opt.picker ? 'min(74vh,660px)' : 'calc(100vh - 170px)') + ';min-height:440px" tabindex="-1">'
      + '<div class="mx-tb flex flex-wrap items-center gap-1.5 px-3 py-2 border-b border-ink-200 bg-ink-50"></div>'
      + '<div class="relative flex flex-1 min-h-0"><nav class="mx-nav w-52 shrink-0 border-e border-ink-200 bg-ink-50/60 overflow-y-auto py-2 hidden sm:block"></nav>'
      + '<div class="mx-main relative flex-1 min-w-0 overflow-auto"><div class="mx-items p-3 min-h-full outline-none" tabindex="0" aria-multiselectable="' + (opt.picker && !opt.multiple ? 'false' : 'true') + '" aria-label="' + esc(S.itemsL) + '"></div><div class="mx-band hidden absolute border border-brand-500 bg-brand-500/15 pointer-events-none"></div><div class="mx-dropov hidden absolute inset-2 rounded-xl border-2 border-dashed border-brand-500 bg-brand-50/80 grid place-items-center text-brand-800 font-semibold pointer-events-none">' + esc(S.dropHere) + '</div></div>'
      + '<section class="mx-od od-m" aria-label="OneDrive" hidden></section><aside class="mx-pane w-72 shrink-0 border-s border-ink-200 overflow-y-auto hidden"></aside></div>'
      + '<div class="mx-prog"></div><div class="mx-sb flex items-center gap-3 px-3 h-7 border-t border-ink-200 bg-ink-50 text-[11px] text-ink-500"></div>'
      + (opt.picker ? '<div class="mx-foot flex flex-wrap items-center gap-2 px-3 py-2.5 border-t border-ink-200 bg-white"></div>' : '') + '<input type="file" multiple accept="' + (anyOk ? ['image', 'video', 'audio', 'doc'] : accept).map(function (k) { return ACC[k] || ''; }).join(',') + '" class="hidden mx-file"><input type="file" multiple webkitdirectory class="hidden mx-dirf"></div>';
    var win = host.querySelector('.mx-win'), $ = function (s) { return win.querySelector(s); };
    var foc = function () { var el = $('.mx-items'); if (el) el.focus({ preventScroll: true }); }, layer = function () { return win.closest('dialog') || document.body; };
    var stkK = (okKind('image') ? ['image'] : []).concat(M.stockV && okKind('video') ? ['video'] : []), stkT = stkK.length > 1 || stkK[0] === 'video' ? S.stkV : S.stk;
    var bossAll = M.canPurge !== false; // المدير: حذف نهائي، ومشاركة المكتبة كلها، وروابط دائمة

    var P = null, PAGE = 200, reqId = 0, loadingMore = false, usesCache = {};
    function qs(after, lim) { var L = st.loc; return M.list + (P ? P.qs() : '') + '&loc=' + encodeURIComponent(L.t === 'od' ? 'all' : L.t) + '&f=' + encodeURIComponent(L.f || '') + '&q=' + encodeURIComponent(st.q) + (st.by ? '&by=' + st.by : '') + '&sort=' + st.sort[0] + '&dir=' + st.sort[1] + (after ? '&after=' + after : '') + '&limit=' + (L.t === 'od' ? 1 : lim || PAGE); }
    function getList(u) { return fetch(u, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j || !j.ok) throw new Error((j && j.error) || ''); return j; }); }
    function hasFolder(f) { return !f || Object.keys(st.folders).some(function (x) { return x === f || x.indexOf(f + '/') === 0; }); }
    // فولدر OneDrive: ملفات العضو نفسه من حسابه، تُعرض مباشرة ولا تدخل المكتبة إلا ما يضيفه
    var odX = null;
    function odJs(cb) { if (window.MediaOD) return cb(); var s = document.createElement('script'); s.src = M.od.js; s.onload = cb; s.onerror = function () { s.remove(); toast(S.loadErr, 'err'); }; document.head.appendChild(s); }
    function odCtx() { return { M: M, S: S, esc: esc, fmt: fmt, size: size, uic: uic, bdi: bdi, cnt: cnt, toast: toast, undoToast: undoToast, undo: undoLast, ask: ask, askText: askText, menu: showMenu, layer: layer, walk: walk, rtl: rtl, folder: IC.folder, cropper: cropper, editor: editor, store: store, prog: $('.mx-prog'), libClip: function () { return st.clip ? idsOf(st.clip.keys) : []; }, stale: function () { metaAt = 0; }, left: function () { if (win.isConnected && st.loc.t !== 'od') odPanel(); } }; }
    function odPanel() {
      var on = st.loc.t === 'od', el = $('.mx-od'); win.classList.toggle('mx-odon', on); el.hidden = !on; if (!on) { if (odX && !odX.busy()) { odX.end(); odX = null; el.innerHTML = ''; } return; } if (odX) return;
      if (!opt.picker) { var E = null, bs = drive(el, { shell: function (intro, conn) { odJs(function () { if (!el.isConnected) return; var cx = odCtx(); cx.intro = intro; cx.conn = conn; E = window.MediaOD(el, cx); UPS.push(E.up); }); return function () { if (E) E.end(); E = null; }; } }); odX = { busy: function () { return !!E && E.busy(); }, end: function () { if (E) E.end(); bs.end(); }, run: function (c) { if (E) E.run(c); } }; return; }
      odX = drive(el, { add: M.od.lib, max: 20, maxT: M.od.max, keep: true, ok: function (x) { return /\.(jpe?g|png|gif|webp|mp4|mov|webm|pdf|txt|csv|docx|xlsx|pptx|zip|mp3)$/i.test(x.n) && (anyOk || okKind(x.m.split('/')[0]) || (okKind('doc') && !/^(image|video|audio)\//.test(x.m))); },
        one: function (x) { var d = new FormData(); d.append('_csrf', M.csrf); d.append('action', 'add'); d.append('id', x.i); return fetch(M.od.u, { method: 'POST', body: d, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-WS-ID': M.wid } }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw new Error(j.error || S.err); return j.id; }); },
        done: function (l) { if (!win.isConnected) return; toast(fmt(M.od.added, l.length), 'ok'); if (st.loc.t !== 'od') { odPanel(); return load(); } go({ t: 'recent', f: '' }).then(function () { st.sel = l.map(function (i) { return 'f' + i; }).filter(function (k) { return st.all.some(function (f) { return 'f' + f.id === k; }); }); if (opt.picker && !opt.multiple) st.sel = st.sel.slice(0, 1); refreshSel(); }); } });
    }
    var metaAt = 0, lastWhere = null;
    function load(light) { if (st.loc.t === 'od' && !M.od) st.loc = { t: 'all', f: '' }; odPanel(); toUrl(); // الصفحة الأولى للمكان الحالي. light: تنقل فقط، فلا تُحسب الأعداد والمساحة من جديد خلال دقيقة
      light = light === true && Date.now() - metaAt < 60000;
      var my = ++reqId; loadingMore = false; if (!st.all.length && st.loc.t !== 'od') skeleton();
      // تحديث المكان نفسه بعد حذف أو نقل: تُجلب الملفات التي كانت ظاهرة كلها، ويبقى موضع التمرير كما هو
      var where = qs(0), want = where === lastWhere ? Math.min(st.all.length, 2000) : 0, keep = want > 200; lastWhere = where;
      return getList((keep ? qs(0, Math.min(500, want)) : where) + (light ? '&meta=0' : '')).then(function rest(j) {
        if (my !== reqId || !keep || !j.more || j.items.length >= want) return j;
        return getList(qs(j.items[j.items.length - 1].id, Math.min(500, want - j.items.length))).then(function (n) { if (my !== reqId) return j; j.items = j.items.concat(n.items || []); j.more = !!n.more && (n.items || []).length > 0; return rest(j); });
      }).then(function (j) {
        if (my !== reqId) return; st.moreErr = false; st.far = null; var mn = win.querySelector('.mx-main'), top = keep && mn ? mn.scrollTop : 0; st.all = j.items || []; st.total = j.total || 0; st.more = !!j.more; if (j.folders) { metaAt = Date.now(); st.folders = j.folders; st.counts = j.counts || {}; st.counts.every = st.counts.all; st.counts.all = j.folders[''] || 0; st.usage = j.usage || 0; st.usageTrash = j.usageTrash || 0; st.usageBy = j.usageBy || {}; st.people = j.people || {}; st.locks = j.locks || []; st.free = j.free == null ? -1 : j.free; if (P) P.meta(j); } if (st.loc.t === 'od') { st.all = []; st.total = 0; st.more = false; } if (j.max) M.max = j.max; usesCache = {};
        if (st.loc.t === 'folder' && !hasFolder(st.loc.f)) { if (!j.folders) { metaAt = 0; return load(); } /* قائمة المجلدات المحفوظة قد تسبق مجلدًا أُنشئ للتو */ toast(S.folderGone, 'err'); st.hist = st.hist.filter(function (h) { return h.t !== 'folder' || hasFolder(h.f); }); return go({ t: 'all', f: '' }, true); }
        var inAll = {}; st.all.forEach(function (x) { inAll['f' + x.id] = 1; }); st.sel = st.sel.filter(function (k) { return k[0] === 'd' ? hasFolder(k.slice(1)) : inAll[k]; }); draw(); if (top) { mn = win.querySelector('.mx-main'); mn.scrollTop = top; } fillIfShort();
      }).catch(function (er) { if (my !== reqId) return; if (window.console) console.error(er); if (st.all.length) return toast(er.message || S.loadErr, 'err'); // لا يبقى هيكل التحميل ظاهرًا إلى الأبد
        var el = $('.mx-items'); if (el) el.innerHTML = '<div role="alert" class="min-h-[18rem] grid place-items-center text-center text-ink-600"><div><p>' + esc(S.loadErr) + '</p><button type="button" class="mx-ref btn-ghost text-xs mt-3">' + esc(S.retry) + '</button></div></div>'; });
    }
    function append(j) { var seen = {}; st.all.forEach(function (f) { seen[f.id] = 1; }); (j.items || []).forEach(function (f) { if (!seen[f.id]) st.all.push(f); }); st.total = j.total == null ? st.total : j.total; st.more = !!j.more; }
    function lastId() { return st.all.length ? st.all[st.all.length - 1].id : 0; }
    function loadMore() { // الباقي وانت بتنزل لتحت: يبدأ بعد آخر ملف ظاهر
      if (loadingMore || !st.more || st.moreErr) return; loadingMore = true; var my = reqId;
      getList(qs(lastId())).then(function (j) { if (my !== reqId) return; loadingMore = false; var had = current().length; append(j); items(had); paintSel(); status(); fillIfShort(); }).catch(function () { if (my !== reqId) return; loadingMore = false; st.moreErr = true; moreRow(); });
    }
    function moreRow() { var el = $('.mx-items'), o = el.querySelector('.mx-merr'); if (o) o.remove(); if (st.moreErr) el.insertAdjacentHTML('beforeend', '<div class="mx-merr" role="alert"><span>' + esc(S.moreErr) + '</span><button type="button" class="btn-ghost text-xs" data-cmd="more2">' + esc(S.retry) + '</button></div>'); }
    function fillIfShort() { var m = win.querySelector('.mx-main'); if (m && m.scrollHeight <= m.clientHeight + 40) loadMore(); }
    function skeleton() { var el = win.querySelector('.mx-items'); if (el) el.innerHTML = '<div class="flex flex-wrap gap-1">' + Array(18).join('<div class="w-28 p-1.5"><div class="h-20 rounded-md bg-ink-100 animate-pulse"></div><div class="h-2.5 mt-2 rounded bg-ink-100 animate-pulse"></div></div>') + '</div>'; }
    function subfolders(path) { var out = {}; if (st.by) return out; Object.keys(st.folders).forEach(function (f) { if (!f) return; if (path === '' || f.indexOf(path + '/') === 0) { var rest = path === '' ? f : f.slice(path.length + 1), name = rest.split('/')[0]; if (name) out[name] = (out[name] || 0) + (st.folders[f] || 0); } }); return out; }
    function current() {
      var L = st.loc;
      if (L.t === 'trash') return st.all.map(function (f) { return { key: 'f' + f.id, f: f, trashed: true }; });
      var files = st.all, showDirs = (L.t === 'folder' || L.t === 'all') && !st.q && !(P && P.has()), base = L.t === 'folder' ? L.f : '', subs = showDirs ? subfolders(base) : {};
      return Object.keys(subs).sort(function (a, b) { return a.localeCompare(b); }).map(function (n) { return { dir: true, key: 'd' + (base ? base + '/' : '') + n, path: (base ? base + '/' : '') + n, name: n, n: subs[n] }; }).concat(files.map(function (f) { return { key: 'f' + f.id, f: f }; }));
    }
    // المجلد التلقائي محفوظ باسم واحد ويظهر بلغة العضو، إلا إذا كان عنده مجلد آخر بهذا الاسم نفسه
    function fname(p) { var a = p.indexOf('/') < 0 && S.auto && S.auto[p]; if (!a) return p.split('/').pop(); return Object.keys(st.folders).some(function (x) { var t = x.split('/')[0]; return t !== p && (t === a || S.auto[t] === a); }) ? a + (Object.keys(st.folders).some(function (x) { var t = x.split('/')[0]; return t < p && (t === a || S.auto[t] === a); }) ? ' (2)' : '') : a; }
    var fpath = function (p) { var s = p.split('/'); return [fname(s[0])].concat(s.slice(1)).join('/'); };
    var locName = function (L) { return L.t === 'folder' ? (L.f ? fname(L.f) : S.noFolder) : { all: S.title, every: S.allFolders, recent: S.recent, star: S.starred, dup: S.dups, trash: S.trash, od: 'OneDrive', image: S.images, video: S.videos, audio: S.audio, doc: S.docs }[L.t]; };
    // كل مجلد يتذكر طريقة عرضه وترتيبه، وما لم يُضبط يأخذ العام
    function vKey(L) { return L.t === 'folder' ? 'f:' + L.f : ''; }
    function keepV() { var k = opt.picker ? '' : vKey(st.loc); if (!k) { store.set('view', st.view); return store.set('sort', st.sort); } var a = store.get('vw', []).filter(function (x) { return x[0] !== k; }); a.unshift([k, st.view, st.sort]); store.set('vw', a.slice(0, 100)); }
    function useV(L) { if (opt.picker) return; var k = vKey(L), h = k && store.get('vw', []).filter(function (x) { return x[0] === k; })[0]; st.view = h ? h[1] : store.get('view', 'icons'); st.sort = h ? h[2] : store.get('sort', ['date', -1]); }
    useV(st.loc);
    function go(L, noHist) { if (!noHist) { st.hist.push(st.loc); st.fwd = []; } if (!st.fixV) useV(L); st.fixV = false; st.loc = L; st.sel = []; st.sheet = false; st.focus = null; st.edit = false; st.all = []; st.total = 0; st.more = false; if (!opt.picker) store.set('loc', L); if (!noHist) toUrl(true); toolbar(); nav(); var m = win.querySelector('.mx-main'); if (m) m.scrollTop = 0; mobBar(); return load(true); }
    if (window.MediaPlus && S.x) P = window.MediaPlus({ M: M, S: S, st: st, opt: opt, win: win, esc: esc, fmt: fmt, size: size, cnt: cnt, cntKeys: cntKeys, bdi: bdi, when: when, post: post, toast: toast, undoToast: undoToast, ask: ask, askText: askText, load: load, go: go, selFiles: selFiles, idsOf: idsOf, dirsOf: dirsOf, lockOf: lockOf, refreshSel: refreshSel, foc: foc, layer: layer, fname: fname, upRow: upRow, menu: showMenu, stale: function () { metaAt = 0; } });
    // رجوع المتصفح وتقدمه، وأزرار الشريط تمر من هنا في الصفحة
    function onPop() { if (!win.isConnected) return removeEventListener('popstate', onPop); var u = fromUrl(), to = (history.state && history.state.mx) || 0; if (!u) return;
      var cur = st.loc; for (; ix > to; ix--) if (st.hist.length) { st.fwd.push(cur); cur = st.hist.pop(); } for (; ix < to; ix++) if (st.fwd.length) { st.hist.push(cur); cur = st.fwd.pop(); }
      st.q = u.q; st.by = u.by; st.x = u.x; var qi = $('.mx-q'); if (qi) qi.value = st.q; if (st.edit) st.edit = false; go(u.L, true); }
    if (urlOn) addEventListener('popstate', onPop);

    function draw() { toolbar(); nav(); items(); odTile(); paintSel(); pane(); status(); foot(); mobBar(); }
    function toolbar() {
      var L = st.loc, sep = '<span class="text-ink-400">' + (rtl() ? '‹' : '›') + '</span>', crumbs = '<button type="button" data-go="all" data-drop="" class="rounded px-1.5 py-0.5 hover:bg-ink-200/70">' + esc(S.title) + '</button>';
      if (L.t === 'folder') { var acc = ''; (L.f ? L.f.split('/') : ['']).forEach(function (p) { acc = acc ? acc + '/' + p : p; crumbs += sep + '<button type="button" data-gof="' + esc(acc) + '" data-drop="' + esc(acc) + '" class="rounded px-1.5 py-0.5 hover:bg-ink-200/70">' + bdi(acc ? fname(acc) : S.noFolder) + '</button>'; }); }
      else if (L.t !== 'all') crumbs += sep + '<span class="px-1.5">' + esc(locName(L)) + '</span>';
      var btn = function (cls, ic, title, dis, on, extra) { return '<button type="button" ' + (extra || '') + ' class="' + cls + ' w-8 h-8 grid place-items-center rounded-lg ' + (on ? 'bg-white shadow-sm text-brand-700' : 'text-ink-600 hover:bg-ink-200/60') + ' disabled:opacity-30" title="' + esc(title) + '" aria-label="' + esc(title) + '"' + (on === true || on === false ? ' aria-pressed="' + on + '"' : '') + (dis ? ' disabled' : '') + '>' + ic + '</button>'; };
      var flip = function (ic, f) { return '<span style="display:inline-block;transform:scaleX(' + f + ')">' + ic + '</span>'; };
      var q0 = $('.mx-q'), qOn = q0 && document.activeElement === q0, qv = qOn ? q0.value : st.q, qa = qOn ? [q0.selectionStart, q0.selectionEnd] : null; // لا يضيع ما يُكتب في البحث عند وصول النتائج
      var tbOn = !qOn && $('.mx-tb').contains(document.activeElement);
      $('.mx-tb').innerHTML = btn('mx-navt sm:hidden', '☰', S.foldersT) + (opt.picker && !opt.multiple ? '' : '<button type="button" class="mx-pick h-8 px-2.5 rounded-lg text-[13px] border [@media(hover:hover)]:hidden ' + (st.pick ? 'bg-brand-600 border-brand-600 text-white' : 'border-ink-200 bg-white text-ink-700') + '" aria-pressed="' + !!st.pick + '">' + esc(S.pickM) + '</button>') + btn('mx-back', flip(IC.back, rtl() ? -1 : 1), S.back, !st.hist.length) + btn('mx-fwd', flip(IC.back, rtl() ? 1 : -1), S.fwd, !st.fwd.length) + btn('mx-up', IC.up, S.up, L.t !== 'folder')
        + '<div class="flex-1 min-w-[10rem] max-sm:order-last max-sm:basis-full flex items-center gap-0.5 h-8 rounded-lg border border-ink-200 bg-white px-2 overflow-x-auto whitespace-nowrap">' + (L.t === 'all' ? '<i hidden data-crumb0></i>' : '') + crumbs + '</div>'
        + '<input type="search" class="mx-q input !mt-0 !h-8 !py-0 w-48 max-sm:order-last max-sm:w-full text-[13px]" placeholder="' + esc(S.searchS) + '" title="' + esc(S.search) + '" aria-label="' + esc(S.search) + '" value="' + esc(qv) + '">' + (P && L.t !== 'od' ? P.filterBtn() : '')
        + '<span class="w-px h-6 bg-ink-200 mx-1"></span>' + (M.canEdit ? btn('mx-nf', IC.newf, S.newFolder) + '<button type="button" class="mx-upl h-8 px-3 inline-flex items-center gap-1.5 rounded-lg bg-brand-600 text-white text-[13px] font-medium hover:bg-brand-700" aria-label="' + esc(S.upload) + '">' + IC.upl + '<span>' + esc(S.upload) + '</span></button>' + (stkK.length ? '<button type="button" class="mx-stk h-8 px-3 inline-flex items-center gap-1.5 rounded-lg border border-brand-200 bg-brand-50 text-brand-800 text-[13px] font-medium hover:bg-brand-100" aria-label="' + esc(stkT) + '">' + uic('image', 'w-4 h-4') + '<span>' + esc(stkT) + '</span></button>' : '') : '') + btn('mx-ref', IC.ref, S.refresh)
        + '<span class="w-px h-6 bg-ink-200 mx-1"></span><div class="flex rounded-lg bg-ink-100 p-0.5">' + btn('mx-v', IC.grid, S.vBig, false, st.view === 'big', 'data-v="big"') + btn('mx-v', IC.gridS, S.vIcons, false, st.view === 'icons', 'data-v="icons"') + btn('mx-v', IC.list, S.vList, false, st.view === 'list', 'data-v="list"') + '</div>'
        + btn('mx-pn hidden lg:grid', IC.pane, S.pane, false, st.pane)
        + (!opt.picker && M.canEdit && ((L.t === 'folder' && L.f) || (bossAll && L.t === 'all')) ? btn('mx-share', uic('link', 'w-4 h-4'), S.shareT) : '') + (M.canAi && M.canEdit && L.t !== 'trash' ? btn('mx-ai', uic('spark', 'w-4 h-4'), S.aiOrg) : '') + btn('mx-help', '?', S.helpT) + btn('mx-mo', uic('dots', 'w-4 h-4'), S.moreT, false, $('.mx-tb').classList.contains('all'));
      if (qOn) { var q1 = $('.mx-q'); q1.focus(); try { q1.setSelectionRange(qa[0], qa[1]); } catch (er) {} } else if (tbOn) foc(); // إعادة الرسم لا تُضيع التركيز فتتوقف الاختصارات
    }
    function nav() {
      var L = st.loc, row = function (attrs, ic, label, n, on, lvl, lk) { return '<button type="button" ' + attrs + (on ? ' aria-current="true"' : '') + ' class="w-full flex items-center gap-2 py-1.5 text-start rounded-md ' + (on ? 'bg-brand-100/70 text-brand-900 font-medium' : 'text-ink-700 hover:bg-ink-200/50') + '" style="padding-inline:' + (8 + (lvl || 0) * 14) + 'px 8px"><span class="w-4 h-4 shrink-0 grid place-items-center">' + ic + '</span><span class="flex-1 truncate">' + bdi(label) + '</span>' + (lk || '') + (n != null ? '<span class="text-[11px] ' + (on ? 'text-ink-700' : 'text-ink-500') + '">' + n + '</span>' : '') + '</button>'; };
      var counts = st.counts || {};
      var h = '<div class="px-3 pb-1 text-[11px] font-semibold uppercase tracking-wide text-ink-400">' + esc(S.quick) + '</div><div class="px-1.5 space-y-px">'
        + [['all', uic('folder', 'w-4 h-4'), S.title], ['every', uic('layers', 'w-4 h-4'), S.allFolders], ['recent', uic('clock', 'w-4 h-4'), S.recent], ['star', uic('star', 'w-4 h-4'), S.starred], ['dup', uic('layers', 'w-4 h-4'), S.dups], ['image', uic('image', 'w-4 h-4'), S.images], ['video', uic('film', 'w-4 h-4'), S.videos], ['audio', '♪', S.audio], ['doc', uic('file', 'w-4 h-4'), S.docs]].filter(function (x) { if (x[0] === 'dup') return !opt.picker && (counts.dup || L.t === 'dup'); return ['all', 'every', 'recent', 'star'].indexOf(x[0]) >= 0 || okKind(x[0]); }).map(function (x) { return row('data-go="' + x[0] + '"', x[1], x[2], counts[x[0]], L.t === x[0]); }).join('') + (P ? P.nav(row) : '') + '</div>'
        + '<div class="px-3 pt-4 pb-1 text-[11px] font-semibold uppercase tracking-wide text-ink-400 flex items-center">' + esc(S.foldersT) + (M.canEdit ? '<button type="button" class="mx-nf ms-auto w-8 h-8 grid place-items-center rounded-lg text-ink-600 hover:bg-ink-200/60 text-base leading-none" aria-label="' + esc(S.newFolder) + '" title="' + esc(S.newFolder) + '">+</button>' : '') + '</div><div class="px-1.5 space-y-px">';
      var seen = {};
      Object.keys(st.folders).filter(Boolean).sort(function (a, b) { return a.localeCompare(b); }).forEach(function (p) { var acc = ''; p.split('/').forEach(function (part, i) { var parent = acc; acc = acc ? acc + '/' + part : part; if (seen[acc]) return; if (i > 0 && !(L.t === 'folder' && (L.f === parent || L.f.indexOf(parent + '/') === 0))) return; seen[acc] = 1; var open = L.t === 'folder' && (L.f === acc || L.f.indexOf(acc + '/') === 0); h += row('data-gof="' + esc(acc) + '" data-drop="' + esc(acc) + '"', uic('folder', 'w-4 h-4' + (open ? ' text-brand-600' : '')), fname(acc), st.folders[acc] || null, L.t === 'folder' && L.f === acc, i, (st.locks || []).indexOf(acc) >= 0 ? lockIc('d' + acc, '') : ''); }); });
      if (st.folders[''] != null) h += row('data-gof="" data-drop=""', uic('folder', 'w-4 h-4'), S.noFolder, st.folders[''], L.t === 'folder' && L.f === '');
      if (M.od && M.canEdit) h += row('data-go="od"', uic('cloud', 'w-4 h-4'), 'OneDrive', null, L.t === 'od');
      if (!opt.picker) h += '</div><div class="px-1.5 pt-3">' + row('data-go="trash"', uic('trash', 'w-4 h-4'), S.trash, counts.trash || null, L.t === 'trash');
      var ppl = Object.keys(st.people || {}); if (!opt.picker && (ppl.length > 1 || st.by)) h += '</div><div class="px-3 pt-4"><label class="block text-[11px] text-ink-500">' + esc(S.upBy) + '<select class="mx-by input !mt-1 !py-1 text-[13px]"><option value="0">' + esc(S.byAll) + '</option>' + ppl.map(function (i) { return '<option value="' + i + '"' + (+i === st.by ? ' selected' : '') + '>' + esc(st.people[i]) + '</option>'; }).join('') + '</select></label>';
      h += '</div><div class="px-3 pt-5 text-[11px] text-ink-500">' + usageBar() + '<div>' + esc(S.usage).replace('%s', '<bdi dir="ltr">' + size(st.usage) + '</bdi>') + (st.usageTrash ? ' <span>(' + esc(S.usageTrash).replace('%s', '<bdi dir="ltr">' + size(st.usageTrash) + '</bdi>') + ')</span>' : '') + '</div>' + (st.free >= 0 ? '<div class="' + (st.free < 1073741824 ? 'text-red-600 font-medium' : '') + '">' + esc(st.free < 1073741824 ? S.freeLow + ' · ' : '') + esc(S.freeL).replace('%s', '<bdi dir="ltr">' + size(st.free) + '</bdi>') + '</div>' : '') + (st.usage && !opt.picker ? '<button type="button" data-cmd="big" class="mx-bigf">' + esc(S.bigF) + '</button>' : '') + (M.canEdit ? '<label class="flex items-start gap-1.5 mt-2 cursor-pointer"><input type="checkbox" class="mx-orig mt-0.5"' + (store.get('orig', false) ? ' checked' : '') + '><span>' + esc(S.keepOrig) + '</span></label>' + (store.get('orig', false) ? '' : '<div class="text-ink-400 mt-1">' + esc(S.unlimited || '') + '</div>') : '') + '</div>';
      var nvOn = $('.mx-nav').contains(document.activeElement); $('.mx-nav').innerHTML = h; if (nvOn) foc();
    }
    // المساحة: لون لكل نوع، ومعها المتاح لمن يراه
    function usageBar() { var t = st.usage || 0, all = t + Math.max(0, st.free || 0), b = st.usageBy || {}; if (!t) return ''; return '<div class="mx-ub" aria-hidden="true">' + ['image', 'video', 'audio', 'doc'].map(function (k) { return b[k] ? '<i class="' + k + '" style="width:' + Math.max(1, b[k] / all * 100) + '%"></i>' : ''; }).join('') + '</div><ul class="mx-ul">' + [['image', S.images], ['video', S.videos], ['audio', S.audio], ['doc', S.docs]].map(function (x) { return b[x[0]] ? '<li><i class="' + x[0] + '"></i>' + esc(x[1]) + ' <bdi dir="ltr">' + size(b[x[0]]) + '</bdi></li>' : ''; }).join('') + '</ul>'; }
    function thumb(f, big) {
      if (f.kind === 'image') return '<img src="' + esc(f.thumb || f.url) + '" alt="' + esc(f.name) + '" loading="lazy" decoding="async" draggable="false" class="w-full h-full object-contain drop-shadow-sm">';
      if (f.kind === 'video') return '<span class="relative block w-full h-full"><video data-src="' + esc(f.url) + '#t=0.5"' + (f.vt ? ' poster="' + esc(f.thumb) + '"' : '') + ' preload="none" muted playsinline class="w-full h-full object-cover rounded-md bg-ink-800"></video><span class="absolute inset-0 grid place-items-center text-white text-xl drop-shadow">▶</span></span>';
      return '<span class="relative block ' + (big ? 'w-16 h-20' : 'w-10 h-12') + '">' + IC.doc + '<span class="absolute bottom-1.5 inset-x-0 text-center text-[11px] font-bold text-ink-500">' + esc(ext(f.name)) + '</span></span>';
    }
    var exNo = Media_n++, iid = function (k) { return 'mx' + exNo + '-' + String(k).replace(/[^a-z0-9]/gi, function (c) { return '_' + c.charCodeAt(0); }); };
    var lastG = null;
    function items(had) { // had: عدد المعروض قبل دفعة التمرير، فتُضاف الدفعة وحدها
      if (st.edit) return; // خانة الاسم مفتوحة: لا نمسحها تحت يد المستخدم
      var list = current(), el = $('.mx-items'), isSel = function (k) { return st.sel.indexOf(k) >= 0; };
      el.setAttribute('role', !list.length ? 'group' : st.view === 'list' ? 'grid' : 'listbox');
      if (!list.length) { el.innerHTML = '<div class="min-h-[18rem] grid place-items-center text-center text-ink-500"><div><div class="text-4xl mb-2">' + uic('layers', 'w-4 h-4 inline-block align-[-3px]') + '</div><p>' + (st.q ? esc(S.noResQ).replace('%s', bdi(st.q)) : esc(P && P.has() ? S.empty : st.by ? S.noBy : st.loc.t === 'dup' ? S.dupE : S.empty)) + '</p>' + (P && P.has() ? '<button type="button" data-px="clear" class="btn-ghost text-xs mt-3">' + esc(S.x.clear) + '</button>' : st.q || st.by ? '<button type="button" data-cmd="clearq" class="btn-ghost text-xs mt-3">' + esc(st.q ? S.clearQ : S.byAll) + '</button>' + (st.q && ['all', 'every', 'trash'].indexOf(st.loc.t) < 0 ? ' <button type="button" data-cmd="allq" class="btn-ghost text-xs mt-3">' + esc(S.allQ) + '</button>' : '') : M.canEdit && st.loc.t !== 'trash' ? '<button type="button" class="mx-upl btn-ghost text-xs mt-3">' + esc(S.upload) + '</button>' + (stkK.length && !st.q ? ' <button type="button" class="mx-stk btn-ghost text-xs mt-3">' + esc(stkT) + '</button>' : '') : '') + '</div></div>'; return; }
      var add = had > 0 && st.loc.t !== 'dup' && el.querySelectorAll('[data-k]').length === had; if (add) list = list.slice(had);
      if (st.view === 'list') {
        var hd = function (k, l, cls) { var on = st.sort[0] === k; return '<th scope="col" class="' + cls + ' font-medium px-3 py-1"' + (on ? ' aria-sort="' + (st.sort[1] > 0 ? 'ascending' : 'descending') + '"' : '') + '><button type="button" class="px-1 py-0.5 rounded hover:bg-ink-100" data-sort="' + k + '">' + esc(l) + (on ? ' <span class="text-brand-800" aria-hidden="true">' + (st.sort[1] > 0 ? '▲' : '▼') + '</span>' : '') + '</button></th>'; };
        var lg = null, tHead = '<table class="mx-lt"><thead class="sticky top-0 bg-white text-ink-500 text-[11px] border-b border-ink-200"><tr>' + hd('name', S.name, 'text-start') + hd('date', S.date, 'text-start mx-cd') + hd('type', S.type, 'text-start mx-ct') + hd('size', S.size, 'text-end mx-cs') + '</tr></thead><tbody>', rowsH = list.map(function (x) {
            var on = isSel(x.key), dim = x.f && !okKind(x.f.kind);
            var ic = x.dir ? '<span class="w-5 h-4 inline-block">' + (P ? P.dirIc(IC.folder, x.path) : IC.folder) + '</span>' : x.f.kind === 'image' ? '<img src="' + esc(x.f.thumb || x.f.url) + '" alt="' + esc(x.f.name) + '" loading="lazy" decoding="async" draggable="false" class="w-5 h-5 rounded object-cover">' : x.f.kind === 'video' ? uic('film', 'w-4 h-4') : '<span class="w-4 h-5 inline-block">' + IC.doc + '</span>';
            var gh = ''; if (st.loc.t === 'dup' && x.f && x.f.dup !== lg) { lg = x.f.dup; gh = '<tr role="presentation"><td colspan="4" class="px-3 pt-3 pb-1 text-xs font-semibold text-ink-600">' + esc(S.dupG) + ': ' + list.filter(function (y) { return y.f && y.f.dup === lg; }).length + ' · <span dir="ltr">' + esc(size(x.f.size)) + '</span></td></tr>'; }
            return gh + '<tr role="row" id="' + iid(x.key) + '" aria-selected="' + on + '" data-k="' + esc(x.key) + '" draggable="' + (M.canEdit && !x.trashed && !lockOf(x.key) ? 'true' : 'false') + '" class="mx-it' + ((st.clip && !st.clip.copy && st.clip.keys || []).indexOf(x.key) >= 0 ? ' opacity-50' : '') + ' ' + (on ? 'bg-brand-100/80' : 'hover:bg-ink-50') + (dim ? ' opacity-40' : '') + (st.focus === x.key ? ' outline outline-1 outline-brand-400 -outline-offset-1' : '') + '"' + (x.dir ? ' data-drop="' + esc(x.path) + '"' : '') + '>'
              + '<td class="px-3 py-1.5"><span class="flex items-center gap-2 min-w-0"><span class="shrink-0 w-5 grid place-items-center">' + ic + '</span><span class="min-w-0 flex-1"><span class="flex items-center gap-2 min-w-0"><span class="mx-nm truncate">' + bdi(x.dir ? fname(x.path) : x.f.name) + '</span>' + (x.f && x.f.star ? uic('star', 'w-4 h-4 shrink-0 text-amber-500') : '') + lockIc(x.key, 'shrink-0') + (P && x.f ? P.marks(x.f) : '') + '</span>' + (x.f && x.f.dup ? '<span class="text-xs text-ink-500">' + esc(x.f.in.length ? x.f.in.join(' · ') : S.dupNo) + '</span>' : '') + (x.f && small(x.f) ? '<span class="mx-low inline-block text-[11px] px-1">' + esc(S.small) + '</span>' : '') + '</span></span></td>'
              + '<td class="px-3 py-1.5 text-ink-500 mx-cd whitespace-nowrap">' + (x.f ? esc(when(x.trashed ? x.f.delTs : x.f.ts)) : '') + '</td><td class="px-3 py-1.5 text-ink-500 mx-ct">' + esc(x.dir ? S.folderT : typeName(x.f)) + (x.f && x.f.w ? ' <span dir="ltr">' + x.f.w + '×' + x.f.h + '</span>' : '') + '</td>'
              + '<td class="px-3 py-1.5 text-ink-500 text-end whitespace-nowrap">' + (x.dir ? esc(cnt(x.n || 0, 'nF')) : '<bdi dir="ltr">' + esc(size(x.f.size)) + '</bdi>') + '</td></tr>';
          }).join('');
        if (add) el.querySelector('tbody').insertAdjacentHTML('beforeend', rowsH); else el.innerHTML = tHead + rowsH + '</tbody></table>';
        moreRow(); return;
      }
      var big = st.view === 'big', z = st.zoom || 1, cw = Math.round((big ? 160 : 112) * z), bh = Math.round((big ? 128 : 80) * z), cut = st.clip && !st.clip.copy && st.clip.keys || [];
      var groupOn = st.sort[0] === 'date' && st.loc.t !== 'trash', d0 = dayNo(Date.now());
      var gOf = function (f) { var t = dayNo(f.ts * 1000), days = d0 - t; return days <= 0 ? S.gToday : days < 2 ? S.gYesterday : days < 7 ? S.gWeek : days < 30 ? S.gMonth : new Date(t * 864e5).toLocaleDateString((document.documentElement.lang || 'ar') === 'ar' ? 'ar-u-nu-latn' : 'en', { month: 'long', year: 'numeric', timeZone: 'UTC' }); };
      if (!add) lastG = null;
      var tiles = list.map(function (x) {
        var head = ''; if (st.loc.t === 'dup') { if (x.f.dup !== lastG) { lastG = x.f.dup; var dn = list.filter(function (y) { return y.f && y.f.dup === x.f.dup; }).length; head = '<div role="presentation" class="w-full flex items-center gap-2 pt-3 pb-1 text-xs font-semibold text-ink-600 first:pt-0"><span>' + esc(S.dupG) + ': ' + dn + ' · <span dir="ltr">' + esc(size(x.f.size)) + '</span></span><span class="flex-1 h-px bg-ink-200"></span></div>'; } } else if (groupOn) { var g = x.dir ? S.foldersT : gOf(x.f); if (g !== lastG) { lastG = g; head = '<div role="presentation" class="w-full flex items-center gap-2 pt-3 pb-1 text-[11px] font-semibold text-ink-500 first:pt-0"><span>' + esc(g) + '</span><span class="flex-1 h-px bg-ink-200"></span></div>'; } }
        var on = isSel(x.key), dim = x.f && !okKind(x.f.kind), rb = x.f ? ratioOf(x.f) : null;
        return head + '<div role="option" id="' + iid(x.key) + '" aria-selected="' + on + '" aria-label="' + esc((x.dir ? S.folderT + ' ' : '') + (x.dir ? fname(x.path) : x.f.name)) + '" data-k="' + esc(x.key) + '" style="width:' + cw + 'px" draggable="' + (M.canEdit && !x.trashed && !lockOf(x.key) ? 'true' : 'false') + '" class="mx-it' + (cut.indexOf(x.key) >= 0 ? ' opacity-50' : '') + ' relative rounded-lg p-1.5 flex flex-col items-center text-center cursor-default ' + (on ? 'bg-brand-100/80 ring-1 ring-brand-300' : 'hover:bg-ink-100/70') + (dim ? ' opacity-40' : '') + (st.focus === x.key ? ' outline outline-1 outline-brand-400' : '') + '"' + (x.dir ? ' data-drop="' + esc(x.path) + '"' : '') + ' title="' + esc(x.dir ? fname(x.path) : x.f.name + ' · ' + size(x.f.size) + (x.f.w ? ' · ' + x.f.w + '×' + x.f.h : '')) + '">'
          + '<span class="relative w-full grid place-items-center overflow-hidden" style="height:' + bh + 'px">' + (x.dir ? '<span class="' + (big ? 'w-24 h-20' : 'w-14 h-12') + '">' + (P ? P.dirIc(IC.folder, x.path) : IC.folder) + '</span>' : thumb(x.f, big))
          + (x.f && big && rb ? '<span class="absolute bottom-0.5 end-0.5 rounded bg-black/60 text-white text-[11px] px-1" dir="ltr">' + rb + '</span>' : '') + (x.f && small(x.f) ? '<span class="mx-low absolute top-0.5 end-0.5 text-[11px] px-1">' + esc(S.small) + '</span>' : '') + (x.f && x.f.star ? '<span class="absolute top-0.5 start-0.5 text-[13px] drop-shadow">' + uic('star', 'w-4 h-4 inline-block align-[-3px]') + '</span>' : '') + lockIc(x.key, 'mx-lkt') + '</span>'
          + '<span class="mx-nm mt-1 w-full text-[12px] leading-4 break-words line-clamp-2 ' + (on ? 'text-brand-900' : 'text-ink-800') + '">' + bdi(x.dir ? fname(x.path) : x.f.name) + '</span>' + (P && x.f && P.marks(x.f) ? '<span class="mxp-m">' + P.marks(x.f) + '</span>' : '') + (x.f && x.f.dup ? '<span class="w-full text-xs ' + (x.f.in.length ? 'text-brand-700' : 'text-ink-500') + '">' + esc(x.f.in.length ? x.f.in.join(' · ') : S.dupNo) + '</span>' : '')
          + '<span class="mx-tick absolute top-1 start-1 w-5 h-5 rounded-md border-2 grid place-items-center text-[11px] ' + (on ? 'bg-brand-600 border-brand-600 text-white' : 'bg-white/90 border-ink-300') + ' [@media(hover:hover)]:hidden' + (st.pick ? '' : ' hidden') + '">' + (on ? '✓' : '') + '</span></div>';
      }).join('');
      if (add) el.firstElementChild.insertAdjacentHTML('beforeend', tiles); else el.innerHTML = '<div class="flex flex-wrap gap-1 content-start">' + tiles + '</div>'; moreRow();
    }
    function selFiles() { var by = {}; st.all.forEach(function (f) { by['f' + f.id] = f; }); return st.sel.map(function (k) { return by[k]; }).filter(Boolean); }
    function selSize(fs) { return st.far && st.far.n === st.sel.length ? st.far.size : fs.reduce(function (n, f) { return n + f.size; }, 0); } // ومعه ما حُدد ولم يُحمَّل
    function pane() {
      var p = $('.mx-pane'); p.classList.toggle('lg:block', !!st.pane); p.classList.toggle('mx-sheet', !!st.sheet); if (!st.pane && !st.sheet) return;
      var fs = selFiles();
      if (fs.length !== 1 || st.sel.length > 1) { p.innerHTML = '<div class="p-4 text-ink-500 text-center"><div class="mb-2 grid place-items-center text-ink-300">' + uic(fs.length ? 'layers' : 'file', 'w-10 h-10') + '</div>' + (st.sel.length ? esc(fmt(S.selected, cntKeys(st.sel))) + (fs.length ? ' · <bdi dir="ltr">' + size(selSize(fs)) + '</bdi>' : '') : esc(S.paneHint)) + '</div>'; return; }
      var f = fs[0], tr = st.loc.t === 'trash', ed = M.canEdit && !tr, pv = f.kind === 'image' ? '<img src="' + esc(f.url) + '" alt="' + esc(f.name) + '" class="w-full rounded-lg bg-ink-100">' : f.kind === 'video' ? '<video src="' + esc(f.url) + '" controls class="w-full rounded-lg bg-black"></video>' : f.kind === 'audio' ? '<audio src="' + esc(f.url) + '" controls class="w-full"></audio>' : '<div class="grid place-items-center h-40 rounded-lg bg-ink-50"><span class="w-16 h-20">' + IC.doc + '</span></div>';
      var row = function (k, v) { return '<dt class="text-ink-500">' + esc(k) + '</dt><dd class="text-ink-800 break-all" dir="auto">' + esc(v) + '</dd>'; };
      p.innerHTML = '<div class="p-4 space-y-3">' + (st.sheet ? '<button type="button" data-cmd="sheetx" class="lg:hidden ms-auto flex w-9 h-9 items-center justify-center rounded-lg hover:bg-ink-100 text-lg" aria-label="' + esc(S.closeL) + '">✕</button>' : '') + pv + '<b class="block text-ink-900 break-all">' + esc(f.name) + '</b><dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-[12px]">' + row(S.type, typeName(f)) + row(S.size, size(f.size)) + (f.w ? row(S.dims, f.w + ' × ' + f.h + (ratioOf(f) ? '  (' + ratioOf(f) + ')' : '')) : '') + row(S.date, when(f.ts)) + (tr ? row(S.delAt, when(f.delTs)) : '') + (f.by && (st.people || {})[f.by] ? row(S.upBy, st.people[f.by]) : '') + row(S.where, f.folder ? fpath(f.folder) : S.noFolder) + '</dl>'
        + (f.kind === 'image' && (small(f) || !(f.w && Math.min(f.w, f.h) < 600)) ? '<p class="text-[11px] rounded-lg px-2 py-1.5 ' + (small(f) ? 'bg-amber-50 text-amber-800' : 'bg-lime-50 text-lime-800') + '">' + esc(small(f) ? S.smallHint : fmt(S.goodFor, ratioOf(f) || (f.w + '×' + f.h))) + '</p>' : '')
        + (f.desc ? '<p class="text-[12px] text-ink-700 bg-ink-50 rounded-lg px-2 py-1.5">' + uic('spark', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(f.desc) + '</p>' : '')
        + (f.tags ? '<div class="flex flex-wrap gap-1">' + f.tags.split(',').map(function (t2) { t2 = t2.trim(); return t2 ? '<button type="button" data-tag="' + esc(t2) + '" class="rounded-full bg-brand-50 text-brand-800 text-[11px] px-2 py-0.5 hover:bg-brand-100"><bdi>#' + esc(t2) + '</bdi></button>' : ''; }).join('') + '</div>' : '')
        + (f.kind === 'image' && M.canAi && ed ? '<button type="button" data-cmd="ai" class="w-full rounded-lg border border-brand-200 bg-brand-50 text-brand-800 text-xs py-1.5 hover:bg-brand-100">' + uic('spark', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(f.ai ? S.aiRedo : S.aiTag) + '</button>' : '')
        + (P ? P.pane(f, tr) : '') + '<div class="mx-uses text-[11px]"></div>'
        + (ed ? '<label class="block"><span class="text-[11px] text-ink-500">' + esc(S.tags) + '</span><input class="mx-tags input !mt-1 !py-1 text-[13px]" dir="auto" value="' + esc(f.tags) + '"></label><p class="mx-tmsg text-[11px]" role="status"></p>' : '')
        + '<div class="grid grid-cols-2 gap-1.5">' + (f.kind === 'image' || f.kind === 'video' ? '<button type="button" data-cmd="open" class="btn-ghost !py-1 text-xs">' + esc(S.view) + '</button>' : '') + (tr && M.canEdit ? '<button type="button" data-cmd="restore" class="btn-primary !py-1 text-xs">' + esc(S.restore) + '</button>' + (bossAll ? '<button type="button" data-cmd="purge" class="btn-ghost !py-1 text-xs text-red-600">' + esc(S.purge) + '</button>' : '') : '') + (f.kind === 'image' && ed ? '<button type="button" data-cmd="crop" class="btn-ghost !py-1 text-xs">' + uic('scissors', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(S.crop) + '</button><button type="button" data-cmd="edit" class="btn-ghost !py-1 text-xs">' + uic('palette', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(S.edit) + '</button>' : '') + '<a class="btn-ghost !py-1 text-xs" href="' + esc(f.url) + '&dl=1">' + esc(S.download) + '</a>' + ((f.kind === 'image' || f.kind === 'video') && ed ? '<button type="button" data-cmd="link" class="btn-ghost !py-1 text-xs">' + esc(S.copyLink) + '</button>' : '') + '</div></div>';
      if (P) P.paneOn(p); if (!tr) loadUses(f); // تبقى ظاهرة بعد أي تحديث للقائمة
    }
    function loadUses(f) {
      var box = win.querySelector('.mx-uses'); if (!box) return;
      var paint = function (u) { box.innerHTML = '<div class="text-ink-500 mb-1">' + esc(S.usedIn) + '</div>' + (u.length ? '<ul class="space-y-0.5">' + u.slice(0, 8).map(function (x) { return '<li class="flex gap-2"><span class="text-ink-800">' + esc(x.what) + '</span><span class="flex-1 truncate text-ink-400" dir="auto">' + esc(x.ref) + '</span><span class="text-ink-400">' + esc(when(x.ts, true)) + '</span></li>'; }).join('') + '</ul>' : '<p class="text-ink-400">' + esc(S.notUsed) + '</p>'); };
      if (usesCache[f.id]) return paint(usesCache[f.id]);
      fetch(M.page + '&ajax=uses&id=' + f.id, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { usesCache[f.id] = j.uses || []; var c0 = selFiles(); if (c0.length === 1 && c0[0].id === f.id) { box = win.querySelector('.mx-uses'); if (box) paint(usesCache[f.id]); } }).catch(function () {});
    }
    function odTile() { // يظهر OneDrive مع الفولدرات في الصفحة الأولى للمكتبة
      var el = $('.mx-items'), g = el.firstElementChild; if (!M.od || !M.canEdit || st.loc.t !== 'all' || st.q || st.view === 'list' || !g || !st.all.length && !Object.keys(st.folders).length) return;
      var big = st.view === 'big', z = st.zoom || 1, d = document.createElement('button'), l = g.querySelectorAll('[data-k^="d"]'), last = l[l.length - 1]; d.type = 'button'; d.dataset.go = 'od'; d.style.width = Math.round((big ? 160 : 112) * z) + 'px'; d.className = 'rounded-lg p-1.5 flex flex-col items-center text-center hover:bg-ink-100/70';
      d.innerHTML = '<span class="mx-odt w-full grid place-items-center" style="height:' + Math.round((big ? 128 : 80) * z) + 'px">' + uic('cloud', big ? 'w-20 h-20' : 'w-12 h-12') + '</span><span class="mt-1 w-full text-[12px] leading-4 text-ink-800">OneDrive</span>';
      if (last) last.after(d); else g.prepend(d);
    }
    function status() {
      var list = current(), fs = selFiles();
      var dirsN = list.filter(function (x) { return x.dir; }).length;
      if (st.loc.t === 'od') { $('.mx-sb').innerHTML = '<span class="truncate">' + esc(M.od.note) + '</span>'; return; }
      $('.mx-sb').innerHTML = '<span>' + esc(cnt(dirsN + (st.total || 0), 'nI')) + (st.all.length < (st.total || 0) ? ' <span class="text-ink-400">(' + esc(fmt(S.loadedN, st.all.length)) + ')</span>' : '') + '</span>' + (st.sel.length ? '<span>' + esc(fmt(S.selected, cntKeys(st.sel))) + (fs.length ? ' · <bdi dir="ltr">' + size(selSize(fs)) + '</bdi>' : '') + '</span>' + (st.offer ? '<button type="button" data-cmd="allres" class="mx-allr">' + esc(fmt(S.selAllN, (st.total || 0) + dirsN)) + '</button>' : '') : '') + (st.clip ? '<span class="text-brand-700 truncate min-w-0">' + uic(st.clip.copy ? 'copy' : 'scissors', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(fmt(st.clip.copy ? S.copiedN : S.cutN, cntKeys(st.clip.keys))) + '</span>' : '') + '<span class="ms-auto ' + (st.loc.t === 'trash' ? '' : 'hidden lg:inline') + ' truncate">' + esc(st.loc.t === 'trash' ? S.trashNote : S.kbdHint) + '</span>'
        + (st.loc.t === 'trash' && (st.counts || {}).trash && M.canEdit && M.canPurge !== false ? '<button type="button" data-cmd="emptytrash" class="text-red-600 hover:underline">' + esc(S.emptyTrash) + '</button>' : '')
        + (st.view !== 'list' ? '<label class="hidden sm:flex items-center gap-1.5" title="' + esc(S.zoomT) + '">' + uic('search', 'w-4 h-4') + '<input type="range" aria-label="' + esc(S.zoomT) + '" class="mx-zoom w-20 accent-brand-600" min="0.7" max="2" step="0.05" value="' + (st.zoom || 1) + '"></label>' : '');
    }
    function foot() {
      var ft = $('.mx-foot'); if (!ft) return; var fs = selFiles().filter(function (f) { return okKind(f.kind); });
      ft.innerHTML = '<span class="text-ink-500 text-xs">' + esc(S.fileName) + '</span><div class="flex-1 min-w-[10rem] h-8 rounded-lg border border-ink-200 px-2 flex items-center truncate text-ink-800">' + esc(fs.map(function (f) { return f.name; }).join('، ')) + '</div>'
        + '<span class="text-[11px] text-ink-400">' + esc(anyOk ? S.allTypes : accept.map(function (a) { return { image: S.images, video: S.videos, audio: S.audio, doc: S.docs }[a] || a; }).join(' + ')) + '</span>'
        + '<button type="button" data-cmd="cancel" class="btn-ghost">' + esc(S.cancel) + '</button><button type="button" data-cmd="choose" class="btn-primary"' + (fs.length ? '' : ' disabled') + '>' + esc(S.choose) + '</button>';
    }
    function paintSel() { // تحديث ألوان التحديد من غير ما نعيد رسم العناصر (عشان الدبل كليك يفضل شغال)
      var list = st.view === 'list';
      var son = {}; st.sel.forEach(function (k) { son[k] = 1; });
      [].forEach.call(win.querySelectorAll('.mx-items [data-k]'), function (n) { var on = !!son[n.dataset.k], fo = st.focus === n.dataset.k; n.setAttribute('aria-selected', on);
        n.classList.toggle('bg-brand-100/80', on); n.classList.toggle(list ? 'hover:bg-ink-50' : 'hover:bg-ink-100/70', !on);
        if (!list) { n.classList.toggle('ring-1', on); n.classList.toggle('ring-brand-300', on); var nm = n.querySelector('.mx-nm'); if (nm) { nm.classList.toggle('text-brand-900', on); nm.classList.toggle('text-ink-800', !on); } }
        n.classList.toggle('outline', fo); n.classList.toggle('outline-1', fo); n.classList.toggle('outline-brand-400', fo);
        var tk = n.querySelector('.mx-tick'); if (tk) { tk.textContent = on ? '✓' : ''; tk.classList.toggle('bg-brand-600', on); tk.classList.toggle('border-brand-600', on); tk.classList.toggle('text-white', on); tk.classList.toggle('bg-white/90', !on); tk.classList.toggle('border-ink-300', !on); } });
      var it0 = $('.mx-items'), fo0 = st.focus && document.getElementById(iid(st.focus)); if (fo0) it0.setAttribute('aria-activedescendant', fo0.id); else it0.removeAttribute('aria-activedescendant');
    }
    function refreshSel() { if (st.offer && st.sel.length !== st.offer) st.offer = 0; paintSel(); pane(); status(); foot(); mobBar(); }
    // الموبايل: شريط أوامر تحت لما تحدد ملفات (اللوحة الجانبية والكليك اليمين مش متاحين على اللمس)
    var bar = null;
    function mobBar() {
      if (!st.sel.length || innerWidth >= 1024 || !win.isConnected) { if (bar) bar.remove(); bar = null; win.classList.remove('mx-barred'); return; }
      win.classList.add('mx-barred'); if (!bar) { bar = document.createElement('div'); bar.className = 'mx-mb fixed bottom-3 inset-x-3 z-[60] flex items-center gap-1 rounded-2xl bg-ink-900 text-ink-50 p-2 shadow-2xl'; if (opt.picker) bar.style.bottom = '8px'; layer().appendChild(bar);
        bar.addEventListener('click', function (e) { var b = e.target.closest('[data-mb]'); if (!b) return; var c = b.dataset.mb, ks = st.sel.slice();
          if (c === 'x') { st.sel = []; return refreshSel(); } if (c === 'det') return run('details'); if (c === 'more') return run('more'); if (c === 'allres') return selectAllRes(); if (c === 'ren') return renameKey(ks[0]); if (c === 'mv') return moveDialog(ks); if (c === 'zip') return zip(ks); if (c === 'res') return restore(ks); if (c === 'del') return del(ks); }); }
      var tr = st.loc.t === 'trash', one = st.sel.length === 1, b = function (c, l, cls) { return '<button type="button" data-mb="' + c + '" class="shrink-0 min-h-[40px] px-3 rounded-xl text-sm ' + (cls || 'hover:bg-white/10') + '">' + esc(l) + '</button>'; };
      bar.innerHTML = (st.offer ? '<button type="button" data-mb="allres" class="mx-allb">' + esc(fmt(S.selAllN, (st.total || 0) + current().filter(function (x) { return x.dir; }).length)) + '</button>' : '') + '<span class="shrink-0 px-2 text-xs opacity-80">' + st.sel.length + '</span>'
        + (tr ? (M.canEdit ? b('res', S.restore) : '') + (M.canPurge === false || !M.canEdit ? '' : b('del', S.purge, 'text-red-300 hover:bg-red-500/20 ms-auto'))
              : (M.canEdit ? b('mv', S.mMove) : one && st.sel[0][0] === 'f' ? b('det', S.details) : '') + b('zip', S.download) + (M.canEdit ? b('del', S.mDel, 'text-red-300 hover:bg-red-500/20') : '') + b('more', S.more))
        + '<button type="button" data-mb="x" class="shrink-0 w-10 h-10 rounded-xl hover:bg-white/10" aria-label="' + esc(S.closeL) + '">✕</button>'; }
    var onSize = function () { if (!win.isConnected) return off(); mobBar(); }; addEventListener('resize', onSize);

    // القفل: ملف أو مجلد ثابت في مكانه، ومجلدات المنصة ثابتة دائمًا وما بداخلها حر
    function sysDir(p) { return p.indexOf('/') < 0 && !!(S.auto && S.auto[p]); }
    function inLock(p) { return (st.locks || []).some(function (x) { return p === x || p.indexOf(x + '/') === 0; }); }
    function lockOf(k) { if (k[0] === 'd') { var p = k.slice(1); return sysDir(p) ? 'sys' : inLock(p) ? 'on' : ''; } var f = itemOf(k).f; return f && (f.lock || inLock(f.folder || '')) ? 'on' : ''; }
    function lockIc(k, cls) { var l = st.loc.t === 'trash' ? '' : lockOf(k); return l ? '<span class="mx-lk ' + cls + '" title="' + esc(l === 'sys' ? S.sysT : S.lockedT) + '" role="img" aria-label="' + esc(l === 'sys' ? S.sysT : S.lockedT) + '">' + uic('lock', 'w-3.5 h-3.5') + '</span>' : ''; }
    // ما هو مقفل يُستبعد من النقل والحذف، ويُقال ذلك
    function movable(keys) { var ok = keys.filter(function (k) { return !lockOf(k); }), n = keys.length - ok.length; if (n) toast(ok.length ? fmt(S.lockSkip, n) : keys.length === 1 && lockOf(keys[0]) === 'sys' ? S.sysT : S.lockAll, ok.length ? 'ok' : 'err'); return ok; }
    function setLock(keys, on) { var ds = dirsOf(keys).filter(function (d) { return !sysDir(d); }), ids = idsOf(keys); if (!ds.length && !ids.length) return toast(S.sysT, 'err');
      (on && P ? P.why(cntKeys(keys)) : Promise.resolve('')).then(function (why) { if (why == null) return; post({ action: 'lock', why: why, on: on ? 1 : '', 'ids[]': ids, dirs: JSON.stringify(ds) }).then(function (j) { if (j.ok) toast(fmt(on ? S.lockOk : S.unlockOk, cntKeys(ids.map(function (i) { return 'f' + i; }).concat(ds.map(function (d) { return 'd' + d; })))), 'ok'); metaAt = 0; load(); foc(); }); }); }
    function copyTo(keys, folder) { var ids = idsOf(keys), ds = dirsOf(keys); if (!ids.length && !ds.length) return;
      if (ds.some(function (d) { return folder === d || folder.indexOf(d + '/') === 0; })) return toast(S.intoSelf, 'err');
      post({ action: 'copy', 'ids[]': ids, dirs: JSON.stringify(ds), folder: folder }).then(function (j) { if (!j.ok) return; var got = (j.ids || []).slice(), nd = (j.dirs || []).slice(), here = st.loc.t === 'folder' ? st.loc.f : '';
        metaAt = 0; load().then(function () { if (['folder', 'all'].indexOf(st.loc.t) >= 0 && here === folder) { var have = {}; current().forEach(function (x) { have[x.key] = 1; }); st.sel = got.map(function (i) { return 'f' + i; }).concat(nd.map(function (d) { return 'd' + d; })).filter(function (k) { return have[k]; }); st.focus = st.sel[0] || null; refreshSel(); } foc(); });
        undoToast(fmt(S.pastedN, cntKeys(keys)), function () { (got.length ? postIds('delete', got) : Promise.resolve({ ok: true })).then(function back(r) { var d = nd.shift(); return d && r.ok ? post({ action: 'folder_delete', folder: d }).then(back) : r; }).then(function (r) { if (r.ok) toast(S.undone, 'ok'); load(); }); }); }); }
    function clipSet(keys, copy) { st.clip = { keys: keys.slice(), src: {}, copy: !!copy }; selFiles().forEach(function (f) { st.clip.src[f.id] = f.folder; }); items(); paintSel(); status(); toast(fmt(copy ? S.copiedN : S.cutN, cntKeys(keys)), 'ok');
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(keys.map(function (k) { var it = itemOf(k); return it.dir ? it.path : it.f ? it.f.name : ''; }).filter(Boolean).join('\n')).catch(function () {}); }
    function clipPaste(folder) { var c = st.clip; if (!c) return; if (c.copy) return copyTo(c.keys, folder); moveTo(c.keys, folder, c.src).then(function (ok) { if (ok && st.clip === c) { st.clip = null; items(); paintSel(); status(); } }); }
    function undoLast() { var u = undos[undos.length - 1]; if (!u) return toast(S.noUndo, 'ok'); u(); }
    // خصائص: ملف أو مجلد أو عدة عناصر، ومعها حجم ما بداخل المجلدات
    function propsDlg(keys) {
      var here = !keys.length, ds = here ? (st.loc.t === 'folder' && st.loc.f ? [st.loc.f] : []) : dirsOf(keys), ids = idsOf(keys), one = keys.length === 1 && ids.length ? itemOf(keys[0]).f : null, d1 = ds.length === 1 && !ids.length ? ds[0] : '';
      if (here && !ds.length) { ds = Object.keys(st.folders).filter(function (f) { return f && f.indexOf('/') < 0; }); ids = st.loc.t === 'all' ? st.all.map(function (f) { return f.id; }) : []; }
      post({ action: 'props', 'ids[]': ids, dirs: JSON.stringify(ds) }).then(function (j) { if (!j.ok || !win.isConnected) return;
        var d = document.createElement('dialog'); d.className = 'wsx-dlg mx-pr'; var row = function (k, v) { return v ? '<dt>' + esc(k) + '</dt><dd>' + v + '</dd>' : ''; }, k0 = one ? keys[0] : d1 ? 'd' + d1 : '', lk = k0 ? lockOf(k0) : '';
        var kinds = [['image', 'nP']].map(function (x) { return j.kinds[x[0]] ? cnt(j.kinds[x[0]], x[1]) : ''; }).filter(Boolean).join('');
        d.innerHTML = '<div class="mx-prh"><span class="mx-pri">' + (one ? thumb(one) : IC.folder) + '</span><b>' + bdi(one ? one.name : d1 ? fname(d1) : here ? S.title : fmt(S.selected, cntKeys(keys))) + '</b><button type="button" class="x" aria-label="' + esc(S.closeL) + '">✕</button></div><dl>'
          + row(S.type, esc(one ? typeName(one) : d1 ? S.folderT : '')) + row(S.where, k0 ? bdi(one ? (one.folder ? fpath(one.folder) : S.title) : d1.indexOf('/') >= 0 ? fpath(d1.slice(0, d1.lastIndexOf('/'))) : S.title) : '') + (one ? '' : row(S.contains, esc(both(cnt(j.n, 'nF'), j.sub ? cnt(j.sub, 'nD') : '')) + (kinds ? ' · ' + esc(kinds) : ''))) + row(S.size, '<bdi dir="ltr">' + size(j.size) + '</bdi>') + (one && one.w ? row(S.dims, '<bdi dir="ltr">' + one.w + ' × ' + one.h + '</bdi>' + (ratioOf(one) ? ' (' + ratioOf(one) + ')' : '')) : '')
          + row(one ? S.date : S.range, j.from ? esc(one || j.from === j.to ? when(j.from) : when(j.from, true) + ' - ' + when(j.to, true)) : '') + (one && one.by && (st.people || {})[one.by] ? row(S.upBy, bdi(st.people[one.by])) : '') + (k0 ? row(S.state, esc(lk === 'sys' ? S.sysT : lk ? S.stLock : S.free0)) : '') + '</dl>';
        d.querySelector('.x').onclick = function () { d.close(); }; d.addEventListener('close', function () { d.remove(); foc(); }); (win.closest('dialog') || document.body).appendChild(d); d.showModal(); }); }
    function itemOf(k) { if (k[0] === 'd') return { dir: true, path: k.slice(1) }; var id = +k.slice(1); return { f: st.all.filter(function (f) { return f.id === id; })[0] }; }
    function openKey(k) { if (st.loc.t === 'trash') { var tf = st.all.filter(function (f) { return 'f' + f.id === k; })[0]; if (tf && (tf.kind === 'image' || tf.kind === 'video')) lightbox(tf.id); return; } var it = itemOf(k); if (it.dir) return go({ t: 'folder', f: it.path }); if (!it.f) return; if (opt.picker) { if (okKind(it.f.kind)) { st.sel = [k]; finish(); } else toast(S.notAllowed, 'err'); return; } if (it.f.kind === 'image' || it.f.kind === 'video') lightbox(it.f.id); else window.open(it.f.url, '_blank'); }
    function renameKey(k) {
      var node = win.querySelector('[data-k="' + CSS.escape(k) + '"] .mx-nm'), it = itemOf(k); if (!M.canEdit) return; if (!movable([k]).length) return;
      if (!node) { if (!it.dir) return; return askText(S.rename, it.path.split('/').pop(), S.rename).then(function (v) { v = (v || '').replace(/\//g, '').trim(); if (v && v !== it.path.split('/').pop()) renameDir(it.path, v); }); }
      var old = it.dir ? it.path.split('/').pop() : it.f.name, inp = document.createElement('input'); inp.value = old; inp.setAttribute('aria-label', S.rename); inp.maxLength = it.dir ? 80 : 250; inp.className = 'w-full rounded border border-brand-400 px-1 py-0.5 text-[12px] text-center bg-white text-ink-900';
      node.replaceWith(inp); st.edit = true; inp.focus(); var dot = old.lastIndexOf('.'); inp.setSelectionRange(0, !it.dir && dot > 0 ? dot : old.length);
      var done = false, commit = function (ok) { if (done) return; done = true; st.edit = false; var v = inp.value.trim(); if (!ok || !v || v === old) { items(); paintSel(); foc(); return; }
        if (it.dir) renameDir(it.path, v);
        else post({ action: 'rename', id: it.f.id, name: v }).then(function (j) { load(); foc(); if (j.ok) undoToast(S.renamed, function () { post({ action: 'rename', id: it.f.id, name: old }).then(function (u) { if (u.ok) toast(S.undone, 'ok'); load(); }); }); }); };
      inp.addEventListener('keydown', function (e) { e.stopPropagation(); if (e.key === 'Enter') commit(true); if (e.key === 'Escape') commit(false); }); inp.addEventListener('blur', function () { commit(true); }); inp.addEventListener('mousedown', function (e) { e.stopPropagation(); });
    }
    function renameDir(path, v) { var parent = path.indexOf('/') >= 0 ? path.slice(0, path.lastIndexOf('/')) + '/' : '';
      post({ action: 'folder_rename', from: path, to: parent + v.replace(/\//g, '') }).then(function (j) { if (j.ok) { if (st.loc.t === 'folder' && (st.loc.f === path || st.loc.f.indexOf(path + '/') === 0)) st.loc = { t: 'folder', f: j.folder + st.loc.f.slice(path.length) }; st.sel = ['d' + j.folder]; st.focus = st.sel[0]; undoToast(S.renamed, function () { post({ action: 'folder_rename', from: j.folder, to: path }).then(function (u) { if (u.ok) { if (st.loc.t === 'folder' && st.loc.f.indexOf(j.folder) === 0) st.loc = { t: 'folder', f: path + st.loc.f.slice(j.folder.length) }; toast(S.undone, 'ok'); } load(); }); }); } metaAt = 0; load(); foc(); }); }
    // توست فيه زرار تراجع، وCtrl+Z يعيد آخر عملية ولو اختفى
    var undos = [];
    function undoToast(msg, undo) {
      [].forEach.call(document.querySelectorAll('.mx-undo'), function (o) { o.remove(); }); var t = document.createElement('div'); t.className = 'mx-undo fixed bottom-5 start-1/2 -translate-x-1/2 rtl:translate-x-1/2 z-[96] flex items-center gap-4 rounded-xl bg-ink-900 text-[#fff] text-sm px-4 py-3 shadow-xl'; if (bar) t.style.bottom = '6.5rem';
      t.setAttribute('role', 'status'); t.innerHTML = '<span></span><button type="button" class="font-semibold text-brand-300 hover:text-[#fff]">' + esc(S.undo) + '</button>'; t.firstChild.textContent = msg;
      var gone = false, kill = function () { if (!gone) { gone = true; t.remove(); } }; var once = function () { var i = undos.indexOf(once); if (i < 0) return; undos.splice(i, 1); kill(); undo(); }; undos.push(once); if (undos.length > 20) undos.shift(); t.querySelector('button').onclick = once; layer().appendChild(t); setTimeout(kill, 8000);
    }
    function askText(title, val, okL, ph) {
      return new Promise(function (res) {
        var d = document.createElement('dialog'); d.className = 'w-[min(380px,92vw)] p-0 rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl backdrop:bg-ink-900/40';
        d.innerHTML = '<form method="dialog" class="p-5 space-y-3"><b class="block text-sm">' + esc(title) + '</b><input aria-label="' + esc(title) + '" class="input !mt-0 text-sm" maxlength="' + (ph ? 200 : 80) + '" placeholder="' + esc(ph || '') + '" value="' + esc(val || '') + '"><div class="flex justify-end gap-2"><button type="button" class="c btn-ghost !text-sm">' + esc(S.cancel) + '</button><button class="btn-primary !text-sm">' + esc(okL || S.create) + '</button></div></form>';
        var out = null; layer().appendChild(d); var inp = d.querySelector('input');
        d.querySelector('form').addEventListener('submit', function () { out = inp.value.trim(); }); d.querySelector('.c').onclick = function () { d.close(); };
        d.addEventListener('close', function () { d.remove(); res(out); }); d.showModal(); inp.focus(); inp.select();
      });
    }
    function ask(m, d) { return window.fxAsk ? fxAsk(m, { danger: d !== false }) : Promise.resolve(confirm(m)); }
    function del(keys, hard) { /* ملف مستخدم في منشور أو إعلان: ننبّه قبل حذفه */
      if (!(st.loc.t === 'trash' || hard)) keys = movable(keys); if (!keys.length) return; post({ action: 'used', list: idsOf(keys).join(','), dirs: JSON.stringify(dirsOf(keys)) }).catch(function () { return {}; }).then(function (j) { var n = (j && j.ok && j.n) || 0, lk = (j && j.links) || 0; if (!n) return del1(keys, hard, lk); ask(fmt(S.usedQ, n, (j.in || []).join(' · ')) + ' ' + (st.loc.t === 'trash' || hard ? S.usedH : S.usedS)).then(function (ok) { if (ok) del1(keys, hard, lk); }); }); }
    function del1(keys, hard, lk) {
      var files = keys.filter(function (k) { return k[0] === 'f'; }).map(function (k) { return +k.slice(1); }), dirs = keys.filter(function (k) { return k[0] === 'd'; }).map(function (k) { return k.slice(1); });
      if (!files.length && !dirs.length) return;
      if (st.loc.t === 'trash' || hard) { if (!files.length) return; var pubN = st.all.filter(function (f) { return files.indexOf(f.id) >= 0 && f.public; }).length; return ask(fmt(S.purgeQ, cnt(files.length, 'nF')) + (pubN ? ' ' + S.pubKeep : '')).then(function (ok) { if (ok) postIds('purge', files).then(function () { st.sel = []; load(); }); }); }
      (dirs.length ? ask(fmt(S.delMixed, cntKeys(keys)) + (lk ? ' ' + fmt(S.delLinks, cnt(lk, 'nL')) : '')) : Promise.resolve(true)).then(function (ok) { if (!ok) return;
        // المجلدات واحدًا بعد الآخر (الأعمق أولًا)، ثم الملفات
        var ds = dirs.slice().sort(function (a, b) { return b.split('/').length - a.split('/').length; }), bad = false, und = [], dn = 0;
        (function next() { var d1 = ds.shift(); return d1 != null ? post({ action: 'folder_delete', folder: d1 }).then(function (j) { if (!j.ok) bad = true; else { dn++; if (j.undo) und.unshift(j.undo); } return next(); }) : Promise.resolve(); })().then(function () { return files.length ? postIds('delete', files) : { ok: true, n: 0 }; }).then(function (r) {
          if (r.ok && !bad) st.sel = []; load(); foc(); if (!r.n && !dn) return; var m = [dn ? (dn === 1 ? fmt(S.dirGone, fname(dirs[0])) : fmt(S.dirsGone, cnt(dn, 'nD'))) : '', r.n ? fmt(S.trashed, cnt(r.n, 'nF')) : ''].filter(Boolean).join(' · ');
          undoToast(m, function () { (r.n ? postIds('restore', files) : Promise.resolve({ ok: true })).then(function (j) { var good = j.ok; return (function back() { var t = und.shift(); return t ? post({ action: 'folder_undo', tok: t }).then(function (u) { if (!u.ok) good = false; return back(); }) : Promise.resolve(good); })(); }).then(function (g) { if (g) toast(S.undone, 'ok'); load(); }); }); }); });
    }
    function idsOf(keys) { return keys.filter(function (k) { return k[0] === 'f'; }).map(function (k) { return +k.slice(1); }); }
    function dirsOf(keys) { return keys.filter(function (k) { return k[0] === 'd'; }).map(function (k) { return k.slice(1); }); }
    function restore(keys) { var ids = idsOf(keys); if (ids.length) postIds('restore', ids).then(function (j) { if (j.ok) { toast(S.restored, 'ok'); st.sel = []; } load(); }); }
    function star() { var fs = selFiles(), on = !fs.every(function (f) { return f.star; }); if (fs.length) postIds('star', idsOf(st.sel), { on: on ? 1 : '' }).then(load); }
    // الفحص أولًا فيظهر سبب التعذر هنا، ثم التحميل بنموذج (التحديد الكبير لا يتسع له الرابط)
    var zipping = false;
    function zip(keys) { var ids = idsOf(keys), dirs = dirsOf(keys); if (zipping || (!ids.length && !dirs.length)) return; zipping = true; toast(S.zipWait, 'ok');
      var body = { zip: ids.join(','), dirs: JSON.stringify(dirs) }; post(Object.assign({ check: 1 }, body)).then(function (j) { zipping = false; if (!j.ok) return; var f = document.createElement('form'); f.method = 'post'; f.action = M.post; f.setAttribute('data-no-ajax', ''); f.style.display = 'none'; body._csrf = M.csrf; Object.keys(body).forEach(function (k) { var h = document.createElement('input'); h.type = 'hidden'; h.name = k; h.value = body[k]; f.appendChild(h); }); document.body.appendChild(f); HTMLFormElement.prototype.submit.call(f); setTimeout(function () { f.remove(); }, 1000); }); }
    // نافذة "نقل إلى" بشجرة الفولدرات
    function moveDialog(keys) {
      keys = movable(keys); var ids = keys.slice(), mvd = dirsOf(keys); if (!ids.length) return;
      var d = document.createElement('dialog'), chosen = st.loc.t === 'folder' ? st.loc.f : ''; d.className = 'wsx-dlg';
      var paths = Object.keys(st.folders).filter(Boolean).sort(function (a, b) { return a.localeCompare(b); }), all = {}; paths.forEach(function (p2) { var acc = ''; p2.split('/').forEach(function (x) { acc = acc ? acc + '/' + x : x; all[acc] = 1; }); });
      var draw2 = function () { d.querySelector('.tr').innerHTML = [''].concat(Object.keys(all).filter(function (f) { return !mvd.some(function (x) { return f === x || f.indexOf(x + '/') === 0; }); }).sort(function (a, b) { return a.localeCompare(b); })).map(function (f) { var lvl = f ? f.split('/').length - 1 : 0, on = f === chosen; return '<button type="button" aria-pressed="' + on + '" data-to="' + esc(f) + '" class="w-full flex items-center gap-2 py-1.5 rounded-md text-start text-[13px] ' + (on ? 'bg-brand-100 text-brand-900 font-medium' : 'hover:bg-ink-50') + '" style="padding-inline:' + (8 + lvl * 16) + 'px 8px">' + uic('folder', 'w-4 h-4 shrink-0') + '<span class="truncate">' + bdi(f ? fname(f) : S.noFolder) + '</span>' + '</button>'; }).join(''); };
      d.setAttribute('aria-labelledby', 'mv-h'); d.innerHTML = '<div class="p-6 space-y-4"><h2 id="mv-h" class="font-bold text-lg text-ink-900">' + esc(fmt(S.moveN, cntKeys(ids))) + '</h2><div class="tr p-2 overflow-y-auto rounded-xl border border-ink-200" style="max-height:min(20rem,45vh)"></div><div class="flex flex-wrap items-center gap-2 pt-1"><button type="button" class="nf btn-ghost">+ ' + esc(S.newFolder) + '</button><div class="flex gap-2" style="margin-inline-start:auto"><button type="button" class="cn btn-ghost">' + esc(S.cancel) + '</button><button type="button" class="go btn-primary">' + esc(S.moveHere) + '</button></div></div></div>';
      document.body.appendChild(d); draw2(); d.addEventListener('close', function () { d.remove(); foc(); }); d.showModal();
      d.querySelector('.tr').onclick = function (e) { var b = e.target.closest('[data-to]'); if (b) { chosen = b.dataset.to; draw2(); } };
      d.querySelector('.tr').ondblclick = function (e) { if (e.target.closest('[data-to]')) d.querySelector('.go').click(); };
      d.querySelector('.nf').onclick = function () { askText(S.folderNew).then(function (n) { if (!n) return; var f = (chosen ? chosen + '/' : '') + n.replace(/\//g, ''); post({ action: 'folder', name: f }).then(function (j) { if (j.ok) { all[j.folder] = 1; st.folders[j.folder] = st.folders[j.folder] || 0; chosen = j.folder; draw2(); } }); }); };
      d.querySelector('.cn').onclick = function () { d.close(); }; d.querySelector('.go').onclick = function () { d.close(); moveTo(ids, chosen); };
    }
    // نقل ملفات ومجلدات معًا. يعيد true عند النجاح الكامل
    function moveTo(keys, folder, src) { // src: مكان كل ملف وقت القص
      keys = movable(keys); if (!keys.length) return Promise.resolve(false);
      var ids = idsOf(keys), dirs = dirsOf(keys).filter(function (d) { return d !== folder && (d.indexOf('/') >= 0 ? d.slice(0, d.lastIndexOf('/')) : '') !== folder; });
      if (dirsOf(keys).some(function (d) { return folder === d || folder.indexOf(d + '/') === 0; })) { toast(S.intoSelf, 'err'); return Promise.resolve(false); }
      if (!ids.length && !dirs.length) return Promise.resolve(false);
      var from = {}, undo = [], nd = 0; if (src) ids.forEach(function (i) { if (src[i] != null && src[i] !== folder) (from[src[i]] = from[src[i]] || []).push(i); }); else st.all.forEach(function (f) { if (ids.indexOf(f.id) >= 0 && f.folder !== folder) (from[f.folder] = from[f.folder] || []).push(f.id); }); if (!src && ids.length > st.all.length && st.loc.t === 'folder' && !st.q) { from = {}; from[st.loc.f] = ids.slice(); } var was = {}, known = Object.keys(from).reduce(function (a, k) { return a + from[k].length; }, 0);
      var n = 0, bad = false; return (ids.length ? postIds('move', ids, { folder: folder }) : Promise.resolve({ ok: true, n: 0 })).then(function (j) { n += j.n || 0; was = j.was || {}; if (!j.ok) bad = true;
        return (function next() { if (!dirs.length) return Promise.resolve(); var d = dirs.shift(); return post({ action: 'folder_rename', from: d, to: (folder ? folder + '/' : '') + d.split('/').pop() }).then(function (r) { if (r.ok) { n++; nd++; undo.push([r.folder, d]); } else bad = true; return next(); }); })();
      }).then(function () { if (!bad) st.sel = []; load(); if (n) { var msg = fmt(S.movedN, both(n - nd ? cnt(n - nd, 'nF') : '', nd ? cnt(nd, 'nD') : '')); if (bad || (!nd && known < ids.length)) toast(msg, 'ok'); else undoToast(msg, function () { moveBack(from, was, undo); }); } return !bad; }); }
    // كل ملف إلى مجلده السابق وباسمه السابق، وكل مجلد إلى مكانه
    function moveBack(from, was, dirs) { var ks = Object.keys(from), rn = Object.keys(was), good = true;
      (function f1() { var k = ks.shift(); return k == null ? Promise.resolve() : postIds('move', from[k], { folder: k }).then(function (j) { if (!j.ok) good = false; return f1(); }); })()
        .then(function f2() { var i = rn.shift(); return i == null ? null : post({ action: 'rename', id: i, name: was[i] }).then(function (j) { if (!j.ok) good = false; return f2(); }); })
        .then(function f3() { var d = dirs.pop(); return d == null ? null : post({ action: 'folder_rename', from: d[0], to: d[1] }).then(function (j) { if (!j.ok) good = false; return f3(); }); })
        .then(function () { if (good) toast(S.undone, 'ok'); load(); }); }
    function newFolder() {
      if (st.edit) return; if (['folder', 'all'].indexOf(st.loc.t) < 0 || st.q) { st.q = ''; var qn = $('.mx-q'); if (qn) qn.value = ''; return go(['folder', 'all'].indexOf(st.loc.t) < 0 ? { t: 'all', f: '' } : st.loc, ['folder', 'all'].indexOf(st.loc.t) >= 0).then(newFolder); }
      var base = st.loc.t === 'folder' ? st.loc.f : '', host2 = win.querySelector('.mx-items'), names = Object.keys(subfolders(base)), nm = S.newFolderName, k = 2; while (names.indexOf(nm) >= 0) nm = S.newFolderName + ' ' + k++;
      var tile = document.createElement('div'); tile.className = st.view === 'list' ? 'flex items-center gap-2 px-3 py-1.5 bg-brand-50 rounded' : 'inline-flex flex-col items-center gap-1 rounded-lg p-1.5 bg-brand-50 align-top m-0.5'; if (st.view !== 'list') tile.style.width = Math.round((st.view === 'big' ? 160 : 112) * (st.zoom || 1)) + 'px';
      tile.innerHTML = '<span class="' + (st.view === 'list' ? 'w-5 h-4' : 'w-14 h-12') + '">' + IC.folder + '</span><input maxlength="80" aria-label="' + esc(S.newFolder) + '" class="w-full rounded border border-brand-400 px-1 py-0.5 text-[12px] text-center bg-white text-ink-900">';
      st.edit = true; host2.insertBefore(tile, host2.firstChild); var inp = tile.querySelector('input'); inp.value = nm; inp.focus(); inp.select();
      var done = false, commit = function (ok) { if (done) return; done = true; st.edit = false; var v = inp.value.trim().replace(/\//g, ''); tile.remove(); if (!ok || !v) { items(); paintSel(); return foc(); }
        post({ action: 'folder', name: (base ? base + '/' : '') + v }).then(function (j) { if (j.ok) { st.folders[j.folder] = st.folders[j.folder] || 0; load().then(function () { st.sel = ['d' + j.folder]; st.focus = st.sel[0]; refreshSel(); foc(); }); } else { items(); paintSel(); foc(); } }); };
      inp.addEventListener('keydown', function (e) { e.stopPropagation(); if (e.key === 'Enter') commit(true); if (e.key === 'Escape') commit(false); }); inp.addEventListener('blur', function () { commit(true); }); inp.addEventListener('mousedown', function (e) { e.stopPropagation(); });
    }
    function copyLink(f) { toast(S.preparing, 'ok'); post({ action: 'public', id: f.id }).then(function (j) { var u = j.ok && j.urls[f.id]; if (!u) { if (j.ok) toast(S.publicErr, 'err'); return; } delete usesCache[f.id]; (navigator.clipboard ? navigator.clipboard.writeText(u) : Promise.reject()).then(function () { toast(S.copied7 || S.copied, 'ok'); }).catch(function () { var t = document.createElement('textarea'), h = document.querySelector('dialog[open]') || document.body; t.value = u; h.appendChild(t); t.select(); var ok = false; try { ok = document.execCommand('copy'); } catch (e) {} t.remove(); toast(ok ? S.copied7 || S.copied : u, ok ? 'ok' : 'err'); }); load(); }); }
    function selectAll() { // المعروض فورًا، ثم زر لتحديد كل النتائج من الخادم بلا تحميلها
      if (opt.picker && !opt.multiple) return; st.sel = current().map(function (x) { return x.key; }); st.far = null; st.offer = st.more && !opt.picker ? st.sel.length : 0; refreshSel();
    }
    function selectAllRes() { var my = reqId; getList(qs(0).replace('ajax=list', 'ajax=ids')).then(function (j) { if (my !== reqId) return; var d = current().filter(function (x) { return x.dir; }).map(function (x) { return x.key; }); st.sel = d.concat(j.ids.map(function (i) { return 'f' + i; })); st.far = { n: st.sel.length, size: j.size }; st.offer = 0; refreshSel(); if (j.more) toast(fmt(S.selCap, cnt(j.ids.length, 'nF')), 'ok'); }).catch(function () { toast(S.err, 'err'); }); }
    function upFolder() { if (st.loc.t !== 'folder') return; var f = st.loc.f; go(f.indexOf('/') >= 0 ? { t: 'folder', f: f.slice(0, f.lastIndexOf('/')) } : { t: 'all', f: '' }); }

    UPS.push(function () { return active > 0 || queue.length > 0; });
    var queue = [], active = 0, qbox = null, batch = { ok: 0, dup: 0, keys: [], imgs: [], root: false };
    function qPanel() {
      if (!qbox) { qbox = document.createElement('div'); qbox.className = 'mx-q-panel border-t border-ink-200 bg-white max-h-44 overflow-y-auto'; $('.mx-prog').appendChild(qbox); }
      return qbox;
    }
    function pump() { // ملفان معًا: التصغير ثم الرفع، فلا تُفتح عشرات الصور في الذاكرة دفعة واحدة
      while (active < 2 && queue.length) (function (job) {
        active++; var ended = false, q1 = function (c) { return job.row.querySelector(c); };
        var end = job.end = function (msg, okk) { if (ended) return; ended = true; active--; if (msg.indexOf(job.file.name + ': ') === 0) msg = msg.slice(job.file.name.length + 2); q1('.pc').textContent = msg; q1('.pc').title = msg; if (!okk) job.row.classList.add('mx-bad'); if (!okk) job.row.setAttribute('role', 'alert'); var bx = q1('.x'); if (bx) bx.remove(); job.row.classList.add(okk ? 'text-lime-700' : 'text-red-600'); setTimeout(function () { job.row.remove(); if (qbox && !qbox.children.length) { qbox.remove(); qbox = null; } }, okk ? 1500 : 12000); pump(); if (!active && !queue.length) finishBatch(); };
        shrink(job.file).then(function (file) {
          if (ended) return; if (isHeic(file)) { toast(fmt(S.heicErr, file.name), 'err'); return end(S.heicErr.replace('%s: ', ''), false); }
          if (file.size > M.max) { toast(fmt(S.tooBig, file.name, size(M.max)), 'err'); return end(fmt(S.tooBig, size(file.size), size(M.max)), false); }
          var fd = new FormData(); fd.append('_csrf', M.csrf); if (job.rep) { fd.append('action', 'replace'); fd.append('id', job.rep); fd.append('file', file, file.name); } else { fd.append('action', 'upload'); fd.append('folder', job.folder); fd.append('files[]', file, file.name); } if (store.get('orig', false)) fd.append('orig', '1');
          return /^video\//.test(file.type) ? shot(file).then(function (v) { if (v) { fd.append('vthumb', v.b, 'v.jpg'); fd.append('vw', v.w); fd.append('vh', v.h); } send(fd); }) : send(fd);
        });
        function send(fd) { if (ended) return;
          var x = job.x = new XMLHttpRequest(); x.open('POST', M.post); x.withCredentials = true;
          x.upload.onprogress = function (e) { if (e.lengthComputable) { var pc = Math.round(e.loaded / e.total * 100); q1('.bar').style.width = pc + '%'; q1('.pc').textContent = pc + '%'; } };
          x.onload = function () { var j = {}; try { j = JSON.parse(x.responseText); } catch (e) {} var it = (j.items || [])[0]; if (!it) return end((j.errors || [])[0] || j.error || S.err, false);
            if (job.rep) { batch.rep = it.same ? 'replSame' : 'replOk'; batch.keys.push('f' + it.id); return end('✓', true); }
            if (it.dup) { batch.dup++; if (it.back) toast(fmt(S.dupBack, it.name), 'ok'); else if (it.dupElse) toast(fmt(S.dupElse, it.name, it.folder || S.noFolder), 'err'); } else { batch.ok++; if (it.kind === 'image' && !it.ai) batch.imgs.push(it.id); if (job.root) batch.root = true; }
            if (okKind(it.kind)) batch.keys.push('f' + it.id); end(it.dup ? S.dupShort : '✓', true); };
          x.onerror = function () { end(S.err, false); }; x.onabort = function () { end(S.canceled, false); };
          x.send(fd);
        }
      })(queue.shift());
    }
    function finishBatch() { var b = batch; batch = { ok: 0, dup: 0, keys: [], imgs: [], root: false }; if (!win.isConnected) return;
      if (b.rep) { metaAt = 0; toast(S.x[b.rep], 'ok'); } else if (b.ok) toast(fmt(S.uploaded, cnt(b.ok, 'nF')) + (b.root ? ' · ' + S.upRoot : ''), 'ok'); else if (b.dup) toast(S.dupSkipped ? fmt(S.dupSkipped, b.dup) : S.dupShort, 'ok');
      if (b.keys.length) st.sel = opt.picker && !opt.multiple ? b.keys.slice(-1) : b.keys;
      load().then(function () { if (b.imgs.length && M.canAi && store.get('autoai', false)) aiTag(b.imgs); }); }
    // لقطة من الفيديو قبل رفعه: صورة مصغرة له في المكتبة. متصفح لا يقرأ الصيغة يرفع بلا لقطة بعد 4 ثوانٍ
    function shot(f) { return new Promise(function (res) { var v = document.createElement('video'), u = URL.createObjectURL(f), dn = false, end = function (r) { if (dn) return; dn = true; clearTimeout(tm); v.removeAttribute('src'); v.load(); URL.revokeObjectURL(u); res(r); }, tm = setTimeout(function () { end(null); }, 4000);
      v.muted = true; v.playsInline = true; v.preload = 'auto'; v.onerror = function () { end(null); }; v.onloadeddata = function () { v.currentTime = Math.min(1, (v.duration || 0) / 2) || 0.01; };
      v.onseeked = function () { var w = v.videoWidth, h = v.videoHeight, k = Math.min(1, 480 / Math.max(w, h, 1)), c = document.createElement('canvas'); if (!w || !h) return end(null); c.width = Math.max(1, Math.round(w * k)); c.height = Math.max(1, Math.round(h * k)); try { c.getContext('2d').drawImage(v, 0, 0, c.width, c.height); c.toBlob(function (b) { end(b ? { b: b, w: w, h: h } : null); }, 'image/jpeg', 0.8); } catch (e) { end(null); } }; v.src = u; }); }
    function isHeic(f) { return /^image\/hei[cf]/i.test(f.type) || /\.hei[cf]$/i.test(f.name); }
    // صورة متحركة (WebP أو PNG): التصغير يحولها إلى لقطة ثابتة، فتُرفع كما هي
    function moving(f) { if (!/^image\/(webp|png)$/i.test(f.type) || !f.slice) return Promise.resolve(false); return f.slice(0, 4096).arrayBuffer().then(function (b) { var a = new Uint8Array(b), t = ''; for (var i = 0; i < a.length; i++) t += String.fromCharCode(a[i]); return /webp/i.test(f.type) ? t.substr(12, 4) === 'VP8X' && !!(a[20] & 2) : t.indexOf('acTL') >= 0; }).catch(function () { return false; }); }
    // تصغير الصور الكبيرة في المتصفح قبل الرفع: أقصى ضلع 2560px وجودة عالية (0.86)، ولو لسه أكبر من حد الخادم نقلل الجودة تدريجيًا
    function shrink(f) { return moving(f).then(function (mv) { return mv ? f : shrink1(f); }); }
    function shrink1(f) {
      return new Promise(function (done) {
        var conv = isHeic(f) || /bmp/i.test(f.type); // صيغ لا يقبلها الخادم: تُحوَّل مهما كان حجمها
        if (!conv && (!/^image\/(jpeg|png|webp)$/i.test(f.type) || (f.size < 1.5 * 1048576 && f.size <= M.max) || (store.get('orig', false) && f.size <= M.max))) return done(f);
        var u = URL.createObjectURL(f), im = new Image();
        im.onerror = function () { URL.revokeObjectURL(u); done(f); };
        im.onload = function () {
          URL.revokeObjectURL(u); var L = 2560, k = Math.min(1, L / Math.max(im.naturalWidth, im.naturalHeight)), c = document.createElement('canvas');
          c.width = Math.round(im.naturalWidth * k); c.height = Math.round(im.naturalHeight * k); var g2 = c.getContext('2d'); g2.drawImage(im, 0, 0, c.width, c.height);
          var webp = c.toDataURL('image/webp').indexOf('data:image/webp') === 0, type = webp ? 'image/webp' : (/png/i.test(f.type) ? 'image/png' : 'image/jpeg'), ext = { 'image/webp': 'webp', 'image/png': 'png', 'image/jpeg': 'jpg' }[type];
          (function tryQ(q) {
            c.toBlob(function (b) {
              if (!b) return done(f);
              if (b.size > M.max && q > 0.5 && type !== 'image/png') return tryQ(q - 0.1);
              if (b.size >= f.size && !conv) return done(f);
              done(new File([b], f.name.replace(/\.[^.]+$/, '') + '.' + ext, { type: type, lastModified: Date.now() }));
            }, type, q);
          })(0.86);
        };
        im.src = u;
      });
    }
    // الوجهة تُحدد لحظة الاختيار، ولا تتغير لو انتقل المستخدم أثناء التصغير. to: مجلد أُفلتت عليه الملفات
    // paths: مسار مجلد كل ملف داخل المجلد المرفوع
    function upload(files, to, paths) {
      files = [].slice.call(files || []); if (!files.length || !M.canEdit) return;
      if (st.loc.t === 'trash') go({ t: 'all', f: '' });
      var dest = to != null ? to : st.loc.t === 'folder' ? st.loc.f : '', root = to == null && ['folder', 'all'].indexOf(st.loc.t) < 0;
      var jobs = files.map(function (f, fi) { var sub = paths && paths[fi] || ''; return { file: f, sub: sub, folder: sub ? (dest ? dest + '/' : '') + sub : dest }; });
      (P ? P.clash(jobs) : Promise.resolve(jobs)).then(function (l) { if (win.isConnected) l.forEach(function (j) { upRow(j.file, null, j, root); }); });
    }
    // صف الرفع. rep: ملف يُستبدل محتواه
    function upRow(f, rep, j, root) {
      j = j || { sub: '', folder: rep ? rep.folder : '' }; (function () {
        var row = document.createElement('div'), sub = j.sub; row.className = 'flex items-center gap-3 px-3 py-1.5 text-[11px] text-ink-700 border-b border-ink-100';
        row.innerHTML = '<span class="w-7 h-7 shrink-0 rounded bg-ink-100 overflow-hidden grid place-items-center">' + (/^image\//.test(f.type) && f.size < 8388608 ? '<img alt="" class="w-full h-full object-cover">' : '📄') + '</span><span class="mx-upn w-40 truncate"></span><span class="flex-1 h-1.5 rounded-full bg-ink-100 overflow-hidden"><span class="bar block h-full bg-brand-500" style="width:0"></span></span><span class="pc max-w-[50%] text-end truncate">0%</span><button type="button" class="x text-ink-400 hover:text-red-600" aria-label="' + esc(S.cancel) + '">✕</button>';
        row.children[1].innerHTML = bdi((sub ? sub + '/' : '') + f.name) + ' · <bdi dir="ltr">' + size(f.size) + '</bdi>'; var im = row.querySelector('img'); if (im) { var ou = URL.createObjectURL(f); im.onload = im.onerror = function () { URL.revokeObjectURL(ou); }; im.src = ou; }
        var job = { file: f, row: row, folder: j.folder, root: root, rep: rep ? rep.id : j.rep || 0 }; row.querySelector('.x').onclick = function () { var i = queue.indexOf(job); if (i >= 0) { queue.splice(i, 1); row.remove(); } else if (job.x) job.x.abort(); else if (job.end) job.end(S.canceled, false); };
        qPanel().appendChild(row); queue.push(job);
      })();
      pump();
    }
    $('.mx-file').addEventListener('change', function () { upload(this.files); this.value = ''; });
    // مجلد كامل ببنيته: من زر «رفع مجلد» أو بالسحب. الملفات المخفية لا تُرفع
    var hidden = function (p) { return p.split('/').some(function (x) { return x[0] === '.' || /^(thumbs\.db|desktop\.ini|__MACOSX)$/i.test(x); }); };
    function upTree(list, dirs, to) { // list: [[ملف, مسار مجلده]]، dirs: المجلدات الفارغة
      list = list.filter(function (x) { return !hidden((x[1] ? x[1] + '/' : '') + x[0].name); }); dirs = dirs.filter(function (d) { return !hidden(d); }); if (!list.length && !dirs.length) return toast(S.upDirE, 'err');
      var fs = {}; list.forEach(function (x) { if (x[1]) fs[x[1]] = 1; }); dirs.forEach(function (d) { fs[d] = 1; }); var nd = Object.keys(fs).length, txt = both(list.length ? cnt(list.length, 'nF') : '', nd ? cnt(nd, 'nD') : '');
      (list.length > 50 ? ask(fmt(S.upDirQ, txt), false) : Promise.resolve(true)).then(function (ok) { if (!ok) return; var base = to != null ? to : st.loc.t === 'folder' ? st.loc.f : '';
        upload(list.map(function (x) { return x[0]; }), to, list.map(function (x) { return x[1]; })); dirs = dirs.filter(function (d) { return !Object.keys(fs).some(function (x) { return x.indexOf(d + '/') === 0; }); });
        (function next(any) { var d = dirs.shift(); return d == null ? any && load() : post({ action: 'folder', name: (base ? base + '/' : '') + d }).then(function () { return next(true); }); })(false); });
    }
    $('.mx-dirf').addEventListener('change', function () { upTree([].map.call(this.files, function (f) { var p = f.webkitRelativePath || ''; return [f, p.slice(0, Math.max(0, p.lastIndexOf('/')))]; }), []); this.value = ''; });
    function walk(ents) { var list = [], dirs = [];
      function one(e, path) { return new Promise(function (res) { if (e.isFile) return e.file(function (f) { list.push([f, path]); res(); }, function () { res(); });
        var rd = e.createReader(), p = (path ? path + '/' : '') + e.name, got = 0; (function more() { rd.readEntries(function (es) { if (!es.length) { if (!got) dirs.push(p); return res(); } got += es.length; Promise.all(es.map(function (x) { return one(x, p); })).then(more); }, function () { res(); }); })(); }); }
      return Promise.all(ents.map(function (e) { return one(e, ''); })).then(function () { return [list, dirs]; }); }

    // ---- الماوس: تحديد، فتح، تحديد بالسحب
    var main = $('.mx-main'), band = $('.mx-band'), anchor = null, bandStart = null;
    main.addEventListener('mousedown', function (e) {
      if (e.button !== 0 || e.target.closest('input, button, a, video, audio, th')) return; var it = e.target.closest('[data-k]');
      if (it) { var k = it.dataset.k;
        if (e.target.closest('.mx-tick') || st.pick) { var ti = st.sel.indexOf(k); if (ti >= 0) st.sel.splice(ti, 1); else st.sel.push(k); anchor = k; st.focus = k; refreshSel(); return; }
        if (e.shiftKey && anchor) { var keys = current().map(function (x) { return x.key; }), a = keys.indexOf(anchor), b = keys.indexOf(k); st.sel = keys.slice(Math.min(a, b), Math.max(a, b) + 1); }
        else if (e.ctrlKey || e.metaKey) { var i = st.sel.indexOf(k); if (i >= 0) st.sel.splice(i, 1); else st.sel.push(k); anchor = k; }
        else if (st.sel.indexOf(k) < 0 || (opt.picker && !opt.multiple)) { st.sel = [k]; anchor = k; }
        st.focus = k; refreshSel(); return; }
      var r = main.getBoundingClientRect(); bandStart = { x: e.clientX - r.left + main.scrollLeft, y: e.clientY - r.top + main.scrollTop, add: e.ctrlKey || e.metaKey, base: st.sel.slice(), moved: false };
      e.preventDefault(); foc();
    });
    function onMove(e) {
      if (!win.isConnected) return off(); if (!bandStart) return; var r = main.getBoundingClientRect(), x = e.clientX - r.left + main.scrollLeft, y = e.clientY - r.top + main.scrollTop;
      var L = Math.min(x, bandStart.x), T = Math.min(y, bandStart.y), W = Math.abs(x - bandStart.x), H = Math.abs(y - bandStart.y); if (W < 4 && H < 4) return; bandStart.moved = true;
      band.classList.remove('hidden'); band.style.cssText = 'left:' + L + 'px;top:' + T + 'px;width:' + W + 'px;height:' + H + 'px';
      var hit = []; [].forEach.call(main.querySelectorAll('[data-k]'), function (n) { var b = n.getBoundingClientRect(), nl = b.left - r.left + main.scrollLeft, nt = b.top - r.top + main.scrollTop; if (nl < L + W && nl + b.width > L && nt < T + H && nt + b.height > T) hit.push(n.dataset.k); });
      if (opt.picker && !opt.multiple) hit = hit.slice(0, 1);
      st.sel = bandStart.add ? bandStart.base.concat(hit.filter(function (k) { return bandStart.base.indexOf(k) < 0; })) : hit;
      [].forEach.call(main.querySelectorAll('[data-k]'), function (n) { n.classList.toggle('bg-brand-100/80', st.sel.indexOf(n.dataset.k) >= 0); });
    }
    function onUp() { if (!bandStart) return; var moved = bandStart.moved, add = bandStart.add; bandStart = null; band.classList.add('hidden'); if (!main.isConnected) return; if (!moved && !add) st.sel = []; refreshSel(); }
    document.addEventListener('mousemove', onMove); document.addEventListener('mouseup', onUp);
    main.addEventListener('scroll', function () { if (main.scrollTop + main.clientHeight > main.scrollHeight - 600) loadMore(); }, { passive: true });
    // نقرة على عنصر من تحديد متعدد (دون سحب) تُبقيه وحده محددًا
    main.addEventListener('click', function (e) { var it = e.target.closest('[data-k]'); if (!it || e.ctrlKey || e.metaKey || e.shiftKey || st.pick || st.sel.length < 2 || e.target.closest('.mx-tick, input')) return; st.sel = [it.dataset.k]; anchor = st.focus = it.dataset.k; refreshSel(); });
    main.addEventListener('dblclick', function (e) { var it = e.target.closest('[data-k]'); if (it) openKey(it.dataset.k); });

    // ---- كليك يمين
    var menu, kbAt = 0;
    function closeMenu(back) { if (menu) { var had = menu.contains(document.activeElement); menu.remove(); menu = null; if (back && had) foc(); } }
    function showMenu(x, y, entries) {
      closeMenu(); menu = document.createElement('div'); menu.className = 'fixed z-[95] min-w-[13rem] rounded-xl border border-ink-200 bg-white p-1 shadow-2xl text-[13px]'; menu.setAttribute('role', 'menu');
      var line = function (en) { return en === '-' ? '<div class="my-1 h-px bg-ink-100"></div>' : '<button type="button" role="menuitem" ' + (en[5] ? 'data-sub aria-haspopup="menu" aria-expanded="false"' : 'data-mi="' + en[0] + '"') + ' class="w-full flex items-center gap-2 rounded-lg px-2.5 py-1.5 text-start ' + (en[3] ? 'text-red-600 hover:bg-red-50' : 'text-ink-800 hover:bg-brand-50') + '"' + (en[4] ? ' disabled style="opacity:.4"' : '') + '><span class="mx-mic">' + (MIC[en[0].replace(/^od-/, '')] ? uic(MIC[en[0].replace(/^od-/, '')], 'w-4 h-4') : '') + '</span><span class="flex-1">' + esc(en[1]) + '</span>' + (en[5] ? '<span class="mx-mch">' + (rtl() ? '‹' : '›') + '</span>' : en[2] ? '<kbd class="text-[11px] text-ink-400" dir="ltr">' + esc(en[2]) + '</kbd>' : '') + '</button>' + (en[5] ? '<div class="mx-sub" role="menu" hidden>' + en[5].map(line).join('') + '</div>' : ''); };
      entries = entries.filter(function (en, i, a) { return en !== '-' || (i && i < a.length - 1 && a[i - 1] !== '-'); }); menu.innerHTML = entries.map(line).join('');
      (win.closest('dialog') || document.body).appendChild(menu); var b = menu.getBoundingClientRect(); menu.classList.add('mx-menu'); if (b.height > innerHeight - 16) { menu.style.maxHeight = innerHeight - 16 + 'px'; menu.style.overflowY = 'auto'; b = menu.getBoundingClientRect(); } menu.style.left = Math.max(8, Math.min(rtl() ? x - b.width : x, innerWidth - b.width - 8)) + 'px'; menu.style.top = Math.max(8, Math.min(y, innerHeight - b.height - 8)) + 'px';
      var openSub = function (bt, f) { [].forEach.call(menu.querySelectorAll('.mx-sub'), function (sb) { if (sb.previousElementSibling !== bt) { sb.hidden = true; sb.previousElementSibling.setAttribute('aria-expanded', 'false'); } }); if (!bt) return; var sb = bt.nextElementSibling; sb.hidden = false; bt.setAttribute('aria-expanded', 'true'); var r = bt.getBoundingClientRect(), w = sb.offsetWidth, h = sb.offsetHeight, l = rtl() ? r.left - w : r.right; if (l < 8) l = r.right; if (l + w > innerWidth - 8) l = r.left - w; sb.style.left = Math.max(8, Math.min(l, innerWidth - w - 8)) + 'px'; sb.style.top = Math.max(8, Math.min(r.top - 4, innerHeight - h - 8)) + 'px'; if (f) { var b1 = sb.querySelector('[data-mi]:not([disabled])'); if (b1) b1.focus(); } };
      menu.addEventListener('mouseover', function (e) { if (e.target.closest('.mx-sub')) return; var bt = e.target.closest('button'); if (bt) openSub(bt.hasAttribute('data-sub') ? bt : null); });
      menu.addEventListener('click', function (e) { var sbt = e.target.closest('[data-sub]'); if (sbt) return openSub(sbt, true); var mi = e.target.closest('[data-mi]'); if (!mi || mi.disabled) return; closeMenu(true); run(mi.dataset.mi); });
      [].forEach.call(menu.querySelectorAll('button'), function (x) { x.tabIndex = -1; }); var ms = [];
      menu.addEventListener('keydown', function (e) { var bx = document.activeElement.closest('.mx-sub') || menu; ms = [].filter.call(bx.children, function (x) { return x.tagName === 'BUTTON' && !x.disabled; });
        if (bx === menu && document.activeElement.hasAttribute('data-sub') && [rtl() ? 'ArrowLeft' : 'ArrowRight', 'Enter', ' '].indexOf(e.key) >= 0) { e.preventDefault(); e.stopPropagation(); return openSub(document.activeElement, true); }
        if (bx !== menu && [rtl() ? 'ArrowRight' : 'ArrowLeft', 'Escape'].indexOf(e.key) >= 0) { e.preventDefault(); e.stopPropagation(); var pb = bx.previousElementSibling; openSub(null); return pb.focus(); }
        var i = ms.indexOf(document.activeElement), k = e.key, to = k === 'ArrowDown' ? (i + 1) % ms.length : k === 'ArrowUp' ? (i - 1 + ms.length) % ms.length : k === 'Home' ? 0 : k === 'End' ? ms.length - 1 : -1; e.stopPropagation();
        if (to >= 0) { e.preventDefault(); ms[to].focus(); } else if (k === 'Escape' || k === 'Tab') { e.preventDefault(); closeMenu(true); } });
      var m0 = menu.querySelector('button:not([disabled])'); if (m0) m0.focus({ preventScroll: true });
    }
    var MIC = { odsend: 'cloud', web: 'link', tolib: 'plus', vw: 'grid', un: 'cloud', post: 'plus', state: 'check', label: 'palette', pin: 'star', unpin: 'star', renm: 'pencil', rep: 'refresh', opt: 'image', filter: 'sliders', report: 'chart', open: 'eye', tab: 'layers', details: 'list', cut: 'scissors', copy: 'copy', paste: 'download', pastein: 'download', dup: 'plus', link: 'link', dl: 'download', zip: 'download', star: 'star', lock: 'lock', unlock: 'lock', rename: 'pencil', move: 'folder', del: 'trash', purge: 'trash', props: 'sliders', imgs: 'palette', crop: 'scissors', edit: 'palette', ai: 'spark', share: 'share', newf: 'folder', upl: 'upload', updir: 'upload', view: 'grid', sort: 'sort', all: 'check', ref: 'refresh', undo: 'undo', restore: 'undo', autoai: 'spark', cname: 'copy' };
    function run(cmd) {
      var fs = selFiles(), one = fs.length === 1 ? fs[0] : null; if (cmd.indexOf('od-') === 0) return odX && odX.run && odX.run(cmd); if (P && P.run(cmd)) return; if (cmd === 'odsend') { if (!M.od.on || !M.od.rw) { toast(M.od.x.ro, 'err'); return go({ t: 'od', f: '' }); } var oi = idsOf(st.sel); return odJs(function () { window.MediaOD.send(odCtx(), oi); }); }
      if (cmd === 'allres') return selectAllRes(); if (cmd === 'more2') { st.moreErr = false; moreRow(); return loadMore(); } if (cmd === 'clearq') { if (st.q) { st.q = ''; $('.mx-q').value = ''; } else st.by = 0; return load(true); } if (cmd === 'allq') return go({ t: 'every', f: '' });
      if (cmd === 'big') { st.sort = ['size', -1]; st.view = 'list'; st.fixV = true; st.x = {}; st.q = ''; st.by = 0; return go({ t: 'every', f: '' }); } if (cmd === 'updir') return $('.mx-dirf').click();
      if (cmd === 'open') return st.sel[0] && openKey(st.sel[0]); if (cmd === 'rename') return st.sel[0] && renameKey(st.sel[0]); if (cmd === 'del') return del(st.sel.slice());
      if (cmd === 'link' && one) return copyLink(one); if (cmd === 'crop' && one) return cropper(one); if (cmd === 'dl' && one) { location.href = one.url + '&dl=1'; return; }
      if (cmd === 'move') return moveDialog(st.sel.slice());
      if (cmd === 'details') { st.sheet = true; pane(); if (one) loadUses(one); return; } if (cmd === 'sheetx') { st.sheet = false; return pane(); }
      if (cmd === 'more') { var el0 = st.sel[0] && win.querySelector('[data-k="' + CSS.escape(st.sel[0]) + '"]'); if (el0) { var r0 = el0.getBoundingClientRect(); el0.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true, clientX: r0.left + 12, clientY: r0.bottom })); } return; }
      if (cmd === 'restore') return restore(st.sel.slice()); if (cmd === 'purge') return del(st.sel.slice(), true); if (cmd === 'emptytrash') { ask(fmt(S.purgeQ, cnt((st.counts || {}).trash || st.all.length, 'nF'))).then(function (ok) { if (ok) (function more() { return post({ action: 'empty_trash' }).then(function (j) { return j.ok && j.left && j.n ? more() : load(); }); })(); }); return; }
      if (cmd === 'edit' && one) return editor(one); if (cmd === 'share') return shareDialog(st.sel.length === 1 && st.sel[0][0] === 'd' ? st.sel[0].slice(1) : (st.loc.t === 'folder' ? st.loc.f : ''));
      if (cmd === 'ai') return aiTag(selFiles().filter(function (f) { return f.kind === 'image'; }).map(function (f) { return f.id; }));
      if (cmd === 'autoai') { store.set('autoai', !store.get('autoai', false)); return toast(store.get('autoai', false) ? S.autoOn : S.autoOff, 'ok'); }
      if (cmd === 'star') return star(st.sel.slice()); if (cmd === 'zip') return zip(st.sel.slice());
      if (cmd === 'cut' || cmd === 'copy') { var ck = cmd === 'cut' ? (st.sel.length && st.loc.t !== 'trash' ? movable(st.sel.slice()) : []) : st.sel.slice(); if (ck.length && st.loc.t !== 'trash') clipSet(ck, cmd === 'copy'); return; }
      if (cmd === 'paste') { if (!st.clip) return; if (['folder', 'all'].indexOf(st.loc.t) < 0) return toast(S.pasteWhere, 'err'); return clipPaste(st.loc.t === 'folder' ? st.loc.f : ''); }
      if (cmd === 'pastein') return st.sel[0] && st.sel[0][0] === 'd' && clipPaste(st.sel[0].slice(1));
      if (cmd === 'dup') { var by = {}; st.sel.forEach(function (k) { var it = itemOf(k), p = it.dir ? (it.path.indexOf('/') >= 0 ? it.path.slice(0, it.path.lastIndexOf('/')) : '') : it.f ? it.f.folder || '' : null; if (p != null) (by[p] = by[p] || []).push(k); }); Object.keys(by).forEach(function (p) { copyTo(by[p], p); }); return; }
      if (cmd === 'lock' || cmd === 'unlock') return setLock(st.sel.slice(), cmd === 'lock'); if (cmd === 'props') return propsDlg(st.sel.slice()); if (cmd === 'undo') return undoLast();
      if (cmd === 'tab') { if (one) window.open(one.url, '_blank', 'noopener'); else if (st.sel[0]) { var u9 = new URL(M.page, location.href); u9.searchParams.set('loc', 'folder'); u9.searchParams.set('f', st.sel[0].slice(1)); window.open(u9, '_blank', 'noopener'); } return; }
      if (cmd === 'cname') { if (navigator.clipboard) navigator.clipboard.writeText(st.sel.map(function (k) { var it = itemOf(k); return it.dir ? fname(it.path) : it.f ? it.f.name : ''; }).join('\n')).then(function () { toast(S.nameOk, 'ok'); }).catch(function () {}); return; }
      if (/^s-/.test(cmd)) { var sk = cmd.slice(2); if (sk === 'asc' || sk === 'desc') st.sort = [st.sort[0], sk === 'asc' ? 1 : -1]; else st.sort = [sk, sk === 'name' || sk === 'type' ? 1 : -1]; keepV(); return load(true); }
      if (cmd === 'newf') return newFolder(); if (cmd === 'upl') return $('.mx-file').click(); if (cmd === 'all') return selectAll(); if (cmd === 'ref') return load();
      if (cmd === 'choose') return finish(); if (cmd === 'cancel') return opt.onCancel && opt.onCancel();
      if (/^v-/.test(cmd)) { st.view = cmd.slice(2); keepV(); toolbar(); items(); paintSel(); }
    }
    // Shift+F10 أو زر القائمة: للعنصر المحدد لا للخلفية. المتصفح يرسل حدثه أيضًا فنتجاهله
    function kbMenu() { kbAt = Date.now(); var n = st.focus && main.querySelector('[data-k="' + CSS.escape(st.focus) + '"]') || st.sel[0] && main.querySelector('[data-k="' + CSS.escape(st.sel[0]) + '"]') || main, r = n.getBoundingClientRect(); n.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true, clientX: r.left + 16, clientY: n === main ? r.top + 16 : Math.min(r.bottom, innerHeight - 40) })); }
    function itemMenu(x, y) {
      var fs = selFiles(), n = st.sel.length, one = fs.length === 1 && n === 1 ? fs[0] : null, isDir = n === 1 && st.sel[0][0] === 'd', ed = M.canEdit, pk = opt.picker;
      if (st.loc.t === 'trash') return showMenu(x, y, !ed ? [['open', S.open, 'Enter']] : [['restore', S.restore]].concat(M.canPurge === false ? [] : ['-', ['purge', S.purge, 'Del', true]]));
      var pic = one && one.kind === 'image' && ed, ims = (pic ? [['crop', S.crop], ['edit', S.edit]] : []).concat(M.canAi && ed && fs.some(function (f) { return f.kind === 'image'; }) ? [['ai', S.aiTag]] : []), lks = st.sel.map(lockOf), fixed = lks.every(Boolean), mine = lks.some(function (l) { return l === 'on'; }), sys = lks.every(function (l) { return l === 'sys'; });
      var m = [['open', pk && !isDir ? S.choose : S.open, 'Enter']]; if (n === 1 && !pk) m.push(['tab', S.newTab]); if (one && innerWidth < 1024) m.push(['details', S.details]); if (ims.length) m.push(['imgs', S.imgOps, '', false, false, ims]);
      if (ed && !pk) { m.push('-', ['cut', S.cut, 'Ctrl+X', false, fixed], ['copy', S.copy, 'Ctrl+C']); if (isDir && st.clip) m.push(['pastein', S.pasteIn]); m.push(['dup', S.dupl, 'Ctrl+D'], ['move', S.move, '', false, fixed]); }
      m.push('-'); if (one) m.push(['dl', S.download]); if (n > 1 || isDir) m.push(['zip', isDir ? S.download + ' (ZIP)' : fmt(S.zipN, cntKeys(st.sel))]); if (one && ed && (one.kind === 'image' || one.kind === 'video')) m.push(['link', S.copyLink]); if (isDir && ed && !pk) m.push(['share', S.shareT]); if (!pk) m.push(['cname', S.copyName]);
      if (fs.length && ed && !pk) m.push(['star', fs.every(function (f) { return f.star; }) ? S.unstar : S.star]); if (M.canLock && ed && !pk && !sys) m.push(mine ? ['unlock', S.unlock] : ['lock', S.lock]);
      if (ed) m.push('-', ['rename', S.rename, 'F2', false, n !== 1 || fixed], ['del', S.del, pk ? '' : 'Del', true, fixed]);
      m.push('-', ['props', S.props, 'Alt+Enter']); if (P) P.itemMenu(m); if (M.od && ed && fs.length && !opt.picker) { var oa = m.map(function (q) { return q[0]; }).indexOf('dl'); m.splice(oa < 0 ? 1 : oa + 1, 0, ['odsend', M.od.x.send]); } showMenu(x, y, m);
    }
    function blankMenu(x, y) {
      var ed = M.canEdit && st.loc.t !== 'trash', on = function (b, l) { return (b ? '✓ ' : '') + l; }, m = [];
      if (ed) { m.push(['newf', S.newFolder, 'Ctrl+Shift+N'], ['upl', S.upload], ['updir', S.upDir]); if (st.clip) m.push(['paste', fmt(S.pasteN, cntKeys(st.clip.keys)), 'Ctrl+V']); if (undos.length) m.push(['undo', S.undoK + (undos.length > 1 ? ' (' + undos.length + ')' : ''), 'Ctrl+Z']); m.push('-'); }
      m.push(['view', S.viewAs, '', false, false, [['v-big', on(st.view === 'big', S.vBig)], ['v-icons', on(st.view === 'icons', S.vIcons)], ['v-list', on(st.view === 'list', S.vList)]]],
        ['sort', S.sortBy, '', false, false, [['s-name', S.name], ['s-date', S.date], ['s-type', S.type], ['s-size', S.size]].map(function (q) { return [q[0], on('s-' + st.sort[0] === q[0], q[1])]; }).concat(['-', ['s-asc', on(st.sort[1] > 0, S.asc)], ['s-desc', on(st.sort[1] < 0, S.desc)]])], '-', ['all', S.selAll, 'Ctrl+A'], ['ref', S.refresh, 'F5']);
      if (M.canAi && ed) m.push('-', ['autoai', (store.get('autoai', false) ? '☑ ' : '☐ ') + S.autoAi]); if (st.loc.t === 'all' || (st.loc.t === 'folder' && st.loc.f)) m.push('-', ['props', S.props]); if (P) P.blankMenu(m); showMenu(x, y, m);
    }
    main.addEventListener('contextmenu', function (e) {
      e.preventDefault(); if (e.isTrusted && Date.now() - kbAt < 700) return; var it = e.target.closest('[data-k]');
      if (it) { if (st.sel.indexOf(it.dataset.k) < 0) { st.sel = [it.dataset.k]; st.focus = it.dataset.k; anchor = it.dataset.k; refreshSel(); } return itemMenu(e.clientX, e.clientY); }
      if (st.sel.length && e.isTrusted) { st.sel = []; refreshSel(); } blankMenu(e.clientX, e.clientY);
    });
    // المجلدات في القائمة الجانبية: القائمة نفسها
    $('.mx-nav').addEventListener('contextmenu', function (e) { var b = e.target.closest('[data-gof]'); e.preventDefault(); if (!b || !b.dataset.gof) return; st.sel = ['d' + b.dataset.gof]; refreshSel(); itemMenu(e.clientX, e.clientY); });
    var onDown = function (e) { if (!win.isConnected) return off(); if (menu && !menu.contains(e.target)) closeMenu(); }; document.addEventListener('mousedown', onDown);
    // المستمعات العامة تُزال مع إغلاق النافذة أو مغادرة الصفحة
    function off() { if (odX) { odX.end(); odX = null; } document.removeEventListener('mousemove', onMove); document.removeEventListener('mouseup', onUp); document.removeEventListener('mousedown', onDown); removeEventListener('resize', onSize); closeMenu(); if (bar) bar.remove(); bar = null; }

    // ---- الكيبورد
    win.addEventListener('keydown', function (e) {
      if (/^(INPUT|SELECT|TEXTAREA)$/.test(e.target.tagName)) { if (e.key === 'Escape') { e.preventDefault(); foc(); } return; }
      if ((e.key === 'Enter' || e.key === ' ') && e.target.closest('button, a, video, audio')) return; // الزر المركَّز عليه يعمل بنفسه
      var list = current(), keys = list.map(function (x) { return x.key; }), i = keys.indexOf(st.focus), ctrl = e.ctrlKey || e.metaKey, kc = keyOf(e);
      if (ctrl && kc === 'a') { e.preventDefault(); return selectAll(); }
      if (ctrl && e.shiftKey && kc === 'n' && M.canEdit) { e.preventDefault(); return newFolder(); }
      if (ctrl && kc === 'f') { e.preventDefault(); return $('.mx-q').focus(); }
      if (ctrl && kc === 'x' && M.canEdit && !opt.picker) { e.preventDefault(); return run('cut'); }
      if (ctrl && kc === 'c' && st.sel.length && M.canEdit && !opt.picker) { e.preventDefault(); return run('copy'); }
      if (ctrl && kc === 'd' && st.sel.length && M.canEdit && !opt.picker && st.loc.t !== 'trash') { e.preventDefault(); return run('dup'); }
      if (ctrl && kc === 'z' && M.canEdit) { e.preventDefault(); return undoLast(); }
      if (ctrl && kc === 'v' && st.clip && M.canEdit) { clearTimeout(win._pv); win._pv = setTimeout(function () { run('paste'); }, 150); return; } // حدث اللصق يصل أولًا: إن حمل ملفات رُفعت بدل لصق ما نُسخ هنا
      if (e.altKey && e.key === 'Enter') { e.preventDefault(); return propsDlg(st.sel.slice()); }
      if (!ctrl && !e.altKey && e.key.length === 1 && e.key !== ' ' && e.key !== '?' && e.key !== '؟' && /\S/.test(e.key)) { // كتابة حرف بتنقل لأول ملف بيبدأ بيه
        clearTimeout(win._ta); win._tq = (win._tq || '') + e.key.toLowerCase(); win._ta = setTimeout(function () { win._tq = ''; }, 700);
        var hit = list.filter(function (x) { return (x.dir ? x.name : x.f.name).toLowerCase().indexOf(win._tq) === 0; })[0];
        if (hit) { st.sel = [hit.key]; st.focus = hit.key; anchor = hit.key; refreshSel(); var hn = main.querySelector('[data-k="' + CSS.escape(hit.key) + '"]'); if (hn) hn.scrollIntoView({ block: 'nearest' }); } return; }
      if (e.key === 'ContextMenu' || (e.shiftKey && e.key === 'F10')) { e.preventDefault(); return kbMenu(); }
      if (e.key === 'F5') { e.preventDefault(); return load(); }
      if (e.key === '?' || e.key === '؟') { e.preventDefault(); return helpDialog(); }
      if (e.key === 'Escape') { if (menu) return closeMenu(); if (st.sel.length) { e.preventDefault(); st.sel = []; return refreshSel(); } return; }
      if (e.key === 'Delete' && st.sel.length && M.canEdit && !opt.picker && // في نافذة الاختيار لا يُحذف من المكتبة بضغطة مفتاح
         !(st.loc.t === 'trash' && M.canPurge === false)) return del(st.sel.slice());
      if (e.key === 'F2' && st.sel.length === 1 && st.loc.t !== 'trash') { e.preventDefault(); return renameKey(st.sel[0]); }
      if (e.key === 'Enter' && st.sel.length) { e.preventDefault(); return opt.picker && selFiles().length > 1 ? finish() : openKey(st.sel[0]); }
      if (e.key === 'Backspace' || (e.altKey && e.key === 'ArrowUp')) { e.preventDefault(); return upFolder(); }
      if (e.key === ' ' && st.sel.length === 1 && st.sel[0][0] === 'f') { e.preventDefault(); return lightbox(+st.sel[0].slice(1)); }
      var mv = { ArrowDown: 1, ArrowUp: -1, ArrowRight: rtl() ? -1 : 1, ArrowLeft: rtl() ? 1 : -1 }[e.key]; if (!mv || !keys.length) return; e.preventDefault();
      var perRow = 1; if (st.view !== 'list' && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) { var n = main.querySelectorAll('[data-k]'); if (n.length > 1) { var top0 = n[0].offsetTop; perRow = [].filter.call(n, function (x) { return x.offsetTop === top0; }).length; } }
      var j = Math.max(0, Math.min(keys.length - 1, i < 0 ? 0 : i + mv * perRow)); st.focus = keys[j];
      if (e.shiftKey && anchor) { var a = keys.indexOf(anchor); st.sel = keys.slice(Math.min(a, j), Math.max(a, j) + 1); } else { st.sel = [keys[j]]; anchor = keys[j]; }
      refreshSel(); var el = main.querySelector('[data-k="' + CSS.escape(keys[j]) + '"]'); if (el) el.scrollIntoView({ block: 'nearest' });
    });

    // ---- الأزرار والتنقل
    win.addEventListener('click', function (e) {
      var tg = e.target.closest('[data-tag]'); if (tg) { st.q = tg.dataset.tag; var qi = $('.mx-q'); if (qi) qi.value = st.q; return load(); }
      var g = e.target.closest('[data-go]'), gf = e.target.closest('[data-gof]'), sort = e.target.closest('[data-sort]'), cmd = e.target.closest('[data-cmd]'), c = e.target.closest('button');
      if ((g || gf) && innerWidth < 640) { var nv2 = $('.mx-nav'); if (!nv2.classList.contains('hidden') && nv2.classList.contains('absolute')) { nv2.classList.add('hidden'); nv2.classList.remove('absolute', 'z-30', 'inset-y-0', 'start-0', '!bg-white', 'shadow-2xl'); } }
      if (g) return go({ t: g.dataset.go, f: '' }); if (gf) return go({ t: 'folder', f: gf.dataset.gof });
      if (sort) { var k = sort.dataset.sort; st.sort = st.sort[0] === k ? [k, -st.sort[1]] : [k, k === 'name' || k === 'type' ? 1 : -1]; keepV(); return load(true); }
      if (cmd) return run(cmd.dataset.cmd);
      if (!c) return;
      if (c.classList.contains('mx-mo')) { var ta = $('.mx-tb').classList.toggle('all'); c.setAttribute('aria-expanded', String(ta)); return; }
      if (c.classList.contains('mx-back') && st.hist.length) { if (urlOn) return history.back(); st.fwd.push(st.loc); go(st.hist.pop(), true); }
      else if (c.classList.contains('mx-fwd') && st.fwd.length) { if (urlOn) return history.forward(); st.hist.push(st.loc); go(st.fwd.pop(), true); }
      else if (c.classList.contains('mx-up')) upFolder();
      else if (c.classList.contains('mx-nf')) newFolder();
      else if (c.classList.contains('mx-upl')) $('.mx-file').click(); else if (c.classList.contains('mx-stk')) stockDlg();
      else if (c.classList.contains('mx-ref')) load();
      else if (c.classList.contains('mx-share')) run('share');
      else if (c.classList.contains('mx-ai')) { var un = current().filter(function (x) { return x.f && x.f.kind === 'image' && !x.f.ai; }).map(function (x) { return x.f.id; }); if (!un.length) toast(S.aiNone, 'ok'); else ask(fmt(S.aiOrgQ, un.length), false).then(function (ok) { if (ok) aiTag(un); }); }
      else if (c.classList.contains('mx-help')) helpDialog();
      else if (c.classList.contains('mx-pick')) { st.pick = !st.pick; if (!st.pick) st.sel = []; toolbar(); items(); refreshSel(); }
      else if (c.classList.contains('mx-navt')) { var nv = $('.mx-nav'); ['hidden', 'absolute', 'z-30', 'inset-y-0', 'start-0', '!bg-white', 'shadow-2xl'].forEach(function (k) { nv.classList.toggle(k); }); }
      else if (c.classList.contains('mx-pn')) { st.pane = !st.pane; store.set('pane', st.pane); toolbar(); pane(); }
      else if (c.dataset.v) { st.view = c.dataset.v; keepV(); toolbar(); items(); paintSel(); }
    });
    var qt; win.addEventListener('input', function (e) { if (e.target.classList.contains('mx-q')) { clearTimeout(qt); qt = setTimeout(function () { st.q = e.target.value.trim(); load(true); }, 280); } });
    var setZoom = function (z) { st.zoom = Math.max(0.7, Math.min(2, Math.round(z * 100) / 100)); store.set('zoom', st.zoom); items(); paintSel(); var r2 = win.querySelector('.mx-zoom'); if (r2) r2.value = st.zoom; };
    win.addEventListener('input', function (e) { if (e.target.classList.contains('mx-zoom')) setZoom(+e.target.value); });
    main.addEventListener('wheel', function (e) { if ((e.ctrlKey || e.metaKey) && st.view !== 'list') { e.preventDefault(); setZoom((st.zoom || 1) * (e.deltaY < 0 ? 1.1 : 0.9)); } }, { passive: false });
    // فيديو بيشتغل وانت واقف عليه
    main.addEventListener('mouseover', function (e) { var v = e.target.closest('[data-k]'); v = v && v.querySelector('video'); if (v && v.paused) { if (!v.src && v.dataset.src) { v.src = v.dataset.src; v.preload = 'auto'; } v.muted = true; v.play().catch(function () {}); } });
    main.addEventListener('mouseout', function (e) { var v = e.target.closest('[data-k]'); v = v && v.querySelector('video'); if (v && !v.paused && !(e.relatedTarget && v.closest('[data-k]').contains(e.relatedTarget))) { v.pause(); try { v.currentTime = 0.5; } catch (er) {} } });
    win.addEventListener('change', function (e) { if (e.target.classList.contains('mx-orig')) { store.set('orig', e.target.checked); return nav(); } if (e.target.classList.contains('mx-tags')) { var f = selFiles()[0]; var ti = e.target, tm = $('.mx-tmsg'); if (f) post({ action: 'tags', id: f.id, tags: ti.value }).then(function (j) { if (!j.ok) { tm.className = 'mx-tmsg text-[11px] text-red-600'; tm.textContent = j.error || S.err; ti.setAttribute('aria-invalid', 'true'); return; } f.tags = j.tags; pane(); tm = $('.mx-tmsg'); if (tm) { tm.className = 'mx-tmsg text-[11px] text-brand-700'; tm.textContent = '✓ ' + S.tagsOk; } }); return; }
      if (e.target.classList.contains('mx-by')) { st.by = +e.target.value; st.sel = []; return load(true); } });

    // ---- سحب وإفلات: ملفات من الكمبيوتر، أو عناصر على فولدر
    var dropOv = $('.mx-dropov'), dragDepth = 0, dragSrc = null, spT = null, spK = null, unSp = function () { clearTimeout(spT); spK = null; }, hasType = function (e, t) { return [].indexOf.call(e.dataTransfer.types || [], t) >= 0; };
    win.addEventListener('dragstart', function (e) { var it = e.target.closest('[data-k]'); if (!it) return; if (st.sel.indexOf(it.dataset.k) < 0) st.sel = [it.dataset.k]; e.dataTransfer.setData('text/x-media', JSON.stringify(st.sel)); dragSrc = {}; selFiles().forEach(function (f) { dragSrc[f.id] = f.folder; }); e.dataTransfer.effectAllowed = 'copyMove'; var df = st.sel.length === 1 && st.sel[0][0] === 'f' && itemOf(st.sel[0]).f; if (df) e.dataTransfer.setData('DownloadURL', df.mime + ':' + df.name.replace(/:/g, '-') + ':' + new URL(df.url + '&dl=1', location.href).href); });
    win.addEventListener('dragenter', function (e) { if (hasType(e, 'Files') && M.canEdit) { dragDepth++; dropOv.classList.remove('hidden'); } });
    win.addEventListener('dragleave', function (e) { if (hasType(e, 'Files')) { dragDepth = Math.max(0, dragDepth - 1); if (!dragDepth) dropOv.classList.add('hidden'); } var t = e.target.closest('[data-drop]'); if (t) t.classList.remove('ring-2', 'ring-brand-400'); });
    win.addEventListener('dragover', function (e) { var t = e.target.closest('[data-drop]'), mv = hasType(e, 'text/x-media'); if (mv && (!t || spK !== t)) { unSp(); if (t) { spK = t; spT = setTimeout(function () { spK = null; var f = t.dataset.drop; if (win.isConnected && t.isConnected && !(st.loc.t === 'folder' && st.loc.f === f) && !(st.loc.t === 'all' && !f)) go(f ? { t: 'folder', f: f } : { t: 'all', f: '' }); }, 1000); } } if (mv && !t && dragSrc && ['folder', 'all'].indexOf(st.loc.t) >= 0) e.preventDefault(); if (hasType(e, 'Files') || (t && hasType(e, 'text/x-media'))) { e.preventDefault(); if (!hasType(e, 'Files')) e.dataTransfer.dropEffect = e.ctrlKey || e.altKey ? 'copy' : 'move'; if (t) t.classList.add('ring-2', 'ring-brand-400'); } });
    win.addEventListener('drop', function (e) {
      e.preventDefault(); dragDepth = 0; dropOv.classList.add('hidden'); var t = st.loc.t === 'trash' ? null : e.target.closest('[data-drop]'); if (t) t.classList.remove('ring-2', 'ring-brand-400');
      var ents = [].map.call(e.dataTransfer.items || [], function (x) { return x.webkitGetAsEntry && x.webkitGetAsEntry(); }).filter(Boolean); if (M.canEdit && ents.some(function (x) { return x.isDirectory; })) { var dt = t ? t.dataset.drop : null; return walk(ents).then(function (r) { upTree(r[0], r[1], dt); }); }
      if (e.dataTransfer.files && e.dataTransfer.files.length) return upload(e.dataTransfer.files, t ? t.dataset.drop : null); // على مجلد = داخله
      unSp(); var raw = e.dataTransfer.getData('text/x-media'), sc = dragSrc; dragSrc = null; if (raw && !t && sc && ['folder', 'all'].indexOf(st.loc.t) >= 0) { var hf = st.loc.t === 'folder' ? st.loc.f : '', rk = JSON.parse(raw); if (rk.some(function (k) { return k[0] === 'f' ? sc[k.slice(1)] !== hf : (k.lastIndexOf('/') < 0 ? '' : k.slice(1, k.lastIndexOf('/'))) !== hf; })) { if (e.ctrlKey || e.altKey) copyTo(rk, hf); else moveTo(rk, hf, sc); } return; }
      if (raw && t) { if (e.ctrlKey || e.altKey) copyTo(JSON.parse(raw), t.dataset.drop); else moveTo(JSON.parse(raw), t.dataset.drop, sc || undefined); }
    });
    win.addEventListener('paste', function (e) { var fs = (e.clipboardData || {}).files; if (fs && fs.length) { clearTimeout(win._pv); upload(fs); } });

    // ---- عرض كبير + قص
    function lightbox(id) {
      var vis = current().filter(function (x) { return x.f && (x.f.kind === 'image' || x.f.kind === 'video'); }).map(function (x) { return x.f; }), i = vis.map(function (x) { return x.id; }).indexOf(id); if (i < 0) return;
      var d = document.createElement('dialog'); d.className = 'w-screen h-screen max-w-none max-h-none m-0 p-0 bg-black/95 text-white backdrop:bg-black/80';
      d.setAttribute('aria-label', S.view); var show = function () { var f = vis[i]; d.innerHTML = '<div class="h-full flex flex-col"><div class="mx-lbh flex items-center gap-3 px-4 min-h-[48px] py-1 text-sm"><b class="flex-1 min-w-0 truncate">' + bdi(f.name) + '</b><span class="text-white/60" dir="ltr">' + (i + 1) + ' / ' + vis.length + (f.w ? ' · ' + f.w + '×' + f.h : '') + '</span><a class="rounded-lg px-3 h-9 inline-flex items-center gap-1.5 bg-white/10 hover:bg-white/20 text-[13px]" href="' + esc(f.url) + '&dl=1">' + esc(S.download) + '</a>' + (M.canEdit && !opt.picker ? (st.loc.t === 'trash' ? '<button type="button" class="rs2 rounded-lg px-3 h-9 inline-flex items-center bg-white/10 hover:bg-white/20 text-[13px]">' + esc(S.restore) + '</button>' : '') + (st.loc.t === 'trash' && !bossAll ? '' : '<button type="button" class="dl2 rounded-lg px-3 h-9 inline-flex items-center bg-white/10 hover:bg-red-600 text-[13px]">' + esc(st.loc.t === 'trash' ? S.purge : S.mDel) + '</button>') : '') + '<button type="button" class="x w-9 h-9 grid place-items-center rounded-lg hover:bg-white/10 text-xl" aria-label="' + esc(S.closeL) + '">✕</button></div><div class="flex-1 flex items-center justify-center min-h-0 relative"><button type="button" class="pv absolute start-2 text-4xl px-3 opacity-70 hover:opacity-100" aria-label="' + esc(S.prev) + '">' + (rtl() ? '›' : '‹') + '</button>' + (f.kind === 'image' ? '<img src="' + esc(f.url) + '" alt="' + esc(f.name) + '" class="max-w-full max-h-full object-contain">' : '<video src="' + esc(f.url) + '" controls autoplay class="max-w-full max-h-full"></video>') + '<button type="button" class="nx absolute end-2 text-4xl px-3 opacity-70 hover:opacity-100" aria-label="' + esc(S.next) + '">' + (rtl() ? '‹' : '›') + '</button></div></div>';
        var dl2 = d.querySelector('.dl2'); if (dl2) dl2.onclick = function () { var k = 'f' + f.id; d.close(); st.sel = [k]; del([k]); }; var rs2 = d.querySelector('.rs2'); if (rs2) rs2.onclick = function () { d.close(); restore(['f' + f.id]); }; d.querySelector('.x').onclick = function () { d.close(); }; d.querySelector('.pv').onclick = function () { i = (i - 1 + vis.length) % vis.length; show(); }; d.querySelector('.nx').onclick = function () { i = (i + 1) % vis.length; show(); }; };
      d.addEventListener('keydown', function (e) { if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { var nx = (e.key === 'ArrowRight') !== rtl(); i = (i + (nx ? 1 : -1) + vis.length) % vis.length; show(); } if (e.key === ' ' && !e.target.closest('button, a, video')) { e.preventDefault(); d.close(); } });
      d.addEventListener('close', function () { d.remove(); foc(); }); document.body.appendChild(d); show(); d.showModal();
    }
    function cropper(f) {
      var d = document.createElement('dialog'); d.className = 'w-[min(860px,96vw)] p-0 rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl backdrop:bg-ink-900/50';
      d.innerHTML = '<div class="flex items-center px-5 h-12 border-b border-ink-200"><b class="flex-1 text-sm">' + uic('scissors', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(S.crop) + ' · ' + esc(f.name) + '</b><button type="button" class="x p-1.5 rounded-lg text-ink-400 hover:bg-ink-100" aria-label="' + esc(S.closeL) + '">✕</button></div>'
        + '<div class="p-4 space-y-3"><div class="flex flex-wrap gap-1.5 rt">' + [['1:1', 1, S.rFeed], ['4:5', 0.8, S.rFeedTall], ['9:16', 0.5625, S.rStory], ['1.91:1', 1.91, S.rLink], ['16:9', 1.7778, S.rWide]].map(function (r, k) { return '<button type="button" data-r="' + r[1] + '" class="rounded-lg border px-3 py-1.5 text-xs ' + (k ? 'border-ink-200' : 'border-brand-500 bg-brand-50') + '"><b dir="ltr">' + r[0] + '</b> <span class="text-ink-500">' + esc(r[2]) + '</span></button>'; }).join('') + '</div>'
        + '<div class="relative bg-ink-900 rounded-xl overflow-hidden grid place-items-center" style="height:min(56vh,460px)"><canvas class="cv max-w-full max-h-full cursor-move touch-none"></canvas></div>'
        + '<div class="flex flex-wrap items-center gap-3"><label class="flex items-center gap-2 text-xs text-ink-600 flex-1 min-w-[12rem]">' + esc(S.zoom) + ' <input type="range" class="zm flex-1" min="1" max="3" step="0.01" value="1"></label><span class="info text-xs text-ink-500" dir="ltr"></span><button type="button" class="btn-primary go">' + esc(S.saveCopy) + '</button></div><p class="text-[11px] text-ink-500">' + esc(S.cropHint) + '</p></div>';
      document.body.appendChild(d); d.addEventListener('close', function () { d.remove(); if (f.done) f.done(); foc(); }); d.querySelector('.x').onclick = function () { d.close(); }; d.showModal(); d.querySelector('.go').disabled = true;
      var img = new Image(), cv = d.querySelector('.cv'), cx = cv.getContext('2d'), ratio = 1, zoom = 1, ox = 0.5, oy = 0.5, drag = null, label = '1x1';
      img.onload = function () { d.querySelector('.go').disabled = false; draw2(); }; img.onerror = function () { d.close(); toast(S.badFile, 'err'); }; img.src = f.url;
      function geo() { var W = img.naturalWidth, H = img.naturalHeight, cw, ch; if (W / H > ratio) { ch = H / zoom; cw = ch * ratio; } else { cw = W / zoom; ch = cw / ratio; } return { sx: Math.max(0, Math.min(W - cw, ox * W - cw / 2)), sy: Math.max(0, Math.min(H - ch, oy * H - ch / 2)), cw: cw, ch: ch, W: W, H: H }; }
      function outSize(g) { var w = Math.round(Math.min(1080 * (ratio >= 1 ? ratio : 1), g.cw)); return [w, Math.round(w / ratio)]; }
      function draw2() { if (!img.naturalWidth) return; var g = geo(), k = Math.min(760 / g.cw, 440 / g.ch, 1); cv.width = Math.round(g.cw * k); cv.height = Math.round(g.ch * k); cx.drawImage(img, g.sx, g.sy, g.cw, g.ch, 0, 0, cv.width, cv.height); var o = outSize(g); d.querySelector('.info').textContent = o[0] + '×' + o[1] + (Math.min(g.cw, g.ch) < 600 ? '  ⚠' : ''); }
      d.querySelector('.rt').onclick = function (e) { var b = e.target.closest('[data-r]'); if (!b) return; ratio = +b.dataset.r; label = b.querySelector('b').textContent.replace(':', 'x'); [].forEach.call(this.children, function (x) { x.className = 'rounded-lg border px-3 py-1.5 text-xs ' + (x === b ? 'border-brand-500 bg-brand-50' : 'border-ink-200'); }); draw2(); };
      d.querySelector('.zm').oninput = function () { zoom = +this.value; draw2(); };
      cv.addEventListener('pointerdown', function (e) { drag = { x: e.clientX, y: e.clientY, ox: ox, oy: oy }; cv.setPointerCapture(e.pointerId); });
      cv.addEventListener('pointermove', function (e) { if (!drag) return; var g = geo(), k = cv.width / g.cw; ox = Math.max(0, Math.min(1, drag.ox - (e.clientX - drag.x) / k / g.W)); oy = Math.max(0, Math.min(1, drag.oy - (e.clientY - drag.y) / k / g.H)); draw2(); });
      cv.addEventListener('pointerup', function () { drag = null; }); cv.addEventListener('pointercancel', function () { drag = null; });
      d.querySelector('.go').onclick = function () {
        var b = this, g = geo(), o = outSize(g), c2 = document.createElement('canvas'); c2.width = o[0]; c2.height = o[1]; var cc = c2.getContext('2d'); cc.fillStyle = '#fff'; cc.fillRect(0, 0, o[0], o[1]); cc.drawImage(img, g.sx, g.sy, g.cw, g.ch, 0, 0, o[0], o[1]); /* JPG بلا شفافية: خلفية بيضاء لا سوداء */ b.disabled = true; b.textContent = S.saving;
        c2.toBlob(function (blob) { if (!blob) { b.disabled = false; b.textContent = S.saveCopy; return toast(S.tooBigImg, 'err'); } var base = f.name.replace(/\.[^.]+$/, ''), fd = new FormData(); fd.append('_csrf', M.csrf); fd.append('action', 'derive'); fd.append('src', f.id); fd.append('name', base + '-' + label + '.jpg'); fd.append('file', blob, base + '-' + label + '.jpg');
          (f.save ? f.save(blob, base + '-' + label + '.jpg') : fetch(M.post, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); })).then(function (j) { if (!j.ok) { b.disabled = false; b.textContent = S.saveCopy; return toast(j.error || S.err, 'err'); } d.close(); toast(j.msg || S.cropped, 'ok'); if (!f.save) st.sel = ['f' + j.item.id]; if (!f.save) load(); }).catch(function () { b.disabled = false; b.textContent = S.saveCopy; toast(S.err, 'err'); }); }, 'image/jpeg', 0.9);
      };
    }

    var aiOn = false; // جلسة واحدة في كل مرة
    function aiTag(ids) {
      ids = ids.slice(); if (!ids.length || aiOn) return; aiOn = true; var total = ids.length, done = 0, fail = 0, row = document.createElement('div'); row.className = 'flex items-center gap-3 px-3 py-1.5 border-t border-ink-200 bg-brand-50 text-[11px] text-brand-900';
      row.innerHTML = '<span>' + uic('spark', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(S.aiWorking) + '</span><span class="flex-1 h-1.5 rounded-full bg-brand-100 overflow-hidden"><span class="bar block h-full bg-brand-500" style="width:0"></span></span><span class="pc w-14 text-end">0/' + total + '</span><button type="button" class="x text-ink-400 hover:text-red-600" aria-label="' + esc(S.stopL) + '">✕</button>'; $('.mx-prog').appendChild(row);
      var stop = false; row.querySelector('.x').onclick = function () { stop = true; };
      var next = function () {
        if (stop || !ids.length) { aiOn = false; row.remove(); if (done || !stop) toast(fmt(S.aiDone, cnt(done, 'nP')) + (fail ? ' · ' + fmt(S.aiFail, cnt(fail, 'nP')) : ''), fail && !done ? 'err' : 'ok'); return load(); }
        var batch = ids.splice(0, 3);
        post({ action: 'ai_tag', rename: 1, 'ids[]': batch }).then(function (j) { done += (j.items || []).length; fail += batch.length - (j.items || []).length;
          if (!j.ok && (j.net || !done)) stop = true; // انقطاع، أو أول دفعة فشلت كلها (غير مربوط، نفد الرصيد): لا فائدة من الإكمال، والرسالة ظهرت
          (j.items || []).forEach(function (it) { var k = st.all.map(function (x) { return x.id; }).indexOf(it.id); if (k >= 0) st.all[k] = it; });
          row.querySelector('.pc').textContent = (done + fail) + '/' + total; row.querySelector('.bar').style.width = ((done + fail) / total * 100) + '%'; items(); paintSel(); pane(); next(); });
      };
      next();
    }
    function helpDialog() {
      var d = document.createElement('dialog'); d.className = 'w-[min(520px,94vw)] p-0 rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl backdrop:bg-ink-900/40';
      var keys = [['Enter', S.hOpen], ['Space', S.hPreview], ['F2', S.rename], ['Del', S.hDel], ['Ctrl+A', S.selAll], ['Ctrl+C / Ctrl+V', S.copy], ['Ctrl+X / Ctrl+V', S.hCut], ['Ctrl+D', S.dupl], ['Ctrl+Z', S.undoK], ['Alt+Enter', S.props], [S.dragCopy, S.copyD], ['Ctrl+F', S.hSearch], ['Ctrl+Shift+N', S.newFolder], ['Backspace', S.up], ['← → ↑ ↓', S.hArrows], ['Shift + ' + S.hClick, S.hRange], ['Ctrl + ' + S.hClick, S.hToggle], ['Ctrl + ' + S.hWheel, S.zoomT], ['F5', S.refresh], ['?', S.helpT]];
      d.innerHTML = '<div class="px-5 h-12 flex items-center border-b border-ink-200"><b class="flex-1 text-sm">⌨ ' + esc(S.helpT) + '</b><button type="button" class="x p-1.5 rounded-lg text-ink-400 hover:bg-ink-100" aria-label="' + esc(S.closeL) + '">✕</button></div><div class="p-4 grid sm:grid-cols-2 gap-x-6 gap-y-1.5 text-[13px]">' + keys.map(function (k) { return '<div class="flex items-center justify-between gap-3"><span class="text-ink-700">' + esc(k[1]) + '</span><kbd class="shrink-0 rounded-md border border-ink-300 border-b-2 bg-ink-50 px-1.5 py-0.5 text-[11px] font-mono" dir="ltr">' + esc(k[0]) + '</kbd></div>'; }).join('') + '</div><p class="px-5 pb-4 text-[11px] text-ink-500">' + esc(S.hTips) + '</p>';
      document.body.appendChild(d); d.querySelector('.x').onclick = function () { d.close(); }; d.addEventListener('close', function () { d.remove(); foc(); }); d.showModal();
    }
    function shareDialog(folder) {
      if (!folder && !bossAll) return;
      var d = document.createElement('dialog'); d.className = 'w-[min(520px,94vw)] p-0 rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl backdrop:bg-ink-900/40';
      d.innerHTML = '<div class="px-5 h-12 flex items-center border-b border-ink-200"><b class="flex-1 text-sm truncate">' + uic('link', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(fmt(S.shareOf, folder ? fpath(folder) : S.title)) + '</b><button type="button" class="x p-1.5 rounded-lg text-ink-400 hover:bg-ink-100" aria-label="' + esc(S.closeL) + '">✕</button></div>'
        + '<div class="p-5 space-y-4 text-sm"><p class="text-xs text-ink-600">' + esc(S.shareHint) + '</p><div class="flex flex-wrap items-end gap-3"><label class="block"><span class="text-xs text-ink-500">' + esc(S.validFor) + '</span><select class="dy input !mt-1 !py-1.5 !w-auto"><option value="1">' + esc(S.d1) + '</option><option value="7" selected>' + esc(S.d7) + '</option><option value="30">' + esc(S.d30) + '</option>' + (bossAll ? '<option value="0">' + esc(S.d0) + '</option>' : '') + '</select></label>'
        + '<label class="flex items-center gap-2 text-xs pb-2"><input type="checkbox" class="dl" checked> ' + esc(S.allowDl) + '</label><button type="button" class="mk btn-primary ms-auto">' + esc(S.makeLink) + '</button></div><p class="dlh text-xs text-amber-700" role="status"></p><div class="ls space-y-2"></div></div>';
      d.querySelector('.dl').onchange = function () { d.querySelector('.dlh').textContent = this.checked ? '' : S.dlHint; };
      document.body.appendChild(d); d.addEventListener('close', function () { d.remove(); foc(); }); d.querySelector('.x').onclick = function () { d.close(); }; d.showModal();
      var list = function () { fetch(M.page + '&ajax=shares&folder=' + encodeURIComponent(folder), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        d.querySelector('.ls').innerHTML = (j.shares || []).map(function (x) { return '<div class="rounded-xl border ' + (x.expired ? 'border-ink-200 opacity-60' : 'border-brand-200 bg-brand-50/50') + ' p-3">' + (x.names && x.names.length ? '<p class="text-xs font-semibold mb-1.5 truncate" dir="auto">' + esc(S.mailLink) + ' <bdi>' + esc(x.names.join('، ')) + '</bdi></p>' : '') + '<div class="flex items-center gap-2"><input readonly aria-label="' + esc(S.shareT) + '" class="flex-1 min-w-0 rounded-lg border border-ink-200 bg-white px-2 py-1 text-[11px]" dir="ltr" value="' + esc(x.url) + '"><button type="button" data-cp="' + esc(x.url) + '" class="btn-ghost !py-1 text-xs">' + esc(S.copy) + '</button>' + (x.mine ? '<button type="button" data-rv="' + x.id + '" class="text-xs text-red-600 hover:underline">' + esc(S.revoke) + '</button>' : '') + '</div>'
          + '<p class="text-[11px] text-ink-500 mt-1.5">' + esc([x.expired ? S.expired : x.exp ? fmt(S.until, when(x.expTs)) : S.d0, x.dl ? S.allowDl : S.viewOnly, fmt(S.views, x.views)].join(' · ')) + '</p></div>'; }).join('') || '<p class="text-xs text-ink-400">' + esc(S.noLinks) + '</p>'; }).catch(function () { d.querySelector('.ls').innerHTML = '<p role="alert" class="text-xs text-red-600">' + esc(S.loadErr) + '</p>'; }); };
      d.querySelector('.mk').onclick = function () { var mk = this, dys = d.querySelector('.dy').value, warn = [folder ? '' : S.shareRootQ, dys === '0' ? S.shareForeverQ : ''].filter(Boolean); (warn.length ? ask(warn.length > 1 ? warn[0].replace(/\s*[^.؟?]*[؟?]\s*$/, '') + ' ' + warn[1] : warn[0], false) : Promise.resolve(true)).then(function (ok) { if (!ok) return; mk.disabled = true; post({ action: 'share_create', folder: folder, days: dys, forever: dys === '0' ? 1 : '', dl: d.querySelector('.dl').checked ? 1 : '' }).then(function (j) { mk.disabled = false; if (!j.ok) return; (navigator.clipboard ? navigator.clipboard.writeText(j.url) : Promise.reject()).then(function () { toast(S.linkCopied, 'ok'); }).catch(function () {}); list(); }); }); };
      d.querySelector('.ls').onclick = function (e) { var cp = e.target.closest('[data-cp]'), rv = e.target.closest('[data-rv]'); if (cp) (navigator.clipboard ? navigator.clipboard.writeText(cp.dataset.cp) : Promise.reject()).then(function () { toast(S.copied, 'ok'); }).catch(function () {}); if (rv) ask(S.revokeQ).then(function (ok) { if (ok) post({ action: 'share_revoke', sid: rv.dataset.rv }).then(list); }); };
      list();
    }
    // محرر الصور: تدوير/قلب/سطوع/تباين/تشبع/مقاس/جودة - بيحفظ نسخة جديدة
    function editor(f) {
      var d = document.createElement('dialog'); d.className = 'w-[min(980px,97vw)] p-0 rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl backdrop:bg-ink-900/50';
      var sl = function (k, l, mn, mx, v, st2) { return '<label class="block"><span class="flex justify-between text-[11px] text-ink-600"><span>' + esc(l) + '</span><span class="v-' + k + '" dir="ltr">' + v + '</span></span><input type="range" data-k="' + k + '" min="' + mn + '" max="' + mx + '" step="' + (st2 || 1) + '" value="' + v + '" class="w-full accent-brand-600"></label>'; };
      d.innerHTML = '<div class="flex items-center px-5 h-12 border-b border-ink-200"><b class="flex-1 text-sm truncate">' + uic('palette', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(S.edit) + ' · ' + esc(f.name) + '</b><button type="button" class="x p-1.5 rounded-lg text-ink-400 hover:bg-ink-100" aria-label="' + esc(S.closeL) + '">✕</button></div>'
        + '<div class="grid md:grid-cols-[minmax(0,1fr)_260px]"><div class="bg-ink-900 grid place-items-center p-3" style="min-height:min(60vh,480px)"><canvas class="cv max-w-full max-h-[60vh]"></canvas></div>'
        + '<div class="p-4 space-y-3 text-[13px] border-s border-ink-200"><div class="grid grid-cols-4 gap-1.5">' + [['rl', '⟲', S.rotL], ['rr', '⟳', S.rotR], ['fh', '⇋', S.flipH], ['fv', '⇅', S.flipV]].map(function (b) { return '<button type="button" data-t="' + b[0] + '" title="' + esc(b[2]) + '" aria-label="' + esc(b[2]) + '" class="btn-ghost !px-0 !py-1.5 text-base">' + b[1] + '</button>'; }).join('') + '</div>'
        + sl('br', S.bright, 50, 150, 100) + sl('ct', S.contrast, 50, 150, 100) + sl('sa', S.satur, 0, 200, 100)
        + '<label class="block"><span class="text-[11px] text-ink-600">' + esc(S.maxW) + '</span><select class="mw input !mt-1 !py-1.5"><option value="0">' + esc(S.orig) + '</option><option value="2048">2048</option><option value="1440">1440</option><option value="1080" selected>1080</option><option value="720">720</option></select></label>'
        + sl('q', S.quality, 50, 95, 85) + '<label class="block"><span class="text-[11px] text-ink-600">' + esc(S.format) + '</span><select class="fm input !mt-1 !py-1.5"><option value="image/jpeg">JPG</option><option value="image/webp">WebP</option><option value="image/png">PNG</option></select></label>'
        + '<p class="est text-[11px] text-ink-500" dir="auto"></p><div class="flex gap-2"><button type="button" class="rs btn-ghost flex-1">' + esc(S.reset) + '</button><button type="button" class="go btn-primary flex-1">' + esc(S.saveCopy) + '</button></div></div></div>';
      document.body.appendChild(d); d.addEventListener('close', function () { d.remove(); if (f.done) f.done(); foc(); }); d.querySelector('.x').onclick = function () { d.close(); }; d.showModal(); d.querySelector('.go').disabled = true;
      if (!('filter' in document.createElement('canvas').getContext('2d'))) ['br', 'ct', 'sa'].forEach(function (k) { d.querySelector('[data-k=' + k + ']').closest('label').style.display = 'none'; }); // متصفح لا يدعمها: لا نعرض مؤشرًا بلا أثر
      var img = new Image(), cv = d.querySelector('.cv'), S2 = { rot: 0, fh: 1, fv: 1, br: 100, ct: 100, sa: 100, q: 85 }, et;
      var render = function (target, maxW) { var w0 = img.naturalWidth, h0 = img.naturalHeight, sw = S2.rot % 180 ? h0 : w0, sh = S2.rot % 180 ? w0 : h0, k = maxW && sw > maxW ? maxW / sw : 1;
        target.width = Math.round(sw * k); target.height = Math.round(sh * k); var c = target.getContext('2d'); if (d.querySelector('.fm').value === 'image/jpeg') { c.fillStyle = '#fff'; c.fillRect(0, 0, target.width, target.height); } c.filter = 'brightness(' + S2.br + '%) contrast(' + S2.ct + '%) saturate(' + S2.sa + '%)';
        c.translate(target.width / 2, target.height / 2); c.rotate(S2.rot * Math.PI / 180); c.scale(S2.fh, S2.fv); var dw = (S2.rot % 180 ? target.height : target.width), dh = (S2.rot % 180 ? target.width : target.height); c.drawImage(img, -dw / 2, -dh / 2, dw, dh); };
      var out = function () { return +d.querySelector('.mw').value; };
      var redraw = function () { if (!img.naturalWidth) return; render(cv, 900); clearTimeout(et); et = setTimeout(function () { var c2 = document.createElement('canvas'); render(c2, out()); c2.toBlob(function (b) { if (b) d.querySelector('.est').textContent = c2.width + '×' + c2.height + ' · ' + size(b.size) + ' (' + S.wasSize + ' ' + size(f.size) + ')'; }, d.querySelector('.fm').value, S2.q / 100); }, 250); };
      img.onload = function () { d.querySelector('.go').disabled = false; redraw(); }; img.onerror = function () { d.close(); toast(S.badFile, 'err'); }; img.src = f.url;
      d.addEventListener('input', function (e) { var k = e.target.dataset.k; if (!k) return; S2[k] = +e.target.value; d.querySelector('.v-' + k).textContent = e.target.value; redraw(); });
      d.addEventListener('change', function (e) { if (e.target.matches('.mw, .fm')) redraw(); });
      d.querySelector('.grid-cols-4').onclick = function (e) { var b = e.target.closest('[data-t]'); if (!b) return; var t = b.dataset.t; if (t === 'rl') S2.rot = (S2.rot + 270) % 360; if (t === 'rr') S2.rot = (S2.rot + 90) % 360; if (t === 'fh') S2.fh *= -1; if (t === 'fv') S2.fv *= -1; redraw(); };
      d.querySelector('.rs').onclick = function () { S2 = { rot: 0, fh: 1, fv: 1, br: 100, ct: 100, sa: 100, q: 85 }; [].forEach.call(d.querySelectorAll('input[type=range]'), function (r) { r.value = S2[r.dataset.k]; d.querySelector('.v-' + r.dataset.k).textContent = r.value; }); redraw(); };
      d.querySelector('.go').onclick = function () {
        var b = this, c2 = document.createElement('canvas'), mime = d.querySelector('.fm').value, ex2 = { 'image/jpeg': 'jpg', 'image/webp': 'webp', 'image/png': 'png' }[mime]; render(c2, out()); b.disabled = true; b.textContent = S.saving;
        c2.toBlob(function (blob) { if (!blob) { b.disabled = false; b.textContent = S.saveCopy; return toast(S.tooBigImg, 'err'); } var nm = f.name.replace(/\.[^.]+$/, '') + '-' + S.editedSuffix + '.' + ex2, fd = new FormData(); fd.append('_csrf', M.csrf); fd.append('action', 'derive'); fd.append('src', f.id); fd.append('name', nm); fd.append('file', blob, nm);
          (f.save ? f.save(blob, nm) : fetch(M.post, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); })).then(function (j) { if (!j.ok) { b.disabled = false; b.textContent = S.saveCopy; return toast(j.error || S.err, 'err'); } d.close(); toast(j.msg || S.edited, 'ok'); if (!f.save) st.sel = ['f' + j.item.id]; if (!f.save) load(); }).catch(function () { b.disabled = false; b.textContent = S.saveCopy; toast(S.err, 'err'); }); }, mime, S2.q / 100);
      };
    }
    /* صور وفيديوهات مجانية: بحث ثم حفظ في المكتبة. في نافذة الاختيار يُحدَّد المضاف تلقائيًا */
    function stockDlg() {
      var d = document.createElement('dialog'), kind = stkK[0], q = '', page = 1, seq = 0, added = [], fold = ''; d.className = 'stk-dlg'; d.setAttribute('aria-label', stkT);
      d.innerHTML = '<div class="stk-h"><div class="flex-1 min-w-0"><b>' + esc(stkT) + '</b><p>' + esc(S.stkSub) + '</p></div><button type="button" class="x" aria-label="' + esc(S.closeL) + '">✕</button></div>'
        + '<form class="stk-f">' + (stkK.length > 1 ? '<div class="stk-tabs">' + stkK.map(function (k) { return '<button type="button" data-sk="' + k + '" aria-pressed="' + (k === kind) + '">' + esc(k === 'video' ? S.videos : S.images) + '</button>'; }).join('') + '</div>' : '')
        + '<input type="search" class="input !mt-0" dir="auto" maxlength="80" placeholder="' + esc(S.stkQ) + '" aria-label="' + esc(S.stkQ) + '"><button class="btn-primary">' + esc(S.stkGo) + '</button></form>'
        + '<div class="stk-b"><div class="stk-g" aria-live="polite"></div><button type="button" class="stk-more btn-ghost" hidden>' + esc(S.stkMore) + '</button></div><div class="stk-ft"><span></span><button type="button" class="done btn-primary">' + esc(S.stkDone) + '</button></div>';
      var g = d.querySelector('.stk-g'), mb = d.querySelector('.stk-more'), cntE = d.querySelector('.stk-ft span');
      var msg = function (t, bad) { g.innerHTML = '<p class="stk-msg' + (bad ? ' bad' : '') + '">' + esc(t) + '</p>'; };
      var call = function (f) { var fd = new FormData(); fd.append('_csrf', M.csrf); Object.keys(f).forEach(function (k) { fd.append(k, f[k]); }); return fetch(M.post, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).catch(function () { return { ok: false, error: S.loadErr }; }); };
      var len = function (n) { return Math.floor(n / 60) + ':' + ('0' + n % 60).slice(-2); };
      function run(more) { var my = ++seq; page = more ? page + 1 : 1; if (!more) msg(S.stkL); mb.disabled = true; if (!more) mb.hidden = true;
        call({ action: 'stock', kind: kind, q: q, page: page }).then(function (j) { if (my !== seq) return; mb.disabled = false; if (!j.ok) { if (more) { page--; return toast(j.error || S.err, 'err'); } return msg(j.error || S.err, 1); }
          var h = j.items.map(function (p) { return '<button type="button" class="stk-i" data-id="' + esc(p.id) + '"' + (p.vid ? ' data-v="' + esc(p.vid) + '"' : '') + ' aria-label="' + esc(S.stkAdd + (p.alt ? ': ' + p.alt : '')) + '"><img src="' + esc(p.thumb) + '" alt="" loading="lazy">' + (p.dur ? '<i dir="ltr">' + len(p.dur) + '</i>' : '') + '<span>+ ' + esc(S.stkAdd) + '</span></button>'; }).join('');
          if (more) g.insertAdjacentHTML('beforeend', h); else if (h) { g.innerHTML = h; d.querySelector('.stk-b').scrollTop = 0; } else msg(S.stkNone); mb.hidden = !j.more; }); }
      d.querySelector('form').addEventListener('submit', function (e) { e.preventDefault(); q = d.querySelector('input').value.trim(); run(false); });
      mb.onclick = function () { run(true); };
      g.addEventListener('error', function (e) { var b = e.target.tagName === 'IMG' && e.target.closest('.stk-i'); if (b) b.remove(); }, true);
      if (window.matchMedia('(hover:hover)').matches) { g.addEventListener('mouseover', function (e) { var b = e.target.closest('.stk-i[data-v]'); if (!b || b.querySelector('video')) return; var v = document.createElement('video'); v.muted = v.loop = v.playsInline = v.autoplay = true; v.src = b.dataset.v; b.insertBefore(v, b.children[1]); });
        g.addEventListener('mouseout', function (e) { var b = e.target.closest('.stk-i[data-v]'); if (!b || b.contains(e.relatedTarget)) return; var v = b.querySelector('video'); if (v) { v.removeAttribute('src'); v.remove(); } }); }
      d.addEventListener('click', function (e) { var t = e.target.closest('[data-sk]'); if (t) { kind = t.dataset.sk; [].forEach.call(d.querySelectorAll('[data-sk]'), function (x) { x.setAttribute('aria-pressed', x === t); }); return run(false); }
        var b = e.target.closest('.stk-i'); if (!b || b.disabled) return; b.disabled = true; b.classList.add('busy');
        call({ action: 'stock_add', kind: kind, id: b.dataset.id }).then(function (j) { b.classList.remove('busy'); if (!j.ok) { b.disabled = false; return toast(j.error || S.err, 'err'); }
          b.classList.add('in'); b.lastChild.textContent = '✓ ' + S.stkIn; added.push('f' + j.item.id); fold = j.item.folder || ''; cntE.textContent = fmt(S.selected, cnt(added.length, 'nF')); if (!d.isConnected) return back(); if (opt.picker && !opt.multiple) return d.close(); toast(S.stkSaved, 'ok'); }); });
      function back() { if (!added.length || !win.isConnected) return; metaAt = 0; go(fold ? { t: 'folder', f: fold } : { t: 'all', f: '' }); st.sel = opt.multiple || !opt.picker ? added.slice() : added.slice(-1); }
      d.querySelector('.x').onclick = d.querySelector('.done').onclick = function () { d.close(); };
      d.addEventListener('close', function (e) { if (e.target !== d) return; seq++; d.remove(); back(); foc(); });
      document.body.appendChild(d); d.showModal(); run(false);
    }
    function finish() {
      var out = selFiles().filter(function (f) { return okKind(f.kind); }); if (!out.length) return; if (!opt.multiple) out = out.slice(0, 1); (P ? P.old(out) : Promise.resolve(true)).then(function (y) { if (y) finish1(out); }); }
    function finish1(out) {
      if (!opt.public) return opt.onDone && opt.onDone(out);
      var b = win.querySelector('[data-cmd=choose]'); if (b) { b.disabled = true; b.textContent = S.preparing; }
      post({ action: 'public', ctx: opt.ctx || 'link', ref: opt.ref || '', 'ids[]': out.map(function (x) { return x.id; }) }).then(function (j) { if (!j.ok) { if (b) { b.disabled = false; b.textContent = S.choose; } return; } out.forEach(function (x) { x.public = j.urls[x.id] || x.public; }); opt.onDone && opt.onDone(out); })
        ;
    }
    load(); setTimeout(function () { if (win.isConnected && !win.contains(document.activeElement)) foc(); }, 50);
    return { reload: load, destroy: off };
  }

  window.Media = {
    drive: drive,
    page: function (el) { Explorer(el, {}); },
    pick: function (o) {
      return new Promise(function (res) {
        var d = document.createElement('dialog'), result = null, ex; d.className = 'w-[min(1180px,97vw)] p-0 rounded-2xl bg-transparent backdrop:bg-ink-900/45 overflow-visible';
        d.innerHTML = '<div class="bd"></div>'; document.body.appendChild(d);
        d.addEventListener('close', function () { if (ex) ex.destroy(); d.remove(); res(result); });
        ex = Explorer(d.querySelector('.bd'), { picker: true, ctx: o.ctx, ref: o.ref, accept: o.accept || 'any', multiple: !!o.multiple, public: o.public !== false, onDone: function (files) { result = files; d.close(); }, onCancel: function () { d.close(); } });
        d.showModal();
      });
    }
  };
})();
