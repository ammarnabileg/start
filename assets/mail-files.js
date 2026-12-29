/* مرفقات البريد ودعوات الاجتماعات */
(function () {
  var M = window.MI, T = M && M.T, X = T && T.fl2; if (!X) return;
  var W = M.W, L = M.L, D = M.D, e = M.e, ic = M.ic;
  function el(h) { var d = document.createElement('div'); d.innerHTML = h; return d.firstElementChild; }
  function item(f, g) { var k = M.kind(f.n); return '<li><button type="button" class="mr-c" data-a="' + g + '" title="' + e((f.v ? T.pv : T.dl) + ': ' + f.n) + '"><i data-k="' + k[1] + '" aria-hidden="true">' + e(k[0]) + '</i><span><b dir="auto">' + e(f.n) + '</b><small dir="ltr">' + M.size(f.k) + '</small></span></button>' + (f.v ? '<button type="button" class="mr-b" data-a="' + g + '" data-w title="' + e(T.dl + ': ' + f.n) + '" aria-label="' + e(T.dl + ': ' + f.n) + '">' + ic('download', 'w-[18px] h-[18px]') + '</button>' : '') + '</li>'; }
  // ---- مكتبة المرفقات
  var B = W.querySelector('[data-f=files]'), st = { q: '', ty: '', nx: '', l: [] }, seq = 0;
  function load(more) {
    var s = ++seq, O = L.querySelector('.fl-o'), b = L.querySelector('.fl-m'); if (!more) { st.l = []; O.innerHTML = '<div class="mi-sk"></div><div class="mi-sk"></div><div class="mi-sk"></div>'; b.hidden = true; } b.disabled = true; O.setAttribute('aria-busy', 'true');
    M.get({ ajax: 'files', q: st.q, ty: st.ty, skip: more ? st.nx : '' }).then(function (j) { if (s !== seq || M.fv() !== 'files') return; st.nx = j.next; var n0 = st.l.length; st.l = st.l.concat(j.items); if (!more) O.innerHTML = ''; O.setAttribute('aria-busy', 'false'); b.disabled = false; b.hidden = !j.next;
      O.insertAdjacentHTML('beforeend', j.items.map(function (m, i) { return '<section class="fl-g"><header><button type="button" class="fl-t" data-op="' + (n0 + i) + '" dir="auto">' + e(m.s || T.nosub) + '</button><small><span dir="auto">' + e(m.f) + '</span> · <bdi dir="ltr">' + e(m.d) + '</bdi></small></header><div class="mr-at"><ul>' + m.at.map(function (f, k) { return item(f, (n0 + i) + '-' + k); }).join('') + '</ul></div></section>'; }).join(''));
      if (!st.l.length) O.innerHTML = '<div class="ds-state"><div class="ds-state-text">' + e(j.next ? X.none1 : X.none) + '</div></div>'; L.querySelector('.fl-n').textContent = X.n.replace('%s', st.l.reduce(function (a, m) { return a + m.at.length; }, 0));
    }).catch(function (x) { if (s !== seq || M.fv() !== 'files') return; O.setAttribute('aria-busy', 'false'); if (more) { b.disabled = false; return M.say(x.message, 'error'); } M.fail(O, x.message, function () { load(false); }); });
  }
  M.views.files = function (b) {
    M.view('files', b); L.setAttribute('aria-busy', 'false'); L.innerHTML = '<div class="fl"><form class="fl-f" data-no-ajax novalidate role="search"><input class="input" type="search" name="n" maxlength="80" dir="auto" autocomplete="off" placeholder="' + e(X.ph) + '" aria-label="' + e(X.ph) + '"><button class="btn-primary">' + e(X.go) + '</button></form><div class="fl-y" role="group" aria-label="' + e(X.ty) + '">' + Object.keys(X.tys).map(function (k) { return '<button type="button" data-y="' + k + '" aria-pressed="' + (k === st.ty) + '">' + e(X.tys[k]) + '</button>'; }).join('') + '</div><p class="mi-mu"><span class="fl-n" role="status"></span><br><span>' + e(X.nt) + '</span></p><div class="fl-o"></div><button type="button" class="btn-ghost fl-m" hidden>' + e(X.more) + '</button></div>';
    var F = L.querySelector('form'); F.elements.n.value = st.q; F.onsubmit = function (ev) { ev.preventDefault(); ev.stopPropagation(); st.q = F.elements.n.value.trim(); load(false); }; F.elements.n.addEventListener('search', function () { if (!this.value && st.q) { st.q = ''; load(false); } }); L.querySelector('.fl-m').onclick = function () { load(true); }; load(false);
  };
  if (B) B.onclick = function () { M.views.files(B); };
  L.addEventListener('click', function (ev) {
    if (M.fv() !== 'files') return; var y = ev.target.closest('[data-y]'), a = ev.target.closest('[data-a]'), o = ev.target.closest('[data-op]');
    if (y) { st.ty = y.dataset.y; L.querySelectorAll('[data-y]').forEach(function (b) { b.setAttribute('aria-pressed', b === y ? 'true' : 'false'); }); load(false); }
    if (o) M.open(st.l[+o.dataset.op].id); if (a) { var p = a.dataset.a.split('-'), m = st.l[+p[0]], f = m.at[+p[1]]; if (M.pvset) M.pvset(m, f); a.disabled = true; M.att(m.id, f, 'w' in a.dataset || !f.v).then(function () { a.disabled = false; }); }
  });
  // ---- الرسالة المفتوحة: تنزيل كل المرفقات، وبطاقة الدعوة
  function zip(id, b) {
    var u = new URL(W.dataset.u, location.href), t = b.lastChild.textContent; u.searchParams.set('ajax', 'zip'); u.searchParams.set('box', M.box()); u.searchParams.set('id', id); b.disabled = true; b.lastChild.textContent = X.zw;
    fetch(u, { cache: 'no-store' }).then(function (r) { if (!/zip/.test(r.headers.get('content-type') || '')) return r.json().then(function (j) { throw new Error(j.error || T.err); }); var n = +r.headers.get('X-Left-Out'); return r.blob().then(function (x) { M.down(URL.createObjectURL(x), 'attachments.zip'); if (n) M.say(X.zl.replace('%s', n)); }); }).catch(function (x) { M.say(x instanceof TypeError || x instanceof SyntaxError ? T.err : x.message, 'error'); }).then(function () { b.disabled = false; b.lastChild.textContent = t; });
  }
  function inv(id, C, w) {
    M.get({ ajax: 'inv', id: id }).then(function (v) { if (!C.isConnected) return; if (v.no) { if (v.x) C.innerHTML = '<p class="iv-s" data-s="d">' + e(X.x) + '</p>'; else C.remove(); return; } paint(v); }).catch(function (x) { if (C.isConnected) M.fail(C, x.message, function () { C.innerHTML = '<div class="mi-sk"></div>'; inv(id, C, w); }); });
    function paint(v) {
      var s = v.x ? ['d', X.x] : v.end ? ['n', X.end] : v.own ? ['n', X.own] : v.r ? [v.r, X.rs[v.r]] : ['', X.q];
      C.innerHTML = '<div class="iv-h"><span class="iv-i">' + ic('calendar', 'w-5 h-5') + '</span><div><b dir="auto">' + e(v.s || T.nosub) + '</b><p><span>' + e(v.w) + '</span>' + (v.al ? ' · ' + e(X.al) : '') + (v.rec ? ' · ' + e(X.rec) : '') + '</p>' + (v.p ? '<p dir="auto">' + e(v.p) + '</p>' : '') + '<p>' + e(X.o) + ' <span dir="auto">' + e(v.o) + '</span> · ' + e(X.g.replace('%s', v.g)) + '</p></div></div><p class="iv-s" data-s="' + s[0] + '" role="status">' + e(s[1]) + '</p>' +
        (v.can === '' ? '<div class="iv-b">' + ['a', 't', 'd'].map(function (k) { return '<button type="button" class="' + (k === 'a' && v.r !== 'a' ? 'btn-primary' : 'btn-ghost') + '" data-rs="' + k + '"' + (v.r === k ? ' disabled' : '') + '>' + e(X.bs[k]) + '</button>'; }).join('') + '</div><p class="mi-mu">' + e(X.snd) + '</p>' : v.can === 'on' ? '<div class="iv-b"><a class="btn-ghost" href="' + e(X.cal) + '">' + e(X.on) + '</a></div>' : v.can === 'no' && w ? '<div class="iv-b"><a class="btn-ghost" target="_blank" rel="noopener noreferrer" href="' + e(w) + '">' + e(X.out) + '</a></div>' : '') + (v.j ? '<div class="iv-b"><a class="btn-ghost" target="_blank" rel="noopener noreferrer" href="' + e(v.j) + '">' + e(X.jn) + '</a></div>' : '');
      C.querySelectorAll('[data-rs]').forEach(function (b) { b.onclick = function () { var k = b.dataset.rs; window.fxAsk(X.ask[k].replace('%s', function () { return v.o; }), { ok: X.bs[k], danger: k === 'd' }).then(function (r) { if (!r) return; C.querySelectorAll('button').forEach(function (z) { z.disabled = true; }); M.post({ action: 'rsvp', id: id, a: k }).then(function (j) { if (!C.isConnected) return; if (!j.ok) { M.say(j.error || T.err, 'error'); return paint(v); } v.r = j.r; paint(v); M.say(j.same ? X.same : X.sent); }); }); }; });
    }
  }
  var op0 = M.opened; M.opened = function (m, id, ro) {
    if (op0) op0(m, id, ro); var h = D.querySelector('.mr-at h3'); if (h && m.at.length > 1) { var b = el('<button type="button" class="btn-ghost fl-z">' + ic('download', 'w-4 h-4') + '<span>' + e(X.zip) + '</span></button>'); h.after(b); b.onclick = function () { zip(id, b); }; }
    if (m.ev) { var C = el('<section class="iv" aria-label="' + e(X.iv) + '"><div class="mi-sk"></div></section>'); D.querySelector('.mr-m .mb-from').after(C); inv(id, C, m.w); }
  };
})();
