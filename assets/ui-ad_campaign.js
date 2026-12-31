/* تفاصيل الحملة: لوحة تفاعلية - مؤشرات بخطوط صغيرة، رسم بمقاييس، قمع، ملاحظات بأزرار تنفيذ،
   مجموعات وإعلانات بمفاتيح تشغيل/إيقاف وتعديل ميزانية من مكانها (بتأكيد قبل الصرف)، ومعاينة الإعلان على موبايل */
/* قراءة المبلغ كما يكتبه المستخدم: أرقام عربية، و1,000 ألف، و12,5 اثنا عشر ونصف. مطابقة لـ ads_amount في الخادم */
window.adsAmt = function (s) { s = String(s == null ? '' : s).replace(/[٠-٩]/g, function (c) { return c.charCodeAt(0) - 1632; }).replace(/[۰-۹]/g, function (c) { return c.charCodeAt(0) - 1776; }).replace(/٫/g, '.').replace(/[٬،]/g, ',').replace(/[\s\u200e\u200f]/g, '');
  s = s.indexOf('.') >= 0 || /^\d{1,3}(,\d{3})+$/.test(s) ? s.replace(/,/g, '') : s.replace(',', '.'); return /^\d+(\.\d+)?$/.test(s) ? Math.round(+s * 100) / 100 : 0; };
