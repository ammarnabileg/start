/* تبويب الأدوار: محرر واحد يُملأ من الدور المختار. الحفظ من نموذج role_save نفسه، والخادم هو من يقرر ما يُمنح */
(function () {
  var R = document.getElementById('roles'); if (!R || !R.dataset.cfg) return;
  var C = JSON.parse(R.dataset.cfg), T = C.T, $ = function (i) { return document.getElementById(i); }, F = $('rl-form'), nameI = F.elements.name, KEY = 'rl-sel';
  function all(q, r) { return [].slice.call((r || R).querySelectorAll(q)); }
  function fmt(s, a, b) { return s.replace('%1', a).replace('%2', b).replace('%s', a); }
  var rows = {}, secs = all('.rl-sec').map(function (s) { return { el: s, open: false, tg: s.querySelector('.rl-tg'), sw: s.querySelector('.rl-all'), ps: s.querySelector('.rl-ps'), n: s.querySelector('.rl-n') }; });
  function norm(s) { return String(s).toLowerCase().replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/\s+/g, ' ').trim(); }
  secs.forEach(function (s) { s.rows = all('.rl-p', s.el).map(function (l) { var x = { k: l.dataset.k, el: l, i: l.querySelector('input'), why: l.querySelector('.rl-why'), no: l.hasAttribute('data-no') }; x.s = norm(s.tg.querySelector('b').textContent + ' ' + l.textContent); return rows[x.k] = x; }); });
  var keys = Object.keys(rows), cur = null, base = {}, baseN = '', auto = {}, touched = false, leaving = false, lastAct = '';
  function has(k) { return rows[k] && rows[k].i.checked; }
  function parents(k) { return Object.keys(C.with).filter(function (p) { return C.with[p].indexOf(k) > -1 && has(p); }); }
  function ask(m, ok) { return window.fxAsk(m, { ok: ok, cancel: T.stay, danger: true }); }
  function say(m, k) { if (window.fxToast) window.fxToast(m, k); }
  function names(l) { return l.map(function (k) { return C.l[k] || k; }).join(T.sep); }

  // المرتبطة تُفعَّل مع أصلها. ما فعّله الأصل وحده يتوقف بتوقفه، وما اختاره المستخدم بنفسه يبقى
  function link() {
    var add = [], again = true;
    while (again) { again = false; Object.keys(C.with).forEach(function (p) { if (has(p)) C.with[p].forEach(function (k) { if (rows[k] && !has(k)) { rows[k].i.checked = true; auto[k] = 1; add.push(k); again = true; } }); }); }
    again = true; while (again) { again = false; Object.keys(auto).forEach(function (k) { if (has(k) && !parents(k).length) { rows[k].i.checked = false; delete auto[k]; again = true; } }); }
    return add;
  }
  function diff() { var d = keys.filter(function (k) { return has(k) !== !!base[k]; }); return { p: d, n: d.length + (nameI.value.trim() !== baseN ? 1 : 0), risk: d.filter(function (k) { return has(k) && C.risk.indexOf(k) > -1; }).length }; }
  function dirty() { return !!cur && !cur.ro && diff().n > 0; }

  function paint() {
    var on = 0; secs.forEach(function (s) { var n = 0, can = 0; s.rows.forEach(function (x) { if (x.i.checked) n++; if (!x.no) can++;
        var p = parents(x.k), nd = !p.length && x.i.checked && !cur.ro ? (C.needs[x.k] || []).filter(function (k) { return !has(k); }) : [];
        x.el.classList.toggle('on', x.i.checked); x.el.classList.toggle('lk', !!p.length); x.why.classList.toggle('warn', !!nd.length); x.why.hidden = !p.length && !nd.length; x.why.textContent = '';
        if (p.length) x.why.textContent = fmt(T.auto, C.l[p[0]]);
        else if (nd.length) { x.why.textContent = fmt(T.need, names(nd)) + ' '; if (!nd.some(function (k) { return rows[k].no; })) { var b = document.createElement('button'); b.type = 'button'; b.className = 'link'; b.textContent = T.needGo; b.dataset.need = nd.join(' '); x.why.appendChild(b); } } });
      on += n; s.n.textContent = fmt(T.of, n, s.rows.length); s.n.classList.toggle('z', !n); s.sw.checked = n > 0 && n >= can; s.sw.indeterminate = n > 0 && n < can; s.sw.disabled = !!cur.ro || !can; });
    $('rl-tot').textContent = fmt(T.of, on, keys.length);
    var d = diff(), y = dirty(), st = F.querySelector('.rl-st'), sv = F.querySelector('[data-rl-save]');
    $('rl-bar').hidden = !!cur.ro; $('rl-bar').classList.toggle('on', y);
    st.textContent = cur.k ? (d.n ? fmt(T.chg, d.n) : T.none) : (on ? fmt(T.pick, on) : T.pick0);
    if (d.risk) { var em = document.createElement('em'); em.className = 'rl-risk'; em.textContent = fmt(T.sens, d.risk); st.appendChild(document.createTextNode(' ')); st.appendChild(em); }
    sv.textContent = cur.k ? T.save : T.create; sv.disabled = !y; F.querySelector('[data-rl-undo]').hidden = !y;
    all('.rl-item').forEach(function (b) { b.querySelector('.rl-dot').hidden = !(y && C.roles[b.dataset.r] === cur); });
  }
  function filter() {
    var q = norm($('rl-q').value), on = $('rl-on').getAttribute('aria-pressed') === 'true', f = !!q || on, any = false, w = q.split(' ');
    secs.forEach(function (s) { var n = 0; s.rows.forEach(function (x) { var ok = (!on || x.i.checked) && w.every(function (z) { return x.s.indexOf(z) > -1; }); x.el.hidden = !ok; if (ok) n++; });
      s.el.hidden = !n; if (n) any = true; var o = f || s.open; s.ps.hidden = !o; s.tg.setAttribute('aria-expanded', o ? 'true' : 'false'); s.sw.style.visibility = f ? 'hidden' : ''; }); // مفتاح القسم يشمل ما لا تعرضه التصفية، فيُخفى معها
    $('rl-empty').hidden = any; $('rl-fold').hidden = f; $('rl-fold').textContent = secs.every(function (s) { return s.open; }) ? T.shutAll : T.openAll;
  }
  function clearFilter() { $('rl-q').value = ''; $('rl-on').setAttribute('aria-pressed', 'false'); filter(); }
  function set(list) { auto = {}; var no = 0; keys.forEach(function (k) { var y = list.indexOf(k) > -1; if (y && rows[k].no && !cur.ro) { y = false; no++; } rows[k].i.checked = y; }); link(); touched = false; return no; }
  function tplOff() { all('[data-tpl]').forEach(function (b) { b.setAttribute('aria-pressed', 'false'); }); if ($('rl-from')) $('rl-from').value = ''; }

  function load(r) {
    cur = r || { k: '', id: 0, n: '', p: [], ro: '' }; F.elements.role_id.value = cur.id; nameI.value = baseN = cur.n; set(cur.p);
    base = {}; keys.forEach(function (k) { if (has(k)) base[k] = 1; });
    var ro = !!cur.ro, h = F.querySelector('.rl-title'), sv = F.querySelector('[data-rl-save]'), del = F.querySelector('[data-rl-del]');
    keys.forEach(function (k) { rows[k].i.disabled = ro || rows[k].no; });
    F.querySelector('.rl-name').hidden = ro; h.hidden = !ro; h.firstChild.textContent = cur.n; $('rl-ro').hidden = !ro; $('rl-ro').querySelector('span').textContent = cur.ro;
    F.querySelector('[data-rl-copy]').hidden = !cur.k || cur.k === 'owner' || !C.canNew; del.hidden = !cur.k || ro; del.setAttribute('data-confirm', cur.del || '');
    if (cur.ask) sv.setAttribute('data-confirm', cur.ask); else sv.removeAttribute('data-confirm');
    $('rl-start').hidden = !!cur.k; tplOff(); clearFilter();
    all('.rl-item').forEach(function (b) { var y = C.roles[b.dataset.r] === cur; b.classList.toggle('on', y); if (y) b.setAttribute('aria-current', 'true'); else b.removeAttribute('aria-current'); });
    R.classList.toggle('rl-isnew', !cur.k); R.classList.toggle('rl-ro-on', ro); paint();
  }
  function narrow() { return matchMedia('(max-width:900px)').matches; }
  function show() { compare(false); if (R.classList.contains('rl-open')) return; R.classList.add('rl-open'); if (narrow()) { try { history.pushState({ rl: 1 }, '', location.href); } catch (e) {} R.scrollIntoView({ block: 'start' }); } }
  function pick(r) { // الدور نفسه: لا يُعاد تحميله فوق تعديلات لم تُحفظ
    if (cur && (r ? r === cur : !cur.k)) { show(); return Promise.resolve(true); }
    return (dirty() ? ask(T.leave, T.leaveOk) : Promise.resolve(true)).then(function (y) { if (!y) return false; load(r); show(); if (!r && !narrow()) nameI.focus({ preventScroll: true }); return true; });
  }
  function fill(p, n) { var old = nameI.value.trim(), no = set(p); if (!old || old === fill.n) nameI.value = fill.n = n; clearFilter(); paint(); if (no) say(fmt(T.skip, no), 'info'); }
  function refill(go, off) { (touched ? window.fxAsk(T.refill, { ok: T.refillOk }) : Promise.resolve(true)).then(function (y) { if (y) go(); else if (off) off(); }); }

  function compare(y) { var b = $('rl-cmp-b'); b.setAttribute('aria-pressed', y ? 'true' : 'false'); b.querySelector('[data-a]').hidden = y; b.querySelector('[data-b]').hidden = !y; $('rl-cmp').hidden = !y; $('rl-body').hidden = y; }
  function matrix() { var df = $('rl-diff'), d = !!df && df.getAttribute('aria-pressed') === 'true', any = false;
    all('#rl-cmp tbody').forEach(function (t) { var b = t.querySelector('.rl-mg button'), o = d || b.dataset.o === '1', n = 0; all('.rl-mp', t).forEach(function (r) { var ok = !d || r.hasAttribute('data-df'); if (ok) n++; r.hidden = !o || !ok; }); t.hidden = !n; if (n) any = true; b.setAttribute('aria-expanded', o ? 'true' : 'false'); }); $('rl-same').hidden = any; }

  R.addEventListener('change', function (e) {
    var x = rows[e.target.value], s = secs.filter(function (z) { return z.sw === e.target; })[0];
    if (e.target.id === 'rl-from') { var v = e.target.value, r = C.roles[v]; if (v) refill(function () { tplOff(); $('rl-from').value = v; fill(r.p, fmt(T.copy, r.n)); }, function () { e.target.value = ''; }); return; }
    if (s) { var y = e.target.checked; s.rows.forEach(function (z) { if (!z.no) { z.i.checked = y; if (y) delete auto[z.k]; } }); touched = true; link(); paint(); return; }
    if (!x || e.target !== x.i) return; touched = true;
    if (!x.i.checked) { var p = parents(x.k); if (p.length) { x.i.checked = true; say(fmt(T.lock, C.l[p[0]]), 'info'); return paint(); } }
    delete auto[x.k]; var add = link(); if (add.length) say(fmt(T.joined, names(add)), 'info'); paint();
  });
  nameI.addEventListener('input', paint); $('rl-q').addEventListener('input', filter);
  F.addEventListener('keydown', function (e) { if (e.key !== 'Enter' || e.target.tagName !== 'INPUT' || e.isComposing) return; if (e.target !== nameI) e.preventDefault(); else { e.preventDefault(); if (dirty()) F.requestSubmit(F.querySelector('[data-rl-save]')); } }); // Enter لا يصل إلى زر الحذف، وهو أول زر إرسال في النموذج
  R.addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return; var d = b.dataset;
    if (b.classList.contains('rl-item')) pick(C.roles[d.r]);
    else if (d.rlOpen !== undefined) pick(C.roles[d.rlOpen]);
    else if ('rlNew' in d) pick(null);
    else if ('rlBack' in d) { if (history.state && history.state.rl) history.back(); else R.classList.remove('rl-open'); }
    else if ('rlCopy' in d) { var r = cur; pick(null).then(function (y) { if (y) fill(r.p, fmt(T.copy, r.n)); }); }
    else if ('rlUndo' in d) load(cur.k ? cur : null);
    else if (d.tpl !== undefined) refill(function () { tplOff(); b.setAttribute('aria-pressed', 'true'); fill(C.tpl[d.tpl].p, C.tpl[d.tpl].n); });
    else if (d.need) { e.preventDefault(); d.need.split(' ').forEach(function (k) { rows[k].i.checked = true; delete auto[k]; }); touched = true; link(); paint(); }
    else if (b.classList.contains('rl-tg')) { if ($('rl-fold').hidden) return; var s = secs[b.parentNode.parentNode.dataset.g]; s.open = !s.open; filter(); }
    else if (b.id === 'rl-fold') { var o = !secs.every(function (z) { return z.open; }); secs.forEach(function (z) { z.open = o; }); filter(); }
    else if (b.id === 'rl-on') { b.setAttribute('aria-pressed', b.getAttribute('aria-pressed') === 'true' ? 'false' : 'true'); filter(); }
    else if (b.id === 'rl-clr') { clearFilter(); $('rl-q').focus(); }
    else if (b.id === 'rl-cmp-b') compare(b.getAttribute('aria-pressed') !== 'true');
    else if (b.id === 'rl-diff') { b.setAttribute('aria-pressed', b.getAttribute('aria-pressed') === 'true' ? 'false' : 'true'); matrix(); }
    else if (b.closest('.rl-mg')) { d.o = d.o === '1' ? '' : '1'; matrix(); }
  });

  // بعد الحفظ تُعاد الصفحة ويُفتح الدور نفسه. الخطأ يُبقي ما في النموذج كما هو
  F.addEventListener('submit', function (e) { lastAct = (e.submitter && e.submitter.value) || 'role_save'; });
  document.addEventListener('fx:saved', function (e) { if (e.detail !== F) return; leaving = true; try { sessionStorage.setItem(KEY, lastAct === 'role_delete' ? '' : nameI.value.trim().replace(/\s+/g, ' ')); } catch (x) {} });
  addEventListener('popstate', function () { if (narrow()) R.classList.remove('rl-open'); });
  addEventListener('beforeunload', function (e) { if (!leaving && !window.noDraft && dirty()) { e.preventDefault(); e.returnValue = ''; } }); // إغلاق النافذة أو تحديثها: لا يسمح المتصفح إلا بسؤاله هو
  document.addEventListener('click', function (e) { // روابط المنصة: بنافذة المنصة
    var a = e.target.closest && e.target.closest('a[href]'); if (!a || leaving || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || (a.target && a.target !== '_self') || a.hasAttribute('download')) return;
    var u; try { u = new URL(a.href, location.href); } catch (x) { return; } if (!/^http/.test(u.protocol) || u.href.split('#')[0] === location.href.split('#')[0] || !dirty()) return;
    e.preventDefault(); e.stopImmediatePropagation(); ask(T.leave, T.leaveOk).then(function (y) { if (y) { leaving = true; a.click(); } });
  }, true);

  var want = null; try { want = sessionStorage.getItem(KEY); sessionStorage.removeItem(KEY); } catch (e) {}
  secs[0].open = true; load(C.roles.filter(function (r) { return want && r.n === want; })[0] || C.roles[1] || (C.canNew ? null : C.roles[0]));
})();
