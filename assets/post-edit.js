/* تفاصيل المنشور: عدّاد الحروف لكل منصة، والمعاينة، والموعد بتوقيت الشركة، ومنع الإرسال المزدوج */
(function () {
  var X = window.PEX; if (!X) return; var T = X.t;
  // المنشور قيد النشر: تحديث تلقائي متباعد حتى تتغير الحالة: كل 15 ثانية، ثم كل دقيقتين. أقسام القائمة الجانبية المفتوحة لا توقفه
  var st = document.getElementById('pe-st');
  try {
    var k = 'pe-poll-' + location.search;
    if (st && st.dataset.st === 'publishing') { var n = +(sessionStorage.getItem(k) || 0), go = function () { if (document.hidden || document.querySelector('#main details[open]')) return setTimeout(go, 15000); sessionStorage.setItem(k, n + 1); location.reload(); };
      setTimeout(go, n < 8 ? 15000 : 120000); if (n >= 8) { var sl = document.createElement('p'); sl.className = 'text-xs text-ink-500 mt-1'; sl.setAttribute('role', 'status'); sl.textContent = T.slow; st.closest('.ui-head').firstElementChild.appendChild(sl); } } else sessionStorage.removeItem(k);
  } catch (e) {}
  // حروف X: العربية وما بعدها من اللاتيني حرف، والإيموجي والآسيوي حرفان، والرابط 23
  function xlen(s) { var n = 0; s = s.replace(/https?:\/\/\S+/gi, function () { n += 23; return ''; }); Array.from(s).forEach(function (c) { var o = c.codePointAt(0); n += o <= 4351 || (o >= 8192 && o <= 8205) || (o >= 8208 && o <= 8223) || (o >= 8242 && o <= 8247) ? 1 : 2; }); return n; }
  document.querySelectorAll('textarea[data-lim]').forEach(function (a) { // النص المنشور: العدّاد بحد منصته، ولا يُرسل ما يتجاوزه
    var p = a.dataset.lim, L = X.lim[p], o = a.form.querySelector('[data-limn]'), b = a.form.querySelector('button:not([type=button])'); if (!L || !o) return;
    var up = function () { var n = p === 'twitter' ? xlen(a.value.trim()) : Array.from(a.value.trim()).length, bad = n > L; o.textContent = '\u2066' + n + '/' + L + '\u2069'; o.className = 'text-xs ' + (bad ? 'text-red-600 font-medium' : 'text-ink-500'); b.disabled = bad; };
    a.addEventListener('input', up); up(); });
  var f = document.getElementById('pe-form'); if (!f) return;
  var $ = function (i) { return document.getElementById(i); }, ta = $('pe-text'), when = $('pe-when'), lim = $('pe-lim'), rel = $('pe-rel');
  function len(s, p) { return p === 'twitter' ? xlen(s) : Array.from(s).length; }
  function chip(cls, txt, val, title) { var s = document.createElement('span'); s.className = 'rounded-full px-2.5 py-0.5 text-[11px] ' + cls; if (title) s.title = title; s.textContent = txt + ' '; if (val) { var b = document.createElement('b'); b.dir = 'ltr'; b.textContent = val; s.appendChild(b); } return s; }
  function boxes() { return [].slice.call(f.querySelectorAll('input[name="accounts[]"]:checked')); }
  // نص خاص لكل حساب مختار: يُفتح بزر، ولا يُرسل حقل مغلق
  function cbox() { var on = boxes().map(function (i) { return i.value; }); f.querySelectorAll('[data-cbox]').forEach(function (d) { var t = d.querySelector('textarea'), s = on.indexOf(d.dataset.cbox) > -1; d.hidden = !s; t.disabled = !s || t.closest('label').hidden; }); }
  f.addEventListener('click', function (e) { var b = e.target.closest('[data-cadd]'); if (!b) return; var t = b.parentNode.querySelector('textarea'); b.hidden = true; t.closest('label').hidden = false; t.disabled = false; if (!t.value) t.value = ta.value; t.focus(); dirty = true; mark(); paint(); });
  function paint() {
    cbox();
    var t = ta.value, per = {}, cust = {}; lim.textContent = '';
    f.querySelectorAll('[data-cust]').forEach(function (c) { if (!c.disabled) cust[c.dataset.cust] = c.value.trim(); });
    boxes().forEach(function (i) { var p = i.dataset.pl, x = cust[i.value] || t; per[p] = Math.max(per[p] || 0, len(x, p)); }); // يُقاس النص الذي سيُنشر فعلًا
    Object.keys(per).forEach(function (p) { var L = X.lim[p], n = per[p]; if (!L) return;
      lim.appendChild(chip(n > L ? 'bg-red-50 text-red-700' : n > L * 0.9 ? 'bg-amber-50 text-amber-700' : 'bg-ink-50 text-ink-600', X.names[p] || p, n + '/' + L)); });
    var tags = (t.match(/#[^\s#]+/g) || []).length, many = tags > 30 && per.instagram != null;
    if (tags) lim.appendChild(chip(many ? 'bg-red-50 text-red-700' : 'bg-ink-50 text-ink-600', many ? T.many : T.tags.replace('%s', tags)));
    var a = boxes()[0]; $('pe-prev').textContent = (a && cust[a.value]) || t; // المعاينة لأول حساب: نصه الخاص هو ما يُنشر
    var nm = a ? a.dataset.nm : ''; $('pe-pnm').textContent = nm; $('pe-pav').textContent = nm ? Array.from(nm)[0] : '';
    var d = WallClock.parse(when.value), txt = '', cls = 'text-ink-500';
    if (d) { var df = (d - WallClock.now(X.tz)) / 60000;
      if (df <= 0) { txt = T.past; cls = 'text-red-600 font-medium'; }
      else { df = Math.max(1, Math.round(df)); var dd = Math.floor(df / 1440), h = Math.floor(df % 1440 / 60), m = df % 60; txt = T['in'].replace('%s', (dd ? [dd + ' ' + T.d, h ? h + ' ' + T.h : ''] : [h ? h + ' ' + T.h : '', m ? m + ' ' + T.m : '']).filter(Boolean).join(' ')); } }
    rel.textContent = txt; rel.className = 'text-xs ms-auto ' + cls;
    $('pe-pwhen').textContent = d ? d.toLocaleString(document.documentElement.lang === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB', { day: 'numeric', month: 'long', hour: 'numeric', minute: '2-digit', hour12: true }) : T.none;
  }
  f.querySelectorAll('[data-w]').forEach(function (b) {
    b.onclick = function () {
      var d = WallClock.now(X.tz), w = b.dataset.w; d.setSeconds(0, 0);
      if (w === 'h1') d.setHours(d.getHours() + 1);
      else if (w === 'w') d.setDate(d.getDate() + 7);
      else { d.setDate(d.getDate() + 1); d.setHours(w === 'tm10' ? 10 : 19, 0, 0, 0); }
      when.value = WallClock.str(d); when.dispatchEvent(new Event('input', { bubbles: true }));
    };
  });
  var dirty = X.dirty, sending = false, mark = function () { $('pe-dirty').style.display = dirty ? '' : 'none'; };
  f.addEventListener('input', function () { dirty = true; mark(); paint(); });
  f.addEventListener('change', paint);
  f.addEventListener('submit', function (e) {
    if (sending) { e.preventDefault(); return; }
    if (!X.draft && !boxes().length) { e.preventDefault(); rel.textContent = T.noacc; rel.className = 'text-xs ms-auto text-red-600 font-medium'; rel.scrollIntoView({ block: 'center' }); return; }
    sending = true; var b = $('pe-save'); b.disabled = true; b.textContent = T.saving;
  });
  window.addEventListener('beforeunload', function (e) { if (dirty && !sending) { e.preventDefault(); e.returnValue = ''; } });
  setInterval(paint, 60000); mark(); paint();
})();
