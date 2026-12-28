/* الحملات (باقي الأفكار): درجة الصحة، أعمدة محسوبة، اختيار الأعمدة، تجميع، عرض كروت، تصدير CSV،
   ميزانية جماعية بالنسبة، إيقاف طوارئ، إجمالي بعملة واحدة */
(function () {
  var Z = window.ADS2, C = window.ADX2; if (!Z || !C) return; var S = C.s, D = Z.D, esc = Z.esc, fmt = Z.fmt, money = Z.money, num = Z.num;
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  var store = { get: function (k, d) { try { var v = localStorage.getItem('ads_' + C.ws + '_' + k); return v == null ? d : JSON.parse(v); } catch (e) { return d; } }, set: function (k, v) { try { localStorage.setItem('ads_' + C.ws + '_' + k, JSON.stringify(v)); } catch (e) {} } };
  // تفضيلات العضو من الخادم، فتتبعه على كل أجهزته. وما كان محفوظًا في المتصفح يُنقل مرة واحدة
  var UI = C.ui || { colkeys: store.get('colkeys', null), view: store.get('view', ''), grp: store.get('grp', '') }, ut = 0;
  function saveUi(k, v) { if (JSON.stringify(UI[k]) === JSON.stringify(v)) return; UI[k] = v; clearTimeout(ut); ut = setTimeout(function () { post('ui_pref', UI); }, 600); }
  function post(a, v) { var fd = new FormData(); fd.append('_csrf', C.csrf); fd.append('action', a); fd.append('ajax', '1'); fd.append('v', JSON.stringify(v)); return fetch(C.aiUrl, { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true }).then(function (r) { return r.json(); }).catch(function () { return { ok: false }; }); }
  var table = $('#ads-table'), tb = table.tBodies[0], headRow = table.tHead.rows[0];

  // ---- (2) درجة الصحة: من الخادم، بمقارنة الحملة بحملات منصتها وحسب هدفها
  D.forEach(function (d) {
    var sc = d.x.score == null ? null : d.x.score;
    d.score = sc;
    var cls = sc == null ? 'bg-ink-100 text-ink-500' : sc >= 70 ? 'bg-lime-100 text-lime-800' : sc >= 45 ? 'bg-amber-50 text-amber-800' : 'bg-red-50 text-red-700';
    d.r.children[1].insertAdjacentHTML('beforeend', '<span class="ads-score inline-block mt-1 text-[11px] font-semibold rounded px-1.5 py-0.5 tabular-nums ' + cls + '" title="' + esc(S.scoreTip) + '">' + esc(S.score) + ': ' + (sc == null ? '-' : sc) + '</span>');
  });

  // ---- (8) أعمدة محسوبة
  var extra = [[S.cpm, function (d) { return d.v[1] ? d.v[0] / d.v[1] * 1000 : null; }, 1], [S.cpr, function (d) { return d.v[5] ? d.v[0] / d.v[5] : null; }, 1],
    [S.use, function (d) { return d.b && d.b[1] === 'lifetime' && d.b[0] && d.x.life ? d.v[0] / d.b[0] * 100 : null; }, 0]];
  var actTh = headRow.lastElementChild;
  extra.forEach(function (x, k) {
    var th = document.createElement('th'); th.className = 'text-end p-3 whitespace-nowrap'; th.textContent = x[0]; headRow.insertBefore(th, actTh);
    D.forEach(function (d) { var v = x[1](d), td = document.createElement('td'); td.className = 'p-3 text-end whitespace-nowrap tabular-nums'; td.dir = 'ltr'; td.style.textAlign = 'end';
      if (k === 2 && v == null && d.b && d.b[1] === 'lifetime') td.title = S.useNo;
      td.textContent = v == null ? '-' : x[2] ? money(v, d.cur) : Math.round(v) + '%'; d['x' + k] = v; d.r.insertBefore(td, d.r.lastElementChild); });
  });

  // ---- شريط أدوات
  var hdr = table.closest('section').querySelector('.p-4.border-b');
  var bar = document.createElement('div'); bar.className = 'w-full flex flex-wrap items-center gap-2 mt-3 text-sm'; hdr.classList.add('flex-wrap', 'gap-2'); hdr.appendChild(bar);
  bar.innerHTML = '<label class="flex items-center gap-1.5 text-ink-600">' + esc(S.group) + ' <select id="ads-grp" class="input !h-8 !py-0 !w-auto text-sm"><option value="">' + esc(S.gNone) + '</option><option value="accn">' + esc(S.gAcc) + '</option><option value="pf">' + esc(S.gPf) + '</option><option value="st">' + esc(S.gSt) + '</option></select></label>'
    + '<div class="inline-flex rounded-lg border border-ink-200 overflow-hidden" role="group" aria-label="' + esc(S.view) + '"><button type="button" data-view="table" class="px-3 h-8">' + esc(S.vTable) + '</button><button type="button" data-view="cards" class="px-3 h-8 border-s border-ink-200">' + esc(S.vCards) + '</button></div>'
    + '<div class="relative"><button type="button" id="ads-colbtn" aria-expanded="false" class="btn-ghost !h-8 !py-0 text-sm">' + esc(S.colsBtn) + ' ▾</button><div id="ads-cols" class="hidden absolute z-30 mt-1 w-56 card p-2 space-y-1"></div></div>'
    + '<button type="button" id="ads-csv" class="btn-ghost !h-8 !py-0 text-sm">⤓ ' + esc(S.csv) + '</button>'
    + (!C.canSpend ? '' : '<details class="ads-moremenu relative ms-auto"><summary class="btn-ghost !h-8 !py-0 text-sm cursor-pointer list-none">' + esc(S.moreMenu) + ' ▾</summary><div class="absolute end-0 z-30 mt-1 w-56 card p-2"><button type="button" id="ads-stop" class="w-full text-start rounded-lg text-red-700 hover:bg-red-50 px-3 h-10 text-sm font-semibold">■ ' + esc(S.stopAll) + '</button></div></details>');
  document.addEventListener('click', function (e) { var m = $('.ads-moremenu', bar); if (m && !m.contains(e.target)) m.open = false; });

  // ---- (7) اختيار الأعمدة
  var KEYS = ['sel', 'name', 'status', 'budget', 'spend', 'imp', 'clicks', 'ctr', 'cpc', 'results', 'cpm', 'cpr', 'use', 'act'];
  var heads = [].slice.call(headRow.children), hidden = UI.colkeys || ['cpm', 'cpr', 'use']; // بالاسم لا بالرقم، حتى لا يختفي عمود آخر إن تغيّر الترتيب
  var colBox = $('#ads-cols'), M = (window.ADS_SM || {}).T || {}, MID = KEYS.slice(2, -1), label = {};
  heads.forEach(function (th, i) { label[KEYS[i]] = th.textContent.replace(/[↕↑↓]/g, '').trim(); });
  $$('tr', table).forEach(function (tr) { if (!tr.classList.contains('ads-grow')) [].forEach.call(tr.children, function (c, i) { c.dataset.c = KEYS[i]; }); }); // كل خلية باسم عمودها، فالترتيب يتغيّر بأمان
  var ord = (UI.ord || []).filter(function (k) { return MID.indexOf(k) >= 0; }); MID.forEach(function (k) { if (ord.indexOf(k) < 0) ord.push(k); });
  function applyOrd() { $$('tr', table).forEach(function (tr) { if (tr.classList.contains('ads-grow')) return; var by = {}; [].forEach.call(tr.children, function (c) { by[c.dataset.c] = c; }); if (by.act) ord.forEach(function (k) { if (by[k]) tr.insertBefore(by[k], by.act); }); }); }
  function drawCols() {
    colBox.innerHTML = ord.map(function (k, i) { return '<div class="ads-cr1" draggable="true" data-k="' + k + '" title="' + esc(M.drag) + '"><label><input type="checkbox" data-col="' + k + '"' + (hidden.indexOf(k) < 0 ? ' checked' : '') + '> <span>' + esc(label[k]) + '</span></label><button type="button" data-mv="-1"' + (i ? '' : ' disabled') + ' aria-label="' + esc(fmt(M.up, label[k])) + '">↑</button><button type="button" data-mv="1"' + (i < ord.length - 1 ? '' : ' disabled') + ' aria-label="' + esc(fmt(M.down, label[k])) + '">↓</button></div>'; }).join('')
      + '<div class="border-t border-ink-200 mt-1 pt-1"><label class="flex items-center gap-2 px-2 py-1.5"><input type="checkbox" data-dense' + (UI.dense ? ' checked' : '') + '> ' + esc(M.dense) + '</label><button type="button" data-ordx class="link px-2 py-1.5">' + esc(M.reset) + '</button></div>';
  }
  function setOrd(a) { ord = a; saveUi('ord', ord.slice()); applyOrd(); drawCols(); }
  function move(k, to) { var a = ord.filter(function (x) { return x !== k; }); a.splice(to, 0, k); setOrd(a); }
  colBox.addEventListener('click', function (e) { e.stopPropagation(); if (e.target.closest('[data-ordx]')) return setOrd(MID.slice()); var b = e.target.closest('[data-mv]'); if (!b) return; var k = b.closest('[data-k]').dataset.k, d = +b.dataset.mv; move(k, ord.indexOf(k) + d);
    var n = $('[data-k="' + k + '"] [data-mv="' + d + '"]', colBox); if (n.disabled) n = $('[data-k="' + k + '"] [data-mv="' + (-d) + '"]', colBox); n.focus(); });
  // السحب من القائمة أو من رأس الجدول نفسه
  var drag = ''; heads.forEach(function (th, i) { if (i > 1 && i < heads.length - 1) { th.draggable = true; $$('a', th).forEach(function (a) { a.draggable = false; }); } });
  [colBox, table.tHead].forEach(function (box) {
    var of = function (e) { var x = e.target.closest && e.target.closest('[data-k],th[data-c]'); return x && MID.indexOf(x.dataset.k || x.dataset.c) >= 0 ? x : null; }, clr = function () { $$('.ads-over').forEach(function (x) { x.classList.remove('ads-over'); }); };
    box.addEventListener('dragstart', function (e) { var x = of(e); if (!x) return; drag = x.dataset.k || x.dataset.c; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', drag); });
    box.addEventListener('dragover', function (e) { var x = of(e); if (!drag || !x) return; e.preventDefault(); clr(); x.classList.add('ads-over'); });
    box.addEventListener('drop', function (e) { var x = of(e); if (!drag || !x) return; e.preventDefault(); clr(); var to = ord.indexOf(x.dataset.k || x.dataset.c), k = drag; drag = ''; if (ord.indexOf(k) !== to) move(k, to); });
    box.addEventListener('dragend', function () { drag = ''; clr(); });
  });
  applyOrd(); drawCols(); table.classList.toggle('dense', !!UI.dense);
  function applyCols() { $$('tr', table).forEach(function (tr) { [].forEach.call(tr.children, function (c) { if (tr.classList.contains('ads-grow')) return; c.style.display = hidden.indexOf(c.dataset.c) >= 0 ? 'none' : ''; }); }); }
  colBox.addEventListener('change', function (e) { if (e.target.dataset.dense != null) { saveUi('dense', e.target.checked ? 1 : 0); table.classList.toggle('dense', e.target.checked); return; } var i = e.target.dataset.col; hidden = hidden.filter(function (x) { return x !== i; }); if (!e.target.checked) hidden.push(i); saveUi('colkeys', hidden.slice()); applyCols(); });
  // ثابتة على الشاشة: بطاقة الجدول تقص ما يخرج عنها
  function placeCols() { if (colBox.classList.contains('hidden')) return; var r = $('#ads-colbtn').getBoundingClientRect(), up = innerHeight - r.bottom < 280 && r.top > innerHeight - r.bottom, w = colBox.offsetWidth, x = document.documentElement.dir === 'rtl' ? r.right - w : r.left;
    colBox.style.left = Math.max(8, Math.min(x, innerWidth - w - 8)) + 'px'; colBox.style.top = up ? 'auto' : r.bottom + 4 + 'px'; colBox.style.bottom = up ? innerHeight - r.top + 4 + 'px' : 'auto'; colBox.style.margin = 0; colBox.style.maxHeight = Math.max(160, (up ? r.top : innerHeight - r.bottom) - 16) + 'px'; }
  addEventListener('scroll', placeCols, { passive: true }); addEventListener('resize', placeCols);
  $('#ads-colbtn').onclick = function (e) { e.stopPropagation(); this.setAttribute('aria-expanded', !colBox.classList.toggle('hidden')); placeCols(); };
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !colBox.classList.contains('hidden')) { colBox.classList.add('hidden'); $('#ads-colbtn').setAttribute('aria-expanded', false); $('#ads-colbtn').focus(); } });
  document.addEventListener('click', function (e) { if (!e.target.closest('#ads-cols')) colBox.classList.add('hidden'); });
  applyCols();

  // ---- (5) تجميع
  var grp = $('#ads-grp'); grp.value = UI.grp || '';
  var stLabel = function (d) { var b = $('[data-c="status"]', d.r); return b ? b.textContent.trim() : d.st; };
  function applyGroup() {
    $$('.ads-grow', tb).forEach(function (r) { r.remove(); });
    var k = grp.value; saveUi('grp', k);
    if (!k) return;
    var groups = {}, order = [];
    $$('.ads-row', tb).forEach(function (r) { var d = D.filter(function (x) { return x.r === r; })[0]; var key = k === 'st' ? stLabel(d) : k === 'pf' ? (d.r.children[1].querySelector('.text-xs') || {}).textContent.split('·')[0].trim() : (d.accn || '-'); if (!groups[key]) { groups[key] = []; order.push(key); } groups[key].push(d); });
    order.forEach(function (key) {
      var ds = groups[key], f = grp.value, G = ((C.grp || {})[f] || {})[f === 'accn' ? ds[0].accn : ds[0][f]] || { n: ds.length, t: {} }, tot = G.t; // إجمالي المجموعة في كل الصفحات
      var tr = document.createElement('tr'); tr.className = 'ads-grow bg-ink-50/70';
      tr.innerHTML = '<td colspan="' + headRow.children.length + '" class="px-3 py-2 text-xs font-semibold text-ink-700">' + esc(key) + ' <span class="text-ink-500 font-normal">· ' + esc(fmt(S.grpN, G.n) + (G.n > ds.length ? ' (' + fmt(S.grpHere, ds.length) + ')' : '')) + ' · ' + Object.keys(tot).map(function (c) { return esc(money(tot[c], c)); }).join(' + ') + '</span></td>';
      tb.appendChild(tr); ds.forEach(function (d) { tb.appendChild(d.r); });
    });
  }
  grp.addEventListener('change', applyGroup); applyGroup();
  // ---- (6) عرض كروت
  var cards = document.createElement('div'); cards.id = 'ads-cards'; cards.className = 'hidden p-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3';
  table.parentNode.insertAdjacentElement('afterend', cards);
  var shown = innerWidth < 768 ? 20 : 1e9;
  function drawCards() {
    var left = D.length - shown;
    cards.innerHTML = D.slice(0, shown).map(function (d) {
      var i = D.indexOf(d), sel = $('.ads-sel', d.r).checked;
      return '<div class="ads-card rounded-2xl border ' + (sel ? 'border-brand-500 bg-brand-50' : 'border-ink-200') + ' p-4 cursor-pointer hover:shadow-md transition" data-i="' + i + '">'
        + '<div class="flex items-start gap-2"><input type="checkbox" class="ads-csel mt-1" data-i="' + i + '"' + (sel ? ' checked' : '') + ' aria-label="' + esc(d.name) + '">' + ($('.ads-pin', d.r) || { outerHTML: '' }).outerHTML + '<div class="min-w-0 flex-1"><b class="block truncate text-ink-900" dir="auto">' + esc(d.name) + '</b><div class="text-xs text-ink-500 truncate">' + esc(d.accn) + '</div></div></div><div class="mt-2">' + $('[data-c="status"]', d.r).innerHTML + '</div>'
        + '<div class="grid grid-cols-3 gap-2 mt-3 text-center"><div><div class="text-[11px] text-ink-500">' + esc(S.cols[0]) + '</div><b class="text-sm tabular-nums" dir="ltr">' + esc(money(d.v[0], d.cur)) + '</b></div><div><div class="text-[11px] text-ink-500">' + esc(S.cols[3]) + '</div><b class="text-sm tabular-nums" dir="ltr">' + num(d.v[3]) + '%</b></div><div><div class="text-[11px] text-ink-500">' + esc(S.cols[5]) + '</div><b class="text-sm tabular-nums">' + num(d.v[5]) + '</b></div></div>'
        + '<div class="mt-3 flex items-center justify-between text-xs"><span class="text-ink-600">' + esc(($('.ads-budget', d.r) || $('[data-c="budget"]', d.r)).textContent.trim()) + (d.b && d.b[2] && C.canSpend ? ' <button type="button" data-bedit class="btn-ghost !py-1 !px-2 text-xs">' + esc(S.edit) + '</button>' : '') + '</span>' + ($('.ads-score', d.r) ? $('.ads-score', d.r).outerHTML : '') + '</div></div>';
    }).join('') + (left > 0 ? '<button type="button" class="btn-ghost col-span-full ads-cmore">' + esc(fmt(S.moreCards, left)) + '</button>' : '');
  }
  cards.addEventListener('click', function (e) {
    if (e.target.closest('.ads-cmore')) { var at = shown; shown += 20; drawCards(); var nx = $('.ads-card[data-i="' + at + '"] input', cards); if (nx) nx.focus({ preventScroll: true }); return; }
    var cb = e.target.closest('.ads-csel'), c = e.target.closest('.ads-card'); if (!c) return; var d = D[+c.dataset.i];
    if (e.target.closest('[data-rsw], [data-bedit]')) return; // يتولاهما ui-ads6
    if (cb) { $('.ads-sel', d.r).checked = cb.checked; $('.ads-sel', d.r).dispatchEvent(new Event('change', { bubbles: true })); drawCards(); return; }
    Z.quick(d);
  });
  Z.redraw = function () { if (!cards.classList.contains('hidden')) drawCards(); };
  function setView(v, byUser) {
    var cv = v === 'cards'; if (byUser) saveUi('view', v); grp.parentNode.classList.toggle('hidden', cv); $('#ads-colbtn').parentNode.classList.toggle('hidden', cv); // لا أثر لهما في البطاقات
    table.parentNode.classList.toggle('hidden', cv); cards.classList.toggle('hidden', !cv);
    $$('[data-view]', bar).forEach(function (b) { var on = b.dataset.view === v; b.className = b.className.replace(/ ?(bg-brand-600 text-white|text-ink-700)/g, '') + (on ? ' bg-brand-600 text-white' : ' text-ink-700'); b.setAttribute('aria-pressed', on); });
    if (cv) drawCards();
  }
  $$('[data-view]', bar).forEach(function (b) { b.onclick = function () { setView(b.dataset.view, true); }; });
  setView(innerWidth < 768 ? 'cards' : UI.view || 'table');

  // ---- (11) تصدير CSV للي ظاهر
  $('#ads-csv').onclick = function () {
    location.href = C.csvUrl; // الخادم يصدّر كل الحملات المطابقة بالأعمدة نفسها دائمًا
  };

  // ---- (26) إيقاف طوارئ
  if ($('#ads-stop')) $('#ads-stop').onclick = function () {
    var d = Z.dialog(S.stopTitle, '<p class="text-sm text-red-800 bg-red-50 border border-red-200 rounded-xl p-3">' + esc(S.stopText) + '</p><input class="input mt-3 st" aria-label="STOP" dir="ltr" placeholder="STOP" autocomplete="off"><div class="flex justify-end gap-2 mt-4"><button type="button" class="btn-ghost cn">' + esc(S.cancel) + '</button><button type="button" class="go rounded-xl bg-red-600 text-white font-semibold px-4 py-2 disabled:opacity-40" disabled>' + esc(S.stopAll) + '</button></div>');
    var st = $('.st', d), go = $('.go', d); st.oninput = function () { go.disabled = st.value.trim().toUpperCase() !== 'STOP'; }; $('.cn', d).onclick = function () { d.close(); }; st.focus();
    go.onclick = function () { go.disabled = true; go.textContent = S.loading; Z.postForm(C.bulkUrl, { action: 'stop_all', confirm_text: 'STOP' }); };
  };

  // ---- (18) ميزانية جماعية بالنسبة - زرار في شريط الاختيار
  var bulk = $('#ads-bulk');
  var addBud = function () {
    if (!C.canSpend || bulk.classList.contains('hidden') || $('[data-b=bud]', bulk)) return;
    var cmp = $('[data-b=cmp]', bulk); if (!cmp) return;
    cmp.insertAdjacentHTML('beforebegin', '<button type="button" data-b="bud" class="rounded-lg bg-white/15 hover:bg-white/25 px-3 py-1.5">' + esc(S.bBudget) + '</button>');
  }; new MutationObserver(addBud).observe(bulk, { childList: true }); addBud(); // قد يكون الاختيار باقيًا من صفحة سابقة
  bulk.addEventListener('click', function (e) {
    if (!e.target.closest('[data-b=bud]')) return;
    var sel = Z.sel(), ok = sel.filter(function (d) { return d.b && d.b[2]; }), skip = sel.length - ok.length, pct = 10; if (sel.length > 50) { if (window.fxToast) fxToast(S.selMax, 'info'); return; }
    var dg = Z.dialog(S.bBudTitle, (skip ? '<p class="text-xs text-amber-800 bg-amber-50 rounded-lg p-2 mb-3">' + esc(fmt(S.bBudSkip, skip)) + '</p>' : '')
      + '<div class="flex flex-wrap gap-1.5 mb-3">' + [-30, -20, -10, 10, 20, 30].map(function (p) { return '<button type="button" data-p="' + p + '" class="rounded-full border px-3 py-1 text-sm" dir="ltr">' + (p > 0 ? '+' : '') + p + '%</button>'; }).join('') + '</div>'
      + '<ul class="lst text-sm space-y-1 max-h-60 overflow-y-auto"></ul>'
      + '<label class="mt-3 flex items-start gap-2 text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-xl p-3"><input type="checkbox" class="cf mt-0.5"><span>' + esc(fmt(S.bBudConfirm, ok.length)) + '</span></label>'
      + '<div class="flex justify-end gap-2 mt-4"><button type="button" class="btn-ghost cn">' + esc(S.cancel) + '</button><button type="button" class="btn-primary go" disabled>' + esc(S.save) + '</button></div>');
    var draw = function () {
      $$('[data-p]', dg).forEach(function (b) { b.className = 'rounded-full border px-3 py-1 text-sm ' + (+b.dataset.p === pct ? 'bg-brand-600 text-white border-brand-600' : 'border-ink-200'); });
      $('.lst', dg).innerHTML = ok.map(function (d) { var n = d.b[0] * (1 + pct / 100); return '<li class="flex justify-between gap-3"><span class="truncate">' + esc(d.name) + '</span><span class="tabular-nums whitespace-nowrap" dir="ltr">' + esc(money(d.b[0], d.cur)) + ' → <b>' + esc(money(n, d.cur)) + '</b></span></li>'; }).join('');
      $('.cf', dg).checked = false; $('.go', dg).disabled = true;
    };
    $$('[data-p]', dg).forEach(function (b) { b.onclick = function () { pct = +b.dataset.p; draw(); }; });
    $('.cf', dg).onchange = function () { $('.go', dg).disabled = !this.checked || !ok.length; }; $('.cn', dg).onclick = function () { dg.close(); };
    $('.go', dg).onclick = function () { this.disabled = true; Z.postForm(C.bulkUrl, { action: 'bulk_budget', confirm_spend: '1', 'items[]': ok.map(function (d) { return [d.id, d.pf, (d.b[0] * (1 + pct / 100)).toFixed(2), d.b[1], d.b[0], d.b[1]].join('|'); }) }); };
    draw();
  });

  // ---- (15) الإجمالي بعملة واحدة
  var curs = Object.keys(Z.avg).filter(Boolean), base = C.myCur;
  var totCard = document.getElementById('ads-totals'); // كارت الأرقام بكل عملة (مش كروت الملخص اللي فوق)
  if (totCard && curs.length > 1) {
    var rates = C.fx || store.get('fx', {}), box = document.createElement('div'); box.className = 'border-t border-ink-100 p-4 text-sm';
    totCard.appendChild(box);
    var drawFx = function () {
      var miss = false, total = 0;
      curs.forEach(function (c) { var r = c === base ? 1 : +rates[c]; if (!r) miss = true; else total += Z.avg[c].s * r; });
      box.innerHTML = '<div class="font-semibold text-ink-900 mb-2">' + esc(S.fxTitle) + ' (' + esc(base) + ')</div><div class="flex flex-wrap gap-3">'
        + curs.filter(function (c) { return c !== base; }).map(function (c) { return '<label class="flex items-center gap-1.5 text-ink-600">' + esc(fmt(S.fxRate, c, base)) + ' <input type="number" step="any" min="0" data-fx="' + c + '" value="' + (rates[c] || '') + '" class="input !h-8 !py-0 !w-24" dir="ltr"></label>'; }).join('')
        + '</div>' + (miss ? '' : '<div class="mt-2"><span class="text-ink-500">' + esc(S.fxTotal) + ':</span> <b class="text-lg tabular-nums" dir="ltr">' + esc(money(total, base)) + '</b> <span class="text-[11px] text-ink-500">' + esc(S.fxNote) + '</span></div>');
    };
    box.addEventListener('change', function (e) { if (e.target.dataset.fx) { rates[e.target.dataset.fx] = parseFloat(e.target.value) || 0; store.set('fx', rates); drawFx(); if (C.canSpend) post('fx_save', rates).then(function (j) { if (j.ok && window.fxToast) fxToast(S.fxShared, 'success'); }); } });
    drawFx();
  }
})();
