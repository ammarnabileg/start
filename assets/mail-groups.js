/* مجموعات المستلمين */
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
})();
