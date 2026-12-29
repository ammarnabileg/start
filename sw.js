/* تطبيق الموبايل (PWA): بيحفظ الملفات الثابتة بس (CSS/JS/خطوط/أيقونات) عشان الفتح يبقى أسرع.
   الصفحات نفسها مابتتحفظش على الجهاز أبدًا (فيها بيانات العملاء)، ولو مفيش نت بتظهر صفحة "مفيش اتصال". */
var V = 'aipush-v3', OFF = 'offline.html';
self.addEventListener('install', function (e) { e.waitUntil(caches.open(V).then(function (c) { return c.addAll([OFF]); }).then(function () { return self.skipWaiting(); })); });
self.addEventListener('activate', function (e) { e.waitUntil(caches.keys().then(function (ks) { return Promise.all(ks.filter(function (k) { return k !== V; }).map(function (k) { return caches.delete(k); })); }).then(function () { return self.clients.claim(); })); });
self.addEventListener('fetch', function (e) {
  var r = e.request; if (r.method !== 'GET') return;
  var u = new URL(r.url); if (u.origin !== location.origin) return;
  if (/\/assets\/.+\.(css|js|png|svg|woff2?)$/.test(u.pathname)) { // ملفات ثابتة: من الشبكة أولًا، والنسخة المحفوظة عند انقطاعها. ولكل ملف نسخة واحدة
    e.respondWith(caches.open(V).then(function (c) { return fetch(r).then(function (res) { if (res.ok) { var cp = res.clone(); e.waitUntil(c.put(r, cp).then(function () { return c.keys(); }).then(function (ks) { return Promise.all(ks.filter(function (k) { return new URL(k.url).pathname === u.pathname && k.url !== r.url; }).map(function (k) { return c.delete(k); })); }).catch(function () {})); } return res; }).catch(function () { return c.match(r); }); }));
    return;
  }
  // الصفحات: الشبكة أولًا، ومع أي فشل مؤقت (نشر/انقطاع لحظي) نعيد المحاولة مرة قبل عرض صفحة "مفيش اتصال"
  if (r.mode === 'navigate') {
    e.respondWith(
      fetch(r).catch(function () {
        return new Promise(function (res) { setTimeout(res, 1200); }).then(function () { return fetch(r); });
      }).catch(function () { return caches.match(OFF); })
    );
  }
});
