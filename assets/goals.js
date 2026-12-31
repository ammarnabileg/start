/* صفحة الأهداف: تصفية البطاقات، ورسم الشهور، وجلب أرقام المنصات بعد ظهور الصفحة */
(function () {
  var pick = '', metric = '', $ = function (s) { return document.querySelector(s); };
  function filter() {
    var n = 0, cards = document.querySelectorAll('.glx-card[data-b]');
    cards.forEach(function (c) { c.hidden = !!pick && c.dataset.b !== pick; if (!c.hidden) n++; });
    document.querySelectorAll('.gl-f').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.f === pick)); });
    var no = $('#gl-none'); if (no) no.hidden = n > 0 || !cards.length;
  }
  function chart() {
    var box = $('.gl-ch'); if (!box) return;
    var all = JSON.parse(box.dataset.ch), sel = box.querySelector('select'); if (metric && all[metric]) sel.value = metric; metric = sel.value;
    var d = all[metric], W = 320, H = 120, p = 8, mx = Math.max.apply(null, d.map(function (r) { return Math.max(r[1], r[2]); })) || 1;
    var x = function (i) { return p + i * (W - 2 * p) / (d.length - 1); }, y = function (v) { return H - p - Math.max(0, v) / mx * (H - 2 * p); };
    var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
    var line = function (j) { return d.map(function (r, i) { return (i ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(r[j]).toFixed(1); }).join(' '); };
    var tip = d.map(function (r) { return r[0] + ': ' + r[3] + ' / ' + r[4]; });
    box.querySelector('figure>div').innerHTML = '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="' + esc(tip.join('، ')) + '"><line class="ax" x1="0" x2="' + W + '" y1="' + (H - p) + '" y2="' + (H - p) + '"/><path class="tg" fill="none" d="' + line(2) + '"/><path class="ac" d="' + line(1) + '"/>' +
      d.map(function (r, i) { return '<circle class="pt" r="4" cx="' + x(i).toFixed(1) + '" cy="' + y(r[1]).toFixed(1) + '"><title>' + esc(tip[i]) + '</title></circle>'; }).join('') + '</svg><p><span>' + esc(d[0][0]) + '</span><span>' + esc(d[d.length - 1][0]) + '</span></p>';
  }
  function load() {
    var w = $('#gl-wait'); if (!w) return;
    var txt = w.querySelector('span'), btn = w.querySelector('button'), first = w.dataset.t || (w.dataset.t = txt.textContent); txt.textContent = first; btn.hidden = true;
    var u = new URL(location.href); u.hash = ''; u.searchParams.set('full', '1');
    fetch(u, { credentials: 'same-origin' }).then(function (r) { if (!r.ok || r.redirected) throw 0; return r.text(); }).then(function (h) {
      var n = new DOMParser().parseFromString(h, 'text/html'), got = n.querySelector('.glx'); if (!got || n.querySelector('#gl-wait')) throw 0;
      // النموذج لا يُمس: ما كُتب فيه أثناء التحميل يبقى
      document.querySelectorAll('.glx-card[data-k]').forEach(function (c) { var o = got.querySelector('.glx-card[data-k="' + c.dataset.k + '"]'); if (o) c.replaceWith(o); });
      ['#gl-kpis', '#gl-hist'].forEach(function (s) { var a = $(s), b = got.querySelector(s); if (a && b) a.replaceWith(b); });
      w.remove(); filter(); chart(); if (window.MO) MO.goals();
    }).catch(function () { txt.textContent = w.dataset.err; btn.hidden = false; btn.onclick = load; });
  }
  document.addEventListener('click', function (e) { var b = e.target.closest('.gl-f'); if (!b) return; pick = pick === b.dataset.f ? '' : b.dataset.f; filter(); });
  document.addEventListener('change', function (e) { if (e.target.id === 'gl-chs') { metric = e.target.value; chart(); } });
  chart(); load();
})();
