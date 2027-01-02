/*
 * أفعال الأزرار والصور الصغيرة بدل كتابة السكربت داخل HTML: سياسة أمان المحتوى تمنع onclick وأخواتها.
 * يُحمَّل في أعلى الصفحة قبل أي صورة، ويستقبل الأحداث في مرحلة الالتقاط فيعمل مع ما يُضاف لاحقًا.
 *   data-ux="فعل"  نقرة، وdata-ux-to الهدف (محدد CSS)، وdata-ux-v القيمة
 *   data-ux-ch="فعل"  تغيير قيمة     data-ux-sub="فعل"  إرسال نموذج
 *   data-ux-err="فعل"  تعذّر تحميل صورة     data-ux-ok="كلاس"  نجح تحميلها فيُضاف الكلاس إلى الحاوية
 */
/* محتوى جُلب من الخادم ووُضع في الصفحة: لا يُعاد تشغيل إلا السكربت الذي يحمل رمز رده، فما دُسّ في المحتوى لا يأخذ رمز هذه الصفحة */
window.uxKey = function (d) { var s = d.querySelector('head script[nonce]'); return s ? s.nonce || s.getAttribute('nonce') : ''; };
window.uxScript = function (o, key) { var n = document.createElement('script'); if (key && (o.nonce || o.getAttribute('nonce')) === key) n.nonce = window.uxKey(document); return n; };
(function () {
  'use strict';
  var q = function (s) { try { return s ? document.querySelector(s) : null; } catch (e) { return null; } };
  var send = function (f) { if (!f) return; if (f.requestSubmit) f.requestSubmit(); else f.submit(); };
  var show = function (box, s) { if (box) box.querySelectorAll(s || '[hidden]').forEach(function (x) { x.hidden = false; }); };
  var A = {
    print: function () { window.print(); },
    reload: function () { location.reload(); },
    back: function () { history.back(); },
    select: function (b) { b.select(); },
    close: function (b) { var d = b.closest('dialog'); if (d) d.close(); },
    shade: function (b, e) { if (e.target === b && b.close) b.close(); },
    open: function (b) { var d = q(b.dataset.uxTo); if (d && d.showModal && !d.open) d.showModal(); },
    tap: function (b) { var d = q(b.dataset.uxTo); if (d) d.click(); },
    drop: function (b) { b.parentNode.remove(); },
    all: function (b) { b.previousElementSibling.classList.add('all'); b.remove(); },
    more: function (b) { var t = b.dataset.uxTo; show(t === 'parent' ? b.parentNode : t ? q(t) : b.previousElementSibling, b.dataset.uxV); b.remove(); },
    wrap: function (b) { b.classList.toggle('truncate'); },
    blank: function (b) { var i = b.form.elements[b.dataset.uxV]; if (i) i.value = ''; },
    force: function (b) { b.form.elements.force.value = b.dataset.uxV; send(b.form); },
    set: function (b) { var i = q(b.dataset.uxTo); if (!i) return; i.value = b.dataset.uxV; i.dispatchEvent(new Event('input', { bubbles: true })); i.focus(); },
    copy: function (b) { var i = q(b.dataset.uxTo); if (!i) return; i.select(); if (navigator.clipboard) navigator.clipboard.writeText(i.value); b.textContent = '✓'; },
    theme: function (b) { location.href = document.documentElement.classList.contains('dark') ? b.dataset.urlLight : b.dataset.urlDark; }
  };
  var C = {
    go: function (i) { i.form.submit(); },
    send: function (i) { send(i.form); },
    design: function (i) { if (i.files[0] && window.DZX) window.DZX.addFile(i.files[0]); i.value = ''; }
  };
  var S = {
    stop: function (f, e) { e.preventDefault(); },
    range: function (f) { var a = f.querySelectorAll('[type=date]'); f.elements[f.dataset.uxTo].value = a[0].value + '_' + a[1].value; },
    once: function (f) { var b = f.querySelector('.btn-primary'); setTimeout(function () { if (b) b.disabled = true; }, 0); }
  };
  var span = function (i, c, t) { var d = document.createElement('span'); d.className = c; d.textContent = t || ''; i.replaceWith(d); return d; };
  var E = {
    rm: function (i) { i.remove(); },
    hide: function (i) { i.style.display = 'none'; },
    link: function (i) { var a = i.closest('a'); if (a) a.remove(); },
    letter: function (i) { var d = document.createElement('div'); d.className = i.dataset.c + ' rounded-full bg-indigo-100 text-indigo-700 flex items-center justify-center font-bold'; d.textContent = i.dataset.l; i.replaceWith(d); },
    text: function (i) { span(i, 'ab-imgbad', i.dataset.uxV); },
    bad: function (i) { var p = i.parentNode; p.classList.add('bad'); p.title = i.dataset.uxV || ''; i.remove(); },
    noimg: function (i) { if (window.caNoImg) window.caNoImg(i); else i.remove(); },
    film: function (i) { var d = span(i, 'w-9 h-9 rounded bg-ink-100 grid place-items-center text-[10px]'); if (window.uic) d.innerHTML = window.uic('film', 'w-4 h-4'); }
  };
  var has = function (o, k) { return Object.prototype.hasOwnProperty.call(o, k) ? o[k] : null; };
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-ux]'); if (!b || b.disabled) return;
    var f = has(A, b.dataset.ux); if (f) f(b, e);
  }, true);
  document.addEventListener('keydown', function (e) { // عنصر بدور زر: يعمل بالمفتاحين مثل الزر
    var b = e.target; if ((e.key !== 'Enter' && e.key !== ' ') || !b.matches || !b.matches('[role=button][data-ux]') || b.tagName === 'BUTTON') return;
    e.preventDefault(); b.click();
  }, true);
  document.addEventListener('change', function (e) { var f = e.target.dataset && has(C, e.target.dataset.uxCh || ''); if (f) f(e.target, e); }, true);
  document.addEventListener('focusin', function (e) { var t = e.target.dataset && q(e.target.dataset.uxFocus); if (t) t.checked = true; }, true);
  document.addEventListener('submit', function (e) { var f = e.target.dataset && has(S, e.target.dataset.uxSub || ''); if (f) f(e.target, e); }, true);
  document.addEventListener('error', function (e) { var i = e.target, f = i && i.tagName === 'IMG' && has(E, i.dataset.uxErr || ''); if (f && i.parentNode) f(i); }, true);
  document.addEventListener('load', function (e) { var i = e.target; if (i && i.tagName === 'IMG' && i.dataset.uxOk && i.parentNode) i.parentNode.classList.add(i.dataset.uxOk); }, true);
})();
