/* الموردون: القائمة (نفس سلوك الشركات المستهدفة)، ونافذة المورد بأشخاصه */
(function () {
  var V = window.VD, root = document.getElementById('vd'), dlg = document.getElementById('vd-dlg'); if (!V || !root || !dlg) return; var L = V.L;
  var f = document.getElementById('vd-f'), pick = document.getElementById('vd-pick'), cur = 0, svcSel = [];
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

  (function () { var kp = document.getElementById('vd-kp'), hb = document.getElementById('vd-t').parentNode; hb.appendChild(kp); kp.classList.add('in-head');
    var hd = dlg.querySelector('.mk-dlg-head'); if (window.ResizeObserver) new ResizeObserver(function () { dlg.style.setProperty('--vdh', hd.offsetHeight + 'px'); }).observe(hd); })();
  function head(v) { var av = document.getElementById('vd-av'), n = (v && v.name) || L.new;
    av.innerHTML = v && v.domain ? '<img src="https://www.google.com/s2/favicons?sz=64&domain=' + encodeURIComponent(v.domain) + '" alt="" class="w-full h-full object-contain bg-white p-1" onerror="this.replaceWith(this.dataset.i)" data-i="' + esc(n.slice(0, 1).toUpperCase()) + '">' : esc(n.slice(0, 1).toUpperCase());
    document.getElementById('vd-t').textContent = n; document.getElementById('vd-sub').textContent = v ? [v.domain, [v.city, v.country].filter(Boolean).join('، ')].filter(Boolean).join(' · ') : ''; }
  // الأشخاص: بطاقة لكل شخص بأزرار واتساب وإيميل واتصال، ونموذج إضافة (يكفي الإيميل أو الرقم)
  var PCOL = ['#16a34a', '#2563eb', '#9333ea', '#ea580c', '#0891b2', '#db2777', '#4f46e5', '#ca8a04'];
  function pcol(t) { var h = 0; t = String(t || ''); for (var i = 0; i < t.length; i++) h = (h * 31 + t.charCodeAt(i)) >>> 0; return PCOL[h % PCOL.length]; }
  function pini(n) { var p = String(n || '?').trim().split(/\s+/); return ((p[0] || '?').charAt(0) + (p.length > 1 ? p[p.length - 1].charAt(0) : '')).toUpperCase(); }
  function pcard(c, vid) { var w = String(c.phone || '').replace(/\D/g, ''), named = c.name && c.name !== '-', nm = named ? c.name : (c.email || c.phone), li = c.linkedin ? (/^https?:/.test(c.linkedin) ? c.linkedin : 'https://' + c.linkedin) : '';
    var row = function (icn, val, href, cls) { return '<span class="vd-p2-r"><a class="' + (cls || '') + '" href="' + esc(href) + '"' + (/^https/.test(href) ? ' target="_blank" rel="noopener"' : '') + '>' + ic(icn, 'w-3.5 h-3.5') + '<span dir="ltr">' + esc(val) + '</span></a><button type="button" data-cp="' + esc(val) + '" title="' + esc(L.copy) + '">' + ic('copy', 'w-3.5 h-3.5') + '</button></span>'; };
    return '<div class="vd-p vd-p2" data-c="' + esc(JSON.stringify(c)) + '" data-vid="' + vid + '" data-q="' + esc([c.name, c.title, c.email, c.phone].join(' ').toLowerCase()) + '">' +
      '<span class="vd-p2-av" style="background:' + pcol(nm) + '">' + esc(pini(nm)) + '</span>' +
      '<div class="vd-p2-b"><div class="vd-p2-h"><b' + (named ? '' : ' class="vd-noname"') + '>' + esc(nm) + '</b>' + (li ? '<a class="vd-p2-li" href="' + esc(li) + '" target="_blank" rel="noopener" title="LinkedIn">in</a>' : '') + '</div>' + (c.title ? '<small>' + esc(c.title) + '</small>' : '') +
      '<div class="vd-p2-c">' + (c.email ? row('mail', c.email, 'mailto:' + c.email) : '') + (c.phone ? row('phone', c.phone, 'tel:' + c.phone) : '') + (!c.email && !c.phone ? '<span class="vd-p2-miss">' + esc(L.noCt) + '</span>' : '') + '</div></div>' +
      '<div class="vd-p2-act">' + (w.length >= 8 ? '<a class="wa" href="https://wa.me/' + w + '" target="_blank" rel="noopener" title="WhatsApp">' + ic('chat', 'w-4 h-4') + '</a>' : '') + (c.email ? '<a href="mailto:' + esc(c.email) + '" title="' + esc(L.pEmail) + '">' + ic('mail', 'w-4 h-4') + '</a>' : '') +
      (V.edit ? '<button type="button" data-pe title="' + esc(L.edit) + '">' + ic('pencil', 'w-4 h-4') + '</button><button type="button" data-pd class="del" title="' + esc(L.del) + '">' + ic('trash', 'w-4 h-4') + '</button>' : '') + '</div></div>'; }
  function fl(name, lbl, type, dir, mode) { return '<label class="pr-fl"><input name="' + name + '" type="' + (type || 'text') + '" placeholder=" " dir="' + (dir || 'auto') + '"' + (mode ? ' inputmode="' + mode + '"' : '') + '><span>' + esc(lbl) + '</span></label>'; }
  function pform(vid) { return V.edit ? '<details class="vd-padd vd-padd2"><summary>' + ic('plus', 'w-4 h-4') + esc(String(L.addP).replace(/^\s*\+\s*/, '')) + '</summary><form class="vd-pform" data-vid="' + vid + '" data-no-ajax><input type="hidden" name="id">' +
      '<div class="grid sm:grid-cols-2 gap-2.5">' + fl('name', L.pName) + fl('title', L.pTitle) + fl('email', L.pEmail, 'email', 'ltr') + fl('phone', L.pPhone, 'text', 'ltr', 'tel') + '<div class="sm:col-span-2">' + fl('linkedin', 'LinkedIn', 'text', 'ltr', 'url') + '</div></div>' +
      '<p class="text-[11px] text-ink-500 mt-2">' + esc(L.pHint) + '</p><div class="flex gap-2 mt-3"><button class="btn-primary !py-2 text-sm">' + ic('check', 'w-4 h-4') + esc(L.pSave) + '</button><button type="button" class="btn-ghost !py-2 text-sm" data-pcancel>' + esc(L.cancel) + '</button></div></form></details>' : ''; }
  function plist(cs, vid) { var ph = cs.filter(function (c) { return c.phone; }).length, em = cs.filter(function (c) { return c.email; }).length;
    var tb = cs.length ? '<div class="vd-p2-tb"><span class="vd-p2-st"><b>' + cs.length + '</b> ' + esc(L.pplW) + '<i>' + ic('phone', 'w-3 h-3') + ph + '</i><i>' + ic('mail', 'w-3 h-3') + em + '</i></span>' + (cs.length > 3 ? '<label class="vd-p2-q">' + ic('search', 'w-3.5 h-3.5') + '<input type="search" data-pq placeholder="' + esc(L.pFind) + '"></label>' : '') + '</div>' : '';
    return tb + (cs.length ? cs.map(function (c) { return pcard(c, vid); }).join('') : '<div class="vd-p2-empty">' + ic('users', 'w-6 h-6') + '<b>' + esc(L.noPpl) + '</b></div>') + pform(vid) + '<div class="vd-ap" data-vid="' + vid + '" data-page="1"></div>'; }
  // أهم الأشخاص من Apollo + كشف البيانات
  function apRow(p) { return '<div class="vd-apr" data-pid="' + esc(p.id) + '"><span class="mk-av !w-9 !h-9 !text-sm">' + esc((p.name || '?').charAt(0)) + '</span><span class="min-w-0 flex-1"><b>' + esc(p.name) + '</b><small>' + esc(p.title || '') + '</small>' +
      '<span class="vd-aph">' + (p.has_phone ? '<i>' + ic('phone', 'w-3 h-3') + esc(L.hasPhone) + '</i>' : '') + (p.has_email ? '<i>' + ic('mail', 'w-3 h-3') + esc(L.hasEmail) + '</i>' : '') + '</span></span>' +
      (V.reveal ? '<button type="button" class="btn-primary !py-1.5 !text-xs" data-reveal>' + ic('eye', 'w-3.5 h-3.5') + esc(L.reveal) + '</button>' : '') + '</div>'; }
  function loadAp(box, append) { var pg = +box.dataset.page || 1; if (!append) box.innerHTML = '<p class="vd-ap-t">' + ic('users', 'w-4 h-4') + esc(L.apT) + '</p><div class="h-14 mk-sk"></div><div class="h-14 mk-sk"></div>';
    fetch(V.url + '&ajax=apollo&id=' + box.dataset.vid + '&page=' + pg, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      var t = '<p class="vd-ap-t">' + ic('users', 'w-4 h-4') + esc(L.apT) + '</p>';
      if (j.noapollo) { box.innerHTML = t + '<p class="text-xs text-ink-500">' + esc(L.noApollo) + '</p>'; return; }
      if (j.nodomain) { box.innerHTML = t + '<p class="text-xs text-ink-500">' + esc(L.noDomain) + '</p>'; return; }
      if (!j.ok) { box.innerHTML = t + '<p class="text-xs text-red-600">' + esc(j.error || L.err) + '</p>'; return; }
      var rows = (j.people || []).map(apRow).join(''), mb = j.more ? '<button type="button" class="btn-ghost !text-xs w-full" data-apmore>' + esc(L.apMore) + '</button>' : '';
      if (append) { var old = box.querySelector('[data-apmore]'); if (old) old.remove(); box.insertAdjacentHTML('beforeend', rows + mb); }
      else box.innerHTML = t + (rows || '<p class="text-xs text-ink-500">' + esc(L.nobody) + '</p>') + mb; }).catch(function () { box.innerHTML = ''; }); }
  // لا نجلب الأشخاص تلقائيًّا: زر «عرض» لكل شركة
  function loadAllAp() { dlg.querySelectorAll('.vd-ap').forEach(function (b) { b.innerHTML = '<button type="button" class="vd-ap-show" data-apshow>' + ic('users', 'w-4 h-4') + '<span>' + esc(L.apShow) + '</span>' + ic('chevron-down', 'w-4 h-4') + '</button>'; }); }
  var tabs = document.getElementById('vd-tabs');
  function tab(t) { var pn = t === 'of' ? 'dist' : t; if ((t === 'dist' || t === 'of') && typeof lastJ !== 'undefined' && lastJ && dMode !== t) { dMode = t; lq.value = ''; lr.hidden = true; draw(lastJ); } tabs.querySelectorAll('[data-tab]').forEach(function (b) { b.classList.toggle('on', b.dataset.tab === t); }); dlg.querySelectorAll('[data-pane]').forEach(function (p) { p.classList.toggle('hidden', p.dataset.pane !== pn); }); }
  tabs.addEventListener('click', function (e) { var b = e.target.closest('[data-tab]'); if (b && !b.disabled) tab(b.dataset.tab); });
  var isD = false, hint = document.getElementById('vd-dist-hint'), hint0 = hint.textContent;
  var dMode = '', lastJ = null;
  function draw(j) { lastJ = j; var cs = j.contacts || [], ds = j.dist || [], v0 = j.v || {}, rV = +v0.is_vendor || (j.dist || []).length > 0, rD = +v0.is_dist || (j.of || []).length > 0;
    if (dMode !== 'of') dMode = 'dist'; isD = dMode === 'of';
    var dm = document.getElementById('vd-dmode'); dm.hidden = true; dm.querySelector('[data-dm=dist]').innerHTML = esc(L.dmDist) + ' <b>' + (j.dist || []).length + '</b>'; dm.querySelector('[data-dm=of]').innerHTML = esc(L.dmOf) + ' <b>' + (j.of || []).length + '</b>'; dm.querySelectorAll('[data-dm]').forEach(function (b) { b.classList.toggle('on', b.dataset.dm === dMode); });
    hint.textContent = isD ? L.ofT : hint0; document.getElementById('vd-link-q').placeholder = isD ? L.linkV : L.linkD; var dd1 = document.getElementById('vd-dadd'); dd1.hidden = true; dd1.open = false;
    var tl = tabs.querySelector('[data-tab=dist] .vd-tl'); if (tl) tl.textContent = L.distTab;
    drawKp(j); var ph = cs.filter(function (c) { return c.phone; }).length, em = cs.filter(function (c) { return c.email; }).length; document.getElementById('vd-psum').innerHTML = false ? '<span>' + esc(L.psum.replace('%1$s', cs.length).replace('%2$s', ph).replace('%3$s', em)) + '</span><i style="--p:' + Math.round(ph * 100 / cs.length) + '%"></i>' : '';
    if (isD) ds = (j.of || []).map(function (o) { o._v = 1; return o; });
    document.getElementById('vd-ppl-n').textContent = cs.length || ''; document.getElementById('vd-dist-n').textContent = (j.dist || []).length || ''; document.getElementById('vd-of-n').textContent = (j.of || []).length || '';
    document.getElementById('vd-ppl').innerHTML = plist(cs, cur); document.getElementById('vd-ppl-add').innerHTML = '';
    setTimeout(loadAllAp, 0);
    document.getElementById('vd-dist').innerHTML = ds.length ? ds.map(function (d) { var w = String(d.phone || '').replace(/\D/g, '');
      if (d._v) { var sv = svcs(d.services); var vw = String(d.phone || '').replace(/\D/g, '');
        return '<div class="vd-vc"><div class="vd-vc-h"><span class="mk-av !w-11 !h-11">' + esc(String(d.name || '?').slice(0, 1).toUpperCase()) + '</span><span class="min-w-0 flex-1"><b>' + esc(d.name) + (d.status ? ' <i class="vd-st vd-st-' + d.status + '">' + esc((L.st || {})[d.status] || d.status) + '</i>' : '') + (+d.rating ? ' <i class="vd-stars">' + '★'.repeat(+d.rating) + '</i>' : '') + '</b><small dir="ltr">' + esc([d.domain, [d.city, d.country].filter(Boolean).join('، ')].filter(Boolean).join(' · ')) + '</small></span>' +
          (V.edit ? '<span class="vd-pa"><button type="button" data-open="' + d.id + '" title="' + esc(L.edit) + '">' + ic('pencil', 'w-4 h-4') + '</button><button type="button" class="vd-unl" data-du="' + d.id + '" title="' + esc(L.unlinkT) + '">' + ic('x', 'w-4 h-4') + '<span>' + esc(L.unlink) + '</span></button></span>' : '') + '</div>' +
          (sv.length ? '<div class="vd-vc-s">' + sv.slice(0, 6).map(function (x) { return '<i>' + esc(x) + '</i>'; }).join('') + (sv.length > 6 ? '<i class="more">+' + (sv.length - 6) + '</i>' : '') + '</div>' : '') +
          '<div class="vd-vc-f"><span class="vd-vc-n">' + ic('users', 'w-3.5 h-3.5') + (+d.ppl ? esc(L.kpPpl.replace('%s', d.ppl)) : esc(L.ppl0)) + '</span><span class="vd-pbtn">' + (vw.length >= 8 ? '<a class="wa" href="https://wa.me/' + vw + '" target="_blank" rel="noopener">' + ic('chat', 'w-4 h-4') + 'WhatsApp</a>' : '') + (d.email ? '<a class="em" href="mailto:' + esc(d.email) + '">' + ic('mail', 'w-4 h-4') + esc(d.email) + '</a>' : '') + '</span></div></div>'; }
      return '<div class="vd-d" data-d="' + esc(JSON.stringify({ id: d.id, name: d.name, domain: d.domain, email: d.email, phone: d.phone, country: d.country, status: d.status, rating: d.rating, notes: d.notes })) + '"><div class="vd-d-h"><span class="mk-av !w-10 !h-10">' + esc(String(d.name || '?').slice(0, 1).toUpperCase()) + '</span><span class="min-w-0 flex-1"><b>' + esc(d.name) + (+d.nv > 1 ? ' <i class="vd-sh">' + esc(L.shared.replace('%s', d.nv)) + '</i>' : '') + (d.status ? ' <i class="vd-st vd-st-' + d.status + '">' + esc((L.st || {})[d.status] || d.status) + '</i>' : '') + (+d.rating ? ' <i class="vd-stars">' + '★'.repeat(+d.rating) + '</i>' : '') + '</b>' + (d.notes ? '<span class="vd-dn" dir="auto">' + esc(d.notes) + '</span>' : '') + '<small dir="ltr">' + esc([d.domain, d.country].filter(Boolean).join(' · ')) + '</small>' +
        '<span class="vd-pbtn">' + (w.length >= 8 ? '<a class="wa" href="https://wa.me/' + w + '" target="_blank" rel="noopener">' + ic('chat', 'w-4 h-4') + 'WhatsApp</a>' : '') + (d.email ? '<a class="em" href="mailto:' + esc(d.email) + '">' + ic('mail', 'w-4 h-4') + esc(d.email) + '</a>' : '') + '</span></span>' +
        (V.edit ? '<span class="vd-pa"><button type="button" data-de title="' + esc(L.edit) + '">' + ic('pencil', 'w-4 h-4') + '</button><button type="button" class="vd-unl" data-du="' + d.id + '" title="' + esc(L.unlinkT) + '">' + ic('x', 'w-4 h-4') + '<span>' + esc(L.unlink) + '</span></button></span>' : '') + '</div>' +
        '<div class="vd-d-p"><p class="vd-d-l">' + esc(L.people) + ' (' + (d.contacts || []).length + ')</p>' + plist(d.contacts || [], d.id) + '</div></div>'; }).join('') : '<p class="text-sm text-ink-500">' + esc(isD ? L.noVend : L.noDist) + '</p>'; }
  function svcs(x) { try { var a = JSON.parse(x || '[]'); if (typeof a === 'string') a = JSON.parse(a); return (Array.isArray(a) ? a : []).filter(function (t) { return typeof t === 'string' && t.trim() && t !== '[]'; }); } catch (e) { return []; } }
  function drawKp(j) { var k = document.getElementById('vd-kp'), v = j.v || {}, d = isD, both = (+v.is_vendor || (j.dist || []).length) && (+v.is_dist || (j.of || []).length), w = String(v.phone || '').replace(/\D/g, ''), n = d ? (j.of || []).length : (j.dist || []).length, pp = (j.contacts || []).length;
    var via = document.getElementById('vd-via'), u = {}; (j.of || []).forEach(function (o) { svcs(o.services).forEach(function (x) { (u[x] = u[x] || []).push(o.name); }); }); var ks = Object.keys(u);
    via.hidden = !(j.of || []).length; via.innerHTML = '<p class="vd-via-h">' + ic('share', 'w-3.5 h-3.5') + esc(L.via) + ' <b>' + ks.length + '</b></p>' + (ks.length ? '<div class="vd-via-l">' + ks.map(function (x) { return '<span class="vd-via-i"><b>' + esc(x) + '</b><small>' + esc(u[x].join('، ')) + '</small></span>'; }).join('') + '</div>' : '<p class="vd-via-0">' + esc(L.viaNone) + '</p>');
    k.innerHTML = (+v.is_vendor ? '<span class="vd-kp-role v">' + ic('building', 'w-3.5 h-3.5') + esc(L.kpV) + '</span>' : '') + (+v.is_dist ? '<span class="vd-kp-role d">' + ic('share', 'w-3.5 h-3.5') + esc(L.kpD) + '</span>' : '') + (v.status ? '<span class="vd-st vd-st-' + v.status + '">' + esc((L.st || {})[v.status] || v.status) + '</span>' : '') + (+v.rating ? '<span class="vd-stars">' + '★'.repeat(+v.rating) + '</span>' : '') +
      '<button type="button" class="vd-kp-c" data-kt="dist">' + esc(L.kpDist.replace('%s', (j.dist || []).length)) + '</button>' + ((j.of || []).length ? '<button type="button" class="vd-kp-c" data-kt="of">' + esc(L.kpVend.replace('%s', (j.of || []).length)) + '</button>' : '') + '<button type="button" class="vd-kp-c" data-kt="ppl">' + esc(L.kpPpl.replace('%s', pp)) + '</button><span class="ms-auto"></span>' +
      (w.length >= 8 ? '<a class="vd-kp-a wa" href="https://wa.me/' + w + '" target="_blank" rel="noopener" title="WhatsApp">' + ic('chat', 'w-4 h-4') + '</a>' : '') + (v.email ? '<a class="vd-kp-a" href="mailto:' + esc(v.email) + '" title="' + esc(v.email) + '">' + ic('mail', 'w-4 h-4') + '</a>' : '') + (v.domain ? '<a class="vd-kp-a" href="https://' + esc(v.domain) + '" target="_blank" rel="noopener" title="' + esc(L.site) + '">' + ic('globe', 'w-4 h-4') + '</a>' : '');
    var del = document.getElementById('vd-del'); if (del) { del.dataset.t = del.dataset.t || del.textContent; del.textContent = d ? L.delD : del.dataset.t; }
    var mt = document.getElementById('vd-meta'); if (mt) { mt.textContent = v.created_at ? L.addedOn.replace('%s', new Date(String(v.created_at).replace(' ', 'T')).toLocaleDateString(document.documentElement.lang || undefined, { year: 'numeric', month: 'long', day: 'numeric' })) : ''; }
    k.hidden = false; }
  document.getElementById('vd-kp').addEventListener('click', function (e) { var b = e.target.closest('[data-kt]'); if (b) tab(b.dataset.kt); });
  function refresh() { return post({ action: 'get', id: cur }).then(function (j) { if (j.ok) draw(j); }); }
  function reset() { f.reset(); f.id.value = ''; svcSel = []; drawPick(); drawStars(0); document.getElementById('vd-df').reset(); document.getElementById('vd-dadd').open = false; tab('info'); }
  function lockTabs(on) { tabs.querySelectorAll('[data-tab=ppl],[data-tab=dist],[data-tab=of]').forEach(function (b) { b.disabled = on; }); }
  // تغييرات غير محفوظة + Ctrl+S
  var dirtyEl = document.getElementById('vd-dirty');
  f.addEventListener('input', function () { if (cur) dirtyEl.hidden = false; });
  f.addEventListener('change', function () { if (cur) dirtyEl.hidden = false; });
  f.addEventListener('submit', function () { dirtyEl.hidden = true; });
  document.addEventListener('keydown', function (e) { if (dlg.open && (e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); if (!f.closest('[data-pane]').classList.contains('hidden')) f.requestSubmit(); } });
  dlg.addEventListener('input', function (e) { var q = e.target.closest('[data-pq]'); if (!q) return; var v = q.value.trim().toLowerCase(); q.closest('.vd-p2-tb').parentNode.querySelectorAll(':scope > .vd-p2').forEach(function (r) { r.hidden = v && r.dataset.q.indexOf(v) < 0; }); });
  document.getElementById('vd-dmode').addEventListener('click', function (e) { var b = e.target.closest('[data-dm]'); if (b && lastJ) { dMode = b.dataset.dm; lq.value = ''; lr.hidden = true; draw(lastJ); } });
  document.addEventListener('click', function (e) { var vo = e.target.closest('[data-vopen]'); if (!vo || !+vo.dataset.vopen) return; e.preventDefault(); e.stopPropagation(); open(+vo.dataset.vopen, vo.dataset.vtab || 'dist'); }, true);
  function openNew() { dMode = ''; cur = 0; document.getElementById('vd-nav').hidden = true; reset(); document.getElementById('vd-kp').hidden = true; document.getElementById('vd-via').hidden = true; head(null); lockTabs(true); document.getElementById('vd-ppl-n').textContent = ''; document.getElementById('vd-dist-n').textContent = ''; document.getElementById('vd-del').classList.add('hidden'); dlg.showModal(); setTimeout(function () { f.name.focus(); }, 50); }
  function rowsVis() { return Array.prototype.filter.call(document.querySelectorAll('#vd [data-mk-row]'), function (r) { return r.offsetParent !== null; }); }
  function navPos() { var rs = rowsVis(), i = rs.findIndex(function (r) { return +r.dataset.id === +cur; }); document.getElementById('vd-nav').hidden = !cur || rs.length < 2; document.getElementById('vd-pos').textContent = i >= 0 ? (i + 1) + ' / ' + rs.length : ''; return { rs: rs, i: i }; }
  function nav(d) { var o = navPos(); if (o.i < 0) return; var r = o.rs[o.i + d]; if (!r) return; if (dlg.dataset.dirty && !document.getElementById('vd-dirty').hidden && !confirm(L.unsaved)) return; open(+r.dataset.id); }
  document.getElementById('vd-nav').addEventListener('click', function (e) { var b = e.target.closest('[data-nav]'); if (b) nav(+b.dataset.nav); });
  document.addEventListener('keydown', function (e) { if (dlg.open && e.altKey && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) { e.preventDefault(); nav(e.key === 'ArrowDown' ? 1 : -1); } });
  function open(id, t) { dMode = ''; reset(); dirtyEl.hidden = true; cur = id; lockTabs(false); if (!dlg.open) dlg.showModal(); setTimeout(navPos, 0); if (t) tab(t);
    post({ action: 'get', id: id }).then(function (j) { if (!j.ok) return toast(L.err, 'error'); var v = j.v; head(v);
      ['id', 'name', 'domain', 'email', 'phone', 'country', 'city', 'notes'].forEach(function (k) { f[k].value = v[k] || ''; });
      (f.querySelector('[name=status][value="' + v.status + '"]') || {}).checked = true; svcSel = v.services || []; drawPick(); drawStars(+v.rating || 0);
      document.getElementById('vd-del').classList.toggle('hidden', !V.edit); draw(j); }); }
  [document.getElementById('vd-new')].concat([].slice.call(root.querySelectorAll('[data-vd-new]'))).forEach(function (b) { if (b) b.addEventListener('click', openNew); });
  dlg.addEventListener('click', function (e) { if ((e.target === dlg && !(function (r) { return e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom; })(dlg.getBoundingClientRect())) || e.target.closest('[data-close]')) dlg.close(); });
  dlg.addEventListener('close', function () { if (dlg.dataset.dirty) location.reload(); });

  f.addEventListener('submit', function (e) { e.preventDefault(); var o = { action: 'save', services: svcSel, kind: L.kind };
    ['id', 'name', 'domain', 'email', 'phone', 'country', 'city', 'notes', 'rating'].forEach(function (k) { o[k] = f[k].value; }); o.status = (f.querySelector('[name=status]:checked') || {}).value || 'potential';
    post(o).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); toast(L.saved); dlg.dataset.dirty = 1;
      if (!cur) open(j.id, 'ppl'); else head({ name: o.name || o.domain, domain: o.domain, city: o.city, country: o.country }); }); });
  // حفظ شخص (للمورد أو لأي موزّع)
  dlg.addEventListener('submit', function (e) { var fm = e.target;
    if (fm.classList.contains('vd-pform')) { e.preventDefault(); var o = { action: 'contact', vendor_id: fm.dataset.vid }; ['id', 'name', 'title', 'email', 'phone', 'linkedin'].forEach(function (k) { o[k] = fm[k].value; });
      post(o).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); dlg.dataset.dirty = 1; toast(L.saved); refresh(); }); }
    if (fm.getAttribute('id') === 'vd-df') { e.preventDefault(); var d = { action: 'dist', parent_id: cur }; ['id', 'name', 'domain', 'email', 'phone', 'country', 'notes'].forEach(function (k) { d[k] = fm[k].value; }); d.status = (fm.querySelector('[name=status]:checked') || {}).value || 'potential'; d.rating = (fm.querySelector('[name=rating]:checked') || {}).value || 0;
      post(d).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); dlg.dataset.dirty = 1; toast(L.saved); fm.reset(); fm.id.value = ''; var dd2 = document.getElementById('vd-dadd'); dd2.open = false; dd2.hidden = true; refresh(); }); } }, true);
  /* ربط موزّع موجود / فك الربط */
  var lq = document.getElementById('vd-link-q'), lr = document.getElementById('vd-link-r'), lt;
  lq.addEventListener('input', function () { clearTimeout(lt); var v = lq.value.trim(); if (!v) { lr.hidden = true; return; }
    lt = setTimeout(function () { post({ action: 'dsearch', id: cur, q: v, dir: isD ? 'of' : 'dist' }).then(function (j) { var it = (j && j.items) || [];
      var rows = it.map(function (x) { return '<button type="button" data-lk="' + x.id + '"><span class="vd-lk-av">' + esc(String(x.name || '?').charAt(0).toUpperCase()) + '</span><span><b>' + esc(x.name) + '</b><small dir="ltr">' + esc([x.domain, x.country].filter(Boolean).join(' · ')) + '</small></span><em>' + esc(L.linkBtn) + '</em></button>'; }).join('');
      if (isD && V.edit) rows += '<button type="button" class="vd-lk-new" data-lknewv="' + esc(v) + '"><span class="vd-lk-av">' + ic('plus', 'w-4 h-4') + '</span><span><b>' + esc(L.addAsV.replace('%s', v)) + '</b><small>' + esc(L.addAsVS) + '</small></span></button>';
      if (!isD && V.edit) rows += '<button type="button" class="vd-lk-new" data-lknew="' + esc(v) + '"><span class="vd-lk-av">' + ic('plus', 'w-4 h-4') + '</span><span><b>' + esc(L.addAs.replace('%s', v)) + '</b><small>' + esc(L.addAsS) + '</small></span></button>';
      lr.innerHTML = rows || '<p>' + esc(L.noRes) + '</p>'; lr.hidden = false; }); }, 250); });
  lq.addEventListener('focus', function () { if (lq.value.trim() && lr.innerHTML) lr.hidden = false; });
  document.addEventListener('click', function (e) { if (!e.target.closest('#vd-link')) lr.hidden = true; });
  function link(other, act) { var o = isD ? { vendor_id: other, dist_id: cur } : { vendor_id: cur, dist_id: other }; o.action = act;
    return post(o).then(function (j) { if (!j.ok) return toast(L.err, 'error'); dlg.dataset.dirty = 1; toast(L.saved); refresh(); }); }
  dlg.addEventListener('click', function (e) {
    var lv = e.target.closest('[data-lknewv]'); if (lv) { var vv0 = lv.dataset.lknewv, isDom = /\./.test(vv0) && !/\s/.test(vv0); lq.value = ''; lr.hidden = true;
      post({ action: 'save', kind: 'v', name: isDom ? '' : vv0, domain: isDom ? vv0 : '', status: 'potential', rating: 0 }).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); link(+j.id, 'link'); }); return; }
    var ln = e.target.closest('[data-lknew]'); if (ln) { var v0 = ln.dataset.lknew, df0 = document.getElementById('vd-df'); df0.reset(); df0.id.value = ''; df0[/\./.test(v0) && !/\s/.test(v0) ? 'domain' : 'name'].value = v0; lq.value = ''; lr.hidden = true; var dd0 = document.getElementById('vd-dadd'); dd0.hidden = false; dd0.open = true; setTimeout(function () { (df0.name.value ? df0.domain : df0.name).focus(); }, 30); return; }
    var lk = e.target.closest('[data-lk]'); if (lk) { lq.value = ''; lr.hidden = true; return link(+lk.dataset.lk, 'link'); }
    var du = e.target.closest('[data-du]'); if (du) { ask(L.confirmUn).then(function (ok) { if (ok) link(+du.dataset.du, 'unlink'); }); return; }
    var op = e.target.closest('[data-open]'); if (op) { open(+op.dataset.open, 'info'); return; }
  });
  dlg.addEventListener('click', function (e) {
    var row = e.target.closest('.vd-p');
    var cp = e.target.closest('[data-cp]'); if (cp) { navigator.clipboard && navigator.clipboard.writeText(cp.dataset.cp); cp.classList.add('ok'); setTimeout(function () { cp.classList.remove('ok'); }, 1200); return; }
    var pc = e.target.closest('[data-pcancel]'); if (pc) { var dd = pc.closest('details'); dd.querySelector('form').reset(); dd.querySelector('[name=id]').value = ''; dd.open = false; return; }
    if (row && e.target.closest('[data-pe]')) { var c = JSON.parse(row.dataset.c), box = row.parentNode, det = box.querySelector(':scope > .vd-padd'), fm = det && det.querySelector('form'); if (!fm) return;
      ['id', 'name', 'title', 'email', 'phone', 'linkedin'].forEach(function (k) { fm[k].value = c[k] || ''; }); if (fm.name.value === '-') fm.name.value = ''; det.open = true; fm.email.focus(); }
    if (row && e.target.closest('[data-pd]')) { var c2 = JSON.parse(row.dataset.c); ask(L.confirmP).then(function (ok) { if (ok) post({ action: 'contact_del', vendor_id: row.dataset.vid, id: c2.id }).then(function () { dlg.dataset.dirty = 1; refresh(); }); }); }
    var sh = e.target.closest('[data-apshow]'); if (sh) { var bx0 = sh.closest('.vd-ap'); bx0.dataset.page = 1; loadAp(bx0, false); return; }
    var mo = e.target.closest('[data-apmore]'); if (mo) { var bx = mo.closest('.vd-ap'); bx.dataset.page = (+bx.dataset.page || 1) + 1; mo.disabled = true; loadAp(bx, true); }
    var rv = e.target.closest('[data-reveal]');
    if (rv) { var ar = rv.closest('[data-pid]'), vb = rv.closest('.vd-ap'); rv.disabled = true; rv.textContent = L.busy;
      post({ action: 'reveal', id: vb.dataset.vid, pid: ar.dataset.pid }).then(function (j) { if (!j.ok) { rv.disabled = false; rv.textContent = L.reveal; return toast(j.error || L.err, 'error'); } dlg.dataset.dirty = 1; toast(L.revealed); refresh(); }).catch(function () { rv.disabled = false; rv.textContent = L.reveal; toast(L.err, 'error'); }); }
    var dv = e.target.closest('.vd-d');
    if (dv && e.target.closest('[data-de]')) { var d = JSON.parse(dv.dataset.d), df = document.getElementById('vd-df'); ['id', 'name', 'domain', 'email', 'phone', 'country', 'notes'].forEach(function (k) { df[k].value = d[k] || ''; }); (df.querySelector('[name=status][value="' + (d.status || 'potential') + '"]') || {}).checked = true; df.querySelectorAll('[name=rating]').forEach(function (r) { r.checked = +r.value === +d.rating; }); var dd3 = document.getElementById('vd-dadd'); dd3.hidden = false; dd3.open = true; df.name.focus(); }
    if (dv && e.target.closest('[data-dd]')) { var d2 = JSON.parse(dv.dataset.d); ask(L.confirmDd).then(function (ok) { if (ok) post({ action: 'del', id: d2.id }).then(function () { dlg.dataset.dirty = 1; refresh(); }); }); }
  });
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
  window.vdOpen = open;
})();

