// العملاء المحتملون: الهيكل ظاهر، وهذا يجلب الصفحة كاملة ويضع محتواها مكانه
(function () {
  var box = document.getElementById('ld-root'); if (!box || !box.dataset.err) return;
  var skel = box.innerHTML, u = new URL(location.href); u.searchParams.set('full', '1');
  // السكربت المنقول بالنص لا يعمل: يُعاد إنشاؤه بالترتيب، وكل ملف بعد الذي قبله
  function run(list, key) {
    var s = list.shift(); if (!s) return; var n = uxScript(s, key);
    if (s.src) { n.src = s.getAttribute('src'); n.onload = n.onerror = function () { run(list, key); }; document.body.appendChild(n); } else { n.textContent = s.textContent; document.body.appendChild(n); run(list, key); }
  }
  function fail() {
    var b = document.createElement('button'), p = document.createElement('p'), d = document.createElement('div'); b.type = 'button'; b.className = 'btn-primary'; b.textContent = box.dataset.retry; b.onclick = load;
    p.textContent = box.dataset.err; p.className = 'text-sm text-red-700'; p.setAttribute('role', 'alert'); d.className = 'card p-6 space-y-3'; d.append(p, b); box.replaceChildren(d); box.removeAttribute('aria-busy');
  }
  function load() {
    box.innerHTML = skel; box.setAttribute('aria-busy', 'true');
    fetch(u, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw 0; return r.text(); }).then(function (h) {
      var d = new DOMParser().parseFromString(h, 'text/html'), n = d.getElementById('ld-root'); if (!n || n.dataset.err) throw 0;
      var sc = []; for (var e = n.nextElementSibling; e; e = e.nextElementSibling) if (e.tagName === 'SCRIPT') sc.push(e);
      box.replaceWith(document.adoptNode(n)); run(sc, uxKey(d));
    }).catch(fail);
  }
  load();
})();
