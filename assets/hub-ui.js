/* المصادر والإعدادات: لوحات (الالتقاط من الرسائل، تتبع الموقع، القوالب، سرعة الرد والتوزيع، الحجز ونموذج التواصل، الإحالة)
   وتحسين الأدوات (معاينة واتساب وصفحة الهبوط، منطقة سحب صورة البطاقة). الحفظ من غير تحميل الصفحة، والنصوص كلها من الخادم. */
(function () {
  var X = window.HUBX; if (!X) return; var T = X.T || {};
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  function f(s) { var a = [].slice.call(arguments, 1); return String(s).replace(/%s/g, function () { return a.shift(); }); }
  function num(v) { return (+v || 0).toLocaleString('en-US'); }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
  function ask(m, o) { return fxAsk(m, o || {}); }
  function send(u, d) { var fd = new FormData(); fd.append('_csrf', X.csrf); fd.append('ajax', '1'); Object.keys(d).forEach(function (k) { [].concat(d[k]).forEach(function (v) { fd.append(k, v); }); });
    return fetch(u, { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-Token': X.csrf } }).then(function (r) { return r.text(); }).then(function (t) { var i = t.indexOf('{'); if (i < 0) throw new Error('bad'); return JSON.parse(t.slice(i)); }); }
  function api(d) { return send(X.api, d); }
  /** حفظ واحد في المرة، ورسالة خطأ واضحة، والقسم يُعدّ محفوظًا بعد النجاح فقط */
  function save(btn, p, done, msg) { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); var end = function () { btn.disabled = false; btn.removeAttribute('aria-busy'); };
    return p().then(function (j) { end(); if (!j || !j.ok) { toast((j && j.error) || T.err, 'error'); return false; } B.dirty = false; if (msg !== '') toast(msg || T.saved); if (done) done(j); return true; }, function () { end(); toast(T.err, 'error'); return false; }); }
  function clip(t) { return (navigator.clipboard && window.isSecureContext ? navigator.clipboard.writeText(t) : Promise.reject()).catch(function () { var a = document.createElement('textarea'); a.value = t; a.style.cssText = 'position:fixed;opacity:0'; document.body.appendChild(a); a.select(); var ok = false; try { ok = document.execCommand('copy'); } catch (e) {} a.remove(); if (!ok) throw new Error('copy'); })
    .then(function () { toast(T.copied); }, function () { toast(T.copyErr, 'error'); }); }
  window.capClip = clip;
  function sw(name, on, label, sub) { return '<label class="hx-sw"><input type="checkbox" name="' + name + '"' + (on ? ' checked' : '') + '><i></i><span><b>' + esc(label) + '</b>' + (sub ? '<small>' + esc(sub) + '</small>' : '') + '</span></label>'; }
  function chip(x) { return '<span class="hx-chip"><span>' + esc(x) + '</span><button type="button" data-rm aria-label="' + esc(f(T.rmW, x)) + '">×</button></span>'; }
  function chips(name, list, label) { return '<div class="hx-chips" data-chips="' + name + '">' + list.map(chip).join('') + '<input maxlength="40" aria-label="' + esc(label) + '" placeholder="' + esc(T.addEnter) + '"></div>'; }
  function chipVals(box) { return [].map.call(box.querySelectorAll('.hx-chip>span'), function (c) { return c.textContent; }); }
  function addChip(inp) { var box = inp.closest('.hx-chips'), have = chipVals(box).map(function (s) { return s.toLowerCase(); }), n = 0;
    inp.value.split(/[,،]/).map(function (s) { return s.trim(); }).filter(Boolean).forEach(function (v) { if (have.indexOf(v.toLowerCase()) >= 0) return; have.push(v.toLowerCase()); inp.insertAdjacentHTML('beforebegin', chip(v)); n++; });
    inp.value = ''; if (n) box.dispatchEvent(new Event('change', { bubbles: true })); }
  document.addEventListener('keydown', function (e) { var inp = e.target.closest && e.target.closest('.hx-chips input'); if (!inp || e.isComposing || (e.key !== 'Enter' && e.key !== ',' && e.key !== '،')) return; e.preventDefault(); addChip(inp); });
  document.addEventListener('focusout', function (e) { var inp = e.target.closest && e.target.closest('.hx-chips input'); if (inp && inp.value.trim()) addChip(inp); }); // كلمة كُتبت من غير Enter كانت تضيع
  document.addEventListener('click', function (e) { var b = e.target.closest('.hx-chip [data-rm]'); if (!b) return; var box = b.closest('.hx-chips'); b.parentNode.remove(); box.querySelector('input').focus(); box.dispatchEvent(new Event('change', { bubbles: true })); });
  function secH(i, t, d) { return '<div class="hx-sec-h"><i>' + ic(i) + '</i><div><b>' + esc(t) + '</b>' + (d ? '<p>' + esc(d) + '</p>' : '') + '</div></div>'; }
  function kpi(n, t) { return '<div class="ui-kpi"><b>' + esc(n) + '</b><span>' + esc(t) + '</span></div>'; }
  function hero(cls, t, d) { return '<div class="hx-hero ' + cls + '"><span class="hx-dot"></span><div><b>' + esc(t) + '</b><p>' + esc(d) + '</p></div></div>'; }
  function saveBar() { return '<div class="hx-savebar"><button class="btn-primary">' + esc(T.save) + '</button></div>'; }
  function empty(i, t) { return '<div class="ds-state"><div class="ds-state-ico">' + ic(i, 'w-6 h-6') + '</div><div class="ds-state-text">' + esc(t) + '</div></div>'; }
  function dur(m) { m = +m; return m >= 60 ? f(T.hrs, Math.round(m / 6) / 10) : f(T.mins, m); }

  var B = window.HubX = { dirty: false, leave: T.leave };
  /* ---------- الالتقاط من الرسائل ---------- */
  B.auto = function (body) { body.innerHTML = '<div class="hx-card space-y-4">' + sw('on', X.auto, T.autoT, T.autoD) + '<div><b class="hx-l">' + esc(T.ctaT) + '</b><p class="hx-d">' + esc(T.ctaD) + '</p>' + chips('cta', X.cta || [], T.ctaT) + '</div><div class="hx-demo"><small>' + esc(T.demo) + '</small><p></p></div></div>';
    var on = body.querySelector('[name=on]'), box = body.querySelector('[data-chips]'), demo = body.querySelector('.hx-demo p');
    var paint = function () { var w = chipVals(box); demo.innerHTML = esc(T.demoMsg).replace(/\{w\}/g, function () { return '<mark>' + esc(w[0] || '…') + '</mark>'; }) + (document.documentElement.dir === 'rtl' ? ' ← ' : ' → ') + '<b class="text-lime-700">' + esc(T.captured) + '</b>'; }; paint();
    on.addEventListener('change', function () { var v = on.checked; save(on, function () { return api({ action: 'auto_capture', on: v ? 1 : '' }); }, function (j) { X.auto = v; B.mark('auto', v ? 1 : 0); toast(v ? f(T.autoOn, j.n || 0) : T.saved); }, '').then(function (ok) { if (!ok) on.checked = !v; }); });
    var tm, seq = 0; box.addEventListener('change', function () { paint(); clearTimeout(tm); tm = setTimeout(function () { var me = ++seq; api({ action: 'cta_save', words: chipVals(box).join(', ') }).then(function (j) { if (me !== seq) return; if (!j.ok) return toast(j.error || T.err, 'error');
      X.cta = j.words || []; toast(T.saved); if (!chipVals(box).length) { box.querySelector('input').insertAdjacentHTML('beforebegin', X.cta.map(chip).join('')); paint(); } }, function () { toast(T.err, 'error'); }); }, 600); }); };
  /* ---------- تتبع الموقع ---------- */
  B.track = function (body) { var c = X.track || {}, ts = X.trStat || {}, live = !!X.site && +ts.v > 0;
    var top = ts.top || [], mx = Math.max.apply(null, top.map(function (r) { return +r.n; }).concat([1]));
    body.innerHTML = '<form class="hx-pro hx-tr" data-no-ajax>' + (live ? hero('ok', T.trOn, f(T.trLast, ts.m)) : X.site ? hero('warn', T.trWait, T.trWaitD) : hero('off', T.trOff, T.trOffD)) + '<div class="ui-kpis" style="grid-column:1/-1">' + kpi(num(ts.v), T.trV) + kpi(num(ts.h), T.trH) + kpi(num(ts.l), T.trL) + '</div><div class="hx-pro-main">' +
      '<section class="hx-sec"><ol class="hx-steps"><li class="' + (X.site ? 'done' : 'on') + '"><b>1</b>' + esc(T.tr1) + '</li><li class="' + (live ? 'done' : X.site ? 'on' : '') + '"><b>2</b>' + esc(T.tr2) + '</li><li class="' + (live ? 'on' : '') + '"><b>3</b>' + esc(T.tr3) + '</li></ol></section>' +
      '<section class="hx-sec">' + secH('globe', T.site, '') + '<input name="site" class="input" dir="ltr" inputmode="url" maxlength="300" aria-label="' + esc(T.site) + '" placeholder="https://" value="' + esc(X.site) + '"></section>' +
      '<section class="hx-sec">' + secH('copy', T.snippet, T.snipD) + '<div class="hx-code" dir="ltr"><code>' + esc(X.trackJs) + '</code><button type="button" class="btn-ghost !py-1 !text-xs" data-cp>' + ic('copy') + esc(T.copy) + '</button></div></section>' +
      '<section class="hx-sec">' + secH('eye', T.hot, T.hotD) + chips('hot', String(c.hot || '').split(',').map(function (x) { return x.trim(); }).filter(Boolean), T.hot) + '</section>' +
      '<section class="hx-sec">' + secH('chart', T.trTop, '') + (top.length ? '<div class="hx-top">' + top.map(function (r) { return '<div><span dir="ltr">' + esc(String(r.url).replace(/^https?:\/\/[^/]+/, '') || '/') + '</span><em style="--w:' + Math.round(100 * r.n / mx) + '%"></em><b>' + num(r.n) + '</b></div>'; }).join('') + '</div>' : '<p class="qx-none">' + esc(T.trNone) + '</p>') + '</section></div>' +
      '<aside class="hx-pro-side"><section class="hx-sec">' + sw('btn', !!+c.btn, T.waBtn, T.waBtnD) + '<div class="hx-tr-wa"><label class="hx-l">' + esc(T.waNum) + '<input name="wa" type="tel" maxlength="20" class="input" dir="ltr" value="' + esc(c.wa) + '"></label><label class="hx-l">' + esc(T.btnLabel) + '<input name="label" maxlength="40" class="input" dir="auto" value="' + esc(c.label) + '"></label><label class="hx-l">' + esc(T.color) + '<input type="color" name="color" class="input !h-10 !p-1" value="' + esc(c.color) + '"></label></div>' +
      '<div class="hx-site hx-site-pro" aria-hidden="true"><div class="hx-site-bar"><s></s><s></s><s></s><em dir="ltr">' + esc((X.site || 'https://example.com').replace(/^https?:\/\//, '')) + '</em></div><div class="hx-site-body"><u></u><u></u><u class="sh"></u></div><i data-wab>' + ic('chat') + ' <b></b></i></div></section></aside>' + saveBar() + '</form>';
    var fm = body.querySelector('form'), wab = fm.querySelector('[data-wab]'), el = fm.elements;
    var p = function () { wab.style.background = el.color.value; wab.querySelector('b').textContent = el.label.value || T.chatUs; wab.style.display = el.btn.checked ? '' : 'none'; }; p(); fm.addEventListener('input', p);
    fm.querySelector('[data-cp]').onclick = function () { clip(X.trackJs); };
    fm.addEventListener('submit', function (e) { e.preventDefault(); if (el.btn.checked && el.wa.value.replace(/\D/g, '').length < 8) { el.wa.focus(); return toast(T.waNeed, 'error'); }
      var d = { action: 'track_save', site: el.site.value, hot: chipVals(fm.querySelector('[data-chips]')).join(', '), btn: el.btn.checked ? 1 : '', wa: el.wa.value, label: el.label.value, color: el.color.value };
      save(fm.querySelector('.hx-savebar button'), function () { return api(d); }, function (j) { X.site = j.site != null ? j.site : d.site; X.track = { hot: d.hot, btn: d.btn, wa: d.wa, label: d.label, color: d.color }; B.mark('track', X.site ? 1 : 0); B.track(fresh(body)); }); }); };
  /* لوحة تُعاد رسمها: عنصر جديد حتى لا تتكرر المستمعات */
  function fresh(body) { var n = body.cloneNode(false); body.replaceWith(n); return n; }
  /* ---------- رسائل واتساب الجاهزة ---------- */
  B.tpl = function (body) { var list, cur = 0, V = T.vars || {}; body = fresh(body);
    function load() { list = (X.tpl || []).map(function (t, i) { return { n: t.n, b: t.b, o: i }; }); } load(); // o = مكانه في المحفوظ، وغيابه يعني قالبًا لم يُحفظ بعد
    function fill(t) { return String(t || '').split('{name}').join(T.sampleName).split('{company}').join(T.sampleCo).split('{me}').join(T.sampleMe).split('{book}').join('https://…/book'); }
    function warn(x) { return x && String(x.b).indexOf('{book}') >= 0 && !X.bookOn ? '<p class="hx-note">' + ic('alert') + ' ' + esc(T.bookOffV) + '</p>' : ''; }
    function paint() { var x = list[cur];
      body.innerHTML = '<div class="grid md:grid-cols-[minmax(0,1fr)_260px] gap-4"><div class="hx-card space-y-3"><div class="ui-tabs" role="tablist">' + list.map(function (t, i) { return '<button type="button" role="tab" data-t="' + i + '" aria-selected="' + (i === cur) + '">' + esc(t.n || T.untitled) + '</button>'; }).join('') + (list.length < 10 ? '<button type="button" data-new>+ ' + esc(T.tplAdd) + '</button>' : '') + '</div>' +
        (x ? '<label class="hx-l">' + esc(T.tplName) + '<input class="input font-bold" data-n value="' + esc(x.n) + '" maxlength="40"></label><label class="hx-l">' + esc(T.tplText) + '<textarea class="input" rows="6" dir="auto" data-b data-ai="improve,shorten,cta,translate_en,translate_ar" maxlength="1000">' + esc(x.b) + '</textarea></label><div class="flex flex-wrap gap-1">' + Object.keys(V).map(function (v) { return '<button type="button" class="pd-var" data-v="' + v + '" title="' + v + '">' + esc(V[v]) + '</button>'; }).join('') + '</div><div data-w>' + warn(x) + '</div>' +
          '<div class="flex gap-2 justify-end"><button type="button" class="btn-danger-ghost" data-rmt>' + esc(T.tplDel) + '</button><button type="button" class="btn-primary" data-save>' + esc(T.save) + '</button></div>' : empty('chat', T.noTpl)) + '</div>' +
        '<div class="hx-wa" aria-label="' + esc(T.preview) + '"><div class="hx-wa-top">' + ic('chat') + ' ' + esc(T.sampleName) + '</div><div class="hx-wa-body"><p class="hx-bub" dir="auto">' + esc(fill(x ? x.b : '')) + '</p></div></div></div>'; }
    paint();
    body.addEventListener('input', function (e) { var x = list[cur]; if (!x) return; if (e.target.matches('[data-n]')) { x.n = e.target.value; body.querySelector('[data-t="' + cur + '"]').textContent = x.n || T.untitled; } if (e.target.matches('[data-b]')) { x.b = e.target.value; body.querySelector('.hx-bub').textContent = fill(x.b); body.querySelector('[data-w]').innerHTML = warn(x); } });
    body.addEventListener('click', function (e) { var b;
      if ((b = e.target.closest('[data-t]'))) { cur = +b.dataset.t; return paint(); }
      if (e.target.closest('[data-new]')) { list.push({ n: '', b: T.tplNew }); cur = list.length - 1; paint(); body.querySelector('[data-n]').focus(); B.dirty = true; return; }
      if ((b = e.target.closest('[data-v]'))) { var ta = body.querySelector('[data-b]'), s = ta.selectionStart, n = ta.selectionEnd; ta.setRangeText(b.dataset.v, s, n, 'end'); ta.dispatchEvent(new Event('input', { bubbles: true })); ta.focus(); return; }
      if ((b = e.target.closest('[data-rmt]'))) { if (list.length < 2) return toast(T.tplLast, 'error'); var i = cur;
        return ask(f(T.tplDelQ, list[i].n || T.untitled), { danger: true }).then(function (ok) { if (!ok) return; var o = list[i].o;
          var drop = function () { list.splice(i, 1); cur = Math.max(0, i - 1); paint(); B.dirty = list.some(function (x) { var s = x.o == null ? null : X.tpl[x.o]; return !s || s.n !== x.n || s.b !== x.b; }); };
          if (o == null) return drop(); // لم يُحفظ أصلًا
          if (X.tpl.length < 2) return toast(T.tplLast, 'error');
          var next = X.tpl.filter(function (_, k) { return k !== o; }); // من المحفوظ لا من الشاشة: تعديلات القوالب الأخرى تبقى أمامك بلا حفظ
          save(b, function () { return api({ action: 'tpl_save', tpl: JSON.stringify(next) }); }, function (j) { X.tpl = j.tpl || next; list.forEach(function (x) { if (x.o != null && x.o > o) x.o--; }); drop(); }); }); }
      if ((b = e.target.closest('[data-save]'))) persist(b, list, cur); });
    function persist(btn, next, at) { save(btn, function () { return api({ action: 'tpl_save', tpl: JSON.stringify(next) }); }, function (j) { X.tpl = j.tpl || next; load(); cur = Math.min(at, list.length - 1); paint(); }); } };
  /* ---------- سرعة الرد والتوزيع ---------- */
  B.sla = function (body) { var s = X.sla || {}, rules = (X.routes || []).map(function (r) { return Object.assign({}, r); }), F = T.routeF || {}, ss = X.slStat || {}, ST = Object.keys(X.stages || {}).filter(function (k) { return k !== 'won' && k !== 'lost'; });
    var opt = function (v, l, cur) { return '<option value="' + esc(v) + '"' + (String(v) === String(cur) ? ' selected' : '') + '>' + esc(l) + '</option>'; };
    var mem = function (v) { return (X.members[v] ? '' : opt(v || '', T.gone, v || '')) + Object.keys(X.members).map(function (k) { return opt(k, X.members[k], v); }).join(''); }; // قاعدة لعضو غادر: كانت تظهر باسم عضو آخر
    function valIn(r, i) { var a = ' data-r="value" data-i="' + i + '" aria-label="' + esc(F[r.field] || '') + '"';
      if (r.field === 'country') { var cc = X.ccs || [], v = r.value || X.wsCc; return '<select' + a + '>' + cc.filter(function (c) { return c[0] === X.wsCc; }).concat(cc.filter(function (c) { return c[0] !== X.wsCc; })).map(function (c) { return opt(c[0], c[1], v); }).join('') + '</select>'; }
      if (r.field === 'source') return '<select' + a + '>' + Object.keys(X.srcs || {}).map(function (k) { return opt(k, X.srcs[k], r.value); }).join('') + '</select>';
      return '<input' + a + ' maxlength="60" value="' + esc(r.value) + '" dir="' + (r.field === 'phone' ? 'ltr' : 'auto') + '" placeholder="' + (r.field === 'phone' ? '+966' : '') + '">'; }
    function rulesHtml() { return rules.map(function (r, i) { return '<div class="hx-rule">' + esc(T.ifW) + ' <select data-r="field" data-i="' + i + '" aria-label="' + esc(T.ifW) + '">' + Object.keys(F).map(function (k) { return opt(k, F[k], r.field); }).join('') + '</select> ' + valIn(r, i) + ' ' + esc(T.then) + ' <select data-r="owner" data-i="' + i + '" aria-label="' + esc(T.then) + '">' + mem(r.owner) + '</select><button type="button" data-rr="' + i + '" aria-label="' + esc(T.delRule) + '" title="' + esc(T.delRule) + '">' + ic('trash') + '</button></div>'; }).join('') || '<p class="qx-none">' + esc(T.noRules) + '</p>'; }
    var none = !ss.n && !ss.late;
    body.innerHTML = '<form class="hx-pro hx-sl" data-no-ajax>' + (ss.late ? hero('warn', f(T.slBad, num(ss.late)), ss.pct == null ? '' : f(T.slPct, ss.pct + '%')) : none ? hero('off', T.slNo, '') : hero('ok', T.slOk, ss.pct == null ? '' : f(T.slPct, ss.pct + '%'))) +
      '<div class="ui-kpis" style="grid-column:1/-1">' + kpi(ss.avg == null ? '—' : dur(ss.avg), T.slAvg) + kpi(num(ss.n), T.slN) + kpi(num(ss.late), T.slLate) + '</div><div class="hx-sl-grid"><section class="hx-sec">' + secH('clock', T.slaT, T.slaD) + '<div class="hx-range"><input type="range" name="mins" min="5" max="1440" step="5" aria-label="' + esc(T.slaT) + '" value="' + (+s.mins || 60) + '"><b data-mv></b></div>' +
      '<div class="abx-quick">' + [15, 30, 60, 240, 1440].map(function (m) { return '<button type="button" data-m="' + m + '">' + esc(dur(m)) + '</button>'; }).join('') + '</div>' +
      '<label class="hx-l">' + esc(T.moveT) + '<div class="flex items-center gap-2"><input type="number" name="move_hours" min="0" max="72" class="input !w-24" value="' + (+s.move_hours || 0) + '"><span class="text-xs text-ink-500">' + esc(T.moveD) + '</span></div></label><label class="hx-l">' + esc(T.idT) + '<div class="flex items-center gap-2"><input type="number" name="idle" min="0" max="180" class="input !w-24" value="' + (+s.idle || 0) + '"><span class="text-xs text-ink-500">' + esc(T.idD) + '</span></div></label></section>' +
      '<section class="hx-sec">' + secH('route', T.routeT, T.routeD) + '<div data-rules class="space-y-2">' + rulesHtml() + '</div><button type="button" class="btn-ghost !text-xs" data-ar>+ ' + esc(T.addRule) + '</button>' + sw('rr', !!+s.rr, T.rrT, T.rrD) + '</section></div>' +
      '<section class="hx-sec">' + secH('chart', T.probT, T.probD) + ST.map(function (k) { var v = +(X.probs || {})[k] || 0; return '<label class="hx-prob"><span>' + esc(X.stages[k]) + '</span><input type="range" min="0" max="100" data-pk="' + esc(k) + '" value="' + v + '"><b></b></label>'; }).join('') + '</section>' + saveBar() + '</form>';
    var fm = body.querySelector('form'), box = fm.querySelector('[data-rules]'), el = fm.elements;
    var p = function () { fm.querySelector('[data-mv]').textContent = dur(el.mins.value); fm.querySelectorAll('.hx-prob').forEach(function (r) { r.querySelector('b').textContent = r.querySelector('input').value + '%'; }); fm.querySelectorAll('[data-m]').forEach(function (b) { b.classList.toggle('on', b.dataset.m === el.mins.value); }); }; p();
    fm.addEventListener('input', function (e) { p(); var x = e.target; if (x.dataset.r) rules[+x.dataset.i][x.dataset.r] = x.value; });
    fm.addEventListener('change', function (e) { var x = e.target; if (!x.dataset.r) return; var r = rules[+x.dataset.i]; r[x.dataset.r] = x.value;
      if (x.dataset.r === 'field') { r.value = r.field === 'source' ? Object.keys(X.srcs || {})[0] || '' : r.field === 'country' ? X.wsCc : ''; box.innerHTML = rulesHtml(); box.querySelector('[data-r="value"][data-i="' + x.dataset.i + '"]').focus(); } });
    fm.addEventListener('click', function (e) { var b; if ((b = e.target.closest('[data-m]'))) { el.mins.value = b.dataset.m; B.dirty = true; p(); }
      if (e.target.closest('[data-ar]')) { if (rules.length >= 20) return toast(T.ruleMax, 'error'); rules.push({ field: 'source', value: Object.keys(X.srcs || {})[0] || '', owner: Object.keys(X.members)[0] || '' }); B.dirty = true; box.innerHTML = rulesHtml(); }
      if ((b = e.target.closest('[data-rr]'))) { rules.splice(+b.dataset.rr, 1); B.dirty = true; box.innerHTML = rulesHtml(); } });
    fm.addEventListener('submit', function (e) { e.preventDefault(); if (rules.some(function (r) { return !String(r.value || '').trim() || !X.members[r.owner]; })) return toast(T.ruleVal, 'error');
      var d = { action: 'sla_save', mins: el.mins.value, move_hours: el.move_hours.value, idle: el.idle.value, rr: el.rr.checked ? '1' : '0' }, pr = {};
      fm.querySelectorAll('[data-pk]').forEach(function (i) { d['prob[' + i.dataset.pk + ']'] = pr[i.dataset.pk] = i.value; });
      rules.forEach(function (r, i) { d['rule[' + i + '][field]'] = r.field; d['rule[' + i + '][value]'] = r.value; d['rule[' + i + '][owner]'] = r.owner; });
      save(fm.querySelector('.hx-savebar button'), function () { return api(d); }, function () { X.sla = { mins: d.mins, move_hours: d.move_hours, idle: d.idle, rr: +d.rr }; X.routes = rules.map(function (r) { return Object.assign({}, r); }); Object.assign(X.probs, pr); }); }); };
  /* ---------- الحجز ونموذج التواصل ---------- */
  B.book = function (body) { var fc = X.form || {}, bc = X.book || {}, up = X.up || {}, D = T.days || [];
    var link = function (u) { return '<div class="flex flex-wrap items-center gap-2"><code class="flex-1 min-w-0 truncate text-xs" dir="ltr">' + esc(u) + '</code><button type="button" class="btn-ghost !py-1 !text-xs" data-copy="' + esc(u) + '">' + esc(T.copy) + '</button><a class="btn-ghost !py-1 !text-xs" target="_blank" rel="noopener" href="' + esc(u) + '">' + esc(T.open) + '</a><button type="button" class="btn-ghost !py-1 !text-xs" data-qr="' + esc(u) + '" data-qrn="">QR</button></div>'; };
    var inp = function (n, l, v, a) { return '<label class="hx-l">' + esc(l) + '<input name="' + n + '" class="input" ' + (a || 'dir="auto"') + ' value="' + esc(v) + '"></label>'; };
    body.innerHTML = '<div class="grid xl:grid-cols-2 gap-4 items-start"><form class="hx-sec" data-bf data-no-ajax>' + secH('calendar', T.bookT, T.bookD) + sw('on', X.bookOn, T.bookOn, f(T.bookUp, num(up.n)) + (up.m ? ' · ' + f(T.bookNext, up.m) : '')) + '<div data-lk>' + (X.bookOn ? link(X.bookUrl) : '') + '</div>' + inp('title', T.fTitle, bc.title || '', 'dir="auto" maxlength="120"') +
      '<div><b class="hx-l">' + esc(T.days1) + '</b><div class="flex flex-wrap gap-1 mt-1">' + D.map(function (d, i) { return '<label class="pd-chipr"><input type="checkbox" name="days" value="' + i + '"' + ((bc.days || []).map(Number).indexOf(i) >= 0 ? ' checked' : '') + '><span>' + esc(d) + '</span></label>'; }).join('') + '</div></div>' +
      '<div class="grid gap-2" style="grid-template-columns:repeat(auto-fit,minmax(130px,1fr))">' + inp('from', T.from, bc.from, 'type="time" required') + inp('to', T.to, bc.to, 'type="time" required') + inp('len', T.len, bc.len, 'type="number" min="15" max="240" required') + inp('ahead', T.ahead, bc.ahead, 'type="number" min="1" max="60" required') + inp('notice', T.notice, bc.notice, 'type="number" min="0" max="72" required') + '</div><div class="hx-slots" data-slots></div><button class="btn-primary">' + esc(T.save) + '</button></form>' +
      '<form class="hx-sec" data-ff data-no-ajax>' + secH('file', T.formT, X.formsN ? f(T.formHas, X.formsN) : T.formD) + link(X.formUrl) + (X.formsN ? '' : sw('on', X.formOn, T.formOn) + '<div class="grid grid-cols-[1fr_70px] gap-2">' + inp('title', T.fTitle, fc.title || '', 'dir="auto" maxlength="120"') + inp('color', T.color, fc.color || '#078248', 'type="color" style="padding:4px"') + '</div>' + inp('thanks', T.thanks, fc.thanks || '', 'dir="auto" maxlength="300"') +
      '<div class="flex flex-wrap gap-4">' + sw('company', !!+fc.company, T.askCo) + sw('message', !!+fc.message, T.askMsg) + (X.formQ ? sw('qualify', !!+fc.qualify, f(T.askQ, X.formQ)) : '') + '</div><button class="btn-primary">' + esc(T.save) + '</button>') + '<a class="btn-ghost justify-self-start" href="' + esc(X.formsUrl) + '">' + esc(T.formGo) + '</a></form></div>';
    var bf = body.querySelector('[data-bf]'), ff = body.querySelector('[data-ff]'), b = bf.elements, n = 0;
    var slots = function () { var a = b.from.value.split(':'), z = b.to.value.split(':'), s = +a[0] * 60 + +a[1], e2 = +z[0] * 60 + +z[1], L = Math.max(15, +b.len.value || 30), o = []; n = 0;
      for (var m = s; m + L <= e2; m += L) { n++; if (o.length < 12) o.push(('0' + Math.floor(m / 60)).slice(-2) + ':' + ('0' + m % 60).slice(-2)); }
      bf.querySelector('[data-slots]').innerHTML = n ? '<small>' + esc(f(T.slotsP, X.tz || '')) + '</small>' + o.map(function (x) { return '<i>' + x + '</i>'; }).join('') + (n > o.length ? '<i>+' + (n - o.length) + '</i>' : '') : '<small class="text-red-600">' + esc(T.slotsNo) + '</small>'; };
    bf.addEventListener('input', slots); slots();
    bf.addEventListener('submit', function (e) { e.preventDefault(); var days = [].filter.call(bf.querySelectorAll('[name=days]'), function (c) { return c.checked; }).map(function (c) { return +c.value; }); if (!days.length) return toast(T.dayNo, 'error'); if (!n) return toast(T.slotsNo, 'error');
      var d = { title: b.title.value, from: b.from.value, to: b.to.value, len: b.len.value, ahead: b.ahead.value, notice: b.notice.value }, on = b.on.checked;
      save(bf.querySelector('button.btn-primary'), function () { return api(Object.assign({ action: 'book_save', on: on ? 1 : '', 'days[]': days }, d)); }, function (j) { X.bookOn = on; X.book = Object.assign({}, bc, d, { days: days }); bc = X.book; X.bookUrl = j.url || X.bookUrl; bf.querySelector('[data-lk]').innerHTML = on ? link(X.bookUrl) : ''; B.mark('book', on ? 1 : 0); }); });
    ff.addEventListener('submit', function (e) { e.preventDefault(); if (X.formsN) return; var q = ff.elements, d = { title: q.title.value, thanks: q.thanks.value, color: q.color.value, company: q.company.checked ? 1 : '', message: q.message.checked ? 1 : '' }, on = q.on.checked, x = { action: 'form_save', on: on ? 1 : '' }; if (q.qualify) { x.qualify_set = 1; d.qualify = q.qualify.checked ? 1 : ''; }
      save(ff.querySelector('button.btn-primary'), function () { return api(Object.assign(x, d)); }, function () { X.formOn = on; Object.assign(fc, d); X.form = fc; }); }); };

  /* ---------- تحسين الأدوات ---------- */
  var E = window.HubE = {};
  E.wa = function (sec) { if (sec.dataset.hx) return; sec.dataset.hx = 1; var msg = sec.querySelector('#wa-msg'), ph = sec.querySelector('#wa-ph'); if (!msg) return;
    sec.querySelector('#wa-form').insertAdjacentHTML('afterend', '<div class="hx-wa mt-3" aria-hidden="true"><div class="hx-wa-top">' + ic('chat') + ' <span data-pn dir="ltr"></span></div><div class="hx-wa-body"><p class="hx-bub out" dir="auto"></p></div></div>');
    var p = function () { sec.querySelector('[data-pn]').textContent = '+' + (ph.value.replace(/\D/g, '') || '…'); sec.querySelector('.hx-bub').textContent = (msg.value.trim() + ' #Ab12Cd3').trim(); }; msg.addEventListener('input', p); ph.addEventListener('input', p); p(); };
  E.lp = function (sec) { if (sec.dataset.hx) return; sec.dataset.hx = 1; var fm = sec.querySelector('#lp-form'); if (!fm) return; var el = fm.elements;
    var pv = document.createElement('div'); pv.className = 'hx-lp md:col-span-2'; fm.insertBefore(pv, fm.lastElementChild); pv.innerHTML = '<small>' + esc(T.preview) + '</small><div class="hx-lp-pg"><div class="hx-lp-img"></div><b dir="auto"></b><p dir="auto"></p><i></i></div>';
    var img = pv.querySelector('.hx-lp-img'), btn = pv.querySelector('i');
    var p = function () { var u = ''; try { u = el.img.value ? new URL(el.img.value).href : ''; } catch (e) {} img.style.backgroundImage = /^https:/i.test(u) ? 'url("' + u.replace(/["\\\n)]/g, encodeURIComponent) + '")' : ''; pv.querySelector('b').textContent = el.title.value || T.lpTitle; pv.querySelector('p').textContent = el.sub.value; btn.textContent = el.cta.value || T.lpCta; btn.style.background = el.color.value; };
    fm.addEventListener('input', p); fm.addEventListener('lp:fill', p); p(); };
  E.card = function (sec) { if (sec.dataset.hx) return; sec.dataset.hx = 1; var inp = sec.querySelector('#card-f'); if (!inp) return; var lb = inp.closest('label'); lb.className = 'hx-drop'; lb.insertAdjacentHTML('afterbegin', '<span class="hx-drop-ic">' + ic('camera', 'w-8 h-8') + '</span><b>' + esc(T.dropT) + '</b><small>' + esc(T.dropD) + '</small>');
    ['dragover', 'dragleave', 'drop'].forEach(function (ev) { lb.addEventListener(ev, function (e) { e.preventDefault(); lb.classList.toggle('over', ev === 'dragover'); if (ev === 'drop' && e.dataTransfer.files[0]) { var dt = new DataTransfer(); dt.items.add(e.dataTransfer.files[0]); inp.files = dt.files; inp.dispatchEvent(new Event('change', { bubbles: true })); } }); }); };

  /* ---------- برنامج الإحالة ---------- */
  B.ref = function (body) { var D = X.ref || {}, L = D.T || {}, C = D.cfg || {}, paid = D.paid || {}, A = D.amb || [], st = {}, tab = 'amb', flt = 'all', q = '', opened = {}; body = fresh(body);
    var SG = D.stages || {}; Object.keys(SG).forEach(function (k) { st[k] = String(SG[k]); });
    function due(a) { return Math.max(0, (C.when === 'lead' ? a.n : a.w) - (+paid[a.id] || 0)); }
    function msg(a) { return String(C.msg || '').split('{name}').join((a.name || '').split(/\s+/)[0]).split('{link}').join(a.link).split('{give}').join(C.give || '').split('{get}').join(C.get || ''); }
    function pct(o) { return o && o.a ? Math.round(o.w / o.a * 100) : null; }
    var rev = A.reduce(function (s, a) { return s + a.v; }, 0), p1 = pct(D.all), p2 = pct(D.oth), cur = D.cur ? ' ' + D.cur : '';
    function kpis() { return '<div class="ui-kpis">' + kpi(num((D.all || {}).a), L.k1) + kpi(p1 == null ? '—' : p1 + '%', L.k2) + kpi(p2 == null ? '—' : p2 + '%', L.k3) + kpi(num(Math.round(rev)) + cur, L.k4) + '</div>' + ((D.all || {}).a >= 5 && p2 && p1 > p2 ? '<p class="hx-note mb-3">' + ic('chart') + ' ' + esc(f(L.better, (p1 / p2).toFixed(1))) + '</p>' : '') + (+C.on ? '' : '<p class="hx-note mb-3">' + ic('alert') + ' ' + esc(L.offN) + '</p>'); }
    function row(a) { var d = due(a);
      return '<div class="hx-amb" data-id="' + a.id + '"><span class="hx-av" aria-hidden="true">' + esc(Array.from(a.name || '?')[0]) + '</span><div class="min-w-0 flex-1"><b class="truncate block" dir="auto">' + esc(a.name) + '</b><small>' + esc(st[a.stage] || a.stage) + (a.co ? ' · ' + esc(a.co) : '') + '</small>' +
        '<div class="hx-amb-m"><i>' + esc(f(L.ref, a.n)) + '</i><i>' + esc(f(L.won, a.w)) + '</i>' + (a.v ? '<i>' + num(Math.round(a.v)) + esc(cur) + '</i>' : '') + (d ? '<em>' + esc(f(L.due, d)) + '</em>' : '') + (opened[a.id] ? '<i>' + esc(L.opened) + '</i>' : '') + '</div></div>' +
        '<div class="flex flex-wrap gap-1 shrink-0">' + (d && X.manage ? '<button type="button" class="hx-paid" data-paid>' + esc(L.gave) + '</button>' : '') + '<button type="button" class="btn-ghost !py-1.5 !px-2" data-cp title="' + esc(L.copy) + '" aria-label="' + esc(L.copy) + '">' + ic('copy') + '</button>' +
        (a.wa ? '<a class="btn-primary !py-1.5 !text-xs" data-wa target="_blank" rel="noopener" href="https://wa.me/' + esc(a.wa) + '?text=' + encodeURIComponent(msg(a)) + '">' + esc(L.send) + '</a>' : '<span class="text-xs text-ink-500 self-center">' + esc(L.noWa) + '</span>') + '</div></div>'; }
    function pick() { return A.filter(function (a) { return (!q || (a.name + ' ' + a.co).toLowerCase().indexOf(q) >= 0) && (flt === 'all' || (flt === 'due' ? due(a) > 0 : !a.n)); }); }
    function list() { var r = pick(); return r.length ? r.map(row).join('') : empty('users', A.length ? L.noHit : L.none); }
    function amb() { return kpis() + (A.length ? '<div class="flex flex-wrap items-center gap-2 mb-2"><label class="mk-search !w-56 !h-9"><input type="search" data-q aria-label="' + esc(L.find) + '" placeholder="' + esc(L.find) + '" value="' + esc(q) + '"></label>' +
      '<div class="hx-seg" role="group">' + [['all', L.fAll], ['due', L.fDue], ['new', L.fNew]].map(function (x) { return '<button type="button" data-f="' + x[0] + '" aria-pressed="' + (flt === x[0]) + '"' + (flt === x[0] ? ' class="on"' : '') + '>' + esc(x[1]) + '</button>'; }).join('') + '</div>' +
      '<button type="button" class="btn-ghost !text-xs ms-auto" data-queue title="' + esc(L.queueD) + '">' + esc(L.queue) + '</button></div>' : '') + '<div class="hx-ambs" data-list>' + list() + '</div>' + (D.more ? '<p class="text-xs text-ink-500 mt-2">' + esc(L.more) + '</p>' : '') +
      ((D.feed || []).length ? '<b class="block text-sm mt-4 mb-2">' + esc(L.feed) + '</b><ul class="hx-feed">' + D.feed.map(function (x) { return '<li><b>' + esc(x.n) + '</b> <small>' + esc(f(L.by, x.by)) + ' · ' + esc(st[x.st] || x.st) + ' · ' + esc(x.at) + '</small></li>'; }).join('') + '</ul>' : ''); }
    var EX = { name: T.sampleName, link: 'https://…' };
    function set() { return '<form data-rf data-no-ajax class="hx-sec">' + sw('on', +C.on, L.on, L.onS) + '<div class="grid sm:grid-cols-2 gap-3"><label class="hx-l">' + esc(L.give) + '<input class="input" name="give" maxlength="120" value="' + esc(C.give) + '" placeholder="' + esc(L.giveP) + '"></label>' +
        '<label class="hx-l">' + esc(L.get) + '<input class="input" name="get" maxlength="120" value="' + esc(C.get) + '" placeholder="' + esc(L.getP) + '"></label></div>' +
        '<fieldset><legend class="hx-l">' + esc(L.when) + '</legend><div class="flex flex-wrap gap-4 mt-1">' + [['lead', L.wLead], ['won', L.wWon]].map(function (x) { return '<label class="flex items-center gap-2 text-sm"><input type="radio" name="when" value="' + x[0] + '"' + (C.when === x[0] ? ' checked' : '') + '> ' + esc(x[1]) + '</label>'; }).join('') + '</div></fieldset>' +
        '<label class="hx-l">' + esc(L.msg) + '<textarea class="input" rows="4" name="msg" dir="auto" maxlength="1000">' + esc(C.msg) + '</textarea><small class="text-ink-500">' + esc(L.vars) + ' <span dir="ltr">{name} {link} {give} {get}</span></small></label>' +
        '<div><span class="hx-l">' + esc(L.prev) + '</span><div class="hx-bub out" data-pv dir="auto" style="white-space:pre-wrap">' + esc(msg(A[0] || EX)) + '</div></div><button class="btn-primary">' + esc(L.save) + '</button></form>'; }
    function paint() { body.innerHTML = (X.manage ? '<div class="ui-tabs" role="tablist">' + [['amb', L.tAmb + ' (' + A.length + (D.more ? '+' : '') + ')'], ['set', L.tSet]].map(function (x) { return '<button type="button" role="tab" data-tb="' + x[0] + '" aria-selected="' + (tab === x[0]) + '">' + esc(x[1]) + '</button>'; }).join('') + '</div>' : '') + '<div>' + (tab === 'amb' ? amb() : set()) + '</div>'; }
    function relist() { var l = body.querySelector('[data-list]'); if (l) l.innerHTML = list(); }
    function queue() { var a = pick().filter(function (x) { return x.wa && !opened[x.id]; })[0]; if (!a) return toast(L.qDone); if (window.open('https://wa.me/' + a.wa + '?text=' + encodeURIComponent(msg(a)), '_blank', 'noopener') !== undefined) { opened[a.id] = 1; relist(); } }
    body.addEventListener('click', function (e) { var t = e.target, b;
      if ((b = t.closest('[data-tb]'))) { if (b.dataset.tb === tab) return; var go = function () { B.dirty = false; C = D.cfg; tab = b.dataset.tb; paint(); }; return B.dirty ? ask(T.leave, {}).then(function (ok) { if (ok) go(); }) : go(); }
      if ((b = t.closest('[data-f]'))) { flt = b.dataset.f; body.querySelectorAll('[data-f]').forEach(function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', x === b); }); relist(); return; }
      if (t.closest('[data-queue]')) return queue();
      var r = t.closest('[data-id]'); if (!r) return; var a = A.filter(function (x) { return x.id === +r.dataset.id; })[0];
      if (t.closest('[data-wa]')) { opened[a.id] = 1; setTimeout(relist, 50); }
      if (t.closest('[data-cp]')) clip(a.link);
      if ((b = t.closest('[data-paid]'))) ask(f(L.gaveQ, due(a), a.name), { ok: L.gave }).then(function (ok) { if (!ok) return; save(b, function () { return send(X.self, { action: 'ref_paid', lead: a.id }).then(function (j) { if (j.n != null) paid[a.id] = j.n; return j; }); }).then(relist); }); });
    body.addEventListener('input', function (e) { if (e.target.matches('[data-q]')) { e.stopPropagation(); q = e.target.value.trim().toLowerCase(); relist(); return; }
      var fm = e.target.closest('[data-rf]'); if (fm) { var x = fm.elements; C = Object.assign({}, C, { give: x.give.value, get: x.get.value, msg: x.msg.value, when: x.when.value }); fm.querySelector('[data-pv]').textContent = msg(A[0] || EX); } });
    body.addEventListener('submit', function (e) { var fm = e.target.closest('[data-rf]'); if (!fm) return; e.preventDefault(); var x = fm.elements; if (x.msg.value.indexOf('{link}') < 0) { x.msg.focus(); return toast(L.needLink, 'error'); }
      var d = { give: x.give.value, get: x.get.value, msg: x.msg.value, when: x.when.value || 'won' }, on = x.on.checked ? 1 : '';
      save(fm.querySelector('button.btn-primary'), function () { return send(X.self, Object.assign({ action: 'ref_cfg', on: on }, d)); }, function () { C = D.cfg = Object.assign({}, C, d, { on: on ? 1 : 0 }); B.mark('ref', on ? 1 : 0); }); });
    paint(); };
  B.mark = function () {}; // يعرّفها hub.js: حالة القسم في القائمة
})();