/* تسعير RFQ: رفع الملف ← تحليله وترشيح الشركات لكل بند ← معاينة رسالة مستقلة لكل شركة ← الإرسال */
(function () {
  var d = document.getElementById('vd-rfq'), b = document.getElementById('vd-rfq-btn'); if (!d || !b) return;
  var V = window.VD || {}, R = V.R || {}, T = function (k) { return R[k] || k; };
  var $ = function (id) { return document.getElementById(id); };
  var f = $('rfq-file'), drop = $('rfq-drop'), ch = $('rfq-chosen'), fn = $('rfq-fn'), nx = $('rfq-next'), up = $('rfq-up'), res = $('rfq-res'), back = $('rfq-back');
  var esc = function (x) { return String(x == null ? '' : x).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var kb = function (n) { return Math.max(1, Math.round((n || 0) / 1024)) + ' KB'; };
  b.addEventListener('click', function () { d.showModal(); });
  d.querySelectorAll('[data-rfq-close]').forEach(function (x) { x.addEventListener('click', function () { if (!busy) d.close(); }); });
  if (!f) return;
  var J = null, sel = {}, step = 'up', G = null, C = {}, order = [], senders = {}, links = {}, rid = 0, plan = [], sendWith = '', busy = false;
  var EN = document.documentElement.lang === 'en';
  var nItems = function (n) { return n + ' ' + (EN ? (n === 1 ? 'item' : 'items') : (n >= 3 && n <= 10 ? 'بنود' : 'بند')); };
  var nMsgs = function (n) { return EN ? n + (n === 1 ? ' email ready' : ' emails ready') : n + ' ' + (n >= 3 && n <= 10 ? 'رسائل جاهزة' : 'رسالة جاهزة'); };
  var nCos = function (n) { return n + ' ' + (EN ? (n === 1 ? 'company' : 'companies') : (n >= 3 && n <= 10 ? 'شركات' : 'شركة')); };
  /* مؤشر الخطوات أعلى النافذة */
  var hd = d.querySelector('.rfq-hd'), sub = hd && hd.querySelector('p'), sub0 = sub ? sub.textContent : '';
  var SUBS = [sub0, T('اختر لكل بند الشركات التي سيصلها الطلب.'), T('راجع رسالة كل شركة قبل الإرسال.'), T('نرسل لكل شركة رسالتها المستقلة.')];
  var stp = document.createElement('ol'); stp.className = 'rfq-steps'; stp.innerHTML = [T('رفع الملف'), T('البنود والشركات'), T('مراجعة الرسائل'), T('الإرسال')].map(function (x, k) { return '<li data-s="' + k + '"><span>' + (k + 1) + '</span><b>' + esc(x) + '</b></li>'; }).join('');
  if (hd) hd.insertAdjacentElement('afterend', stp);
  function setStep(k, done) { stp.querySelectorAll('li').forEach(function (li, i) { li.classList.toggle('on', i === k && !done); li.classList.toggle('ok', !!(i < k || (done && i === k))); }); if (sub) sub.textContent = SUBS[k] || sub0; }
  setStep(0);
  var meta = document.createElement('span'); meta.className = 'rfq-meta'; nx.parentNode.insertBefore(meta, nx.parentNode.firstChild);
  d.addEventListener('cancel', function (e) { if (busy) e.preventDefault(); });
  window.addEventListener('beforeunload', function (e) { if (busy) { e.preventDefault(); e.returnValue = ''; } });
  var go = document.createElement('button'); go.type = 'button'; go.className = 'btn-primary'; go.hidden = true; nx.parentNode.appendChild(go);
  var picker = document.createElement('input'); picker.type = 'file'; picker.hidden = true; d.appendChild(picker); var pickFor = null;
  function post(o, file) { var fd = new FormData(); fd.append('_csrf', V.csrf); Object.keys(o).forEach(function (k) { [].concat(o[k]).forEach(function (v) { fd.append(Array.isArray(o[k]) ? k + '[]' : k, v); }); }); if (file) fd.append('file', file);
    return fetch(V.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': V.csrf } }).then(function (r) { return r.json(); }); }
  function pick(file) { if (!file) return; var dt = new DataTransfer(); dt.items.add(file); f.files = dt.files; fn.textContent = file.name + ' · ' + kb(file.size); drop.hidden = true; ch.hidden = false; nx.disabled = false; }
  var cls = d.querySelector('.rfq-ft [data-rfq-close]'), cls0 = cls ? cls.textContent : '';
  function reset() { if (cls) cls.textContent = cls0; R0 = {}; errMsg = ''; f.value = ''; drop.hidden = false; ch.hidden = true; nx.disabled = true; nx.hidden = false; go.hidden = true; up.hidden = false; res.hidden = true; res.innerHTML = ''; back.hidden = true; back.disabled = false; d.classList.remove('rfq-wide'); J = null; sel = {}; C = {}; G = null; step = 'up'; rid = 0; plan = []; meta.textContent = ''; setStep(0); }
  f.addEventListener('change', function () { pick(f.files[0]); });
  ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('on'); }); });
  ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('on'); }); });
  drop.addEventListener('drop', function (e) { pick(e.dataTransfer.files[0]); });
  $('rfq-clear').addEventListener('click', reset);
  back.addEventListener('click', function () { if (step === 'prep') drawItems(); else reset(); });
  d.addEventListener('close', function () { if (step === 'end') reset(); });
  function loading(t, sub) { res.innerHTML = '<div class="rfq-load"><span class="rfq-spin"></span><b>' + esc(t) + '</b>' + (sub ? '<small>' + esc(sub) + '</small>' : '') + '</div>'; }
  function fail(m) { var x = res.querySelector('.rfq-err.tmp'); if (x) x.remove(); res.insertAdjacentHTML('afterbegin', '<div class="rfq-err tmp">' + esc(m) + '</div>'); res.scrollTop = 0; }
  var ST = { active: ['rfq-st-a', 'نتعامل معهم'], potential: ['rfq-st-p', 'محتمل'] };
  function chosen() { var c = {}; Object.keys(sel).forEach(function (k) { Object.keys(sel[k]).forEach(function (v) { if (sel[k][v]) c[v] = 1; }); }); return Object.keys(c).map(Number); }
  function reachOf() { var m = {}; (J ? J.items : []).forEach(function (it) { it.vendors.forEach(function (v) { m[v.id] = v.reach; (v.dists || []).forEach(function (x) { m[x.id] = x.reach; }); }); }); return m; }
  function picked(i) { return Object.keys(sel[i] || {}).filter(function (k) { return sel[i][k]; }).length; }
  function updGo() { var ids = chosen(), n = ids.length, rm = reachOf(), noMail = ids.filter(function (id) { return !rm[id]; }).length;
    var bare = J ? J.items.filter(function (it, i) { return it.vendors.length && !picked(i); }).length : 0;
    go.textContent = T('التالي: مراجعة الرسائل') + (n ? ' (' + n + ')' : ''); go.disabled = !n;
    meta.innerHTML = n || bare ? '<b>' + esc(nCos(n)) + '</b>' + (noMail ? ' · <em>' + noMail + ' ' + esc(T('بلا إيميل')) + '</em>' : '') + (bare ? ' · <em>' + esc(nItems(bare)) + ' ' + esc(T('دون شركة')) + '</em>' : '') : '';
    if (J) J.items.forEach(function (it, i) { var li = res.querySelector('[data-item="' + i + '"]'); if (!li) return; var k = picked(i); li.classList.toggle('rfq-miss', !!it.vendors.length && !k); var c = li.querySelector('[data-cnt]'); if (c) c.textContent = k ? k + ' ' + T('مختارة') : T('لم تُختر شركة'); }); }
  /* ---------- الخطوة 2: البنود والشركات بخانات اختيار ---------- */
  function row(v, i, dist) { var st = ST[v.status] || ['rfq-st-o', v.status || ''], on = sel[i] && sel[i][v.id];
    return '<label class="rfq-row' + (dist ? ' rfq-sub' : '') + (on ? ' on' : '') + '"><input type="checkbox" data-it="' + i + '" data-cid="' + v.id + '"' + (on ? ' checked' : '') + '><i class="' + st[0] + '" title="' + esc(T(st[1])) + '"></i><b>' + esc(v.name) + '</b>'
      + (dist ? '<small class="rfq-k">' + esc(T('موزّع')) + '</small>' : '') + (v.brand ? '<small class="rfq-bd">' + esc(T('مذكور في الملف')) + '</small>' : '')
      + (v.reach ? '' : '<small class="rfq-ne">' + esc(T('لا يوجد إيميل')) + '</small>') + '<a data-open="' + v.id + '" title="' + esc(T('فتح')) + '">↗</a></label>'; }
  function list(it, i, all) { var vs = it.vendors, show = all ? vs : vs.filter(function (v, k) { return k < 6 || (sel[i] && (sel[i][v.id] || (v.dists || []).some(function (x) { return sel[i][x.id]; }))); });
    return show.map(function (v) { return row(v, i) + (v.dists || []).map(function (x) { return row(x, i, true); }).join(''); }).join('') + (vs.length > show.length ? '<button type="button" class="rfq-more" data-more="' + i + '">' + esc(T('عرض كل الشركات')) + ' (+' + (vs.length - show.length) + ')</button>' : ''); }
  function drawItems() {
    step = 'items'; var j = J, n = j.items.length, miss = j.items.filter(function (x) { return !x.vendors.length; }).length, h = '';
    h += '<div class="rfq-sum"><div class="min-w-0"><b>' + esc(j.title || j.file) + '</b><span>' + [j.client, j.deadline ? T('آخر موعد') + ': ' + j.deadline : ''].filter(Boolean).map(esc).join(' · ') + '</span></div>'
      + '<div class="rfq-kpi"><span><b>' + n + '</b>' + esc(T('البنود')) + '</span><span><b>' + j.nv + '</b>' + esc(T('مورد مرشّح')) + '</span>' + (miss ? '<span class="rfq-warn"><b>' + miss + '</b>' + esc(T('بلا مورد')) + '</span>' : '') + '</div></div>'
      + '<p class="rfq-hint">' + esc(T('اختر لكل بند الشركات التي سيصلها الطلب. كل شركة تصلها رسالة مستقلة بالبنود المطلوبة منها فقط.')) + '</p>';
    h += '<ol class="rfq-items">' + j.items.map(function (it, i) {
      return '<li data-item="' + i + '"><span class="rfq-n">' + (i + 1) + '</span><div class="min-w-0 flex-1"><div class="rfq-it"><b dir="auto">' + esc(it.item) + '</b>' + (it.qty ? '<span class="rfq-q">× ' + esc(it.qty) + '</span>' : '') + '</div>'
        + (it.spec ? '<p dir="auto">' + esc(it.spec) + '</p>' : '')
        + (it.services.length ? '<div class="rfq-svc">' + it.services.map(function (x) { return '<span>' + esc(x) + '</span>'; }).join('') + '</div>' : '')
        + (it.vendors.length ? '<div class="rfq-clh"><span data-cnt></span><button type="button" data-all="' + i + '">' + esc(T('اختر الكل')) + '</button><button type="button" data-none="' + i + '">' + esc(T('إلغاء الاختيار')) + '</button></div>' : '')
        + '<div class="rfq-cl" data-list="' + i + '">' + (it.vendors.length ? list(it, i) : '<span class="rfq-none">' + esc(T('لا يوجد مورد مسجّل لهذا البند بعد')) + '</span>') + '</div></div></li>';
    }).join('') + '</ol>';
    res.innerHTML = h; nx.hidden = true; go.hidden = false; back.hidden = false; back.textContent = T('ملف آخر'); setStep(1); updGo();
  }
  res.addEventListener('change', function (e) {
    var c = e.target.closest('input[data-cid]'); if (c) { var k = c.dataset.it; sel[k] = sel[k] || {}; sel[k][c.dataset.cid] = c.checked; c.closest('.rfq-row').classList.toggle('on', c.checked); updGo(); return; }
    var sn = e.target.closest('input[name=rfq-snd]'); if (sn) return updSend();
  });
  res.addEventListener('click', function (e) {
    var o = e.target.closest('[data-open]'); if (o) { e.preventDefault(); e.stopPropagation(); if (window.vdOpen) window.vdOpen(+o.dataset.open); return; }
    var m = e.target.closest('[data-more]'); if (m) { var i = +m.dataset.more; m.parentNode.innerHTML = list(J.items[i], i, true); return; }
    var al = e.target.closest('[data-all],[data-none]'); if (al) { var ix = +(al.dataset.all != null ? al.dataset.all : al.dataset.none), on = al.dataset.all != null; sel[ix] = {};
      if (on) J.items[ix].vendors.forEach(function (v) { sel[ix][v.id] = true; (v.dists || []).forEach(function (x) { sel[ix][x.id] = true; }); });
      res.querySelector('[data-list="' + ix + '"]').innerHTML = list(J.items[ix], ix, on); updGo(); return; }
    var a = e.target.closest('[data-act]'); if (a) act(a, e);
  });
  function preselect() { J.items.forEach(function (it, i) { sel[i] = {}; var br = it.vendors.filter(function (v) { return v.brand; });
    var pk = br.length ? br : it.vendors.filter(function (v) { return v.status === 'active' && v.reach; }).slice(0, 3); pk.forEach(function (v) { sel[i][v.id] = true; }); }); }
  nx.addEventListener('click', function () {
    if (!f.files[0]) return; nx.disabled = true; up.hidden = true; res.hidden = false; d.classList.add('rfq-wide'); setStep(1);
    var file = f.files[0];
    /* PDF والصور: نستخرج النص في المتصفح أولًا (PDF.js + OCR) بالأداة نفسها في قاعدة المعرفة، دون ذكاء اصطناعي */
    var local = (window.extractText && /\.(pdf|png|jpe?g|webp|bmp)$/i.test(file.name))
      ? (loading(T('نقرأ الملف…'), ''), Promise.race([window.extractText(file, function (p, kind) { var b = res.querySelector('.rfq-load b'); if (b) b.textContent = (kind === 'ocr' ? T('نقرأ النص من الصور…') : T('نقرأ الملف…')) + ' ' + Math.round(p * 100) + '%'; }),
          new Promise(function (r) { setTimeout(function () { r(null); }, 180000); })]).catch(function () { return null; }))
      : Promise.resolve(null);
    local.then(function (x) { loading(T('نحلّل الملف ونطابق بنوده مع مورديك…'), T('قد يستغرق ذلك حتى دقيقة.'));
      var o = { action: 'rfq_analyze' }; if (x && x.text) { o.client_text = x.text; o.client_method = x.method || 'browser'; }
      return post(o, file); }).then(function (j) { if (!j.ok) throw new Error(j.error || T('تعذّر تحليل الملف.')); J = j; preselect(); drawItems(); })
      .catch(function (e) { res.innerHTML = '<div class="rfq-err">' + esc(e.message || T('تعذّر تحليل الملف.')) + '</div>'; back.hidden = false; nx.hidden = true; });
  });
  /* ---------- الخطوة 3: معاينة رسالة لكل شركة ---------- */
  function itemsOf(id) { var out = []; J.items.forEach(function (it, i) { if (sel[i] && sel[i][id]) out.push({ item: it.item, qty: it.qty, spec: it.spec }); }); return out; }
  function sign() { return 'Best regards,\n' + (V.me || '') + (V.ws ? '\n' + V.ws : ''); } // الرسائل للموردين بالإنجليزية دائمًا
  function intro() { return 'Greetings,\n\nKindly provide us with your best quotation for the items listed in the table below and in the attached files, including unit price, delivery lead time, warranty and quotation validity.' + (J.deadline ? '\nWe would appreciate receiving your offer by: ' + J.deadline + '.' : ''); }
  function greet(n) { return 'Dear ' + n + ' Team,'; }
  function attChip(a, on, scope, cid) { return '<span class="rfq-at' + (on ? '' : ' off') + '">' + (scope === 'g-toggle' ? '<input type="checkbox" data-act="tog" data-cid="' + cid + '" data-tok="' + a.tok + '"' + (on ? ' checked' : '') + '>' : '📎') + '<bdi dir="ltr">' + esc(a.name) + '</bdi><small>' + kb(a.size) + '</small>'
      + (scope === 'g' ? '<button type="button" data-act="rmg" data-tok="' + a.tok + '" aria-label="×">×</button>' : scope === 'own' ? '<button type="button" data-act="rmo" data-cid="' + cid + '" data-tok="' + a.tok + '" aria-label="×">×</button>' : '') + '</span>'; }
  function drawG() { $('rfq-gatt').innerHTML = G.atts.map(function (a) { return attChip(a, true, 'g'); }).join('') + '<button type="button" class="rfq-add" data-act="addg">+ ' + esc(T('أضف مرفقًا للجميع')) + '</button>'; }
  function cardAtt(id) { var c = C[id]; return G.atts.map(function (a) { return attChip(a, !c.off[a.tok], 'g-toggle', id); }).join('') + c.own.map(function (a) { return attChip(a, true, 'own', id); }).join('') + '<button type="button" class="rfq-add" data-act="addo" data-cid="' + id + '">+ ' + esc(T('مرفق لهذه الشركة فقط')) + '</button>'; }
  function card(id, open) { var c = C[id], it = itemsOf(id);
    var na = G.atts.filter(function (a) { return !c.off[a.tok]; }).length + c.own.length;
    return '<details class="rfq-mail' + (c.to.length ? '' : ' rfq-mail-x') + '" data-card="' + id + '"' + (open ? ' open' : '') + '><summary><span class="rfq-mail-h"><i class="rfq-dot"></i><b>' + esc(c.name) + '</b><small>' + esc(nItems(it.length)) + (na ? ' · 📎 ' + na : '') + '</small>' + (c.to.length ? '<bdi dir="ltr" class="rfq-mail-to">' + esc(c.to.join(', ')) + '</bdi>' : '<span class="rfq-tag rfq-tag-x">' + esc(T('لا يوجد إيميل')) + '</span>') + '</span></summary>'
      + '<div class="rfq-mail-b"><label class="rfq-lb">' + esc(T('المستلم')) + '<input class="rfq-in" dir="ltr" data-f="to" data-cid="' + id + '" value="' + esc(c.to.join(', ')) + '" placeholder="name@company.com"></label>'
      + '<label class="rfq-lb">' + esc(T('عنوان الرسالة')) + '<input class="rfq-in" dir="auto" data-f="subject" dir="auto" data-cid="' + id + '" value="' + esc(c.subject) + '"></label>'
      + '<label class="rfq-lb">' + esc(T('نص الرسالة')) + '<textarea class="rfq-in" rows="6" dir="auto" data-f="body" dir="auto" data-cid="' + id + '">' + esc(c.body) + '</textarea></label>'
      + '<div class="rfq-tbl" dir="ltr"><table><tr><th>#</th><th>Item</th><th>Qty</th></tr>' + it.map(function (x, k) { return '<tr><td>' + (k + 1) + '</td><td dir="auto">' + esc(x.item) + (x.spec ? '<small>' + esc(x.spec) + '</small>' : '') + '</td><td>' + esc(x.qty) + '</td></tr>'; }).join('') + '</table></div>'
      + '<label class="rfq-lb">' + esc(T('النص الختامي')) + (c.fEd ? ' <button type="button" class="rfq-lnk" data-act="useg" data-cid="' + id + '">' + esc(T('استخدم النص العام')) + '</button>' : '') + '<textarea class="rfq-in" rows="3" dir="auto" data-f="footer" dir="auto" data-cid="' + id + '">' + esc(c.footer) + '</textarea></label>'
      + '<div class="rfq-lb">' + esc(T('المرفقات')) + '<div class="rfq-atts" data-atts="' + id + '">' + cardAtt(id) + '</div></div></div></details>'; }
  function canSend() { return order.filter(function (id) { return C[id].to.length; }).length; }
  function updSend() { var n = canSend(), s = res.querySelector('input[name=rfq-snd]:checked'), x = order.length - n; go.textContent = T('أرسل الرسائل') + ' (' + n + ')'; go.disabled = !n || !s;
    meta.innerHTML = '<b>' + esc(nMsgs(n)) + '</b>' + (x ? ' · <em>' + x + ' ' + esc(T('بلا إيميل ولن تُرسل')) + '</em>' : ''); }
  function prep() {
    var ids = chosen(); if (!ids.length) return; step = 'prep'; go.disabled = true; loading(T('نجهّز الرسائل…'));
    post({ action: 'rfq_prep', ids: ids }).then(function (j) {
      if (!j.ok) throw new Error(j.error || T('حدثت مشكلة.')); senders = j.senders || {}; links = j;
      if (!G) G = { atts: J.tok ? [{ tok: J.tok, name: J.file, size: J.size || 0 }] : [], footer: sign() };
      order = []; j.companies.forEach(function (co) { order.push(co.id); if (!C[co.id]) C[co.id] = { name: co.name, to: co.emails, subject: 'Request for Quotation' + (J.title ? ': ' + J.title : ''), body: greet(co.name) + '\n\n' + intro(), footer: G.footer, fEd: false, off: {}, own: [] }; else C[co.id].name = co.name; });
      order.sort(function (a, x) { return (C[x].to.length ? 1 : 0) - (C[a].to.length ? 1 : 0); });
      var s = senders, opt = function (k, name, mail, ck, url) { return mail ? '<label class="rfq-snd"><input type="radio" name="rfq-snd" value="' + k + '"' + (ck ? ' checked' : '') + '><span><b>' + esc(name) + '</b><small dir="ltr">' + esc(mail) + '</small></span></label>'
          : '<div class="rfq-snd rfq-snd-off"><input type="radio" disabled><span><b>' + esc(name) + '</b><small>' + esc(T('غير مربوط')) + ' · <a href="' + esc(url) + '">' + esc(T('اربطه')) + '</a></small></span></div>'; };
      var opts = (s.company || s.personal) ? opt('company', T('إيميل الشركة'), s.company, !s.personal, j.connect) + opt('personal', T('إيميلي الشخصي'), s.personal, !!s.personal, j.account) : '';
      var noMail = order.filter(function (id) { return !C[id].to.length; }).length;
      var h = '<div class="rfq-sec"><h3>' + esc(T('الإرسال من')) + '</h3>' + (opts ? '<div class="rfq-snds">' + opts + '</div>' : '<div class="rfq-err">' + esc(T('لا يوجد إيميل مربوط للإرسال.')) + ' <a href="' + esc(j.connect) + '">' + esc(T('اربط إيميل الشركة من التكاملات')) + '</a> · <a href="' + esc(j.account) + '">' + esc(T('أو إيميلك من «حسابي»')) + '</a></div>') + '</div>';
      h += '<div class="rfq-sec rfq-glob"><div class="rfq-sec-h"><h3>' + esc(T('للجميع')) + '</h3><button type="button" class="btn-ghost rfq-ai" data-act="ai">✦ ' + esc(T('صياغة بالذكاء الاصطناعي')) + '</button></div>'
        + '<div class="rfq-lb">' + esc(T('مرفقات لكل الرسائل')) + '<div class="rfq-atts" id="rfq-gatt"></div></div>'
        + '<label class="rfq-lb">' + esc(T('نص يُضاف في آخر كل الرسائل')) + '<textarea class="rfq-in" rows="3" dir="auto" id="rfq-gfoot" dir="auto">' + esc(G.footer) + '</textarea></label></div>';
      h += '<div class="rfq-sec"><h3>' + esc(T('رسالة لكل شركة')) + ' <small>' + order.length + (noMail ? ' · ' + noMail + ' ' + esc(T('بلا إيميل')) : '') + '</small></h3><p class="rfq-hint">' + esc(T('كل شركة تصلها رسالة مستقلة بالبنود المطلوبة منها فقط. يمكنك تعديل أي رسالة أو مرفقاتها أو نصها الختامي.')) + '</p>'
        + order.map(function (id, k) { return card(id, k === 0); }).join('') + '</div>';
      res.innerHTML = h; drawG(); back.textContent = T('رجوع'); setStep(2); updSend();
    }).catch(function (e) { drawItems(); fail(e.message); });
  }
  res.addEventListener('input', function (e) {
    var t = e.target; if (t.id === 'rfq-gfoot') { G.footer = t.value; order.forEach(function (id) { if (!C[id].fEd) { C[id].footer = G.footer; var x = res.querySelector('[data-f=footer][data-cid="' + id + '"]'); if (x) x.value = G.footer; } }); return; }
    var fd = t.dataset.f, id = t.dataset.cid; if (!fd || !C[id]) return; var c = C[id];
    if (fd === 'to') { c.to = t.value.split(/[,;\s]+/).map(function (x) { return x.trim().toLowerCase(); }).filter(function (x) { return /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(x); }); var cd = res.querySelector('[data-card="' + id + '"]'), h = cd && cd.querySelector('.rfq-mail-to'); if (h) h.textContent = c.to.join(', '); if (cd) cd.classList.toggle('rfq-mail-x', !c.to.length); updSend(); }
    else if (fd === 'footer') { c.footer = t.value; if (!c.fEd) { c.fEd = true; refresh(id); } }
    else c[fd] = t.value;
  });
  function refresh(id) { var el = res.querySelector('[data-card="' + id + '"]'); if (!el) return; var op = el.open, foc = document.activeElement && document.activeElement.dataset ? document.activeElement.dataset.f : null;
    el.outerHTML = card(id, op); if (foc) { var x = res.querySelector('[data-card="' + id + '"] [data-f="' + foc + '"]'); if (x) { x.focus(); var L = x.value.length; try { x.setSelectionRange(L, L); } catch (er) {} } } }
  function upload(file, cb) { var w = document.createElement('span'); w.className = 'rfq-at'; w.textContent = T('نرفع…') + ' ' + file.name; return post({ action: 'rfq_att' }, file).then(function (j) { if (!j.ok) throw new Error(j.error); cb({ tok: j.tok, name: j.name, size: j.size }); }).catch(function (e) { fail(e.message || T('تعذّر رفع الملف.')); }); }
  picker.addEventListener('change', function () { var fl = picker.files[0], who = pickFor; picker.value = ''; if (!fl) return;
    upload(fl, function (a) { if (who === 'g') { G.atts.push(a); drawG(); order.forEach(function (id) { var x = res.querySelector('[data-atts="' + id + '"]'); if (x) x.innerHTML = cardAtt(id); }); } else { C[who].own.push(a); var x = res.querySelector('[data-atts="' + who + '"]'); if (x) x.innerHTML = cardAtt(who); } }); });
  function act(a, e) { var k = a.dataset.act, id = a.dataset.cid;
    if (k === 'retry') return retry();
    if (k === 'addg' || k === 'addo') { pickFor = k === 'addg' ? 'g' : id; picker.click(); return; }
    if (k === 'rmg') { G.atts = G.atts.filter(function (x) { return x.tok !== a.dataset.tok; }); drawG(); order.forEach(function (i) { var x = res.querySelector('[data-atts="' + i + '"]'); if (x) x.innerHTML = cardAtt(i); }); return; }
    if (k === 'rmo') { C[id].own = C[id].own.filter(function (x) { return x.tok !== a.dataset.tok; }); res.querySelector('[data-atts="' + id + '"]').innerHTML = cardAtt(id); return; }
    if (k === 'tog') { C[id].off[a.dataset.tok] = !a.checked; a.closest('.rfq-at').classList.toggle('off', !a.checked); return; }
    if (k === 'useg') { e.preventDefault(); C[id].footer = G.footer; C[id].fEd = false; refresh(id); return; }
    if (k === 'ai') { a.disabled = true; var o = a.textContent; a.textContent = T('نصيغ…');
      post({ action: 'rfq_draft', title: J.title || '', client: J.client || '', deadline: J.deadline || '', lang: 'en', items: J.items.map(function (x) { return x.item + (x.qty ? ' × ' + x.qty : ''); }).join('; ') })
        .then(function (j) { if (!j.ok) throw new Error(j.error); order.forEach(function (i) { if (j.subject) C[i].subject = j.subject; C[i].body = greet(C[i].name) + '\n\n' + j.body; refresh(i); }); })
        .catch(function (er) { fail(er.message || T('حدثت مشكلة.')); }).then(function () { a.disabled = false; a.textContent = o; }); }
  }
  go.addEventListener('click', function () { if (step === 'items') return prep(); if (step === 'prep') return send(); });
  function send() {
    var sn = res.querySelector('input[name=rfq-snd]:checked'); if (!sn) return; sendWith = sn.value;
    plan = order.filter(function (id) { return C[id].to.length; }).map(function (id) { var c = C[id]; return { id: id, name: c.name, to: c.to, subject: c.subject, body: c.body, footer: c.footer, items: itemsOf(id), atts: G.atts.filter(function (a) { return !c.off[a.tok]; }).map(function (a) { return a.tok; }).concat(c.own.map(function (a) { return a.tok; })) }; });
    if (!plan.length) return; step = 'sending'; busy = true; go.disabled = true; back.hidden = true; setStep(3); meta.textContent = '';
    res.innerHTML = '<div class="rfq-prog"><div class="rfq-prog-h"><b id="rfq-pt">' + esc(T('نرسل الرسائل…')) + '</b><span id="rfq-pn" dir="ltr">0 / ' + plan.length + '</span></div><div class="rfq-bar"><i id="rfq-pb"></i></div></div>'
      + '<ul class="rfq-rc">' + plan.map(function (p) { return '<li data-pr="' + p.id + '" class="wait"><div class="rfq-rc-h"><span class="rfq-ps"></span><b>' + esc(p.name) + '</b><small>' + esc(nItems(p.items.length)) + '</small></div><span class="rfq-pm" dir="ltr">' + esc(p.to.join(', ')) + '</span></li>'; }).join('') + '</ul><div id="rfq-after"></div>';
    var body = { action: 'rfq_begin', sender: sendWith, total: plan.length, title: J.title || '', client: J.client || '', deadline: J.deadline || '', file_tok: J.tok || '', items: JSON.stringify(J.items.map(function (x) { return { item: x.item, qty: x.qty, spec: x.spec }; })) };
    (rid ? Promise.resolve({ ok: true, id: rid }) : post(body)).then(function (j) { if (!j.ok) throw new Error(j.error || T('حدثت مشكلة.')); rid = j.id; return run(plan); })
      .catch(function (e) { busy = false; errMsg = e.message || T('حدثت مشكلة.'); finish(); });
  }
  var R0 = {}, errMsg = '';
  function run(list) {
    var i = 0, ok = 0;
    function mark(p, r) { R0[p.id] = r; var li = res.querySelector('[data-pr="' + p.id + '"]'); if (!li) return; li.className = r.ok ? 'ok' : 'bad';
      li.querySelector('.rfq-pm').innerHTML = r.ok ? esc((r.to || p.to).join(', ')) + (r.atts ? ' · 📎 ' + r.atts : '') : '<span class="rfq-pe" dir="auto">' + esc(r.error || T('تعذّر الإرسال')) + '</span>'; }
    function next() {
      var done = Object.keys(R0).filter(function (k) { return R0[k] && R0[k].ok; }).length;
      res.querySelector('#rfq-pn').textContent = done + ' / ' + plan.length; res.querySelector('#rfq-pb').style.width = Math.round(100 * done / plan.length) + '%';
      if (i >= list.length) return finish();
      var p = list[i++], li = res.querySelector('[data-pr="' + p.id + '"]'); if (li) li.className = 'run';
      return post({ action: 'rfq_send_one', rfq_id: rid, sender: sendWith, p: JSON.stringify(p) }).then(function (j) { mark(p, j.ok ? j.r : { ok: false, error: j.error }); }, function () { mark(p, { ok: false, error: T('تعذّر الاتصال، أعد المحاولة.') }); }).then(next);
    }
    return next();
  }
  function finish() {
    busy = false; var bad = plan.filter(function (p) { return !(R0[p.id] && R0[p.id].ok); }), okN = plan.length - bad.length;
    post({ action: 'rfq_finish', rfq_id: rid }).then(function (j) { if (j && j.kept === false) rid = 0; draw(); }, draw);
    function draw() {
      var t = res.querySelector('#rfq-pt'); if (t) t.innerHTML = okN ? esc(T('أُرسلت')) + ' <bdi dir="ltr">' + okN + ' / ' + plan.length + '</bdi>' : esc(T('لم تُرسل أي رسالة'));
      var pg = res.querySelector('.rfq-prog'); if (pg) pg.classList.add(bad.length ? (okN ? 'part' : 'fail') : 'done');
      res.querySelector('#rfq-after').innerHTML = (errMsg ? '<div class="rfq-err">' + esc(errMsg) + '</div>' : '') + '<div class="rfq-after">' + (bad.length ? '<button type="button" class="btn-primary" data-act="retry">' + esc(T('أعد إرسال ما تعذّر')) + ' (' + bad.length + ')</button>' : '')
        + (rid && okN ? '<button type="button" class="btn-ghost" data-rfqh-open="' + rid + '">' + esc(T('عرض في التسعيرات السابقة')) + '</button>' : '') + '</div>';
      setStep(3, !bad.length); go.hidden = true; back.hidden = false; back.disabled = false; back.textContent = T('طلب جديد'); step = 'end'; errMsg = ''; if (cls) cls.textContent = T('إغلاق');
    }
  }
  function retry() { var bad = plan.filter(function (p) { return !(R0[p.id] && R0[p.id].ok); }); if (!bad.length) return; busy = true; back.hidden = true; step = 'sending'; setStep(3);
    errMsg = ''; res.querySelector('#rfq-after').innerHTML = ''; var pg = res.querySelector('.rfq-prog'); if (pg) pg.className = 'rfq-prog'; res.querySelector('#rfq-pt').textContent = T('نرسل الرسائل…');
    (rid ? Promise.resolve() : post({ action: 'rfq_begin', sender: sendWith, total: plan.length, title: J.title || '', client: J.client || '', deadline: J.deadline || '', file_tok: J.tok || '', items: JSON.stringify(J.items.map(function (x) { return { item: x.item, qty: x.qty, spec: x.spec }; })) }).then(function (j) { if (!j.ok) throw new Error(j.error || T('حدثت مشكلة.')); rid = j.id; }))
      .then(function () { return run(bad); }).catch(function (e) { busy = false; errMsg = e.message || T('حدثت مشكلة.'); finish(); }); }
  back.addEventListener('click', function (e) { if (step === 'end') { e.stopImmediatePropagation(); reset(); } }, true);
})();


