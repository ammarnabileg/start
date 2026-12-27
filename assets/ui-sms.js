/* SMS: أجزاء الرسالة ومعاينتها، فحص قايمة الإلغاء، قوالب محفوظة، وفلترة المحادثات. */
(function () {
  var X = window.SMSX; if (!X) return;
  var S = X.s;
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function f(str) { var a = [].slice.call(arguments, 1), i = 0; return String(str).replace(/%s/g, function () { return a[i++]; }); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function dg(s) { return String(s || '').replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }).replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); }).replace(/\D/g, ''); }
  function store(k, v) { try { if (v === undefined) return JSON.parse(localStorage.getItem(k) || 'null'); localStorage.setItem(k, JSON.stringify(v)); } catch (e) { return null; } }

  /* ---------- المحادثات ---------- */
  var ch = '', cq = $('#cv-q');
  function filt() {
    var s = cq ? cq.value.trim().toLowerCase() : '', n = 0;
    $$('.cv').forEach(function (a) { var ok = (!ch || a.dataset.ch === ch) && (!s || a.dataset.q.indexOf(s) > -1 || a.dataset.q.replace(/\D/g, '').indexOf(s.replace(/\D/g, '') || '§') > -1); a.style.display = ok ? '' : 'none'; if (ok) n++; });
    var none = $('#cv-none'); if (none) none.style.display = n || !$$('.cv').length ? 'none' : '';
  }
  if (cq) cq.addEventListener('input', filt);
  var chips = $('#cv-chips');
  if (chips) chips.addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return; ch = b.dataset.ch;
    $$('button', chips).forEach(function (x) { x.setAttribute('aria-pressed', x === b); x.className = 'rounded-full px-3 min-h-[36px] ' + (x === b ? 'bg-brand-600 text-white' : 'bg-ink-50 text-ink-700 hover:bg-ink-100'); });
    filt();
  });
  var oq = $('#oo-q');
  if (oq) oq.addEventListener('input', function () { var s = dg(oq.value); $$('.oo').forEach(function (r) { r.style.display = !s || r.dataset.q.indexOf(s) > -1 ? '' : 'none'; }); });

  /* ---------- الإرسال ---------- */
  var form = $('#sms-form'); if (!form) return;
  var ta = $('#smsText'), to = $('#sms-to'), prev = $('#sms-prev'), cnt = $('#smsCount'), segs = $('#sms-segs'), uni = $('#sms-uni'), paid = $('#sms-paid'), opt = $('#sms-opt'), go = $('#sms-go'), nseg = 0;
  var GSM = /^[@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&'()*+,\-./0-9:;<=>?¡A-ZÄÖÑÜ§¿a-zäöñüà^{}\\\[~\]|€]*$/;
  function seg() {
    var t = ta.value.trim(), isU = !GSM.test(t), n = isU ? t.length : t.length + (t.match(/[\^{}\\\[~\]|€]/g) || []).length;
    var single = isU ? 70 : 160, multi = isU ? 67 : 153, k = n === 0 ? 0 : (n <= single ? 1 : Math.ceil(n / multi));
    nseg = k; go.disabled = k > 10; ta.setAttribute('aria-invalid', k > 10);
    cnt.textContent = f(S.count, n, k);
    segs.innerHTML = Array.from({ length: Math.max(1, Math.min(k, 10)) }, function (_, i) { var used = i < k - 1 ? 1 : (k ? (n - (k > 1 ? multi * (k - 1) : 0)) / (k > 1 ? multi : single) : 0); return '<span class="w-6 h-1.5 rounded-full bg-ink-100 overflow-hidden"><span class="block h-full ' + (k > 3 ? 'msgx-a' : 'bg-brand-500') + '" style="width:' + Math.min(100, used * 100) + '%"></span></span>'; }).join('');
    uni.style.display = (isU && n) || k > 1 ? '' : 'none'; uni.textContent = k > 10 ? S.long : ((isU ? S.uni : '') + (k > 1 ? ' ' + f(S.many, k) : ''));
    prev.textContent = t;
  }
  function kind() { var r = $('input[name=from]:checked', form); return r ? r.dataset.kind : 'paid'; }
  function paintFrom() { var k = kind(); paid.style.display = k === 'paid' ? '' : 'none'; $('input', paid).required = k === 'paid'; checkOpt(); }
  function isOpt() { var d = dg(to.value).replace(/^00/, ''); return d.length > 6 && X.opt.indexOf(d) > -1; }
  // من خط الشركة: تنبيه وتأكيد صريح. من أرقام الشركة المدفوعة: ممنوع، والخادم يرفضه أيضًا
  function checkOpt() { var o = isOpt(); opt.style.display = o ? '' : 'none'; if (o) opt.textContent = kind() === 'mine' ? S.optMine : S.blocked; }
  ta.addEventListener('input', seg); to.addEventListener('input', checkOpt); to.addEventListener('change', checkOpt);
  $$('input[name=from]', form).forEach(function (r) { r.addEventListener('change', paintFrom); });
  $('#sms-stop').onclick = function () { if (ta.value.indexOf('STOP') < 0) { ta.value = ta.value.replace(/\s+$/, '') + (ta.value.trim() ? '\n' : '') + S.stop; seg(); ta.focus(); } };
  form.addEventListener('submit', function (e) {
    if (nseg > 10) { e.preventDefault(); return; }
    var o = isOpt(), mine = kind() === 'mine'; $('#sms-optok').value = o && mine ? '1' : '';
    if (o && !mine) { e.preventDefault(); window.aiToast && window.aiToast(S.blocked, 'error'); return; }
    var q = (o ? S.optConfirm + '\n' : '') + f(mine ? S.mineQ : S.paidQ, '\u2066' + to.value.trim() + '\u2069', nseg); if (!(window.fxGate ? fxGate(e, q, { danger: false }) : confirm(q))) e.preventDefault(); });

  /* قوالب */
  // القوالب على الخادم لكل فريق الشركة. ما حُفظ قديمًا في هذا المتصفح يبقى ظاهرًا حتى يُحذف
  var KEY = 'sms_tpl_' + X.ws, tBox = $('#sms-tpl'), srv = X.tpl || [];
  function tpls() { return srv.concat(store(KEY) || []); }
  function api(d) {
    var fd = new FormData(); fd.append('_csrf', X.csrf); Object.keys(d).forEach(function (k) { fd.append(k, d[k]); });
    return fetch(X.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw new Error(j.error || S.err); srv = j.list || []; paintTpl(); return j; })
      .catch(function (e) { window.aiToast && window.aiToast(e instanceof SyntaxError || e instanceof TypeError ? S.err : e.message, 'error'); return null; });
  }
  function ask(msg, o) { return window.fxAsk ? window.fxAsk(msg, o || {}) : Promise.resolve(o && o.input != null ? prompt(msg, o.input) : confirm(msg)); }
  function paintTpl() {
    tBox.innerHTML = tpls().map(function (t, i) { return '<span class="inline-flex items-center rounded-full bg-ink-50 text-xs"><button type="button" data-i="' + i + '" class="ps-2.5 min-h-[30px] hover:text-brand-700">' + esc(t.n) + '</button><button type="button" data-d="' + i + '" class="px-2 min-h-[30px] text-ink-500 hover:text-red-600" title="' + esc(S.del) + '" aria-label="' + esc(S.del + ' ' + t.n) + '">×</button></span>'; }).join('');
  }
  tBox.addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return; var L = tpls();
    if (b.dataset.i != null) { ta.value = L[+b.dataset.i].t; seg(); ta.focus(); }
    if (b.dataset.d != null) { var i = +b.dataset.d, x = L[i]; ask(f(S.delAsk, x.n), { danger: true }).then(function (y) { if (!y) return; if (i < srv.length) api({ action: 'tpl_del', id: x.id }); else { var old = store(KEY) || []; old.splice(i - srv.length, 1); store(KEY, old); paintTpl(); } }); }
  });
  $('#sms-save').onclick = function () {
    var t = ta.value.trim(); if (!t) return ta.focus();
    ask(S.tplName, { input: t.slice(0, 20) }).then(function (n) {
      n = typeof n === 'string' ? n.trim() : ''; if (!n) return;
      api({ action: 'tpl_save', name: n.slice(0, 30), text: t }).then(function (j) { if (j && window.aiToast) window.aiToast(S.saved, 'ok'); });
    });
  };
  paintTpl(); seg(); paintFrom(); checkOpt();
})();
