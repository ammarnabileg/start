/* لوحة ✨: محادثة على مستوى المنصة + أوامر سريعة للصفحة الحالية */
(function () {
  var C = window.CP, P = window.AI_PRESETS || {}, I = P.insights || {};
  var panel = document.getElementById('cp'), thread = document.getElementById('cp-thread'), main = document.getElementById('main');
  if (!panel || !C) return;
  var form = document.getElementById('cp-form'), input = document.getElementById('cp-input'), send = document.getElementById('cp-send');
  var csrf = function () { return (document.querySelector('meta[name=csrf-token]') || {}).content || ''; };
  var store = { get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } }, set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) {} } };
  var loaded = false, busy = false, wide = store.get('cp-wide') === '1', lastField = null, ctrl = null, lastQ = '', stick = true;
  var SVG = function (d, c) { return '<svg class="' + (c || 'w-3.5 h-3.5') + '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="' + d + '"/></svg>'; };
  var IC = { copy: 'M8 8h11v11H8zM5 16V5h11', ins: 'M4 12h12M12 6l6 6-6 6M20 4v16', regen: 'M4 4v6h6M20 20v-6h-6M5.6 15a7 7 0 0012.3 2M18.4 9A7 7 0 006.1 7', send: 'M5 12h14M13 6l6 6-6 6', stop: 'M7 7h10v10H7z', mic: 'M12 3a3 3 0 013 3v6a3 3 0 01-6 0V6a3 3 0 013-3zM5 11a7 7 0 0014 0M12 18v3' };

  // آخر خانة نص كان المستخدم فيها (عشان "إدراج في الخانة")
  document.addEventListener('focusin', function (e) { var t = e.target; if ((t.tagName === 'TEXTAREA' || (t.tagName === 'INPUT' && t.type === 'text')) && !panel.contains(t)) lastField = t; });

  function post(data, sig) {
    var fd = new FormData(); for (var k in data) fd.append(k, data[k]);
    return fetch('index.php?p=ai_task', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() }, signal: sig, keepalive: !!data.end }).then(asJson);
  }
  // انتهاء الجلسة أو خطأ الخادم يعود صفحة HTML لا JSON: رسالة واضحة بدل فشل صامت
  function asJson(r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (e) { return { error: C.err }; } }); }
  function toast(m) { if (window.fxToast) fxToast(m, 'error'); }
  function must(d) { if (d && d.error) throw new Error(d.error); return d || {}; }
  function pageText() {
    var m = (main || document.body).cloneNode(true);
    m.querySelectorAll('script,style,nav,#sidebar,dialog,[data-private]').forEach(function (x) { x.remove(); });
    return (m.innerText || m.textContent || '').replace(/\n{3,}/g, '\n\n').slice(0, 6000);
  }
  function scroll(force) { if (force || stick) thread.scrollTop = thread.scrollHeight; jump.classList.toggle('hidden', stick || thread.scrollHeight - thread.clientHeight < 40); }
  // لو المستخدم طلع لفوق يقرا، ماننزلوش غصب عنه
  var jump = document.createElement('button'); jump.type = 'button'; jump.className = 'hidden absolute bottom-28 start-1/2 -translate-x-1/2 rtl:translate-x-1/2 z-10 rounded-full bg-white border border-ink-200 shadow-lg px-3 py-1.5 text-xs text-ink-700 hover:bg-ink-50';
  jump.textContent = '↓ ' + (C.newer || ''); panel.appendChild(jump);
  jump.onclick = function () { stick = true; scroll(true); };
  thread.addEventListener('scroll', function () { stick = thread.scrollHeight - thread.scrollTop - thread.clientHeight < 60; if (stick) jump.classList.add('hidden'); });
  // الرد كلمة كلمة: بنقرا الـ stream ونبعت كل جزء لـ onDelta
  function postStream(data, onDelta) {
    data.stream = 1;
    var fd = new FormData(); for (var k in data) fd.append(k, data[k]);
    ctrl = window.AbortController ? new AbortController() : null;
    return fetch('index.php?p=ai_task', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() }, signal: ctrl ? ctrl.signal : undefined }).then(function (r) {
      var ct = r.headers.get('content-type') || '';
      if (ct.indexOf('text/event-stream') < 0 || !r.body || !window.TextDecoder) return asJson(r);
      var reader = r.body.getReader(), dec = new TextDecoder(), buf = '', final = null;
      function pump() {
        return reader.read().then(function (x) {
          if (x.done) return final || { error: C.err };
          buf += dec.decode(x.value, { stream: true });
          var parts = buf.split('\n\n'); buf = parts.pop();
          parts.forEach(function (ev) {
            ev.split('\n').forEach(function (line) {
              if (line.indexOf('data:') !== 0) return;
              try { var o = JSON.parse(line.slice(5)); } catch (e) { return; }
              if (o.s != null) onDelta(null, o.s); else if (o.d != null) onDelta(o.d); else final = o;
            });
          });
          return pump();
        });
      }
      return pump();
    });
  }
  // عرض مبدئي بسيط وهو بيكتب (الـ Markdown الكامل بييجي من السيرفر في الآخر)
  function liveMd(t) {
    var esc = t.replace(/[&<>]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]; });
    return esc.split('\n').map(function (l) {
      l = l.replace(/\*\*(.+?)\*\*/g, '<b>$1</b>');
      if (/^#{1,4}\s/.test(l)) return '<p class="font-semibold text-ink-900">' + l.replace(/^#{1,4}\s/, '') + '</p>';
      if (/^\s*[-*•]\s/.test(l)) return '<p class="ps-4 relative"><span class="absolute start-0">•</span>' + l.replace(/^\s*[-*•]\s/, '') + '</p>';
      return l === '' ? '<div class="h-1"></div>' : '<p>' + l + '</p>';
    }).join('');
  }
  // حالة الانتظار: نص واضح من لحظة الإرسال حتى أول كلمة، فلا تظهر فقاعة فارغة أبدًا
  function waitHtml(st) { return '<p class="cp-st" role="status"><i></i>' + String(st || C.thinking || '').replace(/[&<>]/g, '') + '</p>'; }
  // خطوات المساعد الفعلية كما يعلنها الخادم: مسار يكتمل خطوة خطوة، ثم يُطوى فوق الرد
  function path(box, md, st) { var l = box._st = box._st || []; if (l[l.length - 1] !== st) l.push(st); if (l.length < 2) { md.innerHTML = waitHtml(st); return; } var u = md.querySelector('.cp-path'); if (!u) { md.innerHTML = '<ol class="cp-path" role="status"></ol>'; u = md.firstChild; } while (u.children.length < l.length) { var li = document.createElement('li'); li.textContent = l[u.children.length]; u.appendChild(li); } [].forEach.call(u.children, function (x, i) { x.className = i < l.length - 1 ? 'ok' : 'now'; }); }
  function how(box) { var l = (box._st || []).slice(1); if (!l.length) return; var d = document.createElement('details'), s = document.createElement('summary'), u = document.createElement('ol'); d.className = 'cp-how'; s.textContent = (C.steps || '%s').replace('%s', l.length); u.className = 'cp-path'; l.forEach(function (t) { var li = document.createElement('li'); li.className = 'ok'; li.textContent = t; u.appendChild(li); }); d.append(s, u); box.prepend(d); }
  function streamInto(box, data) {
    var text = '', raf = 0;
    box.innerHTML = '<div class="cp-md leading-relaxed space-y-1 break-words">' + waitHtml() + '</div>';
    var md = box.firstChild;
    return postStream(data, function (d, st) {
      if (st != null) { if (!text) { path(box, md, st); scroll(); } return; }
      text += d; if (!text.trim()) return;
      if (!raf) raf = requestAnimationFrame(function () { raf = 0; md.innerHTML = liveMd(text); if (window.MO) MO.tail(md); md.insertAdjacentHTML('beforeend', '<span class="cp-caret inline-block w-1.5 h-4 align-middle bg-brand-500 animate-pulse ms-0.5"></span>'); scroll(); });
    }).then(function (d) { if (raf) cancelAnimationFrame(raf); fill(box, d); return d; })
      .catch(function (e) {
        if (raf) cancelAnimationFrame(raf);
        // إيقاف من المستخدم: نسيب اللي اتكتب
        if (e && e.name === 'AbortError') { fill(box, { html: liveMd(text) + '<p class="text-[11px] text-ink-400 mt-1">- ' + (C.stopped || '') + '</p>', text: text, meta: '' }); return; }
        throw e;
      });
  }
  function el(html) { var d = document.createElement('div'); d.innerHTML = html; return d.firstElementChild; }

  function bubbleUser(html, isAction) {
    var b = el('<div class="flex justify-end"><div class="max-w-[85%] rounded-2xl rounded-ee-md px-3.5 py-2 text-sm ' + (isAction ? 'bg-ink-100 text-ink-800 border border-ink-200' : 'bg-brand-600 text-[#fff]') + '"></div></div>');
    b.firstChild.innerHTML = html; thread.appendChild(b); scroll(); return b;
  }
  function bubbleAI() {
    var b = el('<div class="flex gap-2.5"><span class="w-7 h-7 shrink-0 rounded-lg bg-gradient-to-br from-brand-600 to-cyan-500 text-[#fff] flex items-center justify-center">' + (C.spark || '') + '</span><div class="cp-ai flex-1 min-w-0 rounded-2xl rounded-ss-md bg-ink-50 border border-ink-200 px-3.5 py-2.5 text-sm text-ink-800">' + waitHtml() + '</div></div>');
    thread.appendChild(b); scroll(); return b.querySelector('.cp-ai');
  }
  function fill(box, d) {
    if (d.error) { box.className = box.className.replace('bg-ink-50 border-ink-200', 'bg-red-50 border-red-200'); box.innerHTML = '<p class="text-red-700"></p>'; box.firstChild.textContent = d.error; scroll(); return; }
    var text = d.csv != null ? d.csv : (d.text || '');
    var btn = function (cls, ic, tip) { return '<button type="button" class="' + cls + ' w-7 h-7 rounded-lg flex items-center justify-center text-ink-400 hover:text-ink-900 hover:bg-ink-200/60 transition" title="' + tip + '" aria-label="' + tip + '">' + SVG(IC[ic]) + '</button>'; };
    box.innerHTML = '<div class="cp-md leading-relaxed space-y-2 break-words"></div>'
      + '<div class="flex flex-wrap items-center gap-0.5 mt-2.5 pt-2 border-t border-ink-200/70">' + btn('cp-copy', 'copy', C.copy) + btn('cp-ins', 'ins', C.insert) + btn('cp-regen', 'regen', C.regen)
      + '<span class="ms-auto text-[10px] text-ink-400" dir="ltr"></span></div>'
      + '<div class="cp-refine flex flex-wrap gap-1.5 mt-2"></div>';
    var md = box.querySelector('.cp-md'); how(box);
    if (d.csv != null) {
      var pre = document.createElement('pre'); pre.className = 'text-xs whitespace-pre-wrap max-h-60 overflow-auto bg-white rounded-lg border border-ink-200 p-2'; pre.dir = 'auto'; pre.textContent = d.csv; md.appendChild(pre);
      var a = document.createElement('a'); a.className = 'btn-primary !py-1 !px-2.5 !text-xs'; a.textContent = C.csv + ' (' + (d.rows || 0) + ')';
      a.href = URL.createObjectURL(new Blob(['﻿' + d.csv], { type: 'text/csv;charset=utf-8' })); a.download = 'ai-posts.csv'; md.appendChild(a);
    } else md.innerHTML = d.html || '';
    box.querySelector('span[dir]').textContent = d.meta || '';
    var cp = box.querySelector('.cp-copy'), ins = box.querySelector('.cp-ins'), rg = box.querySelector('.cp-regen'), q = box.dataset.q || '', ql = box.dataset.l || '', ik = box.dataset.i || '';
    cp.onclick = function () { if (!navigator.clipboard) { toast(C.err); return; } navigator.clipboard.writeText(text).then(function () { cp.innerHTML = SVG('M5 12l5 5L20 7'); cp.classList.add('text-lime-600'); setTimeout(function () { cp.innerHTML = SVG(IC.copy); cp.classList.remove('text-lime-600'); }, 1200); }, function () { toast(C.err); }); };
    if (ik) rg.onclick = function () { insight(ik, box.dataset.x || null); }; else if (q && C.chat) rg.onclick = function () { ask(q, ql); }; else rg.remove();
    // اقتراحات تعديل سريعة على الرد
    var rf = box.querySelector('.cp-refine');
    if (C.chat && text && d.csv == null) (C.refine || []).forEach(function (r) {
      var c = document.createElement('button'); c.type = 'button'; c.className = 'rounded-full border border-ink-200 bg-white px-2.5 py-1 text-[11px] text-ink-600 hover:border-brand-300 hover:text-brand-700 hover:bg-brand-50 transition';
      c.textContent = r[0]; c.onclick = function () { ask(r[1], r[0]); }; rf.appendChild(c);
    });
    if (C.chat && text && d.csv == null && !d.act && window.MO && MO.pointIn) { MO.pointIn(box, rf, !!box.dataset.w); delete box.dataset.w; }
    // أحدث رد بس اللي يظهر تحته الاقتراحات
    thread.querySelectorAll('.cp-refine').forEach(function (x) { if (x !== rf) x.innerHTML = ''; });
    if (d.act) { rf.innerHTML = ''; if (rg) rg.remove(); ins.remove(); ins = null; actCard(box, d.act); }
    if (!ins) {} else if (!lastField || !document.body.contains(lastField)) ins.remove();
    else ins.onclick = function () { // عند المؤشر: ما كتبه العضو يبقى
      if (lastField.value && lastField.setRangeText) { var a0 = lastField.selectionStart, b0 = lastField.selectionEnd, v0 = lastField.value, pre = a0 && !/\s$/.test(v0.slice(0, a0)) ? (lastField.tagName === 'TEXTAREA' ? '\n' : ' ') : ''; lastField.setRangeText(pre + text, a0, b0, 'end'); } else lastField.value = text; lastField.dispatchEvent(new Event('input', { bubbles: true })); lastField.focus(); lastField.classList.add('ring-4', 'ring-brand-500/20'); setTimeout(function () { lastField.classList.remove('ring-4', 'ring-brand-500/20'); }, 1200); };
    scroll();
  }
  // بطاقة عملية تحذف أو تنشر أو ترسل أو تصرف: لا تُنفّذ إلا بضغطة هنا
  function actCard(box, a) {
    var c = el('<div class="mt-3 rounded-xl border border-ink-200 bg-white p-3" role="group"><b class="block text-sm text-ink-900 break-words"></b><dl class="mt-2 space-y-1.5 text-xs max-h-72 overflow-y-auto"></dl><div class="flex flex-wrap gap-2 mt-3"><button type="button" data-y></button><button type="button" data-n class="btn-ghost !py-1.5 !text-xs"></button></div></div>'), dl = c.querySelector('dl'), y = c.querySelector('[data-y]'), n = c.querySelector('[data-n]');
    c.querySelector('b').textContent = a.label || ''; c.setAttribute('aria-label', a.label || '');
    (a.rows || []).forEach(function (r) { var w = el('<div><dt class="text-ink-500"></dt><dd class="text-ink-900 break-words whitespace-pre-wrap" dir="auto"></dd></div>'); w.firstChild.textContent = r[0]; w.lastChild.textContent = r[1]; dl.appendChild(w); });
    y.className = (a.red ? 'btn-danger' : 'btn-primary') + ' !py-1.5 !text-xs'; y.textContent = C.actYes; n.textContent = C.actNo;
    function go(yes) { if (busy) return; setBusy(true); y.disabled = n.disabled = true; y.textContent = yes ? C.actRun : C.actYes;
      post({ task: 'chat_do', id: a.id, yes: yes ? 1 : 0 }).then(must).then(function (d) { c.remove(); fill(bubbleAI(), d); }).catch(function (e) { c.remove(); fill(bubbleAI(), { error: e.message || C.err }); }).finally(function () { setBusy(false); }); }
    y.onclick = function () { go(true); }; n.onclick = function () { go(false); }; box.appendChild(c); scroll();
  }
  function welcome() {
    if (thread.children.length) return;
    var w = el('<div class="cp-welcome text-center pt-6"><div class="mx-auto w-14 h-14 rounded-2xl bg-gradient-to-br from-brand-600 via-cyan-500 to-lime-400 text-[#fff] flex items-center justify-center shadow-lg shadow-brand-600/25">' + (C.sparkBig || '') + '</div><p class="mt-3 font-medium text-ink-900"></p><p class="text-xs text-ink-500 mt-1"></p><div class="cp-samples mt-4 space-y-2 text-start"></div></div>');
    w.querySelector('p').textContent = C.hi; w.querySelectorAll('p')[1].textContent = C.hiSub;
    (C.samples || []).forEach(function (s) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm text-ink-700 hover:border-brand-300 hover:bg-brand-50 transition text-start'; b.textContent = s;
      b.onclick = function () { ask(s); }; w.querySelector('.cp-samples').appendChild(b);
    });
    thread.appendChild(w);
  }
  function clearWelcome() { var w = thread.querySelector('.cp-welcome'); if (w) w.remove(); }

  function draw(items) {
    var last = null;
    (items || []).forEach(function (h) {
      if (h.role === 'user') { bubbleUser(h.html, !!h.label); last = h.label ? null : el('<div>' + h.html + '</div>').innerText; if (last) lastQ = last; }
      else { var box = bubbleAI(); if (last) box.dataset.q = last; fill(box, { html: h.html, text: (el('<div>' + h.html + '</div>').innerText), meta: h.meta === '-' ? '' : h.meta, act: h.act }); }
    });
    if (!thread.children.length) welcome(); scroll(true);
  }
  function load() {
    if (loaded) return; loaded = true;
    if (!C.chat) { welcome(); return; }
    post({ task: 'chat_log' }).then(must).then(function (d) { if (!thread.children.length) draw(d.items); }).catch(function () { loaded = false; if (!thread.children.length) welcome(); }); // يعاد التحميل عند الفتح التالي
  }
  function setBusy(on) {
    busy = on;
    if (send) { send.innerHTML = SVG(on ? IC.stop : IC.send, 'w-4 h-4' + (on ? '' : ' rtl:-scale-x-100')); send.classList.toggle('bg-ink-900', on); send.classList.toggle('bg-brand-600', !on); send.title = on ? C.stop : ''; }
  }
  function ask(q, label) {
    q = (q || '').trim(); if (!q || busy) return;
    clearWelcome(); setBusy(true); stick = true;
    bubbleUser((label || q).replace(/[&<>]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]; }).replace(/\n/g, '<br>'), !!label);
    lastQ = label ? lastQ : q;
    var box = bubbleAI(), withPage = document.getElementById('cp-page');
    box.dataset.q = q; if (label) box.dataset.l = label;
    var data = { task: 'chat', message: q, page_title: C.title, page_key: C.pl ? C.pl.k : '' };
    if (withPage && withPage.checked) data.page = pageText();
    if (window.MO && MO.asksWhere && MO.asksWhere(q)) { data.ctl = MO.controls(); box.dataset.w = 1; } // أسماء الأزرار فقط حين يسأل عن مكان شيء
    streamInto(box, data).catch(function () { fill(box, { error: C.err }); })
      .finally(function () { setBusy(false); ctrl = null; tell(box); });
  }
  function insight(key, extra) {
    var it = I[key]; if (!it || busy) return;
    clearWelcome();
    if (it.input && extra == null) {
      // أمر محتاج مدخلات: كارت صغير جوه المحادثة
      var card = el('<div class="rounded-2xl border border-brand-200 bg-brand-50/50 p-3"><div class="text-sm font-medium text-ink-900 mb-2"></div><textarea rows="3" class="input !mt-0 text-sm"></textarea><div class="flex justify-end gap-2 mt-2"><button type="button" class="cp-x btn-ghost !py-1 !px-2.5 !text-xs">✕</button><button type="button" class="cp-run btn-primary !py-1 !px-3 !text-xs"></button></div></div>');
      var hd = card.querySelector('div'); hd.className += ' flex items-center gap-2 text-brand-700'; hd.innerHTML = it.icon; hd.appendChild(document.createTextNode(it.label)); var ta = card.querySelector('textarea'); ta.placeholder = it.input; card.querySelector('.cp-run').textContent = C.run;
      card.querySelector('.cp-x').onclick = function () { card.remove(); welcome(); };
      card.querySelector('.cp-run').onclick = function () { if (!ta.value.trim()) { ta.focus(); return; } card.remove(); insight(key, ta.value); };
      thread.appendChild(card); scroll(); ta.focus(); return;
    }
    setBusy(true); stick = true;
    var lbl = document.createElement('span'); lbl.textContent = it.label;
    bubbleUser('<span class="inline-flex items-center gap-1.5 align-middle">' + it.icon + lbl.outerHTML + '</span>' + (extra ? '<div class="text-xs opacity-75 mt-1 line-clamp-2"></div>' : ''), true);
    if (extra) thread.lastChild.querySelector('.line-clamp-2').textContent = extra;
    var box = bubbleAI(), data = { task: 'insight', insight: key, text: extra || '' };
    box.dataset.i = key; if (extra) box.dataset.x = extra;
    if (it.page) data.page = pageText();
    if (it.csv && window.AbortController) ctrl = new AbortController();
    (it.csv ? post(data, ctrl ? ctrl.signal : undefined).then(function (d) { fill(box, d); }) : streamInto(box, data)).catch(function (e) { fill(box, { error: e && e.name === 'AbortError' ? C.stopped : C.err }); }).finally(function () { setBusy(false); ctrl = null; tell(box); });
  }

  // من فتح اللوحة يستعيد التركيز عند إغلاقها، وما تحتها على الجوال خارج التنقل
  var opener = null, small = window.matchMedia ? matchMedia('(max-width:1023px)') : { matches: false };
  function cover() { if (main) main.inert = small.matches && isOpen(); }
  if (small.addEventListener) small.addEventListener('change', cover);
  // إعلان واحد بعد اكتمال الرد، لا مع كل كلمة
  var live = el('<span class="sr-only" role="status"></span>'); panel.appendChild(live);
  function tell(box) { live.textContent = ''; setTimeout(function () { live.textContent = (box.innerText || '').replace(/\s+/g, ' ').trim().slice(0, 700); }, 80); }
  C.hide = function () { setOpen(false); };
  // «أنجزها لي»: يُحمَّل ملفه عند الضغط، أو لإكمال ما بدأه في الصفحة السابقة
  function pilot(f) { if (window.Pilot) return f && f(); if (C.pl.cr && !window.PilotCrew && !pilot.t) { pilot.t = 1; var y = document.createElement('script'); y.src = C.pl.cr.src; y.onload = y.onerror = function () { pilot(f); }; document.head.appendChild(y); return; } var x = document.createElement('script'); x.src = C.plSrc; x.onload = function () { if (f) f(); }; x.onerror = function () { x.remove(); if (pg) pg.classList.remove('wait'); send.disabled = false; toast(C.err); }; document.head.appendChild(x); }
  // «أنجزها لي»: زر ثابت أسفل منتصف الشاشة، يتسع إلى خانة كتابة مكانه، ثم ينفّذ المساعد في الصفحة
  var pg = document.getElementById('pg');
  if (pg) (function () {
    var b = pg.querySelector('.pg-b'), f = pg.querySelector('.pg-f'), i = pg.querySelector('input'), tm;
    var X = document.getElementById('pg-x'), E = X.querySelector('.pg-e'), ex = JSON.parse(pg.dataset.ex || '[]'), calm = matchMedia('(prefers-reduced-motion:reduce)').matches, tw, seq = 0, open = false, H = pg.querySelector('.pg-h'), R = pg.querySelector('.pg-r'), off = false, pos = null, drag = null, moved = false;
    try { off = localStorage.getItem('pg-off') === '1'; pos = (localStorage.getItem('pg-pos') || '').split(',').map(Number); if (pos.length !== 2 || !isFinite(pos[0] + pos[1])) pos = null; } catch (e) { /* التخزين مغلق */ }
    // لحظة الفتح: شرارات تتجمع من أطراف الشاشة في الزر، ثم موجات ضوء تنطلق منه، ويبقى وهج هادئ خلف الشريط
    var W;
    // الجوال: لوحة المفاتيح تغطي أسفل الشاشة، فتنتقل خانة الكتابة إلى أعلى الجزء الظاهر والأمثلة تحتها
    var touch = matchMedia('(pointer:coarse)').matches, vv = window.visualViewport;
    function top() { if (!touch || !open) return; pg.style.bottom = 'auto'; pg.style.top = ((vv ? vv.offsetTop : 0) + 12) + 'px'; pg.style.setProperty('--vh', (vv ? vv.height : innerHeight) + 'px'); }
    if (vv && touch) ['resize', 'scroll'].forEach(function (n) { vv.addEventListener(n, top); });
    function wow() {
      if (W) W.remove(); W = document.createElement('div'); W.className = 'pg-w'; W.setAttribute('aria-hidden', 'true'); W.innerHTML = '<i class="au"></i><i class="au b"></i>'; W.onclick = function () { wide(false); }; document.body.appendChild(W); if (calm || !W.animate) return;
      var r = pg.getBoundingClientRect(), cx = r.left + r.width / 2, cy = r.top + r.height / 2, me = W, col = ['#0cd273', '#c9ff5c', '#22d3ee', '#fff'];
      function dot(k, z) { var d = document.createElement('i'); d.className = 'sp'; d.style.cssText = 'left:' + cx + 'px;top:' + cy + 'px;width:' + z + 'px;height:' + z + 'px;background:' + col[k % 4]; me.appendChild(d); return d; }
      function fly(d, fr, t) { d.animate(fr, t).onfinish = function () { d.remove(); }; }
      var R = Math.min(innerWidth, 900) * .55, N = innerWidth < 700 ? 16 : 28;
      for (var k = 0; k < N; k++) { var g = Math.PI + Math.PI * (k + Math.random()) / N, q = R * (.6 + Math.random() * .5); fly(dot(k, 4 + Math.random() * 5), [{ transform: 'translate(' + Math.cos(g) * q + 'px,' + Math.sin(g) * q + 'px) scale(.2)', opacity: 0 }, { opacity: 1, offset: .35 }, { transform: 'translate(0,0) scale(1)', opacity: .9 }], { duration: 380 + Math.random() * 120, easing: 'cubic-bezier(.6,0,.9,.4)', fill: 'both' }); }
      for (k = 0; k < 3; k++) { var o = document.createElement('i'); o.className = 'rg'; o.style.cssText = 'left:' + cx + 'px;top:' + cy + 'px'; me.appendChild(o); fly(o, [{ transform: 'translate(-50%,-50%) scale(.05)', opacity: .95 }, { transform: 'translate(-50%,-50%) scale(1)', opacity: 0 }], { duration: 1100, delay: 420 + k * 150, easing: 'cubic-bezier(.1,.7,.3,1)', fill: 'both' }); }
      for (k = 0; k < N; k++) { g = Math.PI * 1.05 + Math.PI * .9 * (k + Math.random()) / N; q = 120 + Math.random() * 260; var x = Math.cos(g) * q * 1.5, y = Math.sin(g) * q; fly(dot(k + 1, 3 + Math.random() * 6), [{ transform: 'translate(0,0) scale(1.2)', opacity: 0 }, { opacity: 1, offset: .08 }, { transform: 'translate(' + x + 'px,' + y + 'px) scale(1)', opacity: 1, offset: .6 }, { transform: 'translate(' + x * 1.1 + 'px,' + (y + 60) + 'px) scale(0)', opacity: 0 }], { duration: 1000 + Math.random() * 500, delay: 430, easing: 'cubic-bezier(.1,.7,.3,1)', fill: 'both' }); }
    }
    function dim() { var o = W; W = null; if (!o) return; o.classList.add('off'); setTimeout(function () { o.remove(); }, 300); }
    // الزر يتمدد إلى شريط الكتابة من منتصفه، ويعود بالحركة نفسها
    function morph(back) { if (calm || !f.animate) return null; var w = f.offsetWidth, c = Math.max(0, (w - 140) / 2), a = [{ clipPath: 'inset(0 ' + c + 'px round 99px)' }, { clipPath: 'inset(0 0px round 99px)' }]; return f.animate(back ? a.reverse() : a, { duration: back ? 200 : 520, delay: back ? 0 : 330, easing: back ? 'ease-in' : 'cubic-bezier(.2,1.25,.35,1)', fill: back ? 'forwards' : 'backwards' }); }
    function wide(on) {
      if (open === on) return; open = on; b.setAttribute('aria-expanded', on ? 'true' : 'false'); ghost(on);
      if (on) { f.getAnimations && f.getAnimations().forEach(function (a) { a.cancel(); }); line = ''; lines(); f.hidden = X.hidden = false; pg.style.bottom = ''; spot(); pg.classList.add('on'); wow(); if (touch) { pg.classList.add('tp'); top(); } i.focus({ preventScroll: true }); place(); morph(false); return; }
      dim(); pg.classList.remove('on'); X.hidden = true; var a = morph(true), end = function () { if (open) return; f.hidden = true; pg.classList.remove('tp'); pg.style.top = pg.style.bottom = ''; spot(); place(); if (a) a.cancel(); }; if (a) a.onfinish = end; else end();
    }
    // المثال يُكتب حرفًا حرفًا في الخانة الفارغة، ثم يأتي الذي بعده
    function ghost(on) {
      clearTimeout(tw); i.placeholder = C.pl.hint; if (!on || calm || !ex.length) return; var k = 0, n = 0, dir = 1;
      (function step() { if (!open) return; var t = ex[k % ex.length]; if (i.value) { tw = setTimeout(step, 600); return; } n += dir; i.placeholder = t.slice(0, Math.max(1, n)); var d = dir > 0 ? 45 : 18; if (n >= t.length && dir > 0) { dir = -1; d = 1900; } else if (n <= 0) { dir = 1; n = 0; k++; if (k >= ex.length * 2) { i.placeholder = C.pl.hint; return; } d = 250; } tw = setTimeout(step, d); })();
    }
    function fill(t) { var me = ++seq, n = 0; i.focus({ preventScroll: true }); if (calm) { i.value = t; pg.classList.add('go'); return; } (function s() { if (me !== seq || !open) return; n += 2; i.value = t.slice(0, n); pg.classList.add('go'); if (n < t.length) setTimeout(s, 16); })(); }
    ex.forEach(function (t, k) { var c = document.createElement('button'); c.type = 'button'; c.dir = 'auto'; c.textContent = t; c.style.setProperty('--k', k); c.onclick = function () { fill(t); }; E.appendChild(c); });
    // خطوط العمل الجاهزة وما توقف منها. «من فكرة إلى منشور» ينتظر موضوعه في الخانة، وما عداه يبدأ فورًا
    var FL = C.pl.cr, line = '', fb = document.createElement('div'), LA = { post: [4, 0, 1], rfq: [4, 5, 6], quote: [7, 5, 6], week: [3, 0] };
    function run(id, q) { pg.classList.add('wait'); pilot(function () { pg.classList.remove('wait', 'go'); if (Pilot.on()) return; i.value = ''; line = ''; wide(false); if (id === 'back') Pilot.back(); else Pilot.flow(id, q); }); }
    function lines() {
      fb.innerHTML = ''; if (!FL || !FL.fl.length) return; var old = null; try { old = JSON.parse(localStorage.getItem(FL.id) || 'null'); } catch (e) { /* التخزين مغلق */ }
      if (old && Date.now() - old.t < 864e5) { var r = document.createElement('button'); r.type = 'button'; r.className = 'rs'; r.textContent = FL.bk; r.onclick = function () { run('back'); }; fb.appendChild(r); }
      FL.fl.forEach(function (k) { var c = document.createElement('button'), s = document.createElement('span'); c.type = 'button'; c.setAttribute('aria-pressed', 'false'); LA[k].forEach(function (n) { var a = document.createElement('i'); a.style.cssText = 'background-image:url(' + FL.img + ');background-position:' + n * 100 / 7 + '% 0'; s.appendChild(a); }); c.append(s, document.createTextNode(FL.fn[k])); c.onclick = function () { if (k !== 'post') return run(k, ''); line = line ? '' : 'post'; c.setAttribute('aria-pressed', !!line); seq++; clearTimeout(tw); pg.classList.toggle('go', !!line || !!i.value.trim()); i.placeholder = line ? FL.fp : C.pl.hint; i.focus({ preventScroll: true }); }; fb.appendChild(c); });
    }
    if (FL && FL.fl.length) { fb.className = 'pg-fl'; fb.setAttribute('role', 'group'); fb.setAttribute('aria-label', FL.flt); X.insertBefore(fb, E); var lk = document.createElement('link'); lk.rel = 'stylesheet'; lk.href = FL.css; document.head.appendChild(lk); }
    i.addEventListener('input', function () { seq++; pg.classList.toggle('go', !!i.value.trim()); });
    // الضوء والمؤشر يتبعان الفأرة
    pg.addEventListener('pointermove', function (e) { if (calm || e.pointerType === 'touch') return; var r = pg.getBoundingClientRect(), x = e.clientX - r.left, y = e.clientY - r.top; pg.style.setProperty('--mx', x + 'px'); pg.style.setProperty('--my', y + 'px'); pg.style.setProperty('--tx', ((x / r.width - .5) * 6).toFixed(1) + 'px'); pg.style.setProperty('--ty', ((y / r.height - .5) * 6).toFixed(1) + 'px'); });
    pg.addEventListener('pointerleave', function () { pg.style.setProperty('--tx', '0px'); pg.style.setProperty('--ty', '0px'); });
    // يرتفع فوق أي شريط ثابت أو زر تحته، فلا يغطي شيئًا يُضغط
    function place() {
      if (pg.classList.contains('tp')) return top();
      document.documentElement.classList.toggle('pg-p', document.documentElement.scrollHeight > innerHeight + 4); pg.style.bottom = '';
      if (open || off || pos) return spot(); pg.style.left = '';
      if (!pg.offsetWidth) return;
      for (var n = 0, up = 0; n < 5; n++) {
        var r = pg.getBoundingClientRect(), hit = 0; pg.style.visibility = 'hidden';
        [r.left + 4, r.left + r.width / 2, r.right - 4].forEach(function (x) { [r.top + 3, r.top + r.height / 2, r.bottom - 3].forEach(function (y) { var e = document.elementFromPoint(x, y), list = false; for (var a = e; a && a !== document.body; a = a.parentElement) if (a.scrollHeight > a.clientHeight + 20 && /auto|scroll/.test(getComputedStyle(a).overflowY)) { list = true; if (a.tagName !== 'TEXTAREA' && a.clientHeight > 200 && !a.dataset.pgp) { a.dataset.pgp = 1; a.style.paddingBottom = '72px'; } break; } for (var q = e; q && q !== document.body && q.id !== 'main'; q = q.parentElement) { var ps = getComputedStyle(q).position, z = q.getBoundingClientRect(); if ((ps === 'fixed' || ps === 'sticky') && z.height < 160 && z.bottom > innerHeight - 40 || !list && !document.documentElement.classList.contains('pg-p') && q.matches('button,a,input,textarea,select,[contenteditable]') && z.height < 200) { hit = Math.max(hit, innerHeight - z.top + 8); break; } } }); });
        pg.style.visibility = ''; if (!hit || hit > innerHeight * .5) break; up = Math.max(hit, up + 8); pg.style.bottom = up + 'px';
      }
      if (up > 200) pg.style.bottom = '';
    }
    // السحب إلى أي مكان، والإخفاء إلى مقبض صغير أسفل الشاشة. المكان محفوظ لهذا المتصفح، وتقريبه من وسط الأسفل يعيده إلى مكانه
    function keep(k, v) { try { if (v == null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) { /* التخزين مغلق */ } }
    function spot() {
      b.hidden = open || off; H.hidden = open || off; R.hidden = open || !off; pg.classList.toggle('mini', off && !open);
      if (open) { pg.style.left = ''; return; } var w = (off ? R : b).offsetWidth / 2 + 8, x = pos ? Math.min(innerWidth - w, Math.max(w, pos[0] * innerWidth)) : null;
      pg.style.left = x == null ? '' : x + 'px'; pg.style.bottom = off ? '0px' : pos ? Math.min(innerHeight - b.offsetHeight - 72, Math.max(8, pos[1] * innerHeight)) + 'px' : '';
    }
    function home() { pos = null; keep('pg-pos'); pg.style.left = pg.style.bottom = ''; }
    function later() { clearTimeout(tm); tm = setTimeout(place, 250); }
    b.addEventListener('pointerdown', function (e) { if (e.button) return; var r = b.getBoundingClientRect(); drag = { x: e.clientX, y: e.clientY, cx: r.left + r.width / 2, bt: innerHeight - r.bottom, on: 0 }; b.setPointerCapture(e.pointerId); });
    b.addEventListener('pointermove', function (e) { if (!drag) return; var dx = e.clientX - drag.x, dy = e.clientY - drag.y; if (!drag.on && Math.hypot(dx, dy) < 7) return; drag.on = 1; pg.classList.add('mv'); pos = [(drag.cx + dx) / innerWidth, (drag.bt - dy) / innerHeight]; spot(); });
    ['pointerup', 'pointercancel'].forEach(function (n) { b.addEventListener(n, function () { var d = drag; drag = null; pg.classList.remove('mv'); if (!d || !d.on) return; moved = true; setTimeout(function () { moved = false; }, 60); if (Math.abs(pos[0] * innerWidth - innerWidth / 2) < 46 && pos[1] * innerHeight < 46) { home(); place(); } else keep('pg-pos', pos.join()); }); });
    b.addEventListener('keydown', function (e) { var m = { ArrowLeft: [-24, 0], ArrowRight: [24, 0], ArrowUp: [0, 24], ArrowDown: [0, -24] }[e.key]; if (!m) return; e.preventDefault(); var r = b.getBoundingClientRect(); pos = [(r.left + r.width / 2 + m[0]) / innerWidth, (innerHeight - r.bottom + m[1]) / innerHeight]; spot(); keep('pg-pos', pos.join()); });
    H.onclick = function () { off = true; keep('pg-off', 1); spot(); R.focus({ preventScroll: true }); }; R.onclick = function () { off = false; keep('pg-off'); place(); spot(); b.focus({ preventScroll: true }); };
    i.addEventListener('paste', function (e) { var t = (e.clipboardData || {}).getData ? e.clipboardData.getData('text') : ''; if (/\n/.test(t)) { e.preventDefault(); document.execCommand('insertText', false, t.trim().split(/\s*\n\s*/).join('؛ ')); } });
    b.onclick = function () { if (!moved) wide(true); }; i.onkeydown = function (e) { if (e.key === 'Escape') { e.stopPropagation(); wide(false); b.focus(); } };
    pg.addEventListener('focusout', function () { setTimeout(function () { if (!pg.contains(document.activeElement) && !i.value.trim()) wide(false); }, 150); });
    pg.addEventListener('submit', function (e) { e.preventDefault(); var q = i.value.trim(); seq++; if (line) return run(line, q); if (!q) { i.focus(); if (!calm && f.animate) f.animate([{ transform: 'none' }, { transform: 'translateX(-7px)' }, { transform: 'translateX(7px)' }, { transform: 'translateX(-4px)' }, { transform: 'none' }], 320); return; } pg.classList.add('wait'); pilot(function () { pg.classList.remove('wait', 'go'); if (Pilot.on()) return; i.value = ''; wide(false); Pilot.go(q); }); });
    spot(); place(); setTimeout(place, 1200); addEventListener('resize', later); addEventListener('scroll', later, { passive: true }); document.addEventListener('click', later);
    try { if (sessionStorage.getItem('pilot')) pilot(); } catch (e) {}
  })();
  function setOpen(on) {
    if (!on && window.VoiceCall) VoiceCall.close(); if (on && mic && C.vl) vlLoad();
    if (on && !isOpen()) opener = document.activeElement; var inside = panel.contains(document.activeElement);
    panel.classList.toggle('translate-x-full', !on); panel.classList.toggle('rtl:-translate-x-full', !on);
    panel.classList.toggle('opacity-0', !on); panel.classList.toggle('pointer-events-none', !on); panel.inert = !on; panel.setAttribute('aria-hidden', on ? 'false' : 'true'); /* مقفول: مايخدش تركيز الكيبورد */
    // العمود كله زرار: بيختفي لما الشات يتفتح ويرجع لما يتقفل
    var rail = document.getElementById('cp-rail');
    if (rail) { rail.classList.toggle('lg:flex', !on); }
    if (main) { main.classList.toggle('lg:pe-[26rem]', on && !wide); main.classList.toggle('lg:pe-14', !on && !!rail); }
    document.querySelectorAll('.cp-spark').forEach(function (b) { b.classList.toggle('ring-4', on); b.classList.toggle('ring-brand-500/25', on); });
    store.set('cp-open', on ? '1' : ''); cover();
    if (!on && inside) { var bk = opener && opener !== document.body && opener.isConnected && opener.offsetWidth ? opener : rail && rail.offsetWidth ? rail : document.querySelector('.cp-spark'); if (bk) bk.focus({ preventScroll: true }); }
    if (on) { if (C.ai) load(); setTimeout(function () { if (input && innerWidth >= 1024 && !input.closest('.hidden')) input.focus(); }, 300); }
  }
  function isOpen() { return !panel.classList.contains('pointer-events-none'); }
  function setWide(w) {
    wide = w; store.set('cp-wide', w ? '1' : '');
    panel.classList.toggle('lg:w-auto', w); panel.classList.toggle('lg:start-64', w); panel.classList.toggle('sm:w-[26rem]', !w);
    if (main) main.classList.toggle('lg:pe-[29.5rem]', isOpen() && !w);
  }

  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-cp-toggle]')) { setOpen(!isOpen()); return; }
    var ins = e.target.closest('[data-cp-insight]'); if (ins) { if (!isOpen()) setOpen(true); insight(ins.dataset.cpInsight); }
  });
  // المحادثات السابقة: قائمة داخل اللوحة، تفتح أي محادثة أو تحذفها
  var hb = document.getElementById('cp-hist');
  if (hb) hb.onclick = function () {
    var ov = panel.querySelector('.cp-hov'); if (ov) { ov.remove(); return; }
    ov = document.createElement('div'); ov.className = 'cp-hov';
    ov.innerHTML = '<div class="cp-hh"><b>' + (C.histT || '') + '</b><button type="button" data-hx>' + (C.histBack || '') + '</button></div><div class="cp-hl"><div class="nt-sk"></div><div class="nt-sk"></div></div>';
    panel.appendChild(ov);
    function esc(x) { return String(x == null ? '' : x).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    post({ task: 'chat_list' }).then(must).then(function (d) {
      var L = ov.querySelector('.cp-hl'), it = d.items || [];
      L.innerHTML = it.length ? it.map(function (c) { return '<div role="button" tabindex="0" class="cp-hi' + (c.cur ? ' on' : '') + '" data-hid="' + c.id + '"><span><b>' + esc(c.title) + '</b><small>' + esc(c.when) + ' · ' + c.n + '</small></span><button type="button" data-hdel="' + c.id + '" aria-label="' + esc(C.histDel) + '">×</button></div>'; }).join('') : '<p class="cp-he">' + esc(C.histEmpty) + '</p>';
    }).catch(function (e) { ov.querySelector('.cp-hl').innerHTML = '<p class="cp-he">' + esc(e.message || C.err) + '</p>'; });
    ov.addEventListener('keydown', function (e) { if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('[data-hid]')) { e.preventDefault(); e.target.click(); } if (e.key === 'Escape') { e.stopPropagation(); ov.remove(); hb.focus(); } });
    ov.addEventListener('click', function (e) {
      if (e.target.closest('[data-hx]')) return ov.remove();
      var del = e.target.closest('[data-hdel]');
      if (del) { e.stopPropagation(); (window.fxAsk ? fxAsk(C.histDel, { danger: true }) : Promise.resolve(confirm(C.histDel))).then(function (ok) { if (!ok) return; var row = del.closest('.cp-hi'), wasCur = row.classList.contains('on'); post({ task: 'chat_del', id: del.dataset.hdel }).then(must).then(function () { row.remove(); if (wasCur) { thread.innerHTML = ''; welcome(); } }).catch(function (e) { toast(e.message || C.err); }); }); return; }
      var row = e.target.closest('[data-hid]'); if (!row || busy) return;
      post({ task: 'chat_open', id: row.dataset.hid }).then(must).then(function (d) {
        thread.innerHTML = ''; ov.remove(); draw(d.items);
      }).catch(function (e) { toast(e.message || C.err); });
    });
  };
  document.getElementById('cp-wide').onclick = function () { setWide(!wide); };
  document.getElementById('cp-clear').onclick = function () { (window.fxAsk ? fxAsk(C.confirmClear, { danger: true }) : Promise.resolve(confirm(C.confirmClear))).then(function (ok) { if (!ok) return; if (ctrl) ctrl.abort(); post({ task: 'chat_clear' }).then(must).then(function () { thread.innerHTML = ''; lastQ = ''; welcome(); }).catch(function (e) { toast(e.message || C.err); }); });
  };
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && (e.key === 'j' || e.key === 'J' || e.code === 'KeyJ' && !/^[a-z]$/i.test(e.key))) { e.preventDefault(); setOpen(!isOpen()); }
    if (e.key === 'Escape' && isOpen() && !document.querySelector('dialog[open]')) setOpen(false);
  });
  if (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (busy) { if (ctrl) ctrl.abort(); return; } // زرار الإرسال بيبقى إيقاف وهو بيكتب
      var q = input.value; if (slash.open && slash.run()) return; input.value = ''; input.style.height = ''; keepDraft(); ask(q);
    });
    input.addEventListener('keydown', function (e) {
      if (slash.open && slash.key(e)) return;
      if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit(); }
      if (e.key === 'ArrowUp' && !input.value && lastQ) { e.preventDefault(); input.value = lastQ; }
    });
    // سؤال لم يُرسل يبقى عند الانتقال إلى صفحة أخرى، لكل مستخدم وشركة، حتى يُغلق التبويب
    var DK = 'cpd|' + ((document.querySelector('meta[name=ws-id]') || {}).content || '0') + '|' + ((window.CK || {}).uid || 0);
    function keepDraft() { try { if (input.value.trim()) sessionStorage.setItem(DK, input.value.slice(0, 2000)); else sessionStorage.removeItem(DK); } catch (e) {} }
    try { if (!input.value) input.value = sessionStorage.getItem(DK) || ''; } catch (e) {}
    input.addEventListener('input', keepDraft);
    input.addEventListener('input', function () { slash.update(); });
    input.addEventListener('input', function () { input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight, 160) + 'px'; });
  }
  // قايمة "/" للأوامر
  var slash = (function () {
    var box = document.createElement('div'), items = [], idx = 0, api = { open: false };
    box.className = 'hidden absolute bottom-full mb-2 inset-x-0 max-h-72 overflow-y-auto rounded-2xl border border-ink-200 bg-white shadow-2xl p-1.5 z-20';
    if (form) { form.style.position = 'relative'; form.appendChild(box); }
    function all() {
      var out = Object.keys(I).filter(function (k) { return (C.page || []).indexOf(k) > -1; }).map(function (k) { return { label: I[k].label, icon: I[k].icon, run: function () { insight(k); } }; });
      (C.cmds || []).forEach(function (c) { out.push({ label: c[0], icon: SVG(c[2] || IC.send, 'w-4 h-4'), run: function () { if (c[1] === 'clear') document.getElementById('cp-clear').click(); else if (c[1] === 'page') { var x = document.getElementById('cp-page'); x.checked = !x.checked; } else if (c[1] === 'wide') setWide(!wide); else ask(c[1], c[0]); } }); });
      return out;
    }
    function render() {
      box.innerHTML = '';
      items.forEach(function (it, i) {
        var b = document.createElement('button'); b.type = 'button'; b.className = 'w-full flex items-center gap-2.5 rounded-xl px-3 py-2 text-sm text-start ' + (i === idx ? 'bg-brand-50 text-brand-700' : 'text-ink-700 hover:bg-ink-100');
        b.innerHTML = it.icon; b.appendChild(document.createTextNode(it.label)); b.onmousedown = function (e) { e.preventDefault(); idx = i; api.run(); }; box.appendChild(b);
      });
      var on = box.children[idx]; if (on) on.scrollIntoView({ block: 'nearest' });
    }
    api.update = function () {
      var v = input.value;
      if (v.charAt(0) !== '/' || v.indexOf('\n') > -1) { box.classList.add('hidden'); api.open = false; return; }
      var q = v.slice(1).toLowerCase(); items = all().filter(function (it) { return !q || it.label.toLowerCase().indexOf(q) > -1; }); idx = 0;
      api.open = items.length > 0; box.classList.toggle('hidden', !api.open); render();
    };
    api.key = function (e) {
      if (e.key === 'ArrowDown') { idx = (idx + 1) % items.length; render(); e.preventDefault(); return true; }
      if (e.key === 'ArrowUp') { idx = (idx - 1 + items.length) % items.length; render(); e.preventDefault(); return true; }
      if (e.key === 'Escape') { input.value = ''; api.update(); e.preventDefault(); e.stopPropagation(); return true; }
      if (e.key === 'Enter' || e.key === 'Tab') { e.preventDefault(); api.run(); return true; }
      return false;
    };
    api.run = function () { var it = items[idx]; input.value = ''; input.style.height = ''; api.update(); if (it) it.run(); return !!it; };
    return api;
  })();

  // المكالمة الصوتية: ملفها يُحمَّل عند فتح اللوحة، فتبدأ مع الضغطة نفسها كما يشترط الآيفون
  var mic = document.getElementById('cp-mic'), vlF = null;
  function vlLoad(f) { if (window.VoiceCall) return f && f(); if (f) vlF = f; if (vlLoad.on) return; vlLoad.on = 1; var x = document.createElement('script'); x.src = C.vlSrc; x.onload = function () { if (vlF) vlF(); vlF = null; }; x.onerror = function () { vlLoad.on = 0; x.remove(); if (vlF) toast(C.err); vlF = null; }; document.head.appendChild(x); }
  if (mic && C.vl) {
    mic.classList.remove('hidden');
    mic.onclick = function () { if (busy) return; vlLoad(function () { VoiceCall.open({ panel: panel, w: C.vl, title: C.title, post: post, raw: function (d, sig) { var f = new FormData(); for (var k in d) f.append(k, d[k]); return fetch('index.php?p=ai_task', { method: 'POST', body: f, headers: { 'X-CSRF-Token': csrf() }, signal: sig }); }, chat: postStream, abort: function () { if (ctrl) ctrl.abort(); }, back: function () { mic.focus(); },
      log: function (l) { if (!l.length) return; clearWelcome(); stick = true; l.forEach(function (x) { var h = x.t.replace(/[&<>]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]; }); if (x.r === 'u') bubbleUser(h); else fill(bubbleAI(), { html: '<p>' + h + '</p>', text: x.t, meta: '' }); }); scroll(); },
      card: function (d) { clearWelcome(); stick = true; fill(bubbleAI(), d); } }); }); };
    if (isOpen()) vlLoad();
  }

  // سحب حافة اللوحة لتغيير عرضها
  var grip = document.getElementById('cp-grip'), cpW = parseInt(store.get('cp-w') || '0', 10) || 416;
  function applyW() {
    if (innerWidth < 1024 || wide) { panel.style.width = ''; if (main) main.style.paddingInlineEnd = ''; return; }
    panel.style.width = cpW + 'px';
    if (main) main.style.paddingInlineEnd = isOpen() ? cpW + 'px' : '';
  }
  if (grip) grip.addEventListener('pointerdown', function (e) {
    e.preventDefault(); grip.setPointerCapture(e.pointerId); document.body.style.userSelect = 'none'; panel.style.transition = 'none';
    var rtl = document.documentElement.dir === 'rtl';
    function mv(ev) { var r = panel.getBoundingClientRect(); cpW = Math.max(340, Math.min(innerWidth - 420, rtl ? ev.clientX - r.left : r.right - ev.clientX)); applyW(); }
    function up() { grip.removeEventListener('pointermove', mv); document.body.style.userSelect = ''; panel.style.transition = ''; store.set('cp-w', cpW); }
    grip.addEventListener('pointermove', mv); grip.addEventListener('pointerup', up, { once: true });
  });
  window.addEventListener('resize', applyW);
  var _setOpen = setOpen; setOpen = function (on) { _setOpen(on); if (main) main.classList.remove('lg:pe-[29.5rem]', 'lg:pe-[26rem]'); applyW(); };
  var _setWide = setWide; setWide = function (w) { _setWide(w); if (main) main.classList.remove('lg:pe-[29.5rem]'); applyW(); };

  // Copilot: المحادثة نفسها في هذه النافذة، ببيانات Microsoft 365 ودون رصيد المنصة
  var MS = document.getElementById('cp-ms'), ms = null, msOn = false, msQ = null;
  function msLoad() {
    ms = null; MS.innerHTML = '<p class="cp-st" role="status"><i></i>' + (C.load || '') + '</p>';
    fetch(MS.dataset.u, { headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { if (!r.ok || r.redirected) throw 0; return r.text(); }).then(function (h) {
      if (h.indexOf('id="mcp"') < 0) throw 0; MS.innerHTML = h; ms = window.msCopilot(MS.querySelector('#mcp'), msLoad); if (msQ && ms.fill) ms.fill(msQ); else if (msOn && isOpen() && ms.focus && innerWidth >= 1024) ms.focus(); msQ = null;
    }).catch(function () { MS.innerHTML = '<div class="p-4"><p></p><button type="button" class="btn-ghost mt-2"></button></div>'; MS.querySelector('p').textContent = C.err; var b = MS.querySelector('button'); b.textContent = C.again; b.onclick = msLoad; });
  }
  function mode(on) {
    if (!MS) return; msOn = on; if (C.ai) store.set('cp-mode', on ? 'ms' : ''); var ov = panel.querySelector('.cp-hov'); if (ov) ov.remove();
    MS.classList.toggle('hidden', !on); thread.classList.toggle('hidden', on); if (form) form.classList.toggle('hidden', on); jump.classList.add('hidden'); if (hb) hb.classList.toggle('hidden', on);
    panel.querySelectorAll('[data-cpm]').forEach(function (b) { b.setAttribute('aria-pressed', (b.dataset.cpm === 'ms') === on ? 'true' : 'false'); });
    if (on && isOpen() && !MS.firstChild) msLoad();
  }
  if (MS) {
    panel.querySelectorAll('[data-cpm]').forEach(function (b) { b.onclick = function () { mode(b.dataset.cpm === 'ms'); if (!msOn && input) input.focus(); if (msOn && ms && ms.focus) ms.focus(); }; });
    var cl = document.getElementById('cp-clear'), cl0 = cl.onclick; cl.onclick = function (e) { if (!msOn) return cl0.call(cl, e); if (ms && ms.fresh) ms.fresh(); };
    var _so = setOpen; setOpen = function (on) { _so(on); if (on && msOn && !MS.firstChild) msLoad(); };
    mode(!C.ai || store.get('cp-mode') === 'ms');
    var hash = function () { var h = /^#copilot(?:=(.*))?$/.exec(location.hash); if (!h) return; try { msQ = h[1] ? decodeURIComponent(h[1]) : null; } catch (e) { msQ = null; } history.replaceState(null, '', location.pathname + location.search); mode(true); if (!isOpen()) setOpen(true); if (ms && msQ && ms.fill) { ms.fill(msQ); msQ = null; } };
    window.addEventListener('hashchange', hash); setTimeout(hash, 0);
  }

  setWide(wide);
  if (store.get('cp-open') === '1' && innerWidth >= 1024) setOpen(true);
  // ?ask=… (من إضافة كروم): افتح المساعد واكتب السؤال. الإرسال بيد المستخدم، فالرابط قد يأتي من أي مكان والمساعد ينفّذ إجراءات
  window.CPAsk = function (q) { if (!form || !input) return false; setOpen(true); input.value = q.slice(0, 2000); input.dispatchEvent(new Event('input')); if (form.requestSubmit) form.requestSubmit(); return true; };
  (function () { var q = new URLSearchParams(location.search).get('ask'); if (!q) return; setOpen(true); var inp = document.getElementById('cp-input');
    if (inp) { inp.value = q.slice(0, 2000); inp.dispatchEvent(new Event('input')); inp.focus(); }
    try { var u = new URL(location.href); u.searchParams.delete('ask'); history.replaceState(null, '', u); } catch (e) {} })();
})();
