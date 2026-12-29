/* تأكيد داخل نافذة منبثقة من النظام بدل تنبيه المتصفح */
window.vdAsk = function (m, o) { return window.fxAsk ? fxAsk(m, o || {}) : Promise.resolve(false); };
/* عدد مع معدوده: 0 لا أشخاص، شخص واحد، شخصان، 4 أشخاص، 11 شخصًا */
window.vdN = function (n, k) { var f = ((window.VD || {}).N || {})[k]; n = +n || 0; if (!f) return String(n); if (f.length === 3) return n === 0 ? f[0] : n + ' ' + (n === 1 ? f[1] : f[2]); var h = n % 100; return n === 0 ? f[0] : n === 1 ? f[1] : n === 2 ? f[2] : n + ' ' + (h >= 3 && h <= 10 ? f[3] : h >= 11 ? f[4] : f[5]); };
/* رابط مباشر للشركة أو طلب التسعير المفتوح (#v=12 أو #r=5)، وزر الرجوع يغلق النافذة */
window.vdUrl = function (k, id) { var h = location.hash, mine = h.indexOf('#' + k + '=') === 0, base = location.pathname + location.search; if (!id) { if (mine) history.replaceState(history.state, '', base); return; } if (h === '#' + k + '=' + id) return; history[mine ? 'replaceState' : 'pushState'](history.state, '', base + '#' + k + '=' + id); };
/* الموردون: القائمة (نفس سلوك الشركات المستهدفة)، ونافذة المورد بأشخاصه */
(function () {
  var V = window.VD, root = document.getElementById('vd'), dlg = document.getElementById('vd-dlg'); if (!V || !root || !dlg) return; var L = V.L;
  var f = document.getElementById('vd-f'), pick = document.getElementById('vd-pick'), cur = 0, svcSel = [];
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
  function post(o) { var fd = new FormData(); fd.append('_csrf', V.csrf); Object.keys(o).forEach(function (k) { var v = o[k]; if (Array.isArray(v)) v.forEach(function (x) { fd.append(k + '[]', x); }); else fd.append(k, v == null ? '' : v); });
    return fetch(V.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': V.csrf } }).then(function (r) { return r.text(); }).then(function (t) { return JSON.parse(t.slice(t.indexOf('{'))); }).catch(function () { return { ok: false, net: 1, error: L.net || L.err }; }); }
  function ask(m) { return window.vdAsk(m, { danger: true }); }

  // فلتر الخدمة (شرائح) + القائمة
  var svcF = [], rev = '';
  var fRe = '', fCo = '';
  // أكثر من 75 شركة: البحث والتصفية والترتيب على الخادم، 50 شركة في كل مرة
  var remote = !!root.querySelector('[data-mk-body][data-remote]'), keepN = 0;
  function lsUrl(kind, st, page) { var u = new URL(V.url, location.href), a = { ajax: kind, k: L.k0, off: page * 50 }; if (!page && keepN) { a.n = keepN; keepN = 0; }
    if (st) { a.q = st.q; a.st = st.stat; a.so = st.sort; a.d = st.dir; a.re = fRe; a.co = fCo; if (svcF.length) a.svc = JSON.stringify(svcF); } Object.keys(a).forEach(function (k) { if (a[k]) u.searchParams.set(k, a[k]); }); return u; }
  function getJ(u) { return fetch(u, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) { return JSON.parse(t.slice(t.indexOf('{'))); }); }
  var list = window.MKList ? MKList(root, { pageSize: remote ? 0 : 25, remote: remote ? function (st, page) { return getJ(lsUrl('rows', st, page)); } : null, onOpen: function (r) { open(+r.dataset.id); }, extra: function (r) { var d = r.dataset; if (fRe === 'em' && d.em !== '1') return false; if (fRe === 'ph' && d.ph !== '1') return false; if (fRe === 'no' && (d.em === '1' || d.ph === '1')) return false; if (fCo && d.co !== fCo) return false; return !svcF.length || svcF.some(function (x) { return (d.svc || '').indexOf('|' + x + '|') >= 0; }); } }) : null;
  var ms = document.getElementById('vd-ms');
  if (ms) { var pop = document.getElementById('vd-ms-pop'), btn = document.getElementById('vd-ms-btn'), nEl = document.getElementById('vd-ms-n'), qi = pop.querySelector('input[type=search]');
    function sync() { svcF = [].slice.call(pop.querySelectorAll('.vd-ms-list input:checked')).map(function (c) { return c.value; }); nEl.textContent = svcF.length; nEl.classList.toggle('hidden', !svcF.length); if (list && list.apply) list.apply(); }
    btn.onclick = function (e) { e.stopPropagation(); pop.classList.toggle('hidden'); btn.setAttribute('aria-expanded', String(!pop.classList.contains('hidden'))); if (!pop.classList.contains('hidden')) qi.focus(); };
    pop.addEventListener('change', sync);
    qi.addEventListener('input', function () { var v = qi.value.trim().toLowerCase(); pop.querySelectorAll('.vd-ms-list label').forEach(function (l) { l.style.display = !v || l.dataset.t.indexOf(v) >= 0 ? '' : 'none'; }); });
    pop.querySelector('[data-ms-clear]').onclick = function () { pop.querySelectorAll('.vd-ms-list input').forEach(function (c) { c.checked = false; }); sync(); };
    pop.querySelector('[data-ms-done]').onclick = function () { shut(true); };
    function shut(back) { if (pop.classList.contains('hidden')) return; pop.classList.add('hidden'); btn.setAttribute('aria-expanded', 'false'); if (back) btn.focus(); }
    document.addEventListener('click', function (e) { if (!ms.contains(e.target)) shut(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') shut(true); }); }

  // تغطية الخدمات: الضغط على خدمة يفلتر بها
  var cov = document.getElementById('vd-cov');
  if (cov) cov.addEventListener('click', function (e) { var b = e.target.closest('[data-cov]'); if (!b) return; var pop = document.getElementById('vd-ms-pop');
    if (pop) { pop.querySelectorAll('.vd-ms-list input').forEach(function (c) { c.checked = c.value === b.dataset.cov; }); pop.dispatchEvent(new Event('change', { bubbles: true })); }
    if (b.classList.contains('none') && V.edit) { openNew(); svcSel = [V.kb.filter(function (k) { return k.toLowerCase() === b.dataset.cov; })[0] || b.dataset.cov]; drawPick(); } });
  // عرض جدول / بطاقات
  var vw = root.querySelector('.vd-view');
  ['vd-f-reach', 'vd-f-co'].forEach(function (id) { var el = document.getElementById(id); if (el) el.addEventListener('change', function () { if (id === 'vd-f-reach') fRe = el.value; else fCo = el.value; el.toggleAttribute('data-on', !!el.value); if (list) list.apply(); }); });
  (function () { var h = document.getElementById('vd-nonehint'); if (!h) return; root.addEventListener('click', function (e) { if (!e.target.closest('[data-mk-stat]')) return; setTimeout(function () { var b = root.querySelector('[data-mk-stat="none"]'); h.hidden = !(b && b.classList.contains('mk-on')); }, 0); }); })();
  // حالة بطاقات الأرقام وعناوين الأعمدة لقارئ الشاشة، والترتيب بلوحة المفاتيح
  root.addEventListener('click', function (e) { if (e.target.closest('[data-mk-stat]')) setTimeout(function () { root.querySelectorAll('[data-mk-stat]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.classList.contains('mk-on'))); }); }, 0); if (e.target.closest('[data-xl-open]')) { var xb = document.getElementById('vd-xl-btn'); if (xb) xb.click(); } });
  root.querySelectorAll('.mk-head [data-mk-sort]').forEach(function (h) { h.tabIndex = 0; h.setAttribute('role', 'button'); h.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); h.click(); } }); });
  function setView(v) { root.classList.toggle('vd-cards', v === 'cards'); vw.querySelectorAll('[data-view]').forEach(function (b) { b.classList.toggle('on', b.dataset.view === v); b.setAttribute('aria-pressed', String(b.dataset.view === v)); }); try { localStorage.setItem('vd-view', v); } catch (e) {} }
  if (vw) { vw.addEventListener('click', function (e) { var b = e.target.closest('[data-view]'); if (b) setView(b.dataset.view); }); try { if (localStorage.getItem('vd-view') === 'cards') setView('cards'); } catch (e) {} }

  // اختيار الخدمات داخل النافذة: قائمة منسدلة متعددة الاختيار مع بحث
  var pkBox = document.getElementById('vd-pk-box'), pkPop = document.getElementById('vd-pk-pop'), pkList = document.getElementById('vd-pk-list'), pkQ = document.getElementById('vd-svc-new'), pkAdd = document.getElementById('vd-svc-add');
  function allSvc() { var a = V.kb.slice(); svcSel.forEach(function (s) { if (a.indexOf(s) < 0) a.push(s); }); return a; }
  function drawPick() {
    pick.innerHTML = svcSel.map(function (s) { return '<i>' + esc(s) + '<button type="button" data-x="' + esc(s) + '" aria-label="' + esc((L.rmSvc || '%s').replace('%s', s)) + '">×</button></i>'; }).join('');
    pkBox.classList.toggle('has', svcSel.length > 0);
    var v = (pkQ.value || '').trim(), lv = v.toLowerCase();
    pkList.innerHTML = allSvc().filter(function (s) { return !lv || s.toLowerCase().indexOf(lv) >= 0; }).map(function (s) { return '<label><input type="checkbox" value="' + esc(s) + '"' + (svcSel.indexOf(s) >= 0 ? ' checked' : '') + '><span>' + esc(s) + '</span></label>'; }).join('');
    var exists = allSvc().some(function (s) { return s.toLowerCase() === lv; });
    pkAdd.classList.toggle('hidden', !v || exists); pkAdd.textContent = '+ ' + v;
  }
  pkBox.addEventListener('click', function (e) { var x = e.target.closest('[data-x]'); if (x) { e.stopPropagation(); svcSel.splice(svcSel.indexOf(x.dataset.x), 1); drawPick(); mark(); return; } pkShow(pkPop.classList.contains('hidden')); });
  function pkShow(on) { pkPop.classList.toggle('hidden', !on); pkBox.setAttribute('aria-expanded', String(on)); if (on) pkQ.focus(); }
  pkBox.addEventListener('keydown', function (e) { if (e.target === pkBox && (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown')) { e.preventDefault(); pkShow(true); } });
  pkList.addEventListener('change', function (e) { var c = e.target; if (c.checked) { if (svcSel.indexOf(c.value) < 0) svcSel.push(c.value); } else svcSel.splice(svcSel.indexOf(c.value), 1); drawPick(); });
  function addSvc() { var v = pkQ.value.trim(); if (!v) return; var hit = allSvc().filter(function (s) { return s.toLowerCase() === v.toLowerCase(); })[0] || v; if (svcSel.indexOf(hit) < 0) svcSel.push(hit); pkQ.value = ''; drawPick(); mark(); }
  pkAdd.onclick = addSvc; pkQ.addEventListener('input', drawPick);
  pkQ.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); addSvc(); } if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); pkShow(false); pkBox.focus(); } });
  dlg.addEventListener('click', function (e) { if (!document.getElementById('vd-pk').contains(e.target) && !pkPop.classList.contains('hidden')) pkShow(false); });
  // التقييم
  var stars = document.getElementById('vd-stars');
  function drawStars(n) { f.rating.value = n; stars.querySelectorAll('[data-r]').forEach(function (b) { b.classList.toggle('on', +b.dataset.r <= n); b.setAttribute('aria-pressed', String(+b.dataset.r === +n)); }); }
  stars.addEventListener('click', function (e) { var b = e.target.closest('[data-r]'); if (b) { drawStars(+b.dataset.r === +f.rating.value ? 0 : +b.dataset.r); mark(); } });

  (function () { var kp = document.getElementById('vd-kp'), hb = document.getElementById('vd-t').parentNode; hb.appendChild(kp); kp.classList.add('in-head');
    var hd = dlg.querySelector('.mk-dlg-head'); if (window.ResizeObserver) new ResizeObserver(function () { dlg.style.setProperty('--vdh', hd.offsetHeight + 'px'); }).observe(hd); })();
  // الشعار فوق الحرف الأول، ويبقى الحرف إن لم يوجد شعار
  function lgo(d) { return d && d.id && d.domain ? '<img class="co-lg" src="' + esc(V.url + '&ajax=logo&id=' + d.id) + '" alt="" loading="lazy" onload="this.parentNode.classList.add(\'has-lg\')" onerror="this.remove()">' : ''; }
  function head(v) { var av = document.getElementById('vd-av'), n = (v && v.name) || L.new;
    av.classList.remove('has-lg'); av.innerHTML = esc(n.slice(0, 1).toUpperCase()) + lgo(v);
    document.getElementById('vd-t').textContent = n; document.getElementById('vd-sub').textContent = v ? [v.domain, [v.city, v.cn || v.country].filter(Boolean).join(L.sep || '، ')].filter(Boolean).join(' · ') : ''; }
  // الأشخاص: بطاقة لكل شخص بأزرار واتساب وإيميل واتصال، ونموذج إضافة (يكفي الإيميل أو الرقم)
  var PCOL = ['#16a34a', '#2563eb', '#9333ea', '#ea580c', '#0891b2', '#db2777', '#4f46e5', '#ca8a04'];
  function pcol(t) { var h = 0; t = String(t || ''); for (var i = 0; i < t.length; i++) h = (h * 31 + t.charCodeAt(i)) >>> 0; return PCOL[h % PCOL.length]; }
  function pini(n) { var p = String(n || '?').trim().split(/\s+/); return ((p[0] || '?').charAt(0) + (p.length > 1 ? p[p.length - 1].charAt(0) : '')).toUpperCase(); }
  var delOk = {}; // من يحق له حذف أشخاص كل شركة: من أضافها أو من يدير العملاء
  function pcard(c, vid) { var w = c.wa || '', named = c.name && c.name !== '-', nm = named ? c.name : (c.email || c.phone), li = c.linkedin ? (/^https?:/.test(c.linkedin) ? c.linkedin : 'https://' + c.linkedin) : '';
    var row = function (icn, val, href, cls) { return '<span class="vd-p2-r"><a class="' + (cls || '') + '" href="' + esc(href) + '"' + (/^https/.test(href) ? ' target="_blank" rel="noopener"' : '') + '>' + ic(icn, 'w-3.5 h-3.5') + '<span dir="ltr">' + esc(val) + '</span></a><button type="button" data-cp="' + esc(val) + '" title="' + esc(L.copy) + '" aria-label="' + esc(L.copy + ' ' + val) + '">' + ic('copy', 'w-3.5 h-3.5') + '</button></span>'; };
    return '<div class="vd-p vd-p2" data-c="' + esc(JSON.stringify(c)) + '" data-vid="' + vid + '" data-q="' + esc([c.name, c.title, c.email, c.phone].join(' ').toLowerCase()) + '">' +
      '<span class="vd-p2-av" style="background:' + pcol(nm) + '">' + esc(pini(nm)) + '</span>' +
      '<div class="vd-p2-b"><div class="vd-p2-h"><b' + (named ? '' : ' class="vd-noname"') + '>' + esc(nm) + '</b>' + (li ? '<a class="vd-p2-li" href="' + esc(li) + '" target="_blank" rel="noopener" title="LinkedIn">in</a>' : '') + '</div>' + (c.title ? '<small>' + esc(c.title) + '</small>' : '') +
      '<div class="vd-p2-c">' + (c.email ? row('mail', c.email, 'mailto:' + c.email) : '') + (c.phone ? row('phone', c.phone, 'tel:' + c.phone) : '') + (!c.email && !c.phone ? '<span class="vd-p2-miss">' + esc(L.noCt) + '</span>' : '') + '</div></div>' +
      '<div class="vd-p2-act">' + (w ? '<a class="wa" href="https://wa.me/' + w + '" target="_blank" rel="noopener" title="WhatsApp">' + ic('chat', 'w-4 h-4') + '</a>' : '') + (c.email ? '<a href="mailto:' + esc(c.email) + '" title="' + esc(L.pEmail) + '">' + ic('mail', 'w-4 h-4') + '</a>' : '') +
      (V.edit ? '<button type="button" data-pe title="' + esc(L.edit) + '" aria-label="' + esc(L.edit + ' ' + nm) + '">' + ic('pencil', 'w-4 h-4') + '</button>' + (delOk[vid] ? '<button type="button" data-pd class="del" title="' + esc(L.del) + '" aria-label="' + esc(L.del + ' ' + nm) + '">' + ic('trash', 'w-4 h-4') + '</button>' : '') : '') + '</div></div>'; }
  var MAXL = { name: 160, title: 160, email: 190, phone: 40, linkedin: 255 };
  function fl(name, lbl, type, dir, mode) { return '<label class="pr-fl"><input maxlength="' + MAXL[name] + '" name="' + name + '" type="' + (type || 'text') + '" placeholder=" " dir="' + (dir || 'auto') + '"' + (mode ? ' inputmode="' + mode + '"' : '') + '><span>' + esc(lbl) + '</span></label>'; }
  function pform(vid) { return V.edit ? '<details class="vd-padd vd-padd2"><summary>' + ic('plus', 'w-4 h-4') + esc(String(L.addP).replace(/^\s*\+\s*/, '')) + '</summary><form class="vd-pform" data-vid="' + vid + '" data-no-ajax><input type="hidden" name="id">' +
      '<div class="grid sm:grid-cols-2 gap-2.5">' + fl('name', L.pName) + fl('title', L.pTitle) + fl('email', L.pEmail, 'email', 'ltr') + fl('phone', L.pPhone, 'text', 'ltr', 'tel') + '<div class="sm:col-span-2">' + fl('linkedin', 'LinkedIn', 'text', 'ltr', 'url') + '</div></div>' +
      '<p class="text-[11px] text-ink-500 mt-2">' + esc(L.pHint) + '</p><div class="flex gap-2 mt-3"><button class="btn-primary !py-2 text-sm">' + ic('check', 'w-4 h-4') + esc(L.pSave) + '</button><button type="button" class="btn-ghost !py-2 text-sm" data-pcancel>' + esc(L.cancel) + '</button></div></form></details>' : ''; }
  function plist(cs, vid) { var ph = cs.filter(function (c) { return c.phone; }).length, em = cs.filter(function (c) { return c.email; }).length;
    var tb = cs.length ? '<div class="vd-p2-tb"><span class="vd-p2-st"><b>' + esc(vdN(cs.length, 'ppl')) + '</b><i>' + ic('phone', 'w-3 h-3') + ph + '</i><i>' + ic('mail', 'w-3 h-3') + em + '</i></span>' + (cs.length > 3 ? '<label class="vd-p2-q">' + ic('search', 'w-3.5 h-3.5') + '<input type="search" data-pq placeholder="' + esc(L.pFind) + '" aria-label="' + esc(L.pFind) + '"></label>' : '') + '</div>' : '';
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
      else box.innerHTML = t + (rows || '<p class="text-xs text-ink-500">' + esc(L.nobody) + '</p>') + mb; }).catch(function () { if (append) { var mb0 = box.querySelector('[data-apmore]'); if (mb0) mb0.disabled = false; box.dataset.page = Math.max(1, (+box.dataset.page || 1) - 1); toast(L.net || L.err, 'error'); } else box.innerHTML = '<p class="text-xs text-red-600">' + esc(L.net || L.err) + '</p>'; }); }
  // لا نجلب الأشخاص تلقائيًّا: زر «عرض» لكل شركة
  var apFor = 0; // الشركة التي طلب المستخدم أشخاصها بزر «ابحث» أو «عرض»: تُعرض دون ضغطة ثانية، وتبقى بعد الكشف
  function loadAllAp() { dlg.querySelectorAll('.vd-ap').forEach(function (b) { b.innerHTML = '<button type="button" class="vd-ap-show" data-apshow>' + ic('users', 'w-4 h-4') + '<span>' + esc(L.apShow) + '</span>' + ic('chevron-down', 'w-4 h-4') + '</button>'; }); var b0 = apFor && +apFor === +cur && dlg.querySelector('.vd-ap[data-vid="' + cur + '"]'); if (b0) loadAp(b0, false); }
  var tabs = document.getElementById('vd-tabs');
  function tab(t) { var pn = t === 'of' ? 'dist' : t; if ((t === 'dist' || t === 'of') && typeof lastJ !== 'undefined' && lastJ && dMode !== t) { dMode = t; lq.value = ''; lr.hidden = true; draw(lastJ); } tabs.querySelectorAll('[data-tab]').forEach(function (b) { b.classList.toggle('on', b.dataset.tab === t); b.setAttribute('aria-selected', String(b.dataset.tab === t)); b.tabIndex = b.dataset.tab === t ? 0 : -1; }); dlg.querySelectorAll('[data-pane]').forEach(function (p) { p.classList.toggle('hidden', p.dataset.pane !== pn); if (p.dataset.pane === pn) p.setAttribute('aria-labelledby', 'vd-tb-' + t); }); }
  tabs.addEventListener('keydown', function (e) { var k = e.key, rtl = document.documentElement.dir === 'rtl'; if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].indexOf(k) < 0) return; var l = [].slice.call(tabs.querySelectorAll('[data-tab]')).filter(function (b) { return !b.disabled && b.offsetParent; }), i = l.indexOf(document.activeElement); if (i < 0) return; e.preventDefault();
    var n = k === 'Home' ? 0 : k === 'End' ? l.length - 1 : (i + ((k === 'ArrowLeft') === rtl ? 1 : -1) + l.length) % l.length; l[n].click(); l[n].focus(); });
  tabs.addEventListener('click', function (e) { var b = e.target.closest('[data-tab]'); if (b && !b.disabled) tab(b.dataset.tab); });
  var isD = false, hint = document.getElementById('vd-dist-hint'), hint0 = hint.textContent;
  var dMode = '', lastJ = null;
  /* تبويب التسعير: طلبات التسعير التي وصلت الشركة، وردّها وسعرها */
  function drawRfq(j) { var Q = L.rq || {}, rs = j.rfq || [], box = document.getElementById('vd-rfqp'), nb = document.getElementById('vd-rfq-n'), v0 = j.v || {}; if (!box) return;
    var ok = rs.filter(function (r) { return r.ok; }), rep = ok.filter(function (r) { return r.reply === 'replied'; }).length, won = ok.filter(function (r) { return r.award; }).length;
    if (nb) nb.textContent = ok.length || '';
    if (!rs.length) { box.innerHTML = '<div class="vd-rq-empty"><span class="vd-rq-eic">' + ic('file', 'w-6 h-6') + '</span><b>' + esc(Q.none) + '</b><span>' + esc(Q.noneSub) + '</span>' + (document.getElementById('vd-rfq-btn') ? '<button type="button" class="btn-primary !py-2 text-sm" data-rq-send>' + ic('plus', 'w-4 h-4') + esc(Q.send) + '</button>' : '') + '</div>'; return; }
    var dt = function (x) { return String(x || '').slice(0, 10); }, nm = function (v) { return Number(v).toLocaleString('en-US', { maximumFractionDigits: 2 }); };
    var k = function (n, l, c) { return '<div class="vd-rq-k' + (c ? ' ' + c : '') + '"><b class="tabular-nums">' + n + '</b><span>' + esc(l) + '</span></div>'; };
    box.innerHTML = '<div class="vd-rq-kpis">' + k(ok.length, Q.sent) + k(rep, Q.replied) + k(ok.length ? Math.round(rep * 100 / ok.length) + '%' : '-', Q.rate) + k(won, Q.won, won ? 'win' : '') + '</div>'
      + '<div class="vd-rq-hd"><span>' + esc(Q.last) + ': <b>' + esc(rs[0].day || dt(rs[0].at)) + '</b></span><button type="button" class="vd-rq-all" data-rfqv="' + esc(v0.name || '') + '">' + esc(Q.all) + ' ' + ic('chevron-right', 'w-3.5 h-3.5 rtl:rotate-180') + '</button></div>'
      + '<div class="vd-rq-list">' + rs.map(function (r) {
        var st = !r.ok ? ['bad', Q.failed] : r.award ? ['win', Q.award] : r.reply === 'replied' ? ['ok', Q.replied] : r.reply === 'declined' ? ['bad', Q.declined] : ['wait', Q.wait];
        var pr = r.ok && r.reply === 'replied' && r.price !== '' && !isNaN(+r.price) ? '<span class="vd-rq-pr" dir="ltr"><b class="tabular-nums">' + nm(r.price) + '</b> ' + esc(r.cur || '') + '</span>' : '';
        return '<button type="button" class="vd-rq-row" data-rq-open="' + r.id + '"><span class="vd-rq-main"><b dir="auto">' + esc(r.title || '#' + r.id) + '</b><small>' + (r.client ? '<span dir="auto">' + esc(r.client) + '</span> · ' : '') + esc(r.day || dt(r.at)) + ' · ' + esc(vdN(r.n, 'item')) + '</small>'
          + (r.items && r.items.length ? '<span class="vd-rq-its">' + r.items.slice(0, 3).map(function (x) { return '<i dir="auto">' + esc(x) + '</i>'; }).join('') + (r.n > 3 ? '<i>+' + (r.n - 3) + '</i>' : '') + '</span>' : '') + '</span>'
          + '<span class="vd-rq-side"><span class="vd-rq-st ' + st[0] + '">' + esc(st[1]) + '</span>' + pr + (r.ok && r.lead ? '<small>' + esc(Q.lead) + ': <span dir="auto">' + esc(r.lead) + '</span></small>' : '') + (!r.ok && r.err ? '<small class="text-red-600" dir="auto">' + esc(r.err.slice(0, 80)) + '</small>' : '') + '</span></button>';
      }).join('') + '</div>'; }
  dlg.addEventListener('click', function (e) { if (e.target.closest('[data-rq-send]')) { var rb = document.getElementById('vd-rfq-btn'); if (rb) rb.click(); return; } var o = e.target.closest('[data-rq-open]'); if (o && window.vdRfqShow) window.vdRfqShow(+o.dataset.rqOpen); });
  function draw(j) { var kp = typed(); draw0(j); retype(kp); }
  function draw0(j) { lastJ = j; delOk = {}; delOk[(j.v || {}).id] = (j.v || {}).can_del; (j.dist || []).forEach(function (x) { delOk[x.id] = x.can_del; }); drawRfq(j); var cs = j.contacts || [], ds = j.dist || [], v0 = j.v || {}, rV = +v0.is_vendor || (j.dist || []).length > 0, rD = +v0.is_dist || (j.of || []).length > 0;
    if (dMode !== 'of') dMode = 'dist'; isD = dMode === 'of';
    var dm = document.getElementById('vd-dmode'); dm.hidden = true; dm.querySelector('[data-dm=dist]').innerHTML = esc(L.dmDist) + ' <b>' + (j.dist || []).length + '</b>'; dm.querySelector('[data-dm=of]').innerHTML = esc(L.dmOf) + ' <b>' + (j.of || []).length + '</b>'; dm.querySelectorAll('[data-dm]').forEach(function (b) { b.classList.toggle('on', b.dataset.dm === dMode); });
    hint.textContent = isD ? L.ofT : hint0; document.getElementById('vd-link-q').placeholder = isD ? L.linkV : L.linkD; var dd1 = document.getElementById('vd-dadd'); dd1.hidden = true; dd1.open = false;
    var tl = tabs.querySelector('[data-tab=dist] .vd-tl'); if (tl) tl.textContent = L.distTab;
    drawKp(j); var ph = cs.filter(function (c) { return c.phone; }).length, em = cs.filter(function (c) { return c.email; }).length; document.getElementById('vd-psum').innerHTML = false ? '<span>' + esc(L.psum.replace('%1$s', cs.length).replace('%2$s', ph).replace('%3$s', em)) + '</span><i style="--p:' + Math.round(ph * 100 / cs.length) + '%"></i>' : '';
    if (isD) ds = (j.of || []).map(function (o) { o._v = 1; return o; });
    document.getElementById('vd-ppl-n').textContent = cs.length || ''; document.getElementById('vd-dist-n').textContent = (j.dist || []).length || ''; document.getElementById('vd-of-n').textContent = (j.of || []).length || '';
    document.getElementById('vd-ppl').innerHTML = plist(cs, cur); document.getElementById('vd-ppl-add').innerHTML = '';
    setTimeout(loadAllAp, 0);
    document.getElementById('vd-dist').innerHTML = ds.length ? ds.map(function (d) { var w = d.wa || '';
      if (d._v) { var sv = svcs(d.services); var vw = d.wa || '';
        return '<div class="vd-vc"><div class="vd-vc-h"><span class="mk-av !w-11 !h-11">' + esc(String(d.name || '?').slice(0, 1).toUpperCase()) + lgo(d) + '</span><span class="min-w-0 flex-1"><b>' + esc(d.name) + (d.status ? ' <i class="vd-st vd-st-' + d.status + '">' + esc((L.st || {})[d.status] || d.status) + '</i>' : '') + (+d.rating ? ' <i class="vd-stars">' + '★'.repeat(+d.rating) + '</i>' : '') + '</b><small dir="ltr">' + esc([d.domain, [d.city, d.cn || d.country].filter(Boolean).join(L.sep || '، ')].filter(Boolean).join(' · ')) + '</small></span>' +
          (V.edit ? '<span class="vd-pa"><button type="button" data-open="' + d.id + '" title="' + esc(L.edit) + '">' + ic('pencil', 'w-4 h-4') + '</button><button type="button" class="vd-unl" data-du="' + d.id + '" title="' + esc(L.unlinkT) + '">' + ic('x', 'w-4 h-4') + '<span>' + esc(L.unlink) + '</span></button></span>' : '') + '</div>' +
          (sv.length ? '<div class="vd-vc-s">' + sv.slice(0, 6).map(function (x) { return '<i>' + esc(x) + '</i>'; }).join('') + (sv.length > 6 ? '<i class="more">+' + (sv.length - 6) + '</i>' : '') + '</div>' : '') +
          '<div class="vd-vc-f"><span class="vd-vc-n">' + ic('users', 'w-3.5 h-3.5') + esc(vdN(d.ppl, 'ppl')) + '</span><span class="vd-pbtn">' + (vw ? '<a class="wa" href="https://wa.me/' + vw + '" target="_blank" rel="noopener">' + ic('chat', 'w-4 h-4') + 'WhatsApp</a>' : '') + (d.email ? '<a class="em" href="mailto:' + esc(d.email) + '">' + ic('mail', 'w-4 h-4') + esc(d.email) + '</a>' : '') + '</span></div></div>'; }
      return '<div class="vd-d" data-d="' + esc(JSON.stringify({ id: d.id, name: d.name, domain: d.domain, email: d.email, phone: d.phone, country: d.country, city: d.city, status: d.status, rating: d.rating, notes: d.notes, np: (d.contacts || []).length, nv: d.nv, rev: d.rev })) + '"><div class="vd-d-h"><span class="mk-av !w-10 !h-10">' + esc(String(d.name || '?').slice(0, 1).toUpperCase()) + lgo(d) + '</span><span class="min-w-0 flex-1"><b>' + esc(d.name) + (+d.nv > 1 ? ' <i class="vd-sh">' + esc(L.shared.replace('%s', vdN(d.nv, 'vend'))) + '</i>' : '') + (d.status ? ' <i class="vd-st vd-st-' + d.status + '">' + esc((L.st || {})[d.status] || d.status) + '</i>' : '') + (+d.rating ? ' <i class="vd-stars">' + '★'.repeat(+d.rating) + '</i>' : '') + '</b>' + (d.notes ? '<span class="vd-dn" dir="auto">' + esc(d.notes) + '</span>' : '') + '<small dir="ltr">' + esc([d.domain, [d.city, d.cn || d.country].filter(Boolean).join(L.sep || '، ')].filter(Boolean).join(' · ')) + '</small>' +
        '<span class="vd-pbtn">' + (w ? '<a class="wa" href="https://wa.me/' + w + '" target="_blank" rel="noopener">' + ic('chat', 'w-4 h-4') + 'WhatsApp</a>' : '') + (d.email ? '<a class="em" href="mailto:' + esc(d.email) + '">' + ic('mail', 'w-4 h-4') + esc(d.email) + '</a>' : '') + '</span></span>' +
        (V.edit ? '<span class="vd-pa"><button type="button" data-de title="' + esc(L.edit) + '">' + ic('pencil', 'w-4 h-4') + '</button><button type="button" class="vd-unl" data-du="' + d.id + '" title="' + esc(L.unlinkT) + '">' + ic('x', 'w-4 h-4') + '<span>' + esc(L.unlink) + '</span></button></span>' : '') + '</div>' +
        '<div class="vd-d-p"><p class="vd-d-l">' + esc(L.people) + ' (' + (d.contacts || []).length + ')</p>' + plist(d.contacts || [], d.id) + '</div></div>'; }).join('') : '<p class="text-sm text-ink-500">' + esc(isD ? L.noVend : L.noDist) + '</p>'; }
  function svcs(x) { try { var a = JSON.parse(x || '[]'); if (typeof a === 'string') a = JSON.parse(a); return (Array.isArray(a) ? a : []).filter(function (t) { return typeof t === 'string' && t.trim() && t !== '[]'; }); } catch (e) { return []; } }
  function drawKp(j) { var k = document.getElementById('vd-kp'), v = j.v || {}, d = isD, both = (+v.is_vendor || (j.dist || []).length) && (+v.is_dist || (j.of || []).length), w = v.wa || '', n = d ? (j.of || []).length : (j.dist || []).length, pp = (j.contacts || []).length;
    var via = document.getElementById('vd-via'), u = {}; (j.of || []).forEach(function (o) { svcs(o.services).forEach(function (x) { (u[x] = u[x] || []).push(o.name); }); }); var ks = Object.keys(u);
    via.hidden = !(j.of || []).length; via.innerHTML = '<p class="vd-via-h">' + ic('share', 'w-3.5 h-3.5') + esc(L.via) + ' <b>' + ks.length + '</b></p>' + (ks.length ? '<div class="vd-via-l">' + ks.map(function (x) { return '<span class="vd-via-i"><b>' + esc(x) + '</b><small>' + esc(u[x].join(L.sep || '، ')) + '</small></span>'; }).join('') + '</div>' : '<p class="vd-via-0">' + esc(L.viaNone) + '</p>');
    k.innerHTML = (+v.is_vendor ? '<span class="vd-kp-role v">' + ic('building', 'w-3.5 h-3.5') + esc(L.kpV) + '</span>' : '') + (+v.is_dist ? '<span class="vd-kp-role d">' + ic('share', 'w-3.5 h-3.5') + esc(L.kpD) + '</span>' : '') + (v.status ? '<span class="vd-st vd-st-' + v.status + '">' + esc((L.st || {})[v.status] || v.status) + '</span>' : '') + (+v.rating ? '<span class="vd-stars">' + '★'.repeat(+v.rating) + '</span>' : '') +
      '<button type="button" class="vd-kp-c" data-kt="dist">' + esc(vdN((j.dist || []).length, 'dist')) + '</button>' + ((j.of || []).length ? '<button type="button" class="vd-kp-c" data-kt="of">' + esc(vdN((j.of || []).length, 'vend')) + '</button>' : '') + '<button type="button" class="vd-kp-c" data-kt="ppl">' + esc(vdN(pp, 'ppl')) + '</button><span class="ms-auto"></span>' +
      (w ? '<a class="vd-kp-a wa" href="https://wa.me/' + w + '" target="_blank" rel="noopener" title="WhatsApp">' + ic('chat', 'w-4 h-4') + '</a>' : '') + (v.email ? '<a class="vd-kp-a" href="mailto:' + esc(v.email) + '" title="' + esc(v.email) + '">' + ic('mail', 'w-4 h-4') + '</a>' : '') + (v.domain ? '<a class="vd-kp-a" href="https://' + esc(v.domain) + '" target="_blank" rel="noopener" title="' + esc(L.site) + '">' + ic('globe', 'w-4 h-4') + '</a>' : '');
    var del = document.getElementById('vd-del'); if (del) { del.dataset.t = del.dataset.t || del.textContent; del.textContent = d ? L.delD : del.dataset.t; }
    var mt = document.getElementById('vd-meta'); if (mt) { mt.textContent = v.made ? L.addedOn.replace('%s', v.made) : ''; }
    k.hidden = false; }
  document.getElementById('vd-kp').addEventListener('click', function (e) { var b = e.target.closest('[data-kt]'); if (b) tab(b.dataset.kt); });
  var seq = 0; // رد متأخر لشركة سابقة لا يُعرض فوق الشركة المفتوحة
  function refresh() { var id = cur, s = ++seq; return post({ action: 'get', id: id }).then(function (j) { if (s !== seq || id !== cur) return; if (j.ok) draw(j); else toast(j.error || L.err, 'error'); }); }
  function reset() { f.reset(); f.id.value = ''; svcSel = []; drawPick(); drawStars(0); blank(document.getElementById('vd-df')); dlg.querySelectorAll('.vd-pform').forEach(blank); document.getElementById('vd-dadd').open = false; tab('info'); }
  function lockTabs(on) { tabs.querySelectorAll('[data-tab=ppl],[data-tab=dist],[data-tab=of],[data-tab=rfq]').forEach(function (b) { b.disabled = on; }); }
  // تغييرات غير محفوظة + Ctrl+S
  var dirtyEl = document.getElementById('vd-dirty');
  function mark(e) { if (!e || e.target !== pkQ) dirtyEl.hidden = false; }
  f.addEventListener('input', mark); f.addEventListener('change', mark);
  /* نموذجا الشخص والموزّع: ما كُتب فيهما ولم يُحفظ يُسأل عنه قبل الإغلاق، ويبقى عند تحديث بقية النافذة */
  var SKIP = /^(id|status)$/;
  function sig(fm) { return [].filter.call(fm.elements, function (x) { return x.name && !SKIP.test(x.name) && (x.type !== 'radio' || x.checked); }).map(function (x) { return x.name + '=' + x.value.trim(); }).filter(function (x) { return !/=$/.test(x); }).join('\n'); }
  function forms() { return [].filter.call(dlg.querySelectorAll('.vd-pform,#vd-df'), function (fm) { return sig(fm) !== (fm._s || ''); }); }
  function dirty() { return !dirtyEl.hidden || forms().length > 0; }
  function typed() { return forms().map(function (fm) { return { df: fm.id && fm.getAttribute('id') === 'vd-df', at: cur, vid: fm.dataset.vid, s: fm._s, v: [].map.call(fm.elements, function (x) { return [x.name, x.value, x.checked]; }) }; }); }
  function retype(a) { a.forEach(function (k) { if (k.at !== cur) return; var fm = k.df ? document.getElementById('vd-df') : dlg.querySelector('.vd-pform[data-vid="' + k.vid + '"]'); if (!fm) return; var d = fm.closest('details'); d.hidden = false; d.open = true; fm._s = k.s; if (k.df) return;
    [].forEach.call(fm.elements, function (x, i) { if (k.v[i] && x.name && x.name === k.v[i][0]) { x.value = k.v[i][1]; x.checked = k.v[i][2]; } }); }); }
  function blank(fm) { fm.reset(); fm.id.value = ''; fm._s = ''; }
  document.addEventListener('keydown', function (e) { if (dlg.open && (e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); if (!f.closest('[data-pane]').classList.contains('hidden')) f.requestSubmit(); } });
  dlg.addEventListener('input', function (e) { var q = e.target.closest('[data-pq]'); if (!q) return; var v = q.value.trim().toLowerCase(); q.closest('.vd-p2-tb').parentNode.querySelectorAll(':scope > .vd-p2').forEach(function (r) { r.hidden = v && r.dataset.q.indexOf(v) < 0; }); });
  document.getElementById('vd-dmode').addEventListener('click', function (e) { var b = e.target.closest('[data-dm]'); if (b && lastJ) { dMode = b.dataset.dm; lq.value = ''; lr.hidden = true; draw(lastJ); } });
  document.addEventListener('click', function (e) { var vo = e.target.closest('[data-vopen]'); if (!vo || !+vo.dataset.vopen) return; e.preventDefault(); e.stopPropagation(); open(+vo.dataset.vopen, vo.dataset.vtab || 'dist', vo.hasAttribute('data-vfind')); }, true);
  function openNew() { document.getElementById('vd-cplink').hidden = true; dMode = ''; cur = 0; seq++; document.getElementById('vd-nav').hidden = true; reset(); dirtyEl.hidden = true; document.getElementById('vd-kp').hidden = true; document.getElementById('vd-via').hidden = true; head(null); lockTabs(true); document.getElementById('vd-ppl-n').textContent = ''; document.getElementById('vd-dist-n').textContent = ''; document.getElementById('vd-del').classList.add('hidden'); dlg.showModal(); top0(); setTimeout(function () { f.name.focus({ preventScroll: true }); }, 50); }
  function fill(v) { ['name', 'domain', 'email', 'phone', 'country', 'city', 'notes'].forEach(function (k) { f[k].value = v[k] || ''; }); (f.querySelector('[name=status][value="' + v.status + '"]') || {}).checked = true; svcSel = (v.services || []).slice(); drawPick(); drawStars(+v.rating || 0); }
  function top0() { [dlg].concat([].slice.call(dlg.querySelectorAll('*'))).forEach(function (x) { if (x.scrollTop) x.scrollTop = 0; }); } // شركة أخرى تبدأ من أعلى النافذة
  function rowsVis() { return Array.prototype.filter.call(document.querySelectorAll('#vd [data-mk-row]'), function (r) { return r.offsetParent !== null; }); }
  function navPos() { var rs = rowsVis(), i = rs.findIndex(function (r) { return +r.dataset.id === +cur; }); document.getElementById('vd-nav').hidden = !cur || rs.length < 2; document.getElementById('vd-pos').textContent = i >= 0 ? L.ofN.replace('%1$s', i + 1).replace('%2$s', rs.length) : ''; return { rs: rs, i: i }; }
  function nav(d) { var o = navPos(); if (o.i < 0) return; var r = o.rs[o.i + d]; if (!r) return; open(+r.dataset.id); }
  document.getElementById('vd-nav').addEventListener('click', function (e) { var b = e.target.closest('[data-nav]'); if (b) nav(+b.dataset.nav); });
  document.addEventListener('keydown', function (e) { if (dlg.open && e.altKey && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) { e.preventDefault(); nav(e.key === 'ArrowDown' ? 1 : -1); } });
  function open(id, t, find) { if (!dlg.open || !dirty()) return open0(id, t, find); vdAsk(L.unsavedQ, { ok: L.leave }).then(function (ok) { if (ok) open0(id, t, find); }); }
  function open0(id, t, find) { dMode = ''; apFor = find ? id : 0; reset(); dirtyEl.hidden = true; cur = id; lockTabs(false); if (!dlg.open) dlg.showModal(); vdUrl('v', id); top0(); document.getElementById('vd-t').focus({ preventScroll: true }); setTimeout(navPos, 0); if (t) tab(t);
    document.getElementById('vd-del').classList.add('hidden'); f.setAttribute('aria-busy', 'true'); var s = ++seq;
    post({ action: 'get', id: id }).then(function (j) { if (s !== seq) return; f.removeAttribute('aria-busy'); if (!j.ok) { toast(j.error || L.err, 'error'); dlg.close(); return; } document.getElementById('vd-cplink').hidden = false; var v = j.v; rev = v.rev || ''; orig = { name: v.name, domain: v.domain, email: v.email, phone: v.phone, country: v.country, city: v.city, notes: v.notes, rating: +v.rating || 0, status: v.status, services: v.services || [] }; head(v);
      ['id', 'name', 'domain', 'email', 'phone', 'country', 'city', 'notes'].forEach(function (k) { f[k].value = v[k] || ''; });
      (f.querySelector('[name=status][value="' + v.status + '"]') || {}).checked = true; svcSel = v.services || []; drawPick(); drawStars(+v.rating || 0);
      document.getElementById('vd-del').classList.toggle('hidden', !v.can_del); draw(j); }); }
  [document.getElementById('vd-new')].concat([].slice.call(root.querySelectorAll('[data-vd-new]'))).forEach(function (b) { if (b) b.addEventListener('click', openNew); });
  dlg.addEventListener('click', function (e) { if ((e.target === dlg && !(function (r) { return e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom; })(dlg.getBoundingClientRect())) || e.target.closest('[data-close]')) leave(); });
  function leave() { if (!dirty()) return dlg.close(); vdAsk(L.unsavedQ, { ok: L.leave }).then(function (ok) { if (ok) { dirtyEl.hidden = true; dlg.close(); } }); }
  dlg.addEventListener('cancel', function (e) { if (e.target === dlg && dirty()) { e.preventDefault(); leave(); } });
  /* بعد الحفظ تُحدَّث الصفحة، ويعود البحث والتصفية والترتيب والصفحة ومكان التمرير كما كانت */
  var KEEP = 'vd-keep';
  function again() { try { var s = list ? list.state() : {}; sessionStorage.setItem(KEEP, JSON.stringify({ u: location.pathname + location.search, t: Date.now(), q: s.q || '', st: s.stat || '', so: s.sort || '', d: s.dir, pg: list && !remote ? list.page() : 0, n: remote ? Math.ceil(list.rows().length / 50) * 50 : 0, sv: svcF, re: fRe, co: fCo, y: Math.round(window.scrollY) })); } catch (e) {} vdUrl('v', 0); location.reload(); }
  // البحث والتصفية والترتيب في رابط الصفحة: يبقى مع التحديث ويُنسخ لزميل
  var uT = 0, uOn = false; function urlSync() { clearTimeout(uT); uT = setTimeout(function () { if (!list || !root.isConnected || !uOn) return; var s = list.state(), u = new URL(location.href), a = { q: s.q, st: s.stat === '_all' ? '' : s.stat, sort: s.sort, d: s.sort && s.dir < 0 ? '-1' : '', re: fRe, co: fCo, svc: svcF.join('|') };
    Object.keys(a).forEach(function (x) { if (a[x]) u.searchParams.set(x, a[x]); else u.searchParams.delete(x); }); if (u.href !== location.href) history.replaceState(history.state, '', u); }, 250); }
  ['input', 'change', 'click'].forEach(function (ev) { root.addEventListener(ev, urlSync); });
  function fromUrl() { var p = new URLSearchParams(location.search), k = { u: location.pathname + location.search, t: Date.now(), q: p.get('q') || '', st: p.get('st') || '', so: p.get('sort') || '', d: p.get('d') === '-1' ? -1 : 1, pg: 0, n: 0, sv: (p.get('svc') || '').split('|').filter(Boolean), re: p.get('re') || '', co: p.get('co') || '', y: 0 }; return k.q || k.st || k.so || k.re || k.co || k.sv.length ? k : null; }
  (function () { var k = null; setTimeout(function () { uOn = true; }, 600); try { k = JSON.parse(sessionStorage.getItem(KEEP) || 'null'); sessionStorage.removeItem(KEEP); } catch (e) {} if (!k || k.u !== location.pathname + location.search || Date.now() - k.t > 60000) k = fromUrl(); if (!k || !list || k.u !== location.pathname + location.search || Date.now() - k.t > 60000) return;
    var flt = k.q || k.st || k.so || k.re || k.co || k.sv.length, back = function () {
      var qi = root.querySelector('[data-mk-q]'); if (qi) qi.value = k.q; fRe = k.re; fCo = k.co; ['vd-f-reach', 'vd-f-co'].forEach(function (id, i) { var el = document.getElementById(id), v = i ? k.co : k.re; if (!el || !v) return; el.value = v; el.toggleAttribute('data-on', !!el.value); if (el.value !== v) { if (i) fCo = ''; else fRe = ''; } });
      if (k.sv.length && ms) { document.querySelectorAll('#vd-ms-pop .vd-ms-list input').forEach(function (c) { c.checked = k.sv.indexOf(c.value) >= 0; }); document.getElementById('vd-ms-pop').dispatchEvent(new Event('change', { bubbles: true })); }
      if (k.st) { var sb = [].filter.call(root.querySelectorAll('[data-mk-stat]'), function (b) { return b.dataset.mkStat === k.st; })[0]; if (sb && !sb.disabled) sb.click(); }
      if (k.so) { var h = [].filter.call(root.querySelectorAll('[data-mk-sort]'), function (b) { return b.dataset.mkSort === k.so; })[0]; if (h) { h.click(); if (k.d < 0) h.click(); } }
      if (remote) { keepN = Math.min(500, k.n || 50); return list.reload().then(function () { window.scrollTo(0, k.y); }); } list.apply(); list.page(k.pg); window.scrollTo(0, k.y); };
    if (flt || k.pg || k.n > 50) list.ensure().then(function (ok) { if (ok) back(); }); else window.scrollTo(0, k.y); })();
  dlg.addEventListener('close', function () { vdUrl('v', 0); if (dlg.dataset.dirty) again(); });
  window.addEventListener('popstate', function () { if (!dlg.isConnected || /^#v=/.test(location.hash) || !dlg.open) return; if (!dirty()) return dlg.close(); vdAsk(L.unsavedQ, { ok: L.leave }).then(function (ok) { if (ok) { dirtyEl.hidden = true; dlg.close(); } else vdUrl('v', cur); }); });
  document.getElementById('vd-cplink').addEventListener('click', function () { var u = new URL(location.href), p = new URLSearchParams(); ['p', 'k'].forEach(function (x) { if (u.searchParams.get(x)) p.set(x, u.searchParams.get(x)); }); copy(location.origin + location.pathname + (p.toString() ? '?' + p : '') + '#v=' + cur); });

  // عدّل زميل الشركة نفسها: ما لم تلمسه يأخذ قيمته، والخانة التي عدّلها كلاكما تظهر قبل الكتابة فوقها
  var orig = {}, same = function (a, b) { return String(a == null ? '' : a).trim() === String(b == null ? '' : b).trim(); };
  function saveR(o, was) { return post(o).then(function (j) { if (j.ok || !j.clash) return j;
    var hard = j.clash.filter(function (c) { var k = c[3], n = (j.now || {})[k]; if (!was || !(k in was)) return true; if (same(o[k], was[k])) { o[k] = n; return false; } return !same(n, was[k]); });
    if (!hard.length) { o.rev = j.rev; o._m = 1; return post2(o, was); }
    return vdAsk(hard.map(function (c) { return L.clashL.replace('%1$s', c[0]).replace('%2$s', function () { return c[1] || L.empty; }).replace('%3$s', function () { return c[2] || L.empty; }); }).join('\n') + '\n\n' + L.clashQ, { title: L.clashT, ok: L.clashY }).then(function (ok) { if (!ok) { toast(L.clashN, 'error'); return { ok: false, skip: 1 }; } o.rev = j.rev; return post2(o, was); }); }); }
  function post2(o, was) { return saveR(o, was).then(function (j) { if (j.ok) j.sent = o; return j; }); }
  // الخطأ تحت خانته مع نقل التركيز إليها، ويزول عند أول تعديل
  function bad(fm, j) { var x = j.field && fm.elements[j.field]; if (!x || !x.closest) return toast(j.error || L.err, 'error'); clr(x); var p = document.createElement('p'); p.className = 'vd-ferr'; p.id = 'vd-e-' + Math.random().toString(36).slice(2, 8); p.setAttribute('role', 'alert'); p.textContent = j.error; var fl0 = x.closest('.pr-fl'); if (fl0) fl0.appendChild(p); else x.insertAdjacentElement('afterend', p); x.setAttribute('aria-invalid', 'true'); x.setAttribute('aria-describedby', p.id); x.focus(); }
  function clr(x) { if (x.getAttribute('aria-invalid') !== 'true') return; var p = document.getElementById(x.getAttribute('aria-describedby')); if (p) p.remove(); x.removeAttribute('aria-invalid'); x.removeAttribute('aria-describedby'); }
  dlg.addEventListener('input', function (e) { if (e.target.matches('input,textarea')) clr(e.target); });
  // شركة أخرى بالاسم نفسه: تنبيه برابط، والحفظ تم
  function twin(j) { if (!j.twin) return; var t = window.fxToast && fxToast(L.twin.replace('%s', j.twin.name), 'info'); if (!t) return; var b = document.createElement('button'); b.type = 'button'; b.className = 'underline font-bold ms-2'; b.textContent = L.openIt; b.onclick = function () { t._hide(); open(+j.twin.id, 'info'); }; t.appendChild(b); clearTimeout(t._tm); t._tm = setTimeout(t._hide, 9000); }
  f.addEventListener('submit', function (e) { e.preventDefault(); var o = { action: 'save', services: svcSel, kind: L.kind };
    ['id', 'name', 'domain', 'email', 'phone', 'country', 'city', 'notes', 'rating'].forEach(function (k) { o[k] = f[k].value; }); o.status = (f.querySelector('[name=status]:checked') || {}).value || 'potential';
    if (f.dataset.busy) return; f.dataset.busy = 1; var sb = f.querySelector('.vd-foot .btn-primary'), at = cur; if (sb) sb.disabled = true;
    o.rev = o.id ? rev : ''; saveR(o, orig).then(function (j) { delete f.dataset.busy; if (sb) sb.disabled = false; if (!j.ok) return j.skip ? 0 : bad(f, j); toast(L.saved); twin(j); dlg.dataset.dirty = 1; if (at !== cur) return; if (j.rev) rev = j.rev; ['name', 'domain', 'email', 'phone', 'country', 'city', 'notes', 'rating', 'status', 'services'].forEach(function (k) { orig[k] = o[k]; }); if (j.sent) fill(o); dirtyEl.hidden = true;
      if (!cur) open0(j.id, 'ppl'); else head({ name: o.name || o.domain, domain: o.domain, city: o.city, country: o.country }); }); });
  // حفظ شخص (للمورد أو لأي موزّع)
  dlg.addEventListener('submit', function (e) { var fm = e.target;
    if (fm.classList.contains('vd-pform')) { e.preventDefault(); var o = { action: 'contact', vendor_id: fm.dataset.vid }; ['id', 'name', 'title', 'email', 'phone', 'linkedin'].forEach(function (k) { o[k] = fm[k].value; });
      lockBtn(fm, post(o)).then(function (j) { if (!j.ok) { bad(fm, j); if (j.dup) { var r0 = [].filter.call(fm.closest('.vd-padd').parentNode.querySelectorAll('.vd-p'), function (r) { return +JSON.parse(r.dataset.c).id === +j.dup; })[0]; if (r0) { r0.classList.add('vd-p-dup'); r0.scrollIntoView({ block: 'nearest' }); setTimeout(function () { r0.classList.remove('vd-p-dup'); }, 4000); } } return; } dlg.dataset.dirty = 1; toast(L.saved); blank(fm); refresh(); }); }
    if (fm.getAttribute('id') === 'vd-df') { e.preventDefault(); var d = { action: 'dist', parent_id: cur }; ['id', 'name', 'domain', 'email', 'phone', 'country', 'city', 'notes'].forEach(function (k) { d[k] = fm[k].value; }); d.status = (fm.querySelector('[name=status]:checked') || {}).value || 'potential'; d.rating = (fm.querySelector('[name=rating]:checked') || {}).value || 0;
      d.rev = d.id ? fm._rev || '' : ''; lockBtn(fm, saveR(d, d.id ? fm._was : null).then(function (j) { return twoWay(j, d); })).then(function (j) { if (!j.ok) return j.skip ? 0 : bad(fm, j); dlg.dataset.dirty = 1; blank(fm); var dd2 = document.getElementById('vd-dadd'); dd2.open = false; dd2.hidden = true; refresh();
        if (!j.existed) return toast(L.saved); if (!j.differs) return toast(L.existed.replace('%s', j.existed));
        vdAsk(L.existedQ.replace('%s', function () { return j.existed; }), { ok: L.existedY }).then(function (ok) { if (!ok) return; d.id = j.id; d.merge = 1; post(d).then(function (r) { toast(r.ok ? L.saved : r.error || L.err, r.ok ? 'success' : 'error'); if (r.ok) refresh(); }); }); }); } }, true);
  function lockBtn(fm, p) { var b = fm.querySelector('button:not([type=button])'); if (b) b.disabled = true; return p.then(function (j) { if (b) b.disabled = false; return j; }); } // ضغطتان لا تحفظان مرتين
  /* ربط موزّع موجود / فك الربط */
  var lq = document.getElementById('vd-link-q'), lr = document.getElementById('vd-link-r'), lt;
  lq.addEventListener('input', function () { clearTimeout(lt); var v = lq.value.trim(); if (!v) { lr.hidden = true; return; }
    lt = setTimeout(function () { var at = cur; post({ action: 'dsearch', id: cur, q: v, dir: isD ? 'of' : 'dist' }).then(function (j) { if (at !== cur || v !== lq.value.trim()) return; if (!j.ok) return toast(j.error || L.err, 'error'); var it = (j && j.items) || [];
      var rows = it.map(function (x) { return '<button type="button" data-lk="' + x.id + '"><span class="vd-lk-av">' + esc(String(x.name || '?').charAt(0).toUpperCase()) + '</span><span><b>' + esc(x.name) + '</b><small dir="ltr">' + esc([x.domain, x.country].filter(Boolean).join(' · ')) + '</small></span><em>' + esc(L.linkBtn) + '</em></button>'; }).join('');
      if (isD && V.edit) rows += '<button type="button" class="vd-lk-new" data-lknewv="' + esc(v) + '"><span class="vd-lk-av">' + ic('plus', 'w-4 h-4') + '</span><span><b>' + esc(L.addAsV.replace('%s', v)) + '</b><small>' + esc(L.addAsVS) + '</small></span></button>';
      if (!isD && V.edit) rows += '<button type="button" class="vd-lk-new" data-lknew="' + esc(v) + '"><span class="vd-lk-av">' + ic('plus', 'w-4 h-4') + '</span><span><b>' + esc(L.addAs.replace('%s', v)) + '</b><small>' + esc(L.addAsS) + '</small></span></button>';
      lr.innerHTML = rows || '<p>' + esc(L.noRes) + '</p>'; lr.hidden = false; }); }, 250); });
  lq.addEventListener('focus', function () { if (lq.value.trim() && lr.innerHTML) lr.hidden = false; });
  document.addEventListener('click', function (e) { if (!e.target.closest('#vd-link')) lr.hidden = true; });
  function link(other, act) { var o = isD ? { vendor_id: other, dist_id: cur } : { vendor_id: cur, dist_id: other }; o.action = act;
    return post(o).then(function (j) { return twoWay(j, o); }).then(function (j) { if (!j.ok) return j.skip ? 0 : toast(j.error || L.err, 'error'); dlg.dataset.dirty = 1; toast(L.saved); refresh(); }); }
  // ربط معكوس: يُسأل المستخدم أولًا
  function twoWay(j, o) { return !j.reverse ? j : vdAsk(j.error, { ok: L.revY }).then(function (ok) { if (!ok) return { ok: false, skip: 1 }; o.force = 1; return post(o); }); }
  dlg.addEventListener('click', function (e) {
    var lv = e.target.closest('[data-lknewv]'); if (lv) { var vv0 = lv.dataset.lknewv, isDom = /\./.test(vv0) && !/\s/.test(vv0); lq.value = ''; lr.hidden = true;
      post({ action: 'save', kind: 'v', name: isDom ? '' : vv0, domain: isDom ? vv0 : '', status: 'potential', rating: 0 }).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); link(+j.id, 'link'); }); return; }
    var ln = e.target.closest('[data-lknew]'); if (ln) { var v0 = ln.dataset.lknew, df0 = document.getElementById('vd-df'); blank(df0); df0[/\./.test(v0) && !/\s/.test(v0) ? 'domain' : 'name'].value = v0; lq.value = ''; lr.hidden = true; var dd0 = document.getElementById('vd-dadd'); dd0.hidden = false; dd0.open = true; setTimeout(function () { (df0.name.value ? df0.domain : df0.name).focus(); }, 30); return; }
    var lk = e.target.closest('[data-lk]'); if (lk) { lq.value = ''; lr.hidden = true; return link(+lk.dataset.lk, 'link'); }
    var du = e.target.closest('[data-du]'); if (du) { ask(L.confirmUn).then(function (ok) { if (ok) link(+du.dataset.du, 'unlink'); }); return; }
    var op = e.target.closest('[data-open]'); if (op) { open(+op.dataset.open, 'info'); return; }
  });
  window.vdCopy = copy;
  function copy(t) { var ok = function () { toast(L.copied || '✓'); }, old = function () { var x = document.createElement('textarea'); x.value = t; ([].slice.call(document.querySelectorAll('dialog[open]')).pop() || document.body).appendChild(x); x.select(); try { document.execCommand('copy'); ok(); } catch (e) { toast(L.err, 'error'); } x.remove(); }; if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(t).then(ok, old); else old(); }
  dlg.addEventListener('click', function (e) {
    var row = e.target.closest('.vd-p');
    var cp = e.target.closest('[data-cp]'); if (cp) { copy(cp.dataset.cp); cp.classList.add('ok'); setTimeout(function () { cp.classList.remove('ok'); }, 1200); return; }
    var pc = e.target.closest('[data-pcancel]'); if (pc) { var dd = pc.closest('details'); blank(dd.querySelector('form')); dd.open = false; return; }
    if (row && e.target.closest('[data-pe]')) { var c = JSON.parse(row.dataset.c), box = row.parentNode, det = box.querySelector(':scope > .vd-padd'), fm = det && det.querySelector('form'); if (!fm) return;
      ['id', 'name', 'title', 'email', 'phone', 'linkedin'].forEach(function (k) { fm[k].value = c[k] || ''; }); if (fm.name.value === '-') fm.name.value = ''; fm._s = sig(fm); det.open = true; fm.email.focus(); }
    if (row && e.target.closest('[data-pd]')) { var c2 = JSON.parse(row.dataset.c); ask(L.confirmP).then(function (ok) { if (ok) post({ action: 'contact_del', vendor_id: row.dataset.vid, id: c2.id }).then(function (j) { if (!j.ok) { toast(j.error || L.err, 'error'); if (j.gone) refresh(); return; } dlg.dataset.dirty = 1; refresh(); }); }); }
    var sh = e.target.closest('[data-apshow]'); if (sh) { var bx0 = sh.closest('.vd-ap'); bx0.dataset.page = 1; if (+bx0.dataset.vid === +cur) apFor = cur; loadAp(bx0, false); return; }
    var mo = e.target.closest('[data-apmore]'); if (mo) { var bx = mo.closest('.vd-ap'); bx.dataset.page = (+bx.dataset.page || 1) + 1; mo.disabled = true; loadAp(bx, true); }
    var rv = e.target.closest('[data-reveal]');
    if (rv) { var ar = rv.closest('[data-pid]'), vb = rv.closest('.vd-ap'); rv.disabled = true; rv.textContent = L.busy;
      post({ action: 'reveal', id: vb.dataset.vid, pid: ar.dataset.pid }).then(function (j) { if (!j.ok) { rv.disabled = false; rv.textContent = L.reveal; return toast(j.error || L.err, 'error'); } dlg.dataset.dirty = 1; toast(L.revealed); refresh(); }).catch(function () { rv.disabled = false; rv.textContent = L.reveal; toast(L.err, 'error'); }); }
    var dv = e.target.closest('.vd-d');
    if (dv && e.target.closest('[data-de]')) { var d = JSON.parse(dv.dataset.d), df = document.getElementById('vd-df'); ['id', 'name', 'domain', 'email', 'phone', 'country', 'city', 'notes'].forEach(function (k) { df[k].value = d[k] || ''; }); (df.querySelector('[name=status][value="' + (d.status || 'potential') + '"]') || {}).checked = true; df.querySelectorAll('[name=rating]').forEach(function (r) { r.checked = +r.value === +d.rating; }); df._rev = d.rev; df._was = { name: d.name, domain: d.domain, email: d.email, phone: d.phone, country: d.country, city: d.city, notes: d.notes, status: d.status, rating: +d.rating || 0 }; df._s = sig(df); var dd3 = document.getElementById('vd-dadd'); dd3.hidden = false; dd3.open = true; df.name.focus(); }
    if (dv && e.target.closest('[data-dd]')) { var d2 = JSON.parse(dv.dataset.d); ask(delQ(d2.name, d2.np, 0, +d2.nv, true)).then(function (ok) { if (ok) post({ action: 'del', id: d2.id }).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); dlg.dataset.dirty = 1; refresh(); }); }); }
  });
  document.getElementById('vd-del').onclick = function () { var j = lastJ || {}; ask(delQ((j.v || {}).name, (j.contacts || []).length, (j.dist || []).length, (j.of || []).length, isD)).then(function (ok) { if (ok) rm({ id: cur }); }); };
  // سؤال الحذف يذكر الشركة وما يُحذف معها وما يبقى
  function delQ(nm, ppl, ds, of, dist) { var a = [(dist ? L.delQd : L.delQ).replace('%s', function () { return nm || ''; })]; if (+ppl) a.push(L.delPpl.replace('%s', vdN(ppl, 'ppl'))); if (+ds) a.push(L.delLk.replace('%s', vdN(ds, 'dist'))); if (+of) a.push(L.delLk.replace('%s', vdN(of, 'vend'))); a.push(L.delBack); return a.join('\n'); }
  function rm(o) { o.action = 'del'; return post(o).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); gone(j.trash || [], j.denied); }); }
  // الصفحة تُحدَّث بعد الحذف، فيُحفظ رقم السلة ليظهر «تراجع» بعدها
  var UNDO = 'vd-undo';
  function gone(tr, deny) { if (deny) toast((L.denied || '%s').replace('%s', deny), 'error'); try { if (tr.length) sessionStorage.setItem(UNDO, JSON.stringify({ t: Date.now(), ids: tr })); } catch (e) {} dlg.dataset.dirty = ''; setTimeout(again, deny ? 1800 : 0); }
  window.vdUndo = function (ids, msg, done) { var t = window.fxToast && fxToast(msg, 'success'); if (!t) return; if (t.querySelector('[data-undo]')) return; var b = document.createElement('button'); b.type = 'button'; b.className = 'underline font-bold ms-2'; b.dataset.undo = 1; b.textContent = L.undo; clearTimeout(t._tm); t._tm = setTimeout(t._hide, 9000);
    b.onclick = function () { b.disabled = true; post({ action: 'restore', ids: ids.join(',') }).then(function (j) { t._hide(); if (!j.ok) return toast(j.error || L.err, 'error'); if (j.failed) toast(j.error, 'error'); toast(L.backOk); setTimeout(done, j.failed ? 1800 : 300); }); }; t.appendChild(b); };
  (function () { var u = null; try { u = JSON.parse(sessionStorage.getItem(UNDO) || 'null'); sessionStorage.removeItem(UNDO); } catch (e) {} if (!u || Date.now() - u.t > 60000) return; var go = function () { vdUndo(u.ids, L.delN.replace('%s', u.ids.length), again); }; if (document.readyState === 'complete') go(); else window.addEventListener('load', go); })();
  // سلة المحذوفات: 30 يومًا
  (function () { var d = document.getElementById('vd-tr'), b = document.getElementById('vd-tr-btn'), ul = document.getElementById('vtr-l'), mo = document.getElementById('vtr-more'), n = 0, back = false; if (!d || !b) return;
    function load(add) { if (!add) { n = 0; ul.innerHTML = ''; } mo.hidden = true; ul.setAttribute('aria-busy', 'true'); post({ action: 'trash', off: n }).then(function (j) { ul.removeAttribute('aria-busy'); if (!j.ok) { ul.innerHTML = add ? ul.innerHTML : '<li><span>' + esc(j.error || L.err) + '</span></li>'; mo.hidden = !add; return; }
      n += j.items.length; mo.hidden = n >= j.n; if (!n) { ul.innerHTML = '<li><span>' + esc(L.trNo) + '</span></li>'; return; }
      ul.insertAdjacentHTML('beforeend', j.items.map(function (x) { return '<li><span><b dir="auto">' + esc(x.name || L.noName) + '</b><small>' + [x.kind === 'rfq' ? L.trRfq : L.trCo, x.who, x.at, x.days ? L.trDays.replace('%s', x.days) : ''].filter(Boolean).map(function (y) { return '<bdi>' + esc(y) + '</bdi>'; }).join(' · ') + '</small></span><button type="button" class="btn-ghost !py-1.5 !text-xs" data-back="' + x.id + '">' + esc(L.back1) + '</button></li>'; }).join('')); }); }
    b.onclick = function () { back = false; d.showModal(); load(); }; mo.onclick = function () { load(true); };
    d.addEventListener('click', function (e) { if (e.target.closest('[data-tr-close]')) return d.close(); var x = e.target.closest('[data-back]'); if (!x) return; x.disabled = true;
      post({ action: 'restore', ids: x.dataset.back }).then(function (j) { if (!j.ok) { x.disabled = false; return toast(j.error || L.err, 'error'); } back = true; toast(L.backOk); load(); }); });
    d.addEventListener('close', function () { if (back) again(); }); })();

  // حذف من القائمة، وبالجملة، وتصدير CSV
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-rm]'); if (!b) return; e.stopPropagation(); var r = b.closest('[data-mk-row]');
    ask(delQ(r.dataset.n, r.dataset.sPpl, r.dataset.dn, r.dataset.ofn, L.k0 === 'dist')).then(function (ok) { if (ok) rm({ id: r.dataset.id }); }); });
  function selected() { return [].slice.call(root.querySelectorAll('[data-mk-row]')).filter(function (r) { var c = r.querySelector('[data-mk-check]'); return c && c.checked; }); }
  var rs = document.getElementById('vd-rm-sel'); if (rs) rs.onclick = function () { var s = selected(); if (!s.length) return; picked().then(function (ids) { ask(L.confirmRmN.replace('%s', ids.length)).then(function (ok) { if (ok) rmAll(ids); }); }, function () { toast(L.net || L.err, 'error'); }); };
  // المحدد، أو كل نتائج البحث إن اختيرت كلها
  function picked() { return list && list.allMode() ? getJ(lsUrl('ids', list.state(), 0)).then(function (j) { if (!j.ok) throw 0; return j.ids; }) : Promise.resolve(selected().map(function (r) { return r.dataset.id; })); }
  function rmAll(ids) { var tr = [], deny = 0, i = 0; (function next() { var c = ids.slice(i, i += 500); if (!c.length) return gone(tr, deny); post({ action: 'del', ids: c.join(',') }).then(function (j) { if (!j.ok) { toast(j.error || L.err, 'error'); return tr.length ? gone(tr, deny) : 0; } tr = tr.concat(j.trash || []); deny += j.denied || 0; next(); }); })(); }
  var cb = document.getElementById('vd-csv'); if (cb) cb.onclick = function () { cb.disabled = true;
    picked().then(function (ids) { return post({ action: 'csv', k: L.k, ids: ids.join(',') }); }, function () { return { ok: false, error: L.net }; }).then(function (j) { cb.disabled = false; if (!j.ok) return toast(j.error || L.err, 'error'); csv([j.head].concat(j.rows)); }); };
  function csv(rows) {
    var csv = '\ufeff' + rows.map(function (r) { return r.map(function (x) { x = String(x); if (/^[=+\-@\t\r]/.test(x) && !/^[+-]?[\d\s().-]+$/.test(x) || x.charAt(0) === '=') x = "'" + x; /* لا تُنفَّذ كصيغة في Excel */ return '"' + x.replace(/"/g, '""') + '"'; }).join(','); }).join('\r\n');
    var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' })); a.download = 'vendors.csv'; a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 5000); };
  // إجراءات الشركات المحددة: الحالة، وإضافة خدمة، والربط بمورد، وطلب تسعير
  var bk = document.getElementById('vd-bk'), bkB = document.getElementById('vd-bk-b');
  if (bk) { var bkIds = [], bkOp = '', bkV = '', bkT = 0;
    var bkBody = function () { var h = ''; document.getElementById('vd-bk-t').textContent = L.bkT[bkOp] + ' · ' + vdN(bkIds.length, 'co'); bkV = '';
      if (bkOp === 'status') h = '<div class="vd-bk-l">' + Object.keys(L.st).map(function (k) { return '<label><input type="radio" name="bkv" value="' + k + '"><span>' + esc(L.st[k]) + '</span></label>'; }).join('') + '</div>';
      else h = '<label class="pr-fl"><input id="vd-bk-q" maxlength="80" autocomplete="off" placeholder=" " dir="auto"><span>' + esc(bkOp === 'svc' ? L.bkSvc : L.bkVend) + '</span></label><div class="vd-bk-l" id="vd-bk-r"></div>';
      document.getElementById('vd-bk-c').innerHTML = h; document.getElementById('vd-bk-go').disabled = true; if (bkOp === 'svc') bkSvc(''); var i = document.getElementById('vd-bk-q'); if (i) setTimeout(function () { i.focus(); }, 30); };
    var bkRow = function (v, t) { return '<label><input type="radio" name="bkv" value="' + esc(v) + '"><span dir="auto">' + esc(t) + '</span></label>'; };
    var bkSvc = function (q) { var a = V.kb.filter(function (x) { return !q || x.toLowerCase().indexOf(q.toLowerCase()) >= 0; }), h = a.slice(0, 40).map(function (x) { return bkRow(x, x); }).join(''); if (q && !V.kb.some(function (x) { return x.toLowerCase() === q.toLowerCase(); })) h = bkRow(q, '+ ' + q) + h; document.getElementById('vd-bk-r').innerHTML = h; };
    bk.addEventListener('input', function (e) { if (e.target.id !== 'vd-bk-q') return; var q = e.target.value.trim(); bkV = ''; document.getElementById('vd-bk-go').disabled = true; if (bkOp === 'svc') return bkSvc(q); clearTimeout(bkT); var bx = document.getElementById('vd-bk-r'); if (!q) { bx.innerHTML = ''; return; }
      bkT = setTimeout(function () { post({ action: 'dsearch', id: 0, q: q, dir: 'of' }).then(function (j) { var i = document.getElementById('vd-bk-q'); if (!i || i.value.trim() !== q) return; var it = j.items || []; bx.innerHTML = it.map(function (x) { return bkRow(x.id, x.name + (x.domain ? ' · ' + x.domain : '')); }).join('') || '<p class="text-sm text-ink-500">' + esc(j.ok ? L.noRes : j.error || L.err) + '</p>'; }); }, 250); });
    bk.addEventListener('change', function (e) { if (e.target.name === 'bkv') { bkV = e.target.value; document.getElementById('vd-bk-go').disabled = false; } });
    bk.addEventListener('click', function (e) { if (e.target.closest('[data-bk-x]')) bk.close(); });
    document.getElementById('vd-bk-go').onclick = function () { var b = this, i = 0, n = 0, sk = 0; if (!bkV) return; b.disabled = true;
      (function next() { var c = bkIds.slice(i, i += 500); if (!c.length) { bk.close(); try { sessionStorage.setItem('vd-said', (n ? L.bkDone.replace('%s', vdN(n, 'co')) + ' ' : '') + (sk ? L.bkSkip.replace('%s', vdN(sk, 'co')) : '')); } catch (x) {} return again(); }
        post({ action: 'bulk', op: bkOp, v: bkV, ids: c.join(',') }).then(function (j) { if (!j.ok) { b.disabled = false; return toast(j.error || L.err, 'error'); } n += j.n; sk += j.skip; next(); }); })(); };
    bkB.addEventListener('change', function () { var o = bkB.value; bkB.value = ''; if (!o) return; picked().then(function (ids) { if (!ids.length) return; if (o === 'rfq') { if (window.vdRfqWith) vdRfqWith(ids.map(Number)); return; } bkIds = ids; bkOp = o; bkBody(); bk.showModal(); }, function () { toast(L.net || L.err, 'error'); }); }); }
  try { var said = sessionStorage.getItem('vd-said'); if (said) { sessionStorage.removeItem('vd-said'); window.addEventListener('load', function () { toast(said); }); } } catch (e) {}
  drawPick();
  window.vdOpen = open; if (/^#v=\d+$/.test(location.hash)) { var hv = +location.hash.slice(3); setTimeout(function () { window.vdOpen(hv); }, 0); } // رابط مباشر إلى شركة، مثلًا من صفحة البريد
})();

/* تسعير RFQ: رفع الملف ← تحليله وترشيح الشركات لكل بند ← معاينة رسالة مستقلة لكل شركة ← الإرسال */
(function () {
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  var d = document.getElementById('vd-rfq'), b = document.getElementById('vd-rfq-btn'); if (!d || !b) return;
  var V = window.VD || {}, R = V.R || {}, T = function (k) { return R[k] || k; };
  var $ = function (id) { return document.getElementById(id); };
  var f = $('rfq-file'), drop = $('rfq-drop'), ch = $('rfq-chosen'), fn = $('rfq-fn'), nx = $('rfq-next'), up = $('rfq-up'), res = $('rfq-res'), back = $('rfq-back');
  var esc = function (x) { return String(x == null ? '' : x).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var kb = function (n) { return Math.max(1, Math.round((n || 0) / 1024)) + ' KB'; };
  b.addEventListener('click', function () { d.showModal(); });
  d.querySelectorAll('[data-rfq-close]').forEach(function (x) { x.addEventListener('click', function () { if (f) away(); else d.close(); }); });
  if (!f) return;
  var J = null, sel = {}, step = 'up', G = null, C = {}, order = [], senders = {}, links = {}, rid = 0, plan = [], sendWith = '', busy = false, did = 0, dT = null, gen = 0, sq = Promise.resolve();
  var EN = document.documentElement.lang === 'en';
  var nItems = function (n) { return vdN(n, 'item'); };
  var nMsgs = function (n) { return EN ? n + (n === 1 ? ' email ready' : ' emails ready') : n + ' ' + (n >= 3 && n <= 10 ? 'رسائل جاهزة' : 'رسالة جاهزة'); };
  var nCos = function (n) { return vdN(n, 'co'); };
  /* مؤشر الخطوات أعلى النافذة */
  var hd = d.querySelector('.rfq-hd'), sub = hd && hd.querySelector('p'), sub0 = sub ? sub.textContent : '';
  var SUBS = [sub0, T('اختر لكل بند الشركات التي سيصلها الطلب.'), T('راجع رسالة كل شركة قبل الإرسال.'), T('نرسل لكل شركة رسالتها المستقلة.')];
  var stp = document.createElement('ol'); stp.className = 'rfq-steps'; stp.innerHTML = [T('رفع الملف'), T('البنود والشركات'), T('مراجعة الرسائل'), T('الإرسال')].map(function (x, k) { return '<li data-s="' + k + '"><span>' + (k + 1) + '</span><b>' + esc(x) + '</b></li>'; }).join('');
  if (hd) hd.insertAdjacentElement('afterend', stp);
  function setStep(k, done) { stp.querySelectorAll('li').forEach(function (li, i) { li.classList.toggle('on', i === k && !done); li.classList.toggle('ok', !!(i < k || (done && i === k))); }); if (sub) sub.textContent = SUBS[k] || sub0; }
  setStep(0);
  stp.addEventListener('click', function (e) { var li = e.target.closest('li.ok'); if (!li || busy || step === 'end' || step === 'sending') return; var k = +li.dataset.s;
    if (k === 1 && step === 'prep') drawItems(); else if (k === 0 && (step === 'items' || step === 'prep')) vdAsk(T('يُحفظ هذا الطلب مسودة في «التسعيرات السابقة» لتكمله متى شئت. هل تبدأ طلبًا جديدًا؟'), { ok: T('طلب جديد') }).then(function (ok) { if (ok) reset(); }); });
  var dst = document.createElement('span'); dst.className = 'rfq-dst'; dst.hidden = true; dst.setAttribute('role', 'status'); var dfail = false, dtry = null;
  var meta = document.createElement('span'); meta.className = 'rfq-meta'; nx.parentNode.insertBefore(meta, nx.parentNode.firstChild); nx.parentNode.insertBefore(dst, meta.nextSibling);
  dst.addEventListener('click', function (e) { if (e.target.closest('button')) dsave(true); });
  function dstat(s) { dfail = s === 'bad'; clearTimeout(dtry); dst.hidden = !s; dst.className = 'rfq-dst ' + s; dst.innerHTML = s === 'ok' ? '✓ ' + esc(T('حُفظت المسودة')) : s === 'busy' ? esc(T('نحفظ المسودة…')) : s === 'bad' ? esc(T('تعذّر حفظ المسودة')) + ' <button type="button">' + esc(T('أعد المحاولة')) + '</button>' : ''; if (dfail) dtry = setTimeout(function () { dsave(true); }, 6000); }
  function away() { if (busy) return; if (!dfail) return d.close(); vdAsk(T('آخر تعديلاتك على المسودة لم تُحفظ لتعذّر الاتصال. هل تغلق وتفقدها؟'), { ok: T('أغلق دون حفظ'), danger: true }).then(function (ok) { if (ok) d.close(); }); }
  d.addEventListener('cancel', function (e) { if (e.target === d && (busy || dfail)) { e.preventDefault(); away(); } });
  window.addEventListener('beforeunload', function (e) { if (busy) { e.preventDefault(); e.returnValue = ''; } });
  var go = document.createElement('button'); go.type = 'button'; go.className = 'btn-primary'; go.hidden = true; nx.parentNode.appendChild(go);
  var picker = document.createElement('input'); picker.type = 'file'; picker.hidden = true; d.appendChild(picker); var pickFor = null;
  function post(o, file) { var fd = new FormData(); fd.append('_csrf', V.csrf); Object.keys(o).forEach(function (k) { [].concat(o[k]).forEach(function (v) { fd.append(Array.isArray(o[k]) ? k + '[]' : k, v); }); }); if (file) fd.append('file', file);
    return fetch(V.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': V.csrf } }).then(function (r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (e) { /* صفحة خطأ من الخادم بدل JSON */ throw new Error(r.status === 413 ? T('حجم الملف أكبر من المسموح على الخادم.') : r.status >= 500 ? T('تعذّر الاتصال بالخادم مؤقتًا. أعد المحاولة بعد قليل.') : r.status === 401 ? T('انتهت جلستك، سجّل الدخول مرة أخرى للمتابعة.') : T('حدثت مشكلة.')); } }); }); }
  function pick(file) { if (!file) return; var dt = new DataTransfer(); dt.items.add(file); f.files = dt.files; fn.textContent = file.name + ' · ' + kb(file.size); drop.hidden = true; ch.hidden = false; nx.disabled = false; }
  var cls = d.querySelector('.rfq-ft [data-rfq-close]'), cls0 = cls ? cls.textContent : '';
  function reset() { if (did) dsave(true); did = 0; dstat(''); gen++; clearInterval(pT); pT0 = 0; /* أي تحليل أو تحميل جارٍ لطلب سابق يُهمَل */ if (cls) cls.textContent = cls0; R0 = {}; errMsg = ''; f.value = ''; drop.hidden = false; ch.hidden = true; nx.disabled = true; nx.hidden = false; go.hidden = true; up.hidden = false; res.hidden = true; res.innerHTML = ''; back.hidden = true; back.disabled = false; d.classList.remove('rfq-wide'); J = null; sel = {}; C = {}; G = null; step = 'up'; rid = 0; plan = []; meta.textContent = ''; setStep(0); }
  f.addEventListener('change', function () { pick(f.files[0]); });
  ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('on'); }); });
  ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('on'); }); });
  drop.addEventListener('drop', function (e) { pick(e.dataTransfer.files[0]); });
  drop.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); f.click(); } });
  $('rfq-clear').addEventListener('click', reset);
  back.addEventListener('click', function () { if (step === 'prep') return drawItems(); if (step === 'items') return vdAsk(T('يُحفظ هذا الطلب مسودة في «التسعيرات السابقة» لتكمله متى شئت. هل تبدأ طلبًا جديدًا؟'), { ok: T('طلب جديد') }).then(function (ok) { if (ok) reset(); }); reset(); });
  d.addEventListener('close', function () { if (step === 'end') return reset(); if (did && did === mine0 && J === J0 && step === 'items' && !full()) { var e0 = did; did = mine0 = 0; clearTimeout(dT); dstat(''); sq = sq.then(function () { return post({ action: 'rfq_del', id: e0 }); }).catch(function () {}); return; } dsave(true); });
  function loading(t, sub) { res.innerHTML = '<div class="rfq-load"><span class="rfq-spin"></span><b>' + esc(t) + '</b>' + (sub ? '<small>' + esc(sub) + '</small>' : '') + '</div>'; }
  /* المسودة: كل ملف يُرفع يُحفظ في «التسعيرات السابقة» عند الخطوة التي وقف عندها المستخدم، ويكمل منها لاحقًا */
  function snap() { var j = JSON.parse(JSON.stringify(J)); j.items = (j.items || []).filter(function (it) { return !(it.fresh && !String(it.item || '').trim()); }); j.items.forEach(function (it) { delete it.edit; delete it.fresh; delete it.esv; delete it.busy; });
    var c = JSON.parse(JSON.stringify(C)); Object.keys(c).forEach(function (k) { if (!c[k] || typeof c[k] !== 'object') return void delete c[k]; delete c[k].edk; (c[k].extra || []).forEach(function (x) { delete x.edit; }); });
    return { J: j, sel: sel, C: c, G: G, order: order }; }
  var rv = {}, bad = 0;
  /* الطلب اليدوي: المسودة تُنشأ مع أول محتوى يُكتب، وتُحذف إن أُغلقت النافذة وقد أصبحت فارغة */
  var J0 = null, mk0 = false, pend = null, mine0 = 0;
  function full() { return !!(J.title || J.client || J.deadline || J.items.some(function (it) { return String(it.item || '').trim() || String(it.qty || '').trim() || String(it.spec || '').trim(); }) || [].some.call(res.querySelectorAll('[data-ef]'), function (x) { return String(x.value || '').trim(); })); }
  function pay() { return { action: 'rfq_dsave', step: step, state: JSON.stringify(snap()), title: J.title || '', client: J.client || '', deadline: J.deadline || '' }; }
  function mkDraft() { var j0 = J; if (mk0) { pend = pay(); return; } mk0 = true; pend = pay();
    post({ action: 'rfq_dnew' }).then(function (r) { mk0 = false; if (!r || !r.ok) throw 0; if (J === j0 && !did) { did = mine0 = r.id; rv[did] = r.rev || ''; dsave(true); return; } pend.id = r.id; pend.rev = r.rev || ''; return post(pend); }).catch(function () { mk0 = false; if (J === j0) dstat('bad'); }); }
  function dsave(now) { if (!did && J && J === J0 && !busy && ['items', 'prep'].indexOf(step) >= 0 && full()) return mkDraft(); if (!did || !J || busy || ['items', 'prep'].indexOf(step) < 0) return; clearTimeout(dT); var id = did;
    var go1 = function () { if (!J || did !== id) return; var o = { action: 'rfq_dsave', id: id, step: step, state: JSON.stringify(snap()), title: J.title || '', client: J.client || '', deadline: J.deadline || '' };
      /* الحفظ بالدور: كل حفظ يحمل رقم النسخة التي عاد بها ما قبله، فلا يمحو تعديل نافذة أخرى */
      sq = sq.then(function () { if (bad === id) return; o.rev = rv[id] || ''; if (did === id) dstat('busy'); return post(o).then(function (j) { if (j && j.ok) { rv[id] = j.rev; if (did === id) dstat('ok'); return; } if (j && (j.conflict || j.gone)) { if (did === id) dstat(''); if (did === id && !busy) { bad = id; fail(j.error); } return; } throw 0; }); }).catch(function () { if (did === id) dstat('bad'); else if (window.fxToast) fxToast(T('تعذّر حفظ المسودة'), 'error'); }); };
    if (now) go1(); else dT = setTimeout(go1, 1200); }
  ['input', 'change', 'click'].forEach(function (ev) { res.addEventListener(ev, function () { setTimeout(function () { dsave(); }, 0); }); });
  window.vdRfqResume = function (id) {
    if (busy) return; reset(); if (!d.open) d.showModal(); up.hidden = true; res.hidden = false; nx.hidden = true; d.classList.add('rfq-wide'); setStep(1); loading(T('نفتح المسودة…'), ''); var tries = 0, g0 = gen;
    (function ld() { if (g0 !== gen) return; post({ action: 'rfq_dload', id: id }).then(function (j) { if (g0 !== gen) return;
      if (!j || !j.ok) throw new Error((j && j.error) || T('حدثت مشكلة.'));
      if (j.step === 'analyzing') { prog(j.p, j.file, j.el); if (++tries < 120) return void setTimeout(ld, 3000); throw new Error(T('تعذّر تحليل الملف.')); }
      var st = j.state || {}; did = j.id; rv[did] = j.rev || ''; bad = 0;
      if (!st.J || !st.J.items) { var f0 = st.J || {}; /* التحليل تعذّر: نكمل يدويًا والملف مرفق */
        J = { o: { title: '', client: '', deadline: '' }, title: '', client: '', deadline: '', file: f0.file || '', tok: f0.tok || '', size: f0.size || 0, nv: 0, items: [{ item: '', qty: '', spec: '', services: [], vendors: [], edit: true, fresh: true }] }; sel = {}; drawItems(); fail((st.err ? st.err + ' ' : '') + T('أعد تحليل الملف، أو أدخل البنود يدويًا.'), f0.tok && !(j.missing || {})[f0.tok] ? j.id : 0); return; }
      J = st.J; sel = st.sel || {}; C = st.C || {}; G = st.G || null; order = st.order || [];
      var mx = 0; JSON.stringify(st).replace(/"(?:uid|k)":"[ix](\d+)"/g, function (_, n) { mx = Math.max(mx, +n); }); uidN = Math.max(uidN, mx);
      var miss = j.missing || {}, mk = Object.keys(miss), gone = function (a) { return !miss[a.tok]; };
      if (mk.length) { if (G) G.atts = (G.atts || []).filter(gone); Object.keys(C).forEach(function (k) { C[k].own = (C[k].own || []).filter(gone); }); if (miss[J.tok]) J.tok = ''; }
      var blank = !(J.items || []).length; if (blank) J.items = [{ item: '', qty: '', spec: '', services: [], vendors: [], edit: true, fresh: true }];
      if (J.dl0 == null) preselect();
      if (j.step === 'prep' && G) { nx.hidden = true; go.hidden = false; back.hidden = false; back.disabled = false; prep(); } else drawItems();
      if (blank && J.tok) fail(T('لم تُستخرج بنود من هذا الملف بعد. أعد تحليل الملف، أو أدخل البنود يدويًا.'), j.id);
      if (mk.length) setTimeout(function () { fail(T('بعض الملفات المرفقة لم تعد متاحة فأُزيلت:') + ' ' + mk.map(function (k) { return miss[k]; }).join('، ')); }, 0);
    }).catch(function (e) { if (g0 !== gen) return; res.innerHTML = '<div class="rfq-err">' + esc(e.message || T('حدثت مشكلة.')) + '</div>'; back.hidden = false; back.disabled = false; back.textContent = T('طلب جديد'); }); })();
  };
  /* شاشة التحليل الحية: ما وجدناه في الملف خطوة بخطوة بدل الانتظار الصامت */
  var pT = null, pT0 = 0;
  function prog(p, fn, el) {
    if (el != null) pT0 = Date.now() - el * 1000; else if (!pT0) pT0 = Date.now();
    var mm = function (x) { x = Math.max(0, Math.round(x)); return Math.floor(x / 60) + ':' + ('0' + x % 60).slice(-2); }, n = function (v) { return (+v || 0).toLocaleString('en-US'); };
    var li = function (st, t, body) { return '<li class="rfq-pg-' + st + '"><span class="rfq-pg-i"></span><div><b>' + esc(t) + '</b>' + (body || '') + '</div></li>'; };
    var chips = function (a, c) { return '<div class="rfq-pg-chips">' + a.map(function (x) { return '<span class="' + c + '" dir="auto">' + esc(x) + '</span>'; }).join('') + '</div>'; };
    var h = '<div class="rfq-pg"><div class="rfq-pg-h"><span class="rfq-spin"></span><div><b>' + esc(T('نحلّل طلب التسعير')) + '</b><small dir="auto">' + esc(fn || '') + '</small></div><span class="rfq-pg-t" dir="ltr">' + mm((Date.now() - pT0) / 1000) + '</span></div><ol>' + li('done', T('رُفع الملف'));
    if (!p || p.ph === 'read') h += li('on', T('نقرأ نص الملف…'));
    else {
      h += li('done', T('قرأنا الملف'), '<small><bdi>' + n(p.chars) + '</bdi> ' + esc(T('حرف')) + ' · <bdi>' + n(p.words) + '</bdi> ' + esc(T('كلمة')) + '</small>');
      var b = p.nv ? '<small>' + esc(T('موردون من سجلّك مذكورون بالاسم:')) + ' <bdi>' + p.nv + '</bdi></small>' + chips(p.vendors || [], 'v') : '<small>' + esc(T('لم يُذكر أيّ من مورديك بالاسم، وسنرشّحهم حسب الخدمات.')) + '</small>';
      if (p.ns) b += '<small>' + esc(T('خدمات من قاعدة المعرفة وردت في الملف:')) + ' <bdi>' + p.ns + '</bdi></small>' + chips(p.services || [], 's');
      if (p.dates && p.dates.length) b += '<small>' + esc(T('تواريخ في الملف (قد يكون بينها آخر موعد):')) + '</small>' + chips(p.dates, 'd');
      h += li('done', T('قراءة سريعة لمحتوى الملف'), b);
      if (p.heads && p.heads.length) h += li('done', T('أقسام وعناوين في الملف'), '<ul class="rfq-pg-heads">' + p.heads.map(function (x) { return '<li dir="auto">' + esc(x) + '</li>'; }).join('') + '</ul>');
      h += li('on', T('الذكاء الاصطناعي يستخرج البنود ويرشّح الموردين لكل بند…'), '<small>' + esc(T('أرسلنا الملف لعدة نماذج في الوقت نفسه، ونأخذ أول إجابة صحيحة. يمكنك إغلاق النافذة، والنتيجة تُحفظ مسودة في «التسعيرات السابقة».')) + '</small>');
    }
    res.innerHTML = h + li('wait', T('مراجعة البنود واختيار الشركات')) + '</ol></div>';
    clearInterval(pT); pT = setInterval(function () { var e = res.querySelector('.rfq-pg-t'); if (!e) { clearInterval(pT); pT0 = 0; return; } e.textContent = mm((Date.now() - pT0) / 1000); }, 1000);
  }
  /* إعادة تحليل ملف المسودة نفسه دون رفعه من جديد */
  function reBtn(id) { return id ? '<button type="button" class="rfq-re" data-rean="' + id + '">↻ ' + esc(T('أعد تحليل الملف')) + '</button>' : ''; }
  res.addEventListener('click', function (e) { var b = e.target.closest('[data-rean]'); if (!b) return; var id = +b.dataset.rean, g0 = gen;
    var has = J && step === 'items' && (J.items || []).some(function (x) { return String(x.item || '').trim(); });
    (has ? window.vdAsk(T('سيحلّ التحليل الجديد محل البنود التي أدخلتها. هل تتابع؟'), { ok: T('أعد التحليل') }) : Promise.resolve(true)).then(function (y) { if (!y || g0 !== gen) return; b.disabled = true;
      post({ action: 'rfq_reanalyze', id: id }).then(function (r) { if (g0 !== gen) return; if (!r || !r.ok) throw new Error((r && r.error) || T('حدثت مشكلة.')); clearTimeout(dT); did = 0; window.vdRfqResume(id); }).catch(function (x) { if (g0 !== gen) return; b.disabled = false; fail(x.message); }); }); });
  function fail(m, id) { var x = res.querySelector('.rfq-err.tmp'); if (x) x.remove(); res.insertAdjacentHTML('afterbegin', '<div class="rfq-err tmp">' + esc(m) + reBtn(id) + '</div>'); res.scrollTop = 0; }
  var ST = { active: ['rfq-st-a', 'نتعامل معهم'], potential: ['rfq-st-p', 'محتمل'] };
  function chosen() { var c = {}; Object.keys(sel).forEach(function (k) { Object.keys(sel[k]).forEach(function (v) { if (sel[k][v]) c[v] = 1; }); }); return Object.keys(c).map(Number); }
  function reachOf() { var m = {}; (J ? J.items : []).forEach(function (it) { it.vendors.forEach(function (v) { m[v.id] = v.reach; (v.dists || []).forEach(function (x) { m[x.id] = x.reach; }); }); }); return m; }
  function picked(u) { return Object.keys(sel[u] || {}).filter(function (k) { return sel[u][k]; }).length; }
  var uidN = 0, byU = function (u) { return J.items.filter(function (x) { return x.uid === u; })[0]; };
  function stamp() { J.items.forEach(function (it) { if (!it.uid) it.uid = 'i' + (++uidN); it.vendors = it.vendors || []; it.services = it.services || []; }); }
  /* آخر موعد: تاريخ ISO إن أمكن، ليعمل في السجل والتذكير */
  function iso(s2) { if (!s2) return ''; var m = String(s2).match(/(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})|(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})/); if (!m) return '';
    var y = m[1] || m[6], mo = m[2] || m[5], dd = m[3] || m[4]; return y + '-' + ('0' + mo).slice(-2) + '-' + ('0' + dd).slice(-2); }
  var iso0 = iso; iso = function (s2) { var r = iso0(s2); if (r || !s2 || !/\b(19|20)\d{2}\b/.test(String(s2))) return r; var t = Date.parse(String(s2).replace(/(\d)(st|nd|rd|th)\b/g, '$1')); if (isNaN(t)) return ''; var x = new Date(t); return x.getFullYear() + '-' + ('0' + (x.getMonth() + 1)).slice(-2) + '-' + ('0' + x.getDate()).slice(-2); };
  function updGo() { var ids = chosen(), n = ids.length, rm = reachOf(), noMail = ids.filter(function (id) { return !rm[id]; }).length;
    var bare = J ? J.items.filter(function (it) { return !picked(it.uid); }).length : 0;
    go.textContent = T('التالي: مراجعة الرسائل') + (n ? ' (' + n + ')' : ''); go.disabled = !n;
    meta.innerHTML = n || bare ? '<b>' + esc(nCos(n)) + '</b>' + (noMail ? ' · <em>' + noMail + ' ' + esc(T('بلا إيميل')) + '</em>' : '') + (bare ? ' · <em>' + esc(nItems(bare)) + ' ' + esc(T('دون شركة')) + '</em>' : '') : '';
    if (J) J.items.forEach(function (it) { var li = res.querySelector('[data-item="' + it.uid + '"]'); if (!li) return; var k = picked(it.uid); li.classList.toggle('rfq-miss', !k); var c = li.querySelector('[data-cnt]'); if (c) c.textContent = k ? k + ' ' + T('مختارة') : T('لم تُختر شركة'); }); }
  /* ---------- الخطوة 2: البنود والشركات بخانات اختيار ---------- */
  function row(v, i, dist) { var st = ST[v.status] || ['rfq-st-o', v.status || ''], on = sel[i] && sel[i][v.id];
    return '<label class="rfq-row' + (dist ? ' rfq-sub' : '') + (on ? ' on' : '') + (v.mine ? ' rfq-mine' : '') + '"><input type="checkbox" data-it="' + i + '" data-cid="' + v.id + '"' + (on ? ' checked' : '') + '><i class="' + st[0] + '" title="' + esc(T(st[1])) + '"></i><b>' + esc(v.name) + '</b>'
      + (dist ? '<small class="rfq-k">' + esc(T('موزّع')) + '</small>' : '') + (v.brand ? '<small class="rfq-bd">' + esc(T('مذكور في الملف')) + '</small>' : '')
      + (v.out ? '<button type="button" class="rfq-fo" data-asvc="' + v.id + '" data-u="' + i + '" title="' + esc(T('أضف التخصص إلى الشركة')) + '">' + esc(T('خارج التخصص')) + ' +</button>' : '')
      + ppChip(i, v.id) + (v.reach ? '' : '<small class="rfq-ne">' + esc(T('لا يوجد إيميل')) + '</small>') + '<a data-open="' + v.id + '" title="' + esc(T('فتح')) + '">↗</a></label>'; }
  /* آخر سعر وحدة قدّمته الشركة للبند نفسه أو لبند مشابه، من عروض الأسعار المسجّلة */
  var PP = {}, ppT = null;
  function ppChip(u, id) { var it = byU(u), x = it && PP[it.item] && PP[it.item][id]; if (!x) return '';
    return '<small class="rfq-pp' + (x[3] ? ' sim' : '') + '" title="' + esc([x[3], x[4]].filter(Boolean).join(' · ')) + '">' + esc(T(x[3] ? 'سعر بند مشابه' : 'آخر سعر للوحدة')) + (x[3] ? ' (<bdi>' + esc(x[3].length > 32 ? x[3].slice(0, 31) + '…' : x[3]) + '</bdi>)' : '') + ' <bdi dir="ltr">' + esc((+x[0]).toLocaleString('en-US') + (x[1] ? ' ' + x[1] : '')) + '</bdi> · <bdi dir="ltr">' + esc(x[2]) + '</bdi></small>'; }
  function ppLoad() { clearTimeout(ppT); ppT = setTimeout(function () { if (!J) return; var n = {}; J.items.forEach(function (it) { if (it.item && !it.edit && !PP[it.item]) n[it.item] = 1; }); n = Object.keys(n); if (!n.length) return;
    post({ action: 'rfq_prev', names: JSON.stringify(n) }).then(function (j) { if (!j || !j.ok) return; n.forEach(function (x) { PP[x] = (j.p || {})[x] || {}; });
      res.querySelectorAll('.rfq-row input[data-cid]').forEach(function (b) { var r = b.parentNode, h = ppChip(b.dataset.it, +b.dataset.cid); if (h && !r.querySelector('.rfq-pp')) r.querySelector('b').insertAdjacentHTML('afterend', h); }); }).catch(function () {}); }, 60); }
  function list(it, i, all) { var vs = it.vendors, show = all ? vs : vs.filter(function (v, k) { return k < 6 || v.mine || (sel[i] && (sel[i][v.id] || (v.dists || []).some(function (x) { return sel[i][x.id]; }))); });
    return show.map(function (v) { return row(v, i) + (v.dists || []).map(function (x) { return row(x, i, true); }).join(''); }).join('') + (vs.length > show.length ? '<button type="button" class="rfq-more" data-more="' + i + '">' + esc(T('عرض كل الشركات')) + ' (+' + (vs.length - show.length) + ')</button>' : ''); }
  /* اختيار تخصص البند: شرائح + بحث، ومنه تُعرض الشركات التي تقدّمه */
  var svcAll = null, svcP = null;
  function loadSvcs() { return svcP || (svcP = post({ action: 'rfq_svcs' }).then(function (j) { svcAll = (j && j.items) || []; }).catch(function () { svcP = null; })); }
  function esv(it) { return it.esv || (it.esv = (it.services || []).slice()); }
  function spHtml(it) { return '<div class="rfq-sp-b">' + esv(it).map(function (x, k) { return '<span class="rfq-sp-c" dir="auto">' + esc(x) + '<button type="button" data-spx="' + k + '" aria-label="' + esc(T('حذف')) + '">×</button></span>'; }).join('')
    + '<input type="search" data-spq autocomplete="off" dir="auto" placeholder="' + esc(esv(it).length ? T('أضف تخصصًا آخر…') : T('اختر التخصص أو ابحث عنه…')) + '"></div><div class="rfq-sp-l" hidden></div>'; }
  function spList(box) { var it = byU(box.dataset.sp), l = box.querySelector('.rfq-sp-l'), q = box.querySelector('[data-spq]').value.trim().toLowerCase(); if (!it) return; l.hidden = false;
    if (!svcAll) { l.innerHTML = '<small>' + esc(T('نحمّل التخصصات…')) + '</small>'; loadSvcs().then(function () { if (box.isConnected && svcAll) spList(box); }); return; }
    var on = {}; esv(it).forEach(function (x) { on[x.toLowerCase()] = 1; }); var r = svcAll.filter(function (x) { return !on[x[0].toLowerCase()] && (!q || x[0].toLowerCase().indexOf(q) >= 0); });
    l.innerHTML = r.length ? r.map(function (x) { return '<button type="button" data-spa="' + esc(x[0]) + '"><span dir="auto">' + esc(x[0]) + '</span><em class="' + (x[1] ? '' : 'z') + '">' + esc(nCos(x[1])) + '</em></button>'; }).join('') : '<small>' + esc(T('لا يوجد تخصص بهذا الاسم في قاعدة المعرفة.')) + '</small>'; }
  function spDraw(box, open) { box.innerHTML = spHtml(byU(box.dataset.sp)); var i = box.querySelector('[data-spq]'); if (open) { i.focus(); spList(box); } }
  res.addEventListener('focusin', function (e) { if (e.target.dataset && e.target.dataset.spq != null) spList(e.target.closest('[data-sp]')); });
  res.addEventListener('input', function (e) { if (e.target.dataset && e.target.dataset.spq != null) spList(e.target.closest('[data-sp]')); });
  res.addEventListener('keydown', function (e) { if (!e.target.dataset || e.target.dataset.spq == null) return; var bx = e.target.closest('[data-sp]'), l = bx.querySelector('.rfq-sp-l');
    if (e.key === 'Enter') { e.preventDefault(); var f1 = l.querySelector('[data-spa]'); if (f1 && !l.hidden) f1.click(); } else if (e.key === 'Escape' && !l.hidden) { e.preventDefault(); e.stopPropagation(); l.hidden = true; } else if (e.key === 'Backspace' && !e.target.value) { var it = byU(bx.dataset.sp); if (esv(it).length) { esv(it).pop(); spDraw(bx, true); } } });
  res.addEventListener('click', function (e) { var a = e.target.closest('[data-spa],[data-spx]'), bx = e.target.closest('[data-sp]'); res.querySelectorAll('[data-sp]').forEach(function (b) { if (b !== bx) b.querySelector('.rfq-sp-l').hidden = true; });
    if (!bx) return; if (a) { var it = byU(bx.dataset.sp), l = esv(it); if (a.dataset.spa != null) { if (l.length < 6) l.push(a.dataset.spa); } else l.splice(+a.dataset.spx, 1); return spDraw(bx, a.dataset.spa != null); } bx.querySelector('[data-spq]').focus(); });
  /* تغيّر التخصص: نجلب شركاته، ونُبقي ما اختاره المستخدم أو أضافه بنفسه */
  function bySvc(it) { var g0 = gen, u = it.uid, want = it.services.join('|'); it.busy = true; redrawItem(u);
    (it.services.length ? post({ action: 'rfq_bysvc', services: it.services }) : Promise.resolve({ ok: true, items: [] })).then(function (j) { if (g0 !== gen || !J || byU(u) !== it || it.services.join('|') !== want) return; if (!j || !j.ok) throw new Error((j && j.error) || T('حدثت مشكلة.'));
      var s = sel[u] = sel[u] || {}, old = {}, got = {}; it.vendors.forEach(function (v) { old[v.id] = v; }); var l = j.items.map(function (v) { got[v.id] = 1; var o = old[v.id]; if (o) { v.brand = o.brand; if (o.mine) v.mine = true; } return v; });
      it.vendors.forEach(function (v) { if (got[v.id]) return; var keep = v.mine || v.brand || s[v.id] || (v.dists || []).some(function (x) { return s[x.id]; }); if (keep) { if (it.services.length && !v.brand) v.out = 1; else delete v.out; l.push(v); } });
      it.vendors = l; if (!picked(u)) l.filter(function (v) { return v.status === 'active' && v.reach; }).slice(0, 3).forEach(function (v) { s[v.id] = true; }); delete it.busy; if (!it.edit) redrawItem(u); dsave(); })
      .catch(function (e) { if (g0 !== gen) return; delete it.busy; if (!it.edit) redrawItem(u); fail(e.message); }); }
  function itemHtml(it, k) { var u = it.uid;
    if (it.edit) return '<li data-item="' + u + '" class="rfq-ed"><span class="rfq-n">' + (k + 1) + '</span><div class="min-w-0 flex-1"><div class="rfq-edf">'
      + '<label class="rfq-lb">' + esc(T('البند')) + '<input class="rfq-in" data-ef="item" dir="auto" value="' + esc(it.item) + '" placeholder="' + esc(T('مثال: Cisco Catalyst 9300 48-port')) + '"></label>'
      + '<label class="rfq-lb rfq-edq">' + esc(T('الكمية')) + '<input class="rfq-in" data-ef="qty" dir="auto" value="' + esc(it.qty) + '"></label>'
      + '<label class="rfq-lb rfq-eds">' + esc(T('المواصفات')) + '<input class="rfq-in" data-ef="spec" dir="auto" value="' + esc(it.spec) + '"></label>'
      + '<div class="rfq-lb rfq-eds">' + esc(T('التخصص')) + '<div class="rfq-sp" data-sp="' + u + '">' + spHtml(it) + '</div><small>' + esc(T('بعد الحفظ نعرض الشركات التي تقدّم هذا التخصص لتختار منها.')) + '</small></div></div>'
      + '<div class="rfq-edb"><button type="button" class="btn-primary" data-esave="' + u + '">' + esc(T('حفظ')) + '</button><button type="button" class="btn-ghost" data-ecancel="' + u + '">' + esc(T('إلغاء')) + '</button></div></div></li>';
    return '<li data-item="' + u + '"' + (it.mine ? ' class="rfq-mine-li"' : '') + '><span class="rfq-n">' + (k + 1) + '</span><div class="min-w-0 flex-1"><div class="rfq-it"><b dir="auto">' + esc(it.item) + '</b>' + (it.qty ? '<span class="rfq-q">× ' + esc(it.qty) + '</span>' : '')
      + '<span class="rfq-iact"><button type="button" data-edit="' + u + '" title="' + esc(T('تعديل')) + '">✎</button><button type="button" data-idel="' + u + '" title="' + esc(T('حذف')) + '">' + ic('trash', 'w-4 h-4') + '</button></span></div>'
      + (it.spec ? '<p dir="auto">' + esc(it.spec) + '</p>' : '')
      + (it.services.length ? '<div class="rfq-svc">' + it.services.map(function (x) { return '<span>' + esc(x) + '</span>'; }).join('') + '</div>' : '')
      + '<div class="rfq-clh"><span data-cnt></span>' + (it.vendors.length ? '<button type="button" data-all="' + u + '">' + esc(T('اختر الكل')) + '</button><button type="button" data-none="' + u + '">' + esc(T('إلغاء الاختيار')) + '</button>' : '') + '</div>'
      + '<div class="rfq-cl" data-list="' + u + '">' + (it.busy ? '<span class="rfq-none"><i class="rfq-spin"></i> ' + esc(T('نبحث عن الشركات التي تقدّم هذا التخصص…')) + '</span>' : it.vendors.length ? list(it, u) : '<span class="rfq-none">' + (it.services.length ? esc(T('لا توجد شركة مسجّلة بهذا التخصص بعد. أضف أي شركة بالبحث.')) : esc(T('اختر تخصص البند لنعرض الشركات التي تقدّمه، أو أضف شركة بالبحث.')) + ' <button type="button" class="rfq-lnk" data-edit="' + u + '">' + esc(T('اختر التخصص')) + '</button>') + '</span>') + '</div>'
      + '<div class="rfq-find"><button type="button" class="rfq-add" data-find="' + u + '">+ ' + esc(T('أضف شركة')) + '</button></div></div></li>'; }
  function drawItems() {
    step = 'items'; var j = J; stamp(); setTimeout(function () { dsave(); }, 0); var n = j.items.length, h = '';
    h += '<div class="rfq-sum rfq-sum-ed"><div class="rfq-hf"><label class="rfq-lb rfq-hf-t">' + esc(T('عنوان الطلب')) + '<input class="rfq-in" data-hf="title" dir="auto" value="' + esc(j.title || '') + '" placeholder="' + esc(T('مثال: توريد أجهزة شبكات')) + '"></label>'
      + '<label class="rfq-lb">' + esc(T('العميل')) + '<input class="rfq-in" data-hf="client" dir="auto" value="' + esc(j.client || '') + '"></label>'
      + '<label class="rfq-lb">' + esc(T('آخر موعد للعروض')) + '<input class="rfq-in" type="date" data-hf="deadline" value="' + esc(iso(j.deadline)) + '"></label></div>'
      + '<div class="rfq-kpi"><span><b data-k="n">' + n + '</b>' + esc(T('البنود')) + '</span>' + (j.file ? '<span><b>' + (j.nv || 0) + '</b>' + esc(T('مورد مرشّح')) + '</span>' : '') + '</div></div>'
      + (j.dl0 && !j.deadline ? '<p class="rfq-hint">' + esc(T('الموعد في الملف')) + ': <span dir="auto">' + esc(j.dl0) + '</span></p>' : '')
      + '<p class="rfq-hint">' + esc(T('اختر لكل بند الشركات التي سيصلها الطلب. كل شركة تصلها رسالة مستقلة بالبنود المطلوبة منها فقط.')) + '</p>';
    h += '<ol class="rfq-items">' + j.items.map(itemHtml).join('') + '</ol><button type="button" class="rfq-additem" data-iadd>+ ' + esc(T('أضف بندًا')) + '</button>';
    res.innerHTML = h; nx.hidden = true; go.hidden = false; back.hidden = false; back.textContent = j.file ? T('ملف آخر') : T('ابدأ من جديد'); setStep(1); updGo(); mine(); ppLoad();
    var e1 = res.querySelector('.rfq-ed input'); if (e1) e1.focus();
  }
  function redrawItem(u) { var it = byU(u), li = res.querySelector('[data-item="' + u + '"]'); if (!it || !li) return drawItems(); li.outerHTML = itemHtml(it, J.items.indexOf(it)); updGo(); ppLoad(); }
  /* هل تخصص الشركة ضمن خدمات البند؟ */
  function fits(it, v) { var h = {}; (v.svc || []).forEach(function (x) { h[String(x).toLowerCase()] = 1; }); return (it.services || []).some(function (x) { return h[String(x).toLowerCase()]; }); }
  function askSvc(it, v) { /* سؤال بعد اختيار شركة من خارج التخصص: نضيف التخصص إليها أم نكمل دونه */
    return new Promise(function (ok) { var g = document.createElement('dialog'), done = null; g.className = 'rfq-sq w-[min(480px,92vw)] p-0 rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl';
      g.innerHTML = '<form method="dialog" class="p-6"><h3 class="text-base font-bold text-ink-900 mb-1">' + esc(T('هل تضيف التخصص إلى الشركة؟')) + '</h3><p class="text-sm text-ink-600 leading-7"><bdi><b>' + esc(v.name) + '</b></bdi> ' + esc(T('اختيرت للبند، لكنها غير مسجّلة بتخصصه. لو أضفت التخصص إليها، سنرشّحها تلقائيًا في الطلبات القادمة.')) + '</p>'
        + '<div class="rfq-sq-l">' + it.services.map(function (x, k) { return '<label><input type="checkbox" value="' + esc(x) + '"' + (k === 0 ? ' checked' : '') + '><span dir="auto">' + esc(x) + '</span></label>'; }).join('') + '</div>'
        + '<div class="flex flex-wrap justify-end gap-2 mt-6"><button type="button" class="btn-ghost" data-x>' + esc(T('لا، أكمل دون إضافة')) + '</button><button type="submit" class="btn-primary" data-ok>' + esc(T('نعم، أضف التخصص')) + '</button></div></form>';
      document.body.appendChild(g); var b = g.querySelector('[data-ok]'), pk = function () { return [].slice.call(g.querySelectorAll('input:checked')).map(function (x) { return x.value; }); };
      g.addEventListener('change', function () { b.disabled = !pk().length; }); g.querySelector('[data-x]').onclick = function () { g.close(); }; g.querySelector('form').onsubmit = function (e) { e.preventDefault(); done = pk(); g.close(); };
      g.addEventListener('close', function () { g.remove(); ok(done); }); g.showModal(); setTimeout(function () { b.focus(); }, 30); }); }
  function offerSvc(u, id) { var it = byU(u), v = it && it.vendors.filter(function (x) { return x.id === id; })[0], g0 = gen; if (!v || !it.services.length) return;
    askSvc(it, v).then(function (l) { if (!l || !l.length) return; return post({ action: 'rfq_addsvc', id: id, services: l }).then(function (j) { if (g0 !== gen) return; if (!j || !j.ok) throw new Error((j && j.error) || T('حدثت مشكلة.'));
      J.items.forEach(function (z) { z.vendors.forEach(function (w) { if (w.id !== id) return; svcAll = svcP = null; w.svc = j.svc; if (w.out && fits(z, w)) delete w.out; }); if (res.querySelector('[data-item="' + z.uid + '"]') && !z.edit && z.vendors.some(function (w) { return w.id === id; })) redrawItem(z.uid); }); dsave(); }); }).catch(function (e) { if (g0 === gen) fail(e.message); }); }
  function finder(u, box) { setTimeout(function () { find(u, box.querySelector('input')); }, 0); box.innerHTML = '<div class="rfq-fs"><input class="rfq-in" type="search" data-fq="' + u + '" placeholder="' + esc(T('اختر أي شركة، أو ابحث بالاسم أو الدومين أو التخصص')) + '" autocomplete="off"><div class="rfq-fr"></div></div>'; box.querySelector('input').focus(); }
  var fSeq = 0; function find(u, inp) { if (!inp) return; var out = inp.nextElementSibling, sq = ++fSeq; post({ action: 'rfq_find', q: inp.value.trim() }).then(function (j) { if (sq !== fSeq || !inp.isConnected) return; var it = byU(u), have = {}; if (!it) return; it.vendors.forEach(function (x) { have[x.id] = 1; });
      var l = j.items || []; l.forEach(function (x) { x.fit = !it.services.length || fits(it, x); }); l.sort(function (x, y) { return (have[x.id] ? 1 : 0) - (have[y.id] ? 1 : 0); }); out._items = l;
      out.innerHTML = l.length ? l.map(function (x, k) { return '<button type="button" data-fpick="' + k + '"' + (have[x.id] ? ' disabled' : '') + '><span class="rfq-fav">' + esc(String(x.name).charAt(0).toUpperCase()) + '</span><span><b>' + esc(x.name) + '</b><small><bdi>' + esc((x.svc || []).slice(0, 3).join(' · ') || x.domain || '') + '</bdi></small></span>' + (have[x.id] ? '<em>' + esc(T('مضافة')) + '</em>' : (x.fit ? '' : '<em class="rfq-fo">' + esc(T('خارج التخصص')) + '</em>') + (x.reach ? '' : '<em class="rfq-ne">' + esc(T('لا يوجد إيميل')) + '</em>')) + '</button>'; }).join('') : '<small class="rfq-fe">' + esc(T('لا توجد شركة بهذا الاسم. أضفها من «شركة جديدة» أولًا.')) + '</small>'; }).catch(function () {}); }
  var ft; res.addEventListener('input', function (e) {
    var hf = e.target.dataset.hf; if (hf && J) { J[hf] = e.target.value; e.target.classList.remove('rfq-bad'); return; }
    var u = e.target.dataset.fq; if (!u) return; clearTimeout(ft); var inp = e.target; ft = setTimeout(function () { find(u, inp); }, 250);
  });
  res.addEventListener('change', function (e) {
    var c = e.target.closest('input[type=checkbox][data-it]'); if (c) { var k = c.dataset.it; sel[k] = sel[k] || {}; sel[k][c.dataset.cid] = c.checked; res.querySelectorAll('input[data-it="' + k + '"][data-cid="' + c.dataset.cid + '"]').forEach(function (x) { x.checked = c.checked; x.closest('.rfq-row').classList.toggle('on', c.checked); }); updGo(); return; }
    var sn = e.target.closest('input[name=rfq-snd]'); if (sn) return updSend();
  });
  res.addEventListener('click', function (e) {
    var o = e.target.closest('[data-open]'); if (o) { e.preventDefault(); e.stopPropagation(); if (window.vdOpen) window.vdOpen(+o.dataset.open); return; }
    var m = e.target.closest('[data-more]'); if (m) { var i = m.dataset.more; m.parentNode.innerHTML = list(byU(i), i, true); return; }
    var al = e.target.closest('[data-all],[data-none]'); if (al) { var ix = al.dataset.all != null ? al.dataset.all : al.dataset.none, on = al.dataset.all != null, iv = byU(ix); sel[ix] = {};
      if (on) iv.vendors.forEach(function (v) { sel[ix][v.id] = true; (v.dists || []).forEach(function (x) { sel[ix][x.id] = true; }); });
      res.querySelector('[data-list="' + ix + '"]').innerHTML = list(iv, ix, on); updGo(); return; }
    var ed = e.target.closest('[data-edit]'); if (ed) { byU(ed.dataset.edit).edit = true; return redrawItem(ed.dataset.edit); }
    var es = e.target.closest('[data-esave]'); if (es) { var u1 = es.dataset.esave, it1 = byU(u1), li1 = es.closest('li'), nm = li1.querySelector('[data-ef=item]').value.trim(); if (!nm) { li1.querySelector('[data-ef=item]').focus(); return; }
      it1.item = nm; it1.qty = li1.querySelector('[data-ef=qty]').value.trim(); it1.spec = li1.querySelector('[data-ef=spec]').value.trim(); it1.edit = false; it1.mine = true; delete it1.fresh; var ns = esv(it1), ch1 = ns.join('|') !== (it1.services || []).join('|'); it1.services = ns; delete it1.esv; return ch1 ? bySvc(it1) : redrawItem(u1); }
    var ec = e.target.closest('[data-ecancel]'); if (ec) { var it2 = byU(ec.dataset.ecancel); if (it2.fresh) { J.items.splice(J.items.indexOf(it2), 1); delete sel[it2.uid]; return drawItems(); } it2.edit = false; delete it2.esv; return redrawItem(it2.uid); }
    var dl2 = e.target.closest('[data-idel]'); if (dl2) { var it3 = byU(dl2.dataset.idel); var gi = function () { J.items.splice(J.items.indexOf(it3), 1); delete sel[it3.uid]; drawItems(); }; if (picked(it3.uid) || it3.vendors.length) { vdAsk(T('حذف هذا البند من الطلب؟'), { danger: true }).then(function (ok) { if (ok) gi(); }); return; } return gi(); }
    if (e.target.closest('[data-iadd]')) { J.items.push({ item: '', qty: '', spec: '', services: [], vendors: JSON.parse(JSON.stringify(J.pre || [])), edit: true, fresh: true }); preSel(); return drawItems(); }
    var fd2 = e.target.closest('[data-find]'); if (fd2) return finder(fd2.dataset.find, fd2.parentNode);
    var fp = e.target.closest('[data-fpick]'); if (fp) { var fr = fp.closest('.rfq-fr'), x = fr._items[+fp.dataset.fpick], u3 = fr.previousElementSibling.dataset.fq, it4 = byU(u3);
      if (!it4.vendors.some(function (v) { return v.id === x.id; })) { x.mine = true; if (!x.fit) x.out = 1; delete x.fit; it4.vendors.push(x); } sel[u3] = sel[u3] || {}; sel[u3][x.id] = true; J.nv = (J.nv || 0) + 1; redrawItem(u3); if (x.out) offerSvc(u3, x.id); return; }
    var as = e.target.closest('[data-asvc]'); if (as) { e.preventDefault(); e.stopPropagation(); return offerSvc(as.dataset.u, +as.dataset.asvc); }
    var rb = e.target.closest('[data-re],[data-rd],[data-rs],[data-rc],[data-radd]'); if (rb) return rowAct(rb);
    var pv = e.target.closest('[data-pv]'); if (pv) { var cd = pv.closest('[data-card]'), v = pv.dataset.pv === 'view'; cd.querySelectorAll('[data-pv]').forEach(function (x) { x.classList.toggle('on', x === pv); });
      cd.querySelector('.rfq-epane').hidden = v; var box = cd.querySelector('.rfq-pv'); box.hidden = !v; if (v) box.innerHTML = pvHtml(+cd.dataset.card); return; }
    var a = e.target.closest('[data-act]'); if (a) act(a, e);
  });
  function preselect() { stamp(); if (J.dl0 == null) { J.dl0 = J.deadline || ''; J.deadline = iso(J.deadline); J.o = { title: J.title || '', client: J.client || '', deadline: J.deadline }; } J.items.forEach(function (it) { var u = it.uid; sel[u] = {}; var br = it.vendors.filter(function (v) { return v.brand; });
    var pk = br.length ? br : it.vendors.filter(function (v) { return v.status === 'active' && v.reach; }).slice(0, 3); pk.forEach(function (v) { sel[u][v.id] = true; }); }); }
  var man = $('rfq-manual'); if (man) man.addEventListener('click', function () { up.hidden = true; res.hidden = false; d.classList.add('rfq-wide');
    J = { o: { title: '', client: '', deadline: '' }, title: '', client: '', deadline: '', file: '', tok: '', nv: 0, items: [{ item: '', qty: '', spec: '', services: [], vendors: [], edit: true, fresh: true }] }; sel = {}; drawItems();
    J0 = J; });
  // بنود طلب بدأ من شركات محددة: كل بند جديد يبدأ بها مختارة
  function preSel() { if (!J.pre) return; stamp(); J.items.forEach(function (it) { if (sel[it.uid] || !it.fresh) return; sel[it.uid] = {}; J.pre.forEach(function (v) { sel[it.uid][v.id] = true; }); }); }
  window.vdRfqWith = function (ids) { if (busy) return; if (ids.length > 100 && window.fxToast) fxToast(T('يصل طلب التسعير إلى 100 شركة في المرة الواحدة، فاخترنا أول 100.'), 'info');
    post({ action: 'rfq_find', ids: ids.slice(0, 100).join(',') }).then(function (j) { if (!j || !j.ok) throw new Error((j && j.error) || T('حدثت مشكلة.')); reset(); if (!d.open) d.showModal(); up.hidden = true; res.hidden = false; d.classList.add('rfq-wide');
      J = { o: { title: '', client: '', deadline: '' }, title: '', client: '', deadline: '', file: '', tok: '', nv: 0, pre: j.items.map(function (v) { v.mine = 1; return v; }), items: [{ item: '', qty: '', spec: '', services: [], vendors: JSON.parse(JSON.stringify(j.items)), edit: true, fresh: true }] }; sel = {}; preSel(); drawItems(); J0 = J; }).catch(function (e) { if (window.fxToast) fxToast(e.message, 'error'); }); };
  nx.addEventListener('click', function () {
    if (!f.files[0]) return; nx.disabled = true; up.hidden = true; res.hidden = false; d.classList.add('rfq-wide'); setStep(1); var g0 = gen;
    var file = f.files[0];
    /* PDF والصور: نستخرج النص في المتصفح أولًا (PDF.js + OCR) بالأداة نفسها في قاعدة المعرفة، دون ذكاء اصطناعي */
    var local = (window.extractText && /\.(pdf|png|jpe?g|webp|bmp)$/i.test(file.name))
      ? (loading(T('نقرأ الملف…'), ''), Promise.race([window.extractText(file, function (p, kind) { var b = res.querySelector('.rfq-load b'); if (b) b.textContent = (kind === 'ocr' ? T('نقرأ النص من الصور…') : T('نقرأ الملف…')) + ' ' + Math.round(p * 100) + '%'; }),
          new Promise(function (r) { setTimeout(function () { r(null); }, 180000); })]).catch(function () { return null; }))
      : Promise.resolve(null);
    local.then(function (x) { if (g0 !== gen) throw { stale: 1 }; loading(T('نحلّل الملف ونطابق بنوده مع مورديك…'), T('قد يستغرق ذلك دقيقة أو أكثر للملفات الكبيرة، أبقِ النافذة مفتوحة.'));
      var o = { action: 'rfq_analyze' }; if (x && x.text) { o.client_text = x.text; o.client_method = x.method || 'browser'; }
      return post(o, file); }).then(function (j) { /* التحليل يعمل في الخلفية: نسأل عن النتيجة كل ثانيتين ونصف */
        if (g0 !== gen) throw { stale: 1 }; if (j && j.draft) did = j.draft; if (j && j.ok && j.job) { pT0 = 0; prog(null, file.name); }
        if (j && j.ok && j.job) return new Promise(function (ok, no) { var tries = 0; (function poll() { setTimeout(function () { if (g0 !== gen) return no({ stale: 1 }); post({ action: 'rfq_job', job: j.job }).then(function (r) { if (g0 !== gen) return no({ stale: 1 }); if (r && r.ok && r.wait && ++tries < 150) { prog(r.p, file.name, r.el); return poll(); } ok(r && r.wait ? { ok: false } : r); }).catch(function () { if (++tries < 150) poll(); else no(new Error(T('تعذّر تحليل الملف.'))); }); }, 2500); })(); });
        return j; }).then(function (j) { if (g0 !== gen) throw { stale: 1 }; if (j && j.draft) did = j.draft; if (!j || !j.ok) throw new Error((j && j.error) || T('تعذّر تحليل الملف.')); J = j; preselect(); drawItems(); })
      .catch(function (e) { if (e && e.stale || g0 !== gen) return; res.innerHTML = '<div class="rfq-err">' + esc(e.message || T('تعذّر تحليل الملف.')) + reBtn(did) + '</div>'; back.hidden = false; nx.hidden = true; });
  });
  /* ---------- الخطوة 3: معاينة رسالة لكل شركة ---------- */
  /* بنود كل شركة: البنود المختارة لها + تعديلاتها الخاصة + بنود أُضيفت لرسالتها وحدها */
  function itemsOf(id) { var c = C[id] || {}, ov = c.ov || {}, out = [];
    J.items.forEach(function (it) { if (!it.fresh && sel[it.uid] && sel[it.uid][id]) { var o = ov[it.uid] || it; out.push({ k: it.uid, item: o.item, qty: o.qty, spec: o.spec }); } });
    (c.extra || []).forEach(function (x) { if (x.item || x.edit) out.push({ k: x.k, item: x.item, qty: x.qty, spec: x.spec }); }); return out; }
  function rowsHtml(id) { var c = C[id], it = itemsOf(id);
    return '<div class="rfq-tbl rfq-tbl-ed" dir="ltr"><table><tr><th>#</th><th>Item</th><th>Qty</th><th></th></tr>' + it.map(function (x, k) {
      if (c.edk === x.k) return '<tr class="rfq-tr-ed"><td>' + (k + 1) + '</td><td><input class="rfq-in" dir="auto" data-rf="item" value="' + esc(x.item) + '" placeholder="Item"><input class="rfq-in" dir="auto" data-rf="spec" value="' + esc(x.spec) + '" placeholder="' + esc(T('المواصفات')) + '"></td><td><input class="rfq-in" dir="auto" data-rf="qty" value="' + esc(x.qty) + '"></td><td class="rfq-ra"><button type="button" class="rfq-ok" data-rs="' + x.k + '" title="' + esc(T('حفظ')) + '">✓</button><button type="button" data-rc="' + x.k + '" title="' + esc(T('إلغاء')) + '">✕</button></td></tr>';
      return '<tr' + ((c.ov && c.ov[x.k]) || x.k.charAt(0) === 'x' ? ' class="rfq-mine"' : '') + '><td>' + (k + 1) + '</td><td dir="auto">' + esc(x.item) + (x.spec ? '<small>' + esc(x.spec) + '</small>' : '') + '</td><td dir="auto">' + esc(x.qty) + '</td><td class="rfq-ra"><button type="button" data-re="' + x.k + '" title="' + esc(T('تعديل')) + '">✎</button><button type="button" data-rd="' + x.k + '" title="' + esc(T('حذف')) + '">' + ic('trash', 'w-4 h-4') + '</button></td></tr>'; }).join('')
      + '</table><button type="button" class="rfq-addrow" data-radd="' + id + '">+ ' + esc(T('أضف بندًا لهذه الرسالة')) + '</button></div>'; }
  function sign() { return 'Best regards,\n' + (V.me || '') + (V.ws ? '\n' + V.ws : ''); } // الرسائل للموردين بالإنجليزية دائمًا
  function intro() { return 'Greetings,\n\nKindly provide us with your best quotation for the items listed in the table below and in the attached files, including unit price, delivery lead time, warranty and quotation validity.' + (J.deadline ? '\nWe would appreciate receiving your offer by: ' + J.deadline + '.' : ''); }
  function greet(n) { return 'Dear ' + n + ' Team,'; }
  function attChip(a, on, scope, cid) { var mn = scope === 'own' || (a.mine && scope !== 'g-toggle') || (scope === 'g-toggle' && (!on || a.mine)); return '<span class="rfq-at' + (on ? '' : ' off') + (mn ? ' rfq-mine' : '') + '">' + (scope === 'g-toggle' ? '<input type="checkbox" data-act="tog" data-cid="' + cid + '" data-tok="' + a.tok + '"' + (on ? ' checked' : '') + '>' : '📎') + '<bdi dir="ltr">' + esc(a.name) + '</bdi><small>' + kb(a.size) + '</small>'
      + (scope === 'g' ? '<button type="button" data-act="rmg" data-tok="' + a.tok + '" aria-label="×">×</button>' : scope === 'own' ? '<button type="button" data-act="rmo" data-cid="' + cid + '" data-tok="' + a.tok + '" aria-label="×">×</button>' : '') + '</span>'; }
  function drawG() { $('rfq-gatt').innerHTML = G.atts.map(function (a) { return attChip(a, true, 'g'); }).join('') + '<button type="button" class="rfq-add" data-act="addg">+ ' + esc(T('أضف مرفقًا للجميع')) + '</button>'; }
  function cardAtt(id) { var c = C[id]; return G.atts.map(function (a) { return attChip(a, !c.off[a.tok], 'g-toggle', id); }).join('') + c.own.map(function (a) { return attChip(a, true, 'own', id); }).join('') + '<button type="button" class="rfq-add" data-act="addo" data-cid="' + id + '">+ ' + esc(T('مرفق لهذه الشركة فقط')) + '</button>'; }
  function card(id, open) { var c = C[id], it = itemsOf(id);
    var na = G.atts.filter(function (a) { return !c.off[a.tok]; }).length + c.own.length;
    return '<details class="rfq-mail' + (c.to.length ? '' : ' rfq-mail-x') + '" data-card="' + id + '"' + (open ? ' open' : '') + '><summary><span class="rfq-mail-h"><i class="rfq-dot"></i><b>' + esc(c.name) + '</b><small>' + esc(nItems(it.length)) + (na ? ' · 📎 ' + na : '') + '</small>' + (c.to.length ? '<bdi dir="ltr" class="rfq-mail-to">' + esc(c.to.join(', ')) + '</bdi>' : '<span class="rfq-tag rfq-tag-x">' + esc(T('لا يوجد إيميل')) + '</span>') + '</span></summary>'
      + '<div class="rfq-mail-b"><div class="rfq-pvt"><button type="button" data-pv="edit" class="on">✎ ' + esc(T('تعديل')) + '</button><button type="button" data-pv="view">👁 ' + esc(T('معاينة كما تصل')) + '</button></div><div class="rfq-epane"><label class="rfq-lb">' + esc(T('المستلم')) + '<input class="rfq-in" dir="ltr" data-f="to" data-cid="' + id + '" value="' + esc(c.to.concat(c.bad || []).join(', ')) + '" placeholder="name@company.com"' + ((c.bad || []).length ? ' aria-invalid="true"' : '') + '>' + ((c.bad || []).length ? '<span class="vd-ferr">' + esc(T('عنوان غير صحيح: %s').replace('%s', c.bad.join(', '))) + '</span>' : '') + '</label>'
      + '<label class="rfq-lb">' + esc(T('عنوان الرسالة')) + '<input class="rfq-in" dir="auto" data-f="subject" dir="auto" data-cid="' + id + '" value="' + esc(c.subject) + '"></label>'
      + '<label class="rfq-lb">' + esc(T('نص الرسالة')) + '<textarea class="rfq-in" rows="6" dir="auto" data-f="body" dir="auto" data-cid="' + id + '">' + esc(c.body) + '</textarea></label>'
      + '<div class="rfq-lb">' + esc(T('البنود في هذه الرسالة')) + '<div data-rows="' + id + '">' + rowsHtml(id) + '</div></div>'
      + '<label class="rfq-lb">' + esc(T('النص الختامي')) + (c.fEd ? ' <button type="button" class="rfq-lnk" data-act="useg" data-cid="' + id + '">' + esc(T('استخدم النص العام')) + '</button>' : '') + '<textarea class="rfq-in" rows="3" dir="auto" data-f="footer" dir="auto" data-cid="' + id + '">' + esc(c.footer) + '</textarea></label>'
      + '<div class="rfq-lb">' + esc(T('المرفقات')) + '<div class="rfq-atts" data-atts="' + id + '">' + cardAtt(id) + '</div></div></div><div class="rfq-pv" hidden></div></div></details>'; }
  /* معاينة الرسالة كما تصل للشركة */
  function pvHtml(id) { var c = C[id], it = itemsOf(id).filter(function (x) { return x.item; }), sn = res.querySelector('input[name=rfq-snd]:checked'), from = sn ? senders[sn.value] : '';
    var at = G.atts.filter(function (a) { return !c.off[a.tok]; }).concat(c.own);
    var br = function (t) { return esc(t).replace(/\n/g, '<br>'); };
    return '<div class="rfq-pvm" dir="ltr"><div class="rfq-pvh"><div><span>From</span><b>' + esc(from || '—') + '</b></div><div><span>To</span><b>' + esc(c.to.join(', ') || '—') + '</b></div><div><span>Subject</span><b dir="auto">' + esc(c.subject) + '</b></div></div>'
      + '<div class="rfq-pvb" dir="auto">' + lgHtml('rfq-pvl') + br(c.body) + (it.length ? '<table><tr><th>#</th><th>Item</th><th>Qty</th></tr>' + it.map(function (x, k) { return '<tr><td>' + (k + 1) + '</td><td dir="auto">' + esc(x.item) + (x.spec ? '<small>' + esc(x.spec) + '</small>' : '') + '</td><td>' + esc(x.qty) + '</td></tr>'; }).join('') + '</table>' : '') + (c.footer ? '<p>' + br(c.footer) + '</p>' : '') + '</div>'
      + (at.length ? '<div class="rfq-pva">' + at.map(function (a) { return '<span>📎 <bdi>' + esc(a.name) + '</bdi></span>'; }).join('') + '</div>' : '') + '</div>'; }
  function rowsRedraw(id) { var box = res.querySelector('[data-rows="' + id + '"]'); if (box) box.innerHTML = rowsHtml(id); var cd = res.querySelector('[data-card="' + id + '"] .rfq-mail-h small'); if (cd) { var c = C[id], na = G.atts.filter(function (a) { return !c.off[a.tok]; }).length + c.own.length; cd.textContent = nItems(itemsOf(id).filter(function (x) { return x.item; }).length) + (na ? ' · 📎 ' + na : ''); } var f1 = box && box.querySelector('.rfq-tr-ed input'); if (f1) f1.focus(); }
  function rowAct(b) { var cd = b.closest('[data-card]'), id = +cd.dataset.card, c = C[id]; c.ov = c.ov || {}; c.extra = c.extra || [];
    var ex = function (k) { return c.extra.filter(function (x) { return x.k === k; })[0]; };
    if (b.dataset.radd) { if (c.edk) return rowsRedraw(id); var nx2 = { k: 'x' + (++uidN), item: '', qty: '', spec: '', edit: true }; c.extra.push(nx2); c.edk = nx2.k; return rowsRedraw(id); }
    if (b.dataset.re) { c.edk = b.dataset.re; return rowsRedraw(id); }
    if (b.dataset.rc) { var e0 = ex(b.dataset.rc); if (e0 && !e0.item) c.extra.splice(c.extra.indexOf(e0), 1); c.edk = null; return rowsRedraw(id); }
    if (b.dataset.rs) { var tr = b.closest('tr'), v = {}; ['item', 'qty', 'spec'].forEach(function (f) { v[f] = tr.querySelector('[data-rf=' + f + ']').value.trim(); }); if (!v.item) { tr.querySelector('[data-rf=item]').focus(); return; }
      var e1 = ex(b.dataset.rs); if (e1) { e1.item = v.item; e1.qty = v.qty; e1.spec = v.spec; delete e1.edit; } else c.ov[b.dataset.rs] = v; c.edk = null; return rowsRedraw(id); }
    if (b.dataset.rd) { var k = b.dataset.rd, left = itemsOf(id).filter(function (x) { return x.k !== k && x.item; }).length;
      var gr = function () { var e2 = ex(k); if (e2) c.extra.splice(c.extra.indexOf(e2), 1); else if (sel[k]) { sel[k][id] = false; c.del = (c.del || 0) + 1; }
        if (!left) { order = order.filter(function (x) { return x !== id; }); cd.remove(); var hn = res.querySelector('.rfq-cnt-msgs'); if (hn) hn.textContent = order.length; return updSend(); }
        rowsRedraw(id); };
      if (!left) { vdAsk(T('هذا آخر بند في الرسالة. حذفه يستبعد هذه الشركة من الإرسال. هل تتابع؟'), { danger: true }).then(function (ok) { if (ok) gr(); }); return; }
      return gr(); } }
  res.addEventListener('keydown', function (e) { var t = e.target; if (!t.dataset || !t.dataset.rf) return; if (e.key === 'Enter') { e.preventDefault(); var ok = t.closest('tr').querySelector('[data-rs]'); if (ok) ok.click(); } else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); var cc = t.closest('tr').querySelector('[data-rc]'); if (cc) cc.click(); } });
  /* تمييز ما غيّره المستخدم بنفسه بالأصفر الخفيف: داخل النافذة فقط، لا يظهر في الرسالة المرسلة */
  function mine() { if (!J) return; var tg = function (el, on) { if (el) el.classList.toggle('rfq-mine', !!on); };
    if (step === 'items') { res.querySelectorAll('[data-hf]').forEach(function (el) { var k = el.dataset.hf; tg(el, J.o && String(J[k] || '') !== String(J.o[k] || '')); }); return; }
    if (step !== 'prep') return; var gf = $('rfq-gfoot'); tg(gf, G && G.footer !== G.f0);
    order.forEach(function (id) { var c = C[id], cd = res.querySelector('[data-card="' + id + '"]'); if (!cd) return; var q = function (f) { return cd.querySelector('[data-f=' + f + ']'); };
      tg(q('to'), c.to.join(',') !== c.aTo); tg(q('subject'), c.subject !== c.aS); tg(q('body'), c.body !== c.aB); tg(q('footer'), c.fEd || c.footer !== G.f0);
      var any = c.to.join(',') !== c.aTo || c.subject !== c.aS || c.body !== c.aB || c.fEd || c.footer !== G.f0 || c.del || Object.keys(c.ov || {}).length || (c.extra || []).some(function (x) { return x.item; }) || c.own.length || Object.keys(c.off).some(function (k) { return c.off[k]; });
      cd.classList.toggle('rfq-mail-mine', !!any); var h = cd.querySelector('.rfq-mail-h'), t = h && h.querySelector('.rfq-tag-mine');
      if (any && !t && h) h.querySelector('b').insertAdjacentHTML('afterend', '<span class="rfq-tag rfq-tag-mine">✎ ' + esc(T('عدّلتَها')) + '</span>'); else if (!any && t) t.remove(); }); }
  ['input', 'change', 'click'].forEach(function (ev) { res.addEventListener(ev, function () { setTimeout(mine, 0); }); });
  function canSend() { return order.filter(function (id) { return C[id].to.length; }).length; }
  function updSend() { var n = canSend(), s = res.querySelector('input[name=rfq-snd]:checked'), x = order.length - n; go.textContent = T('أرسل الرسائل') + ' (' + n + ')'; go.disabled = !n || !s;
    meta.innerHTML = '<b>' + esc(nMsgs(n)) + '</b>' + (x ? ' · <em>' + x + ' ' + esc(T('بلا إيميل ولن تُرسل')) + '</em>' : ''); }
  /* ---------- شعار الرسائل: تغيير الصورة وتأثيرات عليها. المعالجة في المتصفح، والصورة المعروضة هي نفسها المرسلة ---------- */
  var FX = [['none', 'الأصلي'], ['gray', 'أبيض وأسود'], ['w2b', 'الأبيض يصبح أسود'], ['b2w', 'الأسود يصبح أبيض'], ['invert', 'عكس كل الألوان'], ['black', 'أسود بالكامل'], ['white', 'أبيض بالكامل']];
  var LB = { s: [140, 36], m: [200, 56], l: [300, 84] }, lgImg = {}, lgOpen = false, lgP = null, lgT = null, lgSeq = 0, lgOut = {}, lgMsg = '';
  var lgFile = document.createElement('input'); lgFile.type = 'file'; lgFile.accept = 'image/*'; lgFile.hidden = true; d.appendChild(lgFile);
  function lgNew() { return { src: '', kid: links.logo_id || 0, fx: 'none', bg: '', ab: 0, rm: 0, sz: 'm', off: 0, out: '' }; }
  function lgSrc() { var l = G && G.lg; return l && l.src ? V.url + (V.url.indexOf('?') < 0 ? '?' : '&') + 'ajax=rfq_logo&h=' + l.src : links.logo || ''; }
  function lgPlain(l) { return !l || (!l.src && !l.off && l.fx === 'none' && !l.bg && !l.rm && l.sz === 'm'); }
  /* الصورة الأصلية على لوحة رسم موحّدة، مع معرفة هل لها خلفية بلون واحد */
  function lgBase(u) { if (!u) return Promise.reject(new Error('no logo')); if (!lgImg[u]) { lgImg[u] = new Promise(function (ok, no) { var im = new Image(); im.onload = function () {
      var w = im.naturalWidth || 600, h = im.naturalHeight || 600, k = Math.min(1200 / w, 600 / h), c = document.createElement('canvas'); c.width = Math.max(1, Math.round(w * k)); c.height = Math.max(1, Math.round(h * k));
      var x = c.getContext('2d', { willReadFrequently: true }); x.imageSmoothingQuality = 'high'; x.drawImage(im, 0, 0, c.width, c.height);
      try { var D = x.getImageData(0, 0, c.width, c.height).data, W = c.width, H = c.height, q = [0, W - 1, (H - 1) * W, H * W - 1].map(function (i) { return [D[i * 4], D[i * 4 + 1], D[i * 4 + 2], D[i * 4 + 3]]; });
        var solid = q.every(function (p) { return p[3] > 250 && Math.abs(p[0] - q[0][0]) + Math.abs(p[1] - q[0][1]) + Math.abs(p[2] - q[0][2]) < 40; }); ok({ c: c, bg: solid ? q[0] : null }); } catch (e) { no(e); } };
      im.onerror = function () { no(new Error(T('تعذّر قراءة الصورة. جرّب PNG أو JPG.'))); }; im.src = u; }); lgImg[u].catch(function () { delete lgImg[u]; }); } return lgImg[u]; }
  function lgRender(b, l, mw, mh) { var k0 = Math.min(1, Math.max(mw * 2 / b.c.width, mh * 2 / b.c.height)), s = document.createElement('canvas'); s.width = Math.max(1, Math.round(b.c.width * k0)); s.height = Math.max(1, Math.round(b.c.height * k0));
    var x = s.getContext('2d', { willReadFrequently: true }); x.imageSmoothingQuality = 'high'; x.drawImage(b.c, 0, 0, s.width, s.height); var W = s.width, H = s.height, im = x.getImageData(0, 0, W, H), D = im.data, fx = l.fx, g = l.rm ? b.bg : null, x0 = W, y0 = H, x1 = -1, y1 = -1;
    for (var i = 0, n = 0; i < D.length; i += 4, n++) { var r = D[i], gg = D[i + 1], bl = D[i + 2], a = D[i + 3];
      if (g) { var df = Math.max(Math.abs(r - g[0]), Math.abs(gg - g[1]), Math.abs(bl - g[2])), ka = Math.min(1, Math.max(0, (df - 10) / 60)); if (ka > 0 && ka < 1) { r = g[0] + (r - g[0]) / ka; gg = g[1] + (gg - g[1]) / ka; bl = g[2] + (bl - g[2]) / ka; } a *= ka; }
      if (fx === 'gray') r = gg = bl = .299 * r + .587 * gg + .114 * bl;
      else if (fx === 'invert') { r = 255 - r; gg = 255 - gg; bl = 255 - bl; }
      else if (fx === 'black') r = gg = bl = 0; else if (fx === 'white') r = gg = bl = 255;
      else if (fx === 'w2b' || fx === 'b2w') { var m = Math.max(r, gg, bl) - Math.min(r, gg, bl), t = Math.min(1, Math.max(0, 1 - (m - 24) / 40)), F = fx === 'w2b' ? Math.min : Math.max; r += (F(r, 255 - r) - r) * t; gg += (F(gg, 255 - gg) - gg) * t; bl += (F(bl, 255 - bl) - bl) * t; }
      D[i] = r; D[i + 1] = gg; D[i + 2] = bl; D[i + 3] = a; if (a > 8) { var px = n % W, py = (n - px) / W; if (px < x0) x0 = px; if (px > x1) x1 = px; if (py < y0) y0 = py; if (py > y1) y1 = py; } }
    var wn = 0, vn = 0; for (i = 0; i < D.length; i += 16) if (D[i + 3] > 128) { vn++; if (Math.min(D[i], D[i + 1], D[i + 2]) > 232) wn++; }
    x.putImageData(im, 0, 0); if (x1 < 0) { x0 = y0 = 0; x1 = W - 1; y1 = H - 1; }
    var cw = x1 - x0 + 1, ch = y1 - y0 + 1, pd = l.bg ? Math.round(Math.min(cw, ch) * .22) : 0, tw = cw + pd * 2, th = ch + pd * 2, k = Math.min(1, mw / tw, mh / th), o = document.createElement('canvas'); o.width = Math.max(1, Math.round(tw * k)); o.height = Math.max(1, Math.round(th * k));
    var y = o.getContext('2d'); y.imageSmoothingQuality = 'high'; if (l.bg) { y.fillStyle = l.bg; y.fillRect(0, 0, o.width, o.height); } y.drawImage(s, x0, y0, cw, ch, pd * k, pd * k, cw * k, ch * k); o._white = vn ? wn / vn : 0; return o; }
  function lgFit(w, h, sz) { var b = LB[sz] || LB.m, k = Math.min(b[0] / w, b[1] / h); return [Math.max(1, Math.round(w * k)), Math.max(1, Math.round(h * k))]; }
  /* الشعار كما يظهر في الرسالة */
  function lgHtml(cls) { var l = G && G.lg; if (l && l.off) return ''; if (lgPlain(l)) return links.logo ? '<img class="' + cls + '" src="' + esc(links.logo) + '" alt="">' : '';
    if (lgOut.k !== JSON.stringify([l.src, l.fx, l.bg, l.rm])) return ''; var z = lgFit(lgOut.w, lgOut.h, l.sz); return '<img class="' + cls + ' rfq-lgx" src="' + lgOut.u + '" width="' + z[0] + '" height="' + z[1] + '" style="width:' + z[0] + 'px;height:' + z[1] + 'px" alt="">'; }
  function lgDraw() { var box = $('rfq-lg'); if (!box || !G) return; var l = G.lg || lgNew(), has = !!lgSrc(), cur = lgPlain(G.lg), nm = (FX.filter(function (f) { return f[0] === l.fx; })[0] || FX[0])[1], prev = lgHtml('rfq-lg-i');
    var st = l.off ? T('الرسائل ستُرسل بدون شعار.') : !has ? T('ارفع شعارًا ليظهر في أعلى كل رسالة.') : (l.src ? T('شعار مرفوع لهذه الرسائل') : T('من ملف الشركة في قاعدة المعرفة')) + (l.fx !== 'none' ? ' · ' + T(nm) : '');
    var h = '<div class="rfq-lg-h"><span class="rfq-lg-pv">' + (l.off ? '<em>' + esc(T('بدون شعار')) + '</em>' : prev || (has ? '<i class="rfq-spin"></i>' : '<em>🏷</em>')) + '</span><span class="rfq-lg-t"><b>' + esc(T('شعار الشركة في أعلى كل رسالة')) + '</b><small>' + esc(st) + '</small></span>'
      + (has ? '<button type="button" class="btn-ghost" data-lg="open">' + esc(lgOpen ? T('إخفاء') : T('تعديل الشعار')) + '</button>' : '<button type="button" class="btn-ghost" data-lg="up">' + esc(T('ارفع شعارًا')) + '</button>') + '</div>';
    if (lgOpen && has) { var sw = [['', T('شفاف')], ['#ffffff', T('أبيض')], ['#111111', T('أسود')]], cst = l.bg && l.bg !== '#ffffff' && l.bg !== '#111111';
      h += '<div class="rfq-lg-b' + (l.off ? ' off' : '') + '"><div class="rfq-lg-g"><h4>' + esc(T('التأثير')) + '</h4><div class="rfq-lg-fx">' + FX.map(function (f) { return '<button type="button" data-lgfx="' + f[0] + '" class="' + (l.fx === f[0] ? 'on' : '') + '" aria-pressed="' + (l.fx === f[0]) + '"><span class="rfq-lg-th' + (f[0] === 'white' ? ' dk' : '') + '" data-th="' + f[0] + '"></span><small>' + esc(T(f[1])) + '</small></button>'; }).join('') + '</div></div>'
        + '<div class="rfq-lg-r"><div class="rfq-lg-g"><h4>' + esc(T('الخلفية خلف الشعار')) + '</h4><div class="rfq-lg-sw">' + sw.map(function (w) { return '<button type="button" data-lgbg="' + w[0] + '" class="' + (l.bg === w[0] ? 'on' : '') + '"><i style="' + (w[0] ? 'background:' + w[0] : '') + '"' + (w[0] ? '' : ' class="tr"') + '></i>' + esc(w[1]) + '</button>'; }).join('') + '<label class="' + (cst ? 'on' : '') + '"><input type="color" data-lgc value="' + (cst ? l.bg : '#0b8f4d') + '">' + esc(T('لون آخر')) + '</label></div></div>'
        + '<div class="rfq-lg-g"><h4>' + esc(T('الحجم')) + '</h4><div class="rfq-lg-sw">' + [['s', T('صغير')], ['m', T('متوسط')], ['l', T('كبير')]].map(function (z) { return '<button type="button" data-lgsz="' + z[0] + '" class="' + (l.sz === z[0] ? 'on' : '') + '">' + esc(z[1]) + '</button>'; }).join('') + '</div></div></div>'
        + '<label class="rfq-lg-ck" data-lgrm hidden><input type="checkbox" data-lgk="rm"' + (l.rm ? ' checked' : '') + '>' + esc(T('إزالة لون الخلفية من صورة الشعار')) + '</label>'
        + '<div class="rfq-lg-a"><button type="button" class="btn-ghost" data-lg="up">⬆ ' + esc(T('ارفع شعارًا آخر')) + '</button>' + (cur ? '' : '<button type="button" class="btn-ghost" data-lg="reset">↺ ' + esc(links.logo ? T('الرجوع لشعار ملف الشركة') : T('إزالة الشعار المرفوع')) + '</button>') + '<button type="button" class="btn-ghost" data-lg="def">' + esc(lgMsg || T('اعتمده لكل الطلبات القادمة')) + '</button></div></div>'
        + '<label class="rfq-lg-ck"><input type="checkbox" data-lgk="off"' + (l.off ? ' checked' : '') + '>' + esc(T('أرسل الرسائل بدون شعار')) + '</label>'; }
    if (has && !l.off && !l.bg) h += '<div class="rfq-lg-w" hidden><span>⚠ ' + esc(T('جزء من شعارك أبيض، ولن يظهر على خلفية الرسالة البيضاء.')) + '</span><button type="button" data-lg="w2b">' + esc(T('اجعل الأبيض أسود')) + '</button><button type="button" data-lg="dark">' + esc(T('ضع خلفية سوداء')) + '</button></div>';
    box.innerHTML = h; box.classList.toggle('rfq-mine', JSON.stringify(lgKey(G.lg)) !== JSON.stringify(lgKey(G.lg0)));
    var wb = box.querySelector('.rfq-lg-w'); if (wb) lgBase(lgSrc()).then(function (b) { if (b.bg && !l.rm) return; wb.hidden = lgRender(b, l, 200, 120)._white < .15; }).catch(function () {});
    if (lgOpen && has) lgBase(lgSrc()).then(function (b) { var rm = box.querySelector('[data-lgrm]'); if (rm) rm.hidden = !b.bg; box.querySelectorAll('[data-th]').forEach(function (t) { var f = t.dataset.th, c = lgRender(b, { fx: f, bg: '', rm: l.rm || (b.bg && f !== 'none' && f !== 'gray' && f !== 'invert' ? 1 : 0) }, 180, 76); t.innerHTML = ''; t.appendChild(c); }); }).catch(function (e) { fail(e.message); });
    res.querySelectorAll('[data-card] .rfq-pv').forEach(function (v) { if (!v.hidden) v.innerHTML = pvHtml(+v.closest('[data-card]').dataset.card); }); }
  function lgKey(l) { return lgPlain(l) ? 0 : l.off ? 1 : [l.src, l.fx, l.bg, l.rm, l.sz]; }
  /* يجهّز الصورة النهائية ويحفظها على الخادم. الإرسال ينتظر انتهاءها */
  function lgSync() { clearTimeout(lgT); var l = G && G.lg, sq = ++lgSeq; if (!l || l.off || lgPlain(l)) { if (l && !l.off) G.lg = null; lgP = null; lgDraw(); dsave(); return Promise.resolve(); }
    l.out = ''; var p = lgBase(lgSrc()).then(function (b) { if (sq !== lgSeq) return; var c = lgRender(b, l, 900, 252); lgOut = { k: JSON.stringify([l.src, l.fx, l.bg, l.rm]), u: c.toDataURL('image/png'), w: c.width, h: c.height }; lgDraw();
      return new Promise(function (r) { lgT = setTimeout(r, 350); }).then(function () { if (sq !== lgSeq) return; return new Promise(function (r) { c.toBlob(r, 'image/png'); }).then(function (bb) { return post({ action: 'rfq_logo_up' }, bb); }).then(function (j) { if (!j || !j.ok) throw new Error((j && j.error) || T('تعذّر حفظ الشعار. جرّب صورة أخرى.')); if (sq !== lgSeq) return; l.out = j.h; lgP = null; dsave(); }); }); });
    lgP = p; p.catch(function (e) { if (sq !== lgSeq) return; lgP = null; fail(e.message); }); return p; }
  function lgSet(o) { lgMsg = ''; G.lg = G.lg || lgNew(); Object.keys(o).forEach(function (k) { G.lg[k] = o[k]; }); return lgSync(); }
  function lgWait() { var l = G && G.lg; if (!l || l.off || lgPlain(l) || (l.out && !lgP)) return null; return lgP || lgSync(); }
  function lgInit() { var l = G.lg; lgSeq++; lgP = null; if (l && !l.src && l.kid !== links.logo_id) { l.kid = links.logo_id; l.out = ''; } if (l && !lgPlain(l) && !l.off) { var o = l.out; lgSync(); if (o && !l.out) l.out = ''; } else lgDraw(); }
  lgFile.addEventListener('change', function () { var fl = lgFile.files[0]; lgFile.value = ''; if (!fl || !G) return; var u = URL.createObjectURL(fl), g0 = gen;
    lgBase(u).then(function (b) { return new Promise(function (r) { b.c.toBlob(r, 'image/png'); }); }).then(function (bb) { return post({ action: 'rfq_logo_up' }, bb); }).then(function (j) { if (g0 !== gen || !G) return; if (!j || !j.ok) throw new Error((j && j.error) || T('تعذّر حفظ الشعار. جرّب صورة أخرى.')); lgOpen = true; lgSet({ src: j.h, off: 0, rm: 0 }); })
      .catch(function (e) { if (g0 === gen) fail(e.message); }).then(function () { URL.revokeObjectURL(u); delete lgImg[u]; }); });
  res.addEventListener('click', function (e) { var t = e.target.closest('[data-lg],[data-lgfx],[data-lgbg],[data-lgsz]'); if (!t || !G) return; var k = t.dataset;
    if (k.lg === 'w2b') return void lgSet({ fx: 'w2b', bg: '', ab: 0 }); if (k.lg === 'dark') return void lgSet({ bg: '#111111', ab: 0 });
    if (k.lg === 'open') { lgOpen = !lgOpen; lgDraw(); return; } if (k.lg === 'up') { lgFile.click(); return; } if (k.lg === 'reset') { G.lg = null; lgMsg = ''; lgSync(); return; }
    if (k.lg === 'def') { t.disabled = true; Promise.resolve(lgWait()).then(function () { return post({ action: 'rfq_logo_def', cfg: JSON.stringify(G.lg) }); }).then(function (j) { if (!j || !j.ok) throw new Error((j && j.error) || T('حدثت مشكلة.')); G.lg0 = j.def; lgMsg = '✓ ' + T('اعتُمد للطلبات القادمة'); lgDraw(); dsave(); }).catch(function (x) { t.disabled = false; fail(x.message); }); return; }
    if (k.lgfx) { var l = G.lg || lgNew(), o = { fx: k.lgfx }; if (l.ab) { o.bg = ''; o.ab = 0; } if (k.lgfx === 'white' && (!l.bg || l.ab || l.bg === '#ffffff')) { o.bg = '#111111'; o.ab = 1; }
      lgBase(lgSrc()).then(function (b) { if (b.bg && ['black', 'white', 'w2b', 'b2w'].indexOf(k.lgfx) >= 0) o.rm = 1; lgSet(o); }).catch(function (x) { fail(x.message); }); return; }
    if (k.lgbg != null) return void lgSet({ bg: k.lgbg, ab: 0 }); if (k.lgsz) lgSet({ sz: k.lgsz }); });
  res.addEventListener('change', function (e) { var k = e.target.dataset || {}; if (!G) return; if (k.lgk) { var o = {}; o[k.lgk] = e.target.checked ? 1 : 0; lgSet(o); } else if (k.lgc != null) lgSet({ bg: e.target.value, ab: 0 }); });
  function prep() {
    var ids = chosen(); if (!ids.length) return; step = 'prep'; go.disabled = true; loading(T('نجهّز الرسائل…'));
    post({ action: 'rfq_prep', ids: ids }).then(function (j) {
      if (!j.ok) throw new Error(j.error || T('حدثت مشكلة.')); senders = j.senders || {}; links = j;
      if (!G) { G = { atts: J.tok ? [{ tok: J.tok, name: J.file, size: J.size || 0 }] : [], footer: sign() }; G.f0 = G.footer; G.lg = j.logo_def || null; G.lg0 = j.logo_def || null; }
      order = []; j.companies.forEach(function (co) { order.push(co.id); var sj = 'Request for Quotation' + (J.title ? ': ' + J.title : ''), bd = greet(co.name) + '\n\n' + intro();
        if (!C[co.id]) C[co.id] = { name: co.name, to: co.emails, aTo: co.emails.join(','), subject: sj, body: bd, aS: sj, aB: bd, footer: G.footer, fEd: false, off: {}, own: [] };
        else { var c0 = C[co.id]; c0.name = co.name; if (c0.subject === c0.aS) c0.subject = c0.aS = sj; if (c0.body === c0.aB) c0.body = c0.aB = bd; } /* ما لم يعدّله المستخدم يتبع العنوان والموعد الجديدين */ });
      order.sort(function (a, x) { return (C[x].to.length ? 1 : 0) - (C[a].to.length ? 1 : 0); });
      var s = senders, opt = function (k, name, mail, ck, url) { return mail ? '<label class="rfq-snd"><input type="radio" name="rfq-snd" value="' + k + '"' + (ck ? ' checked' : '') + '><span><b>' + esc(name) + '</b><small dir="ltr">' + esc(mail) + '</small></span></label>'
          : '<div class="rfq-snd rfq-snd-off"><input type="radio" disabled><span><b>' + esc(name) + '</b><small>' + esc(T('غير مربوط')) + ' · <a href="' + esc(url) + '">' + esc(T('اربطه')) + '</a></small></span></div>'; };
      var sh = Object.keys(s).filter(function (k) { return k.indexOf('m:') === 0; });
      var opts = (s.company || s.personal || sh.length) ? (s.company || !sh.length ? opt('company', T('إيميل الشركة'), s.company, !s.personal, j.connect) : '') + sh.map(function (k, i) { return opt(k, T('بريد مشترك'), s[k], !s.personal && !s.company && !i); }).join('') + opt('personal', T('إيميلي الشخصي'), s.personal, !!s.personal, j.account) : '';
      var noMail = order.filter(function (id) { return !C[id].to.length; }).length;
      var h = '<div class="rfq-sec"><h3>' + esc(T('الإرسال من')) + '</h3>' + (opts ? '<div class="rfq-snds">' + opts + '</div>' : '<div class="rfq-err">' + esc(T('لا يوجد إيميل مربوط للإرسال.')) + ' <a href="' + esc(j.connect) + '">' + esc(T('اربط إيميل الشركة من التكاملات')) + '</a> · <a href="' + esc(j.account) + '">' + esc(T('أو إيميلك من «حسابي»')) + '</a></div>') + '</div>';
      h += '<div class="rfq-lg" id="rfq-lg"></div>';
      h += '<div class="rfq-sec rfq-glob"><div class="rfq-sec-h"><h3>' + esc(T('للجميع')) + '</h3><button type="button" class="btn-ghost rfq-ai" data-act="ai">✦ ' + esc(T('صياغة بالذكاء الاصطناعي')) + '</button></div>'
        + '<div class="rfq-lb">' + esc(T('مرفقات لكل الرسائل')) + '<div class="rfq-atts" id="rfq-gatt"></div></div>'
        + '<label class="rfq-lb">' + esc(T('نص يُضاف في آخر كل الرسائل')) + '<textarea class="rfq-in" rows="3" dir="auto" id="rfq-gfoot" dir="auto">' + esc(G.footer) + '</textarea></label></div>';
      h += '<div class="rfq-sec"><h3>' + esc(T('رسالة لكل شركة')) + ' <small>' + order.length + (noMail ? ' · ' + noMail + ' ' + esc(T('بلا إيميل')) : '') + '</small></h3><p class="rfq-hint">' + esc(T('كل شركة تصلها رسالة مستقلة بالبنود المطلوبة منها فقط. يمكنك تعديل أي رسالة أو مرفقاتها أو نصها الختامي.')) + '</p>'
        + order.map(function (id, k) { return card(id, k === 0); }).join('') + '</div>';
      res.innerHTML = h; drawG(); lgInit(); back.textContent = T('رجوع'); setStep(2); updSend(); mine(); dsave(true);
    }).catch(function (e) { drawItems(); fail(e.message); });
  }
  res.addEventListener('input', function (e) {
    var t = e.target; if (t.id === 'rfq-gfoot') { G.footer = t.value; order.forEach(function (id) { if (!C[id].fEd) { C[id].footer = G.footer; var x = res.querySelector('[data-f=footer][data-cid="' + id + '"]'); if (x) x.value = G.footer; } }); return; }
    var fd = t.dataset.f, id = t.dataset.cid; if (!fd || !C[id]) return; var c = C[id];
    if (fd === 'to') { var okM = /^[^@\s]+@[^@\s.]+(\.[^@\s.]+)+$/, ws0 = t.value.split(/[,;،؛\s]+/).map(function (x) { return x.trim().toLowerCase(); }).filter(Boolean); c.to = ws0.filter(function (x) { return okM.test(x); }); c.bad = ws0.filter(function (x) { return !okM.test(x); }); toBad(t, c); var cd = res.querySelector('[data-card="' + id + '"]'), h = cd && cd.querySelector('.rfq-mail-to'); if (h) h.textContent = c.to.join(', '); if (cd) cd.classList.toggle('rfq-mail-x', !c.to.length); updSend(); }
    else if (fd === 'footer') { c.footer = t.value; if (!c.fEd) { c.fEd = true; refresh(id); } }
    else c[fd] = t.value;
  });
  function toBad(t, c) { var p = t.parentNode.querySelector('.vd-ferr'), b = c.bad || []; t.classList.toggle('rfq-bad', b.length > 0); if (!b.length) { t.removeAttribute('aria-invalid'); if (p) p.remove(); return; } t.setAttribute('aria-invalid', 'true'); if (!p) { p = document.createElement('span'); p.className = 'vd-ferr'; p.setAttribute('role', 'alert'); t.insertAdjacentElement('afterend', p); } p.textContent = T('عنوان غير صحيح: %s').replace('%s', b.join(', ')); }
  function refresh(id) { var el = res.querySelector('[data-card="' + id + '"]'); if (!el) return; var op = el.open, foc = document.activeElement && document.activeElement.dataset ? document.activeElement.dataset.f : null;
    el.outerHTML = card(id, op); if (foc) { var x = res.querySelector('[data-card="' + id + '"] [data-f="' + foc + '"]'); if (x) { x.focus(); var L = x.value.length; try { x.setSelectionRange(L, L); } catch (er) {} } } }
  function upload(file, cb) { var w = document.createElement('span'); w.className = 'rfq-at'; w.textContent = T('نرفع…') + ' ' + file.name; return post({ action: 'rfq_att' }, file).then(function (j) { if (!j.ok) throw new Error(j.error); cb({ tok: j.tok, name: j.name, size: j.size }); }).catch(function (e) { fail(e.message || T('تعذّر رفع الملف.')); }); }
  picker.addEventListener('change', function () { var fl = picker.files[0], who = pickFor; picker.value = ''; if (!fl) return;
    upload(fl, function (a) { a.mine = true; setTimeout(mine, 0); if (who === 'g') { G.atts.push(a); drawG(); order.forEach(function (id) { var x = res.querySelector('[data-atts="' + id + '"]'); if (x) x.innerHTML = cardAtt(id); }); } else { C[who].own.push(a); var x = res.querySelector('[data-atts="' + who + '"]'); if (x) x.innerHTML = cardAtt(who); } }); });
  function act(a, e) { var k = a.dataset.act, id = a.dataset.cid;
    if (k === 'retry') return retry();
    if (k === 'addg' || k === 'addo') { pickFor = k === 'addg' ? 'g' : id; picker.click(); return; }
    if (k === 'rmg') { G.atts = G.atts.filter(function (x) { return x.tok !== a.dataset.tok; }); drawG(); order.forEach(function (i) { var x = res.querySelector('[data-atts="' + i + '"]'); if (x) x.innerHTML = cardAtt(i); }); return; }
    if (k === 'rmo') { C[id].own = C[id].own.filter(function (x) { return x.tok !== a.dataset.tok; }); res.querySelector('[data-atts="' + id + '"]').innerHTML = cardAtt(id); return; }
    if (k === 'tog') { C[id].off[a.dataset.tok] = !a.checked; a.closest('.rfq-at').classList.toggle('off', !a.checked); return; }
    if (k === 'useg') { e.preventDefault(); C[id].footer = G.footer; C[id].fEd = false; refresh(id); return; }
    if (k === 'ai') { var ed0 = order.filter(function (i) { return C[i].subject !== C[i].aS || C[i].body !== C[i].aB; });
      if (ed0.length && !a.dataset.go) { vdAsk(T('عدّلتَ %s، والصياغة الجديدة ستحل محل ما كتبته. هل تتابع؟').replace('%s', vdN(ed0.length, 'msg')), { ok: T('استبدل النصوص') }).then(function (y) { if (y) { a.dataset.go = 1; act(a, e); delete a.dataset.go; } }); return; }
      a.disabled = true; var o = a.textContent; a.textContent = T('نصيغ…');
      post({ action: 'rfq_draft', title: J.title || '', client: J.client || '', deadline: J.deadline || '', lang: 'en', items: J.items.map(function (x) { return x.item + (x.qty ? ' × ' + x.qty : ''); }).join('; ') })
        .then(function (j) { if (!j.ok) throw new Error(j.error); order.forEach(function (i) { if (j.subject) C[i].subject = C[i].aS = j.subject; C[i].body = C[i].aB = greet(C[i].name) + '\n\n' + j.body; refresh(i); }); if (j.note && window.fxToast) fxToast(j.note, 'success'); })
        .catch(function (er) { fail(er.message || T('حدثت مشكلة.')); }).then(function () { a.disabled = false; a.textContent = o; }); }
  }
  go.addEventListener('click', function () { if (step === 'items') { if (!String(J.title || '').trim()) { var ti = res.querySelector('[data-hf=title]'); fail(T('اكتب عنوان الطلب أولًا.')); if (ti) { ti.focus(); ti.classList.add('rfq-bad'); } return; } if (res.querySelector('.rfq-ed')) { fail(T('احفظ البند الذي تعدّله أولًا.')); var q = res.querySelector('.rfq-ed input'); if (q) q.focus(); return; } return prep(); } if (step === 'prep') { var ed = order.filter(function (id) { return C[id].edk; })[0]; if (ed) { fail(T('احفظ البند الذي تعدّله أولًا.')); var dc = res.querySelector('[data-card="' + ed + '"]'); if (dc) { dc.open = true; var q2 = dc.querySelector('.rfq-tr-ed input'); if (q2) q2.focus(); } return; } var bt = order.filter(function (id) { return (C[id].bad || []).length; })[0]; if (bt) { var bc = res.querySelector('[data-card="' + bt + '"]'); fail(T('صحّح عناوين البريد المعلّمة بالأحمر أو احذفها قبل الإرسال.')); if (bc) { bc.open = true; bc.querySelector('[data-f=to]').focus(); } return; } return send(); } });
  function send() {
    var sn = res.querySelector('input[name=rfq-snd]:checked'); if (!sn) return; var lw = lgWait(); if (lw) { go.disabled = true; lw.then(function () { updSend(); if (step === 'prep') send(); }, function () { updSend(); }); return; }
    sendWith = sn.value; var lgo = G.lg ? { off: G.lg.off, out: G.lg.out, sz: G.lg.sz } : {};
    plan = order.filter(function (id) { return C[id].to.length; }).map(function (id) { var c = C[id]; return { id: id, name: c.name, to: c.to, subject: c.subject, body: c.body, footer: c.footer, logo: lgo, items: itemsOf(id).filter(function (x) { return x.item; }).map(function (x) { return { item: x.item, qty: x.qty, spec: x.spec }; }), atts: G.atts.filter(function (a) { return !c.off[a.tok]; }).map(function (a) { return a.tok; }).concat(c.own.map(function (a) { return a.tok; })) }; });
    if (!plan.length) return; step = 'sending'; busy = true; go.disabled = true; back.hidden = true; setStep(3); meta.textContent = '';
    res.innerHTML = '<div class="rfq-prog"><div class="rfq-prog-h"><b id="rfq-pt">' + esc(T('نرسل الرسائل…')) + '</b><span id="rfq-pn" dir="ltr">0 / ' + plan.length + '</span></div><div class="rfq-bar"><i id="rfq-pb"></i></div></div>'
      + '<ul class="rfq-rc">' + plan.map(function (p) { return '<li data-pr="' + p.id + '" class="wait"><div class="rfq-rc-h"><span class="rfq-ps"></span><b>' + esc(p.name) + '</b><small>' + esc(nItems(p.items.length)) + '</small></div><span class="rfq-pm" dir="ltr">' + esc(p.to.join(', ')) + '</span></li>'; }).join('') + '</ul><div id="rfq-after"></div>';
    var body = { action: 'rfq_begin', draft_id: did, sender: sendWith, total: plan.length, title: J.title || '', client: J.client || '', deadline: J.deadline || '', file_tok: J.tok || '', items: JSON.stringify(J.items.filter(function (x) { return x.item && !x.fresh; }).map(function (x) { return { item: x.item, qty: x.qty, spec: x.spec }; })) };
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
    post({ action: 'rfq_finish', rfq_id: rid }).then(function (j) { if (j && j.kept === false) rid = 0; if (!(j && j.draft)) did = 0; draw(); }, draw);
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
    (rid ? Promise.resolve() : post({ action: 'rfq_begin', draft_id: did, sender: sendWith, total: plan.length, title: J.title || '', client: J.client || '', deadline: J.deadline || '', file_tok: J.tok || '', items: JSON.stringify(J.items.filter(function (x) { return x.item && !x.fresh; }).map(function (x) { return { item: x.item, qty: x.qty, spec: x.spec }; })) }).then(function (j) { if (!j.ok) throw new Error(j.error || T('حدثت مشكلة.')); rid = j.id; }))
      .then(function () { return run(bad); }).catch(function (e) { busy = false; errMsg = e.message || T('حدثت مشكلة.'); finish(); }); }
  back.addEventListener('click', function (e) { if (step === 'end') { e.stopImmediatePropagation(); reset(); } }, true);
})();


