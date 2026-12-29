/* بنود وأسعار من مرفق عرض */
(function () {
  var M = window.MI, T = M && M.T, X = T && T.itx; if (!X) return;
  var D = M.D, e = M.e, ic = M.ic, RX = /\.(pdf|xlsx|docx|csv)$/i;
  function num(v) { return v === null ? '–' : Number(v).toLocaleString('en-US', { maximumFractionDigits: 3 }); }
  function show(id, f) {
    document.querySelectorAll('[popover]').forEach(function (p) { if (p.matches(':popover-open')) p.hidePopover(); });
    var z = M.dlg(X.h, '<p class="mi-mu" dir="auto"></p><div class="ix"></div>'), TM = z[0], O = z[1].querySelector('.ix'); z[1].querySelector('.mi-mu').textContent = f.n; TM.classList.add('ix-w'); TM.addEventListener('close', function () { TM.classList.remove('ix-w'); }, { once: true });
    function run(ai) { O.innerHTML = '<p class="mi-mu" role="status">' + e(ai ? X.wa : X.wr) + '</p><div class="mi-sk"></div><div class="mi-sk"></div>'; M.post({ action: 'items', id: id, aid: f.i, ai: ai ? 1 : 0 }).then(function (j) { if (!O.isConnected) return; if (!j.ok) return M.fail(O, j.error || T.err, function () { run(ai); }); paint(j.r); }); }
    function paint(r) {
      var bad = r.items.filter(function (x) { return !x.ok; }).length, aib = r.can && !r.ai ? '<div class="ix-a"><p class="mi-mu">' + e(X.an) + '</p><button type="button" class="btn-ghost" data-ai1>' + ic('spark', 'w-[18px] h-[18px]') + '<span>' + e(X.ab) + '</span></button></div>' : '';
      if (!r.items.length) { O.innerHTML = '<div class="ds-state"><div class="ds-state-text">' + e(r.ai ? X.n1 : X.n0) + '</div></div>' + aib; }
      else {
        O.innerHTML = '<p class="iv-s" data-s="' + (r.match && !bad ? 'a' : 'n') + '" role="status">' + e(r.match ? X.ok : X.no) + '</p>' + (bad ? '<p class="mi-mu">' + e(X.bad.replace('%s', bad)) + '</p>' : '') + (r.cut ? '<p class="mi-mu">' + e(X.cut) + '</p>' : '') + '<div class="ix-t" tabindex="0" role="region" aria-label="' + e(X.h) + '"><table><thead><tr><th>' + e(X.d) + '</th><th>' + e(X.q) + '</th><th>' + e(X.p) + '</th><th>' + e(X.t) + '</th></tr></thead><tbody>' + r.items.map(function (x) { return '<tr' + (x.ok ? '' : ' data-bad') + '><td dir="auto">' + e(x.d) + (x.ok ? '' : '<small>' + e(X.chk) + '</small>') + '</td><td dir="ltr">' + num(x.q) + '</td><td dir="ltr">' + num(x.p) + '</td><td dir="ltr">' + num(x.t) + '</td></tr>'; }).join('') + '</tbody><tfoot><tr><th colspan="3">' + e(X.s) + '</th><td dir="ltr">' + num(r.sum) + (r.cur ? ' ' + e(r.cur) : '') + '</td></tr></tfoot></table></div>' + (r.total !== null ? '<p class="mi-mu">' + e(X.tt) + ' <bdi dir="ltr">' + num(r.total) + (r.cur ? ' ' + e(r.cur) : '') + '</bdi></p>' : '') + (r.ai ? '<p class="mi-mu">' + e(r.by ? X.by : X.by0) + '</p>' : '') + '<p class="mi-ln"><button type="button" class="btn-primary" data-cp>' + e(X.cp) + '</button><button type="button" class="btn-ghost" data-cs>' + e(X.cs) + '</button></p>' + aib;
        O.querySelector('[data-cp]').onclick = function () { navigator.clipboard.writeText(rows(r, '\t')).then(function () { M.say(X.cd); }, function () { M.say(T.err, 'error'); }); };
        O.querySelector('[data-cs]').onclick = function () { M.down(URL.createObjectURL(new Blob(['\ufeff' + rows(r, ',')], { type: 'text/csv;charset=utf-8' })), 'items.csv'); };
      }
      var b = O.querySelector('[data-ai1]'); if (b) b.onclick = function () { run(true); };
    }
    run(false);
  }
  function rows(r, s) { function c(v) { v = v === null ? '' : String(v).replace(/[\t\r\n]+/g, ' '); if (/^[=+\-@]/.test(v)) v = "'" + v; return s === ',' ? '"' + v.replace(/"/g, '""') + '"' : v; } return [[X.d, X.q, X.p, X.t]].concat(r.items.map(function (x) { return [x.d, x.q, x.p, x.t]; })).map(function (l) { return l.map(c).join(s); }).join('\r\n'); }
  var op0 = M.opened; M.opened = function (m, id, ro) {
    if (op0) op0(m, id, ro); var li = D.querySelectorAll('.mr-at ul > li'); m.at.forEach(function (f, i) { if (!f.i || !RX.test(f.n) || !li[i]) return; var b = document.createElement('button'); b.type = 'button'; b.className = 'mr-b'; b.title = X.h; b.setAttribute('aria-label', X.h + ': ' + f.n); b.innerHTML = ic('coins', 'w-[18px] h-[18px]'); b.onclick = function () { show(id, f); }; li[i].appendChild(b); });
  };
})();
