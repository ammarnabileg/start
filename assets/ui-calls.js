/* سجل المكالمات: تجميع بالأيام، فلترة وبحث فوري، رسم بياني، ونسخ الرقم. مفيش أي اتصال بيتعمل من هنا. */
(function () {
  var X = window.CLX || {};
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function f(str) { var a = [].slice.call(arguments, 1), i = 0; return String(str).replace(/%s/g, function () { return a[i++]; }); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('.ph-copy'); if (!b) return;
    var v = b.dataset.v;
    (navigator.clipboard ? navigator.clipboard.writeText(v) : Promise.reject()).then(function () { window.aiToast && window.aiToast(X.copied, 'ok'); }, function () { window.aiToast && window.aiToast(X.copyFail, 'error'); });
  });

  /* بحث في نص المكالمة */
  var tq = $('#tr-q');
  if (tq) tq.addEventListener('input', function () {
    var s = tq.value.trim().toLowerCase();
    $$('.tr-seg').forEach(function (g) {
      var t = $('.tr-t', g), raw = t.textContent, i = s ? raw.toLowerCase().indexOf(s) : -1;
      g.style.opacity = !s || i > -1 ? '' : '.35';
      t.innerHTML = i > -1 ? esc(raw.slice(0, i)) + '<mark class="bg-amber-200 text-ink-900 rounded px-0.5">' + esc(raw.slice(i, i + s.length)) + '</mark>' + esc(raw.slice(i + s.length)) : esc(raw);
    });
  });

  var list = $('#cl-list'); if (!list) return;
  var rows = $$('.cl-row', list);
  /* "من قد إيه" */
  $$('[data-ago]').forEach(function (e) {
    var m = Math.round((Date.now() - new Date(e.dataset.ago)) / 60000), A = X.ago || [];
    if (isNaN(m) || !A.length) return;
    e.textContent = m < 1 ? A[0] : m < 60 ? f(A[1], m) : m < 1440 ? f(A[2], Math.round(m / 60)) : f(A[3], Math.round(m / 1440));
  });

  /* فلترة */
  var q = $('#cl-q'), mode = '', dayF = '';
  function apply() {
    var s = q ? q.value.trim().toLowerCase().replace(/[٠-٩۰-۹]/g, function (d) { return d.charCodeAt(0) & 15; }).replace(/[\s+()-]/g, '') : '', shown = {}, n = 0;
    rows.forEach(function (r) {
      var d = r.dataset, ok = (!dayF || d.k === dayF) && (!s || d.q.split(' ').some(function (w) { return w.indexOf(s) > -1; }) || d.q.indexOf(q.value.trim().toLowerCase()) > -1)
        && (mode !== 'missed' || d.miss === '1') && (mode !== 'back' || d.back === '1') && (mode !== 'vm' || d.vm === '1') && (mode !== 'rec' || d.rec === '1') && (mode !== 'long' || +d.dur > 300);
      r.style.display = ok ? '' : 'none'; if (ok) { shown[d.k] = 1; n++; }
    });
    $$('.cl-day', list).forEach(function (h) { h.style.display = shown[h.dataset.k] ? '' : 'none'; });
    $('#cl-none').style.display = n ? 'none' : '';
  }
  if (q) q.addEventListener('input', apply);
  var chips = $('#cl-chips');
  if (chips) chips.addEventListener('click', function (e) {
    var b = e.target.closest('[data-f]'); if (!b) return; mode = b.dataset.f;
    $$('[data-f]', chips).forEach(function (x) { var on = x === b; x.setAttribute('aria-pressed', on); x.className = 'rounded-full px-3 min-h-[36px] ' + (on ? 'bg-brand-600 text-white' : 'bg-ink-50 text-ink-700 hover:bg-ink-100'); });
    apply();
  });

  /* رسم: آخر 14 يوم (من المكالمات اللي في الصفحة) */
  var ch = $('#cl-chart');
  if (ch) {
    var map = {}, days = (X.days || []).map(function (k) { return (map[k] = { k: k, i: 0, o: 0, m: 0 }); }); // الأيام بتوقيت الشركة من الخادم
    rows.forEach(function (r) { var x = map[r.dataset.k]; if (!x) return; if (r.dataset.miss === '1') x.m++; else if (r.dataset.in === '1') x.i++; else x.o++; });
    var max = Math.max.apply(null, days.map(function (x) { return x.i + x.o + x.m; }).concat([1]));
    var leg = function (c, l) { return '<span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm" style="background:' + c + '"></span>' + esc(l) + '</span>'; };
    ch.innerHTML = '<div class="flex flex-wrap items-center gap-3 mb-4"><span class="font-bold text-ink-900 text-sm me-auto">' + esc(X.chart) + '</span><span class="flex gap-3 text-xs text-ink-500">' + leg('rgb(var(--brand-300))', X['in']) + leg('rgb(var(--brand-700))', X.out) + leg('#dc2626', X.miss) + '</span></div>'
      + '<div class="flex items-end gap-1.5 h-28" dir="ltr">' + days.map(function (x) {
        var t = x.i + x.o + x.m, h = function (v) { return (v / max * 100) + '%'; };
        var tt = esc(x.k.split('-').reverse().join('/') + ' · ' + X['in'] + ' ' + x.i + ' · ' + X.out + ' ' + x.o + ' · ' + X.miss + ' ' + x.m);
        return '<button type="button" data-day="' + x.k + '" aria-pressed="false" class="cl-bar flex-1 h-full flex flex-col justify-end cursor-pointer rounded hover:bg-ink-50" title="' + tt + '" aria-label="' + tt + '">'
          + '<span class="block w-full rounded-t-sm" style="height:' + h(x.m) + ';background:#dc2626"></span><span class="block w-full" style="height:' + h(x.o) + ';background:rgb(var(--brand-700))"></span><span class="block w-full rounded-b-sm" style="height:' + h(x.i) + ';background:rgb(var(--brand-300))"></span>'
          + (t ? '' : '<span class="block w-full h-0.5 bg-ink-100 rounded"></span>') + '</button>';
      }).join('') + '</div>'
      + '<div class="flex gap-1.5 mt-1 text-[11px] text-ink-500" dir="ltr">' + days.map(function (x, i) { return '<span class="flex-1 text-center">' + (i % 2 ? '' : +x.k.slice(8)) + '</span>'; }).join('') + '</div>';
    ch.addEventListener('click', function (e) { var b = e.target.closest('[data-day]'); if (!b) return; dayF = dayF === b.dataset.day ? '' : b.dataset.day; paintDay(); apply(); });
    function paintDay() { $$('.cl-bar', ch).forEach(function (x) { var on = x.dataset.day === dayF; x.setAttribute('aria-pressed', on); x.style.opacity = !dayF || on ? '' : '.35'; }); var pl = $('#cl-dayf'); if (!dayF) { if (pl) pl.remove(); return; } if (!pl) { pl = document.createElement('button'); pl.type = 'button'; pl.id = 'cl-dayf'; pl.className = 'rounded-full px-3 py-1 bg-amber-100 text-amber-900 text-xs inline-flex items-center gap-1'; pl.onclick = function () { dayF = ''; paintDay(); apply(); }; chips && chips.appendChild(pl); } pl.setAttribute('aria-label', X.clear); pl.textContent = dayF.slice(5).split('-').reverse().join('/') + ' ×'; }
    if (chips) chips.addEventListener('click', function (e) { var b = e.target.closest('[data-f]'); if (b && b.dataset.f === '' && dayF) { dayF = ''; paintDay(); apply(); } });
  }
})();
