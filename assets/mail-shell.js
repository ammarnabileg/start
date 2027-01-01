/* هيكل صفحة البريد: ترتيب العناصر فقط. الوظائف نفسها في بقية ملفات البريد */
(function () {
  var M = window.MI, T = M && M.T, X = T && T.sh2; if (!X) return;
  var W = M.W, L = M.L, D = M.D, e = M.e, ic = M.ic, I18 = 'w-[18px] h-[18px]', rtl = document.documentElement.dir === 'rtl', NV = W.querySelector('.mb-nav'), Q = W.querySelector('form.mi-fl'), G = NV.querySelector('nav.mb-g'), FL = /^(board|day|mine|later|seq|quote|gone|miss|due|offer)$/;
  function el(h) { var d = document.createElement('div'); d.innerHTML = h; return d.firstElementChild; }
  function svg(d) { return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"/></svg>'; }
  var OUT = svg('M14 4h6v6M20 4l-7 7M10 20H4v-6M4 20l7-7'), INN = svg('M20 10h-6V4M14 10l7-7M4 14h6v6M10 14l-7 7');
  // ---- القائمة الجانبية: الأساسي ظاهر، والباقي خلف «المزيد»، والبريد الحالي في الأسفل
  var FN = el('<button type="button" class="ms-fn" aria-pressed="false">' + ic('check', I18) + '<span>' + e(X.fl) + '</span></button>'), PN = el('<button type="button" class="ms-pn" aria-pressed="false">' + ic('pin', I18) + '<span>' + e(T.tg.pins) + '</span></button>');
  G.querySelector('[data-fo=inbox]').after(FN, PN);
  NV.classList.add('mo');
  FN.onclick = function () { W.querySelector('[data-f=board]').click(); }; PN.onclick = function () { NV.querySelector('[data-v=pin]').click(); };
  var BT = el('<div class="ms-bt"></div>'); BT.append(NV.querySelector('.mb-cl'), NV.querySelector('.mb-acc')); NV.appendChild(BT);
  var NW = NV.querySelector('.mb-new'); NW.setAttribute('aria-label', NW.textContent.trim()); NW.title = NW.textContent.trim();
  if (NV.classList.contains('nc') || W.classList.contains('nc')) [FN, PN].forEach(function (b) { b.title = b.textContent; });
  // السحب من البريد: ملفه لا يُحمَّل إلا عند الضغط، أو إن كان سحب جارٍ
  function pullBtn(b) {
    var p = null; W.querySelector('.mi-n').after(b); function get() { return p = p || new Promise(function (ok, no) { var c = document.createElement('link'), s = document.createElement('script'); c.rel = 'stylesheet'; c.href = T.pl.css; s.src = T.pl.js; var n = 2, go = function () { if (!--n) ok(); }; c.onload = s.onload = go; c.onerror = s.onerror = function () { p = null; no(new Error(T.err)); }; document.head.append(c, s); }); }
    b.onclick = function () { get().then(function () { M.pull(); }, function (x) { M.say(x.message, 'error'); }); }; if (T.pl.run) setTimeout(get, 1500);
  }
  // ---- رأس واحد: العنوان والبحث، ثم سطر التبويبات والتصفية
  var H = el('<h2 class="ms-h"><span></span></h2>'), R2 = el('<div class="ms-tr"></div>'), FT = NV.querySelector('.mb-gg .mb-g'), TB = W.querySelector('.mt-tb'), BAR = W.querySelector('.mi-bar'), SEG = BAR.querySelector('.mi-seg'), VB = W.querySelector('[data-vw]'), V = document.getElementById('mi-vw'), FP = Q.querySelector('.mi-ft'), FB = Q.querySelector('[data-ft]');
  Q.prepend(H); H.after(BAR.querySelector('.mi-n')); var PL = BAR.querySelector('[data-pull]'); if (PL) pullBtn(PL); Q.querySelector('.mi-q').after(W.querySelector('[data-deck]') || '', W.querySelector('[data-mi-re]'), W.querySelector('.ms-zn'), VB);
  FT.classList.add('ms-ft'); FT.querySelector('h2').remove(); FT.removeAttribute('aria-labelledby'); FT.setAttribute('aria-label', X.fl); var BD = el('<button type="button" data-f="board" aria-pressed="false">' + ic('kanban', I18) + '<span>' + e(X.all) + '</span></button>'); FT.prepend(BD);
  FP.before(R2); R2.append(TB, FT, FB); // نافذة التصفية: فترة واختيارات واضحة، وما هو مفعّل يظهر فوق القائمة ويُزال بضغطة
  var FD = el('<div class="fp-d" hidden></div>'), FO1 = el('<div class="fp-o" role="group" aria-label="' + e(X.fo) + '"></div>'), CU = el('<button type="button" data-cu aria-expanded="false">' + ic('calendar', 'w-4 h-4') + '<span>' + e(X.fc) + '</span></button>'), CH = el('<div class="fp-c" role="group" aria-label="' + e(X.ff) + '" hidden></div>'), FI = { u: 'mail', a: 'file', c: 'users', b: 'download' };
  FD.append.apply(FD, FP.querySelectorAll('label:not(.mc-ck)')); ['u', 'a', 'c', 'b'].forEach(function (k) { var i = Q.elements[k], l = i.closest('label'); l.className = 'fp-k'; l.replaceChildren(i, el('<i aria-hidden="true">' + ic(FI[k], I18) + '</i>'), el('<span><b>' + e(X.fk[k][0]) + '</b><small>' + e(X.fk[k][1]) + '</small></span>')); FO1.appendChild(l); });
  SEG.className = 'fp-r'; SEG.appendChild(CU); var CX = FP.querySelector('[data-fx]'), FHD = el('<header><b>' + e(X.ff) + '</b><button type="button" class="mr-b" data-fq title="' + e(T.ux.cl) + '" aria-label="' + e(T.ux.cl) + '">' + ic('x', I18) + '</button></header>'), FFT = el('<footer><button type="button" class="btn-primary" data-fq>' + e(X.fd) + '</button></footer>');
  FFT.prepend(CX); FP.className = 'mi-ft fp'; FP.setAttribute('role', 'dialog'); FP.setAttribute('aria-label', X.ff); FP.replaceChildren(FHD, el('<h3>' + e(X.per) + '</h3>'), SEG, FD, el('<h3>' + e(X.fo) + '</h3>'), FO1, FFT);
  function fshut(f) { if (FP.hidden) return; FP.hidden = true; FB.setAttribute('aria-expanded', 'false'); if (f) FB.focus(); }
  FP.addEventListener('click', function (ev) { if (ev.target.closest('[data-fq]')) fshut(true); }); CU.onclick = function () { FD.hidden = !FD.hidden; CU.setAttribute('aria-expanded', FD.hidden ? 'false' : 'true'); if (!FD.hidden) { var b = FD.querySelector('.dp-btn,input'); if (b) b.focus(); } };
  Q.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && !FP.hidden) { ev.preventDefault(); ev.stopPropagation(); fshut(true); } }); document.addEventListener('click', function (ev) { if (!FP.hidden && ev.target.isConnected && !FP.contains(ev.target) && !FB.contains(ev.target) && !CH.contains(ev.target)) fshut(); });
  function dm(v) { return v.split('-').reverse().join('/'); }
  M.marked = function () {
    var o = [], x = Q.elements, r = SEG.querySelector('[data-r][aria-pressed=true]'), d = !!(x.from.value || x.to.value); if (r && r.dataset.r !== 'all') o.push(['r', r.textContent]); if (x.from.value) o.push(['from', X.f1[0].replace('%s', dm(x.from.value))]); if (x.to.value) o.push(['to', X.f1[1].replace('%s', dm(x.to.value))]); ['u', 'a', 'c', 'b'].forEach(function (k) { if (x[k].checked) o.push([k, X.fk[k][0]]); });
    CU.setAttribute('aria-pressed', d ? 'true' : 'false'); if (d) FD.hidden = false; CU.setAttribute('aria-expanded', FD.hidden ? 'false' : 'true'); CH.hidden = !o.length || !!M.fv(); CH.innerHTML = o.map(function (y) { return '<button type="button" data-ch="' + y[0] + '" aria-label="' + e(X.fr.replace('%s', y[1])) + '"><span>' + e(y[1]) + '</span>' + ic('x', 'w-3.5 h-3.5') + '</button>'; }).join('') + (o.length > 1 ? '<button type="button" class="all" data-ch="*">' + e(CX.textContent) + '</button>' : '');
  };
  CH.onclick = function (ev) { var b = ev.target.closest('[data-ch]'), k = b && b.dataset.ch; if (!b) return; if (k === '*') return CX.click(); if (k === 'r') return SEG.querySelector('[data-r=all]').click(); var i = Q.elements[k]; if (i.type === 'checkbox') return i.click(); i.value = ''; i.dispatchEvent(new Event('input', { bubbles: true })); i.dispatchEvent(new Event('change', { bubbles: true })); }; R2.after(CH);
  // التحديد مكانه أول سطر الرسائل، وتقسيم الشاشة مع خيارات القراءة
  var MS = W.querySelector('[data-ms]'), SPB = W.querySelector('[data-mi-sp]'), KY = NV.querySelector('[data-mi-ky]'), ACT = el('<div class="ms-ac" data-p="read"></div>');
  MS.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="4"/><path class="ck" d="m8 12 3 3 5-6"/><path class="cs" d="M8 12h8"/></svg><span>' + e(X.sel) + '</span>'; MS.className = 'ms-se'; MS.setAttribute('aria-label', X.sel); MS.removeAttribute('title'); R2.prepend(MS);
  SPB.className = 'mi-wide'; SPB.innerHTML = '<span>' + e(X.split) + '</span><i class="ms-sw" aria-hidden="true"></i>'; SPB.setAttribute('aria-label', X.split); ACT.appendChild(SPB); V.querySelector('footer').before(ACT); if (KY) { KY.className = ''; KY.textContent = T.ux.ky; V.querySelector('footer').prepend(KY); KY.addEventListener('click', function () { if (V.matches(':popover-open')) V.hidePopover(); }); }
  // ---- «ضمنه مورد»: علامة على الرسالة التي فيها مورد أو موزع. لا تصفية: كل الرسائل تبقى
  var VS = null;
  if (T.tg.crm) {
    var von = true, vk = {}, vt = 0, vb = 0; try { von = localStorage.getItem('mi_vin') !== '0'; } catch (x) {}
    VS = el('<button type="button" class="ms-vt" role="switch" title="' + e(X.vh) + '"><i class="ms-sw" aria-hidden="true"></i><span>' + e(X.vt) + '</span></button>'); FB.before(VS);
    var vput = function (r, l) { r.dataset.vs = '1'; r._vi = l; r.querySelectorAll('.mi-kd.vo').forEach(function (x) { x.remove(); }); var h = M.vin(l); if (!h) return; var t = r.querySelector('.mi-top time'), c = r.querySelector('.mi-top .mi-clip') || t; if (c) c.insertAdjacentHTML('beforebegin', h); };
    // المحادثة المطوية تحمل علامة رسائلها المخفية، وتختفي عند فتحها
    var vhead = function () {
      L.querySelectorAll('[data-vk]').forEach(function (x) { x.remove(); }); var g = {};
      L.querySelectorAll('.mi-row[data-ck]').forEach(function (r) { var k = r.dataset.ck; if (k) (g[k] = g[k] || []).push(r); });
      Object.keys(g).forEach(function (k) { var a = g[k], h = a[0], l = [], sn = {}; if (a.length < 2) return; a.forEach(function (r) { (r._vi || []).forEach(function (x) { if (!sn[x.n]) { sn[x.n] = 1; l.push(x); } }); }); if (l.length <= (h._vi || []).length) return; var t = h.querySelector('.mi-top .mi-clip') || h.querySelector('.mi-top time'); if (t) { t.insertAdjacentHTML('beforebegin', M.vin(l)); t.previousElementSibling.dataset.vk = '1'; } });
    };
    // النص يُقرأ بعد ظهور القائمة، 20 رسالة في المرة، وكل رسالة مرة واحدة
    var vscan = function () {
      if (!von || vb) return; var bx = M.box(), id = [], n = 0;
      L.querySelectorAll('.mi-row[data-id]:not([data-vs])').forEach(function (r) { var k = bx + '|' + r.dataset.id; if (vk[k] && vk[k].l) return vput(r, vk[k].l); if ((vk[k] || {}).n > 1 || id.indexOf(r.dataset.id) >= 0 || n >= 20) return; id.push(r.dataset.id); n++; });
      vhead(); if (!n) return; vb = 1;
      M.post({ action: 'vin', ids: JSON.stringify(id) }).then(function (j) { vb = 0; var g = 0; id.forEach(function (i) { var k = bx + '|' + i; if (j.l && j.l[i]) { vk[k] = { l: j.l[i] }; g = 1; } else vk[k] = { n: ((vk[k] || {}).n || 0) + 1 }; }); vlate(g ? 0 : 4000); });
    };
    var vlate = function (t) { clearTimeout(vt); vt = setTimeout(vscan, t); };
    var vset = function (v) { von = v; VS.setAttribute('aria-checked', v ? 'true' : 'false'); W.classList.toggle('no-vin', !v); if (v) vlate(0); };
    VS.onclick = function () { vset(!von); try { localStorage.setItem('mi_vin', von ? '1' : '0'); } catch (x) {} };
    new MutationObserver(function (l) { if (von && l.some(function (m) { return m.addedNodes.length; })) vlate(250); }).observe(L, { childList: true }); vset(von);
  }
  BAR.remove();
  function title() { var b = W.querySelectorAll('.mb-cr nav [aria-current], .mb-cr nav b'), f = M.fv(); H.firstChild.textContent = FL.test(f) ? X.fl : b.length ? b[b.length - 1].textContent : ''; }
  var nv0 = M.nav; M.nav = function (f, fo, q) {
    if (nv0) nv0(f, fo, q); var fl = FL.test(f); FT.hidden = !fl; R2.hidden = !!f && !fl; FB.hidden = MS.hidden = !!f; if (VS) VS.hidden = !!f; if (f) { FP.hidden = CH.hidden = true; FB.setAttribute('aria-expanded', 'false'); } FN.setAttribute('aria-pressed', fl ? 'true' : 'false'); PN.setAttribute('aria-pressed', f === 't:pin' ? 'true' : 'false'); W.classList.toggle('fv', fl);
    setTimeout(title, 0);
    if (fl) setTimeout(function () { var o = FT.querySelector('[aria-pressed=true]'); if (o && FT.scrollWidth > FT.clientWidth) FT.scrollLeft += o.getBoundingClientRect().left - FT.getBoundingClientRect().left - 40; }, 0);
  };
  // ---- القائمة بعرض الصفحة حتى تُفتح رسالة بجانبها
  var GR = W.querySelector('.mi-g'); new MutationObserver(function () { var on = D.open && !D.matches(':modal'); if (GR.classList.contains('rd') === on) return; GR.classList.toggle('rd', on); if (on) { var c = L.querySelector('.mi-row[aria-current]'); if (c) c.scrollIntoView({ block: 'nearest' }); } }).observe(D, { attributes: true, attributeFilter: ['open'] });
  function pops() { if (!M.can()) return; L.querySelectorAll('.mi-qa:not([data-x])').forEach(function (q) { q.dataset.x = '1'; q.insertAdjacentHTML('afterbegin', '<button type="button" data-pop title="' + e(X.pop) + '" aria-label="' + e(X.pop) + '">' + OUT + '</button>'); }); }
  pops(); new MutationObserver(pops).observe(L, { childList: true });
  // ---- المتابعة: كل ما ينتظر في ثلاثة أعمدة. لا يبدأ الفحص إلا بضغطة
  var bn = 0; M.views = M.views || {};
  M.views.board = function (b) {
    M.view('board', b); var s = ++bn, S = { follow: null, mine: null, later: null }, K = T.mk; L.setAttribute('aria-busy', 'true'); L.innerHTML = '<div class="ms-b">' + X.cols.map(function (c, i) { return '<section aria-label="' + e(c[0]) + '"><header>' + ic(['mail', 'clock', 'calendar'][i], I18) + '<div><h3>' + e(c[0]) + ' <span hidden></span></h3><p>' + e(c[1]) + '</p></div></header><div class="ms-l"><div class="mi-sk"></div></div><footer></footer></section>'; }).join('') + '</div><p class="ms-u" role="status" hidden></p>';
    var C = L.querySelectorAll('.ms-b>section');
    function one(x) { var o = []; if (x.pre) o.push([x.pl, function () { M.compose({ pre: x.pre }); }, 1]); if (x.id) o.push([T.fo, function () { M.open(x.id); }]); if (x.w) o.push([T.mk.lout, x.w]);
      var a = el('<article class="ms-c mf-x"><div class="ms-ct"><i class="mi-av" data-c="' + M.tone(x.e || x.n) + '" aria-hidden="true">' + e(M.ini(x.n)) + '</i><div><b dir="auto">' + e(x.n || T.nosub) + '</b><span dir="auto">' + e(x.s || T.nosub) + '</span></div></div><p><time' + (x.hot ? ' class="mf-hot"' : '') + '>' + e(x.t) + '</time></p></article>'), p = a.querySelector('p');
      o.forEach(function (y) { var z; if (typeof y[1] === 'string') { z = el('<a class="btn-ghost" target="_blank" rel="noopener noreferrer">' + e(y[0]) + '</a>'); z.href = y[1]; } else { z = el('<button type="button" class="' + (y[2] ? 'btn-primary' : 'btn-ghost') + '">' + e(y[0]) + '</button>'); z.onclick = y[1]; } p.appendChild(z); }); return a; }
    function f(k, l) { return (S.follow && S.follow[k] || []).map(function (x) { return { n: x.n, e: x.e, s: x.s, t: x.ago, hot: x.hot, id: x.id, pre: x.pre, pl: l }; }); }
    function n(k) { return S.follow ? S.follow.n[k] : 0; }
    function draw() {
      if (s !== bn || M.fv() !== 'board' || !C[0].isConnected) return; var mi = (S.mine || []), as = mi.filter(function (x) { return x.k !== 'remind'; }), rm = mi.filter(function (x) { return x.k === 'remind'; });
      var mt = function (x) { return { n: x.n || (x.gone ? K.gone : ''), e: x.n, s: x.k === 'remind' ? K.remind : x.s, t: x.k === 'assign' ? (x.w ? K.by.replace('%s', function () { return x.w; }) : K.tome) : (x.due ? K.due : x.k === 'remind' ? K.remind : K.snooze) + ' · ' + x.w, hot: x.due, id: x.id, pre: x.k === 'remind' ? { to: x.to, subject: '', body: '' } : null, pl: K.again }; };
      var lt = (S.later || []).map(function (x) { return { n: x.n, s: x.s, t: K.later.replace('%s', x.t), w: x.w }; }), FX = T.fx2.k, my = FT.querySelector('[data-my] span').textContent, la = FT.querySelector('[data-la] span').textContent;
      [[f('miss', T.fr).concat(as.map(mt)), [['miss', FX.miss, n('miss')], ['mine', my, as.length]], ['follow', 'mine']], [f('quote', T.fw).concat(rm.map(mt), f('gone', T.fw)), [['quote', FX.quote, n('quote')], ['gone', FX.gone, n('gone')], ['mine', my, rm.length]], ['follow', 'mine']], [f('due', T.fw).concat(lt), [['due', FX.due, n('due')], ['later', la, lt.length]], ['follow', 'later']]].forEach(function (c, i) {
        var wait = c[2].some(function (k) { return S[k] === null; }), bad = c[2].filter(function (k) { return S[k] === false; }), o = C[i].querySelector('.ms-l'), t = c[1].reduce(function (a, x) { return a + x[2]; }, 0), h = C[i].querySelector('h3 span'); o.innerHTML = ''; c[0].slice(0, 6).forEach(function (x) { o.appendChild(one(x)); });
        if (bad.length) { var er = el('<div class="ms-e" role="alert"><p>' + e(S.err || T.err) + '</p><button type="button" class="btn-ghost">' + e(X.retry) + '</button></div>'); er.querySelector('button').onclick = function () { M.views.board(BD); }; o.prepend(er); } else if (wait) o.insertAdjacentHTML('beforeend', '<div class="mi-sk"></div>'); else if (!c[0].length) o.innerHTML = '<p class="ms-0">' + e(T.fx2.none) + '</p>';
        h.hidden = wait || !!bad.length; h.textContent = t; var fo = C[i].querySelector('footer'); fo.innerHTML = c[1].filter(function (x) { return x[2]; }).map(function (x) { return '<button type="button" class="btn-ghost mf-x" data-k2="' + x[0] + '">' + e(x[1]) + ' <b>' + x[2] + '</b></button>'; }).join('');
        fo.querySelectorAll('button').forEach(function (b) { b.onclick = function () { var k = b.dataset.k2; FT.querySelector(k === 'mine' ? '[data-my]' : k === 'later' ? '[data-la]' : '[data-f=' + k + ']').click(); }; });
      }); var U = L.querySelector('.ms-u'), ut = S.note || (S.follow && S.follow.part ? S.follow.foot : ''); U.hidden = !ut; U.textContent = ut; if (S.follow !== null && S.mine !== null && S.later !== null) L.setAttribute('aria-busy', 'false');
    }
    function put(k, p) { p.then(function (v) { S[k] = v; draw(); }, function (x) { S[k] = false; S.err = x.message; draw(); }); }
    draw(); put('follow', M.fget(function (x) { if (s !== bn) return; if (x) { if (S.follow && S.follow.part) { S.follow.part = 0; S.note = x.message; draw(); } return; } S.follow = M.ftake(); S.note = ''; draw(); })); put('mine', M.get({ ajax: 'mine' }).then(function (j) { return j.items; })); put('later', M.get({ ajax: 'later' }).then(function (j) { return j.items; }));
  };
  BD.onclick = function () { M.views.board(BD); };
  // ---- شريط الرسالة: الأساسي ظاهر، والنادر في قائمة، وزر النافذة
  var MO = document.getElementById('mr-mo'), HD = D.querySelector('header'), DB = HD.querySelector('[data-mo]'), OV = null, carry = null;
  var PB = el('<button type="button" class="mr-b ms-po"></button>'); HD.querySelector('.mr-n').before(DB, PB);
  new MutationObserver(function () { if (OV && !MO.contains(OV)) MO.prepend(OV); }).observe(MO, { childList: true });
  PB.onclick = function () { var c = L.querySelector('.mi-row[aria-current]'), id = PB.dataset.id, t = D.querySelector('.mr-rp textarea'); if (!id) return; carry = t && t.value.trim() ? { id: id, v: t.value } : null; M.pop(id, !M.popped()); if (c) c.scrollIntoView({ block: 'nearest' }); };
  var FO = el('<div class="ms-fb" role="group"></div>'); D.appendChild(FO);
  function lab(b) { if (!b.querySelector('span:not(.sr-only)')) b.insertAdjacentHTML('beforeend', '<span>' + e(b.getAttribute('aria-label') || b.title) + '</span>'); b.classList.remove('mr-b', 'btn-ghost'); return b; }
  var op0 = M.opened; M.opened = function (m, id, ro) {
    if (op0) op0(m, id, ro); var B = D.querySelector('.mr-t'), I = D.querySelector('.mi-in'), p = M.popped(), big = matchMedia('(min-width:1000px)').matches, mod = D.matches(':modal');
    PB.dataset.id = id; PB.hidden = !M.can(); PB.innerHTML = p ? INN : OUT; PB.title = p ? X.dock : X.pop; PB.setAttribute('aria-label', PB.title);
    // الترتيب: الرد، ثم الأرشفة والتأجيل والحذف، ثم بقية الإجراءات في القائمة
    var row = [].filter.call(L.querySelectorAll('.mi-row'), function (x) { return x.dataset.id === id; })[0], ar = row && row.querySelector('[data-q=arch]'), del = B.querySelector('[data-g=del]'), sn = B.querySelector('[data-t=snooze]'), re = B.querySelectorAll('[data-re]'), rb = B.querySelector('.mt-rb');
    var wd = mod && big; D.classList.toggle('wd', wd); // النافذة الواسعة: المهم ظاهر في الشريط، والنادر وحده في القائمة
    var wb = wd || (big && !mod && B.clientWidth > 500), lb = wd || B.clientWidth > 900; var bar = wb ? [rb && rb.querySelector('[data-to]'), B.querySelector('[data-t=turn]'), rb && rb.querySelector('[data-tp]'), B.querySelector('[data-g=read],[data-g=unread]'), B.querySelector('[data-g=move]')].filter(Boolean) : []; bar.forEach(function (b) { b.remove(); });
    OV = document.createElement('div'); OV.className = 'ms-ov'; [B.querySelector('[data-t=turn]'), B.querySelector('[data-t=assign]')].concat(rb ? [].slice.call(rb.children) : [], [B.querySelector('[data-g=read],[data-g=unread]'), B.querySelector('[data-g=move]'), B.querySelector('a.mr-b')]).forEach(function (b) { if (b) OV.appendChild(lab(b)); }); if (rb) rb.remove();
    B.querySelectorAll(':scope>i').forEach(function (x) { x.remove(); }); re.forEach(function (b) { B.appendChild(b); }); B.insertAdjacentHTML('beforeend', '<i></i>');
    if (ar) { var AB = el('<button type="button" class="mr-b" title="' + e(T.li.ar) + '" aria-label="' + e(T.li.ar) + '">' + ic('folder', I18) + '</button>'); AB.onclick = function () { M.act(row, 'arch'); }; B.appendChild(AB); } [sn, del].forEach(function (b) { if (b) B.appendChild(b); });
    if (wb) { B.insertAdjacentHTML('beforeend', '<i></i>'); bar.forEach(function (b) { if ('to' in b.dataset || b.dataset.t === 'turn') { if (!lb) { B.appendChild(b); return; } b.classList.add('ms-lb'); if (!b.querySelector('span:not(.sr-only)')) b.insertAdjacentHTML('beforeend', '<span>' + e(b.getAttribute('aria-label') || b.title) + '</span>'); } B.appendChild(b); });
      B.insertAdjacentHTML('beforeend', '<i></i>'); [['fi', 'search', T.n.fi], ['pr', 'file', T.r2.pr]].forEach(function (x) { var b = el('<button type="button" class="mr-b" title="' + e(x[2]) + '" aria-label="' + e(x[2]) + '">' + ic(x[1], I18) + '</button>'); b.onclick = function () { M.rk(x[0]); }; B.appendChild(b); }); }
    OV.onclick = function (ev) { var b = ev.target.closest('button'); if (MO.matches(':popover-open')) MO.hidePopover(); var P = document.querySelector('.mt-p'); if (b && 'to' in b.dataset && P && P.matches(':popover-open')) { P.classList.add('bk'); P.querySelector('[data-bk]').focus(); var a = DB.getBoundingClientRect(); P.style.left = Math.max(8, Math.min(rtl ? a.left : a.right - P.offsetWidth, innerWidth - P.offsetWidth - 8)) + 'px'; P.style.top = Math.max(8, Math.min(a.bottom + 6, innerHeight - P.offsetHeight - 8)) + 'px'; } };
    MO.innerHTML = ''; MO.appendChild(OV);
    // الرد من النافذة نفسها
    var rp = I.querySelector('.mr-rp'), r0 = B.querySelector('[data-re="0"]'); function quick() { var b = rp.querySelector('button[data-re]'); if (b) b.click(); var t = rp.querySelector('textarea'); if (t) { t.scrollIntoView({ block: 'nearest' }); t.focus(); } return t; }
    if (p && rp && r0) r0.onclick = quick; if (carry && rp && carry.id === id) { var t0 = quick(); if (t0) { t0.value = carry.v; t0.dispatchEvent(new Event('input', { bubbles: true })); } } carry = null;
    FO.innerHTML = ''; re.forEach(function (b) { var c = el('<button type="button" class="' + (b.dataset.re === '0' ? 'btn-primary' : 'btn-ghost') + '">' + (b.dataset.re === '0' ? ic('undo', I18) : '') + '<span>' + e(b.getAttribute('aria-label')) + '</span></button>'); c.onclick = function () { b.click(); }; FO.appendChild(c); });
    // بقية المحادثة سطر واحد فوق الرسالة
    new MutationObserver(function (l, ob) { var th = I.querySelector('.mi-th'); if (!th) return; ob.disconnect(); var F = I.querySelector('.mb-from'), h = th.querySelector('h3'); if (!F || !h) return; var b = el('<button type="button" class="ms-th" aria-expanded="false">' + ic('chat', I18) + '<span>' + e(h.textContent) + '</span>' + ic('chevron-down', 'w-4 h-4') + '</button>'); h.replaceWith(b); th.classList.add('sh'); b.onclick = function () { var on = th.classList.toggle('sh'); b.setAttribute('aria-expanded', on ? 'false' : 'true'); }; F.before(th); }).observe(I, { childList: true, subtree: true });
    // بطاقة المرسل: في النافذة لوحة جانبية، وبجانب القائمة زر يفتحها
    if (m.me) return; var c = I.querySelector('.mi-side'), F0 = I.querySelector('.mb-from');
    if (!mod) { if (c && M.can()) { var ob = el('<button type="button" class="ms-cb">' + ic('user', 'w-4 h-4') + '<span>' + e(X.card) + '</span></button>'); ob.onclick = function () { PB.click(); }; F0.appendChild(ob); } return; }
    var og = I.querySelector('.mi-og'), cd = c && c.querySelector('.pc'); if (!cd) return; if (og) og.remove(); // شركة المرسل لها قسمها في اللوحة
    var ph = String(m.lead && m.lead.ph || m.v && m.v.c && m.v.c.p || m.sig && m.sig.phone || '').replace(/[^\d+]/g, ''), dg = ph.replace(/\D/g, '');
    cd.insertAdjacentHTML('beforeend', '<div class="ms-q">' + (dg.length > 6 ? '<a href="tel:' + e(ph) + '">' + ic('phone', I18) + '<span>' + e(X.call) + '</span></a><a href="https://wa.me/' + e(dg.replace(/^00/, '')) + '" target="_blank" rel="noopener noreferrer">' + ic('chat', I18) + '<span>' + e(X.wa) + '</span></a>' : '') + (T.crm ? '<button type="button" data-tk title="' + e(X.tkh) + '">' + ic('check', I18) + '<span>' + e(X.tk) + '</span></button>' : '') + '<button type="button" data-ap title="' + e(X.aph) + '">' + ic('calendar', I18) + '<span>' + e(X.ap) + '</span></button></div>');
    cd.querySelectorAll('[data-tk],[data-ap]').forEach(function (b) { b.onclick = function () { D.querySelector('[data-t=turn]').click(); var g = W.querySelector('.mi-tm [data-go=' + ('tk' in b.dataset ? 'task' : 'meet') + ']'); if (g) g.click(); }; });
  };
  D.addEventListener('close', function () { FO.innerHTML = ''; OV = null; MO.innerHTML = ''; });
  setTimeout(function () { M.nav(M.fv(), Q.elements.fo.value, M.last()); }, 0);
})();
