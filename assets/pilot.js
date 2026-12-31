/* «نفّذها أمامي»: المساعد يملأ الخانات ويفتح النوافذ في الصفحة والمستخدم يراه ويوقفه متى شاء.
   ما يفتح شيئًا يُضغط وحده، وما يحفظ يُضغط بإذن المستخدم، وما يحذف أو يرسل أو ينشر أو يصرف لا يضغطه المساعد أبدًا */
(function () {
  if (window.Pilot) return; var W = window.CP.pl, K = 'pilot', MAX = 6, S = null, bar, fr, cur, msg, act, alive = false, wait = null, tick = 0, ctl = null;
  function calm() { return matchMedia('(prefers-reduced-motion:reduce)').matches || !document.body.animate; }
  function mk(t, c, x) { var d = document.createElement(t); if (c) d.className = c; if (x) d.textContent = x; return d; }
  function norm(s) { return (s || '').replace(/[\u064B-\u0652\u0640*]/g, '').replace(/[أإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/[^\p{L}\p{N}]+/gu, ' ').trim().toLowerCase(); }
  function vis(b) { var r = b.getBoundingClientRect(); return r.width > 3 && r.height > 3 && getComputedStyle(b).visibility !== 'hidden' && !b.closest('[inert]:not(#main),[hidden],#cp,.pl-bar,[data-private]'); }
  function scope() { var d = [].filter.call(document.querySelectorAll('dialog[open]'), vis); return d[d.length - 1] || [].filter.call(document.querySelectorAll('[popover]'), function (x) { return x.matches(':popover-open') && x.popover === 'auto' && x.querySelector('button,a'); }).pop() || document.getElementById('main') || document.body; }
  function name(b) { return (b.getAttribute('aria-label') || (b.innerText || '').trim().split('\n')[0] || b.title || b.value || '').replace(/\s+/g, ' ').trim(); }
  function lab(f) { var l = f.labels && f.labels[0], t = f.getAttribute('aria-label') || ''; if (!t && l) { var c = l.cloneNode(true); c.querySelectorAll('input,select,textarea,button,svg').forEach(function (x) { x.remove(); }); t = c.textContent; } if (!t && f.getAttribute('aria-labelledby')) { var q = document.getElementById(f.getAttribute('aria-labelledby').split(' ')[0]); t = q ? q.textContent : ''; } return (t || f.placeholder || '').replace(/\s+/g, ' ').trim().slice(0, 80); }
  function uniq(l, n) { var s = {}, o = []; l.forEach(function (b) { var k = norm(n(b)); if (!k || s[k]) return; s[k] = 1; o.push({ k: k, n: n(b), el: b }); }); return o; }
  // أسماء الأزرار والخانات فقط: لا قيم، ولا ما داخل الصفوف والبطاقات لأنه قد يحمل اسم عميل
  function buttons() { var z = scope(); return uniq([].filter.call(z.querySelectorAll('button,a.btn-primary,a.btn-ghost,[role=tab],summary'), function (b) { var r = b.closest('tbody,li,article,[data-id]'), n = name(b); return !b.disabled && n.length > 1 && n.length < 41 && vis(b) && !(r && z.contains(r) && r !== z); }), name).slice(0, 50); }
  function menu() { return uniq([].filter.call(document.querySelectorAll('#nv a[href]'), function (a) { return a.origin === location.origin; }), name).slice(0, 70); }
  // خانة داخل نموذج له زر حفظ أو داخل نافذة: ما عداها قد ينفّذ فور تغييره
  function inForm(f) { return f.form ? !!f.form.querySelector('[type=submit],button:not([type])') : !!f.closest('dialog'); }
  function fields() { return uniq([].filter.call(scope().querySelectorAll('input,select,textarea'), function (f) { return !/^(hidden|password|file|checkbox|radio|submit|button|image|search)$/.test(f.type) && !f.disabled && !f.readOnly && vis(f) && inForm(f) && !/pass|token|secret|key|card|cvv|iban/i.test(f.name + ' ' + f.id + ' ' + f.autocomplete); }), lab).slice(0, 40); }
  function find(l, t) { var k = norm(t); return (l.find(function (x) { return x.k === k; }) || {}).el; }
  var OPEN = /^(جديد|اضافه|اضافة|اضف|عرض|فتح|تعديل|المزيد|new|add|open|show|edit|more)( |$)/, NEVER = /(حذف|احذف|مسح|ازاله|ازالة|ارسال|ارسل|نشر|انشر|جدول|اطلاق|اطلق|تشغيل|ايقاف|دفع|ادفع|شراء|اشتر|تحويل|خروج|الغاء الربط|دعوه|دعوة|delete|remove|clear|purge|send|publish|post now|schedule|launch|start|stop|pay|buy|purchase|charge|transfer|sign out|log ?out|disconnect|invite|reveal|approve|reject|merge|revoke|reset|unpublish|كشف|اعتماد|اعتمد|رفض|ارفض|دمج|ابطال|اعاده تعيين|اعادة تعيين|تفريغ)|^(call|اتصل|اتصال)( |$)/;
  // النص كاملًا مع التلميح: قد يكون الاسم الظاهر محايدًا والوصف هو الذي يقول «حذف»
  function kind(b) { var n = norm(name(b)), all = norm([name(b), b.innerText, b.title, b.value, b.dataset.confirm].filter(Boolean).join(' ')); if (NEVER.test(n) || NEVER.test(all) || b.matches('[data-ai-task],[data-ai]')  || b.classList.contains('btn-danger')) return 'never'; if (b.type === 'submit' && b.form || b.dataset.confirm) return 'ask'; if (b.matches('[role=tab],summary,[aria-haspopup],[aria-expanded],[popovertarget]') || !b.closest('form,dialog') && (OPEN.test(n) || / (جديد|جديده|new)$/.test(n))) return 'go'; return 'ask'; }

  function save() { try { S ? sessionStorage.setItem(K, JSON.stringify(S)) : sessionStorage.removeItem(K); } catch (e) {} }
  function ui() {
    if (bar) return; fr = mk('div', 'pl-f'); fr.setAttribute('aria-hidden', 'true'); cur = mk('div', 'mo-cur pl-c'); cur.setAttribute('aria-hidden', 'true'); cur.innerHTML = '<svg viewBox="0 0 22 24" width="30" height="33"><path d="M3 2l15 11-7 1-4 7z" fill="#0b1712" stroke="#fff" stroke-width="1.6"/></svg>'; cur.hidden = true; if (cur.showPopover) cur.popover = 'manual'; document.body.appendChild(cur);
    bar = mk('div', 'pl-bar'); bar.setAttribute('role', 'region'); bar.setAttribute('aria-label', W.t); msg = mk('p'); msg.setAttribute('role', 'status'); act = mk('span'); var x = mk('button', 'pl-x', W.stop); x.type = 'button'; x.onclick = function () { end(W.stopped); }; bar.append(mk('i'), msg, act, x); host();
    addEventListener('keydown', key, true); addEventListener('pointerdown', touch, true); document.documentElement.classList.add('pl-on');
  }
  // داخل النافذة المفتوحة تُنقل الأدوات إليها، وإلا حجبتها النافذة عن المستخدم
  function host() { var z = scope(), h = z.tagName === 'DIALOG' ? z : document.body; if (bar.parentNode !== h) h.append(fr, bar); }
  function key(e) { if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); end(W.stopped); } else if (e.isTrusted && !bar.contains(e.target) && !/^(Tab|Shift|Control|Alt|Meta)$/.test(e.key)) end(W.you); }
  function touch(e) { if (e.isTrusted && !bar.contains(e.target) && !(wait && wait.contains(e.target))) end(W.you); }
  function say(t) { msg.textContent = t; act.innerHTML = ''; }
  function end(t, keep) { alive = false; tick++; if (ctl) ctl.abort(); S = null; save(); if (!bar) return; removeEventListener('keydown', key, true); removeEventListener('pointerdown', touch, true); document.documentElement.classList.remove('pl-on'); var b = bar, f = fr, c = cur; bar = null; f.remove(); if (!keep) c.remove(); msg.textContent = t; act.innerHTML = ''; b.classList.add('off'); b.querySelector('.pl-x').textContent = W.close; b.querySelector('.pl-x').onclick = function () { b.remove(); c.remove(); }; if (!keep) setTimeout(function () { b.remove(); }, 7000); }
  function sleep(n) { var k = tick; return new Promise(function (ok) { setTimeout(function () { if (k === tick && alive) ok(); }, n); }); }
  function move(el) { host(); el.scrollIntoView({ block: 'center', behavior: 'instant' }); var r = el.getBoundingClientRect(), x = r.left + r.width / 2, y = r.top + r.height * .55; var a = cur.hidden ? [innerWidth / 2, innerHeight - 90] : [parseFloat(cur.style.left), parseFloat(cur.style.top)]; cur.hidden = false; cur.style.left = x + 'px'; cur.style.top = y + 'px'; if (cur.popover) try { if (cur.matches(':popover-open')) cur.hidePopover(); cur.showPopover(); } catch (e) {} if (!calm()) cur.animate([{ transform: 'translate(' + (a[0] - x) + 'px,' + (a[1] - y) + 'px)' }, { transform: 'none' }], { duration: 520, easing: 'cubic-bezier(.3,.7,.2,1)' }); return sleep(calm() ? 120 : 600); }
  function set(f, v) { f.value = v; f.dispatchEvent(new Event('input', { bubbles: true })); }
  function fill(f, v) {
    if (f.tagName === 'SELECT') { var k = norm(v), o = [].find.call(f.options, function (x) { return !x.disabled && !NEVER.test(norm(x.text)) && (norm(x.text) === k || norm(x.value) === k); }); if (!o) return Promise.reject(new Error(W.miss.replace('%s', v))); f.value = o.value; f.dispatchEvent(new Event('input', { bubbles: true })); f.dispatchEvent(new Event('change', { bubbles: true })); return sleep(250); }
    if (f.maxLength > 0) v = v.slice(0, f.maxLength); f.focus({ preventScroll: true }); var n = calm() || /date|time|month|number|color|range/.test(f.type) ? 1 : Math.min(24, v.length), i = 0;
    return (function go() { i++; set(f, v.slice(0, Math.ceil(v.length * i / n))); if (i < n) return sleep(32).then(go); if (f.value === '' && v) throw new Error(W.miss.replace('%s', v)); f.dispatchEvent(new Event('change', { bubbles: true })); return sleep(200); })();
  }
  function press(b) { if (!calm()) b.animate([{ transform: 'none' }, { transform: 'scale(.95)' }, { transform: 'none' }], { duration: 220 }); b.click(); return sleep(900); }
  function ok(b, t) { return new Promise(function (go) { say(W.ask.replace('%s', t)); wait = b; var y = mk('button', 'pl-y', W.yes.replace('%s', t)), k = tick; y.type = 'button'; act.appendChild(y); y.focus(); var by = function () { b.removeEventListener('click', by); wait = null; go(false); }; b.addEventListener('click', by); y.onclick = function () { b.removeEventListener('click', by); wait = null; act.innerHTML = ''; if (k === tick && alive) go(true); }; }); }
  function step(s) {
    var b; S.done.push(s.do + ' ' + s.t); save();
    if (s.do === 'open') { b = find(menu(), s.t); if (!b) throw new Error(W.miss.replace('%s', s.t)); say(W.open.replace('%s', s.t)); S.go = Date.now(); save(); location.href = b.href; return new Promise(function () {}); }
    if (s.do === 'fill') { b = find(fields(), s.t); if (!b) throw new Error(W.miss.replace('%s', s.t)); say(W.fill.replace('%s', s.t)); return move(b).then(function () { return fill(b, s.v); }); }
    b = find(buttons(), s.t); if (!b) throw new Error(W.miss.replace('%s', s.t)); say(W.press.replace('%s', s.t));
    return move(b).then(function () { var k = kind(b); if (k === 'never') { b.focus({ preventScroll: true }); end(W.hand.replace('%s', s.t), true); return new Promise(function () {}); } if (k === 'go') return press(b); return ok(b, s.t).then(function (y) { S.go = Date.now(); save(); var n = document.querySelectorAll('dialog[open]').length; return (y ? press(b) : sleep(900)).then(function () { S.go = 0; save(); if (document.querySelectorAll('dialog[open]').length > n) { end(W.asks); return new Promise(function () {}); } }); }); });
  }
  function plan() {
    if (S.n >= MAX) return end(W.long); S.n++; save(); say(W.think); host(); var fd = new FormData(), f = fields(); fd.append('task', 'pilot'); fd.append('goal', S.goal); fd.append('page_title', window.CP.title || ''); fd.append('done', S.done.slice(-20).join('\n'));
    fd.append('buttons', buttons().map(function (x) { return x.n; }).join('\n')); fd.append('fields', f.map(function (x) { var o = x.el.tagName === 'SELECT' ? [].filter.call(x.el.options, function (q) { return q.value !== ''; }).slice(0, 15).map(function (q) { return q.text.trim().slice(0, 30); }).join(' / ') : x.el.type; return x.n + ' [' + o + (x.el.value ? ', filled' : '') + ']'; }).join('\n'));
    var k = tick; ctl = window.AbortController ? new AbortController() : null;
    fetch('index.php?p=ai_task', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': document.querySelector('meta[name=csrf-token]').content }, signal: ctl && ctl.signal }).then(function (r) { return r.json(); }, function () { throw new Error(W.err); }).then(function (j) {
      if (k !== tick || !alive) return; if (j.error) throw new Error(j.error); if (j.ask) return end(j.ask); if (!j.steps.length) return end(W.done);
      return j.steps.reduce(function (p, s, i) { return p.then(function () { if (!alive) return; S.fin = !j.more && i === j.steps.length - 1; return step(s); }); }, Promise.resolve()).then(function () { if (alive) j.more ? plan() : end(W.done); });
    }).catch(function (e) { if (k === tick && alive) end(e.message || W.err); });
  }
  window.Pilot = { go: function (goal) { if (alive) return; S = { goal: goal.slice(0, 1000), n: 0, done: [], go: 0 }; alive = true; tick++; window.CP.hide(); ui(); save(); plan(); }, on: function () { return alive; } };
  // تابع بعد انتقال المساعد نفسه إلى صفحة أخرى، خلال دقيقة، لا بعد انتقال المستخدم
  try { var o = JSON.parse(sessionStorage.getItem(K) || 'null'); if (o && o.go && Date.now() - o.go < 60000 && typeof o.goal === 'string') { S = o; S.go = 0; alive = true; ui(); save(); if (S.fin) end(W.done); else { say(W.think); setTimeout(function () { if (alive) plan(); }, 900); } } else sessionStorage.removeItem(K); } catch (e) {}
})();
