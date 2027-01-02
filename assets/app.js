/* توحيد الحروف في كل بحث: الهمزات والتاء المربوطة والألف المقصورة والتشكيل والأرقام */
window.arNorm = function (s) { return String(s || '').toLowerCase().replace(/[\u064b-\u0652\u0640]/g, '').replace(/[أإآٱ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/[٠-٩]/g, function (d) { return d.charCodeAt(0) - 1632; }); };
(function () {
  var T = window.T || {};
  // القائمة الجانبية على الموبايل
  var sb = document.getElementById('sidebar'), bd = document.getElementById('backdrop'), btn = document.getElementById('menuBtn');
  var mq = window.matchMedia ? matchMedia('(max-width:1023px)') : { matches: false };
  function hush() { if (!sb) return; var open = sb.classList.contains('sb-open'); sb.inert = mq.matches && !open; if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false'); document.documentElement.style.overflow = mq.matches && open ? 'hidden' : ''; } // المغلقة على الجوال خارج ترتيب التنقل
  function toggle(open) { if (!sb) return; sb.classList.toggle('sb-open', open); bd.classList.toggle('hidden', !open); hush(); if (!mq.matches) return; if (open) { var a = sb.querySelector('nav a, nav summary'); if (a) a.focus({ preventScroll: true }); } else if (btn) btn.focus({ preventScroll: true }); }
  if (btn) btn.setAttribute('aria-controls', 'sidebar'); hush(); if (mq.addEventListener) mq.addEventListener('change', hush);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !e.defaultPrevented && mq.matches && sb && sb.classList.contains('sb-open')) { e.preventDefault(); toggle(false); } });
  var wq = document.getElementById('ws-q'); if (wq) wq.addEventListener('input', function () { var v = window.arNorm(wq.value.trim()); document.querySelectorAll('[data-wsn]').forEach(function (f) { f.hidden = !!v && window.arNorm(f.dataset.wsn).indexOf(v) < 0; }); });
  if (btn) btn.addEventListener('click', function () { toggle(!sb.classList.contains('sb-open')); });
  if (bd) bd.addEventListener('click', function () { toggle(false); });

  // زر الرجوع على الجوال يغلق القائمة أو البحث أو المساعد بدل مغادرة الصفحة. النوافذ المنبثقة يغلقها المتصفح نفسه
  if (window.CloseWatcher && mq.matches) document.addEventListener('DOMContentLoaded', function () { [[sb, function () { return sb.classList.contains('sb-open'); }, function () { toggle(false); }],
    [document.getElementById('ck'), function (x) { return !x.classList.contains('hidden'); }, function (x) { var i = x.querySelector('input'); (i || x).dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true })); }],
    [document.getElementById('cp'), function (x) { return x.getAttribute('aria-hidden') === 'false'; }, function (x) { var t = x.querySelector('[data-cp-toggle]'); if (t) t.click(); }]].forEach(function (l) {
    if (!l[0]) return; var w = null;
    function sync() { var o = l[1](l[0]); if (o && !w) { w = new CloseWatcher(); w.onclose = function () { w = null; if (l[1](l[0])) l[2](l[0]); }; } else if (!o && w) { var k = w; w = null; k.destroy(); } }
    new MutationObserver(sync).observe(l[0], { attributes: true, attributeFilter: ['class', 'aria-hidden'] }); sync();
  }); });

  // منع الضغط مرتين على أي زرار إرسال (الفورمز اللي بتتبعت من غير ريفرش ليها معاملة خاصة في live.js)
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (f.closest('[data-live-root]')) return;
    var b = ev.submitter || f.querySelector('button:not([type=button])');
    if (!b) return;
    setTimeout(function () { if (ev.defaultPrevented) return; f.querySelectorAll('button[type=submit],button:not([type])').forEach(function (o) { if (o !== b && !o.disabled) { o.disabled = true; o.dataset.busy = '1'; } }); /* زرار تاني في نفس الفورم مايتبعتش وهو شغال */ b.disabled = true; b.dataset.busy = '1'; b.setAttribute('aria-busy', 'true'); b.classList.add('opacity-70', 'cursor-wait'); }, 0);
  });
  window.addEventListener('pageshow', function () { document.querySelectorAll('[data-busy]').forEach(function (b) { b.disabled = false; delete b.dataset.busy; b.removeAttribute('aria-busy'); b.classList.remove('opacity-70', 'cursor-wait'); }); }); // رجعت بزرار Back: الزرار يرجع شغال

  // Enter يبعت، و Shift+Enter سطر جديد
  document.addEventListener('keydown', function (e) {
    var t = e.target;
    if (!t.matches || !t.matches('textarea[data-enter-submit]')) return;
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); if (t.value.trim() || (t.form.querySelector('input[type=file]') || {}).value) t.form.requestSubmit(); }
  });

  // نزّل لآخر المحادثة
  var thread = document.getElementById('thread');
  if (thread) thread.scrollTop = thread.scrollHeight;

  // الرد على تعليق معين
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-reply-to]');
    if (b) {
      var replyTo = document.getElementById('replyTo'), hint = document.getElementById('replyHint');
      if (!replyTo || !hint) return;
      replyTo.value = b.dataset.replyTo;
      hint.classList.remove('hidden');
      hint.querySelector('span').textContent = b.dataset.replyName || T.comment;
      var ta = document.querySelector('#replyForm textarea'); if (ta) ta.focus();
      return;
    }
    if (e.target.closest && e.target.closest('#cancelReply')) {
      document.getElementById('replyTo').value = '';
      document.getElementById('replyHint').classList.add('hidden');
    }
  });

  // صفحة المنشور الجديد
  var content = document.getElementById('content'), count = document.getElementById('charCount');
  if (content && count) {
    var upd = function () { count.textContent = content.value.length; count.parentNode.classList.toggle('text-red-600', content.value.length > 280); };
    content.addEventListener('input', upd); upd();
  }
  var modes = document.querySelectorAll('.mode'), whenBox = document.getElementById('whenBox'), submitBtn = document.getElementById('submitBtn');
  function syncMode() {
    var m = document.querySelector('.mode:checked'); if (!m) return;
    if (whenBox) whenBox.classList.toggle('hidden', m.value !== 'schedule');
    var lbl = { schedule: T.schedule, now: T.now, draft: T.draft, queue: T.queue }[m.value]; if (submitBtn && lbl && !document.getElementById('cp-go-t')) submitBtn.textContent = lbl; // صفحة الإنشاء الجديدة بتغير النص بنفسها
  }
  modes.forEach(function (r) { r.addEventListener('change', syncMode); }); if (modes.length) syncMode();

  var all = document.getElementById('selectAll');
  if (all) {
    // الحدث لازم يطلع لفوق (bubbles): العدّاد والمعاينة والحسابات اللي هتتنشر بتسمع على مستوى الصفحة
    var allTxt = all.textContent, allLbl = function () { var boxes = document.querySelectorAll('.acc'); all.textContent = boxes.length && !Array.prototype.some.call(boxes, function (b) { return !b.checked && !b.disabled; }) ? (all.dataset.none || allTxt) : allTxt; };
    all.addEventListener('click', function () {
      var boxes = Array.prototype.filter.call(document.querySelectorAll('.acc'), function (b) { return !b.disabled; }), on = boxes.some(function (b) { return !b.checked; });
      boxes.forEach(function (b) { if (b.checked !== on) { b.checked = on; b.dispatchEvent(new Event('change', { bubbles: true })); } });
      allLbl();
    });
    document.addEventListener('change', function (e) { if (e.target.classList && e.target.classList.contains('acc')) allLbl(); });
    allLbl();
  }

  var mi = document.getElementById('mediaInput'), mp = document.getElementById('mediaPreview');
  if (mi) mi.addEventListener('change', function () {
    mp.innerHTML = '';
    Array.prototype.forEach.call(mi.files, function (f) {
      var el;
      if (f.type.indexOf('image/') === 0) { el = document.createElement('img'); el.src = URL.createObjectURL(f); el.className = 'w-20 h-20 object-cover rounded-lg'; }
      else { el = document.createElement('div'); el.className = 'w-20 h-20 rounded-lg bg-slate-100 text-xs flex items-center justify-center p-1 text-center break-all'; el.textContent = f.name; }
      mp.appendChild(el);
    });
  });
  // القوائم المنسدلة: بتتفتح "طايرة" فوق الصفحة، عشان ماتتقصش جوه الجداول أو الكروت اللي ليها سكرول
  function placeMenu(d) {
    var m = d.querySelector(':scope > .menu, :scope > form.menu, :scope > div.menu');
    var sum = d.querySelector('summary');
    if (!m || !sum) return;
    // القايمة اللي في آخر السايد بار بتفتح لفوق ومكانها مظبوط أصلاً
    if (m.classList.contains('bottom-full')) return;
    m.style.position = 'fixed';
    m.style.insetInlineStart = 'auto'; m.style.insetInlineEnd = 'auto'; m.style.left = 'auto'; m.style.right = 'auto';
    m.style.marginTop = '0';
    var r = sum.getBoundingClientRect(), mw = m.offsetWidth, mh = m.offsetHeight, vw = innerWidth, vh = innerHeight, gap = 6;
    var rtl = document.documentElement.dir === 'rtl';
    // نحاذي طرف القايمة مع طرف الزرار (حسب اتجاه اللغة) ونتأكد إنها جوه الشاشة
    var left = rtl ? r.left : r.right - mw;
    if (m.classList.contains('end-0')) left = rtl ? r.left : r.right - mw;
    if (m.classList.contains('start-0') || m.classList.contains('right-0')) left = rtl ? r.right - mw : r.left;
    left = Math.max(8, Math.min(left, vw - mw - 8));
    var top = r.bottom + gap;
    if (top + mh > vh - 8 && r.top - gap - mh > 8) top = r.top - gap - mh; // مفيش مكان تحت: نفتح لفوق
    top = Math.max(8, Math.min(top, vh - mh - 8));
    m.style.left = left + 'px'; m.style.top = top + 'px';
    m.style.maxHeight = (vh - 16) + 'px'; m.style.overflowY = 'auto';
  }
  document.addEventListener('toggle', function (e) {
    var d = e.target;
    if (d.tagName === 'DETAILS' && d.hasAttribute('data-dropdown') && d.open) {
      // قايمة واحدة مفتوحة بس في المرة
      document.querySelectorAll('details[data-dropdown][open]').forEach(function (x) { if (x !== d && !x.contains(d)) x.removeAttribute('open'); });
      placeMenu(d);
    }
  }, true);
  // السكرول أو تغيير حجم الشاشة بيقفل القوايم المفتوحة (عشان ماتفضلش طايرة في مكان غلط)
  function closeFloating(e) {
    document.querySelectorAll('details[data-dropdown][open]').forEach(function (d) {
      var m = d.querySelector('.menu');
      if (m && m.style.position === 'fixed' && !(e && e.target instanceof Node && m.contains(e.target))) d.removeAttribute('open');
    });
  }
  window.addEventListener('resize', closeFloating);
  document.addEventListener('scroll', closeFloating, true);

  // Esc يغلق القائمة المنسدلة ويعيد التركيز إلى زرها
  document.addEventListener('keydown', function (e) { if (e.key !== 'Escape' || e.defaultPrevented) return; var d = document.querySelector('details[data-dropdown][open]'); if (!d) return; e.preventDefault(); e.stopPropagation(); d.removeAttribute('open'); var s = d.querySelector('summary'); if (s) s.focus(); }, true);
  // اسم الجرس يتضمن العدد، ويتغير معه
  (function () { var b = document.getElementById('tb-bell'); if (!b) return; var nm = b.getAttribute('title') || b.dataset.tip || '', ar = document.documentElement.lang !== 'en';
    function paint() { var s = b.querySelector('span'), n = s ? s.textContent.trim() : '', v = nm + (n && n !== '0' ? (ar ? '، غير المقروء: ' : ', unread: ') + n : ''); if (b.getAttribute('aria-label') !== v) b.setAttribute('aria-label', v); }
    paint(); new MutationObserver(paint).observe(b, { childList: true, subtree: true, characterData: true }); })();
  // انقطاع الشبكة: شريط ثابت حتى تعود
  (function () { var ar = document.documentElement.lang !== 'en', x = null;
    addEventListener('offline', function () { if (x) x.remove(); x = document.createElement('div'); x.className = 'net-bar'; x.setAttribute('role', 'alert'); x.textContent = ar ? 'لا يوجد اتصال بالإنترنت. ما كتبته باقٍ في الصفحة.' : 'You are offline. What you typed stays on this page.'; document.body.appendChild(x); });
    addEventListener('online', function () { if (!x) return; var y = x; x = null; y.className = 'net-bar ok'; y.textContent = ar ? 'عاد الاتصال.' : 'Back online.'; setTimeout(function () { y.remove(); }, 2500); }); })();

  // قفل القوايم المنسدلة لما تدوس برا
  document.addEventListener('click', function (e) {
    document.querySelectorAll('details[data-dropdown][open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
  });

  // أزرار النسخ
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-copy]');
    if (!b) return;
    if (!/^#[\w-]+$/.test(b.dataset.copy)) return; // قيمة مباشرة لا معرّف: تنسخها الصفحة نفسها
    var el = document.querySelector(b.dataset.copy), v = el ? el.value : ''; if (!el) return;
    var done = function () { var t = b.textContent; b.textContent = T.copied; setTimeout(function () { b.textContent = t; }, 1500); };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(v).then(done);
    else { var ta = document.createElement('textarea'); ta.value = v; document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove(); done(); }
  });

  // النوافذ المنبثقة: أي عنصر فيه data-modal="رابط" بيفتح الصفحة دي جوه نافذة
  var modal = document.getElementById('modal'), frame = document.getElementById('modalFrame'), reloadOnClose = false;
  document.querySelectorAll('[data-modal]').forEach(function (el) {
    el.addEventListener('click', function (e) {
      if (!modal || !modal.showModal) return; // متصفح قديم: يفتح الصفحة عادي
      e.preventDefault();
      var u = el.getAttribute('data-modal');
      frame.src = u + (u.indexOf('?') < 0 ? '?' : '&') + 'embed=1';
      document.getElementById('modalTitle').textContent = el.getAttribute('data-modal-title') || el.textContent.trim();
      reloadOnClose = el.hasAttribute('data-modal-reload');
      modal.showModal();
    });
  });
  if (modal) {
    modal.addEventListener('close', function () { frame.src = 'about:blank'; if (reloadOnClose) location.reload(); });
    modal.addEventListener('click', function (e) { if (e.target === modal) modal.close(); });
    document.querySelectorAll('[data-modal-close]').forEach(function (b) { b.addEventListener('click', function () { modal.close(); }); });
  }
})();

