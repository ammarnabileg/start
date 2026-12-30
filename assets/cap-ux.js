/* جمع العملاء: النظرة العامة (المصادر، الزيارات، الضغطات، حالة القنوات)، واختصار القوائم الطويلة مع بحث */
(function () {
  var U = window.CAPU; if (!U) return; var T = U.T;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-5 h-5') : ''; }
  function f(s) { var a = [].slice.call(arguments, 1); return String(s).replace(/%s/g, function () { return a.shift(); }); }
  function num(v) { return (+v || 0).toLocaleString('en-US'); }
  var ov = document.getElementById('cap-ov');
  if (ov) { var src = U.src.slice().sort(function (a, b) { return b.a - a.a || b.b - a.b; }), A = src.reduce(function (s, x) { return s + x.a; }, 0), P = src.reduce(function (s, x) { return s + x.b; }, 0), mx = Math.max.apply(null, src.map(function (x) { return x.a; }).concat([1]));
    var chg = function (a, b) { return b ? Math.round((a - b) / b * 100) : null; }, sg = function (d) { return (d > 0 ? '+' : d < 0 ? '−' : '') + Math.abs(d) + '%'; }, iso = function (s) { return '\u2066' + s + '\u2069'; }, d = chg(A, P), conv = U.waClicks ? Math.min(100, Math.round(U.waLeads / U.waClicks * 100)) + '%' : '-';
    var k = function (v, l, sub) { return '<div class="ui-kpi"><b>' + esc(v) + '</b><span>' + esc(l) + (sub ? '<br>' + esc(sub) : '') + '</span></div>'; };
    var chans = function () { var H = window.HUB; if (!H) return ''; var L = { 0: ['ds-dot--muted', T.s0], 1: ['ds-dot--ok', T.s1], 2: ['ds-dot--warn', T.s2] };
      return H.tiles.filter(function (t) { return (t.g === 'cap' || t.g === 'ads') && (t.s === 0 || t.s === 2); }).map(function (t) { var s = t.s == null ? null : L[t.s], tag = t.go ? 'a href="' + esc(t.u) + '"' : 'button type="button" data-ch="' + esc(t.id) + '"';
        return '<' + tag + ' class="cap-ch"><span class="cap-ch-i">' + ic(t.i, 'w-4 h-4') + '</span><span class="cap-ch-t"><b>' + esc(t.n) + '</b>' + (t.m ? '<small>' + esc(t.m) + '</small>' : '') + '</span>' + (s ? '<span class="ds-dot ' + s[0] + '" title="' + esc(s[1]) + '"></span><span class="sr-only">' + esc(s[1]) + '</span>' : '') + '</' + (t.go ? 'a' : 'button') + '>'; }).join(''); };
    ov.innerHTML = '<div class="ui-kpis">' + k(num(A), T.new, d == null ? '' : P < 10 ? f(T.was, P) : iso(sg(d)) + ' ' + T.vs) + k(num(U.lpViews), T.lp, f(T.lpN, U.lpN) + ' · ' + T.ever) + k(num(U.waClicks), T.wa, f(T.waConv, num(U.waLeads), conv).replace(' (-)', '') + ' · ' + T.ever + (T.co ? ' · ' + T.co : '')) + k(num(U.ref), T.ref, T.refD) + '</div>' +
      '<section class="hx-sec"><div class="flex flex-wrap items-center gap-2"><b class="text-sm text-ink-900">' + esc(T.title) + '</b>' + (src[0] && src[0].a ? '<span class="text-xs text-ink-500">' + esc(f(T.best, src[0].l)) + '</span>' : '') + '<a class="link text-xs ms-auto sl-tap" href="' + esc(U.prospects) + '">' + esc(T.open) + '</a></div>' +
      (A || P ? '<div class="space-y-1.5">' + src.filter(function (x) { return x.a || x.b; }).map(function (x) { var dd = chg(x.a, x.b);
        return '<a class="cap-src sl-src" href="' + esc(U.prospects + (U.prospects.indexOf('?') < 0 ? '?' : '&') + 'src=' + encodeURIComponent(x.k)) + '"><span class="truncate">' + esc(x.l) + '</span><span class="cap-bar"><i style="--w:' + (x.a / mx * 100) + '%;--c:rgb(var(--brand-600))"></i></span><b>' + num(x.a) + '</b><em class="' + (dd == null ? '' : dd >= 0 ? 'up' : 'down') + '" dir="' + (dd == null ? 'auto' : 'ltr') + '">' + (dd == null ? (x.a ? esc(T.fresh) : '') : sg(dd)) + '</em></a>'; }).join('') + '</div>'
        : '<div class="ds-state"><div class="ds-state-ico">' + ic('users', 'w-6 h-6') + '</div><div class="ds-state-text">' + esc(T.none) + '</div></div>') + '</section>' +
      '<section class="mt-5 cap-need"' + (chans() ? '' : ' hidden') + '><b class="text-sm text-ink-900 block mb-2">' + esc(T.channels) + '</b><div class="cap-chs">' + chans() + '</div></section>';
    requestAnimationFrame(function () { requestAnimationFrame(function () { ov.querySelectorAll('.cap-bar i').forEach(function (i) { i.classList.add('go'); }); }); });
    document.addEventListener('hub:mark', function () { var h = chans(); ov.querySelector('.cap-chs').innerHTML = h; ov.querySelector('.cap-need').hidden = !h; }); // حالة القناة تتحدث بعد الحفظ
    ov.addEventListener('click', function (e) { var b = e.target.closest('[data-ch]'); if (b) location.hash = '#' + b.dataset.ch; }); }

  ['#lp', '#wa'].forEach(function (sel) { var sec = document.querySelector(sel); if (!sec) return; var rows = [].slice.call(sec.querySelectorAll('.cap-row')); if (!rows.length) return; var shown = function (r) { return !!r.dataset.arch === sec.classList.contains('wa-old'); }; // المؤرشفة وحدها، أو الحالية وحدها
    rows.forEach(function (r) { r.hidden = !shown(r); }); sec.addEventListener('wa:paint', function () { rows.forEach(function (r) { r.hidden = !shown(r); }); if (paint) paint(); }); var paint = null;
    var par = rows[0].parentNode, mx = Math.max.apply(null, rows.map(function (r) { return +r.dataset.v || 0; }).concat([1])), open = false, q = '';
    rows.sort(function (a, b) { return (+b.dataset.l || 0) - (+a.dataset.l || 0) || (+b.dataset.v || 0) - (+a.dataset.v || 0); }).forEach(function (r) { par.appendChild(r);
      r.insertAdjacentHTML('beforeend', '<span class="cap-mini" aria-hidden="true"><i style="width:' + (+r.dataset.v || 0) / mx * 100 + '%"></i></span>'); });
    if (rows.length <= 5) return;
    var tools = document.createElement('div'); tools.className = 'flex items-center gap-2 mt-2';
    tools.innerHTML = '<label class="mk-search !w-56 !h-9"><input type="search" aria-label="' + esc(T.find) + '" placeholder="' + esc(T.find) + '"></label><span class="text-xs text-ink-500" role="status"></span><button type="button" class="link text-xs ms-auto"></button>'; par.after(tools);
    var btn = tools.querySelector('button'), inp = tools.querySelector('input'), no = tools.querySelector('[role=status]');
    paint = function () { var n = 0; rows.forEach(function (r) { var hit = shown(r) && (!q || (r.dataset.q || '').indexOf(q) >= 0); r.style.display = hit && (open || q || n < 5) ? '' : 'none'; if (hit) n++; }); no.textContent = n ? '' : T.noHit; btn.textContent = open ? T.less : f(T.all, rows.filter(shown).length); btn.setAttribute('aria-expanded', open); btn.style.display = q ? 'none' : ''; };
    btn.addEventListener('click', function () { open = !open; paint(); }); inp.addEventListener('input', function (e) { e.stopPropagation(); q = inp.value.trim().toLowerCase(); paint(); }); paint(); });
})();
