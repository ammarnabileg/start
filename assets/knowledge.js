/* قاعدة المعرفة: تنقل بين الأقسام، حفظ تلقائي، رفع ملفات، وتجربة الرد */
(function () {
  var K = window.KB, root = document.getElementById('kb'); if (!root || !K) return;
  var csrf = function () { return (document.querySelector('meta[name=csrf-token]') || {}).content || ''; };
  function say(m) { if (window.aiToast) aiToast(m); else if (window.fxToast) fxToast(m, 'info'); }
  function ask(m, o) { return window.fxAsk ? fxAsk(m, o || {}) : Promise.resolve(window.confirm(m)); }
  function post(fd) { return fetch('index.php?p=knowledge', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) { return r.json().catch(function (e) { if ((r.status === 419 || r.status === 401) && K.expired) return { error: K.expired }; throw e; }); }).then(function (j) { if (j && j.cut && K.cutNote) say(K.cutNote); return j || {}; }); }

  // التنقل
  function go(k, push) { // push: اختيار المستخدم يُضاف إلى سجل المتصفح، فيعود «رجوع» إلى القسم السابق
    root.querySelectorAll('[data-kb]').forEach(function (s) { s.classList.toggle('hidden', s.dataset.kb !== k); });
    root.querySelectorAll('.kb-tab').forEach(function (b) { var on = b.dataset.kbGo === k; b.classList.toggle('bg-brand-50', on); b.classList.toggle('text-brand-700', on); b.classList.toggle('font-medium', on); if (on) b.setAttribute('aria-current', 'page'); else b.removeAttribute('aria-current'); });
    history[push && location.hash !== '#' + k ? 'pushState' : 'replaceState'](null, '', '#' + k); var cf = root.querySelector('.kb-form[data-section="' + k + '"][data-cold]'); if (cf) setTimeout(function () { K.warm(cf).catch(function () {}); }, 0); var ks = document.getElementById('kb-sel'); if (ks) ks.value = k;
  }
  // على الجوال: قائمة منسدلة بكل الأقسام بدل شريط لا يظهر منه إلا قسم أو اثنان
  (function () { var nav = document.getElementById('kb-nav'); if (!nav) return; var sel = document.createElement('select'); sel.id = 'kb-sel'; sel.className = 'input'; sel.setAttribute('aria-label', K.secs || ''); var grp = sel;
    [].forEach.call(nav.children, function (el) { if (el.matches('.kb-tab')) { var o = document.createElement('option'); o.value = el.dataset.kbGo; o.textContent = (el.querySelector('.kb-dot.bg-lime-500') ? '✓ ' : '') + (el.querySelector('span.flex-1') || el).textContent.trim(); grp.appendChild(o); } else if (el.textContent.trim()) { grp = document.createElement('optgroup'); grp.label = el.textContent.trim(); sel.appendChild(grp); } else grp = sel; });
    nav.before(sel); sel.addEventListener('change', function () { go(sel.value, true); }); })();
  document.addEventListener('click', function (e) { var b = e.target.closest('[data-kb-go]'); if (b) { go(b.dataset.kbGo, true); if (innerWidth < 1024) root.scrollIntoView({ behavior: 'smooth' }); } });
  function fromHash() { var start = location.hash.slice(1); if (!start || !root.querySelector('[data-kb="' + start + '"]')) start = 'files'; go(start); }
  fromHash(); window.addEventListener('hashchange', fromHash);

  function progress() {
    var dots = root.querySelectorAll('.kb-dot'), done = 0; dots.forEach(function (d) { if (d.classList.contains('bg-lime-500')) done++; });
    document.getElementById('kb-done').textContent = Math.round(100 * done / K.total);
    var ms = document.getElementById('kb-miss'), left = 0; if (ms) { ms.querySelectorAll('[data-miss]').forEach(function (b) { var d = root.querySelector('[data-dot="' + b.dataset.miss + '"]'); b.hidden = !!d && d.classList.contains('bg-lime-500'); if (!b.hidden) left++; }); ms.hidden = !left; }
    document.getElementById('kb-ring').setAttribute('stroke-dasharray', (97.4 * done / K.total).toFixed(1) + ' 97.4');
  }
  function dot(k, ok) { var so = document.querySelector('#kb-sel option[value="' + k + '"]'); if (so) so.textContent = (ok ? '✓ ' : '') + so.textContent.replace(/^✓ /, ''); var d = root.querySelector('[data-dot="' + k + '"]'); if (d) { d.classList.toggle('bg-lime-500', ok); d.classList.toggle('bg-ink-300', !ok); d.setAttribute('aria-label', (ok ? K.stFull : K.stEmpty) || ''); progress(); } }

  // قسم كبير لم يصل مع الصفحة: يُجلب عند فتحه، وقبل أي عمل يقرأ صفوفه. ولا يُحفظ أبدًا قبل وصولها
  var warming = {};
  K.warm = function (form) {
    if (form.dataset.cold === undefined) return Promise.resolve(form);
    var k = form.dataset.section, g = k === 'pos_offers' ? 'services' : k; if (warming[g]) return warming[g].then(function () { return form; });
    var msg = function (t, bad) { root.querySelectorAll('.kb-form[data-cold]').forEach(function (f) { if (f !== form && !(g === 'services' && /^(services|pos_offers)$/.test(f.dataset.section))) return; var m = f.querySelector('.kb-coldmsg'); m.textContent = t + ' '; if (bad) { var b = document.createElement('button'); b.type = 'button'; b.className = 'link'; b.textContent = K.again; b.onclick = function () { K.warm(f).catch(function () {}); }; m.appendChild(b); } }); };
    msg(K.loading);
    warming[g] = fetch(K.rowsU + '&k=' + encodeURIComponent(k), { credentials: 'same-origin' }).then(function (r) { if (!r.ok || r.redirected) throw new Error('rows'); return r.json(); }).then(function (j) {
      if (!j.ok) throw new Error('rows'); var fs = [];
      Object.keys(j.sec).forEach(function (s) {
        var f = root.querySelector('.kb-form[data-section="' + s + '"]'); if (!f || f.dataset.cold === undefined) return;
        (f.querySelector('.kb-scopes') || f.querySelector('.kb-rows')).innerHTML = j.sec[s].html; f.dataset.rev = j.sec[s].rev; delete f.dataset.cold; f.classList.add('kb-many'); var m = f.querySelector('.kb-coldmsg'); if (m) m.remove(); baseRows(f); fs.push(f);
      });
      var dl = document.getElementById('kb-offers'); if (dl && j.sec.services) dl.innerHTML = [].map.call(root.querySelectorAll('.kb-form[data-section="services"] [data-col="name"]'), function (i) { return i.value.trim() ? '<option value="' + esc(i.value.trim()) + '">' : ''; }).join('');
      fs.forEach(function (f) { f.dispatchEvent(new Event('kb:warm')); }); return form;
    });
    var done = function () { delete warming[g]; }; warming[g].then(done, function () { done(); msg(K.rowsErr, true); }); return warming[g];
  };
  // الحفظ التلقائي (بعد ما يبطّل كتابة بثانية)
  function rowVals(row) { var o = {}; row.querySelectorAll('[data-col]').forEach(function (el) { o[el.dataset.col] = el.value; }); return o; }
  function rowBlank(o) { return !Object.keys(o).some(function (k) { return k !== 'scope' && o[k].trim(); }) && !(o.scope || '').trim(); }
  // رقم كل صف في النسخة المحفوظة ونصه وقتها: ما لم يتغير يُرسل رقمه وحده لا نصه
  function baseRows(form) { form.__base = []; syncScopes(form); form.querySelectorAll('.kb-row').forEach(function (row) { if (row.dataset.i !== undefined && row.dataset.i !== '') { row.__i = +row.dataset.i; row.__v = JSON.stringify(rowVals(row)); form.__base.push([row]); } row.removeAttribute('data-i'); }); }
  function rowsPatch(list) {
    var out = [], last = null;
    list.forEach(function (x) {
      if (x[0].__i === undefined || x[0].__v !== x[1]) { out.push(JSON.parse(x[1])); last = null; return; }
      if (last && last[1] === x[0].__i - 1) last[1]++; else { last = [x[0].__i, x[0].__i]; out.push(last); }
    });
    return JSON.stringify(out);
  }
  function collect(form, full) {
    var fd = new FormData(form);
    // الصفوف بتتبعت JSON واحد: آلاف الخانات المنفصلة PHP بيقطعها (max_input_vars) من غير ما يقول
    syncScopes(form); if (form.dataset.type === 'rows') {
      var list = []; form.querySelectorAll('.kb-row').forEach(function (row) { var o = rowVals(row); if (!rowBlank(o)) list.push([row, JSON.stringify(o)]); });
      form.__sent = list;
      if (form.dataset.rev && !full && !form.__full) fd.append('rows_patch', rowsPatch(list)); else fd.append('rows_json', '[' + list.map(function (x) { return x[1]; }).join(',') + ']');
    }
    fd.append('action', 'kb_save'); fd.append('section', form.dataset.section); fd.append('base', form.dataset.rev || ''); fd.append('_csrf', csrf()); return fd;
  }
  function syncScopes(form) { var oth = (form.querySelector('.kb-scopes') || {}).dataset; oth = oth ? oth.other : '';
    form.querySelectorAll('.kb-scope').forEach(function (g) { var n = g.querySelector('.kb-sc-name').value.trim() || oth; g.querySelectorAll('[data-col=scope]').forEach(function (h) { h.value = n === oth ? '' : n; });
      g.querySelector('.kb-sc-n').textContent = [].filter.call(g.querySelectorAll('[data-col=name]'), function (x) { return x.value.trim(); }).length; }); }
  var timers = {};
  var pending = {}, inflight = 0;
  function mark(form, txt, bad) { var b = form.querySelector('.kb-saved'); if (!b) return; b.textContent = txt; b.classList.remove('opacity-0'); b.classList.toggle('kb-bad', !!bad); }
  // بعد فشل نهائي: زر «أعد الحفظ» بجانب الحالة، ومحاولة تلقائية عند عودة الاتصال
  function failed(form) { form.__failed = true; mark(form, K.notSaved + ' ', true); var b = form.querySelector('.kb-saved'); if (!b) return; var x = document.createElement('button'); x.type = 'button'; x.className = 'link kb-again'; x.textContent = K.saveAgain; x.onclick = function () { doSave(form); }; b.appendChild(x); }
  window.addEventListener('online', function () { root.querySelectorAll('.kb-form').forEach(function (f) { if (f.__failed) doSave(f); }); });
  function doSave(form, force, tries) {
    if (form.dataset.cold !== undefined) return K.warm(form).then(function () { return doSave(form, force, tries); }); // صفوفه لم تصل بعد: حفظها الآن يمحوها
    delete pending[form.dataset.section];
    if (form.__busy) { form.__again = true; pending[form.dataset.section] = form; return; } // حفظ واحد في كل مرة للقسم، حتى لا يُرسل التالي برقم نسخة قديم
    form.__busy = true; form.__failed = false; inflight++;
    var counted = true, dec = function () { if (counted) { counted = false; inflight--; } };
    var next = function () { form.__busy = false; if (form.__again) { form.__again = false; doSave(form); } };
    var fd = collect(form, force), sent = form.__sent; if (force) fd.append('force', '1');
    return post(fd).then(function (d) { dec(); setTimeout(next, 0);
      if (d.conflict) { mark(form, K.conflictT, true); if (form.__asking) return; form.__asking = true;
        if (K.merge && d.cur) return K.merge(form, d, current(form)).then(function (r) { form.__asking = false; if (!r) return failed(form); form.dataset.rev = d.rev; form.__full = true; applyData(form, r); });
        return ask(K.conflictQ).then(function (ok) { form.__asking = false; if (ok) doSave(form, true); else failed(form); }); }
      if (d.full && !form.__full) { form.__full = true; form.__again = true; return; } // تعذّر تركيب الصفوف من النسخة المحفوظة: يُرسل القسم كاملًا
      if (d.error) { failed(form); say(d.error); return; }
      if (d.rev != null) form.dataset.rev = d.rev;
      form.__full = !!d.rowsCut; if (sent) { (form.__base || []).forEach(function (x) { delete x[0].__i; }); sent.forEach(function (x, i) { x[0].__i = i; x[0].__v = x[1]; }); form.__base = sent; } // ومنها صف محذوف قد يعيده «تراجع»: رقمه القديم لم يعد صحيحًا
      dropDraft(form);
      if (!form.__again && !pending[form.dataset.section]) { form.__dirty = false; (form.__saved || []).splice(0).forEach(function (f) { f(); }); }
      if (d.soft) mark(form, d.soft, true); else mark(form, K.savedAt.replace('%s', d.at || ''), false); if (d.note) say(d.note);
      dot(form.dataset.section, !!d.filled);
    }).catch(function () { dec(); form.__busy = false; if ((tries || 0) < 2) { mark(form, K.retrying, true); pending[form.dataset.section] = form; setTimeout(function () { doSave(form, force, (tries || 0) + 1); }, 3000); } else { failed(form); say(K.err); } });
  }
  K.saveNow = function (form, cb) { (form.__saved = form.__saved || []).push(cb); form.__dirty = true; doSave(form); };
  function save(form) {
    var sec = form.dataset.section; clearTimeout(timers[sec]); pending[sec] = form; form.__dirty = true;
    timers[sec] = setTimeout(function () { doSave(form); }, 700);
  }
  // لا يضيع تعديل لم يكتمل حفظه: تنبيه عند المغادرة، وإرسال ما بقي عند إغلاق الصفحة
  var delPend = null, uploads = 0;
  // المتصفح يرفض الإرسال الأخير فوق نحو 64 ك.ب: تبقى نسخة على الجهاز وتُعرض استعادتها في الزيارة التالية
  function draftKey(f) { return 'kbDraft:' + K.who + ':' + f.dataset.section; }
  function keepDraft(f) { try { localStorage.setItem(draftKey(f), JSON.stringify({ rev: f.dataset.rev || '', t: Date.now(), d: current(f) })); } catch (e) {} }
  function dropDraft(f) { try { localStorage.removeItem(draftKey(f)); } catch (e) {} }
  window.addEventListener('beforeunload', function (e) { if (Object.keys(pending).length || inflight > 0 || [].some.call(root.querySelectorAll('.kb-form,.kb-prev textarea'), function (f) { return f.__dirty; }) || uploads > 0) { e.preventDefault(); e.returnValue = ''; } });
  window.addEventListener('pagehide', function () { root.querySelectorAll('.kb-form').forEach(function (f) { if (!f.__dirty || f.dataset.cold !== undefined) return; clearTimeout(timers[f.dataset.section]); var sent = false; try { sent = navigator.sendBeacon('index.php?p=knowledge', collect(f)); } catch (e) {} if (!sent) keepDraft(f); }); pending = {};
    if (delPend) { var f = new FormData(); f.append('action', 'kb_file_delete'); f.append('id', delPend.id); f.append('_csrf', csrf()); try { navigator.sendBeacon('index.php?p=knowledge', f); } catch (e) {} delPend = null; } });
  // النسخ السابقة من القسم
  root.addEventListener('click', function (e) { var hb = e.target.closest('.kb-hist'); if (!hb) return; var form = hb.closest('.kb-form'), fd = new FormData(); fd.append('action', 'kb_hist_list'); fd.append('section', form.dataset.section);
    post(fd).then(function (j) { if (!j.ok) return say(j.error || K.err);
      var d = document.createElement('dialog'); d.className = 'kb-hdlg';
      d.innerHTML = '<div class="kb-hdlg-h"><b>' + esc(K.histT) + '</b><button type="button" data-hx aria-label="' + esc(K.close) + '">×</button></div><p class="kb-hdlg-n">' + esc(K.histNote) + '</p>' +
        (j.items.length ? '<ul>' + j.items.map(function (it) { return '<li><span><bdi dir="ltr">' + esc(it.at) + '</bdi>' + (it.by ? ' · ' + esc(it.by) : '') + ' · ' + Number(it.n).toLocaleString('en-US') + ' ' + esc(K.chars) + '</span><span class="kb-hbtns"><button type="button" class="btn-ghost !py-1 !px-2.5 !text-xs" data-hp="' + it.id + '" aria-expanded="false">' + esc(K.preview) + '</button><button type="button" class="btn-ghost !py-1 !px-2.5 !text-xs" data-hr="' + it.id + '" data-n="' + it.n + '">' + esc(K.histRestore) + '</button></span></li>'; }).join('') + '</ul>' : '<p class="kb-hdlg-e">' + esc(K.histNone) + '</p>');
      document.body.appendChild(d); d.showModal(); d.addEventListener('close', function () { d.remove(); });
      d.addEventListener('click', function (ev) { if (ev.target.closest('[data-hx]')) return d.close();
        var hp = ev.target.closest('[data-hp]'); if (hp) { var li = hp.closest('li'), pre = li.nextElementSibling; if (pre && pre.matches('.kb-hpre')) { pre.remove(); hp.textContent = K.preview; hp.setAttribute('aria-expanded', 'false'); return; }
          hp.disabled = true; var fp = new FormData(); fp.append('action', 'kb_hist_get'); fp.append('id', hp.dataset.hp); post(fp).then(function (x) { hp.disabled = false; if (!x.ok) return say(x.error || K.err); var n = document.createElement('li'); n.className = 'kb-hpre'; var q = document.createElement('pre'); q.dir = 'auto'; q.textContent = x.text || K.histEmpty; if (K.diff) K.diff(q, x.text || '', x.now || ''); n.appendChild(q); li.after(n); hp.textContent = K.hide; hp.setAttribute('aria-expanded', 'true'); }).catch(function () { hp.disabled = false; say(K.err); }); return; }
        var r = ev.target.closest('[data-hr]'); if (!r) return; var id = r.dataset.hr, empty = r.dataset.n === '0'; d.close();
        ask(empty ? K.histEmptyQ : K.histQ, { danger: empty }).then(function (ok) { if (!ok) return; var f2 = new FormData(); f2.append('action', 'kb_hist_restore'); f2.append('id', id); f2.append('base', form.dataset.rev || '');
          (function send() { return post(f2).then(function (x) { if (x.conflict) return ask(K.conflictQ).then(function (ok2) { if (ok2) { f2.set('force', '1'); return send(); } });
            if (!x.ok) return say(x.error || K.err); clearTimeout(timers[form.dataset.section]); delete pending[form.dataset.section]; form.__dirty = false; location.reload(); }); })().catch(function () { say(K.err); }); }); });
    }).catch(function () { say(K.err); }); });
  root.querySelectorAll('.kb-fill').forEach(function (b) { if (!b.title) b.title = K.aiCost; });
  root.querySelectorAll('.kb-form').forEach(function (f) {
    var sv = function (e) { if (e && e.target && e.target.closest && e.target.closest('.kb-sug')) return; save(f); }; // خانات بطاقة الاقتراح ليست من القسم
    f.addEventListener('input', sv); f.addEventListener('change', sv);
    f.addEventListener('submit', function (e) { e.preventDefault(); });
  });
  // قالب الصف محفوظ من البداية: «إضافة» تعمل في نطاق حُذفت كل خدماته
  function blankRow(form) { var n = form.__tpl.cloneNode(true); n.querySelectorAll('[data-col]').forEach(function (x) { x.value = ''; }); return n; }
  root.querySelectorAll('.kb-form[data-type="rows"]').forEach(function (f) { baseRows(f); var r0 = f.querySelector('.kb-row'); if (r0) f.__tpl = r0.cloneNode(true); });
  // حذف صف: شريط «تراجع» سبع ثوانٍ في مكانه
  function rowDelete(f, row) {
    var o = rowVals(row), title = (o.name || o.q || o.offer || '').trim(), blank = null, bar = null, rows = row.parentNode;
    if (!rowBlank(Object.assign({}, o, { scope: '' }))) {
      bar = document.createElement('div'); bar.className = 'kb-undobar'; bar.setAttribute('role', 'status'); bar.innerHTML = '<span></span><button type="button"></button>';
      bar.querySelector('span').textContent = K.rowDel.replace('%s', title.slice(0, 60)); bar.querySelector('button').textContent = K.undo;
      var t = setTimeout(function () { bar.remove(); }, 7000);
      bar.querySelector('button').onclick = function () { clearTimeout(t); bar.replaceWith(row); if (blank && blank.isConnected && rowBlank(Object.assign(rowVals(blank), { scope: '' }))) blank.remove(); save(f); var c = row.querySelector('[data-col]'); if (c) c.focus(); };
      row.replaceWith(bar);
    } else if (f.querySelectorAll('.kb-row').length > 1) row.remove();
    if (!f.querySelector('.kb-row')) { blank = blankRow(f); rows.appendChild(blank); }
    if (bar) bar.querySelector('button').focus();
    save(f);
  }
  // صفوف الخدمات والأسئلة
  root.addEventListener('click', function (e) {
    var add = e.target.closest('.kb-add');
    if (add) {
      var form = add.closest('form'), rows = (add.closest('.kb-scope') || form).querySelector('.kb-rows'), n = blankRow(form); rows.appendChild(n); n.querySelector('[data-col]').focus(); return;
    }
    var sa = e.target.closest('.kb-sc-add');
    if (sa) { var f0 = sa.closest('form'), box0 = f0.querySelector('.kb-scopes'), g0 = box0.querySelector('.kb-scope').cloneNode(true);
      var gr = g0.querySelector('.kb-rows'); gr.replaceChildren(blankRow(f0));
      var nm = g0.querySelector('.kb-sc-name'); nm.value = ''; g0.querySelector('.kb-sc-n').textContent = '0'; box0.appendChild(g0); nm.focus(); return; }
    var sd = e.target.closest('.kb-sc-del');
    if (sd) { var f1 = sd.closest('form'), g1 = sd.closest('.kb-scope'); ask(K.scDel, { danger: true }).then(function (ok) { if (!ok) return;
      if (f1.querySelectorAll('.kb-scope').length > 1) g1.remove(); else { g1.querySelectorAll('.kb-row').forEach(function (r, i) { if (i) r.remove(); else r.querySelectorAll('[data-col]').forEach(function (x) { x.value = ''; }); }); g1.querySelector('.kb-sc-name').value = ''; }
      save(f1); }); return; }
    var del = e.target.closest('.kb-del');
    if (del) { var f = del.closest('form'), row = del.closest('.kb-row'); rowDelete(f, row); }
  });
  /* ---------- الملء/التحديث بالذكاء الاصطناعي: اقتراح الأول، ومفيش حفظ غير لما المستخدم يعتمد ---------- */
  function esc(t) { return String(t == null ? '' : t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function optLabel(form, name, val) { var el = form.querySelector('[name="d[' + name + ']' + (Array.isArray(val) ? '[]' : '') + '"][value="' + val + '"]') || form.querySelector('[name="d[' + name + '][]"][value="' + val + '"]'); if (!el) { var o = form.querySelector('select[name="d[' + name + ']"] option[value="' + val + '"]'); return o ? o.textContent : val; } var l = el.closest('label'); return l ? l.textContent.trim() : val; }
  function current(form) {
    var type = form.dataset.type, o = {};
    if (type === 'rows') { o.rows = [].map.call(form.querySelectorAll('.kb-row'), function (r) { var x = {}; r.querySelectorAll('[data-col]').forEach(function (el) { x[el.dataset.col] = el.value; }); return x; }).filter(function (x) { return Object.values(x).join('').trim(); }); return o; }
    form.querySelectorAll('[name^="d["]').forEach(function (el) {
      var m = el.name.match(/^d\[(\w+)\](\[\])?$/); if (!m) return;
      if (m[2]) { o[m[1]] = o[m[1]] || []; if (el.checked) o[m[1]].push(el.value); } else o[m[1]] = el.value;
    });
    return o;
  }
  K.api = { post: post, say: say, ask: ask, esc: esc, current: current, apply: function (f, d) { applyData(f, d); }, blankRow: blankRow, save: save, rowVals: rowVals, rowBlank: rowBlank, dot: dot };
  function undoKey(form) { return 'kbUndo:' + form.dataset.section; }
  function applyData(form, d, undo) {
    if (form.dataset.cold !== undefined) return K.warm(form).then(function () { applyData(form, d, undo); }).catch(function () { say(K.rowsErr); });
    var type = form.dataset.type;
    if (type === 'rows' && form.querySelector('.kb-scopes')) { var fd2 = new FormData(); fd2.append('action', 'kb_save'); fd2.append('section', form.dataset.section); fd2.append('rows_json', JSON.stringify(d.rows || [])); fd2.append('base', form.dataset.rev || '');
      var send = function (force) { if (force) fd2.set('force', '1'); return post(fd2).then(function (j) {
        if (j && j.conflict) return ask(K.conflictQ).then(function (ok) { if (ok) return send(true); mark(form, K.notSaved, true); });
        if (!j || j.error || !j.ok) { mark(form, K.notSaved, true); return say((j && j.error) || K.err); }
        // الصفحة تُحمَّل من جديد: نسخة التراجع تُحفظ مع رقم النسخة الجديد، فلا تُعرض إن تغيّر القسم بعدها
        try { if (undo) sessionStorage.setItem(undoKey(form), JSON.stringify({ rev: j.rev, d: undo })); else sessionStorage.removeItem(undoKey(form)); } catch (e) {}
        clearTimeout(timers[form.dataset.section]); delete pending[form.dataset.section]; form.__dirty = false;
        location.reload(); }).catch(function () { mark(form, K.notSaved, true); say(K.err); }); };
      send(false); return; }
    if (type === 'rows') {
      var box = form.querySelector('.kb-rows'), tpl = box.querySelector('.kb-row');
      box.querySelectorAll('.kb-row').forEach(function (r, i) { if (i) r.remove(); });
      tpl.querySelectorAll('[data-col]').forEach(function (x) { x.value = ''; });
      (d.rows || []).forEach(function (r, i) { var row = i ? tpl.cloneNode(true) : tpl; row.querySelectorAll('[data-col]').forEach(function (el) { el.value = r[el.dataset.col] || ''; }); if (i) box.appendChild(row); });
    } else {
      Object.keys(d).forEach(function (k) {
        var v = d[k];
        if (Array.isArray(v)) form.querySelectorAll('[name="d[' + k + '][]"]').forEach(function (c) { c.checked = v.indexOf(c.value) > -1; });
        else { var el = form.querySelector('[name="d[' + k + ']"]'); if (el && !(k === 'email' && !v)) el.value = v; }
      });
    }
    form.querySelectorAll('textarea[data-col]').forEach(function (t) { t.style.height = 'auto'; t.style.height = t.scrollHeight + 'px'; });
    form.querySelectorAll('input,textarea,select').forEach(function (el) { if (el.closest('.kb-sug')) return; el.classList.add('ring-4', 'ring-brand-500/20'); setTimeout(function () { el.classList.remove('ring-4', 'ring-brand-500/20'); }, 1800); });
    save(form);
  }
  // كارت الاقتراح: بيعرض الجديد والمتعدّل، والمستخدم يختار
  function suggest(form, d, meta) {
    var old = form.querySelector('.kb-sug'); if (old) old.remove();
    var type = form.dataset.type, cur = current(form), body = '', changes = 0;
    var tag = function (kind) { return '<span class="ms-1.5 rounded-md px-1.5 py-0.5 text-[10px] font-medium ' + (kind === 'new' ? 'bg-lime-100 text-lime-700' : kind === 'chg' ? 'bg-amber-100 text-amber-700' : 'bg-ink-100 text-ink-500') + '">' + esc(kind === 'new' ? K.newTag : kind === 'chg' ? K.changed : K.same) + '</span>'; };
    if (type === 'rows') {
      var key = form.dataset.section === 'faq' ? 'q' : (form.dataset.section === 'pos_offers' ? 'offer' : 'name');
      body = (d.rows || []).map(function (r, i) {
        var match = (cur.rows || []).filter(function (c) { return (c[key] || '').trim() === (r[key] || '').trim(); })[0];
        var kind = !match ? 'new' : (JSON.stringify(match) === JSON.stringify(Object.assign({}, match, r)) ? 'same' : 'chg'); if (kind !== 'same') changes++;
        var main = form.dataset.section === 'pos_offers' ? '<b class="text-ink-900">' + esc(r.offer) + '</b>' + tag(kind) + ['audience', 'problem', 'frame', 'pod', 'rtb'].map(function (c) { return r[c] ? '<div class="text-ink-600 mt-0.5"><span class="text-ink-400">' + esc((K.cols || {})[c] || c) + ':</span> ' + esc(r[c]) + '</div>' : ''; }).join('') : form.dataset.section === 'faq' ? '<b class="text-ink-900">' + esc(r.q) + '</b>' + tag(kind) + '<div class="text-ink-600 mt-0.5">' + esc(r.a) + '</div>'
          : '<b class="text-ink-900">' + esc(r.name) + '</b>' + (r.price ? ' <span class="text-brand-700">- ' + esc(r.price) + '</span>' : '') + tag(kind) + (r.details ? '<div class="text-ink-600 mt-0.5">' + esc(r.details) + '</div>' : '');
        return '<label class="flex items-start gap-2.5 rounded-xl border border-ink-200 bg-white px-3 py-2 cursor-pointer hover:border-brand-300"><input type="checkbox" class="kb-pick mt-1" data-i="' + i + '" checked><span class="flex-1 text-sm">' + main + '</span></label>';
      }).join('');
      // اللي موجود ومش في الاقتراح بيفضل (مابنمسحش حاجة المستخدم كاتبها)
      (cur.rows || []).forEach(function (c) { if (!(d.rows || []).some(function (r) { return (r[key] || '').trim() === (c[key] || '').trim(); })) (d.rows = d.rows || []).push(c); });
    } else {
      // أقسام الحقول: لكل حقل خانة اختيار (الافتراضي الكل) + تعديل مباشر للحقول النصية قبل الاعتماد
      body = Object.keys(d).map(function (k) {
        var v = d[k], c = cur[k]; if (k === 'email') return '';
        var isArr = Array.isArray(v), isSel = !!form.querySelector('select[name="d[' + k + ']"]'), editable = !isArr && !isSel;
        var same = JSON.stringify(isArr ? v.slice().sort() : String(v || '').trim()) === JSON.stringify(Array.isArray(c) ? (c || []).slice().sort() : String(c || '').trim());
        if (!same) changes++;
        var longV = editable && (String(v == null ? '' : v).length > 90 || /\n/.test(String(v == null ? '' : v)));
        var ctl = editable ? (longV ? '<textarea class="kb-fval input !mt-0 text-sm w-full" rows="3" dir="auto"></textarea>' : '<input type="text" class="kb-fval input !mt-0 text-sm w-full" dir="auto">')
          : (isArr ? '<div class="flex flex-wrap">' + v.map(function (x) { return '<span class="inline-block rounded-lg bg-brand-50 text-brand-700 px-2 py-0.5 text-xs m-0.5">' + esc(optLabel(form, k, x)) + '</span>'; }).join('') + '</div>' : '<div class="whitespace-pre-wrap text-sm">' + esc(optLabel(form, k, v)) + '</div>');
        return '<div class="kb-fld rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm" data-k="' + esc(k) + '">'
          + '<label class="flex items-center gap-2 text-[11px] text-ink-500 mb-1 cursor-pointer"><input type="checkbox" class="kb-fpick mt-0" checked><span>' + esc((K.labels || {})[k] || k) + '</span>' + tag(same ? 'same' : (c && String(c).length ? 'chg' : 'new')) + '</label>'
          + ctl + '</div>';
      }).join('');
    }
    var card = document.createElement('div');
    card.className = 'kb-sug rounded-2xl border-2 border-brand-300 bg-brand-50/60 p-4 space-y-3';
    card.innerHTML = '<div class="flex items-start gap-2"><span class="w-7 h-7 rounded-lg bg-gradient-to-br from-brand-600 to-cyan-500 text-[#fff] flex items-center justify-center shrink-0"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 3l1.9 4.6L18.5 9l-4.6 1.9L12 15.5l-1.9-4.6L5.5 9l4.6-1.4zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg></span><div class="flex-1"><b class="text-sm text-ink-900">' + esc(K.sugTitle) + '</b><p class="text-xs text-ink-500 mt-0.5">' + esc(changes ? K.sugHint : K.noChange) + '</p></div></div>'
      + '<div class="kb-selbar flex items-center gap-2 text-xs border-t border-brand-200/60 pt-2"><button type="button" class="kb-all link">' + esc(K.selAll) + '</button><span class="text-ink-300">·</span><button type="button" class="kb-none link">' + esc(K.selNone) + '</button><span class="kb-seln ms-auto text-ink-500 tabular-nums"></span></div>'
      + '<div class="space-y-2 max-h-[26rem] overflow-y-auto">' + body + '</div>'
      + '<div class="flex flex-wrap items-center gap-2"><button type="button" class="kb-apply btn-primary !py-1.5 !text-xs">' + esc(K.apply) + '</button><button type="button" class="kb-dismiss btn-ghost !py-1.5 !text-xs">' + esc(K.dismiss) + '</button><span class="ms-auto text-[10px] text-ink-400" dir="ltr">' + esc(meta || '') + '</span></div>';
    form.querySelector('.kb-saved').closest('.flex.items-start').after(card);
    // تحديد الكل / إلغاء تحديد الكل (الافتراضي الكل محدد)
    var picks = function () { return [].slice.call(card.querySelectorAll('.kb-pick, .kb-fpick')); };
    var upN = function () { var all = picks(), on = all.filter(function (c) { return c.checked; }).length, s = card.querySelector('.kb-seln'); if (s) s.textContent = on + '/' + all.length; };
    var selbar = card.querySelector('.kb-selbar'); if (selbar && picks().length < 2) selbar.remove(); else {
      card.querySelector('.kb-all').onclick = function () { picks().forEach(function (c) { c.checked = true; }); upN(); };
      card.querySelector('.kb-none').onclick = function () { picks().forEach(function (c) { c.checked = false; }); upN(); };
      card.addEventListener('change', function (e) { if (e.target.matches && e.target.matches('.kb-pick,.kb-fpick')) upN(); }); upN();
    }
    // تعبئة قيم الحقول القابلة للتعديل (نص الـ textarea مايتحطش في خاصية HTML) + ضبط الارتفاع تلقائيًا
    if (type !== 'rows') card.querySelectorAll('.kb-fld').forEach(function (fld) { var ta = fld.querySelector('.kb-fval'); if (!ta) return; ta.value = d[fld.dataset.k] == null ? '' : String(d[fld.dataset.k]); if (ta.tagName === 'TEXTAREA') { var g = function () { ta.style.height = 'auto'; ta.style.height = Math.min(Math.max(ta.scrollHeight, 44), 240) + 'px'; }; requestAnimationFrame(g); ta.addEventListener('input', g); } });
    card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    card.querySelector('.kb-dismiss').onclick = function () { card.remove(); pendingCount(); };
    card.querySelector('.kb-apply').onclick = function () {
      var final;
      if (type === 'rows') {
        var off = [].map.call(card.querySelectorAll('.kb-pick:not(:checked)'), function (c) { return +c.dataset.i; });
        final = { rows: d.rows.filter(function (r, i) { return off.indexOf(i) < 0; }) };
      } else { // الحقول المختارة فقط، بقيمها بعد التعديل
        final = {}; card.querySelectorAll('.kb-fld').forEach(function (fld) { var cb = fld.querySelector('.kb-fpick'); if (!cb || !cb.checked) return; var k = fld.dataset.k, ed = fld.querySelector('.kb-fval'); final[k] = ed ? ed.value : d[k]; });
      }
      if (!form.querySelector('.kb-scopes')) { form.__undo = cur; form.querySelector('.kb-undo').classList.remove('hidden'); }
      applyData(form, final, cur); card.remove(); pendingCount();
      var lbl = form.querySelector('.kb-fill span'); if (lbl) lbl.textContent = lbl.dataset.lUpdate;
    };
    pendingCount();
  }
  // عدد الاقتراحات المستنية جنب كل قسم في القايمة
  function pendingCount() {
    root.querySelectorAll('.kb-tab').forEach(function (t) {
      var f = root.querySelector('[data-kb="' + t.dataset.kbGo + '"] .kb-sug'), b = t.querySelector('.kb-pend');
      if (f && !b) { b = document.createElement('span'); b.className = 'kb-pend w-2 h-2 rounded-full bg-brand-500 animate-pulse'; t.appendChild(b); }
      if (!f && b) b.remove();
      var o = document.querySelector('#kb-sel option[value="' + t.dataset.kbGo + '"]'); if (o) o.textContent = o.textContent.replace(/ ●$/, '') + (f ? ' ●' : ''); // على الجوال: اقتراح ينتظر المراجعة
    });
  }
  // ملء قسم؛ ينفع يتوقف في أي لحظة (form.__ac)
  var STOP = '<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor"><rect x="6" y="6" width="12" height="12" rx="2"/></svg>';
  function fill(form, mode) {
    if (form.dataset.cold !== undefined) return K.warm(form).then(function () { return fill(form, mode); }, function () { say(K.rowsErr); return false; });
    var btn = form.querySelector('.kb-fill'), ico = btn.innerHTML;
    var ac = window.AbortController ? new AbortController() : null; form.__ac = ac;
    btn.classList.add('kb-running', '!border-red-200', '!bg-red-50', '!text-red-700'); btn.innerHTML = STOP + '<span></span>'; btn.querySelector('span').textContent = K.filling + ' · ' + K.stop; btn.title = K.stop;
    var sec = form.dataset.section, stepped = sec === 'services' || sec === 'pos_offers', key = sec === 'pos_offers' ? 'offer' : 'name', acc = [], seen = {}, total = 0, failed = 0, done = 0;
    // شريط تقدّم ظاهر عشان المستخدم يشوف بيحصل إيه ومايفضلش متعلّق
    var an = form.querySelector('.kb-saved'); an = an && an.closest ? an.closest('.flex.items-start') : null;
    var prog = document.createElement('div'); prog.className = 'kb-prog mt-3';
    prog.innerHTML = '<div class="flex items-center justify-between text-[11px] text-ink-500 mb-1"><span class="kb-prog-t"></span><span class="kb-prog-n font-medium"></span></div><div class="h-1.5 rounded-full bg-ink-100 overflow-hidden"><div class="kb-prog-bar h-full bg-gradient-to-r from-brand-600 to-cyan-500 transition-all duration-300" style="width:8%"></div></div>';
    (an || form).appendChild ? (an ? an.after(prog) : form.appendChild(prog)) : form.appendChild(prog);
    function setProg() { var pct = total > 1 ? Math.max(8, Math.round(done / total * 100)) : 30; var b = prog.querySelector('.kb-prog-bar'), t = prog.querySelector('.kb-prog-t'), n = prog.querySelector('.kb-prog-n'); if (b) b.style.width = pct + '%'; if (t) t.textContent = K.readingSrc + (total > 1 ? ' · ' + done + '/' + total : ''); if (n) n.textContent = acc.length ? K.foundN.replace('%s', acc.length) : ''; }
    setProg();
    function accDd(d) { ((d && d.data || {}).rows || []).forEach(function (r) { var k = String(r[key] || '').trim().toLowerCase(); if (k && !seen[k]) { seen[k] = 1; acc.push(r); } }); }
    // طلب خطوة واحدة مع إعادة محاولة واحدة لو انقطع الاتصال (مش لو المستخدم أوقف)
    function hit(step) {
      var fd = new FormData(); fd.append('action', 'kb_fill'); fd.append('section', sec); fd.append('mode', mode || 'update'); if (stepped) fd.append('step', step);
      var go = function () { return fetch('index.php?p=knowledge', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() }, signal: ac ? ac.signal : undefined }).then(function (r) { return r.json().catch(function () { throw new Error('http ' + r.status); }).then(function (j) { if (!r.ok && !(j && j.error)) throw new Error('http ' + r.status); if (!r.ok) j.__hard = 1; return j; }); }); };
      var wait = function (ms) { return new Promise(function (r) { setTimeout(r, ms); }); };
      return go().then(function (j) { return j && j.__hard && j.error && !/timeout|timed out|429|rate|overload|503|502/i.test(j.error) ? j : (j && j.__hard ? wait(2500).then(go) : j); }).catch(function (e) { if (e && e.name === 'AbortError') throw e; return wait(2500).then(go); }).catch(function (e) { if (e && e.name === 'AbortError') throw e; return wait(6000).then(go); });
    }
    // الأجزاء الباقية بتشتغل بالتوازي (٤ في وقت واحد) بدل واحد ورا التاني = أسرع بكتير
    function runParallel(meta0) {
      var CC = Math.min(3, total - 1), nextStep = 1;
      return new Promise(function (resolve) {
        var running = 0, stopped = false;
        function one(s) {
          running++;
          hit(s).then(function (d) { if (d && d.error) failed++; else accDd(d); })
            .catch(function (e) { if (e && e.name === 'AbortError') stopped = true; else failed++; })
            .then(function () { running--; done++; setProg(); if (stopped) return resolve('stopped'); if (nextStep < total) one(nextStep++); else if (running === 0) resolve('done'); });
        }
        for (var i = 0; i < CC && nextStep < total; i++) one(nextStep++);
        if (nextStep >= total && running === 0) resolve('done');
      }).then(function (r) { if (r === 'stopped') throw { name: 'AbortError' }; suggest(form, { rows: acc }, meta0); if (failed && window.aiToast) aiToast(K.partsFail.replace('%s', failed), 'ok'); return true; });
    }
    function run() {
      return hit(0).then(function (d0) {
        if (d0.error) {
          if (stepped && d0.total && d0.total > 1) { total = d0.total; failed++; done = 1; setProg(); return runParallel(d0.meta); }
          if (acc.length) { suggest(form, { rows: acc }, d0.meta); window.aiToast && aiToast(d0.error); return true; }
          window.aiToast ? aiToast(d0.error) : say(d0.error); return false;
        }
        if (!d0.total) { suggest(form, d0.data || {}, d0.meta); return true; } // قسم حقول عادي: رد واحد
        total = d0.total; accDd(d0); done = 1; setProg();
        if (total <= 1) { suggest(form, { rows: acc }, d0.meta); return true; }
        return runParallel(d0.meta);
      });
    }
    return run().catch(function (e) {
      if (e && e.name === 'AbortError') { if (acc.length) suggest(form, { rows: acc }, ''); window.aiToast && aiToast(K.stopped, 'ok'); return 'stopped'; }
      if (acc.length) { suggest(form, { rows: acc }, ''); window.aiToast && aiToast(K.err); return true; }
      window.aiToast ? aiToast(K.err) : say(K.err); return false;
    }).finally(function () { form.__ac = null; if (prog && prog.remove) prog.remove(); btn.classList.remove('kb-running', '!border-red-200', '!bg-red-50', '!text-red-700'); btn.innerHTML = ico; btn.title = K.aiCost || ''; });
  }
  root.querySelectorAll('.kb-form').forEach(function (f) { if (!f.querySelector('.kb-scopes')) return; try { var u = JSON.parse(sessionStorage.getItem(undoKey(f)) || 'null'); if (u && u.d && u.rev === f.dataset.rev) { f.__undo = u.d; f.querySelector('.kb-undo').classList.remove('hidden'); } else sessionStorage.removeItem(undoKey(f)); } catch (e) {} });
  // تعديل بقي على الجهاز لأن الصفحة أُغلقت قبل إرساله
  if (K.canEdit) root.querySelectorAll('.kb-form').forEach(function (f) {
    var x = null; try { x = JSON.parse(localStorage.getItem(draftKey(f)) || 'null'); } catch (e) {}
    if (!x || !x.d) return; if (Date.now() - x.t > 7 * 864e5 || (f.dataset.cold === undefined && JSON.stringify(x.d) === JSON.stringify(current(f)))) return dropDraft(f);
    var b = document.createElement('div'); b.className = 'kb-undobar kb-draft'; b.setAttribute('role', 'status');
    b.innerHTML = '<span>' + esc(K.draftT + (x.rev !== (f.dataset.rev || '') ? ' ' + K.draftOld : '')) + '</span><button type="button" data-y>' + esc(K.draftY) + '</button><button type="button" data-n>' + esc(K.dismiss) + '</button>';
    f.prepend(b); go(f.dataset.section);
    b.querySelector('[data-y]').onclick = function () { b.remove(); applyData(f, x.d); if (f.querySelector('.kb-scopes')) dropDraft(f); };
    b.querySelector('[data-n]').onclick = function () { b.remove(); dropDraft(f); };
  });
  root.addEventListener('click', function (e) {
    var b = e.target.closest('.kb-fill'); if (b) { var fm = b.closest('form'); if (fm.__ac) { fm.__ac.abort(); return; } fill(fm, 'update'); return; }
    var u = e.target.closest('.kb-undo');
    if (u) { var f = u.closest('form'); if (f.__undo) { applyData(f, f.__undo); f.__undo = null; u.classList.add('hidden'); } }
  });
  // اختيار الأقسام اللي الذكاء الاصطناعي يملاها: واحد أو كذا أو الكل
  function isFull(sec) { var d = root.querySelector('[data-dot="' + sec + '"]'); return !!(d && d.classList.contains('bg-lime-500')); }
  function secLabel(sec) { var d = root.querySelector('[data-dot="' + sec + '"]'), a = d && d.closest('a,button'); return a ? (a.querySelector('span.flex-1') || a).textContent.trim() : sec; }
  var batch = null;
  function runFill(forms, keep, btn) {
    var lbl = btn.querySelector('span'), txt = lbl.textContent; batch = { stop: false };
    var me = batch; btn.classList.add('!border-red-200', '!bg-red-50', '!text-red-700');
    function end(stopped) { batch = null; btn.classList.remove('!border-red-200', '!bg-red-50', '!text-red-700'); lbl.textContent = txt; if (stopped) window.aiToast && aiToast(K.stoppedAll, 'ok'); }
    // ثلاثة أقسام في الوقت نفسه بدل قسم بعد قسم
    var nx = 0, doneN = 0, running = 0, N = forms.length, PAR = Math.min(3, N), ended = false;
    function upd() { lbl.textContent = K.stop + ' · ' + doneN + ' / ' + N; }
    function fin() { if (ended) return; ended = true; if (me.stop) return end(true); end(false); go(forms[0].dataset.section); }
    function launch() {
      while (!me.stop && running < PAR && nx < N) {
        var f = forms[nx++]; running++; if (nx === 1) go(f.dataset.section);
        fill(f, isFull(f.dataset.section) && keep ? 'update' : 'fill').then(function (r) { if (r === 'stopped') me.stop = true; }, function () {})
          .then(function () { running--; doneN++; upd(); if ((me.stop || nx >= N) && running === 0) return fin(); launch(); });
      }
      if (me.stop && running === 0) fin();
    }
    upd(); launch();
  }
  // إيقاف الدفعة كلها: يقف الطلب الحالي ومايكملش الباقي (الاقتراحات اللي خلصت بتفضل)
  function stopBatch() { if (!batch) return false; batch.stop = true; root.querySelectorAll('.kb-form').forEach(function (f) { if (f.__ac) f.__ac.abort(); }); return true; }
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && (batch || root.querySelector('.kb-running'))) { if (!stopBatch()) root.querySelectorAll('.kb-form').forEach(function (f) { if (f.__ac) f.__ac.abort(); }); } });
  var pickBtn = document.getElementById('kb-ai-pick');
  if (pickBtn) pickBtn.addEventListener('click', function () {
    if (stopBatch()) return;
    var forms = [].slice.call(root.querySelectorAll('.kb-form'));
    var d = document.createElement('dialog'); d.className = 'w-[min(520px,94vw)] p-0 rounded-2xl border border-ink-200 bg-white shadow-2xl backdrop:bg-ink-900/40';
    var chips = [['all', K.pAll], ['empty', K.pEmpty], ['full', K.pFull], ['none', K.pNone]].map(function (c) { return '<button type="button" data-q="' + c[0] + '" class="rounded-full border border-ink-200 px-3 py-1 text-xs hover:bg-brand-50 hover:border-brand-300">' + esc(c[1]) + '</button>'; }).join('');
    d.innerHTML = '<div class="flex items-center px-5 h-14 border-b border-ink-200"><b class="flex-1 text-ink-900"></b><button type="button" class="x p-2 rounded-lg text-ink-400 hover:bg-ink-100" aria-label="' + esc(K.close || '') + '">\u2715</button></div>'
      + '<div class="p-5 space-y-4"><p class="hint text-xs text-ink-500 leading-relaxed"></p><div class="flex flex-wrap gap-2">' + chips + '</div>'
      + '<div class="lst grid sm:grid-cols-2 gap-1.5 max-h-72 overflow-y-auto"></div>'
      + '<div class="mode rounded-xl bg-ink-50 border border-ink-200 p-3 text-xs space-y-1.5"><div class="font-medium text-ink-700"></div><label class="flex items-center gap-2"><input type="radio" name="kbm" value="keep" checked> <span class="k"></span></label><label class="flex items-center gap-2"><input type="radio" name="kbm" value="new"> <span class="n"></span></label></div>'
      + '<div class="flex justify-end gap-2"><button type="button" class="cn btn-ghost !py-1.5 !text-xs"></button><button type="button" class="ok btn-primary !py-1.5 !text-xs"></button></div></div>';
    d.querySelector('b').textContent = K.pickTitle; d.querySelector('.hint').textContent = K.pickHint;
    d.querySelector('.mode div').textContent = K.mLbl; d.querySelector('.mode .k').textContent = K.mKeep; d.querySelector('.mode .n').textContent = K.mNew;
    d.querySelector('.cn').textContent = K.cancel;
    var lst = d.querySelector('.lst'), ok = d.querySelector('.ok');
    forms.forEach(function (f) {
      var sec = f.dataset.section, full = isFull(sec), l = document.createElement('label');
      l.className = 'flex items-center gap-2 rounded-xl border border-ink-200 px-3 py-2 text-sm cursor-pointer hover:bg-ink-50 has-[:checked]:border-brand-400 has-[:checked]:bg-brand-50';
      l.innerHTML = '<input type="checkbox" class="accent-brand-600"><span class="flex-1 truncate"></span><span class="text-[10px] rounded-full px-1.5 py-0.5 ' + (full ? 'bg-lime-100 text-lime-700' : 'bg-ink-100 text-ink-500') + '"></span>';
      l.querySelector('input').checked = !full; l.querySelector('input').dataset.sec = sec; l.querySelector('input').dataset.full = full ? '1' : '';
      l.querySelector('span').textContent = secLabel(sec); l.querySelectorAll('span')[1].textContent = full ? K.stFull : K.stEmpty;
      lst.appendChild(l);
    });
    function sync() {
      var on = [].filter.call(lst.querySelectorAll('input'), function (i) { return i.checked; });
      ok.textContent = K.go + (on.length ? ' (' + on.length + ')' : ''); ok.disabled = !on.length;
      d.querySelector('.mode').classList.toggle('hidden', !on.some(function (i) { return i.dataset.full; }));
    }
    lst.addEventListener('change', sync);
    d.querySelectorAll('[data-q]').forEach(function (c) { c.onclick = function () { var q = c.dataset.q; lst.querySelectorAll('input').forEach(function (i) { i.checked = q === 'all' || (q === 'empty' && !i.dataset.full) || (q === 'full' && !!i.dataset.full); }); sync(); }; });
    ok.onclick = function () {
      var secs = [].filter.call(lst.querySelectorAll('input'), function (i) { return i.checked; }).map(function (i) { return i.dataset.sec; });
      var keep = d.querySelector('[name=kbm]:checked').value === 'keep'; d.close();
      runFill(forms.filter(function (f) { return secs.indexOf(f.dataset.section) > -1; }), keep, pickBtn);
    };
    d.querySelector('.x').onclick = d.querySelector('.cn').onclick = function () { d.close(); };
    d.addEventListener('close', function () { d.remove(); });
    document.body.appendChild(d); sync(); d.showModal();
  });

  // بيان التموضع: جملة واحدة بتتجمع من الخطوات الأربعة وانت بتكتب
  function posVal(sec) { var t = root.querySelector('.kb-form[data-section="' + sec + '"] textarea[name="d[text]"]'); return t ? t.value.trim() : ''; }
  function strip(l) { return l.replace(/^[^:\uff1a]{1,25}[:\uff1a]\s*/, '').replace(/[.\u3002\s]+$/, ''); }
  function first(sec) { var l = posVal(sec).split('\n').filter(function (x) { return x.trim() && !/^(\u0645\u062b\u0627\u0644|example)/i.test(x); }); return l.length ? strip(l[0]) : ''; }
  function posStmt() {
    var box = root.querySelectorAll('.kb-pos-stmt'); if (!box.length) return;
    var fv = function (sec, k) { var el = root.querySelector('.kb-form[data-section="' + sec + '"] [name="d[' + k + ']"]'); var l = el ? el.value.split('\n').filter(function (x) { return x.trim(); }) : []; return l.length ? strip(l[0]) : ''; };
    // المنافسين: كل سطر منافس، بنعرض أول 3
    var comp = (function () { var el = root.querySelector('.kb-form[data-section="frame_ref"] [name="d[competitors]"]'); return el ? el.value.split('\n').map(function (x) { return strip(x.trim()); }).filter(Boolean).slice(0, 3).join('، ') : ''; })();
    var vals = [fv('audience', 'who'), fv('audience', 'problem'), fv('frame_ref', 'category'), first('pod'), first('rtb'), comp], e = K.posEmpty;
    var tgt = [['audience', 'who'], ['audience', 'problem'], ['frame_ref', 'category'], ['pod', 'text'], ['rtb', 'text'], ['frame_ref', 'competitors']];
    var html = K.posTpl.replace(/%(\d)/g, function (m, i) { var v = vals[i - 1], t = tgt[i - 1]; return '<button type="button" data-pgo="' + t[0] + '" data-pf="' + t[1] + '" class="rounded-md px-0.5 transition hover:bg-brand-100 hover:ring-2 hover:ring-brand-200 ' + (v ? 'font-semibold text-ink-900' : 'text-ink-400 border-b border-dashed border-ink-300') + '">' + esc(v || e) + '</button>'; });
    box.forEach(function (b) { if (b.__h !== html) { b.__h = html; b.innerHTML = html; } });
  }
  root.addEventListener('input', function (e) { if (e.target.closest('.kb-form[data-section="audience"],.kb-form[data-section="frame_ref"],.kb-form[data-section="pod"],.kb-form[data-section="rtb"]')) posStmt(); });
  new MutationObserver(posStmt).observe(root, { subtree: true, attributes: true, attributeFilter: ['class'] }); posStmt();

  // تكبير خانة التفاصيل مع الكتابة
  root.addEventListener('input', function (e) { if (e.target.matches('textarea[data-col]')) { e.target.style.height = 'auto'; e.target.style.height = e.target.scrollHeight + 'px'; } });

  // ألوان الهوية: دواير من الأكواد المكتوبة
  var colors = root.querySelector('[name="d[colors]"]'), sw = document.getElementById('kb-swatches');
  function swatches() { if (!sw) return; sw.innerHTML = ''; (colors.value.match(/#[0-9a-f]{3,8}\b/gi) || []).forEach(function (c) { var s = document.createElement('span'); s.className = 'w-8 h-8 rounded-full border border-ink-200 shadow-sm'; s.style.background = c; s.title = c; sw.appendChild(s); }); }
  if (colors) { colors.addEventListener('input', swatches); swatches(); }

  // الملفات
  var input = document.getElementById('kb-file'), drop = document.getElementById('kb-drop'), list = document.getElementById('kb-files');
  // تصغير صورة لحد ما تبقى أقل من الحد (أقصى ضلع 2400 ثم أقل)
  function shrink(file, max) {
    return createImageBitmap(file).then(function (img) {
      var side = 2400;
      return (function tryOnce(q) {
        var k = Math.min(1, side / Math.max(img.width, img.height)), c = document.createElement('canvas');
        c.width = Math.round(img.width * k); c.height = Math.round(img.height * k); c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        return new Promise(function (ok) { c.toBlob(ok, 'image/jpeg', q); }).then(function (b) {
          if (b && b.size <= max) return b;
          if (side <= 800) return null;
          side = Math.round(side * 0.7); return tryOnce(0.8);
        });
      })(0.85);
    }).catch(function () { return null; });
  }
  // رفع الملف الأصلي على أجزاء صغيرة أقل من حد السيرفر
  function chunkUp(id, file) {
    var size = Math.max(262144, Math.min(Math.floor((K.maxUp || 2097152) * 0.9), 4194304)), n = Math.max(1, Math.ceil(file.size / size));
    return (function next(i) {
      if (i >= n) return Promise.resolve(true);
      var f = new FormData(); f.append('action', 'kb_chunk'); f.append('id', id); f.append('i', i); f.append('name', file.name); f.append('last', i === n - 1 ? '1' : '0'); f.append('off', i * size); f.append('size', file.size);
      f.append('part', file.slice(i * size, (i + 1) * size), 'part');
      return post(f).then(function (d) { if (!d.ok) throw new Error(d.error || 'chunk'); return next(i + 1); });
    })(0);
  }
  // إعادة القراءة: من النسخة اللي على السيرفر، ولو مفيش (ملف قديم) نطلب الملف من الجهاز
  function reread(row) {
    var g = new FormData(); g.append('action', 'kb_file_raw'); g.append('id', row.dataset.id);
    return fetch('index.php?p=knowledge', { method: 'POST', body: g, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) {
      if (!r.ok) return false;
      var ext = r.headers.get('X-Ext') || 'bin';
      return r.blob().then(function (b) {
        var base = (row.querySelector('.kb-name') || {}).textContent || 'file';
        var f = new File([b], base.replace(/\.[^.]*$/, '') + '.' + ext, { type: ext === 'pdf' ? 'application/pdf' : (/^(png|jpe?g|webp|bmp)$/.test(ext) ? 'image/' + ext.replace('jpg', 'jpeg') : '') });
        upload([f], row.dataset.id, { keepName: true, fromOrig: true }); return true;
      });
    }).catch(function () { return false; });
  }
  function upload(files, replace, opt) {
    opt = opt || {};
    var okAny = false, bad = false; uploads++;
    // ملف ورا التاني (الـ OCR تقيل)، ونحدّث الصفحة مرة واحدة في الآخر
    [].slice.call(files).reduce(function (chain, file) { return chain.then(function () { return one(file); }); }, Promise.resolve())
      .then(function () { uploads--; if (!okAny) return;
        // نجلب القائمة وحدها: لا يضيع نص مفتوح ولا قسم لم يُحفظ، وتبقى رسائل الفشل فوقها
        return fetch('index.php?p=knowledge', { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (h) { var nd = new DOMParser().parseFromString(h, 'text/html'), nl = nd.getElementById('kb-files'); if (!nl) return; var errs = [].filter.call(list.children, function (x) { return x.classList.contains('bg-red-50'); }); var open = {}, keep = [].filter.call(list.children, function (x) { return x.__up; }); list.querySelectorAll('.kb-file').forEach(function (x) { var ta = x.querySelector('.kb-prev textarea'); if (ta && (ta.__dirty || String(x.dataset.id) !== String(replace || ''))) open[x.dataset.id] = x; }); if (K.filesReset) K.filesReset(nd);
          list.replaceChildren.apply(list, keep.concat(errs, [].map.call(nl.children, function (x) { return open[x.dataset.id] || x; }))); var fnb = root.querySelector('.kb-fn'), nfn = nd.querySelector('.kb-fn'); if (fnb && nfn) fnb.textContent = nfn.textContent; if (delPend) { var nr = list.querySelector('.kb-file[data-id="' + delPend.id + '"]'); if (nr) { nr.before(delPend.bar); nr.classList.add('hidden'); delPend.row = nr; } } dot('files', !!list.querySelector('.kb-file')); }).catch(function () {}); });
    function one(file) {
      var ph = document.createElement('div'); ph.className = 'rounded-xl border border-brand-200 bg-brand-50/50 p-3 text-sm flex items-center gap-3';
      ph.innerHTML = '<svg class="w-4 h-4 animate-spin text-brand-600" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 00-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg><span class="flex-1 truncate"></span><span class="text-xs text-ink-500"></span>';
      ph.querySelector('span').textContent = file.name; var st = ph.querySelectorAll('span')[1]; st.textContent = K.uploading; ph.__up = true; list.prepend(ph); var doneUp = function (v) { ph.__up = false; return v; };
      // الملفات الكبيرة وPDF وWord/PowerPoint/Excel: القارئ الكبير (صفحة صفحة، مع قراءة الصور، ويتحفظ أول بأول ويكمّل بعد أي انقطاع)
      if (!opt.fromOrig && window.KBBig && KBBig.supports(file) && (file.size > (K.maxUp || 15728640) || /\.(pdf|docx|pptx|xlsx)$/i.test(file.name))) {
        var nf = function (n) { return Number(n || 0).toLocaleString('en-US'); };
        return KBBig.read(file, { images: true, replace: replace || 0, onProgress: function (p) {
          st.textContent = (p.stage === 'offline' ? K.bigOffline : p.stage === 'ocr' ? K.bigOcr : K.bigRead).replace('%s', nf(p.done)).replace('%s', nf(p.total)) + ' · ' + K.bigChars.replace('%s', nf(p.chars)) + (p.resumed ? ' · ' + K.bigResumed : '');
        } }).then(function (d) {
          okAny = true; ph.className = 'rounded-xl border border-lime-200 bg-lime-50 p-3 text-sm flex items-center gap-3'; st.textContent = '✓ ' + K.bigChars.replace('%s', nf(d.chars));
          if (file.size <= 15728640 && typeof chunkUp === 'function') return chunkUp(d.id, file).catch(function () {});
        }).catch(function (e) { bad = true; ph.className = 'rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700'; ph.textContent = file.name + ': ' + ((e && e.kb) ? e.message : K.bigFail); }).then(doneUp);
      }
      var fd = new FormData(); fd.append('action', 'kb_upload'); fd.append('file', file); if (replace) fd.append('replace', replace);
      // PDF والصور: المتصفح بيطلّع النص الأول (PDF.js / OCR) عشان مانستخدمش الذكاء الاصطناعي
      var local = (window.extractText && /\.(pdf|png|jpe?g|webp|bmp)$/i.test(file.name))
        ? Promise.race([window.extractText(file, function (p, kind) { st.textContent = (kind === 'ocr' ? K.ocr : K.reading) + ' ' + Math.round(p * 100) + '%'; }),
            new Promise(function (r) { setTimeout(function () { r(null); }, 180000); })]).catch(function () { return null; })
        : Promise.resolve(null);
      var max = K.maxUp || 15728640;
      return local.then(function (r) {
        st.textContent = K.uploading;
        // النص اتقرا في المتصفح: نبعت النص بس (أخف بكتير، ومفيش مشكلة حجم على السيرفر)
        if (r && r.text && r.text.replace(/\s/g, '').length >= 15) {
          var t = new FormData(); t.append('action', 'kb_upload'); t.append('client_name', file.name); t.append('client_size', file.size);
          if (replace) t.append('replace', replace); if (opt.keepName) t.append('keep_name', '1'); t.append('client_text', r.text); t.append('client_method', r.method);
          // الأصل بيترفع بعدها على أجزاء (لإعادة القراءة بعدين)، إلا لو هو أصلًا على السيرفر
          return post(t).then(function (d) { if (d.ok && !opt.fromOrig && file.size <= 15728640) { st.textContent = K.saving; return chunkUp(d.id, file).then(function () { return d; }, function () { return d; }); } return d; });
        }
        if (opt.fromOrig) { var rr = new FormData(); rr.append('action', 'kb_reread'); rr.append('id', replace); return post(rr);
        }
        if (file.size <= max) return post(fd);
        // صورة كبيرة: نصغّرها الأول
        if (/^image\//.test(file.type)) { st.textContent = K.shrink; return shrink(file, max).then(function (b) {
          if (!b) return { error: file.name + ': ' + K.tooBig.replace('%s', +(max / 1048576).toFixed(1)) };
          var s2 = new FormData(); s2.append('action', 'kb_upload'); if (replace) s2.append('replace', replace); s2.append('file', b, file.name.replace(/\.\w+$/, '') + '.jpg'); return post(s2);
        }); }
        return { error: file.name + ': ' + K.tooBig.replace('%s', +(max / 1048576).toFixed(1)) };
      }).then(function (d) {
        if (d.error) { bad = true; ph.className = 'rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700'; ph.textContent = d.error; return; }
        okAny = true; ph.className = 'rounded-xl border border-lime-200 bg-lime-50 p-3 text-sm flex items-center gap-3'; st.textContent = '✓ ' + K.bigChars.replace('%s', Number(d.chars || 0).toLocaleString('en-US')) + (d.note ? ' ' + d.note : '');
      }).catch(function () { bad = true; ph.className = 'rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700'; ph.textContent = file.name + ': ' + K.err; }).then(doneUp);
    }
  }
  if (input) input.addEventListener('change', function () { upload(input.files); input.value = ''; });
  if (drop) {
    ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('border-brand-500', 'bg-brand-50'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('border-brand-500', 'bg-brand-50'); }); });
    drop.addEventListener('drop', function (e) { if (e.dataTransfer.files.length) upload(e.dataTransfer.files); });
  }
  if (list) {
    list.addEventListener('click', function (e) {
      var row = e.target.closest('.kb-file'); if (!row) return;
      if (e.target.closest('.kb-ren')) {
        var nm = row.querySelector('.kb-name'); if (!nm || row.querySelector('.kb-name-in')) return;
        var old = nm.textContent, inp = document.createElement('input'), done = false;
        inp.className = 'kb-name-in input !mt-0 !py-1 text-sm w-full'; inp.value = old; inp.dir = 'auto';
        nm.replaceWith(inp); e.target.closest('.kb-ren').classList.add('hidden'); inp.focus(); inp.select();
        var finish = function (save) {
          if (done) return; done = true; var v = inp.value.trim();
          var back = function (txt) { nm.textContent = txt; inp.replaceWith(nm); row.querySelector('.kb-ren').classList.remove('hidden'); };
          if (!save || !v || v === old) return back(old);
          var f = new FormData(); f.append('action', 'kb_file_rename'); f.append('id', row.dataset.id); f.append('name', v);
          post(f).then(function (d) { back(d.ok ? d.name : old); if (d.error) say(d.error); }).catch(function () { back(old); say(K.err); });
        };
        inp.addEventListener('keydown', function (k) { if (k.key === 'Enter') { k.preventDefault(); finish(true); } else if (k.key === 'Escape') finish(false); });
        inp.addEventListener('blur', function () { finish(true); });
        return;
      }
      if (e.target.closest('.kb-rebrief')) {
        var rb = e.target.closest('.kb-rebrief'); ask(K.rebriefAsk).then(function (ok) { if (!ok) return;
        var old = rb.innerHTML; rb.disabled = true; rb.innerHTML = '<span class="ai-spin"></span> ' + esc(K.rebriefing || '…');
        var fd = new FormData(); fd.append('action', 'kb_rebrief');
        post(fd).then(function (j) { if (j && j.ok) { location.reload(); return; } rb.disabled = false; rb.innerHTML = old; say((j && j.error) || K.err); })
          .catch(function () { rb.disabled = false; rb.innerHTML = old; say(K.err); }); });
        return;
      }
      if (e.target.closest('.kb-resume')) { // الملف على جهاز المستخدم: يختاره مرة أخرى فتكمل القراءة من آخر موضع
        var rp = document.createElement('input'); rp.type = 'file'; rp.accept = input ? input.accept : '';
        rp.onchange = function () { var fl = rp.files[0]; if (!fl) return; if (row.dataset.fp && [fl.name, fl.size, fl.lastModified || 0].join('|') !== row.dataset.fp) return say(K.sameFile.replace('%s', row.dataset.fp.split('|')[0])); upload([fl]); };
        rp.click(); return;
      }
      if (e.target.closest('.kb-reread')) {
        var btn = e.target.closest('.kb-reread'); btn.disabled = true;
        reread(row).then(function (ok) {
          btn.disabled = false; if (ok) return;
          var pick = document.createElement('input'); pick.type = 'file'; pick.accept = input ? input.accept : '';
          pick.onchange = function () { if (pick.files[0]) upload([pick.files[0]], row.dataset.id); };
          pick.click();
        }); return;
      }
      if (e.target.closest('.kb-view')) {
        var pv = row.querySelector('.kb-prev'); pv.classList.toggle('hidden');
        if (pv.dataset.full || pv.classList.contains('hidden') || !K.canEdit) return; // النص الكامل لمن يملك التعديل؛ غيره يرى المعاينة
        pv.dataset.full = '1';
        pv.innerHTML = '<p class="text-xs text-ink-500"><span class="ai-spin"></span> ' + esc(K.loadingTxt) + '</p>';
        // النص الكامل، وتقدر تعدّله (تمسح سطور الـ OCR اللي ملهاش معنى مثلًا) وتنزّله
        var g = new FormData(); g.append('action', 'kb_file_get'); g.append('id', row.dataset.id);
        post(g).then(function (d) {
          if (d && d.paged && K.pager) return K.pager(row, pv, d);
          if (!d || d.error) { pv.dataset.full = ''; pv.innerHTML = '<p class="text-xs text-red-600"></p>'; pv.querySelector('p').textContent = (d && d.error) || K.getErr; return; }
          var fname = ((row.querySelector('.kb-name') || {}).textContent || 'text').trim().replace(/[\\\/:*?"<>|]+/g, '_').slice(0, 80) || 'text';
          var dlBtn = function () { return '<button type="button" class="kb-dl btn-ghost !py-1.5 !text-xs border border-ink-200">' + esc(K.dlTxt) + '</button>'; };
          var doDl = function (text) { var blob = new Blob([text], { type: 'text/plain;charset=utf-8' }); var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = fname + '.txt'; document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000); };
          if (row.dataset.auto) { // ملخص الشركة: عرض للقراءة فقط + تحميل
            pv.innerHTML = '<pre class="text-xs whitespace-pre-wrap max-h-[28rem] overflow-auto text-ink-700 resize-y" dir="auto"></pre><div class="flex items-center gap-3 mt-2">' + dlBtn() + '<span class="text-xs text-ink-500">' + d.content.length.toLocaleString('en-US') + ' ' + esc(K.chars) + '</span></div>';
            pv.querySelector('pre').textContent = d.content; pv.querySelector('.kb-dl').onclick = function () { doDl(pv.querySelector('pre').textContent); }; return;
          }
          pv.innerHTML = '<p class="text-xs text-ink-500 mb-2"></p><textarea class="input !mt-0 text-xs font-mono w-full resize-y max-h-[32rem]" rows="18" dir="auto"></textarea><div class="flex flex-wrap items-center gap-3 mt-2"><button type="button" class="kb-save-txt btn-primary !py-1.5 !text-xs"></button>' + dlBtn() + '<span class="kb-cnt text-xs text-ink-500"></span></div>';
          pv.querySelector('p').textContent = K.editHint; var ta = pv.querySelector('textarea'), cnt = pv.querySelector('.kb-cnt'), btn = pv.querySelector('.kb-save-txt');
          ta.value = d.content; btn.textContent = K.saveText;
          var upd = function () { cnt.textContent = ta.value.length.toLocaleString('en-US') + ' ' + K.chars; }; upd(); ta.addEventListener('input', function () { upd(); ta.__dirty = true; });
          pv.querySelector('.kb-dl').onclick = function () { doDl(ta.value); };
          btn.onclick = function () {
            var f = new FormData(); f.append('action', 'kb_file_save'); f.append('id', row.dataset.id); f.append('content', ta.value); var was = ta.value;
            btn.disabled = true; post(f).then(function (r) { btn.disabled = false; if (r && r.ok && ta.value === was) ta.__dirty = false; cnt.textContent = (r && r.ok ? '✓ ' + K.saved + ' · ' : (r && r.error ? r.error + ' · ' : '')) + ta.value.length.toLocaleString('en-US') + ' ' + K.chars; }).catch(function () { btn.disabled = false; say(K.err); });
          };
        }).catch(function () { pv.dataset.full = ''; pv.innerHTML = '<p class="text-xs text-red-600">' + esc(K.getErr) + '</p>'; });
        return;
      }
      if (e.target.closest('.kb-rm')) { // خطوة واحدة: شريط «تراجع» سبع ثوانٍ بدل نافذة تأكيد ثم شريط
          var fire = function () { if (!delPend) return; var p = delPend; delPend = null; clearTimeout(p.t); p.bar.remove(); var fd = new FormData(); fd.append('action', 'kb_file_delete'); fd.append('id', p.id); post(fd).then(function (j) { if (j && j.error) { p.row.classList.remove('hidden'); return say(j.error); } p.row.remove(); var fnb = root.querySelector('.kb-fn'); if (fnb) { var fv = Math.max(0, (parseInt(fnb.textContent, 10) || 0) - 1); fnb.textContent = fv || ''; } if (!list.querySelector('.kb-file')) dot('files', false); }).catch(function () { p.row.classList.remove('hidden'); say(K.err); }); };
          fire(); var bar = document.createElement('div'); bar.className = 'kb-undobar'; bar.innerHTML = '<span>' + esc(K.delSoon.replace('%s', (row.querySelector('.kb-name') || {}).textContent || '')) + '</span><button type="button">' + esc(K.undo) + '</button>';
          row.before(bar); row.classList.add('hidden'); delPend = { id: row.dataset.id, row: row, bar: bar, t: setTimeout(fire, 7000) };
          bar.querySelector('button').addEventListener('click', function () { if (!delPend) return; clearTimeout(delPend.t); var back = delPend.row; delPend = null; bar.remove(); back.classList.remove('hidden'); }); }
    });
    list.addEventListener('change', function (e) {
      var c = e.target.closest('.kb-on'); if (!c) return; var row = c.closest('.kb-file');
      var fd = new FormData(); fd.append('action', 'kb_file_toggle'); fd.append('id', row.dataset.id); fd.append('on', c.checked ? '1' : '0');
      post(fd).then(function (j) { if (!j || j.error || !j.ok) { c.checked = !c.checked; return say((j && j.error) || K.err); } row.classList.toggle('opacity-60', !c.checked); }).catch(function () { c.checked = !c.checked; say(K.err); });
    });
  }

  // جرّب الرد
  var ch = 'message', msg = document.getElementById('kb-msg'), out = document.getElementById('kb-out'), run = document.getElementById('kb-run');
  document.querySelectorAll('#kb-ch [data-ch]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); ch = a.dataset.ch; document.querySelectorAll('#kb-ch a').forEach(function (x) { x.classList.toggle('on', x === a); x.setAttribute('aria-pressed', x === a ? 'true' : 'false'); }); }); a.addEventListener('keydown', function (e) { if (e.key === ' ') { e.preventDefault(); a.click(); } }); });
  // قائمة التصدير تُغلق بالنقر خارجها وبمفتاح Escape
  var exp = document.getElementById('kb-exp'); if (exp) { document.addEventListener('click', function (e) { if (exp.open && (!exp.contains(e.target) || e.target.closest('a'))) exp.open = false; }); exp.addEventListener('keydown', function (e) { if (e.key === 'Escape' && exp.open) { exp.open = false; exp.querySelector('summary').focus(); } }); }
  document.querySelectorAll('#kb-samples button').forEach(function (b) { b.addEventListener('click', function () { msg.value = b.textContent; msg.focus(); }); });
  if (msg) msg.addEventListener('keydown', function (e) { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); if (!run.disabled) run.click(); } });
  if (run) run.addEventListener('click', function () {
    var me = document.getElementById('kb-msg-err'), no = !msg.value.trim(); if (me) me.hidden = !no; if (no) { msg.setAttribute('aria-invalid', 'true'); msg.setAttribute('aria-describedby', 'kb-msg-err'); msg.focus(); return; } msg.removeAttribute('aria-invalid');
    run.disabled = true; out.innerHTML = '<div class="rounded-2xl border border-ink-200 bg-ink-50 p-4 text-sm text-ink-500 animate-pulse">…</div>';
    var fd = new FormData(); fd.append('action', 'kb_test'); fd.append('message', msg.value); fd.append('channel', ch);
    post(fd).then(function (d) {
      if (d.error) { out.innerHTML = '<p class="text-sm text-red-600"></p>'; out.firstChild.textContent = d.error; return; }
      var hand = d.action === 'handoff';
      out.innerHTML = '<div class="rounded-2xl border p-4 ' + (hand ? 'border-amber-200 bg-amber-50' : 'border-lime-200 bg-lime-50') + '">'
        + '<div class="flex flex-wrap items-center gap-2 text-sm font-semibold ' + (hand ? 'text-amber-800' : 'text-lime-800') + '"><span class="kb-act"></span><span class="ms-auto text-xs font-normal text-ink-500 kb-conf"></span></div>'
        + '<p class="kb-reason text-xs text-ink-600 mt-1"></p>'
        + '<div class="mt-3 rounded-xl bg-white border border-ink-200 p-3 text-sm whitespace-pre-wrap kb-reply" dir="auto"></div>'
        + '<p class="text-[10px] text-ink-400 mt-2 kb-meta" dir="ltr"></p></div>';
      out.querySelector('.kb-act').textContent = hand ? K.handoff : K.reply;
      out.querySelector('.kb-conf').textContent = K.conf + ': ' + Math.round((d.confidence || 0) * 100) + '%';
      out.querySelector('.kb-reason').textContent = d.reason ? K.reason + ': ' + d.reason : '';
      out.querySelector('.kb-reply').textContent = d.reply || '-';
      if (d.src) { var sb = document.createElement('div'); sb.className = 'kbc-src';
        sb.innerHTML = '<b>' + esc(K.srcT) + '</b><small>' + esc(d.src.length ? K.srcH : K.srcNone) + '</small>' + d.src.map(function (s) { return '<button type="button" data-kb-go="' + esc(s.k) + '" class="' + (s.near ? 'near' : '') + '"><span><b dir="auto">' + esc(s.label) + '</b>' + (s.near ? '<i>' + esc(K.srcNear) + '</i>' : '') + '</span><em dir="auto">' + esc(s.text) + '</em></button>'; }).join('')
          + ((d.rules || []).length ? '<small>' + esc(K.srcRules) + ' ' + esc(d.rules.join('، ')) + '</small>' : ''); out.firstChild.appendChild(sb); }
      out.querySelector('.kb-meta').textContent = (d.model || '') + (d.cost != null ? ' · $' + (+d.cost).toFixed(5) : '');
    }).catch(function () { out.textContent = K.err; }).finally(function () { run.disabled = false; });
  });
})();

