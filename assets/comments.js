/* التعليقات: تحديد، فلاتر، تصنيف، إخفاء، ورد على المحدد على دفعات */
(function () {
  function setText(el, v) { v = String(v); if (el && el.textContent !== v) el.textContent = v; }
  var C = window.CMX; if (!C) return;
  var csrf = function () { return (document.querySelector('meta[name=csrf-token]') || {}).content || ''; };
  var sel = new Set(), filt = { intent: false, bad: false, unanswered: false };
  function qs() { var u = new URL(location.href); return '?p=comments&post=' + encodeURIComponent(u.searchParams.get('post') || '') + '&a=' + encodeURIComponent(u.searchParams.get('a') || '') + (u.searchParams.get('n') ? '&n=' + encodeURIComponent(u.searchParams.get('n')) : ''); }
  function post(data) { var fd = new FormData(); Object.keys(data).forEach(function (k) { [].concat(data[k]).forEach(function (v) { fd.append(Array.isArray(data[k]) ? k + '[]' : k, v); }); }); return fetch(location.pathname + qs(), { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) { return r.json(); }); }
  function toast(m, bad) { if (window.fxToast) return fxToast(m, bad ? 'error' : 'success'); var t = document.createElement('div'); t.className = 'fixed bottom-5 start-1/2 -translate-x-1/2 rtl:translate-x-1/2 z-[70] rounded-xl ' + (bad ? 'bg-red-600' : 'bg-ink-900') + ' text-[#fff] text-sm px-4 py-2.5 shadow-xl'; t.textContent = m; document.body.appendChild(t); setTimeout(function () { t.remove(); }, 3500); }
  var items = function () { return [].slice.call(document.querySelectorAll('.cm-item')).filter(function (el) { return el.dataset.mine !== '1'; }); };
  var visible = function (el) { return el.offsetParent !== null; }; // مخفي بالفلتر أو داخل تعليق مخفي
  function f2(s) { var a = [].slice.call(arguments, 1); return String(s).replace(/%s/g, function () { return a.length ? a.shift() : ''; }); }
  function apply() {
    var postKey = new URL(location.href).searchParams.get('post') || '';
    if (apply.post !== postKey) { sel.clear(); if (apply.post != null) filt = { intent: false, bad: false, unanswered: false, cat: '' }; apply.post = postKey; }
    items().forEach(function (el) {
      var cb = el.querySelector('.cm-sel'), on = sel.has(el.dataset.id); if (cb) cb.checked = on;
    });
    var cs = document.getElementById('cm-cat'); if (cs) { var have = {}; items().forEach(function (el) { if (el.dataset.cat) have[el.dataset.cat] = 1; }); if (filt.cat && !have[filt.cat]) filt.cat = ''; cs.hidden = !Object.keys(have).length; [].forEach.call(cs.options, function (o) { var h = !!o.value && !have[o.value]; if (o.hidden !== h) o.hidden = o.disabled = h; }); if (cs.value !== (filt.cat || '')) cs.value = filt.cat || ''; }
    var any = filt.cat || filt.intent || filt.bad || filt.unanswered, hit = function (el) { return el.dataset.mine !== '1' && (!filt.cat || el.dataset.cat === filt.cat) && (!filt.intent || el.dataset.intent === '1') && (!filt.bad || el.dataset.bad === '1') && (!filt.unanswered || el.dataset.answered !== '1'); }, seen = 0;
    // الأصل يبقى ظاهرًا إذا كان أحد ردوده مطابقًا، وإلا اختفى الرد معه
    [].forEach.call(document.querySelectorAll('.cm-item'), function (el) { var show = !any || hit(el) || !!el.parentNode.closest('.cm-item') && el.dataset.mine === '1' || [].some.call(el.querySelectorAll('.cm-item'), hit); if (show && el.dataset.mine !== '1') seen++; if (el.classList.contains('hidden') === show) el.classList.toggle('hidden', !show); });
    var none = document.getElementById('cm-none'); if (none) none.classList.toggle('hidden', !any || seen > 0);
    document.querySelectorAll('[data-cm-filter]').forEach(function (b) { var on = filt[b.dataset.cmFilter]; b.setAttribute('aria-pressed', on ? 'true' : 'false'); b.classList.toggle('bg-brand-50', on); b.classList.toggle('text-brand-700', on); });
    var n = sel.size, bar = document.getElementById('cm-bar'); if (bar) { bar.classList.toggle('hidden', !n); bar.classList.toggle('flex', !!n); }
    var ne = document.getElementById('cm-n'); setText(ne, n);
    var cnt = document.getElementById('cm-count'); setText(cnt, n ? n + ' ' + C.sel : C.all);
    var all = document.getElementById('cm-all'), vis = items().filter(visible);
    if (all) { var k = vis.filter(function (el) { return sel.has(el.dataset.id); }).length; all.checked = vis.length > 0 && k === vis.length; all.indeterminate = k > 0 && k < vis.length; }
    leftBar();
    document.querySelectorAll('.cm-sel').forEach(function (c) { c.classList.toggle('!opacity-100', n > 0); });
  }
  new MutationObserver(function () { clearTimeout(apply.t); apply.t = setTimeout(apply, 30); }).observe(document.querySelector('[data-live-root]') || document.body, { childList: true, subtree: true });
  document.addEventListener('change', function (e) {
    var c = e.target.closest('.cm-sel'); if (c) { var id = c.closest('.cm-item').dataset.id; c.checked ? sel.add(id) : sel.delete(id); apply(); return; }
    if (e.target.id === 'cm-cat') { filt.cat = e.target.value; apply(); return; }
    if (e.target.id === 'cm-all') { items().forEach(function (el) { if (visible(el)) e.target.checked ? sel.add(el.dataset.id) : sel.delete(el.dataset.id); }); apply(); }
  });
  document.addEventListener('click', function (e) {
    var f = e.target.closest('[data-cm-filter]'); if (f) { filt[f.dataset.cmFilter] = !filt[f.dataset.cmFilter]; apply(); return; }
    if (e.target.closest('#cm-freset')) { filt = { intent: false, bad: false, unanswered: false, cat: '' }; apply(); return; }
    if (e.target.closest('#cm-clear')) { sel.clear(); apply(); return; }
    var op = e.target.closest('.cm-op'); if (op) { run(op.dataset.cmOp, op); return; }
    var ch = e.target.closest('[data-cp-insight-chat]');
    if (ch) { var panel = document.getElementById('cp'), inp = document.getElementById('cp-input'), pg = document.getElementById('cp-page'); if (!panel || !inp) return; if (panel.classList.contains('pointer-events-none')) document.querySelector('[data-cp-toggle]').click(); if (pg) pg.checked = true; inp.value = ch.dataset.cpInsightChat; setTimeout(function () { document.getElementById('cp-form').requestSubmit(); }, 350); }
  });
  function run(op, btn, ok0) {
    var ids = [...sel]; if (!ids.length) { toast(C.pick, true); return; }
    if (op === 'reply') { openReply(); return; }
    if (!ok0 && op === 'classify' && ids.length > 1) return fxOk(C.confirmAi.replace('%s', ids.length), function () { run(op, btn, 1); }, { danger: false });
    if (!ok0 && op === 'hide') return fxOk(C.confirmHide.replace('%s', ids.length), function () { run(op, btn, 1); }, { danger: true, ok: C.hideB });
    btn.disabled = true; btn.classList.add('animate-pulse');
    // دفعات قصيرة: لا تنقطع المهلة، والفشل الجزئي يظهر بعدده وسببه
    var size = op === 'classify' ? 50 : 10, old = btn.innerHTML, done = 0, bad = 0, why = '';
    (function next(i) {
      if (i >= ids.length) return Promise.resolve(); if (ids.length > size) btn.textContent = i + '/' + ids.length;
      return post({ action: op === 'classify' ? 'c_classify' : 'c_hide', ids: ids.slice(i, i + size) }).then(function (d) { if (d.error) throw d; done += d.done || 0; bad += d.failed || 0; if (d.why && !why) why = d.why; return next(i + size); });
    })(0).then(function () {
      toast(bad ? f2(C.partial, done, ids.length, why) : C.done.replace('%s', done), bad > 0);
      if (done) setTimeout(function () { location.reload(); }, bad ? 3000 : 900);
    }).catch(function (d) { toast((d && d.error) || C.err, true); if (done) setTimeout(function () { location.reload(); }, 3000); }).finally(function () { btn.disabled = false; btn.innerHTML = old; btn.classList.remove('animate-pulse'); });
  }
  // الرد على المحدد: واحد ورا التاني بفاصل ثانيتين، عشان الحساب مايتحظرش
  var dlg = document.getElementById('cm-dlg'), form = document.getElementById('cm-form'), stop = false, running = false;
  function openReply() { if (dlg.open) return; document.getElementById('cm-dn').textContent = sel.size; document.getElementById('cm-err').textContent = ''; document.getElementById('cm-prog').classList.add('hidden'); stop = false;
    var n = [...sel].filter(replied).length, bx = document.getElementById('cm-ans'); if (bx) { bx.classList.toggle('hidden', !n); bx.querySelector('p').textContent = C.ansN.replace('%s', n); form.again.checked = false; }
    preview(); dlg.showModal(); }
  /** مثال بأول تعليق محدد: يظهر الاسم كما سيُنشر */
  function preview() {
    var p = document.getElementById('cm-prev'), v = form.message.value.trim(), re = /\{(name|الاسم)\}/gi; if (!p) return;
    var id = [...sel].filter(function (x) { return !replied(x); })[0] || [...sel][0], el = id && document.querySelector('.cm-item[data-id="' + CSS.escape(id) + '"]');
    p.classList.toggle('hidden', !v || !re.test(v)); re.lastIndex = 0;
    p.textContent = C.prev.replace('%s', function () { return v.replace(re, (el && window.fxFirst ? fxFirst(el.dataset.name || '') : '') || C.prevNo); });
  }
  // ما بقي من رد جماعي أُغلقت صفحته: يُحفظ في التبويب ويُعرض للمتابعة
  var LK = 'cm_left_' + C.ws, keep = function (o) { try { o ? sessionStorage.setItem(LK, JSON.stringify(o)) : sessionStorage.removeItem(LK); } catch (e) {} }, kept = function () { try { return JSON.parse(sessionStorage.getItem(LK) || 'null'); } catch (e) { return null; } };
  function base(q) { return String(q).replace(/&n=\d+$/, ''); }
  function leftBar() {
    var b = document.getElementById('cm-left'); if (!b) return; var o = running ? null : kept(), ok = !!o && base(o.post) === base(qs()) && o.ids.length > 0;
    b.classList.toggle('hidden', !ok); b.classList.toggle('flex', ok); if (ok) b.querySelector('span').textContent = C.left.replace('%s', o.ids.length);
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-cl]'); if (!b) return; var o = kept();
    if (b.dataset.cl === 'no' || !o) { keep(null); leftBar(); return; }
    if (o.post !== qs()) { o.go = 1; keep(o); location.href = 'index.php' + o.post; return; } // الباقي قد يكون في صفحات تعليقات لم تُحمَّل هنا
    goLeft(o);
  });
  function goLeft(o) {
    sel.clear(); o.ids.forEach(function (id) { if (document.querySelector('.cm-item[data-id="' + CSS.escape(id) + '"]')) sel.add(id); }); apply(); if (!sel.size) { keep(null); leftBar(); return; }
    form.message.value = o.msg; if (form.vary) form.vary.checked = !!o.vary; openReply();
  }
  (function () { var o = kept(); if (o && o.go && o.post === qs()) { delete o.go; keep(o); var f = function () { setTimeout(function () { goLeft(o); }, 0); }; if (document.readyState === 'complete') f(); else window.addEventListener('load', f); } })();
  // تعليقات أخرى: تبقى حيث كنت تقرأ
  var YK = 'cm_y_' + C.ws, back2 = function () { var y; try { y = sessionStorage.getItem(YK); sessionStorage.removeItem(YK); } catch (e) {} if (y === null || y === undefined) return; [0, 120, 450].forEach(function (ms) { setTimeout(function () { var n = document.getElementById('thread'); if (n) n.scrollTop = +y; }, ms); }); };
  document.addEventListener('click', function (e) { if (e.target.closest('[data-cm-more]')) try { sessionStorage.setItem(YK, document.getElementById('thread').scrollTop); } catch (x) {} }, true);
  document.addEventListener('live:swapped', back2); back2();
  function replied(id) { var el = document.querySelector('.cm-item[data-id="' + CSS.escape(id) + '"]'); return !!el && el.dataset.rep === '1'; }
  if (dlg) {
    // الإغلاق أثناء الإرسال يسأل أولًا، ثم يعرض ما نُشر وما بقي
    form.message.addEventListener('input', preview);
    var tryClose = function () { if (!running) { dlg.close(); return; } fxAsk(C.stopQ, { danger: true, ok: C.stopB }).then(function (ok) { if (ok) stop = true; }); };
    dlg.querySelectorAll('[data-cm-close]').forEach(function (b) { b.addEventListener('click', tryClose); });
    dlg.addEventListener('cancel', function (e) { if (running) { e.preventDefault(); tryClose(); } });
    dlg.addEventListener('close', function () { stop = true; });
    window.addEventListener('beforeunload', function (e) { if (running) e.preventDefault(); });
    form.addEventListener('submit', function (e) {
      e.preventDefault(); if (running) return;
      var again = !!(form.again && form.again.checked), left0 = [...sel].filter(function (id) { return !again && replied(id); }), skip = left0.length, busyN = 0, uns = 0;
      var ids = [...sel].filter(function (id) { return left0.indexOf(id) < 0; }), msg = form.message.value.trim(), vary = form.vary && form.vary.checked ? 1 : '', go = document.getElementById('cm-go'), err = document.getElementById('cm-err');
      if (msg && !ids.length && skip) { err.textContent = C.ansAll; return; }
      if (!msg || !ids.length) { form.message.focus(); return; }
      var prog = document.getElementById('cm-prog'), bar = prog.querySelector('div > div'), lbl = prog.querySelector('p'), ok = 0, bad = 0, why = '', base = {};
      // البيانات تُلتقط قبل البدء: التحديث التلقائي قد يبدّل القائمة أثناء الإرسال
      ids.forEach(function (id) { var el = document.querySelector('.cm-item[data-id="' + CSS.escape(id) + '"]'); base[id] = { name: el ? el.dataset.name : '', comment: el ? (el.querySelector('p.whitespace-pre-line') || {}).textContent || '' : '' }; });
      bar.style.width = '0'; err.textContent = ''; prog.classList.remove('hidden'); go.disabled = true; stop = false; running = true; leftBar();
      var save = function (i) { keep(i < ids.length ? { post: qs(), ids: ids.slice(i), msg: msg, vary: vary } : null); };
      var end = function (left) {
        running = false; go.disabled = false; if (left) save(ids.length - left); else keep(null);
        lbl.textContent = left ? f2(C.stopped, ok, left) : f2(C.finished, ok, bad); var nt = [why, skip ? C.skipN.replace('%s', skip) : '', busyN ? C.busyN.replace('%s', busyN) : '', uns ? C.unsN.replace('%s', uns) : ''].filter(Boolean).join(' '); if (nt) err.textContent = nt;
        if (!bad && !left && !uns && !skip && !busyN) setTimeout(function () { dlg.close(); location.reload(); }, 1200);
        else if (ok || uns) dlg.addEventListener('close', function () { location.reload(); }, { once: true });
        apply();
      };
      (function next(i) {
        if (stop) return end(ids.length - i);
        if (i >= ids.length) return end(0); save(i);
        post({ action: 'c_reply', ids: [ids[i]], message: msg, vary: vary, again: again ? 1 : '', name: base[ids[i]].name, comment: base[ids[i]].comment })
          .then(function (d) { if (d && d.ok) { if (d.unsure) uns++; else if (d.skip === 'busy') busyN++; else if (d.skip) skip++; else ok++; sel.delete(ids[i]); } else { bad++; why = why || (d && d.error) || ''; } }).catch(function () { uns++; sel.delete(ids[i]); }) // رُفض صراحةً: يبقى محددًا. انقطع: ربما نُشر، فلا يُعاد بضغطة
          .finally(function () { bar.style.width = Math.round((i + 1) / ids.length * 100) + '%'; lbl.textContent = f2(C.progress, i + 1, ids.length); setTimeout(function () { next(i + 1); }, i + 1 < ids.length ? 2000 : 0); });
      })(0);
    });
  }
  apply();
  /* التفاعل: ضغطة تضيف الإعجاب أو تزيله، وعلى LinkedIn تفتح التفاعلات الستة */
  var LK = C.lk, menu = null;
  function lkDraw(b, on, r, n) {
    var li = b.dataset.pf === 'linkedin', lab = li ? (on ? LK.you.replace('%s', (LK.t[r] || LK.t.LIKE)[1]) : LK.li) : (on ? LK.off : LK.on);
    b.setAttribute('aria-pressed', on ? 'true' : 'false'); b.setAttribute('aria-label', lab); b.title = lab; b.dataset.r = on ? r : ''; b.dataset.n = n; setText(b.querySelector('.cm-lk-n'), n > 0 ? n : '');
    var i = b.querySelector('.cm-lk-i'); if (li && on && r !== 'LIKE' && LK.t[r]) i.textContent = LK.t[r][0]; else i.innerHTML = '<svg aria-hidden="true"><use href="#cm-' + (b.classList.contains('is-h') ? 'heart' : 'thumb') + '"/></svg>';
  }
  function lkSend(b, on, r) {
    if (b.__busy) return; b.__busy = true; var was = b.getAttribute('aria-pressed') === 'true', wr = b.dataset.r, n = +b.dataset.n || 0;
    lkDraw(b, on, r, Math.max(on ? 1 : 0, n + (on ? 1 : 0) - (was ? 1 : 0))); if (on) { b.classList.remove('pop'); void b.offsetWidth; b.classList.add('pop'); }
    var d = { action: 'c_like', ids: [b.closest('.cm-item').dataset.id], on: on ? 1 : 0, r: r }; if (b.dataset.cid) d.cid = b.dataset.cid; if (b.dataset.uri) d.uri = b.dataset.uri;
    post(d).then(function (x) { if (!x || !x.ok) throw x || {}; }).catch(function (x) { if (x && typeof x.on === 'boolean') lkDraw(b, x.on, x.r || 'LIKE', Math.max(0, n - (was && !x.on ? 1 : 0))); else lkDraw(b, was, wr || 'LIKE', n); toast(x && x.error || LK.err, true); }).then(function () { b.__busy = false; });
  }
  function lkClose(back) { if (!menu) return; var b = menu.b; menu.remove(); menu = null; if (back && b.isConnected) b.focus(); }
  function lkMenu(b) {
    var was = menu && menu.b === b; lkClose(); if (was) return;
    var on = b.getAttribute('aria-pressed') === 'true', m = menu = document.createElement('div'); m.b = b; m.className = 'cm-lkm'; m.setAttribute('role', 'menu'); m.setAttribute('aria-label', LK.li);
    Object.keys(LK.t).forEach(function (k) { var x = document.createElement('button'), sel = on && b.dataset.r === k; x.type = 'button'; x.setAttribute('role', 'menuitemradio'); x.setAttribute('aria-checked', sel ? 'true' : 'false'); x.title = sel ? LK.rm : LK.t[k][1]; x.setAttribute('aria-label', LK.t[k][1]); x.textContent = LK.t[k][0]; x.onclick = function () { lkClose(true); lkSend(b, !sel, k); }; m.appendChild(x); });
    document.body.appendChild(m); var r = b.getBoundingClientRect(), w = m.offsetWidth, h = m.offsetHeight;
    m.style.left = Math.max(8, Math.min(innerWidth - w - 8, r.left + r.width / 2 - w / 2)) + 'px'; m.style.top = (r.top - h - 6 < 70 ? r.bottom + 6 : r.top - h - 6) + 'px'; (m.querySelector('[aria-checked=true]') || m.firstChild).focus({ preventScroll: true });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-cm-like]'); if (!b) { if (menu && !menu.contains(e.target)) lkClose(); return; }
    if (b.dataset.pf === 'linkedin') lkMenu(b); else lkSend(b, b.getAttribute('aria-pressed') !== 'true', 'LIKE');
  });
  document.addEventListener('keydown', function (e) {
    if (!menu) return; if (e.key === 'Escape') { e.stopPropagation(); return lkClose(true); } var d = { ArrowRight: 1, ArrowLeft: -1 }[e.key]; if (!d) return;
    e.preventDefault(); if (document.documentElement.dir === 'rtl') d = -d; var l = [].slice.call(menu.children), i = l.indexOf(document.activeElement); l[(i + d + l.length) % l.length].focus();
  }, true);
  document.addEventListener('scroll', function (e) { if (menu && e.target !== menu) lkClose(); }, true);
  /* صورة معلّق لم تصل: تُخفى ويبقى الحرف الأول خلفها */
  function noAv(i) { i.style.opacity = 0; }
  document.addEventListener('error', function (e) { if (e.target.matches && e.target.matches('.cm-av>img')) noAv(e.target); }, true);
  document.querySelectorAll('.cm-av>img').forEach(function (i) { if (i.complete && !i.naturalWidth && i.src) noAv(i); });
})();
