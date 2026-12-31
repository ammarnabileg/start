/* العملاء المستهدفين: فلترة فورية، استيراد CSV بربط أعمدة تلقائي، وعمليات بالجملة */
(function () {
  var C = window.PR; if (!C) return; var L = C.L;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
  function post(url, d) { var f = new FormData(); f.append('_csrf', C.csrf); Object.keys(d).forEach(function (k) { [].concat(d[k]).forEach(function (v) { f.append(k, v); }); }); return fetch(url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (j && j.ok && !/^(sync|parse_xlsx|walist|view_|dupc)/.test(d.action)) changed(); return j; }); }
  var stT = 0; function changed() { clearTimeout(stT); stT = setTimeout(function () { var u = new URL(C.selfUrl, location.href); u.searchParams.set('ajax', 'stats'); if (C.plSel) u.searchParams.set('pl', C.plSel);
    fetch(u.toString(), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) return; $$('#pr [data-stn]').forEach(function (b) { if (j.stat[b.dataset.stn] != null) b.textContent = Number(j.stat[b.dataset.stn]).toLocaleString('en-US'); }); var l = document.querySelector('#pr [data-stlate]'); if (l) l.textContent = j.late; }).catch(function () {}); }, 700); }
  document.addEventListener('lp:changed', changed);
  /* نص المرحلة وحده: لا يمسح السهم، ويضبط لون المرحلة الجديدة. قائمة المرحلة في فورم المتابعة يضبطها LeadPopup.upd */
  function pill(r, st) { var p = r.querySelector('[data-stage-pill]'); r.dataset.stage = st; r.dataset.sStage = st; if (!p) return; (p.firstChild || p).textContent = window.LP.st(jd(r))[st] || st; p.className = p.className.replace(/pr-st-\S+/, 'pr-st-' + st); }
  function no(e) { toast(L.err, 'error'); }
  function $(id) { return document.getElementById(id); }
  function $$(q) { return [].slice.call(document.querySelectorAll(q)); }

  function dlg(id) { var d = $(id); d.addEventListener('click', function (e) { if ((e.target === d && !(function (r) { return e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom; })(d.getBoundingClientRect())) || e.target.closest('[data-close]')) d.close(); }); return d; }
  /* ---------- القايمة: كروت الأرقام، بحث، فلاتر، ترتيب، تحديد، كيبورد ---------- */
  var root = $('pr'); if (!root) return;
  var F = ['pf-src', 'pf-stage', 'pf-owner', 'pf-country', 'pf-from', 'pf-to'].map($).filter(Boolean);
  function srvUrl(kind, st, page) { var u = new URL(location.href); u.searchParams.delete('lead'); u.searchParams.delete('view'); u.searchParams.set('ajax', kind); if (page != null) u.searchParams.set('page', page);
    Object.keys(st || {}).forEach(function (k) { u.searchParams.set(k, st[k] == null ? '' : st[k]); });
    var m = { 'pf-src': 'src', 'pf-stage': 'stage', 'pf-owner': 'owner', 'pf-country': 'country', 'pf-from': 'from', 'pf-to': 'to' }; F.forEach(function (el) { u.searchParams.set(m[el.id], el.value.trim()); }); return u.toString(); }
  function onlyUrl(kind, sel) { var su = new URL(srvUrl(kind, {})); ['src', 'stage', 'owner', 'country', 'from', 'to', 'stat', 'view', 'q'].forEach(function (k) { su.searchParams.delete(k); }); su.searchParams.set('sel', sel.join(',')); return su.toString(); }
  var drafts = {}, LPm;
  // ما يتكرر في كل صف (نموذج المتابعة والأزرار) قالب واحد في الصفحة: الصف يصل خفيفًا ويُكمَّل هنا
  var TP = {}; [].forEach.call($('pr-row-t').content.querySelectorAll('[data-t]'), function (x) { TP[x.dataset.t] = x; });
  function put(box, k, fn) { [].forEach.call(TP[k].children, function (c) { var n = c.cloneNode(true); if (fn) fn(n); box.appendChild(n); }); }
  function dress(r) { var w = r.querySelector('.pr-ufw'); if (!w || w.firstElementChild) return; var d = JSON.parse(r.dataset.j || '{}');
    put(w, 'uf'); var f = w.querySelector('.pr-uf'); [].forEach.call(f.stage.options, function (o) { o.defaultSelected = o.value === r.dataset.stage; }); f.stage.value = r.dataset.stage; f.at.defaultValue = d.due ? '' : window.LeadPopup.atOf(d.next);
    put(r.querySelector('.pr-acts2'), 'acts', function (n) { if (n.hasAttribute('aria-label')) n.setAttribute('aria-label', n.getAttribute('aria-label') + ' ' + d.name); });
    // زر وصل فارغًا يأخذ تلميحه ومحتواه من القالب
    var btn = function (q, k, fill) { var b = r.querySelector(q), m = TP[k].firstElementChild; if (!b) return null; b.type = 'button'; b.setAttribute('data-mk-stop', ''); if (!b.title && m.title) b.title = m.title; if (fill) [].forEach.call(m.childNodes, function (c) { b.appendChild(c.cloneNode(true)); }); return b; };
    var p = btn('.pr-pin', 'pin', true), ow = r.querySelector('.pr-own'), on = ow ? ow.title : ''; p.setAttribute('aria-pressed', p.classList.contains('on') ? 'true' : 'false'); p.setAttribute('aria-label', p.title + ': ' + d.name);
    if (ow) { btn('.pr-own', 'own', !on); var o0 = TP.own.firstElementChild; ow.setAttribute('aria-label', o0.getAttribute('aria-label') + ': ' + (on || o0.dataset.none)); }
    btn('.pr-tagadd', 'tag', true); btn('.pr-cadd', 'cadd', true); btn('[data-qstage]', 'stage', false);
    [].forEach.call(r.querySelectorAll('.pr-cl[data-k]'), function (c) { var k = c.dataset.k, v = c.dataset.v, own = function (n) { n.dataset.k = k; n.dataset.v = v; n.setAttribute('aria-label', n.title + ': ' + v); };
      if (k === 'phone') { put(c, 'call', function (n) { n.href = 'tel:' + v; }); if (c.dataset.w) put(c, 'wa', function (n) { n.href = 'https://wa.me/' + c.dataset.w; }); }
      if (c.dataset.x != null) put(c, 'main', own); put(c, 'del', own); }); }
  // دلالة الجدول لقارئ الشاشة
  var hd = root.querySelector('.mk-head');
  function roles(r) { r.setAttribute('role', 'row'); [].forEach.call(r.children, function (c) { if (c.tagName === 'SPAN') c.setAttribute('role', 'cell'); }); }
  if (hd) { root.querySelector('.mk-table').setAttribute('role', 'table'); hd.setAttribute('role', 'row'); var bd = root.querySelector('[data-mk-body]'); if (bd) bd.setAttribute('role', 'rowgroup'); }
  (function () { var b = $('pr-tight'), on = false; try { on = localStorage.getItem('pr-tight') === '1'; } catch (e) {} function set(v) { on = v; root.classList.toggle('pr-tight', v); if (b) b.setAttribute('aria-pressed', v ? 'true' : 'false'); try { localStorage.setItem('pr-tight', v ? '1' : '0'); } catch (e) {} } set(on); if (b) b.addEventListener('click', function () { set(!on); }); })();
  $$('#pr [data-mk-row]').forEach(dress); $$('#pr [data-mk-row]').forEach(roles);
  function unstash(r) { var d = drafts[r.dataset.id], f = r.querySelector('.pr-uf'); if (!d || !f) return; delete drafts[r.dataset.id]; var was = document.activeElement; f.note.value = d.note; if (d.at !== null) f.at.value = d.at; f.stage.value = d.stage; if (d.open) { r.classList.add('uf-open'); var b = r.querySelector('[data-qufo]'); if (b) b.setAttribute('aria-expanded', 'true'); }
    d.tasks.forEach(function (t) { f.querySelector('[data-utadd]').click(); var i = f.querySelectorAll('.pr-ut input'); i[i.length - 1].value = t; }); if (f.contains(document.activeElement)) { document.activeElement.blur(); if (was && was.isConnected) was.focus({ preventScroll: true }); } }
  var list = MKList(root, {
    extra: function (r) { var d = r.dataset, v = {}; F.forEach(function (el) { v[el.id] = el.value.trim(); });
      return (!v['pf-src'] || d.src === v['pf-src']) && (!v['pf-stage'] || d.stage === v['pf-stage']) && (!v['pf-owner'] || d.owner === v['pf-owner']) &&
        (!v['pf-country'] || (d.cc || d.country) === v['pf-country']) && (!v['pf-from'] || d.date >= v['pf-from']) && (!v['pf-to'] || d.date <= v['pf-to']); },
    onOpen: function (r) { open(r); },
    stash: function (rs) { rs.forEach(function (r) { var f = r.querySelector('.pr-uf'), d; if (!f) return; d = { note: f.note.value, at: f.at.value === f.at.defaultValue ? null : f.at.value, stage: f.stage.value, tasks: [].map.call(f.querySelectorAll('.pr-ut input'), function (i) { return i.value; }), open: r.classList.contains('uf-open') };
      if (d.note.trim() || d.at !== null || d.stage !== r.dataset.stage || d.tasks.some(Boolean)) drafts[r.dataset.id] = d; else delete drafts[r.dataset.id]; }); }, // ما كُتب ولم يُحفظ يعود إلى صفه بعد أي إعادة رسم
    onSwap: function (a, b) { if (LPm && LPm.swap) LPm.swap(a, b); },
    onRows: function (nr, append, j) { nr.forEach(dress); nr.forEach(roles); nr.forEach(unstash); if (j && j.stages && !append) C.byStage = j.stages; if (j && j.qn != null && !append) { C.qN = j.qn; if (window.PRQueueN) PRQueueN(); } if (!append) syncUrl(); if (window.PRBoard) PRBoard(!append); },
    // كتير عملاء؟ الصفحات والبحث والفلاتر من السيرفر
    remote: function (st, page, only) { return fetch(only ? onlyUrl('rows', only) : srvUrl('rows', st, page), { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) { return JSON.parse(t.slice(t.indexOf('{'))); }); }
  });
  // «من» بعد «إلى» كانت تعيد قائمة فارغة بلا تفسير: نجعل الطرف الآخر يتبع آخر تاريخ كُتب
  [['pf-from', 'pf-to'], ['pf-to', 'pf-from']].forEach(function (p) { var a = $(p[0]), b = $(p[1]); if (a && b) a.addEventListener('change', function () { if (a.value && b.value && $('pf-from').value > $('pf-to').value) b.value = a.value; }); });
  function fcount() { var n = F.filter(function (el) { return el.value.trim(); }).length + (root.querySelector('.pr-fq .mk-on') ? 1 : 0), b = $('pr-fn'); if (b) { b.textContent = n; b.classList.toggle('hidden', !n); } }
  F.forEach(function (el) { el.addEventListener('input', function () { fcount(); list.apply(); }); el.addEventListener('change', function () { fcount(); list.apply(); }); });
  if ($('pf-reset')) $('pf-reset').addEventListener('click', function () { F.forEach(function (el) { el.value = ''; }); if (root.querySelector('.pr-fq .mk-on')) root.querySelector('[data-mk-stat="_all"]').click(); fcount(); list.apply(); });
  root.addEventListener('click', function (e) { if (e.target.closest('[data-mk-stat]')) setTimeout(fcount, 0); });
  // البحث والتصفية والترتيب في الرابط: التحديث والرجوع والمشاركة تعيد القائمة نفسها
  function syncUrl() { var st = list.state(), u = new URL(location.href), m = { 'pf-src': 'src', 'pf-stage': 'stage', 'pf-owner': 'owner', 'pf-country': 'country', 'pf-from': 'from', 'pf-to': 'to' }, o = { q: st.q, stat: st.stat === '_all' ? '' : st.stat, sort: st.sort, dir: st.sort && st.dir < 0 ? '-1' : '' };
    F.forEach(function (el) { o[m[el.id]] = el.value.trim(); }); ['view', 'lead', 'queue'].forEach(function (k) { u.searchParams.delete(k); }); Object.keys(o).forEach(function (k) { if (o[k]) u.searchParams.set(k, o[k]); else u.searchParams.delete(k); });
    if (u.toString() !== location.href) history.replaceState(history.state, '', u.toString()); }

  root.addEventListener('click', function (e) { if (e.target.closest('[data-pr-first]')) { $('pr-add-btn').click(); return; } if (!e.target.closest('[data-pr-clear]')) return; var q = root.querySelector('[data-mk-q]'), all = root.querySelector('[data-mk-stat="_all"]'); q.value = ''; F.forEach(function (el) { el.value = ''; }); fcount(); all.click(); if (window.PRBoard) PRBoard(); q.focus(); });
  // جمع كل اللي اتعاملوا معانا (رسائل، تعليقات، واتساب، إعلانات) في الخلفية
  if (C.syncDue) { var sy = $('pr-sync'); sy.classList.remove('hidden');
    post(C.selfUrl, { action: 'sync' }).then(function (j) { sy.classList.add('hidden'); if (j.ok && j.new > 0) { /* لا تحديث تلقائي: قد يكون المستخدم يكتب */ var nb = document.createElement('button'); nb.type = 'button'; nb.className = 'pr-newbar'; nb.textContent = L.synced.replace('%s', j.new) + ' · ' + QT.showNew; nb.onclick = function () { nb.remove(); list.reload(); }; sy.parentNode.insertBefore(nb, sy); } }).catch(function () { sy.classList.add('hidden'); }); }

  /* ---------- نافذة العميل (assets/lead-popup.js مشتركة مع باقي الصفحات) ---------- */
  /* ---------- إجراءات سريعة في الصف: المرحلة والمتابعة من غير ما تفتح العميل ---------- */
  var QT = C.P.T, qm = document.createElement('div'); qm.className = 'pr-qm hidden'; document.body.appendChild(qm); var qRow = null;
  qm.setAttribute('role', 'group'); var qBtn = null;
  function qClose() { if (qBtn && qm.contains(document.activeElement)) qBtn.focus(); qm.classList.add('hidden'); qRow = null; qBtn = null; }
  qm.addEventListener('keydown', function (e) { if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return; var bs = [].filter.call(qm.querySelectorAll('button,a'), function (x) { return x.offsetParent; }), i = bs.indexOf(document.activeElement); if (!bs.length) return; e.preventDefault(); bs[(i + (e.key === 'ArrowDown' ? 1 : -1) + bs.length) % bs.length].focus(); });
  function qOpen(btn, html) { qBtn = btn; qm.innerHTML = html; qm.classList.remove('hidden'); setTimeout(function () { var x = qm.querySelector('button.on') || qm.querySelector('button'); if (x && !qm.contains(document.activeElement)) x.focus({ preventScroll: true }); }, 0); var r = btn.getBoundingClientRect(), w = qm.offsetWidth, h = qm.offsetHeight;
    qm.style.top = Math.max(8, Math.min(innerHeight - h - 8, r.bottom + 4)) + 'px'; qm.style.left = Math.max(8, Math.min(innerWidth - w - 8, document.dir === 'rtl' ? r.right - w : r.left)) + 'px'; }
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-qstage],[data-qnext]'); if (!b) return; e.preventDefault(); e.stopPropagation(); var r = b.closest('[data-mk-row]'); if (qRow === r && !qm.classList.contains('hidden')) return qClose(); qRow = r; var d = jd(r);
    if (b.hasAttribute('data-qstage')) qOpen(b, '<b>' + esc(QT.qStage) + '</b>' + Object.keys(window.LP.st(d)).map(function (k) { return '<button type="button" data-qs="' + k + '" class="' + (k === d.stage ? 'on' : '') + (k === 'lost' ? ' lost' : '') + '">' + esc(window.LP.st(d)[k]) + '</button>'; }).join(''));
    else qOpen(b, '<b>' + esc(QT.qNext) + '</b>' + Object.keys(C.nexts || {}).map(function (k) { return '<button type="button" data-qn="' + k + '">' + esc(C.nexts[k]) + '</button>'; }).join('')); }, true);
  qm.addEventListener('click', function (e) { var b = e.target.closest('[data-qs],[data-qn]'), r = qRow; if (!b || !r) return; var d = jd(r); qClose();
    if (b.dataset.qs) { var st = b.dataset.qs; if (st === d.stage) return;
      if (st === 'lost') { open(r); setTimeout(function () { var x = document.querySelector('#pd-stages [data-stg="lost"]'); if (x) x.click(); }, 300); return; }
      bulk([d.id], 'stage', { stage: st }).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); upd(r, 'stage', st); pill(r, st); r.classList.add('pr-flash'); setTimeout(function () { r.classList.remove('pr-flash'); }, 900); toast(QT.qDone); if (st === 'won' && LPm.confetti) LPm.confetti(); }).catch(no); return; }
    setNext([d.id], b.dataset.qn).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); rowNext(r, j); r.classList.add('pr-flash'); setTimeout(function () { r.classList.remove('pr-flash'); }, 900); toast(QT.qDone); }).catch(no); });
  document.addEventListener('click', function (e) { if (!e.target.closest('.pr-qm,[data-qstage],[data-qnext]')) qClose(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') qClose(); }); window.addEventListener('wheel', function (e) { if (!qm.contains(e.target)) qClose(); }, { passive: true }); // التمرير داخل القائمة لا يغلقها

  /* ---------- جديد من آخر زيارة + المسؤول من الصف ---------- */
  if (C.sinceN > 0) { var sc = document.createElement('button'); sc.type = 'button'; sc.className = 'pr-since'; sc.innerHTML = ic('spark', 'w-4 h-4') + ' ' + esc(QT.since.replace('%s', C.sinceN.toLocaleString('en-US')));
    var tb2 = root.querySelector('.mk-table'); if (tb2) tb2.before(sc); sc.addEventListener('click', function () { var on = !sc.classList.contains('on'); root.querySelector('[data-mk-stat="' + (on ? 'since' : '_all') + '"]').click(); sc.classList.toggle('on', on); });
    root.addEventListener('click', function (e) { var st = e.target.closest('[data-mk-stat]'); if (st && st.dataset.mkStat !== 'since') sc.classList.remove('on'); }); }
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-qown]'); if (!b) return; e.preventDefault(); e.stopPropagation(); var r = b.closest('[data-mk-row]'); qRow = r; var d = jd(r);
    qOpen(b, '<b>' + esc(QT.qOwn) + '</b>' + Object.keys(C.members).map(function (k) { return '<button type="button" data-qo="' + k + '" class="' + (+k === +d.owner ? 'on' : '') + '">' + esc(C.members[k]) + '</button>'; }).join('') + '<button type="button" data-qo="0">' + esc(QT.noOwn) + '</button>'); }, true);
  qm.addEventListener('click', function (e) { var b = e.target.closest('[data-qo]'), r = qRow; if (!b || !r) return; var d = jd(r), v = +b.dataset.qo; qClose();
    bulk([d.id], 'owner', { owner: v }).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); upd(r, 'owner', v); var ob = r.querySelector('[data-qown]'), nm = C.members[v] || '';
      if (ob) { ob.classList.toggle('none', !nm); ob.title = nm || QT.noOwn; ob.textContent = nm ? nm.charAt(0).toUpperCase() : '+'; ob.setAttribute('aria-label', QT.qOwn + ': ' + (nm || QT.noOwn)); } r.classList.add('pr-flash'); setTimeout(function () { r.classList.remove('pr-flash'); }, 900); toast(QT.qDone); }).catch(no); });

  /* ---------- نتيجة المكالمة من الصف: بعد ما تتصل بيسألك حصل إيه (مردّش = محاولة تانية بكرة لوحدها) ---------- */
  var qAct = Promise.resolve(0), qTel = ''; // الرقم الذي ضُغط فعلًا: «رقم خاطئ» يحذفه هو لا الأساسي
  var OCC = { answered: 'check', no_answer: 'refresh', busy: 'pause', wrong: 'x', later: 'clock' };
  root.addEventListener('click', function (e) { var a = e.target.closest('[data-mk-row] a[href^="tel:"]'); if (!a) return; e.stopPropagation(); var r = a.closest('[data-mk-row]'); qTel = decodeURIComponent(a.getAttribute('href').slice(4)); if (a.dataset.lg && Date.now() - a.dataset.lg < 8000) return; a.dataset.lg = Date.now(); // تُسجَّل فورًا، والنتيجة تُلحق بالسجل نفسه إن اختيرت
    qAct = post(C.importUrl, { action: 'log', id: jd(r).id, kind: 'call', pending: 1 }).then(function (j) { if (!j.ok) { toast(j.error || L.err, 'error'); return 0; } var ag = r.querySelector('[data-c=ago]'); if (ag) ag.textContent = L.today; r.dataset.cold = '0'; return j.act || 0; }).catch(function () { no(); return 0; });
    setTimeout(function () { qRow = r; qOpen(a, '<b>' + esc(QT.ocQ) + '</b>' + Object.keys(C.oc || {}).map(function (k) { return '<button type="button" data-qoc="' + k + '" class="pr-oc-' + k + '"><i>' + ic(OCC[k] || 'dots', 'w-4 h-4') + '</i>' + esc(C.oc[k]) + '</button>'; }).join('')); }, 400); }, true);
  qm.addEventListener('click', function (e) { var b = e.target.closest('[data-qoc]'), r = qRow; if (!b || !r) return; var d = jd(r); qClose();
    qAct.then(function (act) { return post(C.importUrl, { action: 'log', id: d.id, kind: 'call', outcome: b.dataset.qoc, num: qTel, of: act }); }).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); var l = j.lead || {};
      var ag = r.querySelector('[data-c=ago]'); if (ag) ag.textContent = L.today; r.dataset.cold = '0';
      if (l.stage && l.stage !== d.stage) { upd(r, 'stage', l.stage); pill(r, l.stage); }
      if (l.next_at) { var x = l.next_at.split('T'), dd = x[0].split('-'); rowNext(r, { next: dd[2] + '/' + dd[1] + '/' + dd[0] + ' ' + (x[1] || ''), next_note: l.next_note || '', due: 0 }); }
      ctxLine(r, 'phone', '[' + (C.oc[b.dataset.qoc] || '') + ']'); r.classList.add('pr-flash'); setTimeout(function () { r.classList.remove('pr-flash'); }, 900); toast(j.keep || QT.qDone); if (b.dataset.qoc === 'wrong') list.refresh(r); }).catch(no); });

  /* ---------- واتساب من الصف: قوالب جاهزة بالاسم + تسجيل في سجل العميل ---------- */
  function ctxLine(r, icon, text) { var n = r.querySelector('[data-c=note]'); if (n) { n.textContent = text; n.title = text; } var d = r.querySelector('[data-c=ago]'), t = new Date(), p2 = function (x) { return (x < 10 ? '0' : '') + x; }; if (d) { d.textContent = p2(t.getDate()) + '/' + p2(t.getMonth() + 1) + '/' + t.getFullYear(); var w = d.closest('.pr-nd'); if (w) w.classList.remove('hidden'); } }
  var LX = (window.LP && window.LP.L) || {};
  function fillT(t, d) { return String(t).replace(/\{name\}/g, fxFirst(d.name)).replace(/\{company\}/g, d.company || '').replace(/\{me\}/g, LX.me || '').replace(/\{book\}/g, LX.book || ''); }
  root.addEventListener('click', function (e) { var a = e.target.closest('[data-mk-row] a[href*="wa.me"]'); if (!a) return; var tp = LX.waTpl || []; if (!tp.length) return; e.preventDefault(); e.stopPropagation(); var r = a.closest('[data-mk-row]'), d = jd(r); qRow = r;
    qOpen(a, '<b>' + esc(QT.waQ) + '</b>' + tp.map(function (t, i) { return '<button type="button" data-qwa="' + i + '" class="pr-qwa"><span>' + esc(t.n) + '</span><small dir="auto">' + esc(fillT(t.b, d).slice(0, 70)) + '…</small></button>'; }).join('') + '<button type="button" data-qwa="-1">' + esc(QT.waEmpty) + '</button>' + (LX.editTpl ? '<a class="pr-qm-l" href="' + esc(LX.editTpl) + '">' + esc(QT.waEdit) + '</a>' : '')); }, true);
  qm.addEventListener('click', function (e) { var b = e.target.closest('[data-qwa]'), r = qRow; if (!b || !r) return; var d = jd(r), i = +b.dataset.qwa, t = i >= 0 ? (LX.waTpl || [])[i] : null, txt = t ? fillT(t.b, d) : ''; qClose();
    window.open('https://wa.me/' + d.wa + (txt ? '?text=' + encodeURIComponent(txt) : ''), '_blank', 'noopener');
    post(C.importUrl, { action: 'log', id: d.id, kind: 'wa', body: t ? t.n : '' }).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); var ag = r.querySelector('[data-c=ago]'); if (ag) ag.textContent = L.today; r.dataset.cold = '0'; ctxLine(r, 'chat', t ? t.n : (C.P.T.waDone || 'WhatsApp'));
      var l = j.lead || {}; if (l.stage && l.stage !== d.stage) { upd(r, 'stage', l.stage); pill(r, l.stage); } }).catch(no); });

  /* ---------- تثبيت وتاج من الصف ---------- */
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-qpin]'); if (!b) return; e.preventDefault(); e.stopPropagation(); var r = b.closest('[data-mk-row]'), d = jd(r);
    post(C.importUrl, { action: 'pin', id: d.id }).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); var on = j.lead && j.lead.pin != null ? !!j.lead.pin : !b.classList.contains('on'); b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); toast(on ? QT.pinned : QT.unpinned); list.refresh(r); }).catch(no); }, true); // يبقى الصف في مكانه، ويظهر الترتيب الجديد عند التحميل التالي
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-qtag]'); if (!b) return; e.preventDefault(); e.stopPropagation(); var r = b.closest('[data-mk-row]'), d = jd(r), have = (d.tags || '').split(',').map(function (x) { return x.trim(); });
    qRow = r; qOpen(b, '<b>' + esc(QT.tagQ) + '</b><input class="pr-tagin" maxlength="30" aria-label="' + esc(QT.tagPh) + '" placeholder="' + esc(QT.tagPh) + '" dir="auto"><div class="pr-tagsug"></div>'); var sg = qm.querySelector('.pr-tagsug'), draw = function () { if (!sg.isConnected) return; sg.innerHTML = (C.allTags || []).filter(function (t) { return have.indexOf(t) < 0; }).slice(0, 12).map(function (t) { return '<button type="button" data-qt="' + esc(t) + '">#' + esc(t) + '</button>'; }).join(''); }; draw(); tagsGet().then(draw);
    var inp = qm.querySelector('.pr-tagin'); inp.focus(); inp.addEventListener('input', function () { var v = inp.value.trim().toLowerCase(); qm.querySelectorAll('[data-qt]').forEach(function (x) { x.style.display = !v || x.dataset.qt.toLowerCase().indexOf(v) >= 0 ? '' : 'none'; }); });
    inp.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' && inp.value.trim()) { ev.preventDefault(); addTag(inp.value.trim()); } }); }, true);
  var tagsP = null; function tagsGet() { return tagsP || (tagsP = fetch(C.selfUrl + '&ajax=tags', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { C.allTags = (C.allTags || []).concat((j.tags || []).filter(function (t) { return (C.allTags || []).indexOf(t) < 0; })); }).catch(function () { tagsP = null; })); }
  function addTag(t) { var r = qRow; if (!r) return; var d = jd(r); qClose();
    bulk([d.id], 'tag', { tag: t }).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); if (j.done === 0) return toast(QT.qDone); upd(r, 'tags', (d.tags ? d.tags + ', ' : '') + t); var box = r.querySelector('.pr-ctx'), ad = box && box.querySelector('[data-qtag]');
      if (ad) { var i = document.createElement('i'); i.textContent = '#' + t; ad.after(i); } if ((C.allTags || []).indexOf(t) < 0) (C.allTags = C.allTags || []).unshift(t); toast(QT.qDone); }).catch(no); }
  qm.addEventListener('click', function (e) { var b = e.target.closest('[data-qt]'); if (b) addTag(b.dataset.qt); });

  /* ---------- سهم تحت العميل: متابعة سريعة (ملاحظة + ميعاد + مرحلة) وآخر 5 متابعات ---------- */
  var KI = { call: 'phone', wa: 'chat', email: 'mail', meet: 'users', note: 'pencil', stage: 'layers', task: 'check' };
  function expClose(r) { var x = r && r.nextElementSibling; if (x && x.classList.contains('pr-exp')) x.remove(); if (r) { r.classList.remove('pr-open'); var eb = r.querySelector('[data-qexp]'); if (eb) eb.setAttribute('aria-expanded', 'false'); } }
  function expHist(box, id) { box.innerHTML = '<div class="h-10 mk-sk"></div><div class="h-10 mk-sk mt-2"></div>';
    fetch(C.selfUrl + '&ajax=lead&id=' + id, { credentials: 'same-origin' }).then(function (x) { return x.text(); }).then(function (t) { var j = JSON.parse(t.slice(t.indexOf('{'))), a = (j.acts || []).filter(function (x) { return x.kind !== 'stage'; }).slice(0, 5);
      box.innerHTML = a.length ? a.map(function (x) { return '<div class="pr-hi"><p dir="auto">' + esc(x.body || x.label) + '</p><small>' + esc([x.label, x.who, x.at].filter(Boolean).join(' • ')) + '</small></div>'; }).join('') : '<p class="text-xs text-ink-400">' + esc(QT.xNone) + '</p>'; }).catch(function () { box.innerHTML = '<p class="text-xs text-red-600">' + esc(L.err) + '</p>'; }); }
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-qexp]'); if (!b) return; e.preventDefault(); e.stopPropagation(); var r = b.closest('[data-mk-row]');
    if (r.classList.contains('pr-open')) return expClose(r); root.querySelectorAll('[data-mk-row].pr-open').forEach(expClose); var d = jd(r); r.classList.add('pr-open'); b.setAttribute('aria-expanded', 'true');
    var x = document.createElement('div'); x.className = 'pr-exp';
    x.innerHTML = '<div class="pr-xh"><b>' + ic('clock', 'w-4 h-4') + esc(QT.xPrev) + '</b><div data-xh></div></div>';
    r.after(x); expHist(x.querySelector('[data-xh]'), d.id); x.classList.add('pr-exp1');
    x.addEventListener('click', function (ev) { if (ev.target.closest('[data-xopen]')) open(r); }); }, true);
  // فورم التحديث جوه الصف: ملاحظة + ميعاد + مرحلة، حفظ واحد (Enter في الملاحظة بيحفظ)
  root.addEventListener('submit', function (ev) { var f = ev.target.closest('.pr-uf'); if (!f) return; ev.preventDefault(); var r = f.closest('[data-mk-row]'), dd = jd(r), note = f.note.value.trim(), at = f.at.value !== f.at.defaultValue ? f.at.value : '', st = f.stage.value, tks = [].map.call(f.querySelectorAll('.pr-ut input'), function (i) { return i.value.trim(); }).filter(Boolean), jobs = [], btn = f.querySelector('.pr-us') || f.querySelector('button');
    if (!note && !at && !tks.length && st === dd.stage) { f.note.focus(); return toast(QT.xEmpty, 'error'); }
    if (!at && !(dd.next && !dd.due) && st !== 'won' && st !== 'lost') { f.at.focus(); try { f.at.showPicker(); } catch (e) {} return toast(QT.xNeedAt, 'error'); }
    if (st !== dd.stage && st === 'lost') { f.stage.value = dd.stage; open(r); setTimeout(function () { var y = document.querySelector('#pd-stages [data-stg="lost"]'); if (y) y.click(); }, 300); }
    // كل خانة تُفرَّغ حين تُحفظ هي: إعادة الحفظ بعد فشل جزئي ترسل الباقي وحده
    var job = function (p, ok) { jobs.push(p.then(function (j) { if (j.ok) ok(j); return j; }).catch(function () { return { ok: false }; })); };
    if (st !== dd.stage && st !== 'lost') job(bulk([dd.id], 'stage', { stage: st }), function () { upd(r, 'stage', st); pill(r, st); });
    if (note) job(post(C.importUrl, { action: 'log', id: dd.id, kind: 'note', body: note }), function () { f.note.value = ''; ctxLine(r, 'pencil', note); });
    if (at) job(setNext([dd.id], 'at', { at: at, note: tks[0] || '' }), function (j) { f.at.value = f.at.defaultValue; rowNext(r, j); });
    [].forEach.call(f.querySelectorAll('.pr-ut'), function (w) { var t1 = w.querySelector('input').value.trim(); if (t1) job(post(C.importUrl, { action: 'task_add', title: t1, due: at || f.at.value, lead: dd.id }), function () { w.remove(); }); });
    if (!jobs.length) return; btn.disabled = true; f.classList.add('busy');
    Promise.all(jobs).then(function (rs) { btn.disabled = false; f.classList.remove('busy'); var bad = rs.filter(function (j) { return !j.ok; }); if (bad.length) return toast((rs.length > bad.length ? QT.xPart + ' ' : '') + (bad[0].error || L.err), 'error');
      var us = f.querySelector('.pr-uts'); if (us) us.innerHTML = ''; f.classList.add('done'); setTimeout(function () { r.classList.remove('uf-open'); }, 900); setTimeout(function () { f.classList.remove('done'); }, 1200); r.classList.add('pr-flash'); setTimeout(function () { r.classList.remove('pr-flash'); }, 900); toast(QT.qDone);
      var x = r.nextElementSibling; if (x && x.classList.contains('pr-exp')) expHist(x.querySelector('[data-xh]'), dd.id); }); });
  root.addEventListener('click', function (ev) { var ta = ev.target.closest('[data-utadd]'); if (ta) { var w = ta.closest('form').querySelector('.pr-uts'), d0 = document.createElement('div'); d0.className = 'pr-ut'; d0.innerHTML = '<input dir="auto" autocomplete="off"><button type="button" data-utrm aria-label="' + esc(L.vDelL) + '">×</button>'; d0.firstChild.placeholder = w.closest('td, form').querySelector('[data-utadd]').dataset.ph || ''; w.appendChild(d0); d0.firstChild.setAttribute('aria-label', d0.firstChild.placeholder); d0.firstChild.focus(); } var tr = ev.target.closest('[data-utrm]'); if (tr) tr.closest('.pr-ut').remove(); if (ev.target.closest('.pr-uf')) ev.stopPropagation(); }, true);
  // الموبايل: الفورم بيظهر لما تدوس "إضافة متابعة"
  root.addEventListener('click', function (ev) { var b = ev.target.closest('[data-qufo]'); if (!b) return; ev.preventDefault(); ev.stopPropagation(); var r = b.closest('[data-mk-row]'), on = r.classList.toggle('uf-open'); b.setAttribute('aria-expanded', on); if (on) { var n = r.querySelector('.pr-uf [name=note]'); if (n) n.focus(); } }, true);

  // أي تحميل جديد للقايمة (بحث/فلتر/ترتيب) بيقفل المفتوح
  new MutationObserver(function () { root.querySelectorAll('.pr-exp').forEach(function (x) { var pr = x.previousElementSibling; if (!pr || !pr.classList.contains('pr-open')) x.remove(); }); }).observe(root.querySelector('[data-mk-body]'), { childList: true });

  // عرض / تعديل
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-qview],[data-qedit]'); if (!b) return; e.preventDefault(); e.stopPropagation(); var r = b.closest('[data-mk-row]'); open(r);
    if (b.hasAttribute('data-qedit')) setTimeout(function () { var t = document.getElementById('pd-edit'); if (t) t.click(); }, 250); }, true);

  // أكتر من رقم وأكتر من إيميل
  function cPost(r, k, op, v) { return post(C.selfUrl, { action: 'contacts', id: jd(r).id, k: k, op: op, v: v }); }
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-qcadd]'); if (!b) return; e.preventDefault(); e.stopPropagation(); var r = b.closest('[data-mk-row]'); qRow = r;
    qOpen(b, '<b>' + esc(QT.cAddQ) + '</b><div class="pr-ctyp"><button type="button" class="on" data-ct="phone">' + esc(QT.cPh) + '</button><button type="button" data-ct="email">' + esc(QT.cEm) + '</button></div><form class="pr-cform" data-no-ajax><input dir="ltr" class="pr-tagin" placeholder="' + esc(QT.cPhP) + '"><button class="btn-primary !py-1.5 !text-xs">' + esc(QT.cSave) + '</button></form>');
    var k = 'phone', inp = qm.querySelector('input'); inp.focus();
    qm.querySelectorAll('[data-ct]').forEach(function (x) { x.addEventListener('click', function () { k = x.dataset.ct; qm.querySelectorAll('[data-ct]').forEach(function (y) { y.classList.toggle('on', y === x); }); inp.placeholder = k === 'phone' ? QT.cPhP : QT.cEmP; inp.type = k === 'phone' ? 'tel' : 'email'; inp.focus(); }); });
    qm.querySelector('form').addEventListener('submit', function (ev) { ev.preventDefault(); var v = inp.value.trim(); if (!v) return inp.focus(); var bt = this.querySelector('button'); bt.disabled = true;
      cPost(r, k, 'add', v).then(function (j) { bt.disabled = false; if (!j.ok) return toast(j.error || L.err, 'error'); qClose(); toast(QT.cAdded); list.refresh(r); }).catch(function () { bt.disabled = false; toast(L.err, 'error'); }); }); }, true);
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-qcmain]'); if (!b) return; e.preventDefault(); e.stopPropagation(); b.disabled = true;
    var r = b.closest('[data-mk-row]'); cPost(r, b.dataset.k, 'main', b.dataset.v).then(function (j) { if (!j.ok) { b.disabled = false; return toast(j.error || L.err, 'error'); } toast(QT.cMkDone); list.refresh(r); }).catch(function () { b.disabled = false; toast(L.err, 'error'); }); }, true);
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-qcdel]'); if (!b) return; e.preventDefault(); e.stopPropagation(); var r = b.closest('[data-mk-row]');
    if (!fxRe(QT.cDelQ.replace('%s', b.dataset.v))) return;
    cPost(r, b.dataset.k, 'del', b.dataset.v).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); var ln = b.closest('.pr-cl'); if (ln) ln.remove(); toast(L.saved || QT.qDone); list.refresh(r); }).catch(no); }, true);

  // كشف البيانات من Apollo من خانة التواصل
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-qreveal]'); if (!b) return; e.preventDefault(); e.stopPropagation(); var r = b.closest('[data-mk-row]'), d = jd(r); var old = b.dataset.lbl || b.textContent; b.dataset.lbl = old; b.disabled = true; b.textContent = QT.revealing;
    bulk([d.id], 'enrich', {}).then(function (j) { if (!j.ok || !j.done) { b.disabled = false; b.textContent = old; return toast(j.error || L.err, 'error'); } toast(QT.revealed); list.refresh(r); }).catch(function () { b.disabled = false; b.textContent = old; toast(L.err, 'error'); }); }, true);

  /* ---------- الفلاتر المحفوظة ---------- */
  var VT = C.P.T, views = C.views || [], vbar = document.createElement('div'); vbar.className = 'pr-views';
  var tb = root.querySelector('.mk-table'); if (tb) tb.before(vbar);
  function curState() { var st = list.state ? list.state() : {}; if (st.stat === '_all') st.stat = ''; var m = { 'pf-src': 'src', 'pf-stage': 'stage', 'pf-owner': 'owner', 'pf-country': 'country', 'pf-from': 'from', 'pf-to': 'to' }, o = {};
    if (st.q) o.q = st.q; if (st.stat) o.stat = st.stat; if (st.sort) { o.sort = st.sort; o.dir = st.dir; } F.forEach(function (el) { if (el.value.trim()) o[m[el.id]] = el.value.trim(); }); if (C.plSel) o.pl = C.plSel; return o; }
  function norm(o) { return Object.keys(o || {}).sort().map(function (k) { return k + '=' + String(o[k]); }).join('&'); }
  function same(a, b) { return norm(a) === norm(b); }
  function paintViews() { var cs = curState(); vbar.classList.toggle('hidden', !views.length);
    vbar.innerHTML = '<span>' + ic('star', 'w-3.5 h-3.5') + esc(VT.vTitle) + '</span>' + views.map(function (v) { return '<span class="pr-vw"><button type="button" data-vw="' + esc(v.id) + '" aria-pressed="' + (same(v.s, cs) ? 'true' : 'false') + '" class="' + (same(v.s, cs) ? 'on' : '') + '">' + (v.sh ? ic('users', 'w-3 h-3 inline') + ' ' : '') + esc(v.name) + '</button>' + (v.sh && !C.manage ? '' : '<button type="button" class="pr-vx" data-ved="' + esc(v.id) + '" aria-label="' + esc(VT.vEdit + ': ' + v.name) + '">' + ic('pencil', 'w-3 h-3') + '</button>') + '</span>'; }).join(''); }
  function applyView(v) { var s = v.s || {};
    if ((s.pl || '') !== (C.plSel || '')) { var u = new URL(location.href); u.searchParams.set('pl', s.pl || ''); u.searchParams.set('view', v.id); location.href = u.toString(); return; }
    var m = { src: 'pf-src', stage: 'pf-stage', owner: 'pf-owner', country: 'pf-country', from: 'pf-from', to: 'pf-to' }; F.forEach(function (el) { el.value = ''; }); Object.keys(m).forEach(function (k) { if (s[k] && $(m[k])) $(m[k]).value = s[k]; }); fcount();
    var q = root.querySelector('[data-mk-q]'); if (q) q.value = s.q || '';
    var sb = root.querySelector('[data-mk-stat="' + (s.stat || '_all') + '"]'); if (sb && !sb.classList.contains('mk-on')) sb.click(); else list.apply();
    if (s.sort) { var h = root.querySelector('[data-mk-sort="' + s.sort + '"]'); if (h) { h.click(); if ((h.dataset.dir === 'desc') !== (+(s.dir || 1) < 0)) h.click(); } else list.sortBy(s.sort, +s.dir || 1); } else if (list.state().sort) list.sortBy('', 1);
    paintSo();
    setTimeout(paintViews, 300); }
  function viewEd(v) { var d = mkDlg('<form method="dialog" class="pr-bf"><header><b>' + esc(VT.vEdit) + '</b><button type="button" data-close>' + ic('x', 'w-4 h-4') + '</button></header><label>' + esc(VT.vNameL) + '<input name="name" required maxlength="40" dir="auto"></label><label class="pr-ck"><input type="checkbox" name="now"> ' + esc(VT.vNow) + '</label>' + (C.manage ? '<label class="pr-ck"><input type="checkbox" name="team"' + (v.sh ? ' checked' : '') + '> ' + esc(VT.vTeam) + '</label>' : '') + '<div class="flex gap-2"><button class="btn-primary flex-1">' + esc(VT.save) + '</button><button type="button" class="btn-ghost" data-rm>' + esc(VT.vDelB) + '</button></div></form>'), f = d.querySelector('form');
    f.elements.name.value = v.name; f.elements.name.focus();
    f.addEventListener('submit', function (e) { e.preventDefault(); var b = f.querySelector('.btn-primary'), x = { action: 'view_update', id: v.id, name: f.elements.name.value }; if (f.elements.now.checked) x.state = JSON.stringify(curState()); if (f.elements.team && f.elements.team.checked) x.team = 1; b.disabled = true; post(C.selfUrl, x).then(function (j) { b.disabled = false; if (!j.ok) return toast(j.error || L.err, 'error'); views = j.views; paintViews(); d.close(); toast(VT.vSaved); }).catch(function () { b.disabled = false; no(); }); });
    f.querySelector('[data-rm]').addEventListener('click', function () { fxAsk(VT.vDel, { danger: true, ok: VT.vDelB }).then(function (ok) { if (!ok) return; post(C.selfUrl, { action: 'view_del', id: v.id }).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); views = j.views; paintViews(); d.close(); }).catch(no); }); }); }
  vbar.addEventListener('click', function (e) { var d = e.target.closest('[data-ved]'); if (d) { e.stopPropagation(); viewEd(views.filter(function (v) { return v.id === d.dataset.ved; })[0]); return; }
    var b = e.target.closest('[data-vw]'); if (b) applyView(views.filter(function (v) { return v.id === b.dataset.vw; })[0]); });
  if ($('pf-save')) $('pf-save').addEventListener('click', function () { var st = curState(); if (!Object.keys(st).length) return toast(VT.vEmpty, 'error');
    fxAsk(VT.vName, { input: '' }).then(function (n) { n = (n || '').trim(); if (!n) return;
      post(C.selfUrl, { action: 'view_save', name: n, state: JSON.stringify(st) }).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); views = j.views; paintViews(); toast(VT.vSaved); }).catch(no); }); });
  root.addEventListener('input', function () { setTimeout(paintViews, 400); }); root.addEventListener('change', function () { setTimeout(paintViews, 400); }); root.addEventListener('click', function (e) { if (e.target.closest('[data-mk-stat],[data-mk-sort]')) setTimeout(paintViews, 400); });
  paintViews(); var vq = new URLSearchParams(location.search).get('view'); if (vq) { var vv = views.filter(function (v) { return v.id === vq; })[0]; if (vv) setTimeout(function () { applyView(vv); }, 60); }
  // ?stat=ads مثلًا: يفتح الصفحة على كارت الأرقام ده (جاي من نماذج الإعلانات)
  var stq = new URLSearchParams(location.search).get('stat'); if (stq) { var sb = root.querySelector('[data-mk-stat="' + stq.replace(/[^a-z_]/g, '') + '"]'); if (sb) setTimeout(function () { sb.click(); }, 50); }
  // روابط التقارير والموجز: ?src=ads أو ?stage=new أو ?from=2026-01-01 تفتح القائمة مصفّاة
  var hit = 0; [['src', 'pf-src'], ['stage', 'pf-stage'], ['owner', 'pf-owner'], ['country', 'pf-country'], ['from', 'pf-from'], ['to', 'pf-to']].forEach(function (x) { var v = new URLSearchParams(location.search).get(x[0]), el = $(x[1]); if (v && el) { el.value = v; if (el.value) hit = 1; } });
  (function () { var P0 = new URLSearchParams(location.search), q0 = P0.get('q'), s0 = P0.get('sort'), qe = root.querySelector('[data-mk-q]'); if (q0 && qe) { qe.value = q0.slice(0, 120); hit = 1; } if (s0 && /^(name|company|src|stage|last|note|next|value|score|added)$/.test(s0)) { list.sortBy(s0, P0.get('dir') === '-1' ? -1 : 1); setTimeout(function () { paintSo(); }, 0); } })(); if (hit) { fcount(); list.apply(); }
  // العناوين والأرقام: لوحة المفاتيح وحالة الاختيار للقارئ الآلي
  // «ترتيب حسب»: على كل المقاسات، ومتزامنة مع رؤوس الأعمدة
  var so = $('pr-sort'); if (so) { so.addEventListener('change', function () { var v = so.value.split('|'); list.sortBy(v[0], +v[1] || 1); setTimeout(paintViews, 400); });
    root.addEventListener('click', function (e) { var h = e.target.closest('[data-mk-sort]'); if (h) paintSo(); }); }
  function paintSo() { if (!so) return; var st = list.state(), h = root.querySelector('[data-mk-sort="' + st.sort + '"]') || so, v = st.sort ? st.sort + '|' + st.dir : ''; so.querySelectorAll('[data-x]').forEach(function (o) { o.remove(); });
      if (![].some.call(so.options, function (o) { return o.value === v; })) { var o = document.createElement('option'); o.value = v; o.dataset.x = 1; o.textContent = h.getAttribute('aria-label') || h.textContent.trim(); so.appendChild(o); } so.value = v; }
  root.addEventListener('keydown', function (e) { if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('[data-mk-sort]')) { e.preventDefault(); e.target.click(); } });
  root.addEventListener('click', function (e) { if (e.target.closest('[data-mk-stat]')) setTimeout(function () { root.querySelectorAll('.ui-kpi,.pr-fq button').forEach(function (x) { x.setAttribute('aria-pressed', x.classList.contains('mk-on') ? 'true' : 'false'); }); }, 0); });
  window.PRUrl = srvUrl; window.PRList = list; LPm = window.LeadPopup; LPm.host({ rows: function () { return list.rows().filter(function (x) { return x.style.display !== 'none'; }); } });
  var open = LPm.open, jd = LPm.jd, upd = LPm.upd, rowNext = LPm.rowNext, setNext = LPm.setNext, bulk = LPm.bulk;
  // فتح عميل من رابط التنبيه (?lead=ID)
  var lm = /[?&]lead=(\d+)/.exec(location.search); if (lm) { var lr = root.querySelector('[data-mk-row][data-id="' + lm[1] + '"]'); if (lr) open(lr); else LPm.openId(+lm[1]); } // العميل خارج الصفحة الأولى أيضًا
  /* ---------- عمليات بالجملة ---------- */
  function ids() { return list.selected().map(function (r) { return jd(r).id; }); }
  var P2 = C.P.T;
  function scope() { if (!list.allMode || !list.allMode()) return Promise.resolve({ ids: ids(), all: false });
    return fetch(srvUrl('ids', list.state()), { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) { var j = JSON.parse(t.slice(t.indexOf('{'))); if (j.more) toast(P2.idsOver, 'info'); return { ids: j.ids || [], all: true }; }); }
  // دفعات 200: حد السيرفر لكل طلب (وعشان max_input_vars في PHP)
  function batched(all, fn) { var n = all.length, i = 0, pv = {}, tr = [], bk = [], last = { ok: true, done: 0, skip: 0, error: null }; if (n > 400) toast(P2.working.replace('%s', 0).replace('%s', n.toLocaleString('en-US')));
    function step() { if (i >= n) return Promise.resolve(last); var part = all.slice(i, i + 200); i += part.length;
      return fn(part).then(function (j) { if (!j.ok) return { ok: false, error: j.error, done: last.done, skip: last.skip }; Object.keys(j.prev || {}).forEach(function (k) { pv[k] = (pv[k] || []).concat(j.prev[k]); }); tr = tr.concat(j.trash || []); if (j.back) bk.push(j.back); last = { ok: true, prev: pv, trash: tr, back: bk, done: last.done + (j.done != null ? j.done : j.n != null ? j.n : part.length), skip: last.skip + (j.skip || 0), error: j.error || last.error }; if (n > 400) toast(P2.working.replace('%s', i.toLocaleString('en-US')).replace('%s', n.toLocaleString('en-US'))); return step(); }); }
    return step(); }
  // شريط تراجع بعد تغيير جماعي: كل عميل يعود إلى قيمته السابقة هو
  function bUndo(msg, fn) { [].forEach.call(document.querySelectorAll('.pr-undo'), function (x) { x.remove(); }); var u = document.createElement('div'); u.className = 'pr-undo'; u.setAttribute('role', 'status'); var s = document.createElement('span'), b = document.createElement('button'); s.textContent = msg; b.type = 'button'; b.textContent = P2.undo; u.appendChild(s); u.appendChild(b); document.body.appendChild(u); var t = setTimeout(function () { u.remove(); }, 15000);
    b.addEventListener('click', function () { clearTimeout(t); b.disabled = true; fn().then(function (m) { u.remove(); if (m) toast(m); list.reload(); }).catch(function () { b.disabled = false; no(); }); }); }
  function undoPrev(op, key, pv) { return function () { var ks = Object.keys(pv); return ks.reduce(function (p, k) { return p.then(function () { var x = {}; x[key] = k; return batched(pv[k], function (part) { return bulk(part, op, x); }).then(function (j) { if (!j.ok) { toast(j.error || L.err, 'error'); throw 0; } }); }); }, Promise.resolve()).then(function () { return P2.undone; }); }; }
  function undoMove(bk, was) { return function () { var n = 0, sk = 0; return bk.reduce(function (p, b) { return p.then(function () { return post(C.importUrl, { action: 'move_undo', was: was, back: JSON.stringify(b) }); }).then(function (j) { if (!j.ok) { toast(j.error || L.err, 'error'); throw 0; } n += j.done; sk += j.skip; }); }, Promise.resolve()).then(function () { return sk ? L.partial.replace('%s', n).replace('%s', sk) : P2.undone; }); }; }
  function run(fn, local, undo, v0) { return scope().then(function (sc) { if (!sc.ids.length) return; var ask = sc.ids.length > 1 ? fxAsk(P2.bigAsk.replace('%s', sc.ids.length.toLocaleString('en-US'))) : Promise.resolve(true);
    return ask.then(function (ok) { if (ok === false || ok === null) return; return batched(sc.ids, fn).then(function (j) { var un = undo && j.done && Object.keys(j.prev || {}).length; if (!un || !j.ok || j.skip) done(j); if (un) bUndo(L.done2.replace('%s', j.done), undo[0] === 'owner' ? undoMove(j.back, v0) : undoPrev(undo[0], undo[1], j.prev)); if (sc.all || !j.ok || j.skip) list.reload(); else if (local) local(); }); }); }).catch(no); }
  function done(j) { if (!j.ok) return toast(j.error || L.err, 'error'); if (j.skip) return toast(L.partial.replace('%s', j.done).replace('%s', j.skip) + (j.error ? ' ' + j.error : ''), j.done ? 'info' : 'error'); toast(L.done2.replace('%s', j.done)); }
  $('pb-stage').addEventListener('change', function () { var v = this.value, s0 = list.selected(), el = this; if (!v || !s0.length) return; el.value = '';
    run(function (part) { return bulk(part, 'stage', { stage: v }); }, function () { s0.forEach(function (r) { upd(r, 'stage', v); pill(r, v); }); }, ['stage', 'stage']); });
  if ($('pb-owner')) $('pb-owner').addEventListener('change', function () { var v = this.value, s0 = list.selected(), el = this; if (!v || !s0.length) return; el.value = '';
    run(function (part) { return bulk(part, 'owner', { owner: v }); }, function () { list.refresh(s0); }, ['owner', 'owner'], v); });
  $('pb-next').addEventListener('change', function () { var v = this.value, s0 = list.selected(), el = this, lj = null; if (!v || !s0.length) return; el.value = '';
    run(function (part) { return setNext(part, v).then(function (j) { lj = j; return j; }); }, function () { s0.forEach(function (r) { rowNext(r, lj); }); }); });
  $('pb-tag').addEventListener('click', function () { var s0 = list.selected(); if (!s0.length) return;
    fxAsk(L.tagAsk, { input: '' }).then(function (t) { t = (t || '').trim(); if (!t) return;
      run(function (part) { return bulk(part, 'tag', { tag: t }); }, function () { list.refresh(s0); }); }); });
  $('pb-more').addEventListener('change', function () { var v = this.value, tx = this.selectedOptions[0].textContent; this.value = ''; if (!v || !list.selected().length) return;
    if (v === 'untag') return void fxAsk(P2.untagQ, { input: '' }).then(function (t) { t = (t || '').trim(); if (t) run(function (part) { return bulk(part, 'untag', { tag: t }); }, function () { list.reload(); }); });
    scope().then(function (sc) { var n = sc.ids.length.toLocaleString('en-US'), del = v === 'del'; if (!sc.ids.length) return;
      return fxAsk(del ? P2.delAskN.replace('%s', n) : P2.plAsk.replace('%s', n).replace('%s', tx.replace(/^[^:]*: */, '')), del ? { danger: true, ok: tx } : {}).then(function (ok) { if (!ok) return;
        return batched(sc.ids, function (part) { return del ? bulk(part, 'delete', {}) : bulk(part, 'pipe', { pl: v.slice(3) }); }).then(function (j) { if (!del || !j.ok || j.skip) done(j); if (del && j.trash && j.trash.length) bUndo(P2.delDoneN.replace('%s', j.trash.length), function () { var k = 0; return batched(j.trash, function (part) { return post(C.importUrl, { action: 'restore', 'trash[]': part }).then(function (x) { k += x.done || 0; return x; }); }).then(function (x) { if (!x.ok) toast(x.error || L.err, 'error'); return k ? P2.backN.replace('%s', k) : ''; }); }); list.reload(); }); }); }).catch(no); });
  // إيميل جماعي لكل إيميلات العملاء المحددين
  function mkDlg(html) { var d = document.createElement('dialog'); d.className = 'pr-bdlg wsx-dlg'; d.innerHTML = html; d.querySelectorAll('[data-close]').forEach(function (x) { x.setAttribute('aria-label', L.close); }); d.setAttribute('aria-label', (d.querySelector('header b') || d).textContent); document.body.appendChild(d); d.addEventListener('close', function () { d.remove(); }); d.addEventListener('click', function (e) { if ((e.target === d && !(function (r) { return e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom; })(d.getBoundingClientRect())) || e.target.closest('[data-close]')) { if (d.busy) return d.busy(); d.close(); } }); d.addEventListener('cancel', function (e) { if (d.busy) { e.preventDefault(); d.busy(); } }); d.showModal(); return d; }
  function fill(t, d) { return String(t || '').replace(/\{name\}/g, d.first || '').replace(/\{company\}/g, d.company || ''); }
  $('pb-mail').addEventListener('click', function () { scope().then(function (sc) { var all = sc.ids; if (!all.length) return;
    var d = mkDlg('<form method="dialog" class="pr-bf"><header><b>' + ic('mail', 'w-5 h-5') + esc(QT.bmT) + '</b><button type="button" data-close>' + ic('x', 'w-4 h-4') + '</button></header><p class="pr-bsub">' + esc(QT.bmTo.replace('%s', all.length)) + '</p>' +
      '<input name="subject" required maxlength="255" aria-label="' + esc(QT.bmSub) + '" placeholder="' + esc(QT.bmSub) + '" dir="auto"><textarea name="body" data-ai="improve,shorten,cta,translate_en,translate_ar" rows="6" aria-label="' + esc(QT.bmBody) + '" placeholder="' + esc(QT.bmBody) + '" dir="auto" required></textarea><small>' + esc(QT.bmHint) + '</small><div class="pr-bst" data-st></div><button class="btn-primary" data-go>' + esc(QT.bmSend) + '</button></form>');
    var f = d.querySelector('form'), nAll = all.length, tot = { sent: 0, leads: 0, skip: 0, fail: 0 }, opK = '', opW = ''; f.subject.focus();
    f.addEventListener('submit', function (e) { e.preventDefault(); if (f.dataset.ok !== '1') { fxAsk(L.mailAsk.replace('%s', all.length)).then(function (ok) { if (ok === false || ok === null) return; f.dataset.ok = '1'; f.requestSubmit(); }); return; } f.dataset.ok = ''; var go = f.querySelector('[data-go]'), st = f.querySelector('[data-st]'), i = 0, n0 = all.length; go.disabled = true;
      d.busy = function () { fxAsk(P2.mailStop, { ok: P2.mailStopB, danger: true }).then(function (y) { if (!y) return; d.busy = null; d.close(); toast(P2.mailPart.replace('%s', tot.leads).replace('%s', nAll), 'info'); }); };
      if (opW !== f.subject.value + '\n' + f.body.value) { opW = f.subject.value + '\n' + f.body.value; opK = [].map.call(crypto.getRandomValues(new Uint8Array(10)), function (x) { return ('0' + x.toString(16)).slice(-2); }).join(''); } // رقم واحد للرسالة نفسها ولو أُعيد الطلب
      (function step() { if (!d.open) return; if (i >= all.length) { d.busy = null; go.remove(); /* لا إرسال ثانٍ بالخطأ */ st.innerHTML = '<b>' + esc(QT.bmDone.replace('%s', tot.sent).replace('%s', tot.leads)) + '</b>' + (tot.skip ? '<br>' + esc(QT.bmSkip.replace('%s', tot.skip)) : '') + (tot.fail ? '<br>' + esc(QT.bmFail.replace('%s', tot.fail)) : ''); toast(QT.bmDone.replace('%s', tot.sent).replace('%s', tot.leads)); return; }
        var part = all.slice(i, i + 25); i += part.length; st.textContent = QT.bmProg.replace('%s', nAll - n0 + i).replace('%s', nAll);
        post(C.selfUrl, { action: 'bmail', op: opK, 'ids[]': part, subject: f.subject.value, body: f.body.value }).then(function (j) { if (!j.ok) { d.busy = null; all = all.slice(i - part.length); go.disabled = false; if (j.connect_url) { st.innerHTML = esc(j.error || L.err) + ' <a class="link" href="' + esc(j.connect_url) + '">' + esc(QT.connect || 'اربط الآن') + '</a>'; } else st.textContent = ''; return toast(j.error || L.err, 'error'); } ['sent', 'leads', 'skip', 'fail'].forEach(function (k) { tot[k] += j[k] || 0; }); tot.leads += j.had || 0; step(); }).catch(function () { d.busy = null; all = all.slice(i - part.length); go.disabled = false; st.textContent = P2.mailRetry.replace('%s', nAll - all.length).replace('%s', nAll); toast(L.err, 'error'); }); })(); }); }).catch(no); });
  // قايمة واتساب: كل رقم في سطر، يتفتح بالرسالة جاهزة
  $('pb-wa').addEventListener('click', function () { scope().then(function (sc) { if (!sc.ids.length) return; return post(C.selfUrl, { action: 'walist', 'ids[]': sc.ids.slice(0, 500) }).then(function (j) { j.over = Math.max(0, sc.ids.length - 500); return j; }); }).then(function (j) { if (!j) return; if (!j.ok) return toast(j.error || L.err, 'error');
    var n = 0; j.list.forEach(function (x) { n += x.nums.length; });
    var d = mkDlg('<div class="pr-bf"><header><b>' + ic('chat', 'w-5 h-5') + esc(QT.waT) + '</b><button type="button" data-close>' + ic('x', 'w-4 h-4') + '</button></header><p class="pr-bsub">' + esc(QT.waN.replace('%s', n).replace('%s', j.list.length)) + ' · ' + esc(QT.waNote) + (j.over ? '<br><b>' + esc(L.waOver.replace('%s', j.over)) + '</b>' : '') + '</p>' +
      '<textarea rows="3" data-msg data-ai="polish_reply,shorten,translate_ctx" placeholder="' + esc(QT.waMsg) + '" dir="auto"></textarea><small>' + esc(QT.bmHint) + '</small><div class="pr-wal">' + (j.list.length ? j.list.map(function (x) { return x.nums.map(function (u, k) { return '<div class="pr-wai" data-i="' + x.id + '"><span><b>' + esc(x.name) + '</b>' + (k ? '' : (x.company ? '<small>' + esc(x.company) + '</small>' : '')) + '</span><span dir="ltr">' + esc(u.n) + '</span><button type="button" class="btn-primary !py-1 !text-xs" data-wa="' + esc(u.wa) + '" data-id="' + x.id + '">' + ic('chat', 'w-3.5 h-3.5') + esc(QT.waOpen) + '</button></div>'; }).join(''); }).join('') : '<p class="text-sm text-ink-400">' + esc(QT.waNone) + '</p>') + '</div>' +
      (n ? '<button type="button" class="btn-ghost !text-xs" data-copyall>' + ic('copy', 'w-3.5 h-3.5') + esc(QT.waCopy) + '</button>' : '') + '</div>');
    var byId = {}; j.list.forEach(function (x) { byId[x.id] = x; });
    d.addEventListener('click', function (e) { var b = e.target.closest('[data-wa]'); if (b) { var x = byId[b.dataset.id], t = fill(d.querySelector('[data-msg]').value, x); window.open('https://wa.me/' + b.dataset.wa + (t ? '?text=' + encodeURIComponent(t) : ''), '_blank', 'noopener'); b.closest('.pr-wai').classList.add('done');
        post(C.importUrl, { action: 'log', id: x.id, kind: 'wa', body: t }).catch(function () {}); return; }
      if (e.target.closest('[data-copyall]')) { var all = []; j.list.forEach(function (x) { x.nums.forEach(function (u) { all.push(u.n); }); }); if (!navigator.clipboard) return no(); navigator.clipboard.writeText(all.join('\n')).then(function () { toast(L.copied || QT.qDone); }, no); } }); }).catch(no); });
  if ($('pb-csv')) $('pb-csv').addEventListener('click', function () { var s = list.selected(); if (!s.length) return;
    if (list.allMode && list.allMode()) { location.href = srvUrl('export', list.state()); return; } // كل اللي ماشيين على الفلتر من السيرفر
    if (s.length <= 600) { location.href = onlyUrl('export', ids()); return; } // المحدد بكل أعمدته: المرحلة والمسؤول والأرقام الإضافية
    var f = document.createElement('form'); f.method = 'post'; f.action = C.selfUrl; f.hidden = true; [['_csrf', C.csrf], ['action', 'export'], ['sel', ids().join(',')]].forEach(function (x) { var n = document.createElement('input'); n.name = x[0]; n.value = x[1]; f.appendChild(n); }); document.body.appendChild(f); HTMLFormElement.prototype.submit.call(f); f.remove(); }); // أكثر مما يتسع له الرابط: الأعمدة الستة عشر نفسها

  /* ---------- استيراد ملف ---------- */
  var imp = dlg('pr-import'), map = {};
  $('pr-import-btn').addEventListener('click', function () { imp.showModal(); });
  function parseCSV(t) {
    t = t.replace(/^﻿/, ''); var h1 = t.split('\n')[0], sep = [',', ';', '\t'].sort(function (a, b) { return h1.split(b).length - h1.split(a).length; })[0];
    var out = [], row = [], cell = '', q = false;
    for (var i = 0; i < t.length; i++) { var c = t[i];
      if (q) { if (c === '"') { if (t[i + 1] === '"') { cell += '"'; i++; } else q = false; } else cell += c; }
      else if (c === '"') q = true; else if (c === sep) { row.push(cell); cell = ''; } else if (c === '\n' || c === '\r') { if (c === '\r' && t[i + 1] === '\n') i++; row.push(cell); cell = ''; if (row.join('').trim()) out.push(row); row = []; } else cell += c; }
    row.push(cell); if (row.join('').trim()) out.push(row); return out;
  }
  var guess = { phone: /(phone|mobile|\btel|whats|موبايل|جوال|تليفون|هاتف|رقم)/i, email: /(mail|إيميل|ايميل|البريد)/i, company: /(company|organization|شركة|الشركة|المؤسسة)/i,
    title: /(title|position|job|المسمى|الوظيفة)/i, country: /(country|الدولة|البلد)/i, tags: /(tag|تاج|وسم)/i, note: /(note|ملاحظ)/i, name: /^(name|full ?name|contact ?name|الاسم|اسم|الإسم)/i }; // الاسم آخرًا: «اسم الشركة» شركة
  var exact = { name: /^(name|full ?name|الاسم|الإسم|الاسم الكامل|اسم العميل)$/i, phone: /^(phone|mobile|phone number|mobile phone|الجوال|الهاتف|رقم الجوال|رقم الهاتف|الموبايل)$/i, email: /^(e-?mail|email address|البريد الإلكتروني|الإيميل)$/i, company: /^(company|company name|الشركة|اسم الشركة)$/i };
  var FN = /^(first ?_?name|given ?_?name|الاسم الأول)$/i, SN = /^(last ?_?name|family ?_?name|surname|الاسم الأخير|اسم العائلة|اللقب)$/i, CB = '\u0001'; // عمودان يُدمجان في الاسم
  function colOf(h, row, v) { return v.split(CB).map(function (x) { var i = h.indexOf(x); return i >= 0 ? String(row[i] == null ? '' : row[i]).trim() : ''; }).filter(Boolean).join(' '); }
  function autoMap(head) { var m = {}; Object.keys(exact).forEach(function (k) { head.some(function (h) { if (exact[k].test(h)) { m[k] = h; return true; } }); });
    var a = head.filter(function (h) { return FN.test(h); })[0], b = head.filter(function (h) { return SN.test(h); })[0]; if (!m.name && (a || b)) m.name = a && b ? a + CB + b : a || b;
    head.forEach(function (h) { if (h === a || h === b) return; for (var k in guess) if (guess[k].test(h)) { if (!(k in m)) m[k] = h; break; } }); return m; }
  // sheets = [{name, rows}] - الربط باسم العمود (مش برقمه) عشان الشيتات ممكن ترتيب أعمدتها يختلف
  var sheets = [];
  function clean(rows) { return rows.map(function (r) { return r.map(function (v) { return v == null ? '' : (typeof v === 'number' && Number.isInteger(v) ? v.toFixed(0) : String(v)).trim(); }); }).filter(function (r) { return r.join('').trim(); }); }
  function picked() { if (sheets.length < 2 || !document.getElementById('pr-sheets')) return sheets; // أول رسم: كل الشيتات
    var on = [].map.call(document.querySelectorAll('#pr-sheets input:checked'), function (i) { return +i.value; }); return sheets.filter(function (_, i) { return on.indexOf(i) >= 0; }); }
  function heads() { var h = []; picked().forEach(function (sh) { (sh.rows[0] || []).forEach(function (x) { x = String(x).trim(); if (x && h.indexOf(x) < 0) h.push(x); }); }); return h; }
  function sample(hd) { var sh = picked()[0]; if (!sh || !sh.rows[1]) return ''; return colOf(sh.rows[0].map(function (x) { return String(x).trim(); }), sh.rows[1], hd); }
  function count() { return picked().reduce(function (n, sh) { return n + Math.max(0, sh.rows.length - 1); }, 0); }
  function showMap() {
    var m = $('pr-map'), keep = map, head = heads(); map = autoMap(head); var combo = (map.name || '').indexOf(CB) > 0 ? map.name : '';
    Object.keys(keep).forEach(function (k) { if (keep[k].split(CB).every(function (x) { return head.indexOf(x) >= 0; })) map[k] = keep[k]; });
    var sh = sheets.length > 1 ? '<div id="pr-sheets" class="rounded-xl border border-ink-200 p-2.5 space-y-1"><b class="text-xs text-ink-700">' + esc(L.sheets) + '</b>' + sheets.map(function (x, i) {
      var on = !document.querySelector('#pr-sheets') || document.querySelector('#pr-sheets input[value="' + i + '"]:checked');
      return '<label class="flex items-center gap-2 text-sm"><input type="checkbox" value="' + i + '"' + (on ? ' checked' : '') + '><span class="flex-1">' + esc(x.name) + '</span><span class="text-xs text-ink-400">' + esc(L.sheetRows.replace('%s', Math.max(0, x.rows.length - 1))) + '</span></label>'; }).join('') + '</div>' : '';
    if (opp) { var ko = omap; omap = omapOf(head); Object.keys(ko).forEach(function (k) { if (head.indexOf(ko[k]) >= 0) omap[k] = ko[k]; }); }
    var cn = '<p class="text-xs text-ink-500">' + esc(L.rows.replace('%s', count())) + '</p>';
    m.innerHTML = opp ? sh + cn + omapHtml(head) : sh + cn + (omapOf(head).client ? '<button type="button" class="oi-l" data-oi="o">' + esc(O.toO) + '</button>' : '') + Object.keys(L.cols).map(function (k) {
      return '<label class="flex items-center gap-2"><span class="w-24 text-xs text-ink-600">' + esc(L.cols[k]) + '</span><select data-col="' + k + '" class="input !mt-0 !py-1 text-sm flex-1"><option value="">' + esc(L.skip) + '</option>' +
        (k === 'name' && combo ? [combo] : []).concat(head).map(function (h) { return '<option value="' + esc(h) + '"' + (map[k] === h ? ' selected' : '') + '>' + esc(h.replace(CB, ' + ')) + ' - ' + esc(sample(h)) + '</option>'; }).join('') + '</select></label>'; }).join('');
    m.classList.remove('hidden'); var go = $('pr-import-go'); go.textContent = L.go.replace('%s', count()); go.classList.remove('hidden'); go.disabled = !count(); if (opp) go.textContent = O.see; oc.hidden = true;
    m.querySelectorAll('[data-oi]').forEach(function (b) { b.onclick = function () { oset(b.dataset.oi === 'o'); }; }); m.querySelectorAll('[data-ocol]').forEach(function (x) { x.onchange = function () { if (x.value) omap[x.dataset.ocol] = x.value; else delete omap[x.dataset.ocol]; }; });
    m.querySelectorAll('select[data-col]').forEach(function (s) { s.addEventListener('change', function () { if (s.value === '') delete map[s.dataset.col]; else map[s.dataset.col] = s.value; }); });
    m.querySelectorAll('#pr-sheets input').forEach(function (c) { c.addEventListener('change', showMap); });
  }
  function ready(list) { sheets = list.map(function (x) { return { name: x.name, rows: clean(x.rows) }; }).filter(function (x) { return x.rows.length > 1; }); map = {}; omap = {}; oc.hidden = true; var om = omapOf(heads()), am = autoMap(heads()); opp = !!(om.client && (om.our || om.ref || om.status) && !am.phone && !am.email); // ملف فيه جوال أو بريد يبقى ملف عملاء
    var old = document.getElementById('pr-sheets'); if (old) old.remove();
    if (!sheets.length) { $('pr-map').classList.add('hidden'); $('pr-import-go').classList.add('hidden'); return toast(L.noRows, 'error'); } showMap(); }
  function readFile(f) { if (!f) return; $('pr-file-l').textContent = f.name;
    if (/\.xls$/i.test(f.name)) { // Excel القديم (97-2003): بيتقري في المتصفح بمكتبة SheetJS اللي بتتحمّل وقت الحاجة بس
      $('pr-file-l').textContent = L.reading;
      var go = function () { var fr = new FileReader(); fr.onload = function () { var list = [];
        try { var wb = XLSX.read(new Uint8Array(fr.result), { type: 'array' });
          list = wb.SheetNames.slice(0, 30).map(function (n) { return { name: n, rows: XLSX.utils.sheet_to_json(wb.Sheets[n], { header: 1, raw: true, defval: '', blankrows: false }) }; });
        } catch (e) { list = []; }
        $('pr-file-l').textContent = f.name; ready(list); }; fr.readAsArrayBuffer(f); };
      if (window.XLSX) go(); else { var sc = document.createElement('script'); sc.src = C.xlsLib; sc.onload = go; sc.onerror = function () { $('pr-file-l').textContent = f.name; toast(L.err, 'error'); }; document.head.appendChild(sc); }
      return; }
    if (/\.xlsx$/i.test(f.name)) { $('pr-file-l').textContent = L.reading; var fd = new FormData(); fd.append('_csrf', C.csrf); fd.append('action', 'parse_xlsx'); fd.append('file', f);
      fetch(C.selfUrl, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { $('pr-file-l').textContent = f.name;
        if (!j.ok) { $('pr-map').classList.add('hidden'); $('pr-import-go').classList.add('hidden'); return toast(j.error || L.err, 'error'); } ready(j.sheets || []); }).catch(function () { $('pr-file-l').textContent = f.name; no(); }); return; }
    if (!/\.(csv|txt|tsv)$/i.test(f.name)) { $('pr-map').classList.add('hidden'); $('pr-import-go').classList.add('hidden'); return toast(L.badFile, 'error'); }
    var r = new FileReader(); r.onerror = no; r.onload = function () { var u = new Uint8Array(r.result), t = ''; try { t = new TextDecoder(u[0] === 255 && u[1] === 254 ? 'utf-16le' : 'utf-8', { fatal: true }).decode(u); } catch (e) { t = new TextDecoder('windows-1256').decode(u); } ready([{ name: f.name, rows: parseCSV(t) }]); }; r.readAsArrayBuffer(f); } // Excel العربي يحفظ CSV بترميز ويندوز
  $('pr-file').addEventListener('change', function () { readFile(this.files[0]); this.value = ''; });
  var drop = $('pr-file').closest('label'); drop.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); $('pr-file').click(); } }); ['dragover', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); if (ev === 'drop') readFile(e.dataTransfer.files[0]); }); });
  /* فرص من ملف: تُعرف من أعمدتها، وتُعرض خطتها قبل الحفظ */
  var O = L.opi, opp = false, omap = {}, oc = document.createElement('div'); oc.className = 'oi'; oc.hidden = true; $('pr-map').after(oc);
  var og = { our: /^(watad ref|our ref.*|internal ref.*|rfx( ?no\.?| ?id)?|رقمنا|رقم الفرصة|رقمنا الداخلي)$/i, ref: /^(client ref.*|customer ref.*|rfq( ?no\.?)?|tender ?(no|number|ref).*|reference.*|رقم العميل|رقم الطلب|رقم المنافسة)$/i, client: /^(client|customer|account|client name|customer name|العميل|اسم العميل|الجهة)$/i, title: /^(name|title|opportunity.*|project.*|deal.*|subject|الاسم|اسم الفرصة|الفرصة|المشروع|اسم المشروع)$/i,
    status: /^(status|stage|الحالة|المرحلة)$/i, close: /^(bcd|closing.*|close.*|due.*|deadline|submission date|bid clos.*|موعد الإغلاق|آخر موعد.*|تاريخ الإغلاق)$/i, value: /^(value|amount|price|budget|total|القيمة|المبلغ|السعر)$/i, owner: /^(sales ?rep.*|owner|sales|salesperson|assigned.*|account manager|المسؤول|مندوب المبيعات)$/i, note: /^(notes?|remarks?|comments?|technical +notes|ملاحظات|ملاحظة)$/i };
  function omapOf(h) { var m = {}, used = {}; Object.keys(og).forEach(function (k) { h.some(function (x) { if (!used[x] && og[k].test(x.replace(/\s+/g, ' '))) { m[k] = x; used[x] = 1; return true; } }); }); return m; }
  function orows() { var o = []; picked().forEach(function (sh) { var h = sh.rows[0].map(function (x) { return String(x).trim(); }); sh.rows.slice(1).forEach(function (r) { var x = {}; for (var k in omap) { var v = colOf(h, r, omap[k]); if (v) x[k] = v.slice(0, 4000); } o.push(x); }); }); return o; }
  function oset(on) { opp = on; showMap(); }
  function omapHtml(head) { return '<p class="oi-ok"><span>' + esc(O.found) + '</span> <button type="button" data-oi="c">' + esc(O.toC) + '</button></p><div class="oi-g">' + Object.keys(O.cols).map(function (k) { return '<label><span>' + esc(O.cols[k]) + '</span><select data-ocol="' + k + '" class="input"><option value="">' + esc(L.skip) + '</option>' + head.map(function (h) { return '<option value="' + esc(h) + '"' + (omap[k] === h ? ' selected' : '') + '>' + esc(h) + '</option>'; }).join('') + '</select></label>'; }).join('') + '</div>'; }
  function osend(rows, sig, b, cb) { var tx = b.textContent; b.disabled = true; b.textContent = L.busy; var fd = new FormData(); fd.append('_csrf', C.csrf); fd.append('action', 'opp_import'); fd.append('rows', JSON.stringify(rows)); if (sig) fd.append('sig', sig);
    fetch(C.importUrl, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { b.disabled = false; b.textContent = tx; if (!j.ok) return toast(j.error || L.err, 'error'); cb(j); }).catch(function () { b.disabled = false; b.textContent = tx; no(); }); }
  function osee(b) { if (!omap.client) return toast(O.need, 'error'); var rows = orows(); if (rows.length > 2000) return toast(O.max, 'error'); osend(rows, '', b, function (j) { oplan(j.plan, rows); }); }
  function oplan(p, rows, msg) {
    var ln = function (n, tx, sub) { return n ? '<li><b>' + n + '</b><span>' + esc(tx) + (sub ? '<small>' + sub + '</small>' : '') + '</span></li>' : ''; }, by = {}; p.bad.forEach(function (x) { by[x[1]] = (by[x[1]] || 0) + 1; });
    var st = O.st.replace('%1$s', p.st.open).replace('%2$s', p.st.won).replace('%3$s', p.st.lost).replace('%4$s', p.st.skip), hint = [];
    if (p.mdy !== null) hint.push(esc(p.mdy ? O.mdy : O.dmy)); if (p.odd.length) hint.push(esc(O.odd) + ' <bdi>' + p.odd.map(esc).join('</bdi>، <bdi>') + '</bdi>'); if (p.who.length) hint.push(esc(O.who) + ' <bdi>' + p.who.map(esc).join('</bdi>، <bdi>') + '</bdi>');
    $('pr-map').classList.add('hidden'); $('pr-import-go').classList.add('hidden'); oc.hidden = false;
    oc.innerHTML = '<h3 tabindex="-1">' + esc(O.h) + '</h3>' + (msg ? '<p class="oi-w">' + esc(msg) + '</p>' : '') + (by.lost ? '<p class="oi-w">' + esc(O.lostH) + '</p>' : '') + '<ul>' + ln(p.deals, O.deals, esc(st)) + ln(p['new'], O['new']) + ln(p.old, O.old) + ln(p.tasks, O.tasks) + ln(p.same, O.same) +
      ln(p.ndup, O.dup, p.dup.slice(0, 5).map(function (d) { return '<bdi>' + esc(d[0]) + '</bdi>: ' + d[1].map(function (x) { return '<bdi>' + esc(x) + '</bdi>'; }).join('، '); }).join('<br>')) + ln(p.nodate, O.nodate) + ln(p.bad.length, O.bad, Object.keys(by).map(function (k) { return esc(O.why[k] || k) + ': ' + by[k]; }).join('<br>')) + '</ul>' + (p.deals ? '' : '<p>' + esc(O.none) + '</p>') + (hint.length ? '<p class="oi-h">' + hint.join('<br>') + '</p>' : '') +
      '<div class="oi-f">' + (p.deals ? '<button type="button" class="btn-primary" data-oi="go">' + esc(O.go) + '</button>' : '') + '<button type="button" class="btn-ghost" data-oi="back">' + esc(O.back) + '</button>' + (p.bad.length ? '<button type="button" class="btn-ghost" data-oi="dl">' + ic('download', 'w-4 h-4') + esc(O.dl) + '</button>' : '') + '</div>';
    oc.querySelector('h3').focus();
    oc.onclick = function (e) { var b = e.target.closest('[data-oi]'); if (!b) return; var a = b.dataset.oi;
      if (a === 'back') { oc.hidden = true; showMap(); } else if (a === 'dl') badFile(p.bad, rows, O.cols, O.why);
      else osend(rows, p.sig, b, function (j) { if (!j.done) return oplan(j.plan, rows, O.again); toast(O.done.replace('%s', j.plan.deals)); oc.innerHTML = '<p role="status"><b>' + esc(O.done.replace('%s', j.plan.deals)) + '</b></p>'; setTimeout(function () { location.reload(); }, 1300); }); };
  }
  function badFile(bad, out, cols, why) { var q = function (v) { v = String(v == null ? '' : v); if (/^[=+\-@\t\r]/.test(v) && !/^\+?[\d\s().-]+$/.test(v)) v = "'" + v; return /[",\n\r]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }, ks = Object.keys(cols);
    var t = [ks.map(function (k) { return cols[k]; }).concat([C.P.T.impWhy]).map(q).join(',')].concat(bad.map(function (x) { var o = out[x[0]] || {}; return ks.map(function (k) { return o[k]; }).concat([why[x[1]] || x[1]]).map(q).join(','); })).join('\n');
    var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['\ufeff' + t], { type: 'text/csv;charset=utf-8' })); a.download = 'rejected-rows.csv'; a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 5000); }
  // صفوف لم تُستورد: كل صف بسببه، في ملف يُصحَّح ثم يُرفع من جديد
  function impRes(tot, bad, out) { var b = $('pr-imp-res'), P3 = C.P.T; $('pr-import-go').classList.add('hidden'); $('pr-map').classList.add('hidden'); b.classList.remove('hidden');
    b.innerHTML = '<p><b>' + esc(P3.impDone.replace('%s', tot['new']).replace('%s', tot.merged).replace('%s', tot.skip)) + '</b></p>' + (tot.locked ? '<p>' + esc(P3.impMate.replace('%s', tot.locked)) + '</p>' : '') + '<div class="flex flex-wrap gap-2"><button type="button" class="btn-ghost" data-dl>' + ic('download', 'w-4 h-4') + esc(P3.impBad) + '</button><button type="button" class="btn-primary" data-okb>' + esc(P3.impOk) + '</button></div>';
    b.querySelector('[data-okb]').onclick = function () { location.reload(); }; imp.addEventListener('close', function () { location.reload(); }, { once: true });
    b.querySelector('[data-dl]').onclick = function () { badFile(bad, out, L.cols, P3.bad); }; }
  $('pr-import-go').addEventListener('click', function () {
    var b = this; if (!count()) return toast(L.noSheet, 'error'); if (opp) return osee(b);
    if (!map.phone && !map.email) return toast(L.xNoMap, 'error'); // دون رقم أو بريد يُتخطّى كل صف
    b.disabled = true; b.textContent = L.busy;
    var out = []; picked().forEach(function (sh) { var h = sh.rows[0].map(function (x) { return String(x).trim(); });
      sh.rows.slice(1).forEach(function (r) { var o = {}; for (var k in map) { var v = colOf(h, r, map[k]); if (v) o[k] = v; } out.push(o); }); });
    var i = 0, tot = { 'new': 0, merged: 0, skip: 0, locked: 0 }, bad = [], idle = function () { b.disabled = false; b.textContent = L.go.replace('%s', count()); };
    (function step() { // دفعات 1000 صف: لا يسقط ما بعد 2000
      if (i >= out.length) { toast(L.done.replace('%s', tot['new']).replace('%s', tot.merged).replace('%s', tot.skip)); if (!bad.length) { setTimeout(function () { location.reload(); }, 1400); return; } impRes(tot, bad, out); return; }
      if (out.length > 1000) b.textContent = L.impOver.replace('%s', i).replace('%s', out.length);
      post(C.importUrl, { action: 'import', pl: C.pl || 'sales', rows: JSON.stringify(out.slice(i, i + 1000)) }).then(function (j) {
        if (!j.ok) { idle(); return toast(j.error || L.err, 'error'); }
        ['new', 'merged', 'skip', 'locked'].forEach(function (k) { tot[k] += j[k] || 0; }); (j.bad || []).forEach(function (x) { bad.push([i + x[0], x[1]]); }); i += 1000; step();
      }).catch(function () { idle(); no(); }); })();
  });
})();