/* مهام الذكاء الاصطناعي: كتابة منشور / اقتراح رد */
function aiToast(msg, kind) { // kind: 'ok' = نجاح، غير كده = خطأ. نظام رسايل واحد للمنصة كلها
  if (window.fxToast) return fxToast(msg, kind === 'ok' ? 'success' : 'error');
  var ok = kind === 'ok', t = document.createElement('div');
  t.className = 'fixed bottom-5 start-1/2 -translate-x-1/2 rtl:translate-x-1/2 z-[70] max-w-md rounded-xl ' + (ok ? 'bg-lime-600' : 'bg-red-600') + ' text-[#fff] text-sm px-4 py-3 shadow-xl';
  t.setAttribute('role', ok ? 'status' : 'alert');
  var prev = document.querySelectorAll('.ai-toast'); [].forEach.call(prev, function (p, i) { p.style.bottom = (20 + 56 * (prev.length - i)) + 'px'; });
  t.classList.add('ai-toast'); t.textContent = msg; document.body.appendChild(t); setTimeout(function () { t.remove(); }, ok ? 3000 : 6000);
}
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-ai-task]'); if (!b || b.disabled) return;
  var task = b.dataset.aiTask, form = b.closest('form');
  var ta = b.dataset.aiTarget ? document.querySelector(b.dataset.aiTarget) : (form && form.querySelector('textarea'));
  if (!ta) return;
  var th = document.getElementById('thread');
  var fd = new FormData(); fd.append('task', task); fd.append('text', ta.value);
  if (task === 'reply' && th) fd.append('context', th.innerText.replace(/\n{3,}/g, '\n\n').slice(-3000));
  var label = b.querySelector('span'), old = label ? label.textContent : '';
  var sp = b.dataset.aiIn && form && form.querySelector('.ai-spark'); if (sp) { sp.disabled = true; sp.classList.add('animate-pulse'); }
  b.disabled = true; b.classList.add('animate-pulse'); if (label) label.textContent = (window.T && T.working) || '...';
  ta.readOnly = true; // اللي هيتكتب وقت الطلب كان بيضيع
  fetch('index.php?p=ai_task', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': (document.querySelector('meta[name=csrf-token]') || {}).content || '' } })
    .then(function (r) { return r.json(); })
    .then(function (d) {
      if (d.error) { aiToast(d.error); return; }
      var prev = ta.value; ta.value = d.text; ta.dispatchEvent(new Event('input', { bubbles: true })); ta.focus();
      if (prev.trim() && window.fxToast) { var tt = fxToast(document.documentElement.lang === 'en' ? 'Suggestion inserted. Your text was replaced.' : 'أُدرج الاقتراح مكان نصك.', 'success'); var ub = document.createElement('button'); ub.type = 'button'; ub.className = 'ms-2 underline font-bold'; ub.textContent = document.documentElement.lang === 'en' ? 'Undo' : 'تراجع'; var ins = ta.value; ub.onclick = function () { var go = function () { ta.value = prev; ta.dispatchEvent(new Event('input', { bubbles: true })); ta.focus(); }; ub.remove(); if (ta.value === ins) go(); else if (window.fxOk) fxOk(document.documentElement.lang === 'en' ? 'You edited the text after inserting it. Replace your edits with the original text?' : 'عدّلت النص بعد الإدراج. هل تريد استبدال تعديلك بالنص الأصلي؟', go, { danger: false }); }; if (tt && tt.appendChild) tt.appendChild(ub); }
      ta.classList.add('ring-4', 'ring-brand-500/20'); setTimeout(function () { ta.classList.remove('ring-4', 'ring-brand-500/20'); }, 1200);
    })
    .catch(function () { var m = (window.T && T.liveFailed) || 'Error'; aiToast(m); })
    .finally(function () { ta.readOnly = false; if (sp) { sp.disabled = false; sp.classList.remove('animate-pulse'); } b.disabled = false; b.classList.remove('animate-pulse'); if (label) label.textContent = old; });
});

