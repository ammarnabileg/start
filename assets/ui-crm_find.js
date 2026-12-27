/* البحث عن أشخاص في Apollo: فلاتر، نتائج بصفحات، كشف بالجملة، وبحوث محفوظة */
(function () {
  var D = window.FD; if (!D) return;
  var $ = function (id) { return document.getElementById(id); };
  var T = D.tr, form = $('fd-form'), list = $('fd-list'), rv = $('fd-reveal'), all = $('fd-all'), go = $('fd-go'), people = [], page = 1, seq = 0, left = +D.left || 0, busy = false, active = null, MAX = 25;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  function num(n) { return Number(n || 0).toLocaleString('en-US'); }
  function post(fd) { fd.append('_csrf', D.csrf); return fetch(D.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }); }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
  function no() { toast(T.err, 'error'); }
  function ask(m, o) { return window.fxAsk ? fxAsk(m, o || {}).then(function (v) { return o && o.input != null ? v : v !== false && v !== null; }) : Promise.resolve(o && o.input != null ? prompt(m) : confirm(m)); }
  function setLeft(v) { if (v == null) return; left = +v; $('fd-left').textContent = left; }
  // آخر فلاتر لهذا العضو في هذه الشركة فقط
  try { localStorage.removeItem('fd-f'); var saved = JSON.parse(localStorage.getItem(D.store) || 'null'); if (saved) fillForm(saved); } catch (e) {}
  function skeleton() { var r = ''; for (var i = 0; i < 6; i++) r += '<div class="flex items-center gap-3 px-4 py-3 animate-pulse"><div class="w-4 h-4 rounded bg-ink-100"></div><div class="w-9 h-9 rounded-full bg-ink-100"></div><div class="flex-1 space-y-1.5"><div class="h-3 w-1/3 rounded bg-ink-100"></div><div class="h-2.5 w-1/4 rounded bg-ink-100"></div></div></div>'; return '<span class="sr-only" role="status">' + esc(T.searching) + '</span>' + r; }
  function load(on) { busy = on; list.setAttribute('aria-busy', on ? 'true' : 'false'); if (go) go.disabled = on; if (on) { list.innerHTML = skeleton(); people = []; nav(0); count(); } }
  function state(icon, msg, sub, retry) { list.innerHTML = '<div class="ds-state' + (retry ? ' ds-state--error' : '') + '"' + (retry ? ' role="alert"' : '') + '><div class="ds-state-ico">' + ic(icon, 'w-7 h-7') + '</div><div class="ds-state-title">' + esc(msg) + '</div>' + (sub ? '<div class="ds-state-text" dir="auto">' + esc(sub) + '</div>' : '') + (retry ? '<div class="ds-state-actions"><button type="button" class="btn-ghost" data-retry>' + esc(T.retry) + '</button></div>' : '') + '</div>'; count(); }
  function count() { var c = [].slice.call(list.querySelectorAll('.fd-c')), n = c.filter(function (x) { return x.checked; }).length;
    all.disabled = !c.length; all.checked = !!c.length && n === c.length; all.indeterminate = n > 0 && n < c.length;
    if (!rv) return; rv.disabled = !n || busy || left <= 0; rv.title = left <= 0 ? T.left0 : ''; rv.textContent = T.reveal.replace('%s', n); }
  function draw() {
    if (!people.length) return state('search', T.none);
    var G = 'md:grid-cols-[20px_minmax(0,2fr)_minmax(0,1.6fr)_minmax(0,1fr)_120px]';
    list.innerHTML = '<div class="hidden md:grid ' + G + ' gap-3 px-4 py-2 bg-ink-50 text-[11px] font-medium text-ink-600"><span></span><span>' + esc(T.hPerson) + '</span><span>' + esc(T.hCompany) + '</span><span>' + esc(T.hPlace) + '</span><span>' + esc(T.hData) + '</span></div>' +
      people.map(function (p, i) {
        var ini = (p.name || '?').trim().split(/\s+/).map(function (w) { return w.charAt(0); }).slice(0, 2).join('').toUpperCase(), can = D.canReveal && !p.lead, tag = can ? 'label' : 'div';
        var data = (p.has_email ? '<span class="inline-flex items-center gap-1 text-xs px-2 py-0.5 rounded-full bg-ink-100 text-ink-700">' + ic('mail', 'w-3 h-3') + esc(T.email) + '</span>' : '') + (p.has_phone ? '<span class="inline-flex items-center gap-1 text-xs px-2 py-0.5 rounded-full bg-lime-100 text-lime-800">' + ic('phone', 'w-3 h-3') + esc(T.phone) + '</span>' : '');
        return '<' + tag + ' class="grid grid-cols-[20px_minmax(0,1fr)] ' + G + ' items-center gap-3 px-4 py-2.5 transition ' + (p.lead ? 'bg-lime-50/60' : can ? 'hover:bg-ink-50 cursor-pointer' : '') + '">' +
          (can ? '<input type="checkbox" class="fd-c rounded" data-i="' + i + '" aria-label="' + esc(T.pick.replace('%s', p.name || '')) + '">' : '<span class="text-lime-700">' + (p.lead ? ic('check', 'w-4 h-4') : '') + '</span>') +
          '<div class="flex items-center gap-3 min-w-0"><div class="w-9 h-9 rounded-full bg-brand-600 text-white text-xs font-bold grid place-items-center shrink-0" aria-hidden="true">' + esc(ini) + '</div>' +
            '<div class="min-w-0"><div class="font-medium text-ink-900 truncate" dir="auto">' + esc(p.name) + '</div><div class="text-xs text-ink-500 truncate" dir="auto">' + esc(p.title) + '</div>' +
            '<div class="md:hidden text-xs text-ink-600 truncate" dir="auto">' + esc([p.company, p.city].filter(Boolean).join(' · ')) + '</div><div class="md:hidden flex flex-wrap gap-1 mt-1">' + data + '</div>' +
            (p.lead > 0 ? '<a class="text-xs text-lime-800 font-semibold hover:underline" href="' + esc(D.leads.replace(/lead=0/, 'lead=' + (+p.lead))) + '">' + esc(T.inLeads) + '</a>' : p.lead ? '<span class="text-xs text-ink-500">' + esc(T.locked) + '</span>' : '') + '</div></div>' +
          '<div class="hidden md:block min-w-0"><div class="text-sm text-ink-800 truncate" dir="auto">' + esc(p.company || '-') + '</div><div class="text-[11px] text-ink-500 truncate">' + esc([p.industry, p.size ? num(p.size) + ' ' + T.emp : ''].filter(Boolean).join(' · ')) + '</div></div>' +
          '<div class="hidden md:block text-xs text-ink-600 truncate" dir="auto">' + esc(p.city || '') + '</div>' +
          '<div class="hidden md:flex flex-wrap gap-1">' + data + '</div></' + tag + '>';
      }).join('');
    count();
  }
  function nav(total) { var pages = Math.min(100, Math.ceil((total || 0) / 25)); // Apollo: 100 صفحة كحد أقصى
    $('fd-prev').classList.toggle('hidden', !total || page <= 1); $('fd-next').classList.toggle('hidden', !total || page >= pages || people.length < 25);
    $('fd-page').textContent = pages > 1 ? num(page) + ' / ' + num(pages) : ''; }
  function fail(r) { state('x', r && r.plan ? T.plan : (r && r.error || T.err), r && r.plan ? r.error : '', true); $('fd-total').textContent = T.all; nav(0); }
  function search(pg, filters) {
    page = Math.max(1, Math.min(100, pg || 1)); var my = ++seq, fd;
    if (pg === 1 || !active) { active = []; new FormData(form).forEach(function (v, k) { active.push([k, v]); });
      try { var o = {}; active.forEach(function (x) { (o[x[0]] = o[x[0]] || []).push(x[1]); }); localStorage.setItem(D.store, JSON.stringify(o)); } catch (e) {} }
    fd = new FormData(); active.forEach(function (x) { fd.append(x[0], x[1]); }); // الصفحة التالية بنفس فلاتر البحث المعروض
    fd.append('action', 'search'); fd.append('page', page); load(true);
    post(fd).then(function (r) { if (my !== seq) return; load(false); if (!r.ok) return fail(r);
      people = r.people || []; setLeft(r.left); $('fd-total').textContent = r.total ? T.total.replace('%s', num(r.total)) : T.all; draw(); nav(r.total);
      if (page > 1) list.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    }).catch(function () { if (my !== seq) return; load(false); fail(); });
  }
  /* ---------- البحوث المحفوظة ---------- */
  var sv = $('fd-saved');
  function fillForm(f) {
    [].forEach.call(form.elements, function (el) { if (el.type === 'checkbox') el.checked = false; else if (el.name) el.value = ''; }); // تفريغ كامل: reset كان يعيد فلاتر الشركة الافتراضية
    Object.keys(f || {}).forEach(function (k) { var v = f[k], b = k.replace(/\[\]$/, ''); [].forEach.call(form.elements, function (el) { if (el.name !== b && el.name !== b + '[]') return; if (el.type === 'checkbox') el.checked = [].concat(v || []).map(String).indexOf(el.value) > -1; else el.value = Array.isArray(v) ? (el.name === k && v.length === 1 ? v[0] : v.join(', ')) : (v || ''); }); });
  }
  function drawSaved() {
    var l = D.searches || [];
    sv.innerHTML = !l.length ? '' : '<h2 class="text-xs font-medium text-ink-600 mb-2">' + esc(T.saved) + '</h2><div class="flex flex-wrap gap-2">' + l.map(function (s) {
      return '<div class="inline-flex items-center gap-1.5 rounded-xl border ' + (s.new_count ? 'border-lime-300 bg-lime-50' : 'border-ink-200 bg-white') + ' ps-3 pe-1 py-1 text-sm" data-s="' + s.id + '">' +
        '<button type="button" class="fd-s-load font-medium text-ink-800 hover:underline min-h-[32px]" title="' + esc(T.load) + (s.run_at ? ' · ' + esc(T.last.replace('%s', s.run_at)) : '') + '">' + esc(s.name) + '</button>' +
        (s.new_count ? '<button type="button" class="fd-s-new rounded-full bg-lime-700 text-white text-[11px] font-bold px-2 py-0.5">' + esc(T.newN.replace('%s', num(s.new_count))) + '</button>' : '<span class="text-[11px] text-ink-500">' + esc(T.noNew) + '</span>') +
        '<button type="button" class="fd-s-run text-ink-500 hover:text-ink-800 p-1.5" title="' + esc(T.run) + '" aria-label="' + esc(T.runL.replace('%s', s.name)) + '">' + ic('refresh', 'w-4 h-4') + '</button>' +
        (s.can ? '<button type="button" class="fd-s-del text-ink-500 hover:text-red-600 p-1.5" aria-label="' + esc(T.delL.replace('%s', s.name)) + '">' + ic('x', 'w-4 h-4') + '</button>' : '') + '</div>';
    }).join('') + '</div>';
  }
  function byS(id) { return (D.searches || []).filter(function (x) { return x.id === id; })[0]; }
  sv.addEventListener('click', function (e) {
    var b = e.target.closest('button'), box = e.target.closest('[data-s]'); if (!box || !b) return; var id = +box.dataset.s, s = byS(id), fd = new FormData(); if (!s) return; fd.append('id', id);
    if (b.matches('.fd-s-load')) { fillForm(s.filters); search(1); return; }
    if (b.matches('.fd-s-del')) { ask(T.del, { danger: true }).then(function (ok) { if (!ok) return; fd.append('action', 'del_search'); b.disabled = true; return post(fd).then(function (r) { b.disabled = false; if (!r.ok) return toast(r.error || T.err, 'error'); D.searches = r.searches; drawSaved(); }); }).catch(function () { b.disabled = false; no(); }); return; }
    if (b.matches('.fd-s-run')) { fd.append('action', 'run_search'); b.disabled = true; box.classList.add('animate-pulse'); post(fd).then(function (r) { box.classList.remove('animate-pulse'); b.disabled = false; if (!r.ok) return toast(r.error || T.err, 'error'); D.searches = r.searches; drawSaved(); toast(T.upd + ' ' + (r['new'] ? T.newN.replace('%s', r['new']) : T.noNew)); }).catch(function () { box.classList.remove('animate-pulse'); b.disabled = false; no(); }); return; }
    if (b.matches('.fd-s-new')) {
      fillForm(s.filters); active = null; page = 1; fd.append('action', 'show_new'); var my = ++seq; load(true);
      post(fd).then(function (r) { if (my !== seq) return; load(false); if (!r.ok) return fail(r);
        people = r.people || []; setLeft(r.left); if (r.searches) { D.searches = r.searches; drawSaved(); }
        $('fd-total').textContent = T.newOnly.replace('%s', s.name) + ' · ' + people.length; draw(); nav(0);
      }).catch(function () { if (my !== seq) return; load(false); fail(); });
    }
  });
  $('fd-save').addEventListener('click', function () { var b = this;
    ask(T.askName, { input: '' }).then(function (n) { n = (n || '').trim(); if (!n) return;
      var fd = new FormData(form); fd.append('action', 'save_search'); fd.append('name', n); b.disabled = true;
      return post(fd).then(function (r) { b.disabled = false; if (!r.ok) return toast(r.error || T.err, 'error'); D.searches = r.searches; drawSaved(); }); }).catch(function () { b.disabled = false; no(); });
  });
  drawSaved();
  $('fd-look').addEventListener('click', function () { var b = this, fd = new FormData(); fd.append('action', 'lookalike'); b.disabled = true;
    post(fd).then(function (r) { b.disabled = false; if (!r.ok) return toast(r.error || T.lookNo, 'info'); fillForm(r.filters); toast((r.basis === 'won' ? T.lookWon : T.lookWarm).replace('%s', r.n)); }).catch(function () { b.disabled = false; no(); });
  });
  form.addEventListener('submit', function (e) { e.preventDefault(); if (!busy) search(1); });
  $('fd-prev').addEventListener('click', function () { search(page - 1); });
  $('fd-next').addEventListener('click', function () { search(page + 1); });
  list.addEventListener('change', count);
  list.addEventListener('click', function (e) { if (e.target.closest('[data-retry]')) search(active ? page : 1); });
  all.addEventListener('change', function () { var on = this.checked; list.querySelectorAll('.fd-c').forEach(function (c) { c.checked = on; }); count(); });
  if (rv) rv.addEventListener('click', function () {
    var pick = [].map.call(list.querySelectorAll('.fd-c:checked'), function (c) { return people[+c.dataset.i]; });
    if (!pick.length) return; if (pick.length > MAX) return toast(T.max, 'error');
    ask(T.confirm.replace('%s', pick.length), { danger: false }).then(function (ok) { if (!ok) return;
      var my = seq, fd = new FormData(), ln = $('fd-list-name'); busy = true; rv.disabled = true; rv.textContent = T.revealing;
      fd.append('action', 'reveal'); fd.append('list', ln ? ln.value.trim() : ''); fd.append('people', JSON.stringify(pick.map(function (p) { return { id: p.id, company: p.company, country: p.country }; })));
      return post(fd).then(function (r) { busy = false; if (!r.ok) { count(); return toast(r.error || T.err, 'error'); }
        var n = 0; pick.forEach(function (p) { var v = r.done && r.done[p.id]; if (v) { p.lead = v; if (v > 0) n++; } });
        setLeft(r.left); if (my === seq) draw(); else count();
        var m = [n ? T.done.replace('%s', n) : '', r.skip ? T.skipped.replace('%s', r.skip) : '', r.error || ''].filter(Boolean).join(' '); if (m) toast(m, r.error ? 'error' : n ? 'success' : 'info');
      }); }).catch(function () { busy = false; count(); no(); });
  });
  count();
})();
