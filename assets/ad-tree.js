/* قائمة الحملات: زر بجانب كل حملة يفتح هيكلها (المجموعات ثم الإعلانات)، في الجدول وفي البطاقات */
(function () {
  var X = window.ADTREE; if (!X) return; var T = X.T, cache = {}, open = {};
  var esc = function (t) { return String(t == null ? '' : t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  var rows = [].slice.call(document.querySelectorAll('tr.ads-row')); if (!rows.length) return;
  var key = function (r) { return r.dataset.pf + '|' + r.dataset.id; };
  var btn = function (k, cls, txt) { return '<button type="button" class="adt-b ' + cls + '" data-adt="' + esc(k) + '" aria-expanded="' + !!open[k] + '" title="' + esc(T.show) + '"' + (txt ? '' : ' aria-label="' + esc(T.show) + '"') + '><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>' + (txt ? '<span>' + esc(T.show) + '</span>' : '') + '</button>'; };

  function fill(box, r) {
    var k = key(r); if (cache[k]) { box.innerHTML = cache[k]; return; }
    box.innerHTML = '<p class="adt-none" role="status"><i class="adt-spin"></i>' + esc(T.load) + '</p>';
    var f = new FormData(); f.append('_csrf', X.csrf); f.append('ajax', '1'); f.append('action', 'tree'); f.append('detail', r.dataset.detail || '');
    fetch(X.api + '&id=' + encodeURIComponent(r.dataset.id) + '&pf=' + encodeURIComponent(r.dataset.pf) + '&r=' + encodeURIComponent(X.range), { method: 'POST', body: f, headers: { 'X-Requested-With': 'fetch' } })
      .then(function (x) { return x.json(); }).then(function (j) { if (!j.ok) throw j.msg || T.err; cache[k] = j.html; box.innerHTML = j.html; })
      .catch(function (m) { box.innerHTML = '<p class="adt-none" role="alert">' + esc(typeof m === 'string' ? m : T.err) + ' <button type="button" class="link" data-adt-re="' + esc(k) + '">' + esc(T.retry) + '</button></p>'; });
  }
  function mark(k) { document.querySelectorAll('[data-adt]').forEach(function (b) { if (b.dataset.adt === k) b.setAttribute('aria-expanded', !!open[k]); }); }
  function rowBox(r) { var n = r.nextElementSibling; return n && n.classList.contains('adt-row') ? n : null; }
  function width() { document.querySelectorAll('.adt-row').forEach(function (x) { x.querySelector('.adt').style.setProperty('--adt-w', x.closest('table').parentNode.clientWidth + 'px'); }); }
  addEventListener('resize', width);
  function draw(r) { // صف تحت الحملة في الجدول
    var o = rowBox(r), k = key(r); if (!open[k]) { if (o) o.remove(); return; } if (o) return;
    var tr = document.createElement('tr'); tr.className = 'adt-row'; tr.innerHTML = '<td colspan="' + r.children.length + '"><div class="adt"></div></td>'; r.after(tr); width(); fill(tr.querySelector('.adt'), r);
  }
  function cards() { // البطاقات تُرسم من جديد عند كل اختيار، فنعيد الزر والهيكل المفتوح إليها
    document.querySelectorAll('#ads-cards .ads-card').forEach(function (c) {
      var r = window.ADS2 && ADS2.D[+c.dataset.i] && ADS2.D[+c.dataset.i].r; if (!r) return; var k = key(r);
      if (!c.querySelector('[data-adt]')) c.insertAdjacentHTML('beforeend', btn(k, 'wide', 1));
      var o = c.querySelector('.adt'); if (!open[k]) { if (o) o.remove(); } else if (!o) { o = document.createElement('div'); o.className = 'adt in-card'; c.appendChild(o); fill(o, r); }
      c.classList.toggle('adt-open', !!open[k]);
    });
  }
  rows.forEach(function (r) { var td = r.children[1], a = td && td.querySelector('a'); if (a) a.insertAdjacentHTML('beforebegin', btn(key(r), '')); });
  var host = document.getElementById('ads-cards'); if (host) { new MutationObserver(cards).observe(host, { childList: true }); cards(); }

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-adt]'), re = e.target.closest('[data-adt-re]'), k = b ? b.dataset.adt : re ? re.dataset.adtRe : '';
    if (!k) { if (e.target.closest('.adt')) e.stopPropagation(); return; } // النقر داخل الهيكل لا يفتح نافذة الحملة
    e.preventDefault(); e.stopPropagation(); var r = rows.filter(function (x) { return key(x) === k; })[0]; if (!r) return;
    if (re) { fill(re.closest('.adt'), r); return; }
    if (open[k]) delete open[k]; else open[k] = 1; mark(k); if (b.closest('.ads-card')) cards(); draw(r);
  }, true);
  // التجميع يعيد ترتيب الصفوف: يلحق كل هيكل مفتوح بحملته
  document.addEventListener('change', function (e) { if (e.target.id === 'ads-grp') rows.forEach(function (r) { document.querySelectorAll('.adt-row').forEach(function (x) { x.remove(); }); setTimeout(function () { draw(r); }, 0); }); });
  document.addEventListener('error', function (e) { if (e.target.tagName === 'IMG' && e.target.closest('.adt-th')) e.target.remove(); }, true);
})();
