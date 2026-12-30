/* نافذة اختيار التاريخ لصفحات الإعلانات: <input data-dp="start|end" data-dp-from="..."> من نوع date أو datetime-local.
   الحقل الأصلي يبقى مصدر القيمة ويُطلق input/change. الأيام والساعات الماضية مقفلة، بتوقيت الشركة لا الجهاز.
   مع data-dp-past ينعكس الأمر لتقارير الفترات: الماضي متاح وما بعد اليوم مقفل. */
(function () {
  if (window.DPick) return;
  var C = window.DPICK || {}, ar = document.documentElement.lang === 'ar', rtl = document.documentElement.dir === 'rtl', loc = ar ? 'ar-EG-u-nu-latn-ca-gregory' : 'en-US';
  var T = ar ? { clr: 'مسح التاريخ', year: 'السنة', rng: 'اختر تاريخًا ضمن المدة المسموح بها.', yest: 'أمس', wkAgo: 'قبل أسبوع', dAgo: 'قبل 30 يومًا', pick: 'اختر تاريخًا', fut: 'اختر اليوم أو تاريخًا سابقًا.', startP: 'اختيار بداية الفترة', endP: 'اختيار نهاية الفترة', now: 'فور التشغيل', none: 'بلا تاريخ نهاية', start: 'اختيار موعد البداية', end: 'اختيار موعد النهاية', time: 'الوقت', hour: 'الساعة', min: 'الدقيقة', ok: 'تأكيد', clearS: 'ابدأ فور التشغيل', clearE: 'بلا نهاية', cancel: 'إلغاء', prev: 'الشهر السابق', next: 'الشهر التالي', today: 'اليوم', tmr: 'غدًا', week: 'بعد أسبوع', d: 'بعد %s يومًا', wk: 'بعد أسبوع', dur: 'مدة الحملة: %s', dur1: 'مدة الحملة: يوم واحد', tz: 'بتوقيت %s', am: 'ص', pm: 'م', past: 'هذا الموعد مضى. اختر موعدًا قادمًا.', before: 'يجب أن تكون النهاية بعد البداية.', from: 'البداية: %s' }
    : { clr: 'Clear date', year: 'Year', rng: 'Choose a date within the allowed range.', yest: 'Yesterday', wkAgo: 'A week ago', dAgo: '30 days ago', pick: 'Choose a date', fut: 'Choose today or an earlier date.', startP: 'Choose period start', endP: 'Choose period end', now: 'As soon as it is turned on', none: 'No end date', start: 'Choose start time', end: 'Choose end time', time: 'Time', hour: 'Hour', min: 'Minute', ok: 'Confirm', clearS: 'Start when turned on', clearE: 'No end date', cancel: 'Cancel', prev: 'Previous month', next: 'Next month', today: 'Today', tmr: 'Tomorrow', week: 'In a week', d: 'After %s days', wk: 'After a week', dur: 'Runs for %s days', dur1: 'Runs for 1 day', tz: '%s time', am: 'AM', pm: 'PM', past: 'This time has passed. Choose a later one.', before: 'The end must be after the start.', from: 'Start: %s' };
  var DAY = 864e5, t0 = Date.now(), base = parse(C.now) || Date.now();
  // كل الحساب على وقت الشركة كأنه UTC، فلا يتدخل توقيت الجهاز
  function parse(v) { var m = /^(\d{4})-(\d\d)-(\d\d)(?:[T ](\d\d):(\d\d))?/.exec(v || ''); return m ? Date.UTC(+m[1], m[2] - 1, +m[3], +(m[4] || 0), +(m[5] || 0)) : 0; }
  function now() { return base + (Date.now() - t0); }
  function out(t, dt) { return new Date(t).toISOString().slice(0, dt ? 16 : 10); }
  function day(t) { return Math.floor(t / DAY) * DAY; }
  function f(t, o) { o.timeZone = 'UTC'; return new Intl.DateTimeFormat(loc, o).format(t); }
  function clock(t) { var d = new Date(t), h = d.getUTCHours(), m = d.getUTCMinutes(); return (h % 12 || 12) + ':' + (m < 10 ? '0' : '') + m + ' ' + (h < 12 ? T.am : T.pm); }
  function cap(i) { return i.dataset.dpAny != null; } // أي تاريخ، ضمن min وmax إن وُجدا
  function brief(t, dt) { return new Date(t).toISOString().slice(0, 10).split('-').reverse().join('/') + (dt ? ' · ' + clock(t) : ''); }
  function show(t, dt) { return f(t, { weekday: 'short', day: 'numeric', month: 'long', year: 'numeric' }) + (dt ? ' · ' + clock(t) : ''); }
  function el(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; if (tag === 'button') e.type = 'button'; return e; }
  function fire(i) { i.dispatchEvent(new Event('input', { bubbles: true })); i.dispatchEvent(new Event('change', { bubbles: true })); }
  function other(inp) { var q = inp.dataset.dpFrom; return q ? parse((document.querySelector(q) || {}).value) : 0; }

  function enhance(root) { (root || document).querySelectorAll('input[data-dp],input[type=date],input[type=datetime-local]').forEach(function (inp) { if (inp._dp) return; inp._dp = 1; var any = !inp.dataset.dp; if (any) { inp.dataset.dp = 'start'; inp.dataset.dpAny = ''; }
    var dt = inp.type === 'datetime-local', end = inp.dataset.dp === 'end', b = el('button', 'dp-btn'), lab = inp.labels && inp.labels[0], nm = lab ? ((lab.querySelector('.label') || lab).textContent.trim()) : inp.getAttribute('aria-label') || (any ? T.pick : end ? T.end : T.start);
    if (any) follow(inp, b, function () { paint(); });
    b.innerHTML = '<span></span>' + (window.uic ? uic('calendar', 'w-5 h-5') : ''); b.setAttribute('aria-haspopup', 'dialog'); inp.classList.add('abx-hide'); inp.tabIndex = -1; inp.after(b);
    var paint = function () { var t = parse(inp.value), past = inp.dataset.dpPast != null, bad = any ? t && ((inp.min && t < parse(inp.min)) || (inp.max && t > parse(inp.max) + (dt ? 6e4 : 0))) : t && (past ? t > now() : dt ? t <= now() : t < day(now())); b.firstChild.textContent = t ? (any ? brief(t, dt) : show(t, dt)) : inp.dataset.dpEmpty || (past || any ? T.pick : end ? T.none : T.now); b.classList.toggle('empty', !t); b.classList.toggle('bad', !!bad); b.disabled = inp.disabled; b.setAttribute('aria-label', nm + ': ' + b.firstChild.textContent); };
    inp.addEventListener('change', paint); inp.addEventListener('input', paint); inp._dpPaint = paint; paint();
    if (lab) lab.addEventListener('click', function (e) { if (!b.contains(e.target)) { e.preventDefault(); if (!b.disabled) b.focus(); } });
    b._dpOpen = function () { open(inp, b, dt, end); }; }); }
  // على النافذة نفسها: صفوف القوائم توقف النقر قبل أن يصل إلى الزر
  window.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('.dp-btn'); if (!b || !b._dpOpen || b.disabled) return; e.preventDefault(); e.stopPropagation(); b._dpOpen(); }, true);

  // الصفحة تكتب القيمة أو تخفي الحقل أو تعطّله مباشرة: الزر الظاهر يتبعه
  function follow(inp, b, paint) { var d = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
    Object.defineProperty(inp, 'value', { configurable: true, get: function () { return d.get.call(this); }, set: function (v) { d.set.call(this, v); paint(); } }); inp.focus = function () { b.focus(); }; inp.showPicker = function () { b.click(); };
    var sync = function () { b.disabled = inp.disabled || inp.readOnly; b.classList.toggle('hidden', inp.hidden || inp.classList.contains('hidden') || inp.style.display === 'none'); };
    new MutationObserver(function () { sync(); paint(); }).observe(inp, { attributes: true, attributeFilter: ['class', 'style', 'hidden', 'disabled', 'readonly', 'min', 'max', 'value'] }); sync(); b.classList.add('dp-any'); if (/\btext-xs\b/.test(inp.className)) b.classList.add('sm');
    if (inp.form) inp.form.addEventListener('reset', function () { setTimeout(paint); }); setTimeout(function () { var p = inp.parentNode; var cs = p && getComputedStyle(p); if (cs && /flex/.test(cs.display) && !/column/.test(cs.flexDirection)) b.classList.add('dp-fl'); }); }

  function open(inp, btn, dt, end) {
    var any = cap(inp), mn = any ? Math.max(parse(inp.min) || 0, inp.dataset.dpNow != null ? (dt ? now() : day(now())) : 0) : 0, mx = any ? parse(inp.max) : 0, past = inp.dataset.dpPast != null, from = end ? other(inp) : 0, lo = past ? from : Math.max(now(), from), maxDay = past ? day(now()) : Infinity, minDay = past ? day(from) : day(lo) + (end && !dt && from >= day(now()) ? DAY : !dt && end ? DAY : 0);
    if (any) { lo = mn || -1e15; minDay = mn ? day(mn) : -1e15; maxDay = mx ? day(mx) : Infinity; }
    var val = parse(inp.value); if (val && !any && (dt ? val <= lo : val < minDay)) val = 0;
    var sel = val || (any ? Math.max(mn || -1e15, Math.min(mx || 1e15, dt ? Math.ceil((now() + 6e4) / 36e5) * 36e5 : day(now()))) : past ? maxDay : end ? day(lo) + 7 * DAY + (from ? from % DAY : 23 * 36e5) : dt ? Math.ceil((lo + 6e4) / 36e5) * 36e5 : minDay); if (!dt) sel = day(sel);
    var cur = day(sel), view = month(sel);
    function month(t) { var d = new Date(t); return Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), 1); }
    function add(t, n) { var d = new Date(t); return Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + n, 1); }
    var d = el('dialog', 'dp'); d.setAttribute('aria-label', inp.dataset.dpEmpty ? inp.getAttribute('aria-label') : any ? btn.getAttribute('aria-label') || T.pick : past ? (end ? T.endP : T.startP) : end ? T.end : T.start);
    var side = el('div', 'dp-quick'), head = el('div', 'dp-head'), prev = el('button', 'dp-nav', rtl ? '›' : '‹'), next = el('button', 'dp-nav', rtl ? '‹' : '›'), ttl = el('b'), grid = el('div', 'dp-grid'), foot = el('div', 'dp-foot'), info = el('p', 'dp-info'), msg = el('p', 'dp-msg');
    prev.setAttribute('aria-label', T.prev); next.setAttribute('aria-label', T.next); ttl.setAttribute('aria-live', 'polite'); info.setAttribute('role', 'status'); msg.setAttribute('role', 'alert'); head.append(prev, ttl, next);
    var tod = sel % DAY, tm = null, hS, mS, pS;
    if (dt) { tm = el('div', 'dp-time'); tm.append(el('span', '', T.time)); hS = el('select'); mS = el('select'); pS = el('div', 'dp-ap'); hS.setAttribute('aria-label', T.hour); mS.setAttribute('aria-label', T.min);
      for (var h = 0; h < 24; h++) hS.append(new Option((h % 12 || 12) + ' ' + (h < 12 ? T.am : T.pm), h)); 
      for (var m = 0; m < 60; m += 15) mS.append(new Option((m < 10 ? '0' : '') + m, m)); var om = Math.floor(tod / 6e4) % 60; if (om % 15) mS.append(new Option((om < 10 ? '0' : '') + om, om));
      hS.value = Math.floor(tod / 36e5); mS.value = om; tm.append(hS, el('i', '', ':'), mS); hS.onchange = mS.onchange = function () { sel = day(sel) + hS.value * 36e5 + mS.value * 6e4; paint(); }; }
    function setT(t) { sel = t; cur = day(t); view = month(t); if (dt) { hS.value = Math.floor(t % DAY / 36e5); var mm = Math.floor(t / 6e4) % 60; mS.value = mm; if (mS.value !== String(mm)) { mS.append(new Option(mm, mm)); mS.value = mm; } } paint(); }
    var today = day(now()), quick = any ? [[T.yest, -1], [T.today, 0], [T.tmr, 1], [T.week, 7]].map(function (q) { return [q[0], today + q[1] * DAY + (dt ? 9 * 36e5 : 0)]; }).filter(function (q) { return day(q[1]) >= minDay && q[1] <= (mx ? (dt ? mx : maxDay) : Infinity) && (!dt || q[1] > now() || !mn); }) : past ? [[T.today, today], [T.yest, today - DAY], [T.wkAgo, today - 7 * DAY], [T.dAgo, today - 30 * DAY]].filter(function (q) { return q[1] >= minDay; }) : end ? [[T.wk, 7], [T.d.replace('%s', 14), 14], [T.d.replace('%s', 30), 30]].map(function (q) { return [q[0], day(lo) + q[1] * DAY + (dt ? (from ? from % DAY : 23 * 36e5) : 0)]; })
      : (dt ? [[T.tmr, today + DAY + 9 * 36e5], [T.week, today + 7 * DAY + 9 * 36e5]] : [[T.today, today], [T.tmr, today + DAY], [T.week, today + 7 * DAY]]);
    quick.forEach(function (q) { var b = el('button', '', q[0]); b.dataset.t = q[1]; b.onclick = function () { setT(q[1]); }; side.append(b); });
    var clr = el('button', '', any ? T.clr : end ? T.clearE : T.clearS); clr.onclick = function () { put(''); }; if (!past && !(any && inp.required)) side.append(clr);
    if (any) { var ys = el('select', 'dp-y'), y0 = new Date(mn || now() - 100 * 366 * DAY).getUTCFullYear(), y1 = new Date(mx || now() + (inp.dataset.dpNow != null ? 2 : 10) * 365 * DAY).getUTCFullYear(), yn = inp.dataset.dpNow != null; if (yn && sel) y1 = Math.max(y1, new Date(sel).getUTCFullYear()); ys.setAttribute('aria-label', T.year); for (var yy = y1; yy >= y0; yy--) yn ? ys.prepend(new Option(yy, yy)) : ys.append(new Option(yy, yy)); ys.onchange = function () { view = Date.UTC(+ys.value, new Date(view).getUTCMonth(), 1); view = Math.max(minDay > -1e15 ? month(minDay) : view, maxDay < Infinity ? Math.min(view, month(maxDay)) : view); cur = Math.max(minDay, view); paint(); }; ttl.after(ys); }
    function err() { if (any) return (mn && (dt ? sel < mn : sel < day(mn))) || (mx && (dt ? sel > mx : sel > day(mx))) ? T.rng : ''; if (past) return sel > maxDay ? T.fut : sel < minDay ? T.before : ''; if (dt ? sel <= now() : sel < today) return T.past; return end && from && sel <= from ? T.before : ''; }
    function paint(foc) {
      ttl.textContent = f(view, any ? { month: 'long' } : { month: 'long', year: 'numeric' }); if (any) ys.value = new Date(view).getUTCFullYear(); prev.disabled = add(view, 1) <= minDay; next.disabled = add(view, 1) > maxDay; grid.textContent = ''; grid.setAttribute('role', 'grid');
      var sun = Date.UTC(2023, 0, 1), r = el('div', 'dp-row'); r.setAttribute('role', 'row'); for (var i = 0; i < 7; i++) { var w = el('span', 'dp-wd', f(sun + i * DAY, { weekday: ar ? 'narrow' : 'short' })); w.setAttribute('role', 'columnheader'); w.setAttribute('aria-label', f(sun + i * DAY, { weekday: 'long' })); r.append(w); } grid.append(r);
      var x = view - new Date(view).getUTCDay() * DAY, last = add(view, 1);
      while (x < last) { r = el('div', 'dp-row'); r.setAttribute('role', 'row'); for (i = 0; i < 7; i++, x += DAY) { if (x < view || x >= last) { r.append(el('span')); continue; }
        var b = el('button', 'dp-day', new Date(x).getUTCDate()), on = x === day(sel); b.setAttribute('role', 'gridcell'); b.dataset.d = x; b.disabled = x < minDay || x > maxDay; b.tabIndex = x === cur ? 0 : -1; b.setAttribute('aria-label', f(x, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })); b.setAttribute('aria-selected', on);
        if (on) b.classList.add('on'); if (x === today) b.classList.add('today'); if (end && from && x >= day(from) && x < day(sel)) b.classList.add('in'); r.append(b); } grid.append(r); }
      if (dt) [].forEach.call(hS.options, function (o) { o.disabled = day(sel) + o.value * 36e5 + 45 * 6e4 <= lo && +o.value !== +hS.value; });
      [].forEach.call(side.children, function (b) { b.classList.toggle('on', +b.dataset.t === sel); });
      var e = err(), n = end && !past ? Math.max(1, Math.ceil((sel - (from > now() ? from : dt ? now() : today)) / DAY) + (dt ? 0 : 1)) : 0; msg.textContent = e; ok.disabled = !!e;
      info.textContent = show(sel, dt) + (n && !e ? ' · ' + (n === 1 ? T.dur1 : T.dur.replace('%s', ar ? (n === 2 ? 'يومان' : n + (n % 100 >= 3 && n % 100 <= 10 ? ' أيام' : ' يومًا')) : n)) : '');
      if (foc) { var c = grid.querySelector('[data-d="' + cur + '"]'); if (c) c.focus(); } }
    function put(v) { inp.value = v; d.close(); fire(inp); var o = inp.dataset.dpTo && document.querySelector(inp.dataset.dpTo); // بداية بعد النهاية: نمسح النهاية بدل حفظ موعد مستحيل
      if (o && v && o.value && (past ? parse(o.value) < parse(v) : parse(o.value) <= parse(v))) { o.value = past ? v : ''; fire(o); } }
    prev.onclick = function () { view = add(view, -1); cur = Math.max(minDay, view); paint(); }; next.onclick = function () { view = add(view, 1); cur = Math.min(maxDay, view); paint(); };
    grid.onclick = function (e) { var b = e.target.closest('[data-d]'); if (!b) return; cur = +b.dataset.d; sel = cur + (dt ? hS.value * 36e5 + mS.value * 6e4 : 0);
      if (dt && sel <= lo && cur === day(lo)) { var nx = Math.ceil((lo + 6e4) / 9e5) * 9e5; if (day(nx) === cur) { setT(nx); paint(true); return; } } paint(true); };
    grid.onkeydown = function (e) { var k = { ArrowUp: -7, ArrowDown: 7, ArrowLeft: rtl ? 1 : -1, ArrowRight: rtl ? -1 : 1 }[e.key]; if (e.key === 'PageUp' || e.key === 'PageDown') { var m1 = add(month(cur), (e.key === 'PageUp' ? -1 : 1) * (e.shiftKey ? 12 : 1)), last = Math.round((add(m1, 1) - m1) / DAY); k = (m1 + (Math.min(new Date(cur).getUTCDate(), last) - 1) * DAY - cur) / DAY; } else if (e.key === 'Home' || e.key === 'End') { var r0 = grid.querySelector('[data-d="' + cur + '"]').getBoundingClientRect().top, ds = [].slice.call(grid.querySelectorAll('[data-d]')).filter(function (x) { return Math.abs(x.getBoundingClientRect().top - r0) < 4 && !x.disabled; }).map(function (x) { return +x.dataset.d; }); k = ((e.key === 'Home' ? Math.min : Math.max).apply(null, ds) - cur) / DAY; if (!k) { e.preventDefault(); return; } } if (!k) return; e.preventDefault(); cur = Math.min(maxDay, Math.max(minDay, cur + k * DAY)); view = month(cur); paint(true); };
    var ok = el('button', 'btn-primary', T.ok), no = el('button', 'btn-ghost', T.cancel); ok.onclick = function () { if (!err()) put(out(sel, dt)); else paint(); }; no.onclick = function () { d.close(); };
    foot.append(info, msg); if (inp.dataset.dpEmpty && inp.value) { var clr = el('button', 'btn-ghost', inp.dataset.dpEmpty); clr.onclick = function () { put(''); }; foot.append(clr); } foot.append(no, ok); var main = el('div', 'dp-main'); main.append(head, grid); if (tm) main.append(tm);
    main.append(el('p', 'dp-tz', (end && from ? T.from.replace('%s', show(from, dt)) + ' · ' : '') + (C.tz ? T.tz.replace('%s', C.tz) : ''))); var bd = el('div', 'dp-bd'); bd.append(side, main); d.append(bd, foot);
    // النقر والمفاتيح لا تصل إلى ما تحت النافذة، فلا تُغلق قائمة مفتوحة
    document.body.append(d); d.addEventListener('click', function (e) { if (e.target === d) d.close(); e.stopPropagation(); }); ['mousedown', 'pointerdown', 'focusin'].forEach(function (n) { d.addEventListener(n, function (e) { e.stopPropagation(); }); }); d.addEventListener('keydown', function (e) { if (e.key === 'Escape') e.stopPropagation(); });
    d.addEventListener('close', function () { d.remove(); var b = document.contains(btn) ? btn : (document.querySelector('[data-p="' + inp.dataset.p + '"]') || {}).nextElementSibling; if (b && b.focus) b.focus(); });
    paint(); d.showModal(); place(); addEventListener('resize', place); d.addEventListener('close', function () { removeEventListener('resize', place); });
    function place() { if (innerWidth < 640) { d.style.cssText = ''; return; } var q = btn.getBoundingClientRect(), w = d.offsetWidth, h = d.offsetHeight, left = rtl ? q.right - w : q.left, top = q.bottom + 6; if (top + h > innerHeight - 8) top = Math.max(8, q.top - h - 6 > 8 ? q.top - h - 6 : innerHeight - h - 8);
      d.style.cssText = 'margin:0;inset:auto;left:' + Math.max(8, Math.min(innerWidth - w - 8, left)) + 'px;top:' + top + 'px'; }
    var c0 = grid.querySelector('[data-d="' + cur + '"]'); if (c0) c0.focus({ preventScroll: true });
  }
  window.DPick = { enhance: enhance, now: function (len) { return new Date(now()).toISOString().slice(0, len || 16); } };
  document.addEventListener('ab:render', function (e) { if (!(e.detail && e.detail.soft)) enhance(); });
  enhance();
  document.addEventListener('DOMContentLoaded', function () { enhance(); });
  new MutationObserver(function (l) { for (var i = 0; i < l.length; i++) for (var j = 0; j < l[i].addedNodes.length; j++) { var n = l[i].addedNodes[j]; if (n.nodeType === 1 && (n.matches('input[type=date],input[type=datetime-local]') || n.querySelector('input[type=date],input[type=datetime-local]'))) { enhance(); return; } } }).observe(document.documentElement, { childList: true, subtree: true });
})();
