/* كرة الصوت في المساعد، وإشارته إلى الزر في الصفحة. لا شيء يُرسل قبل أن يضغط المستخدم «اسأل» */
(function () {
  var mq = matchMedia('(prefers-reduced-motion:reduce)'), MO = window.MO = window.MO || {}, C = window.CP || {}, L = C.va || {};
  function calm() { return mq.matches || !document.body.animate; }
  function mk(t, c, x) { var d = document.createElement(t); if (c) d.className = c; if (x) d.textContent = x; return d; }

  /* ---- الكرة ---- */
  MO.orb = function (o) {
    var SR = window.SpeechRecognition || window.webkitSpeechRecognition, P = o.panel, old = P.querySelector('.cp-orb'); if (!SR || old) return;
    var W = mk('div', 'cp-orb'), cv = mk('canvas'), st = mk('p', 'cp-orb-s', L.listen), tx = mk('p', 'cp-orb-t'), bar = mk('div', 'cp-orb-b'), go = mk('button', 'btn-primary', L.ask), ed = mk('button', 'btn-ghost', L.edit), re = mk('button', 'btn-ghost', L.again), x = mk('button', 'btn-ghost', L.close);
    W.setAttribute('role', 'dialog'); W.setAttribute('aria-label', L.title); st.setAttribute('role', 'status'); tx.dir = 'auto'; cv.setAttribute('aria-hidden', 'true'); [go, ed, re, x].forEach(function (b) { b.type = 'button'; bar.appendChild(b); }); W.append(cv, st, tx, bar); P.appendChild(W);
    var rec = null, on = false, said = '', lvl = 0, to = 0, au = null, an = null, buf = null, ms = null, raf = 0, dead = false, g = cv.getContext('2d'), Z = 220, D = Math.min(2, devicePixelRatio || 1); cv.width = cv.height = Z * D; g.scale(D, D);
    function draw(t) {
      if (dead) return; if (an) { an.getByteTimeDomainData(buf); var s = 0; for (var i = 0; i < buf.length; i++) { var v = (buf[i] - 128) / 128; s += v * v; } to = Math.min(1, Math.sqrt(s / buf.length) * 5); } else to *= .95;
      lvl += (to - lvl) * .18; g.clearRect(0, 0, Z, Z); var q = calm() ? 0 : t / 1000;
      [[26, .16, '#7fe3b1'], [13, .34, '#12d98a'], [0, 1, '#0fbf6b']].forEach(function (k, j) { g.beginPath(); for (var i = 0; i <= 72; i++) { var a = i / 72 * 6.28319, r = 52 + k[0] * (.5 + lvl) + lvl * 14 + Math.sin(a * 3 + q * 2.2 + j) * (2 + lvl * 9) + Math.sin(a * 5 - q * 3 + j * 2) * (1 + lvl * 6); g.lineTo(Z / 2 + Math.cos(a) * r, Z / 2 + Math.sin(a) * r); } g.globalAlpha = k[1] * (on ? 1 : .55); g.fillStyle = k[2]; g.fill(); });
      g.globalAlpha = 1; raf = 0; if (on || lvl > .02) raf = requestAnimationFrame(draw); // بعد انتهاء الكلام تقف الكرة ولا يبقى مؤقّت
    }
    function wake() { if (!raf && !dead) raf = requestAnimationFrame(draw); }
    function mute() { an = null; if (ms) ms.getTracks().forEach(function (k) { k.stop(); }); if (au) au.close().catch(function () {}); ms = au = null; }
    function state(m) { st.textContent = m; go.hidden = ed.hidden = on || !said; re.hidden = on; }
    function listen() {
      said = ''; tx.textContent = ''; on = true; state(L.listen); var bad = ''; rec = new SR(); rec.lang = document.documentElement.lang === 'ar' ? 'ar-EG' : 'en-US'; rec.interimResults = true; rec.continuous = false;
      rec.onresult = function (e) { var t = ''; for (var i = 0; i < e.results.length; i++) t += e.results[i][0].transcript; said = t.trim(); tx.textContent = said; if (!an) to = .75; wake(); };
      rec.onerror = function (e) { if (e.error === 'not-allowed' || e.error === 'service-not-allowed') bad = L.denied; else if (e.error !== 'no-speech' && e.error !== 'aborted') bad = C.err; };
      rec.onend = function () { on = false; rec = null; mute(); if (dead) return; state(bad || (said ? L.done : L.none)); wake(); (said ? go : re).focus(); };
      try { rec.start(); } catch (e) { rec.onend(); return; } wake();
      // قياس مستوى الصوت على الكمبيوتر وحده: على الجوال يتنازع هو والتعرف على الميكروفون
      if (matchMedia('(pointer:fine)').matches && navigator.mediaDevices && window.AudioContext && !calm()) navigator.mediaDevices.getUserMedia({ audio: true }).then(function (s) { if (dead || !on) return s.getTracks().forEach(function (k) { k.stop(); }); ms = s; au = new AudioContext(); an = au.createAnalyser(); an.fftSize = 512; buf = new Uint8Array(512); au.createMediaStreamSource(s).connect(an); }).catch(function () {});
    }
    function close() { if (dead) return; dead = true; cancelAnimationFrame(raf); if (rec) rec.abort(); mute(); W.remove(); if (o.back) o.back(); }
    W.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.stopPropagation(); close(); } else if (e.key === 'Tab') { var b = [go, ed, re, x].filter(function (k) { return !k.hidden; }), i = b.indexOf(document.activeElement) + (e.shiftKey ? -1 : 1); e.preventDefault(); b[(i + b.length) % b.length].focus(); } });
    go.onclick = function () { var q = said; o.back = null; close(); o.ask(q); }; ed.onclick = function () { var q = said; close(); o.edit(q); }; re.onclick = listen; x.onclick = close; W.tabIndex = -1; listen(); x.focus();
    MO.orbClose = close;
  };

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
