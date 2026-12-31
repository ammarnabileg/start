/* بعد «أُرسلت»: نتأكد من نسخة الرسالة في «المرسلة»، ونقول في أي بريد حُفظت، وننبه إن رجعت أو لم تظهر */
(function () {
  var W = document.getElementById('mi'), T = document.getElementById('ml-w'); if (!W || !T) return; T = JSON.parse(T.textContent);
  var say = function (m, k) { if (window.fxToast) fxToast(m, k || 'success'); }, put = function (s, a) { return s.replace(/%(\d)\$s/g, function (_, i) { return a[i - 1]; }); };
  // x: k البريد، su العنوان، to أول مستلم، t وقت الخادم قبل الإرسال
  window.mailLanded = function (x) {
    say(put(T.go, [x.em]));
    if (!x.to || !x.t) return; var seen = false, any = false, at = [4, 15, 45, 120], i = 0, u = W.dataset.u + (W.dataset.u.indexOf('?') < 0 ? '?' : '&') + new URLSearchParams({ ajax: 'landed', box: x.k, su: x.su || '', to: x.to, t: x.t });
    (function next() {
      if (i >= at.length) return; var wait = at[i] - (i ? at[i - 1] : 0); i++;
      setTimeout(function () {
        var last = i >= at.length, unk = function () { if (last && !seen && !any) say(put(T.unk, [x.em]), 'error'); };
        fetch(u, { headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) {
          if (j.st === 'ndr') return say(put(T.ndr, [x.to]), 'error');
          if (j.st === 'none') any = true;
          if (j.st === 'ok' && !seen) { seen = true; say(put(T.ok, [j.at])); }
          if (last && !seen && any) return say(put(T.none, [x.to, j.at || x.em]), 'error');
          unk(); next();
        }).catch(function () { unk(); next(); });
      }, wait * 1000);
    })();
  };
})();