/* زرار ✨ على أي خانة فيها data-ai="preset1,preset2" */
(function () {
  var P = window.AI_PRESETS; if (!P) return;
  var csrf = function () { return (document.querySelector('meta[name=csrf-token]') || {}).content || ''; };
  var menu = null;
  function closeMenu() { if (menu) { menu.remove(); menu = null; } }
  document.addEventListener('click', function (e) { if (menu && !menu.contains(e.target) && !e.target.closest('.ai-spark')) closeMenu(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeMenu(); });

  function ctxOf(ta) {
    var el = ta.closest('[data-ai-context]') || document.getElementById('thread') || (ta.form && ta.form.parentElement) || ta.form;
    if (!el) return '';
    // محادثة: كل رسالة بنصها بس (من العنصر الحي) ومعاها مين قالها
    var rows = el.querySelectorAll('[data-who]');
    if (rows.length) {
      var out = [];
      rows.forEach(function (r) { var ps = r.querySelectorAll('.px-4 > p, .px-4 > em'), tx = [].map.call(ps, function (x) { return x.innerText.trim(); }).filter(Boolean).join('\n');
        var ex = []; if (r.querySelector('.px-4 img')) ex.push('[image]'); r.querySelectorAll('.px-4 > a').forEach(function (a) { ex.push('[' + a.innerText.trim() + ']'); }); tx = [tx].concat(ex).filter(Boolean).join(' '); if (tx) out.push((r.dataset.who === 'agent' ? 'Agent: ' : 'Customer: ') + tx); });
      return out.join('\n').slice(-5000);
    }
    // باقي الصفحات: النص الظاهر، من غير نتايج ذكاء قديمة ولا أزرار ولا قوايم
    var hid = [].slice.call(el.querySelectorAll('.ai-result, button, select, [data-ai-skip]')).filter(function (x) { return x.style.display !== 'none'; });
    var foc = document.activeElement;
    hid.forEach(function (x) { x.dataset.aiPrev = x.style.display; x.style.display = 'none'; });
    var txt; try { txt = el.innerText; } finally { hid.forEach(function (x) { x.style.display = x.dataset.aiPrev; delete x.dataset.aiPrev; }); if (foc && foc.focus) foc.focus({ preventScroll: true }); }
    return txt.replace(/\n{3,}/g, '\n\n').slice(-5000);
  }
  function panel(ta, html) {
    var old = ta.parentNode.parentNode.querySelector('.ai-result'); if (old) old.remove();
    var d = document.createElement('div');
    d.className = 'ai-result mt-2 rounded-2xl border border-brand-200 bg-brand-50/60 p-3 text-sm text-ink-800';
    d.innerHTML = html; ta.parentNode.after(d); return d;
  }
  window.aiRun = function (ta, key, btn) { return run(ta, key, btn); }; window.aiItems = P.items;
  function run(ta, key, btn) {
    var p = P.items[key]; closeMenu();
    if (ta.dataset.aiBusy) return; ta.dataset.aiBusy = '1'; // تشغيلتين على نفس الخانة بيخلطوا النصين
    var fd = new FormData(); fd.append('task', 'preset'); fd.append('preset', key); fd.append('text', ta.value); fd.append('context', ctxOf(ta)); fd.append('stream', '1');
    btn.disabled = true; btn.classList.add('animate-pulse');
    var mode = (P.modes || {})[key] || 'replace', orig = ta.value, acc = '', live = null; if (mode !== 'show') ta.readOnly = true; // اللي يتكتب أثناء البث كان بيضيع
    // الرد كلمة كلمة: للاستبدال/الإضافة بيتكتب جوه الخانة، وللعرض بيتكتب في صندوق تحت
    function onDelta(d) {
      acc += d;
      if (mode === 'show') {
        if (!live) { live = panel(ta, '<div class="flex items-center justify-between gap-2 mb-2"><b class="text-brand-700 text-xs"></b></div><div class="ai-body whitespace-pre-wrap leading-relaxed"></div>'); live.querySelector('b').textContent = p; }
        live.querySelector('.ai-body').textContent = acc;
      } else {
        ta.value = mode === 'append' ? (orig.replace(/\s+$/, '') + (orig ? '\n\n' : '') + acc) : acc;
        ta.scrollTop = ta.scrollHeight;
      }
    }
    // الاستضافة أحيانًا بتخزّن أو بتقطع البث: لو البث مارجّعش نتيجة، نعيد الطلب مرة من غير بث
    function plain() { var f2 = new FormData(); fd.forEach(function (v, k) { if (k !== 'stream') f2.append(k, v); }); f2.append('again', '1'); acc = ''; if (live) { live.remove(); live = null; } if (mode !== 'show') ta.value = orig;
      return fetch('index.php?p=ai_task', { method: 'POST', body: f2, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) { return r.text(); }).then(function (t) { try { return JSON.parse(t); } catch (e) { return { error: ((window.T && T.liveFailed) || 'Error') + ' (' + (t.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160) || 'HTTP') + ')' }; } }); }
    fetch('index.php?p=ai_task', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) {
      var ct = r.headers.get('content-type') || '';
      if (ct.indexOf('text/event-stream') < 0 || !r.body || !window.TextDecoder) return r.text().then(function (t) { try { return JSON.parse(t); } catch (e) { return plain(); } });
      var reader = r.body.getReader(), dec = new TextDecoder(), buf = '', fin = null;
      function pump() {
        return reader.read().then(function (x) {
          if (x.done) { if (fin) return fin; if (acc.trim()) return { error: (window.T && T.aiCut) || 'انقطع الاتصال أثناء الكتابة. لم نغيّر نصك، حاول مرة أخرى.' }; return plain(); } // نص ناقص مش نتيجة
          buf += dec.decode(x.value, { stream: true }); var parts = buf.split('\n\n'); buf = parts.pop();
          parts.forEach(function (ev) { ev.split('\n').forEach(function (l) { if (l.indexOf('data:') !== 0) return; try { var o = JSON.parse(l.slice(5)); } catch (e) { return; } if (o.d != null) onDelta(o.d); else fin = o; }); });
          return pump();
        });
      }
      return pump();
    }).catch(function () { return acc ? { error: (window.T && T.aiCut) || 'انقطع الاتصال أثناء الكتابة. لم نغيّر نصك، حاول مرة أخرى.' } : plain(); }).then(function (d) { delete ta.dataset.aiBusy; ta.readOnly = false; // لو وصل جزء: الطلب اتحسب، مانعيدوش
      if (d.error && mode !== 'show') ta.value = orig;
      if (live) live.remove();
      if (d.error) { window.aiToast ? aiToast(d.error) : alert(d.error); return; }
      var cost = d.cost != null ? ' · $' + (+d.cost).toFixed(5).replace(/0+$/, '').replace(/\.$/, '') : '';
      if (d.mode === 'show') {
        var box = panel(ta, '<div class="flex items-center justify-between gap-2 mb-2"><b class="text-brand-700 text-xs"></b><button type="button" class="ai-x text-ink-400 hover:text-ink-900">✕</button></div><div class="ai-body whitespace-pre-wrap leading-relaxed"></div><div class="flex flex-wrap gap-2 mt-3"><button type="button" class="ai-use btn-ghost !py-1 !px-2.5 !text-xs"></button><button type="button" class="ai-copy btn-ghost !py-1 !px-2.5 !text-xs"></button><span class="ms-auto text-[10px] text-ink-400 self-center" dir="ltr"></span></div>');
        box.querySelector('b').textContent = p;
        box.querySelector('.ai-body').textContent = d.text;
        box.querySelector('.ai-use').textContent = P.use; box.querySelector('.ai-copy').textContent = P.copy;
        box.querySelector('span[dir]').textContent = (d.model || '') + cost;
        box.querySelector('.ai-x').onclick = function () { box.remove(); };
        box.querySelector('.ai-copy').onclick = function () { navigator.clipboard && navigator.clipboard.writeText(d.text); this.textContent = '✓'; };
        box.querySelector('.ai-use').onclick = function () { var sel = (window.getSelection() + '').trim(); ta.value = sel && d.text.indexOf(sel) > -1 ? sel : d.text; ta.dispatchEvent(new Event('input', { bubbles: true })); ta.focus(); };
        if (!ta.value && !/review|score/.test(key)) {} // النتيجة بتتعرض بس، المستخدم يختار
      } else {
        ta.value = d.mode === 'append' ? (orig.replace(/\s+$/, '') + (orig ? '\n\n' : '') + d.text) : d.text;
        ta.dispatchEvent(new Event('input', { bubbles: true })); ta.focus();
        ta.classList.add('ring-4', 'ring-brand-500/20'); setTimeout(function () { ta.classList.remove('ring-4', 'ring-brand-500/20'); }, 1200);
      }
    }).catch(function () { var m = (window.T && T.liveFailed) || 'Error'; window.aiToast ? aiToast(m) : alert(m); })
      .finally(function () { delete ta.dataset.aiBusy; ta.readOnly = false; btn.disabled = false; btn.classList.remove('animate-pulse'); });
  }
  function openMenu(ta, btn) {
    closeMenu();
    var keys = ta.dataset.ai.split(',').map(function (k) { return k.trim(); }).filter(function (k) { return P.items[k]; });
    if (!keys.length) { var nm = (window.T && T.liveFailed) || 'Error'; return window.aiToast ? aiToast(nm) : alert(nm); } // مفيش أدوات متاحة
    menu = document.createElement('div');
    menu.className = 'fixed z-[60] w-60 max-h-80 overflow-y-auto rounded-2xl border border-ink-200 bg-white p-1.5 shadow-2xl shadow-ink-900/15';
    keys.forEach(function (k) {
      var it = document.createElement('button'); it.type = 'button';
      it.className = 'flex w-full items-center gap-2 rounded-xl px-3 py-2 text-sm text-ink-700 hover:bg-brand-50 hover:text-brand-700 text-start';
      it.textContent = P.items[k]; it.onclick = function () { run(ta, k, btn); }; menu.appendChild(it);
    });
    // «اقتراح رد» أول أمر في القائمة
    var sg = ta.form && ta.form.querySelector('[data-ai-task][data-ai-in]');
    if (sg) { var i0 = document.createElement('button'); i0.type = 'button'; i0.className = 'flex w-full items-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold text-brand-700 hover:bg-brand-50 text-start'; i0.textContent = sg.title; i0.onclick = function () { closeMenu(); sg.click(); }; menu.insertBefore(i0, menu.querySelector('button')); }
    if (window.fxTop) fxTop(menu, btn); else document.body.appendChild(menu);
    var r = btn.getBoundingClientRect(), mw = 240, mh = menu.offsetHeight;
    var left = Math.min(Math.max(8, (document.dir === 'rtl' ? r.left : r.right - mw)), innerWidth - mw - 8);
    var top = r.bottom + 6 + mh > innerHeight ? Math.max(8, r.top - mh - 6) : r.bottom + 6;
    menu.style.left = left + 'px'; menu.style.top = top + 'px';
  }
  function init(root) {
    (root.querySelectorAll ? root : document).querySelectorAll('textarea[data-ai]:not([data-ai-ready]),input[data-ai]:not([data-ai-ready])').forEach(function (ta) {
      ta.dataset.aiReady = '1';
      var w = document.createElement('div'); w.className = 'relative' + (ta.classList.contains('flex-1') ? ' flex-1 min-w-0' : '');
      ta.parentNode.insertBefore(w, ta); w.appendChild(ta);
      if (ta.classList.contains('flex-1')) ta.classList.add('w-full');
      ta.classList.add('pe-10');
      var b = document.createElement('button'); b.type = 'button'; b.title = P.title;
      var inp = ta.tagName === 'INPUT'; if (inp && !ta.classList.contains('!mt-0')) { w.classList.add('mt-1.5'); ta.classList.add('!mt-0'); } // خانة سطر واحد: الزرار في النص رأسيًا
      b.className = 'ai-spark absolute end-1.5 ' + (inp ? 'top-1/2 -translate-y-1/2 w-6 h-6 ' : 'top-2 ' + (ta.classList.contains('!mt-0') ? '' : 'mt-1.5 ') + 'w-7 h-7 ') + 'rounded-lg flex items-center justify-center text-brand-600 bg-brand-50 hover:bg-brand-100 border border-brand-200 transition disabled:opacity-60';
      b.innerHTML = '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 3l1.9 4.6L18.5 9l-4.6 1.9L12 15.5l-1.9-4.6L5.5 9l4.6-1.4zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg>';
      b.onclick = function (e) { e.preventDefault(); menu ? closeMenu() : openMenu(ta, b); };
      w.appendChild(b); var sg = ta.form && ta.form.querySelector('[data-ai-task]'); if (sg) { sg.dataset.aiIn = '1'; sg.classList.add('!hidden'); }
    });
  }
  init(document);
  new MutationObserver(function (ms) { ms.forEach(function (m) { m.addedNodes.forEach(function (n) { if (n.nodeType === 1 && n.isConnected) init(n.matches && n.matches('textarea,input') ? n.parentNode : n); }); }); }).observe(document.body, { childList: true, subtree: true });
})();


