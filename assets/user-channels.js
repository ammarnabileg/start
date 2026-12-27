(function () {
  var root = document.getElementById('uc'); if (!root) return;
  var U = root.dataset.url, CS = root.dataset.csrf, ar = document.documentElement.lang !== 'en', T = function (a, e) { return ar ? a : e; };
  function post(o) { var f = new FormData(); f.append('_csrf', CS); f.append('csrf', CS); Object.keys(o).forEach(function (k) { f.append(k, o[k]); }); return fetch(U, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  var CUT = T('انقطع الاتصال قبل وصول الرد. حاول مرة أخرى.', 'The connection dropped before a reply arrived. Try again.');
  function toast(m, bad) { if (window.fxToast) return window.fxToast(m, bad ? 'error' : 'success'); alert(m); }
  var md = document.getElementById('uc-mail-dlg'), wd = document.getElementById('uc-wa-dlg'), mf = document.getElementById('uc-mf'), help = document.getElementById('uc-help');
  [md, wd].forEach(function (d) { d.addEventListener('click', function (e) { var b = d.getBoundingClientRect(), out = e.target === d && (e.clientX < b.left || e.clientX > b.right || e.clientY < b.top || e.clientY > b.bottom); if (out || e.target.closest('[data-close]')) d.close(); }); });
  var es = function (x) { return String(x || '').replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var msg = document.getElementById('ucm-msg'), go = document.getElementById('ucm-go'), det = document.getElementById('ucm-det'), gn = document.getElementById('ucm-gn'), picked = false;
  function say(kind, h) { if (!kind) { msg.hidden = true; return; } msg.hidden = false; msg.className = 'ucm-msg ' + kind; msg.innerHTML = h; }
  function count() { var a = help.querySelectorAll('li'), d = help.querySelectorAll('li.done'); gn.textContent = a.length ? d.length + ' ' + T('من', 'of') + ' ' + a.length : ''; }
  var msb = document.getElementById('ucm-ms'), pwm = false; // Outlook: تسجيل دخول بحساب Microsoft، وكلمة المرور خيار ثانٍ
  document.getElementById('ucm-alt').addEventListener('click', function () { pwm = true; preset(); mf.email.focus(); });
  function preset() { var r = mf.querySelector('[name=preset]:checked'); if (!r) return; var st = {}; try { st = JSON.parse(r.dataset.steps || '{}'); } catch (e) {}
    var oa = r.value === 'outlook' && !pwm && msb.dataset.ready === '1'; msb.hidden = !oa; document.getElementById('ucm-tip').hidden = r.value !== 'outlook' || msb.dataset.ready === '1'; mf.classList.toggle('is-ms', oa); if (oa) { st.s = st.ms; st.l = st.n = ''; r = { value: 'outlook', dataset: { help: msb.querySelector('p').textContent, host: r.dataset.host, port: r.dataset.port, sec: r.dataset.sec } }; }
    /* خطوات الربط بلغة الموقع، مع رابط الصفحة الرسمية. الضغط على الخطوة يعلّمها منجزة */
    help.innerHTML = (st.s && st.s.length ? '<ol class="uc-steps">' + st.s.map(function (x) { return '<li tabindex="0" role="checkbox" aria-checked="false">' + es(x) + '</li>'; }).join('') + '</ol>' : '<p>' + es(r.dataset.help) + '</p>')
      + (st.l ? '<a class="uc-steps-l" href="' + es(st.l) + '" target="_blank" rel="noopener">' + es(st.ll) + ' ↗</a>' : '') + (st.n ? '<p class="uc-steps-n">' + es(st.n) + '</p>' : ''); var cu = r.value === 'custom'; count();
    if (!mf.host.value) { mf.host.value = r.dataset.host; mf.port.value = r.dataset.port; mf.secure.value = r.dataset.sec; } document.getElementById('uc-adv').open = cu; }
  function tick(li) { var on = li.classList.toggle('done'); li.setAttribute('aria-checked', on ? 'true' : 'false'); count(); }
  help.addEventListener('click', function (e) { var li = e.target.closest('li'); if (li) tick(li); });
  help.addEventListener('keydown', function (e) { var li = e.target.closest('li'); if (li && (e.key === ' ' || e.key === 'Enter')) { e.preventDefault(); tick(li); } });
  mf.addEventListener('change', function (e) { if (e.target.name === 'preset') { picked = true; pwm = false; det.hidden = true; mf.host.value = ''; say(); preset(); } }); preset();
  /* اختيار المزوّد تلقائيًّا من نطاق الإيميل، ما لم يختر المستخدم بنفسه */
  var DOM = { gmail: /@(gmail|googlemail)\.com$/i, outlook: /@(outlook|hotmail|live|msn)\.[a-z.]+$/i, zoho: /@zoho(mail)?\.[a-z.]+$/i };
  /* حسابات Microsoft الشخصية: نبيّن السبب قبل المحاولة بدل خطأ بعدها */
  mf.email.addEventListener('change', function () { if (DOM.outlook.test(mf.email.value.trim()) && msb.dataset.ready !== '1') say('bad', '<b>' + T('هذا حساب Microsoft شخصي', 'This is a personal Microsoft account') + '</b><span>' + T('لا تسمح Microsoft بربطه بكلمة المرور. استخدم بريد شركتك أو Gmail.', 'Microsoft does not allow connecting it with a password. Use your company email or Gmail.') + '</span>'); else if (msg.classList.contains('bad')) say(); });
  mf.email.addEventListener('input', function () { if (picked) return; var v = mf.email.value.trim(), k = Object.keys(DOM).filter(function (x) { return DOM[x].test(v); })[0], r = k && mf.querySelector('[name=preset][value=' + k + ']');
    if (!r || r.checked) { if (!k) det.hidden = true; return; } r.checked = true; mf.host.value = ''; preset(); det.hidden = false; det.textContent = T('اخترنا المزوّد تلقائيًّا من عنوانك: ', 'Provider picked from your address: ') + r.parentNode.textContent.trim().slice(1); });
  mf.addEventListener('click', function (e) { var b = e.target.closest('[data-ucm-eye]'); if (!b) return; var on = mf.pass.type === 'password'; mf.pass.type = on ? 'text' : 'password'; b.classList.toggle('on', on); b.setAttribute('aria-label', on ? T('إخفاء كلمة المرور', 'Hide password') : T('إظهار كلمة المرور', 'Show password')); });
  mf.addEventListener('submit', function (e) { e.preventDefault(); if (go.disabled) return; var o = { action: 'uc_mail_save' }; go.disabled = true; go.classList.add('busy'); go.textContent = T('جارٍ الاختبار…', 'Testing…');
    say('wait', '<i class="ucm-spin"></i>' + T('نختبر الاتصال بخادم بريدك ونرسل رسالة تجربة. قد يستغرق ذلك بضع ثوانٍ.', 'Testing the connection to your mail server and sending a test message. This can take a few seconds.'));
    ['preset', 'email', 'pass', 'name', 'host', 'port', 'secure', 'user'].forEach(function (k) { var el = mf.querySelector('[name=' + k + ']:checked') || mf.elements[k]; o[k] = el ? el.value : ''; });
    var back = function () { go.disabled = false; go.classList.remove('busy'); go.textContent = T('اختبار وحفظ', 'Test & save'); };
    post(o).then(function (j) { if (!j.ok) { back(); say('bad', '<b>' + T('تعذّر الربط', 'Could not connect') + '</b><span>' + es(j.error || T('حدث خطأ', 'Error')) + '</span>'); msg.scrollIntoView({ block: 'nearest' }); return; }
      go.textContent = T('تم الربط', 'Connected'); go.classList.remove('busy'); say('ok', '<b>' + T('تم ربط بريدك', 'Your email is connected') + '</b><span>' + (j.test ? T('أرسلنا رسالة تجربة إلى ', 'We sent a test message to ') + es(o.email) : es(o.email)) + '</span>'); setTimeout(function () { location.reload(); }, 1400); })
      .catch(function () { back(); say('bad', '<b>' + T('تعذّر الربط', 'Could not connect') + '</b><span>' + T('انقطع الاتصال قبل وصول الرد. حاول مرة أخرى.', 'The connection dropped before a reply arrived. Try again.') + '</span>'); }); });
  var poll, dirty = false;
  function waBody(h) { document.getElementById('uc-wa-body').innerHTML = h; }
  var again = '<button type="button" class="btn-ghost mt-3" data-wa-refresh>' + T('إعادة المحاولة', 'Try again') + '</button>';
  function waErr() { clearInterval(poll); waBody('<p class="text-sm text-red-700" role="alert">' + CUT + '</p>' + again); }
  function waStart() { clearInterval(poll); waBody('<div class="uc-qr-sk"></div><p class="text-sm text-ink-500 mt-3">' + T('جارٍ تجهيز رمز الربط…', 'Preparing the code…') + '</p>');
    post({ action: 'uc_wa_connect' }).then(function (j) { if (!j.ok) return waBody('<p class="text-sm text-red-700" role="alert">' + es(j.error || T('حدث خطأ', 'Error')) + '</p>' + again);
      if (j.state === 'open') return waDone();
      var qr = String(j.qr || '').replace(/^data:image\/png;base64,/, ''); if (!/^[A-Za-z0-9+/=\s]{50,}$/.test(qr)) return waBody('<p class="text-sm text-ink-600">' + T('رمز الربط لم يجهز بعد. انتظر لحظات ثم حاول مرة أخرى.', 'The code is not ready yet. Wait a moment and try again.') + '</p>' + again);
      waBody('<img class="uc-qr" src="data:image/png;base64,' + qr + '" alt="' + T('رمز ربط واتساب', 'WhatsApp linking code') + '"><ol class="uc-steps"><li>' + T('افتح واتساب على جوالك', 'Open WhatsApp on your phone') + '</li><li>' + T('الإعدادات ← الأجهزة المرتبطة ← ربط جهاز', 'Settings → Linked devices → Link a device') + '</li><li>' + T('وجّه الكاميرا إلى الرمز', 'Point the camera at the code') + '</li></ol>' + (j.code ? '<p class="text-xs text-ink-500">' + T('أو أدخل الرمز: ', 'Or enter code: ') + '<b dir="ltr">' + es(j.code) + '</b></p>' : '') + '<button type="button" class="btn-ghost text-sm mt-2" data-wa-refresh>' + T('رمز جديد', 'New code') + '</button>');
      clearInterval(poll); var n = 0; poll = setInterval(function () { if (!wd.open) return clearInterval(poll); if (++n > 40) { clearInterval(poll); return waBody('<p class="text-sm text-ink-600">' + T('انتهت صلاحية الرمز.', 'The code has expired.') + '</p>' + again); } post({ action: 'uc_wa_state' }).then(function (s) { if (s.state === 'open') { clearInterval(poll); dirty = true; waDone(s.number); } }).catch(function () {}); }, 3000); }).catch(waErr); }
  function waDone(num) { waBody('<div class="uc-ok">' + T('واتساب مربوط', 'WhatsApp is connected') + '</div>' + (num ? '<p class="text-sm mt-2" dir="ltr">+' + es(num) + '</p>' : '') + '<button type="button" class="btn-ghost text-red-600 mt-4" data-uc-del="wa">' + T('إلغاء الربط', 'Disconnect') + '</button>'); }
  wd.addEventListener('close', function () { clearInterval(poll); if (dirty) location.reload(); });
  document.addEventListener('click', function (e) {
    var o = e.target.closest('[data-uc-open]'); if (o) { if (o.dataset.ucOpen === 'mail') { say(); md.showModal(); } else { waBody('<p class="text-sm text-ink-500">' + T('جارٍ التحقق من حالة الربط…', 'Checking the connection…') + '</p>'); wd.showModal(); post({ action: 'uc_wa_state' }).then(function (s) { if (!s.ok) return waBody('<p class="text-sm text-red-700" role="alert">' + es(s.error || CUT) + '</p>'); s.state === 'open' ? waDone(s.number) : waStart(); }).catch(waErr); } }
    if (e.target.closest('[data-wa-refresh]')) waStart();
    var ms = e.target.closest('[data-uc-ms]'); if (ms) { ms.disabled = true; post({ action: 'uc_ms_start' }).then(function (j) { if (!j.ok) { ms.disabled = false; return toast(j.error, 1); } location.href = j.url; }).catch(function () { ms.disabled = false; toast(CUT, 1); }); }
    var d = e.target.closest('[data-uc-del]'); if (d) (window.fxAsk ? fxAsk(T('إلغاء الربط؟', 'Disconnect?'), { danger: true, ok: T('إلغاء الربط', 'Disconnect') }) : Promise.resolve(confirm(T('إلغاء الربط؟', 'Disconnect?')))).then(function (ok) { if (ok) post({ action: d.dataset.ucDel === 'mail' ? 'uc_mail_del' : 'uc_wa_del' }).then(function (j) { if (!j.ok) return toast(j.error || CUT, 1); location.reload(); }).catch(function () { toast(CUT, 1); }); });
  });
})();
