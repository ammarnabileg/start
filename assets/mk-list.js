/* قوائم صفحات السوق (المناقصات، الشركات المستهدفة، العملاء المستهدفين): نفس السلوك في التلاتة
 * - كروت الأرقام فوق بتفلتر (data-mk-stat="key" + data-mk-test="attr=value|attr=value")
 * - بحث فوري (data-q على الصف)، و"/" بيروح للبحث
 * - ترتيب بالضغط على عنوان العمود (data-mk-sort="attr" ، والصف فيه data-s-attr)
 * - تحديد صفوف + شريط عمليات بالجملة تحت
 * - كيبورد: ↑↓ أو j/k للتنقل، Enter يفتح، x يحدد، Esc يلغي التحديد
 * الاستخدام: MKList(rootEl, { onOpen(row), extra(row) => bool, onSelect(rows), onApply() })
 */
window.MKList = function (root, o) {
  o = o || {};
  var body = root.querySelector('[data-mk-body]'), rows = [].slice.call(body ? body.querySelectorAll('[data-mk-row]') : []);
  var q = root.querySelector('[data-mk-q]'), stat = '', statTest = null, sortKey = '', sortDir = 1, cur = -1;
  var bar = root.querySelector('[data-mk-bar]'), nSel = root.querySelector('[data-mk-nsel]'), shown = root.querySelector('[data-mk-shown]'), empty = root.querySelector('[data-mk-empty]');
  if (shown) { shown.setAttribute('role', 'status'); shown.setAttribute('aria-live', 'polite'); }
  function test(r, t) { return t.split('|').some(function (c) { var p = c.split('='); return (r.getAttribute('data-' + p[0]) || '') === (p[1] || ''); }); }
  function visible() { return rows.filter(function (r) { return r.style.display !== 'none'; }); }
  // وضع السيرفر: القايمة بتتحمّل صفحات (بحث/فلاتر/ترتيب على السيرفر) + تمرير لا نهائي
  var R = o.remote, total = +(root.dataset.mkTotal || rows.length), page = 0, busy = false, seq = 0, tmr = null, sent = null;
  function remoteState() { return { q: (q && q.value || '').trim(), stat: stat, sort: sortKey, dir: sortDir }; }
  function paintShown() { if (shown) shown.textContent = rows.length >= total ? total.toLocaleString('en-US') : rows.length.toLocaleString('en-US') + ' / ' + total.toLocaleString('en-US'); if (empty) empty.classList.toggle('hidden', total > 0); }
  function load(append) { var my = ++seq; busy = true; root.classList.add('mk-loading'); body.setAttribute('aria-busy', 'true');
    return R(remoteState(), append ? page + 1 : 0).then(function (j) { if (my !== seq) return; busy = false; root.classList.remove('mk-loading'); body.removeAttribute('aria-busy'); if (!j || !j.ok) { if (j && !j.ws_changed) oops(append); return; } if (bad) { bad.remove(); bad = null; }
      var t = document.createElement('div'); t.innerHTML = j.html; var nr = [].slice.call(t.querySelectorAll('[data-mk-row]'));
      if (!append) { if (o.stash) o.stash(rows); body.innerHTML = ''; rows = []; page = 0; allMode = false; if (bar) bar.classList.remove('mk-bar-on'); } else page++;
      if (append && allMode) setTimeout(function () { nr.forEach(function (r) { var c = r.querySelector('[data-mk-check]'); if (c) c.checked = true; }); syncSel(); });
      if (append) { var hv = {}; rows.forEach(function (r) { if (r.dataset.id) hv[r.dataset.id] = 1; }); nr = nr.filter(function (r) { return !r.dataset.id || !hv[r.dataset.id]; }); } // عميل أُضيف أثناء التصفح يزيح الصفوف: لا يتكرر صف
      nr.forEach(function (r) { body.appendChild(r); }); rows = rows.concat(nr); total = j.total; paintShown(); if (o.onRows) o.onRows(nr, append, j); })
      .catch(function () { if (my === seq) { busy = false; root.classList.remove('mk-loading'); body.removeAttribute('aria-busy'); oops(append); } }); }
  // فشل التحميل: النتائج المعروضة لا تخص ما كُتب، فنقول ذلك مع زر إعادة
  var bad = null; function oops(append) { var ar = document.documentElement.lang !== 'en'; if (bad) bad.remove(); bad = document.createElement('div'); bad.className = 'mk-bad'; bad.setAttribute('role', 'alert'); var s = document.createElement('span'), b = document.createElement('button'); s.textContent = append ? (ar ? 'تعذّر تحميل البقية.' : 'Could not load the rest.') : (ar ? 'تعذّر تحميل النتائج، والمعروض هو القائمة السابقة.' : 'Could not load the results. You are seeing the previous list.'); b.type = 'button'; b.className = 'btn-ghost'; b.textContent = ar ? 'أعد المحاولة' : 'Try again'; b.onclick = function () { load(append); }; bad.appendChild(s); bad.appendChild(b); if (append) sent.after(bad); else body.before(bad); }
  if (R && body) { sent = document.createElement('div'); sent.className = 'mk-more'; body.after(sent);
    new IntersectionObserver(function (es) { if (es[0].isIntersecting && !busy && rows.length < total) load(true); }, { rootMargin: '600px' }).observe(sent); }
  var pg = 0, pgEl = null, dirtyF = false;
  function pager(n) {
    if (!pgEl) { pgEl = document.createElement('nav'); pgEl.className = 'mk-pager'; pgEl.setAttribute('aria-label', document.documentElement.lang !== 'en' ? 'صفحات القائمة' : 'List pages'); body.after(pgEl);
      pgEl.addEventListener('click', function (e) { var b = e.target.closest('[data-pg]'); if (!b) return; pg = +b.dataset.pg; apply('keep'); var top = root.getBoundingClientRect().top + window.scrollY - 80; window.scrollTo({ top: top, behavior: 'smooth' }); }); }
    var pages = Math.ceil(n / o.pageSize); if (pg >= pages) pg = Math.max(0, pages - 1);
    if (pages <= 1) { pgEl.innerHTML = ''; return; }
    var btn = function (i, lbl, dis) { return '<button type="button"' + (dis ? ' disabled' : ' data-pg="' + i + '"') + (i === pg && lbl == null ? ' class="on" aria-current="page"' : '') + (lbl === '‹' || lbl === '›' ? ' aria-label="' + (document.documentElement.lang !== 'en' ? (lbl === '‹' ? 'الصفحة السابقة' : 'الصفحة التالية') : (lbl === '‹' ? 'Previous page' : 'Next page')) + '"' : '') + '>' + (lbl == null ? i + 1 : lbl) + '</button>'; };
    var h = btn(pg - 1, '‹', pg === 0), last = -1;
    for (var i = 0; i < pages; i++) { if (i === 0 || i === pages - 1 || Math.abs(i - pg) <= 1) { if (last > -1 && i - last > 1) h += '<span>…</span>'; h += btn(i); last = i; } }
    pgEl.innerHTML = h + btn(pg + 1, '›', pg >= pages - 1);
  }
  // بقية الصفوف (data-mk-rest): الصفحة تُفتح بأول الصفوف، ويُجلب الباقي مرة واحدة عند أول حاجة، فيعمل البحث والفرز والتصدير على كل السجلات
  var restUrl = body && body.dataset.mkRest, restN = body ? +(body.dataset.mkN || 0) : 0, restP = null, first = true;
  function ensure() {
    if (!restUrl) return Promise.resolve(true);
    if (shown) shown.textContent = body.dataset.wait; body.setAttribute('aria-busy', 'true');
    if (!restP) restP = fetch(restUrl, { credentials: 'same-origin' }).then(function (r) { if (!r.ok || !r.headers.get('X-Rows')) throw 0; return r.text(); }).then(function (h) {
      var t = document.createElement('template'), have = {}; t.innerHTML = h; rows.forEach(function (r) { have[r.dataset.id] = 1; });
      [].slice.call(t.content.querySelectorAll('[data-mk-row]')).forEach(function (r) { if (!have[r.dataset.id]) { r.style.setProperty('display', 'none', 'important'); body.appendChild(r); rows.push(r); } }); restUrl = ''; body.removeAttribute('aria-busy'); return true; })
      .catch(function () { restP = null; body.removeAttribute('aria-busy'); return false; });
    return restP;
  }
  function withRest(cb) { ensure().then(function (ok) { if (ok) return cb();
    if (shown) { shown.textContent = body.dataset.fail + ' '; var b = document.createElement('button'); b.type = 'button'; b.className = 'link font-semibold'; b.textContent = body.dataset.again; b.onclick = function () { withRest(cb); }; shown.appendChild(b); } }); }
  function apply() {
    if (restUrl && !(first || (arguments[0] === 'keep' && (pg + 1) * (o.pageSize || 0) <= rows.length && !(q && q.value.trim()) && !statTest && !sortKey && !dirtyF))) { dirtyF = true; var k0 = arguments[0]; withRest(function () { apply(k0); }); return; }
    first = false;
    if (R) { clearTimeout(tmr); tmr = setTimeout(function () { load(false); }, 220); cur = -1; return; }
    var nz = window.arNorm || function (x) { return String(x || '').toLowerCase(); }, v = nz((q && q.value || '').trim()), n = 0, PS = o.pageSize || 0, keep = arguments[0] === 'keep';
    if (!keep) pg = 0;
    var from = pg * PS, to = from + PS, hit = [];
    var off = 0; rows.forEach(function (r) { var ok = (!statTest || test(r, statTest)) && (!v || (r._nq === undefined ? (r._nq = nz(r.dataset.q)) : r._nq).indexOf(v) >= 0) && (!o.extra || o.extra(r)); if (ok) hit.push(r); if (ok && (!PS || (n >= from && n < to))) r.style.display = ''; else r.style.setProperty('display', 'none', 'important'); /* أقوى من أي قاعدة عرض في البطاقات */ if (ok) n++; else { var ck = r.querySelector('[data-mk-check]'); if (ck && ck.checked) { ck.checked = false; off++; } } });
    if (off) syncSel(); // ما أخفته التصفية لا يبقى محددًا، فلا يناله إجراء جماعي وهو غير ظاهر
    if (restUrl) n = restN;
    if (PS) pager(n);
    var cn = root.querySelector('[data-capnote]'); if (cn) { if (pgEl && cn.previousElementSibling !== pgEl) pgEl.after(cn); cn.hidden = !!PS && pg < Math.ceil(n / PS) - 1; } // تنبيه الحد آخر القائمة فقط
    if (shown) { var all = Math.max(rows.length, restUrl ? restN : 0, +(shown.dataset.total || 0)); shown.textContent = n === all ? n.toLocaleString('en-US') : n.toLocaleString('en-US') + ' / ' + all.toLocaleString('en-US'); }
    if (empty) empty.classList.toggle('hidden', n > 0);
    cur = -1; focus(-1); if (o.onApply) o.onApply();
  }
  // كروت الأرقام
  root.querySelectorAll('[data-mk-stat]').forEach(function (b) { b.addEventListener('click', function () {
    var on = stat !== b.dataset.mkStat || !b.dataset.mkTest; stat = on ? b.dataset.mkStat : ''; statTest = on ? (b.dataset.mkTest || null) : null;
    root.querySelectorAll('[data-mk-stat]').forEach(function (x) { x.classList.toggle('mk-on', x.dataset.mkStat === (stat || '_all')); });
    if (!stat) { var all = root.querySelector('[data-mk-stat="_all"]'); if (all) all.classList.add('mk-on'); }
    apply(); }); });
  if (q) q.addEventListener('input', apply);
  // ترتيب. الرؤوس أزرار لا أعمدة جدول، وaria-sort لا يُقرأ على زر: الاتجاه في اسم الزر، ويُعلن عند تغييره
  var say = null;
  function paintSort(on, tell) { var ar = document.documentElement.lang !== 'en';
    root.querySelectorAll('[data-mk-sort]').forEach(function (x) { if (x.__lb == null) { x.__lb = x.getAttribute('aria-label') || ''; x.__tx = x.__lb || x.textContent.trim(); }
      if (!on(x)) { x.dataset.dir = ''; if (x.__lb) x.setAttribute('aria-label', x.__lb); else x.removeAttribute('aria-label'); return; }
      x.dataset.dir = sortDir > 0 ? 'asc' : 'desc'; var s = x.__tx + (ar ? '، ترتيب ' + (sortDir > 0 ? 'تصاعدي' : 'تنازلي') : ', sorted ' + (sortDir > 0 ? 'ascending' : 'descending')); x.setAttribute('aria-label', s);
      if (tell) { if (!say) { say = document.createElement('span'); say.className = 'sr-only'; say.setAttribute('role', 'status'); root.appendChild(say); } say.textContent = s; } }); }
  root.querySelectorAll('[data-mk-sort]').forEach(function (h) { h.addEventListener('click', function () {
    var k = h.dataset.mkSort; sortDir = sortKey === k ? -sortDir : 1; sortKey = k;
    paintSort(function (x) { return x === h; }, true);
    if (R) { if (window.MO) MO.track(body, '[data-mk-row]', 'id'); apply(); return; }
    if (restUrl) { withRest(function () { sortRows(k); }); return; }
    sortRows(k); }); });
  function sortRows(k, keep) {
    rows.sort(function (a, b) { var x = a.getAttribute('data-s-' + k) || '', y = b.getAttribute('data-s-' + k) || ''; var nx = parseFloat(x), ny = parseFloat(y);
      var c = (!isNaN(nx) && !isNaN(ny) && /^-?[\d.]+$/.test(x) && /^-?[\d.]+$/.test(y)) ? nx - ny : x.localeCompare(y, 'ar'); return c * sortDir; });
    var go = window.MO && MO.snap(body, '[data-mk-row]', 'id'); rows.forEach(function (r) { body.appendChild(r); }); if (o.pageSize) apply(keep); if (go) go(); }
  // تحديد
  function sel() { return rows.filter(function (r) { var c = r.querySelector('[data-mk-check]'); return c && c.checked; }); }
  // "اختار الكل" في وضع السيرفر: يشمل كل اللي ماشيين على الفلتر حتى اللي ماتحمّلوش
  var allMode = false, selAll = root.querySelector('[data-mk-selall]');
  function paintAll() { if (!selAll) return; var vis = visible(), allLoaded = vis.length > 0 && vis.every(function (r) { var c = r.querySelector('[data-mk-check]'); return c && c.checked; });
    var show = !!R && allLoaded && total > rows.length; selAll.classList.toggle('hidden', !show && !allMode); var f = function (t) { return t.replace('%s', total.toLocaleString('en-US')); };
    selAll.textContent = allMode ? f(selAll.dataset.tOn) : f(selAll.dataset.tAll); selAll.classList.toggle('on', allMode); if (allMode && nSel) nSel.textContent = total.toLocaleString('en-US'); }
  if (selAll) selAll.addEventListener('click', function () { if (allMode) { allMode = false; rows.forEach(function (r) { var c = r.querySelector('[data-mk-check]'); if (c) c.checked = false; }); syncSel(); return; } allMode = true; paintAll(); });
  function syncSel() { var s = sel(); if (allMode && s.length < rows.length) allMode = false; rows.forEach(function (r) { var c = r.querySelector('[data-mk-check]'); r.classList.toggle('mk-sel', !!(c && c.checked)); });
    if (bar) { bar.classList.toggle('mk-bar-on', s.length > 0); if (nSel) nSel.textContent = s.length; } paintAll();
    var all = root.querySelector('[data-mk-all]'); if (all) { var vis = visible(); all.checked = vis.length > 0 && vis.every(function (r) { var c = r.querySelector('[data-mk-check]'); return c && c.checked; }); }
    if (o.onSelect) o.onSelect(s); }
  root.addEventListener('change', function (e) { if (e.target.matches('[data-mk-check]')) syncSel();
    if (e.target.matches('[data-mk-all]')) { visible().forEach(function (r) { var c = r.querySelector('[data-mk-check]'); if (c) c.checked = e.target.checked; }); syncSel(); } });
  var clr = root.querySelector('[data-mk-clear]'); if (clr) clr.addEventListener('click', function () { rows.forEach(function (r) { var c = r.querySelector('[data-mk-check]'); if (c) c.checked = false; }); syncSel(); });
  // فتح الصف
  if (body) body.addEventListener('click', function (e) { if (e.target.closest('a, button, input, label, select, [data-mk-stop]')) return; var r = e.target.closest('[data-mk-row]'); if (r && o.onOpen) o.onOpen(r); });
  // كيبورد
  function focus(i) { rows.forEach(function (r) { r.classList.remove('mk-focus'); }); var v = visible(); if (i >= 0 && v[i]) { v[i].classList.add('mk-focus'); if (!v[i].hasAttribute('tabindex')) v[i].tabIndex = -1; v[i].focus({ preventScroll: true }); v[i].scrollIntoView({ block: 'nearest' }); } }
  document.addEventListener('keydown', function (e) {
    if (!root.isConnected) return; // القائمة استُبدلت: المستمع القديم لا يعمل
    if (e.key === 'Enter' && /^(BUTTON|A|SUMMARY)$/.test((document.activeElement || {}).tagName || '')) return;
    if (document.querySelector('dialog[open]') || e.metaKey || e.ctrlKey || e.altKey) return;
    var typing = /INPUT|TEXTAREA|SELECT/.test((document.activeElement || {}).tagName || '');
    var key = /^[ -~]$|^.{2,}$/.test(e.key) ? e.key : { KeyJ: 'j', KeyK: 'k', KeyX: 'x', Slash: '/' }[e.code] || e.key; // لوحة عربية: الموضع نفسه
    if (key === '/' && !typing && q) { e.preventDefault(); q.focus(); return; }
    if (typing) { if (e.key === 'Escape' && root.contains(document.activeElement)) document.activeElement.blur(); return; }
    if (body && !body.getClientRects().length) return; // القائمة مخفية (عرض اللوحة): لا يُفتح ولا يُحدد صف لا يُرى
    var v = visible();
    if (e.key === 'ArrowDown' || key === 'j') { e.preventDefault(); cur = Math.min(v.length - 1, cur + 1); focus(cur); }
    else if (e.key === 'ArrowUp' || key === 'k') { e.preventDefault(); cur = Math.max(0, cur - 1); focus(cur); }
    else if (e.key === 'Enter' && v[cur] && o.onOpen) { e.preventDefault(); o.onOpen(v[cur]); }
    else if (key === 'x' && v[cur]) { var c = v[cur].querySelector('[data-mk-check]'); if (c) { c.checked = !c.checked; syncSel(); } }
    else if (e.key === 'Escape') { rows.forEach(function (r) { var c = r.querySelector('[data-mk-check]'); if (c) c.checked = false; }); syncSel(); }
  });
  if (R) paintShown(); else apply();
  // تحديث صفوف بعينها في مكانها: لا يرجع القائمة إلى أولها ولا يمس بقية الصفوف
  function refresh(old) { old = [].concat(old).filter(function (r) { return rows.indexOf(r) >= 0; }); if (!R || !old.length) return Promise.resolve(); if (old.length > 100) return load(false);
    return R(null, 0, old.map(function (r) { return r.dataset.id; })).then(function (j) { if (!j || !j.ok) return; var t = document.createElement('div'); t.innerHTML = j.html; if (o.stash) o.stash(old); var fresh = [], gone = 0;
      old.forEach(function (r) { var i = rows.indexOf(r), n = t.querySelector('[data-mk-row][data-id="' + r.dataset.id + '"]'); if (i < 0) return;
        if (!n) { rows.splice(i, 1); r.remove(); gone++; return; }
        var c = r.querySelector('[data-mk-check]'), c2 = n.querySelector('[data-mk-check]'); if (c && c2) c2.checked = c.checked; if (r.classList.contains('mk-focus')) n.classList.add('mk-focus');
        rows[i] = n; r.replaceWith(n); fresh.push(n); if (o.onSwap) o.onSwap(r, n); });
      total -= gone; paintShown(); syncSel(); if (o.onRows) o.onRows(fresh, true, j); }); }
  return { page0: function () { return pg; }, sortBy: function (k, d) { sortKey = k; sortDir = d < 0 ? -1 : 1; paintSort(function (x) { return x.dataset.mkSort === k; }); if (R) { if (window.MO) MO.track(body, '[data-mk-row]', 'id'); return apply(); } sortRows(k); }, page: function (n) { if (n != null) { pg = +n || 0; apply('keep'); } return pg; }, refresh: refresh, allMode: function () { return allMode; }, state: remoteState, total: function () { return total; }, reload: function () { return load(false); }, more: function () { return rows.length < total && !busy ? load(true) : Promise.resolve(); }, apply: apply, ensure: ensure, add: function (nr, order) { rows = rows.concat(nr); if (order && !sortKey) { rows.sort(function (a, b) { return a._o - b._o; }); rows.forEach(function (r) { body.appendChild(r); }); } if (order && sortKey) return sortRows(sortKey, 'keep'); /* ما وصل متأخرًا يأخذ مكانه في الترتيب المختار */ apply('keep'); }, selected: sel, rows: function () { return rows; }, remove: function (r) { rows = rows.filter(function (x) { return x !== r; }); r.remove(); apply(); syncSel(); }, clear: function () { if (clr) clr.click(); } };
};
