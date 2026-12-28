/* صفحة الحملات: شرح الأرقام، ورصيد حسابات Meta، وترتيب الأعمدة، والجدول المضغوط */
(function () {
  var X = window.ADS_SM; if (!X) return; var T = X.T, W = X.why || {};
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function f(s) { var a = [].slice.call(arguments, 1); return String(s).replace(/%s/g, function () { return a.shift(); }); }
  function dlg(title, html) {
    var d = document.createElement('dialog'); d.className = 'wsx-dlg'; d.setAttribute('aria-label', title);
    d.innerHTML = '<div class="p-5"><div class="flex items-center gap-2 mb-3"><b class="text-lg text-ink-900 me-auto">' + esc(title) + '</b><button type="button" class="btn-ghost !text-sm" data-c>' + esc(T.close) + '</button></div><div data-b>' + html + '</div></div>';
    document.body.appendChild(d); d.addEventListener('click', function (e) { if (e.target === d || e.target.closest('[data-c]')) d.close(); }); d.addEventListener('close', function () { d.remove(); }); d.showModal(); return d;
  }
  document.querySelectorAll('[data-adq]').forEach(function (b) { b.addEventListener('click', function () {
    var k = b.dataset.adq, w = W[k] || {}, h = '<p class="text-sm text-ink-700">' + esc(T.d[k]) + '</p>';
    if (w.mix) h += '<p class="text-sm text-ink-600 mt-3">' + esc(T.mix) + '</p>';
    else {
      if (w.calc) h += '<p class="mt-3 text-sm font-semibold text-ink-900"><bdi dir="ltr">' + esc(w.calc) + '</bdi></p>';
      if (w.was) h += '<p class="mt-3 text-sm text-ink-900">' + f(esc(T.was), '<bdi dir="ltr">' + esc(w.was) + '</bdi>', '<b><bdi dir="ltr">' + esc(w.now) + '</bdi></b>') + '</p>';
      h += (w.rows || []).length ? '<h3 class="text-sm font-bold text-ink-900 mt-4 mb-1">' + esc(k === 'cpr' ? T.costly : T.top) + '</h3><ul class="adq-l">' + w.rows.map(function (r) { return '<li><a href="' + esc(r.h) + '"><bdi>' + esc(r.n) + '</bdi></a><span><b><bdi dir="ltr">' + esc(r.v) + '</bdi></b>' + (r.s ? '<small><bdi dir="' + (document.documentElement.dir || 'ltr') + '">' + esc(r.s) + '</bdi></small>' : '') + '</span></li>'; }).join('') + '</ul>'
        : '<p class="text-sm text-ink-600 mt-3">' + esc(w.was ? T.none : T.zero) + '</p>';
    }
    dlg(b.dataset.t, h);
  }); });
  var fb = document.getElementById('ads-fin'); if (fb) fb.addEventListener('click', function () {
    var d = dlg(T.fin, '<p class="text-xs text-ink-500 mb-2">' + esc(T.finH) + '</p>' + X.accs.map(function (a, i) { return '<section class="adq-f" data-i="' + i + '"><h3 dir="auto">' + esc(a[2]) + '</h3><div class="text-sm text-ink-500" role="status">' + esc(T.load) + '</div></section>'; }).join(''));
    var q = X.accs.map(function (_, i) { return i; });
    function next() { if (!q.length || !d.open) return; var i = q.shift(), a = X.accs[i], o = d.querySelector('[data-i="' + i + '"] div'), fd = new FormData();
      fd.append('_csrf', X.csrf); fd.append('ajax', '1'); fd.append('action', 'fin'); fd.append('conn', a[0]); fd.append('acc', a[1]);
      fetch(X.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        if (!j.ok) { o.textContent = j.msg || T.err; return; } var r = j.fin, row = function (l, v) { return v ? '<div><dt>' + esc(l) + '</dt><dd><bdi dir="auto">' + esc(v) + '</bdi></dd></div>' : ''; };
        o.innerHTML = '<dl>' + row(T.bal, r.bal) + row(T.spent, r.spent) + row(T.cap, r.cap || T.noCap) + row(T.left, r.left) + row(T.pay, r.pay) + '</dl>' + (r.low ? '<p class="adq-w">' + esc(T.low) + '</p>' : '');
      }).catch(function () { o.textContent = T.err; }).then(next); }
    next(); next(); // طلبان معًا على الأكثر
  });
})();
