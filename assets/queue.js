/* محرر مواعيد الطابور: شبكة الأسبوع بالساعة (24 ساعة كلها)، ومواعيد بالدقيقة، وتراجع */
(function () {
  var X = window.QSX, form = document.getElementById('queueForm'); if (!X || !form) return;
  var T = X.t, $ = function (i) { return document.getElementById(i); }, set = {}, undo = [], dirty = X.dirty, sending = false;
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
  // كل المقارنات بساعة الشركة: الأوقات الممنوعة مكتوبة بها، ولكل طابور منطقته
  function off() { var u = form.elements.usetz; return u && u.checked ? 0 : X.off; }
  function site(d, t, o) { var p = String(t).split(':'); return ((d * 1440 + +p[0] * 60 + +p[1] - o) % 10080 + 10080) % 10080; }
  function mins(v) { var p = String(v).split(':'); return +p[0] * 60 + +(p[1] || 0); }
  function black(m) { var d = Math.floor(m / 1440), t = m % 1440; return (X.black || []).some(function (r) { var ds = (r.days || []).map(Number), f = mins(r.from), e = mins(r.to), on = ds.indexOf(d) > -1; return f < e ? on && t >= f && t < e : f > e && ((on && t >= f) || (ds.indexOf((d + 6) % 7) > -1 && t < e)); }); }
  function nTxt(n) { var f = X.nf, m = n % 100; return n === 1 ? f[0] : n === 2 ? f[1] : (m >= 3 && m <= 10 ? f[2] : m >= 11 ? f[3] : f[4]).replace('%s', n); }
  function nameOf(k) { var p = k.split('|'); return X.days[p[0]] + ' ' + t12(p[1]); }
  function warn(keys) {
    var o = off(), w = $('qs-warn'), dup = [], blk = [];
    keys.forEach(function (k) { var p = k.split('|'), m = site(+p[0], p[1], o); if (black(m)) blk.push(T.blk.replace('%s', nameOf(k)));
      (X.other || []).forEach(function (q) { if (q.s.some(function (s) { return site(s[0], s[1], q.off) === m; })) dup.push(T.dup2.replace('%s', nameOf(k)).replace('%s', q.n)); }); });
    w.textContent = ''; [blk, dup].forEach(function (l) { l.slice(0, 3).forEach(function (v) { w.appendChild(el('p', '', v)); }); if (l.length > 3) w.appendChild(el('p', '', T.more.replace('%s', l.length - 3))); }); w.classList.toggle('hidden', !w.childNodes.length);
  }
  function chip(k, short) {
    var p = k.split('|'), s = el('span', 'inline-flex items-center gap-1 rounded-full bg-ink-50 ps-2.5 pe-1 py-0.5 text-xs', short ? null : X.days[p[0]] + ' · '), b = el('b', '', t12(p[1])), x = el('button', 'w-6 h-6 rounded-full hover:bg-red-50 hover:text-red-600', '×');
    b.dir = AR ? 'rtl' : 'ltr'; x.type = 'button'; x.dataset.k = k; x.setAttribute('aria-label', T.del.replace('%s', nameOf(k))); s.appendChild(b); s.appendChild(x); return s;
  }
  // الجوال: يوم في كل سطر، وزر الإضافة يفتح الوقت تحت يومه
  var days = $('qs-days'), addBox = $('qs-add'), addHome = addBox.parentNode, addNext = addBox.nextSibling, small = matchMedia('(max-width:640px)'), openDay = null;
  function drawDays(keys) {
    if (days.contains(addBox)) addHome.insertBefore(addBox, addNext);
    days.textContent = ''; addBox.classList.toggle('qs-in', small.matches); if (!small.matches) return;
    X.days.forEach(function (dn, d) {
      var r = el('div', 'qs-day'), h = el('div', 'qs-dh'), c = el('div', 'qs-dc'), mine = keys.filter(function (k) { return +k.split('|')[0] === d; }), a = el('button', 'qs-plus', '+ ' + T.add);
      a.type = 'button'; a.dataset.add = d; a.setAttribute('aria-expanded', openDay === d); a.setAttribute('aria-label', T.add + ' · ' + dn); h.appendChild(el('b', '', dn)); h.appendChild(a); r.appendChild(h);
      mine.forEach(function (k) { c.appendChild(chip(k, true)); }); if (!mine.length) c.appendChild(el('span', 'text-xs text-ink-500', T.none)); r.appendChild(c);
      if (openDay === d) { $('qs-day').value = d; r.appendChild(addBox); }
      days.appendChild(r);
    });
    addBox.hidden = openDay === null;
  }
  days.addEventListener('click', function (e) { var a = e.target.closest('[data-add]'); if (a) { openDay = openDay === +a.dataset.add ? null : +a.dataset.add; paint(); var f = openDay === null ? days.querySelector('[data-add="' + a.dataset.add + '"]') : $('qs-hh'); f.focus(); return; } var b = e.target.closest('[data-k]'); if (b) { snap(); delete set[b.dataset.k]; paint(); } });
  small.addEventListener('change', function () { addBox.hidden = false; paint(); });
  function fail(m) { err.textContent = m || ''; err.classList.toggle('hidden', !m); }
  function paint() {
    grid.querySelectorAll('.qs-c').forEach(function (c) { var d = +c.dataset.d, h = +c.dataset.h, k = at(d, h), on = k.length > 0, tx = k.map(function (x) { return x.split('|')[1]; }).join(' ');
      c.className = 'qs-c flex-1 h-9 rounded-md transition text-[11px] ' + (on ? 'bg-brand-600 hover:bg-brand-700 text-white' : 'bg-ink-100 hover:bg-brand-200') + (black(site(d, pad(h) + ':00', off())) ? ' qs-blk' : '');
      c.textContent = on && !/^\d\d:00$/.test(tx) ? (k.length > 1 ? k.length : ':' + tx.slice(3)) : ''; c.setAttribute('aria-selected', on); c.setAttribute('aria-label', X.days[d] + ' ' + (tx ? k.map(function (x) { return t12(x.split('|')[1]); }).join(AR ? '، ' : ', ') : t12(pad(h) + ':00')) + (c.classList.contains('qs-blk') ? ' · ' + T.blkC : '')); c.title = c.classList.contains('qs-blk') ? T.blkC : ''; });
    var keys = Object.keys(set).sort(); list.textContent = ''; inputs.textContent = '';
    keys.forEach(function (k) { var p = k.split('|'); list.appendChild(chip(k));
      [['slot_day[]', p[0]], ['slot_time[]', p[1]]].forEach(function (v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = v[0]; i.value = v[1]; inputs.appendChild(i); }); });
    drawDays(keys); warn(keys); $('qs-n').textContent = keys.length ? nTxt(keys.length) : T.none; $('qs-undo').classList.toggle('hidden', !undo.length); if (keys.length) fail('');
  }
  function snap() { undo.push(JSON.stringify(set)); if (undo.length > 20) undo.shift(); dirty = true; }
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
  $('addSlot').onclick = function () { var t = pad(+$('qs-hh').value % 12 + +$('qs-ap').value) + ':' + $('qs-mm').value, k = $('qs-day').value + '|' + t; if (set[k]) return fail(T.dup); snap(); set[k] = 1; paint(); };
  function back() { if (undo.length) { set = JSON.parse(undo.pop()); dirty = true; paint(); } }
  $('qs-undo').onclick = back;
  document.addEventListener('keydown', function (e) { if (!form.isConnected || !(e.ctrlKey || e.metaKey) || e.shiftKey || e.code !== 'KeyZ' || /^(INPUT|TEXTAREA)$/.test(e.target.tagName) && e.target.type !== 'checkbox' || !undo.length) return; e.preventDefault(); back(); });
  if (form.elements.usetz) form.elements.usetz.addEventListener('change', paint);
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
