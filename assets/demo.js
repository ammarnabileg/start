/* شريط البيئة التجريبية: نسخ الرابط، إعادة الضبط، الجولة التعريفية. بيتحمّل في وضع الديمو بس. */
(function () {
  var D = window.DEMO || {}; if (D.__init) return; D.__init = true;
  function toast(msg) {
    var t = document.createElement('div');
    t.textContent = msg; t.setAttribute('role', 'status');
    t.style.cssText = 'position:fixed;bottom:24px;left:50%;transform:translateX(-50%);background:#081510;color:#fff;padding:10px 16px;border-radius:12px;z-index:9999;font-size:14px;box-shadow:0 10px 30px rgba(0,0,0,.3)';
    document.body.appendChild(t); setTimeout(function () { t.remove(); }, 2200);
  }
  document.addEventListener('click', function (e) {
    var c = e.target.closest('[data-demo-copy]');
    if (c) { var u = c.getAttribute('data-demo-copy'); (navigator.clipboard ? navigator.clipboard.writeText(u) : Promise.reject()).then(function () { toast(D.copied); }, function () { prompt('', u); }); return; }
    if (e.target.closest('[data-demo-reset]')) { (window.fxAsk ? fxAsk(D.confirm, { danger: true }) : Promise.resolve(confirm(D.confirm))).then(function (ok) { if (ok) document.getElementById('demo-reset-form').submit(); }); return; }
    if (e.target.closest('[data-demo-tour]')) { tourStart(); return; }
  });

  /* الجولة: خطوات بتنقّل بين الصفحات الحقيقية، والحالة في sessionStorage */
  var KEY = 'demoTour:' + D.ind;
  function st() { try { return JSON.parse(sessionStorage.getItem(KEY) || 'null'); } catch (e) { return null; } }
  function save(v) { try { v ? sessionStorage.setItem(KEY, JSON.stringify(v)) : sessionStorage.removeItem(KEY); } catch (e) {} }
  function page() { var m = location.search.match(/[?&]p=([a-z_]+)/); return m ? m[1] : 'dashboard'; }
  function tourStart() { save({ i: 0 }); go(0); }
  function go(i) {
    var s = (D.tour || [])[i]; if (!s) { save(null); return; }
    save({ i: i });
    if (s.p === 'register') { show(i); return; }
    if (page() !== s.p) { location.href = 'index.php?p=' + s.p; return; }
    show(i);
  }
  function show(i) {
    var s = D.tour[i], n = D.tour.length, ar = D.ar;
    var old = document.getElementById('demo-tour'); if (old) old.remove();
    var box = document.createElement('div'); box.id = 'demo-tour'; box.setAttribute('role', 'dialog'); box.setAttribute('aria-label', s.t);
    box.style.cssText = 'position:fixed;bottom:24px;' + (ar ? 'left' : 'right') + ':24px;max-width:340px;background:#fff;color:#081510;border:1px solid #DDE5E0;border-radius:16px;padding:16px;z-index:9998;box-shadow:0 20px 50px rgba(8,21,16,.25);font-size:14px;line-height:1.7';
    box.innerHTML = '<div style="font-size:12px;color:#5C6862">' + (i + 1) + ' / ' + n + '</div><div style="font-weight:700;margin:2px 0 6px"></div><div class="d"></div>'
      + '<div style="display:flex;gap:8px;margin-top:12px;justify-content:flex-end"><button type="button" data-x style="padding:6px 10px;border-radius:10px;border:1px solid #DDE5E0;background:#fff">' + (ar ? 'إنهاء' : 'End') + '</button>'
      + (s.p === 'register' ? '<a href="/demo/go-register" data-demo-cta style="padding:6px 12px;border-radius:10px;background:#078248;color:#fff;text-decoration:none">' + (ar ? 'ابدأ باستخدام ungiz.com' : 'Get Started') + '</a>'
        : '<button type="button" data-n style="padding:6px 12px;border-radius:10px;background:#078248;color:#fff;border:0">' + (ar ? 'التالي' : 'Next') + '</button>') + '</div>';
    box.children[1].textContent = s.t; box.children[2].textContent = s.d;
    document.body.appendChild(box);
    box.querySelector('[data-x]').onclick = function () { save(null); box.remove(); };
    var nx = box.querySelector('[data-n]'); if (nx) { nx.onclick = function () { go(i + 1); }; nx.focus(); }
    if (s.p === 'register') save(null);
  }
  var cur = st(); if (cur) go(cur.i);
})();
