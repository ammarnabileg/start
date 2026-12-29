/* مجموعات المستلمين، وتعدد التواقيع */
(function () {
  var M = window.MI, T = M && M.T, X = T && T.gp; if (!X || !M.w) return;
  var w = M.w, F = w.F, K = w.K, e = M.e, ic = M.ic, rtl = document.documentElement.dir === 'rtl';
  function el(h) { var d = document.createElement('div'); d.innerHTML = h; return d.firstElementChild; }
  function fd(o) { return M.post(o); }
  // ---- المجموعات
  var B = el('<button type="button" class="mr-b" data-gb aria-haspopup="dialog" title="' + e(X.h) + '" aria-label="' + e(X.h) + '">' + ic('users', 'w-[18px] h-[18px]') + '</button>'), P = el('<div class="mi-vw gp-p" popover="auto" role="dialog" aria-label="' + e(X.h) + '"></div>'), row = F.querySelector('[data-row=to]'), l = X.l; row.insertBefore(B, row.querySelector('.mc-x')); K.appendChild(P);
  function to() { return w.st().ch.to; }
  function list() { P.innerHTML = '<h3>' + e(X.h) + '</h3>' + (l.length ? l.map(function (g, i) { return '<div class="gp-r"><button type="button" class="mt-i" data-u="' + i + '"><span dir="auto">' + e(g.n) + '</span><small>' + e(X.c.replace('%s', g.e.length)) + '</small></button><button type="button" class="mr-b" data-e="' + i + '" title="' + e(X.ed) + '" aria-label="' + e(X.ed + ': ' + g.n) + '">' + ic('pencil', 'w-4 h-4') + '</button></div>'; }).join('') : '<p class="mi-mu">' + e(X.no) + '</p>') + '<hr>' + (to().length ? '<button type="button" class="mt-i" data-s>' + ic('users', 'w-[18px] h-[18px]') + '<span>' + e(X.sv) + '</span></button>' : '') + '<button type="button" class="mt-i" data-n>' + ic('plus', 'w-[18px] h-[18px]') + '<span>' + e(X.nw) + '</span></button>'; }
  B.onclick = function () { w.flush(); list(); P.showPopover(); var a = B.getBoundingClientRect(), x = rtl ? a.left : a.right - P.offsetWidth; P.style.left = Math.max(8, Math.min(x, innerWidth - P.offsetWidth - 8)) + 'px'; P.style.top = Math.max(8, Math.min(a.bottom + 6, innerHeight - P.offsetHeight - 8)) + 'px'; P.querySelector('button').focus(); };
  P.onclick = function (ev) { var b = ev.target.closest('button'); if (!b) return; var d = b.dataset; P.hidePopover();
    if (d.u) { var c = w.st().ch, n = 0, g = l[+d.u], all = c.to.concat(c.cc, c.bcc).map(function (y) { return y.toLowerCase(); }); g.e.forEach(function (a) { if (all.indexOf(a.toLowerCase()) < 0) { c.to.push(a); n++; } }); w.draw('to'); w.keep(); M.say(n ? X.ad.replace('%s', n) : X.a0); if (n > 1 && F.querySelector('[data-sep]') && !w.st().cur.re) M.say(X.tip); }
    else edit(d.e ? l[+d.e] : null, 's' in d ? to() : []); };
  function edit(g, em) {
    var z = M.dlg(g ? X.ed : X.nw, '<label class="block"><span class="label">' + e(X.nm) + '</span><input class="input" name="name" maxlength="60" dir="auto" autocomplete="off"></label><label class="block mt-3"><span class="label">' + e(X.em) + '</span><textarea class="input" name="mails" rows="6" dir="ltr" spellcheck="false"></textarea><small class="mi-mu">' + e(X.hp) + '</small></label><p class="mi-ln"><button class="btn-primary">' + e(X.ok) + '</button>' + (g ? '<button type="button" class="btn-ghost" data-rm>' + e(X.rm) + '</button>' : '') + '</p>'), TM = z[0], TF = z[1], er = TF.querySelector('.mi-er'), go = TF.querySelector('.btn-primary'), rm = TF.querySelector('[data-rm]');
    TF.elements.name.value = g ? g.n : ''; TF.elements.mails.value = (g ? g.e : em).join('\n'); TF.elements.name.focus();
    function save(del) { go.disabled = true; er.hidden = true; fd({ action: 'group', id: g ? g.i : 0, name: TF.elements.name.value, mails: TF.elements.mails.value, del: del ? 1 : 0 }).then(function (j) { go.disabled = false; if (!j.ok) { er.textContent = j.error || T.err; er.hidden = false; return; } l = j.l; TM.close(); M.say(del ? X.dd : X.sd); B.focus(); }); }
    TF.onsubmit = function (ev) { ev.preventDefault(); ev.stopPropagation(); if (!go.disabled) save(); }; if (rm) rm.onclick = function () { window.fxAsk(X.rq.replace('%s', function () { return g.n; }), { ok: X.rm, danger: true }).then(function (y) { if (y) save(true); }); };
  }
  // ---- التواقيع: act هو المختار لهذه الرسالة، وإلا فالافتراضي
  var S = T.sgs, Y = X.sg, act = null, SB = F.querySelector('.mc-sg'), BX = el('<div class="sg-m"><label><span>' + e(Y.cur) + '</span><select class="input" data-sgc></select></label><div class="sg-b"><button type="button" class="btn-ghost" data-sgn>' + e(Y.nw) + '</button><button type="button" class="btn-ghost" data-sgr>' + e(Y.rn) + '</button><button type="button" class="btn-ghost" data-sgd>' + e(Y.rm) + '</button></div><label><span>' + e(Y.dn) + '</span><select class="input" data-d="nw"></select></label><label><span>' + e(Y.dr) + '</span><select class="input" data-d="re"></select></label></div>'); SB.querySelector('.mc-sgb').prepend(BX);
  var C = BX.querySelector('[data-sgc]'), DN = BX.querySelector('[data-d=nw]'), DR = BX.querySelector('[data-d=re]');
  function m(b) { return S[b] || { l: [{ i: 1, n: '', h: T.sig[b] || '' }], nw: 1, re: 1 }; }
  function id(b) { var x = m(b); return act !== null && x.l.some(function (s) { return s.i === act; }) ? act : act === 0 ? 0 : x[w.st().cur && w.st().cur.re ? 're' : 'nw']; }
  function one(b, i) { return m(b).l.filter(function (s) { return s.i === i; })[0]; }
  function nm(s) { return s.n || Y.one.replace('%s', s.i); }
  function txt(h) { return new DOMParser().parseFromString(h || '', 'text/html').body.textContent.replace(/\s+/g, ''); }
  M.sgv = function (b) { var s = one(b, id(b)); return s && s.h || ''; }; M.sgr = function () { act = null; };
  M.sgset = function (b, h) { var i = id(b) || 1, s = one(b, i); if (s) s.h = h; act = i; paint(); };
  M.sgid = function () { return id(w.st().cb) || 1; };
  M.sgm = function (b, t) { t = (t || '').replace(/\s+/g, ''); var s = t && m(b).l.filter(function (x) { return x.h && txt(x.h) === t; })[0]; if (s) act = s.i; return s ? s.h : ''; };
  function paint() { var b = w.st().cb, x = m(b), o = function (v, no) { return x.l.map(function (s) { return '<option value="' + s.i + '"' + (s.i === v ? ' selected' : '') + '>' + e(nm(s)) + '</option>'; }).join('') + (no ? '<option value="0"' + (v === 0 ? ' selected' : '') + '>' + e(Y.non) + '</option>' : ''); }, i = id(b); C.innerHTML = o(i, true); DN.innerHTML = o(x.nw, true); DR.innerHTML = o(x.re, true); BX.querySelector('[data-sgd]').hidden = i < 2; BX.querySelector('[data-sgr]').hidden = !i; SB.classList.toggle('sg0', !i); F.querySelector('[data-ss]').hidden = !i; }
  M.sgpaint = paint;
  function pick(i) { var b = w.st().cb, s = one(b, i); act = i; (s && s.h === null ? M.get({ ajax: 'sigh', box: b, sid: i }).then(function (j) { s.h = j.h; }) : Promise.resolve()).then(function () { paint(); M.sgopen(M.sgv(b)); w.keep(); }).catch(function (x) { act = null; paint(); M.say(x.message, 'error'); }); }
  C.onchange = function () { pick(+C.value); };
  function ed(o) { o.action = 'sigm'; o.box = w.st().cb; var b = o.box; return fd(o).then(function (j) { if (!j.ok) { M.say(j.error || T.err, 'error'); paint(); return null; } var old = m(b).l; j.m.l.forEach(function (s) { if (s.h === null) { var k = old.filter(function (y) { return y.i === s.i; })[0]; if (k && k.h) s.h = k.h; } }); S[b] = j.m; paint(); return j; }); }
  function ask(h, v) { return window.fxAsk(Y.nmq, { input: v || '', max: 40, title: h, ok: X.ok }); }
  BX.querySelector('[data-sgn]').onclick = function () { ask(Y.nw).then(function (n) { if (n) ed({ op: 'add', name: n }).then(function (j) { if (j) { S[w.st().cb].l.forEach(function (s) { if (s.i === j.add) s.h = ''; }); pick(j.add); } }); }); };
  BX.querySelector('[data-sgr]').onclick = function () { var s = one(w.st().cb, id(w.st().cb)); ask(Y.rn, s.n).then(function (n) { if (n) ed({ op: 'name', sid: s.i, name: n }); }); };
  BX.querySelector('[data-sgd]').onclick = function () { var s = one(w.st().cb, id(w.st().cb)); window.fxAsk(Y.rq.replace('%s', function () { return nm(s); }), { ok: Y.rm, danger: true }).then(function (y) { if (y) ed({ op: 'del', sid: s.i }).then(function (j) { if (j) { act = null; pick(id(w.st().cb)); } }); }); };
  DN.onchange = DR.onchange = function () { ed({ op: 'def', nw: DN.value, re: DR.value }).then(function (j) { if (j) M.say(Y.ds); }); };
})();
