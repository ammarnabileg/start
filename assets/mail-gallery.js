/* البريد: مكتبة القوالب في لوحة جانبية. الجاهزة من الخادم عند أول فتح، وقوالب الشركة معها */
(function () {
  var M = window.MI, w = M && M.w, X = M && M.T.gx; if (!w || !X) return;
  var e = M.e, ic = M.ic, F = w.F, ED = w.ED, W2 = M.T.w, TP = F.querySelector('.mc-tp'), tb = F.querySelector('[data-tpb]');
  function el(h) { var d = document.createElement('div'); d.innerHTML = h; return d.firstElementChild; }
  function ls(k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (x) {} return null; }
  var FM = TP.querySelector('.tg-f'), LB = el('<div class="tg-l"><div class="tg-s">' + ic('search', 'w-[18px] h-[18px]') + '<input type="search" class="input" dir="auto" autocomplete="off" aria-label="' + e(X.q) + '" placeholder="' + e(X.q) + '"></div><div class="tg-r"><div class="tg-g" role="group" aria-label="' + e(X.lg) + '"><button type="button" data-lg="ar">' + e(X.ar) + '</button><button type="button" data-lg="en">English</button></div><div class="tg-c" role="group" aria-label="' + e(X.col) + '"></div></div><div class="tg-k" role="group" aria-label="' + e(X.cat) + '"></div><div class="tg-w" aria-live="polite"></div></div>'), PV = el('<div class="tg-p" hidden></div>');
  TP.prepend(LB, PV); FM.hidden = true;
  var G = null, C = [], tl = [], cat = 'all', lg = ls('mi_tlg') || (document.documentElement.lang === 'en' ? 'en' : 'ar'), Q = LB.querySelector('input'), KS = LB.querySelector('.tg-k'), WR = LB.querySelector('.tg-w'), CS = LB.querySelector('.tg-c');
  var cols = (W2.br || []).concat(['#078248', '#1d5fc4', '#111827', '#b42318', '#7a4b8a', '#b8560b']).map(function (c) { return c.toLowerCase(); }).filter(function (c, i, a) { return a.indexOf(c) === i; }).slice(0, 7), col = ls('mi_tcol'); if (!/^#[0-9a-f]{6}$/.test(col || '')) col = cols[0];
  var fav = (ls('mi_tfav') || '').split(',').filter(Boolean);
  function rgb(c) { return [1, 3, 5].map(function (i) { return parseInt(c.substr(i, 2), 16); }); }
  function hex(a) { return '#' + a.map(function (v) { return ('0' + Math.round(v).toString(16)).slice(-2); }).join(''); }
  function dark(c) { var a = rgb(c); return .299 * a[0] + .587 * a[1] + .114 * a[2] <= 150; }
  M.tint = function (c) { return hex(rgb(c).map(function (v) { return v + (255 - v) * .9; })); }; M.onc = function (c) { return dark(c) ? '#ffffff' : '#111111'; }; M.swatch = cols;
  function paint(h) { return h.replace(/%C%/g, col).replace(/%T%/g, M.tint(col)).replace(/%O%/g, M.onc(col)); }
  // ما يخص المستلم يظهر في المعاينة إن كان معروفًا، ويبقى خانة داخل الرسالة نفسها حتى الإرسال
  function show(h) { return w.safe(w.fill(h, { n: '', c: '' }, true)).replace(/\{\{(\w+)\}\}/g, function (m, k) { return X.f[k] ? '<i>' + e(X.f[k]) + '</i>' : m; }); }
  function all() { return C.map(function (x) { var v = x[lg]; return { k: x.k, c: x.c, n: v[0], s: v[1], b: paint(v[2]) }; }); }
  function mine() { return tl.map(function (x, i) { return { k: 'm' + x.id, c: 'mine', n: x.n, s: x.s, b: x.b, sc: x.c, ed: x.ed, i: i }; }); }
  function norm(s) { return s.toLowerCase().replace(/[\u064b-\u065f]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي'); }
  function items() { var q = norm(Q.value.trim()), l = mine().concat(all()); if (q) return l.filter(function (x) { return norm(x.n + ' ' + x.s + ' ' + (x.sc || '') + ' ' + (X.cs[x.c] || '')).indexOf(q) >= 0; }); return cat === 'all' ? l : l.filter(function (x) { return cat === 'fav' ? fav.indexOf(x.k) >= 0 : x.c === cat; }); }
  function star(k) { var o = fav.indexOf(k) >= 0; return '<button type="button" class="tg-st" data-st="' + e(k) + '" aria-pressed="' + o + '" title="' + e(X.fav) + '" aria-label="' + e(X.fav) + '"><svg viewBox="0 0 24 24" width="18" height="18" fill="' + (o ? 'currentColor' : 'none') + '" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M12 3.500l2.600 5.400 5.900.8-4.300 4.100 1.050 5.850L12 16.850 6.750 19.650 7.800 13.800 3.500 9.700l5.900-.8z"/></svg></button>'; }
  function draw() {
    LB.querySelectorAll('[data-lg]').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.lg === lg ? 'true' : 'false'); });
    CS.innerHTML = cols.concat(cols.indexOf(col) < 0 ? [col] : []).map(function (c) { return '<button type="button" data-c="' + c + '" style="--c:' + c + '" aria-pressed="' + (c === col) + '" aria-label="' + c + '"></button>'; }).join('') + '<label title="' + e(X.oc) + '"><input type="color" value="' + col + '" aria-label="' + e(X.oc) + '"></label>'; CS.querySelector('input').onchange = function () { col = this.value.toLowerCase(); ls('mi_tcol', col); draw(); };
    KS.innerHTML = ['all', 'mine', 'fav'].concat(Object.keys(X.cs).filter(function (k) { return k !== 'mine'; })).map(function (k) { return '<button type="button" data-k="' + k + '" aria-pressed="' + (k === cat && !Q.value.trim()) + '">' + e(k === 'all' ? X.all : k === 'fav' ? X.fv : X.cs[k]) + (k === 'mine' && tl.length ? ' <bdi>' + tl.length + '</bdi>' : '') + '</button>'; }).join('');
    if (!G) { WR.innerHTML = '<div class="tg-i">' + '<span class="tg-sk"></span>'.repeat(6) + '</div>'; return; }
    var l = items(), sv = '<button type="button" class="btn-ghost" data-new>' + ic('plus', 'w-[18px] h-[18px]') + '<span>' + e(X.sv) + '</span></button>';
    WR.innerHTML = (cat === 'mine' && !Q.value.trim() ? '<div class="tg-n">' + (l.length ? '' : '<b>' + e(X.m0) + '</b><p>' + e(X.m1) + '</p>') + sv + '</div>' : '') + (l.length ? '<div class="tg-i">' + l.map(function (x) { return '<div class="tg-x"><button type="button" class="tg-o" data-o="' + e(x.k) + '"><span class="tg-t" inert><span dir="' + (x.c === 'mine' ? 'auto' : lg === 'ar' ? 'rtl' : 'ltr') + '">' + show(x.b) + '</span></span><b dir="auto">' + e(x.n) + '</b></button><small>' + (x.sc ? '<bdi>/' + e(x.sc) + '</bdi>' : e(X.cs[x.c])) + '</small>' + star(x.k) + '</div>'; }).join('') + '</div>' : cat === 'mine' && !Q.value.trim() ? '' : '<p class="mi-mu">' + e(cat === 'fav' && !Q.value.trim() ? X.f0 : X.no) + '</p>');
  }
  function find(k) { return mine().concat(all()).filter(function (x) { return x.k === k; })[0]; }
  function view(k) {
    var x = k && find(k); LB.hidden = !!x; PV.hidden = !x; FM.hidden = true; if (!x) { PV.innerHTML = ''; var o = view.k && LB.querySelector('[data-o="' + CSS.escape(view.k) + '"]'); view.k = null; if (o) o.focus(); return; } view.k = k;
    PV.innerHTML = '<div class="tg-h"><button type="button" class="mr-b" data-bk aria-label="' + e(X.bk) + '" title="' + e(X.bk) + '">' + ic(document.documentElement.dir === 'rtl' ? 'chevron-right' : 'chevron-left', 'w-5 h-5') + '</button><b dir="auto">' + e(x.n) + '</b>' + star(x.k) + '</div>' + (x.s ? '<p class="tg-u" dir="auto"><small>' + e(X.su) + '</small>' + show(e(x.s)) + '</p>' : '') + '<div class="tg-b" tabindex="0" role="img" aria-label="' + e(x.n) + '"><div inert dir="' + (x.c === 'mine' ? 'auto' : lg === 'ar' ? 'rtl' : 'ltr') + '">' + show(x.b) + '</div></div><div class="tg-a"><button type="button" class="btn-primary" data-use>' + e(M.T.tp.use) + '</button>' + (x.ed ? '<button type="button" class="btn-ghost" data-e="' + x.i + '">' + e(M.T.tp.ed) + '</button><button type="button" class="btn-ghost" data-d="' + x.i + '">' + e(M.T.tp.del) + '</button>' : '') + '</div>';
    TP.scrollTop = 0; PV.querySelector('[data-use]').focus({ preventScroll: true });
    PV.querySelector('[data-use]').onclick = function () { w.tuse({ s: w.fill(x.s, { n: '', c: '' }), b: w.fill(x.b, { n: '', c: '' }, true) }); tb.click(); ED.focus(); var b = ED.querySelector('[data-bt]:not([href])'); M.say(b ? X.dn2 : X.dn); };
  }
  TP.addEventListener('click', function (ev) {
    var b = ev.target.closest('button'); if (!b) return; var d = b.dataset;
    if (d.lg) { lg = d.lg; ls('mi_tlg', lg); draw(); } else if (d.c) { col = d.c; ls('mi_tcol', col); draw(); } else if (d.k) { cat = d.k; Q.value = ''; draw(); }
    else if (d.o) view(d.o); else if ('bk' in d) view(null); else if ('new' in d) form(true);
    else if (d.st) { var i = fav.indexOf(d.st); if (i < 0) fav.push(d.st); else fav.splice(i, 1); ls('mi_tfav', fav.join(',')); draw(); if (view.k) PV.querySelector('.tg-st').outerHTML = star(view.k); else { var n = LB.querySelector('[data-st="' + CSS.escape(d.st) + '"]'); if (n) n.focus(); } }
  });
  Q.oninput = draw; Q.onkeydown = function (ev) { if (ev.key === 'Enter') ev.preventDefault(); };
  function form(on) { FM.hidden = !on; LB.hidden = !!on; PV.hidden = true; if (on) { view.k = null; FM.querySelector('[data-tn]').focus(); } }
  FM.querySelector('[data-tb]').onclick = function () { w.tedit(null); cat = 'mine'; draw(); };
  M.tgform = form; M.tgal = function (l) { if (tl.length < l.length && G && !FM.hidden) cat = 'mine'; tl = l; if (view.k && !find(view.k)) view(null); draw(); };
  M.tgopen = function () { view(null); draw(); if (!G) G = M.get({ ajax: 'gal' }).then(function (j) { C = j.items; draw(); }, function (x) { G = null; WR.innerHTML = '<p class="mi-mu">' + e(x.message) + '</p><button type="button" class="btn-ghost" data-rt>' + e(X.rt) + '</button>'; WR.querySelector('[data-rt]').onclick = M.tgopen; }); };
  // زر داخل الرسالة: الضغط عليه يعدّل نصه ورابطه
  ED.addEventListener('click', function (ev) {
    var a = ev.target.closest && ev.target.closest('a[data-bt]'); if (!a || !getSelection().isCollapsed) return; ev.preventDefault();
    window.fxAsk(W2.btl, { input: a.textContent, max: 60, ok: W2.nx }).then(function (l) { if (!l) return; window.fxAsk(W2.btu, { input: a.getAttribute('href') || 'https://', max: 2000, ltr: 1, ok: X.ok }).then(function (u) { if (!u) return; if (!/^https?:\/\/[^\s"'<>]+\.[^\s"'<>]+$/i.test(u)) return M.say(W2.bad, 'error'); a.textContent = l; a.setAttribute('href', u); w.keep(); }); });
  });
})();
