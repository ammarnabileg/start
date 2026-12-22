(function () {
  var wx = document.getElementById('wx'); if (!wx) return;
  var ar = document.documentElement.lang !== 'en', T = function (a, e) { return ar ? a : e; };
  var msgs = document.getElementById('wx-msgs'), list = document.getElementById('wx-list'), q = document.getElementById('wx-q'), cmp = document.getElementById('wx-cmp');
  function atBottom() { return !msgs || msgs.scrollHeight - msgs.scrollTop - msgs.clientHeight < 80; }
  function toBottom() { if (msgs) msgs.scrollTop = msgs.scrollHeight; }
  toBottom();
  // بحث فوري في القائمة
  function filter() { var v = (q.value || '').trim().toLowerCase(); list.querySelectorAll('.wx-it').forEach(function (a) { a.hidden = v && a.dataset.k.indexOf(v) < 0; }); }
  if (q) { q.addEventListener('input', filter); filter(); }
  document.addEventListener('keydown', function (e) {
    var typing = /INPUT|TEXTAREA|SELECT/.test((e.target || {}).tagName || '');
    if (e.key === '/' && !typing && q) { e.preventDefault(); q.focus(); }
    if (e.key === 'Escape' && !typing && wx.classList.contains('has-c')) { var b = wx.querySelector('.wx-back'); if (b) location.href = b.href; }
  });
  // لوحة العميل
  var info = document.getElementById('wx-info');
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-info]') && info) { info.hidden = !info.hidden; try { localStorage.wxInfo = info.hidden ? '0' : '1'; } catch (x) {} }
    var c = e.target.closest('[data-copy]'); if (c) { navigator.clipboard && navigator.clipboard.writeText(c.dataset.copy); c.classList.add('ok'); setTimeout(function () { c.classList.remove('ok'); }, 1200); }
  });
  try { if (info && localStorage.wxInfo === '1' && innerWidth > 1180) info.hidden = false; } catch (x) {}
  if (!cmp) { live(); return; }
  var ta = cmp.querySelector('textarea');
  function grow() { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight, 160) + 'px'; }
  ta.addEventListener('input', grow);
  ta.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); cmp.requestSubmit(); } });
  // ردود سريعة محفوظة في المتصفح
  var QR = []; try { QR = JSON.parse(localStorage.wxQuick || '[]'); } catch (x) {}
  if (!QR.length) QR = ar ? ['أهلًا بك، كيف يمكنني مساعدتك؟', 'شكرًا لتواصلك، سأرد عليك خلال دقائق.', 'هل يناسبك اتصال سريع الآن؟', 'أرسلتُ لك التفاصيل على الإيميل.'] : ['Hi! How can I help?', 'Thanks, I will get back to you shortly.', 'Is a quick call OK now?', 'I sent the details by email.'];
  var qbox = document.getElementById('wx-qr');
  function drawQ() { qbox.innerHTML = QR.map(function (t, i) { return '<button type="button" data-q="' + i + '">' + t.replace(/</g, '&lt;') + '<i data-qd="' + i + '">✕</i></button>'; }).join('') + '<button type="button" class="add" data-qa>+ ' + T('حفظ النص الحالي', 'Save current text') + '</button>'; }
  document.getElementById('wx-qbtn').addEventListener('click', function () { drawQ(); qbox.classList.toggle('on'); });
  qbox.addEventListener('click', function (e) {
    var d = e.target.closest('[data-qd]'); if (d) { e.stopPropagation(); QR.splice(+d.dataset.qd, 1); localStorage.wxQuick = JSON.stringify(QR); return drawQ(); }
    if (e.target.closest('[data-qa]')) { var v = ta.value.trim(); if (v) { QR.unshift(v); localStorage.wxQuick = JSON.stringify(QR.slice(0, 20)); drawQ(); } return; }
    var b = e.target.closest('[data-q]'); if (b) { ta.value = QR[+b.dataset.q]; grow(); ta.focus(); qbox.classList.remove('on'); }
  });
  // إرسال دون إعادة تحميل
  cmp.addEventListener('submit', function (e) {
    e.preventDefault(); var txt = ta.value.trim(); if (!txt) return;
    var b = document.createElement('div'); b.className = 'wx-b out pending'; b.innerHTML = '<div dir="auto"></div><small>' + new Date().toTimeString().slice(0, 5) + ' <i class="wx-tick">🕓</i></small>';
    b.firstChild.textContent = txt; msgs.insertBefore(b, document.getElementById('end')); toBottom();
    var fd = new FormData(cmp); ta.value = ''; grow();
    fetch(location.href, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      b.classList.remove('pending'); b.querySelector('.wx-tick').textContent = j.ok ? '✓✓' : '!'; if (!j.ok) { b.classList.add('fail'); b.title = j.error || ''; ta.value = txt; grow(); }
    }).catch(function () { b.classList.add('fail'); b.querySelector('.wx-tick').textContent = '!'; ta.value = txt; });
  });
  live();
  // تحديث حي: يستبدل القائمة والرسائل دون إعادة تحميل الصفحة
  function live() {
    setInterval(function () {
      if (document.hidden) return;
      fetch(location.href, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (h) {
        var d = new DOMParser().parseFromString(h, 'text/html'), nl = d.getElementById('wx-list'), nm = d.getElementById('wx-msgs');
        if (nl && list) { var st = list.scrollTop; list.innerHTML = nl.innerHTML; list.scrollTop = st; if (q) filter(); }
        if (nm && msgs && !msgs.querySelector('.pending')) { var b = atBottom(); if (nm.children.length !== msgs.children.length || nm.textContent !== msgs.textContent) { msgs.innerHTML = nm.innerHTML; if (b) toBottom(); } }
      }).catch(function () {});
    }, 8000);
  }
})();
