/* البريد: ترتيب نافذة الكتابة. الوظائف نفسها في mail-inbox وmail-write */
(function () {
  var M = window.MI, w = M && M.w; if (!w || !M.T.sh2) return;
  var e = M.e, K = w.K, F = w.F, ED = w.ED, X = M.T.sh2, q = function (s) { return F.querySelector(s); }, TB = q('.mc-tb'), FT = q('footer'), B = q('.mc-b');
  function el(h) { var d = document.createElement('div'); d.innerHTML = h; return d.firstElementChild; }
  function lab(b, t) { if (!b.querySelector('.mc-tl')) b.insertAdjacentHTML('beforeend', '<span class="mc-tl">' + e(t || b.title) + '</span>'); return b; }
  // ---- الرأس والعنوان: لا سطر للمرسل ما دام البريد واحدًا
  var FR = q('#mc-from'), RF = FR.closest('.mc-r'); if (FR.options.length < 2) { RF.hidden = true; q('#mi-ch').insertAdjacentHTML('afterend', '<small class="mc-me" dir="ltr">' + e(FR.options.length ? FR.options[0].text.split(' ')[0] : '') + '</small>'); }
  var SL = q('[for=mc-su]'); SL.classList.add('sr-only'); w.SU.placeholder = SL.textContent;
  // ---- شريط التنسيق في صف واحد ثابت، والأقل استخدامًا في قائمة «المزيد»
  B.after(TB); var A = [].slice.call(TB.querySelectorAll('button')), by = function (s) { return TB.querySelector(s); }, C = function (c) { return by('[data-cmd="' + c + '"]'); };
  var bs = A.filter(function (b) { return b.querySelector('span') && b.textContent.trim() === 'Aa'; })[0], bc = by('.mc-ca').parentNode, em = by('[data-tbl]'); while (em && em.nextElementSibling && em.nextElementSibling.tagName === 'BUTTON' && em.nextElementSibling.getAttribute('aria-haspopup') !== 'dialog') em = em.nextElementSibling; em = em.nextElementSibling;
  var ol = C('insertOrderedList'), core = [bs, C('bold'), C('italic'), C('underline'), bc, C('insertUnorderedList'), ol, C('createLink'), by('[data-img]'), em].filter(Boolean), rest = A.filter(function (b) { return core.indexOf(b) < 0; });
  var mo = el('<button type="button" class="mc-mb" aria-haspopup="menu" aria-expanded="false" title="' + e(X.cm) + '" aria-label="' + e(X.cm) + '">' + M.ic('dots', 'w-[18px] h-[18px]') + '</button>'), P = el('<div class="mc-mo mi-vw" popover role="menu" aria-label="' + e(X.cm) + '"></div>'), co = q('.mc-co.hid');
  TB.querySelectorAll(':scope>i').forEach(function (i) { i.remove(); }); core.forEach(function (b) { TB.appendChild(b); }); [bc, ol].forEach(function (b) { if (b) b.after(document.createElement('i')); }); TB.append(mo); if (co) TB.appendChild(co); F.appendChild(P);
  rest.forEach(function (b) { P.appendChild(lab(b)); });
  mo.addEventListener('mousedown', function (ev) { ev.preventDefault(); });
  var was = false; mo.addEventListener('pointerdown', function () { was = P.matches(':popover-open'); });
  mo.onclick = function () { if (was) { was = false; return P.hidePopover(); } P.showPopover(); var r = mo.getBoundingClientRect(), h = P.offsetHeight, n = P.offsetWidth; P.style.top = Math.max(8, r.top - h - 8) + 'px'; P.style.left = Math.max(8, Math.min(r.left + r.width / 2 - n / 2, innerWidth - n - 8)) + 'px'; };
  P.addEventListener('toggle', function (ev) { mo.setAttribute('aria-expanded', ev.newState === 'open' ? 'true' : 'false'); });
  P.addEventListener('click', function (ev) { if (ev.target.closest('button')) P.hidePopover(); });
  // ---- التذييل: أسماء ظاهرة لأهم الأزرار، وفي الشاشة الضيقة ينتقل الباقي إلى «المزيد»
  var tp = q('[data-tpb]'), sg = q('[data-sig]'), pv = q('[data-prv]'), GP = tp.parentNode; [q('[data-file]'), tp, sg].forEach(function (b) { lab(b).classList.add('mc-wd'); }); lab(pv);
  var nar = null; function fit() { if (!K.open) return; K.classList.toggle('mc-ns', FT.clientWidth < 880); var n = F.clientWidth < 640; if (n === nar) return; nar = n; K.classList.toggle('mc-nr', n); if (n) P.prepend(tp, sg, pv); else GP.prepend(tp, sg, pv); }
  var RO = new ResizeObserver(fit); RO.observe(F); RO.observe(FT);
  // ---- لوحة واحدة ظاهرة. فتح لوحة أخرى لا يضيّع تعديلًا لم يُحفظ في التوقيع
  F.addEventListener('click', function (ev) { var b = ev.target.closest('[data-opt],[data-tpb],[data-aib],[data-when],[data-sig]'), g = q('.mc-sg'); if (!b || g.hidden) return; var o = b.matches('[data-sig]'); if (!M.sgdirty()) { if (o) { ev.preventDefault(); ev.stopPropagation(); q('[data-sc]').click(); } else w.sign(); return; } ev.preventDefault(); ev.stopPropagation(); window.fxAsk(M.T.gp.sg.lq, { ok: M.T.gp.sg.lo, danger: true }).then(function (y) { if (!y) return; M.sgbase(); q('[data-sc]').click(); if (!o) b.click(); }); }, true);
  K.addEventListener('keydown', function (ev) { if (ev.key !== 'Escape' || ev.defaultPrevented || document.querySelector(':popover-open')) return; var n = [].filter.call(F.querySelectorAll('.mc-pn'), function (x) { return !x.hidden; })[0]; if (!n) return; ev.preventDefault(); ev.stopPropagation(); n.querySelector('.mc-ph button').click(); }, true);
  // ---- الضغط في المساحة الفارغة يضع المؤشر في نص الرسالة لا داخل التوقيع
  ED.addEventListener('click', function (ev) {
    var g = ED.querySelector('[data-sigb]'), s = getSelection(); if (ev.target !== ED || !g || !s.isCollapsed || !s.rangeCount || (s.anchorNode !== ED && !g.contains(s.anchorNode))) return;
    var p = g.previousElementSibling; if (!p) { p = el('<div><br></div>'); g.before(p); } var r = document.createRange(); r.selectNodeContents(p); r.collapse(false); if (p.lastChild && p.lastChild.nodeName === 'BR') r.setStartBefore(p.lastChild), r.collapse(true); s.removeAllRanges(); s.addRange(r); w.last(r.cloneRange());
  });
})();
