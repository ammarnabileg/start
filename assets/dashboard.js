/* الرئيسية: أرقام بتعد، أوقات نسبية، منشور سريع، وتخصيص الأقسام (إخفاء + ترتيب بالسحب) */
(function () {
  var D = window.DSX; if (!D) return;
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  var store = { get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } }, set: function (k, v) { try { v ? localStorage.setItem(k, v) : localStorage.removeItem(k); } catch (e) {} } };

  /* ---------- أرقام بتعد ---------- */
  $$('[data-count]').forEach(function (el) {
    var to = +el.dataset.count, t0 = null, fmt = function (n) { return n.toLocaleString('en-US'); };
    if (!to || (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) return; el.textContent = '0';
    (function f(ts) { t0 = t0 || ts; var p = Math.min(1, (ts - t0) / 800); el.textContent = fmt(Math.round(to * (1 - Math.pow(1 - p, 3)))); if (p < 1) requestAnimationFrame(f); })(performance.now());
  });

  /* ---------- أوقات نسبية ---------- */
  var t0 = Date.now();
  function un(n, f, tpl) { if (!D.ar) { var s = tpl.replace('%s', n); return n === 1 ? s.replace(/^(1 \w+?)s\b/, '$1') : s; } return n === 1 ? f[0] : n === 2 ? f[1] : n <= 10 ? n + ' ' + f[2] : n + ' ' + f[3]; }
  function ago(sec) { sec = Math.max(0, sec); var m = Math.round(sec / 60); return m < 1 ? D.now : D.past.replace('%s', m < 60 ? un(m, ['دقيقة', 'دقيقتين', 'دقائق', 'دقيقة'], D.min) : m < 1440 ? un(Math.round(m / 60), ['ساعة', 'ساعتين', 'ساعات', 'ساعة'], D.hr) : un(Math.round(m / 1440), ['يوم', 'يومين', 'أيام', 'يومًا'], D.day)); }
  function paint() {
    var extra = (Date.now() - t0) / 1000;
    $$('.dash-rel').forEach(function (el) {
      if (!el.title) el.title = el.textContent;
      if (el.dataset.ago != null && el.dataset.ago !== '') el.textContent = ago(+el.dataset.ago + extra);
      else if (el.dataset.at) { var d = new Date(el.dataset.at); if (!isNaN(d)) el.textContent = ago((Date.now() - d) / 1000); }
    });
  }
  paint(); setInterval(paint, 60000);

  /* ---------- تخصيص: إخفاء وترتيب ---------- */
  var grid = $('#dash-grid'), btn = $('#dash-edit'), KK = 'dash_layout_' + D.ws;
  var top = function () { return $$('main [data-w]').filter(function (w) { return !grid.contains(w); }); };
  var lay = D.lay; if (!lay) try { lay = JSON.parse(store.get(KK) || 'null'); } catch (e) {}
  if (lay && (!Array.isArray(lay.order) || !Array.isArray(lay.hidden))) lay = null;
  // الافتراضي أخف: الأرقام الأربعة (مكررة مع «اليوم») وتعليقات المنشورات مخفية، وتترجع من «تخصيص»
  var custom = !!lay; lay = lay || { order: [], hidden: ['comments'] };
  // آخر ما عملت عليه
  var lb = $('#home-last'), lr = []; try { lr = JSON.parse(store.get('last-open-' + D.ws + '-' + D.uid) || '[]') || []; } catch (e) {}
  if (lb && lr.length) { lr.forEach(function (x) { if (!/^index\.php\?/.test(x.u)) return; var a = document.createElement('a'), s = document.createElement('span'), g = document.createElement('small'); a.href = x.u; s.textContent = x.l; s.dir = 'auto'; g.textContent = D.kinds[x.g] || ''; a.append(s, g); lb.appendChild(a); }); lb.hidden = false; } else if (lb) lb.remove();
  // من عمله في قسم واحد يبدأ به: العملاء، أو التقويم، أو الحملات. التخصيص المحفوظ يلغي ذلك
  if (!custom && D.lead) { var tdo = $('#home-todo'), fw = $('main [data-w="' + D.lead + '"]'); if (fw && grid && grid.contains(fw)) { grid.prepend(fw); fw = grid; } if (tdo && fw) tdo.after(fw); }
  function applyLayout() {
    if (grid && lay.order.length) lay.order.forEach(function (id) { var w = grid.querySelector(':scope > [data-w="' + id + '"]'); if (w) grid.appendChild(w); });
    $$('main [data-w]').forEach(function (w) { w.classList.toggle('dash-off', lay.hidden.indexOf(w.dataset.w) > -1); });
    fill(); folds();
  }
  /* ---------- على الجوال: البطاقات الثانوية مطوية حتى تُفتح، والاختيار يُحفظ على هذا الجهاز ---------- */
  var FD = ['tenders', 'last', 'journey', 'comments', 'accounts', 'activity'], FK = 'dash_fold_' + D.ws, fo = {}; try { fo = JSON.parse(store.get(FK) || '{}') || {}; } catch (e) {}
  function folds() {
    FD.forEach(function (k) {
      var w = $('main [data-w="' + k + '"]'), hd = w && !w.dataset.wait && w.dataset.wait !== '' && w.firstElementChild; if (!hd || w.querySelector(':scope > * > .dash-fb')) return;
      var b = document.createElement('button'), on = fo[k] === 1; b.type = 'button'; b.className = 'dash-fb'; b.setAttribute('aria-label', D.foldS.replace('%s', D.names[k] || k));
      b.innerHTML = '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
      var set = function () { w.classList.toggle('dash-fold', !on); b.setAttribute('aria-expanded', on); }; set();
      b.onclick = function () { on = !on; fo[k] = on ? 1 : 0; store.set(FK, JSON.stringify(fo)); set(); }; hd.classList.add('dash-fh'); hd.appendChild(b);
    });
  }
  // البطاقة الأخيرة تملأ بقية صفها، فلا يبقى فراغ بجانبها
  function fill() {
    if (!grid) return; var c = $$(':scope > [data-w]:not(.dash-off)', grid), occ = {}, r = 0, x = 0, free = function (y, a, n) { for (var i = 0; i < n; i++) if (a + i > 2 || occ[y + '-' + (a + i)]) return false; return true; };
    c.forEach(function (w, i) {
      w.classList.remove('dg2', 'dg3', 'dgr'); var n = w.classList.contains('lg:col-span-2') ? 2 : 1, last = i === c.length - 1, tall = w.dataset.w === 'ads' && !last;
      while (!free(r, x, n)) { if (++x > 2) { x = 0; r++; } }
      if (last) { var m = n; while (m < 3 && free(r, x, m + 1)) m++; if (m > n) w.classList.add('dg' + m); n = m; }
      if (tall) w.classList.add('dgr'); // الإعلانات أطول من جاراتها: تمتد صفين فلا يبقى فراغ تحت البطاقة المجاورة
      for (var k = 0; k < n; k++) { occ[r + '-' + (x + k)] = 1; if (tall) occ[(r + 1) + '-' + (x + k)] = 1; }
    });
  }
  var css = document.createElement('style');
  css.textContent = '.dash-off{display:none!important}body.dash-editing .dash-off{display:block!important;opacity:.35;filter:grayscale(1)}body.dash-editing .dash-off.grid{display:grid!important}'
    + 'body.dash-editing main [data-w]{position:relative;outline:2px dashed rgb(var(--brand-400));outline-offset:4px;border-radius:1rem}'
    + '.dash-mv{position:absolute;top:.5rem;inset-inline-end:3rem;display:flex;gap:.3rem;z-index:5}'
    + 'body.dash-editing #dash-grid>[data-w]{cursor:grab}body.dash-editing #dash-grid>[data-w].dragging{opacity:.4}'
    + '.dash-tg{position:absolute;top:-.9rem;inset-inline-end:-.6rem;z-index:20}';
  document.head.appendChild(css);
  applyLayout(); if (grid && window.MutationObserver) new MutationObserver(function () { fill(); }).observe(grid, { childList: true });
  // الحفظ في الحساب، والمتصفح نسخة احتياطية
  var pt = null;
  function push(clear) { clearTimeout(pt); var f = new FormData(); f.append('_csrf', D.csrf); if (clear) f.append('reset', 1); else f.append('lay', JSON.stringify(lay));
    return fetch(D.layUrl, { method: 'POST', body: f, credentials: 'same-origin', keepalive: true }).then(function (r) { return r.ok ? r.json() : {}; }).then(function (j) { return !!j.ok; }, function () { return false; }).then(function (ok) { if (!ok && window.fxToast) fxToast(D.saveErr, false); return ok; }); }
  function save() { clearTimeout(pt); pt = setTimeout(function () { push(); }, 600); if (grid) lay.order = $$(':scope > [data-w]', grid).map(function (w) { return w.dataset.w; }); store.set(KK, JSON.stringify(lay)); }
  function editOn(on) {
    document.body.classList.toggle('dash-editing', on);
    btn.querySelector('span') && (btn.querySelector('span').textContent = on ? D.done : D.edit);
    btn.setAttribute('aria-pressed', on); btn.classList.toggle('!bg-brand-600', on); btn.classList.toggle('!text-[#fff]', on);
    var bar = $('#dash-editbar');
    if (on && !bar) {
      bar = document.createElement('div'); bar.id = 'dash-editbar'; bar.className = 'mb-4 flex flex-wrap items-center gap-3 rounded-2xl border border-brand-200 bg-brand-50 px-4 py-2.5 text-sm text-brand-800';
      bar.innerHTML = '<span class="flex-1"></span><button type="button" class="link text-xs"></button>';
      bar.querySelector('span').textContent = D.hint; bar.querySelector('button').textContent = D.reset;
      bar.querySelector('button').onclick = function () { push(true).then(function (ok) { if (ok) { store.set(KK, ''); location.reload(); } }); };
      var anchor = top()[0] || grid; anchor.parentNode.insertBefore(bar, anchor);
    } else if (!on && bar) bar.remove();
    $$('main [data-w]').forEach(function (w) {
      var tg = w.querySelector(':scope > .dash-tg');
      if (on && !tg) {
        tg = document.createElement('button'); tg.type = 'button'; tg.className = 'dash-tg w-8 h-8 rounded-lg bg-white border border-ink-200 shadow flex items-center justify-center text-ink-600 hover:text-brand-700';
        var paintTg = function () { var hid = lay.hidden.indexOf(w.dataset.w) > -1; tg.title = (D.names[w.dataset.w] || '') + (hid ? ' · ' + D.hidden : ''); tg.setAttribute('aria-label', (hid ? D.showS : D.hideS).replace('%s', D.names[w.dataset.w] || '')); tg.innerHTML = hid ? '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M3 3l18 18M10.6 10.6a2 2 0 002.8 2.8M9.9 5.1A9.8 9.8 0 0112 5c5 0 9 5 9 7a9.6 9.6 0 01-2.2 3.2M6.6 6.6C4.4 8 3 10.4 3 12c0 2 4 7 9 7a9.4 9.4 0 004.3-1"/></svg>' : '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M3 12c0-2 4-7 9-7s9 5 9 7-4 7-9 7-9-5-9-7z"/><circle cx="12" cy="12" r="3"/></svg>'; };
        tg.onclick = function (e) { e.preventDefault(); e.stopPropagation(); var i = lay.hidden.indexOf(w.dataset.w); i > -1 ? lay.hidden.splice(i, 1) : lay.hidden.push(w.dataset.w); applyLayout(); paintTg(); save(); };
        paintTg(); if (getComputedStyle(w).position === 'static') w.style.position = 'relative'; w.appendChild(tg);
      } else if (!on && tg) tg.remove();
      if (grid.contains(w)) { w.draggable = on;
        var mv = w.querySelector(':scope > .dash-mv');
        if (on && !mv) { mv = document.createElement('span'); mv.className = 'dash-mv';
          [['up', -1, 'M6 15l6-6 6 6'], ['down', 1, 'M6 9l6 6 6-6']].forEach(function (x) { var b = document.createElement('button'); b.type = 'button'; b.title = D[x[0]]; b.setAttribute('aria-label', D[x[0]] + ': ' + (D.names[w.dataset.w] || '')); b.className = 'w-8 h-8 rounded-lg bg-white border border-ink-200 shadow flex items-center justify-center text-ink-600 hover:text-brand-700'; b.innerHTML = '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="' + x[2] + '"/></svg>';
            b.onclick = function (e) { e.preventDefault(); e.stopPropagation(); var sib = x[1] < 0 ? w.previousElementSibling : w.nextElementSibling; if (!sib) return; var go = window.MO && MO.snap(grid, ':scope > [data-w]', 'w'); x[1] < 0 ? grid.insertBefore(w, sib) : grid.insertBefore(sib, w); if (go) go(); save(); b.focus(); }; mv.appendChild(b); });
          w.appendChild(mv); } else if (!on && mv) mv.remove(); }
    });
  }
  document.addEventListener('click', function (e) { var q = $('.dqa[open]'); if (q && !q.contains(e.target)) q.open = false; });
  // السحب والإفلات جوه الشبكة
  if (grid) {
    var drag = null;
    grid.addEventListener('dragstart', function (e) { var w = e.target.closest && e.target.closest('#dash-grid > [data-w]'); if (!w || !document.body.classList.contains('dash-editing')) return; drag = w; w.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', w.dataset.w); } catch (x) {} });
    grid.addEventListener('dragend', function () { if (drag) drag.classList.remove('dragging'); drag = null; save(); });
    grid.addEventListener('dragover', function (e) {
      if (!drag) return; e.preventDefault();
      var over = e.target.closest && e.target.closest('#dash-grid > [data-w]'); if (!over || over === drag) return;
      var r = over.getBoundingClientRect(), before = (e.clientY - r.top) < r.height / 2;
      var ref = before ? over : over.nextSibling; if (ref === drag || ref === drag.nextSibling) return;
      var go = window.MO && MO.snap(grid, ':scope > [data-w]', 'w'); grid.insertBefore(drag, ref); if (go) go();
    });
    grid.addEventListener('click', function (e) { if (document.body.classList.contains('dash-editing') && e.target.closest('a')) e.preventDefault(); }, true);
  }
  // تذكير بالأقسام المخفية، حتى لا يضيع قسم أُخفي سابقًا
  function hidNote() {
    var n = $$('main [data-w].dash-off').length, el = $('#dash-hid'), on = document.body.classList.contains('dash-editing');
    if (!n || on || !btn) { if (el) el.remove(); return; }
    if (!el) { el = document.createElement('div'); el.id = 'dash-hid'; el.className = 'mt-6 text-center text-xs text-ink-500'; el.innerHTML = '<span></span> · <button type="button" class="link font-medium"></button>'; (grid || top()[0]).insertAdjacentElement('afterend', el);
      el.querySelector('button').onclick = function () { editOn(true); hidNote(); scrollTo({ top: 0 }); }; }
    el.querySelector('span').textContent = D.hidN.replace('%s', n); el.querySelector('button').textContent = D.show;
  }
  function finish() { editOn(false); hidNote(); push().then(function (ok) { if (ok && lay.hidden.indexOf('comments') < 0 && !D.cm && $('main [data-w=comments]')) location.reload(); }); }
  hidNote();
  if (!D.lay && store.get(KK)) push(); // تخصيص محفوظ في هذا المتصفح من قبل: يُنقل إلى الحساب

  /* ---------- ما يحتاجك الآن: تم، أو غدًا، مع تراجع ---------- */
  var td = $('#home-todo'), show;
  if (td) {
    var left = function () { return $$('li[data-k]:not(.gone)', td); };
    var more = $('.ht-more', td); more.onclick = function () { var n = +td.dataset.n; td.dataset.n = 99; show(); var x = left()[n], a = x && x.querySelector('a'); if (a) a.focus(); };
    show = function () { var l = left(), n = +td.dataset.n; l.forEach(function (x, i) { x.hidden = i >= n; }); more.hidden = l.length <= n; more.textContent = D.more.replace('%s', l.length - n); var c = $('.ht-c', td); c.textContent = l.length; c.hidden = !l.length; $('.ht-e', td).hidden = l.length > 0 || !!$('.ht-ur', td); };
    var send = function (k, sg, act) { var f = new FormData(); f.append('_csrf', D.csrf); f.append('k', k); f.append('s', sg); f.append('act', act); return fetch(D.todoUrl, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw j.error || 0; }); };
    var bad = function (x) { if (window.fxToast) fxToast(typeof x === 'string' ? x : D.saveErr, false); };
    td.addEventListener('click', function (e) {
      var b = e.target.closest('[data-ht]'); if (!b) return; var li = b.closest('li'), act = b.dataset.ht, k = li.dataset.k, sg = li.dataset.s, back = function () { li.classList.remove('gone'); li.hidden = false; u.remove(); show(); };
      var u = document.createElement('li'); u.className = 'ht-ur'; u.innerHTML = '<span class="ht-u" role="status"></span><button type="button" class="link text-sm"></button>'; u.firstChild.textContent = act === 'later' ? D.tmr : D.hid; u.lastChild.textContent = D.undo;
      li.classList.add('gone'); li.hidden = true; li.after(u); show(); u.lastChild.focus();
      // لا يختفي «تراجع» والمؤشر فوقه أو تركيز لوحة المفاتيح داخله، وبعد اختفائه ينتقل التركيز إلى البند التالي
      var tm, over = false, wait = function () { clearTimeout(tm); tm = setTimeout(function () { if (over || u.querySelector(':focus-visible')) { wait(); return; } var had = u.contains(document.activeElement), nx = u.nextElementSibling; while (nx && nx.hidden) nx = nx.nextElementSibling; u.remove(); show(); if (had) { var a = (nx || td).querySelector('li a, .ht-b a, header a'); if (a) a.focus({ preventScroll: true }); } }, 8000); }; wait();
      u.onmouseenter = function () { over = true; }; u.onmouseleave = function () { over = false; wait(); };
      u.lastChild.onclick = function () { clearTimeout(tm); send(k, sg, 'undo').then(function () { back(); var a = li.querySelector('a'); if (a) a.focus(); }, function (x) { bad(x); wait(); }); };
      send(k, sg, act).catch(function (x) { clearTimeout(tm); back(); bad(x); });
    });
  }
  /* ---------- الصفحة ظهرت بآخر نسخة: نجلب الجديد ثم نبدّل البطاقات التي تغيّرت وحدها ---------- */
  var FILL = ['brief', 'kpis', 'inbox', 'upcoming', 'comments', 'accounts', 'journey'];
  function put(doc) {
    if (document.body.classList.contains('dash-editing')) { setTimeout(function () { put(doc); }, 1500); return; } // يرتّب البطاقات الآن
    FILL.forEach(function (k) {
      var o = $('main [data-w="' + k + '"]'), n = doc.querySelector('main [data-w="' + k + '"]');
      if (o && n) { if (!o.contains(document.activeElement)) o.replaceWith(document.importNode(n, true)); }
      else if (o) o.remove();
      else if (n && grid && n.parentNode.id === 'dash-grid') grid.appendChild(document.importNode(n, true));
    });
    ['[data-dv="setup"]', '#dash-bad'].forEach(function (x) { var o = $(x), n = doc.querySelector(x), a = $('#home-todo'); if (o) o.remove(); if (n && a) a.before(document.importNode(n, true)); });
    var nt = doc.querySelector('#home-todo ul'), ot = $('#home-todo ul'); if (nt && ot && !$('.ht-ur', ot)) { ot.innerHTML = nt.innerHTML; if (show) show(); }
    var a0 = $('#dash-age'), a1 = doc.querySelector('#dash-age'); if (a0 && a1) a0.textContent = a1.textContent;
    applyLayout(); paint(); hidNote();
  }
  function fillNow() {
    var a = $('#dash-age'), here = $('#dash-grid'); if (a) a.textContent = D.fillMsg;
    var ok = function (r) { if (!r.ok || r.redirected) throw 0; return r; };
    fetch(D.fill, { credentials: 'same-origin' }).then(ok).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw 0; return fetch(D.home, { credentials: 'same-origin' }); }).then(ok).then(function (r) { return r.text(); })
      .then(function (h) { if (here && here.isConnected) put(new DOMParser().parseFromString(h, 'text/html')); })
      .catch(function () {
        if (!here || !here.isConnected || !a) return; $$('[data-wait]').forEach(function (x) { x.classList.remove('animate-pulse'); });
        a.textContent = D.fillErr + ' '; var b = document.createElement('button'); b.type = 'button'; b.className = 'link'; b.textContent = D.again; b.onclick = fillNow; a.appendChild(b);
      });
  }
  if (D.fill) fillNow();
  var tm0 = $('.dh-team'); if (tm0) tm0.addEventListener('toggle', function () { if (innerWidth < 768) store.set('dash_team_open', tm0.open ? '1' : ''); });

  /* ---------- تحديث: مؤشر انشغال ومنع الضغط المتكرر ---------- */
  var rf = $('#dash-refresh');
  if (rf) { rf.addEventListener('click', function (e) { if (rf.getAttribute('aria-busy') === 'true') { e.preventDefault(); return; } if (e.ctrlKey || e.metaKey || e.shiftKey) return; rf.setAttribute('aria-busy', 'true'); document.body.classList.add('dash-busy'); });
    addEventListener('pageshow', function () { rf.removeAttribute('aria-busy'); document.body.classList.remove('dash-busy'); }); }
  var cnt = $('#agent-today [name=content_count]'), run = $('#agent-today [data-ctpl]');
  if (cnt && run) cnt.addEventListener('input', function () { run.dataset.confirm = run.dataset.ctpl.replace('%s', Math.max(3, Math.min(14, +cnt.value || 5))); });
  if (btn) btn.onclick = function () { var was = document.body.classList.contains('dash-editing'); if (was) finish(); else { editOn(true); hidNote(); } };
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && document.body.classList.contains('dash-editing')) finish(); });
})();
