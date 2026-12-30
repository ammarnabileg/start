/* نوافذ صفحات إدارة المنصة: فتح وتعبئة وإغلاق، والنسخ */
(function () {
  'use strict';
  function open(b) {
    var d = document.getElementById(b.dataset.dlg); if (!d || !d.showModal) return;
    var f = d.querySelector('form'); if (f) f.reset();
    Object.keys(b.dataset).forEach(function (k) {
      if (k.indexOf('v') !== 0 || k.length < 2 || k[1] !== k[1].toUpperCase()) return;
      var n = k.slice(1).replace(/[A-Z]/g, function (c, i) { return (i ? '_' : '') + c.toLowerCase(); }), v = b.dataset[k];
      d.querySelectorAll('[name="' + n + '"]').forEach(function (i) { if (i.type === 'checkbox') i.checked = v === '1'; else i.value = v; });
      d.querySelectorAll('[data-t="' + n + '"]').forEach(function (x) { x.textContent = v; });
    });
    var m = b.closest('details[data-dropdown]'); if (m) m.removeAttribute('open');
    if (f && f.hasAttribute('data-plink')) plink(f, '');
    d.showModal();
    var i = d.querySelector('input:not([type=hidden]),select,textarea'); if (i) i.focus();
  }
  // رابط تغيير كلمة المرور: يظهر داخل النافذة نفسها مرة واحدة
  function plink(f, link) {
    f.querySelector('[data-out]').hidden = !link; f.querySelector('.adm-pw').hidden = !!link; f.querySelector('[data-err]').hidden = true;
    var s = f.querySelector('button:not([type=button])'); s.hidden = !!link; s.disabled = false; delete f.dataset.sent;
    f.querySelector('input[readonly].input').value = link;
    var w = f.querySelector('[data-pwa]'); if (link) w.href = 'https://wa.me/?text=' + encodeURIComponent(w.dataset.msg + '\n' + link); else w.removeAttribute('href');
  }
  document.addEventListener('submit', function (e) {
    var f = e.target; if (!f.hasAttribute('data-plink')) return; e.preventDefault();
    var s = f.querySelector('button:not([type=button])'), er = f.querySelector('[data-err]'); if (s.disabled || s.hidden) return; s.disabled = true; er.hidden = true;
    var id = f.querySelector('[name=id]').value;
    fetch(location.href, { method: 'POST', body: new FormData(f), credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }).then(function (j) {
      if (f.querySelector('[name=id]').value !== id) return;
      if (j.link) { f.querySelector('[name=admin_password]').value = ''; plink(f, j.link); f.querySelector('[data-pcopy]').focus(); return; }
      throw j;
    }).catch(function (x) { s.disabled = false; er.textContent = (x && x.error) || f.dataset.fail; er.hidden = false; if (x && x.field) f.querySelector('[name=' + x.field + ']').select(); });
  });
  document.addEventListener('click', function (e) {
    var pc = e.target.closest('[data-pcopy]');
    if (pc) { var li = pc.closest('form').querySelector('input[readonly].input'), ok = function () { var o = pc.dataset.o || (pc.dataset.o = pc.textContent); pc.textContent = pc.dataset.done; setTimeout(function () { pc.textContent = o; }, 1400); };
      if (navigator.clipboard) navigator.clipboard.writeText(li.value).then(ok, function () { li.select(); }); else { li.select(); if (document.execCommand('copy')) ok(); } return; }
    var b = e.target.closest('[data-dlg]'); if (b) { e.preventDefault(); return open(b); }
    var c = e.target.closest('dialog [data-close]'); if (c) return c.closest('dialog').close();
    if (e.target.tagName === 'DIALOG' && e.target.classList.contains('wsx-dlg')) { var r = e.target.getBoundingClientRect(); if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) e.target.close(); }
    var y = e.target.closest('[data-copy]');
    if (y && navigator.clipboard) navigator.clipboard.writeText(y.dataset.copy).then(function () { var o = y.textContent; y.textContent = y.dataset.done || o; setTimeout(function () { y.textContent = o; }, 1400); });
  });
  // منع إرسال النموذج نفسه مرتين
  document.addEventListener('submit', function (e) {
    var f = e.target; if (!f.closest('dialog.wsx-dlg') || f.hasAttribute('data-plink')) return;
    if (f.dataset.sent) { e.preventDefault(); return; } f.dataset.sent = '1'; setTimeout(function () { delete f.dataset.sent; }, 8000);
  });
  // اختيار الشركة بالبحث: القائمة تأتي عند الكتابة، ولا يُرسل اسم لم يُختر
  document.querySelectorAll('[data-wsfind]').forEach(function (b) {
    var i = b.querySelector('[role=combobox]'), h = b.querySelector('[name=workspace]'), l = b.querySelector('ul'), m = b.querySelector('[data-m]'), role = b.closest('form').querySelector('[name=ws_role]'), tm, seq = 0, at = -1;
    function shut() { l.hidden = true; l.textContent = ''; at = -1; i.setAttribute('aria-expanded', 'false'); i.removeAttribute('aria-activedescendant'); }
    function set(o) { h.value = o ? o.id : 0; role.disabled = !o; role.length = 1; (o ? o.r : []).forEach(function (x) { role.add(new Option(x[1], x[0])); }); i.setCustomValidity(!o && i.value.trim() ? b.dataset.pick : ''); m.textContent = o ? o.w : ''; }
    function pick(li) { i.value = li._o.n; set(li._o); shut(); i.focus(); }
    function go() { var q = i.value.trim(), me = ++seq; if (!q) return shut();
      fetch(b.dataset.wsfind + (b.dataset.wsfind.indexOf('?') < 0 ? '?' : '&') + 'ws_find=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(function (d) {
        if (me !== seq) return; shut(); m.textContent = d.l.length ? (d.more ? b.dataset.more : '') : b.dataset.none; if (!d.l.length) return;
        d.l.forEach(function (o, k) { var li = document.createElement('li'), s = document.createElement('span'), n = document.createElement('bdi'); li.id = 'un-l' + k; li.setAttribute('role', 'option'); li.setAttribute('aria-selected', 'false'); s.textContent = o.n; n.textContent = o.no; n.dir = 'ltr'; li.append(s, n); li._o = o; l.append(li); });
        l.hidden = false; i.setAttribute('aria-expanded', 'true');
      }).catch(function () { if (me === seq) { shut(); m.textContent = b.dataset.fail; } }); }
    i.addEventListener('input', function () { set(null); clearTimeout(tm); tm = setTimeout(go, 250); });
    l.addEventListener('mousedown', function (e) { e.preventDefault(); }); l.addEventListener('click', function (e) { var li = e.target.closest('li'); if (li) pick(li); });
    i.addEventListener('blur', shut);
    i.addEventListener('keydown', function (e) { var a = l.children; if (l.hidden) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (at >= 0) a[at].setAttribute('aria-selected', 'false'); at = (at + (e.key === 'ArrowDown' ? 1 : -1) + a.length) % a.length; a[at].setAttribute('aria-selected', 'true'); a[at].scrollIntoView({ block: 'nearest' }); i.setAttribute('aria-activedescendant', a[at].id); }
      else if (e.key === 'Enter' && at >= 0) { e.preventDefault(); pick(a[at]); } else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); shut(); } });
    b.closest('form').addEventListener('reset', function () { seq++; clearTimeout(tm); shut(); setTimeout(function () { set(null); }, 0); });
  });
})();