/* التسعيرات السابقة: سجل الطلبات، مقارنة العروض، والترسية */
(function () {
  var d = document.getElementById('vd-rfqh'), b = document.getElementById('vd-rfqh-btn'); if (!d || !b) return;
  var V = window.VD || {}, R = V.R || {}, T = function (k) { return R[k] || k; }, body = document.getElementById('rfqh-body'), sub = document.getElementById('rfqh-sub'), sub0 = sub ? sub.textContent : '';
  var esc = function (x) { return String(x == null ? '' : x).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var ST = { waiting: T('بانتظار الردود'), quoted: T('وصلت عروض'), won: T('تمت الترسية'), lost: T('لم تُرسَ'), closed: T('مغلق'), draft: T('مسودة') };
  var SL = { analyzing: T('يُحلَّل الملف…'), failed: T('تعذّر التحليل'), items: T('البنود والشركات'), prep: T('مراجعة الرسائل') };
  var CUR = ['SAR', 'USD', 'EUR', 'AED', 'EGP', 'KWD', 'QAR', 'BHD', 'OMR', 'GBP'];
  var lang = document.documentElement.lang || 'ar', EN = lang === 'en', RTL = document.documentElement.dir === 'rtl';
  var list = [], q = '', fs = '', sort = 'new', cur = null, canDel = true, tot = 0, sum = { cnt: {}, sent: 0, replied: 0 }, stale = false, lSeq = 0, qT = 0;
  var nIt = function (n) { return n + ' ' + (EN ? (n === 1 ? 'item' : 'items') : (n >= 3 && n <= 10 ? 'بنود' : 'بند')); }, nCo = function (n) { return EN ? (n === 1 ? 'company' : 'companies') : (n >= 3 && n <= 10 ? 'شركات' : 'شركة'); };
  var num = function (v) { return Number(v).toLocaleString('en-US', { maximumFractionDigits: 3 }); };
  var money = function (b) { return b ? '<bdi dir="ltr">' + num(b.v) + (b.cur ? ' ' + esc(b.cur) : '') + '</bdi>' : ''; };
  var dOnly = function (s) { var x = new Date(String(s).replace(' ', 'T') + 'Z'); return isNaN(x) ? s : x.toLocaleDateString(lang, { day: 'numeric', month: 'short', year: 'numeric' }); };
  var dt = function (s) { var x = new Date(String(s).replace(' ', 'T') + 'Z'); return isNaN(x) ? s : dOnly(s) + ' · ' + x.toLocaleTimeString(lang, { hour: '2-digit', minute: '2-digit' }); };
  var ago = function (s) { var x = new Date(String(s).replace(' ', 'T') + 'Z'), m = Math.round((Date.now() - x) / 60000); if (isNaN(m)) return ''; if (m < 60) return EN ? Math.max(1, m) + 'm ago' : 'منذ ' + Math.max(1, m) + ' د'; var h = Math.round(m / 60); if (h < 24) return EN ? h + 'h ago' : 'منذ ' + h + ' س'; var dd = Math.round(h / 24); return EN ? dd + 'd ago' : 'منذ ' + dd + ' يوم'; };
  /* آخر موعد: نصّ من الملف، نحوّله لتاريخ إن أمكن */
  function dl(s) { if (!s) return null; var m = String(s).match(/(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})|(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})/), x = m ? (m[1] ? new Date(+m[1], m[2] - 1, +m[3]) : new Date(+m[6], m[5] - 1, +m[4])) : new Date(s);
    if (isNaN(x)) return { raw: s }; var t = new Date(); t.setHours(0, 0, 0, 0); return { raw: s, date: x, days: Math.round((x - t) / 864e5) }; }
  function dlBadge(s, open) { var x = dl(s); if (!x) return '<span class="rfqh-mute">—</span>'; if (!x.date) return '<span dir="auto">' + esc(x.raw) + '</span>';
    var lbl = x.date.toLocaleDateString(lang, { day: 'numeric', month: 'short' }), tag = '';
    if (open) { if (x.days < 0) tag = '<em class="rfqh-dl-x">' + esc(T('فات الموعد')) + '</em>'; else if (x.days === 0) tag = '<em class="rfqh-dl-w">' + esc(T('اليوم')) + '</em>'; else if (x.days <= 3) tag = '<em class="rfqh-dl-w">' + esc(EN ? 'in ' + x.days + 'd' : 'بعد ' + x.days + ' يوم') + '</em>'; }
    return '<span class="rfqh-dl">' + esc(lbl) + tag + '</span>'; }
  var isOpen = function (st) { return st === 'waiting' || st === 'quoted'; };
  var pill = function (st) { return '<span class="rfqh-st rfqh-st-' + esc(st) + '"><i></i>' + esc(ST[st] || st) + '</span>'; };
  var ini = function (n) { return esc(String(n || '?').trim().charAt(0).toUpperCase()); };
  function api(qs) { return fetch(V.url + (V.url.indexOf('?') < 0 ? '?' : '&') + qs, { credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function post(o) { var fd = new FormData(); fd.append('_csrf', V.csrf); Object.keys(o).forEach(function (k) { fd.append(k, o[k]); }); return fetch(V.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': V.csrf } }).then(function (r) { return r.json(); }).catch(function () { return { ok: false, error: T('تعذّر الاتصال، أعد المحاولة.') }; }); }
  function toast(m, ms) { d.querySelectorAll('.rfqh-toast').forEach(function (x) { x.remove(); }); var t = document.createElement('div'); t.className = 'rfqh-toast'; t.setAttribute('role', 'status'); t.textContent = m; d.appendChild(t); setTimeout(function () { t.classList.add('on'); }, 10); setTimeout(function () { t.classList.remove('on'); setTimeout(function () { t.remove(); }, 300); }, ms || 1800); }
  function sk() { body.innerHTML = '<div class="rfqh-kpi5">' + '<div class="rfqh-sk s"></div>'.repeat(5) + '</div>' + '<div class="rfqh-sk"></div>'.repeat(4); }
  function err() { body.innerHTML = '<div class="rfqh-empty"><span class="rfqh-empty-ic">⚠️</span><b>' + esc(T('تعذّر التحميل.')) + '</b><button type="button" class="btn-ghost" data-rfqh-retry>' + esc(T('حاول مرة أخرى')) + '</button></div>'; }
  function lq(x) { return 'ajax=rfqs&q=' + encodeURIComponent(q.trim()) + '&st=' + fs + '&so=' + sort + x; }
  function load(then) { sk(); if (then) then(); var s = ++lSeq; api(lq('&n=' + Math.min(300, Math.max(50, list.length)))).then(function (j) { if (s !== lSeq) return; if (!j.ok) throw 0; list = j.items; tot = j.n; sum = j.sum; stale = false; if (!then) drawList(); }).catch(function () { if (s !== lSeq) return; if (then) stale = true; else err(); }); }
  // بحث أو تصفية أو ترتيب: الصفوف وحدها، ويبقى التركيز في خانة البحث
  function find() { var s = ++lSeq, box = document.getElementById('rfqh-list'); if (box) box.setAttribute('aria-busy', 'true'); return api(lq('')).then(function (j) { if (s !== lSeq) return; if (!j.ok) throw 0; list = j.items; tot = j.n; sum = j.sum || sum; rows(); }).catch(function () { if (s === lSeq) rows(true); }); }
  function more() { var s = ++lSeq, b0 = body.querySelector('[data-rfqh-more]'); if (b0) b0.disabled = true; return api(lq('&off=' + list.length)).then(function (j) { if (s !== lSeq) return; if (!j.ok) throw 0; var h = {}; list.forEach(function (x) { h[x.id] = 1; }); list = list.concat(j.items.filter(function (x) { return !h[x.id]; })); tot = j.items.length ? j.n : list.length; rows(); }).catch(function () { if (s !== lSeq) return; if (b0) b0.disabled = false; toast(T('تعذّر التحميل.'), 3500); }); }

  /* ---------- القائمة ---------- */
  function drawList() {
    cur = null; if (sub) sub.textContent = sub0;
    var all = Object.keys(sum.cnt).reduce(function (n, k) { return n + sum.cnt[k]; }, 0);
    if (!all) { body.innerHTML = '<div class="rfqh-empty"><span class="rfqh-empty-ic">📄</span><b>' + esc(T('لا توجد تسعيرات سابقة بعد')) + '</b><span>' + esc(T('أرسل أول طلب تسعير من زر «تسعير RFQ»، وسيظهر هنا.')) + '</span><button type="button" class="btn-primary" data-rfqh-new>' + esc(T('تسعير RFQ')) + '</button></div>'; return; }
    var cnt = sum.cnt, sentCos = sum.sent, repCos = sum.replied, sentN = all - (cnt.draft || 0);
    var openN = (cnt.waiting || 0) + (cnt.quoted || 0), rate = sentCos ? Math.round(100 * repCos / sentCos) : 0, closedN = (cnt.won || 0) + (cnt.lost || 0), winR = closedN ? Math.round(100 * (cnt.won || 0) / closedN) : null;
    var k = function (v, l, s2, cls) { return '<div class="rfqh-k' + (cls ? ' ' + cls : '') + '"><span>' + esc(l) + '</span><b>' + v + '</b>' + (s2 ? '<small>' + s2 + '</small>' : '') + '</div>'; };
    var h = '<div class="rfqh-kpi5">' + k(sentN, T('كل الطلبات'), esc(T('مفتوحة')) + ': ' + openN + (cnt.draft ? ' · ' + esc(T('مسودات')) + ': ' + cnt.draft : ''))
      + k(cnt.waiting || 0, T('بانتظار الردود'), '', 'w') + k(cnt.quoted || 0, T('وصلت عروض'), '', 'q')
      + k(cnt.won || 0, T('تمت الترسية'), winR == null ? '' : esc(T('نسبة الترسية')) + ': ' + winR + '%', 'g')
      + k(rate + '%', T('نسبة الردود'), '<bdi dir="ltr">' + repCos + ' / ' + sentCos + '</bdi> ' + esc(nCo(sentCos)), '') + '</div>';
    h += '<div class="rfqh-tools"><label class="rfqh-q"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input type="search" id="rfqh-q" placeholder="' + esc(T('ابحث بعنوان الطلب أو العميل أو الشركة')) + '" value="' + esc(q) + '"></label>'
      + '<select id="rfqh-sort" class="rfqh-sel" aria-label="' + esc(T('ترتيب الطلبات')) + '"><option value="new">' + esc(T('الأحدث أولًا')) + '</option><option value="old">' + esc(T('الأقدم أولًا')) + '</option><option value="dl">' + esc(T('أقرب موعد')) + '</option></select>'
      + (window.VD && VD.mng ? '<button type="button" class="btn-ghost rfqh-exp" data-rfqh-csv>⬇ ' + esc(T('تصدير CSV')) + '</button>' : '') + '</div>'
      + '<div class="rfqh-seg"><button type="button" data-fs="" aria-pressed="' + (fs === '') + '"' + (fs === '' ? ' class="on"' : '') + '>' + esc(T('الكل')) + ' <b>' + all + '</b></button>'
      + Object.keys(ST).map(function (s2) { return '<button type="button" data-fs="' + s2 + '" aria-pressed="' + (fs === s2) + '"' + (fs === s2 ? ' class="on"' : '') + (cnt[s2] ? '' : ' disabled') + '><i class="rfqh-dot-' + s2 + '"></i>' + esc(ST[s2]) + ' <b>' + (cnt[s2] || 0) + '</b></button>'; }).join('') + '</div>'
      + '<div class="rfqh-tbl"><div class="rfqh-th"><span>' + esc(T('طلب التسعير')) + '</span><span>' + esc(T('الشركات')) + '</span><span>' + esc(T('الردود')) + '</span><span>' + esc(T('أفضل عرض')) + '</span><span>' + esc(T('آخر موعد')) + '</span><span>' + esc(T('الحالة')) + '</span></div><div id="rfqh-list"></div></div>';
    body.innerHTML = h; document.getElementById('rfqh-sort').value = sort; rows();
    document.getElementById('rfqh-q').addEventListener('input', function (e) { q = e.target.value; clearTimeout(qT); qT = setTimeout(find, 250); });
    document.getElementById('rfqh-sort').addEventListener('change', function (e) { sort = e.target.value; find(); });
  }
  function rows(bad) {
    var box = document.getElementById('rfqh-list'); if (!box) return; var it = list; box.removeAttribute('aria-busy');
    if (bad) { box.innerHTML = '<div class="rfqh-empty"><b>' + esc(T('تعذّر التحميل.')) + '</b><button type="button" class="btn-ghost" data-rfqh-again>' + esc(T('حاول مرة أخرى')) + '</button></div>'; return; }
    box.innerHTML = it.length ? it.map(function (r) {
      var rp = r.sent ? Math.round(100 * (r.replied || 0) / r.sent) : 0;
      if (r.status === 'draft') { var sn = { analyzing: 1, failed: 1, items: 2, prep: 3 }[r.step] || 1;
        return '<div class="rfqh-tr rfqh-dr" data-rid="' + r.id + '" data-draft="1">'
          + '<span class="rfqh-c1"><span class="rfqh-ic rfqh-ic-d">✎</span><span class="rfqh-main"><b>' + esc(r.title || r.file || T('طلب بدون عنوان')) + '</b><small>' + [r.client ? '<bdi>' + esc(r.client) + '</bdi>' : '', r.title && r.file ? '<bdi>' + esc(r.file) + '</bdi>' : '', '<bdi title="' + esc(dt(r.at)) + '">' + esc(ago(r.at)) + '</bdi>', r.by ? '<bdi>' + esc(r.by) + '</bdi>' : '', r.items ? '<bdi>' + esc(nIt(r.items)) + '</bdi>' : ''].filter(Boolean).join(' · ') + '</small></span></span>'
          + '<span class="rfqh-c2 rfqh-dsteps" data-l="' + esc(T('وقف عند')) + '"><span class="rfqh-dbar">' + [1, 2, 3].map(function (i) { return '<i class="' + (i < sn ? 'done' : i === sn ? 'on' : '') + '"></i>'; }).join('') + '</span><small class="' + (r.step === 'failed' ? 'bad' : '') + '">' + esc(SL[r.step] || SL.items) + '</small></span>'
          + '<span class="rfqh-c3"></span><span class="rfqh-c4"></span>'
          + '<span class="rfqh-c5" data-l="' + esc(T('آخر موعد')) + '">' + dlBadge(r.deadline, true) + '</span>'
          + '<span class="rfqh-c6 rfqh-dact">' + pill('draft') + '<button type="button" class="rfqh-go" aria-label="' + esc(T('أكمل') + ' ' + (r.title || r.file || T('طلب بدون عنوان'))) + '">' + esc(T('أكمل')) + ' ' + (RTL ? '←' : '→') + '</button><button type="button" class="rfqh-ddel" title="' + esc(T('احذف المسودة')) + '" aria-label="' + esc(T('احذف المسودة') + ' ' + (r.title || r.file || '')) + '" data-ddel="' + r.id + '">✕</button></span></div>'; }
      return '<button type="button" class="rfqh-tr" data-rid="' + r.id + '">'
        + '<span class="rfqh-c1"><span class="rfqh-ic">RFQ</span><span class="rfqh-main"><b>' + esc(r.title || r.file || T('طلب بدون عنوان')) + '</b><small>' + [r.client ? '<bdi>' + esc(r.client) + '</bdi>' : '', '<bdi title="' + esc(dt(r.at)) + '">' + esc(ago(r.at)) + '</bdi>', r.by ? '<bdi>' + esc(r.by) + '</bdi>' : '', '<bdi>' + esc(nIt(r.items)) + '</bdi>'].filter(Boolean).join(' · ') + '</small></span></span>'
        + '<span class="rfqh-c2" data-l="' + esc(T('الشركات')) + '"><span class="rfqh-avs">' + r.cos.slice(0, 4).map(function (c) { return '<i title="' + esc(c) + '">' + ini(c) + '</i>'; }).join('') + (r.total > 4 ? '<i class="more">+' + (r.total - 4) + '</i>' : '') + '</span></span>'
        + '<span class="rfqh-c3" data-l="' + esc(T('الردود')) + '"><span class="rfqh-prog"><i style="width:' + rp + '%"></i></span><small><bdi dir="ltr">' + (r.replied || 0) + ' / ' + r.sent + '</bdi>' + (r.sent < r.total ? ' · <em>' + (r.total - r.sent) + ' ' + esc(T('لم يُرسل')) + '</em>' : '') + '</small></span>'
        + '<span class="rfqh-c4" data-l="' + esc(T('أفضل عرض')) + '">' + (r.winner ? '<span class="rfqh-win">🏆 ' + esc(r.winner) + '</span>' : r.best ? '<b>' + money(r.best) + '</b><small>' + esc(r.best.name) + '</small>' : '<span class="rfqh-mute">—</span>') + '</span>'
        + '<span class="rfqh-c5" data-l="' + esc(T('آخر موعد')) + '">' + dlBadge(r.deadline, isOpen(r.status)) + '</span>'
        + '<span class="rfqh-c6">' + pill(r.status) + '</span></button>'; }).join('')
      : '<div class="rfqh-empty"><b>' + esc(T('لا توجد نتائج مطابقة')) + '</b><button type="button" class="btn-ghost" data-rfqh-clear>' + esc(T('امسح البحث والتصفية')) + '</button></div>';
    if (it.length && it.length < tot) box.insertAdjacentHTML('beforeend', '<div class="rfqh-more"><button type="button" class="btn-ghost" data-rfqh-more>' + esc(V.L.more) + '</button> <small><bdi dir="ltr">' + it.length + ' / ' + tot + '</bdi></small></div>');
  }
  function csv() { // كل نتائج البحث، لا المعروض فقط
    var b0 = body.querySelector('[data-rfqh-csv]'); if (b0) b0.disabled = true;
    api(lq('&all=1')).then(function (j) { if (!j.ok) throw 0; csvOut(j.items); }).catch(function () { toast(T('تعذّر التحميل.'), 3500); }).then(function () { if (b0) b0.disabled = false; });
  }
  function csvOut(items) {
    var c = function (v) { v = String(v == null ? '' : v); if (/^[=+\-@\t\r]/.test(v) && !/^[+-]?[\d\s().,]+$/.test(v)) v = "'" + v; /* لا تُنفَّذ كصيغة في Excel */ return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
    var lines = [[T('طلب التسعير'), T('العميل'), T('التاريخ'), T('أرسله'), T('البنود'), T('أُرسل'), T('إجمالي الشركات'), T('الردود'), T('أفضل عرض'), T('العملة'), T('رسا على'), T('آخر موعد'), T('الحالة')].map(c).join(',')];
    items.forEach(function (r) { lines.push([r.title || r.file, r.client, dt(r.at), r.by, r.items, r.sent, r.total, r.replied || 0, r.best ? r.best.v : '', r.best ? r.best.cur : '', r.winner, r.deadline, ST[r.status] || r.status].map(c).join(',')); });
    var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['\ufeff' + lines.join('\n')], { type: 'text/csv;charset=utf-8' })); a.download = 'rfq-history.csv'; a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
  }

  /* ---------- تفاصيل الطلب ---------- */
  var oSeq = 0; // رد متأخر لطلب سابق لا يُعرض فوق الطلب المفتوح
  function open1(id) { var r0 = list.filter(function (x) { return String(x.id) === String(id); })[0]; if (r0 && r0.status === 'draft' && window.vdRfqResume) { d.close(); return window.vdRfqResume(+id); } sk(); var s = ++oSeq; api('ajax=rfq&id=' + id).then(function (j) { if (s !== oSeq) return; if (!j.ok) throw 0; if (j.r.status === 'draft' && window.vdRfqResume) { d.close(); return window.vdRfqResume(+id); } cur = j.r; ordFor = 0; canDel = !!j.can_del; vdUrl('r', cur.id); drawOne(); }).catch(err); }
  function sync() { stale = true; list.forEach(function (x) { if (x.id !== cur.id) return; x.status = cur.status; var rs = cur.results; x.replied = rs.filter(function (c) { return c.reply === 'replied'; }).length;
    var w = rs.filter(function (c) { return c.award; })[0]; x.winner = w ? w.name : ''; var bst = null, cs = {}; rs.forEach(function (c) { if (c.reply === 'replied' && c.price !== '' && c.price != null) { cs[c.cur || 'SAR'] = 1; var v = +c.price; if (!bst || v < bst.v) bst = { v: v, cur: c.cur || '', name: c.name }; } }); x.best = Object.keys(cs).length > 1 ? null : bst; }); }
  /* مجموع البنود لا يطابق السعر الإجمالي المكتوب: قد تكون ضريبة أو خصمًا أو خطأ في القراءة */
  function sumBad(c) { var a = qOf(c.id)[0], s = 0, n = 0; if (!a || c.reply !== 'replied' || c.price === '' || c.price == null) return ''; (a.items || []).forEach(function (x) { if (x.p === '' || !cur.items[x.i]) return; n++; s += +x.p * qQty(cur.items[x.i].qty); }); if (!n || n < coItems(c).length || Math.abs(s - +c.price) <= Math.max(1, s * 0.005)) return '';
    return '<p class="rfqh-sumbad">' + esc(T('مجموع البنود %s لا يساوي السعر الإجمالي %t. راجع الضريبة أو الخصم.')).replace('%s', '<bdi dir="ltr">' + num(s) + '</bdi>').replace('%t', '<bdi dir="ltr">' + num(c.price) + '</bdi>') + '</p>'; }
  var ord = {}, ordFor = 0;
  function offers() {
    var r = cur, rs = r.results, low = null, curs = {}; rs.forEach(function (c) { if (c.reply === 'replied' && c.price !== '' && c.price != null) { curs[c.cur || 'SAR'] = 1; if (low == null || +c.price < low) low = +c.price; } }); if (Object.keys(curs).length > 1) low = null; /* عملات مختلفة: لا نقارن */
    var rep = rs.filter(function (c) { return c.reply === 'replied'; }).length;
    var pv = function (c) { return c.reply === 'replied' && c.price !== '' && c.price != null ? +c.price : null; }, one = Object.keys(curs).length === 1; /* الأقل سعرًا أولًا، ثم من لم يسعّر، ثم من اعتذر. الترتيب يثبت أثناء الكتابة حتى لا تتحرك الخانات */
    var rk = function (c) { return !c.ok ? 4 : c.reply === 'declined' ? 3 : pv(c) == null ? 2 : 1; };
    if (one && ordFor !== r.id) { ordFor = r.id; ord = {}; rs.slice().sort(function (a, b) { return rk(a) - rk(b) || (pv(a) || 0) - (pv(b) || 0); }).forEach(function (c, i) { ord[c.id] = i; }); }
    if (ordFor === r.id) rs = rs.slice().sort(function (a, b) { return ord[a.id] - ord[b.id]; });
    return '<div class="rfqh-card"><div class="rfqh-card-h"><h4>' + esc(T('مقارنة العروض')) + '</h4><small>' + esc(T('سجّل ردّ كل شركة وسعرها، ثم اختر العرض الفائز.')) + '</small><span class="rfqh-chip"><bdi dir="ltr">' + rep + ' / ' + rs.length + '</bdi> ' + esc(T('ردّت')) + '</span></div>'
      + '<div class="rfqh-offers">' + rs.map(function (c) {
        var isLow = c.reply === 'replied' && low != null && c.price !== '' && c.price != null && +c.price === low && rep > 1, pc = c.cur || 'SAR';
        return '<div class="rfqh-of' + (c.award ? ' won' : '') + (c.ok ? '' : ' off') + '" data-cid="' + c.id + '">'
          + '<div class="rfqh-of-n"><span class="rfqh-av">' + ini(c.name) + '</span><span class="min-w-0"><b>' + esc(c.name) + '</b>' + (c.ok ? '<small dir="ltr">' + esc((c.to || []).join(', ')) + '</small>' : '<small class="rfqh-err">' + esc(T('لم يُرسل')) + (c.error ? ': ' + esc(c.error) : '') + '</small>') + '</span>'
          + (c.award ? '<span class="rfqh-tag-won">🏆 ' + esc(T('الفائز')) + '</span>' : isLow ? '<span class="rfqh-tag-low">' + esc(T('أقل سعر')) + '</span>' : low > 0 && pv(c) > low ? '<span class="rfqh-tag-up"><bdi dir="ltr">+' + (Math.round((pv(c) - low) / low * 1000) / 10) + '%</bdi> ' + esc(T('عن الأقل')) + '</span>' : '') + '</div>'
          + (c.ok ? '<div class="rfqh-of-f"><div class="rfqh-rep" role="group" aria-label="' + esc(T('رد %s').replace('%s', c.name)) + '">' + [['', T('لم يردّ')], ['replied', T('ردّ بعرض')], ['declined', T('اعتذر')]].map(function (o) { return '<button type="button" data-rep="' + o[0] + '" aria-pressed="' + ((c.reply || '') === o[0]) + '"' + ((c.reply || '') === o[0] ? ' class="on"' : '') + '>' + esc(o[1]) + '</button>'; }).join('') + '</div>'
            + '<label class="rfqh-price"><input type="text" inputmode="decimal" dir="ltr" data-f="price" aria-label="' + esc(T('سعر %s').replace('%s', c.name)) + '" value="' + esc(c.price ? num(c.price) : '') + '" placeholder="' + esc(T('السعر')) + '"' + (c.reply === 'declined' ? ' disabled' : '') + '><select data-f="cur" aria-label="' + esc(T('عملة %s').replace('%s', c.name)) + '">' + CUR.map(function (x) { return '<option' + (x === pc ? ' selected' : '') + '>' + x + '</option>'; }).join('') + '</select></label>'
            + '<input type="text" class="rfqh-lead" data-f="lead" aria-label="' + esc(T('مدة توريد %s').replace('%s', c.name)) + '" dir="auto" value="' + esc(c.lead || '') + '" placeholder="' + esc(T('مدة التوريد')) + '"' + (c.reply === 'declined' ? ' disabled' : '') + '>'
            + '<button type="button" class="rfqh-award' + (c.award ? ' on' : '') + '" data-award="' + (c.award ? 0 : 1) + '"' + (c.reply === 'declined' ? ' disabled' : '') + '>' + esc(c.award ? T('إلغاء الترسية') : T('ترسية')) + '</button></div>' : '')
          + (c.ok ? sumBad(c) + qBlock(c) : '') + '</div>'; }).join('') + '</div></div>';
  }
  /* ---------- استقبال عروض الأسعار: ملف كل شركة، أسعار بنودها، والمقارنة ---------- */
  var edCid = null, guess = {};
  var qOf = function (cid) { return (cur.quotes || []).filter(function (x) { return x.cid === cid; }); };
  var qQty = function (v) { var m = String(v == null ? '' : v).replace(/[٠-٩]/g, function (ch) { return ch.charCodeAt(0) - 1632; }).match(/\d[\d,٬]*(?:\.\d+)?/), x = m ? parseFloat(m[0].replace(/[,٬]/g, '')) : 0; return x > 0 ? x : 1; }; /* أول رقم في نص الكمية فقط */
  /* السعر المكتوب بالصيغة الأمريكية أو الأوروبية: null إن كان فارغًا، وNaN إن كان سالبًا أو غير واضح (القواعد نفسها في vendors_price على الخادم) */
  var qCur = function (el) { var c = el && el.closest('[data-cid]'), s = c && c.querySelector('select[data-f=cur]'); return s ? s.value : ''; };
  var qNum = function (v, cu) { var d3 = /^(KWD|BHD|OMR|JOD|TND|IQD|LYD)$/.test(cu || ''); v = String(v == null ? '' : v).trim().replace(/[٠-٩]/g, function (ch) { return ch.charCodeAt(0) - 1632; }).replace(/[۰-۹]/g, function (ch) { return ch.charCodeAt(0) - 1776; }).replace(/[٬’]/g, "'").replace(/،/g, ','); if (!v) return null;
    var m = v.match(/^([^\d]*)(\d(?:[\d.,٫'\s]*\d)?)([^\d]*)$/), x; if (!m || /[-−–(]/.test(m[1])) return NaN; var n = m[2].replace(/\s+/g, "'");
    if (/^\d+$/.test(n) || (d3 && /^\d+\.\d{3}$/.test(n))) return +n;
    if ((x = n.match(/^(\d{1,3}(?:'\d{3})+|\d+)[.,٫](\d+)$|^(\d{1,3}(?:'\d{3})+)$/)) && !/^[1-9]\d{0,2}[.,]\d{3}$/.test(n)) return +((x[1] || x[3]).replace(/'/g, '') + '.' + (x[2] || 0));
    if ((x = n.match(/^\d{1,3}(?:,\d{3})+(?:[.٫](\d+))?$/))) return +(n.replace(/[.٫]\d+$/, '').replace(/,/g, '') + '.' + (x[1] || 0));
    if ((x = n.match(/^\d{1,3}(?:\.\d{3})+[,٫](\d+)$/)) || /^\d{1,3}(?:\.\d{3}){2,}$/.test(n)) return +(n.replace(/[,٫]\d+$/, '').replace(/\./g, '') + '.' + (x ? x[1] : 0));
    return NaN; };
  /* ما كُتب ولم يُحفظ بعد (أسعار البنود والأسعار والملاحظات) يبقى عند إعادة رسم الطلب */
  var kept = {};
  function fkey(x) { var c = x.closest('[data-cid]'), tr = x.closest('tr[data-i]'), a = ['data-qp', 'data-qn', 'data-qvalid'].filter(function (k) { return x.hasAttribute(k); })[0] || (x.dataset.f && x.tagName === 'INPUT' ? x.dataset.f : ''); return x.id === 'rfqh-note' ? cur.id + '::note' : c && a ? cur.id + ':' + c.dataset.cid + ':' + (a.indexOf('data-q') === 0 ? 'q:' : '') + a + (tr ? tr.dataset.i : '') : ''; }
  function forget(p) { Object.keys(kept).forEach(function (k) { if (k.indexOf(p) === 0) delete kept[k]; }); }
  function put() { body.querySelectorAll('input,textarea').forEach(function (x) { var k = fkey(x); if (k && kept[k] != null) x.value = kept[k]; }); }
  function coItems(c) { var idx = [], miss = false; (c.items || []).forEach(function (nm) { for (var i = 0; i < cur.items.length; i++) if (idx.indexOf(i) < 0 && String(cur.items[i].item).slice(0, 200) === nm) { idx.push(i); return; } miss = true; }); if (!idx.length || miss) idx = cur.items.map(function (_, i) { return i; }); return idx; }
  function qBlock(c) {
    var qs = qOf(c.id), act = qs[0], pr = act ? (act.items || []).filter(function (x) { return x.p !== ''; }).length : 0, pq = qs.filter(function (x) { return x.guess; })[0], g = guess[c.id] || (pq ? pq.guess : null);
    var mails = qs.filter(function (x) { return x.src === 'mail' && !x.has_file; }).map(function (x) { return '<details class="rfqh-qm"><summary>✉ ' + esc(T('رد بالبريد')) + ' · <bdi>' + esc(dt(x.at)) + '</bdi>' + (x.from ? ' · <bdi dir="ltr">' + esc(x.from) + '</bdi>' : '') + '</summary><p dir="auto">' + esc(x.body || T('الرد بلا نص.')) + '</p></details>'; }).join('');
    var files = qs.filter(function (x) { return x.has_file; }).map(function (x) { return '<span class="rfqh-qf"><a href="' + esc(x.dl) + '" title="' + esc(dt(x.at)) + (x.by ? ' · ' + esc(x.by) : '') + (x.from ? ' · ' + esc(x.from) : '') + '">' + (x.src === 'mail' ? '✉' : '📎') + ' <bdi>' + esc(x.file) + '</bdi></a>' + (V.edit && (canDel || x.uid === V.uid) ? '<button type="button" data-qdel="' + x.id + '" title="' + esc(T('حذف')) + '" aria-label="' + esc(T('حذف ملف %s').replace('%s', x.file)) + '">×</button>' : '') + '</span>'; }).join('');
    var h = '<div class="rfqh-qb">' + files + (V.edit ? '<label class="rfqh-qup" data-qupb role="button" tabindex="0" aria-label="' + esc(T('استلام عرض السعر') + ' ' + c.name) + '"><input type="file" data-qup hidden accept=".pdf,.xlsx,.xls,.csv,.docx,.doc,.txt,.png,.jpg,.jpeg,.webp,.eml,.msg">⬆ ' + esc(T('استلام عرض السعر')) + '</label>' : '')
      + (cur.items.length && (V.edit || pr) ? '<button type="button" class="rfqh-qed' + (edCid === c.id ? ' on' : '') + '" data-qed>' + esc(T('أسعار البنود')) + (pr ? ' <bdi dir="ltr">' + pr + '/' + coItems(c).length + '</bdi>' : '') + '</button>' : '')
      + (act && act.valid ? '<span class="rfqh-qv">' + esc(T('صلاحية العرض')) + ': <bdi>' + esc(act.valid) + '</bdi></span>' : '') + '</div>';
    h += mails;
    if (g) h += '<div class="rfqh-qg"><span>' + esc(pq && !guess[c.id] ? T('قرأنا من رد المورد') : T('قرأنا من الملف')) + ': ' + [g.total ? '<b><bdi dir="ltr">' + num(g.total) + (g.cur ? ' ' + esc(g.cur) : '') + '</bdi></b>' : '', g.lead ? esc(T('مدة التوريد')) + ' <bdi>' + esc(g.lead) + '</bdi>' : '', g.valid ? esc(T('صلاحية العرض')) + ' <bdi>' + esc(g.valid) + '</bdi>' : ''].filter(Boolean).join(' · ') + '</span><button type="button" data-qok>' + esc(T('اعتمد')) + '</button><button type="button" data-qno>' + esc(T('تجاهل')) + '</button></div>';
    return h + (edCid === c.id ? qEditor(c) : '');
  }
  function qEditor(c) { var act = qOf(c.id)[0] || {}, by = {}; (act.items || []).forEach(function (x) { by[x.i] = x; }); var ro = V.edit ? '' : ' disabled';
    var rows = coItems(c).map(function (i, n) { var it = cur.items[i], x = by[i] || {}; return '<tr data-i="' + i + '" data-q="' + esc(it.qty || '') + '"><td>' + (n + 1) + '</td><td>' + esc(it.item) + '</td><td>' + esc(it.qty || '—') + '</td><td><input type="text" inputmode="decimal" dir="ltr" class="rfqh-qi" data-qp value="' + esc(x.p != null && x.p !== '' ? num(x.p) : '') + '"' + ro + '></td><td><input type="text" dir="auto" class="rfqh-qi rfqh-qn" data-qn maxlength="200" value="' + esc(x.n || '') + '"' + ro + '></td><td data-qlt>—</td></tr>'; }).join('');
    return '<div class="rfqh-qe"><div class="rfqh-tw"><table class="rfq-tbl"><tr><th>#</th><th>' + esc(T('البند')) + '</th><th>' + esc(T('الكمية')) + '</th><th>' + esc(T('سعر الوحدة')) + ' (' + esc(c.cur || 'SAR') + ')</th><th>' + esc(T('ملاحظة')) + '</th><th>' + esc(T('الإجمالي')) + '</th></tr>' + rows + '</table></div>'
      + '<div class="rfqh-qe-f"><label>' + esc(T('صلاحية العرض')) + '<input type="text" dir="auto" class="rfqh-qi" data-qvalid maxlength="60" value="' + esc(act.valid || '') + '"' + ro + '></label><span class="rfqh-qsum">' + esc(T('إجمالي العرض')) + ': <b data-qsum>—</b></span>'
      + (V.edit ? '<button type="button" class="btn-ghost" data-qcancel>' + esc(T('إلغاء')) + '</button><button type="button" class="btn-primary" data-qsave>' + esc(T('حفظ الأسعار')) + '</button>' : '') + '</div></div>'; }
  function qCalc() { var bx = body.querySelector('.rfqh-qe'); if (!bx) return; var sum = 0, any = false; bx.querySelectorAll('tr[data-i]').forEach(function (tr) { var p = qNum(tr.querySelector('[data-qp]').value, qCur(bx)), q = qQty(tr.dataset.q); tr.querySelector('[data-qlt]').innerHTML = p == null || p !== p ? '—' : '<bdi dir="ltr">' + num(p * q) + '</bdi>'; tr.querySelector('[data-qp]').classList.toggle('bad', p !== p); if (p != null && p === p) { sum += p * q; any = true; } }); bx.querySelector('[data-qsum]').innerHTML = any ? '<bdi dir="ltr">' + num(sum) + '</bdi>' : '—'; }
  function redraw() { var y = body.scrollTop, a = body.contains(document.activeElement) ? document.activeElement : null, k = a && fkey(a), c = a && a.closest('[data-cid]'), at = a && ['data-rep', 'data-award', 'data-qed', 'data-set', 'data-f'].filter(function (n) { return a.hasAttribute(n); })[0], sl = null; try { sl = k && [a.selectionStart, a.selectionEnd]; } catch (e) {}
    var av = at && a.getAttribute(at); drawOne(); body.scrollTop = y; qCalc();
    var el = k ? [].filter.call(body.querySelectorAll('input,textarea'), function (x) { return fkey(x) === k; })[0] : at ? body.querySelector((c ? '[data-cid="' + c.dataset.cid + '"] ' : '') + '[' + at + (at === 'data-award' || at === 'data-qed' ? '' : '="' + av + '"') + ']') : null; /* المكان والتركيز كما كانا */
    if (el) { el.focus({ preventScroll: true }); if (sl) try { el.setSelectionRange(sl[0], sl[1]); } catch (e) {} } }
  function qApply(j) { if (j.quotes) cur.quotes = j.quotes; if (j.results && j.results.length) cur.results = j.results; if (j.status) cur.status = j.status; sync(); redraw(); }
  function qUpload(cid, file) { if (!file || !cur) return; if (V.maxUp && file.size > V.maxUp * 1048576) return toast(T('__big')); var fd = new FormData(); fd.append('_csrf', V.csrf); fd.append('action', 'rfq_q_up'); fd.append('id', cur.id); fd.append('cid', cid); fd.append('f', file); toast(T('يُرفع الملف…'));
    fetch(V.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': V.csrf, 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) { toast(j.error || T('تعذّر الحفظ')); return; }
      var g = j.guess || {}; if (g.total || g.lead || g.valid) guess[cid] = g; else delete guess[cid]; qApply(j); toast(j.read ? T('استُلم العرض') : T('استُلم العرض. لم نستطع قراءة نصه، فأدخل الأسعار يدويًّا.')); }).catch(function () { toast(T('تعذّر الحفظ')); }); }
  function qSave(cid, o) { var c = cur.results.filter(function (x) { return x.id === cid; })[0] || {}, act = qOf(cid)[0] || {}; o.action = 'rfq_q_save'; o.id = cur.id; o.cid = cid; if (o.cur == null) o.cur = c.cur || 'SAR'; if (o.lead == null) o.lead = c.lead || ''; if (o.valid == null) o.valid = act.valid || ''; if (o.items == null) o.items = JSON.stringify(act.items || []); if (o.total == null) o.total = c.price || '';
    return post(o).then(function (j) { if (!j.ok) { toast(j.error || T('تعذّر الحفظ')); return false; } delete guess[cid]; if (edCid === cid) edCid = null; forget(cur.id + ':' + cid + ':'); qApply(j); toast(T('حُفظ')); return true; }).catch(function () { toast(T('تعذّر الحفظ')); return false; }); }
  function matrix() {
    var r = cur, cols = r.results.filter(function (c) { var a = qOf(c.id)[0]; return a && (a.items || []).some(function (x) { return x.p !== ''; }); }); if (!cols.length) return '';
    var curs = {}; cols.forEach(function (c) { curs[c.cur || 'SAR'] = 1; }); var same = Object.keys(curs).length === 1;
    var maps = cols.map(function (c) { var m = {}; qOf(c.id)[0].items.forEach(function (x) { if (x.p !== '') m[x.i] = +x.p; }); return m; }), tots = cols.map(function () { return 0; });
    var rows = r.items.map(function (it, i) { var vals = maps.map(function (m) { return m[i]; }), have = vals.filter(function (v) { return v != null; }); if (!have.length) return ''; var mn = same && have.length > 1 ? Math.min.apply(null, have) : null, q = qQty(it.qty);
      return '<tr><td>' + (i + 1) + '</td><td>' + esc(it.item) + '</td><td>' + esc(it.qty || '—') + '</td>' + vals.map(function (v, k) { if (v == null) return '<td class="rfqh-mx-c">—</td>'; tots[k] += v * q; return '<td class="rfqh-mx-c' + (v === mn ? ' low' : '') + '"><bdi dir="ltr">' + num(v) + '</bdi></td>'; }).join('') + '</tr>'; }).join('');
    var cnt = maps.map(function (m) { return Object.keys(m).length; }), full = cnt.every(function (n) { return n === cnt[0]; }); /* لا نظلّل أقل إجمالي إن لم تسعّر الشركات البنود نفسها */
    var tmin = same && full && cols.length > 1 ? Math.min.apply(null, tots) : null;
    return '<div class="rfqh-card"><div class="rfqh-card-h"><h4>' + esc(T('مقارنة أسعار البنود')) + '</h4><small>' + esc(same ? T('أقل سعر لكل بند مظلَّل. الإجمالي = سعر الوحدة × الكمية.') : T('عملات العروض مختلفة، فلا نظلّل الأقل.')) + '</small></div><div class="rfqh-tw"><table class="rfq-tbl rfqh-mx"><tr><th>#</th><th>' + esc(T('البند')) + '</th><th>' + esc(T('الكمية')) + '</th>'
      + cols.map(function (c) { return '<th class="rfqh-mx-c"><bdi>' + esc(c.name) + '</bdi><small>' + esc(c.cur || 'SAR') + '</small></th>'; }).join('') + '</tr>' + rows
      + '<tr class="rfqh-mx-t"><td></td><td>' + esc(T('الإجمالي')) + '</td><td></td>' + tots.map(function (v) { return '<td class="rfqh-mx-c' + (v === tmin ? ' low' : '') + '"><bdi dir="ltr">' + num(v) + '</bdi></td>'; }).join('') + '</tr></table></div></div>';
  }
  function drawOne() {
    var r = cur; if (sub) sub.textContent = T('تفاصيل الطلب ومقارنة العروض');
    var flow = ['waiting', 'quoted', 'won'], fi = flow.indexOf(r.status);
    var h = '<div class="rfqh-bar"><button type="button" class="btn-ghost" data-rfqh-back>' + (RTL ? '→ ' : '← ') + esc(T('كل الطلبات')) + '</button><span class="rfqh-nav"><button type="button" data-step="-1" title="' + esc(T('الطلب السابق')) + '" aria-label="' + esc(T('الطلب السابق')) + '">' + (RTL ? '›' : '‹') + '</button><button type="button" data-step="1" title="' + esc(T('الطلب التالي')) + '" aria-label="' + esc(T('الطلب التالي')) + '">' + (RTL ? '‹' : '›') + '</button></span></div>';
    h += '<div class="rfqh-hero"><div class="min-w-0"><div class="rfqh-hero-t"><h3 dir="auto">' + esc(r.title || r.file || T('طلب بدون عنوان')) + '</h3>' + pill(r.status) + '</div><p>' + [r.client ? '<bdi>' + esc(r.client) + '</bdi>' : '', '<bdi>' + esc(dt(r.at)) + '</bdi>', r.by ? '<bdi>' + esc(T('أرسله')) + ' ' + esc(r.by) + '</bdi>' : ''].filter(Boolean).join(' · ') + '</p></div>'
      + '<div class="rfqh-hero-a"><button type="button" class="btn-ghost" data-rfqh-link>' + esc(T('نسخ الرابط')) + '</button>' + (r.has_file ? '<a class="btn-ghost" href="' + esc(r.dl) + '">⬇ ' + esc(T('الملف الأصلي')) + '</a>' : '') + '</div></div>';
    var ib = r.inbox, hasRef = (r.results || []).some(function (x) { return x.ok && x.ref; });
    if (ib && r.status !== 'draft' && (r.results || []).some(function (x) { return x.ok; })) h += '<div class="rfqh-ib' + (ib.can && hasRef && !ib.err ? '' : ' warn') + '"><span>✉ ' + (!hasRef ? esc(T('أُرسل هذا الطلب قبل تفعيل سحب الردود، فارفع عروضه يدويًّا.')) : !ib.can ? esc(ib.why) : (esc(T('تُسحب ردود الموردين تلقائيًّا كل ساعة من')) + ' <bdi dir="ltr">' + esc(ib.box) + '</bdi>' + (ib.err ? ' · ' + esc(ib.err) : ib.at ? ' · ' + esc(T('آخر فحص')) + ' <bdi>' + esc(new Date(ib.at * 1000).toLocaleString(document.documentElement.lang || 'ar', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })) + '</bdi>' : ''))) + '</span>' + (ib.can && hasRef && V.edit ? '<button type="button" class="btn-ghost" data-rfqh-inbox>' + esc(T('افحص البريد الآن')) + '</button>' : '') + '</div>';
    h += '<div class="rfqh-flow">' + flow.map(function (s2, i) { return '<button type="button" data-set="' + s2 + '"' + (r.status === s2 ? ' aria-current="step"' : '') + ' class="' + (r.status === s2 ? 'on' : fi > i ? 'ok' : '') + '"><span>' + (fi > i ? '✓' : i + 1) + '</span>' + esc(ST[s2]) + '</button>'; }).join('<i></i>')
      + '<span class="rfqh-flow-x"><button type="button" data-set="lost"' + (r.status === 'lost' ? ' aria-current="step" class="on lost"' : '') + '>' + esc(ST.lost) + '</button><button type="button" data-set="closed"' + (r.status === 'closed' ? ' aria-current="step" class="on"' : '') + '>' + esc(ST.closed) + '</button></span></div>';
    var rep = r.results.filter(function (c) { return c.reply === 'replied'; }).length, x = dl(r.deadline);
    var side = '<div class="rfqh-card rfqh-sum"><div><b>' + r.items.length + '</b><span>' + esc(T('البنود')) + '</span></div><div><b>' + r.sent + '<small>/' + r.total + '</small></b><span>' + esc(T('أُرسل')) + '</span></div><div><b>' + rep + '</b><span>' + esc(T('ردّت')) + '</span></div></div>'
      + '<div class="rfqh-card rfqh-meta">' + (r.deadline ? '<div><span>' + esc(T('آخر موعد')) + '</span><b>' + (x && x.date ? esc(x.date.toLocaleDateString(lang, { day: 'numeric', month: 'short', year: 'numeric' })) : '<span dir="auto">' + esc(r.deadline) + '</span>') + '</b>' + (x && x.date && isOpen(r.status) ? '<small class="' + (x.days < 0 ? 'x' : x.days <= 3 ? 'w' : '') + '">' + esc(x.days < 0 ? T('فات الموعد') : x.days === 0 ? T('اليوم') : (EN ? x.days + ' days left' : 'باقي ' + x.days + ' يوم')) + '</small>' : '') + '</div>' : '')
      + (r.client ? '<div><span>' + esc(T('العميل')) + '</span><b dir="auto">' + esc(r.client) + '</b></div>' : '')
      + '<div><span>' + esc(T('المرسل')) + '</span><b>' + esc(r.sender === 'personal' ? T('إيميلي الشخصي') : T('إيميل الشركة')) + '</b></div>'
      + (r.file ? '<div><span>' + esc(T('الملف')) + '</span><b dir="auto" class="rfqh-fn">' + esc(r.file) + '</b></div>' : '') + '</div>'
      + '<div class="rfqh-card"><h4 class="rfqh-h">' + esc(T('ملاحظات')) + ' <small id="rfqh-saved" hidden>✓ ' + esc(T('حُفظ')) + '</small></h4><textarea id="rfqh-note" class="rfqh-note" rows="4" placeholder="' + esc(T('اكتب ملاحظاتك عن العروض والأسعار…')) + '" dir="auto">' + esc(r.note) + '</textarea></div>'
      + (canDel ? '<button type="button" class="rfqh-del" data-rfqh-del>🗑 ' + esc(T('حذف الطلب')) + '</button>' : '');
    var main = offers() + matrix();
    if (r.items.length) main += '<div class="rfqh-card"><div class="rfqh-card-h"><h4>' + esc(T('البنود')) + '</h4><span class="rfqh-chip">' + r.items.length + '</span></div><div class="rfqh-tw"><table class="rfq-tbl"><tr><th>#</th><th>' + esc(T('البند')) + '</th><th>' + esc(T('الكمية')) + '</th><th>' + esc(T('المواصفات')) + '</th></tr>'
      + r.items.map(function (it, i) { return '<tr><td>' + (i + 1) + '</td><td>' + esc(it.item) + '</td><td>' + esc(it.qty || '—') + '</td><td>' + esc(it.spec || '—') + '</td></tr>'; }).join('') + '</table></div></div>';
    main += '<div class="rfqh-card"><div class="rfqh-card-h"><h4>' + esc(T('الرسائل المرسلة')) + '</h4></div>' + r.results.map(function (c) {
      return '<details class="rfqh-mail"><summary><b>' + esc(c.name) + '</b>' + (c.ok ? '<span class="rfq-tag rfq-tag-v">' + esc(T('أُرسل')) + '</span>' : '<span class="rfq-tag rfq-tag-x">' + esc(T('لم يُرسل')) + '</span>') + '<small dir="ltr">' + esc((c.to || []).join(', ')) + '</small></summary><div>'
        + (c.subject ? '<p>✉ <span dir="auto">' + esc(c.subject) + '</span></p>' : '') + (c.items && c.items.length ? '<span class="rfqh-cos">' + c.items.map(function (x2) { return '<i>' + esc(x2) + '</i>'; }).join('') + '</span>' : '')
        + (c.att_names && c.att_names.length ? '<p>📎 ' + esc(c.att_names.join(' · ')) + '</p>' : '') + (!c.ok && c.error ? '<p class="rfqh-err">' + esc(c.error) + '</p>' : '') + '</div></details>'; }).join('') + '</div>';
    body.innerHTML = h + '<div class="rfqh-grid"><div class="rfqh-col">' + main + '</div><aside class="rfqh-col">' + side + '</aside></div>'; body.scrollTop = 0;
    put(); if (kept[r.id + '::note'] != null && noteBad === r.id) noteState('bad'); }
  /* الملاحظات: تُحفظ تلقائيًّا بالدور، وعند تعذّر الحفظ يبقى النص مع زر إعادة المحاولة */
  var noteT = null, noteBad = 0, noteQ = Promise.resolve();
  function noteState(s) { var x = document.getElementById('rfqh-saved'); if (!x) return; x.hidden = !s; x.className = s === 'bad' ? 'rfqh-err' : ''; x.innerHTML = s === 'bad' ? esc(T('لم يُحفظ')) + ' · <button type="button" class="link" data-note-again>' + esc(T('أعد المحاولة')) + '</button>' : '✓ ' + esc(T('حُفظ')); if (s === 'ok') setTimeout(function () { if (!x.className) x.hidden = true; }, 1500); }
  function noteSave(r) { clearTimeout(noteT); var k = r.id + '::note', v = kept[k]; if (v == null) return; noteQ = noteQ.then(function () { return post({ action: 'rfq_upd', id: r.id, note: v }); }).then(function (j) { var on = cur && cur.id === r.id;
    if (!j.ok) { noteBad = r.id; if (on) noteState('bad'); else toast(T('تعذّر الحفظ')); return; } noteBad = 0; r.note = v; if (kept[k] === v) delete kept[k]; if (on) noteState('ok'); });
  }
  function setStatus(v) { if (!cur || cur.status === v) return; var r = cur, won = r.results.some(function (c) { return c.award; });
    if (v === 'won' && !won) { var bs = body.querySelectorAll('[data-award]:not([disabled])'); toast(T('اختر الشركة الفائزة أولًا بزر «ترسية» في بطاقتها، فتتغيّر الحالة تلقائيًّا.'), 4500); bs.forEach(function (b) { b.classList.add('ask'); setTimeout(function () { b.classList.remove('ask'); }, 4500); }); if (bs[0]) { bs[0].scrollIntoView({ block: 'center', behavior: 'smooth' }); bs[0].focus({ preventScroll: true }); } return; }
    (won && ['won', 'closed'].indexOf(v) < 0 ? vdAsk(T('تغيير الحالة يلغي اختيار الشركة الفائزة. هل تتابع؟'), { ok: T('متابعة') }) : Promise.resolve(true)).then(function (ok) { if (!ok || cur !== r) return; var old = r.status; r.status = v; sync(); redraw();
      post({ action: 'rfq_upd', id: r.id, status: v }).then(function (j) { if (!j.ok) { r.status = old; toast(j.error || T('تعذّر الحفظ')); } else { if (j.results) r.results = j.results; r.status = j.status || v; toast(T('حُفظت الحالة')); } if (cur === r) { sync(); redraw(); } }); }); }
  function co(cid, o, full) { var r = cur, k = r.id + ':' + cid + ':', f = o.price != null ? 'price' : o.lead != null ? 'lead' : ''; o.action = 'rfq_co'; o.id = r.id; o.cid = cid;
    return post(o).then(function (j) { if (!j.ok) { toast(j.error || T('تعذّر الحفظ'), 3500); if (cur === r && f) ferr(cid, f, j.error || T('لم يُحفظ')); return; } if (f && kept[k + f] === o[f]) delete kept[k + f]; if (o.reply != null || o.award != null) forget(k + 'price'); r.results = j.results; r.status = j.status; if (cur !== r) return; sync(); if (full) redraw(); else { var s2 = body.querySelector('.rfqh-hero .rfqh-st'); if (s2) s2.outerHTML = pill(cur.status); ferr(cid, f, ''); } toast(T('حُفظ')); }); }
  function ferr(cid, f, m) { var x = body.querySelector('[data-cid="' + cid + '"] [data-f="' + f + '"]'); if (!x) return; var bx = x.closest('.rfqh-of-f'), e = bx.querySelector('.rfqh-ferr'); x.setAttribute('aria-invalid', m ? 'true' : 'false'); if (!m) { if (e) e.remove(); return; } if (!e) { e = document.createElement('small'); e.className = 'rfqh-err rfqh-ferr'; bx.appendChild(e); } e.textContent = m; }
  body.addEventListener('change', function (e) { if (e.target.hasAttribute && e.target.hasAttribute('data-qup')) { var qc = e.target.closest('[data-cid]'); if (qc && e.target.files[0]) qUpload(+qc.dataset.cid, e.target.files[0]); e.target.value = ''; } });
  body.addEventListener('input', function (e) { if (!cur || !e.target.closest) return; var k = fkey(e.target); if (k) kept[k] = e.target.value; if (e.target.id === 'rfqh-note') { var r = cur; clearTimeout(noteT); noteT = setTimeout(function () { noteSave(r); }, 700); } if (e.target.closest('.rfqh-qe')) qCalc(); });
  body.addEventListener('focusout', function (e) { if (cur && e.target.id === 'rfqh-note' && noteBad !== cur.id) noteSave(cur); });
  body.addEventListener('dragover', function (e) { var c = V.edit && cur && e.target.closest && e.target.closest('.rfqh-of[data-cid]:not(.off)'); if (!c) return; e.preventDefault(); c.classList.add('drop'); });
  body.addEventListener('dragleave', function (e) { var c = e.target.closest && e.target.closest('.rfqh-of.drop'); if (c && !c.contains(e.relatedTarget)) c.classList.remove('drop'); });
  body.addEventListener('drop', function (e) { var c = V.edit && cur && e.target.closest && e.target.closest('.rfqh-of[data-cid]:not(.off)'); if (!c) return; e.preventDefault(); c.classList.remove('drop'); if (e.dataTransfer.files[0]) qUpload(+c.dataset.cid, e.dataTransfer.files[0]); });
  body.addEventListener('change', function (e) { var f = e.target.dataset.f, of = e.target.closest('[data-cid]'); if (!f || !of || !cur) return; var o = {}; o[f] = e.target.value; if (f === 'price') o.cur = qCur(of); co(+of.dataset.cid, o, f === 'price' || f === 'cur'); });
  body.addEventListener('click', function (e) {
    var t = e.target.closest('[data-ddel],[data-rid],[data-rfqh-link],[data-fs],[data-rfqh-back],[data-rfqh-del],[data-rfqh-retry],[data-rfqh-more],[data-rfqh-again],[data-rfqh-csv],[data-rfqh-clear],[data-rfqh-new],[data-set],[data-rep],[data-award],[data-step],[data-qdel],[data-qed],[data-qsave],[data-qcancel],[data-qok],[data-qno],[data-rfqh-inbox],[data-note-again]'); if (!t || t.disabled) return;
    if (t.dataset.ddel) { var di = t.dataset.ddel; return vdAsk(T('هل تحذف هذه المسودة؟ يمكنك استعادتها من «المحذوفات».'), { ok: T('احذف'), danger: true }).then(function (ok) { if (!ok) return; post({ action: 'rfq_del', id: di }).then(function (j) { if (!j.ok) return toast(j.error || T('تعذّر الاتصال، أعد المحاولة.')); list = list.filter(function (x) { return String(x.id) !== String(di); }); load(); undo(j, T('حُذفت المسودة.')); }); }); }
    if (t.dataset.draft && window.vdRfqResume) { d.close(); return window.vdRfqResume(+t.dataset.rid); }
    if (t.dataset.rid) return open1(t.dataset.rid);
    if (t.hasAttribute('data-fs')) { fs = t.dataset.fs; body.querySelectorAll('[data-fs]').forEach(function (x) { x.classList.toggle('on', x === t); x.setAttribute('aria-pressed', String(x === t)); }); return find(); }
    if (t.hasAttribute('data-rfqh-more')) return more();
    if (t.hasAttribute('data-rfqh-again')) return find();
    if (t.hasAttribute('data-rfqh-link')) return vdCopy(location.origin + location.pathname + (/[?&]p=/.test(location.search) ? '?p=vendors' : '') + '#r=' + cur.id);
    if (t.hasAttribute('data-rfqh-back')) vdUrl('r', 0);
    if (t.hasAttribute('data-rfqh-back')) return stale ? load() : drawList();
    if (t.hasAttribute('data-rfqh-retry')) return load();
    if (t.hasAttribute('data-rfqh-csv')) return csv();
    if (t.hasAttribute('data-rfqh-clear')) { q = ''; fs = ''; return load(); }
    if (t.hasAttribute('data-rfqh-new')) { d.close(); var rb = document.getElementById('vd-rfq-btn'); if (rb) rb.click(); return; }
    if (t.dataset.set) return setStatus(t.dataset.set);
    if (t.dataset.step) { var i = list.findIndex(function (x) { return x.id === cur.id; }), n = i < 0 ? null : list[i + +t.dataset.step]; if (n) open1(n.id); return; }
    var of = t.closest('[data-cid]');
    if (t.dataset.qdel) { var qd = t.dataset.qdel; return vdAsk(T('هل تحذف ملف العرض هذا؟'), { ok: T('احذف'), danger: true }).then(function (ok) { if (!ok) return; post({ action: 'rfq_q_del', qid: qd }).then(function (j) { if (!j.ok) return toast(j.error || T('تعذّر الحفظ'), 3500); qApply(j); toast(T('حُذف الملف')); }); }); }
    if (t.hasAttribute('data-qed') && of) { edCid = edCid === +of.dataset.cid ? null : +of.dataset.cid; return redraw(); }
    if (t.hasAttribute('data-note-again')) return noteSave(cur);
    if (t.hasAttribute('data-qcancel')) { forget(cur.id + ':' + edCid + ':q:'); edCid = null; return redraw(); }
    if (t.hasAttribute('data-qno') && of) { var cq = +of.dataset.cid; delete guess[cq]; cur.quotes.forEach(function (x) { if (x.cid === cq) x.guess = null; }); post({ action: 'rfq_q_gclr', id: cur.id, cid: cq }); return redraw(); }
    if (t.hasAttribute('data-rfqh-inbox')) { t.disabled = true; toast(T('يُفحص البريد…')); return post({ action: 'rfq_inbox', id: cur.id }).then(function (j) { if (!j.ok) throw 0; cur.inbox = j.inbox; qApply(j); toast(j.inbox && j.inbox.err ? j.inbox.err : (j.added ? T('وصلت ردود جديدة') + ': ' + j.added : T('لا ردود جديدة في البريد'))); }).catch(function () { t.disabled = false; toast(T('تعذّر فحص البريد')); }); }
    if (t.hasAttribute('data-qok') && of) { var g0 = guess[+of.dataset.cid] || ((qOf(+of.dataset.cid).filter(function (x) { return x.guess; })[0] || {}).guess) || {}, o0 = {}; if (g0.total) { o0.total = g0.total; if (g0.cur) o0.cur = g0.cur; } if (g0.lead) o0.lead = g0.lead; if (g0.valid) o0.valid = g0.valid; return qSave(+of.dataset.cid, o0); }
    if (t.hasAttribute('data-qsave') && of) { var bx = of.querySelector('.rfqh-qe'), ln = []; var wr = null; bx.querySelectorAll('tr[data-i]').forEach(function (tr) { var pv = qNum(tr.querySelector('[data-qp]').value, qCur(of)), nv = tr.querySelector('[data-qn]').value.trim(); if (pv !== pv && !wr) wr = tr.querySelector('[data-qp]'); if (pv != null || nv) ln.push({ i: +tr.dataset.i, p: pv == null ? '' : String(pv), n: nv }); }); if (wr) { toast(T('سعر غير واضح. اكتبه مثل 1234.50'), 3500); wr.focus(); return; } t.disabled = true; return qSave(+of.dataset.cid, { items: JSON.stringify(ln), valid: bx.querySelector('[data-qvalid]').value.trim() }).then(function (ok) { if (!ok) t.disabled = false; }); }
    if (t.hasAttribute('data-rep') && of) { var rc = +of.dataset.cid, rp = t.dataset.rep, wn = cur.results.some(function (x) { return x.id === rc && x.award; }); return (wn && rp !== 'replied' ? vdAsk(T('هذه الشركة هي الفائزة. تغيير ردّها يلغي الترسية. هل تتابع؟'), { ok: T('متابعة') }) : Promise.resolve(true)).then(function (ok) { if (ok && cur) co(rc, { reply: rp }, true); }); }
    if (t.hasAttribute('data-award') && of) return co(+of.dataset.cid, { award: t.dataset.award }, true);
    if (t.hasAttribute('data-rfqh-del')) { if (!cur) return; var c0 = cur; vdAsk(T('هل تحذف هذا الطلب؟ يمكنك استعادته من «المحذوفات».'), { danger: true }).then(function (ok) { if (!ok) return; t.disabled = true;
      post({ action: 'rfq_del', id: c0.id }).then(function (j) { if (!j.ok) { t.disabled = false; toast(j.error || T('تعذّر الاتصال، أعد المحاولة.')); return; } list = list.filter(function (x) { return x.id !== c0.id; }); load(); undo(j, T('حُذف الطلب')); }); }); }
  });
  d.addEventListener('keydown', function (e) { if ((e.key === 'Enter' || e.key === ' ') && e.target.matches && e.target.matches('[data-qupb]')) { e.preventDefault(); e.target.click(); return; } if (!cur || /INPUT|TEXTAREA|SELECT/.test(e.target.tagName)) return; if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') { var st = (e.key === 'ArrowLeft') === RTL ? 1 : -1, nb = body.querySelector('[data-step="' + st + '"]'); if (nb) nb.click(); } });
  // Escape في تفاصيل طلب يعود إلى القائمة أولًا، والثاني يغلق النافذة
  d.addEventListener('cancel', function (e) { if (e.target !== d || !cur) return; e.preventDefault(); if (body.contains(document.activeElement)) document.activeElement.blur(); var bk = body.querySelector('[data-rfqh-back]'); if (bk) bk.click(); else drawList(); });
  function undo(j, m) { if (window.vdUndo && window.fxToast && j.trash) vdUndo(j.trash, m, function () { load(); }); else toast(m); }
  function show(id) { if (!d.open) d.showModal(); load(id ? function () { open1(id); } : null); }
  window.vdRfqShow = show; if (/^#r=\d+$/.test(location.hash)) { var hr = +location.hash.slice(3); setTimeout(function () { show(hr); }, 0); }
  d.addEventListener('close', function () { vdUrl('r', 0); });
  window.addEventListener('popstate', function () { if (!d.isConnected) return; var m = location.hash.match(/^#r=(\d+)$/); if (m) { if (!d.open) show(+m[1]); else if (!cur || cur.id !== +m[1]) open1(+m[1]); return; } if (!d.open) return; if (cur) { if (stale) load(); else drawList(); } else d.close(); });
  b.addEventListener('click', function () { show(); });
  /* من عمود «التسعير» في قائمة الشركات: يفتح السجل مصفّى باسم الشركة */
  document.addEventListener('click', function (e) { var x = e.target.closest('[data-rfqv]'); if (!x) return; e.preventDefault(); e.stopPropagation(); q = x.dataset.rfqv; fs = ''; show(); }, true);
  d.querySelectorAll('[data-rfqh-close]').forEach(function (x) { x.addEventListener('click', function () { d.close(); }); });
  document.addEventListener('click', function (e) { var t = e.target.closest('[data-rfqh-open]'); if (!t) return; var rq = document.getElementById('vd-rfq'); if (rq && rq.open) rq.close(); show(t.dataset.rfqhOpen); });
})();

/* Excel: تصدير الشركات وأشخاصها في ملف واحد، واستيراد الملف بعد معاينة كل تغيير قبل حفظه */
(function () {
  var V = window.VD || {}, X = V.X || {}, d = document.getElementById('vd-xl'), btn = document.getElementById('vd-xl-btn'); if (!d || !btn) return;
  var A = document.getElementById('xl-a'), B = document.getElementById('xl-b'), steps = document.getElementById('xl-steps'), drop = document.getElementById('xl-drop'), inp = document.getElementById('xl-file'),
    back = document.getElementById('xl-back'), go = document.getElementById('xl-go'), cancel = document.getElementById('xl-cancel');
  var file = null, data = null, busy = false, saved = false, st = { tab: 'c', op: '', q: '' };
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  function f1(s, a) { return String(s).replace('%s', a); }
  function step(n) { [].forEach.call(steps.children, function (li, i) { li.className = i < n ? 'ok' : (i === n ? 'on' : ''); }); d.classList.toggle('xl-s2', n > 0); }
  function err(m) { var o = A.querySelector('.rfq-err'); if (o) o.remove(); if (!m) return; var e = document.createElement('div'); e.className = 'rfq-err'; e.setAttribute('role', 'alert'); e.textContent = m; A.insertBefore(e, A.firstChild); A.scrollTop = 0; }
  function home(m) { busy = false; data = null; file = null; inp.value = ''; A.hidden = false; B.hidden = true; B.innerHTML = ''; back.hidden = true; go.hidden = true; cancel.hidden = false; step(0); err(m || ''); }
  function load(msg) { err(''); A.hidden = true; B.hidden = false; back.hidden = true; go.hidden = true; B.innerHTML = '<div class="rfq-load"><span class="rfq-spin"></span><b>' + esc(msg) + '</b><small dir="ltr">' + esc(file ? file.name : '') + '</small></div>'; }
  function send(action, extra) {
    var fd = new FormData(); fd.append('_csrf', V.csrf); fd.append('action', action); fd.append('file', file); Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k]); });
    return fetch(V.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': V.csrf } }).then(function (r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (e) { throw new Error(r.status === 413 ? f1(X.big, X.max) : ((V.L && V.L.err) || 'Error')); } }); });
  }
  function firstTab(j) { var s = j.sum; return (s.c.new + s.c.upd) ? 'c' : ((s.p.new + s.p.upd) ? 'p' : (s.l.new ? 'l' : (s.rej ? 'r' : 'c'))); }
  function pick(f) {
    if (!f || busy) return;
    if (!/\.xlsx$/i.test(f.name)) return err(X.only);
    if (f.size > X.max * 1048576) return err(f1(X.big, X.max));
    file = f; busy = true; step(1); load(X.reading);
    send('xl_preview').then(function (j) { busy = false; if (!j || !j.ok) return home((j && j.error) || (V.L && V.L.err)); data = j; st = { tab: firstTab(j), op: '', q: '' }; draw(''); }).catch(function (e) { home(e.message); });
  }
  function parts(a) { return a.filter(function (x) { return x[0] > 0; }).map(function (x) { return x[1] + ' ' + x[0]; }).join(' · '); }
  function kpi(k, n, lab, sub, click) { return '<' + (click && n ? 'button type="button" data-kpi="' + k + '"' : 'div') + ' class="xl-kpi is-' + k + (n ? '' : ' is-zero') + '"><b>' + n + '</b><span>' + esc(lab) + '</span>' + (sub ? '<small>' + esc(sub) + '</small>' : '') + '</' + (click && n ? 'button' : 'div') + '>'; }
  function draw(flash) {
    var j = data, s = j.sum, nw = s.c.new + s.p.new + s.l.new, up = s.c.upd + s.p.upd, same = s.c.same + s.p.same + s.l.same, h = '';
    if (flash) h += '<div class="rfq-err xl-flash" role="alert">' + esc(flash) + '</div>';
    h += '<div class="xl-kpis">' + kpi('new', nw, X.kNew, parts([[s.c.new, X.u.c], [s.p.new, X.u.p], [s.l.new, X.u.l]]), true) + kpi('upd', up, X.kUpd, parts([[s.c.upd, X.u.c], [s.p.upd, X.u.p]]), true) + kpi('same', same, X.kSame, '', false) + kpi('rej', s.rej, X.kRej, '', true) + '</div>';
    if (!j.total) h += '<div class="xl-empty">' + ic(s.rej ? 'alert' : 'check', 'w-7 h-7') + '<b>' + esc(s.rej ? X.noneRej : X.none) + '</b></div>';
    if (j.total || s.rej) {
      h += '<div class="xl-bar"><nav class="xl-tabs" role="tablist">' + ['c', 'p', 'l', 'r'].map(function (k) { var n = k === 'r' ? s.rej : (s[k].new + (s[k].upd || 0)); return '<button type="button" role="tab" id="xl-tb-' + k + '" aria-controls="xl-list" data-tab="' + k + '"' + (n ? '' : ' disabled') + '>' + esc(X.tabs[k]) + '<i>' + n + '</i></button>'; }).join('') + '</nav>'
        + '<label class="xl-q">' + ic('search', 'w-4 h-4') + '<input type="search" id="xl-q" placeholder="' + esc(X.q) + '" autocomplete="off"></label></div><div class="xl-list" id="xl-list" role="tabpanel"></div>';
    }
    h += '<p class="xl-keep">' + ic('lock', 'w-4 h-4') + '<span>' + esc(X.keep) + '</span></p>';
    B.innerHTML = h; A.hidden = true; B.hidden = false; back.hidden = false; cancel.hidden = false; go.hidden = !j.total; go.disabled = false; go.textContent = f1(X.go, j.total); list();
  }
  function val(v) { return v === '' || v == null ? '<em>' + esc(X.empty) + '</em>' : esc(v); }
  function changes(ch) {
    return '<dl class="xl-ch">' + ch.map(function (c) {
      if (c.add || c.del) return '<div><dt>' + esc(c.f) + '</dt><dd>' + (c.add || []).map(function (x) { return '<span class="xl-add"><bdi>' + esc(x) + '</bdi></span>'; }).join('') + (c.del || []).map(function (x) { return '<span class="xl-del"><bdi>' + esc(x) + '</bdi></span>'; }).join('') + '</dd></div>';
      return '<div><dt>' + esc(c.f) + '</dt><dd><del dir="auto">' + val(c.a) + '</del><span class="xl-ar" aria-hidden="true"></span><ins dir="auto">' + val(c.b) + '</ins></dd></div>';
    }).join('') + '</dl>';
  }
  function item(k, x) {
    if (k === 'r') return '<article class="xl-it is-rej"><header><span class="xl-bd">' + esc(x.sheet) + '</span><b dir="auto">' + esc(x.name || '—') + '</b><i>' + esc(f1(X.row, x.row)) + '</i></header><p class="xl-why">' + ic('alert', 'w-4 h-4') + '<span>' + esc(x.why) + '</span></p></article>';
    var h = '<article class="xl-it is-' + x.op + '"><header><span class="xl-bd">' + esc(x.op === 'new' ? X.bNew : X.bUpd) + '</span>';
    if (k === 'l') h += '<span class="xl-lk"><small>' + esc(X.vend) + '</small><b dir="auto">' + esc(x.name) + '</b></span><span class="xl-ar" aria-hidden="true"></span><span class="xl-lk"><small>' + esc(X.dist) + '</small><b dir="auto">' + esc(x.sub) + '</b></span>';
    else h += '<b dir="auto">' + esc(x.name) + '</b>' + (x.sub ? '<small dir="auto">' + esc(x.sub) + '</small>' : '');
    h += '<i>' + esc(f1(X.row, x.row)) + '</i></header>';
    if (x.facts && x.facts.length) h += '<p class="xl-facts">' + x.facts.map(function (f) { return '<span dir="auto">' + esc(f) + '</span>'; }).join('') + '</p>';
    if (x.ch && x.ch.length) h += changes(x.ch);
    if (x.note) h += '<p class="xl-nt">' + esc(x.note) + '</p>';
    return h + '</article>';
  }
  function text(k, x) { return (k === 'r' ? [x.sheet, x.name, x.why] : [x.name, x.sub, x.note || ''].concat(x.facts || []).concat((x.ch || []).map(function (c) { return [c.f, c.a || '', c.b || ''].concat(c.add || []).concat(c.del || []).join(' '); }))).join(' ').toLowerCase(); }
  function list() {
    var box = document.getElementById('xl-list'); if (!box) return;
    var j = data, k = st.tab, src = k === 'r' ? j.rej : (j.items[k] || []), q = st.q.trim().toLowerCase();
    var rows = src.filter(function (x) { return (k === 'r' || !st.op || x.op === st.op) && (!q || text(k, x).indexOf(q) >= 0); });
    [].forEach.call(B.querySelectorAll('[data-tab]'), function (b) { var on = b.dataset.tab === k; b.classList.toggle('on', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
    [].forEach.call(B.querySelectorAll('[data-kpi]'), function (b) { b.classList.toggle('on', (b.dataset.kpi === 'rej' && k === 'r') || (k !== 'r' && b.dataset.kpi === st.op)); });
    var h = k === 'r' && src.length ? '<p class="xl-hint">' + esc(X.rejHint + (j.total ? ' ' + X.rejRest : '')) + '</p>' : '';
    h += rows.map(function (x) { return item(k, x); }).join('');
    if (!rows.length) h += '<p class="xl-none">' + esc(q || st.op ? X.noHit : X.emptyTab) + '</p>';
    var more = k === 'r' ? j.rejMore : (j.more[k] || 0); if (more && !q && !st.op) h += '<p class="xl-more">' + esc(f1(X.more, more)) + '</p>';
    box.innerHTML = h; box.scrollTop = 0;
    var on = B.querySelector('.xl-tabs .on'); if (on && on.scrollIntoView) on.scrollIntoView({ block: 'nearest', inline: 'nearest' });
  }
  function save() {
    if (busy || !data || !data.total) return; busy = true; var keep = data; load(X.saving); cancel.hidden = true;
    send('xl_apply', { sig: keep.sig }).then(function (j) {
      busy = false; cancel.hidden = false;
      if (j && j.stale) { data = j; st = { tab: firstTab(j), op: '', q: '' }; return draw(X.stale); }
      if (!j || !j.ok) { data = keep; return draw((j && j.error) || (V.L && V.L.err)); }
      saved = true; step(3); var s = j.done, nw = parts([[s.c.new, X.u.c], [s.p.new, X.u.p], [s.l.new, X.u.l]]), up = parts([[s.c.upd, X.u.c], [s.p.upd, X.u.p]]);
      B.innerHTML = '<div class="xl-done"><span class="xl-ok">' + ic('check', 'w-8 h-8') + '</span><b>' + esc(X.done) + '</b><dl>' + (nw ? '<div><dt>' + esc(X.added) + '</dt><dd>' + esc(nw) + '</dd></div>' : '') + (up ? '<div><dt>' + esc(X.edited) + '</dt><dd>' + esc(up) + '</dd></div>' : '') + '</dl><p>' + esc(X.doneSub) + '</p></div>';
      back.hidden = true; go.hidden = false; go.disabled = false; go.textContent = X.reload; go.dataset.reload = '1';
    }).catch(function (e) { busy = false; cancel.hidden = false; data = keep; draw(e.message); });
  }
  btn.addEventListener('click', function () { if (!saved) home(''); d.showModal(); });
  d.querySelectorAll('[data-xl-close]').forEach(function (x) { x.addEventListener('click', function () { if (!busy) d.close(); }); });
  d.addEventListener('cancel', function (e) { if (busy) e.preventDefault(); });
  d.addEventListener('close', function () { if (saved) location.reload(); });
  inp.addEventListener('change', function () { pick(inp.files[0]); });
  drop.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); inp.click(); } });
  ['dragenter', 'dragover'].forEach(function (ev) { A.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('on'); }); });
  ['dragleave', 'drop'].forEach(function (ev) { A.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('on'); }); });
  A.addEventListener('drop', function (e) { var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]; if (f) pick(f); });
  back.addEventListener('click', function () { if (!busy) home(''); });
  go.addEventListener('click', function () { if (go.dataset.reload) return location.reload(); save(); });
  B.addEventListener('click', function (e) {
    var t = e.target.closest('[data-tab]'); if (t && !t.disabled) { st.tab = t.dataset.tab; st.op = ''; return list(); }
    var k = e.target.closest('[data-kpi]'); if (!k) return; var v = k.dataset.kpi;
    if (v === 'rej') { st.tab = 'r'; st.op = ''; return list(); }
    if (st.tab === 'r' || !(data.items[st.tab] || []).some(function (x) { return x.op === v; })) { var s = data.sum; st.tab = ['c', 'p', 'l'].filter(function (kk) { return (s[kk][v] || 0) > 0; })[0] || st.tab; st.op = v; }
    else st.op = st.op === v ? '' : v;
    list();
  });
  B.addEventListener('input', function (e) { if (e.target.id === 'xl-q') { st.q = e.target.value; list(); } });
})();
