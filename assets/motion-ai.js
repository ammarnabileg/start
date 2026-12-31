/* إشارة المساعد إلى الزر في الصفحة. المكالمة الصوتية في voice-call.js */
(function () {
  var mq = matchMedia('(prefers-reduced-motion:reduce)'), MO = window.MO = window.MO || {}, C = window.CP || {}, L = C.va || {};
  function calm() { return mq.matches || !document.body.animate; }
  function mk(t, c, x) { var d = document.createElement(t); if (c) d.className = c; if (x) d.textContent = x; return d; }

  /* ---- أزرار الصفحة بأسمائها، ثم الإشارة إلى ما ذكره الرد ---- */
  function norm(s) { return (s || '').replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/[^\p{L}\p{N}]+/gu, ' ').replace(/(^| )\d+(?= |$)/g, ' ').replace(/ +/g, ' ').trim().toLowerCase(); }
  function name(b) { return (b.getAttribute('aria-label') || b.innerText || b.title || b.value || '').replace(/\s+/g, ' ').trim(); }
  function vis(b) { var r = b.getBoundingClientRect(); return r.width > 4 && r.height > 4 && !b.disabled && getComputedStyle(b).visibility !== 'hidden' && !b.closest('[inert]:not(#main),[hidden]'); }
  function list(sel) { return [].filter.call(document.querySelectorAll(sel), function (b) { if (b.closest('#cp,.cp-orb,[data-private],.mo-x')) return false; var n = name(b); return n.length > 1 && n.length < 41 && vis(b); }); }
  var MAIN = '#main button,#main a.btn-primary,#main a.btn-ghost,#main [role=tab],#main summary', NAV = '#nv a[href],#nv button,body>header button,body>header a';
  /* أسماء الأزرار الثابتة وحدها: ما داخل الصفوف والبطاقات قد يحمل اسم عميل */
  MO.controls = function () { var s = {}, o = []; list(MAIN).forEach(function (b) { var n = name(b); if (b.closest('tbody,li,article,[data-id]') || s[n] || o.length > 49) return; s[n] = 1; o.push(n); }); return o.join(' | ').slice(0, 1400); };
  MO.asksWhere = function (q) { return /(^|[\s؟?،])(أين|اين|وين|فين|منين|كيف|ازاي|إزاي|ازاى|إزاى|زر|زرار|اضغط|أضغط|ادوس|where|how|button|click)(?=$|[\s؟?،.])/i.test(q || ''); };
  MO.pointIn = function (box, rf, auto) {
    var w = [], F = []; box.querySelectorAll('strong,b,code').forEach(function (x) { w.push(x.textContent); }); (box.innerText || '').replace(/[«"“]([^»"”\n]{2,40})[»"”]/g, function (_, a) { w.push(a); }); w = w.map(norm).filter(Boolean); if (!w.length) return;
    var A = list(MAIN), N = list(NAV); w.forEach(function (n) { if (F.length > 1 || F.some(function (f) { return f.n === n; })) return; var is = function (b) { return norm(name(b)) === n; }, el = A.find(is) || N.find(is); if (el) F.push({ n: n, el: el }); });
    F.forEach(function (f) { var b = mk('button', 'cp-pt', (L.show || '%s').replace('%s', name(f.el))); b.type = 'button'; b.onclick = function () { MO.point(f.el, b, true); }; rf.prepend(b); });
    if (F.length && auto && innerWidth > 1023) setTimeout(function () { MO.point(F[0].el, box); }, 350);
  };
  var off = null;
  MO.point = function (el, from, focus) {
    if (off) off(); if (!el.isConnected || !vis(el)) return; if (innerWidth < 1024 && window.CP && CP.hide) CP.hide();
    var a = from && from.getBoundingClientRect(), r0 = el.getBoundingClientRect(); if (r0.top < 80 || r0.bottom > innerHeight - 60) el.scrollIntoView({ block: 'center', behavior: 'instant' });
    var r = el.getBoundingClientRect(), g = mk('div', 'mo-pt'), c = mk('div', 'mo-cur'); g.setAttribute('aria-hidden', 'true'); c.setAttribute('aria-hidden', 'true');
    c.innerHTML = '<svg viewBox="0 0 22 24" width="30" height="33"><path d="M3 2l15 11-7 1-4 7z" fill="#0b1712" stroke="#fff" stroke-width="1.6"/></svg>';
    function put() { r = el.getBoundingClientRect(); g.style.cssText = 'left:' + (r.left - 5) + 'px;top:' + (r.top - 5) + 'px;width:' + (r.width + 10) + 'px;height:' + (r.height + 10) + 'px;border-radius:' + (parseFloat(getComputedStyle(el).borderRadius) + 5 || 10) + 'px'; c.style.left = r.left + r.width / 2 + 'px'; c.style.top = r.top + r.height * .55 + 'px'; }
    document.body.append(g, c); put(); if (focus) el.focus({ preventScroll: true });
    if (!calm()) { if (a) c.animate([{ transform: 'translate(' + (a.left + a.width / 2 - r.left - r.width / 2) + 'px,' + (Math.min(innerHeight - 60, Math.max(60, a.top)) - r.top) + 'px)' }, { transform: 'none' }], { duration: 700, easing: 'cubic-bezier(.3,.7,.2,1)' }); g.animate([{ opacity: 0, transform: 'scale(1.5)' }, { opacity: 1, transform: 'none' }], { duration: 300, delay: a ? 600 : 0, fill: 'backwards' }); g.animate([{ transform: 'none' }, { transform: 'scale(1.06)' }, { transform: 'none' }], { duration: 700, delay: 950, iterations: 4 }); }
    var t = setTimeout(function () { off && off(); }, 7000); addEventListener('scroll', put, { passive: true, capture: true }); addEventListener('resize', put); el.addEventListener('click', end);
    function end() { clearTimeout(t); g.remove(); c.remove(); removeEventListener('scroll', put, { capture: true }); removeEventListener('resize', put); el.removeEventListener('click', end); off = null; } off = end;
  };
})();
