/* الحملات (الدفعة الأولى): محتاج انتباهك، نصيب الصرف، مقارنة بالفترة السابقة، اختيار جماعي وإيقاف/تشغيل،
   مقارنة حملات، نظرة سريعة جانبية، تحليل بالذكاء الاصطناعي، تعديل الميزانية من الجدول مع تحذير المبالغ الكبيرة */
(function () {
  var C = window.ADX2; if (!C) return; var S = C.s;
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  var esc = function (t) { return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var fmt = function (s) { var a = [].slice.call(arguments, 1); return String(s).replace(/%s/g, function () { return a.length ? a.shift() : ''; }); };
  var rows = $$('.ads-row'); if (!rows.length) return;
  var D = rows.map(function (r) { return { r: r, id: r.dataset.id, pf: r.dataset.pf, st: r.dataset.st, cur: r.dataset.cur, name: r.dataset.name, accn: r.dataset.accn, v: JSON.parse(r.dataset.v), p: JSON.parse(r.dataset.p || 'null'), b: JSON.parse(r.dataset.b || 'null'), x: JSON.parse(r.dataset.x || '{}'), href: r.dataset.href }; });
  var money = function (n, cur) { try { return new Intl.NumberFormat('en-US', { style: cur ? 'currency' : 'decimal', currency: cur || undefined, maximumFractionDigits: ['KWD', 'BHD', 'OMR', 'JOD', 'TND', 'IQD', 'LYD'].indexOf(cur) > -1 ? 3 : 2 }).format(n); } catch (e) { return (+n).toFixed(2) + ' ' + (cur || ''); } };
  var num = function (n) { return (+n).toLocaleString('en-US', { maximumFractionDigits: 2 }); };
  function dialog(title, html, wide) {
    var d = document.createElement('dialog'); d.className = (wide ? 'w-[min(760px,96vw)]' : 'w-[min(440px,94vw)]') + ' p-0 rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl backdrop:bg-ink-900/40';
    d.innerHTML = '<div class="flex items-center px-5 h-12 border-b border-ink-200"><b class="flex-1 text-sm">' + esc(title) + '</b><button type="button" class="x p-1.5 rounded-lg text-ink-400 hover:bg-ink-100" aria-label="' + esc(S.close) + '">✕</button></div><div class="p-5">' + html + '</div>';
    d.setAttribute('aria-label', title);
    d.querySelector('.x').onclick = function () { d.close(); }; d.addEventListener('close', function () { d.remove(); }); d.addEventListener('click', function (e) { if (e.target === d) d.close(); });
    document.body.appendChild(d); d.showModal(); return d;
  }
  function postForm(url, fields) {
    var f = document.createElement('form'); f.method = 'post'; f.action = url; f.hidden = true;
    fields._csrf = C.csrf;
    Object.keys(fields).forEach(function (k) { [].concat(fields[k]).forEach(function (v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = v; f.appendChild(i); }); });
    document.body.appendChild(f); f.submit();
  }

  // تشغيل أو إيقاف على دفعات من 8، ونتيجة كل حملة تظهر عند وصولها
  function runStatus(d, list, to) {
    var box = d.querySelector('.p-5'), n = 0, bad = 0, done = false;
    box.innerHTML = '<p class="text-sm font-semibold text-ink-900 mb-2" role="status">' + esc(fmt(S.prog, 0, list.length)) + '</p><ul class="text-sm space-y-1 max-h-[50vh] overflow-y-auto">' + list.map(function (x) { return '<li class="flex items-start gap-2"><span class="flex-1 min-w-0 break-words" dir="auto">' + esc(x.name) + '</span><span class="rs text-xs text-ink-500 text-end max-w-[60%]">' + esc(S.wait) + '</span></li>'; }).join('') + '</ul><div class="flex justify-end mt-4"><button type="button" class="btn-primary dn" disabled>' + esc(S.done) + '</button></div>';
    var li = box.querySelectorAll('.rs'), head = box.querySelector('[role=status]'), dn = box.querySelector('.dn'); dn.onclick = function () { location.reload(); };
    d.addEventListener('close', function () { if (n || done) location.reload(); });
    var put = function (i, m, ok) { li[i].textContent = ok ? '✓ ' + S.okd : m; li[i].className = 'rs text-xs text-end max-w-[60%] ' + (ok ? 'text-lime-700' : 'text-red-700'); };
    var end = function () { done = true; dn.disabled = false; dn.focus(); if (!bad) setTimeout(function () { if (d.open) location.reload(); }, 900); };
    (function step(at) {
      var part = list.slice(at, at + 8); if (!part.length) return end();
      var f = new FormData(); f.append('_csrf', C.csrf); f.append('ajax', '1'); f.append('action', 'bulk_status'); f.append('to', to); if (to === 'active') f.append('confirm_spend', '1'); part.forEach(function (x) { f.append('ids[]', x.id + '|' + x.pf); });
      fetch(C.bulkUrl, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        part.forEach(function (x, k) { var m = (j.res || {})[x.id + '|' + x.pf], ok = m === ''; n++; if (!ok) bad++; put(at + k, m || j.msg || S.unsure, ok); });
        head.textContent = fmt(S.prog, n - bad, list.length); step(at + 8);
      }).catch(function () { list.slice(at).forEach(function (x, k) { bad++; put(at + k, k < part.length ? S.unsure : S.left, false); }); n = n || 1; end(); });
    })(0);
  }

  // ---- متوسطات لكل عملة
  var avg = {};
  // من إجمالي الخادم (كل الحملات)، لا من صفوف هذه الصفحة وحدها
  Object.keys(C.tot || {}).forEach(function (k) { avg[k] = { s: +C.tot[k].s, i: +C.tot[k].i, c: +C.tot[k].c, n: 0 }; });
  D.forEach(function (d) { var a = avg[d.cur] = avg[d.cur] || { s: 0, i: 0, c: 0, n: 0 }; if (d.v[0] > 0) a.n++; });
  Object.keys(avg).forEach(function (k) { var a = avg[k]; a.ctr = a.i ? a.c / a.i * 100 : 0; a.cpc = a.c ? a.s / a.c : 0; });

  // ---- (3) نصيب الصرف + (10) مقارنة بالفترة اللي قبلها
  D.forEach(function (d) {
    var tds = d.r.children, a = avg[d.cur], pct = a.s ? Math.round(d.v[0] / a.s * 100) : 0, spendTd = tds[4];
    if (spendTd && d.v[0] > 0 && pct < 100) {
      spendTd.insertAdjacentHTML('beforeend', '<div class="mt-1.5 h-1 rounded-full bg-ink-100 overflow-hidden ms-auto w-20" title="' + esc(fmt(S.share, pct + '%', d.cur)) + '"><div class="h-full bg-brand-500 rounded-full ads-shr" style="width:0" data-w="' + pct + '"></div></div>');
    }
    if (d.p) [0, 1, 2, 3, 4, 5].forEach(function (i) {
      var td = tds[4 + i], was = d.p[i], now = d.v[i]; if (!td) return;
      if (!was) { if (now > 0 && (i < 3 || i > 4)) td.insertAdjacentHTML('beforeend', '<div class="text-[11px] text-ink-500">' + esc(S.isNew) + '</div>'); return; }
      var ch = Math.round((now - was) / was * 100); if (!isFinite(ch) || ch === 0) return;
      if (i > 2 && i < 5 && !now) return; var good = i === 0 ? null : i === 4 ? ch < 0 : ch > 0;
      td.insertAdjacentHTML('beforeend', '<div class="text-[11px] tabular-nums ' + (good === null ? 'text-ink-500' : good ? 'text-lime-700' : 'text-red-600') + '" title="' + esc(S.vsPrev) + '" dir="ltr">' + (ch > 0 ? '▲ ' : '▼ ') + Math.abs(ch) + '%</div>');
    });
  });
  requestAnimationFrame(function () { $$('.ads-shr').forEach(function (b) { b.style.transition = 'width .6s'; b.style.width = b.dataset.w + '%'; }); });

  // ---- (1) محتاج انتباهك: يحسبها الخادم من كل الحملات، والأهم أولًا، وثلاث ظاهرة والباقي بزر
  var at = $('#ads-attn'), by = C.attn || [];
  if (at) {
    at.classList.remove('hidden');
    at.innerHTML = by.length
      ? '<div class="flex items-center gap-2 mb-3"><span class="w-2 h-2 rounded-full bg-amber-500"></span><h2 class="text-sm font-bold text-ink-900">' + esc(S.attn) + '</h2><span class="text-xs text-ink-500">(' + (C.attnN > by.length ? esc(fmt(S.attnCut, by.length, C.attnN)) : by.length) + ')</span></div><div class="grid gap-2 md:grid-cols-3">'
        + by.map(function (x, i) { return '<a href="' + esc(x.h) + '" data-id="' + esc(x.id) + '" class="ads-iss block text-start rounded-xl border px-3 py-2 text-sm hover:shadow-sm transition ' + (i > 2 ? 'hidden ' : '') + (x.red ? 'border-red-200 bg-red-50 text-red-800' : 'border-amber-200 bg-amber-50 text-amber-900') + '"><b class="block truncate"><span class="tabular-nums">' + (i + 1) + '.</span> ' + esc(x.n) + '</b>' + x.t.map(function (m) { return '<span class="block text-xs mt-0.5">' + esc(m) + '</span>'; }).join('') + (x['do'] ? '<span class="block text-xs mt-1.5 font-semibold">' + esc(x['do']) + '</span>' : '') + '</a>'; }).join('') + '</div>'
        + (by.length > 3 ? '<button type="button" class="btn-ghost text-sm mt-2 ads-more">' + esc(fmt(S.showAll, by.length)) + '</button>' : '')
      : '<div class="flex items-center gap-2 text-sm ' + (C.sure ? 'text-lime-800"><span class="w-2 h-2 rounded-full bg-lime-500">' : 'text-ink-600"><span class="w-2 h-2 rounded-full bg-amber-500">') + '</span>' + esc(C.sure ? S.attnNone : S.attnPart) + '</div>';
    at.addEventListener('click', function (e) {
      if (e.target.closest('.ads-more')) { $$('.ads-iss', at).forEach(function (x) { x.classList.remove('hidden'); }); e.target.closest('.ads-more').remove(); return; }
      var b = e.target.closest('.ads-iss'); if (!b || e.ctrlKey || e.metaKey) return; var d = D.filter(function (x) { return x.id === b.dataset.id; })[0]; if (d) { e.preventDefault(); quick(d); } }); // حملة في صفحة أخرى: الرابط يفتح تفاصيلها
  }

  // ---- (16) اختيار جماعي + (4) مقارنة
  var bulk = $('#ads-bulk'), all = $('#ads-all');
  // الاختيار يبقى عند الانتقال بين الصفحات (في هذا التبويب وحده)، والحد 50 كما في الخادم
  var SK = 'ads_sel_' + C.ws, keep = {}; try { var kp = JSON.parse(sessionStorage.getItem(SK) || '{}') || {}; if (kp.t && Date.now() - kp.t < 36e5) keep = kp.o || {}; } catch (e) {} // اختيار أقدم من ساعة يُهمل
  (C.done || []).forEach(function (k) { delete keep[k]; }); // ما نجح يخرج من الاختيار، وما فشل يبقى
  if (C.pages < 2) keep = {};
  D.forEach(function (d) { var k = d.id + '|' + d.pf, c = $('.ads-sel', d.r); if (keep[k]) { delete keep[k]; if (c) c.checked = true; } });
  function here() { return D.filter(function (d) { var c = $('.ads-sel', d.r); return c && c.checked; }); }
  function sel() { return here().concat(Object.keys(keep).map(function (k) { return keep[k]; })); }
  function saveSel() { var o = {}; sel().forEach(function (d) { o[d.id + '|' + d.pf] = { id: d.id, pf: d.pf, st: d.st, cur: d.cur, name: d.name, accn: d.accn, v: d.v, b: d.b }; }); try { sessionStorage.setItem(SK, JSON.stringify({ t: Date.now(), o: o })); } catch (e) {} }
  function endSel() { keep = {}; try { sessionStorage.removeItem(SK); } catch (e) {} }
  function drawBulk() {
    saveSel(); var s = sel(), h = here().length, oth = s.length - h; if (all) { all.checked = h === D.length; all.indeterminate = h > 0 && h < D.length; }
    D.forEach(function (d) { d.r.classList.toggle('bg-brand-50', $('.ads-sel', d.r).checked); });
    if (!s.length) { bulk.classList.add('hidden'); return; }
    bulk.classList.remove('hidden');
    bulk.innerHTML = '<span class="me-auto min-w-0"><b>' + esc(fmt(S.selected, s.length)) + '</b><small class="block opacity-90">' + esc([s.length > 50 ? S.selMax : '', oth ? fmt(S.selOther, oth) : (h === D.length && C.n > D.length ? fmt(S.selPage, h, C.n) : '')].filter(Boolean).join(' ')) + '</small></span>'
      + (C.canSpend ? '<button type="button" data-b="pause" class="rounded-lg bg-white/15 hover:bg-white/25 px-3 py-1.5">' + esc(S.pause) + '</button>' : '')
      + (C.canSpend ? '<button type="button" data-b="act" class="rounded-lg bg-white/15 hover:bg-white/25 px-3 py-1.5">' + esc(S.activate) + '</button>' : '')
      + '<button type="button" data-b="cmp" class="rounded-lg bg-white text-brand-700 font-semibold px-3 py-1.5">' + esc(S.compare) + '</button>'
      + '<button type="button" data-b="rep" class="rounded-lg bg-white/15 hover:bg-white/25 px-3 py-1.5">' + esc(S.report) + '</button>'
      + '<button type="button" data-b="clr" class="rounded-lg px-2 py-1.5 hover:bg-white/15">' + esc(S.clear) + '</button>';
  }
  document.addEventListener('change', function (e) {
    if (e.target === all) { D.forEach(function (d) { if (d.r.style.display !== 'none') $('.ads-sel', d.r).checked = all.checked; }); drawBulk(); }
    else if (e.target.classList && e.target.classList.contains('ads-sel')) drawBulk();
  });
  bulk.addEventListener('click', function (e) {
    var b = e.target.closest('[data-b]'); if (!b) return; var s = sel(), ids = s.map(function (d) { return d.id + '|' + d.pf; });
    if (s.length > 50 && b.dataset.b !== 'clr') { if (window.fxToast) fxToast(S.selMax, 'info'); return; }
    if (b.dataset.b === 'rep') { location.href = C.repUrl + '&ids=' + encodeURIComponent(ids.join(',')); return; }
    if (b.dataset.b === 'clr') { endSel(); $$('.ads-sel').forEach(function (c) { c.checked = false; }); drawBulk(); }
    else if (b.dataset.b === 'pause') { var hr = here(), off = s.filter(function (x) { return hr.indexOf(x) < 0; }), li = function (x) { return '<li dir="auto">• ' + esc(x.name) + '</li>'; }, ul = '<ul class="text-sm text-ink-700 space-y-1">';
      var pd = dialog(fmt(S.pauseQ, s.length), '<div class="max-h-[50vh] overflow-y-auto">' + (hr.length ? ul + hr.map(li).join('') + '</ul>' : '') + (off.length ? '<p class="text-sm font-semibold text-amber-800 mt-3 mb-1">' + esc(S.pauseOff) + '</p>' + ul + off.map(li).join('') + '</ul>' : '') + '</div><div class="flex justify-end gap-2 mt-4"><button type="button" class="btn-ghost cn">' + esc(S.cancel) + '</button><button type="button" class="btn-primary go">' + esc(S.pause) + '</button></div>');
      $('.cn', pd).onclick = function () { pd.close(); }; $('.go', pd).onclick = function () { runStatus(pd, s, 'paused'); }; }
    else if (b.dataset.b === 'act') {
      var d = dialog(S.actTitle, '<ul class="text-sm text-ink-700 mb-3 space-y-1">' + s.map(function (x) { return '<li>• ' + esc(x.name) + (x.b ? ' <span class="text-ink-500">(' + esc(money(x.b[0], x.cur)) + ')</span>' : '') + '</li>'; }).join('') + '</ul>'
        + '<label class="flex items-start gap-2 text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-xl p-3"><input type="checkbox" class="cf mt-0.5"><span>' + esc(fmt(S.actConfirm, s.length)) + '</span></label>'
        + '<div class="flex justify-end gap-2 mt-4"><button type="button" class="btn-ghost cn">' + esc(S.cancel) + '</button><button type="button" class="btn-primary go" disabled>' + esc(S.run) + '</button></div>');
      var cf = $('.cf', d), go = $('.go', d); cf.onchange = function () { go.disabled = !cf.checked; }; $('.cn', d).onclick = function () { d.close(); };
      go.onclick = function () { runStatus(d, s, 'active'); };
    } else if (b.dataset.b === 'cmp') compare(s);
  });
  function compare(s) { if (s.length < 2 || s.length > 4) { if (window.fxToast) fxToast(S.cmpMax, 'info'); return; } if (window.adsCompare) window.adsCompare(s); }

  // ---- (12) نظرة سريعة + (38) تحليل بالذكاء الاصطناعي
  var drawer;
  function quick(d) {
    if (drawer) drawer.remove();
    drawer = document.createElement('aside');
    drawer.className = 'ads-drawer fixed inset-y-0 end-0 z-[90] w-[min(560px,100vw)] bg-white border-s border-ink-200 shadow-2xl flex flex-col';
    var opener = document.activeElement; drawer.setAttribute('role', 'dialog'); drawer.setAttribute('aria-label', d.name);
    drawer.innerHTML = '<div class="flex items-center gap-2 px-5 h-14 border-b border-ink-200"><div class="min-w-0 flex-1"><div class="text-[11px] text-ink-500">' + esc(S.quick) + '</div><b class="block truncate text-ink-900" dir="auto">' + esc(d.name) + '</b></div><a class="link text-sm" href="' + esc(d.href) + '">' + esc(S.open) + '</a><button type="button" class="x p-1.5 rounded-lg text-ink-400 hover:bg-ink-100" aria-label="' + esc(S.close) + '">✕</button></div>'
      + '<div class="flex-1 overflow-y-auto p-5 space-y-4"><button type="button" class="ai w-full rounded-xl border border-brand-200 bg-brand-50 text-brand-800 font-semibold text-sm py-2.5 hover:bg-brand-100">' + uic('spark', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(S.ai) + '</button><div class="aiout hidden rounded-xl border border-ink-200 p-4 text-sm leading-7 whitespace-pre-line"></div><div class="body text-sm text-ink-500">' + esc(S.loading) + '</div></div>';
    document.body.appendChild(drawer);
    if (window.adsDrawerActions) window.adsDrawerActions(drawer, d); // إيقاف/تشغيل وتعديل الميزانية من نفس النافذة
    var close = function () { drawer.remove(); drawer = null; document.removeEventListener('keydown', onEsc); if (opener && opener.focus && document.contains(opener)) opener.focus(); };
    var onEsc = function (e) { if (e.key === 'Escape' && !document.querySelector('dialog[open]')) close(); };
    document.addEventListener('keydown', onEsc); $('.x', drawer).onclick = close; $('.x', drawer).focus();
    var box = $('.body', drawer);
    // بنبني الملخّص من بيانات الصف نفسها (الأرقام موجودة بالفعل) بدل ما نحاول نقرا صفحة بتتبني بالـJS
    (function () {
      var V = d.v || [], cur = d.cur;
      var items = [
        [S.cols[0], money(V[0] || 0, cur)], [S.cols[1], num(V[1] || 0)],
        [S.cols[2], num(V[2] || 0)], [S.cols[3], num(V[3] || 0) + '%'],
        [S.cols[4], money(V[4] || 0, cur)], [S.cols[5], num(V[5] || 0)]
      ];
      var grid = '<div class="grid grid-cols-2 gap-2">' + items.map(function (x) {
        return '<div class="rounded-xl border border-ink-200 p-3"><div class="text-[11px] text-ink-500 mb-1">' + esc(x[0]) + '</div><div class="text-lg font-bold text-ink-900 tabular-nums" dir="ltr">' + esc(x[1]) + '</div></div>';
      }).join('') + '</div>';
      var extra = '';
      if (d.b) extra += '<div class="rounded-xl border border-ink-200 p-3 flex items-center justify-between gap-3"><span class="text-[11px] text-ink-500">' + esc(S.budget) + '</span><b class="text-ink-900 tabular-nums" dir="ltr">' + esc(money(d.b[0] || 0, cur) + (d.b[1] === 'lifetime' ? ' ' + (S.lifetime || '') : ' / ' + (S.daily || ''))) + '</b></div>';
      if (d.p) {
        var dv = function (a, b) { a = +a || 0; b = +b || 0; if (!b) return '-'; var p = Math.round((a - b) / b * 100); return (p > 0 ? '+' : '') + p + '%'; };
        extra += '<div class="rounded-xl border border-ink-200 p-3"><div class="text-[11px] text-ink-500 mb-1.5">' + esc(S.vsPrev) + '</div><div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-700" dir="ltr">'
          + '<span>' + esc(S.cols[0]) + ' <b>' + esc(dv(V[0], d.p[0])) + '</b></span>'
          + '<span>' + esc(S.cols[2]) + ' <b>' + esc(dv(V[2], d.p[2])) + '</b></span>'
          + '<span>' + esc(S.cols[5]) + ' <b>' + esc(dv(V[5], d.p[5])) + '</b></span></div></div>';
      }
      box.className = 'body space-y-3';
      box.innerHTML = grid + (extra ? '<div class="space-y-2">' + extra + '</div>' : '');
    })();
    $('.ai', drawer).onclick = function () {
      var b = this, out = $('.aiout', drawer); b.disabled = true; out.classList.remove('hidden'); out.textContent = S.aiWait;
      var data = { name: d.name, platform: d.pf, status: d.st, currency: d.cur, budget: d.b ? d.b[0] + ' ' + d.b[1] : '', spend: d.v[0], impressions: d.v[1], clicks: d.v[2], ctr: d.v[3], cpc: d.v[4], results: d.v[5], account_avg_ctr: d.x.ctr || '', account_avg_cpc: d.x.cpc || '', period: C.period };
      if (d.p) { data.prev_spend = d.p[0]; data.prev_clicks = d.p[2]; data.prev_results = d.p[5]; }
      var fd = new FormData(); fd.append('_csrf', C.csrf); fd.append('action', 'ai_analyze'); fd.append('data', JSON.stringify(data));
      fetch(C.aiUrl, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        out.textContent = j.ok ? j.text : (S.aiErr + ': ' + (j.error || '')); b.disabled = false;
      }).catch(function () { out.textContent = S.aiErr; b.disabled = false; });
    };
  }
  D.forEach(function (d) {
    d.r.addEventListener('click', function (e) { if (e.target.closest('a, button, input, form, details, label, .ads-budget') || String(window.getSelection())) return; quick(d); });
  });

  // بعد أي تعديل من الصف أو النافذة: نحدّث نسخة الصفحة، وإلا حسبت «الميزانية ±%» من المبلغ القديم
  function sync(r) { D.forEach(function (d) { if (d.r !== r) return; d.st = r.dataset.st; d.b = JSON.parse(r.dataset.b || 'null'); }); if (window.ADS2.redraw) window.ADS2.redraw(); }

  window.ADS2 = { sel: sel, endSel: endSel, sync: sync, D: D, avg: avg, money: money, num: num, esc: esc, fmt: fmt, dialog: dialog, postForm: postForm, quick: function (d) { quick(d); }, drawBulk: drawBulk };

  drawBulk();

  // اختصارات إضافية
  if (window.ADX && window.ADX.keys) window.ADX.keys.splice(window.ADX.keys.length - 1, 0, ['x', S.kSel], ['Enter', S.kQuick]);
  var focusI = -1;
  document.addEventListener('keydown', function (e) {
    if (/INPUT|TEXTAREA|SELECT/.test(e.target.tagName) || (e.key === 'Enter' && e.target.closest('a, button, summary')) || e.ctrlKey || e.metaKey || e.altKey || document.querySelector('dialog[open]')) return;
    var vis = D.filter(function (d) { return d.r.style.display !== 'none'; }); if (!vis.length) return;
    if (e.code === 'KeyJ' || e.code === 'KeyK') { focusI = Math.max(0, Math.min(vis.length - 1, focusI + (e.code === 'KeyJ' ? 1 : -1))); vis.forEach(function (d, i) { d.r.classList.toggle('ring-2', i === focusI); d.r.classList.toggle('ring-brand-400', i === focusI); d.r.classList.toggle('ring-inset', i === focusI); }); vis[focusI].r.scrollIntoView({ block: 'nearest' }); }
    else if (e.code === 'KeyX' && vis[focusI]) { var c = $('.ads-sel', vis[focusI].r); c.checked = !c.checked; c.dispatchEvent(new Event('change', { bubbles: true })); }
    else if (e.key === 'Enter' && vis[focusI] && !drawer) quick(vis[focusI]);
  });
})();
