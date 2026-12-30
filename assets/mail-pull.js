/* السحب من البريد: القائمة، وبدء السحب، والمراجعة. يُحمَّل عند أول ضغطة على الزر فقط */
(function () {
  var M = window.MI, W = M.W, T = M.T, e = M.e, ic = M.ic, BT = W.querySelector('[data-pull]'), I = 'w-[18px] h-[18px]', rtl = document.documentElement.dir === 'rtl', X = null, L = null, tm = null, D = null, C = null, was = {};
  function el(h) { var d = document.createElement('div'); d.innerHTML = h; return d.firstElementChild; }
  function f(s) { var a = [].slice.call(arguments, 1), i = 0; return s.replace(/%(?:(\d)\$)?s/g, function (m, n) { return a[n ? n - 1 : i++]; }); }
  function load() { return M.get({ ajax: 'pulls', w: X ? '' : 1 }).then(function (j) { if (j.w) X = j.w; L = j.l; badge(); return L; }); }
  function running() { return (L || []).filter(function (r) { return r.s === 'run' && r.me; }); }
  // ---- الزر: نسبة التقدم أثناء السحب، وعدد من ينتظر المراجعة بعده
  function badge() {
    var r = running(), n = L.reduce(function (s, x) { return s + (x.s === 'done' ? x.n : 0); }, 0), b = BT.querySelector('b'); BT.classList.toggle('run', !!r.length); BT.style.setProperty('--p', r.length ? r[0].p + '%' : '0%'); b.hidden = !r.length && !n; b.textContent = r.length ? r[0].p + '%' : n > 999 ? '999+' : n;
    L.forEach(function (x) { if (was[x.id] === 'run' && x.s !== 'run' && x.me) M.say(x.s === 'err' ? x.e : x.n ? f(X.dn, x.n) : X.dn0, x.s === 'err' ? 'error' : undefined); was[x.id] = x.s; });
    r.forEach(function (x) { if (x.idle) go(x.id); }); clearTimeout(tm); if (r.length) tm = setTimeout(tick, document.hidden ? 15000 : 3000);
  }
  function tick() { load().then(function () { if (D && D.open && !C) list(); if (P.matches(':popover-open')) menu(); }).catch(function () { clearTimeout(tm); tm = setTimeout(tick, 15000); }); }
  var kicked = {}; function go(id) { if (kicked[id] && Date.now() - kicked[id] < 25000) return; kicked[id] = Date.now(); M.post({ action: 'pull_go', id: id }).then(function (j) { kicked[id] = 0; if (j && j.more) go(id); }, function () { kicked[id] = 0; }); }
  // ---- القائمة
  var P = el('<div class="mi-vw plp" popover="auto" role="menu"></div>'); W.appendChild(P); P.addEventListener('toggle', function (ev) { BT.setAttribute('aria-expanded', ev.newState === 'open' ? 'true' : 'false'); });
  function menu() {
    var n = L.reduce(function (s, x) { return s + (x.s === 'done' ? x.n : 0); }, 0); P.setAttribute('aria-label', T.pl.t);
    P.innerHTML = T.pl.k.map(function (k) { var r = L.filter(function (x) { return x.k === k && x.s === 'run'; })[0]; return '<button type="button" role="menuitem" data-k="' + k + '"><i>' + ic(k === 'v' ? 'building' : 'target', I) + '</i><span><b>' + e(X.k[k]) + '</b><small>' + e(r ? X.run + ' ' + r.p + '%' : X.kd[k]) + '</small></span></button>'; }).join('') + '<hr><button type="button" role="menuitem" data-rv><i>' + ic('check', I) + '</i><span><b>' + e(X.rv) + '</b><small>' + e(X.rvd) + '</small></span>' + (n ? '<em>' + n + '</em>' : '') + '</button>';
  }
  function pop() { menu(); P.showPopover(); var a = BT.getBoundingClientRect(); P.style.left = Math.max(8, Math.min(rtl ? a.right - P.offsetWidth : a.left, innerWidth - P.offsetWidth - 8)) + 'px'; P.style.top = Math.min(a.bottom + 6, innerHeight - P.offsetHeight - 8) + 'px'; P.querySelector('button').focus(); }
  P.onkeydown = function (ev) { if (ev.key !== 'ArrowDown' && ev.key !== 'ArrowUp') return; ev.preventDefault(); var l = [].slice.call(P.querySelectorAll('button')), n = l.indexOf(document.activeElement) + (ev.key === 'ArrowDown' ? 1 : -1); l[(n + l.length) % l.length].focus(); };
  P.onclick = function (ev) { var b = ev.target.closest('button'); if (!b) return; P.hidePopover(); if ('rv' in b.dataset) return review(); var r = L.filter(function (x) { return x.k === b.dataset.k && x.s === 'run'; })[0]; if (r) return review(); ask(b.dataset.k); };
  M.pull = function () { if (P.matches(':popover-open')) return P.hidePopover(); BT.setAttribute('aria-busy', 'true'); load().then(pop).catch(function (x) { M.say(x.message, 'error'); }).then(function () { BT.removeAttribute('aria-busy'); }); };
  // ---- البدء
  function ask(k) {
    var sh = W.dataset.box.charAt(0) === 's', done = L.some(function (r) { return r.k === k && r.s === 'done' && r.b === T.pl.em; }), ps = Object.keys(X.ps).filter(function (p) { return p !== 'new' || done; }).sort(function (a, b) { return a === 'new' ? -1 : b === 'new' ? 1 : a - b; }), def = done ? 'new' : '12';
    var S = el('<dialog class="mi-dlg pls" aria-labelledby="pls-h"><form method="dialog" data-no-ajax><header><h2 id="pls-h">' + e(f(X.sh, X.k[k])) + '</h2></header><div><p>' + e(f(X.sp, T.pl.em)) + '</p><fieldset><legend>' + e(X.per) + '</legend>' + ps.map(function (p) { return '<label><input type="radio" name="per" value="' + p + '"' + (p === def ? ' checked' : '') + '><span>' + e(X.ps[p]) + '</span></label>'; }).join('') + '</fieldset>' + (sh ? '<p class="mi-mu">' + e(X.shs) + '</p>' : '<label class="pls-s"><input type="checkbox" name="sh"><span><b>' + e(X.shr) + '</b><small>' + e(X.shp) + '</small></span></label><div class="pls-c"><span><b>' + e(X.ct) + '</b><small>' + e(X.ctd) + '</small></span><button type="button" class="btn-ghost" data-ct>' + e(T.pl.con ? X.cto : X.cta) + '</button></div>') + '<p class="pls-p">' + ic('lock', 'w-4 h-4') + '<span>' + e(X.pr) + '</span></p><p class="mi-er" role="alert" hidden></p></div><footer><button type="button" class="btn-ghost" data-c>' + e(X.ca) + '</button><button type="submit" class="btn-primary">' + e(X.go) + '</button></footer></form></dialog>');
    W.appendChild(S); S.showModal(); S.addEventListener('close', function () { S.remove(); BT.focus(); }); S.querySelector('[data-c]').onclick = function () { S.close(); };
    var ct = S.querySelector('[data-ct]'); if (ct) ct.onclick = function () { var er = S.querySelector('.mi-er'), on = !T.pl.con; ct.disabled = true; er.hidden = true;
      M.post({ action: 'pull_con', box: W.dataset.box, on: on ? '1' : '' }).then(function (j) { if (!j.ok) throw new Error(j.error || T.err); if (j.url) { location.href = j.url; return; } T.pl.con = j.on; ct.disabled = false; ct.textContent = j.on ? X.cto : X.cta; }).catch(function (x) { ct.disabled = false; er.textContent = x.message; er.hidden = false; }); };
    S.querySelector('form').onsubmit = function (ev) {
      ev.preventDefault(); var F = this, b = F.querySelector('[type=submit]'), er = S.querySelector('.mi-er'); b.disabled = true; er.hidden = true;
      M.post({ action: 'pull', box: W.dataset.box, kind: k, per: F.elements.per.value, shared: F.elements.sh && F.elements.sh.checked ? '1' : '' }).then(function (j) { if (!j.ok) throw new Error(j.error || T.err); go(j.id); S.close(); M.say(X.st); was[j.id] = 'run'; setTimeout(tick, 1200); }).catch(function (x) { b.disabled = false; er.textContent = x.message; er.hidden = false; });
    };
  }
  // ---- المراجعة
  function make() {
    D = el('<dialog class="mi-dlg plr" aria-labelledby="plr-h"><header><button type="button" class="mr-b" data-bk hidden aria-label="' + e(X.bk) + '" title="' + e(X.bk) + '">' + ic(rtl ? 'chevron-right' : 'chevron-left', 'w-5 h-5') + '</button><h2 id="plr-h"></h2><button type="button" class="mr-b" data-x aria-label="' + e(X.cl) + '" title="' + e(X.cl) + '">' + ic('x', I) + '</button></header><div class="plr-t"></div><div class="plr-b" tabindex="-1"></div><footer hidden></footer></dialog>');
    W.appendChild(D); D.addEventListener('close', function () { C = null; load().catch(function () {}); }); D.addEventListener('cancel', function (ev) { if (busy) ev.preventDefault(); }); D.addEventListener('click', click); D.addEventListener('change', change); var qt; D.addEventListener('input', function (ev) { if (ev.target.name === 'q') { clearTimeout(qt); qt = setTimeout(function () { if (C) { C.q = ev.target.value.trim(); page(true); } }, 300); } });
  }
  function g(s) { return D.querySelector(s); }
  function review() { if (!D) make(); C = null; D.showModal(); var w = L.filter(function (r) { return r.s === 'done' && r.n; }); if (w.length === 1 && !running().length) return open(w[0]); list(); }
  function list() {
    C = null; g('h2').textContent = X.rv; g('[data-bk]').hidden = true; g('.plr-t').innerHTML = ''; g('footer').hidden = true; var B = g('.plr-b'), fo = B.contains(document.activeElement) && document.activeElement.dataset.o;
    B.innerHTML = L.length ? '<ul class="plr-l">' + L.map(function (r) {
      var s = r.s === 'run' ? '<span class="plr-g" role="progressbar" aria-label="' + e(X.run) + '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + r.p + '"><i style="width:' + r.p + '%"></i></span><small>' + e((r.ph === 1 ? X.sig : X.run + ' ' + r.p + '%') + ' · ' + f(X.seen, r.seen) + (r.e ? ' · ' + r.e : '')) + '</small>' : r.s === 'err' ? '<small class="bad">' + e(r.e) + '</small>' : '<small>' + e([r.n ? f(X.tn, r.n) : X.t0, r.ad ? f(X.ta, r.ad) : '', r.had ? f(X.th, r.had) : ''].filter(Boolean).join(' · ')) + '</small>';
      return '<li><button type="button" class="plr-r" data-o="' + r.id + '"' + (r.s === 'done' && r.n ? '' : ' disabled') + '><i>' + ic(r.k === 'v' ? 'building' : 'target', I) + '</i><span><b>' + e(f(X.rs, X.k[r.k])) + '</b><small><bdi dir="ltr">' + e(r.b) + '</bdi> · ' + e(r.at) + (r.me ? '' : ' · ' + e(f(X.by, r.by))) + '</small>' + s + '</span>' + (r.s === 'done' && r.n ? '<em>' + r.n + '</em>' : '') + '</button>' + (r.s === 'err' && r.me ? '<button type="button" class="btn-ghost" data-re="' + r.id + '">' + e(X.re) + '</button>' : '') + (r.me || T.pl.mg ? '<button type="button" class="mr-b" data-del="' + r.id + '" title="' + e(r.s === 'run' ? X.stp : X.del) + '" aria-label="' + e(r.s === 'run' ? X.stp : X.del) + '">' + ic(r.s === 'run' ? 'x' : 'trash', I) + '</button>' : '') + '</li>';
    }).join('') + '</ul>' : '<div class="sm-0"><i>' + ic('users', 'w-6 h-6') + '</i><b>' + e(X.r0) + '</b><p>' + e(X.r1) + '</p></div>';
    if (fo) { var z = B.querySelector('[data-o="' + fo + '"]'); if (z) z.focus(); }
  }
  function open(r) {
    C = { r: r, q: '', off: 0, co: [], sel: null, all: {}, more: false, seq: 0 }; g('h2').textContent = f(X.rs, X.k[r.k]); g('[data-bk]').hidden = false;
    g('.plr-t').innerHTML = '<label class="plr-q">' + ic('search', I) + '<input type="search" class="input" name="q" maxlength="80" dir="auto" autocomplete="off" placeholder="' + e(X.q) + '" aria-label="' + e(X.q) + '"></label><div class="tg-g" role="group"><button type="button" data-s="sg">' + e(X.sg) + '</button><button type="button" data-s="all">' + e(X.all) + '</button><button type="button" data-s="no">' + e(X.no) + '</button></div><p>' + e(X.sgp) + '</p>';
    var F = g('footer'); F.hidden = false; F.innerHTML = '<b role="status"></b><p class="mi-er" role="alert" hidden></p><button type="button" class="btn-ghost" data-hide>' + e(X.hd) + '</button><button type="button" class="btn-primary" data-add>' + e(X.add) + '</button>'; page(true);
  }
  function page(first) {
    var k = C, s = ++k.seq; if (first) { k.off = 0; g('.plr-b').innerHTML = '<div class="plr-k" aria-busy="true">' + '<i></i>'.repeat(5) + '</div>'; }
    return M.get({ ajax: 'pull', id: k.r.id, q: k.q, off: k.off }).then(function (j) {
      if (C !== k || s !== k.seq) return; if (j.all) { if (!k.q) { k.all = {}; j.all.forEach(function (a) { k.all[a[0]] = a; }); } if (!k.sel) { k.sel = new Set(); j.all.forEach(function (a) { if (a[2]) k.sel.add(a[0]); }); } k.vis = j.all.map(function (a) { return a[0]; }); }
      k.co = first ? j.l : k.co.concat(j.l); k.more = j.more; k.off += j.l.length; draw(first ? null : j.l);
    }).catch(function (x) { if (C === k) g('.plr-b').innerHTML = '<p class="mi-er" role="alert">' + e(x.message) + '</p>'; });
  }
  function vt(p, k) { var n = p.x.v && p.x.v[k]; return n ? ' title="' + e(f(X.vt, n)) + '"' : ''; }
  // البيانات الإضافية: روابط تعمل بضغطة، والباقي بأسمائه
  function more(x) {
    var o = []; if (x.alt) o.push('<bdi>' + e(x.alt) + '</bdi>'); if (x.li) o.push('<a href="' + e(x.li) + '" target="_blank" rel="noopener noreferrer">LinkedIn</a>'); if (x.wa) o.push('<a href="https://wa.me/' + x.wa.replace(/\D/g, '') + '" target="_blank" rel="noopener noreferrer">' + e(X.xl.wa) + '</a>');
    ['off', 'ext', 'fax'].forEach(function (k) { if (x[k]) o.push('<span>' + e(X.xl[k]) + ' <bdi dir="ltr">' + e(x[k]) + '</bdi></span>'); }); if (x.web) o.push('<bdi dir="ltr">' + e(x.web) + '</bdi>'); if (x.addr || x.city) o.push('<bdi>' + e(x.addr || x.city) + '</bdi>'); if (x.im) o.push('<span class="im">' + e(X.im) + '</span>'); if (x.new) o.push('<span>' + e(f(X.nw, x.new)) + '</span>');
    return o.length ? '<span class="x">' + o.join('') + '</span>' : '';
  }
  function per(p) {
    var a = [p.c[1] ? f(X.ou, p.c[1]) : '', p.c[0] ? f(X.in, p.c[0]) : '', p.c[2] ? f(X.cc, p.c[2]) : ''].filter(Boolean).join(' · ');
    return '<label class="plr-p"><input type="checkbox" data-i="' + p.i + '"' + (C.sel.has(p.i) ? ' checked' : '') + '><i class="mi-av" data-c="' + M.tone(p.e) + '" aria-hidden="true">' + e(M.ini(p.n || p.e)) + '</i><span class="a"><b><bdi>' + e(p.n || p.e) + '</bdi></b><bdi dir="ltr">' + e(p.e) + '</bdi></span><span class="b"><span>' + (p.t ? '<bdi' + vt(p, 'title') + '>' + e(p.t) + '</bdi>' : '') + (p.x.dept ? '<small><bdi>' + e(p.x.dept) + '</bdi></small>' : '') + '</span>' + (p.p ? '<bdi dir="ltr"' + vt(p, 'mob') + '>' + e(p.p) + '</bdi>' : '') + '</span><span class="c">' + (p.x.left ? '<u class="bad">' + e(X.lf) + '</u>' : p.x.via ? '<u class="vi">' + e(f(X.via[p.x.via] || X.via.txt, p.x.old || p.x.by || '')) + '</u>' : '') + (p.g ? '<u>' + e(X.gn) + '</u>' : !p.s && p.c[0] === 1 && !p.c[1] ? '<u>' + e(X.on) + '</u>' : '') + '<small>' + e(a) + '</small>' + (a ? '<small>' + e(f(X.l, p.d)) + '</small>' : '') + '</span>' + more(p.x) + (p.du ? '<u class="du">' + e(f(X.du, p.du)) + '</u>' : '') + '</label>';
  }
  function card(c) { return '<section class="plr-c" data-c="' + c.i + '"><header><label><input type="checkbox" data-ca="' + c.i + '" aria-label="' + e(f(X.ck, c.n)) + '"><b><bdi>' + e(c.n) + '</bdi></b></label><small>' + e(f(X.cn, c.c)) + '</small>' + (c.rg.cr || c.rg.vat ? '<span class="rg">' + ['cr', 'vat'].filter(function (k) { return c.rg[k]; }).map(function (k) { return e(X[k]) + ' <bdi dir="ltr">' + e(c.rg[k]) + '</bdi>'; }).join(' · ') + (c.rg.ok ? ' <button type="button" data-rg="' + c.i + '">' + e(X.rs2) + '</button>' : '') + '</span>' : '') + '<a href="' + e(c.u) + '" target="_blank" rel="noopener">' + e(X.co) + '</a></header><div>' + c.p.map(per).join('') + '</div>' + (c.p.length < c.c ? '<button type="button" class="plr-m" data-mo="' + c.i + '">' + e(X.mo) + ' (' + (c.c - c.p.length) + ')</button>' : '') + '</section>'; }
  function draw(add) {
    var B = g('.plr-b'), m = B.querySelector('[data-pg]'); if (m) m.remove(); if (!C.co.length) B.innerHTML = '<div class="sm-0"><i>' + ic(C.q ? 'search' : 'check', 'w-6 h-6') + '</i><b>' + e(C.q ? X.x : X.fin) + '</b></div>'; else if (add) B.insertAdjacentHTML('beforeend', add.map(card).join('')); else { B.innerHTML = C.co.map(card).join(''); B.scrollTop = 0; }
    if (C.more) { m = el('<button type="button" class="btn-ghost" data-pg>' + e(X.pg) + '</button>'); B.appendChild(m); IO.observe(m); } marks();
  }
  var IO = new IntersectionObserver(function (l) { if (l.some(function (x) { return x.isIntersecting; }) && C && C.more && !busy) { IO.disconnect(); page(); } }); // الصفحة التالية قبل الوصول إلى آخر القائمة
  function marks() {
    var by = {}; C.vis.forEach(function (i) { var a = C.all[i], z; if (!a) return; z = by[a[1]] = by[a[1]] || [0, 0]; z[0]++; if (C.sel.has(a[0])) z[1]++; });
    D.querySelectorAll('[data-ca]').forEach(function (x) { var z = by[x.dataset.ca] || [0, 0]; x.checked = z[0] > 0 && z[0] === z[1]; x.indeterminate = z[1] > 0 && z[1] < z[0]; }); D.querySelectorAll('[data-i]').forEach(function (x) { x.checked = C.sel.has(+x.dataset.i); });
    var n = C.sel.size, t = Object.keys(C.all).length; g('footer b').textContent = f(X.sel, n, t); g('[data-add]').disabled = g('[data-hide]').disabled = !n || busy; g('footer').hidden = !t;
  }
  function change(ev) { var d = ev.target.dataset, on = ev.target.checked; if (d.i) { if (on) C.sel.add(+d.i); else C.sel.delete(+d.i); marks(); } else if (d.ca) { C.vis.forEach(function (i) { if (C.all[i] && C.all[i][1] === +d.ca) { if (on) C.sel.add(i); else C.sel.delete(i); } }); marks(); } }
  var busy = false;
  // على دفعات: كل دفعة تُحفظ وحدها، فانقطاع واحد لا يضيع ما سبقه
  function batch(act, each, end) {
    var k = C, l = Array.from(k.sel), t = l.length, i = 0, S = { n: 0, had: 0, gone: 0 }, b = g('footer b'), er = g('footer .mi-er'); busy = true; er.hidden = true; marks();
    (function step() {
      if (i >= t) return fin(); b.textContent = f(X.ad1, i, t); var c = l.slice(i, i + 40);
      M.post({ action: act, id: k.r.id, ids: JSON.stringify(c) }).then(function (j) { if (!j.ok) throw new Error(j.error || T.err); i += c.length; ['n', 'had', 'gone'].forEach(function (z) { S[z] += j[z] || 0; }); c.forEach(function (x) { k.sel.delete(x); delete k.all[x]; }); step(); }).catch(function (x) { fin(x.message); });
    })();
    function fin(m) { busy = false; if (S.n + S.had + S.gone) M.say(end(S)); if (C !== k) return; if (m) { er.textContent = m; er.hidden = false; } page(true); }
  }
  function click(ev) {
    var b = ev.target.closest('button'); if (!b || busy) return; var d = b.dataset;
    if ('x' in d) D.close(); else if ('bk' in d) load().then(list, list); else if (d.o) open(L.filter(function (r) { return r.id === +d.o; })[0]);
    else if (d.s) { (C.vis || []).forEach(function (i) { var a = C.all[i]; if (!a) return; if (d.s === 'all' || (d.s === 'sg' && a[2])) C.sel.add(i); else C.sel.delete(i); }); marks(); }
    else if (d.rg) { b.disabled = true; M.post({ action: 'pull_reg', id: C.r.id, co: d.rg }).then(function (j) { if (!j.ok) throw new Error(j.error); M.say(X.rok); b.remove(); }).catch(function (x) { b.disabled = false; M.say(x.message, 'error'); }); }
    else if (d.mo) { var c = C.co.filter(function (x) { return x.i === +d.mo; })[0]; b.disabled = true; M.get({ ajax: 'pull', id: C.r.id, q: C.q, co: c.i, off: c.p.length }).then(function (j) { c.p = c.p.concat(j.p); if (!j.p.length) c.c = c.p.length; b.closest('section').outerHTML = card(c); marks(); }).catch(function (x) { b.disabled = false; M.say(x.message, 'error'); }); }
    else if ('pg' in d) page(); else if ('add' in d) batch('pull_add', 40, function (s) { return [f(X.okn, s.n), s.had ? f(X.okh, s.had) : '', s.gone ? f(X.okg, s.gone) : ''].filter(Boolean).join(' · '); });
    else if ('hide' in d) window.fxAsk(f(X.hq, C.sel.size), { ok: X.ho, danger: true }).then(function (y) { if (y) batch('pull_hide', 40, function (s) { return f(X.hk, s.n); }); });
    else if (d.re) M.post({ action: 'pull_end', id: d.re, op: 'go' }).then(function (j) { if (!j.ok) return M.say(j.error, 'error'); kicked[d.re] = 0; tick(); });
    else if (d.del) { var r = L.filter(function (x) { return x.id === +d.del; })[0]; window.fxAsk(r.s === 'run' ? X.stq : X.delq, { ok: r.s === 'run' ? X.stp : X.del, danger: true }).then(function (y) { if (y) M.post({ action: 'pull_end', id: r.id, op: 'del' }).then(function (j) { if (!j.ok) return M.say(j.error, 'error'); delete was[r.id]; load().then(list); }); }); }
  }
  if (T.pl.run) load().catch(function () {});
})();
