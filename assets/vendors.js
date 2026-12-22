/* الموردون: القائمة (نفس سلوك الشركات المستهدفة)، ونافذة المورد بأشخاصه */
(function () {
  var V = window.VD, root = document.getElementById('vd'), dlg = document.getElementById('vd-dlg'); if (!V || !root || !dlg) return; var L = V.L;
  var f = document.getElementById('vd-f'), pf = document.getElementById('vd-pf'), pick = document.getElementById('vd-pick'), cur = 0, svcSel = [];
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
  function post(o) { var fd = new FormData(); fd.append('_csrf', V.csrf); Object.keys(o).forEach(function (k) { var v = o[k]; if (Array.isArray(v)) v.forEach(function (x) { fd.append(k + '[]', x); }); else fd.append(k, v == null ? '' : v); });
    return fetch(V.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': V.csrf } }).then(function (r) { return r.text(); }).then(function (t) { return JSON.parse(t.slice(t.indexOf('{'))); }); }
  function ask(m) { return window.fxAsk ? fxAsk(m, { danger: true }) : Promise.resolve(confirm(m)); }

  // فلتر الخدمة (شرائح) + القائمة
  var svcF = [];
  var list = window.MKList ? MKList(root, { onOpen: function (r) { open(+r.dataset.id); }, extra: function (r) { return !svcF.length || svcF.some(function (x) { return (r.dataset.svc || '').indexOf('|' + x + '|') >= 0; }); } }) : null;
  var ms = document.getElementById('vd-ms');
  if (ms) { var pop = document.getElementById('vd-ms-pop'), btn = document.getElementById('vd-ms-btn'), nEl = document.getElementById('vd-ms-n'), qi = pop.querySelector('input[type=search]');
    function sync() { svcF = [].slice.call(pop.querySelectorAll('.vd-ms-list input:checked')).map(function (c) { return c.value; }); nEl.textContent = svcF.length; nEl.classList.toggle('hidden', !svcF.length); if (list && list.apply) list.apply(); }
    btn.onclick = function (e) { e.stopPropagation(); pop.classList.toggle('hidden'); if (!pop.classList.contains('hidden')) qi.focus(); };
    pop.addEventListener('change', sync);
    qi.addEventListener('input', function () { var v = qi.value.trim().toLowerCase(); pop.querySelectorAll('.vd-ms-list label').forEach(function (l) { l.style.display = !v || l.dataset.t.indexOf(v) >= 0 ? '' : 'none'; }); });
    pop.querySelector('[data-ms-clear]').onclick = function () { pop.querySelectorAll('.vd-ms-list input').forEach(function (c) { c.checked = false; }); sync(); };
    pop.querySelector('[data-ms-done]').onclick = function () { pop.classList.add('hidden'); };
    document.addEventListener('click', function (e) { if (!ms.contains(e.target)) pop.classList.add('hidden'); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') pop.classList.add('hidden'); }); }

  // تغطية الخدمات: الضغط على خدمة يفلتر بها
  var cov = document.getElementById('vd-cov');
  if (cov) cov.addEventListener('click', function (e) { var b = e.target.closest('[data-cov]'); if (!b) return; var pop = document.getElementById('vd-ms-pop');
    if (pop) { pop.querySelectorAll('.vd-ms-list input').forEach(function (c) { c.checked = c.value === b.dataset.cov; }); pop.dispatchEvent(new Event('change', { bubbles: true })); }
    if (b.classList.contains('none') && V.edit) { openNew(); svcSel = [V.kb.filter(function (k) { return k.toLowerCase() === b.dataset.cov; })[0] || b.dataset.cov]; drawPick(); } });
  // عرض جدول / بطاقات
  var vw = root.querySelector('.vd-view');
  function setView(v) { root.classList.toggle('vd-cards', v === 'cards'); vw.querySelectorAll('[data-view]').forEach(function (b) { b.classList.toggle('on', b.dataset.view === v); }); try { localStorage.setItem('vd-view', v); } catch (e) {} }
  if (vw) { vw.addEventListener('click', function (e) { var b = e.target.closest('[data-view]'); if (b) setView(b.dataset.view); }); try { if (localStorage.getItem('vd-view') === 'cards') setView('cards'); } catch (e) {} }

  // اختيار الخدمات داخل النافذة: قائمة منسدلة متعددة الاختيار مع بحث
  var pkBox = document.getElementById('vd-pk-box'), pkPop = document.getElementById('vd-pk-pop'), pkList = document.getElementById('vd-pk-list'), pkQ = document.getElementById('vd-svc-new'), pkAdd = document.getElementById('vd-svc-add');
  function allSvc() { var a = V.kb.slice(); svcSel.forEach(function (s) { if (a.indexOf(s) < 0) a.push(s); }); return a; }
  function drawPick() {
    pick.innerHTML = svcSel.map(function (s) { return '<i>' + esc(s) + '<button type="button" data-x="' + esc(s) + '" aria-label="x">×</button></i>'; }).join('');
    pkBox.classList.toggle('has', svcSel.length > 0);
    var v = (pkQ.value || '').trim(), lv = v.toLowerCase();
    pkList.innerHTML = allSvc().filter(function (s) { return !lv || s.toLowerCase().indexOf(lv) >= 0; }).map(function (s) { return '<label><input type="checkbox" value="' + esc(s) + '"' + (svcSel.indexOf(s) >= 0 ? ' checked' : '') + '><span>' + esc(s) + '</span></label>'; }).join('');
    var exists = allSvc().some(function (s) { return s.toLowerCase() === lv; });
    pkAdd.classList.toggle('hidden', !v || exists); pkAdd.textContent = '+ ' + v;
  }
  pkBox.addEventListener('click', function (e) { var x = e.target.closest('[data-x]'); if (x) { e.stopPropagation(); svcSel.splice(svcSel.indexOf(x.dataset.x), 1); drawPick(); return; } pkPop.classList.toggle('hidden'); if (!pkPop.classList.contains('hidden')) pkQ.focus(); });
  pkList.addEventListener('change', function (e) { var c = e.target; if (c.checked) { if (svcSel.indexOf(c.value) < 0) svcSel.push(c.value); } else svcSel.splice(svcSel.indexOf(c.value), 1); drawPick(); });
  function addSvc() { var v = pkQ.value.trim(); if (!v) return; var hit = allSvc().filter(function (s) { return s.toLowerCase() === v.toLowerCase(); })[0] || v; if (svcSel.indexOf(hit) < 0) svcSel.push(hit); pkQ.value = ''; drawPick(); }
  pkAdd.onclick = addSvc; pkQ.addEventListener('input', drawPick);
  pkQ.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); addSvc(); } if (e.key === 'Escape') { e.stopPropagation(); pkPop.classList.add('hidden'); } });
  dlg.addEventListener('click', function (e) { if (!document.getElementById('vd-pk').contains(e.target)) pkPop.classList.add('hidden'); });
  // التقييم
  var stars = document.getElementById('vd-stars');
  function drawStars(n) { f.rating.value = n; stars.querySelectorAll('[data-r]').forEach(function (b) { b.classList.toggle('on', +b.dataset.r <= n); }); }
  stars.addEventListener('click', function (e) { var b = e.target.closest('[data-r]'); if (b) drawStars(+b.dataset.r === +f.rating.value ? 0 : +b.dataset.r); });

  function head(v) { var av = document.getElementById('vd-av'), n = (v && v.name) || L.new;
    av.innerHTML = v && v.domain ? '<img src="https://www.google.com/s2/favicons?sz=64&domain=' + encodeURIComponent(v.domain) + '" alt="" class="w-full h-full object-contain bg-white p-1" onerror="this.replaceWith(this.dataset.i)" data-i="' + esc(n.slice(0, 1).toUpperCase()) + '">' : esc(n.slice(0, 1).toUpperCase());
    document.getElementById('vd-t').textContent = n; document.getElementById('vd-sub').textContent = v ? [v.domain, [v.city, v.country].filter(Boolean).join('، ')].filter(Boolean).join(' · ') : ''; }
  function people(cs) { var box = document.getElementById('vd-ppl'); document.getElementById('vd-ppl-n').textContent = cs.length ? '(' + cs.length + ')' : '';
    box.innerHTML = cs.length ? cs.map(function (c) { var w = String(c.phone || '').replace(/\D/g, '');
      return '<div class="vd-p" data-c="' + esc(JSON.stringify(c)) + '"><span class="mk-av !w-9 !h-9 !text-sm">' + esc(((c.name && c.name !== '-') ? c.name : (c.email || c.phone || '?')).slice(0, 1).toUpperCase()) + '</span><span class="min-w-0 flex-1"><b' + (c.name === '-' ? ' class="vd-noname"' : '') + '>' + esc(c.name === '-' ? (c.email || c.phone) : c.name) + '</b>' + (c.title ? '<small>' + esc(c.title) + '</small>' : '') +
        '<span class="vd-pc">' + (c.email ? '<a href="mailto:' + esc(c.email) + '" dir="ltr">' + ic('mail', 'w-3.5 h-3.5') + esc(c.email) + '</a>' : '') + (c.phone ? '<a href="tel:' + esc(c.phone) + '" dir="ltr">' + ic('phone', 'w-3.5 h-3.5') + esc(c.phone) + '</a>' : '') +
        (w.length >= 8 ? '<a href="https://wa.me/' + w + '" target="_blank" rel="noopener">' + ic('chat', 'w-3.5 h-3.5') + 'WhatsApp</a>' : '') + (c.linkedin ? '<a href="' + esc(/^https?:/.test(c.linkedin) ? c.linkedin : 'https://' + c.linkedin) + '" target="_blank" rel="noopener">in</a>' : '') + '</span></span>' +
        (V.edit ? '<span class="vd-pa"><button type="button" data-pe title="' + esc(L.edit) + '">' + ic('pencil', 'w-4 h-4') + '</button><button type="button" data-pd title="' + esc(L.del) + '">' + ic('trash', 'w-4 h-4') + '</button></span>' : '') + '</div>'; }).join('') : '<p class="text-sm text-ink-500">' + esc(L.noPpl) + '</p>'; }
  function reset() { f.reset(); f.id.value = ''; svcSel = []; drawPick(); drawStars(0); pf.reset(); pf.id.value = ''; document.getElementById('vd-addp').open = false; }
  function openNew() { cur = 0; reset(); head(null); document.getElementById('vd-ppl-sec').classList.add('hidden'); document.getElementById('vd-del').classList.add('hidden'); dlg.showModal(); setTimeout(function () { f.name.focus(); }, 50); }
  function open(id) { reset(); cur = id; dlg.showModal();
    post({ action: 'get', id: id }).then(function (j) { if (!j.ok) return toast(L.err, 'error'); var v = j.v; head(v);
      ['id', 'name', 'domain', 'email', 'phone', 'country', 'city', 'notes'].forEach(function (k) { f[k].value = v[k] || ''; });
      (f.querySelector('[name=status][value="' + v.status + '"]') || {}).checked = true; svcSel = v.services || []; drawPick(); drawStars(+v.rating || 0);
      document.getElementById('vd-ppl-sec').classList.remove('hidden'); document.getElementById('vd-del').classList.toggle('hidden', !V.edit); people(j.contacts || []); }); }
  [document.getElementById('vd-new')].concat([].slice.call(root.querySelectorAll('[data-vd-new]'))).forEach(function (b) { if (b) b.addEventListener('click', openNew); });
  dlg.addEventListener('click', function (e) { if (e.target === dlg || e.target.closest('[data-close]')) dlg.close(); });
  dlg.addEventListener('close', function () { if (dlg.dataset.dirty) location.reload(); });

  f.addEventListener('submit', function (e) { e.preventDefault(); var o = { action: 'save', services: svcSel };
    ['id', 'name', 'domain', 'email', 'phone', 'country', 'city', 'notes', 'rating'].forEach(function (k) { o[k] = f[k].value; }); o.status = (f.querySelector('[name=status]:checked') || {}).value || 'potential';
    post(o).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); toast(L.saved); dlg.dataset.dirty = 1;
      if (!cur) { open(j.id); setTimeout(function () { document.getElementById('vd-addp').open = true; }, 300); } else head({ name: o.name || o.domain, domain: o.domain, city: o.city, country: o.country }); }); });
  pf.addEventListener('submit', function (e) { e.preventDefault(); if (!cur) return toast(L.saveFirst, 'error'); var o = { action: 'contact', vendor_id: cur };
    ['id', 'name', 'title', 'email', 'phone', 'linkedin'].forEach(function (k) { o[k] = pf[k].value; });
    post(o).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); dlg.dataset.dirty = 1; pf.reset(); pf.id.value = ''; people(j.contacts || []); toast(L.saved); }); });
  document.getElementById('vd-ppl').addEventListener('click', function (e) { var row = e.target.closest('.vd-p'); if (!row) return; var c = JSON.parse(row.dataset.c);
    if (e.target.closest('[data-pe]')) { ['id', 'name', 'title', 'email', 'phone', 'linkedin'].forEach(function (k) { pf[k].value = c[k] || ''; }); if (pf.name.value === '-') pf.name.value = ''; document.getElementById('vd-addp').open = true; pf.email.focus(); }
    if (e.target.closest('[data-pd]')) ask(L.confirmP).then(function (ok) { if (ok) post({ action: 'contact_del', vendor_id: cur, id: c.id }).then(function (j) { dlg.dataset.dirty = 1; people(j.contacts || []); }); }); });
  document.getElementById('vd-del').onclick = function () { ask(L.confirmRm).then(function (ok) { if (ok) post({ action: 'del', id: cur }).then(function () { location.reload(); }); }); };

  // حذف من القائمة، وبالجملة، وتصدير CSV
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-rm]'); if (!b) return; e.stopPropagation(); var r = b.closest('[data-mk-row]');
    ask(L.confirmRm).then(function (ok) { if (ok) post({ action: 'del', id: r.dataset.id }).then(function () { r.remove(); location.reload(); }); }); });
  function selected() { return [].slice.call(root.querySelectorAll('[data-mk-row]')).filter(function (r) { var c = r.querySelector('[data-mk-check]'); return c && c.checked; }); }
  var rs = document.getElementById('vd-rm-sel'); if (rs) rs.onclick = function () { var s = selected(); if (!s.length) return; ask(L.confirmRmN.replace('%s', s.length)).then(function (ok) { if (ok) post({ action: 'del', ids: s.map(function (r) { return r.dataset.id; }).join(',') }).then(function () { location.reload(); }); }); };
  document.getElementById('vd-csv').onclick = function () { var s = selected(); if (!s.length) s = [].slice.call(root.querySelectorAll('[data-mk-row]'));
    var rows = [L.csv].concat(s.map(function (r) { var c = r.children; return [c[1].querySelector('b').textContent, (c[1].querySelector('[dir=ltr]') || {}).textContent || '', [].map.call(c[2].querySelectorAll('i'), function (i) { return i.textContent; }).join(' / '), c[3].textContent.trim(), c[4].textContent.trim(), c[5].textContent.trim()]; }));
    var csv = '\ufeff' + rows.map(function (r) { return r.map(function (x) { return '"' + String(x).replace(/"/g, '""') + '"'; }).join(','); }).join('\n');
    var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' })); a.download = 'vendors.csv'; a.click(); };
  drawPick();
})();
