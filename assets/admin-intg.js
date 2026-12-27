/* تكاملات المنصة: التصفية، والنافذة الجانبية، وفحص الاتصال */
(function () {
  var L = window.IG, $ = function (s) { return document.querySelector(s); }, A = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  var grid = $('#intg-grid'), q = $('#intg-q'), ov = $('#intg-overlay'), cat = '', st = '', cur = null, back = null; if (!grid) return;
  function press(l, f) { l.forEach(function (x) { var on = f(x); x.classList.toggle('on', on); x.setAttribute('aria-pressed', on); }); }
  function filter() { var t = q.value.trim().toLowerCase(), n = 0; A('.intg-card', grid).forEach(function (c) { var s = (!cat || c.dataset.cat === cat) && (!st || c.dataset.st === st) && (!t || c.dataset.q.indexOf(t) > -1); c.classList.toggle('hidden', !s); if (s) n++; }); A('.cnx-sec', grid).forEach(function (x) { x.hidden = !x.querySelector('.intg-card:not(.hidden)'); });
    $('#intg-empty').classList.toggle('hidden', n > 0); press(A('[data-kst]'), function (x) { return x.dataset.kst === st; }); press(A('#intg-cats [data-cat]'), function (x) { return x.dataset.cat === cat; }); }
  q.addEventListener('input', filter);
  function open(key, push) { var d = document.getElementById('drawer-' + key); if (!d || d === cur) return; if (cur) close(true); back = $('.intg-card[data-open="' + key + '"]'); cur = d; d.inert = false; d.classList.remove('translate-x-full', 'rtl:-translate-x-full'); d.classList.add('shadow-2xl');
    ov.classList.remove('opacity-0', 'pointer-events-none'); document.body.style.overflow = 'hidden'; if (push) history.replaceState(null, '', '#' + key); setTimeout(function () { if (cur === d) d.focus({ preventScroll: true }); }, 60); }
  function close(keep) { if (!cur) return; cur.inert = true; cur.classList.add('translate-x-full', 'rtl:-translate-x-full'); cur.classList.remove('shadow-2xl'); cur = null; if (keep) return;
    ov.classList.add('opacity-0', 'pointer-events-none'); document.body.style.overflow = ''; history.replaceState(null, '', location.pathname + location.search); if (back) back.focus({ preventScroll: true }); }
  function test(b) { var k = b.dataset.test, r = $('[data-res="' + k + '"]'), g = A('[data-badge="' + k + '"]'); b.disabled = true; r.className = 'ig-st text-xs mt-1'; r.textContent = L.ing;
    var fd = new FormData(); fd.append('_csrf', L.csrf); fd.append('action', 'test'); fd.append('svc', k);
    return fetch(location.pathname + location.search, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (x) { return x.json(); }).then(function (j) { var s = j.ok ? 'ok' : 'err'; r.className = 'ig-st text-xs mt-1 ' + s; r.textContent = j.info || j.error || ''; if (j.at) A('[data-at="' + k + '"]').forEach(function (x) { x.textContent = L.at.replace('%s', j.at); });
      g.forEach(function (x) { x.className = 'cnx-s ' + s; x.textContent = L[s]; }); var al = $('[data-alert="' + k + '"]'); if (al) { al.hidden = j.ok; if (!j.ok) al.querySelector('span').textContent = j.error || ''; } var c = $('.intg-card[data-open="' + k + '"]'); if (c.dataset.st !== s) { c.dataset.st = s; ['ok', 'err'].forEach(function (z) { var e = $('[data-kst="' + z + '"]'); e.querySelector('b').textContent = A('.intg-card[data-st="' + z + '"]').length; if (z === 'err') e.hidden = !A('.intg-card[data-st="err"]').length; }); filter(); } })
      .catch(function () { r.className = 'ig-st text-xs mt-1 err'; r.textContent = L.net; }).then(function () { b.disabled = false; }); }
  document.addEventListener('click', function (e) { var b = e.target.closest('button'); if (e.target === ov) return close(); if (!b) return;
    if (b.dataset.open) open(b.dataset.open, true); else if (b.hasAttribute('data-close') && b.closest('.intg-drawer')) close(); else if (b.dataset.test) test(b);
    else if (b.dataset.kst) { st = b.dataset.kst; filter(); } else if (b.dataset.cat != null && b.closest('#intg-cats')) { cat = b.dataset.cat; filter(); } else if (b.hasAttribute('data-clear')) { q.value = cat = st = ''; filter(); q.focus(); }
    else if (b.hasAttribute('data-reveal')) { var i = b.parentNode.querySelector('input'); i.type = i.type === 'password' ? 'text' : 'password'; b.setAttribute('aria-pressed', i.type === 'text'); } });
  document.addEventListener('keydown', function (e) { if ($('dialog[open]')) return; if (e.key === 'Escape') close();
    if (e.key === 'Tab' && cur) { var f = A('a[href],button:not([disabled]),input:not([type=hidden]),select,summary', cur).filter(function (x) { return x.offsetParent; }), a = f[0], z = f[f.length - 1], n = document.activeElement; if (!cur.contains(n) || (e.shiftKey && (n === a || n === cur)) || (!e.shiftKey && n === z)) { e.preventDefault(); (e.shiftKey ? z : a).focus(); } }
    if (!cur && e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) { e.preventDefault(); q.focus(); } });
  var ss = $('#smtpSecure'); ss.addEventListener('change', function () { var p = ss.form.smtp_port; if (['587', '465', '25', ''].indexOf(p.value) > -1) p.value = { tls: '587', ssl: '465', none: '25' }[ss.value]; });
  if (location.hash.length > 1) open(location.hash.slice(1)); window.addEventListener('hashchange', function () { open(location.hash.slice(1)); });
  var due = A('[data-test]').filter(function (b) { return +b.dataset.age > 1800; }); (function nx(i) { if (i < due.length) test(due[i]).then(function () { nx(i + 1); }); })(0); // فحص تلقائي لما مضى عليه نصف ساعة
})();
