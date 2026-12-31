/* «أنجزها لي»: المساعد يملأ الخانات ويفتح النوافذ في الصفحة والمستخدم يراه ويوقفه متى شاء.
   ما يفتح شيئًا يُضغط وحده، وما يحفظ يُضغط بإذن المستخدم، وما يحذف أو يرسل أو ينشر أو يصرف لا يضغطه المساعد أبدًا */
(function () {
  if (window.Pilot) return; var W = window.CP.pl, K = 'pilot', MAX = 16, S = null, bar, fr, cur, msg, act, alive = false, asking = false, wait = null, tick = 0, ctl = null;
  function calm() { return matchMedia('(prefers-reduced-motion:reduce)').matches || !document.body.animate; }
  function mk(t, c, x) { var d = document.createElement(t); if (c) d.className = c; if (x) d.textContent = x; return d; }
  function norm(s) { return (s || '').replace(/[\u064B-\u0652\u0640*]/g, '').replace(/[أإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/[^\p{L}\p{N}]+/gu, ' ').trim().toLowerCase(); }
  // البريد وTeams: لا يُرسل من داخلهما اسم زر ولا صف. تُرى خانة البحث وحدها، والصفوف تُعدّ وتُفتح هنا في المتصفح
  // استثناء ثابت الأسماء: خانات الكتابة وأزرارها. يُرسل اسم الخانة وحده، لا ما فيها
  var BOX = '.ta-x,.mi-cmp .mc-ed,.mi-cmp #mc-to,.mi-cmp #mc-cc,.mi-cmp #mc-bcc,.mi-cmp #mc-su', NEWM = '#mi [data-mi-new],#mi [data-b=cp],#mi [data-re]', SAFE = BOX + ',.ta-go,.mi-cmp .mc-go .btn-primary:not([data-when]),' + NEWM;
  function vis(b, pv) { pv = pv || b.matches(SAFE); var r = b.getBoundingClientRect(); return r.width > 3 && r.height > 3 && getComputedStyle(b).visibility !== 'hidden' && !b.closest('[inert]:not(#main),[hidden],#cp,.pl-bar' + (pv ? '' : ',[data-private]')); }
  function scope() { var d = [].filter.call(document.querySelectorAll('dialog[open]'), vis); return d[d.length - 1] || [].filter.call(document.querySelectorAll('[popover]'), function (x) { return x.matches(':popover-open') && x.popover === 'auto' && x.querySelector('button,a'); }).pop() || document.getElementById('main') || document.body; }
  function name(b) { return (b.getAttribute('aria-label') || (b.innerText || '').trim().split('\n')[0] || b.title || b.value || '').replace(/\s+/g, ' ').trim(); }
  function lab(f) { var l = f.labels && f.labels[0], t = f.getAttribute('aria-label') || ''; if (!t && l) { var c = l.cloneNode(true); c.querySelectorAll('input,select,textarea,button,svg').forEach(function (x) { x.remove(); }); t = c.textContent; } if (!t && f.getAttribute('aria-labelledby')) { var q = document.getElementById(f.getAttribute('aria-labelledby').split(' ')[0]); t = q ? q.textContent : ''; } return (t || f.placeholder || '').replace(/\s+/g, ' ').trim().slice(0, 80); }
  function uniq(l, n) { var s = {}, o = []; l.forEach(function (b) { var k = norm(n(b)); if (!k || s[k]) return; s[k] = 1; o.push({ k: k, n: n(b), el: b }); }); return o; }
  // أسماء الأزرار والخانات فقط: لا قيم، ولا ما داخل الصفوف والبطاقات لأنه قد يحمل اسم عميل
  function buttons() { var z = scope(); return uniq([].filter.call(z.querySelectorAll('button,a.btn-primary,a.btn-ghost,[role=tab],summary'), function (b) { var r = b.closest('tbody,li,article,[data-id]'), n = name(b); return !b.disabled && n.length > 1 && n.length < 41 && vis(b) && !(r && z.contains(r) && r !== z); }), name).slice(0, 50); }
  function menu() { return uniq([].filter.call(document.querySelectorAll('#nv a[href]'), function (a) { return a.origin === location.origin; }), name).slice(0, 70); }
  // خانة داخل نموذج له زر حفظ أو داخل نافذة: ما عداها قد ينفّذ فور تغييره
  function inForm(f) { if (f.matches(BOX)) return true; if (f.type === 'search' || /search|بحث|ابحث/i.test(f.name + ' ' + f.id + ' ' + lab(f))) return true; return f.form ? !!f.form.querySelector('[type=submit],button:not([type])') : !!f.closest('dialog'); }
  function fields() { return uniq([].filter.call(scope().querySelectorAll('input,select,textarea,[contenteditable=true]'), function (f) { return !/^(hidden|password|file|radio|submit|button|image)$/.test(f.type) && !f.disabled && !f.readOnly && vis(f, f.type === 'search') && inForm(f) && (f.type !== 'checkbox' || f.closest('dialog,form') && !f.closest('tbody,li,[data-id]') && !NEVER.test(norm(lab(f))) && lab(f).length > 1) && !/pass|token|secret|key|card|cvv|iban/i.test(f.name + ' ' + f.id + ' ' + f.autocomplete); }), lab).slice(0, 40); }
  // الاسم كما هو، ثم أقرب اسم واحد لا يحتمل غيره: النموذج قد يسقط أل التعريف أو رقمًا بجانب الاسم
  function find(l, t) {
    var k = norm(t), a = l.find(function (x) { return x.k === k; }); if (a) return a.el; if (k.length < 3) return;
    var w = function (s) { return s.split(' ').map(function (q) { return q.replace(/^(وال|ال)(?=.{3})/, ''); }).filter(function (q) { return !/^\d+$/.test(q); }); }, kw = w(k), one = function (f) { var m = l.filter(f); return m.length === 1 ? m[0].el : null; };
    return one(function (x) { return w(x.k).join(' ') === kw.join(' '); }) || one(function (x) { return (' ' + x.k + ' ').indexOf(' ' + k + ' ') > -1 || (' ' + k + ' ').indexOf(' ' + x.k + ' ') > -1 && x.k.length > 3; });
  }
  // هيكل الاسم بلا حروف علة: «ابولو» و«Apollo» يتطابقان مهما كانت لغة الكتابة
  var AR = { 'ب': 'b', 'پ': 'b', 'ت': 't', 'ط': 't', 'ث': 't', 'ج': 'g', 'غ': 'g', 'خ': 'k', 'ق': 'k', 'ك': 'k', 'د': 'd', 'ض': 'd', 'ذ': 's', 'ز': 's', 'ظ': 's', 'س': 's', 'ص': 's', 'ش': 's', 'ر': 'r', 'ف': 'f', 'ڤ': 'f', 'ل': 'l', 'م': 'm', 'ن': 'n', 'ح': 'h', 'ه': 'h' };
  function skel(q) { return q.replace(/^(وال|بال|لل|ال)(?=.{3})/, '').replace(/ph/g, 'f').replace(/[ةهh]$/, '').replace(/kh/g, 'k').replace(/gh/g, 'g').replace(/[ts]h/g, function (x) { return x[0]; }).replace(/c(?=[eiy])/g, 's').replace(/x/g, 'ks').replace(/[ckq]/g, 'k').replace(/p/g, 'b').replace(/v/g, 'f').replace(/j/g, 'g').replace(/z/g, 's').replace(/./g, function (c) { return AR[c] || (/[bdfghklmnrst0-9]/.test(c) ? c : ''); }).replace(/(.)\1+/g, '$1'); }
  function alike(a, b) { return a === b || skel(a).length > 1 && skel(a) === skel(b); }
  function named(t) { var g = norm(S.goal), k = norm(t), w = g.split(' '); return k.length > 1 && (g.indexOf(k) > -1 || k.split(' ').some(function (x) { return x.length > 2 && w.some(function (y) { return alike(x, y); }); })); }
  function has(b, t) { var k = norm(t), r = b.closest('[data-em]'), n = norm((r ? r.dataset.em + ' ' : '') + (b.getAttribute('aria-label') || '') + ' ' + b.innerText); return n.indexOf(k) > -1 || n.split(' ').slice(0, 14).some(function (x) { return x.length > 2 && alike(x, k); }); }
  var ROW = 'tbody a,tbody button,li a,li button,article a,article button,[data-id] a,[data-id] button,button[data-id],a[data-id],[role=button]';
  // ما يفتح السجل: رابط داخلي، أو زر محتواه السجل نفسه لا أمر عليه
  function opens(b, t) { return b.tagName === 'A' ? b.origin === location.origin && b.target !== '_blank' && !b.download : !b.dataset.confirm && !b.matches('[data-ai-task],[data-ai],.btn-danger') && !(b.type === 'submit' && b.form) && (t && norm(name(b)) === norm(t) || !b.getAttribute('aria-label') && b.innerText.trim().split('\n').length > 2); }
  function rows() { return [].filter.call(scope().querySelectorAll(ROW), function (b) { return vis(b, 1) && !b.disabled && opens(b) && b.innerText.trim().length > 1; }); }
  function nth(i) { var seen = [], l = rows().filter(function (b) { var r = b.closest('[data-id],tr,li,article') || b; if (seen.indexOf(r) > -1) return false; seen.push(r); return true; }); return l[i - 1]; }
  function label(b) { var r = b.closest('[data-nm]'), x = b.querySelector('b'); return (r ? r.dataset.nm : x ? x.textContent : name(b)).replace(/\s+/g, ' ').trim(); }
  function called(b, k) { var n = norm(label(b)); return n.indexOf(k) > -1 || k.split(' ').every(function (x) { return n.split(' ').some(function (y) { return alike(x, y); }); }); }
  // أكثر من شخص يطابق الاسم: يختار المستخدم هنا، ولا يخرج أي اسم من المتصفح
  function several(t) { if (/^#/.test(t) || !named(t) || document.getElementById('mi')) return []; var k = norm(t), l = rows().filter(function (b) { return called(b, k); }), s = {}; if (l.some(function (b) { return norm(label(b)) === k; })) return []; l = l.filter(function (b) { var n = norm(label(b)); return s[n] ? false : s[n] = 1; }); return l.length > 1 && l.length < 9 ? l : []; }
  function pick(l) { var k = tick; return new Promise(function (go) { asking = true; host(); say(W.which); bar.classList.add('q'); var x = mk('div', 'pl-a'); l.forEach(function (b) { var y = mk('button', 'pl-o', label(b)); y.type = 'button'; y.dir = 'auto'; y.onclick = function () { if (k !== tick || !alive) return; asking = false; bar.classList.remove('q'); act.innerHTML = ''; go(b); }; x.appendChild(y); }); act.appendChild(x); x.firstChild.focus({ preventScroll: true }); }); }
  // سجل سمّاه المستخدم في طلبه: يُبحث عنه داخل الصفوف والبطاقات هنا في المتصفح، ولا تُرسل أسماؤها
  function record(t) { var n = /^#([1-9])$/.exec(t); if (n) return nth(+n[1]); if (!named(t)) return; var l = [].filter.call(scope().querySelectorAll(ROW), function (b) { return vis(b, 1) && !b.disabled && has(b, t) && (opens(b, t) || !b.closest('[data-private]') && !NEVER.test(norm(name(b).replace(t, '')))); }); var k = norm(t); return l.find(function (b) { return norm(name(b)) === k || norm(label(b)) === k; }) || l.find(function (b) { return opens(b, t) && called(b, k); }) || l.find(function (b) { return opens(b, t); }) || l[0]; }
  var OPEN = /^(جديد|اضافه|اضافة|اضف|عرض|فتح|تعديل|المزيد|new|add|open|show|edit|more)( |$)/, NEVER = /(حذف|احذف|مسح|ازاله|ازالة|ارسال|ارسل|نشر|انشر|جدول|اطلاق|اطلق|تشغيل|ايقاف|دفع|ادفع|شراء|اشتر|تحويل|خروج|الغاء الربط|دعوه|دعوة|delete|remove|clear|purge|send|publish|post now|schedule|launch|start|stop|pay|buy|purchase|charge|transfer|sign out|log ?out|disconnect|invite|reveal|approve|reject|merge|revoke|reset|unpublish|كشف|اعتماد|اعتمد|رفض|ارفض|دمج|ابطال|اعاده تعيين|اعادة تعيين|تفريغ)|^(call|اتصل|اتصال)( |$)/;
  // النص كاملًا مع التلميح: قد يكون الاسم الظاهر محايدًا والوصف هو الذي يقول «حذف»
  function kind(b) { if (b.matches(NEWM)) return 'go'; var n = norm(name(b)), all = norm([name(b), b.innerText, b.title, b.value, b.dataset.confirm].filter(Boolean).join(' ')); if (NEVER.test(n) || NEVER.test(all) || b.matches('[data-ai-task],[data-ai]')  || b.classList.contains('btn-danger')) return 'never'; if (b.type === 'submit' && b.form || b.dataset.confirm) return 'ask'; if (b.matches('[role=tab],summary,[aria-haspopup],[aria-expanded],[popovertarget]') || !b.closest('form,dialog') && (OPEN.test(n) || / (جديد|جديده|new)$/.test(n))) return 'go'; return 'ask'; }

  function save() { try { S ? sessionStorage.setItem(K, JSON.stringify(S)) : sessionStorage.removeItem(K); } catch (e) {} }
  function ui() {
    if (bar) return; fr = mk('div', 'pl-f'); fr.setAttribute('aria-hidden', 'true'); cur = mk('div', 'mo-cur pl-c'); /* المؤشر فوق كل شيء بلا ستارة تعتم الصفحة */ cur.setAttribute('aria-hidden', 'true'); cur.innerHTML = '<svg viewBox="0 0 22 24" width="30" height="33"><path d="M3 2l15 11-7 1-4 7z" fill="#0b1712" stroke="#fff" stroke-width="1.6"/></svg>'; cur.hidden = true; if (cur.showPopover) cur.popover = 'manual'; document.body.appendChild(cur);
    bar = mk('div', 'pl-bar'); bar.setAttribute('role', 'region'); bar.setAttribute('aria-label', W.t); msg = mk('p'); msg.dir = 'auto'; msg.setAttribute('role', 'status'); act = mk('span'); var x = mk('button', 'pl-x', W.stop); x.type = 'button'; x.onclick = function () { end(W.stopped); }; bar.append(mk('i'), msg, act, x); host();
    addEventListener('keydown', key, true); addEventListener('click', touch, true); document.documentElement.classList.add('pl-on');
  }
  // داخل النافذة المفتوحة تُنقل الأدوات إليها، وإلا حجبتها النافذة عن المستخدم
  function host() { var z = scope(), h = z.tagName === 'DIALOG' ? z : document.body; if (bar.parentNode !== h) h.append(fr, bar); }
  // القراءة والتمرير لا يوقفان المساعد. يوقفه الضغط أو الكتابة
  function key(e) { if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); end(W.stopped); } else if (!asking && e.isTrusted && !bar.contains(e.target) && !/^(Tab|Shift|Control|Alt|Meta|Page.*|Home|End|Arrow.*)$/.test(e.key)) end(W.you); }
  function touch(e) { if (!asking && e.isTrusted && !bar.contains(e.target) && !(wait && wait.contains(e.target))) end(W.you); }
  function say(t) { msg.textContent = t; act.innerHTML = ''; }
  // انتهى الطلب ولم ينتهِ الحديث: تبقى خانة يكتب فيها المستخدم تصحيحًا أو طلبًا تاليًا يُفهم مع ما قبله
  function finish(t, sure) {
    var g = S ? S.goal : ''; end(t, false, true); var b = document.querySelector('.pl-bar.off'), i = mk('input'), y = mk('button', 'pl-y', W.reply), x = mk('div', 'pl-a'); if (!b) return;
    var no = false, go = function () { var v = i.value.trim(); if (!v || alive) return; b.remove(); window.Pilot.go(('BEFORE: ' + g.replace(/^BEFORE: /, '').slice(-600) + (no ? '\nRESULT: the user said this was NOT what they meant' : '') + '\nNOW: ' + v).slice(0, 1800)); };
    i.type = 'text'; i.maxLength = 1000; i.dir = 'auto'; i.placeholder = W.next; i.setAttribute('aria-label', W.next); i.onkeydown = function (e) { if (e.key === 'Enter' && !e.isComposing) { e.preventDefault(); go(); } }; y.type = 'button'; y.onclick = go; x.append(i, y);
    if (sure) { var q = mk('p', 'pl-q', W.isit), Y = mk('button', 'pl-y', W.isyes), N = mk('button', 'pl-o', W.isno), z = mk('div', 'pl-s'); Y.type = N.type = 'button'; N.setAttribute('aria-pressed', 'false'); Y.onclick = function () { b.querySelector('.pl-x').click(); }; N.onclick = function () { no = true; N.setAttribute('aria-pressed', 'true'); Y.hidden = true; q.textContent = W.isn; i.placeholder = W.isph; i.focus({ preventScroll: true }); }; q.setAttribute('role', 'status'); z.append(q, Y, N); act.appendChild(z); }
    act.appendChild(x); b.classList.add('q');
    (function w() { setTimeout(function () { if (!b.isConnected) return; if (i.value || b.contains(document.activeElement) || b.matches(':hover')) return w(); b.remove(); }, 45000); })();
  }
  function end(t, keep, stay) { alive = asking = false; if (bar) bar.classList.remove('q'); tick++; if (ctl) ctl.abort(); S = null; save(); if (!bar) return; removeEventListener('keydown', key, true); removeEventListener('click', touch, true); document.documentElement.classList.remove('pl-on'); var b = bar, f = fr, c = cur; bar = null; f.remove(); if (!keep) c.remove(); msg.textContent = t; act.innerHTML = ''; b.classList.add('off'); b.querySelector('.pl-x').textContent = W.close; b.querySelector('.pl-x').onclick = function () { b.remove(); c.remove(); }; if (!keep && !stay) setTimeout(function () { b.remove(); }, 7000); }
  function sleep(n) { var k = tick; return new Promise(function (ok) { setTimeout(function () { if (k === tick && alive) ok(); }, n); }); }
  function move(el) { host(); el.scrollIntoView({ block: 'center', behavior: 'instant' }); clear(el); var r = el.getBoundingClientRect(), x = r.left + r.width / 2, y = r.top + r.height * .55; var a = cur.hidden ? [innerWidth / 2, innerHeight - 90] : [parseFloat(cur.style.left), parseFloat(cur.style.top)]; cur.hidden = false; cur.style.left = x + 'px'; cur.style.top = y + 'px'; if (cur.popover) try { if (cur.matches(':popover-open')) cur.hidePopover(); cur.showPopover(); } catch (e) {} if (!calm()) cur.animate([{ transform: 'translate(' + (a[0] - x) + 'px,' + (a[1] - y) + 'px)' }, { transform: 'none' }], { duration: 520, easing: 'cubic-bezier(.3,.7,.2,1)' }); return sleep(calm() ? 120 : 600); }
  // الشريط ينتقل إلى الأعلى إن غطّى ما يعمل عليه المساعد
  function clear(el) { bar.classList.remove('up'); var a = (el.matches('.ta-x,.ta-go') && el.closest('form') || el).getBoundingClientRect(), z = bar.getBoundingClientRect(); if (a.bottom > z.top - 70 && a.top < z.bottom && a.right > z.left && a.left < z.right) bar.classList.add('up'); }
  // نص الرسالة: يُكتب قبل التوقيع، ولا يُمحى ما كتبه المستخدم
  function write(f, v) {
    var g = document.createRange(), q = getSelection(), sg = f.querySelector('[data-sigb]'), was = f.textContent.replace(sg ? sg.textContent : '', '').trim(), mine = f.dataset.pl && was.replace(/\s+/g, '') === f.dataset.pl; f.focus({ preventScroll: true }); g.selectNodeContents(f); if (sg) g.setEndBefore(sg); if (was && !mine) { g.collapse(false); v = '\n' + v; } q.removeAllRanges(); q.addRange(g);
    var n = calm() ? 1 : Math.min(30, Math.ceil(v.length / 4)), z = Math.ceil(v.length / n), i = 0; return (function go() { document.execCommand('insertText', false, v.slice(i, i + z)); i += z; if (i < v.length) return sleep(32).then(go); f.dispatchEvent(new Event('input', { bubbles: true })); f.dataset.pl = v.replace(/\s+/g, ''); return sleep(200); })();
  }
  // المستلم: عنوان كامل يُضاف كما هو، والاسم يُختار من الاقتراحات
  function send2(f, v) {
    f.focus({ preventScroll: true }); if (/@/.test(v)) { set(f, v + ','); return sleep(250); } set(f, v);
    return sleep(1400).then(function () { var l = [].slice.call(document.querySelectorAll('#mc-sug:not([hidden]) li[data-e]'), 0, 6), k = norm(v), one = l.filter(function (x) { return called(x, k); }); if (one.length) l = one;
      var use = function (x) { x.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true })); return sleep(250); }; if (!l.length) { set(f, ''); S.done[S.done.length - 1] = 'FAILED fill ' + lab(f) + ': no saved address for this name, ask the user for the email address'; S.bad = (S.bad || 0) + 1; save(); throw { again: 1 }; } return l.length === 1 ? use(l[0]) : pick(l).then(use); });
  }
  // زر يرسل أو يحذف أو يصرف: يضغطه المستخدم بنفسه، ثم يكمل المساعد بقية الطلب
  function hand(b, t) {
    var k = tick, f = b.type === 'submit' && b.form, on = f || b, ev = f ? 'submit' : 'click', box = f && f.querySelector('.ta-x'), i = S.done.length - 1; b.focus({ preventScroll: true }); b.classList.add('pl-h');
    return new Promise(function (go) {
      asking = true; say(W.hand.replace('%s', t)); clear(b); var x = mk('button', 'pl-o', W.skip); x.type = 'button'; act.appendChild(x);
      var off = function () { on.removeEventListener(ev, yes, true); b.classList.remove('pl-h'); asking = false; act.innerHTML = ''; }, yes = function () { off(); if (k !== tick || !alive) return; S.done[i] = 'USER PRESSED ' + t; S.go = Date.now(); save(); calmDown().then(function () { return sleep(600); }).then(function () { S.go = 0; if (box && box.textContent.trim()) S.done[i] = 'FAILED ' + t + ': the message is still in the field'; save(); go(); }); };
      on.addEventListener(ev, yes, true); x.onclick = function () { off(); if (k !== tick || !alive) return; S.done[i] = 'USER SKIPPED ' + t; save(); go(); };
      (function gone() { if (k !== tick || !alive) return b.classList.remove('pl-h'); if (asking) setTimeout(gone, 500); })();
    });
  }
  function set(f, v) { f.value = v; f.dispatchEvent(new Event('input', { bubbles: true })); }
  function fill(f, v) {
    if (f.isContentEditable) return write(f, v); if (f.matches('#mc-to,#mc-cc,#mc-bcc')) return send2(f, v);
    if (f.tagName === 'SELECT') { var k = norm(v), o = [].find.call(f.options, function (x) { return !x.disabled && !NEVER.test(norm(x.text)) && (norm(x.text) === k || norm(x.value) === k); }); if (!o) { S.done[S.done.length - 1] = 'FAILED fill ' + lab(f) + ': no option ' + v; S.bad = (S.bad || 0) + 1; save(); return Promise.reject(S.bad > 3 ? { help: W.help.replace('%s', v) } : { again: 1 }); } f.value = o.value; f.dispatchEvent(new Event('input', { bubbles: true })); f.dispatchEvent(new Event('change', { bubbles: true })); return sleep(250); }
    if (f.type === 'checkbox') { if (f.checked !== /^(yes|true|1|on|نعم)$/i.test(String(v).trim())) f.click(); return sleep(250); }
    if (f.maxLength > 0) v = v.slice(0, f.maxLength); f.focus({ preventScroll: true }); var n = calm() || /date|time|month|number|color|range/.test(f.type) ? 1 : Math.min(24, v.length), i = 0;
    return (function go() { i++; set(f, v.slice(0, Math.ceil(v.length * i / n))); if (i < n) return sleep(32).then(go); if (f.value === '' && v) throw new Error(W.miss.replace('%s', v)); f.dispatchEvent(new Event('change', { bubbles: true })); return sleep(200); })();
  }
  // تنتظر حتى يهدأ محتوى الصفحة بعد الضغط: النوافذ قد تُحمَّل من الخادم
  function calmDown() { var k = tick, z = Date.now(), last = z; return new Promise(function (go) { var o = new MutationObserver(function (m) { if (m.some(function (x) { return !(bar && bar.contains(x.target)); })) last = Date.now(); }); o.observe(document.body, { childList: true, subtree: true }); (function w() { if (k !== tick || !alive) return o.disconnect(); var n = Date.now(), wt = [].some.call(document.querySelectorAll('#main [aria-busy=true],dialog[open] [aria-busy=true]'), function (x) { return vis(x, 1); }); if (wt) last = n; if (n - z > 700 && n - last > 450 || n - z > (wt ? 15000 : 5000)) { o.disconnect(); return go(); } setTimeout(w, 100); })(); }); }
  function press(b) { S.go = Date.now(); save(); if (!calm()) b.animate([{ transform: 'none' }, { transform: 'scale(.95)' }, { transform: 'none' }], { duration: 220 }); b.click(); return calmDown().then(function () { S.go = 0; save(); }); }
  function ok(b, t) { return new Promise(function (go) { say(W.ask.replace('%s', t)); wait = b; var y = mk('button', 'pl-y', W.yes.replace('%s', t)), k = tick; y.type = 'button'; act.appendChild(y); y.focus(); var by = function () { b.removeEventListener('click', by); wait = null; go(false); }; b.addEventListener('click', by); y.onclick = function () { b.removeEventListener('click', by); wait = null; act.innerHTML = ''; if (k === tick && alive) go(true); }; }); }
  function lost(s) { S.done[S.done.length - 1] = 'NOT FOUND ' + s.do + ' ' + s.t; S.bad = (S.bad || 0) + 1; save(); throw S.bad > 3 ? { help: W.help.replace('%s', s.t) } : { again: 1 }; } // يعيد التخطيط بدل التوقف
  // لا نتائج بهذه الكتابة: تُفرغ الخانة ويُبحث عن الاسم بأي تهجئة في القائمة نفسها، مع تحميل المزيد عند الحاجة
  function seek(f, v) {
    var hit = function () { return rows().some(function (x) { return has(x, v); }); }, n = 0; if (hit() || f.closest('form')) return;
    set(f, ''); return (function next() { return calmDown().then(function () { if (hit()) return; var m = [].find.call(document.querySelectorAll('[data-private] [data-more]'), function (x) { return vis(x, 1); }); if (!m || n++ > 2) { set(f, v); return calmDown(); } m.click(); return next(); }); })();
  }
  function step(s) {
    var b; S.done.push(s.do + ' ' + s.t); save();
    if (s.do === 'open') { b = find(menu(), s.t); if (!b) return lost(s); if (b.href.split('#')[0] === location.href.split('#')[0]) return sleep(100); say(W.open.replace('%s', s.t)); S.go = Date.now(); save(); location.href = b.href; return new Promise(function () {}); }
    if (s.do === 'fill') { b = find(fields(), s.t); if (!b) return lost(s); say(W.fill.replace('%s', s.t)); return move(b).then(function () { return b.type === 'checkbox' && !b.closest('dialog') ? ok(b, s.t) : true; }).then(function (y) { return y ? fill(b, s.v) : sleep(300); }).then(function () { if (b.type !== 'search') return !b.form || !b.closest('dialog') && !b.form.querySelector('[type=submit]') ? calmDown() : 0;
      if (b.form && (b.form.getAttribute('role') === 'search' || b.form.getAttribute('method') === 'get')) { S.go = Date.now(); save(); b.form.requestSubmit(); }
      return calmDown().then(function () { return b.closest('[data-private]') ? seek(b, s.v) : 0; }).then(function () { S.go = 0; var r = rows(); S.done[S.done.length - 1] += ' = ' + s.v + ' -> ' + r.length + ' rows shown, ' + r.filter(function (x) { return has(x, s.v); }).length + ' contain it'; save(); }); }); }
    var many = several(s.t); if (many.length) return pick(many).then(function (x) { say(W.press.replace('%s', label(x))); return move(x).then(function () { return press(x); }); });
    var rec = null; b = find(buttons(), s.t) || (rec = record(s.t)); if (!b) return lost(s); say(W.press.replace('%s', s.t));
    return move(b).then(function () { var k = kind(b); if (rec && opens(b, s.t)) k = 'go'; /* المحتوى نفسه يفتح السجل، وما زاد عليه أمر يحتاج إذنًا */ if (k === 'never') return hand(b, s.t); if (k === 'go') return press(b); return ok(b, s.t).then(function (y) { S.go = Date.now(); save(); var n = document.querySelectorAll('dialog[open]').length; return (y ? press(b) : sleep(900)).then(function () { S.go = 0; save(); if (document.querySelectorAll('dialog[open]').length > n) { end(W.asks); return new Promise(function () {}); } }); }); });
  }
  // يسأل على الشاشة ويكمل بالجواب
  function question(t, opts) {
    var k = tick, go = function (v) { v = v.trim(); if (!v || k !== tick || !alive) return; wait = null; asking = false; S.goal = (S.goal + '\n' + t + ' ' + v).slice(-2000); S.done.push('ASKED: ' + t.slice(0, 120) + ' ANSWER: ' + v.slice(0, 200)); S.bad = 0; S.n = Math.min(S.n, MAX - 5); save(); bar.classList.remove('q'); plan(); };
    asking = true; host(); say(t); bar.classList.add('q'); var x = mk('div', 'pl-a'); (opts || []).forEach(function (o) { var b = mk('button', 'pl-o', o); b.type = 'button'; b.onclick = function () { go(o); }; x.appendChild(b); });
    var i = mk('input'), y = mk('button', 'pl-y', W.reply); i.type = 'text'; i.maxLength = 400; i.dir = 'auto'; i.placeholder = W.ph; i.setAttribute('aria-label', t); y.type = 'button'; y.onclick = function () { go(i.value); }; i.onkeydown = function (e) { if (e.key === 'Enter' && !e.isComposing) { e.preventDefault(); go(i.value); } }; x.append(i, y); act.appendChild(x); i.focus({ preventScroll: true });
  }
  function plan() {
    if (S.n >= MAX) return question(W.long); S.n++; save(); say(W.think); host(); var fd = new FormData(), f = fields(); fd.append('task', 'pilot'); fd.append('goal', S.goal); fd.append('page_title', window.CP.title || ''); fd.append('done', S.done.slice(-20).join('\n'));
    fd.append('buttons', buttons().map(function (x) { return x.n; }).join('\n')); fd.append('fields', f.map(function (x) { var o = x.el.tagName === 'SELECT' ? [].filter.call(x.el.options, function (q) { return q.value !== ''; }).slice(0, 15).map(function (q) { return q.text.trim().slice(0, 30); }).join(' / ') : x.el.isContentEditable ? 'message text' : x.el.matches('#mc-to,#mc-cc,#mc-bcc') ? 'person name or email address' : x.el.type; return x.n + ' [' + o + (x.el.type === 'checkbox' ? (x.el.checked ? ', yes' : ', no') : x.el.value ? ', filled' : '') + ']'; }).join('\n'));
    var k = tick; ctl = window.AbortController ? new AbortController() : null;
    fetch('index.php?p=ai_task', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': document.querySelector('meta[name=csrf-token]').content }, signal: ctl && ctl.signal }).then(function (r) { return r.json(); }, function () { throw new Error(W.err); }).then(function (j) {
      if (k !== tick || !alive) return; if (j.error) throw new Error(j.error); if (j.ask) return question(j.ask, j.opts); if (!j.steps.length) { var z = S.done[S.done.length - 1] || ''; if (!S.done.length) return j.ok && j.say ? finish(j.say, true) : question(j.say || W.none, j.opts); if (/^(NOT FOUND|FAILED)/.test(z)) return question(W.help.replace('%s', z.replace(/^(NOT FOUND|FAILED) \w+ /, ''))); return j.ok ? finish(j.say || W.done, true) : question(j.say || W.fix, j.opts); }
      return j.steps.reduce(function (p, s, i) { return p.then(function () { if (!alive) return; S.fin = !j.more && i === j.steps.length - 1; S.say = j.say || ''; return step(s); }); }, Promise.resolve()).then(function () { if (alive) j.more ? plan() : j.ok ? finish(j.say || W.done, true) : question(j.say || W.fix, j.opts); });
    }).catch(function (e) { if (k !== tick || !alive) return; if (e && e.again) return plan(); if (e && e.help) return question(e.help); finish(e.message || W.err); });
  }
  window.Pilot = { go: function (goal) { if (alive) return; S = { goal: goal.slice(0, 1800), n: 0, done: [], go: 0 }; alive = true; tick++; window.CP.hide(); ui(); save(); plan(); }, on: function () { return alive; }, map: function () { return { b: buttons().map(function (x) { return [x.n, kind(x.el)]; }), f: fields().map(function (x) { return [x.n, x.el.type || 'text']; }), r: rows().length }; } };
  // تابع بعد انتقال المساعد نفسه إلى صفحة أخرى، خلال دقيقة، لا بعد انتقال المستخدم
  try { var o = JSON.parse(sessionStorage.getItem(K) || 'null'); if (o && o.go && Date.now() - o.go < 60000 && typeof o.goal === 'string') { S = o; S.go = 0; alive = true; ui(); save(); if (S.fin) finish(S.say || W.done, true); else { say(W.think); setTimeout(function () { if (alive) plan(); }, 900); } } else sessionStorage.removeItem(K); } catch (e) {}
})();
