/* مشاهد الواجهة: ألوان شركة الزائر، والدخول إلى شاشة المنتج، وخط «قبل وبعد». الصفحة كاملة بدونها */
(function () {
  var H = document.documentElement, B = document.body, rtl = H.dir === 'rtl', calm = matchMedia('(prefers-reduced-motion:reduce)').matches;
  function $(i) { return document.getElementById(i); }
  function c01(v) { return v < 0 ? 0 : v > 1 ? 1 : v; }
  function sm(a, b, v) { v = c01((v - a) / (b - a)); return v * v * (3 - 2 * v); }

  /* ---- الصفحة بألوان شركة الزائر ---- */
  var look = $('look'), url = $('hu-a');
  if (look && url) (function () {
    var b = $('lookB'), x = $('lookX'), s = $('lookS'), brand = null, logos = null;
    function lum(c) { return [1, 3, 5].reduce(function (t, i, k) { var v = parseInt(c.substr(i, 2), 16) / 255; v = v <= .03928 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4); return t + v * [.2126, .7152, .0722][k]; }, 0); }
    function mix(c, to, p) { return '#' + [1, 3, 5].map(function (i) { return Math.round(parseInt(c.substr(i, 2), 16) * (1 - p) + to * p).toString(16).padStart(2, '0'); }).join(''); }
    function fit(c, dark) { for (var i = 0; i < 20; i++) { var l = lum(c); if (dark ? (l + .05) / .056 >= 5.5 : 1.05 / (l + .05) >= 5) break; c = mix(c, dark ? 255 : 0, .08); } return c; } // لون فاتح جدًا أو داكن جدًا يبقى مقروءًا
    function paint() { if (!brand) return ['--g', '--gb', '--gs', '--tint'].forEach(function (k) { B.style.removeProperty(k); }); var d = H.classList.contains('dark'), g = fit(brand, d); B.style.setProperty('--g', g); B.style.setProperty('--gs', fit(brand, false)); B.style.setProperty('--gb', mix(fit(brand, true), 255, .12)); B.style.setProperty('--tint', mix(g, d ? 0 : 255, d ? .72 : .87)); }
    function wave(f) { if (calm || !document.startViewTransition) return f(); var r = b.getBoundingClientRect(), X = r.left + r.width / 2, Y = r.top + r.height / 2; H.classList.add('hm-pt'); var v = document.startViewTransition(f); v.ready.then(function () { H.animate({ clipPath: ['circle(0 at ' + X + 'px ' + Y + 'px)', 'circle(' + Math.hypot(Math.max(X, innerWidth - X), Math.max(Y, innerHeight - Y)) + 'px at ' + X + 'px ' + Y + 'px)'] }, { duration: 700, easing: 'cubic-bezier(.3,.7,.2,1)', pseudoElement: '::view-transition-new(root)' }); }).catch(function () {}); v.finished.finally(function () { H.classList.remove('hm-pt'); }); }
    function mark(src) { var a = document.querySelector('.hn-head .lgw'), o = a && a.parentNode.querySelector('.hm-yl'); if (o) o.remove(); if (!src || !a) return; o = document.createElement('img'); o.className = 'hm-yl'; o.alt = ''; o.src = src; a.after(o); }
    function ready() { look.hidden = !/^\s*(https?:\/\/)?[^\s\/.]+(\.[^\s\/.]+)+/.test(url.value) && !brand; }
    url.addEventListener('input', ready); ready();
    b.onclick = function () {
      if (b.disabled) return; var t = b.lastElementChild, keep = t.textContent, fd = new FormData(url.form), q = new FormData(); q.append('_csrf', fd.get('_csrf')); q.append('look', url.value.trim()); b.disabled = true; t.textContent = b.dataset.busy; s.textContent = '';
      fetch(url.form.action, { method: 'POST', body: q }).then(function (r) { return r.json(); }).then(function (d) {
        if (d.error) { s.textContent = d.error; return; }
        wave(function () { brand = /^#[0-9a-f]{6}$/i.test(d.color) ? d.color : null; paint(); mark(/^data:image\/(png|jpeg|gif|webp);base64,/.test(d.logo) ? d.logo : ''); x.hidden = false; s.textContent = b.dataset.on.replace('%s', d.name || url.value.trim().replace(/^https?:\/\//, '').split('/')[0]); });
      }).catch(function () { s.textContent = b.dataset.err; }).finally(function () { b.disabled = false; t.textContent = keep; });
    };
    x.onclick = function () { wave(function () { brand = null; paint(); mark(''); x.hidden = true; s.textContent = ''; ready(); }); url.focus({ preventScroll: true }); };
    new MutationObserver(paint).observe(H, { attributes: true, attributeFilter: ['class'] });
  })();

  /* ---- قبل وبعد ---- */
  var ba = $('ba');
  if (ba && innerWidth <= 760) (function () { // على الجوال: زرّان بدل الخط، فلا يُقص النص
    var P = [ba.querySelector('.hm-bf'), ba.querySelector('.hm-af')], g = document.createElement('div'), lead = ba.parentNode.querySelector('.hn-lead'), used = false; if (!P[0] || !P[1]) return; g.className = 'hn-seg hm-two'; g.setAttribute('role', 'group'); if (lead) lead.hidden = true;
    function show(k) { P.forEach(function (x, i) { x.classList.toggle('sh', i === k); x.setAttribute('aria-hidden', i === k ? 'false' : 'true'); g.children[i].setAttribute('aria-pressed', i === k ? 'true' : 'false'); }); }
    P.forEach(function (x, i) { var b = document.createElement('button'); b.type = 'button'; b.textContent = x.querySelector('h3').textContent; b.onclick = function () { used = true; show(i); }; g.appendChild(b); });
    ba.before(g); ba.classList.add('tap'); show(0);
    if (!calm && window.IntersectionObserver) { var o = new IntersectionObserver(function (l) { if (!l[0].isIntersecting) return; o.disconnect(); setTimeout(function () { if (!used) show(1); }, 2200); }, { threshold: .7 }); o.observe(ba); }
  })(); else if (ba) (function () { var r = ba.querySelector('input'), used = false; ba.classList.add('on'); function put() { ba.style.setProperty('--p', r.value + '%'); } r.addEventListener('input', function () { used = true; put(); }); put();
    if (!calm && window.IntersectionObserver) { var o = new IntersectionObserver(function (l) { if (!l[0].isIntersecting) return; o.disconnect(); var t0 = 0; requestAnimationFrame(function f(t) { if (used) return; t0 = t0 || t; var p = c01((t - t0) / 1500); r.value = 50 + Math.sin(p * Math.PI * 2) * 32 * (1 - p * .4); put(); if (p < 1) requestAnimationFrame(f); }); }, { threshold: .6 }); o.observe(ba); } })();

  /* ---- العنوان يصير الشاشة، ثم تدخلها الكاميرا ---- */
  var sc = $('inside');
  if (sc && !calm && innerHeight > 520 && innerWidth > 860) (function () {
    sc.classList.add('pin'); var h = sc.querySelector('h2'), cam = sc.querySelector('.hm-cam'), scr = sc.querySelector('.hm-scr'), ui = sc.querySelector('.hm-ui'), bar = sc.querySelector('.hm-bar'), F = [].slice.call(sc.querySelectorAll('[data-f]')), cap = [].slice.call(sc.querySelectorAll('.hm-cap li')), M = null, q = 0;
    function size() { scr.style.transform = h.style.transform = ''; var c = cam.getBoundingClientRect(), s = scr.getBoundingClientRect(), t = h.getBoundingClientRect(); M = { w: s.width, h: s.height, t: [t.left + t.width / 2 - s.left - s.width / 2, t.top + t.height / 2 - s.top - s.height / 2, t.width, t.height], b: 20, f: F.map(function (f) { var r = f.getBoundingClientRect(); return [r.left + r.width / 2 - s.left - s.width / 2, r.top + r.height / 2 - s.top - s.height / 2, Math.min(innerWidth < 900 ? 1.5 : 2.3, c.width * .86 / r.width, c.height * .74 / r.height)]; }) }; run(); }
    function run() { q = 0; if (!M) return; var r = sc.getBoundingClientRect(); if (r.bottom < -60 || r.top > innerHeight + 60) return; var p = c01(-r.top / (r.height - innerHeight)), a = sm(.02, .24, p), x = 0, y = 0, z = 1, at = -1;
      if (p > .24) { var k = [[.24, 0, 0, 1]].concat(M.f.map(function (f, i) { return [.34 + i * .22, f[0], f[1], f[2]]; }), [[.97, 0, 0, 1]]), hold = .1; for (var i = 1; i < k.length; i++) { var A = k[i - 1], C = k[i], from = A[0] + (i > 1 ? hold : 0); if (p <= C[0] || i === k.length - 1) { var e = sm(from, C[0], p); x = A[1] + (C[1] - A[1]) * e; y = A[2] + (C[2] - A[2]) * e; z = A[3] + (C[3] - A[3]) * e; at = e > .55 ? i - 1 : i - 2; break; } } if (at > 2) at = -1; }
      var sx = (M.t[2] + 60 + (M.w - M.t[2] - 60) * a) / M.w, sy = (M.t[3] + 30 + (M.h - M.t[3] - 30) * a) / M.h;
      scr.style.transform = a < 1 ? 'translate(' + M.t[0] * (1 - a) + 'px,' + M.t[1] * (1 - a) + 'px) scale(' + sx + ',' + sy + ')' : 'scale(' + z + ') translate(' + -x + 'px,' + -y + 'px)';
      scr.classList.toggle('mz', p < .23); scr.style.opacity = sm(.02, .09, p); ui.style.opacity = bar.style.opacity = sm(.2, .27, p); h.style.transform = 'scale(' + (1 - a * .7) + ')'; h.style.opacity = 1 - sm(.12, .22, p); cap.forEach(function (c, i) { c.classList.toggle('on', i === at); }); }
    function ask() { if (!q) q = requestAnimationFrame(run); }
    size(); addEventListener('scroll', ask, { passive: true }); addEventListener('resize', size); if (document.fonts) document.fonts.ready.then(size);
  })();
})();