/* التسعيرات السابقة: سجل طلبات التسعير المرسلة مع حالتها وتفاصيلها */
(function () {
  var d = document.getElementById('vd-rfqh'), b = document.getElementById('vd-rfqh-btn'); if (!d || !b) return;
  var V = window.VD || {}, R = V.R || {}, T = function (k) { return R[k] || k; }, body = document.getElementById('rfqh-body');
  var esc = function (x) { return String(x == null ? '' : x).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var ST = { waiting: T('بانتظار الردود'), quoted: T('وصلت عروض'), won: T('تمت الترسية'), lost: T('لم تُرسَ'), closed: T('مغلق') };
  var lang = document.documentElement.lang || 'ar', list = [], q = '', fs = '', cur = null;
  var dt = function (s) { var x = new Date(String(s).replace(' ', 'T') + 'Z'); return isNaN(x) ? s : x.toLocaleDateString(lang, { day: 'numeric', month: 'short', year: 'numeric' }) + ' · ' + x.toLocaleTimeString(lang, { hour: '2-digit', minute: '2-digit' }); };
  var pill = function (st) { return '<span class="rfqh-st rfqh-st-' + esc(st) + '">' + esc(ST[st] || st) + '</span>'; };
  function api(qs) { return fetch(V.url + (V.url.indexOf('?') < 0 ? '?' : '&') + qs, { credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function post(o) { var fd = new FormData(); fd.append('_csrf', V.csrf); Object.keys(o).forEach(function (k) { fd.append(k, o[k]); }); return fetch(V.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': V.csrf } }).then(function (r) { return r.json(); }); }
  function sk() { body.innerHTML = '<div class="rfqh-sk"></div><div class="rfqh-sk"></div><div class="rfqh-sk"></div>'; }
  function err() { body.innerHTML = '<div class="rfqh-empty"><b>' + esc(T('تعذّر التحميل.')) + '</b><button type="button" class="btn-ghost" data-rfqh-retry>' + esc(T('حاول مرة أخرى')) + '</button></div>'; }
  function load(then) { sk(); api('ajax=rfqs').then(function (j) { if (!j.ok) throw 0; list = j.items; if (then) then(); else drawList(); }).catch(err); }
  function drawList() {
    cur = null;
    if (!list.length) { body.innerHTML = '<div class="rfqh-empty"><span class="rfqh-empty-ic">📄</span><b>' + esc(T('لا توجد تسعيرات سابقة بعد')) + '</b><span>' + esc(T('أرسل أول طلب تسعير من زر «تسعير RFQ»، وسيظهر هنا.')) + '</span></div>'; return; }
    var cnt = {}; list.forEach(function (r) { cnt[r.status] = (cnt[r.status] || 0) + 1; });
    var h = '<div class="rfqh-tools"><label class="rfqh-q"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input type="search" id="rfqh-q" placeholder="' + esc(T('ابحث بعنوان الطلب أو العميل أو الشركة')) + '" value="' + esc(q) + '"></label>'
      + '<div class="rfqh-chips"><button type="button" data-fs=""' + (fs === '' ? ' class="on"' : '') + '>' + esc(T('كل الحالات')) + ' <b>' + list.length + '</b></button>'
      + Object.keys(ST).filter(function (k) { return cnt[k]; }).map(function (k) { return '<button type="button" data-fs="' + k + '"' + (fs === k ? ' class="on"' : '') + '>' + esc(ST[k]) + ' <b>' + cnt[k] + '</b></button>'; }).join('') + '</div></div><div id="rfqh-list"></div>';
    body.innerHTML = h; rows();
    document.getElementById('rfqh-q').addEventListener('input', function (e) { q = e.target.value; rows(); });
  }
  function rows() {
    var t = q.trim().toLowerCase(), box = document.getElementById('rfqh-list'); if (!box) return;
    var it = list.filter(function (r) { return (!fs || r.status === fs) && (!t || [r.title, r.client, r.file, r.by].concat(r.cos).join(' ').toLowerCase().indexOf(t) >= 0); });
    box.innerHTML = it.length ? it.map(function (r) {
      return '<button type="button" class="rfqh-row" data-rid="' + r.id + '"><span class="rfqh-ic">RFQ</span><span class="rfqh-main"><b>' + esc(r.title || r.file || T('طلب بدون عنوان')) + '</b><small>' + (r.client ? esc(T('العميل')) + ': ' + esc(r.client) + ' · ' : '') + esc(dt(r.at)) + (r.by ? ' · ' + esc(r.by) : '') + '</small>'
        + (r.cos.length ? '<span class="rfqh-cos">' + r.cos.map(function (c) { return '<i>' + esc(c) + '</i>'; }).join('') + (r.total > r.cos.length ? '<i>+' + (r.total - r.cos.length) + '</i>' : '') + '</span>' : '') + '</span>'
        + '<span class="rfqh-side">' + pill(r.status) + '<small>' + r.items + ' ' + esc(T('بند')) + ' · ' + r.sent + '/' + r.total + ' ' + esc(T('أُرسل')) + '</small></span></button>'; }).join('') : '<div class="rfqh-empty"><b>' + esc(T('لا توجد نتائج مطابقة')) + '</b></div>';
  }
  function open1(id) {
    sk(); api('ajax=rfq&id=' + id).then(function (j) { if (!j.ok) throw 0; cur = j.r; drawOne(); }).catch(err);
  }
  function drawOne() {
    var r = cur, h = '<div class="rfqh-top"><button type="button" class="btn-ghost" data-rfqh-back>' + (document.documentElement.dir === 'rtl' ? '→ ' : '← ') + esc(T('رجوع')) + '</button>' + (r.has_file ? '<a class="btn-ghost" href="' + esc(r.dl) + '">⬇ ' + esc(T('نزّل الملف الأصلي')) + '</a>' : '') + '</div>';
    h += '<div class="rfqh-head"><div class="min-w-0"><h3>' + esc(r.title || r.file || T('طلب بدون عنوان')) + '</h3><p>' + [r.client ? esc(T('العميل')) + ': ' + esc(r.client) : '', r.deadline ? esc(T('آخر موعد')) + ': ' + esc(r.deadline) : '', esc(dt(r.at)), r.by ? esc(T('أرسله')) + ': ' + esc(r.by) : '', esc(T('المرسِل')) + ': ' + esc(r.sender === 'personal' ? T('بإيميلي الشخصي') : T('بإيميل الشركة'))].filter(Boolean).join(' · ') + '</p></div>'
      + '<label class="rfqh-stsel"><span>' + esc(T('الحالة')) + '</span><select id="rfqh-st">' + Object.keys(ST).map(function (k) { return '<option value="' + k + '"' + (k === r.status ? ' selected' : '') + '>' + esc(ST[k]) + '</option>'; }).join('') + '</select></label></div>';
    h += '<div class="rfqh-kpis"><div><b>' + r.items.length + '</b><span>' + esc(T('البنود')) + '</span></div><div><b>' + r.total + '</b><span>' + esc(T('الشركات')) + '</span></div><div><b>' + r.sent + '</b><span>' + esc(T('أُرسل')) + '</span></div></div>';
    if (r.items.length) h += '<h4 class="rfqh-h">' + esc(T('البنود')) + '</h4><div class="rfqh-tw"><table class="rfq-tbl"><tr><th>#</th><th>' + esc(T('البند')) + '</th><th>' + esc(T('الكمية')) + '</th><th>' + esc(T('المواصفات')) + '</th></tr>' + r.items.map(function (x, i) { return '<tr><td>' + (i + 1) + '</td><td>' + esc(x.item) + '</td><td>' + esc(x.qty || '—') + '</td><td>' + esc(x.spec || '—') + '</td></tr>'; }).join('') + '</table></div>';
    h += '<h4 class="rfqh-h">' + esc(T('الشركات')) + '</h4><ul class="rfqh-cl">' + r.results.map(function (c) {
      return '<li><div class="rfqh-cl-h"><b>' + esc(c.name) + '</b>' + (c.ok ? '<span class="rfq-tag rfq-tag-v">' + esc(T('أُرسل')) + '</span>' : '<span class="rfq-tag rfq-tag-x">' + esc(T('لم يُرسل')) + '</span>') + '</div>'
        + (c.to && c.to.length ? '<small>' + esc(T('أرسل إلى')) + ': <bdi dir="ltr">' + esc(c.to.join(', ')) + '</bdi></small>' : '') + (c.subject ? '<small>✉ ' + esc(c.subject) + '</small>' : '')
        + (c.items && c.items.length ? '<span class="rfqh-cos">' + c.items.map(function (x) { return '<i>' + esc(x) + '</i>'; }).join('') + '</span>' : '')
        + (c.att_names && c.att_names.length ? '<small>📎 ' + esc(c.att_names.join(' · ')) + '</small>' : '') + (!c.ok && c.error ? '<small class="rfqh-err">' + esc(c.error) + '</small>' : '') + '</li>'; }).join('') + '</ul>';
    h += '<h4 class="rfqh-h">' + esc(T('ملاحظات')) + ' <small id="rfqh-saved" hidden>✓ ' + esc(T('حُفظ')) + '</small></h4><textarea id="rfqh-note" class="rfqh-note" rows="3" placeholder="' + esc(T('اكتب ملاحظاتك عن العروض والأسعار…')) + '" dir="auto">' + esc(r.note) + '</textarea>';
    h += '<div class="rfqh-foot"><button type="button" class="rfqh-del" data-rfqh-del>' + esc(T('حذف الطلب')) + '</button></div>';
    body.innerHTML = h; body.scrollTop = 0;
    var saved = function () { var s = document.getElementById('rfqh-saved'); if (s) { s.hidden = false; setTimeout(function () { s.hidden = true; }, 1500); } };
    document.getElementById('rfqh-st').addEventListener('change', function (e) { var v = e.target.value; post({ action: 'rfq_upd', id: r.id, status: v }).then(function (j) { if (j.ok) { r.status = v; list.forEach(function (x) { if (x.id === r.id) x.status = v; }); saved(); } }); });
    var nt = document.getElementById('rfqh-note'), tm; nt.addEventListener('input', function () { clearTimeout(tm); tm = setTimeout(function () { post({ action: 'rfq_upd', id: r.id, note: nt.value }).then(function (j) { if (j.ok) { r.note = nt.value; saved(); } }); }, 700); });
  }
  body.addEventListener('click', function (e) {
    var t = e.target.closest('[data-rid],[data-fs],[data-rfqh-back],[data-rfqh-del],[data-rfqh-retry]'); if (!t) return;
    if (t.dataset.rid) return open1(t.dataset.rid);
    if (t.hasAttribute('data-fs')) { fs = t.dataset.fs; body.querySelectorAll('[data-fs]').forEach(function (x) { x.classList.toggle('on', x === t); }); return rows(); }
    if (t.hasAttribute('data-rfqh-back')) return drawList();
    if (t.hasAttribute('data-rfqh-retry')) return load();
    if (t.hasAttribute('data-rfqh-del')) { if (!cur || !confirm(T('هل تحذف هذا الطلب من السجل؟'))) return; t.disabled = true;
      post({ action: 'rfq_del', id: cur.id }).then(function (j) { if (!j.ok) { t.disabled = false; return; } list = list.filter(function (x) { return x.id !== cur.id; }); drawList(); }); }
  });
  function show(id) { if (!d.open) d.showModal(); load(id ? function () { open1(id); } : null); }
  b.addEventListener('click', function () { show(); });
  d.querySelectorAll('[data-rfqh-close]').forEach(function (x) { x.addEventListener('click', function () { d.close(); }); });
  document.addEventListener('click', function (e) { var t = e.target.closest('[data-rfqh-open]'); if (!t) return; var rq = document.getElementById('vd-rfq'); if (rq && rq.open) rq.close(); show(t.dataset.rfqhOpen); });
})();
