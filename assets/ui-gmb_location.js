/* بيانات الفرع على جوجل - طبقة تفاعلية بالكامل في المتصفح.
   مفيش أي طلب لجوجل غير لما المستخدم يدوس "حفظ" بنفسه. */
(function () {
  var X = window.GLX;
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  var JS_DAY = ['SUNDAY', 'MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY'];
  function f(str) { var a = [].slice.call(arguments, 1), i = 0; return String(str).replace(/%s/g, function () { return a[i++]; }); }
  function el(tag, cls, html) { var e = document.createElement(tag); if (cls) e.className = cls; if (html != null) e.innerHTML = html; return e; }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function btn(cls, html) { var b = el('button', cls, html); b.type = 'button'; return b; }

  if (!X) return;
  var S = X.s;
  var form = function (k) { return $('[data-gl="' + k + '"]'); };
  var F = { basic: form('basic'), hours: form('hours'), special: form('special'), attrs: form('attributes'), services: form('services'), actions: form('actions'), menu: form('menu') };
  if (!F.basic) return;

  /* ---------- رابط التقييم ---------- */
  var cr = $('#gl-copy-review');
  if (cr) cr.onclick = function () {
    (navigator.clipboard ? navigator.clipboard.writeText(X.review) : Promise.reject()).then(function () { window.aiToast && window.aiToast(S.copied, 'ok'); }, function () { window.aiToast && window.aiToast(S.copyFail + ' ' + X.review, 'err'); });
  };

  /* ================= المواعيد ================= */
  function mins(v) { if (!v) return null; var p = v.split(':'); return (+p[0]) * 60 + (+p[1] || 0); }
  function dayRows() { return F.hours ? $$('.gl-day', F.hours) : []; }
  function shifts(r) { return $$('.gl-shift', r).map(function (s) { var i = $$('input', s); return { el: s, fi: i[0], ti: i[1], from: i[0].value, to: i[1].value }; }); }
  function rowVal(r) { var sh = shifts(r); return { on: $('input[type=checkbox]', r).checked, from: sh[0].from, to: sh[sh.length - 1].to, cb: $('input[type=checkbox]', r), sh: sh }; }
  function setShifts(r, list) {
    var box = $('.gl-times', r), have = $$('.gl-shift', box);
    while (have.length > Math.max(1, list.length)) have.pop().remove();
    while (have.length < list.length) { var c = have[0].cloneNode(true); box.appendChild(c); have.push(c); }
    have.forEach(function (s, j) { var i = $$('input', s); i[0].name = 'from[' + r.dataset.day + '][' + j + ']'; i[1].name = 'to[' + r.dataset.day + '][' + j + ']'; if (list[j]) { i[0].value = list[j][0]; i[1].value = list[j][1]; } $('.gl-shift-del', s).classList.toggle('invisible', j === 0); });
  }
  // من يغلق بعد منتصف الليل قد يتداخل مع مواعيد اليوم التالي
  function crossBad() {
    var l = [], bad = {}; dayRows().forEach(function (r) { var v = rowVal(r), d = JS_DAY.indexOf(r.dataset.day); if (v.on) v.sh.forEach(function (s) { var a = mins(s.from), b = mins(s.to); if (a != null && b != null) l.push([d * 1440 + a, d * 1440 + a + ((b - a + 1440) % 1440 || 1440), r.dataset.day]); }); });
    l.forEach(function (x, i) { l.forEach(function (y, j) { if (i !== j && x[2] !== y[2]) [0, 10080].forEach(function (s) { if (x[0] < y[1] + s && y[0] + s < x[1]) bad[x[2]] = bad[y[2]] = 1; }); }); }); return bad;
  }
  function paintHours() {
    var xb = crossBad();
    var total = 0;
    dayRows().forEach(function (r) {
      var v = rowVal(r), bar = $('.gl-bar', r), segs = [], tag = '', bad = false;
      $('.gl-times', r).style.opacity = v.on ? '' : '.35'; $('.gl-shift-add', r).style.display = v.on && v.sh.length < 4 ? '' : 'none';
      v.sh.forEach(function (s, j) {
        var a = mins(s.from), b = mins(s.to), full = a === b && a != null; s.fi.disabled = s.ti.disabled = !v.on; $('.gl-shift-del', s.el).disabled = !v.on;
        if (!v.on || a == null || b == null) return;
        if (full) { tag = S.h24; segs.push([0, 1440]); } else if (b > a) segs.push([a, b]); else { if (b > 0) { tag = S.overnight; segs.push([0, b]); } segs.push([a, 1440]); }
        total += full ? 1440 : (b > a ? b - a : 1440 - a + b);
        v.sh.forEach(function (o, k) { if (k <= j || !o.from || !o.to) return; var a2 = mins(o.from), e1 = b > a ? b : 1440 + b, b2 = mins(o.to), e2 = b2 > a2 ? b2 : 1440 + b2; if (a < e2 && a2 < e1) bad = true; });
      });
      if (v.on && xb[r.dataset.day]) bad = true;
      var tg = $('.gl-tag', r); tg.textContent = !v.on ? S.closed : bad ? S.overlap : tag; tg.classList.toggle('text-red-700', v.on && bad);
      bar.innerHTML = segs.map(function (s) { return '<span class="absolute inset-y-0 rounded-full bg-brand-500" style="left:' + (s[0] / 14.4) + '%;width:' + ((s[1] - s[0]) / 14.4) + '%"></span>'; }).join('');
    });
    var w = $('.gl-week', F.hours); if (w) w.textContent = f(S.weekHours, Math.round(total / 6) / 10);
  }
  if (F.hours) {
    var pre = $('#gl-presets');
    var presets = {
      p_95: function (d) { return X.wknd.indexOf(d) < 0 ? [['09:00', '17:00']] : null; },
      p_all: function () { return [['12:00', '00:00']]; },
      p_247: function () { return [['00:00', '00:00']]; },
      p_fri: function (d, v) { return X.wknd.indexOf(d) > -1 || !v.on ? null : v.sh.map(function (s) { return [s.from, s.to]; }); }
    };
    // القوالب تستبدل الأسبوع كله: زر يعيد ما كان قبل آخر ضغطة
    var undoB = btn('gl-undo rounded-full bg-ink-900 text-white px-3 py-1 text-xs', esc(S.undo)), last = null; undoB.title = S.wasSet; undoB.hidden = true;
    var keepWeek = function () { last = dayRows().map(function (r) { var v = rowVal(r); return [r, v.cb.checked, v.sh.map(function (s) { return [s.from, s.to]; })]; }); undoB.hidden = false; };
    undoB.onclick = function () { (last || []).forEach(function (x) { rowVal(x[0]).cb.checked = x[1]; setShifts(x[0], x[2]); }); last = null; undoB.hidden = true; changed(F.hours); $('button', pre).focus(); };
    Object.keys(presets).forEach(function (k) {
      var b = btn('rounded-full border border-ink-200 px-3 py-1 text-xs text-ink-700 hover:border-brand-400 hover:text-brand-700 hover:bg-brand-50 transition', esc(S[k]));
      b.onclick = function () {
        keepWeek(); dayRows().forEach(function (r) { var v = rowVal(r), p = presets[k](r.dataset.day, v); v.cb.checked = !!p; if (p) setShifts(r, p); });
        changed(F.hours);
      };
      pre.appendChild(b);
    });
    pre.appendChild(undoB);
    dayRows().forEach(function (r) {
      $('.gl-copy', r).onclick = function () { keepWeek(); var s = rowVal(r), l = s.sh.map(function (x) { return [x.from, x.to]; }); dayRows().forEach(function (o) { rowVal(o).cb.checked = s.on; if (o !== r) setShifts(o, l); }); changed(F.hours); };
      $('.gl-shift-add', r).onclick = function () { var l = shifts(r).map(function (x) { return [x.from, x.to]; }); l.push(['', '']); setShifts(r, l); changed(F.hours); $('input', shifts(r).pop().el).focus(); };
      r.addEventListener('click', function (e) { var b = e.target.closest('.gl-shift-del'); if (!b) return; var sh = shifts(r), l = sh.filter(function (x) { return x.el !== b.parentNode; }).map(function (x) { return [x.from, x.to]; }); if (l.length) { setShifts(r, l); changed(F.hours); $('.gl-shift-add', r).focus(); } });
    });
    paintHours();
  }
  // الوقت الآن بتوقيت الشركة لا بتوقيت جهاز العضو
  function nowTz() {
    try { var p = {}; new Intl.DateTimeFormat('en-US', { timeZone: X.tz, hourCycle: 'h23', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', weekday: 'long' }).formatToParts(new Date()).forEach(function (x) { p[x.type] = x.value; }); return { date: p.year + '-' + p.month + '-' + p.day, day: JS_DAY.indexOf(p.weekday.toUpperCase()), t: (+p.hour) * 60 + (+p.minute) }; }
    catch (e) { var d = new Date(); return { date: d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2), day: d.getDay(), t: d.getHours() * 60 + d.getMinutes() }; }
  }
  // الوقت بصيغة المتصفح نفسها التي تظهر في الخانات
  function tm(v) { var m = mins(v); if (m == null) return v || ''; try { return '\u2068' + new Date(2000, 0, 1, Math.floor(m / 60), m % 60).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', numberingSystem: 'latn' }) + '\u2069'; } catch (e) { return v; } }
  function hoursMap() { var m = {}; dayRows().forEach(function (r) { m[r.dataset.day] = rowVal(r); }); return m; }
  function openStatus() {
    if (X.st === 'CLOSED_PERMANENTLY' || X.st === 'CLOSED_TEMPORARILY') return { open: false, shut: X.st === 'CLOSED_PERMANENTLY' ? S.shutF : S.shutT, txt: '' };
    if (!F.hours) return null;
    var m = hoursMap(), now = nowTz(), di = now.day, t = now.t, i, s, a, b;
    var prev = m[JS_DAY[(di + 6) % 7]], td = m[JS_DAY[di]], list = td && td.on ? td.sh : [];
    if (prev && prev.on) for (i = 0; i < prev.sh.length; i++) { s = prev.sh[i]; a = mins(s.from); b = mins(s.to); if (b != null && b < a && t < b) return { open: true, txt: f(S.closesAt, tm(s.to)) }; }
    // المواعيد الخاصة لليوم تحل محل المواعيد العادية
    var spAll = spRows().map(function (r) { var x = $$('input:not([type=hidden])', r), en = $('input[type=hidden]', r); return { d: x[0].value, end: en && en.value || x[0].value, closed: x[1].checked, from: x[2].value, to: x[3].value }; }), on = function (dt) { return spAll.filter(function (x) { return x.d && x.d <= dt && dt <= x.end; }); }, sp = on(now.date);
    if (sp.some(function (x) { return x.closed; })) list = []; else if (sp.length) list = sp;
    for (i = 0; i < list.length; i++) {
      a = mins(list[i].from); b = mins(list[i].to); if (a == null || b == null) continue;
      if (a === b) return { open: true, txt: S.h24 };
      if (t >= a && (b <= a || t < b)) return { open: true, txt: f(S.closesAt, tm(list[i].to)) };
      if (t < a) return { open: false, txt: f(S.opensAt, tm(list[i].from)) };
    }
    for (i = 1; i <= 14; i++) { // اليوم التالي المفتوح فعلًا، بعد حساب الاستثناءات
      var dt = new Date(Date.parse(now.date + 'T12:00:00Z') + i * 864e5).toISOString().slice(0, 10), dn = JS_DAY[(di + i) % 7], n = m[dn], ex = on(dt), fr = ex.length ? (ex.some(function (x) { return x.closed; }) ? '' : ex[0].from) : n && n.on ? n.from : '';
      if (fr) return { open: false, txt: f(S.opensDay, i > 6 ? dt : ($('label > span:last-child', $('.gl-day[data-day=' + dn + ']')) || {}).textContent || '', tm(fr)) };
    }
    return { open: false, txt: '' };
  }

  /* ================= المواعيد الخاصة ================= */
  var spBox = $('#gl-sp'), spIdx = 0;
  function spRows() { return spBox ? $$('.gl-sp', spBox) : []; }
  function today() { return nowTz().date; }
  function paintSpecial() {
    var seen = {}, td = today(), cl = {}, n = {};
    spRows().forEach(function (r) { var i = $$('input:not([type=hidden])', r); if (i[0].value) { n[i[0].value] = (n[i[0].value] || 0) + 1; if (i[1].checked) cl[i[0].value] = 1; } });
    spRows().forEach(function (r) {
      var i = $$('input:not([type=hidden])', r), date = i[0].value, closed = i[1].checked;
      i[2].disabled = i[3].disabled = closed;
      i[2].style.opacity = i[3].style.opacity = closed ? '.35' : '';
      var w = $('.gl-w', r); if (!w) { w = el('span', 'gl-w text-xs'); r.insertBefore(w, $('.gl-sp-del', r)); }
      seen[date] = n[date] > 1 && cl[date]; // فترتان مفتوحتان في اليوم نفسه مسموحتان
      var en = $('input[type=hidden]', r), msg = !date ? '' : (seen[date] ? S.dup : ((en && en.value || date) < td ? S.past : ''));
      w.textContent = msg; w.className = 'gl-w text-xs ' + (seen[date] ? 'text-red-700' : 'text-amber-700');
      r.classList.toggle('border-red-300', !!seen[date]); w.setAttribute('role', 'status');
      i[1].setAttribute('aria-label', S.closed + ' - ' + (date || S.addRow)); $('.gl-sp-del', r).setAttribute('aria-label', S.del + ' - ' + (date || S.addRow));
    });
  }
  function spAdd(date, closed) {
    var rows = spRows(), blank = rows.filter(function (r) { return !$('input', r).value; })[0];
    if (!blank) {
      blank = rows[rows.length - 1].cloneNode(true); spIdx++; $$('.dp-btn', blank).forEach(function (x) { x.remove(); }); $$('.abx-hide', blank).forEach(function (x) { x.classList.remove('abx-hide'); x.removeAttribute('tabindex'); delete x.dataset.dp; delete x.dataset.dpAny; });
      $$('input', blank).forEach(function (inp) { inp.name = inp.name.replace(/\[\d+\]/, '[' + spIdx + ']'); if (inp.type === 'checkbox') inp.checked = false; else inp.value = ''; inp.disabled = false; });
      var se = $('.gl-sp-end', blank); if (se) { se.remove(); $('input[type=hidden]', blank).remove(); }
      spBox.appendChild(blank); bindDel(blank);
    }
    if (date) { $('input', blank).value = date; $$('input', blank)[1].checked = !!closed; }
    changed(F.special); $('input', blank).focus();
  }
  function bindDel(r) {
    $('.gl-sp-del', r).onclick = function () {
      if (spRows().length > 1) r.parentNode.removeChild(r);
      else { $$('input', r).forEach(function (i) { if (i.type === 'checkbox') i.checked = false; else i.value = ''; }); var se = $('.gl-sp-end', r); if (se) se.remove(); }
      changed(F.special);
    };
  }
  if (spBox) {
    spRows().forEach(function (r) { bindDel(r); var m = /\[(\d+)\]/.exec($('input', r).name); spIdx = Math.max(spIdx, +m[1]); });
    var hol = $('#gl-hol');
    var addB = btn('rounded-full border border-dashed border-brand-300 text-brand-700 px-3 py-1 text-xs hover:bg-brand-50', esc(S.addRow));
    addB.onclick = function () { spAdd(); };
    hol.appendChild(addB);
    // العيدان من التقويم الهجري (أم القرى)، والرؤية قد تغيّر يومًا: التاريخ يؤكده العضو
    var eids = []; try { var hf = new Intl.DateTimeFormat('en-u-ca-islamic-umalqura-nu-latn', { timeZone: 'UTC', month: 'numeric', day: 'numeric' }), t0 = Date.parse(today() + 'T12:00:00Z');
      for (var di = 0; di < 370; di++) { var dd = new Date(t0 + di * 864e5), pt = {}; hf.formatToParts(dd).forEach(function (x) { pt[x.type] = +x.value; }); if (pt.day === 1 && pt.month === 10 || pt.day === 10 && pt.month === 12) eids.push([dd.toISOString().slice(0, 10), pt.month === 10 ? S.fitr : S.adha]); } } catch (e) {}
    eids.concat(S.hol || []).forEach(function (h) {
      var td = today(), y = +td.slice(0, 4), d = h[0].length > 5 ? h[0] : y + '-' + h[0]; if (d < td) d = (y + 1) + '-' + h[0];
      var b = btn('rounded-full bg-ink-50 hover:bg-ink-100 px-3 py-1 text-xs text-ink-700', esc(h[1]));
      b.title = d;
      b.onclick = function () { if (spRows().some(function (r) { return $('input', r).value === d; })) return; spAdd(d, true); };
      hol.appendChild(b);
    });
    paintSpecial();
  }

  /* ================= الوصف ================= */
  var desc = $('textarea[name=description]', F.basic);
  var dHint = el('div', 'text-xs mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1');
  var meter = el('div', 'h-1 rounded-full bg-ink-100 mt-2 overflow-hidden', '<div class="h-full rounded-full transition-all"></div>');
  desc.parentNode.appendChild(meter); desc.parentNode.appendChild(dHint);
  function paintDesc() {
    var v = desc.value, n = v.length, bar = meter.firstChild;
    bar.style.width = Math.min(100, n / 7.5) + '%';
    bar.style.background = n >= 250 ? '#147A4D' : n ? '#d97706' : 'transparent';
    var msgs = ['<span class="text-ink-500">' + esc(f(S.chars, n)) + '</span>'];
    if (n && n < 250) msgs.push('<span class="text-amber-700">' + esc(S.descShort) + '</span>');
    if (/https?:\/\/|www\.|\+?\d[\d\s-]{7,}\d/.test(v)) msgs.push('<span class="text-red-600">' + esc(S.descPhone) + '</span>');
    dHint.innerHTML = msgs.join('');
  }
  paintDesc();

  /* ================= الخصائص ================= */
  var attrBox = $('#gl-attrs');
  function attrCount() { var all = attrBox ? $$('.gl-attr', attrBox) : []; return [all.filter(function (l) { return $('input[type=checkbox]', l).checked; }).length, all.length]; }
  var attrFilt = function () {};
  if (attrBox && $$('.gl-attr', attrBox).length) {
    var ab = el('div', 'flex flex-wrap items-center gap-2 mb-3');
    var aq = el('input', 'input !mt-0 !py-1.5 flex-1 min-w-[10rem] text-sm'); aq.placeholder = S.attrSearch; aq.setAttribute('aria-label', S.attrSearch); aq.type = 'search';
    var only = el('label', 'flex items-center gap-1.5 text-xs text-ink-600 cursor-pointer', '<input type="checkbox"> ' + esc(S.onlyOn));
    var cnt = el('span', 'text-xs rounded-full bg-ink-50 px-2.5 py-1 text-ink-600');
    ab.appendChild(aq); ab.appendChild(only); ab.appendChild(cnt);
    attrBox.parentNode.insertBefore(ab, attrBox);
    attrFilt = function () {
      var s = aq.value.trim().toLowerCase(), oo = $('input', only).checked;
      $$('.gl-attr', attrBox).forEach(function (l) { var c = $('input[type=checkbox]', l).checked; l.style.display = (!s || l.textContent.toLowerCase().indexOf(s) > -1) && (!oo || c) ? '' : 'none'; });
      $$('.gl-ag', attrBox).forEach(function (g) { g.hidden = !$$('.gl-attr', g).some(function (l) { return l.style.display !== 'none'; }); });
      var c = attrCount(); cnt.textContent = f(S.attrOn, c[0], c[1]);
    };
    aq.addEventListener('input', attrFilt); only.addEventListener('change', attrFilt);
    attrFilt();
  }

  /* ================= محرر سطور (خدمات / منيو) بدل التكست إريا ================= */
  function rowEditor(frm) {
    if (!frm) return;
    var ta = $('textarea[data-rows]', frm); if (!ta) return;
    var cols = ta.dataset.rows.split('|'), srcIn = $('input[name=src]', frm), srcs = srcIn && srcIn.value ? srcIn.value.split(',') : [], pi = cols.length - 1, curIn = $('input[name=currency]', frm);
    var AR = { '٠': 0, '١': 1, '٢': 2, '٣': 3, '٤': 4, '٥': 5, '٦': 6, '٧': 7, '٨': 8, '٩': 9, '٫': '.', '٬': ',' };
    ta.style.display = 'none';
    var wrap = el('div', 'space-y-2'), list = el('div', 'space-y-2'), foot = el('div', 'flex items-center gap-3');
    var hdr = el('div', 'hidden sm:grid gap-2 text-xs text-ink-500 px-1', cols.map(function (c) { return '<span>' + esc(c) + '</span>'; }).join('') + '<span></span>');
    var tmpl = 'grid-template-columns:' + cols.map(function (c, i) { return i === pi ? '8rem' : 'minmax(0,1fr)'; }).join(' ') + ' 2rem';
    hdr.style.cssText = tmpl;
    var add = btn('rounded-full border border-dashed border-brand-300 text-brand-700 px-3 py-1 text-xs hover:bg-brand-50', esc(S.addItem));
    var count = el('span', 'text-xs text-ink-500');
    foot.appendChild(add); foot.appendChild(count);
    wrap.appendChild(hdr); wrap.appendChild(list); wrap.appendChild(foot);
    ta.parentNode.insertBefore(wrap, ta);
    var sync = function () {
      var out = [], n = 0, ids = [];
      $$('.gl-row', list).forEach(function (r) {
        var v = $$('input', r).map(function (i) { return i.value.replace(/\|/g, '/').trim(); });
        var pr = v[pi], num = pr.replace(/[٠-٩٫٬]/g, function (c) { return AR[c]; }).replace(/\s/g, ''), bad = pr && !/^(\d{1,3}(,\d{3})+(\.\d{1,3})?|\d+([.,]\d{1,3})?)$/.test(num);
        var pin = $$('input', r)[pi]; pin.classList.toggle('!border-red-400', !!bad); pin.title = bad ? S.badPrice : ''; pin.setCustomValidity(bad ? S.badPrice : '');
        var nin = $$('input', r)[pi - 1], none = !v.slice(0, pi).join('').trim(); nin.setCustomValidity(pr && !v[pi - 1] ? S.noName : '');
        var db = $('button', r); if (db) db.setAttribute('aria-label', S.del + (v[pi - 1] ? ' - ' + v[pi - 1] : ''));
        if (none) return;
        ids.push(r.dataset.src || '-'); n++; while (v.length && v[v.length - 1] === '') v.pop(); out.push(v.join(' | '));
      });
      ta.value = out.join('\n'); if (srcIn) srcIn.value = ids.join(','); count.textContent = f(S.items, n);
    };
    var addRow = function (vals, focus) {
      var r = el('div', 'gl-row grid gap-2 items-center' + (cols.length > 2 ? ' gl-r3' : '')); r.style.cssText = tmpl;
      cols.forEach(function (c, i) {
        var inp = el('input', 'input !mt-0 !py-1.5' + (i === pi ? ' text-end' : '')); inp.placeholder = c; inp.setAttribute('aria-label', c); inp.value = vals[i] || ''; if (i !== pi) inp.maxLength = 140;
        if (i === pi) { inp.inputMode = 'decimal'; inp.dir = 'ltr'; inp.placeholder = curIn && curIn.value || c; }
        inp.addEventListener('keydown', function (e) {
          if (e.key === 'Enter') { e.preventDefault(); if (i === pi || e.ctrlKey) addRow(i === 0 || pi === 1 ? [] : [$$('input', r)[0].value], 1); else $$('input', r)[i + 1].focus(); }
          if (e.key === 'Backspace' && !inp.value && i === 0 && $$('.gl-row', list).length > 1 && !$$('input', r).some(function (x) { return x.value; })) { e.preventDefault(); var pr = r.previousElementSibling; r.remove(); sync(); if (pr) $$('input', pr)[0].focus(); }
        });
        r.appendChild(inp);
      });
      var d = btn('w-8 h-8 rounded-lg text-ink-500 hover:bg-red-50 hover:text-red-700', '✕'); d.title = S.del; d.setAttribute('aria-label', S.del);
      d.onclick = function () { r.remove(); if (!$$('.gl-row', list).length) addRow([]); sync(); changed(frm); };
      r.appendChild(d); list.appendChild(r);
      if (focus) $$('input', r)[cols.length > 2 && vals[0] ? 1 : 0].focus();
      return r;
    };
    var k = 0; ta.value.split('\n').forEach(function (ln) { if (!ln.trim()) return; var p = ln.split('|').map(function (x) { return x.trim(); }); if (p.length > cols.length) p = p.slice(0, pi - 1).concat(p.slice(pi - 1, -1).join(' / '), p[p.length - 1]); var r = addRow(p), id = srcs[k++]; if (id) r.dataset.src = id; });
    // بعد الحفظ: السطور تأخذ أرقامها الجديدة
    frm.glFull = function () { return $$('.gl-row', list).filter(function (r) { return $$('input', r).slice(0, pi).some(function (x) { return x.value.trim(); }); }); };
    frm.glRows = function (l, sent) { l = l.split(','); $$('.gl-row', list).forEach(function (r) { delete r.dataset.src; }); sent.forEach(function (r, i) { if (l[i]) r.dataset.src = l[i]; }); sync(); }; // السطور التي أُرسلت، ولو تغيّر نصها أثناء الحفظ
    if (!$$('.gl-row', list).length) addRow([]);
    add.onclick = function () { addRow([], 1); };
    list.addEventListener('input', sync);
    sync();
  }
  rowEditor(F.services);
  rowEditor(F.menu);

  /* ================= الاكتمال + المعاينة ================= */
  function checks() {
    var hm = hoursMap(), td = today();
    var list = [
      ['verif', 'c_verif', X.verified, 12],
      ['basic', 'c_phone', !!$('input[name=phone]', F.basic).value.trim(), 12],
      ['basic', 'c_site', !!$('input[name=website]', F.basic).value.trim(), 10],
      ['basic', 'c_desc', desc.value.trim().length >= 250, 14],
      ['hours', 'c_hours', Object.keys(hm).some(function (k) { return hm[k].on; }), 14],
      ['special', 'c_special', spRows().some(function (r) { var d = $('input', r).value, en = $('input[type=hidden]', r); return d && (en && en.value || d) >= td; }), 6],
      ['attributes', 'c_attrs', attrBox ? attrCount()[0] >= 3 : true, 10],
      ['services', 'c_services', !$('textarea[name=services]') || !!$('textarea[name=services]').value.trim(), 8],
      ['action_add', 'c_actions', F.actions ? +F.actions.dataset.count > 0 : true, 8]
    ];
    if (F.menu && $('textarea[name=menu]', F.menu)) list.push(['menu', 'c_menu', !!$('textarea[name=menu]', F.menu).value.trim(), 6]);
    list.forEach(function (c) { if (X.un.indexOf(c[0]) > -1) c[2] = null; }); return list; // null: تعذّرت قراءته، فلا هو مكتمل ولا ناقص
  }
  var scoreBox = $('#gl-score'), prevBox = $('#gl-preview'), openPill = $('#gl-open');
  function refresh() {
    var L = checks(), tot = 0, got = 0, left = 0;
    var ae = document.activeElement, keep = ae && scoreBox.contains(ae) && ae.dataset.c;
    L.forEach(function (c) { if (c[2] === null) return; tot += c[3]; if (c[2]) got += c[3]; else left++; });
    var pct = Math.round(got / tot * 100), col = pct >= 85 ? '#147A4D' : pct >= 60 ? '#d97706' : '#dc2626', C = 2 * Math.PI * 26;
    scoreBox.innerHTML = '<div class="flex items-center gap-4 mb-4">'
      + '<svg class="w-16 h-16 shrink-0 -rotate-90" viewBox="0 0 60 60"><circle cx="30" cy="30" r="26" fill="none" stroke="currentColor" class="text-ink-100" stroke-width="6"/><circle cx="30" cy="30" r="26" fill="none" stroke="' + col + '" stroke-width="6" stroke-linecap="round" stroke-dasharray="' + C + '" stroke-dashoffset="' + (C * (1 - pct / 100)) + '" style="transition:stroke-dashoffset .6s"/></svg>'
      + '<div class="min-w-0"><div class="text-2xl font-bold text-ink-900 leading-none">' + pct + '%</div><div class="text-sm font-medium text-ink-800 mt-1">' + esc(S.score) + '</div><div class="text-xs text-ink-500">' + esc(left ? f(S.left, left) : S.allDone) + '</div></div></div>'
      + '<nav class="space-y-0.5">' + L.map(function (c) {
        return '<a href="#' + c[0] + '" data-k="' + c[0] + '" data-c="' + c[1] + '" class="gl-ck flex items-center gap-2.5 rounded-lg px-2 py-1.5 text-sm hover:bg-ink-50 ' + (c[2] ? 'text-ink-500' : 'text-ink-900 font-medium') + '">'
          + '<span aria-hidden="true" class="w-5 h-5 shrink-0 rounded-full flex items-center justify-center text-[11px] ' + (c[2] ? 'bg-brand-600 text-white' : 'border-2 border-ink-200') + '">' + (c[2] ? '✓' : c[2] === null ? '?' : '') + '</span>'
          + '<span class="flex-1 ' + (c[2] ? 'line-through decoration-ink-300' : '') + '">' + esc(S[c[1]]) + '</span>' + (c[2] === null ? '' : '<span class="sr-only">' + esc(c[2] ? S.okState : S.noState) + '</span>') + (c[2] === null ? '<span class="text-[11px] text-amber-700">' + esc(S.unk) + '</span>' : '') + '</a>';
      }).join('') + '</nav>'
      + '<p class="text-[11px] text-ink-500 mt-3">' + esc(S.scoreHint) + '</p>';
    if (keep) { var kb = $('[data-c="' + keep + '"]', scoreBox); if (kb) kb.focus({ preventScroll: true }); }
    var st = openStatus(), site = $('input[name=website]', F.basic).value.trim(), ph = $('input[name=phone]', F.basic).value.trim();
    if (openPill && st) { openPill.classList.remove('hidden'); openPill.className = 'rounded-full text-xs px-2.5 py-1 whitespace-nowrap ' + (st.open ? 'bg-lime-50 text-lime-700' : 'bg-ink-100 text-ink-600'); openPill.textContent = (st.shut ? st.shut : st.open ? S.openNow : S.closedNow) + (st.txt ? ' · ' + st.txt : ''); }
    prevBox.innerHTML = '<div class="flex items-center justify-between mb-3"><span class="text-sm font-bold text-ink-900">' + esc(S.preview) + '</span></div>'
      + '<div class="rounded-2xl border border-ink-200 overflow-hidden">'
      + '<div class="h-16 bg-gradient-to-br from-ink-100 to-ink-200"></div><div class="p-4">'
      + '<div class="text-lg text-ink-900 leading-tight">' + esc(X.title) + '</div>'
      + '<div class="text-xs text-ink-500 mt-0.5 mb-2">' + esc(X.cat) + '</div>'
      + (st ? '<div class="text-sm mb-3"><b class="' + (st.open ? 'text-lime-700' : 'text-red-700') + '">' + esc(st.shut || (st.open ? S.openNow : S.closedNow)) + '</b>' + (st.txt ? ' · <span class="text-ink-600">' + esc(st.txt) + '</span>' : '') + '</div>' : '')
      + '<div class="flex gap-3 mb-3">' + [['dir', 1], ['call', ph], ['site', site]].filter(function (k) { return k[1]; }).map(function (k) {
        return '<span class="flex flex-col items-center gap-1 text-[11px] text-brand-700"><span class="w-9 h-9 rounded-full border border-ink-200 flex items-center justify-center">' + (window.uic ? uic({ dir: 'pin', call: 'phone', site: 'link' }[k[0]], 'w-4 h-4') : '') + '</span>' + esc(S[k[0]]) + '</span>';
      }).join('') + '</div>'
      + (ph ? '<div class="text-sm text-ink-700 border-t border-ink-100 pt-2" dir="ltr" style="text-align:start">' + esc(ph) + '</div>' : '')
      + (site ? '<div class="text-sm text-brand-700 truncate" dir="ltr" style="text-align:start">' + esc(site.replace(/^https?:\/\//, '')) + '</div>' : '')
      + (desc.value.trim() ? '<p class="text-xs text-ink-600 mt-2 line-clamp-3">' + esc(desc.value.trim()) + '</p>' : '')
      + '</div></div><p class="text-[11px] text-ink-500 mt-2">' + esc(S.previewNote) + '</p>';
  }

  /* ================= التعديلات اللي مش محفوظة ================= */
  var dirty = [], submitting = false, bar = $('#gl-dirty');
  function title(frm) { var h = $('h2', frm); return h ? h.textContent : ''; }
  // روابط الحجز لكل منها نموذج صغير: ما كُتب فيها ولم يُحفظ، بمعرّف الرابط، و+ للرابط الجديد
  var drafts = {}, sep = document.documentElement.lang === 'en' ? ', ' : '، ';
  function pend() { return dirty.concat(F.actions && Object.keys(drafts).length ? [F.actions] : []); }
  function paintDirty() {
    var l = pend(); bar.style.display = l.length ? '' : 'none'; $('#gl-main').style.paddingBottom = l.length ? '5rem' : ''; $('#gl-dirty-save').style.display = l.length === 1 && dirty.length ? '' : 'none';
    $('#gl-dirty-t').textContent = f(S.dirtyN, l.map(title).join(sep));
  }
  /* ================= رسالة الخطأ بجانب حقلها ================= */
  var errN = 0;
  function unmark(inp) { var m = inp.glMsg; if (!m) return; m.remove(); inp.glMsg = null; inp.removeAttribute('aria-invalid'); inp.removeAttribute('aria-describedby'); inp.classList.remove('gl-err'); }
  function mark(inp, msg) {
    unmark(inp); var box = inp.closest('.gl-day,.gl-sp,.gl-row'), m = el('p', 'gl-msg text-xs text-red-700'), at = inp;
    m.id = 'gl-e' + (++errN); m.setAttribute('role', 'alert'); m.textContent = msg;
    if (box) box.appendChild(m); // السطر كله مجموعة واحدة
    else { if (inp.name === 'currency') at = inp.closest('label').parentNode; else if (inp.name === 'uri' || inp.name === 'type') at = inp.form; else if (inp.nextElementSibling && inp.nextElementSibling.classList.contains('phone-st')) at = inp.nextElementSibling; at.insertAdjacentElement('afterend', m); }
    inp.glMsg = m; inp.classList.add('gl-err'); inp.setAttribute('aria-invalid', 'true'); inp.setAttribute('aria-describedby', m.id);
    // أي تعديل في الحقل أو في سطره يزيل الرسالة
    var z = box || inp, off = function () { unmark(inp); z.removeEventListener('input', off); z.removeEventListener('change', off); z.removeEventListener('click', offB); }, offB = function (e) { if (e.target.closest('button')) off(); }; z.addEventListener('input', off); z.addEventListener('change', off); if (box) z.addEventListener('click', offB);
    (box || inp).scrollIntoView({ block: 'center' }); inp.focus({ preventScroll: true });
  }
  function field(frm, name) { return name ? $$('[name]', frm).filter(function (x) { return x.name === name && x.type !== 'hidden' && !x.disabled; })[0] : null; }
  // ما يرفضه المتصفح قبل الإرسال (رابط ناقص أو رمز عملة) يظهر بالطريقة نفسها، والتركيز على أول حقل
  $('#gl-main').addEventListener('invalid', function (e) {
    var x = e.target; if (x.type === 'hidden' || !x.form) return; e.preventDefault();
    if (x.form.glInv) return; x.form.glInv = 1; setTimeout(function () { x.form.glInv = 0; }, 0); mark(x, x.validationMessage);
  }, true);
  // نص صندوق التعارض، مشترك بين الأقسام والروابط
  function clashBox(c) {
    var x = el('div', 'gl-clash rounded-xl border border-amber-200 bg-amber-50 text-amber-900 p-3 text-sm', '<p class="font-bold">' + esc(S.clashT) + '</p><p class="mt-1">' + (c.by ? esc(f(S.clashBy, c.by)) + ' ' : '') + esc(S.clashP) + '</p><div class="font-medium mt-3 mb-1">' + esc(S.nowG) + '</div><div class="whitespace-pre-wrap break-words max-h-48 overflow-y-auto text-xs" tabindex="0" dir="auto">' + esc(c.now) + '</div>');
    var r = el('div', 'flex flex-wrap gap-2 mt-3'); x.glM = btn('btn-primary !py-1.5', esc(S.mine)); x.glT = btn('btn-ghost !py-1.5', esc(S.theirs)); r.appendChild(x.glM); r.appendChild(x.glT); x.appendChild(r);
    x.setAttribute('role', 'alert'); x.tabIndex = -1; return x;
  }
  function showBox(x) { x.scrollIntoView({ block: 'center', behavior: 'smooth' }); x.focus({ preventScroll: true }); } // لا نركز زر الاستبدال: Enter زائدة لا تمحو عمل الزميل
  function clean(frm) { var i = dirty.indexOf(frm); if (i > -1) dirty.splice(i, 1); var d = $('.gl-dot', frm); if (d) d.classList.add('hidden'); frm.classList.remove('ring-2', 'ring-amber-200'); paintDirty(); }
  function snap(fd) { var o = []; fd.forEach(function (v, k) { if (['base', 'src', 'currency0', '_csrf', 'all_closed'].indexOf(k) < 0) o.push(k + '=' + v); }); return o.join('\n'); }
  function changed(frm) {
    if (frm && dirty.indexOf(frm) < 0) { dirty.push(frm); var d = $('.gl-dot', frm); if (d) d.classList.remove('hidden'); frm.classList.add('ring-2', 'ring-amber-200'); paintDirty(); }
    paintHours(); paintSpecial(); paintDesc(); attrFilt(); refresh();
  }
  // phone.js يعيد كتابة الرقم بالصيغة الدولية عند الخروج من الخانة: ليس تعديلًا من العضو
  function ownPhone(e) { return e.target.name === 'phone' && !e.target.dataset.touched; }
  $$('form[method=post]', $('#gl-main')).forEach(function (frm) {
    if (!frm.dataset.gl) return;
    frm.addEventListener('input', function (e) { if (e.isTrusted && e.target.name === 'phone') e.target.dataset.touched = '1'; if (e.target.type !== 'search' && !ownPhone(e)) changed(frm); });
    frm.addEventListener('change', function (e) { if (!ownPhone(e) && e.target.type !== 'search' && !e.target.closest('label.text-xs')) changed(frm); });
    frm.addEventListener('submit', function (e) {
      // تأكيد قبل حفظ يمسح كل المواعيد أو كل الخدمات
      var none = frm === F.hours ? !dayRows().some(function (r) { return rowVal(r).on; }) : frm === F.services ? !$('textarea[name=services]', frm).value.trim() && $('textarea[name=services]', frm).defaultValue.trim() : false;
      var h = $('input[name=all_closed]', frm); if (h) h.remove();
      if (none) { h = el('input'); h.type = 'hidden'; h.name = 'all_closed'; h.value = '1'; frm.appendChild(h); frm.dataset.glAsk = frm === F.hours ? S.allClosed : S.allGone; if (frm === F.hours && $$('input[name="also[]"]:checked', frm).length) return; if (window.fxGate && !fxGate(e, frm.dataset.glAsk, { danger: true })) e.stopImmediatePropagation(); } else delete frm.dataset.glAsk;
    }, true);
    // حفظ القسم وحده: لا نعيد تحميل الصفحة حتى لا تضيع تعديلات الأقسام الأخرى
    frm.setAttribute('data-no-ajax', '');
    frm.addEventListener('submit', function (e) {
      if (e.defaultPrevented || !window.fetch) { submitting = true; return; }
      e.preventDefault(); send(e.submitter, {});
    });
    // تعارض: ما على Google الآن بجانب ما كتبه العضو، ويختار بينهما بلا أن يضيع نصه
    function clash(c) {
      var old = $('.gl-clash', frm); if (old) old.remove(); if (!c) return;
      var x = clashBox(c), m = x.glM, t = x.glT; x.classList.add('mb-4'); var fs = $('fieldset', frm); fs.parentNode.insertBefore(x, fs);
      // الأرقام القديمة للسطور لا تطابق القائمة الجديدة: تُطابق بالاسم
      m.onclick = function () { $('input[name=base]', frm).value = c.base; if (frm.glRows) frm.glRows('', []); clash(); send(null, {}); };
      t.onclick = function () { if (pend().some(function (d) { return d !== frm; })) return window.aiToast && aiToast(S.others, 'err'); submitting = true; var u = new URL(location.href); u.searchParams.set('refresh', '1'); u.hash = $('h2', frm).id; history.replaceState(null, '', u.href); location.reload(); }; // إعادة تحميل صريحة: تغيير # وحده لا يقرأ النسخة الجديدة
      showBox(x);
    }
    function send(sub, more) {
      if (frm.dataset.busy) return; frm.dataset.busy = '1';
      var b = sub || $$('button.btn-primary', frm).pop(), lab = b.textContent, fd = new FormData(frm), was = snap(fd), sent = frm.glFull && frm.glFull(); fd.append('ajax', '1'); Object.keys(more).forEach(function (k) { fd.append(k, more[k]); });
      // رقم لم يلمسه العضو يُرسل كما ورد من Google حتى لا يُعد تغييرًا
      var ph = $('input[name=phone]', frm); if (ph && !ph.dataset.touched) fd.set('phone', ph.defaultValue);
      b.disabled = true; b.textContent = S.saving;
      var fin = function () { delete frm.dataset.busy; b.disabled = false; b.textContent = lab; };
      fetch(location.pathname + location.search, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        if (!j.ok) {
          fin(); if (j.ask && window.fxAsk) return fxAsk(j.ask, { danger: true }).then(function (y) { if (y) send(null, { sp_ok: '1' }); });
          clash(j.conflict); if (j.conflict) return; var er = j.row != null && sent && sent[j.row], fi = field(frm, j.field);
          if (er && er.isConnected) { var ri = $$('input', er); fi = ri.filter(function (x) { return !x.value.trim(); })[0] || ri[ri.length - 1]; }
          if (er && er.isConnected) { er.classList.add('gl-bad'); er.addEventListener('input', function () { er.classList.remove('gl-bad'); }, { once: true }); }
          if (fi) return mark(fi, j.error);
          return window.aiToast && aiToast(j.error || S.fail, 'err');
        }
        clash();
        window.aiToast && aiToast(j.message, 'ok');
        // ما كُتب أثناء الحفظ يبقى غير محفوظ. والبصمة من رد الحفظ نفسه، فلا نعتمد تغييرًا لم يره العضو
        var same = snap(new FormData(frm)) === was; if (j.base && $('input[name=base]', frm)) $('input[name=base]', frm).value = j.base; if (j.rows != null && sent) frm.glRows(j.rows, sent);
        // الفروع التي حُفظت يُزال تحديدها، حتى لا يستبدلها تعديل صغير بعدها
        var al = $$('.gl-also-i input:checked', frm); if (al.length) { al.forEach(function (i) { i.checked = (j.failed || []).indexOf(i.value) > -1; }); al[0].dispatchEvent(new Event('change', { bubbles: true })); }
        var c0 = $('input[name=currency0]', frm); if (c0) c0.value = fd.get('currency').toUpperCase(); if (same) clean(frm); fin();
        if (j.warn && window.fxAsk) fxAsk(j.warn);
      }).catch(function () { fin(); window.aiToast && aiToast(S.fail, 'err'); });
    }
  });
  $('#gl-dirty-save').onclick = function () { if (dirty[0]) dirty[0].requestSubmit(); };
  $('#gl-dirty-go').onclick = function () { var x = pend()[0]; if (x) x.scrollIntoView({ behavior: 'smooth', block: 'start' }); };
  // روابط المنصة، ومنها مبدّل الفروع: نافذة المنصة تسأل قبل المغادرة. إغلاق التبويب أو تحديثه لا يسمح إلا بسؤال المتصفح
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href]'), l = pend(); if (!a || !l.length || submitting || !window.fxAsk || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || (a.target && a.target !== '_self') || a.hasAttribute('download') || !/^https?:$/.test(a.protocol)) return;
    if (a.getAttribute('href').charAt(0) === '#' || (a.hash && a.href.split('#')[0] === location.href.split('#')[0])) return;
    e.preventDefault(); e.stopImmediatePropagation();
    fxAsk(f(S.leaveB, l.map(title).join(sep)), { title: S.leaveT, ok: S.leaveOk, cancel: S.stay, danger: true }).then(function (y) { if (!y) return; submitting = true; a.click(); setTimeout(function () { submitting = false; }, 1500); });
  }, true);
  window.addEventListener('beforeunload', function (e) { if (pend().length && !submitting) { e.preventDefault(); e.returnValue = S.leave; return S.leave; } });

  /* تمييز القسم الحالي في القايمة الجانبية + وميض عند القفز */
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('.gl-ck'); if (!a) return;
    var h = document.getElementById(a.dataset.k), c = h && h.closest('.card, #verif'); if (!c) return;
    // ينتقل التركيز إلى أول حقل في القسم
    var q0 = { c_site: 'input[name=website]', c_desc: 'textarea[name=description]' }[a.dataset.c] || 'input:not([type=hidden]):not(:disabled),textarea:not([style*=none]),select,button:not(:disabled)', fl = $(q0, c); if (fl) setTimeout(function () { fl.focus({ preventScroll: true }); }, 60);
    c.classList.add('ring-2', 'ring-brand-400'); setTimeout(function () { if (dirty.indexOf(c) < 0) c.classList.remove('ring-2'); c.classList.remove('ring-brand-400'); }, 1400);
  });

  /* ================= تطبيق على فروع تانية ================= */
  $$('.gl-also').forEach(function (box) {
    var frm = box.closest('form'), body = $('.gl-also-b', box), chev = $('.gl-also-c', box), n = $('.gl-also-n', box), q = $('.gl-also-q', box);
    var saveB = $$('button', frm).filter(function (b) { return !b.type || b.type === 'submit'; }).pop(), label0 = saveB.textContent;
    var picked = function () { return $$('input[name="also[]"]:checked', box); };
    var paint = function () {
      var k = picked().length;
      n.style.display = k ? '' : 'none'; n.textContent = k;
      saveB.textContent = k ? f(S.saveN, k + 1) : label0;
    };
    // القائمة تُرسم مرة عند أول فتح
    var draw = function () { var l = $('.gl-also-l', box); if (l.childNodes.length) return; l.innerHTML = X.locs.map(function (o) { return '<label class="gl-also-i cursor-pointer select-none" data-q="' + esc((o[1] + ' ' + o[2]).toLowerCase()) + '"><input type="checkbox" name="also[]" value="' + esc(o[0]) + '" class="peer sr-only"><span class="inline-flex flex-col rounded-xl border border-ink-200 bg-white px-3 py-1.5 text-sm hover:border-brand-400 peer-checked:bg-brand-600 peer-checked:border-brand-600 peer-checked:text-white transition"><span class="font-medium">' + esc(o[1]) + '</span>' + (o[2] ? '<span class="text-[11px] opacity-75">' + esc(o[2]) + '</span>' : '') + '</span></label>'; }).join(''); };
    $('.gl-also-t', box).onclick = function () { draw(); var o = body.style.display === 'none'; body.style.display = o ? '' : 'none'; this.setAttribute('aria-expanded', o); chev.style.transform = o ? 'rotate(180deg)' : ''; if (o) q.focus(); };
    q.addEventListener('input', function () { var s = q.value.trim().toLowerCase(); $$('.gl-also-i', box).forEach(function (l) { l.style.display = !s || l.dataset.q.indexOf(s) > -1 ? '' : 'none'; }); });
    var setAll = function (on) { $$('.gl-also-i', box).forEach(function (l) { if (l.style.display !== 'none') $('input', l).checked = on; }); paint(); changed(frm); };
    $('.gl-also-all', box).onclick = function () { setAll(true); };
    $('.gl-also-none', box).onclick = function () { setAll(false); };
    box.addEventListener('change', paint);
    frm.addEventListener('submit', function (e) {
      var p = picked(); if (!p.length) return;
      var names = p.map(function (i) { return '• ' + $$('span span', i.closest('label')).map(function (s) { return s.textContent.trim(); }).join(' - '); }).join('\n');
      var q = (frm.dataset.glAsk ? frm.dataset.glAsk + '\n\n' : '') + f(($('input[name=sp_mode]:checked', frm) || {}).value === 'add' ? S.confirmAdd : S.confirmN, p.length) + '\n' + names + '\n\n' + S.confirmEnd; if (!(window.fxGate ? fxGate(e, q, { danger: !!frm.dataset.glAsk }) : confirm(q))) { e.preventDefault(); e.stopImmediatePropagation(); submitting = false; }
    }, true);
    paint();
  });

  // بعد إضافة رابط أو تعديله يتبدل قسم الروابط وحده
  document.addEventListener('fx:swapped', function () { F.actions = form('actions'); links(); refresh(); });

  /* ================= روابط الحجز: الخطأ بجانب الرابط، وتعديل الزميل يظهر للاختيار ================= */
  function val(frm, n) { var i = $('input[name=' + n + ']', frm); return i ? i.value : ''; }
  function keyOf(frm) { return val(frm, 'action') === 'action_add' ? '+' : val(frm, 'action') === 'action_edit' ? val(frm, 'name') : ''; }
  function links() {
    if (!F.actions) return paintDirty(); var seen = {};
    $$('form', F.actions).forEach(function (frm) {
      var k = keyOf(frm), u = $('input[name=uri]', frm), ty = $('select[name=type]', frm); if (!k || !u || frm.glOn) return; frm.glOn = 1; frm.setAttribute('data-no-ajax', ''); seen[k] = 1;
      // القسم رُسم من جديد: ما كُتب في الروابط الأخرى يعود، ومعه النسخة التي بُني عليها
      if (drafts[k]) { u.value = drafts[k].v; if (ty) ty.value = drafts[k].t; if (k !== '+') $('input[name=was]', frm).value = drafts[k].was; }
      var keep = function () { if (u.value.trim() !== u.defaultValue) drafts[k] = { v: u.value, t: ty ? ty.value : '', was: val(frm, 'was') }; else delete drafts[k]; paintDirty(); };
      frm.addEventListener('input', keep); frm.addEventListener('change', keep);
      frm.addEventListener('submit', function (e) { if (e.defaultPrevented || !window.fetch) { submitting = true; return; } e.preventDefault(); save(frm, k, u); });
    });
    Object.keys(drafts).forEach(function (k) { if (!seen[k]) delete drafts[k]; }); paintDirty(); // رابط حُذف
  }
  function save(frm, k, u) {
    if (frm.dataset.busy) return; frm.dataset.busy = '1'; var b = $('button', frm), lab = b.textContent, fd = new FormData(frm), old = $('.gl-clash', frm.parentNode); if (old) old.remove(); unmark(u); fd.append('ajax', '1');
    b.disabled = true; b.textContent = S.saving; var fin = function () { delete frm.dataset.busy; b.disabled = false; b.textContent = lab; };
    fetch(location.pathname + location.search, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j.ok) {
        fin(); if (j.conflict) {
          var x = clashBox(j.conflict), was = $('input[name=was]', frm); x.classList.add('w-full'); x.style.order = 9; frm.insertAdjacentElement('afterend', x);
          x.glM.onclick = function () { was.value = j.conflict.now; x.remove(); save(frm, k, u); };
          x.glT.onclick = function () { was.value = u.value = u.defaultValue = j.conflict.now; delete drafts[k]; x.remove(); paintDirty(); u.focus(); }; return showBox(x);
        }
        var fi = field(frm, j.field); if (fi) return mark(fi, j.error); return window.aiToast && aiToast(j.error || S.fail, 'err');
      }
      window.aiToast && aiToast(j.message, 'ok'); if (u.value === fd.get('uri')) delete drafts[k];
      // القسم وحده يُقرأ من جديد، فلا تضيع تعديلات الأقسام الأخرى
      return fetch(location.pathname + location.search, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (h) {
        var n = new DOMParser().parseFromString(h, 'text/html').getElementById('gl-acts'); fin(); if (!n) return paintDirty();
        F.actions.replaceWith(document.importNode(n, true)); document.dispatchEvent(new CustomEvent('fx:swapped'));
      }, function () { fin(); paintDirty(); });
    }).catch(function () { fin(); window.aiToast && aiToast(S.fail, 'err'); });
  }
  links();
  refresh();
  setInterval(refresh, 60000);
})();
