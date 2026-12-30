/* صفحة التكاملات: التصفية، ونوافذ الخدمات (يُحمّل محتواها عند فتحها)، والربط، والاختبار التلقائي */
(function () {
  var D = window.CNX, $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  var grid = $('#intg-grid'), q = $('#intg-q'), ov = $('#intg-overlay'); if (!grid || !D) return;
  var es = function (x) { return String(x == null ? '' : x).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); };
  var base = location.pathname + location.search, put = function (t, v) { return String(t).replace('%s', function () { return v; }); };
  var norm = function (s) { return String(s || '').toLowerCase().replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه').replace(/-/g, ' ').trim(); };

  /* ---------- البحث والتصفية ---------- */
  var U = new URLSearchParams(location.search), cat = U.get('cat') || '', st = U.get('st') || '';
  if (U.get('q')) q.value = U.get('q');
  function mark(sel, v, at) { $$(sel).forEach(function (x) { var on = x.dataset[at] === v; x.classList.toggle('on', on); x.setAttribute('aria-pressed', String(on)); }); }
  function counts() {
    $$('[data-kst]').forEach(function (b) { var k = b.dataset.kst, c = $('b', b); if (!c) return; var n = $$('.intg-card', grid).filter(function (x) { return (!cat || x.dataset.cat === cat) && x.dataset.st === k; }).length; c.textContent = n; b.hidden = !n && k !== 'ok' && k !== 'off' && st !== k; });
  }
  function filter(first) {
    if (st && !$('[data-kst="' + CSS.escape(st) + '"]')) st = ''; if (cat && !$('#intg-cats [data-cat="' + CSS.escape(cat) + '"]')) cat = '';
    var ws = norm(q.value).split(/\s+/).filter(Boolean), n = 0;
    $$('.intg-card', grid).forEach(function (c) { var h = c.__q || (c.__q = norm(c.dataset.q)), show = (!cat || c.dataset.cat === cat) && (!st || c.dataset.st === st) && ws.every(function (w) { return h.indexOf(w) > -1; }); c.classList.toggle('hidden', !show); if (show) n++; });
    $$('.cnx-sec', grid).forEach(function (x) { x.hidden = !$('.intg-card:not(.hidden)', x); });
    $('#intg-empty').classList.toggle('hidden', n > 0); mark('[data-kst]', st, 'kst'); mark('#intg-cats [data-cat]', cat, 'cat'); counts();
    if (first === true) return;
    var u = new URLSearchParams(location.search); [['cat', cat], ['st', st], ['q', q.value.trim()]].forEach(function (x) { if (x[1]) u.set(x[0], x[1]); else u.delete(x[0]); });
    var s = u.toString(); base = location.pathname + (s ? '?' + s : ''); history.replaceState(history.state, '', base + location.hash);
  }
  q.addEventListener('input', filter);
  document.addEventListener('click', function (e) {
    var k = e.target.closest('[data-kst]'), c = e.target.closest('#intg-cats [data-cat]');
    if (k) { st = k.dataset.kst; filter(); } else if (c) { cat = c.dataset.cat; filter(); } else if (e.target.closest('[data-clear]')) { q.value = ''; cat = ''; st = ''; filter(); q.focus(); }
  });
  filter(true);

  /* ---------- تحديث القائمة بعد أي تغيير دون إعادة تحميل الصفحة ---------- */
  function refresh() {
    return fetch(base, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (h) {
      var d = new DOMParser().parseFromString(h, 'text/html'), g = $('#intg-grid', d), t = $('#cnx-top', d); if (!g) return;
      var f = document.activeElement && grid.contains(document.activeElement) ? document.activeElement.dataset.open : '';
      grid.innerHTML = g.innerHTML; if (t) $('#cnx-top').innerHTML = t.innerHTML;
      $$('[data-hs]').forEach(function (x) { var n = $('#' + x.closest('.intg-drawer').id + ' [data-hs]', d); if (n) { x.className = n.className; x.textContent = n.textContent; } });
      filter(true); if (f) { var b = $('[data-open="' + f + '"]', grid); if (b) b.focus({ preventScroll: true }); }
    }).catch(function () {});
  }

  /* ---------- النوافذ ---------- */
  var cur = null, back = null, stale = false, busy = 0;
  function dirty(d) { return !!d && $$('[data-cn-save] input:not([type=hidden]):not([type=checkbox])', d).some(function (i) { return i.value !== i.defaultValue; }); }
  function load(d, keepScroll) {
    var k = d.dataset.drawer, b = $('[data-body]', d); if (!b) return Promise.resolve();
    var sc = $('[data-scroll]', b), top = keepScroll && sc ? sc.scrollTop : 0, op = keepScroll ? $$('details', b).map(function (x) { return x.open; }) : null;
    return fetch(D.du + encodeURIComponent(k), { credentials: 'same-origin' }).then(function (r) { if (!r.ok || r.redirected) throw 0; return r.text(); }).then(function (h) {
      b.innerHTML = h; d.dataset.ready = '1'; var s = $('[data-scroll]', b); if (keepScroll && s) { $$('details', b).forEach(function (x, i) { if (op[i] && !x.classList.contains('cnd-add')) x.open = true; }); s.scrollTop = top; } wire(b);
    }).catch(function () { b.innerHTML = '<div class="cnd-msg bad cnd-err" role="alert"><b>' + es(D.net) + '</b> <button type="button" class="btn-ghost" data-again>' + es(D.retry) + '</button></div>'; $('[data-again]', b).onclick = function () { load(d); }; });
  }
  function open(key, how) {
    var d = document.getElementById('drawer-' + key); if (!d || cur === d) return;
    if (cur) hide(true);
    if (!d.contains(document.activeElement)) back = document.activeElement && document.activeElement !== document.body ? document.activeElement : $('[data-open="' + key + '"]', grid);
    cur = d; d.inert = false; d.classList.remove('translate-x-full', 'rtl:-translate-x-full'); d.classList.add('shadow-2xl');
    ov.classList.remove('opacity-0', 'pointer-events-none'); document.body.style.overflow = 'hidden';
    if (how === 'push') history.pushState({ cnx: 1 }, '', base + '#' + key); else if (how === 'swap') history.replaceState(history.state, '', base + '#' + key);
    var foc = function () { if (cur !== d) return; var f = window.innerWidth > 640 && !$('.cnd-add', d) && $$('.cnd-form input:not([type=hidden])', d).filter(function (x) { return x.offsetParent; })[0] || $('[data-close]', d); if (f && !(d.contains(document.activeElement) && /INPUT|SELECT/.test(document.activeElement.tagName))) f.focus({ preventScroll: true }); };
    var p = d.dataset.ready ? Promise.resolve() : load(d); setTimeout(foc, 260); p.then(function () { setTimeout(foc, 280); });
    return p;
  }
  function hide(swap) {
    if (!cur) return; var d = cur; d.inert = true; d.classList.add('translate-x-full', 'rtl:-translate-x-full'); d.classList.remove('shadow-2xl'); cur = null;
    if (d.querySelector('[data-body]')) delete d.dataset.ready; // تُقرأ من جديد عند الفتح التالي
    if (swap) return;
    ov.classList.add('opacity-0', 'pointer-events-none'); document.body.style.overflow = '';
    if (back) { var b = back.isConnected ? back : back.dataset && back.dataset.open && $('[data-open="' + back.dataset.open + '"]', grid); if (b) b.focus({ preventScroll: true }); }
    if (stale) { stale = false; refresh(); }
  }
  function ask() { return dirty(cur) ? window.fxAsk(D.lose, { danger: true, ok: D.loseOk }) : Promise.resolve(true); }
  function close() {
    if (!cur || busy) return; ask().then(function (y) { if (!y || !cur) return;
      if (history.state && history.state.cnx) { hide(); skip = true; history.back(); } else { hide(); history.replaceState(null, '', base); } });
  }
  var skip = false;
  window.addEventListener('popstate', function () { // زر الرجوع يغلق النافذة ولا يخرج من الصفحة
    if (skip) { skip = false; return; }
    var k = location.hash.slice(1), d = k && document.getElementById('drawer-' + k);
    if (d) { open(k); return; }
    if (!cur) return; var was = cur.dataset.drawer;
    if (dirty(cur)) { history.pushState({ cnx: 1 }, '', base + '#' + was); close(); } else hide();
  });
  document.addEventListener('click', function (e) { var b = e.target.closest('[data-open]'); if (b && b.closest('#intg')) open(b.dataset.open, 'push'); else if (e.target.closest('.intg-drawer [data-close]')) close(); });
  ov.addEventListener('click', close);
  document.addEventListener('keydown', function (e) {
    if ($('dialog[open]')) return;
    if (e.key === 'Escape' && cur) { e.preventDefault(); close(); }
    if (e.key === 'Tab' && cur) { var fs = $$('a[href],button:not([disabled]),input:not([type=hidden]):not([disabled]),select:not([disabled]),textarea,summary', cur).filter(function (x) { return x.offsetParent !== null; }), a = fs[0], z = fs[fs.length - 1], n = document.activeElement; if (!fs.length) return; if (!cur.contains(n) || (e.shiftKey && n === a) || (!e.shiftKey && n === z)) { e.preventDefault(); (e.shiftKey ? z : a).focus(); } }
    if (!cur && e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) { e.preventDefault(); q.focus(); }
  });
  window.addEventListener('beforeunload', function (e) { if (dirty(cur) && !busy) { e.preventDefault(); e.returnValue = ''; } });

  /* ---------- إرسال واحد لكل طلبات الصفحة ---------- */
  function send(fd) {
    fd.append('ajax', '1');
    return fetch(D.u, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) { try { return JSON.parse(t); } catch (x) { return { ok: false, error: D.net }; } }, function () { return { ok: false, error: D.net }; });
  }
  function status(id, ok, text, at) {
    var s = $('[data-ct-st="' + id + '"]'), a = $('[data-ct-at="' + id + '"]');
    if (s) { s.className = 'text-xs mt-1 ' + (ok === null ? 'text-ink-500' : ok ? 'text-lime-700' : 'text-red-600'); s.textContent = (ok === null ? '⟳ ' : ok ? '✓ ' : '✕ ') + text; }
    if (a && at) a.textContent = at;
  }

  /* ---------- الاختبار التلقائي: اثنان معًا على الأكثر، وتُحدَّث القائمة مرة واحدة إن تغيّرت حالة ---------- */
  (function () {
    var i = 0, left = D.due.length, diff = false, tk = $('meta[name=csrf-token]').content; if (!left) return;
    function next() { if (i >= D.due.length) return; var x = D.due[i++], fd = new FormData(); fd.append('_csrf', tk); fd.append('provider', x[0]); fd.append('cid', x[1]); fd.append('action', 'retest');
      send(fd).then(function (j) { if (j.at) { status(x[1], !!j.ok, j.ok ? j.info || D.works : put(D.fail, j.error || ''), put(D.at, j.at)); if (!!j.ok !== x[2]) diff = true; } if (--left === 0 && diff) refresh(); next(); }); }
    next(); next();
  })();

  /* ---------- محتوى النافذة ---------- */
  var PF = [['anthropic', /^sk-ant-/], ['openrouter', /^sk-or-/], ['gemini', /^AIza/], ['zernio', /^sk_/], ['openai', /^sk-(?!an-)/]], GU = /^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i;
  document.addEventListener('click', function (e) {
    var r = e.target.closest('.intg-drawer [data-reveal]'); if (r) { var i = r.parentNode.querySelector('input'); i.type = i.type === 'password' ? 'text' : 'password'; r.setAttribute('aria-pressed', String(i.type === 'text')); r.classList.toggle('text-brand-600'); return; }
    var c = e.target.closest('[data-cpy]'); if (!c) return; var o = c.textContent, done = function () { c.textContent = D.copied; setTimeout(function () { c.textContent = o; }, 1500); }, sel = function () { var g = document.createRange(); g.selectNodeContents(c.parentNode.querySelector('code')); var s = getSelection(); s.removeAllRanges(); s.addRange(g); }; if (navigator.clipboard) navigator.clipboard.writeText(c.dataset.cpy).then(done, sel); else sel();
  });
  function wire(b) {
    $$('select', b).forEach(finder);
    $$('form', b).forEach(function (f) { if (f.hasAttribute('data-cn-save')) form(f); });
    $$('[data-as]', b).forEach(function (x) { x.addEventListener('change', function () { x.form.requestSubmit(); }); if (x.tagName === 'SELECT') x.__v = x.value; });
  }
  /* فصل خدمة النشر: عدد المنشورات المجدولة يُجلب عند الضغط ويُضاف إلى سؤال التأكيد */
  window.addEventListener('submit', function (e) { var f = e.target, u = f.getAttribute('data-sched'), b = $('button', f); if (!u) return; e.preventDefault(); e.stopImmediatePropagation(); if (b.disabled) return; b.disabled = true; f.setAttribute('aria-busy', 'true');
    var go = function (s) { if (!f.isConnected || !f.hasAttribute('data-sched')) return; f.removeAttribute('data-sched'); if (s) f.setAttribute('data-confirm', f.getAttribute('data-confirm') + ' ' + s); b.disabled = false; f.removeAttribute('aria-busy'); f.requestSubmit(b); }, c = new AbortController(), k = setTimeout(function () { c.abort(); }, 8000);
    fetch(u, { credentials: 'same-origin', signal: c.signal }).then(function (r) { return r.json(); }).then(function (j) { clearTimeout(k); go(j.t); }).catch(function () { go(''); }); }, true);
  /* الأفعال الصغيرة (تشغيل، موديل، فصل، اختبار…): تُنفّذ داخل النافذة */
  $$('.intg-drawer [data-body]').forEach(function (box) { box.addEventListener('submit', function (e) {
    var f = e.target; if (e.defaultPrevented || f.hasAttribute('data-cn-save') || f.hasAttribute('data-no-ajax')) return;
    e.preventDefault(); e.stopImmediatePropagation(); if (f.dataset.cxBusy) return; f.dataset.cxBusy = '1';
    var d = f.closest('.intg-drawer'), act = f.elements.action.value, fd = new FormData(f), els = $$('button,select,input:not([type=hidden])', f), btn = $('button', f), sw = btn && btn.hasAttribute('data-switch'), h = btn && !sw ? btn.innerHTML : '';
    els.forEach(function (x) { x.disabled = true; }); f.setAttribute('aria-busy', 'true');
    if (h) btn.innerHTML = '<i class="ucm-spin"></i> ' + es(act === 'retest' ? D.ing : D.saving);
    if (act === 'retest') status(f.dataset.autotest, null, D.ing);
    send(fd).then(function (j) {
      delete f.dataset.cxBusy; f.removeAttribute('aria-busy'); els.forEach(function (x) { x.disabled = false; }); if (h) btn.innerHTML = h;
      if (act === 'retest') { status(f.dataset.autotest, !!j.ok, j.ok ? j.info || D.works : put(D.fail, j.error || D.net), j.at ? put(D.at, j.at) : ''); refresh(); return; }
      if (!j.ok) { $$('select', f).forEach(function (x) { if (x.__v != null) x.value = x.__v; }); if (window.fxToast) window.fxToast(j.error || D.net, 'error'); if (act === 'tier') load(d, true); return; }
      if (window.fxToast) window.fxToast(j.msg || D.svd, 'success');
      load(d, true); refresh();
    });
  }); });

  /* قائمة موديلات طويلة: خانة بحث فوقها */
  function finder(s) {
    if (s.options.length < 15 || s.disabled) return;
    var i = document.createElement('input'), all = $$('option', s); i.type = 'search'; i.className = 'input cnd-find'; i.placeholder = D.find; i.setAttribute('aria-label', D.find); i.dir = 'auto'; i.dataset.nodirty = '1';
    s.parentNode.insertBefore(i, s);
    i.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); s.focus(); } });
    i.addEventListener('input', function () { var w = i.value.toLowerCase().split(/\s+/).filter(Boolean), v = s.value; s.textContent = '';
      var m = all.filter(function (o) { var t = o.textContent.toLowerCase(); return o.value === v || w.every(function (x) { return t.indexOf(x) > -1; }); }); m.forEach(function (o) { s.appendChild(o); }); s.value = v; s.size = w.length ? Math.min(8, Math.max(2, m.length)) : 1; if (s.size < 2) s.removeAttribute('size'); });
  }

  /* نموذج الربط أو التعديل */
  function form(f) {
    var pv = f.elements.provider.value, msg = $('[data-msg]', f), hint = $('[data-hint]', f), btn = $('button.btn-primary', f), key = f.elements['f[api_key]'], txt = btn.textContent, edit = !!f.elements.cid;
    function say(k, h) { msg.hidden = !k; msg.className = 'cnd-msg ' + (k || ''); msg.innerHTML = h || ''; }
    function note(l, t, ok) { var x = $('.cnd-req,.cnd-good', l), i = $('input,select', l); if (x) x.remove(); if (ok) i.removeAttribute('aria-invalid'); else if (t) i.setAttribute('aria-invalid', 'true'); if (t) l.insertAdjacentHTML('beforeend', '<span class="' + (ok ? 'cnd-good' : 'cnd-req') + '">' + es(t) + '</span>'); }
    // خانة تظهر لاختيار معيّن فقط (رابط السيرفر الخاص)
    var only = $$('[data-only]', f), sync = function () { only.forEach(function (l) { var p = l.dataset.only.split('|'), c = f.elements['f[' + p[0] + ']'], on = c && c.value === p[1], i = $('input', l); l.hidden = !on; i.required = on; }); }; sync(); f.addEventListener('change', sync);
    f.addEventListener('input', function (e) { var x = e.target; if (x.removeAttribute) { x.removeAttribute('aria-invalid'); var m = x.closest('label') && $('.cnd-req', x.closest('label')); if (m) m.remove(); } if (msg.className.indexOf('bad') > -1) say();
      if (key && hint && x === key) { var v = key.value.trim(), h = PF.filter(function (p) { return p[1].test(v); })[0], other = h && h[0] !== pv && D.names[h[0]] && PF.some(function (p) { return p[0] === pv; }); hint.hidden = !other; hint.innerHTML = other ? es(put(D.other, D.names[h[0]])) + ' <button type="button" data-swap="' + h[0] + '">' + es(put(D.go, D.names[h[0]])) + '</button>' : ''; } });
    f.addEventListener('click', function (e) {
      var sw = e.target.closest('[data-swap]'); if (sw) { var v = key.value; key.value = ''; hint.hidden = true; var o = open(sw.dataset.swap, 'swap'); if (o) o.then(function () { var t = $('#cnf-' + sw.dataset.swap); if (t && t.elements['f[api_key]']) { var ad = t.closest('.cnd-add'); if (ad) ad.open = true; t.elements['f[api_key]'].value = v; } }); return; }
      var ps = e.target.closest('[data-ps]'); if (ps) { var p = JSON.parse(ps.dataset.ps); $$('[data-ps]', f).forEach(function (x) { x.classList.toggle('on', x === ps); x.setAttribute('aria-pressed', String(x === ps)); }); Object.keys(p).forEach(function (k) { f.elements['f[' + k + ']'].value = p[k]; }); f.elements[p.host ? 'f[user]' : 'f[host]'].focus(); } });
    var ck = $$('[data-guid],[data-notguid]', f);
    function chk(l) { var i = $('input', l), v = i.value.trim(); if (!v || (edit && v === i.defaultValue)) { note(l); return true; }
      if (l.dataset.notguid) { var b = GU.test(v); note(l, b ? l.dataset.notguid : ''); return !b; }
      if (!GU.test(v) && !(l.dataset.fld === 'tenant' && /^[a-z0-9][a-z0-9.-]*\.[a-z]{2,}$/i.test(v))) { note(l, D.guid); return false; }
      var dup = ck.some(function (o) { return o !== l && o.hasAttribute('data-guid') && $('input', o).value.trim().toLowerCase() === v.toLowerCase(); }); note(l, dup ? D.same : D.okv, !dup); return !dup; }
    ck.forEach(function (l) { var i = $('input', l); i.addEventListener('change', function () { ck.forEach(chk); }); i.addEventListener('paste', function () { setTimeout(function () { i.value = i.value.trim(); ck.forEach(chk); }, 0); }); });
    f.addEventListener('submit', function (e) { e.preventDefault(); e.stopImmediatePropagation(); if (btn.disabled) return; say();
      $$('.cnd-req', f).forEach(function (x) { x.remove(); });
      var miss = $$('[required]', f).filter(function (x) { return !x.value.trim(); });
      if (miss.length) { miss.forEach(function (x) { note(x.closest('label'), D.req); }); var dt = miss[0].closest('details'); if (dt) dt.open = true; miss[0].focus(); return; }
      var wr = ck.filter(function (l) { return !chk(l); }); if (wr.length) { $('input', wr[0]).focus(); return; }
      var fd = new FormData(f), d = f.closest('.intg-drawer'); btn.disabled = true; busy++; btn.innerHTML = '<i class="ucm-spin"></i> ' + es(D.ing);
      send(fd).then(function (j) { busy--; btn.disabled = false; btn.textContent = txt;
        if (!j.ok) { var bl = j.field && $('[data-fld="' + CSS.escape(j.field) + '"]', f);
          if (bl) { note(bl, j.error); var od = bl.closest('.cnd-opt'); if (od) od.open = true; $('input,select', bl).focus({ preventScroll: true }); bl.scrollIntoView({ block: 'center' }); return; }
          say('bad', '<b>' + es(D.bad) + '</b><span><bdi>' + es(j.error || D.net) + '</bdi></span>'); msg.scrollIntoView({ block: 'nearest' }); return; }
        stale = true; var u = D.uses[pv] || [], b = $('[data-body]', d);
        b.innerHTML = '<div class="flex-1 overflow-y-auto p-5"><div class="cnd-ok" role="status" tabindex="-1"><i><svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></i><h4>' + es(j.edit ? D.saved : put(D.ok, D.names[pv])) + '</h4>' + (j.info ? '<p><bdi>' + es(j.info) + '</bdi></p>' : '') + (!j.edit && u.length ? '<div class="cnx-uses"><b>' + es(D.now) + '</b><ul>' + u.map(function (x) { return '<li>✓ ' + es(x) + '</li>'; }).join('') + '</ul></div>' : '') + '<button type="button" class="btn-primary" data-close>' + es(D.done) + '</button></div></div>';
        var hs = $('[data-hs]', d); if (hs) { hs.className = 'cnx-s ok'; hs.textContent = D.con; } $('.cnd-ok', b).focus({ preventScroll: true }); });
    });
  }

  if (location.hash.length > 1) { try { open(decodeURIComponent(location.hash.slice(1))); } catch (x) {} }
})();
