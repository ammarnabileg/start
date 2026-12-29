/* قاعدة المعرفة: أسئلة بلا إجابة، تأكيد المراجعة، وفحص التعارض */
(function () {
  var C = window.KBC, K = window.KB, box = document.querySelector('.kbc'); if (!C || !K || !box) return;
  function say(m, ok) { if (window.aiToast) aiToast(m, ok ? 'ok' : ''); else if (window.fxToast) fxToast(m, ok ? 'success' : 'info'); }
  function esc(t) { return String(t == null ? '' : t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function post(o) { var fd = new FormData(); Object.keys(o).forEach(function (k) { fd.append(k, o[k]); });
    return fetch('index.php?p=knowledge', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': (document.querySelector('meta[name=csrf-token]') || {}).content || '' } })
      .then(function (r) { return r.json().catch(function () { return { error: r.status === 419 || r.status === 401 ? K.expired : C.err }; }); })
      .then(function (j) { if (!j || j.error || !j.ok) { say((j && j.error) || C.err); return null; } return j; }).catch(function () { say(C.err); return null; }); }
  function navN(d) { var n = document.querySelector('#kb-nav .kbc-n'); if (n) { var v = Math.max(0, (parseInt(n.textContent, 10) || 0) + d); n.textContent = v || ''; } }
  var norm = function (s) { return String(s).toLowerCase().replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/[^\p{L}\p{N}]+/gu, ' ').trim(); };

  // الأسئلة
  function gone(el) { el.remove(); navN(-1); var n = box.querySelectorAll('.kbc-ask').length, b = box.querySelector('[data-asks-n]'); b.textContent = n; b.hidden = !n; box.querySelector('[data-asks-e]').hidden = !!n; }
  box.addEventListener('click', function (e) {
    var ask = e.target.closest('.kbc-ask');
    if (ask) {
      var f = ask.querySelector('.kbc-f'), a = ask.querySelector('.kbc-a');
      if (e.target.closest('[data-open]')) { f.hidden = false; a.hidden = true; f.querySelector('[data-a]').focus(); }
      else if (e.target.closest('[data-cancel]')) { f.hidden = true; a.hidden = false; a.querySelector('[data-open]').focus(); }
      else if (e.target.closest('[data-skip]')) { var sb = e.target.closest('[data-skip]'); sb.disabled = true; post({ action: 'kb_ask_set', k: ask.dataset.k, st: 'skip' }).then(function (j) { if (j) gone(ask); else sb.disabled = false; }); }
      else if (e.target.closest('[data-add]')) {
        var btn = e.target.closest('[data-add]'), q = f.querySelector('[data-q]').value.trim(), an = f.querySelector('[data-a]').value.trim(), form = document.querySelector('.kb-form[data-section="faq"]');
        if (!q || !an || !form) return say(C.need);
        if (form.dataset.cold !== undefined) { btn.disabled = true; K.warm(form).then(function () { btn.disabled = false; btn.click(); }, function () { btn.disabled = false; say(K.rowsErr); }); return; }
        // السؤال يُضاف إلى النموذج المفتوح نفسه، فلا يتعارض مع تعديل غير محفوظ فيه
        var rows = [].slice.call(form.querySelectorAll('.kb-row')), val = function (r, c) { return r.querySelector('[data-col="' + c + '"]'); }, mine = form.__asked === ask ? form.__askRow : null;
        if (rows.some(function (r) { return r !== mine && norm(val(r, 'q').value) === norm(q) && val(r, 'a').value.trim(); })) return say(C.dup);
        var row = mine && form.contains(mine) ? mine : rows.filter(function (r) { return !val(r, 'a').value.trim() && (!val(r, 'q').value.trim() || norm(val(r, 'q').value) === norm(q)); })[0];
        if (!row) { row = rows[rows.length - 1].cloneNode(true); rows[rows.length - 1].after(row); }
        val(row, 'q').value = q; val(row, 'a').value = an; form.__asked = ask; form.__askRow = row; btn.disabled = true;
        var t = setTimeout(function () { btn.disabled = false; }, 12000); // تعذّر الحفظ: رسالة السبب تظهر من النموذج، ويُعاد الضغط
        form.__saved = []; K.saveNow(form, function () { clearTimeout(t); form.__asked = form.__askRow = null; post({ action: 'kb_ask_set', k: ask.dataset.k, st: 'done' }).then(function () { gone(ask); say(C.added, 1); }); });
      }
      return;
    }
    var ok = e.target.closest('[data-ok]');
    if (ok) { var r = ok.closest('.kbc-r'); ok.disabled = true; post({ action: 'kb_reviewed', section: r.dataset.sec }).then(function (j) { ok.disabled = false; if (!j) return; var st = r.querySelector('[data-st]');
      if (st.classList.contains('badge-amber')) navN(-1); st.className = 'badge badge-green'; st.textContent = C.ok; r.querySelector('[data-at]').textContent = C.today; ok.hidden = true;
      var h = document.querySelector('[data-rv="' + r.dataset.sec + '"]'); if (h) h.hidden = true; }); return; }
    var hd = e.target.closest('[data-hide]');
    if (hd) { hd.disabled = true; post({ action: 'kb_scan_hide', h: hd.dataset.hide }).then(function (j) { if (j) hd.closest('.kbc-x').remove(); else hd.disabled = false; }); }
  });
  var bell = document.getElementById('kbc-bell'); bell.addEventListener('change', function () { post({ action: 'kb_review_bell', on: bell.checked ? '1' : '' }).then(function (j) { if (!j) bell.checked = !bell.checked; }); });

  // التعارض
  var sc = document.getElementById('kbc-scan'), out = document.getElementById('kbc-out');
  function side(s) { return '<button type="button" data-kb-go="' + esc(s.k) + '"><b dir="auto">' + esc(s.label) + '</b><span dir="auto">' + esc(s.text) + '</span></button>'; }
  sc.addEventListener('click', function () { sc.disabled = true; out.innerHTML = '<p class="kbc-e">' + esc(C.wait) + '</p>';
    post({ action: 'kb_scan' }).then(function (j) { sc.disabled = false; if (!j) { out.innerHTML = ''; return; }
      out.innerHTML = '<p class="kbc-h">' + esc(j.items.length ? C.found.replace('%s', j.items.length).replace('%f', j.files) : C.none.replace('%s', j.files)) + (j.cut ? ' ' + esc(C.cut.replace('%s', j.cut)) : '') + '</p>'
        + j.items.map(function (x) { return '<div class="kbc-x"><div class="kbc-q"><b dir="auto">' + esc(x.title) + '</b><span class="badge badge-amber">' + esc(C[x.type]) + '</span></div><div class="kbc-2">' + side(x.a) + side(x.b) + '</div><button type="button" class="btn-ghost !py-1.5 !text-xs" data-hide="' + esc(x.h) + '">' + esc(C.hide) + '</button></div>'; }).join(''); }); });
})();