/* سحب وإفلات الخدمات بين النطاقات وترتيب النطاقات: على الشاشات الكبيرة فقط */
(function () {
  var box = document.querySelector('.kb-scopes'); if (!box) return;
  var mq = window.matchMedia('(min-width:1024px)'), drag = null, kind = '';
  function on() { return mq.matches; }
  function grips() { box.querySelectorAll('.kb-svc, .kb-scope').forEach(function (el) {
    if (el.querySelector(':scope > .kb-grip, :scope > header > .kb-grip')) return;
    var g = document.createElement('span'); g.className = 'kb-grip'; g.innerHTML = '<svg viewBox="0 0 24 24" width="14" height="14" fill="currentColor"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg>';
    if (el.classList.contains('kb-scope')) el.querySelector('header').insertBefore(g, el.querySelector('header').firstChild); else el.insertBefore(g, el.firstChild); }); }
  grips(); new MutationObserver(grips).observe(box, { childList: true, subtree: true });
  box.addEventListener('pointerdown', function (e) { var g = e.target.closest('.kb-grip'); if (!g || !on() || e.button) return; e.preventDefault();
    drag = g.closest('.kb-svc') || g.closest('.kb-scope'); kind = drag.classList.contains('kb-scope') ? 'scope' : 'svc'; drag.classList.add('kb-dragging'); document.body.style.userSelect = 'none';
    document.addEventListener('pointermove', move); document.addEventListener('pointerup', end, { once: true }); });
  function move(e) { if (!drag) return; drag.style.pointerEvents = 'none'; var el = document.elementFromPoint(e.clientX, e.clientY); drag.style.pointerEvents = ''; if (!el) return;
    if (e.clientY < 60) window.scrollBy(0, -12); else if (e.clientY > innerHeight - 60) window.scrollBy(0, 12);
    if (kind === 'svc') { var sc = el.closest('.kb-scope'); if (!sc || !box.contains(sc)) return; var list = sc.querySelector('.kb-rows'), over = el.closest('.kb-svc');
      if (over && over !== drag) { var r = over.getBoundingClientRect(); list.insertBefore(drag, e.clientY < r.top + r.height / 2 ? over : over.nextSibling); } else if (!over && !list.contains(drag)) list.appendChild(drag);
      box.querySelectorAll('.kb-scope').forEach(function (s) { s.classList.toggle('kb-drop', s === sc); }); }
    else { var o = el.closest('.kb-scope'); if (o && o !== drag && box.contains(o)) { var r2 = o.getBoundingClientRect(); box.insertBefore(drag, e.clientY < r2.top + r2.height / 2 ? o : o.nextSibling); } } }
  function end() { document.removeEventListener('pointermove', move); document.body.style.userSelect = ''; if (!drag) return; drag.classList.remove('kb-dragging'); box.querySelectorAll('.kb-drop').forEach(function (s) { s.classList.remove('kb-drop'); });
    drag = null; box.closest('form').dispatchEvent(new Event('change', { bubbles: true })); }
})();
