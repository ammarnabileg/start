/* عروض الصفحة الرئيسية: كلها تعمل في المتصفح ببيانات مثال، ولا ترسل شيئًا إلى الخادم */
(function () {
  var D = JSON.parse(document.getElementById('hd').textContent), X = D.x, calm = matchMedia('(prefers-reduced-motion:reduce)').matches;
  function $(i) { return document.getElementById(i); }
  function all(s, r) { return [].slice.call((r || document).querySelectorAll(s)); }
  function e(s) { return String(s).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); }
  function n(v) { return v.toLocaleString('en-US'); }
  function money(v) { return '<bdi>' + n(v) + ' ' + e(D.cur) + '</bdi>'; }
  function fmt(s, a, b) { return s.replace('%1$s', a).replace('%2$s', b).replace('%s', a); }
  function svg(d) { return '<svg class="hn-i" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="' + d + '"/></svg>'; }
  var OK = 'M20 6L9 17l-5-5', NX = 'M5 12h14M13 6l6 6-6 6';
  function press(box, b) { all('button', box).forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); }
  function pick(box, f) { box.addEventListener('click', function (ev) { var b = ev.target.closest('button'); if (b && box.contains(b)) { press(box, b); f(b); } }); }

  /* ---- رحلة الفرصة ---- */
  var pane = $('jPane'), tabs = all('#jTabs button'), log = $('jLog'), ind = 0, st = 0, done = 0, bud = 200, days = 14, ch = { linkedin: 1, facebook: 0, twitter: 0 }, tm;
  function type(el, s) { clearInterval(tm); if (calm) { el.textContent = s; return; } var i = 0; el.textContent = ''; tm = setInterval(function () { i += 3; el.textContent = s.slice(0, i); if (i >= s.length) clearInterval(tm); }, 24); }
  function logs(fresh) { log.innerHTML = X.who.map(function (w, i) { var on = i < done; return '<li class="' + (on ? 'on' : '') + (on && fresh && i === done - 1 ? ' nw' : '') + '"><b>' + e(w) + '</b>' + e(on ? X.log[i] : X.wait) + '</li>'; }).join(''); }
  function draw(fresh) {
    clearInterval(tm); var d = D.ind[ind], h, sum = d.i.reduce(function (a, x) { return a + x[1]; }, 0), won = done === 5;
    tabs.forEach(function (b, i) { b.setAttribute('aria-selected', i === st ? 'true' : 'false'); b.tabIndex = i === st ? 0 : -1; b.classList.toggle('did', i < done); }); pane.setAttribute('aria-labelledby', 'jt' + st);
    if (st === 0) h = '<h4>' + e(d.t) + '</h4><div class="hn-fx"><div><small>' + e(X.buyer) + '</small><b>' + e(X.gov) + '</b></div><div><small>' + e(X.city) + '</small><b>' + e(d.w) + '</b></div><div><small>' + e(X.close) + '</small><b>' + d.d + ' ' + e(d.d > 10 ? X.days : X.days2) + '</b></div></div><h3>' + e(X.fit) + '</h3><ul class="hn-ck">' + d.y.map(function (y) { return '<li>' + svg(OK) + e(y) + '</li>'; }).join('') + '</ul>';
    if (st === 1) h = '<h3>' + e(X.draft) + '</h3><div class="hn-post" id="jT"></div>';
    if (st === 2) h = '<h3>' + e(X.aud) + '</h3><h4>' + e(d.a) + '</h4><div class="hn-rg"><div><h3 style="margin-bottom:.6rem">' + e(X.chan) + '</h3><div class="hn-seg">' + Object.keys(ch).map(function (k) { return '<button type="button" data-ch="' + k + '" aria-pressed="' + !!ch[k] + '">' + D.ico[k] + { linkedin: 'LinkedIn', facebook: 'Meta', twitter: 'X' }[k] + '</button>'; }).join('') + '</div></div><label><span>' + e(X.daily) + '<output id="jB"></output></span><input type="range" id="jR" min="50" max="1000" step="50" value="' + bud + '"></label><label><span>' + e(X.dur) + '<output id="jD"></output></span><input type="range" id="jE" min="3" max="30" value="' + days + '"></label></div><div class="hn-fx" style="margin-bottom:0;grid-template-columns:auto 1fr;border-bottom:0"><div><small>' + e(X.max) + '</small><b id="jM"></b></div><p class="hn-mt" id="jN"></p></div>';
    if (st === 3) h = '<h3>' + e(X.lead) + '</h3><div class="hn-cm"><div class="hn-bb">' + e(d.q) + '</div>' + (done > 3 ? '<div class="hn-bb me" id="jA"></div>' : '<label for="jY" class="hn-mt">' + e(X.edit) + '</label><textarea id="jY" dir="auto">' + e(sent || d.r) + '</textarea>') + '<p class="hn-mt">' + e(X.src) + '</p></div>';
    if (st === 4) h = '<div style="display:flex;flex-wrap:wrap;gap:.8rem;align-items:center"><h4>' + e(X.quote) + '</h4><span class="hn-tg">' + svg(OK) + e(won ? X.done : X.open) + '</span></div><p class="hn-mt">' + e(d.t) + '</p><table class="hn-qt">' + d.i.map(function (x) { return '<tr><td>' + e(x[0]) + '</td><td>' + money(x[1]) + '</td></tr>'; }).join('') + '<tr><td>' + e(X.total) + '</td><td>' + money(sum) + '</td></tr></table>' + (won ? '<p class="hn-mt">' + e(X.won) + '</p>' : '');
    pane.innerHTML = h + '<div class="go">' + (won && st === 4 ? '<button type="button" class="hn-b2" data-re>' + e(X.again) + '</button>' : '<button type="button" class="hn-b" data-nx>' + e(X.b[st]) + '</button>') + '</div>';
    if (st === 1) { if (done > 1) $('jT').textContent = d.p; else type($('jT'), d.p); } if (st === 2) sums(); if ($('jA')) $('jA').textContent = sent || d.r; logs(fresh);
  }
  var sent = '';
  function sums() { $('jB').innerHTML = money(bud); $('jD').textContent = days + ' ' + (days > 10 ? X.days : X.days2); $('jM').innerHTML = money(bud * days); var any = Object.keys(ch).some(function (k) { return ch[k]; }); $('jN').textContent = any ? X.appr : X.nochan; pane.querySelector('[data-nx]').disabled = !any; }
  function go(i) { if (i > done) done = i; st = i; draw(true); }
  pane.addEventListener('input', function (ev) { if (ev.target.id === 'jR') bud = +ev.target.value; else if (ev.target.id === 'jE') days = +ev.target.value; else { if (ev.target.id === 'jY') sent = ev.target.value.trim(); return; } sums(); });
  pane.addEventListener('click', function (ev) {
    var b = ev.target.closest('button'); if (!b) return;
    if (b.dataset.ch) { ch[b.dataset.ch] = ch[b.dataset.ch] ? 0 : 1; b.setAttribute('aria-pressed', ch[b.dataset.ch] ? 'true' : 'false'); sums(); }
    else if ('re' in b.dataset) { done = st = 0; sent = ''; draw(); if (!pane.dataset.auto) pane.querySelector('[data-nx]').focus(); }
    else if ('nx' in b.dataset) { var auto = pane.dataset.auto; if (!auto) $('say').textContent = X.log[st]; if (st < 4) go(st + 1); else { done = 5; draw(true); } if (!auto) pane.querySelector('[data-nx],[data-re]').focus({ preventScroll: true }); }
  });
  tabs.forEach(function (b, i) { b.onclick = function () { go(i); }; b.onkeydown = function (ev) { var r = document.documentElement.dir === 'rtl' ? -1 : 1, k = ev.key === 'ArrowRight' ? i + r : ev.key === 'ArrowLeft' ? i - r : ev.key === 'Home' ? 0 : ev.key === 'End' ? 4 : -1; if (ev.key.indexOf('Arrow') && ev.key !== 'Home' && ev.key !== 'End' || k < 0 || k > 4) return; ev.preventDefault(); go(k); tabs[k].focus(); }; });
  /* المجال واحد لكل أمثلة الصفحة */
  function setInd(i, from) {
    ind = i; used = true; done = st = 0; sent = ''; draw(); press($('jInd'), $('jInd').children[i]); all('[data-ind]').forEach(function (s) { s.value = i; }); var d = D.ind[i], sum = d.i.reduce(function (a, x) { return a + x[1]; }, 0), box = [];
    D.pipe.c.forEach(function (c, k) { c[0] = d.pc[k]; }); C = L.c.map(function (c) { return c.slice(); }); last = -1; board(); studio();
    D.inb[0][2] = d.q; D.inb[0][4] = d.r; $('iL').children[0].querySelector('small').textContent = d.q; press($('iL'), $('iL').children[0]); msg(0);
    D.ask[0][2] = fmt(D.fx.ask, d.n, d.t); press($('aQ'), $('aQ').children[0]); ask(0, true);
    var t = all('.hm-st'); if (t[2]) { t[0].children[1].textContent = fmt(D.fx.sto[0], d.t, d.w); t[1].querySelector('.v').innerHTML = money(sum); t[2].children[1].textContent = D.fx.sto[1].replace('%s', d.q); }
    [['[data-t]', d.t], ['[data-q]', d.q], ['[data-r]', d.r]].forEach(function (x) { var n = document.querySelector('.hm-scr ' + x[0]); if (n) n.textContent = x[1]; });
    if (!calm && document.body.animate) [pane, $('sO'), $('pB'), $('iO')].forEach(function (x) { x.animate([{ opacity: .2, transform: 'translateY(10px)' }, { opacity: 1, transform: 'none' }], { duration: 320, easing: 'cubic-bezier(.2,.8,.2,1)' }); });
  }
  pick($('jInd'), function (b) { setInd(+b.dataset.i); }); all('[data-ind]').forEach(function (s) { s.onchange = function () { setInd(+s.value); }; }); draw();

  /* ---- المحتوى ---- */
  var used = false, vo = D.ar ? 0 : 3, pf = 'linkedin', S = D.sx, MAX = { linkedin: 3000, twitter: 280, instagram: 2200, tiktok: 2200 }, RT = { linkedin: '1.91/1', twitter: '16/9', instagram: '1/1', tiktok: '9/12' };
  function studio() { var d = D.ind[ind], q = used ? (vo === 0 || vo === 3 ? (vo === 3) === !D.ar ? d.p : '' : d.v[vo - 1]) : '', v = q ? [vo === 3 ? 'en' : 'ar', q, q] : D.stu[vo], s = pf === 'linkedin' || pf === 'instagram' ? v[1] : v[2], im = '<div class="hn-im" style="aspect-ratio:' + RT[pf] + '"><span>' + e(q ? d.n : S.img) + '</span></div>', tx = '<p class="tx" lang="' + v[0] + '" dir="' + (v[0] === 'ar' ? 'rtl' : 'ltr') + '">' + e(s) + '</p>'; $('sO').innerHTML = '<header><i>' + svg('M12 4l9 16H3z') + '</i><b>' + e(S.name) + '</b>' + D.ico[pf] + '</header>' + (pf === 'instagram' || pf === 'tiktok' ? im + '<div style="height:1rem"></div>' + tx : tx + im) + '<div class="ct">' + n(s.length) + ' ' + e(S.of) + ' ' + n(MAX[pf]) + ' ' + e(S.chars) + '</div>'; }
  pick($('sV'), function (b) { vo = +b.dataset.i; studio(); }); pick($('sP'), function (b) { pf = b.dataset.p; studio(); }); pick($('sD'), function (b) { $('sS').textContent = fmt(S.set, b.dataset.n); }); $('sS').textContent = S.pick; studio();

  /* ---- المبيعات ---- */
  var L = D.pipe, C = L.c.map(function (c) { return c.slice(); }), last = -1, held = -1;
  function board() {
    $('pB').innerHTML = L.s.map(function (s, i) { var m = C.map(function (c, k) { return [c, k]; }).filter(function (c) { return c[0][1] === i; }); return '<section class="hn-col" data-s="' + i + '"><h3>' + e(s) + '<span>' + m.length + '</span></h3>' + m.map(function (q) { var c = q[0]; return '<div class="hn-cd' + (q[1] === last ? ' nw' : '') + '" draggable="true" data-k="' + q[1] + '"><b>' + e(c[0]) + '</b><small>' + money(c[2]) + '</small><small>' + e(L.src[c[3]]) + '</small>' + (i < 3 ? '<button type="button" aria-label="' + e(fmt(L.next, c[0], L.s[i + 1])) + '">' + svg(NX) + '</button>' : '') + '</div>'; }).join('') + '</section>'; }).join('');
    var t = {}; C.forEach(function (c) { if (c[1] === 3) t[c[3]] = (t[c[3]] || 0) + c[2]; }); var k = Object.keys(t); $('pS').innerHTML = k.length ? k.map(function (x) { return '<div>' + e(L.src[x]) + '<b>' + money(t[x]) + '</b></div>'; }).join('') : e(L.none);
  }
  function move(k, s) { if (!C[k] || C[k][1] === s) return; C[k][1] = s; last = k; board(); $('say').textContent = fmt(L.moved, C[k][0], L.s[s]); }
  $('pB').addEventListener('click', function (ev) { var b = ev.target.closest('button'); if (!b) return; var k = +b.parentNode.dataset.k, s = C[k][1] + 1; move(k, s); var c = $('pB').querySelector('[data-k="' + k + '"]'), f = c.querySelector('button'); c.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: calm ? 'auto' : 'smooth' }); if (f) f.focus({ preventScroll: true }); else { c.tabIndex = -1; c.focus({ preventScroll: true }); } });
  $('pB').addEventListener('dragstart', function (ev) { var c = ev.target.closest('[data-k]'); if (!c) return; held = +c.dataset.k; ev.dataTransfer.setData('text/plain', c.dataset.k); ev.dataTransfer.effectAllowed = 'move'; });
  $('pB').addEventListener('dragover', function (ev) { var s = ev.target.closest('[data-s]'); if (!s || held < 0) return; ev.preventDefault(); all('.ov', $('pB')).forEach(function (x) { if (x !== s) x.classList.remove('ov'); }); s.classList.add('ov'); });
  $('pB').addEventListener('dragend', function () { held = -1; all('.ov', $('pB')).forEach(function (x) { x.classList.remove('ov'); }); });
  $('pB').addEventListener('drop', function (ev) { var s = ev.target.closest('[data-s]'); if (!s || held < 0) return; ev.preventDefault(); var k = held; held = -1; s.classList.remove('ov'); move(k, +s.dataset.s); }); board();

  /* ---- الرسائل ---- */
  function msg(i) { var m = D.inb[i], I = D.ix; $('iO').innerHTML = '<div class="hn-bb">' + e(m[2]) + '</div><div class="hn-fx"><div><small>' + e(I.int) + '</small><b>' + e(m[3][0]) + '</b></div><div><small>' + e(I.mood) + '</small><b>' + e(m[3][1]) + '</b></div></div><span class="hn-tg">' + e(I.st[m[6]]) + '</span><p style="margin:.9rem 0;font-size:1.1rem">' + e(m[4] || I.none) + '</p><p class="hn-mt">' + e(m[5]) + '</p>'; }
  pick($('iL'), function (b) { msg(+b.dataset.i); }); msg(0);

  /* ---- المساعد ---- */
  var at = [];
  function ask(i, fast) {
    at.forEach(clearTimeout); at = []; var a = D.ask[i], o = $('aO'), gap = fast || calm ? 0 : 650; o.innerHTML = '<div class="q">' + e(a[0]) + '</div>';
    var L = a[1].map(function (s) { return '<div class="s">' + svg(OK) + e(s) + '</div>'; }).concat('<p class="an">' + e(a[2]) + '</p>', a[3] ? '<div class="ap"><button type="button" class="hn-b">' + e(a[3]) + '</button><span>' + e(D.ax.need) + '</span></div>' : []);
    L.forEach(function (h, k) { function put() { o.insertAdjacentHTML('beforeend', h); } if (gap) at.push(setTimeout(put, gap * (k + 1))); else put(); });
  }
  $('aO').addEventListener('click', function (ev) { var b = ev.target.closest('button'); if (b) b.parentNode.innerHTML = '<span>' + e(D.ax.sim) + '</span>'; });
  pick($('aQ'), function (b) { ask(+b.dataset.i); }); ask(0, true);

  /* ---- الخدمات ---- */
  var cat = '', q = $('fQ'), fL = $('fL'), fA = $('fA'); fA.onclick = function () { fL.classList.add('all'); fA.hidden = true; };
  function norm(s) { return s.toLowerCase().replace(/[\u064b-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي'); }
  function find() { var w = norm(q.value).split(/\s+/).filter(Boolean), k = 0; all('#fL li').forEach(function (li) { var t = norm(li.textContent), on = (!cat || li.dataset.c === cat) && w.every(function (x) { return t.indexOf(x) >= 0; }); li.hidden = !on; k += on; li.classList.toggle('xt', on && k > 6); }); fL.classList.remove('all'); fA.hidden = k < 7; fA.textContent = fA.dataset.t.replace('%s', k); $('fN').hidden = k > 0; }
  function setCat(c) { cat = c; press($('fC'), $('fC').querySelector('[data-c="' + c + '"]')); find(); }
  find(); q.oninput = find; pick($('fC'), function (b) { setCat(b.dataset.c); });

  /* ---- القائمة والملف ---- */
  var mn = document.querySelector('.hn-menu'); all('.hn-ml a').forEach(function (a) { a.addEventListener('click', function () { mn.open = false; }); }); all('[data-go]').forEach(function (a) { a.addEventListener('click', function () { q.value = ''; setCat(a.dataset.go); mn.open = false; }); });
  document.addEventListener('click', function (ev) { if (mn.open && !mn.contains(ev.target)) mn.open = false; }); document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && mn.open) { mn.open = false; mn.querySelector('summary').focus(); } });
  var cta = $('cta'), hero = document.querySelector('.hn-hero'), end = document.querySelector('.hn-end'), vis = { h: true, e: false };
  if (cta && window.IntersectionObserver) { var io = new IntersectionObserver(function (l) { l.forEach(function (x) { vis[x.target === hero ? 'h' : 'e'] = x.isIntersecting || x.target === end && x.boundingClientRect.top < 0; }); cta.classList.toggle('off', vis.h || vis.e); }); io.observe(hero); io.observe(end); if ($('hu-a')) cta.firstElementChild.addEventListener('click', function (ev) { ev.preventDefault(); scrollTo({ top: 0, behavior: calm ? 'auto' : 'smooth' }); $('hu-a').focus({ preventScroll: true }); }); }
  var f = $('hf'); if (f) f.onchange = function () { var x = f.files[0], big = x && x.size > 15 * 1048576; f.setCustomValidity(big ? f.dataset.msg : ''); if (big) f.reportValidity(); };
})();
