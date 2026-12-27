// الجماهير: بحث، فلترة بالنوع، أشرطة الحجم، كروت أنواع، نصائح، اختصارات
(function () {
  var X = window.AUDX || {};
  var mk = document.getElementById('aud-q') || document.getElementById('audForm'); if (!mk || mk.dataset.audUx) return; mk.dataset.audUx = '1'; // على العنصر لا الصفحة، فيعمل بعد تبديل المحتوى
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  var rows = [].slice.call(document.querySelectorAll('.aud-row')), q = document.getElementById('aud-q'), chips = document.getElementById('aud-chips'), cur = '', lim = 30, more = null;
  requestAnimationFrame(function () { [].forEach.call(document.querySelectorAll('.aud-bar'), function (b) { b.style.transition = 'width .6s'; b.style.width = b.dataset.w + '%'; }); });
  function nz(s) { return String(s || '').toLowerCase().replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }).replace(/\s+/g, ' ').trim(); }
  function keep() { try { var u = new URL(location.href); [['aq', q ? q.value.trim() : ''], ['at', cur]].forEach(function (x) { x[1] ? u.searchParams.set(x[0], x[1]) : u.searchParams.delete(x[0]); }); history.replaceState(null, '', u.href); } catch (e) {} }
  function apply() {
    var v = q ? nz(q.value) : '', n = 0; rows.sort(function (a, b) { return a.compareDocumentPosition(b) & 4 ? -1 : 1; });
    rows.forEach(function (r) { var ok = (!cur || r.dataset.type === cur) && (!v || nz(r.dataset.q).indexOf(v) >= 0); if (ok) { n++; delete r.dataset.off; } else r.dataset.off = 1; r.style.display = ok && n <= lim ? '' : 'none'; });
    if (n > lim) { if (!more) { more = document.createElement('button'); more.type = 'button'; more.className = 'btn-ghost w-full'; more.onclick = function () { lim += 30; apply(); }; rows[0].parentNode.appendChild(more); } more.hidden = false; more.textContent = X.more.replace('%s', Math.min(30, n - lim)); } else if (more) more.hidden = true;
    var c = document.getElementById('aud-count'); if (c) c.textContent = n;
    var e = document.getElementById('aud-empty'); if (e) e.hidden = n > 0;
  }
  if (chips && rows.length) {
    var types = {}; rows.forEach(function (r) { types[r.dataset.type] = types[r.dataset.type] || { l: r.dataset.tl, n: 0 }; types[r.dataset.type].n++; });
    var draw = function () {
      chips.innerHTML = [['', X.all + ' ' + rows.length]].concat(Object.keys(types).map(function (k) { return [k, types[k].l + ' ' + types[k].n]; })).map(function (c) {
        return '<button type="button" data-t="' + esc(c[0]) + '" aria-pressed="' + (c[0] === cur) + '" class="rounded-full text-xs px-2.5 py-1 border ' + (c[0] === cur ? 'bg-brand-600 text-white border-brand-600' : 'border-ink-200 text-ink-700 hover:bg-ink-50') + '">' + esc(c[1]) + '</button>';
      }).join('');
    };
    chips.addEventListener('click', function (e) { var b = e.target.closest('button'); if (!b) return; cur = b.dataset.t; lim = 30; draw(); apply(); keep(); });
    var g0 = new URLSearchParams(location.search); if (types[g0.get('at')]) cur = g0.get('at'); if (q && g0.get('aq')) q.value = g0.get('aq');
    draw(); apply(); document.addEventListener('aud:sort', apply);
  }
  var cnt = document.getElementById('aud-count'); if (cnt) cnt.parentNode.setAttribute('role', 'status');
  if (q) q.addEventListener('input', function () { lim = 30; apply(); keep(); });
  // نوع الجمهور كروت + نصيحة
  var sel = document.getElementById('audType');
  if (sel && sel.options.length) {
    var box = document.createElement('div'); box.className = 'grid sm:grid-cols-2 gap-2 mt-1'; box.id = 'aud-types'; box.setAttribute('role', 'radiogroup'); var tl = document.querySelector('label[for=audType]'); if (tl) { tl.id = 'aud-types-l'; tl.removeAttribute('for'); box.setAttribute('aria-labelledby', tl.id); }
    var hint = document.createElement('p'); hint.className = 'text-xs text-brand-700 bg-brand-50 rounded-lg px-3 py-2 mt-2';
    sel.style.display = 'none'; sel.parentNode.appendChild(box); sel.parentNode.appendChild(hint);
    var drawT = function () {
      box.innerHTML = [].map.call(sel.options, function (o) { var on = o.value === sel.value; return '<button type="button" role="radio" tabindex="' + (on ? 0 : -1) + '" data-v="' + o.value + '" class="text-start rounded-xl border px-3 py-2 text-sm ' + (on ? 'border-brand-500 bg-brand-50 text-brand-800 font-semibold' : 'border-ink-200 text-ink-700 hover:bg-ink-50') + '" aria-checked="' + on + '">' + esc(o.textContent) + '</button>'; }).join('');
      hint.textContent = (X.hints || {})[sel.value] || ''; hint.hidden = !hint.textContent;
    };
    box.addEventListener('click', function (e) { var b = e.target.closest('button'); if (!b) return; sel.value = b.dataset.v; sel.dispatchEvent(new Event('change')); });
    box.addEventListener('keydown', function (e) { var d = { ArrowDown: 1, ArrowUp: -1, ArrowRight: document.documentElement.dir === 'rtl' ? -1 : 1, ArrowLeft: document.documentElement.dir === 'rtl' ? 1 : -1 }[e.key]; if (!d) return; e.preventDefault(); var n = sel.options.length; sel.selectedIndex = (sel.selectedIndex + d + n) % n; sel.dispatchEvent(new Event('change')); box.querySelector('[aria-checked=true]').focus(); });
    sel.addEventListener('change', drawT);
    sel.parentNode.parentNode.parentNode.classList.add('aud-typed'); drawT();
  }
  var help = function () {
    var d = document.createElement('dialog'); d.className = 'rounded-2xl p-5 w-80 bg-white text-ink-900';
    d.setAttribute('aria-label', X.keys); d.innerHTML = '<div class="font-bold mb-3 flex items-center justify-between"><span>' + X.keys + '</span><form method="dialog"><button class="af-x" aria-label="' + esc(X.close) + '">✕</button></form></div><div class="space-y-2 text-sm">' + [['/', X.kSearch], ['n', X.kNew]].map(function (k) { return '<div class="flex justify-between"><span>' + k[1] + '</span><kbd class="px-2 rounded bg-ink-100" dir="ltr">' + k[0] + '</kbd></div>'; }).join('') + '</div>';
    document.body.appendChild(d); d.addEventListener('close', function () { d.remove(); }); d.addEventListener('click', function (e) { if (e.target === d) d.close(); }); d.showModal();
  };
  var hb = document.getElementById('aud-help'); if (hb) hb.addEventListener('click', help);
  document.addEventListener('keydown', function (e) {
    if (!mk.isConnected) return;
    if (e.ctrlKey || e.metaKey || e.altKey || /INPUT|TEXTAREA|SELECT/.test(e.target.tagName) || document.querySelector('dialog[open]')) return;
    if ((e.key === '/' || e.code === 'Slash' && !e.shiftKey) && q) { e.preventDefault(); q.focus(); } else if (e.code === 'KeyN') { var f = document.querySelector('#audForm [name=name]'); if (f) { if (window.audOpen) audOpen(); f.focus(); } } else if (e.key === '?' || e.key === '؟') help();
  });
})();
