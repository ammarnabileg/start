/* المجلد المشترك: عارض بأسهم، وفيديو يُحمّل عند ظهوره، وتحديد ملفات لتحميلها معًا. بلا سكربت تبقى الروابط العادية تعمل */
(function () {
  var C = JSON.parse(document.getElementById('sh-j').textContent), $ = function (i) { return document.getElementById(i); }, all = function (s) { return [].slice.call(document.querySelectorAll(s)); };
  function dur(s) { s = Math.round(s); return Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2); }
  function start(v) { if (v.src) return; v.preload = 'metadata'; v.src = v.dataset.src; v.addEventListener('loadedmetadata', function () { var d = v.parentNode.querySelector('.sh-dur'); if (isFinite(v.duration)) { d.textContent = dur(v.duration); d.hidden = false; } }); }
  var vs = all('video[data-src]'); if ('IntersectionObserver' in window) { var io = new IntersectionObserver(function (l) { l.forEach(function (x) { if (x.isIntersecting) { start(x.target); io.unobserve(x.target); } }); }, { rootMargin: '150px' }); vs.forEach(function (v) { io.observe(v); }); } else vs.forEach(start);

  var L = all('a[data-v]'), D = $('sh-dlg'), at = 0, back;
  function show(i) {
    at = i; var a = L[i], m = $('sh-m'), x = document.createElement(a.dataset.v === 'video' ? 'video' : 'img'); m.textContent = ''; x.onerror = function () { m.textContent = C.err; };
    if (a.dataset.v === 'video') { x.controls = true; x.autoplay = true; x.playsInline = true; } else x.alt = a.dataset.n; x.src = a.href; m.appendChild(x);
    $('sh-t').textContent = a.dataset.n; $('sh-c').textContent = (i + 1) + ' / ' + L.length; $('sh-d').hidden = !a.dataset.dl; if (a.dataset.dl) $('sh-d').href = a.dataset.dl;
    D.querySelector('.sh-p').hidden = i === 0; D.querySelector('.sh-n').hidden = i === L.length - 1;
  }
  if (D.showModal) {
    L.forEach(function (a, i) { a.addEventListener('click', function (e) { if (e.ctrlKey || e.metaKey || e.shiftKey || e.button) return; e.preventDefault(); back = a; D.showModal(); show(i); $('sh-cl').focus(); }); });
    var go = function (n) { if (L[at + n]) show(at + n); }, rtl = document.documentElement.dir === 'rtl', tx = null;
    D.querySelector('.sh-p').onclick = function () { go(-1); }; D.querySelector('.sh-n').onclick = function () { go(1); }; $('sh-cl').onclick = function () { D.close(); };
    D.addEventListener('keydown', function (e) { if (e.target.tagName === 'VIDEO') return; if (e.key === 'ArrowRight') go(rtl ? -1 : 1); if (e.key === 'ArrowLeft') go(rtl ? 1 : -1); });
    D.addEventListener('touchstart', function (e) { tx = e.touches.length === 1 && e.target.tagName !== 'VIDEO' ? e.touches[0].clientX : null; }, { passive: true });
    D.addEventListener('touchend', function (e) { if (tx === null) return; var d = e.changedTouches[0].clientX - tx; if (Math.abs(d) > 60) go((d < 0) === rtl ? -1 : 1); });
    D.addEventListener('close', function () { $('sh-m').textContent = ''; if (back) back.focus(); });
  }

  var B = $('sh-bar'); if (!B) return;
  function sel() { return all('.sh-ck input:checked'); }
  function paint() { var s = sel(); B.hidden = !s.length; $('sh-n').textContent = C.n.replace('{n}', s.length); $('sh-go').disabled = false; }
  document.addEventListener('change', function (e) { if (e.target.closest('.sh-ck')) paint(); });
  $('sh-all').onclick = function () { all('.sh-ck input').forEach(function (i) { i.checked = true; }); paint(); }; $('sh-x').onclick = function () { all('.sh-ck input').forEach(function (i) { i.checked = false; }); paint(); };
  $('sh-go').onclick = function () { var s = sel(), z = s.reduce(function (n, i) { return n + (+i.dataset.s); }, 0); if (z > +B.dataset.max) { $('sh-n').textContent = C.big; return; } location.href = B.dataset.u + '&ids=' + s.map(function (i) { return i.value; }).join(','); };
  paint();
})();
