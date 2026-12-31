/* السحب من البريد: القائمة، وبدء السحب، والمراجعة. يُحمَّل عند أول ضغطة على الزر فقط */
(function () {
  var M = window.MI, W = M.W, T = M.T, e = M.e, ic = M.ic, BT = W.querySelector('[data-pull]'), I = 'w-[18px] h-[18px]', rtl = document.documentElement.dir === 'rtl', X = null, L = null, tm = null, D = null, C = null, was = {};
  function el(h) { var d = document.createElement('div'); d.innerHTML = h; return d.firstElementChild; }
  function f(s) { var a = [].slice.call(arguments, 1), i = 0; return s.replace(/%(?:(\d)\$)?s/g, function (m, n) { return a[n ? n - 1 : i++]; }); }
  function load() { return M.get({ ajax: 'pulls', w: X ? '' : 1 }).then(function (j) { if (j.w) X = j.w; L = j.l; badge(); return L; }); }
  // القراءة بطلب POST: نص البحث لا يظهر في الرابط ولا في سجلات الخادم
  function see(p) { p.action = 'pull_see'; return M.post(p).then(function (j) { if (!j.ok) throw new Error(j.error || T.err); return j; }); }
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
      return '<li><button type="button" class="plr-r" data-o="' + r.id + '"' + (r.s === 'done' ? '' : ' disabled') + '><i>' + ic(r.k === 'v' ? 'building' : 'target', I) + '</i><span><b>' + e(f(X.rs, X.k[r.k])) + '</b><small><bdi dir="ltr">' + e(r.b) + '</bdi> · ' + e(r.at) + (r.me ? '' : ' · ' + e(f(X.by, r.by))) + '</small>' + s + '</span>' + (r.s === 'done' && r.n ? '<em>' + r.n + '</em>' : '') + '</button>' + (r.s === 'err' && r.me ? '<button type="button" class="btn-ghost" data-re="' + r.id + '">' + e(X.re) + '</button>' : '') + (r.me || T.pl.mg ? '<button type="button" class="mr-b" data-del="' + r.id + '" title="' + e(r.s === 'run' ? X.stp : X.del) + '" aria-label="' + e(r.s === 'run' ? X.stp : X.del) + '">' + ic(r.s === 'run' ? 'x' : 'trash', I) + '</button>' : '') + '</li>';
    }).join('') + '</ul>' : '<div class="sm-0"><i>' + ic('users', 'w-6 h-6') + '</i><b>' + e(X.r0) + '</b><p>' + e(X.r1) + '</p></div>';
    if (fo) { var z = B.querySelector('[data-o="' + fo + '"]'); if (z) z.focus(); }
  }
  function open(r) {
    C = { r: r, q: '', off: 0, co: [], done: {}, reg: 0, sel: null, all: {}, more: false, seq: 0 }; g('h2').textContent = f(X.rs, X.k[r.k]); g('[data-bk]').hidden = false;
    g('.plr-t').innerHTML = (r.k === 'v' ? '<div class="tg-g plr-v" role="group"><button type="button" data-v="0" aria-pressed="true">' + e(X.tw) + '</button><button type="button" data-v="1" aria-pressed="false">' + e(X.tr) + '</button></div>' : '') + '<label class="plr-q">' + ic('search', I) + '<input type="search" class="input" name="q" maxlength="80" dir="auto" autocomplete="off" placeholder="' + e(X.q) + '" aria-label="' + e(X.q) + '"></label><div class="tg-g plr-s" role="group"><button type="button" data-s="sg">' + e(X.sg) + '</button><button type="button" data-s="all">' + e(X.all) + '</button><button type="button" data-s="no">' + e(X.no) + '</button></div><p data-hp>' + e(X.sgp) + '</p>';
    var F = g('footer'); F.hidden = false; F.innerHTML = '<b role="status"></b><p class="mi-er" role="alert" hidden></p><button type="button" class="btn-ghost" data-hide>' + e(X.hd) + '</button><button type="button" class="btn-primary" data-add>' + e(X.add) + '</button>'; page(true);
  }
  function page(first) {
    var k = C, s = ++k.seq; if (first) { k.off = 0; g('.plr-b').innerHTML = '<div class="plr-k" aria-busy="true">' + '<i></i>'.repeat(5) + '</div>'; }
    return see({ id: k.r.id, q: k.q, off: k.reg ? k.off : 0, at: first || k.reg ? '' : k.at || '', reg: k.reg || '' }).then(function (j) {
      if (C !== k || s !== k.seq) return; if (j.all) { if (!k.q) { k.all = {}; j.all.forEach(function (a) { k.all[a[0]] = a; }); } if (!k.sel) { k.sel = new Set(); j.all.forEach(function (a) { if (a[2]) k.sel.add(a[0]); }); } k.vis = j.all.map(function (a) { return a[0]; }); }
      k.co = first ? j.l : k.co.concat(j.l); k.more = j.more; k.off += j.l.length; k.at = j.at; if (!k.reg && j.hid) k.hid = j.hid; if (!k.reg) j.l.forEach(function (c) { var h = k.hid.filter(function (x) { return x.i === c.i; })[0]; c.h = h ? h.h : 0; }); draw(first ? null : j.l);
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
    var z = C.done[p.i]; return '<div class="plr-w' + (z ? ' ok' : '') + '" data-w="' + p.i + '"><label class="plr-p"><input type="checkbox" data-i="' + p.i + '"' + (C.sel.has(p.i) ? ' checked' : '') + (z ? ' disabled' : '') + '><i class="mi-av" data-c="' + M.tone(p.e) + '" aria-hidden="true">' + e(M.ini(p.n || p.e)) + '</i><span class="a"><b><bdi>' + e(p.n || p.e) + '</bdi></b><bdi dir="ltr">' + e(p.e) + '</bdi></span><span class="b"><span>' + (p.t ? '<bdi' + vt(p, 'title') + '>' + e(p.t) + '</bdi>' : '') + (p.x.dept ? '<small><bdi>' + e(p.x.dept) + '</bdi></small>' : '') + '</span>' + (p.p ? '<bdi dir="ltr"' + vt(p, 'mob') + '>' + e(p.p) + '</bdi>' : '') + '</span><span class="c">' + (p.x.left ? '<u class="bad">' + e(X.lf) + '</u>' : p.x.via ? '<u class="vi">' + e(f(X.via[p.x.via] || X.via.txt, p.x.old || p.x.by || '')) + '</u>' : '') + (p.g ? '<u>' + e(X.gn) + '</u>' : !p.s && p.c[0] === 1 && !p.c[1] ? '<u>' + e(X.on) + '</u>' : '') + '<small>' + e(a) + '</small>' + (a ? '<small>' + e(f(X.l, p.d)) + '</small>' : '') + '</span>' + more(p.x) + (p.du ? '<u class="du">' + e(f(X.du, p.du)) + '</u>' : '') + '</label><span class="plr-1" data-nm="' + e(p.n || p.e) + '">' + one(p.i, p.n || p.e) + '</span></div>';
  }
  // زر الشخص الواحد: إضافة، ثم إزالة بعد إضافته
  function one(i, nm) {
    var z = C.done[i]; if (!z) return '<button type="button" class="hd" data-h1="' + i + '" aria-label="' + e(f(X.h1, nm)) + '">' + e(X.ho) + '</button>' + '<button type="button" data-a1="' + i + '" aria-label="' + e(X.a1 + ' ' + nm) + '">' + ic('plus', 'w-4 h-4') + e(X.a1) + '</button>';
    return '<em>' + ic(z.gone ? 'x' : 'check', 'w-4 h-4') + e(z.gone ? X.gn1 : z.had ? X.hd1 : X.ad) + '</em>' + (z.rm ? '<button type="button" class="rm" data-r1="' + i + '" aria-label="' + e(f(X.rm2, nm)) + '">' + e(X.rm) + '</button>' : '');
  }
  function put(k, i, foc) { if (C !== k) return; var w = D.querySelector('[data-w="' + i + '"]'); if (w) { var s = w.querySelector('.plr-1'), z = k.done[i]; w.classList.toggle('ok', !!z); w.querySelector('input').disabled = !!z; s.innerHTML = one(i, s.dataset.nm); if (foc) (s.querySelector('button') || g('.plr-b')).focus(); } marks(); }
  // بالدور: ضغطات متتالية على أشخاص مختلفين لا تتزاحم
  var Q = Promise.resolve();
  function act(b, d, ok) { b.disabled = true; b.setAttribute('aria-busy', 'true'); Q = Q.then(function () { return M.post(d).then(function (j) { if (!j.ok) throw new Error(j.error || T.err); ok(j); }).catch(function (x) { b.disabled = false; b.removeAttribute('aria-busy'); M.say(x.message, 'error'); }); }); }
  function mark(k, i, a, z) { z = z || [3, 0]; delete k.all[i]; k.done[i] = { a: a, had: z[0] === 2, gone: z[0] === 3, rm: z[1] }; }
  function add1(b, i) { var k = C, a = k.all[i]; k.sel.delete(i); marks(); act(b, { action: 'pull_add', id: k.r.id, ids: '[' + i + ']' }, function (j) { mark(k, i, a, j.by[i]); put(k, i, document.activeElement === b || document.activeElement === document.body); }); }
  function rm1(b, i) { var k = C, z = k.done[i], go = function () { act(b, { action: 'pull_rm', id: k.r.id, row: i }, function () { delete k.done[i]; if (z.a) k.all[i] = z.a; put(k, i, true); M.say(X.rmk); }); }; if (!z.had) return go(); window.fxAsk(f(X.rmq, b.parentNode.dataset.nm), { ok: X.rm, danger: true }).then(function (y) { if (y) go(); }); }
  // الإخفاء: يبقى الشخص تحت شركته في قسم المخفيين، ويعود بضغطة
  function co(i) { return C.co.concat(C.ho || []).filter(function (c) { return c.i === i; })[0]; }
  function redo(c, hid) { var s = D.querySelector('.plr-c[data-c="' + c.i + '"]'), n; if (!s) return; n = el(pcard(c)); s.replaceWith(n); marks(); if (hid && c.h) hidden(n.querySelector('[data-hs]'), c.i); }
  function isOpen(c) { var b = D.querySelector('[data-hs="' + c.i + '"]'); return !!b && b.getAttribute('aria-expanded') === 'true'; }
  function hide1(b, i) { var k = C, a = k.all[i]; k.sel.delete(i); marks(); act(b, { action: 'pull_hide', id: k.r.id, ids: '[' + i + ']' }, function () { delete k.all[i]; if (C !== k || k.reg) return; var c = co(a[1]); if (!c) return; var w = isOpen(c), at = c.p.findIndex(function (p) { return p.i === i; }); c.p = c.p.filter(function (p) { return p.i !== i; }); c.c--; c.h = (c.h || 0) + 1; redo(c, w); var n = D.querySelectorAll('.plr-c[data-c="' + c.i + '"] .plr-w'); ((n[at] || n[at - 1] || D).querySelector('button') || g('.plr-b')).focus(); }); }
  function hrow(p) { var nm = p.n || p.e; return '<div class="plr-w" data-hw="' + p.i + '"><div class="plr-p rg1"><i class="mi-av" data-c="' + M.tone(p.e) + '" aria-hidden="true">' + e(M.ini(nm)) + '</i><span class="a"><b><bdi>' + e(nm) + '</bdi></b><bdi dir="ltr">' + e(p.e) + '</bdi></span><span class="b">' + (p.t ? '<span><bdi>' + e(p.t) + '</bdi></span>' : '') + (p.p ? '<bdi dir="ltr">' + e(p.p) + '</bdi>' : '') + '</span></div><span class="plr-1"><button type="button" data-sw="' + p.i + '" aria-label="' + e(f(X.sw2, nm)) + '">' + e(X.sw) + '</button></span></div>'; }
  function hidden(b, i, more) { var k = C, x = b.closest('.plr-h').querySelector('div'), on = b.getAttribute('aria-expanded') === 'true'; if (!more) { b.setAttribute('aria-expanded', String(!on)); x.hidden = on; if (on) return; x.innerHTML = ''; } b.setAttribute('aria-busy', 'true');
    see({ id: k.r.id, q: k.q, co: i, hid: 1, off: x.querySelectorAll('[data-hw]').length }).then(function (j) { if (C !== k) return; if (more) more.remove(); var c = co(i); x.insertAdjacentHTML('beforeend', j.p.map(hrow).join('')); var n = x.querySelectorAll('[data-hw]').length; if (j.p.length && c.h > n) x.insertAdjacentHTML('beforeend', '<button type="button" class="plr-m" data-hm="' + i + '">' + e(X.mo) + ' (' + (c.h - n) + ')</button>'); if (!more && n > 1 && n <= 40) x.insertAdjacentHTML('afterbegin', '<button type="button" class="plr-m" data-swa="' + i + '">' + e(X.swa) + '</button>'); }).catch(function (z) { M.say(z.message, 'error'); }).then(function () { b.removeAttribute('aria-busy'); }); }
  function show(b, i, ids) { var k = C; act(b, { action: 'pull_show', id: k.r.id, ids: JSON.stringify(ids) }, function (j) { if (C !== k || k.reg) return; var c = co(i), w; if (!c) return; w = ids.length < c.h; j.p.forEach(function (p) { p.rs = 1; k.all[p.i] = [p.i, i, 0]; if (k.vis.indexOf(p.i) < 0) k.vis.push(p.i); delete k.done[p.i]; }); var had = c.p; c.p = j.p.concat(c.p.filter(function (p) { return !j.p.some(function (z) { return z.i === p.i; }); })); c.c += c.p.length - had.length; c.h = Math.max(0, c.h - j.p.length); redo(c, w); var n = j.p[0] && D.querySelector('[data-w="' + j.p[0].i + '"] [data-a1]'); (n || g('.plr-b')).focus(); }); }
  // المسجّلون في الموردين: قائمة للإزالة فقط
  function rper(c, p) { var nm = p.n || p.e || p.p; return '<div class="plr-w" data-cw="' + p.i + '"><div class="plr-p rg1"><i class="mi-av" data-c="' + M.tone(p.e || nm) + '" aria-hidden="true">' + e(M.ini(nm)) + '</i><span class="a"><b><bdi>' + e(nm) + '</bdi></b>' + (p.e ? '<bdi dir="ltr">' + e(p.e) + '</bdi>' : '') + '</span><span class="b">' + (p.t ? '<span><bdi>' + e(p.t) + '</bdi></span>' : '') + (p.p ? '<bdi dir="ltr">' + e(p.p) + '</bdi>' : '') + '</span></div>' + (c.ok ? '<span class="plr-1" data-nm="' + e(nm) + '"><button type="button" class="rm" data-rc="' + p.i + '" aria-label="' + e(f(X.rm2, nm)) + '">' + e(X.rm) + '</button></span>' : '') + '</div>'; }
  function rcard(c) { return '<section class="plr-c" data-c="' + c.i + '"><header><b><bdi>' + e(c.n) + '</bdi></b><small>' + e(f(X.cn, c.c)) + '</small><a href="' + e(c.u) + '" target="_blank" rel="noopener">' + e(X.co) + '</a></header>' + (c.ok ? '' : '<p class="plr-n">' + e(X.rno) + '</p>') + '<div>' + c.p.map(function (p) { return rper(c, p); }).join('') + '</div>' + (c.p.length < c.c ? '<button type="button" class="plr-m" data-mo="' + c.i + '">' + e(X.mo) + ' (' + (c.c - c.p.length) + ')</button>' : '') + '</section>'; }
  function rmc(b, i) { var k = C, nm = b.parentNode.dataset.nm; window.fxAsk(f(X.rmq, nm), { ok: X.rm, danger: true }).then(function (y) { if (y) act(b, { action: 'pull_rm', id: k.r.id, cid: i }, function () {
    M.say(X.rmk); if (C !== k || !k.reg) return; var w = D.querySelector('[data-cw="' + i + '"]'); if (!w) return; var se = w.closest('section'), c = k.co.filter(function (x) { return x.i === +se.dataset.c; })[0], nx = w.nextElementSibling || w.previousElementSibling; c.p = c.p.filter(function (p) { return p.i !== i; }); c.c--; w.remove(); if (!c.c) { k.co.splice(k.co.indexOf(c), 1); k.off = Math.max(0, k.off - 1); se.remove(); if (!k.co.length) page(true); } else se.querySelector('header small').textContent = f(X.cn, c.c); var fb = nx && nx.querySelector('button'); (fb || g('.plr-b')).focus(); }); }); }
  function view(v) { C.reg = v; C.co = []; C.done = {}; if (!v) C.vis = []; D.querySelectorAll('[data-v]').forEach(function (x) { x.setAttribute('aria-pressed', String(+x.dataset.v === v)); }); g('.plr-s').hidden = !!v; g('[data-hp]').textContent = v ? X.rp : X.sgp; g('footer').hidden = true; page(true); }
  function hbox(c) { return c.h ? '<div class="plr-h"><button type="button" data-hs="' + c.i + '" aria-expanded="false">' + ic('chevron-down', 'w-4 h-4') + e(f(X.hs, c.h)) + '</button><div hidden></div></div>' : ''; }
  function pcard(c) { return '<section class="plr-c" data-c="' + c.i + '"><header><label><input type="checkbox" data-ca="' + c.i + '" aria-label="' + e(f(X.ck, c.n)) + '"><b><bdi>' + e(c.n) + '</bdi></b></label><small>' + e(f(X.cn, c.c)) + '</small>' + (c.rg.cr || c.rg.vat ? '<span class="rg">' + ['cr', 'vat'].filter(function (k) { return c.rg[k]; }).map(function (k) { return e(X[k]) + ' <bdi dir="ltr">' + e(c.rg[k]) + '</bdi>'; }).join(' · ') + (c.rg.ok ? ' <button type="button" data-rg="' + c.i + '">' + e(X.rs2) + '</button>' : '') + '</span>' : '') + '<a href="' + e(c.u) + '" target="_blank" rel="noopener">' + e(X.co) + '</a></header><div>' + c.p.map(per).join('') + '</div>' + (c.p.length < c.c ? '<button type="button" class="plr-m" data-mo="' + c.i + '">' + e(X.mo) + ' (' + (c.c - c.p.length) + ')</button>' : '') + hbox(c) + '</section>'; }
  function draw(add) {
    var card = C.reg ? rcard : pcard;
    var B = g('.plr-b'), m = B.querySelector('[data-pg]'); if (m) m.remove(); if (!C.co.length) B.innerHTML = '<div class="sm-0"><i>' + ic(C.q ? 'search' : 'check', 'w-6 h-6') + '</i><b>' + e(C.q ? X.x : C.reg ? X.re0 : X.fin) + '</b></div>'; else if (add) B.insertAdjacentHTML('beforeend', add.map(card).join('')); else { B.innerHTML = C.co.map(card).join(''); B.scrollTop = 0; }
    if (C.more) { m = el('<button type="button" class="btn-ghost" data-pg>' + e(X.pg) + '</button>'); B.appendChild(m); IO.observe(m); } else if (!C.reg) { C.ho = (C.hid || []).filter(function (h) { return !C.co.some(function (c) { return c.i === h.i; }); }); B.insertAdjacentHTML('beforeend', C.ho.map(pcard).join('')); } marks();
  }
  var IO = new IntersectionObserver(function (l) { if (l.some(function (x) { return x.isIntersecting; }) && C && C.more && !busy) { IO.disconnect(); page(); } }); // الصفحة التالية قبل الوصول إلى آخر القائمة
  function marks() {
    if (C.reg) return;
    var by = {}; C.vis.forEach(function (i) { var a = C.all[i], z; if (!a) return; z = by[a[1]] = by[a[1]] || [0, 0]; z[0]++; if (C.sel.has(a[0])) z[1]++; });
    D.querySelectorAll('[data-ca]').forEach(function (x) { var z = by[x.dataset.ca] || [0, 0]; x.checked = z[0] > 0 && z[0] === z[1]; x.indeterminate = z[1] > 0 && z[1] < z[0]; }); D.querySelectorAll('[data-i]').forEach(function (x) { x.checked = C.sel.has(+x.dataset.i); });
    var n = C.sel.size, t = Object.keys(C.all).length; g('footer b').textContent = f(X.sel, n, t); g('[data-add]').disabled = g('[data-hide]').disabled = !n || busy; g('footer').hidden = !t;
  }
  function change(ev) { var d = ev.target.dataset, on = ev.target.checked; if (d.i) { if (on) C.sel.add(+d.i); else C.sel.delete(+d.i); marks(); } else if (d.ca) { C.vis.forEach(function (i) { if (C.all[i] && C.all[i][1] === +d.ca) { if (on) C.sel.add(i); else C.sel.delete(i); } }); marks(); } }
  var busy = false;
  // على دفعات: كل دفعة تُحفظ وحدها، فانقطاع واحد لا يضيع ما سبقه
  function batch(act, each, end) {
    var k = C, moved = {}, l = Array.from(k.sel), t = l.length, i = 0, S = { n: 0, had: 0, gone: 0 }, b = g('footer b'), er = g('footer .mi-er'); busy = true; er.hidden = true; marks();
    (function step() {
      if (i >= t) return fin(); b.textContent = f(X.ad1, i, t); var c = l.slice(i, i + 40);
      M.post({ action: act, id: k.r.id, ids: JSON.stringify(c) }).then(function (j) { if (!j.ok) throw new Error(j.error || T.err); i += c.length; ['n', 'had', 'gone'].forEach(function (z) { S[z] += j[z] || 0; }); c.forEach(function (x) { var a = k.all[x]; k.sel.delete(x); if (act === 'pull_add') { mark(k, x, a, j.by[x]); if (C === k && !k.reg) put(k, x); } else { delete k.all[x]; if (a) moved[a[1]] = (moved[a[1]] || []).concat(x); } }); step(); }).catch(function (x) { fin(x.message); });
    })();
    function fin(m) { busy = false; if (S.n + S.had + S.gone) M.say(end(S)); if (C !== k) return; if (m) { er.textContent = m; er.hidden = false; } if (act === 'pull_hide') tuck(k, moved); marks(); }
  }
  // المخفيون ينتقلون إلى قسمهم في مكانهم، بلا إعادة تحميل القائمة
  function tuck(k, moved) {
    see({ id: k.r.id, q: k.q }).then(function (j) {
      if (C !== k || k.reg) return; k.hid = j.hid; var y = g('.plr-b').scrollTop;
      k.co.forEach(function (c) { var l = moved[c.i]; if (!l) return; var w = isOpen(c), h = j.hid.filter(function (x) { return x.i === c.i; })[0]; c.p = c.p.filter(function (p) { return l.indexOf(p.i) < 0; }); c.c = Math.max(c.p.length, c.c - l.length); c.h = h ? h.h : 0; redo(c, w); });
      if (!k.more) { (k.ho || []).forEach(function (c) { var s = D.querySelector('.plr-c[data-c="' + c.i + '"]'); if (s) s.remove(); }); k.ho = k.hid.filter(function (h) { return !k.co.some(function (c) { return c.i === h.i; }); }); g('.plr-b').insertAdjacentHTML('beforeend', k.ho.map(pcard).join('')); }
      g('.plr-b').scrollTop = y; marks();
    }).catch(function (x) { M.say(x.message, 'error'); });
  }
  function click(ev) {
    var b = ev.target.closest('button'); if (!b || busy) return; var d = b.dataset;
    if ('x' in d) D.close(); else if ('bk' in d) load().then(list, list); else if (d.o) open(L.filter(function (r) { return r.id === +d.o; })[0]);
    else if (d.v) { if (+d.v !== C.reg) view(+d.v); } else if (d.a1) add1(b, +d.a1); else if (d.r1) rm1(b, +d.r1); else if (d.rc) rmc(b, +d.rc); else if (d.h1) hide1(b, +d.h1); else if (d.hs) hidden(b, +d.hs); else if (d.hm) hidden(b.closest('.plr-h').querySelector('[data-hs]'), +d.hm, b);
    else if (d.sw) show(b, +b.closest('section').dataset.c, [+d.sw]); else if (d.swa) show(b, +d.swa, Array.from(b.parentNode.querySelectorAll('[data-sw]')).map(function (x) { return +x.dataset.sw; }));
    else if (d.s) { (C.vis || []).forEach(function (i) { var a = C.all[i]; if (!a) return; if (d.s === 'all' || (d.s === 'sg' && a[2])) C.sel.add(i); else C.sel.delete(i); }); marks(); }
    else if (d.rg) { b.disabled = true; M.post({ action: 'pull_reg', id: C.r.id, co: d.rg }).then(function (j) { if (!j.ok) throw new Error(j.error); M.say(X.rok); b.remove(); }).catch(function (x) { b.disabled = false; M.say(x.message, 'error'); }); }
    else if (d.mo) { var c = C.co.filter(function (x) { return x.i === +d.mo; })[0]; b.disabled = true; see({ id: C.r.id, q: C.q, co: c.i, off: C.reg ? c.p.length : c.p.filter(function (p) { return C.all[p.i] && !p.rs; }).length, reg: C.reg || '' }).then(function (j) { j.p = j.p.filter(function (p) { return !c.p.some(function (z) { return z.i === p.i; }); }); c.p = c.p.concat(j.p); if (!j.p.length) c.c = c.p.length; b.closest('section').outerHTML = (C.reg ? rcard : pcard)(c); marks(); }).catch(function (x) { b.disabled = false; M.say(x.message, 'error'); }); }
    else if ('pg' in d) page(); else if ('add' in d) batch('pull_add', 40, function (s) { return [f(X.okn, s.n), s.had ? f(X.okh, s.had) : '', s.gone ? f(X.okg, s.gone) : ''].filter(Boolean).join(' · '); });
    else if ('hide' in d) window.fxAsk(f(X.hq, C.sel.size), { ok: X.ho }).then(function (y) { if (y) batch('pull_hide', 40, function (s) { return f(X.hk, s.n); }); });
    else if (d.re) M.post({ action: 'pull_end', id: d.re, op: 'go' }).then(function (j) { if (!j.ok) return M.say(j.error, 'error'); kicked[d.re] = 0; tick(); });
    else if (d.del) { var r = L.filter(function (x) { return x.id === +d.del; })[0]; window.fxAsk(r.s === 'run' ? X.stq : X.delq, { ok: r.s === 'run' ? X.stp : X.del, danger: true }).then(function (y) { if (y) M.post({ action: 'pull_end', id: r.id, op: 'del' }).then(function (j) { if (!j.ok) return M.say(j.error, 'error'); delete was[r.id]; load().then(list); }); }); }
  }
  if (T.pl.run) load().catch(function () {});
})();
