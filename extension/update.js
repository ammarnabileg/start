/* صفحة تحميل الإضافة: رابط آخر إصدار من ungiz.com فقط */
(function () {
  const AR = (navigator.language || '').toLowerCase().startsWith('ar'), T = (a, e) => AR ? a : e, $ = i => document.getElementById(i);
  document.documentElement.lang = AR ? 'ar' : 'en'; document.documentElement.dir = AR ? 'rtl' : 'ltr';
  $('h').textContent = T('تحميل الإضافة', 'Download the extension'); $('d').textContent = T('تحميل آخر إصدار', 'Download the latest version'); $('f').textContent = T('إصدارك الحالي: ', 'Your version: ') + chrome.runtime.getManifest().version;
})();
