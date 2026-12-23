(function () {
  if (!document.getElementById('wx')) return;
  var ar = document.documentElement.lang !== 'en', T = function (a, e) { return ar ? a : e; };
  var $ = function (id) { return document.getElementById(id); };
  function msgs() { return $('wx-msgs'); }
  function atBottom() { var m = msgs(); return !m || m.scrollHeight - m.scrollTop - m.clientHeight < 90; }
  function toBottom() { var m = msgs(); if (m) m.scrollTop = m.scrollHeight; }
  function filter() { var q = $('wx-q'), l = $('wx-list'); if (!q || !l) return; var v = q.value.trim().toLowerCase(); l.querySelectorAll('.wx-it').forEach(function (a) { a.hidden = !!v && a.dataset.k.indexOf(v) < 0; }); }
  function grow(ta) { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight, 160) + 'px'; }

  /* تنقّل بلا إعادة تحميل: نجلب الصفحة ونستبدل اللوحة فقط */
  var busy = false;
  function go(href, push) {
    if (busy) return; busy = true; var wx = $('wx'); wx.classList.add('loading');
    fetch(href, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (h) {
      var d = new DOMParser().parseFromString(h, 'text/html'), n = d.getElementById('wx'); if (!n) { location.href = href; return; }
      var st = ($('wx-list') || {}).scrollTop || 0, q = ($('wx-q') || {}).value || '';
      wx.className = n.className; wx.innerHTML = n.innerHTML;
      if ($('wx-list')) $('wx-list').scrollTop = st; if ($('wx-q')) { $('wx-q').value = q; filter(); }
      if (push) history.pushState({}, '', href); document.title = d.title; init(); toBottom();
      var ta = document.querySelector('#wx-cmp textarea'); if (ta && innerWidth > 820) ta.focus();
    }).catch(function () { location.href = href; }).finally(function () { busy = false; wx.classList.remove('loading'); });
  }
  window.addEventListener('popstate', function () { go(location.href, false); });

  document.addEventListener('click', function (e) {
    var a = e.target.closest('.wx-it, .wx-back, .wx-tabs a, .wx-ln');
    if (a && a.href && !e.metaKey && !e.ctrlKey && a.getAttribute('href') !== '#') { e.preventDefault(); return go(a.href, true); }
    if (e.target.closest('[data-info]')) { var i = $('wx-info'); if (i) { i.hidden = !i.hidden; try { localStorage.wxInfo = i.hidden ? '0' : '1'; } catch (x) {} } }
    var c = e.target.closest('[data-copy]'); if (c) { navigator.clipboard && navigator.clipboard.writeText(c.dataset.copy); c.classList.add('ok'); setTimeout(function () { c.classList.remove('ok'); }, 1200); }
    var z = e.target.closest('[data-zoom]'); if (z) { e.preventDefault(); var lb = document.createElement('div'); lb.className = 'wx-lb'; lb.innerHTML = '<img src="' + z.href + '">'; lb.onclick = function () { lb.remove(); }; document.body.appendChild(lb); }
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

  document.addEventListener('input', function (e) { if (e.target.id === 'wx-q') filter(); if (e.target.matches('#wx-cmp textarea')) grow(e.target); });
  document.addEventListener('keydown', function (e) {
    var typing = /INPUT|TEXTAREA|SELECT/.test((e.target || {}).tagName || '');
    if (e.target.matches && e.target.matches('#wx-cmp textarea') && e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); $('wx-cmp').requestSubmit(); }
    if (e.key === '/' && !typing && $('wx-q')) { e.preventDefault(); $('wx-q').focus(); }
    if (e.key === 'Escape') { var lb = document.querySelector('.wx-lb'); if (lb) return lb.remove(); var b = document.querySelector('.wx-back'); if (!typing && b && $('wx').classList.contains('has-c')) go(b.href, true); }
  });

  /* إرسال فوري */
  document.addEventListener('submit', function (e) {
    var f = e.target; if (f.id !== 'wx-cmp') return; e.preventDefault();
    var ta = f.querySelector('textarea'), txt = ta.value.trim(); if (!txt) return;
    var b = document.createElement('div'); b.className = 'wx-b out pending'; b.innerHTML = '<div dir="auto"></div><small>' + new Date().toTimeString().slice(0, 5) + ' <svg class="wx-ck a0" viewBox="0 0 16 16" width="15" height="15"><circle cx="8" cy="8" r="6.2" fill="none" stroke="currentColor" stroke-width="1.4"/><path d="M8 4.5V8l2.3 1.4" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg></small>';
    b.firstChild.textContent = txt; msgs().insertBefore(b, $('end')); toBottom();
    var fd = new FormData(f); ta.value = ''; grow(ta);
    fetch(location.href, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      b.classList.remove('pending'); b.querySelector('.wx-ck').outerHTML = j.ok ? '<svg class="wx-ck a1" viewBox="0 0 17 14" width="17" height="14"><path fill="currentColor" d="M11.1 3.5 5.3 9.3 2.9 6.9 2 7.8l3.3 3.3 6.7-6.7z"/></svg>' : '<i class="waa-x">!</i>'; if (!j.ok) { b.classList.add('fail'); b.title = j.error || ''; ta.value = txt; grow(ta); }
    }).catch(function () { b.classList.add('fail'); var ck = b.querySelector('.wx-ck'); if (ck) ck.outerHTML = '<i class="waa-x">!</i>'; ta.value = txt; });
  });

  /* ردود سريعة */
  var QR = []; try { QR = JSON.parse(localStorage.wxQuick || '[]'); } catch (x) {}
  if (!QR.length) QR = ar ? ['أهلًا بك، كيف يمكنني مساعدتك؟', 'شكرًا لتواصلك، سأرد عليك خلال دقائق.', 'هل يناسبك اتصال سريع الآن؟', 'أرسلتُ لك التفاصيل على الإيميل.'] : ['Hi! How can I help?', 'Thanks, I will get back to you shortly.', 'Is a quick call OK now?', 'I sent the details by email.'];
  function drawQ() { var q = $('wx-qr'); q.innerHTML = QR.map(function (t, i) { return '<button type="button" data-q="' + i + '">' + t.replace(/</g, '&lt;') + '<i data-qd="' + i + '">✕</i></button>'; }).join('') + '<button type="button" class="add" data-qa>+ ' + T('حفظ النص الحالي', 'Save current text') + '</button>'; }
  document.addEventListener('click', function (e) {
    if (e.target.closest('#wx-qbtn')) { drawQ(); $('wx-qr').classList.toggle('on'); return; }
    var box = e.target.closest('#wx-qr'); if (!box) return; var ta = document.querySelector('#wx-cmp textarea');
    var d = e.target.closest('[data-qd]'); if (d) { QR.splice(+d.dataset.qd, 1); localStorage.wxQuick = JSON.stringify(QR); return drawQ(); }
    if (e.target.closest('[data-qa]')) { var v = ta.value.trim(); if (v) { QR.unshift(v); localStorage.wxQuick = JSON.stringify(QR.slice(0, 20)); drawQ(); } return; }
    var b = e.target.closest('[data-q]'); if (b) { ta.value = QR[+b.dataset.q]; grow(ta); ta.focus(); box.classList.remove('on'); }
  });

  /* زر النزول للأسفل + رموز تعبيرية */
  document.addEventListener('scroll', function (e) { if (e.target.id === 'wx-msgs') { var d = $('wx-down'); if (d) d.hidden = atBottom(); } }, true);
  var EM = '😀 😂 🙏 👍 ❤️ 😍 😊 🤝 👌 🔥 🎉 ✅ 👏 💯 😅 🤔 😎 🙌 💪 ✨ 📞 📩 📍 ⏰ 💼 📊 🚀 🌹 ☕ 🌙'.split(' ');
  document.addEventListener('click', function (e) {
    if (e.target.closest('#wx-down')) { var m = msgs(); m.scrollTo({ top: m.scrollHeight, behavior: 'smooth' }); return; }
    if (e.target.closest('#wx-ebtn')) { var b = $('wx-emo'); if (!b.innerHTML) b.innerHTML = EM.map(function (x) { return '<button type="button" data-emo>' + x + '</button>'; }).join(''); b.classList.toggle('on'); return; }
    var em = e.target.closest('[data-emo]'); if (em) { var ta = document.querySelector('#wx-cmp textarea'), p = ta.selectionStart || ta.value.length; ta.value = ta.value.slice(0, p) + em.textContent + ta.value.slice(p); ta.focus(); ta.selectionStart = ta.selectionEnd = p + em.textContent.length; grow(ta); return; }
    if (!e.target.closest('#wx-emo')) { var eb = $('wx-emo'); if (eb) eb.classList.remove('on'); }
  });
  function init() { filter(); var i = $('wx-info'); try { if (i && localStorage.wxInfo === '1' && innerWidth > 1180) i.hidden = false; } catch (x) {} }
  document.addEventListener('error', function (e) { var t = e.target; if (!t.matches || !t.matches('.wx-img, .wx-stk')) return; var s = document.createElement('span'); s.className = 'wx-gone'; s.textContent = (t.classList.contains('wx-stk') ? '🏷️ ' : '🖼️ ') + T('الوسائط لم تعد متاحة', 'Media no longer available'); (t.closest('a') || t).replaceWith(s); }, true);
  init(); toBottom();

  /* تحديث حي كل 6 ثوانٍ، دون لمس ما يكتبه المستخدم أو ما يشغّله */
  setInterval(function () {
    if (document.hidden || busy || document.querySelector('.wx-b.pending, .wx-au.on')) return;
    fetch(location.href, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (h) {
      var d = new DOMParser().parseFromString(h, 'text/html'), nl = d.getElementById('wx-list'), nm = d.getElementById('wx-msgs'), l = $('wx-list'), m = msgs();
      if (nl && l && nl.textContent !== l.textContent) { var st = l.scrollTop; l.innerHTML = nl.innerHTML; l.scrollTop = st; filter(); }
      if (nm && m && nm.textContent !== m.textContent) { var b = atBottom(); m.innerHTML = nm.innerHTML; if (b) toBottom(); }
    }).catch(function () {});
  }, 6000);
})();
