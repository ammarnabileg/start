/* خطة المحتوى: معالج بمسودة محلية، حلقة توليد تكمل بعد انقطاع النت، ومراجعة واعتماد */
(function () {
  var C = window.CP; if (!C) return; var T = C.t;
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
  function fmt(s) { var a = [].slice.call(arguments, 1); return String(s).replace(/%s/g, function () { return a.shift(); }); }
  function post(d, files) { var fd = new FormData(); fd.append('_csrf', C.csrf); for (var k in d) fd.append(k, d[k]); (files || []).forEach(function (f) { fd.append('files[]', f); });
    return fetch(C.url + (C.plan ? '&plan=' + C.plan.id : ''), { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json().then(function (j) { if (j && typeof j === 'object') j._st = r.status; return j; }); }); }
  function ask(m, o) { return window.fxAsk ? fxAsk(m, o) : Promise.resolve(false); }
  // نافذة حوار: التركيز يدخلها ولا يخرج منها بمفتاح Tab، ثم يعود إلى الزر الذي فتحها
  var dlgs = [];
  function dlgOpen(el) { if (dlgs.some(function (d) { return d.el === el; })) return; var a = document.activeElement, art = a && a.closest && a.closest('article[data-id]'); dlgs.push({ el: el, back: a, art: art && art.dataset.id }); el.classList.remove('hidden'); document.body.style.overflow = 'hidden';
    var f = foc(el)[0]; if (f) f.focus({ preventScroll: true }); }
  function dlgClose(el) { el.classList.add('hidden'); var d = dlgs.filter(function (x) { return x.el === el; })[0]; dlgs = dlgs.filter(function (x) { return x.el !== el; }); if (!dlgs.length) document.body.style.overflow = ''; if (!d) return;
    var t = d.back && document.contains(d.back) ? d.back : d.art ? $('article[data-id="' + d.art + '"]') : null; if (t) { if (t.tagName === 'ARTICLE') t.tabIndex = -1; t.focus({ preventScroll: true }); } }
  function foc(el) { return $$('button, a[href], input:not([type=hidden]), select, textarea', el).filter(function (x) { return !x.disabled && x.getClientRects().length; }); }
  document.addEventListener('keydown', function (e) { var d = dlgs[dlgs.length - 1]; if (!d || e.key !== 'Tab') return; var a = document.activeElement; if (a && a.closest && a.closest('[role=dialog],[role=alertdialog]') && !d.el.contains(a)) return; // سؤال تأكيد فوق النافذة
    var f = foc(d.el), i = f.indexOf(a); if (!f.length) return; if (i < 0 || (e.shiftKey && i === 0) || (!e.shiftKey && i === f.length - 1)) { e.preventDefault(); f[e.shiftKey ? f.length - 1 : 0].focus(); } });
  function copyText(v) { return new Promise(function (res, rej) { var fb = function () { try { var ta = document.createElement('textarea'); ta.value = v; ta.style.cssText = 'position:fixed;opacity:0'; document.body.appendChild(ta); ta.select(); var ok = document.execCommand('copy'); ta.remove(); ok ? res() : rej(); } catch (e) { rej(); } };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(v).then(res, fb); else fb(); }); }
  var fwd = C.rtl ? ' ←' : ' →';
  function upMsg(j) { if (j.bad) toast(fmt(T.upSome, (j.items || []).length, j.bad), 'error'); else toast(T.uploaded); } // الخادم يتخطى الملفات التي ليست صورًا
  function ls(k, v) { try { if (v === undefined) return JSON.parse(localStorage.getItem(k) || 'null'); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, JSON.stringify(v)); } catch (e) { return null; } }

  /* ---------- المعالج ---------- */
  var W = $('#cp-wiz');
  if (W) {
    var key = 'cp_wiz_' + C.wid + '_' + C.uid, refs = [], prods = [], ups = 0; ls('cp_draft_' + C.wid, null); ls('cp_draft_' + C.wid + '_rid', null); // مسودة كل عضو له وحده على الجهاز المشترك
    function paintRefs() { $('#cp-refs').innerHTML = refs.map(function (r, i) { return '<span class="relative"><img src="' + esc(r.thumb) + '" class="w-20 h-24 object-cover rounded-xl border border-ink-200" alt=""><button type="button" data-rm="' + i + '" class="absolute -top-1.5 -end-1.5 w-6 h-6 rounded-full bg-white border border-ink-200 text-xs" aria-label="' + esc(T.remove) + '">×</button></span>'; }).join(''); resum(); }
    // ما دام رفع الصور جاريًا لا تُرسل الخطة ناقصة
    function up(n) { ups = Math.max(0, ups + n); var b = $('#cp-go'); if (!b.classList.contains('cpw-busy')) b.disabled = ups > 0 || !C.canAi; b.title = ups ? T.upWait : ''; }
    function resum() { if (step === nSteps - 1 && shown) summary(); }
    function paintProds() { var el = $('#cp-prods'); if (el) el.innerHTML = prods.map(function (r, i) { return '<span class="relative"><img src="' + esc(r.thumb) + '" class="w-20 h-24 object-cover rounded-xl border border-ink-200" alt=""><button type="button" data-pm="' + i + '" class="absolute -top-1.5 -end-1.5 w-6 h-6 rounded-full bg-white border border-ink-200 text-xs" aria-label="' + esc(T.remove) + '">×</button></span>'; }).join(''); resum(); }
    function collect() {
      var mediaRefs = [], presetKeys = [];
      refs.forEach(function (r) { if (r.preset) presetKeys.push(String(r.k)); else mediaRefs.push(r.id); });
      var d = { refs: mediaRefs, ref_presets: presetKeys, products: prods.map(function (r) { return r.id; }), services: $$('[name=services]:checked', W).map(function (x) { return x.value; }), pf: $$('[name=pf]:checked', W).map(function (x) { return x.value; }) };
      if (W.querySelector('[name=style]:checked')) d.style = W.querySelector('[name=style]:checked').value;
      if (W.querySelector('[name=img_q]:checked')) d.img_q = W.querySelector('[name=img_q]:checked').value;
      if (W.querySelector('[name=aspect]:checked')) d.aspect = W.querySelector('[name=aspect]:checked').value;
      if (W.querySelector('[name=design_mode]:checked')) d.design_mode = W.querySelector('[name=design_mode]:checked').value;
      if (W.querySelector('[name=vid_aspect]:checked')) d.vid_aspect = W.querySelector('[name=vid_aspect]:checked').value;
      if (W.querySelector('[name=layout]:checked')) d.layout = W.querySelector('[name=layout]:checked').value;
      ['goal', 'count', 'name', 'tone', 'cta', 'slides', 'audience', 'about', 'avoid', 'dialect_other', 'lang_all', 'lang_li', 'lang_x', 'lang_img', 'lang_vo', 'dialect_k', 'txt_pos', 'txt_size', 'txt_variant', 'txt_effect', 'txt_accent'].forEach(function (n) { if (W[n]) d[n] = W[n].value; }); d.video = W.video.checked; d.carousel = W.carousel.checked; d.humanize = W.humanize.checked; d.qc = W.qc ? W.qc.checked : true;
      var wk = $('.cpz-wk', W); if (wk && !wk.hidden) d.wk = $$('input', wk).map(function (x) { return x.value; });
      if (W.font) d.font = (W.font.value) || 'auto';
      if (W.logo_w) { ['logo_x', 'logo_y', 'logo_w', 'logo_op'].forEach(function (n) { d[n] = +W[n].value; }); ['logo_tint', 'logo_plate'].forEach(function (n) { d[n] = (W.querySelector('[name=' + n + ']:checked') || {}).value; }); d.logo_on = W.logo_on.checked; } return d; }
    var dl = ls(key), ds = C.wizDraft || null, wzT = null, dr = dl && ds ? ((+dl._t || 0) >= (+ds._at || 0) * 1000 ? dl : ds) : (dl || ds); // الأحدث من مسودة الجهاز ومسودة الخادم
    // الجوال: أقسام الخطوة الرابعة الاختيارية مطوية حتى يفتحها المستخدم
    { [].forEach.call(document.querySelectorAll('section[data-step="3"] > div'), function (d) {
      if (d.children.length < 2 || d.querySelector('h2,h3') === d.firstElementChild || d.querySelector(':scope > h2, :scope > h3')) return; var h = d.firstElementChild;
      d.classList.add('cpl-fold'); if (!d.querySelector('#cp-dmode,[name=aspect]') && (innerWidth <= 640 || !d.querySelector('#cp-refs'))) d.classList.add('shut'); h.setAttribute('role', 'button'); h.setAttribute('tabindex', '0'); var ex = function () { h.setAttribute('aria-expanded', !d.classList.contains('shut')); }; ex();
      var tg = function (e) { if (e.target.closest('input,select,textarea,a,button')) return; d.classList.toggle('shut'); ex(); };
      h.addEventListener('click', tg); h.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); d.classList.toggle('shut'); ex(); } }); }); }
    function applyDraft(dr, quiet) {
      ['goal', 'count', 'name', 'tone', 'cta', 'slides', 'audience', 'about', 'avoid', 'dialect_other', 'lang_all', 'lang_li', 'lang_x', 'lang_img', 'lang_vo', 'dialect_k', 'txt_pos', 'txt_size', 'txt_variant', 'txt_accent'].forEach(function (n) { if (dr[n] != null && W[n]) W[n].value = dr[n]; });
      W.video.checked = dr.video !== false; W.carousel.checked = dr.carousel !== false; W.humanize.checked = dr.humanize !== false; if (W.qc) W.qc.checked = dr.qc !== false;
      if (W.font && dr.font) W.font.value = dr.font;
      if (W.txt_effect && dr.txt_effect) W.txt_effect.value = dr.txt_effect;
      if (W.logo_w) { ['logo_x', 'logo_y', 'logo_w', 'logo_op'].forEach(function (n) { if (dr[n] != null) W[n].value = dr[n]; }); ['logo_tint', 'logo_plate'].forEach(function (n) { if (dr[n]) $$('[name=' + n + ']', W).forEach(function (x) { x.checked = x.value === dr[n]; }); }); W.logo_on.checked = dr.logo_on !== false; }
      $$('[name=services]', W).forEach(function (x) { x.checked = (dr.services || []).indexOf(x.value) >= 0; });
      if (dr.refsFull || !quiet) refs = dr.refsFull || []; paintRefs(); // إعدادات بلا صور: تبقى الصور التي اختارها المستخدم
      if (dr.prodsFull || !quiet) prods = dr.prodsFull || []; paintProds();
      if (dr.style) $$('[name=style]', W).forEach(function (x) { x.checked = x.value === dr.style; });
      if (dr.img_q) $$('[name=img_q]', W).forEach(function (x) { x.checked = x.value === dr.img_q; });
      if (dr.aspect) $$('[name=aspect]', W).forEach(function (x) { x.checked = x.value === dr.aspect; });
      if (dr.design_mode) $$('[name=design_mode]', W).forEach(function (x) { x.checked = x.value === dr.design_mode; });
      if (dr.layout) $$('[name=layout]', W).forEach(function (x) { x.checked = x.value === dr.layout; });
      if (dr.vid_aspect) $$('[name=vid_aspect]', W).forEach(function (x) { x.checked = x.value === dr.vid_aspect; });
      if (dr.pf) $$('[name=pf]', W).forEach(function (x) { x.checked = dr.pf.indexOf(x.value) >= 0; });
      if (!quiet) toast(T.draftRestored, 'info');
    }
    if (dr && (dr._t || dr.goal || (dr.refsFull || []).length)) applyDraft(dr);
    var tabW = false; window.addEventListener('storage', function (e) { if (e.key !== key || !e.newValue || tabW || !W.isConnected) return; tabW = true; toast(T.twoTabs, 'error'); });
    // إظهار/إخفاء الخيارات حسب طريقة الإخراج: القالب (قوالب فقط)، الخط (ماعدا وضع الذكاء اللي بيرسم النص بنفسه)
    function syncDMode() {
      var m = (W.querySelector('[name=design_mode]:checked') || {}).value || 'layout';
      var lw = $('#cp-layout-wrap'); if (lw) lw.style.display = m === 'layout' ? '' : 'none';
      var hideText = m === 'ai'; // وضع الذكاء بيرسم النص بنفسه، فمجموعة إعدادات النص مالهاش لازمة
      var fw = $('#cp-font-wrap'); if (fw) fw.style.display = hideText ? 'none' : '';
      var tg = $('#cp-text-group'); if (tg) tg.style.display = hideText ? 'none' : '';
    }
    $$('[name=design_mode]', W).forEach(function (x) { x.addEventListener('change', syncDMode); }); syncDMode();
    // معاينة اللوجو التفاعلية: سحب، أماكن جاهزة، حجم، شفافية، لون، خلفية. نفس معادلات السيرفر بالظبط (cpl_logo_box)
    var bgIx = 0;
    function lbox(bw, bh, ar) { var w = +W.logo_w.value / 100 * bw, h = w / ar, mh = 0.14 * bh; if (h > mh) { h = mh; w = h * ar; }
      var cx = Math.min(Math.max(+W.logo_x.value / 100 * bw, 0), bw), cy = Math.min(Math.max(+W.logo_y.value / 100 * bh, 0), bh); // يُسمح بالخروج عن الإطار
      return { x: cx - w / 2, y: cy - h / 2, w: w, h: h }; }
    function lprev() { var bx = $('#cp-lprev'), lg = $('#cp-lprev-logo'), pl = $('#cp-lplate'); if (!bx || !lg) return; bx.style.aspectRatio = ((W.querySelector('[name=aspect]:checked') || {}).value || '4:5').replace(':', '/');
      $('#cp-lbgs').innerHTML = refs.map(function (r, i) { return '<button type="button" data-bg="' + i + '" class="w-8 h-10 rounded border-2 ' + (i === bgIx ? 'border-brand-500' : 'border-transparent') + ' bg-cover bg-center" style="background-image:url(\'' + esc(r.thumb) + '\')"></button>'; }).join('');
      if (refs[bgIx] || refs[0]) bx.style.backgroundImage = 'url("' + (refs[bgIx] || refs[0]).thumb + '")';
      var on = W.logo_on.checked, ar = (lg.naturalWidth || 3) / (lg.naturalHeight || 1), b = lbox(bx.clientWidth, bx.clientHeight, ar);
      lg.style.display = pl.style.display = on ? '' : 'none';
      lg.style.left = b.x + 'px'; lg.style.top = b.y + 'px'; lg.style.width = b.w + 'px'; lg.style.height = b.h + 'px';
      lg.style.opacity = +W.logo_op.value / 100;
      var tint = (W.querySelector('[name=logo_tint]:checked') || {}).value, plate = (W.querySelector('[name=logo_plate]:checked') || {}).value;
      lg.style.filter = tint === 'white' ? 'brightness(0) invert(1)' : tint === 'black' ? 'brightness(0)' : '';
      var p = b.h * 0.3; pl.style.left = (b.x - p) + 'px'; pl.style.top = (b.y - p) + 'px'; pl.style.width = (b.w + 2 * p) + 'px'; pl.style.height = (b.h + 2 * p) + 'px';
      pl.style.background = plate === 'light' ? 'rgba(255,255,255,.85)' : plate === 'dark' ? 'rgba(0,0,0,.55)' : 'transparent';
      $('#cp-lw-v').textContent = W.logo_w.value + '%'; $('#cp-lo-v').textContent = W.logo_op.value + '%';
      $$('[data-lp]', W).forEach(function (x) { x.classList.toggle('on', x.dataset.lp === W.logo_x.value + ',' + W.logo_y.value); }); }
    if ($('#cp-lprev')) {
      var lgEl = $('#cp-lprev-logo'), drag = null; lgEl.addEventListener('load', lprev);
      lgEl.addEventListener('pointerdown', function (e) { e.preventDefault(); lgEl.setPointerCapture(e.pointerId); var r = $('#cp-lprev').getBoundingClientRect(); drag = { r: r }; });
      lgEl.addEventListener('pointermove', function (e) { if (!drag) return; var r = drag.r;
        W.logo_x.value = Math.round(Math.min(100, Math.max(0, (e.clientX - r.left) / r.width * 100))); W.logo_y.value = Math.round(Math.min(100, Math.max(0, (e.clientY - r.top) / r.height * 100))); lprev(); });
      lgEl.addEventListener('pointerup', function () { if (drag) { drag = null; saveDraft(); } });
      W.addEventListener('click', function (e) { var b = e.target.closest('[data-lp]'); if (b) { var v = b.dataset.lp.split(','); W.logo_x.value = v[0]; W.logo_y.value = v[1]; lprev(); saveDraft(); }
        var g = e.target.closest('[data-bg]'); if (g) { bgIx = +g.dataset.bg; lprev(); } });
      W.addEventListener('input', function (e) { if (/^logo_/.test(e.target.name || '')) lprev(); });
    }
    // سلايدرز داخل المودال تكتب في الحقول المخفية
    W.addEventListener('input', function (e) { var sl = e.target.closest('[data-logo]'); if (sl && W[sl.dataset.logo]) { W[sl.dataset.logo].value = sl.value; lprev(); } });
    // مصغّر اللوجو في الخطوة (خارج المودال)
    function lthumb() { var t = $('#cp-lthumb-logo'), bx = $('#cp-lthumb'); if (!t || !bx) { return; } if (refs[0]) bx.style.backgroundImage = 'url("' + refs[0].thumb + '")';
      var on = W.logo_on.checked; t.style.display = on ? '' : 'none'; if (!on) return;
      var ar = (t.naturalWidth || 3) / (t.naturalHeight || 1), bw = bx.clientWidth, bh = bx.clientHeight, w = Math.min(0.45, +W.logo_w.value / 100) * bw, h = w / ar;
      var cx = +W.logo_x.value / 100 * bw, cy = +W.logo_y.value / 100 * bh;
      t.style.position = 'absolute'; t.style.left = (cx - w / 2) + 'px'; t.style.top = (cy - h / 2) + 'px'; t.style.width = w + 'px'; t.style.height = h + 'px';
      t.style.opacity = +W.logo_op.value / 100; var tint = (W.querySelector('[name=logo_tint]:checked') || {}).value; t.style.filter = tint === 'white' ? 'brightness(0) invert(1)' : tint === 'black' ? 'brightness(0)' : ''; }
    // المودال: فتح/غلق
    var modal = $('#cp-logo-modal');
    function openLogo() { if (!modal) return; dlgOpen(modal); lprev(); }
    function closeLogo() { if (!modal) return; dlgClose(modal); lthumb(); saveDraft(); }
    if ($('#cp-logo-open')) $('#cp-logo-open').addEventListener('click', openLogo);
    if ($('#cp-logo-done')) $('#cp-logo-done').addEventListener('click', closeLogo);
    if (modal) modal.addEventListener('click', function (e) { if (e.target === modal) closeLogo(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) closeLogo(); });
    W.addEventListener('change', function () { lprev(); lthumb(); }); setTimeout(lthumb, 60);
    // اللهجة: مثال حي، وخانة «أخرى»، واللهجة بتختفي لو مفيش ولا قناة عربي
    function dial() { var k = W.dialect_k ? W.dialect_k.value : '', ex = $('#cp-dial-ex'); if (!ex) return;
      W.dialect_other.classList.toggle('hidden', k !== 'other');
      var txt = (T.dialEx || {})[k] || ''; ex.textContent = txt; ex.classList.toggle('hidden', !txt); }
    W.addEventListener('change', dial); setTimeout(dial, 0);
    // خطوات المعالج: شاشة واحدة في المرة، والخطوة الحالية بتتحفظ مع المسودة
    var step = 0, nSteps = $$('[data-step]', W).length;
    var shown = false;
    function show(i, pop) { var was = step; step = Math.max(0, Math.min(nSteps - 1, i));
      try { if (!shown) history.replaceState(Object.assign({}, history.state, { cpz: step, from: (history.state || {}).cpz === step ? history.state.from : undefined }), ''); else if (!pop && step !== was) history.pushState({ cpz: step, from: was }, ''); } catch (e) {} // زر رجوع المتصفح يعود خطوة
      $$('[data-step]', W).forEach(function (x) { x.classList.toggle('hidden', +x.dataset.step !== step); });
      $$('[data-go]', W).forEach(function (b) { var k = +b.dataset.go; b.classList.toggle('on', k === step); b.classList.toggle('done', k < step); if (b.closest('ol, ul, nav')) { if (k === step) b.setAttribute('aria-current', 'step'); else b.removeAttribute('aria-current'); } b.firstChild.textContent = k < step ? '✓' : k + 1; });
      $('#cp-back').classList.toggle('invisible', !step); $('#cp-next').classList.toggle('hidden', step === nSteps - 1); $('#cp-go').classList.toggle('hidden', step !== nSteps - 1);
      var ol = $('#cp-steps'), cu = ol && $('button.on', ol); if (cu) { var a = ol.getBoundingClientRect(), q = cu.getBoundingClientRect(); if (q.left < a.left || q.right > a.right) ol.scrollBy({ left: (q.left + q.right - a.left - a.right) / 2 }); }
      var pf = $('#cp-progfill'), pn = $('#cp-progn'); if (pf) pf.style.width = ((step + 1) / nSteps * 100) + '%'; if (pn) pn.textContent = (step + 1) + ' / ' + nSteps;
      if (step === nSteps - 1) summary(); if (step === 3) lprev(); if (typeof previewMock === 'function') try { previewMock(collect()); } catch (e) {} try { sessionStorage.setItem(key + '_s', step); } catch (e) {}
      var f = $('[data-step="' + step + '"] textarea, [data-step="' + step + '"] input:not([type=hidden]):not(.sr-only)', W); if (step >= 2) f = $('[data-step="' + step + '"] h2', W); if (f) f.focus({ preventScroll: true }); if (shown) window.scrollTo({ top: W.offsetTop - 80, behavior: 'smooth' }); shown = true; }
    window.addEventListener('popstate', function (e) { if (!W.isConnected || !e.state || e.state.cpz == null) return; e.stopImmediatePropagation(); show(e.state.cpz, true); }, true);
    // الخطأ يبقى تحت الحقل نفسه حتى يُصلَح
    function errAt(el, m) { var o = el.parentNode.querySelector('.cpl-err'); if (!o) { o = document.createElement('span'); o.className = 'cpl-err'; el.parentNode.insertBefore(o, el.nextSibling); } if (!o.id) o.id = 'cp-e-' + el.name; o.hidden = !m; o.textContent = m || '';
      if (m) { el.setAttribute('aria-invalid', 'true'); el.setAttribute('aria-describedby', o.id); } else { el.removeAttribute('aria-invalid'); el.removeAttribute('aria-describedby'); } return !m; }
    function goalOk() { return errAt(W.goal, /[\p{L}\p{N}]/u.test(W.goal.value) ? tooLong(W.goal) : T.needGoal); }
    function countOk() { var v = W.count.value.trim(); return errAt(W.count, /^\d+$/.test(v) && +v >= 1 && +v <= (+W.count.max || 200) ? '' : T.needCount); }
    function tooLong(el) { var mx = +el.dataset.max || 0; return mx && el.value.trim().length > mx ? fmt(T.tooLong, mx) + ' (' + el.value.trim().length + ')' : ''; }
    function near(el) { var mx = +el.dataset.max, n = el.value.trim().length, c = el._cnt; if (!c) { if (n < mx * 0.9) return; c = el._cnt = document.createElement('span'); c.className = 'cpl-cnt'; el.parentNode.insertBefore(c, el.nextSibling); } c.hidden = n < mx * 0.9; c.textContent = n + ' / ' + mx; c.classList.toggle('over', n > mx); }
    var bads = {};
    function okStep(i) { i = i == null ? step : i; var bad = null; if (i === 0) { if (!goalOk()) bad = W.goal; if (!countOk() && !bad) bad = W.count; bads.on = 1; }
      $$('[data-step="' + i + '"] [data-max]', W).forEach(function (el) { if (el === W.goal) return; if (!errAt(el, tooLong(el)) && !bad) bad = el; });
      if (bad) { if (i !== step) show(i); (bad.hidden && $('.cpz-wk input', W) || bad).focus(); } return !bad; }
    W.addEventListener('input', function (e) { var el = e.target; if (el.dataset && el.dataset.max) { near(el); if (el !== W.goal && el.getAttribute('aria-invalid')) errAt(el, tooLong(el)); } if (bads.on && el === W.goal) goalOk(); if (bads.on && el === W.count) countOk(); });
    $('#cp-next').addEventListener('click', function () { if (okStep()) show(step + 1); });
    $('#cp-back').addEventListener('click', function () { if ((history.state || {}).from === step - 1) history.back(); else show(step - 1); });
    W.addEventListener('click', function (e) { var b = e.target.closest('[data-go]'); if (b && (+b.dataset.go <= step || okStep())) show(+b.dataset.go); });
    W.addEventListener('keydown', function (e) { var el = e.target; if (e.key !== 'Enter' || e.isComposing || el.tagName !== 'INPUT' || step >= nSteps - 1) return; e.preventDefault(); // الأزرار والقوائم تعمل كعادتها، والانتقال من خانات الكتابة وحدها
      if (el.type === 'checkbox' || el.type === 'radio') return el.click(); if (el.closest('[role=dialog]') || ['file', 'range', 'color'].indexOf(el.type) >= 0) return; if (okStep()) show(step + 1); });
    // اللغة: اختيار واحد بيظبط كل القنوات، و«تخصيص» للتفاصيل
    if (W.lang_all) W.lang_all.addEventListener('change', function () {
      var v = W.lang_all.value;
      ['lang_li', 'lang_x', 'lang_img', 'lang_vo'].forEach(function (n) { if (W[n] && [].slice.call(W[n].options).some(function (o) { return o.value === v; })) W[n].value = v; });
      saveDraft(); });
    function pick(n) { var r = W.querySelector('[name=' + n + ']:checked'), l = r && r.closest('label'), b = l && (l.querySelector('b') || l.querySelector('.font-semibold')); return b ? b.textContent.trim() : T.sum.none; }
    function summary() { var d = collect(), S = T.sum, L = T.langN, v = function (x) { return x && String(x).trim() ? x : S.none; };
      var langs = [d.lang_li, d.lang_x, d.lang_img, d.lang_vo]; var lg = langs.every(function (x) { return x === langs[0]; }) ? L[langs[0]] : [S.li + ': ' + L[d.lang_li], S.x + ': ' + L[d.lang_x], S.img + ': ' + L[d.lang_img], S.vo + ': ' + L[d.lang_vo]].join(' · ');
      var dsel = W.dialect_k, dn = d.dialect_k === 'other' ? d.dialect_other : (d.dialect_k && dsel ? dsel.options[dsel.selectedIndex].text : '');
      var pfs = $$('[name=pf]:checked', W).map(function (x) { return x.closest('label').textContent.trim(); }).join(C.rtl ? '، ' : ', ');
      var rows = [[S.goal, v(d.goal), 0], [T.sName, String(d.name || '').trim() || T.sAuto, 0], [T.sPf, pfs || T.allPf, 0], [S.count, d.count, 0], [T.sAbout, v(d.about), 1], [S.aud, v(d.audience), 1], [S.svc, v((d.services || []).join('، ')), 1], [S.lang, lg, 2], [S.dial, v(dn), 2], [S.tone, v(d.tone), 2], [S.cta, v(d.cta), 2], [T.sWant, v(['video', 'carousel', 'humanize', 'qc'].filter(function (n) { return d[n]; }).map(function (n) { return $('.cpw-w [name=' + n + ']', W).closest('label').querySelector('b').textContent; }).join(C.rtl ? '، ' : ', ')), 0], [T.sAvoid.replace(/ \(.*/, ''), String(d.avoid || '').trim() || '…', 2], [S.refs, String(refs.length), 3], [T.sProd, String(prods.length), 3], [T.sMode, pick('design_mode'), 3], [T.sSize, pick('aspect'), 3], [T.sQ, pick('img_q'), 3], [S.logo, W.logo_w ? (d.logo_on ? S.on : S.off) : S.none, 3]];
      $('#cp-sum').innerHTML = rows.map(function (r) { return '<div class="rounded-xl bg-ink-50 px-3 py-2"><dt class="text-xs text-ink-500 flex justify-between">' + esc(r[0]) + '<button type="button" data-go="' + r[2] + '" class="link cpz-ed" aria-label="' + esc(T.edit + ': ' + r[0]) + '">✎</button></dt><dd class="text-ink-900 break-words" dir="auto">' + esc(r[1]) + '</dd></div>'; }).join('');
      previewMock(d);
    }
    // معاينة تقريبية مجّانية لشكل المنشور من الاختيارات (نمط + تأثير + خط + لوجو)
    function previewMock(d) {
      var box = $('#cp-preview'); if (!box) return;
      var grad = '#1B2A24', sel = W.querySelector('[name=style]:checked');
      if (sel) { var lbl = sel.closest('label'), mk = lbl && lbl.querySelector('.cp-pmock'); if (mk && mk.style.background) grad = mk.style.background; }
      var fam = (d.font && d.font !== 'auto') ? ("'" + d.font + "',sans-serif") : "'Cairo',sans-serif";
      var head = d.lang_img === 'none' ? '' : (d.lang_img || '').indexOf('en') === 0 ? 'Your headline here' : 'عنوان منشورك هنا', hr = /[\u0600-\u06ff]/.test(head);
      var rf = refs[0], tile = rf ? 'background-image:url(&quot;' + esc(rf.thumb) + '&quot;);background-size:' + (rf.preset ? '300%' : 'cover') + ';background-position:' + (rf.preset ? '50% 50%' : 'center') + ';' : '', pr = prods[0];
      var s = (typeof fxStyle === 'function') ? fxStyle(d.txt_effect || 'none') : { textShadow: '0 2px 10px rgba(0,0,0,.5)' };
      var lw = Math.max(8, Math.min(45, +d.logo_w || 18));
      var logo = C.logo && d.logo_on !== false ? '<img src="' + esc(C.logo) + '" alt="" style="position:absolute;transform:translate(-50%,-50%);left:' + (d.logo_x == null ? 86 : +d.logo_x) + '%;top:' + (d.logo_y == null ? 9 : +d.logo_y) + '%;width:' + lw + '%;max-height:14%;object-fit:contain;opacity:' + ((+d.logo_op || 100) / 100) + ';filter:' + (d.logo_tint === 'white' ? 'brightness(0) invert(1)' : d.logo_tint === 'black' ? 'brightness(0)' : 'none') + '">' : '';
      var fxCss = 'text-shadow:' + (s.textShadow || '') + ';-webkit-text-stroke:' + (s.webkitTextStroke || '') + ';paint-order:' + (s.paintOrder || '') + ';';
      var fill = s.gold ? 'background:linear-gradient(180deg,#fff7cc,#f5d142 42%,#c9971f 60%,#8a6a16);-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;' : 'color:#fff;';
      var arMap = { '4:5': '4/5', '1:1': '1/1', '9:16': '9/16', '16:9': '16/9' }, ar = arMap[d.aspect] || '4/5';
      var pw = (d.aspect === '9:16') ? 190 : (d.aspect === '16:9' ? 300 : 260);
      box.innerHTML = '<div style="font-family:' + fam + ';position:relative;width:' + pw + 'px;max-width:100%;aspect-ratio:' + ar + ';border-radius:16px;overflow:hidden;background:' + grad + ';box-shadow:0 10px 30px -12px rgba(0,0,0,.5)">'
        + (tile ? '<div style="position:absolute;inset:-12%;filter:blur(' + (rf.preset ? 16 : 7) + 'px) saturate(1.15);' + tile + '"></div>' : '')
        + '<div style="position:absolute;inset:0;background:radial-gradient(60% 50% at 70% 24%,rgba(255,255,255,.16),transparent 70%)"></div>'
        + '<div style="position:absolute;inset-inline:0;bottom:0;height:55%;background:linear-gradient(0deg,rgba(6,18,12,.82),transparent)"></div>'
        + (pr ? '<img src="' + esc(pr.thumb) + '" alt="" style="position:absolute;left:25%;top:20%;width:50%;height:42%;object-fit:contain;filter:drop-shadow(0 10px 18px rgba(0,0,0,.45))">' : '') + logo
        + (d.design_mode === 'layout' && d.layout !== 'full' ? '<span class="cpz-ly cpz-ly-' + esc(d.layout || 'auto') + ' cpz-big"><i></i></span>' : '')
        + '<div style="position:absolute;inset-inline:9%;' + (d.design_mode === 'layout' && /^(top_band)$/.test(d.layout || '') ? 'top:7%' : 'bottom:9%') + ';text-align:' + (hr ? 'right;direction:rtl' : 'left;direction:ltr') + ';font-weight:900;font-size:26px;line-height:1.4;' + fill + fxCss + '">' + esc(head) + '</div>'
        + '</div>';
      var est = $('#cp-est'), sln = $('#cp-sln'); if (sln) sln.hidden = !d.carousel;
      if (est) {
        var n = parseInt(d.count, 10) || 0, q = (d.img_q === 'medium') ? 'medium' : 'high', ic = (typeof C !== 'undefined' && C.imgCost) ? C.imgCost[q] : null;
        if (ic && n) est.innerHTML = esc(T.estImg) + ': ~$' + (n * ic).toFixed(2) + ' <span class="text-ink-400">(' + n + ' × $' + ic + ')</span> · <span class="text-ink-400">' + esc(T.estUse) + '</span>';
        else if (C.txtCost > 0 && n) est.innerHTML = esc(T.estTxt) + ': ~$' + (n * C.txtCost).toFixed(2) + ' <span class="text-ink-400">(' + esc(T.estAvg) + ')</span>';
        else est.innerHTML = '<span class="text-ink-400">' + esc(T.estLater) + '</span>';
        if (ic && n && d.carousel && C.z) est.innerHTML += '<br>' + esc(C.z.carC) + ': ~$' + (n * (+d.slides || 5) * ic).toFixed(2);
        if (ic && n && C.txtCost > 0) est.innerHTML += '<br>' + esc(T.estTxt) + ': ~$' + (n * C.txtCost).toFixed(2);
      }
    }
    var s0 = 0; try { s0 = +(sessionStorage.getItem(key + '_s') || 0); } catch (e) {} show(dr && dr.goal ? s0 : 0);
    var wzE = '';
    function saveDraft() { lprev(); var d = collect(); d.refsFull = refs; d.prodsFull = prods; d._t = Date.now(); ls(key, d); clearTimeout(wzT); wzT = setTimeout(function () { post({ action: 'wizdraft', data: JSON.stringify(d) }).then(function (j) { if (j && !j.ok && j.error && wzE !== j.error) { wzE = j.error; toast(j.error, 'error'); } else if (j && j.ok) wzE = ''; }).catch(function () {}); }, 3000); }
    W.addEventListener('input', saveDraft); W.addEventListener('change', saveDraft); W.addEventListener('change', function () { previewMock(collect()); });
    $('#cp-refs').addEventListener('click', function (e) { var b = e.target.closest('[data-rm]'); if (!b) return; refs.splice(+b.dataset.rm, 1); paintRefs(); saveDraft(); if (typeof syncPresets === 'function') syncPresets(); });
    // صور المنتج: حذف، مكتبة، رفع (6 كحد أقصى)
    var prodsEl = $('#cp-prods');
    if (prodsEl) prodsEl.addEventListener('click', function (e) { var b = e.target.closest('[data-pm]'); if (!b) return; prods.splice(+b.dataset.pm, 1); paintProds(); saveDraft(); });
    var prodLib = $('#cp-prod-lib');
    if (prodLib && window.mediaPick) prodLib.addEventListener('click', function () {
      window.mediaPick({ accept: 'image', multiple: true }).then(function (items) { if (!items || !items.length) return;
        var room = 6 - prods.length; var have = {}; prods.forEach(function (r) { have[r.id] = 1; });
        items.filter(function (it) { return it && it.id && !have[it.id]; }).slice(0, room).forEach(function (it) { prods.push({ id: it.id, thumb: it.thumb || it.url }); });
        paintProds(); saveDraft(); }).catch(function () {}); });
    else if (prodLib) prodLib.style.display = 'none';
    var prodIn = $('#cp-prod-in');
    if (prodIn) prodIn.addEventListener('change', function () {
      var all = [].slice.call(this.files); this.value = ''; var room = 6 - prods.length; if (room <= 0) return toast(T.refMaxP, 'error'); up(1);
      Promise.all(all.slice(0, room).map(shrink)).then(function (fs) { if (!fs.length) return;
        toast(T.uploading, 'info');
        return post({ action: 'ref' }, fs).then(function (j) { if (!j.ok) return toast(j.error || T.err, 'error'); if (prods.length + j.items.length > 6) toast(T.refMaxP, 'error'); prods = prods.concat(j.items).slice(0, 6); paintProds(); saveDraft(); upMsg(j); }); }).catch(function () { toast(T.err, 'error'); }).then(function () { up(-1); });
    });
    // PDF مرجعي: كل صفحة تتحول لصورة JPEG في المتصفح، فالذكاء الاصطناعي يشوفها زي الصور بالظبط
    function pdfPages(f, max) { return window.extractKit.loadPdf().then(function (lib) { return f.arrayBuffer().then(function (b) { return lib.getDocument({ data: b }).promise; }); }).then(function (doc) {
      var out = [], n = Math.min(doc.numPages, max);
      return (function pg(i) { if (i > n) return out; return doc.getPage(i).then(function (page) { var v = page.getViewport({ scale: 1 }), sc = Math.min(2, 1400 / Math.max(v.width, v.height)), vp = page.getViewport({ scale: sc }), c = document.createElement('canvas'); c.width = vp.width; c.height = vp.height;
        return page.render({ canvasContext: c.getContext('2d'), viewport: vp }).promise.then(function () { return new Promise(function (ok) { c.toBlob(function (bl) { out.push(new File([bl], f.name.replace(/\.pdf$/i, '') + '-p' + i + '.jpg', { type: 'image/jpeg' })); ok(); }, 'image/jpeg', 0.88); }); }).then(function () { return pg(i + 1); }); }); })(1); }); }
    // صورة كبيرة (كاميرا/تصميم 10MB) بتتصغر في المتصفح لـ 1600 بكسل قبل الرفع: أسرع، ومابتعديش حد الرفع في السيرفر
    function shrink(f) { if (!/^image\/(jpeg|png|webp)$/.test(f.type) || f.size < 1500000) return Promise.resolve(f);
      return new Promise(function (ok) { var u = URL.createObjectURL(f), im = new Image(); im.onload = function () { var k = Math.min(1, 1600 / Math.max(im.width, im.height)), c = document.createElement('canvas'); c.width = Math.round(im.width * k); c.height = Math.round(im.height * k); var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(im, 0, 0, c.width, c.height); URL.revokeObjectURL(u);
        c.toBlob(function (bl) { ok(bl ? new File([bl], f.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : f); }, 'image/jpeg', 0.88); }; im.onerror = function () { URL.revokeObjectURL(u); ok(f); }; im.src = u; }); }
    var libBtn = $('#cp-ref-lib');
    if (libBtn && window.mediaPick) libBtn.addEventListener('click', function () {
      window.mediaPick({ accept: 'image', multiple: true }).then(function (items) { if (!items || !items.length) return;
        var room = 12 - refs.length; var have = {}; refs.forEach(function (r) { have[r.id] = 1; });
        items.filter(function (it) { return it && it.id && !have[it.id]; }).slice(0, room).forEach(function (it) { refs.push({ id: it.id, thumb: it.thumb || it.url }); });
        paintRefs(); saveDraft(); if (typeof lprev === 'function') lprev(); }).catch(function () {}); });
    else if (libBtn) libBtn.style.display = 'none';
    $('#cp-ref-in').addEventListener('change', function () {
      var all = [].slice.call(this.files); this.value = ''; var room = 12 - refs.length; if (room <= 0) return toast(T.refMax, 'error'); up(1);
      var pdfs = all.filter(function (f) { return /pdf$/i.test(f.type) || /\.pdf$/i.test(f.name); }), imgs = all.filter(function (f) { return pdfs.indexOf(f) < 0; });
      if (pdfs.length) toast(T.pdfPages, 'info');
      pdfs.reduce(function (pr, f) { return pr.then(function (acc) { return acc.length >= room ? acc : pdfPages(f, room - acc.length).then(function (pp) { return acc.concat(pp); }); }); }, Promise.resolve(imgs.slice(0, room)))
      .then(function (fs) { return Promise.all(fs.slice(0, room).map(shrink)); })
      .then(function (fs) { if (!fs.length) return;
      toast(T.uploading, 'info');
      return post({ action: 'ref' }, fs).then(function (j) { if (!j.ok) return toast(j.error || T.err, 'error'); if (refs.length + j.items.length > 12) toast(T.refMax, 'error'); refs = refs.concat(j.items).slice(0, 12); paintRefs(); saveDraft(); upMsg(j); }); }).catch(function () { toast(T.err, 'error'); }).then(function () { up(-1); });
    });
    // نماذج مرجعية جاهزة: اختيار محلي فقط - تُقرأ من القرص وقت التوليد، ولا تُضاف لمكتبة الوسائط
    function syncPresets() {
      $$('.cp-ref-preset', W).forEach(function (b) {
        var on = refs.some(function (r) { return r.preset && String(r.k) === String(b.dataset.k); });
        var img = b.querySelector('img'); if (img) { img.style.outline = on ? '3px solid #078248' : ''; img.style.outlineOffset = '1px'; }
        var ov = b.querySelector('[data-ov]'); if (ov) { ov.style.opacity = on ? '1' : ''; ov.textContent = on ? '✓' : '+'; ov.style.background = on ? 'rgba(7,138,76,.55)' : ''; }
      });
    }
    $$('.cp-ref-preset', W).forEach(function (b) {
      b.addEventListener('click', function () {
        var k = String(b.dataset.k), idx = -1;
        for (var i = 0; i < refs.length; i++) { if (refs[i].preset && String(refs[i].k) === k) { idx = i; break; } }
        if (idx >= 0) refs.splice(idx, 1);
        else { if (refs.length >= 12) return toast(T.refMax, 'error'); refs.push({ preset: true, k: k, id: 'preset-' + k, thumb: 'assets/ref-presets/ref' + k + '.webp' }); }
        paintRefs(); saveDraft(); syncPresets(); previewMock(collect()); if (typeof lprev === 'function') lprev();
      });
    });
    syncPresets();
    // معاينة خط العناوين + التأثير الحيّة
    var fsel = $('#cp-font-sel'), fprev = $('#cp-font-prev'), fxsel = $('#cp-fx-sel');
    function fxStyle(fx) {
      switch (fx) {
        case 'shadow': return { textShadow: '3px 3px 0 rgba(8,16,12,.6)', webkitTextStroke: '' };
        case 'outline': return { textShadow: '', webkitTextStroke: '2px #0F1612' };
        case 'sticker': return { textShadow: '4px 5px 6px rgba(0,0,0,.5)', webkitTextStroke: '6px #ffffff', paintOrder: 'stroke fill' };
        case '3d': return { textShadow: '1px 1px 0 #0B120F,2px 2px 0 #0B120F,3px 3px 0 #0B120F,4px 4px 0 #0B120F,6px 6px 8px rgba(0,0,0,.45)', webkitTextStroke: '' };
        case 'gold': return { textShadow: '0 2px 0 #4a3608,0 4px 6px rgba(0,0,0,.5)', webkitTextStroke: '', gold: true };
        case 'glow': return { textShadow: '0 0 10px #5EDE9B,0 0 20px #078248,0 0 30px #078248', webkitTextStroke: '' };
        default: return { textShadow: '', webkitTextStroke: '' };
      }
    }
    function applyFx(el, s) {
      el.style.textShadow = s.textShadow || '';
      el.style.webkitTextStroke = s.webkitTextStroke || '';
      el.style.paintOrder = s.paintOrder || '';
      if (s.gold) { el.style.background = 'linear-gradient(180deg,#fff7cc,#f5d142 42%,#c9971f 60%,#8a6a16)'; el.style.webkitBackgroundClip = 'text'; el.style.backgroundClip = 'text'; el.style.webkitTextFillColor = 'transparent'; }
      else { el.style.background = ''; el.style.webkitBackgroundClip = ''; el.style.backgroundClip = ''; el.style.webkitTextFillColor = ''; }
    }
    function fontPrev() {
      if (!fprev) return;
      if (fsel) { var o = fsel.options[fsel.selectedIndex], fam = o ? o.getAttribute('data-fam') : ''; fprev.style.fontFamily = fam ? ("'" + fam + "',sans-serif") : ''; }
      var s = fxStyle(fxsel ? fxsel.value : 'none');
      applyFx(fprev, s);
      Array.prototype.forEach.call(fprev.children, function (ch) { applyFx(ch, s); });
    }
    if (fsel) fsel.addEventListener('change', function () { fontPrev(); saveDraft(); });
    if (fxsel) fxsel.addEventListener('change', function () { fontPrev(); saveDraft(); });
    fontPrev();
    var va = $('#cpz-va'), vaS = function () { if (va) va.hidden = !W.video.checked; }; W.addEventListener('change', vaS); vaS();
    var pvB = $('#cpz-pvb'), side = $('.cpw-side'); if (pvB && side) pvB.addEventListener('click', function () { var on = side.classList.toggle('cpz-open'); pvB.setAttribute('aria-expanded', on); previewMock(collect()); });
    if (pvB && side) { var pvX = function () { side.classList.remove('cpz-open'); pvB.setAttribute('aria-expanded', 'false'); }; document.addEventListener('click', function (e) { if (side.classList.contains('cpz-open') && !side.contains(e.target) && !pvB.contains(e.target)) pvX(); }); document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && side.classList.contains('cpz-open')) { pvX(); pvB.focus(); } }); }
    if (window.CPWiz) CPWiz.start({ wk: dr && dr.wk, W: W, C: C, esc: esc, fmt: fmt, ask: ask, post: post, toast: toast, collect: collect, save: saveDraft, okStep: okStep, last: nSteps - 1,
      show: show, apply: function (s) { applyDraft(s, true); syncDMode(); syncPresets(); fontPrev(); dial(); lprev(); lthumb(); saveDraft(); previewMock(collect()); }, clear: function () { clearTimeout(wzT); ls(key, null); try { sessionStorage.removeItem(key + '_s'); } catch (e) {} return post({ action: 'wizdraft', data: '' }); } });
    var asking = false;
    W.addEventListener('submit', function (e) {
      e.preventDefault(); if (asking) return; if (!C.canAi) return toast(T.needAi, 'error'); if (ups) return toast(T.upWait, 'info'); for (var si = 0; si < nSteps; si++) if (!okStep(si)) return; var d = collect(), bn = +d.count, bc = C.txtCost > 0 ? (bn * C.txtCost).toFixed(2) : '';
      asking = true; (bn > 40 && C.z ? ask(bc ? fmt(C.z.big, bn, bc) : fmt(C.z.big0, bn)) : Promise.resolve(true)).then(function (ok) { asking = false; if (ok && !$('#cp-go').disabled) send(d); }); });
    var sent = false; window.addEventListener('pageshow', function (e) { if (e.persisted && sent) location.reload(); }); // الرجوع بعد الإنشاء يفتح معالجًا فارغًا
    function send(d) {
      var b = $('#cp-go'); b.disabled = true; b.setAttribute('aria-busy', 'true'); b.classList.add('cpw-busy');
      function free() { b.removeAttribute('aria-busy'); b.classList.remove('cpw-busy'); up(0); }
      var rid = ls(key + '_rid'); if (typeof rid !== 'string' || !rid) { rid = Date.now().toString(36) + Math.random().toString(36).slice(2, 12); ls(key + '_rid', rid); } // يبقى حتى يصل الرد: إعادة الإرسال بعد انقطاع لا تنشئ خطة ثانية
      clearTimeout(wzT); post({ action: 'create', data: JSON.stringify(d), rid: rid }).then(function (j) { if (!j.ok) { free(); return toast(j.error || T.err, 'error'); } ls(key, null); ls(key + '_rid', null); try { sessionStorage.removeItem(key + '_s'); } catch (e) {} sent = true; location.href = j.url; })
        .catch(function () { free(); toast(T.unsaved, 'error'); }); // المسودة لسه محفوظة
    }
    up(0); return;
  }

  /* ---------- الخطة: التوليد ---------- */
  var P = C.plan, items = [], sel = {}, filter = '', query = '', view = 'list', running = false, loaded = false, errs = 0, again = null, seen = {};
  var prog = $('#cp-prog');
  // الوقت الباقي من سرعة الكتابة الفعلية في هذه الجلسة، ولا يظهر قبل أن يجهز منشوران
  var spd = null;
  function leftTxt(s, live) { if (!live || P.stage !== 'posts' || !C.z) { spd = null; return ''; } if (!spd || spd.r > P.ready) spd = { t: Date.now(), r: P.ready }; var dn = P.ready - spd.r; if (dn < 2) return '';
    var m = Math.round((Date.now() - spd.t) / dn * (P.count - P.ready) / 60000); return fmt(C.z.left, m < 1 ? C.z.less : fmt(C.z.mins, m)); }
  function paintProg(s, note, retry) { if (goneP) return;
    P = Object.assign(P, s);
    var pct = P.count ? Math.round(100 * P.ready / P.count) : 0, txt; if (P.status === 'review' || P.status === 'done') pct = 100;
    if (P.status === 'generating') txt = P.stage === 'regen' ? T.stRegen : P.stage === 'visual' ? T.stVisual : P.stage === 'outline' ? T.stOutline : fmt(T.stPosts, P.ready, P.count);
    else if (P.status === 'paused') txt = !P.error && T.stStopped && (P.stage === 'outline' || P.stage === 'visual') ? T.stStopped : T.stPaused; else if (P.status === 'topics') txt = P.topics ? fmt(T.stTopics || 'راجع الأفكار (%s) واحذف ما لا تريده، ثم ولّد النصوص', left()) : T.noIdeas; else txt = T.stReview;
    var none = P.status === 'review' && !P.topics; if (none) { txt = T.noPosts; pct = 0; } // أُوقفت قبل أول فكرة
    var ctl = P.canEdit !== 0, live = P.status === 'generating', secs = live && P._t0 ? Math.round((Date.now() - P._t0) / 1000) : 0;
    var html = '<div class="flex flex-wrap items-center gap-3">' + (live ? '<span class="w-4 h-4 rounded-full border-2 border-brand-600 border-t-transparent animate-spin"></span>' : '') + '<b class="text-ink-900">' + esc(txt) + '</b>' + '<span class="text-xs text-ink-400 tabular-nums" data-el></span><span class="text-xs text-ink-500">' + esc(leftTxt(s, live)) + '</span>' + '<span class="flex-1"></span>'
      + (P.status === 'topics' && C.canAi ? '<button type="button" id="cp-genposts" class="btn-primary !py-1.5"' + (left() ? '' : ' disabled') + '>' + esc(fmt(T.genPosts || 'ولّد النصوص للأفكار المعتمدة (%s)', left())) + fwd + '</button>' : '')
      + (P.status === 'review' && !P.held && (left() || none) && ctl && C.canAi ? '<button type="button" id="cp-resume" class="btn-primary !py-1.5">' + esc(none ? T.resume : fmt(T.contGen, left())) + '</button>' : '')
      + (P.held ? '<span class="text-xs font-bold text-amber-700 bg-amber-50 rounded-full px-2.5 py-1">' + esc(T.held) + '</span>' + (ctl && C.canAi ? '<button type="button" id="cp-unhold" class="btn-primary !py-1.5">▶ ' + esc(T.resumeH) + '</button>' : '') : (live && ctl ? '<button type="button" id="cp-hold" class="btn-ghost !py-1.5">⏸ ' + esc(T.pause) + '</button>' : ''))
      + (ctl && C.canAi && !P.held && (P.status === 'paused' || (P.status === 'generating' && P.error)) ? '<button type="button" id="cp-resume" class="btn-primary !py-1.5">' + esc(T.resume) + '</button>' + (P.bad && T.aiUrl ? '<a href="' + esc(T.aiUrl) + '" class="btn-ghost !py-1.5">' + esc(T.aiPick) + '</a>' : '') : '') + (ctl && (P.status === 'generating' || (P.status === 'paused' && (P.error || (P.stage !== 'outline' && P.stage !== 'visual')))) ? '<button type="button" id="cp-stop" class="btn-ghost !py-1.5 !text-rose-600 hover:!bg-rose-50">' + esc(T.stop) + '</button>' : '') + '</div>'
      + '<div class="mt-2 h-2 rounded-full bg-ink-100 overflow-hidden" role="progressbar" aria-label="' + esc(T.progN) + '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + pct + '" aria-valuetext="' + esc(txt) + '"><div class="h-full bg-brand-600 transition-all" style="width:' + pct + '%"></div></div>'
      + (P.error ? '<p class="text-xs text-red-600 mt-2">' + esc(P.error) + '</p>' : '')
      , foot = (note ? '<p class="text-xs text-amber-700 mt-2">' + esc(note) + (retry ? ' <button type="button" class="link font-bold" data-again>' + esc(T.retry) + '</button>' : '') + '</p>' : (P.status === 'generating' ? '<p class="text-xs text-ink-500 mt-2">' + esc(T.bg) + '</p>' : ''));
    // تُعاد كتابة الجزء الذي تغيّر وحده: ما طواه المستخدم يبقى مطويًا، والتركيز وموضع التمرير لا يضيعان
    if (!$('[data-pg]', prog)) prog.innerHTML = '<p class="sr-only" role="status" data-say></p><div data-pg="h"></div><div data-pg="q"></div><div data-pg="l"></div><div data-pg="f"></div>';
    $$('[data-exp]').forEach(function (x) { x.classList.toggle('hidden', !P.ready); }); // لا ملف قبل أن تُكتب النصوص
    part('h', html); part('q', queueHtml()); if (part('l', logHtml())) scrollLog(); part('f', foot);
    var say = $('[data-say]', prog); if (say.textContent !== txt) say.textContent = txt; // يُنطق عند تغيّر العدد أو المرحلة فقط، لا كل ثانية
    var el = $('[data-el]', prog), et = live && secs > 5 ? fmt(T.elapsed, secs) + (P.busy ? ' · ' + T.busyBg : '') : ''; if (el && el.textContent !== et) el.textContent = et;
  }
  var parts = {};
  function part(k, h) { if (parts[k] === h) return false; var d = $('[data-pg="' + k + '"]', prog), o = $('details', d), op = o && o.open, sc = o && $('ol', o), y = sc ? sc.scrollTop : 0, a = document.activeElement, f = d.contains(a) ? (a.id ? '#' + a.id : a.dataset.id ? '[data-id="' + a.dataset.id + '"]' : a.tagName === 'SUMMARY' ? 'summary' : '') : '';
    parts[k] = h; d.innerHTML = h; var n = $('details', d); if (o && n) { n.open = op; if (k === 'q') $('ol', n).scrollTop = y; } if (f) { var t = $(f, d); if (t) t.focus({ preventScroll: true }); } return true; }
  function left() { return (P.queue || []).filter(function (x) { return !x.skipped; }).length; } // أفكار لم تُكتب بعد أن أوقف المستخدم التوليد
  function queueHtml() { var q = P.queue || []; if (!q.length || !(P.status === 'generating' || P.status === 'paused')) return ''; // في مرحلة الأفكار تظهر البطاقات وحدها
    var first = true;
    return '<details class="mt-3" open><summary class="cursor-pointer text-xs font-bold text-ink-500">' + esc(T.queueT) + ' (' + q.length + ')</summary><ol class="mt-1 max-h-56 overflow-y-auto rounded-xl border border-ink-100 divide-y divide-ink-100 text-sm">'
      + q.map(function (x) { var nx = !x.skipped && first; if (nx) first = false;
        return '<li class="flex items-center gap-2 px-3 py-2' + (x.skipped ? ' opacity-50' : '') + '"><span class="w-6 h-6 rounded-full grid place-items-center text-xs font-bold shrink-0 ' + (nx ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-600') + '">' + x.seq + '</span><span class="min-w-0 flex-1 truncate' + (x.skipped ? ' line-through' : '') + '" dir="auto">' + esc(x.title || ('#' + x.seq)) + '</span>'
          + (nx && P.status === 'generating' ? '<span class="text-xs text-brand-700 font-bold shrink-0">' + esc(T.next) + '</span>' : '') + (x.skipped ? '<span class="text-xs text-ink-500 shrink-0">' + esc(T.skipped) + '</span>' : '')
          + (P.canEdit === 0 ? '' : '<button type="button" class="cp-skip min-h-8 px-2 text-xs font-bold shrink-0 ' + (x.skipped ? 'text-brand-700' : 'text-rose-600') + '" data-id="' + x.id + '" data-on="' + (x.skipped ? 0 : 1) + '">' + esc(x.skipped ? T.unskip : T.skip) + '</button>') + '</li>'; }).join('') + '</ol></details>'; }
  function logHtml() { var l = (P.log || []).slice(-60); if (!l.length) return '';
    var c = { ok: 'text-lime-700', err: 'text-red-600', warn: 'text-amber-700', info: 'text-ink-600' };
    if (P.status !== 'generating' && P.status !== 'paused' && !l.some(function (x) { return x.k === 'err' || x.k === 'warn'; })) return '';
    return '<details class="mt-3"' + (P.status === 'generating' || P.status === 'paused' ? ' open' : '') + '><summary class="cursor-pointer text-xs font-bold text-ink-500">' + esc(T.logT) + ' (' + (P.log || []).length + ')</summary><ol id="cp-log" class="mt-1 max-h-56 overflow-y-auto rounded-xl bg-ink-50 p-2 text-xs space-y-0.5">'
      + l.map(function (x) { return '<li class="flex gap-2 ' + (c[x.k] || '') + '"><span class="text-ink-400 tabular-nums shrink-0" dir="ltr">' + esc(x.t) + '</span><span class="shrink-0 text-ink-400">[' + esc(x.src === 'bg' ? T.srcBg : T.srcPage) + ']</span><span class="min-w-0 break-words" dir="auto">' + esc(x.m) + '</span></li>'; }).join('') + '</ol></details>'; }
  function scrollLog() { var o = document.getElementById('cp-log'); if (o) o.scrollTop = o.scrollHeight; }
  document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('[data-again]'); if (!b) return; errs = 0; paintProg({}); loop(); });
  function loop() {
    if (running) return; running = true; clearTimeout(again);
    (function next() {
      if (P.status !== 'generating' || P.held) { running = false; return; }
      P._t0 = P._t0 || Date.now(); var tick = setInterval(function () { paintProg({}); }, 1000), poll = setInterval(function () { post({ action: 'status' }).then(function (s) { if (s.ok) { P.log = s.log; P.ready = s.ready; P.human = s.human; P.queue = s.queue; P.held = s.held; } }).catch(function () {}); }, 6000);
      var stopT = function () { clearInterval(tick); clearInterval(poll); };
      post({ action: 'step' }).then(function (j) {
        stopT(); P._t0 = 0; P.busy = !!j.busy;
        if (!j.ok && j._st === 404) return gone(); if (!j.ok) { errs++; running = false; if (errs > 3) { paintProg({}, j.error || T.err, true); return; } paintProg({}, j.error || T.err); again = setTimeout(loop, 5000 * errs); return; } errs = 0; // خطأ عابر: نعيد وحدنا ثلاث مرات ثم نترك زر الإعادة
        var before = P.ready; paintProg(j);
        if (j.ready !== before || j.human !== P._h || j.topics !== items.length) { P._h = j.human; load(); }
        if (j.status !== 'generating' || j.held) { running = false; load(); return; }
        setTimeout(next, j.busy ? 4000 : j.error ? 6000 : 300);
      }).catch(function () { stopT(); P._t0 = 0; // رد مش JSON (مهلة السيرفر 504/502) أو النت فصل: نعيد المحاولة لوحدنا، والخطأ بيتسجل على السيرفر
        paintProg({}, T.offline); setTimeout(function () { post({ action: 'status' }).then(function (s) { if (s.ok) paintProg(s); running = false; loop(); }).catch(function () { running = false; setTimeout(loop, 15000); }); }, 5000); });
    })();
  }
  // حُذفت الخطة من مكان آخر: رسالة واحدة ورابط، ونص لم يُحفظ يبقى ليُنسخ
  var goneP = false;
  function gone() { if (goneP) return; goneP = true; running = true; clearTimeout(again); prog.innerHTML = '<p role="alert" class="text-ink-900">' + esc(T.gone) + '</p><a class="btn-primary mt-3" href="' + esc(C.url) + '">' + esc(T.allPlans) + '</a>'; bar.classList.add('hidden'); fl.classList.add('hidden'); $('#cpx-stats').classList.add('hidden'); if (!editing()) list.innerHTML = ''; }
  function failT(b) { return function () { if (b) b.disabled = false; toast(T.netFail, 'error'); }; }
  function act(b, d, ok) { if (b) b.disabled = true; return post(d).then(function (j) { if (b) b.disabled = false; if (!j || !j.ok) return toast((j && j.error) || T.err, 'error'); ok(j); }).catch(failT(b)); } // زر → طلب → خطأ ظاهر دائمًا
  window.addEventListener('online', function () { paintProg({}); loop(); load(); });
  document.addEventListener('visibilitychange', function () { if (!document.hidden && !goneP) post({ action: 'status' }).then(function (j) { if (j._st === 404) return gone(); if (j.ok) { paintProg(j); load(); loop(); } }).catch(function () {}); });
  document.addEventListener('click', function (e) { if (e.target.id === 'cp-hold') act(e.target, { action: 'pause' }, paintProg); });
  document.addEventListener('click', function (e) { if (e.target.id === 'cp-unhold') act(e.target, { action: 'resume' }, function (j) { paintProg(j); loop(); load(); }); });
  document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('.cp-skip'); if (!b) return; act(b, { action: 'skip', id: b.dataset.id, on: b.dataset.on }, function (j) { paintProg(j); load(); }); });
  document.addEventListener('click', function (e) { if (e.target.id === 'cp-resume') act(e.target, { action: 'resume' }, function (j) { paintProg(j); loop(); }); });
  document.addEventListener('click', function (e) { var g = e.target.closest && e.target.closest('#cp-genposts'); if (!g) return; g.disabled = true; post({ action: 'genposts' }).then(function (j) { if (!j.ok) { g.disabled = false; return toast(j.error || T.err, 'error'); } P.status = 'generating'; P.stage = 'posts'; paintProg(j); paint(); loop(); }).catch(function () { g.disabled = false; toast(T.netFail, 'error'); }); });
  document.addEventListener('click', function (e) { if (e.target.id === 'cp-stop') { ask(T.stopAsk, { danger: true, ok: T.stopOk || undefined }).then(function (ok) { if (!ok) return; act(e.target, { action: 'stop' }, function (j) { running = false; paintProg(j); load(); }); }); } });

  /* ---------- المراجعة ---------- */
  var list = $('#cp-list'), bar = $('#cp-bar');
  function words(s) { return (String(s || '').trim().match(/\S+/g) || []).length; }
  // طول X كما يحسبه X: الرابط 23، والإيموجي حرفان. وبلغتين تُنشر تغريدتان
  function xLen(s) { var n = 0; s = String(s || '').replace(/https?:\/\/\S+/gi, function () { n += 23; return ''; }); Array.from(s).forEach(function (c) { var o = c.codePointAt(0); n += (o <= 4351 || (o >= 8192 && o <= 8205) || (o >= 8208 && o <= 8223) || (o >= 8242 && o <= 8247)) ? 1 : 2; }); return n; }
  function xParts(s) { var o = [], last = ''; String(s || '').trim().split(/\n+/).forEach(function (p) { p = p.trim(); if (!p) return; var q = p.replace(/https?:\/\/\S+|#\S+|\S+@\S+/g, ' '), a = (q.match(/[\u0621-\u064A]/g) || []).length, l = (q.match(/[A-Za-z]/g) || []).length, k = a + l < 4 ? (last || 'ar') : a >= l ? 'ar' : 'en'; if (k !== last) { o.push(p); last = k; } else o[o.length - 1] += '\n' + p; }); return o.length === 2 ? o : [String(s || '')]; }
  function xOver(s) { return xLen(s) > 280 && xParts(s).some(function (p) { return xLen(p) > 280; }); }
  function xMeta(s) { var n = xLen(s), p = n > 280 ? xParts(s) : []; return p.length === 2 ? fmt(T.xTwo, xLen(p[0]), xLen(p[1])) : n + ' / 280'; }
  function factsHtml(it) { var f = it.facts || []; if (!f.length) return ''; var bad = f.filter(function (x) { return !x[1]; }).length;
    return '<details class="cpx-fx' + (bad ? ' bad' : '') + '"' + (det[it.id + ':cpx-fx'] ? ' open' : '') + '><summary>' + uic(bad ? 'alert' : 'check', 'w-4 h-4') + ' ' + esc(T.facts) + ' (' + f.length + ')' + (bad ? ' · ' + esc(T.fNo) + ' ' + bad : '') + '</summary><ul>' + f.map(function (x) { return '<li class="' + (x[1] ? 'ok' : 'no') + '"><b dir="auto">' + esc(x[0]) + '</b><span dir="auto">' + esc(x[1] ? T.fOk + ': ' + x[2] : T.fNo) + '</span></li>'; }).join('') + '</ul></details>'; }
  function altsHtml(it) { var a = ((it.topic || {}).alts || []).filter(function (h) { return h !== it.headline; }); if (!a.length || ['draft', 'approved', 'rejected'].indexOf(it.status) < 0) return '';
    return '<div class="cpx-alts"><small>' + esc(T.alts) + '</small>' + a.map(function (h) { return '<button type="button" data-useh="' + esc(h) + '" title="' + esc(T.useH) + '" dir="auto">' + esc(h.replace(/[«»]/g, '').replace(/\n/g, ' · ')) + '</button>'; }).join('') + '</div>'; }
  function block(label, text, field, it, en) {
    if (!text && field !== 'linkedin') return '';
    var meta = field === 'linkedin' ? fmt(T.words, words(text)) : field === 'x' ? xMeta(text) : field === 'ig' ? fmt(T.chars, [].slice.call(text || '').length) : '';
    return '<section class="rounded-xl border border-ink-200 p-3 min-w-0"><div class="flex items-center gap-2 mb-1"><b class="text-xs text-ink-500">' + esc(label) + '</b><span class="text-[11px] ' + (field === 'x' && xOver(text) ? 'text-red-600' : 'text-ink-400') + '">' + esc(meta) + '</span><span class="flex-1"></span>'
      + '<button type="button" data-copy="' + field + '" class="text-xs link">' + esc(T.copy) + '</button>' + (it.status === 'draft' || it.status === 'approved' || it.status === 'rejected' ? ' <button type="button" data-edit="' + field + '" class="text-xs link">' + esc(T.edit) + '</button>' : '')
      + (C.canAi && ['linkedin', 'x', 'headline', 'image_prompt'].indexOf(field) >= 0 && ['draft', 'approved', 'rejected'].indexOf(it.status) >= 0 ? ' <button type="button" data-refield="' + field + '" class="text-xs link" title="' + esc(T.reField || 'إعادة توليد هذا الحقل فقط') + '">↻ ' + esc(T.reFieldBtn) + '</button>' : '')
      + (C.canAi && (field === 'image_prompt' || field === 'video_prompt') && ['draft', 'approved'].indexOf(it.status) >= 0 ? ' <button type="button" data-gen1="' + (field === 'image_prompt' ? 'image' : 'video') + '" class="text-xs font-semibold text-brand-700 hover:underline">' + esc(T.genOne) + '</button>' : '') + '</div>'
      + '<div class="cp-txt text-sm whitespace-pre-wrap break-words" ' + (en ? 'dir="ltr"' : 'dir="auto"') + '>' + esc(text) + '</div>'
      + ((field === 'image_prompt' || field === 'video_prompt') && C.lang !== 'en' ? '<p class="text-[11px] text-ink-400 mt-1">' + esc(T.enNote) + '</p>' : '')
      + (field === 'image_prompt' ? refStrip(it) : '')
      + '</section>';
  }
  function presetThumb(k) { return 'assets/ref-presets/ref' + k + '.webp'; }
  // قائمة الصور المرجعية الفعلية لمنشور: مراجعه الخاصة إن وُجدت، وإلا مراجع الخطة
  function refListFor(it) {
    if (it && it.ref_ov) {
      var o = it.ref_ov, out = [];
      (o.products || []).forEach(function (r) { out.push({ thumb: r.thumb, full: r.full, kind: 'product' }); });
      (o.refs || []).forEach(function (r) { out.push({ thumb: r.thumb, full: r.full, kind: 'ref' }); });
      (o.presets || []).forEach(function (k) { out.push({ thumb: presetThumb(k), full: presetThumb(k), kind: 'ref' }); });
      return out;
    }
    return (P && P.refs) ? P.refs.slice() : [];
  }
  function refStrip(it) {
    var list = refListFor(it), own = !!(it && it.ref_ov), canEdit = it && ['draft', 'approved', 'rejected', 'pending'].indexOf(it.status) >= 0;
    return '<div class="mt-2 pt-2 border-t border-ink-100"><div class="flex items-center gap-2 mb-1"><div class="text-[11px] text-ink-400">' + esc(T.refsUsed || 'الصور المرجعية المرسلة') + (own ? ' <span class="text-brand-600">• ' + esc(T.refsOwn || 'خاصة بهذا المنشور') + '</span>' : '') + '</div>'
      + (canEdit ? '<button type="button" data-refedit class="text-[11px] link ms-auto">' + esc(T.refsEdit || 'تغيير') + '</button>' : '') + '</div>'
      + (list.length ? '<div class="flex flex-wrap gap-1.5">' + list.map(function (r) { return '<a href="' + esc(r.full) + '" target="_blank" title="' + esc(r.kind === 'product' ? (T.refProduct || 'صورة منتج') : (T.refsUsed || 'مرجع')) + '"><img src="' + esc(r.thumb) + '" class="w-14 h-16 object-cover rounded-lg border ' + (r.kind === 'product' ? 'border-emerald-300 ring-1 ring-emerald-200' : 'border-ink-200') + '" alt="" loading="lazy"></a>'; }).join('') + '</div>'
        : '<div class="text-[11px] text-ink-400">' + esc(T.refsNone || 'لا توجد صور مرجعية') + '</div>') + '</div>';
  }
  /* ---------- منتقي المراجع لكل منشور ---------- */
  function openRefPicker(it) {
    var src = (P && P.ref_src) || { refs: [], products: [], presets: [] };
    var st = it.ref_ov
      ? { products: (it.ref_ov.products || []).slice(), refs: (it.ref_ov.refs || []).slice(), presets: (it.ref_ov.presets || []).slice() }
      : { products: (src.products || []).slice(), refs: (src.refs || []).slice(), presets: (src.presets || []).slice() };
    var usePlan = !it.ref_ov, back = document.activeElement; // usePlan: المنشور يتبع مراجع الحملة حتى لو تغيّرت
    var ov = document.createElement('div');
    ov.className = 'fixed inset-0 z-50 flex items-center justify-center p-4';
    ov.style.background = 'rgba(8,21,16,.55)';
    function chip(r, grp) { return '<span class="relative inline-block"><img src="' + esc(r.thumb) + '" class="w-16 h-20 object-cover rounded-xl border border-ink-200" alt=""><button type="button" data-rmv="' + grp + '" data-id="' + r.id + '" class="absolute -top-1.5 -end-1.5 w-6 h-6 rounded-full bg-white border border-ink-200 text-xs leading-none" aria-label="' + esc(T.remove) + '">×</button></span>'; }
    function render() {
      ov.querySelector('[data-prodbox]').innerHTML = st.products.map(function (r) { return chip(r, 'products'); }).join('') || '<span class="text-xs text-ink-400">' + esc(T.refNoProd || 'لا صورة منتج') + '</span>';
      ov.querySelector('[data-refbox]').innerHTML = st.refs.map(function (r) { return chip(r, 'refs'); }).join('') || '<span class="text-xs text-ink-400">' + esc(T.refsNone || 'لا توجد صور مرجعية') + '</span>';
      Array.prototype.forEach.call(ov.querySelectorAll('[data-pre]'), function (b) { b.classList.toggle('ring-2', st.presets.indexOf(b.dataset.pre) >= 0); b.classList.toggle('ring-brand-500', st.presets.indexOf(b.dataset.pre) >= 0); });
    }
    ov.innerHTML = '<div class="card w-full max-w-lg max-h-[90vh] overflow-auto p-5" role="dialog" aria-modal="true" aria-label="' + esc(T.refsEditTitle) + '">'
      + '<div class="flex items-center gap-2 mb-1"><b class="text-ink-900">' + esc(T.refsEditTitle || 'مراجع هذا المنشور') + '</b><span class="badge ms-1">#' + it.seq + '</span><button type="button" data-x class="btn-ghost !py-1 !px-2 ms-auto" aria-label="' + esc(T.close) + '">×</button></div>'
      + '<p class="text-xs text-ink-500 mb-4">' + esc(T.refsEditHint || 'صور خاصة بهذا المنشور فقط تتجاوز مراجع الحملة عند توليد الصورة. المنتج يظهر كما هو، والمراجع للستايل فقط.') + '</p>'
      + '<div class="mb-4"><div class="flex items-center gap-2 mb-2"><b class="text-xs text-emerald-700">' + uic('image', 'w-4 h-4 inline-block align-[-3px]') + ' ' + esc(T.refProductSec || 'صورة المنتج') + '</b><label class="text-xs link ms-auto cursor-pointer">' + esc(T.refUpload || 'رفع صورة') + '<input type="file" accept="image/*" multiple data-up="products" class="sr-only"></label></div><div data-prodbox class="flex flex-wrap gap-2"></div></div>'
      + '<div class="mb-4"><div class="flex items-center gap-2 mb-2"><b class="text-xs text-ink-700">' + esc(T.refStyleSec || 'مراجع الستايل') + '</b><label class="text-xs link ms-auto cursor-pointer">' + esc(T.refUpload || 'رفع صورة') + '<input type="file" accept="image/*" multiple data-up="refs" class="sr-only"></label></div><div data-refbox class="flex flex-wrap gap-2 mb-2"></div>'
      + '<div class="text-[11px] text-ink-400 mb-1">' + esc(T.refPresets || 'نماذج جاهزة') + '</div><div class="flex flex-wrap gap-2">' + ['1', '2', '3', '4', '5'].map(function (k) { return '<button type="button" data-pre="' + k + '" aria-label="' + esc(T.refPresets) + ' ' + k + '" class="rounded-lg overflow-hidden border border-ink-200"><img src="' + presetThumb(k) + '" class="w-12 h-14 object-cover" alt=""></button>'; }).join('') + '</div></div>'
      + '<div class="flex flex-wrap gap-2 pt-2 border-t border-ink-100"><button type="button" data-save class="btn-primary !py-1.5">' + esc(T.save || 'حفظ') + '</button><button type="button" data-reset class="btn-ghost !py-1.5">' + esc(T.refUsePlan || 'استخدم مراجع الحملة') + '</button><button type="button" data-x class="btn-ghost !py-1.5 ms-auto">' + esc(T.cancel || 'إلغاء') + '</button></div></div>';
    function onKey(e) { if (e.key === 'Escape') { e.preventDefault(); close(); return; } if (e.key !== 'Tab') return; var fs = [].slice.call(ov.querySelectorAll('button,input')), a = fs[0], z = fs[fs.length - 1]; if (!ov.contains(document.activeElement)) { e.preventDefault(); a.focus(); } else if (e.shiftKey && document.activeElement === a) { e.preventDefault(); z.focus(); } else if (!e.shiftKey && document.activeElement === z) { e.preventDefault(); a.focus(); } }
    function close() { document.removeEventListener('keydown', onKey); if (ov.parentNode) ov.parentNode.removeChild(ov); document.body.style.overflow = ''; if (back && back.isConnected) back.focus(); }
    ov.addEventListener('click', function (e) {
      if (e.target === ov || e.target.closest('[data-x]')) return close();
      var b;
      if ((b = e.target.closest('[data-rmv]'))) { var g = b.dataset.rmv; usePlan = false; st[g] = st[g].filter(function (r) { return String(r.id) !== b.dataset.id; }); render(); return; }
      if ((b = e.target.closest('[data-pre]'))) { usePlan = false; var k = b.dataset.pre, i = st.presets.indexOf(k); if (i >= 0) st.presets.splice(i, 1); else st.presets.push(k); render(); return; }
      if (e.target.closest('[data-reset]')) { usePlan = true; st = { products: (src.products || []).slice(), refs: (src.refs || []).slice(), presets: (src.presets || []).slice() }; render(); return; }
      if (e.target.closest('[data-save]')) {
        var payload = { refs: st.refs.map(function (r) { return r.id; }), products: st.products.map(function (r) { return r.id; }), presets: st.presets };
        b = e.target.closest('[data-save]'); b.disabled = true;
        post({ action: 'itemrefs', id: it.id, refs: usePlan ? 'null' : JSON.stringify(payload) }).then(function (j) { if (!j.ok) { b.disabled = false; return toast(j.error || T.err, 'error'); } if (j.item) Object.assign(it, j.item); close(); paint(); toast(T.saved); }).catch(function () { b.disabled = false; toast(T.netFail, 'error'); });
        return;
      }
    });
    ov.addEventListener('change', function (e) {
      var inp = e.target.closest('[data-up]'); if (!inp || !inp.files.length) return;
      var grp = inp.dataset.up, room = 6 - st[grp].length, files = [].slice.call(inp.files).slice(0, Math.max(0, room)); inp.value = ''; if (!files.length) return toast(fmt(T.refMax6, 6), 'error');
      toast(T.uploading || 'جارٍ الرفع…'); post({ action: 'ref' }, files).then(function (j) { if (!j.ok) return toast(j.error || T.err, 'error'); usePlan = false; (j.items || []).forEach(function (m) { st[grp].push({ id: m.id, thumb: m.thumb, full: m.full || m.thumb }); }); render(); upMsg(j); }).catch(function () { toast(T.err, 'error'); });
    });
    document.body.appendChild(ov); document.body.style.overflow = 'hidden'; render(); document.addEventListener('keydown', onKey); ov.querySelector('[data-x]').focus();
  }
  var det = {}; // تنبيهات الجودة والكاروسيل المفتوحة تبقى مفتوحة بعد إعادة الرسم
  function card(it) {
    var t = it.topic || {}, st = it.status, ready = it.linkedin != null; seen[it.id] = it.rev;
    var tone = st === 'rejected' ? 'red' : st === 'pending' ? 'amber' : st === 'draft' ? 'ink' : st === 'skipped' ? 'ink' : 'green';
    var chips = [t.service, T.catN[t.category] || t.category, t.audience].filter(Boolean).slice(0, 3).map(function (x) { return '<span class="cpx-chip">' + esc(x) + '</span>'; }).join('');
    var fold = ready && folded(it.id), h = '<article class="cb-card cpx-card' + (fold ? ' cpx-fold' : '') + '" data-id="' + it.id + '">'
      + '<header class="cpx-head">' + (ready && ['draft', 'approved', 'rejected'].indexOf(st) >= 0 ? '<input type="checkbox" class="cp-sel cpx-check" aria-label="' + esc(fmt(T.selOne, t.title || T.noT)) + '"' + (sel[it.id] ? ' checked' : '') + '>' : '')
      + '<span class="cpx-num">' + it.seq + '</span><div class="min-w-0 flex-1"><h3 class="cpx-title" dir="auto">' + esc(t.title || '') + '</h3>'
      + (t.angle ? '<p class="cpx-angle" dir="auto">' + esc(t.angle) + '</p>' : '') + (chips ? '<div class="cpx-chips">' + chips + '</div>' : '') + '</div>'
      + '<div class="cpx-meta">' + (+it.humanized ? '<span class="cpx-human" title="Humanizer">✓ ' + esc(T.human) + '</span>' : '') + '<span class="cpx-status cpx-' + tone + '">' + esc(T['s_' + st] || st) + '</span></div></header>';
    if (!ready) return h + '<div class="cpx-skel"><span></span><span></span><span></span></div></article>';
    var tabs = [['linkedin', T.li, it.linkedin, false], ['x', T.x, it.x, false], ['ig', T.ig, t.ig, false], ['image_prompt', T.img, it.image_prompt, true], ['video_prompt', T.vid, it.video_prompt, true]].filter(function (x) { return x[2] != null && x[2] !== ''; });
    var cur = (card.tab || {})[it.id] || 'linkedin'; if (!tabs.some(function (x) { return x[0] === cur; })) cur = tabs[0] ? tabs[0][0] : 'linkedin';
    var media = mediaHtml(it), ms = it.media_ids || [];
    var prev = ms.length && it.fmt !== 'video' ? '<a href="' + esc(murl(ms[0])) + '" target="_blank" class="cpx-prev"><img src="' + esc(murl(ms[0], 1)) + '" alt=""></a>'
      : ms.length ? '<div class="cpx-prev"><video src="' + esc(murl(ms[0])) + '" controls preload="metadata" playsinline></video></div>'
      : '<div class="cpx-prev cpx-ph"><span dir="auto">' + esc(String(it.headline || t.title || '').replace(/[«»]/g, '')) + '</span><small>' + esc(T.img) + '</small></div>';
    h += '<div class="cpx-body"><aside class="cpx-side">' + prev + '</aside><div class="cpx-main">'
      + ((it.qc || []).length ? '<details class="cpx-qc"' + (det[it.id + ':cpx-qc'] ? ' open' : '') + '><summary>' + uic('alert', 'w-4 h-4 inline-block align-[-3px]') + ' ' + esc(T.qc) + ' (' + it.qc.length + ')</summary><p>' + it.qc.map(esc).join(' · ') + '</p></details>' : '')
      + factsHtml(it) + altsHtml(it) + '<div class="cpx-tabs" role="tablist" aria-label="' + esc(T.tabsN) + '">' + tabs.map(function (x) { return '<button type="button" class="cpx-tab' + (x[0] === cur ? ' on' : '') + '" role="tab" id="cpt-' + it.id + '-' + x[0] + '" aria-controls="cpp-' + it.id + '-' + x[0] + '" aria-selected="' + (x[0] === cur) + '" tabindex="' + (x[0] === cur ? 0 : -1) + '" data-cpx-tab="' + x[0] + '">' + esc(x[1]) + '</button>'; }).join('') + '</div>'
      + tabs.map(function (x) { return '<div class="cpx-pane' + (x[0] === cur ? ' on' : '') + '" role="tabpanel" id="cpp-' + it.id + '-' + x[0] + '" aria-labelledby="cpt-' + it.id + '-' + x[0] + '" data-cpx-pane="' + x[0] + '">' + block(x[0] === 'image_prompt' && it.headline ? x[1] + ' - «' + it.headline + '»' : x[1], x[2], x[0], it, x[3]) + '</div>'; }).join('');
    var cjb = (jobs[it.id] || {}).carousel || {}, one = C.canAi && cjb.done && !cjb.busy && ['draft', 'approved'].indexOf(it.status) >= 0; // إعادة شريحة وحدها بعد توليد الكاروسيل
    if ((it.carousel || []).length) h += '<details class="cpx-car"' + (det[it.id + ':cpx-car'] ? ' open' : '') + '><summary><span>' + esc(T.carL) + ' (' + it.carousel.length + ')</span>' + (C.canAi && ['draft', 'approved'].indexOf(it.status) >= 0 ? '<button type="button" data-gen1="carousel" class="cpx-link ms-auto">' + esc(T.genOne) + '</button>' : '') + '</summary><ol class="cpx-slides">'
      + it.carousel.map(function (s, i) { return '<li><small>' + (i + 1) + ' · ' + esc(s.role) + '</small><b>' + esc(s.title) + '</b><span>' + esc(s.body) + '</span>' + (one ? '<button type="button" class="cpx-link" data-sl1="' + i + '" aria-label="' + esc(T.slOne + ' ' + (i + 1)) + '">↻ ' + esc(T.slOne) + '</button>' : '') + '</li>'; }).join('') + '</ol></details>';
    if (window.CPCard) h += CPCard.tools(it, { C: C, T: T, esc: esc, fmt: fmt, uic: uic, post: post, ask: ask, toast: toast, murl: murl, copy: copyText, root: list, reload: load, old: prevIds.indexOf(it.id) >= 0, set: function (id, o) { var x = items.find(function (i) { return i.id === id; }); if (x) Object.assign(x, o); return x; }, paint: paint });
    h += media + (canFold() ? '<button type="button" class="cpx-more" data-cpx-more aria-expanded="' + !fold + '">' + esc(fold ? T.unfold : T.fold) + '</button>' : '') + '</div></div><footer class="cpx-foot">';
    if (C.canManage && (st === 'draft' || st === 'rejected')) h += '<button type="button" data-st="approved" class="cpx-btn cpx-ok">✓ ' + esc(T.toBankOne) + '</button>';
    if (C.canManage && (st === 'draft' || st === 'approved')) h += '<button type="button" data-st="rejected" class="cpx-btn">' + esc(T.reject) + '</button>';
    if (C.canManage && (st === 'approved' || st === 'rejected')) h += '<button type="button" data-st="draft" class="cpx-btn">' + esc(T.undo) + '</button>';
    if (C.canAi && ['draft', 'rejected', 'approved'].indexOf(st) >= 0) h += '<button type="button" data-regen class="cpx-btn">↻ ' + esc(T.regen) + '</button>';
    if ((st === 'draft' || st === 'rejected') && prevIds.indexOf(+it.id) >= 0) h += '<button type="button" data-unregen class="cpx-btn">' + esc(T.unregen) + '</button>';
    return h + '</footer></article>';
  }
  document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('[data-cpx-tab]'); if (!b) return; var c = b.closest('.cpx-card'), k = b.dataset.cpxTab; card.tab = card.tab || {}; card.tab[c.dataset.id] = k;
    c.querySelectorAll('[data-cpx-tab]').forEach(function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-selected', x === b); x.tabIndex = x === b ? 0 : -1; }); c.querySelectorAll('[data-cpx-pane]').forEach(function (x) { x.classList.toggle('on', x.dataset.cpxPane === k); }); });
  document.addEventListener('keydown', function (e) { var b = e.target.closest && e.target.closest('[data-cpx-tab]'), k = e.key; if (!b || ['ArrowLeft', 'ArrowRight', 'Home', 'End'].indexOf(k) < 0) return; e.preventDefault();
    var t = $$('[data-cpx-tab]', b.parentNode), i = t.indexOf(b), nx = (k === 'ArrowLeft') === (document.documentElement.dir === 'rtl') ? 1 : -1; i = k === 'Home' ? 0 : k === 'End' ? t.length - 1 : (i + nx + t.length) % t.length; t[i].click(); t[i].focus(); });
  // قائمة «خيارات أخرى»: تُغلق بضغطة خارجها أو بمفتاح Escape
  document.addEventListener('click', function (e) { $$('details.cpl-more[open]').forEach(function (d) { if (!d.contains(e.target)) d.open = false; }); });
  document.addEventListener('keydown', function (e) { if (e.key !== 'Escape') return; $$('details.cpl-more[open]').forEach(function (d) { var i = d.contains(document.activeElement); d.open = false; if (i) $('summary', d).focus(); }); });
  // الخطة الطويلة: بطاقات مختصرة تُفتح عند الحاجة، و20 منشورًا في كل مرة
  var STEP = 20, lim = STEP, opened = {};
  function canFold() { return items.length > 10; }
  function folded(id) { return canFold() && !opened[id] && !Object.keys(eds).some(function (k) { return k.split(':')[0] === String(id); }); }
  document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('[data-cpx-more]'); if (!b) return; var c = b.closest('.cpx-card'), id = c.dataset.id, f = c.classList.contains('cpx-fold');
    if (!f && $('.cp-ed', c)) return toast(T.edLose0, 'info'); if (f) opened[id] = 1; else delete opened[id]; c.classList.toggle('cpx-fold', !f); b.textContent = f ? T.fold : T.unfold; b.setAttribute('aria-expanded', f); });
  document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('[data-cpx-next]'); if (!b) return; var from = lim; lim += STEP; paint(); var n = list.querySelectorAll('article')[from]; if (n) { var g = $('button, input', n); if (g) g.focus({ preventScroll: true }); } });
  var jobs = {};
  function murl(id, th) { return C.media + (C.media.indexOf('?') >= 0 ? '&' : '?') + 'file=' + id + (th ? '&thumb=1' : ''); }
  function designerUrl(mid, head) { return C.designer + (C.designer.indexOf('?') >= 0 ? '&' : '?') + 'img=' + encodeURIComponent('index.php?p=media&file=' + mid) + '&title=' + encodeURIComponent(String(head || '').replace(/[«»]/g, '')); }
  function mediaHtml(it) {
    var js = jobs[it.id] || {}, chips = '';
    ['image', 'video', 'carousel'].forEach(function (k) { var j = js[k]; if (!j) return; var lab = T['k' + k[0].toUpperCase() + k.slice(1)], bad = j.failed && !j.done && !j.busy;
      var can = j.done && !j.busy && it.fmt !== k, on = it.fmt === k;
      chips += '<' + (can ? 'button type="button" data-fmt="' + k + '"' : 'span') + ' class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs ' + (on ? 'ring-2 ring-lime-500 ' : '') + (j.busy ? 'bg-brand-50 text-brand-700' : bad ? 'bg-red-50 text-red-700' : 'bg-lime-50 text-lime-700') + '"' + (j.err ? ' title="' + esc(j.err) + '"' : can ? ' title="' + esc(T.useFmt) + '"' : on ? ' title="' + esc(T.inUse) + '"' : '') + '>'
        + (j.busy ? '<span class="w-3 h-3 rounded-full border-2 border-current border-t-transparent animate-spin"></span>' : bad ? '✕' : '✓') + ' ' + esc(lab) + (j.total > 1 ? ' ' + j.done + '/' + j.total : '') + ' · ' + esc(j.busy ? T.jBusy : bad ? T.jFail : T.jDone) + '</' + (can ? 'button' : 'span') + '>'; });
    var ms = it.media_ids || [], fm = it.fmt ? T['k' + it.fmt[0].toUpperCase() + it.fmt.slice(1)] : T.fmtText;
    var cj = js.carousel; if (cj && !cj.busy && cj.failed && cj.done && C.canAi && ['draft', 'approved'].indexOf(it.status) >= 0) chips += '<button type="button" data-slfix="' + cj.failed + '" class="cpx-slfix">↻ ' + esc(fmt(T.slFix, cj.failed)) + '</button>';
    if (it.fmt === 'carousel' && ms.length > 1 && P) chips += '<a class="cpx-slfix" href="' + esc(location.pathname + '?p=content_plan&plan=' + P.id + '&export=pdf&item=' + it.id) + '" download>' + esc(T.slPdf) + '</a>';
    if (!chips && !ms.length) return '';
    var canLogo = ms.length && it.fmt && it.fmt !== 'video' && P && P.has_logo;
    var canTxt = ms.length && it.fmt === 'image';
    var rawId = (it.media_raw || [])[0] || ms[0];
    return '<div class="mt-3 rounded-xl border border-ink-200 p-3"><div class="flex flex-wrap items-center gap-2 mb-2"><b class="text-xs text-ink-500">' + esc(fm) + '</b>' + chips
      + (canTxt || canLogo ? '<span class="flex-1"></span>' : '')
      + (canTxt ? '<button type="button" data-itxt-open class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold bg-brand-600 text-[#fff] hover:bg-brand-700">' + esc(T.itAdj) + '</button>' : '') + '</div>'
      + (ms.length ? '<div class="flex flex-wrap gap-2">' + ms.map(function (m) { return it.fmt === 'video' ? '<video src="' + esc(murl(m)) + '" controls preload="metadata" playsinline class="w-36 h-48 rounded-lg bg-ink-900 border border-ink-200 object-cover"></video>' : '<a href="' + esc(murl(m)) + '" target="_blank"><img src="' + esc(murl(m, 1)) + '" class="w-24 h-32 object-cover rounded-lg border border-ink-200" alt=""></a>'; }).join('') + '</div>' : '') + '</div>';
  }
  var fl = $('#cp-float');
  function genLoop() { if (genLoop.on) return; genLoop.on = true;
    (function next() { post({ action: 'jobs' }).then(function (j) { if (!j.ok) { genLoop.on = false; return; } jobs = j.jobs.items || {}; if (j.log) { P.log = j.log; paintProg({}); }
      load(); if (j.jobs.pending) setTimeout(next, j.did ? 300 : 5000); else genLoop.on = false; })
      .catch(function () { setTimeout(function () { genLoop.on = false; genLoop(); }, 8000); }); })(); }
  // الهمزات والتاء المربوطة والألف المقصورة والتشكيل لا تمنع النتيجة
  function norm(s) { return String(s || '').toLowerCase().replace(/[\u064B-\u065F\u0670\u0640\u200B-\u200F\u2060\uFEFF]/g, '').replace(/[أإآٱ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه').replace(/ؤ/g, 'و').replace(/ئ/g, 'ي'); }
  var LIVE = ['scheduled', 'queued', 'published'];
  function fMatch(i, f) { return !f || (f === 'qc' ? (i.qc || []).length > 0 : f === 'live' ? LIVE.indexOf(i.status) >= 0 : i.status === f); }
  function itemText(i) { var t = i.topic || {}; return norm((i.headline || '') + ' ' + (i.linkedin || '') + ' ' + (i.x || '') + ' ' + (t.ig || '') + ' ' + (t.title || '') + ' ' + (t.angle || '') + ' ' + (t.service || '') + ' ' + (t.audience || '')); }
  // توزيع الأفكار على الخدمات والأهداف، ليظهر الميل قبل الكتابة
  function distHtml(ts) { var g = function (k, map) { var c = {}; ts.forEach(function (i) { var v = (i.topic || {})[k]; if (v) c[v] = (c[v] || 0) + 1; }); return Object.keys(c).sort(function (a, b) { return c[b] - c[a]; }).slice(0, 8).map(function (v) { return '<span><bdi>' + esc((map && map[v]) || v) + '</bdi> <b>' + c[v] + '</b></span>'; }).join(''); };
    return '<div class="cpx-dist"><strong>' + esc(T.dist) + '</strong><div>' + g('service') + '</div><div>' + g('objective', T.catN) + g('category', T.catN) + '</div></div>'; }
  function topicCard(it) { var t = it.topic || {};
    return '<article class="card p-4" data-id="' + it.id + '"><div class="flex items-start gap-2"><span class="w-7 h-7 rounded-full bg-brand-50 text-brand-700 grid place-items-center text-xs font-bold shrink-0">' + it.seq + '</span>'
      + '<div class="min-w-0 flex-1"><b class="text-ink-900 break-words">' + esc(t.title || '-') + '</b>'
      + (t.angle ? '<p class="text-sm text-ink-600 mt-0.5 break-words">' + esc(t.angle) + '</p>' : '')
      + '<div class="flex flex-wrap gap-1.5 mt-2 text-[11px]">' + [t.service, t.audience, T.catN[t.objective] || t.objective, T.catN[t.category] || t.category].filter(Boolean).map(function (x) { return '<span class="rounded-full bg-ink-50 border border-ink-200 px-2 py-0.5 text-ink-600">' + esc(x) + '</span>'; }).join('') + (it.sim ? '<span class="cpx-sim">' + esc(fmt(T.simT, it.sim)) + '</span>' : '') + '</div></div>'
      + '<button type="button" data-deltopic class="btn-ghost !py-1 !px-2 text-rose-600 shrink-0" title="' + esc(T.rejectTopic || 'رفض الفكرة') + '">' + uic('trash', 'w-4 h-4') + '</button></div></article>';
  }
  function selectable(i) { return i.linkedin != null && ['draft', 'approved', 'rejected'].indexOf(i.status) >= 0; }
  function visItems() { var v = items.filter(function (i) { return fMatch(i, filter); }); if (query) { var qq = norm(query).split(/\s+/).filter(Boolean); v = v.filter(function (i) { var tx = itemText(i); return qq.every(function (w) { return tx.indexOf(w) >= 0 || (w.length > 4 && w.indexOf('ال') === 0 && tx.indexOf(w.slice(2)) >= 0); }); }); } return v; }
  // ما سيُولَّد فعلًا: عدد المنشورات وعدد الصور (يستبعد المرفوض وما هو قيد التوليد)
  function genPlan(ids, k) { var o = { n: 0, imgs: 0 }; ids.forEach(function (id) { var i = items.find(function (x) { return x.id === +id; }); if (!i || i.linkedin == null || ['draft', 'approved'].indexOf(i.status) < 0) return; if (((jobs[i.id] || {})[k] || {}).busy) return; var c = k === 'carousel' ? Math.min(10, (i.carousel || []).length) : 1; if (k === 'carousel' && c < 2) return; o.n++; o.imgs += c; }); return o; }
  // أول توليد لعدة منشورات: نقترح نموذجًا واحدًا قبل البقية. الإغلاق لا يولّد شيئًا
  function askSample(msg, n, id) { return new Promise(function (res) { var d = document.createElement('dialog'), out = false, it = items.find(function (x) { return x.id === +id; }) || {}; d.className = 'w-[min(480px,92vw)] p-0 rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl'; d.setAttribute('aria-labelledby', 'smp-t');
    d.innerHTML = '<div class="p-6"><h3 id="smp-t" class="text-lg font-bold">' + esc(T.smpT) + '</h3><p class="text-sm text-ink-600 leading-7 mt-1">' + esc(fmt(T.smpH, it.seq)) + '</p><p class="text-xs text-ink-500 mt-3">' + esc(msg) + '</p><div class="flex flex-wrap gap-2 mt-5"><button type="button" class="btn-primary" data-v="one">' + esc(T.smpT) + '</button><button type="button" class="btn-ghost" data-v="all">' + esc(fmt(T.smpAll, n)) + '</button><button type="button" class="btn-ghost ms-auto" data-v="">' + esc(T.cancel) + '</button></div></div>';
    d.addEventListener('click', function (e) { var b = e.target.closest('[data-v]'); if (!b) return; out = b.dataset.v === 'all' ? true : b.dataset.v || false; d.close(); }); d.addEventListener('close', function () { d.remove(); res(out); }); document.body.appendChild(d); d.showModal(); d.querySelector('[data-v=one]').focus(); }); }
  function askGen(ids, k) { var lab = T['k' + k[0].toUpperCase() + k.slice(1)], g = genPlan(ids, k); if (!g.n) return toast(T.genZero, 'error');
    var msg = k === 'carousel' ? fmt(T.genAskCar, g.imgs, g.n) : fmt(T.genAsk, lab, g.n);
    if (k !== 'video' && P && P.imgPrice) msg += ' ' + fmt(T.estCost, (g.imgs * P.imgPrice).toFixed(2)); // تقدير بسعر حقيقي فقط
    var fresh = ids.filter(function (id) { var i = items.find(function (x) { return x.id === +id; }); return i && i.linkedin != null && ['draft', 'approved'].indexOf(i.status) >= 0; }), none = !items.some(function (i) { return i.fmt && i.fmt !== 'video'; });
    (k !== 'video' && g.n > 1 && none ? askSample(msg, g.n, fresh[0]) : ask(msg)).then(function (ok) { if (!ok) return; if (ok === 'one') ids = [fresh[0]]; post({ action: 'gen', ids: JSON.stringify(ids), kind: k }).then(function (j) { if (!j.ok) return toast(j.error || T.err, 'error'); if (!j.n) return toast(T.genNone, 'info'); toast(fmt(T.genAdded, j.n)); jobs = j.jobs.items || {}; load(); genLoop(); }).catch(failT()); }); }
  // محررات مفتوحة: أي إعادة رسم (تحديد، بحث، تصفية، تبديل العرض) تنقل المحرر نفسه بنصه إلى البطاقة الجديدة ولا تمحوه
  var eds = {};
  function edDirty(ed) { var ta = $('textarea', ed); return !!ta && ta.value !== ta.defaultValue; }
  function edDrop(ed) { Object.keys(eds).forEach(function (k) { if (eds[k] === ed) delete eds[k]; }); ed.remove(); }
  function edKeep() { var a = document.activeElement, f = a && a.closest && a.closest('.cp-ed') ? { ta: a, s: a.selectionStart, e: a.selectionEnd } : null;
    [].forEach.call(list.querySelectorAll('.cp-ed[data-k]'), function (ed) { eds[ed.dataset.k] = ed; ed.remove(); }); return f; }
  function edBack(f) { Object.keys(eds).forEach(function (k) { var x = k.split(':'), art = list.querySelector('article[data-id="' + x[0] + '"]'), b = art && art.querySelector('[data-edit="' + x[1] + '"]'), sec = b && b.closest('section'), box = sec && $('.cp-txt', sec); if (!box) return; box.replaceWith(eds[k]); sec.classList.add('cp-editing'); });
    if (f && document.contains(f.ta)) { f.ta.focus({ preventScroll: true }); try { f.ta.setSelectionRange(f.s, f.e); } catch (e) {} } }
  function edCancel(ed) { if (!ed) return; (edDirty(ed) ? ask(T.edLose) : Promise.resolve(true)).then(function (ok) { if (ok) { edDrop(ed); paint(); } else { var ta = $('textarea', ed); if (ta) ta.focus(); } }); }
  window.addEventListener('beforeunload', function (e) { var d = [].slice.call(list.querySelectorAll('.cp-ed')).concat(Object.keys(eds).map(function (k) { return eds[k]; })).some(edDirty); if (d) { e.preventDefault(); e.returnValue = ''; } });
  list.addEventListener('toggle', function (e) { var d = e.target, a = d.closest && d.closest('article[data-id]'), c = d.classList && (d.classList.contains('cpx-qc') ? 'cpx-qc' : d.classList.contains('cpx-fx') ? 'cpx-fx' : d.classList.contains('cpx-car') ? 'cpx-car' : ''); if (!a || !c || !document.contains(d)) return; if (d.open) det[a.dataset.id + ':' + c] = 1; else delete det[a.dataset.id + ':' + c]; }, true);
  // الزر الذي ضُغط يبقى تحت التركيز بعد إعادة الرسم؛ وإن اختفى فبطاقته
  function focKeep() { var a = document.activeElement, r = a && a.closest && list.contains(a) && a.closest('article[data-id]'); if (!r || a.closest('.cp-ed')) return null; if (a === r) return { id: r.dataset.id, s: null };
    var at = [].filter.call(a.attributes, function (x) { return x.name.indexOf('data-') === 0; })[0], s = at ? '[' + at.name + (at.value ? '="' + at.value.replace(/["\\]/g, '\\$&') + '"' : '') + ']' : a.classList.contains('cp-sel') ? '.cp-sel' : a.tagName === 'SUMMARY' ? '.' + a.parentNode.className + ' summary' : null; return { id: r.dataset.id, s: s, i: s ? $$(s, r).indexOf(a) : 0 }; }
  function focBack(k) { if (!k) return; var r = list.querySelector('article[data-id="' + k.id + '"]'); if (!r) return; var t = k.s && ($$(k.s, r)[Math.max(0, k.i)] || $$(k.s, r)[0]); if (!t || !t.getClientRects().length) { r.tabIndex = -1; t = r; } t.focus({ preventScroll: true }); }
  function paint() { var f = edKeep(), k = focKeep(), inBar = fl.contains(document.activeElement); paintAll(); edBack(f); focBack(k); if (inBar && fl.classList.contains('hidden')) { var ca = $('#cp-all'); if (ca) ca.focus({ preventScroll: true }); } }
  function paintAll() {
    if (P.status === 'topics') { list.className = 'space-y-2 pb-28'; var ts = items.slice().sort(function (a, b) { return a.seq - b.seq; }); list.innerHTML = '<div class="rounded-xl bg-brand-50 border border-brand-200 p-3 text-sm text-brand-800 mb-2">' + esc(T.topicsHint || 'هذه الأفكار قبل كتابة النصوص. احذف ما لا تريده - سنكتب النصوص للأفكار المعتمدة فقط (توفيرًا للكريدت).') + '</div>' + distHtml(ts.filter(function (i) { return i.status !== 'skipped'; })) + (window.CPIdeas ? CPIdeas.html(ts, { C: C, T: T, esc: esc, fmt: fmt, uic: uic, post: post, ask: ask, toast: toast, root: list, reload: load, prog: paintProg, undo: undoTopic }) : ts.map(topicCard).join('')); bar.classList.add('hidden'); fl.classList.add('hidden'); return; }
    var vis = visItems(), vok = {}; vis.forEach(function (i) { if (selectable(i)) vok[i.id] = 1; }); Object.keys(sel).forEach(function (k) { if (!vok[k]) delete sel[k]; }); // لا يبقى محدَّدًا ما لا يراه المستخدم
    var ca = $('#cp-all'); if (ca) { var nv = vis.slice(0, lim).filter(selectable).length, ns = Object.keys(sel).length; ca.checked = nv > 0 && ns >= nv; ca.indeterminate = ns > 0 && ns < nv; }
    var rs = $('#cp-rest'), nr = Object.keys(vok).length - Object.keys(sel).length; if (rs) { rs.hidden = !(vis.length > lim && ca && ca.checked && nr > 0); rs.textContent = fmt(T.selRest, nr); }
    list.className = (view === 'grid' ? 'cpx-grid pb-28' : 'cpx-list pb-28');
    list.innerHTML = vis.length ? vis.slice(0, lim).map(card).join('') + (vis.length > lim ? '<button type="button" class="btn-ghost w-full cpx-next" data-cpx-next>' + esc(T.more) + ' (' + (vis.length - lim) + ')</button>' : '') : (items.length ? '<div class="card"><div class="ds-empty"><div class="ds-empty-ico">' + (window.uic ? uic('inbox', 'w-6 h-6') : '') + '</div>' + esc(query ? (T.noMatch || 'لا نتائج للبحث') : T.emptyHere || '') + '</div></div>' : '');
    var ready = items.filter(function (i) { return i.linkedin != null; }).length; bar.classList.toggle('hidden', !ready);
    var sx = $('#cpx-stats'); if (sx) { var ap2 = items.filter(function (i) { return i.status === 'approved'; }).length, md = items.filter(function (i) { return (i.media_ids || []).length; }).length;
      sx.classList.toggle('hidden', !items.length || P.status === 'topics');
      sx.innerHTML = [[items.length, T.stTotal || 'منشورات الخطة', '#078248'], [ready, T.stReady || 'نصوص جاهزة', '#078248'], [md, T.stMedia || 'صور وفيديوهات', '#078248'], [ap2, T.stApproved || 'معتمدة', '#147A4D']].map(function (x) { return '<div class="s" style="--ac:' + x[2] + '"><b>' + x[0] + '</b><span>' + esc(x[1]) + '</span></div>'; }).join(''); }
    var n = Object.keys(sel).length, ap = items.filter(function (i) { return i.status === 'approved'; }).length;
    fl.classList.toggle('hidden', !n); $('#cp-fn').textContent = fmt(T.fSel, n);
    var tb = $('#cp-tobank'); tb.classList.toggle('hidden', !ap); tb.textContent = fmt(T.nApproved, ap) + fwd;
  }
  var prevIds = [];
  // تعذر تحميل المنشورات: رسالة وزر إعادة بدل صفحة فارغة، وما ظهر سابقًا يبقى كما هو
  function noLoad(m) { if (loaded) return toast(m, 'error'); list.innerHTML = '<div class="card"><div class="ds-empty"><p role="alert">' + esc(m) + '</p><button type="button" class="btn-primary mt-3" data-reload>' + esc(T.retry) + '</button></div></div>'; }
  list.addEventListener('click', function (e) { var b = e.target.closest('[data-reload]'); if (b) { b.disabled = true; load(); } });
  function load() { if (goneP) return Promise.resolve(); return post({ action: 'items' }).then(function (j) { if (j && j._st === 404) return gone(); if (!j || !j.ok) { noLoad((j && j.error) || T.err); return; } loaded = true; items = j.items; prevIds = (j.prev || []).map(Number); (function () { var fs = document.getElementById('cp-f'); if (!fs) return; [].forEach.call(fs.options, function (o) { if (!o.dataset.l) o.dataset.l = o.textContent; var v = o.value, n = items.filter(function (i) { return i.linkedin != null && fMatch(i, v); }).length; o.textContent = o.dataset.l + ' (' + n + ')'; }); })(); jobs = (j.jobs || {}).items || {}; if ((j.jobs || {}).pending) genLoop(); if (editing()) return; Object.keys(sel).forEach(function (k) { if (!items.some(function (i) { return i.id == k; })) delete sel[k]; }); paint(); }).catch(function () { noLoad(T.netFail); }); }
  // حذف فكرة: زر تراجع يعيدها إلى مكانها
  function undoTopic(id) { var many = Array.isArray(id), t = window.fxToast ? fxToast(many ? fmt(T.topicsGone, id.length) : T.topicGone, 'success') : null; if (!t || !t.appendChild) return; var b = document.createElement('button'); b.type = 'button'; b.className = 'font-bold underline'; b.setAttribute('data-untopic', id); b.textContent = T.undoDel; t.appendChild(b); clearTimeout(t._tm); t._tm = setTimeout(t._hide, 9000);
    b.onclick = function () { b.disabled = true; post(many ? { action: 'undeltopic', f: JSON.stringify(id) } : { action: 'undeltopic', id: id }).then(function (j) { t._hide(); if (!j.ok) return toast(j.error || T.err, 'error'); paintProg(j); load(); }).catch(function () { b.disabled = false; toast(T.netFail, 'error'); }); }; }
  function editing() { return !!$('.cp-ed textarea', list); } // تحديث الخلفية لا يمحو نصًا يكتبه المستخدم الآن
  // أرقام بلا مصدر: تُعرض بأسمائها، ولا تُعتمد إلا بموافقة صريحة
  function noSrc(ids) { var o = []; ids.forEach(function (id) { var it = items.filter(function (i) { return i.id == id; })[0]; if (!it || it.status === 'approved') return; var b = (it.facts || []).filter(function (x) { return !x[1]; }).map(function (x) { return x[0]; }); if (b.length) o.push([it.seq, b]); }); return o; }
  function askSrc(u) { return ask(T.fAsk + '\n' + u.slice(0, 8).map(function (x) { return fmt(T.fSeq, x[0]) + ': ' + x[1].join(C.rtl ? '، ' : ', '); }).join('\n') + '\n' + T.fAsk2, { ok: T.fSure, danger: true }); }
  var stBusy = false; // نقرة مزدوجة لا ترسل الأمر مرتين
  function setSt(ids, st, sure) { if (stBusy) return Promise.resolve(); stBusy = true; var free = function (v) { stBusy = false; return v; }; return setSt1(ids, st, sure).then(free, free); }
  function setSt1(ids, st, sure) { var u = st === 'approved' && !sure ? noSrc(ids) : []; if (u.length) return askSrc(u).then(function (ok) { if (ok) return setSt1(ids, st, true); });
    if (st === 'approved' && !sure && ids.some(function (id) { var it = items.filter(function (i) { return i.id == id; })[0]; return it && ((it.qc || []).length || !String(it.x || '').trim()); })) return ask(T.apAsk).then(function (ok) { if (ok) return setSt1(ids, st, true); });
    return post({ action: 'set', ids: JSON.stringify(ids), status: st, sure: sure ? 1 : '', revs: JSON.stringify(ids.reduce(function (o, id) { var it = items.filter(function (i) { return i.id == id; })[0]; o[id] = seen[id] || (it && it.rev) || ''; return o; }, {})) }).then(function (j) { if (!j.ok && j.facts) return askSrc(j.facts).then(function (ok) { if (ok) return setSt1(ids, st, true); }); if (!j.ok) { if (j.stale) load(); return toast(j.error || T.err, 'error'); } ids.forEach(function (id) { delete sel[id]; }); load(); return j; }).catch(function () { toast(T.netFail, 'error'); }); }
  // البحث والتصفية يبقيان في رابط الصفحة بعد التحديث
  function keepQ() { try { var u = new URL(location.href); [['f', filter], ['q', query]].forEach(function (x) { if (x[1]) u.searchParams.set(x[0], x[1]); else u.searchParams.delete(x[0]); }); history.replaceState(history.state, '', u); } catch (e) {} }
  (function () { var u = new URLSearchParams(location.search), fs = $('#cp-f'), f0 = u.get('f') || ''; if ([].some.call(fs.options, function (o) { return o.value === f0; })) fs.value = filter = f0; query = (u.get('q') || '').slice(0, 100); if ($('#cp-q')) $('#cp-q').value = query; })();
  $('#cp-f').addEventListener('change', function () { filter = this.value; lim = STEP; keepQ(); paint(); });
  (function () { var qi = $('#cp-q'); if (qi) { var qt; qi.addEventListener('input', function () { clearTimeout(qt); var v = this.value; qt = setTimeout(function () { query = v.trim(); lim = STEP; keepQ(); paint(); }, 200); }); }
    var vl = $('#cp-v-list'), vg = $('#cp-v-grid'); function setView(x) { view = x; if (vl) vl.setAttribute('aria-pressed', x === 'list'); if (vg) vg.setAttribute('aria-pressed', x === 'grid'); if (vl) { vl.classList.toggle('bg-brand-50', x === 'list'); vl.classList.toggle('text-brand-700', x === 'list'); } if (vg) { vg.classList.toggle('bg-brand-50', x === 'grid'); vg.classList.toggle('text-brand-700', x === 'grid'); } try { localStorage.setItem('cp_view', x); } catch (e) {} paint(); }
    try { var sv = localStorage.getItem('cp_view'); if (sv) view = sv; } catch (e) {}
    if (vl) vl.addEventListener('click', function () { setView('list'); }); if (vg) vg.addEventListener('click', function () { setView('grid'); }); setView(view); })();
  $('#cp-all').addEventListener('change', function () { var on = this.checked; sel = {}; if (on) visItems().slice(0, lim).forEach(function (i) { if (selectable(i)) sel[i.id] = 1; }); paint(); }); // المعروض أولًا، والباقي بزر واضح
  fl.addEventListener('click', function (e) {
    var b = e.target.closest('[data-bulk]'), ids = Object.keys(sel).map(Number);
    if (b) { var st = b.dataset.bulk; return setSt(ids, st).then(function (j) { if (j && j.ok && st === 'approved') toast(fmt(T.sent, j.n)); }); }
    var fm = e.target.closest('#cp-fmore'); if (fm) { fm.setAttribute('aria-expanded', $('.cpx-fm', fl).classList.toggle('open')); return; }
    if (e.target.closest('.cpx-fm')) { $('.cpx-fm', fl).classList.remove('open'); $('#cp-fmore').setAttribute('aria-expanded', 'false'); }
    if (e.target.closest('#cp-rest')) { visItems().forEach(function (i) { if (selectable(i)) sel[i.id] = 1; }); return paint(); }
    if (e.target.closest('#cp-fx')) { sel = {}; return paint(); }
    var g = e.target.closest('[data-gen]'); if (g) askGen(ids, g.dataset.gen);
  });
  list.addEventListener('change', function (e) { if (!e.target.classList.contains('cp-sel')) return; var id = e.target.closest('article').dataset.id; if (e.target.checked) sel[id] = 1; else delete sel[id]; paint(); });
  list.addEventListener('click', function (e) {
    var art = e.target.closest('article'); if (!art) return; var id = +art.dataset.id, it = items.find(function (i) { return i.id === id; }); if (!it) return;
    var b;
    if (e.target.closest('[data-deltopic]')) { post({ action: 'deltopic', id: id }).then(function (j) { if (!j.ok) return toast(j.error || T.err, 'error'); items = items.filter(function (x) { return x.id !== id; }); paintProg(j); paint(); undoTopic(id); }).catch(function () { toast(T.netFail, 'error'); }); return; }
    if ((b = e.target.closest('[data-st]'))) return setSt([id], b.dataset.st);
    if ((b = e.target.closest('[data-copy]'))) { copyText(it[b.dataset.copy] || '').then(function () { toast(T.copied); }, function () { toast(T.copyFail, 'error'); }); return; }
    if (e.target.closest('[data-ilogo-open]')) { iOpen(id); return; }
    if (e.target.closest('[data-itxt-open]')) { tOpen(id); return; }
    if (e.target.closest('[data-refedit]')) { openRefPicker(it); return; }
    if ((b = e.target.closest('[data-fmt]'))) { act(b, { action: 'usefmt', id: id, kind: b.dataset.fmt }, load); return; }
    if ((b = e.target.closest('[data-gen1]'))) { e.preventDefault(); askGen([id], b.dataset.gen1); return; }
    if (e.target.closest('[data-regen]')) { ask(T.regenAsk).then(function (ok) { if (!ok) return; act(null, { action: 'regen', id: id }, function (j) { paintProg(j); load(); loop(); }); }); return; }
    if (e.target.closest('[data-unregen]')) { act(e.target.closest('[data-unregen]'), { action: 'unregen', id: id }, load); return; }
    if ((b = e.target.closest('[data-refield]'))) { var fld = b.dataset.refield, ob = b.textContent; ask(T.reFieldAsk).then(function (okk) { if (!okk) return; b.textContent = '…'; b.style.pointerEvents = 'none'; post({ action: 'refield', id: id, field: fld }).then(function (j) { b.textContent = ob; b.style.pointerEvents = ''; if (!j.ok) return toast(j.error || T.err, 'error'); if (j.item) Object.assign(it, j.item); toast(T.saved); load(); }).catch(function () { b.textContent = ob; b.style.pointerEvents = ''; toast(T.netFail, 'error'); }); }); return; }
    if ((b = e.target.closest('[data-sl1]'))) { var sn = +b.dataset.sl1; ask(fmt(T.slOneA, sn + 1) + (P && P.imgPrice ? ' ' + fmt(T.estCost, (+P.imgPrice).toFixed(2)) : '')).then(function (ok) { if (!ok) return; post({ action: 'gen', ids: JSON.stringify([id]), kind: 'carousel', slide: sn }).then(function (j) { if (!j.ok) return toast(j.error || T.err, 'error'); if (!j.n) return toast(T.genNone, 'info'); jobs = j.jobs.items || {}; load(); genLoop(); }).catch(failT()); }); return; }
    if ((b = e.target.closest('[data-slfix]'))) { ask(fmt(T.slAsk, b.dataset.slfix)).then(function (ok) { if (!ok) return; post({ action: 'gen', ids: JSON.stringify([id]), kind: 'carousel', part: 1 }).then(function (j) { if (!j.ok) return toast(j.error || T.err, 'error'); jobs = j.jobs.items || {}; load(); genLoop(); }).catch(failT()); }); return; }
    if ((b = e.target.closest('[data-useh]'))) { b.disabled = true; post({ action: 'save', id: id, rev: it.rev || '', f: JSON.stringify({ headline: b.dataset.useh }) }).then(function (j) { if (!j.ok) { b.disabled = false; return toast(j.error || T.err, 'error'); } Object.assign(it, j.item); paint(); toast(T.saved); load(); }).catch(function () { b.disabled = false; toast(T.unsaved, 'error'); }); return; }
    if ((b = e.target.closest('[data-edit]'))) {
      var f = b.dataset.edit, box = $('.cp-txt', b.closest('section'));
      var sec = b.closest('section'), mx = { linkedin: 6000, x: 600, ig: 2200, headline: 120, image_prompt: 8000, video_prompt: 8000 }[f] || 6000; sec.classList.add('cp-editing');
      setTimeout(function () { var ta = $('textarea', sec); if (!ta) return; var fit = function () { ta.style.height = 'auto'; ta.style.height = Math.min(Math.max(ta.scrollHeight + 2, 90), 520) + 'px'; }; ta.addEventListener('input', fit); ta.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { ev.stopPropagation(); ev.preventDefault(); edCancel(ta.closest('.cp-ed')); } }); fit(); ta.focus(); }, 0);
      box.outerHTML = '<div class="cp-ed" data-k="' + id + ':' + f + '" data-rev="' + esc(it.rev || '') + '"><textarea class="input text-sm" maxlength="' + mx + '" rows="' + (f === 'x' ? 3 : 8) + '" dir="' + (f.indexOf('prompt') >= 0 ? 'ltr' : 'auto') + '">' + esc(f === 'ig' ? (it.topic || {}).ig || '' : it[f]) + '</textarea><div class="flex gap-2 mt-2"><button type="button" data-save="' + f + '" class="btn-primary !py-1">' + esc(T.save) + '</button><button type="button" data-cancel class="btn-ghost !py-1">' + esc(T.cancel) + '</button></div></div>';
      return;
    }
    if (e.target.closest('[data-cancel]')) return edCancel(e.target.closest('.cp-ed'));
    if ((b = e.target.closest('[data-save]'))) { var o = {}, edS = b.closest('.cp-ed'); o[b.dataset.save] = $('textarea', b.closest('.cp-ed')).value; b.disabled = true;
      post({ action: 'save', id: id, rev: edS.dataset.rev || '', f: JSON.stringify(o) }).then(function (j) { if (!j.ok) { b.disabled = false; return toast(j.error || T.err, 'error'); } Object.assign(items.find(function (x) { return x.id === id; }) || it, j.item); edDrop(edS); [].forEach.call(list.querySelectorAll('.cp-ed[data-k^="' + id + ':"]'), function (x) { x.dataset.rev = j.item.rev || ''; }); paint(); toast(T.saved); load(); }).catch(function () { b.disabled = false; toast(T.unsaved, 'error'); }); }
  });
  if ($('#cp-del')) $('#cp-del').addEventListener('click', function () { ask(T.delPlan).then(function (ok) { if (ok) act($('#cp-del'), { action: 'delete', go: 1 }, function () { location.href = C.url; }); }); });
  var imp = $('#cp-imp'); if (imp) imp.addEventListener('change', function () { var f = this.files[0]; this.value = ''; if (!f) return;
    var fd = new FormData(); fd.append('_csrf', C.csrf); fd.append('action', 'import'); fd.append('file', f);
    fetch(C.url + '&plan=' + P.id, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); })
      .then(function (j) { if (!j.ok) return toast(j.error || T.err, 'error'); toast(fmt(T.imported, j.updated, j.skipped) + (j.why ? ' ' + j.why : '')); load(); }).catch(function () { toast(T.netFail, 'error'); }); });
  /* ---------- محرر اللوجو لكل صورة ---------- */
  var iMod = $('#cp-ilogo'), iImg = $('#il-logo'), iBox = $('#il-prev'), iPlate = $('#il-plate'), iState = null, iImgIx = 0, iDrag = null;
  function iGet(n) { return iMod.querySelector('[data-ilogo="' + n + '"]'); }
  function iRadio(n) { return (iMod.querySelector('[name=' + n + ']:checked') || {}).value; }
  function iBoxCalc(bw, bh, ar) { var w = +iGet('logo_w').value / 100 * bw, h = w / ar, mh = 0.14 * bh; if (h > mh) { h = mh; w = h * ar; }
    var cx = Math.min(Math.max(iState.x / 100 * bw, 0), bw), cy = Math.min(Math.max(iState.y / 100 * bh, 0), bh);
    return { x: cx - w / 2, y: cy - h / 2, w: w, h: h }; }
  function iPrev() { if (!iState) return;
    if (iState.images[iImgIx]) iBox.style.backgroundImage = 'url("' + iState.images[iImgIx] + '")';
    $('#il-imgs').innerHTML = iState.images.length > 1 ? iState.images.map(function (u, i) { return '<button type="button" data-ilbg="' + i + '" class="w-8 h-10 rounded border-2 ' + (i === iImgIx ? 'border-brand-500' : 'border-transparent') + ' bg-cover bg-center" style="background-image:url(\'' + esc(u) + '\')"></button>'; }).join('') : '';
    var ar = (iImg.naturalWidth || 3) / (iImg.naturalHeight || 1), b = iBoxCalc(iBox.clientWidth, iBox.clientHeight, ar);
    iImg.style.left = b.x + 'px'; iImg.style.top = b.y + 'px'; iImg.style.width = b.w + 'px'; iImg.style.height = b.h + 'px';
    iImg.style.opacity = +iGet('logo_op').value / 100;
    var tint = iRadio('il_tint'), plate = iRadio('il_plate');
    iImg.style.filter = tint === 'white' ? 'brightness(0) invert(1)' : tint === 'black' ? 'brightness(0)' : '';
    var p = b.h * 0.3; iPlate.style.left = (b.x - p) + 'px'; iPlate.style.top = (b.y - p) + 'px'; iPlate.style.width = (b.w + 2 * p) + 'px'; iPlate.style.height = (b.h + 2 * p) + 'px';
    iPlate.style.background = plate === 'light' ? 'rgba(255,255,255,.85)' : plate === 'dark' ? 'rgba(0,0,0,.55)' : 'transparent';
    $('#il-w-v').textContent = iGet('logo_w').value + '%'; $('#il-o-v').textContent = iGet('logo_op').value + '%';
    $$('[data-ilp]', iMod).forEach(function (x) { x.classList.toggle('on', x.dataset.ilp === Math.round(iState.x) + ',' + Math.round(iState.y)); }); }
  function iClose() { dlgClose(iMod); iState = null; }
  function iOpen(id) { post({ action: 'logoinfo', id: id }).then(function (j) {
    if (!j.ok) return toast(T.err, 'error'); if (!j.logo) return toast(T.ilNone, 'info');
    iState = { id: id, x: j.pos.logo_x, y: j.pos.logo_y, images: j.images || [] }; iImgIx = 0;
    iGet('logo_w').value = j.pos.logo_w; iGet('logo_op').value = j.pos.logo_op;
    (iMod.querySelector('[name=il_tint][value="' + (j.pos.logo_tint || 'orig') + '"]') || {}).checked = true;
    (iMod.querySelector('[name=il_plate][value="' + (j.pos.logo_plate || 'none') + '"]') || {}).checked = true;
    iImg.onload = iPrev; iImg.src = j.logo; dlgOpen(iMod); iPrev();
  }).catch(function () { toast(T.offline, 'error'); }); }
  if (iMod) {
    iImg.addEventListener('pointerdown', function (e) { e.preventDefault(); iImg.setPointerCapture(e.pointerId); iDrag = iBox.getBoundingClientRect(); });
    iImg.addEventListener('pointermove', function (e) { if (!iDrag || !iState) return;
      iState.x = Math.min(100, Math.max(0, (e.clientX - iDrag.left) / iDrag.width * 100)); iState.y = Math.min(100, Math.max(0, (e.clientY - iDrag.top) / iDrag.height * 100)); iPrev(); });
    iImg.addEventListener('pointerup', function () { iDrag = null; });
    iMod.addEventListener('click', function (e) { if (e.target === iMod || e.target.closest('[data-ilx]')) return iClose();
      var lp = e.target.closest('[data-ilp]'); if (lp) { var v = lp.dataset.ilp.split(','); iState.x = +v[0]; iState.y = +v[1]; return iPrev(); }
      var bg = e.target.closest('[data-ilbg]'); if (bg) { iImgIx = +bg.dataset.ilbg; return iPrev(); } });
    iMod.addEventListener('input', function () { iPrev(); });
    iMod.addEventListener('change', function () { iPrev(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !iMod.classList.contains('hidden')) iClose(); });
    $('#il-save').addEventListener('click', function () { if (!iState) return; var btn = this; btn.disabled = true; var old = btn.textContent; btn.textContent = T.ilBusy;
      var lopts = { logo_x: Math.round(iState.x), logo_y: Math.round(iState.y), logo_w: +iGet('logo_w').value, logo_op: +iGet('logo_op').value, logo_tint: iRadio('il_tint'), logo_plate: iRadio('il_plate') };
      post({ action: 'logo', id: iState.id, logo: JSON.stringify(lopts) }).then(function (j) { btn.disabled = false; btn.textContent = old;
        if (!j.ok) return toast(j.error || T.err, 'error'); iClose(); toast(T.ilSaved); load(); }).catch(function () { btn.disabled = false; btn.textContent = old; toast(T.offline, 'error'); }); });
  }
  /* ---------- محرّر التصميم المدمج (Fabric) داخل البوب أب ---------- */
  var tMod = $('#cp-itxt'), fc = null, DIM = (P && P.dims) || [1080, 1350], FW = DIM[0], FH = DIM[1], FONTS = ['Cairo', 'Alexandria', 'Tajawal', 'Almarai', 'Changa', 'Reem Kufi'], uZoom = 1, _guides = [];
  function fcFit() { if (!fc) return; var wrap = $('#it-cwrap'); var dw = Math.min((wrap && wrap.clientWidth) || 420, Math.max(160, (($('#it-stage') || {}).clientHeight || window.innerHeight * 0.88) - 28) * FW / FH); // الصورة كاملة فوق لوحة الأدوات على الجوال
    var z = (dw / FW) * uZoom; fc.setZoom(z); fc.setDimensions({ width: Math.round(FW * z), height: Math.round(FH * z) }); var zl = $('#dz-zoom'); if (zl) zl.textContent = Math.round(uZoom * 100) + '%'; }
  function fcZoom(d) { uZoom = Math.max(0.3, Math.min(3, d === 0 ? 1 : uZoom * d)); fcFit(); }
  function fcActive() { return fc && fc.getActiveObject(); }
  function acc0() { return (P && P.accent) || '#0CD273'; }
  // لفّ العنوان الطويل لأسطر تملأ عرض المربع (Fabric لا يلفّ العربي RTL تلقائيًا) مع تصغير الحجم إن لزم
  function cpMeasure(px) { var c = cpMeasure._c || (cpMeasure._c = document.createElement('canvas').getContext('2d')); c.font = '900 ' + px + 'px Cairo, Alexandria, sans-serif'; return c; }
  function cpWrap(s, maxW, px) { var ctx = cpMeasure(px), ws = s.split(' '), lines = [], cur = ''; for (var i = 0; i < ws.length; i++) { var t = cur ? cur + ' ' + ws[i] : ws[i]; if (ctx.measureText(t).width <= maxW || !cur) cur = t; else { lines.push(cur); cur = ws[i]; } } if (cur) lines.push(cur); return lines; }
  function layoutHead(tb) { if (!tb || !tb.dzHead || !fc) return; var src = (tb.dzSrc || tb.text || '').replace(/\n/g, ' ').replace(/\s+/g, ' ').trim(); if (!src) return; var bw = tb.dzBw || tb.width, fsz = tb.fontSize, lines;
    for (var g = 0; g < 14; g++) { lines = cpWrap(src, bw, fsz); if ((lines.length <= 4 && fsz * 1.5 * lines.length <= FH * 0.30) || fsz <= 34) break; fsz = Math.max(34, fsz - 5); }
    tb.set({ fontSize: fsz, text: lines.join('\n') }); if (tb.initDimensions) tb.initDimensions();
    var bottom = FH * 0.93; tb.set({ top: Math.max(FH * 0.48, bottom - tb.height) }); if (tb.initDimensions) tb.initDimensions();
    if (tb.dzKickRef) tb.dzKickRef.set({ top: tb.top - FW * 0.045, left: (tb.dzBl || 0) + (tb.dzBw || bw) - (tb.dzKw || FW * 0.14) }); fc.requestRenderAll(); }
  // خانة النص الخارجية (التعديل المباشر بيبوّظ تحديد العربي في Fabric)
  function fcFocusTxt() { var inp = $('#dz-txt'); if (inp && !inp.disabled) { try { inp.focus(); inp.setSelectionRange(inp.value.length, inp.value.length); } catch (e) {} } }
  // الشرح يطابق ما على اللوحة: نص وشعار، أو شعار فقط، أو لا شيء يتحرك
  function dzHint() { if (!fc) return; var o = fc.getObjects(), t = o.some(function (x) { return x.type === 'textbox'; }), l = o.some(function (x) { return x.dzLogo; }) || !!(P && P.logo), m = t ? 'both' : l ? 'logo' : 'none'; ['both', 'logo', 'none'].forEach(function (k) { var e = $('#it-h-' + k); if (e) e.classList.toggle('hidden', k !== m); });
    var u = $('#dz-undo'), r = $('#dz-redo'); if (u) u.disabled = histIx <= 0; if (r) r.disabled = histIx >= hist.length - 1; }
  function fcTxtSync() { var inp = $('#dz-txt'); var o = fcActive(); var isT = o && o.type === 'textbox', one = $('#dz-one'); if (one) one.classList.toggle('hidden', !isT);
    if (inp) { if (isT) { inp.disabled = false; inp.value = o.text || ''; } else { inp.value = ''; inp.disabled = true; } }
    var sz = $('#dz-size'), szv = $('#dz-size-v'); if (sz) { var fs = isT ? Math.round((o.fontSize || 80) * (o.scaleY || 1)) : 80; sz.value = fs; if (szv) szv.textContent = fs; }
    var dc = $('#dz-color'); if (dc && o && o.fill && typeof o.fill === 'string' && o.fill[0] === '#') dc.value = o.fill;
    var fsel = $('#dz-font-sel'); if (fsel && isT && o.fontFamily) fsel.value = o.fontFamily;
    var lh = $('#dz-lh'), lhv = $('#dz-lh-v'); if (lh) { var v = isT ? (o.lineHeight || 1.3) : 1.3; lh.value = v; if (lhv) lhv.textContent = (+v).toFixed(2); }
    var ls = $('#dz-ls'), lsv = $('#dz-ls-v'); if (ls) { var v2 = isT ? (o.charSpacing || 0) : 0; ls.value = v2; if (lsv) lsv.textContent = v2; }
    var op = $('#dz-op'), opv = $('#dz-op-v'); if (op) { var v3 = Math.round((o && o.opacity != null ? o.opacity : 1) * 100); op.value = v3; if (opv) opv.textContent = v3 + '%'; }
  }
  // Fabric بيرسم العربي مكسور لو الخط لسه ما اتحمّلش؛ نعيد قياس كل نص بعد تحميل الخطوط
  function fcRefreshText() { if (!fc) return; fc.getObjects().forEach(function (o) { if (o.type === 'textbox' || o.type === 'i-text' || o.type === 'text') { o.set('dirty', true); if (o.initDimensions) o.initDimensions(); } }); fc.requestRenderAll(); }
  function fcEnsureFonts() { if (!document.fonts || !document.fonts.load) return Promise.resolve(); return Promise.all(['900 64px Cairo', '700 64px Cairo', '400 64px Cairo', '800 64px Alexandria', '700 64px Tajawal'].map(function (f) { return document.fonts.load(f).catch(function () {}); })); }
  // خصائص المستند القابل للإعادة (بدون مراجع دائرية مثل dzKickRef)
  var DOC_PROPS = ['dzLogo', 'dzBg', 'dzKick', 'dzHead', 'dzHero', 'dzBw', 'dzSrc', 'dzBl', 'dzKw', 'dzFx', 'cropX', 'cropY', 'selectable', 'evented', 'editable', 'direction', 'splitByGrapheme'];
  // يغمّق لون hex بنسبة k (0..1)
  function fxShade(h, k) { h = String(h || '#0CD273').replace('#', ''); if (h.length < 6) h = '2563eb'; var r = parseInt(h.slice(0, 2), 16), g = parseInt(h.slice(2, 4), 16), b = parseInt(h.slice(4, 6), 16); function f(x) { return Math.max(0, Math.min(255, Math.round(x * k))).toString(16).padStart(2, '0'); } return '#' + f(r) + f(g) + f(b); }
  // يطبّق تأثيرًا على صندوق العنوان (Fabric) ويخزّنه في dzFx ليُحفظ في التصميم
  function fcApplyFx(o, fx) {
    if (!o || !window.fabric) return;
    var acc = (P && P.accent) || '#0CD273', fs = o.fontSize || 40;
    o.set({ shadow: null, stroke: null, strokeWidth: 0, paintFirst: 'fill', fill: '#ffffff' });
    if (fx === 'shadow') { o.set('shadow', new fabric.Shadow({ color: 'rgba(6,14,10,.6)', blur: Math.round(fs * 0.08), offsetX: Math.round(fs * 0.07), offsetY: Math.round(fs * 0.07) })); }
    else if (fx === 'outline') { o.set({ stroke: '#0F1612', strokeWidth: Math.max(2, Math.round(fs * 0.06)), paintFirst: 'stroke', shadow: new fabric.Shadow({ color: 'rgba(0,0,0,.4)', blur: 6, offsetX: Math.round(fs * 0.05), offsetY: Math.round(fs * 0.05) }) }); }
    else if (fx === 'sticker') { o.set({ fill: acc, stroke: '#ffffff', strokeWidth: Math.max(4, Math.round(fs * 0.11)), paintFirst: 'stroke', shadow: new fabric.Shadow({ color: 'rgba(0,0,0,.4)', blur: Math.round(fs * 0.1), offsetX: 0, offsetY: Math.round(fs * 0.08) }) }); }
    else if (fx === '3d') { o.set({ fill: acc, stroke: fxShade(acc, 0.3), strokeWidth: 2, paintFirst: 'stroke', shadow: new fabric.Shadow({ color: fxShade(acc, 0.42), blur: 0, offsetX: Math.round(fs * 0.06), offsetY: Math.round(fs * 0.06) }) }); }
    else if (fx === 'gold') { o.set('fill', new fabric.Gradient({ type: 'linear', gradientUnits: 'percentage', coords: { x1: 0, y1: 0, x2: 0, y2: 1 }, colorStops: [{ offset: 0, color: '#fff7cc' }, { offset: .42, color: '#f5d142' }, { offset: .6, color: '#c9971f' }, { offset: 1, color: '#8a6a16' }] })); o.set('shadow', new fabric.Shadow({ color: 'rgba(0,0,0,.5)', blur: 4, offsetX: 0, offsetY: Math.round(fs * 0.04) })); }
    else if (fx === 'glow') { o.set('shadow', new fabric.Shadow({ color: acc, blur: Math.round(fs * 0.3), offsetX: 0, offsetY: 0 })); }
    o.dzFx = fx || 'none';
    o.set('dirty', true); if (o.initDimensions) o.initDimensions(); if (o.setCoords) o.setCoords();
    if (fc) fc.renderAll();
  }
  function fcHead() { return fc ? fc.getObjects().filter(function (o) { return o.dzHead; })[0] : null; }
  // ====== قص تفاعلي بالماوس (Crop) ======
  var cropState = null;
  function cropBar(show) { var el = $('#dz-cropbar'); if (el) el.classList.toggle('hidden', !show); }
  function enterCrop() { if (!fc || cropState) return; var o = fcActive(); var img = (o && o.type === 'image') ? o : null;
    if (!img) { fc.getObjects().forEach(function (x) { if (!img && x.type === 'image' && x.dzHero) img = x; }); }
    if (!img) { toast(T.cropPick || 'اختر صورة لقصّها', 'info'); return; }
    var b = img.getBoundingRect(true, true);
    var cr = new fabric.Rect({ left: b.left, top: b.top, width: b.width, height: b.height, fill: 'rgba(35,237,136,0.08)', stroke: '#2DD680', strokeDashArray: [8, 5], strokeWidth: 2 / fc.getZoom(), cornerColor: '#2DD680', cornerStrokeColor: '#078248', transparentCorners: false, cornerSize: 14, lockRotation: true, hasRotatingPoint: false, dzCropRect: true, excludeFromExport: true });
    cr.setControlsVisibility && cr.setControlsVisibility({ mtr: false });
    fc.add(cr); fc.setActiveObject(cr); cropState = { img: img }; cropBar(true); fc.requestRenderAll();
  }
  function applyCrop() { if (!cropState) return; var img = cropState.img, cr = null; fc.getObjects().forEach(function (x) { if (x.dzCropRect) cr = x; }); if (!cr) { cancelCrop(); return; }
    var sx = img.scaleX || 1, sy = img.scaleY || 1, ibr = img.getBoundingRect(true, true);
    var el = img._element || {}, maxW = el.naturalWidth || img.width, maxH = el.naturalHeight || img.height;
    var ncx = (img.cropX || 0) + Math.max(0, (cr.left - ibr.left)) / sx;
    var ncy = (img.cropY || 0) + Math.max(0, (cr.top - ibr.top)) / sy;
    var nw = Math.min(cr.getScaledWidth() / sx, maxW - ncx), nh = Math.min(cr.getScaledHeight() / sy, maxH - ncy);
    if (nw > 8 && nh > 8) { img.set({ cropX: Math.round(ncx), cropY: Math.round(ncy), width: Math.round(nw), height: Math.round(nh), originX: 'left', originY: 'top', left: cr.left, top: cr.top }); img.setCoords(); }
    fc.remove(cr); cropState = null; cropBar(false); fc.requestRenderAll(); histSnapSoon();
  }
  function cancelCrop() { if (!cropState) return; fc.getObjects().forEach(function (x) { if (x.dzCropRect) fc.remove(x); }); cropState = null; cropBar(false); fc.requestRenderAll(); }
  var MIN_READ = 30; // أصغر حجم خط مقروء (في فضاء 1080)
  // يحسب الإطار الفعلي لعنصر (بعد المقياس) - زاوية 0 في محررنا
  function fcBBox(o) { var w = (o.width || 0) * (o.scaleX || 1), h = (o.height || 0) * (o.scaleY || 1); var l = o.left || 0, t = o.top || 0; if (o.originX === 'center') l -= w / 2; if (o.originY === 'center') t -= h / 2; return { l: l, t: t, r: l + w, b: t + h, w: w, h: h }; }
  // يعيد ملاءمة كل النصوص داخل حدود الصورة؛ يرجّع { severe:[], warn:[] }
  function fcFitAll() { if (!fc) return { severe: [], warn: [] }; var mg = FW * 0.04, severe = [], warn = [];
    // ملاحظة: لا نعيد تشغيل layoutHead هنا (كان يرجّع العنوان لمكانه التلقائي ويضيّع تحريك المستخدم). نكتفي بالقنص داخل الحدود.
    fc.getObjects().forEach(function (o) {
      if (o.type !== 'textbox' && o.type !== 'i-text' && o.type !== 'text') return;
      var eff = (o.fontSize || 0) * (o.scaleY || 1);
      // اقنص داخل الحدود
      var bb = fcBBox(o);
      if (bb.w < FW && bb.l < mg) { o.set('left', (o.left || 0) + (mg - bb.l)); }
      bb = fcBBox(o); if (bb.w < FW && bb.r > FW - mg) { o.set('left', (o.left || 0) - (bb.r - (FW - mg))); }
      bb = fcBBox(o); if (bb.h < FH && bb.t < mg) { o.set('top', (o.top || 0) + (mg - bb.t)); }
      bb = fcBBox(o); if (bb.h < FH && bb.b > FH - mg) { o.set('top', (o.top || 0) - (bb.b - (FH - mg))); }
      if (o.setCoords) o.setCoords();
      bb = fcBBox(o);
      var out = bb.l < -2 || bb.t < -2 || bb.r > FW + 2 || bb.b > FH + 2; // خارج حدود الصورة فعلاً = خطأ خطير
      if (out) severe.push(o); else if (eff && eff < MIN_READ) warn.push(o); // داخل الحدود لكن صغير جدًا = تحذير
    });
    fc.requestRenderAll(); return { severe: severe, warn: warn };
  }
  // تصدير التصميم: صورة PNG + مستند JSON، بعد ضمان تحميل الخطوط + فحص التخطيط (يمنع عند خطأ خطير)
  function fcExport(cb) { if (!fc) { cb(null, null, { severe: [], warn: [] }); return; } if (cropState) cancelCrop(); fc.discardActiveObject(); var z = fc.getZoom(); fc.setZoom(1); fc.setDimensions({ width: FW, height: FH });
    var fin = function () { fcRefreshText(); var issues = fcFitAll(); fc.renderAll(); var data = fc.toDataURL({ format: 'png', multiplier: 1 }); var doc = ''; try { var dj = fc.toJSON(DOC_PROPS); dj.dzW = FW; dj.dzH = FH; doc = JSON.stringify(dj); } catch (e) {} fc.setZoom(z); fcFit(); cb(data, doc, issues); };
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(fin).catch(fin); else fin(); }
  // ====== سجل التراجع/الإعادة + الحفظ التلقائي للمسودة ======
  var hist = [], histIx = -1, histLock = false, draftKey = null, snapT = null;
  function histSnap() { if (!fc || histLock) return; var s; try { s = JSON.stringify(fc.toJSON(DOC_PROPS)); } catch (e) { return; } if (hist[histIx] === s) return; hist = hist.slice(0, histIx + 1); hist.push(s); if (hist.length > 40) hist.shift(); histIx = hist.length - 1; dzHint(); if (hist.length > 1) autosaveDraft(s); }
  // بعد تحميل التصميم: جهّز السجل، واسترجع آخر مسودة غير محفوظة إن وُجدت (بعد انقطاع)
  function tAfterLoad() { histInit(); var o = fcHead(), fxs = $('#it-fx'); if (fxs) fxs.value = (o && o.dzFx) || 'none'; setTimeout(function () { var d = readDraft(); if (d && d.s) { histApply(d.s); setTimeout(function () { var h = fcHead(), s2 = $('#it-fx'); if (s2) s2.value = (h && h.dzFx) || 'none'; histSnap(); }, 500); toast(T.draftBack || 'تم استرجاع آخر تعديل غير محفوظ', 'info'); } }, 500); }
  function histSnapSoon() { clearTimeout(snapT); snapT = setTimeout(histSnap, 350); }
  function histApply(s) { if (!s) return; histLock = true; fc.loadFromJSON(s, function () { fcFit(); tNormalize(); fcTxtSync(); dzHint(); fcEnsureFonts().then(function () { fcRefreshText(); fc.requestRenderAll(); }); fc.requestRenderAll(); histLock = false; }); }
  function histInit() { hist = []; histIx = -1; fcTxtSync(); dzHint(); setTimeout(function () { histSnap(); }, 300); }
  function undo() { if (histIx > 0) { histIx--; histApply(hist[histIx]); autosaveDraft(hist[histIx]); } }
  function redo() { if (histIx < hist.length - 1) { histIx++; histApply(hist[histIx]); autosaveDraft(hist[histIx]); } }
  function autosaveDraft(s) { if (!draftKey) return; try { localStorage.setItem(draftKey, JSON.stringify({ t: Date.now(), s: s })); } catch (e) {} }
  function clearDraft() { if (!draftKey) return; try { localStorage.removeItem(draftKey); } catch (e) {} }
  function readDraft() { if (!draftKey) return null; try { var d = JSON.parse(localStorage.getItem(draftKey) || 'null'); return d && d.s ? d : null; } catch (e) { return null; } }
  function setDim(w, h) { FW = w; FH = h; draftKey = 'cpdz_' + (C.wid || '') + '_' + tMod.dataset.id + (w === 1080 && h === 1350 ? '' : '_' + w + 'x' + h); fcFit(); }
  function tOpen(id) {
    if (!tMod) return; if (!window.fabric) { toast(T.err, 'error'); return; }
    var it = items.find(function (i) { return i.id === id; }); if (!it) return;
    tMod.dataset.id = id; dlgOpen(tMod); uZoom = 1;
    setDim(DIM[0], DIM[1]); // مقاس الخطة، والمسودة مربوطة به
    // سجل النسخ السابقة
    var vsel = $('#dz-vers'); if (vsel) { vsel.classList.add('hidden'); vsel.innerHTML = '<option value="">' + esc(T.verLabel || '⟲ نسخة سابقة') + '</option>';
      if (it.n_vers > 0) post({ action: 'docvers', id: id }).then(function (j) { if (j && j.ok && (j.versions || []).length) { j.versions.forEach(function (v) { var d = v.t ? new Date(v.t * 1000) : null; var lab = d ? (d.getMonth() + 1) + '/' + d.getDate() + ' ' + d.getHours() + ':' + ('0' + d.getMinutes()).slice(-2) : ('#' + v.i); vsel.innerHTML += '<option value="' + v.i + '">' + esc(lab) + '</option>'; }); vsel.classList.remove('hidden'); } }).catch(function () {}); }
    if (!fc) { fc = new fabric.Canvas('it-canvas', { backgroundColor: '#081510', preserveObjectStacking: true, allowTouchScrolling: false });
      fc.on('selection:created', fcTxtSync); fc.on('selection:updated', fcTxtSync); fc.on('selection:cleared', fcTxtSync);
      fc.on('object:modified', histSnapSoon); fc.on('object:added', function () { if (!histLock) histSnapSoon(); }); fc.on('object:removed', function () { if (!histLock) histSnapSoon(); });
      // محاذاة ذكية مع خطوط إرشاد مرئية أثناء السحب (التصاق لمنتصف الصورة والهوامش الآمنة)
      fc.on('object:moving', function (e) { var o = e.target; if (!o || !o.getCenterPoint) return; var th = 14, mg = FW * 0.07, c = o.getCenterPoint(), hw = (o.getScaledWidth ? o.getScaledWidth() / 2 : 0), hh = (o.getScaledHeight ? o.getScaledHeight() / 2 : 0); _guides = [];
        var xT = [[FW / 2, FW / 2], [mg + hw, mg], [FW - mg - hw, FW - mg]]; var yT = [[FH / 2, FH / 2], [mg + hh, mg], [FH - mg - hh, FH - mg]];
        var gx = null, gy = null;
        xT.forEach(function (s) { if (gx === null && Math.abs(c.x - s[0]) < th) { gx = s[0]; _guides.push({ x: s[1] }); } });
        yT.forEach(function (s) { if (gy === null && Math.abs(c.y - s[0]) < th) { gy = s[0]; _guides.push({ y: s[1] }); } });
        if (gx !== null || gy !== null) { o.setPositionByOrigin(new fabric.Point(gx !== null ? gx : c.x, gy !== null ? gy : c.y), 'center', 'center'); o.setCoords(); }
        // شريط الهوية يتبع العنوان أثناء التحريك (فوق حافته مباشرة)
        if (o.dzHead && o.dzKickRef) { o.dzKickRef.set({ top: o.top - FW * 0.04, left: (o.dzBl || 0) + (o.dzBw || o.width) - (o.dzKw || FW * 0.14) }); o.dzKickRef.setCoords(); } });
      fc.on('mouse:up', function () { if (_guides.length) { _guides = []; fc.requestRenderAll(); } });
      fc.on('after:render', function () { if (!_guides.length) return; var ctx = fc.getContext(), z = fc.getZoom(); ctx.save(); ctx.strokeStyle = '#2DD680'; ctx.lineWidth = 1; ctx.setLineDash([6, 4]);
        _guides.forEach(function (g) { ctx.beginPath(); if (g.x != null) { ctx.moveTo(g.x * z, 0); ctx.lineTo(g.x * z, FH * z); } else { ctx.moveTo(0, g.y * z); ctx.lineTo(FW * z, g.y * z); } ctx.stroke(); }); ctx.restore(); });
      // الكتابة المباشرة على العربي بتتكسر في Fabric، فالدبل-كليك على النص يودّي لخانة الكتابة الجانبية
      fc.on('mouse:dblclick', function (e) { var t = e && e.target; if (t && t.type === 'textbox') { fc.setActiveObject(t); fcTxtSync(); var inp = $('#dz-txt'); if (inp) { inp.disabled = false; try { inp.focus(); inp.select(); } catch (x) {} } } }); }
    fc.clear(); fc.setBackgroundImage(null, fc.renderAll.bind(fc)); fcFit();
    // لو في مستند تصميم محفوظ (تعديل يدوي سابق) نفتحه كما هو بكل طبقاته بدل ما نعيد البناء - عشان ما «يرجعش»
    if (it.has_doc) { post({ action: 'getdoc', id: id }).then(function (j) { if (j && j.ok && j.doc) { setDim(+j.doc.dzW || 1080, +j.doc.dzH || 1350); /* مستند قديم بلا مقاس حُفظ على 1080×1350 */ fc.loadFromJSON(j.doc, function () { fcFit(); tNormalize(); fcEnsureFonts().then(function () { fcRefreshText(); tNormalize(); fc.requestRenderAll(); }); if (document.fonts && document.fonts.ready) document.fonts.ready.then(function () { fcRefreshText(); fc.requestRenderAll(); }); fc.requestRenderAll(); tAfterLoad(); }); } else tBuildFresh(it); }).catch(function () { tBuildFresh(it); }); return; }
    tBuildFresh(it);
  }
  // إعدادات عنصر «تحريك المكان فقط»: بلا تكبير/تدوير، مقبض تحريك فقط
  var MOVE_ONLY = { lockScalingX: true, lockScalingY: true, lockRotation: true, lockSkewingX: true, lockSkewingY: true, hasControls: false, hasBorders: true, editable: false };
  // بعد تحميل مستند محفوظ: النص واللوجو «تحريك فقط»، والخلفية/التدرّج/الشريط مقفولة
  function tNormalize() { if (!fc) return;
    fc.getObjects().slice().forEach(function (o) { if (o.dzKick) fc.remove(o); }); // إزالة شريط الهوية القديم خالص
    fc.getObjects().forEach(function (o) {
      if (o.dzHead || o.dzLogo) { o.set(MOVE_ONLY); if (o.dzHead) { o.dzBw = o.dzBw || o.width; o.dzBl = (o.dzBl != null) ? o.dzBl : o.left; } o.dzKickRef = null; }
      else if (o.dzHero || o.dzBg) { o.set({ selectable: false, evented: false }); }
      o.setCoords && o.setCoords(); }); fc.requestRenderAll(); }
  function tBuildFresh(it) {
    var acc = (P && P.accent) || '#0CD273';
    // في وضع الذكاء: النص مرسوم داخل الصورة نفسها، فنعرض التصميم النهائي ونحرّك اللوجو فقط (بلا نص مكرّر ولا تأثير)
    var isAi = !!(P && P.design_mode === 'ai');
    var fxWrap = $('#it-fx'); if (fxWrap && fxWrap.closest('div')) fxWrap.closest('div').style.display = isAi ? 'none' : '';
    // الخلفية: في الذكاء = الصورة النهائية بدون اللوجو (media_raw)، وإلا الصورة النضيفة
    var rawId = (it.media_raw || [])[0] || (it.media_ids || [])[0];
    if (rawId) fabric.Image.fromURL(murl(rawId), function (im) { if (!im || !im.width) return; var k = Math.max(FW / im.width, FH / im.height); im.set({ scaleX: k, scaleY: k, originX: 'center', originY: 'center', left: FW / 2, top: FH / 2, dzHero: true, selectable: false, evented: false }); fc.add(im); im.sendToBack(); fc.requestRenderAll(); });
    if (!isAi) {
      // تدرّج داكن من الأسفل - مقفول
      var scrim = new fabric.Rect({ left: 0, top: FH * 0.40, width: FW, height: FH * 0.60, selectable: false, evented: false, dzBg: true });
      scrim.set('fill', new fabric.Gradient({ type: 'linear', coords: { x1: 0, y1: 0, x2: 0, y2: FH * 0.60 }, colorStops: [{ offset: 0, color: 'rgba(6,18,12,0)' }, { offset: 0.55, color: 'rgba(6,18,12,0.55)' }, { offset: 1, color: 'rgba(6,18,12,0.92)' }] }));
      fc.add(scrim);
      var head0 = String(it.headline || '').replace(/[«»]/g, '').replace(/\s+/g, ' ').trim() || T.edHead, hRtl = /[\u0600-\u06ff]/.test(head0);
      var bw = FW * 0.86, bl = FW * 0.07;
      var fs = head0.split(' ').length >= 4 ? 0.075 : 0.088;
      // العنوان - تحريك المكان فقط
      var tb = new fabric.Textbox(head0, { left: bl, top: FH * 0.72, width: bw, fontSize: Math.round(FW * fs), fill: '#ffffff', fontWeight: '900', fontFamily: 'Cairo', textAlign: hRtl ? 'right' : 'left', direction: hRtl ? 'rtl' : 'ltr', splitByGrapheme: false });
      tb.set(MOVE_ONLY); tb.dzHead = true; tb.dzBw = bw; tb.dzSrc = head0; tb.dzBl = bl;
      if (P && P.txt_effect && P.txt_effect !== 'none') fcApplyFx(tb, P.txt_effect); // التأثير المختار وقت الإنشاء يُطبّق تلقائيًا
      fc.add(tb); fc.setActiveObject(tb); fc.requestRenderAll();
      fcEnsureFonts().then(function () { fcRefreshText(); layoutHead(tb); fc.requestRenderAll(); });
      if (document.fonts && document.fonts.ready) document.fonts.ready.then(function () { fcRefreshText(); layoutHead(tb); fc.requestRenderAll(); });
    }
    // اللوجو - تحريك المكان فقط (في كل الأوضاع، فهو عنصرنا نحن)
    if (P && P.logo) fabric.Image.fromURL(P.logo, function (lg) { if (!lg || !lg.width) return; var k = (FW * 0.20) / lg.width; lg.set({ scaleX: k, scaleY: k, left: FW * 0.74, top: FH * 0.035, dzLogo: true }); lg.set(MOVE_ONLY); fc.add(lg); fc.requestRenderAll(); });
    tAfterLoad();
  }
  function tClose() { if (tMod) dlgClose(tMod); }
  if (tMod) {
    window.addEventListener('resize', function () { if (!tMod.classList.contains('hidden')) fcFit(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !tMod.classList.contains('hidden')) tClose(); });
    var dzTxt = $('#dz-txt');
    if (dzTxt) dzTxt.addEventListener('input', function () { var o = fcActive(); if (o && o.type === 'textbox') { o.set('text', dzTxt.value); if (o.initDimensions) o.initDimensions(); fc.requestRenderAll(); histSnapSoon(); } });
    var itFx = $('#it-fx');
    if (itFx) itFx.addEventListener('change', function () { var o = fcHead(); if (!o) { var a = fcActive(); if (a && a.type === 'textbox') o = a; } if (o) { fcApplyFx(o, itFx.value); histSnap(); } else toast(T.fxPick, 'error'); });
    tMod.addEventListener('click', function (e) {
      if (e.target === tMod || e.target.closest('[data-tclose]')) return tClose();
      var b = e.target.closest('[data-dz]'); if (!b || !fc) return; var cmd = b.dataset.dz, o = fcActive();
      if (cmd === 'addtext') { var nt = new fabric.Textbox(T.edText, { left: FW * 0.12, top: FH * 0.42, width: FW * 0.6, fontSize: Math.round(FW * 0.06), fill: ($('#dz-color') || {}).value || '#ffffff', fontFamily: 'Cairo', fontWeight: '700', textAlign: 'right', direction: 'rtl', editable: false }); fc.add(nt); fc.setActiveObject(nt); fcTxtSync(); var inp = $('#dz-txt'); if (inp) inp.select(); fc.requestRenderAll(); }
      else if (cmd === 'del' && o) { fc.remove(o); fcTxtSync(); fc.requestRenderAll(); }
      else if (cmd === 'front' && o) { o.bringToFront(); fc.requestRenderAll(); }
      else if (cmd === 'back' && o) { o.sendToBack(); fc.requestRenderAll(); }
      else if (cmd === 'dup' && o && o.clone) { o.clone(function (c) { c.set({ left: (o.left || 0) + 30, top: (o.top || 0) + 30 }); if (o.dzLogo) c.dzLogo = true; fc.add(c); fc.setActiveObject(c); fcTxtSync(); fc.requestRenderAll(); }); }
      else if (cmd === 'bold' && o && o.set) { o.set('fontWeight', (o.fontWeight === '900' || o.fontWeight === 'bold') ? '400' : '900'); fc.requestRenderAll(); }
      else if (cmd === 'font' && o && o.set) { var i = (FONTS.indexOf(o.fontFamily) + 1) % FONTS.length; o.set('fontFamily', FONTS[i]); fc.requestRenderAll(); toast(FONTS[i], 'info'); if (document.fonts && document.fonts.load) document.fonts.load('700 64px ' + FONTS[i]).then(fcRefreshText).catch(function () {}); }
      else if (cmd === 'al-right' && o && o.set) { o.set('textAlign', 'right'); fc.requestRenderAll(); }
      else if (cmd === 'al-center' && o && o.set) { o.set('textAlign', 'center'); fc.requestRenderAll(); }
      else if (cmd === 'al-left' && o && o.set) { o.set('textAlign', 'left'); fc.requestRenderAll(); }
      else if (cmd === 'undo') { undo(); }
      else if (cmd === 'redo') { redo(); }
      else if (cmd === 'zin') { fcZoom(1.2); }
      else if (cmd === 'zout') { fcZoom(1 / 1.2); }
      else if (cmd === 'zfit') { fcZoom(0); }
      else if (cmd === 'group') { var a = fc.getActiveObject(); if (a && a.type === 'activeSelection' && a.toGroup) { a.toGroup(); fc.requestRenderAll(); histSnapSoon(); } else toast(T.grpHint || 'اختر عنصرين أو أكثر', 'info'); }
      else if (cmd === 'ungroup') { var g = fc.getActiveObject(); if (g && g.type === 'group' && g.toActiveSelection) { g.toActiveSelection(); fc.requestRenderAll(); histSnapSoon(); } }
      else if (cmd.indexOf('ca-') === 0 && o) { var w2 = o.getScaledWidth ? o.getScaledWidth() : 0, h2 = o.getScaledHeight ? o.getScaledHeight() : 0, mg2 = FW * 0.07;
        if (cmd === 'ca-left') o.set('left', mg2 + (o.originX === 'center' ? w2 / 2 : 0)); else if (cmd === 'ca-cx') o.setPositionByOrigin(new fabric.Point(FW / 2, o.getCenterPoint().y), 'center', 'center'); else if (cmd === 'ca-right') o.set('left', FW - mg2 - (o.originX === 'center' ? w2 / 2 : w2));
        else if (cmd === 'ca-top') o.set('top', mg2 + (o.originY === 'center' ? h2 / 2 : 0)); else if (cmd === 'ca-cy') o.setPositionByOrigin(new fabric.Point(o.getCenterPoint().x, FH / 2), 'center', 'center'); else if (cmd === 'ca-bottom') o.set('top', FH - mg2 - (o.originY === 'center' ? h2 / 2 : h2));
        o.setCoords(); fc.requestRenderAll(); histSnapSoon(); }
      else if (cmd === 'sh-rect') { var r = new fabric.Rect({ left: FW * 0.3, top: FH * 0.4, width: FW * 0.4, height: FW * 0.18, fill: acc0(), rx: 12, ry: 12 }); fc.add(r); fc.setActiveObject(r); fc.requestRenderAll(); histSnapSoon(); }
      else if (cmd === 'sh-circle') { var ci = new fabric.Circle({ left: FW * 0.38, top: FH * 0.38, radius: FW * 0.12, fill: acc0() }); fc.add(ci); fc.setActiveObject(ci); fc.requestRenderAll(); histSnapSoon(); }
      else if (cmd === 'sh-line') { var ln = new fabric.Rect({ left: FW * 0.2, top: FH * 0.5, width: FW * 0.6, height: Math.round(FW * 0.012), fill: acc0(), rx: 4, ry: 4 }); fc.add(ln); fc.setActiveObject(ln); fc.requestRenderAll(); histSnapSoon(); }
      else if (cmd === 'flip-h' && o) { o.set('flipX', !o.flipX); fc.requestRenderAll(); histSnapSoon(); }
      else if (cmd === 'flip-v' && o) { o.set('flipY', !o.flipY); fc.requestRenderAll(); histSnapSoon(); }
      else if (cmd === 'crop') { enterCrop(); }
      else if (cmd === 'crop-ok') { applyCrop(); }
      else if (cmd === 'crop-x') { cancelCrop(); }
      else if (cmd === 'lock' && o && o.set) { var lk = !o.dzLocked; o.dzLocked = lk; o.set({ lockMovementX: lk, lockMovementY: lk, lockScalingX: lk, lockScalingY: lk, lockRotation: lk, hasControls: !lk }); fc.requestRenderAll(); toast(lk ? (T.lkOn || 'مقفول') : (T.lkOff || 'مفتوح'), 'info'); histSnapSoon(); }
      else if (cmd === 'hide' && o && o.set) { o.set('visible', o.visible === false); fc.discardActiveObject(); fcTxtSync(); fc.requestRenderAll(); histSnapSoon(); }
    });
    document.addEventListener('keydown', function (e) { if (tMod.classList.contains('hidden')) return; var k = (e.key || '').toLowerCase();
      var inField = /^(input|textarea|select)$/i.test((e.target && e.target.tagName) || '');
      if ((e.ctrlKey || e.metaKey) && k === 'z') { e.preventDefault(); if (e.shiftKey) redo(); else undo(); return; }
      if ((e.ctrlKey || e.metaKey) && k === 'y') { e.preventDefault(); redo(); return; }
      if (inField) return; // لا نتدخل أثناء الكتابة في الخانات
      var o = fcActive(); if (!o) return;
      var step = e.shiftKey ? 10 : 1, moved = false;
      if (k === 'arrowleft') { o.set('left', (o.left || 0) - step); moved = true; } else if (k === 'arrowright') { o.set('left', (o.left || 0) + step); moved = true; }
      else if (k === 'arrowup') { o.set('top', (o.top || 0) - step); moved = true; } else if (k === 'arrowdown') { o.set('top', (o.top || 0) + step); moved = true; }
      if (moved) { e.preventDefault(); o.setCoords(); fc.requestRenderAll(); histSnapSoon(); } });
    var vsel2 = $('#dz-vers'); if (vsel2) vsel2.addEventListener('change', function () { var i = this.value; if (i === '') return; var id = +tMod.dataset.id; post({ action: 'docver', id: id, i: i }).then(function (j) { if (!j || !j.ok || !j.doc) return toast((j && j.error) || T.err, 'error'); { setDim(+j.doc.dzW || 1080, +j.doc.dzH || 1350); histApply(j.doc); setTimeout(histSnap, 500); toast(T.verLoaded || 'تم تحميل النسخة - احفظ لاعتمادها', 'info'); } }).catch(function () { toast(T.offline, 'error'); }); this.value = ''; });
    var dc = $('#dz-color'); if (dc) dc.addEventListener('input', function () { var o = fcActive(); if (o && o.set) { o.set('fill', this.value); fc.requestRenderAll(); histSnapSoon(); } });
    var dsz = $('#dz-size'); if (dsz) dsz.addEventListener('input', function () { var o = fcActive(); if (o && o.set && o.type === 'textbox') { o.set('fontSize', +this.value); if (o.initDimensions) o.initDimensions(); fc.requestRenderAll(); var lbl = $('#dz-size-v'); if (lbl) lbl.textContent = this.value; histSnapSoon(); } });
    var dfs = $('#dz-font-sel'); if (dfs) dfs.addEventListener('change', function () { var o = fcActive(); if (o && o.set && o.type === 'textbox') { o.set('fontFamily', this.value); if (o.initDimensions) o.initDimensions(); fc.requestRenderAll(); if (document.fonts && document.fonts.load) document.fonts.load('700 64px ' + this.value).then(fcRefreshText).catch(function () {}); histSnapSoon(); } });
    var dlh = $('#dz-lh'); if (dlh) dlh.addEventListener('input', function () { var o = fcActive(); if (o && o.set && o.type === 'textbox') { o.set('lineHeight', +this.value); if (o.initDimensions) o.initDimensions(); fc.requestRenderAll(); var l = $('#dz-lh-v'); if (l) l.textContent = (+this.value).toFixed(2); } });
    var dls = $('#dz-ls'); if (dls) dls.addEventListener('input', function () { var o = fcActive(); if (o && o.set && o.type === 'textbox') { o.set('charSpacing', +this.value); if (o.initDimensions) o.initDimensions(); fc.requestRenderAll(); var l = $('#dz-ls-v'); if (l) l.textContent = this.value; } });
    var dop = $('#dz-op'); if (dop) dop.addEventListener('input', function () { var o = fcActive(); if (o && o.set) { o.set('opacity', (+this.value) / 100); fc.requestRenderAll(); var l = $('#dz-op-v'); if (l) l.textContent = this.value + '%'; } });
    // استبدال الصورة المحددة من ملف
    var rImgIn = $('#dz-img-in'); if (rImgIn) rImgIn.addEventListener('change', function () { var f = this.files && this.files[0], o = fcActive(); if (!f) return; var rd = new FileReader(); rd.onload = function () { if (o && o.type === 'image' && o.setSrc) { o.setSrc(rd.result, function () { fc.requestRenderAll(); histSnapSoon(); }, { crossOrigin: 'anonymous' }); } else { fabric.Image.fromURL(rd.result, function (im) { if (!im) return; var k = (FW * 0.4) / im.width; im.set({ scaleX: k, scaleY: k, left: FW * 0.3, top: FH * 0.35 }); fc.add(im); fc.setActiveObject(im); fc.requestRenderAll(); histSnapSoon(); }); } }; rd.readAsDataURL(f); this.value = ''; });
    document.addEventListener('click', function (e) { if (e.target && e.target.closest && e.target.closest('[data-dz="replace-img"]') && !tMod.classList.contains('hidden')) { var fi = $('#dz-img-in'); if (fi) fi.click(); } });
    $('#it-save').addEventListener('click', function () {
      if (!fc) return; var id = +tMod.dataset.id, btn = this; btn.disabled = true; var old = btn.textContent; btn.textContent = T.ilBusy;
      fcExport(function (data, doc, iss) {
        if (iss && iss.severe && iss.severe.length) { btn.disabled = false; btn.textContent = old; toast(T.layoutErr, 'error'); return; }
        if (iss && iss.warn && iss.warn.length) toast(T.layoutWarn, 'info');
        // تحذير التزام بالهوية: الشركة لها شعار لكن التصميم بدون طبقة شعار
        if (P && P.has_logo && fc && !fc.getObjects().some(function (o) { return o.dzLogo; })) toast(T.brandNoLogo || 'تنبيه: التصميم بدون شعار الشركة.', 'info');
        post({ action: 'savecanvas', id: id, img: data, doc: doc }).then(function (j) { btn.disabled = false; btn.textContent = old; if (!j.ok) return toast(j.error || T.err, 'error'); clearDraft(); tClose(); toast(T.itSaved); load(); }).catch(function () { btn.disabled = false; btn.textContent = old; toast(T.offline, 'error'); });
      });
    });
    var itAll = $('#it-all');
    if (itAll) itAll.addEventListener('click', function () {
      if (!fc) return; var id = +tMod.dataset.id, btn = this; btn.disabled = true; var old = btn.textContent; btn.textContent = T.ilBusy;
      // اقرأ ستايل العنوان الرئيسي (أكبر textbox) لتطبيقه على باقي المنشورات
      var heads = fc.getObjects().filter(function (o) { return o.type === 'textbox'; });
      var main = heads.sort(function (a, b) { return (b.fontSize || 0) - (a.fontSize || 0); })[0];
      var sty = {};
      if (main) { sty.txt_scale = Math.round(((main.fontSize || 80) * (main.scaleY || 1)) / (FW * 0.085) * 100); if (main.fill && typeof main.fill === 'string') sty.txt_accent = main.fill; sty.txt_align = main.textAlign || 'right'; sty.txt_y = Math.round((main.top || 0) / FH * 100); }
      // الكل أولاً (يعيد تركيب كل الصور بالنمط المشترك)، ثم احفظ تصميم المنشور الحالي يدويًا فوقه (صورة + مستند)
      fcExport(function (data, doc, iss) {
        if (iss && iss.severe && iss.severe.length) { btn.disabled = false; btn.textContent = old; toast(T.layoutErr, 'error'); return; }
        (function step(fr) { return post({ action: 'retxt_all', id: id, txt: JSON.stringify(sty), from: fr }).then(function (j) { if (j && j.ok && j.next != null) { btn.textContent = old + ' ' + Math.min(j.next, j.total) + '/' + j.total; return step(j.next); } return j; }); })(0).then(function () {
          return post({ action: 'savecanvas', id: id, img: data, doc: doc });
        }).then(function (j) { btn.disabled = false; btn.textContent = old; if (!j || !j.ok) return toast(T.err, 'error'); clearDraft(); tClose(); toast(T.itSaved); load(); }).catch(function () { btn.disabled = false; btn.textContent = old; toast(T.offline, 'error'); });
      });
    });
  }
  // ====== لوحة التكلفة (P1.4) - من بيانات ai_usage الحقيقية ======
  var costBtn = $('#cp-cost-btn'), costMod = $('#cp-cost');
  function costClose() { if (costMod) dlgClose(costMod); }
  if (costBtn && costMod) {
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !costMod.classList.contains('hidden')) costClose(); });
    costBtn.addEventListener('click', function () {
      dlgOpen(costMod); var body = $('#cp-cost-body'); if (body) body.textContent = T.calc || 'جارٍ الحساب…';
      post({ action: 'cost' }).then(function (j) {
        if (!j.ok || !j.cost) { if (body) body.textContent = T.err; return; }
        var c = j.cost; if (!c.has_data) { if (body) body.innerHTML = '<p class="text-ink-500">' + esc(T.costNone || 'لا توجد بيانات تكلفة لهذه الحملة بعد.') + '</p>'; return; }
        var usd = function (n) { return n == null ? '-' : '$' + Number(n).toFixed(3); };
        var rows = (c.by || []).map(function (r) { return '<tr class="border-t border-ink-100"><td class="py-1">' + esc(r.task) + '</td><td class="py-1 text-ink-400">' + esc(r.provider) + '</td><td class="py-1 text-center">' + r.n + '</td><td class="py-1 text-end tabular-nums">' + usd(r.cost) + '</td></tr>'; }).join('');
        body.innerHTML =
          '<div class="grid grid-cols-2 gap-2 mb-3">'
          + '<div class="rounded-xl bg-ink-50 p-3"><div class="text-xs text-ink-500">' + esc(T.costTotal || 'الإجمالي') + '</div><div class="text-lg font-bold tabular-nums">' + usd(c.total) + '</div></div>'
          + '<div class="rounded-xl bg-ink-50 p-3"><div class="text-xs text-ink-500">' + esc(T.costPer || 'لكل منشور معتمد') + '</div><div class="text-lg font-bold tabular-nums">' + usd(c.per_approved) + '</div></div>'
          + '<div class="rounded-xl bg-ink-50 p-3"><div class="text-xs text-ink-500">' + esc(T.costText || 'النصوص') + '</div><div class="font-semibold tabular-nums">' + usd(c.text) + '</div></div>'
          + '<div class="rounded-xl bg-ink-50 p-3"><div class="text-xs text-ink-500">' + esc(T.costMedia || 'الصور/الفيديو') + '</div><div class="font-semibold tabular-nums">' + usd(c.media) + '</div></div>'
          + '</div>'
          + '<table class="w-full text-xs"><thead><tr class="text-ink-400"><th class="text-start font-medium">' + esc(T.costTask || 'المهمة') + '</th><th class="text-start font-medium">' + esc(T.costProv || 'المزوّد') + '</th><th>#</th><th class="text-end font-medium">' + esc(T.costCost || 'التكلفة') + '</th></tr></thead><tbody>' + rows + '</tbody></table>';
      }).catch(function () { if (body) body.textContent = T.offline; });
    });
    costMod.addEventListener('click', function (e) { if (e.target === costMod || e.target.closest('[data-cost-x]')) costClose(); });
  }
  paintProg({}); load(); loop();
})();
