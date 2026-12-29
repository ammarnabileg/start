// العملاء المحتملين: حالة كل عميل وقيمة الصفقة (حفظ تلقائي)، تواصل سريع، بحث وفلترة، فلترة بالحملة
(function () {
  var X = window.LDX; if (!X || document.body.dataset.ldUx) return; document.body.dataset.ldUx = '1';
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var rows = $$('.ld-row'), stage = '', camp = null, // '' حملة غير معروفة، null بلا فلتر
     q = $('#ld-q');
  var toast = function (m, k) { (window.aiToast || function () {})(m, k); };
  var tone = { new: 'bg-brand-50 text-brand-700', contacted: 'bg-cyan-50 text-cyan-800', qualified: 'bg-amber-50 text-amber-800', converted: 'bg-lime-100 text-lime-800', lost: 'bg-ink-100 text-ink-500' };

  var rtf = null; try { rtf = new Intl.RelativeTimeFormat(document.documentElement.lang === 'ar' ? 'ar-u-nu-latn' : 'en', { numeric: 'auto' }); } catch (e) {}
  function ago(n, u, alt) { return rtf ? rtf.format(-n, u) : alt.replace('%s', n); } // «قبل 3 أيام» لا «3 يوم»
  // ---- وقت نسبي + "جديد النهارده"
  rows.forEach(function (r) {
    var t = Date.parse(r.dataset.t); if (!t) return; var m = Math.max(0, Math.round((Date.now() - t) / 6e4)), s = m < 1 ? X.now : m < 60 ? ago(m, 'minute', X.ago.m) : m < 1440 ? ago(Math.round(m / 60), 'hour', X.ago.h) : ago(Math.round(m / 1440), 'day', X.ago.d);
    var head = $('.text-xs.text-ink-500.flex', r) || r; head.insertAdjacentHTML('beforeend', '<span class="text-ink-500" title="' + esc(new Date(t).toLocaleString(document.documentElement.lang)) + '">' + esc(s) + '</span>');
    if (m < 1440) $('.font-semibold', r).insertAdjacentHTML('beforeend', ' <span class="ld-new text-[11px] rounded bg-lime-100 text-lime-800 px-1.5 py-0.5 align-middle">' + esc(X.fresh) + '</span>');
  });

  // ---- تواصل سريع
  rows.forEach(function (r) {
    var raw = r.dataset.phoneRaw || '', num = raw && window.phoneCheck ? window.phoneCheck(raw) : null, acts = $('.ld-acts', r), mail = r.dataset.mail || ''; // كان يقرأ نص خانة أخرى إن لم يوجد بريد
   
    var e164 = num || (/^\+\d{8,15}$/.test(raw.replace(/[\s()-]/g, '')) ? raw.replace(/[\s()-]/g, '') : ''); // رقم محلي بلا رمز دولة قد يفتح واتساب شخص آخر
   
    var btn = function (href, label, icon, extra) { return '<a href="' + esc(href) + '" ' + (extra || '') + ' class="tb h-9 px-2.5 text-xs gap-1" title="' + esc(label) + '" aria-label="' + esc(label) + '">' + icon + '<span class="hidden xl:inline">' + esc(label) + '</span></a>'; };
    var h = '';
    var land = false; try { var pp = window.libphonenumber && libphonenumber.parsePhoneNumberFromString(e164); land = !!pp && ['FIXED_LINE', 'TOLL_FREE'].indexOf(pp.getType()) >= 0; } catch (er) {}
    if (e164) {
      if (!land) h += btn('https://wa.me/' + e164.replace(/\D/g, ''), X.wa, '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 00-8.6 15.1L2 22l5-1.3A10 10 0 1012 2zm5.3 14.2c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .3-3.4-.7-2.9-1.2-4.7-4.1-4.8-4.3-.1-.2-1.2-1.6-1.2-3s.7-2.1 1-2.4c.3-.3.6-.3.8-.3h.6c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .5l-.4.6-.4.4c-.1.1-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.2 1 2.1 1.3 2.4 1.5.3.1.5.1.6-.1l.9-1c.2-.3.4-.2.6-.1l1.9.9c.3.1.5.2.5.3.1.2.1.7-.1 1.3z"/></svg>', 'target="_blank" rel="noopener"');
      h += btn('tel:' + e164, X.call, '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2"/></svg>');
      h += '<button type="button" class="ld-copy tb h-9 px-2.5 text-xs" data-v="' + esc(e164) + '" title="' + esc(X.copy) + '" aria-label="' + esc(X.copy) + '">' + (window.uic ? uic('copy', 'w-4 h-4') : '⧉') + '</button>';
      var ph = $('.ld-ph', r); if (ph && num) ph.textContent = num;
    }
    if (/@/.test(mail)) h += btn('mailto:' + mail.trim(), X.mail, '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>');
    acts.innerHTML = h;
  });
  document.addEventListener('click', function (e) {
    var c = e.target.closest('.ld-copy'); if (!c) return;
    (navigator.clipboard ? navigator.clipboard.writeText(c.dataset.v) : Promise.reject()).then(function () { toast(X.copied, 'ok'); }).catch(function () { var t = document.createElement('textarea'); t.value = c.dataset.v; document.body.appendChild(t); t.select(); var ok = document.execCommand('copy'); t.remove(); toast(ok ? X.copied : c.dataset.v, ok ? 'ok' : 'err'); });
  });

  // ---- حالة العميل + قيمة الصفقة + ملاحظة: حفظ تلقائي
  function paintStage(r) { var s = $('.ld-stage', r); s.className = 'ld-stage input !mt-0 !h-9 !py-0 !w-auto text-sm font-medium border-0 ' + (tone[s.value] || ''); r.dataset.stage = s.value; $$('.ld-val,.ld-cur', r).forEach(function (x) { x.classList.toggle('hidden', s.value !== 'converted'); }); }
  var timers = {}, pend = {}, lost = {}; // lost: طلب لم يصل رده. يُعاد كما هو قبل أي تعديل بعده، فيعرف الخادم أنه ليس تعديل زميل
  function mark(r, t, bad) { var s = $('.ld-sv', r); if (s) { s.textContent = t; s.style.color = bad ? 'rgb(var(--red-700, 185 28 28))' : ''; } }
  function save(r, wait) {
    var id = r.dataset.id; if (pend[id] === 'dead') { mark(r, X.unsaved, true); return; }
    mark(r, X.saving); if (pend[id] === 'run' || pend[id] === 'again') { pend[id] = 'again'; return; }
    clearTimeout(timers[id]); pend[id] = 'wait'; timers[id] = setTimeout(function () { send(r); }, wait == null ? 700 : wait);
  }
  // طلب واحد لكل عميل في كل مرة، والتعديل أثناءه يُرسل بعده بالنسخة الجديدة
  function send(r, tries) {
    var id = r.dataset.id, fd = lost[id]; if (!tries) pend[id] = fd ? 'again' : 'run';
    if (!fd) { fd = new FormData(); fd.append('_csrf', X.csrf); fd.append('action', 'lead_save'); fd.append('lead_id', id); fd.append('rev', r.dataset.rev);
      fd.append('stage', $('.ld-stage', r).value); fd.append('value', $('.ld-val', r).value); fd.append('note', $('.ld-note', r).value); }
    fetch(X.url, { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true }).then(function (x) { return x.json(); }).then(function (j) {
      delete lost[id];
      if (j.ok) { r.dataset.rev = j.rev; var cu = $('.ld-cur', r); if (cu && j.cur) cu.textContent = j.cur; if (pend[id] === 'again') return send(r); delete pend[id]; mark(r, X.saved); drawChips(); return; }
      if (pend[id] === 'again' && !j.conflict) return send(r);
      pend[id] = j.conflict ? 'dead' : 'err'; mark(r, X.unsaved, true); toast(j.error || X.err, 'err'); if (j.field === 'value') { $('.ld-val', r).classList.remove('hidden'); $('.ld-val', r).focus(); }
    }).catch(function () { lost[id] = fd; if ((tries || 0) < 2) { timers[id] = setTimeout(function () { send(r, (tries || 0) + 1); }, 3000); return; } pend[id] = 'err'; mark(r, X.unsaved, true); toast(X.err, 'err'); });
  }
  window.addEventListener('beforeunload', function (e) { if (Object.keys(pend).length) { e.preventDefault(); e.returnValue = ''; } }); // ومنها الصف المتعارض: آخر ما كُتب فيه لم يُحفظ
  function imp() {
    var o = $('#ld-imp'), bad = function (m) { if (!o) { toast(m, 'err'); return; } o.textContent = m + ' '; var b = document.createElement('button'); b.type = 'button'; b.className = 'link font-semibold'; b.textContent = X.retry; b.onclick = function () { b.disabled = true; imp(); }; o.appendChild(b); };
    var fi = new FormData(); fi.append('_csrf', X.csrf); fi.append('action', 'import');
    fetch(X.url, { method: 'POST', body: fi, credentials: 'same-origin' }).then(function (x) { return x.json(); }).then(function (j) { if (!j.ok) bad(j.error || X.impErr); else if (o && (j.n || $('button', o))) o.textContent = X.impN.replace('%s', j.n); }).catch(function () { bad(X.impErr); });
  }
  if (X.imp) imp();
  rows.forEach(function (r) {
    paintStage(r);
    $('.ld-stage', r).addEventListener('change', function () { paintStage(r); save(r, 0); if (this.value === 'converted') $('.ld-val', r).focus(); });
    $('.ld-val', r).addEventListener('input', function () { save(r); });
    $('.ld-note', r).addEventListener('input', function () { save(r); });
    var an = $('.ld-addn', r); if (an) an.addEventListener('click', function () { var n = $('.ld-note', r); n.hidden = false; an.remove(); n.focus(); });
  });

  // ---- فلترة: بحث + حالة + حملة
  var chips = $('#ld-chips');
  function apply() {
    var v = q ? q.value.trim().toLowerCase() : '', n = 0;
    rows.forEach(function (r) { var ok = (!stage || r.dataset.stage === stage) && (camp === null || r.dataset.camp === camp) && (!v || r.dataset.q.indexOf(v) >= 0 || (r.dataset.phoneRaw || '').replace(/\D/g, '').indexOf(v.replace(/[٠-٩]/g, function (c) { return c.charCodeAt(0) - 1632; }).replace(/\D/g, '').replace(/^0+/, '') || '§') >= 0); r.style.display = ok ? '' : 'none'; if (ok) n++; });
    var c = $('#ld-count'); if (c) c.textContent = n;
    var e = $('#ld-empty'); if (!e && rows.length) { e = document.createElement('p'); e.id = 'ld-empty'; e.className = 'p-6 text-sm text-ink-500 text-center'; rows[rows.length - 1].parentNode.appendChild(e); } if (e) { e.textContent = (n === 0 && camp !== null && X.campEmpty) ? X.campEmpty : X.empty; e.hidden = n > 0; }
  }
  function drawChips() {
    if (!chips) return; var cnt = {}; rows.forEach(function (r) { cnt[r.dataset.stage] = (cnt[r.dataset.stage] || 0) + 1; });
    chips.innerHTML = [['', X.all, rows.length]].concat(Object.keys(X.stages).map(function (k) { return [k, X.stages[k], cnt[k] || 0]; })).map(function (c) {
      return '<button type="button" aria-pressed="' + (c[0] === stage) + '" data-s="' + c[0] + '" class="ld-chip rounded-full text-xs px-2.5 py-1 border ' + (c[0] === stage ? 'bg-brand-600 text-white border-brand-600' : 'border-ink-200 text-ink-700 hover:bg-ink-50') + '">' + esc(c[1]) + ' <span class="opacity-70">' + c[2] + '</span></button>';
    }).join('') + (camp !== null ? '<span class="ms-auto inline-flex items-center gap-2 text-xs rounded-full bg-amber-50 text-amber-800 px-2.5 py-1">' + esc(X.filterCamp) + ' <button type="button" id="ld-camp-x" class="font-semibold underline">' + esc(X.clear) + '</button></span>' : '');
  }
  if (chips) chips.addEventListener('click', function (e) { var b = e.target.closest('[data-s]'); if (b) { stage = b.dataset.s; drawChips(); apply(); } if (e.target.id === 'ld-camp-x') { camp = null; drawChips(); apply(); hl(); } });
  var all = $('#ld-all'), allU = all ? all.getAttribute('href') : ''; // خارج هذه الصفحة: القائمة الموحدة بالكلمة نفسها
  if (q) q.addEventListener('input', function () { apply(); if (all) { var v = q.value.trim(); all.hidden = !v; all.href = allU + (allU.indexOf('?') < 0 ? '?' : '&') + 'q=' + encodeURIComponent(v); } });
  function hl() { $$('.ld-arow').forEach(function (r) { var on = camp !== null && r.dataset.camp === camp, b = $('.ld-cf', r); r.classList.toggle('bg-brand-50', on); if (b) b.setAttribute('aria-pressed', on); }); }
  $$('.ld-arow').forEach(function (r) { var b = $('.ld-cf', r); if (b) b.addEventListener('click', function () { camp = camp === r.dataset.camp ? null : r.dataset.camp; drawChips(); apply(); hl(); var f = rows.filter(function (x) { return x.style.display !== 'none'; })[0]; if (f) f.scrollIntoView({ behavior: 'smooth', block: 'center' }); }); });
  drawChips();

  document.addEventListener('keydown', function (e) {
    if (/INPUT|TEXTAREA|SELECT/.test(e.target.tagName) || e.ctrlKey || e.metaKey || e.altKey) return;
    if (e.key === '/' && q) { e.preventDefault(); q.focus(); }
  });
})();