/* زرار الوضع: تبديل فوري من غير تحميل الصفحة، والحفظ في الخلفية */
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-theme-toggle]');
  if (b) {
    var html = document.documentElement, dark = !html.classList.contains('dark');
    html.classList.add('theme-anim');
    html.classList.toggle('dark', dark);
    var meta = document.querySelector('meta[name=color-scheme]'); if (meta) meta.content = dark ? 'dark' : 'light';
    document.querySelectorAll('[data-theme-toggle]').forEach(function (x) { x.setAttribute('aria-checked', dark ? 'true' : 'false'); });
    clearTimeout(window.__ttT); window.__ttT = setTimeout(function () { html.classList.remove('theme-anim'); }, 450);
    fetch(b.dataset[dark ? 'urlDark' : 'urlLight'], { credentials: 'same-origin', redirect: 'manual' }).catch(function () {});
    return;
  }
  // اللغة: المؤشر يتحرك الأول، وبعدين الصفحة تتحمل باللغة الجديدة
  // الضغط في أي مكان من الزر ينقل إلى اللغة الأخرى
  var seg = e.target.closest('.lang-seg'), pill = seg && seg.querySelector('.lang-pill'), a = pill && seg.querySelector('[data-lang]:not([data-lang="' + pill.dataset.on + '"])');
  if (a && !e.metaKey && !e.ctrlKey) {
    e.preventDefault();
    pill.dataset.on = a.dataset.lang;
    seg.querySelectorAll('[data-lang]').forEach(function (x) { x.classList.toggle('text-ink-500', x !== a); x.classList.toggle('text-[#fff]', x === a); });
    document.body.style.transition = 'opacity .2s'; setTimeout(function () { document.body.style.opacity = '.55'; }, 120);
    setTimeout(function () { location.href = a.href; }, 260);
    // بقي في الصفحة لأن فيها نصًا لم يُحفظ: يعود لونها والمؤشر كما كانا
    var gone = false; addEventListener('pagehide', function () { gone = true; }, { once: true });
    var back = function () { document.body.style.opacity = ''; var l = document.documentElement.lang; pill.dataset.on = l; seg.querySelectorAll('[data-lang]').forEach(function (x) { x.classList.toggle('text-ink-500', x.dataset.lang !== l); x.classList.toggle('text-[#fff]', x.dataset.lang === l); }); };
    addEventListener('pageshow', function (ev) { if (ev.persisted) back(); }, { once: true });
    var asked = function (ev) { setTimeout(function () { if (ev.defaultPrevented && !gone) back(); }, 600); }; addEventListener('beforeunload', asked); setTimeout(function () { removeEventListener('beforeunload', asked); }, 1000);
  }
});

