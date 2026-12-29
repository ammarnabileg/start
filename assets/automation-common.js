/* المشترك بين «الردود التلقائية» و«المحادثات التلقائية»: القائمة والتصفية، التشغيل الفوري، شرائح الكلمات، المطابقة، حماية التعديلات، الاختصارات */
window.AuCommon = function (X) {
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  var toast = function (m, ok) { if (window.aiToast) aiToast(m, ok ? 'ok' : undefined); };
  /* يطابق acr_norm في app/modules/ai_cmrules.php */
  function norm(t) { return String(t).toLowerCase().replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه').trim(); }
  function match(kws, mode, text) {
    if (!kws.length) return { any: true };
    var t = norm(text);
    for (var i = 0; i < kws.length; i++) {
      var k = norm(kws[i]); if (!k) continue;
      if (mode === 'exact' ? t === k : mode === 'word' ? new RegExp('(^|[^\\p{L}\\p{N}])' + k.replace(/[.*+?^${}()|[\]\\\/-]/g, function (c) { return c === '-' ? '\\x2d' : '\\' + c; }) + '($|[^\\p{L}\\p{N}])', 'u').test(t) : t.indexOf(k) > -1) return { kw: kws[i] };
    }
    return null;
  }

  /* ---------- القائمة ---------- */
  var filt = 'all', kind = 'all', q = $('#au-q'), items = function () { return $$('.au-item'); };
  function apply() {
    var v = q ? norm(q.value) : '', n = 0, all = items(), c = { all: all.length, active: 0, paused: 0, draft: 0 };
    all.forEach(function (it) {
      if (c[it.dataset.st] != null) c[it.dataset.st]++;
      var hit = (!v || it.dataset.q.indexOf(v) > -1) && (filt === 'all' || it.dataset.st === filt) && (kind === 'all' || it.dataset.kind === kind);
      it.style.display = hit ? '' : 'none'; if (hit) n++;
    });
    var em = $('#au-empty'); if (em) em.classList.toggle('hidden', n > 0 || !all.length);
    var vis = $('#au-vis'); if (vis) vis.textContent = all.length ? n + ' / ' + all.length : '';
    $$('#au-f [data-n]').forEach(function (s) { s.textContent = c[s.dataset.n]; });
  }
  function press(box, attr, val) { $$('[data-' + attr + ']', box).forEach(function (b) { if (b.tagName !== 'BUTTON') return; var on = b.dataset[attr] === val; b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); }); }
  function setF(v) { filt = v; press($('#au-f'), 'f', v); apply(); }
  function setK(v) { kind = v; if ($('#au-k')) press($('#au-k'), 'k', v); apply(); }
  if (q) q.addEventListener('input', apply);
  $$('#au-f [data-f]').forEach(function (b) { b.addEventListener('click', function () { setF(b.dataset.f); }); });
  $$('#au-k [data-k]').forEach(function (b) { b.addEventListener('click', function () { setK(b.dataset.k); }); });
  var clr = $('#au-clear'); if (clr) clr.addEventListener('click', function () { if (q) { q.value = ''; q.focus(); } setF('all'); setK('all'); });
  if ($('#au-f')) setF('all'); else apply();

  /* ---------- تشغيل/إيقاف من دون تحميل ---------- */
  function setStatus(id, url, on, force) {
    var fd = new FormData(); fd.append('action', 'toggle_json'); fd.append('id', id); fd.append('on', on ? '1' : ''); if (force) fd.append('force', '1');
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': ($('meta[name=csrf-token]') || {}).content || '' } }).then(function (r) {
      return r.json().catch(function () { throw new Error(X.err); });
    }).then(function (d) {
      if (d.ask) return fxAsk(d.ask, { ok: X.go || '' }).then(function (y) { return y ? setStatus(id, url, on, true) : false; });
      if (d.error || !d.ok) throw new Error(d.error || X.err);
      items().forEach(function (it) { if (it.dataset.id !== id) return; it.dataset.st = d.status; it.dataset.on = on ? '1' : '0'; var b = $('.au-badge', it); if (b) b.outerHTML = X.st[d.status]; var c = $('[data-au-toggle]', it); if (c) c.checked = on; });
      apply(); toast(on ? X.toggled_on : X.toggled_off, true);
      document.dispatchEvent(new CustomEvent('au:status', { detail: { id: id, on: on, status: d.status } }));
      return true;
    }).catch(function (er) { toast(er instanceof TypeError ? X.err : er.message); return false; });
  }
  /** قبل حفظ رد يعمل على الرسائل: هل يوجد آخر يعمل عليها؟ تعذّر السؤال لا يمنع الحفظ */
  function overlap(form, url, submitter) {
    var fd = new FormData(form); fd.set('action', 'overlap'); submitter = submitter && submitter.isConnected ? submitter : null; if (submitter) submitter.disabled = true;
    fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': ($('meta[name=csrf-token]') || {}).content || '' } }).then(function (r) { return r.json(); }).catch(function () { return {}; })
      .then(function (d) { return d.ask ? fxAsk(d.ask, { ok: X.go || '' }) : true; }).then(function (y) { if (submitter) submitter.disabled = false; if (!y) return; form.dataset.ovOk = '1'; if (submitter) form.requestSubmit(submitter); else form.requestSubmit(); });
  }
  /** على الجوال: التجربة والمعاينة مطويتان فوق أزرار الحفظ بدل أسفلها */
  function mobilePreview(form) {
    var bl = $$('[data-mpv]'), side = bl[0] && bl[0].parentNode, sc = $('.au-scroll', form); if (!side || !sc) return;
    var d = document.createElement('details'), s = document.createElement('summary'); d.className = 'au-mpv'; s.textContent = X.mpv; d.appendChild(s); sc.appendChild(d);
    d.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.tagName === 'INPUT') e.preventDefault(); });
    var mq = matchMedia('(max-width:1023px)'), put = function () { if (mq.matches) bl.forEach(function (b) { d.appendChild(b); }); else bl.slice().reverse().forEach(function (b) { side.prepend(b); }); d.hidden = !mq.matches; };
    mq.addEventListener('change', put); put();
  }
  document.addEventListener('change', function (e) {
    var c = e.target.closest && e.target.closest('[data-au-toggle]'); if (!c) return; var it = c.closest('.au-item'), on = c.checked; c.disabled = true;
    setStatus(it.dataset.id, it.dataset.url, on).then(function (ok) { c.disabled = false; if (!ok) c.checked = !on; });
  });
  var of = $('#au-onlyfail'); if (of) of.addEventListener('click', function () { var on = of.getAttribute('aria-pressed') !== 'true'; of.setAttribute('aria-pressed', on ? 'true' : 'false'); $$('.au-run').forEach(function (r) { r.style.display = on && r.dataset.bad !== '1' ? 'none' : ''; }); });

  /* ---------- شرائح الكلمات ---------- */
  function chips(o) { // o: { onChange, hint(), sugg() }
    var box = $('#au-chips'), inp = $('#au-kwin'), hid = $('#au-kw'), kws = split(hid.value);
    function split(v) { return v.split(/[,،\n]+/).map(function (x) { return x.trim(); }).filter(Boolean); }
    function has(x) { return kws.some(function (k) { return norm(k) === norm(x); }); }
    function draw() {
      $$('.au-chip', box).forEach(function (c) { c.remove(); });
      kws.forEach(function (k, i) {
        var c = document.createElement('span'); c.className = 'au-chip'; var s = document.createElement('bdi'); s.textContent = k;
        var b = document.createElement('button'); b.type = 'button'; b.textContent = '×'; b.setAttribute('aria-label', X.rm.replace('%s', k)); b.onclick = function (e) { e.stopPropagation(); kws.splice(i, 1); changed(); inp.focus(); };
        c.appendChild(s); c.appendChild(b); box.insertBefore(c, inp);
      });
      hid.value = kws.join(', '); $('#au-kwhint').textContent = o.hint(kws.length);
      var sg = $('#au-sugg'); if (sg && o.sugg) { sg.textContent = ''; o.sugg().filter(function (s) { return !has(s); }).slice(0, 6).forEach(function (s) { var b = document.createElement('button'); b.type = 'button'; b.className = 'au-sg'; b.textContent = '+ ' + s; b.onclick = function () { add(s); }; sg.appendChild(b); }); }
    }
    function changed() { draw(); o.onChange(); }
    function add(v) { var over = false; split(v).forEach(function (x) { if (x.length > 60) { x = x.slice(0, 60); over = true; } if (has(x)) return; if (kws.length >= 30) { over = true; return; } kws.push(x); }); inp.value = ''; changed(); if (over) $('#au-kwhint').textContent = X.kwMax; }
    box.addEventListener('click', function (e) { if (e.target === box) inp.focus(); });
    inp.addEventListener('keydown', function (e) {
      if (e.isComposing) return;
      if (e.key === 'Enter' || e.key === ',' || e.key === '،') { e.preventDefault(); if (inp.value.trim()) add(inp.value); }
      else if (e.key === 'Backspace' && !inp.value && kws.length) { kws.pop(); changed(); }
    });
    inp.addEventListener('blur', function () { if (inp.value.trim()) add(inp.value); });
    inp.addEventListener('paste', function (e) { var t = (e.clipboardData || window.clipboardData).getData('text'); if (/[,،\n]/.test(t)) { e.preventDefault(); add(inp.value + t); } });
    return { list: function () { return kws; }, draw: draw, flush: function () { if (inp.value.trim()) add(inp.value); } };
  }
  function result(el, r, any) { el.className = r === undefined ? 'hidden' : 'au-res ' + (r ? 'ok' : 'no'); el.textContent = r === undefined ? '' : r ? (r.any ? any : X.match.replace('%s', r.kw)) : X.nomatch; }
  function counter(form) { $$('.au-cnt', form).forEach(function (s) { var f = form.elements[s.dataset.for]; if (f) { s.textContent = f.value.length + ' / 1000'; s.classList.toggle('text-amber-600', f.value.length > 900); } }); }

  /* ---------- حماية التعديلات غير المحفوظة ---------- */
  function guard(form, mark) {
    var snap = '', sending = false;
    function state() { return new URLSearchParams(new FormData(form)).toString(); }
    function dirty() { var d = state() !== snap; if (mark) mark.classList.toggle('hidden', !d); return d; }
    function reset() { snap = state(); dirty(); }
    // بعد خطأ من الخادم تعود الحماية: الإرسال يجري في الخلفية والصفحة باقية
    new MutationObserver(function () { if (form.dataset.fxBusy) sending = true; else setTimeout(function () { sending = false; }, 1500); }).observe(form, { attributes: true, attributeFilter: ['data-fx-busy'] });
    $$('form[data-confirm]').forEach(function (d) { new MutationObserver(function () { if (d.dataset.fxBusy) sending = true; else setTimeout(function () { sending = false; }, 1500); }).observe(d, { attributes: true, attributeFilter: ['data-fx-busy'] }); });
    window.addEventListener('beforeunload', function (e) { if (!sending && dirty()) { e.preventDefault(); e.returnValue = X.leave; return X.leave; } });
    document.addEventListener('click', function (e) { var a = e.target.closest('a[href]'); if (!a || sending || a.target || a.getAttribute('href').charAt(0) === '#' || e.ctrlKey || e.metaKey || e.shiftKey || !dirty()) return; if ((window.fxRe ? fxRe : confirm)(X.leave)) sending = true; else e.preventDefault(); }, true);
    document.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); if (!$('dialog[open]') && !form.dataset.fxBusy) form.requestSubmit(); } });
    form.addEventListener('input', dirty); form.addEventListener('change', dirty);
    return { dirty: dirty, reset: reset };
  }

  /* ---------- الاختصارات ---------- */
  function help() {
    if ($('dialog[open]')) return;
    var d = document.createElement('dialog'); d.className = 'wsx-dlg au-keys'; d.setAttribute('aria-label', X.keysTitle);
    var h = document.createElement('div'), t = document.createElement('b'), x = document.createElement('button'); h.className = 'au-keys-h'; t.textContent = X.keysTitle; x.type = 'button'; x.className = 'btn-ghost'; x.textContent = X.close; x.onclick = function () { d.close(); }; h.appendChild(t); h.appendChild(x); d.appendChild(h);
    X.keys.forEach(function (k) { var r = document.createElement('div'), l = document.createElement('span'), s = document.createElement('span'); r.className = 'au-keys-r'; l.textContent = k[1]; s.dir = 'ltr'; k[0].split(' ').forEach(function (c) { var b = document.createElement('kbd'); b.textContent = c; s.appendChild(b); }); r.appendChild(l); r.appendChild(s); d.appendChild(r); });
    d.addEventListener('close', function () { d.remove(); }); document.body.appendChild(d); d.showModal();
  }
  var hb = $('#au-help'); if (hb) hb.onclick = help;
  document.addEventListener('keydown', function (e) {
    if (/INPUT|TEXTAREA|SELECT/.test(e.target.tagName) || e.target.isContentEditable || e.ctrlKey || e.metaKey || e.altKey || $('dialog[open]')) return;
    var vis = items().filter(function (x) { return x.style.display !== 'none'; }), cur = vis.findIndex(function (x) { return x.dataset.id === X.id; });
    if (e.key === 'j' || e.key === 'k') { var n = vis[cur < 0 ? 0 : cur + (e.key === 'j' ? 1 : -1)]; if (n) $('a', n).click(); }
    else if (e.key === 'n') { var nb = $('.ui-head a.btn-primary'); if (nb) nb.click(); }
    else if (e.key === '/' && q) { e.preventDefault(); q.focus(); }
    else if (e.key === 't' && vis[cur]) $('[data-au-toggle]', vis[cur]).click();
    else if (e.key === '?') { e.preventDefault(); help(); }
  });
  return { $: $, $$: $$, norm: norm, match: match, chips: chips, guard: guard, setStatus: setStatus, overlap: overlap, mobilePreview: mobilePreview, result: result, counter: counter };
};
