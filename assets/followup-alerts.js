/* تنبيه بميعاد المتابعة في أي صفحة: كل دقيقة بنسأل السيرفر، ولو فيه ميعاد جه بيظهر كارت تحت + إشعار المتصفح + رقم الجرس */
(function () {
  var C = window.FU; if (!C || !window.fetch) return; var L = C.L, key = 'fu_last_' + C.ws, busy = false, first = null;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function set(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
  var box = document.createElement('div'); box.id = 'fu-box'; box.className = 'fu-box'; document.body.appendChild(box);
  function bell(n) { var b = document.getElementById('tb-bell'); if (!b) return; var s = b.querySelector('span.absolute');
    if (!n) { if (s) s.remove(); return; } if (!s) { s = document.createElement('span'); s.className = 'absolute -top-1.5 -end-1.5 bg-rose-600 text-[#fff] text-[10px] font-bold rounded-full min-w-[18px] h-[18px] px-1 flex items-center justify-center ring-2 ring-white'; b.appendChild(s); } s.textContent = n; }
  // أكتر من تنبيه في نفس الوقت = كارت واحد مجمّع بدل كروت فوق بعض
  var items = [], tmr = null, wait = [], wt = null, home = pgOf() === 'dashboard';
  // لا تقاطع من يكتب أو من فتح نافذة: ننتظر حتى يفرغ
  function busyUi() { var z = document.getElementById('cp-wiz'); if (z && innerWidth < 1024 && z.elements.goal && z.elements.goal.value.trim()) return true; // معالج مفتوح على الجوال: البطاقة تغطي أزراره، والعدد يبقى على الجرس
    var a = document.activeElement; if (a && (a.isContentEditable || /^(TEXTAREA|SELECT)$/.test(a.tagName) || (a.tagName === 'INPUT' && !/^(button|submit|checkbox|radio|range|color|file|hidden)$/.test(a.type)))) return true;
    return [].some.call(document.querySelectorAll('dialog[open],[aria-modal="true"]'), function (d) { return d.getClientRects().length > 0; }); }
  function flush() { if (!wait.length) { clearInterval(wt); wt = null; return; } if (busyUi()) return; var w = wait; wait = []; clearInterval(wt); wt = null; w.forEach(show); }
  function card(it) { if (home) return; wait.push(it); flush(); if (wait.length && !wt) wt = setInterval(flush, 2000); } // الرئيسية تعرضه في «ما يحتاجك الآن»
  function show(it) { items.push(it); items = items.slice(-20); render(); clearTimeout(tmr); tmr = setTimeout(function () { var c = box.querySelector('.fu-card'); if (c) { c.style.transition = 'opacity .4s'; c.style.opacity = '0'; setTimeout(function () { items = []; render(); }, 400); } }, 25000); } // بتختفي لوحدها، والتنبيه بيفضل في الجرس
  function render() { box.querySelectorAll('.fu-card').forEach(function (x) { x.remove(); }); if (!items.length) return;
    var one = items.length === 1, it = items[items.length - 1], el = document.createElement('div'); el.className = 'fu-card rounded-2xl border border-ink-200 bg-white shadow-2xl p-4 flex gap-3 items-start'; el.setAttribute('role', 'alert');
    var body = one ? '<p class="fu-b text-xs text-ink-600 mt-0.5 break-words">' + esc(it.body) + '</p>' : '<p class="fu-b text-xs text-ink-600 mt-0.5">' + esc(items.slice(-3).reverse().map(function (x) { return x.who || x.body; }).join('، ')) + (items.length > 3 ? ' …' : '') + '</p>';
    el.innerHTML = '<span class="fu-ic w-9 h-9 rounded-xl bg-red-50 text-red-600 grid place-items-center shrink-0">' + (window.uic ? uic('calendar', 'w-5 h-5') : '') + '</span><div class="flex-1 min-w-0"><b class="block text-sm text-ink-900">' + esc(one ? L.title : L.many.replace('%s', items.length)) + '</b>' + body +
      '<div class="flex gap-2 mt-2"><a href="' + esc(one ? it.url : C.dueUrl) + '" class="btn-primary !py-1 !text-xs">' + esc(one ? L.open : L.openAll) + '</a><button type="button" class="btn-ghost !py-1 !text-xs" data-x>' + esc(L.later) + '</button></div></div>';
    el.querySelector('[data-x]').addEventListener('click', function () { items = []; render(); }); box.prepend(el); }
  function native(it) { try { if (!('Notification' in window) || Notification.permission !== 'granted' || !document.hidden) return; var n = new Notification(L.title, { body: it.body, tag: 'fu-' + it.id }); n.onclick = function () { window.focus(); location.href = it.url; }; } catch (e) {} }
  function ask() { if (!('Notification' in window) || Notification.permission !== 'default' || get('fu_perm_asked') || box.querySelector('[data-perm]')) return;
    var el = document.createElement('div'); el.dataset.perm = 1; el.className = 'rounded-2xl border border-ink-200 bg-white shadow-xl p-3 text-xs text-ink-600 flex items-center gap-2';
    el.innerHTML = '<span class="flex-1">' + esc(L.perm) + '</span><button type="button" class="btn-primary !py-1 !text-xs">' + esc(L.permOn) + '</button><button type="button" class="text-ink-400 px-1" data-x>✕</button>';
    el.querySelector('.btn-primary').addEventListener('click', function () { set('fu_perm_asked', 1); el.remove(); Notification.requestPermission(); });
    el.querySelector('[data-x]').addEventListener('click', function () { set('fu_perm_asked', 1); el.remove(); }); box.appendChild(el); }
  // متى نسأل؟ السيرفر يخبرنا بأقرب موعد، فنسأل عنده. وبلا مواعيد قريبة يطول الفاصل: دقيقة ثم دقيقتان ثم أربع، حتى عشر دقائق.
  // التبويب المخفي يتوقف، إلا إن سمح المستخدم بإشعارات المتصفح: يسأل عند الموعد القادم فقط. وانتهاء الجلسة (401) يوقف الطلب حتى العودة إلى التبويب
  var timer = null, gap = 60, due = null, at = 0;
  function plan(changed) { clearTimeout(timer); gap = changed ? 60 : Math.min(gap * 2, 600); var left = due ? (due - Date.now()) / 1000 + 2 : null;
    if (document.hidden) { if (!('Notification' in window) || Notification.permission !== 'granted' || left === null || left > 86400) return; timer = setTimeout(tick, Math.max(left, 60) * 1000); return; }
    timer = setTimeout(tick, Math.max(20, left === null ? gap : Math.min(left, gap)) * 1000); }
  function tick() {
    if (busy) return; busy = true; at = Date.now(); var last = +(get(key) || 0), again = true, ch = false;
    fetch(C.url + '&after=' + last, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { if (r.status === 401 || r.status === 403) { again = false; return null; } return r.json(); }).then(function (j) { if (!j || !j.ok) return;
      due = j.next === null || j.next === undefined ? null : Date.now() + j.next * 1000; ch = j.items.length > 0;
      j.items.forEach(function (it) { if (it.id > last) last = it.id; card(it); native(it); }); set(key, String(last)); var tb = document.getElementById('tb-bell'); if (first === null || (tb && tb.dataset.rz)) { first = j.unseen; if (tb) delete tb.dataset.rz; } var b0 = +((document.getElementById('tb-bell') || { dataset: {} }).dataset.n || 0); bell(Math.max(0, b0 + j.unseen - first));
      if (j.items.length) ask(); }).catch(function () {}).then(function () { busy = false; if (again) plan(ch); });
  }
  timer = setTimeout(tick, 1500);
  document.addEventListener('visibilitychange', function () { if (document.hidden) { gap = 30; plan(); return; } clearTimeout(timer); gap = 30; if (Date.now() - at > 30000) tick(); else plan(); });
})();
