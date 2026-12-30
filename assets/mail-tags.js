/* تنظيم البريد: التسميات والتثبيت وحالة المحادثة وتبويبات الوارد وأرشفة رسائل مرسل */
(function () {
  var M = window.MI, T = M && M.T, X = T && T.tg; if (!X) return;
  var W = M.W, L = M.L, D = M.D, e = M.e, ic = M.ic, rtl = document.documentElement.dir === 'rtl', NV = W.querySelector('.mb-nav'), Q = W.querySelector('.mi-fl');
  function el(h) { var d = document.createElement('div'); d.innerHTML = h; return d.firstElementChild; }
  function lab(i) { return X.l.filter(function (x) { return x.i === i; })[0]; }
  function chip(x) { return '<span class="mt-l" data-c="' + e(x.c) + '" dir="auto">' + e(x.n) + '</span>'; }
  function inner(m) { return (m.pn ? '<span class="mt-pn" title="' + e(X.pins) + '">' + ic('pin', 'w-3.5 h-3.5') + '<i class="sr-only">' + e(X.pins) + '</i></span>' : '') + (m.st ? '<span class="mt-s" data-s="' + e(m.st) + '">' + e(X.sts[m.st]) + (m.nr ? ' · ' + e(X.nr) : '') + '</span>' : '') + (m.lb || []).map(lab).filter(Boolean).map(chip).join(''); }
  var TG = {}; M.chips = function (m) { TG[m.ck] = { pn: m.pn, st: m.st, nr: m.nr, lb: m.lb || [] }; return '<span class="mt-c">' + inner(m) + '</span>'; };
  function redraw() { L.querySelectorAll('.mi-row').forEach(function (r) { var c = r.querySelector('.mt-c'); if (c) c.innerHTML = inner(TG[r.dataset.ck] || {}); }); if (rb) rbar(); }
  // ---- الحفظ: كل الرسائل المحددة أو المحادثة المفتوحة
  function mark(kind, v, on, l) {
    l = l.filter(function (x, i) { return x.ck && l.findIndex(function (y) { return y.ck === x.ck; }) === i; }); if (!l.length) return Promise.resolve(false);
    return M.post({ action: 'tag', kind: kind, v: String(v), on: on ? 1 : 0, ids: JSON.stringify(l) }).then(function (j) {
      if (!j.ok) { M.say(j.error || T.err, 'error'); return false; } var s = Array.isArray(j.st) ? {} : j.st; l.forEach(function (x) { var a = s[x.ck] || {}; TG[x.ck] = { pn: a.pn, st: a.st ? a.st[0] : '', nr: 0, lb: a.lb || [] }; }); M.stale(); redraw(); if (M.fv().slice(0, 2) === 't:') stale = true; if (kind === 'pin' && !D.open && !M.fv() && !M.last()) M.reload(); return true;
    });
  }
  var stale = false; D.addEventListener('close', function () { rb = null; if (stale) { stale = false; M.reload(); } });
  // ---- قائمة التنظيم: للرسالة المفتوحة وللمحدد من القائمة
  var P = el('<div class="mi-vw mt-p" popover="auto" role="dialog" aria-label="' + e(X.h) + '"></div>'), at = null, who = [], from = '', openSt = {}; W.appendChild(P);
  function cur() { var a = who.map(function (x) { return TG[x.ck] || { lb: [] }; }), h = function (f) { return a.length && a.every(f); }; return { pn: h(function (x) { return x.pn; }), st: Object.keys(X.sts).filter(function (s) { return h(function (x) { return x.st === s; }); })[0] || '', lb: X.l.filter(function (l) { return h(function (x) { return x.lb.indexOf(l.i) >= 0; }); }).map(function (l) { return l.i; }) }; }
  function draw() {
    openSt = cur(); P.innerHTML = '<div class="mt-hd"><button type="button" class="mr-b" data-bk title="' + e(X.bk) + '" aria-label="' + e(X.bk) + '">' + ic(rtl ? 'chevron-right' : 'chevron-left', 'w-5 h-5') + '</button><b>' + e(X.h) + '</b></div><button type="button" class="mt-i" data-pn aria-pressed="' + !!openSt.pn + '">' + ic('pin', 'w-[18px] h-[18px]') + '<span>' + e(openSt.pn ? X.unpin : X.pin) + '</span></button><h3>' + e(X.st) + '</h3><div class="mt-ss" role="group" aria-label="' + e(X.st) + '">' + Object.keys(X.sts).map(function (s) { return '<button type="button" data-st="' + s + '" aria-pressed="' + (openSt.st === s) + '"><i data-s="' + s + '"></i>' + e(X.sts[s]) + '</button>'; }).join('') + '</div><h3>' + e(X.lb) + '</h3><div class="mt-ls">' + X.l.map(function (l) { return '<button type="button" class="mt-i" data-lb="' + l.i + '" aria-pressed="' + (openSt.lb.indexOf(l.i) >= 0) + '"><i data-c="' + l.c + '"></i><span dir="auto">' + e(l.n) + '</span>' + ic('check', 'w-4 h-4') + '</button>'; }).join('') + '<button type="button" class="mt-i" data-nw>' + ic('plus', 'w-[18px] h-[18px]') + '<span>' + e(X.nw) + '</span></button></div>' + (from && !T.sh && T.mg ? '<button type="button" class="mt-i mt-sw" data-sw>' + ic('folder', 'w-[18px] h-[18px]') + '<span>' + e(X.sw) + '</span></button>' : '');
  }
  function show(b, l, f) { at = b; who = l; from = f || ''; P.classList.remove('bk'); draw(); (D.contains(b) ? D : W).appendChild(P); P.showPopover(); var a = b.getBoundingClientRect(), w = P.offsetWidth, h = P.offsetHeight, x = rtl ? a.right - w : a.left; P.style.left = Math.max(8, Math.min(x, innerWidth - w - 8)) + 'px'; P.style.top = Math.max(8, Math.min(a.bottom + 6, innerHeight - h - 8)) + 'px'; P.querySelector('[data-pn]').focus(); }
  function set(k, v, on, s) { P.querySelectorAll('button').forEach(function (x) { x.disabled = true; }); mark(k, v, on, who).then(function () { if (!P.matches(':popover-open')) return; draw(); var n = P.querySelector(s); if (n) n.focus(); }); }
  P.onclick = function (ev) {
    var b = ev.target.closest('button'); if (!b) return; var d = b.dataset;
    if ('bk' in d) { P.hidePopover(); var mo = D.querySelector('[data-mo]'); mo.click(); mo.focus(); } // إلى القائمة التي فُتح منها
    else if ('pn' in d) set('pin', '', !openSt.pn, '[data-pn]'); else if (d.st) set('state', d.st, openSt.st !== d.st, '[data-st=' + d.st + ']'); else if (d.lb) set('label', d.lb, openSt.lb.indexOf(+d.lb) < 0, '[data-lb="' + d.lb + '"]');
    else if ('nw' in d) { var l = who; P.hidePopover(); edit(null, function (i) { mark('label', i, true, l); }); } else if ('sw' in d) { P.hidePopover(); sweep(from, at); }
  };
  // ---- إضافة تسمية وتعديلها وحذفها
  function edit(x, done) {
    var z = M.dlg(x ? X.ed : X.nw, '<label class="block"><span class="label">' + e(X.nm) + '</span><input class="input" name="name" maxlength="40" dir="auto" autocomplete="off"></label><fieldset class="mt-f"><legend class="label">' + e(X.co) + '</legend><div class="mt-cs">' + Object.keys(X.cos).map(function (c, i) { return '<label title="' + e(X.cos[c]) + '"><input type="radio" name="color" value="' + c + '"' + ((x ? x.c === c : i === 0) ? ' checked' : '') + '><span data-c="' + c + '"><i class="sr-only">' + e(X.cos[c]) + '</i></span></label>'; }).join('') + '</div></fieldset><p class="mi-ln"><button class="btn-primary">' + e(X.sv) + '</button>' + (x ? '<button type="button" class="btn-ghost" data-rm>' + e(X.rm) + '</button>' : '') + '</p>'), TM = z[0], TF = z[1], er = TF.querySelector('.mi-er'), go = TF.querySelector('.btn-primary'), n = TF.elements.name, rm = TF.querySelector('[data-rm]'); if (x) n.value = x.n; n.focus();
    function save(del) { go.disabled = true; er.hidden = true; return M.post({ action: 'label', id: x ? x.i : 0, name: n.value, color: TF.elements.color.value, del: del ? 1 : 0 }).then(function (j) { go.disabled = false; if (!j.ok) { er.textContent = j.error || T.err; er.hidden = false; return; } var old = X.l.map(function (y) { return y.i; }); X.l = j.l; TM.close(); nav(); redraw(); M.stale(); M.say(X.ok); if (del && M.fv() === 't:label:' + x.i) NV.querySelector('[data-fo=inbox]').click(); var nw = j.l.filter(function (y) { return old.indexOf(y.i) < 0; })[0]; if (done && nw) done(nw.i); }); }
    TF.onsubmit = function (ev) { ev.preventDefault(); ev.stopPropagation(); if (!go.disabled) save(); }; if (rm) rm.onclick = function () { window.fxAsk(X.rmq.replace('%s', function () { return x.n; }), { ok: X.rm, danger: true }).then(function (ok) { if (ok) save(true); }); };
  }
  // ---- أرشفة رسائل المرسل: العدد أولًا، ثم على دفعات، مع تراجع
  function sweep(em, b) {
    if (!T.mg.on) { var g = document.querySelector('[data-gs]'); if (g) g.click(); return; } b.disabled = true;
    M.get({ ajax: 'fromn', e: em }).then(function (j) { b.disabled = false; if (!j.n) return M.say(X.sw0); return window.fxAsk(X.swq.replace('%1$s', function () { return em; }).replace('%2$s', j.n), { ok: X.swo }).then(function (ok) { if (ok) run(em, j.n); }); }).catch(function (x) { b.disabled = false; M.say(x.message, 'error'); });
  }
  function run(em, n) {
    var done = [], B = el('<div class="mg-u" role="status"><span></span></div>'); if (D.open) D.close(); W.appendChild(B); (function step(i) { B.firstChild.textContent = X.swp.replace('%1$s', done.length).replace('%2$s', n); return M.post({ action: 'sweep', e: em }).then(function (j) { if (!j.ok) return j; done = done.concat(j.done); return j.left && j.done.length && i < 60 ? step(i + 1) : j; }); })(0).then(function (j) { B.remove(); M.reload(); if (!j.ok) M.say(j.error || T.err, 'error'); if (done.length) M.ubar(X.swd.replace('%s', done.length), done.map(function (x) { return { id: x.id, from: x.from }; })); });
  }
  // ---- أزرار الرسالة المفتوحة
  var rb = null; function rbar() { var m = TG[rb.ck] || {}; rb.p.setAttribute('aria-pressed', m.pn ? 'true' : 'false'); rb.p.title = m.pn ? X.unpin : X.pin; rb.p.setAttribute('aria-label', rb.p.title); rb.c.innerHTML = inner({ st: m.st, nr: m.nr, lb: m.lb }); }
  var op0 = M.opened; M.opened = function (m, id, ro) {
    if (op0) op0(m, id, ro); if (!m.ck || !m.tg) return; TG[m.ck] = { pn: m.tg.pn, st: m.tg.st, nr: m.tg.nr, lb: m.tg.lb }; var B = D.querySelector('.mr-t'), l = [{ id: id, ck: m.ck }], s = el('<span class="mt-rb"><button type="button" class="mr-b" data-tp>' + ic('pin', 'w-[18px] h-[18px]') + '</button><button type="button" class="mr-b" data-to aria-haspopup="dialog" title="' + e(X.h) + '" aria-label="' + e(X.h) + '">' + ic('tag', 'w-[18px] h-[18px]') + '</button></span>'), c = el('<p class="mt-c mt-hc"></p>'), sep = B.querySelector('i'); if (sep) sep.after(s); else B.appendChild(s); D.querySelector('#mi-h').after(c); var o = D.querySelectorAll('.mt-hc'); if (o.length > 1) o[1].remove();
    rb = { ck: m.ck, p: s.firstChild, c: c }; rb.p.onclick = function () { rb.p.disabled = true; mark('pin', '', !(TG[m.ck] || {}).pn, l).then(function (ok) { s.firstChild.disabled = false; if (ok) { stale = stale || !M.fv(); s.firstChild.focus(); } }); }; s.lastChild.onclick = function () { show(this, l, m.me ? '' : m.f.e); }; rbar();
  };
  D.addEventListener('close', function () { var c = D.querySelector('.mt-hc'); if (c) c.remove(); });
  // ---- المحدد من القائمة
  var SB = el('<button type="button" class="btn-ghost" data-tg aria-haspopup="dialog">' + e(X.h) + '</button>'), SL = W.querySelector('.mi-sel'); SL.querySelector('[data-so]').before(SB); SB.onclick = function () { var l = M.sel().slice(0, 50).map(function (x) { return { id: x.dataset.id, ck: x.dataset.ck }; }); if (l.length) show(SB, l, ''); };
  // ---- القائمة الجانبية: المثبتة والحالات والتسميات
  var G = el('<div class="mb-g mt-g" role="group" aria-labelledby="mb-h3"></div>'), GG = NV.querySelector('.mb-gg'); GG.insertBefore(G, GG.children[1]);
  function nb(v, i, n) { var k = 't:' + v; return '<button type="button" data-f="' + k + '" data-v="' + v + '" aria-pressed="' + (M.fv() === k) + '">' + i + '<span dir="auto">' + e(n) + '</span></button>'; }
  function nav() { G.innerHTML = '<h2 id="mb-h3">' + e(X.lb) + '</h2>' + nb('pin', ic('pin', 'w-[18px] h-[18px]'), X.pins) + Object.keys(X.sts).map(function (s) { return nb('state:' + s, '<i class="mt-d" data-s="' + s + '"></i>', X.sts[s]); }).join('') + X.l.map(function (l) { return '<div class="mt-r">' + nb('label:' + l.i, '<i class="mt-d" data-c="' + l.c + '"></i>', l.n) + '<button type="button" class="mb-pi" data-ed="' + l.i + '" title="' + e(X.ed) + '" aria-label="' + e(X.ed + ': ' + l.n) + '">' + ic('pencil', 'w-4 h-4') + '</button></div>'; }).join('') + '<button type="button" data-nw>' + ic('plus', 'w-[18px] h-[18px]') + '<span>' + e(X.nw) + '</span></button>'; }
  G.onclick = function (ev) { var v = ev.target.closest('[data-v]'), d = ev.target.closest('[data-ed]'), n = ev.target.closest('[data-nw]'); if (v) M.tview(v.dataset.v, v); if (d) edit(lab(+d.dataset.ed)); if (n) edit(null); }; nav();
  // ---- تبويبات الوارد
  var TB = el('<div class="mt-tb" role="group" aria-label="' + e(X.tbl) + '">' + ['', 'c', 'v', 'n', 'o'].filter(function (k) { return X.crm || (k !== 'c' && k !== 'v'); }).map(function (k) { return '<button type="button" data-tb="' + k + '" aria-pressed="' + (k === '') + '">' + e(X.tb[k]) + '</button>'; }).join('') + '</div>'); W.querySelector('.mi-bar').before(TB); M.tb = '';
  TB.onclick = function (ev) { var b = ev.target.closest('[data-tb]'); if (!b) return; M.tb = b.dataset.tb; TB.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); M.again(); };
  var nv0 = M.nav; M.nav = function (f, fo, q) { if (nv0) nv0(f, fo, q); TB.hidden = !!f || !!q || fo !== 'inbox'; };
})();
