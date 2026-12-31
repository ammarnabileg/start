/* حفظ الفورمز من غير تحميل الصفحة (لكل فورمز POST العادية في المنصة):
   - بيبعت الفورم في الخلفية ويتابع التحويل (redirect) زي المتصفح بالظبط
   - لو رجع لنفس الصفحة: رسالة النجاح/الخطأ كتنبيه، ويتحدث الجزء اللي فيه الفورم بس (+ أي قسم ليه نفس الـ id)
   - لو الخطأ: اللي انت كاتبه بيفضل زي ما هو
   - لو التحويل لصفحة تانية: بينقلك عادي
   استثناء: data-no-ajax، أو فورم جوه [data-live-root] (ليه نظامه)، أو صفحات الدخول والخروج والتبديل */
/* الاسم الأول الذي نخاطب به العميل. القواعد نفسها في app/modules/first_name.php: عدّلهما معًا */
window.fxFirst = function (name) {
  var n = String(name || '').replace(/[\u200E\u200F\u061C\u0640]+/g, '').replace(/\s+/g, ' ').trim().replace(/^((?:أ\.?د|م|د|أ|ا|dr|eng|mr|mrs|ms|prof)\.)(?=\S)/i, '$1 '), w = n.split(' ').filter(Boolean);
  var title = /^(?:(?:أ\.د|ا\.د|م|د|أ|ا)[.\/]?|دكتور|دكتورة|الدكتور|الدكتورة|مهندس|مهندسة|المهندس|المهندسة|أستاذ|أستاذة|الأستاذ|الأستاذة|استاذ|الاستاذ|الشيخ|السيدة|(?:dr|eng|mr|mrs|ms|prof)\.?)$/i;
  var two = /^(?:عبد|أبو|ابو|أبا|أم|ام|بن|ابن|بنت|آل|السيد|abd|abdul|abdel|abdal|abu|umm|um|bin|ibn)$/i;
  while (w.length && title.test(w[0])) w.shift();
  if (!w.length) return '';
  if (two.test(w[0]) && w[1]) return w[0] + ' ' + w[1] + (two.test(w[1]) && w[2] ? ' ' + w[2] : '');
  return w[0].replace(/[،,.]+$/, '');
};
(function () {
  var SKIP = /[?&]p=(login|logout|register|invite|switch|impersonate_stop|pref|workspaces|account)(&|$)/;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  var stack = null, stIv = null;
  // فوق أي نافذة مفتوحة: داخل آخر نافذة حتى تبقى أزرار الرسالة قابلة للضغط، ثم تعود إلى الصفحة بعد إغلاقها
  function place() {
    if (!stack) return; if (!stack.children.length) { clearInterval(stIv); stIv = null; if (stack.hidePopover && stack.matches(':popover-open')) stack.hidePopover(); return; }
    var m = null; try { var l = document.querySelectorAll('dialog:modal'); m = l[l.length - 1] || null; } catch (e) {}
    var h = m || document.body; if (stack.parentNode !== h) h.appendChild(stack);
    if (stack.showPopover && !stack.matches(':popover-open')) try { stack.showPopover(); } catch (e) {}
    if (!stIv) stIv = setInterval(place, 300);
  }
  function toast(msg, type) {
    msg = msg && String(msg).replace(/\s*[✓✔✅]\s*$/, ''); if (!msg) return; // للرسالة أيقونتها
    if (!stack) { stack = document.createElement('div'); stack.className = 'fixed bottom-4 inset-x-0 z-[110] flex flex-col items-center gap-2 pointer-events-none px-4 fx-stack'; if ('popover' in stack) stack.popover = 'manual'; document.body.appendChild(stack); }
    // الرسالة نفسها لا تتكرر: نهزّ الموجودة ونمدّد وقتها بدل تكديس نسخ
    var same = [].filter.call(stack.children, function (x) { return x._m === msg && !x._out && x.isConnected; })[0];
    if (same && same._own) { clearTimeout(same._tm); same._tm = setTimeout(same._hide, 6000); if (same.animate && !matchMedia('(prefers-reduced-motion: reduce)').matches) same.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.03)' }, { transform: 'scale(1)' }], 220); return same; }
    var ok = type !== 'error', t = document.createElement('div');
    t.className = 'pointer-events-auto flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm shadow-xl fx-in ' + (ok ? 'bg-ink-900 text-ink-50' : 'bg-red-600 text-[#fff]');
    t.setAttribute('role', ok ? 'status' : 'alert');
    t.innerHTML = (window.uic ? uic(type === 'info' ? 'bell' : ok ? 'check' : 'alert', 'w-4 h-4') : '') + '<span>' + esc(msg) + '</span>';
    t._m = msg; t._own = !ok; // الأخطاء فقط: رسالة النجاح قد يُضاف إليها زر «تراجع» خاص بها
    t._hide = function () { t._out = true; t.style.transition = 'opacity .3s, transform .3s'; t.style.opacity = '0'; t.style.transform = 'translateY(6px)'; setTimeout(function () { t.remove(); }, 320); };
    stack.appendChild(t); if (stack.hidePopover && stack.matches(':popover-open')) stack.hidePopover(); place(); t._tm = setTimeout(t._hide, ok ? 5000 : 6000);
    ['mouseenter', 'focusin'].forEach(function (v) { t.addEventListener(v, function () { clearTimeout(t._tm); }); }); ['mouseleave', 'focusout'].forEach(function (v) { t.addEventListener(v, function () { clearTimeout(t._tm); if (!t._out) t._tm = setTimeout(t._hide, 3000); }); }); // لا تختفي والمؤشر أو التركيز عليها
    var errs = [].filter.call(stack.children, function (x) { return !x._out; }); if (errs.length > 3) errs[0]._hide();
    return t;
  }
  window.fxToast = toast;
  var AR = (document.documentElement.lang || 'ar').indexOf('ar') === 0;
  /* رسائل التحقق من الحقول بلغة الموقع بدل لغة المتصفح */
  document.addEventListener('invalid', function (e) { var el = e.target, v = el.validity; if (!v || (v.customError && !el.dataset.fxV)) return; var m = '';
    if (v.valueMissing) m = el.type === 'checkbox' || el.type === 'radio' ? (AR ? 'يرجى اختيار هذا الخيار.' : 'Please select this option.') : el.tagName === 'SELECT' ? (AR ? 'يرجى اختيار عنصر من القائمة.' : 'Please select an item in the list.') : (AR ? 'يرجى ملء هذه الخانة.' : 'Please fill in this field.');
    else if (v.typeMismatch) m = el.type === 'email' ? (AR ? 'أدخل بريدًا إلكترونيًا صحيحًا، مثل name@company.com.' : 'Enter a valid email address, like name@company.com.') : el.type === 'url' ? (AR ? 'أدخل رابطًا صحيحًا يبدأ بـ https://' : 'Enter a valid link starting with https://') : (AR ? 'القيمة غير صحيحة.' : 'Invalid value.');
    else if (v.tooShort) m = AR ? 'النص أقصر من المطلوب (' + el.minLength + ' أحرف على الأقل).' : 'Use at least ' + el.minLength + ' characters.';
    else if (v.rangeUnderflow || v.rangeOverflow || v.stepMismatch || v.badInput) m = AR ? 'أدخل رقمًا صحيحًا ضمن الحدود المسموحة.' : 'Enter a valid number within the allowed range.';
    else if (v.patternMismatch) m = el.title || (AR ? 'الصيغة غير مطابقة للمطلوب.' : 'Please match the requested format.');
    if (m) { el.dataset.fxV = '1'; el.setCustomValidity(m); } }, true);
  ['input', 'change'].forEach(function (ev) { document.addEventListener(ev, function (e) { var el = e.target; if (el && el.dataset && el.dataset.fxV) { el.setCustomValidity(''); delete el.dataset.fxV; } }, true); });
  // الوحدة: نافذة تأكيد واحدة من تصميم المنصة بدل confirm() بتاع المتصفح
  // تأكيد قبل إرسال فورم: يمنع الإرسال، يسأل، ولو وافق يعيد الإرسال بنفس الزر
  window.fxGate = function (e, msg, o) { var f = e.target; if (f.dataset.fxOk === '1') { delete f.dataset.fxOk; return true; } e.preventDefault(); var sb = e.submitter; window.fxAsk(msg, o).then(function (ok) { if (!ok) return; f.dataset.fxOk = '1'; if (f.requestSubmit) f.requestSubmit(sb && sb.form === f ? sb : undefined); else f.submit(); }); return false; };
  // تأكيد متزامن الشكل لأي زر: يوقف الضغطة، يسأل بنافذة المنصة، ولو وافق يعيد نفس الضغطة فتكمل الكود زي ما هو
  // نص زر التأكيد يُؤخذ من الفعل الذي يبدأ به السؤال، فلا يُكتب «حذف» على إجراء ليس حذفًا
  var bare = function (m) { return String(m == null ? '' : m).replace(/[\u064B-\u0652\u2066-\u2069]/g, '').trim(); };
  var verb = function (m) { m = bare(m).replace(/^(هل |تريد |متأكد من )+/, '');
    var A = [[/^(سيتم )?(س[تي]|[تن])?(حذف|مسح)/, 'حذف'], [/^(إزالة|تشيل|شيل)/, 'إزالة'], [/^(إيقاف|س[تي]وقف|أوقف|توقف)/, 'إيقاف'], [/^(إلغاء ربط|فصل)/, 'فصل'], [/^إلغاء إتاحة/, 'إيقاف الإتاحة'], [/^(إلغاء|تلغي)/, 'نعم، ألغِ'], [/^(رفض|ترفض)/, 'رفض'], [/^سحب/, 'سحب'], [/^منع/, 'منع'], [/^تغادر/, 'مغادرة'], [/^اعتماد/, 'اعتماد'], [/^إرسال/, 'إرسال'], [/^جدولة/, 'جدولة'], [/^(إعادة إصدار|إصدار)/, 'إصدار رمز جديد'], [/^(تشغيل|إعادة تشغيل)/, 'تشغيل'], [/^تفعيل/, 'تفعيل'], [/^إغلاق/, 'إغلاق']];
    var E = [[/^(this will )?(permanently )?(delete|clear)/i, 'Delete'], [/^remove/i, 'Remove'], [/^(stop|pause|suspend|turn off|disable)/i, 'Stop'], [/^(disconnect|unlink)/i, 'Disconnect'], [/^(cancel|revoke)/i, 'Yes, cancel it'], [/^(reject|decline)/i, 'Reject'], [/^withdraw/i, 'Withdraw'], [/^block/i, 'Block'], [/^leave/i, 'Leave'], [/^approve/i, 'Approve'], [/^send/i, 'Send'], [/^schedule/i, 'Schedule'], [/^(reissue|issue)/i, 'Issue a new one'], [/^(turn on|enable|activate)/i, 'Turn on']];
    var L = AR ? A : E; for (var i = 0; i < L.length; i++) if (L[i][0].test(m)) return L[i][1]; return (AR ? /(تريد|متأكد من) حذف\S*$/.test(m) : /(want to )?delete (it|this|the page)\?$/i.test(m)) ? L[0][1] : ''; };
  var dz = function (m) { m = bare(m).replace(/(^|\s)و?(لا|لن) [تي]?[تي]حذف\S*/g, ' ').replace(/لا يمكن حذف\S*/g, ' ').replace(/(nothing is|not|isn't|aren't|never) (be )?(deleted|removed)/ig, ' '); return /حذف|امسح|تمسح|مسح|إزالة|شيل|delete|remove|revoke|إلغاء (الرابط|المشاركة|ربط)|^(فصل|إلغاء)/i.test(m); };
  window.fxRe = function (msg, o) { var ev = window.event; if (window.__fxPass) return true; if (!ev || ev.type !== 'click' || !ev.target || !window.fxAsk) return confirm(msg); var t = ev.target; ev.preventDefault(); ev.stopImmediatePropagation(); window.fxAsk(msg, o || { danger: dz(msg) }).then(function (ok) { if (!ok) return; window.__fxPass = true; try { t.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, view: window, ctrlKey: ev.ctrlKey, metaKey: ev.metaKey, shiftKey: ev.shiftKey, altKey: ev.altKey, button: ev.button, clientX: ev.clientX, clientY: ev.clientY })); } finally { window.__fxPass = false; } }); return false; };
  window.fxOk = function (msg, fn, o) { (window.fxAsk ? window.fxAsk(msg, o || { danger: dz(msg) }) : Promise.resolve(confirm(msg))).then(function (ok) { if (ok) fn(); }); };
  window.fxAsk = function (msg, o) { o = o || {}; var es = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var okT = o.ok || verb(msg) || (o.danger || /(تتابع|المتابعة|متابعة|تكمل|نكمل)؟|continue\?/i.test(msg) ? (AR ? 'متابعة' : 'Continue') : AR ? 'تأكيد' : 'OK');
    return new Promise(function (res) { var d = document.createElement('dialog'), out = o.input != null ? null : false;
      d.className = 'w-[min(440px,92vw)] p-0 rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl'; d.dataset.ownGuard = '1';
      d.innerHTML = '<form method="dialog" class="p-6"><div class="flex items-start gap-4"><span class="shrink-0 w-11 h-11 rounded-2xl grid place-items-center text-lg font-black ' + (o.danger ? 'bg-red-50 text-red-600' : 'bg-brand-50 text-brand-600') + '">' + (o.icon || (o.danger ? '!' : '?')) + '</span><div class="flex-1 min-w-0">'
        + (o.title ? '<h3 class="text-base font-bold text-ink-900 mb-1">' + es(o.title) + '</h3>' : '') + '<p class="text-sm text-ink-600 leading-7" style="white-space:pre-line">' + es(msg) + '</p>'
        + (o.input != null ? '<input data-v aria-label="' + es(o.title || msg) + '" class="input w-full mt-3" maxlength="' + (o.max || 80) + '"' + (o.ltr ? ' dir="ltr"' : '') + ' value="' + es(o.input) + '">' : '') + '</div></div>'
        + '<div class="flex flex-wrap justify-end gap-2 mt-6"><button type="button" class="btn-ghost" data-x>' + es(o.cancel || (/^(نعم، ألغِ|Yes, cancel it)$/.test(okT) ? (AR ? 'رجوع' : 'Go back') : AR ? 'إلغاء' : 'Cancel')) + '</button><button type="submit" class="btn-primary' + (o.danger ? ' fx-dg' : '') + '" data-ok>' + es(okT) + '</button></div></form>';
      document.body.appendChild(d);
      d.querySelector('[data-x]').onclick = function () { d.close(); };
      d.querySelector('form').onsubmit = function (e) { e.preventDefault(); var v = d.querySelector('[data-v]'); out = v ? v.value.trim() : true; if (v && !out) { v.focus(); return; } d.close(); };
      d.addEventListener('close', function () { d.remove(); res(out); });
      d.showModal(); var f = d.querySelector('[data-v]') || d.querySelector(o.danger ? '[data-x]' : '[data-ok]'); /* فعل خطر: Enter زائدة لا تنفذه */ setTimeout(function () { f.focus(); if (f.select) f.select(); }, 30); }); };
  if (!window.dzAsk) window.dzAsk = window.fxAsk;
  // مسودات البريد لا تبقى على الجهاز بعد تسجيل الخروج
  document.addEventListener('submit', function (e) { if (/[?&\/](p=)?logout(&|$)/.test(e.target.getAttribute('action') || '')) try { window.noDraft = 1; Object.keys(localStorage).forEach(function (k) { if (k.indexOf('mid|') === 0) localStorage.removeItem(k); }); Object.keys(sessionStorage).forEach(function (k) { if (k.indexOf('cpd|') === 0) sessionStorage.removeItem(k); }); } catch (x) {} }, true);
  // نماذج data-guard: سؤال المتصفح قبل مغادرة الصفحة وفيها نص لم يُحفظ
  (function () { var ch = new Set(), sent = false, val = function (f) { return [].filter.call(f.elements, function (x) { return x.name && x.name !== '_csrf' && x.name !== '_ws' && x.type !== 'password' && x.type !== 'file'; }).map(function (x) { return x.name + '=' + (/checkbox|radio/.test(x.type) ? x.checked : x.value); }).join('\n'); };
    var base = new WeakMap(); document.addEventListener('focusin', function (e) { var f = e.target.form; if (f && f.hasAttribute && f.hasAttribute('data-guard') && !base.has(f)) base.set(f, val(f)); });
    document.addEventListener('input', function (e) { var f = e.target.form; if (!f || !base.has(f)) return; if (val(f) !== base.get(f)) ch.add(f); else ch.delete(f); });
    document.addEventListener('submit', function (e) { if (!e.defaultPrevented && e.target.hasAttribute('data-no-ajax')) ch.delete(e.target); if (/logout/.test(e.target.getAttribute('action') || '')) sent = true; });
    addEventListener('beforeunload', function (e) { if (sent || window.noDraft) return; ch.forEach(function (f) { if (!f.isConnected) ch.delete(f); }); if (ch.size) { e.preventDefault(); e.returnValue = ''; } });
    document.addEventListener('fx:saved', function (e) { ch.delete(e.detail); });
    document.addEventListener('fx:swapped', function () { ch.forEach(function (f) { if (!f.isConnected) ch.delete(f); }); }); })();
  // النوافذ: اسم مقروء عند الفتح، وسؤال قبل إغلاق نافذة فيها نص لم يُحفظ (إلا ما له سؤاله الخاص)
  (function () {
    var OWN = '#vd-dlg,#vd-rfq,#aud-dlg,#modal,[data-own-guard]', pass = null;
    var txt = function (el) { return el.matches && el.matches('textarea,input:not([type]),input[type=text],input[type=email],input[type=tel],input[type=url],input[type=number],input[type=password]') && !el.readOnly && !el.closest('.mk-search,[data-nodirty]') && !/^(ابحث|بحث|Search|Find)/i.test(el.placeholder || el.getAttribute('aria-label') || '') && el.name !== 'q'; };
    var box = function (el) { var d = el && el.closest && el.closest('dialog'); return d && !d.matches(OWN) ? d : null; };
    // v0 = آخر قيمة محفوظة، vu = ما كتبه المستخدم بنفسه. تتغير القيمة المحفوظة بنجاح طلب يحمل النص نفسه فقط
    var clean = function (d) { d.__v0 = new Map(); d.__vu = new Map(); };
    var dirty = function (d) { var y = false; if (d.__vu) d.__vu.forEach(function (v, el) { if (d.contains(el) && el.value === v && v.trim() !== '' && v !== d.__v0.get(el)) y = true; }); return y; };
    var note = function (e) { var d = box(e.target); if (d && txt(e.target)) { if (!d.__v0) clean(d); if (!d.__v0.has(e.target) || (e.type === 'focusin' && d.__vu.get(e.target) !== e.target.value)) d.__v0.set(e.target, e.target.value); } };
    document.addEventListener('focusin', note, true); document.addEventListener('beforeinput', note, true);
    document.addEventListener('input', function (e) { var d = box(e.target); if (d && d.__v0 && d.__v0.has(e.target)) d.__vu.set(e.target, e.target.value); }, true);
    var f0 = window.fetch, has = function (b, v) { v = v.trim(); if (typeof b === 'string') { var u = ''; try { u = decodeURIComponent(b.replace(/\+/g, ' ')); } catch (e) {} return b.indexOf(JSON.stringify(v).slice(1, -1)) >= 0 || u.indexOf(v) >= 0; }
      var y = false; if (b && b.forEach) b.forEach(function (x) { if (typeof x === 'string' && (x.trim() === v || x.indexOf(JSON.stringify(v).slice(1, -1)) >= 0)) y = true; }); return y; };
    // طلبات تحمل النص ولا تحفظه: فحص وبحث ومعاينة وصياغة بالذكاء
    var act = function (b) { if (b && b.get) return String(b.get('action') || b.get('a') || b.get('ajax') || ''); var m = /(?:^|[&{,"\s])(?:action|a)"?\s*[=:]\s*"?([a-z_]+)/.exec(String(b || '')); return m ? m[1] : ''; };
    var probe = function (u, b) { return /[?&]p=ai_/.test(String((u && u.url) || u)) || /(^|_)(ai|check|chk|dup|dups|find|search|lookup|suggest|improve|rewrite|preview|test|try|draft|analyze|gen|translate|enrich|count|estimate|validate|parse|caption|regen|retxt|usefmt|chat|genposts|wizdraft)(_|$)/.test(act(b)); };
    var sent = function (u, b, m) { var S = []; try { if (b && !probe(u, b) && !/^get$/i.test(m || 'GET')) document.querySelectorAll('dialog[open]').forEach(function (d) { if (d.__vu) d.__vu.forEach(function (v, el) { if (v.trim() && v !== d.__v0.get(el) && has(b, v)) S.push([d, el, v]); }); }); } catch (e) {} return S; };
    var kept = function (S, t) { var j = null; try { j = JSON.parse(t.slice(t.indexOf('{'))); } catch (e) {} if (/^\s*</.test(t) ? !/data-flash="success"/.test(t) || /data-flash="error"/.test(t) : !j || j.ok === false || (j.error && !j.ok)) return; S.forEach(function (x) { if (x[0].__v0) x[0].__v0.set(x[1], x[2]); }); };
    window.fetch = function (u, o) { var p = f0.apply(this, arguments), S = o ? sent(u, o.body, o.method) : [];
      if (S.length) p.then(function (r) { if (r.ok) return r.clone().text().then(function (t) { kept(S, t); }); }).catch(function () {});
      return p; };
    // رفع الملفات مع تقدّم يستعمل XMLHttpRequest، ويُعامل حفظه مثل fetch
    var X0 = XMLHttpRequest.prototype, xo = X0.open, xs = X0.send;
    X0.open = function (m, u) { this.__fxM = m; this.__fxU = u; return xo.apply(this, arguments); };
    X0.send = function (b) { var x = this, S = sent(x.__fxU, b, x.__fxM); if (S.length) x.addEventListener('load', function () { if (x.status < 200 || x.status > 299) return; try { kept(S, x.responseType === 'json' ? JSON.stringify(x.response) : x.responseText); } catch (e) {} }); return xs.apply(x, arguments); };
    var ask = function (d, go, nav) { window.fxAsk(nav ? (AR ? 'النص الذي كتبته لم يُحفظ. هل تنتقل إلى عميل آخر؟' : "Your text hasn't been saved. Go to another customer?") : AR ? 'النص الذي كتبته لم يُحفظ. هل تغلق النافذة؟' : "Your text hasn't been saved. Close this window?", { ok: nav ? (AR ? 'انتقال بلا حفظ' : 'Leave without saving') : AR ? 'إغلاق بلا حفظ' : 'Close without saving', cancel: AR ? 'متابعة الكتابة' : 'Keep writing', danger: true }).then(function (y) { if (y) { clean(d); go(); } }); };
    document.addEventListener('cancel', function (e) { var d = e.target; if (d.tagName !== 'DIALOG' || d.matches(OWN) || !dirty(d)) return;
      d.addEventListener('cancel', function (x) { if (x.defaultPrevented) return; x.preventDefault(); ask(d, function () { d.close(); }); }, { once: true }); }, true);
    var isX = function (b) { var n = (b.getAttribute('aria-label') || b.title || b.textContent || '').trim(); return b.type !== 'submit' && (b.matches('#pr-dlg [data-nav]') || /^[✕×]$/.test((b.textContent || '').trim()) || /^(إغلاق|إلغاء|Close|Cancel)/i.test(n)); };
    document.addEventListener('click', function (e) { if (pass) return; var d = box(e.target); if (!d || !d.open) return; var b = e.target.closest('button,a[role=button]'), r;
      if (b) { if (!isX(b)) return; }
      else { if (e.target !== d) return; r = d.getBoundingClientRect(); if (e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom) return; }
      if (!dirty(d)) return; e.preventDefault(); e.stopImmediatePropagation(); var t = b || d, x = e.clientX, y = e.clientY;
      ask(d, function () { pass = 1; try { if (b) b.click(); else t.dispatchEvent(new MouseEvent('click', { bubbles: true, clientX: x, clientY: y })); } finally { pass = null; } }, b && b.hasAttribute('data-nav')); }, true);
    // شكل واحد لزر الإغلاق وعنوان النافذة في كل الصفحات
    // ذيل واحد للنماذج التي كان زرها بعرض النافذة: «إلغاء» ثم الزر الرئيسي في آخر السطر
    var foot = function (d) { if (!d.matches('#pr-add,#pr-seq,#tmx-dlg,#wsx-dlg,#adl,[id^="tkd-"]')) return; d.querySelectorAll('form .btn-primary,#pr-seq-go').forEach(function (b) { if (b.closest('.dlg-foot') || (b.type !== 'submit' && b.id !== 'pr-seq-go') || !b.getClientRects().length || b.offsetWidth < d.offsetWidth * .8) return;
      var w = document.createElement('div'), c = document.createElement('button'); w.className = 'dlg-foot'; c.type = 'button'; c.className = 'btn-ghost'; c.textContent = AR ? 'إلغاء' : 'Cancel'; c.onclick = function () { d.close(); }; b.parentNode.insertBefore(w, b); w.appendChild(c); w.appendChild(b); }); };
    var look = function (d) { foot(d); d.querySelectorAll('button').forEach(function (b) { if (b.closest('dialog') !== d || !/^(إغلاق|Close)$/i.test((b.getAttribute('aria-label') || '').trim())) return; var t = (b.textContent || '').trim(), sv = b.querySelector('svg'); if (/^[✕×]$/.test(t) && window.uic) b.innerHTML = uic('x', 'w-5 h-5'); else if (t || !sv) return; b.classList.add('dlg-x'); });
      (d.getAttribute('aria-labelledby') || '').split(/\s+/).forEach(function (i) { var h = i && document.getElementById(i); if (h && d.contains(h)) h.classList.add('dlg-title'); }); };
    // إن فقد المتصفح مكان التركيز بعد الإغلاق نعيده إلى الزر الذي فتح النافذة
    var last = null; document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('button,a,[tabindex],summary'); if (b && !b.closest('dialog,[popover]')) last = b; }, true);
    var name = function (d) { look(d); var by = (d.getAttribute('aria-labelledby') || '').split(/\s+/).some(function (i) { var x = i && document.getElementById(i); return x && x.textContent.trim(); }); if (by || (d.getAttribute('aria-label') && !d.dataset.autoName)) return; var h = d.querySelector('h1,h2,h3,h4,[id$="-t"],[id$="Title"],p,b'), t = h && h.textContent.trim(); if (t) { d.setAttribute('aria-label', t.slice(0, 120)); d.dataset.autoName = '1'; } };
    document.addEventListener('click', function (e) { var d = e.target.closest && e.target.closest('dialog[open]'); if (d) setTimeout(function () { foot(d); }, 0); });
    new MutationObserver(function (L) { L.forEach(function (m) { var d = m.target; if (d.tagName !== 'DIALOG') return; if (!d.open) { setTimeout(function () { if (last && last.isConnected && document.activeElement === document.body && !document.querySelector('dialog[open]')) { last.focus({ preventScroll: true }); var dt = document.activeElement === document.body && last.closest('details'); if (dt) dt.querySelector('summary').focus({ preventScroll: true }); } }, 60); return; } if (d.__v0) clean(d); name(d); setTimeout(function () { if (d.open) name(d); }, 700); }); }).observe(document.documentElement, { attributes: true, attributeFilter: ['open'], subtree: true });
  })();
  // <form data-confirm="..."> أو <button data-confirm="..."> : تأكيد بنافذة المنصة قبل الإرسال
  document.addEventListener('submit', function (e) {
    var f = e.target, b = e.submitter, m = (b && b.getAttribute('data-confirm')) || f.getAttribute('data-confirm') || (f.hasAttribute('data-confirm-q') && f.dataset.q);
    if (!m) return; if (f.dataset.confirmed === '1') { delete f.dataset.confirmed; return; }
    var cond = f.getAttribute('data-confirm-if'); if (cond && !f.querySelector(cond)) return;
    e.preventDefault(); e.stopImmediatePropagation();
    var danger = (b && b.hasAttribute('data-confirm-danger')) || f.hasAttribute('data-confirm-danger') || dz(m);
    window.fxAsk(m, { danger: danger, ok: (b && b.getAttribute('data-confirm-ok')) || f.getAttribute('data-confirm-ok') || undefined }).then(function (ok) { if (!ok) return; f.dataset.confirmed = '1'; if (f.requestSubmit) f.requestSubmit(b || undefined); else f.submit(); });
  }, true);

  // الوحدة: أي alert قديم في المنصة يطلع بنفس رسالة المنصة بدل نافذة المتصفح
  window.alert = function (m) { toast(String(m == null ? '' : m), 'error'); };
  function pgOf(u) { try { var x = new URL(u, location.href); return x.searchParams.get('p') || x.pathname.replace(/^\/+|\/+$/g, '').replace(/^index\.php$/, '') || 'dashboard'; } catch (e) { return ''; } }
  function pageOf(u) { return pgOf(u); }
  function eligible(f) {
    if ((f.getAttribute('method') || 'get').toLowerCase() !== 'post' || f.hasAttribute('data-no-ajax') || f.hasAttribute('data-optimistic') || f.target && f.target !== '_self') return false;
    if (f.closest('[data-live-root]') || f.closest('dialog[data-modal-frame]')) return false;
    if (f.querySelector('input[name=action][value^="connect"], input[name=action][value*="oauth"]')) return false; // الربط بيحوّل لصفحة دخول المنصة (دومين تاني)
    var act = f.getAttribute('action') || location.href; if (SKIP.test('?p=' + pgOf(act)) || SKIP.test('?p=' + pgOf(location.href)) && !f.getAttribute('action')) return false;
    try { var u = new URL(act, location.href); if (u.host !== location.host) return false; } catch (e) { return false; }
    return true;
  }
  // الجزء اللي بيتحدث: أقرب منطقة معلّمة، أو section، أو card، أو الفورم نفسه
  function region(el) { return el.closest('[data-fx-region]') || el.closest('section') || el.closest('.card') || el; }
  function pathTo(el, root) { var p = []; while (el && el !== root) { var par = el.parentElement; if (!par) return null; p.unshift(kids(par).indexOf(el)); el = par; } return el === root ? p : null; }
  // رسالة الحفظ عنصر زائد في الصفحة الراجعة: لا تُحسب في الترتيب، وإلا تحدّث جزء آخر وبقي المفتاح على حالته القديمة
  function kids(el) { return Array.prototype.filter.call(el.children, function (x) { return !x.hasAttribute('data-flash'); }); }
  function byPath(root, p) { var el = root; for (var i = 0; i < p.length && el; i++) el = kids(el)[p[i]]; return el; }
  function noScripts(el) { return !el.querySelector('script'); }

  document.addEventListener('submit', function (e) {
    var f = e.target; if (e.defaultPrevented || !(f instanceof HTMLFormElement) || !eligible(f)) return;
    if (!window.fetch || !window.DOMParser || f.dataset.fxBusy) return;
    e.preventDefault();
    var btn = e.submitter || f.querySelector('button:not([type=button]), [type=submit]'), fd = new FormData(f);
    if (e.submitter && e.submitter.name) fd.append(e.submitter.name, e.submitter.value || '');
    var act = f.getAttribute('action') || location.href, main = document.getElementById('main');
    var reg = region(f), regPath = main ? pathTo(reg, main) : null, yBefore = window.scrollY;
    f.dataset.fxBusy = '1'; var oldHTML = null; if (btn) { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); oldHTML = btn.innerHTML; btn.style.minWidth = btn.offsetWidth + 'px'; btn.innerHTML = '<span class="inline-block w-4 h-4 rounded-full border-2 border-current border-t-transparent animate-spin align-[-3px]"></span>'; }
    var bar = document.getElementById('nav-bar'); if (bar) { bar.classList.remove('done'); void bar.offsetWidth; bar.classList.add('go'); }
    var finish = function () { delete f.dataset.fxBusy; if (btn) { btn.disabled = false; btn.removeAttribute('aria-busy'); if (oldHTML !== null) btn.innerHTML = oldHTML; btn.style.minWidth = ''; } if (bar) { bar.classList.remove('go'); bar.classList.add('done'); } };
    fetch(act, { method: 'POST', body: fd, credentials: 'same-origin', redirect: 'follow', headers: { 'X-Fx': '1' } }).then(function (r) {
      var ct = r.headers.get('content-type') || '';
      if (r.status === 401) { finish(); return; } // نافذة انتهاء الجلسة في head.php، والنص باقٍ
      if (r.status === 409 && r.redirected) { location.href = r.url; return; } // تغيّرت الشركة المفتوحة بهذا الحفظ نفسه: ننتقل إلى صفحتها
      if (/json/.test(ct)) return r.json().then(function (j) { finish(); if (j && (j.error || j.ok === false)) toast(j.error || j.message, 'error'); else toast(j && j.message ? j.message : (window.T && T.saved) || '✓'); });
      return r.text().then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html'), nm = doc.getElementById('main');
        if (!r.ok && !r.redirected && !nm) { finish(); toast(AR ? 'تعذّر الحفظ بسبب خطأ في الخادم. ما كتبته باقٍ، فحاول مرة أخرى.' : 'Could not save because of a server error. Your text is still here, so try again.', 'error'); return; }
        // صفحة تانية خالص (تحويل لمكان تاني، أو تسجيل دخول): نروح لها
        if (!nm || pageOf(r.url) !== pageOf(location.href)) { location.href = r.url; return; }
        var flashes = Array.prototype.map.call(doc.querySelectorAll('[data-flash]'), function (x) { return [x.textContent.trim(), x.dataset.flash]; });
        var hasErr = flashes.some(function (x) { return x[1] === 'error'; });
        finish();
        flashes.forEach(function (x) { toast(x[0], x[1]); });
        if (!flashes.length && r.ok) toast((window.T && T.saved) || '✓');
        if (!r.ok && !flashes.length) toast(AR ? 'تعذّر الحفظ. ما كتبته باقٍ، فحاول مرة أخرى.' : 'Could not save. Your text is still here, so try again.', 'error');
        if (hasErr || !r.ok) return; // الخطأ: سيب اللي المستخدم كاتبه
        if (f.hasAttribute('data-fx-reload')) { document.dispatchEvent(new CustomEvent('fx:saved', { detail: f })); f.dataset.fxBusy = '1'; if (btn) btn.disabled = true; /* الزر مقفل حتى تتحدث الصفحة، فلا تُرسل ضغطة ثانية بنسخة قديمة */ setTimeout(function () { var base = location.href.split('#')[0]; if (r.url.split('#')[0] === base) { if (r.url.indexOf('#') > -1) location.hash = r.url.split('#')[1]; location.reload(); } else location.href = r.url; }, 450); return; } /* نفس الصفحة: إعادة تحميل حقيقية مع بقاء النافذة المفتوحة (#) */ // إعدادات بتغيّر القايمة أو اللغة
        // تحديث الجزء بتاع الفورم + أي قسم ليه id مطابق ومافيهوش سكربتات
        var nr = reg.id ? nm.querySelector('#' + CSS.escape(reg.id)) : (regPath ? byPath(nm, regPath) : null);
        if (nr && nr.tagName === reg.tagName && noScripts(nr) && noScripts(reg)) { var nw = document.importNode(nr, true); if (reg.getAttribute('role') === 'tabpanel') nw.hidden = reg.hidden; reg.replaceWith(nw); } /* التبويب المفتوح يبقى مفتوحًا */
        else if (btn && btn.getAttribute('role') === 'switch') { setTimeout(function () { location.reload(); }, 600); return; } // مفتاح تعذر تحديث جزئه: تُعاد الصفحة بدل بقائه على حالته القديمة
        Array.prototype.forEach.call(nm.querySelectorAll('section[id], .card[id], [data-fx-region][id]'), function (n) {
          var o = document.getElementById(n.id); if (!o || o === reg || o.contains(f) || !noScripts(n) || !noScripts(o) || o.innerHTML === n.innerHTML) return;
          o.innerHTML = n.innerHTML;
        });
        Array.prototype.forEach.call(document.querySelectorAll('[data-flash]'), function (x) { x.remove(); });
        if (doc.title) document.title = doc.title;
        if (r.url && r.url !== location.href) try { history.replaceState(null, '', r.url); } catch (x) {}
        window.scrollTo(0, yBefore);
        try { document.dispatchEvent(new CustomEvent('fx:swapped')); document.dispatchEvent(new CustomEvent('live:swapped')); } catch (x) {}
      });
    }).catch(function () { finish(); toast((window.T && T.liveFailed) || 'Error', 'error'); });
  });
})();

/* قائمة تحديد طويلة (أكثر من 100) تُرسل في حقل واحد: الخادم يُسقط الحقول بعد الألف. يعمل مع الإرسال العادي وبـ FormData */
document.addEventListener('formdata', function (e) {
  var n = {}, d = e.formData; d.forEach(function (v, k) { if (typeof v === 'string' && /^\w+\[\]$/.test(k)) (n[k] = n[k] || []).push(v); });
  Object.keys(n).forEach(function (k) { if (n[k].length > 100) { d.delete(k); d.append('_pack[' + k.slice(0, -2) + ']', JSON.stringify(n[k])); } });
});
