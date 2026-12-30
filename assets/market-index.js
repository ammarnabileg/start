/* مركز المؤشرات: مرشحات بلا إعادة تحميل، تلميحات الرسوم، ترتيب القطاعات، والتحديث */
(function () {
  var root = document.getElementById('mx'); if (!root || root.dataset.init) return; root.dataset.init = '1';
  function $(s, c) { return (c || root).querySelector(s); } function $$(s, c) { return [].slice.call((c || root).querySelectorAll(s)); }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }

  /* ----- التنقل بين المرشحات: نستبدل المحتوى ونبقي الإطار والتمرير ----- */
  var ctl = null, poll = null;
  var live = document.createElement('div'); live.className = 'sr-only'; live.setAttribute('role', 'status'); root.parentNode.insertBefore(live, root.nextSibling); // يُعلن لقارئ الشاشة بعد كل تغيير
  function keyOf(x) { if (!x || !root.contains(x)) return null; if (x.name) return { s: '[name="' + x.name + '"]' }; if (x.matches('[data-pull]')) return { s: '[data-pull]' }; if (x.tagName === 'A') { var c = x.closest('section[id],div[id]'); return { t: x.textContent.trim(), c: c && c !== root ? c.id : '' }; } return { t: '' }; }
  function back(k) { if (!k) return; var x = k.s ? $(k.s) : null, c = k.c && document.getElementById(k.c); if (!x && k.t) x = $$('a', c || root).filter(function (a) { return a.textContent.trim() === k.t; })[0]; if (!x) { x = c || root; x.setAttribute('tabindex', '-1'); x.style.outline = 'none'; } x.focus({ preventScroll: true }); }
  if (location.hash === '#mx-mail') { var ml = document.getElementById('mx-mail'); if (ml && ml.tagName === 'DETAILS') ml.open = true; }
  function go(u, push) {
    if (root.dataset.rep) { location.href = u; return; }
    if (ctl) ctl.abort(); var c = ctl = new AbortController(); root.classList.add('busy');
    fetch(u, { credentials: 'same-origin', signal: c.signal }).then(function (r) { if (!r.ok) throw 0; return r.text(); }).then(function (h) {
      var n = new DOMParser().parseFromString(h, 'text/html').getElementById('mx'); if (!n) { location.href = u; return; }
      var ky = keyOf(document.activeElement); root.innerHTML = n.innerHTML; root.classList.remove('busy'); ['say', 'st'].forEach(function (k) { root.dataset[k] = n.dataset[k] || ''; }); live.textContent = root.dataset.say || ''; back(ky); arTag(); if (push) history.pushState({ mx: 1 }, '', u); spy(); map3();
    }).catch(function (e) { if (e && e.name === 'AbortError') return; location.href = u; });
  }
  window.addEventListener('popstate', function () { if (document.getElementById('mx') === root && pgOf() === 'market_index') go(location.href, false); });
  root.addEventListener('m3:pick', function (e) { var l = $('#mx-co a[data-c="' + e.detail + '"]'); if (l) { e.preventDefault(); go(l.href, true); } });
  root.addEventListener('change', function (e) {
    var f = e.target.closest('[data-f]'); if (!f) return; var q = new URLSearchParams(), cr = $('.mx-cr', f), cu = f.per.value === 'c';
    if (cr) { cr.hidden = !cu; if (cu && (!f.from.value || !f.to.value)) { if (e.target === f.per) f.from.focus(); return; } } // الفترة المخصصة تنتظر التاريخين
    new FormData(f).forEach(function (v, k) { if (v && (cu || (k !== 'from' && k !== 'to')) && !(k === 'vs' && !f.co.value) && !(k === 'per' && v === '30') && !(k === 'cur' && v === 'sar')) q.append(k, v); }); go('index.php?' + q, true);
  });

  function toSec(t) { if (!t) return; t.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); t.setAttribute('tabindex', '-1'); t.style.outline = 'none'; t.focus({ preventScroll: true }); history.replaceState(history.state, '', location.pathname + location.search + '#' + t.id); }
  root.addEventListener('click', function (e) {
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.button) return; var a;
    if ((a = e.target.closest('[data-save-view]'))) { var bx = $('.mx-vw'), vs = JSON.parse(bx.dataset.views || '[]'); fxAsk(bx.dataset.ask, { input: bx.dataset.name, max: 60, ok: a.textContent.trim() }).then(function (n) { if (typeof n !== 'string' || !n.trim()) return; vs = vs.filter(function (v) { return v.n !== n.trim(); }); vs.unshift({ n: n.trim(), q: location.search.replace(/^\?/, '') }); saveV(vs); }); return; }
    if ((a = e.target.closest('[data-del-view]'))) { var b2 = $('.mx-vw'), v2 = JSON.parse(b2.dataset.views || '[]'); v2.splice(+a.dataset.delView, 1); saveV(v2); return; }
    if ((a = e.target.closest('a[data-mx]'))) { e.preventDefault(); go(a.href, true); return; }
    if ((a = e.target.closest('.mx-nav a'))) { e.preventDefault(); var t = document.getElementById(a.getAttribute('href').slice(1)); toSec(t); return; }
    if ((a = e.target.closest('a[href^="#mx-"]'))) { e.preventDefault(); toSec(document.getElementById(a.getAttribute('href').slice(1))); return; }
    if ((a = e.target.closest('[data-more]'))) { var sc = a.closest('section'), hid = $$('.mx-more,.mx-mm', sc).filter(function (x) { return getComputedStyle(x).display === 'none'; })[0]; sc.classList.add('open'); a.remove(); var fx = hid && $('a', hid); if (fx) fx.focus({ preventScroll: true }); return; }
    if ((a = e.target.closest('[data-seg] button'))) { var g = a.parentNode, k = g.dataset.seg; $$('button', g).forEach(function (b) { b.setAttribute('aria-selected', b === a ? 'true' : 'false'); b.tabIndex = b === a ? 0 : -1; }); $$('[data-pane^="' + k + ':"]').forEach(function (p) { p.hidden = p.dataset.pane !== k + ':' + a.dataset.v; }); return; }
    if ((a = e.target.closest('[data-sort] button'))) {
      $$('button', a.parentNode).forEach(function (b) { b.setAttribute('aria-pressed', b === a ? 'true' : 'false'); }); var tb = $('tbody', a.closest('section')), f = a.dataset.k;
      $$('tr', tb).sort(function (x, y) { return (x.dataset.last - y.dataset.last) || (y.dataset[f] - x.dataset[f]) || (y.dataset.open - x.dataset.open); }).forEach(function (r, i) { tb.appendChild(r); r.classList.toggle('mx-mm', i > 5 && !r.classList.contains('on')); }); return;
    }
    if ((a = e.target.closest('[data-pull]'))) {
      a.disabled = true; var s = $('span', a), o = s.textContent; s.textContent = root.dataset.wait; var d = new FormData(); d.append('_csrf', root.dataset.csrf); d.append('action', 'refresh_all');
      fetch(root.dataset.tnd, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw j; if (j.bg) { toast(root.dataset.bg); wait(a, s, o); } else go(location.href, false); })
        .catch(function (j) { a.disabled = false; s.textContent = o; toast((j && j.error) || root.dataset.err, 'error'); });
    }
  });

  /* ----- التقرير الأسبوعي بالبريد ----- */
  function mail(f, act, btn) { if (btn.disabled) return; btn.disabled = true; var d = new FormData(f); d.append('_csrf', root.dataset.csrf); d.append('action', act);
    fetch(root.dataset.url, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw j; toast(j.msg); if (act !== 'mail') return; f.elements.rev.value = j.rev; $('[data-mst]').textContent = j.st; var m = $('[data-mon]'); m.textContent = j.on ? m.dataset.t1 : m.dataset.t0; m.classList.toggle('on', j.on); })
      .catch(function (j) { toast((j && j.error) || root.dataset.err, 'error'); }).then(function () { btn.disabled = false; }); }
  root.addEventListener('submit', function (e) { if (!e.target.matches('[data-mail]')) return; e.preventDefault(); mail(e.target, 'mail', $('.pri', e.target)); });
  root.addEventListener('click', function (e) { var o = e.target.closest('[data-mout]'); if (o) { o.disabled = true; var d = new FormData(); d.append('_csrf', root.dataset.csrf); d.append('action', 'mail_out'); fetch(root.dataset.url, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw j; toast(j.msg); go(location.href, false); }).catch(function (j) { o.disabled = false; toast((j && j.error) || root.dataset.err, 'error'); }); return; }
    var b = e.target.closest('[data-mtest]'); if (b) mail(b.closest('form'), 'mail_test', b); });

  function saveV(v) { var d = new FormData(); d.append('_csrf', root.dataset.csrf); d.append('action', 'views'); d.append('v', JSON.stringify(v)); fetch(root.dataset.url, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw j; go(location.href, false); }).catch(function (j) { toast((j && j.error) || root.dataset.err, 'error'); }); }
  document.addEventListener('click', function (e) { var x = $('.mx-ex[open]'); if (x && root.isConnected && (!x.contains(e.target) || e.target.closest('a'))) x.open = false; });

  /* ----- الخريطة: تُحمَّل ملفاتها عند اقترابها من الشاشة ----- */
  var mio = null, m3l = false;
  function map3() { if (window.home3dMap) { window.home3dMap(); return; } var cv = $('#amap'); if (!cv || !root.dataset['3d']) return; if (mio) mio.disconnect();
    function load() { if (m3l) return; m3l = true; var l = JSON.parse(root.dataset['3d']); (function nx() { var u = l.shift(); if (!u) return; var s = document.createElement('script'); s.src = u; s.onload = nx; document.body.appendChild(s); })(); }
    if (!window.IntersectionObserver) return load(); mio = new IntersectionObserver(function (es) { if (es.some(function (x) { return x.isIntersecting; })) { mio.disconnect(); load(); } }, { rootMargin: '300px 0px' }); mio.observe(cv.closest('.mx-map') || cv); }

  /* ----- بالإنجليزية: اسم بقي بالعربية كما نشره مصدره يحمل علامة لغته ----- */
  function arTag() { if (document.documentElement.lang !== 'en') return; $$('.mx-rk .n,.mx-op .n,.mx-ta td,.mx-hk bdi,.mx-ks bdi').forEach(function (x) { var t = x.querySelector('a') || x; if (!/[\u0600-\u06FF]/.test(t.textContent) || t.lang === 'ar') return; t.lang = 'ar'; t.classList.add('mx-ar'); }); }

  // بعد بدء التحديث في الخلفية: نسأل كل 15 ثانية هل وصلت أرقام جديدة، ونتوقف إن غادر المستخدم الصفحة أو مرّت 4 دقائق
  function wait(a, s, o) {
    var n = 0; clearInterval(poll); poll = setInterval(function () {
      var bt = $('[data-pull]'); if (!root.isConnected) { clearInterval(poll); return; }
      function end() { clearInterval(poll); if (bt) { bt.disabled = false; $('span', bt).textContent = o; } }
      if (++n > 16) { end(); toast(root.dataset.same, 'info'); return; }
      if (document.hidden) return; var d = new FormData(); d.append('_csrf', root.dataset.csrf); d.append('action', 'stamp');
      fetch(root.dataset.url, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (j.ok && j.st !== root.dataset.st && root.isConnected) { end(); go(location.href, false); } }).catch(function () {});
    }, 15000);
  }

  /* ----- تلميح الأعمدة: الفأرة واللمس ولوحة المفاتيح ----- */
  var tip = null;
  function hide() { if (tip) { tip.remove(); tip = null; } $$('.mx-pl.hov').forEach(function (p) { p.classList.remove('hov'); $$('.hv', p).forEach(function (c) { c.classList.remove('hv'); }); }); }
  function show(c) {
    var ch = c.closest('.mx-ch'), p = c.parentNode; if (c.classList.contains('hv') && tip) return; hide(); p.classList.add('hov'); c.classList.add('hv');
    tip = document.createElement('div'); tip.className = 'mx-tip'; tip.dir = document.documentElement.dir || 'rtl'; tip.setAttribute('role', 'status'); var b = document.createElement('b'); b.textContent = c.dataset.v; tip.appendChild(b); tip.appendChild(document.createTextNode(c.dataset.l)); ch.appendChild(tip);
    var R = ch.getBoundingClientRect(), r = c.getBoundingClientRect(), k = $('b', c).getBoundingClientRect(), w = tip.offsetWidth / 2; tip.style.left = Math.max(w, Math.min(R.width - w, r.left - R.left + r.width / 2)) + 'px'; tip.style.top = Math.max(tip.offsetHeight - 14, k.top - R.top - 8) + 'px';
  }
  root.addEventListener('pointerover', function (e) { var c = e.target.closest('.mx-c'); if (c) show(c); else if (!e.target.closest('.mx-ch')) hide(); });
  root.addEventListener('pointerleave', hide);
  root.addEventListener('focusout', hide);
  root.addEventListener('keydown', function (e) {
    var tb = e.target.closest('[data-seg] button'), st = { ArrowRight: 1, ArrowLeft: -1, Home: -9, End: 9 }[e.key];
    if (tb && st) { e.preventDefault(); var bs = $$('button', tb.parentNode), ix = bs.indexOf(tb); if (document.documentElement.dir === 'rtl' && Math.abs(st) === 1) st = -st; ix = st === -9 ? 0 : (st === 9 ? bs.length - 1 : (ix + st + bs.length) % bs.length); bs[ix].click(); bs[ix].focus(); return; }
    var ch = e.target.closest('.mx-ch'); if (!ch) return; var l = $$('.mx-c', ch), i = l.findIndex(function (c) { return c.classList.contains('hv'); }), d = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
    if (e.key === 'Escape') return hide(); if (!d) return; e.preventDefault(); show(l[i < 0 ? (d > 0 ? 0 : l.length - 1) : Math.max(0, Math.min(l.length - 1, i + d))]);
  });

  /* ----- تمييز القسم الظاهر ----- */
  var io = null;
  function spy() {
    if (io) io.disconnect(); var as = $$('.mx-nav a'); if (!as.length || !window.IntersectionObserver) return; var vis = {}; as[0].classList.add('on');
    io = new IntersectionObserver(function (es) { es.forEach(function (x) { vis[x.target.id] = x.isIntersecting; }); var f = as.filter(function (a) { return vis[a.getAttribute('href').slice(1)]; })[0]; if (f) as.forEach(function (a) { a.classList.toggle('on', a === f); }); }, { rootMargin: '-130px 0px -55% 0px' });
    as.forEach(function (a) { var t = document.getElementById(a.getAttribute('href').slice(1)); if (t) io.observe(t); });
  }
  spy(); map3(); arTag();

  /* ----- تحديث خلفي عند فتح الصفحة إن قدمت البيانات (الخادم يقرر) ----- */
  if (!root.dataset.rep && root.dataset.csrf) { var d = new FormData(); d.append('_csrf', root.dataset.csrf); d.append('action', 'autopull'); fetch(root.dataset.url, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (j && j.bg) toast(root.dataset.bg); }).catch(function () {}); }
})();

