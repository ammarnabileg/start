/* إعداد رابط عرض السعر ومتابعته */
(function () {
  var W = document.getElementById('ql'); if (!W) return; var T = JSON.parse(document.getElementById('ql-j').textContent), F = document.getElementById('ql-f'), P = document.getElementById('ql-t'), dirty = false;
  function post(d) { return fetch(W.dataset.u, { method: 'POST', body: d, headers: { Accept: 'application/json', 'X-CSRF-Token': T.csrf, 'X-WS-ID': T.ws } }).then(function (r) { return r.json(); }).catch(function () { return { ok: false, error: T.err }; }); }
  function say(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
  var c = W.querySelector('[data-copy]'); if (c) c.onclick = function () { var i = document.getElementById('ql-url'); i.select(); var ok = function () { say(T.cp); }; if (navigator.clipboard) navigator.clipboard.writeText(i.value).then(ok, function () { document.execCommand('copy'); ok(); }); else { document.execCommand('copy'); ok(); } };
  var o = W.querySelector('[data-off]'); if (o) o.onclick = function () { (window.fxAsk ? fxAsk(T.off, { danger: true, ok: T.okOff }) : Promise.resolve(confirm(T.off))).then(function (y) { if (!y) return; o.disabled = true; var d = new FormData(); d.append('action', 'revoke'); post(d).then(function (j) { if (j.ok) { dirty = false; location.reload(); } else { o.disabled = false; say(j.error || T.err, 'error'); } }); }); };
  if (F) {
    F.addEventListener('input', function () { dirty = true; });
    F.querySelectorAll('[data-list]').forEach(function (L) { var a = L.querySelector('[data-add]'), tp = L.querySelector('template'); function lim() { a.hidden = L.querySelectorAll('.ql-p').length >= +L.dataset.max; } a.onclick = function () { L.insertBefore(tp.content.cloneNode(true), tp); lim(); var x = L.querySelectorAll('.ql-p'); x[x.length - 1].querySelector('input').focus(); }; L.addEventListener('click', function (e) { var b = e.target.closest('[data-rm]'); if (b) { b.closest('.ql-p').remove(); dirty = true; lim(); a.focus(); } }); lim(); });
    F.onsubmit = function (e) { e.preventDefault(); e.stopPropagation(); var b = F.querySelector('.btn-primary'), x = F.querySelector('.mi-er'); if (b.disabled) return; b.disabled = true; x.hidden = true; var d = new FormData(F); d.append('action', 'save'); post(d).then(function (j) { if (j.ok) { dirty = false; scrollTo(0, 0); location.reload(); return; } b.disabled = false; x.textContent = j.error || T.err; x.hidden = false; x.scrollIntoView({ block: 'center' }); }); };
    addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  }
  if (P) { var busy = false, was = P.innerHTML; setInterval(function () { if (document.hidden || busy) return; busy = true; fetch(W.dataset.u + '&ajax=1', { headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) { if (j.ok && j.h !== was) { was = j.h; P.innerHTML = j.h; } }).catch(function () {}).then(function () { busy = false; }); }, 10000); }
})();
