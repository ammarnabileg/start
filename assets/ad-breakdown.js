/* تفصيل أرقام الحملة: أيام الأسبوع من الأرقام المعروضة، وبقية التقسيمات تُقرأ من المنصة عند اختيارها */
(function () {
  var X = window.ADB, A = window.ACP, box = document.getElementById('adb'); if (!X || !A || !box) return; var T = X.T, out = document.getElementById('adb-t'), note = document.getElementById('adb-n'), memo = {}, cur = '';
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function num(v, d) { return (+v || 0).toLocaleString('en-US', { maximumFractionDigits: d == null ? 0 : d, minimumFractionDigits: d || 0 }); }
  function money(v) { return num(v, 2) + (A.cur ? ' ' + A.cur : ''); }
  function week() { var K = +((A.m || {}).conversions || 0) > 0 ? 'conversions' : +((A.m || {}).engagement || 0) > 0 ? 'engagement' : '', o = T.days.map(function (l) { return { l: l, s: 0, i: 0, c: 0, r: K ? 0 : null }; });
    (A.daily || []).forEach(function (d) { var t = new Date(String(d.date || '').slice(0, 10) + 'T00:00:00Z'); if (isNaN(t)) return; var x = o[t.getUTCDay()], m = d.metrics || d; x.s += +m.spend || 0; x.i += +m.impressions || 0; x.c += +m.clicks || 0; if (K) x.r += +m[K] || 0; });
    return { rows: o.some(function (x) { return x.i || x.s; }) ? o : [], kind: K }; }
  function table(j, n) { note.textContent = j.rows.length ? n : ''; if (!j.rows.length) { out.innerHTML = '<p class="text-sm text-ink-600 text-center py-6">' + esc(T.none) + '</p>'; return; }
    var mx = Math.max.apply(null, j.rows.map(function (x) { return x.s; }).concat([0])), k = j.kind, cpr = function (x) { return k && x.r > 0 && x.s > 0 ? x.s / x.r : null; }, ok = j.rows.filter(function (x) { return !x.u && x.r >= 5 && cpr(x) != null; }), lo = ok.length > 1 ? Math.min.apply(null, ok.map(cpr)) : null; // خمس نتائج على الأقل قبل وصفها بالأقل تكلفة
    out.innerHTML = '<table class="adb-t" data-no-search><thead><tr><th scope="col">' + esc(T.seg) + '</th><th scope="col">' + esc(T.spend) + '</th><th scope="col">' + esc(T.imp) + '</th><th scope="col">' + esc(T.clicks) + '</th><th scope="col">' + esc(T.ctr) + '</th>' + (k ? '<th scope="col">' + esc(T[k]) + '</th><th scope="col">' + esc(k === 'conversions' ? T.cpr : T.cpe) + '</th>' : '') + '</tr></thead><tbody>' + j.rows.map(function (x) { var c = cpr(x);
      return '<tr><th scope="row"><bdi>' + esc(x.l) + '</bdi>' + (lo != null && !x.u && x.r >= 5 && c === lo ? ' <em>' + esc(T.best) + '</em>' : '') + '<i style="--w:' + (mx ? (x.s / mx * 100).toFixed(1) : 0) + '%"></i></th><td>' + esc(money(x.s)) + '</td><td>' + num(x.i) + '</td><td>' + num(x.c) + '</td><td>' + (x.i ? num(x.c / x.i * 100, 2) + '%' : '-') + '</td>' + (k ? '<td>' + num(x.r) + '</td><td>' + (c == null ? '-' : esc(money(c))) + '</td>' : '') + '</tr>'; }).join('') + '</tbody></table>'; }
  function show(dim) { cur = dim; box.querySelectorAll('[data-dim]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.dim === dim)); });
    if (!dim) return table(week(), T.nWeek); if (memo[dim]) return table(memo[dim], T.nDim); note.textContent = ''; out.innerHTML = '<p class="text-sm text-ink-600 text-center py-6">' + esc(T.load) + '</p>';
    var f = new FormData(); f.append('_csrf', A.csrf); f.append('ajax', '1'); f.append('action', 'breakdown'); f.append('dim', dim);
    fetch(A.url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) return fail(dim, j.msg, j.fixed); memo[dim] = j.bd; if (cur === dim) table(j.bd, T.nDim); }).catch(function () { fail(dim, T.err); }); }
  function fail(dim, m, fixed) { if (cur !== dim) return; out.innerHTML = '<div class="text-sm text-ink-700 text-center py-6"><p class="mb-3">' + esc(m || T.err) + '</p>' + (fixed ? '' : '<button type="button" class="btn-ghost" data-dim="' + esc(dim) + '">' + esc(T.again) + '</button>') + '</div>'; }
  box.addEventListener('click', function (e) { var b = e.target.closest('[data-dim]'); if (b) show(b.dataset.dim); });
  show('');
})();
