/* تقييمات العملاء: فلترة وبحث فوري، نسبة الرد، ردود جاهزة بالتقييم، تحليل الذكاء الاصطناعي، مسودات ردود جماعية (مفيش إرسال تلقائي)، تنقل سريع */
(function () {
  var X = window.RVX; if (!X || document.body.dataset.rvUx) return; document.body.dataset.rvUx = '1'; var S = X.s;
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  var fmt = function (s) { var a = [].slice.call(arguments, 1); return String(s || '').replace(/%s/g, function () { return a.length ? a.shift() : ''; }); };
  var toast = function (m, k) { (window.aiToast || function () {})(m, k); };
  var cards = $$('.rv-card'), tools = $('#rv-tools'); if (!tools) return;
  var state = { f: '', star: 0, q: '' }, focusI = -1;
  var fire = function (el) { el.dispatchEvent(new Event('input', { bubbles: true })); };

  // ---- الأرقام
  var un = [], oldest = '';
  function nums() {
    un = cards.filter(function (c) { return c.dataset.replied === '0'; });
    var o = un.filter(function (c) { return Date.parse(c.dataset.at); }).sort(function (a, b) { return Date.parse(a.dataset.at) - Date.parse(b.dataset.at); })[0]; oldest = o ? o.dataset.day : '';
    var k = $('#rv-k-un'), r = $('#rv-k-rate'); if (k) { k.textContent = un.length; k.classList.toggle('text-amber-700', un.length > 0); } if (r && cards.length) r.textContent = Math.round((cards.length - un.length) / cards.length * 100) + '%';
    var od = $('#rv-old'); if (od) od.textContent = oldest ? fmt(S.oldest, oldest) : '';
  }
  nums(); if (!cards.length) return;
  tools.innerHTML = '<div class="flex flex-wrap items-center gap-2 mb-3">' + (X.canAi ? '<button type="button" id="rv-themes" class="btn-ghost text-sm">' + uic('spark', 'w-4 h-4 inline-block align-[-3px]') + ' ' + esc(S.themes) + '</button>' + (un.length && X.canReply ? '<button type="button" id="rv-drafts" class="btn-ghost text-sm">' + uic('spark', 'w-4 h-4 inline-block align-[-3px]') + ' ' + esc(S.drafts) + '</button>' : '') : '') + '<span id="rv-old" class="text-xs text-ink-500 ms-auto"></span></div>'
    + '<div id="rv-ai" class="hidden mb-4"></div>'
    + '<div class="msgx-rvt sticky top-0 z-10 bg-ink-50/95 backdrop-blur py-2 mb-3 flex flex-wrap items-center gap-2"><input id="rv-q" type="search" class="input !mt-0 !h-9 !py-0 w-64 text-sm" placeholder="' + esc(S.search) + '" aria-label="' + esc(S.search) + '">'
    + [['', S.all], ['un', S.unreplied], ['neg', S.negative], ['pos', S.positive], ['ph', S.photos]].map(function (c) { return '<button type="button" data-f="' + c[0] + '" class="rv-chip rounded-full text-xs px-3 py-1.5 border"></button>'; }).join('')
    + '<span id="rv-n" role="status" class="text-xs text-ink-500 ms-auto"></span><span class="text-[11px] text-ink-500 hidden md:inline">' + esc(S.keys) + '</span></div>';
  var flt = $('#rv-filter'); if (flt) { flt.classList.remove('mb-3'); $('#rv-n').before(flt); } // صف تصفية واحد
  var labels = { '': S.all, un: S.unreplied, neg: S.negative, pos: S.positive, ph: S.photos };
  var count = function (f) { return cards.filter(function (c) { return match(c, f, 0, ''); }).length; };
  function match(c, f, star, q) { var r = +c.dataset.rating;
    if (f === 'un' && c.dataset.replied !== '0') return false; if (f === 'neg' && !(r && r <= 2)) return false; if (f === 'pos' && r < 4) return false; if (f === 'ph' && c.dataset.photos !== '1') return false;
    if (star && r !== star) return false; if (q && c.dataset.q.indexOf(q) < 0) return false; return true; }
  function apply() {
    var n = 0; cards.forEach(function (c) { var ok = match(c, state.f, state.star, state.q); c.style.display = ok ? '' : 'none'; if (ok) n++; });
    $$('.rv-chip', tools).forEach(function (b) { var on = b.dataset.f === state.f; b.className = 'rv-chip rounded-full text-xs px-3 py-1.5 border ' + (on ? 'bg-brand-600 text-white border-brand-600' : 'border-ink-200 text-ink-700 bg-white hover:bg-ink-50'); b.setAttribute('aria-pressed', on); b.textContent = labels[b.dataset.f] + ' ' + count(b.dataset.f); });
    $$('.rv-bar').forEach(function (b) { b.classList.toggle('bg-brand-50', +b.dataset.star === state.star); b.classList.toggle('ring-1', +b.dataset.star === state.star); b.classList.toggle('ring-brand-300', +b.dataset.star === state.star); });
    $('#rv-n').textContent = n + ' / ' + cards.length;
    var e = $('#rv-empty'); if (!e && cards.length) { e = document.createElement('div'); e.id = 'rv-empty'; e.className = 'ds-state'; e.innerHTML = '<div class="ds-state-text">' + esc(S.empty) + '</div>'; $('#rv-list').appendChild(e); } if (e) e.classList.toggle('hidden', n > 0);
  }
  document.addEventListener('click', function (e) {
    var f = e.target.closest('[data-f]'), bar = e.target.closest('.rv-bar');
    if (f) { state.f = state.f === f.dataset.f && f.dataset.f ? '' : f.dataset.f; apply(); }
    if (bar) { e.preventDefault(); var n = +bar.dataset.star; state.star = state.star === n ? 0 : n; apply(); }
  });
  $('#rv-q').addEventListener('input', function () { state.q = this.value.trim().toLowerCase(); apply(); });
  apply();

  nums();

  // ---- ردود جاهزة (محفوظة للشركة) + «التالي بلا رد» داخل كل نموذج
  var tpls = X.tpls || [], bars = [];
  function api(o) { var fd = new FormData(); fd.append('_csrf', X.csrf); fd.append('ajax', '1'); Object.keys(o).forEach(function (k) { fd.append(k, o[k]); }); return fetch(X.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function setTpls(j) { if (!j.ok) return toast(j.error || S.aiErr, 'err'); tpls = j.tpls; bars.forEach(function (d) { d(); }); return true; }
  var ask = function (m, o) { return window.fxAsk ? fxAsk(m, o) : Promise.resolve(confirm(m)); };
  var first = function (n) { return String(n || '').trim().split(/\s+/)[0]; };
  cards.forEach(function (c) {
    var form = document.getElementById(c.dataset.form); if (!form) return; var ta = $('textarea', form);
    var bar = document.createElement('div'); bar.className = 'rv-tplbar flex flex-wrap items-center gap-1.5 mt-2'; form.appendChild(bar);
    var drawT = function () { var r = +c.dataset.rating || 5, rel = tpls.slice().sort(function (a, b) { return Math.abs(a.r - r) - Math.abs(b.r - r); }).slice(0, 4);
      bar.innerHTML = '<span class="text-[11px] text-ink-500">' + esc(S.tpl) + ':</span>' + (rel.length ? rel.map(function (x) { return '<span class="inline-flex items-center rounded-full border border-ink-200 bg-white"><button type="button" data-tpl="' + esc(x.id) + '" class="max-w-[14rem] truncate text-[11px] ps-2.5 py-1.5" title="' + esc(x.t) + '">' + esc(x.t.replace(/\{name\}/g, S.nameTok).slice(0, 40)) + '</button><button type="button" data-tdel="' + esc(x.id) + '" class="w-7 h-7 text-ink-500 hover:text-red-700" aria-label="' + esc(S.tplDel) + '">✕</button></span>'; }).join('') : '<span class="text-[11px] text-ink-500">' + esc(S.tplNone) + '</span>')
        + '<button type="button" class="rv-save text-[11px] link ms-auto min-h-[32px]">+ ' + esc(S.tplSave) + '</button>' + (c.dataset.replied === '0' ? '<button type="button" class="rv-next text-[11px] link min-h-[32px]">' + esc(S.nextUn) + '</button>' : ''); };
    bars.push(drawT); drawT();
    var openForm = function () { if (form.classList.contains('msgx-on')) return; form.classList.add('msgx-on'); ta.rows = 3; };
    form.addEventListener('focusin', openForm); ta.addEventListener('input', openForm);
    bar.addEventListener('click', function (e) {
      var t = e.target.closest('[data-tpl]'), dl = e.target.closest('[data-tdel]');
      if (t) { var x = tpls.filter(function (y) { return y.id === t.dataset.tpl; })[0]; if (!x) return; var put = function () { ta.value = x.t.replace(/\{name\}/g, first(c.dataset.name)); ta.focus(); fire(ta); }; if (ta.value.trim() && ta.value !== ta.defaultValue) ask(S.overQ).then(function (ok) { if (ok) put(); }); else put(); }
      if (dl) ask(S.tplDelQ, { danger: true }).then(function (ok) { if (ok) api({ action: 'tpl_del', id: dl.dataset.tdel }).then(setTpls, function () { toast(S.fail, 'err'); }); });
      if (e.target.closest('.rv-save') && ta.value.trim()) { var nm = first(c.dataset.name), tx = ta.value.trim(); if (nm.length > 1) tx = tx.split(nm).join('{name}'); api({ action: 'tpl_save', text: tx, rating: +c.dataset.rating || 5 }).then(function (j) { if (setTpls(j)) toast(S.tplSaved, 'ok'); }, function () { toast(S.fail, 'err'); }); }
      if (e.target.closest('.rv-next')) jumpNext(c);
    });
    // الإرسال يحدّث بطاقة هذا التقييم فقط، فلا تضيع مسودات البطاقات الأخرى
    var box = $('.rv-reply', c), del = $('.rv-del', c);
    var send = function (f) {
      if (f.dataset.busy) return; f.dataset.busy = '1'; var b = $('button:not([type=button])', f), fd = new FormData(f); fd.append('ajax', '1'); b.disabled = true; b.setAttribute('aria-busy', 'true');
      fetch(X.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        delete f.dataset.busy; b.disabled = false; b.removeAttribute('aria-busy'); if (!j.ok) return toast(j.error || S.fail, 'err'); toast(j.message, 'ok');
        var on = !j.deleted; c.dataset.replied = on ? '1' : '0'; $('.rv-need', c).classList.toggle('hidden', on); box.classList.toggle('hidden', !on); form.classList.toggle('hidden', on);
        $('.rv-rtext', c).textContent = j.text || ''; $('.rv-rdate', c).textContent = j.date || ''; $('[name=had]', form).value = on ? '1' : ''; ta.value = ta.defaultValue = j.text || ''; ta.classList.remove('ring-2', 'ring-brand-200');
        var tag = $('.rv-dtag', form); if (tag) tag.remove(); $('button.btn-primary', form).textContent = on ? S.save : S.reply; drawT(); nums(); apply();
      }).catch(function () { delete f.dataset.busy; b.disabled = false; b.removeAttribute('aria-busy'); toast(S.fail, 'err'); });
    };
    [form, del].forEach(function (f) { if (f) f.addEventListener('submit', function (e) { if (e.defaultPrevented) return; e.preventDefault(); send(f); }); });
    var tg = $('[data-toggle]', c); if (tg) tg.addEventListener('click', function () { form.classList.toggle('hidden'); if (!form.classList.contains('hidden')) ta.focus(); });
  });
  window.addEventListener('beforeunload', function (e) { if (cards.some(function (c) { var f = document.getElementById(c.dataset.form), t = f && $('textarea', f); return t && t.value.trim() && t.value !== t.defaultValue; })) { e.preventDefault(); e.returnValue = ''; } });
  function jumpNext(from) { var vis = cards.filter(function (c) { return c.style.display !== 'none'; }), list = vis.filter(function (c) { return c.dataset.replied === '0'; }), i = list.indexOf(from), nx = list[i + 1] || list[0]; if (!nx || nx === from) return; focusCard(vis.indexOf(nx)); var f = document.getElementById(nx.dataset.form); if (f) { f.classList.remove('hidden'); $('textarea', f).focus({ preventScroll: true }); } }
  function focusCard(i) { var vis = cards.filter(function (c) { return c.style.display !== 'none'; }); if (!vis.length) return; focusI = Math.max(0, Math.min(vis.length - 1, i)); cards.forEach(function (c) { c.classList.remove('ring-2', 'ring-brand-400'); }); var c = vis[focusI]; c.classList.add('ring-2', 'ring-brand-400'); c.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
  document.addEventListener('keydown', function (e) {
    if (/INPUT|TEXTAREA|SELECT/.test(e.target.tagName) || e.target.isContentEditable || document.querySelector('dialog[open]') || e.ctrlKey || e.metaKey || e.altKey) return;
    var vis = cards.filter(function (c) { return c.style.display !== 'none'; });
    if (e.key === 'j') focusCard(focusI + 1); else if (e.key === 'k') focusCard(focusI - 1);
    else if (e.key === 'r' && vis[focusI]) { e.preventDefault(); var f = document.getElementById(vis[focusI].dataset.form); if (f) { f.classList.remove('hidden'); $('textarea', f).focus(); } }
    else if (e.key === 'n') { var nx = vis.filter(function (c, i) { return i > focusI && c.dataset.replied === '0'; })[0] || vis.filter(function (c) { return c.dataset.replied === '0'; })[0]; if (nx) { focusCard(vis.indexOf(nx)); } }
  });

  // ---- الذكاء الاصطناعي
  function post(action, reviews) { var fd = new FormData(); fd.append('_csrf', X.csrf); fd.append('action', action); fd.append('reviews', JSON.stringify(reviews)); return fetch(X.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  var pack = function (list) { return list.map(function (c) { return { id: c.dataset.id, rating: +c.dataset.rating, name: c.dataset.name, text: c.dataset.text }; }); };
  var aiBox = $('#rv-ai');
  var th = $('#rv-themes'); if (th) th.onclick = function () {
    th.disabled = true; aiBox.classList.remove('hidden'); aiBox.innerHTML = '<div class="card p-5 text-sm text-ink-500">' + uic('spark', 'w-4 h-4 inline-block align-[-3px]') + ' ' + esc(S.working) + '</div>';
    post('ai_themes', pack(cards.filter(function (c) { return c.dataset.text; }))).then(function (j) {
      th.disabled = false; if (!j.ok) { aiBox.innerHTML = '<div class="card p-4 text-sm text-red-700">' + esc(S.aiErr + ': ' + (j.error || '')) + '</div>'; return; }
      var r = j.r || {}, list = function (arr, tone, withFix) { return '<ul class="space-y-2">' + (arr || []).slice(0, 5).map(function (x) { return '<li class="rounded-lg ' + tone + ' p-2.5"><div class="flex justify-between gap-2"><b>' + esc(x.theme) + '</b><span class="text-[11px] opacity-70">' + esc(fmt(S.times, x.count || 0)) + '</span></div>' + (x.quote ? '<p class="text-xs opacity-80 mt-1">«' + esc(x.quote) + '»</p>' : '') + (withFix && x.fix ? '<p class="text-xs mt-1">↳ ' + esc(x.fix) + '</p>' : '') + '</li>'; }).join('') + '</ul>'; };
      aiBox.innerHTML = '<div class="card p-5 space-y-4 text-sm"><p class="font-semibold text-ink-900">' + uic('spark', 'w-4 h-4 inline-block align-[-3px]') + ' ' + esc(r.verdict || '') + '</p><p class="text-xs text-ink-500">' + esc(S.scope) + '</p><div class="grid md:grid-cols-2 gap-4"><div><div class="text-xs font-semibold text-lime-800 mb-2">' + esc(S.praise) + '</div>' + list(r.praise, 'bg-lime-50 text-lime-900') + '</div><div><div class="text-xs font-semibold text-red-700 mb-2">' + esc(S.complaints) + '</div>' + list(r.complaints, 'bg-red-50 text-red-900', true) + '</div></div>'
        + ((r.actions || []).length ? '<div><div class="text-xs font-semibold text-ink-700 mb-1">' + esc(S.actions) + '</div><ol class="list-decimal ps-5 space-y-0.5 text-ink-800">' + r.actions.slice(0, 5).map(function (a) { return '<li>' + esc(a) + '</li>'; }).join('') + '</ol></div>' : '') + '</div>';
    }).catch(function () { th.disabled = false; aiBox.innerHTML = '<div class="card p-4 text-sm text-red-700">' + esc(S.aiErr) + '</div>'; });
  };
  var dr = $('#rv-drafts'); if (dr) dr.onclick = function () {
    var todo = cards.filter(function (c) { return c.dataset.replied === '0'; }).slice(0, 12); dr.disabled = true; dr.textContent = S.writing;
    post('ai_drafts', pack(todo)).then(function (j) {
      dr.disabled = false; dr.textContent = S.drafts; if (!j.ok) return toast(j.error || S.aiErr, 'err');
      var n = 0; ((j.r || {}).drafts || []).forEach(function (d) { var c = cards.filter(function (x) { return x.dataset.id === String(d.id); })[0]; if (!c || !d.reply) return; var f = document.getElementById(c.dataset.form); if (!f) return; f.classList.remove('hidden'); var ta = $('textarea', f); if (!ta.value.trim()) { ta.value = d.reply; n++; f.classList.add('msgx-on'); ta.rows = 3; ta.classList.add('ring-2', 'ring-brand-200'); if (!$('.rv-dtag', f)) f.insertAdjacentHTML('afterbegin', '<span class="rv-dtag inline-block mb-1 text-[11px] rounded bg-brand-100 text-brand-800 px-1.5">' + esc(S.draft) + '</span>'); } });
      toast(fmt(S.draftsDone, n), 'ok'); state.f = 'un'; state.star = 0; state.q = ''; $('#rv-q').value = ''; apply();
    }).catch(function () { dr.disabled = false; dr.textContent = S.drafts; toast(S.aiErr, 'err'); });
  };
})();