/* مبدّل الصفحات (popover بدل التابات): بيتحط تحت العنوان، وأرقام 1-9 للتنقل، و[ ] للي قبلها واللي بعدها */
(function () {
  var pop = document.getElementById('pg-sw'), btn = document.getElementById('pg-sw-btn');
  function place() { if (!pop || !btn) return; var r = btn.getBoundingClientRect(), w = pop.offsetWidth, rtl = document.documentElement.dir === 'rtl';
    var x = rtl ? Math.max(8, r.right - w) : Math.min(window.innerWidth - w - 8, r.left); pop.style.position = 'fixed'; pop.style.right = 'auto'; pop.style.bottom = 'auto'; pop.style.top = (r.bottom + 6) + 'px'; pop.style.left = Math.max(8, x) + 'px'; }
  // أي popover بيفتحه زرار popovertarget: بيتحط تحت الزرار (حسب اتجاه اللغة).
  // مستمع واحد على الصفحة كلها، عشان يشتغل كمان مع المحتوى اللي بيتبدل في الخلفية (live)
  document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('[popovertarget]'), pp = b && document.getElementById(b.getAttribute('popovertarget')); if (pp) pp.__inv = b; }, true);
  document.addEventListener('toggle', function (e) {
    var pp = e.target; if (!pp || !pp.hasAttribute || !pp.hasAttribute('popover') || pp.id === 'pg-sw' || pp.hasAttribute('data-pop-center') || e.newState !== 'open') return;
    var inv = e.source || pp.__inv; if (!inv || !inv.isConnected || inv.getAttribute('popovertarget') !== pp.id) inv = document.querySelector('[popovertarget="' + pp.id + '"]'); if (!inv) return; // الزر الذي ضُغط، لا أول زر في الصفحة
    var r = inv.getBoundingClientRect(), w = pp.offsetWidth, h = pp.offsetHeight, rtl = document.documentElement.dir === 'rtl';
    var x = rtl ? r.right - w : r.left; if (rtl && x < 8) x = r.left; else if (!rtl && x + w > window.innerWidth - 8) x = r.right - w; x = Math.max(8, Math.min(window.innerWidth - w - 8, x));
    var y = r.bottom + 6; if (y + h > window.innerHeight - 8 && r.top - h - 6 > 8) y = r.top - h - 6; // مفيش مكان تحت: يفتح لفوق
    if (y + h > window.innerHeight - 8) { y = Math.max(8, window.innerHeight - h - 8); pp.style.maxHeight = (window.innerHeight - 16) + 'px'; pp.style.overflowY = 'auto'; }
    pp.style.position = 'fixed'; pp.style.right = 'auto'; pp.style.bottom = 'auto'; pp.style.left = x + 'px'; pp.style.top = y + 'px';
  }, true);
  // Shift + رقم: أقسام الصفحة (زي أقسام التحليلات)
  document.addEventListener('keydown', function (e) {
    if (!e.shiftKey || e.ctrlKey || e.metaKey || e.altKey || /INPUT|TEXTAREA|SELECT/.test((document.activeElement || {}).tagName || '')) return;
    var m = /^Digit([1-9])$/.exec(e.code || ''); if (!m) return; var a = document.querySelector('[data-sec-k="' + m[1] + '"]'); if (a) { e.preventDefault(); location.href = a.href; }
  });
  if (pop && btn) {
    if (!pop.showPopover) { // متصفح قديم: نشغّله بإيدنا
      pop.style.display = 'none'; btn.addEventListener('click', function (e) { e.stopPropagation(); var o = pop.style.display !== 'none'; pop.style.display = o ? 'none' : 'block'; if (!o) place(); });
      document.addEventListener('click', function (e) { if (!pop.contains(e.target)) pop.style.display = 'none'; });
    } else pop.addEventListener('toggle', function (e) { if (e.newState === 'open') place(); });
    window.addEventListener('resize', function () { place(); });
  }
  var open = function () { return pop && (pop.matches && pop.matches(':popover-open') || pop.style.display === 'block'); };
  document.addEventListener('keydown', function (e) {
    var tg = (document.activeElement || {}).tagName || ''; if (/INPUT|TEXTAREA|SELECT/.test(tg) || (document.activeElement && document.activeElement.isContentEditable) || e.ctrlKey || e.metaKey || e.altKey) return;
    if (open() && /^[1-9]$/.test(e.key)) { var a = pop.querySelector('[data-sw-k="' + e.key + '"]'); if (a) { e.preventDefault(); e.stopImmediatePropagation(); location.href = a.href; } return; }
    if ((e.key === '[' || e.key === ']') && btn && !document.getElementById('an-bar')) { var ar = [].slice.call(pop ? pop.querySelectorAll('[data-sw-k]') : []), at = ar.findIndex(function (x) { return x.hasAttribute('aria-current'); }), t = at < 0 ? null : ar[at + (e.key === '[' ? -1 : 1)]; if (t) { e.preventDefault(); location.href = t.href; } }
  }, true);
})();

