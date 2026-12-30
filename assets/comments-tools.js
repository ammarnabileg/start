/* أدوات التعليقات: ردود المنشور (#40)، الأكثر تفاعلًا (#41)، سحب على هدية (#44)، إخفاء تلقائي (#39) */
(function () {
  function init() {
  var C = window.CMT; if (!C || !document.getElementById('cmp-rep')) return;
  // بيانات المنشور الحالي جوه الجزء اللي بيتبدل (عشان تتحدث لما تتنقل بين المنشورات من غير تحميل)
  try { var J = JSON.parse((document.getElementById('cmt-json') || {}).textContent || '{}'); C = Object.assign({}, C, J); window.CMT = C; } catch (e) {}
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function csrf() { var m = document.querySelector('meta[name=csrf-token]'); if (m) return m.content; var i = document.querySelector('input[name=_csrf]'); return i ? i.value : ''; }
  function post(d) {
    var fd = new FormData(); Object.keys(d).forEach(function (k) { [].concat(d[k]).forEach(function (v) { fd.append(Array.isArray(d[k]) ? k + '[]' : k, v); }); }); fd.append('_csrf', csrf());
    var q = '?p=comments' + (C.post ? '&post=' + encodeURIComponent(C.post) + '&a=' + encodeURIComponent(C.a) + (new URLSearchParams(location.search).get('n') ? '&n=' + encodeURIComponent(new URLSearchParams(location.search).get('n')) : '') : '');
    return fetch(location.pathname + q, { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) { return r.json(); });
  }
  function note(m, ok) { if (window.fxToast) fxToast(m, ok ? 'success' : 'error'); }
  function copy(t) { return navigator.clipboard && navigator.clipboard.writeText ? navigator.clipboard.writeText(t) : Promise.reject(); }
  // كل أداة بقت popover لوحدها (مفيش تابات)
  var box = document;
  /* #40 */
  var list = (C.preps || []).slice();
  function drawP() {
    var w = $('#cm-preps'); if (!w) return;
    w.innerHTML = list.length ? list.map(function (t, i) { return '<span class="inline-flex items-center gap-1 rounded-full border border-ink-200 bg-ink-50 ps-2.5 pe-1 py-1 text-xs"><button type="button" data-pi="' + i + '" class="max-w-[260px] truncate text-start" dir="auto">' + esc(t) + '</button><button type="button" data-px="' + i + '" aria-label="' + esc(C.del) + '" class="w-6 h-6 rounded-full text-ink-400 hover:bg-red-50 hover:text-red-600">✕</button></span>'; }).join('') : '<span class="text-xs text-ink-400">' + esc(C.empty) + '</span>';
  }
  function saveP(was) { // الفشل يعيد القائمة كما كانت
    post({ action: 'c_preps', list: list }).then(function (j) { if (j.ok) { list = j.list; drawP(); } else { list = was; drawP(); note(j.error || C.err); } }).catch(function () { list = was; drawP(); note(C.err); }); }
  drawP();
  if ($('#cm-preps')) $('#cm-preps').onclick = (function (e) {
    var a = e.target.closest('[data-pi]'), x = e.target.closest('[data-px]');
    if (x) { var at = +x.dataset.px; fxAsk(C.delQ, { danger: true }).then(function (ok) { if (!ok) return; var was = list.slice(); list.splice(at, 1); saveP(was); }); return; }
    if (a) { var ta = $('#replyForm textarea'); if (ta) { ta.value = ta.value.trim() ? ta.value.replace(/\s+$/, '') + '\n' + list[+a.dataset.pi] : list[+a.dataset.pi]; ta.dispatchEvent(new Event('input', { bubbles: true })); ta.focus(); } }
  });
  var pa = $('#cm-prep-add'), pin = $('#cm-prep-in');
  if (pa) { pa.onclick = function () { var v = pin.value.trim(); if (!v || list.indexOf(v) > -1) return; var was = list.slice(); list.push(v); pin.value = ''; saveP(was); }; pin.onkeydown = function (e) { if (e.key === 'Enter' && !e.isComposing) { e.preventDefault(); pa.onclick(); } }; }

  /* #41 */
  var fg = $('#cm-fans-go');
  var fgN = 0;
  if (fg) fg.onclick = function () {
    fg.disabled = true; fg.textContent = C.loading;
    post({ action: 'c_fans', fresh: fgN++ ? 1 : '' }).then(function (j) {
      fg.disabled = false; fg.textContent = C.refresh;
      if (!j.ok) return note(j.error || C.err);
      if (j.failed) note(C.fansPart.replace('%s', j.failed)); var w = $('#cm-fans'); if (!j.fans.length) { w.innerHTML = '<p class="text-xs text-ink-400 py-2">' + esc(C.noFans) + '</p>'; return; }
      w.innerHTML = j.fans.map(function (f, i) {
        var ext = 'cm:' + (f.pf || '') + ':' + f.key;
        return '<div class="flex items-center gap-2 py-1.5"><b class="w-5 text-ink-400 text-xs">' + (i + 1) + '</b><span class="flex-1 min-w-0"><b class="text-ink-900">' + esc(f.name) + '</b> <span class="text-xs text-ink-500">' + esc(C.cm.replace('%s', f.n)) + ' · ' + esc(C.onp.replace('%s', f.posts)) + (f.price ? ' · <span class="text-lime-700 font-semibold">' + esc(C.price.replace('%s', f.price)) + '</span>' : '') + '</span>' +
          (f.last ? '<span class="block text-xs text-ink-400 truncate" dir="auto">“' + esc(f.last) + '”</span>' : '') + '</span>' +
          (C.crm ? '<span data-tolead data-source="comments" data-ext="' + esc(ext) + '" data-name="' + esc(f.name) + '" data-text="' + esc(f.last) + '" data-where="⭐"><button type="button" data-go class="text-xs font-semibold text-lime-700 hover:underline inline-flex items-center gap-1">' + uic('magnet', 'w-3.5 h-3.5') + ' ' + esc(C.lead) + '</button></span>' : '') + '</div>';
      }).join('') + (j.at ? '<p class="text-xs text-ink-500 pt-1">' + esc(j.at) + '</p>' : '');
    }).catch(function () { fg.disabled = false; fg.textContent = C.refresh; note(C.err); });
  };

  /* #44 سحب عادل: شخص واحد = فرصة واحدة، عشوائية من crypto */
  var gv = $('#gv-go');
  if (gv) gv.onclick = function () {
    var kw = $('#gv-kw').value.trim().toLowerCase(), tag = $('#gv-tag').checked, n = Math.max(1, Math.min(20, +$('#gv-n').value || 1));
    var pool = (C.pool || []).filter(function (p) { return p.m.some(function (m) { var l = String(m).toLowerCase(); return (!kw || l.indexOf(kw) > -1) && (!tag || /@\S+/.test(m)); }); });
    // نص الفائز = التعليق الذي استوفى الشروط، لا أول تعليق له
    var okM = function (m) { return (!kw || String(m).toLowerCase().indexOf(kw) > -1) && (!tag || /@\S+/.test(m)); };
    var now = new Date(), at; try { at = now.toLocaleString(document.documentElement.lang === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB', { timeZone: C.tz, dateStyle: 'medium', timeStyle: 'short' }) + ' (' + C.tz + ')'; } catch (e) { at = now.toISOString(); } // توقيت الشركة لا الجهاز
    var out = $('#gv-out'); if (!pool.length) { out.innerHTML = '<p class="text-xs text-ink-400">' + esc(C.none) + '</p>'; return; }
    var a = pool.slice(), win = [];
    for (var i = 0; i < n && a.length; i++) { var r = new Uint32Array(1), lim = Math.floor(4294967296 / a.length) * a.length; do { crypto.getRandomValues(r); } while (r[0] >= lim); /* بلا انحياز */ win.push(a.splice(r[0] % a.length, 1)[0]); }
    out.innerHTML = '<div class="rounded-xl border border-lime-200 bg-lime-50 p-3"><div class="text-xs text-lime-800 mb-1 flex items-center gap-1">' + uic('trophy', 'w-4 h-4') + ' ' + esc(win.length > 1 ? C.wins : C.win) + ' · ' + esc(C.of.replace('%s', pool.length)) + ' · <bdi>' + esc(at) + '</bdi></div>' +
      win.map(function (w) { return '<div class="font-semibold text-ink-900">' + esc(w.n) + ' <span class="text-xs font-normal text-ink-500" dir="auto">“' + esc(w.m.filter(okM)[0] || '') + '”</span></div>'; }).join('') + (win.length < n ? '<p class="text-xs text-amber-700 mt-1">' + esc(C.few) + '</p>' : '') + (C.part ? '<p class="text-xs text-amber-700 mt-1">' + esc(C.partNote.replace('%s', C.loaded)) + '</p>' : '') + '<button type="button" id="gv-copy" class="link text-xs mt-2">' + esc(C.copyWin) + '</button></div>';
    $('#gv-copy').onclick = function () { copy(win.map(function (w, i) { return (i + 1) + '. ' + w.n; }).join('\n') + '\n' + C.of.replace('%s', pool.length) + ' · ' + at).then(function () { note(C.copied, true); }).catch(function () { note(C.copyFail); }); };
  };

  /* #39 */
  var ss = $('#sp-save'), sr = $('#sp-run');
  function cfg(a) { return { action: a, on: $('#sp-on').checked ? 1 : '', links: $('#sp-links').checked ? 1 : '', words: $('#sp-words').value }; }
  if (ss) ss.onclick = function () { post(cfg('c_spamcfg')).then(function (j) { note(j.ok ? C.saved : (j.error || C.err), j.ok); }).catch(function () { note(C.err); }); };
  if (sr) sr.onclick = function () {
    fxAsk(C.confirmRun, { danger: true, ok: sr.textContent.trim() }).then(function (ok) {
      if (!ok) return; sr.disabled = true;
      post(cfg('c_spamrun')).then(function (j) { sr.disabled = false; note(j.ok ? C.hidden.replace('%s', j.done) : (j.error || C.err), j.ok); if (j.ok && j.done) setTimeout(function () { location.reload(); }, 900); }).catch(function () { sr.disabled = false; note(C.err); });
    });
  };
  }
  init();
  document.addEventListener('live:swapped', init);
})();