/* الجوال: الأقسام الثانوية مطوية، وتُفتح بالضغط على عنوانها */
(function () {
  var root = document.getElementById('mx'); if (!root || root.dataset.fold || root.dataset.rep) return; root.dataset.fold = '1'; var open = {};
  function key(s) { var h = s.querySelector('.mx-h h2'); return h ? h.id || h.textContent : ''; }
  function paint() {
    if (innerWidth > 640) return;
    [].slice.call(root.querySelectorAll('section.mx-card')).forEach(function (s, i) {
      var h = s.querySelector('.mx-h'); if (!h || s.dataset.fd || i < 2) return; s.dataset.fd = '1'; if (!open[key(s)]) s.classList.add('mx-fd');
      var h2 = h.querySelector('h2'), bt = document.createElement('button'); bt.type = 'button'; bt.className = 'mx-fb'; while (h2.firstChild) bt.appendChild(h2.firstChild); h2.appendChild(bt); bt.setAttribute('aria-expanded', String(!s.classList.contains('mx-fd')));
    });
  }
  function toggle(s, on) { if (!s || !s.dataset.fd) return; s.classList.toggle('mx-fd', on === undefined ? !s.classList.contains('mx-fd') : !on); var o = !s.classList.contains('mx-fd'); open[key(s)] = o; s.querySelector('.mx-fb').setAttribute('aria-expanded', String(o)); }
  root.addEventListener('click', function (e) { var a = e.target.closest('a[href^="#mx-"]'); if (a) { var t = document.getElementById(a.getAttribute('href').slice(1)); if (t) toggle(t.closest('section[data-fd]') || t.querySelector('section[data-fd]'), true); return; }
    var h = e.target.closest('.mx-h'); if (h && (e.target.closest('.mx-fb') || !e.target.closest('a,button,select,input'))) toggle(h.closest('section[data-fd]')); }, true);
  paint(); new MutationObserver(paint).observe(root, { childList: true });
})();
