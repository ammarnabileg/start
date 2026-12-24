/* مركز المؤشرات: مرشحات بلا إعادة تحميل، تلميحات الرسوم، ترتيب القطاعات، والتحديث */
(function () {
  var root = document.getElementById('mx'); if (!root || root.dataset.init) return; root.dataset.init = '1';
  function $(s, c) { return (c || root).querySelector(s); } function $$(s, c) { return [].slice.call((c || root).querySelectorAll(s)); }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }

  /* ----- التنقل بين المرشحات: نستبدل المحتوى ونبقي الإطار والتمرير ----- */
  var ctl = null;
  function go(u, push) {
    if (root.dataset.rep) { location.href = u; return; }
    if (ctl) ctl.abort(); var c = ctl = new AbortController(); root.classList.add('busy');
    fetch(u, { credentials: 'same-origin', signal: c.signal }).then(function (r) { if (!r.ok) throw 0; return r.text(); }).then(function (h) {
      var n = new DOMParser().parseFromString(h, 'text/html').getElementById('mx'); if (!n) { location.href = u; return; }
      root.innerHTML = n.innerHTML; root.classList.remove('busy'); if (push) history.pushState({ mx: 1 }, '', u); spy();
    }).catch(function (e) { if (e && e.name === 'AbortError') return; location.href = u; });
  }
  window.addEventListener('popstate', function () { if (document.getElementById('mx') === root && /p=market_index/.test(location.search)) go(location.href, false); });
  root.addEventListener('change', function (e) {
    var f = e.target.closest('[data-f]'); if (!f) return; var q = new URLSearchParams();
    new FormData(f).forEach(function (v, k) { if (v && !(k === 'per' && v === '30') && !(k === 'cur' && v === 'sar')) q.append(k, v); }); go('index.php?' + q, true);
  });

  root.addEventListener('click', function (e) {
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.button) return; var a;
    if ((a = e.target.closest('a[data-mx]'))) { e.preventDefault(); go(a.href, true); return; }
    if ((a = e.target.closest('.mx-nav a'))) { e.preventDefault(); var t = document.getElementById(a.getAttribute('href').slice(1)); if (t) t.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); return; }
    if ((a = e.target.closest('[data-more]'))) { a.parentNode.classList.add('open'); a.remove(); return; }
    if ((a = e.target.closest('[data-seg] button'))) { var g = a.parentNode, k = g.dataset.seg; $$('button', g).forEach(function (b) { b.setAttribute('aria-selected', b === a ? 'true' : 'false'); }); $$('[data-pane^="' + k + ':"]').forEach(function (p) { p.hidden = p.dataset.pane !== k + ':' + a.dataset.v; }); return; }
    if ((a = e.target.closest('[data-sort] button'))) {
      $$('button', a.parentNode).forEach(function (b) { b.setAttribute('aria-pressed', b === a ? 'true' : 'false'); }); var tb = $('tbody', a.closest('section')), f = a.dataset.k;
      $$('tr', tb).sort(function (x, y) { return (x.dataset.last - y.dataset.last) || (y.dataset[f] - x.dataset[f]) || (y.dataset.open - x.dataset.open); }).forEach(function (r) { tb.appendChild(r); }); return;
    }
    if ((a = e.target.closest('[data-pull]'))) {
      a.disabled = true; var s = $('span', a), o = s.textContent; s.textContent = root.dataset.wait; var d = new FormData(); d.append('_csrf', root.dataset.csrf); d.append('action', 'refresh_all');
      fetch(root.dataset.tnd, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw j; if (j.bg) { toast(root.dataset.bg); setTimeout(function () { go(location.href, false); }, 150000); } else go(location.href, false); })
        .catch(function (j) { a.disabled = false; s.textContent = o; toast((j && j.error) || root.dataset.err, 'error'); });
    }
  });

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
  spy();

  /* ----- تحديث خلفي عند فتح الصفحة إن قدمت البيانات (الخادم يقرر) ----- */
  if (!root.dataset.rep && root.dataset.csrf) { var d = new FormData(); d.append('_csrf', root.dataset.csrf); d.append('action', 'autopull'); fetch(root.dataset.url, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (j && j.bg) toast(root.dataset.bg); }).catch(function () {}); }
})();
