/* الشركات المستهدفة: تصفية فورية، وإضافة بلا إعادة تحميل، ونافذة الأشخاص، وكشف البيانات، والإزالة والاستعادة */
(function () {
  var docBound = false;
  function boot() {
  var C = window.TG; if (!C) return; var L = C.L;
  // live.js يبدّل محتوى الصفحة دون تشغيل الملفات الخارجية مرة أخرى، فنعيد الربط على العناصر الجديدة
  var root = document.getElementById('tg'); if (!root || root.__tgBound || !window.MKList) return; root.__tgBound = 1;
  var $ = function (id) { return document.getElementById(id); };
  var list = $('tg-list'), dlg = $('tg-dlg'), known = $('tg-known'), ap = $('tg-ap'), more = $('tg-more'), cur = null, page = 1, seq = 0;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
  function ask(m) { return fxAsk(m, { danger: true, ok: L.rm }); }
  function fmt(s) { var a = [].slice.call(arguments, 1); return s.replace(/%s/g, function () { return a.shift(); }); }
  // الرد دائمًا كائن: أي عطل في الشبكة أو الخادم يصبح {ok:false,error}
  function read(p) { return p.then(function (r) { return r.json(); }).then(function (j) { return j && typeof j === 'object' ? j : { ok: false, error: L.err }; }).catch(function () { return { ok: false, error: L.err }; }); }
  function post(d) { var f = new FormData(); f.append('_csrf', C.csrf); Object.keys(d).forEach(function (k) { f.append(k, d[k]); }); return read(fetch(C.url, { method: 'POST', body: f, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } })); }
  function get(qs) { return read(fetch(C.url + (C.url.indexOf('?') < 0 ? '?' : '&') + qs, { credentials: 'same-origin', headers: { Accept: 'application/json' } })); }
  function rowOf(id) { return list.querySelector('[data-mk-row][data-id="' + (+id || 0) + '"]'); }
  function logo(box, u, name) { box.textContent = ''; var ini = (name || '?').charAt(0).toUpperCase(); if (!/^https:\/\//i.test(u || '')) { box.textContent = ini; return; }
    var i = new Image(); i.alt = ''; i.className = 'w-full h-full object-contain bg-white'; i.referrerPolicy = 'no-referrer'; i.onerror = function () { box.textContent = ini; }; i.src = u; box.appendChild(i); }
  function imgs(box) { box.querySelectorAll('img[data-ini]').forEach(function (i) { var bad = function () { i.replaceWith(document.createTextNode(i.dataset.ini)); }; if (i.complete && !i.naturalWidth && i.loading !== 'lazy') bad(); else i.addEventListener('error', bad); }); }
  imgs(list);

  // التصفية: المجال، والدولة، والحالة، ومن لديه أشخاص يمكن الوصول إليهم
  var F = { ind: $('tf-ind'), cty: $('tf-cty'), st: $('tf-st'), ppl: $('tf-ppl') };
  // الشركات صفحات من الخادم: البحث والتصفية والترتيب والأعداد على كل الشركات، لا على ما ظهر منها
  var max = C.max, last = {};
  function remote(st, more, ids) {
    var o = ids ? { ids: ids.join(',') } : { q: st.q, stat: st.stat, sort: st.sort, dir: st.dir, ind: F.ind.value, cty: F.cty.value, st: F.st.value, ppl: F.ppl.checked ? '1' : '', off: more ? mk.rows().length : 0, max: more ? max : '' };
    if (!ids && !more) { last = o; keep(o); }
    return get('ajax=rows&' + new URLSearchParams(o)).then(function (j) { if (j.ok && !ids) max = j.max; return j; });
  }
  // البحث والتصفية والترتيب في العنوان: التحديث والرابط المرسل لزميل يعيدان القائمة نفسها
  var UK = ['q', 'stat', 'ind', 'cty', 'st', 'ppl', 'sort', 'dir'];
  function keep(o) { try { var u = new URL(location.href); UK.forEach(function (k) { if (o[k] && !(k === 'dir' && !o.sort)) u.searchParams.set(k, o[k]); else u.searchParams.delete(k); }); if (u.href !== location.href) history.replaceState(history.state, '', u.href); } catch (x) {} }
  var mk = MKList(root, { onOpen: function (r) { open(r.dataset.id); }, remote: remote, onRows: function (nr, append, j) { nr.forEach(imgs); recount(j); } });
  function redo(id) { var r = rowOf(id); if (!r) return Promise.resolve(); return mk.refresh([r]); }
  root.querySelectorAll('[data-mk-stat]').forEach(function (b) { b.addEventListener('click', function () { root.querySelectorAll('[data-mk-stat]').forEach(function (x) { x.setAttribute('aria-pressed', x.classList.contains('mk-on')); }); }); });
  root.querySelectorAll('[data-mk-sort]').forEach(function (h) { h.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); e.stopPropagation(); h.click(); } }); });
  var fpop = $('tg-fpop'), fbtn = $('tg-fbtn'), fn = $('tg-fn');
  function pop(on) { fpop.classList.toggle('hidden', !on); fbtn.setAttribute('aria-expanded', on); }
  fbtn.addEventListener('click', function (e) { e.stopPropagation(); pop(fpop.classList.contains('hidden')); });
  fpop.parentNode.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !fpop.classList.contains('hidden')) { e.stopPropagation(); pop(false); fbtn.focus(); } });
  if (!docBound) { docBound = true; document.addEventListener('click', function (e) { var fp = $('tg-fpop'), b = $('tg-fbtn'); if (fp && !fp.contains(e.target)) { fp.classList.add('hidden'); if (b) b.setAttribute('aria-expanded', 'false'); } }); }
  function fchg() { var n = [F.ind.value, F.cty.value, F.st.value, F.ppl.checked].filter(Boolean).length; fn.textContent = n; fn.classList.toggle('hidden', !n); mk.apply(); }
  [F.ind, F.cty, F.st, F.ppl].forEach(function (x) { x.addEventListener('change', fchg); });
  function fclear() { F.ind.value = F.cty.value = F.st.value = ''; F.ppl.checked = false; fchg(); }
  $('tf-reset').addEventListener('click', fclear);
  // الحالة الفارغة: مسح البحث والبطاقة والتصفية معًا، أو الانتقال إلى إضافة أول شركة
  root.querySelector('[data-tg-clear]').addEventListener('click', function () { var q = root.querySelector('[data-mk-q]'), all = root.querySelector('[data-mk-stat="_all"]'); q.value = ''; if (all) all.click(); fclear(); q.focus(); });
  root.querySelector('[data-tg-first]').addEventListener('click', function () { var i = root.querySelector('#tg-add [name=q]'); addShow(true); i.scrollIntoView({ block: 'center' }); i.focus(); });
  // أرقام البطاقات والمصادر من الخادم مع كل تحميل وكل إزالة أو إكمال أو إضافة شخص
  function recount(j) {
    root.querySelectorAll('[data-mk-stat]').forEach(function (b) { var n = j.counts[b.dataset.mkStat], el = b.querySelector('b'); if (el && n != null) el.textContent = n.toLocaleString('en-US'); });
    [[F.ind, j.inds], [F.cty, j.ctys]].forEach(function (o) { Object.keys(o[1]).forEach(function (k) { if (![].some.call(o[0].options, function (x) { return x.value === k; })) o[0].add(new Option(o[1][k], k)); }); });
    var none = !j.counts._all; root.classList.toggle('sl-none', none); root.querySelector('[data-tg-first]').hidden = !none; root.querySelector('[data-tg-clear]').hidden = none;
  }
  list.addEventListener('click', function (e) { var b = e.target.closest('[data-open-co]'); if (b) open(b.closest('[data-mk-row]').dataset.id); });

  // إكمال البيانات
  function enrich(id) { return post({ action: 'enrich', id: id }).then(function (j) { if (!j.ok) return j; return redo(id).then(function () { var r = rowOf(id); if (r) ['linkedin', 'phone', 'about'].forEach(function (k) { r.dataset[k] = j.co[k] || ''; }); return j; }); }); }
  function enrichMsg(j) { if (!j.ok) return toast(j.error || L.err, 'error'); toast(j.changed ? L.enDone : (L.enNone + (L.enApollo ? ' ' + L.enApollo : '')), j.changed ? 'success' : 'info'); }
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-enrich]'); if (b && !b.classList.contains('mk-act')) b = b.closest('[data-mk-row]').querySelector('.mk-act[data-enrich]'); if (!b || b.disabled) return; b.disabled = true; b.classList.add('animate-spin');
    enrich(b.closest('[data-mk-row]').dataset.id).then(function (j) { b.disabled = false; b.classList.remove('animate-spin'); enrichMsg(j); }); });
  // الأزرار الجماعية: تقدّم ظاهر، وزر واحد لا يعمل مرتين، وتوقف عند أول رفض عام
  var enSel = $('tg-en-sel'); function stay(e) { e.preventDefault(); e.returnValue = ''; }
  enSel.addEventListener('click', function () { if (enSel.disabled) return; var s = mk.selected().filter(function (r) { return r.dataset.domain; }), ok = 0, i = 0, bad = 0, err = ''; if (!s.length) return toast(L.noDomain, 'error');
    if (s.length > 50) { s = s.slice(0, 50); toast(L.enMax, 'info'); }
    var html = enSel.innerHTML; enSel.disabled = true; window.addEventListener('beforeunload', stay);
    (function next() {
      if (i >= s.length || bad >= 3) { window.removeEventListener('beforeunload', stay); enSel.disabled = false; enSel.innerHTML = html; toast(fmt(L.enN, ok, s.length) + (err ? ' · ' + err : ''), err ? 'error' : 'success'); return; }
      enSel.textContent = fmt(L.enBusy, i + 1, s.length);
      enrich(s[i++].dataset.id).then(function (j) { if (j.ok) { bad = 0; if (j.changed) ok++; } else { bad++; err = j.error || L.err; } next(); });
    })(); });
  $('tg-csv').addEventListener('click', function () {
    var s = mk.selected(); if (!s.length) return;
    // «تحديد كل النتائج»: الملف من الخادم ويشمل ما لم يُحمَّل بعد
    if (mk.allMode()) { var l = document.createElement('a'); l.href = C.url + (C.url.indexOf('?') < 0 ? '?' : '&') + 'ajax=csv&' + new URLSearchParams(Object.assign({}, last, { max: max })); l.download = 'target-companies.csv'; l.dataset.noAjax = '1'; document.body.appendChild(l); l.click(); l.remove(); toast(fmt(L.csvAll, mk.total().toLocaleString('en-US'))); return; }
    var q = function (v) { v = String(v == null ? '' : v); if (/^\s*[=+\-@\t\r]/.test(v)) v = "'" + v; return /[",\r\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
    var lines = [L.csv.map(q).join(',')].concat(s.map(function (r) { var d = r.dataset; return [d.name, d.domain, d.industry, d.emp > 0 ? d.emp : '', d.loc, r.getAttribute('data-s-ppl'), d.stt, d.srct, d.deal].map(q).join(','); }));
    var a = document.createElement('a'), u = URL.createObjectURL(new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' })); a.href = u; a.download = 'target-companies.csv'; document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(u); }, 5000); });

  // الإزالة والاستعادة
  var gb = $('tg-gone'), gq = $('tg-gq'), gm = $('tg-gmore'), gs = 0, gt = null;
  function goneRow(g) { return '<li class="flex items-center gap-2"><span class="me-auto min-w-0 truncate" dir="auto">' + esc(g.name) + '</span>' + (g.merged ? '<span class="mk-pill" dir="auto">' + esc(fmt(L.mgIn, g.merged)) + '</span>' : '') + (g.back ? '<span class="mk-pill bg-amber-50 text-amber-800" data-returned>' + esc(fmt(L.gNew, g.back)) + '</span>' : '') + '<button type="button" class="btn-ghost !py-1 !text-xs" data-back="' + (+g.id) + '">' + esc(g.merged ? L.mgUndo : L.back) + '</button></li>'; }
  function gone(more) { if (!gb) return Promise.resolve(); var my = ++gs, ul = gb.querySelector('ul'), sm = gb.querySelector('summary');
    return get('ajax=gone&q=' + encodeURIComponent(gq.value.trim()) + '&off=' + (more ? ul.querySelectorAll('[data-back]').length : 0)).then(function (j) { if (my !== gs) return; if (!j.ok) return toast(j.error || L.err, 'error');
      var h = j.rows.map(goneRow).join(''); if (more) ul.insertAdjacentHTML('beforeend', h); else ul.innerHTML = h || '<li class="text-ink-500">' + esc(L.gNone) + '</li>';
      gb.hidden = !j.n; gq.hidden = j.n <= 10 && !gq.value; sm.textContent = fmt(sm.dataset.t, j.n.toLocaleString('en-US')); gm.hidden = ul.querySelectorAll('[data-back]').length >= j.hit; }); }
  if (gb) { gq.addEventListener('input', function () { clearTimeout(gt); gt = setTimeout(function () { gone(false); }, 250); }); gm.addEventListener('click', function () { gone(true); }); }
  // إزالة شركة أو شركات في طلب واحد. ids = null: كل ما يطابق البحث والتصفية
  function rm(ids, msg) {
    return ask(msg).then(function (yes) { if (!yes) return false;
      return post(ids ? { action: 'remove', ids: ids.join(',') } : Object.assign({ action: 'remove', all: 1 }, last, { max: max })).then(function (j) { if (!j.ok) { toast(j.error || L.err, 'error'); return false; }
        gone(false); toast(fmt(L.rmDone, j.n)); if (!ids) { mk.clear(); mk.reload(); return true; } return mk.refresh(ids.map(rowOf).filter(Boolean)).then(mk.more).then(function () { return true; }); }); });
  }
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-rm]'); if (b) { rm([b.closest('[data-mk-row]').dataset.id], L.confirmRm); return; }
    var k = e.target.closest('[data-back]'); if (!k || k.disabled) return; k.disabled = true; post({ action: 'restore', id: k.dataset.back }).then(function (j) { if (!j.ok) { k.disabled = false; return toast(j.error || L.err, 'error'); } toast(j.unmerged != null ? fmt(L.mgUndone, j.unmerged) : L.backDone); gone(false); mk.reload(); }); });
  var rmSel = $('tg-rm-sel');
  if (rmSel) rmSel.addEventListener('click', function () { var s = mk.selected(), all = mk.allMode(); if (!s.length || rmSel.disabled) return; rmSel.disabled = true; rm(all ? null : s.map(function (r) { return r.dataset.id; }), fmt(L.confirmRmN, (all ? mk.total() : s.length).toLocaleString('en-US'))).then(function () { rmSel.disabled = false; }); });

  // إضافة. على الجوال النموذج خلف زر
  var add = $('tg-add'), addb = $('tg-addb');
  function addShow(on) { add.classList.toggle('tg-on', on); addb.setAttribute('aria-expanded', on); if (on) add.querySelector('[name=q]').focus(); }
  addb.addEventListener('click', function () { addShow(!add.classList.contains('tg-on')); });
  add.addEventListener('submit', function (e) {
    e.preventDefault(); var inp = add.querySelector('[name=q]'), btn = add.querySelector('button'); if (!inp.value.trim() || btn.disabled) return; btn.disabled = true;
    post({ action: 'add', q: inp.value }).then(function (j) { btn.disabled = false;
      if (!j.ok) { toast(j.error || L.err, 'error'); inp.focus(); return; }
      toast(j.message, j.dup ? 'info' : 'success'); inp.value = '';
      if (rowOf(j.id)) open(j.id); else location.href = C.url + (C.url.indexOf('?') < 0 ? '?' : '&') + 'open=' + j.id;
    });
  });

  // اقتراح بالذكاء الاصطناعي
  var ai = $('tg-ai');
  if (ai) ai.addEventListener('click', function () {
    if (ai.dataset.off) return toast(L.aiOff, 'error'); if (ai.disabled) return;
    var sp = ai.querySelector('span'), old = sp.textContent; ai.disabled = true; sp.textContent = L.aiBusy;
    post({ action: 'ai' }).then(function (j) { ai.disabled = false; sp.textContent = old;
      if (!j.ok) return toast(j.error || L.err, 'error'); if (!j.added) return toast(L.aiNone, 'info');
      toast(fmt(L.aiDone, j.added) + (j.why ? ' · ' + j.why : '')); setTimeout(function () { location.reload(); }, 1500);
    });
  });

  // نافذة الشركة
  function person(p, id, dashed, sub, end) {
    return '<div class="flex items-center gap-3 rounded-xl border ' + (dashed ? 'border-dashed ' : '') + 'border-ink-200 p-3" ' + id + '><span aria-hidden="true" class="w-9 h-9 rounded-full ' + (dashed ? 'bg-ink-100 text-ink-600' : 'bg-lime-50 text-lime-800') + ' grid place-items-center font-bold shrink-0">' + esc((p.name || '?').charAt(0)) + '</span>' +
      '<div class="flex-1 min-w-0"><b class="block text-ink-900 truncate" dir="auto">' + esc(p.name) + '</b><span class="block text-xs text-ink-500 truncate" dir="auto">' + esc(p.title || '') + '</span><div class="flex flex-wrap gap-x-3 gap-y-1 text-xs mt-1">' + sub + '</div></div>' + end + '</div>';
  }
  function personRow(p) {
    return person(p, 'data-lid="' + esc(p.id) + '"', false, (p.phone ? '<a href="tel:' + esc(p.phone) + '" class="inline-flex items-center gap-1 text-lime-700 hover:underline" dir="ltr">' + ic('phone', 'w-3.5 h-3.5') + esc(p.phone) + '</a>' : '') +
      (p.email ? '<a href="mailto:' + esc(p.email) + '" class="inline-flex items-center gap-1 text-brand-700 hover:underline" dir="ltr">' + ic('mail', 'w-3.5 h-3.5') + esc(p.email) + '</a>' : ''), '<a href="' + esc(p.url) + '" class="btn-ghost !py-1 !text-xs">' + esc(L.open) + '</a>');
  }
  function apRow(p) {
    return person(p, 'data-pid="' + esc(p.id) + '"', true, (p.has_phone ? '<span class="inline-flex items-center gap-1 text-ink-500">' + ic('phone', 'w-3 h-3') + esc(L.hasPhone) + '</span>' : '') + (p.has_email ? '<span class="inline-flex items-center gap-1 text-ink-500">' + ic('mail', 'w-3 h-3') + esc(L.hasEmail) + '</span>' : ''),
      C.reveal ? '<button type="button" class="btn-primary !py-1 !text-xs" data-reveal>' + ic('eye', 'w-3.5 h-3.5') + esc(L.reveal) + '</button>' : '');
  }
  function addKnown(p) { [].forEach.call(known.querySelectorAll('[data-none],[data-lid="' + (+p.id || 0) + '"]'), function (x) { x.remove(); }); known.insertAdjacentHTML('afterbegin', personRow(p)); }
  function loadPeople(id, pg, part) { return get('ajax=company&id=' + id + '&page=' + pg + (pg > 1 ? '&more=1' : '&part=' + part)); }
  function err(msg) { return '<div class="text-sm text-red-600" role="alert">' + esc(msg) + ' <button type="button" class="link" data-again>' + esc(L.retry) + '</button></div>'; }
  function open(id) {
    id = String(+id || 0); if (id !== cur) { pf.reset(); addp.open = false; $('tg-dom').reset(); if (ed) ed.open = false; owner = null; if (mg) { mg.open = false; mi.value = ''; mo.innerHTML = ''; ms++; } } // المكتوب لشركة لا ينتقل إلى أخرى
    var row = rowOf(id), my = ++seq, d = row ? row.dataset : {}; cur = id; page = 1; more.disabled = false;
    logo($('tg-dlg-logo'), d.logo, d.name); $('tg-dlg-name').textContent = d.name || ''; $('tg-dlg-sub').textContent = d.sub || '';
    chd.classList.add('hidden'); info(d); known.innerHTML = '<div class="h-14 mk-sk"></div>'; ap.innerHTML = '<div class="h-16 mk-sk"></div><div class="h-16 mk-sk"></div>'; more.classList.add('hidden');
    if (!dlg.open) dlg.showModal(); loadAct(id, my);
    if (C.apollo) loadPeople(id, 1, 'apollo').then(function (j) { if (my !== seq) return; if (j.ok) renderAp(j.apollo, false); else ap.innerHTML = j.missing ? '' : err(j.error || L.err); }); else renderAp(null, false);
    loadPeople(id, 1, 'known').then(function (j) {
      if (my !== seq) return; // فُتحت شركة أخرى أثناء التحميل
      if (j.missing) { dlg.close(); return toast(j.error, 'error'); }
      if (!j.ok) { known.innerHTML = err(j.error || L.err); return; }
      owner = { id: +j.co.owner || 0, name: j.co.ownern || '' }; form(j.co.form); chd.classList.toggle('hidden', !j.co.fix);
      if (row) { d.linkedin = j.co.linkedin; d.phone = j.co.phone; d.about = j.co.about; } else { d = { name: j.co.name, domain: j.co.domain, linkedin: j.co.linkedin, phone: j.co.phone, about: j.co.about }; $('tg-dlg-name').textContent = d.name; logo($('tg-dlg-logo'), '', d.name); }
      info(d);
      known.innerHTML = (j.known.length ? j.known.map(personRow).join('') : '<p data-none class="text-sm text-ink-500">' + esc(L.none) + '</p>') + (j.others ? '<p class="text-xs text-ink-500">' + esc(fmt(L.others, j.others)) + '</p>' : '');
    });
  }
  function info(d) {
    var box = $('tg-info'), ab = $('tg-about'), site = $('tg-site'), li = /^https?:\/\/([a-z]+\.)?linkedin\.com\//i.test(d.linkedin || '') ? d.linkedin : '';
    if (d.domain) { site.href = 'https://' + d.domain; site.textContent = d.domain; } site.classList.toggle('hidden', !d.domain);
    var cells = [[L.iInd, d.industry], [L.iEmp, d.emp > 0 ? Number(d.emp).toLocaleString('en-US') : ''], [L.iLoc, d.loc], [L.iPhone, d.phone ? '<a dir="ltr" class="link" href="tel:' + esc(d.phone) + '">' + esc(d.phone) + '</a>' : '', 1],
      [L.iIn, li ? '<a class="link" target="_blank" rel="noopener noreferrer" href="' + esc(li) + '">' + esc(L.iInOpen) + '</a>' : '', 1]];
    box.innerHTML = cells.map(function (x) { return '<div class="rounded-xl bg-ink-50 px-3 py-2 min-w-0"><dt class="text-[11px] text-ink-500">' + esc(x[0]) + '</dt><dd class="font-medium text-ink-900 break-words" dir="auto">' + (x[1] ? (x[2] ? x[1] : esc(x[1])) : '<span class="text-ink-400">-</span>') + '</dd></div>'; }).join('');
    ownBox(box);
    $('tg-dom').classList.toggle('hidden', !!d.domain);
    ab.textContent = d.about || ''; ab.classList.toggle('hidden', !d.about); $('tg-enrich').classList.toggle('hidden', !d.domain);
  }
  // مسؤول الشركة: قائمة للمدير، واسم لغيره
  var owner = null;
  function ownBox(box) { if (!owner) return; var w = document.createElement('div'), ms = C.members || []; w.className = 'rounded-xl bg-ink-50 px-3 py-2 min-w-0';
    if (!C.canRm) { w.innerHTML = '<dt class="text-[11px] text-ink-500">' + esc(L.own) + '</dt><dd class="font-medium text-ink-900 break-words" dir="auto">' + esc(owner.name || '-') + '</dd>'; box.appendChild(w); return; }
    var here = ms.some(function (m) { return m[0] === owner.id; }), l = (owner.id && !here ? [[owner.id, owner.name || '-']] : []).concat(ms);
    w.innerHTML = '<dt class="text-[11px] text-ink-500">' + esc(L.own) + '</dt><dd><select id="tg-own" class="input !mt-0 !py-1 text-sm" aria-label="' + esc(L.own) + '"><option value="0">' + esc(L.ownNo) + '</option>' + l.map(function (m) { return '<option value="' + m[0] + '"' + (m[0] === owner.id ? ' selected' : '') + '>' + esc(m[1]) + '</option>'; }).join('') + '</select></dd>'; box.appendChild(w);
    w.querySelector('select').addEventListener('change', function () { var s = this, id = cur, was = owner.id, v = +s.value; s.disabled = true;
      post({ action: 'owner', id: id, owner: v, was: was }).then(function (j) { s.disabled = false; if (cur !== id) return j.ok ? toast(L.ownDone) : toast(j.error || L.err, 'error');
        if (!j.ok) { if (j.owner != null) owner.id = j.owner; s.value = String(owner.id); if (s.selectedIndex < 0) s.value = '0'; return toast(j.error || L.err, 'error'); } owner = { id: v, name: s.options[s.selectedIndex].text }; toast(L.ownDone); }); }); }
  // النشاط والصفقات
  var act = $('tg-act');
  function pick(u, a, b, c) { return '<li><a href="' + esc(u) + '" class="flex items-start gap-3 rounded-xl border border-ink-200 px-3 py-2 hover:border-brand-300"><span class="flex-1 min-w-0"><b class="block text-sm text-ink-900 break-words" dir="auto">' + esc(a) + '</b><span class="block text-xs text-ink-500 break-words" dir="auto">' + esc(b) + '</span></span><span class="shrink-0 text-xs text-end text-ink-600">' + c + '</span></a></li>'; }
  function part(h, l, n) { if (!l.length) return ''; var a = l.slice(0, n).join(''), b = l.slice(n).join(''); return '<div><h4 class="text-xs text-ink-500 mb-1">' + esc(h) + '</h4><ul class="space-y-1">' + a + '</ul>' + (b ? '<details class="mt-1"><summary class="text-xs text-brand-700 cursor-pointer">+' + (l.length - n) + '</summary><ul class="space-y-1 mt-1">' + b + '</ul></details>' : '') + '</div>'; }
  function loadAct(id, my) { act.innerHTML = '<div class="h-14 mk-sk"></div>'; get('ajax=company&id=' + id + '&part=activity').then(function (j) { if (my !== seq) return; if (!j.ok) { act.innerHTML = j.missing ? '' : err(j.error || L.err); return; }
    var j2 = function () { return [].slice.call(arguments).filter(Boolean).join(' · '); };
    act.innerHTML = (j.deals.length ? '<div class="flex flex-wrap gap-2">' + j.sum.filter(function (s) { return s.n; }).map(function (s) { return '<span class="mk-pill" data-ds="' + s.s + '">' + esc(s.l) + ': <b class="tabular-nums">' + s.n + '</b>' + (s.v ? ' · <bdi class="tabular-nums">' + esc(s.v) + '</bdi>' : '') + '</span>'; }).join('') + '</div>' : '') +
      part(L.aDeals, j.deals.map(function (d) { return pick(d.u, d.t, j2(d.who === d.t ? '' : d.who, d.d), (d.v ? '<bdi class="block font-bold tabular-nums text-ink-900">' + esc(d.v) + '</bdi>' : '') + esc(d.sl)); }), 3) +
      part(L.aTasks, j.tasks.map(function (d) { return pick(d.u, d.t, d.who, esc(d.d) + (d.late ? '<span class="block text-red-600">' + esc(L.aLate) + '</span>' : '')); }), 3) +
      part(L.aLast, j.acts.map(function (d) { return pick(d.u, d.b || d.k, j2(d.b ? d.k : '', d.who, d.by), esc(d.d)); }), 3) || '<p class="text-sm text-ink-500">' + esc(L.aNone) + '</p>'; }); }
  // دمج شركة مكررة في المفتوحة
  var mg = $('tg-mg'), mi = mg && mg.querySelector('input'), mo = mg && mg.querySelector('[data-mg]'), ms = 0, mt = null;
  if (mg) { mi.addEventListener('input', function () { clearTimeout(mt); var my = ++ms, v = mi.value.trim(); if (v.length < 2) { mo.innerHTML = ''; return; } mt = setTimeout(function () { get('ajax=find&not=' + cur + '&q=' + encodeURIComponent(v)).then(function (j) { if (my !== ms) return; if (!j.ok) return toast(j.error || L.err, 'error');
      mo.innerHTML = j.rows.map(function (r) { return '<div class="flex items-center gap-2 rounded-xl border border-ink-200 px-3 py-2"><span class="flex-1 min-w-0"><b class="block text-sm text-ink-900 break-words" dir="auto" data-n>' + esc(r.name) + '</b><span class="block text-xs text-ink-500"><bdi dir="ltr">' + esc(r.domain) + '</bdi> ' + esc(fmt(L.mgPpl, r.n)) + '</span></span><button type="button" class="btn-ghost !py-1 !text-xs" data-mb="' + (+r.id) + '" data-c="' + (+r.n) + '">' + esc(L.mgBtn) + '</button></div>'; }).join('') || '<p class="text-xs text-ink-500">' + esc(L.mgNone) + '</p>'; }); }, 300); });
    mo.addEventListener('click', function (e) { var b = e.target.closest('[data-mb]'); if (!b || b.disabled) return; var id = cur, n = b.parentNode.querySelector('[data-n]').textContent; b.disabled = true;
      fxAsk(fmt(L.mgAsk, n, $('tg-dlg-name').textContent, b.dataset.c, n), { danger: true, ok: L.mgBtn }).then(function (y) { if (!y) { b.disabled = false; return; }
        post({ action: 'merge', id: id, other: b.dataset.mb }).then(function (j) { b.disabled = false; if (!j.ok) return toast(j.error || L.err, 'error'); toast(fmt(L.mgDone, j.n)); gone(false); mk.reload().then(function () { if (cur === id && dlg.open) { cur = null; open(id); } }); }); }); }); }
  // استيراد ملف شركات بربط الأعمدة
  var imp = $('tg-imp');
  if (imp) (function () {
    var file = imp.querySelector('[type=file]'), fnm = imp.querySelector('[data-fn]'), box = imp.querySelector('[data-map]'), go = imp.querySelector('[data-go]'), res = imp.querySelector('[data-res]'), first = fnm.textContent, rows = [], head = [], at = 0, tot = null, busy = false, done = false;
    var G = { domain: /(domain|website|web ?site|\burl\b|النطاق|الدومين|الموقع الإلكتروني|^الموقع$|رابط)/i, linkedin: /(linked ?in|لينكد)/i, employees: /(employee|headcount|company size|staff|موظف)/i, industry: /(industry|sector|المجال|القطاع|النشاط)/i, phone: /(phone|mobile|\btel|هاتف|جوال|تليفون|موبايل)/i, city: /(city|town|المدينة|مدينة)/i, country: /(country|الدولة|البلد|دولة)/i, name: /(company|organi[sz]ation|account|\bname\b|الشركة|شركة|المؤسسة|المنشأة|الاسم)/i };
    function close() { imp.close(); } function idle() { go.textContent = fmt(L.iGo, (rows.length - at).toLocaleString('en-US')); go.disabled = !rows.length; go.classList.toggle('hidden', !rows.length); }
    function reset() { rows = []; at = 0; tot = null; done = false; box.classList.add('hidden'); res.classList.add('hidden'); idle(); }
    $('tg-imp-b').addEventListener('click', function () { reset(); fnm.textContent = first; imp.showModal(); });
    imp.querySelector('[data-x]').addEventListener('click', close); imp.addEventListener('cancel', function (e) { if (busy) e.preventDefault(); });
    imp.addEventListener('close', function () { if (tot && (tot[0] || tot[1])) location.reload(); });
    function read(f) { if (!f || busy) return; reset(); fnm.textContent = L.iRead; tableFile(f, { csrf: C.csrf, xlsx: C.xlsx, xls: C.xls }).then(function (sh) { fnm.textContent = f.name; sh = sh.filter(function (x) { return x.rows.length > 1; })[0]; if (!sh) return toast(L.iNo, 'error');
      head = sh.rows[0]; rows = sh.rows.slice(1); var over = rows.length > 5000; rows = rows.slice(0, 5000); var m = {}, used = {};
      Object.keys(G).forEach(function (k) { head.some(function (h, i) { if (!used[i] && G[k].test(h)) { m[k] = i; used[i] = 1; return true; } }); });
      box.innerHTML = '<p class="text-xs text-ink-500">' + esc(over ? L.iOver : fmt(L.iRows, rows.length.toLocaleString('en-US'))) + '</p>' + Object.keys(C.cols).map(function (k) { return '<label class="flex items-center gap-2"><span class="w-28 shrink-0 text-xs text-ink-600">' + esc(C.cols[k]) + '</span><select data-col="' + k + '" class="input !mt-0 !py-1 text-sm flex-1 min-w-0"><option value="">' + esc(L.iSkip) + '</option>' + head.map(function (h, i) { var s = String(rows[0][i] || '').slice(0, 40); return '<option value="' + i + '"' + (m[k] === i ? ' selected' : '') + '>' + esc((h || '#' + (i + 1)) + (s ? ' - ' + s : '')) + '</option>'; }).join('') + '</select></label>'; }).join(''); box.classList.remove('hidden'); idle();
    }, function (e) { fnm.textContent = first; toast(e && e.message === 'type' ? L.iBad : (e && e.said) || L.err, 'error'); }); }
    file.addEventListener('change', function () { read(file.files[0]); file.value = ''; }); var drop = file.closest('label');
    drop.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); file.click(); } }); ['dragover', 'drop'].forEach(function (v) { drop.addEventListener(v, function (e) { e.preventDefault(); if (v === 'drop') read(e.dataTransfer.files[0]); }); });
    go.addEventListener('click', function () { if (done) return close(); if (busy) return; var m = {}; box.querySelectorAll('[data-col]').forEach(function (s) { if (s.value !== '') m[s.dataset.col] = +s.value; }); if (m.name == null && m.domain == null) return toast(L.iNeed, 'error');
      busy = true; go.disabled = true; window.addEventListener('beforeunload', stay); tot = tot || [0, 0, 0, 0, 0]; box.classList.add('hidden');
      var show = function () { res.innerHTML = L.iRes.map(function (t, i) { return tot[i] || !i ? '<div class="flex justify-between gap-3"><span>' + esc(t) + '</span><b class="tabular-nums">' + tot[i].toLocaleString('en-US') + '</b></div>' : ''; }).join(''); res.classList.remove('hidden'); }, end = function () { busy = false; window.removeEventListener('beforeunload', stay); };
      (function step() { if (at >= rows.length) { end(); show(); done = true; go.disabled = false; go.textContent = L.iClose; return; } go.textContent = fmt(L.iBusy, at.toLocaleString('en-US'), rows.length.toLocaleString('en-US'));
        var part = rows.slice(at, at + 500).map(function (r) { var o = {}; for (var k in m) o[k] = r[m[k]] || ''; return o; });
        post({ action: 'import', rows: JSON.stringify(part) }).then(function (j) { if (!j.ok) { end(); show(); idle(); return toast((j.error || L.err) + (at ? ' ' + fmt(L.iStop, at.toLocaleString('en-US')) : ''), 'error'); } ['new', 'filled', 'same', 'gone', 'skip'].forEach(function (k, i) { tot[i] += j[k] || 0; }); at += part.length; show(); step(); }); })(); });
  })();
  // تعديل بيانات الشركة: نرسل القيم التي فُتح عليها النموذج، فلا يمحو الحفظ تعديل زميل
  var ed = $('tg-edit'), ef = ed && ed.querySelector('form'), was = {}, chd = $('tg-chdom');
  function form(v) { if (!ef || !v) return; Object.keys(v).forEach(function (k) { var x = ef.elements[k]; if (x && (!ed.open || x.value === (was[k] || ''))) x.value = v[k]; }); was = v; }
  if (ef) ef.addEventListener('submit', function (e) { e.preventDefault(); var b = ef.querySelector('button'), id = cur, o = { action: 'edit', id: id }; if (b.disabled) return; b.disabled = true;
    Object.keys(was).forEach(function (k) { o['f[' + k + ']'] = ef.elements[k].value; o['was[' + k + ']'] = was[k]; });
    post(o).then(function (j) { b.disabled = false; if (cur === id && j.form && j.conflict) { j.conflict.forEach(function (k) { was[k] = j.form[k]; ef.elements[k].value = j.form[k]; }); ef.elements[j.conflict[0]].focus(); }
      if (!j.ok) return toast(j.error || L.err, 'error'); toast(L.edDone); redo(id).then(function () { if (cur === id) { ed.open = false; open(id); } }); }); });
  chd.addEventListener('click', function () { var f = $('tg-dom'), r = rowOf(cur); f.classList.remove('hidden'); f.elements.domain.value = r ? r.dataset.domain : ''; f.elements.domain.focus(); f.elements.domain.select(); });
  function refresh(id) { var r = rowOf(id); if (!r || cur !== id) return; info(r.dataset); $('tg-dlg-name').textContent = r.dataset.name; $('tg-dlg-sub').textContent = r.dataset.sub || ''; logo($('tg-dlg-logo'), r.dataset.logo, r.dataset.name); }
  $('tg-enrich').addEventListener('click', function () { var b = this, id = cur, sp = b.querySelector('span'), old = sp.textContent; if (b.disabled) return; b.disabled = true; sp.textContent = L.enOne;
    enrich(id).then(function (j) { b.disabled = false; sp.textContent = old; enrichMsg(j); if (j.ok) refresh(id); }); });
  $('tg-dom').addEventListener('submit', function (e) { e.preventDefault(); var f = this, b = f.querySelector('button'), id = cur; if (b.disabled) return; b.disabled = true;
    post({ action: 'domain', id: id, domain: f.elements.domain.value }).then(function (j) { b.disabled = false; if (!j.ok) return toast(j.error || L.err, 'error'); f.reset(); toast(L.domDone); redo(id).then(function () { if (cur === id) open(id); return enrich(id); }).then(function (k) { if (k.ok) refresh(id); }); }); });
  var addp = $('tg-addp'), pf = addp.querySelector('form');
  pf.addEventListener('submit', function (e) { e.preventDefault(); var b = pf.querySelector('button'), id = cur, o = { action: 'person', id: id }; if (b.disabled) return; ['name', 'title', 'phone', 'email'].forEach(function (k) { o[k] = pf.elements[k].value.trim(); });
    if (!o.phone && !o.email) { toast(L.ppl, 'error'); pf.elements.phone.focus(); return; } b.disabled = true;
    post(o).then(function (j) { b.disabled = false; if (!j.ok) return toast(j.error || L.err, 'error'); toast(j.merged ? L.pMerged : L.pAdded); redo(id); pf.reset(); addp.open = false; if (cur === id) addKnown(j.person); }); });
  function renderAp(a, append) {
    var end = function (h) { ap.innerHTML = h; more.classList.add('hidden'); };
    if (!C.apollo || !a) return end('<p class="text-sm text-ink-500">' + esc(L.noApollo) + ' <a class="link" href="' + esc(C.connectUrl) + '">' + esc(L.goConn) + '</a></p>');
    if (a.reason === 'nodomain') return end('<p class="text-sm text-ink-500">' + esc(L.noDomainAdd) + '</p>');
    if (a.error) { if (append) { toast(a.error, 'error'); page--; return; } return end(err(a.error)); }
    var seen = {}; [].forEach.call(ap.querySelectorAll('[data-pid]'), function (x) { seen[x.dataset.pid] = 1; });
    var h = a.people.filter(function (p) { return !append || !seen[p.id]; }).map(apRow).join('');
    if (append) ap.insertAdjacentHTML('beforeend', h); else ap.innerHTML = h || '<p class="text-sm text-ink-500">' + esc(L.nobody) + '</p>';
    more.classList.toggle('hidden', !a.more);
  }
  more.addEventListener('click', function () { if (more.disabled) return; var my = seq; more.disabled = true; page++; loadPeople(cur, page).then(function (j) { if (my !== seq) return; more.disabled = false; if (j.ok) renderAp(j.apollo, true); else { page--; toast(j.error || L.err, 'error'); } }); });
  dlg.addEventListener('click', function (e) { if (e.target.closest('[data-again]')) open(cur); });
  ap.addEventListener('click', function (e) {
    var b = e.target.closest('[data-reveal]'); if (!b || b.disabled) return; var row = b.closest('[data-pid]'), id = cur, html = b.innerHTML; b.disabled = true; b.textContent = L.busy;
    post({ action: 'reveal', id: id, pid: row.dataset.pid }).then(function (j) {
      if (!j.ok) { b.disabled = false; b.innerHTML = html; return toast(j.error || L.err, 'error'); }
      redo(id); if (cur !== id) return; row.remove(); addKnown(j.person);
      var n = known.firstElementChild; n.classList.add('bg-lime-50'); setTimeout(function () { n.classList.remove('bg-lime-50'); }, 1500);
    });
  });
  if ($('tg-remove')) $('tg-remove').addEventListener('click', function () { rm([cur], L.confirmRm).then(function (ok) { if (ok) dlg.close(); }); });
  dlg.addEventListener('click', function (e) { var r = dlg.getBoundingClientRect(); if ((e.target === dlg && !(e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom)) || e.target.closest('[data-close]')) dlg.close(); });
  dlg.addEventListener('close', function () { seq++; }); // رد متأخر لا يكتب في نافذة مغلقة
  // ما في العنوان يُطبَّق عند الفتح
  (function () { var u = new URL(location.href).searchParams, v = function (k) { return u.get(k) || ''; }; if (!UK.some(v)) return; var so = v('sort'), dn = v('dir') === '-1', b = v('stat') && root.querySelector('[data-mk-stat="' + CSS.escape(v('stat')) + '"]'), h = so && root.querySelector('[data-mk-sort="' + CSS.escape(so) + '"]');
    root.querySelector('[data-mk-q]').value = v('q'); F.ind.value = v('ind'); F.cty.value = v('cty'); F.st.value = v('st'); F.ppl.checked = !!v('ppl'); [F.ind, F.cty, F.st].forEach(function (x) { if (x.selectedIndex < 0) x.value = ''; }); if (b) b.click(); if (h) { h.click(); if (dn) h.click(); } fchg(); })();
  // ربط من تواصلوا حديثًا بشركاتهم بعد ظهور الصفحة: القائمة تتحدّث وحدها إن لم يبدأ المستخدم العمل عليها، وإلا يظهر تنبيه
  if (C.sync) { C.sync = false; post({ action: 'sync' }).then(function (j) { if (!j.ok || !j.added || !root.isConnected) return; if (window.scrollY < 200 && !dlg.open && !mk.selected().length) mk.reload(); toast(fmt(L.newCo, j.added), 'info'); }); }
  var m = /[?&]open=(\d+)/.exec(location.search); if (m) { open(m[1]); try { history.replaceState(history.state, '', location.href.replace(/([?&])open=\d+&?/, '$1').replace(/[?&]$/, '')); } catch (x) {} }
  }
  boot();
  document.addEventListener('live:swapped', boot);
})();
