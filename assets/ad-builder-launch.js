/* منشئ الحملات - الفحص على المنصة والإطلاق خطوة بخطوة (كل حاجة بتتعمل متوقفة) */
(function () {
  var X = window.ABX; if (!X) return; var A = X.A, S = X.S, C = X.C, D = X.D, esc = X.esc, fmt = X.fmt, L = S.launch || {};
  var prog = A.progress || { done: [], errors: {}, inflight: null, ids: {} }, running = false, vres = null, ticked = false, mark = '';
  function plan() {
    var st = []; if (X.campStep()) st.push({ k: 'campaign' });
    D.adSets.forEach(function (s, si) {
      if (X.bulk(s)) { st.push({ k: 'set', si: si, ads: s.ads.length }); return; }
      s.ads.forEach(function (a, ai) { if (C.multiAds === 'none' && ai > 0) return; st.push(ai === 0 ? { k: 'set', si: si, ai: 0 } : { k: 'ad', si: si, ai: ai }); });
    });
    return st;
  }
  var nm = function (si) { return D.adSets[si].name || fmt(S.setN, si + 1); };
  function label(s) { return s.k === 'campaign' ? fmt(L.stCamp, D.campaign.name) : s.k === 'set' ? (s.ads ? fmt(L.stSetAds, nm(s.si), s.ads) : fmt(L.stSet, nm(s.si))) : fmt(L.stAd, D.adSets[s.si].ads[s.ai].name || fmt(S.adN, s.ai + 1), nm(s.si)); }
  function moneyTxt() { var s = X.spend(), o = []; if (s[0]) o.push(fmt(L.spDay, X.money(s[0], D.currency))); if (s[1]) o.push(fmt(L.spLife, X.money(s[1], D.currency))); return o.join(' + ') || '-'; }
  var lk = null, lkB = false, lkK = '', urls = function () { return JSON.stringify(D.adSets.map(function (s) { return s.ads.map(function (a) { return [a.linkUrl, (a.cards || []).map(function (c) { return c.linkUrl; })]; }); }).concat(D.campaign.pixelId || '')); };
  function links() { lkB = true; lk = null; var k = lkK = urls(); draw(); Promise.resolve(X.save(true)).then(function (ok) { if (ok === false) throw 0; return post({ action: 'links' }); }).then(function (j) { lkB = false; if (!j.ok) aiToast(j.error); else if (k === urls()) lk = j; draw(); }).catch(function () { lkB = false; aiToast(L.netErr); draw(); }); }
  // محاكي النتائج: تكلفة الشركة السابقة × الميزانية الحالية، ويتغير مع كل تعديل
  var past = null, pB = false, nf = function (n) { return X.num ? X.num(n) : Math.round(n).toLocaleString('en-US'); }, rd2 = function (n) { var p = Math.pow(10, Math.max(0, Math.floor(Math.log10(Math.max(1, n))) - 1)); return Math.round(n / p) * p; };
  function sim() { var sd = document.getElementById('ab-side'), old = document.getElementById('ab-sim'); if (old) old.remove(); if (!sd || !sd.firstElementChild || X.gk() || ['engagement', 'page_likes', 'page_visits'].indexOf(D.campaign.goal) >= 0 || (prog.done || []).length) return;
    var s = X.spend(), days = D.campaign.endDate ? X.span() : 30, tot = s[0] * days + s[1], g = past && past[D.campaign.goal], h = '<b class="block text-sm text-ink-900 mb-2">' + esc(S.simT) + '</b>';
    var line = function (t) { var one = function (c) { return t / c * (g.k === 'impressions' ? 1000 : 1); }, a = g.hi ? one(g.hi) : 0, b = g.lo ? one(g.lo) : 0; return (a && b && rd2(a) !== rd2(b) ? '<bdi>' + nf(rd2(a)) + '</bdi> - <bdi>' + nf(rd2(b)) + '</bdi>' : '≈ <bdi>' + nf(rd2(one(g.c))) + '</bdi>') + ' ' + esc(S.simK[g.k]); };
    if (!past) h += '<button type="button" id="ab-sim-go" class="btn-ghost w-full text-sm"' + (pB ? ' disabled' : '') + '>' + esc(pB ? S.simBusy : S.simGo) + '</button>';
    else if (!g) h += '<p class="text-xs text-ink-600">' + esc(S.simNo) + '</p>'; else if (!(tot > 0)) h += '<p class="text-xs text-ink-600">' + esc(S.simBud) + '</p>';
    else h += '<p class="text-lg font-bold text-ink-900">' + line(tot) + '</p><p class="text-xs text-ink-600">' + esc(fmt(S.simD, days)) + '</p><div class="text-xs space-y-1 mt-3"><div class="flex justify-between gap-2"><span class="text-ink-600">' + esc(S.simC) + ' ' + esc(S.simCK[g.k]) + '</span><b dir="ltr">' + esc(X.money(g.c, D.currency)) + '</b></div><div class="flex justify-between gap-2"><span class="text-ink-600">' + esc(S.simUp) + '</span><b>' + line(tot * 1.2) + '</b></div></div><p class="text-xs text-ink-600 mt-3">' + esc(fmt(S.simN, g.n)) + '</p>';
    var el = document.createElement('section'); el.id = 'ab-sim'; el.className = 'card p-4'; el.setAttribute('aria-live', 'polite'); el.innerHTML = h; sd.firstElementChild.after(el);
    var bt = document.getElementById('ab-sim-go'); if (bt) bt.onclick = function () { pB = true; sim(); post({ action: 'past' }).then(function (j) { pB = false; if (j.ok) past = j.g; else aiToast(j.error); sim(); }).catch(function () { pB = false; aiToast(L.netErr); sim(); }); }; }
  function draw(iss) {
    sim();
    if (lk && lkK !== urls()) lk = null; // تغيّر رابط بعد الفحص
    if (document.getElementById('ab-cf')) ticked = document.getElementById('ab-cf').checked && mark === moneyTxt();
    var box = document.getElementById('ab-launch'); if (!box) return;
    var P = plan(), errs = (iss || X.issues()).filter(function (x) { return x.lvl === 'err'; }).length, done = prog.done || [], fin = done.length === P.length && P.length;
    var skipped = C.multiAds === 'none' ? D.adSets.reduce(function (n, s) { return n + Math.max(0, s.ads.length - 1); }, 0) : 0;
    var h = '<section class="card p-4 space-y-3"><b class="block text-sm text-ink-900">' + esc(L.title) + '</b>'
      + '<ol class="space-y-1 text-xs">' + P.map(function (s, i) {
        var st = done.indexOf(i) >= 0 ? ['✓', 'text-lime-700'] : (prog.errors || {})[i] ? ['✕', 'text-red-600'] : prog.inflight === i ? ['?', 'text-amber-700'] : ['○', 'text-ink-400'];
        var vr = vres && vres.filter(function (r) { return r.i === i; })[0];
        return '<li class="flex gap-2"><span class="' + st[1] + ' font-bold w-3">' + st[0] + '</span><span class="flex-1">' + esc(label(s)) + ((prog.errors || {})[i] ? '<span class="block text-red-700 whitespace-pre-line">' + esc(prog.errors[i]) + '</span>' : '') + (vres && !vr && s.k === 'ad' ? '<span class="block text-ink-500">' + esc(L.vSkip) + '</span>' : '') + (vr ? '<span class="block ' + (vr.ok ? 'text-lime-700' : 'text-red-700') + '">' + esc(!vr.ok ? vr.error : vr.skip ? S.vSkip : L.vOk) + '</span>' : '') + '</span></li>';
      }).join('') + '</ol>'
      + (skipped ? '<p class="text-[11px] text-amber-800 bg-amber-50 rounded-lg p-2">' + esc(fmt(L.skipped, skipped)) + '</p>' : '')
      + '<p class="text-[11px] text-ink-500">' + esc(L.pausedNote) + '</p>';
    if (fin) h += '<p role="status" class="text-sm text-lime-800 bg-lime-50 rounded-lg p-3">' + esc(L.done) + ' <a class="link" href="' + esc(prog.ids && prog.ids.campaign && A.campUrl ? A.campUrl.replace('__ID__', encodeURIComponent(prog.ids.campaign)) : A.campaignsUrl) + '">' + esc(L.openCamps) + '</a></p>';
    else if (!A.canSpend) h += '<p class="text-xs text-ink-500">' + esc(L.noPerm) + '</p>';
    else {
      if (prog.inflight !== null && prog.inflight !== undefined) h += '<div class="text-xs text-amber-900 bg-amber-50 border border-amber-200 rounded-lg p-2">' + esc(L.unknown) + ' <button type="button" id="ab-inflight" class="underline font-semibold">' + esc(L.markRetry) + '</button></div>';
      if ((C.validate || X.gk()) && !done.length) h += '<button type="button" id="ab-validate" class="btn-ghost w-full text-sm"' + (errs || running ? ' disabled' : '') + '>' + esc(L.validate) + '</button>';
      if (!done.length) h += '<button type="button" id="ab-links" class="btn-ghost w-full text-sm"' + (lkB ? ' disabled' : '') + '>' + esc(lkB ? L.lkBusy : L.lkGo) + '</button>' + (lk ? '<div role="status" class="text-xs space-y-1.5">' + (lk.list.length ? lk.list.map(function (x) { var w = x.ok && x.msg.length; return '<div class="rounded-lg p-2 ' + (!x.ok ? 'bg-red-50 text-red-700' : w ? 'bg-amber-50 text-amber-900' : 'bg-lime-50 text-lime-800') + '"><b>' + (x.q ? '? ' + esc(L.lkQ) : x.ok ? '✓ ' + esc(L.lkOk) : '✕ ' + esc(L.lkBad)) + '</b> <span dir="ltr" class="break-all">' + esc(x.u.replace(/^https:\/\//, '').slice(0, 90)) + '</span>' + x.msg.map(function (m) { return '<span class="block">' + esc(m) + '</span>'; }).join('') + '</div>'; }).join('') : '<p class="text-ink-600">' + esc(L.lkNo) + '</p>') + (lk.more ? '<p class="text-ink-600">' + esc(fmt(L.lkMore, lk.more)) + '</p>' : '') + '</div>' : '<p class="text-xs text-ink-600">' + esc(L.lkH) + '</p>');
      h += '<label class="flex items-start gap-2 text-xs text-amber-900 bg-amber-50 border border-amber-200 rounded-xl p-2.5"><input type="checkbox" id="ab-cf" class="mt-0.5"' + (errs ? ' disabled' : '') + '><span>' + esc(fmt(L.confirm, P.length, moneyTxt())) + '</span></label>'
        + '<button type="button" id="ab-go" class="btn-primary w-full" disabled>' + esc(done.length ? L.resume : L.go) + '</button>'
        + (errs ? '<p class="text-[11px] text-red-700">' + esc(L.fixFirst) + '</p>' : '');
    }
    box.innerHTML = h + '</section>';
    var cf = document.getElementById('ab-cf'), go = document.getElementById('ab-go');
    if (cf) { cf.checked = ticked && !errs; go.disabled = !cf.checked || running; cf.onchange = function () { mark = moneyTxt(); go.disabled = !cf.checked || running; }; } // تغيّر المبلغ يلغي الموافقة
    if (go) go.onclick = function () { launch(); };
    var lb = document.getElementById('ab-links'); if (lb) lb.onclick = links;
    var v = document.getElementById('ab-validate'); if (v) v.onclick = validate;
    var r = document.getElementById('ab-inflight'); if (r) r.onclick = function () { fxOk(L.markRetryQ, function () { post({ action: 'reset_inflight' }).then(function (j) { if (!j.ok) return aiToast(j.error || L.resetErr); prog.inflight = null; draw(); }).catch(function () { aiToast(L.netErr); }); }); };
  }
  function post(f) { var fd = new FormData(); fd.append('_csrf', A.csrf); fd.append('id', A.id); Object.keys(f).forEach(function (k) { fd.append(k, f[k]); }); return fetch(A.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function validate() {
    running = true; var b = document.getElementById('ab-validate'); b.disabled = true; b.textContent = L.validating;
    Promise.resolve(X.save(true)).then(function (ok) { if (ok === false) { running = false; b.disabled = false; aiToast(L.netErr); draw(); return; } post({ action: 'validate' }).then(function (j) { running = false; if (!j.ok) { aiToast(j.error); draw(); return; } vres = j.results; draw(); }).catch(function () { running = false; draw(); }); });
  }
  function launch(ok0) { ok0 = ok0 === 1; if (running) return;
    if (!ok0) return fxOk(L.lastQ, function () { launch(1); }, { danger: false }); running = true;
    var step = function () {
      post({ action: 'launch_step', confirm_spend: '1' }).then(function (j) {
        if (j.progress) { var P0 = plan(); prog = A.progress = j.progress; (prog.done || []).forEach(function (i) { if (P0[i] && P0[i].ai === 0) D.adSets[P0[i].si].split = true; }); } // بدأت إعلانًا إعلانًا فتكمل كذلك
        if (!j.ok) { running = false; if (j.unknown) prog.inflight = j.step; else if (j.busy) aiToast(j.error); else if (j.step != null) { prog.errors = prog.errors || {}; prog.errors[j.step] = j.error; } else aiToast(j.error); draw(); return; }
        if (j.finished) { running = false; A.state = 'launched'; draw(); return; }
        draw(); setTimeout(step, 400);
      }).catch(function () { running = false; aiToast(L.netErr); setTimeout(function () { location.reload(); }, 1800); });
    };
    Promise.resolve(X.save(true)).then(function (ok) { if (ok === false) { running = false; aiToast(L.netErr); draw(); return; } step(); }); // الإطلاق بعد ما آخر تعديل يتحفظ فعلًا
  }
  window.addEventListener('beforeunload', function (e) { if (running) { e.preventDefault(); e.returnValue = ''; } });
  document.addEventListener('ab:render', function (e) { draw(e.detail && e.detail.issues); });
  draw();
})();

/* نفس الحملة على حسابات تانية: نسخ مستقلة (نسخة واحدة لكل حساب)، ميزانية لكل نسخة، و«أطلق الكل» خطوة بخطوة */
(function () {
  var A = window.AB, go = document.getElementById('ab-mt-go'), out = document.getElementById('ab-mt-out');
  if (!A || !out) return;
  var T = A.mt || {}, rows = [], pending = 0, busyAll = false;
  var esc = function (x) { return String(x == null ? '' : x).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var send = function (f) { var fd = new FormData(); fd.append('_csrf', A.csrf); Object.keys(f).forEach(function (k) { [].concat(f[k]).forEach(function (v) { fd.append(k, v); }); }); return fetch(A.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } }).then(function (r) { return r.json(); }); };
  function rowHtml(m) {
    var locked = !!m.locked;
    return '<div class="flex flex-wrap items-center gap-2 rounded-xl border border-ink-200 px-3 py-2 text-sm" data-mt="' + m.id + '"' + (locked ? ' data-locked="1"' : '') + '><b class="min-w-0 flex-1 truncate">' + esc(m.name) + '</b>' +
      ((locked || m.partial) ? '' : '<label class="inline-flex items-center gap-1 text-[11px] text-ink-500">' + esc(T.budget || '') + ' <input type="text" inputmode="decimal" maxlength="20" aria-label="' + esc((T.budget || '') + ' ' + m.name) + '" class="input !w-24 !py-0.5 !mt-0 text-xs ab-mt-b" value="' + esc(m.budget || '') + '" dir="ltr"> <span dir="ltr">' + esc(m.cur || '') + '</span></label>') +
      (m.curDiff && !locked ? '<span class="text-[11px] text-amber-700">' + esc((T.cur || '%s').replace('%s', m.cur)) + '</span>' : '') +
      (m.stripped ? '<span class="text-[11px] text-amber-700">' + esc(T.stripped || '') + (m.lost ? ' (' + esc(m.lost) + ')' : '') + '</span>' : '') +
      '<span class="ab-mt-st text-[11px] ' + (locked ? 'text-lime-700' : 'text-ink-500') + '">' + esc(locked ? '✓ ' + (T.launchedAlready || '') : m.partial ? (T.partial || '') : (T.ready || '')) + '</span><a class="link text-xs" target="_blank" rel="noopener" href="' + esc(m.url) + '">' + esc(T.open || '') + '</a></div>';
  }
  function confirmText(left) { var sums = {}; left.forEach(function (m) { sums[m.cur] = (sums[m.cur] || 0) + abAmt(m.budget, m.cur); });
    return (T.confirm || '').replace('%s', left.length).replace('%s', Object.keys(sums).map(function (c) { return sums[c].toLocaleString('en-US') + ' ' + c; }).join(' + ')); }
  function draw() {
    var left = rows.filter(function (m) { return !m.locked; }), todo = left.length;
    out.classList.toggle('hidden', !rows.length);
    out.innerHTML = (rows.length ? '<b class="block text-xs text-ink-700">' + esc(T.existing || '') + '</b>' : '') + rows.map(rowHtml).join('') +
      (todo ? '<label class="flex items-center gap-2 text-xs text-ink-700 mt-2"><input type="checkbox" id="ab-mt-ok"> ' + esc(confirmText(left)) + '</label><button type="button" class="btn-primary !text-sm" id="ab-mt-launch" disabled>' + esc(T.launchAll || '') + '</button>' : '');
    var ok = document.getElementById('ab-mt-ok'), lb = document.getElementById('ab-mt-launch');
    if (ok) ok.onchange = function () { lb.disabled = !ok.checked; };
    if (lb) lb.onclick = launchAll;
  }
  // الميزانية: بتتحفظ أول ما تتغير
  out.addEventListener('change', function (e) {
    var inp = e.target.closest('.ab-mt-b'); if (!inp) return;
    var row = inp.closest('[data-mt]'), st = row.querySelector('.ab-mt-st'); pending++; inp.disabled = true;
    send({ action: 'copy_budget', id: row.dataset.mt, amount: inp.value }).then(function (d) {
      pending--; inp.disabled = false;
      if (!d.ok) { row.dataset.bad = '1'; st.textContent = '✗ ' + (d.error || ''); st.className = 'ab-mt-st text-[11px] text-red-600'; return; } delete row.dataset.bad;
      inp.value = d.budget; st.textContent = '✓ ' + (T.saved || ''); st.className = 'ab-mt-st text-[11px] text-lime-700';
      rows.forEach(function (m) { if (String(m.id) === row.dataset.mt) m.budget = d.budget; }); if (!pending && !out.querySelector('[data-bad]') && !busyAll) draw(); // الموافقة تذكر المبالغ الجديدة
    }).catch(function () { pending--; inp.disabled = false; row.dataset.bad = '1'; st.textContent = '✗'; st.className = 'ab-mt-st text-[11px] text-red-600'; });
  });
  function launchAll() {
    var ok = document.getElementById('ab-mt-ok'), lb = document.getElementById('ab-mt-launch');
    if (!ok || !ok.checked || busyAll) return;
    if (rows.some(function (m) { return !m.locked && !m.partial && !(abAmt(m.budget, m.cur) > 0); })) { aiToast(T.noBudget); return; }
    if (pending) { setTimeout(launchAll, 300); return; } // استنى حفظ الميزانية الأول
    var bad = out.querySelector('[data-mt][data-bad]'); if (bad) { aiToast(T.badBudget || 'Budget not saved'); var bi = bad.querySelector('.ab-mt-b'); if (bi) bi.focus(); return; }
    busyAll = true; lb.disabled = true; ok.disabled = true; out.querySelectorAll('.ab-mt-b').forEach(function (x) { x.disabled = true; });
    var list = [].slice.call(out.querySelectorAll('[data-mt]:not([data-locked])')), i = 0, fails = 0;
    var nextProject = function () {
      if (i >= list.length) { busyAll = false; lb.textContent = fails ? (T.doneErr || '').replace('%s', fails) : (T.done || '');
        // ما تعذّر يمكن إعادته من هنا بموافقة جديدة تذكر مبالغ الباقي فقط، دون إعادة تحميل الصفحة
        if (fails) { var L = rows.filter(function (m) { return !m.locked; }); ok.checked = false; ok.disabled = false; ok.nextSibling.textContent = ' ' + confirmText(L); ok.onchange = function () { lb.disabled = !ok.checked; if (ok.checked) lb.textContent = T.launchAll || ''; };
          L.forEach(function (m) { var x = out.querySelector('[data-mt="' + m.id + '"] .ab-mt-b'); if (x) x.disabled = !!m.partial; }); }
        return; }
      var row = list[i++], id = row.dataset.mt, st = row.querySelector('.ab-mt-st'), n = 0;
      st.textContent = T.launching || '…'; st.className = 'ab-mt-st text-[11px] text-brand-700';
      var step = function () {
        send({ action: 'launch_step', id: id, confirm_spend: '1' }).then(function (r) {
          if (r.ok && r.finished) { st.textContent = '✓ ' + (T.launched || ''); st.className = 'ab-mt-st text-[11px] text-lime-700'; row.dataset.locked = '1'; rows.forEach(function (m) { if (String(m.id) === id) m.locked = true; }); return nextProject(); }
          if (r.unknown || (r.progress && (r.progress.done || []).length)) rows.forEach(function (m) { if (String(m.id) === id) m.partial = true; }); // بدأ إرسالها: مبلغها لم يعد يُعدّل من هنا
          if (r.ok && ++n < 1000) return step();
          if (r.unknown || r.busy) { fails++; st.textContent = '? ' + (r.error || T.unknown); st.className = 'ab-mt-st text-[11px] text-amber-800'; return nextProject(); }
          fails++; st.textContent = '✗ ' + (r.error || T.failed || ''); st.className = 'ab-mt-st text-[11px] text-red-600'; nextProject();
        }).catch(function () { fails++; st.textContent = '? ' + (T.unknown || ''); st.className = 'ab-mt-st text-[11px] text-amber-800'; nextProject(); }); // انقطاع: النتيجة مجهولة وليست فشلًا
      };
      step();
    };
    nextProject();
  }
  rows = (window.AB_MT_EXIST || []).slice(); if (rows.length) draw();
  window.addEventListener('beforeunload', function (e) { if (busyAll) { e.preventDefault(); e.returnValue = ''; } });
  if (go) go.onclick = function () {
    var picked = [].slice.call(document.querySelectorAll('.ab-mt:checked:not(:disabled)')).map(function (c) { return c.value; });
    if (!picked.length) { aiToast(T.pick || ''); return; }
    go.disabled = true;
    Promise.resolve(window.ABX ? ABX.save(true) : true).then(function () { return send({ action: 'clone_to', id: A.id, 'targets[]': picked }); }).then(function (d) { // آخر تعديل يُحفظ قبل النسخ
      go.disabled = false; if (!d.ok) { aiToast(d.error || ''); return; }
      document.querySelectorAll('.ab-mt:checked').forEach(function (c) { c.checked = false; c.disabled = true; });
      rows = rows.concat(d.made); draw();
      if (d.skipped && d.skipped.length) aiToast((T.skipped || '%s').replace('%s', d.skipped.join('، ')));
    }).catch(function () { go.disabled = false; aiToast(T.net); });
  };
})();
