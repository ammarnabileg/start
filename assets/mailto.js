/* كل رابط بريد في المنصة: يفتح رسالة جديدة في صفحة البريد عندنا. وإن لم يوجد بريد مربوط تظهر طرق أخرى */
(function () {
  var S = document.currentScript, C = JSON.parse(S.dataset.c), L = C.l, dl = null;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); }
  function read(h) {
    var x = h.slice(7).split('?'), q = new URLSearchParams((x[1] || '').replace(/\+/g, '%2B')), to = x[0]; try { to = decodeURIComponent(to); } catch (e) {}
    return { to: to.trim(), subject: q.get('subject') || '', body: q.get('body') || '' };
  }
  function ask(m, href) {
    if (!dl) { dl = document.createElement('dialog'); dl.className = 'mi-dlg mlt'; dl.setAttribute('aria-labelledby', 'mlt-t'); document.body.appendChild(dl);
      dl.addEventListener('click', function (e) { if (e.target === dl || e.target.closest('[data-x],a')) dl.close(); }); }
    var p = '&su=' + encodeURIComponent(m.subject) + '&body=' + encodeURIComponent(m.body), to = encodeURIComponent(m.to);
    function a(u, t, s, k) { return '<a class="mlt-i' + (k ? ' mlt-1' : '') + '" href="' + esc(u) + '"' + (/^https:/.test(u) ? ' target="_blank" rel="noopener noreferrer"' : '') + (/^mailto:/.test(u) ? ' data-native' : '') + '><b>' + esc(t) + '</b>' + (s ? '<small>' + esc(s) + '</small>' : '') + '</a>'; }
    dl.innerHTML = '<header><h2 id="mlt-t">' + esc(L.t) + '<small><bdi dir="ltr">' + esc(m.to) + '</bdi></small></h2><button type="button" class="mlt-x" data-x aria-label="' + esc(L.x) + '">×</button></header><div class="mlt-b">'
      + (C.acc ? a(C.acc, L.link, L.linkS, 1) : '') + a('https://outlook.office.com/mail/deeplink/compose?to=' + to + p.replace('&su=', '&subject='), L.ol, '') + a('https://mail.google.com/mail/?view=cm&fs=1&to=' + to + p, L.gm, '') + a(href, L.app, L.appS)
      + '<button type="button" class="mlt-i" data-cp><b>' + esc(L.cp) + '</b></button></div>';
    dl.querySelector('[data-cp]').onclick = function () { var b = this.firstChild; (navigator.clipboard ? navigator.clipboard.writeText(m.to) : Promise.reject()).then(function () { b.textContent = L.ok; }, function () { b.textContent = L.no; }); };
    dl.showModal();
  }
  // في مرحلة الالتقاط: بعض البطاقات توقف وصول الضغطة، ولا نوقف نحن تسجيل التواصل في صفحة العملاء
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href^="mailto:" i]'); if (!a || e.button || a.isContentEditable || a.hasAttribute('data-native') || e.target.closest('[data-copy]')) return;
    var h = a.getAttribute('href'), m = read(h); if (!m.to) return; e.preventDefault();
    if (C.on) window.open(C.on + '#new=' + encodeURIComponent(JSON.stringify(m)), '_blank', 'noopener'); else ask(m, h);
  }, true);
})();
