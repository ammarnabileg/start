/* إعدادات العملاء: ألوان المراحل بالضغط مع شريط يتغير فورًا، والمسارات، ومعاينة قالب البريد أثناء الكتابة. أسماء الحقول كما هي فالحفظ يعمل دون JS أيضًا. */
(function () {
  var C = window.CSET; if (!C) return; var T = C.T;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return [].slice.call((r || document).querySelectorAll(s)); }
  function form(a) { var i = $('input[name=action][value="' + a + '"]'); return i ? i.form : null; }
  if (window.__csetOn === document.getElementById('cs-grid')) return; window.__csetOn = document.getElementById('cs-grid');

  /* بعد رفض الحفظ: ما كتبه المستخدم يعود إلى خاناته قبل رسم الألوان والمعاينة، ويُعلَّم أنه غير محفوظ في آخر الملف */
  var oldF = C.old && C.old.f && form(C.old.a), oldE = [];
  if (oldF) Object.keys(C.old.f).forEach(function (n) { var x = oldF.elements[n], v = C.old.f[n]; if (!x || !x.tagName) return; if (x.type === 'checkbox') x.checked = !!v; else x.value = v; oldE.push(x); });

  /* استرجاع عميل محذوف أو مدموج */
  var tl = $('.cs-trash'), say = function (m, k) { (window.fxToast || function () {})(m, k); };
  function post(o) { var f = new FormData(); f.append('_csrf', tl ? tl.dataset.csrf : $('[name=_csrf]').value); Object.keys(o).forEach(function (k) { [].concat(o[k]).forEach(function (v) { f.append(k, v); }); }); return fetch(tl ? tl.dataset.api : location.href.split('#')[0], { method: 'POST', body: f, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then(function (r) { return r.json(); }).catch(function () { return { ok: false, error: T.err }; }); }
  if (tl) (function () { var q = $('#tr-q'), all = $('#tr-all'), bs = $('#tr-sel'), more = $('#tr-more'), nb = $('#tr-n'), seq = 0, tm;
    function picked() { return $$('input:checked', tl).map(function (x) { return x.value; }); }
    function sync() { var n = picked().length, t = $$('input', tl).length; bs.hidden = !n; bs.textContent = T.backN.replace('%s', n); all.checked = n > 0 && n === t; all.indeterminate = n > 0 && n < t; }
    function load(add) { var my = ++seq; return fetch(tl.dataset.api + (tl.dataset.api.indexOf('?') < 0 ? '?' : '&') + 'ajax=trash&q=' + encodeURIComponent(q.value.trim()) + '&off=' + (add ? tl.querySelectorAll('[data-back]').length : 0), { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) { if (my !== seq) return; if (!j.ok) return say(j.error || T.err, 'error');
      if (add) tl.insertAdjacentHTML('beforeend', j.html); else tl.innerHTML = j.html || '<li>' + esc(T.tNone) + '</li>'; nb.textContent = j.n.toLocaleString('en-US'); more.hidden = tl.querySelectorAll('[data-back]').length >= j.n; sync(); }).catch(function () { say(T.err, 'error'); }); }
    function back(ids, btn) { if (!ids.length || btn.disabled) return; btn.disabled = true; var i = 0, done = 0, bad = 0, er = '', note = '';
      // دفعات من 20: لا يطول الطلب الواحد
      (function next() { var c = ids.slice(i, i + 20); if (!c.length) return end(); i += 20; post({ action: 'trash_back', 'ids[]': c }).then(function (j) { if (!j.ok) { er = j.error || T.err; bad += ids.length - i + c.length; return end(); } done += j.done.length; bad += j.failed; er = j.error || er; note = j.note || note; next(); }); })();
      function end() { btn.disabled = false; if (done) say(T.backDone.replace('%s', done) + (note ? ' ' + note : ''), 'success'); if (bad) say(T.backBad.replace('%s', bad) + (er ? '. ' + er : ''), 'error'); load(false); } }
    tl.addEventListener('click', function (e) { var b = e.target.closest('[data-back]'); if (b) back([b.dataset.back], b); });
    tl.addEventListener('change', sync); all.addEventListener('change', function () { $$('input', tl).forEach(function (x) { x.checked = all.checked; }); sync(); });
    bs.addEventListener('click', function () { back(picked(), bs); }); more.addEventListener('click', function () { load(true); }); q.addEventListener('input', function () { clearTimeout(tm); tm = setTimeout(function () { load(false); }, 250); }); sync(); })();
  /* ترتيب الصفوف: زرّا تقديم وتأخير، والترتيب في حقل ord */
  function movers(rows, f, onMove) { var ord = f.elements.ord; if (!ord) return; var mv = rows.filter(function (r) { return !r.hasAttribute('data-fix'); });
    function keys() { return $$('[data-k]', f).map(function (r) { return r.dataset.k; }); }
    function draw() { var l = $$('[data-k]', f).filter(function (r) { return mv.indexOf(r) >= 0; }); l.forEach(function (r, i) { var b = $$('.sl-mv button', r); b[0].disabled = !i; b[1].disabled = i === l.length - 1; }); onMove && onMove(); }
    if (oldF === f && ord.value !== keys().join(',')) ord.value.split(',').reduce(function (p, k) { var r = rows.filter(function (x) { return x.dataset.k === k; })[0]; if (r && p) p.after(r); return r || p; }, null);
    rows.forEach(function (r) { var nm = (r.querySelector('input[type=text],input:not([type])') || {}).value || '', s = document.createElement('span'); s.className = 'sl-mv';
      if (mv.indexOf(r) >= 0) s.innerHTML = ['up', 'down'].map(function (x) { return '<button type="button" data-mv="' + x + '" aria-label="' + esc(T[x].replace('%s', nm)) + '">' + (x === 'up' ? '▲' : '▼') + '</button>'; }).join('');
      var at = r.querySelector('.cs-del,.ls-del') || r.lastElementChild; at.before(s); });
    f.addEventListener('click', function (e) { var b = e.target.closest('[data-mv]'); if (!b) return; var r = b.closest('[data-k]'), l = $$('[data-k]', f).filter(function (x) { return mv.indexOf(x) >= 0; }), i = l.indexOf(r), o = l[b.dataset.mv === 'up' ? i - 1 : i + 1]; if (!o) return;
      if (b.dataset.mv === 'up') o.before(r); else o.after(r); ord.value = keys().join(','); draw(); (b.disabled ? $$('.sl-mv button', r).filter(function (x) { return !x.disabled; })[0] || b : b).focus(); ord.dispatchEvent(new Event('change', { bubbles: true })); });
    draw(); }
  /* زر حذف بدل مربع الاختيار */
  function trash(cb) { var row = cb.closest('div'), lb = cb.closest('label'); if (!lb) return; lb.className = 'cs-del'; lb.title = lb.title || T.del; lb.lastChild.nodeType === 3 && (lb.lastChild.textContent = ''); if (cb.disabled) lb.style.opacity = '.4';
    lb.insertAdjacentHTML('beforeend', ic('trash'));
    cb.classList.add('sr-only'); cb.addEventListener('change', function () { row.classList.toggle('cs-gone', cb.checked); }); }

  /* ---------- المراحل ---------- */
  var fs = form('stages');
  if (fs) { fs.classList.add('cs-st');
    var steps = $$('#stages .st-step');
    var rows = $$('div.flex', fs).filter(function (r) { return r.querySelector('[name^="label["]'); });
    function sw(sel, onPick) { sel.classList.add('hidden'); var box = document.createElement('div'); box.className = 'sl-sw'; box.hidden = true;
      // زر واحد باسم اللون يفتح لوحة الألوان، بدل 12 نقطة صغيرة في كل صف
      var btn = document.createElement('button'), nm = sel.getAttribute('aria-label') || ''; btn.type = 'button'; btn.className = 'sl-cb'; btn.setAttribute('aria-expanded', 'false');
      var face = function () { btn.innerHTML = '<i class="' + esc(C.pal[sel.value]) + '"></i><span>' + esc(C.cn[sel.value] || sel.value) + '</span>'; btn.setAttribute('aria-label', nm + ': ' + (C.cn[sel.value] || sel.value)); }; face();
      var flip = function (open) { $$('.sl-sw', fs).forEach(function (x) { if (x !== box) { x.hidden = true; x.previousElementSibling.setAttribute('aria-expanded', 'false'); } }); box.hidden = !open; btn.setAttribute('aria-expanded', String(open)); };
      btn.addEventListener('click', function () { flip(box.hidden); if (!box.hidden) (box.querySelector('.on') || box.firstChild).focus(); });
      box.addEventListener('keydown', function (e) { if (e.key === 'Escape') { flip(false); btn.focus(); } });
      box.innerHTML = [].map.call(sel.options, function (o) { return '<button type="button" data-c="' + o.value + '" class="' + esc(C.pal[o.value]) + (o.selected ? ' on' : '') + '" title="' + esc(C.cn[o.value] || o.value) + '" aria-label="' + esc(C.cn[o.value] || o.value) + '" aria-pressed="' + o.selected + '">' + esc(C.cn[o.value] || o.value) + '</button>'; }).join('');
      box.addEventListener('click', function (e) { var b = e.target.closest('[data-c]'); if (!b) return; sel.value = b.dataset.c; $$('[data-c]', box).forEach(function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', x === b); }); face(); flip(false); btn.focus(); onPick && onPick(b.dataset.c); });
      sel.after(btn); btn.after(box); return box; }
    // الشريط العلوي هو المعاينة نفسها: يتغير اسم المرحلة ولونها فيه أثناء الكتابة
    rows.forEach(function (r, i) { r.__st = steps[i]; });
    function paint() { rows.forEach(function (r) { var st = r.__st, p = r.querySelector('span.rounded-full'); if (!st || !p) return;
      st.querySelector('b').textContent = p.textContent; st.querySelector('.st-dot').className = 'st-dot ' + p.className.replace(/\b(rounded-full|hidden|st-pill|w-24|shrink-0|text-center|text-\[11px\]|px-2|py-0\.5)(?=\s|$)/g, ''); st.style.opacity = r.classList.contains('cs-gone') ? '.35' : ''; }); }
    rows.forEach(function (r, ri) { var p = r.querySelector('span.rounded-full'), inp = r.querySelector('[name^="label["]'), sel = r.querySelector('select');
      p.classList.add('hidden'); r.classList.add('cs-row'); r.insertAdjacentHTML('afterbegin', '<span class="sl-no" aria-hidden="true">' + (ri + 1) + '</span>');
      if (oldF === fs) p.className = 'rounded-full hidden ' + C.pal[sel.value];
      sw(sel, function (c) { p.className = 'rounded-full hidden ' + C.pal[c]; paint(); });
      inp.addEventListener('input', function () { p.textContent = inp.value || '…'; paint(); });
      var n = r.querySelector('.w-10'); if (n) n.className = 'cs-cnt';
      var d = r.querySelector('input[name^="del["]'); if (d) { trash(d); d.addEventListener('change', paint); } });
    if (fs.new_label) { sw(fs.new_color, paint); fs.new_label.addEventListener('input', paint); fs.new_label.closest('div').classList.add('cs-add'); }
    // ترتيب الصفوف يغيّر الشريط العلوي والأرقام معًا
    movers(rows, fs, function () { $$('[data-k]', fs).forEach(function (r, i) { var no = r.querySelector('.sl-no'); if (no) no.textContent = i + 1; if (r.__st) { r.__st.parentNode.appendChild(r.__st); r.__st.querySelector('.st-dot').textContent = i + 1; } }); });
    // إلى أين ينتقل عملاء المرحلة المحذوفة، في سؤال التأكيد نفسه
    moveAsk(fs, 'del', 'sto', 'new', T.sdel, T.sdel0);
    paint(); }

  /* ---------- مسارات المبيعات ---------- */
  var fp = form('pipes');
  if (fp) { fp.classList.add('cs-pp'); $$('[name^="pl["]', fp).forEach(function (i) { var r = i.closest('div'); r.classList.add('cs-pipe'); r.insertAdjacentHTML('afterbegin', '<span class="cs-pi">' + ic('route') + '</span>');
      var d = r.querySelector('[name^="pdel["]'); if (d) trash(d); else r.insertAdjacentHTML('beforeend', '<em class="cs-main">' + esc(T.main) + '</em>'); });
    if (fp.new_pipe) fp.new_pipe.classList.add('cs-addin');
    movers($$('[data-k]', fp), fp); moveAsk(fp, 'pdel', 'pto', 'sales', T.pdel, T.pdel0); }

  /* ---------- مراحل كل مسار: إخفاء مرحلة فيها عملاء يسأل إلى أين ينتقلون ---------- */
  var fq = form('pstages');
  if (fq) { var hid = $$('[name^="on["][data-n]', fq).filter(function (x) { return x.checked || (oldF === fq && x.defaultChecked); }), pask = function () { var m = [];
      hid.forEach(function (x) { var s = fq.elements[x.name.replace('on[', 'hto[')], p = x.closest('.ps-p'); if (!s) return; s.hidden = x.checked; if (x.checked) return;
        [].forEach.call(s.options, function (o) { var c = fq.elements['on[' + p.dataset.p + '~' + o.value + ']']; o.disabled = !!(c && !c.checked); if (o.disabled && o.selected) s.value = 'new'; });
        m.push(T.phid.replace('%s', x.dataset.pn).replace('%p', p.querySelector('summary b').textContent).replace('%n', (+x.dataset.n).toLocaleString('en-US')).replace('%t', s.selectedOptions[0].textContent.replace(/^[^:]*:\s*/, ''))); });
      if (m.length) fq.setAttribute('data-confirm', m.join(' ') + ' ' + T.go); else fq.removeAttribute('data-confirm'); };
    fq.addEventListener('change', pask); pask(); if (oldF === fq) oldE.forEach(function (x) { var d = x.closest('.ps-p'); if (d) d.open = true; }); }

  /* ---------- أسباب الخسارة: تأكيد قبل إخفائها كلها أو حذف سبب ---------- */
  var fl = form('lost');
  if (fl) { movers($$('[data-k]', fl), fl);
    var lask = function () { var on = $$('[name^="on["]:not(:disabled)', fl).filter(function (x) { var d = fl.elements[x.name.replace('on[', 'del[')]; return x.checked && !(d && d.checked); }), del = $$('[name^="del["]:checked', fl), m = [];
      if (del.length) m.push(T.ldel); if (!on.length) m.push(T.lone); if (m.length) { fl.setAttribute('data-confirm', m.join(' ') + ' ' + T.go); fl.toggleAttribute('data-confirm-danger', !!del.length); } else fl.removeAttribute('data-confirm'); };
    fl.addEventListener('change', lask); lask(); }
  // سؤال التأكيد يذكر عدد العملاء ووجهتهم
  function moveAsk(f, dn, tn, dft, one, none) { var q0 = f.getAttribute('data-confirm'), del = $$('[name^="' + dn + '["]', f), ask = function () { var m = [];
      del.forEach(function (x) { var s = f.elements[x.name.replace(dn, tn)], n = +x.dataset.n || 0; s.hidden = !(x.checked && n); if (!x.checked) return;
        [].forEach.call(s.options, function (o) { var d = f.elements[dn + '[' + o.value + ']']; o.disabled = !!(d && d.checked); if (o.disabled && o.selected) s.value = dft; });
        m.push((n ? one : none).split('%s').join(x.dataset.pn).replace('%n', n.toLocaleString('en-US')).replace('%t', s.selectedOptions[0] ? s.selectedOptions[0].textContent.replace(/^[^:]*:\s*/, '') : '')); });
      if (m.length) f.setAttribute('data-confirm', m.join(' ') + ' ' + T.go); else if (q0) f.setAttribute('data-confirm', q0); };
    f.addEventListener('change', ask); ask(); }

  /* ---------- قالب الإيميل ---------- */
  var fm = form('mailtpl');
  if (fm) { var pvBox = $('#mt-pv');
    function mail() { if (!pvBox) return; var on = fm.on.checked, col = /^#[0-9a-f]{6}$/i.test(fm.color.value) ? fm.color.value : '#078248', lg = fm.logo.value.trim(), sig = fm.sig.value.trim(), ft2 = fm.footer.value.trim();
      var body = '<div style="font-size:15px;line-height:1.8">' + esc(T.mailBody).replace(/\n/g, '<br>') + '</div>', un = '<a style="color:rgb(var(--ink-600))">' + esc(T.unsub) + '</a>';
      pvBox.innerHTML = !on ? '<div style="padding:20px;font-family:Tahoma,Arial,sans-serif">' + body + '<p style="font-size:12px;color:rgb(var(--ink-600));margin-top:24px">' + un + '</p></div>' :
        '<div style="background:rgb(var(--ink-100));padding:20px 12px"><div style="max-width:600px;margin:0 auto;background:rgb(var(--surface));border-radius:14px;overflow:hidden;font-family:Tahoma,Arial,sans-serif;box-shadow:0 8px 24px -12px rgb(0 0 0/.2)">' +
        '<div style="background:' + col + ';padding:18px 24px;transition:background .3s">' + (/^https?:\/\//i.test(lg) ? '<img src="' + esc(lg) + '" alt="" style="max-height:44px;max-width:180px">' : '<b style="font-size:18px;color:#fff">' + esc(C.ws) + '</b>') + '</div>' +
        '<div style="padding:24px;color:rgb(var(--ink-900))">' + body + (sig ? '<div style="margin-top:20px;padding-top:14px;border-top:1px solid rgb(var(--ink-200));color:rgb(var(--ink-600));font-size:14px">' + esc(sig).replace(/\n/g, '<br>') + '</div>' : '') +
        '<p style="margin-top:18px"><a style="display:inline-block;background:' + col + ';color:#fff;padding:10px 18px;border-radius:10px;font-size:14px;text-decoration:none">' + esc(T.cta) + '</a></p></div>' +
        '<div style="padding:14px 24px;background:rgb(var(--ink-50));font-size:11px;color:rgb(var(--ink-600))">' + (ft2 ? esc(ft2) + '<br>' : '') + un + '</div></div></div>'; }
    var cl = fm.color; if (cl) { var row = document.createElement('div'); row.className = 'cs-cols'; row.innerHTML = C.brand.map(function (c) { return '<button type="button" style="background:' + c + '" data-mc="' + c + '" aria-label="' + esc(String(T.colr).replace('%s', c)) + '"></button>'; }).join(''); cl.closest('div').after(row);
      row.addEventListener('click', function (e) { var b = e.target.closest('[data-mc]'); if (!b) return; cl.value = b.dataset.mc; mail(); brand(); });
      var brand = function () { $$('[data-mc]', row).forEach(function (x) { var on = x.dataset.mc.toLowerCase() === cl.value.toLowerCase(); x.setAttribute('aria-pressed', on); x.classList.toggle('sl-on', on); }); }; cl.addEventListener('input', brand); brand(); }
    // اللوجو: من مكتبة الوسائط (رفع أو اختيار) بدل ما يلصق رابط
    var lg = fm.logo; if (lg) { lg.classList.add('hidden'); var lb2 = lg.closest('label'), box2 = document.createElement('div'); box2.className = 'cs-logo';
      function drawLogo() { var u = lg.value.trim(); box2.innerHTML = (u ? '<img src="' + esc(u) + '" alt="">' : '<span class="cs-logo-ph">' + ic('image', 'w-6 h-6') + '</span>') +
        '<div class="flex flex-col gap-1"><button type="button" class="btn-ghost !py-1 !text-xs" data-lpick' + '>' + ic('upload') + ' ' + esc(u ? T.logoCh : T.logoUp) + '</button>' + (u ? '<button type="button" class="text-[11px] text-red-600" data-lrm>' + esc(T.logoRm) + '</button>' : '') + '</div>'; }
      lb2.appendChild(box2); drawLogo();
      box2.addEventListener('click', function (e) {
        if (e.target.closest('[data-lrm]')) { lg.value = ''; drawLogo(); lg.dispatchEvent(new Event('input', { bubbles: true })); return; }
        if (!e.target.closest('[data-lpick]') || !window.mediaLoad) return;
        mediaLoad(function () { mediaPick({ accept: 'image', public: true }).then(function (r) { if (!r || !r[0]) return; var u = r[0].url || ''; if (u && !/^https?:/i.test(u)) u = new URL(u, location.href).href;
          lg.value = u; drawLogo(); lg.dispatchEvent(new Event('input', { bubbles: true })); }); }); }); }
    var tb = $('#mt-test'); if (tb) tb.addEventListener('click', function () { tb.disabled = true; post({ action: 'mail_test', on: fm.on.checked ? 1 : '', color: fm.color.value, logo: fm.logo.value, sig: fm.sig.value, footer: fm.footer.value }).then(function (j) { tb.disabled = false; say(j.ok ? j.msg : j.error || T.err, j.ok ? 'success' : 'error'); }); });
    var tg = fm.on; if (tg) { var lb = tg.closest('label'); lb.classList.add('hx-sw'); tg.after(document.createElement('i')); }
    fm.addEventListener('input', mail); fm.addEventListener('change', mail); mail(); }

  /* ---------- الحفظ: الزر يعمل عند وجود تغيير، وتنبيه قبل ترك تعديلات غير محفوظة ---------- */
  var dirty = false, sending = false;
  $$('#cs-grid form[method=post]').forEach(function (f) { var b = f.querySelector('.btn-primary');
    f.addEventListener('submit', function (e) { setTimeout(function () { if (e.defaultPrevented) return; sending = true; var x = b || f.querySelector('button'); if (x) x.disabled = true; }, 0); });
    if (!b) return; b.classList.add('cs-save'); b.disabled = true; var on = function () { b.disabled = false; b.classList.add('dirty'); dirty = true; };
    f.addEventListener('input', on); f.addEventListener('change', on); f.addEventListener('click', function (e) { if (e.target.closest('[data-c],[data-mc]')) on(); }); });
  oldE.forEach(function (x) { x.dispatchEvent(new Event(x.type === 'checkbox' || x.tagName === 'SELECT' ? 'change' : 'input', { bubbles: true })); });
  window.addEventListener('beforeunload', function (e) { if (dirty && !sending && document.getElementById('cs-grid') === window.__csetOn) { e.preventDefault(); e.returnValue = T.leave; } });
  window.addEventListener('pageshow', function (e) { if (e.persisted) { sending = false; $$('#cs-grid button').forEach(function (b) { b.disabled = false; }); } });
  $$('[data-dev]').forEach(function (b) { b.addEventListener('click', function () { var w = b.closest('.mt-side'); $$('[data-dev]', w).forEach(function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', x === b); }); w.classList.toggle('mob', b.dataset.dev === 'm'); }); });
  // التبويب المفتوح
  var nav = $('#cs-nav'); function mark() { var h = location.hash || '#stages'; $$('a', nav).forEach(function (a) { var on = a.getAttribute('href') === h; a.classList.toggle('on', on); if (on) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); }); }
  if (nav) { mark(); window.addEventListener('hashchange', mark); }
  // داخل لوحة المصادر: نعرض الأقسام المطلوبة فقط (#stages,pipes) بشكل اللوحة نفسها
  if (window.self !== window.top) { document.documentElement.classList.add('cs-embed'); if (nav) nav.classList.add('hidden'); var want = decodeURIComponent(location.hash.replace('#', '')).split(',').filter(function (x) { return document.getElementById(x); });
    if (want.length) $$('#cs-grid > section[id]').forEach(function (s) { var on = want.indexOf(s.id) >= 0; s.classList.toggle('hidden', !on); if (on) s.classList.remove('xl:col-span-2'); });
    var g = $('#cs-grid'); if (g) g.className = 'grid gap-3'; }
})();
