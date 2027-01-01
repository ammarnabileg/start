/* حركات الواجهة الرئيسية. من أوقف الحركة في جهازه يرى الصفحة ثابتة وكاملة */
(function () {
  if (matchMedia('(prefers-reduced-motion:reduce)').matches || !window.IntersectionObserver) return;
  var H = document.documentElement, rtl = H.dir === 'rtl', jobs = [], tick = 0, head = document.querySelector('.hn-head');
  function $(s) { return document.querySelector(s); }
  function all(s, r) { return [].slice.call((r || document).querySelectorAll(s)); }
  function c01(v) { return v < 0 ? 0 : v > 1 ? 1 : v; }
  function ease(p) { return 1 - Math.pow(1 - p, 3); }
  function seen(el, f, th) { new IntersectionObserver(function (l) { f(l[l.length - 1].isIntersecting); }, { threshold: th || 0 }).observe(el); }
  function run() { tick = 0; var h = innerHeight; jobs.forEach(function (j) { j(h); }); }
  function ask() { if (!tick) tick = requestAnimationFrame(run); }
  addEventListener('scroll', ask, { passive: true }); addEventListener('resize', ask);

  /* الرأس يصغر */
  jobs.push(function () { head.classList.toggle('sm', scrollY > 60); });

  /* العنوان سطرًا سطرًا، ثم يعود النص كما كان */
  var h1 = $('.hn-hero h1');
  if (h1 && scrollY < 80) (function () {
    var keep = h1.innerHTML, ws = [];
    (function split(n) { [].slice.call(n.childNodes).forEach(function (x) { if (x.nodeType === 1) return split(x); if (x.nodeType !== 3) return; var f = document.createDocumentFragment(); x.data.split(/(\s+)/).forEach(function (w) { if (!w.trim()) { if (w) f.appendChild(document.createTextNode(' ')); return; } var o = document.createElement('span'), i = document.createElement('i'); o.className = 'hm-w'; i.textContent = w; o.appendChild(i); f.appendChild(o); ws.push(o); }); n.replaceChild(f, x); }); })(h1);
    var line = -1, top = null, last = null;
    ws.forEach(function (w) { var y = w.offsetTop; if (top === null || Math.abs(y - top) > 8) { line++; top = y; } last = w.firstChild.animate([{ transform: 'translateY(110%)' }, { transform: 'none' }], { duration: 620, delay: line * 130, easing: 'cubic-bezier(.16,1,.3,1)', fill: 'backwards' }); });
    if (last) last.onfinish = function () { h1.innerHTML = keep; };
  })();

  /* الكلمة المتبدلة: دورتان ثم تثبت */
  var rot = $('.hn-rot');
  if (rot) (function () {
    var w = all('span', rot), i = 0, n = 0, vis = true; w.forEach(function (x, k) { x.hidden = false; if (k) x.classList.add('dn'); });
    seen(rot, function (v) { vis = v; });
    var t = setInterval(function () { if (!vis || document.hidden) return; var a = w[i], b = w[i = (i + 1) % w.length]; a.classList.add('up'); b.classList.remove('up'); b.classList.add('dn'); b.offsetWidth; b.classList.remove('dn'); if (++n >= w.length * 2 - 1) clearInterval(t); }, 1900);
  })();

  /* شاشة المنتج تعتدل */
  var win = $('.hn-win');
  if (win) { win.classList.add('tl'); jobs.push(function (h) { var r = win.parentNode.getBoundingClientRect(), p = ease(c01((h * 1.02 - r.top) / (h * .72))); win.style.transform = p >= 1 ? '' : 'rotateX(' + (1 - p) * 24 + 'deg) scale(' + (.88 + p * .12) + ')'; }); }

  /* مؤشر يعمل وحده داخل المثال، ويتوقف عند أول لمسة من الزائر */
  var demo = $('#journey'), pane = $('#jPane'), play = $('#jPlay');
  if (demo && pane && play) (function () {
    var cur = null, tm = 0, on = false, used = false, T = play.dataset;
    function face() { play.lastElementChild.textContent = on ? T.stop : T.play; play.querySelector('path').setAttribute('d', on ? 'M6 5h4v14H6zM14 5h4v14h-4z' : 'M7 4l13 8-13 8z'); }
    function stop() { clearTimeout(tm); on = false; delete pane.dataset.auto; if (cur) { var c = cur; cur = null; c.style.opacity = 0; setTimeout(function () { c.remove(); }, 260); } face(); }
    function put(b) { var r = b.getBoundingClientRect(); cur.style.transform = 'translate(' + (r.left + r.width * .55) + 'px,' + (r.top + r.height * .5) + 'px)'; }
    function step() {
      if (!on) return; var r = pane.getBoundingClientRect(); if (r.bottom < 90 || r.top > innerHeight - 90) return stop();
      var b = pane.querySelector('[data-nx]'); if (!b || b.disabled) { tm = setTimeout(stop, 900); return; }
      put(b); tm = setTimeout(function () { if (!on) return; put(b); cur.classList.remove('k'); cur.offsetWidth; cur.classList.add('k'); tm = setTimeout(function () { if (!on) return; if (b.isConnected) b.click(); tm = setTimeout(step, 1500); }, 180); }, 900);
    }
    function start() { if (on) return; var re = pane.querySelector('[data-re]'); on = true; pane.dataset.auto = '1'; if (re) re.click(); cur = document.createElement('i'); cur.className = 'hm-cur'; cur.setAttribute('aria-hidden', 'true'); cur.innerHTML = '<svg width="26" height="28" viewBox="0 0 22 24"><path d="M3 2l15 11-7 1-4 7z" fill="#08140E" stroke="#fff" stroke-width="1.6" stroke-linejoin="round"/></svg>'; var r = demo.getBoundingClientRect(); cur.style.transform = 'translate(' + (r.left + r.width / 2) + 'px,' + Math.max(80, r.top + 60) + 'px)'; document.body.appendChild(cur); cur.offsetWidth; face(); tm = setTimeout(step, 500); }
    play.hidden = false; face(); play.addEventListener('click', function () { used = true; on ? stop() : start(); });
    ['pointerdown', 'keydown'].forEach(function (k) { demo.addEventListener(k, function (e) { if (!e.isTrusted || play.contains(e.target)) return; used = true; stop(); }, true); });
    addEventListener('wheel', function () { if (on) stop(); }, { passive: true }); addEventListener('touchmove', function () { if (on) stop(); }, { passive: true });
    if (matchMedia('(min-width:861px) and (hover:hover)').matches) { var wait = 0; seen(win, function (v) { clearTimeout(wait); if (v && !used) wait = setTimeout(function () { var a = document.activeElement; if (used || document.hidden || a && /INPUT|TEXTAREA|SELECT/.test(a.tagName)) return; used = true; start(); }, 900); }, .75); }
  })();

  /* خطوط المنصات */
  var hub = $('.hm-hub');
  if (hub) (function () {
    var li = all('li', hub), mid = $('.hm-mid'), s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); s.setAttribute('aria-hidden', 'true'); hub.insertBefore(s, hub.firstChild);
    function draw() { var o = hub.getBoundingClientRect(), m = mid.getBoundingClientRect(), x = m.left + m.width / 2 - o.left, y = m.top + m.height / 2 - o.top, wide = innerWidth > 900, a = '', b = '';
      li.forEach(function (l, i) { var r = l.getBoundingClientRect(), p = r.left + r.width / 2 - o.left, q = r.top + r.height / 2 - o.top, d = 'M' + p + ' ' + q + (wide ? ' C' + (p + x) / 2 + ' ' + q + ' ' + (p + x) / 2 + ' ' + y + ' ' : ' C' + p + ' ' + (q + y) / 2 + ' ' + x + ' ' + (q + y) / 2 + ' ') + x + ' ' + y; a += '<path d="' + d + '"/>'; b += '<path class="b" pathLength="100" style="--i:' + i + '" d="' + d + '"/>'; }); s.innerHTML = a + b; }
    draw(); if (window.ResizeObserver) new ResizeObserver(draw).observe(hub); if (document.fonts) document.fonts.ready.then(draw);
    seen(hub, function (v) { hub.classList.toggle('go', v); if (v) { li.forEach(function (l, i) { setTimeout(function () { l.classList.add('on'); }, i * 110); }); setTimeout(function () { hub.classList.add('on'); }, 1500); } }, .3);
  })();

  /* قصة الفرصة */
  var st = $('.hm-story');
  if (st && innerHeight > 520 && innerWidth > 860) { st.classList.add('pin'); var C = all('.hm-st', st), dt = all('.hm-dots span', st), N = C.length;
    jobs.push(function (h) { var r = st.getBoundingClientRect(); if (r.bottom < -50 || r.top > h + 50) return; var p = c01(-r.top / (r.height - h)) * (N - .55);
      C.forEach(function (c, i) { var a = i ? c01((p - i + .45) / .45) : 1, z = i < N - 1 ? c01((p - i - .55) / .45) : 0; a = ease(a); c.style.opacity = i ? Math.min(1, a * 1.6) : 1; c.style.transform = 'translateY(' + ((1 - a) * 70 - z * 22) + 'px) scale(' + (1 - z * .06) + ') rotate(' + (1 - a) * (rtl ? -2.5 : 2.5) + 'deg)'; c.style.visibility = i && a === 0 || z === 1 ? 'hidden' : 'visible'; });
      dt.forEach(function (d, i) { d.classList.toggle('on', p >= i - .2); d.style.setProperty('--f', c01(p - i + .2)); }); }); }

  /* البطاقات المتراكمة تصغر قليلًا تحت التالية */
  var sk = all('.hm-stack li');
  if (sk.length) jobs.push(function () { sk.forEach(function (l, i) { var n = sk[i + 1]; if (!n) return; var a = l.offsetHeight, d = n.getBoundingClientRect().top - l.getBoundingClientRect().top; l.style.transform = d < a ? 'scale(' + (1 - c01(1 - d / a) * .04) + ')' : ''; }); });

  /* الإضاءة */
  var sv = $('.hn-svc');
  if (sv && matchMedia('(hover:hover)').matches) { var L = all('li', sv), ev = null; sv.addEventListener('pointermove', function (e) { if (!ev) requestAnimationFrame(function () { var x = ev.clientX, y = ev.clientY; ev = null; L.map(function (l) { return l.hidden ? null : l.getBoundingClientRect(); }).forEach(function (r, i) { if (!r) return; L[i].style.setProperty('--mx', x - r.left + 'px'); L[i].style.setProperty('--my', y - r.top + 'px'); }); sv.classList.add('lit'); }); ev = e; }); sv.addEventListener('pointerleave', function () { sv.classList.remove('lit'); }); }

  /* من الفاتح إلى الداكن */
  [['.hn-dark', 'var(--dk)', 'var(--soft)'], ['.hn-end', 'var(--gs,#078248)', 'var(--bg)']].forEach(function (x) { var s = $(x[0]); if (!s) return; s.style.setProperty('--to', x[1]); s.style.setProperty('--from', x[2]); s.classList.add('hm-fade'); jobs.push(function (h) { var k = c01((h - s.getBoundingClientRect().top) / (h * .34)), o = c01((k - .5) * 2); s.style.setProperty('--k', k); s.style.setProperty('--o', o); }); });
  run();
})();
