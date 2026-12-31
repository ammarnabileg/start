/* السلاسل التلقائية: بنّاء خطوات بمعاينة زمنية زي شات واتساب، وفلترة المسجلين واختيار جهات الاتصال. */
(function () {
  var X = window.SQX || {};
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function f(str) { var a = [].slice.call(arguments, 1), i = 0; return String(str).replace(/%s/g, function () { return a[i++]; }); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

  /* ---------- وقت الوصول بتوقيت الشركة ---------- */
  var AT = X.at || {};
  function when(min) {
    var d = new Date(Date.now() + min * 6e4), h = 12, txt = '';
    try { h = +new Intl.DateTimeFormat('en-GB', { hour: '2-digit', hourCycle: 'h23', timeZone: AT.tz }).format(d); txt = new Intl.DateTimeFormat(AT.lang, { weekday: 'long', day: 'numeric', month: 'long', hour: 'numeric', minute: '2-digit', hour12: true, timeZone: AT.tz }).format(d); } catch (e) { return { t: '', n: false }; }
    return { t: txt, n: h >= 22 || h < 8, c: new Intl.DateTimeFormat(AT.lang, { hour: 'numeric', minute: '2-digit', hour12: true, timeZone: AT.tz }).format(d) };
  }
  function night(box, list) { // list: [رقم الخطوة، الدقائق من التسجيل]
    if (!box) return; var l = list.map(function (x) { var w = when(x[1]); return w.n ? f(AT.step, x[0], w.c) : ''; }).filter(Boolean);
    box.hidden = !l.length; box.textContent = l.length ? f(AT.night, l.join(AT.lang.slice(0, 2) === 'ar' ? '، ' : ', ')) : '';
  }

  /* ---------- تفاصيل: المسجلين ---------- */
  function get(q) { return fetch(X.url + (X.url.indexOf('?') < 0 ? '?' : '&') + q, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw new Error(j.m || X.l.err); return j; }, function () { throw new Error(X.l.err); }); }
  function retry(box, msg, fn) { box.hidden = false; box.textContent = msg + ' '; var b = document.createElement('button'); b.type = 'button'; b.className = 'link'; b.textContent = X.l.re; b.onclick = fn; box.appendChild(b); }
  var enQ = $('#en-q'), mode = '', enBox = $('#en-rows'), more = $('#en-more'), next = 100, run = 0, tmr = 0, first = enBox ? enBox.innerHTML : '';
  function enLocal() { var s = enQ ? enQ.value.trim().toLowerCase() : ''; var c = 0; $$('.en').forEach(function (r) { var on = (!mode || r.dataset.s === mode) && (!s || r.dataset.q.indexOf(s) > -1); r.style.display = on ? '' : 'none'; if (on) c++; }); var no = $('#en-none'); if (no) no.hidden = !!c || !$$('.en').length; }
  function enLoad(skip) {
    var me = ++run, q = enQ.value.trim(), msg = $('#en-msg'), none = $('#en-none');
    if (!skip && !q && !mode) { enBox.innerHTML = first; next = 100; more.hidden = false; more.disabled = false; none.hidden = true; msg.hidden = true; return; }
    more.disabled = true; enBox.setAttribute('aria-busy', 'true');
    get('part=en&skip=' + skip + '&s=' + mode + '&q=' + encodeURIComponent(q)).then(function (j) {
      if (me !== run) return; if (skip) enBox.insertAdjacentHTML('beforeend', j.h); else enBox.innerHTML = j.h;
      next = j.next; more.hidden = !next; none.hidden = !!enBox.children.length; msg.hidden = !j.m; msg.textContent = j.m || '';
    }).catch(function (e) { if (me === run) retry(msg, e.message, function () { enLoad(skip); }); }).then(function () { if (me !== run) return; more.disabled = false; enBox.removeAttribute('aria-busy'); });
  }
  function enFilt() { if (X.all) return enLocal(); clearTimeout(tmr); tmr = setTimeout(function () { enLoad(0); }, 300); }
  if (more) more.onclick = function () { enLoad(next); };
  if (enQ) enQ.addEventListener('input', enFilt);
  var chips = $('#en-chips');
  if (chips) chips.addEventListener('click', function (e) { var b = e.target.closest('button'); if (!b) return; mode = b.dataset.s; $$('button', chips).forEach(function (x) { x.className = 'whitespace-nowrap rounded-full px-2.5 py-1 ' + (x === b ? 'bg-brand-600 text-white' : 'bg-ink-50 text-ink-700 hover:bg-ink-100'); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); enFilt(); });
  function reach() { var n = $('#sq-rcn'); get('part=rc').then(function (j) { $$('.sq-rc').forEach(function (x, i) { x.textContent = f(X.rc, j.r[i] || 0); }); $$('.sq-rb').forEach(function (x, i) { x.style.width = (j.r[i] || 0) + '%'; }); n.textContent = j.m; }).catch(function (e) { retry(n, e.message, reach); }); }
  if (enBox && X.url && !X.all) reach();
  var ats = $$('.sq-at');
  function clock() { ats.forEach(function (x) { var w = when(+x.dataset.m); x.hidden = !w.t; x.textContent = f(AT.now, w.t); }); night($('#enr-night'), ats.map(function (x, i) { return [i + 1, +x.dataset.m]; })); }
  if (ats.length) { clock(); setInterval(clock, 6e4); }

  /* ---------- تفاصيل: تسجيل جهات (تُجلب عند الفتح والبحث، والمحدد يبقى بين عمليات البحث) ---------- */
  var enr = $('#enroll');
  if (enr) {
    var q = $('#enr-q'), go = $('#enr-go'), n = $('#enr-n'), box = $('#enr-rows'), cm = $('#enr-msg'), sel = {}, hold = document.createElement('div'), cr = 0, ct = 0;
    hold.hidden = true; enr.appendChild(hold); go.dataset.l = go.textContent;
    var paint = function () {
      var k = Object.keys(sel); hold.textContent = '';
      [['contacts_json', k], ['again_json', k.filter(function (id) { return sel[id]; })]].forEach(function (x) { var i = document.createElement('input'); i.type = 'hidden'; i.name = x[0]; i.value = JSON.stringify(x[1]); hold.appendChild(i); }); // حقل واحد: الخادم يقبل 1000 حقل على الأكثر ويُسقط الزائد بصمت
      n.textContent = k.length ? f(X.n, k.length) : ''; go.disabled = !k.length; go.textContent = k.length ? f(X.go, k.length) : go.dataset.l;
      $('#enr-ag').hidden = !box.querySelector('[data-ag="1"]');
    };
    var load = function () {
      var me = ++cr, v = q.value.trim(); box.setAttribute('aria-busy', 'true'); if (!box.children.length) { cm.hidden = false; cm.textContent = X.l.load; }
      get('part=ct&q=' + encodeURIComponent(v)).then(function (j) {
        if (me !== cr) return;
        box.innerHTML = j.c.map(function (c) { return '<label class="enr flex items-center gap-3 rounded-lg px-2 hover:bg-ink-50 cursor-pointer"><input type="checkbox" class="sq-ck accent-brand-600" data-id="' + esc(c[0]) + '" data-ag="' + c[3] + '"' + (c[0] in sel ? ' checked' : '') + '><span class="flex-1 min-w-0 text-sm"><span class="font-medium text-ink-900">' + esc(c[1] || X.l.nn) + '</span> <bdi class="text-xs text-ink-500" dir="ltr">' + esc(c[2]) + '</bdi></span>' + (c[3] ? '<span class="shrink-0 rounded-full bg-ink-100 text-ink-600 text-[11px] px-2 py-0.5">' + esc(X.l.ag) + '</span>' : '') + '</label>'; }).join('');
        cm.hidden = !!j.c.length; cm.textContent = v ? X.l.nr : X.l.no; $('#enr-more').hidden = !j.more; box.removeAttribute('aria-busy'); paint();
      }).catch(function (e) { if (me !== cr) return; box.removeAttribute('aria-busy'); box.textContent = ''; retry(cm, e.message, load); });
    };
    q.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    q.addEventListener('input', function (e) { e.stopPropagation(); clearTimeout(ct); ct = setTimeout(load, 300); });
    var mark = function (c, on) { c.checked = on; if (on) sel[c.dataset.id] = +c.dataset.ag; else delete sel[c.dataset.id]; };
    // «تحديد الظاهر» لا يشمل من أكمل أو خرج: إعادته قرار لكل شخص
    $('#enr-all').onclick = function () { var vis = $$('.sq-ck[data-ag="0"]', box), all = vis.length && vis.every(function (c) { return c.checked; }); vis.forEach(function (c) { mark(c, !all); }); paint(); };
    box.addEventListener('change', function (e) { mark(e.target, e.target.checked); paint(); });
    paint(); load();
  }

  /* ---------- سلسلة جديدة ---------- */
  var form = $('#sq-new'); if (!form || !X.new) return;
  var S = X.s, steps = $$('.sq-step', form), tl = $('#sq-tl'), tot = $('#sq-total');
  var MUL = { m: 1, h: 60, d: 1440 };
  function vis() { return steps.filter(function (s) { return s.style.display !== 'none'; }); }
  function human(min) {
    if (min <= 0) return S.now;
    var d = Math.floor(min / 1440), h = Math.floor(min % 1440 / 60), m = min % 60, parts = [];
    var w = function (n, u) { return n <= 2 ? u[n - 1] : f(n <= 10 ? u[2] : u[3], n); };
    if (d) parts.push(w(d, X.u.d));
    if (h) parts.push(w(h, X.u.h));
    if (m) parts.push(w(m, X.u.m));
    return parts.join(X.and);
  }
  // {{1}} في المعاينة: النص الثابت الذي كتبته، أو اسم الحقل المختار
  function fillVars(st, body) { var F = st.querySelectorAll('.wa-field'), K = st.querySelectorAll('.wa-custom');
    return body.replace(/\{\{\s*(\d+)\s*\}\}/g, function (all, n) { var s = F[n - 1], c = K[n - 1]; if (!s) return all; if (c && !c.hidden && !c.classList.contains('hidden')) return c.value.trim() || all; var o = s.options[s.selectedIndex]; return o && s.value ? '[' + o.textContent.trim() + ']' : all; }); }
  function paint() {
    var cum = 0, out = [], used = 0, nt = [];
    steps.forEach(function (s, i) { var on = s.style.display !== 'none'; $('.sq-on', s).value = on ? '1' : ''; $('select.wa-tpl', s).required = on; $('.sq-d', s).min = i && $('.sq-u', s).value === 'm' ? 5 : (i ? 1 : 0); });
    vis().forEach(function (st, i) {
      var sel = $('select.wa-tpl', st), d = Math.max(0, +$('.sq-d', st).value || 0) * MUL[$('.sq-u', st).value];
      cum += d;
      var opt = sel.options[sel.selectedIndex], body = opt && opt.value ? (opt.dataset.body || opt.textContent) : '';
      if (opt && opt.value) { used++; nt.push([i + 1, cum]); }
      out.push('<div class="text-center"><span class="sq-tm inline-block rounded-full text-[11px] px-2 py-0.5">' + esc((i === 0 && cum === 0 ? S.now : f(S.after, human(cum))) + (when(cum).t ? ' · ' + when(cum).t : '')) + '</span></div>'
        + '<div class="flex justify-end"><div class="max-w-[85%] rounded-xl rounded-se-sm px-3 py-2 text-[13px] shadow-sm ' + (body ? 'sq-bb' : 'sq-b0 italic') + ' whitespace-pre-line" dir="auto">'
        + esc(body ? fillVars(st, body) : S.pick) + '<div class="text-[10px] text-end mt-0.5">' + (i + 1) + ' ✓✓</div></div></div>');
    });
    tl.innerHTML = used ? out.join('') : '<p class="text-xs text-center py-6">' + esc(S.empty) + '</p>';
    night($('#sq-night'), nt);
    tot.textContent = used ? f(S.total, used, human(cum)) : '';
    $('#sq-add').style.display = vis().length >= X.max ? 'none' : '';
  }
  $('#sq-add').onclick = function () { var next = steps.filter(function (s) { return s.style.display === 'none'; })[0]; if (next) { next.style.display = ''; $('select.wa-tpl', next).focus(); paint(); } };
  steps.forEach(function (st) {
    var rm = $('.sq-rm', st);
    if (rm) rm.onclick = function () {
      // نشيل آخر خطوة ظاهرة ونزحلق القيم لفوق عشان مايبقاش فيه فراغ في النص
      var v = vis(), idx = v.indexOf(st);
      for (var i = idx; i < v.length - 1; i++) {
        var a = v[i], b = v[i + 1];
        $('select.wa-tpl', a).value = $('select.wa-tpl', b).value; $('select.wa-tpl', a).dispatchEvent(new Event('change', { bubbles: true }));
        $('.sq-d', a).value = $('.sq-d', b).value; $('.sq-u', a).value = $('.sq-u', b).value;
        // اختيارات المتغيرات ({{1}} = الاسم / نص ثابت ...) لازم تتنقل مع القالب
        var fa = a.querySelectorAll('.wa-field'), fb = b.querySelectorAll('.wa-field'), ca = a.querySelectorAll('.wa-custom'), cb = b.querySelectorAll('.wa-custom');
        for (var n = 0; n < fa.length; n++) { if (fb[n]) { fa[n].value = fb[n].value; fa[n].dispatchEvent(new Event('change', { bubbles: true })); } if (ca[n] && cb[n]) { ca[n].value = cb[n].value; ca[n].hidden = cb[n].hidden; ca[n].className = cb[n].className; } }
      }
      var last = v[v.length - 1];
      last.querySelectorAll('.wa-field').forEach(function (x) { x.selectedIndex = 0; }); last.querySelectorAll('.wa-custom').forEach(function (x) { x.value = ''; });
      $('select.wa-tpl', last).value = ''; $('select.wa-tpl', last).dispatchEvent(new Event('change', { bubbles: true }));
      last.style.display = 'none'; paint();
    };
  });
  $$('[data-preset]', form).forEach(function (b) {
    b.onclick = function () {
      var p = b.dataset.preset.split(',').map(Number), unitOf = function (m) { return m % 1440 === 0 && m ? ['d', m / 1440] : (m % 60 === 0 && m ? ['h', m / 60] : ['m', m]); };
      // المواعيد في الزرار من وقت التسجيل → نحولها لفرق بين كل خطوة واللي قبلها
      var mins = p.map(function (m, i) { return i ? m - p[i - 1] : m; });
      steps.forEach(function (st, i) {
        if (i >= mins.length && st.style.display !== 'none' && !$('select.wa-tpl', st).value) st.style.display = 'none';
        if (i < mins.length) { st.style.display = ''; var u = unitOf(mins[i]); $('.sq-u', st).value = mins[i] ? u[0] : 'd'; $('.sq-d', st).value = mins[i] ? u[1] : 0; }
      });
      paint();
    };
  });
  form.addEventListener('input', paint); form.addEventListener('change', paint);
  paint();
})();
