/* Ctrl+K: بحث في الصفحات والإجراءات والعملاء - بحث نصي عادي، من غير ذكاء اصطناعي */
(function () {
  var C = window.CK; if (!C) return;
  var box = document.getElementById('ck'), inp = document.getElementById('ck-in'), list = document.getElementById('ck-list'), items = [], idx = 0, tmr = null, seq = 0, last = null, ctl = null;
  // الأخيرة لكل شركة وحدها: لا يظهر عميل شركة في بحث شركة أخرى على المتصفح نفسه
  var RK = 'ck-recent-' + ((document.querySelector('meta[name=ws-id]') || {}).content || (window.WS_ID || '0'));
  try { localStorage.removeItem('ck-recent'); } catch (e) {}
  inp.setAttribute('role', 'combobox'); inp.setAttribute('aria-controls', 'ck-list'); inp.setAttribute('aria-autocomplete', 'list'); inp.setAttribute('aria-expanded', 'false'); inp.setAttribute('aria-label', inp.placeholder); inp.maxLength = 80; list.setAttribute('role', 'listbox'); var dg = inp.closest('[role=dialog]'); if (dg) dg.setAttribute('aria-modal', 'true');
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  // تطبيع عربي بسيط: أ/إ/آ → ا، ة → ه، ى → ي، ومن غير تشكيل
  function norm(s) { return String(s || '').toLowerCase().replace(/[ً-ْـ]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي'); }
  function score(t, q) { t = norm(t); if (!q) return 1; if (t.indexOf(q) === 0) return 3; if (t.indexOf(' ' + q) > -1) return 2; if (t.indexOf(q) > -1) return 1; var i = 0; for (var j = 0; j < t.length && i < q.length; j++) if (t[j] === q[i]) i++; return i === q.length ? 0.5 : 0; }
  // المرادفات واسم الصفحة باللغة الأخرى: بداية كلمة، لا حروف متفرقة
  function wsc(x, q) { x = norm(x); return (q.length > 1 && x.split(/\s+/).some(function (w) { return w.indexOf(q) === 0 || 'ال' + w === q; })) || (q.length > 3 && x.indexOf(q) > -1) ? 1 : 0; }
  function recent() { try { return JSON.parse(localStorage.getItem(RK) || '[]') || []; } catch (e) { return []; } }
  function remember(it) { try { var r = recent().filter(function (x) { return x.u !== it.u; }); r.unshift({ l: it.l, u: it.u, g: it.g || '' }); localStorage.setItem(RK, JSON.stringify(r.slice(0, 5))); } catch (e) {} }
  // «آخر ما عملت عليه» في الرئيسية: آخر 5 عناصر فُتحت، لكل شركة ومستخدم في هذا المتصفح وحده
  var LK = 'last-open-' + RK.slice(10) + '-' + (C.uid || 0);
  window.lastOpen = function (l, u, g) { l = String(l || '').replace(/\s+/g, ' ').trim().slice(0, 90); if (!l || !/^index\.php\?/.test(u)) return; try { var r = (JSON.parse(localStorage.getItem(LK) || '[]') || []).filter(function (x) { return x.u !== u; }); r.unshift({ l: l, u: u, g: g }); localStorage.setItem(LK, JSON.stringify(r.slice(0, 5))); } catch (e) {} };
  var lo = document.querySelector('[data-last]'); if (lo) lastOpen(lo.dataset.last, lo.dataset.lastU, lo.dataset.lastG);
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[data-last-l],.t-name'); if (!a) return; var w = a.closest('[data-mk-row]'), id = a.href ? (/[?&]id=(\d+)/.exec(a.href) || [])[1] : w && (/^\{"id":(\d+)/.exec(w.dataset.j || '') || [])[1];
    if (id) { var c = a.cloneNode(true); c.querySelectorAll('.t-tag').forEach(function (x) { x.remove(); }); lastOpen(a.dataset.lastL || c.textContent, 'index.php?p=tender&id=' + id, 'tender'); }
  }, true);
  function icon(d) { return '<svg class="w-4 h-4 shrink-0 text-ink-400" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="' + esc(d) + '"/></svg>'; }
  function render(leads, keep, wait, more, failed) {
    var pk = keep && items[idx] ? items[idx].u : null, q = norm(inp.value.trim()), html = '', groups = [];
    if (!q) { var r = recent(); if (r.length) groups.push([C.tr.recent, r.map(function (x) { return { l: x.l, g: x.g, u: x.u, ic: uic('clock', 'w-4 h-4 text-ink-400') }; })]); }
    var acts = C.acts.map(function (a) { return { l: a.l, u: a.u, fn: a.fn, ic: uic('zap', 'w-4 h-4 text-amber-500'), s: score(a.l, q) }; }).filter(function (a) { return a.s > 0; }).sort(function (a, b) { return b.s - a.s; });
    var pages = C.pages.map(function (p) { return { l: p.l, g: p.g || p.s, u: p.u, ic: icon(p.i), s: Math.max(score(p.l, q), score(p.g || '', q) * 0.8, score(p.s || '', q) * 0.6, q ? wsc(p.x, q) * 0.9 : 0) }; }).filter(function (p) { return p.s > 0; }).sort(function (a, b) { return b.s - a.s; });
    if (leads && leads.length) groups.push([C.tr.leads, leads.map(function (l) { return { l: l.name, g: l.sub, u: C.lead + l.id, ic: uic('magnet', 'w-4 h-4 text-lime-600') }; })]);
    if (acts.length) groups.push([C.tr.acts, acts.slice(0, q ? 5 : 6)]);
    if (q && pages.length && pages[0].s >= 0.8) pages = pages.filter(function (p) { return p.s > 0.5; }); // تطابق واضح: لا نعرض معه التشابه بالحروف المتفرقة
    if (pages.length) groups.push([C.tr.pages, pages.slice(0, q ? 8 : 40)]);
    (more || []).forEach(function (m) { groups.push([m.g, m.items.map(function (x) { return { l: x.l, g: x.s, u: x.u, ic: uic(m.ic, 'w-4 h-4 text-ink-400') }; })]); });
    if (!groups.length && !wait && !failed && C.add && inp.value.trim().length > 1) groups.push([C.tr.none, [{ l: C.tr.add.replace('%s', inp.value.trim()), u: C.add + encodeURIComponent(inp.value.trim()), ic: uic('plus', 'w-4 h-4 text-brand-600'), nr: 1 }]]);
    if (C.cop && inp.value.trim().length > 2) groups.push([C.tr.cop, [{ l: C.tr.copq.replace('%s', inp.value.trim()), u: C.cop + encodeURIComponent(inp.value.trim()), ic: uic('spark', 'w-4 h-4 text-brand-600'), nr: 1 }]]);
    items = [];
    groups.forEach(function (g, gi) {
      html += '<div role="group" aria-labelledby="ck-g' + gi + '"><div id="ck-g' + gi + '" class="px-2 pt-2 pb-1 text-[11px] font-semibold text-ink-400">' + esc(g[0]) + '</div>';
      g[1].forEach(function (it) { var n = items.length; items.push(it); html += '<a href="' + esc(it.u) + '" id="ck-o' + n + '" role="option" tabindex="-1" data-i="' + n + '" class="ck-it flex items-center gap-3 rounded-xl px-3 py-2 text-sm text-ink-800"><span class="w-5 text-center">' + (it.ic && it.ic[0] === '<' ? it.ic : esc(it.ic || '')) + '</span><span class="flex-1 min-w-0 truncate">' + esc(it.l) + (it.g ? ' <span class="text-[11px] text-ink-400">· ' + esc(it.g) + '</span>' : '') + '</span></a>'; }); html += '</div>';
    });
    say(wait || failed || !q ? '' : items.length ? (AR ? 'عدد النتائج: ' : 'Results: ') + items.length : C.tr.none);
    list.innerHTML = html || failed && ' ' || '<p class="p-6 text-center text-sm text-ink-400">' + esc(wait ? C.tr.wait : C.tr.none) + '</p>';
    idx = 0; if (pk) items.some(function (it, i) { if (it.u === pk) { idx = i; return true; } }); hl(); // نتائج العملاء لا تنقل اختيارك
  }
  // قارئ الشاشة: عدد النتائج بعد انتهاء البحث
  var AR = document.documentElement.lang !== 'en', st = document.createElement('span'), stT = null; st.className = 'sr-only'; st.setAttribute('role', 'status'); list.after(st);
  function say(t) { clearTimeout(stT); stT = setTimeout(function () { st.textContent = t; }, 400); }
  function hl() { Array.prototype.forEach.call(list.querySelectorAll('.ck-it'), function (a) { var on = +a.dataset.i === idx; a.classList.toggle('bg-brand-50', on); a.setAttribute('aria-selected', on); if (on) inp.setAttribute('aria-activedescendant', a.id); a.classList.toggle('text-brand-800', on); if (on) a.scrollIntoView({ block: 'nearest' }); }); }
  function go(it) { if (!it) return; if (it.fn) { close(); return it.fn(); } if (!it.nr) remember(it); close(); var to = new URL(it.u, document.baseURI), same = to.hash && to.href.split('#')[0] === location.href.split('#')[0]; location.href = to.href; if (same) location.reload(); }
  function open() { if (!box.classList.contains('hidden')) return; last = document.activeElement; inp.setAttribute('aria-expanded', 'true'); document.documentElement.style.overflow = 'hidden'; box.classList.remove('hidden'); box.classList.add('flex'); box.setAttribute('aria-hidden', 'false'); inp.value = ''; render(); setTimeout(function () { inp.focus(); }, 10); }
  function close() { if (box.classList.contains('hidden')) return; seq++; clearTimeout(tmr); if (ctl) ctl.abort(); inp.setAttribute('aria-expanded', 'false'); document.documentElement.style.overflow = ''; if (last && last.focus) last.focus(); box.classList.add('hidden'); box.classList.remove('flex'); box.setAttribute('aria-hidden', 'true'); }
  inp.addEventListener('input', function () {
    var q = inp.value.trim(); render(null, false, q.length >= 2); clearTimeout(tmr); if (ctl) ctl.abort(); var my = ++seq; if (q.length < 2) return; // المسح يلغي أي رد سابق
    tmr = setTimeout(function () { ctl = window.AbortController ? new AbortController() : null; fetch(C.search + '&q=' + encodeURIComponent(q), { credentials: 'same-origin', signal: ctl ? ctl.signal : undefined }).then(function (r) { return r.json(); }).then(function (j) { if (j.error) throw new Error(j.error); if (my === seq) render(j.leads, true, false, j.more); }).catch(function () { if (my === seq && list) { render(null, false, false, null, true); var er = document.createElement('div'), rb = document.createElement('button'); er.className = 'px-4 py-3 text-xs text-red-600 flex flex-wrap items-center gap-3'; er.setAttribute('role', 'alert'); er.textContent = C.tr.fail; rb.type = 'button'; rb.className = 'btn-ghost !py-1 !text-xs'; rb.textContent = AR ? 'أعد المحاولة' : 'Try again'; rb.onclick = function () { inp.focus(); inp.dispatchEvent(new Event('input')); }; er.appendChild(rb); list.prepend(er); } }); }, 180);
  });
  inp.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown') { e.preventDefault(); if (items.length) idx = (idx + 1) % items.length; hl(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); if (items.length) idx = (idx - 1 + items.length) % items.length; hl(); }
    else if (e.key === 'Tab') e.preventDefault(); // نافذة: التركيز يبقى في خانة البحث
    else if (e.key === 'Enter' && !e.isComposing) { e.preventDefault(); go(items[idx]); }
    else if (e.key === 'Escape') { e.stopPropagation(); close(); }
  });
  list.addEventListener('click', function (e) { var a = e.target.closest('.ck-it'); if (!a) return; if (e.ctrlKey || e.metaKey || e.shiftKey) { remember(items[+a.dataset.i]); return; } e.preventDefault(); go(items[+a.dataset.i]); });
  list.addEventListener('mousemove', function (e) { var a = e.target.closest('.ck-it'); if (a && +a.dataset.i !== idx) { idx = +a.dataset.i; hl(); } });
  box.addEventListener('click', function (e) { if (e.target === box) close(); });
  ['ck-open', 'ck-open-m'].forEach(function (id) { var b = document.getElementById(id); if (b) b.addEventListener('click', open); });
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K' || e.code === 'KeyK' && !/^[a-z]$/i.test(e.key))) { e.preventDefault(); if (document.querySelector('dialog:modal')) return; /* نافذة مفتوحة: البحث يظهر تحتها ولا يُستعمل */ box.classList.contains('hidden') ? open() : close(); }
  });
})();
