/* صفحة الرسائل: تحديد محادثات، إجراءات جماعية، حملات رسائل، واختصارات الكيبورد */
(function () {
  function setText(el, v) { v = String(v); if (el && el.textContent !== v) el.textContent = v; }
  var X = window.IBX; if (!X) return;
  var csrf = function () { return (document.querySelector('meta[name=csrf-token]') || {}).content || ''; };
  var sel = new Set(), filt = { urgent: false, intent: false, unread: false, mine: false, state: '' };
  // محفوظة لكل شركة وعضو: التحديد في شركة لا يظهر في شركة أخرى على الجهاز نفسه
  var nms = {}; // أسماء المحددين: المحادثة القديمة قد لا تكون في أول صفحات الخدمة وقت إنشاء الحملة
  var KS = 'ibx-sel-' + X.ws, KF = 'ibx-filt-' + X.ws;
  try { sessionStorage.removeItem('ibx-sel'); localStorage.removeItem('ibx-filt'); JSON.parse(sessionStorage.getItem(KS) || '[]').forEach(function (k) { sel.add(String(k)); }); var sf = JSON.parse(localStorage.getItem(KF) || '{}'); Object.keys(filt).forEach(function (k) { if (sf && typeof sf[k] === typeof filt[k]) filt[k] = sf[k]; }); } catch (e) {}
  function persist() { try { sessionStorage.setItem(KS, JSON.stringify([...sel])); localStorage.setItem(KF, JSON.stringify(filt)); } catch (e) {} }
  function post(data) {
    var fd = new FormData(); Object.keys(data).forEach(function (k) { [].concat(data[k]).forEach(function (v) { fd.append(Array.isArray(data[k]) ? k + '[]' : k, v); }); });
    return fetch(location.pathname + '?p=inbox', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) { return r.json(); });
  }
  function f2(s) { var a = [].slice.call(arguments, 1); return String(s).replace(/%s/g, function () { return a.length ? a.shift() : ''; }); }
  // نسخ مع إبلاغ عن الفشل الحقيقي (المتصفح يمنع النسخ أحيانًا)
  function copy(t) { return navigator.clipboard && navigator.clipboard.writeText ? navigator.clipboard.writeText(t) : Promise.reject(); }
  function toast(m, bad) { if (window.fxToast) return fxToast(m, bad ? 'error' : 'success'); if (window.aiToast && bad) return aiToast(m); var t = document.createElement('div'); t.className = 'fixed bottom-5 start-1/2 -translate-x-1/2 rtl:translate-x-1/2 z-[70] rounded-xl ' + (bad ? 'bg-red-600' : 'bg-ink-900') + ' text-[#fff] text-sm px-4 py-2.5 shadow-xl'; t.textContent = m; document.body.appendChild(t); setTimeout(function () { t.remove(); }, 3500); }
  var items = function () { return [].slice.call(document.querySelectorAll('.ibx-item')); };

  // يطبّق التحديد والفلاتر على القائمة (بعد كل تحديث تلقائي كمان)
  function apply() {
    var list = document.querySelector('[data-live="list"]'); if (!list) return;
    var its = items(), box = document.getElementById('ibx'), sg = (filt.unread ? 1 : 0) + '|' + (filt.mine ? 1 : 0) + '|' + filt.state;
    if (box && box.dataset.scan && box.dataset.scan !== sg) { if (!apply.go) { apply.go = true; location.href = box.dataset.home; } return; } // نتيجة فلتر آخر: نعود إلى القائمة العادية بالفلتر الجديد
    var od = document.getElementById('ibx-older');
    if (od) { var need = !box.dataset.scan && sg !== '0|0|', oa = od.querySelector('a'), hr = oa.dataset.u + (filt.unread ? '&su=1' : '') + (filt.mine ? '&sm=1' : '') + (filt.state ? '&ss=' + encodeURIComponent(filt.state) : ''); od.classList.toggle('hidden', !need); if (oa.getAttribute('href') !== hr) oa.setAttribute('href', hr); }
    its.forEach(function (el, i) {
      if (!el.dataset.ord) el.dataset.ord = i;
      var cb = el.querySelector('.ibx-sel'), on = sel.has(el.dataset.key); if (on && el.dataset.nm) nms[el.dataset.key.split('|')[0]] = el.dataset.nm;
      if (cb) cb.checked = on; el.classList.toggle('bg-brand-50/40', on);
      el.classList.toggle('hidden', (filt.intent && el.dataset.intent !== '1') || (filt.unread && el.dataset.unread !== '1') || (filt.mine && el.dataset.mine !== '1') || (filt.state && el.dataset.state !== filt.state));
    });
    // الترتيب يتغير فقط عند الحاجة (وإلا أعاد المراقب تشغيل نفسه بلا نهاية)، ويرجع كما كان عند إيقاف «العاجل»
    var sorted = its.slice().sort(function (a, b) { return (filt.urgent ? (+b.dataset.urg) - (+a.dataset.urg) : 0) || (+a.dataset.ord) - (+b.dataset.ord); });
    if (sorted.some(function (el, i) { return el !== its[i]; })) { var tail = its[its.length - 1].nextElementSibling; while (tail && tail.classList.contains('ibx-item')) tail = tail.nextElementSibling; sorted.forEach(function (el) { list.insertBefore(el, tail); }); }
    var shown = its.some(function (el) { return !el.classList.contains('hidden'); }), none = document.getElementById('ibx-none');
    if (none) none.classList.toggle('hidden', shown || !its.length);
    document.querySelectorAll('[data-ibx-filter]').forEach(function (b) { var on = filt[b.dataset.ibxFilter]; b.setAttribute('aria-pressed', on ? 'true' : 'false'); b.classList.toggle('bg-brand-50', on); b.classList.toggle('text-brand-700', on); });
    var stSel = document.getElementById('ibx-state'); if (stSel && stSel.value !== filt.state) stSel.value = filt.state;
    bar();
  }
  // «ظاهرة» = لم تخفها الفلاتر ولا البحث الفوري
  function visible(el) { return !el.classList.contains('hidden') && el.style.display !== 'none'; }
  function bar() {
    var n = sel.size, b = document.getElementById('ibx-bar'), all = document.getElementById('ibx-all'), all0 = items(), vis = all0.filter(visible);
    var off = document.getElementById('ibx-off'), here = 0; all0.forEach(function (el) { if (sel.has(el.dataset.key)) here++; }); setText(off, n > here ? X.offList.replace('%s', n - here) : '');
    if (b) b.classList.toggle('hidden', !n);
    var nEl = document.getElementById('ibx-n'); setText(nEl, n);
    var cnt = document.getElementById('ibx-count'); setText(cnt, n ? n + ' ' + X.sel : X.n.replace('%s', vis.length + (vis.length === all0.length ? X.plus : '')));
    if (all) { var onVis = vis.filter(function (el) { return sel.has(el.dataset.key); }).length; all.checked = vis.length > 0 && onVis === vis.length; all.indeterminate = onVis > 0 && onVis < vis.length; }
    document.querySelectorAll('.ibx-sel').forEach(function (c) { c.classList.toggle('!opacity-100', n > 0); });
    var cs = document.getElementById('camp-sel-n'); setText(cs, n);
  }
  new MutationObserver(function () { clearTimeout(apply.t); apply.t = setTimeout(apply, 30); }).observe(document.querySelector('[data-live-root]') || document.body, { childList: true, subtree: true });

  document.addEventListener('change', function (e) {
    var c = e.target.closest('.ibx-sel');
    if (c) { var k = c.closest('.ibx-item').dataset.key; c.checked ? sel.add(k) : sel.delete(k); persist(); apply(); return; }
    if (e.target.id === 'ibx-state') { filt.state = e.target.value; persist(); apply(); return; }
    if (e.target.id === 'ibx-assign') { var as = e.target, was = as.dataset.was != null ? as.dataset.was : ([].slice.call(as.options).filter(function (o) { return o.defaultSelected; })[0] || { value: '' }).value; as.disabled = true; team({ action: 'team_assign', user: as.value }).then(function (d) { as.disabled = false; if (d && d.ok) { as.dataset.was = as.value; toast(X.assigned); } else as.value = was; }); return; }
    if (e.target.id === 'ibx-all') { items().forEach(function (el) { if (!visible(el)) return; e.target.checked ? sel.add(el.dataset.key) : sel.delete(el.dataset.key); }); persist(); apply(); }
  });
  // Shift+click: تحديد مجموعة ورا بعض
  var lastIdx = null;
  document.addEventListener('click', function (e) {
    var c = e.target.closest('.ibx-sel'); if (!c) return;
    var its = items(), i = its.indexOf(c.closest('.ibx-item'));
    if (e.shiftKey && lastIdx !== null) { var a = Math.min(lastIdx, i), b = Math.max(lastIdx, i); for (var j = a; j <= b; j++) if (visible(its[j])) c.checked ? sel.add(its[j].dataset.key) : sel.delete(its[j].dataset.key); persist(); setTimeout(apply); }
    lastIdx = i;
  }, true);

  // لوحة بيانات العميل: على الشاشات الصغيرة تظهر كلوحة منزلقة فوق المحتوى
  function sideDrawer() {
    return window.matchMedia && window.matchMedia('(max-width: 1535px)').matches;
  }
  function openSide() {
    var sd = document.getElementById('ibx-side'); if (!sd) return;
    sd.classList.remove('hidden'); sd.classList.add('flex');
    if (sideDrawer()) {
      sd.style.cssText = 'position:fixed;top:0;bottom:0;inset-inline-end:0;z-index:60;width:min(92vw,23rem);max-width:23rem;overflow-y:auto;box-shadow:-12px 0 40px -12px rgba(8,21,16,.35)';
      if (!document.getElementById('ibx-side-bk')) {
        var bk = document.createElement('div'); bk.id = 'ibx-side-bk';
        bk.style.cssText = 'position:fixed;inset:0;z-index:55;background:rgba(8,21,16,.4)';
        document.body.appendChild(bk);
      }
      sd.setAttribute('role', 'dialog'); sd.setAttribute('aria-modal', 'true');
      var x = document.getElementById('ibx-side-x'); if (x) x.focus();
    }
    var ib = document.getElementById('ibx-info'); if (ib) ib.setAttribute('aria-expanded', 'true');
  }
  function closeSide() {
    var sd = document.getElementById('ibx-side'); if (!sd) return;
    sd.classList.add('hidden'); sd.classList.remove('flex'); sd.style.cssText = '';
    var bk = document.getElementById('ibx-side-bk'); if (bk) bk.remove();
    sd.removeAttribute('role'); sd.removeAttribute('aria-modal');
    var ib = document.getElementById('ibx-info'); if (ib) { ib.setAttribute('aria-expanded', 'false'); ib.focus(); }
  }
  function toggleSide() {
    var sd = document.getElementById('ibx-side'); if (!sd) return;
    (sd.classList.contains('hidden')) ? openSide() : closeSide();
  }
  window.addEventListener('resize', function () { if (!sideDrawer()) { var sd = document.getElementById('ibx-side'); if (sd) { sd.style.cssText = ''; sd.removeAttribute('role'); sd.removeAttribute('aria-modal'); } var bk = document.getElementById('ibx-side-bk'); if (bk) bk.remove(); } });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && document.getElementById('ibx-side-bk')) closeSide(); });

  document.addEventListener('click', function (e) {
    var f = e.target.closest('[data-ibx-filter]'); if (f) { filt[f.dataset.ibxFilter] = !filt[f.dataset.ibxFilter]; persist(); apply(); return; }
    if (e.target.closest('#ibx-clear')) { sel.clear(); persist(); apply(); return; }
    var op = e.target.closest('.ibx-op'); if (op) { bulk(op.dataset.op, [...sel], op); return; }
    var one = e.target.closest('.ibx-one'); if (one) { bulk('classify', [one.dataset.key], one); return; }
    if (e.target.closest('#ibx-camp-open')) { openCamp(); return; }
    var co = e.target.closest('[data-ibx-camp-one]'); if (co) { sel.clear(); sel.add(co.dataset.ibxCampOne); persist(); apply(); openCamp(); return; }
    if (e.target.closest('#ibx-info')) { toggleSide(); return; }
    if (e.target.closest('#ibx-freset')) { filt = { urgent: false, intent: false, unread: false, mine: false, state: '' }; persist(); apply(); return; }
    if (e.target.closest('#ibx-side-x')) { closeSide(); return; }
    var sd = e.target.closest('[data-sug-drop]');
    if (sd) { var sf = new FormData(); sf.set('action', 'team_sug_drop'); sf.set('sid', sd.dataset.sugDrop); sf.set('a', sd.dataset.a); sd.disabled = true; var sb = sd.closest('#ibx-sug');
      fetch('index.php?p=inbox', { method: 'POST', body: sf, credentials: 'same-origin', headers: { 'X-CSRF-Token': (document.querySelector('meta[name=csrf-token]') || {}).content || '' } }).then(function (r) { return r.json(); }).then(function (j) { if (j.ok) sb.remove(); else { sd.disabled = false; if (window.fxToast) fxToast(j.error, 'error'); } }).catch(function () { sd.disabled = false; }); return; }
    var ud = e.target.closest('[data-use-draft]');
    if (ud) { var dt = document.querySelector('#ibx-compose textarea[name=message]'), dx = ud.closest('#ai-draft,#ibx-sug').querySelector('p').textContent; if (dt) { dt.value = dt.value.trim() ? dt.value.replace(/\s+$/, '') + '\n' + dx : dx; dt.dispatchEvent(new Event('input', { bubbles: true })); dt.focus(); } ud.closest('#ai-draft,#ibx-sug').classList.add('hidden'); return; } // لا يمسح ما كتبته
    if (e.target.closest('[data-file-x]')) { var fi = document.querySelector('#ibx-compose input[type=file]'); if (fi) { fi.value = ''; fi.dispatchEvent(new Event('change', { bubbles: true })); } return; }
    if (e.target.id === 'ibx-side-bk') { closeSide(); return; }
    var ch = e.target.closest('[data-cp-insight-chat]');
    if (ch) { // يفتح لوحة ✨ ويسأل عن المحادثة دي
      var panel = document.getElementById('cp'), inp = document.getElementById('cp-input'), pg = document.getElementById('cp-page');
      if (!panel || !inp) return;
      if (panel.classList.contains('pointer-events-none')) document.querySelector('[data-cp-toggle]').click();
      if (pg) pg.checked = true; inp.value = ch.dataset.cpInsightChat; setTimeout(function () { document.getElementById('cp-form').requestSubmit(); }, 350);
    }
  });

  // أدوات الفريق على المحادثة المفتوحة
  function team(data) {
    var box = document.getElementById('ibx-team'); if (!box) return Promise.resolve({});
    data.conv = box.dataset.conv; data.a = box.dataset.acc;
    return post(data).then(function (d) { if (d.error) toast(d.error, true); return d; }).catch(function () { toast(X.err, true); return null; });
  }
  function paintState(v) { document.querySelectorAll('#ibx-states [data-state]').forEach(function (b) { var on = b.dataset.state === v; b.setAttribute('aria-pressed', on ? 'true' : 'false'); b.classList.toggle('bg-brand-600', on); b.classList.toggle('text-[#fff]', on); b.classList.toggle('font-medium', on); b.classList.toggle('text-ink-600', !on); }); }
  document.addEventListener('click', function (e) {
    var st = e.target.closest('#ibx-states [data-state]');
    if (st) {
      var cur = document.querySelector('#ibx-states [aria-pressed=true]'), old = cur ? cur.dataset.state : 'open';
      if (old === st.dataset.state) return;
      paintState(st.dataset.state);
      team({ action: 'team_state', state: st.dataset.state }).then(function (d) { if (d && d.ok) { var it = document.querySelector('.ibx-item[data-on]'); if (it) it.dataset.state = st.dataset.state; apply(); toast(X.stateSaved); } else paintState(old); }); return;
    }
    if (e.target.closest('#ibx-note-add')) { addNote(); return; }
    var nd = e.target.closest('.ibx-note-del'); if (nd) { var n = nd.closest('.ibx-note'); fxOk(X.noteDel, function () { team({ action: 'team_note_del', id: n.dataset.id }).then(function (d) { if (d && d.ok) n.remove(); }); }, { danger: true }); }
  });
  document.addEventListener('keydown', function (e) { if (e.target.id === 'ibx-note-in' && e.key === 'Enter' && !e.isComposing) { e.preventDefault(); addNote(); } });
  function addNote() {
    var inp = document.getElementById('ibx-note-in'); if (!inp || !inp.value.trim()) return;
    var body = inp.value.trim(); inp.value = '';
    team({ action: 'team_note', body: body }).then(function (d) {
      if (!d || !d.ok) { if (!inp.value) inp.value = body; return; } // مانضيّعش اللي اتكتب
      var n = document.createElement('div'); n.className = 'ibx-note group rounded-xl bg-amber-50 border border-amber-200 p-2.5 text-xs'; n.dataset.id = d.id;
      n.innerHTML = '<div class="flex items-center gap-1.5 text-[10px] text-amber-800 mb-1"><b></b><span></span><button type="button" class="ibx-note-del mbx-tool ms-auto p-1 text-amber-700 hover:text-red-600">✕</button></div><div class="text-ink-800 whitespace-pre-wrap" dir="auto"></div>';
      n.querySelector('.ibx-note-del').setAttribute('aria-label', X.noteDel); n.querySelector('b').textContent = d.name; n.querySelector('span').textContent = '· ' + d.time; n.lastChild.textContent = body;
      document.getElementById('ibx-notes').appendChild(n);
    });
  }

  function bulk(op, keys, btn, sure) {
    if (!keys.length) { toast(X.pickFirst, true); return; }
    // التحليل يستهلك رصيدًا والأرشفة تخفي محادثات: تأكيد بالعدد قبل البدء
    if (!sure && keys.length > 1 && (op === 'classify' || op === 'archive')) { fxOk((op === 'classify' ? X.confirmAi : X.archAsk).replace('%s', keys.length), function () { bulk(op, keys, btn, true); }, { danger: false, ok: op === 'archive' ? X.arch : X.go }); return; }
    btn.disabled = true; btn.classList.add('animate-pulse');
    var size = op === 'classify' ? 40 : 25, done = 0, bad = 0, why = '';
    (function next(i) {
      if (i >= keys.length) return Promise.resolve();
      return post({ action: 'bulk', op: op, items: keys.slice(i, i + size) }).then(function (d) { if (d.error) throw d; done += d.done || 0; bad += d.failed || 0; if (d.why && !why) why = d.why; return next(i + size); });
    })(0).then(function () {
      if (op !== 'classify' && !bad) { sel.clear(); persist(); } // عند الفشل الجزئي يبقى التحديد لإعادة المحاولة
      toast(bad ? f2(X.partial, done, keys.length, why) : X.done.replace('%s', done), bad > 0);
      if (done) setTimeout(function () { location.reload(); }, bad ? 3000 : 700);
    }).catch(function (d) { toast((d && d.error) || X.err, true); if (done) setTimeout(function () { location.reload(); }, 3000); }).finally(function () { btn.disabled = false; btn.classList.remove('animate-pulse'); });
  }

  /* ---------- حملة الرسائل ---------- */
  var dlg = document.getElementById('camp-dlg'), form = document.getElementById('camp-form'), mode = 'selected';
  function openCamp() { if (!dlg || dlg.open) return; mode = sel.size ? 'selected' : ''; setMode(mode); document.getElementById('camp-err').textContent = ''; dlg.showModal(); setTimeout(function () { form.message.focus(); }, 50); }
  function setMode(m) { mode = m; document.querySelectorAll('#camp-mode [data-mode]').forEach(function (a) { a.classList.toggle('on', a.dataset.mode === m); a.setAttribute('aria-pressed', a.dataset.mode === m ? 'true' : 'false'); }); }
  if (dlg) {
    document.querySelectorAll('#camp-mode [data-mode]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); setMode(a.dataset.mode); }); });
    dlg.querySelectorAll('[data-camp-close]').forEach(function (b) { b.addEventListener('click', function () { dlg.close(); }); });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var err = document.getElementById('camp-err'), go = document.getElementById('camp-go');
      if (!mode) { err.textContent = X.pickWho; document.querySelector('#camp-mode [data-mode]').focus(); return; } // لا يبدأ على «كل المحادثات» دون اختيار
      if (mode === 'selected' && !sel.size) { err.textContent = X.pickFirst; return; }
      go.disabled = true; err.textContent = '';
      var data = { action: 'camp_create', mode: mode, items: mode === 'selected' ? [...sel] : [], platform: X.platform, acct: X.acct, status: X.status, name: form.name.value, limit: form.limit.value, message: form.message.value,
        personalize: form.personalize && form.personalize.checked ? 1 : '', only24: form.only24.checked ? 1 : '', skip_bad: form.skip_bad.checked ? 1 : '', overlap: form.skip_busy.checked ? '' : 1, per_minute: form.per_minute.value };
      if (mode === 'selected') { var nn = {}; sel.forEach(function (k) { var c = String(k).split('|')[0]; if (nms[c]) nn[c] = nms[c]; }); data.names = JSON.stringify(nn); }
      var fail = function (d) { err.textContent = (d && d.error) || X.err; go.disabled = false; };
      // العدد الفعلي أولًا: لا تبدأ حملة قبل أن ترى كم عميلًا ستصل
      post(Object.assign({ dry: 1 }, data)).then(function (d) {
        if (d.error) return fail(d);
        return fxAsk(f2(X.campAsk, d.total, d.skipped) + (d.busy ? ' ' + f2(X.busy, d.busy) : '') + (d.more ? ' ' + X.campMore : ''), { ok: X.start }).then(function (ok) {
          if (!ok) { go.disabled = false; return; }
          return post(data).then(function make(r) {
            // نص أُرسل خلال 24 ساعة: يُسأل عنه قبل إنشاء حملة ثانية
            if (r.twin && r.ask) return fxAsk(r.ask, { ok: X.again, danger: true }).then(function (y) { if (!y) { go.disabled = false; return; } return post(Object.assign({}, data, { again: r.twin })).then(make); });
            if (r.error) return fail(r);
            go.disabled = false; dlg.close(); form.reset(); sel.clear(); persist(); apply();
            toast(X.started.replace('%s', r.total) + (r.skipped ? ' · ' + X.skipped.replace('%s', r.skipped) : ''));
            dock(true);
          });
        });
      }).catch(fail);
    });
  }

  // لوحة الحملات: تقدم مباشر، وبتشغّل الطابور وهي مفتوحة
  var dockEl = document.getElementById('camp-dock'), dockOpen = false, timer = null;
  function dock(open) { if (!dockEl) return; dockOpen = open == null ? !dockOpen : open; dockEl.classList.toggle('hidden', !dockOpen); var bt = document.getElementById('camp-dock-btn'); if (bt) bt.setAttribute('aria-expanded', dockOpen ? 'true' : 'false'); if (dockOpen) tick(true); }
  document.addEventListener('click', function (e) { if (e.target.closest('#camp-dock-btn')) dock(); }); // الزر يُستبدل مع كل تنقل
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && dockOpen && !document.querySelector('dialog[open]')) dock(false); });
  function esc(t) { return String(t == null ? '' : t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function render(list) {
    var live = list.some(function (c) { return c.status === 'running'; }), dot = document.getElementById('camp-live');
    if (dot) dot.classList.toggle('hidden', !live);
    if (!dockEl || !dockOpen) return live;
    var st = { running: [X.running, 'bg-lime-100 text-lime-700'], paused: [X.paused, 'bg-amber-100 text-amber-700'], done: [X.done2, 'bg-ink-100 text-ink-600'], cancelled: [X.cancelled, 'bg-ink-100 text-ink-500'] };
    dockEl.innerHTML = '<div class="flex items-center gap-2 px-4 h-12 border-b border-ink-200"><b class="text-sm text-ink-900 flex-1"></b><button type="button" class="p-1.5 rounded-lg text-ink-400 hover:text-ink-900 hover:bg-ink-100" data-dock-x aria-label="' + esc(X.close) + '">✕</button></div><div class="max-h-[60vh] overflow-y-auto divide-y divide-ink-100"></div>';
    dockEl.querySelector('b').textContent = X.campaigns;
    var box = dockEl.lastChild;
    if (!list.length) box.innerHTML = '<p class="p-5 text-sm text-ink-500 text-center">' + esc(X.noCamps) + '</p>';
    list.forEach(function (c) {
      var pct = c.total ? Math.round((c.sent + c.failed + (c.skipped || 0) + (c.unsure || 0)) / c.total * 100) : 0, s = st[c.status] || [esc(c.status), 'bg-ink-100'];
      var row = document.createElement('div'); row.className = 'p-4';
      row.innerHTML = '<div class="flex items-center gap-2"><b class="text-sm text-ink-900 truncate flex-1"></b><span class="rounded-md px-1.5 py-0.5 text-[10px] font-medium ' + s[1] + '">' + s[0] + '</span></div>'
        + '<div class="mt-2 h-2 rounded-full bg-ink-100 overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + pct + '"><div class="h-full rounded-full bg-gradient-to-l from-brand-600 to-lime-500 transition-all duration-700" style="width:' + pct + '%"></div></div>'
        + '<div class="flex flex-wrap gap-x-3 gap-y-1 mt-2 text-[11px] text-ink-500"><span>' + X.sent + ': <b class="text-ink-900">' + c.sent + '</b>/' + c.total + '</span>' + (c.failed ? '<span class="text-red-600">' + X.failed + ': ' + c.failed + '</span>' : '') + (c.unsure ? '<span class="text-amber-700" title="' + esc(X.unsureT) + '">' + X.unsureL + ': ' + c.unsure + '</span>' : '') + (c.skipped ? '<span>' + X.skippedL + ': ' + c.skipped + '</span>' : '') + '<span>' + X.left + ': ' + c.left + '</span>' + (c.eta_min ? '<span>' + X.eta.replace('%s', c.eta_min) + '</span>' : '') + '<span class="ms-auto">' + esc(c.created) + '</span></div>'
        + '<div class="flex gap-1.5 mt-2.5 ctl"></div>';
      row.querySelector('b').textContent = c.name;
      if (c.why) { var wy = document.createElement('p'); wy.className = 'mt-2 text-xs text-amber-700'; wy.dir = 'auto'; wy.textContent = X.why.replace('%s', c.why); row.querySelector('.ctl').before(wy); }
      var ctl = row.querySelector('.ctl'), btn = function (op, label, cls) { var b = document.createElement('button'); b.type = 'button'; b.className = 'btn-ghost !py-1 !px-2.5 !text-xs ' + (cls || ''); b.textContent = label; b.onclick = function () { var go = function () { b.disabled = true; post({ action: 'camp_ctl', id: c.id, op: op }).then(function (d) { if (d.error) toast(d.error, true); }).catch(function () { toast(X.err, true); }).then(function () { tick(true); }); }; if (op === 'cancel') fxOk(X.confirmCancel, go); else if (op === 'retry') fxOk(X.retryQ.replace('%s', c.unsure), go, { danger: false, ok: X.retry }); else go(); }; ctl.appendChild(b); };
      if (c.status === 'running') btn('pause', X.pause);
      if (c.status === 'paused') btn('resume', X.resume);
      if (c.status === 'running' || c.status === 'paused') btn('cancel', X.cancel, '!text-red-600');
      if (c.unsure && c.status !== 'cancelled') btn('retry', X.retry);
      if (c.failed || c.skipped || c.unsure) { var mb = document.createElement('button'); mb.type = 'button'; mb.className = 'btn-ghost !py-1 !px-2.5 !text-xs'; mb.textContent = X.missed; mb.onclick = function () { missed(c, mb); }; ctl.appendChild(mb); }
      box.appendChild(row);
    });
    dockEl.querySelector('[data-dock-x]').onclick = function () { dock(false); };
    return live;
  }
  /** من لم تصلهم الرسالة: الاسم والسبب ورابط المحادثة، وإعادة لمن رفضته المنصة صراحةً وحده */
  function missed(c, btn) {
    btn.disabled = true;
    post({ action: 'camp_ctl', id: c.id, op: 'items' }).then(function (d) {
      if (d.error) throw d;
      var g = document.createElement('dialog'); g.className = 'psx-dlg w-[min(520px,94vw)] p-0 shadow-2xl backdrop:bg-ink-900/40'; g.setAttribute('aria-labelledby', 'miss-t');
      g.innerHTML = '<div class="flex items-center gap-2 px-5 h-14 border-b border-ink-200"><b id="miss-t" class="flex-1 truncate text-ink-900" dir="auto"></b><button type="button" class="x p-2 rounded-lg text-ink-500 hover:bg-ink-100">✕</button></div><ul class="ib-miss divide-y divide-ink-100 overflow-y-auto"></ul><div class="ft hidden px-5 py-3 border-t border-ink-200"></div>';
      g.querySelector('#miss-t').textContent = X.missT.replace('%s', c.name); g.querySelector('.x').setAttribute('aria-label', X.close); g.querySelector('.x').onclick = function () { g.close(); }; g.addEventListener('close', function () { g.remove(); });
      var ul = g.querySelector('ul'), n = 0;
      if (!d.items.length) ul.innerHTML = '<li class="p-5 text-sm text-ink-500 text-center">' + esc(X.missNone) + '</li>';
      d.items.forEach(function (i) { n += i.again; var li = document.createElement('li'); li.className = 'px-5 py-3 text-sm';
        li.innerHTML = '<div class="flex items-center gap-2"><a class="link font-medium truncate" dir="auto"></a><span class="text-xs text-ink-500 shrink-0">' + esc(i.plat) + '</span><span class="ms-auto shrink-0 text-xs ' + (i.st === 'failed' ? 'text-red-600' : i.st === 'unsure' ? 'text-amber-700' : 'text-ink-500') + '">' + esc(X.missSt[i.st] || i.st) + '</span></div><p class="text-xs text-ink-600 mt-1" dir="auto">' + esc(i.why) + '</p>';
        var a = li.querySelector('a'); a.href = i.url; a.textContent = i.name || i.plat; ul.appendChild(li); });
      if (n && c.status !== 'cancelled') { var ft = g.querySelector('.ft'), rb = document.createElement('button'); rb.type = 'button'; rb.className = 'btn-primary !py-1.5 !text-xs'; rb.textContent = X.againB.replace('%s', n); ft.appendChild(rb); ft.classList.remove('hidden');
        rb.onclick = function () { rb.disabled = true; post({ action: 'camp_ctl', id: c.id, op: 'again' }).then(function (r) { if (r.error) throw r; g.close(); tick(true); }).catch(function (r) { rb.disabled = false; toast((r && r.error) || X.err, true); }); }; }
      document.body.appendChild(g); g.showModal();
    }).catch(function (r) { toast((r && r.error) || X.err, true); }).then(function () { btn.disabled = false; });
  }

  // رسائل أقدم من المئة الظاهرة: تُضاف فوق، ويبقى ما تقرؤه في مكانه
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-older-go]'); if (!b) return; var t = document.getElementById('thread'), box = b.parentNode, u = new URL(location.href);
    b.disabled = true; b.setAttribute('aria-busy', 'true');
    u.searchParams.set('older', b.dataset.olderGo);
    fetch(u, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }).then(function (d) {
      if (d.error) throw d; if (!box.isConnected) return; // انتقل إلى محادثة أخرى
      var tp = document.createElement('template'); tp.innerHTML = d.html; [].slice.call(tp.content.children).forEach(function (x) { if (x.dataset.mid && t.querySelector('[data-mid="' + CSS.escape(x.dataset.mid) + '"]')) x.remove(); });
      var days = tp.content.querySelectorAll('[data-day]'), last = days[days.length - 1], same = last && t.querySelector('[data-day="' + last.dataset.day + '"]'), h = t.scrollHeight, y = t.scrollTop; if (same) same.remove(); // اليوم الواحد عنوان واحد
      var f = tp.content.querySelector('[data-mid]'); t.setAttribute('aria-live', 'off'); box.after(tp.content); t.scrollTop = y + t.scrollHeight - h;
      setTimeout(function () { t.setAttribute('aria-live', 'polite'); }, 500);
      if (d.next) { b.dataset.olderGo = d.next; b.disabled = false; b.removeAttribute('aria-busy'); } else { box.remove(); if (f) { f.tabIndex = -1; f.focus({ preventScroll: true }); } }
    }).catch(function (d) { b.disabled = false; b.removeAttribute('aria-busy'); toast((d && d.error) || X.olderErr, true); });
  });

  // كل 5 ثواني لو فيه حملة شغالة (بتبعت دفعة)، وإلا كل 30 ثانية تحديث بس
  function tick(statusOnly) {
    clearTimeout(timer);
    if (document.hidden) { timer = null; return; } // التبويب مخفي: نتوقف حتى يعود
    post({ action: statusOnly ? 'camp_status' : 'camp_tick' }).then(function (d) { var live = render(d.campaigns || []); timer = setTimeout(function () { tick(!live); }, live ? 5000 : 30000); })
      .catch(function () { timer = setTimeout(function () { tick(true); }, 30000); });
  }
  if (dockEl) { tick(true); document.addEventListener('visibilitychange', function () { if (!document.hidden && !timer) tick(true); }); }

  /* ---------- نسخ النص من صورة في المحادثة (OCR في المتصفح، من غير تكلفة) ---------- */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-ocr]'); if (!b) return; if (!window.extractText) { toast(X.ocrOld, true); return; }
    var old = b.innerHTML; b.disabled = true; b.textContent = X.ocrRun;
    var img = b.parentNode.querySelector('img');
    // الصورة عن طريق السيرفر بتاعنا (المنصات مش بتسمح للمتصفح يقراها مباشرة)
    var src = fetch(location.pathname + '?p=inbox&img_proxy=' + encodeURIComponent(b.dataset.ocr), { credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw 0; return r.blob(); });
    src.then(function (blob) { return window.extractText(new File([blob], 'image.png', { type: blob.type || 'image/png' })); })
      .then(function (r) {
        var text = r && r.text ? r.text : '';
        if (!text) { toast(X.ocrNone, true); return; }
        var box = document.createElement('div'); box.className = 'mt-2 rounded-xl border border-ink-200 bg-white text-ink-800 p-2.5 text-xs shadow-sm max-w-sm';
        box.innerHTML = '<pre class="whitespace-pre-wrap font-sans max-h-48 overflow-auto" dir="auto"></pre><div class="flex gap-1.5 mt-2"><button type="button" class="o-copy btn-ghost !py-1 !px-2 !text-[11px]"></button><button type="button" class="o-ins btn-ghost !py-1 !px-2 !text-[11px]"></button></div>';
        box.querySelector('pre').textContent = text; box.querySelector('.o-copy').textContent = X.copy; box.querySelector('.o-ins').textContent = X.insert;
        box.querySelector('.o-copy').onclick = function () { var me = this; copy(text).then(function () { me.textContent = X.copied; }).catch(function () { toast(X.copyFail, true); }); };
        box.querySelector('.o-ins').onclick = function () { var t = document.querySelector('#ibx-compose textarea'); if (t) { t.value = (t.value ? t.value + '\n' : '') + text; t.dispatchEvent(new Event('input', { bubbles: true })); t.focus(); } };
        var had = b.parentNode.nextElementSibling; if (had && had.dataset && had.dataset.ocrBox) had.remove(); box.dataset.ocrBox = '1'; // قراءة ثانية تستبدل الأولى
        b.parentNode.after(box);
      })
      .catch(function () { toast(X.ocrCors, true); })
      .finally(function () { b.disabled = false; b.innerHTML = old; });
  });

  /* ---------- اختصارات الكيبورد ---------- */
  document.addEventListener('keydown', function (e) {
    if (e.ctrlKey || e.metaKey || e.altKey || e.repeat && e.key !== 'j' && e.key !== 'k' || /INPUT|TEXTAREA|SELECT/.test(e.target.tagName) || e.target.isContentEditable || document.querySelector('dialog[open],[popover]:popover-open')) return;
    var its = items().filter(visible), cur = its.findIndex(function (el) { return el.dataset.on === '1'; });
    if (e.key === 'j' || e.key === 'k') { var n = its[Math.max(0, Math.min(its.length - 1, cur + (e.key === 'j' ? 1 : -1)))]; if (n) { n.querySelector('a').click(); n.scrollIntoView({ block: 'nearest' }); } e.preventDefault(); }
    if (e.key === 'x' && its[cur]) { var k = its[cur].dataset.key; sel.has(k) ? sel.delete(k) : sel.add(k); persist(); apply(); }
    if (e.key === 'r') { var t = document.querySelector('#ibx-compose textarea'); if (t) { t.focus(); e.preventDefault(); } }
    if (e.key === 'e') { var a = document.querySelector('[data-ibx-archive]'); if (a) { if (X.status === 'archived') a.click(); else fxOk(X.archOne, function () { a.click(); }, { danger: false, ok: X.arch }); } }
    if (e.key === '/') { var q = document.getElementById('ibx-q'); if (q) { q.focus(); e.preventDefault(); } }
  });
  // اسم الملف المرفق ظاهر ويمكن إزالته قبل الإرسال
  document.addEventListener('change', function (e) {
    if (!e.target.matches('#ibx-compose input[type=file]')) return;
    var nm = e.target.files && e.target.files[0] ? e.target.files[0].name : '', p = document.getElementById('ibx-file'); if (!p) return;
    p.classList.toggle('hidden', !nm); p.classList.toggle('flex', !!nm); setText(p.querySelector('span'), nm); e.target.parentNode.classList.toggle('bg-brand-100', !!nm);
  });
  // خانة الرد بتكبر مع الكتابة
  document.addEventListener('input', function (e) { if (e.target.matches('#ibx-compose textarea')) { e.target.style.height = 'auto'; e.target.style.height = Math.min(e.target.scrollHeight, 160) + 'px'; } });
  apply();
})();
