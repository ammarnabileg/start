/* الجماهير: سلّم الجماهير (دافي ← مشابه ← واسع) باقتراح الخطوة الجاية بضغطة، حجم حقيقي بمقياس لوغاريتمي وحكم عليه،
   "اعمل مشابه منه" من أي جمهور، ترتيب، وفورم بأشرطة للأيام ونسبة المشابه وكروت للحساب */
(function () {
  var U = window.AUDU; if (!U) return; var form = document.getElementById('audForm'), rows = [].slice.call(document.querySelectorAll('.aud-row')); var mk = document.getElementById('px-card'); if (!mk || mk.dataset.audUi) return; mk.dataset.audUi = '1';
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-5 h-5') : ''; }
  function f(s) { var a = [].slice.call(arguments, 1); return String(s).replace(/%s/g, function () { return a.shift(); }); }
  function fire(el) { el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); }
  function short(n) { n = +n || 0; return n >= 1e6 ? (n / 1e6).toFixed(n >= 1e7 ? 0 : 1) + 'M' : n >= 1e3 ? Math.round(n / 1e3) + 'K' : String(n); }
  var TI = { meta_engagement: ['heart', '#078A4C', 'warm'], engagement: ['heart', '#078A4C', 'warm'], website: ['globe', '#078A4C', 'warm'], website_retargeting: ['globe', '#078A4C', 'warm'], customer_list: ['users', '#147A4D', 'warm'], company_list: ['building', '#D97706', 'warm'], tiktok_engagement: ['heart', '#078A4C', 'warm'], pinterest_engagement: ['heart', '#078A4C', 'warm'], lookalike: ['layers', '#2563EB', 'look'], saved_targeting: ['target', '#d97706', 'broad'] };
  var A = (U.list || []).map(function (a) { return { id: a.id, name: a.name, type: a.type, size: +a.size || 0, status: a.status || '' }; });
  function fit(n) { return n < 1000 ? ['bad', U.fSmall] : n < 20000 ? ['niche', U.fNiche] : n < 2e6 ? ['good', U.fGood] : ['broad', U.fBroad]; }

  /* ---------- الصفوف ---------- */
  var byId = {}; A.forEach(function (a) { byId[a.id] = a; }); // بالمعرّف لا بالترتيب
  rows.forEach(function (r, i) { var a = byId[r.dataset.id] || A[i]; r._a = a; if (!a) return; var t = TI[a.type] || ['dots', '#5C6862'], fz = fit(a.size); r.classList.add('aud2');
    r.insertAdjacentHTML('afterbegin', '<span class="aud-ic" style="--c:' + t[1] + '">' + ic(t[0]) + '</span>');
    var bar = r.querySelector('.aud-bar'); if (bar) { var pct = a.size > 0 ? Math.min(100, Math.max(4, Math.log10(a.size) / 7.5 * 100)) : 0; bar.dataset.w = pct; bar.style.width = pct + '%'; bar.parentNode.title = f(U.people, a.size.toLocaleString('en-US')); }
    var meta = r.querySelector('.flex-1'); if (meta && a.size) meta.insertAdjacentHTML('beforeend', '<span class="aud-fit ' + fz[0] + '">' + esc(short(a.size)) + ' · ' + esc(fz[1]) + '</span>');
    var act = document.createElement('div'); act.className = 'flex flex-wrap items-center gap-1';
    act.innerHTML = (U.canLook && a.type !== 'lookalike' && a.type !== 'saved_targeting' && ['too_small', 'error', 'expired'].indexOf(a.status) < 0 && a.id ? '<button type="button" class="aud-act" data-look="' + esc(a.id) + '">' + ic('layers', 'w-4 h-4') + esc(U.makeLook) + '</button>' : '') + (a.id ? '<button type="button" class="aud-act ghost" data-cp="' + esc(a.id) + '" title="' + esc(U.copyId) + '" aria-label="' + esc(U.copyId) + '">' + ic('copy', 'w-4 h-4') + '</button>' : '');
    ['[data-aud-unsub]', '[data-aud-add]', '[data-aud-camp]'].forEach(function (s) { var x = r.querySelector(s); if (x) act.prepend(x); });
    var del = r.querySelector('[data-aud-del]'); if (del) { del.before(act); act.appendChild(del); var db = del.querySelector('button'); db.className = 'aud-act ghost danger'; db.innerHTML = ic('trash', 'w-4 h-4'); db.title = U.del; } else r.appendChild(act); });
  document.addEventListener('click', function (e) { if (!mk.isConnected) return; var b = e.target.closest('[data-cp]'); if (b) { var bad = function () { fxToast(f(U.copyErr, b0), 'error'); }, b0 = b.dataset.cp; if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(b0).then(function () { fxToast(U.copied, 'success'); }, bad); else bad(); }
    b = e.target.closest('[data-aud-add]'); if (b && window.audAdd) { var ar = b.closest('.aud-row'); audAdd(ar.dataset.id, (ar._a || {}).name || '', b.dataset.audAdd === 'co'); return; }
    b = e.target.closest('[data-look]'); if (b) prefill('lookalike', { source_audience: b.dataset.look, name: f(U.lookName, (A.filter(function (x) { return x.id === b.dataset.look; })[0] || {}).name || '') }); });
  // تصدير ما يظهر بعد البحث والتصفية
  var cx = document.getElementById('aud-csv'); if (cx) cx.addEventListener('click', function () { var q0 = document.getElementById('aud-q'), all = !q0.value && !new URLSearchParams(location.search).get('at');
    var c = function (v) { v = String(v == null ? '' : v); if (/^[=+\-@\t]/.test(v)) v = "'" + v; return '"' + v.replace(/"/g, '""') + '"'; };
    var L = [U.csv].concat(rows.filter(function (r) { return all || !r.dataset.off; }).map(function (r) { var a = r._a || {}, s = r.querySelector('.st'); return [a.name, r.dataset.tl, s ? s.textContent.trim() : '', a.size || '', a.id]; }));
    var u = URL.createObjectURL(new Blob(['\uFEFF' + L.map(function (x) { return x.map(c).join(','); }).join('\r\n')], { type: 'text/csv;charset=utf-8' })), k = document.createElement('a'); k.href = u; k.download = U.csvN + '.csv'; document.body.appendChild(k); k.click(); k.remove(); setTimeout(function () { URL.revokeObjectURL(u); }, 2000); });
  // ترتيب
  var head = document.getElementById('aud-q'); if (head && rows.length > 1) { var so = document.createElement('select'); so.className = 'input !mt-0 !py-1.5 !h-9 text-sm !w-auto'; so.setAttribute('aria-label', U.sortL); so.innerHTML = '<option value="">' + esc(U.sortDef) + '</option><option value="size">' + esc(U.sortSize) + '</option><option value="name">' + esc(U.sortName) + '</option>'; head.before(so);
    so.addEventListener('change', function () { var list = rows.slice(), par = rows[0].parentNode, empty = document.getElementById('aud-empty');
      if (so.value === 'size') list.sort(function (x, y) { return ((y._a || {}).size || 0) - ((x._a || {}).size || 0); }); else if (so.value === 'name') list.sort(function (x, y) { return ((x._a || {}).name || '').localeCompare((y._a || {}).name || '', 'ar'); });
      list.forEach(function (r) { par.insertBefore(r, empty); }); document.dispatchEvent(new Event('aud:sort')); }); }

  /* ---------- سلّم الجماهير ---------- */
  var host = document.querySelector('.aud-wrap');
  if (host && form) { var warm = A.filter(function (a) { return (TI[a.type] || [])[2] === 'warm' && a.status !== 'too_small'; }), look = A.filter(function (a) { return a.type === 'lookalike'; }), broad = A.filter(function (a) { return a.type === 'saved_targeting'; });
    var big = warm.slice().sort(function (x, y) { return y.size - x.size; })[0], next;
    if (!warm.length) next = [U.nWarm, 'warm']; else if (!look.length && U.canLook) next = [f(U.nLook, big.name), 'look', big.id]; else next = [U.nScale, 'scale'];
    var tier = function (k, label, d, list, c) { return '<div class="aud-tier' + (list.length ? ' has' : '') + '" style="--c:' + c + '"><b>' + esc(label) + '</b><small>' + esc(d) + '</small><span>' + (list.length ? esc(document.documentElement.lang === 'ar' ? (list.length === 1 ? 'جمهور واحد' : list.length === 2 ? 'جمهوران' : list.length <= 10 ? list.length + ' جماهير' : list.length + ' جمهورًا') : list.length + (list.length === 1 ? ' audience' : ' audiences')) : esc(U.none)) + '</span></div>'; };
    var lad = document.createElement('section'); lad.className = 'aud-lad';
    lad.innerHTML = '<div class="flex flex-wrap items-center gap-2 mb-3"><b class="text-ink-900">' + ic('layers', 'w-4 h-4 inline') + ' ' + esc(U.ladT) + '</b><small class="text-xs text-ink-500">' + esc(U.ladD) + '</small></div><div class="aud-tiers">' +
      tier('warm', U.tWarm, U.tWarmD, warm, '#078A4C') + '<i aria-hidden="true">' + (document.documentElement.dir === 'rtl' ? '←' : '→') + '</i>' + tier('look', U.tLook, U.tLookD, look, '#2563EB') + '<i aria-hidden="true">' + (document.documentElement.dir === 'rtl' ? '←' : '→') + '</i>' + tier('broad', U.tBroad, U.tBroadD, broad, '#d97706') + '</div>' +
      '<div class="aud-next"><span>' + ic('spark', 'w-4 h-4') + '</span><p>' + esc(next[0]) + '</p>' + (next[1] === 'look' ? '<button type="button" class="btn-primary !py-1.5 !text-xs" data-look="' + esc(next[2]) + '">' + esc(U.doIt) + '</button>' : next[1] === 'warm' ? '<button type="button" class="btn-primary !py-1.5 !text-xs" data-warm>' + esc(U.doIt) + '</button>' : '<a class="btn-ghost !py-1.5 !text-xs" href="' + esc(U.builder) + '">' + esc(U.toBuilder) + '</a>') + '</div>';
    host.before(lad); lad.addEventListener('click', function (e) { if (e.target.closest('[data-warm]')) prefill(U.warmType || (U.isMeta ? 'meta_engagement' : 'website'), { name: U.warmName, days: '90' }); }); }

  /* ---------- الفورم ---------- */
  function prefill(type, vals) { if (!form) return; var t = form.querySelector('#audType'); if (![].some.call(t.options, function (o) { return o.value === type; })) return; t.value = type; fire(t);
    var cards = document.querySelectorAll('#aud-types button'); cards.forEach(function (b) { b.click && b.dataset.v === type && b.click(); });
    Object.keys(vals || {}).forEach(function (k) { var el = form.elements[k]; if (el) { el.value = vals[k]; fire(el); } });
    var sec = document.getElementById('aud-new'); if (!sec || !form) return; if (window.audOpen) audOpen(); form.elements.name.focus(); }
  if (form) {
    var days = form.elements.days; if (days && days.tagName === 'INPUT') { var w = document.createElement('div'); w.className = 'aud-sl'; days.after(w); days.classList.add('abx-hide');
      w.innerHTML = '<div class="flex items-center justify-between"><input type="range" min="1" max="' + U.maxDays + '" aria-label="' + esc(U.daysL) + '" value="' + (+days.value || 30) + '" class="flex-1 accent-brand-600"><b class="w-16 text-end tabular-nums"></b></div><div class="abx-quick">' + [7, 30, 90, 180].map(function (d) { return '<button type="button" data-d="' + d + '">' + esc(f(U.dN, d)) + '</button>'; }).join('') + '</div>';
      var r = w.querySelector('input'), lb = w.querySelector('b'), sync = function (v) { days.value = v; r.value = v; lb.textContent = f(U.dN, v); if (+days.value !== +v) days.value = v; }; form.querySelector('#audType').addEventListener('change', function () { var m = (U.maxBy || {})[this.value]; if (!m) return; r.max = days.max = m; if (+days.value > m) sync(m); }); days.addEventListener('change', function () { r.value = days.value; lb.textContent = f(U.dN, days.value); });
      r.addEventListener('input', function () { sync(r.value); }); w.addEventListener('click', function (e) { var b = e.target.closest('[data-d]'); if (b) sync(b.dataset.d); }); lb.textContent = f(U.dN, r.value); }
    var ra = form.elements.ratio; if (ra) { var w2 = document.createElement('div'); w2.className = 'aud-sl col-span-full'; var cell = ra.closest('div'); cell.after(w2); cell.classList.add('abx-hide');
      w2.innerHTML = '<div class="flex items-center justify-between text-xs text-ink-500 mb-1"><span>' + esc(U.precise) + '</span><b class="text-sm text-ink-900 tabular-nums"></b><span>' + esc(U.wide) + '</span></div><input type="range" min="1" max="' + U.maxRatio + '" aria-label="' + esc(U.ratioL) + '" value="' + (+ra.value || 1) + '" class="w-full accent-brand-600"><p class="text-[11px] text-ink-500 mt-1"></p>';
      var r2 = w2.querySelector('input'), b2 = w2.querySelector('b'), p2 = w2.querySelector('p'), s2 = function () { ra.value = r2.value; b2.textContent = r2.value + '%'; p2.textContent = +r2.value <= 2 ? U.rTip1 : +r2.value <= 5 ? U.rTip2 : +r2.value <= 10 ? U.rTip3 : U.rTip4; }; ra.addEventListener('change', function () { if (r2.value !== ra.value) { r2.value = ra.value; s2(); } });
      r2.addEventListener('input', s2); s2(); }
  }
  var api = function (v) { var fd = new FormData(); Object.keys(v).forEach(function (k) { fd.append(k, v[k]); }); fd.append('t', mk.dataset.t || ''); var k0 = document.querySelector('input[name=_csrf]'); if (k0) fd.append('_csrf', k0.value);
    return fetch(location.pathname + '?p=ad_audiences', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } }).then(function (r) { return r.json(); }); };
  // تحقق من وصول الزيارات، ونسخ رقم البيكسل
  mk.addEventListener('click', function (e) { var b = e.target.closest('[data-px-id]'); if (b) { var id = b.textContent.trim(), no = function () { fxToast(f(U.copyErr, id), 'error'); }; if (navigator.clipboard) navigator.clipboard.writeText(id).then(function () { fxToast(U.copied, 'success'); }, no); else no(); return; }
    b = e.target.closest('[data-px-check]'); if (!b) return; var o = b.textContent, l = b.closest('[data-px]').querySelector('[data-px-last]'); b.disabled = true; b.textContent = U.chk; l.setAttribute('role', 'status');
    api({ action: 'pixel_check', tag: b.dataset.pxCheck }).then(function (d) { if (d.ok) { l.textContent = d.text; l.classList.toggle('text-amber-700', !d.fired); } else fxToast(d.error, 'error'); }).catch(function () { fxToast(U.chkErr, 'error'); }).then(function () { b.disabled = false; b.textContent = o; }); });
  if (form) {
    // اسم مقترح يتغير مع النوع ما لم يكتب المستخدم اسمًا
    var nm = form.elements.name, ty = form.elements.type, sg = '', suggest = function () { if (form.elements.action.value !== 'create' || (nm.value && nm.value !== sg)) return; var b = (U.sug || {})[ty.value]; if (!b) return; sg = nm.value = b + ' ' + U.sugD; }; ty.addEventListener('change', suggest); suggest();
    // اختيار الحملات بالاسم بدل كتابة أرقامها
    var pk = form.querySelector('[data-pick]'), box = form.querySelector('[data-pick-box]'), ta = form.elements.eng_ids, srcS = form.querySelector('[data-eng-src], [name=pin_by]'), camps = null;
    if (pk && ta) { var needs = function () { return ['ORGANIZATION_PAGES', 'business_account', 'engagementDomains', 'pinIds'].indexOf(srcS.value) < 0; }, vis = function () { var y = needs(); pk.hidden = !y; if (!y) box.hidden = true; var nt = form.querySelector('[data-pick-not]'); if (nt) nt.hidden = y; }; srcS.addEventListener('change', function () { ta.value = ''; vis(); }); vis();
      var have = function () { return ta.value.split(/[\s,;]+/).filter(Boolean); }, draw = function () { var h = have(); box.innerHTML = !camps.length ? '<p class="text-xs text-ink-600 mt-1">' + esc(U.pNone) + '</p>' : '<input type="search" class="input !py-1.5 text-sm mt-2" placeholder="' + esc(U.pQ) + '" aria-label="' + esc(U.pQ) + '"><div class="max-h-48 overflow-auto rounded-xl border border-ink-200 mt-2 divide-y divide-ink-100">' + camps.map(function (c) { return '<label class="flex items-center gap-2 px-3 py-2 text-sm cursor-pointer"><input type="checkbox" value="' + esc(c[0]) + '"' + (h.indexOf(c[0]) >= 0 ? ' checked' : '') + '><span class="min-w-0 break-words" dir="auto">' + esc(c[1]) + '</span></label>'; }).join('') + '</div>'; };
      pk.addEventListener('click', function () { box.hidden = !box.hidden; if (box.hidden) return; if (camps) return draw(); box.innerHTML = '<p class="text-xs text-ink-600 mt-1" role="status">' + esc(U.pLoad) + '</p>'; api({ action: 'camps' }).then(function (d) { if (!d.ok) throw new Error(d.error); camps = d.list; draw(); }).catch(function (x) { box.innerHTML = '<p class="text-xs text-amber-800 mt-1" role="alert">' + esc(U.pErr) + '</p>'; }); });
      box.addEventListener('change', function (e) { if (e.target.type !== 'checkbox') return; var h = have().filter(function (x) { return x !== e.target.value; }); if (e.target.checked) h.push(e.target.value); ta.value = h.join('\n'); });
      box.addEventListener('input', function (e) { if (e.target.type !== 'search') return; e.stopPropagation(); var v = e.target.value.toLowerCase(); box.querySelectorAll('label').forEach(function (l) { l.hidden = l.style.display = l.textContent.toLowerCase().indexOf(v) < 0 ? 'none' : ''; }); }); }
  }
  // بعد رفض الطلب: يعود النموذج بما كُتب فيه
  if (form && U.old && U.old.type) { var ov = {}; Object.keys(U.old).forEach(function (k) { if (['type', 't', 'w'].indexOf(k) < 0) ov[k] = U.old[k]; }); setTimeout(function () { prefill(U.old.type, ov); }, 0); }
})();
