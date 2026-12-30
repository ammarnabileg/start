(function () {
  if (!document.getElementById('wx')) return;
  var ar = document.documentElement.lang !== 'en', T = function (a, e) { return ar ? a : e; };
  var $ = function (id) { return document.getElementById(id); };
  function msgs() { return $('wx-msgs'); }
  function atBottom() { var m = msgs(); return !m || m.scrollHeight - m.scrollTop - m.clientHeight < 90; }
  function toBottom() { var m = msgs(); if (m) m.scrollTop = m.scrollHeight; }
  function sig(root) { return root ? root.textContent + '|' + [].map.call(root.querySelectorAll('.wx-ck, .waa-x'), function (x) { return x.getAttribute('class'); }).join() : ''; }
  var sigL = '', sigM = ''; // آخر نسخة وصلت من الخادم: نقارن بها لا بالشاشة، فقد تغيّرها صور تعذّر تحميلها
  function filter() { var q = $('wx-q'), l = $('wx-list'); if (!q || !l) return; var v = q.value.trim().toLowerCase(), n = /^[\d\s+().-]+$/.test(v) ? v.replace(/\D/g, '').replace(/^0+/, '') : ''; l.querySelectorAll('.wx-it').forEach(function (a) { a.hidden = !!v && a.dataset.k.indexOf(v) < 0 && !(n && a.dataset.k.indexOf(n) >= 0); });
    var no = $('wx-nores'), any = l.querySelector('.wx-it:not([hidden])'); if (!no) { no = document.createElement('p'); no.id = 'wx-nores'; no.className = 'msgx-nores'; no.setAttribute('role', 'status'); no.textContent = T('لا توجد نتائج في هذه القائمة', 'No results in this list'); } if (no.parentNode !== l) l.appendChild(no); no.hidden = !v || !!any || !l.querySelector('.wx-it'); }
  var uid = $('wx').dataset.u || '0', DK = 'wx_d_' + uid, drafts = {}; try { drafts = JSON.parse(sessionStorage.getItem(DK) || '{}') || {}; } catch (e) {} // المسودات تبقى بعد تحديث الصفحة، وتُمحى بإغلاق التبويب
  function dkey() { var f = $('wx-cmp'), l = f && f.elements.l; return (l ? l.value : '') + '|' + cmpPhone(); }
  function putDraft(k, v) { if (v) drafts[k] = v; else delete drafts[k]; try { sessionStorage.setItem(DK, JSON.stringify(drafts)); } catch (e) {} }
  function showDraft() { var ta = document.querySelector('#wx-cmp textarea'), v = drafts[dkey()]; if (ta && v && !ta.value) { ta.value = v; grow(ta); } }
  document.addEventListener('input', function (e) { if (e.target.matches && e.target.matches('#wx-cmp textarea')) putDraft(dkey(), e.target.value); });
  function cmpPhone() { var f = $('wx-cmp'); return f ? f.elements.phone.value : ''; }
  function keepDraft() { var ta = document.querySelector('#wx-cmp textarea'); if (ta) putDraft(dkey(), ta.value); }
  function grow(ta) { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight, 160) + 'px'; }

  /* تنقّل بلا إعادة تحميل: نجلب الصفحة ونستبدل اللوحة فقط */
  var busy = false, ctl = null; // ضغطة جديدة أثناء التحميل تلغي السابقة، ولا تُهمل
  function go(href, push) {
    if (ctl) ctl.abort(); var my = ctl = new AbortController(), wx = $('wx'); busy = true; wx.classList.add('loading');
    fetch(href, { credentials: 'same-origin', signal: my.signal }).then(function (r) { return r.text(); }).then(function (h) {
      var d = new DOMParser().parseFromString(h, 'text/html'), n = d.getElementById('wx'); if (my !== ctl) return; if (!n) { location.href = href; return; }
      keepDraft();
      var st = ($('wx-list') || {}).scrollTop || 0, q = ($('wx-q') || {}).value || '';
      wx.className = n.className; wx.innerHTML = n.innerHTML; wx.dataset.c = n.dataset.c || ''; wx.dataset.line = n.dataset.line || '0';
      if ($('wx-list')) $('wx-list').scrollTop = st; if ($('wx-q')) { $('wx-q').value = q; filter(); }
      if (push) history.pushState({}, '', href); document.title = d.title; init(); toBottom();
      var ta = document.querySelector('#wx-cmp textarea'); showDraft(); if (ta && innerWidth > 820) ta.focus();
    }).catch(function () { if (my === ctl) location.href = href; }).finally(function () { if (my !== ctl) return; ctl = null; busy = false; wx.classList.remove('loading'); });
  }
  window.addEventListener('popstate', function () { go(location.href, false); });

  document.addEventListener('click', function (e) {
    var a = e.target.closest('.wx-it, .wx-back, .wx-tabs a, .wx-ln');
    if (a && a.dataset.off) { e.preventDefault(); if (window.fxToast) fxToast(a.dataset.off, 'error'); return; }
    if (a && a.href && !e.metaKey && !e.ctrlKey && a.getAttribute('href') !== '#') { e.preventDefault(); return go(a.href, true); }
    if (e.target.closest('[data-info]')) { var i = $('wx-info'); if (i) { i.hidden = !i.hidden; try { localStorage.wxInfo = i.hidden ? '0' : '1'; } catch (x) {} } }
    var c = e.target.closest('[data-copy]'); if (c) { if (navigator.clipboard) navigator.clipboard.writeText(c.dataset.copy).then(function () { c.classList.add('ok'); if (window.fxToast) fxToast(T('نُسخ', 'Copied'), 'success'); setTimeout(function () { c.classList.remove('ok'); }, 1200); }, function () { if (window.fxToast) fxToast(T('تعذّر النسخ', 'Could not copy'), 'error'); }); }
    var z = e.target.closest('[data-zoom]'); if (z) { e.preventDefault(); var lb = document.createElement('div'); lb.className = 'wx-lb'; lb.setAttribute('role', 'dialog'); lb.setAttribute('aria-modal', 'true'); lb.setAttribute('aria-label', T('عرض الصورة', 'Image')); var lx = document.createElement('button'); lx.type = 'button'; lx.className = 'msgx-lbx'; lx.setAttribute('aria-label', T('إغلاق', 'Close')); lx.textContent = '✕'; lb.appendChild(lx); var im = document.createElement('img'); im.src = z.href; im.alt = ''; lb.appendChild(im); lb.onclick = function () { lb.remove(); if (z.isConnected) z.focus(); }; document.body.appendChild(lb); lx.focus(); }
    var p = e.target.closest('.wx-play'); if (p) play(p.closest('.wx-au'));
    var w = e.target.closest('.wx-wave'); if (w) { var au = w.closest('.wx-au'); if (au._a && au._a.duration) { var r = w.getBoundingClientRect(), x = (e.clientX - r.left) / r.width; if (getComputedStyle(w).direction === 'rtl') x = 1 - x; au._a.currentTime = x * au._a.duration; } }
  });

  /* مشغّل الرسائل الصوتية مثل واتساب */
  var cur = null;
  function fmt(s) { s = Math.max(0, Math.round(s || 0)); return Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2); }
  function play(au) {
    if (!au._a) { var a = new Audio(au.dataset.src); au._a = a; a.preload = 'auto';
      a.addEventListener('timeupdate', function () { au.querySelector('.wx-wave i').style.setProperty('--p', (a.duration ? a.currentTime / a.duration * 100 : 0) + '%'); au.querySelector('.wx-dur').textContent = fmt(a.currentTime); });
      a.addEventListener('ended', function () { au.classList.remove('on'); au.querySelector('.wx-dur').textContent = fmt(a.duration); });
      a.addEventListener('loadedmetadata', function () { if (isFinite(a.duration)) au.querySelector('.wx-dur').textContent = fmt(a.duration); });
      a.addEventListener('error', function () { au.classList.add('err'); au.querySelector('.wx-dur').textContent = T('تعذّر التشغيل', 'Unavailable'); }); }
    if (cur && cur !== au && cur._a) { cur._a.pause(); cur.classList.remove('on'); }
    if (au._a.paused) { au._a.play(); au.classList.add('on'); cur = au; } else { au._a.pause(); au.classList.remove('on'); }
  }

  document.addEventListener('input', function (e) { if (e.target.matches('[data-jq]')) { var jv = e.target.value.trim().toLowerCase(), jd = /^[\d\s+().-]+$/.test(jv) ? jv.replace(/\D/g, '').replace(/^0+/, '') : ''; e.target.parentNode.querySelectorAll('.wx-jl label').forEach(function (l) { l.hidden = !!jv && l.dataset.k.indexOf(jv) < 0 && !(jd && l.dataset.k.indexOf(jd) >= 0); }); } if (e.target.id === 'wx-q') filter(); if (e.target.matches('#wx-cmp textarea')) grow(e.target); });
  document.addEventListener('keydown', function (e) {
    var typing = /INPUT|TEXTAREA|SELECT/.test((e.target || {}).tagName || '');
    if (e.target.matches && e.target.matches('#wx-cmp textarea') && e.key === 'Enter' && !e.shiftKey && !e.isComposing && e.keyCode !== 229) { e.preventDefault(); $('wx-cmp').requestSubmit(); }
    if ((e.key === 'Enter' || e.key === ' ') && e.target.matches && e.target.matches('[data-qd]')) { e.preventDefault(); e.target.click(); return; }
    if (e.key === '/' && !typing && $('wx-q')) { e.preventDefault(); $('wx-q').focus(); }
    if (e.key === 'Escape') { var lb = document.querySelector('.wx-lb'); if (lb) return lb.remove(); var b = document.querySelector('.wx-back'); if (!typing && b && $('wx').classList.contains('has-c')) go(b.href, true); }
  });

  /* إرسال فوري */
  document.addEventListener('submit', function (e) {
    var f = e.target; if (f.id !== 'wx-cmp') return; e.preventDefault();
    var ta = f.querySelector('textarea'), txt = ta.value.trim(); if (!txt) return;
    var b = document.createElement('div'); b.className = 'wx-b out pending'; b.innerHTML = '<div dir="auto"></div><small>' + new Date().toTimeString().slice(0, 5) + ' <svg class="wx-ck a0" viewBox="0 0 16 16" width="15" height="15"><circle cx="8" cy="8" r="6.2" fill="none" stroke="currentColor" stroke-width="1.4"/><path d="M8 4.5V8l2.3 1.4" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg></small>';
    b.firstChild.textContent = txt; msgs().insertBefore(b, $('end')); toBottom();
    var fd = new FormData(f), to = dkey(); if (!f.dataset.cid || f.dataset.ctxt !== txt) { f.dataset.cid = Date.now().toString(36) + Math.random().toString(36).slice(2, 12); f.dataset.ctxt = txt; }
    var cid = f.dataset.cid; fd.append('cid', cid); ta.value = ''; putDraft(to, ''); grow(ta);
    // النص يعود إلى محادثته هو فقط، ولو انتقل المستخدم إلى محادثة أخرى أثناء الإرسال
    var back = function () { putDraft(to, txt); if (dkey() === to && document.contains(ta) && !ta.value) { ta.value = txt; grow(ta); } };
    var note = function (m) { b.classList.remove('pending'); b.classList.add('fail'); b.title = m; var s = document.createElement('small'); s.setAttribute('role', 'alert'); s.textContent = m; b.appendChild(s); };
    fetch(location.href, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      b.classList.remove('pending'); b.querySelector('.wx-ck').outerHTML = j.ok ? '<svg class="wx-ck a1" viewBox="0 0 17 14" width="17" height="14"><path fill="currentColor" d="M11.1 3.5 5.3 9.3 2.9 6.9 2 7.8l3.3 3.3 6.7-6.7z"/></svg>' : '<i class="waa-x">!</i>';
      if (j.ok || j.maybe) { delete f.dataset.cid; delete f.dataset.ctxt; }
      if (!j.ok) { note(j.error || T('لم تُرسل الرسالة.', 'Message not sent.')); if (!j.maybe) back(); }
    }).catch(function () { var ck = b.querySelector('.wx-ck'); if (ck) ck.outerHTML = '<i class="waa-x">!</i>'; note(T('انقطع الاتصال. أعد الإرسال بالنص نفسه، ولن تتكرر الرسالة.', 'Connection lost. Send the same text again; it will not be duplicated.')); back(); });
  });

  /* ردود سريعة */
  var QK = 'wxQuick' + uid, QR = []; try { QR = JSON.parse(localStorage[QK] || '[]'); } catch (x) {}
  if (!QR.length) QR = ar ? ['أهلًا بك، كيف يمكنني مساعدتك؟', 'شكرًا لتواصلك، سأرد عليك خلال دقائق.', 'هل يناسبك اتصال سريع الآن؟', 'أرسلتُ لك التفاصيل على الإيميل.'] : ['Hi! How can I help?', 'Thanks, I will get back to you shortly.', 'Is a quick call OK now?', 'I sent the details by email.'];
  function saveQ() { try { localStorage[QK] = JSON.stringify(QR.slice(0, 20)); } catch (x) {} }
  function drawQ() { var q = $('wx-qr'); q.innerHTML = QR.map(function (t, i) { return '<button type="button" data-q="' + i + '">' + t.replace(/&/g, '&amp;').replace(/</g, '&lt;') + '<i data-qd="' + i + '" role="button" tabindex="0" aria-label="' + T('حذف الرد السريع', 'Delete quick reply') + '">✕</i></button>'; }).join('') + '<button type="button" class="add" data-qa>+ ' + T('حفظ النص الحالي', 'Save current text') + '</button>'; }
  document.addEventListener('click', function (e) {
    if (e.target.closest('#wx-qbtn')) { drawQ(); $('wx-qr').classList.toggle('on'); return; }
    var box = e.target.closest('#wx-qr'); if (!box) return; var ta = document.querySelector('#wx-cmp textarea');
    var d = e.target.closest('[data-qd]'); if (d) { QR.splice(+d.dataset.qd, 1); saveQ(); return drawQ(); }
    if (e.target.closest('[data-qa]')) { var v = ta.value.trim(); if (v) { QR.unshift(v); saveQ(); drawQ(); } return; }
    var b = e.target.closest('[data-q]'); if (b) { ta.value = QR[+b.dataset.q]; grow(ta); ta.focus(); box.classList.remove('on'); }
  });

  /* زر النزول للأسفل + رموز تعبيرية */
  document.addEventListener('scroll', function (e) { if (e.target.id === 'wx-msgs') { var d = $('wx-down'); if (d) d.hidden = atBottom(); } }, true);
  var EM = '😀 😂 🙏 👍 ❤️ 😍 😊 🤝 👌 🔥 🎉 ✅ 👏 💯 😅 🤔 😎 🙌 💪 ✨ 📞 📩 📍 ⏰ 💼 📊 🚀 🌹 ☕ 🌙'.split(' ');
  document.addEventListener('click', function (e) {
    if (e.target.closest('#wx-down')) { var m = msgs(); m.scrollTo({ top: m.scrollHeight, behavior: 'smooth' }); return; }
    if (e.target.closest('#wx-ebtn')) { var b = $('wx-emo'); if (!b.innerHTML) b.innerHTML = EM.map(function (x) { return '<button type="button" data-emo>' + x + '</button>'; }).join(''); b.classList.toggle('on'); return; }
    var em = e.target.closest('[data-emo]'); if (em) { var ta = document.querySelector('#wx-cmp textarea'), p = ta.selectionStart == null ? ta.value.length : ta.selectionStart; ta.value = ta.value.slice(0, p) + em.textContent + ta.value.slice(p); ta.focus(); ta.selectionStart = ta.selectionEnd = p + em.textContent.length; grow(ta); return; }
    if (!e.target.closest('#wx-emo')) { var eb = $('wx-emo'); if (eb) eb.classList.remove('on'); }
  });
  function init() { sigL = sig($('wx-list')); sigM = sig(msgs()); filter(); var i = $('wx-info'); try { if (i && localStorage.wxInfo === '1' && innerWidth > 1180) i.hidden = false; } catch (x) {} }
  document.addEventListener('error', function (e) { var t = e.target; if (!t.matches || !t.matches('.wx-img, .wx-stk')) return; var s = document.createElement('span'); s.className = 'wx-gone'; s.textContent = (t.classList.contains('wx-stk') ? '🏷️ ' : '🖼️ ') + T('الوسائط لم تعد متاحة', 'Media no longer available'); (t.closest('a') || t).replaceWith(s); }, true);
  init(); toBottom(); showDraft();

  /* تحديث حي كل 6 ثوانٍ، دون لمس ما يكتبه المستخدم أو ما يشغّله */
  var polling = false;
  setInterval(function () {
    if (document.hidden || busy || polling || document.querySelector('.wx-b.pending, .wx-au.on')) return;
    var at = location.href; polling = true;
    fetch(at, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (h) {
      if (busy || location.href !== at || document.querySelector('.wx-b.pending')) return; // انتقل المستخدم إلى محادثة أخرى: لا نعرض رسائل شخص مكان شخص
      var d = new DOMParser().parseFromString(h, 'text/html'), nw = d.getElementById('wx'); if (!nw) return; var was = $('wx').dataset.c || '';
      if ((nw.dataset.c || '') !== was) { setTimeout(function () { go(at, false); }, 0); return; } // عُرف رقم صاحبها: تُفتح محادثته الكاملة
      var nl = d.getElementById('wx-list'), nm = d.getElementById('wx-msgs'), l = $('wx-list'), m = msgs();
      if (nl && l && sig(nl) !== sigL) { sigL = sig(nl); var st = l.scrollTop; l.innerHTML = nl.innerHTML; l.scrollTop = st; filter(); }
      if (nm && m && sig(nm) !== sigM) { var b = atBottom(), bad = [].slice.call(m.querySelectorAll('.wx-b.fail')); if (bad.length && nm.querySelectorAll('.wx-b').length === m.querySelectorAll('.wx-b:not(.fail)').length) return; sigM = sig(nm); m.innerHTML = nm.innerHTML; bad.forEach(function (x) { m.insertBefore(x, $('end')); }); if (b) toBottom(); }
    }).catch(function () {}).finally(function () { polling = false; });
  }, 6000);
})();
