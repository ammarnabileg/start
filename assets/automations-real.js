/* الردود المقترحة (إرسال أو تجاهل)، وتجربة القاعدة على آخر تعليقات أو رسائل حقيقية */
(function () {
  var S = window.AUS; if (!S) return; var $ = function (i) { return document.getElementById(i); };
  function post(fd) { fd.set('_csrf', S.csrf); return fetch('index.php?p=automations', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }); }
  var box = $('au-sgs');
  if (box) box.addEventListener('click', function (e) {
    var b = e.target.closest('[data-sg]'); if (!b) return; var a = b.closest('.au-sg'), er = a.querySelector('.er'), fd = new FormData(); er.textContent = '';
    fd.set('action', 'sug_' + b.dataset.sg); fd.set('sid', a.dataset.sid); a.querySelectorAll('[data-k]').forEach(function (t) { fd.set(t.dataset.k, t.value); });
    var bs = a.querySelectorAll('button'); bs.forEach(function (x) { x.disabled = true; });
    post(fd).then(function (j) {
      if (!j.ok) { if (!j.gone) { er.textContent = j.error || S.err; bs.forEach(function (x) { x.disabled = false; }); return; } if (window.fxToast) fxToast(j.error, 'error'); }
      else if (b.dataset.sg === 'send' && window.fxToast) fxToast(S.sent);
      a.remove(); var n = box.querySelectorAll('.au-sg').length; $('au-sgn').textContent = n; if (!n) box.remove();
    }).catch(function () { er.textContent = S.err; bs.forEach(function (x) { x.disabled = false; }); });
  });
  var form = $('au-form'), real = $('au-real'), rl = $('au-rl'); if (!form) return;
  function lim() { var h = $('au-hrs'), l = $('au-lim'); if (!l) return; var send = !!form.querySelector('[name=send_mode][value=send]:checked'); l.classList.toggle('hidden', !send); h.classList.toggle('hidden', !form.elements.hours_on.checked); }
  form.addEventListener('change', lim); lim();
  form.addEventListener('input', function () { if (rl) rl.textContent = ''; });
  if (real) real.onclick = function () {
    var fd = new FormData(form); fd.set('action', 'try_real'); fd.set('id', S.id); real.disabled = true; rl.textContent = S.wait;
    post(fd).then(function (j) {
      real.disabled = false; rl.textContent = ''; if (!j.ok) { rl.textContent = j.error || S.err; return; } if (!j.items.length) { rl.textContent = j.part ? S.part : S.none; return; }
      var p = document.createElement('p'); p.className = 'text-xs font-semibold text-ink-900'; p.textContent = S.sum.replace('%a', j.items.filter(function (x) { return x.hit; }).length).replace('%b', j.items.length); rl.appendChild(p); if (j.part) { var q = document.createElement('p'); q.className = 'text-xs text-amber-700'; q.textContent = S.part; rl.appendChild(q); }
      j.items.forEach(function (x) { var d = document.createElement('div'), h = document.createElement('div'), s = document.createElement('span'), t = document.createElement('p'), w = document.createElement('b'); d.className = 'au-rr' + (x.hit ? ' on' : ''); s.textContent = x.hit ? S.hit : S.no; w.textContent = x.who || S.cust; w.dir = 'auto'; h.append(w, s); t.textContent = x.tx; t.dir = 'auto'; d.append(h, t); rl.appendChild(d); });
    }).catch(function () { real.disabled = false; rl.textContent = S.err; });
  };
})();
