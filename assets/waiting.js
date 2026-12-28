/* صفحة «بانتظار ردّنا»: تحمّل على دفعات، وتفلتر في مكانها */
(function () {
  var S = window.WQ, root = document.getElementById('wq'); if (!S || !root) return;
  var $ = function (i) { return document.getElementById(i); }, L = $('wq-l'), st = $('wq-st'), er = $('wq-er'), sel = $('wq-pf'), items = [], gone = {}, f = '', run = 0, done = false;
  function el(t, c, x) { var n = document.createElement(t); if (c) n.className = c; if (x != null) n.textContent = x; return n; }
  function say(t, v) { return t.replace('%s', v); }
  function pass(i) { return (!f || (f === 'old' ? i.old : i.k === f)) && (!sel.value || i.pf === sel.value); }
  function row(i) {
    var r = el('article', 'wq-r'), ic = el('span', 'wq-i'), m = el('div', 'wq-m'), h = el('div', 'wq-h'), a = el('div', 'wq-a');
    if (gone[i.key]) { r.classList.add('off'); r.append(el('span', 'flex-1 text-sm text-ink-600', S.skipped)); var u = el('button', 'btn-ghost !py-1.5 !text-xs', S.undo); u.type = 'button'; u.onclick = function () { skip(i, false, u); }; r.append(u); return r; }
    ic.innerHTML = i.ico; ic.title = i.pfl; // أيقونة المنصة من الخادم
    var b = el('b', '', i.who); b.dir = 'auto'; h.append(b, el('span', 'wq-g', S[i.k]), el('time', i.old ? 'old' : '', i.ago)); if (i.toN) h.append(el('span', 'wq-g', say(S.to, i.toN))); if (i.sug) h.append(el('span', 'wq-g sug', S.sug));
    var p = el('p', i.text ? '' : 'nt', i.text || S.nt); p.dir = 'auto'; m.append(h, p); if (i.post) { var q = el('small', '', say(S.on, i.post)); q.dir = 'auto'; m.append(q); } if (i.late) m.append(el('small', 'late', S.late));
    var o = el('a', 'btn-primary !py-1.5 !text-xs', S.open); o.href = i.url; var k = el('button', 'btn-ghost !py-1.5 !text-xs', S.skip); k.type = 'button'; k.onclick = function () { skip(i, true, k); }; a.append(o, k); r.append(ic, m, a); return r;
  }
  function draw() {
    var live = items.filter(function (i) { return !gone[i.key]; }), c = { n: live.length, dm: 0, cm: 0, old: 0 }; live.forEach(function (i) { c[i.k]++; if (i.old) c.old++; });
    root.querySelectorAll('[data-n]').forEach(function (n) { n.textContent = done || c.n ? c[n.dataset.n] : '…'; });
    var v = sel.value, ps = {}; items.forEach(function (i) { ps[i.pf] = i.pfl; }); sel.length = 1; Object.keys(ps).forEach(function (k) { sel.add(new Option(ps[k], k)); }); sel.value = ps[v] ? v : ''; sel.classList.toggle('hidden', Object.keys(ps).length < 2);
    var s = items.filter(pass); if (!s.length && !done) return; L.textContent = ''; s.forEach(function (i) { L.append(row(i)); });
    if (!s.length && er.classList.contains('hidden')) L.append(el('div', 'ds-state-title p-10 text-center', items.length ? S.noneF : S.none));
  }
  function skip(i, on, b) {
    b.disabled = true; var d = new FormData(); d.set('_csrf', S.csrf); d.set('key', i.key); d.set('a', i.acc); d.set('last', i.last); d.set('on', on ? '1' : '0');
    fetch('index.php?p=waiting', { method: 'POST', body: d, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw j.error; if (on) gone[i.key] = 1; else delete gone[i.key]; draw(); })
      .catch(function (e) { b.disabled = false; if (window.fxToast) fxToast(typeof e === 'string' ? e : S.err, 'error'); });
  }
  function load() {
    var my = ++run, prev = Infinity; done = false; gone = {}; st.textContent = S.load; L.setAttribute('aria-busy', 'true'); er.classList.add('hidden'); $('wq-re').disabled = true;
    function end(t) { done = true; $('wq-re').disabled = false; L.setAttribute('aria-busy', 'false'); st.textContent = t || ''; draw(); }
    function step() {
      fetch('index.php?p=waiting&data=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }).then(function (j) {
        if (my !== run) return; if (j.error) throw j.error; items = j.items; if (j.errs.length) { er.textContent = j.errs.join(' · '); er.classList.remove('hidden'); }
        if (j.more && j.more < prev) { prev = j.more; st.textContent = say(S.left, j.more); draw(); step(); return; }
        end([j.bad ? say(S.bad, j.bad) : '', j.plus && items.length ? S.plus : ''].join(' ').trim());
      }).catch(function (e) { if (my !== run) return; er.textContent = typeof e === 'string' ? e : S.err; er.classList.remove('hidden'); end(''); });
    }
    step();
  }
  root.querySelector('.wq-tabs').onclick = function (e) { var b = e.target.closest('[data-f]'); if (!b) return; f = b.dataset.f; this.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', x === b); }); draw(); };
  sel.onchange = draw; $('wq-re').onclick = load; load();
})();