/* مجموعات القايمة الجانبية: المفتوحة بتتفتكر، والمجموعة الحالية مفتوحة دايمًا */
(function () {
  var K = 'nav-open', open = {}; try { open = JSON.parse(localStorage.getItem(K) || '{}'); } catch (e) {}
  Array.prototype.forEach.call(document.querySelectorAll('details.nav-grp'), function (d) {
    var k = d.dataset.ng; if (open[k]) d.open = true;
    d.addEventListener('toggle', function () { open[k] = d.open ? 1 : 0; try { localStorage.setItem(K, JSON.stringify(open)); } catch (e) {} });
  });
})();

/* #90 تطبيق الموبايل: تسجيل الـ service worker (على HTTPS أو localhost بس) */
if ('serviceWorker' in navigator && (location.protocol === 'https:' || /^(localhost|127\.)/.test(location.hostname))) {
  window.addEventListener('load', function () { // تسجيل مرة كل ست ساعات لا مع كل صفحة (التسجيل يطلب الملف من الخادم كل مرة)، والمتصفح يفحص التحديث وحده أيضًا
    var k = 'sw_at', t = 0; try { t = +localStorage.getItem(k) || 0; } catch (e) {} if (navigator.serviceWorker.controller && Date.now() - t < 216e5) return;
    navigator.serviceWorker.register('sw.js').then(function () { try { localStorage.setItem(k, Date.now()); } catch (e) {} }).catch(function () {}); });
}

