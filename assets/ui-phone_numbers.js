/* أرقام التليفون: نسخ، فلترة، ومعالج شراء تفاعلي.
   الشراء نفسه بيحصل بس لما صاحب الشركة يعلّم على التأكيد ويدوس شراء ويوافق على رسالة التأكيد. */
(function () {
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function f(str) { var a = [].slice.call(arguments, 1), i = 0; return String(str).replace(/%s/g, function () { return a[i++]; }); }
  function lat(s) { return String(s || '').replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }).replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); }); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  var X = window.PHX || {}, B = window.PHB;

  /* نسخ الرقم */
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('.ph-copy'); if (!b) return;
    var v = b.dataset.v;
    (navigator.clipboard ? navigator.clipboard.writeText(v) : Promise.reject()).then(function () { window.aiToast && window.aiToast(X.copied, 'ok'); }, function () { window.aiToast && window.aiToast(X.copyFail, 'error'); });
  });

  /* فلترة أرقامك */
  var flt = $('#ph-filter');
  if (flt) flt.addEventListener('input', function () {
    var s = lat(flt.value).toLowerCase().replace(/[\s+()-]/g, ''), n = 0;
    $$('.ph-card').forEach(function (c) { var ok = !s || c.dataset.q.replace(/\s/g, '').indexOf(s) > -1; c.style.display = ok ? '' : 'none'; if (ok) n++; });
    $('#ph-fnone').classList.toggle('hidden', n > 0);
  });

  if (!B) return;
  var S = B.s;
  function money(c) { return c == null ? '-' : '$' + (c / 100).toFixed(2); }

  // البحث يعيد تحميل الصفحة: زر البحث يقول إن الطلب جارٍ
  var sform = $('#ph-search'); if (sform) sform.addEventListener('submit', function () { var b = $('button.btn-primary', sform); if (!b) return; b.dataset.l = b.textContent; b.textContent = document.documentElement.lang === 'ar' ? 'جارٍ البحث…' : 'Searching…'; b.setAttribute('aria-busy', 'true'); setTimeout(function () { b.disabled = true; }, 0); });
  window.addEventListener('pageshow', function (e) { var b = sform && $('button.btn-primary', sform); if (e.persisted && b && b.dataset.l) { b.textContent = b.dataset.l; b.disabled = false; b.removeAttribute('aria-busy'); } });

  /* ---------- الدولة: بحث ---------- */
  var cq = $('#ph-cq');
  if (cq) cq.addEventListener('input', function () {
    var s = cq.value.trim().toLowerCase(), n = 0;
    $$('.ph-c').forEach(function (l) { var ok = !s || l.dataset.q.indexOf(s) > -1; l.style.display = ok ? '' : 'none'; if (ok) n++; });
    $('#ph-cnone').classList.toggle('hidden', n > 0);
  });
  var checked = $('.ph-c input:checked'); if (checked) { var cl = $('#ph-clist'), row = checked.closest('.ph-c'); cl.scrollTop = row.offsetTop - cl.offsetTop - 40; } // داخل القائمة فقط، دون تحريك الصفحة

  /* ---------- النوع: أزرار حسب الدولة ---------- */
  var tBox = $('#ph-types'), tNote = $('#ph-tnote');
  function paintTypes() {
    var cc = ($('.ph-c input:checked') || {}).value, c = B.countries[cc]; if (!tBox) return;
    var cur = tBox.dataset.cur || '', ts = c ? c.types : [];
    if (cur && !ts.some(function (t) { return t.t === cur; })) cur = '';
    var opts = [{ t: '', cents: c ? c.cents : null, label: S.def }].concat(ts.map(function (t) { return { t: t.t, cents: t.cents, sms: t.sms, kyc: t.kyc, label: B.types[t.t] || t.t }; }));
    tBox.innerHTML = opts.map(function (o) {
      return '<label class="cursor-pointer"><input type="radio" name="numberType" value="' + esc(o.t) + '" class="peer sr-only"' + (o.t === cur ? ' checked' : '') + '>'
        + '<span class="inline-flex flex-col rounded-xl border border-ink-200 px-3 py-2 text-sm hover:border-brand-400 peer-checked:border-brand-600 peer-checked:bg-brand-50 peer-checked:text-brand-700 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-300 transition">'
        + '<span class="font-medium">' + esc(o.label) + '</span><span class="text-[11px]">' + esc(f(S.perMonth, '\u2066' + money(o.cents) + '\u2069')) + '</span></span></label>';
    }).join('');
    var note = function () {
      var v = ($('input[name=numberType]:checked', tBox) || {}).value || '', t = ts.filter(function (x) { return x.t === v; })[0];
      var parts = [];
      if (t && t.sms === false) parts.push('<span class="text-ink-500">' + esc(S.noSms) + '</span>');
      if (t ? t.kyc : (c && c.kyc)) parts.push('<span class="text-amber-700">' + esc(S.kyc) + '</span>');
      tNote.innerHTML = parts.join(' · ');
      tBox.dataset.cur = v;
    };
    tBox.onchange = note; note();
  }
  $$('.ph-c input').forEach(function (i) { i.addEventListener('change', paintTypes); });
  paintTypes();

  /* ---------- النتايج: أرقام مميزة + بحث بالأرقام ---------- */
  function nice(d) {
    // بنبص على آخر 4 أرقام بس (اللي قبلها كود المنطقة والسنترال)
    var e = d.slice(-4);
    return /(\d)\1\1/.test(e) || /00$/.test(e) || /^(0123|1234|2345|3456|4567|5678|6789|9876|8765|7654|6543|5432|4321)$/.test(e) || /^(\d)(\d)\1\2$/.test(e) || /^(\d)(\d)\2\1$/.test(e);
  }
  var cards = $$('.ph-n'), nq = $('#ph-nq'), onlyNice = $('#ph-nice');
  cards.forEach(function (l) { if (nice(l.dataset.num)) { l.dataset.nice = 1; $('.ph-badge', l).innerHTML = '<span class="rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-[11px]">' + esc(S.nice) + '</span>'; } });
  function filterRes() {
    var s = nq ? lat(nq.value).replace(/\D/g, '') : '', on = onlyNice && onlyNice.checked, shown = 0;
    cards.forEach(function (l) {
      var ok = (!s || l.dataset.num.indexOf(s) > -1) && (!on || l.dataset.nice);
      l.style.display = ok ? '' : 'none'; if (ok) shown++;
      var dig = $('.ph-dig', l), raw = $('input', l).value;
      if (s && ok) {
        // نعلّم الجزء المطابق جوه الرقم
        var out = '', digits = 0, start = l.dataset.num.indexOf(s);
        for (var i = 0; i < raw.length; i++) { var ch = raw[i], isD = /\d/.test(ch); if (isD) { if (digits === start) out += '<mark class="bg-amber-200 rounded px-0.5">'; } out += esc(ch); if (isD) { digits++; if (digits === start + s.length) out += '</mark>'; } }
        dig.innerHTML = out;
      } else dig.textContent = raw;
    });
    var none = $('#ph-none'); if (none) none.style.display = shown ? 'none' : '';
  }
  if (nq) nq.addEventListener('input', filterRes);
  if (onlyNice) onlyNice.addEventListener('change', filterRes);

  /* ---------- ملخص الشراء ---------- */
  var form = $('#ph-buyform'), sel = $('#ph-sel'), ok = $('#ph-ok'), btn = $('#ph-buybtn');
  if (form && sel) {
    var stale = false, sf = $('#ph-search'), was = new URLSearchParams(new FormData(sf)).toString();
    // تغيير شروط البحث بعد ظهور النتائج: لا شراء قبل بحث جديد
    sf.addEventListener('change', function () { stale = new URLSearchParams(new FormData(sf)).toString() !== was; $('#ph-stale').classList.toggle('hidden', !stale); form.classList.toggle('opacity-50', stale); paintSel(); });
    var paintSel = function () {
      var r = $('input[name=phoneNumber]:checked', form);
      sel.textContent = r ? r.value : S.pick;
      if (r) { var m = r.dataset.cents !== ''; $('#ph-m').textContent = r.dataset.money; $('#ph-y').textContent = r.dataset.year; $('#ph-price').value = r.dataset.cents; $('#ph-oktxt').textContent = m ? f(S.okTxt, r.dataset.money) : S.noPrice; }
      if (btn) btn.disabled = stale || !(r && ok.checked && r.dataset.cents !== '');
      var kg = $('#ph-kyc-go'); if (kg) kg.href = kg.dataset.base + (r ? '&phoneNumber=' + encodeURIComponent(r.value) : '');
    };
    form.addEventListener('change', paintSel);
    form.addEventListener('submit', function (e) {
      var r = $('input[name=phoneNumber]:checked', form);
      if (stale || !r || !ok.checked) { e.preventDefault(); return; }
      var q = f(S.confirm, r.value, r.dataset.money);
      if (!(window.fxGate ? fxGate(e, q, { danger: false }) : confirm(q))) { e.preventDefault(); return; }
      if (btn) btn.disabled = true; // منع الضغط مرتين
    });
    paintSel();
  }
})();
