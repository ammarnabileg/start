/* صفحة الحملات: مفتاح تشغيل/إيقاف وتعديل الميزانية من الصف نفسه (من غير تحميل، وبتأكيد قبل الصرف)،
   توزيع الإنفاق بالضغط عليه يوصلك للحملة، ومقارنة 2-4 حملات جنب بعض */
/* قراءة المبلغ كما يكتبه المستخدم: أرقام عربية، و1,000 ألف، و12,5 اثنا عشر ونصف. مطابقة لـ ads_amount في الخادم */
window.adsAmt = function (s) { s = String(s == null ? '' : s).replace(/[٠-٩]/g, function (c) { return c.charCodeAt(0) - 1632; }).replace(/[۰-۹]/g, function (c) { return c.charCodeAt(0) - 1776; }).replace(/٫/g, '.').replace(/[٬،]/g, ',').replace(/[\s\u200e\u200f]/g, '');
  s = s.indexOf('.') >= 0 || /^\d{1,3}(,\d{3})+$/.test(s) ? s.replace(/,/g, '') : s.replace(',', '.'); return /^\d+(\.\d+)?$/.test(s) ? Math.round(+s * 100) / 100 : 0; };
(function () {
  var X = window.ADX6; if (!X) return; var T = X.T, rows = [].slice.call(document.querySelectorAll('tr.ads-row')); if (!rows.length) return;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
  function f(s) { var a = [].slice.call(arguments, 1); return String(s).replace(/%s/g, function () { return a.shift(); }); }
  function num(v, d) { v = +v || 0; return v.toLocaleString('en-US', { maximumFractionDigits: d == null ? (v >= 100 ? 0 : 2) : d }); }
  function money(v, cur) { return num(v, ['KWD', 'BHD', 'OMR', 'JOD', 'TND', 'IQD', 'LYD'].indexOf(cur) > -1 ? 3 : 2) + (cur ? ' ' + cur : ''); }
  function J(r, k) { try { return JSON.parse(r.dataset[k] || 'null'); } catch (e) { return null; } }
  function on(s) { return s === 'active' || s === 'pending_review'; }
  function post(r, d) { var fd = new FormData(); fd.append('_csrf', X.csrf); fd.append('ajax', '1'); fd.append('platform', r.dataset.pf); Object.keys(d).forEach(function (k) { fd.append(k, d[k]); });
    return fetch(X.api + '&id=' + encodeURIComponent(r.dataset.id) + '&pf=' + encodeURIComponent(r.dataset.pf) + '&r=' + encodeURIComponent(X.range), { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (x) { return x.text(); }).then(function (t) { return JSON.parse(t.slice(t.indexOf('{'))); }); }
  // تثبيت الحملة أول القائمة. قبل بقية معالجات الصف والبطاقة حتى لا تُفتح التفاصيل
  document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('[data-pin]'); if (!b || b.disabled) return; e.preventDefault(); e.stopPropagation();
    var to = b.getAttribute('aria-pressed') !== 'true', all = [].filter.call(document.querySelectorAll('[data-pin]'), function (x) { return x.dataset.pin === b.dataset.pin; }), set = function (v, busy) { all.forEach(function (x) { x.setAttribute('aria-pressed', v ? 'true' : 'false'); x.disabled = busy; }); };
    var fd = new FormData(); fd.append('_csrf', X.csrf); fd.append('ajax', '1'); fd.append('action', 'pin'); fd.append('k', b.dataset.pin); if (to) fd.append('on', '1'); set(to, true);
    fetch('index.php?p=ads', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { set(j.ok ? to : !to, false); toast(j.msg, j.ok ? 'success' : 'error'); }).catch(function () { set(!to, false); toast(T.netErr || T.err, 'error'); }); }, true);
  function bText(r) { var b = J(r, 'b'); return b ? money(b[0], r.dataset.cur) + (b[1] === 'lifetime' ? ' ' + T.lifetime : T.perDay) : '-'; }
  var SC = { active: '#147A4D', paused: '#d97706', pending_review: '#2563EB', completed: '#5C6862', error: '#dc2626', rejected: '#dc2626' };

  /* ---------- الصف: مفتاح + ميزانية + قايمة ---------- */
  function paintRow(r) { drawRow(r); if (window.ADS2 && ADS2.sync) ADS2.sync(r); }
  function drawRow(r) { var st = r.dataset.st, cell = r.lastElementChild, b = J(r, 'b'), dup = cell.querySelector('a[href*="ad_create"]');
    if (!cell.dataset.x) { cell.dataset.x = 1; cell.dataset.dup = dup ? dup.href : ''; }
    var ab = 'inline-flex items-center justify-center w-8 h-8 rounded-lg text-ink-500 hover:bg-ink-100 hover:text-ink-900 transition';
    // آخر عمود: التفاصيل + التكرار بس (الأزرار الأساسية بقت جنب معلوماتها)
    cell.innerHTML = '<div class="flex items-center gap-0.5 justify-end">'
      + '<a href="' + esc(r.dataset.detail) + '" class="' + ab + '" title="' + esc(T.details) + '" aria-label="' + esc(T.details) + '">' + ic('eye') + '</a>'
      + (cell.dataset.dup ? '<a href="' + esc(cell.dataset.dup) + '" class="' + ab + '" title="' + esc(T.dup) + '" aria-label="' + esc(T.dup) + '">' + ic('copy') + '</a>' : '')
      + '</div>';
    // خانة الميزانية: النص زيّ ما هو + قلم تعديل واضح (ظاهر دايمًا جنب الرقم)
    var bc = r.querySelector('.ads-budget'); if (bc) { bc.textContent = b ? bText(r) : bc.textContent; var td = bc.closest('td'); td.classList.add('adx-bud'); var editable = !!(b && b[2] && X.spend);
      td.classList.toggle('edit', editable); td.title = b && b[2] ? '' : (b ? (b[5] ? T.noEdit : T.bySets) : '');
      if (editable && !td.querySelector('[data-bedit]')) { td.insertAdjacentHTML('beforeend', '<button type="button" data-bedit class="' + ab + ' !w-7 !h-7 align-middle ms-1" title="' + esc(T.budgetT) + '" aria-label="' + esc(T.budgetT) + '">' + ic('pencil') + '</button>'); } }
    // خانة الحالة: الشارة + مفتاح تشغيل/إيقاف واضح جنبها
    var badge = r.querySelector('[data-c="status"]') || r.children[2]; if (badge) badge.innerHTML = '<div class="flex items-center gap-2"><span class="acp-st" style="--c:' + (SC[st] || '#5C6862') + '">' + esc(T[st] || T.unknown) + '</span>' + (X.spend && /^(active|paused|pending_review)$/.test(st) ? '<button type="button" class="acp-sw sm' + (on(st) ? ' on' : '') + '" data-rsw role="switch" aria-checked="' + on(st) + '" aria-label="' + esc((on(st) ? T.pause : T.resume) + ' ' + r.dataset.name) + '" title="' + esc(on(st) ? T.pause : T.resume) + '"><i></i><span></span></button>' : '') + '</div>'; }
  rows.forEach(drawRow); if (window.ADS2 && ADS2.redraw) ADS2.redraw();
  var pop = document.createElement('dialog'); pop.className = 'acp-pop'; document.body.appendChild(pop);
  new MutationObserver(function () { var h = pop.querySelector('h2,h3,b'); if (h && pop.open) pop.setAttribute('aria-label', h.textContent.trim()); }).observe(pop, { childList: true, attributes: true, attributeFilter: ['open'] });
  pop.addEventListener('click', function (e) { if (e.target === pop || e.target.closest('[data-x]')) pop.close(); });
  // التراجع يعيد فتح تأكيد التشغيل: التشغيل يصرف مالًا فلا يعود بضغطة واحدة
  function undo(m, fn) { var t = window.fxToast && fxToast(m, 'success'); if (!t) return; var b = document.createElement('button'); b.type = 'button'; b.className = 'ms-2 underline font-semibold'; b.textContent = T.undo; b.onclick = function () { t.remove(); fn(); }; t.appendChild(b); }
  // إيقاف فوري بضغطة واحدة (الإيقاف بيوفّر فلوس، فمش محتاج تأكيد)
  function pauseNow(r, btn) { btn.classList.add('busy');
    post(r, { action: 'campaign_status', to: 'paused' }).then(function (j) { btn.classList.remove('busy'); if (!j.ok) return toast(j.msg || T.err, 'error'); r.dataset.st = 'paused'; paintRow(r); undo(T.pausedMsg, function () { ask(r, r.querySelector('[data-rsw]') || btn); }); r.classList.add('adx-flash'); setTimeout(function () { r.classList.remove('adx-flash'); }, 1200); })
      .catch(function () { btn.classList.remove('busy'); toast(T.err, 'error'); }); }
  // التشغيل بيصرف فلوس → تأكيد واحد بسيط (الزر نفسه هو التأكيد)
  function ask(r, btn) { if (!X.spend) return toast(T.ownerOnly, 'error'); var nm = r.dataset.name; pop.setAttribute('aria-label', T.resume);
    pop.innerHTML = '<form method="dialog" class="p-5 space-y-4 w-[min(400px,92vw)]"><div class="flex items-start gap-3"><span class="acp-pi" style="--c:#147A4D">' + ic('play', 'w-5 h-5') + '</span><div class="min-w-0"><b class="text-ink-900 block" dir="auto">' + esc(f(T.resumeQ, nm)) + '</b><p class="text-sm text-ink-500 mt-1">' + esc(f(T.spendOk, bText(r))) + '</p></div></div>' +
      '<div class="flex gap-2"><button class="btn-primary flex-1">' + esc(T.resume) + '</button><button type="button" class="btn-ghost" data-x>' + esc(T.cancel) + '</button></div></form>';
    var fm = pop.querySelector('form'), go = fm.querySelector('.btn-primary');
    fm.addEventListener('submit', function (e) { e.preventDefault(); go.disabled = true; go.textContent = T.loading; btn.classList.add('busy');
      post(r, { action: 'campaign_status', to: 'active', confirm_spend: '1' }).then(function (j) { btn.classList.remove('busy'); if (!j.ok) { go.disabled = false; go.textContent = T.resume; return toast(j.msg || T.err, 'error'); } r.dataset.st = 'active'; paintRow(r); pop.close(); toast(j.msg || T.saved); r.classList.add('adx-flash'); setTimeout(function () { r.classList.remove('adx-flash'); }, 1200); })
        .catch(function () { btn.classList.remove('busy'); go.disabled = false; go.textContent = T.resume; toast(T.err, 'error'); }); });
    pop.showModal(); }
  function setB(r, a, ty) { var b = J(r, 'b'); r.dataset.b = JSON.stringify([a, ty, true, b[3], b[4], true]); paintRow(r); }
  // التراجع عن الميزانية: بتأكيد، والخادم يرفضه إن غيّرها أحد بعدنا
  function back(r, old) { var d = { action: 'budget', amount: old[0], type: old[1], confirm_spend: '1', undo: '1' };
    var fire = function () { post(r, d).then(function (j) { if (j.need === 'big') return fxOk(j.msg, function () { d.confirm_big = '1'; fire(); }, { danger: true, ok: T.undo }); if (!j.ok) return toast(j.msg || T.err, 'error'); setB(r, +old[0], old[1]); toast(j.msg || T.saved); }).catch(function () { toast(T.err, 'error'); }); };
    fxOk(f(T.undoB, money(old[0], r.dataset.cur) + (old[1] === 'lifetime' ? ' ' + T.lifetime : T.perDay)), fire, { ok: T.undo }); }
  function budget(r) { pop.setAttribute('aria-label', T.budgetT); var b = J(r, 'b'), cur0 = b[0], cur = r.dataset.cur, types = b[3] || ['daily', 'lifetime'], mn = +b[4] || 0, low = mn || 0.01, dis = function (k) { return types.indexOf(k) < 0 ? ' disabled' : ''; };
    pop.innerHTML = '<form method="dialog" class="p-5 space-y-3 w-[min(420px,92vw)]"><b class="block text-ink-900">' + esc(T.budgetT) + ' · <span dir="auto">' + esc(r.dataset.name) + '</span></b><p class="text-xs text-ink-500">' + esc(f(T.now, bText(r))) + '</p>' +
      '<div class="acp-step"><button type="button" data-st="-0.1" aria-label="-10%">−</button><input name="amount" type="text" inputmode="decimal" autocomplete="off" aria-label="' + esc(T.budgetT) + '" value="' + esc(cur0) + '" dir="ltr"><span>' + esc(cur) + '</span><button type="button" data-st="0.1" aria-label="+10%">+</button></div>' +
      '<div class="flex flex-wrap gap-1.5">' + ['-20', '+10', '+20', '+50'].map(function (p) { return '<button type="button" class="acp-q" data-pc="' + p + '">' + p + '%</button>'; }).join('') + '<div class="acp-seg !p-0.5 ms-auto"><label><input type="radio" name="type" value="daily"' + (b[1] !== 'lifetime' ? ' checked' : '') + dis('daily') + '><span>' + esc(T.daily) + '</span></label><label><input type="radio" name="type" value="lifetime"' + (b[1] === 'lifetime' ? ' checked' : '') + dis('lifetime') + '><span>' + esc(T.lifetime) + '</span></label></div></div>' +
      '<p class="acp-delta" data-dl></p><p class="text-xs text-amber-800 bg-amber-50 rounded-lg p-2 hidden" data-lw>' + esc(T.lifeWarn) + '</p><p class="text-[11px] text-ink-500">' + esc([types.length < 2 ? T.noType : '', mn ? f(T.min, money(mn, cur)) : ''].filter(Boolean).join(' ')) + '</p><div class="flex gap-2"><button class="btn-primary flex-1" disabled>' + esc(T.save) + '</button><button type="button" class="btn-ghost" data-x>' + esc(T.cancel) + '</button></div></form>';
    var fm = pop.querySelector('form'), go = fm.querySelector('.btn-primary');
    var amt = function () { return window.adsAmt(fm.amount.value); };
    function upd() { var v = amt() || 0, sameType = fm.querySelector('[name=type]:checked').value === b[1], d = sameType ? v - cur0 : 0, daily = fm.querySelector('[name=type]:checked').value === 'daily';
      fm.querySelector('[data-dl]').innerHTML = (d ? '<b class="' + (d > 0 ? 'text-amber-700' : 'text-lime-700') + '">' + (d > 0 ? '+' : '') + esc(f(T.delta, money(d, cur))) + '</b> · ' : '') + (daily && v ? esc(f(T.perMonth, money(v * 30, cur))) : ''); fm.querySelector('[data-lw]').classList.toggle('hidden', daily || sameType); go.disabled = !(v > 0) || (daily && v < mn) || (sameType && v === cur0); }
    fm.addEventListener('click', function (e) { var s = e.target.closest('[data-st]'), p = e.target.closest('[data-pc]'), v = amt() || cur0;
      if (s) fm.amount.value = Math.max(low, v * (1 + +s.dataset.st)).toFixed(2); if (p) fm.amount.value = Math.max(low, cur0 * (1 + parseFloat(p.dataset.pc) / 100)).toFixed(2); if (s || p) upd(); });
    fm.addEventListener('input', upd); fm.addEventListener('change', upd); upd();
    fm.addEventListener('submit', function (e) { e.preventDefault(); go.disabled = true; go.textContent = T.loading; var d = { action: 'budget', amount: amt(), type: fm.querySelector('[name=type]:checked').value, confirm_spend: '1' };
      var fire = function () { post(r, d).then(function (j) {
        if (j.need === 'big') { go.disabled = false; go.textContent = T.save; pop.close(); return fxOk(j.msg, function () { d.confirm_big = '1'; fire(); }, { danger: true, ok: T.save }); }
        if (!j.ok) { go.disabled = false; go.textContent = T.save; return toast(j.msg || T.err, 'error'); } setB(r, +d.amount, d.type); pop.close(); undo(j.msg || T.saved, function () { back(r, b); }); })
        .catch(function () { go.disabled = false; go.textContent = T.save; toast(T.err, 'error'); }); }; fire(); });
    pop.showModal(); fm.amount.select(); }
  // البطاقات (الهاتف) تستخدم المفتاح والميزانية نفسيهما: نصل من البطاقة إلى صفها
  document.addEventListener('click', function (e) { var c = e.target.closest('.ads-card'), k = c && e.target.closest('[data-rsw], [data-bedit]'); if (!k || !window.ADS2) return;
    e.preventDefault(); e.stopPropagation(); var r = ADS2.D[+c.dataset.i].r, b = J(r, 'b'); if (k.hasAttribute('data-rsw')) return on(r.dataset.st) ? pauseNow(r, k) : ask(r, k); if (b && b[2]) budget(r); }, true);
  document.addEventListener('click', function (e) { var sw = e.target.closest('tr.ads-row [data-rsw]'), be = e.target.closest('tr.ads-row [data-bedit]'), bd = e.target.closest('tr.ads-row td.adx-bud');
    if (sw) { e.preventDefault(); e.stopPropagation(); var r0 = sw.closest('tr'); return on(r0.dataset.st) ? pauseNow(r0, sw) : ask(r0, sw); }
    if (be) { e.preventDefault(); e.stopPropagation(); var r1 = be.closest('tr'), b1 = J(r1, 'b'); if (b1 && b1[2]) return budget(r1); return; }
    if (bd) { e.stopPropagation(); var r = bd.closest('tr'), b = J(r, 'b'); if (!b) return; if (!b[2]) return toast(b[5] ? T.noEdit : T.bySets, 'info'); if (!X.spend) return toast(T.ownerOnly, 'error'); budget(r); } }, true);

  /* ---------- التوزيع: من الخادم لكل الحملات المطابقة، لا لهذه الصفحة ---------- */
  var host = document.getElementById('ads-st'), COL = ['#078248', '#2563EB', '#D97706', '#9333EA', '#0891B2'], DS = X.dist || {}, ms = Object.keys(DS), oneCur = ms.indexOf('spend') >= 0, metric = ms.filter(function (k) { return DS[k].n; })[0] || ms[0], sec = null;
  function share() { var Q = DS[metric] || { tot: 0, n: 0, top: [] }, tot = Q.tot, top = Q.top, rest = tot - top.reduce(function (s2, x) { return s2 + x[2]; }, 0), fv = function (v) { return metric === 'spend' ? money(v, X.cur) : num(v); };
    if (rest < tot * 0.0005) rest = 0;
    if (!sec) { sec = document.createElement('section'); sec.className = 'adx-share'; host.after(sec); }
    sec.classList.remove('go');
    sec.innerHTML = '<div class="flex flex-wrap items-center gap-2 mb-3"><b class="text-ink-900">' + ic('layers', 'w-4 h-4 inline') + ' ' + esc(T.share) + '</b><span class="text-xs text-ink-500 tabular-nums">' + (tot ? '<bdi dir="ltr">' + esc(fv(tot)) + '</bdi> · ' : '') + esc(T.shareAll) + '</span>' +
      '<div class="acp-seg !p-0.5 ms-auto">' + ms.map(function (k) { return '<button type="button" data-sm="' + k + '" class="' + (k === metric ? 'on' : '') + '" aria-pressed="' + (k === metric) + '">' + esc(T.dm[k]) + '</button>'; }).join('') + '</div></div>' +
      (top.length ? '<div class="adx-bar">' + top.map(function (x, i) { return '<button type="button" tabindex="-1" aria-hidden="true" data-go="' + esc(x[0]) + '" data-h="' + esc(x[3]) + '" style="--w:' + (x[2] / tot * 100) + '%;--c:' + COL[i] + '" title="' + esc(x[1] + ' · ' + fv(x[2])) + '"></button>'; }).join('') + (rest ? '<span style="--w:' + (rest / tot * 100) + '%;--c:#CCD7D0"></span>' : '') + '</div>' +
      '<div class="adx-leg">' + top.map(function (x, i) { return '<button type="button" data-go="' + esc(x[0]) + '" data-h="' + esc(x[3]) + '"><i style="background:' + COL[i] + '"></i><span class="truncate" dir="auto">' + esc(x[1]) + '</span><b>' + Math.round(x[2] / tot * 100) + '%</b></button>'; }).join('') + (rest ? '<span class="text-ink-500"><i style="background:rgb(var(--ink-300))"></i>' + esc(T.others) + ' (' + (Q.n - top.length) + ') <b>' + Math.round(rest / tot * 100) + '%</b></span>' : '') + '</div>'
        : '<p class="text-xs text-ink-500">-</p>') + '<p class="mt-2 text-[11px] text-ink-500">' + esc(T.shareHint) + (oneCur ? '' : ' · ' + esc(T.mixed)) + '</p>';
    requestAnimationFrame(function () { requestAnimationFrame(function () { sec.classList.add('go'); }); }); }
  if (host && ms.length && rows.length > 1) { share();
    sec.addEventListener('click', function (e) { var t = e.target.closest('[data-sm]'); if (t) { metric = t.dataset.sm; return share(); } var b = e.target.closest('[data-go]'); if (!b) return; var r = rows.filter(function (x) { return x.dataset.id === b.dataset.go; })[0]; if (!r) { location.href = b.dataset.h; return; } // في صفحة أخرى: افتح تفاصيلها
      var cd = document.querySelector('#ads-cards:not(.hidden) .ads-card[data-i="' + rows.indexOf(r) + '"]'); if (cd) { cd.scrollIntoView({ behavior: 'smooth', block: 'center' }); cd.classList.add('adx-flash'); setTimeout(function () { cd.classList.remove('adx-flash'); }, 1600); return; }
      if (r.offsetParent === null) { var all = document.getElementById('ads-q'), tv = document.querySelector('[data-view=table]'); if (all && all.value) { all.value = ''; all.dispatchEvent(new Event('input')); } if (tv) tv.click(); }
      r.scrollIntoView({ behavior: 'smooth', block: 'center' }); r.classList.add('adx-flash'); setTimeout(function () { r.classList.remove('adx-flash'); }, 1600); }); }

  /* ---------- المقارنة ---------- */
  // هل الفرق حقيقي أم صدفة؟ الأفضل مقابل التالي له، باختبار نسبتين (ثقة 95%). k: نجاحات، n: محاولات
  function verdict(ps, what, k, n, needT) {
    var a = ps.map(function (d) { return { nm: d.name, k: +k(d) || 0, n: +n(d) || 0 }; }); if (a.some(function (x) { return x.n <= 0 || x.k > x.n; })) return '';
    var few = a.filter(function (x) { return x.k < 30; }); a.sort(function (x, y) { return y.k / y.n - x.k / x.n; }); var A = a[0], B = a[1], h = '<b class="text-ink-900">' + esc(what) + '</b> ', li = function (c, t) { return '<li class="' + c + '">' + h + t + '</li>'; };
    if (few.length) return li('few', esc(T.vFew.replace('%s', num(Math.min.apply(null, few.map(function (x) { return x.k; }))))));
    var p = (A.k + B.k) / (A.n + B.n), se = Math.sqrt(p * (1 - p) * (1 / A.n + 1 / B.n)), d = A.k / A.n - B.k / B.n, z = se > 0 ? d / se : 0;
    var zc = 1.96; if (z >= zc) return li('yes', T.vYes.split('%s').map(esc).join('<bdi>' + esc(A.nm) + '</bdi>'));
    var need = d > 0 ? Math.ceil(2 * Math.pow(zc + .84, 2) * p * (1 - p) / (d * d)) : Infinity; return li('no', esc(T.vNo) + (need < 1e7 && need > Math.min(A.n, B.n) ? ' ' + esc(needT.replace('%s', num(+need.toPrecision(2)))) : '')); }
  window.adsCompare = function (list) { pop.setAttribute('aria-label', T.compareT); var ps = list.slice(0, 4), mixed = ps.some(function (d) { return d.cur !== ps[0].cur; });
    var M = ps.map(function (d) { var m = d.v; return { r: { dataset: { name: d.name, cur: d.cur } }, v: { spend: m[0], imp: m[1], clicks: m[2], ctr: m[3], cpc: m[4], res: m[5], cpr: m[5] ? m[0] / m[5] : 0 } }; });
    var K = [['spend', T.spend, 0, 1], ['imp', T.imp, 1, 0], ['clicks', T.clicks, 1, 0], ['ctr', T.ctr, 1, 0], ['cpc', T.cpc, -1, 1], ['res', T.res, 1, 0], ['cpr', T.cpr, -1, 1]], COL = ['#078248', '#2563EB', '#D97706', '#9333EA'];
    pop.innerHTML = '<div class="p-5 w-[min(720px,94vw)] space-y-4"><div class="flex items-center gap-2"><b class="text-lg text-ink-900 me-auto">' + esc(T.compareT) + '</b><button type="button" class="p-2 rounded-xl text-ink-400 hover:bg-ink-100" data-x aria-label="' + esc(T.close) + '">' + ic('x', 'w-5 h-5') + '</button></div>' +
      '<div class="flex flex-wrap gap-2">' + M.map(function (x, i) { return '<span class="adx-cl"><i style="background:' + COL[i] + '"></i><span dir="auto">' + esc(x.r.dataset.name) + '</span></span>'; }).join('') + '</div>' + (mixed ? '<p class="text-xs text-amber-700">' + esc(T.mixed) + '</p>' : '') +
      (function () { var g = ps.every(function (d) { return d.x && d.x.g === 'result'; }), v = verdict(ps, T.vCtr, function (d) { return d.v[2]; }, function (d) { return d.v[1]; }, T.vNeed), w = g ? verdict(ps, T.vCr, function (d) { return d.v[5]; }, function (d) { return d.v[2]; }, T.vNeedC) : '';
        return v || w ? '<section class="adx-vd"><h3>' + esc(T.vH) + '</h3><ul>' + v + w + '</ul><p>' + esc(T.vNote) + '</p></section>' : ''; })() +
      '<div class="space-y-3">' + K.map(function (k) { var vals = M.map(function (x) { return x.v[k[0]] || 0; }), mx = Math.max.apply(null, vals) || 1, valid = vals.filter(function (v) { return v > 0; }),
          best = k[2] === 0 || !valid.length || (mixed && k[3]) ? -1 : vals.indexOf(k[2] > 0 ? Math.max.apply(null, valid) : Math.min.apply(null, valid));
        if (best >= 0 && vals.filter(function (v) { return v === vals[best]; }).length > 1) best = -1; // تعادل: لا أفضل
        return '<div><small class="block text-xs font-semibold text-ink-500 mb-1">' + esc(k[1]) + '</small>' + M.map(function (x, i) { var v = vals[i];
          return '<div class="adx-crow"><span class="adx-cbar"><i style="--w:' + (v / mx * 100) + '%;background:' + COL[i] + '"></i></span><b dir="ltr">' + (k[0] === 'ctr' ? num(v, 2) + '%' : k[3] ? money(v, mixed ? '' : x.r.dataset.cur) : num(v)) + '</b>' + (i === best ? '<em>★ ' + esc(T.winner) + '</em>' : '<em></em>') + '</div>'; }).join('') + '</div>'; }).join('') + '</div></div>';
    pop.showModal(); requestAnimationFrame(function () { pop.querySelectorAll('.adx-cbar i').forEach(function (i) { i.classList.add('go'); }); }); };
})();

/* حالة ربط الحسابات: وقت آخر وصول للأرقام يُجلب عند فتح النافذة فقط */
(function () {
  var b = document.getElementById('adw-o'), d = document.getElementById('adw'), done = false; if (!b || !d) return;
  b.addEventListener('click', function () {
    d.showModal(); if (done) return; done = true; var S = d.querySelectorAll('[data-adw]'); S.forEach(function (s) { s.textContent = '…'; });
    fetch(b.dataset.u, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).catch(function () { done = false; return {}; }).then(function (j) { S.forEach(function (s) { s.textContent = j[s.dataset.adw] || b.dataset.err; }); });
  });
  var down = null; d.addEventListener('mousedown', function (e) { down = e.target; }); d.addEventListener('click', function (e) { if (e.target === d && down === d) d.close(); });
})();
