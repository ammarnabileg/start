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
})();