// تصغير الصور الكبيرة في أي حقل رفع في المنصة قبل ما الصفحة تقراها (أقصى ضلع 2560px، جودة 0.86)
(function () {
  if (!window.DataTransfer || !window.Promise) return;
  function shrink(f, keepPng) {
    return new Promise(function (done) {
      if (!/^image\/(jpeg|png|webp|bmp)$/i.test(f.type) || f.size < 1.5 * 1048576) return done(f);
      var u = URL.createObjectURL(f), im = new Image();
      im.onerror = function () { URL.revokeObjectURL(u); done(f); };
      im.onload = function () {
        URL.revokeObjectURL(u); var k = Math.min(1, 2560 / Math.max(im.naturalWidth, im.naturalHeight)), c = document.createElement('canvas');
        c.width = Math.round(im.naturalWidth * k); c.height = Math.round(im.naturalHeight * k); c.getContext('2d').drawImage(im, 0, 0, c.width, c.height);
        // نحافظ على نوع الملف عشان الصفحات اللي بتقبل أنواع معينة؛ PNG كبير بنحوّله WebP لو مسموح
        var type = /png|bmp/i.test(f.type) ? (keepPng ? 'image/png' : 'image/webp') : f.type;
        if (type === 'image/webp' && c.toDataURL('image/webp').indexOf('data:image/webp') !== 0) type = 'image/jpeg';
        c.toBlob(function (b) {
          if (!b || b.size >= f.size) return done(f);
          var ext = { 'image/webp': 'webp', 'image/jpeg': 'jpg', 'image/png': 'png' }[type] || 'jpg';
          done(new File([b], f.name.replace(/\.[^.]+$/, '') + '.' + ext, { type: type, lastModified: Date.now() }));
        }, type, 0.86);
      };
      im.src = u;
    });
  }
  window.uiShrinkImage = shrink;
  window.addEventListener('change', function (e) {
    var el = e.target;
    if (!el || el.tagName !== 'INPUT' || el.type !== 'file' || el.__shrunk || !el.files || !el.files.length || el.hasAttribute('data-no-shrink')) return;
    var fs = [].slice.call(el.files); if (!fs.some(function (f) { return /^image\/(jpeg|png|webp|bmp)$/i.test(f.type) && f.size >= 1.5 * 1048576; })) return;
    // لو الحقل بيقبل أنواع محددة مش فيها webp، نخلي PNG زي ما هو
    var accept = (el.getAttribute('accept') || '').toLowerCase(), webpOk = !accept || /image\/\*|webp/.test(accept);
    e.stopImmediatePropagation(); el.disabled = false;
    Promise.all(fs.map(function (f) { return shrink(f, !webpOk); })).then(function (out) {
      try { var dt = new DataTransfer(); out.forEach(function (f) { dt.items.add(f); }); el.files = dt.files; } catch (x) {}
      el.__shrunk = true; el.dispatchEvent(new Event('change', { bubbles: true })); el.__shrunk = false;
    });
  }, true);
})();

