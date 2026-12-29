/* بطاقة عمل لشخص مسجّل: سؤال واحد مشترك بين صفحة العملاء وصفحة المصادر. الخادم يرسل النصوص والخيارات */
(function () {
  function el(t, c, x) { var n = document.createElement(t); if (c) n.className = c; if (x != null) n.textContent = x; return n; }
  function ask(j) {
    return new Promise(function (done) {
      var d = el('dialog', 'card-ask p-0 rounded-2xl border border-ink-200 bg-white shadow-2xl backdrop:bg-ink-900/40'), b = el('div', 'p-5 space-y-3'), h = el('h2', 'font-semibold text-ink-900', j.h), out = null; h.id = 'card-ask-h'; d.setAttribute('aria-labelledby', h.id);
      b.appendChild(h); b.appendChild(el('p', 'text-sm text-ink-600', j.p));
      (j.rows || []).forEach(function (r) { var p = el('div', 'rounded-xl border border-ink-200 p-3 text-sm'); p.appendChild(el('span', 'text-xs text-ink-500 block', r[0])); [['span', r[1]], ['b', r[2]]].forEach(function (x) { var n = el(x[0], 'block break-words'); n.appendChild(el('bdi', '', x[1])); p.appendChild(n); }); b.appendChild(p); });
      (j.use || []).forEach(function (u) { var l = el('label', 'flex items-start gap-3 rounded-xl border border-ink-200 p-3 text-sm cursor-pointer'), c = el('input', 'mt-1'); c.type = 'checkbox'; c.value = u.k; l.appendChild(c); var s = el('span', 'min-w-0 flex-1'); s.appendChild(el('b', 'block', u.l));
        [[j.was, u.a], [j.now, u.b]].forEach(function (x) { var p = el('span', 'block break-words text-ink-600'); p.appendChild(document.createTextNode(x[0] + ': ')); p.appendChild(el('bdi', 'text-ink-900', x[1])); s.appendChild(p); }); l.appendChild(s); b.appendChild(l); });
      if (j.n) b.appendChild(el('p', 'text-xs text-ink-500', j.n));
      var f = el('div', 'flex flex-wrap gap-2 justify-end'), no = el('button', 'btn-ghost', j.no); no.type = 'button'; no.onclick = function () { d.close(); }; f.appendChild(no);
      j.acts.slice().reverse().forEach(function (a) { var x = el('button', (a.m ? 'btn-primary' : 'btn-ghost') + ' max-w-full truncate', a.l); x.type = 'button'; x.onclick = function () { out = Object.assign({}, a.d); if (j.use) out.use = [].filter.call(d.querySelectorAll('input:checked'), Boolean).map(function (c) { return c.value; }).join(','); d.close(); }; f.appendChild(x); });
      b.appendChild(f); d.appendChild(b); d.addEventListener('close', function () { d.remove(); done(out); }); document.body.appendChild(d); d.showModal();
    });
  }
  /** يرسل، ويسأل إن طلب الخادم، ويعيد الإرسال بالاختيار. الإلغاء يعيد {cancel: true} ويبقى المكتوب */
  window.cardAsk = function (post, data) {
    return post(data).then(function (j) { if (!j.ask) return j;
      return ask(j).then(function (x) { if (!x) return { ok: false, cancel: true };
        if (data instanceof FormData) Object.keys(x).forEach(function (k) { data.set(k, x[k]); }); else data = Object.assign({}, data, x);
        return window.cardAsk(post, data); }); });
  };
})();
