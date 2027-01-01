/* صفحة هبوط الأداة المجانية: كل الأمثلة تعمل في المتصفح ولا ترسل شيئًا. الطلب الوحيد هو التحليل نفسه بضغطة الزائر */
(function () {
  var D = JSON.parse(document.getElementById('gd').textContent), T = D.t, P = D.p, H = document.documentElement, rtl = H.dir === 'rtl', calm = matchMedia('(prefers-reduced-motion:reduce)').matches, IO = window.IntersectionObserver;
  function $(i) { return document.getElementById(i); }
  function all(s, r) { return [].slice.call((r || document).querySelectorAll(s)); }
  function e(s) { return String(s).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); }
  function f(s, a, b) { return s.replace('%1$s', a).replace('%2$s', b).replace('%s', a); }
  function svg(d) { return '<svg class="hn-i" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="' + d + '"/></svg>'; }
  function press(box, b) { all('button', box).forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); }
  function days(n) { return n < 3 ? T.days[n] : f(n < 11 ? T.days[3] : T.days[4], n); }
  function copy(t, done) { function old() { var a = document.createElement('textarea'); a.value = t; a.style.cssText = 'position:fixed;opacity:0'; document.body.appendChild(a); a.select(); try { if (document.execCommand('copy')) done(); } catch (x) {} a.remove(); } if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(t).then(done, old); else old(); }
  function keep(k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (x) {} return null; }
  function seen(el, fn, th) { if (!IO) return fn(true); new IO(function (l) { fn(l[l.length - 1].isIntersecting); }, { threshold: th || 0 }).observe(el); }

  /* ---- الرابط: تنظيف وتحقق واقتراح ---- */
  var TY = { con: 'com', cmo: 'com', ocm: 'com', vom: 'com', cm: 'com', comm: 'com', coom: 'com', nte: 'net', ogr: 'org' }, MAILS = /^(gmail|hotmail|outlook|yahoo|icloud|live)\./i;
  function clean(v) { v = v.trim().replace(/\s+/g, '').replace(/[،,]/g, '.'); return v.replace(/^(https?:)\/*(?=[^\/])/i, '$1//').replace(/^(https?:\/\/)(https?:\/\/)+/i, '$1'); }
  function host(v) { return clean(v).replace(/^https?:\/\//i, '').split(/[\/?#]/)[0]; }
  function valid(h) { return /^([\p{L}\p{N}]([\p{L}\p{N}-]*[\p{L}\p{N}])?\.)+\p{L}[\p{L}\p{N}-]+$/u.test(h); }
  function guess(h) { var p = h.split('.'), l = p.pop().toLowerCase(); return p.length && TY[l] ? p.concat(TY[l]).join('.') : ''; }
  all('.gl-f').forEach(function (fm) {
    var u = fm.querySelector('[name=u]'), box = u.parentNode, h = fm.querySelector('.gl-h'), er = fm.querySelector('.gl-er');
    function say(c, t, use) { h.className = 'gl-h' + (c ? ' ' + c : ''); h.textContent = t; if (!use) return; var b = document.createElement('button'); b.type = 'button'; b.textContent = T.use; b.onclick = function () { u.value = use; u.dispatchEvent(new Event('input', { bubbles: true })); u.focus(); }; h.append(' ', b); }
    function look(strict) {
      var v = clean(u.value), d = host(v), at = v.indexOf('@'), g; box.classList.remove('ok'); u.removeAttribute('aria-invalid');
      if (!v) { var last = keep('gl_url'); if (strict) { say('no', T.bad); return false; } say('', last ? f(T.last, last) : '', last || ''); return false; }
      if (at > 0 && !/^https?:/i.test(v)) { var m = v.slice(at + 1); valid(m) && !MAILS.test(m) ? say('no', f(T.mail, m), m) : say('no', T.bad); return false; }
      if ((g = guess(d))) { say('no', f(T.typo, g), g); return strict ? valid(d) : false; }
      if (valid(d)) { box.classList.add('ok'); say('ok', T.good); return true; }
      say(strict ? 'no' : '', strict ? T.bad : ''); return false;
    }
    u.addEventListener('input', function () { if (er) { er.remove(); er = null; } look(false); if (fm.id === 'start') mirror(host(u.value)); });
    u.addEventListener('paste', function () { setTimeout(function () { u.value = clean(u.value); u.dispatchEvent(new Event('input', { bubbles: true })); }); });
    u.addEventListener('blur', function () { u.value = clean(u.value); });
    fm.addEventListener('submit', function (ev) {
      u.value = clean(u.value); if (!look(true)) { ev.preventDefault(); u.setAttribute('aria-invalid', 'true'); u.focus(); return; }
      var fi = fm.querySelector('[type=file]'); if (fi && fi.validationMessage) { ev.preventDefault(); fi.closest('details').open = true; return; }
      keep('gl_url', host(u.value)); wait(host(u.value)); fm.querySelector('.hn-url button').disabled = true;
    });
    if (!u.value) look(false); else if (!er) look(false);
  });
  addEventListener('pageshow', function (ev) { if (!ev.persisted) return; all('.gl-f .hn-url button').forEach(function (b) { b.disabled = false; }); clearInterval(w8); var d = $('w8'); if (d.open) d.close(); });
  addEventListener('keydown', function (ev) { if (ev.key !== '/' || ev.ctrlKey || ev.metaKey || ev.altKey || /INPUT|TEXTAREA|SELECT/.test(ev.target.tagName) || $('w8').open) return; ev.preventDefault(); $('hu-a').focus(); $('start').scrollIntoView({ block: 'center' }); });

  /* ---- نافذة الانتظار: وقت فعلي ونصائح، بلا نسبة مخترعة ---- */
  var w8 = 0;
  function wait(d) { var w = $('w8'), t0 = Date.now(), tp = all('p', $('w8t')), i = 0; $('w8u').textContent = d; $('w8s').textContent = ''; if (w.showModal) w.showModal(); clearInterval(w8); w8 = setInterval(function () { var s = Math.round((Date.now() - t0) / 1000); $('w8s').textContent = f(T.el, s); if (s && s % 6 === 0) { tp[i].hidden = true; tp[i = (i + 1) % tp.length].hidden = false; } }, 1000); }
  $('w8').addEventListener('cancel', function (ev) { ev.preventDefault(); });

  /* ---- ملف الشركة بالسحب ---- */
  (function () {
    var z = $('dz'), i = $('hf'), s = $('dzS'), rm = s.querySelector('button');
    function show() { var x = i.files[0], m = ''; if (x) { if (!/\.(pdf|docx|pptx|txt)$/i.test(x.name)) m = T.fty; else if (x.size > 15728640) m = T.fbig; } i.setCustomValidity(m); s.hidden = !x; s.firstElementChild.textContent = m || (x ? x.name + ' (' + Math.max(.1, x.size / 1048576).toFixed(1) + ' ' + T.mb + ')' : ''); }
    i.addEventListener('change', show); rm.onclick = function () { i.value = ''; show(); i.focus(); };
    ['dragenter', 'dragover'].forEach(function (k) { z.addEventListener(k, function (ev) { ev.preventDefault(); z.classList.add('ov'); }); }); ['dragleave', 'drop'].forEach(function (k) { z.addEventListener(k, function () { z.classList.remove('ov'); }); });
    z.addEventListener('drop', function (ev) { ev.preventDefault(); var fl = ev.dataTransfer.files; if (!fl.length) return; var dt = new DataTransfer(); dt.items.add(fl[0]); i.files = dt.files; show(); });
  })();

  /* ---- المشهد: الموقع يُقرأ فيخرج التقرير ---- */
  var st = $('stage'), base = $('stU').textContent;
  function mirror(d) { $('stU').textContent = d || base; }
  mirror(host($('hu-a').value));
  if (!calm && IO) (function () {
    var li = all('#stC li'), z = all('#stK [data-z]'), n = -1, tm = 0, on = false; st.classList.add('go'); li.forEach(function (l) { l.classList.add('w'); });
    function step() { if (!on) return; n++; z.forEach(function (x) { x.classList.remove('on'); }); li.forEach(function (x) { x.classList.remove('on'); }); if (n < 4) { z[n].classList.add('on'); li[n].classList.remove('w'); li[n].classList.add('on'); tm = setTimeout(step, 1500); } else tm = setTimeout(function () { li.forEach(function (x) { x.classList.add('w'); }); n = -1; tm = setTimeout(step, 700); }, 4200); }
    seen(st, function (v) { clearTimeout(tm); if (v && !on) { on = true; tm = setTimeout(step, 400); } else if (!v) on = false; st.classList.toggle('go', v); }, .2);
    if (matchMedia('(hover:hover)').matches) { var br = st.firstElementChild, q = 0; document.querySelector('.hn-hero').addEventListener('pointermove', function (ev) { if (q) return; q = requestAnimationFrame(function () { q = 0; var r = st.getBoundingClientRect(); br.style.setProperty('--rx', ((ev.clientX - r.left - r.width / 2) / innerWidth * 9).toFixed(2)); br.style.setProperty('--ry', (-(ev.clientY - r.top - r.height / 2) / innerHeight * 5).toFixed(2)); }); }); }
  })();

  /* ---- التقرير النموذجي ---- */
  var S = { i: 0, k: 'tn', sort: 0, co: 0, vo: 0, q: 0, fx: [] }, pn = $('sPane'), tb = $('sTabs');
  function ring(p, a, b) { return '<div class="gl-rg" style="--p:' + p + '"><svg viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="52"/><circle cx="60" cy="60" r="52" pathLength="100"/></svg><p><b>' + a + '</b><small>/ ' + b + '</small></p></div>'; }
  function seg(k, l, v) { return '<div class="hn-seg" role="group">' + l.map(function (t, i) { return '<button type="button" data-set="' + k + '" data-v="' + i + '" aria-pressed="' + (i === v) + '">' + e(t) + '</button>'; }).join('') + '</div>'; }
  var bad = D.c.filter(function (c) { return c.b && c.f; }).slice(0, 4);
  var V = {
    tn: function (s) { var l = s.t.slice().sort(function (a, b) { return S.sort ? a[2] - b[2] : b[3] - a[3]; }); return seg('sort', [T.best, T.soon], S.sort) + '<ul class="gl-tl">' + l.map(function (x) { return '<li><span><b>' + e(x[0]) + '</b><small>' + e(x[1]) + '</small></span><em' + (x[2] < 7 ? ' class="hot"' : '') + '>' + e(days(x[2])) + '</em><span class="gl-mt"><i style="--p:' + x[3] + '%"></i>' + (D.ar ? T.fit + ' ' + x[3] + '%' : x[3] + '% ' + T.fit) + '</span></li>'; }).join('') + '</ul>'; },
    co: function (s) { var c = s.c[S.co]; return '<div class="gl-2"><div class="gl-li">' + s.c.map(function (x, i) { return '<button type="button" data-set="co" data-v="' + i + '" aria-pressed="' + (i === S.co) + '"><i>' + svg(P.co) + '</i>' + e(x[0]) + '</button>'; }).join('') + '</div><div class="gl-dd"><h3>' + e(T.why) + '</h3><p>' + e(c[1]) + '</p><h3 style="margin-top:1.2rem">' + e(T.ppl) + '</h3><ul>' + c[2].map(function (p) { return '<li><b>' + e(p) + '</b><i aria-hidden="true" dir="ltr">xxxx@xxxx.xxx</i></li>'; }).join('') + '</ul><small>' + e(T.hid) + '</small></div></div>'; },
    po: function (s) { var x = s.p[S.vo] || s.p[0]; return '<div class="gl-ps"><div>' + (s.p.length > 1 ? seg('vo', T.vo, S.vo) : '') + '<div class="gl-pc"><header><i>' + svg(P.co) + '</i><span>' + e(T.co) + '<small>LinkedIn</small></span></header><p class="tx" id="sTx">' + e(x) + '</p></div></div><aside><button type="button" class="hn-b" data-copy>' + e(T.copy) + '</button><p>' + e(f(T.chars, x.length)) + '</p></aside></div>'; },
    ad: function (s) { return '<div class="gl-ps"><div class="gl-pc"><header><i>' + svg(P.co) + '</i><span>' + e(T.co) + '<small>' + e(T.spon) + '</small></span></header><div class="gl-im"><span>' + e(s.a[0]) + '</span></div><p>' + e(s.a[1]) + '</p></div><aside><h3>' + e(T.tgt) + '</h3><div class="gl-tg">' + s.a[2].map(function (x) { return '<span>' + e(x) + '</span>'; }).join('') + '</div></aside></div>'; },
    qa: function (s) { var x = s.q[S.q]; return '<div class="gl-2"><div class="gl-li">' + s.q.map(function (y, i) { return '<button type="button" data-set="q" data-v="' + i + '" aria-pressed="' + (i === S.q) + '">' + e(y[0]) + '</button>'; }).join('') + '</div><div class="gl-ch"><p class="hn-mt">' + e(T.ask) + '</p><p class="hn-bb">' + e(x[0]) + '</p><p class="hn-bb me">' + e(x[1]) + '</p></div></div>'; },
    ck: function () { var ok = 38 + S.fx.length, left = bad.length - S.fx.length; return '<div class="gl-cks">' + ring(ok * 2, ok, 50) + '<div><h3>' + e(f(T.ckh, ok, 50)) + '</h3><ul>' + bad.map(function (c, i) { var y = S.fx.indexOf(i) >= 0; return '<li' + (y ? ' class="ok"' : '') + '>' + svg(y ? P.ok : P.no) + '<b>' + e(c.n) + '</b><small>' + e(c.f) + '</small></li>'; }).join('') + '</ul>' + (left ? '<button type="button" class="hn-b" data-fix>' + e(T.fix) + '</button>' : '<p class="hn-mt">' + e(T.perf) + '</p>') + '</div></div>'; }
  };
  function draw(still) { var hit = still && pn.contains(document.activeElement) ? document.activeElement.dataset : null; pn.innerHTML = V[S.k](D.s[S.i]); if (still) all(':scope>*', pn).forEach(function (x) { x.style.animation = 'none'; }); if (hit) { var b = hit.set ? pn.querySelector('[data-set="' + hit.set + '"][data-v="' + hit.v + '"]') : pn.querySelector('[data-fix]'); (b || pn).focus({ preventScroll: true }); } }
  function tab(k, focus) { S.k = k; all('button', tb).forEach(function (b) { var on = b.dataset.k === k; b.setAttribute('aria-selected', on); b.tabIndex = on ? 0 : -1; if (on) { pn.setAttribute('aria-labelledby', b.id); if (focus) b.focus({ preventScroll: true }); if (tb.scrollWidth > tb.clientWidth) { var r = b.getBoundingClientRect(), o = tb.getBoundingClientRect(); tb.scrollBy({ left: r.left + r.width / 2 - o.left - o.width / 2, behavior: calm ? 'auto' : 'smooth' }); } } }); draw(); }
  tb.addEventListener('click', function (ev) { var b = ev.target.closest('button'); if (b) { stop(); tab(b.dataset.k); } });
  tb.addEventListener('keydown', function (ev) { var ks = Object.keys(V), i = ks.indexOf(S.k), d = ev.key === 'ArrowRight' ? 1 : ev.key === 'ArrowLeft' ? -1 : 0; if (rtl) d = -d; if (ev.key === 'Home') i = 0; else if (ev.key === 'End') i = ks.length - 1; else if (d) i = (i + d + ks.length) % ks.length; else return; ev.preventDefault(); stop(); tab(ks[i], true); });
  $('sInd').addEventListener('click', function (ev) { var b = ev.target.closest('button'); if (!b) return; press(this, b); S.i = all('button', this).indexOf(b); S.co = S.q = 0; $('sH').textContent = D.s[S.i].h; draw(); });
  pn.addEventListener('click', function (ev) {
    var b = ev.target.closest('button'); if (!b) return; stop();
    if (b.dataset.set) { S[b.dataset.set] = +b.dataset.v; draw(true); }
    else if ('fix' in b.dataset) { for (var i = 0; i < bad.length; i++) if (S.fx.indexOf(i) < 0) { var was = pn.querySelector('.gl-rg').style.getPropertyValue('--p'); S.fx.push(i); draw(true); if (!calm) { var r = pn.querySelector('.gl-rg'), now = r.style.getPropertyValue('--p'); r.style.setProperty('--p', was); r.offsetWidth; r.style.setProperty('--p', now); } break; } }
    else if ('copy' in b.dataset) copy($('sTx').textContent, function () { b.textContent = T.copied; $('say').textContent = T.copied; setTimeout(function () { if (b.isConnected) b.textContent = T.copy; }, 1700); });
  });
  var pl = $('sPlay'), run = null;
  function face(on) { pl.lastElementChild.textContent = on ? T.stop : T.play; pl.querySelector('path').setAttribute('d', on ? 'M6 5h4v14H6zM14 5h4v14h-4z' : 'M7 4l13 8-13 8z'); }
  function stop() { if (!run) return; clearTimeout(run.t); if (run.b) run.b.remove(); run = null; face(false); }
  function go(ks, i) { if (i >= ks.length) return stop(); tab(ks[i]); var b = document.createElement('i'); if (run.b) run.b.remove(); run.b = b; tb.querySelector('[aria-selected=true]').appendChild(b); if (!calm) b.animate([{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }], { duration: 3200 }); run.t = setTimeout(function () { go(ks, i + 1); }, 3200); }
  pl.onclick = function () { if (run) return stop(); run = {}; face(true); go(Object.keys(V), 0); };
  seen($('sample'), function (v) { if (!v) stop(); }); draw(true);

  /* ---- السوق: الدولة تنتقل إلى النموذج ---- */
  var mk = $('mkC');
  function market(c, tell) { all('[name=c]').forEach(function (x) { x.value = c; }); if (!mk) return; all('button', mk).forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.c === c); }); all('#tick li').forEach(function (l) { l.style.opacity = tell && l.dataset.c !== c ? .45 : ''; }); if (tell) { $('mkS').textContent = f(T.mk, D.names[c] || c); $('mkG').hidden = false; } }
  if (mk) { mk.addEventListener('click', function (ev) { var b = ev.target.closest('button'); if (b) market(b.dataset.c, true); }); $('mkG').addEventListener('click', function () { setTimeout(function () { $('hu-a').focus({ preventScroll: true }); }, 50); }); }
  var sel = document.querySelector('#start [name=c]'); sel.addEventListener('change', function () { market(sel.value, false); });
  (function () { var k = $('hl'), h = document.querySelector('input[name=l]'); k.addEventListener('change', function () { h.value = k.value; }); })();
  (function () { var b = document.querySelector('[data-n]'); if (!b || calm || !IO) return; var n = +b.dataset.n, done = false; seen(b, function (v) { if (!v || done) return; done = true; var t0 = 0; requestAnimationFrame(function g(t) { t0 = t0 || t; var p = Math.min(1, (t - t0) / 1100); b.textContent = Math.round(n * (1 - Math.pow(1 - p, 3))).toLocaleString('en-US'); if (p < 1) requestAnimationFrame(g); }); }, .6); })();
  (function () { var t = $('tick'); if (!t || calm || !IO) return; var on = false, hold = false, x = 0, d = 1, last = 0; ['pointerenter', 'focusin', 'pointerdown', 'wheel'].forEach(function (k) { t.addEventListener(k, function () { hold = true; }, { passive: true }); }); ['pointerleave', 'focusout'].forEach(function (k) { t.addEventListener(k, function () { hold = false; x = Math.abs(t.scrollLeft); last = 0; }); });
    function g(n) { if (!on) return; if (last && !hold) { var mx = t.scrollWidth - t.clientWidth; x += d * Math.min(60, n - last) * .03; if (x >= mx || x <= 0) { d = x <= 0 ? 1 : -1; x = Math.max(0, Math.min(mx, x)); } t.scrollLeft = rtl ? -x : x; } last = n; requestAnimationFrame(g); }
    seen(t, function (v) { if (v && !on) { on = true; last = 0; requestAnimationFrame(g); } else if (!v) on = false; }); })();

  /* ---- الفحوص الخمسون ---- */
  (function () {
    var C = D.c, box = $('ckD'), dots = all('button', box), cur = 0, flt = '', orig = C.map(function (c) { return c.b; });
    function score() { var ok = C.filter(function (c) { return !c.b; }).length, r = $('ckR'), left = C.length - ok; r.style.setProperty('--p', ok / C.length * 100); $('ckN').textContent = ok; r.setAttribute('aria-label', f(T.ckh, ok, C.length)); $('ckL').textContent = left ? f(T.left, left) : T.perf; }
    function paint() { dots.forEach(function (d, i) { d.classList.toggle('bad', !!C[i].b); d.classList.toggle('dim', flt !== '' && String(C[i].b) !== flt); d.setAttribute('aria-pressed', i === cur); d.tabIndex = i === cur ? 0 : -1; d.setAttribute('aria-label', C[i].n + (D.ar ? '، ' : ', ') + (C[i].b ? T.cbad : T.cgood)); }); }
    function show(i) { cur = i; var c = C[i]; paint(); $('ckT').innerHTML = '<span class="hn-tg' + (c.b ? ' bad' : '') + '">' + e(c.b ? T.cbad : T.cgood) + '</span><h3>' + e(c.n) + '</h3><p>' + e(c.f || T.cno) + '</p>' + (orig[i] ? '<button type="button" class="' + (c.b ? 'hn-b' : 'hn-b2') + '">' + e(c.b ? T.cfix : T.cun) + '</button>' : ''); }
    box.addEventListener('click', function (ev) { var b = ev.target.closest('button'); if (b) show(+b.dataset.i); });
    box.addEventListener('keydown', function (ev) { var s = rtl ? -1 : 1, d = { ArrowRight: s, ArrowLeft: -s, ArrowDown: 10, ArrowUp: -10 }[ev.key]; if (!d) return; var n = cur + d; if (n < 0 || n >= C.length) return; ev.preventDefault(); show(n); dots[n].focus(); });
    $('ckT').addEventListener('click', function (ev) { if (!ev.target.closest('button')) return; C[cur].b = C[cur].b ? 0 : 1; var d = dots[cur]; d.classList.remove('fx'); d.offsetWidth; d.classList.add('fx'); show(cur); score(); $('ckT').querySelector('button').focus({ preventScroll: true }); });
    $('ckF').addEventListener('click', function (ev) { var b = ev.target.closest('button'); if (!b) return; press(this, b); flt = b.dataset.f; paint(); });
    show(Math.max(0, orig.indexOf(1))); if (calm || !IO) score(); else { $('ckN').textContent = '0'; var once = false; seen($('ckR'), function (v) { if (v && !once) { once = true; score(); } }, .4); }
  })();

  /* ---- الحاسبة ---- */
  (function () {
    var A = $('vA'), B = $('vB'), C = $('vC'), U = $('vU'), ST = [1000, 2500, 5000, 10000, 25000, 50000, 100000, 250000, 500000, 1000000, 2500000, 5000000, 10000000], bars = all('i', $('vG')), shown = 0, raf = 0;
    function m(v) { try { return new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(v) + ' ' + (D.ar ? U.selectedOptions[0].textContent : U.value); } catch (x) { return v + ' ' + U.value; } }
    function put(v) { var o = $('vO'); if (!o.firstChild) o.innerHTML = '<bdi></bdi><i></i>'; o.firstChild.textContent = v.toLocaleString('en-US'); o.lastChild.textContent = D.ar ? U.selectedOptions[0].textContent : U.value; }
    function calc() { var a = +A.value, b = +B.value, c = ST[+C.value], y = Math.round(a * 12 * b / 100 * c), w = a * 12 * b / 100; all('output').forEach(function (o) { var k = o.htmlFor.value; o.textContent = k === 'vA' ? a : k === 'vB' ? b + '%' : m(c); }); C.setAttribute('aria-valuetext', m(c));
      bars.forEach(function (x, i) { x.style.setProperty('--h', Math.max(4, (i + 1) / 12 * 100 * (.35 + .65 * (b / 80))) + '%'); });
      cancelAnimationFrame(raf); var from = shown, t0 = 0; shown = y; if (calm) return put(y); raf = requestAnimationFrame(function g(t) { t0 = t0 || t; var p = Math.min(1, (t - t0) / 350); put(Math.round(from + (y - from) * (1 - Math.pow(1 - p, 3)))); if (p < 1) raf = requestAnimationFrame(g); }); }
    [A, B, C, U].forEach(function (x) { x.addEventListener('input', calc); }); calc();
  })();

  /* ---- المجاني والحساب ---- */
  all('#frL li').forEach(function (l, i) { l.style.setProperty('--i', i); }); $('frS').addEventListener('click', function (ev) { var b = ev.target.closest('button'); if (!b) return; press(this, b); $('frL').classList.toggle('ac', b.dataset.v === '1'); });

  /* ---- البحث في الأدوات والأسئلة ---- */
  function norm(s) { return s.toLowerCase().replace(/[\u064B-\u0652]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي'); }
  (function () { var q = $('fQ'), c = '', li = all('#fL li'); function find() { var w = norm(q.value.trim()), n = 0; li.forEach(function (l) { var y = (!c || l.dataset.c === c) && (!w || norm(l.textContent).indexOf(w) >= 0); l.hidden = !y; if (y) n++; }); $('fN').hidden = n > 0; } q.oninput = find; $('fC').addEventListener('click', function (ev) { var b = ev.target.closest('button'); if (!b) return; press(this, b); c = b.dataset.c; find(); }); })();
  (function () { var q = $('qQ'), l = all('#qL details'); q.oninput = function () { var w = norm(q.value.trim()), n = 0; l.forEach(function (d) { var y = !w || norm(d.textContent).indexOf(w) >= 0; d.hidden = !y; if (y) n++; d.open = !!w && y && n === 1; }); $('qN').hidden = n > 0; }; })();

  /* ---- المشاركة ---- */
  (function () { var s = $('share'), u = s.dataset.u || location.href.split('#')[0], t = s.dataset.t; s.addEventListener('click', function (ev) { var b = ev.target.closest('button'); if (!b) return; var k = b.dataset.s, U = encodeURIComponent(u), X = encodeURIComponent(t);
    if (k === 'copy') return copy(u, function () { var m = b.querySelector('em'), o = m.dataset.o || (m.dataset.o = m.textContent); m.textContent = T.copied; $('say').textContent = T.lk; setTimeout(function () { m.textContent = o; }, 1700); });
    window.open(k === 'whatsapp' ? 'https://wa.me/?text=' + X + '%20' + U : k === 'linkedin' ? 'https://www.linkedin.com/sharing/share-offsite/?url=' + U : 'https://twitter.com/intent/tweet?text=' + X + '&url=' + U, '_blank', 'noopener'); }); })();

  /* ---- التمرير: خط التقدم، والقسم الحالي، والزر الثابت، وظهور الأقسام ---- */
  var nav = all('.hn-head nav a'), secs = nav.map(function (a) { return document.querySelector(a.getAttribute('href')); }), pr = document.querySelector('.gl-pr'), fab = $('fab'), hero = $('start'), end = document.querySelector('.hn-end'), tk = 0;
  function scr() { tk = 0; var y = scrollY, mx = H.scrollHeight - innerHeight, at = -1; pr.style.setProperty('--p', mx > 0 ? y / mx : 0); secs.forEach(function (s, i) { if (s && s.getBoundingClientRect().top < innerHeight * .4) at = i; }); nav.forEach(function (a, i) { i === at ? a.setAttribute('aria-current', 'true') : a.removeAttribute('aria-current'); }); var r = end.getBoundingClientRect(); fab.hidden = hero.getBoundingClientRect().bottom > 0 || r.top < innerHeight && r.bottom > 0 && innerWidth < 701; }
  addEventListener('scroll', function () { if (!tk) tk = requestAnimationFrame(scr); }, { passive: true }); addEventListener('resize', scr); scr();
  $('toTop').onclick = function () { scrollTo({ top: 0, behavior: calm ? 'auto' : 'smooth' }); $('hu-a').focus({ preventScroll: true }); };
  if (!calm && IO) { var ro = new IO(function (l) { l.forEach(function (x) { if (x.isIntersecting) { x.target.classList.add('in'); ro.unobserve(x.target); } }); }, { rootMargin: '0px 0px -8% 0px' }); all('.hn-sec>h2,.hn-sec>.hn-lead,.gl-ck>*,.hm-ba,.gl-vo,.gl-fr,.gl-pv>div,.hn-qa>div').forEach(function (x) { if (x.getBoundingClientRect().top > innerHeight) { x.classList.add('rv'); ro.observe(x); } }); }
})();