/* أي نافذة منبثقة في المنصة: الضغط برا النافذة (على الخلفية) بيقفلها */
(function () {
  if (window.__dlgOutside) return; window.__dlgOutside = 1;
  var downOut = null;
  var outside = function (d, e) { if (!d || d.tagName !== 'DIALOG' || !d.open) return false; var r = d.getBoundingClientRect(); return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom; };
  // لازم الضغطة تبدأ وتخلص برا (عشان سحب تحديد نص من جوه لبرا مايقفلش النافذة)
  document.addEventListener('pointerdown', function (e) { downOut = outside(e.target, e) ? e.target : null; }, true);
  document.addEventListener('click', function (e) {
    var d = e.target; if (!downOut || d !== downOut || !outside(d, e) || d.dataset.noOutside === '1') { downOut = null; return; }
    downOut = null;
    var x = d.querySelector('[data-pst-x], [data-close], [data-x], .ai-x, button[aria-label="✕"], button[aria-label="×"]');
    if (x && d.dataset.outsideClick !== 'close') x.click(); else d.close();
  });
})();

/* بعد إرسال منشور للموافقة: نمسح مسودة الإنشاء المحلية عشان مايتبعتش مرتين */
(function () { var m = /[?&]cpd=(\d+_\d+)/.exec(location.search); if (!m) return; try { localStorage.removeItem('cp_draft_' + m[1]); } catch (e) {} try { var r = indexedDB.open('cp_drafts'); r.onsuccess = function () { try { var db = r.result, tx = db.transaction(db.objectStoreNames[0], 'readwrite'); tx.objectStore(db.objectStoreNames[0]).delete('cp_draft_' + m[1]); } catch (e) {} }; } catch (e) {} })();

/* روابط «انشره / كرّره» بالنص الطويل: النص بيتنقل عبر sessionStorage بدل الرابط (الروابط الطويلة بترجع 414) */
document.addEventListener('click', function (e) { var a = e.target.closest && e.target.closest('a[href*="dup_text="]'); if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.button || (a.target && a.target !== '_self')) return;
  try { var u = new URL(a.href, location.href), t = u.searchParams.get('dup_text') || ''; if (!t.length) return; sessionStorage.setItem('cp_handoff', t); u.searchParams.delete('dup_text'); u.searchParams.set('handoff', '1'); e.preventDefault(); location.href = u.toString(); } catch (x) {} }, true);

/* الخروج من الحساب يمسح مسودات عروض الأسعار من هذا الجهاز: فيها اسم العميل وأسعاره */
document.addEventListener('submit', function (e) { var f = e.target, a = f && f.getAttribute ? f.getAttribute('action') || '' : ''; if (!/(p=|\/)(logout|impersonate_stop)(\b|$)/.test(a)) return;
  try { Object.keys(sessionStorage).forEach(function (k) { if (k.indexOf('mailf_') === 0) sessionStorage.removeItem(k); }); } catch (x) {} if (!/logout/.test(a)) return;
  try { Object.keys(localStorage).forEach(function (k) { if (k.indexOf('crmdoc-') === 0) localStorage.removeItem(k); }); } catch (x) {} }, true);
