/* الإعلانات: بحث فوري في الصفحة، تمييز أعلى وأضعف نسبة نقر، اختصارات. الترتيب من الخادم ليشمل كل الصفحات */
(function () {
  var A = window.ADX; if (!A) return;
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  var esc = function (t) { return String(t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  var rows = $$('.ads-row');

  // بحث
  var q = $('#ads-q');
  if (q) q.addEventListener('input', function () {
    var v = q.value.trim().toLowerCase(), n = 0;
    rows.forEach(function (r) { var hit = !v || r.dataset.q.indexOf(v) > -1; r.style.display = hit ? '' : 'none'; if (hit) n++; });
    $('#ads-empty').classList.toggle('hidden', n > 0);
  });

  // أعلى وأضعف نسبة ضغط (بين الحملات اللي ليها ظهور)
  var ctrs = $$('.ads-ctr').filter(function (s) { var r = s.closest('tr'), v = r ? JSON.parse(r.dataset.v) : []; return +s.dataset.ctr > 0 && v[1] >= 500; }); // ظهور قليل لا يصلح للحكم
  if (ctrs.length > 1) {
    var vals = ctrs.map(function (s) { return +s.dataset.ctr; }), mx = Math.max.apply(null, vals), mn = Math.min.apply(null, vals);
    ctrs.forEach(function (s) { var v = +s.dataset.ctr; if (v === mx) { s.classList.add('bg-lime-100', 'text-lime-700', 'font-semibold'); s.title = A.best; } else if (v === mn) { s.classList.add('bg-red-50', 'text-red-600'); s.title = A.low; } });
  }

  // ظل لشريط الفلاتر وهو ثابت
  var bar = $('#ads-bar'); if (bar) { var sh = function () { bar.firstElementChild.classList.toggle('shadow-lg', scrollY > 120); }; addEventListener('scroll', sh, { passive: true }); }

  // اختصارات
  function help() {
    var d = document.createElement('dialog'); d.className = 'w-[min(420px,94vw)] p-0 rounded-2xl border border-ink-200 bg-white shadow-2xl backdrop:bg-ink-900/40';
    d.innerHTML = '<div class="flex items-center px-5 h-12 border-b border-ink-200"><b class="flex-1 text-sm text-ink-900"></b><button type="button" class="x p-1.5 rounded-lg text-ink-500 hover:bg-ink-100" aria-label="' + esc(A.close || 'Esc') + '">✕</button></div><div class="p-4 grid gap-1.5 text-sm"></div>';
    d.querySelector('b').textContent = A.keysTitle; d.setAttribute('aria-label', A.keysTitle);
    A.keys.forEach(function (k) { var r = document.createElement('div'); r.className = 'flex items-center justify-between gap-3 rounded-lg px-2 py-1.5 hover:bg-ink-50'; r.innerHTML = '<span class="text-ink-700"></span><kbd class="min-w-[1.6rem] text-center rounded-md border border-ink-300 border-b-2 bg-ink-50 px-1.5 py-0.5 text-[11px] font-mono text-ink-700">' + esc(k[0]) + '</kbd>'; r.querySelector('span').textContent = k[1]; d.querySelector('.grid').appendChild(r); });
    d.querySelector('.x').onclick = function () { d.close(); }; d.addEventListener('close', function () { d.remove(); }); document.body.appendChild(d); d.showModal();
  }
  var hb = $('#ads-help'); if (hb) hb.onclick = help;
  document.addEventListener('keydown', function (e) {
    if (/INPUT|TEXTAREA|SELECT/.test(e.target.tagName) || e.ctrlKey || e.metaKey || e.altKey || document.querySelector('dialog[open]')) return;
    if (e.key === '/' && q) { e.preventDefault(); q.focus(); }
    else if (e.key === 'n') location.href = A.create;
    else if (e.key === '?') { e.preventDefault(); help(); }
  });
})();
