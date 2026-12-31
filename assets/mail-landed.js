/* بعد «أُرسلت»: نتأكد من نسخة الرسالة في «المرسلة»، ونقول في أي بريد حُفظت، وننبه إن رجعت أو لم تظهر */
(function () {
  var W = document.getElementById('mi'), T = document.getElementById('ml-w'); if (!W || !T) return; T = JSON.parse(T.textContent);
  var say = function (m, k) { if (window.fxToast) fxToast(m, k || 'success'); }, put = function (s, a) { return s.replace(/%(\d)\$s/g, function (_, i) { return a[i - 1]; }); };
  // تنبيه الفشل يبقى حتى يغلقه المستخدم: قد يصل وهو ينظر إلى شيء آخر
  function warn(m) {
    var d = document.createElement('div'), x = document.createElement('button'), s = document.createElement('span'); d.className = 'ml-wn'; d.setAttribute('role', 'alert'); s.textContent = m; x.type = 'button'; x.className = 'btn-ghost'; x.textContent = T.x; x.onclick = function () { d.remove(); }; d.appendChild(s); d.appendChild(x); W.parentNode.insertBefore(d, W);
  }
  // x: k البريد، su العنوان، to أول مستلم، t وقت الخادم قبل الإرسال
  window.mailLanded = function (x) {
    say(put(T.go, [x.em]));
    if (!x.to || !x.t) return; var seen = false, any = false, at = [4, 15, 45, 120], i = 0, body = function () { var f = new FormData(), d = { action: 'landed', box: x.k, su: x.su || '', to: x.to, t: x.t }; for (var k in d) f.append(k, d[k]); return f; };
    (function next() {
      if (i >= at.length) return; var wait = at[i] - (i ? at[i - 1] : 0); i++;
      setTimeout(function () {
        var last = i >= at.length, unk = function () { if (last && !seen && !any) warn(put(T.unk, [x.em])); };
        fetch(W.dataset.u, { method: 'POST', body: body(), headers: { Accept: 'application/json', 'X-CSRF-Token': (document.querySelector('meta[name=csrf-token]') || {}).content || '' } }).then(function (r) { return r.json(); }).then(function (j) {
          if (j.st === 'ndr') return warn(put(T.ndr, [x.to]));
          if (j.st === 'none') any = true;
          if (j.st === 'ok' && !seen) { seen = true; say(put(T.ok, [j.at])); }
          if (last && !seen && any) return warn(put(T.none, [x.to, j.at || x.em]));
          unk(); next();
        }).catch(function () { unk(); next(); });
      }, wait * 1000);
    })();
  };
})();
