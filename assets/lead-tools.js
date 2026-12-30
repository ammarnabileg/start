/* أدوات نافذة العميل (اتنقلت من صفحة العملاء القديمة): نتيجة المكالمة، سبب الخسارة، الصفقات، المهام وخطة المتابعة،
   الإيميل المتتبع، البيانات والحقول المخصصة، الملخص الذكي، الملاحظة الصوتية والإملاء، كشف Apollo، الحذف، وطابور الاتصال */
(function () {
  var LP = window.LeadPopup, C = window.LP; if (!LP || !C || !C.X) return;
  var X = C.X, T = X.T, dl = document.getElementById('pr-dlg'), data = null;
  function $(id) { return document.getElementById(id); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
  function api(d, url) { var f = d instanceof FormData ? d : new FormData(); if (!(d instanceof FormData)) Object.keys(d).forEach(function (k) { [].concat(d[k]).forEach(function (v) { f.append(k, v); }); });
    f.append('_csrf', C.csrf); return fetch(url || X.api, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) { return JSON.parse(t.slice(t.indexOf('{'))); }); }
  function lead() { var r = LP.cur(); return r ? LP.jd(r) : {}; }
  function fail(j) { toast((j && j.error) || T.err, 'error'); }
  function num(v) { return Number(v || 0).toLocaleString(document.documentElement.lang || undefined, { maximumFractionDigits: 2 }); }
  function countUp(el, to) { var from = +(el.dataset.v || 0), t0 = performance.now(); el.dataset.v = to; (function f(t) { var p = Math.min(1, (t - t0) / 600), e = 1 - Math.pow(1 - p, 3); el.textContent = num(from + (to - from) * e); if (p < 1) requestAnimationFrame(f); })(t0); }
  function days(ymd) { if (!ymd) return null; var d = new Date(ymd.slice(0, 10) + 'T00:00:00'), n = new Date(); n.setHours(0, 0, 0, 0); return Math.round((d - n) / 864e5); }
  function busy(b, on) { if (!b) return; b.disabled = on; b.classList.toggle('pd-busy', on); }

  /* ---------- التابات ---------- */
  var tab = 'dt'; try { tab = localStorage.getItem('pd-tab') || 'dt'; } catch (e) {}
  function ink() { var b = dl.querySelector('#pd-tabs [data-pt].on'), k = dl.querySelector('.pd-tabs-ink'); if (!b || !k || !b.offsetWidth) return; var p = b.parentNode, br = b.getBoundingClientRect(), pr = p.getBoundingClientRect();
    k.style.width = br.width + 'px'; k.style.left = (br.left - pr.left + p.scrollLeft) + 'px'; }
  function setTab(k) { tab = k; try { localStorage.setItem('pd-tab', k); } catch (e) {}
    dl.querySelectorAll('#pd-tabs [data-pt]').forEach(function (b) { b.classList.toggle('on', b.dataset.pt === k); b.setAttribute('aria-selected', b.dataset.pt === k); }); var cb = dl.querySelector('#pd-tabs [data-pt].on'); if (cb && cb.scrollIntoView && dl.open) cb.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    var duo = k === 'dt' && matchMedia('(min-width:1100px)').matches, wr = $('pd-p-info').parentNode; wr.classList.toggle('pd-duo', duo); // على الحاسوب: السجل بجانب البيانات
    dl.querySelectorAll('.pd-pane').forEach(function (p) { var on = p.dataset.pane === k || duo && p.dataset.pane === 'ct'; p.classList.toggle('hidden', !on); if (on) { p.classList.remove('pd-in-a'); void p.offsetWidth; p.classList.add('pd-in-a'); } }); ink(); }
  $('pd-tabs').addEventListener('click', function (e) { var b = e.target.closest('[data-pt]'); if (b) setTab(b.dataset.pt); });
  /* ---------- إشارات الشراء (Apollo): وظائف وأخبار الشركة ---------- */
  function sgPaint(j) { var p = $('pd-p-sg'); if (!p) return; var d = j && j.data;
    if (!j || !j.ok) { p.innerHTML = '<p class="text-sm text-ink-500">' + esc((j && j.error) || T.err) + '</p>'; return; }
    if (!d) { p.innerHTML = '<div class="rounded-2xl border border-violet-200 bg-violet-50/50 p-4 text-sm"><p class="text-ink-700 leading-relaxed">' + esc(T.sgIntro) + '</p><p class="text-xs text-ink-500 mt-2" dir="ltr">' + esc(j.domain) + '</p><button type="button" data-sgf class="btn-primary !py-1.5 mt-3">' + ic('spark', 'w-4 h-4') + ' ' + esc(T.sgFetch) + '</button></div>'; return; }
    var o = d.org || {}, li = function (x, sub) { return '<li class="py-2 border-b border-ink-100 last:border-0"><a class="font-medium text-ink-900 hover:text-brand-700" target="_blank" rel="noopener" href="' + esc(x.url || '#') + '">' + esc(x.title) + '</a><div class="text-xs text-ink-500">' + sub + '</div></li>'; };
    p.innerHTML = '<div class="flex flex-wrap items-center gap-2 mb-3"><b class="text-ink-900">' + esc(o.name) + '</b><span class="text-xs text-ink-500">' + esc([o.industry, o.emp ? T.sgEmp.replace('%s', o.emp) : '', o.founded || '', o.funding].filter(Boolean).join(' · ')) + '</span>'
      + (d.jobs.length ? '<span class="rounded-full bg-lime-100 text-lime-800 text-xs font-bold px-2 py-0.5">' + esc(T.sgHiring.replace('%s', d.jobs.length)) + '</span>' : '') + '<button type="button" data-sgf class="ms-auto text-xs link">' + esc(T.sgRefresh) + '</button></div>'
      + (o.tech && o.tech.length ? '<div class="flex flex-wrap gap-1 mb-3">' + o.tech.map(function (t) { return '<span class="rounded-full bg-ink-100 text-ink-700 text-[11px] px-2 py-0.5">' + esc(t) + '</span>'; }).join('') + '</div>' : '')
      + '<h4 class="text-xs font-bold text-ink-500 uppercase mb-1">' + esc(T.sgJobs) + ' (' + d.jobs.length + ')</h4><ul class="mb-4">' + (d.jobs.length ? d.jobs.map(function (x) { return li(x, esc([x.city, x.at].filter(Boolean).join(' · '))); }).join('') : '<li class="text-sm text-ink-400 py-1">' + esc((d.miss || []).indexOf('jobs') > -1 ? T.sgPlan : T.sgNone) + '</li>') + '</ul>'
      + '<h4 class="text-xs font-bold text-ink-500 uppercase mb-1">' + esc(T.sgNews) + ' (' + d.news.length + ')</h4><ul>' + (d.news.length ? d.news.map(function (x) { return li(x, esc([x.at].concat(x.cats || []).filter(Boolean).join(' · ')) + (x.snip ? '<div class="text-ink-600 mt-0.5">' + esc(x.snip) + '</div>' : '')); }).join('') : '<li class="text-sm text-ink-400 py-1">' + esc((d.miss || []).indexOf('news') > -1 ? T.sgPlan : T.sgNone) + '</li>') + '</ul>'
      + '<p class="text-[11px] text-ink-400 mt-3">' + esc(T.sgAt.replace('%s', new Date(d.at * 1000).toLocaleDateString())) + '</p>';
  }
  function sgLoad(fetch) { var d = lead(), p = $('pd-p-sg'); if (!p || !d.id) return; if (!fetch) p.innerHTML = '<div class="h-24 rounded-2xl bg-ink-100 animate-pulse"></div>';
    api(fetch ? { action: 'signals', id: d.id, fetch: 1 } : { action: 'signals', id: d.id }).then(function (j) { sgPaint(j); if (fetch && j.ok && !j.data) toast(T.sgNoPerm, 'error'); }).catch(function () { sgPaint(null); }); }
  if ($('pd-p-sg')) {
    $('pd-tabs').addEventListener('click', function (e) { var b = e.target.closest('[data-pt="sg"]'); if (b) sgLoad(false); });
    $('pd-p-sg').addEventListener('click', function (e) { var b = e.target.closest('[data-sgf]'); if (!b) return; var go = function () { busy(b, true); sgLoad(true); }; if (window.fxOk) fxOk(T.sgCost, go, { danger: false }); else if (confirm(T.sgCost)) go(); });
  }
  function badge(k, n, hot) { var i = dl.querySelector('[data-ptn="' + k + '"]'); if (!i) return; i.textContent = n || ''; i.classList.toggle('hot', !!hot); }

  /* ---------- نتيجة المكالمة ---------- */
  var OCC = { answered: ['#147A4D', 'check'], no_answer: ['#d97706', 'refresh'], busy: ['#d97706', 'pause'], wrong: ['#dc2626', 'x'], later: ['#078248', 'clock'] };
  function ocShow() { var o = $('pd-oc'); setTab('ct');
    o.innerHTML = '<div class="flex items-center gap-2 mb-2"><span class="pd-ring">' + ic('phone', 'w-4 h-4') + '</span><b class="text-sm text-ink-900">' + esc(T.how) + '</b><button type="button" class="ms-auto text-ink-400 hover:text-ink-700" data-oc-x>' + ic('x', 'w-4 h-4') + '</button></div><div class="grid grid-cols-2 sm:grid-cols-5 gap-1.5">' +
      Object.keys(X.oc).map(function (k) { var c = OCC[k] || ['#5C6862', '•']; return '<button type="button" class="pd-ocb" data-oc="' + k + '" style="--c:' + c[0] + '"><b>' + ic(c[1], 'w-4 h-4') + '</b><span>' + esc(X.oc[k]) + '</span></button>'; }).join('') + '</div>';
    o.classList.remove('hidden'); o.classList.remove('pd-in-a'); void o.offsetWidth; o.classList.add('pd-in-a'); }
  var tel = { id: 0, n: '' }; // آخر رقم ضُغط لهذا العميل
  document.addEventListener('click', function (e) { var a = e.target.closest('a[href^="tel:"]'); if (a) tel = { id: a.closest('[data-mk-row]') ? 0 : +lead().id, n: decodeURIComponent(a.getAttribute('href').slice(4)) }; }, true);
  function ocHide() { $('pd-oc').classList.add('hidden'); }
  $('pd-oc').addEventListener('click', function (e) { if (e.target.closest('[data-oc-x]')) return ocHide(); var b = e.target.closest('[data-oc]'); if (!b) return; var ta = $('pd-note-f').b, oc = b.dataset.oc;
    busy(b, true); api({ action: 'log', id: lead().id, kind: 'call', outcome: oc, num: tel.id && tel.id === +lead().id ? tel.n : '', body: ta.value.trim() }).then(function (j) { busy(b, false); if (!j.ok) return fail(j);
      ta.value = ''; ocHide(); toast(j.keep || T.saved); LP.touched(LP.cur()); LP.refresh().then(function () { if (Q.on) qAuto(); }); }).catch(function () { busy(b, false); fail(); }); });
  // أي اتصال (زرار المكالمة، كارت الاتصال، أو C) بيسأل عن النتيجة بدل ما يتسجل أعمى
  dl.addEventListener('click', function (e) { var qa = e.target.closest('[data-qa]'); if (qa) { var inp = $('pd-p-tk').querySelector('[data-tform] input[name=note]'); if (inp) { inp.value = qa.dataset.qa + (inp.value ? ' · ' + inp.value.replace(/^[^·\u2014]*[·\u2014]\s*/, '') : ': '); inp.focus(); } return; }
    if (e.target.closest('[data-kind="call"]')) { e.stopImmediatePropagation(); e.preventDefault(); return ocShow(); }
    var a = e.target.closest('#pd-contact a[data-log="call"]'); if (a && !e.target.closest('[data-copy]')) { e.stopPropagation(); setTimeout(ocShow, 300); }
    var s = e.target.closest('[data-stg="lost"]'); if (s && lead().stage !== 'lost') { e.stopImmediatePropagation(); $('pd-lost').classList.remove('hidden'); }
  }, true);

  /* ---------- سبب الخسارة ---------- */
  $('pd-lost').addEventListener('click', function (e) { if (e.target.closest('[data-lr-x]')) return this.classList.add('hidden'); var b = e.target.closest('[data-lr]'); if (!b) return; var p = this;
    busy(b, true); api({ action: 'bulk', op: 'stage', stage: 'lost', lost_reason: b.dataset.lr, 'ids[]': lead().id }).then(function (j) { busy(b, false); if (!j.ok) return fail(j); p.classList.add('hidden'); toast(T.saved); LP.refresh(); }).catch(function () { busy(b, false); fail(); }); });

  /* ---------- الملخص الذكي ---------- */
  function intelPaint(it, d) { var el = $('pd-intel'); if (!it || !it.summary) { el.innerHTML = ''; return; }
    el.innerHTML = '<details class="pd-intel"' + (sessionStorage.getItem('pd-intel') === '0' ? '' : ' open') + '><summary>' + ic('spark', 'w-4 h-4 text-violet-600') + '<b>' + esc(T.intel) + '</b><span class="truncate">' + esc(it.summary) + '</span></summary>' +
      (it.best ? '<p class="mt-2 text-xs text-ink-600">' + ic('clock', 'w-3.5 h-3.5 inline') + ' ' + esc(T.best) + ': <b class="text-ink-900">' + esc(it.best) + '</b></p>' : '') +
      (it.first ? '<div class="mt-2"><span class="text-[11px] text-ink-500">' + esc(T.first) + '</span><p class="pd-first" contenteditable dir="auto">' + esc(it.first) + '</p><div class="flex gap-1.5 mt-1.5">' +
        (d.wa ? '<button type="button" class="pd-mini" data-fm="wa">' + ic('chat', 'w-3.5 h-3.5') + esc(T.useWa) + '</button>' : '') + '<button type="button" class="pd-mini" data-fm="copy">' + ic('copy', 'w-3.5 h-3.5') + esc(T.copy) + '</button></div></div>' : '') + '</details>';
    el.querySelector('details').addEventListener('toggle', function () { try { sessionStorage.setItem('pd-intel', this.open ? '1' : '0'); } catch (e) {} }); }
  $('pd-intel').addEventListener('click', function (e) { var b = e.target.closest('[data-fm]'); if (!b) return; var t = this.querySelector('.pd-first').innerText.trim(), d = lead();
    if (b.dataset.fm === 'copy') { if (navigator.clipboard) navigator.clipboard.writeText(t); toast(T.copied); return; }
    window.open('https://wa.me/' + d.wa + '?text=' + encodeURIComponent(t), '_blank', 'noopener'); api({ action: 'log', id: d.id, kind: 'wa', body: t }).then(function (j) { if (!j.ok) return fail(j); LP.refresh(); }).catch(function () { fail(); }); });

  /* ---------- الصفقات ---------- */
  var lastId = 0; dl.addEventListener('close', function () { lastId = 0; }); // حفظ صفقة يعيد فتح النافذة نفسها: يبقى التبويب
  var SC = { open: '#078248', won: '#147A4D', lost: '#dc2626', skip: '#5C6862' }, O = T.ox;
  function dForm(d) { var f = function (n, l, v, x) { return '<label class="block"><span class="label">' + esc(l) + '</span><input name="' + n + '" class="input !mt-0 text-sm" value="' + esc(v) + '" ' + (x || 'dir="ltr"') + '></label>'; };
    return '<form class="ox-f" data-dform="' + (d.id || 0) + '" data-no-ajax novalidate>' + f('title', O.title, d.title || '', 'dir="auto" maxlength="190"') + '<div>' + f('our_ref', O.our, d.our || '', 'dir="ltr" maxlength="120"') + f('ref', O.ref, d.ref || '', 'dir="ltr" maxlength="120"') + f('value', T.value, d.value || '', 'dir="ltr" inputmode="decimal"') + f('close_at', O.close, d.close || '', 'type="date"') + '</div>' + f('phase', O.phase, d.phase || '', 'dir="auto" maxlength="60"') +
      '<label class="block"><span class="label">' + esc(O.note) + '</span><textarea name="note" class="input !mt-0 text-sm" rows="2" maxlength="4000" dir="auto">' + esc(d.note || '') + '</textarea></label><p class="text-xs text-red-600" role="alert" hidden></p><div class="ox-a"><button class="btn-primary !py-1.5 !text-xs">' + esc(O.save) + '</button><button type="button" class="btn-ghost !py-1.5 !text-xs" data-dcx>' + esc(O.cancel) + '</button></div></form>'; }
  function dupHtml(d) { return (d.dup || []).map(function (x) { return '<div class="ox-w"><span>' + (x.lead ? esc(O.dup).replace('%s', '<bdi>' + esc(x.t) + '</bdi>') : esc(O.dup2)) + '</span>' + (x.lead && x.lead !== +lead().id ? '<button type="button" data-dgo="' + x.lead + '">' + esc(O.go) + '</button>' : '') + '</div>'; }).join(''); }
  function dealsPaint(ds) { var p = $('pd-p-dl'), by = function (k) { return ds.filter(function (d) { return k.indexOf(d.status) > -1; }); }, sum = function (a) { return a.reduce(function (n, d) { return n + d.value; }, 0); }, sb = data && data.sib || [], op = by(['open']), wn = by(['won']);
    var meta = function (l, v) { return v ? '<span>' + esc(l) + ' <bdi>' + esc(v) + '</bdi></span>' : ''; }, dm = function (x) { return x ? x.split('-').reverse().join('/') : ''; };
    p.innerHTML = '<div class="ox">' + (ds.length ? '<div class="ox-sum">' + [[ds.length, O.all], [op.length, O.open, sum(op)], [wn.length, O.won, sum(wn)], [by(['lost', 'skip']).length, O.off]].map(function (x) { return '<div><b>' + num(x[0]) + '</b><small>' + esc(x[1]) + (x[2] ? ' · <bdi>' + num(x[2]) + '</bdi>' : '') + '</small></div>'; }).join('') + '</div>' : '') +
      '<div class="ox-h"><b>' + esc(O.log) + '</b><button type="button" class="btn-primary !py-1.5 !text-xs" data-dadd>' + ic('plus', 'w-4 h-4') + esc(O.add) + '</button></div><div data-dnew hidden></div>' +
      (ds.length ? ds.map(function (d) { var n = days(d.close), due = d.status === 'open' && n !== null ? (n < 0 ? '<span class="pd-due late">' + esc(T.late.replace('%s', -n)) + '</span>' : '<span class="pd-due' + (n <= 7 ? ' soon' : '') + '">' + esc(n === 0 ? T.today : T.inDays.replace('%s', n)) + '</span>') : '';
        return '<div class="pd-deal ox-c" data-deal="' + d.id + '" style="--c:' + SC[d.status] + '"><div class="flex items-start gap-2"><div class="min-w-0 flex-1"><b class="block text-sm text-ink-900 break-words" dir="auto">' + esc(d.title) + '</b>' + due + '</div><input class="pd-dval" data-dval value="' + esc(d.value) + '" inputmode="decimal" dir="ltr" aria-label="' + esc(T.value) + '"><button type="button" class="pd-dx" data-ddel aria-label="' + esc(T.sure) + '" title="' + esc(T.sure) + '">' + ic('trash', 'w-4 h-4') + '</button></div>' +
          '<div class="ox-m">' + meta(O.our, d.our) + meta(O.ref, d.ref) + meta(O.close, dm(d.close)) + meta(O.end, d.end) + (d.phase ? '<span dir="auto">' + esc(d.phase) + '</span>' : '') + '</div>' + (d.note ? '<p class="ox-n" dir="auto">' + esc(d.note) + '</p>' : '') + dupHtml(d) +
          '<div class="pd-seg">' + Object.keys(X.dealSt).map(function (k) { return '<button type="button" data-dst="' + k + '" aria-pressed="' + (d.status === k) + '"' + (d.status === k ? ' class="on"' : '') + ' style="--c:' + SC[k] + '">' + esc(X.dealSt[k]) + '</button>'; }).join('') + '</div><div class="ox-m ox-k"><button type="button" data-ded>' + esc(O.edit) + '</button><button type="button" data-dmv>' + esc(O.mv) + '</button><a target="_blank" rel="noopener" href="' + esc(X.doc) + d.id + (d.status === 'won' ? '&t=invoice' : '') + '">' + esc(d.status === 'won' ? T.docI : T.docQ) + '</a></div><div data-dx hidden></div></div>'; }).join('')
        : '<div class="pd-empty">' + ic('wallet', 'w-8 h-8') + '<p>' + esc(T.noDeals) + '</p></div>') +
      (sb.length ? '<div class="ox-h"><b>' + esc(O.sib) + '</b><span>' + num(sb.length) + '</span></div>' + sb.map(function (d) { return '<div class="ox-c pd-deal" style="--c:' + SC[d.status] + '"><div class="flex items-start gap-2"><b class="flex-1 text-sm text-ink-900 break-words" dir="auto">' + esc(d.title) + '</b>' + (d.value ? '<b class="text-sm"><bdi>' + num(d.value) + '</bdi></b>' : '') + '<span class="ox-p">' + esc(X.dealSt[d.status] || '') + '</span></div><div class="ox-m ox-k">' + meta(O.our, d.our) + '<span>' + esc(O.who).replace('%s', '<bdi>' + esc(d.n) + '</bdi>') + '</span><button type="button" data-dgo="' + d.lead + '">' + esc(O.go) + '</button></div></div>'; }).join('') : '') + '</div>';
    badge('dl', op.length); }
  function dealPost(o, force) { if (force) o.force = 1; return api(o).then(function (j) { if (j.ok || !j.dup || force) return j; var x = j.dup[0], m = (x.lead ? O.dup.replace('%s', x.t + (x.n ? ' · ' + x.n : '')) : O.dup2) + ' ' + O.dupq;
    return (window.fxAsk ? fxAsk(m, { danger: false }) : Promise.resolve(false)).then(function (y) { return y ? dealPost(o, true) : { ok: false, stop: 1 }; }); }); }
  function dealSave(id, patch) { var d = (data.deals || []).filter(function (x) { return x.id === id; })[0] || {}; var o = { action: 'deal_save', id: lead().id, deal: id || 0, title: d.title || '', value: d.value || 0, status: d.status || 'open', close_at: d.close || '' };
    Object.keys(patch).forEach(function (k) { o[k] = patch[k]; }); return dealPost(o).then(function (j) { if (!j.ok) { if (!j.stop && !patch.title) fail(j); return j; }
      if (patch.status === 'won') { LP.confetti(); } LP.refresh(); return j; }); }
  $('pd-p-dl').addEventListener('click', function (e) { var p = this, nw = p.querySelector('[data-dnew]'), go = e.target.closest('[data-dgo]'); if (go) return LP.openId(+go.dataset.dgo);
    if (e.target.closest('[data-dadd]')) { nw.hidden = !nw.hidden; if (!nw.hidden) { nw.innerHTML = dForm({}); nw.querySelector('[name=title]').focus(); } else nw.innerHTML = ''; return; }
    var cx = e.target.closest('[data-dcx]'); if (cx) { var w = cx.closest('[data-dx],[data-dnew]'); w.hidden = true; w.innerHTML = ''; return; }
    var card = e.target.closest('[data-deal]'); if (!card) return; var id = +card.dataset.deal, s = e.target.closest('[data-dst]'), bx = card.querySelector('[data-dx]'), d = (data.deals || []).filter(function (x) { return x.id === id; })[0] || {};
    if (e.target.closest('[data-ded]')) { bx.innerHTML = dForm(d); bx.hidden = false; bx.querySelector('[name=title]').focus(); return; }
    if (e.target.closest('[data-dmv]')) { bx.innerHTML = '<div class="ox-f"><input class="input !mt-0 text-sm" data-dq dir="auto" aria-label="' + esc(O.find) + '" placeholder="' + esc(O.find) + '"><div class="ox-r" data-dr role="status"></div><div class="ox-a"><button type="button" class="btn-ghost !py-1.5 !text-xs" data-dcx>' + esc(O.cancel) + '</button></div></div>'; bx.hidden = false; bx.querySelector('input').focus(); return; }
    var to = e.target.closest('[data-dto]'); if (to) { var mv = function () { api({ action: 'deal_move', id: lead().id, deal: id, to: to.dataset.dto }).then(function (j) { if (!j.ok) return fail(j); toast(O.mvd); LP.refresh(); }).catch(function () { fail(); }); }; if (window.fxAsk) fxAsk(O.mvq.replace('%1$s', d.title).replace('%2$s', to.dataset.n), { danger: false }).then(function (y) { if (y) mv(); }); return; }
    if (s && !s.classList.contains('on')) { card.querySelectorAll('[data-dst]').forEach(function (x) { x.classList.toggle('on', x === s); }); card.style.setProperty('--c', SC[s.dataset.dst]); dealSave(id, { status: s.dataset.dst }); }
    var x = e.target.closest('[data-ddel]'); if (x) { if (!x.classList.contains('arm')) { x.classList.add('arm'); x.title = T.delSure; setTimeout(function () { x.classList.remove('arm'); }, 2500); return; }
      card.classList.add('pd-out'); api({ action: 'deal_del', id: lead().id, deal: id }).then(function (j) { if (!j.ok) return fail(j); LP.refresh(); }); } });
  var dqT; $('pd-p-dl').addEventListener('input', function (e) { var i = e.target.closest('[data-dq]'); if (!i) return; clearTimeout(dqT); dqT = setTimeout(function () { var q = i.value.trim(), r = i.parentNode.querySelector('[data-dr]'); if (q.length < 2) { r.innerHTML = ''; return; }
    fetch(C.selfUrl + '&ajax=pick&not=' + lead().id + '&q=' + encodeURIComponent(q), { credentials: 'same-origin' }).then(function (x) { return x.text(); }).then(function (t) { var j = JSON.parse(t.slice(t.indexOf('{'))); if (i.value.trim() !== q) return; r.innerHTML = j.rows.length ? j.rows.map(function (x) { return '<button type="button" data-dto="' + x.id + '" data-n="' + esc(x.n) + '"><b dir="auto">' + esc(x.n) + '</b> <small dir="auto">' + esc(x.c) + '</small></button>'; }).join('') : '<p>' + esc(O.none) + '</p>'; }).catch(function () { fail(); }); }, 250); });
  $('pd-p-dl').addEventListener('change', function (e) { var v = e.target.closest('[data-dval]'); if (!v) return; var id = +v.closest('[data-deal]').dataset.deal; dealSave(id, { value: v.value }).then(function (j) { if (j && j.ok) v.classList.add('pd-ok'); }); });
  $('pd-p-dl').addEventListener('submit', function (e) { e.preventDefault(); e.stopPropagation(); var f = e.target, b = f.querySelector('.btn-primary'), er = f.querySelector('[role=alert]'), o = {}; if (b.disabled) return; ['title', 'our_ref', 'ref', 'value', 'close_at', 'phase', 'note'].forEach(function (k) { o[k] = f.elements[k].value; }); er.hidden = true; busy(b, true);
    dealSave(+f.dataset.dform, o).then(function (j) { busy(b, false); if (!j.ok) { if (!j.stop) { er.textContent = j.error || T.err; er.hidden = false; } return; } toast(T.saved); }).catch(function () { busy(b, false); fail(); }); });
  /* مواعيد مكتوبة في الملاحظات: تصبح مهامًا بضغطة، والإخفاء على هذا الجهاز */
  function ndHid() { try { return JSON.parse(localStorage.getItem('pd-nd') || '[]'); } catch (e) { return []; } }
  function ndPaint(l) { var h = ndHid(); l = (l || []).filter(function (x) { return h.indexOf(x.k) < 0; }); if (!l.length) return;
    $('pd-p-tk').insertAdjacentHTML('beforeend', '<section class="pd-card !p-4 mt-3"><div class="ox"><div class="ox-h"><b>' + esc(O.nd) + '</b><span>' + num(l.length) + '</span></div>' + l.map(function (x) { return '<div class="ox-d" data-nd="' + x.k + '" data-d="' + x.d + '"><div><b dir="auto">' + esc(x.t) + '</b><small>' + (x.f ? esc(O.from).replace('%s', '<bdi>' + esc(x.f) + '</bdi>') + ' · ' : '') + esc((x.old ? O.was : O.at)).replace('%s', '<bdi dir="ltr">' + esc(x.s) + '</bdi>') + '</small></div><p class="ox-a">' + (x.old ? '<button type="button" class="btn-ghost !py-1.5 !text-xs" data-ndt>' + esc(O.tom) + '</button><button type="button" class="btn-ghost !py-1.5 !text-xs" data-ndo>' + esc(O.oth) + '</button>' : '<button type="button" class="btn-primary !py-1.5 !text-xs" data-ndy>' + esc(O.task) + '</button>') + '<button type="button" class="btn-ghost !py-1.5 !text-xs" data-ndh>' + esc(O.hide) + '</button></p></div>'; }).join('') + '</div></section>'); }
  function ndTask(r, day, b) { busy(b, true); api({ action: 'task_add', title: r.querySelector('b').textContent, due: day + 'T10:00', user: X.me, lead: lead().id }).then(function (j) { busy(b, false); if (!j.ok) return fail(j); toast(O.ok); LP.reload(); }).catch(function () { busy(b, false); fail(); }); }
  $('pd-p-tk').addEventListener('click', function (e) { var r = e.target.closest('[data-nd]'), b = e.target.closest('button'); if (!r || !b) return;
    if ('ndy' in b.dataset) ndTask(r, r.dataset.d, b);
    else if ('ndt' in b.dataset) { var d = new Date(), z = function (n) { return (n < 10 ? '0' : '') + n; }; d.setDate(d.getDate() + 1); ndTask(r, d.getFullYear() + '-' + z(d.getMonth() + 1) + '-' + z(d.getDate()), b); }
    else if ('ndo' in b.dataset) { b.insertAdjacentHTML('afterend', '<input type="date" class="input !mt-0 !w-auto text-sm" data-ndi aria-label="' + esc(O.oth) + '">'); b.remove(); }
    else if ('ndh' in b.dataset) { try { localStorage.setItem('pd-nd', JSON.stringify(ndHid().concat(r.dataset.nd).slice(-300))); } catch (x) {} r.remove(); } });
  $('pd-p-tk').addEventListener('change', function (e) { if (e.target.matches('[data-ndi]') && e.target.value) ndTask(e.target.closest('[data-nd]'), e.target.value, null); });

  /* ---------- المهام وخطة المتابعة ---------- */
  var CHI = { email: 'mail', wa: 'chat', call: 'phone', task: 'check' };
  function tkPaint(run, tasks) { var p = $('pd-p-tk'), h = '<section class="pd-card !p-4"><div class="flex items-center gap-2 mb-2">' + ic('refresh', 'w-4 h-4 text-sky-600') + '<b class="text-sm text-ink-900">' + esc(T.plan) + '</b></div>';
    if (run) { h += '<div class="pd-run' + (run.state === 'due' ? ' due' : '') + '"><div class="flex items-center gap-2"><b class="text-ink-900">' + esc(run.plan) + '</b><span class="ms-auto text-[11px] text-ink-500">' + esc(T.step.replace('%s', run.step + 1).replace('%s', run.n)) + '</span></div>' +
        '<div class="pd-steps">' + Array.apply(null, Array(run.n)).map(function (_, i) { return '<i class="' + (i < run.step ? 'done' : i === run.step ? 'now' : '') + '"></i>'; }).join('') + '</div>' +
        '<div class="flex items-start gap-2 mt-2"><span class="pd-chi">' + ic(CHI[run.ch] || 'dots', 'w-4 h-4') + '</span><div class="min-w-0 flex-1 text-sm">' + (run.subject ? '<b class="block text-ink-900">' + esc(run.subject) + '</b>' : '') + '<p class="text-ink-700 whitespace-pre-line break-words" dir="auto">' + esc(run.text) + '</p>' + (run.due ? '<span class="text-[11px] text-ink-500">' + esc(T.dueAt) + ': ' + esc(run.due.slice(0, 16)) + '</span>' : '') + (run.err ? '<p class="text-[11px] text-red-600">' + esc(run.err) + '</p>' : '') + '</div></div>' +
        '<div class="flex flex-wrap gap-1.5 mt-3">' + (run.ch === 'wa' && lead().wa ? '<button type="button" class="btn-primary !py-1.5 !text-xs" data-pl="wa">' + ic('chat', 'w-4 h-4') + esc(T.sendWa) + '</button>' : '<button type="button" class="btn-primary !py-1.5 !text-xs" data-pl="plan_do">' + esc(T.done) + '</button>') +
        '<button type="button" class="btn-ghost !py-1.5 !text-xs" data-pl="plan_skip">' + esc(T.skip) + '</button><button type="button" class="btn-ghost !py-1.5 !text-xs !text-red-600 ms-auto" data-pl="plan_stop">' + esc(T.stop) + '</button></div></div>'; }
    else if ((X.plans || []).length) h += '<p class="text-xs text-ink-500 mb-2">' + esc(T.noPlan) + '</p><div class="grid gap-1.5">' + X.plans.map(function (pl) { return '<button type="button" class="pd-plan" data-pstart="' + pl.id + '"><b>' + esc(pl.name) + '</b><span class="flex gap-1">' + pl.steps.map(function (c) { return '<i title="' + esc(X.chans[c] || c) + '">' + ic(CHI[c] || 'dots', 'w-3 h-3') + '</i>'; }).join('') + '</span><em>' + esc(T.start) + ' ←</em></button>'; }).join('') + '</div>';
    else h += '<p class="text-xs text-ink-500">' + esc(T.noPlans) + ' <a class="link" href="' + esc(X.settings) + '">' + ic('chevron-left', 'w-3 h-3 inline') + '</a></p>';
    h += '</section><section class="pd-card !p-4 mt-3"><div class="flex items-center gap-2 mb-2">' + ic('check', 'w-4 h-4 text-lime-600') + '<b class="text-sm text-ink-900">' + esc(T.tasks) + '</b><span class="text-[11px] text-ink-400">' + (tasks.length || '') + '</span></div>' +
      '<div class="pd-qa">' + (document.documentElement.lang === 'ar' ? [['phone', 'اتصلت'], ['chat', 'واتساب'], ['mail', 'إيميل'], ['calendar', 'اجتماع'], ['x', 'مردّش']] : [['phone', 'Called'], ['chat', 'WhatsApp'], ['mail', 'Email'], ['calendar', 'Meeting'], ['x', 'No answer']]).map(function (q) { return '<button type="button" data-qa="' + esc(q[1]) + '">' + ic(q[0], 'w-3.5 h-3.5') + esc(q[1]) + '</button>'; }).join('') + '</div><form class="pd-tform pd-qf" data-tform data-no-ajax><input name="note" dir="auto" autocomplete="off" placeholder="' + esc(T.xNote || T.noteQ) + '"><div class="pd-qrow"><input type="datetime-local" data-dp-now name="at" title="' + esc(T.nextL) + '"><span data-stslot></span></div>' +
      '<div class="pd-unext hidden">' + ic('check', 'w-4 h-4') + '<input name="title" dir="auto" placeholder="' + esc(T.taskPh) + '"></div>' +
      '<div class="flex items-center gap-1.5 mt-1.5"><button type="button" class="pd-tadd" data-tadd>' + ic('plus', 'w-3.5 h-3.5') + esc(T.addTask) + '</button><button class="btn-primary pd-qsave">' + ic('check', 'w-4 h-4') + esc(T.xSave || T.saveUpd) + '</button></div></form><ul class="space-y-1.5 mt-3">' +
      (tasks.length ? tasks.map(function (t) { return '<li class="pd-task cp-pop" data-task="' + t.id + '"><button type="button" class="pd-tick" data-tdone aria-label="✓"></button><div class="min-w-0 flex-1"><span class="block text-sm text-ink-900 break-words" dir="auto">' + esc(t.title) + '</span><small class="' + (t.over ? 'text-red-600 font-semibold' : 'text-ink-500') + '">' + esc([t.due, t.who].filter(Boolean).join(' · ')) + '</small></div></li>'; }).join('') : '<li class="text-xs text-ink-400 py-2.5 px-4">' + esc(T.noTasks) + '</li>') + '</ul></section>';
    // المتابعة أولًا (مثبتة فوق المهام)، والخطة تحت؛ ولو مفيش خطط مابنعرضش كارت فاضي
    var parts = h.split('</section><section class="pd-card !p-4 mt-3">'), planH = parts[0] + '</section>', taskH = '<section class="pd-card !p-4">' + parts[1];
    var L0 = lead(); L0.next = L0.next || (L0.next_at || '').replace('T', ' '); var pin = L0.next && !tasks.some(function (t) { return t.title === L0.next_note; }) ? '<li class="pd-task pd-pin' + (L0.due ? ' over' : '') + '"><button type="button" class="pd-tick" data-nclear aria-label="✓"></button><div class="min-w-0 flex-1"><span class="block text-sm text-ink-900" dir="auto">' + ic('pin', 'w-3.5 h-3.5 inline -mt-0.5 text-brand-600') + ' ' + esc(L0.next_note || T.follow) + '</span><small class="' + (L0.due ? 'text-red-600 font-semibold' : 'text-ink-500') + '">' + esc(L0.next) + '</small></div></li>' : '';
    // حالة العميل جوه نفس الفورم: تختار المرحلة والخطوة الجاية في مكان واحد
    var cs = L0.stage, opts = [].map.call(document.querySelectorAll('#pd-stages [data-stg]:not([hidden])'), function (b) { return '<option value="' + b.dataset.stg + '"' + (b.dataset.stg === cs ? ' selected' : '') + '>' + esc(b.textContent) + '</option>'; }).join('');
    taskH = taskH.replace('<span data-stslot></span>', '<select id="pd-stg-sel" name="stage" title="' + esc(T.stageL) + '" class="' + (cs === 'won' ? 'won' : cs === 'lost' ? 'lost' : '') + '">' + opts + '</select>');
    taskH = taskH.replace('<ul class="space-y-1.5 mt-3">', '<ul class="space-y-1.5 mt-3">' + pin); if (pin) taskH = taskH.replace('<li class="text-xs text-ink-400 py-2">' + esc(T.noTasks) + '</li>', '');
    h = taskH; // خطط المتابعة اتشالت: كارت المهام بس
    p.innerHTML = h;
    // الفورم بلوك واحد متصل: المسؤول جنب الحالة، والمهام لازقة تحت الفورم
    var tf = p.querySelector('[data-tform]'); if (tf) { var us = tf.querySelector('select[name=user]'), sr = tf.querySelector('.pd-stsel'); if (us && sr) { us.className = 'pd-usel'; sr.appendChild(us); }
      var ul = tf.parentNode.querySelector('ul'); if (ul) { ul.className = 'pd-tlist'; if (!ul.children.length) ul.remove(); } }
    badge('tk', tasks.length + (run ? 1 : 0), (run && run.state === 'due') || tasks.some(function (t) { return t.over; })); }
  $('pd-p-tk').addEventListener('click', function (e) { var d = lead(), b;
    if ((b = e.target.closest('[data-nclear]'))) { var li0 = b.closest('li'); li0.classList.add('done'); api({ action: 'next_quick', when: 'none', id: lead().id, lead: lead().id }).then(function (j) { if (!j.ok) { li0.classList.remove('done'); return fail(j); } setTimeout(function () { LP.reload(); }, 300); }).catch(function () { li0.classList.remove('done'); fail(); }); return; }
    if ((b = e.target.closest('[data-tdone]'))) { var li = b.closest('[data-task]'); li.classList.add('done'); api({ action: 'task_done', task: li.dataset.task }).then(function (j) { if (!j.ok) { li.classList.remove('done'); return fail(j); } setTimeout(function () { LP.reload(); }, 450); setTimeout(function () { li.classList.add('pd-out'); setTimeout(LP.reload, 300); }, 500); }).catch(function () { li.classList.remove('done'); fail(); }); } });
  $('pd-p-tk').addEventListener('change', function (e) { var t = e.target;
    if (t.name === 'due') { var at = t.form.querySelector('[name=at]'); if (at) at.value = ''; }
    if (t.name === 'at' && t.value) [].forEach.call(t.form.querySelectorAll('[name=due]'), function (r) { r.checked = false; });
    if (t.id === 'pd-stg-sel') t.className = t.value === 'won' ? 'won' : t.value === 'lost' ? 'lost' : ''; });
  $('pd-p-tk').addEventListener('click', function (e) { var b = e.target.closest('[data-atb]'); if (!b) return; var f = b.closest('form'), i = f.at; b.classList.add('hidden'); i.classList.remove('hidden'); f.querySelectorAll('[name=due]').forEach(function (r) { r.checked = false; }); try { i.showPicker(); } catch (x) { i.focus(); } });
  $('pd-p-tk').addEventListener('click', function (e) { var x0 = e.target.closest('[data-trm]'); if (x0) { var rw = x0.closest('.pd-unext'), ff = rw.closest('form'); if (ff.querySelectorAll('.pd-unext').length > 1) rw.remove(); else { rw.classList.add('hidden'); rw.querySelector('input').value = ''; } return; }
    var b = e.target.closest('[data-tadd]'); if (!b) return; var f = b.closest('form'), first = f.querySelector('.pd-unext');
    if (first.classList.contains('hidden')) { first.classList.remove('hidden'); if (!first.querySelector('[data-trm]')) first.insertAdjacentHTML('beforeend', '<button type="button" class="pd-trm" data-trm>' + ic('x', 'w-3.5 h-3.5') + '</button>'); first.querySelector('input').focus(); return; }
    var all = f.querySelectorAll('.pd-unext'), last = all[all.length - 1], c = last.cloneNode(true); c.querySelector('input').value = ''; last.after(c); c.querySelector('input').focus(); });
  // التحديث: بيسجّل اللي حصل + الحالة + موعد المتابعة الجاية؛ والمهمة اختيارية بنفس الموعد
  $('pd-p-tk').addEventListener('submit', function (e) { e.preventDefault(); var f = e.target, b = f.querySelector('button.btn-primary'), dv = (f.querySelector('[name=due]:checked') || {}).value, due = '';
    var L0 = lead(), st = f.stage ? f.stage.value : L0.stage, note = (f.note && f.note.value || '').trim(), tks = [].map.call(f.querySelectorAll('.pd-unext input'), function (i) { return i.value.trim(); }).filter(Boolean), nx = tks[0] || '';
    if (f.at && f.at.value) due = f.at.value; else if (dv !== '' && dv != null) { var dt = new Date(); dt.setDate(dt.getDate() + +dv); dt.setHours(dv === '0' ? Math.max(dt.getHours() + 1, 16) : 11, 0, 0, 0); var p = function (n) { return (n < 10 ? '0' : '') + n; }; due = dt.getFullYear() + '-' + p(dt.getMonth() + 1) + '-' + p(dt.getDate()) + 'T' + p(dt.getHours()) + ':00'; }
    if (st === 'won' || st === 'lost') due = '';
    if (st === L0.stage && !note && !nx && !due) { (f.note || f.title).focus(); return toast(T.updEmpty, 'error'); }
    var jobs = [];
    if (st !== L0.stage) { var sb = document.querySelector('#pd-stages [data-stg="' + st + '"]'); if (sb) sb.click(); }
    if (note) jobs.push(LP.log ? LP.log(LP.cur(), 'note', note) : api({ action: 'log', id: L0.id, kind: 'note', body: note }));
    if (due && LP.setNext) jobs.push(LP.setNext([L0.id], 'at', { at: due, note: nx || note.slice(0, 200) }).then(function (j) { if (j && j.ok && LP.rowNext && LP.cur()) LP.rowNext(LP.cur(), j); return j; }));
    else if (dv === '' && f.querySelector('[name=due]:checked') && L0.next && LP.setNext) jobs.push(LP.setNext([L0.id], 'none'));
    tks.forEach(function (t1) { jobs.push(api({ action: 'task_add', title: t1, due: due, user: f.user ? f.user.value : X.me, lead: L0.id })); });
    busy(b, true); Promise.all(jobs).then(function (rs) { busy(b, false); if (rs.some(function (j) { return j && j.ok === false; })) return fail(rs.filter(function (j) { return j && j.ok === false; })[0]); toast(T.saved); LP.reload(); }).catch(function () { busy(b, false); fail(); }); });

  /* ---------- الإيميل ---------- */
  var VARS = ['{name}', '{company}', '{me}', '{book}'];
  function fill(t) { var d = lead(); return t.replace(/\{name\}/g, fxFirst(d.name)).replace(/\{company\}/g, d.company || '').replace(/\{me\}/g, C.L.me || '').replace(/\{book\}/g, C.L.book || ''); }
  function emPaint(mails) { var p = $('pd-p-em'), d = lead(), keep = p.querySelector('[data-ef]'), sv = keep ? { s: keep.subject.value, b: keep.body.value } : null;
    if (!d.email) { p.innerHTML = '<div class="pd-empty">' + ic('mail', 'w-8 h-8') + '<p>' + esc(T.noEmail) + '</p></div>'; badge('em', 0); return; }
    if (C.L.smtpOk === false) { p.innerHTML = '<div class="pd-lock"><div class="pd-lock-bg" aria-hidden="true"><i></i><i></i><i class="t"></i><i></i></div><div class="pd-lock-c"><div class="pd-lock-card"><span class="pd-lock-ic"><svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="11" rx="2.5"/><path d="M8 10V7a4 4 0 018 0v3"/></svg></span><b>' + esc(C.L.lockT) + '</b><p>' + esc(C.L.canConn ? C.L.lockD : C.L.lockD2) + '</p>' + (C.L.canConn ? '<a href="' + esc(C.L.connUrl) + '">' + ic('mail', 'w-4 h-4') + esc(C.L.lockB) + '</a>' : '') + '</div></div></div>'; badge('em', mails.length); return; } // مفيش إيميل متوصل: بطاقة ربط بدل فورم هيفشل
    p.innerHTML = (data.unsub ? '<p class="rounded-xl bg-amber-50 text-amber-800 text-xs p-2 mb-2">' + esc(T.unsub) + '</p>' : '') +
      '<form class="pd-ef" data-ef data-no-ajax><div class="flex items-center gap-2 text-xs text-ink-500 mb-1.5">' + ic('mail', 'w-3.5 h-3.5') + '<span dir="ltr" class="truncate">' + esc(d.email) + '</span></div>' +
      '<input name="subject" class="input !mt-0 text-sm" dir="auto" required maxlength="255" placeholder="' + esc(T.subject) + '"><textarea name="body" data-ai="improve,shorten,cta,translate_en,translate_ar" rows="5" class="input !mt-1.5 text-sm" dir="auto" required placeholder="' + esc(T.body) + '"></textarea>' +
      '<div class="flex flex-wrap items-center gap-1 mt-1.5">' + VARS.map(function (v) { return '<button type="button" class="pd-var" data-var="' + v + '">' + v + '</button>'; }).join('') + '<button type="button" class="pd-var ms-auto" data-prev>' + ic('eye', 'w-3 h-3') + esc(T.preview) + '</button></div>' +
      '<div class="pd-prev hidden" data-pv></div><button class="btn-primary w-full !py-2 !text-sm mt-2">' + ic('mail', 'w-4 h-4') + esc(T.send) + '</button><p class="text-[11px] text-ink-400 mt-1">' + esc(T.smtp) + '</p></form>' +
      (mails.length ? '<b class="block text-sm text-ink-900 mt-4 mb-2">' + esc(T.history) + '</b><ul class="space-y-1.5">' + mails.map(function (m) { return '<li class="pd-mail cp-pop"><div class="min-w-0 flex-1"><b class="block text-sm text-ink-900 truncate" dir="auto">' + esc(m.subject) + '</b><small class="text-ink-500">' + esc(m.at) + '</small></div>' +
        (m.opens ? '<span class="pd-mb ok" title="' + esc(m.opened) + '">' + ic('eye', 'w-3 h-3') + esc(T.opened.replace('%s', m.opens)) + '</span>' : '<span class="pd-mb">' + esc(T.notOpened) + '</span>') + (m.clicks ? '<span class="pd-mb cl">' + esc(T.clicked) + '</span>' : '') + '</li>'; }).join('') + '</ul>' : '');
    if (sv) { p.querySelector('[data-ef]').subject.value = sv.s; p.querySelector('[data-ef]').body.value = sv.b; }
    badge('em', mails.length); }
  var lastTa = null;
  $('pd-p-em').addEventListener('focusin', function (e) { if (e.target.matches('input,textarea')) lastTa = e.target; });
  $('pd-p-em').addEventListener('click', function (e) { var f = this.querySelector('[data-ef]'), b;
    if ((b = e.target.closest('[data-var]'))) { var t = lastTa || f.body, s = t.selectionStart || t.value.length; t.value = t.value.slice(0, s) + b.dataset.var + t.value.slice(t.selectionEnd || s); t.focus(); t.selectionStart = t.selectionEnd = s + b.dataset.var.length; pv(); }
    if (e.target.closest('[data-prev]')) { f.querySelector('[data-pv]').classList.toggle('hidden'); pv(); } });
  function pv() { var f = $('pd-p-em').querySelector('[data-ef]'); if (!f) return; var el = f.querySelector('[data-pv]'); el.innerHTML = '<b dir="auto">' + esc(fill(f.subject.value)) + '</b><p dir="auto">' + esc(fill(f.body.value)) + '</p>'; }
  $('pd-p-em').addEventListener('input', pv);
  $('pd-p-em').addEventListener('submit', function (e) { e.preventDefault(); var f = e.target, b = f.querySelector('button:not([type])'); busy(b, true); b.lastChild.textContent = T.sending;
    api({ action: 'send_email', id: lead().id, subject: f.subject.value, body: f.body.value }).then(function (j) { busy(b, false); b.lastChild.textContent = T.send; if (!j.ok) return fail(j); f.reset(); toast(T.sent); LP.reload(); }).catch(function () { busy(b, false); b.lastChild.textContent = T.send; fail(); }); });

  /* ---------- البيانات ---------- */
  // البيانات: الحقول المخصّصة اللي الشركة عرّفتها من الإعدادات، تظهر وتتعدّل في تفاصيل العميل
  function dtPaint(j) {
    var hp = $('pd-plsel'); if (hp) hp.value = j.pl || hp.value;
    var p = $('pd-p-dt'); if (!p) return;
    p.classList.add('hidden'); p.innerHTML = ''; return; // الحقول المخصّصة اتشالت من تفاصيل العميل
    var cf = j.cf || {};
    var h = '<div class="text-xs font-semibold text-ink-500 mb-2">' + esc(T.fields) + '</div><div class="space-y-2">';
    X.cf.forEach(function (f) {
      var v = cf[f.key] == null ? '' : cf[f.key], k = 'cf.' + f.key, ctl;
      if (f.type === 'select') ctl = '<select class="input !mt-0 text-sm" data-fv="' + esc(k) + '"><option value="">-</option>' + (f.opts || []).map(function (o) { return '<option' + (String(o) === String(v) ? ' selected' : '') + '>' + esc(o) + '</option>'; }).join('') + '</select>';
      else ctl = '<input class="input !mt-0 text-sm" data-fv="' + esc(k) + '" value="' + esc(v) + '" ' + (f.type === 'number' ? 'inputmode="decimal" dir="ltr"' : 'dir="auto"') + ' maxlength="200">';
      h += '<label class="block"><span class="text-[11px] text-ink-500">' + esc(f.label) + '</span>' + ctl + '</label>';
    });
    p.innerHTML = h + '</div>'; p.classList.remove('hidden');
  }
  (function () { if (Object.keys(X.pipes || {}).length < 2) return; var meta = $('pd-meta'); if (!meta) return; var sel = document.createElement('select'); sel.id = 'pd-plsel'; sel.className = 'pd-plsel'; sel.title = T.pipe;
    sel.innerHTML = Object.keys(X.pipes).map(function (k) { return '<option value="' + esc(k) + '">' + esc(X.pipes[k]) + '</option>'; }).join(''); meta.parentNode.insertBefore(sel, meta.nextSibling);
    sel.addEventListener('change', function () { api({ action: 'field', id: lead().id, f: 'pipeline', v: sel.value }).then(function (j) { if (j && j.ok === false) return fail(j); toast(T.saved); LP.refresh(); }); }); })();
  // حفظ أي حقل مخصّص بمجرد تغييره
  (function () { var p = $('pd-p-dt'); if (!p) return; p.addEventListener('change', function (e) { var el = e.target.closest('[data-fv]'); if (!el) return; api({ action: 'field', id: lead().id, f: el.dataset.fv, v: el.value }).then(function (j) { if (j && j.ok === false) return fail(j); toast(T.saved); }).catch(function () { fail(); }); }); })();

  /* ---------- كشف Apollo ---------- */
  function enrichPaint(d) { $('pd-enrich').classList.toggle('hidden', !X.apollo || !!(d.phone && d.email)); }
  $('pd-enrich').addEventListener('click', function () { var b = this, old = b.innerHTML; busy(b, true); b.innerHTML = ic('refresh', 'w-3.5 h-3.5 animate-spin') + esc(T.enriching);
    api({ action: 'enrich', id: lead().id }).then(function (j) { busy(b, false); b.innerHTML = old; if (!j.ok) return fail(j); toast(j.got && j.got.length ? T.got : j.pending ? T.pending : T.nothing, j.got && j.got.length ? 'success' : 'info'); LP.refresh(); }).catch(function () { busy(b, false); b.innerHTML = old; fail(); }); });

  /* ---------- حذف ---------- */
  // تراجع عن حذف العميل: سلة المحذوفات بتحتفظ بيه 30 يوم
  function undoBar(tid, msg) { var o = document.getElementById('ld-undo'); if (o) o.remove(); var d = document.createElement('div'); d.id = 'ld-undo'; d.className = 'fixed bottom-20 inset-x-0 z-[111] flex justify-center pointer-events-none px-4';
    d.innerHTML = '<div class="pointer-events-auto flex items-center gap-3 rounded-xl bg-ink-900 text-ink-50 px-4 py-2.5 text-sm shadow-xl"><span></span><button type="button" class="font-bold underline underline-offset-4"></button></div>';
    d.querySelector('span').textContent = msg || T.deletedUndo || T.deleted; var bt = d.querySelector('button'); bt.textContent = T.undo || 'Undo'; if (window.fxTop) fxTop(d, [].slice.call(document.querySelectorAll('dialog[open]')).pop()); else document.body.appendChild(d);
    var tm = setTimeout(function () { d.remove(); }, 10000);
    bt.onclick = function () { clearTimeout(tm); bt.disabled = true; api({ action: 'restore', trash: tid }).then(function (j) { d.remove(); if (!j.ok) return fail(j); toast(j.note ? (T.restored || '✓') + ' ' + j.note : T.restored || '✓'); setTimeout(function () { location.reload(); }, j.note ? 2500 : 600); }).catch(function () { bt.disabled = false; fail({}); }); }; }
  LP.undoBar = undoBar;
  var del = $('pd-del');
  if (del) del.addEventListener('click', function () { var b = this; window.fxAsk(T.delAsk, { ok: b.textContent.trim(), danger: 1 }).then(function (y) { if (!y) return;
    b.closest('details').open = false; var r = LP.cur(); b.disabled = true; api({ action: 'delete', id: LP.jd(r).id }).then(function (j) { b.disabled = false; if (!j.ok) return fail(j); dl.close(); toast(T.deleted); if (j.trash) undoBar(j.trash); var H = LP.H(); if (H.onDelete) H.onDelete(r); else if (r.isConnected) r.remove(); }).catch(function () { b.disabled = false; fail({}); }); }); });
  document.addEventListener('click', function (e) { var d = document.querySelector('.pd-mr[open]'); if (d && !d.contains(e.target) && !e.target.closest('dialog.fx-ask,.fx-ask')) d.open = false; });

  /* ---------- ملاحظة صوتية + إملاء ---------- */
  var recB = $('pd-rec'), st = $('pd-rec-st'), rec = null, chunks = [], t0 = 0, tm = null, cancel = false;
  recB.addEventListener('click', function () { if (!navigator.mediaDevices || !window.MediaRecorder) return toast(T.noMic, 'error');
    navigator.mediaDevices.getUserMedia({ audio: true }).then(function (s) { chunks = []; cancel = false; rec = new MediaRecorder(s); rec.ondataavailable = function (e) { if (e.data.size) chunks.push(e.data); };
      rec.onstop = function () { s.getTracks().forEach(function (t) { t.stop(); }); clearInterval(tm); st.classList.add('hidden'); if (cancel || !chunks.length) return; var blob = new Blob(chunks, { type: rec.mimeType || 'audio/webm' }), f = new FormData(), r = LP.cur();
        f.append('action', 'voice'); f.append('id', LP.jd(r).id); f.append('sec', Math.round((Date.now() - t0) / 1000)); f.append('body', $('pd-note-f').b.value); f.append('audio', blob, 'note.' + (/mp4/.test(blob.type) ? 'm4a' : /ogg/.test(blob.type) ? 'ogg' : 'webm'));
        api(f).then(function (j) { if (!j.ok) return fail(j); $('pd-note-f').b.value = ''; toast(T.vSaved); LP.reload(); }).catch(function () { fail({}); }); };
      rec.start(); t0 = Date.now(); st.classList.remove('hidden'); tm = setInterval(function () { var s2 = Math.round((Date.now() - t0) / 1000); $('pd-rec-t').textContent = Math.floor(s2 / 60) + ':' + ('0' + s2 % 60).slice(-2); }, 250);
    }).catch(function () { toast(T.noMic, 'error'); }); });
  $('pd-rec-stop').addEventListener('click', function () { if (rec && rec.state === 'recording') rec.stop(); });
  $('pd-rec-x').addEventListener('click', function () { cancel = true; if (rec && rec.state === 'recording') rec.stop(); });
  var SR = window.SpeechRecognition || window.webkitSpeechRecognition, dict = $('pd-dict'), sr = null;
  if (SR) { dict.classList.remove('hidden'); dict.addEventListener('click', function () { if (sr) { sr.stop(); return; } var ta = $('pd-note-f').b, base = ta.value ? ta.value + ' ' : '';
    sr = new SR(); sr.lang = T.lang; sr.interimResults = true; sr.continuous = true; dict.classList.add('on');
    sr.onresult = function (e) { var t = ''; for (var i = 0; i < e.results.length; i++) t += e.results[i][0].transcript; ta.value = base + t; };
    sr.onend = function () { sr = null; dict.classList.remove('on'); }; sr.start(); }); }

  /* ---------- طابور الاتصال ---------- */
  var Q = { on: false, list: [], i: 0, tm: null };
  function qBar() { var b = $('pd-queue'); if (!Q.on) { b.classList.add('hidden'); return; }
    b.innerHTML = '<span class="pd-ring">' + ic('phone', 'w-4 h-4') + '</span><b>' + esc(T.queue) + '</b><span class="tabular-nums">' + esc(T.qOf.replace('%s', Q.i + 1).replace('%s', Q.list.length)) + '</span><span class="pd-qprog"><i style="width:' + Math.round((Q.i + 1) / Q.list.length * 100) + '%"></i></span><span data-qmsg class="text-[11px] opacity-90"></span>' +
      '<button type="button" data-qn>' + esc(T.qNext) + '</button><button type="button" data-qx title="' + esc(T.qExit) + '">' + ic('x', 'w-4 h-4') + '</button>'; b.classList.remove('hidden'); }
  function qGo(i) { clearInterval(Q.tm); if (i >= Q.list.length) { Q.on = false; qBar(); toast(T.qEnd); LP.confetti(); return; } Q.i = i; LP.open(Q.list[i]); qBar(); setTimeout(ocShow, 350); }
  function qAuto() { var n = 3, m = $('pd-queue').querySelector('[data-qmsg]'); clearInterval(Q.tm);
    m.innerHTML = esc(T.qAuto.replace('%s', n)) + ' <button type="button" data-qs>' + esc(T.qStay) + '</button>';
    Q.tm = setInterval(function () { n--; if (n <= 0) { clearInterval(Q.tm); qGo(Q.i + 1); } else m.firstChild.textContent = T.qAuto.replace('%s', n) + ' '; }, 1000); }
  $('pd-queue').addEventListener('click', function (e) { if (e.target.closest('[data-qn]')) qGo(Q.i + 1); if (e.target.closest('[data-qx]')) { clearInterval(Q.tm); Q.on = false; qBar(); }
    if (e.target.closest('[data-qs]')) { clearInterval(Q.tm); this.querySelector('[data-qmsg]').textContent = ''; } });
  dl.addEventListener('close', function () { clearInterval(Q.tm); Q.on = false; qBar(); });
  LP.queue = function (rows) { if (!rows.length) return; Q = { on: true, list: rows, i: 0, tm: null }; qGo(0); };

  /* ---------- ربط بالنافذة ---------- */
  LP.onOpen(function (d) { ocHide(); $('pd-lost').classList.add('hidden'); enrichPaint(d); if (del) del.closest('details').open = false;
    ['dl', 'tk', 'em', 'dt'].forEach(function (k) { var p = $('pd-p-' + k); if (!p.dataset.keep || p.dataset.keep !== String(d.id)) p.innerHTML = '<div class="h-16 mk-sk rounded-xl"></div><div class="h-16 mk-sk rounded-xl mt-2"></div>'; p.dataset.keep = d.id; });
    try { tkPaint(null, []); } catch (e) {} // الفورم يظهر فورًا، والمهام تتملى لما البيانات توصل
    var same = dl.open && lastId === +lead().id; lastId = +lead().id; setTab(same ? tab : 'dt'); if (Q.on && LP.cur() !== Q.list[Q.i]) { var k = Q.list.indexOf(LP.cur()); if (k < 0) { Q.on = false; } else Q.i = k; qBar(); } });
  if (dl.open) lastId = +lead().id;
  if (dl.open) setTab('dt'); // فُتحت من رابط قبل تحميل هذا الملف
  LP.onData(function (j, d) { data = j; intelPaint(j.intel, d); dealsPaint(j.deals || []); tkPaint(j.run, j.tasks || []); ndPaint(j.nd); emPaint(j.mails || []); dtPaint(j); ink(); });
  if (dl.open) LP.reload(); // بياناتها قد تصل قبل تحميل هذا الملف فتبقى التبويبات فارغة
  window.addEventListener('resize', ink);
})();
