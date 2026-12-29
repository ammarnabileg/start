/* قائمة البريد: قائمة العرض، والتحميل عند النهاية، والسحب الجانبي على الجوال */
(function () {
  var M = window.MI; if (!M) return; var W = M.W, L = M.L, T = M.T, e = M.e, rtl = document.documentElement.dir === 'rtl';
  // قائمة العرض
  var V = document.getElementById('mi-vw'), B = W.querySelector('[data-vw]');
  V.querySelectorAll('input').forEach(function (i) { var k = i.name.slice(2); i.checked = M.pr()[k] === i.value; i.onchange = function () { M.setp(k, i.value); }; });
  V.addEventListener('toggle', function (ev) { if (ev.newState !== 'open') return; var a = B.getBoundingClientRect(), w = V.offsetWidth, x = rtl ? a.left : a.right - w; V.style.left = Math.max(8, Math.min(x, innerWidth - w - 8)) + 'px'; V.style.top = Math.min(a.bottom + 6, Math.max(8, innerHeight - V.offsetHeight - 8)) + 'px'; });
  // الشعار فوق الحروف: إن تعذّر تبقى الحروف
  L.addEventListener('error', function (ev) { if (ev.target.matches && ev.target.matches('.mi-av img')) ev.target.remove(); }, true);
  // التحميل عند الاقتراب من النهاية. بعد 3 صفحات بلا تمرير ننتظر ضغطة
  var io = null, n = 0; addEventListener('scroll', function () { n = 0; }, true);
  M.more = function (el) { if (io) io.disconnect(); if (!window.IntersectionObserver) return; var s = M.sc(); io = new IntersectionObserver(function (l) { if (!l[0].isIntersecting || n >= 3 || M.picking()) return; var b = el.querySelector('button'); if (!b || b.disabled || !el.isConnected) return; n++; b.click(); }, { root: s === L ? L : null, rootMargin: '0px 0px 320px 0px' }); setTimeout(function () { if (el.isConnected) io.observe(el); }, 150); };
  // السحب: نحو نهاية السطر أرشفة (أو تأجيل)، ونحو بدايته مقروءة وغير مقروءة
  var g = T.mg && T.mg.on, st = null, skip = 0;
  function kind(x, d) { if (d > 0) return g && x.querySelector('[data-q=arch]') ? ['arch', T.li.ar, 'folder'] : x.querySelector('[data-q=snooze]') ? ['snooze', T.mk.snooze, 'clock'] : null; var q = x.querySelector('[data-q=read],[data-q=unread]'); return q ? [q.dataset.q, q.title, 'mail'] : null; }
  function end(go) { if (!st) return; var s = st; st = null; if (!s.on) return; skip = Date.now(); s.b.style.transition = 'transform .18s'; s.b.style.transform = ''; setTimeout(function () { s.b.style.transition = ''; if (s.t) s.t.remove(); }, 190); if (go && s.k && Math.abs(s.d) > 84) M.act(s.x, s.k[0]); }
  L.addEventListener('touchstart', function (ev) { var b = ev.target.closest('.mi-rb'); if (!b || ev.touches.length > 1 || M.picking()) { st = null; return; } var t = ev.touches[0]; st = { x: b.parentNode, b: b, X: t.clientX, Y: t.clientY, d: 0, on: false }; }, { passive: true });
  L.addEventListener('touchmove', function (ev) {
    if (!st) return; var t = ev.touches[0], dx = t.clientX - st.X, dy = t.clientY - st.Y; if (!st.on) { if (Math.abs(dy) > 10 && Math.abs(dy) > Math.abs(dx)) { st = null; return; } if (Math.abs(dx) < 12 || Math.abs(dx) < Math.abs(dy) * 1.4) return; st.on = true; }
    if (ev.cancelable) ev.preventDefault(); var d = rtl ? -dx : dx, k = kind(st.x, d); if (!k) { dx = dx / 6; d = 0; } st.d = d; if (!st.k || !k || st.k[0] !== k[0]) { if (st.t) st.t.remove(); st.t = null; if (k) { st.t = document.createElement('span'); st.t.className = 'mi-sw ' + k[0] + (d < 0 ? ' b' : ''); st.t.setAttribute('aria-hidden', 'true'); st.t.innerHTML = M.ic(k[2], 'w-5 h-5') + e(k[1]); st.x.insertBefore(st.t, st.b); } } st.k = k; if (st.t) st.t.classList.toggle('go', Math.abs(d) > 84); st.b.style.transform = 'translateX(' + Math.max(-150, Math.min(150, dx)) + 'px)';
  }, { passive: false });
  L.addEventListener('touchend', function () { end(true); }); L.addEventListener('touchcancel', function () { end(false); });
  L.addEventListener('click', function (ev) { if (Date.now() - skip < 350) { ev.preventDefault(); ev.stopImmediatePropagation(); } }, true);
})();
