/* على ungiz.com وحده: يضع إصدار الإضافة على الصفحة لتعرف هل يلزم تحديث، ويفتح نافذة التحديث عند ضغط زرها. لا يقرأ شيئًا من الصفحة */
(function () {
  document.documentElement.dataset.ungizExt = chrome.runtime.getManifest().version; dispatchEvent(new CustomEvent('ungiz-ext'));
  if (window.__ungizSite) removeEventListener('ungiz-ext-update', window.__ungizSite);
  window.__ungizSite = () => { try { chrome.runtime.sendMessage({ upd: 1 }); } catch (e) { location.reload(); } }; addEventListener('ungiz-ext-update', window.__ungizSite);
})();
