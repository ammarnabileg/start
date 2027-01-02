/**
 * الرسائل والتعليقات من غير ريفرش.
 * أي صفحة فيها [data-live-root]: الروابط والفورمز جواها بتشتغل في الخلفية،
 * والجزء اللي اتغير بس هو اللي بيتحدث. ولو الـ JavaScript وقع، الصفحة بتشتغل عادي.
 *
 * - [data-live="list"]   : القائمة (محادثات/منشورات) بتتحدث لوحدها كل شوية
 * - #thread              : الرسائل/التعليقات المفتوحة، بتتحدث لوحدها
 * - form[data-optimistic]: رسالتك بتظهر فوراً قبل ما السيرفر يرد
 */
(function () {
  var root = document.querySelector('[data-live-root]');
  if (!root || !window.fetch || !window.DOMParser) return;
  var T = window.T || {};
  var busy = false, sending = false, navCtl = null, pollTimer = null, POLL_MS = 20000, backoff = 1, tag = '0'; // tag: بصمة آخر تحديث طُبّق كاملًا

  /* ---------- رسائل صغيرة (toast) ---------- */
  var box = document.createElement('div');
  box.className = 'fixed bottom-5 inset-x-0 z-[60] flex flex-col items-center gap-2 pointer-events-none px-4';
  document.body.appendChild(box);
  function toast(msg, type) {
    if (window.fxToast) return fxToast(msg, type === 'error' || type === 'info' ? type : 'success'); // نظام رسايل واحد
    var el = document.createElement('div');
    el.className = 'pointer-events-auto max-w-md w-full sm:w-auto rounded-xl px-4 py-3 text-sm shadow-lg border transition duration-300 ' +
      (type === 'error' ? 'bg-red-50 text-red-700 border-red-200' : 'bg-white text-ink-900 border-ink-200');
    el.setAttribute('role', type === 'error' ? 'alert' : 'status');
    el.textContent = msg;
    box.appendChild(el);
    setTimeout(function () { el.style.opacity = '0'; setTimeout(function () { el.remove(); }, 300); }, type === 'error' ? 7000 : 3000);
  }
  // الرسايل اللي جت مع تحميل الصفحة نفسها
  var flashes = function () { document.querySelectorAll('[data-flash]').forEach(function (f) { toast(f.textContent.trim(), f.dataset.flash); f.remove(); }); };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', flashes); else flashes();

  /* ---------- مؤشر تحميل رفيع فوق ---------- */
  var bar = document.createElement('div');
  bar.className = 'fixed top-0 inset-x-0 h-0.5 z-[70] bg-gradient-to-l from-brand-600 to-cyan-500 origin-left scale-x-0 transition-transform duration-500';
  document.body.appendChild(bar);
  function loading(on) { bar.style.transform = on ? 'scaleX(.7)' : 'scaleX(1)'; if (!on) setTimeout(function () { bar.style.transform = 'scaleX(0)'; }, 250); root.setAttribute('aria-busy', on ? 'true' : 'false'); }

  /* ---------- أدوات ---------- */
  function pgOf(u) { try { var x = new URL(u, location.href); return x.searchParams.get('p') || x.pathname.replace(/^\/+|\/+$/g, '').replace(/^index\.php$/, '') || 'dashboard'; } catch (e) { return ''; } }
  function sameScreen(u) {
    try {
      var a = new URL(u, location.href);
      // الصفحة من ?p= أو من المسار النضيف /tenders
      return a.origin === location.origin && pgOf(a.href) === pgOf(location.href);
    } catch (e) { return false; }
  }
  function atBottom(el) { return !el || el.scrollHeight - el.scrollTop - el.clientHeight < 80; }
  function toBottom() {
    var t = document.getElementById('thread');
    if (!t || t.hasAttribute('data-comments')) return; // التعليقات بتبدأ من فوق
    var go = function () { t.scrollTop = t.scrollHeight; };
    go(); requestAnimationFrame(go);
    // الصور بتتحمل بعدين وبتطوّل المحادثة: نفضل تحت لحد ما تخلص
    t.querySelectorAll('img').forEach(function (img) { if (!img.complete) img.addEventListener('load', function () { if (atBottom(t) || t.dataset.stick !== '0') go(); }, { once: true }); });
  }

  function load(u, opts) {
    opts = opts || {};
    if (!opts.silent) loading(true);
    return fetch(u, { method: opts.method || 'GET', body: opts.body, signal: opts.signal, credentials: 'same-origin', headers: opts.poll ? { 'X-Requested-With': 'fetch', 'X-Live-Poll': tag } : { 'X-Requested-With': 'fetch' } })
      .then(function (r) {
        if (!r.ok && r.status !== 302) throw new Error(r.status);
        return r.text().then(function (html) { return { html: html, url: r.url, same: r.status === 204, tag: r.headers.get('X-Live-Tag') || '0' }; });
      })
      .finally(function () { if (!opts.silent) loading(false); });
  }

  function parse(html) { return new DOMParser().parseFromString(html, 'text/html'); }

  function flashesFrom(doc) {
    doc.querySelectorAll('[data-flash]').forEach(function (f) { toast(f.textContent.trim(), f.dataset.flash); });
  }

  /** ما كُتب في نماذج داخل المحادثة (رد خاص، تعديل) يعود بعد استبدالها. كل نموذج يُعرف بحقوله المخفية */
  function keepForms(box) {
    var key = function (f) { return ['action', 'comment_id', 'message_id'].map(function (k) { var i = f.querySelector('input[type=hidden][name="' + k + '"]'); return i ? i.value : ''; }).join('|'); };
    var fields = function (f) { return [].slice.call(f.querySelectorAll('textarea[name],input[name]:not([type=hidden]):not([type=file])')); }, old = {};
    [].forEach.call(box.querySelectorAll('form'), function (f) {
      var dt = f.closest('details'), v = fields(f).map(function (i) { return i.type === 'checkbox' || i.type === 'radio' ? i.checked : i.value; });
      if ((dt && dt.open) || fields(f).some(function (i) { return i.value !== i.defaultValue; })) old[key(f)] = { v: v, open: !!(dt && dt.open) };
    });
    return function () {
      [].forEach.call(box.querySelectorAll('form'), function (f) {
        var o = old[key(f)]; if (!o) return; var dt = f.closest('details'); if (dt && o.open) dt.open = true;
        fields(f).forEach(function (i, n) { if (o.v[n] === undefined) return; if (i.type === 'checkbox' || i.type === 'radio') i.checked = o.v[n]; else i.value = o.v[n]; });
      });
    };
  }

  /** رسائل المحادثة برقم الرسالة: تُضاف الجديدة وتُبدَّل المتغيّرة وحدها، فلا يعيد قارئ الشاشة المحادثة كلها ولا تضيع «رسائل أقدم». false = بنية أخرى، فيُستبدل المحتوى كله */
  function mergeThread(t, n) {
    var key = function (e) { return e.dataset && e.dataset.mid ? 'm' + e.dataset.mid : e.dataset && e.dataset.day ? 'd' + e.dataset.day : ''; };
    var fixed = function (e) { return e.id === 'bottom' || (e.dataset && ('seen' in e.dataset || 'older' in e.dataset)); };
    var kids = [].slice.call(n.children), old = {}, seen = {}, first = null, bottom = t.querySelector('#bottom');
    if (!bottom || !t.querySelector('[data-mid]') || !kids.length) return false;
    for (var i = 0; i < kids.length; i++) { var k = key(kids[i]); if (fixed(kids[i])) continue; if (!k || seen[k]) return false; seen[k] = 1; }
    [].forEach.call(t.children, function (e) { var k = key(e); if (k) old[k] = e; });
    var ref = bottom;
    for (i = kids.length - 1; i >= 0; i--) {
      if (fixed(kids[i])) continue; var kk = key(kids[i]), o = old[kk], nw;
      if (o && o.dataset.h === kids[i].dataset.h) nw = o; else { nw = document.importNode(kids[i], true); if (o) o.replaceWith(nw); else t.insertBefore(nw, ref); }
      ref = nw; if (nw.dataset.mid) first = nw; // لا عنوان اليوم: قد يكون فوق رسائل أقدم من اليوم نفسه
    }
    // ما حُذف بعد أول رسالة في الصفحة الجديدة يُحذف، وما قبلها أقدم فيبقى. وصف الإرسال المؤقت بلا رقم يُزال
    var past = false; [].slice.call(t.children).forEach(function (e) { if (e === first) past = true; if (fixed(e)) return; var k = key(e); if (!k || (past && !seen[k])) e.remove(); });
    var s1 = t.querySelector('[data-seen]'), s2 = n.querySelector('[data-seen]'); if (s1 && s2) s1.dataset.seen = s2.dataset.seen;
    return true;
  }

  /** يبدّل محتوى الصفحة بالجديد مع الحفاظ على مكان السكرول والكتابة */
  function swap(doc, mode) {
    var next = doc.querySelector('[data-live-root]');
    if (!next) { location.reload(); return; }
    var list = root.querySelector('[data-live="list"]'), listTop = list ? list.scrollTop : 0;
    var thread = document.getElementById('thread'), wasBottom = atBottom(thread);
    if (mode === 'poll') {
      // التحديث التلقائي: القائمة والرسائل بس، من غير ما نلمس اللي بتكتبه
      var nl = next.querySelector('[data-live="list"]');
      if (list && nl && list.innerHTML !== nl.innerHTML) { list.innerHTML = nl.innerHTML; list.scrollTop = listTop; }
      var nt = next.querySelector('#thread');
      if (thread && nt && thread.innerHTML !== nt.innerHTML) {
        var act = document.activeElement;
        if (act && thread.contains(act) && /^(TEXTAREA|INPUT|SELECT)$/.test(act.tagName) && act.type !== 'checkbox') { tag = '0'; return; } // تكتب داخل المحادثة الآن: ننتظر الدورة التالية
        var top = thread.scrollTop, kept = keepForms(thread);
        if (thread.hasAttribute('data-comments') || !mergeThread(thread, nt)) thread.innerHTML = nt.innerHTML;
        kept();
        if (wasBottom) toBottom(); else thread.scrollTop = top;
      }
      return;
    }
    tag = '0';
    var key = uxKey(next.ownerDocument); root.innerHTML = next.innerHTML;
    // سكربتات البيانات (window.X = ...) بس بتتشغل تاني؛ الملفات الخارجية لأ (عشان الأحداث ماتتكررش)
    Array.prototype.forEach.call(root.querySelectorAll('script:not([src]):not([type]), script[type="text/javascript"]:not([src])'), function (o) { var n = uxScript(o, key); n.textContent = o.textContent; o.parentNode.replaceChild(n, o); });
    try { document.dispatchEvent(new CustomEvent('live:swapped')); } catch (e) {}
    var l2 = root.querySelector('[data-live="list"]');
    if (l2 && mode !== 'nav-reset') l2.scrollTop = listTop;
    var t2 = document.getElementById('thread');
    if (t2) toBottom();
    var title = doc.querySelector('title'); if (title) document.title = title.textContent;
    var focus = root.querySelector('textarea[data-enter-submit], #replyForm textarea');
    if (focus && mode === 'submit' && window.innerWidth >= 1024) focus.focus();
  }

  /* ---------- التنقل بالروابط ---------- */
  root.addEventListener('click', function (e) {
    var a = e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || a.target || a.hasAttribute('download') || a.hasAttribute('data-modal')) return;
    if (!sameScreen(a.href)) return;
    e.preventDefault();
    navigate(a.href, true);
  });

  function navigate(u, push) {
    if (sending) return;
    if (navCtl) navCtl.abort(); // ضغطة جديدة بتلغي اللي قبلها
    var ctl = navCtl = (window.AbortController ? new AbortController() : null);
    busy = true;
    // نعلّم العنصر المختار فوراً عشان الإحساس يبقى سريع
    root.querySelectorAll('[data-live="list"] a').forEach(function (x) { x.classList.toggle('bg-brand-50', x.href === u); });
    load(u, { signal: ctl ? ctl.signal : undefined }).then(function (res) {
      if (ctl !== navCtl) return;
      var doc = parse(res.html);
      swap(doc, 'nav');
      flashesFrom(doc);
      if (push) history.pushState({ live: 1 }, '', res.url || u);
    }).catch(function (err) { if (err && err.name === 'AbortError') return; location.href = u; })
      .finally(function () { if (ctl === navCtl) { busy = false; navCtl = null; } });
  }
  window.addEventListener('popstate', function () { if (sameScreen(location.href)) navigate(location.href, false); });

  /* ---------- الفورمز ---------- */
  root.addEventListener('submit', function (e) {
    var f = e.target;
    if (e.defaultPrevented || f.hasAttribute('data-no-live') || f.hasAttribute('data-no-ajax')) return; // confirm() اتلغى، أو فورم عايز ريفرش (data-no-ajax = الاسم المستخدم في باقي الصفحات)
    e.preventDefault();
    if (sending) return;
    var sn = f.querySelector('input[name="seen"]'), mk = document.querySelector('#thread [data-seen]'); if (sn && mk) sn.value = mk.dataset.seen; // آخر رد ظهر أمامك، ولو وصل بالتحديث التلقائي
    var method = (f.getAttribute('method') || 'get').toUpperCase();
    var action = f.getAttribute('action') || location.href;
    var fd = new FormData(f);
    if (e.submitter && e.submitter.name) fd.append(e.submitter.name, e.submitter.value);

    if (method === 'GET') {
      var u = new URL(action, location.href);
      u.search = new URLSearchParams(fd).toString();
      navigate(u.toString(), true);
      return;
    }

    if (navCtl) { navCtl.abort(); navCtl = null; } // الإرسال أهم من تحميل صفحة
    sending = busy = true;
    var btns = f.querySelectorAll('button');
    btns.forEach(function (b) { b.disabled = true; });
    var pending = optimistic(f, fd);

    load(action, { method: 'POST', body: fd }).then(function (res) {
      var doc = parse(res.html);
      var failed = pending && doc.querySelector('[data-flash=error]');
      swap(doc, 'submit');
      flashesFrom(doc);
      if (failed) { var ta2 = document.querySelector('#' + (f.id || '_') + ' textarea, [data-live-root] form[data-optimistic] textarea'); if (ta2 && !ta2.value) { ta2.value = pending.dataset.text || ''; var rc = fd.get('comment_id'), rb = rc && document.querySelector('[data-reply-to="' + CSS.escape(rc) + '"]'); if (rb) rb.click(); keepSid(ta2.form, fd); ta2.dispatchEvent(new Event('input', { bubbles: true })); } } // الإرسال اترفض: النص يرجع، والرد يبقى على التعليق نفسه
      else if (!pending && doc.querySelector('[data-flash=error]')) { // فورم عادي (قبول طلب، رسالة خاصة، تعديل): ما كتبته يرجع في مكانه
        var same = [].slice.call(root.querySelectorAll('form')).filter(function (g) { return ['action', 'comment_id', 'message_id'].every(function (k) { var i = g.querySelector('input[type=hidden][name="' + k + '"]'); return (i ? i.value : null) === fd.get(k); }); })[0];
        if (same) [].forEach.call(same.querySelectorAll('textarea[name],input:not([type]):not([type=hidden])[name]'), function (i) { if (fd.get(i.name)) i.value = fd.get(i.name); var dt = i.closest('details'); if (dt) dt.open = true; });
      }
      if (res.url && res.url !== location.href && sameScreen(res.url)) history.replaceState({ live: 1 }, '', res.url);
    }).catch(function () {
      if (pending) {
        pending.classList.add('opacity-60');
        var meta = pending.querySelector('[data-meta]');
        if (meta) meta.textContent = T.notSent || '!';
        (pending.querySelector('.rounded-2xl') || pending).classList.add('ring-2', 'ring-red-400');
        // نرجّع النص للخانة عشان ميضيعش
        var ta = f.querySelector('textarea');
        if (ta && !ta.value) { ta.value = pending.dataset.text || ''; ta.dispatchEvent(new Event('input', { bubbles: true })); }
      }
      toast(T.liveFailed || 'Failed. Try again.', 'error');
      btns.forEach(function (b) { b.disabled = false; });
    }).finally(function () { sending = busy = false; });
  });

  /** النص العائد بعد فشل يحمل رقم إرساله نفسه: الخادم يعرف أنها المحاولة نفسها فلا تصل الرسالة مرتين */
  function keepSid(form, fd) { var i = form && form.querySelector('input[name="sid"]'); if (i && fd.get('sid')) i.value = fd.get('sid'); }

  /** رسالتك أو ردك يظهر فوراً */
  function optimistic(f, fd) {
    if (!f.hasAttribute('data-optimistic')) return null;
    var text = (fd.get('message') || '').toString().trim();
    var thread = document.getElementById('thread');
    if (!text || !thread) return null;
    var row = document.createElement('div');
    row.dataset.text = text;
    if (f.dataset.optimistic === 'comment') {
      row.className = 'flex gap-3 opacity-70';
      row.innerHTML = '<div class="w-9 h-9 rounded-full bg-brand-100 shrink-0"></div><div class="rounded-2xl px-4 py-2 bg-brand-50 text-sm"></div>';
      row.lastChild.textContent = text;
      var list = thread.querySelector('[data-comments]') || thread;
      list.appendChild(row);
    } else {
      row.className = 'flex justify-start';
      row.innerHTML = '<div class="max-w-[80%] rounded-2xl px-4 py-2 text-sm bg-brand-600 text-white opacity-80"><p class="whitespace-pre-line break-words"></p><div data-meta class="text-[11px] mt-1 text-white"></div></div>';
      row.querySelector('p').textContent = text;
      row.querySelector('[data-meta]').textContent = T.sending || '...';
      var bottom = document.getElementById('bottom');
      thread.insertBefore(row, bottom || null);
    }
    var src = f.querySelector('textarea[name=message]'), box = src && src.getBoundingClientRect(); f.querySelectorAll('textarea').forEach(function (t) { t.value = ''; });
    tag = '0'; toBottom(); if (window.MO && box) MO.fly(row.lastChild, box);
    return row;
  }

  /* ---------- تحديث تلقائي ---------- */
  // كل تحديث بيعمل طلبات لـ Zernio (منها تعليقات X وهي الأغلى): لو الموظف مش قدام الشاشة بنبطّأ، وبعد ربع ساعة بنقف لحد ما يرجع
  var lastAct = Date.now(), idleStopped = false;
  ['mousemove', 'keydown', 'click', 'scroll', 'touchstart'].forEach(function (ev) { document.addEventListener(ev, function () { lastAct = Date.now(); if (idleStopped) { idleStopped = false; poll(); } }, { passive: true }); });
  function pollMs() { var r = document.querySelector('[data-live-root]'), base = (r && +r.getAttribute('data-live-poll')) || POLL_MS, idle = Date.now() - lastAct; return idle > 180000 ? Math.max(base, 60000) : base; }
  function poll() {
    clearTimeout(pollTimer);
    pollTimer = setTimeout(function () {
      if (document.hidden) return; // التاب مش ظاهر: نوقف لحد ما يرجع
      if (Date.now() - lastAct > 900000) { idleStopped = true; return; } // مفيش حد قدام الشاشة من ربع ساعة
      if (busy) { poll(); return; }
      load(location.href, { silent: true, poll: true }).then(function (res) {
        if (res.same) { backoff = 1; return; }
        var doc = parse(res.html), next = doc.querySelector('[data-live-root]');
        // لو الخدمة رجعت خطأ (زي كتر الطلبات) منمسحش اللي قدامك، ونستنى أكتر المرة الجاية
        if (!next || next.hasAttribute('data-live-error')) { backoff = Math.min(backoff * 2, 8); return; }
        backoff = 1;
        if (!busy) { tag = res.tag; swap(doc, 'poll'); }
      }).catch(function () { backoff = Math.min(backoff * 2, 8); }).finally(poll);
    }, pollMs() * backoff);
  }
  document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });
  poll();
  toBottom();
})();
