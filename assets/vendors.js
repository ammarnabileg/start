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
    if (st) { a.q = st.q; a.st = st.stat; a.so = st.sort; a.d = st.dir; a.re = fRe; a.co = fCo; if (svcF.length) a.svc = JSON.stringify(svcF); var x = window.vdFx ? vdFx() : {}; Object.keys(x).forEach(function (k) { a[k] = x[k]; }); } Object.keys(a).forEach(function (k) { if (a[k]) u.searchParams.set(k, a[k]); }); return u; }
  function getJ(u) { return fetch(u, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) { return JSON.parse(t.slice(t.indexOf('{'))); }); }
  var list = window.MKList ? MKList(root, { pageSize: remote ? 0 : 25, remote: remote ? function (st, page, ids) { var u = lsUrl('rows', st, page); if (ids) u.searchParams.set('ids', ids.join(',')); return getJ(u); } : null, onRows: function (nr, app) { if (window.vdRows) vdRows(nr, app); }, onSwap: function (a, b) { ['g', 'gl', 'gn'].forEach(function (k) { if (a.dataset[k] !== undefined) b.dataset[k] = a.dataset[k]; }); if (window.vdRows) vdRows([], true); }, onOpen: function (r) { if (window.vdPeek) vdPeek(+r.dataset.id); else open(+r.dataset.id); }, extra: function (r) { var d = r.dataset; if (fRe === 'em' && d.em !== '1') return false; if (fRe === 'ph' && d.ph !== '1') return false; if (fRe === 'no' && (d.em === '1' || d.ph === '1')) return false; if (fCo && d.co !== fCo) return false; return !svcF.length || svcF.some(function (x) { return (d.svc || '').indexOf('|' + x + '|') >= 0; }); } }) : null;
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
  function setView(v) { root.classList.toggle('vd-cards', v === 'cards'); root.classList.toggle('vu-onboard', v === 'board'); if (window.vdBoard) vdBoard(v === 'board'); vw.querySelectorAll('[data-view]').forEach(function (b) { b.classList.toggle('on', b.dataset.view === v); b.setAttribute('aria-pressed', String(b.dataset.view === v)); }); try { localStorage.setItem('vd-view', v); } catch (e) {} }
  if (vw) { vw.addEventListener('click', function (e) { var b = e.target.closest('[data-view]'); if (b) setView(b.dataset.view); }); try { var v0 = localStorage.getItem('vd-view'); if (v0 === 'cards' || v0 === 'board') setView(v0); } catch (e) {} }

  // اختيار الخدمات داخل النافذة: قائمة منسدلة متعددة الاختيار مع بحث
  var pkBox = document.getElementById('vd-pk-box'), pkPop = document.getElementById('vd-pk-pop'), pkList = document.getElementById('vd-pk-list'), pkQ = document.getElementById('vd-svc-new'), pkAdd = document.getElementById('vd-svc-add');
  function allSvc() { var a = V.kb.slice(); svcSel.forEach(function (s) { if (a.indexOf(s) < 0) a.push(s); }); return a; }
  function drawPick() {
    pick.innerHTML = svcSel.map(function (s) { return '<i>' + esc(s) + '<button type="button" data-x="' + esc(s) + '" aria-label="' + esc((L.rmSvc || '%s').replace('%s', s)) + '">×</button></i>'; }).join('');
    pkBox.classList.toggle('has', svcSel.length > 0); drawSec();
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
  function drawStars(n) { f.rating.value = n; }

  // القطاعات أعلى النافذة: من خدمات الشركة، أو خدمات من يوزّع لهم، بحسب نطاق كل خدمة في قاعدة المعرفة
  var secB = document.createElement('div'), secOf = [], secOn = 0; secB.id = 'vd-sec'; secB.className = 'vd-secs'; secB.hidden = true;
  function drawSec() { var m = {}, o = []; svcSel.concat(secOf).forEach(function (s) { (V.kbS[String(s).toLowerCase()] || []).forEach(function (c) { if (!m[c]) { m[c] = []; o.push(c); } if (m[c].indexOf(s) < 0) m[c].push(s); }); });
    var ask = !o.length && !svcSel.length && !secOf.length && V.edit && Object.keys(V.kbS).length; secB.hidden = !secOn || !(o.length || ask);
    secB.innerHTML = o.length ? '<span class="vd-secs-l">' + esc(V.B.sec) + '</span>' + o.map(function (c) { return '<span class="vd-secs-i" title="' + esc(m[c].join(L.sep || '، ')) + '"><bdi>' + esc(c) + '</bdi></span>'; }).join('') : (ask ? '<button type="button" class="link">' + esc(V.B.secAdd) + '</button>' : ''); }
  secB.addEventListener('click', function (e) { if (!e.target.closest('button')) return; tab('info'); pkBox.scrollIntoView({ block: 'center' }); pkQ.focus({ preventScroll: true }); });
  (function () { var kp = document.getElementById('vd-kp'), hb = document.createElement('div'); hb.className = 'vd-hrow'; dlg.querySelector('.mk-dlg-head').appendChild(hb); hb.appendChild(secB); hb.appendChild(kp); kp.classList.add('in-head');
    var hd = dlg.querySelector('.mk-dlg-head'); if (window.ResizeObserver) new ResizeObserver(function () { dlg.style.setProperty('--vdh', hd.offsetHeight + 'px'); }).observe(hd); })();
  // الشعار فوق الحرف الأول، ويبقى الحرف إن لم يوجد شعار
  // سجل النشاط: يُجلب عند فتحه فقط
  window.vdActs = function (box, t, id) { box.innerHTML = '<div class="h-10 mk-sk"></div>'; fetch(V.url + (V.url.indexOf('?') < 0 ? '?' : '&') + 'ajax=act&t=' + t + '&id=' + id, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw 0; if (!box.isConnected) return;
      box.innerHTML = j.items.length ? '<ul class="vd-act-l">' + j.items.map(function (x) { var w = new Date(x.at.replace(' ', 'T') + 'Z'); return '<li><b dir="auto">' + esc(x.t) + '</b><small>' + (x.who ? '<bdi>' + esc(x.who) + '</bdi> · ' : '') + esc(isNaN(w) ? x.at : w.toLocaleString(document.documentElement.lang || 'ar', { dateStyle: 'medium', timeStyle: 'short' })) + '</small></li>'; }).join('') + '</ul>' : '<p class="vd-act-e">' + esc(L.actNo) + '</p>'; }).catch(function () { box.innerHTML = '<p class="vd-act-e" role="alert">' + esc(L.actErr) + '</p>'; }); };
  var act = document.getElementById('vd-act'); act.addEventListener('toggle', function () { if (act.open && cur) vdActs(document.getElementById('vd-act-l'), 'v', cur); });
  function lgo(d) { return d && d.id && d.domain ? '<img class="co-lg" src="' + esc(V.url + '&ajax=logo&id=' + d.id) + '" alt="" loading="lazy" onload="this.parentNode.classList.add(\'has-lg\')" onerror="this.remove()">' : ''; }
  function head(v) { if (act.dataset.id !== String((v && v.id) || '')) { act.open = false; act.dataset.id = (v && v.id) || ''; } act.hidden = !(v && v.id); var av = document.getElementById('vd-av'), n = (v && v.name) || L.new;
    av.classList.remove('has-lg'); av.innerHTML = esc(n.slice(0, 1).toUpperCase()) + lgo(v);
    document.getElementById('vd-t').textContent = n; document.getElementById('vd-sub').innerHTML = v ? [v.domain ? '<a class="vd-dom" href="https://' + esc(v.domain) + '" target="_blank" rel="noopener" dir="ltr" title="' + esc(L.site) + '">' + esc(v.domain) + '</a>' : '', esc([v.city, v.cn || v.country].filter(Boolean).join(L.sep || '، '))].filter(Boolean).join(' · ') : ''; }
  // الأشخاص: بطاقة لكل شخص بأزرار واتساب وإيميل واتصال، ونموذج إضافة (يكفي الإيميل أو الرقم)
  var PCOL = ['#16a34a', '#2563eb', '#9333ea', '#ea580c', '#0891b2', '#db2777', '#4f46e5', '#ca8a04'];
  function pcol(t) { var h = 0; t = String(t || ''); for (var i = 0; i < t.length; i++) h = (h * 31 + t.charCodeAt(i)) >>> 0; return PCOL[h % PCOL.length]; }
  function pini(n) { var p = String(n || '?').trim().split(/\s+/); return ((p[0] || '?').charAt(0) + (p.length > 1 ? p[p.length - 1].charAt(0) : '')).toUpperCase(); }
  var delOk = {}; // من يحق له حذف أشخاص كل شركة: من أضافها أو من يدير العملاء
  function pcard(c, vid) { var w = c.wa || '', named = c.name && c.name !== '-', nm = named ? c.name : (c.email || c.phone), li = c.linkedin ? (/^https?:/.test(c.linkedin) ? c.linkedin : 'https://' + c.linkedin) : '';
    var row = function (icn, val, href, cls) { return '<span class="vd-p2-r"><a class="' + (cls || '') + '" href="' + esc(href) + '"' + (/^https/.test(href) ? ' target="_blank" rel="noopener"' : '') + '>' + ic(icn, 'w-3.5 h-3.5') + '<span dir="ltr">' + esc(val) + '</span></a><button type="button" data-cp="' + esc(val) + '" title="' + esc(L.copy) + '" aria-label="' + esc(L.copy + ' ' + val) + '">' + ic('copy', 'w-3.5 h-3.5') + '</button></span>'; };
    return '<div class="vd-p vd-p2" data-c="' + esc(JSON.stringify(c)) + '" data-vid="' + vid + '" data-q="' + esc([c.name, c.title, c.email, c.phone].join(' ').toLowerCase()) + '">' +
      '<span class="vd-p2-av" style="background:' + pcol(nm) + '">' + esc(pini(nm)) + '</span>' +
      '<div class="vd-p2-b"><div class="vd-p2-h"><b' + (named ? '' : ' class="vd-noname"') + '>' + esc(nm) + '</b>' + (li ? '<a class="vd-p2-li" href="' + esc(li) + '" target="_blank" rel="noopener" title="LinkedIn">in</a>' : '') + (+c.is_main ? '<i class="vf-mt">' + esc(V.FL.main) + '</i>' : '') + '</div>' + (c.title ? '<small>' + esc(c.title) + '</small>' : '') +
      '<div class="vd-p2-c">' + (c.email ? row('mail', c.email, 'mailto:' + c.email) : '') + (c.phone ? row('phone', c.phone, 'tel:' + c.phone) : '') + (!c.email && !c.phone ? '<span class="vd-p2-miss">' + esc(L.noCt) + '</span>' : '') + '</div></div>' +
      '<div class="vd-p2-act">' + (w ? '<a class="wa" href="https://wa.me/' + w + '" target="_blank" rel="noopener" title="WhatsApp">' + ic('chat', 'w-4 h-4') + '</a>' : '') + (V.edit ? '<button type="button" class="vf-main" data-main aria-pressed="' + !!+c.is_main + '" aria-label="' + esc(V.FL.mkMain.replace('%s', nm)) + '" title="' + esc(V.FL.main) + '">★</button>' : '') + (c.email ? '<a href="mailto:' + esc(c.email) + '" title="' + esc(L.pEmail) + '">' + ic('mail', 'w-4 h-4') + '</a>' : '') +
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
  function tab(t) { var pn = t === 'of' ? 'dist' : t; if ((t === 'dist' || t === 'of') && typeof lastJ !== 'undefined' && lastJ && dMode !== t) { dMode = t; lq.value = ''; lr.hidden = true; draw(lastJ); } tabs.querySelectorAll('[data-tab]').forEach(function (b) { b.classList.toggle('on', b.dataset.tab === t); b.setAttribute('aria-selected', String(b.dataset.tab === t)); b.tabIndex = b.dataset.tab === t ? 0 : -1; }); dlg.querySelectorAll('[data-pane]').forEach(function (p) { p.classList.toggle('hidden', p.dataset.pane !== pn); if (p.dataset.pane === pn) p.setAttribute('aria-labelledby', 'vd-tb-' + t); }); dlg.dataset.at = t; if (window.vdStrip) window.vdStrip.see(tabs.querySelector('.on')); }
  tabs.addEventListener('keydown', function (e) { var k = e.key, rtl = document.documentElement.dir === 'rtl'; if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].indexOf(k) < 0) return; var l = [].slice.call(tabs.querySelectorAll('[data-tab]')).filter(function (b) { return !b.disabled && b.offsetParent; }), i = l.indexOf(document.activeElement); if (i < 0) return; e.preventDefault();
    var n = k === 'Home' ? 0 : k === 'End' ? l.length - 1 : (i + ((k === 'ArrowLeft') === rtl ? 1 : -1) + l.length) % l.length; l[n].click(); l[n].focus(); });
  /* شريط التبويبات يُسحب بالفأرة، وتظهر أسهم حين يبقى منه ما لا يُرى */
  window.vdStrip = (function (el) { var rtl = document.documentElement.dir === 'rtl', x0 = null, l0 = 0, moved = false, mk = function (d) { var b = document.createElement('span'); b.className = 'vd-ar ' + d; b.setAttribute('aria-hidden', 'true'); b.innerHTML = ic('chevron-right', 'w-4 h-4'); b.hidden = true; b.onclick = function () { el.scrollBy({ left: (d === 'nx' ? 1 : -1) * (rtl ? -1 : 1) * el.clientWidth * 0.7, behavior: 'smooth' }); }; return b; }, a = mk('pv'), z = mk('nx');
    el.prepend(a); el.append(z);
    function upd() { var m = el.scrollWidth - el.clientWidth, p = Math.abs(el.scrollLeft); a.hidden = m < 4 || p < 4; z.hidden = m < 4 || p > m - 4; el.classList.toggle('drag', m >= 4); }
    el.addEventListener('scroll', upd, { passive: true }); if (window.ResizeObserver) { var ro = new ResizeObserver(upd); ro.observe(el); el.querySelectorAll('[data-tab]').forEach(function (b) { ro.observe(b); }); }
    el.addEventListener('pointerdown', function (e) { moved = false; if (e.pointerType !== 'mouse' || e.button || e.target.closest('.vd-ar')) return; x0 = e.clientX; l0 = el.scrollLeft; });
    window.addEventListener('pointermove', function (e) { if (x0 === null) return; var d = e.clientX - x0; if (!moved && Math.abs(d) < 6) return; moved = true; el.classList.add('dragging'); el.scrollLeft = l0 - d; });
    ['pointerup', 'pointercancel', 'blur'].forEach(function (k) { window.addEventListener(k, function () { x0 = null; el.classList.remove('dragging'); }); });
    el.addEventListener('dragstart', function (e) { e.preventDefault(); }); el.addEventListener('click', function (e) { if (moved) { moved = false; e.stopPropagation(); e.preventDefault(); } }, true);
    return { upd: upd, see: function (b) { if (!b || !b.offsetParent) return upd(); var r = b.getBoundingClientRect(), c = el.getBoundingClientRect(), g = 56, d = r.left < c.left + g ? r.left - c.left - g : r.right > c.right - g ? r.right - c.right + g : 0; if (d) el.scrollBy({ left: d, behavior: 'smooth' }); upd(); } }; })(tabs);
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
  function draw(j) { if (window.vdRateIn && j.v) window.vdRateIn(document.getElementById('vd-rt'), +j.v.id, j.v.scores); var kp = typed(); draw0(j); retype(kp); if (window.vdOver) vdOver(j); }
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
        return '<div class="vd-vc"><div class="vd-vc-h"><span class="mk-av !w-11 !h-11">' + esc(String(d.name || '?').slice(0, 1).toUpperCase()) + lgo(d) + '</span><span class="min-w-0 flex-1"><b>' + esc(d.name) + (d.status ? ' <i class="vd-st vd-st-' + d.status + '">' + esc((L.st || {})[d.status] || d.status) + '</i>' : '') + (+d.rating ? ' <i class="vd-stars">' + '<span class="st5" data-r="' + (+d.rating) + '"></span></i>' : '') + '</b><small dir="ltr">' + esc([d.domain, [d.city, d.cn || d.country].filter(Boolean).join(L.sep || '، ')].filter(Boolean).join(' · ')) + '</small></span>' +
          (V.edit ? '<span class="vd-pa"><button type="button" data-open="' + d.id + '" title="' + esc(L.edit) + '">' + ic('pencil', 'w-4 h-4') + '</button><button type="button" class="vd-unl" data-du="' + d.id + '" title="' + esc(L.unlinkT) + '">' + ic('x', 'w-4 h-4') + '<span>' + esc(L.unlink) + '</span></button></span>' : '') + '</div>' +
          (sv.length ? '<div class="vd-vc-s">' + sv.slice(0, 6).map(function (x) { return '<i>' + esc(x) + '</i>'; }).join('') + (sv.length > 6 ? '<i class="more">+' + (sv.length - 6) + '</i>' : '') + '</div>' : '') +
          '<div class="vd-vc-f"><span class="vd-vc-n">' + ic('users', 'w-3.5 h-3.5') + esc(vdN(d.ppl, 'ppl')) + '</span><span class="vd-pbtn">' + (vw ? '<a class="wa" href="https://wa.me/' + vw + '" target="_blank" rel="noopener">' + ic('chat', 'w-4 h-4') + 'WhatsApp</a>' : '') + (d.email ? '<a class="em" href="mailto:' + esc(d.email) + '">' + ic('mail', 'w-4 h-4') + esc(d.email) + '</a>' : '') + '</span></div></div>'; }
      return '<div class="vd-d" data-d="' + esc(JSON.stringify({ id: d.id, name: d.name, domain: d.domain, email: d.email, phone: d.phone, country: d.country, city: d.city, status: d.status, rating: d.rating, notes: d.notes, np: (d.contacts || []).length, nv: d.nv, rev: d.rev })) + '"><div class="vd-d-h"><span class="mk-av !w-10 !h-10">' + esc(String(d.name || '?').slice(0, 1).toUpperCase()) + lgo(d) + '</span><span class="min-w-0 flex-1"><b>' + esc(d.name) + (+d.nv > 1 ? ' <i class="vd-sh">' + esc(L.shared.replace('%s', vdN(d.nv, 'vend'))) + '</i>' : '') + (d.status ? ' <i class="vd-st vd-st-' + d.status + '">' + esc((L.st || {})[d.status] || d.status) + '</i>' : '') + (+d.rating ? ' <i class="vd-stars">' + '<span class="st5" data-r="' + (+d.rating) + '"></span></i>' : '') + '</b>' + (d.notes ? '<span class="vd-dn" dir="auto">' + esc(d.notes) + '</span>' : '') + '<small dir="ltr">' + esc([d.domain, [d.city, d.cn || d.country].filter(Boolean).join(L.sep || '، ')].filter(Boolean).join(' · ')) + '</small>' +
        '<span class="vd-pbtn">' + (w ? '<a class="wa" href="https://wa.me/' + w + '" target="_blank" rel="noopener">' + ic('chat', 'w-4 h-4') + 'WhatsApp</a>' : '') + (d.email ? '<a class="em" href="mailto:' + esc(d.email) + '">' + ic('mail', 'w-4 h-4') + esc(d.email) + '</a>' : '') + '</span></span>' +
        (V.edit ? '<span class="vd-pa"><button type="button" data-de title="' + esc(L.edit) + '">' + ic('pencil', 'w-4 h-4') + '</button><button type="button" class="vd-unl" data-du="' + d.id + '" title="' + esc(L.unlinkT) + '">' + ic('x', 'w-4 h-4') + '<span>' + esc(L.unlink) + '</span></button></span>' : '') + '</div>' +
        '<div class="vd-d-p"><p class="vd-d-l">' + esc(L.people) + ' (' + (d.contacts || []).length + ')</p>' + plist(d.contacts || [], d.id) + '</div></div>'; }).join('') : '<p class="text-sm text-ink-500">' + esc(isD ? L.noVend : L.noDist) + '</p>'; }
  function svcs(x) { try { var a = JSON.parse(x || '[]'); if (typeof a === 'string') a = JSON.parse(a); return (Array.isArray(a) ? a : []).filter(function (t) { return typeof t === 'string' && t.trim() && t !== '[]'; }); } catch (e) { return []; } }
  function drawKp(j) { var k = document.getElementById('vd-kp'), v = j.v || {}, d = isD, both = (+v.is_vendor || (j.dist || []).length) && (+v.is_dist || (j.of || []).length), w = v.wa || '', n = d ? (j.of || []).length : (j.dist || []).length, pp = (j.contacts || []).length;
    var via = document.getElementById('vd-via'), u = {}; (j.of || []).forEach(function (o) { svcs(o.services).forEach(function (x) { (u[x] = u[x] || []).push(o.name); }); }); var ks = Object.keys(u); secOf = ks; secOn = 1; drawSec();
    via.hidden = !(j.of || []).length; via.innerHTML = '<p class="vd-via-h">' + ic('share', 'w-3.5 h-3.5') + esc(L.via) + ' <b>' + ks.length + '</b></p>' + (ks.length ? '<div class="vd-via-l">' + ks.map(function (x) { return '<span class="vd-via-i"><b>' + esc(x) + '</b><small>' + esc(u[x].join(L.sep || '، ')) + '</small></span>'; }).join('') + '</div>' : '<p class="vd-via-0">' + esc(L.viaNone) + '</p>');
    k.innerHTML = (+v.is_vendor ? '<span class="vd-kp-role v">' + ic('building', 'w-3.5 h-3.5') + esc(L.kpV) + '</span>' : '') + (+v.is_dist ? '<span class="vd-kp-role d">' + ic('share', 'w-3.5 h-3.5') + esc(L.kpD) + '</span>' : '') + (v.status ? '<span class="vd-st vd-st-' + v.status + '">' + esc((L.st || {})[v.status] || v.status) + '</span>' : '') + (+v.rating ? '<span class="vd-stars">' + '<i class="st5" data-r="' + (+v.rating) + '"></i></span>' : '') +
      '<button type="button" class="vd-kp-c" data-kt="dist">' + esc(vdN((j.dist || []).length, 'dist')) + '</button>' + ((j.of || []).length ? '<button type="button" class="vd-kp-c" data-kt="of">' + esc(vdN((j.of || []).length, 'vend')) + '</button>' : '') + '<button type="button" class="vd-kp-c" data-kt="ppl">' + esc(vdN(pp, 'ppl')) + '</button><span class="ms-auto"></span>' +
      (window.vdActsBar ? vdActsBar(j) : '');
    var del = document.getElementById('vd-del'); if (del) { del.dataset.t = del.dataset.t || del.textContent; del.textContent = d ? L.delD : del.dataset.t; }
    var mt = document.getElementById('vd-meta'); if (mt) { mt.textContent = v.made ? L.addedOn.replace('%s', v.made) : ''; }
    k.hidden = false; }
  document.getElementById('vd-kp').addEventListener('click', function (e) { var b = e.target.closest('[data-kt]'); if (b) tab(b.dataset.kt); });
  var seq = 0; // رد متأخر لشركة سابقة لا يُعرض فوق الشركة المفتوحة
  function refresh() { var id = cur, s = ++seq; return post({ action: 'get', id: id }).then(function (j) { if (s !== seq || id !== cur) return; if (j.ok) draw(j); else toast(j.error || L.err, 'error'); }); }
  function reset() { var rt0 = document.getElementById('vd-rt'); if (rt0) rt0.hidden = true; f.reset(); f.id.value = ''; svcSel = []; secOf = []; secOn = 0; drawPick(); drawStars(0); blank(document.getElementById('vd-df')); dlg.querySelectorAll('.vd-pform').forEach(blank); document.getElementById('vd-dadd').open = false; tab('info'); }
  function lockTabs(on) { tabs.querySelectorAll('[data-tab=over],[data-tab=ppl],[data-tab=dist],[data-tab=of],[data-tab=rfq]').forEach(function (b) { b.disabled = on; }); }
  // تغييرات غير محفوظة + Ctrl+S
  var dirtyEl = document.getElementById('vd-dirty');
  function mark(e) { if (!e || e.target !== pkQ) dirtyEl.hidden = false; }
  f.addEventListener('input', mark); f.addEventListener('change', mark);
  /* نموذجا الشخص والموزّع: ما كُتب فيهما ولم يُحفظ يُسأل عنه قبل الإغلاق، ويبقى عند تحديث بقية النافذة */
  var SKIP = /^(id|status)$/;
  function sig(fm) { return [].filter.call(fm.elements, function (x) { return x.name && !SKIP.test(x.name) && (x.type !== 'radio' || x.checked); }).map(function (x) { return x.name + '=' + x.value.trim(); }).filter(function (x) { return !/=$/.test(x); }).join('\n'); }
  function forms() { return [].filter.call(dlg.querySelectorAll('.vd-pform,#vd-df'), function (fm) { return sig(fm) !== (fm._s || ''); }); }
  function dirty() { return !dirtyEl.hidden || vbDirty() || forms().length > 0; }
  function typed() { return forms().map(function (fm) { return { df: fm.id && fm.getAttribute('id') === 'vd-df', at: cur, vid: fm.dataset.vid, s: fm._s, v: [].map.call(fm.elements, function (x) { return [x.name, x.value, x.checked]; }) }; }); }
  // نبذة الشركة من موقعها: تُقرأ بعد ثبات النافذة على الشركة، فلا يُقرأ موقع لكل ضغطة «التالي»
  var vb = document.getElementById('vd-brief'), vbB = document.getElementById('vb-b'), vbRe = document.getElementById('vb-re'), B = V.B, vbT = 0, vbN = 0, vbOwn = null, vbJ = null, vbE = null, vbW = 0;
  function vbLink(u, h, c) { return /^https?:\/\//i.test(u || '') ? '<a href="' + esc(u) + '" target="_blank" rel="noopener noreferrer"' + (c ? ' class="' + c + '"' : '') + '>' + h + '</a>' : h; }
  /* نبذة كتبتها الشركة تظهر مكان نبذة الموقع، ومعها كاتبها ومصادرها */
  function vbTx(t) { return '<p class="vb-x" id="vb-x" dir="auto">' + esc(t) + '</p><button type="button" class="link vb-mr" data-vb-more aria-expanded="false" aria-controls="vb-x" hidden>' + esc(B.more) + '</button>'; }
  function vbFit() { var x = document.getElementById('vb-x'); if (x) requestAnimationFrame(function () { x.nextElementSibling.hidden = x.scrollHeight <= x.clientHeight + 2 && !vb.classList.contains('on'); }); }
  function vbSrc(l) { return l && l.length ? '<p class="vd-lbl">' + esc(B.srcs) + '</p><div class="vb-ps">' + l.map(function (s) { var h = s.u.replace(/^https?:\/\/(www\.)?/i, '').split('/')[0]; return vbLink(s.u, '<b>' + esc(h) + '</b><bdi>' + esc(s.t) + '</bdi>', 'vb-p wsr'); }).join('') + '</div>' : ''; }
  function vbOwnH() { var o = vbOwn; return vbTx(o.t) + vbSrc(o.src) + '<p class="vb-s">' + esc((o.ai ? B.byA : B.byM).replace('%1$s', function () { return '\u2068' + (o.by || '-') + '\u2069'; }).replace('%2$s', '\u2068' + vbDay(o.at) + '\u2069')) + (V.edit ? ' <button type="button" class="link" data-vb-rst>' + esc(B.rst) + '</button>' : '') + '</p>'; }
  function vbTa() { return vbB.querySelector('textarea'); }
  function vbDirty() { var t = vbTa(); return !!(vbE && t && (vbE.ai || t.value.trim() !== vbE.was)); }
  function vbOpen(t, ai) { vbE = { id: cur, was: t.trim(), ai: ai || null, old: (vbOwn || {}).at || 0 }; vb.removeAttribute('aria-busy'); vb.classList.add('ed'); vbB.innerHTML = (ai ? '<p class="vb-ok">' + ic('check', 'w-4 h-4') + '<span>' + esc(B.chk) + '</span>' + (ai.cost ? '<small>' + esc(B.cost.replace('%s', ai.cost)) + '</small>' : '') + '</p>' : '') + '<textarea rows="4" maxlength="4000" dir="auto" aria-label="' + esc(B.ta) + '" placeholder="' + esc(B.ph) + '"></textarea>' + (ai ? vbSrc(ai.src) : '') + '<div class="vb-a"><button type="button" class="btn-primary" data-vb-sv>' + esc(B.save) + '</button><button type="button" class="btn-ghost" data-vb-x>' + esc(B.cancel) + '</button></div>';
    var a = vbTa(); a.value = t; a.style.height = Math.min(320, Math.max(130, a.scrollHeight + 6)) + 'px'; a.focus({ preventScroll: true }); }
  function vbPaint() { vbE = null; vb.classList.remove('ed'); clearInterval(vbW); if (!vbJ) return vbLoad(); vbTake(vbJ); }
  function vbSave(force) { var e = vbE, a = vbTa(), b = vbB.querySelector('[data-vb-sv]'); if (!e || !a || b.disabled) return Promise.resolve(); b.disabled = true;
    return post({ action: 'brief_save', id: e.id, t: a.value, ai: e.ai ? 1 : 0, src: JSON.stringify(e.ai ? e.ai.src : []), old: e.old, force: force ? 1 : '' }).then(function (j) { if (e.id !== cur || vbE !== e) return; b.disabled = false;
      if (j.clash) return vdAsk(j.error + '\n\n' + ((j.own || {}).t || ''), { ok: B.ow }).then(function (ok) { if (ok && vbE === e) vbSave(1); });
      if (!j.ok) return toast(j.error || L.err, 'error'); vbOwn = j.own; toast(B.saved); vbPaint(); }).catch(function () { b.disabled = false; toast(L.err, 'error'); }); }
  function vbAi() { var id = cur, k = 0, go = function () { clearTimeout(vbT); vbN++; vbE = { id: id, busy: 1 }; vb.classList.add('ed'); vb.setAttribute('aria-busy', 'true'); vbB.innerHTML = '<div class="vb-sr"><i></i><b role="status">' + esc(B.w[0]) + '</b></div><div class="h-3 mk-sk"></div><div class="h-3 mk-sk"></div><div class="h-3 mk-sk w-2/3"></div>';
      var me = vbE; clearInterval(vbW); vbW = setInterval(function () { var s = vbB.querySelector('.vb-sr b'); if (s && k < 2) s.textContent = B.w[++k]; }, 9000);
      post({ action: 'brief_ai', id: id }).then(function (j) { if (vbE !== me || id !== cur) return; clearInterval(vbW); if (!j.ok) { toast(j.error || L.err, 'error'); return vbPaint(); } vbOpen(j.t, { src: j.src || [], cost: j.cost }); }).catch(function () { if (vbE !== me) return; toast(L.err, 'error'); vbPaint(); }); };
    if (vbE && vbE.busy) return; if (vbDirty()) vdAsk(B.leave, { ok: L.leave }).then(function (ok) { if (ok) go(); }); else go(); }
  if (document.getElementById('vb-ed')) document.getElementById('vb-ed').onclick = function () { if (vbE) { if (vbTa()) vbTa().focus(); return; } var d = (vbJ || {}).d || {}; vbOpen(vbOwn ? vbOwn.t : [d.desc, d.about].filter(Boolean).join('\n')); };
  if (document.getElementById('vb-ai')) document.getElementById('vb-ai').onclick = vbAi;
  vb.addEventListener('input', function (e) { e.stopPropagation(); }); vb.addEventListener('change', function (e) { e.stopPropagation(); }); f.addEventListener('submit', function () { if (vbDirty()) vbSave(); });
  function vbTake(j) { vbJ = j; if (vbE) return; vbRe.hidden = !!(j.none || j.busy); if (j.d) return vbDraw(j); if (vbOwn) { vbB.innerHTML = vbOwnH(); return vbFit(); } if (j.none) vbMsg(B.none); else if (j.busy) vbMsg(B.busy, 1, j.dom); else vbMsg(B[j.err] || B.err, 0, j.dom); }
  function vbMsg(t, btn, dom) { if (vbE) return; if (vbOwn) { vbB.innerHTML = vbOwnH(); return vbFit(); } vbB.innerHTML = '<p class="vb-m">' + esc(t) + '</p>' + (btn || dom ? '<p class="vb-a">' + (btn ? '<button type="button" class="btn-ghost" data-vb-go>' + esc(B.retry) + '</button>' : '') + (dom ? vbLink('https://' + dom, esc(B.site), 'link') : '') + '</p>' : ''); }
  function vbDay(s) { return new Date(s * 1000).toLocaleDateString(document.documentElement.lang || 'ar', { dateStyle: 'medium' }); }
  function vbDraw(j) { var d = j.d, s = d.src || {}, txt = [d.desc, d.about].filter(Boolean).join('\n'), rows = '';
    ['founded', 'staff', 'countries'].forEach(function (k) { if ((d.facts || {})[k]) rows += '<div><dt>' + esc(B[k]) + '</dt><dd>' + vbLink(s[k], '<bdi>' + esc(d.facts[k]) + '</bdi>') + '</dd></div>'; });
    ['address', 'email', 'phone'].forEach(function (k) { if (!d[k]) return; var can = k !== 'address' && !f[k].value.trim(); rows += '<div' + (k === 'address' ? ' class="w"' : '') + '><dt>' + esc(B[k]) + '</dt><dd><bdi' + (k === 'address' ? '' : ' dir="ltr"') + '>' + esc(d[k]) + '</bdi>' + (can ? '<button type="button" class="link" data-vb-use="' + k + '" data-v="' + esc(d[k]) + '">' + esc(B.use) + '</button>' : '') + '</dd></div>'; });
    var pr = (d.products || []).map(function (p) { return vbLink(p.u, '<bdi>' + esc(p.n) + '</bdi>', 'vb-p'); }).join(''), so = Object.keys(d.social || {}).map(function (k) { return vbLink(d.social[k], esc({ x: 'X', linkedin: 'LinkedIn', youtube: 'YouTube', tiktok: 'TikTok', facebook: 'Facebook', instagram: 'Instagram' }[k] || k), 'link'); }).join('');
    vbB.innerHTML = (vbOwn ? vbOwnH() : txt ? vbTx(txt) : '') + (rows ? '<dl class="vb-f">' + rows + '</dl>' : '') + (pr ? '<p class="vd-lbl">' + esc(B.products) + '</p><div class="vb-ps">' + pr + '</div>' : '') + (so ? '<p class="vb-a">' + so + '</p>' : '')
      + '<p class="vb-s">' + (j.stale ? esc(B.stale.replace('%s', vbDay(j.stale))) : B.from.split(/(%1\$s|%2\$s)/).map(function (x) { return x === '%1$s' ? vbLink((d.pages || [])[0], '<bdi>' + esc(j.dom) + '</bdi>', 'link') : (x === '%2$s' ? esc(vbDay(j.at)) : esc(x)); }).join('')) + '</p>';
    vbFit(); }
  function vbLoad(re, tries) { if (vbE && vbE.id === cur && cur) return; vbE = null; vbJ = null; clearInterval(vbW); vb.classList.remove('ed'); clearTimeout(vbT); var id = cur, n = ++vbN; vb.hidden = !id; vbRe.hidden = true; if (!id) { vbB.innerHTML = ''; return; } vb.setAttribute('aria-busy', 'true'); if (vbOwn) { vbB.innerHTML = vbOwnH(); vbFit(); } else vbB.innerHTML = '<p class="vb-m">' + esc(B.load) + '</p><div class="h-3 mk-sk"></div><div class="h-3 mk-sk"></div>';
    vbT = setTimeout(function () { fetch(V.url + (V.url.indexOf('?') < 0 ? '?' : '&') + 'ajax=brief&id=' + id + (re ? '&re=1' : ''), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (n !== vbN) return; if (!j.ok) throw 0;
      if (j.busy && (tries || 0) < 5) { vbT = setTimeout(function () { if (n === vbN) vbLoad(re, (tries || 0) + 1); }, 3500); return; }
      if (!vbE) vb.removeAttribute('aria-busy'); vbTake(j); }).catch(function () { if (n !== vbN || vbE) return; vb.removeAttribute('aria-busy'); vbMsg(B.err, 1); }); }, re || tries ? 0 : 350); }
  vbRe.addEventListener('click', function () { vbLoad(1); });
  vb.addEventListener('click', function (e) { var b = e.target.closest('button'); if (!b) return; if (b.hasAttribute('data-vb-go')) return vbLoad(1); if (b.hasAttribute('data-vb-more')) { var o = vb.classList.toggle('on'); b.setAttribute('aria-expanded', o ? 'true' : 'false'); b.textContent = o ? B.less : B.more; return; }
    if (b.hasAttribute('data-vb-sv')) return vbSave(); if (b.hasAttribute('data-vb-x')) { var go = function () { vbPaint(); }; if (vbDirty()) vdAsk(B.leave, { ok: L.leave }).then(function (ok) { if (ok) go(); }); else go(); return; }
    if (b.hasAttribute('data-vb-rst')) { var o0 = vbOwn, i0 = cur; vdAsk(B.rstQ, { ok: B.rst }).then(function (ok) { if (ok) post({ action: 'brief_save', id: i0, t: '', old: o0.at }).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); if (i0 === cur) { vbOwn = null; vbPaint(); } }); }); return; }
    if (b.dataset.vbUse) { f[b.dataset.vbUse].value = b.dataset.v; mark(); b.outerHTML = '<small role="status">' + esc(B.used) + '</small>'; } });
  function retype(a) { a.forEach(function (k) { if (k.at !== cur) return; var fm = k.df ? document.getElementById('vd-df') : dlg.querySelector('.vd-pform[data-vid="' + k.vid + '"]'); if (!fm) return; var d = fm.closest('details'); d.hidden = false; d.open = true; fm._s = k.s; if (k.df) return;
    [].forEach.call(fm.elements, function (x, i) { if (k.v[i] && x.name && x.name === k.v[i][0]) { x.value = k.v[i][1]; x.checked = k.v[i][2]; } }); }); }
  function blank(fm) { fm.reset(); fm.id.value = ''; fm._s = ''; }
  document.addEventListener('keydown', function (e) { if (dlg.open && (e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); if (!f.closest('[data-pane]').classList.contains('hidden')) f.requestSubmit(); } });
  dlg.addEventListener('input', function (e) { var q = e.target.closest('[data-pq]'); if (!q) return; var v = q.value.trim().toLowerCase(); q.closest('.vd-p2-tb').parentNode.querySelectorAll(':scope > .vd-p2').forEach(function (r) { r.hidden = v && r.dataset.q.indexOf(v) < 0; }); });
  document.getElementById('vd-dmode').addEventListener('click', function (e) { var b = e.target.closest('[data-dm]'); if (b && lastJ) { dMode = b.dataset.dm; lq.value = ''; lr.hidden = true; draw(lastJ); } });
  document.addEventListener('click', function (e) { var vo = e.target.closest('[data-vopen]'); if (!vo || !+vo.dataset.vopen) return; e.preventDefault(); e.stopPropagation(); open(+vo.dataset.vopen, vo.dataset.vtab || 'dist', vo.hasAttribute('data-vfind')); }, true);
  function openNew() { document.getElementById('vd-cplink').hidden = true; dMode = ''; cur = 0; seq++; document.getElementById('vd-nav').hidden = true; reset(); dirtyEl.hidden = true; document.getElementById('vd-kp').hidden = true; document.getElementById('vd-via').hidden = true; head(null); vbLoad(); lockTabs(true); document.getElementById('vd-ppl-n').textContent = ''; document.getElementById('vd-dist-n').textContent = ''; document.getElementById('vd-del').classList.add('hidden'); dlg.showModal(); top0(); setTimeout(function () { f.name.focus({ preventScroll: true }); }, 50); }
  function fill(v) { ['name', 'domain', 'email', 'phone', 'country', 'city', 'notes'].forEach(function (k) { f[k].value = v[k] || ''; }); (f.querySelector('[name=status][value="' + v.status + '"]') || {}).checked = true; svcSel = (v.services || []).slice(); drawPick(); drawStars(+v.rating || 0); }
  function top0() { [dlg].concat([].slice.call(dlg.querySelectorAll('*'))).forEach(function (x) { if (x.scrollTop) x.scrollTop = 0; }); } // شركة أخرى تبدأ من أعلى النافذة
  function rowsVis() { return Array.prototype.filter.call(document.querySelectorAll('#vd [data-mk-row]'), function (r) { return r.offsetParent !== null; }); }
  function navPos() { var rs = rowsVis(), i = rs.findIndex(function (r) { return +r.dataset.id === +cur; }); document.getElementById('vd-nav').hidden = !cur || rs.length < 2; document.getElementById('vd-pos').textContent = i >= 0 ? L.ofN.replace('%1$s', i + 1).replace('%2$s', rs.length) : ''; return { rs: rs, i: i }; }
  function nav(d) { var o = navPos(); if (o.i < 0) return; var r = o.rs[o.i + d]; if (!r) return; open(+r.dataset.id); }
  document.getElementById('vd-nav').addEventListener('click', function (e) { var b = e.target.closest('[data-nav]'); if (b) nav(+b.dataset.nav); });
  document.addEventListener('keydown', function (e) { if (dlg.open && e.altKey && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) { e.preventDefault(); nav(e.key === 'ArrowDown' ? 1 : -1); } });
  function open(id, t, find) { if (!dlg.open || !dirty()) return open0(id, t, find); vdAsk(L.unsavedQ, { ok: L.leave }).then(function (ok) { if (ok) open0(id, t, find); }); }
  function open0(id, t, find) { t = t || 'over'; dMode = ''; apFor = find ? id : 0; reset(); dirtyEl.hidden = true; cur = id; lockTabs(false); if (!dlg.open) dlg.showModal(); vdUrl('v', id); top0(); document.getElementById('vd-t').focus({ preventScroll: true }); setTimeout(navPos, 0); if (t) tab(t);
    document.getElementById('vd-del').classList.add('hidden'); f.setAttribute('aria-busy', 'true'); var s = ++seq;
    post({ action: 'get', id: id }).then(function (j) { if (s !== seq) return; f.removeAttribute('aria-busy'); if (!j.ok) { toast(j.error || L.err, 'error'); dlg.close(); return; } document.getElementById('vd-cplink').hidden = false; var v = j.v; rev = v.rev || ''; orig = { name: v.name, domain: v.domain, email: v.email, phone: v.phone, country: v.country, city: v.city, notes: v.notes, rating: +v.rating || 0, status: v.status, services: v.services || [] }; head(v);
      ['id', 'name', 'domain', 'email', 'phone', 'country', 'city', 'notes'].forEach(function (k) { f[k].value = v[k] || ''; });
      (f.querySelector('[name=status][value="' + v.status + '"]') || {}).checked = true; svcSel = v.services || []; drawPick(); drawStars(+v.rating || 0); vb.classList.remove('on'); vbOwn = v.brief || null; vbE = null; vbLoad();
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
    bkB.addEventListener('change', function () { var o = bkB.value; bkB.value = ''; if (!o) return; picked().then(function (ids) { if (!ids.length) return; if (o === 'rfq') { if (window.vdRfqWith) vdRfqWith(ids.map(Number)); return; } if (o === 'tag') { if (window.vdTagBulk) vdTagBulk(ids); return; } bkIds = ids; bkOp = o; bkBody(); bk.showModal(); }, function () { toast(L.net || L.err, 'error'); }); }); }
  try { var said = sessionStorage.getItem('vd-said'); if (said) { sessionStorage.removeItem('vd-said'); window.addEventListener('load', function () { toast(said); }); } } catch (e) {}
  drawPick();
  var fb = document.getElementById('vd-fbtn'); if (fb) { var ft = fb.closest('.mk-tools'), fc = function () { var n = ft.querySelectorAll('.vd-fsel select[data-on]').length + (document.querySelector('#vd-ms-n:not(.hidden)') ? 1 : 0), o = document.getElementById('vd-fbtn-n'); o.hidden = !n; o.textContent = n || ''; };
    fb.addEventListener('click', function () { var x = ft.classList.toggle('vd-fopen'); fb.setAttribute('aria-expanded', String(x)); }); new MutationObserver(fc).observe(ft, { subtree: true, attributes: true, attributeFilter: ['data-on', 'class'] }); fc(); }
  window.vdLs = { refresh: function () { return refresh(); }, cur: function () { return cur; }, tab: tab, dlg: dlg, list: list, esc: esc, ic: ic, post: post, toast: toast, lgo: lgo, getJ: getJ, url: function (k, st) { return lsUrl(k, st, 0); } };
  window.vdOpen = open; if (/^#v=\d+$/.test(location.hash)) { var hv = +location.hash.slice(3); setTimeout(function () { window.vdOpen(hv); }, 0); } // رابط مباشر إلى شركة، مثلًا من صفحة البريد
})();

/* التسعير وسجله وملف Excel في ملف ثانٍ (vendors-more.js) يُحمّل عند أول حاجة إليه، ثم تُعاد الضغطة نفسها */
(function () {
  var me = document.querySelector('script[data-more]'), src = me && me.dataset.more, L = (window.VD || {}).L || {}, p = null, on = false; if (!src) return;
  var SEL = '#vd-rfq-btn,#vd-rfqh-btn,#vd-xl-btn,[data-xl-open],[data-rfqv],[data-rfqh-open]';
  function load() { return p || (p = new Promise(function (ok, no) { var s = document.createElement('script'); s.src = src; s.onload = function () { on = true; ok(); }; s.onerror = function () { p = null; s.remove(); no(); }; document.head.appendChild(s); })); }
  function bad() { if (window.fxToast) fxToast(L.net || L.err, 'error'); }
  document.addEventListener('click', function (e) { if (on) return; var b = e.target.closest(SEL); if (!b) return; e.preventDefault(); e.stopImmediatePropagation(); if (b.getAttribute('aria-busy')) return; b.setAttribute('aria-busy', 'true');
    load().then(function () { b.removeAttribute('aria-busy'); b.click(); }, function () { b.removeAttribute('aria-busy'); bad(); }); }, true);
  ['pointerover', 'focusin'].forEach(function (n) { document.addEventListener(n, function (e) { if (!p && e.target.closest && e.target.closest(SEL)) load().catch(function () {}); }, { passive: true }); });
  [['vd-rfq', 'vdRfqWith'], ['vd-rfqh', 'vdRfqShow']].forEach(function (x) { if (!document.getElementById(x[0])) return; var f = window[x[1]] = function (a) { load().then(function () { if (window[x[1]] !== f) window[x[1]](a); }, bad); }; });
  function hash() { if (!on && /^#r=\d+$/.test(location.hash)) load().catch(bad); }
  hash(); window.addEventListener('popstate', hash);
})();
