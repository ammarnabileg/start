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
  function rowOf(id) { return list.querySelector('[data-mk-row][data-id="' + (+id || 0) + '"]'); }
  function logo(box, u, name) { box.textContent = ''; var ini = (name || '?').charAt(0).toUpperCase(); if (!/^https:\/\//i.test(u || '')) { box.textContent = ini; return; }
    var i = new Image(); i.alt = ''; i.className = 'w-full h-full object-contain bg-white'; i.referrerPolicy = 'no-referrer'; i.onerror = function () { box.textContent = ini; }; i.src = u; box.appendChild(i); }
  list.querySelectorAll('img[data-ini]').forEach(function (i) { var bad = function () { i.replaceWith(document.createTextNode(i.dataset.ini)); }; if (i.complete && !i.naturalWidth && i.loading !== 'lazy') bad(); else i.addEventListener('error', bad); });

  // التصفية: المجال، والدولة، والحالة، ومن لديه أشخاص يمكن الوصول إليهم
  var F = { ind: $('tf-ind'), cty: $('tf-cty'), st: $('tf-st'), ppl: $('tf-ppl') };
  function extra(r) { var d = r.dataset; return (!F.ind.value || d.ind === F.ind.value) && (!F.cty.value || d.cty === F.cty.value) && (!F.st.value || d.st === F.st.value) && (!F.ppl.checked || d.reach === '1'); }
  var mk = MKList(root, { onOpen: function (r) { open(r.dataset.id); }, extra: extra, pageSize: 100 });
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
  root.querySelector('[data-tg-first]').addEventListener('click', function () { var i = root.querySelector('#tg-add [name=q]'); i.scrollIntoView({ block: 'center' }); i.focus(); });
  // أرقام البطاقات والمصادر تتبع الصفوف بعد كل إزالة أو إكمال أو إضافة شخص
  function recount() {
    var rs = mk.rows(); root.querySelectorAll('[data-mk-stat]').forEach(function (b) { var t = (b.dataset.mkTest || '').split('|').map(function (c) { return c.split('='); }), n = rs.filter(function (r) { return !b.dataset.mkTest || t.some(function (p) { return r.getAttribute('data-' + p[0]) === p[1]; }); }).length, el = b.querySelector('b'); if (el) el.textContent = n.toLocaleString('en-US'); });
    var none = !rs.length; root.classList.toggle('sl-none', none); root.querySelector('[data-tg-first]').hidden = !none; root.querySelector('[data-tg-clear]').hidden = none;
  }
  function addPpl(id, p) { var r = rowOf(id); if (!r) return; var n = (+r.getAttribute('data-s-ppl') || 0) + 1, c = r.querySelector('[data-c=ppl]'); r.setAttribute('data-s-ppl', n); c.classList.remove('sl-nil'); c.querySelector('b').textContent = n; if (p.phone) c.querySelector('[data-h=phone]').hidden = false; if (p.email) c.querySelector('[data-h=mail]').hidden = false; if (p.phone || p.email) r.dataset.reach = '1'; recount(); }
  list.addEventListener('click', function (e) { var b = e.target.closest('[data-open-co]'); if (b) open(b.closest('[data-mk-row]').dataset.id); });

  // إكمال البيانات
  function paintRow(r, c) {
    var d = r.dataset; d.name = c.name; d.industry = c.industry; d.ind = c.indk || (c.industry || '').toLowerCase(); d.cty = c.cty || ''; d.emp = c.employees || 0; d.loc = c.loc; d.logo = c.logo; d.bare = c.industry ? '0' : '1';
    d.linkedin = c.linkedin; d.phone = c.phone; d.about = c.about;
    d.sub = [c.industry, c.loc, c.employees ? Number(c.employees).toLocaleString('en-US') + ' ' + L.emp : ''].filter(Boolean).join(' · ');
    var put = function (k, v) { var x = r.querySelector('[data-c=' + k + ']'); x.textContent = v || '-'; if (k !== 'emp') x.title = v || ''; x.classList.toggle('sl-nil', !v); };
    put('ind', c.industry); put('emp', c.employees ? Number(c.employees).toLocaleString('en-US') : ''); put('loc', c.loc);
    [[F.ind, d.ind, c.industry], [F.cty, d.cty, c.ctyn]].forEach(function (o) { if (o[1] && ![].some.call(o[0].options, function (x) { return x.value === o[1]; })) o[0].add(new Option(o[2] || o[1], o[1])); });
    r.querySelector('[data-nm]').textContent = c.name; r.querySelector('[data-nm]').title = c.name; r.setAttribute('data-s-name', c.name.toLowerCase()); r.setAttribute('data-s-ind', d.ind); r.setAttribute('data-s-emp', d.emp); r.setAttribute('data-s-loc', (c.loc || '').toLowerCase());
    logo(r.querySelector('.mk-av'), c.logo, c.name);
    d.q = (c.name + ' ' + (d.domain || '') + ' ' + (c.industry || '') + ' ' + (c.loc || '')).toLowerCase(); recount();
  }
  function enrich(id) { return post({ action: 'enrich', id: id }).then(function (j) { var r = rowOf(id); if (j.ok && r) paintRow(r, j.co); return j; }); }
  function enrichMsg(j) { if (!j.ok) return toast(j.error || L.err, 'error'); toast(j.changed ? L.enDone : (L.enNone + (L.enApollo ? ' ' + L.enApollo : '')), j.changed ? 'success' : 'info'); }
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-enrich]'); if (b && !b.classList.contains('mk-act')) b = b.closest('[data-mk-row]').querySelector('.mk-act[data-enrich]'); if (!b || b.disabled) return; b.disabled = true; b.classList.add('animate-spin');
    enrich(b.closest('[data-mk-row]').dataset.id).then(function (j) { b.disabled = false; b.classList.remove('animate-spin'); enrichMsg(j); mk.apply(); }); });
  // الأزرار الجماعية: تقدّم ظاهر، وزر واحد لا يعمل مرتين، وتوقف عند أول رفض عام
  var enSel = $('tg-en-sel');
  enSel.addEventListener('click', function () { if (enSel.disabled) return; var s = mk.selected().filter(function (r) { return r.dataset.domain; }), ok = 0, i = 0, bad = 0, err = ''; if (!s.length) return toast(L.noDomain, 'error');
    if (s.length > 50) { s = s.slice(0, 50); toast(L.enMax, 'info'); }
    var html = enSel.innerHTML; enSel.disabled = true;
    (function next() {
      if (i >= s.length || bad >= 3) { enSel.disabled = false; enSel.innerHTML = html; toast(fmt(L.enN, ok, s.length) + (err ? ' · ' + err : ''), err ? 'error' : 'success'); mk.apply(); return; }
      enSel.textContent = fmt(L.enBusy, i + 1, s.length);
      enrich(s[i++].dataset.id).then(function (j) { if (j.ok) { bad = 0; if (j.changed) ok++; } else { bad++; err = j.error || L.err; } next(); });
    })(); });
  $('tg-csv').addEventListener('click', function () {
    var s = mk.selected(); if (!s.length) return; var q = function (v) { v = String(v == null ? '' : v); if (/^\s*[=+\-@\t\r]/.test(v)) v = "'" + v; return /[",\r\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
    var lines = [L.csv.map(q).join(',')].concat(s.map(function (r) { var d = r.dataset; return [d.name, d.domain, d.industry, d.emp > 0 ? d.emp : '', d.loc, r.getAttribute('data-s-ppl'), d.stt, d.srct, d.deal].map(q).join(','); }));
    var a = document.createElement('a'), u = URL.createObjectURL(new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' })); a.href = u; a.download = 'target-companies.csv'; document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(u); }, 5000); });

  // الإزالة والاستعادة
  function gone(id, name) { var g = $('tg-gone'); if (!g) return; var li = document.createElement('li'), s = g.querySelector('summary'); li.className = 'flex items-center gap-2 text-sm'; li.innerHTML = '<span class="me-auto min-w-0 truncate" dir="auto">' + esc(name) + '</span><button type="button" class="btn-ghost !py-1 !text-xs" data-back="' + (+id) + '">' + esc(L.back) + '</button>'; g.querySelector('ul').prepend(li); g.hidden = false; s.textContent = fmt(s.dataset.t, g.querySelectorAll('li').length); }
  function rm(ids, msg) {
    return ask(msg).then(function (yes) { if (!yes) return false; var ok = 0, i = 0;
      return new Promise(function (done) { (function next() { if (i >= ids.length) return done(); var id = ids[i++]; post({ action: 'remove', id: id }).then(function (j) { if (j.ok) { ok++; var r = rowOf(id); if (r) { gone(id, r.dataset.name); mk.remove(r); } } next(); }); })(); })
        .then(function () { recount(); if (ok === ids.length) toast(fmt(L.rmDone, ok)); else toast(fmt(L.rmFail, ok, ids.length - ok), 'error'); return ok === ids.length; }); });
  }
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-rm]'); if (b) { rm([b.closest('[data-mk-row]').dataset.id], L.confirmRm); return; }
    var k = e.target.closest('[data-back]'); if (!k || k.disabled) return; k.disabled = true; post({ action: 'restore', id: k.dataset.back }).then(function (j) { if (j.ok) location.href = C.url; else { k.disabled = false; toast(j.error || L.err, 'error'); } }); });
  var rmSel = $('tg-rm-sel');
  if (rmSel) rmSel.addEventListener('click', function () { var s = mk.selected(); if (!s.length || rmSel.disabled) return; rmSel.disabled = true; rm(s.map(function (r) { return r.dataset.id; }), fmt(L.confirmRmN, s.length)).then(function () { rmSel.disabled = false; }); });

  // إضافة
  var add = $('tg-add');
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
  function loadPeople(id, pg) { return read(fetch(C.url + (C.url.indexOf('?') < 0 ? '?' : '&') + 'ajax=company&id=' + id + '&page=' + pg + (pg > 1 ? '&more=1' : ''), { credentials: 'same-origin', headers: { Accept: 'application/json' } })); }
  function err(msg) { return '<div class="text-sm text-red-600" role="alert">' + esc(msg) + ' <button type="button" class="link" data-again>' + esc(L.retry) + '</button></div>'; }
  function open(id) {
    id = String(+id || 0); if (id !== cur) { pf.reset(); addp.open = false; $('tg-dom').reset(); } // المكتوب لشركة لا ينتقل إلى أخرى
    var row = rowOf(id), my = ++seq, d = row ? row.dataset : {}; cur = id; page = 1; more.disabled = false;
    logo($('tg-dlg-logo'), d.logo, d.name); $('tg-dlg-name').textContent = d.name || ''; $('tg-dlg-sub').textContent = d.sub || '';
    info(d); known.innerHTML = '<div class="h-14 mk-sk"></div>'; ap.innerHTML = '<div class="h-16 mk-sk"></div><div class="h-16 mk-sk"></div>'; more.classList.add('hidden');
    if (!dlg.open) dlg.showModal();
    loadPeople(id, 1).then(function (j) {
      if (my !== seq) return; // فُتحت شركة أخرى أثناء التحميل
      if (!j.ok) { known.innerHTML = err(j.error || L.err); ap.innerHTML = ''; return; }
      if (row) { d.linkedin = j.co.linkedin; d.phone = j.co.phone; d.about = j.co.about; } else { d = { name: j.co.name, domain: j.co.domain, linkedin: j.co.linkedin, phone: j.co.phone, about: j.co.about }; $('tg-dlg-name').textContent = d.name; logo($('tg-dlg-logo'), '', d.name); }
      info(d);
      known.innerHTML = (j.known.length ? j.known.map(personRow).join('') : '<p data-none class="text-sm text-ink-500">' + esc(L.none) + '</p>') + (j.others ? '<p class="text-xs text-ink-500">' + esc(fmt(L.others, j.others)) + '</p>' : '');
      renderAp(j.apollo, false);
    });
  }
  function info(d) {
    var box = $('tg-info'), ab = $('tg-about'), site = $('tg-site'), li = /^https?:\/\/([a-z]+\.)?linkedin\.com\//i.test(d.linkedin || '') ? d.linkedin : '';
    if (d.domain) { site.href = 'https://' + d.domain; site.textContent = d.domain; } site.classList.toggle('hidden', !d.domain);
    var cells = [[L.iInd, d.industry], [L.iEmp, d.emp > 0 ? Number(d.emp).toLocaleString('en-US') : ''], [L.iLoc, d.loc], [L.iPhone, d.phone ? '<a dir="ltr" class="link" href="tel:' + esc(d.phone) + '">' + esc(d.phone) + '</a>' : '', 1],
      [L.iIn, li ? '<a class="link" target="_blank" rel="noopener noreferrer" href="' + esc(li) + '">' + esc(L.iInOpen) + '</a>' : '', 1]];
    box.innerHTML = cells.map(function (x) { return '<div class="rounded-xl bg-ink-50 px-3 py-2 min-w-0"><dt class="text-[11px] text-ink-500">' + esc(x[0]) + '</dt><dd class="font-medium text-ink-900 break-words" dir="auto">' + (x[1] ? (x[2] ? x[1] : esc(x[1])) : '<span class="text-ink-400">-</span>') + '</dd></div>'; }).join('');
    $('tg-dom').classList.toggle('hidden', !!d.domain);
    ab.textContent = d.about || ''; ab.classList.toggle('hidden', !d.about); $('tg-enrich').classList.toggle('hidden', !d.domain);
  }
  function refresh(id) { var r = rowOf(id); if (!r || cur !== id) return; info(r.dataset); $('tg-dlg-name').textContent = r.dataset.name; $('tg-dlg-sub').textContent = r.dataset.sub || ''; logo($('tg-dlg-logo'), r.dataset.logo, r.dataset.name); mk.apply(); }
  $('tg-enrich').addEventListener('click', function () { var b = this, id = cur, sp = b.querySelector('span'), old = sp.textContent; if (b.disabled) return; b.disabled = true; sp.textContent = L.enOne;
    enrich(id).then(function (j) { b.disabled = false; sp.textContent = old; enrichMsg(j); if (j.ok) refresh(id); }); });
  $('tg-dom').addEventListener('submit', function (e) { e.preventDefault(); var f = this, b = f.querySelector('button'), id = cur; if (b.disabled) return; b.disabled = true;
    post({ action: 'domain', id: id, domain: f.elements.domain.value }).then(function (j) { b.disabled = false; if (!j.ok) return toast(j.error || L.err, 'error'); var r = rowOf(id); if (r) { r.dataset.domain = j.domain; r.querySelector('[data-c=dom]').textContent = j.domain; r.querySelector('[data-enrich]').hidden = false; var s = r.querySelector('[data-site]'); s.hidden = false; s.href = 'https://' + j.domain; r.dataset.q += ' ' + j.domain; } f.reset(); toast(L.domDone); if (cur === id) open(id);
      enrich(id).then(function (k) { if (k.ok) refresh(id); }); }); });
  var addp = $('tg-addp'), pf = addp.querySelector('form');
  pf.addEventListener('submit', function (e) { e.preventDefault(); var b = pf.querySelector('button'), id = cur, o = { action: 'person', id: id }; if (b.disabled) return; ['name', 'title', 'phone', 'email'].forEach(function (k) { o[k] = pf.elements[k].value.trim(); });
    if (!o.phone && !o.email) { toast(L.ppl, 'error'); pf.elements.phone.focus(); return; } b.disabled = true;
    post(o).then(function (j) { b.disabled = false; if (!j.ok) return toast(j.error || L.err, 'error'); toast(j.merged ? L.pMerged : L.pAdded); if (!known.querySelector('[data-lid="' + (+j.person.id || 0) + '"]') || cur !== id) addPpl(id, j.person); pf.reset(); addp.open = false; if (cur === id) addKnown(j.person); }); });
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
      addPpl(id, j.person); if (cur !== id) return; row.remove(); addKnown(j.person);
      var n = known.firstElementChild; n.classList.add('bg-lime-50'); setTimeout(function () { n.classList.remove('bg-lime-50'); }, 1500);
    });
  });
  if ($('tg-remove')) $('tg-remove').addEventListener('click', function () { rm([cur], L.confirmRm).then(function (ok) { if (ok) dlg.close(); }); });
  dlg.addEventListener('click', function (e) { var r = dlg.getBoundingClientRect(); if ((e.target === dlg && !(e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom)) || e.target.closest('[data-close]')) dlg.close(); });
  dlg.addEventListener('close', function () { seq++; }); // رد متأخر لا يكتب في نافذة مغلقة
  var m = /[?&]open=(\d+)/.exec(location.search); if (m) { open(m[1]); try { history.replaceState(history.state, '', location.href.replace(/([?&])open=\d+&?/, '$1').replace(/[?&]$/, '')); } catch (x) {} }
  }
  boot();
  document.addEventListener('live:swapped', boot);
})();
