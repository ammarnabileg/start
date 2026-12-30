/* صفحة العملاء: اختيار مسارات البيع، وإغلاق قائمة الإضافة بعد الاختيار */
(function () {
  // اختيار الـ Pipelines (بعض/كل)
  var pm = document.getElementById('pr-plm'), pb = document.querySelector('[popovertarget="pr-plm"]');
  if (pm) { var ks = [].slice.call(pm.querySelectorAll('[data-plk]')), all = pm.querySelector('[data-plall]'), hid = pm.querySelector('[name=pl]');
    function sync() { var on = ks.filter(function (k) { return k.checked; }); all.checked = on.length === ks.length; all.indeterminate = on.length > 0 && on.length < ks.length; hid.value = all.checked ? '' : on.map(function (k) { return k.value; }).join(','); var go = pm.querySelector('.pr-plgo, .btn-primary'); if (go) go.disabled = !on.length; }
    all.addEventListener('change', function () { ks.forEach(function (k) { k.checked = all.checked; }); sync(); }); ks.forEach(function (k) { k.addEventListener('change', sync); }); sync();
    pm.addEventListener('toggle', function (e) { if (e.newState !== 'open') return; var r = pb.getBoundingClientRect(); pm.style.top = (r.bottom + 6) + 'px'; pm.style.left = Math.max(8, Math.min(innerWidth - pm.offsetWidth - 8, document.dir === 'rtl' ? r.right - pm.offsetWidth : r.left)) + 'px'; }); }
  ['pr-add-btn', 'pr-import-btn'].forEach(function (id) { var ab = document.getElementById(id); if (ab) ab.addEventListener('click', function () { var m = document.getElementById('pr-add-menu'); if (m && m.hidePopover) try { m.hidePopover(); } catch (e) {} }); });
})();
