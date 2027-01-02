/* المنشورات: بحث وفلترة بالمنصة، وقت نسبي، تحديد وحذف من غير تحميل، نسخ النص، تقويم شهري، اختصارات */
  function ask(m, d) { return window.fxAsk ? fxAsk(m, { danger: d !== false }) : Promise.resolve(confirm(m)); }
(function () {
  var X = window.PSX; if (!X) return;
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  var esc = function (t) { return String(t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  var csrf = function () { return (document.querySelector('meta[name=csrf-token]') || {}).content || ''; };
  var toast = function (m, ok) { if (window.aiToast) aiToast(m, ok ? 'ok' : undefined); };
  // أكثر من 25 عنصرًا: تُرسَل على دفعات مع عدّاد، فلا يُقصّ شيء بصمت
  function psChunk(ids, fn) { if (ids.length <= 25) return fn(ids, 0); var out = { ok: [], failed: {}, tags: {} }, k = 0;
    function nx() { if (k >= ids.length) return Promise.resolve(out); var part = ids.slice(k, k + 25), k0 = k; k += 25;
      return fn(part, k0).then(function (d) { d = d || {}; out.ok = out.ok.concat(d.ok || []); out.kept = (out.kept || []).concat(d.kept || []); for (var a in (d.failed || {})) out.failed[a] = d.failed[a]; for (var b in (d.tags || {})) out.tags[b] = d.tags[b]; toast(Math.min(k, ids.length) + ' / ' + ids.length, true); return nx(); },
        function (er) { if (!k0) throw er; ids.slice(k0).forEach(function (i) { out.failed[i] = X.partDone + ': ' + ((er && er.message) || X.err); }); return out; }); }
    return nx(); }
  function dayStr(n) { return String(lang || '').indexOf('ar') === 0 ? arN(n, 'day') : n + (n === 1 ? ' day' : ' days'); }
  function arN(n, w) { var f = { min: ['دقيقة واحدة', 'دقيقتين', 'دقائق', 'دقيقة'], hr: ['ساعة واحدة', 'ساعتين', 'ساعات', 'ساعة'], day: ['يوم واحد', 'يومين', 'أيام', 'يومًا'] }[w]; return n === 1 ? f[0] : n === 2 ? f[1] : n <= 10 ? n + ' ' + f[2] : n + ' ' + f[3]; }
  var lang = document.documentElement.lang || undefined, isAr = String(lang || '').indexOf('ar') === 0;
  // المعدود بصيغته الصحيحة: «منشور واحد»، «منشوران/منشورين» (gen: مجرور أو منصوب)، «3 منشورات»، «11 منشورًا»
  var NOUN = { 'منشور': ['منشور واحد', 'منشوران', 'منشورين', 'منشورات', 'منشورًا'], 'نسخة': ['نسخة واحدة', 'نسختان', 'نسختين', 'نسخ', 'نسخة'], 'مسودة': ['مسودة واحدة', 'مسودتان', 'مسودتين', 'مسودات', 'مسودة'], 'يوم': ['يوم واحد', 'يومان', 'يومين', 'أيام', 'يومًا'] };
  function fm(tpl, n, gen) {
    tpl = String(tpl || '');
    if (!isAr) return n === 1 ? tpl.replace(/%s ((?:scheduled |selected |draft )?)(copies|posts|drafts|days)\b/, function (m, a, w) { return '1 ' + a + ({ copies: 'copy' }[w] || w.slice(0, -1)); }).replace('%s', n) : tpl.replace('%s', n);
    if (/(إنشاء|تأجيل) %s/.test(tpl)) gen = 1;
    return tpl.replace(/%s(?: (منشور|نسخة|مسودة|يوم)(?![\u0600-\u06FF]))?/, function (m, w) { if (!w) return n; var f = NOUN[w], r = n % 100; return n === 1 ? f[0] : n === 2 ? f[gen ? 2 : 1] : r >= 3 && r <= 10 ? n + ' ' + f[3] : r >= 11 ? n + ' ' + f[4] : n + ' ' + w; });
  }
  // نافذة مفتوحة: الاختصارات تتوقف خلفها
  function modalOpen() { return !!document.querySelector('dialog[open], #ps-dr:not(.hidden)'); }

  /* ---------- أعداد التبويبات تصل بعد القائمة ---------- */
  function counts(u) { fetch(u, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
    if (!j.ok) return; var all = 0;
    Object.keys(j.counts).forEach(function (k) { var n = +j.counts[k] || 0, b = $('[data-cnt="' + k + '"]'); all += n; if (!b) return; b.textContent = n; var a = b.closest('a'); if (n) a.style.display = ''; if (k === 'failed' && n) { a.classList.add('ix-bad'); var fx = a.querySelector('.psx-fix'); if (fx) fx.classList.remove('hidden'); } });
    var t = $('[data-cnt="all"]'); if (t) t.textContent = all;
  }).catch(function () {}); }
  if (X.cntUrl) counts(X.cntUrl);
  // الجدولة قد تتم من المساعد الخارجي والصفحة مفتوحة: الأعداد تُحدَّث كل دقيقة، وعند الرجوع إلى الصفحة
  var cntAt = Date.now(); function again() { if (!X.cntLive || document.hidden || Date.now() - cntAt < 20000) return; cntAt = Date.now(); counts(X.cntLive); }
  setInterval(again, 60000); document.addEventListener('visibilitychange', again);
  /* صورة تعذّر تحميلها: خلفية بأيقونة بالنسبة نفسها */
  function noImg(i) { var s = document.createElement('span'); s.className = 'ps-noimg'; s.innerHTML = uic('image', 'w-6 h-6'); s.setAttribute('role', 'img'); s.setAttribute('aria-label', (X.q || {}).noImg || ''); i.replaceWith(s); }
  document.addEventListener('error', function (e) { var i = e.target; if (i && i.tagName === 'IMG' && i.closest) { if (i.closest('.ps-media')) noImg(i); else if (i.classList.contains('cal-th')) i.remove(); } }, true);
  $$('.ps-media img').forEach(function (i) { if (i.complete && !i.naturalWidth && i.currentSrc) noImg(i); });

  /* ---------- وقت نسبي ---------- */
  function rel(at) {
    var d = new Date(at); if (isNaN(d)) return ''; var m = Math.round((d - new Date()) / 60000), a = Math.abs(m);
    var ar = String(lang || '').indexOf('ar') === 0;
    var s = a < 1 ? null : a < 60 ? (ar ? arN(a, 'min') : (window.en1 || String)(X.min.replace('%s', a))) : a < 1440 ? (ar ? arN(Math.round(a / 60), 'hr') : (window.en1 || String)(X.hr.replace('%s', Math.round(a / 60)))) : (ar ? arN(Math.round(a / 1440), 'day') : (window.en1 || String)(X.day.replace('%s', Math.round(a / 1440))));
    return s === null ? X.now : (m > 0 ? X.future : X.past).replace('%s', s);
  }
  function paintTimes() { $$('.ps-when').forEach(function (el) { var r = rel(el.dataset.at); if (r) { var dd = new Date(el.dataset.at); if (Math.abs(dd - Date.now()) > 864e5) { try { r += ' · ' + dd.toLocaleDateString((lang || 'en') + '-u-nu-latn', { day: 'numeric', month: 'short', timeZone: X.tz }); } catch (e) {} } el.textContent = r; el.classList.toggle('text-brand-700', el.dataset.st === 'scheduled'); el.classList.toggle('font-medium', el.dataset.st === 'scheduled'); } }); }
  paintTimes(); setInterval(paintTimes, 60000);

  /* ---------- بحث + فلترة بالمنصة ---------- */
  var q = $('#ps-q'), pf = null, ftag = null, facc = null;
  if (q && window.matchMedia('(max-width:640px)').matches) q.placeholder = q.placeholder.replace(/\s*\(\/\)\s*/, '');
  function apply() {
    var v = q ? q.value.trim().toLowerCase() : '', n = 0;
    $$('.ps-card').forEach(function (c) { var hit = (!v || String(((X.posts || {})[c.dataset.id] || {}).txt || '').toLowerCase().indexOf(v) > -1) && (!pf || (' ' + c.dataset.pf + ' ').indexOf(' ' + pf + ' ') > -1)
      && (!ftag || ('|' + (c.dataset.tags || '') + '|').indexOf('|' + ftag + '|') > -1) && (!facc || (' ' + (c.dataset.acc || '') + ' ').indexOf(' ' + facc + ' ') > -1);
      c.style.display = hit ? '' : 'none'; if (hit) n++; });
    var em = $('#ps-empty'); if (em) em.classList.toggle('hidden', n > 0 || !$$('.ps-card').length);
    // عنوان اليوم بيختفي لو مفيش ولا منشور ظاهر تحته
    $$('.ps-day').forEach(function (h) { var e = h.nextElementSibling, any = false; while (e && !e.classList.contains('ps-day')) { if (e.classList.contains('ps-card') && e.style.display !== 'none') { any = true; break; } e = e.nextElementSibling; } h.style.display = any ? '' : 'none'; });
    var sc = $('#ps-scope'); if (sc) sc.classList.toggle('hidden', !(v && X.more && !X.deep && X.view === 'list'));
    if (window.__cal) window.__cal(); bar();
  }
  // البحث أثناء الكتابة في المعروض، وEnter أو الزر يبحث في كل المنشورات
  function deepSearch() { var v = q ? q.value.trim() : ''; if (!v) return; var u = new URL(location.href); u.searchParams.set('q', v); u.searchParams.set('deep', '1'); u.searchParams.delete('n'); location.href = u.toString(); }
  if (q) q.addEventListener('input', apply);
  var cq = $('#ps-clrq'); if (cq) cq.onclick = function () { if (q) q.value = ''; [['#ps-pf [data-pf]', 'pf', pf], ['#ps-af [data-tag]', 'tag', ftag], ['#ps-af [data-acc]', 'acc', facc]].forEach(function (x) { if (x[2] !== null) $$(x[0]).forEach(function (b) { if (b.dataset[x[1]] === x[2]) b.click(); }); }); apply(); if (q) q.focus(); };
  var bt = $('#ps-btag'), bm = $('#ps-bmore'); if (bt && bm && window.matchMedia('(max-width:640px)').matches) bm.prepend(bt.closest('.ps-bg')); // على الجوال: التأجيل والحذف ظاهران، والباقي في «المزيد»
  if (q && X.view === 'list') q.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.isComposing && (X.more || X.deep)) { e.preventDefault(); deepSearch(); } });
  var dpb = $('#ps-deep'); if (dpb) dpb.onclick = deepSearch;
  var sel = new Set();
  // استرجاع البحث من الرابط بعد تغيير الترتيب (عشان مايضيعش)
  if (q) { try { var _uq = new URL(location.href).searchParams.get('q'); if (_uq) { q.value = _uq; apply(); } } catch (e) {} }
  function chipPaint(sel, attr, val) { $$(sel).forEach(function (x) { var on = x.dataset[attr] === val; x.classList.toggle('ring-2', on); x.classList.toggle('ring-brand-400', on); }); }
  document.addEventListener('click', function (e) {
    var t = e.target.closest('#ps-af [data-tag]'); if (t) { ftag = ftag === t.dataset.tag ? null : t.dataset.tag; chipPaint('#ps-af [data-tag]', 'tag', ftag); apply(); return; }
    var a = e.target.closest('#ps-af [data-acc]'); if (a) { facc = facc === a.dataset.acc ? null : a.dataset.acc; chipPaint('#ps-af [data-acc]', 'acc', facc); apply(); }
  });
  $$('#ps-pf [data-pf]').forEach(function (b) { b.addEventListener('click', function () { pf = pf === b.dataset.pf ? null : b.dataset.pf; $$('#ps-pf [data-pf]').forEach(function (x) { var on = x.dataset.pf === pf; x.classList.toggle('border-brand-500', on); x.classList.toggle('bg-brand-50', on); x.classList.toggle('text-brand-700', on); }); apply(); }); });

  /* ---------- تحديد + حذف ---------- */
  // الإجراءات على المحدد الظاهر فقط: ما أخفاه البحث أو الفلتر يبقى محددًا ولا يُمس
  function picked() { return $$('.ps-card').filter(function (c) { return c.style.display !== 'none' && sel.has(c.dataset.id); }).map(function (c) { return c.dataset.id; }); }
  function bar() { var b = $('#ps-bar'); if (!b) return; var pn = picked().length, vis = $$('.ps-card').filter(function (c) { return c.style.display !== 'none'; }).length, al = $('#ps-all'); if (al) { al.checked = pn > 0 && pn === vis; al.indeterminate = pn > 0 && pn < vis; }
    b.classList.toggle('hidden', !sel.size); $('#ps-n').textContent = pn + (sel.size > pn ? ' ' + X.hid.replace('%s', sel.size - pn) : ''); $$('.ps-sel').forEach(function (c) { c.classList.toggle('!opacity-100', sel.size > 0); }); $$('.ps-card').forEach(function (c) { c.classList.toggle('ring-2', sel.has(c.dataset.id)); c.classList.toggle('ring-brand-500', sel.has(c.dataset.id)); }); }
  document.addEventListener('change', function (e) { var c = e.target.closest('.ps-sel'); if (!c) return; var id = c.closest('.ps-card').dataset.id; c.checked ? sel.add(id) : sel.delete(id); bar(); });
  var clr = $('#ps-clear'); if (clr) clr.onclick = function () { sel.clear(); $$('.ps-sel').forEach(function (c) { c.checked = false; }); bar(); };
  function cntDown(id) { var st = ((X.posts || {})[id] || {}).st; [st, 'all'].forEach(function (k) { var b = k && $('[data-cnt="' + k + '"]'); if (b && /^\d+$/.test(b.textContent)) b.textContent = Math.max(0, +b.textContent - 1); }); }
  function del(ids0) { return psChunk(ids0, function (ids) {
    var fd = new FormData(); fd.append('action', 'delete_json'); ids.forEach(function (i) { fd.append('ids[]', i); });
    return fetch(location.pathname + '?p=posts', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) { return r.json(); }).then(function (d) {
      if (d.error) throw new Error(d.error);
      (d.ok || []).forEach(function (id) { var c = $('.ps-card[data-id="' + CSS.escape(id) + '"]'); sel.delete(id); cntDown(id); if (c) { c.style.transition = 'all .3s'; c.style.opacity = '0'; c.style.transform = 'scale(.95)'; setTimeout(function () { c.remove(); apply(); }, 300); } });
      return d; }); }).then(function (d) {
      var f = Object.values(d.failed || {}), n = (d.ok || []).length; bar();
      if (f.length) toast((n ? X.q.some.replace('%s', n).replace('%s', f.length) + ' - ' : '') + f[0]); else toast(X.deleted + (d.back ? ' ' + X.back.replace('%s', d.back) : ''), true);
    }).catch(function (er) { toast(er.message || X.err); });
  }
  document.addEventListener('click', function (e) {
    var d = e.target.closest('.ps-del'); if (d) { ask(X.del).then(function (ok) { if (!ok) return; d.disabled = true; del([d.closest('.ps-card').dataset.id]).finally(function () { d.disabled = false; }); }); return; }
    var c = e.target.closest('.ps-copy'); if (c) { var card = c.closest('.ps-card'), row = card && (X.posts || {})[card.dataset.id], full = row ? row.txt : ((card && card.querySelector('.ps-txt')) || {}).textContent || '';
      if (!navigator.clipboard) return toast(X.err);
      navigator.clipboard.writeText(full).then(function () { if (c.dataset.o) return; c.dataset.o = '1'; var kids = [].slice.call(c.childNodes), w = document.createElement('span'); w.textContent = '✓'; c.replaceChildren(w); toast(X.copied, true); setTimeout(function () { c.replaceChildren.apply(c, kids); delete c.dataset.o; }, 1200); }, function () { toast(X.err); }); }
  });
  // «تكرار»: النص كاملًا عبر الجلسة لا الرابط، مع تنبيه إلى أن الوسائط لا تنتقل
  window.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[data-dupl]'); if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;
    var d = (X.posts || {})[a.dataset.dupl]; if (!d) return; e.preventDefault(); e.stopPropagation();
    var u = new URL(a.href, location.href); u.searchParams.delete('dup_text'); u.searchParams.set('handoff', '1');
    ((d.media || []).length ? ask(X.dupAsk, false) : Promise.resolve(true)).then(function (ok) { if (!ok) return; try { sessionStorage.setItem('cp_handoff', d.txt || ''); } catch (er) { location.href = a.href; return; } location.href = u.toString(); });
  }, true);
  // موعد داخل وقت ممنوع: تنبيه واحد لكل العملية، ويتأخر تحديث الصفحة حتى يُقرأ
  var warnN = 0, warnTm = null;
  function psWarn(d) { var n = (d.warn || []).length; if (n) { warnN += n; clearTimeout(warnTm); warnTm = setTimeout(function () { toast(X.blackT.replace('%s', warnN)); }, 500); } return d; }
  function inBlackHM(day, hm) { var dw = new Date(day + 'T12:00').getDay(); return ((X.q || {}).blackout || []).some(function (b) { var t = b.days.indexOf(dw) > -1, y = b.days.indexOf((dw + 6) % 7) > -1; return b.from < b.to ? t && hm >= b.from && hm < b.to : b.from > b.to && ((t && hm >= b.from) || (y && hm < b.to)); }); }
  function psQuick(op, ids0, extra) { return psChunk(ids0, function (ids) {
    var fd = new FormData(); fd.append('action', 'quick'); fd.append('op', op); ids.forEach(function (i) { fd.append('ids[]', i); });
    Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k]); });
    return fetch(location.pathname + '?p=posts', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) { return r.json(); }).then(function (d) { if (d.error) throw new Error(d.error); return psWarn(d); }); });
  }
  function pad2(n) { return (n < 10 ? '0' : '') + n; }
  function localDT(d) { return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate()) + 'T' + pad2(d.getHours()) + ':' + pad2(d.getMinutes()); }
  // الوقت بتوقيت الشركة (مش توقيت جهاز المستخدم) - السيرفر بيفهم المواعيد بتوقيت الشركة
  function siteParts(d) {
    try {
      var o = {}; new Intl.DateTimeFormat('en-GB', { timeZone: X.tz, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(d).forEach(function (p) { o[p.type] = p.value; });
      return { y: +o.year, m: +o.month, d: +o.day, h: +o.hour % 24, mi: +o.minute };
    } catch (e) { return { y: d.getFullYear(), m: d.getMonth() + 1, d: d.getDate(), h: d.getHours(), mi: d.getMinutes() }; }
  }
  function siteNow() { var p = siteParts(new Date()); return new Date(p.y, p.m - 1, p.d, p.h, p.mi); } // ساعة الشركة كـ Date محلي (الخلايا مبنية بتاريخ الشركة)
  function siteDT(d) { var p = siteParts(d); return p.y + '-' + pad2(p.m) + '-' + pad2(p.d) + 'T' + pad2(p.h) + ':' + pad2(p.mi); }
  window.__siteDT = siteDT;
  var bd = $('#ps-bulkdel'); if (bd) bd.onclick = function () { var ids = picked(); if (ids.length) ask(X.delN.replace('%s', ids.length)).then(function (ok) { if (ok) del(ids); }); else toast(X.q.noSel); };

  /* ---------- التقويم ---------- */
  var grid = $('#cal-grid');
  if (grid && X.view === 'cal') {
    var cur = siteNow(); cur.setDate(1); cur.setHours(0, 0, 0, 0);
    var dow = $('#cal-dow'), start = X.weekStart; // أول يوم في الأسبوع حسب دولة الشركة
    for (var i = 0; i < 7; i++) { var dd = new Date(2024, 0, 7 + ((start + i) % 7)); var c = document.createElement('div'); c.className = 'px-2 py-2 text-center'; c.textContent = dd.toLocaleDateString(lang, { weekday: 'short' }); dow.appendChild(c); }
    var dot = { scheduled: 'bg-brand-500', published: 'bg-lime-500', failed: 'bg-red-500', partial: 'bg-amber-500', draft: 'bg-ink-400' };
    var key = function (d) { return d.getFullYear() + '-' + (d.getMonth() + 1) + '-' + d.getDate(); };
    var pad = function (n) { return (n < 10 ? '0' : '') + n; };
    // الموعد الافتراضي ليوم: أفضل ساعة للشركة، وإن مضت اليوم فالساعة التالية
    function newAt(d) { var n = siteNow(), h = +((X.q || {}).gHour) || 11, m = '00'; if (key(d) === key(n) && h <= n.getHours()) { h = n.getHours() + 1; if (h > 23) { h = 23; m = '59'; } } return X.compose + (X.compose.indexOf('?') < 0 ? '?' : '&') + 'when=' + d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(h) + ':' + m; }
    var calV = 'month'; try { calV = (X.calPref && X.calPref.v) || localStorage.getItem('cal-v') || 'month'; } catch (e) {}
    function savePref() { var fd = new FormData(); fd.append('action', 'calpref'); fd.append('v', calV); fd.append('busy', (X.q || {}).busyN || 6); fetch(location.pathname + '?p=posts', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } }).catch(function () {}); }
    var wk = siteNow(); wk.setHours(0, 0, 0, 0); wk.setDate(wk.getDate() - ((wk.getDay() - start + 7) % 7));
    // رابط يوم بعينه (من الرئيسية): التقويم يفتح عنده ويميّزه
    var goDay = (new URLSearchParams(location.search).get('d') || '').match(/^(\d{4})-(\d{2})-(\d{2})$/), goKey = '';
    if (goDay) { var gdt = new Date(+goDay[1], +goDay[2] - 1, +goDay[3]); goKey = gdt.getFullYear() + '-' + (gdt.getMonth() + 1) + '-' + gdt.getDate(); cur = new Date(gdt.getFullYear(), gdt.getMonth(), 1); wk = new Date(gdt); wk.setDate(wk.getDate() - ((wk.getDay() - start + 7) % 7));
      setTimeout(function () { var c = grid.querySelector('[data-day="' + goKey + '"]'); if (c && calV !== 'week') c.scrollIntoView({ block: 'center' }); }, 400); }
    var weekBox = $('#cal-week');
    // الفترة المتحمّلة من السيرفر؛ لو اللي قدامك برّاها بنجيبها ونضيفها
    var loaded = X.calRange ? [X.calRange[0], X.calRange[1]] : null, loading = false;
    function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function need() {
      var a, b;
      if (calV === 'week') { a = new Date(wk); b = new Date(wk); b.setDate(b.getDate() + 6); }
      else { a = new Date(cur); a.setDate(1 - ((a.getDay() - start + 7) % 7)); b = new Date(a); b.setDate(b.getDate() + 41); }
      return [ymd(a), ymd(b)];
    }
    function ensure() {
      if (!loaded || loading) return;
      var n = need(); if (n[0] >= loaded[0] && n[1] <= loaded[1]) return;
      var from = n[0] < loaded[0] ? n[0] : loaded[1], to = n[1] > loaded[1] ? n[1] : loaded[0];
      if (from > to) { var x = from; from = to; to = x; }
      if (loaded[0] === '2000-01-01') { from = n[0]; to = n[1]; }
      grab(from, to, '');
    }
    function grab(from, to, more) {
      loading = true; var gb = gbEl(); if (gb) gb.textContent = (X.q || {}).calLoading || '…';
      return fetch(X.calUrl + '&from=' + from + '&to=' + to + more, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        loading = false; if (!j.ok) return calFail();
        var got = {}; j.items.forEach(function (p) { got[p.id] = 1; }); X.data = X.data.filter(function (p) { return !got[p.id]; });
        if (j.partial && j.to > calPart) { calPart = j.to; calOld = j.old || ''; calDeep = j.deep; } else if (j.deep) calPart = '';
        var byId = {}; X.data.forEach(function (p, i) { byId[p.id] = i; });
        // المجدول في الفترة دي بيتبدّل باللي جاي من Zernio (الأحدث)
        X.data = X.data.filter(function (p) { if (p.st !== 'scheduled') return true; var k = siteDT(new Date(p.at)).slice(0, 10); return k < j.from || k > j.to; }).concat(j.items);
        if (loaded[0] === '2000-01-01') loaded = [j.from, j.to]; else { if (j.from < loaded[0]) loaded[0] = j.from; if (j.to > loaded[1]) loaded[1] = j.to; }
        draw();
      }).catch(function () { loading = false; calFail(); });
    }
    function gbEl() { var gb = $('#cal-gaps'); if (!gb) { gb = document.createElement('span'); gb.id = 'cal-gaps'; gb.className = 'text-[11px] rounded-full px-2 py-0.5'; $('#cal-title').after(gb); } return gb; }
    function calFail() { var gb = gbEl(); gb.textContent = X.q.calFail; gb.className = 'text-[11px] rounded-full px-2 py-0.5 bg-red-50 text-red-700 border border-red-200 cursor-pointer'; gb.onclick = function () { gb.onclick = null; draw(); }; }
    // فترة سابقة لم تصل كل منشوراتها: معلومة هادئة داخل التقويم، لا للشهر الحالي
    var calPart = '', calOld = '', calDeep = false;
    function partNote() { var n = need(), m = siteDT(new Date()).slice(0, 7), past = calV === 'week' ? n[1].slice(0, 7) < m : ymd(cur).slice(0, 7) < m, el = $('#cal-part'); if (el) { el.classList.toggle('hidden', !(past && calPart && n[0] <= calPart)); if (calOld) $('#cal-part-t').textContent = X.q.partT.replace('%s', new Date(calOld + 'T12:00').toLocaleDateString(lang, { day: 'numeric', month: 'long', year: 'numeric' })); $('#cal-part-b').classList.toggle('hidden', calDeep); } }
    var pbt = $('#cal-part-b'); if (pbt) pbt.onclick = function () { var n = need(); pbt.disabled = true; grab(n[0], n[1], '&deep=1').then(function () { pbt.disabled = false; }); };
    function draw() {
      ensure(); partNote();
      var nl = (X.q.navL || {})[calV]; if (nl) ['prev', 'next'].forEach(function (k, i) { var b = $('[data-cal="' + k + '"]'); if (b) { b.setAttribute('aria-label', nl[i]); b.title = nl[i]; } });
      $$('.cal-v').forEach(function (b) { var on = b.dataset.calv === calV; b.classList.toggle('bg-white', on); b.classList.toggle('shadow-sm', on); b.classList.toggle('font-medium', on); b.setAttribute('aria-pressed', on); });
      var w = calV === 'week' && weekBox; grid.classList.toggle('hidden', w); dow.classList.toggle('hidden', w); if (weekBox) weekBox.classList.toggle('hidden', !w);
      w ? drawWeek() : drawMonth(); landNew();
    }
    // منشور جُدول للتو يهبط في يومه أول مرة يُعرض
    var nw = null; function landNew() { if (!window.MO) return addEventListener('load', landNew, { once: true }); if (!nw) nw = MO.fresh('posts' + location.search, X.data.map(function (p) { return p.id; })); if (!nw.length || nw.length > 12) return; var h = nw.map(function (i) { return new URL(X.edit.replace('__ID__', encodeURIComponent(i)), location.href).href; }), l = $$('.cal-ev', calV === 'week' && weekBox ? weekBox : grid).filter(function (a) { return h.indexOf(a.href) > -1; }); if (l.length) { l.forEach(MO.land); nw = []; } }
    var cAcc = '';
    function filtered() { var v = q ? q.value.trim().toLowerCase() : ''; return X.data.filter(function (p) { if (v && (p.txt + (p.sx || '')).toLowerCase().indexOf(v) < 0) return false; if (pf && p.pf.indexOf(pf) < 0) return false; if (cAcc && (p.ac || []).indexOf(cAcc) < 0) return false; return !isNaN(new Date(p.at)); }); }
    function drawWeek() {
      var days = []; for (var i = 0; i < 7; i++) { var d = new Date(wk); d.setDate(wk.getDate() + i); days.push(d); }
      var end = days[6];
      $('#cal-title').textContent = days[0].toLocaleDateString(lang, { day: 'numeric', month: 'short' }) + ' - ' + end.toLocaleDateString(lang, { day: 'numeric', month: 'short', year: 'numeric' });
      var by = {}; filtered().forEach(function (p) { var sp = siteParts(new Date(p.at)), k = sp.y + '-' + sp.m + '-' + sp.d + '@' + sp.h; (by[k] = by[k] || []).push(p); });
      var today = key(siteNow()), now = siteNow(), rtl = document.documentElement.dir === 'rtl', order = rtl ? days.slice().reverse() : days;
      if (isM()) { weekBox.innerHTML = '<div class="wk-l">' + days.map(function (d) { var l = dayList(key(d)), nx = new Date(d); nx.setDate(nx.getDate() + 1); // على الجوال: قائمة أيام بدل جدول الساعات
        return '<section><h4' + (key(d) === today ? ' class="on"' : '') + '>' + esc(d.toLocaleDateString(lang, { weekday: 'long', day: 'numeric', month: 'long' })) + (nx > now && X.compose ? '<a href="' + esc(newAt(d)) + '" aria-label="' + esc(X.q.addDay) + '">+</a>' : '') + '</h4>' + l.map(agCard).join('') + '</section>'; }).join('') + '</div>'; return; }
      var h = '<table class="w-full table-fixed text-[11px] border-collapse"><thead class="sticky top-0 z-[2] bg-ink-50"><tr>' + (rtl ? '' : '<th class="w-14"></th>') +
        order.map(function (d) { return '<th class="wk-h' + (key(d) === today ? ' wk-today' : '') + '" dir="auto"><small>' + esc(d.toLocaleDateString(lang, { weekday: 'short' })) + '</small><b class="tabular-nums">' + d.getDate() + '</b></th>'; }).join('') + (rtl ? '<th class="w-14"></th>' : '') + '</tr></thead><tbody>';
      for (var hr = 0; hr < 24; hr++) {
        var lbl = '<td class="align-top text-end pe-2 text-[10px] text-ink-400 tabular-nums border-t border-ink-100">' + esc(new Date(2024, 0, 7, hr).toLocaleTimeString(lang, { hour: 'numeric' })) + '</td>';
        h += '<tr class="h-14">' + (rtl ? '' : lbl) + order.map(function (d) {
          var k = key(d) + '@' + hr, items = (by[k] || []).sort(function (a, b) { return new Date(a.at) - new Date(b.at); }), slot = new Date(d); slot.setHours(hr + 1);
          return '<td data-wday="' + d.getFullYear() + '-' + (d.getMonth() + 1) + '-' + d.getDate() + '" data-hour="' + hr + '" class="wk-c align-top border-t border-s border-ink-100 p-0.5 ' + (slot < now ? 'wk-past' : 'wk-fut') + (key(d) === today ? ' wk-tc' : '') + '">' + (key(d) === today && hr === now.getHours() ? '<i class="wk-now" style="top:' + Math.round(now.getMinutes() / 60 * 100) + '%"></i>' : '') + (slot >= now && X.compose && !items.length ? '<a class="wk-add" href="' + esc(X.compose + (X.compose.indexOf('?') < 0 ? '?' : '&') + 'when=' + d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(hr) + ':00') + '">+</a>' : '') +
            items.map(function (p) { return '<a href="' + esc(X.edit.replace('__ID__', encodeURIComponent(p.id))) + '" ' + (p.mv && X.canDel ? 'draggable="true" data-pid="' + esc(p.id) + '" ' : '') + 'class="wk-ev cal-ev st-' + esc(p.st || 'draft') + (p.mv && X.canDel ? ' cursor-grab' : '') + '" title="' + esc(p.txt) + '" dir="auto"><em class="tabular-nums">' + esc(new Date(p.at).toLocaleTimeString(lang, { hour: 'numeric', minute: '2-digit', timeZone: X.tz })) + '</em>' + esc(p.txt || '-') + '</a>'; }).join('') + '</td>';
        }).join('') + (rtl ? lbl : '') + '</tr>';
      }
      weekBox.innerHTML = h + '</tbody></table>';
      if (!weekBox.dataset.scrolled) { weekBox.scrollTop = Math.max(0, now.getHours() - 2) * 56; weekBox.dataset.scrolled = '1'; }
    }
    function esc(t) { return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function drawMonth() {
      var v = q ? q.value.trim().toLowerCase() : '', by = {};
      X.data.forEach(function (p) { if (v && (p.txt + (p.sx || '')).toLowerCase().indexOf(v) < 0) return; if (pf && p.pf.indexOf(pf) < 0) return; if (cAcc && (p.ac || []).indexOf(cAcc) < 0) return; var d = new Date(p.at); if (isNaN(d)) return; var sp = siteParts(d), kk = sp.y + '-' + sp.m + '-' + sp.d; (by[kk] = by[kk] || []).push(p); });
      $('#cal-title').textContent = cur.toLocaleDateString(lang, { month: 'long', year: 'numeric' });
      // أيام فاضية في الأسبوعين الجايين (مفيش ولا منشور مجدول)
      var gapSet = {}, gapN = 0, t0 = siteNow(); t0.setHours(0, 0, 0, 0);
      for (var gi = 0; gi < 14; gi++) { var gd = new Date(t0); gd.setDate(t0.getDate() + gi); var gk = key(gd); var has = (by[gk] || []).some(function (p) { return p.st === 'scheduled'; }); if (!has) { gapSet[gk] = 1; gapN++; } }
      var gb = $('#cal-gaps'); if (!gb) { gb = document.createElement('span'); gb.id = 'cal-gaps'; gb.className = 'text-[11px] rounded-full px-2 py-0.5'; $('#cal-title').after(gb); }
      gb.textContent = gapN ? (X.q.gaps || '').replace('%s', dayStr(gapN)) : (X.q.noGaps || ''); gb.className = 'text-[11px] rounded-full px-2 py-0.5 ' + (gapN ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-lime-50 text-lime-700 border border-lime-200');
      grid.innerHTML = '';
      var first = new Date(cur), off = (first.getDay() - start + 7) % 7; first.setDate(1 - off);
      var today = key(siteNow());
      for (var k = 0; k < 42; k++) {
        var d = new Date(first); d.setDate(first.getDate() + k);
        var inM = d.getMonth() === cur.getMonth(), items = (by[key(d)] || []).sort(function (a, b) { return new Date(a.at) - new Date(b.at); }), fut = d >= (function () { var s0 = siteNow(); s0.setHours(0, 0, 0, 0); return s0; })();
        var cell = document.createElement('div'); cell.dataset.day = d.getFullYear() + '-' + (d.getMonth() + 1) + '-' + d.getDate();
        cell.className = 'group relative min-h-[7.5rem] border-b border-e border-ink-100 p-1.5 transition ' + (inM ? 'bg-white' : 'bg-ink-50/60') + (fut && inM ? ' hover:bg-brand-50/30' : '');
        cell.classList.add('cal-day'); if (!inM) cell.classList.add('cal-out'); if (key(d) === today) cell.classList.add('cal-today'); if (goKey && key(d) === goKey) cell.classList.add('cal-go');
        cell.innerHTML = '<div class="flex items-center justify-between mb-1"><span class="text-xs tabular-nums w-6 h-6 rounded-full flex items-center justify-center ' + (key(d) === today ? 'bg-brand-600 text-[#fff] font-semibold' : inM ? 'text-ink-700' : 'text-ink-500') + '">' + d.getDate() + '</span>' + (fut && inM && X.compose ? '<a class="opacity-100 sm:opacity-0 sm:group-hover:opacity-100 transition w-6 h-6 rounded-lg flex items-center justify-center text-brand-600 hover:bg-brand-100" title="' + esc(X.newHere) + '" aria-label="' + esc(X.newHere) + '" href="' + esc(newAt(d)) + '">+</a>' : '') + '</div>';
        items.slice(0, 3).forEach(function (p) {
          var a = document.createElement('a'); a.href = X.edit.replace('__ID__', encodeURIComponent(p.id));
          a.className = 'flex items-center gap-1 rounded-md px-1.5 py-1 mb-0.5 text-[11px] text-ink-700 bg-ink-50 hover:bg-brand-50 hover:text-brand-800 transition' + (p.mv && X.canDel ? ' cursor-grab active:cursor-grabbing' : ''); a.classList.add('cal-ev', 'st-' + (p.st || 'draft'));
          if (p.mv && X.canDel) { a.draggable = true; a.dataset.pid = p.id; }
          var t = new Date(p.at);
          a.innerHTML = '<span class="w-1.5 h-1.5 rounded-full shrink-0 ' + (dot[p.st] || 'bg-ink-300') + '"></span><span class="tabular-nums text-ink-400 shrink-0">' + t.toLocaleTimeString(lang, { hour: 'numeric', minute: '2-digit', timeZone: X.tz }) + '</span><span class="truncate flex-1" dir="auto"></span><span class="flex shrink-0">' + p.pf.slice(0, 2).map(function (x) { return X.icons[x] || ''; }).join('') + '</span>';
          a.querySelector('.truncate').textContent = p.txt || '-'; a.title = p.txt;
          cell.appendChild(a);
        });
        if (items.length > 3) { var mo = document.createElement('button'); mo.type = 'button'; mo.className = 'text-[11px] text-brand-700 px-1.5 hover:underline'; mo.textContent = X.more.replace('%s', items.length - 3); mo.dataset.more = '1';
          mo.onclick = (function (list, c) { return function () { this.remove(); list.slice(3).forEach(function (p) { var a = document.createElement('a'); a.href = X.edit.replace('__ID__', encodeURIComponent(p.id)); a.className = 'flex items-center gap-1 rounded-md px-1.5 py-1 mb-0.5 text-[11px] text-ink-700 bg-ink-50 hover:bg-brand-50'; a.innerHTML = '<span class="w-1.5 h-1.5 rounded-full shrink-0 ' + (dot[p.st] || 'bg-ink-300') + '"></span><span class="truncate" dir="auto"></span>'; a.querySelector('.truncate').textContent = p.txt || '-'; c.appendChild(a); }); }; })(items, cell);
          cell.appendChild(mo); }
        if (X.compose && gapSet[key(d)] && inM && !items.some(function (p) { return p.st === 'scheduled'; })) { var gp = document.createElement('a'); gp.href = newAt(d) + '&bank=1'; gp.className = 'mt-1 flex items-center justify-center rounded-md border border-dashed border-amber-300 text-[10px] text-amber-700 py-1 hover:bg-amber-50'; gp.textContent = '＋ ' + ((X.q || {}).gapDay || ''); cell.appendChild(gp); }
        if (fut && inM && X.compose) { var ad = document.createElement('a'); ad.className = 'cal-add'; ad.title = X.newHere; ad.setAttribute('aria-label', X.newHere); ad.textContent = '+'; ad.href = newAt(d); cell.appendChild(ad); }
        grid.appendChild(cell);
      }
    }
    window.__cal = draw;
    /* ---------- صحة الجدول: نصوص متكررة + أيام زحمة ---------- */
    var Hq = X.q || {}, dupGroups = [], dupSet = {};
    function normT(t) { return String(t || '').toLowerCase().replace(/\s+/g, ' ').replace(/[#@]\S+/g, '').trim(); }
    function health() {
      var box = $('#cal-health'); if (!box) return;
      var sch = X.data.filter(function (p) { return p.st === 'scheduled' && new Date(p.at) > new Date(); });
      var g = {}; sch.forEach(function (p) { var k = normT(p.txt + (p.sx || '')); if (k.length < 12) return; (g[k] = g[k] || []).push(p); });
      dupGroups = Object.keys(g).map(function (k) { return g[k]; }).filter(function (l) { return l.length > 1; }).sort(function (a, b) { return b.length - a.length; });
      dupSet = {}; dupGroups.forEach(function (l) { l.forEach(function (p) { dupSet[p.id] = 1; }); });
      // الزحمة بتتحسب لكل حساب لوحده: اليوم زحمة لو أي حساب عليه أكتر من الحد
      try { var bn = (X.calPref && +X.calPref.busy) || +localStorage.getItem('cal-busyN'); if (bn > 0 && !Hq.busySet) Hq.busyN = bn; } catch (e) {}
      var pa = {}, per = {}; sch.forEach(function (p) { var k = siteDT(new Date(p.at)).slice(0, 10); (p.ac && p.ac.length ? p.ac : ['_']).forEach(function (a) { var kk = k + '|' + a; pa[kk] = (pa[kk] || 0) + 1; if (pa[kk] > (per[k] || 0)) per[k] = pa[kk]; }); });
      var busy = Object.keys(per).filter(function (k) { return per[k] > Hq.busyN; });
      var nd = Object.keys(dupSet).length;
      // الصف ده بيظهر بس لو فيه مشكلة (تكرار أو ازدحام)، و«الجدول سليم» من غير داعي كانت زحمة فوق التقويم
      box.classList.toggle('hidden', !nd && !busy.length);
      box.innerHTML = '<span class="font-semibold text-ink-700">' + uic('alert', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(Hq.hTitle) + ':</span>' +
        (nd ? '<button type="button" id="cal-dup-open" class="rounded-full bg-orange-100 text-orange-800 border border-orange-200 px-2.5 py-0.5 hover:bg-orange-200">' + uic('refresh', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(fm(Hq.hDup, nd).replace('%s', dupGroups.length)) + ' · ' + esc(Hq.hShow) + '</button>' : '') +
        (busy.length ? '<span class="rounded-full bg-red-50 text-red-700 border border-red-200 px-2.5 py-0.5">' + uic('fire', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(fm(Hq.hBusy, busy.length).replace('%s', Hq.busyN)) + '</span>' : '') +
        '<label class="ms-auto inline-flex items-center gap-1.5 text-ink-500">' + esc(Hq.hLimit) + ' <input id="cal-busyN" type="number" min="1" max="50" value="' + Hq.busyN + '" class="input !w-16 !py-0.5 text-xs"></label>';
      if (!nd && !busy.length) box.innerHTML = ''; // مفيش مشكلة: الصف فاضي (والأهداف لو موجودة بتظهر لوحدها تحت)
      var bi = $('#cal-busyN'); if (bi) bi.onchange = function () { var v = Math.max(1, Math.min(50, +bi.value || 6)); try { localStorage.setItem('cal-busyN', v); } catch (e) {} Hq.busyN = v; Hq.busySet = 1; savePref(); draw(); };
      var ob = $('#cal-dup-open'); if (ob) ob.onclick = openDups; goalsBar();
      // علامات على التقويم
      $$('#cal-grid a[href*="post_edit"], #cal-week a[href*="post_edit"]').forEach(function (a) { var m = /[?&]id=([^&]+)/.exec(a.getAttribute('href')); if (m && dupSet[decodeURIComponent(m[1])]) { a.classList.add('ring-2', 'ring-orange-300', 'bg-orange-50'); a.title = a.title; } });
      $$('#cal-grid [data-day]').forEach(function (c) { var pr = c.dataset.day.split('-'), k = pr[0] + '-' + pad(+pr[1]) + '-' + pad(+pr[2]); if (per[k] > Hq.busyN && !c.querySelector('.cal-busy')) { var b = document.createElement('span'); b.className = 'cal-busy absolute top-1.5 end-9 rounded-full bg-red-500 text-white text-[9px] px-1.5'; b.textContent = per[k]; c.appendChild(b); } });
    }
    /* ---------- #14 المواسم: علامة على اليوم + "مواسم جاية" فوق التقويم ---------- */
    function seasons() {
      var list = (X.q && X.q.seasons) || [], box = $('#cal-seasons'); if (!box) return;
      var today = siteDT(new Date()).slice(0, 10), soon = list.filter(function (s) { return s.d >= today; }).slice(0, 4);
      var dupUrl = function (s) { return X.q.compose + (X.q.compose.indexOf('?') > -1 ? '&' : '?') + 'dup_text=' + encodeURIComponent(s.idea); };
      box.classList.remove('hidden');
      box.innerHTML = '<span class="font-semibold text-ink-700">' + esc(X.q.sSoon) + ':</span><div class="cal-sl">' + soon.map(function (s) {
        var days = Math.round((new Date(s.d) - new Date(today)) / 864e5);
        return '<a ' + (X.compose ? 'href="' + esc(dupUrl(s)) + '" ' : '') + 'class="rounded-full border px-2.5 py-0.5 hover:bg-brand-50 hover:border-brand-300 ' + (days <= 14 ? 'border-amber-300 bg-amber-50 text-amber-800' : 'border-ink-200 text-ink-600') + '" title="' + esc(X.q.sPrep + (s.approx ? ' · ' + X.q.sApprox : '')) + '">' + esc(s.n) + ' · ' + esc(s.d.slice(5).split('-').reverse().join('/')) + (days > 0 ? ' · ' + esc(X.q.sIn.replace('%s', dayStr(days))) : days === 0 ? ' · ' + esc(X.q.today) : '') + '</a>';
      }).join('') + '</div>' + (X.q.canIdeas ? '<button type="button" id="cal-ideas" class="ms-auto btn-ghost !py-1 !text-xs">' + uic('bulb', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(X.q.ideas) + '</button>' : '');
      var ib = $('#cal-ideas'); if (ib) ib.onclick = weekIdeas;
      $$('#cal-grid [data-day]').forEach(function (c) {
        var pr = c.dataset.day.split('-'), k = pr[0] + '-' + pad(+pr[1]) + '-' + pad(+pr[2]);
        list.forEach(function (s) { if (s.d === k && !c.querySelector('.cal-season')) { var a = document.createElement('a'); a.className = 'cal-season block mt-0.5 truncate rounded bg-violet-50 border border-violet-200 text-violet-800 text-[10px] px-1 hover:bg-violet-100'; if (X.compose) a.href = dupUrl(s); a.title = s.idea + (s.approx ? ' · ' + X.q.sApprox : ''); a.innerHTML = uic('calendar', 'w-3.5 h-3.5 inline-block align-[-2px]') + ' '; a.appendChild(document.createTextNode(s.n)); a.addEventListener('click', function (e) { e.stopPropagation(); }); c.appendChild(a); } });
      });
    }
    function weekIdeas() {
      var ib = $('#cal-ideas'); ib.disabled = true; var o = ib.textContent; ib.textContent = X.q.thinking;
      var fd = new FormData(); fd.append('action', 'week_ideas');
      fetch(location.pathname + '?p=posts', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) { return r.json(); }).then(function (j) {
        ib.disabled = false; ib.textContent = o; if (!j.ok) return toast(j.error || X.err);
        dmb.innerHTML = (j.kb ? '' : '<p class="text-xs text-amber-700 bg-amber-50 rounded-lg p-2">' + esc(X.q.noKb) + '</p>') + j.ideas.map(function (it, i) {
          return '<div class="rounded-xl border border-ink-200 p-3"><div class="flex items-center gap-2"><span class="w-6 h-6 rounded-full bg-brand-100 text-brand-700 text-xs font-bold grid place-items-center">' + (i + 1) + '</span><b class="text-sm text-ink-900">' + esc(it.t) + '</b>' +
            '<a class="btn-ghost !py-1 !text-xs ms-auto" href="' + esc(X.q.compose + (X.q.compose.indexOf('?') > -1 ? '&' : '?') + 'dup_text=' + encodeURIComponent(it.b)) + '">' + esc(X.q.mkPost) + ' ' + uic('pencil', 'w-4 h-4 inline-block align-[-3px]') + '</a></div><p class="text-sm text-ink-700 whitespace-pre-line mt-2" dir="auto">' + esc(it.b) + '</p></div>';
        }).join('');
        openSide(X.q.ideasT);
      }).catch(function () { ib.disabled = false; ib.textContent = o; toast(X.err); });
    }
    /* ---------- #23 ألوان حسب التاج + ♻️ Evergreen على العناصر ---------- */
    var TAGC = ['bg-violet-500', 'bg-amber-500', 'bg-cyan-500', 'bg-rose-500', 'bg-emerald-500', 'bg-fuchsia-500', 'bg-orange-500', 'bg-teal-500'];
    function tagColor(t) { var h = 0; for (var i = 0; i < t.length; i++) h = (h * 31 + t.charCodeAt(i)) >>> 0; return TAGC[h % TAGC.length]; }
    function decorate() {
      var byId = {}; X.data.forEach(function (p) { byId[p.id] = p; });
      $$('#cal-grid a[href*="post_edit"], #cal-week a[href*="post_edit"]').forEach(function (a) {
        var m = /[?&]id=([^&]+)/.exec(a.getAttribute('href')), p = m && byId[decodeURIComponent(m[1])]; if (!p || a.querySelector('.cal-tg')) return;
        if (p.tg && p.tg.length) { var s = document.createElement('span'); s.className = 'cal-tg inline-block w-1.5 h-3 rounded-sm me-1 align-middle ' + tagColor(p.tg[0]); s.title = '#' + p.tg.join(' #'); a.insertBefore(s, a.firstChild); }
        if (p.eg) { var e2 = document.createElement('span'); e2.className = 'cal-tg'; e2.textContent = '↻'; e2.title = X.q.egOn.replace('%s', p.eg); a.appendChild(e2); }
      });
    }
    /* ---------- #24 تقويم لحساب واحد ---------- */
    var ca = $('#cal-acc'); if (ca) ca.addEventListener('change', function () { cAcc = ca.value; draw(); });
    /* ---------- أدوات التقويم: #17 #21 #22 #20 ---------- */
    var ctl = $('#cal-tools');
    function sched() { return X.data.filter(function (p) { return p.st === 'scheduled' && new Date(p.at) > new Date(); }); }
    function runSeq(ids, op, extraFn, doneMsg) {
      var ok = 0, bad = 0, i = 0, fails = [];
      (function next() {
        if (i >= ids.length) { toast(fm(doneMsg, ok).replace('%s', bad), true); if (fails.length) return failDlg(fails); setTimeout(function () { location.reload(); }, warnN ? 5000 : 1100); return; }
        var id = ids[i++]; var gbp = gbEl(); if (gbp) gbp.textContent = X.q.prog.replace('%s', i + ' / ' + ids.length); psQuick(op, [id], extraFn ? extraFn(id) : {}).then(function (d) { if ((d.ok || []).length) ok++; else { bad++; fails.push([id, Object.values(d.failed || {})[0] || X.err]); } next(); }).catch(function (er) { bad++; fails.push([id, (er && er.message) || X.err]); next(); });
      })();
    }
    function inBlack(d) { var k = siteDT(d); return inBlackHM(k.slice(0, 10), k.slice(11, 16)); }
    function inBlackS(w) { return inBlackHM(w.slice(0, 10), w.slice(11, 16)); }
    window.__psInBlack = inBlack;
    // الأزرار بتتنقل لقايمة «أدوات» اللي فوق، فالاستماع على الصفحة كلها
    if (ctl) document.addEventListener('click', function (e) {
      var b = e.target.closest('#cal-tools [data-ct], #ps-more [data-ct]'); if (!b) return; ctl.open = false; var k = b.dataset.ct;
      if (k === 'pause') return pauseDlg();
      if (k === 'copyw') {
        var ws0 = calV === 'week' ? new Date(wk) : weekStart(), we = new Date(ws0); we.setDate(we.getDate() + 7);
        var inW = sched().filter(function (p) { var d = new Date(siteDT(new Date(p.at))); return d >= ws0 && d < we; });
        if (!inW.length) return toast(X.q.cwNone);
        var ids2 = inW.filter(function (p) { var t7 = new Date(p.at).getTime() + 7 * 864e5, nt = normT(p.txt); return !X.data.some(function (o) { return o.id !== p.id && o.st === 'scheduled' && Math.abs(new Date(o.at).getTime() - t7) < 6e4 && normT(o.txt) === nt; }); }).map(function (p) { return p.id; });
        if (!ids2.length) return toast(X.q.cwDup); if (!(window.fxRe ? fxRe : confirm)(fm(X.q.cwQ, ids2.length, 1))) return;
        return runSeq(ids2, 'copyshift', function () { return { n: 7 }; }, X.q.cwDone);
      }
      if (k === 'gaps') {
        var drafts = X.data.filter(function (p) { return p.st === 'draft' && !p.pend; }), busy = {};
        sched().forEach(function (p) { busy[siteDT(new Date(p.at)).slice(0, 10)] = 1; });
        var plan = [], day = new Date();
        for (var i = 1; i <= 14 && plan.length < drafts.length; i++) {
          var d = new Date(day.getTime() + i * 864e5), key2 = siteDT(d).slice(0, 10); if (busy[key2]) continue;
          var when = key2 + 'T' + pad(X.q.gHour) + ':00';
          if (inBlackS(when)) { when = key2 + 'T' + pad((X.q.gHour + 3) % 24) + ':00'; if (inBlackS(when)) continue; }
          plan.push({ id: drafts[plan.length].id, when: when, txt: drafts[plan.length].txt });
        }
        if (!plan.length) return toast(X.q.gNone);
        return gapsDlg(plan);
      }
      if (k === 'busy') return busyDlg();
      if (k === 'black') return blackDlg();
      if (k === 'goals') return goalsDlg();
    });
    /* ---------- #49 أهداف نشر أسبوعية ---------- */
    function weekStart() { var d = new Date(siteDT(new Date()).slice(0, 10) + 'T00:00'); var ws = X.weekStart == null ? 6 : +X.weekStart; d.setDate(d.getDate() - ((d.getDay() - ws + 7) % 7)); return d; }
    function goalsBar() {
      var g = X.q.goals || {}, ks = Object.keys(g), box = $('#cal-health'); if (!ks.length || !box) return;
      var s = weekStart(), e = new Date(s), cnt = {}; e.setDate(e.getDate() + 7);
      X.data.forEach(function (p) { if (['scheduled', 'published'].indexOf(p.st) < 0) return; var d = new Date(siteDT(new Date(p.at)).slice(0, 16)); if (d < s || d >= e) return; (p.ac || []).forEach(function (a) { cnt[a] = (cnt[a] || 0) + 1; }); });
      var old = $('#cal-goals'); if (old) old.remove();
      box.classList.remove('hidden');
      var w = document.createElement('div'); w.id = 'cal-goals'; w.className = 'basis-full flex flex-wrap items-center gap-2 pt-1';
      w.innerHTML = '<span class="font-semibold text-ink-700">' + esc(X.q.gLbl) + ':</span>' + ks.map(function (a) { var n = cnt[a] || 0, ok = n >= g[a]; return '<span class="rounded-full border px-2.5 py-0.5 ' + (ok ? 'bg-lime-50 border-lime-200 text-lime-800' : 'bg-amber-50 border-amber-200 text-amber-800') + '">' + esc((X.q.accs || {})[a] || a) + ' ' + n + '/' + g[a] + (ok ? ' ✓' : '') + '</span>'; }).join('');
      box.classList.add('flex-wrap'); box.appendChild(w);
    }
    function goalsDlg() {
      var g = X.q.goals || {}, A = X.q.accs || {};
      dmb.innerHTML = '<p class="text-xs text-ink-500">' + esc(X.q.gHint) + '</p><div class="space-y-1.5">' + Object.keys(A).map(function (a) { return '<label class="flex items-center gap-2 text-sm"><span class="flex-1 truncate">' + esc(A[a]) + '</span><input type="number" min="0" max="100" data-ga="' + esc(a) + '" value="' + (g[a] || '') + '" class="input !mt-0 !py-1 !w-20 text-sm"></label>'; }).join('') + '</div><div class="flex"><button type="button" class="btn-primary !py-1 !text-xs ms-auto" id="gl-save">✓</button></div>';
      openSide(X.q.gT);
      $('#gl-save').onclick = function () {
        var out = {}; $$('[data-ga]', dmb).forEach(function (i) { if (+i.value > 0) out[i.dataset.ga] = +i.value; });
        var fd = new FormData(); fd.append('action', 'goals'); fd.append('goals', JSON.stringify(out));
        fetch(location.pathname + '?p=posts', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) { return r.json(); }).then(function (j) { if (j.ok) { X.q.goals = j.goals; toast(X.q.gSaved, true); closeDups(); draw(); } else toast(j.error || X.err); }).catch(function () { toast(X.err); });
      };
    }
    // الوقت بصيغة الموقع لا بصيغة الجهاز: كل ربع ساعة، ومعها الوقت المحفوظ إن خالفها
    function timeSel(k, v, lbl) {
      var l = []; for (var m = 0; m < 1440; m += 15) l.push(pad(Math.floor(m / 60)) + ':' + pad(m % 60)); l.push('23:59'); if (l.indexOf(v) < 0) l.push(v); l.sort();
      return '<select class="input !mt-0 !h-9 !py-0 !w-auto text-xs" data-k="' + k + '" aria-label="' + esc(lbl) + '">' + l.map(function (t) { var p = t.split(':'); return '<option value="' + t + '"' + (t === v ? ' selected' : '') + '>' + esc(new Date(2024, 0, 1, +p[0], +p[1]).toLocaleTimeString(lang, { hour: 'numeric', minute: '2-digit' })) + '</option>'; }).join('') + '</select>';
    }
    function blackDlg() {
      var rules = (X.q.blackout || []).slice(); if (!rules.length) rules.push({ days: [5], from: '11:00', to: '13:30' });
      function rowH(r, i) { return '<div class="rounded-xl border border-ink-200 p-2 space-y-1.5" data-br="' + i + '"><div class="flex flex-wrap gap-1">' + X.q.dows.map(function (n, d) { return '<label class="cursor-pointer"><input type="checkbox" class="peer sr-only" value="' + d + '"' + (r.days.indexOf(d) > -1 ? ' checked' : '') + '><span class="inline-block px-2 py-0.5 rounded-lg border border-ink-200 text-[11px] peer-checked:bg-brand-600 peer-checked:text-white">' + esc(n) + '</span></label>'; }).join('') + '</div>' +
        '<div class="flex items-center gap-2 text-xs">' + timeSel('from', r.from, X.q.tFrom) + ' - ' + timeSel('to', r.to, X.q.tTo) + '<button type="button" class="ms-auto w-8 h-8 text-ink-500 hover:text-red-600" aria-label="' + esc(X.q.rmRule) + '" title="' + esc(X.q.rmRule) + '" data-brx>✕</button></div></div>'; }
      dmb.innerHTML = '<p class="text-xs text-ink-500">' + esc(X.q.bHint) + '</p><div id="br-list" class="space-y-2">' + rules.map(rowH).join('') + '</div><div class="flex gap-2"><button type="button" class="btn-ghost !py-1 !text-xs" id="br-add">' + esc(X.q.bAdd) + '</button><button type="button" class="btn-primary !py-1 !text-xs ms-auto" id="br-save">' + esc(X.q.saveV) + '</button></div>';
      openSide(X.q.bT);
      $('#br-add').onclick = function () { $('#br-list').insertAdjacentHTML('beforeend', rowH({ days: [], from: '00:00', to: '07:00' }, Date.now())); };
      $('#br-list').addEventListener('click', function (e) { if (e.target.closest('[data-brx]')) e.target.closest('[data-br]').remove(); });
      $('#br-save').onclick = function () {
        var out = $$('#br-list [data-br]').map(function (r) { return { days: $$('input[type=checkbox]:checked', r).map(function (c) { return +c.value; }), from: $('[data-k=from]', r).value, to: $('[data-k=to]', r).value }; });
        var fd = new FormData(); fd.append('action', 'blackout'); fd.append('rules', JSON.stringify(out));
        fetch(location.pathname + '?p=posts', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) { return r.json(); }).then(function (j) { if (j.ok) { X.q.blackout = j.rules; toast(X.q.bSaved, true); closeDups(); } else toast(j.error || X.err); if (j.ok && j.note) toast(j.note); }).catch(function () { toast(X.err); });
      };
    }
    /* ---------- #25 اسحب ملف Excel/CSV على التقويم → الرفع الجماعي ---------- */
    var pc = $('#ps-cal');
    if (pc && X.q.bulkUrl) {
      pc.addEventListener('dragover', function (e) { if (e.dataTransfer && [].indexOf.call(e.dataTransfer.types || [], 'Files') > -1) { e.preventDefault(); pc.classList.add('ring-4', 'ring-brand-300'); } });
      pc.addEventListener('dragleave', function (e) { if (!pc.contains(e.relatedTarget)) pc.classList.remove('ring-4', 'ring-brand-300'); });
      pc.addEventListener('drop', function (e) {
        var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]; pc.classList.remove('ring-4', 'ring-brand-300');
        if (!f || !/\.(csv|xlsx|xls|tsv|txt)$/i.test(f.name)) return; e.preventDefault();
        var rd = new FileReader(); rd.onload = function () { try { sessionStorage.setItem('bk-drop', JSON.stringify({ name: f.name, type: f.type, data: rd.result })); } catch (x) { return toast(X.err); } location.href = X.q.bulkUrl; }; rd.readAsDataURL(f);
      });
    }
    var _d0 = draw; draw = function () { _d0(); health(); seasons(); decorate(); }; window.__cal = draw;
    var dm = $('#cal-dups'), dmb = $('#cal-dups-body');
    function closeDups() { if (dm.open) dm.close(); }
    function openSide(title, dup) { $('#cal-dups-h').textContent = title; $('#cal-dups-p').classList.toggle('hidden', !dup); if (!dm.open) dm.showModal(); }
    if (dm) { $$('[data-close]', dm).forEach(function (x) { x.onclick = closeDups; }); dm.addEventListener('click', function (e) { if (e.target === dm) closeDups(); }); }
    function when(p) { return new Date(p.at).toLocaleString(lang, { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', timeZone: X.tz }); }
    function openDups() {
      if (!dm) return;
      dmb.innerHTML = dupGroups.map(function (l, gi) {
        return '<div class="rounded-xl border border-orange-200 p-3" data-g="' + gi + '"><div class="flex items-center gap-2"><span class="rounded-full bg-orange-100 text-orange-800 text-[10px] px-2 py-0.5">' + esc(fm(Hq.gN, l.length)) + '</span>' +
          '<button type="button" class="cal-vary btn-ghost !py-1 !text-xs ms-auto" data-mode="fast" title="' + esc(Hq.fastT) + '">' + uic('zap', 'w-4 h-4 inline-block align-[-3px]') + ' ' + esc(Hq.fast) + '</button>' +
          (Hq.canAi ? '<button type="button" class="cal-vary btn-ghost !py-1 !text-xs">' + esc(Hq.vary) + '</button>' : '') + '</div>' +
          '<p class="text-sm text-ink-800 mt-2 line-clamp-3" dir="auto">' + esc(l[0].txt) + '</p>' +
          '<div class="cal-vlist mt-2 space-y-1">' + l.map(function (p) { return '<div class="text-[11px] text-ink-500 flex items-center gap-2" data-id="' + esc(p.id) + '"><span>' + uic('calendar', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(when(p)) + '</span><a class="link ms-auto" href="' + esc(X.edit.replace('__ID__', encodeURIComponent(p.id))) + '">' + uic('pencil', 'w-4 h-4 inline-block align-[-3px]') + '</a></div>'; }).join('') + '</div></div>';
      }).join('');
      openSide(X.q.dupT, true);
    }
    if (dmb) dmb.addEventListener('click', function (e) {
      var vb = e.target.closest('.cal-vary'), ab = e.target.closest('.cal-apply');
      if (vb) {
        var box = vb.closest('[data-g]'), l = dupGroups[+box.dataset.g]; vb.disabled = true; var o = vb.textContent; vb.textContent = Hq.varying;
        var fd = new FormData(); fd.append('action', 'vary'); fd.append('mode', vb.dataset.mode || ''); l.slice(0, 12).forEach(function (p) { fd.append('ids[]', p.id); });
        fetch(location.pathname + '?p=posts', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) { return r.json(); }).then(function (j) {
          vb.disabled = false; vb.textContent = o; if (!j.ok) return toast(j.error || X.err);
          var byId = {}; l.forEach(function (p) { byId[p.id] = p; });
          $('.cal-vlist', box).innerHTML = '<p class="text-[11px] text-ink-500">' + esc(Hq.varyNote) + '</p>' + j.items.map(function (it) { return '<label class="block"><span class="text-[11px] text-ink-500">' + uic('calendar', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(when(byId[it.id] || { at: '' })) + '</span><textarea data-ai="improve,shorten" data-id="' + esc(it.id) + '" rows="4" class="input text-sm mt-0.5" dir="auto">' + esc(it.text) + '</textarea></label>'; }).join('') +
            '<button type="button" class="cal-apply btn-primary !text-xs w-full mt-2">' + esc(Hq.applyV) + '</button>';
        }).catch(function () { vb.disabled = false; vb.textContent = o; toast(X.err); });
        return;
      }
      if (ab) {
        var tas = $$('textarea[data-id]', ab.closest('[data-g]')), i = 0, ok = 0, kept = 0, fails = []; ab.disabled = true;
        (function next() {
          if (i >= tas.length) { toast(fm(Hq.varied, ok), true); if (kept) toast(X.keptT.replace('%s', kept)); if (fails.length) return failDlg(fails); setTimeout(function () { location.reload(); }, kept ? 3500 : 900); return; }
          var t = tas[i++]; psQuick('text', [t.dataset.id], { content: t.value }).then(function (d) { if ((d.ok || []).length) { ok++; kept += (d.kept || []).length; } else fails.push([t.dataset.id, Object.values(d.failed || {})[0] || X.err]); next(); }).catch(function (er) { fails.push([t.dataset.id, (er && er.message) || X.err]); next(); });
        })();
      }
    });
    // سحب منشور مجدول ليوم تاني = نفس الساعة في اليوم الجديد
    var dragId = null, Q = X.q || {};
    [weekBox].forEach(function (box) {
      if (!box) return;
      box.addEventListener('dragstart', function (e) { var a = e.target.closest('[data-pid]'); if (!a) return; dragId = a.dataset.pid; e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', dragId); } catch (er) {} a.classList.add('opacity-50'); });
      box.addEventListener('dragend', function (e) { if (e.target && e.target.classList) e.target.classList.remove('opacity-50'); dragId = null; $$('[data-wday]', box).forEach(function (c) { c.classList.remove('ring-2', 'ring-inset', 'ring-brand-400'); }); });
      box.addEventListener('dragover', function (e) { var c = e.target.closest('[data-wday]'); if (!c || !dragId) return; e.preventDefault(); $$('[data-wday]', box).forEach(function (x) { var on = x === c; x.classList.toggle('ring-2', on); x.classList.toggle('ring-inset', on); x.classList.toggle('ring-brand-400', on); }); });
      box.addEventListener('drop', function (e) {
        var c = e.target.closest('[data-wday]'); if (!c || !dragId) return; e.preventDefault();
        var p = X.data.filter(function (x) { return x.id === dragId; })[0]; if (!p) return;
        var old = new Date(p.at), op = siteParts(old), pr = c.dataset.wday.split('-'), hr = +c.dataset.hour;
        var when = pr[0] + '-' + pad(+pr[1]) + '-' + pad(+pr[2]) + 'T' + pad(hr) + ':' + pad(op.mi); // اليوم والساعة الجداد، نفس الدقايق
        if (when === siteDT(old)) return draw();
        var nd = new Date(old.getTime() + (Date.UTC(+pr[0], +pr[1] - 1, +pr[2], hr, op.mi) - Date.UTC(op.y, op.m - 1, op.d, op.h, op.mi)));
        if (nd < new Date()) { toast(Q.pastDay); return draw(); }
        var prev = p.at; ask(X.q.mvAsk.replace('%s', when.replace('T', ' ')), false).then(function (okM) { if (!okM) return draw(); p.at = nd.toISOString(); draw(); toast(Q.moving, true);
        psQuick('resched', [p.id], { when: when }).then(function (d) {
          var f = Object.values(d.failed || {}); if (f.length) { p.at = prev; draw(); toast(f[0]); return; }
          toast(Q.moved.replace('%s', when.replace('T', ' ')), true);
        }).catch(function (er) { p.at = prev; draw(); toast(er.message || X.err); }); });
      });
    });
    grid.addEventListener('dragstart', function (e) { var a = e.target.closest('[data-pid]'); if (!a) return; dragId = a.dataset.pid; e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', dragId); } catch (er) {} a.classList.add('opacity-50'); });
    grid.addEventListener('dragend', function (e) { if (e.target && e.target.classList) e.target.classList.remove('opacity-50'); dragId = null; $$('[data-day]', grid).forEach(function (c) { c.classList.remove('ring-2', 'ring-inset', 'ring-brand-400', 'bg-brand-50'); }); });
    grid.addEventListener('dragover', function (e) { var c = e.target.closest('[data-day]'); if (!c || !dragId) return; e.preventDefault(); $$('[data-day]', grid).forEach(function (x) { var on = x === c; x.classList.toggle('ring-2', on); x.classList.toggle('ring-inset', on); x.classList.toggle('ring-brand-400', on); x.classList.toggle('bg-brand-50', on); }); });
    grid.addEventListener('drop', function (e) {
      var c = e.target.closest('[data-day]'); if (!c || !dragId) return; e.preventDefault();
      var p = X.data.filter(function (x) { return x.id === dragId; })[0]; if (!p) return;
      var old = new Date(p.at), pr = c.dataset.day.split('-'), op = siteParts(old);
      var when = pr[0] + '-' + pad2(+pr[1]) + '-' + pad2(+pr[2]) + 'T' + pad2(op.h) + ':' + pad2(op.mi); // نفس الساعة بتوقيت الشركة
      var nd = new Date(old.getTime() + (Date.UTC(+pr[0], +pr[1] - 1, +pr[2]) - Date.UTC(op.y, op.m - 1, op.d)));
      if (when.slice(0, 10) === siteDT(old).slice(0, 10)) return draw();
      if (nd < new Date()) { toast(Q.pastDay); return draw(); }
      var prev = p.at; ask(X.q.mvAsk.replace('%s', when.replace('T', ' ')), false).then(function (okM) { if (!okM) return draw(); p.at = nd.toISOString(); draw(); toast(Q.moving, true);
      psQuick('resched', [p.id], { when: when }).then(function (d) {
        var f = Object.values(d.failed || {}); if (f.length) { p.at = prev; draw(); toast(f[0]); return; }
        toast(Q.moved.replace('%s', nd.toLocaleString(lang, { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', timeZone: X.tz })), true);
      }).catch(function (er) { p.at = prev; draw(); toast(er.message || X.err); }); });
    });
    $$('[data-cal]').forEach(function (b) { b.onclick = function () {
      var k = b.dataset.cal;
      if (calV === 'week') { if (k === 'today') { wk = siteNow(); wk.setHours(0, 0, 0, 0); wk.setDate(wk.getDate() - ((wk.getDay() - start + 7) % 7)); } else wk.setDate(wk.getDate() + (k === 'next' ? 7 : -7)); }
      else if (k === 'today') { cur = siteNow(); cur.setDate(1); } else cur.setMonth(cur.getMonth() + (k === 'next' ? 1 : -1));
      draw(); }; });
    $$('.cal-v').forEach(function (b) { b.onclick = function () { calV = b.dataset.calv; try { localStorage.setItem('cal-v', calV); } catch (e) {} savePref(); if (calV === 'week') { var t = new Date(cur.getFullYear(), cur.getMonth(), 1), n = siteNow(); if (n.getMonth() === cur.getMonth() && n.getFullYear() === cur.getFullYear()) t = n; t.setHours(0, 0, 0, 0); t.setDate(t.getDate() - ((t.getDay() - start + 7) % 7)); wk = t; } else { cur = new Date(wk); cur.setDate(1); } draw(); }; });
    document.addEventListener('keydown', function (e) { if (/INPUT|TEXTAREA|SELECT/.test(e.target.tagName) || e.ctrlKey || e.metaKey || e.altKey || modalOpen()) return; if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') { var rtl = document.documentElement.dir === 'rtl'; var dir = (e.key === 'ArrowLeft') !== rtl ? -1 : 1; if (calV === 'week') wk.setDate(wk.getDate() + 7 * dir); else cur.setMonth(cur.getMonth() + dir); draw(); } });
    /* ---------- نوافذ التقويم: تأجيل فترة، ملء الأيام الخالية، تفاصيل المنشور، قائمة اليوم على الجوال ---------- */
    function mkDlg(title) {
      var dg = document.createElement('dialog'); dg.className = 'ps-purge-dlg cal-dlg rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl p-5'; dg.setAttribute('aria-label', title);
      dg.innerHTML = '<h3 class="font-semibold text-base mb-3"></h3><div class="cal-dlg-b space-y-3 text-sm"></div><div class="cal-dlg-f flex flex-wrap justify-end gap-2 mt-4"></div>'; dg.firstChild.textContent = title;
      document.body.appendChild(dg); var shut = function () { try { dg.close(); } catch (e) {} dg.remove(); };
      dg.addEventListener('cancel', function (e) { e.preventDefault(); shut(); }); dg.addEventListener('click', function (e) { var r = dg.getBoundingClientRect(); if (e.target === dg && (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom)) shut(); });
      var bc = document.createElement('button'); bc.type = 'button'; bc.className = 'btn-ghost'; bc.textContent = X.q.cancel; bc.onclick = shut; dg.querySelector('.cal-dlg-f').appendChild(bc);
      dg.showModal(); return { dg: dg, body: dg.querySelector('.cal-dlg-b'), foot: dg.querySelector('.cal-dlg-f'), shut: shut };
    }
    function pauseDlg() {
      var D = mkDlg(X.q.pT), t0 = siteDT(new Date()).slice(0, 10);
      D.body.innerHTML = '<div class="grid grid-cols-2 gap-3"><label class="block text-xs text-ink-600">' + esc(X.q.pFromL) + '<input type="date" id="pz-f" class="input w-full" value="' + t0 + '" min="' + t0 + '"></label><label class="block text-xs text-ink-600">' + esc(X.q.pToL) + '<input type="date" id="pz-t" class="input w-full" value="' + t0 + '" min="' + t0 + '"></label></div><label class="block text-xs text-ink-600">' + esc(X.q.pDaysL) + '<input type="number" id="pz-n" class="input w-full" min="1" max="60" value="1"></label><p id="pz-c" class="text-xs text-ink-600"></p>';
      var go = document.createElement('button'); go.type = 'button'; go.className = 'btn-primary'; go.textContent = X.q.pGo; D.foot.appendChild(go);
      var f = D.body.querySelector('#pz-f'), t = D.body.querySelector('#pz-t'), n = D.body.querySelector('#pz-n'), c = D.body.querySelector('#pz-c');
      function pick() { return f.value && t.value && f.value <= t.value ? sched().filter(function (p) { var d = siteDT(new Date(p.at)).slice(0, 10); return d >= f.value && d <= t.value; }).map(function (p) { return p.id; }) : []; }
      function upd() { var ids = pick(); c.textContent = X.q.pCount.replace('%s', ids.length); go.disabled = !ids.length || !(+n.value >= 1); }
      [f, t, n].forEach(function (i) { i.oninput = upd; }); upd();
      go.onclick = function () { var ids = pick(), nd = Math.max(1, Math.min(60, parseInt(n.value, 10) || 0)); if (!ids.length) return; D.shut(); var wasAt = {}; sched().forEach(function (p) { wasAt[p.id] = p.at; }); runSeq(ids, 'shift', function (id) { var x = { n: nd, unit: 'd' }; x['was[' + id + ']'] = wasAt[id] || ''; return x; }, X.q.pDone); };
    }
    function gapsDlg(plan) {
      var D = mkDlg(X.q.gT2);
      D.body.innerHTML = '<p class="text-xs text-ink-500">' + esc(X.q.gHint2) + '</p><div class="space-y-2 max-h-[50vh] overflow-y-auto">' + plan.map(function (x, i) { return '<label class="flex items-center gap-2 rounded-xl border border-ink-200 p-2"><input type="checkbox" checked data-gi="' + i + '" class="w-[18px] h-[18px] shrink-0"><input type="datetime-local" data-dp-now data-gw="' + i + '" value="' + esc(x.when) + '" dir="ltr" class="input !mt-0 !h-9 !w-auto text-xs shrink-0"><span class="truncate text-xs text-ink-700 flex-1" dir="auto">' + esc((x.txt || '-').slice(0, 80)) + '</span></label>'; }).join('') + '</div>';
      var go = document.createElement('button'); go.type = 'button'; go.className = 'btn-primary'; go.textContent = X.q.gGo; D.foot.appendChild(go);
      go.onclick = function () { var byW = {}, ids = []; plan.forEach(function (x, i) { var cb = D.body.querySelector('[data-gi="' + i + '"]'), w = D.body.querySelector('[data-gw="' + i + '"]').value; if (cb.checked && w) { ids.push(x.id); byW[x.id] = w; } }); if (!ids.length) return; D.shut(); runSeq(ids, 'from_draft', function (id) { return { when: byW[id] }; }, X.q.gDone); };
    }
    function evDlg(p) {
      var D = mkDlg((X.q.stL || {})[p.st] || ''), dt = new Date(p.at), A = X.q.accs || {};
      var accN = (p.ac || []).map(function (a) { return A[a] || ''; }).filter(Boolean).join('، ');
      D.body.innerHTML = '<p class="text-xs text-ink-500 tabular-nums">' + esc(dt.toLocaleString(lang, { weekday: 'long', day: 'numeric', month: 'long', hour: 'numeric', minute: '2-digit', timeZone: X.tz })) + '</p>' + (accN ? '<p class="text-xs text-ink-600 flex items-center gap-1.5">' + (p.pf || []).map(function (x) { return X.icons[x] || ''; }).join('') + '<span>' + esc(accN) + '</span></p>' : '') +
        (p.img ? '<img src="' + esc(p.img) + '" alt="" class="rounded-xl max-h-40 w-full object-cover" referrerpolicy="no-referrer">' : '') + '<p class="whitespace-pre-line text-ink-800" dir="auto">' + esc(p.txt || '-') + ((p.txt || '').length >= 120 ? '…' : '') + '</p>' +
        (p.pend ? '<p class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl p-2">' + esc(X.pendL) + '</p>' : '') + (p.mv && X.canDel ? '<label class="block text-xs text-ink-600">' + esc(X.q.evMove) + '<span class="flex gap-2 mt-1"><input type="datetime-local" data-dp-now id="ev-w" dir="ltr" class="input !mt-0 !h-10 flex-1" value="' + siteDT(dt) + '"><button type="button" id="ev-s" class="btn-ghost">' + esc(X.q.evSave) + '</button></span></label>' : '');
      var ed = document.createElement('a'); ed.className = 'btn-primary'; ed.href = X.edit.replace('__ID__', encodeURIComponent(p.id)); ed.textContent = X.q.evEdit; D.foot.appendChild(ed);
      var sv = D.body.querySelector('#ev-s'); if (sv) sv.onclick = function () { var w = D.body.querySelector('#ev-w').value; if (!w || w === siteDT(dt)) return; sv.disabled = true;
        psQuick('resched', [p.id], { when: w }).then(function (d) { var f = Object.values(d.failed || {}); if (f.length) { sv.disabled = false; return toast(f[0]); } var op = siteParts(dt); p.at = new Date(dt.getTime() + (Date.UTC(+w.slice(0, 4), +w.slice(5, 7) - 1, +w.slice(8, 10), +w.slice(11, 13), +w.slice(14, 16)) - Date.UTC(op.y, op.m - 1, op.d, op.h, op.mi))).toISOString(); D.shut(); draw(); toast(Q.moved.replace('%s', w.replace('T', ' ')), true); }).catch(function (er) { sv.disabled = false; toast(er.message || X.err); }); };
    }
    var isM = function () { return window.matchMedia('(max-width:640px)').matches; }, selDay = null;
    function evOf(a) { var m = /[?&]id=([^&]+)/.exec(a.getAttribute('href') || ''); return m ? X.data.filter(function (x) { return x.id === decodeURIComponent(m[1]); })[0] : null; }
    /* لوحة المفاتيح: اليوم خلية واحدة، والأسهم بين الأيام، وEnter يفتح اليوم */
    var kDay = null, kFocus = false;
    function dayList(k) { return filtered().filter(function (p) { var sp = siteParts(new Date(p.at)); return sp.y + '-' + sp.m + '-' + sp.d === k; }).sort(function (a, b) { return new Date(a.at) - new Date(b.at); }); }
    function cellKeys() {
      if (calV === 'week') return; var cells = $$('#cal-grid [data-day]'); if (!cells.length) return;
      grid.setAttribute('role', 'grid'); grid.setAttribute('aria-labelledby', 'cal-title');
      if (!grid.querySelector('[role=row]')) for (var i = 0; i < cells.length; i += 7) { var r = document.createElement('div'); r.className = 'contents'; r.setAttribute('role', 'row'); cells.slice(i, i + 7).forEach(function (c) { r.appendChild(c); }); grid.appendChild(r); }
      var cnt = {}; filtered().forEach(function (p) { var sp = siteParts(new Date(p.at)), k = sp.y + '-' + sp.m + '-' + sp.d; cnt[k] = (cnt[k] || 0) + 1; });
      if (!kDay || !grid.querySelector('[data-day="' + kDay + '"]')) { var tk = key(siteNow()); kDay = grid.querySelector('.cal-day:not(.cal-out)[data-day="' + tk + '"]') ? tk : grid.querySelector('.cal-day:not(.cal-out)').dataset.day; }
      cells.forEach(function (c) { var p = c.dataset.day.split('-'), d = new Date(+p[0], +p[1] - 1, +p[2]); c.setAttribute('role', 'gridcell'); c.tabIndex = c.dataset.day === kDay ? 0 : -1; c.setAttribute('aria-label', d.toLocaleDateString(lang, { weekday: 'long', day: 'numeric', month: 'long' }) + '. ' + X.q.dayN.replace('%s', cnt[c.dataset.day] || 0)); $$('a, button', c).forEach(function (x) { x.tabIndex = -1; }); });
      if (kFocus) { kFocus = false; var f = grid.querySelector('[data-day="' + kDay + '"]'); if (f) f.focus(); }
    }
    function dayDlg(k) {
      var p = k.split('-'), d0 = new Date(+p[0], +p[1] - 1, +p[2]), list = dayList(k), t0 = siteNow(); t0.setHours(0, 0, 0, 0);
      var D = mkDlg(d0.toLocaleDateString(lang, { weekday: 'long', day: 'numeric', month: 'long' }));
      D.body.innerHTML = '<div class="space-y-2 max-h-[50vh] overflow-y-auto">' + (list.length ? list.map(function (x) { return '<button type="button" data-ev="' + esc(x.id) + '" class="w-full text-start rounded-xl border border-ink-200 p-2.5 hover:bg-ink-50"><span class="block text-xs text-ink-500">' + esc(new Date(x.at).toLocaleTimeString(lang, { hour: 'numeric', minute: '2-digit', timeZone: X.tz })) + ' · ' + esc((X.q.stL || {})[x.st] || '') + '</span><span class="block truncate" dir="auto">' + esc(x.txt || '-') + '</span></button>'; }).join('') : '<p class="text-ink-500">' + esc(X.q.noDay) + '</p>') + '</div>';
      D.foot.querySelector('button').textContent = X.q.close;
      if (d0 >= t0 && X.compose) { var n = document.createElement('a'); n.className = 'btn-primary'; n.href = newAt(d0); n.textContent = X.q.addDay; D.foot.appendChild(n); }
      D.body.addEventListener('click', function (e) { var b = e.target.closest('[data-ev]'); if (!b) return; var x = list.filter(function (y) { return y.id === b.dataset.ev; })[0]; D.shut(); evDlg(x); });
    }
    grid.addEventListener('keydown', function (e) {
      var c = e.target; if (!c.dataset || !c.dataset.day || e.ctrlKey || e.metaKey || e.altKey) return;
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); e.stopPropagation(); if (grid.classList.contains('cal-m')) { selDay = kDay = c.dataset.day; return agenda(); } return dayDlg(c.dataset.day); }
      var rtl = document.documentElement.dir === 'rtl', st = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1, ArrowDown: 7, ArrowUp: -7 }[e.key], p = c.dataset.day.split('-'), d = new Date(+p[0], +p[1] - 1, +p[2]);
      if (st) d.setDate(d.getDate() + st); else if (e.key === 'PageDown' || e.key === 'PageUp') { var dd = d.getDate(), n = e.key === 'PageDown' ? 1 : -1; d.setDate(1); d.setMonth(d.getMonth() + n); d.setDate(Math.min(dd, new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate())); } else return;
      e.preventDefault(); e.stopPropagation(); kDay = key(d); kFocus = true; if (grid.classList.contains('cal-m')) selDay = kDay;
      if (d.getMonth() !== cur.getMonth() || d.getFullYear() !== cur.getFullYear()) { cur = new Date(d.getFullYear(), d.getMonth(), 1); return draw(); }
      if (grid.classList.contains('cal-m')) agenda(); cellKeys();
    });
    function agCard(p) { return '<a href="' + esc(X.edit.replace('__ID__', encodeURIComponent(p.id))) + '" class="cal-ag cal-ev st-' + esc(p.st || 'draft') + '"><span class="flex items-center gap-1.5 text-[11px] text-ink-500"><span class="w-2 h-2 rounded-full ' + (dot[p.st] || 'bg-ink-300') + '"></span><span class="tabular-nums">' + esc(new Date(p.at).toLocaleTimeString(lang, { hour: 'numeric', minute: '2-digit', timeZone: X.tz })) + '</span><span>' + esc((X.q.stL || {})[p.st] || '') + '</span><span class="ms-auto flex">' + (p.pf || []).slice(0, 3).map(function (x) { return X.icons[x] || ''; }).join('') + '</span></span><span class="cal-ag-t" dir="auto">' + esc(p.txt || '-') + '</span></a>'; }
    var mOpen = false;
    function agenda() {
      var ag = $('#cal-agenda'), on = isM() && calV !== 'week'; grid.classList.toggle('cal-m', on);
      var fb = $('#cal-fold'); if (!on) { if (ag) ag.remove(); if (fb) fb.remove(); return; }
      if (!fb) { fb = document.createElement('button'); fb.type = 'button'; fb.id = 'cal-fold'; fb.className = 'cal-fold'; fb.onclick = function () { mOpen = !mOpen; agenda(); }; grid.after(fb); }
      fb.textContent = mOpen ? X.q.mWeek : X.q.mFull; fb.setAttribute('aria-expanded', mOpen); fb.setAttribute('aria-controls', 'cal-grid');
      if (!ag) { ag = document.createElement('div'); ag.id = 'cal-agenda'; ag.className = 'p-3 space-y-2 border-t border-ink-100'; fb.after(ag); }
      var sn = siteNow(); if (!selDay || !grid.querySelector('[data-day="' + selDay + '"]')) selDay = grid.querySelector('[data-day="' + key(sn) + '"]') ? key(sn) : (grid.querySelector('.cal-day:not(.cal-out)') || {}).dataset.day;
      var cs = $$('#cal-grid [data-day]'), row = Math.floor(cs.findIndex(function (c) { return c.dataset.day === selDay; }) / 7);
      cs.forEach(function (c, i) { c.classList.toggle('cal-sel', c.dataset.day === selDay); c.classList.toggle('cal-off', !mOpen && Math.floor(i / 7) !== row); }); // أسبوع اليوم المختار ثم منشوراته، والشهر كاملًا بزر
      var pr = String(selDay).split('-'), d0 = new Date(+pr[0], +pr[1] - 1, +pr[2]), list = dayList(selDay);
      var t0 = siteNow(); t0.setHours(0, 0, 0, 0);
      ag.innerHTML = '<b class="block text-sm text-ink-900">' + esc(d0.toLocaleDateString(lang, { weekday: 'long', day: 'numeric', month: 'long' })) + '</b>' +
        (list.length ? list.map(agCard).join('') : '<p class="text-xs text-ink-500">' + esc(X.q.noDay) + '</p>') +
        (d0 >= t0 && X.compose ? '<a class="btn-ghost w-full justify-center" href="' + esc(newAt(d0)) + '">' + esc(X.q.addDay) + '</a>' : '');
    }
    var calBox = $('#ps-cal');
    calBox.addEventListener('click', function (e) {
      if (e.ctrlKey || e.metaKey || e.shiftKey) return;
      var cell = e.target.closest('#cal-grid [data-day]');
      if (cell && grid.classList.contains('cal-m')) { e.preventDefault(); selDay = kDay = cell.dataset.day; agenda(); return cellKeys(); }
      var a = e.target.closest('.cal-ev, #cal-grid a[href*="post_edit"]'); if (a) { var p = evOf(a); if (p) { e.preventDefault(); evDlg(p); } return; }
      if (cell && (e.target === cell || e.target.parentNode === cell && e.target.tagName === 'DIV' || e.target.parentNode.parentNode === cell && e.target.tagName === 'SPAN')) { var ad = cell.querySelector('.cal-add'); if (ad) location.href = ad.href; }
    });
    grid.addEventListener('click', function (e) { var mo = e.target.closest('[data-more]'); if (!mo) return; var cell = mo.closest('[data-day]'); setTimeout(function () { if (!cell || !cell.isConnected) return; var b = document.createElement('button'); b.type = 'button'; b.className = 'text-[11px] text-brand-700 px-1.5 hover:underline'; b.textContent = X.q.less; b.onclick = function (ev) { ev.stopPropagation(); draw(); }; cell.appendChild(b); }, 0); }, true);
    function failDlg(fails) {
      var D = mkDlg(X.q.failT); D.body.innerHTML = '<div class="space-y-2 max-h-[50vh] overflow-y-auto">' + fails.map(function (f) { var p = X.data.filter(function (x) { return x.id === f[0]; })[0] || {}; return '<div class="rounded-xl border border-red-200 bg-red-50 p-2 text-xs"><p class="truncate text-ink-800" dir="auto">' + esc((p.txt || f[0]).slice(0, 90)) + '</p><p class="text-red-700 mt-1">' + esc(f[1]) + '</p></div>'; }).join('') + '</div>';
      var bc = D.foot.querySelector('button'); bc.textContent = X.q.close; bc.onclick = function () { location.reload(); }; D.dg.addEventListener('close', function () { location.reload(); });
    }
    function busyDlg() {
      var D = mkDlg(X.q.bzT); D.body.innerHTML = '<p class="text-xs text-ink-500">' + esc(X.q.bzHint) + '</p><input type="number" id="bz-n" min="1" max="50" class="input w-full" value="' + (Hq.busyN || 6) + '">';
      var go = document.createElement('button'); go.type = 'button'; go.className = 'btn-primary'; go.textContent = X.q.bzSave; D.foot.appendChild(go);
      go.onclick = function () { var v = Math.max(1, Math.min(50, +D.body.querySelector('#bz-n').value || 6)); Hq.busyN = v; Hq.busySet = 1; try { localStorage.setItem('cal-busyN', v); } catch (e) {} savePref(); D.shut(); draw(); };
    }
    var jm = $('#cal-jm'), jy = $('#cal-jy'), jmp = jm && jy ? jm : null;
    if (jmp) { for (var mi = 0; mi < 12; mi++) { var o1 = document.createElement('option'); o1.value = mi; o1.textContent = new Date(2024, mi, 1).toLocaleDateString(lang, { month: 'long' }); jm.appendChild(o1); }
      var y0 = siteNow().getFullYear(); for (var yy = y0 - 4; yy <= y0 + 2; yy++) { var o2 = document.createElement('option'); o2.value = yy; o2.textContent = yy; jy.appendChild(o2); } }
    if (jmp) jm.onchange = jy.onchange = function () { cur = new Date(+jy.value, +jm.value, 1); if (calV === 'week') { var t = new Date(cur); t.setDate(t.getDate() - ((t.getDay() - start + 7) % 7)); wk = t; } draw(); };
    var _d2 = draw; draw = function () { var ae = document.activeElement; if (ae && ae.dataset && ae.dataset.day && grid.contains(ae)) kFocus = true; _d2(); agenda(); cellKeys(); if (calV === 'week') { var g0 = $('#cal-gaps'); if (g0 && !loading && g0.textContent === X.q.calLoading) g0.textContent = ''; } if (jmp) { var r = calV === 'week' ? wk : cur; jm.value = r.getMonth(); if (!jy.querySelector('option[value="' + r.getFullYear() + '"]')) { var o3 = document.createElement('option'); o3.value = r.getFullYear(); o3.textContent = r.getFullYear(); jy.appendChild(o3); } jy.value = r.getFullYear(); }
      var AN = X.q.accs || {}; $$('#cal-grid:not(.cal-m) a[href*="post_edit"]').forEach(function (a) { var p = evOf(a); if (!p) return; var nm = (p.ac || []).map(function (x) { return AN[x] || ''; }).filter(Boolean).join('، '); if (nm) a.title = nm + '\n' + (p.txt || ''); if (p.img && !a.querySelector('img.cal-th')) { var im = document.createElement('img'); im.className = 'cal-th'; im.loading = 'lazy'; im.alt = ''; im.referrerPolicy = 'no-referrer'; im.src = p.img; a.insertBefore(im, a.firstChild); } }); }; window.__cal = draw;
    window.addEventListener('resize', function () { if (grid.classList.contains('cal-m') !== (isM() && calV !== 'week')) agenda(); });
    draw();
  }

  /* ---------- اختصارات ---------- */
  function help() {
    var d = document.createElement('dialog'); d.className = 'w-[min(440px,94vw)] p-0 rounded-2xl border border-ink-200 bg-white shadow-2xl backdrop:bg-ink-900/40';
    d.innerHTML = '<div class="flex items-center px-5 h-12 border-b border-ink-200"><b class="flex-1 text-sm text-ink-900"></b><button type="button" class="x p-1.5 rounded-lg text-ink-400 hover:bg-ink-100" aria-label="' + esc(X.q.close) + '">✕</button></div><div class="p-4 grid gap-1.5 text-sm"></div>';
    d.querySelector('b').textContent = X.keysTitle;
    X.keys.forEach(function (k) { var r = document.createElement('div'); r.className = 'flex items-center justify-between gap-3 rounded-lg px-2 py-1.5 hover:bg-ink-50'; r.innerHTML = '<span class="text-ink-700"></span><span class="flex gap-1">' + k[0].split(' ').map(function (x) { return '<kbd class="min-w-[1.6rem] text-center rounded-md border border-ink-300 border-b-2 bg-ink-50 px-1.5 py-0.5 text-[11px] font-mono text-ink-700">' + esc(x) + '</kbd>'; }).join('') + '</span>'; r.querySelector('span').textContent = k[1]; d.querySelector('.grid').appendChild(r); });
    d.querySelector('.x').onclick = function () { d.close(); }; d.addEventListener('close', function () { d.remove(); }); document.body.appendChild(d); d.showModal();
  }
  var hb = $('#ps-help'); if (hb) hb.onclick = help;
  var pg = $('#ps-purge'); if (pg) pg.onclick = function () {
    var P = (X.purge || {}); var mm = $('#ps-more'); if (mm && mm.hidePopover) { try { mm.hidePopover(); } catch (e) {} }
    var dg = document.createElement('dialog'); dg.className = 'ps-purge-dlg rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl p-5'; dg.setAttribute('aria-label', P.ok);
    var pq = document.createElement('p'); pq.className = 'text-sm leading-relaxed mb-3'; pq.textContent = P.q; var inp = document.createElement('input'); inp.className = 'input !mt-0 w-full'; inp.setAttribute('aria-label', P.word);
    var row = document.createElement('div'); row.className = 'flex justify-end gap-2 mt-4'; var bc = document.createElement('button'); bc.type = 'button'; bc.className = 'btn-ghost'; bc.textContent = P.cancel; var bo = document.createElement('button'); bo.type = 'button'; bo.className = 'btn-danger-ghost'; bo.textContent = P.ok;
    row.appendChild(bc); row.appendChild(bo); dg.appendChild(pq); dg.appendChild(inp); dg.appendChild(row); document.body.appendChild(dg);
    var shut = function () { try { dg.close(); } catch (e) {} dg.remove(); }; bc.onclick = shut; dg.addEventListener('cancel', function (e) { e.preventDefault(); shut(); });
    var tryGo = function () { if (inp.value.trim() !== P.word) { toast(P.bad); inp.focus(); return; } shut(); go(); }; bo.onclick = tryGo; inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') tryGo(); });
    dg.showModal(); inp.focus();
    function go() {
      var total = 0, busy = 0, stop = false, fails = {}, locked = 0, pg = 1, lkb = 0;
      var w = document.createElement('dialog'); w.className = dg.className; w.setAttribute('aria-label', P.ok); w.innerHTML = '<p class="text-sm mb-3" role="status"></p><div class="hidden space-y-1 overflow-y-auto text-xs text-red-700" style="max-height:40vh"></div><div class="flex justify-end mt-4"><button type="button" class="btn-ghost"></button></div>';
      var msg = w.children[0], lst = w.children[1], btn = w.querySelector('button'); btn.textContent = P.stop; btn.onclick = function () { stop = true; btn.disabled = true; }; w.addEventListener('cancel', function (e) { e.preventDefault(); stop = true; });
      var say = function (m) { msg.textContent = m; }; say(P.run.replace('%s', 0)); document.body.appendChild(w); w.showModal();
      var wait = function (ms) { return new Promise(function (r) { setTimeout(r, ms); }); };
      function step() {
        if (stop) return Promise.resolve('stop');
        var fd = new FormData(); fd.append('action', 'purge_scheduled'); fd.append('pg', pg); Object.keys(fails).forEach(function (i) { fd.append('skip[]', i); });
        return fetch(location.pathname + '?p=posts', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) { return r.json(); }).then(function (j) {
          if (!j || (!j.ok && !j.ratelimited)) throw new Error((j && j.error) || X.err);
          total += j.deleted || 0; locked = lkb + (j.locked || 0); if (j.ok && j.pg) { pg = j.pg; lkb += j.lk || 0; } for (var i in (j.failed || {})) fails[i] = j.failed[i];
          say(P.run.replace('%s', total));
          if (j.ratelimited) { busy = j.deleted ? 1 : busy + 1; if (busy >= 8) return 'busy'; say(P.rl); return wait(Math.min(30000, 4000 * busy)).then(step); } // سقف للمحاولات: لا انتظار بلا نهاية
          busy = 0; return j.more ? wait(350).then(step) : 'done';
        });
      }
      step().catch(function (er) { return { e: (er && er.message) || X.err }; }).then(function (why) {
        var f = Object.keys(fails), out = why === 'stop' ? P.stopped.replace('%s', total) : why === 'busy' ? P.busy.replace('%s', total) : why && why.e ? why.e + ' ' + P.stopped.replace('%s', total) : total ? fm(P.done, total) : P.none;
        if (f.length) out += ' ' + P.failN.replace('%s', f.length); if (locked) out += ' ' + P.lockN.replace('%s', locked); say(out);
        f.slice(0, 50).forEach(function (i) { var d = document.createElement('p'); d.textContent = String(((X.posts || {})[i] || {}).txt || i).slice(0, 60) + ': ' + fails[i]; lst.appendChild(d); }); lst.classList.toggle('hidden', !f.length);
        var end = function () { location.href = X.url + '&status=scheduled'; }; btn.disabled = false; btn.textContent = P.close; btn.onclick = end;
        if (why === 'done' && !f.length && !locked) setTimeout(end, 1200);
      });
    }
  };
  document.addEventListener('keydown', function (e) {
    if (/INPUT|TEXTAREA|SELECT/.test(e.target.tagName) || e.ctrlKey || e.metaKey || e.altKey || modalOpen()) return;
    if (e.key === 'n') { if (X.compose) location.href = X.compose; }
    else if (e.key === '/' && q) { e.preventDefault(); q.focus(); }
    else if (e.key === 'v') { var o = $$('#ps-view a').filter(function (a) { return !a.classList.contains('bg-white'); })[0]; if (o) o.click(); }
    else if (e.key === '?') { e.preventDefault(); help(); }
  });

  /* كروت / مضغوط (بيتفتكر) */
  (function () {
    var g = document.getElementById('ps-grid'); if (!g) return;
    var K = 'ps-dens', d = window.matchMedia('(max-width:640px)').matches ? 'rows' : 'cards'; try { d = localStorage.getItem(K) || d; } catch (e) {}
    function apply() {
      var rows = d === 'rows';
      g.className = rows ? 'flex flex-col gap-2' : 'grid sm:grid-cols-2 xl:grid-cols-3 gap-4';
      g.querySelectorAll('.ps-media').forEach(function (m) { m.classList.toggle('hidden', rows); });
      g.querySelectorAll('.ps-txt').forEach(function (t) { t.classList.toggle('line-clamp-4', !rows); t.classList.toggle('line-clamp-2', rows); });
      g.querySelectorAll('.ps-card > .p-4').forEach(function (c) { c.classList.toggle('!py-3', rows); });
      document.querySelectorAll('.ps-dens').forEach(function (b) { var on = b.dataset.dens === d; b.classList.toggle('bg-white', on); b.classList.toggle('shadow-sm', on); b.classList.toggle('text-ink-900', on); b.classList.toggle('text-ink-500', !on); b.setAttribute('aria-pressed', on); });
    }
    document.querySelectorAll('.ps-dens').forEach(function (b) { b.addEventListener('click', function () { d = b.dataset.dens; try { localStorage.setItem(K, d); } catch (e) {} apply(); }); });
    window.__psDens = apply;
    apply();
  })();

  /* ---------- عرض سريع + إجراءات (ميعاد جديد، إعادة محاولة، نسخة، تأجيل جماعي) ---------- */
  (function () {
    var P = X.posts || {}, Q = X.q || {}, dr = $('#ps-dr'); if (!dr) return;
    var body = $('#ps-dr-body'), acts = $('#ps-dr-acts'), cur = null, last = null;
    function esc(t) { return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function local(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); }
    function quick(op, ids0, extra) { return psChunk(ids0, function (ids, off) {
      var fd = new FormData(); fd.append('action', 'quick'); fd.append('op', op); fd.append('off', off || 0); ids.forEach(function (i) { fd.append('ids[]', i); });
      Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k]); });
      return fetch(location.pathname + '?p=posts', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) { return r.json(); }).then(function (d) { if (d.error) throw new Error(d.error); return psWarn(d); }); });
    }
    function report(d, okMsg) {
      var f = Object.values(d.failed || {}), n = (d.ok || []).length;
      if (f.length && !n) toast(f[0]); else if (f.length) toast(Q.some.replace('%s', n).replace('%s', f.length) + ' - ' + f[0]); else toast(fm(okMsg, n), true);
      var kp = (d.kept || []).length; if (kp) toast(X.keptT.replace('%s', kp));
      if (n) { toast(Q.reload, true); setTimeout(function () { location.reload(); }, warnN ? 5000 : f.length || kp ? 3500 : 900); }
    }
    // التاجات بتتحدث في الصفحة من غير تحميل
    function setTags(map) {
      Object.keys(map).forEach(function (id) {
        var tags = map[id] || []; if (P[id]) P[id].tags = tags;
        var c = $('.ps-card[data-id="' + CSS.escape(id) + '"]'); if (!c) return;
        c.dataset.tags = tags.join('|'); var box = $('.ps-tags', c);
        if (box) { box.classList.toggle('hidden', !tags.length); box.innerHTML = tags.map(function (t) { return '<span class="rounded-full bg-violet-50 text-violet-700 border border-violet-200 text-[10px] px-2 py-0.5">#' + esc(t) + '</span>'; }).join(''); }
      });
    }
    function notesHtml(list) {
      return (list || []).map(function (n) { var at = n.at ? new Date(n.at.replace(' ', 'T') + 'Z') : null; /* القاعدة تحفظ UTC */ return '<div class="rounded-lg bg-white border border-amber-100 px-2.5 py-1.5"><div class="text-sm text-ink-800 whitespace-pre-wrap break-words" dir="auto">' + window.mentionHtml(n.b, Q.ppl || []) + '</div><div class="text-[10px] text-ink-400 mt-0.5">' + esc(n.by || '-') + (at && !isNaN(at) ? ' · ' + esc(at.toLocaleString(lang, { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', timeZone: X.tz })) : '') + '</div></div>'; }).join('');
    }
    if (Q.openP && P[Q.openP]) { setTimeout(function () { open(Q.openP); }, 0); try { var ou = new URL(location.href); ou.searchParams.delete('open'); history.replaceState(null, '', ou); } catch (e) {} } // من إشعار
    function visibleIds() { return $$('.ps-card').filter(function (c) { return c.style.display !== 'none'; }).map(function (c) { return c.dataset.id; }); }
    function open(id) {
      var d = P[id]; if (!d) return false;
      cur = id; if (dr.classList.contains('hidden')) last = document.activeElement; // عنصر العودة هو ما فُتحت منه اللوحة، لا زر التنقل
      var when = d.at ? new Date(d.at) : null;
      var media = (d.media || []).map(function (m) { return m.t === 'video' ? '<video src="' + esc(m.u) + '" controls class="w-full rounded-xl bg-black max-h-72"></video>' : m.t === 'document' ? '' : '<img src="' + esc(m.u) + '" alt="" class="w-full rounded-xl object-cover max-h-72 bg-ink-100" referrerpolicy="no-referrer">'; }).join('');
      var pls = (d.pl || []).map(function (p) {
        var stc = p.st === 'published' ? 'bg-lime-100 text-lime-800' : p.st === 'failed' ? 'bg-red-100 text-red-700' : 'bg-ink-100 text-ink-600';
        return '<div class="rounded-xl border border-ink-200 p-3"><div class="flex items-center gap-2"><span class="shrink-0">' + (X.icons[p.pf] || '') + '</span><span class="text-sm font-medium text-ink-900">' + esc((X.plab || {})[p.pf] || p.pf) + '</span><span class="text-xs text-ink-500 truncate">' + esc(p.acc) + '</span>' +
          '<span class="ms-auto text-[10px] rounded-md px-1.5 py-0.5 ' + stc + '">' + esc((Q.st || {})[p.st] || p.st || '-') + '</span></div>' +
          (p.err ? '<div class="text-xs text-red-700 mt-2 break-words"><b>' + esc(Q.reason) + ':</b> ' + esc(p.err) + (p.hint ? '<div class="mt-1 text-emerald-800">' + uic('bulb', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(p.hint) + '</div>' : '') + '</div>' : '') +
          (p.url ? '<a class="link text-xs mt-1.5 inline-block" href="' + esc(p.url) + '" target="_blank" rel="noopener">' + esc(Q.open) + ' ' + uic('share', 'w-4 h-4 inline-block align-[-3px]') + '</a>' : '') + '</div>';
      }).join('');
      var canRes = X.canDel && !d.pend && d.own && (d.st === 'scheduled' || d.st === 'draft'), cust = (d.pl || []).filter(function (p) { return p.cc; });
      body.innerHTML = '<div class="flex flex-wrap items-center gap-2 text-xs"><span class="rounded-md px-1.5 py-0.5 bg-ink-100 text-ink-700 font-medium">' + esc(d.stl) + '</span>' + (when ? '<span class="text-ink-600" dir="auto">' + esc(when.toLocaleString(document.documentElement.lang || undefined, { weekday: 'long', day: 'numeric', month: 'long', hour: 'numeric', minute: '2-digit', timeZone: X.tz })) + '</span>' : '') + '</div>' + (d.pend ? '<p class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl p-3">' + esc(X.pendL) + '</p>' : '') +
        '<div class="text-sm text-ink-900 whitespace-pre-wrap break-words leading-relaxed" dir="auto">' + (d.txt ? esc(d.txt).replace(/(#[\p{L}\p{N}_]+)/gu, '<span class="text-brand-700">$1</span>') : '<span class="text-ink-400 italic">-</span>') + '</div>' +
        (media ? '<div class="space-y-2">' + media + '</div>' : '') +
        (canRes ? '<details class="rounded-xl border border-ink-200 p-3"><summary class="cursor-pointer text-xs font-semibold text-ink-800">' + uic('pencil', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(Q.editT) + '</summary><textarea id="ps-dr-txt" data-ai="improve,shorten,hashtags,cta,translate_en,translate_ar" rows="6" maxlength="10000" class="input mt-2 text-sm" dir="auto">' + esc(d.txt) + '</textarea>' + (cust.length ? '<div class="mt-2 text-xs text-amber-800 bg-amber-50 rounded-lg p-2"><p>' + esc(X.custL) + '</p>' + cust.map(function (p) { return '<p class="mt-1 text-ink-700" dir="auto"><b>' + esc(((X.plab || {})[p.pf] || p.pf) + (p.acc ? ' · ' + p.acc : '')) + ':</b> ' + esc(p.cc.slice(0, 160)) + (p.cc.length > 160 ? '…' : '') + '</p>'; }).join('') + '<label class="flex items-center gap-2 mt-2"><input type="checkbox" id="ps-dr-cust"> ' + esc(X.custC) + '</label></div>' : '') + '<div class="flex justify-end mt-2"><button type="button" id="ps-dr-tsave" class="btn-primary !text-xs">' + esc(Q.save) + '</button></div></details>' : '') +
        (canRes ? '<div class="rounded-xl border border-brand-200 bg-brand-50/50 p-3"><div class="text-xs font-semibold text-ink-800 mb-2">' + uic('calendar', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(Q.resched) + '</div><div class="flex gap-2"><input type="datetime-local" data-dp-now id="ps-dr-when" class="input !mt-0 !h-9 text-sm flex-1" dir="ltr" value="' + (d.sched ? (window.__siteDT ? window.__siteDT(new Date(d.sched)) : local(new Date(d.sched))) : '') + '"><button type="button" id="ps-dr-save" class="btn-primary !text-xs">' + esc(Q.save) + '</button></div></div>' : '') +
        (X.canDup && !d.pend && d.own ? '<div class="rounded-xl border border-lime-200 bg-lime-50/40 p-3"><div class="text-xs font-semibold text-ink-800 mb-2">' + uic('refresh', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(d.st === 'published' || d.st === 'partial' ? Q.repost : Q.copyL) + '</div><div class="flex gap-2"><input type="datetime-local" data-dp-now id="ps-dr-rp" class="input !mt-0 !h-9 text-sm flex-1" dir="ltr"><button type="button" id="ps-dr-rpgo" class="btn-ghost !text-xs">' + esc(Q.rpGo || Q.repost) + '</button></div></div>' : '') +
        (Q.canEg && d.own && d.st === 'published' ? '<div class="rounded-xl border border-emerald-200 bg-emerald-50/40 p-3"><div class="text-xs font-semibold text-ink-800 mb-2">' + esc(Q.egT) + '</div><div class="flex items-center gap-2 text-xs"><span>' + esc(Q.egEvery) + '</span><input type="number" min="7" max="365" id="ps-dr-eg" class="input !mt-0 !h-9 !w-20 text-sm" value="' + (d.eg || 30) + '"><button type="button" id="ps-dr-egon" class="btn-ghost !text-xs">' + esc(d.eg ? Q.egSaved.replace(' ✓', '') + ' ✓' : Q.egOn2) + '</button>' + (d.eg ? '<button type="button" id="ps-dr-egoff" class="btn-ghost !text-xs text-red-600">' + esc(Q.egOff) + '</button>' : '') + '</div></div>' : '') +
        (Q.canNote ? '<div class="rounded-xl border border-amber-200 bg-amber-50/40 p-3"><div class="text-xs font-semibold text-ink-800 mb-2">' + esc(Q.notesL) + '</div><div id="ps-dr-notes" class="space-y-1.5 mb-2">' + notesHtml(d.notes) + '</div><div class="flex gap-2"><input id="ps-dr-note" maxlength="1000" class="input !mt-0 !h-9 text-sm flex-1" dir="auto" placeholder="' + esc(Q.notePh) + '"><button type="button" id="ps-dr-ngo" class="btn-ghost !text-xs">' + esc(Q.noteAdd) + '</button></div></div>' : '') +
        '<details class="rounded-xl border border-ink-200 p-3" id="ps-vr"><summary class="cursor-pointer text-xs font-semibold text-ink-800">' + uic('clock', 'w-4 h-4 inline-block align-[-3px]') + ' ' + esc(Q.vT) + '</summary><div id="ps-vr-l" class="space-y-2 mt-2 text-xs text-ink-600"></div></details>' +
        (Q.canNote ? '<details class="rounded-xl border border-ink-200 p-3" id="ps-pv"><summary class="cursor-pointer text-xs font-semibold text-ink-800">' + uic('share', 'w-4 h-4 inline-block align-[-3px]') + ' ' + esc(Q.pvT) + '</summary><p class="text-xs text-ink-600 my-2">' + esc(Q.pvH) + '</p><div class="flex gap-2 items-center"><label class="text-xs text-ink-600" for="ps-pv-d">' + esc(Q.pvD) + '</label><select id="ps-pv-d" class="input !mt-0 !h-9 !w-auto text-sm">' + Object.keys(Q.pvDs).map(function (k) { return '<option value="' + k + '"' + (k === '7' ? ' selected' : '') + '>' + esc(Q.pvDs[k]) + '</option>'; }).join('') + '</select><button type="button" id="ps-pv-go" class="btn-ghost !text-xs">' + esc(Q.pvGo) + '</button></div><p id="ps-pv-x" class="text-xs text-ink-600 mt-1" hidden>' + esc(Q.pvExt) + '</p><div id="ps-pv-new"></div><ul id="ps-pv-l" class="space-y-1 mt-2"></ul></details>' : '') +
        (Q.canTag ? '<div class="rounded-xl border border-violet-200 bg-violet-50/40 p-3"><div class="text-xs font-semibold text-ink-800 mb-2">' + esc(Q.tagsL) + '</div><div class="flex gap-2"><input id="ps-dr-tags" class="input !mt-0 !h-9 text-sm flex-1" list="ps-taglist" placeholder="' + esc(Q.tagsPh) + '" value="' + esc((d.tags || []).join('، ')) + '"><button type="button" id="ps-dr-tsv" class="btn-ghost !text-xs">' + esc(Q.save) + '</button></div></div>' : '') +
        (d.m ? '<div class="rounded-xl border border-ink-200 p-3"><div class="text-xs font-semibold text-ink-500 mb-2">' + uic('trend_up', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(Q.perf) + '</div><div class="grid grid-cols-4 gap-2 text-center">' +
          [[Q.mImp, d.m.imp], [Q.mLikes, d.m.likes], [Q.mCom, d.m.comments], [Q.mSh, d.m.shares]].map(function (x) { return '<div><div class="text-lg font-bold text-ink-900 tabular-nums">' + Number(x[1] || 0).toLocaleString('en-US') + '</div><div class="text-[10px] text-ink-500">' + esc(x[0]) + '</div></div>'; }).join('') +
          '</div>' + (d.m.rate !== null && d.m.rate !== undefined ? '<div class="text-xs text-ink-600 mt-2 text-center">' + esc(Q.mRate) + ': <b>' + d.m.rate + '%</b></div>' : '') + '</div>' : '') +
        (pls ? '<div class="space-y-2"><div class="text-xs font-semibold text-ink-500">' + esc(Q.pfL) + '</div>' + pls + '</div>' : '');
      acts.innerHTML = '<a class="btn-primary !text-xs" href="' + esc(X.edit.replace('__ID__', encodeURIComponent(id))) + '">' + uic('pencil', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(Q.edit) + '</a>' +
        ((d.st === 'failed' || d.st === 'partial') && X.canDel && d.own ? '<button type="button" data-a="retry" class="btn-ghost !text-xs text-red-700">' + uic('refresh', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(Q.retry) + '</button>' : '') +
        (X.canDup && d.own ? '<button type="button" data-a="dup" class="btn-ghost !text-xs">⧉ ' + esc(Q.dup) + '</button>' : '') +
        (X.canDel && d.own && !d.pend && d.st !== 'publishing' ? '<button type="button" data-a="del" class="btn-ghost !text-xs text-red-600 ms-auto">' + uic('trash', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(Q.del) + '</button>' : '');
      dr.classList.remove('hidden'); dr.setAttribute('aria-hidden', 'false'); document.body.style.overflow = 'hidden';
      var ids = visibleIds(), i = ids.indexOf(id); $('#ps-dr-prev').disabled = i <= 0; $('#ps-dr-next').disabled = i < 0 || i >= ids.length - 1;
      var rpIn = $('#ps-dr-rp'); if (rpIn) { var dd = new Date(); dd.setDate(dd.getDate() + 7); dd.setMinutes(0, 0, 0); rpIn.value = window.__siteDT ? window.__siteDT(dd) : ''; }
      var rpGo = $('#ps-dr-rpgo'); if (rpGo) rpGo.onclick = function () { var v = rpIn.value; if (!v) return toast(Q.pickT); rpGo.disabled = true; quick('repost', [id], { when: v, gap: 0 }).then(function (r) { rpGo.disabled = false; report(r, Q.reposted); }).catch(function (er) { rpGo.disabled = false; toast(er.message || X.err); }); };
      function egSet(n) { var fd = new FormData(); fd.append('action', 'evergreen'); fd.append('id', id); fd.append('every', n); return fetch(location.pathname + '?p=posts', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) { return r.json(); }); }
      var egOn = $('#ps-dr-egon'); if (egOn) egOn.onclick = function () { var n = Math.min(365, Math.floor(+$('#ps-dr-eg').value) || 0); if (n < 7) { toast(Q.egMin); return $('#ps-dr-eg').focus(); } egOn.disabled = true; egSet(n).then(function (r) { egOn.disabled = false; if (r.ok) { d.eg = r.every; if (cur === id) open(id); toast(Q.egSaved, true); } else toast(r.error || X.err); }).catch(function () { egOn.disabled = false; toast(X.err); }); };
      var egOff = $('#ps-dr-egoff'); if (egOff) egOff.onclick = function () { egSet(0).then(function (r) { if (r.ok) { d.eg = 0; if (cur === id) open(id); toast(Q.egSaved, true); } else toast(r.error || X.err); }).catch(function () { toast(X.err); }); };
      var nGo = $('#ps-dr-ngo'); if (nGo) nGo.onclick = function () {
        var inp = $('#ps-dr-note'), v = inp.value.trim(); if (!v) return inp.focus(); nGo.disabled = true;
        quick('note', [id], { body: v }).then(function (r) {
          nGo.disabled = false; inp.value = ''; if (r.nm) toast(Q.nmT, true); if (P[id]) P[id].notes = r.notes || []; $('#ps-dr-notes').innerHTML = notesHtml(r.notes);
          var c = $('.ps-card[data-id="' + CSS.escape(id) + '"] .ps-nc'); if (c) { c.classList.toggle('hidden', !(r.notes || []).length); $('b', c).textContent = (r.notes || []).length; }
        }).catch(function (er) { nGo.disabled = false; toast(er.message || X.err); });
      };
      var nIn = $('#ps-dr-note'); if (nIn) window.mentionBox(nIn, Q.ppl || [], function () { nGo.click(); });
      var vr = $('#ps-vr'), vL = []; vr.addEventListener('toggle', function () { if (!vr.open || vr.dataset.on) return; vr.dataset.on = 1; quick('vers', [id]).then(function (r) { if (cur !== id) return; vL = r.vers || []; var can = !!$('#ps-dr-txt');
          $('#ps-vr-l').innerHTML = vL.length ? vL.map(function (v, i) { return '<div class="rounded-lg border border-ink-200 p-2"><div class="flex items-center gap-2 mb-1"><span class="flex-1">' + esc(Q.vBy).replace('%s', function () { return '<bdi>' + esc(v.by) + '</bdi>'; }) + ' · <bdi>' + esc(v.at) + '</bdi></span>' + (can && v.x ? '<button type="button" class="link" data-vb="' + i + '">' + esc(Q.vBack) + '</button>' : '') + '</div><p dir="auto" class="text-ink-900 whitespace-pre-wrap break-words max-h-40 overflow-y-auto">' + esc(v.x) + '</p>' + v.c.map(function (c) { return '<p dir="auto" class="mt-1 whitespace-pre-wrap break-words"><b>' + esc(c[0]) + ':</b> ' + esc(c[1]) + '</p>'; }).join('') + '</div>'; }).join('') : esc(Q.vNone); }).catch(function (er) { delete vr.dataset.on; toast(er.message || X.err); }); });
      vr.addEventListener('click', function (e) { var b = e.target.closest('[data-vb]'); if (!b) return; var t = $('#ps-dr-txt'); t.value = vL[+b.dataset.vb].x; t.closest('details').open = true; t.dispatchEvent(new Event('input', { bubbles: true })); t.scrollIntoView({ block: 'center' }); t.focus(); toast(Q.vPut, true); });
      var pv = $('#ps-pv'); if (pv) { var pvL = function (l) { $('#ps-pv-l').innerHTML = (l || []).map(function (x) { return '<li class="flex items-center gap-2 text-xs text-ink-600"><span class="flex-1 min-w-0"><bdi>' + esc(x.by) + '</bdi> · ' + esc(Q.pvAt.replace('%s', '\u2068' + x.at + '\u2069')) + ' · ' + esc(Q.pvExp.replace('%s', '\u2068' + x.exp + '\u2069')) + ' · ' + esc(Q.pvN.replace('%s', x.n)) + (x.old ? '<b class="block text-amber-800">' + esc(Q.pvOld) + '</b>' : '') + '</span>' + (x.old && x.rv ? '<button type="button" class="link" data-pvu="' + x.id + '">' + esc(Q.pvUp) + '</button>' : '') + (x.rv ? '<button type="button" class="link text-red-600" data-pvx="' + x.id + '">' + esc(Q.pvRv) + '</button>' : '') + '</li>'; }).join(''); };
        var pvE = function (er) { toast(er.message || X.err); };
        pv.addEventListener('toggle', function () { if (pv.open && !pv.dataset.on) { pv.dataset.on = 1; quick('plinks', [id]).then(function (r) { if (cur === id) { pvL(r.links); $('#ps-pv-x').hidden = !r.ext; } }).catch(function (er) { delete pv.dataset.on; pvE(er); }); } });
        $('#ps-pv-go').onclick = function () { var b = this; b.disabled = true; quick('plink', [id], { days: $('#ps-pv-d').value }).then(function (r) { b.disabled = false; if (cur !== id) return; pvL(r.links); $('#ps-pv-new').innerHTML = '<div class="flex gap-2 mt-2"><input readonly dir="ltr" class="input !mt-0 !h-9 text-xs flex-1" value="' + esc(r.url) + '" aria-label="' + esc(Q.pvT) + '"><button type="button" class="btn-primary !text-xs">' + esc(Q.pvCopy) + '</button></div><p class="text-xs text-amber-800 mt-1">' + esc(Q.pvOnce) + '</p>'; var i = $('#ps-pv-new input'); i.select(); $('#ps-pv-new button').onclick = function () { i.select(); (navigator.clipboard ? navigator.clipboard.writeText(r.url) : Promise.reject()).then(function () { toast(Q.pvCopied, true); }).catch(function () { try { document.execCommand('copy'); toast(Q.pvCopied, true); } catch (e) {} }); }; }).catch(function (er) { b.disabled = false; pvE(er); }); };
        $('#ps-pv-l').addEventListener('click', function (e) { var up = e.target.closest('[data-pvu]'); if (up) { up.disabled = true; return void quick('plink_up', [id], { lid: up.dataset.pvu }).then(function (r) { if (cur === id) pvL(r.links); toast(Q.pvUpd, true); }).catch(function (er) { up.disabled = false; pvE(er); }); } var b = e.target.closest('[data-pvx]'); if (!b) return; fxAsk(Q.pvRvQ, { danger: true, ok: Q.pvRv }).then(function (ok) { if (!ok) return; b.disabled = true; quick('plink_del', [id], { lid: b.dataset.pvx }).then(function (r) { if (cur === id) { pvL(r.links); $('#ps-pv-new').innerHTML = ''; } }).catch(function (er) { b.disabled = false; pvE(er); }); }); }); }
      var tg = $('#ps-dr-tsv'); if (tg) tg.onclick = function () { tg.disabled = true; quick('tags', [id], { tags: $('#ps-dr-tags').value }).then(function (r) { tg.disabled = false; setTags(r.tags || {}); var tf = Object.values(r.failed || {}); if (tf.length) toast(tf[0]); else toast(Q.tagSaved, true); }).catch(function (er) { tg.disabled = false; toast(er.message || X.err); }); };
      var ts = $('#ps-dr-tsave'); if (ts) ts.onclick = function () { var v = $('#ps-dr-txt').value.trim(); if (!v) return; ts.disabled = true; quick('text', [id], { content: v, cust: ($('#ps-dr-cust') || {}).checked ? 1 : '' }).then(function (r) { ts.disabled = false; report(r, Q.done); }).catch(function (er) { ts.disabled = false; toast(er.message || X.err); }); };
      var sv = $('#ps-dr-save'); if (sv) sv.onclick = function () { var v = $('#ps-dr-when').value; if (!v) return; sv.disabled = true; quick('resched', [id], { when: v }).then(function (r) { sv.disabled = false; report(r, Q.done); }).catch(function (er) { sv.disabled = false; toast(er.message || X.err); }); };
      $('[data-close].btn-ghost', dr).focus();
      return true;
    }
    function close() { dr.classList.add('hidden'); dr.setAttribute('aria-hidden', 'true'); document.body.style.overflow = ''; if (last && last.isConnected) last.focus(); }
    $$('[data-close]', dr).forEach(function (x) { x.addEventListener('click', close); });
    document.addEventListener('keydown', function (e) { if (dr.classList.contains('hidden') || document.querySelector('dialog[open]')) return; if (e.key === 'Escape') return close(); if (e.key === 'Tab') trap(e, dr); });
    // التركيز يبقى داخل النافذة المفتوحة
    function trap(e, box) { var f = $$('a[href], button, input, select, textarea, summary, video[controls]', box).filter(function (x) { return !x.disabled && x.offsetParent !== null; }); if (!f.length) return; var a = document.activeElement, i = f.indexOf(a); if (e.shiftKey ? i <= 0 : i === f.length - 1 || i < 0) { e.preventDefault(); f[e.shiftKey ? f.length - 1 : 0].focus(); } }
    function step(k) { var ids = visibleIds(), i = ids.indexOf(cur) + k; if (i >= 0 && i < ids.length) open(ids[i]); }
    $('#ps-dr-prev').onclick = function () { step(-1); }; $('#ps-dr-next').onclick = function () { step(1); };
    document.addEventListener('click', function (e) {
      var o = e.target.closest('.ps-open'); if (o && !e.ctrlKey && !e.metaKey && !e.shiftKey && e.button === 0) { if (open(o.dataset.open)) e.preventDefault(); return; }
      var r = e.target.closest('.ps-retry'); if (r) { ask(fm(Q.retryQ, 1, 1), false).then(function (ok) { if (!ok) return; r.disabled = true; quick('retry', [r.closest('.ps-card').dataset.id]).then(function (d) { if (!(d.ok || []).length) r.disabled = false; report(d, Q.retried); }).catch(function (er) { r.disabled = false; toast(er.message || X.err); }); }); return; }
      var a = e.target.closest('#ps-dr-acts [data-a]'); if (!a) return;
      if (a.dataset.a === 'retry') { var c1 = cur; ask(fm(Q.retryQ, 1, 1), false).then(function (ok) { if (!ok) return; a.disabled = true; quick('retry', [c1]).then(function (d) { a.disabled = false; report(d, Q.retried); }).catch(function (er) { a.disabled = false; toast(er.message || X.err); }); }); }
      else if (a.dataset.a === 'dup') { a.disabled = true; quick('dup', [cur]).then(function (d) { a.disabled = false; report(d, Q.duped); }).catch(function (er) { a.disabled = false; toast(er.message || X.err); }); }
      else if (a.dataset.a === 'del') { var c0 = cur; ask(X.del).then(function (ok) { if (ok) { del([c0]); close(); } }); }
    });
    var cb = $('#ps-csv'); if (cb) cb.onclick = function () {
      var q = function (v) { v = String(v == null ? '' : v); if (/^[=+\-@\t\r]/.test(v)) v = "'" + v; /* لا تُنفَّذ صيغة عند فتحه في Excel */ return /[",\n\r]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
      var rows = [Q.csvH].concat(visibleIds().map(function (id) { var d = P[id] || {}; return [id, d.stl || d.st, d.at ? siteDT(new Date(d.at)).replace('T', ' ') : '', (d.pl || []).map(function (x) { return x.pf; }).join('|'), d.txt, (d.pl || []).map(function (x) { return x.url; }).filter(Boolean).join(' '), (d.pl || []).map(function (x) { return x.err; }).filter(Boolean).join(' | '), d.m ? d.m.imp : '', d.m ? d.m.likes : '', d.m ? d.m.comments : '', d.m ? d.m.shares : '', d.m && d.m.rate !== null ? d.m.rate : '']; }));
      var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['\uFEFF' + rows.map(function (r) { return r.map(q).join(','); }).join('\r\n')], { type: 'text/csv' })); a.download = 'posts-' + new Date().toISOString().slice(0, 10) + '.csv'; a.click();
    };
    var srt = $('#ps-sort'), pg = $('#ps-grid');
    if (srt && pg) {
      var orig = Array.prototype.slice.call(pg.children);
      var doSort = function () {
        var v = srt.value; try { localStorage.setItem('ps-sort', v); } catch (e) {}
        if (!v) { var extra = Array.prototype.slice.call(pg.children).filter(function (el) { return orig.indexOf(el) < 0; }); orig.forEach(function (el) { pg.appendChild(el); }); extra.forEach(function (el) { pg.appendChild(el); }); }
        else {
          var cards = $$('.ps-card', pg).sort(function (a, b) {
            var num = function (k) { return (+b.dataset[k]) - (+a.dataset[k]); };
            if (['eng', 'rate', 'imp', 'likes', 'cm'].indexOf(v) > -1) return num(v) || 0;
            var ta = new Date(a.dataset.t).getTime() || 0, tb = new Date(b.dataset.t).getTime() || 0;
            if (v === 'st') { var R = { failed: 0, partial: 0, scheduled: 1, draft: 2, published: 3 }, ra = R[a.dataset.st], rb = R[b.dataset.st]; ra = ra == null ? 4 : ra; rb = rb == null ? 4 : rb; return (ra - rb) || (tb - ta); }
            if (v === 'plat') return String(a.dataset.pf || '').localeCompare(String(b.dataset.pf || '')) || (tb - ta);
            // موعد النشر: الجاي (المجدول) الأقرب الأول، وبعده اللي فات من الأحدث للأقدم
            if (v === 'soon' || v === 'late') { var now = Date.now(), fa = ta >= now, fb = tb >= now; if (fa !== fb) return fa ? -1 : 1; if (fa) return v === 'soon' ? ta - tb : tb - ta; return tb - ta; }
            return v === 'old' ? ta - tb : tb - ta;
          });
          cards.forEach(function (c) { pg.appendChild(c); });
        }
        $$('.ps-day', pg).forEach(function (h) { h.classList.toggle('hidden', !!v); });
      };
      // الترتيب بيتعمل على السيرفر لكل المنشورات: نغيّر الرابط ونرجع لأول صفحة
      var u0 = new URL(location.href); srt.value = u0.searchParams.get('sort') || '';
      srt.addEventListener('change', function () { var u = new URL(location.href); if (srt.value) u.searchParams.set('sort', srt.value); else u.searchParams.delete('sort'); u.searchParams.delete('n'); var qq = document.getElementById('ps-q'); if (qq && qq.value.trim()) u.searchParams.set('q', qq.value.trim()); else u.searchParams.delete('q'); location.href = u.toString(); });
      if (srt.value) $$('.ps-day', pg).forEach(function (h) { h.classList.add('hidden'); });
    }
    // جماعي
    var all = $('#ps-all'); if (all) all.onchange = function () { visibleIds().forEach(function (id) { if (all.checked) sel.add(id); else sel.delete(id); }); $$('.ps-card').forEach(function (c) { var cb = $('.ps-sel', c); if (cb) cb.checked = sel.has(c.dataset.id); }); bar(); };
    var sh = $('#ps-shift'); if (sh) sh.onclick = function () {
      var ids = picked(); if (!ids.length) return toast(Q.noSel); var n = +$('#ps-sh-n').value || 0, u = $('#ps-sh-u').value; if (!n) return;
      if (!(window.fxRe ? fxRe : confirm)(fm(Q.shiftQ, ids.length, 1).replace('%s', n + ' ' + $('#ps-sh-u').selectedOptions[0].textContent))) return;
      var ex = { n: n, unit: u }; ids.forEach(function (i) { ex['was[' + i + ']'] = (P[i] || {}).sched || ''; }); // الموعد الظاهر: طلب مكرر لا يؤجّل مرتين
      sh.disabled = true; quick('shift', ids, ex).then(function (d) { sh.disabled = false; report(d, Q.shifted); }).catch(function (er) { sh.disabled = false; toast(er.message || X.err); });
    };
    var br = $('#ps-bretry'); if (br) br.onclick = function () {
      var ids = picked().filter(function (id) { return P[id] && (P[id].st === 'failed' || P[id].st === 'partial'); });
      if (!ids.length) return toast(Q.noSel); if (!(window.fxRe ? fxRe : confirm)(fm(Q.retryQ, ids.length, 1))) return;
      quick('retry', ids).then(function (d) { report(d, Q.retried); }).catch(function (er) { toast(er.message || X.err); });
    };
    var rm = $('#ps-rep'), rb = $('#ps-brep');
    if (rm && rb) {
      var rInfo = function () {
        var f = $('#ps-rep-f').value, cs = $('#ps-rep-cs').checked, has = function (t) { t = String(t || ''); return cs ? t.indexOf(f) > -1 : t.toLowerCase().indexOf(f.toLowerCase()) > -1; }, ids = picked(), hit = ids.filter(function (id) { var d = P[id]; return d && f.trim() && !d.pend && ['published', 'publishing'].indexOf(d.st) < 0 && (has(d.txt) || (d.pl || []).some(function (p) { return has(p.cc); })); }); // النص الأساسي والنصوص الخاصة كما يفعل الخادم
        $('#ps-rep-info').textContent = !f ? '' : hit.length ? Q.repInfo.replace('%s', hit.length).replace('%s', ids.length) : Q.repNone;
        $('#ps-rep-go').disabled = !hit.length; return hit;
      };
      var rClose = function () { rm.close(); };
      $$('[data-close]', rm).forEach(function (x) { x.onclick = rClose; });
      rb.onclick = function () { if (!picked().length) return toast(Q.noSel); rm.showModal(); $('#ps-rep-f').focus(); rInfo(); };
      rm.querySelector('form').onsubmit = function (e) { e.preventDefault(); }; // زر الاستبدال ينفّذ عند الضغط أو Enter
      $('#ps-rep-f').addEventListener('input', rInfo); $('#ps-rep-cs').addEventListener('change', rInfo);
      $('#ps-rep-go').onclick = function () {
        var hit = rInfo(); if (!hit.length || !(window.fxRe ? fxRe : confirm)(fm(Q.repQ, hit.length, 1))) return;
        var go = this; go.disabled = true;
        quick('replace', hit, { find: $('#ps-rep-f').value, repl: $('#ps-rep-r').value, cs: $('#ps-rep-cs').checked ? 1 : '' }).then(function (d) { go.disabled = false; rClose(); report(d, Q.replaced); }).catch(function (er) { go.disabled = false; toast(er.message || X.err); });
      };
    }
    var bm = $('#ps-bmore'), rpT = $('#ps-rp-t');
    if (bm) bm.addEventListener('click', function (e) { var b = e.target.closest('.ps-b'); if (b && b !== rpT) { try { bm.hidePopover(); } catch (er) {} } });
    if (rpT) rpT.onclick = function () { var h = $('#ps-rp').classList.toggle('hidden'); rpT.setAttribute('aria-expanded', !h); if (!h) rpAt.focus(); };
    var rpAt = $('#ps-rp-at'), rpB = $('#ps-rp-go');
    if (rpAt && rpB) {
      var d0 = new Date(); d0.setDate(d0.getDate() + 1); d0.setHours(d0.getHours(), 0, 0, 0); rpAt.value = window.__siteDT ? window.__siteDT(d0) : '';
      rpB.onclick = function () {
        if (!picked().length) return toast(Q.noSel); if (!rpAt.value) return rpAt.focus();
        var gap = Math.max(0, +$('#ps-rp-gap').value || 0), ids = picked();
        if (!(window.fxRe ? fxRe : confirm)(fm(Q.rpQ, ids.length).replace('%s', rpAt.value.replace('T', ' ')).replace('%s', gap))) return;
        rpB.disabled = true; quick('repost', ids, { when: rpAt.value, gap: gap }).then(function (r) { rpB.disabled = false; report(r, Q.reposted); }).catch(function (er) { rpB.disabled = false; toast(er.message || X.err); });
      };
    }
    var btg = $('#ps-btag-go'); if (btg) btg.onclick = function () { var v = $('#ps-btag').value.trim(), ids = picked(); if (!ids.length) return toast(Q.noSel); if (!v) return $('#ps-btag').focus(); btg.disabled = true; quick('tag_add', ids, { tags: v }).then(function (r) { btg.disabled = false; setTags(r.tags || {}); var tf = Object.values(r.failed || {}); if (tf.length) toast(Q.some.replace('%s', (r.ok || []).length).replace('%s', tf.length) + ' - ' + tf[0]); else toast(fm(Q.tagged, (r.ok || []).length, 1), true); $('#ps-btag').value = ''; }).catch(function (er) { btg.disabled = false; toast(er.message || X.err); }); };
    // "اعرض أكتر": الصفحة الجاية بتتضاف تحت اللي ظاهر (الفلاتر والترتيب بيشتغلوا عليها)
    var more = $('#ps-loadmore'), pager = $('.ps-pager');
    if (more) {
      if (pager) pager.classList.add('hidden');
      more.onclick = function () {
        var o = more.innerHTML; more.disabled = true; more.textContent = Q.loading;
        fetch(more.dataset.next + '&part=1', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
          var g = $('#ps-grid'), src = document.createElement('template'); src.innerHTML = d.html;
          Object.assign(P, d.posts || {}); X.icons = Object.assign({}, d.icons, X.icons); X.plab = Object.assign({}, d.plab, X.plab);
          [].slice.call(src.content.children).forEach(function (el) { if (el.classList.contains('ps-card') && $('.ps-card[data-id="' + CSS.escape(el.dataset.id) + '"]', g)) return; g.appendChild(el); });
          var pg2 = +more.dataset.page + 1, pages = +more.dataset.pages;
          if (pg2 >= pages) more.parentNode.remove();
          else { more.dataset.page = pg2; more.dataset.next = more.dataset.next.replace(/([?&]n=)\d+/, '$1' + (pg2 + 1)); more.disabled = false; more.innerHTML = o.replace(/\d+(\D+)\d+(\)?)\s*<\/span>/, (pg2 + 1) + '$1' + pages + '$2</span>'); }
          apply(); var sr = $('#ps-sort'); if (sr && sr.value) $$('.ps-day').forEach(function (h) { h.classList.add('hidden'); }); // السيرفر بيرجّع الصفحة مرتبة
          if (window.__psDens) window.__psDens();
        }).catch(function () { more.disabled = false; more.innerHTML = o; toast(X.err); });
      };
    }
    // j / k / Enter / x
    var kId = null;
    document.addEventListener('keydown', function (e) {
      if (/INPUT|TEXTAREA|SELECT/.test(e.target.tagName) || e.ctrlKey || e.metaKey || e.altKey || modalOpen()) return;
      var cards = $$('.ps-card').filter(function (c) { return c.style.display !== 'none'; }); if (!cards.length) return; var kIdx = cards.findIndex(function (c) { return c.dataset.id === kId; });
      if (e.key === 'j' || e.key === 'k') {
        e.preventDefault(); kIdx = Math.max(0, Math.min(cards.length - 1, kIdx + (e.key === 'j' ? 1 : -1)));
        kId = cards[kIdx].dataset.id; $$('.ps-card').forEach(function (c) { c.classList.remove('ring-4', 'ring-brand-500/40'); }); cards.forEach(function (c, i) { c.classList.toggle('ring-4', i === kIdx); c.classList.toggle('ring-brand-500/40', i === kIdx); });
        cards[kIdx].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      } else if (e.key === 'Enter' && !/^(A|BUTTON|SUMMARY)$/.test(e.target.tagName) && kIdx > -1 && cards[kIdx]) { e.preventDefault(); open(cards[kIdx].dataset.id); }
      else if (e.key === 'x' && kIdx > -1 && cards[kIdx]) { var cb = $('.ps-sel', cards[kIdx]); if (cb) { cb.checked = !cb.checked; cb.dispatchEvent(new Event('change', { bubbles: true })); } }
    });
    var bdup = $('#ps-bdup'); if (bdup) bdup.onclick = function () { var ids = picked(); if (!ids.length) return toast(Q.noSel); bdup.disabled = true; quick('dup', ids).then(function (d) { bdup.disabled = false; report(d, Q.duped); }).catch(function (er) { bdup.disabled = false; toast(er.message || X.err); }); };
  })();
})();

/* قايمة «أدوات» واحدة: في التقويم أدواته بتنضم للقايمة اللي فوق بدل زرار «أدوات» تاني جوه التقويم */
(function () {
  var ct = document.getElementById('cal-tools'), menu = document.getElementById('ps-more');
  if (!ct || !menu) return;
  var items = ct.querySelectorAll('[data-ct]'); if (!items.length) return;
  var sep = document.createElement('div'); sep.className = 'my-1 border-t border-ink-100';
  var head = document.createElement('div'); head.className = 'px-3 pt-1 pb-0.5 text-[11px] font-semibold text-ink-400'; head.textContent = (window.PSX && PSX.calToolsLbl) || '';
  var first = menu.firstElementChild; menu.insertBefore(head, first);
  Array.prototype.forEach.call(items, function (b) { b.classList.add('w-full', 'flex', 'items-center', 'gap-2.5'); b.addEventListener('click', function () { try { menu.hidePopover(); } catch (e) {} }); menu.insertBefore(b, first); });
  menu.insertBefore(sep, first);
})();
