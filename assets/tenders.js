/* المنافسات والمناقصات: قايمة بكروت أرقام، بوب أب التفاصيل، وحفظ/تقديم/صفقة/إخفاء لصف أو لكذا صف */
(function () {
  var C = window.TND, root = document.getElementById('tnd'); if (!C || !root || root.dataset.tndInit) return; root.dataset.tndInit = '1'; var L = C.L; // مرة واحدة بس: لو اتشغّل مرتين الضغطة الافتراضية على "تناسبك" بتلغي نفسها
  // سويتش العرض: نشطة / مرساة — بيبدّل data-view على الجذر ويظهر/يخفي اللوحات (في ملف خارجي عشان يشتغل مع SPA)
  (function () {
    var btns = root.querySelectorAll('[data-view-btn]'); if (!btns.length) return;
    function show(v) {
      root.setAttribute('data-view', v);
      btns.forEach(function (b) { b.classList.toggle('on', b.dataset.viewBtn === v); });
      root.querySelectorAll('[data-view-pane]').forEach(function (p) { p.hidden = p.dataset.viewPane !== v; });
      root.querySelectorAll('[data-side]').forEach(function (p) { p.hidden = p.dataset.side !== v; });
    }
    btns.forEach(function (b) { b.addEventListener('click', function () { show(b.dataset.viewBtn); }); });
  })();
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
  function req(d) { return fetch(C.url, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function copy(txt, ok, bad) {
    var old = function () { var t = document.createElement('textarea'); t.value = txt; t.style.cssText = 'position:fixed;opacity:0'; (document.querySelector('dialog[open]') || document.body).appendChild(t); t.select(); var r = false; try { r = document.execCommand('copy'); } catch (e) {} t.remove(); (r ? ok : bad)(); };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(txt).then(ok, old); else old();
  }
  // الجديد يُعرض بزر: لا نعيد تحميل الصفحة والمستخدم يقرأ أو يكتب
  function news(txt) { var box = root.querySelector('.tnd-notes'), n = document.getElementById('tnd-news'); if (!box) return; if (!n) { n = document.createElement('div'); n.id = 'tnd-news'; n.className = 'tnd-note'; n.setAttribute('role', 'status'); box.prepend(n); }
    n.innerHTML = '<span class="flex-1">' + esc(txt) + '</span><button type="button" class="btn-primary !py-1.5 !text-xs">' + esc(L.show) + '</button>'; n.querySelector('button').onclick = function () { location.reload(); }; }
  function jd(r) { try { return JSON.parse(r.dataset.j); } catch (e) { return {}; } }
  function post(a, id) { var d = new FormData(); d.append('_csrf', C.csrf); d.append('action', a); d.append('id', id); return fetch(C.url, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  var ck = document.getElementById('tw-ck'), cs = document.getElementById('tw-cs'), ckB = {};
  var W = { st: document.getElementById('tw-stage'), ow: document.getElementById('tw-own'), du: document.getElementById('tw-due'), l: document.getElementById('tw-l'), n: document.getElementById('tw-n'), tp: document.getElementById('tw-tpl'), f: document.getElementById('tw-f'), can: false };
  var dlg = document.getElementById('tnd-dlg'), cur = null, SEP = C.en ? ', ' : '، ';
  // فلاتر متعددة (زي المواقع الكبيرة): النشاط، النوع، الجهة، الموعد — بتتركّب فوق كروت الأرقام والبحث
  var F = { src: '', co: '', rg: '', act: '', typ: '', agc: '', own: '', dl: '', df: '', dt: '', bk: '' };
  var CD = ''; try { CD = JSON.parse(document.getElementById('tnd-data').textContent).c.day; } catch (e) {} // يوم الشركة، لا يوم جهاز المستخدم
  var ixEl = document.getElementById('tnd-ix'), IX = null; if (ixEl) { IX = {}; ixEl.dataset.ids.split(',').forEach(function (i) { IX[i] = 1; }); }
  function facetOk(r) {
    var d = r.dataset;
    if (IX && !IX[d.id]) return false;
    return restOk(d) && !FK.some(function (k) { return F[k] && !one(k, d); });
  }
  // المرشحات التي لها أعداد: كل واحد يُعدّ بما تختاره بقية المرشحات والحالة والبحث
  var FK = ['src', 'co', 'rg', 'act', 'typ', 'agc'];
  function one(k, d) { return k === 'src' ? (d.fSrc || '').indexOf('|' + F.src + '|') >= 0 : k === 'co' ? (d.fCo || 'SA') === F.co : k === 'rg' ? d.fRg === F.rg : k === 'act' ? d.fAct === F.act : k === 'typ' ? d.fTyp === F.typ : d.fAgc === F.agc; }
  function dayN(v) { return Math.round((Date.parse(v + 'T00:00:00Z') - Date.parse(CD + 'T00:00:00Z')) / 864e5); }
  function restOk(d) {
    if (F.own) { if (d.mark === 'hidden' || (F.own === 'late' ? d.late !== '1' : F.own === 'none' ? d.wk !== '1' || d.own : d.own !== F.own)) return false; }
    if (F.dl) {
      if (F.dl === 'ended') { if (d.act === '1' || d.nodl === '1') return false; }
      else { if (d.act !== '1') return false; if (d.days === '' || +d.sDl >= parseInt(F.dl, 10) * 86400) return false; }
    }
    if (F.df || F.dt) { if (d.days === '' || !CD) return false; var a = F.df ? dayN(F.df) : -1e9, z = F.dt ? dayN(F.dt) : 1e9, n = +d.days; if (a > z) { var x = a; a = z; z = x; } if (n < a || n > z) return false; }
    if (F.bk !== '' && !isNaN(+F.bk)) { if (d.bkn === '1' || +d.sBk > +F.bk) return false; }
    return true;
  }
  function statOk() { var on = root.querySelector('[data-mk-stat].mk-on'), T = on && on.dataset.mkTest ? on.dataset.mkTest.split('|').map(function (c) { return c.split('='); }) : null, nz = window.arNorm || function (x) { return String(x || '').toLowerCase(); }, qi = root.querySelector('[data-mk-q]'), v = nz((qi && qi.value || '').trim());
    return function (r) { return (!T || T.some(function (p) { return (r.getAttribute('data-' + p[0]) || '') === (p[1] || ''); })) && (!v || (r._nq === undefined ? (r._nq = nz(r.dataset.q)) : r._nq).indexOf(v) >= 0); }; }
  var rcT = 0; function recount() { clearTimeout(rcT); rcT = setTimeout(function () { if (root.classList.contains('tnd-loading') || !root.isConnected) return; var ok = statOk(), N = {}; FK.forEach(function (k) { N[k] = {}; });
    mk.rows().forEach(function (r) { var d = r.dataset; if ((IX && !IX[d.id]) || !ok(r) || !restOk(d)) return; var f = FK.filter(function (k) { return F[k] && !one(k, d); }); if (f.length > 1) return;
      (f.length ? f : FK).forEach(function (k) { (k === 'src' ? (d.fSrc || '').split('|').filter(Boolean) : [k === 'co' ? d.fCo || 'SA' : k === 'rg' ? d.fRg : k === 'act' ? d.fAct : k === 'typ' ? d.fTyp : d.fAgc]).forEach(function (v) { if (v) N[k][v] = (N[k][v] || 0) + 1; }); }); });
    FK.forEach(function (k) { var s = root.querySelector('select[data-f="' + k + '"]'); if (!s) return; [].forEach.call(s.options, function (o) { if (!o.hasAttribute('value') || !o.value) return; if (o._b === undefined) o._b = o.textContent.replace(/\s*\([\d,]+\)$/, ''); var n = N[k][o.value] || 0, tx = o._b + ' (' + n.toLocaleString('en-US') + ')'; if (o.textContent !== tx) o.textContent = tx; o.disabled = !n && !o.selected; }); }); }, 120); }
  var STAT0 = '', needLate = null, urlOn = '', urlT = 0, wantPg = 0, OP = new URLSearchParams(location.search).get('open');
  var mk = MKList(root, { onOpen: open, extra: facetOk, pageSize: 24, onApply: function () { if (needLate) needLate(); if (urlOn !== '') { clearTimeout(urlT); urlT = setTimeout(putUrl, 250); } if (trBt && window.tndNeed) tndNeed(); recount(); } });
  // ما اختاره المستخدم يُكتب في الرابط: يبقى بعد التحديث ويُرسل لزميل
  function urlStr() { var m = mk.state(), P = new URLSearchParams(), pg = wantPg || mk.page0(); Object.keys(F).forEach(function (k) { if (F[k]) P.set(k, F[k]); }); if (m.q) P.set('q', m.q); if (m.sort && !(m.sort === 'dl' && m.dir > 0)) { P.set('sort', m.sort); if (m.dir < 0) P.set('dir', 'desc'); } if (pg) P.set('pg', pg + 1); if (String(P) || m.stat !== STAT0) P.set('tab', m.stat || 'none'); return String(P); }
  function putUrl() { if (IX || !root.isConnected) return; var u = urlStr(); if (u === urlOn) return; urlOn = u || ' '; try { history.replaceState(history.state, '', C.url + (u ? (C.url.indexOf('?') < 0 ? '?' : '&') + u : '')); } catch (e) {} }
  var clearBtn = root.querySelector('[data-f-clear]');
  var fb = document.getElementById('tnd-fb'); if (fb) fb.addEventListener('click', function () { fb.setAttribute('aria-expanded', root.classList.toggle('f-open')); });
  function syncClear() { var n = Object.keys(F).filter(function (k) { return F[k]; }).length; if (clearBtn) clearBtn.classList.toggle('hidden', !IX && !n); if (fb) { var x = fb.querySelector('b'); x.textContent = n; x.hidden = !n; } }
  root.querySelectorAll('[data-f]').forEach(function (s) {
    s.addEventListener('change', function () { F[s.dataset.f] = s.value; if (s.value) s.setAttribute('data-on', '1'); else s.removeAttribute('data-on'); syncClear();
      if (s.dataset.f === 'own' && s.value) { var on = root.querySelector('[data-mk-stat].mk-on'); if (on) { on.click(); return; } } // المسؤول عن منافسات في كل المراحل
      mk.apply(); });
  });
  function ixOff() { if (!IX) return; IX = null; ixEl.remove(); history.replaceState(history.state, '', C.url); if (!root.querySelector('[data-mk-stat].mk-on')) { var al = root.querySelector('[data-mk-stat="all"]'); if (al) al.click(); } }
  if (ixEl) ixEl.querySelector('[data-ix-x]').addEventListener('click', function () { ixOff(); syncClear(); mk.apply(); });
  if (clearBtn) clearBtn.addEventListener('click', function () {
    ixOff();
    Object.keys(F).forEach(function (k) { F[k] = ''; });
    root.querySelectorAll('[data-f]').forEach(function (s) { s.value = ''; s.removeAttribute('data-on'); });
    syncClear(); mk.apply();
  });
  /* عمليات البحث المحفوظة */
  var useState = null;
  (function () { var ul = document.getElementById('ss-l'), ad = document.getElementById('ss-add'), fm = document.getElementById('ss-f'), qi = root.querySelector('[data-mk-q]'), S = C.ss || []; if (!ul) return;
    function draw() { ul.innerHTML = S.map(function (s) { return '<li><button type="button" data-ss="' + esc(s.i) + '" dir="auto">' + esc(s.n) + '</button><button type="button" data-sx="' + esc(s.i) + '" aria-label="' + esc(L.ssD) + ': ' + esc(s.n) + '" title="' + esc(L.ssD) + '">×</button></li>'; }).join(''); }
    function send(o) { var d = new FormData(); d.append('_csrf', C.csrf); d.append('action', 'ss'); Object.keys(o).forEach(function (k) { d.append(k, o[k]); }); return req(d).then(function (j) { if (!j.ok) { toast(j.error || L.err, 'error'); return false; } S = j.l; draw(); return true; }).catch(function () { toast(L.err, 'error'); return false; }); }
    function state() { var on = root.querySelector('[data-mk-stat].mk-on'), f = {}; Object.keys(F).forEach(function (k) { if (F[k]) f[k] = F[k]; }); return { s: on ? on.dataset.mkStat : '', q: qi ? qi.value.trim() : '', f: f }; }
    useState = use; function use(s) { ixOff(); var lost = false; Object.keys(F).forEach(function (k) { var v = (s.f || {})[k] || '', x = root.querySelector('[data-f="' + k + '"]'); if (x) { x.value = v; if (v && x.value !== v) { x.value = ''; v = ''; lost = true; } if (v) x.setAttribute('data-on', '1'); else x.removeAttribute('data-on'); } else if (v) { v = ''; lost = true; } F[k] = v; });
      if (qi) qi.value = s.q || ''; var on = root.querySelector('[data-mk-stat].mk-on'), b = s.s ? root.querySelector('[data-mk-stat="' + s.s + '"]') : null; if (b && b !== on) b.click(); else if (!b && on) on.click(); syncClear(); mk.apply(); if (lost) toast(L.ssX); }
    ad.onclick = function () { var s = state(); if (!s.q && !Object.keys(s.f).length) { toast(L.ssN); return; } fm.hidden = !fm.hidden; if (!fm.hidden) { var i = fm.querySelector('input'); i.value = s.q; i.focus(); } };
    fm.addEventListener('submit', function (e) { e.preventDefault(); var i = fm.querySelector('input'); if (!i.value.trim()) { i.focus(); return; } send({ op: 'add', name: i.value, st: JSON.stringify(state()) }).then(function (ok) { if (ok) { fm.hidden = true; toast(L.saved); } }); });
    ul.addEventListener('click', function (e) { var x = e.target.closest('[data-sx]'), b = e.target.closest('[data-ss]'); if (x) send({ op: 'del', sid: x.dataset.sx }); else if (b) S.forEach(function (s) { if (s.i === b.dataset.ss) use(s); }); }); draw(); })();
  // بوب أب السحب: الفتح native عبر popovertarget، وهنا بس تنفيذ السحب المباشر لكل مصدر (بيشتغل مع SPA لأنه في ملف خارجي)
  (function () {
    var dlg = document.getElementById('tnd-src-dlg'); if (!dlg) return;
    function srcPost(co, src) { var d = new FormData(); d.append('_csrf', C.csrf); d.append('action', 'pull'); if (src) d.append('src', src); else d.append('co', co); return fetch(C.url, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
    dlg.querySelectorAll('.js-tnd-src').forEach(function (b) {
      if (b.dataset.bound) return; b.dataset.bound = '1';
      b.addEventListener('click', function () {
        if (b.dataset.busy) return; b.dataset.busy = '1';
        var btns = dlg.querySelectorAll('.js-tnd-src'); btns.forEach(function (x) { x.disabled = true; });
        var lbl = b.querySelector('b'), orig = lbl ? lbl.textContent : ''; if (lbl) lbl.textContent = L.pBusy;
        function reset() { delete b.dataset.busy; btns.forEach(function (x) { x.disabled = false; }); if (lbl) lbl.textContent = orig; }
        srcPost(b.dataset.co, b.dataset.src).then(function (j) {
          if (!j || !j.ok) { reset(); toast((j && j.error) || L.err, 'error'); return; }
          var n = (j.res && j.res.new) || 0;
          toast(n > 0 ? (L.pDone || '').replace('%s', n) : L.pNone, 'success');
          reset(); if (n > 0) { try { dlg.hidePopover(); } catch (e) {} news(L.news.replace('%s', n)); }
        }).catch(function () { reset(); toast(L.err, 'error'); });
      });
    });
  })();
  // تحديث تلقائي (خلفي، محمي بالساعة على السيرفر) + زر تحديث واحد لكل المصادر
  (function () {
    var d = new FormData(); d.append('_csrf', C.csrf); d.append('action', 'autopull');
    fetch(C.url, { method: 'POST', body: d, credentials: 'same-origin', keepalive: true }).then(function (r) { return r.json(); }).then(function (j) {
      if (j && j.ok && j.new > 0) news(L.news.replace('%s', j.new));
      if (j && j.bg) { var done = false; [15, 60, 180, 420].forEach(function (s) { setTimeout(function () { if (done || document.hidden) return; var f = new FormData(); f.append('_csrf', C.csrf); f.append('action', 'auto_state');
        fetch(C.url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (x) { if (done || !x.last || x.last.at < j.since) return; done = true; if (x.last.new > 0) news(L.news.replace('%s', x.last.new)); }).catch(function () {}); }, s * 1000); }); }
    }).catch(function () {});
    document.querySelectorAll('.js-tnd-refresh').forEach(function (b) {
      if (b.dataset.bound) return; b.dataset.bound = '1';
      b.addEventListener('click', function () {
        if (b.classList.contains('is-busy')) return; b.classList.add('is-busy');
        var rd = new FormData(); rd.append('_csrf', C.csrf); rd.append('action', 'refresh_all');
        fetch(C.url, { method: 'POST', body: rd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
          b.classList.remove('is-busy');
          if (!j || !j.ok) { toast((j && j.error) || L.err, 'error'); return; }
          var pd = document.getElementById('tnd-src-dlg'); try { pd && pd.hidePopover(); } catch (e) {}
          if (j.bg) { toast(L.pBg || L.pBusy, 'success'); b.classList.add('is-busy'); var tries = 0, poll = function () { var f = new FormData(); f.append('_csrf', C.csrf); f.append('action', 'refresh_state');
            req(f).then(function (s) { if (s.last && s.last.at >= j.since) { b.classList.remove('is-busy'); if (s.last.bad) toast(L.upBad.replace('%s', s.last.bad), 'error'); if (s.last.new > 0) news(L.news.replace('%s', s.last.new)); else if (!s.last.bad) toast(L.pNone, 'success'); return; } again(); }).catch(again); }, again = function () { if (++tries < 30) setTimeout(poll, 20000); else b.classList.remove('is-busy'); }; setTimeout(poll, 15000); return; }
          var n = ((j.res && j.res.new) || 0) + ((j.res && j.res.awards_new) || 0);
          toast(n > 0 ? (L.pDone || '').replace('%s', n) : L.pNone, 'success');
          if (n > 0) news(L.news.replace('%s', n));
        }).catch(function () { b.classList.remove('is-busy'); toast(L.err, 'error'); });
      });
    });
  })();
  var nm = mk.rows().filter(function (r) { return r.dataset.match === '1'; }).length; // الافتراضي: تناسبك، ولو فاضية: كل النشطة
  var first = root.querySelector('[data-mk-stat="' + (nm ? 'match' : 'all') + '"]'); if (first) { root.querySelectorAll('[data-mk-stat]').forEach(function (x) { x.classList.remove('mk-on'); }); first.click(); } root.classList.add('tnd-ready'); STAT0 = mk.state().stat;
  // روابط جاهزة من مركز المؤشرات: ?co=&rg=&all=1 تفتح القائمة مفلترة
  (function () { var P = new URLSearchParams(location.search), hit = P.get('all') === '1' || !!IX; if (!IX) ['co', 'rg'].forEach(function (k) { var v = P.get(k), s = v && root.querySelector('select[data-f="' + k + '"]'); if (!s) return; s.value = v; if (s.value !== v) { s.value = ''; return; } F[k] = v; s.setAttribute('data-on', '1'); hit = true; }); if (!hit || P.get('tab')) return;
    if (IX) { var on = root.querySelector('[data-mk-stat].mk-on'); if (on) on.click(); syncClear(); mk.apply(); return; } // بلا حالة مختارة: يظهر كل ما يتكوّن منه الرقم، حتى ما أخفاه المستخدم
    var al = root.querySelector('[data-mk-stat="all"]'); if (al && !al.classList.contains('mk-on')) al.click(); syncClear(); mk.apply(); })();
  // روابط من صفحة الترسيات: ?q= تبحث في كل المنافسات، و?open= تفتح نافذة منافسة بعينها
  (function () { var P = new URLSearchParams(location.search), qv = (P.get('q') || '').trim(), op = P.get('open'), qi = root.querySelector('[data-mk-q]');
    if (!IX && P.get('tab')) { var f0 = {}; Object.keys(F).forEach(function (k) { f0[k] = P.get(k) || ''; }); if (useState) useState({ s: P.get('tab') === 'none' ? '' : P.get('tab').replace(/[^a-z]/g, ''), q: qv, f: f0 }); }
    else if (qv && qi) { var al = root.querySelector('[data-mk-stat="all"]'); if (al && !al.classList.contains('mk-on')) al.click(); qi.value = qv; mk.apply(); }
    var so = P.get('sort'); if (!IX && so && root.querySelector('[data-mk-sort="' + so.replace(/[^a-z]/g, '') + '"]')) mk.sortBy(so.replace(/[^a-z]/g, ''), P.get('dir') === 'desc' ? -1 : 1);
    var pg = parseInt(P.get('pg'), 10); if (!IX && pg > 1) { wantPg = pg - 1; if (!window.tndRest) { mk.page(wantPg); wantPg = 0; } }
    if (op) { var hit = mk.rows().filter(function (r) { return r.dataset.id === op; })[0]; if (hit) { OP = null; if (hit._t && window.tndFill) tndFill(hit); open(hit); } } })(); // البطاقات تُرسم عند ظهورها: نرسم المطلوبة أولًا لتُقرأ بياناتها
  // بقية المنافسات تُجلب بعد ظهور الصفحة على دفعات، و«تحت التقييم» عند أول حاجة إليها، ثم يُفتح الرابط الجاهز (?open=) على القائمة الكاملة
  (function () { var R = window.tndRest; if (!R || !window.tndMore) return; var sh = root.querySelector('.tnd-shown'), i = 0, tries = 0, run = false, K = (R.k || []).slice(), late = (R.l || []).slice(), bar = null;
    function busy(on) { run = on; root.classList.toggle('tnd-loading', on); if (sh) sh.classList.toggle('is-loading', on); }
    function fail(gone) { busy(false); if (sh) sh.classList.add('is-part'); if (bar) return; bar = document.createElement('div'); bar.className = 'tnd-note tnd-note-warn tnd-part'; bar.setAttribute('role', 'alert'); bar.innerHTML = '<span class="flex-1">' + esc(L.partial) + '</span><button type="button" class="btn-ghost !py-1.5 !text-xs">' + esc(L.retry) + '</button>';
      bar.querySelector('button').onclick = function () { if (gone) { location.reload(); return; } bar.remove(); bar = null; if (sh) sh.classList.remove('is-part'); tries = 0; busy(true); next(); }; recount(); var bd = root.querySelector('[data-mk-body]'); bd.parentNode.insertBefore(bar, bd); }
    function done() { busy(false); recount(); if (OP && !document.getElementById('tnd-dlg').open) { var hit = mk.rows().filter(function (r) { return r.dataset.id === OP; })[0]; if (hit) { OP = null; if (hit._t && window.tndFill) tndFill(hit); open(hit); } } if (wantPg) { var w = wantPg; wantPg = 0; mk.page(w); } }
    function next() { if (i >= K.length) { done(); return; }
      fetch(C.url + (C.url.indexOf('?') < 0 ? '?' : '&') + 'ajax=rest&k=' + K[i], { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j || !j.ok) { fail(!!(j && j.gone)); return; } i++; tries = 0; mk.add(window.tndMore(j), i >= K.length); setTimeout(next, 30); })
        .catch(function () { if (tries++ < 2) setTimeout(next, 1500); else fail(false); }); }
    needLate = function () { if (!late.length || IX) return; var st = mk.state().stat; if (st && st !== 'eval' && F.dl !== 'ended') return; K = K.concat(late); late = []; if (!run && !bar) { busy(true); next(); } };
    if (K.length) { busy(true); setTimeout(next, 200); } needLate(); })();
  // الأرقام تأتي من الخادم، ويُعدَّل منها فرق ما غيّره المستخدم وحده: تبقى صحيحة أثناء التحميل وبعد فشل دفعة
  function flags(r) { var d = r.dataset, m = d.mark; return { match: d.match === '1', soon: d.soon === '1', all: d.act === '1', nodl: d.nodl === '1', eval: d.ev === '1', res: d.res === '1', hidden: m === 'hidden', fav: m === 'fav', applied: m === 'applied', mine: d.mine === '1', work: m === 'study' || m === 'prep', fin: m === 'won' || m === 'lost' }; }
  function bump(a, b) { Object.keys(b).forEach(function (k) { if (a[k] === b[k]) return; var x = root.querySelector('[data-cnt="' + k + '"]'); if (!x) return; if (x._n === undefined) x._n = +x.textContent.replace(/\D/g, '') || 0; x._n = Math.max(0, x._n + (b[k] ? 1 : -1)); x.textContent = x._n.toLocaleString('en-US'); }); }
  var J = {}; try { J = JSON.parse(document.getElementById('tnd-data').textContent).c.L; } catch (e) {}
  function setMark(r, m, many) {
    var hid = m === 'hidden', was = flags(r); r.dataset.mark = m || '';
    if (r._b) Object.keys(r._b).forEach(function (k) { r.dataset[k] = hid ? '0' : String(r._b[k]); });
    if (window.tndOwn) tndOwn(r, r._w); bump(was, flags(r));
    r.querySelectorAll('.t-act[data-a]').forEach(function (b) { var on = b.dataset.a === m; b.classList.toggle('on', on); b.setAttribute('aria-pressed', on); if (b.dataset.a === 'fav') b.hidden = /^(study|prep|won|lost)$/.test(m); if (b.dataset.a === 'applied') b.hidden = /^(won|lost)$/.test(m); if (b.dataset.a === 'hidden') { b.title = on ? J.unhide : J.hidden; b.setAttribute('aria-label', b.title); } });
    var p = r.querySelector('[data-mark-pill]'); if (p) { p.textContent = C.marks[m] || ''; p.classList.toggle('hidden', !m || m === 'hidden'); }
    var wb = r.querySelector('[data-wk]'); if (wb) wb.innerHTML = tndWk(r._w, m); if (r === cur) wkStage();
    if (!many) { mk.apply(); }
  }
  // رسالة معها «تراجع»: كل منافسة تعود إلى حالتها السابقة
  function undoToast(msg, m, was) { var t = window.fxToast && fxToast(msg); if (!t) return; var b = document.createElement('button'); b.type = 'button'; b.className = 'tnd-undo'; b.textContent = L.undo; t.appendChild(b); clearTimeout(t._tm); t._tm = setTimeout(t._hide, 9000);
    b.onclick = function () { b.disabled = true; var f = new FormData(); f.append('_csrf', C.csrf); f.append('action', 'marks_undo'); f.append('m', m); f.append('was', JSON.stringify(was));
      req(f).then(function (j) { if (!j.ok) { b.disabled = false; toast(j.error || L.err, 'error'); return; } t._hide(); var n = 0, all = Object.keys(was).length; mk.rows().forEach(function (r) { if (r.dataset.id in j.was) { setMark(r, j.was[r.dataset.id], true); n++; } }); mk.apply('keep'); if (n < all) toast(L.undoP.replace('%1$s', n).replace('%2$s', all), 'error'); else toast(L.undone); }).catch(function () { b.disabled = false; toast(L.err, 'error'); }); }; }
  function act(r, a) {
    var cur = r.dataset.mark; if (a !== 'deal' && cur === a) a = 'clear';
    return post(a, r.dataset.id).then(function (j) {
      if (!j.ok) { toast(j.error || L.err, 'error'); return j; }
      setMark(r, j.status || '');
      if (j.lead) { var d = jd(r); d.lead = j.url; r.dataset.j = JSON.stringify(d); toast(L.deal); } else if (j.status === 'hidden') { var w = {}; w[r.dataset.id] = cur; undoToast(L.hid1, 'hidden', w); } else if (j.status) toast(L.saved); else if (cur === 'hidden') toast(L.unhid);
      return j;
    }).catch(function () { toast(L.err, 'error'); });
  }
  urlOn = urlStr() || ' '; recount();
  /* بطاقات أو قائمة مضغوطة، يُحفظ للمستخدم على جهازه */
  (function () { var bs = root.querySelectorAll('[data-vw]'), body = root.querySelector('[data-mk-body]'); function set(v) { body.classList.toggle('is-list', v === 'list'); bs.forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.vw === v); }); }
    bs.forEach(function (b) { b.addEventListener('click', function () { set(b.dataset.vw); try { localStorage.setItem('tnd_vw', b.dataset.vw); } catch (e) {} }); }); try { if (localStorage.getItem('tnd_vw') === 'list') set('list'); } catch (e) {} })();
  /* تصدير ما بعد التصفية كله، لا الصفحة الظاهرة وحدها */
  (function () { var b = document.getElementById('tnd-csv'); if (!b) return; function cell(v) { v = String(v == null ? '' : v).replace(/[\r\n]+/g, ' '); if (/^[=+\-@\t]/.test(v)) v = "'" + v; return '"' + v.replace(/"/g, '""') + '"'; } // قيمة تبدأ برمز معادلة لا تُنفّذ في Excel
    b.addEventListener('click', function () { if (root.classList.contains('tnd-loading')) { toast(L.wait, 'info'); return; } var ok = statOk(), rs = mk.rows().filter(function (r) { return ok(r) && facetOk(r); }); if (!rs.length) { toast(L.none, 'info'); return; }
      var o = [C.col.map(cell).join(',')]; rs.forEach(function (r) { var d = r._t ? tndObj(r._t) : jd(r), w = r._w || []; o.push([d.name, d.agency, d.co, d.region, d.activity, d.type, d.ref, d.deadline, d.booklet, C.marks[r.dataset.mark] || '', w[0] || '', d.src, d.url].map(cell).join(',')); });
      var u = URL.createObjectURL(new Blob(['\ufeff' + o.join('\r\n')], { type: 'text/csv;charset=utf-8' })), a = document.createElement('a'); a.href = u; a.download = 'tenders-' + CD + '.csv'; document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(u); }, 5000); }); })();
  root.querySelectorAll('[data-mk-stat]').forEach(function (b) { new MutationObserver(function () { b.setAttribute('aria-pressed', b.classList.contains('mk-on')); }).observe(b, { attributes: true, attributeFilter: ['class'] }); });
  root.addEventListener('keydown', function (e) { if ((e.key !== 'Enter' && e.key !== ' ') || !e.target.classList.contains('t-name')) return; e.preventDefault(); e.stopPropagation(); open(e.target.closest('[data-mk-row]')); });
  root.addEventListener('click', function (e) { var b = e.target.closest('.t-act[data-a]'); if (!b) return; b.disabled = true; act(b.closest('[data-mk-row]'), b.dataset.a).then(function () { b.disabled = false; }); });
  root.querySelectorAll('[data-bulk]').forEach(function (b) { b.addEventListener('click', function () {
    var s = mk.selected(), a = b.dataset.bulk; if (!s.length) return;
    var f = new FormData(); f.append('_csrf', C.csrf); f.append('action', 'marks'); f.append('m', a); f.append('ids', s.map(function (r) { return r.dataset.id; }).join(',')); b.disabled = true;
    req(f).then(function (j) { b.disabled = false; if (!j.ok) return toast(j.error || L.err, 'error'); var ok = {}; j.ids.forEach(function (i) { ok[i] = 1; }); s.forEach(function (r) { if (ok[r.dataset.id]) setMark(r, a, true); }); mk.apply();
      if (j.ids.length < s.length) toast(L.part.replace('%1$s', j.ids.length).replace('%2$s', s.length), 'error'); else { var w = {}; j.ids.forEach(function (i) { w[i] = (j.was || {})[i] || ''; }); undoToast((a === 'hidden' ? L.hidN : L.done).replace('%s', s.length), a, w); } mk.clear(); }).catch(function () { b.disabled = false; toast(L.err, 'error'); }); }); });
  // بوب أب التفاصيل
  function head(d, m) {
    var M = function (s) { return m[s] || m[String(s || '').trim()] || s; }, nm = M(d.name), o = d.oname || (nm !== d.name ? d.name : ''), on = document.getElementById('td-oname'), t = document.getElementById('td-name');
    t.textContent = nm; if (!on) { on = document.createElement('p'); on.id = 'td-oname'; on.className = 'td-on'; on.dir = 'auto'; on.title = C.orig; t.after(on); } on.textContent = o; on.hidden = !o;
    document.getElementById('td-sub').textContent = [M(d.agency), d.branch !== d.agency && M(d.branch) !== M(d.agency) ? M(d.branch) : ''].filter(Boolean).join(' · ');
    var ag0 = cur && cur.dataset.fAgc || ''; if (ag0) { var pa = document.createElement('a'); pa.className = 'link ms-2'; pa.href = C.party + encodeURIComponent(ag0); pa.textContent = L.agF; document.getElementById('td-sub').appendChild(pa); }
    document.getElementById('td-hits').innerHTML = d.hits && d.hits.length ? '<span class="text-xs text-ink-500">' + esc(L.matched) + '</span>' + d.hits.map(function (h) { return '<span class="mk-pill bg-amber-50 text-amber-800 border border-amber-200">' + esc(M(h)) + '</span>'; }).join('') : '';
    document.getElementById('td-meta').innerHTML = [[L.dl, d.deadline + (d.left ? ' · ' + d.left : '')], [L.coL, d.co], [L.srcL, d.src], [L.inq, d.inquiry], [L.pub, d.published], [L.region, M(d.region)], [L.act, M(d.activity)], [L.type, M(d.type)], [L.bk, d.booklet], [L.ref, d.ref]]
      .filter(function (x) { return x[1]; }).map(function (x) { return '<div class="rounded-xl bg-ink-50 px-3 py-2 min-w-0"><dt class="text-[11px] text-ink-500">' + esc(x[0]) + '</dt><dd class="font-medium text-ink-900 break-words" dir="auto">' + esc(x[1]) + '</dd></div>'; }).join('');
  }
  function open(r) {
    cur = r; var d = jd(r); cs.classList.remove('bad');
    head(d, {});
    var ur = document.getElementById('td-url'); ur.classList.toggle('hidden', !d.url); if (d.url) ur.href = d.url;
    var ic = document.getElementById('td-ics'); ic.classList.toggle('hidden', !d.deadline); ic.href = C.url + '&ics=' + d.id;
    var pub = C.pub + d.id; document.getElementById('td-wa').href = 'https://wa.me/?text=' + encodeURIComponent(d.name + '\n' + pub);
    document.getElementById('td-cp').onclick = function () { copy(pub, function () { toast(L.copied); }, function () { toast(L.copyErr, 'error'); }); };
    var lead = document.getElementById('td-lead'), bid = document.getElementById('td-bid'); lead.classList.toggle('hidden', !d.lead); if (bid) bid.classList.toggle('hidden', !!d.lead); if (d.lead) lead.href = d.lead;
    var more = document.getElementById('td-more'), rid = d.id; more.innerHTML = '<p class="text-ink-400">' + esc(L.ld) + '</p>';
    wkPaint({ owner: 0, due: '', tasks: [], done: 0, n: 0 }, false); wkStage(); wk('');
    paint(); dlg.showModal();
    var load = function (tr) { var f = new FormData(); f.append('_csrf', C.csrf); f.append('action', 'detail'); f.append('id', rid); if (tr) f.append('tr', '1');
      return fetch(C.url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!cur || jd(cur).id !== rid) return; if (!j || !j.ok) throw 0; var x = (j && j.d) || {}, h = view(x, d); var fb = cur.querySelector('.t-fit'); if (fb && x.fit && x.fit.pct) { fb.className = 't-fit l-' + x.fit.level; fb.lastChild.textContent = x.fit.pct + '%'; cur.dataset.sFit = 100 - x.fit.pct; } if (j && j.m) head(d, j.m);
        if (x.sources && x.sources.length) h += '<p class="text-xs text-ink-500">' + esc(L.srcs) + ': ' + x.sources.filter(function (s) { return /^https?:/i.test(s[1]); }).map(function (s) { return '<a class="link" target="_blank" rel="noopener" href="' + esc(s[1]) + '">' + esc(s[0]) + '</a>'; }).join(SEP) + '</p>';
        if (x.locked) h += '<p class="text-xs text-ink-500">' + esc(L.locked) + '</p>';
        if (j && j.more) h = '<p class="td-tr"><button type="button" class="btn-ghost !py-1.5 !text-xs">' + esc(C.trD) + '</button></p>' + h;
        more.innerHTML = h; dlg.classList.toggle('tv-has', !!x.groups && !!x.groups.length); var w = more.querySelector('.td-tr button'); if (w) w.onclick = function () { w.parentNode.innerHTML = '<i></i>' + esc(C.trB); load(1).then(function () { if (more.querySelector('.td-tr button')) toast(C.trX, 'error'); }).catch(function () { toast(C.trX, 'error'); go(); }); }; }); };
    var go = function () { load(0).catch(function () { if (!cur || jd(cur).id !== rid) return; more.innerHTML = '<div class="tnd-note" role="alert"><span class="flex-1">' + esc(L.detErr) + '</span><button type="button" class="btn-ghost !py-1.5 !text-xs">' + esc(L.retry) + '</button></div>'; more.querySelector('button').onclick = function () { more.innerHTML = '<p class="text-ink-400">' + esc(L.ld) + '</p>'; go(); }; }); }; go();
  }
  /* متابعة العمل: المرحلة والمسؤول والموعد والمهام */
  function wkStage() { if (!cur) return; var m = cur.dataset.mark || ''; W.st.value = m === 'hidden' ? '' : m; }
  /* درجة جاهزية العرض: محسوبة من شروط الكراسة والمهام، ومعها ما ينقص */
  function wkRd(w, can) { var b = document.getElementById('tw-rd'), q = document.getElementById('tw-rq'), d = w.rd, R = C.rd, l = w.reqs || [], op = q.querySelector('details'); b.hidden = !d;
    if (d) b.innerHTML = ring(d.p, 'l-' + d.lv) + '<div><b>' + esc(R.t) + '</b><span class="tv-lv l-' + d.lv + '">' + esc(d.l) + '</span><p class="tv-n">' + esc(d.n.length ? d.n.join(SEP) : R.ok) + '</p></div>';
    q.innerHTML = l.length ? '<details' + (op && op.open ? ' open' : '') + '><summary>' + esc(R.q) + ' <bdi dir="ltr">' + l.filter(function (x) { return x.s === 'have'; }).length + '/' + l.filter(function (x) { return x.s !== 'na'; }).length + '</bdi></summary><ul>' + l.map(function (x) { return '<li><div><span dir="auto">' + esc(x.n) + '</span><em' + (x.m ? ' class="m"' : '') + '>' + esc(x.m ? R.m : R.o) + '</em>' + (x.if ? '<small dir="auto">' + esc(R.if.replace('%s', x.if)) + '</small>' : '') + '<small dir="auto">«' + esc(x.q) + '»</small>' + (x.w ? '<small>' + esc(x.w) + '</small>' : '') + '</div><select class="input" data-rq="' + esc(x.i) + '" aria-label="' + esc(x.n) + '"' + (can ? '' : ' disabled') + '>' + [['', R.u], ['have', R.h], ['missing', R.x], ['na', R.na]].map(function (o) { return '<option value="' + o[0] + '"' + (o[0] === (x.s || '') ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join('') + '</select></li>'; }).join('') + '</ul></details>' : ''; }
  /* الحكم: ندخل أو لا ندخل، بأسبابه. يُحسب على الخادم مع كل إجابة */
  function wkVd(g) { var b = document.getElementById('tw-vd'), K = C.ck; b.hidden = !g; if (!g) { b.innerHTML = ''; return; } b.dataset.v = g.v; b.innerHTML = '<h5>' + esc(K[g.v]) + '</h5>' + ['stop', 'ask', 'why', 'warn'].map(function (k) { var l = g[k]; return l.length ? '<section class="' + k + '"><b>' + esc(K[k]) + '</b><ul>' + l.slice(0, 5).map(function (x) { return '<li dir="auto">' + esc(x) + '</li>'; }).join('') + (l.length > 5 ? '<li class="mr">' + esc(K.more.replace('%s', l.length - 5)) + '</li>' : '') + '</ul></section>' : ''; }).join('') + '<p>' + esc(g.win) + '</p>'; }
  /* فحص الكراسة: نص PDF والصور يُستخرج في المتصفح أولًا */
  function ckSay(t, e) { cs.hidden = !t; cs.textContent = t || ''; cs.classList.toggle('bad', !!e); }
  function ckPaint(w, can) { if (!ck) return; var id = cur && cur.dataset.id, n = (w.reqs || []).length, on = ckB[id]; ck.hidden = !can; ck.classList.toggle('btn-ghost', !!n); ck.classList.toggle('btn-primary', !n); ck.classList.toggle('busy', !!on); ck.querySelector('input').disabled = !!on; ck.querySelector('span').textContent = n ? C.ck.b2 : C.ck.b; if (on) ckSay(on); else if (can && !n) ckSay(C.ck.hint); else if (!cs.classList.contains('bad')) ckSay(''); }
  function ckLib() { return window.extractText ? Promise.resolve() : new Promise(function (ok) { var s = document.createElement('script'); s.src = C.xt; s.onload = s.onerror = ok; document.head.appendChild(s); }); }
  if (ck) ck.querySelector('input').addEventListener('change', function () {
    var i = this, x = i.files[0], r = cur; i.value = ''; if (!x || !r) return; var id = r.dataset.id, here = function () { return cur && cur.dataset.id === id; }, say = function (t) { ckB[id] = t; if (here()) ckSay(t); }; if (ckB[id]) return; say(C.ck.rd); ck.classList.add('busy'); i.disabled = true;
    (/\.(pdf|png|jpe?g)$/i.test(x.name) ? ckLib().then(function () { return window.extractText ? Promise.race([window.extractText(x, function (p) { say(C.ck.rd + ' ' + Math.round(p * 100) + '%'); }), new Promise(function (k) { setTimeout(k, 180000); })]) : null; }).catch(function () { return null; }) : Promise.resolve(null)).then(function (t) {
      say(C.ck.an); var f = new FormData(); f.append('_csrf', C.csrf); f.append('action', 'check'); f.append('id', id); f.append('file', x); if (t && t.text) f.append('client_text', t.text.slice(0, 400000)); return req(f); })
      .then(function (j) { delete ckB[id]; if (!j.ok) throw new Error(j.error || L.err); if (!here()) { toast(C.ck.ok.replace('%s', j.w.reqs.length)); return; } cs.classList.remove('bad'); wkPaint(j.w, j.can, j.g); var q = document.querySelector('#tw-rq details'); if (q) q.open = true; ckSay(C.ck.ok.replace('%s', j.w.reqs.length)); document.getElementById('td-work').scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion:reduce)').matches ? 'auto' : 'smooth' }); })
      .catch(function (e) { delete ckB[id]; var m = e instanceof SyntaxError || e instanceof TypeError ? L.err : e.message; if (!here()) { toast(m, 'error'); return; } ck.classList.remove('busy'); i.disabled = false; ckSay(m, 1); });
  });
  function wkPaint(w, can, g) { W.can = can; W.ow.value = String(w.owner || 0); W.du.value = w.due || ''; W.du.setAttribute('value', w.due || ''); W.du.disabled = W.st.disabled = !can; W.n.textContent = w.n ? w.done + '/' + w.n : ''; W.tp.hidden = !can || !!w.n; W.f.hidden = !can; wkRd(w, can); wkVd(g); ckPaint(w, can);
    W.l.innerHTML = w.tasks.map(function (x) { return '<li><label><input type="checkbox" data-tk="' + esc(x.i) + '"' + (x.d ? ' checked' : '') + (can ? '' : ' disabled') + '><span dir="auto">' + esc(x.t) + (x.d && x.by ? '<small>' + esc(x.by) + '</small>' : '') + '</span></label>' + (can ? '<button type="button" data-tx="' + esc(x.i) + '" aria-label="' + esc(L.delT) + '" title="' + esc(L.delT) + '">×</button>' : '') + '</li>'; }).join(''); }
  function wk(op, v) { var r = cur, id = r.dataset.id, f = new FormData(); f.append('_csrf', C.csrf); f.append('action', 'work'); f.append('id', id); if (op) { f.append('op', op); f.append('v', v); }
    return req(f).then(function (j) { if (!j.ok) { toast(j.error || L.err, 'error'); if (op) wk(''); return false; } if (cur === r) wkPaint(j.w, j.can, j.g); if (op) { var f0 = flags(r); if (window.tndOwn) tndOwn(r, j.c); bump(f0, flags(r)); W.warn = !!j.warn; if (j.warn) toast(j.warn, 'info'); var b = r.querySelector('[data-wk]'); if (b) b.innerHTML = tndWk(j.c, r.dataset.mark); } return true; }).catch(function () { toast(L.err, 'error'); return false; }); }
  W.st.addEventListener('change', function () { var r = cur, m = W.st.value; post(m || 'clear', r.dataset.id).then(function (j) { if (!j.ok) { toast(j.error || L.err, 'error'); wkStage(); return; } setMark(r, j.status || ''); paint(); toast(L.saved); }).catch(function () { toast(L.err, 'error'); wkStage(); }); });
  W.ow.addEventListener('change', function () { wk('owner', W.ow.value).then(function (ok) { if (ok) toast(L.saved); }); });
  W.du.addEventListener('change', function () { wk('due', W.du.value).then(function (ok) { if (ok && !W.warn) toast(L.saved); }); });
  W.tp.addEventListener('click', function () { wk('tpl', ''); });
  W.f.addEventListener('submit', function (e) { e.preventDefault(); var i = W.f.querySelector('input'), v = i.value.trim(); if (!v || W.f.busy) return; W.f.busy = 1; wk('add', v).then(function (ok) { W.f.busy = 0; if (ok) { i.value = ''; i.focus(); } }); });
  W.l.addEventListener('change', function (e) { var k = e.target.dataset.tk; if (k) wk(e.target.checked ? 'tick' : 'untick', k); });
  document.getElementById('tw-rq').addEventListener('change', function (e) { var k = e.target.dataset.rq; if (k) wk('rq', k + ':' + e.target.value).then(function () { var s = document.querySelector('#tw-rq [data-rq="' + k + '"]'); if (s) s.focus(); }); });
  W.l.addEventListener('click', function (e) { var b = e.target.closest('[data-tx]'); if (b) wk('del', b.dataset.tx); });
  /* نافذة التفاصيل: الملاءمة، اكتمال البيانات، الأسباب، ثم الحقائق مجمّعة */
  function ring(p, c) { var r = 26, l = 2 * Math.PI * r; return '<svg viewBox="0 0 64 64" class="tv-ring ' + c + '" aria-hidden="true"><circle cx="32" cy="32" r="' + r + '"/><circle cx="32" cy="32" r="' + r + '" class="v" stroke-dasharray="' + (l * p / 100).toFixed(1) + ' ' + l.toFixed(1) + '" transform="rotate(-90 32 32)"/><text x="32" y="37" text-anchor="middle">' + p + '%</text></svg>'; }
  function view(x, d) {
    var h = '', f = x.fit || {}, q = x.quality;
    if (q || x.fit) {
      h += '<div class="tv-top">';
      if (f.need) h += '<div class="tv-g"><p class="tv-n">' + esc(L.needT) + '</p></div>';
      else if (f.pct != null) h += '<div class="tv-g">' + ring(f.pct, 'l-' + f.level) + '<div><b>' + esc(L.fit) + '</b><span class="tv-lv l-' + f.level + '">' + esc(f.closed ? L.fitC : f.level === 'high' ? L.fitH : f.level === 'mid' ? L.fitM : L.fitL) + '</span><p class="tv-n">' + esc(L.fitN) + '</p></div></div>';
      if (q) h += '<div class="tv-g">' + ring(q.pct, 'l-q') + '<div><b>' + esc(L.qual) + '</b><p class="tv-n">' + esc(q.miss && q.miss.length ? L.miss.replace('%s', q.miss.join(SEP)) : L.qualN) + '</p></div></div>';
      h += '</div>';
    }
    if (f.why && f.why.length || f.warn && f.warn.length) h += '<div class="tv-two">' + (f.why && f.why.length ? '<section class="tv-box"><h4>' + esc(L.why) + '</h4><ol class="tv-why">' + f.why.map(function (w) { return '<li dir="auto">' + esc(w) + '</li>'; }).join('') + '</ol></section>' : '') + (f.warn && f.warn.length ? '<section class="tv-box tv-w"><h4>' + esc(L.warn) + '</h4><ul class="tv-warn">' + f.warn.map(function (w) { return '<li dir="auto">' + esc(w) + '</li>'; }).join('') + '</ul></section>' : '') + '</div>';
    if (!f.need && (f.pct != null || q)) h += '<p class="tv-free">' + esc(L.free) + '</p>';
    h += bidsHtml(x.bids); if (x.aws && x.aws.length) h += '<p class="td-aws">' + x.aws.map(function (w) { return '<a class="link" href="' + esc(w[1]) + '">' + esc(L.awp) + (x.aws.length > 1 ? ': <bdi>' + esc(w[0]) + '</bdi>' : '') + '</a>'; }).join('') + '</p>';
    var ps = (x.story || []); if (ps.length) { var len = ps.reduce(function (n, p) { return n + p[1].length; }, 0); h += '<section class="tv-box tv-desc' + (len > 520 ? ' cut' : '') + '" dir="auto">' + (ps[0][0] === 'h2' ? '' : '<h4>' + esc(L.desc) + '</h4>') + ps.map(function (p, i) { return p[0] === 'h2' ? '<h4>' + esc(i ? p[1] : L.desc) + '</h4>' : '<p>' + esc(p[1]) + '</p>'; }).join('') + '</section>' + (len > 520 ? '<button type="button" class="tv-more" data-tv-more>' + esc(L.more) + '</button>' : ''); }
    (x.groups || []).forEach(function (g) { h += '<section class="tv-box"><h4>' + esc(g.l) + '</h4><dl class="tv-dl' + (g.k === 'dates' ? ' dt' : '') + '">' + g.r.map(function (r) { var v = r[2], s = Array.isArray(v) ? '<span class="tv-chips">' + v.map(function (z) { return '<i dir="auto">' + esc(z) + '</i>'; }).join('') + '</span>' : r[0] === 'c_email' ? '<a class="link" dir="ltr" href="mailto:' + esc(v) + '">' + esc(v) + '</a>' : r[0] === 'c_phone' ? '<a class="link" dir="ltr" href="tel:' + esc(String(v).replace(/[^\d+]/g, '')) + '">' + esc(v) + '</a>' : esc(v); return '<div' + (Array.isArray(v) || String(v).length > 60 ? ' class="w"' : '') + '><dt>' + esc(r[1]) + '</dt><dd dir="' + (g.k === 'dates' && /^\d{2}\/\d{2}\/\d{4}/.test(v) ? 'ltr' : 'auto') + '">' + s + '</dd></div>'; }).join('') + '</dl></section>'; });
    if (x.facts && x.facts.length) h += '<dl class="tv-dl">' + x.facts.map(function (r) { return '<div' + (String(r[1]).length > 60 ? ' class="w"' : '') + '><dt>' + esc(r[0]) + '</dt><dd dir="auto">' + esc(r[1]) + '</dd></div>'; }).join('') + '</dl>';
    if (x.also && x.also.length) h += '<p class="tv-also"><b>' + esc(L.also) + '</b> ' + x.also.map(function (a) { return a[1] ? '<a class="link" target="_blank" rel="noopener" href="' + esc(a[1]) + '">' + esc(a[0]) + ' ↗</a>' : '<span>' + esc(a[0]) + '</span>'; }).join('') + '</p>';
    if (x.docs) h += '<div class="tv-docs"><div><b>' + esc(L.docs) + '</b><p>' + esc(x.docs.t) + (x.docs.p ? ' · ' + esc(L.docsP.replace('%s', x.docs.p)) : '') + '</p></div>' + (d.url ? '<a class="btn-ghost !py-1.5 !text-sm" target="_blank" rel="noopener" href="' + esc(d.url) + '">' + esc(L.openS) + ' ↗</a>' : '') + '</div>';
    if (!ps.length && !(x.groups || []).length && !(x.facts || []).length) h += '<p class="tv-n">' + esc(L.noD) + '</p>';
    return h;
  }
  /* المتقدمون: ملخص، ثم من رست عليه، ثم بقية العروض مرتبة بالسعر */
  function bidsHtml(b) {
    if (!b) return ''; var h = '<section class="tv-box tb-box"><h4>' + esc(L.bT) + '</h4>';
    if (!b.co) return b.note ? h + '<p class="tv-n tb-note">' + esc(b.note) + '</p></section>' : '';
    h += '<div class="tb-k">' + b.kpi.map(function (k) { return '<div><span>' + esc(k[0]) + '</span><b>' + esc(k[1]) + '</b></div>'; }).join('') + '</div>' + (b.tip ? '<p class="tb-tip">' + esc(b.tip) + '</p>' : '');
    var max = 0; b.co.forEach(function (c) { c.o.forEach(function (o) { if (o.v > max) max = o.v; }); });
    var row = function (c, i) { var multi = c.o.length > 1, hs = c.h && c.h.n ? (c.h.n === 1 ? L.bH1 : c.h.n === 2 ? L.bH2 : (c.h.n % 100 >= 3 && c.h.n % 100 <= 10 ? L.bH : L.bHm).replace('%s', c.h.n)) + (c.h.w ? ' · ' + L.bHw.replace('%s', c.h.w) : '') : '';
      return '<li class="tb-r' + (c.win ? ' win' : '') + (i >= 8 ? ' x' : '') + '"><div class="tb-h"><span class="tb-av">' + esc((c.n.replace(/^(شركة|مؤسسة|مكتب|مجموعة)\s+/, '') || c.n).slice(0, 1)) + '</span><div class="tb-nm"><b dir="auto">' + esc(c.n) + '</b>' + (hs ? '<button type="button" class="tb-hs" data-tb-k="' + esc(c.k) + '">' + esc(hs) + '</button>' : '') + '</div>' + (c.win ? '<span class="tb-w">' + esc(L.bW) + '</span>' : '') + '</div>'
        + c.o.map(function (o, j) { var tags = [multi ? L.bOf.replace('%s', j + 1) : '', o.g].filter(Boolean).join(' · ');
          return '<div class="tb-o"><div class="tb-bar"><i style="width:' + (o.v && max ? Math.max(3, o.v / max * 100).toFixed(1) : 0) + '%"></i></div><span class="tb-t">' + esc(tags) + (o.t ? ' <em class="' + (o.bad ? 'bad' : '') + '">' + esc(o.t) + '</em>' : '') + (o.s ? ' <em class="' + (o.bad ? 'bad' : '') + '">' + esc(o.s) + '</em>' : '') + '</span><b class="tb-a">' + esc(o.a || L.bNo) + '</b>' + (o.aw && o.aw !== o.a ? '<span class="tb-aw">' + esc(L.bAw) + ': <b>' + esc(o.aw) + '</b></span>' : '') + '</div>'; }).join('') + '</li>'; };
    var w = b.co.filter(function (c) { return c.win; }), r = b.co.filter(function (c) { return !c.win; });
    if (w.length) h += '<ul class="tb-l">' + w.map(function (c) { return row(c, 0); }).join('') + '</ul>';
    if (r.length) h += '<h5>' + esc(w.length ? L.bO : L.bA) + '</h5><ul class="tb-l">' + r.map(row).join('') + '</ul>' + (r.length > 8 ? '<button type="button" class="tv-more" data-tb-all>' + esc(L.bMore.replace('%s', r.length)) + '</button>' : '');
    return h + '<p class="tv-n tb-src">' + esc(b.src) + '</p></section>';
  }
  document.getElementById('td-more').addEventListener('click', function (e) {
    var al = e.target.closest('[data-tb-all]'); if (al) { al.previousElementSibling.classList.add('all'); al.remove(); return; }
    var k = e.target.closest('[data-tb-k]'); if (!k) return; var li = k.closest('.tb-r'), ex = li.querySelector('.tb-x'); if (ex) { ex.hidden = !ex.hidden; return; }
    ex = document.createElement('div'); ex.className = 'tb-x'; ex.innerHTML = '<p class="tv-n">' + esc(L.bHl) + '</p>'; li.appendChild(ex);
    var f = new FormData(); f.append('_csrf', C.csrf); f.append('action', 'bidder'); f.append('k', k.dataset.tbK); var me = cur ? jd(cur).id : 0;
    fetch(C.url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw 0;
      ex.innerHTML = '<ul>' + (j.r || []).filter(function (x) { return x.id !== me; }).map(function (x) { return '<li><div><b dir="auto">' + esc(x.n) + '</b><span dir="auto">' + esc([x.a, x.d].filter(Boolean).join(' · ')) + '</span></div><div class="tb-xv">' + (x.w ? '<span class="tb-w">' + esc(L.bW) + '</span>' : '') + '<b>' + esc(x.v) + '</b></div></li>'; }).join('') + '</ul>'; }).catch(function () { ex.remove(); toast(L.err, 'error'); }); });
  document.getElementById('td-more').addEventListener('click', function (e) { var b = e.target.closest('[data-tv-more]'); if (!b) return; var s = b.previousElementSibling, c = s.classList.toggle('cut'); b.textContent = c ? L.more : L.less; });
  /* بالإنجليزية: المحفوظ من الترجمات يُعرض وحده، والباقي بزر «ترجم هذه الصفحة» (تُرسل أرقام المنافسات فقط) */
  var nt, trBt = null;
  function trRows() { return mk.rows().filter(function (r) { return r._u && r.offsetParent; }).slice(0, 24); }
  function trBtn() { var n = trRows().filter(function (r) { return r._a; }).length, sh = root.querySelector('.tnd-shown'); if (!n) { if (trBt) trBt.hidden = true; return; } if (!sh) return; if (!trBt) { trBt = document.createElement('button'); trBt.type = 'button'; trBt.className = 'btn-ghost !py-1.5 !text-xs tnd-trb'; trBt.textContent = C.trP; sh.after(trBt);
      trBt.onclick = function () { var l = trRows(); if (!l.length) return trBtn(); trBt.disabled = true; trAsk(l, 1).then(function (left) { trBt.disabled = false; if (left >= l.length) toast(C.trX, 'error'); trBtn(); }).catch(function () { trBt.disabled = false; toast(C.trX, 'error'); }); }; } trBt.hidden = false; }
  function trAsk(l, fill) { var f = new FormData(); f.append('_csrf', C.csrf); f.append('action', 'tr'); f.append('ids', l.map(function (r) { return r.dataset.id; }).join(',')); if (fill) f.append('fill', '1');
    return req(f).then(function (j) { if (!j || !j.ok) throw 0; var left = {}; (j.more || []).forEach(function (i) { left[i] = 1; });
      l.forEach(function (r) { var x = (j.r || {})[r.dataset.id], t = r._u, c = r.querySelector('[data-mk-check]'), on = c && c.checked; if (!x || !t) return; t[28] = x; t[16] = r.dataset.mark || ''; r._t = t; tndFill(r); r.dataset.q += ' ' + x.join(' ').toLowerCase(); if (on) r.querySelector('[data-mk-check]').checked = true; if (left[r.dataset.id]) r._u = t; }); return (j.more || []).length; }); }
  window.tndNeed = function () { clearTimeout(nt); nt = setTimeout(function () { var l = trRows().filter(function (r) { return !r._a; }); if (!l.length) { trBtn(); return; } l.forEach(function (r) { r._a = 1; }); trAsk(l).then(trBtn, trBtn); }, 500); };
  if (C.en && C.ai) tndNeed();
  var sw = document.getElementById('tnd-ai'); if (sw && sw.tagName === 'BUTTON') sw.addEventListener('click', function () { if (sw.disabled) return; sw.disabled = true; var on = !sw.classList.contains('on'), f = new FormData(); f.append('_csrf', C.csrf); f.append('action', 'ai_toggle'); f.append('on', on ? '1' : '0');
    fetch(C.url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { sw.disabled = false; if (!j.ok) return toast(j.error || L.err, 'error'); sw.classList.toggle('on', on); sw.setAttribute('aria-checked', on ? 'true' : 'false'); toast(on ? C.aiOn : C.aiOff); setTimeout(function () { location.reload(); }, 900); }).catch(function () { sw.disabled = false; toast(L.err, 'error'); }); });
  function paint() { var m = cur ? cur.dataset.mark : ''; document.querySelectorAll('#td-acts [data-a]').forEach(function (b) { b.classList.toggle('!bg-amber-50', b.dataset.a === m); b.classList.toggle('!text-amber-700', b.dataset.a === m); if (b.dataset.a !== 'deal') b.setAttribute('aria-pressed', b.dataset.a === m); }); }
  document.getElementById('td-acts').addEventListener('click', function (e) { var b = e.target.closest('[data-a]'); if (!b || !cur) return; b.disabled = true;
    act(cur, b.dataset.a).then(function (j) { b.disabled = false; paint(); var d = jd(cur), lead = document.getElementById('td-lead'); if (d.lead) { lead.href = d.lead; lead.classList.remove('hidden'); var bd = document.getElementById('td-bid'); if (bd) bd.classList.add('hidden'); } }); });
  dlg.addEventListener('click', function (e) { if (e.target === dlg || e.target.closest('[data-close]')) dlg.close(); });
})();
