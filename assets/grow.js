/* الأداة المجانية: حالة الانتظار، ونسخ النصوص، ومسؤولو الشركات، والقسم الظاهر في القائمة */
(function () {
  var D = document, H = D.documentElement, dk = false, $ = function (s, r) { return [].slice.call((r || D).querySelectorAll(s)); };
  addEventListener('beforeprint', function () { if ((dk = H.classList.contains('dark'))) H.classList.remove('dark'); $('.gw-body details').forEach(function (d) { d.open = true; }); }); addEventListener('afterprint', function () { if (dk) H.classList.add('dark'); });
  $('[data-gf]').forEach(function (f) {
    var file = f.querySelector('input[type=file]'), b = f.querySelector('button'), w = f.querySelector('.gw-wait');
    file.addEventListener('change', function () { var x = file.files[0] && file.files[0].size > file.dataset.max * 1048576; file.setCustomValidity(x ? file.dataset.msg : ''); if (x) file.reportValidity(); });
    f.addEventListener('submit', function () { b.disabled = true; w.hidden = false; w.scrollIntoView({ block: 'nearest' }); });
    addEventListener('pageshow', function (e) { if (e.persisted) { b.disabled = false; w.hidden = true; } });
  });
  D.addEventListener('click', function (e) {
    var c = e.target.closest('[data-cp]'), t;
    if (c) { t = D.getElementById(c.dataset.cp).innerText; var s = c.querySelector('span'), o = c.dataset.t || (c.dataset.t = s.textContent), done = function () { s.textContent = c.dataset.ok; clearTimeout(c._t); c._t = setTimeout(function () { s.textContent = o; }, 1800); };
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(t).then(done, function () { getSelection().selectAllChildren(D.getElementById(c.dataset.cp)); }); else getSelection().selectAllChildren(D.getElementById(c.dataset.cp)); return; }
    if (e.target.closest('[data-print]')) return window.print();
    var a = e.target.closest('[data-again]'); if (a) { var n = D.getElementById('gw-new'); n.hidden = !n.hidden; a.setAttribute('aria-expanded', !n.hidden); if (!n.hidden) n.querySelector('input[name=u]').focus(); }
  });
  var nv = D.querySelector('.gw-nav');
  if (nv && window.IntersectionObserver) { var io = new IntersectionObserver(function (l) { l.forEach(function (x) { if (!x.isIntersecting) return; $('a', nv).forEach(function (a) { var on = a.hash === '#' + x.target.id; if (on) { a.setAttribute('aria-current', 'true'); if (nv.scrollWidth > nv.clientWidth) nv.scrollBy({ left: a.getBoundingClientRect().left - nv.getBoundingClientRect().left - (nv.clientWidth - a.offsetWidth) / 2 }); } else a.removeAttribute('aria-current'); }); }); }, { rootMargin: '-25% 0px -65% 0px' }); $('.gw-body>section').forEach(function (s) { io.observe(s); }); }
  var rc = D.querySelector('.gw-rc'); if (rc && window.IntersectionObserver) new IntersectionObserver(function (l) { D.querySelector('.gw-top').classList.toggle('on', !l[0].isIntersecting); }).observe(rc);
  var c = D.getElementById('gr-c'); if (!c || !window.fetch) return;
  c.addEventListener('click', function (ev) {
    var b = ev.target.closest('button[name=co]'); if (!b) return; ev.preventDefault();
    var box = D.getElementById('gr-p' + b.value), open = box.hidden; box.hidden = !open; b.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (!open || box.dataset.ok || box.dataset.busy) return; box.dataset.busy = 1; box.textContent = c.dataset.wait;
    var d = new FormData(c); d.append('co', b.value); d.append('ajax', '1');
    fetch(c.action, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.text().then(function (h) { box.innerHTML = h; if (r.ok) box.dataset.ok = 1; }); }).catch(function () { box.textContent = c.dataset.err; }).then(function () { delete box.dataset.busy; });
  });
})();