(function () {
  var A = window.ACP; if (!A) return; var T = A.T;
  function $(id) { return document.getElementById(id); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  function toast(m, k) { return window.fxToast ? fxToast(m, k || 'success') : null; }
  function f(s) { var a = [].slice.call(arguments, 1); return String(s).replace(/%s/g, function () { return a.shift(); }).replace('%%', '%'); }
  function num(v, d) { v = +v || 0; return v.toLocaleString('en-US', { maximumFractionDigits: d == null ? (v >= 100 ? 0 : 2) : d, minimumFractionDigits: d || 0 }); }
  function iso(s) { return '\u2068' + s + '\u2069'; } // عزل اتجاه الأسماء والمبالغ داخل الجملة
  function money(v) { return num(v, ['KWD', 'BHD', 'OMR', 'JOD', 'TND', 'IQD', 'LYD'].indexOf(A.cur) > -1 ? 3 : 2) + (A.cur ? ' ' + A.cur : ''); }
  // نوع واحد من النتائج للحملة كلها: لا نخلط تحويلات إعلان بتفاعلات إعلان آخر
  var KIND = +((A.m || {}).conversions || 0) > 0 || !+((A.m || {}).engagement || 0) ? 'conversions' : 'engagement'; T.res = KIND === 'conversions' ? T.conv : T.eng; if (KIND !== 'conversions') T.cpr = T.cpe;
  function res(m) { return +(m[KIND] || 0); }
  function ctr(m) { return +m.impressions > 0 ? (+m.clicks || 0) / m.impressions * 100 : (m.ctr != null ? +m.ctr : null); }
  function cpc(m) { return +m.clicks > 0 ? (+m.spend || 0) / m.clicks : null; }
  var SC = { active: '#147A4D', paused: '#d97706', pending_review: '#2563EB', completed: '#5C6862', error: '#dc2626', rejected: '#dc2626', ended: '#5C6862' };
  function pill(s) { return '<span class="acp-st" style="--c:' + (SC[s] || '#5C6862') + '">' + esc(T[s] || T.unknown) + '</span>'; }
  function on(s) { return s === 'active' || s === 'pending_review'; }
  function budgetText(b) { if (!b || b.amount == null) return A.cbo ? T.noBudget : T.byAdsets; return money(b.amount) + (b.type === 'lifetime' ? ' ' + T.lifetime : T.perDay); }
  function post(d) { var fd = new FormData(); fd.append('_csrf', A.csrf); fd.append('ajax', '1'); fd.append('platform', A.platform); Object.keys(d).forEach(function (k) { fd.append(k, d[k]); });
    return fetch(A.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) { return JSON.parse(t.slice(t.indexOf('{'))); }); }
  function dark() { return document.documentElement.classList.contains('dark'); }

  /* ---------- الهيدر: الميزانية، المفتاح، وتيرة الصرف ---------- */
  var camp = { kind: 'campaign_status', id: '', name: ($('acp-name') || {}).textContent || '', get status() { return A.status; }, set status(v) { A.status = v; } };
  function hero() { var bb = document.querySelector('.acp-budget'); bb.innerHTML = ic('wallet', 'w-4 h-4') + '<span>' + esc(A.cbo ? budgetText(A.budget) : T.byAdsets) + '</span>' + (A.cbo && A.spend && A.types.length ? ic('pencil', 'w-3.5 h-3.5 opacity-70') : '');
    var ed = A.cbo && A.types.length; bb.disabled = !(ed && A.spend); if (A.cbo && !ed) bb.title = T.noEdit;  swPaint(document.querySelector('.acp-sw.big'), A.status);
    var lk = $('acp-lock'), why = !A.spend ? T.ownerOnly : !/^(active|paused|pending_review)$/.test(A.status) ? T.lockSt : ''; lk.textContent = why; lk.classList.toggle('hidden', !why);
    var p = $('acp-pace'), m = A.m || {}, b = A.budget; if (!A.cbo || !b || !b.amount) { p.innerHTML = ''; return; }
    var spent = +m.spend || 0, pct, txt;
    if (b.type === 'lifetime' && !A.life) { p.innerHTML = '<p class="text-xs text-ink-600">' + esc(f(T.paceTot, money(b.amount))) + '</p>'; return; }
    if (b.type !== 'lifetime' && !spentDays()) { p.innerHTML = ''; return; } // لا أرقام يومية: لا نخمّن المعدل
    if (b.type === 'lifetime') { pct = spent / b.amount * 100; txt = f(T.paceLife, money(spent), money(b.amount)); } else { var avg = spent / spentDays(); pct = avg / b.amount * 100; txt = f(T.pace, money(avg), money(b.amount)); }
    p.innerHTML = '<div class="flex items-center justify-between text-xs text-ink-600 mb-1.5"><span>' + esc(txt) + '</span><b class="tabular-nums">' + Math.round(pct) + '%</b></div><div class="acp-pbar' + (pct > 110 ? ' over' : '') + '"><i style="width:0"></i></div>';
    requestAnimationFrame(function () { p.querySelector('i').style.width = Math.min(100, pct) + '%'; }); }
  // الأيام التي أنفقت فيها الحملة فعلًا: حملة بدأت أمس لا تُقسم على ثلاثين يومًا
  function spentDays() { var n = (A.daily || []).filter(function (d) { return +((d.metrics || d).spend || 0) > 0; }).length; return n; }
  function swPaint(b, s) { if (!b) return; b.classList.toggle('on', on(s)); b.classList.toggle('dis', !/^(active|paused|pending_review)$/.test(s)); b.setAttribute('aria-checked', on(s)); b.disabled = !A.spend || b.classList.contains('dis'); b.title = !A.spend ? T.ownerOnly : T[s] || T.unknown; b.setAttribute('aria-label', (on(s) ? T.pause : T.resume)); b.innerHTML = '<i></i><span>' + esc(T[s] || T.unknown) + '</span>'; }

  /* ---------- المؤشرات ---------- */
  var D = A.daily || [], M = A.m || {};
  function series(k) { return D.map(function (d) { var x = d.metrics || d; if (k === 'cpc') return +x.clicks > 0 ? x.spend / x.clicks : 0; if (k === 'ctr') return +x.impressions > 0 ? x.clicks / x.impressions * 100 : 0; return +(x[k] || 0); }); }
  var LIVE = D.some(function (d) { var x = d.metrics || d; return +x.spend > 0 || +x.impressions > 0 || +x.clicks > 0; }); // أصفار كلها: لا رسم
  function has(k) { return LIVE && D.some(function (d) { var x = d.metrics || d; return k === 'cpc' ? x.clicks != null && x.spend != null : k === 'ctr' ? x.impressions != null : x[k] != null; }); }
  function spark(v, c) { if (v.length < 2) return ''; var mx = Math.max.apply(null, v) || 1, w = 100, h = 28, pts = v.map(function (y, i) { return (i / (v.length - 1) * w).toFixed(1) + ',' + (h - y / mx * (h - 3) - 1).toFixed(1); });
    return '<svg viewBox="0 0 100 28" preserveAspectRatio="none" class="acp-spark"><polygon points="0,28 ' + pts.join(' ') + ' 100,28" fill="' + c + '" opacity=".14"/><polyline points="' + pts.join(' ') + '" fill="none" stroke="' + c + '" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round"/></svg>'; }
  // التغيّر عن الفترة السابقة. التكلفة الأقل أفضل، والإنفاق بلا حكم
  function delta(k, now) { var p = A.pm; if (!p || now == null) return ''; var pr = res(p), was = k === 'ctr' ? (+p.impressions > 0 ? ctr(p) : null) : k === 'cpc' ? cpc(p) : k === 'cpr' ? (pr > 0 ? (+p.spend || 0) / pr : null) : p[k] == null ? null : +p[k];
    if (was == null) return ''; if (!was) return now > 0 && k !== 'cpc' && k !== 'cpr' ? '<em class="acp-dl">' + esc(T['new']) + '</em>' : ''; var d = (now - was) / was * 100, r = Math.round(d), low = k === 'cpc' || k === 'cpr', c = k === 'spend' || !r ? '' : (r > 0) !== low ? ' up' : ' dn';
    return '<em class="acp-dl' + c + '" title="' + esc(T.vsPrev) + '"><bdi dir="ltr">' + (r > 0 ? '+' : r < 0 ? '−' : '') + num(Math.abs(r), 0) + '%</bdi> <span>' + esc(T.vsPrev) + '</span></em>'; }
  function kpis() { var r = res(M), c = +M.impressions > 0 ? ctr(M) : null, k = [
      ['spend', T.spend, +M.spend || 0, 2, A.cur ? ' ' + A.cur : '', 'wallet', '#078248'], ['impressions', T.imp, +M.impressions || 0, 0, '', 'eye', '#2563EB'],
      ['clicks', T.clicks, +M.clicks || 0, 0, '', 'pointer', '#D97706'], ['ctr', T.ctr, c, 2, '%', 'percent', c != null && c < 1 ? '#dc2626' : '#147A4D'],
      ['reach', T.reach, M.reach == null ? null : +M.reach, 0, '', 'users', '#078248'], ['cpc', T.cpc, cpc(M), 2, A.cur ? ' ' + A.cur : '', 'tag', '#ea580c'],
      [KIND, T.res, r, 0, '', 'target', '#147A4D'], ['cpr', T.cpr, r > 0 ? (+M.spend || 0) / r : null, 2, A.cur ? ' ' + A.cur : '', 'coins', '#A52E3B']];
    $('acp-kpi').innerHTML = k.map(function (x, i) { var sk = has(x[0]) ? spark(series(x[0]), x[6]) : '', clk = has(x[0]);
      return '<button type="button" class="acp-kpi' + (clk ? ' clk' : '') + '" style="--c:' + x[6] + ';animation-delay:' + i * 40 + 'ms"' + (clk ? ' data-metric="' + x[0] + '"' : ' disabled') + '><span class="acp-kic">' + ic(x[5], 'w-4 h-4') + '</span><small>' + esc(x[1]) + '</small>' +
        '<b><bdi dir="ltr">' + esc(x[2] == null ? '-' : num(x[2], x[3]) + x[4]) + '</bdi></b>' + delta(x[0], x[2]) + (x[0] === 'impressions' && M.reach ? '<em>' + esc(T.freq) + ' ' + num(M.impressions / M.reach, 2) + '</em>' : x[0] === 'cpr' && M.impressions ? '<em>' + esc(T.cpm) + ' ' + money(M.spend / M.impressions * 1000) + '</em>' : '') + sk + '</button>'; }).join('');
 }
  $('acp-kpi').addEventListener('click', function (e) { var b = e.target.closest('[data-metric]'); if (b) { metric = b.dataset.metric; chart(); $('acp-chart').scrollIntoView({ block: 'nearest', behavior: 'smooth' }); } });

  /* ---------- الرسم ---------- */
  var MT = [['spend', T.spend, '#078248'], ['clicks', T.clicks, '#D97706'], ['impressions', T.imp, '#2563EB'], ['cpc', T.cpc, '#ea580c'], ['ctr', T.ctr, '#147A4D'], [KIND, T.res, '#147A4D']].filter(function (x) { return has(x[0]); });
  var metric = MT[0] ? MT[0][0] : 'spend', ec = null;
  // ما حدث في يوم من المنحنى: ملاحظات الفريق وتغييراته
  function evs(i) { var d = String((D[i] || {}).date || '').slice(0, 10); return (A.notes || []).filter(function (x) { return x.d === d; }).map(function (x) { return { n: 1, t: x.t }; }).concat((A.chg || []).filter(function (x) { return x.d === d; })); }
  document.addEventListener('acp-ev', function () { if (D.length) chart(); });
  // الرسم نفسه على لوحة ثابتة المقاس، بعنوان الحملة والمؤشر، وخلفية تطابق المظهر
  function png(label) {
    var h = document.createElement('div'); h.style.cssText = 'position:fixed;left:-9999px;top:0;width:1200px;height:600px'; document.body.appendChild(h);
    try {
      var c = echarts.init(h, null, { renderer: 'canvas' }), o = ec.getOption(), nm = (($('acp-name') || document.querySelector('h1') || {}).textContent || '').trim(); o.animation = false; o.tooltip = undefined; o.series[0].showSymbol = D.length < 20;
      o.title = [{ text: nm.length > 70 ? nm.slice(0, 70) + '…' : nm, subtext: label, left: 'center', top: 12, textStyle: { color: dark() ? '#F2F5F3' : '#081510', fontSize: 20 }, subtextStyle: { color: dark() ? '#8C9992' : '#5C6862', fontSize: 14 } }]; o.grid = [{ left: 30, right: 30, top: 90, bottom: 30, containLabel: true }];
      c.setOption(o); var a = document.createElement('a'); a.href = c.getDataURL({ type: 'png', pixelRatio: 2, backgroundColor: dark() ? '#081510' : '#ffffff' }); a.download = 'chart-' + metric + '.png'; document.body.appendChild(a); a.click(); a.remove(); c.dispose();
    } finally { h.remove(); }
  }
  // مكتبة الرسم كبيرة: تُحمّل حين يقترب قسم الرسم من الشاشة لا مع كل فتح للصفحة
  var ecS = 0; // 0 لم يبدأ، 1 ينتظر الظهور أو يُحمّل
  function needEc() {
    if (ecS) return; ecS = 1; var box = $('acp-chart');
    var go = function () { var s = document.createElement('script'); s.src = 'assets/vendor/echarts.min.js?v=5.5.1'; s.onload = chart; s.onerror = function () { s.remove(); box.innerHTML = '<p class="text-sm text-ink-600 text-center py-6">' + esc(T.chartE) + ' <button type="button" class="font-semibold text-brand-700 underline">' + esc(T.again) + '</button></p>'; box.querySelector('button').onclick = function () { box.innerHTML = ''; go(); }; }; document.head.appendChild(s); };
    if (!window.IntersectionObserver) return go();
    var io = new IntersectionObserver(function (e) { if (e.some(function (x) { return x.isIntersecting; })) { io.disconnect(); go(); } }, { rootMargin: '200px' }); io.observe(box);
  }
  function chart() { var box = $('acp-chart'), none = !D.length || !MT.length; box.classList.toggle('h-64', !none); $('acp-mt').classList.toggle('hidden', none || MT.length < 2); $('acp-mt').innerHTML = MT.map(function (x, i) { return '<button type="button" data-m="' + x[0] + '" class="' + (x[0] === metric ? 'on' : '') + '" title="' + (i + 1) + '">' + esc(x[1]) + '</button>'; }).join('');
    $('acp-kpi').querySelectorAll('[data-metric]').forEach(function (b) { b.classList.toggle('sel', b.dataset.metric === metric); });
    var evl = $('acp-evl'); if (evl) { evl.textContent = T.evL; evl.classList.toggle('hidden', none || !D.some(function (d, i) { return evs(i).length; })); }
    if (none && $('acp-png')) $('acp-png').classList.add('hidden');
    if (none) { box.innerHTML = '<p class="text-sm text-ink-600 text-center py-6">' + esc(T.noData) + '</p>'; return; }
    if (!window.echarts) return needEc();
    var mt = MT.filter(function (x) { return x[0] === metric; })[0] || MT[0], v = series(mt[0]), avg = mt[0] === 'ctr' ? ctr(M) || 0 : mt[0] === 'cpc' ? cpc(M) || 0 : v.reduce(function (a, b) { return a + b; }, 0) / (v.length || 1), tc = dark() ? '#8C9992' : '#5C6862', gc = dark() ? '#1B2A24' : '#F0F4F1';
    var money1 = /spend|cpc/.test(mt[0]), fm = function (x) { return money1 ? money(x) : mt[0] === 'ctr' ? num(x, 2) + '%' : num(x); };
    ec = ec || echarts.init(box, null, { renderer: 'svg' });
    var pb = $('acp-png'); if (pb) { pb.classList.remove('hidden'); pb.onclick = function () { png(mt[1] || mt[0]); }; }
    ec.setOption({ animationDuration: 600, grid: { left: 8, right: 8, top: 16, bottom: 24, containLabel: true },
      tooltip: { trigger: 'axis', backgroundColor: dark() ? '#081510' : '#fff', borderColor: dark() ? '#2C3A33' : '#DDE5E0', textStyle: { color: dark() ? '#DDE5E0' : '#081510' }, confine: true, extraCssText: 'max-width:280px;white-space:normal', formatter: function (p) { return p[0].axisValue + '<br><b>' + fm(p[0].value) + '</b>' + evs(p[0].dataIndex).slice(0, 5).map(function (x) { return '<div style="margin-top:4px;overflow-wrap:anywhere" dir="auto">' + esc(x.n ? T.evN : T.evC) + ': ' + esc(x.t.slice(0, 140)) + '</div>'; }).join(''); } },
      xAxis: { type: 'category', data: D.map(function (d) { return String(d.date || '').slice(5); }), axisLine: { lineStyle: { color: gc } }, axisLabel: { color: tc, fontSize: 10 }, axisTick: { show: false } },
      yAxis: { type: 'value', splitLine: { lineStyle: { color: gc } }, axisLabel: { color: tc, fontSize: 10, formatter: function (x) { return num(x, 0); } } },
      series: [{ type: 'line', smooth: true, symbol: 'circle', symbolSize: 7, showSymbol: v.length < 20, data: v, lineStyle: { width: 3, color: mt[2] }, itemStyle: { color: mt[2] },
        areaStyle: { color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [{ offset: 0, color: mt[2] + '55' }, { offset: 1, color: mt[2] + '00' }]) },
        markLine: { silent: true, symbol: 'none', label: { color: tc, fontSize: 10, position: 'insideStartTop', distance: 4, formatter: function () { return '⌀ ' + fm(avg); } }, lineStyle: { type: 'dashed', color: tc }, data: [{ yAxis: avg }].concat(D.map(function (d, i) { var x = evs(i); if (!x.length) return null; var n = x.some(function (y) { return y.n; }); return { xAxis: i, label: { show: false }, lineStyle: { type: 'solid', width: n ? 2 : 1, color: n ? '#D97706' : tc } }; }).filter(Boolean)) } }] }, true); }
  $('acp-chart').insertAdjacentHTML('afterend', '<p id="acp-evl" class="text-xs text-ink-500 mt-2 hidden"></p>');
  $('acp-mt').addEventListener('click', function (e) { var b = e.target.closest('[data-m]'); if (b) { metric = b.dataset.m; chart(); } });
  window.addEventListener('resize', function () { if (ec) ec.resize(); });

  /* ---------- القمع ---------- */
  function funnel() { var imp = +M.impressions || 0, cl = +M.clicks || 0, r = res(M), mx = imp || 1, st = [[T.imp, imp, '#078248'], [T.clicks, cl, '#078248'], [T.res, r, '#147A4D']];
    $('acp-funnel').innerHTML = st.map(function (x, i) { var w = imp ? Math.max(8, Math.sqrt(x[1] / mx) * 100) : 0, rate = i && st[i - 1][1] ? num(x[1] / st[i - 1][1] * 100, 2) + '%' : '';
      return (rate ? '<div class="acp-frate">↓ ' + rate + '</div>' : '') + '<div class="acp-fst"><div class="acp-fbar" style="--c:' + x[2] + ';--w:' + w + '%"></div><div class="acp-flab"><span>' + esc(x[0]) + '</span><b>' + num(x[1]) + '</b></div></div>'; }).join('') +
      (r && M.spend ? '<p class="mt-3 text-xs text-ink-500">' + esc(T.cpr) + ': <b class="text-ink-900">' + money(M.spend / r) + '</b></p>' : ''); if (window.MO) MO.flow($('acp-funnel'), '.acp-fbar'); }

  /* ---------- الملاحظات (بأزرار تنفيذ) ---------- */
  function allAds() { var o = []; A.sets.forEach(function (s) { s.ads.forEach(function (a) { o.push({ a: a, s: s }); }); }); return o; }
  function insights() { var box = $('acp-ins'), out = [], ads = allAds().filter(function (x) { return +x.a.m.impressions >= 1000; }), tot = +M.spend || 0;
    if (ads.length > 1 && ads.some(function (x) { return Math.abs(ctr(x.a.m) - ctr(ads[0].a.m)) > 1e-9; })) { var srt = ads.slice().sort(function (x, y) { return ctr(y.a.m) - ctr(x.a.m); }), best = srt[0], worst = srt[srt.length - 1];
      out.push(['up', '#147A4D', f(T.iBest, iso(best.a.name), num(ctr(best.a.m), 2) + '%'), best.a.id ? '<button type="button" class="acp-ia" data-view="' + esc(best.a.id) + '">' + esc(T.doView) + '</button>' : '']);
      if (ctr(worst.a.m) < ctr(best.a.m) / 2 && +worst.a.m.spend > 0 && on(worst.a.status)) out.push(['down', '#dc2626', f(T.iWorst, iso(worst.a.name), iso(money(worst.a.m.spend)), num(ctr(worst.a.m), 2) + '%'), worst.a.id ? '<button type="button" class="acp-ia red" data-qpause="' + esc(worst.a.id) + '">' + esc(T.doPause) + '</button>' : '']); }
    var rej = allAds().filter(function (x) { return x.a.status === 'rejected' || x.a.reject; }); if (rej.length) out.push(['alert', '#dc2626', f(T.iRej, rej.length), '<button type="button" class="acp-ia" data-view="' + esc(rej[0].a.id) + '">' + esc(T.doView) + '</button>']);
    if (A.sets.length > 1 && tot) { var big = A.sets.slice().sort(function (x, y) { return (+y.m.spend || 0) - (+x.m.spend || 0); })[0], sh = (+big.m.spend || 0) / tot; if (sh > .75) out.push(['pie', '#d97706', f(T.iConc, iso(big.name), Math.round(sh * 100) + '%'), '<button type="button" class="acp-ia" data-jump="spend">' + esc(T.doSets) + '</button>']); }
    var c = ctr(M); if (c != null && +M.impressions > 1000 && c < 1) out.push(['pointer', '#d97706', f(T.iLowCtr, num(c, 2) + '%'), '<button type="button" class="acp-ia" data-jump="weak">' + esc(T.doWeak) + '</button>']);
    var fq = +M.reach > 0 && +M.impressions > 1000 ? M.impressions / M.reach : 0; if (fq >= 3.5 * Math.max(1, Math.sqrt(A.days / 7)) && on(A.status)) out.push(['alert', '#d97706', f(T.iFreq, num(fq, 1)), '<button type="button" class="acp-ia" data-jump="spend">' + esc(T.doSets) + '</button>']);
    if (A.cbo && A.budget && A.budget.type !== 'lifetime' && A.budget.amount && tot && spentDays()) { var pace = tot / spentDays() / A.budget.amount; if (pace < .6 && on(A.status)) out.push(['wallet', '#078248', f(T.iPace, Math.round(pace * 100) + '%'), '<button type="button" class="acp-ia" data-jump="spend">' + esc(T.doSets) + '</button>']); }
    box.classList.toggle('hidden', !out.length);
    box.innerHTML = '<b class="flex items-center gap-2 text-ink-900 mb-2">' + ic('spark', 'w-4 h-4 text-violet-600') + esc(T.insT) + '</b><div class="grid md:grid-cols-2 gap-2">' + out.map(function (x, i) {
      return '<div class="acp-in" style="--c:' + x[1] + ';animation-delay:' + i * 60 + 'ms"><span>' + ic({ up: 'up', down: 'down', alert: 'alert', pie: 'layers', pointer: 'pointer', wallet: 'wallet' }[x[0]] || 'spark', 'w-4 h-4') + '</span><p>' + esc(x[2]) + '</p>' + x[3] + '</div>'; }).join('') + '</div>'; }
  $('acp-ins').addEventListener('click', function (e) { var b = e.target.closest('[data-jump]'); if (b) { $('acp-sort').value = sortBy = b.dataset.jump; fst = 'all'; sets(); $('acp-sets').scrollIntoView({ block: 'start', behavior: 'smooth' }); return; } b = e.target.closest('[data-view]'); if (b) return preview(b.dataset.view); b = e.target.closest('[data-qpause]'); if (b) { var x = findAd(b.dataset.qpause); if (x) ask(adRef(x.a), b); } });

  /* ---------- المجموعات والإعلانات ---------- */
  var fst = 'all', sortBy = 'spend', q = '', closed = {}; try { closed = JSON.parse(sessionStorage.getItem('acp-closed') || '{}'); } catch (e) {}
  function key(m) { return sortBy === 'weak' ? (+m.impressions >= 1000 ? -ctr(m) : -1e9) : sortBy === 'ctr' ? (ctr(m) || 0) : sortBy === 'clicks' ? +m.clicks || 0 : sortBy === 'cpc' ? -(cpc(m) || 1e9) : +m.spend || 0; }
  function findAd(id) { var r = null; A.sets.forEach(function (s) { s.ads.forEach(function (a) { if (a.id === id) r = { a: a, s: s }; }); }); return r; }
  function adRef(a) { return { kind: 'ad_status', id: a.id, name: a.name, get status() { return a.status; }, set status(v) { a.status = v; }, extra: { ad_id: a.id } }; }
  function setRef(s) { return { kind: 'adset_status', id: s.id, name: s.name, get status() { return s.status; }, set status(v) { s.status = v; }, extra: { adset_id: s.id } }; }
  function thumb(a) { var h = 0; for (var i = 0; i < a.name.length; i++) h = (h * 31 + a.name.charCodeAt(i)) >>> 0; var g = [['#078248', '#0CD273'], ['#078248', '#0CD273'], ['#147A4D', '#0CD273'], ['#ea580c', '#f59e0b']][h % 4];
    return a.img ? '<img src="' + esc(a.img) + '" alt="" loading="lazy" referrerpolicy="no-referrer" data-l="' + esc((a.head || a.name || '?').trim().charAt(0)) + '">' : '<span class="acp-ph" style="background:linear-gradient(135deg,' + g[0] + ',' + g[1] + ')">' + esc((a.head || a.name || '?').trim().charAt(0)) + '</span>'; }
  // صور المنصات تنتهي صلاحيتها: نعرض الحرف الأول مكان الصورة المكسورة
  document.addEventListener('error', function (e) { var i = e.target; if (i.tagName !== 'IMG' || i.dataset.l == null) return; var s = document.createElement('span'); s.className = 'acp-ph'; s.style.background = 'linear-gradient(135deg,#078248,#0CD273)'; s.textContent = i.dataset.l; i.replaceWith(s); }, true);
  function sets() { var tot = +M.spend || A.sets.reduce(function (x, s) { return x + (+s.m.spend || 0); }, 0) || 1, ql = q.toLowerCase(), cnt = { all: 0, active: 0, paused: 0, rejected: 0 };
    A.sets.forEach(function (s) { s.ads.forEach(function (a) { cnt.all++; var k = a.status === 'pending_review' ? 'active' : a.status; if (cnt[k] != null) cnt[k]++; }); });
    $('acp-fst').innerHTML = ['all', 'active', 'paused', 'rejected'].filter(function (k) { return k === 'all' || cnt[k]; }).map(function (k) { return '<button type="button" data-fs="' + k + '" class="' + (k === fst ? 'on' : '') + '">' + esc(T[k]) + ' <i>' + cnt[k] + '</i></button>'; }).join('');
    if (!A.sets.length) { $('acp-sets').innerHTML = '<p class="text-sm text-ink-500">' + esc(T.noSets) + '</p>'; return; }
    var shown = 0;
    $('acp-sets').innerHTML = A.sets.slice().sort(function (x, y) { return key(y.m) - key(x.m); }).map(function (s) {
      var ads = s.ads.filter(function (a) { var st = a.status === 'pending_review' ? 'active' : a.status; return (fst === 'all' || st === fst) && (!ql || (a.name + ' ' + a.head + ' ' + a.body + ' ' + s.name).toLowerCase().indexOf(ql) >= 0); }).sort(function (x, y) { return key(y.m) - key(x.m); });
      if (!ads.length && (ql || fst !== 'all')) return ''; shown += ads.length;
      var share = (+s.m.spend || 0) / tot * 100, ctrs = s.ads.filter(function (a) { return +a.m.impressions >= 1000; }).map(function (a) { return ctr(a.m); }), bc = Math.max.apply(null, ctrs.concat([0])), wc = Math.min.apply(null, ctrs.concat([1e9])), one = function (v) { return ctrs.filter(function (x) { return Math.abs(x - v) < 1e-9; }).length === 1; }, mxC = Math.max.apply(null, s.ads.map(function (a) { return +a.m.impressions > 0 ? ctr(a.m) : 0; }).concat([0])),
        mxS = Math.max.apply(null, s.ads.map(function (a) { return +a.m.spend || 0; }).concat([1])), ung = !s.id || s.id.indexOf('ungrouped') >= 0, isC = closed[s.id] && !ql;
      return '<article class="acp-set' + (isC ? ' closed' : '') + '" data-set="' + esc(s.id) + '"><header class="acp-seth"><button type="button" class="acp-chev" data-fold aria-label="' + esc(T.fold + ' ' + s.name) + '" aria-expanded="' + !isC + '">' + ic('chevron-down', 'w-4 h-4') + '</button>' +
        '<div class="min-w-0 flex-1"><div class="flex flex-wrap items-center gap-2"><b class="text-ink-900 truncate" dir="auto">' + esc(s.name) + '</b>' + pill(s.status) + '<span class="text-[11px] text-ink-500">' + esc(s.adsN) + '</span>' + (s.learn === 'LEARNING' ? '<span class="acp-lrn">' + esc(T.learnS) + '</span>' : s.learn === 'FAIL' ? '<span class="acp-lrn w">' + esc(T.learnF) + '</span>' : '') + '</div>' + (s.aud || s.when ? '<p class="text-xs text-ink-600 mt-1">' + [s.aud ? esc(T.aud) + ': <span dir="auto">' + esc(s.aud) + '</span>' : '', esc(s.when)].filter(Boolean).join(' · ') + '</p>' : '') + (s.learn === 'FAIL' ? '<p class="text-xs text-amber-800 mt-1">' + esc(T.learnFH) + '</p>' : '') +
        '<div class="acp-share" title="' + esc(f(T.share, Math.round(share) + '%')) + '"><i style="--w:' + share.toFixed(1) + '%"></i></div>' +
        '<div class="acp-mrow"><span>' + esc(T.spend) + ' <b>' + money(s.m.spend) + '</b></span><span>' + esc(T.clicks) + ' <b>' + num(s.m.clicks) + '</b></span>' + (ctr(s.m) != null ? '<span>' + esc(T.ctr) + ' <b>' + num(ctr(s.m), 2) + '%</b></span>' : '') + (cpc(s.m) ? '<span>' + esc(T.cpc) + ' <b>' + money(cpc(s.m)) + '</b></span>' : '') + '<span class="opacity-70">' + Math.round(share) + '%</span></div></div>' +
        (!A.cbo && !ung ? '<button type="button" class="acp-bchip" data-sbudget="' + esc(s.id) + '"' + (A.spend ? '' : ' disabled') + '>' + ic('wallet', 'w-3.5 h-3.5') + esc(budgetText(s.budget)) + '</button>' : '') +
        (!ung ? '<button type="button" class="acp-sw" data-sset="' + esc(s.id) + '" role="switch"></button>' : '') + '</header>' +
        '<div class="acp-ads">' + (ads.length ? ads.map(function (a, i) { var c = +a.m.impressions > 0 ? ctr(a.m) : null, tag = ctrs.length > 1 && bc > wc && +a.m.impressions >= 1000 ? (c === bc && one(bc) ? '<em class="best">★ ' + esc(T.best) + '</em>' : c === wc && one(wc) ? '<em class="worst">' + esc(T.worst) + '</em>' : '') : '';
          return '<div class="acp-ad" data-ad="' + esc(a.id) + '" tabindex="0" style="animation-delay:' + i * 30 + 'ms"><div class="acp-th">' + thumb(a) + (a.video ? '<span class="acp-vid">▶</span>' : '') + tag + '</div><div class="min-w-0 flex-1">' +
            '<div class="flex items-start gap-2"><b class="flex-1 min-w-0 text-sm text-ink-900 truncate" dir="auto">' + esc(a.name) + '</b>' + (a.id ? '<button type="button" class="acp-sw sm" data-sad="' + esc(a.id) + '" role="switch"></button>' : '') + '</div>' +
            (a.head || a.body ? '<p class="text-xs text-ink-600 line-clamp-2 mt-0.5" dir="auto">' + (a.head ? '<b>' + esc(a.head) + '</b>' + (a.body ? ' - ' : '') : '') + esc(a.body) + '</p>' : '') + (a.reject ? '<p class="text-[11px] text-red-600 mt-1 line-clamp-3">' + ic('alert', 'w-3.5 h-3.5 inline') + ' ' + esc(a.rejectH ? T.likely + ' ' + a.rejectH : a.reject) + '</p>' : '') +
            '<div class="acp-amet"><span><small>' + esc(T.spend) + '</small><b>' + money(a.m.spend) + '</b><i style="--w:' + ((+a.m.spend || 0) / mxS * 100).toFixed(0) + '%"></i></span><span><small>' + esc(T.ctr) + '</small><b>' + (c == null ? '-' : num(c, 2) + '%') + '</b><i style="--w:' + (c && mxC ? (c / mxC * 100).toFixed(0) : 0) + '%;--c:#147A4D"></i></span><span><small>' + esc(T.clicks) + '</small><b>' + num(a.m.clicks) + '</b></span></div></div></div>'; }).join('')
          : '<p class="text-xs text-ink-500 p-3">' + esc(T.noAds) + '</p>') + '</div></article>'; }).join('') || '<p class="text-sm text-ink-500 text-center py-8">' + esc(T.noAds) + '</p>';
    $('acp-sets').querySelectorAll('[data-sset]').forEach(function (b) { swPaint(b, A.sets.filter(function (s) { return s.id === b.dataset.sset; })[0].status); });
    $('acp-sets').querySelectorAll('[data-sad]').forEach(function (b) { swPaint(b, findAd(b.dataset.sad).a.status); });
    requestAnimationFrame(function () { $('acp-sets').querySelectorAll('[style*="--w"]').forEach(function (el) { el.classList.add('go'); }); }); }
  $('acp-fst').addEventListener('click', function (e) { var b = e.target.closest('[data-fs]'); if (b) { fst = b.dataset.fs; sets(); } });
  $('acp-sort').addEventListener('change', function () { sortBy = this.value; sets(); });
  $('acp-q').addEventListener('input', function () { q = this.value.trim(); sets(); });
  $('acp-sets').addEventListener('click', function (e) { var b;
    if ((b = e.target.closest('[data-fold]'))) { var art = b.closest('.acp-set'), id = art.dataset.set; art.classList.toggle('closed'); closed[id] = art.classList.contains('closed') ? 1 : 0; b.setAttribute('aria-expanded', !closed[id]); try { sessionStorage.setItem('acp-closed', JSON.stringify(closed)); } catch (x) {} return; }
    if ((b = e.target.closest('[data-sset]'))) return ask(setRef(A.sets.filter(function (s) { return s.id === b.dataset.sset; })[0]), b);
    if ((b = e.target.closest('[data-sad]'))) { e.stopPropagation(); return ask(adRef(findAd(b.dataset.sad).a), b); }
    if ((b = e.target.closest('[data-sbudget]'))) return budget(A.sets.filter(function (s) { return s.id === b.dataset.sbudget; })[0]);
    if ((b = e.target.closest('[data-ad]'))) preview(b.dataset.ad); });
  $('acp-sets').addEventListener('keydown', function (e) { var b = e.target.closest('[data-ad]'); if (b && e.key === 'Enter' && e.target === b) preview(b.dataset.ad); });

  /* ---------- تشغيل / إيقاف (بتأكيد) ---------- */
  var pop = $('acp-pop');
  pop.addEventListener('click', function (e) { if (e.target === pop || e.target.closest('[data-x]')) pop.close(); });
  // طلب لم يصل تأكيده: نقرأ ما على المنصة الآن ونرسمه، ولا نفترض أنه نُفّذ أو لم يُنفّذ
  function reread(say) { return post({ action: 'state' }).then(function (j) { if (!j.ok) throw 0; var s = j.state; A.status = s.status || A.status; if (s.budget) A.budget = s.budget;
      A.sets.forEach(function (x) { var n = s.sets[x.id]; if (n) { x.status = n.status || x.status; if (n.budget) x.budget = n.budget; } x.ads.forEach(function (a) { if (s.ads[a.id]) a.status = s.ads[a.id]; }); });
      hero(); sets(); insights(); toast(f(T.noConf, say()), 'error'); return true; }).catch(function () { toast(T.noConfX, 'error'); return false; }); }
  function stTxt(ref) { return ref.name + ': ' + (T[ref.status] || ref.status); }
  function applyStatus(ref, to, btn) { var d = { action: ref.kind, to: to }; Object.keys(ref.extra || {}).forEach(function (k) { d[k] = ref.extra[k]; }); if (to === 'active') d.confirm_spend = '1';
    if (btn) btn.classList.add('busy');
    return post(d).then(function (j) { if (!j.ok && j.unknown) throw 0; if (btn) btn.classList.remove('busy'); if (!j.ok) { toast(j.msg || T.err, 'error'); return false; }
      ref.status = to; var tt = toast(to === 'paused' ? (T.pausedMsg || j.msg || T.saved) : (j.msg || T.saved)); if (to === 'paused' && tt) { var ub = document.createElement('button'); ub.type = 'button'; ub.className = 'ms-2 underline font-semibold'; ub.textContent = T.undo; ub.onclick = function () { tt.remove(); if ($('acp-prev').open) $('acp-prev').close(); ask(ref); }; tt.appendChild(ub); } if (ref.kind === 'campaign_status') hero(); sets(); insights(); if ($('acp-prev').open && ref.kind === 'ad_status') preview(ref.id); return true; })
      .catch(function () { return reread(function () { return stTxt(ref); }).then(function (ok) { if (btn) btn.classList.remove('busy'); if (ok && $('acp-prev').open && ref.kind === 'ad_status') preview(ref.id); return ok; }); }); } // عند القراءة تُغلق نافذة التأكيد: الوضع الحقيقي معروض
  function ask(ref, btn) { var st = ref.status, act = on(st);
    if (!act && st !== 'paused') return; if (!act && !A.spend) return toast(T.ownerOnly, 'error');
    if (!A.spend) return toast(T.ownerOnly, 'error');
    if (act) { applyStatus(ref, 'paused', btn); return; } // إيقاف فوري بدون نافذة (بيوقّف الصرف)
    var amt = A.cbo ? budgetText(A.budget) : ref.kind === 'adset_status' ? budgetText((A.sets.filter(function (s) { return s.id === ref.id; })[0] || {}).budget) : T.byAdsets;
    pop.innerHTML = '<form method="dialog" class="p-5 space-y-4" data-ask><div class="flex items-start gap-3"><span class="acp-pi" style="--c:#147A4D">' + ic('play', 'w-5 h-5') + '</span><div class="min-w-0"><b class="text-ink-900 block" dir="auto">' + esc(f(T.resumeQ, ref.name)) + '</b><p class="text-sm text-ink-500 mt-1">' + esc(f(T.spendOk, amt)) + '</p></div></div>' +
      '<div class="flex gap-2"><button class="btn-primary flex-1">' + esc(T.resume) + '</button><button type="button" class="btn-ghost" data-x>' + esc(T.cancel) + '</button></div></form>';
    var fm = pop.querySelector('[data-ask]'), go = fm.querySelector('.btn-primary');
    fm.addEventListener('submit', function (e) { e.preventDefault(); go.disabled = true; go.textContent = T.loading; applyStatus(ref, 'active', btn).then(function (ok) { if (ok) pop.close(); else { go.disabled = false; go.textContent = T.resume; } }); });
    pop.showModal(); }
  document.querySelector('.acp-sw.big').addEventListener('click', function () { ask(camp, this); });

  /* ---------- الميزانية ---------- */
  function budget(set) { var b = (set ? set.budget : A.budget) || { amount: '', type: 'daily' }, cur0 = +b.amount || 0, types = set ? (A.meta ? ['daily', 'lifetime'] : [b.type === 'lifetime' ? 'lifetime' : 'daily']) : A.types, mn = +A.min || 0, low = mn || 0.01, dis = function (k) { return types.indexOf(k) < 0 ? ' disabled' : ''; };
    pop.innerHTML = '<form method="dialog" class="p-5 space-y-3 w-[min(420px,92vw)]" data-bf><b class="block text-ink-900">' + esc(T.budgetT) + (set ? ' · <span dir="auto">' + esc(set.name) + '</span>' : '') + '</b><p class="text-xs text-ink-500">' + esc(f(T.now, budgetText(b))) + '</p>' +
      '<div class="acp-step"><button type="button" data-st="-0.1" aria-label="-10%">−</button><input name="amount" type="text" inputmode="decimal" autocomplete="off" required aria-label="' + esc(T.budgetT) + '" value="' + esc(b.amount) + '" dir="ltr"><span>' + esc(A.cur) + '</span><button type="button" data-st="0.1" aria-label="+10%">+</button></div>' +
      '<div class="flex flex-wrap gap-1.5">' + ['-20', '+10', '+20', '+50'].map(function (p) { return '<button type="button" class="acp-q" data-pc="' + p + '">' + p + '%</button>'; }).join('') + '<div class="acp-seg !p-0.5 ms-auto"><label><input type="radio" name="type" value="daily"' + (b.type !== 'lifetime' ? ' checked' : '') + dis('daily') + '><span>' + esc(T.daily) + '</span></label><label><input type="radio" name="type" value="lifetime"' + (b.type === 'lifetime' ? ' checked' : '') + dis('lifetime') + '><span>' + esc(T.lifetime) + '</span></label></div></div>' +
      '<p class="acp-delta" data-dl></p><p class="text-xs text-amber-800 bg-amber-50 rounded-lg p-2 hidden" data-lw>' + esc(T.lifeWarn) + '</p><p class="text-[11px] text-ink-500">' + esc([types.length < 2 ? T.noType : '', mn ? f(T.min, money(mn)) : ''].filter(Boolean).join(' ')) + '</p><div class="flex gap-2"><button class="btn-primary flex-1" disabled>' + esc(T.save) + '</button><button type="button" class="btn-ghost" data-x>' + esc(T.cancel) + '</button></div></form>';
    var fm = pop.querySelector('[data-bf]'), go = fm.querySelector('.btn-primary');
    var amt = function () { return window.adsAmt(fm.amount.value); };
    function upd() { var v = amt() || 0, same = fm.querySelector('[name=type]:checked').value === (b.type || 'daily'), d = same ? v - cur0 : 0, daily = fm.querySelector('[name=type]:checked').value === 'daily';
      fm.querySelector('[data-dl]').innerHTML = (cur0 && d ? '<b class="' + (d > 0 ? 'text-amber-700' : 'text-lime-700') + '">' + (d > 0 ? '+' : '') + esc(f(T.delta, money(d))) + '</b> · ' : '') + (daily && v ? esc(f(T.perMonth, money(v * 30))) : '');
      fm.querySelector('[data-lw]').classList.toggle('hidden', daily || same); go.disabled = !(v > 0) || (daily && v < mn) || (same && v === cur0); }
    fm.addEventListener('click', function (e) { var s = e.target.closest('[data-st]'), p = e.target.closest('[data-pc]'), v = amt() || cur0 || 1;
      if (s) fm.amount.value = Math.max(low, v * (1 + +s.dataset.st)).toFixed(2); if (p) fm.amount.value = Math.max(low, (cur0 || v) * (1 + parseFloat(p.dataset.pc) / 100)).toFixed(2); if (s || p) upd(); });
    fm.addEventListener('input', upd); fm.addEventListener('change', upd); upd();
    fm.addEventListener('submit', function (e) { e.preventDefault(); go.disabled = true; go.textContent = T.loading; var d = { action: 'budget', amount: amt(), type: fm.querySelector('[name=type]:checked').value, confirm_spend: '1' }; if (set) d.adset_id = set.id;
      var fire = function () { post(d).then(function (j) {
        if (j.need === 'big') { go.disabled = false; go.textContent = T.save; pop.close(); return fxOk(j.msg, function () { d.confirm_big = '1'; fire(); }, { danger: true, ok: T.save }); }
        if (!j.ok && j.unknown) throw 0;
        if (!j.ok) { go.disabled = false; go.textContent = T.save; return toast(j.msg || T.err, 'error'); } var nb = { amount: j.amount == null ? +d.amount : +j.amount, type: d.type }; if (set) set.budget = nb; else A.budget = nb; pop.close(); undoBudget(toast(j.msg || T.saved), set, b); hero(); sets(); insights(); })
        .catch(function () { return reread(function () { return budgetText(set ? set.budget : A.budget); }).then(function (ok) { if (ok && pop.open) pop.close(); go.disabled = false; go.textContent = T.save; }); }); }; fire(); });
    pop.showModal(); fm.amount.focus(); fm.amount.select(); }
  // تراجع عن آخر تعديل: يعيد المبلغ السابق بعد تأكيد، ويمر بفحوص الخادم نفسها
  function undoBudget(tt, set, old) { if (!tt || !(+old.amount > 0)) return; var ub = document.createElement('button'); ub.type = 'button'; ub.className = 'ms-2 underline font-semibold'; ub.textContent = T.undo; tt.appendChild(ub);
    ub.onclick = function () { tt.remove(); var d = { action: 'budget', amount: +old.amount, type: old.type || 'daily', confirm_spend: '1', undo: '1' }; if (set) d.adset_id = set.id;
      var fire = function () { post(d).then(function (j) { if (j.need === 'big') return fxOk(j.msg, function () { d.confirm_big = '1'; fire(); }, { danger: true, ok: T.undo }); if (!j.ok && j.unknown) throw 0; if (!j.ok) return toast(j.msg || T.err, 'error');
        var nb = { amount: d.amount, type: d.type }; if (set) set.budget = nb; else A.budget = nb; toast(j.msg || T.saved); hero(); sets(); insights(); }).catch(function () { return reread(function () { return budgetText(set ? set.budget : A.budget); }); }); };
      fxOk(f(T.undoB, budgetText(old)), fire, { ok: T.undo }); }; }
  var cp = $('acp-copy'); if (cp) cp.addEventListener('click', function () { fxOk(f(T.copyQ, camp.name), function () { var sp = cp.querySelector('span'), w = sp.textContent; cp.disabled = true; sp.textContent = T.loading;
    post({ action: 'copy' }).then(function (j) { toast(j.msg || T.err, j.ok ? 'success' : 'error'); }).catch(function () { toast(T.copyU, 'error'); }).then(function () { cp.disabled = false; sp.textContent = w; }); }, { ok: T.copyB }); });
  document.querySelector('.acp-budget').addEventListener('click', function () { if (A.cbo && A.spend && A.types.length) budget(null); });

  /* ---------- معاينة الإعلان ---------- */
  var pv = $('acp-prev'); pv.addEventListener('click', function (e) { if (e.target === pv || e.target.closest('[data-x]')) pv.close(); var b = e.target.closest('[data-pvsw]'); if (b) ask(adRef(findAd(b.dataset.pvsw).a), b); });
  function preview(id) { var x = findAd(id); if (!x) return; var a = x.a, c = +a.m.impressions > 0 ? ctr(a.m) : null, dom = ''; try { dom = a.link ? new URL(a.link).hostname.replace(/^www\./, '') : ''; } catch (e) {}
    pv.innerHTML = '<div class="grid md:grid-cols-[320px_minmax(0,1fr)]"><div class="acp-phonebg"><div class="acp-phone"><div class="flex items-center gap-2 p-3"><span class="acp-pav">' + esc((A.acc || 'A').charAt(0)) + '</span><div class="min-w-0"><b class="block text-[13px] text-[#081510] truncate">' + esc(A.acc || '') + '</b><small class="text-[11px] text-[#5C6862]">' + esc(T.sponsored) + ' · 🌐</small></div></div>' +
      (a.body ? '<p class="px-3 pb-2 text-[13px] text-[#081510] whitespace-pre-line" dir="auto">' + esc(a.body) + '</p>' : '') + '<div class="acp-pimg">' + thumb(a) + (a.video ? '<span class="acp-vid big">▶</span>' : '') + '</div>' +
      '<div class="flex items-center gap-2 bg-[#F0F4F1] px-3 py-2"><div class="min-w-0 flex-1"><small class="block text-[10px] uppercase text-[#5C6862] truncate">' + esc(dom) + '</small><b class="block text-[13px] text-[#081510] truncate" dir="auto">' + esc(a.head || a.name) + '</b></div><span class="rounded-md bg-[#DDE5E0] px-2.5 py-1.5 text-[11px] font-bold text-[#081510]">' + esc(T.learn) + '</span></div>' +
      '<div class="flex justify-around border-t border-[#DDE5E0] py-2 text-[11px] text-[#5C6862]"><span>👍</span><span>💬</span><span>↗</span></div></div></div>' +
      '<div class="p-5 space-y-4"><div class="flex items-start gap-2"><div class="min-w-0 flex-1"><b class="block text-lg text-ink-900" dir="auto">' + esc(a.name) + '</b><span class="text-xs text-ink-500" dir="auto">' + esc(x.s.name) + '</span></div>' + (a.id ? '<button type="button" class="acp-sw" data-pvsw="' + esc(a.id) + '" role="switch"></button>' : '') + '<button type="button" class="p-2 rounded-xl text-ink-500 hover:bg-ink-100" data-x aria-label="' + esc(T.close) + '">' + ic('x', 'w-5 h-5') + '</button></div>' +
      (a.reject ? '<div class="rounded-xl bg-red-50 border border-red-200 p-3 text-sm text-red-800"><b>' + esc(T.reject) + ':</b> ' + '<span dir="auto">' + esc(a.reject) + '</span>' + (a.rejectH ? '<span class="block mt-1">' + esc(T.likely + ' ' + a.rejectH) + '</span>' : '') + '</div>' : '') +
      '<div class="grid grid-cols-2 gap-2">' + [[T.spend, money(a.m.spend)], [T.imp, num(a.m.impressions)], [T.clicks, num(a.m.clicks)], [T.ctr, c == null ? '-' : num(c, 2) + '%'], [T.cpc, cpc(a.m) ? money(cpc(a.m)) : '-'], [T.res, num(res(a.m))]].map(function (k) { return '<div class="rounded-xl bg-ink-50 p-3"><small class="block text-[11px] text-ink-500">' + esc(k[0]) + '</small><b class="text-ink-900 tabular-nums" dir="ltr">' + esc(k[1]) + '</b></div>'; }).join('') + '</div>' +
      '<div class="flex flex-wrap gap-2">' + (a.link ? '<a class="btn-ghost !text-sm" target="_blank" rel="noopener" href="' + esc(a.link) + '">' + ic('globe', 'w-4 h-4') + esc(T.open) + '</a>' : '') + (a.post ? '<a class="btn-ghost !text-sm" target="_blank" rel="noopener" href="' + esc(a.post) + '">' + ic('eye', 'w-4 h-4') + esc(T.post) + '</a>' : '') + '</div><div data-more></div></div></div>'; if (window.ADMore) window.ADMore(a);
    var sw = pv.querySelector('[data-pvsw]'); if (sw) swPaint(sw, a.status); if (!pv.open) pv.showModal(); }

  /* ---------- كيبورد ---------- */
  document.addEventListener('keydown', function (e) { if (e.ctrlKey || e.metaKey || e.altKey || /INPUT|TEXTAREA|SELECT/.test(e.target.tagName) || document.querySelector('dialog[open]')) return;
    if (e.key === '/') { e.preventDefault(); $('acp-q').focus(); } else if (e.key === 'b') location.href = A.back; else if (/^[1-6]$/.test(e.key) && MT[+e.key - 1]) { metric = MT[+e.key - 1][0]; chart(); } });

  hero(); kpis(); chart(); funnel(); insights(); sets();
  new MutationObserver(function () { if (ec) { chart(); } }).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
})();
