/* محرر مواعيد الطابور: شبكة الأسبوع بالساعة (24 ساعة كلها)، ومواعيد بالدقيقة، وتراجع */
(function () {
  var X = window.QSX, form = document.getElementById('queueForm'); if (!X || !form) return;
  var T = X.t, $ = function (i) { return document.getElementById(i); }, set = {}, undo = null, dirty = X.dirty, sending = false;
  var grid = $('qs-grid'), list = $('qs-list'), inputs = $('qs-inputs'), err = $('qs-err');
  X.init.forEach(function (s) { set[s[0] + '|' + s[1]] = 1; });
  var pad = function (n) { return ('0' + n).slice(-2); };
  var AR = document.documentElement.lang === 'ar', ap = function (h) { return AR ? (h < 12 ? 'ص' : 'م') : (h < 12 ? 'AM' : 'PM'); };
  function t12(v) { var p = v.split(':'), h = +p[0]; return (h % 12 || 12) + ':' + p[1] + ' ' + ap(h); } // المحفوظ 24 ساعة، والمعروض 12 ككل الصفحات
  function el(tag, cls, txt) { var x = document.createElement(tag); x.className = cls; if (txt != null) x.textContent = txt; return x; }
  function build() {
    var top = el('div', 'flex gap-0.5 mb-1 text-[10px] text-ink-500'); top.style.paddingLeft = '4.5rem';
    for (var h = 0; h < 24; h++) top.appendChild(el('div', 'flex-1 text-center leading-tight whitespace-pre-line', (h % 12 || 12) + '\n' + ap(h)));
    grid.appendChild(top);
    grid.setAttribute('role', 'grid'); grid.setAttribute('aria-labelledby', 'qs-h'); top.setAttribute('aria-hidden', 'true');
    X.days.forEach(function (dn, d) {
      var row = el('div', 'flex gap-0.5 mb-0.5 items-center');  row.setAttribute('role', 'row'); var nm = el('div', 'shrink-0 text-xs text-ink-600 pe-1 text-end', dn); nm.style.cssText = 'width:4.5rem;position:sticky;left:0;z-index:1;background:rgb(var(--surface))'; nm.dir = 'auto'; nm.setAttribute('role', 'rowheader'); row.appendChild(nm);
      for (var h = 0; h < 24; h++) { var b = el('button', 'qs-c'); b.type = 'button'; b.dataset.d = d; b.dataset.h = h; b.tabIndex = -1; b.setAttribute('role', 'gridcell'); row.appendChild(b); }
      grid.appendChild(row);
    });
  }
  function at(d, h) { return Object.keys(set).filter(function (k) { var p = k.split('|'); return +p[0] === d && +p[1].split(':')[0] === h; }); }
  function fail(m) { err.textContent = m || ''; err.classList.toggle('hidden', !m); }
  function paint() {
    grid.querySelectorAll('.qs-c').forEach(function (c) { var d = +c.dataset.d, h = +c.dataset.h, k = at(d, h), on = k.length > 0, tx = k.map(function (x) { return x.split('|')[1]; }).join(' ');
      c.className = 'qs-c flex-1 h-7 rounded-md transition text-[9px] ' + (on ? 'bg-brand-600 hover:bg-brand-700 text-white' : 'bg-ink-100 hover:bg-brand-200');
      c.textContent = on && !/^\d\d:00$/.test(tx) ? (k.length > 1 ? k.length : ':' + tx.slice(3)) : ''; c.setAttribute('aria-selected', on); c.setAttribute('aria-label', X.days[d] + ' ' + (tx ? k.map(function (x) { return t12(x.split('|')[1]); }).join(AR ? '، ' : ', ') : t12(pad(h) + ':00'))); });
    var keys = Object.keys(set).sort(); list.textContent = ''; inputs.textContent = '';
    keys.forEach(function (k) { var p = k.split('|'), nm = X.days[p[0]] + ' ' + t12(p[1]), s = el('span', 'inline-flex items-center gap-1 rounded-full bg-ink-50 ps-2.5 pe-1 py-0.5 text-xs', X.days[p[0]] + ' · '), b = el('b', '', t12(p[1])), x = el('button', 'w-6 h-6 rounded-full hover:bg-red-50 hover:text-red-600', '×');
      b.dir = AR ? 'rtl' : 'ltr'; x.type = 'button'; x.dataset.k = k; x.setAttribute('aria-label', T.del.replace('%s', nm)); s.appendChild(b); s.appendChild(x); list.appendChild(s);
      [['slot_day[]', p[0]], ['slot_time[]', p[1]]].forEach(function (v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = v[0]; i.value = v[1]; inputs.appendChild(i); }); });
    $('qs-n').textContent = T.n.replace('%s', keys.length); $('qs-undo').classList.toggle('hidden', !undo); if (keys.length) fail('');
  }
  function snap() { undo = JSON.stringify(set); dirty = true; }
  function toggle(d, h, on) { var k = at(d, h); if (on === undefined) on = !k.length; if (on && !k.length) set[d + '|' + pad(h) + ':00'] = 1; if (!on) k.forEach(function (x) { delete set[x]; }); } // تشغيل خانة فيها 10:30 لا يمحو دقائقها
  build();
  // لوحة المفاتيح: Tab يدخل الشبكة مرة ويخرج مرة، والأسهم تنقل بين الخانات (الشبكة من اليسار إلى اليمين في اللغتين)
  function cell(d, h) { return grid.querySelector('.qs-c[data-d="' + d + '"][data-h="' + h + '"]'); }
  function rove(c, f) { grid.querySelectorAll('.qs-c[tabindex="0"]').forEach(function (x) { x.tabIndex = -1; }); c.tabIndex = 0; if (f) { c.focus({ preventScroll: true }); c.scrollIntoView({ block: 'nearest', inline: 'center' }); } }
  grid.addEventListener('focusin', function (e) { var c = e.target.closest('.qs-c'); if (c && c.tabIndex !== 0) rove(c); });
  grid.addEventListener('keydown', function (e) { var c = e.target.closest('.qs-c'); if (!c || e.altKey || e.metaKey) return; var d = +c.dataset.d, h = +c.dataset.h, k = e.key;
    if (k === 'ArrowRight') h++; else if (k === 'ArrowLeft') h--; else if (k === 'ArrowDown') d++; else if (k === 'ArrowUp') d--; else if (k === 'Home') { h = 0; if (e.ctrlKey) d = 0; } else if (k === 'End') { h = 23; if (e.ctrlKey) d = 6; } else return;
    e.preventDefault(); rove(cell(Math.max(0, Math.min(6, d)), Math.max(0, Math.min(23, h))), true); });
  // الفأرة: سحب على عدة خانات. اللمس: ضغطة فقط، فتمرير الشبكة بالإصبع لا يغيّر المواعيد
  var drag = null, skip = false;
  grid.addEventListener('pointerdown', function (e) { skip = false; var c = e.target.closest('.qs-c'); if (!c || e.pointerType !== 'mouse' || e.button !== 0) return; e.preventDefault(); c.focus(); snap(); drag = !at(+c.dataset.d, +c.dataset.h).length; toggle(+c.dataset.d, +c.dataset.h, drag); paint(); skip = true; });
  grid.addEventListener('pointerover', function (e) { if (drag === null) return; var c = e.target.closest('.qs-c'); if (c) { toggle(+c.dataset.d, +c.dataset.h, drag); paint(); } });
  document.addEventListener('pointerup', function () { drag = null; });
  document.addEventListener('pointercancel', function () { drag = null; });
  grid.addEventListener('click', function (e) { var c = e.target.closest('.qs-c'); if (!c) return; if (skip && e.detail) { skip = false; return; } snap(); toggle(+c.dataset.d, +c.dataset.h); paint(); }); // لمس ولوحة مفاتيح
  list.addEventListener('click', function (e) { var b = e.target.closest('[data-k]'); if (b) { snap(); delete set[b.dataset.k]; paint(); } });
  $('addSlot').onclick = function () { var t = $('qs-time').value, k = $('qs-day').value + '|' + t; if (!/^\d\d:\d\d$/.test(t)) return fail(T.time); if (set[k]) return fail(T.dup); snap(); set[k] = 1; paint(); };
  $('qs-undo').onclick = function () { if (undo) { set = JSON.parse(undo); undo = null; paint(); } };
  form.querySelectorAll('[data-p]').forEach(function (b) {
    b.onclick = function () {
      snap(); set = {}; var add = function (d, t) { set[d + '|' + t] = 1; }, p = b.dataset.p;
      if (p === '3w') { var w = X.work.length >= 3 ? X.work : [0, 2, 4]; [w[0], w[Math.floor(w.length / 2)], w[w.length - 1]].forEach(function (d) { add(d, '19:00'); }); }
      else if (p === 'daily') for (var d = 0; d < 7; d++) add(d, '19:00');
      else if (p === 'work2') X.work.forEach(function (d) { add(d, '10:00'); add(d, '19:00'); });
      paint();
    };
  });
  form.addEventListener('input', function () { dirty = true; });
  form.addEventListener('submit', function (e) { if (sending) { e.preventDefault(); return; } if (!Object.keys(set).length) { e.preventDefault(); fail(T.need); err.scrollIntoView({ block: 'center' }); return; } sending = true; var b = $('qs-save'); b.disabled = true; b.textContent = T.save; });
  window.addEventListener('beforeunload', function (e) { if (dirty && !sending) { e.preventDefault(); e.returnValue = ''; } });
  var ac = form.elements.active, dn = $('qs-defoff'); if (ac && dn) { var tg = function () { dn.hidden = ac.checked; }; ac.addEventListener('change', tg); tg(); }
  paint();
  // الجوال: الشبكة أعرض من الشاشة، فتبدأ من ساعات العمل أو أول موعد قبلها لا من منتصف الليل
  var h0 = Object.keys(set).reduce(function (m, k) { return Math.min(m, +k.split('|')[1].split(':')[0]); }, 8), c0 = grid.querySelector('.qs-c[data-h="' + h0 + '"]'), nm0 = grid.querySelector('.qs-c');
  if (c0) rove(c0);
  grid.parentNode.scrollLeft = c0 && nm0 ? c0.offsetLeft - nm0.offsetLeft : 0;
})();
