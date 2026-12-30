/* القائمة الجانبية: طي الأقسام، وتثبيت أي صفحة أو قسم في أعلاها، وترتيب المثبّت. يُحفظ لكل مستخدم */
(function () {
  var N = document.getElementById('nv'), P = document.getElementById('nv-p'), M = document.getElementById('nv-m'), say = document.getElementById('nv-say'); if (!N || !P || !M) return;
  var T = JSON.parse(N.dataset.t), q = Promise.resolve(), tm = 0, dirty = false;
  function all(s, r) { return [].slice.call((r || N).querySelectorAll(s)); }
  function kids(r) { return [].slice.call(r.children).filter(function (x) { return x.classList.contains('nv'); }); }
  function state() { return { c: all('.nv-s').filter(function (s) { return !s.querySelector('details').open; }).map(function (s) { return s.dataset.nv; }), p: kids(P).map(function (x) { return x.dataset.nv; }) }; }
  function send() {
    clearTimeout(tm); if (!dirty) return; dirty = false; var f = new FormData(); f.append('v', JSON.stringify(state()));
    // بالترتيب: لا يسبق حفظ قديم حفظًا أحدث
    q = q.then(function () { return fetch(N.dataset.u, { method: 'POST', body: f, keepalive: true, credentials: 'same-origin', headers: { 'X-CSRF-Token': (document.querySelector('meta[name=csrf-token]') || {}).content || '', 'X-Requested-With': 'fetch', Accept: 'application/json' } }).then(function (r) { if (!r.ok || r.redirected) throw 0; }); }).catch(function () { if (window.fxToast) window.fxToast(T.err, 'error'); });
  }
  function save(slow) { dirty = true; clearTimeout(tm); if (slow === 1) tm = setTimeout(send, 350); else send(); } // فورًا، فمن يغادر الصفحة بعد الضغط يجد ترتيبه
  addEventListener('pagehide', send); document.addEventListener('visibilitychange', function () { if (document.hidden) send(); });
  function svg(d) { return '<svg fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="' + d + '"/></svg>'; }
  function name(b, t, l) { t = t.replace('%s', l); b.title = t; b.setAttribute('aria-label', t); }
  function label(x) { var b = x.querySelector(':scope>.nv-t [data-p]'); name(b, x.parentNode === P ? T.un : T.pin, x.dataset.l); }
  all('.nv').forEach(function (x) {
    var t = document.createElement('span'); t.className = 'nv-t'; t.innerHTML = '<button type="button" data-g>' + svg('M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01') + '</button><button type="button" data-p>' + svg('M9 4h6l-1 6 3 3H7l3-3zM12 13v7') + '</button>';
    x.appendChild(t); name(t.firstChild, T.mv, x.dataset.l); label(x);
  });
  // التحميل نفسه يطلق toggle للأقسام المفتوحة، فلا نحفظ إلا بعد ضغطة
  all('.nv-s>details').forEach(function (d) { d.querySelector('summary').addEventListener('click', function () { d.addEventListener('toggle', save, { once: true }); }); });
  function home(x) { // يعود إلى مكانه الأصلي
    var h = x.classList.contains('nv-s') ? M : N.querySelector('.nv-s[data-nv="' + x.dataset.h + '"] .nv-b'); if (!h) return;
    h.insertBefore(x, kids(h).filter(function (y) { return +y.dataset.o > +x.dataset.o; })[0] || null);
  }
  var last = null; /* رسالة تثبيت واحدة تُستبدل بدل أن تتكدّس */
  function pin(x) { var on = x.parentNode !== P; if (on) P.appendChild(x); else home(x); label(x); say.textContent = on ? T.ok : T.no; if (window.fxToast) { if (last) { clearTimeout(last._tm); last.remove(); } last = window.fxToast(on ? T.ok : T.no, 'success'); } save(); var b = x.querySelector(':scope>.nv-t [data-p]'); b.focus({ preventScroll: true }); if (matchMedia('(hover:hover)').matches && !on) b.blur(); }
  N.addEventListener('click', function (e) { var b = e.target.closest('.nv-t button'); if (!b) return; e.preventDefault(); if (b.hasAttribute('data-p')) pin(b.closest('.nv')); });
  N.addEventListener('keydown', function (e) { var b = e.target.closest && e.target.closest('[data-g]'); if (!b || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return; e.preventDefault(); var x = b.closest('.nv'), y = e.key === 'ArrowUp' ? x.previousElementSibling : x.nextElementSibling; if (!y) return; P.insertBefore(x, e.key === 'ArrowUp' ? y : y.nextSibling); b.focus(); save(1); });
  // السحب بالفأرة أو الإصبع
  N.addEventListener('pointerdown', function (e) {
    var b = e.target.closest('[data-g]'); if (!b || e.button) return; e.preventDefault(); var x = b.closest('.nv'), y0 = e.clientY, sc = 0, mv = false; b.focus(); x.classList.add('nv-d'); b.setPointerCapture(e.pointerId);
    function place() { var o = kids(P).filter(function (k) { return k !== x; }), n = null; o.some(function (k) { var r = k.getBoundingClientRect(); if (y0 < r.top + r.height / 2) { n = k; return true; } }); if (x.nextElementSibling !== n) { P.insertBefore(x, n); mv = true; try { b.setPointerCapture(e.pointerId); } catch (z) {} } }
    function move(v) { y0 = v.clientY; var r = N.getBoundingClientRect(); sc = y0 < r.top + 30 ? -8 : y0 > r.bottom - 30 ? 8 : 0; place(); }
    var iv = setInterval(function () { if (sc) { N.scrollTop += sc; place(); } }, 30);
    function up() { clearInterval(iv); x.classList.remove('nv-d'); document.removeEventListener('pointermove', move); document.removeEventListener('pointerup', up); document.removeEventListener('pointercancel', up); if (mv) save(); }
    document.addEventListener('pointermove', move); document.addEventListener('pointerup', up); document.addEventListener('pointercancel', up);
  });
})();
