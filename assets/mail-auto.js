/* حالة العروض المرسلة، ورسالة مستقلة لكل عميل، ورد الإجازة */
(function () {
  var M = window.MI, T = M && M.T, X = T && T.at9; if (!X) return;
  var W = M.W, L = M.L, D = M.D, e = M.e, ic = M.ic, w = M.w;
  function el(h) { var d = document.createElement('div'); d.innerHTML = h; return d.firstElementChild; }
  function card(q) { return '<div class="qs-c"><span class="qs-i" data-k="' + q.k + '">' + ic(q.k === 'ok' ? 'check' : q.k === 'seen' ? 'eye' : q.k === 'sent' ? 'share' : 'clock', 'w-[18px] h-[18px]') + '</span><div><b dir="auto">' + e(q.t) + '</b><p>' + (q.no ? '<bdi dir="ltr">' + e(q.no) + '</bdi> · ' : '') + '<span class="qs-s" data-k="' + q.k + '">' + e(q.st) + '</span></p>' + (q.w ? '<p class="mi-mu"><bdi dir="ltr">' + e(q.w) + '</bdi> · <bdi>' + e(q.d) + '</bdi></p>' : '') + '</div><a class="btn-ghost" href="' + e(q.u) + '">' + e(X.qo) + '</a></div>'; }
  var B = W.querySelector('[data-f=sentq]');
  M.views.sentq = function (b) {
    M.view('sentq', b); L.innerHTML = '<div class="fl"><p class="mi-mu">' + e(X.qh) + '</p><div class="qs"><div class="mi-sk"></div><div class="mi-sk"></div></div></div>'; var O = L.querySelector('.qs');
    M.get({ ajax: 'sentq' }).then(function (j) { if (M.fv() !== 'sentq' || !O.isConnected) return; O.innerHTML = j.items.length ? j.items.map(card).join('') : '<div class="ds-state"><div class="ds-state-text">' + e(X.q0) + '</div></div>'; }).catch(function (x) { if (M.fv() === 'sentq' && O.isConnected) M.fail(O, x.message, function () { M.views.sentq(b); }); });
  };
  if (B) B.onclick = function () { M.views.sentq(B); };
  var op0 = M.opened; M.opened = function (m, id, ro) { if (op0) op0(m, id, ro); if (m.qs && m.qs.length) { var C = el('<section class="qs" aria-label="' + e(X.qh1) + '">' + m.qs.map(card).join('') + '</section>'); D.querySelector('.mr-m .mb-from').after(C); } };
  // ---- عملاء
  var P = document.querySelector('.gp-p');
  if (P && w && X.crm) P.addEventListener('beforetoggle', function (ev) { if (ev.newState !== 'open') return; var b = el('<button type="button" class="mt-i">' + ic('user', 'w-[18px] h-[18px]') + '<span>' + e(X.mb) + '</span></button>'); b.onclick = function (z) { z.stopPropagation(); P.hidePopover(); pick(); }; P.querySelector('hr').after(b); });
  function pick() {
    var z = M.dlg(X.mb, '<p class="mi-mu">' + e(X.mh) + '</p><div class="mm-f"><input class="input" type="search" name="q" maxlength="80" dir="auto" autocomplete="off" placeholder="' + e(X.ms) + '" aria-label="' + e(X.ms) + '"><select class="input" name="st" aria-label="' + e(X.mg) + '"><option value="">' + e(X.ma) + '</option>' + X.sts.map(function (s) { return '<option value="' + e(s[0]) + '">' + e(s[1]) + '</option>'; }).join('') + '</select></div><div class="mm-l"></div><p class="mi-mu mm-u" hidden></p><p class="mi-ln mm-b"><button class="btn-primary" disabled>' + e(X.md) + '</button><span role="status"></span></p>'), TM = z[0], F = z[1], O = F.querySelector('.mm-l'), G = F.querySelector('.btn-primary'), S = F.querySelector('[role=status]'), U = F.querySelector('.mm-u'), sel = {}, sq = 0, tm, had = w.st().ch.to.length, room = Math.max(0, 20 - had);
    function n() { var k = Object.keys(sel).length; S.textContent = X.mc.replace('%1$s', k).replace('%2$s', room); G.disabled = !k; O.querySelectorAll('input').forEach(function (i) { i.disabled = !i.checked && k >= room; }); }
    function load() { var s = ++sq; O.innerHTML = '<div class="mi-sk"></div><div class="mi-sk"></div>'; M.get({ ajax: 'leads', q: F.elements.q.value.trim(), st: F.elements.st.value }).then(function (j) { if (s !== sq || !TM.open) return; O.innerHTML = j.items.length ? j.items.map(function (p) { return '<label class="mm-i"><input type="checkbox" value="' + e(p.e) + '"' + (sel[p.e] ? ' checked' : '') + '><span><b dir="auto">' + e(p.n || X.mn) + '</b><small><span dir="auto">' + e(p.c) + '</span>' + (p.c ? ' · ' : '') + '<bdi dir="ltr">' + e(p.e) + '</bdi></small></span></label>'; }).join('') : '<p class="mi-mu">' + e(X.m0) + '</p>'; U.textContent = (j.un ? X.mu.replace('%s', j.un) + ' ' : '') + (j.more ? X.mm : ''); U.hidden = !U.textContent; n(); }).catch(function (x) { if (s === sq) M.fail(O, x.message, load); }); }
    O.onchange = function (ev) { var i = ev.target; if (i.checked) sel[i.value] = 1; else delete sel[i.value]; n(); }; F.elements.q.oninput = function () { clearTimeout(tm); tm = setTimeout(load, 300); }; F.elements.st.onchange = load;
    F.onsubmit = function (ev) { ev.preventDefault(); ev.stopPropagation(); if (G.disabled) return; var c = w.st().ch, l = c.to.map(function (a) { return a.toLowerCase(); }); Object.keys(sel).forEach(function (a) { if (l.indexOf(a) < 0) c.to.push(a); }); w.draw('to'); if (c.to.length > 1) w.F.querySelector('[data-sep]').checked = true; w.keep(); TM.close(); M.say(c.to.length > 1 ? X.mk : X.m1); }; load(); F.elements.q.focus();
  }
  // ---- رد الإجازة
  var V = W.querySelector('[data-va]');
  if (V) V.onclick = function () {
    var z = M.dlg(X.v, '<div class="va"><div class="mi-sk"></div><div class="mi-sk"></div></div>'), TM = z[0], F = z[1], O = F.querySelector('.va'), er = F.querySelector('.mi-er');
    function load() { M.get({ ajax: 'va' }).then(paint).catch(function (x) { if (O.isConnected) M.fail(O, x.message, load); }); }
    function send(o) { er.hidden = true; F.querySelectorAll('button').forEach(function (b) { b.disabled = true; }); return M.post(o).then(function (j) { F.querySelectorAll('button').forEach(function (b) { b.disabled = false; }); if (!j.ok) { er.textContent = j.error || T.err; er.hidden = false; return null; } return j; }); }
    function paint(v) {
      if (!O.isConnected) return;
      if (v.need) { O.innerHTML = '<p>' + e(X.vn) + '</p><p class="mi-mu">' + e(X.vn2) + '</p><p class="mi-ln"><button type="button" class="btn-primary">' + e(X.vg) + '</button></p>'; O.querySelector('button').onclick = function () { send({ action: 'va_on' }).then(function (j) { if (j) { if (j.url) location.href = j.url; else load(); } }); }; return; }
      O.innerHTML = '<p class="iv-s" data-s="' + (v.on ? 'a' : 'n') + '" role="status">' + e(v.open ? X.vo : v.on ? X.v1 : X.v0) + '</p><div class="va-g"><label><span>' + e(X.va) + '</span><input class="input" type="datetime-local" name="a"></label><label><span>' + e(X.vb) + '</span><input class="input" type="datetime-local" name="b"></label></div><label class="block"><span>' + e(X.vi) + '</span><textarea class="input" name="in" rows="4" maxlength="5000" dir="auto"></textarea></label><label class="block"><span>' + e(X.vw) + '</span><select class="input" name="who">' + Object.keys(X.vws).map(function (k) { return '<option value="' + k + '">' + e(X.vws[k]) + '</option>'; }).join('') + '</select></label><label class="block" data-ex><span>' + e(X.vx) + '</span><textarea class="input" name="ex" rows="4" maxlength="5000" dir="auto" placeholder="' + e(X.vxp) + '"></textarea></label><p class="mi-mu">' + e(X.vt) + '</p><p class="mi-ln"><button class="btn-primary">' + e(v.on ? X.vu : X.vs) + '</button>' + (v.on ? '<button type="button" class="btn-ghost" data-off>' + e(X.vf) + '</button>' : '') + '</p>';
      var E = F.elements, wh = E.who; ['a', 'b', 'in', 'ex', 'who'].forEach(function (k) { E[k].value = v[k]; }); if (v.ex === v.in) E.ex.value = ''; if (window.DPick) window.DPick.enhance(O); wh.onchange = function () { O.querySelector('[data-ex]').hidden = wh.value === 'none'; }; wh.onchange();
      function done(j, m) { if (j) { paint(j.v); M.say(m); TM.close(); } }
      F.onsubmit = function (ev) { ev.preventDefault(); ev.stopPropagation(); window.fxAsk(X.vq, { ok: X.vs }).then(function (y) { if (y) send({ action: 'va', on: 1, a: E.a.value, b: E.b.value, 'in': E.in.value, ex: E.ex.value, who: wh.value, h: v.h }).then(function (j) { done(j, X.vd); }); }); };
      var f = O.querySelector('[data-off]'); if (f) f.onclick = function () { send({ action: 'va', on: 0, h: v.h }).then(function (j) { done(j, X.ve); }); };
    }
    load();
  };
})();
