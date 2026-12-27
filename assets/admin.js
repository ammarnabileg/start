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
    d.showModal();
    var i = d.querySelector('input:not([type=hidden]),select,textarea'); if (i) i.focus();
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-dlg]'); if (b) { e.preventDefault(); return open(b); }
    var c = e.target.closest('dialog [data-close]'); if (c) return c.closest('dialog').close();
    if (e.target.tagName === 'DIALOG' && e.target.classList.contains('wsx-dlg')) { var r = e.target.getBoundingClientRect(); if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) e.target.close(); }
    var y = e.target.closest('[data-copy]');
    if (y && navigator.clipboard) navigator.clipboard.writeText(y.dataset.copy).then(function () { var o = y.textContent; y.textContent = y.dataset.done || o; setTimeout(function () { y.textContent = o; }, 1400); });
  });
  // منع إرسال النموذج نفسه مرتين
  document.addEventListener('submit', function (e) {
    var f = e.target; if (!f.closest('dialog.wsx-dlg')) return;
    if (f.dataset.sent) { e.preventDefault(); return; } f.dataset.sent = '1'; setTimeout(function () { delete f.dataset.sent; }, 8000);
  });
})();
